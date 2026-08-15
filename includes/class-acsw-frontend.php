<?php
if (!defined('ABSPATH')) exit;

class ACSW_Frontend {
    private static $instance = null;
    public static function instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct() {
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('wp_head', [$this, 'output_custom_colors'], 99);
        add_action('wp_footer', [$this, 'render_switcher']);
        add_shortcode('acsw_switcher', [$this, 'shortcode_switcher']);
    }

    public function enqueue_assets() {
        $settings = get_option('acsw_settings', []);
        if (($settings['enabled'] ?? 'yes') !== 'yes') return;
        if (is_admin()) return;

        wp_enqueue_style('acsw-frontend', ACSW_URL . 'assets/css/frontend.css', [], ACSW_VERSION);
        wp_enqueue_script('acsw-frontend', ACSW_URL . 'assets/js/frontend.js', ['jquery'], ACSW_VERSION, true);

        $supported = $settings['supported_currencies'] ?? ['USD','GBP','EUR','INR','SAR','AED'];
        $rates = get_option('acsw_exchange_rates', []);
        $current = '';
        $symbols = [
            'USD' => '$',
            'GBP' => '£',
            'EUR' => '€',
            'INR' => '₹',
            'SAR' => '﷼',
            'AED' => 'AED',
            'BDT' => '৳',
            'CAD' => 'CA$',
            'AUD' => 'AU$',
            'JPY' => '¥',
        ];

        $flag_urls = [];
        if (class_exists('ACSW_Currency')) {
            $currency_inst = ACSW_Currency::instance();
            $current = $currency_inst->get_current_currency();
            foreach ($supported as $code) {
                $flag_urls[$code] = $currency_inst->get_flag_url($code);
            }
        }

        wp_localize_script('acsw-frontend', 'acsw_params', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'current_currency' => $current,
            'rendered_currency' => $current,
            'supported' => $supported,
            'rates' => $rates,
            'symbols' => $symbols,
            'flag_urls' => $flag_urls,
            'base_currency' => $settings['base_currency'] ?? 'USD',
            'enable_geo' => $settings['enable_geolocation'] ?? 'yes',
            'country_map' => ACSW_Geolocation::get_js_map(),
            'decimals' => function_exists('wc_get_price_decimals') ? wc_get_price_decimals() : 2,
            'decimal_sep' => function_exists('wc_get_price_decimal_separator') ? wc_get_price_decimal_separator() : '.',
            'thousand_sep' => function_exists('wc_get_price_thousand_separator') ? wc_get_price_thousand_separator() : ',',
            'currency_pos' => get_option('woocommerce_currency_pos', 'left'),
            'i18n' => [
                'select_currency' => __('Select Currency', 'auto-currency-switcher'),
                'auto_detected' => __('Auto detected based on your location', 'auto-currency-switcher'),
            ]
        ]);
    }

    public function output_custom_colors() {
        $settings = get_option('acsw_settings', []);
        if (($settings['enabled'] ?? 'yes') !== 'yes') return;
        
        $defaults = [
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
        $s = wp_parse_args($settings, $defaults);

        $shadow = ($s['enable_shadow'] === 'yes') ? '-2px 2px 12px rgba(0,0,0,0.2)' : 'none';
        $shadow_hover = ($s['enable_shadow'] === 'yes') ? '-4px 4px 18px rgba(0,0,0,0.3)' : 'none';
        $popup_shadow = ($s['enable_shadow'] === 'yes') ? '0 20px 60px rgba(0,0,0,0.25)' : '0 2px 10px rgba(0,0,0,0.1)';

        echo "<style id='acsw-custom-colors'>\n";
        echo ".acsw-float-btn{background:".esc_attr($s['floating_btn_bg'])." !important; color:".esc_attr($s['floating_btn_text'])." !important; box-shadow:{$shadow} !important;}\n";
        echo ".acsw-float-btn:hover{background:".esc_attr($s['floating_btn_hover_bg'])." !important; color:".esc_attr($s['floating_btn_hover_text'])." !important; box-shadow:{$shadow_hover} !important;}\n";
        echo ".acsw-popup{background:".esc_attr($s['popup_bg'])." !important; border-radius:".intval($s['popup_border_radius'])."px !important; box-shadow:{$popup_shadow} !important; color:".esc_attr($s['popup_text'])." !important;}\n";
        echo ".acsw-popup-header{background:".esc_attr($s['popup_header_bg'])." !important;}\n";
        echo ".acsw-popup-header h3{color:".esc_attr($s['popup_text'])." !important;}\n";
        echo ".acsw-currency-item:hover{background:".esc_attr($s['currency_item_hover_bg'])." !important; color:".esc_attr($s['currency_item_hover_text'])." !important;}\n";
        echo ".acsw-currency-item.active{background:".esc_attr($s['active_currency_bg'])." !important; color:".esc_attr($s['active_currency_text'])." !important; border-color:".esc_attr($s['active_currency_bg'])." !important;}\n";
        echo ".acsw-overlay{background:".esc_attr($s['overlay_bg'])." !important;}\n";
        echo "</style>\n";
    }

    public function render_switcher() {
        $settings = get_option('acsw_settings', []);
        if (($settings['enabled'] ?? 'yes') !== 'yes') return;
        if (is_admin()) return;

        $supported = $settings['supported_currencies'] ?? ['USD','GBP','EUR','INR','SAR','AED'];
        $currency_inst = class_exists('ACSW_Currency') ? ACSW_Currency::instance() : null;
        $current = $currency_inst ? $currency_inst->get_current_currency() : 'USD';
        $current_info = $currency_inst ? $currency_inst->get_currency_info($current) : ['symbol' => '$', 'flag' => ''];

        ?>
        <div id="acsw-float-wrapper" class="acsw-float-wrapper">
            <button id="acsw-float-btn" class="acsw-float-btn" aria-label="Currency Switcher" title="Change Currency">
                <span class="acsw-btn-flag"><?php echo $current_info['flag']; ?></span>
                <span class="acsw-btn-code"><?php echo esc_html($current); ?></span>
            </button>
        </div>

        <div id="acsw-popup" class="acsw-popup">
            <div class="acsw-popup-header">
                <h3><?php _e('Select Currency', 'auto-currency-switcher'); ?></h3>
                <button class="acsw-close" id="acsw-close-btn">&times;</button>
            </div>
            <div class="acsw-popup-body">
                <p class="acsw-auto-note"><?php _e('Currency auto-detected by your country. You can change anytime.', 'auto-currency-switcher'); ?></p>
                <ul class="acsw-currency-list">
                    <?php foreach ($supported as $code):
                        $info = $currency_inst ? $currency_inst->get_currency_info($code) : ['name'=>$code, 'symbol'=>$code, 'flag'=>''];
                        $active = $code === $current ? 'active' : '';
                    ?>
                    <li class="acsw-currency-item <?php echo esc_attr($active); ?>" data-currency="<?php echo esc_attr($code); ?>">
                        <span class="acsw-flag"><?php echo $info['flag']; ?></span>
                        <span class="acsw-code"><?php echo esc_html($code); ?></span>
                        <span class="acsw-symbol"><?php echo esc_html($info['symbol']); ?></span>
                        <span class="acsw-name"><?php echo esc_html($info['name']); ?></span>
                        <?php if ($active): ?><span class="acsw-check">✓</span><?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <div class="acsw-popup-footer">
                <small>Prices in <?php echo esc_html($settings['base_currency'] ?? 'USD'); ?> are converted automatically</small>
            </div>
        </div>
        <div id="acsw-overlay" class="acsw-overlay"></div>
        <?php
    }

    public function shortcode_switcher($atts) {
        ob_start();
        $settings = get_option('acsw_settings', []);
        $supported = $settings['supported_currencies'] ?? ['USD','GBP','EUR','INR','SAR','AED'];
        $currency_inst = class_exists('ACSW_Currency') ? ACSW_Currency::instance() : null;
        $current = $currency_inst ? $currency_inst->get_current_currency() : 'USD';

        echo '<div class="acsw-inline-switcher">';
        echo '<select id="acsw-inline-select" class="acsw-inline-select">';
        foreach ($supported as $code) {
            $info = $currency_inst ? $currency_inst->get_currency_info($code) : ['name'=>$code,'symbol'=>$code,'flag'=>''];
            printf('<option value="%s" %s>%s (%s) - %s</option>', esc_attr($code), selected($code, $current, false), esc_html($code), esc_html($info['symbol']), esc_html($info['name']));
        }
        echo '</select>';
        echo '</div>';
        echo '<script>document.addEventListener("DOMContentLoaded", function(){ var sel=document.getElementById("acsw-inline-select"); if(sel){ sel.addEventListener("change", function(){ var cur=this.value; document.cookie="acsw_currency="+cur+"; path=/; max-age=31536000"; location.reload(); }); } });</script>';
        return ob_get_clean();
    }

}
