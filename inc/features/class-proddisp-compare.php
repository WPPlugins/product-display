<?php
/**
 * Compare Feature for Product Display.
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
class PRODDISP_Compare {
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
		add_action('wp_ajax_proddisp_add_to_compare', array( $this, 'add_to_compare' ));
		add_action('wp_ajax_nopriv_proddisp_add_to_compare', array( $this, 'add_to_compare' ));
		add_action('wp_ajax_proddisp_remove_from_compare', array( $this, 'remove_from_compare' ));
		add_action('wp_ajax_nopriv_proddisp_remove_from_compare', array( $this, 'remove_from_compare' ));
		add_action('wp_ajax_proddisp_get_compare_table', array( $this, 'get_compare_table' ));
		add_action('wp_ajax_nopriv_proddisp_get_compare_table', array( $this, 'get_compare_table' ));

		add_action('wp_ajax_proddisp_toggle_compare', array( $this, 'toggle_compare' ));
		add_action('wp_ajax_nopriv_proddisp_toggle_compare', array( $this, 'toggle_compare' ));
		add_action('wp_ajax_proddisp_clear_compare', array( $this, 'clear_compare' ));
		add_action('wp_ajax_nopriv_proddisp_clear_compare', array( $this, 'clear_compare' ));
		
		// Enhanced AJAX handlers for compare modal
		add_action('wp_ajax_proddisp_compare_add_to_cart', array( $this, 'ajax_add_to_cart' ));
		add_action('wp_ajax_nopriv_proddisp_compare_add_to_cart', array( $this, 'ajax_add_to_cart' ));
		
		// Ensure assets are loaded when compare functionality is used
		add_action('wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ));
	}

	/**
	 * Maybe enqueue assets if compare functionality might be used.
	 */
	public function maybe_enqueue_assets() {
		// Only load on frontend
		if ( is_admin() ) {
			return;
		}

		// Only load if compare items exist (user has products in compare)
		// This is more efficient than loading on all shop/product pages
		if ( ! empty( $this->get_compare_items() ) ) {
			// Ensure FontAwesome and feature assets are loaded
			PRODDISP_Assets::get_instance()->enqueue_feature_assets();
		}
	}


	/**
	 * Render the compare button for a product.
	 *
	 * @param Product_Display $product Product object.
	 * @return string HTML for the compare button.
	 */
	public function render_compare_button( $product ) {
		$product_id = $product->get_id();
		$in_compare = $this->is_in_compare($product_id);

		// Update class to match JS selector (.wcps-compare instead of .wcps-compare-button).
		$button_class = $in_compare ? 'wcps-compare in-compare' : 'wcps-compare';
		$button_text = $in_compare ? __('Remove Compare', 'product-display') : __('Compare', 'product-display');

		// Update data attribute to use hyphen instead of underscore (data-product-id vs data-product_id).
		$output = '<a href="#" class="' . esc_attr($button_class) . '" data-product-id="' . esc_attr($product_id) . '">';
		$output .= '<span class="wcps-icon wcps-icon-compare"></span>';
		$output .= '<span class="wcps-button-text">' . esc_html($button_text) . '</span>';
		$output .= '</a>';

		return $output;
	}

	/**
	 * Check if a product is in compare list.
	 *
	 * @param int $product_id Product ID.
	 * @return bool True if in compare list.
	 */
	public function is_in_compare( $product_id ) {
		$compare_items = $this->get_compare_items();
		return in_array($product_id, $compare_items);
	}

	/**
	 * Get compare items from cookie.
	 *
	 * @return array Array of product IDs.
	 */
	public function get_compare_items() {
		$compare_items = array();

		if ( isset($_COOKIE['proddisp_compare_items']) ) {
			$compare_items = explode(',', sanitize_text_field(wp_unslash($_COOKIE['proddisp_compare_items'])));
			$compare_items = array_map('absint', $compare_items);
			$compare_items = array_filter($compare_items);
		}

		return $compare_items;
	}

	/**
	 * Add product to compare list via AJAX.
	 */
	public function add_to_compare() {
		check_ajax_referer('wcps-nonce', 'nonce');

		$product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;

		if ( ! $product_id ) {
			wp_send_json_error(array( 'message' => __('Invalid product ID', 'product-display') ));
		}

		$compare_items = $this->get_compare_items();

		if ( ! in_array($product_id, $compare_items) ) {
			$compare_items[] = $product_id;

			// Limit to 4 products.
			if ( count($compare_items) > 4 ) {
				array_shift($compare_items);
			}

			$this->set_compare_cookie($compare_items);
		}

		wp_send_json_success(array(
			'message' => __('Product added to compare', 'product-display'),
			'count' => count($compare_items),
			'products' => $this->get_compare_products_data($compare_items),
		));
	}

	 /**
	  * Toggle product in compare list (add or remove).
	  * This is needed for the JS functionality.
	  */
	public function toggle_compare() {
		check_ajax_referer('wcps-nonce', 'nonce');

		$product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;

		if ( ! $product_id ) {
			wp_send_json_error(array( 'message' => __('Invalid product ID', 'product-display') ));
		}

		$compare_items = $this->get_compare_items();
		$in_compare = in_array($product_id, $compare_items);

		if ( $in_compare ) {
			// Remove from compare.
			$compare_items = array_diff($compare_items, array( $product_id ));
			$message = __('Product removed from compare', 'product-display');
		} else {
			// Add to compare.
			$compare_items[] = $product_id;

			// Limit to 4 products.
			if ( count($compare_items) > 4 ) {
				array_shift($compare_items);
			}

			$message = __('Product added to compare', 'product-display');
		}

		$this->set_compare_cookie($compare_items);

		wp_send_json_success(array(
			'message' => $message,
			'count' => count($compare_items),
			'in_compare' => ! $in_compare,
			'products' => $this->get_compare_products_data($compare_items),
		));
	}

	/**
	 * Clear all compare items.
	 */
	public function clear_compare() {
		check_ajax_referer('wcps-nonce', 'nonce');

		$this->set_compare_cookie(array());

		wp_send_json_success(array(
			'message' => __('Compare list cleared', 'product-display'),
			'count' => 0,
		));
	}

	/**
	 * Remove product from compare list via AJAX.
	 */
	public function remove_from_compare() {
		check_ajax_referer('wcps-nonce', 'nonce');

		$product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;

		if ( ! $product_id ) {
			wp_send_json_error(array( 'message' => __('Invalid product ID', 'product-display') ));
		}

		$compare_items = $this->get_compare_items();

		if ( in_array($product_id, $compare_items) ) {
			$compare_items = array_diff($compare_items, array( $product_id ));
			$this->set_compare_cookie($compare_items);
		}

		wp_send_json_success(array(
			'message' => __('Product removed from compare', 'product-display'),
			'count' => count($compare_items),
			'products' => $this->get_compare_products_data($compare_items),
		));
	}

	/**
	 * Get product data for compare bar.
	 */
	public function get_compare_products_data( $product_ids ) {
		$products = array();

		foreach ( $product_ids as $product_id ) {
			$product = wc_get_product($product_id);

			if ( $product ) {
				$products[] = array(
					'id' => $product_id,
					'name' => $product->get_name(),
					'image' => wp_get_attachment_image_url($product->get_image_id(), 'thumbnail') ?: wc_placeholder_img_src('thumbnail'),
				);
			}
		}

		return $products;
	}

	/**
	 * Set compare cookie.
	 *
	 * @param array $items Array of product IDs.
	 */
	private function set_compare_cookie( $items ) {
		$items = array_map('absint', $items);
		$items = array_filter($items);

		setcookie(
			'proddisp_compare_items',
			implode(',', $items),
			time() + ( 86400 * 30 ), // 30 days.
			COOKIEPATH,
			COOKIE_DOMAIN,
			is_ssl(),
			true
		);

		// Also set the cookie in $_COOKIE for immediate use.
		$_COOKIE['proddisp_compare_items'] = implode(',', $items);
	}

	/**
	 * Get compare table via AJAX.
	 */
	public function get_compare_table() {
		check_ajax_referer('wcps-nonce', 'nonce');

		$compare_items = $this->get_compare_items();

		ob_start();
		$this->render_compare_table($compare_items);
		$table_html = ob_get_clean();

		wp_send_json_success(array(
			'html' => $table_html,
		));
	}

	/**
	 * Render the compare table.
	 *
	 * @param array $product_ids Array of product IDs.
	 */
	public function render_compare_table( $product_ids ) {
		if ( empty($product_ids) ) {
			echo '<p>' . esc_html__('No products added to compare', 'product-display') . '</p>';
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
			echo '<p>' . esc_html__('No valid products to compare', 'product-display') . '</p>';
			return;
		}

		?>
		<table class="wcps-compare-table">
			<thead>
				<tr>
					<th><?php esc_html_e('Product', 'product-display'); ?></th>
					<?php foreach ( $products as $product ) { ?>
						<th>
							<a href="<?php echo esc_url(get_permalink($product->get_id())); ?>" class="wcps-compare-product-title">
								<?php echo esc_html($product->get_name()); ?>
							</a>
							<a href="#" class="wcps-compare-remove" data-product-id="<?php echo esc_attr($product->get_id()); ?>">
								<span class="wcps-icon wcps-icon-close"></span>
							</a>
						</th>
					<?php } ?>
				</tr>
			</thead>
			<tbody>
				<tr>
					<td><?php esc_html_e('Image', 'product-display'); ?></td>
					<?php foreach ( $products as $product ) { ?>
						<td>
							<a href="<?php echo esc_url(get_permalink($product->get_id())); ?>">
								<?php echo wp_kses_post($product->get_image('thumbnail')); ?>
							</a>
						</td>
					<?php } ?>
				</tr>
				<tr>
					<td><?php esc_html_e('Price', 'product-display'); ?></td>
					<?php foreach ( $products as $product ) { ?>
						<td><?php echo wp_kses_post($product->get_price_html()); ?></td>
					<?php } ?>
				</tr>
				<tr>
					<td><?php esc_html_e('Actions', 'product-display'); ?></td>
					<?php foreach ( $products as $product ) { ?>
						<td>
							<div class="wcps-compare-actions">
								<!-- AJAX Add to Cart Button -->
								<button type="button" 
									class="button wcps-ajax-add-to-cart" 
									data-product-id="<?php echo esc_attr($product->get_id()); ?>"
									data-product-sku="<?php echo esc_attr($product->get_sku()); ?>"
									<?php echo $product->is_purchasable() && $product->is_in_stock() ? '' : 'disabled'; ?>
								>
									<span class="wcps-button-text"><?php echo esc_html($product->add_to_cart_text()); ?></span>
								</button>
								
								<!-- Wishlist Button -->
								<?php if ( class_exists('PRODDISP_Wishlist') ) : ?>
									<?php 
									$wishlist = PRODDISP_Wishlist::get_instance();
									$in_wishlist = $wishlist->is_in_wishlist($product->get_id());
									$wishlist_class = $in_wishlist ? 'wcps-compare-wishlist in-wishlist' : 'wcps-compare-wishlist';
									$wishlist_text = $in_wishlist ? __('Remove from Wishlist', 'product-display') : __('Add to Wishlist', 'product-display');
									?>
									<button type="button" 
										class="button <?php echo esc_attr($wishlist_class); ?>" 
										data-product-id="<?php echo esc_attr($product->get_id()); ?>"
									>
										<span class="wcps-icon wcps-icon-heart"></span>
										<span class="wcps-button-text"><?php echo esc_html($wishlist_text); ?></span>
									</button>
								<?php endif; ?>
							</div>
						</td>
					<?php } ?>
				</tr>
				<tr>
					<td><?php esc_html_e('Description', 'product-display'); ?></td>
					<?php foreach ( $products as $product ) { ?>
						<td><?php echo wp_kses_post($product->get_short_description()); ?></td>
					<?php } ?>
				</tr>
				<tr>
					<td><?php esc_html_e('SKU', 'product-display'); ?></td>
					<?php foreach ( $products as $product ) { ?>
						<td><?php echo esc_html($product->get_sku() ? $product->get_sku() : '—'); ?></td>
					<?php } ?>
				</tr>
				<tr>
					<td><?php esc_html_e('Rating', 'product-display'); ?></td>
					<?php foreach ( $products as $product ) { ?>
						<td>
							<?php if ( $product->get_average_rating() > 0 ) : ?>
								<?php echo wp_kses_post(wc_get_rating_html($product->get_average_rating())); ?>
							<?php else : ?>
								—
							<?php endif; ?>
						</td>
					<?php } ?>
				</tr>
				<tr>
					<td><?php esc_html_e('Weight', 'product-display'); ?></td>
					<?php foreach ( $products as $product ) { ?>
						<td>
							<?php
							if ( $product->get_weight() ) {
								echo esc_html($product->get_weight() . ' ' . get_option('woocommerce_weight_unit'));
							} else {
								echo '—';
							}
							?>
						</td>
					<?php } ?>
				</tr>
				<tr>
					<td><?php esc_html_e('Dimensions', 'product-display'); ?></td>
					<?php foreach ( $products as $product ) { ?>
						<td>
							<?php
							if ( $product->has_dimensions() ) {
								echo esc_html(wc_format_dimensions($product->get_dimensions(false)));
							} else {
								echo '—';
							}
							?>
						</td>
					<?php } ?>
				</tr>
			</tbody>
		</table>
		<?php
	}

	/**
	 * AJAX Add to Cart from Compare Modal
	 */
	public function ajax_add_to_cart() {
		check_ajax_referer('wcps-nonce', 'nonce');

		$product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
		$quantity = isset($_POST['quantity']) ? absint($_POST['quantity']) : 1;

		if ( ! $product_id ) {
			wp_send_json_error(array( 'message' => __('Invalid product ID', 'product-display') ));
		}

		$product = wc_get_product($product_id);

		if ( ! $product ) {
			wp_send_json_error(array( 'message' => __('Product not found', 'product-display') ));
		}

		if ( ! $product->is_purchasable() ) {
			wp_send_json_error(array( 'message' => __('This product cannot be purchased', 'product-display') ));
		}

		if ( ! $product->is_in_stock() ) {
			wp_send_json_error(array( 'message' => __('This product is out of stock', 'product-display') ));
		}

		// Add to cart
		$cart_item_key = WC()->cart->add_to_cart($product_id, $quantity);

		if ( $cart_item_key ) {
			// Get cart fragments for updating cart count
			WC_AJAX::get_refreshed_fragments();
			
			wp_send_json_success(array(
				'message' => sprintf(__('%s has been added to your cart', 'product-display'), $product->get_name()),
				'cart_count' => WC()->cart->get_cart_contents_count(),
				'cart_total' => WC()->cart->get_cart_total(),
				'fragments' => WC_AJAX::get_refreshed_fragments()
			));
		} else {
			wp_send_json_error(array( 'message' => __('Failed to add product to cart', 'product-display') ));
		}
	}
}
