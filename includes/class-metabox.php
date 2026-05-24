<?php
/**
 * Мета-боксы для объектов карты
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

// Подключаем конфиг маркеров
require_once KOLCHUGINO_MAP_PLUGIN_DIR . 'includes/markers-config.php';

class KOLCHUGINO_MAP_Metabox {
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_metaboxes' ) );
		add_action( 'save_post', array( __CLASS__, 'save_metabox_data' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_scripts' ) );
	}

	public static function enqueue_admin_scripts( $hook ) {
		if ( $hook !== 'post.php' && $hook !== 'post-new.php' ) return;

		global $post;
		$post_type = $post ? get_post_type( $post->ID ) : '';
		if ( empty( $post_type ) && isset( $_GET['post_type'] ) ) {
			$post_type = sanitize_text_field( $_GET['post_type'] );
		}
		if ( $post_type !== 'map_object' ) return;

		wp_enqueue_media();
		$vendor_url = KOLCHUGINO_MAP_PLUGIN_URL . 'assets/vendor/openlayers';
		wp_enqueue_style( 'openlayers-css', $vendor_url . '/ol.css', array(), '10.3.1' );
		wp_enqueue_script( 'openlayers-js', $vendor_url . '/ol.js', array(), '10.3.1', true );
		
		// Передаем конфиг маркеров в JS
		$markers_config = kolchugino_get_markers_config();
		
		wp_enqueue_script(
			'kolchugino-map-admin-js',
			KOLCHUGINO_MAP_PLUGIN_URL . 'assets/js/map-admin.js',
			array( 'jquery', 'openlayers-js' ),
			KOLCHUGINO_MAP_VERSION,
			true
		);

		$existing_data = [];
		if ( $post && $post->ID > 0 ) {
			$existing_data = [
				'title'       => get_the_title( $post->ID ),
				'lat'         => (float) get_post_meta( $post->ID, '_map_lat', true ),
				'lng'         => (float) get_post_meta( $post->ID, '_map_lng', true ),
				'phone'       => get_post_meta( $post->ID, '_map_phone', true ),
				'email'       => get_post_meta( $post->ID, '_map_email', true ),
				'website'     => get_post_meta( $post->ID, '_map_website', true ),
				'description' => get_the_excerpt( $post->ID ) ?: get_post_meta( $post->ID, '_map_description', true ),
				'thumbnail'   => get_the_post_thumbnail_url( $post->ID, 'medium' ) ?: '',
			];
		}

		wp_localize_script( 'kolchugino-map-admin-js', 'kolchuginoMapData', [
			'centerLat'       => KOLCHUGINO_MAP_Settings::get_center()['lat'],
			'centerLng'       => KOLCHUGINO_MAP_Settings::get_center()['lng'],
			'hasOfflineTiles' => false,
			'tilesUrl'        => '',
			'version'         => KOLCHUGINO_MAP_VERSION,
			'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
			'nonce'           => wp_create_nonce( 'kolchugino_map_nonce' ),
			'postId'          => $post ? $post->ID : 0,
			'existingData'    => $existing_data,
			'markersConfig'   => $markers_config, // <-- Передаем конфиг
		] );
	}

	public static function add_metaboxes() {
		add_meta_box( 'kolchugino_map_location', __( 'Местоположение на карте', 'kolchugino-map' ), array( __CLASS__, 'render_location_metabox' ), 'map_object', 'normal', 'high' );
		add_meta_box( 'kolchugino_map_contact', __( 'Контактная информация', 'kolchugino-map' ), array( __CLASS__, 'render_contact_metabox' ), 'map_object', 'normal', 'default' );
		add_meta_box( 'kolchugino_map_additional', __( 'Дополнительная информация', 'kolchugino-map' ), array( __CLASS__, 'render_additional_metabox' ), 'map_object', 'side', 'default' );
	}

	public static function render_location_metabox( $post ) {
		wp_nonce_field( 'kolchugino_map_location', 'kolchugino_map_location_nonce' );
		$lat = get_post_meta( $post->ID, '_map_lat', true );
		$lng = get_post_meta( $post->ID, '_map_lng', true );
		$zoom = get_post_meta( $post->ID, '_map_zoom', true ) ?: 15;
		
		// Читаем сохраненные значения маркера
		$saved_icon  = get_post_meta( $post->ID, '_map_marker_icon', true );
		$saved_color = get_post_meta( $post->ID, '_map_marker_color', true );
		$config      = kolchugino_get_markers_config();
		$colors      = $config['colors'];
		$icons       = $config['icons'];

		?>
		<div id="kolchugino-map-admin" style="height: 400px; margin-bottom: 10px;"></div>
		<input type="hidden" id="map_lat" name="map_lat" value="<?php echo esc_attr( $lat ); ?>" />
		<input type="hidden" id="map_lng" name="map_lng" value="<?php echo esc_attr( $lng ); ?>" />
		<input type="hidden" id="map_zoom" name="map_zoom" value="<?php echo esc_attr( $zoom ); ?>" />
		
		<input type="hidden" id="_map_marker_icon" name="_map_marker_icon" value="<?php echo esc_attr( $saved_icon ?: 'circle' ); ?>" />
		<input type="hidden" id="_map_marker_color" name="_map_marker_color" value="<?php echo esc_attr( $saved_color ?: '0' ); ?>" />

		<div style="margin: 15px 0;">
			<label style="display: block; margin-bottom: 8px; font-weight: 600;"><?php _e( 'Выберите иконку маркера:', 'kolchugino-map' ); ?></label>
			<div id="marker-selector" class="marker-selector" style="display: flex; gap: 8px; flex-wrap: wrap;">
				<?php foreach ( $icons as $icon_slug => $icon_data ) : ?>
					<button type="button" class="marker-option" 
						data-icon="<?php echo esc_attr( $icon_slug ); ?>" 
						data-color="<?php echo esc_attr( $saved_color ?: '0' ); ?>" 
						title="<?php echo esc_attr( $icon_data['name'] ); ?>">
						<svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor">
							<path d="<?php echo esc_attr( $icon_data['path'] ); ?>"/>
						</svg>
					</button>
				<?php endforeach; ?>
			</div>
		</div>

		<div style="margin-bottom: 15px;">
			<label style="display: block; margin-bottom: 8px; font-weight: 600;"><?php _e( 'Цвет маркера:', 'kolchugino-map' ); ?></label>
			<select id="marker-color-select" class="regular-text">
				<?php foreach ( $colors as $index => $hex ) : ?>
					<option value="<?php echo esc_attr( $index ); ?>" <?php selected( $saved_color, (string) $index ); ?> style="background-color: <?php echo esc_attr( $hex ); ?>; color: <?php echo esc_attr( $hex === '#f0f0f1' || $hex === '#fff' ? '#333' : '#fff' ); ?>">
						<?php printf( 'Индекс %d (%s)', esc_html( $index ), esc_html( $hex ) ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>

		<p>
			<label for="map_address"><strong><?php _e( 'Адрес:', 'kolchugino-map' ); ?></strong></label>
			<input type="text" id="map_address" class="large-text" value="<?php echo esc_attr( get_post_meta( $post->ID, '_map_address', true ) ); ?>" name="map_address" placeholder="<?php _e( 'Введите адрес объекта', 'kolchugino-map' ); ?>" />
		</p>
		<p>
			<label for="map_lat_input"><strong><?php _e( 'Широта (Latitude):', 'kolchugino-map' ); ?></strong></label>
			<input type="number" id="map_lat_input" class="regular-text" value="<?php echo esc_attr( $lat ); ?>" name="map_lat_input" step="0.000001" />
		</p>
		<p>
			<label for="map_lng_input"><strong><?php _e( 'Долгота (Longitude):', 'kolchugino-map' ); ?></strong></label>
			<input type="number" id="map_lng_input" class="regular-text" value="<?php echo esc_attr( $lng ); ?>" name="map_lng_input" step="0.000001" />
		</p>
		<p class="description"><?php _e( 'Кликните на карту для установки маркера или введите координаты вручную', 'kolchugino-map' ); ?></p>
		<style>#kolchugino-map-admin { border: 2px solid #ddd; border-radius: 4px; }</style>
		<?php
	}

	public static function render_contact_metabox( $post ) {
		wp_nonce_field( 'kolchugino_map_contact', 'kolchugino_map_contact_nonce' );
		$phone   = get_post_meta( $post->ID, '_map_phone', true );
		$website = get_post_meta( $post->ID, '_map_website', true );
		$email   = get_post_meta( $post->ID, '_map_email', true );
		?>
		<table class="form-table">
			<tr><th><label for="map_phone"><?php _e( 'Телефон', 'kolchugino-map' ); ?></label></th><td><input type="text" id="map_phone" class="regular-text" value="<?php echo esc_attr( $phone ); ?>" name="map_phone" placeholder="+7 (XXX) XXX-XX-XX" /></td></tr>
			<tr><th><label for="map_website"><?php _e( 'Веб-сайт', 'kolchugino-map' ); ?></label></th><td><input type="url" id="map_website" class="large-text" value="<?php echo esc_attr( $website ); ?>" name="map_website" placeholder="https://example.com" /></td></tr>
			<tr><th><label for="map_email"><?php _e( 'Email', 'kolchugino-map' ); ?></label></th><td><input type="email" id="map_email" class="regular-text" value="<?php echo esc_attr( $email ); ?>" name="map_email" placeholder="email@example.com" /></td></tr>
		</table>
		<?php
	}

	public static function render_additional_metabox( $post ) {
		wp_nonce_field( 'kolchugino_map_additional', 'kolchugino_map_additional_nonce' );
		$opening_hours = get_post_meta( $post->ID, '_map_opening_hours', true );
		$price         = get_post_meta( $post->ID, '_map_price', true );
		$featured      = get_post_meta( $post->ID, '_map_featured', true );
		$custom_text   = get_post_meta( $post->ID, '_map_custom_popup_text', true );
		?>
		<p><label for="map_opening_hours"><strong><?php _e( 'Часы работы:', 'kolchugino-map' ); ?></strong></label><input type="text" id="map_opening_hours" class="large-text" value="<?php echo esc_attr( $opening_hours ); ?>" name="map_opening_hours" placeholder="Mo-Fr 09:00-18:00" /></p>
		<p><label for="map_price"><strong><?php _e( 'Цены:', 'kolchugino-map' ); ?></strong></label><input type="text" id="map_price" class="large-text" value="<?php echo esc_attr( $price ); ?>" name="map_price" placeholder="от 500 руб." /></p>
		<p><label><input type="checkbox" name="map_featured" value="1" <?php checked( $featured, '1' ); ?> /> <strong><?php _e( 'Рекомендуемый объект', 'kolchugino-map' ); ?></strong></label></p>
		<p><label for="map_custom_popup_text"><strong><?php _e( 'Произвольный текст в попапе:', 'kolchugino-map' ); ?></strong></label><textarea id="map_custom_popup_text" class="large-text" name="map_custom_popup_text" rows="4"><?php echo esc_textarea( $custom_text ); ?></textarea></p>
		<?php
	}

	public static function save_metabox_data( $post_id ) {
		kolchugino_log()->info( 'save_metabox_data called', array( 'post_id' => $post_id ) );
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
		if ( ! current_user_can( 'edit_post', $post_id ) ) return;

		$nonces = [
			'kolchugino_map_location_nonce'     => 'kolchugino_map_location',
			'kolchugino_map_contact_nonce'      => 'kolchugino_map_contact',
			'kolchugino_map_additional_nonce'   => 'kolchugino_map_additional',
		];
		$has_valid_nonce = false;
		foreach ( $nonces as $field => $action ) {
			if ( isset( $_POST[ $field ] ) && wp_verify_nonce( $_POST[ $field ], $action ) ) { $has_valid_nonce = true; break; }
		}
		if ( ! $has_valid_nonce ) return;

		if ( isset( $_POST['map_lat'] ) ) update_post_meta( $post_id, '_map_lat', floatval( $_POST['map_lat'] ) );
		if ( isset( $_POST['map_lat_input'] ) ) update_post_meta( $post_id, '_map_lat', floatval( $_POST['map_lat_input'] ) );
		if ( isset( $_POST['map_lng'] ) ) update_post_meta( $post_id, '_map_lng', floatval( $_POST['map_lng'] ) );
		if ( isset( $_POST['map_lng_input'] ) ) update_post_meta( $post_id, '_map_lng', floatval( $_POST['map_lng_input'] ) );
		if ( isset( $_POST['map_zoom'] ) ) update_post_meta( $post_id, '_map_zoom', intval( $_POST['map_zoom'] ) );

		$text_fields = [
			'_map_address' => 'map_address', '_map_phone' => 'map_phone', '_map_website' => 'map_website',
			'_map_email' => 'map_email', '_map_opening_hours' => 'map_opening_hours', '_map_price' => 'map_price',
			'_map_custom_popup_text' => 'map_custom_popup_text',
		];
		foreach ( $text_fields as $meta_key => $post_key ) {
			if ( isset( $_POST[ $post_key ] ) ) update_post_meta( $post_id, $meta_key, sanitize_text_field( $_POST[ $post_key ] ) );
		}

		// Сохраняем маркеры
		if ( isset( $_POST['_map_marker_icon'] ) ) update_post_meta( $post_id, '_map_marker_icon', sanitize_text_field( $_POST['_map_marker_icon'] ) );
		if ( isset( $_POST['_map_marker_color'] ) ) update_post_meta( $post_id, '_map_marker_color', sanitize_text_field( $_POST['_map_marker_color'] ) );

		$featured = isset( $_POST['map_featured'] ) ? '1' : '0';
		update_post_meta( $post_id, '_map_featured', $featured );
	}
}
KOLCHUGINO_MAP_Metabox::init();
