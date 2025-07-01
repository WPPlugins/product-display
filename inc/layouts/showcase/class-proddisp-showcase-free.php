<?php
/**
 * Showcase Layout for Product Showcase (Free Version)
 *
 * @package Product_Display
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class PRODDISP_Showcase
 *
 * This class handles the rendering of the showcase layout for product showcase.
 * It extends the base layout class and provides methods to render products in a showcase format,       
 * including category filtering and product actions.
 */

class PRODDISP_Showcase extends PRODDISP_Layout_Base {
    public function __construct($settings = array()) {
        parent::__construct($settings);
    }
    public function render($products) {
        // Default to style 1
        $style = 'showcase-locked.jpg.gif';
        if (!empty($this->settings['proddisp_layout_mode'])) {
            if ($this->settings['proddisp_layout_mode'] === 'showcase-2') {
                $style = 'showcase-locked-style-2.gif';
            } elseif ($this->settings['proddisp_layout_mode'] === 'showcase-3') {
                $style = 'showcase-locked-style-3.gif';
            }
        }
        // $image_url = PRODDISP_PLUGIN_URL . 'assets/screenshots/' . $style;
        $image_url = 'https://functiondeck.com/wp-content/uploads/2025/06/' . $style;
        echo '<div class="proddisp-locked-layout">';
        echo '<img class="wcps-pro-locked" src="' . esc_url($image_url) . '" alt="Showcase Pro Layout Locked" style="max-width:100%;height:auto;" />';
        echo '<div class="proddisp-locked-message">This layout is available in the Pro version. <span class="wcps-upgrade-pro-btn toast-tag-pro">Upgrade to Pro</span> to unlock!</div>';
        echo '</div>';
    }
} 