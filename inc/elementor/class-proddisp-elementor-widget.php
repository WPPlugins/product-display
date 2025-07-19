<?php
/**
 * Elementor Widget for Product Display
 *
 * @package Product_Display
 */

// Exit if accessed directly
if ( ! defined('ABSPATH') ) {
	exit;
}

use Elementor\Widget_Base;
use Elementor\Controls_Manager;

/**
 * Product Display Elementor Widget
 */
class PRODDISP_Elementor_Widget extends Widget_Base {

	/**
	 * Get widget name
	 */
	public function get_name() {
		return 'product-display-showcase';
	}

	/**
	 * Get widget title
	 */
	public function get_title() {
		return __('Product Display', 'product-display');
	}

	/**
	 * Get widget icon
	 */
	public function get_icon() {
		// return PRODDISP_PLUGIN_URL . 'assets/logo/logo.png';
		return 'eicon-products';
	}

	/**
	 * Get widget categories
	 */
	public function get_categories() {
		return array('product-display', 'general');
	}

	/**
	 * Get widget keywords
	 */
	public function get_keywords() {
		return array('product', 'showcase', 'woocommerce', 'display', 'grid', 'slider', 'shop', 'ecommerce', 'product display', 'product showcase', 'product ');
	}

	/**
	 * Get script dependencies
	 */
	public function get_script_depends() {
		return array();
	}

	/**
	 * Get style dependencies
	 */
	public function get_style_depends() {
		return array();
	}

	/**
	 * Register widget controls
	 */
	protected function register_controls() {
		$this->start_controls_section(
			'content_section',
			array(
				'label' => __('Content', 'product-display'),
				'tab' => Controls_Manager::TAB_CONTENT,
			)
		);

		// Get saved showcases for dropdown
		$showcases = get_option('proddisp_saved_showcases', array());
		$showcase_options = array();
		
		if (!empty($showcases)) {
			foreach ($showcases as $id => $showcase) {
				$name = isset($showcase['name']) ? $showcase['name'] : 'Showcase #' . $id;
				$layout = isset($showcase['layout']) ? ucfirst($showcase['layout']) : 'Grid';
				$mode = isset($showcase['proddisp_layout_mode']) ? ' - ' . ucfirst(str_replace('-', ' ', $showcase['proddisp_layout_mode'])) : '';
				$showcase_options[$id] = $name . ' (' . $layout . $mode . ')';
			}
		}

		if (empty($showcase_options)) {
			$showcase_options[''] = __('No showcases found - Create one first', 'product-display');
		}

		$this->add_control(
			'showcase_id',
			array(
				'label' => __('Select Showcase', 'product-display'),
				'type' => Controls_Manager::SELECT,
				'options' => $showcase_options,
				'default' => '',
				'description' => __('Select a product showcase created in Product Display settings', 'product-display'),
			)
		);

		// Add a notice if no showcases exist
		if (empty($showcases)) {
			$this->add_control(
				'no_showcases_notice',
				array(
					'type' => Controls_Manager::RAW_HTML,
					'raw' => '<div style="background: #f1f1f1; padding: 15px; border-radius: 4px; margin-top: 10px;">
						<strong>' . __('No Product Showcases Found', 'product-display') . '</strong><br>
						' . __('Please create a product showcase first by going to:', 'product-display') . '<br>
						<strong>WordPress Admin → Product Display → Create Showcase</strong><br>
						<a href="' . admin_url('admin.php?page=product-display-create') . '" target="_blank" style="color: #0073aa; text-decoration: none;">' . __('Create Showcase Now →', 'product-display') . '</a>
					</div>',
				)
			);
		} else {
			// Show showcase info if one is selected
			$this->add_control(
				'showcase_info',
				array(
					'type' => Controls_Manager::RAW_HTML,
					'raw' => '<div id="proddisp-showcase-info" style="background: #e8f5e8; padding: 10px; border-radius: 4px; margin-top: 10px; display: none;">
						<strong>' . __('Showcase Details:', 'product-display') . '</strong>
						<div id="proddisp-showcase-details"></div>
						<a href="' . admin_url('admin.php?page=product-display') . '" target="_blank" style="color: #0073aa; text-decoration: none; font-size: 12px;">' . __('Edit Showcases →', 'product-display') . '</a>
					</div>',
					'condition' => array(
						'showcase_id!' => '',
					),
				)
			);
		}

		$this->end_controls_section();

		// Override Settings Section
		$this->start_controls_section(
			'override_section',
			array(
				'label' => __('Override Settings', 'product-display'),
				'tab' => Controls_Manager::TAB_CONTENT,
				'condition' => array(
					'showcase_id!' => '',
				),
			)
		);

		$this->add_control(
			'override_notice',
			array(
				'type' => Controls_Manager::RAW_HTML,
				'raw' => '<div style="background: #fff3cd; padding: 10px; border-radius: 4px; border-left: 4px solid #ffc107;">
					<strong>' . __('Override Settings', 'product-display') . '</strong><br>
					' . __('These settings will override the original showcase settings only for this widget instance.', 'product-display') . '
				</div>',
			)
		);

		$this->add_control(
			'override_limit',
			array(
				'label' => __('Override Product Limit', 'product-display'),
				'type' => Controls_Manager::SWITCHER,
				'label_on' => __('Yes', 'product-display'),
				'label_off' => __('No', 'product-display'),
				'return_value' => 'yes',
				'default' => 'no',
			)
		);

		$this->add_control(
			'limit',
			array(
				'label' => __('Product Limit', 'product-display'),
				'type' => Controls_Manager::NUMBER,
				'min' => 1,
				'max' => 100,
				'step' => 1,
				'default' => 4,
				'condition' => array(
					'override_limit' => 'yes',
				),
			)
		);

		$this->add_control(
			'override_columns',
			array(
				'label' => __('Override Columns', 'product-display'),
				'type' => Controls_Manager::SWITCHER,
				'label_on' => __('Yes', 'product-display'),
				'label_off' => __('No', 'product-display'),
				'return_value' => 'yes',
				'default' => 'no',
			)
		);

		$this->add_control(
			'columns',
			array(
				'label' => __('Columns', 'product-display'),
				'type' => Controls_Manager::SELECT,
				'options' => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
					'5' => '5',
					'6' => '6',
				),
				'default' => '4',
				'condition' => array(
					'override_columns' => 'yes',
				),
			)
		);

		$this->add_control(
			'override_orderby',
			array(
				'label' => __('Override Order By', 'product-display'),
				'type' => Controls_Manager::SWITCHER,
				'label_on' => __('Yes', 'product-display'),
				'label_off' => __('No', 'product-display'),
				'return_value' => 'yes',
				'default' => 'no',
			)
		);

		$this->add_control(
			'orderby',
			array(
				'label' => __('Order By', 'product-display'),
				'type' => Controls_Manager::SELECT,
				'options' => array(
					'date' => __('Date', 'product-display'),
					'title' => __('Title', 'product-display'),
					'menu_order' => __('Menu Order', 'product-display'),
					'popularity' => __('Popularity', 'product-display'),
					'rating' => __('Rating', 'product-display'),
					'price' => __('Price', 'product-display'),
					'rand' => __('Random', 'product-display'),
				),
				'default' => 'date',
				'condition' => array(
					'override_orderby' => 'yes',
				),
			)
		);

		$this->add_control(
			'order',
			array(
				'label' => __('Order', 'product-display'),
				'type' => Controls_Manager::SELECT,
				'options' => array(
					'DESC' => __('Descending', 'product-display'),
					'ASC' => __('Ascending', 'product-display'),
				),
				'default' => 'DESC',
				'condition' => array(
					'override_orderby' => 'yes',
				),
			)
		);

		$this->end_controls_section();

		// Style Section
		$this->start_controls_section(
			'style_section',
			array(
				'label' => __('Style', 'product-display'),
				'tab' => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'custom_css_class',
			array(
				'label' => __('Custom CSS Class', 'product-display'),
				'type' => Controls_Manager::TEXT,
				'description' => __('Add custom CSS class for additional styling', 'product-display'),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Render widget output on the frontend and editor
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		
		if (empty($settings['showcase_id'])) {
			if (\Elementor\Plugin::$instance->editor->is_edit_mode()) {
				echo '<div style="background: #f1f1f1; padding: 20px; text-align: center; border: 2px dashed #ddd;">';
				echo '<strong>' . __('Product Display Widget', 'product-display') . '</strong><br>';
				echo __('Please select a showcase from the widget settings', 'product-display');
				echo '</div>';
			}
			return;
		}

		// Ensure assets are loaded in editor mode
		if (\Elementor\Plugin::$instance->editor->is_edit_mode()) {
			$this->enqueue_editor_assets();
		}

		// Build shortcode attributes
		$shortcode_atts = array(
			'id' => $settings['showcase_id']
		);

		// Add override settings if enabled
		if (isset($settings['override_limit']) && $settings['override_limit'] === 'yes' && !empty($settings['limit'])) {
			$shortcode_atts['limit'] = $settings['limit'];
		}

		if (isset($settings['override_columns']) && $settings['override_columns'] === 'yes' && !empty($settings['columns'])) {
			$shortcode_atts['columns'] = $settings['columns'];
		}

		if (isset($settings['override_orderby']) && $settings['override_orderby'] === 'yes') {
			if (!empty($settings['orderby'])) {
				$shortcode_atts['orderby'] = $settings['orderby'];
			}
			if (!empty($settings['order'])) {
				$shortcode_atts['order'] = $settings['order'];
			}
		}

		// Build shortcode string
		$shortcode_string = '[product_display';
		foreach ($shortcode_atts as $key => $value) {
			$shortcode_string .= ' ' . $key . '="' . esc_attr($value) . '"';
		}
		$shortcode_string .= ']';

		// Add custom CSS class wrapper if provided
		if (!empty($settings['custom_css_class'])) {
			echo '<div class="' . esc_attr($settings['custom_css_class']) . '">';
		}

		// Add editor-specific wrapper for better styling
		if (\Elementor\Plugin::$instance->editor->is_edit_mode()) {
			echo '<div class="proddisp-elementor-editor-preview">';
		}

		// Render the shortcode
		echo do_shortcode($shortcode_string);

		if (\Elementor\Plugin::$instance->editor->is_edit_mode()) {
			echo '</div>';
		}

		if (!empty($settings['custom_css_class'])) {
			echo '</div>';
		}
	}

	/**
	 * Enqueue editor assets
	 */
	private function enqueue_editor_assets() {
		// Enqueue all frontend assets for editor preview
		PRODDISP_Assets::get_instance()->enqueue_frontend_assets();
		PRODDISP_Assets::get_instance()->enqueue_feature_assets();
		PRODDISP_Assets::get_instance()->enqueue_slider_assets();
		PRODDISP_Assets::get_instance()->enqueue_masonry_assets();
		
		// Enqueue wishlist assets
		if (class_exists('PRODDISP_Wishlist')) {
			PRODDISP_Wishlist::get_instance()->enqueue_scripts();
		}
		
		// Enqueue PRO assets if available
		if (PRODDISP_Loader::is_pro_active() && class_exists('PRODDISP_PRO_Assets')) {
			PRODDISP_PRO_Assets::get_instance()->enqueue_frontend_assets();
		}
		
		// Add editor-specific styles
		wp_add_inline_style('wcps-styles', '
			.proddisp-elementor-editor-preview {
				position: relative;
			}
			.proddisp-elementor-editor-preview::before {
				content: "Live Preview - Product Display Showcase";
				position: absolute;
				top: -25px;
				left: 0;
				background: #0073aa;
				color: white;
				padding: 2px 8px;
				font-size: 11px;
				border-radius: 3px;
				z-index: 1000;
			}
		');
	}
}