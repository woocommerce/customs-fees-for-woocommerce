=== Customs Fees for WooCommerce ===
Contributors: woocommerce
Tags: woocommerce, customs, import-fees, international-shipping, tariffs
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: woocommerce
WC requires at least: 11.2
WC tested up to: 11.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add customs and import fees at checkout from fee rules you set, matched by product origin, destination country, category and HS code.

== Description ==

**Customs Fees for WooCommerce** is a flexible fee rule engine for customs and import fees. You create rules by origin country, destination country, product category and HS code. The plugin adds the fees from matching rules to the cart and checkout, so customers see the landed cost before they pay.

You set the rates and keep them up to date. The plugin includes no duty, tariff or tax rates, and it does not know which rate applies to a product.

= Why You Need This? =

With the U.S. ending its de minimis exemption on August 29, 2025, and increasing global trade regulations, showing customs fees at checkout helps with:

* **Reducing cart abandonment** from surprise fees at delivery
* **Building customer trust** with transparent total costs
* **Improving conversion rates** for cross-border sales

= You Set the Rates =

The plugin applies only the rules you create. Import rates change often, so check each rate against official sources before you add or change a rule:

* USITC Harmonized Tariff Schedule: https://hts.usitc.gov/
* Office of the United States Trade Representative (USTR): https://ustr.gov/
* U.S. Customs and Border Protection (CBP), Basic Importing and Exporting: https://www.cbp.gov/trade/basic-import-export

For other destinations, check with that country's customs authority.

= Key Features =

* **Flexible Fee Rule Engine** - Create unlimited rules by origin, destination, category and HS code. You set the rate for each rule.
* **Percentage-Based Calculations** - Apply customs fees as percentage of product value.
* **Product Origin Management** - Set country of origin and HS codes per product.
* **Variable Product Support** - Full support for variable products with parent-level defaults and variation-level overrides.
* **Rule Templates from Extensions** - Other plugins can add rule templates through the `cfwc_preset_templates` filter. No rates are built in, because import rates change often.
* **Flexible Stacking Rules** - Control how multiple fees combine (add, override, or exclusive).
* **Detailed Breakdown** - Show customers exactly which fees apply and why.
* **Category & HS Code Matching** - Apply rules based on product categories or HS codes.
* **HPOS Compatible** - Full support for High-Performance Order Storage.
* **Debug Logging** - Comprehensive logging for troubleshooting.

= Supported Use Cases =

The rates below are examples, not current duty rates.

**Scenario 1: Mixed Origin Cart**
Customer orders 3 products:
- T-shirt from China → 12% duty applies
- Electronics from Japan → 5% duty applies  
- Local product → No duty
Plugin calculates each fee separately and shows total

**Scenario 2: Country-Specific Rules**
- Products from EU to US → 8% general duty
- Products from China to US → 25% tariff
- Products from Canada to US → 0%

**Scenario 3: Category-Based Rules**
- Electronics category → 5% duty
- Textiles category → 12% duty
- Books category → 3% duty

**Scenario 4: HS Code Rules**
- Products with HS Code 61* (Clothing) → 20% duty
- Products with HS Code 8471* (Computers) → 5% duty
- Products without HS codes → Fall back to origin country rules

= Quick Start =

1. Install and activate the plugin.
2. Go to Plugins and click Settings under Customs Fees for WooCommerce.
3. Click "Add New Rule". Enter a fee label, choose the origin and destination, choose Percentage or Flat, and enter the rate. Click "Save" on the rule, then "Save changes".
4. On each product, open Product data > Inventory and set "Country of Origin (Customs Fees)" to the country where the product is made.
5. Add a product to the cart and check that the fee shows in the cart and at checkout.

If taxes are enabled in WooCommerce, the same screen is at WooCommerce > Settings > Tax > Customs & Import Fees.

With taxes off, the screen shows a "Tax is disabled in WooCommerce!" notice. You can ignore it. Fees still work with taxes off.

= Compatibility =

* WordPress and WooCommerce: see the "Requires at least" and "WC requires at least" headers at the top of this file.
* PHP 7.4 or higher.
* Works with Classic and Block-based checkout.
* Compatible with major shipping plugins.
* Supports multi-currency stores.

== Installation ==

= Automatic Installation =

1. Go to Plugins → Add New in your WordPress admin.
2. Search for "Customs Fees for WooCommerce".
3. Click "Install Now" and then "Activate".
4. Go to Plugins and click Settings under Customs Fees for WooCommerce.

= Manual Installation =

1. Download the plugin zip file.
2. Go to Plugins → Add New → Upload Plugin.
3. Choose the downloaded file and click "Install Now".
4. Activate the plugin.
5. Go to Plugins and click Settings under Customs Fees for WooCommerce.

= First Time Setup =

After activation:
1. If a setup notice appears, click "Configure Rules" to open the settings.
2. Add country of origin to your products (bulk edit supported).
3. Add your fee rules with "Add New Rule". You set each rate, so check it against official sources.
4. Test with a sample order.

== Frequently Asked Questions ==

= How are customs fees calculated? =

The plugin matches products in the cart with configured rules based on:
- Shipping destination country
- Product origin country
- Product categories (if configured)
- Order value thresholds

= Can I use different rules for different product categories? =

Yes! You can create rules that apply to:
- All products from a specific country
- Specific product categories
- Individual products (using match conditions)
- Combinations of the above

= Do fees show in cart and checkout? =

Yes, fees are displayed in both cart and checkout pages. You can see:
- Total customs fees amount
- Detailed breakdown of individual fees
- Tooltips with additional information

= Is this compatible with WooCommerce Blocks? =

Yes, the plugin is compatible with WooCommerce Cart and Checkout blocks. Fees display correctly in block-based checkout flows.

= How do I set up my fee rules? =

The plugin includes no duty, tariff or tax rates. You add a rule for each fee you want to charge:
1. Go to Plugins and click Settings under Customs Fees for WooCommerce.
2. Click "Add New Rule".
3. Enter a fee label and choose the origin and destination countries.
4. Choose which products the rule covers: All Products, By Category, By HS Code, or Category + HS Code.
5. Choose Percentage or Flat, enter the rate, and click "Save" on the rule.
6. Click "Save changes".

You are responsible for the rates. See "You Set the Rates" in the Description for the official sources. Review your rules when rates change.

Developers can add rule templates through the `cfwc_preset_templates` filter. When a template is added, a preset loader appears on the settings screen.

= How do I set product origin countries? =

Edit each product individually:
1. Go to product edit page
2. Open Product data > Inventory
3. Set "Country of Origin (Customs Fees)" and, optionally, "HS/Tariff Code (Customs Fees)"
4. Save the product

For variable products:
- Set default values at the parent product level (applies to all variations)
- Optionally override specific variations in the variation settings
- Variations inherit parent values when not explicitly set

= Do virtual/downloadable products have customs fees? =

No, the plugin automatically excludes virtual and downloadable products from customs fee calculations.

= Can I test without affecting live orders? =

Yes! You can:
- Enable WordPress debug logging to see detailed calculations
- Create test rules for specific countries
- Use staging environments for testing
- Test with different shipping destinations

= Is customer data sent to external services? =

No, all calculations happen locally on your server. No customer data is sent to external APIs.

= Can I customize fee labels and descriptions? =

Yes, through:
- Admin settings for default labels
- Individual rule labels
- Filter hooks for developers

== Screenshots ==

1. Main settings page with rule configuration
2. Rule editor with origin, destination, products and rate fields
3. Product edit screen with origin country and HS code fields
4. Cart page showing customs fee breakdown
5. Checkout page with detailed fee information
6. Order confirmation with customs fees included
7. Admin order view with fee details
8. Email with customs fee information

== Advanced Features ==

= Rule Stacking Options =

Control how multiple rules interact:
* **Add** - Combine all matching fees
* **Override** - Replaces matching rules with a lower or equal priority (a higher number is a higher priority)
* **Exclusive** - Only the first matching rule applies

= Developer Hooks =

**Fee Calculation Filters:**
`cfwc_calculated_fees` - Modify all calculated fees before they're applied.
`cfwc_calculated_single_fee` - Modify a single fee calculation.
`cfwc_fee_label` - Customize fee label displayed at checkout.
`cfwc_fee_taxable_default` - Filter if fee should be taxable.
`cfwc_fee_tax_class_default` - Filter fee tax class.

**Product & Origin Filters:**
`cfwc_product_origin` - Override product origin country.
`cfwc_customs_value` - Modify the customs value (for CIF calculations).
`cfwc_insurance_value` - Provide insurance value for CIF calculations.

**Rules Filters:**
`cfwc_rules_for_country` - Filter rules for a specific country.
`cfwc_all_rules` - Filter all available rules.
`cfwc_preset_templates` - Filter preset templates.
`cfwc_duty_guide_url` - Filter the duty-solutions guide URL linked from the settings screen and the removed-preset notice.

**Configuration Filters:**
`cfwc_include_shipping_in_calculation` - Include shipping in cart total calculations.
`cfwc_include_taxes_in_calculation` - Include taxes in cart total calculations.
`cfwc_enable_calculation_logging` - Enable detailed calculation logging.

**Actions:**
`cfwc_cache_cleared` - Fired after cache is cleared.

== Testing Scenarios ==

= Test Case 1: Single Origin, Single Destination =
1. Add a rule: origin China, destination United States, Percentage, rate 25
2. Add products from China to the cart
3. Ship to United States
4. Verify a 25% fee applies to all products

= Test Case 2: Mixed Origins =
1. Add rules to United States from China (25%), from an EU country (8%) and from Canada (0%)
2. Add a product from each origin to the cart
3. Verify each fee calculates separately

= Test Case 3: Virtual Products =
1. Add physical products to cart - fees apply
2. Add virtual/downloadable products - no fees
3. Mixed cart - fees only on physical products

= Test Case 4: Stacking Modes =
1. Set rules with different stacking modes
2. Test Add mode - multiple fees combine
3. Test Override mode - the override rule replaces rules with a lower or equal priority
4. Test Exclusive mode - first match only

== Privacy Policy ==

This plugin:
* Does not collect personal data.
* Does not send data to external services.
* Does not use cookies for tracking.
* Stores fee calculations locally.
* Respects WordPress privacy settings.

For more information, see our [Privacy Policy](https://woocommerce.com/privacy).
