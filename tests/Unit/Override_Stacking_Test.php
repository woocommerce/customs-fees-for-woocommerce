<?php
/**
 * Unit tests for the override stacking mode.
 *
 * Covers CUSFEES-51: an override rule replaces matching rules with a lower or
 * equal priority, keeps rules with a higher priority, and an exclusive rule
 * still wins over everything.
 *
 * @package Customs_Fees_For_WooCommerce
 */

declare( strict_types=1 );

namespace WooCommerce\CustomsFees\Tests\Unit;

/**
 * @covers \CFWC_Rule_Matcher::find_matching_rules
 */
class Override_Stacking_Test extends \WC_Unit_Test_Case {

	/**
	 * Build a rule for Australia. Fields set to null are left out.
	 *
	 * @param string $id        Rule ID.
	 * @param mixed  $stacking  Stacking mode, or null for a rule without one.
	 * @param mixed  $priority  Priority, or null for a rule without one.
	 * @param array  $overrides Other fields to set.
	 * @return array Rule data.
	 */
	private static function rule( string $id, $stacking, $priority, array $overrides = array() ): array {
		$rule = array_merge(
			array(
				'rule_id'       => $id,
				'label'         => $id,
				'country'       => 'AU',
				'to_country'    => 'AU',
				'from_country'  => '',
				'match_type'    => 'all',
				'type'          => 'percentage',
				'rate'          => 10,
				'stacking_mode' => $stacking,
				'priority'      => $priority,
			),
			$overrides
		);

		return array_filter(
			$rule,
			static function ( $value ) {
				return null !== $value;
			}
		);
	}

	/**
	 * Rule sets and the rules that apply, in order.
	 *
	 * @return array<string,array{0:array,1:array<int,string>}>
	 */
	public function rule_sets(): array {
		$from_china = array( 'from_country' => 'CN' );

		return array(
			'lower priority is replaced'                  => array(
				array( self::rule( 'general', 'add', 1 ), self::rule( 'ovr', 'override', 20 ) ),
				array( 'ovr' ),
			),
			'higher priority is kept'                     => array(
				array( self::rule( 'general', 'add', 20 ), self::rule( 'ovr', 'override', 1 ) ),
				array( 'general', 'ovr' ),
			),
			'higher is kept and lower is replaced'        => array(
				array( self::rule( 'low', 'add', 10 ), self::rule( 'ovr', 'override', 20 ), self::rule( 'high', 'add', 30 ) ),
				array( 'high', 'ovr' ),
			),
			'equal priority, override saved last'         => array(
				array( self::rule( 'general', 'add', 0 ), self::rule( 'ovr', 'override', 0, $from_china ) ),
				array( 'ovr' ),
			),
			'equal priority, override saved first'        => array(
				array( self::rule( 'ovr', 'override', 0, $from_china ), self::rule( 'general', 'add', 0 ) ),
				array( 'ovr' ),
			),
			'equal priority, more specific add rule'      => array(
				array( self::rule( 'specific', 'add', 5, array( 'category_ids' => array( 1 ) ) ), self::rule( 'ovr', 'override', 5 ) ),
				array( 'ovr' ),
			),
			'two overrides, equal priority: saved first wins' => array(
				array( self::rule( 'first', 'override', 5 ), self::rule( 'second', 'override', 5 ) ),
				array( 'first' ),
			),
			'two overrides, equal priority: more specific wins' => array(
				array( self::rule( 'general', 'override', 5 ), self::rule( 'specific', 'override', 5, array( 'category_ids' => array( 1 ) ) ) ),
				array( 'specific' ),
			),
			'two overrides, equal priority: the origin does not count, saved first wins' => array(
				array( self::rule( 'any origin', 'override', 0 ), self::rule( 'from China', 'override', 0, $from_china ) ),
				array( 'any origin' ),
			),
			'docs example: three overrides, highest wins' => array(
				array( self::rule( 'one', 'override', 1 ), self::rule( 'ten', 'override', 10 ), self::rule( 'thirty', 'override', 30 ) ),
				array( 'thirty' ),
			),
			'exclusive below an override still wins'      => array(
				array( self::rule( 'ovr', 'override', 20 ), self::rule( 'excl', 'exclusive', 10 ) ),
				array( 'excl' ),
			),
			'exclusive above an override still wins'      => array(
				array( self::rule( 'excl', 'exclusive', 20 ), self::rule( 'ovr', 'override', 10 ) ),
				array( 'excl' ),
			),
			'no stacking mode counts as add'              => array(
				array( self::rule( 'low', null, 1 ), self::rule( 'ovr', 'override', 5 ), self::rule( 'high', null, 9 ) ),
				array( 'high', 'ovr' ),
			),
			'no priority counts as 0'                     => array(
				array( self::rule( 'ovr', 'override', null ), self::rule( 'zero', 'add', 0 ), self::rule( 'one', 'add', 1 ) ),
				array( 'one', 'ovr' ),
			),
			'string priorities compare as numbers'        => array(
				array( self::rule( 'nine', 'add', '9' ), self::rule( 'ovr', 'override', '10' ), self::rule( 'hundred', 'add', '100' ) ),
				array( 'hundred', 'ovr' ),
			),
			'string and number priorities can be equal'   => array(
				array( self::rule( 'general', 'add', '5' ), self::rule( 'ovr', 'override', 5 ) ),
				array( 'ovr' ),
			),
			'add rules all apply'                         => array(
				array( self::rule( 'one', 'add', 1 ), self::rule( 'two', 'add', 2 ) ),
				array( 'two', 'one' ),
			),
		);
	}

	/**
	 * @testdox Override stacking: $_dataName
	 *
	 * @dataProvider rule_sets
	 *
	 * @param array $rules    Saved rules.
	 * @param array $expected IDs of the rules that apply.
	 */
	public function test_rules_that_apply( array $rules, array $expected ): void {
		$matcher = new \CFWC_Rule_Matcher();
		$applied = wp_list_pluck( $matcher->find_matching_rules( new \WC_Product_Simple(), 'CN', 'AU', $rules ), 'rule_id' );

		$this->assertSame( $expected, $applied );
		$this->assertEqualsCanonicalizing(
			array_values( array_diff( wp_list_pluck( $rules, 'rule_id' ), $expected ) ),
			$matcher->get_last_stacking_dropped(),
			'Every other rule must be recorded as dropped.'
		);
	}

	/**
	 * @testdox A category override with a higher priority replaces the general rule at the cart.
	 */
	public function test_category_override_replaces_general_rule_at_the_cart(): void {
		$category = wp_insert_term( 'Electronics', 'product_cat' );
		$product  = new \WC_Product_Simple();
		$product->set_name( 'Radio' );
		$product->set_regular_price( '50' );
		$product->set_category_ids( array( $category['term_id'] ) );
		$product->update_meta_data( '_cfwc_country_of_origin', 'CN' );
		$product->save();

		update_option(
			'cfwc_rules',
			array(
				self::rule( 'AU General', 'add', 1 ),
				self::rule(
					'AU Electronics',
					'override',
					20,
					array(
						'rate'         => 5,
						'match_type'   => 'category',
						'category_ids' => array( $category['term_id'] ),
					)
				),
			)
		);
		if ( null === WC()->cart ) {
			wc_load_cart();
		}
		WC()->cart->empty_cart();
		WC()->customer->set_shipping_country( 'AU' );
		WC()->cart->add_to_cart( $product->get_id() );
		WC()->cart->calculate_totals();

		$fees = ( new \CFWC_Calculator() )->calculate_fees( WC()->cart );
		WC()->cart->empty_cart();
		delete_option( 'cfwc_rules' );

		$this->assertSame( array( 'AU Electronics (5%)' ), wp_list_pluck( $fees, 'label' ) );
		$this->assertEqualsWithDelta( 2.50, $fees[0]['amount'], 0.001 );
	}
}
