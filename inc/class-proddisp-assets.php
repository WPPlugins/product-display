<?php
/**
 * Assets handler for Product Display.
 *
 * @package Product_Display.
 */

// Exit if accessed directly.
if ( ! defined('ABSPATH') ) {
	exit;
}

/**
 * Class PRODDISP_Assets.
 *
 * This class handles the registration and enqueuing of scripts and styles for the plugin.
 */
class PRODDISP_Assets {
	/**
	 * The single instance of the class.
	 */
	protected static $_instance = null;

	/**
	 * Asset definitions.
	 */
	private $assets = [];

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
		$this->init_assets();
		add_action('admin_enqueue_scripts', array( $this, 'register_admin_assets' ));
		add_action('wp_enqueue_scripts', array( $this, 'register_frontend_assets' ));

		add_action('admin_head', array($this, 'add_admin_menu_styles'));

	}

	/**
	 * Initialize asset definitions.
	 */
	private function init_assets() {
		$this->assets = [
			'styles' => [
				'wcps-styles' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-styles.min.css',
					'deps' => [],
				],

				'wcps-admin-styles' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-admin-style.min.css',
					'deps' => ['wcps-styles'],
				],

				'wcps-slick' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/library/slick.css',
					'deps' => [],
				],
				'wcps-font-awesome' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/library/all.min.css',
					'deps' => [],
				],

			],
			'scripts' => [
				'wcps-admin-scripts' => [
					'src'    => PRODDISP_PLUGIN_URL . 'assets/build/js/wcps-admin-scripts.min.js',
					'deps'   => [ 'jquery', 'wp-color-picker', 'jquery-ui-sortable' ],
					'footer' => true,
				],
				'wcps-scripts' => [
					'src'    => PRODDISP_PLUGIN_URL . 'assets/build/js/wcps-scripts.min.js',
					'deps'   => [ 'jquery' ],
					'footer' => true,
				],
				'wcps-slick' => [
					'src'    => PRODDISP_PLUGIN_URL . 'assets/library/slick.min.js',
					'deps'   => [ 'jquery' ],
					'footer' => true,
				],
				'wcps-imagesloaded' => [
					'src'    => PRODDISP_PLUGIN_URL . 'assets/library/imagesloaded.pkgd.min.js',
					'deps'   => [ 'jquery' ],
					'footer' => true,
				],
				'wcps-masonry' => [
					'src'    => PRODDISP_PLUGIN_URL . 'assets/library/masonry.min.js',
					'deps'   => [ 'jquery' ],
					'footer' => true,
				],
				'wcps-features' => [
					'src'    => PRODDISP_PLUGIN_URL . 'assets/build/js/wcps-features.min.js',
					'deps'   => [ 'jquery' ],
					'footer' => true,
				],
				'wcps-isotope' => [
					'src'    => PRODDISP_PLUGIN_URL . 'assets/library/isotope.pkgd.min.js',
					'deps'   => [ 'jquery' ],
					'footer' => true,
				],
				'toastmaster' => [
					'src'    => PRODDISP_PLUGIN_URL . 'assets/library/toastmaster.min.js',
					'deps'   => [ 'jquery' ],
					'footer' => true,
				],
			],
		];
	}

	/**
	 * Register admin scripts and styles.
	 */
	public function register_admin_assets( $hook ) {

		// Define allowed hooks for this plugin
		$allowed_hooks = array(
			'toplevel_page_product-display',
			'product-display_page_product-display-create',
			'product-display_page_product-display-get-started'
		);

		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );

		// Only load on plugin pages
		if ( ! in_array( $hook, $allowed_hooks ) ) {
			return;
		}

		// Admin CSS.
		$this->register_style('wcps-admin-styles');

		// For preview in admin.
		$this->register_style('wcps-styles');
		$this->register_style('wcps-slick');
		$this->register_style('wcps-font-awesome');

		// Admin JS.
		$this->register_script('wcps-admin-scripts');
		$this->register_script('toastmaster');

		// style & feature 
		$this->register_script('wcps-scripts');
		$this->register_script('wcps-features');
		
		$this->register_script('wcps-slick');

		// WordPress color picker.
		wp_enqueue_style('wp-color-picker');

		// WordPress media uploader.
		wp_enqueue_media();

		// Localize admin script with pro status
		wp_localize_script('wcps-admin-scripts', 'proddisp_admin_params', array(
			'is_pro_active' => PRODDISP_Loader::is_pro_active(),
		));

		// Enqueue Freemius Checkout for admin
		wp_enqueue_script('freemius_checkout', '//checkout.freemius.com/checkout.min.js', array('jquery'), '1.0.0', true);
	}

	/**
	 * Register frontend scripts and styles.
	 */
	public function register_frontend_assets() {
		// Register all frontend assets.
		foreach ( $this->assets['styles'] as $handle => $style ) {
			if ( $handle !== 'wcps-admin-styles' ) {
				$this->register_style($handle, false);
			}
		}

		foreach ( $this->assets['scripts'] as $handle => $script ) {
			if ( $handle !== 'wcps-admin-scripts' ) {
				$this->register_script($handle, false);
			}
		}

		// Localize script.
		wp_localize_script('wcps-scripts', 'proddisp_params', array(
			'ajax_url' => admin_url('admin-ajax.php'),
			'nonce' => wp_create_nonce('wcps-nonce'),
		));

		wp_enqueue_script('wcps-isotope');
	}

	/**
	 * Helper to register a style.
	 */
	private function register_style( $handle, $enqueue = true ) {
		if ( isset($this->assets['styles'][ $handle ]) ) {
			$style = $this->assets['styles'][ $handle ];
			wp_register_style(
				$handle,
				$style['src'],
				$style['deps'],
				PRODDISP_VERSION
			);

			if ( $enqueue ) {
				wp_enqueue_style($handle);
			}
		}
	}

	/**
	 * Helper to register a script.
	 */
	private function register_script( $handle, $enqueue = true ) {
		if ( isset($this->assets['scripts'][ $handle ]) ) {
			$script = $this->assets['scripts'][ $handle ];
			wp_register_script(
				$handle,
				$script['src'],
				$script['deps'],
				PRODDISP_VERSION,
				$script['footer']
			);

			if ( $enqueue ) {
				wp_enqueue_script($handle);
			}
		}
	}

	/**
	 * Enqueue frontend assets.
	 */
	public function enqueue_frontend_assets() {
		wp_enqueue_style('wcps-styles');
		wp_enqueue_style('wcps-font-awesome');
		wp_enqueue_script('wcps-scripts');
	}

	/**
	 * Enqueue feature assets.
	 */
	public function enqueue_feature_assets() {
		wp_enqueue_script('wcps-features');
	}

	/**
	 * Enqueue slider assets.
	 */
	public function enqueue_slider_assets() {
		wp_enqueue_style('wcps-slick');
		wp_enqueue_script('wcps-slick');
	}
	
	public function enqueue_masonry_assets() {
		wp_enqueue_script('wcps-imagesloaded');
		wp_enqueue_script('wcps-masonry');
	}

	/**
	 * Add this method to your main plugin class or assets class
	 */
	public function add_admin_menu_styles() {
		?>
		<style>
		#adminmenu .toplevel_page_product-display .wp-menu-image img {
			width: 35px;
			padding: 6px;
			opacity: 0.6;
			filter: brightness(0) invert(1);
			transition: all 0.3s ease;
		}
		
		#adminmenu .toplevel_page_product-display .wp-menu-image {
			display: flex;
			align-items: center;
			justify-content: center;
		}
		</style>
		<?php
	}
}
