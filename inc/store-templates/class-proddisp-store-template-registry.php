<?php
/**
 * Store Templates: registry of page types and templates.
 *
 * A "store template" replaces a WooCommerce page (shop, cart, checkout) with a
 * Product Display design. Templates are registered on the
 * `proddisp_register_store_templates` action, by the free plugin, the Pro
 * plugin or third-party code:
 *
 *     add_action( 'proddisp_register_store_templates', function ( $registry ) {
 *         $registry->register( 'shop', 'my-template', array(
 *             'label' => 'My template',
 *             'path'  => __DIR__ . '/templates/shop/my-template/',
 *             'url'   => plugin_dir_url( __FILE__ ) . 'templates/shop/my-template/',
 *         ) );
 *     } );
 *
 * @package Product_Display
 */

// Exit if accessed directly.
if ( ! defined('ABSPATH') ) {
	exit;
}

/**
 * Class PRODDISP_Store_Template_Registry
 */
class PRODDISP_Store_Template_Registry {

	/**
	 * Template id that stands for "use the theme's own page".
	 */
	const DEFAULT_ID = 'default';

	/**
	 * Single instance.
	 *
	 * @var PRODDISP_Store_Template_Registry|null
	 */
	protected static $_instance = null;

	/**
	 * Registered page types, keyed by page type.
	 *
	 * @var array
	 */
	private $page_types = array();

	/**
	 * Registered templates: [ page_type => [ template_id => args ] ].
	 *
	 * @var array
	 */
	private $templates = array();

	/**
	 * Whether registration has run.
	 *
	 * @var bool
	 */
	private $booted = false;

	/**
	 * Whether registration is running (register() is only allowed then).
	 *
	 * @var bool
	 */
	private $registering = false;

	/**
	 * Main instance.
	 *
	 * @return PRODDISP_Store_Template_Registry
	 */
	public static function get_instance() {
		if ( is_null(self::$_instance) ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	/**
	 * Run registration once. Called lazily by every getter, so templates are
	 * collected after `init` (translations loaded) on first use.
	 */
	private function boot() {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		$page_types = array(
			'shop'     => array(
				'label'       => __('Shop Page', 'product-display'),
				'description' => __('Product archive: shop, category and tag pages.', 'product-display'),
				'icon'        => 'dashicons-store',
				'wc_page'     => 'shop',
			),
			'cart'     => array(
				'label'       => __('Cart Page', 'product-display'),
				'description' => __('The cart with totals and cross-sells.', 'product-display'),
				'icon'        => 'dashicons-cart',
				'wc_page'     => 'cart',
			),
			'checkout' => array(
				'label'       => __('Checkout Page', 'product-display'),
				'description' => __('Billing, shipping, order review and payment.', 'product-display'),
				'icon'        => 'dashicons-money-alt',
				'wc_page'     => 'checkout',
			),
		);

		/**
		 * Filter the page types store templates can replace.
		 *
		 * @param array $page_types [ page_type => [ label, description, icon, wc_page ] ].
		 */
		$page_types = apply_filters('proddisp_store_page_types', $page_types);

		foreach ( (array) $page_types as $type => $args ) {
			$type = sanitize_key($type);
			if ( '' === $type || ! is_array($args) ) {
				continue;
			}
			$this->page_types[ $type ] = wp_parse_args($args, array(
				'label'       => $type,
				'description' => '',
				'icon'        => 'dashicons-admin-page',
				'wc_page'     => $type,
			));
			$this->templates[ $type ] = array();
		}

		$this->registering = true;

		/**
		 * Register store templates.
		 *
		 * Free templates register at priority 5, Pro at 10. Registering an
		 * existing id replaces it (Pro replaces its locked placeholders).
		 *
		 * @param PRODDISP_Store_Template_Registry $registry Registry.
		 */
		do_action('proddisp_register_store_templates', $this);

		$this->registering = false;

		/**
		 * Filter the registered templates after registration.
		 *
		 * @param array $templates [ page_type => [ template_id => args ] ].
		 */
		$templates = apply_filters('proddisp_store_templates_registered', $this->templates);
		$this->templates = is_array($templates) ? $templates : $this->templates;
	}

	/**
	 * Register (or replace) a template.
	 *
	 * @param string $page_type   Page type (shop, cart, checkout).
	 * @param string $template_id Template id, [a-z0-9_-].
	 * @param array  $args        Template definition (see defaults below).
	 * @return bool True on success.
	 */
	public function register( $page_type, $template_id, $args ) {
		$page_type   = sanitize_key($page_type);
		$template_id = sanitize_key($template_id);

		if ( ! $this->registering ) {
			_doing_it_wrong(__METHOD__, esc_html__('Register store templates on the proddisp_register_store_templates action.', 'product-display'), '2.9.0');
			return false;
		}

		if ( '' === $template_id || self::DEFAULT_ID === $template_id || ! isset($this->page_types[ $page_type ]) || ! is_array($args) ) {
			return false;
		}

		$args = wp_parse_args($args, array(
			'label'        => $template_id,
			'description'  => '',
			'is_pro'       => false,
			'path'         => '',      // Absolute directory, trailing slash. Empty = locked placeholder.
			'url'          => '',      // Directory URL, trailing slash.
			'thumbnail'    => '',      // File in the template dir, or a full URL.
			'styles'       => array(), // Files in the template dir.
			'scripts'      => array(), // Files in the template dir (footer, jQuery dependency).
			'wc_overrides' => array(), // WooCommerce template names this package overrides, e.g. cart/cart.php.
			'settings'     => array(), // Options schema, see PRODDISP_Store_Template_Settings.
			'supports'     => array( 'product_layout' ),
			'version'      => defined('PRODDISP_VERSION') ? PRODDISP_VERSION : '1.0.0',
			'source'       => 'free',
			'inherit'      => array(), // Directories (trailing slash) searched for files this template does not have, e.g. another template's folder.
		));

		$args['id']        = $template_id;
		$args['page_type'] = $page_type;
		$args['is_pro']    = (bool) $args['is_pro'];
		$args['path']      = $args['path'] ? trailingslashit(wp_normalize_path($args['path'])) : '';
		$args['url']       = $args['url'] ? trailingslashit($args['url']) : '';
		$args['inherit']   = array_values(array_filter(array_map(function ( $dir ) {
			return is_string($dir) && '' !== $dir ? trailingslashit(wp_normalize_path($dir)) : '';
		}, (array) $args['inherit'])));

		$this->templates[ $page_type ][ $template_id ] = $args;
		return true;
	}

	/**
	 * Registered page types.
	 *
	 * @return array
	 */
	public function get_page_types() {
		$this->boot();
		return $this->page_types;
	}

	/**
	 * Whether a page type is registered.
	 *
	 * @param string $page_type Page type.
	 * @return bool
	 */
	public function has_page_type( $page_type ) {
		$this->boot();
		return isset($this->page_types[ $page_type ]);
	}

	/**
	 * Templates of one page type.
	 *
	 * @param string $page_type Page type.
	 * @return array [ template_id => args ].
	 */
	public function get_templates( $page_type ) {
		$this->boot();
		return isset($this->templates[ $page_type ]) ? $this->templates[ $page_type ] : array();
	}

	/**
	 * One template.
	 *
	 * @param string $page_type   Page type.
	 * @param string $template_id Template id.
	 * @return array|null
	 */
	public function get_template( $page_type, $template_id ) {
		$templates = $this->get_templates($page_type);
		return isset($templates[ $template_id ]) ? $templates[ $template_id ] : null;
	}

	/**
	 * Whether a template has files (is not a locked placeholder).
	 *
	 * @param array $template Template args.
	 * @return bool
	 */
	public function has_files( $template ) {
		if ( empty($template['path']) || ! is_dir($template['path']) ) {
			return false;
		}
		foreach ( self::get_file_dirs($template) as $dir ) {
			if ( file_exists($dir . 'template.php') ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Directories a template's files are looked up in: its own folder, then
	 * the folders it inherits from.
	 *
	 * @param array $template Template args.
	 * @return string[]
	 */
	public static function get_file_dirs( $template ) {
		$dirs = array();
		if ( ! empty($template['path']) ) {
			$dirs[] = $template['path'];
		}
		if ( ! empty($template['inherit']) && is_array($template['inherit']) ) {
			$dirs = array_merge($dirs, $template['inherit']);
		}
		return $dirs;
	}

	/**
	 * Whether a template can be used on this site right now.
	 *
	 * @param array $template Template args.
	 * @return bool
	 */
	public function is_available( $template ) {
		if ( ! is_array($template) || ! $this->has_files($template) ) {
			return false;
		}
		if ( ! empty($template['is_pro']) && ! PRODDISP_Loader::is_pro_active() ) {
			return false;
		}
		return true;
	}

	/**
	 * URL of a template's thumbnail.
	 *
	 * @param array $template Template args.
	 * @return string
	 */
	public function get_thumbnail_url( $template ) {
		$thumb = isset($template['thumbnail']) ? (string) $template['thumbnail'] : '';
		if ( '' === $thumb ) {
			return '';
		}
		if ( preg_match('#^https?://#i', $thumb) ) {
			return esc_url_raw($thumb);
		}
		return $template['url'] ? esc_url_raw($template['url'] . ltrim($thumb, '/')) : '';
	}
}
