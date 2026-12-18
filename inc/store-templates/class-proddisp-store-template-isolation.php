<?php
/**
 * Store Templates: theme isolation.
 *
 * A store template replaces the whole shop / cart / checkout page, so the
 * theme must not inject its own WooCommerce markup into it. Themes do that in
 * two ways, and both are undone while one of our templates renders:
 *
 * 1. Callbacks on WooCommerce hooks (content wrappers, sidebars, their own
 *    product card structure). Callbacks defined in the theme's files are
 *    removed from the WooCommerce hooks of the page. Child-theme callbacks are
 *    kept: that is where site owners put their own customisations.
 *    Callbacks of WooCommerce core, plugins and the child theme keep working.
 *
 * 2. Removed WooCommerce defaults (result count, ordering, pagination, product
 *    title / price / add to cart, order review, payment...). The defaults that
 *    existed when the theme loaded are restored.
 *
 * WooCommerce template overrides shipped by the parent theme are replaced by
 * the WooCommerce core file on our pages (see PRODDISP_Store_Templates::filter_wc_template()).
 *
 * @package Product_Display
 */

// Exit if accessed directly.
if ( ! defined('ABSPATH') ) {
	exit;
}

/**
 * Class PRODDISP_Store_Template_Isolation
 */
class PRODDISP_Store_Template_Isolation {

	/**
	 * WooCommerce defaults present before the theme loaded: "hook|callback id" => true.
	 *
	 * @var array|null
	 */
	private static $snapshot = null;

	/**
	 * Page types already isolated in this request.
	 *
	 * @var array
	 */
	private static $done = array();

	/**
	 * Hook the snapshot. Called once when the plugin loads.
	 */
	public static function init() {
		// setup_theme fires after every plugin loaded and before the theme's
		// functions.php, so the snapshot holds WooCommerce's defaults minus
		// what plugins removed on purpose while loading.
		add_action('setup_theme', array( __CLASS__, 'take_snapshot' ), 0);
	}

	/**
	 * Record which WooCommerce defaults exist before the theme loads.
	 */
	public static function take_snapshot() {
		self::$snapshot = array();
		foreach ( self::get_defaults(false) as $default ) {
			if ( false !== has_action($default[0], $default[1]) ) {
				self::$snapshot[ self::default_id($default) ] = true;
			}
		}
	}

	/**
	 * Whether isolation is on for a page type.
	 *
	 * @param string $page_type Page type.
	 * @param array  $context   Resolved context.
	 * @return bool
	 */
	public static function is_enabled( $page_type, $context = null ) {
		/**
		 * Filter whether a store template removes the theme's WooCommerce hooks
		 * and restores WooCommerce's defaults on its page.
		 *
		 * @param bool       $enabled   Enabled.
		 * @param string     $page_type Page type.
		 * @param array|null $context   Resolved context.
		 */
		return (bool) apply_filters('proddisp_store_isolate_theme', true, $page_type, $context);
	}

	/**
	 * Isolate the page from the theme's WooCommerce customisations.
	 *
	 * @param string     $page_type Page type: shop, cart, checkout.
	 * @param array|null $context   Resolved context.
	 */
	public static function apply( $page_type, $context = null ) {
		if ( isset(self::$done[ $page_type ]) || ! self::is_enabled($page_type, $context) ) {
			return;
		}
		self::$done[ $page_type ] = true;

		self::remove_theme_callbacks($page_type);
		self::restore_defaults($page_type);

		// Our templates print their own wrapper, breadcrumb and sidebar.
		remove_action('woocommerce_before_main_content', 'woocommerce_output_content_wrapper', 10);
		remove_action('woocommerce_after_main_content', 'woocommerce_output_content_wrapper_end', 10);
		remove_action('woocommerce_before_main_content', 'woocommerce_breadcrumb', 20);
		remove_action('woocommerce_sidebar', 'woocommerce_get_sidebar', 10);

		/**
		 * Filter the theme filters forced to false on a store template page,
		 * e.g. title bars a theme prints from its header (the template has its own).
		 *
		 * @param string[] $filters   Filter names.
		 * @param string   $page_type Page type.
		 */
		$off = (array) apply_filters('proddisp_store_disable_theme_filters', array( 'ocean_display_page_header' ), $page_type);
		foreach ( $off as $filter ) {
			if ( is_string($filter) && '' !== $filter ) {
				add_filter($filter, '__return_false', 99);
			}
		}

		/**
		 * Fires after a store template isolated its page from the theme.
		 * Re-add theme callbacks you want to keep here.
		 *
		 * @param string     $page_type Page type.
		 * @param array|null $context   Resolved context.
		 */
		do_action('proddisp_store_isolated', $page_type, $context);
	}

	// Theme callbacks.

	/**
	 * Hook name patterns isolated per page type.
	 *
	 * @param string $page_type Page type.
	 * @return string[] Regular expressions.
	 */
	private static function get_hook_patterns( $page_type ) {
		$common = array(
			'/^woocommerce_(before|after)_main_content$/',
			'/^woocommerce_sidebar$/',
			'/^woocommerce_breadcrumb_defaults$/',
		);
		$loop   = array(
			'/^woocommerce_(before|after)_shop_loop/',
			'/^woocommerce_shop_loop/',
			'/^woocommerce_product_loop_(start|end)$/',
			'/^woocommerce_post_class$/',
			'/^woocommerce_sale_flash$/',
			'/^woocommerce_loop_add_to_cart_(link|args)$/',
		);

		$patterns = array(
			'shop'     => array_merge($common, $loop, array(
				'/^woocommerce_archive_description$/',
				'/^woocommerce_no_products_found$/',
				'/^woocommerce_pagination_args$/',
			)),
			'cart'     => array_merge($common, $loop, array(
				'/^woocommerce_(before|after)_cart/',
				'/^woocommerce_cart_(contents|coupon|actions|collaterals|is_empty)$/',
				'/^woocommerce_cart_totals_/',
				'/^woocommerce_proceed_to_checkout$/',
				'/^woocommerce_cross_sells_/',
			)),
			'checkout' => array_merge($common, $loop, array(
				'/^woocommerce_(before|after)_checkout_/',
				'/^woocommerce_checkout_(before|after)_(customer_details|order_review|order_review_heading)$/',
				'/^woocommerce_checkout_(billing|shipping|order_review)$/',
				'/^woocommerce_review_order_/',
			)),
		);

		$list = isset($patterns[ $page_type ]) ? $patterns[ $page_type ] : $common;

		/**
		 * Filter the hook name patterns (regular expressions) whose theme
		 * callbacks are removed on a store template page.
		 *
		 * @param string[] $list      Patterns.
		 * @param string   $page_type Page type.
		 */
		return (array) apply_filters('proddisp_store_isolated_hooks', $list, $page_type);
	}

	/**
	 * Directories whose callbacks count as "theme" callbacks.
	 *
	 * @return string[] Normalised directory paths with trailing slash.
	 */
	private static function get_theme_dirs() {
		$dirs = array( trailingslashit(wp_normalize_path(get_template_directory())) );

		// A child theme's own files are kept unless they are the whole theme.
		$stylesheet = trailingslashit(wp_normalize_path(get_stylesheet_directory()));
		if ( $stylesheet === $dirs[0] ) {
			$dirs = array( $stylesheet );
		}

		/**
		 * Filter the directories whose callbacks are removed from WooCommerce
		 * hooks on store template pages (default: the parent theme).
		 * Add a theme companion plugin's directory here to isolate it too.
		 *
		 * @param string[] $dirs Directories.
		 */
		$dirs = (array) apply_filters('proddisp_store_isolated_dirs', $dirs);

		return array_values(array_filter(array_map(function ( $dir ) {
			return is_string($dir) && '' !== $dir ? trailingslashit(wp_normalize_path($dir)) : '';
		}, $dirs)));
	}

	/**
	 * Remove callbacks defined in theme files from the page's WooCommerce hooks.
	 *
	 * @param string $page_type Page type.
	 */
	private static function remove_theme_callbacks( $page_type ) {
		global $wp_filter;

		$dirs = self::get_theme_dirs();
		if ( ! $dirs || ! is_array($wp_filter) ) {
			return;
		}
		$patterns = self::get_hook_patterns($page_type);

		foreach ( array_keys($wp_filter) as $hook ) {
			if ( ! self::matches($hook, $patterns) || ! ( $wp_filter[ $hook ] instanceof WP_Hook ) ) {
				continue;
			}
			foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $callback ) {
					$file = self::callback_file($callback['function']);
					if ( '' === $file || ! self::in_dirs($file, $dirs) ) {
						continue;
					}
					/**
					 * Filter whether to keep a theme callback on a store template page.
					 *
					 * @param bool     $keep      Keep.
					 * @param callable $function  Callback.
					 * @param string   $hook      Hook name.
					 * @param string   $page_type Page type.
					 */
					if ( apply_filters('proddisp_store_keep_theme_callback', false, $callback['function'], $hook, $page_type) ) {
						continue;
					}
					remove_filter($hook, $callback['function'], $priority);
				}
			}
		}
	}

	/**
	 * Whether a hook name matches one of the patterns.
	 *
	 * @param string   $hook     Hook name.
	 * @param string[] $patterns Patterns.
	 * @return bool
	 */
	private static function matches( $hook, $patterns ) {
		if ( ! is_string($hook) || 0 !== strpos($hook, 'woocommerce_') ) {
			return false;
		}
		foreach ( $patterns as $pattern ) {
			if ( is_string($pattern) && @preg_match($pattern, $hook) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Patterns may come from a filter.
				return true;
			}
		}
		return false;
	}

	/**
	 * File a callback is defined in.
	 *
	 * @param mixed $callback Callback.
	 * @return string Normalised path, or '' when unknown (internal function).
	 */
	private static function callback_file( $callback ) {
		try {
			if ( is_string($callback) && false !== strpos($callback, '::') ) {
				$callback = explode('::', $callback, 2);
			}
			if ( is_array($callback) && 2 === count($callback) ) {
				$reflection = new ReflectionMethod($callback[0], $callback[1]);
			} elseif ( $callback instanceof Closure || ( is_string($callback) && function_exists($callback) ) ) {
				$reflection = new ReflectionFunction($callback);
			} elseif ( is_object($callback) && method_exists($callback, '__invoke') ) {
				$reflection = new ReflectionMethod($callback, '__invoke');
			} else {
				return '';
			}
			$file = $reflection->getFileName();
			return $file ? wp_normalize_path($file) : '';
		} catch ( ReflectionException $e ) {
			return '';
		}
	}

	/**
	 * Whether a file is inside one of the directories.
	 *
	 * @param string   $file File.
	 * @param string[] $dirs Directories.
	 * @return bool
	 */
	private static function in_dirs( $file, $dirs ) {
		foreach ( $dirs as $dir ) {
			if ( 0 === strpos($file, $dir) ) {
				return true;
			}
		}
		return false;
	}

	// WooCommerce defaults.

	/**
	 * WooCommerce default callbacks of the store pages: [ hook, callback, priority, page types ].
	 *
	 * @param bool $with_checkout Include the WC_Checkout instance callbacks
	 *                            (not during the snapshot: too early to create it).
	 * @return array
	 */
	private static function get_defaults( $with_checkout = true ) {
		$defaults = array(
			// Archive.
			array( 'woocommerce_archive_description', 'woocommerce_taxonomy_archive_description', 10, array( 'shop' ) ),
			array( 'woocommerce_archive_description', 'woocommerce_product_archive_description', 10, array( 'shop' ) ),
			array( 'woocommerce_before_shop_loop', 'woocommerce_output_all_notices', 10, array( 'shop' ) ),
			array( 'woocommerce_before_shop_loop', 'woocommerce_result_count', 20, array( 'shop' ) ),
			array( 'woocommerce_before_shop_loop', 'woocommerce_catalog_ordering', 30, array( 'shop' ) ),
			array( 'woocommerce_after_shop_loop', 'woocommerce_pagination', 10, array( 'shop' ) ),
			array( 'woocommerce_no_products_found', 'wc_no_products_found', 10, array( 'shop' ) ),
			// Product card (shop, cross-sells, recommendations).
			array( 'woocommerce_before_shop_loop_item', 'woocommerce_template_loop_product_link_open', 10, array( 'shop', 'cart', 'checkout' ) ),
			array( 'woocommerce_after_shop_loop_item', 'woocommerce_template_loop_product_link_close', 5, array( 'shop', 'cart', 'checkout' ) ),
			array( 'woocommerce_after_shop_loop_item', 'woocommerce_template_loop_add_to_cart', 10, array( 'shop', 'cart', 'checkout' ) ),
			array( 'woocommerce_before_shop_loop_item_title', 'woocommerce_show_product_loop_sale_flash', 10, array( 'shop', 'cart', 'checkout' ) ),
			array( 'woocommerce_before_shop_loop_item_title', 'woocommerce_template_loop_product_thumbnail', 10, array( 'shop', 'cart', 'checkout' ) ),
			array( 'woocommerce_shop_loop_item_title', 'woocommerce_template_loop_product_title', 10, array( 'shop', 'cart', 'checkout' ) ),
			array( 'woocommerce_after_shop_loop_item_title', 'woocommerce_template_loop_rating', 5, array( 'shop', 'cart', 'checkout' ) ),
			array( 'woocommerce_after_shop_loop_item_title', 'woocommerce_template_loop_price', 10, array( 'shop', 'cart', 'checkout' ) ),
			// Cart.
			array( 'woocommerce_before_cart', 'woocommerce_output_all_notices', 10, array( 'cart' ) ),
			array( 'woocommerce_cart_collaterals', 'woocommerce_cross_sell_display', 10, array( 'cart' ) ),
			array( 'woocommerce_cart_collaterals', 'woocommerce_cart_totals', 10, array( 'cart' ) ),
			array( 'woocommerce_proceed_to_checkout', 'wc_get_pay_buttons', 10, array( 'cart' ) ),
			array( 'woocommerce_proceed_to_checkout', 'woocommerce_button_proceed_to_checkout', 20, array( 'cart' ) ),
			array( 'woocommerce_cart_is_empty', 'woocommerce_output_all_notices', 5, array( 'cart' ) ),
			array( 'woocommerce_cart_is_empty', 'wc_empty_cart_message', 10, array( 'cart' ) ),
			// Checkout.
			array( 'woocommerce_before_checkout_form', 'woocommerce_output_all_notices', 10, array( 'checkout' ) ),
			array( 'woocommerce_before_checkout_form', 'woocommerce_checkout_login_form', 10, array( 'checkout' ) ),
			array( 'woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form', 10, array( 'checkout' ) ),
			array( 'woocommerce_checkout_before_customer_details', 'wc_get_pay_buttons', 30, array( 'checkout' ) ),
			array( 'woocommerce_checkout_order_review', 'woocommerce_order_review', 10, array( 'checkout' ) ),
			array( 'woocommerce_checkout_order_review', 'woocommerce_checkout_payment', 20, array( 'checkout' ) ),
		);

		if ( $with_checkout && function_exists('WC') && WC()->checkout() ) {
			$defaults[] = array( 'woocommerce_checkout_billing', array( WC()->checkout(), 'checkout_form_billing' ), 10, array( 'checkout' ) );
			$defaults[] = array( 'woocommerce_checkout_shipping', array( WC()->checkout(), 'checkout_form_shipping' ), 10, array( 'checkout' ) );
		}

		return $defaults;
	}

	/**
	 * Stable id of a default.
	 *
	 * @param array $default Default entry.
	 * @return string
	 */
	private static function default_id( $default ) {
		$callback = is_array($default[1]) ? get_class($default[1][0]) . '::' . $default[1][1] : (string) $default[1];
		return $default[0] . '|' . $callback;
	}

	/**
	 * Restore WooCommerce defaults that were present before the theme loaded.
	 *
	 * @param string $page_type Page type.
	 */
	private static function restore_defaults( $page_type ) {
		foreach ( self::get_defaults() as $default ) {
			if ( ! in_array($page_type, $default[3], true) ) {
				continue;
			}
			if ( ! is_callable($default[1]) ) {
				continue;
			}
			// Only defaults that existed before the theme loaded (not the ones a
			// plugin removed while loading). Instance callbacks are not in the
			// snapshot. No snapshot at all (WooCommerce loaded late): restore.
			if ( is_array(self::$snapshot) && is_string($default[1]) && ! isset(self::$snapshot[ self::default_id($default) ]) ) {
				continue;
			}

			/**
			 * Filter whether a WooCommerce default is restored on a store template page.
			 *
			 * @param bool   $restore   Restore.
			 * @param string $hook      Hook.
			 * @param mixed  $callback  Callback.
			 * @param string $page_type Page type.
			 */
			if ( ! apply_filters('proddisp_store_restore_wc_default', true, $default[0], $default[1], $page_type) ) {
				continue;
			}
			if ( false === has_action($default[0], $default[1]) ) {
				add_action($default[0], $default[1], $default[2]);
			}
		}
	}
}
