<?php
/**
 * Shortcode handler for Product Display.
 *
 * @package Product_Display.
 */

// Exit if accessed directly.
if ( ! defined('ABSPATH') ) {
	exit;
}

/**
 * Class PRODDISP_Shortcode.
 *
 * This class handles the shortcode functionality for the plugin.
 */
class PRODDISP_Shortcode {
	/**
	 * The single instance of the class.
	 */
	protected static $_instance = null;

	/**
	 * Products supplied by the caller instead of the showcase's own query.
	 *
	 * Set only for the duration of render_showcase_with_products(). When it is
	 * an array, render_shortcode_output() renders these products and skips
	 * its own WP_Query. Null means "query as usual".
	 *
	 * @var WC_Product[]|null
	 */
	private $products_override = null;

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
		add_shortcode('product_display', array( $this, 'render_shortcode' ));
		add_shortcode('product_filter', array( $this, 'render_filter_shortcode' ));

		// Add AJAX handlers for pagination and filtering
		add_action('wp_ajax_proddisp_load_products', array( $this, 'ajax_load_products' ));
		add_action('wp_ajax_nopriv_proddisp_load_products', array( $this, 'ajax_load_products' ));
	}

	/**
	 * Render the product filter shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML output.
	 */
	public function render_filter_shortcode( $atts ) {
		if ( ! is_array( $atts ) ) {
			$atts = array();
		}
		$atts['layout'] = 'filter';
		return $this->render_shortcode( $atts );
	}

	/**
	 * Render the product showcase shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML output.
	 */
	public function render_shortcode( $atts ) {
		// Initialize atts array if it's not already.
		if ( ! is_array($atts) ) {
			$atts = array();
		}

		// Record the styles this showcase enqueues, so later views can load
		// them in <head> (see PRODDISP_Assets::preload_detected_showcase_styles()).
		$assets = PRODDISP_Assets::get_instance();
		$assets->begin_style_capture();
		try {
			$output = $this->render_shortcode_output($atts);
		} finally {
			$assets->end_style_capture($atts);
		}

		return $output;
	}

	/**
	 * Render a saved showcase's design with a given list of products.
	 *
	 * Used by store templates (Shop Layouts) to show the products of the main
	 * WooCommerce query, or the cart's cross-sells, in a saved layout. The
	 * showcase's own query, pagination, AJAX loading and filters are turned
	 * off: the surrounding WooCommerce page handles ordering and pagination.
	 *
	 * @param string       $showcase_id Saved showcase ID.
	 * @param WC_Product[] $products    Products to render.
	 * @param array        $overrides   Extra shortcode attributes.
	 * @return string HTML output.
	 */
	public function render_showcase_with_products( $showcase_id, $products, $overrides = array() ) {
		$products = array_values(array_filter((array) $products, function ( $product ) {
			return $product instanceof WC_Product;
		}));

		$atts = array_merge(
			(array) $overrides,
			array(
				'id'                => (string) $showcase_id,
				'limit'             => (string) max(1, count($products)),
				'enable_pagination' => 'no',
				'enable_filters'    => 'no',
				'enable_ajax'       => 'no',
			)
		);

		/**
		 * Filter the shortcode attributes used when a showcase renders inside a store template.
		 *
		 * @param array        $atts        Shortcode attributes.
		 * @param string       $showcase_id Showcase ID.
		 * @param WC_Product[] $products    Products being rendered.
		 */
		$atts = apply_filters('proddisp_store_showcase_overrides', $atts, $showcase_id, $products);

		$this->products_override = $products;
		try {
			$output = $this->render_shortcode($atts);
		} finally {
			$this->products_override = null;
		}

		return $output;
	}

	/**
	 * Render a layout type + style (with its preset design) for a given list of products.
	 *
	 * Used by store templates (Shop Layouts): the shop page's products, or the
	 * cart's cross-sells, in any layout style without a saved showcase. The
	 * layout's own query, pagination, AJAX loading and filters are turned off:
	 * the surrounding WooCommerce page handles ordering and pagination.
	 *
	 * @param string       $layout_type Layout type, e.g. "grid".
	 * @param string       $layout_mode Layout style, e.g. "basic-grid-7".
	 * @param WC_Product[] $products    Products to render.
	 * @param array        $overrides   Extra settings (e.g. columns), saved-showcase format.
	 * @return string HTML output.
	 */
	public function render_layout_with_products( $layout_type, $layout_mode, $products, $overrides = array() ) {
		$products = array_values(array_filter((array) $products, function ( $product ) {
			return $product instanceof WC_Product;
		}));
		if ( empty($products) ) {
			return '';
		}

		$settings = array_merge(
			self::get_layout_preset_settings( (string) $layout_mode),
			(array) $overrides,
			array(
				'layout'               => (string) $layout_type,
				'proddisp_layout_mode' => (string) $layout_mode,
				'limit'                => (string) count($products),
				'enable_pagination'    => 'no',
				'enable_filters'       => 'no',
				'enable_ajax'          => 'no',
			)
		);

		$atts = $this->convert_saved_settings_to_atts($settings);

		/**
		 * Filter the shortcode attributes used when a layout renders inside a store template.
		 *
		 * @param array        $atts        Shortcode attributes.
		 * @param string       $layout_type Layout type.
		 * @param string       $layout_mode Layout style.
		 * @param WC_Product[] $products    Products being rendered.
		 */
		$atts = apply_filters('proddisp_store_layout_atts', $atts, $layout_type, $layout_mode, $products);

		$this->products_override = $products;
		try {
			$output = $this->render_shortcode($atts);
		} finally {
			$this->products_override = null;
		}

		return $output;
	}

	/**
	 * Default design of a layout style: global defaults + the style's preset.
	 *
	 * @param string $layout_mode Layout style.
	 * @return array Settings in saved-showcase format.
	 */
	public static function get_layout_preset_settings( $layout_mode ) {
		static $data = null;
		if ( null === $data ) {
			$data = array();
			$file = PRODDISP_PLUGIN_DIR . 'inc/admin/style-presets-defaults.json';
			if ( is_readable($file) ) {
				$decoded = json_decode( (string) file_get_contents($file), true); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file.
				$data    = is_array($decoded) ? $decoded : array();
			}
		}
		$defaults = isset($data['default']) && is_array($data['default']) ? $data['default'] : array();
		$preset   = isset($data['presets'][ $layout_mode ]) && is_array($data['presets'][ $layout_mode ]) ? $data['presets'][ $layout_mode ] : array();
		return array_merge($defaults, $preset);
	}

	/**
	 * Build the showcase HTML and enqueue the assets it needs.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML output.
	 */
	private function render_shortcode_output( $atts ) {
		// Preserve the original attributes
		$original_atts = $atts;
		$original_id = isset($atts['id']) ? $atts['id'] : '';

		// Check if we're using a saved showcase by ID.
		if ( isset($atts['id']) && ! empty($atts['id']) ) {
			$saved_showcases = get_option('proddisp_saved_showcases', array());

			// Check if the showcase ID exists.
			if ( isset($saved_showcases[ $atts['id'] ]) ) {
				// Use the saved showcase settings.
				$saved_settings = $saved_showcases[ $atts['id'] ];

				// Convert saved settings to shortcode attributes format.
				$atts = $this->convert_saved_settings_to_atts($saved_settings);

				// Restore the original ID
				$atts['id'] = $original_id;

				// Apply original attributes as overrides
				foreach ( $original_atts as $key => $value ) {
					if ( $key !== 'id' && ! empty($value) ) {
						$atts[ $key ] = $value;
					}
				}
			} else {
				// Showcase with this ID doesn't exist anymore.
				return '<p>' . sprintf(__('Showcase ID "%s" not found. It may have been deleted.', 'product-display'), esc_html($atts['id'])) . '</p>';
			}
		}

		// `mode` is a short alias of `proddisp_layout_mode` (used by the shortcode generator).
		if ( is_array( $atts ) && ! empty( $atts['mode'] ) && empty( $atts['proddisp_layout_mode'] ) ) {
			$atts['proddisp_layout_mode'] = sanitize_key( $atts['mode'] );
		}

		// Enqueue required assets.
		// Preserve filter_* attributes before shortcode_atts strips them
		$filter_atts = array();
		if ( is_array( $atts ) ) {
			foreach ( $atts as $k => $v ) {
				if ( strpos( $k, 'filter_' ) === 0 ) {
					$filter_atts[ $k ] = $v;
				}
			}
		}

		// Parse attributes with defaults
		$atts = shortcode_atts(array(
			'id'              => '',
			'layout'          => 'grid',
			'proddisp_layout_mode' => 'basic-grid',
			'product_source'  => 'manual',
			'products'        => '',
			'category'        => '',
			'tag'             => '',
			'brand'           => '',
			'attribute'       => '',
			'attribute_terms' => '',
			'limit'           => 8,
			'columns'         => 4,
			'orderby'         => 'date',
			'order'           => 'DESC',
			'image_size'      => 'woocommerce_thumbnail',
			'show_title'      => 'yes',
			'show_price'      => 'yes',
			'show_rating'     => 'yes',
			'show_description' => 'no',
			'excerpt_length'  => 15,
			'show_addtocart'  => 'yes',
			'show_compare'    => 'no',
			'show_quickview'  => 'no',
			'show_wishlist'   => 'no',
			'action_position' => 'hover',
			'addtocart_display_mode' => 'icon_text',
			'addtocart_icon' => '',
			'compare_display_mode' => 'icon_only',
			'compare_icon' => '',
			'quickview_display_mode' => 'icon_only',
			'quickview_icon' => '',
			'wishlist_display_mode' => 'icon_only',
			'wishlist_icon' => '',
			// Container style attributes
			'container_background' => '',
			'container_padding' => '',
			'container_margin' => '',
			// Grid attributes
			'grid_gap' => '',
			'grid_width' => '',
			// Product style attributes
			'product_background' => '',
			'product_content_padding' => '',
			'product_title' => '',
			'product_title_hover_color' => '',
			'title_size' => '',
			'title_weight' => '',
			'description_color' => '',
			'desc_size' => '',
			'price_delete_color' => '',
			'price_color' => '',
			'price_size' => '',
			'price_weight' => '',
			'star_size' => '',
			'star_color' => '',
			'text_align' => '',
			// Border attributes
			'border_radius' => '',
			'border_style' => '',
			'border_width' => '',
			'border_color' => '',
			// Image attributes
			'product_image_width' => '',
			'product_image_height' => '',
			'image_aspect_ratio' => '',
			'image_border_radius' => '',
			// Badge attributes
			'product_badge_background' => '',
			'product_badge_font_color' => '',
			'product_badge_font_size' => '',
			'product_badge_font_weight' => '',
			'product_badge_text_align' => '',
			'product_badge_text_transform' => '',
			'product_badge_border_radius' => '',
			'product_badge_padding' => '',
			'product_badge_margin' => '',
			'product_badge_position' => 'default',
			// Button attributes
			'button_border_radius' => '',
			'button_bg_color' => '',
			'button_text_color' => '',
			'button_hover_bg' => '',
			'button_hover_text_color' => '',
			'button_font_size' => '',
			'button_padding' => '',
			'button_margin' => '',
			'button_border' => '',
			'button_hover_border' => '',
			'button_tooltip_bg' => '',
			'button_tooltip_color' => '',
			'button_animation' => '',
			// Category Tabs layout: tab styles (empty = layout design)
			'tab_bg' => '',
			'tab_text_color' => '',
			'tab_active_bg' => '',
			'tab_active_text' => '',
			'tab_hover_bg' => '',
			'tab_count_bg' => '',
			'tab_count_text' => '',
			'tab_border_radius' => '',
			'tab_font_size' => '',
			'tab_align' => '',
			// Product layout attributes
			'product_width' => '',
			'product_flex' => '',
			'product_content_background' => '',
			'product_content_margin' => '',
			'product_content_direction' => '',
			// Effects attributes
			'box_shadow' => '',
			'image_hover_effect' => '',
			'hover_effect' => '',
			'hover_transition' => '',
			'caption_hover_bg' => '',
			// Hover image swap (PRO)
			'image_hover_swap' => 'no',
			'image_hover_swap_index' => 2,
			'image_hover_swap_effect' => 'style-1',
			// AJAX and filtering options
			'enable_ajax' => 'no',
			'enable_filters' => 'no',
			'enable_pagination' => 'no',
			'pagination_per_page' => 4,
			// Slider specific attributes
			'autoplay' => 'yes',
			'arrows' => 'yes',
			'dots' => 'yes',
			'slide_speed' => 3000,
			// Category Tabs layout behaviour
			'tabs_max' => 0,
			'tabs_per_tab' => 8,
			'tabs_default' => 1,
			'tabs_show_count' => 'yes',
			'tabs_show_all' => 'no',
			'tabs_order' => 'selected',
			// Custom CSS class
			'custom_class' => '',
		), $atts, 'product_display');

		// Restore preserved filter_* attributes
		foreach ( $filter_atts as $k => $v ) {
			$atts[ $k ] = $v;
		}

		// Enqueue required assets
		PRODDISP_Assets::get_instance()->enqueue_frontend_assets();

		// Handle filter layout directly
		if ( 'filter' === $atts['layout'] ) {
			require_once PRODDISP_PLUGIN_DIR . 'inc/layouts/filter/class-proddisp-filter.php';
			wp_enqueue_style( 'proddisp-filter-style', PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-filter-style.min.css', array(), PRODDISP_VERSION );
			wp_enqueue_script( 'proddisp-filter', PRODDISP_PLUGIN_URL . 'assets/build/js/wcps-filter.min.js', array( 'jquery' ), PRODDISP_VERSION, true );
			wp_localize_script( 'proddisp-filter', 'proddisp_filter_params', array(
				'ajax_url'        => admin_url( 'admin-ajax.php' ),
				'nonce'           => wp_create_nonce( 'wcps-nonce' ),
				'currency_symbol' => get_woocommerce_currency_symbol(),
			) );

			$filter_obj = new PRODDISP_Filter( $atts );
			return $filter_obj->render();
		}

		// Conditionally enqueue FontAwesome based on shortcode settings
		PRODDISP_Assets::get_instance()->maybe_enqueue_fontawesome_for_shortcode($atts);

		// Handle URL parameters for non-AJAX filtering
		if ( 'no' === $atts['enable_ajax'] && 'yes' === $atts['enable_filters'] ) {

			// Check for category filter in URL
			if ( isset( $_GET['wcps_category'] ) && ! empty( $_GET['wcps_category'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shortcode URL filter param, no nonce applicable.
				$atts['category'] = sanitize_text_field( wp_unslash( $_GET['wcps_category'] ) );
			}

			// Check for tag filter in URL
			if ( isset( $_GET['wcps_tag'] ) && ! empty( $_GET['wcps_tag'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shortcode URL filter param, no nonce applicable.
				$atts['tag'] = sanitize_text_field( wp_unslash( $_GET['wcps_tag'] ) );
			}

			// Check for brand filter in URL
			if ( isset( $_GET['wcps_brand'] ) && ! empty( $_GET['wcps_brand'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shortcode URL filter param, no nonce applicable.
				$atts['brand'] = sanitize_text_field( wp_unslash( $_GET['wcps_brand'] ) );
			}
		}

		// Handle pagination - check multiple sources for current page
		$current_page = $this->get_current_page();

		if ( 'yes' === $atts['enable_pagination'] ) {
			// Use pagination_per_page for query when pagination is enabled
			$original_limit = $atts['limit'];
			$atts['limit'] = intval($atts['pagination_per_page']);
			$atts['paged'] = $current_page;
		}

		// Get products: either supplied by a store template (main WooCommerce
		// query) or fetched with the showcase's own query.
		if ( is_array($this->products_override) ) {
			$products = $this->products_override;
			$query    = null;
		} else {
			$products_data = $this->get_products($atts);
			$products = $products_data['products'];
			$query = $products_data['query'];
		}

		if ( empty($products) ) {
			return '<p class="wcps-no-products">' . esc_html__('No products found.', 'product-display') . '</p>';
		}

		// Get layout class
		$layout_class = $this->get_layout_class($atts['layout'], $atts['proddisp_layout_mode']);

		if ( ! $layout_class ) {
			return '<p>' . esc_html__( 'Invalid layout type.', 'product-display' ) . '</p>';
		}

		// Get layout instance.
			$layout = new $layout_class($atts);

			// Generate unique ID for this showcase instance.
			$showcase_id = 'wcps-' . ( ! empty($atts['id']) ? $atts['id'] : uniqid() );
			$layout_mode_class = sanitize_html_class($atts['proddisp_layout_mode']);

			// Start output buffering.
			ob_start();

			// Generate CSS variables from attributes.
			$css_variables = $this->generate_css_variables($atts);
			$style_attr = ! empty($css_variables) ? ' style="' . esc_attr($css_variables) . '"' : '';

			// Build container classes.
			$container_classes = array(
				'wcps-container',
				'wcps-layout-' . $layout_mode_class,
				$showcase_id, // e.g. wcps-2 — mirrors the ID as a class for flexible CSS targeting
			);

			// Hover image swap (PRO) classes, e.g. wcps-hs wcps-hs-fx-circle.
			$container_classes = array_merge($container_classes, PRODDISP_Hover_Swap::get_container_classes($atts));

			// Add custom class if provided.
			if ( ! empty($atts['custom_class']) && is_string($atts['custom_class']) ) {
				$custom_classes = explode(' ', $atts['custom_class']);
				foreach ( $custom_classes as $custom_class ) {
					$custom_class = trim($custom_class);
					if ( ! empty($custom_class) ) {
						$container_classes[] = sanitize_html_class($custom_class);
					}
				}
			}

			$container_class_attr = implode(' ', array_filter($container_classes));

			// Add wrapper with unique ID and CSS variables.
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $style_attr is already escaped via esc_attr().
			echo '<div id="' . esc_attr($showcase_id) . '" class="' . esc_attr($container_class_attr) . '"' . $style_attr . '>';

			// Add filters if enabled.
			if ( 'yes' === $atts['enable_filters'] ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output is escaped in render_filters() method.
				echo $this->render_filters($products, $atts);
			}

			// Render the layout.
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output is escaped in layout render() method.
			$hover_swap = PRODDISP_Hover_Swap::start($atts, $products);
			echo $layout->render($products);
			PRODDISP_Hover_Swap::stop($hover_swap);

			// Add pagination if enabled.
			if ( 'yes' === $atts['enable_pagination'] && isset($query) && $query->max_num_pages > 1 ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output is escaped in render_pagination() method.
				echo $this->render_pagination($query, $current_page);
			}

			echo '</div>';

			// Add AJAX script if enabled.
			if ( 'yes' === $atts['enable_ajax'] ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output is escaped in add_ajax_script() method.
				echo $this->add_ajax_script($showcase_id, $atts);
			} else {
				// Add basic pagination script for non-AJAX mode.
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output is escaped in add_basic_pagination_script() method.
				echo $this->add_basic_pagination_script($showcase_id);
			}

			return ob_get_clean();
	}

	/**
	 * Get current page number from various sources.
	 *
	 * @return int Current page number.
	 */
	private function get_current_page() {
		$current_page = 1;

		// Check for custom pagination parameter first (most reliable for shortcodes)
		if ( isset($_GET['wcps_page']) && intval($_GET['wcps_page']) > 0 ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Pagination param in shortcode, no nonce applicable
			$current_page = absint( wp_unslash( $_GET['wcps_page'] ) );
		}
		// Check for page query var (works on static pages)
		elseif ( get_query_var('page') && intval(get_query_var('page')) > 0 ) {
			$current_page = get_query_var('page');
		}
		// Check for paged query var (works on archive pages)
		elseif ( get_query_var('paged') && intval(get_query_var('paged')) > 0 ) {
			$current_page = get_query_var('paged');
		}

		return max(1, intval($current_page));
	}

	/**
	 * Render pagination controls.
	 *
	 * @param WP_Query $query The query object.
	 * @param int      $current_page Current page number.
	 * @return string Pagination HTML.
	 */
	private function render_pagination( $query, $current_page ) {
		if ( $query->max_num_pages <= 1 ) {
			return '';
		}

		// Get current URL without pagination parameters
		global $wp;
		$current_url = home_url($wp->request);

		// Get current query string and remove pagination parameters
		$query_string = isset( $_SERVER['QUERY_STRING'] ) ? sanitize_text_field( wp_unslash( $_SERVER['QUERY_STRING'] ) ) : '';
		parse_str($query_string, $query_params);

		// Remove pagination parameters
		unset($query_params['paged'], $query_params['page'], $query_params['wcps_page']);

		// Rebuild query string
		$clean_query_string = http_build_query($query_params);

		// Build base URL
		$base_url = $current_url;
		if ( ! empty($clean_query_string) ) {
			$base_url .= '?' . $clean_query_string;
		}

		// Determine pagination parameter
		$paged_param = 'wcps_page';

		// Build pagination format
		$separator = empty($clean_query_string) ? '?' : '&';
		$format = $separator . $paged_param . '=%#%';

		$pagination = paginate_links(array(
			'base' => $base_url . '%_%',
			'format' => $format,
			'current' => max(1, $current_page),
			'total' => $query->max_num_pages,
			'prev_text' => '&larr; ' . esc_html__( 'Previous', 'product-display' ),
			'next_text' => esc_html__( 'Next', 'product-display' ) . ' &rarr;',
			'type' => 'list',
			'end_size' => 3,
			'mid_size' => 3,
		));

		if ( $pagination ) {
			return '<div class="wcps-pagination">' . $pagination . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- paginate_links() is a trusted WordPress core function.
		}

		return '';
	}

	/**
	 * Render filter controls.
	 *
	 * @param array $products Array of WooCommerce product objects.
	 * @param array $atts Shortcode attributes.
	 * @return string Filter HTML.
	 */
	private function render_filters( $products, $atts ) {
		$categories = array();

		// Get all available product categories instead of just from current products
		// This ensures filters work properly with pagination
		$all_categories = get_terms(array(
			'taxonomy' => 'product_cat',
			'hide_empty' => true,
			'orderby' => 'name',
			'order' => 'ASC',
		));

		if ( ! is_wp_error($all_categories) && ! empty($all_categories) ) {
			foreach ( $all_categories as $category ) {
				$categories[ $category->slug ] = $category->name;
			}
		}

		// Fallback: if no categories found via get_terms, collect from current products
		if ( empty($categories) ) {
			foreach ( $products as $product ) {
				$product_categories = wp_get_post_terms($product->get_id(), 'product_cat');
				foreach ( $product_categories as $category ) {
					if ( ! isset($categories[ $category->slug ]) ) {
						$categories[ $category->slug ] = $category->name;
					}
				}
			}
		}

		// No categories found
		if ( empty($categories) ) {
			return '';
		}

		// Get current filter from URL (for non-AJAX mode) or from attributes
		$current_filter = '';
		if ( 'no' === $atts['enable_ajax'] && isset( $_GET['wcps_category'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shortcode URL filter param, no nonce applicable.
			$current_filter = sanitize_text_field( wp_unslash( $_GET['wcps_category'] ) );
		} elseif ( ! empty($atts['category']) ) {
			$current_filter = $atts['category'];
		}

		// Build filter navigation
		$output = '<div class="wcps-filters" style="display: flex; flex-wrap: wrap; gap: 10px; justify-content: center; margin-bottom: 20px;">';

		// "All" filter - active if no current filter
		$all_active_class = empty($current_filter) ? 'active' : '';
		$all_style = empty($current_filter) ?
			'padding: 8px 16px; background-color: #4a6cf7; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; transition: all 0.3s ease; text-decoration: none;' :
			'padding: 8px 16px; background-color: #f5f5f5; color: #333333; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; transition: all 0.3s ease; text-decoration: none;';

		$output .= '<a href="#" class="wcps-filter ' . sanitize_html_class( $all_active_class ) . '" data-filter-type="category" data-filter-value="" style="' . esc_attr( $all_style ) . '">' . esc_html__('All', 'product-display') . '</a>';

		foreach ( $categories as $slug => $name ) {
			// Check if this category is currently active
			$is_active = ( $current_filter === $slug );
			$active_class = $is_active ? 'active' : '';
			$style = $is_active ?
				'padding: 8px 16px; background-color: #4a6cf7; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; transition: all 0.3s ease; text-decoration: none;' :
				'padding: 8px 16px; background-color: #f5f5f5; color: #333333; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; transition: all 0.3s ease; text-decoration: none;';

			$output .= '<a href="#" class="wcps-filter ' . sanitize_html_class( $active_class ) . '" data-filter-type="category" data-filter-value="' . esc_attr($slug) . '" style="' . esc_attr( $style ) . '">' . esc_html($name) . '</a>';
		}

		$output .= '</div>';

		return $output;
	}

	/**
	 * Generate CSS variables from shortcode attributes
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string CSS variables as inline style string.
	 */
	private function generate_css_variables( $atts ) {
		$css_vars = array();

		// Map of setting => array( css variable, value type ).
		// Types: color | px | pct | text | int | len (px appended only to bare numbers).
		$map = array(
			// Container.
			'container_background'        => array( '--wcps-container-background', 'color' ),
			'container_padding'           => array( '--wcps-container-padding', 'px' ),
			'container_margin'            => array( '--wcps-container-margin', 'px' ),
			// Grid.
			'columns'                     => array( '--wcps-columns', 'int' ),
			'grid_gap'                    => array( '--wcps-grid-gap', 'px' ),
			'grid_width'                  => array( '--wcps-grid-width', 'pct' ),
			// Product card.
			'product_background'          => array( '--wcps-product-background', 'color' ),
			'product_content_padding'     => array( '--wcps-product-content-padding', 'px' ),
			'product_width'               => array( '--wcps-product-width', 'pct' ),
			'product_content_background'  => array( '--wcps-product-content-background', 'color' ),
			'product_content_margin'      => array( '--wcps-product-content-margin', 'px' ),
			'product_content_direction'   => array( '--wcps-product-content-direction', 'keyword' ),
			// Typography.
			'product_title'               => array( '--wcps-product-title', 'color' ),
			'product_title_hover_color'   => array( '--wcps-product-title-hover-color', 'color' ),
			'title_size'                  => array( '--wcps-title-size', 'px' ),
			'title_weight'                => array( '--wcps-title-weight', 'keyword' ),
			'description_color'           => array( '--wcps-description-color', 'color' ),
			'desc_size'                   => array( '--wcps-desc-size', 'px' ),
			'price_delete_color'          => array( '--wcps-price-delete-font-color', 'color' ),
			'price_color'                 => array( '--wcps-price-font-color', 'color' ),
			'price_size'                  => array( '--wcps-price-font-size', 'px' ),
			'price_weight'                => array( '--wcps-price-font-weight', 'keyword' ),
			// Rating.
			'star_size'                   => array( '--wcps-star-size', 'px' ),
			'star_color'                  => array( '--wcps-star-color', 'color' ),
			// Alignment.
			'text_align'                  => array( '--wcps-text-align', 'keyword' ),
			// Border.
			'border_radius'               => array( '--wcps-border-radius', 'px' ),
			'border_style'                => array( '--wcps-border-style', 'keyword' ),
			'border_width'                => array( '--wcps-border-width', 'px' ),
			'border_color'                => array( '--wcps-border-color', 'color' ),
			// Image.
			'product_image_width'         => array( '--wcps-product-image-width', 'pct' ),
			'product_image_height'        => array( '--wcps-product-image-height', 'px' ),
			'image_aspect_ratio'          => array( '--wcps-image-aspect-ratio', 'text' ),
			'image_border_radius'         => array( '--wcps-image-border-radius', 'px' ),
			// Badge.
			'product_badge_background'    => array( '--wcps-product-badge-background', 'color' ),
			'product_badge_font_color'    => array( '--wcps-product-badge-font-color', 'color' ),
			'product_badge_font_size'     => array( '--wcps-product-badge-font-size', 'px' ),
			'product_badge_font_weight'   => array( '--wcps-product-badge-font-weight', 'keyword' ),
			'product_badge_text_align'    => array( '--wcps-product-badge-text-align', 'keyword' ),
			'product_badge_text_transform' => array( '--wcps-product-badge-text-transform', 'keyword' ),
			'product_badge_border_radius' => array( '--wcps-product-badge-border-radius', 'px' ),
			'product_badge_padding'       => array( '--wcps-product-badge-padding', 'px' ),
			'product_badge_margin'        => array( '--wcps-product-badge-margin', 'px' ),
			// Buttons.
			'button_border_radius'        => array( '--wcps-button-border-radius', 'px' ),
			'button_bg_color'             => array( '--wcps-button-bg-color', 'color' ),
			'button_text_color'           => array( '--wcps-button-text-color', 'color' ),
			'button_hover_bg'             => array( '--wcps-button-hover-bg', 'color' ),
			'button_hover_text_color'     => array( '--wcps-button-hover-text-color', 'color' ),
			'button_tooltip_bg'           => array( '--wcps-button-tooltip-bg', 'color' ),
			'button_tooltip_color'        => array( '--wcps-button-tooltip-color', 'color' ),
			'button_font_size'            => array( '--wcps-button-font-size', 'px' ),
			'button_padding'              => array( '--wcps-button-padding', 'px' ),
			'button_margin'               => array( '--wcps-button-margin', 'px' ),
			'button_animation'            => array( '--wcps-button-animation', 'keyword' ),
			// Category Tabs.
			'tab_bg'                      => array( '--wcps-tab-bg', 'color' ),
			'tab_text_color'              => array( '--wcps-tab-text', 'color' ),
			'tab_active_bg'               => array( '--wcps-tab-active-bg', 'color' ),
			'tab_active_text'             => array( '--wcps-tab-active-text', 'color' ),
			'tab_hover_bg'                => array( '--wcps-tab-hover-bg', 'color' ),
			'tab_count_bg'                => array( '--wcps-tab-count-bg', 'color' ),
			'tab_count_text'              => array( '--wcps-tab-count-text', 'color' ),
			'tab_border_radius'           => array( '--wcps-tab-radius', 'px' ),
			'tab_font_size'               => array( '--wcps-tab-font-size', 'px' ),
			// Effects.
			'image_hover_effect'          => array( '--wcps-image-hover-effect', 'keyword' ),
			'hover_effect'                => array( '--wcps-hover-effect', 'keyword' ),
			'caption_hover_bg'            => array( '--wcps-caption-hover-bg', 'text' ),
			// Action icons.
			'compare_icon'                => array( '--wcps-compare-icon', 'text' ),
			'wishlist_icon'               => array( '--wcps-wishlist-icon', 'text' ),
			'quickview_icon'              => array( '--wcps-quickview-icon', 'text' ),
			'addtocart_icon'              => array( '--wcps-addtocart-icon', 'text' ),
		);

		foreach ( $map as $key => $def ) {
			if ( ! isset($atts[ $key ]) || is_array($atts[ $key ]) ) {
				continue;
			}
			$value = self::format_css_value($atts[ $key ], $def[1]);
			// Stored ratios use "1:1"; CSS aspect-ratio needs "1/1" or it falls back to auto.
			if ( 'image_aspect_ratio' === $key ) {
				$value = str_replace(':', '/', $value);
			}
			if ( '' !== $value ) {
				$css_vars[] = $def[0] . ': ' . $value;
			}
		}

		// Tab alignment: left/center/right -> flex keyword.
		if ( isset($atts['tab_align']) ) {
			$tab_align_map = array( 'left' => 'flex-start', 'center' => 'center', 'right' => 'flex-end' );
			$tab_align = strtolower(trim((string) $atts['tab_align']));
			if ( isset($tab_align_map[ $tab_align ]) ) {
				$css_vars[] = '--wcps-tab-align: ' . $tab_align_map[ $tab_align ];
			}
		}

		// Flex direction is exposed under two names.
		if ( isset($atts['product_flex']) ) {
			$flex = self::format_css_value($atts['product_flex'], 'keyword');
			if ( '' !== $flex ) {
				$css_vars[] = '--wcps-product-flex: ' . $flex;
				$css_vars[] = '--wcps-product-flex-direction: ' . $flex;
			}
		}

		// Hover transition (seconds).
		if ( isset($atts['hover_transition']) && is_numeric($atts['hover_transition']) ) {
			$css_vars[] = '--wcps-hover-transition: ' . floatval($atts['hover_transition']) . 's';
		}

		// Button borders: the UI stores a color; presets store a full shorthand.
		foreach ( array( 'button_border' => '--wcps-button-border', 'button_hover_border' => '--wcps-button-hover-border' ) as $key => $var ) {
			if ( isset($atts[ $key ]) ) {
				$border = self::format_border_value($atts[ $key ]);
				if ( '' !== $border ) {
					$css_vars[] = $var . ': ' . $border;
				}
			}
		}

		// Box shadow: presets → real shadow values. "default" keeps the layout's own design.
		$shadow = self::get_box_shadow_value(isset($atts['box_shadow']) ? $atts['box_shadow'] : '');
		if ( '' !== $shadow ) {
			$css_vars[] = '--wcps-box-shadow: ' . $shadow;
		}

		// Badge position. "default" keeps the layout's own placement.
		foreach ( self::get_badge_position_vars(isset($atts['product_badge_position']) ? $atts['product_badge_position'] : '') as $var => $value ) {
			$css_vars[] = $var . ': ' . $value;
		}

		return ! empty($css_vars) ? implode('; ', $css_vars) : '';
	}

	/**
	 * Normalise a style value for use inside a CSS custom property.
	 *
	 * Returns '' when the value is empty or unsafe, so no variable is emitted
	 * and the layout's own design fallback applies. Zero is a valid value.
	 *
	 * @param mixed  $value Raw value.
	 * @param string $type  color | px | pct | int | keyword | text.
	 * @return string
	 */
	public static function format_css_value( $value, $type ) {
		if ( is_bool($value) || is_array($value) || null === $value ) {
			return '';
		}
		$value = trim((string) $value);
		if ( '' === $value ) {
			return '';
		}

		switch ( $type ) {
			case 'color':
				return self::sanitize_css_color($value);

			case 'px':
			case 'pct':
				$unit = ( 'pct' === $type ) ? '%' : 'px';
				if ( is_numeric($value) ) {
					return ( 0.0 === (float) $value ) ? '0' : ( $value + 0 ) . $unit;
				}
				// Already has units / multiple values (e.g. "8px 12px", "auto", "100%").
				// Bare numbers inside a multi-value entry ("8px 12") get the unit too.
				if ( preg_match('/^[0-9a-z.%\s\-]+$/i', $value) ) {
					$parts = preg_split('/\s+/', $value);
					foreach ( $parts as $i => $part ) {
						if ( is_numeric($part) && 0.0 !== (float) $part ) {
							$parts[ $i ] = ( $part + 0 ) . $unit;
						}
					}
					return implode(' ', $parts);
				}
				return '';

			case 'int':
				return is_numeric($value) ? (string) intval($value) : '';

			case 'keyword':
				return preg_match('/^[a-z0-9\-]+$/i', $value) ? $value : '';

			case 'text':
			default:
				$value = sanitize_text_field($value);
				// Never allow breaking out of the declaration.
				return preg_match('/[;{}<>]/', $value) ? '' : $value;
		}
	}

	/**
	 * Accept hex (3/4/6/8), rgb(a), hsl(a), transparent and named colors.
	 *
	 * @param string $value Color.
	 * @return string Sanitized color or ''.
	 */
	public static function sanitize_css_color( $value ) {
		$value = trim((string) $value);
		if ( preg_match('/^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value) ) {
			return $value;
		}
		if ( preg_match('/^(rgb|rgba|hsl|hsla)\(\s*[0-9.,%\s\/\-]+\)$/i', $value) ) {
			return $value;
		}
		if ( preg_match('/^[a-z]{3,30}$/i', $value) ) {
			return strtolower($value);
		}
		return '';
	}

	/**
	 * Button border value: a bare color becomes "1px solid <color>"; a
	 * shorthand such as "1px solid #ddd" is kept.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function format_border_value( $value ) {
		$value = trim((string) $value);
		if ( '' === $value ) {
			return '';
		}
		$color = self::sanitize_css_color($value);
		if ( '' !== $color && 'none' !== $color ) {
			return '1px solid ' . $color;
		}
		if ( 'none' === strtolower($value) ) {
			return 'none';
		}
		if ( preg_match('/^[0-9a-z.#%(),\s\-]+$/i', $value) ) {
			return $value;
		}
		return '';
	}

	/**
	 * Box shadow presets. "default" (and the legacy saved "light") keep the
	 * layout's designed shadow, so no variable is emitted.
	 *
	 * @param string $value Preset key.
	 * @return string
	 */
	public static function get_box_shadow_value( $value ) {
		$presets = array(
			'none'   => 'none',
			'soft'   => '0 2px 10px rgba(15, 23, 42, 0.08)',
			'medium' => '0 8px 24px rgba(15, 23, 42, 0.14)',
			'heavy'  => '0 18px 48px rgba(15, 23, 42, 0.24)',
		);
		$value = strtolower(trim((string) $value));
		return isset($presets[ $value ]) ? $presets[ $value ] : '';
	}

	/**
	 * Badge position → positioning variables used by layouts that show a badge.
	 *
	 * @param string $position default | left | center | right.
	 * @return array<string,string>
	 */
	public static function get_badge_position_vars( $position ) {
		switch ( strtolower(trim((string) $position)) ) {
			case 'left':
				return array(
					'--wcps-badge-left'  => 'var(--wcps-product-badge-margin, 10px)',
					'--wcps-badge-right' => 'auto',
					'--wcps-badge-shift' => '0 0',
				);
			case 'center':
				return array(
					'--wcps-badge-left'  => '50%',
					'--wcps-badge-right' => 'auto',
					'--wcps-badge-shift' => '-50% 0',
				);
			case 'right':
				return array(
					'--wcps-badge-left'  => 'auto',
					'--wcps-badge-right' => 'var(--wcps-product-badge-margin, 10px)',
					'--wcps-badge-shift' => '0 0',
				);
			default:
				return array();
		}
	}

	/**
	 * Get products based on shortcode attributes.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return array Array with products and query info.
	 */
	private function get_products( $atts ) {
		$args = array(
			'post_type'      => 'product',
			'posts_per_page' => intval($atts['limit']),
			'orderby'        => $atts['orderby'],
			'order'          => $atts['order'],
			'post_status'    => 'publish',
		);

		// Add pagination if specified
		if ( isset($atts['paged']) && $atts['paged'] > 1 ) {
			$args['paged'] = intval($atts['paged']);
		}

		// Filter by specific products if provided.
		if ( ! empty($atts['products']) ) {
			$product_ids = array_map('intval', explode(',', $atts['products']));
			if ( ! empty($product_ids) ) {
				$args['post__in'] = $product_ids;
				$args['orderby'] = 'post__in';
			}
		}
		// Filter by category if provided.
		elseif ( ! empty($atts['category']) ) {
			$category_ids = array_map('intval', explode(',', $atts['category']));
			if ( ! empty($category_ids) ) {
				$args['tax_query'] = array(
					array(
						'taxonomy' => 'product_cat',
						'field'    => 'term_id',
						'terms'    => $category_ids,
					),
				);
			}
		}
		// Filter by tag if provided
		elseif ( ! empty($atts['tag']) ) {
			$tag_ids = array_map('intval', explode(',', $atts['tag']));
			if ( ! empty($tag_ids) ) {
				$args['tax_query'] = array(
					array(
						'taxonomy' => 'product_tag',
						'field'    => 'term_id',
						'terms'    => $tag_ids,
					),
				);
			}
		}

		// Execute query
		$query = new WP_Query($args);
		$products = array();

		if ( $query->have_posts() ) {
			while ( $query->have_posts() ) {
				$query->the_post();
				$product = wc_get_product(get_the_ID());
				if ( $product ) {
					$products[] = $product;
				}
			}
			wp_reset_postdata();
		}

		// If no products found and no specific filters applied, get sample products for preview
		if ( empty($products) && empty($atts['products']) && empty($atts['category']) && empty($atts['tag']) ) {
			$sample_args = array(
				'post_type'      => 'product',
				'posts_per_page' => intval($atts['limit']), // Use the current limit (which might be pagination_per_page)
				'orderby'        => 'date', // Use date instead of rand for consistent pagination
				'order'          => 'DESC',
				'post_status'    => 'publish',
			);

			// Add pagination if specified
			if ( isset($atts['paged']) && $atts['paged'] > 1 ) {
				$sample_args['paged'] = intval($atts['paged']);
			}

			$sample_query = new WP_Query($sample_args);
			if ( $sample_query->have_posts() ) {
				while ( $sample_query->have_posts() ) {
					$sample_query->the_post();
					$product = wc_get_product(get_the_ID());
					if ( $product ) {
						$products[] = $product;
					}
				}
				wp_reset_postdata();
				// Use sample query for pagination
				$query = $sample_query;
			}
		}

		return array(
			'products' => $products,
			'query' => $query,
		);
	}

	/**
	 * Get the appropriate layout class based on layout type and mode.
	 *
	 * @param string $layout_type The selected layout type.
	 * @param string $layout_mode The selected layout mode.
	 * @return string|false The class name or false if invalid.
	 */
	private function get_layout_class( $layout_type, $layout_mode = 'basic' ) {
		// Define available modes for each layout type.
		$layout_classes = array(
			'grid' => array(
				'basic-grid'    => 'PRODDISP_Grid',
				'basic-grid-7'  => 'PRODDISP_Grid',
				'basic-grid-8'  => 'PRODDISP_Grid',
				'basic-grid-11' => 'PRODDISP_Grid',
				'basic-grid-2'  => 'PRODDISP_Grid',
				'basic-grid-3'  => 'PRODDISP_Grid',
				'basic-grid-4'  => 'PRODDISP_Grid',
				'basic-grid-5'  => 'PRODDISP_Grid',
				'basic-grid-6'  => 'PRODDISP_Grid',
				'basic-grid-9'  => 'PRODDISP_Grid',
				'basic-grid-10' => 'PRODDISP_Grid',
				'basic-grid-12' => 'PRODDISP_Grid',
				'basic-grid-13' => 'PRODDISP_Grid',
				'basic-grid-14' => 'PRODDISP_Grid',
				'basic-grid-15' => 'PRODDISP_Grid',
				'default'       => 'PRODDISP_Grid',
			),
			'card_grid' => array(
				'card-grid'    => 'PRODDISP_Card',
				'card-grid-2'  => 'PRODDISP_Card',
				'card-grid-3'  => 'PRODDISP_Card',
				'card-grid-4' => 'PRODDISP_Card',
				'card-grid-5' => 'PRODDISP_Card',
				'card-grid-6' => 'PRODDISP_Card',
				'default'      => 'PRODDISP_Card',
			),
			'slider' => array(
				'slider'       => 'PRODDISP_Slider',
				'slider-2'     => 'PRODDISP_Slider',
				'slider-3'     => 'PRODDISP_Slider',
				'slider-4'     => 'PRODDISP_Slider',
				'slider-5'     => 'PRODDISP_Slider',
				'slider-6'     => 'PRODDISP_Slider',
				'slider-7'     => 'PRODDISP_Slider', // Pro: Prism Coverflow.
				'slider-8'     => 'PRODDISP_Slider', // Pro: Card Stack.
				'slider-9'     => 'PRODDISP_Slider', // Pro: Spotlight Hero.
				'slider-10'    => 'PRODDISP_Slider', // Pro: Infinite Marquee.
				'slider-11'    => 'PRODDISP_Slider', // Pro: Expanding Panels.
				'slider-12'    => 'PRODDISP_Slider', // Pro: Tilt & Glare.
				'slider-13'    => 'PRODDISP_Slider', // Pro: Orbit Ring.
				'slider-14'    => 'PRODDISP_Slider', // Pro: Stories Reel.
				'default'      => 'PRODDISP_Slider',
			),
			'masonry_grid' => array(
				'masonry-grid'   => 'PRODDISP_Masonry',
				'masonry-grid-2' => 'PRODDISP_Masonry',
				'masonry-grid-3' => 'PRODDISP_Masonry',
				'masonry-grid-4' => 'PRODDISP_Masonry',
				'masonry-grid-5' => 'PRODDISP_Masonry',
				'default'        => 'PRODDISP_Masonry',
			),
			'gallery' => array(
				'gallery'   => 'PRODDISP_Gallery',
				'gallery-2' => 'PRODDISP_Gallery',
				'gallery-3' => 'PRODDISP_Gallery',
				'gallery-4' => 'PRODDISP_Gallery',
				'gallery-5' => 'PRODDISP_Gallery',
				'default'   => 'PRODDISP_Gallery',
			),
			'flip' => array(
				'flip-layout'   => 'PRODDISP_Flip',
				'flip-layout-2' => 'PRODDISP_Flip',
				'flip-layout-3' => 'PRODDISP_Flip',
				'flip-layout-4' => 'PRODDISP_Flip',
				'flip-layout-5' => 'PRODDISP_Flip',
				'default'       => 'PRODDISP_Flip',
			),
			'table' => array(
				'table'   => 'PRODDISP_Table',
				'table-2' => 'PRODDISP_Table',
				'table-3' => 'PRODDISP_Table',
				'table-4' => 'PRODDISP_Table',
				'table-5' => 'PRODDISP_Table',
				'table-6' => 'PRODDISP_Table',
				'default' => 'PRODDISP_Table',
			),

			'showcase' => array(
				'showcase'         => $this->get_showcase_class(),
				'showcase-2'       => $this->get_showcase_class(),
				'showcase-3'       => $this->get_showcase_class(),
				'showcase-4'       => $this->get_showcase_class(), // Pro: Bento Spotlight.
				'showcase-5'       => $this->get_showcase_class(), // Pro: Product Stage.
				'showcase-6'       => $this->get_showcase_class(), // Pro: Ambient Cinema.
				'default'          => $this->get_showcase_class(),
			),
			'category_tabs' => array(
				'category_tabs'   => 'PRODDISP_Category_Tabs',
				'category_tabs_2' => 'PRODDISP_Category_Tabs',
				'category_tabs_3' => 'PRODDISP_Category_Tabs',
				'default'         => 'PRODDISP_Category_Tabs',
			),
			'list' => array(
				'list-layout'   => 'PRODDISP_List',
				'list-layout-2' => 'PRODDISP_List',
				'list-layout-3' => 'PRODDISP_List',
				'default'       => 'PRODDISP_List',
			),
			'cta' => array(
				'cta-layout'   => 'PRODDISP_CTA',
				'cta-layout-2' => 'PRODDISP_CTA',
				'cta-layout-3' => 'PRODDISP_CTA',
				'cta-layout-4' => 'PRODDISP_CTA',
				'cta-layout-5' => 'PRODDISP_CTA',
				'cta-layout-6' => 'PRODDISP_CTA',
				'default'      => 'PRODDISP_CTA',
			),
			'reveal_list' => array(
				'reveal-list'   => 'PRODDISP_Reveal',
				'reveal-list-2' => 'PRODDISP_Reveal',
				'reveal-list-3' => 'PRODDISP_Reveal',
				'default'       => 'PRODDISP_Reveal',
			),
			'scroll_story' => array(
				'scroll-story'   => 'PRODDISP_Story',
				'scroll-story-2' => 'PRODDISP_Story',
				'scroll-story-3' => 'PRODDISP_Story',
				'default'        => 'PRODDISP_Story',
			),
			'caption' => array(
				'blinds-vertical'        => 'PRODDISP_Caption',
				'blocks-zoom-top-left'   => 'PRODDISP_Caption',
				// Pro
				'book-open-horizontal'   => 'PRODDISP_Caption',
				'border-reveal-top-left' => 'PRODDISP_Caption',
				'bounce-out-right'       => 'PRODDISP_Caption',
				'circle-top-left'        => 'PRODDISP_Caption',
				'cube-left'              => 'PRODDISP_Caption',
				'swiper-slide'           => 'PRODDISP_Caption',
				'liquid-morph'           => 'PRODDISP_Caption',
				'neon-glow'              => 'PRODDISP_Caption',
				'origami-fold'           => 'PRODDISP_Caption',
				'particle-burst'         => 'PRODDISP_Caption',
				'hologram'               => 'PRODDISP_Caption',
				'glass-shatter'          => 'PRODDISP_Caption',
				'magnetic-pull'          => 'PRODDISP_Caption',
				'quantum-tunnel'         => 'PRODDISP_Caption',
				'fire-ignition'          => 'PRODDISP_Caption',
				'matrix-rain'            => 'PRODDISP_Caption',
				'default'                => 'PRODDISP_Caption',
			),
			'filter' => array(
				'vertical-filter'   => 'PRODDISP_Filter',
				'horizontal-filter' => 'PRODDISP_Filter',
				'accordion-filter'  => 'PRODDISP_Filter',
				'offcanvas-filter'  => 'PRODDISP_Filter',
				'default'           => 'PRODDISP_Filter',
			),
		);

		// Check if the layout type exists.
		if ( ! isset($layout_classes[ $layout_type ]) ) {
			return false;
		}

		// Extract mode from layout_mode.
		$mode = $layout_mode;

		// Check if the specific mode exists for this layout type.
		if ( isset($layout_classes[ $layout_type ][ $mode ]) ) {
			return $layout_classes[ $layout_type ][ $mode ];
		}

		// If the specific mode doesn't exist, return the default for this layout type.
		return $layout_classes[ $layout_type ]['default'];
	}

	/**
	 * Convert saved settings to shortcode attributes format.
	 *
	 * @param array $settings Saved showcase settings.
	 * @return array Formatted shortcode attributes.
	 */
	private function convert_saved_settings_to_atts( $settings ) {
		$atts = array();

		// Map the form fields to shortcode attributes.
		$mapping = array(
			'layout' => 'layout',
			'proddisp_layout_mode' => 'proddisp_layout_mode',
			'product_source' => 'product_source',
			'limit' => 'limit',
			'columns' => 'columns',
			'orderby' => 'orderby',
			'order' => 'order',
			'show_compare' => 'show_compare',
			'compare_display_mode' => 'compare_display_mode',
			'compare_icon' => 'compare_icon',
			'show_wishlist' => 'show_wishlist',
			'wishlist_display_mode' => 'wishlist_display_mode',
			'wishlist_icon' => 'wishlist_icon',
			'show_quickview' => 'show_quickview',
			'quickview_display_mode' => 'quickview_display_mode',
			'quickview_icon' => 'quickview_icon',
			'show_addtocart' => 'show_addtocart',
			'addtocart_display_mode' => 'addtocart_display_mode',
			'addtocart_icon' => 'addtocart_icon',
			'action_position' => 'action_position',
			'image_size' => 'image_size',
			'show_title' => 'show_title',
			'show_price' => 'show_price',
			'show_rating' => 'show_rating',
			'show_description' => 'show_description',
			'excerpt_length' => 'excerpt_length',
			'autoplay' => 'autoplay',
			'arrows' => 'arrows',
			'dots' => 'dots',
			'slide_speed' => 'slide_speed',
			// Category Tabs behaviour
			'tabs_max' => 'tabs_max',
			'tabs_per_tab' => 'tabs_per_tab',
			'tabs_default' => 'tabs_default',
			'tabs_show_count' => 'tabs_show_count',
			'tabs_show_all' => 'tabs_show_all',
			'tabs_order' => 'tabs_order',
			// AJAX and pagination settings
			'enable_ajax' => 'enable_ajax',
			'enable_filters' => 'enable_filters',
			'enable_pagination' => 'enable_pagination',
			'pagination_per_page' => 'pagination_per_page',
			// Container style attributes
			'container_background' => 'container_background',
			'container_padding' => 'container_padding',
			'container_margin' => 'container_margin',
			// Grid attributes
			'grid_gap' => 'grid_gap',
			'grid_width' => 'grid_width',
			// Product style attributes
			'product_background' => 'product_background',
			'product_content_padding' => 'product_content_padding',
			'product_title' => 'product_title',
			'product_title_hover_color' => 'product_title_hover_color',
			'title_size' => 'title_size',
			'title_weight' => 'title_weight',
			'description_color' => 'description_color',
			'desc_size' => 'desc_size',
			'price_delete_color' => 'price_delete_color',
			'price_color' => 'price_color',
			'price_size' => 'price_size',
			'price_weight' => 'price_weight',
			'star_size' => 'star_size',
			'star_color' => 'star_color',
			'text_align' => 'text_align',
			// Border attributes
			'border_radius' => 'border_radius',
			'border_style' => 'border_style',
			'border_width' => 'border_width',
			'border_color' => 'border_color',
			// Image attributes
			'product_image_width' => 'product_image_width',
			'product_image_height' => 'product_image_height',
			'image_aspect_ratio' => 'image_aspect_ratio',
			'image_border_radius' => 'image_border_radius',
			// Badge attributes
			'product_badge_background' => 'product_badge_background',
			'product_badge_font_color' => 'product_badge_font_color',
			'product_badge_font_size' => 'product_badge_font_size',
			'product_badge_font_weight' => 'product_badge_font_weight',
			'product_badge_text_align' => 'product_badge_text_align',
			'product_badge_text_transform' => 'product_badge_text_transform',
			'product_badge_border_radius' => 'product_badge_border_radius',
			'product_badge_padding' => 'product_badge_padding',
			'product_badge_margin' => 'product_badge_margin',
			'product_badge_position' => 'product_badge_position',
			// Button attributes
			'button_border_radius' => 'button_border_radius',
			'button_bg_color' => 'button_bg_color',
			'button_text_color' => 'button_text_color',
			'button_hover_bg' => 'button_hover_bg',
			'button_hover_text_color' => 'button_hover_text_color',
			'button_font_size' => 'button_font_size',
			'button_padding' => 'button_padding',
			'button_margin' => 'button_margin',
			'button_border' => 'button_border',
			'button_hover_border' => 'button_hover_border',
			'button_tooltip_bg' => 'button_tooltip_bg',
			'button_tooltip_color' => 'button_tooltip_color',
			'button_animation' => 'button_animation',
			// Category Tabs styles
			'tab_bg' => 'tab_bg',
			'tab_text_color' => 'tab_text_color',
			'tab_active_bg' => 'tab_active_bg',
			'tab_active_text' => 'tab_active_text',
			'tab_hover_bg' => 'tab_hover_bg',
			'tab_count_bg' => 'tab_count_bg',
			'tab_count_text' => 'tab_count_text',
			'tab_border_radius' => 'tab_border_radius',
			'tab_font_size' => 'tab_font_size',
			'tab_align' => 'tab_align',
			// Product layout attributes
			'product_width' => 'product_width',
			'product_flex' => 'product_flex',
			'product_content_background' => 'product_content_background',
			'product_content_margin' => 'product_content_margin',
			'product_content_direction' => 'product_content_direction',
			// Effects attributes
			'box_shadow' => 'box_shadow',
			'image_hover_effect' => 'image_hover_effect',
			'hover_effect' => 'hover_effect',
			'hover_transition' => 'hover_transition',
			'caption_hover_bg' => 'caption_hover_bg',
			// Hover image swap (PRO)
			'image_hover_swap' => 'image_hover_swap',
			'image_hover_swap_index' => 'image_hover_swap_index',
			'image_hover_swap_effect' => 'image_hover_swap_effect',
			// Custom CSS class
			'custom_class' => 'custom_class',
		);

		foreach ( $mapping as $form_field => $att_name ) {
			if ( isset($settings[ $form_field ]) ) {
				$atts[ $att_name ] = $settings[ $form_field ];
			}
		}

		// Preserve all filter_* settings
		foreach ( $settings as $k => $v ) {
			if ( strpos( $k, 'filter_' ) === 0 ) {
				$atts[ $k ] = $v;
			}
		}

		// Get the product_source to determine which fields to prioritize
		$product_source = isset($settings['product_source']) ? $settings['product_source'] : 'specific';

		// Handle array fields based on product_source priority

		// Handle specific products
		if ( isset($settings['products']) && is_array($settings['products']) && ! empty($settings['products']) ) {
			$atts['products'] = implode(',', $settings['products']);
		}

		// Handle categories
		if ( isset($settings['category']) && is_array($settings['category']) && ! empty($settings['category']) ) {
			$atts['category'] = implode(',', $settings['category']);
		}

		// Handle tags
		if ( isset($settings['tag']) && is_array($settings['tag']) && ! empty($settings['tag']) ) {
			$atts['tag'] = implode(',', $settings['tag']);
		}

		// Handle brands
		if ( isset($settings['brand']) && is_array($settings['brand']) && ! empty($settings['brand']) ) {
			$atts['brand'] = implode(',', $settings['brand']);
		}

		// Handle attribute taxonomy
		if ( isset($settings['attribute']) && ! empty($settings['attribute']) ) {
			$atts['attribute'] = $settings['attribute'];
		}

		// Handle attribute terms
		if ( isset($settings['attribute_terms']) && is_array($settings['attribute_terms']) && ! empty($settings['attribute_terms']) ) {
			$atts['attribute_terms'] = implode(',', $settings['attribute_terms']);
		}

		// Clear conflicting fields based on product_source to prevent conflicts
		switch ( $product_source ) {
			case 'specific':
				// When specific selection, only keep products, clear taxonomy fields
				if ( ! empty($atts['products']) ) {
					unset($atts['category']);
					unset($atts['tag']);
					unset($atts['brand']);
					unset($atts['attribute']);
					unset($atts['attribute_terms']);
				}
				break;

			case 'category':
				// When category selection, only keep category, clear others
				if ( ! empty($atts['category']) ) {
					unset($atts['products']);
					unset($atts['tag']);
					unset($atts['brand']);
					unset($atts['attribute']);
					unset($atts['attribute_terms']);
				}
				break;

			case 'tag':
				// When tag selection, only keep tag, clear others
				if ( ! empty($atts['tag']) ) {
					unset($atts['products']);
					unset($atts['category']);
					unset($atts['brand']);
					unset($atts['attribute']);
					unset($atts['attribute_terms']);
				}
				break;

			case 'brand':
				// When brand selection, only keep brand, clear others
				if ( ! empty($atts['brand']) ) {
					unset($atts['products']);
					unset($atts['category']);
					unset($atts['tag']);
					unset($atts['attribute']);
					unset($atts['attribute_terms']);
				}
				break;

			case 'attribute':
				// When attribute selection, only keep attribute fields, clear others
				if ( ! empty($atts['attribute']) ) {
					unset($atts['products']);
					unset($atts['category']);
					unset($atts['tag']);
					unset($atts['brand']);
				}
				break;
		}

		return $atts;
	}

	/**
	 * Get the appropriate showcase class name based on PRO availability
	 *
	 * @return string The showcase class name to use
	 */
	private function get_showcase_class() {
		return PRODDISP_Loader::is_pro_active() ? 'PRODDISP_PRO_Showcase' : 'PRODDISP_Showcase';
	}

	/**
	 * AJAX handler for loading products with pagination and filtering.
	 */
	public function ajax_load_products() {
		// Verify nonce.
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wcps-nonce' ) ) {
			wp_send_json_error([
				'message' => esc_html__( 'Invalid action', 'product-display' ),
			]);
		}

		// Get settings from request.
		$settings = isset($_POST['settings']) ? array_map('sanitize_text_field', wp_unslash($_POST['settings'])) : array();

		// Sanitize settings.
		$sanitized_settings = array();
		foreach ( $settings as $key => $value ) {
			if ( is_array($value) ) {
				$sanitized_settings[ $key ] = array_map('sanitize_text_field', $value);
			} else {
				$sanitized_settings[ $key ] = sanitize_text_field($value);
			}
		}

		// Prepare query args.
		$posts_per_page = isset($sanitized_settings['pagination_per_page']) ? absint($sanitized_settings['pagination_per_page']) :
						 ( isset($sanitized_settings['limit']) ? absint($sanitized_settings['limit']) : 10 );

		$args = array(
			'post_type'      => 'product',
			'posts_per_page' => $posts_per_page,
			'paged'          => isset($sanitized_settings['paged']) ? absint($sanitized_settings['paged']) : 1,
			'post_status'    => 'publish',
		);

		// Handle orderby.
		if ( isset($sanitized_settings['orderby']) ) {
			if ( $sanitized_settings['orderby'] === 'price' ) {
				$args['meta_key'] = '_price';
				$args['orderby'] = 'meta_value_num';
				$args['order'] = 'ASC';
			} else if ( $sanitized_settings['orderby'] === 'price-desc' ) {
				$args['meta_key'] = '_price';
				$args['orderby'] = 'meta_value_num';
				$args['order'] = 'DESC';
			} else if ( $sanitized_settings['orderby'] === 'rating' ) {
				$args['meta_key'] = '_wc_average_rating';
				$args['orderby'] = 'meta_value_num';
				$args['order'] = 'DESC';
			} else if ( $sanitized_settings['orderby'] === 'popularity' ) {
				$args['meta_key'] = 'total_sales';
				$args['orderby'] = 'meta_value_num';
				$args['order'] = 'DESC';
			} else {
				$args['orderby'] = $sanitized_settings['orderby'];
				$args['order'] = isset($sanitized_settings['order']) ? $sanitized_settings['order'] : 'DESC';
			}
		}

		// Initialize tax_query array
		$tax_query = array();

		// Handle products.
		if ( ! empty($sanitized_settings['products']) ) {
			$product_ids = array();

			if ( is_array($sanitized_settings['products']) ) {
				$product_ids = array_map('intval', $sanitized_settings['products']);
			} else {
				$product_ids = array_map('intval', explode(',', $sanitized_settings['products']));
			}

			if ( ! empty($product_ids) ) {
				$args['post__in'] = $product_ids;
			}
		}

		// Handle category filtering - FIXED
		if ( ! empty($sanitized_settings['category']) ) {
			$category_terms = array();

			if ( is_array($sanitized_settings['category']) ) {
				$category_terms = $sanitized_settings['category'];
			} else {
				$category_terms = explode(',', $sanitized_settings['category']);
			}

			// Filter out empty values
			$category_terms = array_filter($category_terms);

			if ( ! empty($category_terms) ) {
				// Check if we have numeric IDs or slugs
				$first_term = reset($category_terms);
				$field = is_numeric($first_term) ? 'term_id' : 'slug';

				// Convert to integers if numeric
				if ( $field === 'term_id' ) {
					$category_terms = array_map('intval', $category_terms);
				}

				$tax_query[] = array(
					'taxonomy' => 'product_cat',
					'field'    => $field,
					'terms'    => $category_terms,
				);
			}
		}

		// Handle tags
		if ( ! empty($sanitized_settings['tag']) ) {
			$tag_ids = array();

			if ( is_array($sanitized_settings['tag']) ) {
				$tag_ids = array_map('intval', $sanitized_settings['tag']);
			} else if ( is_numeric($sanitized_settings['tag']) ) {
				$tag_ids = array( intval($sanitized_settings['tag']) );
			} else {
				$tag_ids = array_map('intval', explode(',', $sanitized_settings['tag']));
			}

			if ( ! empty($tag_ids) ) {
				$tax_query[] = array(
					'taxonomy' => 'product_tag',
					'field'    => 'term_id',
					'terms'    => $tag_ids,
				);
			}
		}

		// Handle brands
		if ( ! empty($sanitized_settings['brand']) ) {
			$brand_ids = array();

			if ( is_array($sanitized_settings['brand']) ) {
				$brand_ids = array_map('intval', $sanitized_settings['brand']);
			} else if ( is_numeric($sanitized_settings['brand']) ) {
				$brand_ids = array( intval($sanitized_settings['brand']) );
			} else {
				$brand_ids = array_map('intval', explode(',', $sanitized_settings['brand']));
			}

			if ( ! empty($brand_ids) ) {
				// Check which brand taxonomy is active
				$brand_taxonomy = taxonomy_exists('product_brand') ? 'product_brand' :
								( taxonomy_exists('pwb-brand') ? 'pwb-brand' :
								( taxonomy_exists('yith_product_brand') ? 'yith_product_brand' : '' ) );

				if ( ! empty($brand_taxonomy) ) {
					$tax_query[] = array(
						'taxonomy' => $brand_taxonomy,
						'field'    => 'term_id',
						'terms'    => $brand_ids,
					);
				}
			}
		}

		// Handle attributes
		if ( ! empty($sanitized_settings['attribute']) && ! empty($sanitized_settings['attribute_terms']) ) {
			$attribute_terms = array();

			if ( is_array($sanitized_settings['attribute_terms']) ) {
				$attribute_terms = array_map('intval', $sanitized_settings['attribute_terms']);
			} else if ( is_numeric($sanitized_settings['attribute_terms']) ) {
				$attribute_terms = array( intval($sanitized_settings['attribute_terms']) );
			} else {
				$attribute_terms = array_map('intval', explode(',', $sanitized_settings['attribute_terms']));
			}

			if ( ! empty($attribute_terms) ) {
				$tax_query[] = array(
					'taxonomy' => $sanitized_settings['attribute'],
					'field'    => 'term_id',
					'terms'    => $attribute_terms,
				);
			}
		}

		// Add tax_query to args if we have any
		if ( ! empty($tax_query) ) {
			$args['tax_query'] = $tax_query;

			// If we have multiple taxonomies, set the relation
			if ( count($tax_query) > 1 ) {
				$args['tax_query']['relation'] = 'AND';
			}
		}

		// Execute query
		$query = new WP_Query($args);
		$products = array();

		if ( $query->have_posts() ) {
			while ( $query->have_posts() ) {
				$query->the_post();
				$product = wc_get_product(get_the_ID());
				if ( $product ) {
					$products[] = $product;
				}
			}
			wp_reset_postdata();
		}

		// Allow empty results for filtering - don't error out
		// if ( empty($products) ) {
		// wp_send_json_error([
		// 'message' => __( 'No products found', 'product-display' ),
		// ]);
		// }

		// Get layout class
		$layout_class = $this->get_layout_class($sanitized_settings['layout'], $sanitized_settings['proddisp_layout_mode']);

		if ( ! $layout_class ) {
			wp_send_json_error([
				'message' => esc_html__( 'Invalid layout type', 'product-display' ),
			]);
		}

		// Get layout instance
		$layout = new $layout_class($sanitized_settings);

		// Generate products HTML
		$hover_swap = PRODDISP_Hover_Swap::start($sanitized_settings, $products);
		$products_html = empty($products) ? '<p class="wcps-no-products">' . esc_html__( 'No products found.', 'product-display' ) . '</p>' : $layout->render($products);
		PRODDISP_Hover_Swap::stop($hover_swap);

		// Generate pagination HTML
		$pagination_html = '';
		if ( 'yes' === $sanitized_settings['enable_pagination'] && $query->max_num_pages > 1 ) {
			$current_page = isset($sanitized_settings['paged']) ? intval($sanitized_settings['paged']) : 1;
			$pagination_html = $this->render_pagination($query, $current_page);
		}

		// Debug info (only for admins)
		$debug_info = array();
		if ( current_user_can('manage_options') && isset($_GET['debug_wcps']) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin-only debug utility, capability check is sufficient
			$debug_info = array(
				'query_args' => $args,
				'settings' => $sanitized_settings,
				'products_count' => count($products),
				'found_posts' => $query->found_posts,
				'max_pages' => $query->max_num_pages,
			);
		}

		wp_send_json_success([
			'html' => $products_html,
			'pagination' => $pagination_html,
			'found_posts' => $query->found_posts,
			'max_pages' => $query->max_num_pages,
			'debug' => $debug_info,
		]);
	}

	/**
	 * Add AJAX script for pagination and filtering.
	 *
	 * @param string $container_id Container ID.
	 * @param array  $atts Shortcode attributes.
	 * @return string AJAX script HTML.
	 */
	private function add_ajax_script( $container_id, $atts ) {
		ob_start();
		?>
		<script type="text/javascript">
		jQuery(document).ready(function($) {
			var container = $('#<?php echo esc_js($container_id); ?>');
			var settings = <?php echo wp_json_encode($atts); ?>;
			
			// Handle pagination clicks
			<?php if ( 'yes' === $atts['enable_pagination'] ) : ?>
			container.on('click', '.wcps-pagination a', function(e) {
				e.preventDefault();
				var url = $(this).attr('href');
				var page = 1;
				
				// Extract page number from URL - try multiple patterns
				var matches = url.match(/wcps_page=(\d+)/) || url.match(/paged=(\d+)/) || url.match(/page=(\d+)/) || url.match(/page\/(\d+)/);
				if (matches) {
					page = parseInt(matches[1]);
				} else if ($(this).hasClass('next')) {
					page = parseInt(settings.paged || 1) + 1;
				} else if ($(this).hasClass('prev')) {
					page = Math.max(1, parseInt(settings.paged || 1) - 1);
				}
				
				loadProducts(page);
			});
			<?php endif; ?>
			
			// Handle filter clicks
			<?php if ( 'yes' === $atts['enable_filters'] ) : ?>
			container.on('click', '.wcps-filter', function(e) {
				e.preventDefault();
				var filterType = $(this).data('filter-type');
				var filterValue = $(this).data('filter-value');
				
				// Update settings with filter
				if (filterValue === '' || filterValue === 'all') {
					// "All" filter - clear the filter
					delete settings[filterType];
				} else {
					settings[filterType] = filterValue;
				}
				
				// Update active filter
				container.find('.wcps-filter[data-filter-type="' + filterType + '"]').removeClass('active');
				$(this).addClass('active');
				
				// Reset to page 1 when filtering
				loadProducts(1);
			});
			<?php endif; ?>
			
			function loadProducts(page) {
				// Show loading
				container.addClass('wcps-loading');
				
				// Update page in settings
				settings.paged = page;
				
				$.ajax({
					url: proddisp_params.ajax_url,
					type: 'POST',
					data: {
						action: 'proddisp_load_products',
						nonce: proddisp_params.nonce,
						settings: settings
					},
					success: function(response) {
						if (response.success) {
							// Find the products container - try multiple selectors
							var productsContainer = container.find('.wcps-products-container, .wcps-grid-container, .wcps-slider-container, .wcps-products, .products');
							if (productsContainer.length === 0) {
								// If no specific container found, look for the main content area
								productsContainer = container.find('.wcps-container > div:first-child');
							}
							
							if (productsContainer.length > 0) {
								productsContainer.html(response.data.html);
							} else {
								// Fallback: replace entire container content except filters
								var filtersHtml = container.find('.wcps-filters').prop('outerHTML') || '';
								container.html(filtersHtml + response.data.html + (response.data.pagination || ''));
							}
							
							// Update pagination
							if (response.data.pagination) {
								var paginationContainer = container.find('.wcps-pagination');
								if (paginationContainer.length > 0) {
									paginationContainer.replaceWith(response.data.pagination);
								} else {
									// If no pagination container exists, append it
									container.append(response.data.pagination);
								}
							}
							
							// Reinitialize features
							if (typeof PRODDISP_Features !== 'undefined') {
								PRODDISP_Features.init();
							}
							
							// Reinitialize layout specific features
							if (typeof WCPS !== 'undefined') {
								if (settings.layout === 'slider') {
									WCPS.initSliderLayout();
								} else if (settings.layout === 'gallery') {
									WCPS.initGalleryLayout();
								}
							}
						} else {
							console.error('AJAX Error:', response.data.message);
						}
						
						// Remove loading
						container.removeClass('wcps-loading');
					},
					error: function(xhr, status, error) {
						console.error('AJAX Request Failed:', error);
						// Remove loading
						container.removeClass('wcps-loading');
					}
				});
			}
		});
		</script>
		<?php
		return ob_get_clean();
	}

	/**
	 * Add basic pagination script for non-AJAX mode.
	 *
	 * @param string $container_id Container ID.
	 * @return string Basic pagination script HTML.
	 */
	private function add_basic_pagination_script( $container_id ) {
		ob_start();
		?>
		<script type="text/javascript">
		jQuery(document).ready(function($) {
			var container = $('#<?php echo esc_js($container_id); ?>');
			
			// Handle filter clicks for non-AJAX mode
			container.on('click', '.wcps-filter', function(e) {
				e.preventDefault();
				var filterType = $(this).data('filter-type');
				var filterValue = $(this).data('filter-value');
				
				// Build URL with filter parameters
				var url = new URL(window.location.href);
				
				if (filterValue === '' || filterValue === 'all') {
					// "All" filter - remove the filter parameter
					url.searchParams.delete('wcps_' + filterType);
				} else {
					// Set the filter parameter
					url.searchParams.set('wcps_' + filterType, filterValue);
				}
				
				// Remove page parameter when filtering (reset to page 1)
				url.searchParams.delete('wcps_page');
				
				// Redirect to the new URL
				window.location.href = url.toString();
			});
			
			// Smooth scroll to container when pagination is clicked
			container.on('click', '.wcps-pagination a', function() {
				// Small delay to allow page load, then scroll
				setTimeout(function() {
					$('html, body').animate({
						scrollTop: container.offset().top - 100
					}, 500);
				}, 100);
			});
		});
		</script>
		<?php
		return ob_get_clean();
	}
}
