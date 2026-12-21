<?php
/**
 * Unit tests for the one-time notice about rules from removed presets.
 *
 * Covers CUSFEES-43: who sees the notice, the live count, the short
 * zero-match text, the guide link filter, and that dismissal and
 * reactivation do not bring it back.
 *
 * @package Customs_Fees_For_WooCommerce
 */

declare( strict_types=1 );

namespace WooCommerce\CustomsFees\Tests\Unit;

require_once dirname( __DIR__ ) . '/fixtures/legacy/class-cfwc-legacy-templates-1-3-8.php';

/**
 * @covers \CFWC_Legacy_Presets::maybe_show_notice
 * @covers \CFWC_Legacy_Presets::get_duty_guide_url
 */
class Legacy_Preset_Notice_Test extends \WC_Unit_Test_Case {

	/**
	 * Set up test fixtures.
	 */
	public function setUp(): void {
		parent::setUp();
		remove_all_filters( 'cfwc_preset_templates' );
		delete_option( 'cfwc_rules' );
		delete_option( \CFWC_Legacy_Presets::SCANNED_OPTION );
		delete_option( \CFWC_Legacy_Presets::RESULT_OPTION );
		delete_option( 'cfwc_dismissed_legacy_presets_notice' );
		$this->login_as( 'administrator' );
	}

	/**
	 * Tear down test fixtures.
	 */
	public function tearDown(): void {
		remove_all_filters( 'cfwc_duty_guide_url' );
		delete_option( 'cfwc_rules' );
		delete_option( \CFWC_Legacy_Presets::SCANNED_OPTION );
		delete_option( \CFWC_Legacy_Presets::RESULT_OPTION );
		delete_option( 'cfwc_dismissed_legacy_presets_notice' );
		parent::tearDown();
	}

	/**
	 * Log in as a new user with a role.
	 *
	 * @param string $role Role name.
	 */
	private function login_as( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	/**
	 * Add a removed preset with the 1.3.8 code path and scan as an upgraded store.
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
	 * Render the notice.
	 *
	 * @return string
	 */
	private function notice_html(): string {
		ob_start();
		\CFWC_Legacy_Presets::maybe_show_notice();
		return (string) ob_get_clean();
	}

	/**
	 * EU-27: one notice with the count 27 and both links.
	 */
	public function test_eu27_store_sees_one_notice_with_the_count(): void {
		$this->upgraded_store_with( 'eu_all_to_us' );

		$html = $this->notice_html();

		$this->assertSame( 1, substr_count( $html, '<div class="notice' ) );
		$this->assertStringContainsString( '27 of your rules appear to come from presets we no longer maintain', $html );
		$this->assertStringContainsString( esc_url( admin_url( 'admin.php?page=wc-settings&tab=tax&section=customs' ) ), $html );
		$this->assertStringContainsString( 'href="https://woocommerce.com/document/customs-fees/"', $html );
		$this->assertStringContainsString( 'data-dismiss-key="legacy_presets"', $html );
		$this->assertStringContainsString( 'is-dismissible', $html );
	}

	/**
	 * One matching rule uses the singular text.
	 */
	public function test_single_match_uses_singular_text(): void {
		$this->upgraded_store_with( 'us_general' );

		$this->assertStringContainsString( '1 of your rules appears to come from a preset we no longer maintain', $this->notice_html() );
	}

	/**
	 * The count is live: an edited or deleted rule no longer counts.
	 */
	public function test_count_is_computed_live(): void {
		$this->upgraded_store_with( 'eu_all_to_us' );
		$rules            = get_option( 'cfwc_rules' );
		$rules[0]['rate'] = 10;
		unset( $rules[1] );
		update_option( 'cfwc_rules', array_values( $rules ) );

		$this->assertStringContainsString( '25 of your rules appear', $this->notice_html() );
	}

	/**
	 * An upgraded store with no matches gets the short text.
	 */
	public function test_store_without_matches_gets_the_short_text(): void {
		\CFWC_Legacy_Presets::maybe_scan( '1.4.0' );

		$html = $this->notice_html();

		$this->assertStringContainsString( 'Customs Fees no longer ships rate presets. Your rules are unchanged.', $html );
		$this->assertStringNotContainsString( 'of your rules', $html );
	}

	/**
	 * Fresh install and failed scan: the notice check returns before it reads the result option.
	 */
	public function test_no_result_read_when_the_notice_can_never_show(): void {
		$reads = 0;
		add_filter(
			'pre_option_' . \CFWC_Legacy_Presets::RESULT_OPTION,
			static function ( $value ) use ( &$reads ) {
				++$reads;
				return $value;
			}
		);

		\CFWC_Legacy_Presets::maybe_scan( false );
		$reads = 0;
		$this->assertSame( '', $this->notice_html() );
		$this->assertSame( 0, $reads, 'Fresh install.' );

		delete_option( \CFWC_Legacy_Presets::SCANNED_OPTION );
		delete_option( 'cfwc_dismissed_legacy_presets_notice' );
		add_filter(
			'pre_option_cfwc_rules',
			static function () {
				throw new \RuntimeException( 'Simulated read failure' );
			}
		);
		\CFWC_Legacy_Presets::maybe_scan( '1.4.0' );
		remove_all_filters( 'pre_option_cfwc_rules' );
		$reads = 0;
		$this->assertSame( '', $this->notice_html() );
		$this->assertSame( 0, $reads, 'Failed scan.' );

		remove_all_filters( 'pre_option_' . \CFWC_Legacy_Presets::RESULT_OPTION );
	}

	/**
	 * When the scan found matches but none still match, no notice shows:
	 * "Your rules are unchanged" would be false.
	 */
	public function test_no_notice_when_all_matched_rules_were_edited_or_deleted(): void {
		$this->upgraded_store_with( 'uk_vat' );
		$rules             = get_option( 'cfwc_rules' );
		$rules[0]['label'] = 'UK VAT (checked)';
		unset( $rules[1] );
		update_option( 'cfwc_rules', array_values( $rules ) );

		$this->assertSame( '', $this->notice_html() );

		update_option( 'cfwc_rules', array() );
		$this->assertSame( '', $this->notice_html() );
	}

	/**
	 * The cached live matches follow a change to cfwc_rules in the same request.
	 */
	public function test_live_matches_follow_a_save_in_the_same_request(): void {
		$this->upgraded_store_with( 'uk_vat' );
		$this->assertCount( 2, \CFWC_Legacy_Presets::get_live_matches() );

		$rules            = get_option( 'cfwc_rules' );
		$rules[0]['rate'] = 21;
		update_option( 'cfwc_rules', $rules );
		$this->assertCount( 1, \CFWC_Legacy_Presets::get_live_matches() );

		delete_option( 'cfwc_rules' );
		add_option( 'cfwc_rules', array( $rules[1] ) );
		$this->assertCount( 1, \CFWC_Legacy_Presets::get_live_matches() );
		$this->assertCount( 0, \CFWC_Legacy_Presets::get_live_matches( array() ), 'Explicit rules are not cached.' );
	}

	/**
	 * A shop manager sees the notice; a user without manage_woocommerce does not.
	 */
	public function test_only_users_who_manage_woocommerce_see_it(): void {
		$this->upgraded_store_with( 'us_general' );

		$this->login_as( 'shop_manager' );
		$this->assertStringContainsString( 'cfwc-legacy-presets-notice', $this->notice_html() );

		$this->login_as( 'editor' );
		$this->assertSame( '', $this->notice_html() );
	}

	/**
	 * Hidden once dismissed, also after deactivating and activating the plugin.
	 */
	public function test_dismissal_survives_reactivation(): void {
		$this->upgraded_store_with( 'us_general' );
		update_option( 'cfwc_dismissed_legacy_presets_notice', true );
		$this->assertSame( '', $this->notice_html() );

		\Customs_Fees_WooCommerce::deactivate();
		\Customs_Fees_WooCommerce::activate();
		\Customs_Fees_WooCommerce::instance()->maybe_activate();
		\Customs_Fees_WooCommerce::instance()->maybe_run_migrations();

		$this->assertSame( '', $this->notice_html() );
		$this->assertCount( 1, get_option( \CFWC_Legacy_Presets::RESULT_OPTION )['rules'] );
	}

	/**
	 * No notice on a fresh install, before the scan, or after a failed scan.
	 */
	public function test_no_notice_without_a_usable_result(): void {
		$this->assertSame( '', $this->notice_html(), 'Before the scan.' );

		\CFWC_Legacy_Presets::maybe_scan( false );
		$this->assertSame( '', $this->notice_html(), 'Fresh install.' );

		update_option(
			\CFWC_Legacy_Presets::RESULT_OPTION,
			array(
				'error' => 'Simulated',
				'rules' => array(),
			),
			false
		);
		$this->assertSame( '', $this->notice_html(), 'Failed scan.' );
	}

	/**
	 * The guide URL can be filtered; an unusable value falls back to the default.
	 */
	public function test_duty_guide_url_filter(): void {
		$this->assertSame( 'https://woocommerce.com/document/customs-fees/', \CFWC_Legacy_Presets::get_duty_guide_url() );

		add_filter(
			'cfwc_duty_guide_url',
			static function () {
				return 'https://example.com/duty-guide/';
			}
		);
		$this->assertSame( 'https://example.com/duty-guide/', \CFWC_Legacy_Presets::get_duty_guide_url() );

		remove_all_filters( 'cfwc_duty_guide_url' );
		add_filter(
			'cfwc_duty_guide_url',
			static function () {
				return array( 'not a url' );
			}
		);
		$this->assertSame( 'https://woocommerce.com/document/customs-fees/', \CFWC_Legacy_Presets::get_duty_guide_url() );

		remove_all_filters( 'cfwc_duty_guide_url' );
		add_filter( 'cfwc_duty_guide_url', '__return_empty_string' );
		$this->assertSame( 'https://woocommerce.com/document/customs-fees/', \CFWC_Legacy_Presets::get_duty_guide_url() );

		remove_all_filters( 'cfwc_duty_guide_url' );
		add_filter(
			'cfwc_duty_guide_url',
			static function () {
				return 'javascript:alert(1)';
			}
		);
		$this->assertSame( 'https://woocommerce.com/document/customs-fees/', \CFWC_Legacy_Presets::get_duty_guide_url() );
	}
}
