# Auto Currency Switcher - Installation Guide (Bangla)

## Features Ja Tumi Chailechile:

✅ **Supported Currencies:** GBP (£), USD ($), Euro (€), INR (₹), SAR (﷼), AED (AED)
✅ **Auto Country Detect:** Customer je country theke site load korbe, sei country er currency auto show korbe
  - US => USD
  - UK => GBP
  - Germany/France/EU => Euro
  - India => INR
  - Saudi => SAR
  - UAE => AED
✅ **Base Price Dollar e:** Tumi product upload korba USD te, automatic convert hoye onno currency te show korbe
✅ **Floating Icon:** Front page dan side majhkhane ekta icon thakbe, click korle popup hobe
✅ **Popup Switcher:** Popup theke currency change korle sob product er price change hoye jabe + cookie save hobe
✅ **Settings:** 
  - Auto Mode: Free API diye auto convert (kono API key lage na) - open.er-api.com + frankfurter.app
  - Manual Mode: Admin chaile manually rate add korte parbe, jemon 1 USD = 0.79 GBP

## Installation:

1.  `auto-currency-switcher.zip` download koro
2.  WordPress Dashboard > Plugins > Add New > Upload Plugin > zip select > Install > Activate
3.  WooCommerce active thakte hobe (must)
4.  Tarpor jao: **WooCommerce > Currency Switcher**

## Settings:

1. **Enable Plugin:** Yes
2. **Base Currency:** USD select koro (tumi product dollar e upload korba)
3. **Supported Currencies:** Sob gula tick daw - USD, GBP, EUR, INR, SAR, AED
4. **GeoIP Auto Detect:** Enable rakho
5. **Exchange Rate Mode:**
   - **Automatic (Free API):** Daily auto update hobe, kono key lage na
   - **Manual:** Niche table e rate bosao - Example: 1 USD = 83.5 INR, 1 USD = 3.75 SAR etc.
6. **Fetch Rates Now** button e click koro prothom bar
7. **Save Settings**

## Kivabe Kaj Kore:

- Product price filter kora hoise: `woocommerce_product_get_price`, `woocommerce_product_get_regular_price` etc.
- Formula: `Converted Price = Original USD Price * Exchange Rate`
- Currency symbol auto change hobe WooCommerce er `woocommerce_currency` filter diye
- Cookie name: `acsw_currency` - 1 bochor thakbe
- First visit e jodi cookie na thake, tahole WooCommerce er `WC_Geolocation` diye country detect korbe, na parle frontend JS diye `ipapi.co/json/` theke detect korbe
- User manually change korle cookie override hobe, reload hobe, sob product new currency te dekhabe

## Shortcode:

Jodi header/footer e onno kothao switcher dekhate chao:
```
[acsw_switcher]
```

## Testing:

URL e `?currency=GBP` add kore test korte parba, jemon: `yoursite.com/shop/?currency=INR`

## File Structure:

- `auto-currency-switcher.php` - Main plugin
- `includes/class-acsw-settings.php` - Admin settings page
- `includes/class-acsw-currency.php` - Conversion logic + free API fetch
- `includes/class-acsw-geolocation.php` - Country to Currency mapping
- `includes/class-acsw-frontend.php` - Floating button + popup render
- `assets/css/frontend.css` - Design
- `assets/js/frontend.js` - Popup + cookie + GeoIP JS fallback

## Free API Details (No Key Needed):

Plugin 3 ta free API try kore por por:
1. https://open.er-api.com/v6/latest/USD
2. https://api.frankfurter.app/latest?from=USD&to=GBP,EUR,INR...
3. https://api.exchangerate.host/latest?base=USD

Jodi ekta fail kore arekta try korbe.

## Future Add Korte Paro (jodi chao):

- Cart/Checkout e currency change lock kora
- Flag icon add
- Price rounding option
- BDT add korar option (filter diye easy)

Kono somossa hole bolo, ami update kore dibo!
