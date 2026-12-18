<?php
/**
 * Product card for the Shop / Essential store template.
 *
 * Forked from WooCommerce core (content-product.php) for Product Display store template.
 *
 * @package Product_Display
 * @version 9.4.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $product;

// Ensure visibility.
if ( ! is_a( $product, WC_Product::class ) || ! $product->is_visible() ) {
	return;
}
?>
<li <?php wc_product_class( 'pd-st-card', $product ); ?>>
	<?php
	do_action( 'proddisp_store_shop_card_before', $product );

	/**
	 * Hook: woocommerce_before_shop_loop_item (opens the product link).
	 */
	do_action( 'woocommerce_before_shop_loop_item' );
	?>
	<div class="pd-st-card__media">
		<?php
		/**
		 * Hook: woocommerce_before_shop_loop_item_title (sale flash, thumbnail).
		 */
		do_action( 'woocommerce_before_shop_loop_item_title' );
		?>
	</div>
	<div class="pd-st-card__body">
		<?php
		/**
		 * Hook: woocommerce_shop_loop_item_title.
		 */
		do_action( 'woocommerce_shop_loop_item_title' );

		/**
		 * Hook: woocommerce_after_shop_loop_item_title (rating, price).
		 */
		do_action( 'woocommerce_after_shop_loop_item_title' );
		?>
	</div>
	<?php
	/**
	 * Hook: woocommerce_after_shop_loop_item (closes link, add to cart).
	 */
	do_action( 'woocommerce_after_shop_loop_item' );

	do_action( 'proddisp_store_shop_card_after', $product );
	?>
</li>
