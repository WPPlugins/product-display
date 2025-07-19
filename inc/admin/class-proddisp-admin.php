<?php
/**
 * Admin functionality for Product Display
 *
 * @package Product_Display
 */

// Exit if accessed directly
if ( ! defined('ABSPATH') ) {
	exit;
}

/**
 * Class PRODDISP_Admin
 *
 * This class handles the admin functionality of the Product Display plugin.
 */
class PRODDISP_Admin {
	/**
	 * The single instance of the class
	 */
	protected static $_instance = null;

	/**
	 * Main Instance
	 */
	public static function get_instance() {
		if ( is_null(self::$_instance) ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	/**
	 * Layout styles and modes
	 */
	public function __construct() {
		// Add menu items
		add_action('admin_menu', array($this, 'add_menu_items'));
		
		// Register AJAX handlers
		add_action('wp_ajax_proddisp_save_shortcode', array($this, 'ajax_save_shortcode'));
		add_action('wp_ajax_proddisp_get_attribute_terms', array($this, 'proddisp_get_attribute_terms_callback'));
		add_action('wp_ajax_proddisp_delete_showcase', array($this, 'ajax_delete_showcase'));
		add_action('wp_ajax_proddisp_bulk_delete_showcases', array($this, 'ajax_bulk_delete_showcases'));
		add_action('wp_ajax_proddisp_get_shortcode_preview', array($this, 'ajax_get_shortcode_preview'));
		
		// Register form handler
		add_action('admin_post_proddisp_create_showcase', array($this, 'handle_create_showcase'));
	}

	/**
	 * Add menu items
	 */
	public function add_menu_items() {
		add_menu_page(
			__('Product Display', 'product-display'),
			__('Product Display', 'product-display'),
			'manage_options',
			'product-display',
			array( $this, 'render_main_page' ),
			PRODDISP_PLUGIN_URL . 'assets/logo/logo.png',
			58
		);

		add_submenu_page(
			'product-display',
			__('Create Showcase', 'product-display'),
			__('Create Showcase', 'product-display'),
			'manage_options',
			'product-display-create',
			array( $this, 'render_layout_selection_page' ) 
		);

		add_submenu_page(
			'product-display',
			__('Get Started', 'product-display'),
			__('Get Started', 'product-display'),
			'manage_options',
			'product-display-get-started',
			array( $this, 'render_get_started_page' ) 
		);
	}

	/**
	 * Render the main admin page
	 */
	public function render_main_page() {

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array(
				'message' => __( 'You do not have permission to perform this action', 'product-display' ),
			) );
		}

		// Get saved showcases
		$showcases = get_option('proddisp_saved_showcases', array());

		// Pagination settings
		$per_page = 10;
		$current_page = 1;

		// Process search and pagination with nonce verification
		$admin_page_nonce = isset($_REQUEST['proddisp_admin_nonce']) ? sanitize_text_field(wp_unslash($_REQUEST['proddisp_admin_nonce'])) : '';
		$nonce_verified = wp_verify_nonce($admin_page_nonce, 'proddisp_admin_actions');

		// Search functionality
		$search_query = '';
		if ( isset($_GET['s']) && $nonce_verified ) {
			$search_query = sanitize_text_field(wp_unslash($_GET['s']));
		} elseif ( isset($_GET['s']) && ! $nonce_verified ) {
			// Invalid nonce, add error message.
			add_settings_error(
				'proddisp_messages',
				'security_error',
				__('Security verification failed. Please try again.', 'product-display'),
				'error'
			);
		}

		// Process pagination with the same nonce
		if ( isset($_GET['paged']) && $nonce_verified ) {
			$current_page = max(1, intval($_GET['paged']));
		} elseif ( isset($_GET['paged']) && ! $nonce_verified ) {
			// Invalid nonce for pagination, silently fail and use first page
			$current_page = 1;
		}

		// Filter showcases if search is active
		if ( ! empty($search_query) ) {
			$filtered_showcases = array();
			foreach ( $showcases as $id => $showcase ) {
				if ( stripos($showcase['name'], $search_query) !== false ) {
					$filtered_showcases[ $id ] = $showcase;
				}
			}
			$showcases = $filtered_showcases;
		}

		// Get total and calculate pagination
		$total_items = count($showcases);
		$total_pages = ceil($total_items / $per_page);

		// Check if current page is beyond available pages after filtering/deleting
		if ($current_page > $total_pages && $total_pages > 0) {
			$current_page = $total_pages;
			// Redirect to the correct page to avoid empty page display
			$redirect_url = add_query_arg(array(
				'page' => 'product-display',
				'paged' => $current_page,
				'proddisp_admin_nonce' => $admin_page_nonce,
			), admin_url('admin.php'));
			
			// Add search query if it exists
			if (!empty($search_query)) {
				$redirect_url = add_query_arg('s', $search_query, $redirect_url);
			}
			
			wp_redirect($redirect_url);
			exit;
		} elseif ($total_items == 0) {
			// If no items at all, reset to page 1
			$current_page = 1;
		}

		// Slice array for current page
		$offset = ( $current_page - 1 ) * $per_page;
		$current_showcases = array_slice($showcases, $offset, $per_page, true);

		// Create a nonce for all admin actions (search, pagination)
		$admin_nonce = wp_create_nonce('proddisp_admin_actions');

		// Display settings errors if any
		settings_errors('proddisp_messages');
		?>
		<div class="wrap wcps-admin">
			<?php wp_nonce_field('wcps-nonce', 'proddisp_nonce'); ?>
				<h1 class="wp-heading-inline"><?php esc_html_e('Product Display', 'product-display'); ?></h1>
				<a href="<?php echo esc_url(admin_url('admin.php?page=product-display-create')); ?>" class="page-title-action">
				<?php esc_html_e('Add New', 'product-display'); ?>
				</a>

				<!-- Search Form -->
				<form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
					<input type="hidden" name="page" value="product-display">
					<input type="hidden" name="proddisp_admin_nonce" value="<?php echo esc_attr($admin_nonce); ?>">
					<p class="search-box">
						<label class="screen-reader-text" for="showcase-search-input"><?php esc_html_e('Search Showcases', 'product-display'); ?></label>
						<input type="search" id="showcase-search-input" name="s" value="<?php echo esc_attr($search_query); ?>" placeholder="<?php esc_html_e('Search showcases...', 'product-display'); ?>">
						<input type="submit" id="search-submit" class="button" value="<?php esc_html_e('Search Showcases', 'product-display'); ?>">
					</p>
				</form>
				
				<?php if ( empty($showcases) ) : ?>
					<div class="wcps-empty-state">
						<p><?php esc_html_e('You haven\'t created any product showcases yet.', 'product-display'); ?></p>
						<a href="<?php echo esc_url(admin_url('admin.php?page=product-display-create')); ?>" class="button button-primary">
							<?php esc_html_e('Create Your First Showcase', 'product-display'); ?>
						</a>
					</div>
				<?php else : ?>
					<form id="wcps-bulk-action-form" method="post">
						<?php wp_nonce_field('wcps-bulk-action-nonce', 'proddisp_bulk_nonce'); ?>
						
						<div class="tablenav top">
							<div class="alignleft actions bulkactions">
								<label for="bulk-action-selector-top" class="screen-reader-text"><?php esc_html_e('Select bulk action', 'product-display'); ?></label>
								<select name="action" id="bulk-action-selector-top">
									<option value="-1"><?php esc_html_e('Bulk Actions', 'product-display'); ?></option>
									<option value="delete"><?php esc_html_e('Delete', 'product-display'); ?></option>
								</select>
								<input type="submit" id="doaction" class="button action" value="<?php esc_html_e('Apply', 'product-display'); ?>">

								<!-- Floating Delete Button -->
								<div id="wcps-floating-delete" class="wcps-floating-delete" style="display: none;">
									<button type="button" class="button button-primary wcps-bulk-delete">
										<?php esc_html_e('Delete Selected', 'product-display'); ?>
									</button>
								</div>

							</div>
							
							<?php if ( $total_pages > 1 ) : ?>
								<div class="tablenav-pages">
								<span class="displaying-num">
									<?php
									printf(esc_html(_n('%s item', '%s items', $total_items, 'product-display')), esc_html(number_format_i18n($total_items)));
									?>
								</span>

									<span class="pagination-links">
										<?php
										// Add nonce to pagination links
										echo wp_kses_post(
											paginate_links(array(
												'base' => add_query_arg(array(
													'paged' => '%#%',
													'proddisp_admin_nonce' => $admin_nonce,
												)),
												'format' => '',
												'prev_text' => '&laquo;',
												'next_text' => '&raquo;',
												'total' => $total_pages,
												'current' => $current_page,
											))
										);
										?>
									</span>
								</div>
							<?php endif; ?>
						</div>
						
						<table class="wp-list-table widefat fixed striped wcps-showcases-table">
							<thead>
								<tr>
									<td id="cb" class="manage-column column-cb check-column">
										<input id="cb-select-all-1" type="checkbox">
									</td>
									<th><?php esc_html_e('Name', 'product-display'); ?></th>
									<th><?php esc_html_e('Shortcode', 'product-display'); ?></th>
									<th><?php esc_html_e('Layout', 'product-display'); ?></th>
									<th><?php esc_html_e('Date Created', 'product-display'); ?></th>
									<th><?php esc_html_e('Actions', 'product-display'); ?></th>
								</tr>
							</thead>
							<tbody>
								
								<?php foreach ( $current_showcases as $id => $showcase ) { ?>
									<tr>
										<th scope="row" class="check-column">
											<input type="checkbox" name="showcase_ids[]" value="<?php echo esc_attr($id); ?>">
										</th>
										<td>
											<strong>
												<a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=product-display-create&edit=' . $id), 'proddisp_edit_showcase_' . $id, 'nonce')); ?>">
													<?php echo esc_html(isset($showcase['name']) ? $showcase['name'] : __('Product Showcase', 'product-display')); ?>
												</a>
											</strong>
										</td>
										<td>
											<input type="text" readonly value='[product_display id="<?php echo esc_attr($id); ?>"]' class="wcps-shortcode-input" />
											<button type="button" class="button wcps-copy-shortcode" data-clipboard-text='[product_display id="<?php echo esc_attr($id); ?>"]'>
												<?php esc_html_e('Copy', 'product-display'); ?>
											</button>
										</td>
										<td><?php echo esc_html(ucfirst($showcase['layout'])); ?></td>
									
										<td><?php echo esc_html(isset($showcase['created']) ? date_i18n(get_option('date_format'), $showcase['created']) : __('Unknown', 'product-display')); ?></td>
										<td>
											<a href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=product-display-create&edit=' . $id), 'proddisp_edit_showcase_' . $id, 'nonce')); ?>" class="button">
												<?php esc_html_e('Edit', 'product-display'); ?>
											</a>
											<a href="#" class="button wcps-delete-showcase" data-id="<?php echo esc_attr($id); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('delete_showcase_' . $id)); ?>">
												<?php esc_html_e('Delete', 'product-display'); ?>
											</a>
										</td>
									</tr>
								<?php } ?>
								
							</tbody>
							<tfoot>
								<tr>
									<td class="manage-column column-cb check-column">
										<input id="cb-select-all-2" type="checkbox">
									</td>
									<th><?php esc_html_e('Name', 'product-display'); ?></th>
									<th><?php esc_html_e('Shortcode', 'product-display'); ?></th>
									<th><?php esc_html_e('Layout', 'product-display'); ?></th>
									<th><?php esc_html_e('Date Created', 'product-display'); ?></th>
									<th><?php esc_html_e('Actions', 'product-display'); ?></th>
								</tr>
							</tfoot>
						</table>
						
						<div class="tablenav bottom">
							<div class="alignleft actions bulkactions">
								<label for="bulk-action-selector-bottom" class="screen-reader-text"><?php esc_html_e('Select bulk action', 'product-display'); ?></label>
								<select name="action2" id="bulk-action-selector-bottom">
									<option value="-1"><?php esc_html_e('Bulk Actions', 'product-display'); ?></option>
									<option value="delete"><?php esc_html_e('Delete', 'product-display'); ?></option>
								</select>
								<input type="submit" id="doaction2" class="button action" value="<?php esc_html_e('Apply', 'product-display'); ?>">
							</div>
							
							<?php if ( $total_pages > 1 ) : ?>
								<div class="tablenav-pages">
								<span class="displaying-num">
									<?php
									printf(esc_html(_n('%s item', '%s items', $total_items, 'product-display')), esc_html(number_format_i18n($total_items)));
									?>
								</span>

									<span class="pagination-links">
										<?php
										// Add nonce to pagination links
										echo wp_kses_post(
											paginate_links(array(
												'base' => add_query_arg(array(
													'paged' => '%#%',
													'proddisp_admin_nonce' => $admin_nonce,
												)),
												'format' => '',
												'prev_text' => '&laquo;',
												'next_text' => '&raquo;',
												'total' => $total_pages,
												'current' => $current_page,
											))
										);
										?>
									</span>
								</div>
							<?php endif; ?>
						</div>
					</form>
				<?php endif; ?>
			</div>
		
		<?php
	}

	/**
	 * Render the layout selection page
	 */
	public function render_layout_selection_page() {
		if (!current_user_can('manage_options')) {
			wp_die(__('You do not have sufficient permissions to access this page.'));
		}

		// Check if we're in edit mode
		if (isset($_GET['edit']) && !empty($_GET['edit'])) {
			// If editing, go directly to create page
			$this->render_create_page();
			return;
		}

		// Check if we're in step mode
		$step = isset($_GET['step']) ? sanitize_text_field( wp_unslash($_GET['step'])) : 'layout';
		$layout = isset($_GET['layout']) ? sanitize_text_field( wp_unslash($_GET['layout'])) : null;
		$mode = isset($_GET['mode']) ? sanitize_text_field( wp_unslash($_GET['mode'])) : null;

		switch ($step) {
			case 'layout':
				$this->render_layout_type_selection();
				break;
			case 'mode':
				if (!$layout || !isset($this->layout_styles[$layout])) {
					$this->render_selection_failed('mode', __('Invalid layout type selected.', 'product-display'));
					break;
				}
				$this->render_layout_mode_selection($layout);
				break;
			case 'style':
				if (!$layout || !$mode || !isset($this->layout_styles[$layout][$mode])) {
					$this->render_selection_failed('style', __('Invalid layout or mode selected.', 'product-display'));
					break;
				}
				$this->render_style_selection($layout, $mode);
				break;
			case 'create':
				if (!$layout || !$mode) {
					 $this->render_selection_failed('create', __('Please select a layout and mode first.', 'product-display'));
					 break;
				}
				$this->render_create_page($layout, $mode);
				break;
			default:
				$this->render_layout_type_selection();
		}
	}


	/**
	 * Render a standardized error page for selection failures
	 *
	 * @param string $step The current step (mode, style, create)
	 * @param string $error_message The error message to display
	 */
	private function render_selection_failed($step, $error_message) {
		// Define step-specific content
		$step_config = array(
			'mode' => array(
				'title' => __('Choose a Layout Mode', 'product-display'),
				'back_url' => admin_url('admin.php?page=product-display-create'),
				'back_text' => __('Go Back to Layout Selection', 'product-display'),
				'wrap_class' => 'proddisp-mode-selection'
			),
			'style' => array(
				'title' => __('Choose a Style', 'product-display'),
				'back_url' => admin_url('admin.php?page=product-display-create'),
				'back_text' => __('Go Back to Layout Selection', 'product-display'),
				'wrap_class' => 'proddisp-style-selection'
			),
			'create' => array(
				'title' => __('Create Product Showcase', 'product-display'),
				'back_url' => admin_url('admin.php?page=product-display-create'),
				'back_text' => __('Start Over', 'product-display'),
				'wrap_class' => 'proddisp-create-page'
			)
		);

		// Fallback for unknown steps
		if (!isset($step_config[$step])) {
			$step_config[$step] = array(
				'title' => __('Product Display', 'product-display'),
				'description' => __('There was an issue with your selection.', 'product-display'),
				'back_url' => admin_url('admin.php?page=product-display-create'),
				'back_text' => __('Go Back', 'product-display'),
				'wrap_class' => 'proddisp-error-page'
			);
		}

		$config = $step_config[$step];
		?>
		<div class="wrap <?php echo esc_attr($config['wrap_class']); ?>">
			<div class="proddisp-header">
				<h1><?php echo esc_html($config['title']); ?></h1>
			</div>
			
			<div class="notice notice-error">
				<p><strong><?php esc_html_e('Error:', 'product-display'); ?></strong> <?php echo esc_html($error_message); ?></p>
				<p>
					<a href="<?php echo esc_url($config['back_url']); ?>" class="button button-primary">
						<?php echo esc_html($config['back_text']); ?>
					</a>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Render layout type selection page
	 */
	private function render_layout_type_selection() {
		?>
		<div class="wrap proddisp-layout-selection">
			<div class="proddisp-header">
				<h1><?php esc_html_e('Choose a Layout Type', 'product-display'); ?></h1>
				<p class="description"><?php esc_html_e('Select the type of layout you want to use for your product showcase.', 'product-display'); ?></p>
			</div>
			<div class="proddisp-layout-grid">
				<?php foreach ($this->layout_styles as $type => $modes) : ?>
					<div class="proddisp-layout-card">
						<div class="proddisp-layout-icon">
							<span class="dashicons <?php echo esc_attr($this->get_layout_icon($type)); ?>"></span>
						</div>
						<h3><?php echo esc_html(ucwords(str_replace('_', ' ', $type))); ?></h3>
						<p class="proddisp-layout-description">
							<?php echo esc_html($this->get_layout_description($type)); ?>
						</p>
						<a href="<?php echo esc_url(add_query_arg(array('step' => 'mode', 'layout' => $type), admin_url('admin.php?page=product-display-create'))); ?>" 
						class="button button-primary">
							<?php esc_html_e('Choose Layout', 'product-display'); ?>
						</a>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}


	/**
	 * Render layout mode selection page
	 */
	private function render_layout_mode_selection($layout) {
		if (!isset($this->layout_styles[$layout])) {
			wp_die(__('Invalid layout type selected.', 'product-display'));
		}
		
		$modes = $this->layout_styles[$layout];
		
		// If only one mode, skip to style selection
		if (count($modes) === 1) {
			$mode = array_key_first($modes);
			wp_redirect(add_query_arg(array('step' => 'style', 'layout' => $layout, 'mode' => $mode), admin_url('admin.php?page=product-display-create')));
			exit;
		}
		?>
		<div class="wrap proddisp-mode-selection">
			<div class="proddisp-header">
				<h1><?php esc_html_e('Choose a Layout Mode', 'product-display'); ?></h1>
				<p class="description"><?php esc_html_e('Select how you want to display your products.', 'product-display'); ?></p>
			</div>
			<div class="proddisp-mode-grid">
				<?php foreach ($modes as $mode_key => $mode_label) : ?>
					<div class="proddisp-mode-card">
						<div class="proddisp-layout-icon">
							<span class="dashicons <?php echo esc_attr($this->get_mode_icon($layout, $mode_key)); ?>"></span>
						</div>
						<h3><?php echo esc_html($mode_label); ?></h3>
						<p class="proddisp-mode-description">
							<?php echo esc_html($this->get_mode_description($layout, $mode_key)); ?>
						</p>
						<a href="<?php echo esc_url(add_query_arg(array(
							'step' => 'style',
							'layout' => $layout,
							'mode' => $mode_key
						), admin_url('admin.php?page=product-display-create'))); ?>" 
						class="button button-primary">
							<?php esc_html_e('Choose Mode', 'product-display'); ?>
						</a>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	
	/**
	 * Render style selection page
	 */
	private function render_style_selection($layout, $mode) {
		// Fallback to first mode if invalid
		if (!isset($this->layout_styles[$layout])) {
			wp_die(__('Invalid layout type selected.', 'product-display'));
		}
		$modes = $this->layout_styles[$layout];
		if (!isset($modes[$mode])) {
			$mode = array_key_first($modes);
		}
		
		// Get the actual styles for this layout
		$styles = array();
		foreach ($modes as $style_key => $style_label) {
			$styles[$style_key] = array(
				'title' => $style_label,
				'description' => sprintf(__('Style variation for %s layout.', 'product-display'), ucwords(str_replace('_', ' ', $layout)))
			);
		}
		
		// Reorder styles so that the selected style (mode) is first
		if (isset($styles[$mode])) {
			$selected = [$mode => $styles[$mode]];
			unset($styles[$mode]);
			$styles = $selected + $styles;
		}
		
		?>
		<div class="wrap proddisp-style-selection">
			<div class="proddisp-header">
				<h1><?php esc_html_e('Choose a Style', 'product-display'); ?></h1>
			</div>
			<div class="proddisp-style-grid">
				<?php 
				$style_count = 0;
				$total_styles = count($styles);
				foreach ($styles as $style => $info) : ?>
					<div class="proddisp-style-card">
						<div class="proddisp-style-preview">
							<?php $this->render_style_preview($layout, $mode, $style); ?>
						</div>
						<h3><?php echo esc_html($info['title']); ?></h3>
						<p><?php echo esc_html($info['description']); ?></p>
						<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="proddisp-style-form">
							<?php wp_nonce_field('proddisp_create_showcase', 'proddisp_nonce'); ?>
							<input type="hidden" name="action" value="proddisp_create_showcase">
							<input type="hidden" name="layout" value="<?php echo esc_attr($layout); ?>">
							<input type="hidden" name="mode" value="<?php echo esc_attr($style); ?>">
							<input type="hidden" name="style" value="<?php echo esc_attr($style); ?>">
							<div class="proddisp-name-input">
								<label class="proddisp-name-label" for="proddisp_name"><?php esc_html_e('Showcase Name', 'product-display'); ?></label>
								<input type="text" id="proddisp_name" name="proddisp_name" class="regular-text" value="<?php echo esc_attr(sprintf(__('New Showcase - %s', 'product-display'), date_i18n('Y-m-d H:i:s'))); ?>" required>
								<p class="description"><?php esc_html_e('Enter a name for your showcase (for admin reference only).', 'product-display'); ?></p>
							</div>
							<?php
							// List of pro/locked styles 
							// Layout add 00 
							$pro_styles = array(
								'basic-grid-2', 'basic-grid-3',
								'card-grid-2', 'card-grid-3', 
								'flip-layout-3','flip-layout-4','flip-layout-5',
								'masonry-grid', 'masonry-grid-2',
								'gallery-2', 'gallery-3','showcase',
								'showcase-2', 'showcase-3',
								'slider-2', 'slider-3',
								'table-2', 'table-3',
								'category_tabs_2', 'category_tabs_3',
							);
							if (in_array($style, $pro_styles, true) && !PRODDISP_Loader::is_pro_active()) : ?>
								<button type="button" class="button button-primary wcps-upgrade-pro-btn" tabindex="0"><?php esc_html_e('Upgrade to Pro', 'product-display'); ?></button>
							<?php else : ?>
								<button type="submit" class="button button-primary">
									<?php esc_html_e('Select Style', 'product-display'); ?>
								</button>
							<?php endif; ?>
						</form>
					</div>
					<?php 
					$style_count++;
					if ($style_count == 1 && $total_styles > 1) {
						echo '<div class="proddisp-style-more">More+</div>';
					}
				endforeach; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render style preview
	 */
	private function render_style_preview($layout, $mode, $style) {
		// Get sample products for preview
		$args = array(
			'post_type' => 'product',
			'posts_per_page' => 4,
			'orderby' => 'rand'
		);
		$products = get_posts($args);

		if (empty($products)) {
			echo '<p>' . esc_html__('No sample products available for preview.', 'product-display') . '</p>';
			return;
		}

		// Get default values from JSON
		$defaults = $this->get_default_values_from_json();
		
		// Get specific preset values for the layout mode
		$preset_values = $this->get_preset_values_from_json($style);

		// Merge defaults with preset values (preset values take priority)
		$final_values = array_merge($defaults, $preset_values);

		// Build attributes for preview 
		$atts = array(
			'layout' => $layout,
			'proddisp_layout_mode' => $style,
			'products' => implode(',', wp_list_pluck($products, 'ID')),
			'show_addtocart' => $final_values['show_addtocart'],
			'show_compare' => $final_values['show_compare'],
			'show_quickview' => $final_values['show_quickview'],
			'show_wishlist' => $final_values['show_wishlist'],
			'addtocart_display_mode' => $final_values['addtocart_display_mode'],
			'compare_display_mode' => $final_values['compare_display_mode'],
			'quickview_display_mode' => $final_values['quickview_display_mode'],
			'wishlist_display_mode' => $final_values['wishlist_display_mode'],
			'action_position' => $final_values['action_position'],
			'columns' => $final_values['columns'],
			'limit' => $final_values['limit'],
			'orderby' => $final_values['orderby'],
			'order' => $final_values['order'],
			'image_size' => $final_values['image_size'],
			'show_title' => $final_values['show_title'],
			'show_price' => $final_values['show_price'],
			'show_rating' => $final_values['show_rating'],
			'show_description' => $final_values['show_description'],
			'excerpt_length' => $final_values['excerpt_length'],
			'autoplay' => $final_values['autoplay'],
			'arrows' => $final_values['arrows'],
			'dots' => $final_values['dots'],
			'slide_speed' => $final_values['slide_speed'],
			'container_background' => $final_values['container_background'],
			'container_padding' => $final_values['container_padding'],
			'container_margin' => $final_values['container_margin'],
			'grid_gap' => $final_values['grid_gap'],
			'grid_width' => $final_values['grid_width'],
	
			'product_background' => $final_values['product_background'],
			'product_content_padding' => $final_values['product_content_padding'],
			'product_image_width' => $final_values['product_image_width'],
			'product_image_height' => $final_values['product_image_height'],
			'product_badge_font_size' => $final_values['product_badge_font_size'],
			'product_badge_font_weight' => $final_values['product_badge_font_weight'],
			'product_badge_text_transform' => $final_values['product_badge_text_transform'],
			'product_badge_border_radius' => $final_values['product_badge_border_radius'],
			'product_badge_padding' => $final_values['product_badge_padding'],
			'product_badge_background' => $final_values['product_badge_background'],
			'product_badge_font_color' => $final_values['product_badge_font_color'],
			'product_badge_text_align' => $final_values['product_badge_text_align'],
			'product_badge_margin' => $final_values['product_badge_margin'],
			
			'button_font_size' => $final_values['button_font_size'],
			'button_padding' => $final_values['button_padding'],
			'button_margin' => $final_values['button_margin'],
		
			
			
			'product_title_hover_color' => $final_values['product_title_hover_color'],
			'title_weight' => $final_values['title_weight'],
			'star_size' => $final_values['star_size'],
			'product_title' => $final_values['product_title'],
			'price_delete_color' => $final_values['price_delete_color'],
			'border_radius' => $final_values['border_radius'],
			'description_color' => $final_values['description_color'],
			'price_color' => $final_values['price_color'],
			'star_color' => $final_values['star_color'],
			'border_style' => $final_values['border_style'],
		
			'image_aspect_ratio' => $final_values['image_aspect_ratio'],
			
			'image_border_radius' => $final_values['image_border_radius'],
			'price_weight' => $final_values['price_weight'],
			'desc_size' => $final_values['desc_size'],
			'text_align' => $final_values['text_align'],
			'button_border_radius' => $final_values['button_border_radius'],
			'button_bg_color' => $final_values['button_bg_color'],
			'button_text_color' => $final_values['button_text_color'],
			'button_hover_bg' => $final_values['button_hover_bg'],
			'button_hover_text_color' => $final_values['button_hover_text_color'],
		
			'compare_icon' => $final_values['compare_icon'],
			'wishlist_icon' => $final_values['wishlist_icon'],
			'quickview_icon' => $final_values['quickview_icon'],
			'addtocart_icon' => $final_values['addtocart_icon'],
			'enable_ajax' => $final_values['enable_ajax'],
			'enable_filters' => $final_values['enable_filters'],
			'enable_pagination' => $final_values['enable_pagination'],
		);
		// Render the preview using the shortcode handler directly
		$shortcode = PRODDISP_Shortcode::get_instance()->render_shortcode($atts);
		echo $shortcode;
	}

	/**
	 * Render the create page
	 */
	public function render_create_page($layout = null, $mode = null, $style = null) {
		if (!current_user_can('manage_options')) {
			wp_die(__('You do not have sufficient permissions to access this page.'));
		}

		$is_edit = isset($_GET['edit']) && !empty($_GET['edit']);
		$showcase_id = '';
		$showcase_data = array();

		$defaults = $this->get_default_values_from_json();


		// If editing, load the showcase data first
		if ($is_edit) {
			if (!isset($_GET['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['nonce'])), 'proddisp_edit_showcase_' . sanitize_text_field(wp_unslash($_GET['edit'])))) {
				wp_die(esc_html__('Security check failed. Please try again.', 'product-display'));
			}

			$showcase_id = sanitize_text_field(wp_unslash($_GET['edit']));
			$showcases = get_option('proddisp_saved_showcases', array());
			
			if (isset($showcases[$showcase_id])) {
				$showcase_data = $showcases[$showcase_id];
				// Use saved layout and mode for editing
				$layout = isset($showcase_data['layout']) ? $showcase_data['layout'] : 'grid';
				$mode = isset($showcase_data['proddisp_layout_mode']) ? $showcase_data['proddisp_layout_mode'] : 'basic-grid';
			} else {
				wp_die(esc_html(__('Showcase not found.', 'product-display')));
			}
		} else {
			// For new showcase, use URL parameters or defaults
			$layout = $layout ?: (isset($_GET['layout']) ? sanitize_text_field($_GET['layout']) : 'grid');
			$mode = $mode ?: (isset($_GET['mode']) ? sanitize_text_field($_GET['mode']) : 'basic-grid');
		}

		// Validate layout and mode
		if (!isset($this->layout_styles[$layout])) {
			$layout = array_key_first($this->layout_styles);
		}
		$modes = $this->layout_styles[$layout];
		if (!isset($modes[$mode])) {
			$mode = array_key_first($modes);
		}

		// Get all products for selection
		$products = wc_get_products(array(
			'limit' => -1,
			'status' => 'publish',
		));

		// Get all product categories
		$categories = get_terms(array(
			'taxonomy' => 'product_cat',
			'hide_empty' => true,
		));


		// Get specific preset values for the layout mode
		$preset_values = $this->get_preset_values_from_json($mode);  
		
		// Merge defaults with preset values (preset values take priority)
		$default_values = array_merge($defaults, $preset_values); // Not used yet 


		?>
		<div class="wrap wcps-admin wcps-create-page">
			<h1 class="wcps-page-title">
				<?php echo esc_html($is_edit ? __('Edit Showcase', 'product-display') : __('Create New Showcase', 'product-display')); ?>
				<?php if ( $is_edit ) : ?>
					<div class="wcps-shortcode-display">
						<code>[product_display id="<?php echo esc_attr($showcase_id); ?>"]</code>
						<button type="button" class="button wcps-copy-shortcode-btn" data-shortcode='[product_display id="<?php echo esc_attr($showcase_id); ?>"]' title="<?php esc_attr_e('Copy Shortcode', 'product-display'); ?>">
							<span class="dashicons dashicons-clipboard"></span>
						</button>
					</div>
				<?php endif; ?>
			</h1>

			<!-- Toggle button for settings panel -->
			<div class="wcps-panel-toggle">
				<button type="button" class="button wcps-toggle-settings">
					<span class="dashicons dashicons-admin-generic"></span>
					<span class="toggle-text"><?php esc_html_e('Hide Settings', 'product-display'); ?></span>
				</button>
			</div>
			<form method="post" id="wcps-showcase-form">
				<input type="hidden" name="showcase_id" value="<?php echo esc_attr($showcase_id); ?>">
				<?php wp_nonce_field('wcps-nonce', 'proddisp_nonce'); ?>
				<div class="wcps-layout-container">
					<!-- Left column - Settings -->
					<div class="wcps-settings-column">
						<div class="wcps-admin-tabs">
							<ul class="wcps-tabs-nav">
								<li><a href="#general" class="active"><?php esc_html_e('General', 'product-display'); ?></a></li>
								<li><a href="#layout"><?php esc_html_e('Settings', 'product-display'); ?></a></li>
								<li><a href="#design"><?php esc_html_e('Design', 'product-display'); ?></a></li>
								<li><a href="#features"><?php esc_html_e('Features', 'product-display'); ?></a></li>
							</ul>
							
							<div class="wcps-tabs-content">
								<!-- General Settings -->
								<div id="general" class="wcps-tab-panel active">
									<table class="form-table">
										<tr>
											<th scope="row">
												<label for="proddisp_name"><?php esc_html_e('Showcase Name', 'product-display'); ?></label>
											</th>
											<td>
												<input type="text" id="proddisp_name" name="proddisp_name" class="regular-text" 
													value="<?php echo isset($showcase_data['name']) ? esc_attr($showcase_data['name']) : ''; ?>" required>
												<p class="description"><?php esc_html_e('Enter a name for your showcase (for admin reference only).', 'product-display'); ?></p>
											</td>
										</tr>
									   <!-- Layout type and style -->
										<tr>
											<th scope="row">
												<label for="proddisp_layout"><?php esc_html_e('Layout Type', 'product-display'); ?></label>
											</th>
											<td>
											<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
												<div class="wcps-pro-locked">
											<?php endif; ?>
												<select id="proddisp_layout" name="proddisp_layout" class="regular-text wcps-layout-select" <?php echo ! PRODDISP_Loader::is_pro_active() ? 'disabled' : ''; ?>>
													<!-- // Layout add 07  -->
													<option value="grid" <?php selected(isset($showcase_data['layout']) ? $showcase_data['layout'] : '', 'grid'); ?>><?php _e('Basic Grid', 'product-display'); ?></option>
													<option value="cta" <?php selected(isset($showcase_data['layout']) ? $showcase_data['layout'] : '', 'cta'); ?>><?php _e('Call to Action (CTA)', 'product-display'); ?></option>
													<option value="list" <?php selected(isset($showcase_data['layout']) ? $showcase_data['layout'] : '', 'list'); ?>><?php _e('Product List', 'product-display'); ?></option>
													<option value="card_grid" <?php selected(isset($showcase_data['layout']) ? $showcase_data['layout'] : '', 'card_grid'); ?>><?php _e('Card Grid', 'product-display'); ?></option>
													<option value="flip" <?php selected(isset($showcase_data['layout']) ? $showcase_data['layout'] : '', 'flip'); ?>><?php _e('Flip', 'product-display'); ?></option>
													<option value="masonry_grid" <?php selected(isset($showcase_data['layout']) ? $showcase_data['layout'] : '', 'masonry_grid'); ?>><?php _e('Masonry Grid', 'product-display'); ?></option>
													<option value="gallery" <?php selected(isset($showcase_data['layout']) ? $showcase_data['layout'] : '', 'gallery'); ?>><?php _e('Gallery', 'product-display'); ?></option>
													<option value="showcase" <?php selected(isset($showcase_data['layout']) ? $showcase_data['layout'] : '', 'showcase'); ?>><?php _e('Showcase', 'product-display'); ?></option>
													<option value="slider" <?php selected(isset($showcase_data['layout']) ? $showcase_data['layout'] : '', 'slider'); ?>><?php _e('Slider', 'product-display'); ?></option>
													<option value="table" <?php selected(isset($showcase_data['layout']) ? $showcase_data['layout'] : '', 'table'); ?>><?php _e('Table', 'product-display'); ?></option>
													<option value="category_tabs" <?php selected(isset($showcase_data['layout']) ? $showcase_data['layout'] : '', 'category_tabs'); ?>><?php _e('Category Tabs', 'product-display'); ?></option>
												</select>
											<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
												<span class="wcps-pro-icon" title="Pro"><svg style="width:16px;height:16px;vertical-align:middle;margin-left:5px;fill:#f1b600;" viewBox="0 0 24 24"><path d="M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/></svg></span>
												<span class="wcps-pro-tooltip"><?php esc_html_e('This option is available in the Pro version. ', 'product-display'); ?><span class="wcps-upgrade-pro-btn" tabindex="0"><?php esc_html_e('Upgrade to Pro', 'product-display'); ?></span></span>
											</div>
											<?php endif; ?>
										</td>
									</tr>
									<tr class="wcps-style-options">
										<th scope="row">
											<label for="proddisp_layout_mode"><?php esc_html_e('Layout Mode', 'product-display'); ?></label>
										</th>
										<td>
										<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
											<div class="wcps-pro-locked">
										<?php endif; ?>
											<select id="proddisp_layout_mode" name="proddisp_layout_mode" class="regular-text" <?php echo ! PRODDISP_Loader::is_pro_active() ? 'disabled' : ''; ?>>
												<?php
												// Get the current layout and selected style
												$current_layout = isset($showcase_data['layout']) ? $showcase_data['layout'] : 'grid';
												$selected_style = isset($showcase_data['proddisp_layout_mode']) ? $showcase_data['proddisp_layout_mode'] : 'basic-grid';
												// Define all layout styles
												// Layout add 01 
												$layout_styles = array(
													'grid' => array(
														'basic-grid' => __('Basic Grid Style 1', 'product-display'),
														'basic-grid-2' => __('Basic Grid Style 2', 'product-display'),
														'basic-grid-3' => __('Basic Grid Style 3', 'product-display'),
													),
													'cta' => array(
														'cta-layout' => __('Call to Action (CTA) 1', 'product-display'),
														'cta-layout-2' => __('Call to Action (CTA) 2', 'product-display'),
														'cta-layout-3' => __('Call to Action (CTA) 3', 'product-display'),
													),
													'list' => array(
														'list-layout' => __('Product List Simple', 'product-display'),
														'list-layout-2' => __('Product List Modern Card', 'product-display'),
														'list-layout-3' => __('Product List Minimalist', 'product-display'),
													),
													'card_grid' => array(
														'card-grid' => __('Card Grid Style 1', 'product-display'),
														'card-grid-2' => __('Card Grid Style 2', 'product-display'),
														'card-grid-3' => __('Card Grid Style 3', 'product-display'),
													),
													'flip' => array(
														'flip-layout' => __('Square Flip Box', 'product-display'),
														'flip-layout-2' => __('Vertical Flip Box', 'product-display'),
														'flip-layout-3' => __('Diagonal Flip Box', 'product-display'),
														'flip-layout-4' => __('Book Page Flip', 'product-display'),
														'flip-layout-5' => __('Morphing blob flip', 'product-display'),
													),
													'masonry_grid' => array(
														'masonry-grid' => __('Masonry Grid Style 1', 'product-display'),
														'masonry-grid-2' => __('Masonry Grid Style 2', 'product-display'),
														'masonry-grid-3' => __('Masonry Grid Style 3', 'product-display'),
													),
													'gallery' => array(
														'gallery' => __('Gallery Style 1', 'product-display'),
														'gallery-2' => __('Gallery Style 2', 'product-display'),
														'gallery-3' => __('Gallery Style 3', 'product-display'),
													),
													'showcase' => array(
														'showcase' => __('Featured Showcase Style 1', 'product-display'),
														'showcase-2' => __('Featured Showcase Style 2', 'product-display'),
														'showcase-3' => __('Featured Showcase Style 3', 'product-display'),
													),
													'slider' => array(
														'slider' => __('Basic Slider Style 1', 'product-display'),
														'slider-2' => __('Basic Slider Style 2', 'product-display'),
														'slider-3' => __('Basic Slider Style 3', 'product-display'),
													),
													'table' => array(
														'table' => __('Basic Table Style 1', 'product-display'),
														'table-2' => __('Basic Table Style 2', 'product-display'),
														'table-3' => __('Basic Table Style 3', 'product-display'),
													),
													'category_tabs' => array(
														'category_tabs' => __('Horizontal Tabs Style 1', 'product-display'),
														'category_tabs_2' => __('Horizontal Tabs Style 2', 'product-display'),
														'category_tabs_3' => __('Horizontal Tabs Style 3', 'product-display'),
													),
												);
												$styles = isset($layout_styles[ $current_layout ]) ? $layout_styles[ $current_layout ] : $layout_styles['grid'];
												foreach ( $styles as $value => $label ) {
													echo '<option value="' . esc_attr($value) . '" ' . selected($selected_style, $value, false) . '>' . esc_html($label) . '</option>';
												}
												?>
											</select>
										<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
											<span class="wcps-pro-icon" title="Pro"><svg style="width:16px;height:16px;vertical-align:middle;margin-left:5px;fill:#f1b600;" viewBox="0 0 24 24"><path d="M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/></svg></span>
											<span class="wcps-pro-tooltip"><?php esc_html_e('This option is available in the Pro version. ', 'product-display'); ?><span class="wcps-upgrade-pro-btn" tabindex="0"><?php esc_html_e('Upgrade to Pro', 'product-display'); ?></span></span>
										</div>
										<?php endif; ?>
										<p class="description"><?php esc_html_e('Select a style for the selected layout type.', 'product-display'); ?></p>
										<?php
										// Add hidden input to store all layout styles as JSON for JavaScript
										$layout_styles_json = esc_attr(json_encode($layout_styles));
										?>
										<input type="hidden" id="proddisp_layout_styles_data" value="<?php echo esc_attr($layout_styles_json); ?>">
									</td>
								</tr>

								<!-- Locked Limit for Pro Version demo how to use  -->
								<!-- <tr>
									<th scope="row">
										<label for="proddisp_limit"><?php esc_html_e('Product Limit', 'product-display'); ?></label>
									</th>
									<td>
									<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
										<div class="wcps-pro-locked">
									<?php endif; ?>
										<input type="number" id="proddisp_limit" name="proddisp_limit" class="small-text" min="1" <?php echo ! PRODDISP_Loader::is_pro_active() ? 'disabled' : ''; ?>
											value="<?php echo isset($showcase_data['limit']) ? esc_attr($showcase_data['limit']) : '10'; ?>">
										<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
											<span class="wcps-pro-icon" title="Pro"><svg style="width:16px;height:16px;vertical-align:middle;margin-left:5px;fill:#f1b600;" viewBox="0 0 24 24"><path d="M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/></svg></span>
											<span class="wcps-pro-tooltip"><?php esc_html_e('This option is available in the Pro version. ', 'product-display'); ?><span class="wcps-upgrade-pro-btn" tabindex="0"><?php esc_html_e('Upgrade to Pro', 'product-display'); ?></span></span>
										</div>
										<?php endif; ?>
										<p class="description"><?php esc_html_e('Maximum number of products to display.', 'product-display'); ?></p>
									</td>
								</tr> -->

								<!-- Unlocked Limit for Free Version demo how to use  -->
								<tr>
									<th scope="row">
										<label for="proddisp_limit"><?php esc_html_e('Product Limit', 'product-display'); ?></label>
									</th>
									<td>
										<input type="number" id="proddisp_limit" name="proddisp_limit" class="small-text" min="1"
											value="<?php echo isset($showcase_data['limit']) ? esc_attr($showcase_data['limit']) : '4'; ?>">
										<p class="description"><?php esc_html_e('Maximum number of products to display.', 'product-display'); ?></p>
										
									</td>
								</tr>

								<tr>
									<th scope="row">
										<label><?php esc_html_e('Product Selection', 'product-display'); ?></label>
									</th>
									<td>
										<label class="wcps-radio-label">
											<input type="radio" name="proddisp_product_source" value="specific"
												<?php checked(isset($showcase_data['product_source']) ? $showcase_data['product_source'] : 'specific', 'specific'); ?>>
											<?php esc_html_e('Select specific products', 'product-display'); ?>
										</label>
										<br>
										<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
											<div class="wcps-pro-locked">
										<?php endif; ?>
										<label class="wcps-radio-label">
											<input type="radio" name="proddisp_product_source" value="category" <?php echo ! PRODDISP_Loader::is_pro_active() ? 'disabled' : ''; ?>
												<?php checked(isset($showcase_data['product_source']) ? $showcase_data['product_source'] : '', 'category'); ?>>
											<?php esc_html_e('Select by category', 'product-display'); ?>
										</label>
										<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
											<span class="wcps-pro-icon" title="Pro"><svg style="width:16px;height:16px;vertical-align:middle;margin-left:5px;fill:#f1b600;" viewBox="0 0 24 24"><path d="M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/></svg></span>
											<span class="wcps-pro-tooltip"><?php esc_html_e('This option is available in the Pro version. ', 'product-display'); ?><span class="wcps-upgrade-pro-btn" tabindex="0"><?php esc_html_e('Upgrade to Pro', 'product-display'); ?></span></span>
										</div>
										<?php endif; ?>
										<br>
										<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
											<div class="wcps-pro-locked">
										<?php endif; ?>
										<label class="wcps-radio-label">
											<input type="radio" name="proddisp_product_source" value="tag" <?php echo ! PRODDISP_Loader::is_pro_active() ? 'disabled' : ''; ?>
												<?php checked(isset($showcase_data['product_source']) ? $showcase_data['product_source'] : '', 'tag'); ?>>
											<?php esc_html_e('Select by tag', 'product-display'); ?>
										</label>
										<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
											<span class="wcps-pro-icon" title="Pro"><svg style="width:16px;height:16px;vertical-align:middle;margin-left:5px;fill:#f1b600;" viewBox="0 0 24 24"><path d="M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/></svg></span>
											<span class="wcps-pro-tooltip"><?php esc_html_e('This option is available in the Pro version. ', 'product-display'); ?><span class="wcps-upgrade-pro-btn" tabindex="0"><?php esc_html_e('Upgrade to Pro', 'product-display'); ?></span></span>
										</div>
										<?php endif; ?>
										<br>
										<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
											<div class="wcps-pro-locked">
										<?php endif; ?>
										<label class="wcps-radio-label">
											<input type="radio" name="proddisp_product_source" value="brand" <?php echo ! PRODDISP_Loader::is_pro_active() ? 'disabled' : ''; ?>
												<?php checked(isset($showcase_data['product_source']) ? $showcase_data['product_source'] : '', 'brand'); ?>>
											<?php esc_html_e('Select by brand', 'product-display'); ?>
										</label>
										<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
											<span class="wcps-pro-icon" title="Pro"><svg style="width:16px;height:16px;vertical-align:middle;margin-left:5px;fill:#f1b600;" viewBox="0 0 24 24"><path d="M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/></svg></span>
											<span class="wcps-pro-tooltip"><?php esc_html_e('This option is available in the Pro version. ', 'product-display'); ?><span class="wcps-upgrade-pro-btn" tabindex="0"><?php esc_html_e('Upgrade to Pro', 'product-display'); ?></span></span>
										</div>
										<?php endif; ?>
										<br>
										<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
											<div class="wcps-pro-locked">
										<?php endif; ?>
										<label class="wcps-radio-label">
											<input type="radio" name="proddisp_product_source" value="attribute" <?php echo ! PRODDISP_Loader::is_pro_active() ? 'disabled' : ''; ?>
												<?php checked(isset($showcase_data['product_source']) ? $showcase_data['product_source'] : '', 'attribute'); ?>>
											<?php esc_html_e('Select by attribute', 'product-display'); ?>
										</label>
										<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
											<span class="wcps-pro-icon" title="Pro"><svg style="width:16px;height:16px;vertical-align:middle;margin-left:5px;fill:#f1b600;" viewBox="0 0 24 24"><path d="M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/></svg></span>
											<span class="wcps-pro-tooltip"><?php esc_html_e('This option is available in the Pro version. ', 'product-display'); ?><span class="wcps-upgrade-pro-btn" tabindex="0"><?php esc_html_e('Upgrade to Pro', 'product-display'); ?></span></span>
										</div>
										<?php endif; ?>

										<!-- Existing specific product selection -->
										<div id="wcps-specific-products" class="wcps-conditional-field"
											style="<?php echo ( isset(
												$showcase_data['product_source']) && $showcase_data['product_source'] !== 'specific' ) ? 'display:none' : ''; ?>">
											<input type="text" id="wcps-product-search" class="wcps-product-search-input" placeholder="<?php esc_attr_e('Search products...', 'product-display'); ?>" style="margin-bottom:10px;width:100%;">
											<select id="proddisp_products" name="proddisp_products[]" class="regular-text" multiple="multiple" style="width: 100%;">
												<?php
												$selected_products = isset($showcase_data['products']) ? $showcase_data['products'] : array();
												foreach ( $products as $product ) {
													$selected = in_array($product->get_id(), $selected_products) ? 'selected="selected"' : '';
													?>
													<option value="<?php echo esc_attr($product->get_id()); ?>" <?php echo esc_attr($selected); ?>>
														<?php echo esc_html($product->get_name()); ?>
													</option>
												<?php } ?>
											</select>
										</div>
										
										<!-- Existing category selection -->
										<div id="wcps-category-selection" class="wcps-conditional-field"
											style="<?php echo ( isset($showcase_data['product_source']) && 'category' === $showcase_data['product_source'] ) ? '' : 'display:none'; ?>">
											<select id="proddisp_category" name="proddisp_category[]" class="regular-text" multiple="multiple" style="width: 100%;">
												<?php
												$selected_categories = isset($showcase_data['category']) ? $showcase_data['category'] : array();
												foreach ( $categories as $category ) {
													$selected = in_array($category->term_id, $selected_categories) ? 'selected="selected"' : '';
													?>
													<option value="<?php echo esc_attr($category->term_id); ?>" <?php echo esc_attr($selected); ?>>
														<?php echo esc_html($category->name); ?>
													</option>
												<?php } ?>
											</select>
										</div>
										
										<!-- NEW: Tag Selection -->
										<div id="wcps-tag-selection" class="wcps-conditional-field"
											style="<?php echo ( isset($showcase_data['product_source']) && 'tag' === $showcase_data['product_source'] ) ? '' : 'display:none'; ?>">
											<select id="proddisp_tag" name="proddisp_tag[]" class="regular-text" multiple="multiple" style="width: 100%;">
												<?php
												$selected_tags = isset($showcase_data['tag']) ? $showcase_data['tag'] : array();
												$product_tags = get_terms(array(
													'taxonomy' => 'product_tag',
													'hide_empty' => true,
												));
												
												if (!empty($product_tags) && !is_wp_error($product_tags)) {
													foreach ($product_tags as $tag) {
														$selected = in_array($tag->term_id, $selected_tags) ? 'selected="selected"' : '';
														?>
														<option value="<?php echo esc_attr($tag->term_id); ?>" <?php echo esc_attr($selected); ?>>
															<?php echo esc_html($tag->name); ?>
														</option>
														<?php
													}
												}
												?>
											</select>
										</div>
										
										<!-- NEW: Brand Selection (assuming brands are a custom taxonomy) -->
										<div id="wcps-brand-selection" class="wcps-conditional-field"
											style="<?php echo ( isset($showcase_data['product_source']) && 'brand' === $showcase_data['product_source'] ) ? '' : 'display:none'; ?>">
											<select id="proddisp_brand" name="proddisp_brand[]" class="regular-text" multiple="multiple" style="width: 100%;">
												<?php
												$selected_brands = isset($showcase_data['brand']) ? $showcase_data['brand'] : array();
												
												// Check if the 'product_brand' taxonomy exists (many brand plugins use this)
												$brand_taxonomy = taxonomy_exists('product_brand') ? 'product_brand' : 
																(taxonomy_exists('pwb-brand') ? 'pwb-brand' : 
																(taxonomy_exists('yith_product_brand') ? 'yith_product_brand' : ''));
												
												if (!empty($brand_taxonomy)) {
													$product_brands = get_terms(array(
														'taxonomy' => $brand_taxonomy,
														'hide_empty' => true,
													));
													
													if (!empty($product_brands) && !is_wp_error($product_brands)) {
														foreach ($product_brands as $brand) {
															$selected = in_array($brand->term_id, $selected_brands) ? 'selected="selected"' : '';
															?>
															<option value="<?php echo esc_attr($brand->term_id); ?>" <?php echo esc_attr($selected); ?>>
																<?php echo esc_html($brand->name); ?>
															</option>
															<?php
														}
													} else {
														echo '<option value="" disabled>' . esc_html__('No brands found', 'product-display') . '</option>';
													}
												} else {
													echo '<option value="" disabled>' . esc_html__('Brand taxonomy not found. Please install a WooCommerce brand plugin.', 'product-display') . '</option>';
												}
												?>
											</select>
										</div>
										
										<!-- NEW: Attribute Selection -->
										
										<div id="wcps-attribute-selection" class="wcps-conditional-field"
											style="<?php echo ( isset($showcase_data['product_source']) && 'attribute' === $showcase_data['product_source'] ) ? '' : 'display:none'; ?>">
											
											<!-- First select the attribute -->
											<label for="proddisp_attribute"><?php esc_html_e('Select Attribute', 'product-display'); ?></label>
											<select id="proddisp_attribute" name="proddisp_attribute" class="regular-text" style="width: 100%; margin-bottom: 10px;">
												<option value=""><?php esc_html_e('Select an attribute', 'product-display'); ?></option>
												<?php
												$attribute_taxonomies = wc_get_attribute_taxonomies();
												$selected_attribute = isset($showcase_data['attribute']) ? $showcase_data['attribute'] : '';
												
												
												if (!empty($attribute_taxonomies)) {
													foreach ($attribute_taxonomies as $attribute) {
														$attribute_name = 'pa_' . $attribute->attribute_name;
														$selected = ($selected_attribute === $attribute_name) ? 'selected="selected"' : '';
														?>
														<option value="<?php echo esc_attr($attribute_name); ?>" <?php echo esc_attr($selected); ?>>
															<?php echo esc_html($attribute->attribute_label); ?>
														</option>
														<?php
													}
												}
												?>
											</select>
											
											<!-- Then select attribute terms -->
											<div id="wcps-attribute-terms" class="wcps-nested-conditional-field" 
												style="<?php echo empty($selected_attribute) ? 'display:none' : ''; ?>">
												<label for="proddisp_attribute_terms"><?php esc_html_e('Select Terms', 'product-display'); ?></label>
												<select id="proddisp_attribute_terms" name="proddisp_attribute_terms[]" class="regular-text" multiple="multiple" style="width: 100%;">
													<?php
													$selected_terms = isset($showcase_data['attribute_terms']) ? $showcase_data['attribute_terms'] : array();
													
													if (!empty($selected_attribute)) {
														// Try without hide_empty first to see all terms
														$attribute_terms = get_terms(array(
															'taxonomy' => $selected_attribute,
															'hide_empty' => false, // Changed to false to show all terms
														));
														
														
														
														if (!empty($attribute_terms) && !is_wp_error($attribute_terms)) {
															foreach ($attribute_terms as $term) {
																$selected = in_array($term->term_id, $selected_terms) ? 'selected="selected"' : '';
																echo '<!-- DEBUG: Term - ID: ' . $term->term_id . ', Name: ' . $term->name . ', Count: ' . $term->count . ' -->';
																
																?>
																<option value="<?php echo esc_attr($term->term_id); ?>" <?php echo esc_attr($selected); ?>>
																	<?php echo esc_html($term->name); ?> (<?php echo esc_html($term->count); ?>)
																</option>
																<?php
															}
														} else {
															echo '<option value="">No terms found</option>';
														}
													}
													?>
												</select>
											</div>
										</div>



									</td>
								</tr>

							</table>
						</div>
						
						<!-- Layout Settings - Keep the same structure but shortened for brevity -->
						<div id="layout" class="wcps-tab-panel">
							<table class="form-table">
							
								<tr>
									<th scope="row">
										<label for="proddisp_orderby"><?php esc_html_e('Order By', 'product-display'); ?></label>
									</th>
									<td>
										<select id="proddisp_orderby" name="proddisp_orderby" class="regular-text">
											<option value="date" <?php selected(isset($showcase_data['orderby']) ? $showcase_data['orderby'] : '', 'date'); ?>>
												<?php esc_html_e('Date', 'product-display'); ?>
											</option>
											<option value="price" <?php selected(isset($showcase_data['orderby']) ? $showcase_data['orderby'] : '', 'price'); ?>>
												<?php esc_html_e('Price', 'product-display'); ?>
											</option>
											<option value="title" <?php selected(isset($showcase_data['orderby']) ? $showcase_data['orderby'] : '', 'title'); ?>>
												<?php esc_html_e('Title', 'product-display'); ?>
											</option>
											<option value="popularity" <?php selected(isset($showcase_data['orderby']) ? $showcase_data['orderby'] : '', 'popularity'); ?>>
												<?php esc_html_e('Popularity', 'product-display'); ?>
											</option>
											<option value="rating" <?php selected(isset($showcase_data['orderby']) ? $showcase_data['orderby'] : '', 'rating'); ?>>
												<?php esc_html_e('Rating', 'product-display'); ?>
											</option>
											<option value="rand" <?php selected(isset($showcase_data['orderby']) ? $showcase_data['orderby'] : '', 'rand'); ?>>
												<?php esc_html_e('Random', 'product-display'); ?>
											</option>
										</select>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label for="proddisp_order"><?php esc_html_e('Order', 'product-display'); ?></label>
									</th>
									<td>
										<select id="proddisp_order" name="proddisp_order" class="regular-text">
											<option value="DESC" <?php selected(isset($showcase_data['order']) ? $showcase_data['order'] : '', 'DESC'); ?>>
												<?php esc_html_e('Descending', 'product-display'); ?>
											</option>
											<option value="ASC" <?php selected(isset($showcase_data['order']) ? $showcase_data['order'] : '', 'ASC'); ?>>
												<?php esc_html_e('Ascending', 'product-display'); ?>
											</option>
										</select>
									</td>
								</tr>

								<tr>
									<th scope="row">
										<label><?php esc_html_e('Show Elements', 'product-display'); ?></label>
									</th>
									<td>
										<div class="wcps-toggle-wrapper">
											<label class="wcps-toggle-switch">
												<input type="checkbox" name="proddisp_show_title" value="yes" <?php checked(isset($showcase_data['show_title']) ? $showcase_data['show_title'] : 'yes', 'yes'); ?>>
												<span class="wcps-toggle-slider"></span>
											</label>
											<span class="wcps-toggle-label"><?php esc_html_e('Show Title', 'product-display'); ?></span>
										</div>
										<div class="wcps-toggle-wrapper">
											<label class="wcps-toggle-switch">
												<input type="checkbox" name="proddisp_show_price" value="yes" <?php checked(isset($showcase_data['show_price']) ? $showcase_data['show_price'] : 'yes', 'yes'); ?>>
												<span class="wcps-toggle-slider"></span>
											</label>
											<span class="wcps-toggle-label"><?php esc_html_e('Show Price', 'product-display'); ?></span>
										</div>
										<div class="wcps-toggle-wrapper">
											<label class="wcps-toggle-switch">
												<input type="checkbox" name="proddisp_show_rating" value="yes" <?php checked(isset($showcase_data['show_rating']) ? $showcase_data['show_rating'] : 'yes', 'yes'); ?>>
												<span class="wcps-toggle-slider"></span>
											</label>
											<span class="wcps-toggle-label"><?php esc_html_e('Show Rating', 'product-display'); ?></span>
										</div>
										<div class="wcps-toggle-wrapper">
											<label class="wcps-toggle-switch">
												<input type="checkbox" name="proddisp_show_description" value="yes" <?php checked(isset($showcase_data['show_description']) ? $showcase_data['show_description'] : 'no', 'yes'); ?>>
												<span class="wcps-toggle-slider"></span>
											</label>
											<span class="wcps-toggle-label"><?php esc_html_e('Show Description', 'product-display'); ?></span>
										</div>
									</td>
								</tr>
								<tr id="wcps-excerpt-length" style="<?php echo ( isset($showcase_data['show_description']) && 'yes' === $showcase_data['show_description'] ) ? '' : 'display:none;'; ?>">
									<th scope="row">
										<label for="proddisp_excerpt_length"><?php esc_html_e('Excerpt Length', 'product-display'); ?></label>
									</th>
									<td>
										<input type="number" id="proddisp_excerpt_length" name="proddisp_excerpt_length" class="small-text" min="1"
											value="<?php echo isset($showcase_data['excerpt_length']) ? esc_attr($showcase_data['excerpt_length']) : '20'; ?>">
										<p class="description"><?php esc_html_e('Number of words to show for product description.', 'product-display'); ?></p>
									</td>
								</tr>

								<tr>
									<th scope="row">
										<label for="proddisp_image_size"><?php esc_html_e('Image Size', 'product-display'); ?></label>
									</th>
									<td>
									<select id="proddisp_image_size" name="proddisp_image_size" class="regular-text">
										<?php
										$image_sizes = get_intermediate_image_sizes();
										foreach ( $image_sizes as $size ) {
											$selected = isset($showcase_data['image_size']) && $showcase_data['image_size'] === $size ? 'selected' : '';
											
											?>
											<option value="<?php echo esc_attr($size); ?>" <?php echo esc_attr($selected); ?>>
												<?php echo esc_html($size); ?>
											</option>
										<?php } ?>
									</select>

									</td>
								</tr>
								
								<!-- Slider specific settings -->
								<tr class="wcps-layout-specific slider-specific" style="<?php echo ( isset($showcase_data['layout']) && 'slider' === $showcase_data['layout'] ) ? '' : 'display:none;'; ?>">
										
										<!-- Slider specific settings -->
										<tr class="wcps-layout-specific slider-specific" style="<?php echo ( isset($showcase_data['layout']) && 'slider' === $showcase_data['layout'] ) ? '' : 'display:none;'; ?>">
											<th scope="row">
												<label><?php esc_html_e('Slider Options', 'product-display'); ?></label>
											</th>
											<td>
												<label>
													<input type="checkbox" name="proddisp_autoplay" value="yes" 
														<?php checked(isset($showcase_data['autoplay']) ? $showcase_data['autoplay'] : 'yes', 'yes'); ?>>
													<?php esc_html_e('Autoplay', 'product-display'); ?>
												</label>
												<br>
												<label>
													<input type="checkbox" name="proddisp_arrows" value="yes" 
														<?php checked(isset($showcase_data['arrows']) ? $showcase_data['arrows'] : 'yes', 'yes'); ?>>
													<?php esc_html_e('Show Arrows', 'product-display'); ?>
												</label>
												<br>
												<label>
													<input type="checkbox" name="proddisp_dots" value="yes" 
														<?php checked(isset($showcase_data['dots']) ? $showcase_data['dots'] : 'yes', 'yes'); ?>>
													<?php esc_html_e('Show Dots', 'product-display'); ?>
												</label>
												<br>
												<label for="proddisp_slide_speed"><?php esc_html_e('Slide Speed (ms)', 'product-display'); ?></label>
												<input type="number" id="proddisp_slide_speed" name="proddisp_slide_speed" class="small-text" min="1000" step="500"
													value="<?php echo isset($showcase_data['slide_speed']) ? esc_attr($showcase_data['slide_speed']) : '3000'; ?>">
											</td>
										</tr>
									</table>
								</div>
								
								 <!-- Design Settings - Keep the same structure NEW -->
								 <div id="design" class="wcps-tab-panel">
						
									<h3 class="wcps-settings-subheading collapsed"><?php esc_html_e('🧱 Container', 'product-display'); ?></h3>
										<table class="form-table">

											<tr>
												<th scope="row">
													<label for="proddisp_container_background"><?php esc_html_e('Container Color', 'product-display'); ?></label>
												</th>
												<td>
													<input type="text" id="proddisp_container_background" name="proddisp_container_background" class="wcps-color-picker"
														value="<?php echo isset($showcase_data['container_background']) ? esc_attr($showcase_data['container_background']) : '#ffffff3b'; ?>">
													<p class="description"><?php esc_html_e('Container color of product layout.', 'product-display'); ?></p>
												</td>
											</tr>
								
											<tr>
												<th scope="row">
													<label for="proddisp_container_padding"><?php esc_html_e('Container Padding', 'product-display'); ?></label>
												</th>
												<td>
													<input type="number" id="proddisp_container_padding" name="proddisp_container_padding" class="small-text" min="0" max="100"
														value="<?php echo isset($showcase_data['container_padding']) ? esc_attr($showcase_data['container_padding']) : '25px'; ?>">
													<p class="description"><?php esc_html_e('Padding inside grid items in pixels.', 'product-display'); ?></p>
												</td>
											</tr>

											<tr>
												<th scope="row">
													<label for="proddisp_container_margin"><?php esc_html_e('Container Margin', 'product-display'); ?></label>
												</th>
												<td>
													<input type="text" id="proddisp_container_margin" name="proddisp_container_margin" class="regular-text"
														value="<?php echo isset($showcase_data['container_margin']) ? esc_attr($showcase_data['container_margin']) : '0px'; ?>">
													<p class="description"><?php esc_html_e('Margin of the container (e.g., 20px or 20px 30px).', 'product-display'); ?></p>
												</td>
											</tr>

											<tr>
												<th scope="row">
													<label for="proddisp_columns"><?php esc_html_e('Columns', 'product-display'); ?></label>
												</th>
												<td>
													<input type="number" id="proddisp_columns" name="proddisp_columns" class="small-text" min="1" max="6"
													value="<?php echo isset($showcase_data['columns']) ? esc_attr($showcase_data['columns']) : '4'; ?>">
													<p class="description"><?php esc_html_e('Number of columns to display (for Grid, Gallery layouts).', 'product-display'); ?></p>
												</td>
											</tr>
											

											<tr>
												<th scope="row">
													<label for="proddisp_grid_gap"><?php esc_html_e('Grid Gap', 'product-display'); ?></label>
												</th>
												<td>
													<input type="number" id="proddisp_grid_gap" name="proddisp_grid_gap" class="small-text" min="0" max="100"
														value="<?php echo isset($showcase_data['grid_gap']) ? esc_attr($showcase_data['grid_gap']) : '20px'; ?>">
													<p class="description"><?php esc_html_e('Space between grid items in pixels.', 'product-display'); ?></p>
												</td>
											</tr>
											
											<tr>
												<th scope="row">
													<label for="proddisp_grid_width"><?php esc_html_e('Grid Width', 'product-display'); ?></label>
												</th>
												<td>
													<input type="number" id="proddisp_grid_width" name="proddisp_grid_width" class="small-text" min="0" max="100"
														value="<?php echo isset($showcase_data['grid_width']) ? esc_attr($showcase_data['grid_width']) : '100%'; ?>">
													<p class="description"><?php esc_html_e('Border width of grid items in pixels.', 'product-display'); ?></p>
												</td>
											</tr>

								
										</table>

									<h3 class="wcps-settings-subheading"><?php esc_html_e('🧊 Product Style', 'product-display'); ?></h3>
										<table class="form-table">

											<tr>
												<th scope="row">
													<label for="proddisp_product_background"><?php esc_html_e('Product Background', 'product-display'); ?></label>
												</th>
												<td>
													<input type="text" id="proddisp_product_background" name="proddisp_product_background" class="wcps-color-picker"
														value="<?php echo isset($showcase_data['product_background']) ? esc_attr($showcase_data['product_background']) : '#fff'; ?>">
													<p class="description"><?php esc_html_e('Background color of product items.', 'product-display'); ?></p>
												</td>
											</tr>

											<tr>
												<th scope="row">
													<label for="proddisp_product_content_padding"><?php esc_html_e('Content Padding (px)', 'product-display'); ?></label>
												</th>
												<td>
													<input type="number" id="proddisp_product_content_padding" name="proddisp_product_content_padding" class="small-text" min="0" value="<?php echo isset($showcase_data['product_content_padding']) ? esc_attr($showcase_data['product_content_padding']) : '15'; ?>">
												</td>
											</tr>

										
								
											
											<tr>
												<th scope="row">
													<label for="proddisp_product_title"><?php esc_html_e('Product Title Color', 'product-display'); ?></label>
												</th>
												<td>
													<input type="text" id="proddisp_product_title" name="proddisp_product_title" class="wcps-color-picker"
														value="<?php echo isset($showcase_data['product_title']) ? esc_attr($showcase_data['product_title']) : '#0170B9'; ?>">
													<p class="description"><?php esc_html_e('Used for product title color', 'product-display'); ?></p>
												</td>
											</tr>

											<tr>
												<th scope="row">
													<label for="proddisp_product_title_hover_color"><?php esc_html_e('Title Hover Color', 'product-display'); ?></label>
												</th>
												<td>
													<input type="text" id="proddisp_product_title_hover_color" name="proddisp_product_title_hover_color" class="wcps-color-picker"
														value="<?php echo isset($showcase_data['product_title_hover_color']) ? esc_attr($showcase_data['product_title_hover_color']) : '#0170B9'; ?>">
													<p class="description"><?php esc_html_e('Color of product title on hover.', 'product-display'); ?></p>
												</td>
											</tr>

											<tr>
												<th scope="row">
													<label for="proddisp_title_size"><?php esc_html_e('Title Font Size (px)', 'product-display'); ?></label>
												</th>
												<td>
													<input type="number" id="proddisp_title_size" name="proddisp_title_size" class="small-text" min="10" max="36"
														value="<?php echo isset($showcase_data['title_size']) ? esc_attr($showcase_data['title_size']) : '16'; ?>">
												</td>
											</tr>
											<tr>
												<th scope="row">
													<label for="proddisp_title_weight"><?php esc_html_e('Title Font Weight', 'product-display'); ?></label>
												</th>
												<td>
													<select id="proddisp_title_weight" name="proddisp_title_weight">
														<option value="normal" <?php selected(isset($showcase_data['title_weight']) ? $showcase_data['title_weight'] : '600', 'normal'); ?>><?php esc_html_e('Normal', 'product-display'); ?></option>
														<option value="500" <?php selected(isset($showcase_data['title_weight']) ? $showcase_data['title_weight'] : '600', '500'); ?>><?php esc_html_e('Medium (500)', 'product-display'); ?></option>
														<option value="600" <?php selected(isset($showcase_data['title_weight']) ? $showcase_data['title_weight'] : '600', '600'); ?>><?php esc_html_e('Semi-Bold (600)', 'product-display'); ?></option>
														<option value="700" <?php selected(isset($showcase_data['title_weight']) ? $showcase_data['title_weight'] : '600', '700'); ?>><?php esc_html_e('Bold (700)', 'product-display'); ?></option>
													</select>
												</td>
											</tr>

											<tr>
												<th scope="row">
													<label for="proddisp_description_color"><?php esc_html_e('Description Text Color', 'product-display'); ?></label>
												</th>
												<td>
													<input type="text" id="proddisp_description_color" name="proddisp_description_color" class="wcps-color-picker"
														value="<?php echo isset($showcase_data['description_color']) ? esc_attr($showcase_data['description_color']) : '#23282d'; ?>">
													<p class="description"><?php esc_html_e('Used for product description color', 'product-display'); ?></p>
												</td>
											</tr>

											<tr>
												<th scope="row">
													<label for="proddisp_desc_size"><?php esc_html_e('Description Font Size (px)', 'product-display'); ?></label>
												</th>
												<td>
													<input type="number" id="proddisp_desc_size" name="proddisp_desc_size" class="small-text" min="10" max="24"
														value="<?php echo isset($showcase_data['desc_size']) ? esc_attr($showcase_data['desc_size']) : '14'; ?>">
												</td>
											</tr>

											
											<tr>
												<th scope="row">
													<label for="proddisp_delete_color"><?php esc_html_e('Price Delete Color', 'product-display'); ?></label>
												</th>
												<td>
													<input type="text" id="proddisp_delete_color" name="proddisp_delete_color" class="wcps-color-picker"
														value="<?php echo isset($showcase_data['price_delete_color']) ? esc_attr($showcase_data['price_delete_color']) : '#333333'; ?>">
												</td>
											</tr>
											<tr>
												<th scope="row">
													<label for="proddisp_price_color"><?php esc_html_e('Price Color', 'product-display'); ?></label>
												</th>
												<td>
													<input type="text" id="proddisp_price_color" name="proddisp_price_color" class="wcps-color-picker"
														value="<?php echo isset($showcase_data['price_color']) ? esc_attr($showcase_data['price_color']) : '#0170B9'; ?>">
												</td>
											</tr>			
										
											<tr>
												<th scope="row">
													<label for="proddisp_price_size"><?php esc_html_e('Price Font Size (px)', 'product-display'); ?></label>
												</th>
												<td>
													<input type="number" id="proddisp_price_size" name="proddisp_price_size" class="small-text" min="10" max="36"
														value="<?php echo isset($showcase_data['price_size']) ? esc_attr($showcase_data['price_size']) : '18'; ?>">
												</td>
											</tr>
											<tr>
												<th scope="row">
													<label for="proddisp_price_weight"><?php esc_html_e('Price Font Weight', 'product-display'); ?></label>
												</th>
												<td>
													<select id="proddisp_price_weight" name="proddisp_price_weight">
														<option value="normal" <?php selected(isset($showcase_data['price_weight']) ? $showcase_data['price_weight'] : '700', 'normal'); ?>><?php esc_html_e('Normal', 'product-display'); ?></option>
														<option value="500" <?php selected(isset($showcase_data['price_weight']) ? $showcase_data['price_weight'] : '700', '500'); ?>><?php esc_html_e('Medium (500)', 'product-display'); ?></option>
														<option value="600" <?php selected(isset($showcase_data['price_weight']) ? $showcase_data['price_weight'] : '700', '600'); ?>><?php esc_html_e('Semi-Bold (600)', 'product-display'); ?></option>
														<option value="700" <?php selected(isset($showcase_data['price_weight']) ? $showcase_data['price_weight'] : '700', '700'); ?>><?php esc_html_e('Bold (700)', 'product-display'); ?></option>
													</select>
												</td>
											</tr>

											

											<tr>
												<th scope="row">
													<label for="proddisp_star_size"><?php esc_html_e('Star Size', 'product-display'); ?></label>
												</th>
												<td>
													<input type="text" id="proddisp_star_size" name="proddisp_star_size" class="regular-text"
														value="<?php echo isset($showcase_data['star_size']) ? esc_attr($showcase_data['star_size']) : '14px'; ?>">
													<p class="description"><?php esc_html_e('Size of rating stars.', 'product-display'); ?></p>
												</td>
											</tr>

											<tr>
												<th scope="row">
													<label for="proddisp_star_color"><?php esc_html_e('Rating Star Color', 'product-display'); ?></label>
												</th>
												<td>
													<input type="text" id="proddisp_star_color" name="proddisp_star_color" class="wcps-color-picker"
														value="<?php echo isset($showcase_data['star_color']) ? esc_attr($showcase_data['star_color']) : '#ffc107'; ?>">
												</td>
											</tr>

												<tr>
												<th scope="row">
													<label for="proddisp_text_align"><?php esc_html_e('Text Alignment', 'product-display'); ?></label>
												</th>
												<td>
													<select id="proddisp_text_align" name="proddisp_text_align">
														<option value="left" <?php selected(isset($showcase_data['text_align']) ? $showcase_data['text_align'] : 'left', 'left'); ?>><?php esc_html_e('Left', 'product-display'); ?></option>
														<option value="center" <?php selected(isset($showcase_data['text_align']) ? $showcase_data['text_align'] : 'left', 'center'); ?>><?php esc_html_e('Center', 'product-display'); ?></option>
														<option value="right" <?php selected(isset($showcase_data['text_align']) ? $showcase_data['text_align'] : 'left', 'right'); ?>><?php esc_html_e('Right', 'product-display'); ?></option>
													</select>
												</td>
											</tr>
											
											<tr>
												<th scope="row">
													<label for="proddisp_border_radius"><?php esc_html_e('Border Radius (px)', 'product-display'); ?></label>
												</th>
												<td>
													<input type="number" id="proddisp_border_radius" name="proddisp_border_radius" class="small-text" min="0"
														value="<?php echo isset($showcase_data['border_radius']) ? esc_attr($showcase_data['border_radius']) : '4'; ?>">
												</td>
											</tr>
											<tr>
												<th scope="row">
													<label for="proddisp_border_style"><?php esc_html_e('Border Style', 'product-display'); ?></label>
												</th>
												<td>
													<select id="proddisp_border_style" name="proddisp_border_style">
														<option value="none" <?php selected(isset($showcase_data['border_style']) ? $showcase_data['border_style'] : 'solid', 'none'); ?>><?php esc_html_e('None', 'product-display'); ?></option>
														<option value="solid" <?php selected(isset($showcase_data['border_style']) ? $showcase_data['border_style'] : 'solid', 'solid'); ?>><?php esc_html_e('Solid', 'product-display'); ?></option>
														<option value="dashed" <?php selected(isset($showcase_data['border_style']) ? $showcase_data['border_style'] : 'solid', 'dashed'); ?>><?php esc_html_e('Dashed', 'product-display'); ?></option>
														<option value="dotted" <?php selected(isset($showcase_data['border_style']) ? $showcase_data['border_style'] : 'solid', 'dotted'); ?>><?php esc_html_e('Dotted', 'product-display'); ?></option>
													</select>
												</td>
											</tr>
								
								
											
										</table>

									
									<h3 class="wcps-settings-subheading"><?php esc_html_e('🖼️ Product Image', 'product-display'); ?></h3>
										<table class="form-table">

											<tr>
												<th scope="row">
													<label for="proddisp_product_image_width"><?php esc_html_e('Product Image Width', 'product-display'); ?></label>
												</th>
												<td>
													<input type="text" id="proddisp_product_image_width" name="proddisp_product_image_width" class="regular-text"
														value="<?php echo isset($showcase_data['product_image_width']) ? esc_attr($showcase_data['product_image_width']) : '100%'; ?>">
													<p class="description"><?php esc_html_e('Width of product images.', 'product-display'); ?></p>
												</td>
											</tr>

											<tr>
												<th scope="row">
													<label for="proddisp_product_image_height"><?php esc_html_e('Product Image Height', 'product-display'); ?></label>
												</th>
												<td>
													<input type="text" id="proddisp_product_image_height" name="proddisp_product_image_height" class="regular-text"
														value="<?php echo isset($showcase_data['product_image_height']) ? esc_attr($showcase_data['product_image_height']) : 'auto'; ?>">
													<p class="description"><?php esc_html_e('Height of product images.', 'product-display'); ?></p>
												</td>
											</tr>
											<tr>
												<th scope="row">
													<label for="proddisp_image_aspect_ratio"><?php esc_html_e('Image Aspect Ratio', 'product-display'); ?></label>
												</th>
												<td>
													<select id="proddisp_image_aspect_ratio" name="proddisp_image_aspect_ratio">
														<option value="(1,1)" <?php selected(isset($showcase_data['image_aspect_ratio']) ? $showcase_data['image_aspect_ratio'] : '(1,1)', '(1,1)'); ?>><?php esc_html_e('1:1 (Square)', 'product-display'); ?></option>
														<option value="(4,3)" <?php selected(isset($showcase_data['image_aspect_ratio']) ? $showcase_data['image_aspect_ratio'] : '(1,1)', '(4,3)'); ?>><?php esc_html_e('4:3 (Standard)', 'product-display'); ?></option>
														<option value="(16,9)" <?php selected(isset($showcase_data['image_aspect_ratio']) ? $showcase_data['image_aspect_ratio'] : '(1,1)', '(16,9)'); ?>><?php esc_html_e('16:9 (Widescreen)', 'product-display'); ?></option>
														<option value="(3,4)" <?php selected(isset($showcase_data['image_aspect_ratio']) ? $showcase_data['image_aspect_ratio'] : '(1,1)', '(3,4)'); ?>><?php esc_html_e('3:4 (Portrait)', 'product-display'); ?></option>
														<option value="auto" <?php selected(isset($showcase_data['image_aspect_ratio']) ? $showcase_data['image_aspect_ratio'] : '(1,1)', 'auto'); ?>><?php esc_html_e('Auto (Natural)', 'product-display'); ?></option>
													</select>
												</td>
											</tr>
											
											<tr>
												<th scope="row">
													<label for="proddisp_image_border_radius"><?php esc_html_e('Image Border Radius (px)', 'product-display'); ?></label>
												</th>
												<td>
													<input type="number" id="proddisp_image_border_radius" name="proddisp_image_border_radius" class="small-text" min="0"
														value="<?php echo isset($showcase_data['image_border_radius']) ? esc_attr($showcase_data['image_border_radius']) : '0'; ?>">
												</td>
											</tr>
										</table>
									
									<h3 class="wcps-settings-subheading"><?php esc_html_e('🧩 Actions Buttons', 'product-display'); ?></h3>
										<table class="form-table">
											
											<tr>
												<th scope="row">
													<label for="proddisp_button_border_radius"><?php esc_html_e('Button Border Radius (px)', 'product-display'); ?></label>
												</th>
												<td>
													<input type="number" id="proddisp_button_border_radius" name="proddisp_button_border_radius" class="small-text" min="0" max="50"
														value="<?php echo isset($showcase_data['button_border_radius']) ? esc_attr($showcase_data['button_border_radius']) : '4'; ?>">
													<p class="description"><?php esc_html_e('Overrides the button style selection if set', 'product-display'); ?></p>
												</td>
											</tr>
											<tr>
												<th scope="row">
													<label for="proddisp_button_bg_color"><?php esc_html_e('Button Background Color', 'product-display'); ?></label>
												</th>
												<td>
													<input type="text" id="proddisp_button_bg_color" name="proddisp_button_bg_color" class="wcps-color-picker"
														value="<?php echo isset($showcase_data['button_bg_color']) ? esc_attr($showcase_data['button_bg_color']) : '#0170B9'; ?>">
												</td>
											</tr>
											<!-- Update Save 0 -->
											<tr>
												<th scope="row">
													<label for="proddisp_button_text_color"><?php esc_html_e('Button Text Color', 'product-display'); ?></label>
												</th>
												<td>
													<input type="text" id="proddisp_button_text_color" name="proddisp_button_text_color" class="wcps-color-picker"
														value="<?php echo isset($showcase_data['button_text_color']) ? esc_attr($showcase_data['button_text_color']) : '#ffffff'; ?>">
												</td>
											</tr>
											<tr>
												<th scope="row">
													<label for="proddisp_button_hover_bg"><?php esc_html_e('Button Hover Background', 'product-display'); ?></label>
												</th>
												<td>
													<input type="text" id="proddisp_button_hover_bg" name="proddisp_button_hover_bg" class="wcps-color-picker"
														value="<?php echo isset($showcase_data['button_hover_bg']) ? esc_attr($showcase_data['button_hover_bg']) : '#015293'; ?>">
												</td>
											</tr>
											<tr>
												<th scope="row">
													<label for="proddisp_button_hover_text_color"><?php esc_html_e('Button Hover Text Color', 'product-display'); ?></label>
												</th>
												<td>
													<input type="text" id="proddisp_button_hover_text_color" name="proddisp_button_hover_text_color" class="wcps-color-picker"
														value="<?php echo isset($showcase_data['button_hover_text_color']) ? esc_attr($showcase_data['button_hover_text_color']) : '#ffffff'; ?>">
												</td>
											</tr>
											<!-- Button Settings -->
											<tr>
												<th scope="row">
													<label for="proddisp_button_font_size"><?php esc_html_e('Button Font Size', 'product-display'); ?></label>
												</th>
												<td>
													<input type="text" id="proddisp_button_font_size" name="proddisp_button_font_size" class="regular-text"
														value="<?php echo isset($showcase_data['button_font_size']) ? esc_attr($showcase_data['button_font_size']) : '14px'; ?>">
													<p class="description"><?php esc_html_e('Font size of buttons.', 'product-display'); ?></p>
												</td>
											</tr>

											<tr>
												<th scope="row">
													<label for="proddisp_button_padding"><?php esc_html_e('Button Padding', 'product-display'); ?></label>
												</th>
												<td>
													<input type="text" id="proddisp_button_padding" name="proddisp_button_padding" class="regular-text"
														value="<?php echo isset($showcase_data['button_padding']) ? esc_attr($showcase_data['button_padding']) : '8px 12px'; ?>">
													<p class="description"><?php esc_html_e('Padding of buttons.', 'product-display'); ?></p>
												</td>
											</tr>

											<tr>
												<th scope="row">
													<label for="proddisp_button_margin"><?php esc_html_e('Button Margin', 'product-display'); ?></label>
												</th>
												<td>
													<input type="text" id="proddisp_button_margin" name="proddisp_button_margin" class="regular-text"
														value="<?php echo isset($showcase_data['button_margin']) ? esc_attr($showcase_data['button_margin']) : '0px'; ?>">
													<p class="description"><?php esc_html_e('Margin of buttons.', 'product-display'); ?></p>
												</td>
											</tr>

											
										</table>

									<!-- Others settings -->
									<h3 class="wcps-settings-subheading"><?php esc_html_e('🏷️ Product Badge', 'product-display'); ?></h3>
										<table class="form-table">
											<tr class="grid-layout-settings">
												<td>
													<table class="form-table">
														
														<tr>
															<th scope="row">
																<label for="proddisp_product_badge_background"><?php esc_html_e('Badge Background', 'product-display'); ?></label>
															</th>
															<td>
																<input type="text" id="proddisp_product_badge_background" name="proddisp_product_badge_background" class="wcps-color-picker"
																	value="<?php echo isset($showcase_data['product_badge_background']) ? esc_attr($showcase_data['product_badge_background']) : 'rgb(54, 182, 217)'; ?>">
																<p class="description"><?php esc_html_e('Background color of product badges.', 'product-display'); ?></p>
															</td>
														</tr>

														<tr>
															<th scope="row">
																<label for="proddisp_product_badge_font_color"><?php esc_html_e('Badge Font Color', 'product-display'); ?></label>
															</th>
															<td>
																<input type="text" id="proddisp_product_badge_font_color" name="proddisp_product_badge_font_color" class="wcps-color-picker"
																	value="<?php echo isset($showcase_data['product_badge_font_color']) ? esc_attr($showcase_data['product_badge_font_color']) : '#ffffff'; ?>">
																<p class="description"><?php esc_html_e('Font color of product badges.', 'product-display'); ?></p>
															</td>
														</tr>
													
														<tr>
															<th scope="row">
																<label for="proddisp_product_badge_font_size"><?php esc_html_e('Badge Font Size', 'product-display'); ?></label>
															</th>
															<td>
																<input type="text" id="proddisp_product_badge_font_size" name="proddisp_product_badge_font_size" class="regular-text"
																	value="<?php echo isset($showcase_data['product_badge_font_size']) ? esc_attr($showcase_data['product_badge_font_size']) : '12px'; ?>">
																<p class="description"><?php esc_html_e('Font size of product badges.', 'product-display'); ?></p>
															</td>
														</tr>

														<tr>
															<th scope="row">
																<label for="proddisp_product_badge_font_weight"><?php esc_html_e('Badge Font Weight', 'product-display'); ?></label>
															</th>
															<td>
																<select id="proddisp_product_badge_font_weight" name="proddisp_product_badge_font_weight" class="regular-text">
																	<option value="400" <?php selected(isset($showcase_data['product_badge_font_weight']) ? $showcase_data['product_badge_font_weight'] : '600', '400'); ?>><?php esc_html_e('Normal', 'product-display'); ?></option>
																	<option value="600" <?php selected(isset($showcase_data['product_badge_font_weight']) ? $showcase_data['product_badge_font_weight'] : '600', '600'); ?>><?php esc_html_e('Semi Bold', 'product-display'); ?></option>
																	<option value="700" <?php selected(isset($showcase_data['product_badge_font_weight']) ? $showcase_data['product_badge_font_weight'] : '600', '700'); ?>><?php esc_html_e('Bold', 'product-display'); ?></option>
																</select>
																<p class="description"><?php esc_html_e('Font weight of product badges.', 'product-display'); ?></p>
															</td>
														</tr>

														<tr>
															<th scope="row">
																<label for="proddisp_product_badge_text_align"><?php esc_html_e('Badge Text Align', 'product-display'); ?></label>
															</th>
															<td>
																<select id="proddisp_product_badge_text_align" name="proddisp_product_badge_text_align" class="regular-text">
																	<option value="left" <?php selected(isset($showcase_data['product_badge_text_align']) ? $showcase_data['product_badge_text_align'] : 'center', 'left'); ?>><?php esc_html_e('Left', 'product-display'); ?></option>
																	<option value="center" <?php selected(isset($showcase_data['product_badge_text_align']) ? $showcase_data['product_badge_text_align'] : 'center', 'center'); ?>><?php esc_html_e('Center', 'product-display'); ?></option>
																	<option value="right" <?php selected(isset($showcase_data['product_badge_text_align']) ? $showcase_data['product_badge_text_align'] : 'center', 'right'); ?>><?php esc_html_e('Right', 'product-display'); ?></option>
																</select>
																<p class="description"><?php esc_html_e('Text alignment of product badges.', 'product-display'); ?></p>
															</td>
														</tr>


														<tr>
															<th scope="row">
																<label for="proddisp_product_badge_text_transform"><?php esc_html_e('Badge Text Transform', 'product-display'); ?></label>
															</th>
															<td>
																<select id="proddisp_product_badge_text_transform" name="proddisp_product_badge_text_transform" class="regular-text">
																	<option value="none" <?php selected(isset($showcase_data['product_badge_text_transform']) ? $showcase_data['product_badge_text_transform'] : 'capitalize', 'none'); ?>><?php esc_html_e('None', 'product-display'); ?></option>
																	<option value="uppercase" <?php selected(isset($showcase_data['product_badge_text_transform']) ? $showcase_data['product_badge_text_transform'] : 'capitalize', 'uppercase'); ?>><?php esc_html_e('Uppercase', 'product-display'); ?></option>
																	<option value="capitalize" <?php selected(isset($showcase_data['product_badge_text_transform']) ? $showcase_data['product_badge_text_transform'] : 'capitalize', 'capitalize'); ?>><?php esc_html_e('Capitalize', 'product-display'); ?></option>
																	<option value="lowercase" <?php selected(isset($showcase_data['product_badge_text_transform']) ? $showcase_data['product_badge_text_transform'] : 'capitalize', 'lowercase'); ?>><?php esc_html_e('Lowercase', 'product-display'); ?></option>
																</select>
																<p class="description"><?php esc_html_e('Text transform of product badges.', 'product-display'); ?></p>
															</td>
														</tr>

														<tr>
															<th scope="row">
																<label for="proddisp_product_badge_border_radius"><?php esc_html_e('Badge Border Radius', 'product-display'); ?></label>
															</th>
															<td>
																<input type="text" id="proddisp_product_badge_border_radius" name="proddisp_product_badge_border_radius" class="regular-text"
																	value="<?php echo isset($showcase_data['product_badge_border_radius']) ? esc_attr($showcase_data['product_badge_border_radius']) : '20px'; ?>">
																<p class="description"><?php esc_html_e('Border radius of product badges.', 'product-display'); ?></p>
															</td>
														</tr>

														<tr>
															<th scope="row">
																<label for="proddisp_product_badge_padding"><?php esc_html_e('Badge Padding', 'product-display'); ?></label>
															</th>
															<td>
																<input type="text" id="proddisp_product_badge_padding" name="proddisp_product_badge_padding" class="regular-text"
																	value="<?php echo isset($showcase_data['product_badge_padding']) ? esc_attr($showcase_data['product_badge_padding']) : '5px'; ?>">
																<p class="description"><?php esc_html_e('Padding of product badges.', 'product-display'); ?></p>
															</td>
														</tr>
														
														<tr>
															<th scope="row">
																<label for="proddisp_product_badge_margin"><?php esc_html_e('Badge Margin', 'product-display'); ?></label>
															</th>
															<td>
																<input type="text" id="proddisp_product_badge_margin" name="proddisp_product_badge_margin" class="regular-text"
																	value="<?php echo isset($showcase_data['product_badge_margin']) ? esc_attr($showcase_data['product_badge_margin']) : '0px'; ?>">
																<p class="description"><?php esc_html_e('Margin of product badges.', 'product-display'); ?></p>
															</td>
														</tr>

														
													</table>
												</td>
											</tr>
										</table>
									
								</div>
								 <!-- Design Settings - Keep the same structure END -->
								
								<!-- Features Settings - Keep the same structure -->
								<div id="features" class="wcps-tab-panel">
									<table class="form-table">
										<tr>
											<th scope="row">
												<label><?php esc_html_e('Product Actions', 'product-display'); ?></label>
											</th>
											<td>
												<!-- Compare Button -->
												<div class="wcps-button-option">
													<div class="wcps-toggle-wrapper">
														<label class="wcps-toggle-switch">
															<input type="checkbox" name="proddisp_show_compare" value="yes" <?php checked(isset($showcase_data['show_compare']) ? $showcase_data['show_compare'] : 'yes', 'yes'); ?>>
															<span class="wcps-toggle-slider"></span>
														</label>
														<span class="wcps-toggle-label"><?php esc_html_e('Show Compare Button', 'product-display'); ?></span>
													</div>
													<div class="wcps-icon-select" <?php echo isset($showcase_data['show_compare']) && 'yes' === $showcase_data['show_compare'] ? '' : 'style="display:none;"'; ?>>
														<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
															<div class="wcps-pro-locked">
														<?php endif; ?>
														<label><?php esc_html_e('Display mode:', 'product-display'); ?></label>
														<select name="proddisp_compare_display_mode" class="regular-text" <?php echo ! PRODDISP_Loader::is_pro_active() ? 'disabled' : ''; ?>>
															<option value="icon_text" <?php selected(isset($showcase_data['compare_display_mode']) ? $showcase_data['compare_display_mode'] : 'icon_text', 'icon_text'); ?>><?php esc_html_e('Icon & Text', 'product-display'); ?></option>
															<option value="icon_only" <?php selected(isset($showcase_data['compare_display_mode']) ? $showcase_data['compare_display_mode'] : 'icon_text', 'icon_only'); ?>><?php esc_html_e('Icon Only', 'product-display'); ?></option>
															<option value="text_only" <?php selected(isset($showcase_data['compare_display_mode']) ? $showcase_data['compare_display_mode'] : 'icon_text', 'text_only'); ?>><?php esc_html_e('Text Only', 'product-display'); ?></option>
														</select>
														<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
															<span class="wcps-pro-icon" title="Pro"><svg style="width:16px;height:16px;vertical-align:middle;margin-left:5px;fill:#f1b600;" viewBox="0 0 24 24"><path d="M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/></svg></span>
															<span class="wcps-pro-tooltip">Display mode options are available in the Pro version. <span class="wcps-upgrade-pro-btn" tabindex="0"><?php esc_html_e('Upgrade to Pro', 'product-display'); ?></span></span>
															</div>
														<?php endif; ?>
														<div class="wcps-icon-picker" <?php echo isset($showcase_data['compare_display_mode']) && 'text_only' === $showcase_data['compare_display_mode'] ? 'style="display:none;"' : ''; ?>>
															<label><?php esc_html_e('Select Icon:', 'product-display'); ?></label>
															<input type="text" name="proddisp_compare_icon" class="wcps-icon-input" placeholder="fa-chart-bar" value="<?php echo isset($showcase_data['compare_icon']) ? esc_attr($showcase_data['compare_icon']) : 'fa-chart-bar'; ?>" />
															<button type="button" class="button wcps-icon-select-btn"><?php esc_html_e('Select Icon', 'product-display'); ?></button>
														</div>
													</div>
												</div>
												
												<!-- Wishlist Button -->
												<div class="wcps-button-option">
													<div class="wcps-toggle-wrapper">
														<label class="wcps-toggle-switch">
															<input type="checkbox" name="proddisp_show_wishlist" value="yes" <?php checked(isset($showcase_data['show_wishlist']) ? $showcase_data['show_wishlist'] : 'yes', 'yes'); ?>>
															<span class="wcps-toggle-slider"></span>
														</label>
														<span class="wcps-toggle-label"><?php esc_html_e('Show Wishlist Button', 'product-display'); ?></span>
													</div>
													<div class="wcps-icon-select" <?php echo isset($showcase_data['show_wishlist']) && 'yes' === $showcase_data['show_wishlist'] ? '' : 'style="display:none;"'; ?>>
														<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
															<div class="wcps-pro-locked">
														<?php endif; ?>
														<label><?php esc_html_e('Display mode:', 'product-display'); ?></label>
														<select name="proddisp_wishlist_display_mode" class="regular-text" <?php echo ! PRODDISP_Loader::is_pro_active() ? 'disabled' : ''; ?>>
															<option value="icon_text" <?php selected(isset($showcase_data['wishlist_display_mode']) ? $showcase_data['wishlist_display_mode'] : 'icon_text', 'icon_text'); ?>><?php esc_html_e('Icon & Text', 'product-display'); ?></option>
															<option value="icon_only" <?php selected(isset($showcase_data['wishlist_display_mode']) ? $showcase_data['wishlist_display_mode'] : 'icon_text', 'icon_only'); ?>><?php esc_html_e('Icon Only', 'product-display'); ?></option>
															<option value="text_only" <?php selected(isset($showcase_data['wishlist_display_mode']) ? $showcase_data['wishlist_display_mode'] : 'icon_text', 'text_only'); ?>><?php esc_html_e('Text Only', 'product-display'); ?></option>
														</select>
														<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
															<span class="wcps-pro-icon" title="Pro"><svg style="width:16px;height:16px;vertical-align:middle;margin-left:5px;fill:#f1b600;" viewBox="0 0 24 24"><path d="M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/></svg></span>
															<span class="wcps-pro-tooltip">Display mode options are available in the Pro version. <span class="wcps-upgrade-pro-btn" tabindex="0"><?php esc_html_e('Upgrade to Pro', 'product-display'); ?></span></span>
															</div>
														<?php endif; ?>
														<div class="wcps-icon-picker" <?php echo isset($showcase_data['wishlist_display_mode']) && 'text_only' === $showcase_data['wishlist_display_mode'] ? 'style="display:none;"' : ''; ?>>
															<label><?php esc_html_e('Select Icon:', 'product-display'); ?></label>
															<input type="text" name="proddisp_wishlist_icon" class="wcps-icon-input" placeholder="fa-heart" value="<?php echo isset($showcase_data['wishlist_icon']) ? esc_attr($showcase_data['wishlist_icon']) : 'fa-heart'; ?>" />
															<button type="button" class="button wcps-icon-select-btn"><?php esc_html_e('Select Icon', 'product-display'); ?></button>
														</div>
													</div>
												</div>
												
												<!-- Quick View Button -->
												<div class="wcps-button-option">
													<div class="wcps-toggle-wrapper">
														<label class="wcps-toggle-switch">
															<input type="checkbox" name="proddisp_show_quickview" value="yes" <?php checked(isset($showcase_data['show_quickview']) ? $showcase_data['show_quickview'] : 'yes', 'yes'); ?>>
															<span class="wcps-toggle-slider"></span>
														</label>
														<span class="wcps-toggle-label"><?php esc_html_e('Show Quick View Button', 'product-display'); ?></span>
													</div>
													<div class="wcps-icon-select" <?php echo isset($showcase_data['show_quickview']) && 'yes' === $showcase_data['show_quickview'] ? '' : 'style="display:none;"'; ?>>
														<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
															<div class="wcps-pro-locked">
														<?php endif; ?>
														<label><?php esc_html_e('Display mode:', 'product-display'); ?></label>
														<select name="proddisp_quickview_display_mode" class="regular-text" <?php echo ! PRODDISP_Loader::is_pro_active() ? 'disabled' : ''; ?>>
															<option value="icon_text" <?php selected(isset($showcase_data['quickview_display_mode']) ? $showcase_data['quickview_display_mode'] : 'icon_text', 'icon_text'); ?>><?php esc_html_e('Icon & Text', 'product-display'); ?></option>
															<option value="icon_only" <?php selected(isset($showcase_data['quickview_display_mode']) ? $showcase_data['quickview_display_mode'] : 'icon_text', 'icon_only'); ?>><?php esc_html_e('Icon Only', 'product-display'); ?></option>
															<option value="text_only" <?php selected(isset($showcase_data['quickview_display_mode']) ? $showcase_data['quickview_display_mode'] : 'icon_text', 'text_only'); ?>><?php esc_html_e('Text Only', 'product-display'); ?></option>
														</select>
														<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
															<span class="wcps-pro-icon" title="Pro"><svg style="width:16px;height:16px;vertical-align:middle;margin-left:5px;fill:#f1b600;" viewBox="0 0 24 24"><path d="M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/></svg></span>
															<span class="wcps-pro-tooltip">Display mode options are available in the Pro version. <span class="wcps-upgrade-pro-btn" tabindex="0"><?php esc_html_e('Upgrade to Pro', 'product-display'); ?></span></span>
															</div>
														<?php endif; ?>
														<div class="wcps-icon-picker" <?php echo isset($showcase_data['quickview_display_mode']) && 'text_only' === $showcase_data['quickview_display_mode'] ? 'style="display:none;"' : ''; ?>>
															<label><?php esc_html_e('Select Icon:', 'product-display'); ?></label>
															<input type="text" name="proddisp_quickview_icon" class="wcps-icon-input" placeholder="fa-eye" value="<?php echo isset($showcase_data['quickview_icon']) ? esc_attr($showcase_data['quickview_icon']) : 'fa-eye'; ?>" />
															<button type="button" class="button wcps-icon-select-btn"><?php esc_html_e('Select Icon', 'product-display'); ?></button>
														</div>
													</div>
												</div>
												
												<!-- Add to Cart Button -->
												<div class="wcps-button-option">
													<div class="wcps-toggle-wrapper">
														<label class="wcps-toggle-switch">
															<input type="checkbox" name="proddisp_show_addtocart" value="yes" <?php checked(isset($showcase_data['show_addtocart']) ? $showcase_data['show_addtocart'] : 'yes', 'yes'); ?>>
															<span class="wcps-toggle-slider"></span>
														</label>
														<span class="wcps-toggle-label"><?php esc_html_e('Show Add to Cart Button', 'product-display'); ?></span>
													</div>
													<div class="wcps-icon-select" <?php echo isset($showcase_data['show_addtocart']) && 'yes' === $showcase_data['show_addtocart'] ? '' : 'style="display:none;"'; ?>>
														<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
															<div class="wcps-pro-locked">
														<?php endif; ?>
														<label><?php esc_html_e('Display mode:', 'product-display'); ?></label>
														<select name="proddisp_addtocart_display_mode" class="regular-text" <?php echo ! PRODDISP_Loader::is_pro_active() ? 'disabled' : ''; ?>>
															<option value="icon_text" <?php selected(isset($showcase_data['addtocart_display_mode']) ? $showcase_data['addtocart_display_mode'] : 'icon_text', 'icon_text'); ?>><?php esc_html_e('Icon & Text', 'product-display'); ?></option>
															<option value="icon_only" <?php selected(isset($showcase_data['addtocart_display_mode']) ? $showcase_data['addtocart_display_mode'] : 'icon_text', 'icon_only'); ?>><?php esc_html_e('Icon Only', 'product-display'); ?></option>
															<option value="text_only" <?php selected(isset($showcase_data['addtocart_display_mode']) ? $showcase_data['addtocart_display_mode'] : 'text_only'); ?>><?php esc_html_e('Text Only', 'product-display'); ?></option>
														</select>
														<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
															<span class="wcps-pro-icon" title="Pro"><svg style="width:16px;height:16px;vertical-align:middle;margin-left:5px;fill:#f1b600;" viewBox="0 0 24 24"><path d="M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/></svg></span>
															<span class="wcps-pro-tooltip">Display mode options are available in the Pro version. <span class="wcps-upgrade-pro-btn" tabindex="0"><?php esc_html_e('Upgrade to Pro', 'product-display'); ?></span></span>
															</div>
														<?php endif; ?>
														<div class="wcps-icon-picker" <?php echo isset($showcase_data['addtocart_display_mode']) && 'text_only' === $showcase_data['addtocart_display_mode'] ? 'style="display:none;"' : ''; ?>>
															<label><?php esc_html_e('Select Icon:', 'product-display'); ?></label>
															<input type="text" name="proddisp_addtocart_icon" class="wcps-icon-input" placeholder="fa-shopping-cart" value="<?php echo isset($showcase_data['addtocart_icon']) ? esc_attr($showcase_data['addtocart_icon']) : 'fa-shopping-cart'; ?>" /> 
															<button type="button" class="button wcps-icon-select-btn"><?php esc_html_e('Select Icon', 'product-display'); ?></button>
														</div>
													</div>
												</div>
											</td>

											
										</tr>
										<tr>
											<th scope="row">
												<label for="proddisp_action_position"><?php esc_html_e('Button Position', 'product-display'); ?></label>
											</th>
											<td>
												<select id="proddisp_action_position" name="proddisp_action_position" class="regular-text">
													<option value="hover" <?php selected(isset($showcase_data['action_position']) ? $showcase_data['action_position'] : '', 'hover'); ?>>
														<?php esc_html_e('On Hover', 'product-display'); ?>
													</option>
													<!-- <option value="below" <?php selected(isset($showcase_data['action_position']) ? $showcase_data['action_position'] : '', 'below'); ?>>
													<?php esc_html_e('Below Product', 'product-display'); ?>
													</option>
													<option value="panel" <?php selected(isset($showcase_data['action_position']) ? $showcase_data['action_position'] : '', 'panel'); ?>>
														<?php esc_html_e('Side Panel', 'product-display'); ?>
													</option> -->
												</select>
											</td>
										</tr>
										<tr>
											<th scope="row">
												<label><?php esc_html_e('Additional Features', 'product-display'); ?></label>
											</th>
											<td>
												<!-- Additional Features -->
												<div class="wcps-toggle-wrapper">
													<label class="wcps-toggle-switch">
														<input type="checkbox" name="proddisp_enable_ajax" value="yes" <?php checked(isset($showcase_data['enable_ajax']) ? $showcase_data['enable_ajax'] : 'no', 'yes'); ?>>
														<span class="wcps-toggle-slider"></span>
													</label>
													<span class="wcps-toggle-label"><?php esc_html_e('Enable AJAX Loading', 'product-display'); ?></span>
												</div>
												<br>
												<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
													<div class="wcps-pro-locked">
												<?php endif; ?>
												<div class="wcps-toggle-wrapper">
													<label class="wcps-toggle-switch">
														<input type="checkbox" name="proddisp_enable_filters" value="yes" <?php echo ! PRODDISP_Loader::is_pro_active() ? 'disabled' : ''; ?> <?php checked(isset($showcase_data['enable_filters']) ? $showcase_data['enable_filters'] : 'no', 'yes'); ?>>
														<span class="wcps-toggle-slider"></span>
													</label>
													<span class="wcps-toggle-label"><?php esc_html_e('Enable Product Filters', 'product-display'); ?></span>
												</div>
												<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
													<span class="wcps-pro-icon" title="Pro"><svg style="width:16px;height:16px;vertical-align:middle;margin-left:5px;fill:#f1b600;" viewBox="0 0 24 24"><path d="M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/></svg></span>
													<span class="wcps-pro-tooltip"><?php esc_html_e('This option is available in the Pro version. ', 'product-display'); ?><span class="wcps-upgrade-pro-btn" tabindex="0"><?php esc_html_e('Upgrade to Pro', 'product-display'); ?></span></span>
													</div>
												<?php endif; ?>
												<br>
												<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
													<div class="wcps-pro-locked">
												<?php endif; ?>
												<div class="wcps-toggle-wrapper">
													<label class="wcps-toggle-switch">
														<input type="checkbox" name="proddisp_enable_pagination" value="yes" <?php echo ! PRODDISP_Loader::is_pro_active() ? 'disabled' : ''; ?> <?php checked(isset($showcase_data['enable_pagination']) ? $showcase_data['enable_pagination'] : 'no', 'yes'); ?>>
														<span class="wcps-toggle-slider"></span>
													</label>
													<span class="wcps-toggle-label"><?php esc_html_e('Enable Pagination', 'product-display'); ?></span>
												</div>
												<?php if ( ! PRODDISP_Loader::is_pro_active() ) : ?>
													<span class="wcps-pro-icon" title="Pro"><svg style="width:16px;height:16px;vertical-align:middle;margin-left:5px;fill:#f1b600;" viewBox="0 0 24 24"><path d="M12 17.27L18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"/></svg></span>
													<span class="wcps-pro-tooltip"><?php esc_html_e('This option is available in the Pro version. ', 'product-display'); ?><span class="wcps-upgrade-pro-btn" tabindex="0"><?php esc_html_e('Upgrade to Pro', 'product-display'); ?></span></span>
													</div>
												<?php endif; ?>
											</td>
										</tr>
									</table>
								</div>
							</div>
						</div>
						
						<div class="wcps-form-actions">
							<button type="submit" class="button button-primary wcps-save-showcase">
								<?php echo esc_html($is_edit ? __('Update Showcase', 'product-display') : __('Save Showcase', 'product-display')); ?>
							</button>
							<a href="<?php echo esc_url(admin_url('admin.php?page=product-display')); ?>" class="button wcps-cancel-button">
								<?php esc_html_e('Cancel', 'product-display'); ?>
							</a>
						</div>

					</form>
				</div>
				
				<!-- Right column - Preview -->
				<div class="wcps-preview-column">
					<div class="wcps-preview-container">
						<div class="preview-header">
							<div class="preview-header-left">
								<h2 class="wcps-preview-title"><?php esc_html_e('Live Preview', 'product-display'); ?></h2>
								<button type="button" class="button wcps-refresh-preview"><span class="dashicons dashicons-update"></span></button>
							</div>
							<div class="preview-header-right">
								<div class="wcps-form-actions">
									<button type="submit" class="button button-primary wcps-save-showcase">
										<?php echo esc_html($is_edit ? __('Update Showcase', 'product-display') : __('Save Showcase', 'product-display')); ?>
									</button>
									<a href="<?php echo esc_url(admin_url('admin.php?page=product-display')); ?>" class="button wcps-cancel-button">
										<?php esc_html_e('Cancel', 'product-display'); ?>
									</a>
								</div>
							</div>
						</div>
						<div id="wcps-showcase-preview" class="preview-device-desktop">
							<!-- Preview will load here  -->
						</div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Get style presets for the selected layout, mode and style
	 */
	private function get_default_values_from_json() {
		$json_file = plugin_dir_path(__FILE__) . 'style-presets-defaults.json';
		
		if (!file_exists($json_file)) {
			// Fallback to basic defaults if JSON file doesn't exist
			return array(
				'columns' => 4,
				'border_radius' => 4,
				'product_content_padding' => 15,
				'image_aspect_ratio' => '1:1',
				'title_size' => 16,
				'price_size' => 14
			);
		}
		
		$json_content = file_get_contents($json_file);
		$presets_data = json_decode($json_content, true);
		
		if (!$presets_data || !isset($presets_data['default'])) {
			// Fallback if JSON is invalid
			return array(
				'columns' => 4,
				'border_radius' => 4,
				'product_content_padding' => 15,
				'image_aspect_ratio' => '1:1',
				'title_size' => 16,
				'price_size' => 14
			);
		}
		
		return $presets_data['default'];
	}

	/**
	 * Get specific preset values from JSON for a given layout mode
	 *
	 * @param string $layout_mode The layout mode to get preset values for
	 * @return array Preset values for the layout mode, empty array if not found
	 */
	private function get_preset_values_from_json($layout_mode) {
		$json_file = plugin_dir_path(__FILE__) . 'style-presets-defaults.json';
		
		if (!file_exists($json_file)) {
			return array();
		}
		
		$json_content = file_get_contents($json_file);
		$presets_data = json_decode($json_content, true);
		
		if (!$presets_data || !isset($presets_data['presets']) || !isset($presets_data['presets'][$layout_mode])) {
			return array();
		}
		
		return $presets_data['presets'][$layout_mode];
	}

	/**
	 * Get the next sequential ID for showcases
	 *
	 * @return int Next available sequential ID
	 */
	private function get_next_showcase_id() {
		$showcases = get_option('proddisp_saved_showcases', array());

		if ( empty($showcases) ) {
			return 1; // Start with 1 if no showcases exist
		}

		// Extract existing numeric IDs
		$numeric_ids = array();
		foreach ( array_keys($showcases) as $key ) {
			if ( is_numeric($key) ) {
				$numeric_ids[] = (int) $key;
			}
		}

		if ( empty($numeric_ids) ) {
			return 1; // Start with 1 if no numeric IDs exist
		}

		// Return the next available ID
		return max($numeric_ids) + 1;
	}

	/**
	 * Ajax handler for saving shortcode
	 */
	public function ajax_save_shortcode() {

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array(
				'message' => __( 'You do not have permission to perform this action', 'product-display' ),
			) );
		}

		// Check nonce
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wcps-nonce' ) ) {
			wp_send_json_error([
				'message' => __( 'Security check failed', 'product-display' ),
			]);
		}


		// Get default values from JSON
		$defaults = $this->get_default_values_from_json();

		// Update Save 1
		$showcase_data = array(
			'name' => isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '',
			'layout' => isset($_POST['layout']) ? sanitize_text_field(wp_unslash($_POST['layout'])) : '',
			'proddisp_layout_mode' => isset($_POST['proddisp_layout_mode']) ? sanitize_text_field(wp_unslash($_POST['proddisp_layout_mode'])) : '',
			'product_source' => isset($_POST['product_source']) ? sanitize_text_field(wp_unslash($_POST['product_source'])) : '',
			
			'products' => isset($_POST['products']) ? array_map('intval', $_POST['products']) : array(),
			'category' => isset($_POST['category']) ? array_map('intval', $_POST['category']) : array(),

			'tag' => isset($_POST['tag']) ? array_map('intval', $_POST['tag']) : array(),
			'brand' => isset($_POST['brand']) ? array_map('intval', $_POST['brand']) : array(),
			'attribute' => isset($_POST['attribute']) ? sanitize_text_field(wp_unslash($_POST['attribute'])) : '',
			'attribute_terms' => isset($_POST['attribute_terms']) ? array_map('intval', $_POST['attribute_terms']) : array(),


			'limit' => isset($_POST['limit']) ? intval($_POST['limit']) : $defaults['limit'],
			'columns' => isset($_POST['columns']) ? intval($_POST['columns']) : $defaults['columns'],
			'orderby' => isset($_POST['orderby']) ? sanitize_text_field(wp_unslash($_POST['orderby'])) : $defaults['orderby'],
			'order' => isset($_POST['order']) ? sanitize_text_field(wp_unslash($_POST['order'])) : $defaults['order'],
			'image_size' => isset($_POST['image_size']) ? sanitize_text_field(wp_unslash($_POST['image_size'])) : $defaults['image_size'],
			
			'show_title' => isset($_POST['show_title']) ? sanitize_text_field(wp_unslash($_POST['show_title'])) : $defaults['show_title'],
			
			'show_price' => isset($_POST['show_price']) ? sanitize_text_field(wp_unslash($_POST['show_price'])) : $defaults['show_price'],
			
			'show_rating' => isset($_POST['show_rating']) ? sanitize_text_field(wp_unslash($_POST['show_rating'])) : $defaults['show_rating'],
			
			'show_description' => isset($_POST['show_description']) ? sanitize_text_field(wp_unslash($_POST['show_description'])) : $defaults['show_description'],


			'excerpt_length' => isset($_POST['excerpt_length']) ? intval($_POST['excerpt_length']) : $defaults['excerpt_length'],
			
			'autoplay' => isset($_POST['autoplay']) ? sanitize_text_field(wp_unslash($_POST['autoplay'])) : $defaults['autoplay'],
			'arrows' => isset($_POST['arrows']) ? sanitize_text_field(wp_unslash($_POST['arrows'])) : $defaults['arrows'],
			'dots' => isset($_POST['dots']) ? sanitize_text_field(wp_unslash($_POST['dots'])) : $defaults['dots'],
			
			'slide_speed' => isset($_POST['slide_speed']) ? intval($_POST['slide_speed']) : $defaults['slide_speed'],

			// New  
			'container_background' => isset($_POST['container_background']) ? sanitize_hex_color(wp_unslash($_POST['container_background'])) : $defaults['container_background'],
			'container_padding' => isset($_POST['container_padding']) ? sanitize_text_field(wp_unslash($_POST['container_padding'])) : $defaults['container_padding'],
			'container_margin' => isset($_POST['container_margin']) ? sanitize_text_field(wp_unslash($_POST['container_margin'])) : $defaults['container_margin'],

			'grid_gap' => isset($_POST['grid_gap']) ? sanitize_text_field(wp_unslash($_POST['grid_gap'])) : $defaults['grid_gap'],
			'grid_width' => isset($_POST['grid_width']) ? sanitize_text_field(wp_unslash($_POST['grid_width'])) : $defaults['grid_width'],
		
			'product_background' => isset($_POST['product_background']) ? sanitize_hex_color(wp_unslash($_POST['product_background'])) : $defaults['product_background'],
			'product_content_padding' => isset($_POST['product_content_padding']) ? sanitize_text_field(wp_unslash($_POST['product_content_padding'])) : $defaults['product_content_padding'],

			'product_image_width' => isset($_POST['product_image_width']) ? sanitize_text_field(wp_unslash($_POST['product_image_width'])) : $defaults['product_image_width'],
			'product_image_height' => isset($_POST['product_image_height']) ? sanitize_text_field(wp_unslash($_POST['product_image_height'])) : $defaults['product_image_height'],
			'product_badge_font_size' => isset($_POST['product_badge_font_size']) ? sanitize_text_field(wp_unslash($_POST['product_badge_font_size'])) : $defaults['product_badge_font_size'],
			'product_badge_font_weight' => isset($_POST['product_badge_font_weight']) ? sanitize_text_field(wp_unslash($_POST['product_badge_font_weight'])) : $defaults['product_badge_font_weight'],
			'product_badge_text_transform' => isset($_POST['product_badge_text_transform']) ? sanitize_text_field(wp_unslash($_POST['product_badge_text_transform'])) : $defaults['product_badge_text_transform'],
			'product_badge_border_radius' => isset($_POST['product_badge_border_radius']) ? sanitize_text_field(wp_unslash($_POST['product_badge_border_radius'])) : $defaults['product_badge_border_radius'],
			'product_badge_padding' => isset($_POST['product_badge_padding']) ? sanitize_text_field(wp_unslash($_POST['product_badge_padding'])) : $defaults['product_badge_padding'],
			'product_badge_background' => isset($_POST['product_badge_background']) ? sanitize_hex_color(wp_unslash($_POST['product_badge_background'])) : $defaults['product_badge_background'],
			'product_badge_font_color' => isset($_POST['product_badge_font_color']) ? sanitize_hex_color(wp_unslash($_POST['product_badge_font_color'])) : $defaults['product_badge_font_color'],
			'product_badge_text_align' => isset($_POST['product_badge_text_align']) ? sanitize_text_field(wp_unslash($_POST['product_badge_text_align'])) : $defaults['product_badge_text_align'],
			'product_badge_margin' => isset($_POST['product_badge_margin']) ? sanitize_text_field(wp_unslash($_POST['product_badge_margin'])) : $defaults['product_badge_margin'],

			

			'button_font_size' => isset($_POST['button_font_size']) ? sanitize_text_field(wp_unslash($_POST['button_font_size'])) : $defaults['button_font_size'],
	
			'button_padding' => isset($_POST['button_padding']) ? sanitize_text_field(wp_unslash($_POST['button_padding'])) : $defaults['button_padding'],
			'button_margin' => isset($_POST['button_margin']) ? sanitize_text_field(wp_unslash($_POST['button_margin'])) : $defaults['button_margin'],
			
			
			'product_title_hover_color' => isset($_POST['product_title_hover_color']) ? sanitize_hex_color(wp_unslash($_POST['product_title_hover_color'])) : $defaults['product_title_hover_color'],
			'title_weight' => isset($_POST['title_weight']) ? sanitize_text_field(wp_unslash($_POST['title_weight'])) : $defaults['title_weight'],
			'star_size' => isset($_POST['star_size']) ? sanitize_text_field(wp_unslash($_POST['star_size'])) : $defaults['star_size'],


			// Design Settings.
			'product_title' => isset($_POST['product_title']) ? sanitize_hex_color(wp_unslash($_POST['product_title'])) : $defaults['product_title'],
			'price_delete_color' => isset($_POST['price_delete_color']) ? sanitize_hex_color(wp_unslash($_POST['price_delete_color'])) : $defaults['price_delete_color'],
	
			'border_radius' => isset($_POST['border_radius']) ? intval($_POST['border_radius']) : $defaults['border_radius'],


			'description_color' => isset($_POST['description_color']) ? sanitize_hex_color(wp_unslash($_POST['description_color'])) : $defaults['description_color'],
			'price_color' => isset($_POST['price_color']) ? sanitize_hex_color(wp_unslash($_POST['price_color'])) : $defaults['price_color'],
			'star_color' => isset($_POST['star_color']) ? sanitize_hex_color(wp_unslash($_POST['star_color'])) : $defaults['star_color'],

			// Product Card Style.
			'border_style' => isset($_POST['border_style']) ? sanitize_text_field(wp_unslash($_POST['border_style'])) : $defaults['border_style'],
		
			// Image Settings.
			'image_aspect_ratio' => isset($_POST['image_aspect_ratio']) ? sanitize_text_field(wp_unslash($_POST['image_aspect_ratio'])) : $defaults['image_aspect_ratio'],
	
			'image_border_radius' => isset($_POST['image_border_radius']) ? intval($_POST['image_border_radius']) : $defaults['image_border_radius'],

			// Typography Settings.
			'title_size' => isset($_POST['proddisp_title_size']) ? intval($_POST['proddisp_title_size']) : (isset($_POST['title_size']) ? intval($_POST['title_size']) : $defaults['title_size']),

			'price_size' => isset($_POST['proddisp_price_size']) ? intval($_POST['proddisp_price_size']) : (isset($_POST['price_size']) ? intval($_POST['price_size']) : $defaults['price_size']),

			'price_weight' => isset($_POST['price_weight']) ? sanitize_text_field(wp_unslash($_POST['price_weight'])) : $defaults['price_weight'],
			'desc_size' => isset($_POST['desc_size']) ? intval($_POST['desc_size']) : $defaults['desc_size'],
			'text_align' => isset($_POST['text_align']) ? sanitize_text_field(wp_unslash($_POST['text_align'])) : $defaults['text_align'],

			// Button Settings.
			'button_border_radius' => isset($_POST['button_border_radius']) ? intval($_POST['button_border_radius']) : $defaults['button_border_radius'],
			'button_bg_color' => isset($_POST['button_bg_color']) ? sanitize_hex_color(wp_unslash($_POST['button_bg_color'])) : $defaults['button_bg_color'],
			'button_text_color' => isset($_POST['button_text_color']) ? sanitize_hex_color(wp_unslash($_POST['button_text_color'])) : $defaults['button_text_color'],
			'button_hover_bg' => isset($_POST['button_hover_bg']) ? sanitize_hex_color(wp_unslash($_POST['button_hover_bg'])) : $defaults['button_hover_bg'],
			'button_hover_text_color' => isset($_POST['button_hover_text_color']) ? sanitize_hex_color(wp_unslash($_POST['button_hover_text_color'])) : $defaults['button_hover_text_color'],
			'button_animation' => isset($_POST['button_animation']) ? sanitize_text_field(wp_unslash($_POST['button_animation'])) : $defaults['button_animation'],

		
			// Compare button settings.
			'show_compare' => ! empty($_POST['show_compare']) ? 'yes' : 'no',
			'compare_display_mode' => isset($_POST['compare_display_mode']) ? sanitize_text_field(wp_unslash($_POST['compare_display_mode'])) : $defaults['compare_display_mode'],
			'compare_icon' => isset($_POST['compare_icon']) ? sanitize_text_field(wp_unslash($_POST['compare_icon'])) : $defaults['compare_icon'],

			// Wishlist button settings.
			'show_wishlist' => ! empty($_POST['show_wishlist']) ? 'yes' : 'no',
			'wishlist_display_mode' => isset($_POST['wishlist_display_mode']) ? sanitize_text_field(wp_unslash($_POST['wishlist_display_mode'])) : $defaults['wishlist_display_mode'],
			'wishlist_icon' => isset($_POST['wishlist_icon']) ? sanitize_text_field(wp_unslash($_POST['wishlist_icon'])) : $defaults['wishlist_icon'],

			// Quickview button settings.
			'show_quickview' => ! empty($_POST['show_quickview']) ? 'yes' : 'no',
			'quickview_display_mode' => isset($_POST['quickview_display_mode']) ? sanitize_text_field(wp_unslash($_POST['quickview_display_mode'])) : $defaults['quickview_display_mode'],
			'quickview_icon' => isset($_POST['quickview_icon']) ? sanitize_text_field(wp_unslash($_POST['quickview_icon'])) : $defaults['quickview_icon'],

			// Add to cart button settings.
			'show_addtocart' => ! empty($_POST['show_addtocart']) ? 'yes' : 'no',
			'addtocart_display_mode' => isset($_POST['addtocart_display_mode']) ? sanitize_text_field(wp_unslash($_POST['addtocart_display_mode'])) : $defaults['addtocart_display_mode'],
			'addtocart_icon' => isset($_POST['addtocart_icon']) ? sanitize_text_field(wp_unslash($_POST['addtocart_icon'])) : $defaults['addtocart_icon'],

			'action_position' => isset($_POST['action_position']) ? sanitize_text_field(wp_unslash($_POST['action_position'])) : $defaults['action_position'],

			'enable_ajax' => isset($_POST['enable_ajax']) ? sanitize_text_field(wp_unslash($_POST['enable_ajax'])) : $defaults['enable_ajax'],

			'enable_filters' => isset($_POST['enable_filters']) ? sanitize_text_field(wp_unslash($_POST['enable_filters'])) : $defaults['enable_filters'],

			'enable_pagination' => isset($_POST['enable_pagination']) ? sanitize_text_field(wp_unslash($_POST['enable_pagination'])) : $defaults['enable_pagination'],

			'created' => time(),
		);

		// Get existing showcases
		$showcases = get_option('proddisp_saved_showcases', array());

		// Check if editing or creating new
		if ( isset($_POST['id']) && ! empty($_POST['id']) ) {
			$showcase_id = sanitize_text_field(wp_unslash($_POST['id']));
		} else {
			// Generate a new sequential ID
			$showcase_id = $this->get_next_showcase_id();
		}

		// error_log( 'Log: ' . print_r( $showcase_data, true ) );

		// Add or update
		$showcases[ $showcase_id ] = $showcase_data;

		// Save updated showcases
		update_option('proddisp_saved_showcases', $showcases);

		// Return success
		wp_send_json_success(array(
			'id' => $showcase_id,
			'message' => __('Showcase saved successfully', 'product-display'),
			'redirect' => admin_url('admin.php?page=product-display'),
		));
	}

	/**
	 * Get tags 
	 */
	public function proddisp_get_attribute_terms_callback() {
		// Verify nonce
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wcps-nonce' ) ) {
			wp_send_json_error([
				'message' => __( 'Security check failed', 'product-display' ),
			]);
		}
		
		$attribute = isset($_POST['attribute']) ? sanitize_text_field(wp_unslash($_POST['attribute'])) : '';
		
		if (empty($attribute)) {
			wp_send_json_error('No attribute specified');
		}
		
		$terms = get_terms(array(
			'taxonomy' => $attribute,
			'hide_empty' => false,
			'orderby' => 'name',
			'order' => 'ASC'
		));
		
		if (is_wp_error($terms)) {
			wp_send_json_error('Error retrieving terms');
		}
		
		$terms_data = array();
		foreach ($terms as $term) {
			$terms_data[] = array(
				'term_id' => $term->term_id,
				'name' => $term->name . ' (' . $term->count . ')',
				'count' => $term->count
			);
		}
		
		wp_send_json_success(array('terms' => $terms_data));
	}

	/**
	 * Ajax handler for deleting showcase
	 */
	public function ajax_delete_showcase() {
		// Check nonce
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wcps-nonce' ) ) {
			wp_send_json_error([
				'message' => __( 'Security check failed', 'product-display' ),
			]);
		}

		// Get showcase ID
		if ( ! isset($_POST['id']) || empty($_POST['id']) ) {
			wp_send_json_error(__('Invalid showcase ID', 'product-display'));
		}

		$showcase_id = isset($_POST['id']) ? sanitize_text_field(wp_unslash($_POST['id'])) : '';

		// Get existing showcases
		$showcases = get_option('proddisp_saved_showcases', array());

		// Check if showcase exists
		if ( ! isset($showcases[ $showcase_id ]) ) {
			wp_send_json_error(__('Showcase not found', 'product-display'));
		}

		// Remove showcase
		unset($showcases[ $showcase_id ]);

		// Update option
		update_option('proddisp_saved_showcases', $showcases);

		// Return success
		wp_send_json_success(array(
			'message' => __('Showcase deleted successfully', 'product-display'),
		));
	}

	/**
	 * Handle bulk deletion of showcases
	 */
	public function ajax_bulk_delete_showcases() {
		// Check nonce
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wcps-nonce' ) ) {
			wp_send_json_error([
				'message' => __( 'Security check failed', 'product-display' ),
			]);
		}

		// Get showcase IDs
		if ( ! isset($_POST['ids']) || ! is_array($_POST['ids']) || empty($_POST['ids']) ) {
			wp_send_json_error(__('No showcases selected', 'product-display'));
		}

		$showcase_ids = array_map('sanitize_text_field', wp_unslash($_POST['ids']));

		// Get existing showcases
		$showcases = get_option('proddisp_saved_showcases', array());
		$deleted_count = 0;

		// Remove selected showcases
		foreach ( $showcase_ids as $id ) {
			if ( isset($showcases[ $id ]) ) {
				unset($showcases[ $id ]);
				$deleted_count++;
			}
		}

		// Update option
		update_option('proddisp_saved_showcases', $showcases);

		// Return success
		wp_send_json_success(array(
			'message' => sprintf(
				_n('%s showcase deleted successfully', '%s showcases deleted successfully', $deleted_count, 'product-display'),
				number_format_i18n($deleted_count)
			),
		));
	}

	/**
	 * Ajax handler for getting shortcode preview
	 */
	
	public function ajax_get_shortcode_preview() {
		// Check nonce
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wcps-nonce' ) ) {
			wp_send_json_error([
				'message' => __( 'Security check failed', 'product-display' ),
			]);
		}

		// Get default values from JSON
		$defaults = $this->get_default_values_from_json();

		// Get the shortcode data - handle arrays properly
		$shortcode_data = isset($_POST['data']) ? wp_unslash($_POST['data']) : array();
		
		// Sanitize the data properly - handle arrays vs strings
		foreach ($shortcode_data as $key => $value) {
			if (is_array($value)) {
				$shortcode_data[$key] = array_map('sanitize_text_field', $value);
			} else {
				$shortcode_data[$key] = sanitize_text_field($value);
			}
		}

		// Convert form data to shortcode attributes format - similar to convert_saved_settings_to_atts
		$atts = array();

		// Basic layout settings
		$atts['layout'] = isset($shortcode_data['proddisp_layout']) ? $shortcode_data['proddisp_layout'] : 'grid';
		$atts['proddisp_layout_mode'] = isset($shortcode_data['proddisp_layout_mode']) ? $shortcode_data['proddisp_layout_mode'] : 'basic-grid';
		$atts['product_source'] = isset($shortcode_data['proddisp_product_source']) ? $shortcode_data['proddisp_product_source'] : 'manual';

		// Handle products - map from product_ids
		if ( isset($shortcode_data['product_ids']) && !empty($shortcode_data['product_ids']) ) {
			// If it's already a comma-separated string, keep it as is
			// If it's an array (from multi-select), convert to comma-separated
			if ( is_array($shortcode_data['product_ids']) ) {
				$atts['products'] = implode(',', array_map('intval', $shortcode_data['product_ids']));
			} else {
				$atts['products'] = $shortcode_data['product_ids'];
			}
		} else {
			$atts['products'] = '';
		}

		// Handle category - map from category_ids
		if ( isset($shortcode_data['category_ids']) && !empty($shortcode_data['category_ids']) ) {
			if ( is_array($shortcode_data['category_ids']) ) {
				$atts['category'] = implode(',', array_map('intval', $shortcode_data['category_ids']));
			} else {
				$atts['category'] = $shortcode_data['category_ids'];
			}
		} else {
			$atts['category'] = '';
		}

		// Handle tag - map from proddisp_tag
		if ( isset($shortcode_data['proddisp_tag']) && !empty($shortcode_data['proddisp_tag']) ) {
			if ( is_array($shortcode_data['proddisp_tag']) ) {
				$atts['tag'] = implode(',', array_map('intval', $shortcode_data['proddisp_tag']));
			} else {
				$atts['tag'] = $shortcode_data['proddisp_tag'];
			}
		} else {
			$atts['tag'] = '';
		}

		// Handle brand - map from categoryproddisp_brand_ids
		if ( isset($shortcode_data['categoryproddisp_brand_ids']) && !empty($shortcode_data['categoryproddisp_brand_ids']) ) {
			if ( is_array($shortcode_data['categoryproddisp_brand_ids']) ) {
				$atts['brand'] = implode(',', array_map('intval', $shortcode_data['categoryproddisp_brand_ids']));
			} else {
				$atts['brand'] = $shortcode_data['categoryproddisp_brand_ids'];
			}
		} else {
			$atts['brand'] = '';
		}

		// Handle attribute
		$atts['attribute'] = isset($shortcode_data['proddisp_attribute']) ? $shortcode_data['proddisp_attribute'] : '';
		
		// Handle attribute terms
		if ( isset($shortcode_data['attribute_terms']) && !empty($shortcode_data['attribute_terms']) ) {
			if ( is_array($shortcode_data['attribute_terms']) ) {
				$atts['attribute_terms'] = implode(',', array_map('intval', $shortcode_data['attribute_terms']));
			} else {
				$atts['attribute_terms'] = $shortcode_data['attribute_terms'];
			}
		} else {
			$atts['attribute_terms'] = '';
		}

		// Apply the same conflict resolution logic as convert_saved_settings_to_atts
		$product_source = $atts['product_source'];
		switch ( $product_source ) {
			case 'manual':
			case 'specific':
				if ( !empty($atts['products']) ) {
					$atts['category'] = '';
					$atts['tag'] = '';
					$atts['brand'] = '';
					$atts['attribute'] = '';
					$atts['attribute_terms'] = '';
				}
				break;
				
			case 'category':
				if ( !empty($atts['category']) ) {
					$atts['products'] = '';
					$atts['tag'] = '';
					$atts['brand'] = '';
					$atts['attribute'] = '';
					$atts['attribute_terms'] = '';
				}
				break;
				
			case 'tag':
				if ( !empty($atts['tag']) ) {
					$atts['products'] = '';
					$atts['category'] = '';
					$atts['brand'] = '';
					$atts['attribute'] = '';
					$atts['attribute_terms'] = '';
				}
				break;
				
			case 'brand':
				if ( !empty($atts['brand']) ) {
					$atts['products'] = '';
					$atts['category'] = '';
					$atts['tag'] = '';
					$atts['attribute'] = '';
					$atts['attribute_terms'] = '';
				}
				break;
				
			case 'attribute':
				if ( !empty($atts['attribute']) ) {
					$atts['products'] = '';
					$atts['category'] = '';
					$atts['tag'] = '';
					$atts['brand'] = '';
				}
				break;
		}


		$atts['limit'] = isset($shortcode_data['proddisp_limit']) ? intval($shortcode_data['proddisp_limit']) : $defaults['limit'];
		$atts['columns'] = isset($shortcode_data['proddisp_columns']) ? intval($shortcode_data['proddisp_columns']) : $defaults['columns'];
		$atts['orderby'] = isset($shortcode_data['proddisp_orderby']) ? $shortcode_data['proddisp_orderby'] : $defaults['orderby'];
		$atts['order'] = isset($shortcode_data['proddisp_order']) ? $shortcode_data['proddisp_order'] : $defaults['order'];

		// Action buttons
		$atts['compare_display_mode'] = isset($shortcode_data['proddisp_compare_display_mode']) ? $shortcode_data['proddisp_compare_display_mode'] : $defaults['compare_display_mode'];
		$atts['compare_icon'] = isset($shortcode_data['proddisp_compare_icon']) ? $shortcode_data['proddisp_compare_icon'] : $defaults['compare_icon'];
		$atts['wishlist_display_mode'] = isset($shortcode_data['proddisp_wishlist_display_mode']) ? $shortcode_data['proddisp_wishlist_display_mode'] : $defaults['wishlist_display_mode'];
		$atts['wishlist_icon'] = isset($shortcode_data['proddisp_wishlist_icon']) ? $shortcode_data['proddisp_wishlist_icon'] : $defaults['wishlist_icon'];
		$atts['quickview_display_mode'] = isset($shortcode_data['proddisp_quickview_display_mode']) ? $shortcode_data['proddisp_quickview_display_mode'] : $defaults['quickview_display_mode'];
		$atts['quickview_icon'] = isset($shortcode_data['proddisp_quickview_icon']) ? $shortcode_data['proddisp_quickview_icon'] : $defaults['quickview_icon'];
		$atts['addtocart_display_mode'] = isset($shortcode_data['proddisp_addtocart_display_mode']) ? $shortcode_data['proddisp_addtocart_display_mode'] : $defaults['addtocart_display_mode'];
		$atts['addtocart_icon'] = isset($shortcode_data['proddisp_addtocart_icon']) ? $shortcode_data['proddisp_addtocart_icon'] : $defaults['addtocart_icon'];

		$atts['price_delete_color'] = isset($shortcode_data['proddisp_delete_color']) ? $shortcode_data['proddisp_delete_color'] : $defaults['price_delete_color'];

		// Display settings
		$atts['show_title'] = isset($shortcode_data['proddisp_show_title']) ? $shortcode_data['proddisp_show_title'] : $defaults['show_title'];
		
		$atts['show_price'] = isset($shortcode_data['proddisp_show_price']) ? $shortcode_data['proddisp_show_price'] : $defaults['show_price'];
		
		$atts['show_rating'] = isset($shortcode_data['proddisp_show_rating']) ? $shortcode_data['proddisp_show_rating'] : $defaults['show_rating'];
		
		$atts['show_description'] = isset($shortcode_data['proddisp_show_description']) ? $shortcode_data['proddisp_show_description'] : $defaults['show_description'];
		
		$atts['excerpt_length'] = isset($shortcode_data['proddisp_excerpt_length']) ? $shortcode_data['proddisp_excerpt_length'] : $defaults['excerpt_length'];
		

		// Slider settings
		$atts['autoplay'] = isset($shortcode_data['proddisp_autoplay']) ? $shortcode_data['proddisp_autoplay'] : $defaults['autoplay'];
		
		$atts['arrows'] = isset($shortcode_data['proddisp_arrows']) ? $shortcode_data['proddisp_arrows'] : $defaults['arrows'];
		
		$atts['dots'] = isset($shortcode_data['proddisp_dots']) ? $shortcode_data['proddisp_dots'] : $defaults['dots'];
		
		$atts['slide_speed'] = isset($shortcode_data['proddisp_slide_speed']) ? intval($shortcode_data['proddisp_slide_speed']) : $defaults['slide_speed'];

		// Design settings
		$atts['product_title'] = isset($shortcode_data['proddisp_product_title']) ? $shortcode_data['proddisp_product_title'] : $defaults['product_title'];
		
		$atts['title_size'] = isset($shortcode_data['proddisp_title_size']) ? intval($shortcode_data['proddisp_title_size']) : $defaults['title_size'];

		$atts['price_size'] = isset($shortcode_data['proddisp_price_size']) ? intval($shortcode_data['proddisp_price_size']) : $defaults['price_size'];
		
		
		$atts['title_weight'] = isset($shortcode_data['proddisp_title_weight']) ? $shortcode_data['proddisp_title_weight'] : $defaults['title_weight'];
		
		$atts['description_color'] = isset($shortcode_data['proddisp_description_color']) ? $shortcode_data['proddisp_description_color'] : $defaults['description_color'];
		
		$atts['desc_size'] = isset($shortcode_data['proddisp_desc_size']) ? intval($shortcode_data['proddisp_desc_size']) : $defaults['desc_size'];
		
		$atts['text_align'] = isset($shortcode_data['proddisp_text_align']) ? $shortcode_data['proddisp_text_align'] : $defaults['text_align'];
		
		$atts['price_color'] = isset($shortcode_data['proddisp_price_color']) ? $shortcode_data['proddisp_price_color'] : $defaults['price_color'];
		
		
		$atts['price_weight'] = isset($shortcode_data['proddisp_price_weight']) ? $shortcode_data['proddisp_price_weight'] : $defaults['price_weight'];
		
		$atts['star_color'] = isset($shortcode_data['proddisp_star_color']) ? $shortcode_data['proddisp_star_color'] : $defaults['star_color'];

		// Card style settings
		
		$atts['border_radius'] = isset($shortcode_data['proddisp_border_radius']) ? intval($shortcode_data['proddisp_border_radius']) : $defaults['border_radius'];
		
		$atts['product_content_padding'] = isset($shortcode_data['proddisp_product_content_padding']) ? intval($shortcode_data['proddisp_product_content_padding']) : $defaults['product_content_padding'];
		
		$atts['border_style'] = isset($shortcode_data['proddisp_border_style']) ? $shortcode_data['proddisp_border_style'] : $defaults['border_style'];
		
		// Image settings
		$atts['image_aspect_ratio'] = isset($shortcode_data['proddisp_image_aspect_ratio']) ? $shortcode_data['proddisp_image_aspect_ratio'] : $defaults['image_aspect_ratio'];
		
		
		
		$atts['image_border_radius'] = isset($shortcode_data['proddisp_image_border_radius']) ? intval($shortcode_data['proddisp_image_border_radius']) : $defaults['image_border_radius'];

		// Button settings

		$atts['button_border_radius'] = isset($shortcode_data['proddisp_button_border_radius']) ? intval($shortcode_data['proddisp_button_border_radius']) : $defaults['button_border_radius'];
		
		$atts['button_bg_color'] = isset($shortcode_data['proddisp_button_bg_color']) ? $shortcode_data['proddisp_button_bg_color'] : $defaults['button_bg_color'];
		
		$atts['button_text_color'] = isset($shortcode_data['proddisp_button_text_color']) ? $shortcode_data['proddisp_button_text_color'] : $defaults['button_text_color'];
		
		$atts['button_hover_bg'] = isset($shortcode_data['proddisp_button_hover_bg']) ? $shortcode_data['proddisp_button_hover_bg'] : $defaults['button_hover_bg'];
		
		$atts['button_hover_text_color'] = isset($shortcode_data['proddisp_button_hover_text_color']) ? $shortcode_data['proddisp_button_hover_text_color'] : $defaults['button_hover_text_color'];
		

		// Feature settings
		$atts['show_compare'] = isset($shortcode_data['proddisp_show_compare']) ? $shortcode_data['proddisp_show_compare'] : $defaults['show_compare'];
		
		$atts['show_wishlist'] = isset($shortcode_data['proddisp_show_wishlist']) ? $shortcode_data['proddisp_show_wishlist'] : $defaults['show_wishlist'];
		
		$atts['show_quickview'] = isset($shortcode_data['proddisp_show_quickview']) ? $shortcode_data['proddisp_show_quickview'] : $defaults['show_quickview'];
		
		$atts['show_addtocart'] = isset($shortcode_data['proddisp_show_addtocart']) ? $shortcode_data['proddisp_show_addtocart'] : $defaults['show_addtocart'];
		
		$atts['action_position'] = isset($shortcode_data['proddisp_action_position']) ? $shortcode_data['proddisp_action_position'] : $defaults['action_position'];

		// Additional features
		$atts['enable_ajax'] = isset($shortcode_data['proddisp_enable_ajax']) ? $shortcode_data['proddisp_enable_ajax'] : $defaults['enable_ajax'];
		
		$atts['enable_filters'] = isset($shortcode_data['proddisp_enable_filters']) ? $shortcode_data['proddisp_enable_filters'] : $defaults['enable_filters'];
		
		$atts['enable_pagination'] = isset($shortcode_data['proddisp_enable_pagination']) ? $shortcode_data['proddisp_enable_pagination'] : $defaults['enable_pagination'];

		// Add missing image_size attribute that's expected by render_shortcode
		$atts['image_size'] = isset($shortcode_data['proddisp_image_size']) ? $shortcode_data['proddisp_image_size'] : $defaults['image_size'];

		$atts['id'] = isset($shortcode_data['id']) ? $shortcode_data['id'] : '';
		
		// Get shortcode instance
		$shortcode = PRODDISP_Shortcode::get_instance();

		// Generate preview HTML using the shortcode render method
		$preview_html = $shortcode->render_shortcode($atts);

		// Return preview HTML
		wp_send_json_success(array(
			'html' => $preview_html,
		));
	}

	// Add this property to the class
	private $layout_styles = array(
		// Layout add 03
		'grid' => array(
			'basic-grid' => 'Basic Elegance Grid',
			'basic-grid-2' => 'Basic Pure Grid',
			'basic-grid-3' => 'Basic Minimalist Grid',
		),
		'cta' => array(
			'cta-layout' => 'Call to Action (CTA) 1',
			'cta-layout-2' => 'Call to Action (CTA) 2',
			'cta-layout-3' => 'Call to Action (CTA) 3',
		),
		'list' => array(
			'list-layout' => 'Product List Simple',
			'list-layout-2' => 'Product List Modern Card',
			'list-layout-3' => 'Product List Minimalist',
		),
		'card_grid' => array(
			'card-grid' => 'Elevate Card Gallery',
			'card-grid-2' => 'Elevate Grid',
			'card-grid-3' => 'Elevate Card Matrix',
		),
		'flip' => array(
			'flip-layout' => 'Square Flip Box',
			'flip-layout-2' => 'Vertical Flip Box',
			'flip-layout-3' => 'Diagonal Flip Box',
			'flip-layout-4' => 'Book Page Flip',
			'flip-layout-5' => 'Morphing blob flip',
		),
		'masonry_grid' => array(
			'masonry-grid' => 'Urban Masonry',
			'masonry-grid-2' => 'Cascade Masonry',
			'masonry-grid-3' => 'Magazine Masonry',
		),
		'gallery' => array(
			'gallery' => 'Basic Gallery',
			'gallery-2' => 'Prism Gallery',
			'gallery-3' => 'Spectrum Gallery',
		),
		'showcase' => array(
			'showcase' => 'Spotlight Showcase',
			'showcase-2' => 'Luxe Showcase',
			'showcase-3' => 'Infinity Showcase',
		),
		'slider' => array(
			'slider' => 'Sleek Carousel Slider',
			'slider-2' => 'Glide Slider',
			'slider-3' => 'Velocity Slider',
		),
		'table' => array(
			'table' => 'Matrix Table',
			'table-2' => 'Quantum Table',
			'table-3' => 'Feature Table',
		),
		'category_tabs' => array(
			'category_tabs' => 'Tabbed Discovery',
			'category_tabs_2' => 'Nova Tabs',
			'category_tabs_3' => 'Stellar Tabs',
		),
	);


	
	/**
	 * Get appropriate icon for layout type
	 */
	// Layout add 06
	private function get_layout_icon($layout_type) {
		$icon_map = array(
			'grid' => 'dashicons-grid-view',
			'cta' => 'dashicons-megaphone',
			'list' => 'dashicons-list-view',
			'card_grid' => 'dashicons-screenoptions',
			'flip' => 'dashicons-screenoptions',
			'masonry_grid' => 'dashicons-excerpt-view',
			'gallery' => 'dashicons-format-gallery',
			'showcase' => 'dashicons-star-filled',
			'slider' => 'dashicons-slides',
			'table' => 'dashicons-editor-table',
			'category_tabs' => 'dashicons-index-card',
		);
		
		return isset($icon_map[$layout_type]) ? $icon_map[$layout_type] : 'dashicons-layout';
	}

	/**
	 * Get appropriate icon for layout mode
	 */
	private function get_mode_icon($layout_type, $mode_key) {
		$mode_icon_map = array(
			// Layout add 04
			'grid' => array(
				'basic-grid' => 'dashicons-grid-view',
				'basic-grid-2' => 'dashicons-grid-view',
				'basic-grid-3' => 'dashicons-grid-view',
			),
			'cta' => array(
				'cta-layout' => 'dashicons-megaphone',
				'cta-layout-2' => 'dashicons-megaphone',
				'cta-layout-3' => 'dashicons-megaphone',
			),
			'list' => array(
				'list-layout' => 'dashicons-list-view',
				'list-layout-2' => 'dashicons-list-view',
				'list-layout-3' => 'dashicons-list-view',
			),
			'card_grid' => array(
				'card-grid' => 'dashicons-screenoptions',
				'card-grid-2' => 'dashicons-screenoptions',
				'card-grid-3' => 'dashicons-screenoptions',
			),
			'flip' => array(
				'flip-layout' => 'dashicons-screenoptions',
				'flip-layout-2' => 'dashicons-screenoptions',
				'flip-layout-3' => 'dashicons-screenoptions',
				'flip-layout-4' => 'dashicons-screenoptions',
				'flip-layout-5' => 'dashicons-screenoptions',
			),
			'masonry_grid' => array(
				'masonry-grid' => 'dashicons-excerpt-view',
				'masonry-grid-2' => 'dashicons-excerpt-view',
				'masonry-grid-3' => 'dashicons-excerpt-view',
			),
			'gallery' => array(
				'gallery' => 'dashicons-format-gallery',
				'gallery-2' => 'dashicons-format-gallery',
				'gallery-3' => 'dashicons-format-gallery',
				'polaroid-style' => 'dashicons-camera',
				'lightbox-gallery' => 'dashicons-lightbulb',
			),
			'showcase' => array(
				'showcase' => 'dashicons-star-filled',
				'showcase-2' => 'dashicons-star-filled',
				'showcase-3' => 'dashicons-star-filled',
				'highlight-showcase' => 'dashicons-visibility',
			),
			'slider' => array(
				'slider' => 'dashicons-slides',
				'slider-2' => 'dashicons-slides',
				'slider-3' => 'dashicons-slides',
				'carousel-slider' => 'dashicons-controls-forward',
				'fade-slider' => 'dashicons-image-flip-horizontal',
				'vertical-slider' => 'dashicons-sort',
			),
			'table' => array(
				'table' => 'dashicons-editor-table',
				'table-2' => 'dashicons-editor-table',
				'table-3' => 'dashicons-editor-table',
				'comparison-table' => 'dashicons-chart-bar',
			),
			'category_tabs' => array(
				'category_tabs' => 'dashicons-menu-alt',
				'category_tabs_2' => 'dashicons-menu-alt',
				'category_tabs_3' => 'dashicons-menu-alt',
				'vertical-tabs' => 'dashicons-editor-justify',
			),
		);
		
		if (isset($mode_icon_map[$layout_type][$mode_key])) {
			return $mode_icon_map[$layout_type][$mode_key];
		}
		
		return 'dashicons-layout';
	}

	/**
	 * Get layout description for better UX
	 */
	private function get_layout_description($layout_type) {
		$descriptions = array(
			'grid' => __('Display products in organized basic grid layouts', 'product-display'),
			'cta' => __('Drive conversions with a bold call-to-action layout', 'product-display'),
			'list' => __('Display products in a clean, organized list format', 'product-display'),
			'card_grid' => __('Display products as cards with detailed information', 'product-display'),
			'flip' => __('Engaging flip box layouts for product details', 'product-display'),
			'masonry_grid' => __('Pinterest-style dynamic masonry grid layouts', 'product-display'),
			'gallery' => __('Showcase products in beautiful gallery formats', 'product-display'),
			'showcase' => __('Highlight featured products prominently', 'product-display'),
			'slider' => __('Present products in interactive sliding displays', 'product-display'),
			'table' => __('Compare products in structured table format', 'product-display'),
			'category_tabs' => __('Organize products by categories with tabs', 'product-display'),
			
		);
		
		return isset($descriptions[$layout_type]) ? $descriptions[$layout_type] : '';
	}
	
	/**
	 * Get mode description for better UX
	 */
	private function get_mode_description($layout_type, $mode_key) {
		$mode_descriptions = array(
			// Layout add 05
			'grid' => array(
				'basic-grid' => __('Simple, clean grid layout - Style 1', 'product-display'),
				'basic-grid-2' => __('Simple, clean grid layout - Style 2', 'product-display'),
				'basic-grid-3' => __('Simple, clean grid layout - Style 3', 'product-display'),
			),
			'cta' => array(
				'cta-layout' => __('Showcase products with details, and a prominent call-to-action button', 'product-display'),
				'cta-layout-2' => __('Showcase products with a large image call-to-action button - Style 2', 'product-display'),
				'cta-layout-3' => __('Showcase products with call-to-action button - Style 3', 'product-display'),
			),
			'list' => array(
				'list-layout' => __('Simple product list with details - Style 1', '	product-display'),
				'list-layout-2' => __('Modern product list with card style - Style 2', 'product-display'),
				'list-layout-3' => __('Minimalist product list with clean design - Style 3', 'product-display'),
			),	
			'card_grid' => array(
				'card-grid' => __('Products displayed as cards with details - Style 1', 'product-display'),
				'card-grid-2' => __('Products displayed as cards with details - Style 2', 'product-display'),
				'card-grid-3' => __('Products displayed as cards with details - Style 3', 'product-display'),
			),
			'flip' => array(
				'flip-layout' => __('Square flip box with product details - Style 1', 'product-display'),
				'flip-layout-2' => __('Vertical flip box with product details - Style 2', 'product-display'),
				'flip-layout-3' => __('Diagonal flip box with product details - Style 3', 'product-display'),
				'flip-layout-4' => __('Book page flip style display', 'product-display'),
				'flip-layout-5' => __('Morphing blob flip style display', 'product-display'),
			),
			'masonry_grid' => array(
				'masonry-grid' => __('Pinterest-style dynamic grid layout - Style 1', 'product-display'),
				'masonry-grid-2' => __('Pinterest-style dynamic grid layout - Style 2', 'product-display'),
				'masonry-grid-3' => __('Pinterest-style dynamic grid layout - Style 3', 'product-display'),
			),
			'gallery' => array(
				'gallery' => __('Traditional gallery with thumbnails - Style 1', 'product-display'),
				'gallery-2' => __('Traditional gallery with thumbnails - Style 2', 'product-display'),
				'gallery-3' => __('Traditional gallery with thumbnails - Style 3', 'product-display'),
				'polaroid-style' => __('Vintage polaroid photo style display', 'product-display'),
				'lightbox-gallery' => __('Gallery with popup lightbox view', 'product-display'),
			),
			'showcase' => array(
				'showcase' => __('Highlight your best products - Style 1', 'product-display'),
				'showcase-2' => __('Highlight your best products - Style 2', 'product-display'),
				'showcase-3' => __('Highlight your best products - Style 3', 'product-display'),
				'highlight-showcase' => __('Emphasize special offers and deals', 'product-display'),
			),
			'slider' => array(
				'slider' => __('Simple horizontal sliding display - Style 1', 'product-display'),
				'slider-2' => __('Simple horizontal sliding display - Style 2', 'product-display'),
				'slider-3' => __('Simple horizontal sliding display - Style 3', 'product-display'),
				'carousel-slider' => __('Circular carousel with navigation', 'product-display'),
				'fade-slider' => __('Smooth fade transition between products', 'product-display'),
				'vertical-slider' => __('Vertical sliding display', 'product-display'),
			),
			'table' => array(
				'table' => __('Simple table with product details - Style 1', 'product-display'),
				'table-2' => __('Simple table with product details - Style 2', 'product-display'),
				'table-3' => __('Simple table with product details - Style 3', 'product-display'),
				'comparison-table' => __('Compare features and specifications', 'product-display'),
			),
			'category_tabs' => array(
				'category_tabs' => __('Horizontal category navigation - Style 1', 'product-display'),
				'category_tabs_2' => __('Horizontal category navigation - Style 2', 'product-display'),
				'category_tabs_3' => __('Horizontal category navigation - Style 3', 'product-display'),
				'vertical-tabs' => __('Vertical sidebar category navigation', 'product-display'),
			),
			
		);
		
		if (isset($mode_descriptions[$layout_type][$mode_key])) {
			return $mode_descriptions[$layout_type][$mode_key];
		}
		
		return '';
	}


	/**
	 * Handle showcase creation form submission
	 */
	public function handle_create_showcase() {
		if (!current_user_can('manage_options')) {
			wp_die(__('You do not have sufficient permissions to access this page.'));
		}

		if (!isset($_POST['proddisp_nonce']) || !wp_verify_nonce($_POST['proddisp_nonce'], 'proddisp_create_showcase')) {
			wp_die(__('Security check failed. Please try again.'));
		}

		$layout = isset($_POST['layout']) ? sanitize_text_field($_POST['layout']) : '';
		$mode = isset($_POST['mode']) ? sanitize_text_field($_POST['mode']) : '';
		$style = isset($_POST['style']) ? sanitize_text_field($_POST['style']) : '';
		$name = isset($_POST['proddisp_name']) ? sanitize_text_field($_POST['proddisp_name']) : '';

		if (empty($layout) || empty($mode) || empty($style) || empty($name)) {
			wp_die(__('Required fields are missing.'));
		}

		// Get the next sequential ID
		$showcase_id = $this->get_next_showcase_id();
		
		// Get existing showcases
		$showcases = get_option('proddisp_saved_showcases', array());

		$defaults = $this->get_default_values_from_json();
		
		// Get specific preset values for the layout mode
		$preset_values = $this->get_preset_values_from_json($style);

		// Merge defaults with preset values (preset values take priority)
		$final_values = array_merge($defaults, $preset_values);

		// Build attributes for preview 
		$showcase_data = array(

			'name' => $name,
			'layout' => $layout,
			'proddisp_layout_mode' => $mode,
			'style' => $style,
			'created' => time(),
			'product_source' => 'specific',

			'show_addtocart' => $final_values['show_addtocart'],
			'show_compare' => $final_values['show_compare'],
			'show_quickview' => $final_values['show_quickview'],
			'show_wishlist' => $final_values['show_wishlist'],
			'addtocart_display_mode' => $final_values['addtocart_display_mode'],
			'compare_display_mode' => $final_values['compare_display_mode'],
			'quickview_display_mode' => $final_values['quickview_display_mode'],
			'wishlist_display_mode' => $final_values['wishlist_display_mode'],
			'action_position' => $final_values['action_position'],
			'columns' => $final_values['columns'],
			'limit' => $final_values['limit'],
			'orderby' => $final_values['orderby'],
			'order' => $final_values['order'],
			'image_size' => $final_values['image_size'],
			'show_title' => $final_values['show_title'],
			'show_price' => $final_values['show_price'],
			'show_rating' => $final_values['show_rating'],
			'show_description' => $final_values['show_description'],
			'excerpt_length' => $final_values['excerpt_length'],
			'autoplay' => $final_values['autoplay'],
			'arrows' => $final_values['arrows'],
			'dots' => $final_values['dots'],
			'slide_speed' => $final_values['slide_speed'],
			'container_background' => $final_values['container_background'],
			'container_padding' => $final_values['container_padding'],
			'container_margin' => $final_values['container_margin'],
			'grid_gap' => $final_values['grid_gap'],

			'product_flex' => $final_values['product_flex'],
			'product_background' => $final_values['product_background'],
			'product_content_padding' => $final_values['product_content_padding'],
			'product_image_width' => $final_values['product_image_width'],
			'product_image_height' => $final_values['product_image_height'],
			'product_badge_font_size' => $final_values['product_badge_font_size'],
			'product_badge_font_weight' => $final_values['product_badge_font_weight'],
			'product_badge_text_transform' => $final_values['product_badge_text_transform'],
			'product_badge_border_radius' => $final_values['product_badge_border_radius'],
			'product_badge_padding' => $final_values['product_badge_padding'],
			'product_badge_background' => $final_values['product_badge_background'],
			'product_badge_font_color' => $final_values['product_badge_font_color'],
			'product_badge_text_align' => $final_values['product_badge_text_align'],
			'product_badge_margin' => $final_values['product_badge_margin'],
			
			'button_font_size' => $final_values['button_font_size'],
			'button_padding' => $final_values['button_padding'],
			'button_margin' => $final_values['button_margin'],
		
			
			'product_title_hover_color' => $final_values['product_title_hover_color'],
			'title_weight' => $final_values['title_weight'],
			'star_size' => $final_values['star_size'],
			'product_title' => $final_values['product_title'],
			'price_delete_color' => $final_values['price_delete_color'],
			'border_radius' => $final_values['border_radius'],
			'description_color' => $final_values['description_color'],
			'price_color' => $final_values['price_color'],
			'star_color' => $final_values['star_color'],
			'border_style' => $final_values['border_style'],
			'image_aspect_ratio' => $final_values['image_aspect_ratio'],
		
			'image_border_radius' => $final_values['image_border_radius'],
			'price_weight' => $final_values['price_weight'],
			'desc_size' => $final_values['desc_size'],
			'text_align' => $final_values['text_align'],
			'button_border_radius' => $final_values['button_border_radius'],
			'button_bg_color' => $final_values['button_bg_color'],
			'button_text_color' => $final_values['button_text_color'],
			'button_hover_bg' => $final_values['button_hover_bg'],
			'button_hover_text_color' => $final_values['button_hover_text_color'],
		
			'compare_icon' => $final_values['compare_icon'],
			'wishlist_icon' => $final_values['wishlist_icon'],
			'quickview_icon' => $final_values['quickview_icon'],
			'addtocart_icon' => $final_values['addtocart_icon'],
			'enable_ajax' => $final_values['enable_ajax'],
			'enable_filters' => $final_values['enable_filters'],
			'enable_pagination' => $final_values['enable_pagination'],
		);
		
		
		// Save the showcase with sequential ID
		$showcases[$showcase_id] = $showcase_data;
		update_option('proddisp_saved_showcases', $showcases);
		
		// Create the edit URL with nonce
		$edit_url = add_query_arg(
			array(
				'page' => 'product-display-create',
				'edit' => $showcase_id,
				'nonce' => wp_create_nonce('proddisp_edit_showcase_' . $showcase_id)
			),
			admin_url('admin.php')
		);

		// Redirect to edit page
		wp_safe_redirect($edit_url);
		exit;
	}

	/**
	 * Render the Get Started page
	 */
	public function render_get_started_page() {
		if (!current_user_can('manage_options')) {
			wp_die(__('You do not have sufficient permissions to access this page.', 'product-display'));
		}
		
		// Get showcase count
		$showcases = get_option('proddisp_saved_showcases', array());
		$total_showcases = count($showcases);
		?>
		<div class="wrap wcps-admin-get-started">
			
			<!-- Welcome Section -->
			<div class="wcps-welcome-section">
				<div class="welcome-icon">🎉</div>
				<h2 class="welcome-title"><?php esc_html_e('Welcome to Product Display!', 'product-display'); ?></h2>
				<p class="welcome-description">
					<?php esc_html_e('Transform your WordPress site with stunning product showcases. Create beautiful, responsive product displays that convert visitors into customers.', 'product-display'); ?>
				</p>
				
				<!-- Video Player Section -->
				<div class="welcome-video-container">
					<div class="video-wrapper">
						<iframe 
							src="https://www.youtube.com/embed/M4T0jubp9h8?si=lYxg89ZMe0Fr-A9t" 
							title="Product Display Tutorial" 
							frameborder="0" 
							allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" 
							allowfullscreen>
						</iframe>
					</div>
					<div class="video-overlay">
						<div class="play-button">
							<span class="play-icon">▶</span>
						</div>
					</div>
				</div>
				
				<div class="welcome-actions">
					<a href="<?php echo esc_url(admin_url('admin.php?page=product-display-create')); ?>" class="button button-primary welcome-btn-primary">
						<span class="btn-icon">🚀</span>
						<?php esc_html_e('Create Your First Showcase', 'product-display'); ?>
					</a>
					<a href="<?php echo esc_url(admin_url('admin.php?page=product-display')); ?>" class="button welcome-btn-secondary">
						<span class="btn-icon">📋</span>
						<?php esc_html_e('View All Showcases', 'product-display'); ?>
					</a>
				</div>
			</div>

			<!-- Quick Stats -->
			<div class="wcps-stats-grid">
				<div class="stat-card">
					<div class="stat-icon">📊</div>
					<div class="stat-number"><?php echo esc_html($total_showcases); ?></div>
					<div class="stat-label"><?php esc_html_e('Total Showcases', 'product-display'); ?></div>
				</div>
				<div class="stat-card">
					<div class="stat-icon stat-icon-success">🎨</div>
					<div class="stat-number"><?php esc_html_e('8+', 'product-display'); ?></div>
					<div class="stat-label"><?php esc_html_e('Layout Types', 'product-display'); ?></div>
				</div>
				<div class="stat-card">
					<div class="stat-icon stat-icon-warning">⚡</div>
					<div class="stat-number"><?php esc_html_e('100%', 'product-display'); ?></div>
					<div class="stat-label"><?php esc_html_e('Responsive', 'product-display'); ?></div>
				</div>
				<div class="stat-card">
					<div class="stat-icon stat-icon-danger">🛡️</div>
					<div class="stat-number"><?php esc_html_e('24/7', 'product-display'); ?></div>
					<div class="stat-label"><?php esc_html_e('Support', 'product-display'); ?></div>
				</div>
			</div>

			<!-- FAQ Section -->
			<div class="wcps-faq-section">
				<h2 class="section-title">
					<span class="title-icon">❓</span>
					<?php esc_html_e('Frequently Asked Questions', 'product-display'); ?>
				</h2>
				
				<div class="faq-container">
					<div class="faq-item">
						<button class="faq-toggle" type="button">
							<span><?php esc_html_e('How do I create my first product showcase?', 'product-display'); ?></span>
							<span class="faq-icon">+</span>
						</button>
						<div class="faq-content">
							<p><?php esc_html_e('Creating a showcase is easy! Click "Create Showcase" in the menu, choose your preferred layout (Grid, Slider, Masonry, etc.), select a style, and customize your settings. You can preview your showcase in real-time and save it when you\'re satisfied.', 'product-display'); ?></p>
						</div>
					</div>

					<div class="faq-item">
						<button class="faq-toggle" type="button">
							<span><?php esc_html_e('What layouts are available?', 'product-display'); ?></span>
							<span class="faq-icon">+</span>
						</button>
						<div class="faq-content">
							<p><?php esc_html_e('We offer 8+ different layout types including Grid, Slider, Masonry, List, Table, Gallery, Flip, and Category Tabs. Each layout has multiple style variations to match your website\'s design perfectly.', 'product-display'); ?></p>
						</div>
					</div>

					<div class="faq-item">
						<button class="faq-toggle" type="button">
							<span><?php esc_html_e('How do I add the showcase to my pages?', 'product-display'); ?></span>
							<span class="faq-icon">+</span>
						</button>
						<div class="faq-content">
							<p><?php esc_html_e('After creating your showcase, you\'ll get a shortcode. Simply copy this shortcode and paste it into any page, post, or widget where you want to display your products. The shortcode will automatically render your beautiful showcase.', 'product-display'); ?></p>
						</div>
					</div>

					<div class="faq-item">
						<button class="faq-toggle" type="button">
							<span><?php esc_html_e('Can I customize the appearance?', 'product-display'); ?></span>
							<span class="faq-icon">+</span>
						</button>
						<div class="faq-content">
							<p><?php esc_html_e('Absolutely! You can customize colors, fonts, spacing, animations, hover effects, and much more. Our intuitive interface allows you to see changes in real-time as you adjust settings.', 'product-display'); ?></p>
						</div>
					</div>

					<div class="faq-item">
						<button class="faq-toggle" type="button">
							<span><?php esc_html_e('Is it mobile responsive?', 'product-display'); ?></span>
							<span class="faq-icon">+</span>
						</button>
						<div class="faq-content">
							<p><?php esc_html_e('Yes! All our showcases are fully responsive and will look great on desktop, tablet, and mobile devices. The layout automatically adjusts to provide the best user experience across all screen sizes.', 'product-display'); ?></p>
						</div>
					</div>

					<div class="faq-item">
						<button class="faq-toggle" type="button">
							<span><?php esc_html_e('How do I use the Wishlist feature?', 'product-display'); ?></span>
							<span class="faq-icon">+</span>
						</button>
						<div class="faq-content">
							<div class="wishlist-info">
								<p><strong><?php esc_html_e('Wishlist functionality works in two ways:', 'product-display'); ?></strong></p>
								
								<h4><?php esc_html_e('1. Wishlist Buttons in Showcases', 'product-display'); ?></h4>
								<p><?php esc_html_e('When creating a showcase, enable the "Show Wishlist Button" option. Users can click the heart icon to add/remove products from their wishlist. The wishlist data is stored per user (logged-in users) or in cookies (guests).', 'product-display'); ?></p>
								
								<h4><?php esc_html_e('2. Dedicated Wishlist Page', 'product-display'); ?></h4>
								<p><?php esc_html_e('Create a new page and add this shortcode to display all wishlist items:', 'product-display'); ?></p>
								<div class="code-block">
									<code><?php esc_html_e('[product_wishlist title="My Wishlist"]', 'product-display'); ?></code>
								</div>
								
								<h4><?php esc_html_e('Shortcode Options:', 'product-display'); ?></h4>
								<ul class="feature-list">
									<li><code>title</code> - <?php esc_html_e('Custom title for the wishlist page (default: "My Wishlist")', 'product-display'); ?></li>
								</ul>
								
								<h4><?php esc_html_e('Features:', 'product-display'); ?></h4>
								<ul class="feature-list">
									<li>✅ <?php esc_html_e('Add/remove products with one click', 'product-display'); ?></li>
									<li>✅ <?php esc_html_e('View all wishlist items on dedicated page', 'product-display'); ?></li>
									<li>✅ <?php esc_html_e('Add wishlist items directly to cart', 'product-display'); ?></li>
									<li>✅ <?php esc_html_e('Persistent storage (user accounts or cookies)', 'product-display'); ?></li>
									<li>✅ <?php esc_html_e('Stock status indicators', 'product-display'); ?></li>
									<li>✅ <?php esc_html_e('Responsive design', 'product-display'); ?></li>
								</ul>
							</div>
						</div>
					</div>
				</div>
			</div>

			<!-- Support & Policy Cards -->
			<div class="wcps-cards-grid">
				<!-- Premium Support Card -->
				<div class="support-card card-success">
					<div class="card-icon">🎯</div>
					<h3 class="card-title"><?php esc_html_e('Premium Support', 'product-display'); ?></h3>
					<p class="card-description">
						<?php esc_html_e('Get expert help when you need it most. Our dedicated support team is here to assist you with any questions or issues you may have.', 'product-display'); ?>
					</p>
					<ul class="card-features">
						<li>
							<span class="feature-icon">✅</span>
							<?php esc_html_e('Priority support response', 'product-display'); ?>
						</li>
						<li>
							<span class="feature-icon">✅</span>
							<?php esc_html_e('Custom development assistance', 'product-display'); ?>
						</li>
						<li>
							<span class="feature-icon">✅</span>
							<?php esc_html_e('Installation & setup help', 'product-display'); ?>
						</li>
						<li>
							<span class="feature-icon">✅</span>
							<?php esc_html_e('Bug fixes & troubleshooting', 'product-display'); ?>
						</li>
					</ul>
					<!-- <a href="<?php echo esc_url(admin_url('admin.php?page=product-display-contact')); ?>" class="card-button" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e('Contact Support', 'product-display'); ?>
					</a> -->
					<a href="https://wordpress.org/support/plugin/product-display/" class="card-button" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e('Contact Support', 'product-display'); ?>
					</a>
					<!-- <p>
						<?php echo esc_html__('You can also create a support ticket on the WordPress.org forum:', 'product-display'); ?>
						<a href="https://wordpress.org/support/plugin/product-display/" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e('Visit Support Forum', 'product-display'); ?>
						</a> -->
					</p>


				</div>

				<!-- Refund Policy Card -->
				<div class="support-card card-purple">
					<div class="card-icon">💰</div>
					<h3 class="card-title"><?php esc_html_e('14-Day Money Back Guarantee', 'product-display'); ?></h3>
					<p class="card-description">
						<?php esc_html_e('We\'re confident you\'ll love our plugin. If you\'re not satisfied, we offer a full refund within 14 days of purchase.', 'product-display'); ?>
					</p>
					<ul class="card-features">
						<li>
							<span class="feature-icon">✅</span>
							<?php esc_html_e('No questions asked refund', 'product-display'); ?>
						</li>
						<li>
							<span class="feature-icon">✅</span>
							<?php esc_html_e('Full purchase price returned', 'product-display'); ?>
						</li>
						<li>
							<span class="feature-icon">✅</span>
							<?php esc_html_e('Quick processing time', 'product-display'); ?>
						</li>
						<li>
							<span class="feature-icon">✅</span>
							<?php esc_html_e('No hidden fees', 'product-display'); ?>
						</li>
					</ul>
					<a href="<?php echo esc_url(admin_url('admin.php?page=product-display-contact')); ?>" class="card-button" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e('Learn More', 'product-display'); ?>
					</a>
				</div>
			</div>

			<!-- Getting Started Steps -->
			<div class="wcps-steps-section">
				<h2 class="section-title">
					<span class="title-icon">🚀</span>
					<?php esc_html_e('Quick Start Guide', 'product-display'); ?>
				</h2>
				
				<div class="steps-grid">
					<div class="step-item">
						<div class="step-number step-primary">1</div>
						<h4 class="step-title"><?php esc_html_e('Create Showcase', 'product-display'); ?></h4>
						<p class="step-description"><?php esc_html_e('Choose your layout and style to get started with your first product showcase.', 'product-display'); ?></p>
					</div>
					
					<div class="step-item">
						<div class="step-number step-success">2</div>
						<h4 class="step-title"><?php esc_html_e('Customize Design', 'product-display'); ?></h4>
						<p class="step-description"><?php esc_html_e('Adjust colors, fonts, spacing, and other settings to match your brand.', 'product-display'); ?></p>
					</div>
					
					<div class="step-item">
						<div class="step-number step-warning">3</div>
						<h4 class="step-title"><?php esc_html_e('Preview & Test', 'product-display'); ?></h4>
						<p class="step-description"><?php esc_html_e('See your showcase in action and test all functionality before publishing.', 'product-display'); ?></p>
					</div>
					
					<div class="step-item">
						<div class="step-number step-danger">4</div>
						<h4 class="step-title"><?php esc_html_e('Publish & Share', 'product-display'); ?></h4>
						<p class="step-description"><?php esc_html_e('Copy the shortcode and add it to your pages to display your showcase.', 'product-display'); ?></p>
					</div>
				</div>
			</div>

			<!-- Shortcodes Section -->
			<div class="wcps-shortcodes-section">
				<h2 class="section-title">
					<span class="title-icon">📝</span>
					<?php esc_html_e('Available Shortcodes', 'product-display'); ?>
				</h2>
				
				<div class="shortcodes-grid">
					<!-- Product Showcase Shortcode -->
					<div class="shortcode-item">
						<h4 class="shortcode-title">
							<span class="shortcode-icon">🎨</span>
							<?php esc_html_e('Product Showcase', 'product-display'); ?>
						</h4>
						<p class="shortcode-description"><?php esc_html_e('Display your product showcases anywhere on your site using the generated shortcode from your showcase settings.', 'product-display'); ?></p>
						<div class="code-block">
							<code><?php esc_html_e('[product_showcase id="1"]', 'product-display'); ?></code>
						</div>
						<p class="shortcode-usage"><strong><?php esc_html_e('Usage:', 'product-display'); ?></strong> <?php esc_html_e('Replace "1" with your showcase ID. You can find this in the Product Display admin area.', 'product-display'); ?></p>
					</div>

					<!-- Wishlist Shortcode -->
					<div class="shortcode-item">
						<h4 class="shortcode-title">
							<span class="shortcode-icon">❤️</span>
							<?php esc_html_e('Wishlist Page', 'product-display'); ?>
						</h4>
						<p class="shortcode-description"><?php esc_html_e('Create a dedicated page to display all wishlist items. Users can view, manage, and add items to cart from their wishlist.', 'product-display'); ?></p>
						<div class="code-block code-success">
							<code><?php esc_html_e('[product_wishlist title="My Wishlist"]', 'product-display'); ?></code>
						</div>
						<div class="shortcode-params">
							<div class="param-item">
								<strong class="param-name"><?php esc_html_e('title', 'product-display'); ?></strong><br>
								<span class="param-description"><?php esc_html_e('Custom page title (optional)', 'product-display'); ?></span>
							</div>
						</div>
						<p class="shortcode-usage"><strong><?php esc_html_e('Setup:', 'product-display'); ?></strong> <?php esc_html_e('Create a new page, add this shortcode, and publish. Users can access their wishlist items here.', 'product-display'); ?></p>
					</div>

					<!-- Quick Setup Guide -->
					<div class="shortcode-item setup-tips">
						<h4 class="shortcode-title">
							<span class="shortcode-icon">⚡</span>
							<?php esc_html_e('Quick Setup Tips', 'product-display'); ?>
						</h4>
						<ul class="setup-list">
							<li><?php esc_html_e('Create a "Wishlist" page and add', 'product-display'); ?> <code><?php esc_html_e('[product_wishlist]', 'product-display'); ?></code></li>
							<li><?php esc_html_e('Add showcase shortcodes to any page, post, or widget area', 'product-display'); ?></li>
							<li><?php esc_html_e('Enable wishlist buttons in your showcase settings for user interaction', 'product-display'); ?></li>
							<li><?php esc_html_e('Wishlist data persists for logged-in users and guests (cookies)', 'product-display'); ?></li>
						</ul>
					</div>
				</div>
			</div>
		</div>
		<?php
	}


}

// Initialize admin class
PRODDISP_Admin::get_instance();
