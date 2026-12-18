/**
 * Product Display Gutenberg Blocks
 * Complete integration with showcase functionality
 */

const { registerBlockType } = wp.blocks;
const { __ } = wp.i18n;
const { InspectorControls, BlockControls, AlignmentToolbar } = wp.blockEditor;
const {
    PanelBody,
    SelectControl,
    ToggleControl,
    RangeControl,
    TextControl,
    Button,
    Placeholder,
    Notice,
    Disabled
} = wp.components;
const { Fragment, useState, useEffect } = wp.element;

// Check if pro is active (passed from PHP)
const isProActive = window.proddispGutenberg && window.proddispGutenberg.isProActive;

/**
 * Pro Lock Component for Gutenberg
 */
function ProLock({ featureName, description }) {
    const showUpgradeModal = () => {
        if (typeof window.proddispUpgradeModal !== "undefined") {
            window.proddispUpgradeModal.show();
        } else {
            // Fallback - open upgrade page
            window.open(window.proddispGutenberg?.upgradeUrl || '#', '_blank');
        }
    };

    return wp.element.createElement('div', {
        style: {
            background: 'linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%)',
            padding: '20px',
            borderRadius: '8px',
            textAlign: 'center',
            border: '2px dashed #dee2e6',
            position: 'relative',
            overflow: 'hidden'
        }
    },
        wp.element.createElement('div', {
            style: {
                background: '#6c757d',
                color: 'white',
                width: '48px',
                height: '48px',
                borderRadius: '50%',
                display: 'inline-flex',
                alignItems: 'center',
                justifyContent: 'center',
                marginBottom: '12px',
                fontSize: '20px'
            }
        }, '🔒'),
        wp.element.createElement('h3', {
            style: {
                margin: '0 0 12px 0',
                color: '#495057',
                fontSize: '18px',
                fontWeight: '600'
            }
        }, `${featureName} (Pro Feature)`),
        wp.element.createElement('p', {
            style: {
                color: '#6c757d',
                margin: '0 0 20px 0',
                fontSize: '14px',
                lineHeight: '1.5'
            }
        }, description),
        wp.element.createElement(Button, {
            isPrimary: true,
            onClick: showUpgradeModal,
            style: {
                background: 'linear-gradient(135deg, #007cba 0%, #005a87 100%)',
                borderColor: '#007cba'
            }
        }, '🚀 ' + __('Upgrade to Pro', 'product-display'))
    );
}

/**
 * Enhanced Icon Selector Component
 */
function IconSelector(props) {
    const { label, value, onChange, context } = props;

    const getIconOptions = () => {
        const contextIcons = {
            'addtocart': [
                { value: 'fas fa-shopping-cart', label: 'Shopping Cart' },
                { value: 'fas fa-shopping-bag', label: 'Shopping Bag' },
                { value: 'fas fa-cart-plus', label: 'Add to Cart' },
                { value: 'fas fa-cart-arrow-down', label: 'Cart Download' },
                { value: 'fas fa-shopping-basket', label: 'Shopping Basket' }
            ],
            'wishlist': [
                { value: 'fas fa-heart', label: 'Heart' },
                { value: 'far fa-heart', label: 'Heart Outline' },
                { value: 'fas fa-bookmark', label: 'Bookmark' },
                { value: 'far fa-bookmark', label: 'Bookmark Outline' },
                { value: 'fas fa-star', label: 'Star' },
                { value: 'far fa-star', label: 'Star Outline' }
            ],
            'compare': [
                { value: 'fas fa-balance-scale', label: 'Balance Scale' },
                { value: 'fas fa-balance-scale-left', label: 'Balance Scale Left' },
                { value: 'fas fa-balance-scale-right', label: 'Balance Scale Right' },
                { value: 'fas fa-chart-bar', label: 'Chart Bar' },
                { value: 'fas fa-exchange-alt', label: 'Exchange' },
                { value: 'fas fa-random', label: 'Random' }
            ],
            'quickview': [
                { value: 'fas fa-eye', label: 'Eye' },
                { value: 'far fa-eye', label: 'Eye Outline' },
                { value: 'fas fa-search', label: 'Search' },
                { value: 'fas fa-search-plus', label: 'Search Plus' },
                { value: 'fas fa-expand', label: 'Expand' },
                { value: 'fas fa-external-link-alt', label: 'External Link' }
            ]
        };

        const commonIcons = [
            { value: 'fas fa-plus', label: 'Plus' },
            { value: 'fas fa-minus', label: 'Minus' },
            { value: 'fas fa-times', label: 'Times' },
            { value: 'fas fa-check', label: 'Check' },
            { value: 'fas fa-arrow-right', label: 'Arrow Right' },
            { value: 'fas fa-arrow-left', label: 'Arrow Left' },
            { value: 'fas fa-share', label: 'Share' },
            { value: 'fas fa-user', label: 'User' },
            { value: 'fas fa-cog', label: 'Settings' },
            { value: 'fas fa-info', label: 'Info' }
        ];

        const options = [{ value: '', label: __('Select Icon', 'product-display') }];

        if (context && contextIcons[context]) {
            options.push(...contextIcons[context]);
        }

        options.push(...commonIcons);
        return options;
    };

    return wp.element.createElement('div', {
        className: 'proddisp-icon-selector',
        style: { marginBottom: '16px' }
    },
        wp.element.createElement('label', {
            className: 'components-base-control__label',
            style: { marginBottom: '8px', display: 'block', fontWeight: '600' }
        }, label),
        wp.element.createElement('div', {
            style: { display: 'flex', alignItems: 'center', gap: '12px' }
        },
            wp.element.createElement(SelectControl, {
                value: value || '',
                options: getIconOptions(),
                onChange: onChange,
                style: { flex: 1 },
                __next40pxDefaultSize: true,
                __nextHasNoMarginBottom: true
            }),
            value && wp.element.createElement('div', {
                style: {
                    padding: '8px 12px',
                    background: '#f0f6fc',
                    border: '1px solid #2271b1',
                    borderRadius: '4px',
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'center',
                    minWidth: '40px'
                }
            },
                wp.element.createElement('i', {
                    className: value,
                    style: { fontSize: '16px', color: '#2271b1' }
                })
            )
        )
    );
}

/**
 * Product Showcase Block
 */
registerBlockType('product-display/showcase', {
    title: __('Product Showcase', 'product-display'),
    description: __('Display products using a saved Product Display showcase with customizable settings.', 'product-display'),
    icon: 'products',
    category: 'product-display',
    keywords: [
        __('product', 'product-display'),
        __('showcase', 'product-display'),
        __('woocommerce', 'product-display'),
        __('shop', 'product-display'),
        __('display', 'product-display')
    ],
    supports: {
        align: ['left', 'center', 'right', 'wide', 'full'],
        html: false
    },
    attributes: {
        showcaseId: {
            type: 'string',
            default: ''
        },
        overrideLimit: {
            type: 'boolean',
            default: false
        },
        limit: {
            type: 'number',
            default: 4
        },
        overrideColumns: {
            type: 'boolean',
            default: false
        },
        columns: {
            type: 'number',
            default: 4
        },
        overrideOrderBy: {
            type: 'boolean',
            default: false
        },
        orderBy: {
            type: 'string',
            default: 'date'
        },
        order: {
            type: 'string',
            default: 'DESC'
        },
        overrideIcons: {
            type: 'boolean',
            default: false
        },
        addtocartIcon: {
            type: 'string',
            default: 'fas fa-shopping-cart'
        },
        wishlistIcon: {
            type: 'string',
            default: 'fas fa-heart'
        },
        compareIcon: {
            type: 'string',
            default: 'fas fa-balance-scale'
        },
        quickviewIcon: {
            type: 'string',
            default: 'fas fa-eye'
        },
        customCssClass: {
            type: 'string',
            default: ''
        },
        alignment: {
            type: 'string',
            default: 'none'
        }
    },

    edit: function (props) {
        const { attributes, setAttributes } = props;
        const {
            showcaseId,
            overrideLimit,
            limit,
            overrideColumns,
            columns,
            overrideOrderBy,
            orderBy,
            order,
            overrideIcons,
            addtocartIcon,
            wishlistIcon,
            compareIcon,
            quickviewIcon,
            customCssClass,
            alignment
        } = attributes;

        // Get showcases from localized data
        const showcases = (typeof proddispGutenberg !== 'undefined' && proddispGutenberg.showcases) ? proddispGutenberg.showcases : [];
        const showcaseOptions = [
            { value: '', label: __('Select a Product Showcase', 'product-display') }
        ].concat(showcases);

        const selectedShowcase = showcases.find(s => s.value === showcaseId);

        return wp.element.createElement(Fragment, null,
            // Block Controls
            wp.element.createElement(BlockControls, null,
                wp.element.createElement(AlignmentToolbar, {
                    value: alignment,
                    onChange: (newAlignment) => setAttributes({ alignment: newAlignment })
                })
            ),

            // Inspector Controls
            wp.element.createElement(InspectorControls, null,
                // Showcase Selection
                wp.element.createElement(PanelBody, {
                    title: __('Showcase Settings', 'product-display'),
                    initialOpen: true
                },
                    wp.element.createElement(SelectControl, {
                        label: __('Select Showcase', 'product-display'),
                        value: showcaseId,
                        options: showcaseOptions,
                        onChange: (value) => setAttributes({ showcaseId: value }),
                        help: __('Choose a saved showcase configuration to display', 'product-display'),
                        __next40pxDefaultSize: true,
                        __nextHasNoMarginBottom: true
                    }),

                    showcaseId && selectedShowcase && wp.element.createElement('div', {
                        className: 'showcase-info',
                        style: {
                            background: '#e8f5e8',
                            padding: '16px',
                            borderRadius: '6px',
                            margin: '16px 0',
                            fontSize: '13px',
                            border: '1px solid #46b450'
                        }
                    },
                        wp.element.createElement('h4', {
                            style: {
                                margin: '0 0 12px 0',
                                color: '#155724',
                                fontSize: '14px',
                                fontWeight: '600'
                            }
                        }, __('Showcase Information', 'product-display')),
                        wp.element.createElement('div', {
                            style: { display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '8px' }
                        },
                            wp.element.createElement('p', { style: { margin: '0' } },
                                wp.element.createElement('strong', null, __('Layout:', 'product-display') + ' '),
                                selectedShowcase.layout || 'N/A'
                            ),
                            wp.element.createElement('p', { style: { margin: '0' } },
                                wp.element.createElement('strong', null, __('Mode:', 'product-display') + ' '),
                                selectedShowcase.mode || 'N/A'
                            ),
                            wp.element.createElement('p', { style: { margin: '0' } },
                                wp.element.createElement('strong', null, __('Columns:', 'product-display') + ' '),
                                selectedShowcase.columns || 'N/A'
                            ),
                            wp.element.createElement('p', { style: { margin: '0' } },
                                wp.element.createElement('strong', null, __('Limit:', 'product-display') + ' '),
                                selectedShowcase.limit || 'N/A'
                            )
                        )
                    ),

                    showcases.length === 0 && wp.element.createElement(Notice, {
                        status: 'warning',
                        isDismissible: false
                    },
                        wp.element.createElement('p', null, __('No showcases found. Create one first in Product Display settings.', 'product-display')),
                        typeof proddispGutenberg !== 'undefined' && proddispGutenberg.adminUrl && wp.element.createElement(Button, {
                            isSecondary: true,
                            href: proddispGutenberg.adminUrl,
                            target: '_blank',
                            style: { marginTop: '8px' }
                        }, __('Create Showcase', 'product-display'))
                    )
                ),

                // Override Settings (Pro Feature)
                showcaseId && wp.element.createElement(PanelBody, {
                    title: __('Override Settings', 'product-display') + (!isProActive ? ' (Pro)' : ''),
                    initialOpen: false
                },
                    !isProActive ? 
                        wp.element.createElement(ProLock, {
                            featureName: __('Override Settings', 'product-display'),
                            description: __('Override showcase settings like product limit, columns, and ordering for this block instance.', 'product-display')
                        }) :
                        wp.element.createElement('p', {
                            style: {
                                background: '#e3f2fd',
                                padding: '12px',
                                borderRadius: '4px',
                                borderLeft: '4px solid #2196f3',
                                fontSize: '13px',
                                margin: '0 0 16px 0'
                            }
                        }, __('Override specific showcase settings for this block instance only.', 'product-display')),

                    isProActive && wp.element.createElement(ToggleControl, {
                        label: __('Override Product Limit', 'product-display'),
                        checked: overrideLimit,
                        onChange: (value) => setAttributes({ overrideLimit: value }),
                        help: __('Change the number of products displayed', 'product-display')
                    }),

                    isProActive && overrideLimit && wp.element.createElement(RangeControl, {
                        label: __('Product Limit', 'product-display'),
                        value: limit,
                        onChange: (value) => setAttributes({ limit: value }),
                        min: 1,
                        max: 50,
                        help: __('Number of products to display', 'product-display')
                    }),

                    isProActive && wp.element.createElement(ToggleControl, {
                        label: __('Override Columns', 'product-display'),
                        checked: overrideColumns,
                        onChange: (value) => setAttributes({ overrideColumns: value }),
                        help: __('Change the number of columns in the layout', 'product-display')
                    }),

                    isProActive && overrideColumns && wp.element.createElement(RangeControl, {
                        label: __('Columns', 'product-display'),
                        value: columns,
                        onChange: (value) => setAttributes({ columns: value }),
                        min: 1,
                        max: 6,
                        help: __('Number of columns to display products in', 'product-display')
                    }),

                    isProActive && wp.element.createElement(ToggleControl, {
                        label: __('Override Order By', 'product-display'),
                        checked: overrideOrderBy,
                        onChange: (value) => setAttributes({ overrideOrderBy: value }),
                        help: __('Change how products are sorted', 'product-display')
                    }),

                    isProActive && overrideOrderBy && wp.element.createElement(Fragment, null,
                        wp.element.createElement(SelectControl, {
                            label: __('Order By', 'product-display'),
                            value: orderBy,
                            options: [
                                { value: 'date', label: __('Date', 'product-display') },
                                { value: 'title', label: __('Title', 'product-display') },
                                { value: 'menu_order', label: __('Menu Order', 'product-display') },
                                { value: 'popularity', label: __('Popularity', 'product-display') },
                                { value: 'rating', label: __('Rating', 'product-display') },
                                { value: 'price', label: __('Price', 'product-display') },
                                { value: 'rand', label: __('Random', 'product-display') }
                            ],
                            onChange: (value) => setAttributes({ orderBy: value }),
                            __next40pxDefaultSize: true,
                            __nextHasNoMarginBottom: true
                        }),

                        wp.element.createElement(SelectControl, {
                            label: __('Order', 'product-display'),
                            value: order,
                            options: [
                                { value: 'DESC', label: __('Descending', 'product-display') },
                                { value: 'ASC', label: __('Ascending', 'product-display') }
                            ],
                            onChange: (value) => setAttributes({ order: value }),
                            __next40pxDefaultSize: true,
                            __nextHasNoMarginBottom: true
                        })
                    )
                ),

                // Icon Customization (Pro Feature)
                showcaseId && wp.element.createElement(PanelBody, {
                    title: __('Icon Customization', 'product-display') + (!isProActive ? ' (Pro)' : ''),
                    initialOpen: false
                },
                    !isProActive ? 
                        wp.element.createElement(ProLock, {
                            featureName: __('Icon Customization', 'product-display'),
                            description: __('Override default icons for action buttons: cart, wishlist, compare, and quick view.', 'product-display')
                        }) :
                        wp.element.createElement(Fragment, null,
                            wp.element.createElement('p', {
                                style: {
                                    background: '#fff3cd',
                                    padding: '12px',
                                    borderRadius: '4px',
                                    borderLeft: '4px solid #ffc107',
                                    fontSize: '13px',
                                    margin: '0 0 16px 0'
                                }
                            }, __('Override the default icons for action buttons in this showcase. Leave disabled to use showcase defaults.', 'product-display')),

                            wp.element.createElement(ToggleControl, {
                                label: __('Override Icons', 'product-display'),
                                checked: overrideIcons,
                                onChange: (value) => setAttributes({ overrideIcons: value }),
                                help: __('Customize icons for this block instance', 'product-display')
                            }),

                            overrideIcons && wp.element.createElement(Fragment, null,
                                wp.element.createElement(IconSelector, {
                                    label: __('Add to Cart Icon', 'product-display'),
                                    value: addtocartIcon,
                                    context: 'addtocart',
                                    onChange: (value) => setAttributes({ addtocartIcon: value })
                                }),

                                wp.element.createElement(IconSelector, {
                                    label: __('Wishlist Icon', 'product-display'),
                                    value: wishlistIcon,
                                    context: 'wishlist',
                                    onChange: (value) => setAttributes({ wishlistIcon: value })
                                }),

                                wp.element.createElement(IconSelector, {
                                    label: __('Compare Icon', 'product-display'),
                                    value: compareIcon,
                                    context: 'compare',
                                    onChange: (value) => setAttributes({ compareIcon: value })
                                }),

                                wp.element.createElement(IconSelector, {
                                    label: __('Quick View Icon', 'product-display'),
                                    value: quickviewIcon,
                                    context: 'quickview',
                                    onChange: (value) => setAttributes({ quickviewIcon: value })
                                })
                            )
                        )
                ),

                // Advanced Settings
                wp.element.createElement(PanelBody, {
                    title: __('Advanced', 'product-display'),
                    initialOpen: false
                },
                    wp.element.createElement(TextControl, {
                        label: __('Custom CSS Class', 'product-display'),
                        value: customCssClass,
                        onChange: (value) => setAttributes({ customCssClass: value }),
                        help: __('Add custom CSS class for additional styling', 'product-display')
                    })
                )
            ),

            // Block Content
            wp.element.createElement('div', {
                className: `proddisp-gutenberg-block ${alignment ? `align${alignment}` : ''}`
            },
                !showcaseId ?
                    wp.element.createElement(Placeholder, {
                        icon: 'products',
                        label: __('Product Showcase', 'product-display'),
                        instructions: __('Select a showcase from the block settings to get started.', 'product-display'),
                        className: 'proddisp-placeholder'
                    },
                        showcases.length > 0 ?
                            wp.element.createElement(SelectControl, {
                                value: showcaseId,
                                options: showcaseOptions,
                                onChange: (value) => setAttributes({ showcaseId: value }),
                                __next40pxDefaultSize: true,
                                __nextHasNoMarginBottom: true
                            }) :
                            wp.element.createElement('div', {
                                style: { textAlign: 'center', padding: '20px' }
                            },
                                wp.element.createElement('p', {
                                    style: { margin: '0 0 16px 0', color: '#666' }
                                }, __('No showcases available. Create one first.', 'product-display')),
                                typeof proddispGutenberg !== 'undefined' && proddispGutenberg.adminUrl && wp.element.createElement(Button, {
                                    isPrimary: true,
                                    href: proddispGutenberg.adminUrl,
                                    target: '_blank'
                                }, __('Create Showcase', 'product-display'))
                            )
                    ) :
                    wp.element.createElement('div', {
                        className: 'proddisp-block-preview',
                        style: {
                            border: '2px solid #2271b1',
                            borderRadius: '8px',
                            background: 'linear-gradient(135deg, #f0f6fc 0%, #e8f4f8 100%)',
                            padding: '24px',
                            margin: '20px 0',
                            position: 'relative',
                            overflow: 'hidden'
                        }
                    },
                        // Header
                        wp.element.createElement('div', {
                            className: 'proddisp-block-preview-header',
                            style: {
                                display: 'flex',
                                alignItems: 'center',
                                justifyContent: 'space-between',
                                marginBottom: '20px',
                                paddingBottom: '16px',
                                borderBottom: '2px solid #2271b1'
                            }
                        },
                            wp.element.createElement('h3', {
                                style: {
                                    margin: '0',
                                    display: 'flex',
                                    alignItems: 'center',
                                    gap: '12px',
                                    color: '#2271b1',
                                    fontSize: '18px',
                                    fontWeight: '700'
                                }
                            },
                                wp.element.createElement('span', {
                                    className: 'dashicons dashicons-products',
                                    style: { fontSize: '24px' }
                                }),
                                selectedShowcase ? selectedShowcase.label : __('Product Showcase', 'product-display')
                            ),
                            selectedShowcase && wp.element.createElement('div', {
                                style: { display: 'flex', gap: '8px' }
                            },
                                wp.element.createElement('span', {
                                    className: 'showcase-badge',
                                    style: {
                                        background: '#2271b1',
                                        color: 'white',
                                        padding: '6px 12px',
                                        borderRadius: '16px',
                                        fontSize: '12px',
                                        fontWeight: '600'
                                    }
                                }, (selectedShowcase.layout || 'Grid') + ' Layout'),
                                wp.element.createElement('span', {
                                    className: 'showcase-badge',
                                    style: {
                                        background: '#00a32a',
                                        color: 'white',
                                        padding: '6px 12px',
                                        borderRadius: '16px',
                                        fontSize: '12px',
                                        fontWeight: '600'
                                    }
                                }, (overrideColumns ? columns : (selectedShowcase && selectedShowcase.columns ? parseInt(selectedShowcase.columns) : 4)) + ' Columns')
                            )
                        ),

                        // Content Preview
                        wp.element.createElement('div', {
                            className: 'proddisp-block-preview-content'
                        },
                            wp.element.createElement('p', {
                                style: {
                                    margin: '0 0 20px 0',
                                    color: '#2271b1',
                                    fontWeight: '500',
                                    textAlign: 'center',
                                    fontSize: '14px'
                                }
                            }, __('This showcase will display your products with the selected configuration on the frontend.', 'product-display')),

                            // Product Grid Preview
                            wp.element.createElement('div', {
                                className: 'preview-grid',
                                style: {
                                    display: 'grid',
                                    gridTemplateColumns: `repeat(${Math.min(overrideColumns ? columns : (selectedShowcase && selectedShowcase.columns ? parseInt(selectedShowcase.columns) : 4), 4)}, 1fr)`,
                                    gap: '16px',
                                    marginBottom: '16px'
                                }
                            },
                                Array.from({ length: Math.min(overrideLimit ? limit : (selectedShowcase && selectedShowcase.limit ? parseInt(selectedShowcase.limit) : 4), 4) }, (_, i) =>
                                    wp.element.createElement('div', {
                                        key: i,
                                        className: 'preview-item',
                                        style: {
                                            background: 'white',
                                            border: '1px solid #ddd',
                                            borderRadius: '8px',
                                            padding: '16px',
                                            textAlign: 'center',
                                            boxShadow: '0 2px 4px rgba(0,0,0,0.1)',
                                            transition: 'transform 0.2s ease'
                                        }
                                    },
                                        // Product Image
                                        wp.element.createElement('div', {
                                            className: 'preview-image',
                                            style: {
                                                width: '100%',
                                                height: '120px',
                                                background: 'linear-gradient(45deg, #f8f9fa 25%, transparent 25%), linear-gradient(-45deg, #f8f9fa 25%, transparent 25%), linear-gradient(45deg, transparent 75%, #f8f9fa 75%), linear-gradient(-45deg, transparent 75%, #f8f9fa 75%)',
                                                backgroundSize: '12px 12px',
                                                backgroundPosition: '0 0, 0 6px, 6px -6px, -6px 0px',
                                                borderRadius: '6px',
                                                marginBottom: '12px',
                                                display: 'flex',
                                                alignItems: 'center',
                                                justifyContent: 'center'
                                            }
                                        },
                                            wp.element.createElement('span', {
                                                className: 'dashicons dashicons-format-image',
                                                style: { fontSize: '32px', color: '#ccc' }
                                            })
                                        ),

                                        // Product Title
                                        wp.element.createElement('div', {
                                            className: 'preview-title',
                                            style: {
                                                height: '16px',
                                                background: '#e9ecef',
                                                borderRadius: '4px',
                                                marginBottom: '8px'
                                            }
                                        }),

                                        // Product Price
                                        wp.element.createElement('div', {
                                            className: 'preview-price',
                                            style: {
                                                height: '14px',
                                                background: '#2271b1',
                                                borderRadius: '4px',
                                                marginBottom: '12px',
                                                opacity: '0.8',
                                                width: '60%',
                                                margin: '0 auto 12px auto'
                                            }
                                        }),

                                        // Action Icons
                                        overrideIcons && wp.element.createElement('div', {
                                            className: 'preview-actions',
                                            style: {
                                                display: 'flex',
                                                justifyContent: 'center',
                                                gap: '8px',
                                                marginTop: '8px'
                                            }
                                        },
                                            addtocartIcon && wp.element.createElement('i', {
                                                className: addtocartIcon,
                                                style: {
                                                    fontSize: '14px',
                                                    color: '#2271b1',
                                                    padding: '4px',
                                                    background: '#f0f6fc',
                                                    borderRadius: '4px'
                                                }
                                            }),
                                            wishlistIcon && wp.element.createElement('i', {
                                                className: wishlistIcon,
                                                style: {
                                                    fontSize: '14px',
                                                    color: '#dc3545',
                                                    padding: '4px',
                                                    background: '#f8d7da',
                                                    borderRadius: '4px'
                                                }
                                            }),
                                            compareIcon && wp.element.createElement('i', {
                                                className: compareIcon,
                                                style: {
                                                    fontSize: '14px',
                                                    color: '#28a745',
                                                    padding: '4px',
                                                    background: '#d4edda',
                                                    borderRadius: '4px'
                                                }
                                            }),
                                            quickviewIcon && wp.element.createElement('i', {
                                                className: quickviewIcon,
                                                style: {
                                                    fontSize: '14px',
                                                    color: '#6f42c1',
                                                    padding: '4px',
                                                    background: '#e2d9f3',
                                                    borderRadius: '4px'
                                                }
                                            })
                                        )
                                    )
                                )
                            ),

                            // Settings Summary
                            wp.element.createElement('div', {
                                style: {
                                    background: 'rgba(255,255,255,0.8)',
                                    padding: '12px',
                                    borderRadius: '6px',
                                    border: '1px solid #dee2e6',
                                    fontSize: '12px',
                                    color: '#6c757d'
                                }
                            },
                                wp.element.createElement('div', {
                                    style: { display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(120px, 1fr))', gap: '8px' }
                                },
                                    wp.element.createElement('span', null,
                                        wp.element.createElement('strong', null, __('Products:', 'product-display') + ' '),
                                        overrideLimit ? limit : (selectedShowcase && selectedShowcase.limit ? parseInt(selectedShowcase.limit) : 4)
                                    ),
                                    wp.element.createElement('span', null,
                                        wp.element.createElement('strong', null, __('Order:', 'product-display') + ' '),
                                        overrideOrderBy ? orderBy : 'Default'
                                    ),
                                    overrideIcons && wp.element.createElement('span', null,
                                        wp.element.createElement('strong', null, __('Icons:', 'product-display') + ' '),
                                        'Custom'
                                    ),
                                    customCssClass && wp.element.createElement('span', null,
                                        wp.element.createElement('strong', null, __('CSS:', 'product-display') + ' '),
                                        customCssClass
                                    )
                                )
                            )
                        )
                    )
            )
        );
    },

    save: function () {
        // Server-side rendering
        return null;
    }
});

console.log('Product Display: Gutenberg showcase block registered successfully');