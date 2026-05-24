<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class KOLCHUGINO_MAP_Bulk_Editor {
    const SLUG = 'kolchugino-bulk-editor';

    public static function init() {
        add_action( 'admin_menu', [ __CLASS__, 'add_submenu' ] );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_assets' ] );
        add_action( 'wp_ajax_kolchugino_bulk_load_objects', [ __CLASS__, 'ajax_load_objects' ] );
        add_action( 'wp_ajax_kolchugino_bulk_action', [ __CLASS__, 'ajax_bulk_action' ] );
    }

    public static function add_submenu() {
        add_submenu_page(
            'edit.php?post_type=map_object',
            __( 'Массовый редактор карты', 'kolchugino-map' ),
            __( 'Массовый редактор', 'kolchugino-map' ),
            'manage_options',
            self::SLUG,
            [ __CLASS__, 'render_page' ]
        );
    }

    public static function enqueue_assets( $hook ) {
        if ( $hook !== 'map_object_page_' . self::SLUG ) return;
        wp_enqueue_style( 'openlayers-css', KOLCHUGINO_MAP_PLUGIN_URL . 'assets/vendor/openlayers/ol.css', [], '1.7.53' );
        wp_enqueue_script( 'openlayers-js', KOLCHUGINO_MAP_PLUGIN_URL . 'assets/vendor/openlayers/ol.js', [], '1.7.53', true );
        wp_enqueue_style( 'kolchugino-bulk-editor-css', KOLCHUGINO_MAP_PLUGIN_URL . 'assets/css/map-bulk-editor.css', [], KOLCHUGINO_MAP_VERSION );
        wp_enqueue_script( 'kolchugino-bulk-editor-js', KOLCHUGINO_MAP_PLUGIN_URL . 'assets/js/map-bulk-editor.js', [ 'jquery', 'openlayers-js' ], KOLCHUGINO_MAP_VERSION, true );
        $settings = KOLCHUGINO_MAP_Settings::get_settings();
        wp_localize_script( 'kolchugino-bulk-editor-js', 'bulkEditorData', [
            'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
            'nonce'       => wp_create_nonce( 'kolchugino_bulk_nonce' ),
            'mapNonce'    => wp_create_nonce( 'kolchugino_map_nonce' ),
            'centerLat'   => $settings['center_lat'],
            'centerLng'   => $settings['center_lng'],
            'defaultZoom' => $settings['default_zoom'],
            'i18n'        => [
                'save_new'    => __( 'Создать', 'kolchugino-map' ),
                'save_update' => __( 'Обновить', 'kolchugino-map' ),
                'mode_create' => __( 'Режим добавления: кликните на карту', 'kolchugino-map' ),
                'mode_edit'   => __( 'Режим редактирования', 'kolchugino-map' ),
            ]
        ]);
    }

    public static function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( __( 'Недостаточно прав', 'kolchugino-map' ) );
        }
        ?>
        <div class="wrap kolchugino-bulk-editor-wrap">
            <h1><?php _e( 'Массовый редактор объектов карты', 'kolchugino-map' ); ?></h1>
            <!-- Фильтр категорий -->
            <div id="kolchugino-bulk-filters-container" style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 15px; padding: 10px; background: #fff; border: 1px solid #c3c4c7; border-radius: 4px;">
                <div class="kolchugino-filter-item" style="display: flex; align-items: center; background: #fff; border: 1px solid #cbd5e1; border-radius: 20px; padding: 4px 10px; cursor: pointer; transition: all 0.2s ease; box-shadow: 0 1px 2px rgba(0,0,0,0.05); font-size: 13px; user-select: none;">
                    <input type="checkbox" id="bulk-filter-all" checked class="kolchugino-filter-checkbox" style="margin: 0 6px 0 0; cursor: pointer; accent-color: #2271b1;">
                    <label for="bulk-filter-all" class="kolchugino-filter-label" style="cursor: pointer; font-weight: 500; color: #334155; white-space: nowrap;"><?php _e( 'Все', 'kolchugino-map' ); ?></label>
                </div>
            </div>
            <style>
            .kolchugino-filter-item:hover { background: #f8fafc; border-color: #94a3b8; }
            .kolchugino-filter-checkbox { margin: 0 6px 0 0; cursor: pointer; accent-color: #2271b1; }
            .filter-color-box { display: inline-block; width: 10px; height: 10px; border-radius: 50%; margin-right: 6px; border: 1px solid rgba(0,0,0,0.15); flex-shrink: 0; }
            .kolchugino-filter-label { cursor: pointer; font-weight: 500; color: #334155; white-space: nowrap; }
            </style>
            <div style="display:flex; gap:15px; margin-bottom:15px; align-items:center;">
                <button type="button" id="bulk-toggle-mode" class="button button-primary">
                    <span class="dashicons dashicons-plus-alt2" style="vertical-align:text-bottom; margin-right:5px;"></span>
                    <span id="bulk-mode-label"><?php _e( 'Добавить объект', 'kolchugino-map' ); ?></span>
                </button>
                <span id="bulk-mode-status" style="color:#646970; font-style:italic;">
                    <?php _e( 'Кликните по маркеру для редактирования или нажмите кнопку выше для создания нового', 'kolchugino-map' ); ?>
                </span>
            </div>
            <div id="kolchugino-bulk-map" style="width: 100%; height: 80vh; border: 1px solid #ccc; margin-bottom: 15px; background: #f0f0f1;"></div>
            <div id="kolchugino-bulk-popup" class="ol-popup" style="position: absolute; background: #fff; border-radius: 6px; box-shadow: 0 4px 12px rgba(0,0,0,0.15); min-width: 320px; display: none;">
                <button type="button" id="popup-close" class="button" style="position: absolute; top: 8px; right: 8px; padding: 2px 6px; line-height: 1; border: 1px solid #ccc;">&times;</button>
                <h3 id="popup-title" style="margin: 0 0 10px; padding: 10px 15px 0; font-size: 15px;"></h3>
                <form id="bulk-edit-form" style="padding: 0 15px 15px;">
                    <input type="hidden" id="bulk-post-id" name="post_id" value="0" />
                    <p style="margin: 8px 0;"><label><?php _e( 'Название:', 'kolchugino-map' ); ?> <span style="color:red">*</span><br>
                    <input type="text" id="bulk-title" class="widefat" name="title" required placeholder="Обязательно" /></label></p>
                    <p style="margin: 8px 0;"><label><?php _e( 'Категория:', 'kolchugino-map' ); ?><br>
                    <select id="bulk-category" class="widefat" name="category"></select></label></p>
                    <p style="margin: 8px 0;"><label><?php _e( 'Адрес:', 'kolchugino-map' ); ?><br>
                    <input type="text" id="bulk-address" class="widefat" name="address" /></label></p>
                    <p style="margin: 8px 0;"><label><?php _e( 'Телефон:', 'kolchugino-map' ); ?><br>
                    <input type="text" id="bulk-phone" class="widefat" name="phone" /></label></p>
                    <p style="margin: 8px 0;"><label><?php _e( 'Координаты (авто):', 'kolchugino-map' ); ?> <span style="color:red">*</span><br>
                    <div style="display:flex; gap:5px;">
                    <input type="number" step="0.000001" id="bulk-lat" class="widefat" name="lat" readonly placeholder="Широта" />
                    <input type="number" step="0.000001" id="bulk-lng" class="widefat" name="lng" readonly placeholder="Долгота" />
                    </div></label></p>
                    <p style="text-align: right; margin: 10px 0 0;">
                        <button type="button" id="bulk-delete-btn" class="button button-link-delete" style="display:none; float:left;">
                            <span class="dashicons dashicons-trash"></span> <?php _e( 'Удалить', 'kolchugino-map' ); ?>
                        </button>
                        <button type="submit" class="button button-primary" id="bulk-save-btn">
                            <span class="dashicons dashicons-saved" style="vertical-align:text-bottom;"></span>
                            <span id="save-btn-text"><?php _e( 'Сохранить', 'kolchugino-map' ); ?></span>
                        </button>
                    </p>
                    <p id="bulk-error-msg" style="color:#d63638; margin:5px 0 0; display:none;"></p>
                </form>
            </div>
        </div>
        <?php
    }

    public static function ajax_load_objects() {
        check_ajax_referer( 'kolchugino_bulk_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );

        // Принимаем категории как массив
        $categories = isset( $_POST['categories'] ) ? $_POST['categories'] : array();
        if ( is_string( $categories ) ) {
            $categories = array_filter( explode( ',', $categories ) );
        } elseif ( ! is_array( $categories ) ) {
            $categories = array();
        }
        $categories = array_map( 'sanitize_text_field', array_filter( $categories ) );

        $args = array(
            'post_type'      => 'map_object',
            'posts_per_page' => -1,
            'post_status'    => 'publish',
            'orderby'        => 'title',
            'order'          => 'ASC',
        );

        // Точно такая же логика, как в class-ajax-handler.php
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
                // Если массив пуст (сняты все галочки) — возвращаем 0 постов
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

        $posts = get_posts( $args );
        $objects = [];

        // Получаем все категории заранее для оптимизации
        $all_terms = get_terms( [ 'taxonomy' => 'map_category', 'hide_empty' => false ] );
        $terms_by_slug = [];
        if ( ! is_wp_error( $all_terms ) ) {
            foreach ( $all_terms as $term ) {
                $terms_by_slug[ $term->slug ] = $term;
            }
        }

        foreach ( $posts as $post ) {
            $cats = get_the_terms( $post->ID, 'map_category' );
            $category_slug = $cats && ! is_wp_error( $cats ) ? $cats[0]->slug : '';

            // Получаем иконку и цвет из мета-данных категории
            $icon = 'circle';
            $color = '#e74c3c';
            $term = null;

            if ( ! empty( $category_slug ) && isset( $terms_by_slug[ $category_slug ] ) ) {
                $term = $terms_by_slug[ $category_slug ];
                $defaults = isset( KOLCHUGINO_MAP_Taxonomy::CATEGORIES[ $category_slug ] )
                    ? KOLCHUGINO_MAP_Taxonomy::CATEGORIES[ $category_slug ]
                    : array( 'icon' => 'circle', 'color' => '#95a5a6' );

                $meta_icon = get_term_meta( $term->term_id, 'term_icon', true );
                $meta_color = get_term_meta( $term->term_id, 'term_color', true );

                $icon = ! empty( $meta_icon ) ? $meta_icon : $defaults['icon'];
                $color = ! empty( $meta_color ) ? $meta_color : $defaults['color'];
            }

            // Также проверяем индивидуальные настройки маркера объекта
            $obj_icon = get_post_meta( $post->ID, '_map_marker_icon', true );
            $obj_color = get_post_meta( $post->ID, '_map_marker_color', true );
            if ( ! empty( $obj_icon ) ) $icon = $obj_icon;
            if ( ! empty( $obj_color ) ) $color = $obj_color;

            $objects[] = [
                'id'       => $post->ID,
                'title'    => $post->post_title,
                'lat'      => (float) get_post_meta( $post->ID, '_map_lat', true ),
                'lng'      => (float) get_post_meta( $post->ID, '_map_lng', true ),
                'address'  => get_post_meta( $post->ID, '_map_address', true ),
                'phone'    => get_post_meta( $post->ID, '_map_phone', true ),
                'category' => $category_slug,
                'icon'     => $icon,
                'color'    => $color,
                // Добавляем category_meta для совместимости с frontend map.js
                'category_meta' => ! empty( $term ) ? array( 'icon' => $icon, 'color' => $color ) : null,
            ];
        }

        $categories_list = [];
        $terms = get_terms( [ 'taxonomy' => 'map_category', 'hide_empty' => false ] );
        if ( ! is_wp_error( $terms ) ) {
            foreach ( $terms as $term ) {
                $slug = $term->slug;
                $defaults = isset( KOLCHUGINO_MAP_Taxonomy::CATEGORIES[ $slug ] )
                    ? KOLCHUGINO_MAP_Taxonomy::CATEGORIES[ $slug ]
                    : array( 'icon' => 'circle', 'color' => '#95a5a6' );

                $meta_icon = get_term_meta( $term->term_id, 'term_icon', true );
                $meta_color = get_term_meta( $term->term_id, 'term_color', true );

                $categories_list[] = [
                    'slug'  => $term->slug,
                    'name'  => $term->name,
                    'icon'  => ! empty( $meta_icon ) ? $meta_icon : $defaults['icon'],
                    'color' => ! empty( $meta_color ) ? $meta_color : $defaults['color'],
                ];
            }
        }

        wp_send_json_success( [ 'objects' => $objects, 'categories' => $categories_list ] );
    }

    public static function ajax_bulk_action() {
        check_ajax_referer( 'kolchugino_bulk_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized' );

        // === FIX: Обработка удаления объекта ===
        $delete = isset( $_POST['delete'] ) && $_POST['delete'] === true;
        $post_id = intval( $_POST['post_id'] ?? 0 );

        if ( $delete && $post_id > 0 ) {
            if ( get_post_type( $post_id ) === 'map_object' ) {
                wp_delete_post( $post_id, true );
                if ( class_exists( 'KOLCHUGINO_MAP_Settings' ) ) {
                    KOLCHUGINO_MAP_Settings::clear_caches();
                }
                wp_send_json_success( [ 'action' => 'deleted', 'id' => $post_id ] );
            } else {
                wp_send_json_error( 'Объект не найден' );
            }
        }
        // ==========================================

        $post_id   = intval( $_POST['post_id'] ?? 0 );
        $title     = sanitize_text_field( $_POST['title'] ?? '' );
        $lat       = floatval( $_POST['lat'] ?? 0 );
        $lng       = floatval( $_POST['lng'] ?? 0 );
        $address   = sanitize_text_field( $_POST['address'] ?? '' );
        $phone     = sanitize_text_field( $_POST['phone'] ?? '' );
        $category  = sanitize_text_field( $_POST['category'] ?? '' );

        // ИСПРАВЛЕНИЕ: Проверяем наличие icon и color. Если они есть - используем,
        // если нет - берем старые значения из БД, чтобы не затирать их.
        $icon      = ! empty( $_POST['icon'] ) ? sanitize_text_field( $_POST['icon'] ) : get_post_meta( $post_id, '_map_marker_icon', true );
        if ( empty( $icon ) ) $icon = 'circle'; // Дефолт, если совсем ничего нет

        $color     = ! empty( $_POST['color'] ) ? sanitize_hex_color( $_POST['color'] ) : get_post_meta( $post_id, '_map_marker_color', true );
        if ( empty( $color ) ) $color = '#e74c3c'; // Дефолт, если совсем ничего нет

        if ( empty( $title ) ) wp_send_json_error( __( 'Поле "Название" обязательно', 'kolchugino-map' ) );
        if ( $lat == 0 || $lng == 0 ) wp_send_json_error( __( 'Координаты обязательны (кликните на карту или перетащите маркер)', 'kolchugino-map' ) );

        $meta = [
            '_map_lat' => $lat,
            '_map_lng' => $lng,
            '_map_address' => $address,
            '_map_phone' => $phone,
            '_map_marker_icon' => $icon,
            '_map_marker_color' => $color
        ];

        if ( $post_id > 0 && get_post_type( $post_id ) === 'map_object' ) {
            wp_update_post( [ 'ID' => $post_id, 'post_title' => $title ] );
            foreach ( $meta as $key => $val ) update_post_meta( $post_id, $key, $val );
            if ( $category ) {
                $term = get_term_by( 'slug', $category, 'map_category' );
                if ( $term ) wp_set_object_terms( $post_id, $term->term_id, 'map_category' );
            }
            // === FIX: Clear map object cache after bulk save ===
            if ( class_exists( 'KOLCHUGINO_MAP_Settings' ) ) {
                KOLCHUGINO_MAP_Settings::clear_caches();
            }
            delete_transient( 'kolchugino_map_objects_' . $_POST['categories'] );
            wp_send_json_success( [ 'action' => 'updated', 'id' => $post_id ] );
        } else {
            $new_id = wp_insert_post( [ 'post_title' => $title, 'post_type' => 'map_object', 'post_status' => 'publish' ] );
            if ( is_wp_error( $new_id ) ) wp_send_json_error( $new_id->get_error_message() );
            foreach ( $meta as $key => $val ) update_post_meta( $new_id, $key, $val );
            if ( $category ) {
                $term = get_term_by( 'slug', $category, 'map_category' );
                if ( $term ) wp_set_object_terms( $new_id, $term->term_id, 'map_category' );
            }
            // === FIX: Clear map object cache after bulk save ===
            if ( class_exists( 'KOLCHUGINO_MAP_Settings' ) ) {
                KOLCHUGINO_MAP_Settings::clear_caches();
            }
            delete_transient( 'kolchugino_map_objects_' . $_POST['categories'] );
            wp_send_json_success( [ 'action' => 'created', 'id' => $new_id ] );
        }
    }
}
KOLCHUGINO_MAP_Bulk_Editor::init();
