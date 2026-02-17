<?php
/**
 * Plugin Name: Hide Prices & Cart for Guests
 * Plugin URI: https://github.com/mircearek/wp-utils
 * Description: Hides prices and Add to Cart for non-logged-in users, and redirects them from the cart page to the homepage.
 * Version: 1.0
 * Author: Mircea
 * Author URI: https://github.com/mircearek/wp-utils
 *
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Hides prices and add-to-cart for guests; redirects cart to homepage.
 */
class Hide_Prices_Guests {

    public function __construct() {
        // Hide prices for guests
        add_filter('woocommerce_get_price_html', array($this, 'hide_price_html'), 10, 2);
        add_filter('woocommerce_get_variation_price_html', array($this, 'hide_price_html'), 10, 2);
        add_filter('woocommerce_cart_item_price', array($this, 'hide_cart_item_price'), 10, 3);
        add_filter('woocommerce_cart_item_subtotal', array($this, 'hide_cart_item_price'), 10, 3);
        add_filter('woocommerce_cart_subtotal', array($this, 'hide_cart_subtotal'), 10, 3);
        add_filter('woocommerce_cart_totals_order_total_html', array($this, 'hide_order_total'), 10, 1);

        // Hide add to cart for guests
        add_filter('woocommerce_is_purchasable', array($this, 'hide_purchasable_for_guests'), 10, 2);
        add_filter('woocommerce_loop_add_to_cart_link', array($this, 'hide_loop_add_to_cart'), 10, 3);
        add_action('woocommerce_single_product_summary', array($this, 'hide_single_add_to_cart'), 5);
        add_action('woocommerce_after_shop_loop_item', array($this, 'remove_loop_add_to_cart'), 1);

        // Redirect cart to homepage for guests
        add_action('template_redirect', array($this, 'redirect_cart_for_guests'));
    }

    private function is_guest(): bool {
        return !is_user_logged_in();
    }

    /**
     * Replace product price HTML with a login message for guests.
     */
    public function hide_price_html($price_html, $product) {
        if (!$this->is_guest() || empty($price_html)) {
            return $price_html;
        }
        return '<span class="price-login-required">' . esc_html__('Log in to see prices', 'hide-prices-guests') . '</span>';
    }

    /**
     * Hide cart line item price for guests.
     */
    public function hide_cart_item_price($html, $cart_item, $cart_item_key) {
        if ($this->is_guest()) {
            return '<span class="price-login-required">' . esc_html__('—', 'hide-prices-guests') . '</span>';
        }
        return $html;
    }

    /**
     * Hide cart subtotal for guests.
     *
     * @param string   $cart_subtotal Formatted subtotal HTML.
     * @param bool     $compound      Whether compound.
     * @param WC_Cart  $cart          Cart object.
     */
    public function hide_cart_subtotal($cart_subtotal, $compound, $cart) {
        if ($this->is_guest()) {
            return '<span class="price-login-required">' . esc_html__('—', 'hide-prices-guests') . '</span>';
        }
        return $cart_subtotal;
    }

    /**
     * Hide order total for guests.
     */
    public function hide_order_total($html) {
        if ($this->is_guest()) {
            return '<span class="price-login-required">' . esc_html__('Log in to see total', 'hide-prices-guests') . '</span>';
        }
        return $html;
    }

    /**
     * Make products not purchasable for guests (hides main add to cart on single product).
     */
    public function hide_purchasable_for_guests($purchasable, $product) {
        if ($this->is_guest()) {
            return false;
        }
        return $purchasable;
    }

    /**
     * Remove add to cart link in product loops for guests.
     */
    public function hide_loop_add_to_cart($link, $product, $args) {
        if ($this->is_guest()) {
            return '';
        }
        return $link;
    }

    /**
     * Replace single product add-to-cart area with login message for guests.
     */
    public function hide_single_add_to_cart() {
        if (!$this->is_guest()) {
            return;
        }
        remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_add_to_cart', 30);
        add_action('woocommerce_single_product_summary', array($this, 'single_product_login_message'), 30);
    }

    public function single_product_login_message() {
        echo '<p class="add-to-cart-login-required">';
        echo esc_html__('Please log in to add this product to your cart.', 'hide-prices-guests');
        echo ' <a href="' . esc_url(wp_login_url(get_permalink())) . '">' . esc_html__('Log in', 'hide-prices-guests') . '</a>';
        echo '</p>';
    }

    /**
     * Remove add to cart button from loop (some themes add it via different hook).
     */
    public function remove_loop_add_to_cart() {
        if ($this->is_guest()) {
            remove_action('woocommerce_after_shop_loop_item', 'woocommerce_template_loop_add_to_cart', 10);
        }
    }

    /**
     * Redirect non-logged-in users from cart (and checkout) to homepage.
     */
    public function redirect_cart_for_guests() {
        if (!$this->is_guest()) {
            return;
        }
        if (is_cart() || is_checkout()) {
            wp_safe_redirect(home_url('/'));
            exit;
        }
    }
}

function hide_prices_guests_init() {
    if (!class_exists('WooCommerce')) {
        return;
    }
    new Hide_Prices_Guests();
}
add_action('plugins_loaded', 'hide_prices_guests_init');
