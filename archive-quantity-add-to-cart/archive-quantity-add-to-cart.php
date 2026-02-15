<?php
/**
 * Plugin Name: Archive Quantity Add to Cart
 * Plugin URI: https://github.com/mircearek/wp-utils
 * Description: Adds a quantity selector with + and - buttons when adding products to cart on WooCommerce shop and archive pages. Works with simple products and with variations shown by Display Variations as Single Products.
 * Version: 1.1
 * Author: Mircea
 * Author URI: https://github.com/mircearek/wp-utils
 *
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Adds quantity input with +/- buttons on WooCommerce archive/loop pages.
 * Supports simple products and product variations (e.g. from Display Variations as Single Products).
 *
 * @since 1.0
 * @version 1.1
 */
class Archive_Quantity_Add_To_Cart {

    /**
     * Constructor
     */
    public function __construct() {
        add_action('init', array($this, 'init'));
        add_action('plugins_loaded', array($this, 'load_textdomain'), 5);
    }

    /**
     * Load plugin text domain for translations.
     */
    public function load_textdomain(): void {
        load_plugin_textdomain(
            'archive-qty-atc',
            false,
            dirname(plugin_basename(__FILE__)) . '/languages'
        );
    }

    /**
     * Initialize hooks
     */
    public function init(): void {
        add_filter('woocommerce_loop_add_to_cart_link', array($this, 'loop_add_to_cart_link'), 10, 2);
        add_action('wp_enqueue_scripts', array($this, 'enqueue_assets'));
        add_action('wp_loaded', array($this, 'handle_add_to_cart'), 5);
    }

    /**
     * Process our archive add-to-cart form and add the product to the cart.
     * Runs on wp_loaded so we handle the POST before output; then redirect so the item is in the cart.
     */
    public function handle_add_to_cart(): void {
        if (!class_exists('WooCommerce') || !isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        $product_id = isset($_REQUEST['add-to-cart']) ? absint($_REQUEST['add-to-cart']) : (isset($_REQUEST['add_to_cart']) ? absint($_REQUEST['add_to_cart']) : 0);
        if (!$product_id) {
            return;
        }

        if (!isset($_REQUEST['archive_qty_atc']) || $_REQUEST['archive_qty_atc'] !== '1') {
            return;
        }

        $quantity = isset($_REQUEST['quantity']) ? wc_stock_amount(wp_unslash($_REQUEST['quantity'])) : 1;
        $quantity = max(1, (int) $quantity);

        $variation_id = isset($_REQUEST['variation_id']) ? absint($_REQUEST['variation_id']) : 0;
        $variation    = array();
        if ($variation_id) {
            foreach ($_REQUEST as $key => $value) {
                if (strpos((string) $key, 'attribute_') === 0 && $value !== '') {
                    $variation[sanitize_title(wp_unslash($key))] = wp_unslash($value);
                }
            }
        }

        $passed_validation = apply_filters('woocommerce_add_to_cart_validation', true, $product_id, $quantity, $variation_id, $variation);
        if (!$passed_validation) {
            return;
        }

        $cart_item_key = WC()->cart->add_to_cart($product_id, $quantity, $variation_id, $variation);
        if ($cart_item_key === false) {
            return;
        }

        $message_id = $variation_id ? $variation_id : $product_id;
        wc_add_to_cart_message(array($message_id => $quantity), true);
        $redirect = wp_get_referer();
        if (!$redirect) {
            $redirect = wc_get_page_permalink('shop');
        }
        wp_safe_redirect($redirect);
        exit;
    }

    /**
     * Whether the product is supported for quantity + add-to-cart in the loop.
     *
     * @param WC_Product $product Product object.
     * @return bool
     */
    private function is_supported_product($product): bool {
        if (!$product) {
            return false;
        }
        if (!$product->is_type('simple') && !$product->is_type('variation')) {
            return false;
        }
        if (!$product->is_purchasable() || !$product->is_in_stock()) {
            return false;
        }
        if ($product->is_sold_individually()) {
            return false;
        }
        return true;
    }

    /**
     * Get add-to-cart form action URL so form posts to the current archive (shop/category).
     * Explicit URL avoids issues when action="" is resolved differently by themes or browsers.
     *
     * @return string
     */
    private function get_form_action_url(): string {
        if (is_shop()) {
            $shop_page_id = wc_get_page_id('shop');
            return $shop_page_id > 0 ? get_permalink($shop_page_id) : home_url('/');
        }
        if (is_product_category() || is_product_tag()) {
            $term = get_queried_object();
            if ($term instanceof WP_Term) {
                $link = get_term_link($term);
                return !is_wp_error($link) ? $link : home_url('/');
            }
        }
        if (is_product_taxonomy()) {
            $term = get_queried_object();
            if ($term instanceof WP_Term) {
                $link = get_term_link($term);
                return !is_wp_error($link) ? $link : home_url('/');
            }
        }
        return home_url('/');
    }
 
    /**
     * Replace default add-to-cart link with form that includes quantity and +/- buttons.
     * Supports simple products and variations (e.g. from Display Variations as Single Products).
     *
     * @param string     $html    Original link HTML.
     * @param WC_Product $product Product object (WC_Product_Simple or WC_Product_Variation).
     * @return string
     */
    public function loop_add_to_cart_link($html, $product) {
        if (!$this->is_supported_product($product)) {
            return $html;
        }

        $min   = $product->get_min_purchase_quantity();
        $max   = $product->get_max_purchase_quantity();
        $step  = $product->get_purchase_quantity_step();
        $value = max($min, 1);

        $is_variation = $product->is_type('variation');
        $product_id   = $is_variation ? $product->get_parent_id() : $product->get_id();
        $variation_id = $is_variation ? $product->get_id() : 0;

        ob_start();
        ?>
        <form action="<?php echo esc_url($this->get_form_action_url()); ?>" class="archive-qty-cart-form" method="post" enctype="multipart/form-data">
            <input type="hidden" name="archive_qty_atc" value="1" />
            <input type="hidden" name="add-to-cart" value="<?php echo esc_attr($product_id); ?>" />
            <?php if ($is_variation) : ?>
                <input type="hidden" name="variation_id" value="<?php echo esc_attr($variation_id); ?>" />
                <?php
                foreach ($product->get_variation_attributes() as $attr_name => $attr_value) {
                    if ($attr_value === '' || $attr_value === null) {
                        continue;
                    }
                    ?>
                    <input type="hidden" name="<?php echo esc_attr($attr_name); ?>" value="<?php echo esc_attr($attr_value); ?>" />
                <?php } ?>
            <?php endif; ?>
            <div class="archive-qty-selector">
                <?php
                woocommerce_quantity_input(
                    array(
                        'min_value'   => $min,
                        'max_value'   => $max,
                        'step'        => $step,
                        'input_value' => $value,
                        'input_name'  => 'quantity',
                    ),
                    $product,
                    true
                );
                ?>
                
            </div>
            <button type="submit" class="button alt">
                <?php echo esc_html($product->add_to_cart_text()); ?>
            </button>
        </form>
        <?php
        return ob_get_clean();
    }

    /**
     * Enqueue CSS and JS on shop/archive pages.
     */
    public function enqueue_assets(): void {
        if (!is_shop() && !is_product_category() && !is_product_tag() && !is_product_taxonomy()) {
            return;
        }

        $url = plugin_dir_url(__FILE__);
        $ver = '1.1';

        wp_enqueue_style(
            'archive-quantity-add-to-cart',
            $url . 'archive-quantity-add-to-cart.css',
            array(),
            $ver
        );
        wp_enqueue_script(
            'archive-quantity-add-to-cart',
            $url . 'archive-quantity-add-to-cart.js',
            array('jquery'),
            $ver,
            true
        );
    }
}

function archive_quantity_add_to_cart_init() {
    if (!class_exists('WooCommerce')) {
        return;
    }
    new Archive_Quantity_Add_To_Cart();
}
add_action('plugins_loaded', 'archive_quantity_add_to_cart_init');
