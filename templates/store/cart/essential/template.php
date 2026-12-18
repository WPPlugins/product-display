<?php
/**
 * Store template: Cart / Essential.
 *
 * Renders the classic WooCommerce cart through its shortcode so every
 * WooCommerce hook, notice and script keeps working. The markup comes from
 * the forked files in the woocommerce/ folder.
 *
 * @package Product_Display
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

proddisp_store_get_header();

$pd_context = proddisp_store_context();

do_action( 'proddisp_store_cart_before', $pd_context );

// Show cross-sells below the cart instead of inside the summary column.
remove_action( 'woocommerce_cart_collaterals', 'woocommerce_cross_sell_display' );
add_action( 'woocommerce_after_cart', 'woocommerce_cross_sell_display' );

$pd_cross_sells_limit = static function () {
	return absint( proddisp_store_option( 'cross_sells_limit', 4, 'cart' ) );
};
add_filter( 'woocommerce_cross_sells_total', $pd_cross_sells_limit );

$pd_cart_page_id = wc_get_page_id( 'cart' );
?>
<div class="pd-st-page pd-st-cart" style="<?php echo proddisp_store_wrapper_style(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped with esc_attr(). ?>">
	<?php if ( $pd_cart_page_id > 0 ) : ?>
		<h1 class="pd-st-page__title"><?php echo esc_html( get_the_title( $pd_cart_page_id ) ); ?></h1>
	<?php endif; ?>
	<?php
	// Classic cart on purpose: the page's own block content is ignored.
	echo do_shortcode( '[woocommerce_cart]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce shortcode output.
	?>
</div>
<?php
remove_filter( 'woocommerce_cross_sells_total', $pd_cross_sells_limit );

do_action( 'proddisp_store_cart_after', $pd_context );

proddisp_store_get_footer();
