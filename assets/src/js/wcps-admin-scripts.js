(function($) {
    'use strict';

    // Admin part of the plugin
    // Initialize the admin functionality when document is ready
    $(document).ready(function() {

        $('.wcps-copy-shortcode').on('click', function() {
            var shortcodeText = $(this).data('clipboard-text');
            
            // Use Clipboard API for modern browsers
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(shortcodeText)
                    .then(function() {
                        // Success feedback
                        var originalText = $(this).text();
                        $(this).text('Copied!');
                        
                        var $button = $(this);
                        setTimeout(function() {
                            $button.text(originalText);
                        }, 1500);
                    }.bind(this))
                    .catch(function() {
                        // Fallback to old method if clipboard API fails
                        fallbackCopyTextToClipboard(shortcodeText, $(this));
                    }.bind(this));
            } else {
                // Fallback for browsers that don't support clipboard API
                fallbackCopyTextToClipboard(shortcodeText, $(this));
            }
        });
        
         // Add clear search functionality
        



        // Delete showcase functionality
        $('.wcps-delete-showcase').on('click', function(e) {
            e.preventDefault();
            
            var showcaseId = $(this).data('id');
            
            if (confirm('Are you sure you want to delete this showcase? This action cannot be undone.')) {
                deleteShowcase(showcaseId);
            }
        });
        
        // Initialize color pickers in display 
        /* if ($.fn.wpColorPicker) {
            $('.wcps-color-picker').wpColorPicker();
        } */
        if ($.fn.wpColorPicker) {
            $('.wcps-color-picker').wpColorPicker({
                change: function(event, ui) {
                    // Get the input element
                    var $input = $(this);
                    // Update the input value with the new color
                    $input.val(ui.color.toString());
                    // Trigger the updatePreviewStyles function
                    updatePreviewStyles();
                }
            });
        }

        // Initialize select2 for product and category selectors

        if ($.fn.select2) {
            $('#proddisp_products, #proddisp_category, #proddisp_tag, #proddisp_brand, #proddisp_attribute, #proddisp_attribute_terms').select2({
                width: '100%',
                placeholder: 'Select items'
            });
        }

        // Tabs functionality
        $('.wcps-tabs-nav a').on('click', function(e) {
            e.preventDefault();
            
            // Remove active class from all tabs
            $('.wcps-tabs-nav a').removeClass('active');
            $('.wcps-tab-panel').removeClass('active');
            
            // Add active class to current tab
            $(this).addClass('active');
            
            // Show the corresponding panel
            $($(this).attr('href')).addClass('active');
            
            // Generate preview after tab change: No need
            // generatePreview();
        });

        // Toggle fields based on product and cat source selection
        $('input[name="proddisp_product_source"]').on('change', function() {
            var source = $(this).val();
           

            if (source === 'specific') {
                $('#wcps-specific-products').show();
                $('#wcps-category-selection, #wcps-tag-selection, #wcps-brand-selection, #wcps-attribute-selection').hide();
            } else if (source === 'category') {
                $('#wcps-category-selection').show();
                $('#wcps-specific-products, #wcps-tag-selection, #wcps-brand-selection, #wcps-attribute-selection').hide();
            } else if (source === 'tag') {
                $('#wcps-tag-selection').show();
                $('#wcps-specific-products, #wcps-category-selection, #wcps-brand-selection, #wcps-attribute-selection').hide();
            } else if (source === 'brand') {
                $('#wcps-brand-selection').show();
                $('#wcps-specific-products, #wcps-category-selection, #wcps-tag-selection, #wcps-attribute-selection').hide();
            } else if (source === 'attribute') {
                $('#wcps-attribute-selection').show();
                $('#wcps-specific-products, #wcps-category-selection, #wcps-tag-selection, #wcps-brand-selection').hide();
            }

            
            // Update preview
            generatePreview();
        });

        // Toggle excerpt length field based on show description checkbox
        $('input[name="proddisp_show_description"]').on('change', function() {
            if ($(this).is(':checked')) {
                $('#wcps-excerpt-length').show();
            } else {
                $('#wcps-excerpt-length').hide();
            }
            
            // Update preview
            generatePreview();
        });


        // Handle attribute selection change to load terms dynamically 
        $('#proddisp_attribute').on('change', function() {
            var selectedAttribute = $(this).val();
            var $termsSelect = $('#proddisp_attribute_terms');
            var $termsContainer = $('#wcps-attribute-terms');
            
            if (selectedAttribute) {
                // Show the terms container
                $termsContainer.show();
                
                // Clear existing options and add loading indicator
                $termsSelect.html('<option value="">Loading terms...</option>');
                
                // Destroy select2 before making changes
                if ($.fn.select2 && $termsSelect.hasClass('select2-hidden-accessible')) {
                    $termsSelect.select2('destroy');
                }
                
                // Make AJAX request to get terms for the selected attribute
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'proddisp_get_attribute_terms',
                        attribute: selectedAttribute,
                        nonce: $('#proddisp_nonce').val()
                    },
                    success: function(response) {
                        if (response.success && response.data.terms) {
                            // Clear the select and add new options
                            $termsSelect.empty();
                            
                            // Add each term as an option
                            $.each(response.data.terms, function(index, term) {
                                $termsSelect.append('<option value="' + term.term_id + '">' + term.name + '</option>');
                            });
                            
                            // Reinitialize select2
                            if ($.fn.select2) {
                                $termsSelect.select2({
                                    width: '100%',
                                    placeholder: 'Select terms'
                                });
                            }
                        } else {
                            $termsSelect.html('<option value="">No terms found</option>');
                            
                            // Still reinitialize select2 even with no terms
                            if ($.fn.select2) {
                                $termsSelect.select2({
                                    width: '100%',
                                    placeholder: 'No terms available'
                                });
                            }
                        }
                    },
                    error: function() {
                        $termsSelect.html('<option value="">Error loading terms</option>');
                        
                        // Reinitialize select2 on error
                        if ($.fn.select2) {
                            $termsSelect.select2({
                                width: '100%',
                                placeholder: 'Error loading terms'
                            });
                        }
                    }
                });
            } else {
                // Hide and clear the terms container if no attribute is selected
                $termsContainer.hide();
                
                // Destroy select2 before clearing
                if ($.fn.select2 && $termsSelect.hasClass('select2-hidden-accessible')) {
                    $termsSelect.select2('destroy');
                }
                
                $termsSelect.empty();
            }
            
            // Update preview after attribute change
            generatePreview();
        });
        

        // Hide and show the editor 
        $('.wcps-toggle-settings').on('click', function() {
            $('.wcps-settings-column').toggleClass('collapsed');
            $('.wcps-preview-column').toggleClass('expanded');
            
            // Update toggle button text
            var $toggleText = $(this).find('.toggle-text');
            if ($toggleText.text() === 'Hide Settings') {
                $toggleText.text('Show Settings');
            } else {
                $toggleText.text('Hide Settings');
            }
        });

        // Make settings panel sticky on scroll
        if ($(window).width() > 1200) {
            var adminBar = $('#wpadminbar').height();
            var previewColumn = $('.wcps-preview-column');
            var previewColumnTop = previewColumn.offset() ? previewColumn.offset().top - adminBar : 0;
            
            $(window).on('scroll', function() {
                var scrollTop = $(window).scrollTop();
                
                if (scrollTop > previewColumnTop && previewColumnTop > 0) {
                    previewColumn.addClass('wcps-sticky-preview');
                    previewColumn.css('top', (adminBar + 20) + 'px');
                } else {
                    previewColumn.removeClass('wcps-sticky-preview');
                    previewColumn.css('top', '0');
                }
            });
        }

    
        // Add real-time preview functionality collapsed and open 
        $('.wcps-settings-subheading').on('click', function() {
            var $content = $(this).next('.form-table');
            $content.slideToggle(300);
            $(this).toggleClass('collapsed');
            
            // Save state to localStorage
            var sectionId = $(this).text().trim().replace(/\s+/g, '-').toLowerCase();
            localStorage.setItem('proddisp_section_' + sectionId, $(this).hasClass('collapsed') ? 'closed' : 'open');
        });
        
        // Restore collapse state from localStorage
        $('.wcps-settings-subheading').each(function() {
            var sectionId = $(this).text().trim().replace(/\s+/g, '-').toLowerCase();
            var state = localStorage.getItem('proddisp_section_' + sectionId);
            
            if (state === 'closed') {
                $(this).addClass('collapsed');
                $(this).next('.form-table').hide();
            }
        });

        // Toggle slider specific settings based on layout selection  Layout Type
        $('#proddisp_layout').on('change', function() {
            var layout = $(this).val();
            
            // Hide all layout-specific settings
            $('.wcps-layout-specific').hide();
            
            // Show settings for the selected layout
            $('.' + layout + '-specific').show();
        
            // Update style options based on the selected layout
            updateStyleOptions(layout);
            
            // Update preview
            generatePreview();
        });
        // END ------------------------
        // =============================================Functions =============================================

        // Function to remove URL parameter on search in admin showcase list page 
        function removeURLParameter(url, parameter) {
            var urlParts = url.split('?');
            if (urlParts.length >= 2) {
                var prefix = encodeURIComponent(parameter) + '=';
                var parts = urlParts[1].split(/[&;]/g);

                for (var i = parts.length; i-- > 0;) {
                    if (parts[i].lastIndexOf(prefix, 0) !== -1) {
                        parts.splice(i, 1);
                    }
                }
                
                return urlParts[0] + (parts.length > 0 ? '?' + parts.join('&') : '');
            }
            return url;
        }


            // Define style options for each layout type
        var layoutStyles = {
            'grid': [
                {value: 'basic-grid', label: 'Basic Grid'},
                {value: 'card-grid', label: 'Card Grid'},
                {value: 'masonry-grid', label: 'Masonry Grid'}
                // {value: 'metro', label: 'Metro Grid'}
                // {value: 'filter-grid', label: 'Filter Grid'}
            ],
            
        };



        // Function to update style options based on selected layout
        function updateStyleOptions(layout) {
            var $styleSelect = $('#proddisp_layout_mode');
            var currentStyle = $styleSelect.val();
            
            // Clear existing showcase sub laymode mode 
            $styleSelect.empty();
            
            // Add new options based on selected layout
            if (layoutStyles[layout]) {
                $.each(layoutStyles[layout], function(index, style) {
                    var selected = (currentStyle === style.value) ? ' selected' : '';
                    $styleSelect.append('<option value="' + style.value + '"' + selected + '>' + style.label + '</option>');
                });
            } else {
                // Fallback default options if no specific styles defined
                $styleSelect.append('<option value="basic-grid">Basic Grid</option>');
                $styleSelect.append('<option value="card-grid">Card Grid</option>');
                $styleSelect.append('<option value="masonry-grid">Masonry Grid</option>');
            }
            
            // Update preview after style options change
            generatePreview();
        }


        // Update the current layout when back to editor page to update layout style 
        $(document).ready(function() {
            var initialLayout = $('#proddisp_layout').val();
            updateStyleOptions(initialLayout);
        });

         // Refresh preview button
        $('.wcps-refresh-preview').on('click', function() {
            generatePreview();
        });

        // Generate preview on any form change
        $('#wcps-showcase-form input, #wcps-showcase-form select').on('change', function() {
            generatePreview();
        });

        // Initial preview generation
        generatePreview();

        // Form submission
        $('#wcps-showcase-form').on('submit', function(e) {
            e.preventDefault();
            saveShowcase();
        });


        // Layout mode change event class name 
        $('#proddisp_layout_mode').on('change', function() {
            // Update the container class immediately (in case AJAX is slow)
            setTimeout(updatePreviewContainerClass, 100);
            
            // Also update after AJAX completes
            $(document).ajaxComplete(function(event, xhr, settings) {
                // Check if this is the preview AJAX request
                if (settings.data && settings.data.indexOf('action=proddisp_get_shortcode_preview') !== -1) {
                    // Update the container class after preview is loaded
                    setTimeout(updatePreviewContainerClass, 200);
                }
            });
        });



        
    });

    
    /**
     * Realtime preivew style update
     */
    // Add event listeners for design settings inputs
    $('#design input, #design select').on('change', function() {
        updatePreviewStyles();
    });

    // Function to update preview styles
    function updatePreviewStyles() {
        const previewContainer = $('#wcps-showcase-preview .wcps-container');
        if (!previewContainer.length) return;

        // Get all design settings values
        const styles = {
            // Container styles
            '--wcps-container-background': $('#proddisp_container_background').val() || '#fff',
            '--wcps-container-padding': $('#proddisp_container_padding').val() || '0px',
            '--wcps-container-margin': $('#proddisp_container_margin').val() || '0px',
            
            
            // Display modes
            '--quickview-display-mode': $('#proddisp_quickview_display_mode').val() || 'icon_text',
            '--wishlist-displaymode': $('#proddisp_wishlist_display_mode').val() || 'icon_text',
            '--addtocart-display-mode': $('#proddisp_addtocart_display_mode').val() || 'icon_text',
            '--compare-display-mode': $('#proddisp_compare_display_mode').val() || 'icon_text'
        };

        // Update preview container styles
        Object.entries(styles).forEach(([property, value]) => {
            previewContainer.css(property, value);
        });

        // Log the changes for debugging
        console.log('Updated styles:', styles);
    }

    // Initialize preview styles on page load
    updatePreviewStyles();
    
    /**
     * Delete showcase via AJAX - FIXED
     */
    function deleteShowcase(showcaseId) {
        // Debug message to check if the function is being called
        console.log('Deleting showcase with ID:', showcaseId);
        
        // Get the nonce value - Important to get the correct nonce field
        var nonce = '';
        
        // Try to get nonce from the hidden input field
        if ($('#proddisp_nonce').length) {
            nonce = $('#proddisp_nonce').val();
        } else if ($('input[name="_wpnonce"]').length) {
            // If not found, try standard WordPress nonce field
            nonce = $('input[name="_wpnonce"]').val();
        }
        
        // Debug message to check if nonce is found
        console.log('Using nonce:', nonce);
        
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'proddisp_delete_showcase',
                id: showcaseId,
                nonce: nonce
            },
            success: function(response) {
                console.log('Delete response:', response);
                if (response.success) {
                    // Reload page to show updated list
                    window.location.reload();
                } else {
                    alert(response.data || 'Error deleting showcase.');
                }
            },
            error: function(xhr, status, error) {
                console.error('AJAX error:', status, error);
                alert('Error deleting showcase. Please try again.');
            }
        });
    }


    // Icon picker -----------------------------------------------------------------------------STRAT
    // Icon Picker functionality
    
    function completeFontAwesomeIconPicker() {
        // Common FontAwesome 5 icons for e-commerce
        var commonIcons = [
            'fa-shopping-cart', 'fa-cart-plus', 'fa-cart-arrow-down', 'fa-heart', 'fa-heart-broken', 
            'fa-eye', 'fa-search', 'fa-search-plus', 'fa-chart-bar', 'fa-bars',
            'fa-exchange-alt', 'fa-sync-alt', 'fa-random', 'fa-th-large', 'fa-th-list',
            'fa-star', 'fa-info-circle', 'fa-question-circle', 'fa-plus', 'fa-minus',
            'fa-check', 'fa-times', 'fa-share-alt', 'fa-bookmark', 'fa-tag',
            'fa-link', 'fa-bell', 'fa-thumbs-up', 'fa-thumbs-down', 'fa-box',
            'fa-boxes', 'fa-truck', 'fa-credit-card', 'fa-money-bill', 'fa-percent',
            'fa-tags', 'fa-gift', 'fa-store', 'fa-layer-group', 'fa-cube'
        ];

        // Create and append the modal to body if it doesn't already exist
        if ($('#wcps-icon-modal').length === 0) {
            var modalHtml = '<div id="wcps-icon-modal" class="wcps-modal">' +
                '<div class="wcps-modal-content">' +
                '<span class="wcps-modal-close">&times;</span>' +
                '<h3>Select an Icon</h3>' +
                '<div class="wcps-icon-search">' +
                '<input type="text" placeholder="Search icons" class="wcps-icon-search-input">' +
                '</div>' +
                '<div class="wcps-icon-grid">';
            
            // Add icons to grid
            $.each(commonIcons, function(index, icon) {
                modalHtml += '<div class="wcps-icon-item" data-icon="' + icon + '">' +
                    '<i class="fas ' + icon + '"></i>' +
                    '<span class="wcps-icon-name">' + icon.replace('fa-', '') + '</span>' +
                    '</div>';
            });
            
            modalHtml += '</div></div></div>';
            
            $('body').append(modalHtml);
            
            // Style the modal with inline CSS if needed
            var modalStyles = '<style>' +
                '.wcps-modal { display: none; position: fixed; z-index: 9999; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); }' +
                '.wcps-modal-content { background-color: #fff; margin: 5% auto; padding: 20px; border-radius: 5px; width: 80%; max-width: 600px; max-height: 80vh; overflow-y: auto; }' +
                '.wcps-modal-close { float: right; cursor: pointer; font-size: 24px; }' +
                '.wcps-icon-search { margin-bottom: 15px; }' +
                '.wcps-icon-search-input { width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px; }' +
                '.wcps-icon-grid { display: flex; flex-wrap: wrap; gap: 10px; }' +
                '.wcps-icon-item { display: flex; flex-direction: column; align-items: center; width: 80px; padding: 10px; border: 1px solid #eee; border-radius: 4px; cursor: pointer; transition: all 0.2s; }' +
                '.wcps-icon-item:hover { background-color: #f0f0f0; border-color: #ddd; }' +
                '.wcps-icon-item i { font-size: 24px; margin-bottom: 5px; }' +
                '.wcps-icon-name { font-size: 10px; text-align: center; word-break: break-word; }' +
                '</style>';
            
            $('head').append(modalStyles);
            
            // Handle icon item click
            $(document).on('click', '.wcps-icon-item', function() {
                var selectedIcon = $(this).data('icon');
                var $targetInput = $('#wcps-icon-modal').data('target');
                
                if ($targetInput) {
                    $targetInput.val(selectedIcon);
                    
                    // Update preview icon next to input if it exists
                    var $previewIcon = $targetInput.siblings('.wcps-icon-preview');
                    if ($previewIcon.length) {
                        $previewIcon.html('<i class="fas ' + selectedIcon + '"></i>');
                    } else {
                        // Add preview icon if it doesn't exist
                        $targetInput.after('<span class="wcps-icon-preview"><i class="fas ' + selectedIcon + '"></i></span>');
                    }
                }
                
                // Close the modal
                $('#wcps-icon-modal').hide();
            });
            
            // Close modal when clicking on X or outside the modal
            $(document).on('click', '.wcps-modal-close', function() {
                $('#wcps-icon-modal').hide();
            });
            
            $(document).on('click', function(e) {
                var $modal = $('#wcps-icon-modal');
                if ($modal.is(e.target)) {
                    $modal.hide();
                }
            });
            
            // Icon search functionality
            $(document).on('input', '.wcps-icon-search-input', function() {
                var searchTerm = $(this).val().toLowerCase();
                
                $('.wcps-icon-item').each(function() {
                    var iconName = $(this).data('icon').toLowerCase();
                    if (iconName.includes(searchTerm)) {
                        $(this).show();
                    } else {
                        $(this).hide();
                    }
                });
            });
        }
        
        // Add icon picker buttons functionality
        $('.wcps-icon-select-btn').off('click').on('click', function(e) {
            e.preventDefault();
            
            var $input = $(this).siblings('.wcps-icon-input');
            
            // Set the target input for the modal
            $('#wcps-icon-modal').data('target', $input).show();
            
            // Pre-fill search with current value if it exists
            var currentIcon = $input.val().replace('fa-', '');
            $('.wcps-icon-search-input').val(currentIcon).trigger('input');
        });
        
        // Enhance the display of icon inputs
        $('.wcps-icon-input').each(function() {
            var $input = $(this);
            var iconValue = $input.val();
            
            // Add preview icon next to input if not already there
            if ($input.siblings('.wcps-icon-preview').length === 0) {
                $input.after('<span class="wcps-icon-preview"><i class="fas ' + iconValue + '"></i></span>');
            }
        });
    }

    // Call this function when document is ready and when initializing icon pickers
    function initFullIconFunctionality() {
        // Toggle display of icon picker based on checkbox state
        $('.wcps-tab-panel input[type="checkbox"]').each(function() {
            var $checkbox = $(this);
            var $iconSelect = $checkbox.closest('.wcps-button-option').find('.wcps-icon-select');
            
            // Set initial state
            if ($checkbox.is(':checked')) {
                $iconSelect.show();
            } else {
                $iconSelect.hide();
            }
            
            // Handle toggle
            $checkbox.off('change').on('change', function() {
                if ($(this).is(':checked')) {
                    $iconSelect.slideDown(200);
                } else {
                    $iconSelect.slideUp(200);
                }
            });
        });
        
        // Toggle icon picker based on display mode
        $('.wcps-tab-panel select[name$="_display_mode"]').each(function() {
            var $select = $(this);
            var $iconPicker = $select.closest('.wcps-icon-select').find('.wcps-icon-picker');
            
            // Set initial state
            if ($select.val() === 'text_only') {
                $iconPicker.hide();
            } else {
                $iconPicker.show();
            }
            
            // Handle change
            $select.off('change').on('change', function() {
                if ($(this).val() === 'text_only') {
                    $iconPicker.slideUp(200);
                } else {
                    $iconPicker.slideDown(200);
                }
            });
        });
        
        // Initialize FontAwesome icon picker
        completeFontAwesomeIconPicker();
    }

    // Add this line to your document.ready function
    $(document).ready(function() {
        // Rest of your existing code...
        
        // Initialize icon functionality
        initFullIconFunctionality();
        
        // For cases where content is loaded dynamically
        $(document).on('proddisp_content_loaded', function() {
            initFullIconFunctionality();
        });
    });
    // Icon picker -----------------------------------------------------------------------------END

})(jQuery);
