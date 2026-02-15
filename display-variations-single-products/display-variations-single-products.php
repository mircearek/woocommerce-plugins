<?php
/**
 * Plugin Name: Display Variations as Single Products
 * Plugin URI: https://github.com/mircearek/wp-utils
 * Description: Displays WooCommerce variations as single products with enhanced variation display.
 * Version: 1.1
 * Author: Mircea
 * Author URI: https://github.com/mircearek/wp-utils
 *
 * Requires PHP: 7.4
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Main plugin class for Display Variations as Single Products
 * 
 * @since 1.0
 * @version 1.1
 */
class DisplayVariationsSingleProducts {
    
    /**
     * Plugin settings cache
     * 
     * @var array|null
     */
    private $settings_cache = null;
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action('init', array($this, 'init'));
    }
    
    /**
     * Initialize plugin
     */
    public function init(): void {
        // Add settings tab to WooCommerce
        add_filter('woocommerce_settings_tabs_array', array($this, 'add_settings_tab'), 50);
        add_action('woocommerce_settings_tabs_display_variations', array($this, 'settings_tab'));
        add_action('woocommerce_update_options_display_variations', array($this, 'update_settings'));
        
        // Apply product query modifications based on settings
        add_action('woocommerce_product_query', array($this, 'modify_product_query'), 25);
        // Ensure category/tag archives get variations (some themes don't fire woocommerce_product_query)
        add_action('pre_get_posts', array($this, 'pre_get_posts_category_archives'), 20);
        
        // Add custom ordering to group variations with their parent products
        add_filter('posts_orderby', array($this, 'custom_orderby'), 10, 2);
        add_filter('posts_join', array($this, 'custom_join'), 10, 2);
        add_filter('posts_fields', array($this, 'custom_fields'), 10, 2);
        // Include variations in category/tag archives (variations inherit parent's terms)
        add_filter('posts_where', array($this, 'posts_where_include_variations_in_tax_archives'), 10, 2);
    }
    
    /**
     * Add settings tab to WooCommerce
     * 
     * @param array $settings_tabs Existing tabs
     * @return array Modified tabs
     */
    public function add_settings_tab(array $settings_tabs): array {
        $settings_tabs['display_variations'] = __('Display Variations', 'single-variations');
        return $settings_tabs;
    }
    
    /**
     * Display settings tab
     */
    public function settings_tab(): void {
        woocommerce_admin_fields($this->get_settings());
    }
    
    /**
     * Update settings
     */
    public function update_settings(): void {
        woocommerce_update_options($this->get_settings());
    }
    
    /**
     * Get plugin settings configuration
     * 
     * @return array Settings array
     */
    public function get_settings(): array {
        $settings = array(
            'section_title' => array(
                'name'     => __('Display Variations Settings', 'single-variations'),
                'type'     => 'title',
                'desc'     => __('Configure how variable products and their variations are displayed in your shop.', 'single-variations'),
                'id'       => 'wc_display_variations_section_title'
            ),
            'display_variations_as_single' => array(
                'name'     => __('Display variations as single products', 'single-variations'),
                'type'     => 'checkbox',
                'desc'     => __('When enabled, displays variations as single products along with the main product. For example: if a variable product is "T-shirt" with variations S, M, L, the shop page will display the main product "T-shirt" along with "T-shirt S", "T-shirt M", and "T-shirt L".', 'single-variations'),
                'id'       => 'wc_display_variations_as_single',
                'default'  => 'no'
            ),
            'hide_main_product' => array(
                'name'     => __('Hide main product', 'single-variations'),
                'type'     => 'checkbox',
                'desc'     => __('When enabled, hides the main variable product from the shop page and displays only the variations. For example: if a variable product is "T-shirt" with variations S, M, L, only "T-shirt S", "T-shirt M", and "T-shirt L" will be displayed.', 'single-variations'),
                'id'       => 'wc_hide_main_product',
                'default'  => 'no'
            ),
            'section_end' => array(
                'type' => 'sectionend',
                'id'   => 'wc_display_variations_section_end'
            )
        );
        
        return apply_filters('wc_display_variations_settings', $settings);
    }
    
    /**
     * Get cached plugin settings
     * 
     * @return array Settings array
     */
    private function get_cached_settings(): array {
        if ($this->settings_cache === null) {
            $this->settings_cache = array(
                'display_variations' => get_option('wc_display_variations_as_single', 'no'),
                'hide_main_product' => get_option('wc_hide_main_product', 'no')
            );
        }
        return $this->settings_cache;
    }
    
    /**
     * Clear settings cache
     */
    private function clear_settings_cache(): void {
        $this->settings_cache = null;
    }
    
    /**
     * Modify product query based on settings
     * 
     * @param WP_Query $query Query object
     */
    public function modify_product_query($query): void {
        // Only modify queries on the frontend
        if (is_admin()) {
            return;
        }
        
        $settings = $this->get_cached_settings();
        
        // If both options are disabled, don't modify the query
        if ($settings['display_variations'] === 'no' && $settings['hide_main_product'] === 'no') {
            return;
        }
        
        // Always include product variations when either option is enabled
        $post_types = array('product', 'product_variation');
        $query->set('post_type', $post_types);
        
        // If hide main product is enabled, exclude variable products
        if ($settings['hide_main_product'] === 'yes') {
            $tax_query = $query->get('tax_query');
            if (!is_array($tax_query)) {
                $tax_query = array();
            }
            
            $tax_query[] = array(
                'taxonomy' => 'product_type',
                'field'    => 'slug',
                'terms'    => 'variable',
                'operator' => 'NOT IN',
            );
            
            $query->set('tax_query', $tax_query);
        }
        
        // Set custom ordering to group variations with parent products
        $query->set('orderby', 'parent_group menu_order ID');
        $query->set('order', 'ASC');
        
        // Store product taxonomy term IDs so we can include variations in category/tag archives
        $tax_term_ids = $this->get_product_tax_term_ids_from_query($query);
        if (!empty($tax_term_ids)) {
            $query->set('sv_tax_term_ids', $tax_term_ids);
        }
    }
    
    /**
     * On category/tag archives, ensure the product query includes variations.
     * Some themes don't fire woocommerce_product_query; this catches those cases.
     *
     * @param WP_Query $query Query object
     */
    public function pre_get_posts_category_archives($query): void {
        if (is_admin() || !$query->is_main_query()) {
            return;
        }
        if (!is_product_category() && !is_product_tag()) {
            return;
        }
        $settings = $this->get_cached_settings();
        if ($settings['display_variations'] === 'no' && $settings['hide_main_product'] === 'no') {
            return;
        }
        $post_type = $query->get('post_type');
        $is_product = (is_array($post_type) && in_array('product', $post_type, true)) || $post_type === 'product';
        if (!$is_product) {
            return;
        }
        $query->set('post_type', array('product', 'product_variation'));
        $query->set('orderby', 'parent_group menu_order ID');
        $query->set('order', 'ASC');
        $term = get_queried_object();
        if ($term instanceof \WP_Term && isset($term->taxonomy, $term->term_id) && $this->is_product_taxonomy($term->taxonomy)) {
            $query->set('sv_tax_term_ids', array($term->taxonomy => array((int) $term->term_id)));
        }
        if ($settings['hide_main_product'] === 'yes') {
            $tax_query = $query->get('tax_query');
            if (!is_array($tax_query)) {
                $tax_query = array();
            }
            $tax_query[] = array(
                'taxonomy' => 'product_type',
                'field'    => 'slug',
                'terms'    => 'variable',
                'operator' => 'NOT IN',
            );
            $query->set('tax_query', $tax_query);
        }
    }
    
    /**
     * Extract product taxonomy term IDs from the query's tax_query (for category/tag archives).
     * Used to include variations whose parent is in the current archive term(s).
     *
     * @param WP_Query $query Query object
     * @return array<string, array<int>> Map of taxonomy => list of term IDs
     */
    private function get_product_tax_term_ids_from_query($query): array {
        $tax_query = $query->get('tax_query');
        if (empty($tax_query) || !is_array($tax_query)) {
            return array();
        }
        $collected = array();
        $this->collect_tax_query_terms($tax_query, $collected);
        return $collected;
    }
    
    /**
     * Recursively collect taxonomy => term_id from a tax_query array.
     *
     * @param array $tax_query Tax query array
     * @param array<string, array<int>> $collected Output map of taxonomy => term IDs
     */
    private function collect_tax_query_terms(array $tax_query, array &$collected): void {
        foreach ($tax_query as $clause) {
            if (!is_array($clause)) {
                continue;
            }
            if (isset($clause['taxonomy'], $clause['terms']) && $this->is_product_taxonomy($clause['taxonomy'])) {
                $terms = (array) $clause['terms'];
                $field = isset($clause['field']) ? $clause['field'] : 'term_id';
                $operator = isset($clause['operator']) ? $clause['operator'] : 'IN';
                if ($operator === 'NOT IN') {
                    continue;
                }
                $term_ids = $this->resolve_terms_to_ids($clause['taxonomy'], $terms, $field);
                if (!empty($term_ids)) {
                    $tax = $clause['taxonomy'];
                    if (!isset($collected[$tax])) {
                        $collected[$tax] = array();
                    }
                    $collected[$tax] = array_merge($collected[$tax], $term_ids);
                }
            }
            if (isset($clause['relation']) && isset($clause[0]) && is_array($clause[0])) {
                $this->collect_tax_query_terms(array_filter($clause, 'is_array'), $collected);
            }
        }
    }
    
    /**
     * Whether the taxonomy is a product taxonomy we support for variation inclusion.
     *
     * @param string $taxonomy Taxonomy name
     * @return bool
     */
    private function is_product_taxonomy(string $taxonomy): bool {
        return $taxonomy === 'product_cat' || $taxonomy === 'product_tag' || strpos($taxonomy, 'pa_') === 0;
    }
    
    /**
     * Resolve terms (slug, name, term_id, term_taxonomy_id) to term IDs.
     *
     * @param string $taxonomy Taxonomy name
     * @param array $terms Term values (slugs, names, or IDs)
     * @param string $field Field type: term_id, slug, name, term_taxonomy_id
     * @return array<int> Term IDs
     */
    private function resolve_terms_to_ids(string $taxonomy, array $terms, string $field): array {
        if ($field === 'term_id') {
            return array_map('intval', $terms);
        }
        if ($field === 'term_taxonomy_id') {
            global $wpdb;
            $tt_ids = array_map('intval', $terms);
            if (empty($tt_ids)) {
                return array();
            }
            $placeholders = implode(',', array_fill(0, count($tt_ids), '%d'));
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id IN ($placeholders)",
                ...$tt_ids
            ));
            return $ids ? array_map('intval', $ids) : array();
        }
        $args = array(
            'taxonomy'   => $taxonomy,
            'fields'     => 'ids',
            'hide_empty' => false,
        );
        if ($field === 'slug') {
            $args['slug'] = $terms;
        } elseif ($field === 'name') {
            $args['name'] = $terms;
        } else {
            return array();
        }
        $term_objects = get_terms($args);
        return is_array($term_objects) ? array_map('intval', $term_objects) : array();
    }
    
    /**
     * Add WHERE clause so variations whose parent is in the current category/tag are included.
     *
     * @param string $where Existing WHERE clause
     * @param WP_Query $query Query object
     * @return string Modified WHERE clause
     */
    public function posts_where_include_variations_in_tax_archives(string $where, $query): string {
        global $wpdb;

        if (!$this->should_modify_query($query)) {
            return $where;
        }

        // Get taxonomy term IDs: from query (set by modify_product_query) or from current archive
        $tax_term_ids = $query->get('sv_tax_term_ids');
        if (empty($tax_term_ids) || !is_array($tax_term_ids)) {
            $tax_term_ids = $this->get_current_archive_tax_term_ids();
        }
        if (empty($tax_term_ids)) {
            return $where;
        }
        
        $subqueries = array();
        foreach ($tax_term_ids as $taxonomy => $term_ids) {
            $term_ids = array_unique(array_map('intval', $term_ids));
            if (empty($term_ids)) {
                continue;
            }
            $placeholders = implode(',', array_fill(0, count($term_ids), '%d'));
            $subqueries[] = $wpdb->prepare(
                "(SELECT tr.object_id FROM {$wpdb->term_relationships} AS tr " .
                "INNER JOIN {$wpdb->term_taxonomy} AS tt ON tr.term_taxonomy_id = tt.term_taxonomy_id " .
                "WHERE tt.taxonomy = %s AND tt.term_id IN ($placeholders))",
                $taxonomy,
                ...$term_ids
            );
        }
        if (empty($subqueries)) {
            return $where;
        }
        
        // Include variations whose parent is in this category/tag: OR (variation AND parent IN (products in term))
        $parent_conditions = array_map(function ($sq) use ($wpdb) {
            return "{$wpdb->posts}.post_parent IN $sq";
        }, $subqueries);
        $where .= " OR ({$wpdb->posts}.post_type = 'product_variation' AND " . implode(' AND ', $parent_conditions) . ")";
        
        return $where;
    }
    
    /**
     * Get taxonomy => term IDs for the current archive (category or tag page).
     * Used when the query doesn't have sv_tax_term_ids set (e.g. woocommerce_product_query didn't run).
     *
     * @return array<string, array<int>> Map of taxonomy => list of term IDs, or empty array
     */
    private function get_current_archive_tax_term_ids(): array {
        if (!is_product_category() && !is_product_tag()) {
            return array();
        }
        $term = get_queried_object();
        if (!($term instanceof \WP_Term)) {
            return array();
        }
        if (!isset($term->taxonomy, $term->term_id) || !$this->is_product_taxonomy($term->taxonomy)) {
            return array();
        }
        return array($term->taxonomy => array((int) $term->term_id));
    }
    
    /**
     * Custom JOIN to get parent product ID for variations
     * 
     * @param string $join JOIN clause
     * @param WP_Query $query Query object
     * @return string Modified JOIN clause
     */
    public function custom_join(string $join, $query): string {
        global $wpdb;
        
        // Only apply on frontend product queries
        if (!$this->should_modify_query($query)) {
            return $join;
        }
        
        // Avoid conflicts with existing joins
        if (strpos($join, 'parent_meta') !== false) {
            return $join;
        }
        
        // Use prepared statement for security
        $join .= $wpdb->prepare(
            " LEFT JOIN {$wpdb->postmeta} AS parent_meta ON ({$wpdb->posts}.ID = parent_meta.post_id AND parent_meta.meta_key = %s)",
            '_parent_id'
        );
        
        return $join;
    }
    
    /**
     * Custom FIELDS to add parent grouping
     * 
     * @param string $fields FIELDS clause
     * @param WP_Query $query Query object
     * @return string Modified FIELDS clause
     */
    public function custom_fields(string $fields, $query): string {
        global $wpdb;
        
        // Only apply on frontend product queries
        if (!$this->should_modify_query($query)) {
            return $fields;
        }
        
        // Avoid conflicts with existing fields
        if (strpos($fields, 'parent_group') !== false) {
            return $fields;
        }
        
        $fields .= ", CASE WHEN parent_meta.meta_value IS NOT NULL THEN parent_meta.meta_value ELSE {$wpdb->posts}.ID END AS parent_group";
        
        return $fields;
    }
    
    /**
     * Custom ORDER BY to group variations with their parent products
     * 
     * @param string $orderby ORDER BY clause
     * @param WP_Query $query Query object
     * @return string Modified ORDER BY clause
     */
    public function custom_orderby(string $orderby, $query): string {
        global $wpdb;
        
        // Only apply on frontend product queries
        if (!$this->should_modify_query($query)) {
            return $orderby;
        }
        
        // Avoid conflicts with existing ordering
        if (strpos($orderby, 'parent_group') !== false) {
            return $orderby;
        }
        
        // Group by parent product ID, then by product type (parent first, then variations)
        $custom_orderby = "
            parent_group ASC,
            CASE 
                WHEN parent_meta.meta_value IS NOT NULL THEN 1 
                ELSE 0 
            END ASC,
            {$wpdb->posts}.menu_order ASC,
            {$wpdb->posts}.ID ASC
        ";
        
        return $custom_orderby;
    }
    
    /**
     * Check if we should modify this query
     * 
     * @param WP_Query $query Query object
     * @return bool Whether to modify the query
     */
    private function should_modify_query($query): bool {
        $settings = $this->get_cached_settings();
        
        // Only modify if either option is enabled
        if ($settings['display_variations'] === 'no' && $settings['hide_main_product'] === 'no') {
            return false;
        }
        
        // Don't modify admin queries
        if (is_admin()) {
            return false;
        }
        
        // Don't modify AJAX requests (like price filters)
        if (wp_doing_ajax()) {
            return false;
        }
        
        // Don't modify WooCommerce internal queries - sanitize input
        $min_price = sanitize_text_field($_GET['min_price'] ?? '');
        $max_price = sanitize_text_field($_GET['max_price'] ?? '');
        $price_filter = sanitize_text_field($_GET['price_filter'] ?? '');
        
        if (!empty($min_price) || !empty($max_price) || !empty($price_filter)) {
            return false;
        }
        
        // Don't modify Blocksy theme filter requests - sanitize input
        $blocksy_filter = sanitize_text_field($_GET['blocksy_filter'] ?? '');
        $ct_filter = sanitize_text_field($_GET['ct_filter'] ?? '');
        
        if (!empty($blocksy_filter) || !empty($ct_filter)) {
            return false;
        }
        
        // Only modify on shop page, category pages, and search results
        if (!is_shop() && !is_product_category() && !is_product_tag() && !is_search()) {
            return false;
        } 
        
        // Check if this is the product query we should modify.
        // On the shop page the product query is often NOT the main query (is_main_query() is false),
        // so we also accept any query whose post_type we already set to product + product_variation.
        $post_types = $query->get('post_type');
        $is_product_query = false;
        if (is_array($post_types)) {
            $is_product_query = in_array('product', $post_types, true) || in_array('product_variation', $post_types, true);
            $is_our_shop_query = in_array('product', $post_types, true) && in_array('product_variation', $post_types, true);
        } else {
            $is_product_query = $post_types === 'product' || $post_types === 'product_variation';
            $is_our_shop_query = false;
        }
        
        // Require either main query (category/tag/search) or our modified shop query (post_type already includes both)
        if (!$query->is_main_query() && !$is_our_shop_query) {
            return false;
        }
        
        return $is_product_query;
    }
}

/**
 * Check if WooCommerce is active
 * 
 * @return bool Whether WooCommerce is active
 */
function sv_check_woocommerce(): bool {
    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', function(): void {
            echo '<div class="notice notice-error"><p>' . 
                 esc_html__('WooCommerce is required for this plugin to work.', 'single-variations') . 
                 '</p></div>';
        });
        return false;
    }
    return true;
}

/**
 * Initialize the plugin
 */
function sv_init_plugin(): void {
    if (sv_check_woocommerce()) {
        new DisplayVariationsSingleProducts();
    }
}
add_action('plugins_loaded', 'sv_init_plugin');

/**
 * Plugin activation hook
 */
register_activation_hook(__FILE__, 'sv_activate_plugin');
function sv_activate_plugin(): void {
    if (sv_check_woocommerce()) {
        // Set default options
        add_option('wc_display_variations_as_single', 'no');
        add_option('wc_hide_main_product', 'no');
        
        add_action('admin_notices', function(): void {
            echo '<div class="notice notice-success"><p>' . 
                 esc_html__('Display Variations as Single Products plugin has been activated.', 'single-variations') . 
                 '</p></div>';
        });
    }
}

/**
 * Plugin deactivation hook
 */
register_deactivation_hook(__FILE__, 'sv_deactivate_plugin');
function sv_deactivate_plugin(): void {
    add_action('admin_notices', function(): void {
        echo '<div class="notice notice-info"><p>' . 
             esc_html__('Display Variations as Single Products plugin has been deactivated.', 'single-variations') . 
             '</p></div>';
    });
}

/**
 * Legacy function for backward compatibility (deprecated)
 * 
 * @param WP_Query $query Query object
 * @deprecated 1.1 Use DisplayVariationsSingleProducts class instead
 */
function woo_variations_as_single_products($query): void {
    _deprecated_function(__FUNCTION__, '1.1', 'DisplayVariationsSingleProducts class');
}

/**
 * Legacy function for backward compatibility (deprecated)
 * 
 * @param WP_Query $query Query object
 * @deprecated 1.1 Use DisplayVariationsSingleProducts class instead
 */
function woo_hide_main_variable_product($query): void {
    _deprecated_function(__FUNCTION__, '1.1', 'DisplayVariationsSingleProducts class');
}