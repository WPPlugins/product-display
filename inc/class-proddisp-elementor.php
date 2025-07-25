<?php
/**
 * Elementor integration for Product Display
 *
 * @package Product_Display
 */

// Exit if accessed directly
if ( ! defined('ABSPATH') ) {
	exit;
}

/**
 * Class PRODDISP_Elementor
 *
 * This class handles the Elementor integration for Product Display plugin.
 */
class PRODDISP_Elementor {
	/**
	 * The single instance of the class
	 */
	protected static $_instance = null;

	/**
	 * Main Instance
	 */
	public static function get_instance() {
		if ( is_null(self::$_instance) ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	/**
	 * Constructor
	 */
	public function __construct() {
		// Use the correct hooks for different Elementor versions
		add_action('elementor/widgets/widgets_registered', array($this, 'register_widgets'));
		add_action('elementor/widgets/register', array($this, 'register_widgets_new'));
		add_action('elementor/elements/categories_registered', array($this, 'register_category'));
		add_action('elementor/editor/after_enqueue_scripts', array($this, 'enqueue_editor_scripts'));
		add_action('elementor/preview/enqueue_styles', array($this, 'enqueue_preview_assets'));
		add_action('wp_ajax_proddisp_get_showcase_info', array($this, 'ajax_get_showcase_info'));
	}

	/**
	 * Register Elementor category
	 */
	public function register_category($elements_manager) {
		$elements_manager->add_category(
			'product-display',
			array(
				'title' => __('Product Display', 'product-display'),
				'icon' => 'fa fa-shopping-cart',
			)
		);
	}

	/**
	 * Register widgets (for older Elementor versions)
	 */
	public function register_widgets() {
		$this->register_widget_instance();
	}

	/**
	 * Register widgets (for newer Elementor versions)
	 */
	public function register_widgets_new($widgets_manager) {
		$this->register_widget_instance($widgets_manager);
	}

	/**
	 * Common method to register widget instance
	 */
	private function register_widget_instance($widgets_manager = null) {
		// Check if Elementor is loaded
		if (!did_action('elementor/loaded')) {
			return;
		}

		$widget_file = PRODDISP_PLUGIN_DIR . 'inc/elementor/class-proddisp-elementor-widget.php';
		
		if (!file_exists($widget_file)) {
			return;
		}

		require_once $widget_file;
		
		// Check if class exists before registering
		if (class_exists('PRODDISP_Elementor_Widget')) {
			$widget_instance = new PRODDISP_Elementor_Widget();
			
			// Use the provided widgets manager or get the default one
			$manager = $widgets_manager ?: \Elementor\Plugin::instance()->widgets_manager;
			
			// Try both registration methods for compatibility
			if (method_exists($manager, 'register')) {
				$manager->register($widget_instance);
			} elseif (method_exists($manager, 'register_widget_type')) {
				$manager->register_widget_type($widget_instance);
			}
			
		}
	}

	/**
	 * Enqueue editor scripts
	 */
	public function enqueue_editor_scripts() {
		$js_file = PRODDISP_PLUGIN_DIR . 'assets/build/js/wcps-elementor-widget.min.js';
		
		// Only enqueue if file exists
		if (file_exists($js_file)) {
			wp_enqueue_script(
				'proddisp-elementor-editor',
				PRODDISP_PLUGIN_URL . 'assets/build/js/wcps-elementor-widget.min.js',
				array('jquery'),
				PRODDISP_VERSION,
				true
			);

			wp_localize_script('proddisp-elementor-editor', 'proddisp_elementor', array(
				'nonce' => wp_create_nonce('proddisp_elementor_nonce'),
			));
		} else {
			if (defined('WP_DEBUG') && WP_DEBUG) {
				error_log('Product Display: Elementor widget JS file not found: ' . $js_file);
			}
		}
	}

	/**
	 * Enqueue preview assets for Elementor editor
	 */
	public function enqueue_preview_assets() {
		// Enqueue all necessary assets for Elementor preview
		PRODDISP_Assets::get_instance()->enqueue_frontend_assets();
		PRODDISP_Assets::get_instance()->enqueue_feature_assets();
		PRODDISP_Assets::get_instance()->enqueue_slider_assets();
		PRODDISP_Assets::get_instance()->enqueue_masonry_assets();
		
		// Enqueue wishlist assets
		if (class_exists('PRODDISP_Wishlist')) {
			PRODDISP_Wishlist::get_instance()->enqueue_scripts();
		}
		
		// Enqueue PRO assets if available
		if (PRODDISP_Loader::is_pro_active() && class_exists('PRODDISP_PRO_Assets')) {
			PRODDISP_PRO_Assets::get_instance()->enqueue_frontend_assets();
		}
	}

	/**
	 * AJAX handler to get showcase information
	 */
	public function ajax_get_showcase_info() {
		// Verify nonce
		if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'proddisp_elementor_nonce')) {
			wp_send_json_error('Invalid nonce');
		}

		// Check user capabilities
		if (!current_user_can('edit_posts')) {
			wp_send_json_error('Insufficient permissions');
		}

		$showcase_id = isset($_POST['showcase_id']) ? sanitize_text_field($_POST['showcase_id']) : '';
		
		if (empty($showcase_id)) {
			wp_send_json_error('No showcase ID provided');
		}

		// Get showcase data
		$showcases = get_option('proddisp_saved_showcases', array());
		
		if (!isset($showcases[$showcase_id])) {
			wp_send_json_error('Showcase not found');
		}

		$showcase = $showcases[$showcase_id];
		
		// Prepare response data
		$response_data = array(
			'layout' => isset($showcase['layout']) ? ucfirst($showcase['layout']) : 'Grid',
			'mode' => isset($showcase['proddisp_layout_mode']) ? ucfirst(str_replace('-', ' ', $showcase['proddisp_layout_mode'])) : '',
			'columns' => isset($showcase['columns']) ? $showcase['columns'] : '4',
			'product_count' => isset($showcase['limit']) ? $showcase['limit'] : '4',
		);

		wp_send_json_success($response_data);
	}
}