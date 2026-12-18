<?php
/**
 * Store Templates: rendering helpers used by template files.
 *
 * - Locates template files (theme override first).
 * - Prints the theme header/footer for classic and block themes.
 * - Renders products with the template's own card or a saved showcase.
 *
 * @package Product_Display
 */

// Exit if accessed directly.
if ( ! defined('ABSPATH') ) {
	exit;
}

/**
 * Class PRODDISP_Store_Template_Renderer
 */
class PRODDISP_Store_Template_Renderer {

	/**
	 * Footer markup of a block theme, rendered before wp_head() so its block
	 * styles are enqueued in <head>.
	 *
	 * @var string|null
	 */
	private static $block_footer = null;

	/**
	 * Which shell get_header() opened: theme, block or canvas.
	 *
	 * @var string
	 */
	private static $shell = 'theme';

	// Files.

	/**
	 * Find a file of a template.
	 *
	 * Lookup order:
	 * 1. {child theme}/product-display/store/{page_type}/{template_id}/{file}
	 * 2. {parent theme}/product-display/store/{page_type}/{template_id}/{file}
	 * 3. {template path}/{file}
	 * 4. each folder of the template's `inherit` arg
	 *
	 * @param array  $context Resolved context (see PRODDISP_Store_Template_Settings::resolve()).
	 * @param string $file    Relative file name, e.g. "content-product.php" or "parts/toolbar.php".
	 * @return string Absolute path, or '' when not found.
	 */
	public static function locate( $context, $file ) {
		if ( empty($context['template']) || ! self::is_safe_file($file) ) {
			return '';
		}

		$template = $context['template'];
		$relative = 'product-display/store/' . $context['page_type'] . '/' . $context['template_id'] . '/' . $file;
		$located  = locate_template($relative);

		if ( ! $located ) {
			foreach ( PRODDISP_Store_Template_Registry::get_file_dirs($template) as $dir ) {
				if ( file_exists($dir . $file) ) {
					$located = $dir . $file;
					break;
				}
			}
		}

		/**
		 * Filter the file used for a template part.
		 *
		 * @param string $located Absolute path ('' = not found).
		 * @param string $file    Relative file name.
		 * @param array  $context Resolved context.
		 */
		$located = (string) apply_filters('proddisp_store_template_file', $located, $file, $context);

		return ( $located && file_exists($located) ) ? $located : '';
	}

	/**
	 * Allow only plain relative .php paths: no "..", no absolute paths.
	 *
	 * @param string $file File name.
	 * @return bool
	 */
	private static function is_safe_file( $file ) {
		return is_string($file)
			&& (bool) preg_match('#^[a-z0-9_\-]+(/[a-z0-9_\-]+)*\.php$#i', $file);
	}

	/**
	 * Load a part of the current template.
	 *
	 * Inside the part, `$args` (array) and `$context` (resolved context) are
	 * available. Nothing is extracted into local scope.
	 *
	 * @param string     $file    Relative file name.
	 * @param array      $args    Variables for the part.
	 * @param array|null $context Context; defaults to the page being rendered.
	 * @return bool Whether a file was loaded.
	 */
	public static function part( $file, $args = array(), $context = null ) {
		if ( null === $context ) {
			$context = PRODDISP_Store_Templates::get_instance()->get_current();
		}
		$located = self::locate($context, $file);
		if ( ! $located ) {
			return false;
		}

		/**
		 * Filter the variables passed to a template part.
		 *
		 * @param array  $args    Variables.
		 * @param string $file    Relative file name.
		 * @param array  $context Resolved context.
		 */
		$args = (array) apply_filters('proddisp_store_template_args', (array) $args, $file, $context);

		self::include_file($located, $args, $context);
		return true;
	}

	/**
	 * Include a file in an isolated scope.
	 *
	 * @param string $proddisp_file Absolute path.
	 * @param array  $args          Variables for the file.
	 * @param array  $context       Resolved context.
	 */
	private static function include_file( $proddisp_file, $args, $context ) {
		include $proddisp_file;
	}

	// Header / footer.

	/**
	 * Whether to print the theme header/footer around the template.
	 *
	 * @param array|null $context Resolved context.
	 * @return bool
	 */
	public static function use_theme_header( $context = null ) {
		/**
		 * Filter whether a store template keeps the theme header and footer.
		 * Return false for a blank canvas (only wp_head/wp_footer).
		 *
		 * @param bool       $use     Keep theme header/footer.
		 * @param array|null $context Resolved context.
		 */
		$use = ! isset($context['options']['theme_header']) || (bool) $context['options']['theme_header'];
		return (bool) apply_filters('proddisp_store_use_theme_header', $use, $context);
	}

	/**
	 * Open the page: theme header (classic or block theme) or a blank canvas.
	 *
	 * @param string $name Header name for classic themes, e.g. "shop".
	 */
	public static function get_header( $name = '' ) {
		$context = PRODDISP_Store_Templates::get_instance()->get_current();

		if ( ! self::use_theme_header($context) ) {
			self::$shell = 'canvas';
			self::open_document();
			return;
		}

		if ( ! wp_is_block_theme() ) {
			self::$shell = 'theme';
			get_header('' !== $name ? $name : null);
			return;
		}

		// Block theme: render header and footer parts before wp_head() so the
		// styles of their blocks are printed in <head>.
		self::$shell        = 'block';
		$header             = self::render_block_part('header');
		self::$block_footer = self::render_block_part('footer');

		self::open_document();
		echo '<div class="wp-site-blocks">';
		echo $header; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Block markup rendered by core.
	}

	/**
	 * Close the page opened by get_header().
	 *
	 * @param string $name Footer name for classic themes, e.g. "shop".
	 */
	public static function get_footer( $name = '' ) {
		if ( 'theme' === self::$shell ) {
			get_footer('' !== $name ? $name : null);
			return;
		}

		if ( 'block' === self::$shell ) {
			echo self::$block_footer; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Block markup rendered by core.
			echo '</div>';
		}

		wp_footer();
		echo "\n</body>\n</html>\n";
	}

	/**
	 * Print <!doctype> … <body> for block themes and canvas mode.
	 */
	private static function open_document() {
		?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
		<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
		<?php
		wp_body_open();
	}

	/**
	 * Render a block theme template part.
	 *
	 * @param string $slug header|footer.
	 * @return string
	 */
	private static function render_block_part( $slug ) {
		$tag = 'footer' === $slug ? 'footer' : 'header';
		return do_blocks('<!-- wp:template-part {"slug":"' . esc_attr($slug) . '","tagName":"' . $tag . '"} /-->');
	}

	// Products.

	/**
	 * Whether the context renders products with a layout style (not the template card).
	 *
	 * @param array|null $context Resolved context.
	 * @return bool
	 */
	public static function uses_layout( $context ) {
		return ! empty($context['product_layout'])
			&& PRODDISP_Store_Template_Settings::LAYOUT_SOURCE === $context['product_layout']
			&& ! empty($context['layout_type'])
			&& ! empty($context['layout_mode']);
	}

	/**
	 * Back-compat alias of uses_layout().
	 *
	 * @param array|null $context Resolved context.
	 * @return bool
	 */
	public static function uses_showcase( $context ) {
		return self::uses_layout($context);
	}

	/**
	 * Render products with the context's layout style.
	 *
	 * @param WC_Product[] $products Products.
	 * @param array        $context  Resolved context.
	 * @param array        $extra    Extra settings (e.g. columns).
	 * @return string
	 */
	private static function render_layout( $products, $context, $extra = array() ) {
		if ( ! isset($extra['columns']) ) {
			$extra['columns'] = (string) self::get_columns($context);
		}
		$extra = array_merge(self::action_overrides($context), $extra);
		return PRODDISP_Shortcode::get_instance()->render_layout_with_products(
			$context['layout_type'],
			$context['layout_mode'],
			$products,
			$extra
		);
	}

	/**
	 * Action-button settings chosen on the Shop Layouts screen, in layout
	 * settings format. "Style default" values are left out so the style's
	 * preset applies. Icons are applied only while Pro is active.
	 *
	 * @param array $context Resolved context.
	 * @return array
	 */
	public static function action_overrides( $context ) {
		$options = isset($context['options']) ? (array) $context['options'] : array();
		$out     = array();
		$modes   = array( 'icon_text', 'icon_only', 'text_only' );
		$pro     = PRODDISP_Loader::is_pro_active();

		foreach ( array( 'addtocart', 'compare', 'quickview', 'wishlist' ) as $key ) {
			$show = isset($options[ 'show_' . $key ]) ? (string) $options[ 'show_' . $key ] : 'default';
			if ( 'show' === $show || 'hide' === $show ) {
				$out[ 'show_' . $key ] = 'show' === $show ? 'yes' : 'no';
			}

			$mode = isset($options[ $key . '_display_mode' ]) ? (string) $options[ $key . '_display_mode' ] : 'default';
			if ( in_array($mode, $modes, true) ) {
				$out[ $key . '_display_mode' ] = $mode;
			}

			$icon = isset($options[ $key . '_icon' ]) ? trim( (string) $options[ $key . '_icon' ]) : '';
			if ( $pro && '' !== $icon && preg_match('/^[a-z0-9 _-]{1,120}$/i', $icon) ) {
				$out[ $key . '_icon' ] = $icon;
			}
		}

		/**
		 * Filter the action-button settings a store template passes to its layout style.
		 *
		 * @param array $out     Layout settings (show_*, *_display_mode, *_icon).
		 * @param array $context Resolved context.
		 */
		return (array) apply_filters('proddisp_store_action_overrides', $out, $context);
	}

	/**
	 * Desktop column count of the context.
	 *
	 * @param array|null $context Resolved context.
	 * @return int
	 */
	public static function get_columns( $context ) {
		$columns = isset($context['options']['columns']) ? absint($context['options']['columns']) : 0;
		return $columns > 0 ? min(6, $columns) : 4;
	}

	/**
	 * Print the product area of a shop template: the products of the main
	 * WooCommerce query, with the template's card or the chosen layout style.
	 *
	 * Call between `woocommerce_before_shop_loop` and `woocommerce_after_shop_loop`.
	 *
	 * @param array|null $context Resolved context.
	 */
	public static function render_shop_products( $context = null ) {
		if ( null === $context ) {
			$context = PRODDISP_Store_Templates::get_instance()->get_current();
		}

		do_action('proddisp_store_shop_before_products', $context);

		if ( self::uses_layout($context) ) {
			global $wp_query;

			$products = array();
			foreach ( (array) $wp_query->posts as $post ) {
				$product = wc_get_product($post);
				if ( $product && $product->is_visible() ) {
					$products[] = $product;
				}
			}

			echo '<div class="pd-st-products pd-st-products--layout">';
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the layout renderer.
			echo self::render_layout($products, $context);
			echo '</div>';

			// Shop Integration "between products" and developers: after-nth-product hooks.
			$count = count($products);
			for ( $i = 1; $i <= $count; $i++ ) {
				do_action('proddisp_store_after_product_' . $i, $context);
			}
		} else {
			$index = 0;
			echo '<div class="pd-st-products pd-st-products--cards">';
			woocommerce_product_loop_start();

			if ( wc_get_loop_prop('total') ) {
				while ( have_posts() ) {
					the_post();

					/**
					 * Hook: woocommerce_shop_loop.
					 */
					do_action('woocommerce_shop_loop');

					wc_get_template_part('content', 'product');

					++$index;
					do_action('proddisp_store_after_product_' . $index, $context);
				}
			}

			woocommerce_product_loop_end();
			echo '</div>';
		}

		do_action('proddisp_store_shop_after_products', $context);
	}

	/**
	 * Print a list of products (cross-sells, recommendations) with the chosen
	 * layout style. Returns false when the template should use its own markup.
	 *
	 * @param WC_Product[] $products Products.
	 * @param array|null   $context  Resolved context.
	 * @param int          $columns  Columns (0 = template setting).
	 * @return bool Whether something was printed.
	 */
	public static function render_product_list( $products, $context = null, $columns = 0 ) {
		if ( null === $context ) {
			$context = PRODDISP_Store_Templates::get_instance()->get_current();
		}
		if ( ! self::uses_layout($context) || empty($products) ) {
			return false;
		}

		$extra = $columns > 0 ? array( 'columns' => (string) absint($columns) ) : array();

		echo '<div class="pd-st-products pd-st-products--layout">';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the layout renderer.
		echo self::render_layout($products, $context, $extra);
		echo '</div>';
		return true;
	}

	// Page wrapper.

	/**
	 * Inline CSS custom properties of the page wrapper (columns, width).
	 *
	 * @param array|null $context Resolved context.
	 * @return string Escaped style attribute value.
	 */
	public static function wrapper_style( $context = null ) {
		if ( null === $context ) {
			$context = PRODDISP_Store_Templates::get_instance()->get_current();
		}
		$options = isset($context['options']) ? (array) $context['options'] : array();
		$vars    = array();

		if ( isset($options['columns']) ) {
			$vars[] = '--pd-st-columns:' . self::get_columns($context);
		}
		if ( isset($options['columns_tablet']) ) {
			$vars[] = '--pd-st-columns-tablet:' . max(1, min(4, absint($options['columns_tablet'])));
		}
		if ( isset($options['columns_mobile']) ) {
			$vars[] = '--pd-st-columns-mobile:' . max(1, min(2, absint($options['columns_mobile'])));
		}
		$layout = isset($options['content_layout']) ? (string) $options['content_layout'] : 'boxed';
		if ( 'wide' === $layout ) {
			$vars[] = '--pd-st-container:1600px';
		} elseif ( 'full' === $layout || 'edge' === $layout ) {
			$vars[] = '--pd-st-container:var(--pd-st-vw, 100vw)';
		} elseif ( ! empty($options['container_width']) ) {
			$vars[] = '--pd-st-container:' . max(640, min(2400, absint($options['container_width']))) . 'px';
		}
		if ( 'edge' === $layout ) {
			$vars[] = '--pd-st-gutter:0px';
		} elseif ( isset($options['side_spacing']) ) {
			$vars[] = '--pd-st-gutter:' . min(120, absint($options['side_spacing'])) . 'px';
		}

		return esc_attr(implode(';', $vars));
	}

	/**
	 * Sidebar position of a shop context: none, left or right.
	 *
	 * @param array|null $context Resolved context.
	 * @return string
	 */
	public static function sidebar_position( $context = null ) {
		if ( null === $context ) {
			$context = PRODDISP_Store_Templates::get_instance()->get_current();
		}
		$position = isset($context['options']['sidebar']) ? (string) $context['options']['sidebar'] : 'none';
		$position = in_array($position, array( 'left', 'right' ), true) ? $position : 'none';

		/**
		 * Filter the sidebar position of a store template (none, left, right).
		 *
		 * @param string     $position Position.
		 * @param array|null $context  Resolved context.
		 */
		$position = (string) apply_filters('proddisp_store_sidebar_position', $position, $context);
		return in_array($position, array( 'left', 'right' ), true) ? $position : 'none';
	}

	/**
	 * Print the sidebar of a shop template.
	 *
	 * Source "builtin": Product Display filters (search, categories, price,
	 * rating, active filters) built from WooCommerce widgets. Source "theme":
	 * the widgets of a widget area of the theme. Both use the template's style.
	 *
	 * @param array|null $context Resolved context.
	 */
	public static function render_sidebar( $context = null ) {
		if ( null === $context ) {
			$context = PRODDISP_Store_Templates::get_instance()->get_current();
		}
		$position = self::sidebar_position($context);
		if ( 'none' === $position ) {
			return;
		}

		$options = isset($context['options']) ? (array) $context['options'] : array();
		$source  = isset($options['sidebar_source']) && in_array($options['sidebar_source'], array( 'theme', 'filter' ), true) ? $options['sidebar_source'] : 'builtin';
		$filter  = 'filter' === $source ? self::get_sidebar_filter_id($context) : '';
		if ( 'filter' === $source && '' === $filter ) {
			$source = 'builtin';
		}
		$sticky  = ! empty($options['sidebar_sticky']);

		$classes = array( 'pd-st-sidebar', 'pd-st-sidebar--' . $position, 'pd-st-sidebar--' . $source );
		if ( $sticky ) {
			$classes[] = 'is-sticky';
		}

		echo '<aside class="' . esc_attr(implode(' ', $classes)) . '" aria-label="' . esc_attr__('Shop filters', 'product-display') . '">';
		// A Filter layout has its own mobile toggle: no <details> around it.
		$collapsible = 'filter' !== $source;
		if ( $collapsible ) {
			echo '<details class="pd-st-sidebar__toggle" open>';
			echo '<summary class="pd-st-sidebar__summary">' . esc_html__('Filters', 'product-display') . '</summary>';
		}
		echo '<div class="pd-st-sidebar__inner">';

		do_action('proddisp_store_sidebar_before', $context);

		if ( 'filter' === $source ) {
			// The Filter layout filters this page's products (shop mode).
			$filter_html = PRODDISP_Shortcode::get_instance()->render_filter_shortcode(
				array(
					'id'                       => $filter,
					'filter_include_shop_page' => 'yes',
				)
			);
			echo $filter_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the filter layout renderer.
		} elseif ( 'theme' === $source ) {
			$area = PRODDISP_Store_Templates::resolve_sidebar_area(isset($options['sidebar_area']) ? (string) $options['sidebar_area'] : '');
			if ( $area && is_active_sidebar($area) ) {
				dynamic_sidebar($area);
			} else {
				self::render_builtin_sidebar($context);
			}
		} else {
			self::render_builtin_sidebar($context);
		}

		do_action('proddisp_store_sidebar_after', $context);

		echo '</div>';
		if ( $collapsible ) {
			echo '</details>';
		}
		echo '</aside>';
	}

	/**
	 * Saved Filter layout chosen for the sidebar, if it still exists.
	 *
	 * @param array|null $context Resolved context.
	 * @return string Showcase id, or ''.
	 */
	public static function get_sidebar_filter_id( $context = null ) {
		if ( null === $context ) {
			$context = PRODDISP_Store_Templates::get_instance()->get_current();
		}
		$id = isset($context['options']['sidebar_filter']) ? (string) $context['options']['sidebar_filter'] : '';
		if ( '' === $id ) {
			return '';
		}
		$showcases = get_option('proddisp_saved_showcases', array());
		return ( isset($showcases[ $id ]['layout']) && 'filter' === $showcases[ $id ]['layout'] ) ? $id : '';
	}

	/**
	 * Built-in sidebar widgets.
	 *
	 * @param array|null $context Resolved context.
	 */
	private static function render_builtin_sidebar( $context ) {
		$args = array(
			'before_widget' => '<section class="pd-st-widget %s">', // Replaced per widget below.
			'after_widget'  => '</section>',
			'before_title'  => '<h2 class="pd-st-widget__title">',
			'after_title'   => '</h2>',
		);

		$widgets = array(
			'search'     => array( 'WC_Widget_Product_Search', array( 'title' => __('Search', 'product-display') ) ),
			'categories' => array(
				'WC_Widget_Product_Categories',
				array(
					'title'              => __('Categories', 'product-display'),
					'count'              => 1,
					'hierarchical'       => 1,
					'show_children_only' => 0,
					'hide_empty'         => 1,
				),
			),
			'price'      => array( 'WC_Widget_Price_Filter', array( 'title' => __('Price', 'product-display') ) ),
			'rating'     => array( 'WC_Widget_Rating_Filter', array( 'title' => __('Rating', 'product-display') ) ),
			'active'     => array( 'WC_Widget_Layered_Nav_Filters', array( 'title' => __('Active filters', 'product-display') ) ),
		);

		/**
		 * Filter the widgets of the built-in store sidebar.
		 *
		 * @param array      $widgets [ key => [ widget class, instance ] ].
		 * @param array|null $context Resolved context.
		 */
		$widgets = (array) apply_filters('proddisp_store_builtin_sidebar_widgets', $widgets, $context);

		foreach ( $widgets as $key => $widget ) {
			if ( ! is_array($widget) || empty($widget[0]) || ! class_exists($widget[0]) ) {
				continue;
			}
			$instance = isset($widget[1]) && is_array($widget[1]) ? $widget[1] : array();
			// the_widget() fills %s with the widget's own class name.
			$widget_args                  = $args;
			$widget_args['before_widget'] = '<section class="pd-st-widget pd-st-widget--' . sanitize_html_class($key) . ' %s">';
			the_widget($widget[0], $instance, $widget_args);
		}
	}

	/**
	 * Print the breadcrumb in the template's style.
	 *
	 * @param array|null $context Resolved context.
	 */
	public static function render_breadcrumb( $context = null ) {
		if ( ! function_exists('woocommerce_breadcrumb') ) {
			return;
		}
		woocommerce_breadcrumb(
			array(
				'wrap_before' => '<nav class="pd-st-breadcrumb woocommerce-breadcrumb" aria-label="' . esc_attr__('Breadcrumb', 'product-display') . '">',
				'wrap_after'  => '</nav>',
				'delimiter'   => '<span class="pd-st-breadcrumb__sep" aria-hidden="true">/</span>',
			)
		);
	}
}
