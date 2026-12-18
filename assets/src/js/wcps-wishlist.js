/**
 * Wishlist page JavaScript functionality
 */
(function($) {
    'use strict';

    const WishlistManager = {
        // Initialize the wishlist functionality
        init() {
            this.bindEvents();
            this.updateWishlistCount();
            this.loadInitialWishlistCount();
        },

        // Load initial wishlist count
        loadInitialWishlistCount() {
            $.ajax({
                url: proddisp_params.ajax_url,
                type: 'POST',
                data: {
                    action: 'proddisp_get_wishlist',
                    nonce: proddisp_params.nonce
                },
                success: (response) => {
                    if (response.success) {
                        this.updateWishlistCount(response.data.count);
                        this.updateFloatingButtonCount(response.data.count);
                        
                        // Also update sidebar count if available
                        if (typeof window.WishlistSidebar !== 'undefined') {
                            window.WishlistSidebar.updateFloatingButtonCount(response.data.count);
                        }
                    }
                },
                error: () => {
                    console.log('Failed to load initial wishlist count');
                }
            });
        },

        // Bind all event listeners
        bindEvents() {
            // Wishlist toggle buttons (main functionality)
            $(document).on('click', '.proddisp-wishlist-button, .wcps-wishlist-button', this.toggleWishlist.bind(this));
           
            // Remove from wishlist buttons
            $(document).on('click', '.wcps-wishlist-remove-item, .wcps-wishlist-remove-btn', this.removeFromWishlist.bind(this));
            
            // Add to cart from wishlist
            $(document).on('click', '.wcps-wishlist-add-to-cart', this.addToCartFromWishlist.bind(this));
            
            // Floating button click (open sidebar if available, otherwise modal)
            $(document).on('click', '#proddisp-floating-wishlist, .proddisp-floating-wishlist, .wcps-floating-wishlist-btn', function(e) {
                e.preventDefault();
                console.log('Floating button clicked');
                
                // Check if sidebar functionality is available and sidebar assets are loaded
                if (typeof window.WishlistSidebar !== 'undefined' && 
                    window.WishlistSidebar.toggleSidebar && 
                    $('.wcps-wishlist-sidebar').length > 0) {
                    console.log('Opening sidebar');
                    window.WishlistSidebar.toggleSidebar();
                } else {
                    console.log('Opening modal (sidebar not available)');
                    WishlistManager.openWishlistModal();
                }
            });
            
            // Modal close
            $(document).on('click', '.wcps-modal-close, .wcps-modal.wishlist-modal-container', function(e) {
                if (e.target === this) {
                    WishlistManager.closeWishlistModal();
                }
            });
            
        },

        // Toggle wishlist item
        toggleWishlist(e) {
            e.preventDefault();
            
            const $button = $(e.currentTarget);
            const productId = $button.data('product-id') || $button.data('product_id');
            
            if (!productId) {
                this.showNotification('Invalid product ID', 'error');
                return;
            }

            // Show loading state
            this.setButtonLoading($button, true);

            $.ajax({
                url: proddisp_params.ajax_url,
                type: 'POST',
                data: {
                    action: 'proddisp_toggle_wishlist',
                    product_id: productId,
                    nonce: proddisp_params.nonce
                },
                success: (response) => {
                    if (response.success) {
                        // Update all wishlist buttons for this product
                        $(`.proddisp-wishlist-button[data-product-id="${productId}"], .wcps-wishlist-button[data-product-id="${productId}"]`).each(function() {
                            WishlistManager.updateButtonState($(this), response.data.in_wishlist);
                        });
                        
                        this.updateWishlistCount(response.data.count);
                        this.showNotification(response.data.message, 'success');
                        
                        // Update floating button count if it exists
                        this.updateFloatingButtonCount(response.data.count);
                        
                        // Also update sidebar count if sidebar is available
                        if (typeof window.WishlistSidebar !== 'undefined') {
                            window.WishlistSidebar.updateFloatingButtonCount(response.data.count);
                        }
                    } else {
                        this.showNotification(response.data.message || 'Failed to update wishlist', 'error');
                    }
                },
                error: () => {
                    this.showNotification('Failed to update wishlist', 'error');
                },
                complete: () => {
                    this.setButtonLoading($button, false);
                }
            });
        },
        
        // Remove item from wishlist
        removeFromWishlist(e) {
            e.preventDefault();
            
            const $button = $(e.currentTarget);
            const productId = $button.data('product-id') || $button.data('product_id');
            
            if (!productId) {
                this.showNotification('Invalid product ID', 'error');
                return;
            }

            // Show loading state
            this.setButtonLoading($button, true);

            $.ajax({
                url: proddisp_params.ajax_url,
                type: 'POST',
                data: {
                    action: 'proddisp_remove_from_wishlist',
                    product_id: productId,
                    nonce: proddisp_params.nonce
                },
                success: (response) => {
                    if (response.success) {
                        // Remove product from UI with animation
                        const $product = $button.closest('.wcps-wishlist-product');
                        if ($product.length) {
                            $product.fadeOut(300, function() {
                                $(this).remove();
                                // Check if wishlist is empty
                                if ($('.wcps-wishlist-product').length === 0) {
                                    WishlistManager.showEmptyState();
                                }
                            });
                        }
                        
                        // Update wishlist buttons
                        $(`.wcps-wishlist-button[data-product-id="${productId}"]`).each(function() {
                            WishlistManager.updateButtonState($(this), false);
                        });
                        
                        this.updateWishlistCount(response.data.count);
                        this.showNotification(response.data.message, 'success');
                    } else {
                        this.showNotification(response.data.message || 'Failed to remove from wishlist', 'error');
                    }
                },
                error: () => {
                    this.showNotification('Failed to remove from wishlist', 'error');
                },
                complete: () => {
                    this.setButtonLoading($button, false);
                }
            });
        },

        // Add to cart from wishlist
        addToCartFromWishlist(e) {
            e.preventDefault();
            
            const $button = $(e.currentTarget);
            const productId = $button.data('product-id') || $button.data('product_id');
            
            if (!productId) {
                this.showNotification('Invalid product ID', 'error');
                return;
            }

            // Show loading state
            this.setButtonLoading($button, true);

            $.ajax({
                url: proddisp_params.ajax_url,
                type: 'POST',
                data: {
                    action: 'proddisp_add_to_cart',
                    product_id: productId,
                    quantity: 1,
                    nonce: proddisp_params.nonce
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
                        
                        this.showNotification(response.data.message, 'success');
                    } else {
                        this.showNotification(response.data.message || 'Failed to add to cart', 'error');
                    }
                },
                error: () => {
                    this.showNotification('Failed to add to cart', 'error');
                },
                complete: () => {
                    this.setButtonLoading($button, false);
                }
            });
        },


        // Update button state
        updateButtonState($button, inWishlist) {
            // Get dynamic settings if available
            const settings = (typeof proddisp_wishlist_settings !== 'undefined') ? proddisp_wishlist_settings : {};
            const addText = settings.wishlist_button_text || 'Add to Wishlist';
            const removeText = settings.wishlist_button_text_remove || 'Remove from Wishlist';

            if (inWishlist) {
                $button.addClass('in-wishlist')
                       .attr('title', removeText);
                
                // Update heart icon
                $button.find('.proddisp-icon-heart').text('♥');
                
                // Update text if it exists
                const $text = $button.find('.proddisp-button-text');
                if ($text.length) {
                    $text.text(removeText);
                }
            } else {
                $button.removeClass('in-wishlist')
                       .attr('title', addText);
                
                // Update heart icon
                $button.find('.proddisp-icon-heart').text('♡');
                
                // Update text if it exists
                const $text = $button.find('.proddisp-button-text');
                if ($text.length) {
                    $text.text(addText);
                }
            }
        },

        // Set button loading state
        setButtonLoading($button, loading) {
            if (loading) {
                $button.addClass('loading')
                       .prop('disabled', true);
                
                const $text = $button.find('.proddisp-button-text');
                if ($text.length) {
                    $text.text('Loading...');
                }
            } else {
                $button.removeClass('loading')
                       .prop('disabled', false);
                
                // Restore original text based on current state
                const inWishlist = $button.hasClass('in-wishlist');
                this.updateButtonState($button, inWishlist);
            }
        },

        // Update wishlist count in UI
        updateWishlistCount(count) {
            if (typeof count !== 'undefined') {
                $('.wcps-wishlist-count .count').text(count);
                
                // Update wishlist button badges if they exist
                $('.wcps-wishlist-badge').text(count);
                
                // Hide/show count if zero
                if (count === 0) {
                    $('.wcps-wishlist-count').hide();
                } else {
                    $('.wcps-wishlist-count').show();
                }
                
                // Update floating button count
                this.updateFloatingButtonCount(count);
            }
        },

        // Update floating button count
        updateFloatingButtonCount(count) {
            const $floatingButton = $('.proddisp-floating-wishlist, .wcps-floating-wishlist-btn');
            const $countBadge = $floatingButton.find('.proddisp-floating-count, .wcps-wishlist-count');
            
            if (count > 0) {
                $countBadge.text(count).show();
            } else {
                $countBadge.hide();
            }
        },

        // Show empty state
        showEmptyState() {
            const emptyHtml = `
                <div class="wcps-wishlist-empty">
                    <div class="wcps-wishlist-empty-icon">
                        <span class="wcps-icon wcps-icon-heart-empty"></span>
                    </div>
                    <h3>Your wishlist is empty</h3>
                    <p>Start adding products you love to your wishlist!</p>
                </div>
            `;
            
            $('#wcps-wishlist-container').html(emptyHtml);
            $('.wcps-wishlist-products').html(emptyHtml);
        },

        // Show notification
        showNotification(message, type = 'info') {
            // Remove existing notifications
            $('.wcps-notification-cart').remove();
            
            const $notification = $(`
                <div class="wcps-notification-cart wcps-notification-cart-${type}">
                    <span class="wcps-notification-cart-message">${message}</span>
                    <button class="wcps-notification-cart-close">&times;</button>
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
            $notification.find('.wcps-notification-cart-close').on('click', () => {
                this.hideNotification($notification);
            });
        },

        // Hide notification
        hideNotification($notification) {
            $notification.removeClass('show');
            setTimeout(() => {
                $notification.remove();
            }, 300);
        },

        // Open wishlist modal
        openWishlistModal() {
            const $modal = $('#wcps-wishlist-modal');
            if ($modal.length) {
                $modal.show();
                this.loadWishlistInModal();
            }
        },

        // Close wishlist modal
        closeWishlistModal() {
            $('#wcps-wishlist-modal').hide();
        },

        // Load wishlist items in modal
        loadWishlistInModal() {
            const $container = $('#wcps-wishlist-container');
            $container.html('<div class="loading">Loading wishlist...</div>');

            $.ajax({
                url: proddisp_params.ajax_url,
                type: 'POST',
                data: {
                    action: 'proddisp_get_wishlist',
                    nonce: proddisp_params.nonce
                },
                success: (response) => {
                    if (response.success) {
                        $container.html(response.data.html);
                        this.updateWishlistCount(response.data.count);
                    } else {
                        $container.html('<div class="error">Failed to load wishlist</div>');
                    }
                },
                error: () => {
                    $container.html('<div class="error">Failed to load wishlist</div>');
                }
            });
        },

    };

    // Initialize when document is ready
    $(document).ready(() => {
        WishlistManager.init();
    });

    // Make it globally available
    window.WishlistManager = WishlistManager;

})(jQuery);