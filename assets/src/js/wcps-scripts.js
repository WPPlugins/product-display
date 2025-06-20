/**
 * Main scripts for Product Display
 * 
 * Handles general functionality for all layouts
 */

(function($) {
    'use strict';

    // WCPS Main Object
    var WCPS = {
        /**
         * Initialize
         */
        init: function() {
            this.initLayouts();
            this.initEvents();
            this.initAjaxFilters();
        },

        /**
         * Initialize Layout Specific Features
         */
        initLayouts: function() {
            // Initialize Grid Layout
            this.initGridLayout();
            
 
      
        },

        /**
         * Initialize Grid Layout
         */
        initGridLayout: function() {
            // $('.wcps-layout-grid').each(function() {
            $('.wcps-layout-basic-grid').each(function() {
                var $grid = $(this);
                
                // Add equal height to products if needed
                if ($grid.hasClass('equal-height')) {
                    WCPS.equalizeProductHeights($grid.find('.wcps-product'));
                }
                
            });
            $('.wcps-layout-card-grid').each(function() {
                var $grid = $(this);
                
                // Add equal height to products if needed
                if ($grid.hasClass('equal-height')) {
                    WCPS.equalizeProductHeights($grid.find('.wcps-product'));
                }
            });
            $('.wcps-layout-masonry-grid').each(function() {
                var $grid = $(this);
                
                // Add equal height to products if needed
                if ($grid.hasClass('equal-height')) {
                    WCPS.equalizeProductHeights($grid.find('.wcps-product'));
                }
            });

            
        },

       
    };

    // Initialize on document ready
    $(document).ready(function() {
        WCPS.init();
    });

    // Re-initialize on window resize
    $(window).on('resize', function() {
        // Debounce resize event
        clearTimeout(window.wcpsResizeTimer);
        window.wcpsResizeTimer = setTimeout(function() {
            // $('.wcps-layout-grid.equal-height').each(function() {
            $('.wcps-layout-basic-grid.equal-height').each(function() {
                WCPS.equalizeProductHeights($(this).find('.wcps-product'));
            });
        }, 250);
    });

    // Make WCPS available globally
    window.WCPS = WCPS;

})(jQuery);