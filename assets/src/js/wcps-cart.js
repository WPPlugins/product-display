(function ($) {
    'use strict';

    if (typeof proddisp_cart_params === 'undefined') {
        return;
    }

    var CartManager = {
        settings: proddisp_cart_params.settings || {},
        isOpen: false,
        isUpdating: false,
        updateTimer: null,

        init: function () {
            this.cacheDOM();
            this.bindEvents();
            this.enforcePlaceOrderButtonVisibility();
            this.loadInitialCart();
        },

        cacheDOM: function () {
            this.$launcher = $('#wcps-floating-cart-launcher');
            this.$drawer = $('#wcps-side-cart-drawer');
            this.$backdrop = this.$drawer.find('.wcps-side-cart-backdrop');
            this.$panel = this.$drawer.find('.wcps-side-cart-panel');
            this.$closeBtn = this.$drawer.find('.wcps-cart-close');
            this.$body = this.$drawer.find('.wcps-cart-body');
            this.$itemsWrapper = this.$drawer.find('.wcps-cart-items-wrapper');
            this.$badge = this.$launcher.find('.wcps-cart-badge');
            this.$headerCount = this.$drawer.find('.wcps-count-num');
            this.$subtotalAmount = this.$drawer.find('.wcps-cart-subtotal-amount');
            this.$shippingMsg = this.$drawer.find('.wcps-shipping-message');
            this.$shippingProgressFill = this.$drawer.find('.wcps-shipping-progress-fill');
            this.$couponToggle = this.$drawer.find('.wcps-coupon-toggle');
            this.$couponForm = this.$drawer.find('.wcps-coupon-form');
            this.$couponInput = this.$drawer.find('.wcps-coupon-input');
            this.$couponSubmit = this.$drawer.find('.wcps-coupon-submit');
            this.$couponMsg = this.$drawer.find('.wcps-coupon-message');
            this.$suggestedCoupons = this.$drawer.find('.wcps-suggested-coupons');
            this.$suggestedToggle = this.$drawer.find('.wcps-suggested-toggle');
            this.$suggestedChipsList = this.$drawer.find('.wcps-suggested-chips-list');
            this.$discountsWrapper = this.$drawer.find('.wcps-cart-discounts-wrapper');
            this.$totalRow = this.$drawer.find('.wcps-cart-total-row');
            this.$originalTotal = this.$drawer.find('.wcps-cart-original-total');
            this.$finalTotal = this.$drawer.find('.wcps-cart-final-total');
            this.$checkoutBtn = this.$drawer.find('#wcps-btn-checkout');
        },

        bindEvents: function () {
            var self = this;

            // Launcher click
            if (this.$launcher.length) {
                this.$launcher.on('click', function (e) {
                    e.preventDefault();
                    self.toggleDrawer();
                });
            }

            // Close buttons & backdrop
            this.$closeBtn.on('click', function (e) {
                e.preventDefault();
                self.closeDrawer();
            });

            this.$backdrop.on('click', function () {
                self.closeDrawer();
            });

            // ESC key to close
            $(document).on('keydown', function (e) {
                if (e.key === 'Escape' && self.isOpen) {
                    self.closeDrawer();
                }
            });

            // WooCommerce added_to_cart trigger
            $(document.body).on('added_to_cart', function (event, fragments, cart_hash, $button) {
                self.fetchCart(function () {
                    self.bounceLauncher();
                    if (self.settings.auto_open_on_add) {
                        self.openDrawer();
                    }
                });
            });

            // Quantity adjustment buttons (+ / -)
            this.$drawer.on('click', '.wcps-qty-btn', function (e) {
                e.preventDefault();
                var $btn = $(this);
                var $input = $btn.siblings('.wcps-qty-input');
                var currentVal = parseInt($input.val(), 10) || 1;
                var action = $btn.data('action');
                var min = parseInt($input.attr('min'), 10) || 1;
                var max = parseInt($input.attr('max'), 10) || 999;
                var itemKey = $input.data('cart-item-key');

                var newVal = currentVal;
                if (action === 'plus') {
                    if (currentVal < max) {
                        newVal = currentVal + 1;
                    }
                } else if (action === 'minus') {
                    newVal = currentVal - 1;
                }

                $input.val(newVal);
                self.scheduleQtyUpdate(itemKey, newVal);
            });

            // Quantity direct input change
            this.$drawer.on('change', '.wcps-qty-input', function () {
                var $input = $(this);
                var val = parseInt($input.val(), 10);
                var itemKey = $input.data('cart-item-key');
                if (isNaN(val) || val < 0) {
                    val = 1;
                    $input.val(1);
                }
                self.scheduleQtyUpdate(itemKey, val);
            });

            // Item remove
            this.$drawer.on('click', '.wcps-item-remove', function (e) {
                e.preventDefault();
                var itemKey = $(this).data('cart-item-key');
                var $item = $(this).closest('.wcps-cart-item');
                $item.addClass('wcps-item-removing');
                self.removeItem(itemKey);
            });

            // Coupon toggle
            this.$couponToggle.on('click', function () {
                $(this).toggleClass('is-active');
                self.$couponForm.slideToggle(200);
            });

            // Suggested coupons toggle
            this.$drawer.on('click', '.wcps-suggested-toggle', function () {
                $(this).toggleClass('is-active');
                self.$suggestedChipsList.slideToggle(200);
            });

            // Coupon submit
            this.$couponSubmit.on('click', function (e) {
                e.preventDefault();
                self.applyCoupon();
            });

            this.$couponInput.on('keypress', function (e) {
                if (e.which === 13) {
                    e.preventDefault();
                    self.applyCoupon();
                }
            });

            // Click suggested coupon chip to apply
            this.$drawer.on('click', '.wcps-coupon-chip:not(.applied)', function (e) {
                e.preventDefault();
                var code = $(this).data('code');
                if (code) {
                    self.$couponInput.val(code);
                    if (!self.$couponForm.is(':visible')) {
                        self.$couponToggle.addClass('is-active');
                        self.$couponForm.slideDown(200);
                    }
                    self.applyCoupon();
                }
            });

            // Remove applied coupon
            this.$drawer.on('click', '.wcps-btn-remove-coupon', function (e) {
                e.preventDefault();
                var code = $(this).data('coupon');
                if (code) {
                    self.removeCoupon(code);
                }
            });

            // Upsell add button
            this.$drawer.on('click', '.wcps-btn-upsell-add', function (e) {
                e.preventDefault();
                var $btn = $(this);
                var productId = $btn.data('product-id');
                $btn.prop('disabled', true).text('Adding...');

                $.ajax({
                    url: proddisp_cart_params.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'proddisp_cart_add_to_cart',
                        nonce: proddisp_cart_params.nonce,
                        product_id: productId,
                        quantity: 1
                    },
                    success: function (res) {
                        if (res.success && res.data) {
                            self.updateCartUI(res.data);
                            self.recordAnalyticsEvent('add', productId);
                            $btn.prop('disabled', false).text('Added!');
                            setTimeout(function () {
                                $btn.text('+ Add');
                            }, 2000);
                        } else {
                            $btn.prop('disabled', false).text('+ Add');
                        }
                    },
                    error: function () {
                        $btn.prop('disabled', false).text('+ Add');
                    }
                });
            });

            // Checkout button tracking
            this.$checkoutBtn.on('click', function () {
                self.recordAnalyticsEvent('checkout', 0);
            });

            // Complete Order button click handler (triggers WooCommerce checkout validation & submission)
            this.$drawer.on('click', '#wcps-btn-complete-order, #wcps-btn-scroll-checkout', function (e) {
                e.preventDefault();
                self.saveCustomerProfile();
                var $wcBtn = self.$drawer.find('#place_order');
                if ($wcBtn.length) {
                    $wcBtn.trigger('click');
                } else {
                    var $form = self.$drawer.find('.wcps-direct-checkout-form');
                    if ($form.length) {
                        $form.trigger('submit');
                    }
                }
            });

            // Clear inline field error on input/change
            this.$drawer.on('input change keyup', '.wcps-direct-checkout-form input, .wcps-direct-checkout-form select, .wcps-direct-checkout-form textarea', function () {
                var $row = $(this).closest('.form-row');
                var val = $(this).val();
                if (val && val.toString().trim() !== '') {
                    $row.removeClass('woocommerce-invalid wcps-field-error');
                    $row.find('.wcps-field-error-text').remove();
                }
            });

            // Client-side pre-validation when placing order
            this.$drawer.on('click', '#place_order', function (e) {
                var $form = self.$drawer.find('.wcps-direct-checkout-form');
                if (!$form.length) return;

                self.saveCustomerProfile();
                self.clearInlineFieldErrors();
                var hasError = false;
                var $firstInvalid = null;

                $form.find('.form-row.validate-required:visible').each(function () {
                    var $row = $(this);
                    var $input = $row.find('input, select, textarea').not(':button, :submit, :reset, :hidden');
                    if (!$input.length) return;

                    var isCheckOrRadio = $input.is(':checkbox') || $input.is(':radio');
                    var isEmpty = isCheckOrRadio ? !$input.is(':checked') : ($.trim($input.val()) === '');

                    if (isEmpty) {
                        hasError = true;
                        if (!$firstInvalid) $firstInvalid = $row;
                        var fieldLabel = $row.find('label').clone().children().remove().end().text().trim() || 'This field';
                        self.showInlineFieldError($row, fieldLabel + ' is required.');
                    } else if ($input.attr('type') === 'email' || $input.attr('name') === 'billing_email') {
                        var emailVal = $.trim($input.val());
                        if (emailVal && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal)) {
                            hasError = true;
                            if (!$firstInvalid) $firstInvalid = $row;
                            self.showInlineFieldError($row, 'Please enter a valid email address.');
                        }
                    }
                });

                if (hasError) {
                    e.preventDefault();
                    e.stopPropagation();
                    if ($firstInvalid && $firstInvalid.length) {
                        self.$body.animate({
                            scrollTop: $firstInvalid.position().top + self.$body.scrollTop() - 30
                        }, 300);
                        $firstInvalid.find('input, select, textarea').first().focus();
                    }
                    return false;
                } else {
                    var $ourBtn = self.$drawer.find('#wcps-btn-complete-order');
                    if ($ourBtn.length) {
                        $ourBtn.prop('disabled', true).addClass('wcps-btn-loading');
                        if (!$ourBtn.data('original-text')) {
                            $ourBtn.data('original-text', $ourBtn.find('.wcps-btn-text').text());
                        }
                        $ourBtn.find('.wcps-btn-text').text('Processing...');
                    }
                }
            });

            // Catch WooCommerce checkout order event to ensure profile is saved
            $(document.body).on('checkout_place_order', function () {
                self.saveCustomerProfile();
            });

            // Catch WooCommerce checkout errors and map them to fields or show in top notice
            $(document.body).on('checkout_error', function (event, errorMessage) {
                var $form = self.$drawer.find('.wcps-direct-checkout-form');
                if (!$form.length) return;

                var $notice = self.$drawer.find('.wcps-checkout-error-notice');
                var $domNotice = self.$drawer.find('.woocommerce-NoticeGroup-checkout, .woocommerce-error');
                var rawHtml = errorMessage || ($domNotice.length ? $domNotice.html() : '');

                self.clearInlineFieldErrors();
                var unmappedErrors = [];
                var $firstInvalid = null;

                if (rawHtml) {
                    var $temp = $('<div>').html(rawHtml);
                    var $listItems = $temp.find('li');
                    if (!$listItems.length && rawHtml) {
                        $listItems = $('<div/>').html(rawHtml);
                    }

                    $listItems.each(function () {
                        var $li = $(this);
                        var rawText = $li.text().trim();
                        if (!rawText) return;

                        var matched = false;
                        var dataId = $li.data('id') || $li.attr('data-id');

                        // 1. Direct data-id matching (WooCommerce standard)
                        if (dataId) {
                            var $matchedRow = $form.find('#' + dataId + '_field');
                            if (!$matchedRow.length) {
                                $matchedRow = $form.find('[name="' + dataId + '"]').closest('.form-row');
                            }
                            if ($matchedRow.length) {
                                self.showInlineFieldError($matchedRow, rawText);
                                if (!$firstInvalid) $firstInvalid = $matchedRow;
                                matched = true;
                            }
                        }

                        // 2. Keyword heuristic mapping for WooCommerce notices
                        if (!matched) {
                            var strongText = $li.find('strong').text().toLowerCase().replace('billing', '').trim();
                            var fullTextLower = rawText.toLowerCase();

                            var mappings = [
                                { keys: ['first name'], sel: '#billing_first_name_field, [name="billing_first_name"]' },
                                { keys: ['last name'], sel: '#billing_last_name_field, [name="billing_last_name"]' },
                                { keys: ['email'], sel: '#billing_email_field, [name="billing_email"]' },
                                { keys: ['phone'], sel: '#billing_phone_field, [name="billing_phone"]' },
                                { keys: ['country', 'region'], sel: '#billing_country_field, [name="billing_country"]' },
                                { keys: ['street', 'address'], sel: '#billing_address_1_field, [name="billing_address_1"]' },
                                { keys: ['apartment', 'suite'], sel: '#billing_address_2_field, [name="billing_address_2"]' },
                                { keys: ['city', 'town'], sel: '#billing_city_field, [name="billing_city"]' },
                                { keys: ['state', 'county'], sel: '#billing_state_field, [name="billing_state"]' },
                                { keys: ['postcode', 'zip'], sel: '#billing_postcode_field, [name="billing_postcode"]' }
                            ];

                            for (var m = 0; m < mappings.length; m++) {
                                var mapItem = mappings[m];
                                var matchedKey = false;
                                for (var k = 0; k < mapItem.keys.length; k++) {
                                    var kw = mapItem.keys[k];
                                    if ((strongText && strongText.indexOf(kw) !== -1) || fullTextLower.indexOf(kw) !== -1) {
                                        matchedKey = true;
                                        break;
                                    }
                                }
                                if (matchedKey) {
                                    var $targetRow = $form.find(mapItem.sel).closest('.form-row');
                                    if ($targetRow.length) {
                                        self.showInlineFieldError($targetRow, rawText);
                                        if (!$firstInvalid) $firstInvalid = $targetRow;
                                        matched = true;
                                        break;
                                    }
                                }
                            }
                        }

                        if (!matched) {
                            unmappedErrors.push(rawText);
                        }
                    });

                    // If any unmapped errors remain (payment error, terms checkbox, etc.), display in top notice
                    if (unmappedErrors.length && $notice.length) {
                        $notice.html('<ul class="woocommerce-error"><li>' + unmappedErrors.join('</li><li>') + '</li></ul>').slideDown(200);
                        $domNotice.hide();
                    } else if ($notice.length) {
                        $notice.slideUp(150);
                        $domNotice.hide();
                    }

                    // Reset button loading state on checkout error
                    var $ourBtn = self.$drawer.find('#wcps-btn-complete-order');
                    if ($ourBtn.length) {
                        $ourBtn.prop('disabled', false).removeClass('wcps-btn-loading');
                        var origText = $ourBtn.data('original-text');
                        if (origText) {
                            $ourBtn.find('.wcps-btn-text').text(origText);
                        }
                    }

                    // Scroll to first invalid field or top notice
                    if ($firstInvalid && $firstInvalid.length) {
                        self.$body.animate({
                            scrollTop: $firstInvalid.position().top + self.$body.scrollTop() - 30
                        }, 300);
                        $firstInvalid.find('input, select, textarea').first().focus();
                    } else if ($notice.is(':visible')) {
                        self.$body.animate({
                            scrollTop: $notice.position().top + self.$body.scrollTop() - 20
                        }, 300);
                    }
                }
            });

            // Automatically enforce place order button visibility on checkout updates across all themes
            $(document.body).on('updated_checkout init_checkout payment_method_selected update_checkout', function () {
                self.enforcePlaceOrderButtonVisibility();
            });

            // Use MutationObserver for instant enforcement when theme or WooCommerce replaces #order_review or #payment
            if (window.MutationObserver && self.$drawer.length) {
                try {
                    var observer = new MutationObserver(function () {
                        self.enforcePlaceOrderButtonVisibility();
                    });
                    observer.observe(self.$drawer[0], { childList: true, subtree: true });
                } catch (e) {}
            }
        },

        loadInitialCart: function () {
            this.fetchCart();
            this.initAutoFill();
        },

        toggleDrawer: function () {
            if (this.isOpen) {
                this.closeDrawer();
            } else {
                this.openDrawer();
            }
        },

        openDrawer: function () {
            this.isOpen = true;
            this.$drawer.addClass('is-open').attr('aria-hidden', 'false');
            $('body').addClass('wcps-drawer-active');
            this.recordAnalyticsEvent('open', 0);
            this.initAutoFill();
            this.enforcePlaceOrderButtonVisibility();
            // Trigger native WooCommerce checkout recalculation
            $(document.body).trigger('update_checkout');
        },

        closeDrawer: function () {
            this.isOpen = false;
            this.$drawer.removeClass('is-open').attr('aria-hidden', 'true');
            $('body').removeClass('wcps-drawer-active');
        },

        bounceLauncher: function () {
            var self = this;
            if (this.$launcher.length) {
                this.$launcher.addClass('wcps-bounce');
                setTimeout(function () {
                    self.$launcher.removeClass('wcps-bounce');
                }, 800);
            }
        },

        fetchCart: function (callback) {
            var self = this;
            $.ajax({
                url: proddisp_cart_params.ajax_url,
                type: 'POST',
                data: {
                    action: 'proddisp_get_cart',
                    nonce: proddisp_cart_params.nonce
                },
                success: function (res) {
                    if (res.success && res.data) {
                        self.renderCart(res.data);
                        if (typeof callback === 'function') {
                            callback(res.data);
                        }
                    }
                }
            });
        },

        scheduleQtyUpdate: function (itemKey, quantity) {
            var self = this;
            clearTimeout(this.updateTimer);
            this.updateTimer = setTimeout(function () {
                self.updateQuantity(itemKey, quantity);
            }, 350);
        },

        updateQuantity: function (itemKey, quantity) {
            var self = this;
            var $item = this.$drawer.find('[data-cart-item-key="' + itemKey + '"]');
            $item.addClass('wcps-loading-shade');

            $.ajax({
                url: proddisp_cart_params.ajax_url,
                type: 'POST',
                data: {
                    action: 'proddisp_update_cart_quantity',
                    nonce: proddisp_cart_params.nonce,
                    cart_item_key: itemKey,
                    quantity: quantity
                },
                success: function (res) {
                    if (res.success && res.data) {
                        self.renderCart(res.data);
                    }
                },
                complete: function () {
                    $item.removeClass('wcps-loading-shade');
                }
            });
        },

        removeItem: function (itemKey) {
            var self = this;
            $.ajax({
                url: proddisp_cart_params.ajax_url,
                type: 'POST',
                data: {
                    action: 'proddisp_remove_cart_item',
                    nonce: proddisp_cart_params.nonce,
                    cart_item_key: itemKey
                },
                success: function (res) {
                    if (res.success && res.data) {
                        self.renderCart(res.data);
                    }
                }
            });
        },

        applyCoupon: function () {
            var self = this;
            var code = $.trim(this.$couponInput.val());
            if (!code) {
                return;
            }

            this.$couponSubmit.prop('disabled', true);
            this.$couponMsg.html('').removeClass('error success');

            $.ajax({
                url: proddisp_cart_params.ajax_url,
                type: 'POST',
                data: {
                    action: 'proddisp_apply_cart_coupon',
                    nonce: proddisp_cart_params.nonce,
                    coupon_code: code
                },
                success: function (res) {
                    if (res.success && res.data) {
                        self.$couponMsg.addClass('success').text(res.data.message || 'Coupon applied!');
                        self.$couponInput.val('');
                        self.renderCart(res.data);
                    } else {
                        var err = res.data ? res.data.message : 'Coupon error';
                        self.$couponMsg.addClass('error').text(err);
                    }
                },
                error: function () {
                    self.$couponMsg.addClass('error').text('An error occurred. Please try again.');
                },
                complete: function () {
                    self.$couponSubmit.prop('disabled', false);
                }
            });
        },

        removeCoupon: function (code) {
            var self = this;
            if (!code) return;

            $.ajax({
                url: proddisp_cart_params.ajax_url,
                type: 'POST',
                data: {
                    action: 'proddisp_remove_cart_coupon',
                    nonce: proddisp_cart_params.nonce,
                    coupon_code: code
                },
                success: function (res) {
                    if (res.success && res.data) {
                        self.$couponMsg.addClass('success').text(res.data.message || 'Coupon removed');
                        setTimeout(function () {
                            self.$couponMsg.html('').removeClass('success');
                        }, 3000);
                        self.renderCart(res.data);
                    }
                }
            });
        },

        renderCart: function (data) {
            // Update items HTML
            this.$itemsWrapper.html(data.html);

            // Update badge & counts
            var count = data.count || 0;
            this.$badge.text(count);
            if (count > 0) {
                this.$badge.addClass('has-items');
            } else {
                this.$badge.removeClass('has-items');
            }
            this.$headerCount.text(count);

            // Update Subtotal
            this.$subtotalAmount.html(data.subtotal_html || '0');

            // Update Discounts & Total with delete mark when discount is active
            if (data.has_discount && data.applied_coupons && data.applied_coupons.length > 0) {
                var discountsHtml = '';
                data.applied_coupons.forEach(function (c) {
                    discountsHtml += '<div class="wcps-cart-discount-row">' +
                        '<span class="wcps-discount-label"><i class="fas fa-tag"></i> Coupon (' + c.code + '):</span>' +
                        '<span class="wcps-discount-value">-' + c.discount_html + '</span>' +
                        '<button type="button" class="wcps-btn-remove-coupon" data-coupon="' + c.code + '" title="Remove coupon">&times;</button>' +
                        '</div>';
                });
                this.$discountsWrapper.html(discountsHtml).show();

                // Show original subtotal with delete mark (strike-through) and reduced final total
                this.$originalTotal.html(data.subtotal_html).show();
                this.$finalTotal.html(data.total_html);
            } else {
                this.$discountsWrapper.html('').hide();
                this.$originalTotal.html('').hide();
                this.$finalTotal.html(data.total_html || data.subtotal_html);
            }

            // Render Suggested Coupons
            if (data.suggested_coupons && data.suggested_coupons.length > 0) {
                var chipsHtml = '';
                data.suggested_coupons.forEach(function (c) {
                    var appliedClass = c.is_applied ? 'applied' : '';
                    var actionText = c.is_applied ? '<i class="fas fa-check"></i> Applied' : '<i class="fas fa-plus"></i> Apply';
                    chipsHtml += '<button type="button" class="wcps-coupon-chip ' + appliedClass + '" data-code="' + c.code + '" ' + (c.is_applied ? 'disabled' : '') + ' title="' + (c.description || c.code) + '">' +
                        '<span class="wcps-chip-badge">' + c.discount + '</span>' +
                        '<strong class="wcps-chip-code">' + c.code + '</strong>' +
                        '<span class="wcps-chip-action">' + actionText + '</span>' +
                        '</button>';
                });
                this.$suggestedChipsList.html(chipsHtml);
                this.$suggestedCoupons.show();
            } else {
                this.$suggestedCoupons.hide();
            }

            // Free Shipping Progress
            if (data.shipping) {
                var s = data.shipping;
                this.$shippingProgressFill.css('width', s.percent + '%');
                if (s.unlocked) {
                    this.$shippingMsg.html('<span class="wcps-ship-unlocked">' + (s.success_msg || 'Free Shipping Unlocked!') + '</span>');
                    this.$shippingProgressFill.addClass('unlocked');
                } else {
                    this.$shippingMsg.html('<span>' + s.progress_msg + '</span>');
                    this.$shippingProgressFill.removeClass('unlocked');
                }
            }

            // Hide/Show footer & embedded checkout based on empty state
            if (data.empty) {
                this.$drawer.find('.wcps-embedded-checkout-section').hide();
                this.$drawer.find('.wcps-cart-footer').hide();
                this.$drawer.find('.wcps-free-shipping-container').hide();
            } else {
                this.$drawer.find('.wcps-embedded-checkout-section').show();
                this.$drawer.find('.wcps-cart-footer').show();
                this.$drawer.find('.wcps-free-shipping-container').show();
                this.enforcePlaceOrderButtonVisibility();
                // Trigger native WooCommerce checkout update
                $(document.body).trigger('update_checkout');
            }
        },

        initAutoFill: function () {
            var self = this;
            var storageKey = 'wcps_side_cart_autofill_data';
            var $autofillBtn = $('#wcps-btn-autofill');
            var $clearBtn = $('#wcps-btn-clear-autofill');

            // Check if stored data exists
            var stored = null;
            try {
                stored = JSON.parse(localStorage.getItem(storageKey));
            } catch (e) {
                stored = null;
            }

            if (stored && typeof stored === 'object' && Object.keys(stored).length > 0) {
                $clearBtn.show();
                $autofillBtn.addClass('has-saved-data');
            } else {
                $clearBtn.hide();
                $autofillBtn.removeClass('has-saved-data');
            }

            // Click Auto-fill Button
            $autofillBtn.off('click').on('click', function (e) {
                e.preventDefault();
                try {
                    var data = JSON.parse(localStorage.getItem(storageKey));
                    if (!data || Object.keys(data).length === 0) {
                        CartManager.showModal({
                            title: 'No Saved Details Found',
                            message: 'You have not saved any checkout details yet. Simply enter your delivery details once below, and they will be securely remembered in your browser for instant 1-click checkout on future visits!',
                            icon: 'info',
                            iconClass: 'fas fa-bolt',
                            confirmText: 'Got It'
                        });
                        return;
                    }

                    // Set country first so WooCommerce country/state switcher loads state options
                    if (data.billing_country) {
                        $('#billing_country').val(data.billing_country).trigger('change');
                    }

                    setTimeout(function () {
                        $.each(data, function (fieldId, val) {
                            if (fieldId !== 'billing_country') {
                                var $field = $('#' + fieldId);
                                if ($field.length) {
                                    $field.val(val).trigger('change');
                                }
                            }
                        });

                        // Recalculate WooCommerce shipping/taxes for the auto-filled address
                        $(document.body).trigger('update_checkout');
                    }, 100);

                    $autofillBtn.html('<i class="fas fa-check"></i> Auto-Filled!').addClass('applied');
                    setTimeout(function () {
                        $autofillBtn.html('<i class="fas fa-magic"></i> Auto-Fill').removeClass('applied');
                    }, 2500);
                } catch (err) {
                    console.error('Error applying autofill:', err);
                }
            });

            // Click Clear Stored Info Button
            $clearBtn.off('click').on('click', function (e) {
                e.preventDefault();
                CartManager.showModal({
                    title: 'Clear Saved Details?',
                    message: 'Are you sure you want to remove your saved customer information from this browser? You can always save them again on your next order.',
                    icon: 'warning',
                    iconClass: 'fas fa-trash-alt',
                    confirmText: 'Yes, Clear Info',
                    cancelText: 'Cancel',
                    onConfirm: function () {
                        localStorage.removeItem(storageKey);
                        $clearBtn.hide();
                        $autofillBtn.removeClass('has-saved-data');
                    }
                });
            });

            var saveProfile = function () {
                self.saveCustomerProfile();
            };

            $(document).on('change blur', '.wcps-direct-checkout-form input, .wcps-direct-checkout-form select', saveProfile);
            $(document).on('submit', 'form.wcps-direct-checkout-form', saveProfile);
        },

        saveCustomerProfile: function () {
            var storageKey = 'wcps_side_cart_autofill_data';
            var $form = this.$drawer.find('.wcps-direct-checkout-form');
            var billingFieldIds = [
                'billing_first_name', 'billing_last_name', 'billing_company',
                'billing_country', 'billing_address_1', 'billing_address_2',
                'billing_city', 'billing_state', 'billing_postcode',
                'billing_phone', 'billing_email'
            ];

            var currentData = {};
            billingFieldIds.forEach(function (id) {
                var $field = $form.length ? $form.find('#' + id) : $('#' + id);
                if (!$field.length && $form.length) {
                    $field = $form.find('[name="' + id + '"]');
                }
                var val = $field.val();
                if (val && typeof val === 'string' && val.trim() !== '') {
                    currentData[id] = val.trim();
                }
            });

            if (Object.keys(currentData).length > 0) {
                try {
                    localStorage.setItem(storageKey, JSON.stringify(currentData));
                    $('#wcps-btn-clear-autofill').show();
                    $('#wcps-btn-autofill').addClass('has-saved-data');
                } catch (e) {
                    // Ignore private browsing or quota limits
                }
            }
        },

        recordAnalyticsEvent: function (actionType, productId) {
            $.post(proddisp_cart_params.ajax_url, {
                action: 'proddisp_record_cart_event',
                event_action: actionType,
                product_id: productId || 0
            });
        },

        showModal: function (options) {
            var opts = $.extend({
                title: 'Notice',
                message: '',
                icon: 'info',
                iconClass: 'fas fa-info-circle',
                confirmText: 'Got It',
                cancelText: null,
                onConfirm: null,
                onCancel: null
            }, options);

            $('#wcps-cart-modal-container').remove();

            var iconHtml = '<i class="' + opts.iconClass + '"></i>';
            var cancelBtnHtml = opts.cancelText ? '<button type="button" class="wcps-cart-modal-btn-cancel">' + opts.cancelText + '</button>' : '';

            var modalHtml = 
                '<div id="wcps-cart-modal-container" class="wcps-cart-modal-backdrop">' +
                    '<div class="wcps-cart-modal-box">' +
                        '<div class="wcps-cart-modal-icon ' + opts.icon + '">' + iconHtml + '</div>' +
                        '<h4 class="wcps-cart-modal-title">' + opts.title + '</h4>' +
                        '<p class="wcps-cart-modal-text">' + opts.message + '</p>' +
                        '<div class="wcps-cart-modal-actions">' +
                            cancelBtnHtml +
                            '<button type="button" class="wcps-cart-modal-btn-confirm">' + opts.confirmText + '</button>' +
                        '</div>' +
                    '</div>' +
                '</div>';

            var $modal = $(modalHtml).appendTo('body');
            setTimeout(function () {
                $modal.addClass('is-visible');
            }, 10);

            var closeModal = function () {
                $modal.removeClass('is-visible');
                setTimeout(function () {
                    $modal.remove();
                }, 260);
            };

            $modal.find('.wcps-cart-modal-btn-confirm').on('click', function () {
                closeModal();
                if (typeof opts.onConfirm === 'function') {
                    opts.onConfirm();
                }
            });

            $modal.find('.wcps-cart-modal-btn-cancel').on('click', function () {
                closeModal();
                if (typeof opts.onCancel === 'function') {
                    opts.onCancel();
                }
            });

            $modal.on('click', function (e) {
                if ($(e.target).is('#wcps-cart-modal-container')) {
                    closeModal();
                    if (typeof opts.onCancel === 'function') {
                        opts.onCancel();
                    }
                }
            });
        },

        showInlineFieldError: function ($fieldRow, message) {
            if (!$fieldRow || !$fieldRow.length) return;
            $fieldRow.addClass('woocommerce-invalid wcps-field-error');
            $fieldRow.find('.wcps-field-error-text').remove();

            var $err = $('<span class="wcps-field-error-text" role="alert"></span>').text(message);
            var $wrapper = $fieldRow.find('.woocommerce-input-wrapper');
            if ($wrapper.length) {
                $wrapper.after($err);
            } else {
                $fieldRow.append($err);
            }
        },

        clearInlineFieldErrors: function () {
            var $form = this.$drawer.find('.wcps-direct-checkout-form');
            if ($form.length) {
                $form.find('.wcps-field-error-text').remove();
                $form.find('.form-row').removeClass('woocommerce-invalid wcps-field-error');
            }
        },

        enforcePlaceOrderButtonVisibility: function () {
            var btnDisplay = (this.settings && this.settings.one_click_button_display) ||
                             this.$drawer.attr('data-button-display') ||
                             this.$drawer.find('.wcps-direct-checkout-form').attr('data-button-display') ||
                             'both';

            var isFooterOnly = btnDisplay === 'footer_only' ||
                               this.$drawer.hasClass('wcps-hide-wc-place-order') ||
                               this.$drawer.find('.wcps-hide-wc-place-order').length > 0;

            if (isFooterOnly) {
                var $wcButtons = this.$drawer.find('#place_order, button[name="woocommerce_checkout_place_order"], input[name="woocommerce_checkout_place_order"], .place-order button, .place-order input[type="submit"], .form-row.place-order button, .form-row.place-order input[type="submit"]');
                if ($wcButtons.length) {
                    $wcButtons.css({
                        'display': 'none',
                        'visibility': 'hidden',
                        'height': '0',
                        'min-height': '0',
                        'max-height': '0',
                        'padding': '0',
                        'margin': '0',
                        'border': 'none',
                        'font-size': '0',
                        'line-height': '0',
                        'opacity': '0',
                        'pointer-events': 'none'
                    }).attr('aria-hidden', 'true');
                }
            }
        }
    };

    $(document).ready(function () {
        CartManager.init();
    });

})(jQuery);
