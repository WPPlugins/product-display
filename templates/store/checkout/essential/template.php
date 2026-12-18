<?php
/**
 * Store template: Checkout / Essential.
 *
 * Renders the classic WooCommerce checkout through its shortcode so gateways,
 * validation and AJAX keep working. Markup comes from the forked files in
 * the woocommerce/ folder.
 *
 * @package Product_Display
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

proddisp_store_get_header();

$pd_context = proddisp_store_context();

do_action( 'proddisp_store_checkout_before', $pd_context );

$pd_checkout_page_id = wc_get_page_id( 'checkout' );
?>
<div class="pd-st-page pd-st-checkout" style="<?php echo proddisp_store_wrapper_style(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped with esc_attr(). ?>">
	<?php if ( $pd_checkout_page_id > 0 ) : ?>
		<h1 class="pd-st-page__title"><?php echo esc_html( get_the_title( $pd_checkout_page_id ) ); ?></h1>
	<?php endif; ?>
	<?php
	echo do_shortcode( '[woocommerce_checkout]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce shortcode output.

	if ( proddisp_store_option( 'show_recommendations', false ) && WC()->cart && ! WC()->cart->is_empty() && ! is_wc_endpoint_url( 'order-received' ) ) :
		$pd_ids      = array_filter( array_map( 'absint', (array) WC()->cart->get_cross_sells() ) );
		$pd_products = $pd_ids ? wc_get_products(
			array(
				'include'    => $pd_ids,
				'limit'      => 4,
				'status'     => 'publish',
				'visibility' => 'catalog',
			)
		) : array();

		if ( $pd_products ) :
			?>
			<section class="pd-st-recommendations">
				<h2><?php esc_html_e( 'Complete your order', 'product-display' ); ?></h2>
				<?php if ( ! proddisp_store_render_product_list( $pd_products, 'checkout' ) ) : ?>
					<?php woocommerce_product_loop_start(); ?>
					<?php foreach ( $pd_products as $pd_product ) { ?>
						<?php
						$GLOBALS['post'] = get_post( $pd_product->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
						setup_postdata( $GLOBALS['post'] );
						wc_get_template_part( 'content', 'product' );
						?>
					<?php } ?>
					<?php woocommerce_product_loop_end(); ?>
					<?php wp_reset_postdata(); ?>
				<?php endif; ?>
			</section>
			<?php
		endif;
	endif;
	?>
</div>
<?php
do_action( 'proddisp_store_checkout_after', $pd_context );

proddisp_store_get_footer();
