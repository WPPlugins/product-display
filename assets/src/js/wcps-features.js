/**
 * Feature scripts for Product Display
 * 
 * Handles functionality for product features:
 * - Quick View
 * - Wishlist
 * - Compare
 * - Add to Cart AJAX
 */

(function($) {
    'use strict';

    // WCPS Features Object
    var PRODDISP_Features = {
        /**
         * Initialize
         */
        init: function() {
            this.initQuickView();
            this.initWishlist();
            this.initCompare();
            this.initAjaxAddToCart();
        },

        /**
         * Initialize Quick View
         */
        initQuickView: function() {
            // Quick view button click
            $(document).on('click', '.wcps-quickview', function(e) {
                e.preventDefault();
                
                var $button = $(this);
                var productId = $button.data('product-id');
                
                // Create modal if it doesn't exist
                if (!$('#wcps-quickview-modal').length) {
                    $('body').append('<div id="wcps-quickview-modal" class="wcps-modal"><div class="wcps-modal-content"><span class="wcps-modal-close">&times;</span><div class="wcps-modal-body"></div></div></div>');
                }
                
                var $modal = $('#wcps-quickview-modal');
                var $modalBody = $modal.find('.wcps-modal-body');
                
                // Show loading
                $modalBody.html('<div class="wcps-loading-spinner"></div>');
                $modal.addClass('wcps-modal-open');
                
                // Fetch product data with AJAX
                $.ajax({
                    url: proddisp_params.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'proddisp_quickview',
                        nonce: proddisp_params.nonce,
                        product_id: productId
                    },
                    success: function(response) {
                        if (response.success) {
                            $modalBody.html(response.data.html);
                            
                            // Initialize product gallery if available
                            if ($.fn.wc_product_gallery) {
                                $modalBody.find('.woocommerce-product-gallery').each(function() {
                                    $(this).wc_product_gallery();
                                });
                            }
                            
                            // Initialize quantity buttons
                            PRODDISP_Features.initQuantityButtons($modalBody);
                            
                            // Initialize variation form
                            if ($.fn.wc_variation_form) {
                                $modalBody.find('.variations_form').each(function() {
                                    $(this).wc_variation_form();
                                });
                            }
                        } else {
                            $modalBody.html('<p class="wcps-error">' + response.data.message + '</p>');
                        }
                    },
                    error: function() {
                        $modalBody.html('<p class="wcps-error">Error loading product. Please try again.</p>');
                    }
                });
            });
            
            // Close quick view modal
            $(document).on('click', '.wcps-modal-close, .wcps-modal', function(e) {
                if (e.target === this) {
                    $('#wcps-quickview-modal').removeClass('wcps-modal-open');
                }
            });
            
            // Close on escape key
            $(document).on('keyup', function(e) {
                if (e.key === 'Escape' && $('#wcps-quickview-modal').hasClass('wcps-modal-open')) {
                    $('#wcps-quickview-modal').removeClass('wcps-modal-open');
                }
            });
        },

        /**
         * Initialize Wishlist functionality
         */
        initWishlist: function() {
            // Wishlist button click
            $(document).on('click', '.wcps-wishlist', function(e) {
                e.preventDefault();
                
                var $button = $(this);
                var productId = $button.data('product-id');
                
                // Check if AJAX is already in progress
                if ($button.hasClass('wcps-loading')) {
                    return;
                }
                
                // Add loading class
                $button.addClass('wcps-loading');
                
                // Toggle wishlist with AJAX
                $.ajax({
                    url: proddisp_params.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'proddisp_toggle_wishlist',
                        nonce: proddisp_params.nonce,
                        product_id: productId
                    },
                    success: function(response) {
                        $button.removeClass('wcps-loading');
                        
                        if (response.success) {
                            // Update button state
                            if (response.data.in_wishlist) {
                                $button.addClass('in-wishlist');
                                $button.attr('title', 'Remove from Wishlist');
                                $button.find('.wcps-button-text').text('Remove from Wishlist');

                                // Open the wishlist modal after adding
                                PRODDISP_Features.openWishlistModal();

                            } else {
                                $button.removeClass('in-wishlist');
                                $button.attr('title', 'Add to Wishlist');
                                $button.find('.wcps-button-text').text('Add to Wishlist');
                            }
                            
                            // Show notification
                            PRODDISP_Features.showNotification(response.data.message);
                            
                            // Update wishlist counter if exists
                            if (response.data.count !== undefined) {
                                $('.wcps-wishlist-count').text(response.data.count);
                            }
                        } else {
                            PRODDISP_Features.showNotification(response.data.message, 'error');
                        }
                    },
                    error: function() {
                        $button.removeClass('wcps-loading');
                        PRODDISP_Features.showNotification('Error processing request. Please try again.', 'error');
                    }
                });
            });

            // Open wishlist modal
            $(document).on('click', '.wcps-wishlist-open-modal', function(e) {
                e.preventDefault();
                PRODDISP_Features.openWishlistModal();
            });
            
            // Close wishlist modal
            $(document).on('click', '.wcps-modal-close, .wcps-modal-overlay', function(e) {
                e.preventDefault();
                PRODDISP_Features.closeWishlistModal();
            });
            
            // Close modal when clicking outside content
            $(document).on('click', '#wcps-wishlist-modal', function(e) {
                if (e.target === this) {
                    PRODDISP_Features.closeWishlistModal();
                }
            });
            
            // Close modal with ESC key
            $(document).keyup(function(e) {
                if (e.key === "Escape" && $('#wcps-wishlist-modal').hasClass('wcps-modal-open')) {
                    PRODDISP_Features.closeWishlistModal();
                }
            });


        },

        // Wishlist open and close 
        openWishlistModal: function() {
            var $modal = $('#wcps-wishlist-modal');
            $modal.css('display', 'block');
            // Show modal
            $modal.addClass('wcps-modal-open');
            
            // Load wishlist content
            $.ajax({
                url: proddisp_params.ajax_url,
                type: 'POST',
                data: {
                    action: 'proddisp_get_wishlist',
                    nonce: proddisp_params.nonce
                },
                beforeSend: function() {
                    $('#wcps-wishlist-container').html('<div class="wcps-loading-spinner"></div>');
                },
                success: function(response) {
                    if (response.success) {
                        $('#wcps-wishlist-container').html(response.data.html);
                        
                        // Initialize remove buttons
                        PRODDISP_Features.initWishlistRemoveButtons();
                    } else {
                        $('#wcps-wishlist-container').html('<p class="wcps-error">Error loading wishlist.</p>');
                    }
                },
                error: function() {
                    $('#wcps-wishlist-container').html('<p class="wcps-error">Error loading wishlist. Please try again.</p>');
                }
            });
        },

        // Close wishlist modal
        closeWishlistModal: function() {
            $('#wcps-wishlist-modal').removeClass('wcps-modal-open');
            $('#wcps-wishlist-modal').css('display', 'none');
        },

        // Initialize wishlist remove buttons
        initWishlistRemoveButtons: function() {
            $('.wcps-wishlist-remove-item').on('click', function(e) {
                e.preventDefault();
                
                var $button = $(this);
                var productId = $button.data('product_id');
                var $productItem = $button.closest('.wcps-wishlist-product');
                
                // Add loading class
                $productItem.addClass('wcps-loading');
                
                // Remove from wishlist with AJAX
                $.ajax({
                    url: proddisp_params.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'proddisp_remove_from_wishlist',
                        nonce: proddisp_params.nonce,
                        product_id: productId
                    },
                    success: function(response) {
                        if (response.success) {
                            // Remove product from list with animation
                            $productItem.fadeOut(300, function() {
                                $(this).remove();
                                
                                // If no products left, show empty message
                                if ($('.wcps-wishlist-product').length === 0) {
                                    $('#wcps-wishlist-container').html('<p>' + proddisp_params.i18n.empty_wishlist + '</p>');
                                }
                            });
                            
                            // Update wishlist counter if exists
                            if (response.data.count !== undefined) {
                                $('.wcps-wishlist-count').text(response.data.count);
                            }
                            
                            // Update all wishlist buttons for this product
                            $('.wcps-wishlist-button[data-product-id="' + productId + '"]').removeClass('in-wishlist')
                                .attr('title', 'Add to Wishlist')
                                .find('.wcps-button-text').text('Add to Wishlist');
                                
                            // Show notification
                            PRODDISP_Features.showNotification(response.data.message);
                        } else {
                            $productItem.removeClass('wcps-loading');
                            PRODDISP_Features.showNotification(response.data.message, 'error');
                        }
                    },
                    error: function() {
                        $productItem.removeClass('wcps-loading');
                        PRODDISP_Features.showNotification('Error processing request. Please try again.', 'error');
                    }
                });
            });
        },

        /**
         * Initialize Compare functionality
         */
        
    };
    
    // Initialize on document ready
    $(document).ready(function() {
        PRODDISP_Features.init();
    });
    
})(jQuery);