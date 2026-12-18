<?php
/**
 * Store template: Shop / Essential.
 *
 * Replaces the theme's shop page. Keeps the WooCommerce archive hook contract
 * so Shop Page Integration positions and third-party plugins keep working.
 *
 * Override in a theme: {theme}/product-display/store/shop/essential/template.php
 *
 * @package Product_Display
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

proddisp_store_get_header( 'shop' );

$pd_context = proddisp_store_context();
$pd_sidebar = proddisp_store_sidebar_position();

do_action( 'proddisp_store_shop_before', $pd_context );

// The template prints its own breadcrumb.
remove_action( 'woocommerce_before_main_content', 'woocommerce_breadcrumb', 20 );

/**
 * Hook: woocommerce_before_main_content.
 */
do_action( 'woocommerce_before_main_content' );
?>
<div class="pd-st-shop pd-st-shop--essential pd-st-shop--sidebar-<?php echo esc_attr( $pd_sidebar ); ?>" style="<?php echo proddisp_store_wrapper_style(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped with esc_attr(). ?>">

	<?php
	if ( proddisp_store_option( 'show_breadcrumb', true ) ) {
		proddisp_store_breadcrumb();
	}

	do_action( 'proddisp_store_shop_before_header', $pd_context );
	?>

	<?php if ( proddisp_store_option( 'show_hero', true ) ) : ?>
		<header class="pd-st-hero woocommerce-products-header">
			<?php if ( apply_filters( 'woocommerce_show_page_title', true ) ) : ?>
				<h1 class="woocommerce-products-header__title page-title"><?php woocommerce_page_title(); ?></h1>
			<?php endif; ?>
			<?php
			/**
			 * Hook: woocommerce_archive_description.
			 */
			do_action( 'woocommerce_archive_description' );
			?>
		</header>
		<?php
	else :
		remove_action( 'woocommerce_archive_description', 'woocommerce_taxonomy_archive_description', 10 );
		remove_action( 'woocommerce_archive_description', 'woocommerce_product_archive_description', 10 );
		// Other plugins may still print here.
		do_action( 'woocommerce_archive_description' );
	endif;
	?>

	<?php do_action( 'proddisp_store_shop_after_header', $pd_context ); ?>

	<div class="pd-st-shop__layout">
		<?php proddisp_store_sidebar(); ?>

		<div class="pd-st-shop__main">
			<?php if ( woocommerce_product_loop() ) : ?>
				<?php
				proddisp_store_prepare_shop_toolbar();

				// One wrapper around the whole loop region: Shop Integration's
				// "Replace Product Grid" buffers output between before/after
				// shop loop, so no tag may open or close in between.
				?>
				<div class="pd-st-toolbar pd-st-loop">
					<?php
					/**
					 * Hook: woocommerce_before_shop_loop (notices, result count, ordering).
					 */
					do_action( 'woocommerce_before_shop_loop' );

					proddisp_store_render_products();

					/**
					 * Hook: woocommerce_after_shop_loop (pagination).
					 */
					do_action( 'woocommerce_after_shop_loop' );
					?>
				</div>
			<?php else : ?>
				<?php
				/**
				 * Hook: woocommerce_no_products_found.
				 */
				do_action( 'woocommerce_no_products_found' );
				?>
			<?php endif; ?>
		</div>
	</div>
</div>
<?php
/**
 * Hook: woocommerce_after_main_content.
 */
do_action( 'woocommerce_after_main_content' );

do_action( 'proddisp_store_shop_after', $pd_context );

proddisp_store_get_footer( 'shop' );
