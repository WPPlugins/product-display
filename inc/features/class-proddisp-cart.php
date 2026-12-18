<?php
/**
 * Floating Side Cart Feature for Product Display.
 *
 * @package Product_Display
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PRODDISP_Cart {

	protected static $_instance = null;

	public static function get_instance() {
		if ( is_null( self::$_instance ) ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	public function __construct() {
		// AJAX Cart endpoints
		add_action( 'wp_ajax_proddisp_get_cart', array( $this, 'ajax_get_cart' ) );
		add_action( 'wp_ajax_nopriv_proddisp_get_cart', array( $this, 'ajax_get_cart' ) );

		add_action( 'wp_ajax_proddisp_update_cart_quantity', array( $this, 'ajax_update_quantity' ) );
		add_action( 'wp_ajax_nopriv_proddisp_update_cart_quantity', array( $this, 'ajax_update_quantity' ) );

		add_action( 'wp_ajax_proddisp_remove_cart_item', array( $this, 'ajax_remove_item' ) );
		add_action( 'wp_ajax_nopriv_proddisp_remove_cart_item', array( $this, 'ajax_remove_item' ) );

		add_action( 'wp_ajax_proddisp_apply_cart_coupon', array( $this, 'ajax_apply_coupon' ) );
		add_action( 'wp_ajax_nopriv_proddisp_apply_cart_coupon', array( $this, 'ajax_apply_coupon' ) );

		add_action( 'wp_ajax_proddisp_remove_cart_coupon', array( $this, 'ajax_remove_coupon' ) );
		add_action( 'wp_ajax_nopriv_proddisp_remove_cart_coupon', array( $this, 'ajax_remove_coupon' ) );

		add_action( 'wp_ajax_proddisp_undo_cart_remove', array( $this, 'ajax_undo_remove' ) );
		add_action( 'wp_ajax_nopriv_proddisp_undo_cart_remove', array( $this, 'ajax_undo_remove' ) );

		add_action( 'wp_ajax_proddisp_cart_add_to_cart', array( $this, 'ajax_add_to_cart' ) );
		add_action( 'wp_ajax_nopriv_proddisp_cart_add_to_cart', array( $this, 'ajax_add_to_cart' ) );

		// Enqueue scripts & styles
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		// Render launcher & drawer in footer
		add_action( 'wp_footer', array( $this, 'render_cart_elements' ) );

		// Log cart event when item is added via WooCommerce hook
		add_action( 'woocommerce_add_to_cart', array( $this, 'on_woocommerce_add_to_cart' ), 10, 6 );
	}

	/**
	 * Log add-to-cart event.
	 */
	public function on_woocommerce_add_to_cart( $cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data ) {
		$target_id = $variation_id ? $variation_id : $product_id;
		if ( class_exists( 'PRODDISP_Cart_Analytics' ) ) {
			PRODDISP_Cart_Analytics::record_event( $target_id, 'add' );
		}
	}

	/**
	 * Enqueue front-end assets.
	 */
	public function enqueue_assets() {
		if ( is_admin() || ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		if ( ! PRODDISP_Cart_Settings::is_cart_enabled() ) {
			return;
		}

		// Enqueue FontAwesome if not already enqueued
		wp_enqueue_style( 'wcps-font-awesome' );

		// Enqueue cart stylesheet
		wp_enqueue_style(
			'proddisp-cart-style',
			PRODDISP_PLUGIN_URL . 'assets/build/css/wcps-cart-style.min.css',
			array( 'wcps-font-awesome' ),
			PRODDISP_VERSION
		);

		// Enqueue cart script
		wp_enqueue_script(
			'proddisp-cart',
			PRODDISP_PLUGIN_URL . 'assets/build/js/wcps-cart.min.js',
			array( 'jquery' ),
			PRODDISP_VERSION,
			true
		);

		$settings = PRODDISP_Cart_Settings::get_settings();

		// Enqueue WooCommerce checkout scripts if one-click direct checkout is enabled
		if ( ! empty( $settings['enable_one_click_checkout'] ) ) {
			if ( class_exists( 'WC_Frontend_Scripts' ) ) {
				WC_Frontend_Scripts::load_scripts();
			}
			wp_enqueue_script( 'wc-checkout' );
			wp_enqueue_script( 'wc-country-select' );
			wp_enqueue_script( 'wc-address-i18n' );
			wp_enqueue_style( 'woocommerce-general' );
			wp_enqueue_style( 'woocommerce-layout' );

			$ajax_url          = function_exists( 'WC' ) && WC() ? WC()->ajax_url() : admin_url( 'admin-ajax.php' );
			$wc_ajax_url       = class_exists( 'WC_AJAX' ) ? WC_AJAX::get_endpoint( '%%endpoint%%' ) : admin_url( 'admin-ajax.php' );
			$checkout_endpoint = class_exists( 'WC_AJAX' ) ? WC_AJAX::get_endpoint( 'checkout' ) : ( function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : '' );

			wp_localize_script( 'wc-checkout', 'wc_checkout_params', array(
				'ajax_url'                  => $ajax_url,
				'wc_ajax_url'               => $wc_ajax_url,
				'update_order_review_nonce' => wp_create_nonce( 'update-order-review' ),
				'apply_coupon_nonce'        => wp_create_nonce( 'apply-coupon' ),
				'remove_coupon_nonce'       => wp_create_nonce( 'remove-coupon' ),
				'option_guest_checkout'     => get_option( 'woocommerce_enable_guest_checkout' ),
				'checkout_url'              => $checkout_endpoint,
				'is_checkout'               => ( function_exists( 'is_checkout' ) && is_checkout() ) ? 1 : 0,
				'debug_mode'                => defined( 'WP_DEBUG' ) && WP_DEBUG,
				'i18n_checkout_error'       => esc_attr__( 'Error processing checkout. Please try again.', 'woocommerce' ),
			) );

			if ( function_exists( 'WC' ) && WC() && isset( WC()->countries ) ) {
				wp_localize_script( 'wc-country-select', 'wc_country_select_params', array(
					'countries'              => wp_json_encode( WC()->countries->get_countries() ),
					'i18n_select_state_text' => esc_attr__( 'Select an option&hellip;', 'woocommerce' ),
					'i18n_no_matches'        => esc_attr__( 'No matches found', 'woocommerce' ),
					'i18n_ajax_error'        => esc_attr__( 'Loading failed', 'woocommerce' ),
					'i18n_input_too_short_1' => esc_attr__( 'Please enter 1 or more characters', 'woocommerce' ),
					'i18n_input_too_short_n' => esc_attr__( 'Please enter %qty% or more characters', 'woocommerce' ),
					'i18n_input_too_long_1'  => esc_attr__( 'Please delete 1 character', 'woocommerce' ),
					'i18n_input_too_long_n'  => esc_attr__( 'Please delete %qty% characters', 'woocommerce' ),
					'i18n_selection_too_long_1' => esc_attr__( 'You can only select 1 item', 'woocommerce' ),
					'i18n_selection_too_long_n' => esc_attr__( 'You can only select %qty% items', 'woocommerce' ),
					'i18n_load_more'         => esc_attr__( 'Loading more results&hellip;', 'woocommerce' ),
					'i18n_searching'         => esc_attr__( 'Searching&hellip;', 'woocommerce' ),
				) );

				wp_localize_script( 'wc-address-i18n', 'wc_address_i18n_params', array(
					'locale'             => wp_json_encode( WC()->countries->get_country_locale() ),
					'locale_fields'      => wp_json_encode( WC()->countries->get_default_address_fields() ),
					'i18n_required_text' => esc_attr__( 'required', 'woocommerce' ),
					'i18n_optional_text' => esc_attr__( 'optional', 'woocommerce' ),
				) );
			}
		}

		wp_localize_script( 'proddisp-cart', 'proddisp_cart_params', array(
			'ajax_url'        => admin_url( 'admin-ajax.php' ),
			'nonce'           => wp_create_nonce( 'proddisp-cart-nonce' ),
			'currency_symbol' => get_woocommerce_currency_symbol(),
			'settings'        => $settings,
			'cart_url'        => wc_get_cart_url(),
			'checkout_url'    => wc_get_checkout_url(),
		) );
	}

	/**
	 * Render floating button launcher and slide drawer markup.
	 */
	public function render_cart_elements() {
		if ( is_admin() || ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		if ( ! PRODDISP_Cart_Settings::is_cart_enabled() ) {
			return;
		}

		$settings   = PRODDISP_Cart_Settings::get_settings();
		$cart_count = WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
		$pos_class  = sanitize_html_class( 'wcps-cart-pos-' . $settings['floating_button_position'] );
		$style_class= sanitize_html_class( 'wcps-cart-style-' . $settings['floating_button_style'] );
		$size_class = sanitize_html_class( 'wcps-cart-size-' . $settings['floating_button_size'] );
		$drawer_pos      = sanitize_html_class( 'wcps-drawer-' . $settings['drawer_position'] );
		$one_click_class = ! empty( $settings['enable_one_click_checkout'] ) ? 'has-one-click-checkout' : '';
		$btn_display     = ! empty( $settings['one_click_button_display'] ) ? $settings['one_click_button_display'] : 'both';
		$hide_wc_class   = ( 'footer_only' === $btn_display ) ? 'wcps-hide-wc-place-order' : '';

		$launcher_style = sprintf(
			'background-color: %s; color: %s;',
			esc_attr( $settings['floating_button_color'] ),
			esc_attr( $settings['floating_button_text_color'] )
		);

		$drawer_style = sprintf(
			'--wcps-cart-drawer-width: %dpx; --wcps-cart-accent: %s; --wcps-cart-btn-color: %s; --wcps-cart-btn-text: %s;',
			absint( $settings['drawer_width'] ),
			esc_attr( $settings['floating_button_color'] ),
			esc_attr( $settings['checkout_button_color'] ),
			esc_attr( $settings['checkout_button_text_color'] )
		);
		?>
		<?php if ( ! empty( $settings['enable_floating_button'] ) ) : ?>
		<!-- StoreDisplay Floating Cart Launcher -->
		<div id="wcps-floating-cart-launcher" class="<?php echo esc_attr( "{$pos_class} {$style_class} {$size_class}" ); ?>" style="<?php echo esc_attr( $launcher_style ); ?>" title="<?php esc_attr_e( 'View Cart', 'product-display' ); ?>">
			<div class="wcps-cart-launcher-inner">
				<i class="<?php echo esc_attr( $settings['floating_icon'] ? $settings['floating_icon'] : 'fas fa-shopping-bag' ); ?>"></i>
				<span class="wcps-cart-badge <?php echo $cart_count > 0 ? 'has-items' : ''; ?>"><?php echo esc_html( $cart_count ); ?></span>
			</div>
		</div>
		<?php endif; ?>

		<!-- StoreDisplay Side Cart Drawer -->
		<div id="wcps-side-cart-drawer" class="<?php echo esc_attr( trim( "{$drawer_pos} {$one_click_class} {$hide_wc_class}" ) ); ?>" style="<?php echo esc_attr( $drawer_style ); ?>" aria-hidden="true" data-button-display="<?php echo esc_attr( $btn_display ); ?>">
			<div class="wcps-side-cart-backdrop"></div>
			<div class="wcps-side-cart-panel">
				<!-- Header -->
				<div class="wcps-cart-header">
					<div class="wcps-cart-header-title">
						<i class="<?php echo esc_attr( $settings['floating_icon'] ); ?>"></i>
						<h3><?php echo esc_html( $settings['drawer_header_title'] ); ?></h3>
						<span class="wcps-header-count">(<span class="wcps-count-num"><?php echo esc_html( $cart_count ); ?></span>)</span>
					</div>
					<button type="button" class="wcps-cart-close" aria-label="<?php esc_attr_e( 'Close Cart', 'product-display' ); ?>">
						<i class="fas fa-times"></i>
					</button>
				</div>

				<!-- Free Shipping Progress Bar -->
				<?php if ( ! empty( $settings['enable_free_shipping_bar'] ) ) : ?>
				<div class="wcps-free-shipping-container">
					<div class="wcps-shipping-message"></div>
					<div class="wcps-shipping-progress">
						<div class="wcps-shipping-progress-fill" style="width: 0%;"></div>
					</div>
				</div>
				<?php endif; ?>

				<!-- Items Container (AJAX loaded) -->
				<div class="wcps-cart-body">
					<div class="wcps-cart-items-wrapper">
						<div class="wcps-cart-loading">
							<i class="fas fa-spinner fa-spin"></i>
						</div>
					</div>

					<!-- Embedded One-Click Direct Checkout Section -->
					<?php if ( ! empty( $settings['enable_one_click_checkout'] ) && class_exists( 'WC_Checkout' ) ) :
						$checkout = WC()->checkout();
						if ( ! $checkout ) {
							$checkout = new WC_Checkout();
						}
					?>
					<div class="wcps-embedded-checkout-section <?php echo esc_attr( $hide_wc_class ); ?>" style="<?php echo $cart_count === 0 ? 'display: none;' : ''; ?>">
						<!-- Auto-Fill Toolbar -->
						<?php if ( ! empty( $settings['enable_autofill'] ) ) : ?>
						<div class="wcps-autofill-banner">
							<div class="wcps-autofill-info">
								<i class="fas fa-bolt"></i>
								<span><?php esc_html_e( 'Saved your details before?', 'product-display' ); ?></span>
							</div>
							<div class="wcps-autofill-actions">
								<button type="button" class="wcps-btn-autofill" id="wcps-btn-autofill">
									<i class="fas fa-magic"></i> <?php esc_html_e( 'Auto-Fill', 'product-display' ); ?>
								</button>
								<button type="button" class="wcps-btn-clear-autofill" id="wcps-btn-clear-autofill" style="display:none;" title="<?php esc_attr_e( 'Clear stored info', 'product-display' ); ?>">
									<i class="fas fa-undo"></i>
								</button>
							</div>
						</div>
						<?php endif; ?>

						<?php
						$btn_display = ! empty( $settings['one_click_button_display'] ) ? $settings['one_click_button_display'] : 'both';
						$form_classes = array( 'checkout', 'woocommerce-checkout', 'wcps-direct-checkout-form' );
						if ( 'footer_only' === $btn_display ) {
							$form_classes[] = 'wcps-hide-wc-place-order';
						}
						?>
						<form name="checkout" method="post" class="<?php echo esc_attr( implode( ' ', $form_classes ) ); ?>" action="<?php echo esc_url( wc_get_checkout_url() ); ?>" enctype="multipart/form-data" data-button-display="<?php echo esc_attr( $btn_display ); ?>">
							<div class="wcps-checkout-heading">
								<i class="fas fa-lock"></i>
								<h5><?php echo esc_html( ! empty( $settings['one_click_checkout_title'] ) ? $settings['one_click_checkout_title'] : __( 'Express Direct Checkout', 'product-display' ) ); ?></h5>
							</div>

							<div class="wcps-checkout-error-notice" style="display:none;"></div>

							<!-- Billing Fields -->
							<div class="wcps-checkout-billing-fields">
								<h6 class="wcps-section-subheading"><i class="fas fa-user"></i> <?php esc_html_e( 'Customer & Delivery Info', 'product-display' ); ?></h6>
								<div class="woocommerce-billing-fields__field-wrapper">
									<?php
									$fields = $checkout->get_checkout_fields( 'billing' );
									foreach ( $fields as $key => $field ) {
										woocommerce_form_field( $key, $field, $checkout->get_value( $key ) );
									}
									?>
								</div>
							</div>

							<!-- Order Review / Payment Gateways -->
							<div class="wcps-checkout-payment-section <?php echo esc_attr( $hide_wc_class ); ?>">
								<h6 class="wcps-section-subheading"><i class="fas fa-credit-card"></i> <?php esc_html_e( 'Payment Method', 'product-display' ); ?></h6>
								<div id="order_review" class="woocommerce-checkout-review-order">
									<table class="woocommerce-checkout-review-order-table" style="display:none;"></table>
									<div id="payment" class="woocommerce-checkout-payment">
										<?php
										// Render WooCommerce payment gateways and Place Order button
										woocommerce_checkout_payment();
										?>
									</div>
								</div>
							</div>
						</form>
					</div>
					<?php endif; ?>
				</div>

				<!-- Footer: Subtotal, Coupon, Buttons -->
				<div class="wcps-cart-footer">
					<?php if ( ! empty( $settings['enable_coupon'] ) ) : ?>
					<div class="wcps-cart-coupon-box">
						<div class="wcps-coupon-toggle">
							<i class="fas fa-tag"></i> <span><?php esc_html_e( 'Have a promotional code?', 'product-display' ); ?></span>
							<i class="fas fa-chevron-down wcps-toggle-chevron"></i>
						</div>
						<div class="wcps-coupon-form" style="display: none;">
							<input type="text" class="wcps-coupon-input" placeholder="<?php esc_attr_e( 'Enter coupon code', 'product-display' ); ?>" />
							<button type="button" class="wcps-coupon-submit"><?php esc_html_e( 'Apply', 'product-display' ); ?></button>
						</div>
						<div class="wcps-coupon-message"></div>
						<div class="wcps-suggested-coupons" style="display: none;">
							<div class="wcps-suggested-toggle">
								<i class="fas fa-ticket-alt"></i> <span><?php esc_html_e( 'Available Coupons', 'product-display' ); ?></span>
								<i class="fas fa-chevron-down wcps-toggle-chevron"></i>
							</div>
							<div class="wcps-suggested-chips-list" style="display: none;"></div>
						</div>
					</div>
					<?php endif; ?>

					<div class="wcps-cart-totals">
						<div class="wcps-cart-subtotal-row">
							<span><?php esc_html_e( 'Subtotal:', 'product-display' ); ?></span>
							<span class="wcps-cart-subtotal-amount">0</span>
						</div>
						<div class="wcps-cart-discounts-wrapper" style="display: none;"></div>
						<div class="wcps-cart-total-row">
							<span class="wcps-cart-total-label"><?php esc_html_e( 'Total:', 'product-display' ); ?></span>
							<span class="wcps-cart-total-amount-wrap">
								<del class="wcps-cart-original-total" style="display: none;"></del>
								<span class="wcps-cart-final-total">0</span>
							</span>
						</div>
						<p class="wcps-cart-tax-notice"><?php esc_html_e( 'Taxes and shipping calculated at checkout', 'product-display' ); ?></p>
					</div>

					<div class="wcps-cart-actions">
						<?php if ( empty( $settings['enable_one_click_checkout'] ) ) : ?>
						<a href="<?php echo esc_url( wc_get_checkout_url() ); ?>" class="wcps-btn-checkout" id="wcps-btn-checkout">
							<?php echo esc_html( $settings['checkout_button_text'] ); ?>
						</a>
						<?php else : ?>
							<?php
							$btn_display = ! empty( $settings['one_click_button_display'] ) ? $settings['one_click_button_display'] : 'both';
							$complete_order_text = ! empty( $settings['complete_order_button_text'] ) ? $settings['complete_order_button_text'] : __( 'Complete Order', 'product-display' );
							?>
							<?php if ( 'wc_only' !== $btn_display ) : ?>
							<button type="button" class="wcps-btn-checkout wcps-btn-complete-order" id="wcps-btn-complete-order">
								<i class="fas fa-lock"></i> <span class="wcps-btn-text"><?php echo esc_html( $complete_order_text ); ?></span>
							</button>
							<?php endif; ?>
						<?php endif; ?>
						<a href="<?php echo esc_url( wc_get_cart_url() ); ?>" class="wcps-btn-view-cart">
							<?php echo esc_html( $settings['view_cart_button_text'] ); ?>
						</a>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * AJAX payload compiler for the cart drawer.
	 */
	public function get_cart_payload() {
		if ( ! class_exists( 'WooCommerce' ) || ! WC()->cart ) {
			return array(
				'count'          => 0,
				'subtotal_raw'   => 0,
				'subtotal_html'  => wc_price( 0 ),
				'html'           => '',
				'empty'          => true,
				'shipping'       => array( 'threshold' => 100, 'remaining' => 100, 'percent' => 0, 'unlocked' => false ),
			);
		}

		$cart        = WC()->cart;
		$items_count = $cart->get_cart_contents_count();
		$subtotal    = $cart->get_subtotal();
		$settings    = PRODDISP_Cart_Settings::get_settings();
		$threshold   = floatval( $settings['free_shipping_threshold'] );

		// Free shipping calculation
		$percent = 0;
		$remaining = 0;
		$unlocked = false;
		if ( $threshold > 0 ) {
			$remaining = max( 0, $threshold - $subtotal );
			$percent   = min( 100, round( ( $subtotal / $threshold ) * 100 ) );
			$unlocked  = $subtotal >= $threshold;
		}

		$total_raw        = $cart->get_total( 'edit' );
		$total_html       = wc_price( $total_raw );
		$discount_total   = $cart->get_discount_total();
		$discount_tax     = $cart->get_discount_tax();
		$total_discount   = $discount_total + $discount_tax;
		$has_discount     = ( $total_discount > 0 );
		$applied_coupons  = array();

		foreach ( $cart->get_applied_coupons() as $c_code ) {
			$discount_amount = $cart->get_coupon_discount_amount( $c_code ) + $cart->get_coupon_discount_tax_amount( $c_code );
			$applied_coupons[] = array(
				'code'          => $c_code,
				'discount_html' => wc_price( $discount_amount ),
				'discount_raw'  => $discount_amount,
			);
		}

		// Selected / suggested coupons from settings
		$selected_codes    = ! empty( $settings['selected_coupons'] ) && is_array( $settings['selected_coupons'] ) ? $settings['selected_coupons'] : array();
		$suggested_coupons = array();
		if ( ! empty( $selected_codes ) ) {
			foreach ( $selected_codes as $s_code ) {
				$c_id = wc_get_coupon_id_by_code( $s_code );
				if ( $c_id ) {
					$c = new WC_Coupon( $c_id );
					$type   = $c->get_discount_type();
					$amount = $c->get_amount();
					if ( 'percent' === $type ) {
						$label = $amount . '% off';
					} elseif ( $amount > 0 ) {
						$formatted_price = html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
						$label           = $formatted_price . ' off';
					} else {
						$label = __( 'Free Shipping', 'product-display' );
					}
					$suggested_coupons[] = array(
						'code'        => $s_code,
						'discount'    => $label,
						'description' => $c->get_description(),
						'is_applied'  => $cart->has_discount( $s_code ),
					);
				}
			}
		}

		ob_start();
		if ( $items_count === 0 ) {
			?>
			<div class="wcps-cart-empty">
				<div class="wcps-cart-empty-icon">
					<i class="fas fa-shopping-basket"></i>
				</div>
				<h4><?php echo esc_html( $settings['empty_cart_text'] ? $settings['empty_cart_text'] : __( 'Your cart is empty', 'product-display' ) ); ?></h4>
				<a href="<?php echo esc_url( $settings['empty_cart_button_url'] ? $settings['empty_cart_button_url'] : wc_get_page_permalink( 'shop' ) ); ?>" class="wcps-btn-continue-shopping">
					<?php echo esc_html( $settings['empty_cart_button_text'] ? $settings['empty_cart_button_text'] : __( 'Start Shopping', 'product-display' ) ); ?>
				</a>
			</div>
			<?php
		} else {
			echo '<div class="wcps-cart-items-list">';
			foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
				$_product   = apply_filters( 'woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key );
				$product_id = apply_filters( 'woocommerce_cart_item_product_id', $cart_item['product_id'], $cart_item, $cart_item_key );

				if ( $_product && $_product->exists() && $cart_item['quantity'] > 0 ) {
					$product_permalink = apply_filters( 'woocommerce_cart_item_permalink', $_product->is_visible() ? $_product->get_permalink( $cart_item ) : '', $cart_item, $cart_item_key );
					$thumbnail         = apply_filters( 'woocommerce_cart_item_thumbnail', $_product->get_image( array( 70, 70 ) ), $cart_item, $cart_item_key );
					$product_price     = apply_filters( 'woocommerce_cart_item_price', WC()->cart->get_product_price( $_product ), $cart_item, $cart_item_key );
					?>
					<div class="wcps-cart-item" data-cart-item-key="<?php echo esc_attr( $cart_item_key ); ?>">
						<div class="wcps-item-thumb">
							<?php if ( $product_permalink ) : ?>
								<a href="<?php echo esc_url( $product_permalink ); ?>"><?php echo $thumbnail; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
							<?php else : ?>
								<?php echo $thumbnail; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php endif; ?>
						</div>
						<div class="wcps-item-info">
							<div class="wcps-item-title-row">
								<h5 class="wcps-item-title">
									<?php if ( $product_permalink ) : ?>
										<a href="<?php echo esc_url( $product_permalink ); ?>"><?php echo esc_html( $_product->get_name() ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $_product->get_name() ); ?>
									<?php endif; ?>
								</h5>
								<button type="button" class="wcps-item-remove" data-cart-item-key="<?php echo esc_attr( $cart_item_key ); ?>" title="<?php esc_attr_e( 'Remove item', 'product-display' ); ?>">
									<i class="fas fa-trash-alt"></i>
								</button>
							</div>
							<div class="wcps-item-meta">
								<?php echo wc_get_formatted_cart_item_data( $cart_item ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</div>
							<div class="wcps-item-bottom">
								<div class="wcps-item-qty">
									<button type="button" class="wcps-qty-btn wcps-qty-minus" data-action="minus">-</button>
									<input type="number" class="wcps-qty-input" value="<?php echo esc_attr( $cart_item['quantity'] ); ?>" min="1" max="<?php echo esc_attr( $_product->get_max_purchase_quantity() > 0 ? $_product->get_max_purchase_quantity() : 999 ); ?>" data-cart-item-key="<?php echo esc_attr( $cart_item_key ); ?>" />
									<button type="button" class="wcps-qty-btn wcps-qty-plus" data-action="plus">+</button>
								</div>
								<div class="wcps-item-price">
									<?php echo $product_price; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								</div>
							</div>
						</div>
					</div>
					<?php
				}
			}
			echo '</div>'; // .wcps-cart-items-list

			// Cross-sells / Upsells if enabled
			if ( ! empty( $settings['enable_upsell'] ) ) {
				$cross_sells = $cart->get_cross_sells();
				if ( ! empty( $cross_sells ) ) {
					?>
					<div class="wcps-cart-upsells">
						<h6 class="wcps-upsells-heading"><?php echo esc_html( $settings['upsell_title'] ); ?></h6>
						<div class="wcps-upsells-grid">
							<?php
							foreach ( array_slice( $cross_sells, 0, 3 ) as $upsell_id ) {
								$upsell_prod = wc_get_product( $upsell_id );
								if ( $upsell_prod && $upsell_prod->is_purchasable() && $upsell_prod->is_in_stock() ) {
									?>
									<div class="wcps-upsell-card">
										<a href="<?php echo esc_url( $upsell_prod->get_permalink() ); ?>" class="wcps-upsell-thumb">
											<?php echo $upsell_prod->get_image( array( 50, 50 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										</a>
										<div class="wcps-upsell-details">
											<span class="wcps-upsell-title"><?php echo esc_html( $upsell_prod->get_name() ); ?></span>
											<span class="wcps-upsell-price"><?php echo $upsell_prod->get_price_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
										</div>
										<button type="button" class="wcps-btn-upsell-add" data-product-id="<?php echo esc_attr( $upsell_id ); ?>">
											+ <?php esc_html_e( 'Add', 'product-display' ); ?>
										</button>
									</div>
									<?php
								}
							}
							?>
						</div>
					</div>
					<?php
				}
			}
		}
		$items_html = ob_get_clean();

		return array(
			'count'               => $items_count,
			'subtotal_raw'        => $subtotal,
			'subtotal_html'       => WC()->cart->get_cart_subtotal(),
			'total_raw'           => $total_raw,
			'total_html'          => $total_html,
			'has_discount'        => $has_discount,
			'discount_total_raw'  => $total_discount,
			'discount_total_html' => wc_price( $total_discount ),
			'applied_coupons'     => $applied_coupons,
			'suggested_coupons'   => $suggested_coupons,
			'html'                => $items_html,
			'empty'               => ( $items_count === 0 ),
			'shipping'            => array(
				'threshold'      => $threshold,
				'remaining'      => $remaining,
				'remaining_html' => wc_price( $remaining ),
				'percent'        => $percent,
				'unlocked'       => $unlocked,
				'success_msg'    => $settings['free_shipping_success_text'],
				'progress_msg'   => str_replace( '{amount}', wc_price( $remaining ), $settings['free_shipping_progress_text'] ),
			),
		);
	}

	/**
	 * AJAX: Get cart contents.
	 */
	public function ajax_get_cart() {
		check_ajax_referer( 'proddisp-cart-nonce', 'nonce' );
		wp_send_json_success( $this->get_cart_payload() );
	}

	/**
	 * AJAX: Update item quantity.
	 */
	public function ajax_update_quantity() {
		check_ajax_referer( 'proddisp-cart-nonce', 'nonce' );

		$item_key = isset( $_POST['cart_item_key'] ) ? sanitize_text_field( wp_unslash( $_POST['cart_item_key'] ) ) : '';
		$quantity = isset( $_POST['quantity'] ) ? absint( $_POST['quantity'] ) : 1;

		if ( ! empty( $item_key ) && WC()->cart ) {
			if ( $quantity <= 0 ) {
				WC()->cart->remove_cart_item( $item_key );
			} else {
				WC()->cart->set_quantity( $item_key, $quantity, true );
			}
			WC()->cart->calculate_totals();
			wp_send_json_success( $this->get_cart_payload() );
		}

		wp_send_json_error( array( 'message' => __( 'Could not update item', 'product-display' ) ) );
	}

	/**
	 * AJAX: Remove item from cart.
	 */
	public function ajax_remove_item() {
		check_ajax_referer( 'proddisp-cart-nonce', 'nonce' );

		$item_key = isset( $_POST['cart_item_key'] ) ? sanitize_text_field( wp_unslash( $_POST['cart_item_key'] ) ) : '';

		if ( ! empty( $item_key ) && WC()->cart ) {
			$cart_item = WC()->cart->get_cart_item( $item_key );
			if ( $cart_item ) {
				if ( class_exists( 'PRODDISP_Cart_Analytics' ) ) {
					PRODDISP_Cart_Analytics::record_event( $cart_item['product_id'], 'remove' );
				}
				WC()->cart->remove_cart_item( $item_key );
				WC()->cart->calculate_totals();

				$payload = $this->get_cart_payload();
				$payload['removed_notice'] = sprintf(
					__( '"%s" was removed.', 'product-display' ),
					$cart_item['data']->get_name()
				);
				wp_send_json_success( $payload );
			}
		}

		wp_send_json_error( array( 'message' => __( 'Item not found in cart', 'product-display' ) ) );
	}

	/**
	 * AJAX: Apply coupon.
	 */
	public function ajax_apply_coupon() {
		check_ajax_referer( 'proddisp-cart-nonce', 'nonce' );

		$code = isset( $_POST['coupon_code'] ) ? sanitize_text_field( wp_unslash( $_POST['coupon_code'] ) ) : '';

		if ( empty( $code ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a coupon code', 'product-display' ) ) );
		}

		if ( WC()->cart->has_discount( $code ) ) {
			wp_send_json_error( array( 'message' => __( 'Coupon code already applied!', 'product-display' ) ) );
		}

		$result = WC()->cart->apply_coupon( $code );

		if ( $result ) {
			WC()->cart->calculate_totals();
			$payload = $this->get_cart_payload();
			$payload['message'] = __( 'Coupon applied successfully!', 'product-display' );
			wp_send_json_success( $payload );
		} else {
			$notices = wc_get_notices( 'error' );
			$msg     = ! empty( $notices ) ? reset( $notices )['notice'] : __( 'Invalid coupon code', 'product-display' );
			wc_clear_notices();
			wp_send_json_error( array( 'message' => wp_strip_all_tags( $msg ) ) );
		}
	}

	/**
	 * AJAX: Remove coupon.
	 */
	public function ajax_remove_coupon() {
		check_ajax_referer( 'proddisp-cart-nonce', 'nonce' );

		$code = isset( $_POST['coupon_code'] ) ? sanitize_text_field( wp_unslash( $_POST['coupon_code'] ) ) : '';

		if ( ! empty( $code ) && function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->remove_coupon( $code );
			WC()->cart->calculate_totals();
			$payload = $this->get_cart_payload();
			$payload['message'] = sprintf( __( 'Coupon "%s" removed.', 'product-display' ), $code );
			wp_send_json_success( $payload );
		}

		wp_send_json_error( array( 'message' => __( 'Could not remove coupon', 'product-display' ) ) );
	}

	/**
	 * AJAX: Undo item remove.
	 */
	public function ajax_undo_remove() {
		check_ajax_referer( 'proddisp-cart-nonce', 'nonce' );
		// WooCommerce session restore if needed
		wp_send_json_success( $this->get_cart_payload() );
	}

	/**
	 * AJAX: Add item to cart (e.g. from upsells).
	 */
	public function ajax_add_to_cart() {
		check_ajax_referer( 'proddisp-cart-nonce', 'nonce' );

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$quantity   = isset( $_POST['quantity'] ) ? absint( $_POST['quantity'] ) : 1;

		if ( $product_id > 0 && function_exists( 'WC' ) && WC()->cart ) {
			$cart_item_key = WC()->cart->add_to_cart( $product_id, $quantity );
			if ( $cart_item_key ) {
				WC()->cart->calculate_totals();
				wp_send_json_success( $this->get_cart_payload() );
			}
		}

		wp_send_json_error( array( 'message' => __( 'Could not add item to cart', 'product-display' ) ) );
	}
}
