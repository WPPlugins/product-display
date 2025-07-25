<?php
/**
 * Main loader class for Product Display.
 *
 * @package Product_Display.
 */

// Exit if accessed directly.
if ( ! defined('ABSPATH') ) {
	exit;
}

/**
 * Class PRODDISP_Loader.
 *
 * This class is responsible for loading the necessary components of the plugin.
 */
class PRODDISP_Loader {
	/**
	 * The single instance of the class.
	 */
	protected static $_instance = null;

	/**
	 * Main Instance.
	 */
	public static function get_instance() {
		if ( is_null(self::$_instance) ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->includes();
		$this->init_hooks();
		
		// Initialize Elementor integration
		$this->init_elementor_integration();
	}

	/**
	 * Include necessary files.
	 *
	 * This method includes all the required classes and files for the plugin to function.
	 */
	private function includes() {
		// Core classes.
		require_once PRODDISP_PLUGIN_DIR . 'inc/class-proddisp-assets.php';
		require_once PRODDISP_PLUGIN_DIR . 'inc/class-proddisp-shortcode.php';

		// Admin classes.
		if ( is_admin() ) {
			require_once PRODDISP_PLUGIN_DIR . 'inc/admin/class-enhanced-controls.php';
			require_once PRODDISP_PLUGIN_DIR . 'inc/admin/class-proddisp-admin.php';
		}

		// Layout classes.
		require_once PRODDISP_PLUGIN_DIR . 'inc/base/class-proddisp-layout-base.php';

		require_once PRODDISP_PLUGIN_DIR . 'inc/layouts/grid/class-proddisp-grid.php';
		require_once PRODDISP_PLUGIN_DIR . 'inc/layouts/card/class-proddisp-grid-card.php';
		require_once PRODDISP_PLUGIN_DIR . 'inc/layouts/masonry/class-proddisp-grid-masonry.php';

		require_once PRODDISP_PLUGIN_DIR . 'inc/layouts/table/class-proddisp-table.php';

		require_once PRODDISP_PLUGIN_DIR . 'inc/layouts/gallery/class-proddisp-gallery.php'; 
		
		if ( $this->is_pro_active() ) {
			require_once PRODDISP_PRO_PLUGIN_DIR . 'inc/layouts/showcase/class-proddisp-pro-showcase.php';
		} else {
			require_once PRODDISP_PLUGIN_DIR . 'inc/layouts/showcase/class-proddisp-showcase-free.php';
		}
		require_once PRODDISP_PLUGIN_DIR . 'inc/layouts/slider/class-proddisp-slider.php';  
		require_once PRODDISP_PLUGIN_DIR . 'inc/layouts/category-tabs/class-proddisp-category-tabs.php'; 

		require_once PRODDISP_PLUGIN_DIR . 'inc/layouts/cta/class-proddisp-cta.php';
		require_once PRODDISP_PLUGIN_DIR . 'inc/layouts/flip/class-proddisp-flip.php';
		require_once PRODDISP_PLUGIN_DIR . 'inc/layouts/list/class-proddisp-list.php';

		// Feature classes.
		require_once PRODDISP_PLUGIN_DIR . 'inc/features/class-proddisp-compare.php';
		require_once PRODDISP_PLUGIN_DIR . 'inc/features/class-proddisp-quickview.php';
		require_once PRODDISP_PLUGIN_DIR . 'inc/features/class-proddisp-wishlist.php';
	}

	/**
	 * Check if the Pro version is active.
	 *
	 * @return bool True if Pro version is active, false otherwise.
	 */
	public static function is_pro_active() {
		// First check if the pro plugin file exists
		$pro_file_exists = file_exists( WP_PLUGIN_DIR . '/product-display-pro/product-display-pro.php' );
		
		if ( ! $pro_file_exists ) {
			return false;
		}
		
		// Then check if it's active in WordPress
		include_once( ABSPATH . 'wp-admin/includes/plugin.php' );
		$is_plugin_active = \is_plugin_active( 
			defined('PRODDISP_PRO_PLUGIN_BASENAME') 
				? PRODDISP_PRO_PLUGIN_BASENAME 
				: 'product-display-pro/product-display-pro.php' 
		);
		
		// If plugin is not active, return false
		if ( ! $is_plugin_active ) {
			return false;
		}
		
		try {
			return pd_fs()->can_use_premium_code__premium_only();
		} catch ( Exception $e ) {
			// If there's an error checking the license, assume no premium access
			return false;
		}
	}

	/**
	 * Check if user has premium license.
	 * Use this in PRO plugin to check if user can access premium features.
	 * 
	 * @return bool True if user has valid premium license, false otherwise.
	 */
	public function has_premium_license(): bool {
		return pd_fs()->can_use_premium_code__premium_only();
	}


	/**
	 * Render locked pro layout.
	 *
	 * @param string $image_filename The locked layout image filename.
	 * @return string HTML output for locked layout.
	 */
	public static function render_locked_layout($image_filename) {
		// $image_url = PRODDISP_PLUGIN_URL . 'assets/screenshots/' . $image_filename;
		$image_url = 'https://functiondeck.com/wp-content/uploads/2025/06/' . $image_filename;
		$output = '<div class="proddisp-locked-layout">';
		$output .= '<img src="' . esc_url($image_url) . '" alt="Pro Layout Locked" style="max-width:100%;height:auto;" />';
		$output .= '<div class="proddisp-locked-message">This layout is available in the Pro version. <span class="wcps-upgrade-pro-btn toast-tag-pro" tabindex="0">Upgrade to Pro</span> to unlock!</div>';
		$output .= '</div>';
		return $output;
	}

	/**
	 * Load pro layout class using Composer autoloading.
	 *
	 * @param string $layout_class The pro layout class name.
	 * @param array $settings Layout settings.
	 * @param array $products Products array.
	 * @return string HTML output from pro layout.
	 */
	public static function load_pro_layout($layout_class, $settings, $products) {
		if ( !self::is_pro_active() ) {
			return '';
		}

		// Try to use Composer autoloading first
		if ( class_exists($layout_class) ) {
			$pro_layout = new $layout_class($settings);
			return $pro_layout->render($products);
		}

		// Fallback to manual require if class doesn't exist
		$pro_file_path = PRODDISP_PRO_PLUGIN_DIR . 'inc/layouts/' . strtolower(str_replace('PRODDISP_PRO_', '', $layout_class)) . '/class-proddisp-pro-' . strtolower(str_replace('PRODDISP_PRO_', '', $layout_class)) . '.php';
		
		if ( file_exists($pro_file_path) ) {
			require_once $pro_file_path;
			if ( class_exists($layout_class) ) {
				$pro_layout = new $layout_class($settings);
				return $pro_layout->render($products);
			}
		}

		return '';
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		// Initialize assets.
		PRODDISP_Assets::get_instance();

		// Initialize shortcode.
		PRODDISP_Shortcode::get_instance();

		// Initialize admin if in admin area.
		if ( is_admin() ) {
			PRODDISP_Admin::get_instance();
		}

		// Initialize features.
		PRODDISP_Compare::get_instance();
		PRODDISP_Wishlist::get_instance();
		PRODDISP_Quickview::get_instance();

		// Add plugin action links.
		add_filter('plugin_action_links_' . PRODDISP_PLUGIN_BASENAME, array( $this, 'add_plugin_action_links' ));
	}

	/**
	 * Add plugin action links.
	 */
	public function add_plugin_action_links( $links ) {
		$plugin_links = array(
			'<a href="' . admin_url('admin.php?page=product-display') . '">' . __('Settings', 'product-display') . '</a>',
		);
		return array_merge($plugin_links, $links);
	}

	
	/**
	 * Initialize Elementor integration
	 */
	public function init_elementor_integration() {
		// Check if Elementor is installed and active
		if (!did_action('elementor/loaded')) {
			// Hook into elementor/loaded to initialize when Elementor is ready
			add_action('elementor/loaded', array($this, 'init_elementor'));
			return;
		}
		
		// Elementor is already loaded, initialize immediately
		$this->init_elementor();
	}

	/**
	 * Initialize Elementor integration when Elementor is loaded
	 */
	public function init_elementor() {
		// Include Elementor integration files
		require_once PRODDISP_PLUGIN_DIR . 'inc/class-proddisp-elementor.php';
		
		// Initialize Elementor integration
		PRODDISP_Elementor::get_instance();
	}
}
