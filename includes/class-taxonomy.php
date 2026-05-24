<?php
/**
 * Регистрация кастомной таксономии для категорий объектов
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class KOLCHUGINO_MAP_Taxonomy {
	const TAXONOMY = 'map_category';

	const CATEGORIES = array(
		'attraction'    => array( 'name' => 'Достопримечательности', 'icon' => 'star', 'color' => '#e74c3c' ),
		'cafe'          => array( 'name' => 'Кафе и рестораны', 'icon' => 'cafe', 'color' => '#f39c12' ),
		'shop'          => array( 'name' => 'Магазины', 'icon' => 'shop', 'color' => '#3498db' ),
		'hotel'         => array( 'name' => 'Гостиницы', 'icon' => 'house', 'color' => '#9b59b6' ),
		'pharmacy'      => array( 'name' => 'Аптеки', 'icon' => 'circle', 'color' => '#2ecc71' ),
		'gas_station'   => array( 'name' => 'Заправки', 'icon' => 'pin', 'color' => '#34495e' ),
		'other'         => array( 'name' => 'Другое', 'icon' => 'circle', 'color' => '#95a5a6' ),
	);

	public static function register() {
		// ... (регистрация таксономии без изменений) ...
		$labels = array(
			'name'                  => _x( 'Категории объектов', 'Taxonomy General Name', 'kolchugino-map' ),
			'singular_name'         => _x( 'Категория объекта', 'Taxonomy Singular Name', 'kolchugino-map' ),
			'menu_name'             => __( 'Категории', 'kolchugino-map' ),
			'all_items'             => __( 'Все категории', 'kolchugino-map' ),
			'parent_item'           => __( 'Родительская категория', 'kolchugino-map' ),
			'parent_item_colon'     => __( 'Родительская категория:', 'kolchugino-map' ),
			'new_item_name'         => __( 'Новая категория', 'kolchugino-map' ),
			'add_new_item'          => __( 'Добавить категорию', 'kolchugino-map' ),
			'edit_item'             => __( 'Редактировать категорию', 'kolchugino-map' ),
			'update_item'           => __( 'Обновить категорию', 'kolchugino-map' ),
			'view_item'             => __( 'Просмотр категории', 'kolchugino-map' ),
			'separate_items_with_commas' => __( 'Разделите категории запятыми', 'kolchugino-map' ),
			'add_or_remove_items'   => __( 'Добавить или удалить категории', 'kolchugino-map' ),
			'choose_from_most_used' => __( 'Выбрать из наиболее используемых', 'kolchugino-map' ),
			'popular_items'         => __( 'Популярные категории', 'kolchugino-map' ),
			'search_items'          => __( 'Найти категории', 'kolchugino-map' ),
			'not_found'             => __( 'Категории не найдены', 'kolchugino-map' ),
			'no_terms'              => __( 'Без категорий', 'kolchugino-map' ),
			'items_list'            => __( 'Список категорий', 'kolchugino-map' ),
			'items_list_navigation' => __( 'Навигация по списку категорий', 'kolchugino-map' ),
		);
		$args = array(
			'labels'                => $labels,
			'hierarchical'          => true,
			'public'                => true,
			'show_ui'               => true,
			'show_admin_column'     => true,
			'show_in_nav_menus'     => true,
			'show_tagcloud'         => false,
			'show_in_rest'          => true,
		);
		register_taxonomy( self::TAXONOMY, array( 'map_object' ), $args );
		
		add_action( self::TAXONOMY . '_add_form_fields', array( __CLASS__, 'add_category_fields' ) );
		add_action( self::TAXONOMY . '_edit_form_fields', array( __CLASS__, 'edit_category_fields' ) );
		add_action( 'created_' . self::TAXONOMY, array( __CLASS__, 'save_category_meta' ) );
		add_action( 'edited_' . self::TAXONOMY, array( __CLASS__, 'save_category_meta' ) );
	}

	public static function create_default_categories() {
		foreach ( self::CATEGORIES as $slug => $cat ) {
			if ( ! term_exists( $slug, self::TAXONOMY ) ) {
				wp_insert_term( $cat['name'], self::TAXONOMY, array( 'slug' => $slug ) );
			}
		}
	}

	public static function add_category_fields() {
		$config = kolchugino_get_markers_config();
		?>
		<div class="form-field">
			<label for="term_icon"><?php _e('Иконка маркера', 'kolchugino-map'); ?></label>
			<select name="term_icon" id="term_icon">
				<?php foreach ($config['icons'] as $slug => $data): ?>
					<option value="<?php echo esc_attr($slug); ?>"><?php echo esc_html($data['name']); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<div class="form-field">
			<label for="term_color"><?php _e('Цвет маркера (HEX или индекс)', 'kolchugino-map'); ?></label>
			<input type="text" name="term_color" id="term_color" value="" />
			<p class="description">Укажите HEX (например #ff0000) или индекс цвета (0, 1, 2...)</p>
		</div>
		<?php
	}

	public static function edit_category_fields($term) {
		$config = kolchugino_get_markers_config();
		$icon = get_term_meta($term->term_id, 'term_icon', true);
		$color = get_term_meta($term->term_id, 'term_color', true);
		?>
		<tr class="form-field">
			<th scope="row"><label for="term_icon"><?php _e('Иконка маркера', 'kolchugino-map'); ?></label></th>
			<td>
				<select name="term_icon" id="term_icon">
					<?php foreach ($config['icons'] as $slug => $data): ?>
						<option value="<?php echo esc_attr($slug); ?>" <?php selected($icon, $slug); ?>><?php echo esc_html($data['name']); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="term_color"><?php _e('Цвет маркера', 'kolchugino-map'); ?></label></th>
			<td>
				<input type="text" name="term_color" id="term_color" value="<?php echo esc_attr($color); ?>" />
				<p class="description">Укажите HEX или индекс цвета</p>
			</td>
		</tr>
		<?php
	}

	public static function save_category_meta($term_id) {
		if (isset($_POST['term_icon'])) {
			update_term_meta($term_id, 'term_icon', sanitize_text_field($_POST['term_icon']));
		}
		if (isset($_POST['term_color'])) {
			update_term_meta($term_id, 'term_color', sanitize_text_field($_POST['term_color']));
		}
	}

	public static function get_categories_with_meta() {
		$terms = get_terms( array( 'taxonomy' => self::TAXONOMY, 'hide_empty' => false ) );
		$result = array();
		$config = kolchugino_get_markers_config();
		
		foreach ( $terms as $term ) {
			$slug = $term->slug;
			$defaults = isset(self::CATEGORIES[$slug]) ? self::CATEGORIES[$slug] : array( 'icon' => 'circle', 'color' => '#95a5a6' );
			
			$meta_icon = get_term_meta($term->term_id, 'term_icon', true);
			$meta_color = get_term_meta($term->term_id, 'term_color', true);

			$result[] = array(
				'term_id' => $term->term_id,
				'name'    => $term->name,
				'slug'    => $term->slug,
				'count'   => $term->count,
				'icon'    => !empty($meta_icon) ? $meta_icon : $defaults['icon'],
				'color'   => !empty($meta_color) ? $meta_color : $defaults['color'],
			);
		}
		return $result;
	}
}

add_action( 'init', array( 'KOLCHUGINO_MAP_Taxonomy', 'register' ) );
add_action( 'kolchugino_map_activate', array( 'KOLCHUGINO_MAP_Taxonomy', 'create_default_categories' ) );
