<?php
/**
 * Wishlist Feature for Product Display.
 *
 * @package Product_Display.
 */

// Exit if accessed directly.
if ( ! defined('ABSPATH') ) {
	exit;
}

/**
 * Class PRODDISP_Compare.
 *
 * This class handles the compare functionality for product display.
 */
class PRODDISP_Wishlist {
	/**
	 * The single instance of the class.
	 */
	protected static $_instance = null;

	/**
	 * Main Instance.
	 */
	public static function get_instance() {
		if ( is_null(self::$_instance) ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action('wp_ajax_proddisp_add_to_wishlist', array( $this, 'add_to_wishlist' ));
		add_action('wp_ajax_nopriv_proddisp_add_to_wishlist', array( $this, 'add_to_wishlist' ));
		add_action('wp_ajax_proddisp_remove_from_wishlist', array( $this, 'remove_from_wishlist' ));
		add_action('wp_ajax_nopriv_proddisp_remove_from_wishlist', array( $this, 'remove_from_wishlist' ));
		add_action('wp_ajax_proddisp_toggle_wishlist', array( $this, 'toggle_wishlist' ));
		add_action('wp_ajax_nopriv_proddisp_toggle_wishlist', array( $this, 'toggle_wishlist' ));
		add_action('wp_ajax_proddisp_get_wishlist', array( $this, 'get_wishlist' ));
		add_action('wp_ajax_nopriv_proddisp_get_wishlist', array( $this, 'get_wishlist' ));

		// Register shortcode for wishlist page.
		add_shortcode('product_wishlist', array( $this, 'wishlist_shortcode' ));

		add_action('wp_footer', array( $this, 'render_wishlist_modal' ));
	}

	/**
	 * Render the wishlist button for a product.
	 *
	 * @param Product_Display $product Product object.
	 * @return string HTML for the wishlist button.
	 */
	public function render_wishlist_button( $product ) {
		$product_id = $product->get_id();
		$in_wishlist = $this->is_in_wishlist($product_id);

		$button_class = $in_wishlist ? 'wcps-wishlist-button in-wishlist' : 'wcps-wishlist-button';
		$button_text = $in_wishlist ? __('Remove from Wishlist', 'product-display') : __('Add to Wishlist', 'product-display');
		$button_title = $in_wishlist ? __('Remove from Wishlist', 'product-display') : __('Add to Wishlist', 'product-display');

		$output = '<a href="#" class="' . esc_attr($button_class) . '" data-product-id="' . esc_attr($product_id) . '" title="' . esc_attr($button_title) . '">';
		$output .= '<span class="wcps-icon wcps-icon-heart"></span>';
		$output .= '<span class="wcps-button-text">' . esc_html($button_text) . '</span>';
		$output .= '</a>';

		return $output;
	}

	/**
	 * Check if a product is in wishlist.
	 *
	 * @param int $product_id Product ID.
	 * @return bool True if in wishlist.
	 */
	public function is_in_wishlist( $product_id ) {
		$wishlist_items = $this->get_wishlist_items();
		return in_array($product_id, $wishlist_items);
	}

	/**
	 * Get wishlist items from cookie or user meta.
	 *
	 * @return array Array of product IDs.
	 */
	public function get_wishlist_items() {
		$wishlist_items = array();

		// For logged in users, store in user meta.
		if ( is_user_logged_in() ) {
			$user_id = get_current_user_id();
			$wishlist_items = get_user_meta($user_id, 'proddisp_wishlist_items', true);

			if ( ! is_array($wishlist_items) ) {
				$wishlist_items = array();
			}
		}
		// For guests, use cookies.
		else {
			if ( isset($_COOKIE['proddisp_wishlist_items']) ) {
				$wishlist_items = explode(',', sanitize_text_field(wp_unslash($_COOKIE['proddisp_wishlist_items'])));
				$wishlist_items = array_map('absint', $wishlist_items);
				$wishlist_items = array_filter($wishlist_items);
			}
		}

		return $wishlist_items;
	}

	/**
	 * Toggle product in wishlist via AJAX.
	 */
	public function toggle_wishlist() {
		check_ajax_referer('wcps-nonce', 'nonce');

		$product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;

		if ( ! $product_id ) {
			wp_send_json_error(array( 'message' => __('Invalid product ID', 'product-display') ));
		}

		$wishlist_items = $this->get_wishlist_items();
		$in_wishlist = in_array($product_id, $wishlist_items);

		// If product is in wishlist, remove it.
		if ( $in_wishlist ) {
			$wishlist_items = array_diff($wishlist_items, array( $product_id ));
			$message = __('Product removed from wishlist', 'product-display');
		}
		// If product is not in wishlist, add it.
		else {
			$wishlist_items[] = $product_id;
			$message = __('Product added to wishlist', 'product-display');
		}

		// Save wishlist items.
		$this->save_wishlist_items($wishlist_items);

		wp_send_json_success(array(
			'message' => $message,
			'count' => count($wishlist_items),
			'in_wishlist' => ! $in_wishlist, // Toggle the state.
		));
	}

	/**
	 * Add product to wishlist via AJAX.
	 */
	public function add_to_wishlist() {
		check_ajax_referer('wcps-nonce', 'nonce');

		$product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;

		if ( ! $product_id ) {
			wp_send_json_error(array( 'message' => __('Invalid product ID', 'product-display') ));
		}

		$wishlist_items = $this->get_wishlist_items();

		if ( ! in_array($product_id, $wishlist_items) ) {
			$wishlist_items[] = $product_id;
			$this->save_wishlist_items($wishlist_items);
		}

		wp_send_json_success(array(
			'message' => __('Product added to wishlist', 'product-display'),
			'count' => count($wishlist_items),
		));
	}

	/**
	 * Remove product from wishlist via AJAX.
	 */
	public function remove_from_wishlist() {
		check_ajax_referer('wcps-nonce', 'nonce');

		$product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;

		if ( ! $product_id ) {
			wp_send_json_error(array( 'message' => __('Invalid product ID', 'product-display') ));
		}

		$wishlist_items = $this->get_wishlist_items();

		if ( in_array($product_id, $wishlist_items) ) {
			$wishlist_items = array_diff($wishlist_items, array( $product_id ));
			$this->save_wishlist_items($wishlist_items);
		}

		wp_send_json_success(array(
			'message' => __('Product removed from wishlist', 'product-display'),
			'count' => count($wishlist_items),
		));
	}

	/**
	 * Save wishlist items.
	 *
	 * @param array $items Array of product IDs.
	 */
	private function save_wishlist_items( $items ) {
		$items = array_map('absint', $items);
		$items = array_filter($items);

		// For logged in users, save to user meta.
		if ( is_user_logged_in() ) {
			$user_id = get_current_user_id();
			update_user_meta($user_id, 'proddisp_wishlist_items', $items);
		}
		// For guests, save to cookie.
		else {
			setcookie(
				'proddisp_wishlist_items',
				implode(',', $items),
				time() + ( 86400 * 30 ), // 30 days.
				'/'
			);
		}
	}

	/**
	 * Get wishlist items via AJAX.
	 */
	public function get_wishlist() {
		check_ajax_referer('wcps-nonce', 'nonce');

		$wishlist_items = $this->get_wishlist_items();

		ob_start();
		$this->render_wishlist_products($wishlist_items);
		$wishlist_html = ob_get_clean();

		wp_send_json_success(array(
			'html' => $wishlist_html,
		));
	}

	/**
	 * Render wishlist products.
	 *
	 * @param array $product_ids Array of product IDs.
	 */
	public function render_wishlist_products( $product_ids ) {
		if ( empty($product_ids) ) {
			echo '<p>' . esc_html__('Your wishlist is empty.', 'product-display') . '</p>';
			return;
		}

		$products = array();
		foreach ( $product_ids as $product_id ) {
			$product = wc_get_product($product_id);
			if ( $product ) {
				$products[] = $product;
			}
		}

		if ( empty($products) ) {
			echo '<p>' . esc_html__('No valid products in your wishlist.', 'product-display') . '</p>';
			return;
		}

		?>
		<div class="wcps-wishlist-products">
			<?php foreach ( $products as $product ) { ?>
				<div class="wcps-wishlist-product">
					<div class="wcps-wishlist-product-image">
						<a href="<?php echo esc_url(get_permalink($product->get_id())); ?>">
							<?php echo wp_kses_post($product->get_image('thumbnail')); ?>
						</a>
					</div>
					<div class="wcps-wishlist-product-content">
						<h3 class="wcps-wishlist-product-title">
							<a href="<?php echo esc_url(get_permalink($product->get_id())); ?>">
								<?php echo esc_html($product->get_name()); ?>
							</a>
						</h3>
						<div class="wcps-wishlist-product-price">
							<?php echo wp_kses_post($product->get_price_html()); ?>
						</div>
						<div class="wcps-wishlist-product-actions">
							<?php
								echo wp_kses_post(
									apply_filters(
										'woocommerce_loop_add_to_cart_link',
										sprintf(
											'<a href="%s" data-quantity="%s" class="%s" %s>%s</a>',
											esc_url($product->add_to_cart_url()),
											esc_attr(1),
											esc_attr('button wcps-wishlist-add-to-cart'),
											wc_implode_html_attributes(array(
												'data-product_id'  => $product->get_id(),
												'data-product_sku' => $product->get_sku(),
												'aria-label'       => $product->add_to_cart_description(),
												'rel'              => 'nofollow',
											)),
											esc_html($product->add_to_cart_text())
										),
										$product
									)
								);
							?>
							<a href="#" class="wcps-wishlist-remove-item" data-product_id="<?php echo esc_attr($product->get_id()); ?>">
								<?php esc_html_e('Remove', 'product-display'); ?>
							</a>
						</div>
					</div>
				</div>
			<?php } ?>
		</div>
		<?php
	}



	/**
	 * Wishlist page shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Shortcode output [proddisp_wishlist].
	 */
	public function wishlist_shortcode( $atts ) {
		$atts = shortcode_atts(array(
			'title' => __('My Wishlist', 'product-display'),
		), $atts, 'proddisp_wishlist');

		ob_start();

		echo '<div class="wcps-wishlist-page">';
		echo '<h1>' . esc_html($atts['title']) . '</h1>';

		$wishlist_items = $this->get_wishlist_items();
		$this->render_wishlist_products($wishlist_items);

		echo '</div>';

		return ob_get_clean();
	}


	public function render_wishlist_modal() {
		?>
		<div id="wcps-wishlist-modal" class="wcps-modal wishlist-modal-container" style="display: none;">
			<div class="wcps-modal-content">
				<div class="wcps-modal-header">
					<h2><?php esc_html_e('My Wishlist', 'product-display'); ?></h2>
					<span class="wcps-modal-close">&times;</span>
				</div>
				<div class="wcps-modal-body">
					<div id="wcps-wishlist-container">
						<!-- Wishlist items will be loaded here via AJAX. -->
					</div>
				</div>
				<div class="wcps-modal-footer">
					<?php
					// Get wishlist page URL if set.
					$wishlist_page_id = get_option('proddisp_wishlist_page_id');
					if ( $wishlist_page_id ) {
						?>
						<a href="<?php echo esc_url(get_permalink($wishlist_page_id)); ?>" class="button wcps-button-primary">
							<?php esc_html_e('View Wishlist Page', 'product-display'); ?>
						</a>
						<?php
					}
					?>
				</div>
			</div>
		</div>
		<?php
	}
}
