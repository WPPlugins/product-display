<?php
/**
 * Quickview Feature for Product Display.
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
class PRODDISP_Quickview {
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
		add_action('wp_ajax_proddisp_quickview', array( $this, 'load_quickview' ));
		add_action('wp_ajax_nopriv_proddisp_quickview', array( $this, 'load_quickview' ));

		// Add quickview template hooks.
		add_action('proddisp_quickview_before_product_summary', 'woocommerce_show_product_images', 20);
		add_action('proddisp_quickview_product_summary', 'woocommerce_template_single_title', 5);
		add_action('proddisp_quickview_product_summary', 'woocommerce_template_single_rating', 10);
		add_action('proddisp_quickview_product_summary', 'woocommerce_template_single_price', 15);
		add_action('proddisp_quickview_product_summary', 'woocommerce_template_single_excerpt', 20);
		add_action('proddisp_quickview_product_summary', 'woocommerce_template_single_add_to_cart', 25);
		add_action('proddisp_quickview_product_summary', 'woocommerce_template_single_meta', 30);
	}

	/**
	 * Load quickview content via AJAX.
	 */
	public function load_quickview() {
		check_ajax_referer('wcps-nonce', 'nonce');

		$product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;

		if ( ! $product_id ) {
			wp_send_json_error(array( 'message' => __('Invalid product ID', 'product-display') ));
		}

		global $post, $product;

		$post = get_post($product_id);
		setup_postdata($post);
		$product = wc_get_product($product_id);

		ob_start();
		$this->quickview_template($product);
		$html = ob_get_clean();

		wp_reset_postdata();

		wp_send_json_success(array( 'html' => $html ));
	}

	/**
	 * Quickview template.
	 *
	 * @param Product_Display $product Product object.
	 */
	private function quickview_template( $product ) {
		?>
		<div class="wcps-quickview-content woocommerce">
			<div id="product-<?php echo esc_attr($product->get_id()); ?>" <?php wc_product_class('', $product); ?>>
				<div class="wcps-quickview-wrapper">
					<div class="wcps-quickview-images">
						<?php do_action('proddisp_quickview_before_product_summary', $product); ?>
					</div>
					<div class="wcps-quickview-summary">
						<div class="summary entry-summary">
							<?php do_action('proddisp_quickview_product_summary', $product); ?>
						</div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}

// Initialize the class.
function proddisp_quickview() {
	return PRODDISP_Quickview::get_instance();
}

// Start the quickview functionality.
proddisp_quickview();
