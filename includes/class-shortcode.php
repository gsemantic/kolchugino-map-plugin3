<?php
/**
 * Шорткод для отображения интерактивной карты Кольчугино
 *
 * @package KolchuginoMap
 * @version 1.7.35
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class KOLCHUGINO_MAP_Shortcode {
    public static function init() {
        add_shortcode( 'kolchugino_map', array( __CLASS__, 'render_map' ) );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_frontend_scripts' ) );
    }

    /**
     * Исправленный метод нормализации URL тайлов.
     * Преобразует относительные пути в абсолютные, добавляя домен сайта.
     */
    private static function normalize_tiles_url( $url ) {
        if ( empty( $url ) ) return '';
        
        // Убираем шаблон тайлов, если он уже есть
        $url = preg_replace( '#/?\{z\}/\{x\}/\{y\}\.pbf$#i', '', $url );
        $url = untrailingslashit( $url );

        // 🛠 КРИТИЧНОЕ ИСПРАВЛЕНИЕ:
        // Если путь относительный, делаем его абсолютным относительно корня сайта
        if ( ! preg_match( '#^https?://#i', $url ) ) {
            $url = untrailingslashit( home_url( '/' ) ) . '/' . ltrim( $url, '/' );
        }

        return $url;
    }

    public static function enqueue_frontend_scripts() {
        if ( ! self::should_load_assets() ) return;

        $plugin_url = KOLCHUGINO_MAP_PLUGIN_URL;
        $version    = KOLCHUGINO_MAP_VERSION;

        wp_enqueue_style( 'openlayers-css', $plugin_url . 'assets/vendor/openlayers/ol.css', array(), '10.3.1' );
        wp_enqueue_script( 'openlayers-js', $plugin_url . 'assets/vendor/openlayers/ol.js', array(), '10.3.1', true );
        
        wp_enqueue_script( 'kolchugino-tile-theme', $plugin_url . 'assets/js/tile-theme.js', array(), $version, true );
        wp_enqueue_script( 'kolchugino-commercial-filters', $plugin_url . 'assets/js/commercial-filters.js', array(), $version, true );
        wp_enqueue_script( 'kolchugino-tile-styles', $plugin_url . 'assets/js/tile-styles.js', array( 'kolchugino-tile-theme', 'kolchugino-commercial-filters' ), $version, true );
        wp_enqueue_script( 'kolchugino-map-js', $plugin_url . 'assets/js/map.js', array( 'jquery', 'openlayers-js', 'kolchugino-tile-styles' ), $version, true );

        // Читаем настройки
        $settings = class_exists( 'KOLCHUGINO_MAP_Settings' ) ? KOLCHUGINO_MAP_Settings::get_settings() : array();

        // Нормализуем URL тайлов
        $raw_tiles_url = $settings['offline_tiles_url'] ?? '';
        $normalized_tiles_url = self::normalize_tiles_url( $raw_tiles_url );

        // 📊 Логируем для проверки в debug.log (если включено)
        if ( function_exists( 'kolchugino_log' ) ) {
            kolchugino_log()->info( 'Tiles URL processed', array(
                'raw'        => $raw_tiles_url,
                'normalized' => $normalized_tiles_url
            ) );
        }

        wp_localize_script( 'kolchugino-map-js', 'kolchuginoMapData', array(
            'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
            'nonce'         => wp_create_nonce( 'kolchugino_map_nonce' ),
            'centerLat'     => floatval( $settings['center_lat'] ?? KOLCHUGINO_MAP_CENTER_LAT ),
            'centerLng'     => floatval( $settings['center_lng'] ?? KOLCHUGINO_MAP_CENTER_LNG ),
            'defaultZoom'   => intval( $settings['default_zoom'] ?? KOLCHUGINO_MAP_DEFAULT_ZOOM ),
            'minZoom'       => intval( $settings['min_zoom'] ?? 10 ),
            'maxZoom'       => intval( $settings['max_zoom'] ?? 15 ),
            'tilesUrl'      => $normalized_tiles_url,
            'hasTiles'      => ! empty( $settings['offline_tiles_url'] ),
            'autoFit'       => (bool) ( $settings['auto_fit'] ?? true ),
            'uiSettings'    => array(
                'show_search'        => (bool) ( $settings['show_search'] ?? true ),
                'show_print'         => (bool) ( $settings['show_print'] ?? true ),
                'show_offline'       => (bool) ( $settings['show_offline'] ?? true ),
                'show_filters'       => (bool) ( $settings['show_filters'] ?? true ),
                'visible_categories' => array_filter( (array) ( $settings['visible_categories'] ?? array() ) ),
                'default_categories' => array_filter( (array) ( $settings['default_categories'] ?? array() ) ),
            ),
            'i18n'    => array(
                'error'     => __( 'Произошла ошибка при загрузке карты', 'kolchugino-map' ),
                'noResults' => __( 'Объекты не найдены', 'kolchugino-map' ),
                'loading'   => __( 'Загрузка...', 'kolchugino-map' ),
                'noTiles'   => __( 'Оффлайн тайлы не настроены', 'kolchugino-map' ),
                'search'    => __( 'Поиск...', 'kolchugino-map' ),
            ),
            'version' => $version,
        ) );

        wp_enqueue_style( 'kolchugino-map-css', $plugin_url . 'assets/css/map.css', array( 'openlayers-css' ), $version );
    }

    private static function should_load_assets() {
        if ( is_singular() ) {
            global $post;
            if ( $post && has_shortcode( $post->post_content, 'kolchugino_map' ) ) return true;
        }
        if ( is_singular( 'map_object' ) ) return true;

        $queried_object = get_queried_object();
        return $queried_object && isset( $queried_object->post_content ) && has_shortcode( $queried_object->post_content, 'kolchugino_map' );
    }

    public static function render_map( $atts = array() ) {
        if ( ! is_array( $atts ) ) $atts = array();

        // Атрибуты шорткода (null = использовать настройки админки)
        $atts = shortcode_atts( array(
            'height'       => '600',
            'show_filters' => null,
            'show_search'  => null,
            'show_print'   => null,
            'show_offline' => null,
            'category'     => '',
            'class'        => '',
        ), $atts, 'kolchugino_map' );

        // Загружаем настройки админки
        $admin = class_exists( 'KOLCHUGINO_MAP_Settings' ) ? KOLCHUGINO_MAP_Settings::get_settings() : array();

        // Логика: атрибут шорткода > настройка админки > true (по умолчанию)
        $show_search  = $atts['show_search']  !== null ? filter_var( $atts['show_search'],  FILTER_VALIDATE_BOOLEAN ) : (bool) ( $admin['show_search'] ?? true );
        $show_print   = $atts['show_print']   !== null ? filter_var( $atts['show_print'],   FILTER_VALIDATE_BOOLEAN ) : (bool) ( $admin['show_print'] ?? true );
        $show_offline = $atts['show_offline'] !== null ? filter_var( $atts['show_offline'], FILTER_VALIDATE_BOOLEAN ) : (bool) ( $admin['show_offline'] ?? true );
        $show_filters = $atts['show_filters'] !== null ? filter_var( $atts['show_filters'], FILTER_VALIDATE_BOOLEAN ) : (bool) ( $admin['show_filters'] ?? true );

        $height      = absint( $atts['height'] );
        if ( $height < 200 ) $height = 400;
        if ( $height > 2000 ) $height = 2000;

        $extra_class = sanitize_html_class( $atts['class'] );

        ob_start();
        ?>
        <div id="kolchugino-map-container" class="kolchugino-map-wrapper <?php echo esc_attr( $extra_class ); ?>" data-height="<?php echo esc_attr( $height ); ?>">
            <?php if ( $show_search || $show_filters || $show_print || $show_offline ) : ?>
            <div class="kolchugino-map-controls">
                <?php if ( $show_search ) : ?>
                <div class="kolchugino-map-search">
                    <label for="kolchugino-map-search-input" class="screen-reader-text"><?php _e( 'Поиск объектов', 'kolchugino-map' ); ?></label>
                    <input type="search" id="kolchugino-map-search-input" placeholder="<?php esc_attr_e( 'Поиск...', 'kolchugino-map' ); ?>" class="kolchugino-search-input" aria-label="<?php esc_attr_e( 'Поиск объектов на карте', 'kolchugino-map' ); ?>" />
                    <button type="button" id="kolchugino-map-search-btn" class="kolchugino-search-btn" aria-label="<?php esc_attr_e( 'Выполнить поиск', 'kolchugino-map' ); ?>"><span class="dashicons dashicons-search" aria-hidden="true"></span></button>
                </div>
                <?php endif; ?>
                
                <?php if ( $show_filters ) : ?>
                <div class="kolchugino-map-filters">
                    <label for="kolchugino-filter-select" class="screen-reader-text"><?php _e( 'Фильтр по категории', 'kolchugino-map' ); ?></label>
                    <div id="kolchugino-map-filters-container"></div>
                </div>
                <?php endif; ?>

                <div class="kolchugino-map-actions">
                    <?php if ( $show_print ) : ?>
                    <button type="button" id="kolchugino-map-print-btn" class="kolchugino-action-btn" title="<?php esc_attr_e( 'Версия для печати', 'kolchugino-map' ); ?>" aria-label="<?php esc_attr_e( 'Печать карты', 'kolchugino-map' ); ?>"><span class="dashicons dashicons-printer" aria-hidden="true"></span></button>
                    <?php endif; ?>
                    
                    <?php if ( $show_offline ) : ?>
                    <button type="button" id="kolchugino-map-offline-btn" class="kolchugino-action-btn" title="<?php esc_attr_e( 'Оффлайн режим', 'kolchugino-map' ); ?>" aria-label="<?php esc_attr_e( 'Переключить режим карты', 'kolchugino-map' ); ?>"><span class="dashicons dashicons-download" aria-hidden="true"></span></button>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <div id="kolchugino-map" style="height: <?php echo esc_attr( $height ); ?>px;" role="application" aria-label="<?php esc_attr_e( 'Интерактивная карта Кольчугино', 'kolchugino-map' ); ?>">
                <div id="kolchugino-popup" class="ol-popup" role="dialog" aria-hidden="true">
                    <a href="#" id="popup-closer" class="popup-closer" aria-label="<?php esc_attr_e( 'Закрыть', 'kolchugino-map' ); ?>">&times;</a>
                    <div id="popup-content"></div>
                </div>
            </div>

            <?php if ( $show_filters ) : ?>
            <div id="kolchugino-map-legend" class="kolchugino-map-legend">
                <h4><?php _e( 'Легенда', 'kolchugino-map' ); ?></h4>
                <div id="kolchugino-map-legend-container" role="list"></div>
            </div>
            <?php endif; ?>

            <div id="kolchugino-map-loader" class="kolchugino-map-loader" aria-live="polite">
                <div class="kolchugino-loader-spinner" role="status"><span class="screen-reader-text"><?php _e( 'Загрузка...', 'kolchugino-map' ); ?></span></div>
                <p><?php _e( 'Загрузка карты...', 'kolchugino-map' ); ?></p>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}

KOLCHUGINO_MAP_Shortcode::init();
