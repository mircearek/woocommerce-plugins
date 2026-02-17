<?php
/**
 * Plugin Name: Product Image Swatches
 * Plugin URI: https://github.com/mircearek/wp-utils
 * Description: Replaces variation dropdowns with image swatches and lists each variation with its own Add to Cart button on variable products.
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
 * Replaces variation attribute dropdowns with image swatches and adds per-variation Add to Cart.
 */
class Product_Image_Swatches {

    public function __construct() {
        add_filter('woocommerce_dropdown_variation_attribute_options_html', array($this, 'swatch_html'), 20, 2);
        add_action('wp_enqueue_scripts', array($this, 'enqueue_assets'));
        add_action('woocommerce_after_add_to_cart_form', array($this, 'render_variations_add_to_cart_list'));
    }

    /**
     * Replace dropdown with hidden select + image swatches.
     *
     * @param string $html Original select HTML.
     * @param array  $args Args from WooCommerce (product, attribute, options, selected, name, id, etc.).
     * @return string
     */
    public function swatch_html($html, $args) {
        $product   = $args['product'] ?? null;
        $attribute = $args['attribute'] ?? '';
        $options   = $args['options'] ?? array();

        if (!$product || !$attribute || empty($options) || !$product->is_type('variable')) {
            return $html;
        }

        $variations = $product->get_available_variations();
        if (empty($variations)) {
            return $html;
        }

        // Map attribute value (slug) => variation image data for this attribute
        $attribute_key = 'attribute_' . sanitize_title($attribute);
        $option_images = $this->get_option_images($variations, $attribute_key, $options);

        // Keep a hidden select so WooCommerce variation script still works
        $select_id   = $args['id'] ?? sanitize_title($attribute);
        $select_name = $args['name'] ?? $attribute_key;
        $selected    = $args['selected'] ?? '';

        $hidden_select = sprintf(
            '<select id="%s" class="product-swatch-select" name="%s" data-attribute_name="%s" style="position:absolute;clip:rect(0,0,0,0);clip-path:inset(50%%);height:1px;width:1px;margin:-1px;overflow:hidden;padding:0;border:0;">',
            esc_attr($select_id),
            esc_attr($select_name),
            esc_attr($attribute_key)
        );
        $hidden_select .= '<option value="">' . esc_html__('Choose an option', 'woocommerce') . '</option>';
        foreach ($options as $option) {
            $hidden_select .= sprintf(
                '<option value="%s" %s>%s</option>',
                esc_attr($option),
                selected($selected, $option, false),
                esc_html(apply_filters('woocommerce_variation_option_name', $option, null, $attribute, $product))
            );
        }
        $hidden_select .= '</select>';

        $swatch_list = '<ul class="product-image-swatches" data-attribute="' . esc_attr($attribute_key) . '" aria-label="' . esc_attr(wc_attribute_label($attribute)) . '">';
        foreach ($options as $option) {
            $img_data = $option_images[$option] ?? null;
            $label    = apply_filters('woocommerce_variation_option_name', $option, null, $attribute, $product);
            $is_selected = ($selected === $option);

            $swatch_list .= '<li class="product-swatch-item' . ($is_selected ? ' selected' : '') . '">';
            $swatch_list .= '<button type="button" class="product-swatch-button" data-value="' . esc_attr($option) . '" title="' . esc_attr($label) . '" aria-pressed="' . ($is_selected ? 'true' : 'false') . '">';

            if ($img_data && !empty($img_data['thumb'])) {
                $swatch_list .= '<img src="' . esc_url($img_data['thumb']) . '" alt="' . esc_attr($label) . '" width="' . esc_attr($img_data['width'] ?? 50) . '" height="' . esc_attr($img_data['height'] ?? 50) . '" loading="lazy" />';
            } else {
                $swatch_list .= '<span class="product-swatch-label">' . esc_html($label) . '</span>';
            }

            $swatch_list .= '</button></li>';
        }
        $swatch_list .= '</ul>';

        return '<div class="product-swatch-wrapper">' . $hidden_select . $swatch_list . '</div>';
    }

    /**
     * For each option value, get one variation's image that has that attribute.
     *
     * @param array  $variations From get_available_variations().
     * @param string $attribute_key e.g. attribute_pa_color.
     * @param array  $options List of option slugs.
     * @return array Option slug => array( thumb, full, width, height ).
     */
    private function get_option_images(array $variations, $attribute_key, array $options) {
        $result = array();
        foreach ($options as $option) {
            foreach ($variations as $variation) {
                $attrs = $variation['attributes'] ?? array();
                $val   = isset($attrs[$attribute_key]) ? $attrs[$attribute_key] : null;
                if ($val === $option) {
                    $img = $variation['image'] ?? null;
                    $thumb = '';
                    $full  = '';
                    $w     = 50;
                    $h     = 50;
                    if ($img && is_array($img)) {
                        $thumb = $img['thumb_src'] ?? $img['src'] ?? '';
                        $full  = $img['full_src'] ?? $img['src'] ?? $thumb;
                        $w     = (int) ($img['thumb_src_w'] ?? $img['src_w'] ?? 50);
                        $h     = (int) ($img['thumb_src_h'] ?? $img['src_h'] ?? 50);
                    } elseif (!empty($variation['image_src'])) {
                        $thumb = $variation['thumb_src'] ?? $variation['image_src'];
                        $full  = $variation['image_src'];
                    }
                    $result[$option] = $thumb ? array('thumb' => $thumb, 'full' => $full, 'width' => $w, 'height' => $h) : null;
                    break;
                }
            }
        }
        return $result;
    }

    /**
     * Output a list of all variations, each with its own Add to Cart button.
     * Renders after the main add-to-cart form so we can use separate forms per variation.
     */
    public function render_variations_add_to_cart_list() {
        global $product;
        if (!$product || !$product->is_type('variable')) {
            return;
        }

        $variations = $product->get_available_variations();
        if (empty($variations)) {
            return;
        }

        $product_id = $product->get_id();
        $action     = esc_url($product->add_to_cart_url());

        echo '<div class="product-variations-add-to-cart-list" aria-label="' . esc_attr__('Add each variation to cart', 'woocommerce') . '">';
        echo '<h4 class="product-variations-list-title">' . esc_html__('Add variation to cart', 'woocommerce') . '</h4>';
        echo '<ul class="product-variations-list">';

        foreach ($variations as $variation_data) {
            $variation_id = $variation_data['variation_id'];
            $variation    = wc_get_product($variation_id);
            if (!$variation || !$variation->is_purchasable() || !$variation->is_in_stock()) {
                continue;
            }

            $attrs    = $variation_data['attributes'] ?? array();
            $img      = $variation_data['image'] ?? null;
            $thumb_src = '';
            $img_alt  = '';
            if ($img && is_array($img)) {
                $thumb_src = $img['thumb_src'] ?? $img['src'] ?? '';
                $img_alt   = $img['alt'] ?? '';
            }
            $attr_labels = $this->get_variation_attribute_labels($product, $attrs);

            echo '<li class="product-variation-row" data-variation_id="' . esc_attr($variation_id) . '">';
            echo '<form class="product-variation-add-to-cart-form" method="post" enctype="multipart/form-data" action="' . $action . '">';

            wp_nonce_field('woocommerce-add-to-cart', 'woocommerce-add-to-cart-nonce');
            echo '<input type="hidden" name="add-to-cart" value="' . esc_attr($product_id) . '" />';
            echo '<input type="hidden" name="product_id" value="' . esc_attr($product_id) . '" />';
            echo '<input type="hidden" name="variation_id" value="' . esc_attr($variation_id) . '" />';
            foreach ($attrs as $attr_key => $attr_value) {
                if ($attr_value !== '') {
                    echo '<input type="hidden" name="' . esc_attr($attr_key) . '" value="' . esc_attr($attr_value) . '" />';
                }
            }

            echo '<div class="product-variation-row-inner">';
            if ($thumb_src) {
                echo '<span class="product-variation-thumb"><img src="' . esc_url($thumb_src) . '" alt="' . esc_attr($img_alt) . '" width="60" height="60" loading="lazy" /></span>';
            }
            echo '<span class="product-variation-details">';
            echo '<span class="product-variation-attributes">' . wp_kses_post(implode(', ', $attr_labels)) . '</span>';
            echo '<span class="product-variation-price">' . $variation->get_price_html() . '</span>';
            echo '</span>';
            woocommerce_quantity_input(
                array(
                    'min_value'   => $variation->get_min_purchase_quantity(),
                    'max_value'   => $variation->get_max_purchase_quantity(),
                    'input_value' => $variation->get_min_purchase_quantity(),
                    'input_name'  => 'quantity',
                ),
                $variation,
                true
            );
            echo '<button type="submit" class="button product-variation-add-to-cart-btn">' . esc_html__('Add to cart', 'woocommerce') . '</button>';
            echo '</div>';
            echo '</form>';
            echo '</li>';
        }

        echo '</ul></div>';
    }

    /**
     * Get human-readable labels for variation attributes.
     *
     * @param WC_Product_Variable $product Variable product.
     * @param array               $attrs  Raw attribute key => value (slugs).
     * @return array List of label strings.
     */
    private function get_variation_attribute_labels($product, array $attrs) {
        $labels = array();
        foreach ($attrs as $attr_key => $slug) {
            if ($slug === '') {
                continue;
            }
            $attribute_name = str_replace('attribute_', '', $attr_key);
            $taxonomy       = wc_attribute_taxonomy_name($attribute_name);
            if (taxonomy_exists($taxonomy)) {
                $term = get_term_by('slug', $slug, $taxonomy);
                $labels[] = $term && !is_wp_error($term) ? $term->name : $slug;
            } else {
                $options = $product->get_attribute($attribute_name);
                if (is_string($options)) {
                    $options = array_map('trim', explode('|', $options));
                    $labels[] = in_array($slug, $options, true) ? $slug : $slug;
                } else {
                    $labels[] = $slug;
                }
            }
        }
        return $labels;
    }

    public function enqueue_assets() {
        if (!is_product()) {
            return;
        }
        $product = wc_get_product(get_the_ID());
        if (!$product || !$product->is_type('variable')) {
            return;
        }

        wp_enqueue_style(
            'product-image-swatches',
            plugin_dir_url(__FILE__) . 'product-swatches.css',
            array(),
            '1.0'
        );
        wp_enqueue_script(
            'product-image-swatches',
            plugin_dir_url(__FILE__) . 'product-swatches.js',
            array('jquery'),
            '1.0',
            true
        );
    }
}

function product_image_swatches_init() {
    if (!class_exists('WooCommerce')) {
        return;
    }
    new Product_Image_Swatches();
}
add_action('plugins_loaded', 'product_image_swatches_init');

function ilona_archive_qty_input_flatsome() {
	global $product;

	if ( ! $product ) return;

	// Only simple products (variable products need variation selection)
	if ( ! $product->is_type( 'simple' ) ) return;

	if ( ! $product->is_purchasable() || ! $product->is_in_stock() ) return;

	echo '<div class="archive-qty-wrap">';

	woocommerce_quantity_input(
		array(
			'min_value'   => $product->get_min_purchase_quantity(),
			'max_value'   => $product->get_max_purchase_quantity(),
			'input_value' => $product->get_min_purchase_quantity(),
		),
		$product,
		false
	);

	echo '</div>';
}

// Flatsome product box hooks (most reliable in Flatsome grids)
add_action( 'flatsome_product_box_actions', 'ilona_archive_qty_input_flatsome', 5 );

// Optional fallback in case a page uses the default WC template
add_action( 'woocommerce_after_shop_loop_item', 'ilona_archive_qty_input_flatsome', 5 );