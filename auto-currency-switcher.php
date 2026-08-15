<?php
/**
 * Plugin Name: Auto Currency Switcher for WooCommerce
 * Plugin URI: https://devalamin.me/
 * Description: GeoIP auto currency detection + floating switcher popup with full color customization. Base currency USD. Supports GBP, USD, EUR, INR, SAR, AED. Auto rate via free API or manual rates. Same position on PC & Mobile.
 * Version: 1.4.1
 * Author: Al Amin
 * Author URI: https://devalamin.me/
 * Text Domain: auto-currency-switcher
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 6.0
 * License: GPL v2 or later
 */

if (!defined('ABSPATH')) exit;

define('ACSW_VERSION', '1.4.1');
define('ACSW_FILE', __FILE__);
define('ACSW_PATH', plugin_dir_path(__FILE__));
define('ACSW_URL', plugin_dir_url(__FILE__));
define('ACSW_BASENAME', plugin_basename(__FILE__));

final class ACSW_Plugin {
    private static $instance = null;
    
    public static function instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct() {
        add_action('plugins_loaded', [$this, 'init']);
        register_activation_hook(__FILE__, [$this, 'activate']);
        register_deactivation_hook(__FILE__, [$this, 'deactivate']);
    }

    public function init() {
        // Check WooCommerce
        if (!class_exists('WooCommerce')) {
            add_action('admin_notices', function() {
                echo '<div class="notice notice-error"><p><strong>Auto Currency Switcher</strong> requires WooCommerce to be active.</p></div>';
            });
            return;
        }

        require_once ACSW_PATH . 'includes/class-acsw-settings.php';
        require_once ACSW_PATH . 'includes/class-acsw-currency.php';
        require_once ACSW_PATH . 'includes/class-acsw-geolocation.php';
        require_once ACSW_PATH . 'includes/class-acsw-frontend.php';

        ACSW_Settings::instance();
        ACSW_Currency::instance();
        ACSW_Geolocation::instance();
        ACSW_Frontend::instance();

        add_action('init', [$this, 'load_textdomain']);
    }

    public function load_textdomain() {
        load_plugin_textdomain('auto-currency-switcher', false, dirname(ACSW_BASENAME) . '/languages');
    }

    public function activate() {
        $default = [
            'enabled' => 'yes',
            'base_currency' => 'USD',
            'supported_currencies' => ['USD','GBP','EUR','INR','SAR','AED'],
            'rate_mode' => 'auto',
            'auto_update_interval' => 'daily',
            'enable_geolocation' => 'yes',
            'auto_close_popup' => 'yes',
            // Colors
            'floating_position' => 'right-middle',
            'floating_btn_bg' => '#1a1a1a',
            'floating_btn_text' => '#ffffff',
            'floating_btn_hover_bg' => '#000000',
            'floating_btn_hover_text' => '#ffffff',
            'popup_bg' => '#ffffff',
            'popup_header_bg' => '#f8f9fa',
            'popup_text' => '#111111',
            'popup_border_radius' => '16',
            'currency_item_hover_bg' => '#f1f3f5',
            'currency_item_hover_text' => '#111111',
            'active_currency_bg' => '#111111',
            'active_currency_text' => '#ffffff',
            'overlay_bg' => 'rgba(0,0,0,0.2)',
            'enable_shadow' => 'yes',
        ];
        $existing = get_option('acsw_settings');
        if (!$existing) {
            update_option('acsw_settings', $default);
        } else {
            // Merge new color keys if not exist
            $merged = wp_parse_args($existing, $default);
            update_option('acsw_settings', $merged);
        }
        $default_rates = [
            'USD' => 1,
            'GBP' => 0.79,
            'EUR' => 0.92,
            'INR' => 83.50,
            'SAR' => 3.75,
            'AED' => 3.67,
        ];
        if (!get_option('acsw_exchange_rates')) {
            update_option('acsw_exchange_rates', $default_rates);
        }
        if (!get_option('acsw_manual_rates')) {
            update_option('acsw_manual_rates', $default_rates);
        }
        if (!wp_next_scheduled('acsw_daily_rate_update')) {
            wp_schedule_event(time(), 'daily', 'acsw_daily_rate_update');
        }
    }

    public function deactivate() {
        wp_clear_scheduled_hook('acsw_daily_rate_update');
    }
}

function acsw() {
    return ACSW_Plugin::instance();
}
acsw();

// Cron callback for fetching rates
add_action('acsw_daily_rate_update', function() {
    if (class_exists('ACSW_Currency')) {
        ACSW_Currency::instance()->fetch_and_save_rates();
    }
});
