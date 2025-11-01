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
        },

        // Bind all event listeners
        bindEvents() {
           
            // Remove from wishlist buttons
            $(document).on('click', '.wcps-wishlist-remove-item, .wcps-wishlist-remove-btn', this.removeFromWishlist.bind(this));
            
            // Add to cart from wishlist
            $(document).on('click', '.wcps-wishlist-add-to-cart', this.addToCartFromWishlist.bind(this));
            
        },

        // Toggle wishlist item
        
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
            if (inWishlist) {
                $button.addClass('in-wishlist')
                       .attr('title', 'Remove from Wishlist')
                       .find('.wcps-button-text')
                       .text('Remove from Wishlist');
            } else {
                $button.removeClass('in-wishlist')
                       .attr('title', 'Add to Wishlist')
                       .find('.wcps-button-text')
                       .text('Add to Wishlist');
            }
        },

        // Set button loading state
        setButtonLoading($button, loading) {
            if (loading) {
                $button.addClass('loading')
                       .prop('disabled', true)
                       .find('.wcps-button-text')
                       .text('Loading...');
            } else {
                $button.removeClass('loading')
                       .prop('disabled', false);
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

    };

    // Initialize when document is ready
    $(document).ready(() => {
        WishlistManager.init();
    });

})(jQuery);