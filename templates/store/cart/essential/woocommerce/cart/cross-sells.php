<?php
/**
 * Cross-sells (Essential store template).
 *
 * Forked from WooCommerce core for Product Display store template.
 * Theme overrides still take priority. Keep hooks and form fields in sync with core.
 *
 * @package Product_Display
 * @version 9.6.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! proddisp_store_option( 'show_cross_sells', true, 'cart' ) ) {
	return;
}

if ( $cross_sells ) : ?>

	<div class="cross-sells pd-st-cross-sells">
		<?php
		$heading = apply_filters( 'woocommerce_product_cross_sells_products_heading', __( 'You may be interested in&hellip;', 'product-display' ) );

		if ( $heading ) :
			?>
			<h2><?php echo esc_html( $heading ); ?></h2>
		<?php endif; ?>

		<?php if ( ! proddisp_store_render_product_list( $cross_sells, 'cart' ) ) : ?>
			<?php woocommerce_product_loop_start(); ?>

			<?php foreach ( $cross_sells as $cross_sell ) { ?>

				<?php
					$post_object = get_post( $cross_sell->get_id() );

					setup_postdata( $GLOBALS['post'] = $post_object ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, Squiz.PHP.DisallowMultipleAssignments.Found

					wc_get_template_part( 'content', 'product' );
				?>

			<?php } ?>

			<?php woocommerce_product_loop_end(); ?>
		<?php endif; ?>

	</div>
	<?php
endif;

wp_reset_postdata();
