/**
 * Wishlist Sidebar JavaScript functionality
 */
(function($) {
    'use strict';

    const WishlistSidebar = {
        settings: {},
        isOpen: false,
        products: [],
        
        // Initialize the wishlist sidebar
        init() {
            this.loadSettings();
            this.bindEvents();
            this.createFloatingButton();
            this.createSidebar();
            this.loadWishlistData();
        },

        // Load wishlist settings from backend
        loadSettings() {
            // Default settings (will be overridden by backend)
            this.settings = {
                enable_wishlist: false,
                enable_floating_button: false,
                floating_button_position: 'bottom-right',
                floating_button_style: 'circle',
                floating_button_color: '#e91e63',
                floating_button_text_color: '#ffffff',
                floating_button_size: 'medium',
                sidebar_width: 400,
                enable_quantity_controls: true,
                enable_total_calculation: true,
                show_product_images: true,
                auto_remove_after_cart: false
            };

            // Load settings from localized script if available
            if (typeof proddisp_wishlist_settings !== 'undefined') {
                this.settings = { ...this.settings, ...proddisp_wishlist_settings };
            }
        },

        // Bind all event listeners
        bindEvents() {
            // Floating button click (handle both class names)
            $(document).on('click', '.wcps-floating-wishlist-btn, .proddisp-floating-wishlist', this.toggleSidebar.bind(this));
            
            // Sidebar close
            $(document).on('click', '.wcps-wishlist-sidebar-close, .wcps-wishlist-sidebar-overlay', this.closeSidebar.bind(this));
            
            // Quantity controls
            $(document).on('click', '.wcps-wishlist-qty-plus', this.increaseQuantity.bind(this));
            $(document).on('click', '.wcps-wishlist-qty-minus', this.decreaseQuantity.bind(this));
            $(document).on('change', '.wcps-wishlist-qty-input', this.updateQuantity.bind(this));
            
            // Remove from wishlist
            $(document).on('click', '.wcps-wishlist-sidebar-remove', this.removeFromWishlist.bind(this));
            
            // Add to cart from sidebar
            $(document).on('click', '.wcps-wishlist-sidebar-add-to-cart', this.addToCartFromSidebar.bind(this));
            
            // Checkout and wishlist page buttons
            $(document).on('click', '.wcps-wishlist-checkout-btn', this.goToCheckout.bind(this));
            $(document).on('click', '.wcps-wishlist-page-btn', this.goToWishlistPage.bind(this));
            
            // Listen for wishlist updates
            $(document).on('wcps_wishlist_updated', this.loadWishlistData.bind(this));
            
            // Escape key to close sidebar
            $(document).on('keydown', (e) => {
                if (e.key === 'Escape' && this.isOpen) {
                    this.closeSidebar();
                }
            });
        },

        // Enhance existing floating button or create new one
        createFloatingButton() {
            if (!this.settings.enable_wishlist || !this.settings.enable_floating_button) {
                console.log('Floating button not created:', {
                    enable_wishlist: this.settings.enable_wishlist,
                    enable_floating_button: this.settings.enable_floating_button
                });
                return;
            }

            console.log('Setting up floating button...');
            
            // Check if floating button already exists (created by PHP)
            let $existingButton = $('#proddisp-floating-wishlist');
            
            if ($existingButton.length) {
                console.log('Enhancing existing floating button for sidebar');
                // Add sidebar classes to existing button
                $existingButton.addClass('wcps-floating-wishlist-btn');
                
                // Make sure it has the right click handler (will be bound by bindEvents)
                return;
            }

            // If no existing button, create new one
            console.log('Creating new floating button...');
            const buttonHtml = `
                <div id="proddisp-floating-wishlist" class="wcps-floating-wishlist-btn proddisp-floating-wishlist ${this.settings.floating_button_style} ${this.settings.floating_button_size} ${this.settings.floating_button_position}"
                     style="background-color: ${this.settings.floating_button_color}; color: ${this.settings.floating_button_text_color};">
                    <span class="proddisp-floating-icon">
                        <i class="fas fa-heart"></i>
                    </span>
                    <span class="wcps-wishlist-count proddisp-floating-count">0</span>
                </div>
            `;

            $('body').append(buttonHtml);
            console.log('New floating button HTML appended to body');
        },

        // Create sidebar
        createSidebar() {
            if (!this.settings.enable_wishlist) {
                console.log('Sidebar not created: wishlist disabled');
                return;
            }
            
            console.log('Creating sidebar...');

            const sidebarHtml = `
                <div class="wcps-wishlist-sidebar-overlay"></div>
                <div class="wcps-wishlist-sidebar" style="width: ${this.settings.sidebar_width}px;">
                    <div class="wcps-wishlist-sidebar-header">
                        <h3>
                            <i class="fas fa-heart"></i>
                            My Wishlist
                            <span class="wcps-wishlist-sidebar-count">(0)</span>
                        </h3>
                        <button class="wcps-wishlist-sidebar-close">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                    <div class="wcps-wishlist-sidebar-content">
                        <div class="wcps-wishlist-sidebar-products">
                            <!-- Products will be loaded here -->
                        </div>
                    </div>
                    <div class="wcps-wishlist-sidebar-footer">
                        <div class="wcps-wishlist-total" style="display: ${this.settings.enable_total_calculation ? 'block' : 'none'};">
                            <strong>Total: <span class="wcps-wishlist-total-amount">$0.00</span></strong>
                        </div>
                        <div class="wcps-wishlist-sidebar-actions">
                            <button class="wcps-wishlist-checkout-btn wcps-btn wcps-btn-primary">
                                <i class="fas fa-shopping-cart"></i>
                                Go to Checkout
                            </button>
                            <button class="wcps-wishlist-page-btn wcps-btn wcps-btn-outline">
                                <i class="fas fa-heart"></i>
                                Wishlist Page
                            </button>
                        </div>
                    </div>
                </div>
            `;

            $('body').append(sidebarHtml);
            console.log('Sidebar HTML appended to body');
        },

        // Toggle sidebar
        toggleSidebar() {
            console.log('Toggle sidebar clicked, isOpen:', this.isOpen);
            if (this.isOpen) {
                this.closeSidebar();
            } else {
                this.openSidebar();
            }
        },

        // Open sidebar
        openSidebar() {
            console.log('Opening sidebar...');
            this.isOpen = true;
            
            const $overlay = $('.wcps-wishlist-sidebar-overlay');
            const $sidebar = $('.wcps-wishlist-sidebar');
            
            console.log('Sidebar elements found:', {
                overlay: $overlay.length,
                sidebar: $sidebar.length
            });
            
            if ($sidebar.length === 0) {
                console.error('Sidebar HTML not found! Creating sidebar...');
                this.createSidebar();
            }
            
            // Always re-select elements to ensure we have the latest
            const $currentOverlay = $('.wcps-wishlist-sidebar-overlay');
            const $currentSidebar = $('.wcps-wishlist-sidebar');
            
            console.log('Adding active classes to:', {
                overlay: $currentOverlay.length,
                sidebar: $currentSidebar.length
            });
            
            $currentOverlay.addClass('active');
            $currentSidebar.addClass('active');
            
            // Force the active class and transform
            $currentSidebar.css('transform', 'translateX(0)');
            
            console.log('Active class added, checking:', $currentSidebar.hasClass('active'));
            
            $('body').addClass('wcps-wishlist-sidebar-open');
            
            // Debug: Check if classes are applied and styles
            setTimeout(() => {
                const $sidebarCheck = $('.wcps-wishlist-sidebar');
                console.log('Sidebar debug info:', {
                    hasActiveClass: $sidebarCheck.hasClass('active'),
                    transform: $sidebarCheck.css('transform'),
                    width: $sidebarCheck.css('width'),
                    zIndex: $sidebarCheck.css('z-index'),
                    position: $sidebarCheck.css('position'),
                    right: $sidebarCheck.css('right'),
                    visibility: $sidebarCheck.css('visibility'),
                    display: $sidebarCheck.css('display')
                });
                
                // Force show if still not visible
                if (!$sidebarCheck.hasClass('active') || $sidebarCheck.css('transform').includes('400')) {
                    console.log('Force showing sidebar...');
                    $sidebarCheck.addClass('active').css({
                        'transform': 'translateX(0)',
                        'right': '0px'
                    });
                }
            }, 100);
            
            this.loadWishlistData();
        },

        // Close sidebar
        closeSidebar() {
            console.log('Closing sidebar...');
            this.isOpen = false;
            
            const $overlay = $('.wcps-wishlist-sidebar-overlay');
            const $sidebar = $('.wcps-wishlist-sidebar');
            
            $overlay.removeClass('active');
            $sidebar.removeClass('active');
            $('body').removeClass('wcps-wishlist-sidebar-open');
            
            // Force the transform to slide out
            $sidebar.css('transform', 'translateX(100%)');
        },

        // Load wishlist data from backend
        loadWishlistData() {
            // Use the correct AJAX parameters
            const ajaxUrl = (typeof proddisp_params !== 'undefined') ? proddisp_params.ajax_url : 
                           (typeof wcps_params !== 'undefined') ? wcps_params.ajax_url : 
                           ajaxurl || '/wp-admin/admin-ajax.php';
            
            const nonce = (typeof proddisp_params !== 'undefined') ? proddisp_params.nonce : 
                         (typeof wcps_params !== 'undefined') ? wcps_params.nonce : '';

            $.ajax({
                url: ajaxUrl,
                type: 'POST',
                data: {
                    action: 'proddisp_get_wishlist_data',
                    nonce: nonce
                },
                success: (response) => {
                    if (response.success) {
                        this.products = response.data.products;
                        
                        // Store currency symbol from response if available
                        if (response.data.currency_symbol) {
                            this.currencySymbol = response.data.currency_symbol;
                        }
                        
                        this.updateSidebarContent(response.data);
                        this.updateFloatingButtonCount(response.data.count);
                    }
                },
                error: () => {
                    console.error('Failed to load wishlist data');
                }
            });
        },

        // Update sidebar content
        updateSidebarContent(data) {
            const $container = $('.wcps-wishlist-sidebar-products');
            const $count = $('.wcps-wishlist-sidebar-count');
            const $total = $('.wcps-wishlist-total-amount');

            // Update count
            $count.text(`(${data.count})`);

            // Update total - use HTML to preserve WooCommerce formatting
            if (this.settings.enable_total_calculation) {
                $total.html(data.total_price_html);
            }

            // Clear container
            $container.empty();

            if (data.products.length === 0) {
                $container.html(`
                    <div class="wcps-wishlist-sidebar-empty">
                        <div class="wcps-wishlist-empty-icon">
                            <i class="fas fa-heart"></i>
                        </div>
                        <h4>Your wishlist is empty</h4>
                        <p>Add products you love to see them here!</p>
                    </div>
                `);
                return;
            }

            // Render products
            data.products.forEach(product => {
                const productHtml = this.renderSidebarProduct(product);
                $container.append(productHtml);
            });
        },

        // Render individual product in sidebar
        renderSidebarProduct(product) {
            const imageHtml = this.settings.show_product_images && product.image ? 
                `<div class="wcps-wishlist-product-image">
                    <img src="${product.image[0]}" alt="${product.name}" />
                </div>` : '';

            const quantityControlsHtml = this.settings.enable_quantity_controls ? 
                `<div class="wcps-wishlist-qty-controls">
                    <button class="wcps-wishlist-qty-minus" data-product-id="${product.id}">-</button>
                    <input type="number" class="wcps-wishlist-qty-input" data-product-id="${product.id}" value="${product.quantity}" min="1" />
                    <button class="wcps-wishlist-qty-plus" data-product-id="${product.id}">+</button>
                </div>` : '';

            const totalPriceHtml = this.settings.enable_total_calculation ? 
                `<div class="wcps-wishlist-product-total">
                    ${this.calculateProductTotal(product)}
                </div>` : '';

            return `
                <div class="wcps-wishlist-sidebar-product" data-product-id="${product.id}">
                    ${imageHtml}
                    <div class="wcps-wishlist-product-details">
                        <div class="wcps-wishlist-product-header">
                            <h4 class="wcps-wishlist-product-name">
                                <a href="${product.permalink}">${product.name}</a>
                            </h4>
                            <button class="wcps-wishlist-sidebar-remove" data-product-id="${product.id}" title="Remove from wishlist">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                        <div class="wcps-wishlist-product-price">${product.price_html}</div>
                        ${quantityControlsHtml}
                        ${totalPriceHtml}
                        <div class="wcps-wishlist-product-actions">
                            ${product.is_purchasable && product.in_stock ? 
                                `<button class="wcps-wishlist-sidebar-add-to-cart" data-product-id="${product.id}">
                                    <i class="fas fa-cart-plus"></i>
                                    <span>Add to Cart</span>
                                </button>` : 
                                `<div class="wcps-out-of-stock">
                                    <i class="fas fa-exclamation-triangle"></i>
                                    <span>Out of Stock</span>
                                </div>`
                            }
                        </div>
                    </div>
                </div>
            `;
        },

        // Calculate product total based on quantity
        calculateProductTotal(product) {
            if (!product.price || !this.settings.enable_total_calculation) {
                return product.price_html;
            }

            const total = parseFloat(product.price) * parseInt(product.quantity);
            
            // Get currency symbol from available sources
            const currencySymbol = (typeof proddisp_params !== 'undefined' && proddisp_params.currency_symbol) ? 
                                  proddisp_params.currency_symbol : 
                                  (typeof wcps_params !== 'undefined' && wcps_params.currency_symbol) ? 
                                  wcps_params.currency_symbol : '$';
            
            // Use WooCommerce price format if available
            if (typeof wc_price !== 'undefined') {
                return wc_price(total);
            }
            
            return `<span class="woocommerce-Price-amount amount"><bdi><span class="woocommerce-Price-currencySymbol">${currencySymbol}</span>${total.toFixed(2)}</bdi></span>`;
        },

        // Update floating button count
        updateFloatingButtonCount(count) {
            const $count = $('.wcps-wishlist-count, .proddisp-floating-count');
            $count.text(count);
            
            if (count > 0) {
                $count.show().css('display', 'flex');
            } else {
                $count.hide();
            }
        },

        // Increase quantity
        increaseQuantity(e) {
            e.preventDefault();
            const productId = $(e.currentTarget).data('product-id');
            const $input = $(`.wcps-wishlist-qty-input[data-product-id="${productId}"]`);
            const currentQty = parseInt($input.val()) || 1;
            $input.val(currentQty + 1).trigger('change');
        },

        // Decrease quantity
        decreaseQuantity(e) {
            e.preventDefault();
            const productId = $(e.currentTarget).data('product-id');
            const $input = $(`.wcps-wishlist-qty-input[data-product-id="${productId}"]`);
            const currentQty = parseInt($input.val()) || 1;
            if (currentQty > 1) {
                $input.val(currentQty - 1).trigger('change');
            }
        },

        // Update quantity
        updateQuantity(e) {
            const productId = $(e.currentTarget).data('product-id');
            const quantity = Math.max(1, parseInt($(e.currentTarget).val()) || 1);
            
            // Update product quantity in local data
            const product = this.products.find(p => p.id == productId);
            if (product) {
                product.quantity = quantity;
                
                // Update total price display
                if (this.settings.enable_total_calculation) {
                    const $productTotal = $(`.wcps-wishlist-sidebar-product[data-product-id="${productId}"] .wcps-wishlist-product-total`);
                    $productTotal.html(this.calculateProductTotal(product));
                    
                    // Update overall total
                    this.updateOverallTotal();
                }
            }
        },

        // Update overall total
        updateOverallTotal() {
            if (!this.settings.enable_total_calculation) {
                return;
            }

            let total = 0;
            this.products.forEach(product => {
                if (product.price) {
                    total += parseFloat(product.price) * parseInt(product.quantity);
                }
            });

            // Get currency symbol from available sources
            const currencySymbol = (typeof proddisp_params !== 'undefined' && proddisp_params.currency_symbol) ? 
                                  proddisp_params.currency_symbol : 
                                  (typeof wcps_params !== 'undefined' && wcps_params.currency_symbol) ? 
                                  wcps_params.currency_symbol : '$';

            // Use WooCommerce price format for total
            const totalHtml = `<span class="woocommerce-Price-amount amount"><bdi><span class="woocommerce-Price-currencySymbol">${currencySymbol}</span>${total.toFixed(2)}</bdi></span>`;
            $('.wcps-wishlist-total-amount').html(totalHtml);
        },

        // Remove from wishlist
        removeFromWishlist(e) {
            e.preventDefault();
            const productId = $(e.currentTarget).data('product-id');
            
            const ajaxUrl = (typeof proddisp_params !== 'undefined') ? proddisp_params.ajax_url : 
                           (typeof wcps_params !== 'undefined') ? wcps_params.ajax_url : 
                           ajaxurl || '/wp-admin/admin-ajax.php';
            
            const nonce = (typeof proddisp_params !== 'undefined') ? proddisp_params.nonce : 
                         (typeof wcps_params !== 'undefined') ? wcps_params.nonce : '';
            
            $.ajax({
                url: ajaxUrl,
                type: 'POST',
                data: {
                    action: 'proddisp_remove_from_wishlist',
                    product_id: productId,
                    nonce: nonce
                },
                success: (response) => {
                    if (response.success) {
                        // Remove product from sidebar with animation
                        $(`.wcps-wishlist-sidebar-product[data-product-id="${productId}"]`).fadeOut(300, function() {
                            $(this).remove();
                        });
                        
                        // Update local data
                        this.products = this.products.filter(p => p.id != productId);
                        
                        // Update counts and totals
                        this.updateFloatingButtonCount(response.data.count);
                        this.updateOverallTotal();
                        
                        // Update sidebar count
                        $('.wcps-wishlist-sidebar-count').text(`(${response.data.count})`);
                        
                        // Update main wishlist manager count if available
                        if (typeof window.WishlistManager !== 'undefined') {
                            window.WishlistManager.updateWishlistCount(response.data.count);
                            window.WishlistManager.updateFloatingButtonCount(response.data.count);
                        }
                        
                        // Show empty state if no products
                        if (this.products.length === 0) {
                            $('.wcps-wishlist-sidebar-products').html(`
                                <div class="wcps-wishlist-sidebar-empty">
                                    <div class="wcps-wishlist-empty-icon">
                                        <i class="fas fa-heart"></i>
                                    </div>
                                    <h4>Your wishlist is empty</h4>
                                    <p>Add products you love to see them here!</p>
                                </div>
                            `);
                        }
                        
                        // Trigger event for other scripts
                        $(document).trigger('wcps_wishlist_updated', [response.data.count]);
                        
                        this.showNotification(response.data.message, 'success');
                    } else {
                        this.showNotification(response.data.message || 'Failed to remove from wishlist', 'error');
                    }
                },
                error: () => {
                    this.showNotification('Failed to remove from wishlist', 'error');
                }
            });
        },

        // Add to cart from sidebar
        addToCartFromSidebar(e) {
            e.preventDefault();
            const productId = $(e.currentTarget).data('product-id');
            const product = this.products.find(p => p.id == productId);
            const quantity = product ? product.quantity : 1;
            
            const $button = $(e.currentTarget);
            $button.addClass('loading').prop('disabled', true);
            
            const ajaxUrl = (typeof proddisp_params !== 'undefined') ? proddisp_params.ajax_url : 
                           (typeof wcps_params !== 'undefined') ? wcps_params.ajax_url : 
                           ajaxurl || '/wp-admin/admin-ajax.php';
            
            const nonce = (typeof proddisp_params !== 'undefined') ? proddisp_params.nonce : 
                         (typeof wcps_params !== 'undefined') ? wcps_params.nonce : '';
            
            $.ajax({
                url: ajaxUrl,
                type: 'POST',
                data: {
                    action: 'proddisp_add_to_cart',
                    product_id: productId,
                    quantity: quantity,
                    nonce: nonce
                },
                success: (response) => {
                    if (response.success) {
                        // Update cart fragments if available
                        if (response.data.fragments) {
                            $.each(response.data.fragments, function(key, value) {
                                $(key).replaceWith(value);
                            });
                        }
                        
                        // Trigger cart update event
                        $('body').trigger('added_to_cart', [response.data.fragments, response.data.cart_hash, $button]);
                        
                        // Auto remove from wishlist if setting is enabled
                        if (this.settings.auto_remove_after_cart) {
                            this.removeFromWishlist({ currentTarget: $(`.wcps-wishlist-sidebar-remove[data-product-id="${productId}"]`)[0], preventDefault: () => {} });
                        }
                        
                        this.showNotification(response.data.message, 'success');
                    } else {
                        this.showNotification(response.data.message || 'Failed to add to cart', 'error');
                    }
                },
                error: () => {
                    this.showNotification('Failed to add to cart', 'error');
                },
                complete: () => {
                    $button.removeClass('loading').prop('disabled', false);
                }
            });
        },

        // Go to checkout
        goToCheckout() {
            const checkoutUrl = (typeof proddisp_params !== 'undefined' && proddisp_params.checkout_url) ||
                                (typeof proddisp_wishlist_settings !== 'undefined' && proddisp_wishlist_settings.checkout_url) ||
                                (typeof proddispCart !== 'undefined' && proddispCart.checkout_url) ||
                                '/checkout/';
            window.location.href = checkoutUrl;
        },

        // Go to wishlist page
        goToWishlistPage() {
            const wishlistPageUrl = (typeof proddisp_params !== 'undefined' && proddisp_params.wishlist_page_url) ||
                                    (typeof proddisp_wishlist_settings !== 'undefined' && proddisp_wishlist_settings.wishlist_page_url) ||
                                    '/wishlist/';
            window.location.href = wishlistPageUrl;
        },

        // Show notification
        showNotification(message, type = 'info') {
            // Remove existing notifications
            $('.wcps-notification-sidebar').remove();
            
            const $notification = $(`
                <div class="wcps-notification-sidebar wcps-notification-sidebar-${type}">
                    <span class="wcps-notification-sidebar-message">${message}</span>
                    <button class="wcps-notification-sidebar-close">&times;</button>
                </div>
            `);
            
            $('body').append($notification);
            
            // Show notification
            setTimeout(() => {
                $notification.addClass('show');
            }, 100);
            
            // Auto hide after 5 seconds
            setTimeout(() => {
                this.hideNotification($notification);
            }, 5000);
            
            // Close button
            $notification.find('.wcps-notification-sidebar-close').on('click', () => {
                this.hideNotification($notification);
            });
        },

        // Hide notification
        hideNotification($notification) {
            $notification.removeClass('show');
            setTimeout(() => {
                $notification.remove();
            }, 300);
        }
    };

    // Initialize when document is ready
    $(document).ready(() => {
        console.log('Initializing WishlistSidebar...');
        
        // Check if sidebar CSS is loaded
        const testElement = $('<div class="wcps-wishlist-sidebar" style="position: absolute; top: -9999px;"></div>');
        $('body').append(testElement);
        const hasCSS = testElement.css('z-index') === '9999';
        testElement.remove();
        console.log('Sidebar CSS loaded:', hasCSS);
        
        // Wait a bit to ensure main wishlist is initialized first
        setTimeout(() => {
            WishlistSidebar.init();
        }, 100);
    });

    // Make it globally available
    window.WishlistSidebar = WishlistSidebar;

})(jQuery);