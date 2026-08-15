<?php
if (!defined('ABSPATH')) exit;

class ACSW_Currency {
    private static $instance = null;
    public static function instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private $settings;
    private $current_currency = null;

    public function __construct() {
        $this->settings = get_option('acsw_settings', []);
        
        // Early currency detection & Cache Vary Headers
        add_action('init', [$this, 'init_currency'], 1);
        add_action('init', [$this, 'set_cache_vary_headers'], 1);

        // WooCommerce currency filters
        add_filter('woocommerce_currency', [$this, 'filter_currency'], 9999);
        add_filter('woocommerce_currency_symbol', [$this, 'filter_currency_symbol'], 9999, 2);

        // Price conversion
        add_filter('woocommerce_product_get_price', [$this, 'convert_product_price'], 9999, 2);
        add_filter('woocommerce_product_get_regular_price', [$this, 'convert_product_price'], 9999, 2);
        add_filter('woocommerce_product_get_sale_price', [$this, 'convert_product_price'], 9999, 2);
        add_filter('woocommerce_product_variation_get_price', [$this, 'convert_product_price'], 9999, 2);
        add_filter('woocommerce_product_variation_get_regular_price', [$this, 'convert_product_price'], 9999, 2);
        add_filter('woocommerce_product_variation_get_sale_price', [$this, 'convert_product_price'], 9999, 2);
        
        add_filter('woocommerce_variation_prices_price', [$this, 'convert_variation_price'], 9999, 3);
        add_filter('woocommerce_variation_prices_regular_price', [$this, 'convert_variation_price'], 9999, 3);
        add_filter('woocommerce_variation_prices_sale_price', [$this, 'convert_variation_price'], 9999, 3);
        add_filter('woocommerce_get_variation_prices_hash', [$this, 'add_currency_to_variation_hash'], 9999, 3);

        // Cart
        add_filter('woocommerce_cart_product_price', [$this, 'convert_cart_price'], 9999, 2);
        add_filter('woocommerce_cart_product_subtotal', [$this, 'convert_cart_subtotal'], 9999, 4);

        // Wrap formatted prices for JS anti-double conversion
        add_filter('wc_price', [$this, 'wrap_wc_price'], 9999, 3);

        // Ajax endpoint to set currency
        add_action('wp_ajax_acsw_set_currency', [$this, 'ajax_set_currency']);
        add_action('wp_ajax_nopriv_acsw_set_currency', [$this, 'ajax_set_currency']);
    }

    public function init_currency() {
        $this->settings = get_option('acsw_settings', []);
        if (($this->settings['enabled'] ?? 'yes') !== 'yes') {
            $this->current_currency = $this->settings['base_currency'] ?? 'USD';
            return;
        }

        // Check URL param ?currency=XXX for testing
        if (isset($_GET['currency']) && $this->is_supported($_GET['currency'])) {
            $cur = strtoupper(sanitize_text_field($_GET['currency']));
            $this->set_currency_cookie($cur);
            $this->current_currency = $cur;
            return;
        }

        // Check cookie
        if (isset($_COOKIE['acsw_currency']) && $this->is_supported($_COOKIE['acsw_currency'])) {
            $this->current_currency = strtoupper(sanitize_text_field($_COOKIE['acsw_currency']));
            return;
        }

        // Default to base
        $this->current_currency = $this->settings['base_currency'] ?? 'USD';
    }

    public function set_cache_vary_headers() {
        if (headers_sent()) return;
        // LiteSpeed Cache cookie vary
        header('X-LiteSpeed-Vary: cookie=acsw_currency');
        // Prevent caching on AJAX set currency
        if (isset($_POST['action']) && $_POST['action'] === 'acsw_set_currency') {
            nocache_headers();
            if (!defined('DONOTCACHEPAGE')) {
                define('DONOTCACHEPAGE', true);
            }
        }
    }

    public function set_current_currency($code) {
        if ($this->is_supported($code)) {
            $this->current_currency = strtoupper($code);
            $this->set_currency_cookie($this->current_currency);
        }
    }

    public function get_current_currency() {
        if ($this->current_currency === null) {
            $this->init_currency();
        }
        return $this->current_currency;
    }

    public function get_base_currency() {
        return $this->settings['base_currency'] ?? 'USD';
    }

    public function get_supported_currencies() {
        return $this->settings['supported_currencies'] ?? ['USD','GBP','EUR','INR','SAR','AED'];
    }

    public function is_supported($code) {
        $code = strtoupper($code);
        return in_array($code, $this->get_supported_currencies());
    }

    public function get_rates() {
        $rates = get_option('acsw_exchange_rates', []);
        // ensure base =1
        $base = $this->get_base_currency();
        $rates[$base] = 1;
        return $rates;
    }

    public function get_rate($to_currency) {
        $to_currency = strtoupper($to_currency);
        $base = $this->get_base_currency();
        if ($to_currency === $base) return 1;
        $rates = $this->get_rates();
        return isset($rates[$to_currency]) ? floatval($rates[$to_currency]) : 1;
    }

    public function convert_amount($amount, $to_currency = null) {
        if ($to_currency === null) {
            $to_currency = $this->get_current_currency();
        }
        $rate = $this->get_rate($to_currency);
        return $amount * $rate;
    }

    // Filters
    public function filter_currency($currency) {
        if (is_admin() && !wp_doing_ajax()) return $currency;
        if (($this->settings['enabled'] ?? 'yes') !== 'yes') return $currency;
        return $this->get_current_currency();
    }

    public function filter_currency_symbol($symbol, $currency) {
        if (is_admin() && !wp_doing_ajax()) return $symbol;
        $current = $this->get_current_currency();
        // If filtering current currency, return correct symbol
        $symbols = [
            'USD' => '$',
            'GBP' => '£',
            'EUR' => '€',
            'INR' => '₹',
            'SAR' => '﷼',
            'AED' => 'AED',
        ];
        if (isset($symbols[$current])) {
            // WooCommerce might call with different currency param, but we return current's symbol if currency == current
            if ($currency === $current || $currency === $this->get_current_currency()) {
                return $symbols[$current];
            }
        }
        return $symbol;
    }

    public function should_convert() {
        if (is_admin() && !wp_doing_ajax()) return false;
        if (($this->settings['enabled'] ?? 'yes') !== 'yes') return false;
        $base = $this->get_base_currency();
        $curr = $this->get_current_currency();
        return $base !== $curr;
    }

    private static $converted_prices = [];

    public function convert_product_price($price, $product = null) {
        if (!$this->should_convert()) return $price;
        if ($price === '' || $price === null) return $price;

        $float_price = floatval($price);
        if ($float_price <= 0) return $price;

        $current_currency = $this->get_current_currency();
        $product_id = is_object($product) ? $product->get_id() : 0;
        $key = $product_id . '_' . $current_currency . '_' . (string)$float_price;

        if (isset(self::$converted_prices[$key])) {
            return self::$converted_prices[$key];
        }

        // Prevent double-converting an already converted price in the filter chain
        if (in_array($float_price, self::$converted_prices, true)) {
            return $float_price;
        }

        $rate = $this->get_rate($current_currency);
        $converted = round($float_price * $rate, 2);

        self::$converted_prices[$key] = $converted;
        return $converted;
    }

    public function convert_variation_price($price, $variation = null, $product = null) {
        return $this->convert_product_price($price, $product);
    }

    public function add_currency_to_variation_hash($hash, $product, $for_display) {
        $hash[] = $this->get_current_currency();
        $hash[] = $this->get_rate($this->get_current_currency());
        return $hash;
    }

    public function convert_cart_price($price, $product) {
        // $price is already formatted HTML, so we can't convert here reliably
        // WC calls this after get_price conversion, so leave
        return $price;
    }

    public function convert_cart_subtotal($subtotal, $product, $quantity, $cart) {
        return $subtotal;
    }

    public function wrap_wc_price($return, $price, $args) {
        if (is_admin() && !wp_doing_ajax()) return $return;
        if (($this->settings['enabled'] ?? 'yes') !== 'yes') return $return;
        $current_currency = $this->get_current_currency();
        return sprintf(
            '<span class="acsw-price-wrapper" data-acsw-raw-price="%s" data-acsw-currency="%s">%s</span>',
            esc_attr($price),
            esc_attr($current_currency),
            $return
        );
    }

    public function set_currency_cookie($currency) {
        if (headers_sent()) {
            // set via JS fallback will handle
            return;
        }
        setcookie('acsw_currency', $currency, time() + YEAR_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN);
        $_COOKIE['acsw_currency'] = $currency;
    }

    public function ajax_set_currency() {
        $currency = isset($_POST['currency']) ? strtoupper(sanitize_text_field($_POST['currency'])) : '';
        if (!$this->is_supported($currency)) {
            wp_send_json_error(['message'=>'Unsupported currency']);
        }
        $this->set_currency_cookie($currency);
        // also set transient for server cache?
        wp_send_json_success(['currency'=>$currency]);
    }

    // Fetch rates from free APIs
    public function fetch_and_save_rates($force = false) {
        $settings = get_option('acsw_settings', []);
        if (($settings['rate_mode'] ?? 'auto') === 'manual' && !$force) {
            return false;
        }
        $base = $settings['base_currency'] ?? 'USD';
        $supported = $settings['supported_currencies'] ?? ['USD','GBP','EUR','INR','SAR','AED'];
        // remove base from list to fetch
        $targets = array_filter($supported, function($c) use ($base) { return $c !== $base; });

        $rates = get_option('acsw_exchange_rates', []);
        $rates[$base] = 1;

        // Try open.er-api.com
        $fetched = false;

        // 1st API: open.er-api.com
        $url1 = "https://open.er-api.com/v6/latest/" . $base;
        $response = wp_remote_get($url1, ['timeout'=>15]);
        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);
            if (isset($data['rates']) && is_array($data['rates'])) {
                foreach ($targets as $code) {
                    if (isset($data['rates'][$code])) {
                        $rates[$code] = floatval($data['rates'][$code]);
                    }
                }
                $fetched = true;
            }
        }

        // If not all fetched, try frankfurter.app (supports many currencies)
        if (!$fetched || count(array_intersect_key(array_flip($targets), $rates)) < count($targets)) {
            // Frankfurter only supports base as EUR or USD etc, but limited pairs
            // We try to fetch EUR base and convert? Simpler: try for each target individually? But frankfurter allows base param
            $url2 = "https://api.frankfurter.app/latest?from=" . $base . "&to=" . implode(',', $targets);
            $response2 = wp_remote_get($url2, ['timeout'=>15]);
            if (!is_wp_error($response2) && wp_remote_retrieve_response_code($response2) === 200) {
                $body2 = wp_remote_retrieve_body($response2);
                $data2 = json_decode($body2, true);
                if (isset($data2['rates'])) {
                    foreach ($data2['rates'] as $code => $rate) {
                        $rates[$code] = floatval($rate);
                    }
                    $fetched = true;
                }
            }
        }

        // Fallback exchangerate.host (no key needed for some endpoints)
        if (!$fetched) {
            $url3 = "https://api.exchangerate.host/latest?base=" . $base . "&symbols=" . implode(',', $targets);
            $response3 = wp_remote_get($url3, ['timeout'=>15]);
            if (!is_wp_error($response3) && wp_remote_retrieve_response_code($response3) === 200) {
                $body3 = wp_remote_retrieve_body($response3);
                $data3 = json_decode($body3, true);
                if (isset($data3['rates'])) {
                    foreach ($data3['rates'] as $code => $rate) {
                        $rates[$code] = floatval($rate);
                    }
                    $fetched = true;
                }
            }
        }

        // Ensure all have values, keep old if not fetched
        foreach ($targets as $code) {
            if (!isset($rates[$code])) {
                // keep existing manual or default
                $existing = get_option('acsw_exchange_rates', []);
                if (isset($existing[$code])) $rates[$code] = $existing[$code];
            }
        }

        if ($fetched) {
            update_option('acsw_exchange_rates', $rates);
            update_option('acsw_rates_last_updated', current_time('mysql') . ' (' . $base . ' base)');
            return true;
        }
        return false;
    }

    public function get_country_code($currency_code) {
        $map = [
            'USD' => 'us',
            'GBP' => 'gb',
            'EUR' => 'eu',
            'INR' => 'in',
            'SAR' => 'sa',
            'AED' => 'ae',
            'BDT' => 'bd',
            'CAD' => 'ca',
            'AUD' => 'au',
            'JPY' => 'jp',
            'CNY' => 'cn',
            'CHF' => 'ch',
            'TRY' => 'tr',
            'MYR' => 'my',
            'SGD' => 'sg',
            'PKR' => 'pk',
            'KWD' => 'kw',
            'QAR' => 'qa',
            'OMR' => 'om',
            'BHD' => 'bh',
            'EGP' => 'eg',
        ];
        $code = strtoupper($currency_code);
        return $map[$code] ?? strtolower(substr($code, 0, 2));
    }

    public function get_flag_url($currency_code) {
        $code = strtolower($currency_code);
        $local_path = ACSW_PATH . 'assets/images/flags/' . $code . '.svg';
        if (file_exists($local_path)) {
            return ACSW_URL . 'assets/images/flags/' . $code . '.svg';
        }
        $country = $this->get_country_code($currency_code);
        return 'https://flagcdn.com/w40/' . $country . '.png';
    }

    public function get_flag_html($currency_code) {
        $url = $this->get_flag_url($currency_code);
        return sprintf(
            '<img src="%s" alt="%s Flag" class="acsw-flag-img" width="24" height="16" loading="lazy" />',
            esc_url($url),
            esc_attr($currency_code)
        );
    }

    public function get_all_currencies() {
        $currencies = [
            'USD' => ['name' => 'US Dollar', 'symbol' => '$'],
            'GBP' => ['name' => 'British Pound', 'symbol' => '£'],
            'EUR' => ['name' => 'Euro', 'symbol' => '€'],
            'INR' => ['name' => 'Indian Rupee', 'symbol' => '₹'],
            'SAR' => ['name' => 'Saudi Riyal', 'symbol' => '﷼'],
            'AED' => ['name' => 'UAE Dirham', 'symbol' => 'AED'],
            'BDT' => ['name' => 'Bangladeshi Taka', 'symbol' => '৳'],
            'CAD' => ['name' => 'Canadian Dollar', 'symbol' => 'CA$'],
            'AUD' => ['name' => 'Australian Dollar', 'symbol' => 'AU$'],
            'JPY' => ['name' => 'Japanese Yen', 'symbol' => '¥'],
        ];

        $result = [];
        foreach ($currencies as $code => $data) {
            $result[$code] = [
                'name' => $data['name'],
                'symbol' => $data['symbol'],
                'flag' => $this->get_flag_html($code),
                'flag_url' => $this->get_flag_url($code),
            ];
        }
        return $result;
    }

    public function get_currency_info($code) {
        $all = $this->get_all_currencies();
        if (isset($all[$code])) {
            return $all[$code];
        }
        return [
            'name' => $code,
            'symbol' => $code,
            'flag' => $this->get_flag_html($code),
            'flag_url' => $this->get_flag_url($code),
        ];
    }
}

