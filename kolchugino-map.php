<?php
/**
 * Plugin Name: Кольчугино — Туристическая карта
 * Plugin URI:  https://kolchugino-map.local
 * Description: Интерактивная туристическая карта Кольчугинского района с достопримечательностями, кафе, магазинами и гостиницами.
 * Version:     1.7.53
 * Author:      Your Name
 * License:     GPL v2 or later
 * Text Domain: kolchugino-map
 * Domain Path: /languages
 */

// Защита от прямого доступа
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Защита от повторной инициализации
if ( ! defined( 'KOLCHUGINO_MAP_INITIALIZED' ) ) {
    define( 'KOLCHUGINO_MAP_INITIALIZED', true );

    // Константы плагина
    define( 'KOLCHUGINO_MAP_VERSION', '1.7.53' );
    define( 'KOLCHUGINO_MAP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
    define( 'KOLCHUGINO_MAP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
    define( 'KOLCHUGINO_MAP_CENTER_LAT', 56.294425 );
    define( 'KOLCHUGINO_MAP_CENTER_LNG', 39.375751 );
    define( 'KOLCHUGINO_MAP_DEFAULT_ZOOM', 13 );

    // === Вспомогательная функция для безопасного подключения ===
    function kolchugino_map_load_file( $file ) {
        $path = KOLCHUGINO_MAP_PLUGIN_DIR . $file;
        if ( file_exists( $path ) ) {
            require_once $path;
        } else {
            if ( function_exists( 'kolchugino_log' ) ) {
                kolchugino_log()->error( 'File not found: ' . $file );
            }
        }
    }

    // Подключение файлов (порядок важен!)
    kolchugino_map_load_file( 'includes/class-logger.php' );
    kolchugino_map_load_file( 'includes/class-post-type.php' );
    kolchugino_map_load_file( 'includes/class-taxonomy.php' );
    kolchugino_map_load_file( 'includes/class-metabox.php' );
    kolchugino_map_load_file( 'includes/class-settings.php' );      // <-- сначала настройки
    kolchugino_map_load_file( 'includes/class-ajax-handler.php' );
    kolchugino_map_load_file( 'includes/class-shortcode.php' );   // <-- потом шорткод
    kolchugino_map_load_file( 'includes/class-export.php' );
    kolchugino_map_load_file( 'includes/class-bulk-editor.php' );    

    // Инициализация
    function kolchugino_map_init() {
        load_plugin_textdomain( 'kolchugino-map', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );

        // Инициализация классов
        if ( class_exists( 'KOLCHUGINO_MAP_Post_Type' ) ) {
            new KOLCHUGINO_MAP_Post_Type();
        }
        if ( class_exists( 'KOLCHUGINO_MAP_Taxonomy' ) ) {
            new KOLCHUGINO_MAP_Taxonomy();
        }
        if ( class_exists( 'KOLCHUGINO_MAP_MetaBox' ) ) {
            new KOLCHUGINO_MAP_MetaBox();
        }
        if ( class_exists( 'KOLCHUGINO_MAP_Ajax_Handler' ) ) {
            KOLCHUGINO_MAP_Ajax_Handler::init();
        }
        if ( class_exists( 'KOLCHUGINO_MAP_Export' ) ) {
            KOLCHUGINO_MAP_Export::init();
        }
        if ( class_exists( 'KOLCHUGINO_MAP_Settings' ) ) {
            KOLCHUGINO_MAP_Settings::init();
        }
        // Шорткод инициализируется сам внутри своего файла (внизу ::init()),
        // поэтому new KOLCHUGINO_MAP_Shortcode() здесь не нужен!

        // Логируем версию плагина
        if ( function_exists( 'kolchugino_log' ) ) {
            kolchugino_log()->info( 'Plugin initialized', array(
                'version'   => KOLCHUGINO_MAP_VERSION,
                'file_path' => __FILE__
            ) );
        }
    }
    add_action( 'plugins_loaded', 'kolchugino_map_init', 1 );

    // Активация плагина
    function kolchugino_map_activate() {
        flush_rewrite_rules();
        if ( function_exists( 'kolchugino_log' ) ) {
            kolchugino_log()->notice( 'Plugin activated', array( 'version' => KOLCHUGINO_MAP_VERSION ) );
        }
    }
    register_activation_hook( __FILE__, 'kolchugino_map_activate' );

    // Деактивация плагина
    function kolchugino_map_deactivate() {
        flush_rewrite_rules();
        if ( function_exists( 'kolchugino_log' ) ) {
            kolchugino_log()->notice( 'Plugin deactivated' );
        }
    }
    register_deactivation_hook( __FILE__, 'kolchugino_map_deactivate' );
    
    // Очистка при удалении
    function kolchugino_map_uninstall() {
        if ( function_exists( 'kolchugino_log' ) ) {
            kolchugino_log()->warning( 'Plugin uninstalled - cleaning up logs' );
        }
        delete_option( 'kolchugino_map_settings' );
        delete_option( 'kolchugino_map_log_level' );
    }
    register_uninstall_hook( __FILE__, 'kolchugino_map_uninstall' );
}
