<?php
/**
 * Checkout form (Essential store template).
 *
 * Forked from WooCommerce core for Product Display store template.
 * Theme overrides still take priority. Keep hooks and form fields in sync with core.
 *
 * @package Product_Display
 * @version 9.4.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$pd_sticky = (bool) proddisp_store_option( 'sticky_summary', true, 'checkout' );

do_action( 'woocommerce_before_checkout_form', $checkout );

// If checkout registration is disabled and not logged in, the user cannot checkout.
if ( ! $checkout->is_registration_enabled() && $checkout->is_registration_required() && ! is_user_logged_in() ) {
	echo esc_html( apply_filters( 'woocommerce_checkout_must_be_logged_in_message', __( 'You must be logged in to checkout.', 'product-display' ) ) );
	return;
}

?>

<form name="checkout" method="post" class="checkout woocommerce-checkout" action="<?php echo esc_url( wc_get_checkout_url() ); ?>" enctype="multipart/form-data" aria-label="<?php echo esc_attr__( 'Checkout', 'product-display' ); ?>">

	<?php do_action( 'proddisp_store_checkout_before_columns', $checkout ); ?>

	<div class="pd-st-checkout__grid">
	<div class="pd-st-checkout__details">

	<?php if ( $checkout->get_checkout_fields() ) : ?>

		<?php do_action( 'woocommerce_checkout_before_customer_details' ); ?>

		<div class="col2-set" id="customer_details">
			<div class="col-1">
				<?php do_action( 'woocommerce_checkout_billing' ); ?>
			</div>

			<div class="col-2">
				<?php do_action( 'woocommerce_checkout_shipping' ); ?>
			</div>
		</div>

		<?php do_action( 'woocommerce_checkout_after_customer_details' ); ?>

	<?php endif; ?>

	<?php do_action( 'proddisp_store_checkout_after_customer_details', $checkout ); ?>

	</div>

	<div class="pd-st-checkout__summary<?php echo $pd_sticky ? ' pd-st-sticky' : ''; ?>">
	<?php do_action( 'proddisp_store_checkout_before_summary', $checkout ); ?>
	
	<?php do_action( 'woocommerce_checkout_before_order_review_heading' ); ?>
	
	<h3 id="order_review_heading"><?php esc_html_e( 'Your order', 'product-display' ); ?></h3>
	
	<?php do_action( 'woocommerce_checkout_before_order_review' ); ?>

	<div id="order_review" class="woocommerce-checkout-review-order">
		<?php do_action( 'woocommerce_checkout_order_review' ); ?>
	</div>

	<?php do_action( 'woocommerce_checkout_after_order_review' ); ?>

	<?php do_action( 'proddisp_store_checkout_after_summary', $checkout ); ?>
	</div>
	</div>

</form>

<?php do_action( 'woocommerce_after_checkout_form', $checkout ); ?>
