<?php
/**
 * Hover Reveal layout for WC Product Display (Free Version).
 *
 * A typographic product index: each product is a full-width row, and hovering
 * or focusing a row reveals its image (floating next to the cursor, or in a
 * side panel for Style 3). The same markup serves all three styles.
 *
 * @package Product_Display.
 */

// Exit if accessed directly.
if ( ! defined('ABSPATH') ) {
	exit;
}

/**
 * Class PRODDISP_Reveal.
 */
class PRODDISP_Reveal extends PRODDISP_Layout_Base {
	/**
	 * Render the Hover Reveal layout.
	 *
	 * @param array $products WooCommerce product objects.
	 * @return string HTML output.
	 */
	public function render( $products ) {
		// Base CSS (Style 1 + shared) and the cursor-follow engine.
		PRODDISP_Assets::get_instance()->enqueue_reveal_assets();

		$pro_result = $this->handle_pro_layout_mode('reveal-list-2', 'PRODDISP_PRO_Reveal', 'reveal-list-locked-style-2.gif', $products);
		if ( $pro_result !== false ) {
			return $pro_result;
		}

		$pro_result = $this->handle_pro_layout_mode('reveal-list-3', 'PRODDISP_PRO_Reveal', 'reveal-list-locked-style-3.gif', $products);
		if ( $pro_result !== false ) {
			return $pro_result;
		}

		return $this->render_markup($products, 'product-display');
	}

	/**
	 * Build the layout markup. Shared by the free and the Pro class so the
	 * three styles render identical HTML.
	 *
	 * @param array  $products    WooCommerce product objects.
	 * @param string $text_domain Text domain for translatable strings.
	 * @return string HTML output.
	 */
	public function render_markup( $products, $text_domain = 'product-display' ) {
		if ( empty($products) ) {
			return '<p class="wcps-no-products">' . esc_html__('No products found.', $text_domain) . '</p>';
		}

		$mode = ! empty($this->settings['proddisp_layout_mode']) ? $this->settings['proddisp_layout_mode'] : 'reveal-list';
		$variant = ( 'reveal-list-3' === $mode ) ? 'split' : 'float';

		$config = array(
			'mode'    => $mode,
			'variant' => $variant,
			'i18n'    => array(
				'preview' => __('Product preview', $text_domain),
			),
		);

		$rows = '';
		$floats = '';
		$index = 0;
		foreach ( $products as $product ) {
			$rows .= $this->render_row($product, $index, $text_domain);
			$floats .= $this->render_float_item($product, $index);
			$index++;
		}

		$output = '<div class="wcps-reveal" data-wcps-reveal="' . esc_attr(wp_json_encode($config)) . '">';
		$output .= '<div class="wcps-reveal-stage">';
		$output .= '<ol class="wcps-reveal-list">' . $rows . '</ol>';
		$output .= '<div class="wcps-reveal-float" aria-hidden="true"><div class="wcps-reveal-float-inner">' . $floats . '</div></div>';
		$output .= '</div>';
		$output .= '</div>';

		return $output;
	}

	/**
	 * Image markup for a product at the large size.
	 *
	 * @param Product_Display $product Product.
	 * @param string          $class   Image class.
	 * @param string          $loading Loading attribute.
	 * @return string
	 */
	private function get_image( $product, $class, $loading ) {
		$size = ! empty($this->settings['image_size']) ? $this->settings['image_size'] : 'woocommerce_single';
		if ( 'woocommerce_thumbnail' === $size ) {
			$size = 'woocommerce_single';
		}

		$alt = get_post_meta($product->get_image_id(), '_wp_attachment_image_alt', true);
		if ( empty($alt) ) {
			$alt = $product->get_name();
		}

		$attrs = array(
			'class'    => $class,
			'alt'      => $alt,
			'loading'  => $loading,
			'decoding' => 'async',
		);

		if ( $product->get_image_id() ) {
			return wp_get_attachment_image($product->get_image_id(), $size, false, $attrs);
		}
		return $product->get_image($size, $attrs);
	}

	/**
	 * One stacked image of the floating card / side panel.
	 *
	 * @param Product_Display $product Product.
	 * @param int             $index   Zero based index.
	 * @return string
	 */
	private function render_float_item( $product, $index ) {
		return '<figure class="wcps-reveal-float-item" data-index="' . esc_attr($index) . '">'
			. $this->get_image($product, 'wcps-reveal-float-image', 0 === $index ? 'eager' : 'lazy')
			. '</figure>';
	}

	/**
	 * Render one index row.
	 *
	 * @param Product_Display $product     Product.
	 * @param int             $index       Zero based index.
	 * @param string          $text_domain Text domain.
	 * @return string
	 */
	private function render_row( $product, $index, $text_domain ) {
		$product_id = $product->get_id();
		$permalink = get_permalink($product_id);
		$name = $product->get_name();
		$number = $index < 9 ? '0' . ( $index + 1 ) : (string) ( $index + 1 );

		$output = '<li class="wcps-reveal-row" data-index="' . esc_attr($index) . '" itemscope itemtype="https://schema.org/Product">';
		$output .= '<meta itemprop="url" content="' . esc_url($permalink) . '">';
		if ( $product->get_sku() ) {
			$output .= '<meta itemprop="sku" content="' . esc_attr($product->get_sku()) . '">';
		}

		$output .= '<span class="wcps-reveal-index" aria-hidden="true">' . esc_html($number) . '</span>';

		// Inline thumbnail: shown on touch and narrow containers only.
		$output .= '<a class="wcps-reveal-thumb" href="' . esc_url($permalink) . '" tabindex="-1" aria-hidden="true">'
			. $this->get_image($product, 'wcps-reveal-thumb-image', 'lazy') . '</a>';

		// Name + meta.
		$output .= '<div class="wcps-reveal-main">';
		if ( ! isset($this->settings['show_title']) || 'yes' === $this->settings['show_title'] ) {
			$output .= '<h2 class="wcps-reveal-name" itemprop="name"><a href="' . esc_url($permalink) . '">'
				. '<span class="wcps-reveal-name-track">'
				. '<span class="wcps-reveal-name-text">' . esc_html($name) . '</span>'
				. '<span class="wcps-reveal-name-text wcps-reveal-name-dup" aria-hidden="true">' . esc_html($name) . '</span>'
				. '</span></a></h2>';
		} else {
			$output .= '<a class="wcps-reveal-name-link" href="' . esc_url($permalink) . '"><span class="screen-reader-text">' . esc_html($name) . '</span></a>';
		}

		$meta = '';
		$terms = get_the_terms($product_id, 'product_cat');
		if ( $terms && ! is_wp_error($terms) ) {
			$term = reset($terms);
			$meta .= '<span class="wcps-reveal-cat">' . esc_html($term->name) . '</span>';
		}
		if ( isset($this->settings['show_rating']) && 'yes' === $this->settings['show_rating'] && wc_review_ratings_enabled() && $product->get_rating_count() > 0 ) {
			$meta .= '<span class="wcps-reveal-rating wcps-product-rating" itemprop="aggregateRating" itemscope itemtype="https://schema.org/AggregateRating">'
				. '<meta itemprop="ratingValue" content="' . esc_attr($product->get_average_rating()) . '">'
				. '<meta itemprop="reviewCount" content="' . esc_attr($product->get_rating_count()) . '">'
				. wc_get_rating_html($product->get_average_rating())
				. '</span>';
		}
		if ( '' !== $meta ) {
			$output .= '<div class="wcps-reveal-meta">' . $meta . '</div>';
		}
		$output .= '</div>';

		// Price.
		if ( ! isset($this->settings['show_price']) || 'yes' === $this->settings['show_price'] ) {
			$output .= '<div class="wcps-reveal-price wcps-product-price" itemprop="offers" itemscope itemtype="https://schema.org/Offer">'
				. '<meta itemprop="price" content="' . esc_attr($product->get_price()) . '">'
				. '<meta itemprop="priceCurrency" content="' . esc_attr(get_woocommerce_currency()) . '">'
				. '<meta itemprop="availability" content="' . ( $product->is_in_stock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock' ) . '">'
				. $product->get_price_html()
				. '</div>';
		}

		// Description + actions (row end; Style 3 expands them under the name).
		$desc_html = '';
		if ( isset($this->settings['show_description']) && 'yes' === $this->settings['show_description'] ) {
			$excerpt = $product->get_short_description();
			if ( empty($excerpt) ) {
				$excerpt = $product->get_description();
			}
			if ( ! empty($excerpt) ) {
				$words = ! empty($this->settings['excerpt_length']) ? (int) $this->settings['excerpt_length'] : 15;
				$desc_html = '<p class="wcps-reveal-desc wcps-product-description-content" itemprop="description">'
					. esc_html(wp_trim_words(wp_strip_all_tags($excerpt), $words, '...')) . '</p>';
			}
		}

		$actions_html = $this->render_product_actions($product);
		$has_actions = false !== strpos($actions_html, '<a ');

		if ( '' !== $desc_html || $has_actions ) {
			$output .= '<div class="wcps-reveal-extra"><div class="wcps-reveal-extra-inner">';
			$output .= $desc_html;
			if ( $has_actions ) {
				$output .= '<div class="wcps-reveal-actions">' . $actions_html . '</div>';
			}
			$output .= '</div></div>';
		}

		$output .= '</li>';
		return $output;
	}
}
