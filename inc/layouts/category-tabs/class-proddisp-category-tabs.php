<?php
/**
 * Category Tabs Layout for Product Showcase
 *
 * @package Product_Display
 */

// Exit if accessed directly
if ( ! defined('ABSPATH') ) {
	exit;
}

/**
 * Class PRODDISP_Category_Tabs
 *
 * Renders products in category tabs. The same markup is used by the free style
 * and by the Pro styles (PRODDISP_PRO_Category_Tabs calls render_markup()), the
 * three looks are pure CSS on .wcps-layout-category-tabs(-2/-3).
 *
 * Tab switching is handled by the delegated handler in wcps-scripts.js, so it
 * works on the frontend, after AJAX and in the admin preview.
 */
class PRODDISP_Category_Tabs extends PRODDISP_Layout_Base {
	/**
	 * Hard cap for the number of tabs (one product query per tab).
	 */
	const MAX_TABS = 50;

	/**
	 * Render the category tabs layout
	 *
	 * @param array $products WooCommerce product objects
	 * @return string HTML output
	 */
	public function render( $products ) {
		// Enqueue category tabs-specific assets
		PRODDISP_Assets::get_instance()->enqueue_category_tabs_style_assets();

		// Handle pro layout modes
		$pro_result = $this->handle_pro_layout_mode('category_tabs_2', 'PRODDISP_PRO_Category_Tabs', 'category-tabs-2-locked-style-2.gif', $products);
		if ( $pro_result !== false ) {
			return $pro_result;
		}

		$pro_result = $this->handle_pro_layout_mode('category_tabs_3', 'PRODDISP_PRO_Category_Tabs', 'category-tabs-3-locked-style-3.gif', $products);
		if ( $pro_result !== false ) {
			return $pro_result;
		}

		return $this->render_markup($products, 'product-display');
	}

	/**
	 * Build the layout markup. Shared by the free and the Pro class.
	 *
	 * @param array  $products    WooCommerce product objects (the shortcode's product set).
	 * @param string $text_domain Text domain for translatable strings.
	 * @return string HTML output.
	 */
	public function render_markup( $products, $text_domain = 'product-display' ) {
		$products = is_array($products) ? $products : array();
		$tabs = $this->build_tabs($products, $text_domain);

		if ( empty($tabs) ) {
			return '<p>' . esc_html__('No categories found for the selected products.', $text_domain) . '</p>';
		}

		$active = min(count($tabs), max(1, absint($this->get_setting('tabs_default', 1)))) - 1;
		$tabs_id = wp_unique_id('wcps-tabs-');

		$output = '<div id="' . esc_attr($tabs_id) . '" class="wcps-category-tabs">';
		$output .= $this->render_tabs_nav($tabs, $tabs_id, $active);
		$output .= $this->render_tabs_content($tabs, $tabs_id, $active);
		$output .= '</div>'; // End .wcps-category-tabs

		return $output;
	}

	/**
	 * Read a setting with a default.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	private function get_setting( $key, $default ) {
		if ( isset($this->settings[ $key ]) && '' !== $this->settings[ $key ] ) {
			return $this->settings[ $key ];
		}
		return $default;
	}

	/**
	 * Category ids chosen in the editor, in the order they were chosen.
	 *
	 * @return int[]
	 */
	private function get_selected_category_ids() {
		$raw = isset($this->settings['category']) ? $this->settings['category'] : array();
		if ( is_string($raw) ) {
			$raw = explode(',', $raw);
		}
		if ( ! is_array($raw) ) {
			return array();
		}
		return array_values(array_unique(array_filter(array_map('absint', $raw))));
	}

	/**
	 * Build the list of tabs: array of array( key, name, products ).
	 *
	 * @param array  $products    Shortcode product set.
	 * @param string $text_domain Text domain.
	 * @return array
	 */
	private function build_tabs( $products, $text_domain ) {
		$per_tab = max(1, min(48, absint($this->get_setting('tabs_per_tab', 8))));
		$max_tabs = min(self::MAX_TABS, absint($this->get_setting('tabs_max', 0)));
		$max_tabs = $max_tabs > 0 ? $max_tabs : self::MAX_TABS;
		$order = (string) $this->get_setting('tabs_order', 'selected');
		if ( ! in_array($order, array( 'selected', 'name', 'count', 'menu_order' ), true) ) {
			$order = 'selected';
		}
		$show_all = 'yes' === $this->get_setting('tabs_show_all', 'no');

		$manual = ! empty($this->settings['products']);
		$selected_ids = $manual ? array() : $this->get_selected_category_ids();

		// Candidate categories.
		$candidates = array();
		if ( ! empty($selected_ids) ) {
			foreach ( $selected_ids as $position => $term_id ) {
				$term = get_term($term_id, 'product_cat');
				if ( $term && ! is_wp_error($term) ) {
					$candidates[] = $this->make_candidate($term, $position, null);
				}
			}
		} else {
			$position = 0;
			foreach ( $this->group_products_by_category($products, $text_domain) as $group ) {
				$group['position'] = $position++;
				$candidates[] = $group;
			}
		}

		$candidates = $this->sort_candidates($candidates, $order, ! empty($selected_ids));

		$tabs = array();
		foreach ( $candidates as $candidate ) {
			if ( count($tabs) >= $max_tabs ) {
				break;
			}

			if ( $manual || empty($candidate['term_id']) ) {
				// Given products (or the uncategorized bucket): no query.
				$tab_products = array_slice($candidate['products'] ?? array(), 0, $per_tab);
			} else {
				$tab_products = $this->query_category_products($candidate['slug'], $per_tab);
				if ( empty($tab_products) && ! empty($candidate['products']) ) {
					$tab_products = array_slice($candidate['products'], 0, $per_tab);
				}
			}

			if ( empty($tab_products) ) {
				continue; // Skip empty categories.
			}

			$tabs[] = array(
				'key'      => $candidate['key'],
				'name'     => $candidate['name'],
				'products' => $tab_products,
			);
		}

		if ( $show_all && ! empty($products) ) {
			array_unshift($tabs, array(
				'key'      => 'all',
				'name'     => __('All', $text_domain),
				'products' => array_slice($products, 0, $per_tab),
			));
		}

		return $tabs;
	}

	/**
	 * Build a candidate entry from a term.
	 *
	 * @param WP_Term    $term     Term.
	 * @param int        $position Position in the editor selection / discovery order.
	 * @param array|null $products Products already known for this term.
	 * @return array
	 */
	private function make_candidate( $term, $position, $products ) {
		return array(
			'key'        => 'category-' . $term->term_id,
			'term_id'    => (int) $term->term_id,
			'name'       => $term->name,
			'slug'       => $term->slug,
			'count'      => (int) $term->count,
			'menu_order' => (int) get_term_meta($term->term_id, 'order', true),
			'position'   => $position,
			'products'   => $products,
		);
	}

	/**
	 * Sort candidate categories.
	 *
	 * @param array  $candidates Candidates.
	 * @param string $order      selected | name | count | menu_order.
	 * @param bool   $has_selection Whether the categories come from the editor selection.
	 * @return array
	 */
	private function sort_candidates( $candidates, $order, $has_selection ) {
		if ( 'selected' === $order && $has_selection ) {
			return $candidates; // Already in the chosen order.
		}

		usort($candidates, function ( $a, $b ) use ( $order ) {
			if ( 'count' === $order ) {
				$cmp = ( $b['count'] ?? 0 ) <=> ( $a['count'] ?? 0 );
			} elseif ( 'menu_order' === $order ) {
				$cmp = ( $a['menu_order'] ?? 0 ) <=> ( $b['menu_order'] ?? 0 );
			} else {
				$cmp = 0;
			}
			if ( 0 === $cmp ) {
				$cmp = strnatcasecmp($a['name'], $b['name']);
			}
			return $cmp;
		});

		return $candidates;
	}

	/**
	 * Group the given products by category (used when no categories are
	 * selected and for manual product lists).
	 *
	 * @param array  $products    WooCommerce product objects.
	 * @param string $text_domain Text domain.
	 * @return array Candidates (see make_candidate()).
	 */
	private function group_products_by_category( $products, $text_domain ) {
		$groups = array();

		foreach ( $products as $product ) {
			$product_cats = get_the_terms($product->get_id(), 'product_cat');

			if ( is_array($product_cats) && ! empty($product_cats) ) {
				foreach ( $product_cats as $cat ) {
					if ( ! isset($groups[ $cat->term_id ]) ) {
						$groups[ $cat->term_id ] = $this->make_candidate($cat, 0, array());
					}
					$groups[ $cat->term_id ]['products'][] = $product;
				}
			} else {
				if ( ! isset($groups['uncategorized']) ) {
					$groups['uncategorized'] = array(
						'key'        => 'uncategorized',
						'name'       => __('Uncategorized', $text_domain),
						'slug'       => 'uncategorized',
						'count'      => 0,
						'menu_order' => 0,
						'position'   => 0,
						'products'   => array(),
					);
				}
				$groups['uncategorized']['products'][] = $product;
			}
		}

		return array_values($groups);
	}

	/**
	 * Query the products of one category using the showcase's ordering.
	 *
	 * @param string $slug    Category slug.
	 * @param int    $per_tab Number of products.
	 * @return array WC_Product[]
	 */
	private function query_category_products( $slug, $per_tab ) {
		$orderby = isset($this->settings['orderby']) ? (string) $this->settings['orderby'] : 'date';
		$order = isset($this->settings['order']) && 'ASC' === strtoupper((string) $this->settings['order']) ? 'ASC' : 'DESC';

		$args = array(
			'status'     => 'publish',
			'limit'      => $per_tab,
			'category'   => array( $slug ),
			'visibility' => 'catalog',
			'return'     => 'objects',
		);

		// Same mapping as the shortcode / AJAX product query.
		switch ( $orderby ) {
			case 'price':
				$args['meta_key'] = '_price';
				$args['orderby'] = 'meta_value_num';
				$args['order'] = 'ASC';
				break;
			case 'price-desc':
				$args['meta_key'] = '_price';
				$args['orderby'] = 'meta_value_num';
				$args['order'] = 'DESC';
				break;
			case 'rating':
				$args['meta_key'] = '_wc_average_rating';
				$args['orderby'] = 'meta_value_num';
				$args['order'] = 'DESC';
				break;
			case 'popularity':
				$args['meta_key'] = 'total_sales';
				$args['orderby'] = 'meta_value_num';
				$args['order'] = 'DESC';
				break;
			default:
				$args['orderby'] = '' !== $orderby ? $orderby : 'date';
				$args['order'] = $order;
		}

		$result = wc_get_products($args);

		return is_array($result) ? $result : array();
	}

	/**
	 * Render tabs navigation
	 *
	 * @param array  $tabs    Tabs.
	 * @param string $tabs_id Unique ID for the tabs.
	 * @param int    $active  Zero-based index of the active tab.
	 * @return string HTML for tabs navigation
	 */
	private function render_tabs_nav( $tabs, $tabs_id, $active ) {
		$show_count = 'yes' === $this->get_setting('tabs_show_count', 'yes');
		$output = '<ul class="wcps-tab-nav" role="tablist">';

		foreach ( $tabs as $index => $tab ) {
			$is_active = ( $index === $active );
			$panel_id = $tabs_id . '-' . $tab['key'];

			$output .= '<li role="presentation">';
			$output .= '<a href="#' . esc_attr($panel_id) . '" id="' . esc_attr($panel_id . '-tab') . '"'
				. ' class="wcps-tab-link' . ( $is_active ? ' active' : '' ) . '"'
				. ' role="tab" aria-selected="' . ( $is_active ? 'true' : 'false' ) . '"'
				. ' aria-controls="' . esc_attr($panel_id) . '" tabindex="' . ( $is_active ? '0' : '-1' ) . '">';
			$output .= '<span class="wcps-tab-label">' . esc_html($tab['name']) . '</span>';
			if ( $show_count ) {
				$output .= ' <span class="wcps-tab-count wcps-product-count">' . count($tab['products']) . '</span>';
			}
			$output .= '</a>';
			$output .= '</li>';
		}

		$output .= '</ul>';

		return $output;
	}

	/**
	 * Render tabs content
	 *
	 * @param array  $tabs    Tabs.
	 * @param string $tabs_id Unique ID for the tabs.
	 * @param int    $active  Zero-based index of the active tab.
	 * @return string HTML for tabs content
	 */
	private function render_tabs_content( $tabs, $tabs_id, $active ) {
		$output = '';
		$columns = absint($this->settings['columns'] ?? 4);

		if ( $columns < 1 ) {
			$columns = 4;
		}

		foreach ( $tabs as $index => $tab ) {
			$is_active = ( $index === $active );
			$panel_id = $tabs_id . '-' . $tab['key'];

			$output .= '<div id="' . esc_attr($panel_id) . '" class="wcps-tab-content' . ( $is_active ? ' active' : '' ) . '"'
				. ' role="tabpanel" aria-labelledby="' . esc_attr($panel_id . '-tab') . '"' . ( $is_active ? '' : ' hidden' ) . '>';
			$output .= '<div class="wcps-products-grid wcps-columns-' . esc_attr($columns) . '">';

			foreach ( $tab['products'] as $product ) {
				$output .= $this->render_product_grid_item($product);
			}

			$output .= '</div>'; // End .wcps-products-grid
			$output .= '</div>'; // End .wcps-tab-content
		}

		return $output;
	}

	/**
	 * Render a product in grid view for category tab
	 *
	 * @param WC_Product $product The product object
	 * @return string HTML for the product
	 */
	private function render_product_grid_item( $product ) {
		$output = '<div class="wcps-product-item" itemscope itemtype="https://schema.org/Product">';
		$output .= '<div class="wcps-product">';

		// Add structured data
		$output .= '<meta itemprop="name" content="' . esc_attr($product->get_name()) . '">';
		$output .= '<meta itemprop="url" content="' . esc_url(get_permalink($product->get_id())) . '">';
		if ( $product->get_sku() ) {
			$output .= '<meta itemprop="sku" content="' . esc_attr($product->get_sku()) . '">';
		}

		// Product image
		$output .= '<div class="wcps-product-image">';
		$output .= '<a href="' . esc_url(get_permalink($product->get_id())) . '">';

		if ( $product->get_image_id() ) {
			$alt_text = get_post_meta($product->get_image_id(), '_wp_attachment_image_alt', true);
			if ( empty($alt_text) ) {
				$alt_text = $product->get_name();
			}
			$output .= wp_get_attachment_image($product->get_image_id(), $this->settings['image_size'], false, array(
				'loading' => 'lazy',
				'alt' => esc_attr($alt_text),
			));
		} else {
			$output .= wc_placeholder_img($this->settings['image_size'], array(
				'alt' => esc_attr($product->get_name() . ' - ' . __('Product Image', 'product-display')),
			));
		}

		$output .= '</a>';

		// Show action buttons if position is hover
		if ( $this->settings['action_position'] === 'hover' ) {
			$output .= $this->render_product_actions($product);
		}

		$output .= '</div>'; // End .wcps-product-image

		// Product content
		$output .= $this->render_product_content($product);

		// Show action buttons if position is below
		if ( $this->settings['action_position'] === 'below' ) {
			$output .= $this->render_product_actions($product);
		}

		$output .= '</div>'; // End .wcps-product
		$output .= '</div>'; // End .wcps-product-item

		return $output;
	}
}
