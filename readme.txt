=== Auto Currency Switcher for WooCommerce ===
Contributors: arena
Tags: woocommerce, currency, multi-currency, converter, geoip
Requires at least: 5.8
Tested up to: 6.5
Stable tag: 1.4.1

Auto detects user country and shows price in GBP, USD, EUR, INR, SAR, AED. Floating switcher popup. Base price in USD.

== Description ==

Features:
- Base currency USD (you upload products in USD)
- Auto conversion to GBP, USD, EUR (Euro), INR, SAR, AED
- GeoIP auto detection (WooCommerce geolocation + ipapi.co JS fallback)
- Floating button on right middle, click to open popup
- Popup currency switcher, change updates all products
- Free API auto rates (open.er-api.com + frankfurter.app + exchangerate.host)
- Manual rate override option
- Shortcode [acsw_switcher]
- No API key needed

How to use:
1. Install plugin
2. Go to WooCommerce -> Currency Switcher
3. Select supported currencies, set base = USD
4. Choose auto or manual rate mode
5. If auto, click Fetch Now
6. Products always upload in USD price, frontend auto converts.

== Installation ==
1. Upload folder to /wp-content/plugins/
2. Activate
3. Configure at WooCommerce -> Currency Switcher

== Changelog ==
1.4.1 - Fixed WooCommerce PHP filter chain double-conversion + Hostinger cache-bypass reload handler.
1.4.0 - Hostinger & server caching Anti-Double-Conversion Fix with data-acsw-raw-price tracking.
1.3.1 - Real-time Anti-Cache JS conversion engine optimization and instant price switching.
1.3.0 - Added Real-time Anti-Cache JS conversion engine + LiteSpeed/Nginx cache vary headers for instant 0ms price switching.
1.2.1 - Mobile responsive popup centering and layout fix.
1.2.0 - SVG flag icons support for cross-platform compatibility + glassmorphic popup entrance & exit animations.
1.1.0 - Floating position fixes and color customizations.
1.0.0 - Initial release
