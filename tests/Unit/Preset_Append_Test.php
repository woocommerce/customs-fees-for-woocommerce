<?php
/**
 * Unit tests for compound-preset behavior in CFWC_Templates::apply_template().
 *
 * Covers CUSFEES-12 finding #1: appending a two-rule compound preset (duty +
 * tax-with-base_includes) to a store that already has a general rule for the
 * same destination silently drops the new rules, so the dependency that makes
 * the fix work is never added. The preset comes from the cfwc_preset_templates
 * filter, since the plugin ships no built-in presets.
 *
 * @package Customs_Fees_For_WooCommerce
 */

declare( strict_types=1 );

namespace WooCommerce\CustomsFees\Tests\Unit;

/**
 * @covers \CFWC_Templates::apply_template
 */
class Preset_Append_Test extends \WC_Unit_Test_Case {

	/**
	 * The System Under Test.
	 *
	 * @var \CFWC_Templates
	 */
	private $sut;

	/**
	 * Set up test fixtures.
	 */
	public function setUp(): void {
		parent::setUp();
		add_filter( 'cfwc_preset_templates', array( $this, 'add_compound_template' ) );
		$this->sut = new \CFWC_Templates();
		delete_option( 'cfwc_rules' );
	}

	/**
	 * Tear down test fixtures.
	 */
	public function tearDown(): void {
		remove_filter( 'cfwc_preset_templates', array( $this, 'add_compound_template' ) );
		delete_option( 'cfwc_rules' );
		parent::tearDown();
	}

	/**
	 * Add a compound tax and duty template through the filter.
	 *
	 * A tax rule whose base includes the duty rule, listed before that duty
	 * rule, both for Canada. This is the shape a third-party compound
	 * template has.
	 *
	 * @param array $templates Templates from earlier callbacks.
	 * @return array
	 */
	public function add_compound_template( $templates ): array {
		$templates['acme_ca_pair'] = array(
			'name'        => 'Acme CA Tax & Duty',
			'description' => 'Third-party tax and duty template.',
			'rules'       => array(
				array(
					'rule_id'          => 'acme_ca_tax',
					'country'          => 'CA',
					'origin_country'   => '',
					'type'             => 'percentage',
					'rate'             => 6,
					'amount'           => 0,
					'label'            => 'Acme CA Tax',
					'taxable'          => false,
					'tax_class'        => '',
					'valuation_method' => 'cif',
					'base_includes'    => array( 'acme_ca_duty' ),
				),
				array(
					'rule_id'          => 'acme_ca_duty',
					'country'          => 'CA',
					'origin_country'   => '',
					'type'             => 'percentage',
					'rate'             => 9,
					'amount'           => 0,
					'label'            => 'Acme CA Duty',
					'taxable'          => false,
					'tax_class'        => '',
					'valuation_method' => 'fob',
					'base_includes'    => array(),
				),
			),
		);
		return $templates;
	}

	/**
	 * Find a saved rule by its label.
	 *
	 * @param array  $rules Saved rules.
	 * @param string $label Label to match.
	 * @return array|null The matching rule, or null.
	 */
	private function find_by_label( array $rules, string $label ): ?array {
		foreach ( $rules as $rule ) {
			if ( isset( $rule['label'] ) && $label === $rule['label'] ) {
				return $rule;
			}
		}
		return null;
	}

	/**
	 * A pre-existing manual general rule for Canada (different rule_id than the preset).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function existing_ca_duty_rule(): array {
		return array(
			array(
				'rule_id'          => 'manual_uuid_123',
				'country'          => 'CA',
				'to_country'       => 'CA',
				'from_country'     => '',
				'match_type'       => 'all',
				'type'             => 'percentage',
				'rate'             => 9,
				'amount'           => 0,
				'label'            => 'Acme CA Duty',
				'taxable'          => false,
				'tax_class'        => '',
				'valuation_method' => 'inherit',
				'base_includes'    => array(),
				'stacking_mode'    => 'add',
				'priority'         => 0,
			),
		);
	}

	/**
	 * @testdox Appending the compound template to an empty store links the tax rule to the duty rule.
	 */
	public function test_append_to_empty_store_links_dependency(): void {
		$this->sut->apply_template( 'acme_ca_pair', true );

		$rules = get_option( 'cfwc_rules', array() );
		$tax   = $this->find_by_label( $rules, 'Acme CA Tax' );
		$duty  = $this->find_by_label( $rules, 'Acme CA Duty' );

		$this->assertNotNull( $duty, 'The duty rule should be added.' );
		$this->assertNotNull( $tax, 'The tax rule should be added.' );
		$this->assertContains(
			$duty['rule_id'],
			$tax['base_includes'],
			'The tax rule must depend on the duty rule so its base is CIF + Duty.'
		);
	}

	/**
	 * @testdox Appending the compound template over an existing general CA rule adds the tax rule and remaps its dependency.
	 *
	 * Regression coverage for CUSFEES-12 finding #1. Previously, the
	 * "conflicting general rules" dedup heuristic in apply_template() dropped
	 * any new general rule for a destination that already had one, regardless
	 * of label, silently discarding the tax rule and leaving the merchant
	 * non-compliant. The fix: detect duplicates by label and remap the tax
	 * rule's base_includes onto the existing duty rule's rule_id.
	 */
	public function test_append_over_existing_general_rule_preserves_dependency(): void {
		$existing = $this->existing_ca_duty_rule();
		update_option( 'cfwc_rules', $existing );

		$result = $this->sut->apply_template( 'acme_ca_pair', true );

		$this->assertIsArray( $result );
		$this->assertSame( 1, $result['added'], 'The tax rule should be added.' );
		$this->assertSame( 1, $result['duplicates'], 'Duty rule should be detected as the duplicate.' );

		$rules = get_option( 'cfwc_rules', array() );
		$tax   = $this->find_by_label( $rules, 'Acme CA Tax' );

		$this->assertCount( 2, $rules, 'Existing duty + new tax rule should be present.' );
		$this->assertNotNull( $tax, 'The tax rule should be added even when a duty rule already exists.' );
		$this->assertNotEmpty( $tax['base_includes'], 'The tax rule must keep a resolvable duty dependency.' );
		$this->assertSame(
			$existing[0]['rule_id'],
			$tax['base_includes'][0],
			'The tax rule base_includes must be remapped to the existing duty rule_id, not the template placeholder.'
		);
	}

	/**
	 * @testdox Same-label, different-country rule is not treated as a duplicate.
	 */
	public function test_append_does_not_dedup_across_countries(): void {
		update_option(
			'cfwc_rules',
			array(
				array(
					'rule_id'          => 'manual_us_duty',
					'country'          => 'US',
					'to_country'       => 'US',
					'from_country'     => '',
					'match_type'       => 'all',
					'type'             => 'percentage',
					'rate'             => 7,
					'amount'           => 0,
					'label'            => 'Acme CA Duty',
					'taxable'          => false,
					'tax_class'        => '',
					'valuation_method' => 'inherit',
					'base_includes'    => array(),
				),
			)
		);

		$result = $this->sut->apply_template( 'acme_ca_pair', true );

		$this->assertSame( 2, $result['added'], 'Both CA rules should be added; US rule with same label is irrelevant.' );
		$this->assertSame( 0, $result['duplicates'] );
	}

	/**
	 * @testdox Same-country, different-label general rule is not treated as a duplicate.
	 *
	 * Guards against re-introducing the over-broad "conflicting general
	 * rules" heuristic. Two general rules to the same destination with
	 * distinct labels are the whole point of compound presets.
	 */
	public function test_append_does_not_dedup_general_rules_by_country_alone(): void {
		update_option(
			'cfwc_rules',
			array(
				array(
					'rule_id'          => 'manual_ca_other',
					'country'          => 'CA',
					'to_country'       => 'CA',
					'from_country'     => '',
					'match_type'       => 'all',
					'type'             => 'percentage',
					'rate'             => 2,
					'amount'           => 0,
					'label'            => 'Some Other CA Fee',
					'taxable'          => false,
					'tax_class'        => '',
					'valuation_method' => 'inherit',
					'base_includes'    => array(),
				),
			)
		);

		$result = $this->sut->apply_template( 'acme_ca_pair', true );

		$this->assertSame( 2, $result['added'], 'Both preset rules should be added; existing rule has a different label.' );
		$this->assertSame( 0, $result['duplicates'] );
	}

	/**
	 * Saved rule_ids that collide with the template's duty rule, and the id
	 * the appended duty rule should get.
	 *
	 * @return array<string,array{0:string[],1:string}>
	 */
	public function colliding_rule_id_data(): array {
		return array(
			'id taken'               => array( array( 'acme_ca_duty' ), 'acme_ca_duty_2' ),
			'id and _2 suffix taken' => array( array( 'acme_ca_duty', 'acme_ca_duty_2' ), 'acme_ca_duty_3' ),
		);
	}

	/**
	 * @testdox Appending suffixes a colliding rule_id and remaps the dependency onto the new id.
	 *
	 * @dataProvider colliding_rule_id_data
	 *
	 * @param string[] $saved_ids   rule_ids of the saved rules.
	 * @param string   $expected_id rule_id the appended duty rule should get.
	 */
	public function test_append_suffixes_colliding_rule_id( array $saved_ids, string $expected_id ): void {
		$existing = array();
		foreach ( $saved_ids as $saved_id ) {
			$existing[] = array(
				'rule_id'       => $saved_id,
				'country'       => 'CA',
				'to_country'    => 'CA',
				'from_country'  => '',
				'match_type'    => 'all',
				'type'          => 'percentage',
				'rate'          => 2,
				'amount'        => 0,
				'label'         => 'Manual ' . $saved_id,
				'taxable'       => false,
				'tax_class'     => '',
				'base_includes' => array(),
			);
		}
		update_option( 'cfwc_rules', $existing );

		$result = $this->sut->apply_template( 'acme_ca_pair', true );

		$rules = get_option( 'cfwc_rules', array() );
		$tax   = $this->find_by_label( $rules, 'Acme CA Tax' );
		$duty  = $this->find_by_label( $rules, 'Acme CA Duty' );

		$this->assertSame( 2, $result['added'], 'Both template rules should be added; the saved rules have other labels.' );
		$this->assertSame( 0, $result['duplicates'], 'A rule_id collision is not a duplicate.' );
		$this->assertSame( $expected_id, $duty['rule_id'], 'The duty rule should get the next free rule_id suffix.' );
		$this->assertSame( array( $expected_id ), $tax['base_includes'], 'The tax rule should depend on the suffixed duty rule.' );
		$this->assertSame( $existing, array_slice( $rules, 0, count( $existing ) ), 'The saved rules should not change.' );
	}
}
