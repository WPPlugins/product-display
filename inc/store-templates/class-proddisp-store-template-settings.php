<?php
/**
 * Store Templates: settings storage, sanitising and runtime resolution.
 *
 * Option `proddisp_store_templates`:
 *
 *     array(
 *         'version' => 1,
 *         'pages'   => array(
 *             'shop' => array(
 *                 'template'       => 'default' | template id,
 *                 'product_layout' => 'template' | 'layout',
 *                 'layout_type'    => layout type key, e.g. 'grid' (product_layout = layout),
 *                 'layout_mode'    => layout style key, e.g. 'basic-grid-7',
 *                 'options'        => array( option key => value ),
 *             ),
 *             ...
 *         ),
 *     )
 *
 * Every value is checked against the registry and the template's options
 * schema, and Pro gating is enforced here, so nothing coming from the admin
 * screen is trusted.
 *
 * Options schema (template arg `settings`), one entry per option:
 *
 *     'columns' => array(
 *         'type'    => 'select' | 'toggle' | 'number' | 'color' | 'text',
 *         'label'   => 'Columns',
 *         'default' => 4,
 *         'choices' => array( 2 => '2', 3 => '3' ), // select
 *         'choices_callback' => callable,            // select, choices built on demand
 *         'min'     => 1, 'max' => 48, 'step' => 1,  // number
 *         'help'    => 'Shown under the control.',
 *         'group'   => 'products',                   // admin section, see get_option_groups()
 *         'show_if' => array( 'sidebar' => array( 'left', 'right' ) ), // admin only
 *     )
 *
 * @package Product_Display
 */

// Exit if accessed directly.
if ( ! defined('ABSPATH') ) {
	exit;
}

/**
 * Class PRODDISP_Store_Template_Settings
 */
class PRODDISP_Store_Template_Settings {

	const OPTION          = 'proddisp_store_templates';
	const PREVIEW_PREFIX  = 'proddisp_st_preview_';
	const PREVIEW_TTL     = 900; // 15 minutes.
	const BUILTIN_CARD    = 'template';
	const LAYOUT_SOURCE   = 'layout';
	const SCHEMA_VERSION  = 1;

	/**
	 * Single instance.
	 *
	 * @var PRODDISP_Store_Template_Settings|null
	 */
	protected static $_instance = null;

	/**
	 * Per-request cache of resolve() results.
	 *
	 * @var array
	 */
	private $resolved = array();

	/**
	 * Main instance.
	 *
	 * @return PRODDISP_Store_Template_Settings
	 */
	public static function get_instance() {
		if ( is_null(self::$_instance) ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	/**
	 * Registry shortcut.
	 *
	 * @return PRODDISP_Store_Template_Registry
	 */
	private function registry() {
		return PRODDISP_Store_Template_Registry::get_instance();
	}

	// Storage.

	/**
	 * Default config of one page.
	 *
	 * @return array
	 */
	public function get_page_defaults() {
		return array(
			'template'       => PRODDISP_Store_Template_Registry::DEFAULT_ID,
			'product_layout' => self::BUILTIN_CARD,
			'layout_type'    => '',
			'layout_mode'    => '',
			'options'        => array(),
		);
	}

	/**
	 * Raw stored config of every page (shape-checked, not validated).
	 *
	 * @return array [ page_type => config ].
	 */
	public function get_all() {
		$stored = get_option(self::OPTION, array());
		$pages  = ( is_array($stored) && isset($stored['pages']) && is_array($stored['pages']) ) ? $stored['pages'] : array();

		$out = array();
		foreach ( array_keys($this->registry()->get_page_types()) as $page_type ) {
			$config = isset($pages[ $page_type ]) && is_array($pages[ $page_type ]) ? $pages[ $page_type ] : array();
			$config = wp_parse_args($config, $this->get_page_defaults());
			$config['template']       = sanitize_key($config['template']);
			$config['product_layout'] = self::LAYOUT_SOURCE === $config['product_layout'] ? self::LAYOUT_SOURCE : self::BUILTIN_CARD;
			$config['layout_type']    = sanitize_key( (string) $config['layout_type']);
			$config['layout_mode']    = sanitize_key( (string) $config['layout_mode']);
			$config['options']        = is_array($config['options']) ? $config['options'] : array();
			$out[ $page_type ]        = $config;
		}
		return $out;
	}

	/**
	 * Stored config of one page.
	 *
	 * @param string $page_type Page type.
	 * @return array
	 */
	public function get_page( $page_type ) {
		$all = $this->get_all();
		return isset($all[ $page_type ]) ? $all[ $page_type ] : $this->get_page_defaults();
	}

	/**
	 * Validate and save the config of one page.
	 *
	 * @param string $page_type Page type.
	 * @param array  $raw       Unsanitised config: template, product_layout, options.
	 * @return array|WP_Error Saved config, or error.
	 */
	public function save_page( $page_type, $raw ) {
		$config = $this->sanitize_page_config($page_type, $raw);
		if ( is_wp_error($config) ) {
			return $config;
		}

		$stored = get_option(self::OPTION, array());
		if ( ! is_array($stored) ) {
			$stored = array();
		}
		if ( ! isset($stored['pages']) || ! is_array($stored['pages']) ) {
			$stored['pages'] = array();
		}
		$stored['version']             = self::SCHEMA_VERSION;
		$stored['pages'][ $page_type ] = $config;

		update_option(self::OPTION, $stored);
		$this->resolved = array();

		/**
		 * Fires after a store template config is saved.
		 *
		 * @param string $page_type Page type.
		 * @param array  $config    Saved config.
		 */
		do_action('proddisp_store_template_saved', $page_type, $config);

		return $config;
	}

	/**
	 * Validate a page config (shared by save and preview).
	 *
	 * @param string $page_type Page type.
	 * @param array  $raw       Unsanitised config.
	 * @return array|WP_Error
	 */
	public function sanitize_page_config( $page_type, $raw ) {
		$page_type = sanitize_key($page_type);
		if ( ! $this->registry()->has_page_type($page_type) ) {
			return new WP_Error('proddisp_st_page_type', __('Unknown page type.', 'product-display'));
		}

		$raw         = is_array($raw) ? $raw : array();
		$template_id = isset($raw['template']) ? sanitize_key($raw['template']) : PRODDISP_Store_Template_Registry::DEFAULT_ID;

		if ( PRODDISP_Store_Template_Registry::DEFAULT_ID === $template_id ) {
			// Keep the product layout / options of the previous template? No:
			// switching back to the theme resets the page cleanly.
			return $this->get_page_defaults();
		}

		$template = $this->registry()->get_template($page_type, $template_id);
		if ( ! $template ) {
			return new WP_Error('proddisp_st_template', __('This template does not exist.', 'product-display'));
		}
		if ( ! empty($template['is_pro']) && ! PRODDISP_Loader::is_pro_active() ) {
			return new WP_Error('proddisp_st_pro', __('This template needs Product Display Pro.', 'product-display'));
		}
		if ( ! $this->registry()->has_files($template) ) {
			return new WP_Error('proddisp_st_files', __('This template\'s files are missing.', 'product-display'));
		}

		$product_layout = ( isset($raw['product_layout']) && self::LAYOUT_SOURCE === $raw['product_layout'] ) ? self::LAYOUT_SOURCE : self::BUILTIN_CARD;
		$layout_type    = isset($raw['layout_type']) ? sanitize_key( (string) $raw['layout_type']) : '';
		$layout_mode    = isset($raw['layout_mode']) ? sanitize_key( (string) $raw['layout_mode']) : '';

		if ( self::LAYOUT_SOURCE === $product_layout && ! in_array('product_layout', (array) $template['supports'], true) ) {
			$product_layout = self::BUILTIN_CARD;
		}
		if ( self::LAYOUT_SOURCE === $product_layout ) {
			$check = $this->check_layout($layout_type, $layout_mode);
			if ( ! $check['usable'] ) {
				return new WP_Error('proddisp_st_layout', $check['reason']);
			}
		} else {
			$layout_type = '';
			$layout_mode = '';
		}

		$options = isset($raw['options']) && is_array($raw['options']) ? $raw['options'] : array();

		return array(
			'template'       => $template_id,
			'product_layout' => $product_layout,
			'layout_type'    => $layout_type,
			'layout_mode'    => $layout_mode,
			'options'        => $this->sanitize_options( (array) $template['settings'], $options),
		);
	}

	// Options schema.

	/**
	 * Validate options against a schema. Unknown keys are dropped, missing
	 * or invalid values fall back to the schema default.
	 *
	 * @param array $schema Options schema.
	 * @param array $values Unsanitised values.
	 * @return array
	 */
	public function sanitize_options( $schema, $values ) {
		$out = array();
		foreach ( (array) $schema as $key => $field ) {
			$key = sanitize_key($key);
			if ( '' === $key || ! is_array($field) ) {
				continue;
			}
			$default = isset($field['default']) ? $field['default'] : '';
			$value   = array_key_exists($key, $values) ? $values[ $key ] : $default;
			$type    = isset($field['type']) ? $field['type'] : 'text';

			switch ( $type ) {
				case 'toggle':
					$out[ $key ] = is_bool($value) ? $value : in_array($value, array( 1, '1', 'true', 'yes', 'on' ), true);
					break;

				case 'number':
					$num = is_numeric($value) ? $value + 0 : $default;
					if ( isset($field['min']) && $num < $field['min'] ) {
						$num = $field['min'];
					}
					if ( isset($field['max']) && $num > $field['max'] ) {
						$num = $field['max'];
					}
					$out[ $key ] = $num;
					break;

				case 'select':
					$choices = array_map('strval', array_keys($this->get_field_choices($field)));
					$out[ $key ] = in_array( (string) $value, $choices, true) ? (string) $value : (string) $default;
					break;

				case 'icon':
					// Icon class list, e.g. "fas fa-heart". Pro only; empty = style default.
					$icon        = is_string($value) ? trim($value) : '';
					$allowed     = ( empty($field['pro']) || PRODDISP_Loader::is_pro_active() ) && preg_match('/^[a-z0-9 _-]{1,120}$/i', $icon);
					$out[ $key ] = $allowed ? $icon : (string) $default;
					break;

				case 'color':
					$color       = sanitize_hex_color(is_string($value) ? $value : '');
					$out[ $key ] = $color ? $color : (string) $default;
					break;

				default:
					$out[ $key ] = sanitize_text_field(is_scalar($value) ? (string) $value : (string) $default);
			}
		}
		return $out;
	}

	/**
	 * Choices of a select option: static `choices` or `choices_callback`.
	 *
	 * @param array $field Option schema.
	 * @return array [ value => label ].
	 */
	public function get_field_choices( $field ) {
		$choices = isset($field['choices']) && is_array($field['choices']) ? $field['choices'] : array();
		if ( isset($field['choices_callback']) && is_callable($field['choices_callback']) ) {
			$choices = (array) call_user_func($field['choices_callback']);
		}
		return $choices;
	}

	/**
	 * Admin sections options are grouped into (option schema `group`).
	 *
	 * @return array [ group key => label ].
	 */
	public function get_option_groups() {
		/**
		 * Filter the sections of the template settings screen.
		 *
		 * @param array $groups [ key => label ].
		 */
		return (array) apply_filters(
			'proddisp_store_option_groups',
			array(
				'products' => __('Products', 'product-display'),
				'actions'  => __('Product actions', 'product-display'),
				'header'   => __('Page header', 'product-display'),
				'sidebar'  => __('Sidebar', 'product-display'),
				'page'     => __('Page', 'product-display'),
				'style'    => __('Colours', 'product-display'),
				'general'  => __('Settings', 'product-display'),
			)
		);
	}

	// Product layouts (layout type + style).

	/**
	 * Layout types that can render the products of a store template.
	 *
	 * @return string[]
	 */
	public function get_compatible_layouts() {
		$layouts = array( 'grid', 'card_grid', 'masonry_grid', 'gallery', 'flip', 'list', 'table', 'caption', 'reveal_list', 'slider', 'cta', 'scroll_story', 'showcase' );

		/**
		 * Filter layout types usable as a store template's product layout.
		 *
		 * Excluded by default: category_tabs (runs its own query per tab) and
		 * filter (not a product display).
		 *
		 * @param string[] $layouts Layout type keys.
		 */
		return (array) apply_filters('proddisp_store_compatible_layouts', $layouts);
	}

	/**
	 * Every layout type and style that can be used as a product layout.
	 *
	 * Mirrors the layout list of the showcase builder (LayoutSelector.jsx).
	 *
	 * @return array [ type => { label, icon, modes: [ mode => { label, is_pro } ] } ]
	 */
	public function get_layout_catalog() {
		$catalog = array(
			'grid'         => array(
				'label' => __('Basic Grid', 'product-display'),
				'icon'  => 'dashicons-grid-view',
				'modes' => array(
					'basic-grid'    => __('Style 1', 'product-display'),
					'basic-grid-7'  => __('Style 7', 'product-display'),
					'basic-grid-8'  => __('Style 8', 'product-display'),
					'basic-grid-11' => __('Style 11', 'product-display'),
					'basic-grid-2'  => __('Style 2', 'product-display'),
					'basic-grid-3'  => __('Style 3', 'product-display'),
					'basic-grid-4'  => __('Style 4', 'product-display'),
					'basic-grid-5'  => __('Style 5', 'product-display'),
					'basic-grid-6'  => __('Style 6', 'product-display'),
					'basic-grid-9'  => __('Style 9', 'product-display'),
					'basic-grid-10' => __('Style 10', 'product-display'),
					'basic-grid-12' => __('Style 12', 'product-display'),
					'basic-grid-13' => __('Style 13 – Holo Foil', 'product-display'),
					'basic-grid-14' => __('Style 14 – Swiss Index', 'product-display'),
					'basic-grid-15' => __('Style 15 – Soft Clay', 'product-display'),
				),
			),
			'card_grid'    => array(
				'label' => __('Card Grid', 'product-display'),
				'icon'  => 'dashicons-screenoptions',
				'modes' => array(
					'card-grid'   => __('Style 1', 'product-display'),
					'card-grid-2' => __('Style 2', 'product-display'),
					'card-grid-3' => __('Style 3', 'product-display'),
					'card-grid-4' => __('Style 4 – Ticket Stub', 'product-display'),
					'card-grid-5' => __('Style 5 – Glass Aurora', 'product-display'),
					'card-grid-6' => __('Style 6 – Editorial Overlap', 'product-display'),
				),
			),
			'masonry_grid' => array(
				'label' => __('Masonry Grid', 'product-display'),
				'icon'  => 'dashicons-layout',
				'modes' => array(
					'masonry-grid'   => __('Style 1', 'product-display'),
					'masonry-grid-2' => __('Style 2', 'product-display'),
					'masonry-grid-3' => __('Style 3', 'product-display'),
					'masonry-grid-4' => __('Style 4 – Pinboard Polaroids', 'product-display'),
					'masonry-grid-5' => __('Style 5 – Noir Reveal', 'product-display'),
				),
			),
			'gallery'      => array(
				'label' => __('Gallery', 'product-display'),
				'icon'  => 'dashicons-format-gallery',
				'modes' => array(
					'gallery'   => __('Style 1', 'product-display'),
					'gallery-2' => __('Style 2', 'product-display'),
					'gallery-3' => __('Style 3', 'product-display'),
					'gallery-4' => __('Style 4 – Museum Frames', 'product-display'),
					'gallery-5' => __('Style 5 – Neon Darkroom', 'product-display'),
				),
			),
			'flip'         => array(
				'label' => __('Flip Layout', 'product-display'),
				'icon'  => 'dashicons-image-flip-horizontal',
				'modes' => array(
					'flip-layout'   => __('Style 1', 'product-display'),
					'flip-layout-2' => __('Style 2', 'product-display'),
					'flip-layout-3' => __('Style 3', 'product-display'),
					'flip-layout-4' => __('Style 4', 'product-display'),
					'flip-layout-5' => __('Style 5', 'product-display'),
				),
			),
			'list'         => array(
				'label' => __('List Layout', 'product-display'),
				'icon'  => 'dashicons-list-view',
				'modes' => array(
					'list-layout'   => __('Style 1', 'product-display'),
					'list-layout-2' => __('Style 2', 'product-display'),
					'list-layout-3' => __('Style 3', 'product-display'),
				),
			),
			'table'        => array(
				'label' => __('Table Layout', 'product-display'),
				'icon'  => 'dashicons-editor-table',
				'modes' => array(
					'table'   => __('Style 1', 'product-display'),
					'table-2' => __('Style 2', 'product-display'),
					'table-3' => __('Style 3', 'product-display'),
					'table-4' => __('Style 4 – Spec Sheet Dark', 'product-display'),
					'table-5' => __('Style 5 – Card Rows', 'product-display'),
					'table-6' => __('Style 6 – Ledger Minimal', 'product-display'),
				),
			),
			'caption'      => array(
				'label' => __('Caption Layouts', 'product-display'),
				'icon'  => 'dashicons-format-image',
				'modes' => array(
					'blinds-vertical'        => __('Blinds Vertical', 'product-display'),
					'blocks-zoom-top-left'   => __('Blocks Zoom Top Left', 'product-display'),
					'book-open-horizontal'   => __('Book Open Horizontal', 'product-display'),
					'border-reveal-top-left' => __('Border Reveal Top Left', 'product-display'),
					'bounce-out-right'       => __('Bounce Out Right', 'product-display'),
					'circle-top-left'        => __('Circle Top Left', 'product-display'),
					'cube-left'              => __('Cube Left', 'product-display'),
					'swiper-slide'           => __('Swiper Slide', 'product-display'),
					'liquid-morph'           => __('Liquid Morph', 'product-display'),
					'neon-glow'              => __('Neon Glow', 'product-display'),
					'origami-fold'           => __('Origami Fold', 'product-display'),
					'particle-burst'         => __('Particle Burst', 'product-display'),
					'hologram'               => __('Hologram Effect', 'product-display'),
					'glass-shatter'          => __('Glass Shatter', 'product-display'),
					'magnetic-pull'          => __('Magnetic Pull', 'product-display'),
					'quantum-tunnel'         => __('Quantum Tunnel', 'product-display'),
					'fire-ignition'          => __('Fire Ignition', 'product-display'),
					'matrix-rain'            => __('Matrix Rain', 'product-display'),
				),
			),
			'reveal_list'  => array(
				'label' => __('Hover Reveal', 'product-display'),
				'icon'  => 'dashicons-editor-ul',
				'modes' => array(
					'reveal-list'   => __('Style 1 – Editorial Index', 'product-display'),
					'reveal-list-2' => __('Style 2 – Neon Index', 'product-display'),
					'reveal-list-3' => __('Style 3 – Split Reveal', 'product-display'),
				),
			),
			'slider'       => array(
				'label' => __('Slider', 'product-display'),
				'icon'  => 'dashicons-slides',
				'modes' => array(
					'slider'    => __('Style 1', 'product-display'),
					'slider-2'  => __('Style 2', 'product-display'),
					'slider-3'  => __('Style 3', 'product-display'),
					'slider-4'  => __('Style 4', 'product-display'),
					'slider-5'  => __('Style 5', 'product-display'),
					'slider-6'  => __('Style 6', 'product-display'),
					'slider-7'  => __('Style 7 – Prism Coverflow', 'product-display'),
					'slider-8'  => __('Style 8 – Card Stack', 'product-display'),
					'slider-9'  => __('Style 9 – Spotlight Hero', 'product-display'),
					'slider-10' => __('Style 10 – Infinite Marquee', 'product-display'),
					'slider-11' => __('Style 11 – Expanding Panels', 'product-display'),
					'slider-12' => __('Style 12 – Tilt & Glare', 'product-display'),
					'slider-13' => __('Style 13 – Orbit Ring', 'product-display'),
					'slider-14' => __('Style 14 – Stories Reel', 'product-display'),
				),
			),
			'cta'          => array(
				'label' => __('CTA Layout', 'product-display'),
				'icon'  => 'dashicons-megaphone',
				'modes' => array(
					'cta-layout'   => __('Style 1', 'product-display'),
					'cta-layout-2' => __('Style 2', 'product-display'),
					'cta-layout-3' => __('Style 3', 'product-display'),
					'cta-layout-4' => __('Style 4', 'product-display'),
					'cta-layout-5' => __('Style 5', 'product-display'),
					'cta-layout-6' => __('Style 6', 'product-display'),
				),
			),
			'scroll_story' => array(
				'label' => __('Scroll Story', 'product-display'),
				'icon'  => 'dashicons-media-document',
				'modes' => array(
					'scroll-story'   => __('Style 1 – Classic Story', 'product-display'),
					'scroll-story-2' => __('Style 2 – Cinematic Scroll', 'product-display'),
					'scroll-story-3' => __('Style 3 – Progress Rail', 'product-display'),
				),
			),
			'showcase'     => array(
				'label' => __('Showcase', 'product-display'),
				'icon'  => 'dashicons-star-filled',
				'modes' => array(
					'showcase'   => __('Style 1', 'product-display'),
					'showcase-2' => __('Style 2', 'product-display'),
					'showcase-3' => __('Style 3', 'product-display'),
					'showcase-4' => __('Style 4 – Bento Spotlight', 'product-display'),
					'showcase-5' => __('Style 5 – Product Stage', 'product-display'),
					'showcase-6' => __('Style 6 – Ambient Cinema', 'product-display'),
				),
			),
		);

		/**
		 * Filter the layout types and styles offered as a product layout.
		 *
		 * @param array $catalog [ type => { label, icon, modes: [ mode => label ] } ].
		 */
		$catalog    = (array) apply_filters('proddisp_store_layout_catalog', $catalog);
		$compatible = $this->get_compatible_layouts();

		$out = array();
		foreach ( $catalog as $type => $data ) {
			if ( ! in_array($type, $compatible, true) || empty($data['modes']) || ! is_array($data['modes']) ) {
				continue;
			}
			$modes = array();
			foreach ( $data['modes'] as $mode => $label ) {
				$modes[ (string) $mode ] = array(
					'label'  => (string) $label,
					'is_pro' => PRODDISP_Loader::is_pro_layout_mode($mode),
				);
			}
			$out[ (string) $type ] = array(
				'label' => isset($data['label']) ? (string) $data['label'] : (string) $type,
				'icon'  => isset($data['icon']) ? (string) $data['icon'] : 'dashicons-grid-view',
				'modes' => $modes,
			);
		}
		return $out;
	}

	/**
	 * Whether a layout type + style can be used as a product layout.
	 *
	 * @param string $type Layout type.
	 * @param string $mode Layout style.
	 * @return array { usable: bool, reason: string, is_pro: bool }
	 */
	public function check_layout( $type, $mode ) {
		$catalog = $this->get_layout_catalog();

		if ( ! isset($catalog[ $type ]['modes'][ $mode ]) ) {
			return array(
				'usable' => false,
				'reason' => __('Choose a layout style from the list.', 'product-display'),
				'is_pro' => false,
			);
		}

		$is_pro = (bool) $catalog[ $type ]['modes'][ $mode ]['is_pro'];
		$reason = ( $is_pro && ! PRODDISP_Loader::is_pro_active() )
			? __('This layout style needs Product Display Pro.', 'product-display')
			: '';

		return array(
			'usable' => '' === $reason,
			'reason' => $reason,
			'is_pro' => $is_pro,
		);
	}

	// Preview.

	/**
	 * Start previewing a config for the current user.
	 *
	 * @param string $page_type Page type.
	 * @param array  $raw       Unsanitised config.
	 * @return array|WP_Error
	 */
	public function start_preview( $page_type, $raw ) {
		$config = $this->sanitize_page_config($page_type, $raw);
		if ( is_wp_error($config) ) {
			return $config;
		}
		$preview = array(
			'page_type' => sanitize_key($page_type),
			'config'    => $config,
		);
		set_transient(self::PREVIEW_PREFIX . get_current_user_id(), $preview, self::PREVIEW_TTL);
		$this->resolved = array();
		return $preview;
	}

	/**
	 * Stop previewing for the current user.
	 */
	public function stop_preview() {
		delete_transient(self::PREVIEW_PREFIX . get_current_user_id());
		$this->resolved = array();
	}

	/**
	 * Current user's preview, if any and allowed.
	 *
	 * @return array|null { page_type, config }
	 */
	public function get_preview() {
		if ( ! is_user_logged_in() || ! current_user_can('manage_options') ) {
			return null;
		}
		$preview = get_transient(self::PREVIEW_PREFIX . get_current_user_id());
		if ( ! is_array($preview) || empty($preview['page_type']) || empty($preview['config']) || ! is_array($preview['config']) ) {
			return null;
		}
		return $preview;
	}

	// Runtime resolution.

	/**
	 * Resolve what a page should render right now.
	 *
	 * @param string $page_type Page type.
	 * @return array|null Null = theme default. Otherwise:
	 *     { page_type, template_id, template (args), product_layout, layout_type, layout_mode, options, is_preview }
	 */
	public function resolve( $page_type ) {
		if ( array_key_exists($page_type, $this->resolved) ) {
			return $this->resolved[ $page_type ];
		}

		$config     = $this->get_page($page_type);
		$is_preview = false;
		$preview    = $this->get_preview();
		if ( $preview && $preview['page_type'] === $page_type ) {
			$config     = wp_parse_args($preview['config'], $this->get_page_defaults());
			$is_preview = true;
		}

		/**
		 * Filter the template id a page resolves to ("default" = theme).
		 *
		 * @param string $template_id Template id.
		 * @param string $page_type   Page type.
		 */
		$template_id = sanitize_key(apply_filters('proddisp_store_resolved_template', $config['template'], $page_type));

		$result = null;
		if ( PRODDISP_Store_Template_Registry::DEFAULT_ID !== $template_id ) {
			$template = $this->registry()->get_template($page_type, $template_id);
			if ( $template && $this->registry()->is_available($template) ) {
				$product_layout = self::LAYOUT_SOURCE === $config['product_layout'] ? self::LAYOUT_SOURCE : self::BUILTIN_CARD;
				$layout_type    = sanitize_key( (string) $config['layout_type']);
				$layout_mode    = sanitize_key( (string) $config['layout_mode']);
				if ( self::LAYOUT_SOURCE === $product_layout ) {
					$check = $this->check_layout($layout_type, $layout_mode);
					if ( ! $check['usable'] || ! in_array('product_layout', (array) $template['supports'], true) ) {
						$product_layout = self::BUILTIN_CARD;
					}
				}
				if ( self::BUILTIN_CARD === $product_layout ) {
					$layout_type = '';
					$layout_mode = '';
				}

				$options = $this->sanitize_options( (array) $template['settings'], (array) $config['options']);

				/**
				 * Filter a resolved template's options.
				 *
				 * @param array  $options     Options.
				 * @param string $page_type   Page type.
				 * @param string $template_id Template id.
				 */
				$options = (array) apply_filters('proddisp_store_template_options', $options, $page_type, $template_id);

				$result = array(
					'page_type'      => $page_type,
					'template_id'    => $template_id,
					'template'       => $template,
					'product_layout' => $product_layout,
					'layout_type'    => $layout_type,
					'layout_mode'    => $layout_mode,
					'options'        => $options,
					'is_preview'     => $is_preview,
				);
			}
		}

		$this->resolved[ $page_type ] = $result;
		return $result;
	}
}
