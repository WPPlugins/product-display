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

		add_action('wp_ajax_proddisp_load_products', array( $this, 'ajax_load_products' ));
		add_action('wp_ajax_nopriv_proddisp_load_products', array( $this, 'ajax_load_products' ));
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

		// Preserve the original attributes (including Elementor overrides)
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

				// Apply original attributes as overrides (this preserves Elementor overrides)
				foreach ($original_atts as $key => $value) {
					if ($key !== 'id' && !empty($value)) {
						$atts[$key] = $value;
					}
				}

			} else {
				// Showcase with this ID doesn't exist anymore.
				return '<p>' . sprintf(__('Showcase ID "%s" not found. Its maybe deleted.', 'product-display'), esc_html($atts['id'])) . '</p>';
			}
		}

		// Enqueue required assets.
		PRODDISP_Assets::get_instance()->enqueue_frontend_assets();
		PRODDISP_Assets::get_instance()->enqueue_feature_assets();

		// Parse attributes. 
		// Update Save 2
		$atts = shortcode_atts(array(
			'id' 			  => '',
			'layout'          => 'grid',
			'proddisp_layout_mode' => 'basic-grid',
			
			
			'products'        => '',
			'category'        => '',

			'tag'             => '',
			'brand'           => '',
			'attribute'       => '',
			'attribute_terms' => '',

			'product_source'  => 'manual',
			'limit'           => 4,
			'columns'         => 4,
			'orderby'         => 'date',
			'order'           => 'DESC',

			'show_compare'    => 'yes',
			'compare_display_mode'    => 'icon_text',
			'compare_icon'    => 'fa-chart-bar',

			'show_wishlist'   => 'yes',
			'wishlist_display_mode'   => 'icon_text',
			'wishlist_icon'   => 'fa-heart',

			'show_quickview'  => 'yes',
			'quickview_display_mode'  => 'icon_text',
			'quickview_icon'  => 'fa-eye',

			'show_addtocart'  => 'yes',
			'addtocart_display_mode'  => 'icon_text',
			'addtocart_icon'  => 'fa-shopping-cart',

			'action_position' => '',  // hover or below.
			// Layout specific attributes.
			'image_size'      => 'woocommerce_thumbnail',
			'show_title'      => 'yes',
			'show_price'      => 'yes',
			'show_rating'     => 'yes',
			'show_description' => 'no',
			'excerpt_length'  => 20,
			// Slider specific.
			'autoplay'        => 'yes',
			'arrows'          => 'yes',
			'dots'            => 'yes',
			'slide_speed'     => 3000,
			// Design options.
			'product_title'   => '#0170B9',
			'price_delete_color'      => '#333333',
			'border_radius'   => '4',
		

			'description_color' => '',
			'price_color' => '',
			'star_color' => '',
			'border_style' => '',
			'border_width' => '',
			'image_aspect_ratio' => '',
		
			'image_border_radius' => '',
			'title_size' => '',
			'title_weight' => '',
			'price_size' => '',
			'price_weight' => '',
			'desc_size' => '',
			'text_align' => '',
			'button_border_radius' => '',
			'button_bg_color' => '#0170B9',
			'button_text_color' => '',
			'button_hover_bg' => '',
			'button_hover_text_color' => '',

	
			// AJAX and filtering options.
			'enable_ajax'     => 'no',
			'enable_filters'  => 'no',
			'enable_pagination' => 'no',

			// New fields with default values from wcps-styles.scss
			'container_background' => '#ffffff3b',
			'container_padding' => '25px',
			'container_margin' => '0px',
			'grid_gap' => '20px',
			'grid_width' => '100%',
			'product_background' => '#fff',
			'product_content_padding'  => '15',

			'product_image_width' => '100%',
			'product_image_height' => 'auto',
			'product_badge_font_size' => '12px',
			'product_badge_font_weight' => 'normal',
			'product_badge_text_transform' => 'none',
			'product_badge_border_radius' => '20px',
			'product_badge_padding' => '5px',
			'product_badge_background' => 'rgb(54, 182, 217)',
			'product_badge_font_color' => '#ffffff',
			'product_badge_text_align' => 'center',
			'product_badge_margin' => '0',
			

			'button_font_size' => '14px',
			'button_padding' => '10px 20px',
			'button_margin' => '0',
		
			
			'product_title_hover_color' => '#0170B9',
			'star_size' => '14px',

		), $atts, 'product_display');

		// Get products.
		
		$products_data = $this->get_products($atts);
		$products = $products_data['products'];
    	$products_query = $products_data['query'];

		if ( empty($products) ) {
			return '<p>' . __('No products found.', 'product-display') . '</p>';
		}

		$layout_class = $this->get_layout_class($atts['layout'], $atts['proddisp_layout_mode']);

		if ( ! $layout_class ) {
			return '<p>' . __('Invalid layout type.', 'product-display') . '</p>';
		}

		// Get layout instance.
		$layout = new $layout_class($atts);

		// Slider specific assets.
		if ( 'slider' === $atts['layout'] ) {
			PRODDISP_Assets::get_instance()->enqueue_slider_assets();
		}

		// Generate unique ID for this shortcode instance.
		$unique_id = 'proddisp_' . $atts['id'];

		// Add custom inline styles.
		$style_attr = $this->add_inline_styles($atts, $unique_id);

		// Add data-settings attribute for AJAX
		$data_settings = esc_attr(json_encode($atts));

		// Render the layout with layout mode class only from layout mode class.
		$layout_mode_class = sanitize_html_class($atts['proddisp_layout_mode']);

		$container_attrs = array(
			'id' => $unique_id,
			'class' => 'wcps-container wcps-layout-' . $layout_mode_class,
			'data-settings' => $data_settings, // Need for ajax pagination 
		);

		// Convert attributes array to HTML attributes string.
		$container_attr_str = $this->array_to_attributes($container_attrs) . ' ' . $style_attr;

		$output = '<div ' . $container_attr_str . '>';

		// Add filters if enabled.
		if ( 'yes' === $atts['enable_filters'] ) {
			$output .= $this->render_filters($atts);
		}

		// Main content container with products.
		$output .= '<div class="wcps-products-container">';
		$output .= $layout->render($products);
		$output .= '</div>'; // end .wcps-products-container.

		// Add pagination if enabled.
		if ( 'yes' === $atts['enable_pagination'] ) {
			$output .= $this->render_pagination($products_query, $atts);
		}

		$output .= '</div>'; // end .wcps-container.

		// Add script for AJAX if enabled.
		if ( 'yes' === $atts['enable_ajax'] ) {
			$output .= $this->add_ajax_script($unique_id, $atts);
		}

		return $output;
	}

	/**
	 * Convert saved settings array to shortcode attributes format.
	 *
	 * @param array $settings The saved settings.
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

			'show_compare'    => 'show_compare',
			'compare_display_mode'    => 'compare_display_mode',
			'compare_icon'    => 'compare_icon',
			'show_wishlist'   => 'show_wishlist',
			'wishlist_display_mode'   => 'wishlist_display_mode',
			'wishlist_icon'   => 'wishlist_icon',
			'show_quickview'  => 'show_quickview',
			'quickview_display_mode'  => 'quickview_display_mode',
			'quickview_icon'  => 'quickview_icon',
			'show_addtocart'  => 'show_addtocart',
			'addtocart_display_mode'  => 'addtocart_display_mode',
			'addtocart_icon'  => 'addtocart_icon',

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

			'product_title' => 'product_title',
			'price_delete_color' => 'price_delete_color',
			'border_radius' => 'border_radius',
			
			'description_color' => 'description_color',
			'price_color' => 'price_color',
			'star_color' => 'star_color',
			'box_shadow' => 'box_shadow',
			'border_style' => 'border_style',
			'border_width' => 'border_width',
			'image_aspect_ratio' => 'image_aspect_ratio',
		
			'image_border_radius' => 'image_border_radius',
			'title_size' => 'title_size',
			'title_weight' => 'title_weight',
			'price_size' => 'price_size',
			'price_weight' => 'price_weight',
			'desc_size' => 'desc_size',
			'text_align' => 'text_align',
			'button_border_radius' => 'button_border_radius',
			'button_bg_color' => 'button_bg_color',
			'button_text_color' => 'button_text_color',
			'button_hover_bg' => 'button_hover_bg',
			'button_hover_text_color' => 'button_hover_text_color',

			// Add missing AJAX-related settings.
			'enable_ajax' => 'enable_ajax',
			'enable_filters' => 'enable_filters',
			'enable_pagination' => 'enable_pagination',

			// New 
			'container_background' => 'container_background',
			'container_padding' => 'container_padding',
			'container_margin' => 'container_margin',
			'grid_gap' => 'grid_gap',
			'grid_width' => 'grid_width',
			
			'product_background' => 'product_background',
			'product_content_padding' => 'product_content_padding',

			'product_image_width' => 'product_image_width',
			'product_image_height' => 'product_image_height',
			'product_badge_font_size' => 'product_badge_font_size',
			'product_badge_font_weight' => 'product_badge_font_weight',
			'product_badge_text_transform' => 'product_badge_text_transform',
			'product_badge_border_radius' => 'product_badge_border_radius',
			'product_badge_padding' => 'product_badge_padding',
			'product_badge_background' => 'product_badge_background',
			'product_badge_font_color' => 'product_badge_font_color',
			'product_badge_text_align' => 'product_badge_text_align',
			'product_badge_margin' => 'product_badge_margin',
			
			'button_font_size' => 'button_font_size',
			'button_padding' => 'button_padding',
			'button_margin' => 'button_margin',

			'product_title_hover_color' => 'product_title_hover_color',
			'star_size' => 'star_size',


		);

		foreach ( $mapping as $form_field => $att_name ) {
			if ( isset($settings[ $form_field ]) ) {
				$atts[ $att_name ] = $settings[ $form_field ];
			}
		}

		// Get the product_source to determine which fields to prioritize
		$product_source = isset($settings['product_source']) ? $settings['product_source'] : 'manual';

		// Handle array fields based on product_source priority, but keep fallbacks
		
		// Handle specific products
		if ( isset($settings['products']) && is_array($settings['products']) && !empty($settings['products']) ) {
			$atts['products'] = implode(',', $settings['products']);
		} else if ( isset($settings['proddisp_products']) && is_array($settings['proddisp_products']) && !empty($settings['proddisp_products']) ) {
			$atts['products'] = implode(',', $settings['proddisp_products']);
		}

		// Handle categories
		if ( isset($settings['category']) && is_array($settings['category']) && !empty($settings['category']) ) {
			$atts['category'] = implode(',', $settings['category']);
		} else if ( isset($settings['proddisp_category']) && is_array($settings['proddisp_category']) && !empty($settings['proddisp_category']) ) {
			$atts['category'] = implode(',', $settings['proddisp_category']);
		}

		// Handle tags
		if ( isset($settings['tag']) && is_array($settings['tag']) && !empty($settings['tag']) ) {
			$atts['tag'] = implode(',', $settings['tag']);
		} else if ( isset($settings['proddisp_tag']) && is_array($settings['proddisp_tag']) && !empty($settings['proddisp_tag']) ) {
			$atts['tag'] = implode(',', $settings['proddisp_tag']);
		}

		// Handle brands
		if ( isset($settings['brand']) && is_array($settings['brand']) && !empty($settings['brand']) ) {
			$atts['brand'] = implode(',', $settings['brand']);
		} else if ( isset($settings['proddisp_brand']) && is_array($settings['proddisp_brand']) && !empty($settings['proddisp_brand']) ) {
			$atts['brand'] = implode(',', $settings['proddisp_brand']);
		}

		// Handle attribute taxonomy
		if ( isset($settings['attribute']) && !empty($settings['attribute']) ) {
			$atts['attribute'] = $settings['attribute'];
		} else if ( isset($settings['proddisp_attribute']) && !empty($settings['proddisp_attribute']) ) {
			$atts['attribute'] = $settings['proddisp_attribute'];
		}

		// Handle attribute terms
		if ( isset($settings['attribute_terms']) && is_array($settings['attribute_terms']) && !empty($settings['attribute_terms']) ) {
			$atts['attribute_terms'] = implode(',', $settings['attribute_terms']);
		} else if ( isset($settings['proddisp_attribute_terms']) && is_array($settings['proddisp_attribute_terms']) && !empty($settings['proddisp_attribute_terms']) ) {
			$atts['attribute_terms'] = implode(',', $settings['proddisp_attribute_terms']);
		}

		// Now clear conflicting fields based on product_source to prevent conflicts
		switch ( $product_source ) {
			case 'specific': // Changed from 'manual' to 'specific'
				// When specific selection, only keep products, clear taxonomy fields
				if ( !empty($atts['products']) ) {
					unset($atts['category']);
					unset($atts['tag']);
					unset($atts['brand']);
					unset($atts['attribute']);
					unset($atts['attribute_terms']);
				}
				break;
				
			case 'category':
				// When category selection, only keep category, clear others
				if ( !empty($atts['category']) ) {
					unset($atts['products']);
					unset($atts['tag']);
					unset($atts['brand']);
					unset($atts['attribute']);
					unset($atts['attribute_terms']);
				}
				break;
				
			case 'tag':
				// When tag selection, only keep tag, clear others
				if ( !empty($atts['tag']) ) {
					unset($atts['products']);
					unset($atts['category']);
					unset($atts['brand']);
					unset($atts['attribute']);
					unset($atts['attribute_terms']);
				}
				break;
				
			case 'brand':
				// When brand selection, only keep brand, clear others
				if ( !empty($atts['brand']) ) {
					unset($atts['products']);
					unset($atts['category']);
					unset($atts['tag']);
					unset($atts['attribute']);
					unset($atts['attribute_terms']);
				}
				break;
				
			case 'attribute':
				// When attribute selection, only keep attribute fields, clear others
				if ( !empty($atts['attribute']) ) {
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
	 * Get the products to display.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return array WooCommerce product objects.
	 */
	private function get_products( $atts ) {
		// Get current page for pagination
		$current_page = max(1, get_query_var('paged'));
		$posts_per_page = intval($atts['limit']);
		
		$args = array(
			'post_type'      => 'product',
			'posts_per_page' => $posts_per_page,
			'orderby'        => $atts['orderby'],
			'order'          => $atts['order'],
			'post_status'    => 'publish',
			'paged'          => $current_page, // Add pagination support
		);

		// Initialize tax_query array
		$tax_queries = array();

		// Filter by specific products if provided.
		if ( ! empty($atts['products']) ) {
			$product_ids = array();

			// Handle array or string of product IDs.
			if ( is_array($atts['products']) ) {
				$product_ids = array_map('intval', $atts['products']);
			} else {
				$product_ids = array_map('intval', explode(',', $atts['products']));
			}

			if ( ! empty($product_ids) ) {
				// For specific products, we need to handle pagination manually
				$total_products = count($product_ids);
				$offset = ($current_page - 1) * $posts_per_page;
				
				// Slice the product IDs array for current page
				$current_page_ids = array_slice($product_ids, $offset, $posts_per_page);
				
				if (!empty($current_page_ids)) {
					$args['post__in'] = $current_page_ids;
					$args['orderby'] = 'post__in'; // Maintain the order of IDs
					// Remove paged from args since we're handling it manually
					unset($args['paged']);
				} else {
					// No products for this page
					$args['post__in'] = array(0); // This will return no results
					unset($args['paged']);
				}
			}
		}

		// Filter by category if provided.
		if ( ! empty($atts['category']) ) {
			$category_ids = array();

			// Handle array or string of category IDs.
			if ( is_array($atts['category']) ) {
				$category_ids = array_map('intval', $atts['category']);
			} else {
				$category_ids = array_map('intval', explode(',', $atts['category']));
			}

			if ( ! empty($category_ids) ) {
				$tax_queries[] = array(
					'taxonomy' => 'product_cat',
					'field'    => 'term_id',
					'terms'    => $category_ids,
				);
			}
		}

		// Filter by tag if provided
		if ( ! empty($atts['tag']) ) {
			$tag_ids = array();

			// Handle array or string of tag IDs
			if ( is_array($atts['tag']) ) {
				$tag_ids = array_map('intval', $atts['tag']);
			} else {
				$tag_ids = array_map('intval', explode(',', $atts['tag']));
			}

			if ( ! empty($tag_ids) ) {
				$tax_queries[] = array(
					'taxonomy' => 'product_tag',
					'field'    => 'term_id',
					'terms'    => $tag_ids,
				);
			}
		}

		// Filter by brand if provided
		if ( ! empty($atts['brand']) ) {
			$brand_ids = array();

			// Handle array or string of brand IDs
			if ( is_array($atts['brand']) ) {
				$brand_ids = array_map('intval', $atts['brand']);
			} else {
				$brand_ids = array_map('intval', explode(',', $atts['brand']));
			}

			if ( ! empty($brand_ids) ) {
				// Check which brand taxonomy is active
				$brand_taxonomy = taxonomy_exists('product_brand') ? 'product_brand' : 
								(taxonomy_exists('pwb-brand') ? 'pwb-brand' : 
								(taxonomy_exists('yith_product_brand') ? 'yith_product_brand' : ''));
				
				if (!empty($brand_taxonomy)) {
					$tax_queries[] = array(
						'taxonomy' => $brand_taxonomy,
						'field'    => 'term_id',
						'terms'    => $brand_ids,
					);
				}
			}
		}

		// Filter by attribute if provided
		if ( ! empty($atts['attribute']) && ! empty($atts['attribute_terms']) ) {
			$attribute_terms = array();

			// Handle array or string of attribute term IDs
			if ( is_array($atts['attribute_terms']) ) {
				$attribute_terms = array_map('intval', $atts['attribute_terms']);
			} else {
				$attribute_terms = array_map('intval', explode(',', $atts['attribute_terms']));
			}

			if ( ! empty($attribute_terms) ) {
				$tax_queries[] = array(
					'taxonomy' => $atts['attribute'],
					'field'    => 'term_id',
					'terms'    => $attribute_terms,
				);
			}
		}

		// Add tax queries to args if any exist
		if ( ! empty($tax_queries) ) {
			$args['tax_query'] = $tax_queries;
			
			// If multiple tax queries, set relation to AND
			if ( count($tax_queries) > 1 ) {
				$args['tax_query']['relation'] = 'AND';
			}
		}

		// Run the query.
		$products_query = new WP_Query($args);
		
		// If we're using specific products, manually set pagination properties
		if ( ! empty($atts['products']) ) {
			$product_ids = array();
			if ( is_array($atts['products']) ) {
				$product_ids = array_map('intval', $atts['products']);
			} else {
				$product_ids = array_map('intval', explode(',', $atts['products']));
			}
			
			$total_products = count($product_ids);
			$products_query->max_num_pages = ceil($total_products / $posts_per_page);
			$products_query->found_posts = $total_products;
		}

		if ( ! $products_query->have_posts() ) {
			return array(
				'products' => array(),
				'query' => $products_query,
			);
		}

		$products = array();
		while ( $products_query->have_posts() ) {
			$products_query->the_post();
			$products[] = wc_get_product(get_the_ID());
		}

		wp_reset_postdata();

		return array(
			'products' => $products,
			'query' => $products_query,
		);
	}

	
	/**
	 * Get the appropriate layout class based on layout type and mode.
	 *
	 * @param string $layout_type The selected layout type (grid, card_grid, masonry_grid, gallery, slider, etc.).
	 * @param string $layout_mode The selected layout mode.
	 * @return string|false The class name or false if invalid.
	 */
	private function get_layout_class( $layout_type, $layout_mode = 'basic' ) {
		
		// Define available modes for each layout type.
		$layout_classes = array(
			// Layout add 06 
            'grid' => array(
                'basic-grid'   => 'PRODDISP_Grid',
                'basic-grid-2' => 'PRODDISP_Grid',
                'basic-grid-3' => 'PRODDISP_Grid',
                'default'      => 'PRODDISP_Grid'
            ),
			'cta' => array(
				'cta-layout'   => 'PRODDISP_CTA',
				'cta-layout-2' => 'PRODDISP_CTA',
				'cta-layout-3' => 'PRODDISP_CTA',
				'default'      => 'PRODDISP_CTA'
			),
			'list' => array(
				'list-layout'   => 'PRODDISP_List',
				'list-layout-2' => 'PRODDISP_List',
				'list-layout-3' => 'PRODDISP_List',
				'default'      	=> 'PRODDISP_List'
			),
            'card_grid' => array(
                'card-grid'    => 'PRODDISP_Card',
                'card-grid-2'  => 'PRODDISP_Card',
                'card-grid-3'  => 'PRODDISP_Card',
                'default'      => 'PRODDISP_Card'
            ),
            'flip' => array(
                'flip-layout'    => 'PRODDISP_Flip',
                'flip-layout-2'  => 'PRODDISP_Flip',
                'flip-layout-3'  => 'PRODDISP_Flip',
                'flip-layout-4'  => 'PRODDISP_Flip',
                'flip-layout-5'  => 'PRODDISP_Flip',
                'default'      => 'PRODDISP_Flip',
            ),
            'masonry_grid' => array(
                'masonry-grid'   => 'PRODDISP_Masonry',
                'masonry-grid-2' => 'PRODDISP_Masonry',
                'masonry-grid-3' => 'PRODDISP_Masonry',
                'default'        => 'PRODDISP_Masonry'
            ),
            'gallery' => array(
                'gallery'         => 'PRODDISP_Gallery',
                'gallery-2'       => 'PRODDISP_Gallery',
                'gallery-3'       => 'PRODDISP_Gallery',
                'default'         => 'PRODDISP_Gallery'
            ),
            'slider' => array(
                'slider'         => 'PRODDISP_Slider',
                'slider-2'       => 'PRODDISP_Slider',
                'slider-3'       => 'PRODDISP_Slider',
                'default'        => 'PRODDISP_Slider'
            ),
            'table' => array(
                'table'         => 'PRODDISP_Table',
                'table-2'       => 'PRODDISP_Table',
                'table-3'       => 'PRODDISP_Table',
                'default'       => 'PRODDISP_Table'
            ),
			// PRO Showcase
			'showcase' => array(
				'showcase'         => $this->get_showcase_class(),
				'showcase-2'       => $this->get_showcase_class(),
				'showcase-3'       => $this->get_showcase_class(),
				'default'          => $this->get_showcase_class()
			),
			
            'category_tabs' => array(
                'category_tabs'         => 'PRODDISP_Category_Tabs',
                'category_tabs_2'       => 'PRODDISP_Category_Tabs',
                'category_tabs_3'       => 'PRODDISP_Category_Tabs',
                'default'               => 'PRODDISP_Category_Tabs'
            ),
            // CTA layout
            'cta' => array(
                'cta-layout' => 'PRODDISP_CTA',
                'default'    => 'PRODDISP_CTA'
            ),
        );

		// Check if the layout type exists.
		if ( ! isset($layout_classes[ $layout_type ]) ) {
			return false;
		}

		// Extract mode prefix from layout_mode.
		$mode = $layout_mode;

		// Check if the specific mode exists for this layout type.
		if ( isset($layout_classes[ $layout_type ][ $mode ]) ) {
			return $layout_classes[ $layout_type ][ $mode ];
		}

		// If the specific mode doesn't exist, return the default for this layout type.
		return $layout_classes[ $layout_type ]['default'];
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
	 * Add inline styles for the shortcode.
	 *
	 * @param array  $atts Shortcode attributes.
	 * @param string $unique_id Unique ID for this shortcode instance.
	 */
	private function add_inline_styles( $atts, $unique_id ) {
		// Create inline style attribute with CSS variables.
		// Save 4

		/**
		 * -------------------- ::Container Style:: --------------------
		 * Container Color = --wcps-container-background 
		 * Container Padding = --wcps-container-padding 
		 * Container Margin = --wcps-container-margin 
		 * Columns (how many product in horigontal- 2, 3, 4) = --wcps-columns
		 * Grid Gap = --wcps-grid-gap
		 * Grid Width = --wcps-grid-width
		 * 
		 * -------------------- :: Product Style :: --------------------
		 * Product Background = --wcps-product-background
		 * Content Padding (px) = --wcps-product-content-padding
		 * Product Title Color = --wcps-product-title
		 * Title Hover Color = --wcps-product-title-hover-color
		 * Title Font Size (px) = --wcps-title-size
		 * Title Font Weight = --wcps-title-weight
		 * Description Text Color = --wcps-description-color
		 * Description Font Size (px) = --wcps-desc-size
		 * Price Delete Color = --wcps-price-delete-font-color
		 * Price Color (Text)= --wcps-price-font-color
		 * Price Font Size (px) = --wcps-price-font-size
		 * Price Font Weight = --wcps-price-font-weight
		 * Star Size = --wcps-star-size
		 * Rating Star Color = --wcps-star-color
		 * Text Alignment = --wcps-text-align
		 * Border Radius (px) = --wcps-border-radius
		 * Border Style = --wcps-border-style
		 * -------------------- :: Product Image :: --------------------
		 * Product Image Width = --wcps-product-image-width
		 * Product Image Height = --wcps-product-image-height
		 * Image Aspect Ratio = --wcps-image-aspect-ratio
		 * Image Border Radius (px) = --wcps-image-border-radius
		 * -------------------- :: Actions Buttons :: --------------------
		 * Button Border Radius (px) = --wcps-button-border-radius
		 * Button Background Color = --wcps-button-bg-color
		 * Button Text Color = --wcps-button-text-color
		 * Button Hover Background = --wcps-button-hover-bg
		 * Button Hover Text Color = --wcps-button-hover-text-color
		 * Button Font Size = --wcps-button-font-size
		 * Button Padding = --wcps-button-padding
		 * Button Margin =  --wcps-button-margin
		 * -------------------- :: Product Badge :: --------------------
		 * Badge Background = --wcps-product-badge-background
		 * Badge Font Color = --wcps-product-badge-font-color
		 * Badge Font Size = --wcps-product-badge-font-size
		 * Badge Font Weight = --wcps-product-badge-font-weight
		 * Badge Text Align = --wcps-product-badge-text-align
		 * Badge Text Transform = --wcps-product-badge-text-transform
		 * Badge Border Radius = --wcps-product-badge-border-radius
		 * Badge Padding = --wcps-product-badge-padding
		 * Badge Margin = --wcps-product-badge-margin
		 */

	

		$style_attr = "style=\"

		
		--wcps-border-width: {$atts['border_width']};
		
			--wcps-container-background: {$atts['container_background']}; 
			--wcps-container-padding: {$atts['container_padding']}; 
			--wcps-container-margin: {$atts['container_margin']}; 
            --wcps-columns: {$atts['columns']};
            --wcps-grid-gap: {$atts['grid_gap']}px; 
            --wcps-grid-width: {$atts['grid_width']}; 


			--wcps-product-background: {$atts['product_background']}; 
			--wcps-product-content-padding: {$atts['product_content_padding']}px;

			--wcps-product-title: {$atts['product_title']}; 
			--wcps-product-title-hover-color: {$atts['product_title_hover_color']};  
 			--wcps-title-size: {$atts['title_size']}px;  
            --wcps-title-weight: {$atts['title_weight']}; 
			
			--wcps-description-color: {$atts['description_color']};
			--wcps-desc-size: {$atts['desc_size']}px;
			--wcps-price-delete-font-color: {$atts['price_delete_color']};
			--wcps-price-font-color: {$atts['price_color']};
            --wcps-price-font-size: {$atts['price_size']}px;
            --wcps-price-font-weight: {$atts['price_weight']};

			--wcps-star-size: {$atts['star_size']}px;
			--wcps-star-color: {$atts['star_color']};
			--wcps-text-align: {$atts['text_align']};
			--wcps-border-radius: {$atts['border_radius']}px;
            --wcps-border-style: {$atts['border_style']};
		

			--wcps-product-image-width: {$atts['product_image_width']};  
			--wcps-product-image-height: {$atts['product_image_height']};  
			--wcps-image-aspect-ratio: {$atts['image_aspect_ratio']};
			--wcps-image-border-radius: {$atts['image_border_radius']}px;


			--wcps-product-badge-background : {$atts['product_badge_background']};  
			--wcps-product-badge-font-color : {$atts['product_badge_font_color']};  
			--wcps-product-badge-font-size : {$atts['product_badge_font_size']}px;  
			--wcps-product-badge-font-weight : {$atts['product_badge_font_weight']};  
			--wcps-product-badge-text-align: {$atts['product_badge_text_align']};   
			--wcps-product-badge-text-transform : {$atts['product_badge_text_transform']};  
			--wcps-product-badge-border-radius : {$atts['product_badge_border_radius']}px;  
			--wcps-product-badge-padding : {$atts['product_badge_padding']};  
			--wcps-product-badge-margin: {$atts['product_badge_margin']};  
			

			--wcps-button-border-radius: {$atts['button_border_radius']};
            --wcps-button-bg-color: {$atts['button_bg_color']};
            --wcps-button-text-color: {$atts['button_text_color']};
            --wcps-button-hover-bg: {$atts['button_hover_bg']};
            --wcps-button-hover-text-color: {$atts['button_hover_text_color']};
			--wcps-button-font-size: {$atts['button_font_size']}px;  
			--wcps-button-padding: {$atts['button_padding']};  
			--wcps-button-margin: {$atts['button_margin']};  
			
        \"";

		return $style_attr;

		//  Reserved variable 
		/* --quickview-display-mode: {$atts['quickview_display_mode']};
		--wishlist-displaymode: {$atts['wishlist_display_mode']};
		--addtocart-display-mode: {$atts['addtocart_display_mode']};
		--compare-display-mode: {$atts['compare_display_mode']}; */

	}

	/**
	 * Convert array to HTML attributes.
	 *
	 * @param array $attributes Attributes as key-value pairs.
	 * @return string HTML attributes string.
	 */
	private function array_to_attributes( $attributes ) {
		$result = '';
		foreach ( $attributes as $key => $value ) {
			$result .= sprintf(' %s="%s"', esc_attr($key), esc_attr($value));
		}
		return $result;
	}

	/**
	 * Render product filters.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML for filters.
	 */
	private function render_filters( $atts ) {
		$output = '<div class="wcps-filters">';

		// Sorting options.
		$output .= '<div class="wcps-filter-sorting">';
		$output .= '<label for="wcps-orderby">' . esc_html__('Sort by', 'product-display') . '</label>';
		$output .= '<select class="wcps-orderby" name="orderby">';

		$sorting_options = array(
			'menu_order' => __('Default sorting', 'product-display'),
			'popularity' => __('Sort by popularity', 'product-display'),
			'rating' => __('Sort by average rating', 'product-display'),
			'date' => __('Sort by latest', 'product-display'),
			'price' => __('Sort by price: low to high', 'product-display'),
			'price-desc' => __('Sort by price: high to low', 'product-display'),
		);

		foreach ( $sorting_options as $value => $label ) {
			$selected = ( $atts['orderby'] === $value ) ? ' selected="selected"' : '';
			$output .= '<option value="' . esc_attr($value) . '"' . $selected . '>' . esc_html($label) . '</option>';
		}

		$output .= '</select>';
		$output .= '</div>'; // end .wcps-filter-sorting.

		// Category filter (if product_source is category-based)
		if ( $atts['product_source'] === 'category' ) {
			$output .= $this->render_category_filter($atts);
		}
		
		// Tag filter (if product_source is tag-based)
		if ( $atts['product_source'] === 'tag' ) {
			$output .= $this->render_tag_filter($atts);
		}
		
		// Brand filter (if product_source is brand-based)
		if ( $atts['product_source'] === 'brand' ) {
			$output .= $this->render_brand_filter($atts);
		}
		
	// Attribute filter (if product_source is attribute-based)
	if ( $atts['product_source'] === 'attribute' ) {
		$output .= $this->render_attribute_filter($atts);
	}

	$output .= '</div>'; // end .wcps-filters.

	return $output;
	}

	private function render_tag_filter( $atts ) {
		$output = '<div class="wcps-filter-tags">';
		$output .= '<label>' . esc_html__('Filter by tag', 'product-display') . '</label>';

		// Get tags
		$tag_args = array(
			'taxonomy' => 'product_tag',
			'hide_empty' => true,
		);

		// If specific tags are set, only show those
		if ( ! empty($atts['tag']) ) {
			$tag_ids = array();

			if ( is_array($atts['tag']) ) {
				$tag_ids = array_map('intval', $atts['tag']);
			} else {
				$tag_ids = array_map('intval', explode(',', $atts['tag']));
			}

			if ( ! empty($tag_ids) ) {
				$tag_args['include'] = $tag_ids;
			}
		}

		$product_tags = get_terms($tag_args);

		if ( ! empty($product_tags) && ! is_wp_error($product_tags) ) {
			$output .= '<ul class="wcps-tag-list">';
			$output .= '<li><a href="#" data-tag="" class="active">' . esc_html__('All', 'product-display') . '</a></li>';

			foreach ( $product_tags as $tag ) {
				$output .= '<li>';
				$output .= '<a href="#" data-tag="' . esc_attr($tag->term_id) . '">' . esc_html($tag->name) . '</a>';
				$output .= '</li>';
			}

			$output .= '</ul>';
		}

		$output .= '</div>'; // end .wcps-filter-tags.

		return $output;
	}

	private function render_brand_filter( $atts ) {
		$output = '<div class="wcps-filter-brands">';
		$output .= '<label>' . esc_html__('Filter by brand', 'product-display') . '</label>';

		// Check which brand taxonomy is active
		$brand_taxonomy = taxonomy_exists('product_brand') ? 'product_brand' : 
						(taxonomy_exists('pwb-brand') ? 'pwb-brand' : 
						(taxonomy_exists('yith_product_brand') ? 'yith_product_brand' : ''));
		
		if (empty($brand_taxonomy)) {
			$output .= '<p>' . esc_html__('Brand taxonomy not found. Please install a WooCommerce brand plugin.', 'product-display') . '</p>';
			$output .= '</div>'; // end .wcps-filter-brands.
			return $output;
		}
		
		// Get brands
		$brand_args = array(
			'taxonomy' => $brand_taxonomy,
			'hide_empty' => true,
		);

		// If specific brands are set, only show those
		if ( ! empty($atts['brand']) ) {
			$brand_ids = array();

			if ( is_array($atts['brand']) ) {
				$brand_ids = array_map('intval', $atts['brand']);
			} else {
				$brand_ids = array_map('intval', explode(',', $atts['brand']));
			}

			if ( ! empty($brand_ids) ) {
				$brand_args['include'] = $brand_ids;
			}
		}

		$product_brands = get_terms($brand_args);

		if ( ! empty($product_brands) && ! is_wp_error($product_brands) ) {
			$output .= '<ul class="wcps-brand-list">';
			$output .= '<li><a href="#" data-brand="" class="active">' . esc_html__('All', 'product-display') . '</a></li>';

			foreach ( $product_brands as $brand ) {
				$output .= '<li>';
				$output .= '<a href="#" data-brand="' . esc_attr($brand->term_id) . '">' . esc_html($brand->name) . '</a>';
				$output .= '</li>';
			}

			$output .= '</ul>';
		} else {
			$output .= '<p>' . esc_html__('No brands found', 'product-display') . '</p>';
		}

		$output .= '</div>'; // end .wcps-filter-brands.

		return $output;
	}

	private function render_attribute_filter( $atts ) {
		$output = '<div class="wcps-filter-attributes">';
		
		// Check if we have an attribute specified
		if ( empty($atts['attribute']) ) {
			$output .= '<p>' . esc_html__('No attribute specified', 'product-display') . '</p>';
			$output .= '</div>'; // end .wcps-filter-attributes.
			return $output;
		}

		$attribute_tax = $atts['attribute'];

		// Get attribute terms
		$term_args = array(
			'taxonomy'   => $attribute_tax,
			'hide_empty' => true,
		);

		// If specific attribute terms are set, only show those
		if ( ! empty($atts['attribute_terms']) ) {
			$term_ids = array();

			if ( is_array($atts['attribute_terms']) ) {
				$term_ids = array_map('intval', $atts['attribute_terms']);
			} else {
				$term_ids = array_map('intval', explode(',', $atts['attribute_terms']));
			}

			if ( ! empty($term_ids) ) {
				$term_args['include'] = $term_ids;
			}
		}

		$attribute_terms = get_terms($term_args);

		$output .= '<label>' . sprintf(esc_html__('Filter by %s', 'product-display'), wc_attribute_label($attribute_tax)) . '</label>';

		if ( ! empty($attribute_terms) && ! is_wp_error($attribute_terms) ) {
			$output .= '<ul class="wcps-attribute-list">';
			$output .= '<li><a href="#" data-attribute="" class="active">' . esc_html__('All', 'product-display') . '</a></li>';

			foreach ( $attribute_terms as $term ) {
				$output .= '<li>';
				$output .= '<a href="#" data-attribute="' . esc_attr($term->term_id) . '">' . esc_html($term->name) . '</a>';
				$output .= '</li>';
			}

			$output .= '</ul>';
		} else {
			$output .= '<p>' . esc_html__('No attribute terms found', 'product-display') . '</p>';
		}

		$output .= '</div>'; // end .wcps-filter-attributes.

		return $output;
	}
    

	/**
	 * Render category filter.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML for category filter.
	 */
	private function render_category_filter( $atts ) {
		$output = '<div class="wcps-filter-categories">';
		$output .= '<label>' . esc_html__('Filter by category', 'product-display') . '</label>';

		// Get categories.
		$category_args = array(
			'taxonomy' => 'product_cat',
			'hide_empty' => true,
		);

		// If specific categories are set, only show those.
		if ( ! empty($atts['category']) ) {
			$category_ids = array();

			if ( is_array($atts['category']) ) {
				$category_ids = array_map('intval', $atts['category']);
			} else {
				$category_ids = array_map('intval', explode(',', $atts['category']));
			}

			if ( ! empty($category_ids) ) {
				$category_args['include'] = $category_ids;
			}
		}

		$product_categories = get_terms($category_args);

		if ( ! empty($product_categories) && ! is_wp_error($product_categories) ) {
			$output .= '<ul class="wcps-category-list">';
			$output .= '<li><a href="#" data-category="" class="active">' . esc_html__('All', 'product-display') . '</a></li>';

			foreach ( $product_categories as $category ) {
				$output .= '<li>';
				$output .= '<a href="#" data-category="' . esc_attr($category->term_id) . '">' . esc_html($category->name) . '</a>';
				$output .= '</li>';
			}

			$output .= '</ul>';
		}

		$output .= '</div>'; // end .wcps-filter-categories.

		return $output;
	}

	/**
	 * Render pagination.
	 *
	 * @param WP_Query $query The products query.
	 * @param array    $atts Shortcode attributes.
	 * @return string HTML for pagination.
	 */
	private function render_pagination( $query, $atts ) {
		$output = '';

		// Only show pagination if we have multiple pages.
		if ( $query->max_num_pages > 1 ) {
			$output .= '<div class="wcps-pagination">';

			$current_page = max(1, get_query_var('paged'));

			$output .= paginate_links(array(
				'base' => esc_url_raw(str_replace(999999999, '%#%', get_pagenum_link(999999999, false))),
				'format' => '?paged=%#%',
				'current' => $current_page,
				'total' => $query->max_num_pages,
				'prev_text' => '&larr;',
				'next_text' => '&rarr;',
				'type' => 'list',
				'end_size' => 3,
				'mid_size' => 3,
			));

			$output .= '</div>'; // end .wcps-pagination.
		}

		return $output;
	}


	/**
	 * Add AJAX functionality script.
	 *
	 * @param string $unique_id Unique ID for this shortcode instance.
	 * @param array  $atts Shortcode attributes.
	 * @return string Script tag with AJAX functionality.
	 */
	private function add_ajax_script( $unique_id, $atts ) {
		// Generate a unique handle.
		$handle = 'wcps-ajax-' . $unique_id;

		// Register and enqueue the script.
		wp_register_script($handle, '', array( 'jquery' ), PRODDISP_VERSION, true);
		wp_enqueue_script($handle);

		// Adding with the inline script.
		$script_code = '
		(function($) {
			"use strict";
			$(document).ready(function() {
				const container = $("#' . esc_js($unique_id) . '");
				const productsContainer = container.find(".wcps-products-container");
				const settings = container.data("settings");
				
				// Handle sorting change
				container.on("change", ".wcps-orderby", function() {
					const orderby = $(this).val();
					updateProducts({
						orderby: orderby
					});
				});
				
				// Handle category filter
				container.on("click", ".wcps-category-list a", function(e) {
					e.preventDefault();
					$(this).closest(".wcps-category-list").find("a").removeClass("active");
					$(this).addClass("active");
					
					const category = $(this).data("category");
					updateProducts({
						category: category
					});
				});
				
				// Handle tag filter
				container.on("click", ".wcps-tag-list a", function(e) {
					e.preventDefault();
					$(this).closest(".wcps-tag-list").find("a").removeClass("active");
					$(this).addClass("active");
					
					const tag = $(this).data("tag");
					updateProducts({
						tag: tag
					});
				});
				
				// Handle brand filter
				container.on("click", ".wcps-brand-list a", function(e) {
					e.preventDefault();
					$(this).closest(".wcps-brand-list").find("a").removeClass("active");
					$(this).addClass("active");
					
					const brand = $(this).data("brand");
					updateProducts({
						brand: brand
					});
				});
				
				// Handle attribute filter
				container.on("click", ".wcps-attribute-list a", function(e) {
					e.preventDefault();
					$(this).closest(".wcps-attribute-list").find("a").removeClass("active");
					$(this).addClass("active");
					
					const attribute = $(this).data("attribute");
					updateProducts({
						attribute_terms: attribute
					});
				});
				
				// Handle pagination - FIXED
				container.on("click", ".wcps-pagination a", function(e) {
					e.preventDefault();
					
					let pageNum = 1;
					const href = $(this).attr("href");
					
					// Check for different pagination URL formats
					if (href.includes("paged=")) {
						const pageMatch = href.match(/paged=(\d+)/);
						pageNum = pageMatch ? parseInt(pageMatch[1]) : 1;
					} else if (href.includes("/page/")) {
						const pageMatch = href.match(/\/page\/(\d+)/);
						pageNum = pageMatch ? parseInt(pageMatch[1]) : 1;
					} else {
						// For prev/next buttons, calculate based on current page
						const currentPage = container.find(".wcps-pagination .current").text();
						const currentPageNum = parseInt(currentPage) || 1;
						
						if ($(this).hasClass("prev") || $(this).text().includes("‹") || $(this).text().includes("←")) {
							pageNum = Math.max(1, currentPageNum - 1);
						} else if ($(this).hasClass("next") || $(this).text().includes("›") || $(this).text().includes("→")) {
							pageNum = currentPageNum + 1;
						}
					}
					
					updateProducts({
						paged: pageNum
					});
					
					// Scroll to top of container
					$("html, body").animate({
						scrollTop: container.offset().top - 50
					}, 200);
				});
				
				// Function to update products with AJAX
				function updateProducts(params) {
					productsContainer.addClass("wcps-loading");
					
					const data = {
						action: "proddisp_load_products",
						nonce: "' . esc_js(wp_create_nonce('proddisp_ajax_nonce')) . '",
						settings: JSON.parse(JSON.stringify(settings)) // Deep clone settings
					};
					
					// Merge additional params
					$.extend(data.settings, params);
					
					$.ajax({
						url: "' . esc_url(admin_url('admin-ajax.php')) . '",
						type: "POST",
						data: data,
						success: function(response) {
							if (response.success) {
								productsContainer.html(response.data.html);
								
								// Update pagination if it exists
								if (response.data.pagination) {
									const paginationContainer = container.find(".wcps-pagination");
									if (paginationContainer.length) {
										paginationContainer.html(response.data.pagination);
									} else {
										// If pagination container doesn\'t exist, append it
										container.append("<div class=\"wcps-pagination\">" + response.data.pagination + "</div>");
									}
								}
							} else {
								console.error("Error loading products:", response.data);
							}
							productsContainer.removeClass("wcps-loading");
						},
						error: function(xhr, status, error) {
							console.error("AJAX error:", error);
							productsContainer.removeClass("wcps-loading");
						}
					});
				}
			});
		})(jQuery);
		';

		wp_add_inline_script($handle, $script_code);

		return '';
	}

	

	 /**
	 * AJAX handler for loading products.
	 */
	public function ajax_load_products() {
		// Verify nonce.
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'proddisp_ajax_nonce' ) ) {
			wp_send_json_error([
				'message' => __( 'Invalid action', 'product-display' ),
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
		$args = array(
			'post_type'      => 'product',
			'posts_per_page' => isset($sanitized_settings['limit']) ? absint($sanitized_settings['limit']) : 10,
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

		// Handle category.
		if ( ! empty($sanitized_settings['category']) ) {
			$category_ids = array();

			if ( is_array($sanitized_settings['category']) ) {
				$category_ids = array_map('intval', $sanitized_settings['category']);
			} else if ( is_numeric($sanitized_settings['category']) ) {
				$category_ids = array( intval($sanitized_settings['category']) );
			} else {
				$category_ids = array_map('intval', explode(',', $sanitized_settings['category']));
			}

			if ( ! empty($category_ids) ) {
				$tax_query[] = array(
					'taxonomy' => 'product_cat',
					'field'    => 'term_id',
					'terms'    => $category_ids,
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
								(taxonomy_exists('pwb-brand') ? 'pwb-brand' : 
								(taxonomy_exists('yith_product_brand') ? 'yith_product_brand' : ''));
				
				if (!empty($brand_taxonomy)) {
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

		// Run query.
		$products_query = new WP_Query($args);

		// Convert to WooCommerce product objects.
		$products = array();
		if ( $products_query->have_posts() ) {
			while ( $products_query->have_posts() ) {
				$products_query->the_post();
				$products[] = wc_get_product(get_the_ID());
			}
		}

		// Get layout class.
		$layout_type = isset($sanitized_settings['layout']) ? $sanitized_settings['layout'] : 'grid';
		$layout_mode = isset($sanitized_settings['proddisp_layout_mode']) ? $sanitized_settings['proddisp_layout_mode'] : 'basic-grid';

		$layout_class = $this->get_layout_class($layout_type, $layout_mode);

		if ( ! $layout_class ) {
			wp_send_json_error('Invalid layout type');
		}

		// Create layout instance.
		$layout = new $layout_class($sanitized_settings);

		// Generate HTML for products.
		$html = $layout->render($products);

		// Generate pagination if needed.
		$pagination = '';
		if ( $products_query->max_num_pages > 1 ) {
			$current_page = max(1, $args['paged']);

			$pagination = paginate_links(array(
				'base' => add_query_arg('paged', '%#%'),
				'format' => '',
				'current' => $current_page,
				'total' => $products_query->max_num_pages,
				'prev_text' => '&larr;',
				'next_text' => '&rarr;',
				'type' => 'list',
				'end_size' => 3,
				'mid_size' => 3,
			));
		}

		wp_reset_postdata();

		// Send response.
		wp_send_json_success(array(
			'html' => $html,
			'pagination' => $pagination,
		));
	}

}
