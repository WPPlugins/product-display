<?php
/**
 * Plugin Name: Product Display
 * Plugin URI: https://wordpress.org/plugins/product-display
 * Description: Advanced product display with multiple layouts including Grid, Table with customization options.
 * Version: 1.0.0
 * Requires at least: 5.0
 * Requires PHP: 7.2
 * Author: bilkisdev
 * Author URI: https://profiles.wordpress.org/bilkisdev
 * Text Domain: product-display
 * Domain Path: /languages/
 * License: GPL v2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 */

// Exit if accessed directly.
if ( ! defined('ABSPATH') ) {
	exit;
}

// Define plugin constants.
define('PRODDISP_VERSION', '1.0.0');
define('PRODDISP_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('PRODDISP_PLUGIN_URL', plugin_dir_url(__FILE__));
define('PRODDISP_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Load plugin text domain for translations.
 */
function proddisp_check_woocommerce_active() {
	if ( ! class_exists('WooCommerce') ) {
		add_action('admin_notices', 'proddisp_woocommerce_missing_notice');
		return false;
	}
	return true;
}

/**
 * Display admin notice if WooCommerce is not active.
 */
function proddisp_woocommerce_missing_notice() {
	?>
	<div class="error">
		<p><?php esc_html_e('Product Display requires WooCommerce to be installed and active.', 'product-display'); ?></p>
	</div>
	<?php
}


/**
 * Declare HPOS compatibility.
 */
function proddisp_declare_hpos_compatibility() {
	if ( class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil') ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
	}
}
add_action('before_woocommerce_init', 'proddisp_declare_hpos_compatibility');

/**
 * Load plugin files and Initialize the plugin.
 */
function proddisp_init() {
	if ( proddisp_check_woocommerce_active() ) {
		// Include required files.
		require_once PRODDISP_PLUGIN_DIR . 'inc/class-proddisp-loader.php';

		// Initialize the loader.
		PRODDISP_Loader::get_instance();
	}
}
add_action('plugins_loaded', 'proddisp_init');

/**
 * Redirect to settings page after activation.
 */
function proddisp_activation_redirect() {
	$redirect = absint(get_option('proddisp_activation_redirect', 0));

	if ( 1 === $redirect ) {
		// Delete the option.
		delete_option('proddisp_activation_redirect');

		// Redirect to the plugin settings page.
		wp_safe_redirect(admin_url('admin.php?page=product-display'));
		exit;
	}
}
add_action('admin_init', 'proddisp_activation_redirect');

/**
 * Activation hook.
 */
function proddisp_activate() {
	// Activation tasks.
	if ( proddisp_check_woocommerce_active() ) {
		update_option('proddisp_activation_redirect', 1);
	}
}
register_activation_hook(__FILE__, 'proddisp_activate');
