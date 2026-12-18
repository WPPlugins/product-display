<?php
/**
 * Store Templates: router.
 *
 * Swaps the theme's WooCommerce shop / cart / checkout page for the active
 * Product Display template, supplies the template's WooCommerce template
 * overrides (also during WooCommerce AJAX fragments), enqueues the template's
 * assets and registers the free templates.
 *
 * @package Product_Display
 */

// Exit if accessed directly.
if ( ! defined('ABSPATH') ) {
	exit;
}

/**
 * Class PRODDISP_Store_Templates
 */
class PRODDISP_Store_Templates {

	/**
	 * Single instance.
	 *
	 * @var PRODDISP_Store_Templates|null
	 */
	protected static $_instance = null;

	/**
	 * Context of the page being rendered by one of our templates.
	 *
	 * @var array|null
	 */
	private $current = null;

	/**
	 * WooCommerce template name => absolute override path, per request.
	 *
	 * @var array|null
	 */
	private $wc_override_map = null;

	/**
	 * Whether the current request is an isolated checkout AJAX refresh.
	 *
	 * @var bool
	 */
	private $isolated_ajax = false;

	/**
	 * Main instance.
	 *
	 * @return PRODDISP_Store_Templates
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
		add_action('proddisp_register_store_templates', array( $this, 'register_free_templates' ), 5);

		add_filter('template_include', array( $this, 'template_include' ), 99);
		add_filter('wc_get_template_part', array( $this, 'filter_template_part' ), 5, 3);
		// wc_get_template runs after WooCommerce's template cache, so a
		// conditional override never leaks into the object cache.
		add_filter('wc_get_template', array( $this, 'filter_wc_template' ), 20, 2);

		add_filter('loop_shop_per_page', array( $this, 'filter_per_page' ), 99);
		add_filter('loop_shop_columns', array( $this, 'filter_columns' ), 99);
		// Themes often set posts_per_page themselves, which makes WooCommerce
		// skip loop_shop_per_page: set it on the product query directly.
		add_action('pre_get_posts', array( $this, 'set_query_per_page' ), 9999);

		// Filter layouts: auto-injected ones move into our sidebar; price sorting.
		add_filter('proddisp_filter_injection', array( $this, 'route_filter_injection' ), 10, 3);
		add_filter('woocommerce_get_catalog_ordering_args', array( $this, 'map_filter_sorting' ), 20, 2);

		// Checkout fragments (order review, payment) refreshed over AJAX.
		add_action('wc_ajax_update_order_review', array( $this, 'isolate_checkout_ajax' ), 0);

		add_filter('body_class', array( $this, 'body_class' ));
		add_action('wp_enqueue_scripts', array( $this, 'enqueue_assets' ), 20);

		add_action('admin_bar_menu', array( $this, 'admin_bar_preview_notice' ), 100);
		add_action('admin_post_proddisp_st_exit_preview', array( $this, 'handle_exit_preview' ));
	}

	// Context.

	/**
	 * Context of the current page, or the resolved config of a page type.
	 *
	 * @param string|null $page_type Page type to resolve when not rendering it.
	 * @return array|null
	 */
	public function get_current( $page_type = null ) {
		if ( $this->current && ( null === $page_type || $this->current['page_type'] === $page_type ) ) {
			return $this->current;
		}
		if ( null !== $page_type ) {
			return PRODDISP_Store_Template_Settings::get_instance()->resolve($page_type);
		}
		return null;
	}

	/**
	 * Which page type the current request is, if any.
	 *
	 * @return string|null
	 */
	public function detect_page_type() {
		if ( ! function_exists('is_shop') || is_admin() || is_feed() || is_embed() ) {
			return null;
		}

		$page_type = null;
		if ( is_shop() || is_product_taxonomy() ) {
			$page_type = 'shop';
		} elseif ( is_cart() ) {
			$page_type = 'cart';
		} elseif ( is_checkout() && ! is_wc_endpoint_url('order-received') && ! is_wc_endpoint_url('order-pay') ) {
			$page_type = 'checkout';
		}

		/**
		 * Filter the store page type of the current request (null = none).
		 * Lets add-ons map extra page types (e.g. "product") to requests.
		 *
		 * @param string|null $page_type Page type.
		 */
		return apply_filters('proddisp_store_detect_page_type', $page_type);
	}

	/**
	 * Requests where page builders edit the page: keep the theme template.
	 *
	 * @return bool
	 */
	private function is_builder_request() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only presence checks.
		$skip = isset($_GET['elementor-preview']) || isset($_GET['fl_builder']) || isset($_GET['et_fb']) || isset($_GET['ct_builder']);
		// phpcs:enable

		/**
		 * Filter whether store templates are skipped for this request.
		 *
		 * @param bool $skip Skip.
		 */
		return (bool) apply_filters('proddisp_store_skip_request', $skip);
	}

	// Template routing.

	/**
	 * Use our template.php for the page when a template is active.
	 *
	 * @param string $template Template the theme / WooCommerce chose.
	 * @return string
	 */
	public function template_include( $template ) {
		$page_type = $this->detect_page_type();
		if ( ! $page_type || $this->is_builder_request() ) {
			return $template;
		}

		$context = PRODDISP_Store_Template_Settings::get_instance()->resolve($page_type);
		if ( ! $context ) {
			return $template;
		}

		$file = PRODDISP_Store_Template_Renderer::locate($context, 'template.php');
		if ( ! $file ) {
			return $template;
		}

		$this->current = $context;

		// Replace the theme's WooCommerce markup on this page.
		PRODDISP_Store_Template_Isolation::apply($page_type, $context);

		return $file;
	}

	/**
	 * Isolate the checkout order review / payment AJAX refresh as well.
	 */
	public function isolate_checkout_ajax() {
		$context = PRODDISP_Store_Template_Settings::get_instance()->resolve('checkout');
		if ( $context ) {
			$this->isolated_ajax = true;
			PRODDISP_Store_Template_Isolation::apply('checkout', $context);
		}
	}

	/**
	 * WooCommerce core file of a template, used instead of a parent-theme
	 * override on our pages so the theme's markup does not leak in.
	 *
	 * @param string $located       Located file.
	 * @param string $template_name Template name relative to templates/.
	 * @return string
	 */
	private function maybe_core_template( $located, $template_name ) {
		if ( ! $located || ! function_exists('WC') ) {
			return $located;
		}
		if ( ! $this->current && ! $this->isolated_ajax ) {
			return $located;
		}
		$page_type = $this->current ? $this->current['page_type'] : 'checkout';
		if ( ! PRODDISP_Store_Template_Isolation::is_enabled($page_type, $this->current) ) {
			return $located;
		}

		$parent = trailingslashit(wp_normalize_path(get_template_directory()));
		$child  = trailingslashit(wp_normalize_path(get_stylesheet_directory()));
		$file   = wp_normalize_path($located);

		// Child-theme overrides are site customisations: keep them.
		if ( $child !== $parent && 0 === strpos($file, $child) ) {
			return $located;
		}
		if ( 0 !== strpos($file, $parent) ) {
			return $located;
		}

		$core = WC()->plugin_path() . '/templates/' . ltrim( (string) $template_name, '/');
		return file_exists($core) ? $core : $located;
	}

	/**
	 * Supply the template's product card for `content-product.php`.
	 *
	 * Priority 5, so Shop Integration's "Replace Product Grid" (priority 10,
	 * returns false) still wins.
	 *
	 * @param string $template Located file.
	 * @param string $slug     Slug.
	 * @param string $name     Name.
	 * @return string
	 */
	public function filter_template_part( $template, $slug, $name ) {
		if ( ! $this->current ) {
			return $template;
		}
		if ( 'content' === $slug && 'product' === $name ) {
			$card = PRODDISP_Store_Template_Renderer::locate($this->current, 'content-product.php');
			if ( $card ) {
				return $card;
			}
		}
		if ( ! $template ) {
			return $template;
		}
		return $this->maybe_core_template($template, $slug . ( $name ? '-' . $name : '' ) . '.php');
	}

	/**
	 * Supply WooCommerce template overrides of the active templates.
	 *
	 * Applies whenever a template is active, not only while its page renders,
	 * because WooCommerce re-renders parts (review-order.php, cart totals)
	 * through AJAX and those fragments must match the page design.
	 *
	 * @param string $located       Located file.
	 * @param string $template_name WooCommerce template name, e.g. cart/cart.php.
	 * @return string
	 */
	public function filter_wc_template( $located, $template_name ) {
		$map = $this->get_wc_override_map();
		if ( isset($map[ $template_name ]) ) {
			return $map[ $template_name ];
		}
		return $this->maybe_core_template($located, $template_name);
	}

	/**
	 * Build the WooCommerce override map from active templates.
	 *
	 * @return array
	 */
	private function get_wc_override_map() {
		if ( null !== $this->wc_override_map ) {
			return $this->wc_override_map;
		}
		// Too early (before init / registry ready): don't cache an empty map.
		if ( ! did_action('init') ) {
			return array();
		}

		$map      = array();
		$settings = PRODDISP_Store_Template_Settings::get_instance();
		$registry = PRODDISP_Store_Template_Registry::get_instance();

		foreach ( array_keys($registry->get_page_types()) as $page_type ) {
			$context = $settings->resolve($page_type);
			if ( ! $context || empty($context['template']['wc_overrides']) ) {
				continue;
			}
			foreach ( (array) $context['template']['wc_overrides'] as $wc_name ) {
				$wc_name = (string) $wc_name;
				$file    = PRODDISP_Store_Template_Renderer::locate($context, 'woocommerce/' . $wc_name);
				if ( $file ) {
					$map[ $wc_name ] = $file;
				}
			}
		}

		$this->wc_override_map = $map;
		return $map;
	}

	// Shop loop settings.

	/**
	 * Products per page from the shop template's options.
	 *
	 * @param int $per_page Per page.
	 * @return int
	 */
	public function filter_per_page( $per_page ) {
		$context = PRODDISP_Store_Template_Settings::get_instance()->resolve('shop');
		if ( $context && ! empty($context['options']['per_page']) ) {
			return absint($context['options']['per_page']);
		}
		return $per_page;
	}

	/**
	 * Products per page on the main product query, after themes had their say.
	 *
	 * @param WP_Query $query Query.
	 */
	public function set_query_per_page( $query ) {
		if ( is_admin() || ! ( $query instanceof WP_Query ) || ! $query->is_main_query() ) {
			return;
		}
		// Product searches keep the theme's search template (and its per-page value).
		if ( 'product_query' !== $query->get('wc_query') || $query->is_search() || $this->is_builder_request() ) {
			return;
		}
		$context = PRODDISP_Store_Template_Settings::get_instance()->resolve('shop');
		if ( $context && ! empty($context['options']['per_page']) ) {
			$query->set('posts_per_page', absint($context['options']['per_page']));
		}
	}

	/**
	 * Place auto-injected Filter layouts inside a shop template.
	 *
	 * The theme sidebar positions don't exist in our templates: those filters
	 * go into the template's sidebar (or above the products without one). The
	 * Filter layout already shown as the sidebar is not injected twice.
	 *
	 * @param array  $config      { hook, priority }.
	 * @param string $showcase_id Filter layout id.
	 * @param string $position    Configured position.
	 * @return array
	 */
	public function route_filter_injection( $config, $showcase_id, $position ) {
		if ( 'shop' !== $this->detect_page_type() || $this->is_builder_request() ) {
			return $config;
		}
		$context = PRODDISP_Store_Template_Settings::get_instance()->resolve('shop');
		if ( ! $context ) {
			return $config;
		}

		$sidebar = PRODDISP_Store_Template_Renderer::sidebar_position($context);
		$source  = isset($context['options']['sidebar_source']) ? $context['options']['sidebar_source'] : '';
		if ( 'none' !== $sidebar && 'filter' === $source && PRODDISP_Store_Template_Renderer::get_sidebar_filter_id($context) === (string) $showcase_id ) {
			return array();
		}

		if ( in_array($position, array( 'left_sidebar', 'right_sidebar' ), true) ) {
			return 'none' !== $sidebar
				? array(
					'hook'     => 'proddisp_store_sidebar_before',
					'priority' => 10,
				)
				: array(
					'hook'     => 'woocommerce_before_shop_loop',
					'priority' => 5,
				);
		}
		return $config;
	}

	/**
	 * Map the Filter layout's sort values (price_asc / price_desc) to WooCommerce ordering.
	 *
	 * @param array  $args    Ordering args.
	 * @param string $orderby Requested orderby.
	 * @return array
	 */
	public function map_filter_sorting( $args, $orderby = '' ) {
		if ( ! in_array($orderby, array( 'price_asc', 'price_desc' ), true) || ! function_exists('WC') || ! WC()->query ) {
			return $args;
		}
		return WC()->query->get_catalog_ordering_args('price', 'price_desc' === $orderby ? 'DESC' : 'ASC');
	}

	/**
	 * Columns from the shop template's options (only on our shop pages).
	 *
	 * @param int $columns Columns.
	 * @return int
	 */
	public function filter_columns( $columns ) {
		if ( $this->current && 'shop' === $this->current['page_type'] && ! empty($this->current['options']['columns']) ) {
			return absint($this->current['options']['columns']);
		}
		return $columns;
	}

	// Body class, assets.

	/**
	 * Body classes for the active template.
	 *
	 * @param string[] $classes Classes.
	 * @return string[]
	 */
	public function body_class( $classes ) {
		if ( ! $this->current ) {
			return $classes;
		}
		$type = sanitize_html_class($this->current['page_type']);
		$id   = sanitize_html_class($this->current['template_id']);
		$add  = array( 'pd-st-active', 'pd-st-' . $type, 'pd-st-' . $type . '-' . $id );
		if ( PRODDISP_Store_Template_Renderer::uses_layout($this->current) ) {
			$add[] = 'pd-st-has-layout';
			$add[] = 'pd-st-layout-' . sanitize_html_class($this->current['layout_mode']);
		}
		if ( 'shop' === $this->current['page_type'] ) {
			$add[] = 'pd-st-sidebar-' . PRODDISP_Store_Template_Renderer::sidebar_position($this->current);
		}
		if ( ! PRODDISP_Store_Template_Renderer::use_theme_header($this->current) ) {
			$add[] = 'pd-st-canvas';
		}

		/**
		 * Filter the body classes added by a store template.
		 *
		 * @param string[] $add     Classes.
		 * @param array    $context Resolved context.
		 */
		$add = (array) apply_filters('proddisp_store_body_classes', $add, $this->current);

		return array_merge($classes, array_map('sanitize_html_class', $add));
	}

	/**
	 * Enqueue the active template's styles and scripts.
	 */
	public function enqueue_assets() {
		if ( ! $this->current ) {
			return;
		}
		$template = $this->current['template'];
		$handle   = 'proddisp-st-' . $this->current['page_type'] . '-' . $this->current['template_id'];
		$version  = (string) $template['version'];

		wp_enqueue_style('proddisp-st-base', PRODDISP_PLUGIN_URL . 'assets/css/store-templates/base.css', array(), self::file_version(PRODDISP_PLUGIN_DIR . 'assets/css/store-templates/base.css', PRODDISP_VERSION));

		// Viewport width for the full-width break-out, plus the small-screen sidebar.
		wp_enqueue_script('proddisp-st-base', PRODDISP_PLUGIN_URL . 'assets/js/store-templates/base.js', array(), self::file_version(PRODDISP_PLUGIN_DIR . 'assets/js/store-templates/base.js', PRODDISP_VERSION), true);

		// Product layout style: load its assets in <head> (not mid-page).
		if ( PRODDISP_Store_Template_Renderer::uses_layout($this->current) && class_exists('PRODDISP_Assets') ) {
			PRODDISP_Assets::get_instance()->enqueue_frontend_assets();
		}

		$i = 0;
		foreach ( (array) $template['styles'] as $style ) {
			if ( ! $this->is_asset_file($template, $style, 'css') ) {
				continue;
			}
			wp_enqueue_style($handle . ( $i ? '-' . $i : '' ), $template['url'] . $style, array( 'proddisp-st-base' ), self::file_version($template['path'] . $style, $version));
			++$i;
		}

		$i = 0;
		foreach ( (array) $template['scripts'] as $script ) {
			if ( ! $this->is_asset_file($template, $script, 'js') ) {
				continue;
			}
			wp_enqueue_script($handle . '-js' . ( $i ? '-' . $i : '' ), $template['url'] . $script, array( 'jquery' ), self::file_version($template['path'] . $script, $version), true);
			++$i;
		}

		// Colour options become CSS custom properties: --pd-st-{key}.
		$vars = array();
		foreach ( (array) $template['settings'] as $key => $field ) {
			if ( isset($field['type']) && 'color' === $field['type'] && ! empty($this->current['options'][ $key ]) ) {
				$color = sanitize_hex_color($this->current['options'][ $key ]);
				if ( $color ) {
					$vars[] = '--pd-st-' . sanitize_key(str_replace('_', '-', $key)) . ':' . $color;
				}
			}
		}
		if ( $vars ) {
			wp_add_inline_style('proddisp-st-base', 'body.pd-st-active{' . implode(';', $vars) . '}');
		}
	}

	/**
	 * Asset version that changes whenever the file changes (cache busting).
	 *
	 * @param string $file    Absolute file path.
	 * @param string $version Base version.
	 * @return string
	 */
	private static function file_version( $file, $version ) {
		$time = file_exists($file) ? filemtime($file) : false;
		return $time ? $version . '.' . $time : $version;
	}

	/**
	 * Asset path must be a plain relative file inside the template folder.
	 *
	 * @param array  $template Template args.
	 * @param string $file     Relative file.
	 * @param string $ext      Expected extension.
	 * @return bool
	 */
	private function is_asset_file( $template, $file, $ext ) {
		return is_string($file)
			&& preg_match('#^[a-z0-9_\-]+(/[a-z0-9_\-]+)*\.' . $ext . '$#i', $file)
			&& ! empty($template['url'])
			&& file_exists($template['path'] . $file);
	}

	// Preview.

	/**
	 * Admin bar notice while previewing.
	 *
	 * @param WP_Admin_Bar $bar Admin bar.
	 */
	public function admin_bar_preview_notice( $bar ) {
		$preview = PRODDISP_Store_Template_Settings::get_instance()->get_preview();
		if ( ! $preview ) {
			return;
		}
		$template = PRODDISP_Store_Template_Registry::get_instance()->get_template($preview['page_type'], $preview['config']['template']);
		$label    = $template ? $template['label'] : __('Theme Default', 'product-display');

		$exit_url = wp_nonce_url(admin_url('admin-post.php?action=proddisp_st_exit_preview'), 'proddisp_st_exit_preview');

		$bar->add_node(array(
			'id'    => 'proddisp-st-preview',
			/* translators: %s: template name. */
			'title' => esc_html(sprintf(__('Previewing layout: %s', 'product-display'), $label)),
			'href'  => false,
		));
		$bar->add_node(array(
			'parent' => 'proddisp-st-preview',
			'id'     => 'proddisp-st-preview-exit',
			'title'  => esc_html__('Exit preview', 'product-display'),
			'href'   => esc_url($exit_url),
		));
	}

	/**
	 * End the preview from the admin bar link.
	 */
	public function handle_exit_preview() {
		if ( ! current_user_can('manage_options') ) {
			wp_die(esc_html__('You do not have permission to do this.', 'product-display'), 403);
		}
		check_admin_referer('proddisp_st_exit_preview');

		PRODDISP_Store_Template_Settings::get_instance()->stop_preview();

		$back = wp_get_referer();
		wp_safe_redirect($back ? $back : admin_url('admin.php?page=product-display&view=shop-layouts'));
		exit;
	}

	// Shared option schemas.

	/**
	 * Registered widget areas, for the "theme sidebar" option.
	 *
	 * @return array [ id => name ], '' = detect automatically.
	 */
	public static function get_sidebar_choices() {
		global $wp_registered_sidebars;

		$choices = array( '' => __('Detect automatically (shop sidebar)', 'product-display') );
		foreach ( (array) $wp_registered_sidebars as $id => $sidebar ) {
			$choices[ (string) $id ] = isset($sidebar['name']) ? wp_strip_all_tags( (string) $sidebar['name']) : (string) $id;
		}
		return $choices;
	}

	/**
	 * Saved Filter layouts, for the "Filter layout" sidebar option.
	 *
	 * @return array [ showcase id => name ], '' = none chosen.
	 */
	public static function get_filter_choices() {
		$choices   = array( '' => __('Choose a Filter layout', 'product-display') );
		$showcases = get_option('proddisp_saved_showcases', array());
		foreach ( (array) $showcases as $id => $showcase ) {
			if ( is_array($showcase) && isset($showcase['layout']) && 'filter' === $showcase['layout'] ) {
				$choices[ (string) $id ] = ! empty($showcase['name']) ? wp_strip_all_tags( (string) $showcase['name']) : (string) $id;
			}
		}
		return $choices;
	}

	/**
	 * Widget area to print for the "theme sidebar" option.
	 *
	 * @param string $area Chosen area id ('' = detect).
	 * @return string Area id, or '' when none.
	 */
	public static function resolve_sidebar_area( $area ) {
		global $wp_registered_sidebars;

		$sidebars = (array) $wp_registered_sidebars;
		if ( '' !== $area && isset($sidebars[ $area ]) ) {
			return $area;
		}

		// Detect: a WooCommerce / shop area first, then the first area.
		foreach ( array_keys($sidebars) as $id ) {
			if ( preg_match('/(woo|shop|product)/i', (string) $id) ) {
				return (string) $id;
			}
		}
		$ids = array_keys($sidebars);
		return $ids ? (string) $ids[0] : '';
	}

	/**
	 * Options every shop template shares. Templates merge their own on top.
	 *
	 * @param array $defaults Default values to change, [ key => default ].
	 * @return array Options schema.
	 */
	public static function shop_settings( $defaults = array() ) {
		$schema = array(
			'columns'           => array(
				'type'    => 'select',
				'group'   => 'products',
				'label'   => __('Products per row (desktop)', 'product-display'),
				'default' => '4',
				'choices' => array(
					'2' => '2',
					'3' => '3',
					'4' => '4',
					'5' => '5',
					'6' => '6',
				),
			),
			'columns_tablet'    => array(
				'type'    => 'select',
				'group'   => 'products',
				'label'   => __('Products per row (tablet)', 'product-display'),
				'default' => '2',
				'choices' => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
				),
				'help'    => __('Used by the template\'s product card. Layout styles keep their own responsive design.', 'product-display'),
			),
			'columns_mobile'    => array(
				'type'    => 'select',
				'group'   => 'products',
				'label'   => __('Products per row (mobile)', 'product-display'),
				'default' => '1',
				'choices' => array(
					'1' => '1',
					'2' => '2',
				),
			),
			'per_page'          => array(
				'type'    => 'number',
				'group'   => 'products',
				'label'   => __('Products per page', 'product-display'),
				'default' => 12,
				'min'     => 1,
				'max'     => 100,
			),
			'show_hero'         => array(
				'type'    => 'toggle',
				'group'   => 'header',
				'label'   => __('Show page title and description', 'product-display'),
				'default' => true,
			),
			'show_breadcrumb'   => array(
				'type'    => 'toggle',
				'group'   => 'header',
				'label'   => __('Show breadcrumb', 'product-display'),
				'default' => true,
			),
			'show_result_count' => array(
				'type'    => 'toggle',
				'group'   => 'header',
				'label'   => __('Show result count', 'product-display'),
				'default' => true,
			),
			'show_sorting'      => array(
				'type'    => 'toggle',
				'group'   => 'header',
				'label'   => __('Show sorting dropdown', 'product-display'),
				'default' => true,
			),
			'sidebar'           => array(
				'type'    => 'select',
				'group'   => 'sidebar',
				'label'   => __('Sidebar position', 'product-display'),
				'default' => 'left',
				'choices' => array(
					'none'  => __('No sidebar', 'product-display'),
					'left'  => __('Left', 'product-display'),
					'right' => __('Right', 'product-display'),
				),
			),
			'sidebar_source'    => array(
				'type'    => 'select',
				'group'   => 'sidebar',
				'label'   => __('Sidebar content', 'product-display'),
				'default' => 'builtin',
				'choices' => array(
					'builtin' => __('Quick filters (search, categories, price, rating)', 'product-display'),
					'filter'  => __('Product Display Filter layout', 'product-display'),
					'theme'   => __('Widgets from a widget area of the theme', 'product-display'),
				),
				'help'    => __('Quick filters and theme widgets use this template\'s design. A Filter layout keeps the design you gave it.', 'product-display'),
				'show_if' => array( 'sidebar' => array( 'left', 'right' ) ),
			),
			'sidebar_area'      => array(
				'type'             => 'select',
				'group'            => 'sidebar',
				'label'            => __('Widget area', 'product-display'),
				'default'          => '',
				'choices_callback' => array( __CLASS__, 'get_sidebar_choices' ),
				'help'             => __('Manage its widgets in Appearance → Widgets. If it is empty, Product Display filters are shown.', 'product-display'),
				'show_if'          => array(
					'sidebar'        => array( 'left', 'right' ),
					'sidebar_source' => array( 'theme' ),
				),
			),
			'sidebar_filter'    => array(
				'type'             => 'select',
				'group'            => 'sidebar',
				'label'            => __('Filter layout', 'product-display'),
				'default'          => '',
				'choices_callback' => array( __CLASS__, 'get_filter_choices' ),
				'help'             => __('Create one under Showcases → Add New → Filter Layout. Vertical and accordion styles fit a sidebar best.', 'product-display'),
				'show_if'          => array(
					'sidebar'        => array( 'left', 'right' ),
					'sidebar_source' => array( 'filter' ),
				),
			),
			'sidebar_sticky'    => array(
				'type'    => 'toggle',
				'group'   => 'sidebar',
				'label'   => __('Sticky sidebar while scrolling', 'product-display'),
				'default' => false,
				'show_if' => array( 'sidebar' => array( 'left', 'right' ) ),
			),
		);

		$schema = array_merge($schema, self::action_settings());

		$schema = array_merge($schema, self::page_settings());

		foreach ( (array) $defaults as $key => $value ) {
			if ( isset($schema[ $key ]) ) {
				$schema[ $key ]['default'] = $value;
			}
		}
		return $schema;
	}

	/**
	 * Options for the product action buttons (Add to Cart, Compare, Quick View,
	 * Wishlist) when the shop uses a Product Display layout style.
	 *
	 * Every option starts on "Style default", so the chosen style keeps its own
	 * design until the admin overrides it. Icons need Pro.
	 *
	 * @return array Options schema.
	 */
	public static function action_settings() {
		$buttons = array(
			'addtocart' => __('Add to Cart', 'product-display'),
			'compare'   => __('Compare', 'product-display'),
			'quickview' => __('Quick View', 'product-display'),
			'wishlist'  => __('Wishlist', 'product-display'),
		);
		$layout  = array( '_product_layout' => array( 'layout' ) );
		$schema  = array();

		foreach ( $buttons as $key => $label ) {
			$schema[ 'show_' . $key ]          = array(
				'type'    => 'select',
				'group'   => 'actions',
				/* translators: %s: button name, e.g. "Add to Cart". */
				'label'   => sprintf(__('%s button', 'product-display'), $label),
				'default' => 'default',
				'choices' => array(
					'default' => __('Style default', 'product-display'),
					'show'    => __('Show', 'product-display'),
					'hide'    => __('Hide', 'product-display'),
				),
				'show_if' => $layout,
			);
			$schema[ $key . '_display_mode' ] = array(
				'type'    => 'select',
				'group'   => 'actions',
				/* translators: %s: button name. */
				'label'   => sprintf(__('%s display', 'product-display'), $label),
				'default' => 'default',
				'choices' => array(
					'default'   => __('Style default', 'product-display'),
					'icon_text' => __('Icon + Text', 'product-display'),
					'icon_only' => __('Icon only', 'product-display'),
					'text_only' => __('Text only', 'product-display'),
				),
				'show_if' => $layout + array( 'show_' . $key => array( 'default', 'show' ) ),
			);
			$schema[ $key . '_icon' ]         = array(
				'type'    => 'icon',
				'group'   => 'actions',
				/* translators: %s: button name. */
				'label'   => sprintf(__('%s icon', 'product-display'), $label),
				'default' => '',
				'pro'     => true,
				'context' => $key,
				'show_if' => $layout + array(
					'show_' . $key          => array( 'default', 'show' ),
					$key . '_display_mode' => array( 'default', 'icon_text', 'icon_only' ),
				),
			);
		}
		return $schema;
	}

	/**
	 * Page options every template shares (shell, width).
	 *
	 * @return array Options schema.
	 */
	public static function page_settings() {
		return array(
			'theme_header'    => array(
				'type'    => 'toggle',
				'group'   => 'page',
				'label'   => __('Show the theme header and footer', 'product-display'),
				'default' => true,
				'help'    => __('Turn off for a full-page design without the theme\'s header and footer.', 'product-display'),
			),
			'content_layout'  => array(
				'type'    => 'select',
				'group'   => 'page',
				'label'   => __('Content layout', 'product-display'),
				'default' => 'boxed',
				'choices' => array(
					'boxed' => __('Boxed (fixed width)', 'product-display'),
					'wide'  => __('Wide (1600px)', 'product-display'),
					'full'  => __('Full width (with side spacing)', 'product-display'),
					'edge'  => __('Full width, edge to edge (no side spacing)', 'product-display'),
				),
			),
			'container_width' => array(
				'type'    => 'number',
				'group'   => 'page',
				'label'   => __('Content width (px)', 'product-display'),
				'default' => 1280,
				'min'     => 640,
				'max'     => 2400,
				'step'    => 10,
				'show_if' => array( 'content_layout' => array( 'boxed' ) ),
			),
			'side_spacing'    => array(
				'type'    => 'number',
				'group'   => 'page',
				'label'   => __('Side spacing (px)', 'product-display'),
				'default' => 20,
				'min'     => 0,
				'max'     => 120,
				'help'    => __('Space between the content and the screen edge.', 'product-display'),
				'show_if' => array( 'content_layout' => array( 'boxed', 'wide', 'full' ) ),
			),
		);
	}

	/**
	 * Accent colour option.
	 *
	 * @param string $default Default colour.
	 * @return array Option schema.
	 */
	public static function accent_setting( $default = '#111827' ) {
		return array(
			'type'    => 'color',
			'group'   => 'style',
			'label'   => __('Accent colour', 'product-display'),
			'default' => $default,
			'help'    => __('Buttons, links and highlights.', 'product-display'),
		);
	}

	// Free templates.

	/**
	 * Register the free templates and the locked Pro placeholders.
	 *
	 * @param PRODDISP_Store_Template_Registry $registry Registry.
	 */
	public function register_free_templates( $registry ) {
		$base_dir = PRODDISP_PLUGIN_DIR . 'templates/store/';
		$base_url = PRODDISP_PLUGIN_URL . 'templates/store/';

		$registry->register('shop', 'essential', array(
			'label'       => __('Essential', 'product-display'),
			'description' => __('Clean product grid with a filter sidebar, toolbar and soft cards.', 'product-display'),
			'path'        => $base_dir . 'shop/essential/',
			'url'         => $base_url . 'shop/essential/',
			'thumbnail'   => 'thumbnail.svg',
			'styles'      => array( 'style.css' ),
			'settings'    => array_merge(
				self::shop_settings(),
				array( 'accent_color' => self::accent_setting() )
			),
		));

		$registry->register('cart', 'essential', array(
			'label'        => __('Essential', 'product-display'),
			'description'  => __('Card-style cart items with a sticky order summary.', 'product-display'),
			'path'         => $base_dir . 'cart/essential/',
			'url'          => $base_url . 'cart/essential/',
			'thumbnail'    => 'thumbnail.svg',
			'styles'       => array( 'style.css' ),
			'wc_overrides' => array( 'cart/cart.php', 'cart/cart-totals.php', 'cart/cart-empty.php', 'cart/cross-sells.php' ),
			'settings'     => array_merge(
				array(
					'sticky_summary'    => array(
						'type'    => 'toggle',
						'group'   => 'general',
						'label'   => __('Sticky order summary', 'product-display'),
						'default' => true,
					),
					'show_cross_sells'  => array(
						'type'    => 'toggle',
						'group'   => 'products',
						'label'   => __('Show "You may also like" products', 'product-display'),
						'default' => true,
					),
					'cross_sells_limit' => array(
						'type'    => 'number',
						'group'   => 'products',
						'label'   => __('Number of suggested products', 'product-display'),
						'default' => 4,
						'min'     => 1,
						'max'     => 12,
						'show_if' => array( 'show_cross_sells' => array( true ) ),
					),
				),
				self::page_settings(),
				array( 'accent_color' => self::accent_setting() )
			),
		));

		$registry->register('checkout', 'essential', array(
			'label'        => __('Essential', 'product-display'),
			'description'  => __('Two-column checkout: details on the left, order summary on the right.', 'product-display'),
			'path'         => $base_dir . 'checkout/essential/',
			'url'          => $base_url . 'checkout/essential/',
			'thumbnail'    => 'thumbnail.svg',
			'styles'       => array( 'style.css' ),
			'wc_overrides' => array( 'checkout/form-checkout.php', 'checkout/review-order.php' ),
			'settings'     => array_merge(
				array(
					'sticky_summary'       => array(
						'type'    => 'toggle',
						'group'   => 'general',
						'label'   => __('Sticky order summary', 'product-display'),
						'default' => true,
					),
					'show_recommendations' => array(
						'type'    => 'toggle',
						'group'   => 'products',
						'label'   => __('Show "Complete your order" products', 'product-display'),
						'default' => false,
						'help'    => __('Cross-sells of the items in the cart, shown under the form.', 'product-display'),
					),
				),
				self::page_settings(),
				array( 'accent_color' => self::accent_setting() )
			),
		));

		// Locked placeholders for the Pro templates. Pro registers the same
		// ids (priority 10) with real files, which replaces these.
		$placeholders = array(
			'boutique' => array(
				'label' => __('Boutique', 'product-display'),
				'shop'  => __('Editorial shop with a hero banner, category chips and large image cards.', 'product-display'),
				'cart'  => __('Split-screen cart with a progress bar and an elevated summary panel.', 'product-display'),
				'checkout' => __('Step-style checkout with section cards and a dark summary panel.', 'product-display'),
			),
			'aurora'   => array(
				'label' => __('Aurora', 'product-display'),
				'all'   => __('Glowing gradient hero, frosted-glass cards and a floating search. Bright and modern.', 'product-display'),
			),
			'noir'     => array(
				'label' => __('Noir', 'product-display'),
				'all'   => __('Dark luxury store: cinematic hero, gold details, serif titles and a category showcase.', 'product-display'),
			),
			'pop'      => array(
				'label' => __('Pop', 'product-display'),
				'all'   => __('Bold neo-brutalist look: thick outlines, hard shadows, stickers and a scrolling banner.', 'product-display'),
			),
			'bloom'    => array(
				'label' => __('Bloom', 'product-display'),
				'all'   => __('Soft pastel shop with organic shapes, rounded cards and category bubbles.', 'product-display'),
			),
		);
		foreach ( $placeholders as $template_id => $info ) {
			foreach ( array( 'shop', 'cart', 'checkout' ) as $page_type ) {
				$registry->register($page_type, $template_id, array(
					'label'       => $info['label'],
					'description' => isset($info[ $page_type ]) ? $info[ $page_type ] : $info['all'],
					'is_pro'      => true,
					'path'        => '',
					'url'         => PRODDISP_PLUGIN_URL . 'assets/images/store-templates/',
					'thumbnail'   => $page_type . '-' . $template_id . '.svg',
					'source'      => 'placeholder',
				));
			}
		}
	}
}
