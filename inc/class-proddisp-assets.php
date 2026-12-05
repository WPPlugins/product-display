<?php
/**
 * Assets handler for Product Display.
 *
 * @package Product_Display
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
	 * Option holding, per showcase, the style handles its last renders enqueued.
	 * Lets the next page view enqueue them in <head> instead of the footer.
	 */
	const PRELOAD_OPTION = 'proddisp_style_preload';

	/**
	 * Maximum number of showcase entries kept in the preload map.
	 */
	const PRELOAD_MAX_ENTRIES = 100;

	/**
	 * Stack of style queues saved while a showcase render is being captured.
	 *
	 * @var array
	 */
	private $capture_stack = [];

	/**
	 * Preload map, lazily loaded from PRELOAD_OPTION.
	 *
	 * @var array|null
	 */
	private $preload_map = null;

	/**
	 * Whether the preload map changed during this request.
	 *
	 * @var bool
	 */
	private $preload_dirty = false;

	/**
	 * Extra showcase keys to preload, added by features that inject showcases.
	 *
	 * @var array
	 */
	private $manual_preload_keys = [];

	/**
	 * Showcase IDs whose styles are in <head> (preloaded, or rendered before wp_head).
	 *
	 * @var array
	 */
	private $head_ready_ids = [];

	/**
	 * Showcase IDs rendered during this request.
	 *
	 * @var array
	 */
	private $rendered_ids = [];

	/**
	 * Showcase IDs whose custom CSS has already been printed.
	 *
	 * @var array
	 */
	private $custom_css_printed = [];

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
		add_action('admin_head', array( $this, 'add_admin_menu_styles' ));
		// Enqueue styles of showcases detected on the page so they print in <head>.
		add_action('wp_enqueue_scripts', array( $this, 'preload_detected_showcase_styles' ), 20);
		// Custom CSS in <head>, priority 999 = after every stylesheet printed in <head>.
		add_action('wp_head', array( $this, 'output_custom_css_in_head' ), 999);
		// Custom CSS for showcases whose styles printed late, after the late styles (wp_footer 20).
		add_action('wp_footer', array( $this, 'output_late_custom_css' ), 21);
		add_action('shutdown', array( $this, 'save_preload_map' ));
	}

	/**
	 * Initialize asset definitions.
	 */
	private function init_assets() {
		$this->assets = [
			'styles' => [
				'wcps-admin-styles' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/react-admin.min.css',
					'deps' => [],
				],
				'wcps-admin-styles-2' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-admin-style-2.min.css',
					'deps' => [],
				],
				'wcps-get-started' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-get-started.min.css',
					'deps' => [],
				],
				'wcps-styles' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-styles.min.css',
					'deps' => [],
				],
				'wcps-style-caption' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-style-caption.min.css',
					'deps' => [],
				],
				'wcps-style-slider' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-style-slider.min.css',
					'deps' => [],
				],
				'wcps-style-table' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-style-table.min.css',
					'deps' => [],
				],
				'wcps-style-flip' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-style-flip.min.css',
					'deps' => [],
				],
				'wcps-style-card' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-style-card.min.css',
					'deps' => [],
				],
				'wcps-style-cta' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-style-cta.min.css',
					'deps' => [],
				],
				'wcps-style-reveal' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-style-reveal.min.css',
					'deps' => [],
				],
				'wcps-style-story' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-style-story.min.css',
					'deps' => [],
				],
				'wcps-style-list' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-style-list.min.css',
					'deps' => [],
				],
				'wcps-style-grid' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-style-grid.min.css',
					'deps' => [],
				],
				'wcps-style-showcase' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-style-showcase.min.css',
					'deps' => [],
				],
				'wcps-style-masonry' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-style-masonry.min.css',
					'deps' => [],
				],
				'wcps-style-gallery' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-style-gallery.min.css',
					'deps' => [],
				],
				'wcps-style-category-tabs' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-style-category-tabs.min.css',
					'deps' => [],
				],

				'wcps-hover-swap' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-hover-swap-style.min.css',
					'deps' => [],
				],

				'wcps-slick' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/library/slick.css',
					'deps' => [],
				],
				'wcps-font-awesome' => [
					/*
					 'src'  => 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css',
					'deps' => [], */
					'src'  => PRODDISP_PLUGIN_URL . 'assets/library/all.min.css',
					'deps' => [],
				],
				'wcps-shop-integration' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/css/shop-integration-frontend.css',
					'deps' => [],
				],
				'wcps-cart-style' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-cart-style.min.css',
					'deps' => [ 'wcps-font-awesome' ],
				],
				'wcps-filter-style' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-filter-style.min.css',
					'deps' => [ 'wcps-font-awesome' ],
				],
				// Frontend filter layout handle (no FontAwesome dependency). Registered
				// up front so it can be preloaded in <head>.
				'proddisp-filter-style' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-filter-style.min.css',
					'deps' => [],
				],
				'wcps-wishlist-style' => [
					'src'  => PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-wishlist-style.min.css',
					'deps' => [ 'wcps-font-awesome' ],
				],
			],
			'scripts' => [
				'wcps-admin-styles' => [
					'src'    => PRODDISP_PLUGIN_URL . 'assets/build/js/react-admin.min.js',
					'deps'   => [ 'wp-element', 'jquery', 'wp-color-picker', 'jquery-ui-sortable', 'wp-util' ],
					'footer' => true,
				],
				'wcps-scripts' => [
					'src'    => PRODDISP_PLUGIN_URL . 'assets/build/js/wcps-scripts.min.js', // Frontend scripts for shortcode display
					'deps'   => [ 'jquery' ],
					'footer' => true,
				],

				'wcps-hover-swap' => [
					'src'    => PRODDISP_PLUGIN_URL . 'assets/build/js/wcps-hover-swap.min.js',
					'deps'   => [],
					'footer' => true,
				],

				'wcps-reveal' => [
					'src'    => PRODDISP_PLUGIN_URL . 'assets/build/js/wcps-reveal.min.js',
					'deps'   => [],
					'footer' => true,
					'defer'  => true,
				],
				'wcps-story' => [
					'src'    => PRODDISP_PLUGIN_URL . 'assets/build/js/wcps-story.min.js',
					'deps'   => [],
					'footer' => true,
					'defer'  => true,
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
		$is_plugin_page = ( $hook === 'toplevel_page_product-display' ) || ( strpos( $hook, 'product-display' ) !== false );

		// Remove admin notices on our pages for cleaner interface
		if ( $is_plugin_page ) {
			remove_all_actions( 'admin_notices' );
			remove_all_actions( 'all_admin_notices' );
		}

		// Only load on plugin pages
		if ( ! $is_plugin_page ) {
			return;
		}

		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );

		// React Admin CSS and JS
		$this->register_style('wcps-admin-styles');
		$this->register_script('wcps-admin-styles');

		// Frontend styles for preview in admin
		$this->register_style('wcps-styles');
		$this->register_style('wcps-style-caption');
		$this->register_style('wcps-slick');
		$this->register_style('wcps-font-awesome');
		
		// Load all layout-specific styles for admin preview and layout selection
		$this->register_style('wcps-style-slider');
		$this->register_style('wcps-style-table');
		$this->register_style('wcps-style-flip');
		$this->register_style('wcps-style-card');
		$this->register_style('wcps-style-cta');
		$this->register_style('wcps-style-reveal');
		$this->register_style('wcps-style-story');
		$this->register_style('wcps-style-list');
		$this->register_style('wcps-style-grid');
		$this->register_style('wcps-style-showcase');
		$this->register_style('wcps-style-masonry');
		$this->register_style('wcps-style-gallery');
		$this->register_style('wcps-style-category-tabs');
		$this->register_style('wcps-filter-style');
		$this->register_style('wcps-cart-style');
		$this->register_style('wcps-hover-swap');

		// Frontend scripts for preview functionality
		$this->register_script('wcps-scripts');
		$this->register_script('wcps-slick'); // Add Slick.js for slider previews
		$this->register_script('wcps-features');
		$this->register_script('toastmaster');
		$this->register_script('wcps-hover-swap');
		// Hover Reveal and Scroll Story engines (editor preview + layout picker).
		$this->register_script('wcps-reveal');
		$this->register_script('wcps-story');

		// Localize React admin script
		wp_localize_script('wcps-admin-styles', 'proddispAdmin', array(
			'ajaxUrl' => admin_url('admin-ajax.php'),
			'adminUrl' => admin_url(),
			'siteUrl'     => get_site_url(),
			'nonce' => wp_create_nonce('proddisp_admin_nonce'),
			'pluginUrl' => PRODDISP_PLUGIN_URL,
			'restUrl' => rest_url('wp/v2/'),
			'restNonce' => wp_create_nonce('wp_rest'),
			'isProActive' => PRODDISP_Loader::is_pro_active(),
			'hoverSwap' => class_exists('PRODDISP_Hover_Swap') ? PRODDISP_Hover_Swap::get_admin_config() : array(),
			'fontAwesome' => array(
				'version' => '6.4.0',
				'loaded' => true,
				'icons' => $this->get_fontawesome_icons(),
			),
		));
	}

	/**
	 * Register frontend scripts and styles.
	 */
	public function register_frontend_assets() {
		// Register all frontend assets without enqueuing
		foreach ( $this->assets['styles'] as $handle => $style ) {
			if ( $handle !== 'wcps-admin-styles' ) {
				$this->register_style($handle, false);
			}
		}

		foreach ( $this->assets['scripts'] as $handle => $script ) {
			if ( $handle !== 'wcps-admin-styles' ) {
				$this->register_script($handle, false);
			}
		}

		// Localize frontend scripts with proper nonce and parameters
		wp_localize_script('wcps-scripts', 'proddisp_params', array(
			'ajax_url' => admin_url('admin-ajax.php'),
			'nonce' => wp_create_nonce('wcps-nonce'),
			'i18n' => array(
				'empty_wishlist' => __('Your wishlist is empty', 'product-display'),
				'added_to_cart' => __('Product added to cart!', 'product-display'),
				'error_occurred' => __('An error occurred. Please try again.', 'product-display'),
			),
		));

		wp_localize_script('wcps-features', 'proddisp_params', array(
			'ajax_url' => admin_url('admin-ajax.php'),
			'nonce' => wp_create_nonce('wcps-nonce'),
			'cart_url' => function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/cart/'),
			'i18n' => array(
				'empty_wishlist' => __('Your wishlist is empty', 'product-display'),
				'added_to_cart' => __('Product added to cart!', 'product-display'),
				'error_occurred' => __('An error occurred. Please try again.', 'product-display'),
			),
		));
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
			$in_footer = ! empty($script['defer'])
				? array( 'in_footer' => true, 'strategy' => 'defer' ) // WP 6.3+; older versions read this as in_footer.
				: $script['footer'];
			wp_register_script(
				$handle,
				$script['src'],
				$script['deps'],
				PRODDISP_VERSION,
				$in_footer
			);

			if ( $enqueue ) {
				wp_enqueue_script($handle);
			}
		}
	}

	/**
	 * Enqueue Hover Image Swap (PRO) assets — only when a showcase uses it.
	 */
	public function enqueue_hover_swap_assets() {
		wp_enqueue_style('wcps-hover-swap');
		wp_enqueue_script('wcps-hover-swap');
	}

	/**
	 * Enqueue frontend assets for shortcode display.
	 */
	public function enqueue_frontend_assets() {
		// Shared base only. Layout styles and libraries (caption, slick, masonry,
		// imagesLoaded) are enqueued by the layout classes that actually use them.
		wp_enqueue_style('wcps-styles');
		wp_enqueue_script('wcps-scripts');
		wp_enqueue_script('wcps-features');

		// Enqueue shop integration styles if on shop pages
		if ( $this->is_shop_page() ) {
			wp_enqueue_style('wcps-shop-integration');
		}

		/**
		 * Fires when the shared frontend assets of a showcase are enqueued.
		 * Used by Product Display Pro to enqueue its base stylesheet.
		 */
		do_action('proddisp_enqueue_frontend_assets');
	}

	/**
	 * Enqueue every layout stylesheet and the slider library.
	 * For page-builder previews, where showcases are inserted by AJAX after the
	 * page's styles were printed.
	 */
	public function enqueue_all_layout_styles() {
		$handles = array(
			'wcps-styles',
			'wcps-style-caption',
			'wcps-style-slider',
			'wcps-style-table',
			'wcps-style-flip',
			'wcps-style-card',
			'wcps-style-cta',
			'wcps-style-reveal',
			'wcps-style-story',
			'wcps-style-list',
			'wcps-style-grid',
			'wcps-style-gallery',
			'wcps-style-category-tabs',
			'wcps-hover-swap',
			'wcps-slick',
			'proddisp-filter-style',
		);
		foreach ( $handles as $handle ) {
			wp_enqueue_style($handle);
		}

		// Self-initialising engines: showcases are inserted live in builder previews.
		wp_enqueue_script('wcps-reveal');
		wp_enqueue_script('wcps-story');

		/**
		 * Fires when every layout stylesheet is requested (page-builder previews).
		 * Used by Product Display Pro to enqueue all of its layout stylesheets.
		 */
		do_action('proddisp_enqueue_all_layout_styles');
	}

	/*
	|--------------------------------------------------------------------------
	| Head preloading of showcase styles
	|--------------------------------------------------------------------------
	|
	| Showcases render inside the_content, after wp_head, so the styles their
	| layouts enqueue would print in the footer (flash of unstyled content,
	| and custom CSS in <head> losing the cascade). Each render records the
	| style handles it enqueued, keyed by showcase. On later views, showcases
	| found in the page's content are looked up and their styles enqueued
	| before wp_head. A showcase not found or not yet recorded still loads
	| its styles late, as before.
	*/

	/**
	 * Start recording the styles a showcase render enqueues.
	 * Must be paired with end_style_capture().
	 */
	public function begin_style_capture() {
		$styles = wp_styles();
		$queue  = array_values($styles->queue);
		$args   = $styles->args;

		$this->capture_stack[] = array(
			'queue' => $queue,
			'args'  => $args,
		);

		// Empty the queue so the render's enqueues are seen even for handles
		// already queued. dequeue() also resets WP_Dependencies' private cache
		// of queued dependencies.
		if ( ! empty($queue) ) {
			$styles->queue = array( $queue[0] );
			$styles->dequeue($queue[0]);
			$styles->args = $args;
		}
	}

	/**
	 * Stop recording, restore the style queue and remember what the render needed.
	 *
	 * @param array $atts Attributes the showcase was rendered with.
	 */
	public function end_style_capture( $atts ) {
		$saved = array_pop($this->capture_stack);
		if ( null === $saved ) {
			return;
		}

		$styles   = wp_styles();
		$captured = array_values($styles->queue);
		$args     = array_merge($saved['args'], $styles->args);

		// Previous queue first, then the new handles: the same order as before.
		$final = array_values(array_unique(array_merge($saved['queue'], $captured)));
		if ( ! empty($final) ) {
			// Re-add the last handle through enqueue() to reset the private cache.
			$last          = array_pop($final);
			$styles->queue = $final;
			$styles->enqueue($last);
		} else {
			$styles->queue = array();
		}
		$styles->args = $args;

		$atts = is_array($atts) ? $atts : array();
		$id   = isset($atts['id']) ? absint($atts['id']) : 0;
		if ( $id ) {
			$this->rendered_ids[ $id ] = true;
			if ( ! did_action('wp_head') ) {
				// Rendered before <head> was printed (block themes): styles are in <head>.
				$this->head_ready_ids[ $id ] = true;
			}
		}

		if ( $this->can_record_preload() ) {
			$this->record_preload($this->get_preload_key($atts), $captured);
		}
	}

	/**
	 * Ask for a showcase's styles to be preloaded in <head> on this request.
	 * Call before wp_enqueue_scripts (e.g. on template_redirect).
	 *
	 * @param int|string $showcase_id Saved showcase ID.
	 */
	public function preload_showcase( $showcase_id ) {
		$showcase_id = absint($showcase_id);
		if ( $showcase_id ) {
			$this->manual_preload_keys[] = 'id:' . $showcase_id;
		}
	}

	/**
	 * Enqueue the recorded styles of showcases found on the current page.
	 */
	public function preload_detected_showcase_styles() {
		if ( is_admin() ) {
			return;
		}

		$keys = array_merge($this->detect_showcase_keys(), $this->manual_preload_keys);

		/**
		 * Filters the showcase keys ('id:<showcase id>') whose styles are
		 * preloaded in <head> on this request.
		 *
		 * @param string[] $keys Showcase keys.
		 */
		$keys = (array) apply_filters('proddisp_preload_showcase_keys', $keys);
		if ( empty($keys) ) {
			return;
		}

		$map = $this->get_preload_map();
		foreach ( array_unique($keys) as $key ) {
			if ( empty($map[ $key ]['s']) || ! isset($map[ $key ]['v']) || $map[ $key ]['v'] !== $this->get_preload_version($key) ) {
				continue;
			}

			$complete = true;
			foreach ( (array) $map[ $key ]['s'] as $handle ) {
				if ( wp_style_is($handle, 'registered') ) {
					wp_enqueue_style($handle);
				} else {
					$complete = false;
				}
			}

			if ( $complete && 0 === strpos($key, 'id:') ) {
				$this->head_ready_ids[ absint(substr($key, 3)) ] = true;
			}
		}
	}

	/**
	 * Find the showcases in the current singular post's content: shortcodes,
	 * Gutenberg blocks and Elementor widgets.
	 *
	 * @return string[] Showcase keys.
	 */
	private function detect_showcase_keys() {
		if ( ! is_singular() ) {
			return array();
		}

		$post = get_queried_object();
		if ( ! $post instanceof WP_Post ) {
			return array();
		}

		$keys    = array();
		$content = (string) $post->post_content;

		// Shortcodes: [product_display ...] and [product_filter ...].
		if ( false !== strpos($content, '[product_') ) {
			$regex = get_shortcode_regex(array( 'product_display', 'product_filter' ));
			if ( preg_match_all('/' . $regex . '/', $content, $matches, PREG_SET_ORDER) ) {
				foreach ( $matches as $match ) {
					if ( '[' === $match[1] && ']' === $match[6] ) {
						continue; // Escaped [[shortcode]].
					}
					$atts = shortcode_parse_atts($match[3]);
					$atts = is_array($atts) ? $atts : array();
					if ( 'product_filter' === $match[2] ) {
						$atts['layout'] = 'filter';
					}
					$keys[] = $this->get_preload_key($atts);
				}
			}
		}

		// Gutenberg blocks: <!-- wp:product-display/showcase {"showcaseId":"5"} /-->.
		if ( false !== strpos($content, 'wp:product-display/showcase') ) {
			if ( preg_match_all('#<!--\s+wp:product-display/showcase\s+(\{.*?\})\s+/?-->#s', $content, $matches) ) {
				foreach ( $matches[1] as $json ) {
					$attributes = json_decode($json, true);
					if ( ! empty($attributes['showcaseId']) ) {
						$keys[] = 'id:' . absint($attributes['showcaseId']);
					}
				}
			}
		}

		// Elementor widgets.
		if ( defined('ELEMENTOR_VERSION') && 'builder' === get_post_meta($post->ID, '_elementor_edit_mode', true) ) {
			$data = get_post_meta($post->ID, '_elementor_data', true);
			if ( is_array($data) ) {
				$data = wp_json_encode($data);
			}
			if ( is_string($data) && false !== strpos($data, 'product-display-showcase') ) {
				if ( preg_match_all('/"showcase_id"\s*:\s*"?(\d+)"?/', $data, $matches) ) {
					foreach ( $matches[1] as $showcase_id ) {
						$keys[] = 'id:' . absint($showcase_id);
					}
				}
			}
		}

		return $keys;
	}

	/**
	 * Key of a showcase in the preload map.
	 *
	 * @param array $atts Raw shortcode attributes.
	 * @return string
	 */
	private function get_preload_key( $atts ) {
		$atts = is_array($atts) ? $atts : array();
		if ( ! empty($atts['id']) ) {
			return 'id:' . absint($atts['id']);
		}

		$atts = array_map('strval', array_filter($atts, 'is_scalar'));
		ksort($atts);
		return 'atts:' . md5((string) wp_json_encode($atts));
	}

	/**
	 * Version of a preload entry: changes when the plugins update, Pro is
	 * toggled or the showcase is saved, which discards the entry.
	 *
	 * @param string $key Preload key.
	 * @return string|false False when the showcase no longer exists.
	 */
	private function get_preload_version( $key ) {
		$version = PRODDISP_VERSION . '|' . ( defined('PRODDISP_PRO_VERSION') ? PRODDISP_PRO_VERSION : '' ) . '|' . ( PRODDISP_Loader::is_pro_active() ? '1' : '0' );

		if ( 0 === strpos($key, 'id:') ) {
			$showcases = get_option('proddisp_saved_showcases', array());
			$id        = absint(substr($key, 3));
			if ( ! is_array($showcases) || ! isset($showcases[ $id ]) ) {
				return false;
			}
			$version .= '|' . md5(serialize($showcases[ $id ])); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Hash only.
		}

		return md5($version);
	}

	/**
	 * Whether this request's renders reflect a real frontend view.
	 * Editor previews enqueue every layout, AJAX/REST renders are partial.
	 *
	 * @return bool
	 */
	private function can_record_preload() {
		if ( is_admin() || wp_doing_ajax() || ( defined('REST_REQUEST') && REST_REQUEST ) || is_feed() || is_embed() ) {
			return false;
		}
		return ! $this->is_builder_preview();
	}

	/**
	 * Whether the request is a page-builder or customizer preview.
	 *
	 * @return bool
	 */
	private function is_builder_preview() {
		if ( is_customize_preview() ) {
			return true;
		}
		if ( isset($_GET['elementor-preview']) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check.
			return true;
		}
		if ( class_exists('\Elementor\Plugin') && isset(\Elementor\Plugin::$instance->preview) && \Elementor\Plugin::$instance->preview->is_preview_mode() ) {
			return true;
		}
		return false;
	}

	/**
	 * Merge captured handles into a showcase's preload entry.
	 *
	 * @param string $key     Preload key.
	 * @param array  $handles Style handles the render enqueued.
	 */
	private function record_preload( $key, $handles ) {
		// Only this plugin's (and Pro's) own stylesheets.
		$handles = array_values(array_filter((array) $handles, function ( $handle ) {
			return 0 === strpos($handle, 'wcps-') || 0 === strpos($handle, 'proddisp-');
		}));
		if ( empty($handles) ) {
			return;
		}

		$version = $this->get_preload_version($key);
		if ( false === $version ) {
			return;
		}

		$map   = $this->get_preload_map();
		$entry = isset($map[ $key ]) ? $map[ $key ] : array();

		if ( ! isset($entry['v']) || $entry['v'] !== $version || empty($entry['s']) ) {
			$merged = $handles;
		} else {
			// Union: a showcase can need more styles on some renders (overrides, data).
			$merged = array_values(array_unique(array_merge((array) $entry['s'], $handles)));
			if ( count($merged) === count($entry['s']) ) {
				return; // Nothing new.
			}
		}

		unset($map[ $key ]);
		$map[ $key ] = array(
			'v' => $version,
			's' => $merged,
		);
		if ( count($map) > self::PRELOAD_MAX_ENTRIES ) {
			$map = array_slice($map, -self::PRELOAD_MAX_ENTRIES, null, true);
		}

		$this->preload_map   = $map;
		$this->preload_dirty = true;
	}

	/**
	 * Get the preload map.
	 *
	 * @return array
	 */
	private function get_preload_map() {
		if ( null === $this->preload_map ) {
			$map               = get_option(self::PRELOAD_OPTION, array());
			$this->preload_map = is_array($map) ? $map : array();
		}
		return $this->preload_map;
	}

	/**
	 * Save the preload map at the end of the request if it changed.
	 */
	public function save_preload_map() {
		if ( $this->preload_dirty ) {
			update_option(self::PRELOAD_OPTION, $this->preload_map, true);
			$this->preload_dirty = false;
		}
	}

	/**
	 * Output per-showcase custom CSS in <head> at priority 999, after every
	 * stylesheet printed in <head>, so its selectors win without !important.
	 *
	 * Only for showcases on this page whose styles are in <head>. Showcases
	 * whose styles print late get their custom CSS after those, in the footer.
	 * Builder and customizer previews get all of it, as showcases are added live.
	 */
	public function output_custom_css_in_head() {
		if ( $this->is_builder_preview() ) {
			$all_css = get_option( 'proddisp_custom_css', array() );
			$ids     = is_array($all_css) ? array_keys($all_css) : array();
		} else {
			$ids = array_keys($this->head_ready_ids);
		}

		$this->print_custom_css($ids, 'product-display-custom-style');
	}

	/**
	 * Output custom CSS for showcases rendered after <head>, once their late
	 * styles have printed (wp_footer priority 20).
	 */
	public function output_late_custom_css() {
		$this->print_custom_css(array_keys($this->rendered_ids), 'product-display-custom-style-late');
	}

	/**
	 * Print the saved custom CSS of the given showcases, each at most once.
	 *
	 * @param array  $ids       Showcase IDs.
	 * @param string $element_id HTML id of the <style> element.
	 */
	private function print_custom_css( $ids, $element_id ) {
		if ( empty($ids) ) {
			return;
		}

		$all_css = get_option( 'proddisp_custom_css', array() );
		if ( empty( $all_css ) || ! is_array( $all_css ) ) {
			return;
		}

		// Only output CSS for showcases that still exist
		$existing_showcases = get_option( 'proddisp_saved_showcases', array() );

		$combined = '';
		foreach ( $ids as $showcase_id ) {
			$showcase_id = absint( $showcase_id );
			if ( ! $showcase_id || isset($this->custom_css_printed[ $showcase_id ]) || ! isset($all_css[ $showcase_id ]) ) {
				continue;
			}
			$css = trim( (string) $all_css[ $showcase_id ] );
			if ( $css && isset( $existing_showcases[ $showcase_id ] ) ) {
				$combined .= "\n/* PD — #" . $showcase_id . " */\n" . $css . "\n";
				$this->custom_css_printed[ $showcase_id ] = true;
			}
		}

		if ( $combined ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSS is stored by admin-only AJAX handler; HTML tags are stripped with preg_replace on save.
			echo '<style id="' . esc_attr($element_id) . "\">\n" . $combined . "\n</style>\n";
		}
	}

	/**
	 * Conditionally enqueue FontAwesome based on shortcode settings.
	 * 
	 * @param array $settings Shortcode settings to check for features that need FontAwesome.
	 */
	public function maybe_enqueue_fontawesome_for_shortcode( $settings ) {
		$needs_fontawesome = false;

		// Check if any features that need FontAwesome are enabled
		if ( isset($settings['show_compare']) && $settings['show_compare'] === 'yes' ) {
			$needs_fontawesome = true;
		}
		
		if ( isset($settings['show_quickview']) && $settings['show_quickview'] === 'yes' ) {
			$needs_fontawesome = true;
		}
		
		if ( isset($settings['show_wishlist']) && $settings['show_wishlist'] === 'yes' ) {
			$needs_fontawesome = true;
		}

		// Load FontAwesome only if needed
		if ( $needs_fontawesome ) {
			wp_enqueue_style('wcps-font-awesome');
		}
	}

	/**
	 * Check if current page is a shop-related page
	 */
	private function is_shop_page() {
		return is_shop() || is_product_category() || is_product_tag() || is_product_taxonomy();
	}

	/**
	 * Enqueue shop integration assets
	 */
	public function enqueue_shop_integration_assets() {
		wp_enqueue_style('wcps-shop-integration');
	}

	/**
	 * Enqueue feature assets for advanced layouts.
	 */
	public function enqueue_feature_assets() {
		wp_enqueue_script('wcps-features');
	}

	/**
	 * Enqueue slider assets for slider layouts.
	 */
	public function enqueue_slider_assets() {
		wp_enqueue_style('wcps-slick');
		wp_enqueue_script('wcps-slick');
	}

	/**
	 * Enqueue masonry assets for masonry layouts.
	 */
	public function enqueue_masonry_assets() {
		wp_enqueue_script('wcps-imagesloaded');
		wp_enqueue_script('wcps-masonry');
	}

	/**
	 * Enqueue isotope assets for filtering.
	 */
	public function enqueue_isotope_assets() {
		wp_enqueue_script('wcps-isotope');
	}

	/**
	 * Enqueue caption assets for caption layouts.
	 */
	public function enqueue_caption_assets() {
		wp_enqueue_style('wcps-style-caption');
	}

	/**
	 * Enqueue slider assets for slider layouts.
	 */
	public function enqueue_slider_style_assets() {
		wp_enqueue_style('wcps-style-slider');
	}

	/**
	 * Enqueue table assets for table layouts.
	 */
	public function enqueue_table_style_assets() {
		wp_enqueue_style('wcps-style-table');
	}

	/**
	 * Enqueue flip assets for flip layouts.
	 */
	public function enqueue_flip_style_assets() {
		wp_enqueue_style('wcps-style-flip');
	}

	/**
	 * Enqueue card assets for card layouts.
	 */
	public function enqueue_card_style_assets() {
		wp_enqueue_style('wcps-style-card');
	}

	/**
	 * Enqueue cta assets for cta layouts.
	 */
	public function enqueue_cta_style_assets() {
		wp_enqueue_style('wcps-style-cta');
	}

	/**
	 * Enqueue list assets for list layouts.
	 */
	public function enqueue_list_style_assets() {
		wp_enqueue_style('wcps-style-list');
	}

	/**
	 * Enqueue grid assets for grid layouts.
	 */
	public function enqueue_grid_style_assets() {
		wp_enqueue_style('wcps-style-grid');
	}

	/**
	 * Enqueue showcase assets for showcase layouts.
	 */
	public function enqueue_showcase_style_assets() {
		$this->enqueue_style_if_not_empty('wcps-style-showcase', 'wcps-style-showcase.min.css');
	}

	/**
	 * Enqueue masonry assets for masonry layouts.
	 */
	public function enqueue_masonry_style_assets() {
		$this->enqueue_style_if_not_empty('wcps-style-masonry', 'wcps-style-masonry.min.css');
	}

	/**
	 * Enqueue imagesLoaded for layouts that wait for images (gallery).
	 */
	public function enqueue_imagesloaded_assets() {
		wp_enqueue_script('wcps-imagesloaded');
	}

	/**
	 * Enqueue a built stylesheet unless the file is empty: an empty layout
	 * stylesheet would cost a request for nothing.
	 *
	 * @param string $handle Style handle.
	 * @param string $file   File name in assets/build/css/.
	 */
	private function enqueue_style_if_not_empty( $handle, $file ) {
		static $sizes = array();

		if ( ! isset($sizes[ $file ]) ) {
			$path           = PRODDISP_PLUGIN_DIR . 'assets/build/css/' . $file;
			$sizes[ $file ] = file_exists($path) ? (int) filesize($path) : 1;
		}

		if ( $sizes[ $file ] > 0 ) {
			wp_enqueue_style($handle);
		}
	}

	/**
	 * Enqueue Hover Reveal assets (style + engine).
	 */
	public function enqueue_reveal_assets() {
		wp_enqueue_style('wcps-style-reveal');
		wp_enqueue_script('wcps-reveal');
	}

	/**
	 * Enqueue Scroll Story assets (style + engine).
	 */
	public function enqueue_story_assets() {
		wp_enqueue_style('wcps-style-story');
		wp_enqueue_script('wcps-story');
	}

	/**
	 * Enqueue gallery assets for gallery layouts.
	 */
	public function enqueue_gallery_style_assets() {
		wp_enqueue_style('wcps-style-gallery');
	}

	/**
	 * Enqueue category tabs assets for category tabs layouts.
	 */
	public function enqueue_category_tabs_style_assets() {
		wp_enqueue_style('wcps-style-category-tabs');
	}

	/**
	 * Get Font Awesome icon classes for use in JavaScript
	 * Returns comprehensive FontAwesome 6.4.0 icon library organized by categories
	 */
	private function get_fontawesome_icons() {
		return array(
			'Shopping & E-commerce' => array(
				'fas fa-shopping-cart' => 'Shopping Cart',
				'fas fa-shopping-bag' => 'Shopping Bag',
				'fas fa-shopping-basket' => 'Shopping Basket',
				'fas fa-cart-plus' => 'Add to Cart',
				'fas fa-cart-arrow-down' => 'Cart Download',
				'fas fa-credit-card' => 'Credit Card',
				'far fa-credit-card' => 'Credit Card Outline',
				'fas fa-money-bill' => 'Money Bill',
				'fas fa-money-bill-wave' => 'Money Bill Wave',
				'fas fa-coins' => 'Coins',
				'fas fa-dollar-sign' => 'Dollar Sign',
				'fas fa-euro-sign' => 'Euro Sign',
				'fas fa-pound-sign' => 'Pound Sign',
				'fas fa-yen-sign' => 'Yen Sign',
				'fas fa-store' => 'Store',
				'fas fa-store-alt' => 'Store Alt',
				'fas fa-cash-register' => 'Cash Register',
				'fas fa-receipt' => 'Receipt',
				'fas fa-tag' => 'Tag',
				'fas fa-tags' => 'Tags',
				'fas fa-gift' => 'Gift',
				'fas fa-percent' => 'Percent',
				'fas fa-percentage' => 'Percentage',
				'fas fa-wallet' => 'Wallet',
				'fas fa-piggy-bank' => 'Piggy Bank',
				'fas fa-hand-holding-usd' => 'Hand Holding USD',
			),
			'Actions & Interactions' => array(
				'fas fa-heart' => 'Heart',
				'far fa-heart' => 'Heart Outline',
				'fas fa-heart-broken' => 'Heart Broken',
				'fas fa-eye' => 'Eye',
				'far fa-eye' => 'Eye Outline',
				'fas fa-eye-slash' => 'Eye Slash',
				'far fa-eye-slash' => 'Eye Slash Outline',
				'fas fa-balance-scale' => 'Balance Scale',
				'fas fa-balance-scale-left' => 'Balance Scale Left',
				'fas fa-balance-scale-right' => 'Balance Scale Right',
				'fas fa-plus' => 'Plus',
				'fas fa-plus-circle' => 'Plus Circle',
				'far fa-plus-square' => 'Plus Square',
				'fas fa-minus' => 'Minus',
				'fas fa-minus-circle' => 'Minus Circle',
				'far fa-minus-square' => 'Minus Square',
				'fas fa-times' => 'Times',
				'fas fa-times-circle' => 'Times Circle',
				'far fa-times-circle' => 'Times Circle Outline',
				'fas fa-check' => 'Check',
				'fas fa-check-circle' => 'Check Circle',
				'far fa-check-circle' => 'Check Circle Outline',
				'fas fa-check-square' => 'Check Square',
				'far fa-check-square' => 'Check Square Outline',
				'fas fa-thumbs-up' => 'Thumbs Up',
				'far fa-thumbs-up' => 'Thumbs Up Outline',
				'fas fa-thumbs-down' => 'Thumbs Down',
				'far fa-thumbs-down' => 'Thumbs Down Outline',
				'fas fa-star' => 'Star',
				'far fa-star' => 'Star Outline',
				'fas fa-star-half-alt' => 'Star Half',
				'far fa-star-half' => 'Star Half Outline',
				'fas fa-bookmark' => 'Bookmark',
				'far fa-bookmark' => 'Bookmark Outline',
				'fas fa-flag' => 'Flag',
				'far fa-flag' => 'Flag Outline',
			),
			'Navigation & Arrows' => array(
				'fas fa-arrow-right' => 'Arrow Right',
				'fas fa-arrow-left' => 'Arrow Left',
				'fas fa-arrow-up' => 'Arrow Up',
				'fas fa-arrow-down' => 'Arrow Down',
				'fas fa-arrow-circle-right' => 'Arrow Circle Right',
				'fas fa-arrow-circle-left' => 'Arrow Circle Left',
				'fas fa-arrow-circle-up' => 'Arrow Circle Up',
				'fas fa-arrow-circle-down' => 'Arrow Circle Down',
				'far fa-arrow-alt-circle-right' => 'Arrow Alt Circle Right',
				'far fa-arrow-alt-circle-left' => 'Arrow Alt Circle Left',
				'far fa-arrow-alt-circle-up' => 'Arrow Alt Circle Up',
				'far fa-arrow-alt-circle-down' => 'Arrow Alt Circle Down',
				'fas fa-chevron-right' => 'Chevron Right',
				'fas fa-chevron-left' => 'Chevron Left',
				'fas fa-chevron-up' => 'Chevron Up',
				'fas fa-chevron-down' => 'Chevron Down',
				'fas fa-chevron-circle-right' => 'Chevron Circle Right',
				'fas fa-chevron-circle-left' => 'Chevron Circle Left',
				'fas fa-chevron-circle-up' => 'Chevron Circle Up',
				'fas fa-chevron-circle-down' => 'Chevron Circle Down',
				'fas fa-angle-right' => 'Angle Right',
				'fas fa-angle-left' => 'Angle Left',
				'fas fa-angle-up' => 'Angle Up',
				'fas fa-angle-down' => 'Angle Down',
				'fas fa-angle-double-right' => 'Angle Double Right',
				'fas fa-angle-double-left' => 'Angle Double Left',
				'fas fa-angle-double-up' => 'Angle Double Up',
				'fas fa-angle-double-down' => 'Angle Double Down',
				'fas fa-caret-right' => 'Caret Right',
				'fas fa-caret-left' => 'Caret Left',
				'fas fa-caret-up' => 'Caret Up',
				'fas fa-caret-down' => 'Caret Down',
				'fas fa-caret-square-right' => 'Caret Square Right',
				'far fa-caret-square-right' => 'Caret Square Right Outline',
				'fas fa-caret-square-left' => 'Caret Square Left',
				'far fa-caret-square-left' => 'Caret Square Left Outline',
				'fas fa-caret-square-up' => 'Caret Square Up',
				'far fa-caret-square-up' => 'Caret Square Up Outline',
				'fas fa-caret-square-down' => 'Caret Square Down',
				'far fa-caret-square-down' => 'Caret Square Down Outline',
			),
			'Interface & Controls' => array(
				'fas fa-search' => 'Search',
				'fas fa-search-plus' => 'Search Plus',
				'fas fa-search-minus' => 'Search Minus',
				'fas fa-filter' => 'Filter',
				'fas fa-sort' => 'Sort',
				'fas fa-sort-up' => 'Sort Up',
				'fas fa-sort-down' => 'Sort Down',
				'fas fa-sort-alpha-down' => 'Sort Alpha Down',
				'fas fa-sort-alpha-up' => 'Sort Alpha Up',
				'fas fa-sort-amount-down' => 'Sort Amount Down',
				'fas fa-sort-amount-up' => 'Sort Amount Up',
				'fas fa-sort-numeric-down' => 'Sort Numeric Down',
				'fas fa-sort-numeric-up' => 'Sort Numeric Up',
				'fas fa-list' => 'List',
				'fas fa-list-ul' => 'List Unordered',
				'fas fa-list-ol' => 'List Ordered',
				'fas fa-th' => 'Grid',
				'fas fa-th-large' => 'Large Grid',
				'fas fa-th-list' => 'List Grid',
				'fas fa-bars' => 'Bars',
				'fas fa-ellipsis-h' => 'More Horizontal',
				'fas fa-ellipsis-v' => 'More Vertical',
				'fas fa-cog' => 'Settings',
				'fas fa-cogs' => 'Settings Multiple',
				'fas fa-sliders-h' => 'Sliders',
				'fas fa-palette' => 'Palette',
				'fas fa-adjust' => 'Adjust',
				'fas fa-toggle-on' => 'Toggle On',
				'fas fa-toggle-off' => 'Toggle Off',
				'fas fa-power-off' => 'Power Off',
				'fas fa-play' => 'Play',
				'fas fa-pause' => 'Pause',
				'fas fa-stop' => 'Stop',
				'fas fa-step-forward' => 'Step Forward',
				'fas fa-step-backward' => 'Step Backward',
				'fas fa-fast-forward' => 'Fast Forward',
				'fas fa-fast-backward' => 'Fast Backward',
			),
			'Communication & Social' => array(
				'fas fa-share' => 'Share',
				'fas fa-share-alt' => 'Share Alt',
				'fas fa-share-square' => 'Share Square',
				'far fa-share-square' => 'Share Square Outline',
				'fas fa-external-link-alt' => 'External Link',
				'fas fa-external-link-square-alt' => 'External Link Square',
				'fas fa-link' => 'Link',
				'fas fa-unlink' => 'Unlink',
				'fas fa-envelope' => 'Envelope',
				'far fa-envelope' => 'Envelope Outline',
				'fas fa-envelope-open' => 'Envelope Open',
				'far fa-envelope-open' => 'Envelope Open Outline',
				'fas fa-envelope-square' => 'Envelope Square',
				'fas fa-phone' => 'Phone',
				'fas fa-phone-alt' => 'Phone Alt',
				'fas fa-phone-square' => 'Phone Square',
				'fas fa-phone-square-alt' => 'Phone Square Alt',
				'fas fa-mobile-alt' => 'Mobile',
				'fas fa-comment' => 'Comment',
				'far fa-comment' => 'Comment Outline',
				'fas fa-comment-alt' => 'Comment Alt',
				'far fa-comment-alt' => 'Comment Alt Outline',
				'fas fa-comments' => 'Comments',
				'far fa-comments' => 'Comments Outline',
				'fas fa-comment-dots' => 'Comment Dots',
				'far fa-comment-dots' => 'Comment Dots Outline',
				'fas fa-bell' => 'Bell',
				'far fa-bell' => 'Bell Outline',
				'fas fa-bell-slash' => 'Bell Slash',
				'far fa-bell-slash' => 'Bell Slash Outline',
				'fas fa-rss' => 'RSS',
				'fas fa-rss-square' => 'RSS Square',
			),
			'Media & Files' => array(
				'fas fa-image' => 'Image',
				'far fa-image' => 'Image Outline',
				'fas fa-images' => 'Images',
				'far fa-images' => 'Images Outline',
				'fas fa-photo-video' => 'Photo Video',
				'fas fa-camera' => 'Camera',
				'fas fa-camera-retro' => 'Camera Retro',
				'fas fa-video' => 'Video',
				'fas fa-video-slash' => 'Video Slash',
				'fas fa-film' => 'Film',
				'fas fa-music' => 'Music',
				'fas fa-volume-up' => 'Volume Up',
				'fas fa-volume-down' => 'Volume Down',
				'fas fa-volume-mute' => 'Volume Mute',
				'fas fa-volume-off' => 'Volume Off',
				'fas fa-file' => 'File',
				'far fa-file' => 'File Outline',
				'fas fa-file-alt' => 'File Alt',
				'far fa-file-alt' => 'File Alt Outline',
				'fas fa-file-image' => 'File Image',
				'far fa-file-image' => 'File Image Outline',
				'fas fa-file-video' => 'File Video',
				'far fa-file-video' => 'File Video Outline',
				'fas fa-file-audio' => 'File Audio',
				'far fa-file-audio' => 'File Audio Outline',
				'fas fa-file-pdf' => 'File PDF',
				'far fa-file-pdf' => 'File PDF Outline',
				'fas fa-file-word' => 'File Word',
				'far fa-file-word' => 'File Word Outline',
				'fas fa-file-excel' => 'File Excel',
				'far fa-file-excel' => 'File Excel Outline',
				'fas fa-file-powerpoint' => 'File PowerPoint',
				'far fa-file-powerpoint' => 'File PowerPoint Outline',
				'fas fa-file-archive' => 'File Archive',
				'far fa-file-archive' => 'File Archive Outline',
				'fas fa-download' => 'Download',
				'fas fa-upload' => 'Upload',
				'fas fa-cloud-download-alt' => 'Cloud Download',
				'fas fa-cloud-upload-alt' => 'Cloud Upload',
				'fas fa-folder' => 'Folder',
				'far fa-folder' => 'Folder Outline',
				'fas fa-folder-open' => 'Folder Open',
				'far fa-folder-open' => 'Folder Open Outline',
			),
			'User & People' => array(
				'fas fa-user' => 'User',
				'far fa-user' => 'User Outline',
				'fas fa-user-circle' => 'User Circle',
				'far fa-user-circle' => 'User Circle Outline',
				'fas fa-user-plus' => 'User Plus',
				'fas fa-user-minus' => 'User Minus',
				'fas fa-user-times' => 'User Times',
				'fas fa-user-check' => 'User Check',
				'fas fa-users' => 'Users',
				'fas fa-user-friends' => 'User Friends',
				'fas fa-user-tie' => 'User Tie',
				'fas fa-user-tag' => 'User Tag',
				'fas fa-user-edit' => 'User Edit',
				'fas fa-user-cog' => 'User Settings',
				'fas fa-user-shield' => 'User Shield',
				'fas fa-user-lock' => 'User Lock',
				'fas fa-address-book' => 'Address Book',
				'far fa-address-book' => 'Address Book Outline',
				'fas fa-address-card' => 'Address Card',
				'far fa-address-card' => 'Address Card Outline',
				'fas fa-id-card' => 'ID Card',
				'far fa-id-card' => 'ID Card Outline',
				'fas fa-id-badge' => 'ID Badge',
				'far fa-id-badge' => 'ID Badge Outline',
			),
			'Business & Office' => array(
				'fas fa-briefcase' => 'Briefcase',
				'fas fa-building' => 'Building',
				'far fa-building' => 'Building Outline',
				'fas fa-chart-bar' => 'Chart Bar',
				'far fa-chart-bar' => 'Chart Bar Outline',
				'fas fa-chart-line' => 'Chart Line',
				'fas fa-chart-pie' => 'Chart Pie',
				'fas fa-chart-area' => 'Chart Area',
				'fas fa-clipboard' => 'Clipboard',
				'far fa-clipboard' => 'Clipboard Outline',
				'fas fa-clipboard-list' => 'Clipboard List',
				'fas fa-clipboard-check' => 'Clipboard Check',
				'fas fa-tasks' => 'Tasks',
				'fas fa-project-diagram' => 'Project Diagram',
				'fas fa-sitemap' => 'Sitemap',
				'fas fa-calendar' => 'Calendar',
				'far fa-calendar' => 'Calendar Outline',
				'fas fa-calendar-alt' => 'Calendar Alt',
				'far fa-calendar-alt' => 'Calendar Alt Outline',
				'fas fa-calendar-check' => 'Calendar Check',
				'far fa-calendar-check' => 'Calendar Check Outline',
				'fas fa-calendar-plus' => 'Calendar Plus',
				'far fa-calendar-plus' => 'Calendar Plus Outline',
				'fas fa-calendar-minus' => 'Calendar Minus',
				'far fa-calendar-minus' => 'Calendar Minus Outline',
				'fas fa-clock' => 'Clock',
				'far fa-clock' => 'Clock Outline',
				'fas fa-stopwatch' => 'Stopwatch',
				'fas fa-hourglass' => 'Hourglass',
				'far fa-hourglass' => 'Hourglass Outline',
				'fas fa-hourglass-start' => 'Hourglass Start',
				'fas fa-hourglass-half' => 'Hourglass Half',
				'fas fa-hourglass-end' => 'Hourglass End',
			),
			'Technology & Devices' => array(
				'fas fa-laptop' => 'Laptop',
				'fas fa-desktop' => 'Desktop',
				'fas fa-tablet-alt' => 'Tablet',
				'fas fa-mobile-alt' => 'Mobile',
				'fas fa-tv' => 'TV',
				'fas fa-keyboard' => 'Keyboard',
				'far fa-keyboard' => 'Keyboard Outline',
				'fas fa-mouse' => 'Mouse',
				'fas fa-headphones' => 'Headphones',
				'fas fa-headset' => 'Headset',
				'fas fa-microphone' => 'Microphone',
				'fas fa-microphone-slash' => 'Microphone Slash',
				'fas fa-wifi' => 'WiFi',
				'fas fa-bluetooth' => 'Bluetooth',
				'fab fa-bluetooth-b' => 'Bluetooth B',
				'fas fa-usb' => 'USB',
				'fas fa-plug' => 'Plug',
				'fas fa-battery-full' => 'Battery Full',
				'fas fa-battery-three-quarters' => 'Battery 3/4',
				'fas fa-battery-half' => 'Battery Half',
				'fas fa-battery-quarter' => 'Battery Quarter',
				'fas fa-battery-empty' => 'Battery Empty',
				'fas fa-print' => 'Print',
				'fas fa-fax' => 'Fax',
				'fas fa-scanner' => 'Scanner',
			),
			'Transportation' => array(
				'fas fa-car' => 'Car',
				'fas fa-car-alt' => 'Car Alt',
				'fas fa-taxi' => 'Taxi',
				'fas fa-bus' => 'Bus',
				'fas fa-truck' => 'Truck',
				'fas fa-shipping-fast' => 'Shipping Fast',
				'fas fa-motorcycle' => 'Motorcycle',
				'fas fa-bicycle' => 'Bicycle',
				'fas fa-plane' => 'Plane',
				'fas fa-helicopter' => 'Helicopter',
				'fas fa-rocket' => 'Rocket',
				'fas fa-ship' => 'Ship',
				'fas fa-anchor' => 'Anchor',
				'fas fa-train' => 'Train',
				'fas fa-subway' => 'Subway',
				'fas fa-gas-pump' => 'Gas Pump',
				'fas fa-parking' => 'Parking',
				'fas fa-road' => 'Road',
				'fas fa-route' => 'Route',
				'fas fa-map' => 'Map',
				'far fa-map' => 'Map Outline',
				'fas fa-map-marker-alt' => 'Map Marker',
				'fas fa-map-pin' => 'Map Pin',
				'fas fa-compass' => 'Compass',
				'far fa-compass' => 'Compass Outline',
			),
			'Weather & Nature' => array(
				'fas fa-sun' => 'Sun',
				'far fa-sun' => 'Sun Outline',
				'fas fa-moon' => 'Moon',
				'far fa-moon' => 'Moon Outline',
				'fas fa-cloud' => 'Cloud',
				'fas fa-cloud-rain' => 'Cloud Rain',
				'fas fa-cloud-sun' => 'Cloud Sun',
				'fas fa-cloud-moon' => 'Cloud Moon',
				'fas fa-snowflake' => 'Snowflake',
				'far fa-snowflake' => 'Snowflake Outline',
				'fas fa-bolt' => 'Bolt',
				'fas fa-rainbow' => 'Rainbow',
				'fas fa-umbrella' => 'Umbrella',
				'fas fa-tree' => 'Tree',
				'fas fa-leaf' => 'Leaf',
				'fas fa-seedling' => 'Seedling',
				'fas fa-mountain' => 'Mountain',
				'fas fa-water' => 'Water',
				'fas fa-fire' => 'Fire',
				'fas fa-fire-alt' => 'Fire Alt',
			),
			'Food & Drink' => array(
				'fas fa-utensils' => 'Utensils',
				'fas fa-utensil-spoon' => 'Spoon',
				'fas fa-coffee' => 'Coffee',
				'fas fa-wine-glass' => 'Wine Glass',
				'fas fa-wine-glass-alt' => 'Wine Glass Alt',
				'fas fa-cocktail' => 'Cocktail',
				'fas fa-beer' => 'Beer',
				'fas fa-glass-cheers' => 'Glass Cheers',
				'fas fa-pizza-slice' => 'Pizza Slice',
				'fas fa-hamburger' => 'Hamburger',
				'fas fa-hotdog' => 'Hotdog',
				'fas fa-ice-cream' => 'Ice Cream',
				'fas fa-cookie' => 'Cookie',
				'fas fa-cookie-bite' => 'Cookie Bite',
				'fas fa-birthday-cake' => 'Birthday Cake',
				'fas fa-candy-cane' => 'Candy Cane',
				'fas fa-apple-alt' => 'Apple',
				'fas fa-carrot' => 'Carrot',
				'fas fa-pepper-hot' => 'Pepper Hot',
				'fas fa-fish' => 'Fish',
				'fas fa-egg' => 'Egg',
				'fas fa-cheese' => 'Cheese',
			),
			'Sports & Recreation' => array(
				'fas fa-football-ball' => 'Football',
				'fas fa-basketball-ball' => 'Basketball',
				'fas fa-baseball-ball' => 'Baseball',
				'fas fa-tennis-ball' => 'Tennis Ball',
				'fas fa-volleyball-ball' => 'Volleyball',
				'fas fa-golf-ball' => 'Golf Ball',
				'fas fa-bowling-ball' => 'Bowling Ball',
				'fas fa-table-tennis' => 'Table Tennis',
				'fas fa-hockey-puck' => 'Hockey Puck',
				'fas fa-dumbbell' => 'Dumbbell',
				'fas fa-running' => 'Running',
				'fas fa-walking' => 'Walking',
				'fas fa-biking' => 'Biking',
				'fas fa-swimming-pool' => 'Swimming Pool',
				'fas fa-skiing' => 'Skiing',
				'fas fa-snowboarding' => 'Snowboarding',
				'fas fa-gamepad' => 'Gamepad',
				'fas fa-dice' => 'Dice',
				'fas fa-chess' => 'Chess',
				'fas fa-puzzle-piece' => 'Puzzle Piece',
			),
			'Health & Medical' => array(
				'fas fa-heart' => 'Heart',
				'fas fa-heartbeat' => 'Heartbeat',
				'fas fa-plus-square' => 'Medical Plus',
				'fas fa-user-md' => 'Doctor',
				'fas fa-stethoscope' => 'Stethoscope',
				'fas fa-syringe' => 'Syringe',
				'fas fa-pills' => 'Pills',
				'fas fa-capsules' => 'Capsules',
				'fas fa-prescription-bottle' => 'Prescription Bottle',
				'fas fa-prescription-bottle-alt' => 'Prescription Bottle Alt',
				'fas fa-thermometer' => 'Thermometer',
				'fas fa-band-aid' => 'Band Aid',
				'fas fa-ambulance' => 'Ambulance',
				'fas fa-hospital' => 'Hospital',
				'far fa-hospital' => 'Hospital Outline',
				'fas fa-hospital-alt' => 'Hospital Alt',
				'fas fa-wheelchair' => 'Wheelchair',
				'fas fa-crutch' => 'Crutch',
				'fas fa-tooth' => 'Tooth',
				'fas fa-eye-dropper' => 'Eye Dropper',
			),
			'Security & Safety' => array(
				'fas fa-lock' => 'Lock',
				'fas fa-unlock' => 'Unlock',
				'fas fa-unlock-alt' => 'Unlock Alt',
				'fas fa-key' => 'Key',
				'fas fa-shield-alt' => 'Shield',
				'fas fa-user-shield' => 'User Shield',
				'fas fa-fingerprint' => 'Fingerprint',
				'fas fa-user-secret' => 'User Secret',
				'fas fa-mask' => 'Mask',
				'fas fa-hard-hat' => 'Hard Hat',
				'fas fa-fire-extinguisher' => 'Fire Extinguisher',
				'fas fa-exclamation-triangle' => 'Warning',
				'fas fa-exclamation-circle' => 'Exclamation Circle',
				'fas fa-exclamation' => 'Exclamation',
				'fas fa-question-circle' => 'Question Circle',
				'far fa-question-circle' => 'Question Circle Outline',
				'fas fa-question' => 'Question',
				'fas fa-info-circle' => 'Info Circle',
				'fas fa-info' => 'Info',
			),
		);
	}

	/**
	 * Public method to get FontAwesome icons for external use (like Elementor)
	 */
	public function get_fontawesome_icons_public() {
		return $this->get_fontawesome_icons();
	}

	/**
	 * Add admin menu styles.
	 */
	public function add_admin_menu_styles() {
		?>
		<style>
		#adminmenu .toplevel_page_product-display .wp-menu-image img {
			width: 35px;
			padding: 6px;
			opacity: 0.6;
			/* filter: brightness(0) invert(1); */
			transition: all 0.3s ease;
		}
		
		#adminmenu .toplevel_page_product-display .wp-menu-image {
			display: flex;
			align-items: center;
			justify-content: center;
		}

		#adminmenu .toplevel_page_product-display:hover .wp-menu-image img,
		#adminmenu .toplevel_page_product-display.current .wp-menu-image img {
			opacity: 1;
		}
		</style>
		<?php
	}
}

// Initialize assets class
PRODDISP_Assets::get_instance();

