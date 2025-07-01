<?php
/**
 * Product List Layout for WC Product Display (Free Version).
 *
 * @package Product_Display.
 */

// Exit if accessed directly.
if ( ! defined('ABSPATH') ) {
	exit;
}

/**
 * Class PRODDISP_List.
 *
 * This class handles the rendering of the Product List layout for product display.
 */
class PRODDISP_List extends PRODDISP_Layout_Base {

    /**
     * Render the layout for all products.
     */
    public function render( $products ) {

        $pro_result = $this->handle_pro_layout_mode('list-layout-2', 'PRODDISP_PRO_List', 'list-layout-locked-style-2.gif', $products);
		if ($pro_result !== false) {
			return $pro_result;
		}

		$pro_result = $this->handle_pro_layout_mode('list-layout-3', 'PRODDISP_PRO_List', 'list-layout-locked-style-3.gif', $products);
		if ($pro_result !== false) {
			return $pro_result;
		}

        if ( empty( $products ) ) {
            return '<div class="wcps-no-products">' . esc_html__( 'No products found.', 'product-display' ) . '</div>';
        }
        $output = '<div class="wcps-list-products wcps-layout-list">';
        foreach ( $products as $product ) {
            $output .= $this->render_product( $product );
        }
        $output .= '</div>';
        return $output;
    }

    /**
     * Render a single product in the Product List layout.
     */
    public function render_product( $product ) {
        if ( ! $product ) {
            return '';
        }
        $product_id = $product->get_id();
        $title = $product->get_name();
        $permalink = get_permalink( $product_id );
        $image = $product->get_image( 'woocommerce_thumbnail', array( 'class' => 'wcps-list-image' ) );
        $desc = $product->get_short_description();
        $price = $product->get_price_html();
        $quality = $product->get_attribute( 'quality' ); // Example attribute, adjust as needed
        $actions = $this->render_product_actions( $product );
        // Add quantity input for list layout
        $quantity_input = '<input type="number" class="wcps-qty-input" name="wcps_qty_' . esc_attr($product_id) . '" value="1" min="1" style="width:60px;">';
        // Add to cart button, with data-quantity attribute for JS
        $add_to_cart = '<a href="' . esc_url($product->add_to_cart_url()) . '" data-quantity="1" data-product-id="' . esc_attr($product_id) . '" class="wcps-add-to-cart-button button add_to_cart_button ajax_add_to_cart" rel="nofollow">' . esc_html($product->add_to_cart_text()) . '</a>';

        $output = '<div class="wcps-list-item">';
        $output .= '<div class="wcps-list-inner">';
        // Left: Image with actions
        $output .= '<div class="wcps-list-left">';
        $output .= '<a href="' . esc_url( $permalink ) . '" class="wcps-list-image-link">' . $image . '</a>';
        $output .= '<div class="wcps-list-actions-on-image">' . $actions . '</div>';
        $output .= '</div>';
        // Middle: Title, desc, price
        $output .= '<div class="wcps-list-middle">';
        $output .= '<div class="wcps-list-title"><a href="' . esc_url( $permalink ) . '">' . esc_html( $title ) . '</a></div>';
        $output .= '<div class="wcps-list-desc-price">';
        $output .= '<div class="wcps-list-desc">' . wp_kses_post( $desc ) . '</div>';
        $output .= '<div class="wcps-list-price">' . $price . '</div>';
        $output .= '</div>';
        $output .= '</div>';
        // Right: Quality, quantity, add to cart
        $output .= '<div class="wcps-list-right">';
        $output .= '<div class="wcps-list-quality">';
        if ( $product->is_in_stock() ) {
            $output .= esc_html__('In Stock', 'product-display');
        } else {
            $output .= esc_html__('Out of Stock', 'product-display');
        }
        if ( $quality ) {
            $output .= ' | ' . esc_html( $quality );
        }
        $output .= '</div>';
        $output .= '<div class="wcps-list-qty-add">' . $quantity_input . $add_to_cart . '</div>';
        $output .= '</div>';
        $output .= '</div>';
        $output .= '</div>';
        return $output;
    }
} 