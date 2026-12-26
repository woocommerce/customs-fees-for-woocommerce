<?php
/**
 * Tests that rules with different tax settings are charged as separate fees, so
 * that tax applies only to the taxable rules.
 *
 * @package Customs_Fees_For_WooCommerce
 */

declare( strict_types=1 );

namespace WooCommerce\CustomsFees\Tests\Unit;

/**
 * @covers \CFWC_Loader::add_customs_fees
 * @covers \CFWC_Calculator::calculate_fees
 * @covers \CFWC_Display
 */
class Tax_Group_Fees_Test extends \WC_Unit_Test_Case {

	/**
	 * Name of the fee, and of the untaxed fee when there are several.
	 */
	const FEE_NAME = 'Customs & Import Fees';

	/**
	 * Set up taxes: DE 19% standard and 7% reduced, FR 20% standard.
	 */
	public function setUp(): void {
		parent::setUp();

		update_option( 'woocommerce_currency', 'USD' );
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_tax_based_on', 'shipping' );
		update_option( 'cfwc_valuation_method', 'fob' );
		$this->insert_rate( 'DE', '19.0000', '' );
		$this->insert_rate( 'DE', '7.0000', 'reduced-rate' );
		$this->insert_rate( 'FR', '20.0000', '' );

		if ( null === WC()->cart ) {
			wc_load_cart();
		}
		WC()->cart->empty_cart();
	}

	/**
	 * Tear down the cart, the session and the rules. The parent restores options, hooks and tables.
	 */
	public function tearDown(): void {
		WC()->cart->empty_cart();
		WC()->customer->set_shipping_country( '' );
		WC()->customer->set_billing_country( '' );
		WC()->session->set( 'cfwc_fees_breakdown', array() );
		WC()->session->set( 'cfwc_tooltip_text', null );
		delete_option( 'cfwc_rules' );
		delete_transient( 'cfwc_rules_cache' );
		\CFWC_Calculator::clear_cache();
		parent::tearDown();
	}

	/**
	 * @testdox Taxes only the taxable rule, with its own tax class.
	 */
	public function test_only_the_taxable_rule_is_taxed(): void {
		$fees = array_values( $this->calculate( $this->mixed_rules(), 'DE', 106.14 )->get_fees() );

		$this->assertCount( 2, $fees );
		$this->assertSame( self::FEE_NAME, $fees[0]->name );
		$this->assertSame( 'customs-import-fees', $fees[0]->id );
		$this->assertSame( 37.7, round( (float) $fees[0]->total, 2 ) );
		$this->assertSame( 0.0, (float) $fees[0]->tax );
		$this->assertSame( self::FEE_NAME . ' (taxable)', $fees[1]->name );
		$this->assertSame( 5.0, (float) $fees[1]->total );
		$this->assertSame( 0.35, (float) $fees[1]->tax );
		$this->assertSame( 149.19, (float) WC()->cart->get_total( 'edit' ) );
	}

	/**
	 * @testdox Taxes half of the fee when one of two equal rules is taxable, also when both have the same label.
	 *
	 * @dataProvider provide_labels
	 *
	 * @param string $taxable_label Label of the taxable rule.
	 */
	public function test_one_of_two_equal_rules_is_taxed( string $taxable_label ): void {
		$rules = array(
			$this->flat_rule( 'Duty', 10, false, '', 'FR' ),
			$this->flat_rule( $taxable_label, 10, true, '', 'FR' ),
		);

		foreach ( array( $rules, array_reverse( $rules ) ) as $ordered ) {
			$cart = $this->calculate( $ordered, 'FR' );
			$this->assertSame( 20.0, (float) $cart->get_fee_total() );
			$this->assertSame( 2.0, (float) $cart->get_fee_tax() );
			$this->assertCount( 2, WC()->session->get( 'cfwc_fees_breakdown' ) );
		}
	}

	/**
	 * Labels for the taxable rule beside an untaxed rule called "Duty".
	 *
	 * @return array
	 */
	public function provide_labels(): array {
		return array(
			'different label' => array( 'Handling' ),
			'same label'      => array( 'Duty' ),
		);
	}

	/**
	 * @testdox The untaxed fee keeps the known name and id when it is the smaller one.
	 */
	public function test_untaxed_fee_keeps_the_name_when_smaller(): void {
		$cart = $this->calculate( array( $this->flat_rule( 'Handling', 50, true ), $this->flat_rule( 'Duty', 10, false ) ) );
		$fees = $cart->get_fees();

		$this->assertSame( self::FEE_NAME, $fees['customs-import-fees']->name );
		$this->assertSame( 10.0, (float) $fees['customs-import-fees']->amount );
		$this->assertSame( 9.5, (float) $cart->get_fee_tax() );
	}

	/**
	 * @testdox Names the taxed fees after their tax class when there are several.
	 */
	public function test_several_tax_classes_are_named_and_taxed_apart(): void {
		$rules = array( $this->flat_rule( 'A', 10, true ), $this->flat_rule( 'B', 10, true, 'reduced-rate' ) );
		$cart  = $this->calculate( $rules );
		$names = wp_list_pluck( array_values( $cart->get_fees() ), 'name' );

		$this->assertEqualsCanonicalizing( array( self::FEE_NAME . ' (Standard rate)', self::FEE_NAME . ' (Reduced rate)' ), $names );
		$this->assertSame( 2.6, (float) $cart->get_fee_tax() );

		$rules[] = $this->flat_rule( 'C', 10, false );
		$cart    = $this->calculate( $rules );
		$this->assertCount( 3, $cart->get_fees() );
		$this->assertSame( self::FEE_NAME, $cart->get_fees()['customs-import-fees']->name );
		$this->assertSame( 2.6, (float) $cart->get_fee_tax() );
	}

	/**
	 * @testdox Charges a store tax class called "Standard rate" beside the standard class.
	 */
	public function test_tax_class_with_the_standard_name_is_still_charged(): void {
		\WC_Tax::create_tax_class( 'Standard rate' );
		$cart = $this->calculate( array( $this->flat_rule( 'A', 10, true ), $this->flat_rule( 'B', 5, true, 'standard-rate' ) ) );

		$this->assertSame( 15.0, (float) $cart->get_fee_total() );
	}

	/**
	 * @testdox Rules that share one tax setting give the same fee, tax, order item and meta as one combined fee.
	 *
	 * @dataProvider provide_single_setting_rules
	 *
	 * @param array  $settings Taxable flag and tax class of each rule.
	 * @param string $calc     Whether the store calculates taxes.
	 */
	public function test_one_tax_setting_gives_one_combined_fee( array $settings, string $calc = 'yes' ): void {
		update_option( 'woocommerce_calc_taxes', $calc );

		foreach ( array( 9.99, 33.33, 106.14, 187.77 ) as $price ) {
			$rules = array();
			foreach ( $settings as $i => $setting ) {
				$rules[] = array_merge(
					$this->flat_rule( 'R', 0, $setting[0], $setting[1] ),
					array(
						'rule_id' => 'r' . $i,
						'type'    => 'percentage',
						'rate'    => 7.77,
					)
				);
			}
			$rules[] = $this->flat_rule( 'Flat', 3.33, $settings[0][0], $settings[0][1] );

			$cart     = $this->calculate( $rules, 'DE', $price );
			$actual   = $cart->get_fees();
			$total    = $cart->get_total( 'edit' );
			$entries  = WC()->session->get( 'cfwc_fees_breakdown' );
			$order    = $this->order_from_cart();
			$order_id = array_key_first( $order->get_fees() );

			// The one combined fee that version 1.4.0 added.
			$classes  = array_filter( wp_list_pluck( $entries, 'tax_class' ) );
			$combined = static function ( $cart ) use ( $entries, $classes ) {
				$cart->fees_api()->set_fees(
					array(
						array(
							'name'           => self::FEE_NAME,
							'amount'         => array_sum( wp_list_pluck( $entries, 'amount' ) ),
							'taxable'        => in_array( true, wp_list_pluck( $entries, 'taxable' ), true ),
							'tax_class'      => (string) reset( $classes ),
							'cfwc_breakdown' => $entries,
						),
					)
				);
			};
			add_action( 'woocommerce_cart_calculate_fees', $combined, 20 );
			$cart->calculate_totals();
			remove_action( 'woocommerce_cart_calculate_fees', $combined, 20 );

			$this->assertCount( 2, $entries, 'Rules with the same label stay one breakdown row.' );
			$this->assertEquals( $cart->get_fees(), $actual );
			$this->assertSame( $cart->get_total( 'edit' ), $total );
			$this->assertCount( 1, $order->get_fees() );
			$this->assertSame( $entries, $order->get_fees()[ $order_id ]->get_meta( '_cfwc_breakdown' ) );
			$this->assertSame( $entries, $order->get_meta( '_cfwc_fees_breakdown' ) );
		}
	}

	/**
	 * Rule settings that all mean one tax setting.
	 *
	 * @return array
	 */
	public function provide_single_setting_rules(): array {
		return array(
			'all untaxed'                         => array( array( array( false, '' ), array( false, '' ) ) ),
			'untaxed, with different classes'     => array( array( array( false, '' ), array( false, 'reduced-rate' ) ) ),
			'all standard'                        => array( array( array( true, '' ), array( true, '' ) ) ),
			'all reduced'                         => array( array( array( true, 'reduced-rate' ), array( true, 'reduced-rate' ) ) ),
			'standard, deleted class and inherit' => array( array( array( true, '' ), array( true, 'gone' ), array( true, 'inherit' ) ) ),
			'mixed, but taxes are off'            => array( array( array( true, '' ), array( false, '' ) ), 'no' ),
		);
	}

	/**
	 * @testdox Keeps one fee when the entries of a tax setting add up to less than zero.
	 */
	public function test_negative_group_keeps_one_fee(): void {
		$this->filter_entries( array( array( 'Duty', 20, true ), array( 'Discount', -5, false ) ) );
		$cart = $this->calculate( $this->mixed_rules() );

		$this->assertCount( 1, $cart->get_fees() );
		$this->assertSame( 15.0, (float) $cart->get_fee_total() );
		$this->assertSame( 2.85, (float) $cart->get_fee_tax() );
	}

	/**
	 * @testdox An entry of zero does not add a fee line, and stays in the breakdown.
	 */
	public function test_zero_entry_does_not_open_a_fee(): void {
		$this->filter_entries( array( array( 'Free', 0, false ), array( 'Duty', 20, true ) ) );
		$fees = $this->calculate( $this->mixed_rules() )->get_fees();

		$this->assertSame( array( 'customs-import-fees' ), array_keys( $fees ) );
		$this->assertCount( 2, $fees['customs-import-fees']->cfwc_breakdown );
	}

	/**
	 * @testdox The tax setting of an entry of zero does not change the tax of the other entries.
	 */
	public function test_zero_entry_does_not_change_the_tax(): void {
		$duty = array( 'Duty', 20, false );
		$zero = array( 'Zero', 0, true );

		$this->filter_entries( array( $duty, $zero, array( 'Handling', 5, true, 'reduced-rate' ) ) );
		$cart = $this->calculate( $this->mixed_rules() );
		$fees = $cart->get_fees();
		$this->assertSame( 0.35, (float) $cart->get_fee_tax() );
		$this->assertSame( array( 'Duty', 'Zero' ), wp_list_pluck( $fees['customs-import-fees']->cfwc_breakdown, 'label' ) );

		$this->filter_entries( array( $duty, $zero ) );
		$cart = $this->calculate( $this->mixed_rules() );
		$this->assertCount( 1, $cart->get_fees() );
		$this->assertSame( 0.0, (float) $cart->get_fee_tax() );
	}

	/**
	 * @testdox Gives one fee when taxes are off, also for rules with different labels.
	 */
	public function test_taxes_off_gives_one_fee(): void {
		update_option( 'woocommerce_calc_taxes', 'no' );
		$fees = $this->calculate( $this->mixed_rules() )->get_fees();

		$this->assertSame( array( 'customs-import-fees' ), array_keys( $fees ) );
		$this->assertCount( 3, $fees['customs-import-fees']->cfwc_breakdown );
	}

	/**
	 * @testdox Charges every fee when the translated fee name is longer than WordPress allows in an id.
	 */
	public function test_long_translated_name_loses_no_fee(): void {
		add_filter(
			'gettext_customs-fees-for-woocommerce',
			fn ( $translation, $text ) => self::FEE_NAME === $text ? str_repeat( 'ค่าธรรมเนียมศุลกากร', 3 ) : $translation,
			10,
			2
		);
		$cart = $this->calculate(
			array(
				$this->flat_rule( 'A', 40, false ),
				$this->flat_rule( 'B', 35, true ),
				$this->flat_rule( 'C', 25, true, 'reduced-rate' ),
			)
		);

		$this->assertCount( 3, $cart->get_fees() );
		$this->assertSame( 100.0, (float) $cart->get_fee_total() );
	}

	/**
	 * @testdox Logs an error when WooCommerce does not accept a fee.
	 */
	public function test_rejected_fee_is_logged(): void {
		add_action(
			'woocommerce_cart_calculate_fees',
			fn ( $cart ) => $cart->fees_api()->add_fee(
				array(
					'id'     => 'cfwc-taxed-reduced-rate',
					'name'   => 'Other',
					'amount' => 1,
				)
			),
			1
		);
		$logger = $this->createMock( \WC_Logger_Interface::class );
		$logger->expects( $this->atLeastOnce() )->method( 'error' )->with( $this->stringContains( '(taxable)' ) );
		add_filter( 'woocommerce_logging_class', fn () => $logger );

		$this->calculate( $this->mixed_rules() );
	}

	/**
	 * @testdox Prints the HTML id of the breakdown once in a cart with several fees.
	 */
	public function test_breakdown_html_id_is_printed_once(): void {
		$all_taxed = array( $this->flat_rule( 'A', 10, true ), $this->flat_rule( 'B', 20, true, 'reduced-rate' ) );

		foreach ( array( $this->mixed_rules(), $all_taxed, array( $this->flat_rule( 'A', 10, true ) ) ) as $rules ) {
			$html = '';
			foreach ( $this->calculate( $rules )->get_fees() as $fee ) {
				$html .= apply_filters( 'woocommerce_cart_totals_fee_html', 'default', $fee );
			}
			$this->assertSame( 1, substr_count( $html, 'id="cfwc_fees_breakdown"' ) );
		}
	}

	/**
	 * @testdox Adds nothing beside a customs fee that is already on the cart, such as one restored for a renewal.
	 *
	 * @dataProvider provide_restored_names
	 *
	 * @param string $name Name of the fee already on the cart.
	 */
	public function test_restored_fee_is_not_charged_twice( string $name ): void {
		$this->restore_fee( $name );
		$cart = $this->calculate( $this->mixed_rules() );

		$this->assertSame( 40.0, (float) $cart->get_fee_total() );
		$this->assertSame( array(), WC()->session->get( 'cfwc_fees_breakdown' ) );
	}

	/**
	 * Names this plugin gives to its fees.
	 *
	 * @return array
	 */
	public function provide_restored_names(): array {
		return array(
			'only or untaxed fee' => array( self::FEE_NAME ),
			'taxed fee'           => array( self::FEE_NAME . ' (taxable)' ),
			'fee of a tax class'  => array( self::FEE_NAME . ' (Reduced rate)' ),
			'renamed tax class'   => array( self::FEE_NAME . ' (Old class name)' ),
		);
	}

	/**
	 * @testdox Recognizes a restored fee when the translation puts the tax class name first.
	 */
	public function test_restored_fee_with_the_class_name_first(): void {
		add_filter(
			'gettext_customs-fees-for-woocommerce',
			fn ( $translation, $text ) => '%1$s (%2$s)' === $text ? '%2$s: %1$s' : $translation,
			10,
			2
		);

		$this->assertTrue( \CFWC_Loader::is_customs_fee_name( 'Old class name: ' . self::FEE_NAME ) );
		$this->assertFalse( \CFWC_Loader::is_customs_fee_name( 'Old class name' ) );

		$this->restore_fee( 'Old class name: ' . self::FEE_NAME );
		$this->assertSame( 40.0, (float) $this->calculate( $this->mixed_rules() )->get_fee_total() );
	}

	/**
	 * @testdox A fee of another plugin with a similar name does not stop the customs fees.
	 */
	public function test_similar_fee_of_another_plugin_does_not_block(): void {
		$this->restore_fee( self::FEE_NAME . ' by courier' );
		add_action(
			'woocommerce_cart_calculate_fees',
			fn ( $cart ) => $cart->fees_api()->add_fee(
				array(
					'id'     => 'courier',
					'name'   => self::FEE_NAME . ' (courier)',
					'amount' => 1,
				)
			),
			1
		);

		$this->assertCount( 4, $this->calculate( $this->mixed_rules() )->get_fees() );
	}

	/**
	 * @testdox Calculating fees again without a cart reset does not add them twice.
	 */
	public function test_second_pass_without_reset_adds_nothing(): void {
		$cart = $this->calculate( array( $this->flat_rule( 'A', 10, true ), $this->flat_rule( 'B', 10, true, 'reduced-rate' ) ) );
		update_option( 'cfwc_rules', $this->mixed_rules() );
		$this->reset_calculator();
		$cart->calculate_fees();

		$this->assertCount( 2, $cart->get_fees() );
	}

	/**
	 * @testdox Each cart row shows only the rules of its own fee.
	 */
	public function test_cart_rows_show_their_own_rules(): void {
		$fees    = array_values( $this->calculate( $this->mixed_rules() )->get_fees() );
		$untaxed = apply_filters( 'woocommerce_cart_totals_fee_html', 'default', $fees[0] );
		$taxed   = apply_filters( 'woocommerce_cart_totals_fee_html', 'default', $fees[1] );

		$this->assertStringContainsString( 'Duty', $untaxed );
		$this->assertStringNotContainsString( 'Handling', $untaxed );
		$this->assertStringContainsString( 'Handling', $taxed );
		$this->assertStringNotContainsString( 'Duty', $taxed );
	}

	/**
	 * @testdox The order keeps the tax per fee after a recalculation, the full breakdown, and one breakdown per row.
	 */
	public function test_order_items_meta_and_rows(): void {
		$this->calculate( $this->mixed_rules(), 'DE', 106.14 );
		$entries = WC()->session->get( 'cfwc_fees_breakdown' );
		$order   = $this->order_from_cart();

		$this->assertCount( 3, $entries );
		$this->assertSame( $entries, $order->get_meta( '_cfwc_fees_breakdown' ) );
		$this->assertSame( array( '0', '0.35' ), array_values( array_map( fn ( $item ) => $item->get_total_tax(), $order->get_fees() ) ) );

		$order->calculate_totals( true );
		$this->assertSame( 0.35, (float) $order->get_total_tax() );

		$this->assert_rows_are_apart( $order );
		do_action( 'woocommerce_email_header', 'Test', null );
		$this->assert_rows_are_apart( $order );

		ob_start();
		( new \ReflectionClass( \CFWC_Display::class ) )->newInstanceWithoutConstructor()->display_customs_info_in_email( $order, false, true );
		$this->assertStringContainsString( '42.70', html_entity_decode( (string) ob_get_clean() ) );

		// The row that is left after a fee is deleted still shows its own rules only.
		$order->remove_item( array_key_last( $order->get_fees() ) );
		$order->save();
		$rows = $this->fee_rows( $order );
		$this->assertCount( 1, $rows );
		$this->assertStringNotContainsString( 'Handling', (string) reset( $rows ) );
	}

	/**
	 * @testdox An untaxed fee stays untaxed when Subscriptions passes a taxable item for it during a switch.
	 */
	public function test_switched_subscription_keeps_the_tax_setting(): void {
		$cart  = $this->calculate( $this->mixed_rules() );
		$order = new \WC_Order();
		$order->set_shipping_country( 'DE' );

		foreach ( $cart->get_fees() as $fee_key => $fee ) {
			$item = new \WC_Order_Item_Fee();
			$item->set_props(
				array(
					'name'       => $fee->name,
					'tax_status' => $fee->taxable, // Subscriptions passes the boolean, which WooCommerce reads as taxable.
					'tax_class'  => $fee->tax_class,
					'amount'     => $fee->amount,
					'total'      => $fee->total,
				)
			);
			do_action( 'woocommerce_checkout_create_order_fee_item', $item, $fee_key, $fee, $order );
			$order->add_item( $item );
		}
		$order->calculate_totals();

		$this->assertGreaterThan( 0, (float) $cart->get_fee_tax() );
		$this->assertSame( (float) $cart->get_fee_tax(), (float) $order->get_total_tax() );
	}

	/**
	 * @testdox An order placed before the update shows its breakdown as before.
	 */
	public function test_older_order_display_is_unchanged(): void {
		$entries = array(
			array(
				'label'     => 'Duty (12%)',
				'amount'    => 12.0,
				'taxable'   => false,
				'tax_class' => '',
			),
			array(
				'label'     => 'Handling',
				'amount'    => 5.0,
				'taxable'   => true,
				'tax_class' => 'reduced-rate',
			),
		);

		// Orders from 1.0.0 on have the order meta; the fee item meta is not needed.
		foreach ( array( true, false ) as $with_item_meta ) {
			$order = wc_create_order();
			$item  = new \WC_Order_Item_Fee();
			$item->set_name( self::FEE_NAME );
			$item->set_total( '17' );
			if ( $with_item_meta ) {
				$item->add_meta_data( '_cfwc_breakdown', $entries );
			}
			$order->add_item( $item );
			$order->update_meta_data( '_cfwc_fees_breakdown', $entries );
			$order->save();

			$expected = '<div class="cfwc-fees-breakdown-wrapper">'
				. '<div class="cfwc-fee-item"><span class="cfwc-fee-label">Duty (12%):</span> <strong>' . wc_price( 12 ) . '</strong></div>'
				. '<div class="cfwc-fee-item"><span class="cfwc-fee-label">Handling:</span> <strong>' . wc_price( 5 ) . '</strong></div>'
				. '</div>';

			$GLOBALS['wp_actions']['woocommerce_email_header'] = 0;
			$this->assertSame( array( $expected ), array_values( $this->fee_rows( $order ) ) );
		}
	}

	/**
	 * Assert that the two fee rows of an order show different rules.
	 *
	 * @param \WC_Order $order Order.
	 */
	private function assert_rows_are_apart( \WC_Order $order ): void {
		$rows = $this->fee_rows( $order );

		$this->assertSame( array( self::FEE_NAME . ':', self::FEE_NAME . ' (taxable):' ), array_keys( $rows ) );
		$this->assertStringContainsString( 'Duty', $rows[ self::FEE_NAME . ':' ] );
		$this->assertStringNotContainsString( 'Handling', $rows[ self::FEE_NAME . ':' ] );
		$this->assertStringContainsString( 'Handling', $rows[ self::FEE_NAME . ' (taxable):' ] );
		$this->assertStringNotContainsString( 'Duty', $rows[ self::FEE_NAME . ' (taxable):' ] );
	}

	/**
	 * Fee rows of the order totals table.
	 *
	 * @param \WC_Order $order Order.
	 * @return array Row HTML by row label.
	 */
	private function fee_rows( \WC_Order $order ): array {
		$rows = array_filter( $order->get_order_item_totals(), fn ( $key ) => 0 === strpos( $key, 'fee_' ), ARRAY_FILTER_USE_KEY );

		return wp_list_pluck( $rows, 'value', 'label' );
	}

	/**
	 * Build an order from the cart the way checkout does.
	 *
	 * @return \WC_Order
	 */
	private function order_from_cart(): \WC_Order {
		$order = wc_create_order();
		$order->set_shipping_country( WC()->customer->get_shipping_country() );
		$order->set_billing_country( WC()->customer->get_shipping_country() );
		WC()->checkout()->create_order_fee_lines( $order, WC()->cart );
		do_action( 'woocommerce_checkout_create_order', $order, array() );
		$order->save();

		return wc_get_order( $order->get_id() );
	}

	/**
	 * Calculate a cart with one untaxed product.
	 *
	 * @param array  $rules   Customs rules.
	 * @param string $country Destination.
	 * @param float  $price   Product price.
	 * @return \WC_Cart
	 */
	private function calculate( array $rules, string $country = 'DE', float $price = 100.0 ): \WC_Cart {
		update_option( 'cfwc_rules', $rules );
		$this->reset_calculator();
		WC()->cart->empty_cart();
		WC()->customer->set_shipping_country( $country );
		WC()->customer->set_billing_country( $country );

		$product = new \WC_Product_Simple();
		$product->set_name( 'CFWC Tax Group Test' );
		$product->set_regular_price( (string) $price );
		$product->set_tax_status( 'none' );
		$product->update_meta_data( '_cfwc_country_of_origin', 'CN' );
		WC()->cart->add_to_cart( $product->save(), 1 );
		WC()->cart->calculate_totals();

		return WC()->cart;
	}

	/**
	 * Make the loader read the saved rules again.
	 */
	private function reset_calculator(): void {
		delete_transient( 'cfwc_rules_cache' );
		$property = new \ReflectionProperty( \CFWC_Loader::class, 'calculator' );
		$property->setAccessible( true );
		$property->setValue( \CFWC_Loader::instance(), new \CFWC_Calculator() );
	}

	/**
	 * Replace the calculated entries through the public filter.
	 *
	 * @param array $entries Label, amount, taxable flag and optional tax class of each entry.
	 */
	private function filter_entries( array $entries ): void {
		add_filter(
			'cfwc_calculated_fees',
			fn () => array_map( fn ( $entry ) => array_combine( array( 'label', 'amount', 'taxable', 'tax_class' ), array_pad( $entry, 4, '' ) ), $entries )
		);
	}

	/**
	 * Add a fee before the plugin does, as a renewal cart does with the fees of its order.
	 *
	 * @param string $name Fee name.
	 */
	private function restore_fee( string $name ): void {
		add_action( 'woocommerce_cart_calculate_fees', fn ( $cart ) => $cart->add_fee( $name, 40 ), 1 );
	}

	/**
	 * Duty 12% and VAT on duty 21% untaxed, handling 5 at the reduced rate.
	 *
	 * @return array
	 */
	private function mixed_rules(): array {
		$percentage = array(
			'type' => 'percentage',
			'rate' => 12,
		);
		$vat        = array(
			'type'          => 'percentage',
			'rate'          => 21,
			'base_includes' => array( 'duty0' ),
		);

		return array(
			array_merge( $this->flat_rule( 'Duty', 0, false ), $percentage ),
			array_merge( $this->flat_rule( 'VAT on goods', 0, false ), $vat ),
			$this->flat_rule( 'Handling', 5, true, 'reduced-rate' ),
		);
	}

	/**
	 * A flat rule.
	 *
	 * @param string $label     Label.
	 * @param float  $amount    Amount.
	 * @param bool   $taxable   Whether the rule is taxable.
	 * @param string $tax_class Tax class slug.
	 * @param string $country   Destination.
	 * @return array
	 */
	private function flat_rule( string $label, float $amount, bool $taxable, string $tax_class = '', string $country = 'DE' ): array {
		return array(
			'rule_id'          => strtolower( $label ) . (int) $taxable . $tax_class,
			'country'          => $country,
			'to_country'       => $country,
			'from_country'     => '',
			'match_type'       => 'all',
			'type'             => 'flat',
			'rate'             => 0,
			'amount'           => $amount,
			'label'            => $label,
			'taxable'          => $taxable,
			'tax_class'        => $tax_class,
			'valuation_method' => 'fob',
			'base_includes'    => array(),
			'stacking_mode'    => 'add',
			'priority'         => 0,
		);
	}

	/**
	 * Insert a tax rate.
	 *
	 * @param string $country   Country.
	 * @param string $rate      Rate.
	 * @param string $tax_class Tax class slug.
	 */
	private function insert_rate( string $country, string $rate, string $tax_class ): void {
		\WC_Tax::_insert_tax_rate(
			array(
				'tax_rate_country'  => $country,
				'tax_rate'          => $rate,
				'tax_rate_name'     => 'CFWC Test Tax',
				'tax_rate_priority' => 1,
				'tax_rate_order'    => 0,
				'tax_rate_class'    => $tax_class,
			)
		);
	}
}
