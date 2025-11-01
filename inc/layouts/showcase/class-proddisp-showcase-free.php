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
        // Handle pro layout modes using the base class method
        $pro_result = $this->handle_pro_layout_mode('showcase-2', 'PRODDISP_PRO_Showcase', 'showcase-locked-style-2.gif', $products);
        if ($pro_result !== false) {
            return $pro_result;
        }

        $pro_result = $this->handle_pro_layout_mode('showcase-3', 'PRODDISP_PRO_Showcase', 'showcase-locked-style-3.gif', $products);
        if ($pro_result !== false) {
            return $pro_result;
        }

        // Default showcase layout (style 1) is also pro - show locked layout
        return $this->render_locked_layout('showcase-locked.jpg.gif');
    }
} 