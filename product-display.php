<?php
/**
 * Plugin Name: Product Display
 * Plugin URI: https://wordpress.org/plugins/product-display
 * Description: Advanced product display with multiple layouts including Grid, Table with customization options.
 * Version: 2.0.1
 * Requires at least: 5.9
 * Requires PHP: 7.2
 * Author: wpazleen
 * Author URI: https://profiles.wordpress.org/wpazleen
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
define('PRODDISP_VERSION', '2.0.1');
define('PRODDISP_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('PRODDISP_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('PRODDISP_PLUGIN_URL', plugin_dir_url(__FILE__));
define('PRODDISP_PLUGIN_BASENAME', plugin_basename(__FILE__));
define('PRODDISP_PLUGIN_FILE', __FILE__); 

// Composer autoload
if ( file_exists(__DIR__ . '/vendor/autoload.php') ) {
	require_once __DIR__ . '/vendor/autoload.php';
}


if ( ! function_exists( 'pd_fs' ) ) {
    // Create a helper function for easy SDK access.
    function pd_fs() {
        global $pd_fs;

        if ( ! isset( $pd_fs ) ) {
            // Include Freemius SDK.
            require_once dirname( __FILE__ ) . '/vendor/freemius/start.php';
            $pd_fs = fs_dynamic_init( array(
                'id'                  => '19582',
                'slug'                => 'product-display',
                'type'                => 'plugin',
                'public_key'          => 'pk_5e7406cb0a5b592c68a76ad7b706c',
                'is_premium'          => false,
				'has_premium_version' => true,
                'has_addons'          => false,
                'has_paid_plans'      => true,
				'is_org_compliant'    => true,
                'menu'                => array(
                    'slug'           => 'product-display',
                    'first-path'     => 'admin.php?page=product-display',
                ),
            ) );
        }

        return $pd_fs;
    }

    // Init Freemius.
    pd_fs();
    // Signal that SDK was initiated.
    do_action( 'pd_fs_loaded' );
}


if ( ! class_exists( 'PRODDISP_Free_Loader' ) ) {
	/**
	 * Main class for Product Display Free version.
	 *
	 * This class handles the initialization of the plugin, checks for WooCommerce,
	 * and sets up hooks for activation and loading.
	 */
	class PRODDISP_Free_Loader {
		/**
		 * The single instance of the class.
		 *
		 * @var PRODDISP_Free_Loader
		 */
		public function __construct() {
			// Register hooks
			add_action('before_woocommerce_init', array($this, 'declare_hpos_compatibility'));
			add_action('plugins_loaded', array($this, 'init'));
			add_action('admin_init', array($this, 'activation_redirect'));
			register_activation_hook(__FILE__, array('PRODDISP_Free_Loader', 'activate'));
		}

		/**
		 * Check if WooCommerce is active.
		 */
		public function check_woocommerce_active() {
			if ( ! class_exists('WooCommerce') ) {
				add_action('admin_notices', array($this, 'woocommerce_missing_notice'));
				return false;
			}
			return true;
		}

		/**
		 * Display admin notice if WooCommerce is not active.
		 */
		public function woocommerce_missing_notice() {
			?>
			<div class="error">
				<p><?php esc_html_e('Product Display requires WooCommerce to be installed and active.', 'product-display'); ?></p>
			</div>
			<?php
		}

		/**
		 * Declare HPOS compatibility.
		 */
		public function declare_hpos_compatibility() {
			if ( class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil') ) {
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
			}
		}

		/**
		 * Load plugin files and Initialize the plugin.
		 */
		public function init() {
			if ( $this->check_woocommerce_active() ) {
				// Include required files.
				require_once PRODDISP_PLUGIN_DIR . 'inc/class-proddisp-loader.php';

				// Initialize the loader.
				PRODDISP_Loader::get_instance();
				do_action('proddisp_free_loaded');
			}
		}

		/**
		 * Redirect to settings page after activation.
		 */
		public function activation_redirect() {
			$redirect = absint(get_option('proddisp_activation_redirect', 0));

			if ( 1 === $redirect ) {
				// Delete the option.
				delete_option('proddisp_activation_redirect');

				// Get total showcase count
				$showcases = get_option('proddisp_saved_showcases', array());
				$total_showcases = count($showcases);

				if ( 0 === $total_showcases ) {
					// No showcases - redirect to get started page
					wp_safe_redirect(admin_url('admin.php?page=product-display&view=get-started'));
				} else {
					// Has showcases - redirect to main plugin page
					wp_safe_redirect(admin_url('admin.php?page=product-display'));
				}
				exit;
			}
		}

		/**
		 * Activation hook.
		 */
		public static function activate() {
			// Activation tasks.
			$instance = new self();
			if ( $instance->check_woocommerce_active() ) {
				update_option('proddisp_activation_redirect', 1);
				if ( ! get_option('proddisp_activated_at') ) {
					update_option('proddisp_activated_at', time());
				}
			}
		}
	}
}

// Initialize the plugin loader
new PRODDISP_Free_Loader();