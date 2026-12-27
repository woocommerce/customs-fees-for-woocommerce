[![CI](https://github.com/woocommerce/customs-fees-for-woocommerce/actions/workflows/merge_to_trunk.yml/badge.svg)](https://github.com/woocommerce/customs-fees-for-woocommerce/actions/workflows/merge_to_trunk.yml)
[![CI](https://github.com/woocommerce/customs-fees-for-woocommerce/actions/workflows/cron_qit.yml/badge.svg)](https://github.com/woocommerce/customs-fees-for-woocommerce/actions/workflows/cron_qit.yml)

# Customs Fees for WooCommerce

A flexible fee rule engine that adds customs and import fees to WooCommerce orders, based on rules you set.

Customs Fees for WooCommerce matches each product in the cart against your rules, by origin country, destination country, category and HS code, and adds the matching fees at checkout. Your customers see the landed cost upfront, which reduces surprise fees at delivery and cart abandonment. The plugin includes no duty, tariff or tax rates: you set the rates and keep them up to date.

## Purpose

With the U.S. ending its de minimis exemption on **August 29, 2025**, all international shipments will require customs duties regardless of value. This plugin helps merchants:

- **Add transparency** to international orders.
- **Prevent cart abandonment** from surprise fees at delivery.

## Features

### Core Functionality

- **Fee Rules You Control**: Charge each fee as a percentage or a flat amount, at the rate you set.
- **Origin-Based Rules**: Set different fees based on product origin countries.
- **Rule Templates from Extensions**: Other plugins can add rule templates through the `cfwc_preset_templates` filter. No rates are built in, because import rates change often.
- **Product-Level Settings**: Define origin country and HS codes for individual products.
- **Variable Product Support**: Full support for variable products with inheritance from parent.
- **CSV Import/Export**: Bulk manage rules and product data.
- **Transparent Checkout**: Display detailed fee breakdown to customers.
- **Flexible Rules**: Create unlimited custom rules for any country combination.
- **HPOS Compatible**: Full support for WooCommerce High-Performance Order Storage.

### Advanced Features

- **Stacking Rules**: Control how multiple fees combine (add, override, or exclusive).
- **Threshold-Based Fees**: Apply fees only above/below certain order values.
- **Category-Specific Rules**: Different rates for different product categories.
- **Multi-Currency Support**: Works with WooCommerce multi-currency stores.
- **Developer Friendly**: Extensive hooks and filters for customization.

![Settings](.github/media/settings.png)
![Product Settings](.github/media/product-settings.png)
![Classic Cart](.github/media/cart.png)
![Classic Checkout](.github/media/checkout.png)
![Block Cart](.github/media/cart-block.png)
![Order Details](.github/media/order-details.png)
![Email](.github/media/email.png)

## Installation

### Minimum requirements

- WordPress: see the `Requires at least` header in `customs-fees-for-woocommerce.php`
- WooCommerce: see the `WC requires at least` header in `customs-fees-for-woocommerce.php`
- PHP 7.4 or higher

### Manual installation

1. Download the plugin ZIP file
2. Log in to your WordPress dashboard
3. Navigate to **Plugins > Add New > Upload Plugin**
4. Upload the ZIP file and click **Install Now**
5. Activate the plugin through the **Plugins** menu

## Quick start guide

### 1. Configure global settings

Go to **Plugins** and click **Settings** under Customs Fees for WooCommerce. Set your default product origin country.

If taxes are enabled in WooCommerce, the same screen is at **WooCommerce > Settings > Tax > Customs & Import Fees**.

With taxes off, the screen shows a "Tax is disabled in WooCommerce!" notice. You can ignore it. Fees still work with taxes off.

### 2. Create your first rule

Click **Add New Rule** and fill in:

- Fee label (e.g., "EU Electronics Import")
- Origin and destination countries
- Products the rule covers (All Products, By Category, By HS Code, or Category + HS Code)
- Type (Percentage or Flat) and the rate

Click **Save** on the rule, then **Save changes**. You set each rate. Check it against the official sources in [You set the rates](#you-set-the-rates).

### 3. Configure products

On each product, open **Product data > Inventory** and set:

- **Country of Origin (Customs Fees)** - The country where the product is made
- **HS/Tariff Code (Customs Fees)** - Harmonized System classification code (optional)

#### Variable Products

For variable products, you can:

- Set HS code and origin country at the **parent product level** (applies to all variations)
- Optionally override settings at the **variation level** for specific variations
- Variations automatically inherit parent settings when not specified

### 4. Test the checkout

Add products to the cart and go to checkout. The fees from your matching rules show in the totals.

## Usage examples

The rates in these examples are made up. Use the rates that apply to your products.

### Example 1: General import duty

**Scenario:** Apply 7.5% import duty on all products from China to United States

```
Rule Name: China to US Import Duty
From: China (CN)
To: United States (US)
Fee Type: Percentage
Amount: 7.5
Match Type: All Products
```

### Example 2: Category-specific fees

**Scenario:** 15% duty on electronics from any country to European Union

```
Rule Name: EU Electronics Tariff
From: All Countries
To: Germany (DE)
Categories: Electronics
Fee Type: Percentage
Amount: 15
Match Type: Category
```

### Example 3: HS code precision

**Scenario:** Fixed fee for lithium batteries (HS codes 8506, 8507)

```
Rule Name: Battery Import Fee
HS Codes: 8506,8507
Fee Type: Fixed
Amount: 25.00
Match Type: HS Code
```

## Display Examples

### Cart Page (Classic)

```
Subtotal:               $170.00
Customs & Import Fees:   $23.50
  ○ Import Duty (China): $15.00
  ○ Import Duty (EU):     $8.50
Shipping:                $10.00
Total:                  $203.50
```

### Checkout Block

```
Order Summary
─────────────
Products         $170.00
Shipping          $10.00
Customs Fees      $23.50 ⓘ
─────────────
Total           $203.50
```

## Developer documentation

### Available hooks

#### Filters

```php
// Modify all calculated fees before they're applied
add_filter( 'cfwc_calculated_fees', function( $fees, $destination_country, $cart ) {
    // Modify fees array
    return $fees;
}, 10, 3 );

// Modify a single fee calculation
add_filter( 'cfwc_calculated_single_fee', function( $fee, $rule, $total ) {
    // Apply 50% discount for orders over $1000
    if ( WC()->cart->subtotal > 1000 ) {
        $fee = $fee * 0.5;
    }
    return $fee;
}, 10, 3 );

// Customize fee label displayed at checkout
add_filter( 'cfwc_fee_label', function( $label, $rule, $country, $origin ) {
    return $label . ' (Estimated)';
}, 10, 4 );

// Override product origin country
add_filter( 'cfwc_product_origin', function( $origin, $product_id, $product ) {
    // Force all electronics to use CN origin
    if ( has_term( 'electronics', 'product_cat', $product_id ) ) {
        return 'CN';
    }
    return $origin;
}, 10, 3 );

// Modify customs value (for CIF calculations)
add_filter( 'cfwc_customs_value', function( $customs_value, $line_total, $cart_item, $method ) {
    // Force FOB for US/Canada even if CIF is enabled
    $destination = WC()->customer->get_shipping_country();
    if ( in_array( $destination, array( 'US', 'CA' ), true ) ) {
        return $line_total;
    }
    return $customs_value;
}, 10, 4 );

// Provide insurance value for CIF calculations
add_filter( 'cfwc_insurance_value', function( $insurance_value, $product_value, $method ) {
    // Add 2% insurance to all products
    return $product_value * 0.02;
}, 10, 3 );
```

#### Actions

```php
// After cache is cleared
add_action( 'cfwc_cache_cleared', function() {
    // Perform cleanup or sync
} );
```

### Database schema

The plugin creates one custom table for storing rules:

```sql
CREATE TABLE {prefix}cfwc_rules (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(200) NOT NULL,
    from_country VARCHAR(2),
    to_country VARCHAR(2),
    hs_codes TEXT,
    categories TEXT,
    fee_type VARCHAR(20),
    fee_amount DECIMAL(10,2),
    priority INT,
    status VARCHAR(20),
    stacking_mode VARCHAR(20),
    created_at DATETIME,
    updated_at DATETIME,
    PRIMARY KEY (id)
);
```

## Integration Examples

### With Multi-Currency Plugins

```php
// Modify calculated fees for currency conversion
add_filter( 'cfwc_calculated_single_fee', function( $fee, $rule, $total ) {
    if ( function_exists( 'convert_to_current_currency' ) ) {
        return convert_to_current_currency( $fee );
    }
    return $fee;
}, 10, 3 );
```

### With Third-Party Insurance Plugins

```php
// Integrate shipping insurance with CIF customs calculations
add_filter( 'cfwc_insurance_value', function( $insurance_value, $product_value, $method ) {
    if ( function_exists( 'get_cart_insurance_amount' ) ) {
        $total_insurance = get_cart_insurance_amount();
        $cart_subtotal   = WC()->cart->get_cart_contents_total();

        if ( $cart_subtotal > 0 ) {
            return ( $product_value / $cart_subtotal ) * $total_insurance;
        }
    }
    return $insurance_value;
}, 10, 3 );
```

## Performance

- **Lightweight**: < 500KB total size.
- **Optimized**: Caches calculations per session.
- **Scalable**: Handles unlimited products and rules.
- **Fast**: Average calculation time < 50ms.

## FAQs

**Q: Do customers pay the customs fees at checkout?**
A: The fees are calculated and displayed for transparency. Actual collection depends on your payment gateway and business model. Most merchants show fees for information but collect them separately at customs.

**Q: Can I set different fees for different states or provinces?**
A: Currently, fees are configured at the country level. For region-specific fees, use the developer filters to implement custom logic.

**Q: How do I keep fees updated with changing regulations?**
A: Review your rules when rates change. Check each rate against the official sources listed in [You set the rates](#you-set-the-rates).

**Q: Is this compatible with multicurrency plugins?**
A: Yes, the plugin uses WooCommerce's currency system and works with properly configured multicurrency plugins.

## Contributing

We welcome contributions from the community!

### How to contribute

1. Fork the repository on GitHub.
2. Create a new branch for your feature.
3. Commit your changes with clear messages.
4. Push to your branch.
5. Submit a pull request.

### Coding standards

This plugin follows:

- WordPress Coding Standards.
- WooCommerce development guidelines.
- PSR-4 autoloading where applicable.

## You set the rates

This plugin is a fee rule engine. It includes no duty, tariff or tax rates, and it does not know which rate applies to a product. It charges only the fees in the rules you create, so you are responsible for each rate and for keeping it current.

The fees shown at checkout are estimates. The amount customs charges can differ because of current regulations, product classification, declared value, inspection outcomes and processing fees.

Check rates against official sources before you add or change a rule:

- [USITC Harmonized Tariff Schedule](https://hts.usitc.gov/)
- [Office of the United States Trade Representative (USTR)](https://ustr.gov/)
- [U.S. Customs and Border Protection (CBP): Basic Importing and Exporting](https://www.cbp.gov/trade/basic-import-export)

For other destinations, check with that country's customs authority.

## License

This plugin is licensed under the GPL v2 or later.

```
This program is free software; you can redistribute it and/or
modify it under the terms of the GNU General Public License
as published by the Free Software Foundation; either version 2
of the License, or (at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.
```

## Changelog

### Version 1.4.1

- Fix - Saving the settings no longer deletes all rules when a rule label contains a "<" and quotes, and editing a rule no longer cuts its label at a quote.
- Add - Stores that used the removed rate presets now see a one-time notice and a "From a removed preset" badge on matching rules, and the settings screen links to official tariff sources.
- Add - Stores whose fees can change because of the "Override" fix see a one-time notice that links to the rules.
- Fix - The "Override" stacking mode now replaces matching rules with a lower or equal priority. Review the priorities of your override rules, because fees can change.
- Fix - Tax on customs fees now applies only to the taxable rules, each with its own tax class. Carts that mix tax settings show one fee line per tax setting.

### Version 1.4.0

- Tweak - WooCommerce 11.4 Compatibility.
- Tweak - WordPress 7.2 Compatibility.
- Tweak - Remove the built-in rate presets (tariff, VAT and GST). Import rates change often, so a built-in preset can go out of date and charge the wrong fee. Existing rules are not changed.
- Tweak - Update the HS/Tariff Code field help text to say that rules match products by this code.

### Version 1.3.8

- Fix - Importing a product CSV with WooCommerce's "Country of origin" column no longer overwrites the product's Customs Fees country of origin, and the value now fills WooCommerce's own field.
- Tweak - The product CSV export now names the plugin's columns "Customs Fees: HS Code" and "Customs Fees: Country of Origin", so they do not collide with WooCommerce's customs columns. CSV files exported by earlier versions still import into the plugin's fields.
- Tweak - Product and variation editors now label the plugin's HS code and country of origin fields "(Customs Fees)". On WooCommerce 11.3+, they also say that WooCommerce's own Commodity code and Country of origin fields are not used for customs fees.
- Tweak - WooCommerce 11.3 Compatibility.

### Version 1.3.7

- Tweak - WooCommerce 11.2 Compatibility.

### Version 1.3.6
- Fixed the cfwc_show_origin_in_email and cfwc_show_hs_code_in_email filters being ignored, and customs info being duplicated, in order and fulfillment emails generated from an admin request.
- Emails generated from admin requests now use the standard email format for item customs info, showing the two-letter origin code.
- Item HS code and origin are no longer added to plain text emails, or to the plain text part of multipart emails, where the HTML markup could not render.
- Fixed the customs fee missing from the subscription recurring total and renewal orders with WooCommerce Subscriptions.

### Version 1.3.5

- Added "EU Countries" as a selectable option in the rule editor's origin and destination country dropdowns, so EU-wide rules (such as the "EU VAT & Duty" preset) can be created and edited. Previously editing such a rule silently reset its destination to "Any", which applied the fee to every country.
- Fixed the rule editor misreading a destination-only rule's legacy country field as its origin when editing.
- Fixed saving the customs settings clearing the destination of a rule that keeps it in the legacy country field, which made preset rules such as "EU VAT & Duty" charge their fee on every order instead of EU orders only.

### Version 1.3.4

- WooCommerce 11.1 Compatibility.

### Version 1.3.3

- WordPress 7.1 Compatibility.

### Version 1.3.2

- Removed the obsolete product block editor compatibility declaration, following the removal of that feature in WooCommerce 11.0.

### Version 1.3.1 - July 2026

- WooCommerce 11.0 compatibility.

### Version 1.3.0 - June 2026

- Updated the China to US tariff preset rates to reflect the current import regime after the IEEPA tariffs were struck down in February 2026; the apparel rate is corrected from 69% to about 24%.

### Version 1.2.1 - June 2026

- Fixed rules with a blank destination country ("Any") or blank origin and destination ("Any → Any") being silently discarded on save and disappearing after page reload.
- WooCommerce 10.9 compatibility.

### Version 1.2.0 - June 2026

- Added per-rule valuation overrides (FOB, CIF, CIF + Insurance) with compound base support, so a rule's customs value can include other rules' computed fees.
- Fixed missing confirmation dialog when leaving page or saving settings with an unsaved rule open.
- Updated built-in presets for Canada, Australia, New Zealand, UK, and EU to use correct duty vs. import tax valuation bases.
- The `cfwc_customs_value` filter now passes the matching rule as a 5th argument; existing 4-argument callbacks remain backwards-compatible.

### Version 1.1.9 - May 2026

- WordPress 7.0 Compatibility.

### Version 1.1.8 - May 2026

- WooCommerce 10.8 Compatibility.

### Version 1.1.7 - April 2026

- WooCommerce 10.7 Compatibility.

### Version 1.1.6 - March 2026

- WooCommerce 10.6 Compatibility.

### Version 1.1.5 - February 2026

- Added `cfwc_show_hs_code_in_email` filter to control HS Code display in order emails.
- Added `cfwc_show_origin_in_email` filter to control Country of Origin display in order emails.
- Fixed rules not saving when clicking "Save changes" in Customs & Import Fees settings.
- WooCommerce 10.5 compatibility.
- Filters pass the order item and product objects for conditional logic.

### Version 1.1.4 - January 2026

**New Feature: CIF Customs Valuation**

- Added support for CIF (Cost, Insurance, Freight) customs valuation method.
- New setting to choose between FOB (product value only) and CIF (product + shipping) calculation methods.
- Shipping costs are proportionally distributed across products when CIF is enabled.
- Added `cfwc_customs_value` filter to customize customs value calculations.
- Added `cfwc_insurance_value` filter for third-party insurance plugin integration.
- Added `cfwc_fee_label` filter to customize fee labels at checkout.
- Added `cfwc_product_origin` filter to override product origin programmatically.

**Improvements**

- Made "Setup Status" notice on settings page dismissible.
- Improved code quality with PHPCS and PHPStan compliance.

**Developer Notes**

- CIF is an opt-in feature; default behavior (FOB) remains unchanged.
- Existing orders and rules are not affected.
- Virtual/downloadable products are automatically excluded from CIF calculations.

### Version 1.1.3 - December 2025

- Added new setting to calculate customs fees on original price (before discounts).
- Useful for promotions where products are discounted but tariffs should still be based on full product value.
- Tested up to WordPress 6.9 and WooCommerce 10.4.0.

### Version 1.1.2 - November 2025

- Fixed HS code matching for product variations in rule processing
- Variations now properly match HS code-based rules with correct inheritance from parent products
- Fixed HS code and origin display for variable products in cart and checkout

### Version 1.1.1 - October 2025

- Fixed issue where downloadable products with physical shipping were incorrectly excluded from customs fee calculations.
- Downloadable products that require shipping now properly have customs fees applied.
- Virtual products continue to be excluded as expected.

### Version 1.1.0 - September 2025

- Added full support for variable products with parent-level defaults and variation-level overrides
- Enhanced inheritance pattern for HS codes and origin countries in product variations
- Improved UX with clear parent value display in variation settings
- Fixed issue where variable products weren't applying customs fees

### Version 1.0.0 - September 2025

- Initial release
- Core fee calculation engine
- Rule management interface
- Product-level HS codes and origin
- Import/export functionality
- HPOS compatibility
- Complete documentation

---

**Need Help?** Create an issue on GitHub or contact WooCommere.com support.

**Found a Bug?** Please report it with steps to reproduce.

**Have a Feature Request?** We'd love to hear your ideas!

---

Made with ❤️ by the Happiness Engineers Team
