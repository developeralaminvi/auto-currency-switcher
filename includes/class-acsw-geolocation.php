<?php
if (!defined('ABSPATH')) exit;

class ACSW_Geolocation {
    private static $instance = null;
    public static function instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct() {
        add_action('init', [$this, 'maybe_set_currency_by_geolocation'], 2);
    }

    public function maybe_set_currency_by_geolocation() {
        $settings = get_option('acsw_settings', []);
        if (($settings['enabled'] ?? 'yes') !== 'yes') return;
        if (($settings['enable_geolocation'] ?? 'yes') !== 'yes') return;

        // If cookie already set, respect it
        if (isset($_COOKIE['acsw_currency']) && !empty($_COOKIE['acsw_currency'])) return;
        if (is_admin()) return;

        $currency = $this->detect_currency_by_ip();
        if ($currency) {
            // Set cookie
            if (!headers_sent()) {
                setcookie('acsw_currency', $currency, time() + YEAR_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN);
            }
            $_COOKIE['acsw_currency'] = $currency;
            // Also set in currency class
            if (class_exists('ACSW_Currency')) {
                ACSW_Currency::instance()->set_current_currency($currency);
            }
        }
    }

    public function detect_currency_by_ip() {
        $country = $this->get_country_code();
        if (!$country) return null;
        $map = $this->country_currency_map();
        if (isset($map[$country])) {
            $currency = $map[$country];
            // Check if supported
            $settings = get_option('acsw_settings', []);
            $supported = $settings['supported_currencies'] ?? ['USD','GBP','EUR','INR','SAR','AED'];
            if (in_array($currency, $supported)) {
                return $currency;
            }
            // If Euro but not in supported but EUR is supported, return EUR
            return null;
        }
        return null;
    }

    public function get_country_code() {
        // Try WooCommerce geolocation
        if (class_exists('WC_Geolocation')) {
            $ip = WC_Geolocation::get_ip_address();
            $location = WC_Geolocation::geolocate_ip($ip);
            if (!empty($location['country'])) {
                return $location['country'];
            }
        }

        // Try Cloudflare header
        if (!empty($_SERVER['HTTP_CF_IPCOUNTRY'])) {
            return strtoupper(sanitize_text_field($_SERVER['HTTP_CF_IPCOUNTRY']));
        }

        // Fallback: we will handle via JS, return null for now to let JS do it
        return null;
    }

    public function country_currency_map() {
        return [
            // USD
            'US' => 'USD',
            'CA' => 'USD',
            'AU' => 'USD', // show USD for AU unless AED etc added
            // GBP
            'GB' => 'GBP',
            'UK' => 'GBP',
            // EUR - Eurozone
            'DE' => 'EUR',
            'FR' => 'EUR',
            'IT' => 'EUR',
            'ES' => 'EUR',
            'NL' => 'EUR',
            'BE' => 'EUR',
            'IE' => 'EUR',
            'PT' => 'EUR',
            'AT' => 'EUR',
            'FI' => 'EUR',
            'GR' => 'EUR',
            'LV' => 'EUR',
            'LT' => 'EUR',
            'LU' => 'EUR',
            'MT' => 'EUR',
            'SK' => 'EUR',
            'SI' => 'EUR',
            'EE' => 'EUR',
            'CY' => 'EUR',
            'HR' => 'EUR',
            // INR
            'IN' => 'INR',
            // SAR
            'SA' => 'SAR',
            // AED
            'AE' => 'AED',
            // Additional mappings to EUR for nearby
            'BG' => 'EUR',
            'RO' => 'EUR',
            'PL' => 'EUR',
            'CZ' => 'EUR',
            'HU' => 'EUR',
            'SE' => 'EUR',
            'DK' => 'EUR',
            'NO' => 'EUR',
        ];
    }

    // For JS fallback, expose map
    public static function get_js_map() {
        $inst = self::instance();
        return $inst->country_currency_map();
    }
}
