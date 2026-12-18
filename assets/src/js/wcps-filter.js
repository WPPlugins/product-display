(function ($) {
    'use strict';

    var FilterController = {
        instances: {},

        init: function () {
            var self = this;
            $('.wcps-filter-wrapper').each(function () {
                var $wrapper = $(this);
                var filterId = $wrapper.data('filter-id') || $wrapper.attr('id');
                self.instances[filterId] = new FilterInstance($wrapper);
            });

            // Delegated click for Clear All to ensure it always fires across instances
            $(document).on('click', '.wcps-btn-clear-all', function (e) {
                e.preventDefault();
                self.resetAll();
            });

            // Handle browser Back / Forward buttons
            window.addEventListener('popstate', function (event) {
                $.each(self.instances, function (id, instance) {
                    instance.loadStateFromURL();
                    instance.applyFilters(false);
                });
            });
        },

        resetAll: function () {
            $.each(this.instances, function (id, instance) {
                instance.resetFilters();
            });
        }
    };

    function FilterInstance($wrapper) {
        this.$wrapper = $wrapper;
        this.filterId = $wrapper.attr('data-filter-id') || $wrapper.data('filter-id');
        var rawExclude = $wrapper.attr('data-exclude-showcases') || $wrapper.data('exclude-showcases') || [];
        if (typeof rawExclude === 'string') {
            try { rawExclude = JSON.parse(rawExclude); } catch (e) { rawExclude = []; }
        }
        this.excludeShowcases = (Array.isArray(rawExclude) ? rawExclude : []).map(String);

        var rawTarget = $wrapper.attr('data-target-showcases') || $wrapper.data('target-showcases') || [];
        if (typeof rawTarget === 'string') {
            try { rawTarget = JSON.parse(rawTarget); } catch (e) { rawTarget = []; }
        }
        this.targetShowcases = (Array.isArray(rawTarget) ? rawTarget : []).map(String);
        this.includeShop = ($wrapper.attr('data-include-shop') || $wrapper.data('include-shop')) !== 'no';

        this.state = {
            categories: [],
            price_min: null,
            price_max: null,
            rating: null,
            attributes: {},
            tags: [],
            brands: [],
            orderby: 'default',
            per_page: null,
            page: 1
        };

        this.cacheDOM();
        this.bindEvents();
        this.loadStateFromURL();
        this.updateActiveChips();
    }

    FilterInstance.prototype.cacheDOM = function () {
        this.$container = this.$wrapper.find('.wcps-filter-container');
        this.$clearAllBtn = this.$wrapper.find('.wcps-btn-clear-all');
        this.$chipsWrapper = this.$wrapper.find('.wcps-filter-active-chips');
        this.$chipsList = this.$wrapper.find('.wcps-chips-list');
        this.$mobileBtn = this.$wrapper.find('.wcps-btn-mobile-filter');
        this.$mobileCount = this.$wrapper.find('.wcps-filter-active-count');
        this.$sortSelect = this.$wrapper.find('.wcps-filter-sort-select');
        this.$priceMinInput = this.$wrapper.find('.wcps-price-min-input');
        this.$priceMaxInput = this.$wrapper.find('.wcps-price-max-input');
        this.$priceApplyBtn = this.$wrapper.find('.wcps-btn-apply-price');
    };

    FilterInstance.prototype.bindEvents = function () {
        var self = this;

        // Mobile drawer toggle
        this.$mobileBtn.on('click', function (e) {
            e.preventDefault();
            self.$wrapper.toggleClass('wcps-filter-drawer-open');
            self.$mobileBtn.attr('aria-expanded', self.$wrapper.hasClass('wcps-filter-drawer-open') ? 'true' : 'false');
        });

        // Offcanvas drawer: close on backdrop click (the backdrop is the
        // wrapper's own ::before, so the click target is the wrapper) or Esc.
        if (this.$wrapper.hasClass('wcps-filter-mode-offcanvas-filter')) {
            this.$wrapper.on('click', function (e) {
                if (e.target === self.$wrapper[0] && self.$wrapper.hasClass('wcps-filter-drawer-open')) {
                    self.$wrapper.removeClass('wcps-filter-drawer-open');
                    self.$mobileBtn.attr('aria-expanded', 'false');
                }
            });
            $(document).on('keydown', function (e) {
                if ((e.key === 'Escape' || e.keyCode === 27) && self.$wrapper.hasClass('wcps-filter-drawer-open')) {
                    self.$wrapper.removeClass('wcps-filter-drawer-open');
                    self.$mobileBtn.attr('aria-expanded', 'false').trigger('focus');
                }
            });
        }

        // Collapsible Facet Headers
        this.$wrapper.on('click', '.wcps-facet-title', function () {
            var $group = $(this).closest('.wcps-facet-group');
            $group.toggleClass('is-collapsed');
            $group.find('.wcps-facet-content').slideToggle(200);
        });

        // Category checkboxes
        this.$wrapper.on('change', '.wcps-cat-check', function () {
            var $cb = $(this);
            var val = $cb.val();
            if ($cb.is(':checked')) {
                if (self.state.categories.indexOf(val) === -1) {
                    self.state.categories.push(val);
                }
                self.$wrapper.find('.wcps-check-all-cats').prop('checked', false);
            } else {
                self.state.categories = self.state.categories.filter(function (c) { return c !== val; });
                if (self.state.categories.length === 0) {
                    self.$wrapper.find('.wcps-check-all-cats').prop('checked', true);
                }
            }
            self.state.page = 1;
            self.applyFilters(true);
        });

        // All Categories Checkbox
        this.$wrapper.on('change', '.wcps-check-all-cats', function () {
            if ($(this).is(':checked')) {
                self.state.categories = [];
                self.$wrapper.find('.wcps-cat-check').prop('checked', false);
                self.state.page = 1;
                self.applyFilters(true);
            }
        });

        // Sort By change
        this.$sortSelect.on('change', function () {
            self.state.orderby = $(this).val();
            self.state.page = 1;
            self.applyFilters(true);
        });

        // Per Page radio change
        this.$wrapper.on('change', 'input[name^="wcps_per_page"]', function () {
            self.state.per_page = parseInt($(this).val(), 10) || null;
            self.state.page = 1;
            self.applyFilters(true);
        });

        // Price Range Radio change
        this.$wrapper.on('change', '.wcps-price-range-radio', function () {
            var $rb = $(this);
            var min = $rb.data('min');
            var max = $rb.data('max');

            self.state.price_min = min !== '' && min !== undefined ? parseFloat(min) : null;
            self.state.price_max = max !== '' && max !== undefined ? parseFloat(max) : null;

            // Clear custom inputs
            self.$priceMinInput.val('');
            self.$priceMaxInput.val('');

            self.state.page = 1;
            self.applyFilters(true);
        });

        // Custom Price Apply Button
        this.$priceApplyBtn.on('click', function (e) {
            e.preventDefault();
            var min = self.$priceMinInput.val();
            var max = self.$priceMaxInput.val();

            self.state.price_min = min !== '' ? parseFloat(min) : null;
            self.state.price_max = max !== '' ? parseFloat(max) : null;

            self.$wrapper.find('.wcps-price-range-radio').prop('checked', false);
            self.state.page = 1;
            self.applyFilters(true);
        });

        // Rating Radio click (allow deselecting if clicked again)
        this.$wrapper.on('click', '.wcps-rating-radio', function () {
            var $rb = $(this);
            if ($rb.data('checked') === true) {
                setTimeout(function () {
                    $rb.prop('checked', false);
                    $rb.data('checked', false);
                    self.state.rating = null;
                    self.state.page = 1;
                    self.applyFilters(true);
                }, 0);
            }
        });

        // Rating Radio change
        this.$wrapper.on('change', '.wcps-rating-radio', function () {
            var $rb = $(this);
            self.$wrapper.find('.wcps-rating-radio').data('checked', false);
            $rb.data('checked', true);
            self.state.rating = parseFloat($rb.val()) || null;
            self.state.page = 1;
            self.applyFilters(true);
        });

        // Attributes checkboxes
        this.$wrapper.on('change', '.wcps-attr-check', function () {
            var $cb = $(this);
            var tax = $cb.data('taxonomy');
            var val = $cb.val();

            if (!self.state.attributes[tax]) {
                self.state.attributes[tax] = [];
            }

            if ($cb.is(':checked')) {
                if (self.state.attributes[tax].indexOf(val) === -1) {
                    self.state.attributes[tax].push(val);
                }
            } else {
                self.state.attributes[tax] = self.state.attributes[tax].filter(function (t) { return t !== val; });
                if (self.state.attributes[tax].length === 0) {
                    delete self.state.attributes[tax];
                }
            }
            self.state.page = 1;
            self.applyFilters(true);
        });

        // Tags checkboxes
        this.$wrapper.on('change', '.wcps-tag-check', function () {
            var $cb = $(this);
            var val = $cb.val();
            if ($cb.is(':checked')) {
                if (self.state.tags.indexOf(val) === -1) {
                    self.state.tags.push(val);
                }
            } else {
                self.state.tags = self.state.tags.filter(function (t) { return t !== val; });
            }
            self.state.page = 1;
            self.applyFilters(true);
        });

        // Brands checkboxes
        this.$wrapper.on('change', '.wcps-brand-check', function () {
            var $cb = $(this);
            var val = $cb.val();
            if ($cb.is(':checked')) {
                if (self.state.brands.indexOf(val) === -1) {
                    self.state.brands.push(val);
                }
            } else {
                self.state.brands = self.state.brands.filter(function (b) { return b !== val; });
            }
            self.state.page = 1;
            self.applyFilters(true);
        });

        // Remove single chip
        this.$chipsList.on('click', '.wcps-chip-remove', function () {
            var type = $(this).data('type');
            var val = $(this).data('val');

            if (type === 'category') {
                self.state.categories = self.state.categories.filter(function (c) { return c !== val; });
                self.$wrapper.find('.wcps-cat-check[value="' + val + '"]').prop('checked', false);
                if (self.state.categories.length === 0) {
                    self.$wrapper.find('.wcps-check-all-cats').prop('checked', true);
                }
            } else if (type === 'price') {
                self.state.price_min = null;
                self.state.price_max = null;
                self.$priceMinInput.val('');
                self.$priceMaxInput.val('');
                self.$wrapper.find('.wcps-price-range-radio').first().prop('checked', true);
            } else if (type === 'rating') {
                self.state.rating = null;
                self.$wrapper.find('.wcps-rating-radio')
                    .prop('checked', false)
                    .removeAttr('checked')
                    .data('checked', false)
                    .each(function () { this.checked = false; });
            } else if (type === 'attribute') {
                var tax = $(this).data('taxonomy');
                if (self.state.attributes[tax]) {
                    self.state.attributes[tax] = self.state.attributes[tax].filter(function (t) { return t !== val; });
                    if (self.state.attributes[tax].length === 0) {
                        delete self.state.attributes[tax];
                    }
                }
                self.$wrapper.find('.wcps-attr-check[data-taxonomy="' + tax + '"][value="' + val + '"]').prop('checked', false);
            } else if (type === 'tag') {
                self.state.tags = self.state.tags.filter(function (t) { return t !== val; });
                self.$wrapper.find('.wcps-tag-check[value="' + val + '"]').prop('checked', false);
            } else if (type === 'brand') {
                self.state.brands = self.state.brands.filter(function (b) { return b !== val; });
                self.$wrapper.find('.wcps-brand-check[value="' + val + '"]').prop('checked', false);
            }

            self.state.page = 1;
            self.applyFilters(true);
        });

        // Clear All Filters (instance fallback)
        this.$clearAllBtn.on('click', function () {
            FilterController.resetAll();
        });

        // Pagination clicks on target layout
        $(document).on('click', '.wcps-pagination a', function (e) {
            var $link = $(this);
            var href = $link.attr('href');
            var match = href.match(/wcps_page=(\d+)/);
            if (match && match[1]) {
                e.preventDefault();
                self.state.page = parseInt(match[1], 10);
                self.applyFilters(true);

                // Smooth scroll to top of showcase
                var $firstTarget = self.getTargetContainers().first();
                if ($firstTarget.length) {
                    $('html, body').animate({
                        scrollTop: $firstTarget.offset().top - 80
                    }, 400);
                }
            }
        });

        // Pagination clicks on standard WooCommerce shop loop
        $(document).on('click', '.woocommerce-pagination a', function (e) {
            var $targets = self.getTargetContainers();
            if ($targets.length === 0 && self.includeShop && $('.pd-st-products, .products, .woocommerce-info, .woocommerce-no-products-found').length) {
                var href = $(this).attr('href');
                if (href) {
                    e.preventDefault();
                    window.history.pushState({ filterId: self.filterId }, '', href);
                    self.loadStateFromURL();
                    self.filterWooCommerceShopLoop(href);
                }
            }
        });
    };

    FilterInstance.prototype.resetFilters = function () {
        this.state = {
            categories: [],
            price_min: null,
            price_max: null,
            rating: null,
            attributes: {},
            tags: [],
            brands: [],
            orderby: 'default',
            per_page: null,
            page: 1
        };

        this.$wrapper.find('.wcps-facet-check').prop('checked', false).removeAttr('checked');
        this.$wrapper.find('.wcps-check-all-cats').prop('checked', true);
        this.$wrapper.find('.wcps-price-range-radio').first().prop('checked', true);
        this.$wrapper.find('.wcps-rating-radio')
            .prop('checked', false)
            .removeAttr('checked')
            .data('checked', false)
            .each(function () { this.checked = false; });
        this.$priceMinInput.val('');
        this.$priceMaxInput.val('');
        this.$sortSelect.val('default');

        this.applyFilters(true);
    };

    FilterInstance.prototype.updateActiveChips = function () {
        var chipsHtml = '';
        var activeCount = 0;
        var currency = (typeof proddisp_filter_params !== 'undefined' ? proddisp_filter_params.currency_symbol : '$');

        // Categories chips
        this.state.categories.forEach(function (cat) {
            activeCount++;
            chipsHtml += '<span class="wcps-chip">' + cat + ' <button type="button" class="wcps-chip-remove" data-type="category" data-val="' + cat + '">&times;</button></span>';
        });

        // Price chip
        if (this.state.price_min !== null || this.state.price_max !== null) {
            activeCount++;
            var priceText = '';
            if (this.state.price_min !== null && this.state.price_max !== null) {
                priceText = currency + this.state.price_min + ' - ' + currency + this.state.price_max;
            } else if (this.state.price_min !== null) {
                priceText = 'Over ' + currency + this.state.price_min;
            } else {
                priceText = 'Up to ' + currency + this.state.price_max;
            }
            chipsHtml += '<span class="wcps-chip">' + priceText + ' <button type="button" class="wcps-chip-remove" data-type="price">&times;</button></span>';
        }

        // Rating chip
        if (this.state.rating !== null) {
            activeCount++;
            chipsHtml += '<span class="wcps-chip">' + this.state.rating + '★ & above <button type="button" class="wcps-chip-remove" data-type="rating">&times;</button></span>';
        }

        // Attributes chips
        $.each(this.state.attributes, function (tax, terms) {
            terms.forEach(function (term) {
                activeCount++;
                chipsHtml += '<span class="wcps-chip">' + term + ' <button type="button" class="wcps-chip-remove" data-type="attribute" data-taxonomy="' + tax + '" data-val="' + term + '">&times;</button></span>';
            });
        });

        // Tags chips
        this.state.tags.forEach(function (tag) {
            activeCount++;
            chipsHtml += '<span class="wcps-chip">' + tag + ' <button type="button" class="wcps-chip-remove" data-type="tag" data-val="' + tag + '">&times;</button></span>';
        });

        // Brands chips
        this.state.brands.forEach(function (brand) {
            activeCount++;
            chipsHtml += '<span class="wcps-chip">' + brand + ' <button type="button" class="wcps-chip-remove" data-type="brand" data-val="' + brand + '">&times;</button></span>';
        });

        if (activeCount > 0) {
            this.$chipsList.html(chipsHtml);
            this.$chipsWrapper.show();
            this.$clearAllBtn.show();
            this.$mobileCount.text(activeCount).show();
        } else {
            this.$chipsList.html('');
            this.$chipsWrapper.hide();
            this.$clearAllBtn.hide();
            this.$mobileCount.hide();
        }
    };

    FilterInstance.prototype.getTargetContainers = function () {
        var self = this;
        var $allContainers = $('.wcps-container');

        return $allContainers.filter(function () {
            var $c = $(this);
            var id = $c.attr('id') || '';
            var showcaseId = id.replace('wcps-', '');

            // Skip filter container itself
            if ($c.closest('.wcps-filter-wrapper').length) {
                return false;
            }

            // Shop Layouts: a layout style rendering the shop page's own
            // products is part of the WooCommerce loop, not a showcase.
            if ($c.closest('.pd-st-products').length) {
                return false;
            }

            // Exclude rule
            if (self.excludeShowcases.length && self.excludeShowcases.indexOf(showcaseId) !== -1) {
                return false;
            }

            // Target rule
            if (self.targetShowcases.length && self.targetShowcases.indexOf(showcaseId) === -1) {
                return false;
            }

            return true;
        });
    };

    FilterInstance.prototype.applyFilters = function (pushState) {
        var self = this;
        this.updateActiveChips();

        if (pushState) {
            this.syncURLState();
        }

        var $targets = this.getTargetContainers();
        if ($targets.length === 0) {
            // Check if default WooCommerce loop is present on shop page
            if (this.includeShop && $('.pd-st-products, .products, .woocommerce-info, .woocommerce-no-products-found').length) {
                this.filterWooCommerceShopLoop();
            }
            return;
        }

        $targets.each(function () {
            var $target = $(this);
            var targetId = ($target.attr('id') || '').replace('wcps-', '');

            // Add loading overlay
            $target.addClass('wcps-loading-overlay');
            if (!$target.find('.wcps-loading-spinner').length) {
                $target.append('<div class="wcps-loading-spinner"><i class="fas fa-spinner fa-spin"></i></div>');
            }

            var ajaxData = {
                action: 'proddisp_filter_products',
                nonce: (typeof proddisp_filter_params !== 'undefined' ? proddisp_filter_params.nonce : ''),
                filter_id: self.filterId,
                target_id: targetId,
                page: self.state.page,
                per_page: self.state.per_page,
                orderby: self.state.orderby,
                categories: self.state.categories,
                price_min: self.state.price_min,
                price_max: self.state.price_max,
                rating: self.state.rating,
                attributes: self.state.attributes,
                tags: self.state.tags,
                brands: self.state.brands
            };

            $.ajax({
                url: (typeof proddisp_filter_params !== 'undefined' ? proddisp_filter_params.ajax_url : '/wp-admin/admin-ajax.php'),
                type: 'POST',
                data: ajaxData,
                success: function (res) {
                    if (res.success && res.data) {
                        // Replace products content
                        var $grid = $target.find('.wcps-products-grid, .wcps-table-wrapper, .wcps-list-container, .wcps-slider-container').first();
                        if ($grid.length) {
                            $grid.replaceWith(res.data.html);
                        } else {
                            $target.html(res.data.html);
                        }

                        // Replace pagination
                        var $pagination = $target.find('.wcps-pagination');
                        if (res.data.pagination_html) {
                            if ($pagination.length) {
                                $pagination.replaceWith('<div class="wcps-pagination">' + res.data.pagination_html + '</div>');
                            } else {
                                $target.append('<div class="wcps-pagination">' + res.data.pagination_html + '</div>');
                            }
                        } else {
                            $pagination.remove();
                        }
                    }
                },
                complete: function () {
                    $target.removeClass('wcps-loading-overlay');
                    $target.find('.wcps-loading-spinner').remove();
                }
            });
        });
    };

    FilterInstance.prototype.filterWooCommerceShopLoop = function (customUrl) {
        var self = this;
        var targetUrl = customUrl || window.location.href;

        // Shop Layouts template: swap its product area. A layout style may
        // need its own scripts, so that case (and any structure change, e.g.
        // no results) reloads the page instead.
        if ($('body').hasClass('pd-st-active') && $('.pd-st-products').length) {
            if ($('.pd-st-products--layout').length) {
                window.location.href = targetUrl;
                return;
            }
            var $stArea = $('.pd-st-products').first();
            $stArea.addClass('wcps-loading-overlay');
            $.ajax({
                url: targetUrl,
                type: 'GET',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                success: function (data) {
                    var $doc = $(new DOMParser().parseFromString(data, 'text/html'));
                    var $newArea = $doc.find('.pd-st-products').first();
                    if (!$newArea.length) {
                        window.location.href = targetUrl;
                        return;
                    }
                    $stArea.replaceWith($newArea);
                    var $newPagination = $doc.find('.woocommerce-pagination').first();
                    var $curPagination = $('.woocommerce-pagination').first();
                    if ($newPagination.length) {
                        if ($curPagination.length) {
                            $curPagination.replaceWith($newPagination);
                        } else {
                            $newArea.after($newPagination);
                        }
                    } else {
                        $curPagination.remove();
                    }
                    var $newCount = $doc.find('.woocommerce-result-count').first();
                    if ($newCount.length) {
                        $('.woocommerce-result-count').first().replaceWith($newCount);
                    }
                    $(document.body).trigger('proddisp_store_products_updated');
                },
                error: function () {
                    window.location.href = targetUrl;
                },
                complete: function () {
                    $stArea.removeClass('wcps-loading-overlay');
                }
            });
            return;
        }

        var $shopElement = $('.products, .woocommerce-info, .woocommerce-no-products-found').first();
        if (!$shopElement.length) {
            return;
        }

        var $parent = $shopElement.closest('.woocommerce, main, #main, .site-main');
        if (!$parent.length) {
            $parent = $shopElement.parent();
        }

        // Add loading overlay
        $parent.addClass('wcps-loading-overlay');
        if (!$parent.find('.wcps-loading-spinner').length) {
            $parent.append('<div class="wcps-loading-spinner"><i class="fas fa-spinner fa-spin"></i></div>');
        }

        $.ajax({
            url: targetUrl,
            type: 'GET',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            success: function (data) {
                try {
                    var parser = new DOMParser();
                    var doc = parser.parseFromString(data, 'text/html');
                    var $doc = $(doc);

                    var $newProducts = $doc.find('.products').first();
                    var $newNotice = $doc.find('.woocommerce-info, .woocommerce-no-products-found').first();
                    var $newPagination = $doc.find('.woocommerce-pagination').first();
                    var $newResultCount = $doc.find('.woocommerce-result-count').first();

                    var $currentProducts = $('.products').first();
                    var $currentNotice = $('.woocommerce-info, .woocommerce-no-products-found').first();
                    var $currentPagination = $('.woocommerce-pagination').first();
                    var $currentResultCount = $('.woocommerce-result-count').first();

                    if ($newProducts.length) {
                        if ($currentProducts.length) {
                            $currentProducts.replaceWith($newProducts);
                        } else if ($currentNotice.length) {
                            $currentNotice.replaceWith($newProducts);
                        } else {
                            $parent.append($newProducts);
                        }
                        if ($currentNotice.length && $currentProducts.length) {
                            $currentNotice.remove();
                        }
                    } else if ($newNotice.length) {
                        if ($currentProducts.length) {
                            $currentProducts.replaceWith($newNotice);
                        } else if ($currentNotice.length) {
                            $currentNotice.replaceWith($newNotice);
                        } else {
                            $parent.append($newNotice);
                        }
                    }

                    // Update pagination
                    if ($newPagination.length) {
                        if ($currentPagination.length) {
                            $currentPagination.replaceWith($newPagination);
                        } else if ($newProducts.length) {
                            $newProducts.after($newPagination);
                        }
                    } else {
                        $currentPagination.remove();
                    }

                    // Update result count
                    if ($newResultCount.length) {
                        if ($currentResultCount.length) {
                            $currentResultCount.replaceWith($newResultCount);
                        } else if ($newProducts.length) {
                            $newProducts.before($newResultCount);
                        }
                    } else {
                        $currentResultCount.remove();
                    }

                    // Smooth scroll to top of products if scrolled past
                    var $topEl = $('.woocommerce-result-count, .products, .woocommerce-info').first();
                    if ($topEl.length && $(window).scrollTop() > $topEl.offset().top) {
                        $('html, body').animate({ scrollTop: Math.max(0, $topEl.offset().top - 80) }, 300);
                    }
                } catch (err) {
                    console.error('Failed to parse response:', err);
                    window.location.href = targetUrl;
                }
            },
            error: function () {
                window.location.href = targetUrl;
            },
            complete: function () {
                $parent.removeClass('wcps-loading-overlay');
                $parent.find('.wcps-loading-spinner').remove();
            }
        });
    };

    FilterInstance.prototype.syncURLState = function () {
        var url = new URL(window.location.href);
        var params = url.searchParams;

        // Categories
        if (this.state.categories.length) {
            params.set('wcps_category', this.state.categories.join(','));
            params.set('product_cat', this.state.categories.join(','));
        } else {
            params.delete('wcps_category');
            params.delete('product_cat');
        }

        // Price
        if (this.state.price_min !== null) {
            params.set('min_price', this.state.price_min);
        } else {
            params.delete('min_price');
        }
        if (this.state.price_max !== null) {
            params.set('max_price', this.state.price_max);
        } else {
            params.delete('max_price');
        }

        // Rating (syncs both wcps_rating and standard WooCommerce rating_filter)
        if (this.state.rating !== null) {
            params.set('wcps_rating', this.state.rating);
            params.set('rating_filter', this.state.rating);
        } else {
            params.delete('wcps_rating');
            params.delete('rating_filter');
            params.delete('min_rating');
        }

        // Per page (WooCommerce shop page reads wcps_per_page)
        if (this.state.per_page) {
            params.set('wcps_per_page', this.state.per_page);
        } else {
            params.delete('wcps_per_page');
        }

        // Sort
        if (this.state.orderby !== 'default') {
            params.set('wcps_sort', this.state.orderby);
            params.set('orderby', this.state.orderby);
        } else {
            params.delete('wcps_sort');
            params.delete('orderby');
        }

        // Reset page query param on filter change
        if (this.state.page <= 1) {
            params.delete('wcps_page');
            params.delete('paged');
        }

        window.history.pushState({ filterId: this.filterId }, '', url.toString());
    };

    FilterInstance.prototype.loadStateFromURL = function () {
        var params = new URLSearchParams(window.location.search);
        var self = this;

        // Per page
        var perPageParam = parseInt(params.get('wcps_per_page'), 10);
        if (perPageParam > 0) {
            this.state.per_page = perPageParam;
            this.$wrapper.find('input[name^="wcps_per_page"][value="' + perPageParam + '"]').prop('checked', true);
        }

        // Categories
        var catParam = params.get('wcps_category') || params.get('product_cat');
        if (catParam) {
            this.state.categories = catParam.split(',').filter(Boolean);
            this.$wrapper.find('.wcps-cat-check').prop('checked', false);
            this.state.categories.forEach(function (cat) {
                self.$wrapper.find('.wcps-cat-check[value="' + cat + '"]').prop('checked', true);
            });
            this.$wrapper.find('.wcps-check-all-cats').prop('checked', false);
        } else {
            this.state.categories = [];
            this.$wrapper.find('.wcps-cat-check').prop('checked', false);
            this.$wrapper.find('.wcps-check-all-cats').prop('checked', true);
        }

        // Price Min
        if (params.get('min_price')) {
            this.state.price_min = parseFloat(params.get('min_price'));
            this.$priceMinInput.val(this.state.price_min);
        } else {
            this.state.price_min = null;
            this.$priceMinInput.val('');
        }

        // Price Max
        if (params.get('max_price')) {
            this.state.price_max = parseFloat(params.get('max_price'));
            this.$priceMaxInput.val(this.state.price_max);
        } else {
            this.state.price_max = null;
            this.$priceMaxInput.val('');
        }

        // Rating (supports both custom wcps_rating and standard WooCommerce rating_filter)
        var ratingVal = params.get('rating_filter') || params.get('wcps_rating');
        if (ratingVal && !isNaN(parseFloat(ratingVal))) {
            this.state.rating = parseFloat(ratingVal);
            this.$wrapper.find('.wcps-rating-radio').prop('checked', false).data('checked', false);
            var $matchingRadio = this.$wrapper.find('.wcps-rating-radio[value="' + this.state.rating + '"]');
            $matchingRadio.prop('checked', true).data('checked', true);
        } else {
            this.state.rating = null;
            this.$wrapper.find('.wcps-rating-radio').prop('checked', false).data('checked', false);
        }

        // Sort / Orderby
        var sortVal = params.get('wcps_sort') || params.get('orderby');
        if (sortVal) {
            this.state.orderby = sortVal;
            this.$sortSelect.val(this.state.orderby);
        } else {
            this.state.orderby = 'default';
            this.$sortSelect.val('default');
        }
    };

    $(document).ready(function () {
        FilterController.init();
    });

})(jQuery);
