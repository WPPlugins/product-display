<?php
/**
 * Cart Settings Handler for Product Display Admin.
 *
 * @package Product_Display
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PRODDISP_Cart_Settings {

	protected static $_instance = null;

	public static function get_instance() {
		if ( is_null( self::$_instance ) ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	public function __construct() {
		add_action( 'wp_ajax_proddisp_get_cart_settings', array( $this, 'get_cart_settings' ) );
		add_action( 'wp_ajax_proddisp_save_cart_settings', array( $this, 'save_cart_settings' ) );
		add_action( 'wp_ajax_proddisp_get_wc_coupons', array( $this, 'get_wc_coupons' ) );
	}

	/**
	 * Get default settings for cart.
	 */
	public static function get_default_settings() {
		$shop_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url();

		return array(
			'enable_cart'                => true,
			'enable_floating_button'     => true,
			'auto_open_on_add'           => true,
			'floating_button_position'   => 'bottom-right',
			'floating_button_style'      => 'circle',
			'floating_button_color'      => '#0170B9',
			'floating_button_text_color' => '#ffffff',
			'floating_button_size'       => 'medium',
			'floating_icon'              => 'fas fa-shopping-bag',
			'drawer_position'            => 'right',
			'drawer_width'               => 420,
			'drawer_bg_color'            => '#ffffff',
			'drawer_header_title'        => 'Shopping Cart',
			'enable_free_shipping_bar'   => true,
			'free_shipping_threshold'    => 100,
			'free_shipping_success_text' => '🎉 Congratulations! You have unlocked Free Shipping!',
			'free_shipping_progress_text'=> 'Add {amount} more to unlock Free Shipping!',
			'enable_coupon'              => true,
			'selected_coupons'           => array(),
			'enable_upsell'              => true,
			'upsell_title'               => 'You Might Also Like',
			'enable_one_click_checkout'  => true,
			'enable_autofill'            => true,
			'one_click_checkout_title'   => 'Express Direct Checkout',
			'complete_order_button_text' => 'Complete Order',
			'one_click_button_display'   => 'both',
			'checkout_button_text'       => 'Proceed to Checkout',
			'checkout_button_color'      => '#0170B9',
			'checkout_button_text_color' => '#ffffff',
			'view_cart_button_text'      => 'View Cart',
			'empty_cart_text'            => 'Your shopping bag is empty.',
			'empty_cart_button_text'     => 'Start Shopping',
			'empty_cart_button_url'      => $shop_url,
		);
	}

	/**
	 * Get cart settings.
	 */
	public static function get_settings() {
		$defaults = self::get_default_settings();
		$saved    = get_option( 'proddisp_cart_settings', array() );
		return wp_parse_args( $saved, $defaults );
	}

	/**
	 * Check if cart is enabled.
	 */
	public static function is_cart_enabled() {
		$settings = self::get_settings();
		return ! empty( $settings['enable_cart'] );
	}

	/**
	 * Check if floating launcher button is enabled.
	 */
	public static function is_floating_button_enabled() {
		$settings = self::get_settings();
		return self::is_cart_enabled() && ! empty( $settings['enable_floating_button'] );
	}

	/**
	 * AJAX endpoint to retrieve cart settings.
	 */
	public function get_cart_settings() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'proddisp_admin_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid security token', 'product-display' ) ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'product-display' ) ) );
		}

		wp_send_json_success( self::get_settings() );
	}

	/**
	 * AJAX endpoint to save cart settings.
	 */
	public function save_cart_settings() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'proddisp_admin_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid security token', 'product-display' ) ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'product-display' ) ) );
		}

		$raw = isset( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( is_string( $raw ) ) {
			$raw = json_decode( $raw, true );
		}

		if ( ! is_array( $raw ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data format', 'product-display' ) ) );
		}

		$clean = array(
			'enable_cart'                => ! empty( $raw['enable_cart'] ),
			'enable_floating_button'     => ! empty( $raw['enable_floating_button'] ),
			'auto_open_on_add'           => ! empty( $raw['auto_open_on_add'] ),
			'floating_button_position'   => sanitize_key( $raw['floating_button_position'] ?? 'bottom-right' ),
			'floating_button_style'      => sanitize_key( $raw['floating_button_style'] ?? 'circle' ),
			'floating_button_color'      => sanitize_hex_color( $raw['floating_button_color'] ?? '#0170B9' ),
			'floating_button_text_color' => sanitize_hex_color( $raw['floating_button_text_color'] ?? '#ffffff' ),
			'floating_button_size'       => sanitize_key( $raw['floating_button_size'] ?? 'medium' ),
			'floating_icon'              => sanitize_text_field( $raw['floating_icon'] ?? 'fas fa-shopping-bag' ),
			'drawer_position'            => in_array( $raw['drawer_position'] ?? 'right', array( 'right', 'left' ), true ) ? $raw['drawer_position'] : 'right',
			'drawer_width'               => absint( $raw['drawer_width'] ?? 420 ),
			'drawer_bg_color'            => sanitize_hex_color( $raw['drawer_bg_color'] ?? '#ffffff' ),
			'drawer_header_title'        => sanitize_text_field( $raw['drawer_header_title'] ?? 'Shopping Cart' ),
			'enable_free_shipping_bar'   => ! empty( $raw['enable_free_shipping_bar'] ),
			'free_shipping_threshold'    => floatval( $raw['free_shipping_threshold'] ?? 100 ),
			'free_shipping_success_text' => sanitize_text_field( $raw['free_shipping_success_text'] ?? '' ),
			'free_shipping_progress_text'=> sanitize_text_field( $raw['free_shipping_progress_text'] ?? '' ),
			'enable_coupon'              => ! empty( $raw['enable_coupon'] ),
			'selected_coupons'           => ! empty( $raw['selected_coupons'] ) && is_array( $raw['selected_coupons'] ) ? array_values( array_map( 'sanitize_text_field', $raw['selected_coupons'] ) ) : array(),
			'enable_upsell'              => ! empty( $raw['enable_upsell'] ),
			'upsell_title'               => sanitize_text_field( $raw['upsell_title'] ?? 'You Might Also Like' ),
			'enable_one_click_checkout'  => ! empty( $raw['enable_one_click_checkout'] ),
			'enable_autofill'            => ! empty( $raw['enable_autofill'] ),
			'one_click_checkout_title'   => sanitize_text_field( $raw['one_click_checkout_title'] ?? 'Express Direct Checkout' ),
			'complete_order_button_text' => sanitize_text_field( $raw['complete_order_button_text'] ?? 'Complete Order' ),
			'one_click_button_display'   => in_array( $raw['one_click_button_display'] ?? 'both', array( 'both', 'footer_only', 'wc_only' ), true ) ? $raw['one_click_button_display'] : 'both',
			'checkout_button_text'       => sanitize_text_field( $raw['checkout_button_text'] ?? 'Proceed to Checkout' ),
			'checkout_button_color'      => sanitize_hex_color( $raw['checkout_button_color'] ?? '#0170B9' ),
			'checkout_button_text_color' => sanitize_hex_color( $raw['checkout_button_text_color'] ?? '#ffffff' ),
			'view_cart_button_text'      => sanitize_text_field( $raw['view_cart_button_text'] ?? 'View Cart' ),
			'empty_cart_text'            => sanitize_text_field( $raw['empty_cart_text'] ?? '' ),
			'empty_cart_button_text'     => sanitize_text_field( $raw['empty_cart_button_text'] ?? '' ),
			'empty_cart_button_url'      => esc_url_raw( $raw['empty_cart_button_url'] ?? '' ),
		);

		update_option( 'proddisp_cart_settings', $clean );
		wp_send_json_success( array( 'message' => __( 'Cart settings saved successfully', 'product-display' ) ) );
	}

	/**
	 * AJAX endpoint to retrieve published WooCommerce coupons.
	 */
	public function get_wc_coupons() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'proddisp_admin_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid security token', 'product-display' ) ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'product-display' ) ) );
		}

		if ( ! class_exists( 'WooCommerce' ) ) {
			wp_send_json_success( array() );
		}

		$posts = get_posts( array(
			'post_type'      => 'shop_coupon',
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'orderby'        => 'title',
			'order'          => 'ASC',
		) );

		$coupons = array();
		foreach ( $posts as $post ) {
			$coupon = new WC_Coupon( $post->ID );
			$type   = $coupon->get_discount_type();
			$amount = $coupon->get_amount();
			if ( 'percent' === $type ) {
				$label = $amount . '% off';
			} elseif ( $amount > 0 ) {
				$formatted_price = html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
				$label           = $formatted_price . ' off';
			} else {
				$label = __( 'Free Shipping', 'product-display' );
			}

			$coupons[] = array(
				'id'          => $post->ID,
				'code'        => $coupon->get_code(),
				'description' => $coupon->get_description(),
				'discount'    => $label,
				'amount'      => $amount,
				'type'        => $type,
			);
		}

		wp_send_json_success( $coupons );
	}
}
