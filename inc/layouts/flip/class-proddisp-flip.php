<?php
/**
 * CTA Layout for WC Product Display (Free Version).
 *
 * @package Product_Display.
 */

// Exit if accessed directly.
if ( ! defined('ABSPATH') ) {
	exit;
}

/**
 * Class PRODDISP_Flip.
 *
 * This class handles the rendering of the CTA layout for product display.
 */
class PRODDISP_Flip extends PRODDISP_Layout_Base {
	/**
	 * Render the CTA layout.
	 *
	 * @param array $products WooCommerce product objects.
	 * @return string HTML output.
	 */
	public function render( $products ) {

		$pro_result = $this->handle_pro_layout_mode('flip-layout-3', 'PRODDISP_PRO_Flip', 'flip-layout-locked-style-3.gif', $products);
		if ($pro_result !== false) {
			return $pro_result;
		}

		$pro_result = $this->handle_pro_layout_mode('flip-layout-4', 'PRODDISP_PRO_Flip', 'flip-layout-locked-style-4.gif', $products);
		if ($pro_result !== false) {
			return $pro_result;
		}

		$pro_result = $this->handle_pro_layout_mode('flip-layout-5', 'PRODDISP_PRO_Flip', 'flip-layout-locked-style-5.gif', $products);
		if ($pro_result !== false) {
			return $pro_result;
		}

		$output = '<div class="wcps-cta-container">';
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
	 * Render a single product in the CTA layout.
	 *
	 * @param Product_Display $product The product object.
	 * @return string HTML for the product.
	 */
	private function render_product( $product ) {
		$product_id = $product->get_id();
		$permalink = get_permalink($product_id);
		$image = $product->get_image('woocommerce_single', [ 'class' => 'wcps-cta-image' ]);
		$title = $product->get_name();
		$rating_html = wc_get_rating_html($product->get_average_rating(), $product->get_rating_count());
		$price_html = $product->get_price_html();
		$add_to_cart = $this->render_add_to_cart_button($product);
		$actions = $this->render_product_actions($product);

		$output = '<div class="wcps-cta-item">';
		$output .= '<div class="wcps-cta-inner">';
		// Left: Image and actions
		$output .= '<div class="wcps-cta-left">';
		$output .= '<a href="' . esc_url($permalink) . '" class="wcps-cta-image-link">' . $image . '</a>';
		$output .= '<div class="wcps-cta-actions-on-image">' . $actions . '</div>';
		$output .= '</div>';
		// Right: Details
		$output .= '<div class="wcps-cta-right">';
		$output .= '<h3 class="wcps-cta-title"><a href="' . esc_url($permalink) . '">' . esc_html($title) . '</a></h3>';
		if ( $rating_html ) {
			$output .= '<div class="wcps-cta-rating">' . $rating_html . '</div>';
		}
		$output .= '<div class="wcps-cta-price">' . $price_html . '</div>';
		$output .= '<div class="wcps-cta-add-to-cart">' . $add_to_cart . '</div>';
		$output .= '</div>';
		$output .= '</div>';
		$output .= '</div>';
		return $output;
	}
} 