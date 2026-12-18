<?php
/**
 * Universal Filter Engine for Product Display.
 *
 * Handles facet generation, AJAX queries across layouts, and page auto-injection.
 *
 * @package Product_Display
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PRODDISP_Filter_Engine {

	protected static $_instance = null;

	public static function get_instance() {
		if ( is_null( self::$_instance ) ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	public function __construct() {
		// AJAX filtering
		add_action( 'wp_ajax_proddisp_filter_products', array( $this, 'ajax_filter_products' ) );
		add_action( 'wp_ajax_nopriv_proddisp_filter_products', array( $this, 'ajax_filter_products' ) );

		// Auto-injection hooks
		add_action( 'template_redirect', array( $this, 'setup_auto_injections' ), 10 );

		// "Show per page" of a Filter layout on the WooCommerce shop page.
		add_action( 'pre_get_posts', array( $this, 'apply_shop_per_page' ), 10000 );
	}

	/**
	 * Apply the Filter layout's "Show per page" choice (wcps_per_page) to the
	 * main WooCommerce product query. Runs after themes and Shop Layouts.
	 *
	 * @param WP_Query $query Query.
	 */
	public function apply_shop_per_page( $query ) {
		if ( is_admin() || ! ( $query instanceof WP_Query ) || ! $query->is_main_query() || 'product_query' !== $query->get( 'wc_query' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only listing parameter.
		$per_page = isset( $_GET['wcps_per_page'] ) ? absint( $_GET['wcps_per_page'] ) : 0;
		if ( $per_page > 0 ) {
			$query->set( 'posts_per_page', min( 100, $per_page ) );
		}
	}

	/**
	 * Setup auto-injections on shop and specified pages.
	 */
	public function setup_auto_injections() {
		if ( is_admin() ) {
			return;
		}

		$saved_showcases = get_option( 'proddisp_saved_showcases', array() );
		if ( empty( $saved_showcases ) ) {
			return;
		}

		foreach ( $saved_showcases as $showcase_id => $settings ) {
			if ( ( isset( $settings['layout'] ) && $settings['layout'] === 'filter' ) || ( isset( $settings['filter_integration_mode'] ) && $settings['filter_integration_mode'] === 'auto_inject' ) ) {
				$this->register_showcase_injection( $showcase_id, $settings );
			}
		}
	}

	/**
	 * Register injection for a specific filter showcase.
	 */
	private function register_showcase_injection( $showcase_id, $settings ) {
		$pages    = isset( $settings['filter_auto_inject_pages'] ) ? (array) $settings['filter_auto_inject_pages'] : array( 'shop' );
		$position = isset( $settings['filter_auto_inject_position'] ) ? $settings['filter_auto_inject_position'] : 'left_sidebar';

		// Check if current page matches
		$should_inject = false;
		if ( in_array( 'shop', $pages, true ) && ( function_exists( 'is_shop' ) && ( is_shop() || is_product_taxonomy() ) ) ) {
			$should_inject = true;
		} elseif ( is_page() ) {
			$current_page_id = get_the_ID();
			if ( in_array( (string) $current_page_id, $pages, true ) ) {
				$should_inject = true;
			}
		}

		if ( ! $should_inject ) {
			return;
		}

		$hook_map = array(
			'left_sidebar'  => array( 'hook' => 'woocommerce_before_main_content', 'priority' => 15 ),
			'right_sidebar' => array( 'hook' => 'woocommerce_after_main_content', 'priority' => 15 ),
			'top'           => array( 'hook' => 'woocommerce_before_shop_loop', 'priority' => 10 ),
			'bottom'        => array( 'hook' => 'woocommerce_after_shop_loop', 'priority' => 20 ),
			'inside'        => array( 'hook' => 'woocommerce_before_shop_loop', 'priority' => 25 ),
		);

		$config = isset( $hook_map[ $position ] ) ? $hook_map[ $position ] : $hook_map['left_sidebar'];

		/**
		 * Filter where an auto-injected Filter layout is printed.
		 * Return an empty array to skip it (e.g. Shop Layouts already shows it).
		 *
		 * @param array  $config      { hook, priority }.
		 * @param string $showcase_id Filter layout id.
		 * @param string $position    Configured position.
		 * @param array  $settings    Filter layout settings.
		 */
		$config = apply_filters( 'proddisp_filter_injection', $config, $showcase_id, $position, $settings );
		if ( empty( $config['hook'] ) ) {
			return;
		}
		$config['priority'] = isset( $config['priority'] ) ? (int) $config['priority'] : 10;

		// Load this showcase's styles in <head> rather than late in the footer.
		PRODDISP_Assets::get_instance()->preload_showcase( $showcase_id );

		add_action( $config['hook'], function() use ( $showcase_id ) {
			echo do_shortcode( sprintf( '[product_filter id="%s"]', esc_attr( $showcase_id ) ) );
		}, $config['priority'] );
	}

	/**
	 * AJAX endpoint to filter products across target layouts on page.
	 */
	public function ajax_filter_products() {
		check_ajax_referer( 'wcps-nonce', 'nonce' );

		$filter_id        = isset( $_POST['filter_id'] ) ? sanitize_text_field( wp_unslash( $_POST['filter_id'] ) ) : '';
		$target_id        = isset( $_POST['target_id'] ) ? sanitize_text_field( wp_unslash( $_POST['target_id'] ) ) : '';
		$paged            = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;
		$per_page         = isset( $_POST['per_page'] ) ? absint( $_POST['per_page'] ) : 0;
		$orderby          = isset( $_POST['orderby'] ) ? sanitize_text_field( wp_unslash( $_POST['orderby'] ) ) : 'date';
		$order            = isset( $_POST['order'] ) ? sanitize_text_field( wp_unslash( $_POST['order'] ) ) : 'DESC';
		$categories       = isset( $_POST['categories'] ) ? array_map( 'sanitize_text_field', (array) $_POST['categories'] ) : array();
		$price_min        = isset( $_POST['price_min'] ) && $_POST['price_min'] !== '' ? floatval( $_POST['price_min'] ) : null;
		$price_max        = isset( $_POST['price_max'] ) && $_POST['price_max'] !== '' ? floatval( $_POST['price_max'] ) : null;
		$rating           = isset( $_POST['rating'] ) && $_POST['rating'] !== '' ? floatval( $_POST['rating'] ) : null;
		$tags             = isset( $_POST['tags'] ) ? array_map( 'sanitize_text_field', (array) $_POST['tags'] ) : array();
		$brands           = isset( $_POST['brands'] ) ? array_map( 'sanitize_text_field', (array) $_POST['brands'] ) : array();
		$attributes       = isset( $_POST['attributes'] ) ? (array) $_POST['attributes'] : array();

		// Retrieve target showcase settings
		$saved_showcases = get_option( 'proddisp_saved_showcases', array() );
		$target_settings = isset( $saved_showcases[ $target_id ] ) ? $saved_showcases[ $target_id ] : array();

		// Setup WP_Query arguments
		$limit = $per_page > 0 ? $per_page : ( isset( $target_settings['limit'] ) ? absint( $target_settings['limit'] ) : 12 );

		$args = array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'paged'          => $paged,
		);

		// Respect target showcase's specific products if defined
		if ( isset( $target_settings['product_source'] ) && 'specific' === $target_settings['product_source'] && ! empty( $target_settings['products'] ) ) {
			$prod_ids = is_array( $target_settings['products'] ) ? $target_settings['products'] : explode( ',', $target_settings['products'] );
			$args['post__in'] = array_map( 'absint', array_filter( $prod_ids ) );
		}

		// Handle orderby
		if ( $orderby === 'price' || $orderby === 'price_asc' ) {
			$args['meta_key'] = '_price';
			$args['orderby']  = 'meta_value_num';
			$args['order']    = 'ASC';
		} elseif ( $orderby === 'price-desc' || $orderby === 'price_desc' ) {
			$args['meta_key'] = '_price';
			$args['orderby']  = 'meta_value_num';
			$args['order']    = 'DESC';
		} elseif ( $orderby === 'rating' ) {
			$args['meta_key'] = '_wc_average_rating';
			$args['orderby']  = 'meta_value_num';
			$args['order']    = 'DESC';
		} elseif ( $orderby === 'popularity' ) {
			$args['meta_key'] = 'total_sales';
			$args['orderby']  = 'meta_value_num';
			$args['order']    = 'DESC';
		} else {
			$args['orderby'] = $orderby;
			$args['order']   = $order;
		}

		// Tax query construction
		$tax_query = array( 'relation' => 'AND' );

		// Categories
		if ( ! empty( $categories ) ) {
			$first = reset( $categories );
			$field = is_numeric( $first ) ? 'term_id' : 'slug';
			$tax_query[] = array(
				'taxonomy' => 'product_cat',
				'field'    => $field,
				'terms'    => $categories,
				'operator' => 'IN',
			);
		}

		// Tags
		if ( ! empty( $tags ) ) {
			$first = reset( $tags );
			$field = is_numeric( $first ) ? 'term_id' : 'slug';
			$tax_query[] = array(
				'taxonomy' => 'product_tag',
				'field'    => $field,
				'terms'    => $tags,
				'operator' => 'IN',
			);
		}

		// Brands
		if ( ! empty( $brands ) ) {
			$brand_tax = taxonomy_exists( 'product_brand' ) ? 'product_brand' : ( taxonomy_exists( 'pwb-brand' ) ? 'pwb-brand' : '' );
			if ( $brand_tax ) {
				$first = reset( $brands );
				$field = is_numeric( $first ) ? 'term_id' : 'slug';
				$tax_query[] = array(
					'taxonomy' => $brand_tax,
					'field'    => $field,
					'terms'    => $brands,
					'operator' => 'IN',
				);
			}
		}

		// Attributes
		if ( ! empty( $attributes ) && is_array( $attributes ) ) {
			foreach ( $attributes as $tax => $terms ) {
				$tax = sanitize_key( $tax );
				if ( taxonomy_exists( $tax ) && ! empty( $terms ) ) {
					$terms = array_map( 'sanitize_text_field', (array) $terms );
					$first = reset( $terms );
					$field = is_numeric( $first ) ? 'term_id' : 'slug';
					$tax_query[] = array(
						'taxonomy' => $tax,
						'field'    => $field,
						'terms'    => $terms,
						'operator' => 'IN',
					);
				}
			}
		}

		if ( count( $tax_query ) > 1 ) {
			$args['tax_query'] = $tax_query;
		}

		// Meta query construction (Price & Rating)
		$meta_query = array( 'relation' => 'AND' );

		// Price Range Filter
		if ( $price_min !== null || $price_max !== null ) {
			$min = $price_min !== null ? $price_min : 0;
			$max = $price_max !== null ? $price_max : 999999999;
			$meta_query[] = array(
				'key'     => '_price',
				'value'   => array( $min, $max ),
				'compare' => 'BETWEEN',
				'type'    => 'NUMERIC',
			);
		}

		// Rating Filter
		if ( $rating !== null && $rating > 0 ) {
			$meta_query[] = array(
				'key'     => '_wc_average_rating',
				'value'   => $rating,
				'compare' => '>=',
				'type'    => 'DECIMAL',
			);
		}

		if ( count( $meta_query ) > 1 ) {
			$args['meta_query'] = $meta_query;
		}

		// Execute Query
		$query = new WP_Query( $args );
		$products = array();

		if ( $query->have_posts() ) {
			while ( $query->have_posts() ) {
				$query->the_post();
				$prod = wc_get_product( get_the_ID() );
				if ( $prod ) {
					$products[] = $prod;
				}
			}
			wp_reset_postdata();
		}

		// Render target layout HTML
		$layout_type = isset( $target_settings['layout'] ) ? $target_settings['layout'] : 'grid';
		$layout_mode = isset( $target_settings['proddisp_layout_mode'] ) ? $target_settings['proddisp_layout_mode'] : 'basic-grid';

		$shortcode_instance = PRODDISP_Shortcode::get_instance();
		$merged_atts = shortcode_atts( array(
			'id'                      => $target_id,
			'layout'                  => $layout_type,
			'proddisp_layout_mode'    => $layout_mode,
			'show_title'              => $target_settings['show_title'] ?? 'yes',
			'show_price'              => $target_settings['show_price'] ?? 'yes',
			'show_rating'             => $target_settings['show_rating'] ?? 'yes',
			'show_description'        => $target_settings['show_description'] ?? 'no',
			'excerpt_length'          => $target_settings['excerpt_length'] ?? 15,
			'show_addtocart'          => $target_settings['show_addtocart'] ?? 'yes',
			'show_compare'            => $target_settings['show_compare'] ?? 'no',
			'show_quickview'          => $target_settings['show_quickview'] ?? 'no',
			'show_wishlist'           => $target_settings['show_wishlist'] ?? 'no',
			'action_position'         => $target_settings['action_position'] ?? 'hover',
			'addtocart_display_mode'  => $target_settings['addtocart_display_mode'] ?? 'icon_text',
			'addtocart_icon'          => $target_settings['addtocart_icon'] ?? '',
			'compare_display_mode'    => $target_settings['compare_display_mode'] ?? 'icon_only',
			'compare_icon'            => $target_settings['compare_icon'] ?? '',
			'quickview_display_mode'  => $target_settings['quickview_display_mode'] ?? 'icon_only',
			'quickview_icon'          => $target_settings['quickview_icon'] ?? '',
			'wishlist_display_mode'   => $target_settings['wishlist_display_mode'] ?? 'icon_only',
			'wishlist_icon'           => $target_settings['wishlist_icon'] ?? '',
			'columns'                 => $target_settings['columns'] ?? 4,
		), $target_settings );

		$hover_swap = class_exists( 'PRODDISP_Hover_Swap' ) ? PRODDISP_Hover_Swap::start( array_merge( (array) $target_settings, $merged_atts ), $products ) : false;
		ob_start();
		if ( empty( $products ) ) {
			echo '<div class="wcps-no-products"><p>' . esc_html__( 'No products found matching your filter selection.', 'product-display' ) . '</p></div>';
		} else {
			// Find layout class
			$reflection = new ReflectionMethod( $shortcode_instance, 'get_layout_class' );
			$reflection->setAccessible( true );
			$layout_class = $reflection->invoke( $shortcode_instance, $layout_type, $layout_mode );

			if ( $layout_class && class_exists( $layout_class ) ) {
				$layout_obj = new $layout_class( $merged_atts );
				echo $layout_obj->render( $products ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} else {
				// Default grid fallback
				require_once PRODDISP_PLUGIN_DIR . 'inc/layouts/grid/class-proddisp-grid.php';
				$grid = new PRODDISP_Grid( $merged_atts );
				echo $grid->render( $products ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}
		$html = ob_get_clean();
		if ( class_exists( 'PRODDISP_Hover_Swap' ) ) {
			PRODDISP_Hover_Swap::stop( $hover_swap );
		}

		// Pagination HTML
		$total_pages = $query->max_num_pages;
		$pagination_html = '';
		if ( $total_pages > 1 ) {
			$pagination_html = paginate_links( array(
				'base'      => '#',
				'format'    => '?wcps_page=%#%',
				'current'   => max( 1, $paged ),
				'total'     => $total_pages,
				'prev_text' => '&larr; ' . esc_html__( 'Previous', 'product-display' ),
				'next_text' => esc_html__( 'Next', 'product-display' ) . ' &rarr;',
				'type'      => 'list',
			) );
		}

		wp_send_json_success( array(
			'html'            => $html,
			'pagination_html' => $pagination_html,
			'total'           => (int) $query->found_posts,
			'count'           => count( $products ),
			'total_pages'     => $total_pages,
			'current_page'    => $paged,
		) );
	}
}
