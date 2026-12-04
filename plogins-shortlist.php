<?php
/**
 * Plugin Name:       Shortlist - Wishlist for WooCommerce
 * Plugin URI:        https://plogins.com/plogins-shortlist/
 * Description:        Lightweight, accessible WooCommerce wishlist - guest + customer lists, AJAX, My Account, shortcode, no jQuery
 * Version:           1.1.13
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * Author:            WPPoland.com
 * Author URI:        https://wppoland.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       plogins-shortlist
 * Domain Path:       /languages
 * WC requires at least: 8.0
 * WC tested up to: 11.2
 *
 * @package Shortlist
 */

declare(strict_types=1);

namespace Shortlist;

defined('ABSPATH') || exit;

const VERSION     = '1.1.13';
const PLUGIN_FILE = __FILE__;

define('SHORTLIST_DIR', plugin_dir_path(__FILE__));
define('SHORTLIST_URL', plugin_dir_url(__FILE__));

require_once __DIR__ . '/autoload.php';

register_deactivation_hook(__FILE__, static function (): void {
    wp_clear_scheduled_hook('shortlist_prune_guests');
});

// HPOS + cart/checkout blocks compatibility.
add_action('before_woocommerce_init', static function (): void {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

add_action('plugins_loaded', static function (): void {
    if (! class_exists('WooCommerce')) {
        add_action('admin_notices', static function (): void {
            echo '<div class="notice notice-error"><p>';
            echo esc_html__('Plogins Shortlist - Wishlist for WooCommerce requires WooCommerce to be active.', 'plogins-shortlist');
            echo '</p></div>';
        });
        return;
    }

    add_action('init', static function (): void {
        Plugin::instance()->boot();
    }, 0);
}, 10);
