<?php
/**
 * Grid Layout for Product Display.
 *
 * @package Product_Display.
 */

// Exit if accessed directly.
if ( ! defined('ABSPATH') ) {
	exit;
}

/**
 * Class PRODDISP_Grid.
 *
 * This class handles the rendering of the grid layout for product display.
 */
class PRODDISP_Grid extends PRODDISP_Layout_Base {
	/**
	 * Render the grid layout.
	 *
	 * @param array $products WooCommerce product objects.
	 * @return string HTML output.
	 */
	public function render( $products ) {
		// Handle pro layout modes
		$pro_result = $this->handle_pro_layout_mode('basic-grid-2', 'PRODDISP_Pro_Grid', 'grid-locked-style-2.jpg', $products);
		if ($pro_result !== false) {
			return $pro_result;
		}

		$pro_result = $this->handle_pro_layout_mode('basic-grid-3', 'PRODDISP_Pro_Grid', 'grid-locked-style-3.jpg', $products);
		if ($pro_result !== false) {
			return $pro_result;
		}

		// Original grid rendering for basic-grid (default)
		$columns = absint($this->settings['columns']);
		if ( $columns < 1 ) {
			$columns = 4;
		}

		$output = '<div class="wcps-grid-container">';

		if ( empty($products) ) {
			$output .= '<p class="wcps-no-products">' . esc_html__('No products found.', 'product-display') . '</p>';
		} else {
			foreach ( $products as $product ) {
				$output .= $this->render_product($product);
			}
		}

		$output .= '</div>';
		return $output;
	}

	/**
	 * Render a single product in the grid.
	 *
	 * @param Product_Display $product The product object.
	 * @return string HTML for the product.
	 */
	private function render_product( $product ) {
		$output = '<div class="wcps-grid-item" >';
		$output .= '<div class="wcps-product" >';

		// Product image.
		$output .= '<div class="wcps-product-image">';

		if ( $product->is_on_sale() ) {
			$output .= '<span class="wcps-product-badge">' . esc_html__('Sale', 'product-display') . '</span>';
		}

		$output .= '<a href="' . esc_url(get_permalink($product->get_id())) . '">';

		if ( $product->get_image_id() ) {
			$output .= wp_get_attachment_image($product->get_image_id(), $this->settings['image_size'], false, array(
				'class' => 'wcps-image',
				// 'style' => 'width: 100%; height: auto; display: block; transition: transform 0.3s ease;',
			));
		} else {
			$output .= wc_placeholder_img($this->settings['image_size']);
		}

		$output .= '</a>';

		// Show action buttons if position is hover.
		if ( 'hover' === $this->settings['action_position'] ) {
			$output .= $this->render_product_actions($product);
		}

		// Show action buttons if position is panel.
		if ( 'panel' === $this->settings['action_position'] ) {
			$output .= $this->render_product_actions($product);
		}

		$output .= '</div>'; // End .wcps-product-image.

		// Product content.
		$output .= $this->render_product_content($product);

		// Show action buttons if position is below.
		if ( 'below' === $this->settings['action_position'] ) {
			$output .= $this->render_product_actions($product);
		}

		$output .= '</div>'; // End .wcps-product.
		$output .= '</div>'; // End .wcps-grid-item.

		return $output;
	}
}