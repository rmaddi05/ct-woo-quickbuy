<?php
/**
 * Plugin Name:       CT WooCommerce Quick Buy
 * Plugin URI:        https://github.com/yourusername/ct-woo-quickbuy
 * Description:       Adds a "Buy Now" button to WooCommerce products that bypasses the cart and takes customers directly to checkout. Configurable position, button text, and styling via the admin settings panel. Proven to reduce checkout friction and improve conversion rates.
 * Version:           1.1.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * WC requires at least: 6.0
 * WC tested up to:   8.4
 * Author:            Your Name
 * Author URI:        https://github.com/yourusername
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ct-woo-quickbuy
 *
 * @package CTWooQuickBuy
 */

defined('ABSPATH') || exit;

define('CT_QUICKBUY_VERSION', '1.1.0');
define('CT_QUICKBUY_DIR',     plugin_dir_path(__FILE__));
define('CT_QUICKBUY_URI',     plugin_dir_url(__FILE__));

// Guard: WooCommerce must be active
function ct_quickbuy_check_woocommerce() {
    if ( ! class_exists('WooCommerce') ) {
        add_action('admin_notices', function() {
            echo '<div class="notice notice-error"><p>';
            esc_html_e('CT Quick Buy requires WooCommerce to be installed and active.', 'ct-woo-quickbuy');
            echo '</p></div>';
        });
        return false;
    }
    return true;
}
add_action('plugins_loaded', 'ct_quickbuy_check_woocommerce');

// Main class
class CT_WooQuickBuy {

    private static $instance = null;

    private $defaults = array(
        'button_text'     => 'Buy Now',
        'button_position' => 'after_add_to_cart',
        'skip_cart'       => '1',
        'button_style'    => 'solid',
        'button_color'    => '#e63312',
        'text_color'      => '#ffffff',
        'show_on_single'  => '1',
        'show_on_loop'    => '0',
        'exclude_cats'    => '',
    );

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct() {
        add_action('init',                      array($this, 'init'));
        add_action('wp_enqueue_scripts',        array($this, 'frontend_scripts'));
        add_action('admin_menu',                array($this, 'admin_menu'));
        add_action('admin_init',                array($this, 'register_settings'));
        add_action('wp_ajax_ct_quick_buy',      array($this, 'ajax_quick_buy'));
        add_action('wp_ajax_nopriv_ct_quick_buy', array($this, 'ajax_quick_buy'));
    }

    public function init() {
        if ( ! class_exists('WooCommerce') ) return;

        $position = $this->get_option('button_position');

        if ( $this->get_option('show_on_single', '1') ) {
            $hook_map = array(
                'before_add_to_cart' => array('woocommerce_before_add_to_cart_button', 5),
                'after_add_to_cart'  => array('woocommerce_after_add_to_cart_button', 15),
                'below_add_to_cart'  => array('woocommerce_after_add_to_cart_form', 10),
            );
            $hook = $hook_map[$position] ?? $hook_map['after_add_to_cart'];
            add_action($hook[0], array($this, 'render_single_button'), $hook[1]);
        }

        if ( $this->get_option('show_on_loop', '0') ) {
            add_action('woocommerce_after_shop_loop_item', array($this, 'render_loop_button'), 11);
        }
    }

    // ============================================================
    // BUTTON RENDERING
    // ============================================================

    public function render_single_button() {
        global $product;
        if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) return;
        if ( $this->is_excluded_category($product) ) return;

        $text  = esc_html( $this->get_option('button_text', 'Buy Now') );
        $pid   = $product->get_id();
        $nonce = wp_create_nonce('ct_quickbuy_' . $pid);
        $type  = $product->get_type();

        if ( in_array($type, array('variable', 'grouped')) ) {
            // For variable products: redirect to checkout after adding via form
            ?>
            <button type="button"
                    class="ct-quick-buy-btn button alt"
                    data-product-id="<?php echo esc_attr($pid); ?>"
                    data-product-type="<?php echo esc_attr($type); ?>"
                    data-nonce="<?php echo esc_attr($nonce); ?>">
                <?php echo $text; ?>
            </button>
            <?php
        } else {
            ?>
            <a href="<?php echo esc_url($this->get_checkout_url($pid)); ?>"
               class="ct-quick-buy-btn button alt"
               data-product-id="<?php echo esc_attr($pid); ?>"
               data-nonce="<?php echo esc_attr($nonce); ?>">
                <?php echo $text; ?>
            </a>
            <?php
        }
    }

    public function render_loop_button() {
        global $product;
        if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) return;
        if ( $this->is_excluded_category($product) ) return;

        $text = esc_html( $this->get_option('button_text', 'Buy Now') );
        $pid  = $product->get_id();
        echo '<a href="' . esc_url($this->get_checkout_url($pid)) . '" class="ct-quick-buy-btn button">' . $text . '</a>';
    }

    private function get_checkout_url($product_id) {
        if ( ! $this->get_option('skip_cart', '1') ) {
            return get_permalink($product_id);
        }
        return add_query_arg(array(
            'ct_quick_buy' => $product_id,
            'nonce'        => wp_create_nonce('ct_quickbuy_' . $product_id),
        ), wc_get_checkout_url());
    }

    private function is_excluded_category($product) {
        $excluded = $this->get_option('exclude_cats', '');
        if ( ! $excluded ) return false;
        $excluded_ids = array_map('intval', explode(',', $excluded));
        $product_cats = $product->get_category_ids();
        return ! empty(array_intersect($excluded_ids, $product_cats));
    }

    // ============================================================
    // AJAX: ADD TO CART + REDIRECT TO CHECKOUT
    // ============================================================

    public function ajax_quick_buy() {
        check_ajax_referer('ct_quickbuy_' . intval($_POST['product_id']), 'nonce');

        $product_id   = intval($_POST['product_id']);
        $variation_id = intval($_POST['variation_id'] ?? 0);
        $quantity     = max(1, intval($_POST['quantity'] ?? 1));
        $variations   = $_POST['variations'] ?? array();

        WC()->cart->empty_cart();

        if ( $variation_id ) {
            WC()->cart->add_to_cart($product_id, $quantity, $variation_id, $variations);
        } else {
            WC()->cart->add_to_cart($product_id, $quantity);
        }

        wp_send_json_success(array(
            'redirect' => wc_get_checkout_url(),
        ));
    }

    // ============================================================
    // FRONTEND SCRIPTS
    // ============================================================

    public function frontend_scripts() {
        if ( ! function_exists('is_woocommerce') ) return;
        if ( ! is_product() && ! is_shop() && ! is_product_category() ) return;

        wp_enqueue_style(
            'ct-quickbuy-style',
            CT_QUICKBUY_URI . 'assets/css/quickbuy.css',
            array(),
            CT_QUICKBUY_VERSION
        );

        wp_enqueue_script(
            'ct-quickbuy-script',
            CT_QUICKBUY_URI . 'assets/js/quickbuy.js',
            array('jquery'),
            CT_QUICKBUY_VERSION,
            true
        );

        // Inline CSS overrides from settings
        $color      = sanitize_hex_color($this->get_option('button_color', '#e63312'));
        $text_color = sanitize_hex_color($this->get_option('text_color', '#ffffff'));
        $style_type = $this->get_option('button_style', 'solid');

        $inline_css = ".ct-quick-buy-btn { ";
        if ($style_type === 'solid') {
            $inline_css .= "background-color:{$color} !important; color:{$text_color} !important; border-color:{$color} !important;";
        } else {
            $inline_css .= "background:transparent !important; color:{$color} !important; border:2px solid {$color} !important;";
        }
        $inline_css .= " }";
        $inline_css .= ".ct-quick-buy-btn:hover { opacity:0.88; transform:translateY(-1px); }";

        wp_add_inline_style('ct-quickbuy-style', $inline_css);

        wp_localize_script('ct-quickbuy-script', 'ctQuickBuy', array(
            'ajaxUrl'     => admin_url('admin-ajax.php'),
            'checkoutUrl' => wc_get_checkout_url(),
            'i18n'        => array(
                'adding'  => __('Adding...', 'ct-woo-quickbuy'),
                'error'   => __('Something went wrong. Please try again.', 'ct-woo-quickbuy'),
            ),
        ));
    }

    // ============================================================
    // ADMIN SETTINGS
    // ============================================================

    public function admin_menu() {
        add_submenu_page(
            'woocommerce',
            __('Quick Buy Settings', 'ct-woo-quickbuy'),
            __('Quick Buy', 'ct-woo-quickbuy'),
            'manage_woocommerce',
            'ct-quick-buy',
            array($this, 'settings_page')
        );
    }

    public function register_settings() {
        $fields = array(
            'button_text', 'button_position', 'skip_cart',
            'button_style', 'button_color', 'text_color',
            'show_on_single', 'show_on_loop', 'exclude_cats',
        );
        foreach ($fields as $field) {
            register_setting('ct_quickbuy_group', 'ct_quickbuy_' . $field);
        }
    }

    public function settings_page() {
        if ( ! current_user_can('manage_woocommerce') ) return;
        $saved = isset($_GET['settings-updated']);
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('CT Quick Buy Settings', 'ct-woo-quickbuy'); ?></h1>
            <?php if ($saved) : ?>
                <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Settings saved.', 'ct-woo-quickbuy'); ?></p></div>
            <?php endif; ?>
            <form method="post" action="options.php">
                <?php settings_fields('ct_quickbuy_group'); ?>
                <table class="form-table">
                    <tr>
                        <th><label for="ct_quickbuy_button_text"><?php esc_html_e('Button Text', 'ct-woo-quickbuy'); ?></label></th>
                        <td><input type="text" name="ct_quickbuy_button_text" id="ct_quickbuy_button_text" value="<?php echo esc_attr($this->get_option('button_text', 'Buy Now')); ?>" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th><label for="ct_quickbuy_button_position"><?php esc_html_e('Button Position', 'ct-woo-quickbuy'); ?></label></th>
                        <td>
                            <select name="ct_quickbuy_button_position" id="ct_quickbuy_button_position">
                                <option value="before_add_to_cart" <?php selected($this->get_option('button_position'), 'before_add_to_cart'); ?>><?php esc_html_e('Before Add to Cart', 'ct-woo-quickbuy'); ?></option>
                                <option value="after_add_to_cart"  <?php selected($this->get_option('button_position'), 'after_add_to_cart');  ?>><?php esc_html_e('After Add to Cart', 'ct-woo-quickbuy'); ?></option>
                                <option value="below_add_to_cart"  <?php selected($this->get_option('button_position'), 'below_add_to_cart');  ?>><?php esc_html_e('Below Add to Cart Form', 'ct-woo-quickbuy'); ?></option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Skip Cart', 'ct-woo-quickbuy'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="ct_quickbuy_skip_cart" value="1" <?php checked('1', $this->get_option('skip_cart', '1')); ?> />
                                <?php esc_html_e('Skip cart and go directly to checkout', 'ct-woo-quickbuy'); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="ct_quickbuy_button_style"><?php esc_html_e('Button Style', 'ct-woo-quickbuy'); ?></label></th>
                        <td>
                            <select name="ct_quickbuy_button_style" id="ct_quickbuy_button_style">
                                <option value="solid"   <?php selected($this->get_option('button_style'), 'solid'); ?>><?php esc_html_e('Solid', 'ct-woo-quickbuy'); ?></option>
                                <option value="outline" <?php selected($this->get_option('button_style'), 'outline'); ?>><?php esc_html_e('Outline', 'ct-woo-quickbuy'); ?></option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="ct_quickbuy_button_color"><?php esc_html_e('Button Color', 'ct-woo-quickbuy'); ?></label></th>
                        <td><input type="color" name="ct_quickbuy_button_color" id="ct_quickbuy_button_color" value="<?php echo esc_attr($this->get_option('button_color', '#e63312')); ?>" /></td>
                    </tr>
                    <tr>
                        <th><label for="ct_quickbuy_text_color"><?php esc_html_e('Button Text Color', 'ct-woo-quickbuy'); ?></label></th>
                        <td><input type="color" name="ct_quickbuy_text_color" id="ct_quickbuy_text_color" value="<?php echo esc_attr($this->get_option('text_color', '#ffffff')); ?>" /></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Show On', 'ct-woo-quickbuy'); ?></th>
                        <td>
                            <label><input type="checkbox" name="ct_quickbuy_show_on_single" value="1" <?php checked('1', $this->get_option('show_on_single', '1')); ?> /> <?php esc_html_e('Single Product Page', 'ct-woo-quickbuy'); ?></label><br>
                            <label><input type="checkbox" name="ct_quickbuy_show_on_loop"   value="1" <?php checked('1', $this->get_option('show_on_loop', '0')); ?>   /> <?php esc_html_e('Shop / Category Loops', 'ct-woo-quickbuy'); ?></label>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="ct_quickbuy_exclude_cats"><?php esc_html_e('Exclude Categories (IDs)', 'ct-woo-quickbuy'); ?></label></th>
                        <td>
                            <input type="text" name="ct_quickbuy_exclude_cats" id="ct_quickbuy_exclude_cats" value="<?php echo esc_attr($this->get_option('exclude_cats', '')); ?>" class="regular-text" placeholder="e.g. 12,45,89" />
                            <p class="description"><?php esc_html_e('Comma-separated category IDs to hide the Quick Buy button.', 'ct-woo-quickbuy'); ?></p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }

    private function get_option($key, $default = '') {
        return get_option('ct_quickbuy_' . $key, $this->defaults[$key] ?? $default);
    }
}

// Init
add_action('woocommerce_loaded', function() {
    CT_WooQuickBuy::instance();
});

// Handle quick buy on checkout page load
add_action('template_redirect', function() {
    if ( ! isset($_GET['ct_quick_buy']) ) return;

    $product_id = intval($_GET['ct_quick_buy']);
    $nonce      = sanitize_text_field($_GET['nonce'] ?? '');

    if ( ! wp_verify_nonce($nonce, 'ct_quickbuy_' . $product_id) ) return;
    if ( ! $product_id ) return;

    $product = wc_get_product($product_id);
    if ( ! $product || ! $product->is_purchasable() ) return;

    WC()->cart->empty_cart();
    WC()->cart->add_to_cart($product_id, 1);
});
