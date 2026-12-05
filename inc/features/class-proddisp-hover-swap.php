<?php
/**
 * Hover Image Swap (PRO feature).
 *
 * When a shopper hovers a product card, the product image transitions to one of
 * the product's gallery images. Works for every layout without touching the
 * individual layout renderers: while a layout renders, the
 * `wp_get_attachment_image` filter wraps each product's main image in a
 * "stage" that also holds the chosen gallery image. CSS (wcps-hover-swap.scss)
 * animates between the two, and a small script (wcps-hover-swap.js) works out
 * which element is the "card" so hovering anywhere on the card triggers it.
 *
 * Every layout mode has two hand-picked effects ("Style 1" / "Style 2").
 *
 * @package Product_Display
 */

// Exit if accessed directly.
if ( ! defined('ABSPATH') ) {
	exit;
}

/**
 * Class PRODDISP_Hover_Swap.
 */
class PRODDISP_Hover_Swap {

	/**
	 * Default gallery position used for the hover image (1-based).
	 * Position 2 is the default because the first gallery image is often a
	 * duplicate of the main product image.
	 */
	const DEFAULT_INDEX = 2;

	/**
	 * Highest gallery position selectable from the UI.
	 */
	const MAX_INDEX = 10;

	/**
	 * Map of main image attachment ID => hover image attachment ID for the
	 * layout currently being rendered.
	 *
	 * @var array<int,int>
	 */
	private static $map = array();

	/**
	 * Re-entrancy guard (the filter itself renders an attachment image).
	 *
	 * @var bool
	 */
	private static $rendering = false;

	/**
	 * Nesting depth of start()/stop() calls.
	 *
	 * @var int
	 */
	private static $depth = 0;

	/**
	 * Effect catalog: key => label + short description.
	 *
	 * @return array
	 */
	public static function get_effects() {
		return array(
			'fade'       => array( 'label' => __( 'Silk Crossfade', 'product-display' ), 'desc' => __( 'Soft blur-to-sharp dissolve', 'product-display' ) ),
			'slide-up'   => array( 'label' => __( 'Parallax Rise', 'product-display' ), 'desc' => __( 'New image pushes up from below', 'product-display' ) ),
			'slide-side' => array( 'label' => __( 'Parallax Glide', 'product-display' ), 'desc' => __( 'Layered horizontal push', 'product-display' ) ),
			'slide-down' => array( 'label' => __( 'Bounce Drop', 'product-display' ), 'desc' => __( 'Drops in from the top with a springy settle', 'product-display' ) ),
			'wipe'       => array( 'label' => __( 'Curtain Wipe', 'product-display' ), 'desc' => __( 'Clean editorial wipe from the left', 'product-display' ) ),
			'split'      => array( 'label' => __( 'Center Split', 'product-display' ), 'desc' => __( 'Opens from the middle like doors', 'product-display' ) ),
			'diagonal'   => array( 'label' => __( 'Diagonal Sweep', 'product-display' ), 'desc' => __( 'Angled sweep from the corner', 'product-display' ) ),
			'circle'     => array( 'label' => __( 'Spotlight Reveal', 'product-display' ), 'desc' => __( 'Expanding circle from the center', 'product-display' ) ),
			'diamond'    => array( 'label' => __( 'Diamond Burst', 'product-display' ), 'desc' => __( 'Diamond aperture bursts open', 'product-display' ) ),
			'ripple'     => array( 'label' => __( 'Liquid Rise', 'product-display' ), 'desc' => __( 'Fluid dome rising from the bottom', 'product-display' ) ),
			'zoom'       => array( 'label' => __( 'Depth Zoom', 'product-display' ), 'desc' => __( 'Old image recedes, new one lands', 'product-display' ) ),
			'kenburns'   => array( 'label' => __( 'Ken Burns', 'product-display' ), 'desc' => __( 'Crossfade into a slow cinematic pan', 'product-display' ) ),
			'tilt'       => array( 'label' => __( 'Tilt Swing', 'product-display' ), 'desc' => __( 'Playful rotate-and-settle', 'product-display' ) ),
			'flip'       => array( 'label' => __( '3D Flip', 'product-display' ), 'desc' => __( 'Image turns over in 3D', 'product-display' ) ),
			'cube'       => array( 'label' => __( 'Cube Roll', 'product-display' ), 'desc' => __( 'Rotates like the side of a cube', 'product-display' ) ),
			'blinds'     => array( 'label' => __( 'Venetian Blinds', 'product-display' ), 'desc' => __( 'Vertical slats open in sync', 'product-display' ) ),
			'shutter'    => array( 'label' => __( 'Shutter Slats', 'product-display' ), 'desc' => __( 'Horizontal slats roll open', 'product-display' ) ),
			'develop'    => array( 'label' => __( 'Polaroid Develop', 'product-display' ), 'desc' => __( 'Develops from a warm flash like instant film', 'product-display' ) ),
			'glitch'     => array( 'label' => __( 'RGB Glitch', 'product-display' ), 'desc' => __( 'Digital slice-and-shift glitch', 'product-display' ) ),
			'neon'       => array( 'label' => __( 'Neon Flicker', 'product-display' ), 'desc' => __( 'Flickers on like a neon sign', 'product-display' ) ),
		);
	}

	/**
	 * Two effects per layout mode, chosen to match each design.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function get_effect_map() {
		return array(
			// Grid.
			'basic-grid'    => array( 'fade', 'slide-up' ),
			'basic-grid-2'  => array( 'wipe', 'zoom' ),
			'basic-grid-3'  => array( 'circle', 'slide-side' ),
			'basic-grid-4'  => array( 'wipe', 'kenburns' ),      // Editorial Magazine.
			'basic-grid-5'  => array( 'glitch', 'zoom' ),        // OLED Dark.
			'basic-grid-6'  => array( 'develop', 'tilt' ),       // Polaroid.
			'basic-grid-7'  => array( 'kenburns', 'ripple' ),    // Botanical Luxury.
			'basic-grid-8'  => array( 'blinds', 'slide-down' ),  // Brutalist Utility.
			'basic-grid-9'  => array( 'fade', 'circle' ),        // Aurora Glassmorphism.
			'basic-grid-10' => array( 'split', 'flip' ),         // Glassmorphism Dark.
			'basic-grid-11' => array( 'fade', 'diagonal' ),      // Warm Minimal Ivory.
			'basic-grid-12' => array( 'neon', 'glitch' ),        // Neon Cyberpunk.,
			'basic-grid-13' => array( 'tilt', 'glitch' ),  // Holo Foil.,
			'basic-grid-14' => array( 'wipe', 'slide-side' ),  // Swiss Index.,
			'basic-grid-15' => array( 'zoom', 'fade' ),  // Soft Clay.

			// Card grid.
			'card-grid'     => array( 'slide-up', 'flip' ),
			'card-grid-2'   => array( 'circle', 'cube' ),
			'card-grid-3'   => array( 'diamond', 'fade' ),
			'card-grid-4' => array( 'wipe', 'tilt' ),  // Ticket Stub.,
			'card-grid-5' => array( 'fade', 'glitch' ),  // Glass Aurora.,
			'card-grid-6' => array( 'slide-side', 'kenburns' ),  // Editorial Overlap.,

			// List.
			'list-layout'   => array( 'slide-side', 'fade' ),
			'list-layout-2' => array( 'circle', 'tilt' ),        // Circular image.
			'list-layout-3' => array( 'fade', 'wipe' ),

			// CTA.
			'cta-layout'    => array( 'wipe', 'zoom' ),
			'cta-layout-2'  => array( 'split', 'kenburns' ),
			'cta-layout-3'  => array( 'diagonal', 'slide-up' ),
			'cta-layout-4'  => array( 'fade', 'split' ),         // Glassmorphism Dark.
			'cta-layout-5'  => array( 'blinds', 'slide-side' ),  // Bento Editorial.
			'cta-layout-6'  => array( 'kenburns', 'ripple' ),    // Aurora Magazine.

			// Flip.
			'flip-layout'   => array( 'fade', 'zoom' ),
			'flip-layout-2' => array( 'slide-up', 'shutter' ),
			'flip-layout-3' => array( 'diagonal', 'fade' ),
			'flip-layout-4' => array( 'wipe', 'cube' ),
			'flip-layout-5' => array( 'ripple', 'circle' ),

			// Masonry.
			'masonry-grid'   => array( 'fade', 'slide-up' ),
			'masonry-grid-2' => array( 'zoom', 'wipe' ),
			'masonry-grid-3' => array( 'diamond', 'kenburns' ),
			'masonry-grid-4' => array( 'tilt', 'fade' ),  // Pinboard Polaroids.,
			'masonry-grid-5' => array( 'develop', 'zoom' ),  // Noir Reveal.,

			// Gallery.
			'gallery'   => array( 'kenburns', 'circle' ),
			'gallery-2' => array( 'blinds', 'split' ),
			'gallery-3' => array( 'cube', 'fade' ),
			'gallery-4' => array( 'fade', 'zoom' ),  // Museum Frames.,
			'gallery-5' => array( 'glitch', 'neon' ),  // Neon Darkroom.,

			// Showcase.
			'showcase'   => array( 'fade', 'wipe' ),
			'showcase-2' => array( 'kenburns', 'slide-side' ),
			'showcase-3' => array( 'circle', 'split' ),
			'showcase-4' => array( 'zoom', 'fade' ),               // Bento Spotlight.
			'showcase-5' => array( 'wipe', 'kenburns' ),           // Product Stage.
			'showcase-6' => array( 'develop', 'slide-up' ),        // Ambient Cinema.

			// Slider.
			'slider'   => array( 'slide-side', 'fade' ),
			'slider-2' => array( 'cube', 'wipe' ),
			'slider-3' => array( 'zoom', 'slide-up' ),
			'slider-4' => array( 'shutter', 'slide-down' ),     // Neubrutalism Bold.
			'slider-5' => array( 'neon', 'circle' ),            // Aurora UI Dark.
			'slider-6' => array( 'ripple', 'kenburns' ),        // Organic Editorial.
			'slider-7' => array( 'neon', 'zoom' ),                // Prism Coverflow.
			'slider-8' => array( 'develop', 'slide-up' ),         // Card Stack.
			'slider-9' => array( 'kenburns', 'wipe' ),            // Spotlight Hero.
			'slider-10' => array( 'glitch', 'slide-side' ),        // Infinite Marquee.
			'slider-11' => array( 'shutter', 'fade' ),             // Expanding Panels.
			'slider-12' => array( 'tilt', 'circle' ),              // Tilt & Glare.
			'slider-13' => array( 'diamond', 'ripple' ),           // Orbit Ring.
			'slider-14' => array( 'split', 'slide-down' ),         // Stories Reel.

			// Table.
			'table'   => array( 'fade', 'zoom' ),
			'table-2' => array( 'circle', 'slide-up' ),
			'table-3' => array( 'wipe', 'fade' ),
			'table-4' => array( 'glitch', 'neon' ),  // Spec Sheet Dark.,
			'table-5' => array( 'slide-up', 'zoom' ),  // Card Rows.,
			'table-6' => array( 'develop', 'fade' ),  // Ledger Minimal.,

			// Category tabs.
			'category_tabs'   => array( 'fade', 'slide-up' ),
			'category_tabs_2' => array( 'split', 'zoom' ),
			'category_tabs_3' => array( 'diagonal', 'circle' ),

			// Hover Reveal.
			'reveal-list'   => array( 'fade', 'slide-side' ),
			'reveal-list-2' => array( 'glitch', 'neon' ),
			'reveal-list-3' => array( 'wipe', 'slide-up' ),

			// Scroll Story.
			'scroll-story'   => array( 'fade', 'kenburns' ),
			'scroll-story-2' => array( 'kenburns', 'fade' ),
			'scroll-story-3' => array( 'wipe', 'fade' ),

			// Caption overlays.
			'blinds-vertical'        => array( 'blinds', 'fade' ),
			'blocks-zoom-top-left'   => array( 'zoom', 'diagonal' ),
			'book-open-horizontal'   => array( 'split', 'wipe' ),
			'border-reveal-top-left' => array( 'diagonal', 'fade' ),
			'bounce-out-right'       => array( 'slide-down', 'slide-side' ),
			'circle-top-left'        => array( 'circle', 'zoom' ),
			'cube-left'              => array( 'cube', 'slide-side' ),
			'swiper-slide'           => array( 'slide-side', 'wipe' ),
			'liquid-morph'           => array( 'ripple', 'fade' ),
			'neon-glow'              => array( 'neon', 'fade' ),
			'origami-fold'           => array( 'flip', 'diagonal' ),
			'particle-burst'         => array( 'diamond', 'zoom' ),
			'hologram'               => array( 'glitch', 'fade' ),
			'glass-shatter'          => array( 'glitch', 'diamond' ),
			'magnetic-pull'          => array( 'tilt', 'zoom' ),
			'quantum-tunnel'         => array( 'zoom', 'circle' ),
			'fire-ignition'          => array( 'ripple', 'develop' ),
			'matrix-rain'            => array( 'neon', 'shutter' ),
		);
	}

	/**
	 * Fallback pair for unknown modes.
	 *
	 * @return array{0:string,1:string}
	 */
	public static function get_default_pair() {
		return array( 'fade', 'slide-up' );
	}

	/**
	 * Data handed to the React editor (labels + per-mode pairs).
	 *
	 * @return array
	 */
	public static function get_admin_config() {
		return array(
			'effects'      => self::get_effects(),
			'map'          => self::get_effect_map(),
			'defaultPair'  => self::get_default_pair(),
			'defaultIndex' => self::DEFAULT_INDEX,
			'maxIndex'     => self::MAX_INDEX,
		);
	}

	/**
	 * Is the feature switched on (and allowed) for these settings?
	 *
	 * @param array $atts Showcase / shortcode attributes.
	 * @return bool
	 */
	public static function is_enabled( $atts ) {
		if ( empty($atts['image_hover_swap']) || 'yes' !== $atts['image_hover_swap'] ) {
			return false;
		}
		return class_exists('PRODDISP_Loader') && PRODDISP_Loader::is_pro_active();
	}

	/**
	 * Resolve the effect key for a showcase.
	 *
	 * Accepts 'style-1' / 'style-2' (picks from the mode's pair) or a raw
	 * effect key such as 'circle' (handy for shortcode users).
	 *
	 * @param array $atts Showcase / shortcode attributes.
	 * @return string
	 */
	public static function resolve_effect( $atts ) {
		$choice  = isset($atts['image_hover_swap_effect']) ? sanitize_key($atts['image_hover_swap_effect']) : 'style-1';
		$effects = self::get_effects();

		if ( isset($effects[ $choice ]) ) {
			return $choice;
		}

		$mode = isset($atts['proddisp_layout_mode']) ? (string) $atts['proddisp_layout_mode'] : '';
		$map  = self::get_effect_map();
		$pair = isset($map[ $mode ]) ? $map[ $mode ] : self::get_default_pair();

		return ( 'style-2' === $choice ) ? $pair[1] : $pair[0];
	}

	/**
	 * Gallery position (1-based) to show on hover.
	 *
	 * @param array $atts Showcase / shortcode attributes.
	 * @return int
	 */
	public static function get_index( $atts ) {
		$index = isset($atts['image_hover_swap_index']) ? absint($atts['image_hover_swap_index']) : self::DEFAULT_INDEX;
		if ( $index < 1 ) {
			$index = self::DEFAULT_INDEX;
		}
		return min($index, self::MAX_INDEX);
	}

	/**
	 * CSS classes to add to the showcase container.
	 *
	 * @param array $atts Showcase / shortcode attributes.
	 * @return string[]
	 */
	public static function get_container_classes( $atts ) {
		if ( ! self::is_enabled($atts) ) {
			return array();
		}
		return array( 'wcps-hs', 'wcps-hs-fx-' . self::resolve_effect($atts) );
	}

	/**
	 * Pick the hover attachment for a product.
	 *
	 * Uses the requested gallery position. If that slot is missing or is the
	 * same file as the main image, falls back to the nearest other gallery
	 * image so the swap still shows something different.
	 *
	 * @param WC_Product $product Product.
	 * @param int        $index   1-based gallery position.
	 * @return int Attachment ID, or 0 when the product has no usable gallery image.
	 */
	public static function get_hover_attachment_id( $product, $index ) {
		if ( ! $product || ! is_callable(array( $product, 'get_gallery_image_ids' )) ) {
			return 0;
		}

		$main_id = (int) $product->get_image_id();
		$gallery = array_values(array_filter(array_map('absint', (array) $product->get_gallery_image_ids())));
		$gallery = array_values(array_filter($gallery, function ( $id ) use ( $main_id ) {
			return $id !== $main_id;
		}));

		if ( empty($gallery) ) {
			return 0;
		}

		// Re-index against the raw gallery so "gallery image 2" means what the
		// merchant sees in the product editor, even when #1 equals the main image.
		$raw = array_values(array_map('absint', (array) $product->get_gallery_image_ids()));
		if ( isset($raw[ $index - 1 ]) && $raw[ $index - 1 ] && $raw[ $index - 1 ] !== $main_id ) {
			return $raw[ $index - 1 ];
		}

		// Fallback: closest available distinct gallery image.
		$fallback = min($index, count($gallery)) - 1;
		return $gallery[ max(0, $fallback) ];
	}

	/**
	 * Begin wrapping product images for a layout render.
	 *
	 * @param array        $atts     Showcase / shortcode attributes.
	 * @param WC_Product[] $products Products about to be rendered.
	 * @return bool Whether swapping is active (pass to stop()).
	 */
	public static function start( $atts, $products ) {
		if ( ! self::is_enabled($atts) || empty($products) ) {
			return false;
		}

		$index = self::get_index($atts);
		foreach ( (array) $products as $product ) {
			if ( ! $product instanceof WC_Product ) {
				continue;
			}
			$main_id = (int) $product->get_image_id();
			if ( ! $main_id || isset(self::$map[ $main_id ]) ) {
				continue;
			}
			$hover_id = self::get_hover_attachment_id($product, $index);
			if ( $hover_id ) {
				self::$map[ $main_id ] = $hover_id;
			}
		}

		if ( 0 === self::$depth ) {
			add_filter('wp_get_attachment_image', array( __CLASS__, 'filter_attachment_image' ), 20, 5);
		}
		self::$depth++;

		if ( class_exists('PRODDISP_Assets') ) {
			PRODDISP_Assets::get_instance()->enqueue_hover_swap_assets();
		}

		return true;
	}

	/**
	 * Stop wrapping images.
	 *
	 * @param bool $started Return value of start().
	 */
	public static function stop( $started ) {
		if ( ! $started ) {
			return;
		}
		self::$depth = max(0, self::$depth - 1);
		if ( 0 === self::$depth ) {
			remove_filter('wp_get_attachment_image', array( __CLASS__, 'filter_attachment_image' ), 20);
			self::$map = array();
		}
	}

	/**
	 * Wrap a product's main image with its hover image.
	 *
	 * @param string       $html          Image HTML.
	 * @param int          $attachment_id Attachment ID.
	 * @param string|int[] $size          Requested size.
	 * @param bool         $icon          Whether treated as icon.
	 * @param array        $attr          Attributes.
	 * @return string
	 */
	public static function filter_attachment_image( $html, $attachment_id, $size, $icon = false, $attr = array() ) {
		$attachment_id = (int) $attachment_id;

		if ( self::$rendering || empty($html) || ! isset(self::$map[ $attachment_id ]) ) {
			return $html;
		}

		self::$rendering = true;

		$class      = isset($attr['class']) && is_string($attr['class']) ? $attr['class'] : '';
		$hover_html = wp_get_attachment_image(
			self::$map[ $attachment_id ],
			$size,
			false,
			array(
				'class'       => trim($class . ' wcps-hs-img'),
				'alt'         => '',
				'aria-hidden' => 'true',
				'loading'     => 'lazy',
				'decoding'    => 'async',
			)
		);

		self::$rendering = false;

		if ( empty($hover_html) ) {
			return $html;
		}

		// Tag the main image so the CSS can address it independently.
		$main_html = preg_replace('/^<img\b([^>]*?)\bclass="([^"]*)"/i', '<img$1class="$2 wcps-hs-main"', $html, 1, $count);
		if ( ! $count ) {
			$main_html = preg_replace('/^<img\b/i', '<img class="wcps-hs-main"', $html, 1);
		}

		return '<span class="wcps-hs-stage">' . $main_html . $hover_html . '</span>';
	}
}
