<?php
/**
 * Unit tests for the settings screen parts of CUSFEES-43.
 *
 * Covers the permanent notice about keeping rates current, which replaces
 * the old preset loader position, and the "From a removed preset" badge,
 * which re-checks each rule's signature when the screen renders.
 *
 * @package Customs_Fees_For_WooCommerce
 */

declare( strict_types=1 );

namespace WooCommerce\CustomsFees\Tests\Unit;

require_once dirname( __DIR__ ) . '/fixtures/legacy/class-cfwc-legacy-templates-1-3-8.php';

/**
 * @covers \CFWC_Legacy_Presets::render_rates_notice
 * @covers \CFWC_Legacy_Presets::get_legacy_rule_ids
 */
class Legacy_Preset_Settings_Test extends \WC_Unit_Test_Case {

	/**
	 * Set up test fixtures.
	 */
	public function setUp(): void {
		parent::setUp();
		remove_all_filters( 'cfwc_preset_templates' );
		delete_option( 'cfwc_rules' );
		delete_option( \CFWC_Legacy_Presets::SCANNED_OPTION );
		delete_option( \CFWC_Legacy_Presets::RESULT_OPTION );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Tear down test fixtures.
	 */
	public function tearDown(): void {
		remove_all_filters( 'cfwc_preset_templates' );
		remove_all_filters( 'cfwc_duty_guide_url' );
		delete_option( 'cfwc_rules' );
		delete_option( \CFWC_Legacy_Presets::SCANNED_OPTION );
		delete_option( \CFWC_Legacy_Presets::RESULT_OPTION );
		parent::tearDown();
	}

	/**
	 * Render the customs settings section as the settings screen does.
	 *
	 * @return string
	 */
	private function settings_html(): string {
		$method = new \ReflectionMethod( \CFWC_Settings::class, 'render_consolidated_section' );
		$method->setAccessible( true );
		ob_start();
		$method->invoke( new \CFWC_Settings() );
		return (string) ob_get_clean();
	}

	/**
	 * Add removed presets with the 1.3.8 code path and scan as an upgraded store.
	 *
	 * @param string ...$preset_ids Preset ids.
	 */
	private function upgraded_store_with( string ...$preset_ids ): void {
		$templates = new \CFWC_Legacy_Templates_1_3_8();
		foreach ( $preset_ids as $preset_id ) {
			$this->assertIsArray( $templates->apply_template( $preset_id, true ) );
		}
		\CFWC_Legacy_Presets::maybe_scan( '1.4.0' );
	}

	/**
	 * Every store sees the permanent notice with the official links and the guide.
	 */
	public function test_permanent_notice_shows_on_every_store(): void {
		$html = $this->settings_html();

		$this->assertStringContainsString( 'cfwc-rates-notice', $html );
		$this->assertStringContainsString( 'you are responsible for keeping them current', $html );
		$this->assertStringContainsString( 'href="https://hts.usitc.gov/"', $html );
		$this->assertStringContainsString( 'href="https://ustr.gov/"', $html );
		$this->assertStringContainsString( 'href="https://www.cbp.gov/trade"', $html );
		$this->assertStringContainsString( 'href="https://woocommerce.com/document/customs-fees/"', $html );
	}

	/**
	 * The permanent notice cannot be dismissed and stays where WordPress put it.
	 */
	public function test_permanent_notice_is_not_dismissible(): void {
		ob_start();
		\CFWC_Legacy_Presets::render_rates_notice();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'notice notice-info inline cfwc-rates-notice', $html );
		$this->assertStringNotContainsString( 'is-dismissible', $html );
		$this->assertStringNotContainsString( 'data-dismiss-key', $html );
	}

	/**
	 * The guide link in the permanent notice follows the filter.
	 */
	public function test_permanent_notice_uses_the_guide_filter(): void {
		add_filter(
			'cfwc_duty_guide_url',
			static function () {
				return 'https://example.com/duty-guide/';
			}
		);

		$this->assertStringContainsString( 'href="https://example.com/duty-guide/"', $this->settings_html() );
	}

	/**
	 * Matched rules get the badge; a manual rule does not.
	 */
	public function test_matched_rules_are_badged(): void {
		$this->upgraded_store_with( 'uk_vat' );
		$rules   = get_option( 'cfwc_rules' );
		$rules[] = array(
			'rule_id'      => 'manual_gb',
			'label'        => 'Manual GB duty',
			'from_country' => 'GB',
			'to_country'   => 'US',
			'type'         => 'percentage',
			'rate'         => 12.5,
		);
		update_option( 'cfwc_rules', $rules );

		$this->assertSame( 2, substr_count( $this->settings_html(), 'class="cfwc-legacy-preset-badge"' ) );
		$this->assertSame( array_column( array_slice( $rules, 0, 2 ), 'rule_id' ), \CFWC_Legacy_Presets::get_legacy_rule_ids() );
	}

	/**
	 * An edited rule loses the badge at the next render.
	 */
	public function test_edited_rule_loses_the_badge(): void {
		$this->upgraded_store_with( 'uk_vat' );
		$rules             = get_option( 'cfwc_rules' );
		$rules[0]['label'] = 'UK VAT (checked)';
		update_option( 'cfwc_rules', $rules );

		$this->assertSame( 1, substr_count( $this->settings_html(), 'class="cfwc-legacy-preset-badge"' ) );
		$this->assertSame( array( $rules[1]['rule_id'] ), \CFWC_Legacy_Presets::get_legacy_rule_ids() );
	}

	/**
	 * A third-party template applied after the scan gets no badge, even when it matches.
	 */
	public function test_third_party_template_after_scan_has_no_badge(): void {
		\CFWC_Legacy_Presets::maybe_scan( '1.4.0' );
		add_filter(
			'cfwc_preset_templates',
			static function ( $templates ) {
				$templates['acme_copy'] = array(
					'name'        => 'Acme copy of US General',
					'description' => 'Third-party template.',
					'rules'       => array(
						array(
							'to_country' => 'US',
							'match_type' => 'all',
							'type'       => 'percentage',
							'rate'       => 10,
							'label'      => 'US Tariff (General)',
						),
					),
				);
				return $templates;
			}
		);
		$this->assertIsArray( ( new \CFWC_Templates() )->apply_template( 'acme_copy', true ) );

		$this->assertStringNotContainsString( 'class="cfwc-legacy-preset-badge"', $this->settings_html() );
	}
}
