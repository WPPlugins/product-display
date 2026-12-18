<?php
/**
 * Store Templates: public helper functions for template files and developers.
 *
 * @package Product_Display
 */

// Exit if accessed directly.
if ( ! defined('ABSPATH') ) {
	exit;
}

if ( ! function_exists('proddisp_register_store_template') ) {
	/**
	 * Register a store template. Call inside the
	 * `proddisp_register_store_templates` action.
	 *
	 * @param string $page_type   shop|cart|checkout (or a registered custom type).
	 * @param string $template_id Unique id within the page type.
	 * @param array  $args        See PRODDISP_Store_Template_Registry::register().
	 * @return bool
	 */
	function proddisp_register_store_template( $page_type, $template_id, $args ) {
		return PRODDISP_Store_Template_Registry::get_instance()->register($page_type, $template_id, $args);
	}
}

/**
 * Resolved context of the page being rendered, or of a page type.
 *
 * @param string|null $page_type Page type; null = page being rendered.
 * @return array|null { page_type, template_id, template, product_layout, options, is_preview }
 */
function proddisp_store_context( $page_type = null ) {
	return PRODDISP_Store_Templates::get_instance()->get_current($page_type);
}

/**
 * Whether a store template is active for a page type.
 *
 * @param string $page_type Page type.
 * @return bool
 */
function proddisp_store_is_active( $page_type ) {
	return (bool) PRODDISP_Store_Template_Settings::get_instance()->resolve($page_type);
}

/**
 * Read an option of the active template.
 *
 * @param string      $key       Option key.
 * @param mixed       $fallback  Value when unset.
 * @param string|null $page_type Page type; null = page being rendered.
 * @return mixed
 */
function proddisp_store_option( $key, $fallback = null, $page_type = null ) {
	$context = proddisp_store_context($page_type);
	return ( $context && array_key_exists($key, $context['options']) ) ? $context['options'][ $key ] : $fallback;
}

/**
 * Open the page (theme header, block theme header or blank canvas).
 *
 * @param string $name Header name for classic themes.
 */
function proddisp_store_get_header( $name = '' ) {
	PRODDISP_Store_Template_Renderer::get_header($name);
}

/**
 * Close the page opened by proddisp_store_get_header().
 *
 * @param string $name Footer name for classic themes.
 */
function proddisp_store_get_footer( $name = '' ) {
	PRODDISP_Store_Template_Renderer::get_footer($name);
}

/**
 * Load a part of the current template (theme override aware).
 *
 * @param string $file Relative file, e.g. "parts/toolbar.php".
 * @param array  $args Variables available as $args in the part.
 * @return bool Whether a file was loaded.
 */
function proddisp_store_template_part( $file, $args = array() ) {
	return PRODDISP_Store_Template_Renderer::part($file, $args);
}

/**
 * Print the shop's product area (built-in card loop or saved layout).
 */
function proddisp_store_render_products() {
	PRODDISP_Store_Template_Renderer::render_shop_products();
}

/**
 * Print products with the chosen saved layout.
 *
 * @param WC_Product[] $products  Products.
 * @param string|null  $page_type Page type; null = page being rendered.
 * @return bool False when the template should print its own markup.
 */
function proddisp_store_render_product_list( $products, $page_type = null ) {
	return PRODDISP_Store_Template_Renderer::render_product_list($products, proddisp_store_context($page_type));
}

/**
 * Whether products render with a saved layout rather than the template card.
 *
 * @param string|null $page_type Page type; null = page being rendered.
 * @return bool
 */
function proddisp_store_uses_showcase( $page_type = null ) {
	return PRODDISP_Store_Template_Renderer::uses_showcase(proddisp_store_context($page_type));
}

/**
 * Whether a page renders its products with a Product Display layout style.
 *
 * @param string|null $page_type Page type (default: current page).
 * @return bool
 */
function proddisp_store_uses_layout( $page_type = null ) {
	return PRODDISP_Store_Template_Renderer::uses_layout(proddisp_store_context($page_type));
}

/**
 * Print the sidebar of the current shop template (position/content from its options).
 */
function proddisp_store_sidebar() {
	PRODDISP_Store_Template_Renderer::render_sidebar();
}

/**
 * Sidebar position of the current shop template: none, left or right.
 *
 * @return string
 */
function proddisp_store_sidebar_position() {
	return PRODDISP_Store_Template_Renderer::sidebar_position();
}

/**
 * Print the breadcrumb in the template's style.
 */
function proddisp_store_breadcrumb() {
	PRODDISP_Store_Template_Renderer::render_breadcrumb();
}

/**
 * Escaped inline style (CSS custom properties) for a template's root element.
 *
 * @return string
 */
function proddisp_store_wrapper_style() {
	return PRODDISP_Store_Template_Renderer::wrapper_style();
}

/**
 * Apply the shop toolbar options (result count, sorting) before
 * `woocommerce_before_shop_loop` runs.
 */
function proddisp_store_prepare_shop_toolbar() {
	if ( ! proddisp_store_option('show_result_count', true) ) {
		remove_action('woocommerce_before_shop_loop', 'woocommerce_result_count', 20);
	}
	if ( ! proddisp_store_option('show_sorting', true) ) {
		remove_action('woocommerce_before_shop_loop', 'woocommerce_catalog_ordering', 30);
	}
}

/**
 * Product categories for a shop header (chips, bubbles, collages).
 *
 * On a category that has sub-categories, its children are returned;
 * otherwise the top-level categories. The "Uncategorized" default is skipped.
 *
 * @param array $args { number: int (default 12), with_images: bool }.
 * @return array[] { id, name, link, count, image (URL or ''), active }
 */
function proddisp_store_category_items( $args = array() ) {
	$args = wp_parse_args(
		$args,
		array(
			'number'      => 12,
			'with_images' => true,
		)
	);

	$parent  = 0;
	$current = is_product_category() ? get_queried_object() : null;
	if ( $current instanceof WP_Term ) {
		$children = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'parent'     => $current->term_id,
				'hide_empty' => true,
				'fields'     => 'ids',
				'number'     => 1,
			)
		);
		$parent = ( ! is_wp_error($children) && $children ) ? (int) $current->term_id : 0;
	}

	$terms = get_terms(
		array(
			'taxonomy'   => 'product_cat',
			'parent'     => $parent,
			'hide_empty' => true,
			'number'     => max(1, absint($args['number'])),
			'orderby'    => 'menu_order',
		)
	);
	if ( is_wp_error($terms) || ! is_array($terms) ) {
		return array();
	}

	$default = absint(get_option('default_product_cat'));
	$items   = array();
	foreach ( $terms as $term ) {
		if ( ! ( $term instanceof WP_Term ) || (int) $term->term_id === $default ) {
			continue;
		}
		$link = get_term_link($term);
		if ( is_wp_error($link) ) {
			continue;
		}
		$image = '';
		if ( $args['with_images'] ) {
			$thumb_id = absint(get_term_meta($term->term_id, 'thumbnail_id', true));
			$image    = $thumb_id ? (string) wp_get_attachment_image_url($thumb_id, 'woocommerce_thumbnail') : '';
		}
		$items[] = array(
			'id'     => (int) $term->term_id,
			'name'   => $term->name,
			'link'   => $link,
			'count'  => (int) $term->count,
			'image'  => $image,
			'active' => $current instanceof WP_Term && (int) $current->term_id === (int) $term->term_id,
		);
	}

	/**
	 * Filter the categories shown in a store template header.
	 *
	 * @param array[] $items Items.
	 * @param array   $args  Arguments.
	 */
	return (array) apply_filters('proddisp_store_category_items', $items, $args);
}

/**
 * Number of products of the current shop / category page (all pages).
 *
 * @return int
 */
function proddisp_store_product_count() {
	global $wp_query;
	return ( $wp_query instanceof WP_Query ) ? (int) $wp_query->found_posts : 0;
}

/**
 * URL of the shop page ("All" link in category navigation).
 *
 * @return string
 */
function proddisp_store_shop_url() {
	return function_exists('wc_get_page_permalink') ? (string) wc_get_page_permalink('shop') : home_url('/');
}
