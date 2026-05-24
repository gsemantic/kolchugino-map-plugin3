<?php
/**
 * AJAX обработчики для получения, импорта и управления данными карты
 *
 * @package KolchuginoMap
 * @since   1.7.14
 */
if ( ! defined( 'ABSPATH' ) ) {
        exit;
}

class KOLCHUGINO_MAP_Ajax_Handler {

        private static $initialized = false;

        /**
         * Регистрация всех AJAX-хуков
         */
        public static function init() {
                if ( self::$initialized ) {
                        return;
                }
                self::$initialized = true;

                // Фронтенд: получение объектов и категорий
                add_action( 'wp_ajax_get_map_objects', array( __CLASS__, 'get_map_objects' ) );
                add_action( 'wp_ajax_nopriv_get_map_objects', array( __CLASS__, 'get_map_objects' ) );
                add_action( 'wp_ajax_get_map_categories', array( __CLASS__, 'get_map_categories' ) );
                add_action( 'wp_ajax_nopriv_get_map_categories', array( __CLASS__, 'get_map_categories' ) );

                // Админка: импорт GeoJSON
                add_action( 'wp_ajax_import_geojson', array( __CLASS__, 'import_geojson' ) );

                // Админка: обратное геокодирование
                add_action( 'wp_ajax_reverse_geocode', array( __CLASS__, 'reverse_geocode' ) );

                // Админка: очистка кэша
                add_action( 'wp_ajax_kolchugino_clear_cache', array( __CLASS__, 'clear_cache' ) );

                kolchugino_log()->info( 'AJAX handlers registered' );
        }

        /**
         * Получение объектов карты с поддержкой пагинации, поиска и мульти-фильтрации по категориям
         */
        public static function get_map_objects( $use_cache = true ) {
                if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'kolchugino_map_nonce' ) ) {
                        kolchugino_log()->warning( 'Invalid nonce in get_map_objects' );
                        wp_send_json_error( array( 'message' => __( 'Invalid security token', 'kolchugino-map' ) ) );
                        return;
                }

                $per_page = isset( $_POST['per_page'] ) ? absint( $_POST['per_page'] ) : 100;
                $page     = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;
                $search   = isset( $_POST['search'] ) ? sanitize_text_field( $_POST['search'] ) : '';

                $per_page = min( max( $per_page, 1 ), 500 );

                // Принимаем категории как массив (поддержка включения нескольких слоёв)
                $categories = isset( $_POST['categories'] ) ? $_POST['categories'] : array();
                if ( is_string( $categories ) ) {
                        $categories = array_filter( explode( ',', $categories ) );
                } elseif ( ! is_array( $categories ) ) {
                        $categories = array();
                }
                $categories = array_map( 'sanitize_text_field', array_filter( $categories ) );

                $cache_key = md5( json_encode( array(
                        'categories' => $categories,
                        'per_page'   => $per_page,
                        'page'       => $page,
                        'search'     => $search,
                ) ) );

                // Проверка кэша с использованием WordPress Object Cache
                if ( $use_cache && empty( $search ) && $page === 1 ) {
                        $cached = wp_cache_get( 'objects_' . $cache_key, 'kolchugino_map' );
                        if ( $cached !== false ) {
                                kolchugino_log()->debug( 'Cache hit for get_map_objects' );
                                wp_send_json_success( $cached );
                                return;
                        }
                }

                if ( ! post_type_exists( 'map_object' ) ) {
                        wp_send_json_error( array( 'message' => __( 'Map post type not found', 'kolchugino-map' ) ) );
                        return;
                }

                $args = array(
                        'post_type'      => 'map_object',
                        'posts_per_page' => $per_page,
                        'paged'          => $page,
                        'post_status'    => 'publish',
                        'orderby'        => 'title',
                        'order'          => 'ASC',
                        'meta_query'     => array(
                                'relation' => 'AND',
                                array( 'key' => '_map_lat', 'compare' => 'EXISTS', 'type' => 'NUMERIC' ),
                                array( 'key' => '_map_lng', 'compare' => 'EXISTS', 'type' => 'NUMERIC' ),
                        ),
                );

                if ( ! empty( $search ) ) {
                        $args['s'] = $search;
                }

                // Фильтрация по выбранным категориям (оператор IN = логика ИЛИ, как в картах)
                if ( ! empty( $categories ) ) {
                        $args['tax_query'] = array(
                                array(
                                        'taxonomy' => 'map_category',
                                        'field'    => 'slug',
                                        'terms'    => $categories,
                                        'operator' => 'IN',
                                ),
                        );
                } else {
                        // ИСПРАВЛЕНИЕ: Если массив категорий пуст (пользователь снял все галочки),
                        // мы должны вернуть пустой список, а не все объекты.
                        $args['tax_query'] = array(
                                array(
                                        'taxonomy' => 'map_category',
                                        'field'    => 'slug',
                                        'terms'    => array( '__empty_categories_filter__' ),
                                        'operator' => 'IN',
                                ),
                        );
                        $args['post__in'] = array( 0 );
                }

                // Добавляем хук для модификации запроса извне
                $args = apply_filters( 'kolchugino_map_query_args', $args );
                do_action( 'kolchugino_map_before_query', $args );
                $query = new WP_Query( $args );

                $objects = array();
                if ( $query->have_posts() ) {
                        while ( $query->have_posts() ) {
                                $query->the_post();
                                $objects[] = self::prepare_map_object( get_the_ID() );
                        }
                        wp_reset_postdata();
                }

                $response = array(
                        'objects'      => $objects,
                        'total'        => (int) $query->found_posts,
                        'page'         => $page,
                        'per_page'     => $per_page,
                        'total_pages'  => $query->max_num_pages,
                        'has_next'     => $page < $query->max_num_pages,
                        'has_previous' => $page > 1,
                );

                if ( $use_cache && empty( $search ) ) {
                        wp_cache_set( 'objects_' . $cache_key, $response, 'kolchugino_map', 5 * MINUTE_IN_SECONDS );
                }

                kolchugino_log()->info( 'Sending response', array( 'objects_count' => count( $objects ) ) );
                wp_send_json_success( $response );
        }

        /**
         * Форматирование объекта карты для JSON-ответа в GeoJSON формате
         */
        private static function prepare_map_object( $post_id ) {
                // Получаем базовые координаты
                $lat = get_post_meta( $post_id, '_map_lat', true );
                $lng = get_post_meta( $post_id, '_map_lng', true );

                // Проверка: если координат нет, пропускаем объект
                if ( empty( $lat ) || empty( $lng ) ) {
                        return null;
                }

                // Получаем категории объекта
                $terms = wp_get_post_terms( $post_id, 'map_category', array( 'fields' => 'all' ) );
                $category_meta = null;
                if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
                        $term = $terms[0];
                        $config = kolchugino_get_markers_config();
                        $slug = $term->slug;
                        $defaults = isset( KOLCHUGINO_MAP_Taxonomy::CATEGORIES[ $slug ] )
                                ? KOLCHUGINO_MAP_Taxonomy::CATEGORIES[ $slug ]
                                : array( 'icon' => 'circle', 'color' => '#95a5a6' );

                        $meta_icon = get_term_meta( $term->term_id, 'term_icon', true );
                        $meta_color = get_term_meta( $term->term_id, 'term_color', true );

                        $category_meta = array(
                                'icon'  => ! empty( $meta_icon ) ? $meta_icon : $defaults['icon'],
                                'color' => ! empty( $meta_color ) ? $meta_color : $defaults['color'],
                        );
                }

                // Собираем ВСЕ свойства для попапа
                $properties = array(
                        'id'            => $post_id,
                        'title'         => get_the_title( $post_id ), // Название объекта
                        'description'   => get_post_meta( $post_id, '_map_description', true ),
                        'address'       => get_post_meta( $post_id, '_map_address', true ),
                        'phone'         => get_post_meta( $post_id, '_map_phone', true ),
                        'email'         => get_post_meta( $post_id, '_map_email', true ),
                        'website'       => get_post_meta( $post_id, '_map_website', true ),
                        'opening_hours' => get_post_meta( $post_id, '_map_opening_hours', true ),
                        'price'         => get_post_meta( $post_id, '_map_price', true ),
                        // Данные категории (для иконки/цвета)
                        'category_id'   => wp_get_post_terms( $post_id, 'map_category', array( 'fields' => 'ids' ) ),
                        'icon'          => get_post_meta( $post_id, '_map_marker_icon', true ),
                        'color'         => get_post_meta( $post_id, '_map_marker_color', true ),
                        'marker_icon'   => get_post_meta( $post_id, '_map_marker_icon', true ),
                        'marker_color'  => get_post_meta( $post_id, '_map_marker_color', true ),
                        'category_meta' => $category_meta, // <-- ДОБАВЛЕНО: мета-данные категории
                );

                // Очищаем пустые значения, НО оставляем category_meta, icon, color для корректного отображения
                $properties = array_filter( $properties, function( $key, $val ) {
                        // Эти поля должны оставаться даже если пустые
                        if ( in_array( $key, array( 'category_meta', 'icon', 'color', 'marker_icon', 'marker_color', 'category_id' ), true ) ) {
                                return $val !== null;
                        }
                        return $val !== '' && $val !== null;
                }, ARRAY_FILTER_USE_BOTH );

                // ВОЗВРАЩАЕМ СТРОГУЮ СТРУКТУРУ GEOJSON
                return array(
                        'type'       => 'Feature',
                        'geometry'   => array(
                                'type'        => 'Point',
                                'coordinates' => array( (float)$lng, (float)$lat )
                        ),
                        'properties' => $properties // <-- ЭТО КЛЮЧЕВОЙ МОМЕНТ!
                );
        }

        /**
         * Импорт объектов из GeoJSON
         */
        public static function import_geojson() {
                if ( ! current_user_can( 'manage_options' ) ) {
                        wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'kolchugino-map' ) ) );
                        return;
                }

                if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'kolchugino_map_nonce' ) ) {
                        wp_send_json_error( array( 'message' => __( 'Invalid security token', 'kolchugino-map' ) ) );
                        return;
                }

                if ( ! isset( $_FILES['geojson_file'] ) || $_FILES['geojson_file']['error'] !== UPLOAD_ERR_OK ) {
                        $msg = isset( $_FILES['geojson_file'] ) ? 'Upload error: ' . $_FILES['geojson_file']['error'] : 'No file uploaded';
                        wp_send_json_error( array( 'message' => $msg ) );
                        return;
                }

                $file = $_FILES['geojson_file'];
                if ( $file['size'] > 10 * 1024 * 1024 ) {
                        wp_send_json_error( array( 'message' => __( 'File too large (max 10MB)', 'kolchugino-map' ) ) );
                        return;
                }

                $file_type = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'] );
                $ext = $file_type['ext'] ?: pathinfo( $file['name'], PATHINFO_EXTENSION );
                if ( ! in_array( strtolower( $ext ), array( 'json', 'geojson' ) ) ) {
                        wp_send_json_error( array( 'message' => __( 'Invalid file type. Only .json and .geojson are allowed.', 'kolchugino-map' ) ) );
                        return;
                }

                $json_content = file_get_contents( $file['tmp_name'] );
                if ( $json_content === false ) {
                        wp_send_json_error( array( 'message' => __( 'Failed to read file.', 'kolchugino-map' ) ) );
                        return;
                }

                $data = json_decode( $json_content, true );
                if ( json_last_error() !== JSON_ERROR_NONE || ! isset( $data['features'] ) || ! is_array( $data['features'] ) ) {
                        wp_send_json_error( array( 'message' => __( 'Invalid GeoJSON format.', 'kolchugino-map' ) ) );
                        return;
                }

                // Получаем режим импорта
                $import_mode = isset( $_POST['import_mode'] ) ? sanitize_text_field( $_POST['import_mode'] ) : 'append';

                // Если выбран режим замены, удаляем существующие объекты
                if ( $import_mode === 'replace' ) {
                        $existing_ids = get_posts( array( 'post_type' => 'map_object', 'posts_per_page' => -1, 'fields' => 'ids' ) );
                        foreach ( $existing_ids as $id ) {
                                wp_delete_post( $id, true );
                        }
                }

                // Создаем категорию для импортированных объектов
                $import_term = wp_insert_term( 'Импортированные (' . date('d.m.Y') . ')', 'map_category' );
                $import_term_id = is_wp_error( $import_term ) ? null : $import_term['term_id'];

                $imported = 0;
                $skipped  = 0;

                foreach ( $data['features'] as $feature ) {
                        if ( ! isset( $feature['properties'], $feature['geometry']['coordinates'] ) ) {
                                $skipped++;
                                continue;
                        }

                        $props  = $feature['properties'];
                        $coords = $feature['geometry']['coordinates'];
                        $title  = $props['title'] ?? $props['iconCaption'] ?? __( 'Без названия', 'kolchugino-map' );

                        if ( ! isset( $coords[0] ) || ! isset( $coords[1] ) ) {
                                $skipped++;
                                continue;
                        }

                        $import_batch_id = 'geojson_' . date( 'Y-m-d_H-i-s' );

                        $post_id = wp_insert_post( array(
                                'post_title'   => $title,
                                'post_content' => $props['description'] ?? '',
                                'post_excerpt' => $props['description'] ?? '',
                                'post_status'  => 'publish',
                                'post_type'    => 'map_object',
                        ) );

                        if ( is_wp_error( $post_id ) ) {
                                $skipped++;
                                continue;
                        }

                        update_post_meta( $post_id, '_map_lat', floatval( $coords[1] ) );
                        update_post_meta( $post_id, '_map_lng', floatval( $coords[0] ) );
                        update_post_meta( $post_id, '_map_address', $props['address'] ?? '' );
                        update_post_meta( $post_id, '_map_phone', $props['phone'] ?? '' );
                        update_post_meta( $post_id, '_map_website', $props['website'] ?? '' );
                        update_post_meta( $post_id, '_map_email', $props['email'] ?? '' );
                        update_post_meta( $post_id, '_map_opening_hours', $props['opening_hours'] ?? '' );
                        update_post_meta( $post_id, '_map_price', $props['price'] ?? '' );

                        // Автоопределение категории по цвету маркера
                        $category_slug = 'other';
                        if ( isset( $props['marker-color'] ) ) {
                                $color = strtolower( $props['marker-color'] );
                                if ( strpos( $color, '#1e98ff' ) !== false || strpos( $color, 'blue' ) !== false ) $category_slug = 'shop';
                                elseif ( strpos( $color, '#1abc9c' ) !== false || strpos( $color, 'green' ) !== false ) $category_slug = 'pharmacy';
                                elseif ( strpos( $color, '#e74c3c' ) !== false || strpos( $color, 'red' ) !== false ) $category_slug = 'attraction';
                                elseif ( strpos( $color, '#f39c12' ) !== false || strpos( $color, 'orange' ) !== false ) $category_slug = 'cafe';
                        }

                        // Переопределение категории, если она явно указана в GeoJSON
                        if ( isset( $props['category'] ) && ! empty( $props['category'] ) ) {
                                $category_slug = sanitize_title( $props['category'] );
                        }

                        $term = get_term_by( 'slug', $category_slug, 'map_category' );
                        // Добавляем мета-поля для идентификации слоя импорта
                        update_post_meta( $post_id, '_map_import_source', 'geojson_' . date( 'Y-m-d_H-i-s' ) );
                        update_post_meta( $post_id, '_map_import_batch', $import_batch_id );

                        // Устанавливаем категорию для импортированных объектов
                        if ( $import_term_id ) {
                                wp_set_object_terms( $post_id, $import_term_id, 'map_category' );
                        }

                        $imported++;
                }

                // Сброс кэша после импорта
                self::clear_cache_internal();

                wp_send_json_success( array( 'imported' => $imported, 'skipped' => $skipped ) );
        }

        /**
         * Получение списка категорий
         */
        public static function get_map_categories() {
                if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'kolchugino_map_nonce' ) ) {
                        wp_send_json_error( array( 'message' => __( 'Invalid security token', 'kolchugino-map' ) ) );
                        return;
                }

                $categories = KOLCHUGINO_MAP_Taxonomy::get_categories_with_meta();
                wp_send_json_success( array( 'categories' => $categories ) );
        }

        /**
         * Обратное геокодирование через Nominatim
         */
        public static function reverse_geocode() {
                if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'kolchugino_map_nonce' ) ) {
                        wp_send_json_error( array( 'message' => __( 'Invalid security token', 'kolchugino-map' ) ) );
                        return;
                }

                if ( ! current_user_can( 'edit_posts' ) ) {
                        wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'kolchugino-map' ) ) );
                        return;
                }

                $lat = isset( $_POST['lat'] ) ? floatval( $_POST['lat'] ) : 0;
                $lng = isset( $_POST['lng'] ) ? floatval( $_POST['lng'] ) : 0;

                if ( $lat === 0 || $lng === 0 ) {
                        wp_send_json_error( array( 'message' => __( 'Invalid coordinates', 'kolchugino-map' ) ) );
                        return;
                }

                $address = self::get_address_from_nominatim( $lat, $lng );
                wp_send_json_success( array( 'address' => $address ?: sprintf( '%.6f, %.6f', $lat, $lng ) ) );
        }

        /**
         * Запрос к Nominatim API
         */
        private static function get_address_from_nominatim( $lat, $lng ) {
                $url = sprintf(
                        'https://nominatim.openstreetmap.org/reverse?format=json&lat=%f&lon=%f&zoom=18&addressdetails=1',
                        $lat, $lng
                );

                $args = array(
                        'headers' => array( 'User-Agent' => 'KolchuginoMapPlugin/1.7.14 (https://kolchugino-map.local)' ),
                        'timeout' => 10,
                );

                $response = wp_remote_get( $url, $args );
                if ( is_wp_error( $response ) ) {
                        kolchugino_log()->error( 'Nominatim request failed', array( 'error' => $response->get_error_message() ) );
                        return false;
                }

                $data = json_decode( wp_remote_retrieve_body( $response ), true );
                if ( json_last_error() !== JSON_ERROR_NONE || empty( $data['display_name'] ) ) {
                        kolchugino_log()->error( 'Invalid Nominatim response' );
                        return false;
                }

                return $data['display_name'];
        }

        /**
         * Очистка кэша объектов и категорий
         */
        public static function clear_cache() {
                if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( $_POST['nonce'], 'kolchugino_map_nonce' ) ) {
                        wp_send_json_error( array( 'message' => __( 'Invalid security token', 'kolchugino-map' ) ) );
                        return;
                }

                if ( ! current_user_can( 'manage_options' ) ) {
                        wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'kolchugino-map' ) ) );
                        return;
                }

                self::clear_cache_internal();
                wp_send_json_success( array( 'message' => __( 'Cache cleared successfully', 'kolchugino-map' ) ) );
        }

        /**
         * Внутренний метод очистки кэша (используется также после импорта)
         */
        private static function clear_cache_internal() {
                delete_transient( 'kolchugino_map_categories' );

                // Очищаем кэш объектов с использованием WordPress Object Cache
                wp_cache_delete( 'categories', 'kolchugino_map' );

                // Очищаем все кэшированные объекты
                global $wp_object_cache;
                if ( method_exists( $wp_object_cache, 'delete_multiple' ) ) {
                        // Для объектного кэширования
                        $keys = $wp_object_cache->cache ? array_keys( $wp_object_cache->cache ) : array();
                        foreach ( $keys as $key ) {
                                if ( strpos( $key, 'objects_' ) === 0 && strpos( $key, 'kolchugino_map' ) !== false ) {
                                        wp_cache_delete( $key, 'kolchugino_map' );
                                }
                        }
                } else {
                        // Резервный вариант для старых версий
                        global $wpdb;
                        $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_kolchugino_map_objects_%'" );
                }

                kolchugino_log()->info( 'Map cache cleared' );
        }
}
