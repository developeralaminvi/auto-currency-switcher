<?php
if (!defined('ABSPATH')) exit;

class ACSW_Settings {
    private static $instance = null;
    public static function instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct() {
        add_action('admin_menu', [$this, 'add_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_post_acsw_save_settings', [$this, 'save_settings']);
        add_action('admin_post_acsw_fetch_rates', [$this, 'manual_fetch']);
        add_action('admin_enqueue_scripts', [$this, 'admin_assets']);
    }

    public function admin_assets($hook) {
        if (strpos($hook, 'acsw-settings') !== false) {
            wp_enqueue_style('wp-color-picker');
            wp_enqueue_script('wp-color-picker');
            wp_enqueue_style('acsw-admin', ACSW_URL . 'assets/css/admin.css', [], ACSW_VERSION);
            wp_enqueue_script('acsw-admin', ACSW_URL . 'assets/js/admin.js', ['jquery','wp-color-picker'], ACSW_VERSION, true);
        }
    }

    public function add_menu() {
        add_submenu_page(
            'woocommerce',
            __('Currency Switcher', 'auto-currency-switcher'),
            __('Currency Switcher', 'auto-currency-switcher'),
            'manage_woocommerce',
            'acsw-settings',
            [$this, 'render_page']
        );
    }

    public function register_settings() {}

    public function get_default_settings() {
        return [
            'enabled' => 'yes',
            'base_currency' => 'USD',
            'supported_currencies' => ['USD','GBP','EUR','INR','SAR','AED'],
            'rate_mode' => 'auto',
            'auto_update_interval' => 'daily',
            'enable_geolocation' => 'yes',
            // Colors
            'floating_position' => 'right-middle', // right-middle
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
    }

    public function get_settings() {
        $defaults = $this->get_default_settings();
        $saved = get_option('acsw_settings', []);
        return wp_parse_args($saved, $defaults);
    }

    public function save_settings() {
        if (!current_user_can('manage_woocommerce')) wp_die('No access');
        check_admin_referer('acsw_save_settings');

        $existing = get_option('acsw_settings', []);
        $defaults = $this->get_default_settings();

        $enabled = isset($_POST['enabled']) ? 'yes' : 'no';
        $base = sanitize_text_field($_POST['base_currency'] ?? 'USD');
        $supported = isset($_POST['supported_currencies']) ? array_map('sanitize_text_field', $_POST['supported_currencies']) : [];
        if (empty($supported)) $supported = ['USD'];
        if (!in_array($base, $supported)) $supported[] = $base;

        $rate_mode = sanitize_text_field($_POST['rate_mode'] ?? 'auto');
        $interval = sanitize_text_field($_POST['auto_update_interval'] ?? 'daily');
        $enable_geo = isset($_POST['enable_geolocation']) ? 'yes' : 'no';
        $floating_position = sanitize_text_field($_POST['floating_position'] ?? 'right-middle');

        // Colors
        $colors_keys = ['floating_btn_bg','floating_btn_text','floating_btn_hover_bg','floating_btn_hover_text','popup_bg','popup_header_bg','popup_text','currency_item_hover_bg','currency_item_hover_text','active_currency_bg','active_currency_text'];
        $colors = [];
        foreach ($colors_keys as $key) {
            $colors[$key] = isset($_POST[$key]) ? sanitize_text_field($_POST[$key]) : ($defaults[$key] ?? '');
        }
        $popup_radius = isset($_POST['popup_border_radius']) ? intval($_POST['popup_border_radius']) : 16;
        $overlay_bg = isset($_POST['overlay_bg']) ? sanitize_text_field($_POST['overlay_bg']) : $defaults['overlay_bg'];
        $enable_shadow = isset($_POST['enable_shadow']) ? 'yes' : 'no';

        $settings = [
            'enabled' => $enabled,
            'base_currency' => $base,
            'supported_currencies' => $supported,
            'rate_mode' => $rate_mode,
            'auto_update_interval' => $interval,
            'enable_geolocation' => $enable_geo,
            'floating_position' => $floating_position,
            'popup_border_radius' => $popup_radius,
            'overlay_bg' => $overlay_bg,
            'enable_shadow' => $enable_shadow,
        ];
        $settings = array_merge($settings, $colors);
        update_option('acsw_settings', $settings);

        // Save manual rates
        $manual_rates = get_option('acsw_manual_rates', []);
        if (isset($_POST['manual_rates']) && is_array($_POST['manual_rates'])) {
            foreach ($_POST['manual_rates'] as $code => $rate) {
                $code = sanitize_text_field($code);
                $rate = floatval($rate);
                if ($rate > 0) {
                    $manual_rates[$code] = $rate;
                }
            }
            $manual_rates[$base] = 1;
            update_option('acsw_manual_rates', $manual_rates);
            if ($rate_mode === 'manual') {
                update_option('acsw_exchange_rates', $manual_rates);
            }
        }

        wp_clear_scheduled_hook('acsw_daily_rate_update');
        if ($rate_mode === 'auto') {
            wp_schedule_event(time(), $interval, 'acsw_daily_rate_update');
        }

        wp_redirect(admin_url('admin.php?page=acsw-settings&saved=1'));
        exit;
    }

    public function manual_fetch() {
        if (!current_user_can('manage_woocommerce')) wp_die('No access');
        check_admin_referer('acsw_fetch_rates');
        if (class_exists('ACSW_Currency')) {
            $result = ACSW_Currency::instance()->fetch_and_save_rates(true);
            $msg = $result ? 'fetched' : 'failed';
            wp_redirect(admin_url('admin.php?page=acsw-settings&' . $msg . '=1'));
            exit;
        }
    }

    public function render_page() {
        $settings = $this->get_settings();
        $rates = get_option('acsw_exchange_rates', []);
        $manual_rates = get_option('acsw_manual_rates', $rates);
        $currencies_info = $this->get_all_currencies();
        $last_updated = get_option('acsw_rates_last_updated', '');
        ?>
        <div class="wrap acsw-admin-wrap">
            <h1 style="display:flex; align-items:center; gap:12px;">
                <span style="background:#111; color:#fff; width:36px; height:36px; display:inline-flex; align-items:center; justify-content:center; border-radius:8px;">$</span>
                Auto Currency Switcher for WooCommerce
                <small style="font-size:13px; font-weight:normal; background:#e7f7ff; padding:4px 10px; border-radius:20px;">v<?php echo ACSW_VERSION; ?> by <a href="https://devalamin.me/" target="_blank">Al Amin</a></small>
            </h1>
            <?php if (isset($_GET['saved'])): ?><div class="notice notice-success"><p><strong>Settings saved successfully!</strong></p></div><?php endif; ?>
            <?php if (isset($_GET['fetched'])): ?><div class="notice notice-success"><p><strong>Rates fetched successfully from free API!</strong></p></div><?php endif; ?>
            <?php if (isset($_GET['failed'])): ?><div class="notice notice-error"><p><strong>Failed to fetch rates.</strong> API may be temporarily down. Please try manual rates or try again later.</p></div><?php endif; ?>

            <div class="acsw-layout">
                <div class="acsw-main-panel">
                    <form method="post" action="<?php echo admin_url('admin-post.php'); ?>" id="acsw-settings-form">
                        <input type="hidden" name="action" value="acsw_save_settings">
                        <?php wp_nonce_field('acsw_save_settings'); ?>

                        <div class="acsw-card">
                            <h2><span class="dashicons dashicons-admin-settings"></span> General Settings</h2>
                            <table class="form-table">
                                <tr>
                                    <th>Enable Plugin</th>
                                    <td><label><input type="checkbox" name="enabled" value="yes" <?php checked($settings['enabled'], 'yes'); ?>> Enable auto currency switcher</label></td>
                                </tr>
                                <tr>
                                    <th>Base Currency<br><small>Product Upload Currency</small></th>
                                    <td>
                                        <select name="base_currency" style="min-width:200px;">
                                            <?php foreach ($currencies_info as $code => $info): ?>
                                                <option value="<?php echo esc_attr($code); ?>" <?php selected($settings['base_currency'], $code); ?>><?php echo esc_html($code . ' - ' . $info['name'] . ' (' . $info['symbol'] . ')'); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <p class="description">This is the currency you use to upload products. Recommended: <strong>USD</strong>. Prices will be converted from this currency.</p>
                                    </td>
                                </tr>
                                <tr>
                                    <th>Supported Currencies</th>
                                    <td>
                                        <div class="acsw-currency-grid">
                                        <?php foreach ($currencies_info as $code => $info): ?>
                                            <label class="acsw-checkbox-card <?php echo in_array($code, $settings['supported_currencies']) ? 'checked' : ''; ?>">
                                                <input type="checkbox" name="supported_currencies[]" value="<?php echo esc_attr($code); ?>" <?php checked(in_array($code, $settings['supported_currencies'])); ?>> 
                                                <span class="flag"><?php echo $info['flag']; ?></span>
                                                <span class="code"><?php echo esc_html($code); ?></span>
                                                <span class="sym"><?php echo esc_html($info['symbol']); ?></span>
                                                <span class="name"><?php echo esc_html($info['name']); ?></span>
                                            </label>
                                        <?php endforeach; ?>
                                        </div>
                                        <p class="description">Select currencies that customers can switch to. Base currency will be auto-included.</p>
                                    </td>
                                </tr>
                                <tr>
                                    <th>GeoIP Auto Detection</th>
                                    <td>
                                        <label><input type="checkbox" name="enable_geolocation" value="yes" <?php checked($settings['enable_geolocation'], 'yes'); ?>> Enable automatic currency detection by country</label>
                                        <p class="description">Uses WooCommerce Geolocation (MaxMind) + JS fallback via ipapi.co. Mapping: US→USD, GB→GBP, EU→EUR, IN→INR, SA→SAR, AE→AED</p>
                                    </td>
                                </tr>
                                <tr>
                                    <th>Exchange Rate Mode</th>
                                    <td>
                                        <label style="display:block; margin-bottom:8px;"><input type="radio" name="rate_mode" value="auto" <?php checked($settings['rate_mode'], 'auto'); ?>> <strong>Automatic (Free API)</strong> - Auto fetch from free APIs (No API key needed)</label>
                                        <label style="display:block;"><input type="radio" name="rate_mode" value="manual" <?php checked($settings['rate_mode'], 'manual'); ?>> <strong>Manual</strong> - Set your own custom rates below</label>
                                        <p class="description">Auto mode uses: <code>open.er-api.com + api.frankfurter.app + exchangerate.host</code>. All free, no key required.</p>
                                    </td>
                                </tr>
                                <tr>
                                    <th>Auto Update Interval</th>
                                    <td>
                                        <select name="auto_update_interval">
                                            <option value="hourly" <?php selected($settings['auto_update_interval'], 'hourly'); ?>>Hourly</option>
                                            <option value="twicedaily" <?php selected($settings['auto_update_interval'], 'twicedaily'); ?>>Twice Daily</option>
                                            <option value="daily" <?php selected($settings['auto_update_interval'], 'daily'); ?>>Daily (Recommended)</option>
                                        </select>
                                    </td>
                                </tr>
                            </table>
                        </div>

                        <div class="acsw-card">
                            <h2><span class="dashicons dashicons-art"></span> Design & Color Customization</h2>
                            <p class="description" style="margin-bottom:20px;">Customize colors to match your theme. Changes will apply to both desktop and mobile (same position: right-middle).</p>
                            
                            <h3 style="margin-top:0;">Floating Button (Right Side Icon)</h3>
                            <table class="form-table acsw-color-table">
                                <tr>
                                    <th>Floating Position</th>
                                    <td>
                                        <select name="floating_position">
                                            <option value="right-middle" <?php selected($settings['floating_position'], 'right-middle'); ?>>Right Middle (Default) - Same on Desktop & Mobile</option>
                                        </select>
                                        <p class="description">Currently fixed to right-middle as requested. Same position on PC and mobile.</p>
                                    </td>
                                </tr>
                                <tr>
                                    <th>Button Background</th>
                                    <td><input type="text" name="floating_btn_bg" value="<?php echo esc_attr($settings['floating_btn_bg']); ?>" class="acsw-color-field" data-default-color="#1a1a1a"></td>
                                </tr>
                                <tr>
                                    <th>Button Text Color</th>
                                    <td><input type="text" name="floating_btn_text" value="<?php echo esc_attr($settings['floating_btn_text']); ?>" class="acsw-color-field" data-default-color="#ffffff"></td>
                                </tr>
                                <tr>
                                    <th>Button Hover Background</th>
                                    <td><input type="text" name="floating_btn_hover_bg" value="<?php echo esc_attr($settings['floating_btn_hover_bg']); ?>" class="acsw-color-field" data-default-color="#000000"></td>
                                </tr>
                                <tr>
                                    <th>Button Hover Text</th>
                                    <td><input type="text" name="floating_btn_hover_text" value="<?php echo esc_attr($settings['floating_btn_hover_text']); ?>" class="acsw-color-field" data-default-color="#ffffff"></td>
                                </tr>
                                <tr>
                                    <th>Enable Shadow</th>
                                    <td><label><input type="checkbox" name="enable_shadow" value="yes" <?php checked($settings['enable_shadow'], 'yes'); ?>> Enable button & popup shadow</label></td>
                                </tr>
                            </table>

                            <h3>Popup Modal</h3>
                            <table class="form-table acsw-color-table">
                                <tr>
                                    <th>Popup Background</th>
                                    <td><input type="text" name="popup_bg" value="<?php echo esc_attr($settings['popup_bg']); ?>" class="acsw-color-field" data-default-color="#ffffff"></td>
                                </tr>
                                <tr>
                                    <th>Popup Header Background</th>
                                    <td><input type="text" name="popup_header_bg" value="<?php echo esc_attr($settings['popup_header_bg']); ?>" class="acsw-color-field" data-default-color="#f8f9fa"></td>
                                </tr>
                                <tr>
                                    <th>Popup Text Color</th>
                                    <td><input type="text" name="popup_text" value="<?php echo esc_attr($settings['popup_text']); ?>" class="acsw-color-field" data-default-color="#111111"></td>
                                </tr>
                                <tr>
                                    <th>Border Radius (px)</th>
                                    <td><input type="number" name="popup_border_radius" value="<?php echo esc_attr($settings['popup_border_radius']); ?>" min="0" max="30" style="width:80px;"> px <span class="description">Popup corner roundness</span></td>
                                </tr>
                                <tr>
                                    <th>Overlay Background</th>
                                    <td><input type="text" name="overlay_bg" value="<?php echo esc_attr($settings['overlay_bg']); ?>" style="width:200px;" placeholder="rgba(0,0,0,0.2)"><p class="description">Use rgba or hex, e.g., rgba(0,0,0,0.2)</p></td>
                                </tr>
                            </table>

                            <h3>Currency List Items</h3>
                            <table class="form-table acsw-color-table">
                                <tr>
                                    <th>Item Hover Background</th>
                                    <td><input type="text" name="currency_item_hover_bg" value="<?php echo esc_attr($settings['currency_item_hover_bg']); ?>" class="acsw-color-field" data-default-color="#f1f3f5"></td>
                                </tr>
                                <tr>
                                    <th>Item Hover Text</th>
                                    <td><input type="text" name="currency_item_hover_text" value="<?php echo esc_attr($settings['currency_item_hover_text']); ?>" class="acsw-color-field" data-default-color="#111111"></td>
                                </tr>
                                <tr>
                                    <th>Active Currency Background</th>
                                    <td><input type="text" name="active_currency_bg" value="<?php echo esc_attr($settings['active_currency_bg']); ?>" class="acsw-color-field" data-default-color="#111111"></td>
                                </tr>
                                <tr>
                                    <th>Active Currency Text</th>
                                    <td><input type="text" name="active_currency_text" value="<?php echo esc_attr($settings['active_currency_text']); ?>" class="acsw-color-field" data-default-color="#ffffff"></td>
                                </tr>
                            </table>
                            <div style="margin-top:20px; padding:12px; background:#f0f6ff; border-radius:8px;">
                                <strong>Live Preview Hint:</strong> Save and check frontend. Floating button is at <code>right:0, top:50%, transform:translateY(-50%)</code> on both PC and mobile (same position).
                            </div>
                        </div>

                        <div class="acsw-card">
                            <h2><span class="dashicons dashicons-money-alt"></span> Exchange Rates (Base: <?php echo esc_html($settings['base_currency']); ?> = 1)</h2>
                            <p class="description">For Manual Mode, set rate here. Example: 1 USD = 0.79 GBP. Formula: <code>converted_price = base_price * rate</code></p>
                            <table class="widefat acsw-rates-table" style="max-width:700px;">
                                <thead><tr><th>Currency</th><th>Manual Rate Input</th><th>Current Live Rate</th></tr></thead>
                                <tbody>
                                    <?php foreach ($settings['supported_currencies'] as $code): 
                                        $current = $rates[$code] ?? 1;
                                        $manual = $manual_rates[$code] ?? $current;
                                    ?>
                                    <tr>
                                        <td><strong><?php echo esc_html($code); ?></strong> <span style="opacity:0.7">(<?php echo esc_html($currencies_info[$code]['symbol'] ?? $code); ?> - <?php echo esc_html($currencies_info[$code]['name']); ?>)</span></td>
                                        <td><input type="number" step="0.0001" min="0" name="manual_rates[<?php echo esc_attr($code); ?>]" value="<?php echo esc_attr($manual); ?>" style="width:120px;" <?php echo $code === $settings['base_currency'] ? 'readonly' : ''; ?>></td>
                                        <td><code><?php echo esc_html($current); ?></code></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php if ($last_updated): ?>
                                <p style="margin-top:10px;"><em>Last auto update: <?php echo esc_html($last_updated); ?></em></p>
                            <?php endif; ?>
                        </div>

                        <p style="margin-top:20px;">
                            <button type="submit" class="button button-primary button-large" style="padding:8px 30px; font-size:15px;">💾 Save All Settings</button>
                        </p>
                    </form>

                    <div class="acsw-card" style="margin-top:20px;">
                        <form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
                            <input type="hidden" name="action" value="acsw_fetch_rates">
                            <?php wp_nonce_field('acsw_fetch_rates'); ?>
                            <button type="submit" class="button button-secondary">🔄 Fetch Rates Now (Free API)</button>
                            <span class="description" style="margin-left:10px;">APIs: open.er-api.com + frankfurter.app (no key needed)</span>
                        </form>
                    </div>
                </div>

                <div class="acsw-sidebar">
                    <div class="acsw-card acsw-info-card">
                        <h3>How It Works?</h3>
                        <ol>
                            <li>Upload all products in <strong><?php echo esc_html($settings['base_currency']); ?></strong> price.</li>
                            <li>When customer visits, system detects country and auto shows currency:<br><code>US→USD, GB→GBP, EU→EUR, IN→INR, SA→SAR, AE→AED</code></li>
                            <li>Price converts automatically: <code>price * rate</code></li>
                            <li>Floating button on <strong>right-middle</strong> (same on PC & mobile). Click to open popup.</li>
                            <li>Customer can change currency anytime, cookie saved for 1 year, all prices update.</li>
                        </ol>
                    </div>
                    <div class="acsw-card">
                        <h3>Author</h3>
                        <p><strong>Developed by <a href="https://devalamin.me/" target="_blank">Al Amin</a></strong></p>
                        <p>Website: <a href="https://devalamin.me/" target="_blank">https://devalamin.me/</a></p>
                        <p>Need customization? Contact me.</p>
                    </div>
                    <div class="acsw-card">
                        <h3>Shortcode</h3>
                        <p>Use anywhere:</p>
                        <code>[acsw_switcher]</code>
                        <p class="description">Shows inline dropdown switcher.</p>
                    </div>
                    <div class="acsw-card">
                        <h3>Testing</h3>
                        <p>Add <code>?currency=GBP</code> to URL to test:</p>
                        <ul style="list-style:disc; margin-left:20px;">
                            <li><code>yoursite.com/?currency=USD</code></li>
                            <li><code>yoursite.com/?currency=GBP</code></li>
                            <li><code>yoursite.com/?currency=EUR</code></li>
                            <li><code>yoursite.com/?currency=INR</code></li>
                        </ul>
                    </div>
                    <div class="acsw-card">
                        <h3>Supported Currencies</h3>
                        <ul>
                            <?php foreach ($currencies_info as $code => $info): ?>
                                <li style="display:flex; align-items:center; gap:6px;"><span class="flag"><?php echo $info['flag']; ?></span> <?php echo esc_html($code . ' - ' . $info['name'] . ' (' . $info['symbol'] . ')'); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
        <style>
        .acsw-layout{display:flex; gap:20px; align-items:flex-start; flex-wrap:wrap;}
        .acsw-main-panel{flex:2; min-width:600px;}
        .acsw-sidebar{flex:1; min-width:280px; max-width:360px;}
        .acsw-card{background:#fff; padding:20px 24px; border:1px solid #ccd0d4; border-radius:10px; margin-bottom:20px; box-shadow:0 1px 2px rgba(0,0,0,0.05);}
        .acsw-card h2{margin:0 0 16px 0; padding-bottom:12px; border-bottom:1px solid #eee; display:flex; align-items:center; gap:8px; font-size:16px;}
        .acsw-card h3{margin:20px 0 10px 0; font-size:14px; text-transform:uppercase; letter-spacing:0.5px; color:#444;}
        .acsw-admin-wrap .form-table th{width:220px; font-weight:500;}
        .acsw-currency-grid{display:flex; flex-wrap:wrap; gap:10px;}
        .acsw-checkbox-card{display:inline-flex; align-items:center; gap:6px; padding:8px 12px; border:1px solid #ddd; border-radius:6px; cursor:pointer; background:#f9f9f9; transition:0.2s; min-width:180px;}
        .acsw-checkbox-card.checked{background:#e7f5ff; border-color:#339af0;}
        .acsw-checkbox-card .flag{display:inline-flex; align-items:center;}
        .acsw-checkbox-card .code{font-weight:700;}
        .acsw-checkbox-card .sym{opacity:0.7;}
        .acsw-rates-table th{font-weight:600;}
        .acsw-info-card ol{margin-left:18px;}
        .acsw-info-card li{margin-bottom:8px;}
        .acsw-color-table th{width:200px;}
        </style>
        <script>
        jQuery(function($){
            $('.acsw-currency-grid input[type=checkbox]').on('change', function(){
                var card = $(this).closest('.acsw-checkbox-card');
                if($(this).is(':checked')) card.addClass('checked'); else card.removeClass('checked');
            });
        });
        </script>
        <?php
    }

    public function get_all_currencies() {
        if (class_exists('ACSW_Currency')) {
            return ACSW_Currency::instance()->get_all_currencies();
        }
        return [
            'USD' => ['name'=>'US Dollar','symbol'=>'$','flag'=>''],
            'GBP' => ['name'=>'British Pound','symbol'=>'£','flag'=>''],
            'EUR' => ['name'=>'Euro','symbol'=>'€','flag'=>''],
            'INR' => ['name'=>'Indian Rupee','symbol'=>'₹','flag'=>''],
            'SAR' => ['name'=>'Saudi Riyal','symbol'=>'﷼','flag'=>''],
            'AED' => ['name'=>'UAE Dirham','symbol'=>'AED','flag'=>''],
        ];
    }

}
