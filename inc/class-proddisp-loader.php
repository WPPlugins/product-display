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
	}

	/**
	 * Include required files.
	 */
	private function includes() {
		// Core classes.
		require_once PRODDISP_PLUGIN_DIR . 'inc/class-proddisp-assets.php';
		require_once PRODDISP_PLUGIN_DIR . 'inc/class-proddisp-shortcode.php';

		// Admin classes.
		if ( is_admin() ) {
			require_once PRODDISP_PLUGIN_DIR . 'inc/admin/class-proddisp-admin.php';
		}

		// Layout classes.
		require_once PRODDISP_PLUGIN_DIR . 'inc/base/class-proddisp-layout-base.php';

		require_once PRODDISP_PLUGIN_DIR . 'inc/layouts/grid/class-proddisp-grid.php';
		require_once PRODDISP_PLUGIN_DIR . 'inc/layouts/card/class-proddisp-grid-card.php';
		require_once PRODDISP_PLUGIN_DIR . 'inc/layouts/masonry/class-proddisp-grid-masonry.php';



		// Feature classes.
		require_once PRODDISP_PLUGIN_DIR . 'inc/features/class-proddisp-compare.php';
		require_once PRODDISP_PLUGIN_DIR . 'inc/features/class-proddisp-quickview.php';
		require_once PRODDISP_PLUGIN_DIR . 'inc/features/class-proddisp-wishlist.php';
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
}
