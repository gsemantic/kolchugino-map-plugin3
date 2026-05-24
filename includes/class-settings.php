<?php
/**
* Настройки плагина Кольчугино Карта
*/
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class KOLCHUGINO_MAP_Settings {
	const OPTION_NAME = 'kolchugino_map_settings';
	private static $defaults = array(
		'center_lat'        => 56.294425,
		'center_lng'        => 39.375751,
		'default_zoom'      => 13,
		'min_zoom'          => 10,
		'max_zoom'          => 18,
		'auto_fit'          => true,
		'offline_tiles_url' => '',
		'tiles_cache_path'  => '',
		'export_path'       => '',
		'api_endpoint'      => '',
		'enable_logging'    => false,
		'log_level'         => 'warning',
		'cache_duration'    => 300,
		'rtl_support'       => false,
		'accessibility'     => true,
		// Новые настройки интерфейса
		'show_search'       => true,
		'show_print'        => true,
		'show_offline'      => true,
		'show_filters'      => true,
		'visible_categories'=> array(),
		'default_categories'=> array(),
	);
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_settings_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		add_action( 'update_option_' . self::OPTION_NAME, array( __CLASS__, 'on_settings_updated' ), 10, 2 );
	}
	public static function add_settings_page() {
		add_submenu_page(
			'edit.php?post_type=map_object',
			__( 'Настройки карты Кольчугино', 'kolchugino-map' ),
			__( 'Настройки', 'kolchugino-map' ),
			'manage_options',
			'kolchugino-map-settings',
			array( __CLASS__, 'render_settings_page' )
		);
	}
	public static function register_settings() {
		register_setting(
			self::OPTION_NAME . '_group',
			self::OPTION_NAME,
			array(
				'type'              => 'object',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => self::$defaults,
				'show_in_rest'      => true,
			)
		);
		// === Секция карты ===
		add_settings_section( 'kolchugino_section_map', __( 'Параметры карты', 'kolchugino-map' ), array( __CLASS__, 'render_section_map' ), 'kolchugino-map-settings' );
		add_settings_field( 'center_lat', __( 'Широта центра', 'kolchugino-map' ), array( __CLASS__, 'render_field_coordinate' ), 'kolchugino-map-settings', 'kolchugino_section_map', array( 'label_for' => 'center_lat', 'type' => 'lat' ) );
		add_settings_field( 'center_lng', __( 'Долгота центра', 'kolchugino-map' ), array( __CLASS__, 'render_field_coordinate' ), 'kolchugino-map-settings', 'kolchugino_section_map', array( 'label_for' => 'center_lng', 'type' => 'lng' ) );
		add_settings_field( 'default_zoom', __( 'Масштаб по умолчанию', 'kolchugino-map' ), array( __CLASS__, 'render_field_zoom' ), 'kolchugino-map-settings', 'kolchugino_section_map', array( 'label_for' => 'default_zoom' ) );
		add_settings_field( 'zoom_range', __( 'Диапазон зума', 'kolchugino-map' ), array( __CLASS__, 'render_field_zoom_range' ), 'kolchugino-map-settings', 'kolchugino_section_map', array( 'label_for' => 'min_zoom' ) );
		add_settings_field( 'auto_fit', __( 'Авто-масштабирование', 'kolchugino-map' ), array( __CLASS__, 'render_field_checkbox' ), 'kolchugino-map-settings', 'kolchugino_section_map', array( 'label_for' => 'auto_fit', 'description' => __( 'Автоматически подбирать масштаб под отображаемые объекты', 'kolchugino-map' ) ) );
		// === Секция путей ===
		add_settings_section( 'kolchugino_section_paths', __( 'Пути и ресурсы', 'kolchugino-map' ), array( __CLASS__, 'render_section_paths' ), 'kolchugino-map-settings' );
		add_settings_field( 'offline_tiles_url', __( 'URL оффлайн-тайлов', 'kolchugino-map' ), array( __CLASS__, 'render_field_url' ), 'kolchugino-map-settings', 'kolchugino_section_paths', array( 'label_for' => 'offline_tiles_url', 'placeholder' => 'https://example.com/tiles/{z}/{x}/{y}.pbf', 'description' => __( 'Путь к векторным тайлам для оффлайн-режима. Используйте переменные {z}, {x}, {y}.', 'kolchugino-map' ) ) );
		add_settings_field( 'tiles_cache_path', __( 'Путь к кэшу тайлов', 'kolchugino-map' ), array( __CLASS__, 'render_field_path' ), 'kolchugino-map-settings', 'kolchugino_section_paths', array( 'label_for' => 'tiles_cache_path', 'placeholder' => '/wp-content/uploads/kolchugino-tiles/', 'description' => __( 'Локальный путь для хранения кэша тайлов. Оставьте пустым для использования пути по умолчанию.', 'kolchugino-map' ) ) );
		add_settings_field( 'export_path', __( 'Путь для экспорта', 'kolchugino-map' ), array( __CLASS__, 'render_field_path' ), 'kolchugino-map-settings', 'kolchugino_section_paths', array( 'label_for' => 'export_path', 'placeholder' => '/wp-content/uploads/kolchugino-exports/', 'description' => __( 'Директория для сохранения файлов экспорта (GeoJSON, CSV).', 'kolchugino-map' ) ) );
		add_settings_field( 'api_endpoint', __( 'API Endpoint', 'kolchugino-map' ), array( __CLASS__, 'render_field_url' ), 'kolchugino-map-settings', 'kolchugino_section_paths', array( 'label_for' => 'api_endpoint', 'placeholder' => 'https://api.example.com/v1/', 'description' => __( 'Базовый URL для внешних API-запросов (геокодирование, поиск).', 'kolchugino-map' ) ) );
		// === Секция поведения ===
		add_settings_section( 'kolchugino_section_behavior', __( 'Поведение и производительность', 'kolchugino-map' ), array( __CLASS__, 'render_section_behavior' ), 'kolchugino-map-settings' );
		add_settings_field( 'enable_logging', __( 'Включить логирование', 'kolchugino-map' ), array( __CLASS__, 'render_field_checkbox' ), 'kolchugino-map-settings', 'kolchugino_section_behavior', array( 'label_for' => 'enable_logging' ) );
		add_settings_field( 'log_level', __( 'Уровень логирования', 'kolchugino-map' ), array( __CLASS__, 'render_field_select' ), 'kolchugino-map-settings', 'kolchugino_section_behavior', array( 'label_for' => 'log_level', 'options' => array( 'emergency' => __( 'Только критические', 'kolchugino-map' ), 'error' => __( 'Ошибки', 'kolchugino-map' ), 'warning' => __( 'Предупреждения (по умолчанию)', 'kolchugino-map' ), 'info' => __( 'Информация', 'kolchugino-map' ), 'debug' => __( 'Отладка', 'kolchugino-map' ) ) ) );
		add_settings_field( 'cache_duration', __( 'Время кэширования', 'kolchugino-map' ), array( __CLASS__, 'render_field_cache' ), 'kolchugino-map-settings', 'kolchugino_section_behavior', array( 'label_for' => 'cache_duration' ) );
		// === Секция интерфейса (НОВАЯ) ===
		add_settings_section( 'kolchugino_section_interface', __( '🎛 Интерфейс и категории', 'kolchugino-map' ), array( __CLASS__, 'render_section_interface' ), 'kolchugino-map-settings' );
		add_settings_field( 'show_search', __( 'Показать поиск', 'kolchugino-map' ), array( __CLASS__, 'render_field_checkbox' ), 'kolchugino-map-settings', 'kolchugino_section_interface', array( 'label_for' => 'show_search' ) );
		add_settings_field( 'show_print', __( 'Показать кнопку печати', 'kolchugino-map' ), array( __CLASS__, 'render_field_checkbox' ), 'kolchugino-map-settings', 'kolchugino_section_interface', array( 'label_for' => 'show_print' ) );
		add_settings_field( 'show_offline', __( 'Показать переключатель оффлайн', 'kolchugino-map' ), array( __CLASS__, 'render_field_checkbox' ), 'kolchugino-map-settings', 'kolchugino_section_interface', array( 'label_for' => 'show_offline' ) );
		add_settings_field( 'show_filters', __( 'Показать фильтры категорий', 'kolchugino-map' ), array( __CLASS__, 'render_field_checkbox' ), 'kolchugino-map-settings', 'kolchugino_section_interface', array( 'label_for' => 'show_filters' ) );
		add_settings_field( 'visible_categories', __( 'Видимые категории', 'kolchugino-map' ), array( __CLASS__, 'render_field_categories' ), 'kolchugino-map-settings', 'kolchugino_section_interface', array( 'label_for' => 'visible_categories', 'mode' => 'visible' ) );
		add_settings_field( 'default_categories', __( 'Включены по умолчанию', 'kolchugino-map' ), array( __CLASS__, 'render_field_categories' ), 'kolchugino-map-settings', 'kolchugino_section_interface', array( 'label_for' => 'default_categories', 'mode' => 'default' ) );
		// === Секция UI (старая, оставляем для совместимости) ===
		add_settings_section( 'kolchugino_section_ui', __( 'Дополнительно', 'kolchugino-map' ), array( __CLASS__, 'render_section_ui' ), 'kolchugino-map-settings' );
		add_settings_field( 'rtl_support', __( 'Поддержка RTL', 'kolchugino-map' ), array( __CLASS__, 'render_field_checkbox' ), 'kolchugino-map-settings', 'kolchugino_section_ui', array( 'label_for' => 'rtl_support', 'description' => __( 'Включить поддержку языков с письмом справа-налево', 'kolchugino-map' ) ) );
		add_settings_field( 'accessibility', __( 'Доступность (a11y)', 'kolchugino-map' ), array( __CLASS__, 'render_field_checkbox' ), 'kolchugino-map-settings', 'kolchugino_section_ui', array( 'label_for' => 'accessibility', 'description' => __( 'Добавить ARIA-атрибуты и поддержку скринридеров', 'kolchugino-map' ) ) );
	}
	public static function sanitize_settings( $input ) {
		$output = self::get_settings();
		$output['center_lat'] = self::sanitize_coordinate( $input['center_lat'] ?? $output['center_lat'], 'lat' );
		$output['center_lng'] = self::sanitize_coordinate( $input['center_lng'] ?? $output['center_lng'], 'lng' );
		$output['default_zoom'] = absint( $input['default_zoom'] ?? $output['default_zoom'] );
		$output['default_zoom'] = self::clamp( $output['default_zoom'], 1, 22 );
		$output['min_zoom'] = absint( $input['min_zoom'] ?? $output['min_zoom'] );
		$output['max_zoom'] = absint( $input['max_zoom'] ?? $output['max_zoom'] );
		if ( $output['min_zoom'] > $output['max_zoom'] ) { $output['min_zoom'] = $output['max_zoom']; }
		$output['min_zoom'] = self::clamp( $output['min_zoom'], 0, $output['max_zoom'] );
		$output['max_zoom'] = self::clamp( $output['max_zoom'], $output['min_zoom'], 22 );
		$output['auto_fit'] = ! empty( $input['auto_fit'] );
		$output['offline_tiles_url'] = self::sanitize_tiles_url( $input['offline_tiles_url'] ?? '' );
		$output['tiles_cache_path']  = self::sanitize_path( $input['tiles_cache_path'] ?? '' );
		$output['export_path']       = self::sanitize_path( $input['export_path'] ?? '' );
		$output['api_endpoint']      = self::sanitize_api_url( $input['api_endpoint'] ?? '' );
		$output['enable_logging'] = ! empty( $input['enable_logging'] );
		$output['log_level'] = in_array( $input['log_level'] ?? 'warning', array( 'emergency', 'error', 'warning', 'info', 'debug' ) ) ? $input['log_level'] : 'warning';
		$output['cache_duration'] = absint( $input['cache_duration'] ?? 300 );
		$output['cache_duration'] = self::clamp( $output['cache_duration'], 60, 86400 );
		$output['rtl_support']   = ! empty( $input['rtl_support'] );
		$output['accessibility'] = ! empty( $input['accessibility'] );
		// Санитизация новых полей
		$output['show_search']  = ! empty( $input['show_search'] );
		$output['show_print']   = ! empty( $input['show_print'] );
		$output['show_offline'] = ! empty( $input['show_offline'] );
		$output['show_filters'] = ! empty( $input['show_filters'] );
		$output['visible_categories'] = array_map( 'sanitize_text_field', array_filter( $input['visible_categories'] ?? array() ) );
		$output['default_categories'] = array_map( 'sanitize_text_field', array_filter( $input['default_categories'] ?? array() ) );
		return $output;
	}
	private static function sanitize_coordinate( $value, $type ) {
		$value = floatval( $value );
		return $type === 'lat' ? self::clamp( $value, -90, 90 ) : self::clamp( $value, -180, 180 );
	}
	private static function sanitize_tiles_url( $url ) {
		if ( empty( $url ) ) return '';
		$placeholders = array( '{z}', '{x}', '{y}' );
		$temp_tokens  = array( '__Z__', '__X__', '__Y__' );
		$url = str_replace( $placeholders, $temp_tokens, $url );
		$url = esc_url_raw( $url );
		$url = str_replace( $temp_tokens, $placeholders, $url );
		if ( $url && ! preg_match( '/\{[zxy]\}/', $url ) ) {
			add_settings_error( 'kolchugino_map_settings', 'invalid_tiles_url', __( 'URL тайлов должен содержать переменные {z}, {x}, {y}', 'kolchugino-map' ), 'error' );
			return '';
		}
		return $url;
	}
	private static function sanitize_path( $path ) {
		if ( empty( $path ) ) return '';
		$path = wp_normalize_path( $path );
		$path = rtrim( $path, '/\\' );
		if ( ! preg_match( '#^([a-zA-Z]:)?[/\\\\]#', $path ) ) {
			$path = wp_normalize_path( ABSPATH . $path );
		}
		$upload_dir = wp_upload_dir();
		$allowed_base = wp_normalize_path( $upload_dir['basedir'] );
		if ( strpos( $path, $allowed_base ) !== 0 ) {
			add_settings_error( 'kolchugino_map_settings', 'invalid_path', sprintf( __( 'Путь должен находиться внутри %s', 'kolchugino-map' ), $allowed_base ), 'error' );
			return '';
		}
		if ( ! wp_mkdir_p( $path ) ) {
			add_settings_error( 'kolchugino_map_settings', 'path_not_writable', __( 'Не удалось создать или записать в указанную директорию', 'kolchugino-map' ), 'error' );
			return '';
		}
		return trailingslashit( $path );
	}
	private static function sanitize_api_url( $url ) {
		if ( empty( $url ) ) return '';
		$url = esc_url_raw( $url );
		if ( $url && strpos( $url, 'https://' ) !== 0 ) {
			add_settings_error( 'kolchugino_map_settings', 'api_url_not_https', __( 'API endpoint должен использовать HTTPS', 'kolchugino-map' ), 'warning' );
		}
		return $url;
	}
	private static function clamp( $value, $min, $max ) { return max( $min, min( $value, $max ) ); }
	public static function get_settings( $key = null ) {
		$settings = wp_parse_args( get_option( self::OPTION_NAME, array() ), self::$defaults );
		return $key !== null ? ( $settings[ $key ] ?? self::$defaults[ $key ] ?? null ) : $settings;
	}
	public static function get_center() { return array( 'lat' => floatval( self::get_settings( 'center_lat' ) ), 'lng' => floatval( self::get_settings( 'center_lng' ) ) ); }
	public static function get_default_zoom() { return absint( self::get_settings( 'default_zoom' ) ); }
	public static function get_min_zoom() { return absint( self::get_settings( 'min_zoom' ) ); }
	public static function get_max_zoom() { return absint( self::get_settings( 'max_zoom' ) ); }
	public static function get_frontend_config() {
		$settings = self::get_settings();
		return array(
			'center_lat'        => floatval( $settings['center_lat'] ),
			'center_lng'        => floatval( $settings['center_lng'] ),
			'default_zoom'      => intval( $settings['default_zoom'] ),
			'min_zoom'          => intval( $settings['min_zoom'] ),
			'max_zoom'          => intval( $settings['max_zoom'] ),
			'auto_fit'          => (bool) $settings['auto_fit'],
			'offline_tiles_url' => $settings['offline_tiles_url'],
			'rtl_support'       => (bool) $settings['rtl_support'],
			'accessibility'     => (bool) $settings['accessibility'],
			'show_search'       => (bool) $settings['show_search'],
			'show_print'        => (bool) $settings['show_print'],
			'show_offline'      => (bool) $settings['show_offline'],
			'show_filters'      => (bool) $settings['show_filters'],
			'visible_categories'=> array_filter( (array) $settings['visible_categories'] ),
			'default_categories'=> array_filter( (array) $settings['default_categories'] ),
		);
	}
	// === Рендеры полей ===
	public static function render_section_interface() { ?>
		<p class="description"><?php _e( 'Управляйте видимостью элементов управления и фильтрами категорий на фронтенде.', 'kolchugino-map' ); ?></p>
	<?php }
	public static function render_section_ui() { ?>
		<p class="description"><?php _e( 'Настройки интерфейса: поддержка языков, доступность, стили.', 'kolchugino-map' ); ?></p>
	<?php }
	public static function render_section_map() { ?>
		<p class="description"><?php _e( 'Настройте центральные координаты и параметры масштабирования карты.', 'kolchugino-map' ); ?></p>
	<?php }
	public static function render_field_coordinate( $args ) {
		$options = self::get_settings(); $value = $options[ $args['label_for'] ]; $type = $args['type'];
		$step = $type === 'lat' ? '0.000001' : '0.000001'; $min = $type === 'lat' ? '-90' : '-180'; $max = $type === 'lat' ? '90' : '180'; ?>
		<input type="number" id="<?php echo esc_attr( $args['label_for'] ); ?>" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[<?php echo esc_attr( $args['label_for'] ); ?>]" value="<?php echo esc_attr( $value ); ?>" step="<?php echo esc_attr( $step ); ?>" min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>" class="regular-text code" />
		<p class="description"><?php echo $type === 'lat' ? __( 'Широта: от -90° (юг) до +90° (север)', 'kolchugino-map' ) : __( 'Долгота: от -180° (запад) до +180° (восток)', 'kolchugino-map' ); ?></p>
	<?php }
	public static function render_field_zoom( $args ) {
		$options = self::get_settings(); $value = intval( $options[ $args['label_for'] ] ); ?>
		<input type="range" id="<?php echo esc_attr( $args['label_for'] ); ?>" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[<?php echo esc_attr( $args['label_for'] ); ?>]" value="<?php echo esc_attr( $value ); ?>" min="1" max="22" step="1" class="wp-slider" oninput="this.nextElementSibling.value = this.value" />
		<output><?php echo esc_html( $value ); ?></output>
		<p class="description"><?php _e( 'Уровень зума при загрузке карты (1 = весь мир, 18 = здания).', 'kolchugino-map' ); ?></p>
	<?php }
	public static function render_field_zoom_range( $args ) {
		$options = self::get_settings(); $min = intval( $options['min_zoom'] ); $max = intval( $options['max_zoom'] ); ?>
		<fieldset><legend class="screen-reader-text"><?php _e( 'Диапазон зума', 'kolchugino-map' ); ?></legend>
		<label><?php _e( 'Мин:', 'kolchugino-map' ); ?> <input type="number" id="min_zoom" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[min_zoom]" value="<?php echo esc_attr( $min ); ?>" min="0" max="22" class="small-text code" /></label>
		<span style="margin: 0 10px;">—</span>
		<label><?php _e( 'Макс:', 'kolchugino-map' ); ?> <input type="number" id="max_zoom" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[max_zoom]" value="<?php echo esc_attr( $max ); ?>" min="0" max="22" class="small-text code" /></label>
		</fieldset>
		<p class="description"><?php _e( 'Ограничьте доступные уровни масштабирования для пользователей.', 'kolchugino-map' ); ?></p>
	<?php }
	public static function render_field_checkbox( $args ) {
		$options = self::get_settings(); $value = ! empty( $options[ $args['label_for'] ] ); ?>
		<input type="checkbox" id="<?php echo esc_attr( $args['label_for'] ); ?>" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[<?php echo esc_attr( $args['label_for'] ); ?>]" value="1" <?php checked( $value ); ?> />
		<?php if ( ! empty( $args['description'] ) ) : ?> <label for="<?php echo esc_attr( $args['label_for'] ); ?>" class="description"><?php echo wp_kses_post( $args['description'] ); ?></label> <?php endif; ?>
	<?php }
	public static function render_field_select( $args ) {
		$options = self::get_settings(); $value = $options[ $args['label_for'] ]; ?>
		<select id="<?php echo esc_attr( $args['label_for'] ); ?>" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[<?php echo esc_attr( $args['label_for'] ); ?>]" class="regular-text">
			<?php foreach ( $args['options'] as $opt_value => $opt_label ) : ?>
			<option value="<?php echo esc_attr( $opt_value ); ?>" <?php selected( $value, $opt_value ); ?>><?php echo esc_html( $opt_label ); ?></option>
			<?php endforeach; ?>
		</select>
	<?php }
	public static function render_field_cache( $args ) {
		$options = self::get_settings(); $value = intval( $options[ $args['label_for'] ] ); $minutes = round( $value / 60, 1 ); ?>
		<input type="number" id="<?php echo esc_attr( $args['label_for'] ); ?>" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[<?php echo esc_attr( $args['label_for'] ); ?>]" value="<?php echo esc_attr( $value ); ?>" min="60" max="86400" step="60" class="small-text code" />
		<span class="description"><?php printf( __( 'секунд (~%.1f мин)', 'kolchugino-map' ), $minutes ); ?></span>
		<p class="description"><?php _e( 'Время хранения данных в кэше браузера и сервера.', 'kolchugino-map' ); ?></p>
	<?php }
	public static function render_field_url( $args ) {
		$options = self::get_settings(); $value = $options[ $args['label_for'] ]; ?>
		<input type="url" id="<?php echo esc_attr( $args['label_for'] ); ?>" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[<?php echo esc_attr( $args['label_for'] ); ?>]" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php echo esc_attr( $args['placeholder'] ); ?>" class="large-text code" />
		<?php if ( ! empty( $args['description'] ) ) : ?> <p class="description"><?php echo wp_kses_post( $args['description'] ); ?></p> <?php endif; ?>
	<?php }
	public static function render_field_path( $args ) {
		$options = self::get_settings(); $value = $options[ $args['label_for'] ]; $upload_dir = wp_upload_dir(); ?>
		<input type="text" id="<?php echo esc_attr( $args['label_for'] ); ?>" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[<?php echo esc_attr( $args['label_for'] ); ?>]" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php echo esc_attr( $args['placeholder'] ); ?>" class="large-text code" />
		<?php if ( ! empty( $args['description'] ) ) : ?> <p class="description"><?php echo wp_kses_post( $args['description'] ); ?></p> <?php endif; ?>
		<p class="description" style="margin-top: 5px; font-style: italic;"><?php printf( __( 'По умолчанию: %s', 'kolchugino-map' ), esc_html( trailingslashit( $upload_dir['basedir'] ) . 'kolchugino-' ) ); ?></p>
	<?php }
	public static function render_field_categories( $args ) {
		$options = self::get_settings();
		$selected = (array) $options[ $args['label_for'] ];
		$cats = class_exists( 'KOLCHUGINO_MAP_Taxonomy' ) ? KOLCHUGINO_MAP_Taxonomy::get_categories_with_meta() : array();
		if ( empty( $cats ) ) {
			echo '<p class="description">' . __( 'Категории ещё не созданы.', 'kolchugino-map' ) . '</p>';
			return;
		}
		$mode = $args['mode']; // visible или default
		$desc = $mode === 'visible' ? __( 'Если не выбрано ни одной категории, будут показаны все.', 'kolchugino-map' ) : __( 'Если не выбрано, все видимые категории будут включены по умолчанию.', 'kolchugino-map' );
		?>
		<div style="display: flex; flex-wrap: wrap; gap: 15px; margin-bottom: 10px;">
			<?php foreach ( $cats as $cat ) : ?>
			<label style="display: flex; align-items: center; background: #fff; border: 1px solid #c3c4c7; border-radius: 4px; padding: 6px 10px; cursor: pointer;">
				<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[<?php echo esc_attr( $args['label_for'] ); ?>][]" value="<?php echo esc_attr( $cat['slug'] ); ?>" <?php checked( in_array( $cat['slug'], $selected ) ); ?> style="margin-right: 8px;" />
				<span class="filter-color-box" style="display:inline-block; width:12px; height:12px; border-radius:50%; margin-right:6px; background:<?php echo esc_attr( $cat['color'] ); ?>; border:1px solid rgba(0,0,0,0.2);"></span>
				<?php echo esc_html( $cat['name'] ); ?>
			</label>
			<?php endforeach; ?>
		</div>
		<p class="description"><?php echo esc_html( $desc ); ?></p>
		<?php
	}
	public static function render_section_paths() { ?>
		<p class="description"><?php _e( 'Настройте пути к ресурсам: оффлайн-тайлы, кэш, экспорт данных и внешние API.', 'kolchugino-map' ); ?></p>
	<?php }
	public static function render_section_behavior() { ?>
		<p class="description"><?php _e( 'Параметры логирования, кэширования и оптимизации производительности.', 'kolchugino-map' ); ?></p>
	<?php }
	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( __( 'У вас нет прав для доступа к этой странице.', 'kolchugino-map' ) );
		?>
		<div class="wrap">
			<h1><?php _e( 'Настройки карты Кольчугино', 'kolchugino-map' ); ?></h1>
			<?php settings_errors(); ?>
			<form method="post" action="options.php">
				<?php settings_fields( self::OPTION_NAME . '_group' ); do_settings_sections( 'kolchugino-map-settings' ); submit_button(); ?>
			</form>
			<hr style="margin: 30px 0;" />
			<div class="kolchugino-settings-actions">
				<h2><?php _e( 'Дополнительные действия', 'kolchugino-map' ); ?></h2>
				<div style="display: flex; gap: 10px; flex-wrap: wrap;">
					<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=kolchugino_reset_settings' ), 'kolchugino_reset_nonce' ) ); ?>" class="button button-secondary" onclick="return confirm('<?php esc_attr_e( 'Сбросить все настройки к значениям по умолчанию?', 'kolchugino-map' ); ?>')"><?php _e( 'Сбросить настройки', 'kolchugino-map' ); ?></a>
					<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=kolchugino_export_settings' ), 'kolchugino_export_nonce' ) ); ?>" class="button button-secondary"><?php _e( 'Экспорт настроек', 'kolchugino-map' ); ?></a>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php?action=kolchugino_import_settings' ) ); ?>" enctype="multipart/form-data" style="display: inline;">
						<?php wp_nonce_field( 'kolchugino_import_nonce' ); ?>
						<input type="file" name="settings_file" accept=".json" required style="vertical-align: middle;" />
						<button type="submit" class="button button-secondary"><?php _e( 'Импорт настроек', 'kolchugino-map' ); ?></button>
					</form>
				</div>
				<p class="description" style="margin-top: 10px;"><?php _e( 'Экспорт/импорт позволяет переносить настройки между сайтами.', 'kolchugino-map' ); ?></p>
			</div>
		</div>
		<?php
	}
	public static function enqueue_admin_assets( $hook ) {
		if ( $hook !== 'kolchugino-map_page_kolchugino-map-settings' ) return;
		wp_enqueue_style( 'kolchugino-admin-settings', KOLCHUGINO_MAP_PLUGIN_URL . 'assets/css/admin-settings.css', array(), KOLCHUGINO_MAP_VERSION );
		wp_enqueue_script( 'kolchugino-admin-settings', KOLCHUGINO_MAP_PLUGIN_URL . 'assets/js/admin-settings.js', array( 'jquery' ), KOLCHUGINO_MAP_VERSION, true );
	}
	public static function on_settings_updated( $old_value, $new_value ) {
		self::clear_caches();
		if ( ! empty( $new_value['enable_logging'] ) ) kolchugino_log()->info( 'Settings updated', array( 'changed_keys' => array_keys( array_diff_assoc( $new_value, $old_value ) ), 'user' => wp_get_current_user()->user_login ) );
	}
	public static function clear_caches() {
		$transients = array( 'kolchugino_map_objects_', 'kolchugino_map_categories', 'kolchugino_map_tiles_' );
		global $wpdb;
		foreach ( $transients as $prefix ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_' . $prefix ) . '%' ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%' ) );
		}
		if ( function_exists( 'wp_cache_flush_group' ) ) wp_cache_flush_group( 'kolchugino_map' );
	}
	public static function handle_reset_settings() {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( __( 'Недостаточно прав', 'kolchugino-map' ) );
		check_admin_referer( 'kolchugino_reset_nonce' );
		delete_option( self::OPTION_NAME );
		wp_redirect( add_query_arg( array( 'page' => 'kolchugino-map-settings', 'reset' => 'success' ), admin_url( 'edit.php?post_type=map_object' ) ) ); exit;
	}
	public static function handle_export_settings() {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( __( 'Недостаточно прав', 'kolchugino-map' ) );
		check_admin_referer( 'kolchugino_export_nonce' );
		$settings = self::get_settings();
		$export = array_filter( $settings, function( $key ) { return ! in_array( $key, array( 'api_key', 'secret' ), true ); }, ARRAY_FILTER_USE_KEY );
		$filename = 'kolchugino-settings-' . date( 'Y-m-d' ) . '.json';
		header( 'Content-Type: application/json' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Cache-Control: no-cache, no-store, must-revalidate' );
		echo json_encode( $export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ); exit;
	}
	public static function handle_import_settings() {
		if ( ! current_user_can( 'manage_options' ) ) wp_die( __( 'Недостаточно прав', 'kolchugino-map' ) );
		check_admin_referer( 'kolchugino_import_nonce' );
		if ( empty( $_FILES['settings_file']['tmp_name'] ) ) wp_die( __( 'Файл не выбран', 'kolchugino-map' ) );
		$json = file_get_contents( $_FILES['settings_file']['tmp_name'] );
		$import = json_decode( $json, true );
		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $import ) ) wp_die( __( 'Неверный формат файла настроек', 'kolchugino-map' ) );
		$sanitized = self::sanitize_settings( $import );
		update_option( self::OPTION_NAME, $sanitized );
		wp_redirect( add_query_arg( array( 'page' => 'kolchugino-map-settings', 'import' => 'success' ), admin_url( 'edit.php?post_type=map_object' ) ) ); exit;
	}
}
KOLCHUGINO_MAP_Settings::init();
add_action( 'admin_post_kolchugino_reset_settings', array( 'KOLCHUGINO_MAP_Settings', 'handle_reset_settings' ) );
add_action( 'admin_post_kolchugino_export_settings', array( 'KOLCHUGINO_MAP_Settings', 'handle_export_settings' ) );
add_action( 'admin_post_kolchugino_import_settings', array( 'KOLCHUGINO_MAP_Settings', 'handle_import_settings' ) );
