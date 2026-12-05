<?php
/**
 * Scroll Story layout for WC Product Display (Free Version).
 *
 * Style 1 (Classic Story) is free. Styles 2 and 3 are Pro and are rendered by
 * PRODDISP_PRO_Story, which reuses render_markup() so the markup is identical
 * across the three styles (they differ by CSS and by the mode the JS reads).
 *
 * @package Product_Display.
 */

// Exit if accessed directly.
if ( ! defined('ABSPATH') ) {
	exit;
}

/**
 * Class PRODDISP_Story.
 *
 * Each product is a chapter. A sticky visual shows the image of the chapter in
 * view; wcps-story.js (IntersectionObserver, no scroll-jacking) switches it.
 */
class PRODDISP_Story extends PRODDISP_Layout_Base {

	/**
	 * Known modes of this layout.
	 *
	 * @var string[]
	 */
	const MODES = array( 'scroll-story', 'scroll-story-2', 'scroll-story-3' );

	/**
	 * Render the Scroll Story layout.
	 *
	 * @param array $products WooCommerce product objects.
	 * @return string HTML output.
	 */
	public function render( $products ) {
		// Free CSS (base + Style 1) and the engine.
		PRODDISP_Assets::get_instance()->enqueue_story_assets();

		$pro_result = $this->handle_pro_layout_mode('scroll-story-2', 'PRODDISP_PRO_Story', 'scroll-story-locked-style-2.gif', $products);
		if ( $pro_result !== false ) {
			return $pro_result;
		}

		$pro_result = $this->handle_pro_layout_mode('scroll-story-3', 'PRODDISP_PRO_Story', 'scroll-story-locked-style-3.gif', $products);
		if ( $pro_result !== false ) {
			return $pro_result;
		}

		return $this->render_markup($products);
	}

	/**
	 * Build the story markup. Shared by the free (Style 1) and Pro (Styles 2-3) classes.
	 *
	 * @param array $products WooCommerce product objects.
	 * @return string HTML output.
	 */
	public function render_markup( $products ) {
		if ( empty($products) ) {
			return '<p class="wcps-no-products">' . esc_html__('No products found.', 'product-display') . '</p>';
		}

		$products = array_values($products);
		$count    = count($products);
		$mode     = isset($this->settings['proddisp_layout_mode']) ? sanitize_key($this->settings['proddisp_layout_mode']) : 'scroll-story';
		if ( ! in_array($mode, self::MODES, true) ) {
			$mode = 'scroll-story';
		}

		$config = array(
			'mode' => $mode,
			'i18n' => array(
				/* translators: 1: chapter number, 2: product name. */
				'goto'     => __('Go to chapter %1$s: %2$s', 'product-display'),
				/* translators: 1: current chapter, 2: total chapters. */
				'of'       => __('%1$s of %2$s', 'product-display'),
				'chapters' => __('Chapters', 'product-display'),
			),
		);

		$align = isset($this->settings['text_align']) ? sanitize_key($this->settings['text_align']) : '';

		$out  = sprintf(
			'<div class="wcps-story wcps-story--%1$s" data-wcps-story="%2$s"%3$s style="--story-count:%4$d" role="region" aria-label="%5$s">',
			esc_attr($mode),
			esc_attr(wp_json_encode($config)),
			in_array($align, array( 'left', 'center', 'right' ), true) ? ' data-align="' . esc_attr($align) . '"' : '',
			$count,
			esc_attr__('Product story', 'product-display')
		);
		$out .= '<div class="wcps-story-layout">';

		// Sticky visual: every product image stacked, the active one is shown.
		$out .= '<div class="wcps-story-visual" aria-hidden="true"><div class="wcps-story-frame">';
		foreach ( $products as $i => $product ) {
			$out .= '<div class="wcps-story-img' . ( 0 === $i ? ' is-active' : '' ) . '" data-index="' . (int) $i . '">'
				. $this->story_image($product, 'wcps-story-img-el', 0 === $i ? 'eager' : 'lazy', '(min-width: 760px) 50vw, 100vw', '')
				. '</div>';
		}
		$out .= '</div>';
		$out .= '<div class="wcps-story-meter"><span class="wcps-story-count">'
			. '<span class="wcps-story-count-cur">' . esc_html($this->pad(1)) . '</span>'
			. '<span class="wcps-story-count-sep">/</span>'
			. '<span class="wcps-story-count-tot">' . esc_html($this->pad($count)) . '</span></span>'
			. '<span class="wcps-story-bar"><span class="wcps-story-bar-fill"></span></span></div>';
		$out .= '</div>';

		// Progress rail: one button per chapter.
		$out .= '<nav class="wcps-story-rail" aria-label="' . esc_attr__('Chapters', 'product-display') . '"><ol class="wcps-story-dots">';
		foreach ( $products as $i => $product ) {
			$out .= '<li class="wcps-story-dot-item"><button type="button" class="wcps-story-dot' . ( 0 === $i ? ' is-active' : '' ) . '" data-index="' . (int) $i . '"'
				. ( 0 === $i ? ' aria-current="step"' : '' )
				. ' aria-label="' . esc_attr(sprintf(
					/* translators: 1: chapter number, 2: product name. */
					__('Go to chapter %1$s: %2$s', 'product-display'),
					$i + 1,
					$product->get_name()
				)) . '"><span class="wcps-story-dot-num" aria-hidden="true">' . esc_html($this->pad($i + 1)) . '</span></button></li>';
		}
		$out .= '</ol><span class="wcps-story-track" aria-hidden="true"><span class="wcps-story-fill"></span></span></nav>';

		// Chapters.
		$out .= '<div class="wcps-story-chapters">';
		foreach ( $products as $i => $product ) {
			$out .= $this->render_chapter($product, $i, $count);
		}
		$out .= '</div>';

		$out .= '</div></div>';

		return $out;
	}

	/**
	 * Render one chapter.
	 *
	 * @param WC_Product $product Product.
	 * @param int        $index   Zero-based index.
	 * @param int        $count   Total chapters.
	 * @return string
	 */
	private function render_chapter( $product, $index, $count ) {
		$permalink = get_permalink($product->get_id());

		$out  = '<article class="wcps-story-chapter' . ( 0 === $index ? ' is-active' : '' ) . '" data-index="' . (int) $index . '" itemscope itemtype="https://schema.org/Product">';
		$out .= '<meta itemprop="name" content="' . esc_attr($product->get_name()) . '">';
		$out .= '<meta itemprop="url" content="' . esc_url($permalink) . '">';
		if ( $product->get_sku() ) {
			$out .= '<meta itemprop="sku" content="' . esc_attr($product->get_sku()) . '">';
		}
		$image_url = $product->get_image_id() ? wp_get_attachment_image_url($product->get_image_id(), 'woocommerce_single') : '';
		if ( $image_url ) {
			$out .= '<meta itemprop="image" content="' . esc_url($image_url) . '">';
		}

		$out .= '<div class="wcps-story-card">';
		// Inline image: only shown on narrow containers / reduced motion.
		$out .= '<div class="wcps-story-inline">' . $this->story_image($product, 'wcps-story-inline-img', 'lazy', '(min-width: 760px) 50vw, 100vw', null) . '</div>';
		$out .= '<div class="wcps-story-eyebrow"><span class="wcps-story-num">' . esc_html($this->pad($index + 1)) . '</span>'
			. '<span class="wcps-story-of">' . esc_html(sprintf(
				/* translators: 1: current chapter, 2: total chapters. */
				__('%1$s of %2$s', 'product-display'),
				$this->pad($index + 1),
				$this->pad($count)
			)) . '</span></div>';
		$out .= $this->render_product_content($product);
		$out .= '<div class="wcps-story-actions">' . $this->render_product_actions($product) . '</div>';
		$out .= '</div></article>';

		return $out;
	}

	/**
	 * Product image (or placeholder).
	 *
	 * @param WC_Product  $product Product.
	 * @param string      $class   CSS class.
	 * @param string      $loading eager|lazy.
	 * @param string      $sizes   Sizes attribute.
	 * @param string|null $alt     Alt text; '' = decorative; null = image alt or product name.
	 * @return string
	 */
	private function story_image( $product, $class, $loading, $sizes, $alt = null ) {
		$size = isset($this->settings['image_size']) && '' !== $this->settings['image_size'] ? $this->settings['image_size'] : 'woocommerce_thumbnail';
		if ( 'woocommerce_thumbnail' === $size ) {
			$size = 'woocommerce_single';
		}

		$image_id = $product->get_image_id();
		if ( $image_id ) {
			if ( null === $alt ) {
				$alt = get_post_meta($image_id, '_wp_attachment_image_alt', true);
				if ( empty($alt) ) {
					$alt = $product->get_name();
				}
			}
			return wp_get_attachment_image($image_id, $size, false, array(
				'class'    => $class,
				'loading'  => $loading,
				'decoding' => 'async',
				'alt'      => $alt,
				'sizes'    => $sizes,
			));
		}

		return wc_placeholder_img($size, array(
			'class' => $class,
			'alt'   => null === $alt ? $product->get_name() : $alt,
		));
	}

	/**
	 * Zero-pad a number to two digits.
	 *
	 * @param int $num Number.
	 * @return string
	 */
	private function pad( $num ) {
		return $num < 10 ? '0' . $num : (string) $num;
	}
}
