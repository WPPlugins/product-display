<?php
/**
 * Cart Analytics for Product Display.
 *
 * @package Product_Display
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PRODDISP_Cart_Analytics {

	protected static $_instance = null;
	private static $table_name = null;

	public static function get_instance() {
		if ( is_null( self::$_instance ) ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	public function __construct() {
		add_action( 'wp_ajax_proddisp_get_cart_analytics', array( $this, 'get_analytics' ) );
		add_action( 'wp_ajax_proddisp_clear_cart_analytics', array( $this, 'clear_analytics' ) );
		add_action( 'wp_ajax_proddisp_record_cart_event', array( $this, 'ajax_record_event' ) );
		add_action( 'wp_ajax_nopriv_proddisp_record_cart_event', array( $this, 'ajax_record_event' ) );
	}

	/**
	 * Get the analytics table name.
	 */
	public static function get_table_name() {
		global $wpdb;
		if ( is_null( self::$table_name ) ) {
			self::$table_name = $wpdb->prefix . 'proddisp_cart_events';
		}
		return self::$table_name;
	}

	/**
	 * Create the analytics table on plugin activation or load.
	 */
	public static function create_table() {
		global $wpdb;
		$table   = self::get_table_name();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE IF NOT EXISTS {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			product_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			user_id BIGINT UNSIGNED DEFAULT 0,
			action VARCHAR(20) NOT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY product_id (product_id),
			KEY user_id (user_id),
			KEY action (action),
			KEY created_at (created_at)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Record a cart event.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $action     'add', 'remove', 'open', 'checkout'.
	 */
	public static function record_event( $product_id, $action ) {
		global $wpdb;
		$table = self::get_table_name();

		$wpdb->insert(
			$table,
			array(
				'product_id' => absint( $product_id ),
				'user_id'    => is_user_logged_in() ? get_current_user_id() : 0,
				'action'     => sanitize_key( $action ),
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%s', '%s' )
		);
	}

	/**
	 * AJAX endpoint to record front-end cart events (like 'open', 'checkout').
	 */
	public function ajax_record_event() {
		$action_type = isset( $_POST['event_action'] ) ? sanitize_key( wp_unslash( $_POST['event_action'] ) ) : '';
		$product_id  = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;

		$allowed = array( 'add', 'remove', 'open', 'checkout' );
		// Public endpoint: only real products, and at most 120 events per visitor every 10 minutes.
		if ( $product_id && ( ! function_exists( 'wc_get_product' ) || ! wc_get_product( $product_id ) ) ) {
			wp_send_json_error( array( 'message' => 'Invalid product' ) );
		}
		$ip       = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$throttle = 'proddisp_cart_evt_' . md5( $ip . '|' . get_current_user_id() );
		$count    = (int) get_transient( $throttle );
		if ( $count >= 120 ) {
			wp_send_json_error( array( 'message' => 'Too many events' ) );
		}
		set_transient( $throttle, $count + 1, 10 * MINUTE_IN_SECONDS );

		if ( in_array( $action_type, $allowed, true ) ) {
			self::record_event( $product_id, $action_type );
			wp_send_json_success();
		}

		wp_send_json_error( array( 'message' => 'Invalid event' ) );
	}

	/**
	 * AJAX: Get analytics data for admin dashboard.
	 */
	public function get_analytics() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'proddisp_admin_nonce' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Security check failed', 'product-display' ) ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Insufficient permissions', 'product-display' ) ) );
		}
		if ( ! PRODDISP_Loader::is_pro_active() ) {
			wp_send_json_error( array( 'message' => __( 'This feature requires Product Display Pro.', 'product-display' ) ) );
		}

		$period = isset( $_POST['period'] ) ? sanitize_text_field( wp_unslash( $_POST['period'] ) ) : '30';
		$days   = absint( $period );
		if ( ! in_array( $days, array( 7, 30, 90, 365 ), true ) ) {
			$days = 30;
		}

		global $wpdb;
		$table = self::get_table_name();

		// Check table existence
		$table_exists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table ) );
		if ( ! $table_exists ) {
			self::create_table();
		}

		$date_limit = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

		// Overview stats
		$total_adds = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE action = 'add' AND created_at >= %s",
				$date_limit
			)
		);

		$total_opens = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE action = 'open' AND created_at >= %s",
				$date_limit
			)
		);

		$total_checkouts = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE action = 'checkout' AND created_at >= %s",
				$date_limit
			)
		);

		$total_removes = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE action = 'remove' AND created_at >= %s",
				$date_limit
			)
		);

		// Conversion rate estimate (Checkouts / Drawer Opens)
		$conversion_rate = $total_opens > 0 ? round( ( $total_checkouts / $total_opens ) * 100, 1 ) : 0;

		// Top added products
		$top_products = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT product_id, COUNT(*) as count 
				 FROM {$table} 
				 WHERE action = 'add' AND product_id > 0 AND created_at >= %s 
				 GROUP BY product_id 
				 ORDER BY count DESC 
				 LIMIT 10",
				$date_limit
			)
		);

		$formatted_top = array();
		foreach ( $top_products as $row ) {
			$product = wc_get_product( $row->product_id );
			if ( $product ) {
				$formatted_top[] = array(
					'id'    => $row->product_id,
					'name'  => $product->get_name(),
					'count' => (int) $row->count,
					'price' => $product->get_price_html(),
					'image' => wp_get_attachment_image_url( $product->get_image_id(), 'thumbnail' ),
				);
			}
		}

		// Timeline by day
		$timeline_raw = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(created_at) as date, action, COUNT(*) as count 
				 FROM {$table} 
				 WHERE created_at >= %s 
				 GROUP BY DATE(created_at), action 
				 ORDER BY date ASC",
				$date_limit
			)
		);

		$timeline = array();
		foreach ( $timeline_raw as $entry ) {
			$d = $entry->date;
			if ( ! isset( $timeline[ $d ] ) ) {
				$timeline[ $d ] = array(
					'date'      => $d,
					'adds'      => 0,
					'opens'     => 0,
					'checkouts' => 0,
				);
			}
			if ( $entry->action === 'add' ) {
				$timeline[ $d ]['adds'] = (int) $entry->count;
			} elseif ( $entry->action === 'open' ) {
				$timeline[ $d ]['opens'] = (int) $entry->count;
			} elseif ( $entry->action === 'checkout' ) {
				$timeline[ $d ]['checkouts'] = (int) $entry->count;
			}
		}

		wp_send_json_success( array(
			'period'          => $days,
			'total_adds'      => $total_adds,
			'total_opens'     => $total_opens,
			'total_checkouts' => $total_checkouts,
			'total_removes'   => $total_removes,
			'conversion_rate' => $conversion_rate,
			'top_products'    => $formatted_top,
			'timeline'        => array_values( $timeline ),
		) );
	}

	/**
	 * AJAX: Clear cart analytics data.
	 */
	public function clear_analytics() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'proddisp_admin_nonce' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Security check failed', 'product-display' ) ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Insufficient permissions', 'product-display' ) ) );
		}

		global $wpdb;
		$table = self::get_table_name();
		$wpdb->query( "TRUNCATE TABLE {$table}" );

		wp_send_json_success( array( 'message' => esc_html__( 'Cart analytics cleared successfully', 'product-display' ) ) );
	}
}
