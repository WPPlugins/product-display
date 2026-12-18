<?php
/**
 * Filter Layout Class for StoreDisplay.
 *
 * Renders universal product filter facets for standalone shortcodes or auto-injections.
 *
 * @package Product_Display
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once PRODDISP_PLUGIN_DIR . 'inc/base/class-proddisp-layout-base.php';

class PRODDISP_Filter extends PRODDISP_Layout_Base {

	public function render( $products = array() ) {
		$settings = $this->settings;
		$mode     = isset( $settings['proddisp_layout_mode'] ) ? $settings['proddisp_layout_mode'] : 'vertical-filter';
		$filter_id = ! empty( $settings['id'] ) ? $settings['id'] : uniqid( 'filter_' );

		// Target & Exclude parameters
		$exclude_showcases = isset( $settings['filter_exclude_showcases'] ) ? (array) $settings['filter_exclude_showcases'] : array();
		$target_showcases  = isset( $settings['filter_target_showcases'] ) ? (array) $settings['filter_target_showcases'] : array();
		$include_shop      = ! empty( $settings['filter_include_shop_page'] ) && $settings['filter_include_shop_page'] !== 'no' ? 'yes' : 'no';

		// Classes
		$wrapper_classes = array(
			'wcps-filter-wrapper',
			'wcps-filter-mode-' . sanitize_html_class( $mode ),
			'wcps-filter-' . sanitize_html_class( $filter_id ),
		);

		// Filter styling CSS variables
		$accent = ! empty( $settings['filter_accent_color'] ) ? $settings['filter_accent_color'] : '#0170B9';
		$bg     = ! empty( $settings['filter_bg_color'] ) ? $settings['filter_bg_color'] : '#ffffff';
		$border = ! empty( $settings['filter_border_color'] ) ? $settings['filter_border_color'] : '#e2e8f0';
		$text   = ! empty( $settings['filter_text_color'] ) ? $settings['filter_text_color'] : '#1e293b';
		$hover  = ! empty( $settings['filter_hover_color'] ) ? $settings['filter_hover_color'] : $accent;
		$radius = ! empty( $settings['filter_radius'] ) ? $settings['filter_radius'] : '8px';
		if ( is_numeric( $radius ) ) {
			$radius .= 'px';
		}

		$inline_style = sprintf(
			'--wcps-filter-accent: %s; --wcps-filter-bg: %s; --wcps-filter-border: %s; --wcps-filter-text: %s; --wcps-filter-hover: %s; --wcps-filter-radius: %s;',
			esc_attr( $accent ),
			esc_attr( $bg ),
			esc_attr( $border ),
			esc_attr( $text ),
			esc_attr( $hover ),
			esc_attr( $radius )
		);

		ob_start();
		?>
		<div 
			id="wcps-filter-<?php echo esc_attr( $filter_id ); ?>" 
			class="<?php echo esc_attr( implode( ' ', $wrapper_classes ) ); ?>" 
			style="<?php echo esc_attr( $inline_style ); ?>"
			data-filter-id="<?php echo esc_attr( $filter_id ); ?>"
			data-exclude-showcases="<?php echo esc_attr( wp_json_encode( $exclude_showcases ) ); ?>"
			data-target-showcases="<?php echo esc_attr( wp_json_encode( $target_showcases ) ); ?>"
			data-include-shop="<?php echo esc_attr( $include_shop ); ?>"
		>
			<!-- Mobile Toggle Trigger (visible on small viewports) -->
			<div class="wcps-filter-mobile-toggle">
				<?php
				$active_rating = 0;
				if ( isset( $_GET['rating_filter'] ) && is_numeric( $_GET['rating_filter'] ) ) {
					$active_rating = absint( $_GET['rating_filter'] );
				} elseif ( isset( $_GET['wcps_rating'] ) && is_numeric( $_GET['wcps_rating'] ) ) {
					$active_rating = absint( $_GET['wcps_rating'] );
				}
				$has_active = ( $active_rating > 0 ) || ! empty( $_GET['min_price'] ) || ! empty( $_GET['max_price'] ) || ! empty( $_GET['wcps_category'] ) || ! empty( $_GET['product_cat'] );
				?>
				<button type="button" class="wcps-btn-mobile-filter">
					<i class="fas fa-sliders-h"></i>
					<span><?php esc_html_e( 'Filter Products', 'product-display' ); ?></span>
					<span class="wcps-filter-active-count" style="<?php echo $has_active ? '' : 'display:none;'; ?>"><?php echo $active_rating > 0 ? '1' : '0'; ?></span>
				</button>
			</div>

			<div class="wcps-filter-container">
				<!-- Header / Active Filters & Clear All -->
				<div class="wcps-filter-header">
					<div class="wcps-filter-title-wrap">
						<i class="fas fa-filter"></i>
						<h4><?php echo esc_html( ! empty( $settings['name'] ) ? $settings['name'] : __( 'Filters', 'product-display' ) ); ?></h4>
					</div>
					<button type="button" class="wcps-btn-clear-all" style="<?php echo $has_active ? '' : 'display: none;'; ?>">
						<?php echo esc_html( ! empty( $settings['filter_clear_all_text'] ) ? $settings['filter_clear_all_text'] : __( 'Clear All', 'product-display' ) ); ?>
					</button>
				</div>

				<!-- Active Filter Chips / Pills -->
				<div class="wcps-filter-active-chips" style="<?php echo $has_active ? '' : 'display: none;'; ?>">
					<div class="wcps-chips-list">
						<?php if ( $active_rating > 0 ) : ?>
							<span class="wcps-chip"><?php echo esc_html( $active_rating ); ?>★ &amp; above <button type="button" class="wcps-chip-remove" data-type="rating">&times;</button></span>
						<?php endif; ?>
					</div>
				</div>

				<!-- Facets List -->
				<div class="wcps-filter-facets">

					<!-- 1. Sort By Facet -->
					<?php if ( ! isset( $settings['filter_enable_sort'] ) || $settings['filter_enable_sort'] !== 'no' ) : ?>
					<div class="wcps-facet-group wcps-facet-sort">
						<div class="wcps-facet-title">
							<span><?php esc_html_e( 'Sort By', 'product-display' ); ?></span>
							<i class="fas fa-chevron-down"></i>
						</div>
						<div class="wcps-facet-content">
							<select class="wcps-filter-sort-select">
								<option value="default"><?php esc_html_e( 'Default Sorting', 'product-display' ); ?></option>
								<option value="popularity"><?php esc_html_e( 'Sort by Popularity', 'product-display' ); ?></option>
								<option value="rating"><?php esc_html_e( 'Sort by Average Rating', 'product-display' ); ?></option>
								<option value="date"><?php esc_html_e( 'Sort by Latest', 'product-display' ); ?></option>
								<option value="price_asc"><?php esc_html_e( 'Price: Low to High', 'product-display' ); ?></option>
								<option value="price_desc"><?php esc_html_e( 'Price: High to Low', 'product-display' ); ?></option>
							</select>
						</div>
					</div>
					<?php endif; ?>

					<!-- 2. Show Per Page Facet -->
					<?php if ( ! isset( $settings['filter_enable_per_page'] ) || $settings['filter_enable_per_page'] !== 'no' ) : ?>
					<div class="wcps-facet-group wcps-facet-per-page">
						<div class="wcps-facet-title">
							<span><?php esc_html_e( 'Show Per Page', 'product-display' ); ?></span>
							<i class="fas fa-chevron-down"></i>
						</div>
						<div class="wcps-facet-content">
							<div class="wcps-per-page-options">
								<?php
								$options_str = ! empty( $settings['filter_per_page_options'] ) ? $settings['filter_per_page_options'] : '9,12,18,24,36';
								$options_arr = array_map( 'trim', explode( ',', $options_str ) );
								// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display state from the URL.
								$active_per_page = isset( $_GET['wcps_per_page'] ) ? absint( $_GET['wcps_per_page'] ) : 0;
								$active_values   = array_map( 'absint', $options_arr );
								if ( ! in_array( $active_per_page, $active_values, true ) ) {
									$active_per_page = 0;
								}
								foreach ( $options_arr as $idx => $opt_val ) {
									$val = absint( $opt_val );
									if ( $val > 0 ) {
										// The URL value, else the second option by default.
										$checked = ( $active_per_page ? $val === $active_per_page : 1 === $idx ) ? 'checked' : '';
										?>
										<label class="wcps-pill-radio">
											<input type="radio" name="wcps_per_page_<?php echo esc_attr( $filter_id ); ?>" value="<?php echo esc_attr( $val ); ?>" <?php echo esc_attr( $checked ); ?> />
											<span><?php echo esc_html( $val ); ?></span>
										</label>
										<?php
									}
								}
								?>
							</div>
						</div>
					</div>
					<?php endif; ?>

					<!-- 3. Category Facet -->
					<?php if ( ! isset( $settings['filter_enable_category'] ) || $settings['filter_enable_category'] !== 'no' ) : ?>
					<div class="wcps-facet-group wcps-facet-category">
						<div class="wcps-facet-title">
							<span><?php esc_html_e( 'Categories', 'product-display' ); ?></span>
							<i class="fas fa-chevron-down"></i>
						</div>
						<div class="wcps-facet-content">
							<?php
							$show_all_cb = ! isset( $settings['filter_category_all'] ) || $settings['filter_category_all'] !== 'no';
							$show_count  = ! isset( $settings['filter_category_count'] ) || $settings['filter_category_count'] !== 'no';

							$cats = get_terms( array(
								'taxonomy'   => 'product_cat',
								'hide_empty' => true,
								'orderby'    => 'name',
								'order'      => 'ASC',
							) );
							?>
							<ul class="wcps-facet-checkbox-list">
								<?php if ( $show_all_cb ) : ?>
								<li class="wcps-checkbox-item wcps-cat-all-item">
									<label>
										<input type="checkbox" class="wcps-facet-check wcps-check-all-cats" value="" checked />
										<span class="wcps-cb-box"></span>
										<span class="wcps-cb-label"><?php esc_html_e( 'All Categories', 'product-display' ); ?></span>
									</label>
								</li>
								<?php endif; ?>

								<?php if ( ! is_wp_error( $cats ) && ! empty( $cats ) ) : ?>
									<?php foreach ( $cats as $cat ) : ?>
									<li class="wcps-checkbox-item">
										<label>
											<input type="checkbox" class="wcps-facet-check wcps-cat-check" data-type="category" value="<?php echo esc_attr( $cat->slug ); ?>" data-name="<?php echo esc_attr( $cat->name ); ?>" />
											<span class="wcps-cb-box"></span>
											<span class="wcps-cb-label"><?php echo esc_html( $cat->name ); ?></span>
											<?php if ( $show_count ) : ?>
												<span class="wcps-cb-count">(<?php echo esc_html( $cat->count ); ?>)</span>
											<?php endif; ?>
										</label>
									</li>
									<?php endforeach; ?>
								<?php endif; ?>
							</ul>
						</div>
					</div>
					<?php endif; ?>

					<!-- 4. Price Range Facet -->
					<?php if ( ! isset( $settings['filter_enable_price'] ) || $settings['filter_enable_price'] !== 'no' ) : ?>
					<div class="wcps-facet-group wcps-facet-price">
						<div class="wcps-facet-title">
							<span><?php esc_html_e( 'Price Range', 'product-display' ); ?></span>
							<i class="fas fa-chevron-down"></i>
						</div>
						<div class="wcps-facet-content">
							<?php
							$price_type = isset( $settings['filter_price_type'] ) ? $settings['filter_price_type'] : 'ranges';
							$currency   = function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '$';

							// Predefined Price Brackets
							$default_ranges = array(
								array( 'label' => __( 'Any Price', 'product-display' ), 'min' => '', 'max' => '' ),
								array( 'label' => sprintf( __( 'Up to %s20', 'product-display' ), $currency ), 'min' => '0', 'max' => '20' ),
								array( 'label' => sprintf( '%s21 - %s40', $currency, $currency ), 'min' => '21', 'max' => '40' ),
								array( 'label' => sprintf( '%s41 - %s70', $currency, $currency ), 'min' => '41', 'max' => '70' ),
								array( 'label' => sprintf( __( 'Above %s70', 'product-display' ), $currency ), 'min' => '71', 'max' => '' ),
							);
							$ranges = ! empty( $settings['filter_price_ranges'] ) && is_array( $settings['filter_price_ranges'] ) ? $settings['filter_price_ranges'] : $default_ranges;
							?>

							<ul class="wcps-facet-radio-list wcps-price-ranges-list">
								<?php foreach ( $ranges as $idx => $r ) : ?>
									<li class="wcps-radio-item">
										<label>
											<input 
												type="radio" 
												name="wcps_price_range_<?php echo esc_attr( $filter_id ); ?>" 
												class="wcps-price-range-radio" 
												data-min="<?php echo esc_attr( $r['min'] ); ?>" 
												data-max="<?php echo esc_attr( $r['max'] ); ?>"
												data-label="<?php echo esc_attr( $r['label'] ); ?>"
												<?php echo $idx === 0 ? 'checked' : ''; ?>
											/>
											<span class="wcps-rb-circle"></span>
											<span class="wcps-rb-label"><?php echo esc_html( $r['label'] ); ?></span>
										</label>
									</li>
								<?php endforeach; ?>
							</ul>

							<!-- Custom min/max inputs -->
							<div class="wcps-price-custom-inputs">
								<div class="wcps-price-input-wrap">
									<span><?php echo esc_html( $currency ); ?></span>
									<input type="number" class="wcps-price-min-input" placeholder="<?php esc_attr_e( 'Min', 'product-display' ); ?>" min="0" />
								</div>
								<span class="wcps-price-sep">-</span>
								<div class="wcps-price-input-wrap">
									<span><?php echo esc_html( $currency ); ?></span>
									<input type="number" class="wcps-price-max-input" placeholder="<?php esc_attr_e( 'Max', 'product-display' ); ?>" min="0" />
								</div>
								<button type="button" class="wcps-btn-apply-price" title="<?php esc_attr_e( 'Apply custom price', 'product-display' ); ?>">
									<i class="fas fa-chevron-right"></i>
								</button>
							</div>
						</div>
					</div>
					<?php endif; ?>

					<!-- 5. Rating Facet -->
					<?php if ( ! isset( $settings['filter_enable_rating'] ) || $settings['filter_enable_rating'] !== 'no' ) : ?>
					<div class="wcps-facet-group wcps-facet-rating">
						<div class="wcps-facet-title">
							<span><?php esc_html_e( 'Customer Rating', 'product-display' ); ?></span>
							<i class="fas fa-chevron-down"></i>
						</div>
						<div class="wcps-facet-content">
							<?php
							$max_stars  = isset( $settings['filter_rating_max_stars'] ) ? absint( $settings['filter_rating_max_stars'] ) : 5;
							$min_stars  = isset( $settings['filter_rating_min_stars'] ) ? absint( $settings['filter_rating_min_stars'] ) : 1;
							$star_icon  = ! empty( $settings['filter_rating_icon'] ) ? $settings['filter_rating_icon'] : 'fas fa-star';
							$star_color = ! empty( $settings['filter_rating_color'] ) ? $settings['filter_rating_color'] : '#ffc107';
							$star_size  = ! empty( $settings['filter_rating_size'] ) ? absint( $settings['filter_rating_size'] ) : 15;
							?>
							<ul class="wcps-facet-rating-list">
								<?php for ( $s = $max_stars; $s >= $min_stars; $s-- ) : ?>
									<li class="wcps-rating-item">
										<label>
											<input type="radio" name="wcps_rating_<?php echo esc_attr( $filter_id ); ?>" class="wcps-rating-radio" value="<?php echo esc_attr( $s ); ?>" data-stars="<?php echo esc_attr( $s ); ?>" <?php checked( $active_rating, $s ); ?> />
											<span class="wcps-rb-circle"></span>
											<span class="wcps-stars-row" style="color: <?php echo esc_attr( $star_color ); ?>; font-size: <?php echo esc_attr( $star_size ); ?>px;">
												<?php
												for ( $i = 1; $i <= $max_stars; $i++ ) {
													if ( $i <= $s ) {
														echo '<i class="' . esc_attr( $star_icon ) . '"></i> ';
													} else {
														echo '<i class="' . esc_attr( $star_icon ) . ' wcps-star-empty" style="opacity: 0.28;"></i> ';
													}
												}
												?>
											</span>
											<span class="wcps-rating-text"><?php echo esc_html( sprintf( __( '%d & above', 'product-display' ), $s ) ); ?></span>
										</label>
									</li>
								<?php endfor; ?>
							</ul>
						</div>
					</div>
					<?php endif; ?>

					<!-- 6. Attributes Facet -->
					<?php
					if ( ! isset( $settings['filter_enable_attribute'] ) || $settings['filter_enable_attribute'] !== 'no' ) :
						$attributes = function_exists( 'wc_get_attribute_taxonomies' ) ? wc_get_attribute_taxonomies() : array();
						if ( ! empty( $attributes ) ) :
							foreach ( $attributes as $attr ) :
								$tax_name = wc_attribute_taxonomy_name( $attr->attribute_name );
								$terms    = get_terms( array( 'taxonomy' => $tax_name, 'hide_empty' => true ) );
								if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) :
									?>
									<div class="wcps-facet-group wcps-facet-attribute" data-taxonomy="<?php echo esc_attr( $tax_name ); ?>">
										<div class="wcps-facet-title">
											<span><?php echo esc_html( $attr->attribute_label ); ?></span>
											<i class="fas fa-chevron-down"></i>
										</div>
										<div class="wcps-facet-content">
											<ul class="wcps-facet-checkbox-list">
												<?php foreach ( $terms as $term ) : ?>
												<li class="wcps-checkbox-item">
													<label>
														<input type="checkbox" class="wcps-facet-check wcps-attr-check" data-taxonomy="<?php echo esc_attr( $tax_name ); ?>" value="<?php echo esc_attr( $term->slug ); ?>" data-name="<?php echo esc_attr( $term->name ); ?>" />
														<span class="wcps-cb-box"></span>
														<span class="wcps-cb-label"><?php echo esc_html( $term->name ); ?></span>
														<span class="wcps-cb-count">(<?php echo esc_html( $term->count ); ?>)</span>
													</label>
												</li>
												<?php endforeach; ?>
											</ul>
										</div>
									</div>
									<?php
								endif;
							endforeach;
						endif;
					endif;
					?>

					<!-- 7. Tags Facet -->
					<?php
					if ( ! isset( $settings['filter_enable_tag'] ) || $settings['filter_enable_tag'] !== 'no' ) :
						$tags = get_terms( array( 'taxonomy' => 'product_tag', 'hide_empty' => true, 'number' => 15 ) );
						if ( ! is_wp_error( $tags ) && ! empty( $tags ) ) :
							?>
							<div class="wcps-facet-group wcps-facet-tag">
								<div class="wcps-facet-title">
									<span><?php esc_html_e( 'Product Tags', 'product-display' ); ?></span>
									<i class="fas fa-chevron-down"></i>
								</div>
								<div class="wcps-facet-content">
									<div class="wcps-tags-cloud">
										<?php foreach ( $tags as $tag ) : ?>
										<label class="wcps-tag-pill">
											<input type="checkbox" class="wcps-facet-check wcps-tag-check" data-type="tag" value="<?php echo esc_attr( $tag->slug ); ?>" data-name="<?php echo esc_attr( $tag->name ); ?>" />
											<span><?php echo esc_html( $tag->name ); ?></span>
										</label>
										<?php endforeach; ?>
									</div>
								</div>
							</div>
							<?php
						endif;
					endif;
					?>

					<!-- 8. Brands Facet -->
					<?php
					if ( ! isset( $settings['filter_enable_brand'] ) || $settings['filter_enable_brand'] !== 'no' ) :
						$brand_tax = taxonomy_exists( 'product_brand' ) ? 'product_brand' : ( taxonomy_exists( 'pwb-brand' ) ? 'pwb-brand' : '' );
						if ( $brand_tax ) :
							$brands = get_terms( array( 'taxonomy' => $brand_tax, 'hide_empty' => true ) );
							if ( ! is_wp_error( $brands ) && ! empty( $brands ) ) :
								?>
								<div class="wcps-facet-group wcps-facet-brand">
									<div class="wcps-facet-title">
										<span><?php esc_html_e( 'Brands', 'product-display' ); ?></span>
										<i class="fas fa-chevron-down"></i>
									</div>
									<div class="wcps-facet-content">
										<ul class="wcps-facet-checkbox-list">
											<?php foreach ( $brands as $brand ) : ?>
											<li class="wcps-checkbox-item">
												<label>
													<input type="checkbox" class="wcps-facet-check wcps-brand-check" data-type="brand" value="<?php echo esc_attr( $brand->slug ); ?>" data-name="<?php echo esc_attr( $brand->name ); ?>" />
													<span class="wcps-cb-box"></span>
													<span class="wcps-cb-label"><?php echo esc_html( $brand->name ); ?></span>
													<span class="wcps-cb-count">(<?php echo esc_html( $brand->count ); ?>)</span>
												</label>
											</li>
											<?php endforeach; ?>
										</ul>
									</div>
								</div>
								<?php
							endif;
						endif;
					endif;
					?>

				</div><!-- .wcps-filter-facets -->
			</div><!-- .wcps-filter-container -->
		</div><!-- .wcps-filter-wrapper -->
		<?php
		return ob_get_clean();
	}
}
