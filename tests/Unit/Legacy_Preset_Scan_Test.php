<?php
/**
 * Unit tests for the one-shot scan for rules that came from removed presets.
 *
 * Covers CUSFEES-43. Rules are added with the real 1.3.8 or 1.2.1
 * apply_template() (the vendored classes) and, where a test needs the saved shape, sent through
 * the settings save path, so both stored row shapes are exercised.
 *
 * @package Customs_Fees_For_WooCommerce
 */

declare( strict_types=1 );

namespace WooCommerce\CustomsFees\Tests\Unit;

require_once dirname( __DIR__ ) . '/fixtures/legacy/class-cfwc-legacy-templates-1-3-8.php';
require_once dirname( __DIR__ ) . '/fixtures/legacy/class-cfwc-legacy-templates-1-2-1.php';

/**
 * @covers \CFWC_Legacy_Presets
 * @covers \Customs_Fees_WooCommerce::maybe_run_migrations
 */
class Legacy_Preset_Scan_Test extends \WC_Unit_Test_Case {

	/**
	 * Set up test fixtures.
	 */
	public function setUp(): void {
		parent::setUp();
		remove_all_filters( 'cfwc_preset_templates' );
		delete_option( 'cfwc_rules' );
		delete_option( \CFWC_Legacy_Presets::SCANNED_OPTION );
		delete_option( \CFWC_Legacy_Presets::RESULT_OPTION );
		delete_option( \CFWC_Legacy_Presets::DISMISSED_OPTION );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Tear down test fixtures.
	 */
	public function tearDown(): void {
		remove_all_filters( 'cfwc_preset_templates' );
		remove_all_filters( 'pre_option_cfwc_rules' );
		remove_all_filters( 'pre_update_option_cfwc_rules' );
		remove_all_filters( 'pre_update_option_' . \CFWC_Legacy_Presets::RESULT_OPTION );
		delete_option( 'cfwc_rules' );
		delete_option( \CFWC_Legacy_Presets::SCANNED_OPTION );
		delete_option( \CFWC_Legacy_Presets::RESULT_OPTION );
		delete_option( \CFWC_Legacy_Presets::DISMISSED_OPTION );
		unset( $_POST['cfwc_rules'] );
		parent::tearDown();
	}

	/**
	 * Add a removed preset with the 1.3.8 code path, as a merchant did.
	 *
	 * @param string $preset_id Preset id in the 1.3.8 catalogue.
	 */
	private function apply_legacy_preset( string $preset_id ): void {
		$templates = new \CFWC_Legacy_Templates_1_3_8();
		$this->assertIsArray( $templates->apply_template( $preset_id, true ) );
	}

	/**
	 * Send the stored rules through the settings save path (the saved shape).
	 *
	 * @param array|null $rules Rules to post, or null for the stored rules.
	 */
	private function save_through_settings( ?array $rules = null ): void {
		$_POST['cfwc_rules'] = wp_slash( wp_json_encode( null === $rules ? get_option( 'cfwc_rules', array() ) : $rules ) );
		$method              = new \ReflectionMethod( \CFWC_Settings::class, 'save_rules' );
		$method->setAccessible( true );
		$method->invoke( new \CFWC_Settings() );
		unset( $_POST['cfwc_rules'] );
	}

	/**
	 * The China to US rules as 1.1.9 stored them: the 1.2.1 rules without the per-rule valuation fields.
	 *
	 * @return array
	 */
	private function release_119_rules(): array {
		$rules = array();
		foreach ( ( new \CFWC_Legacy_Templates_1_2_1() )->get_templates()['china_to_us']['rules'] as $rule ) {
			unset( $rule['rule_id'], $rule['valuation_method'], $rule['base_includes'] );
			$rules[] = $rule;
		}
		return $rules;
	}

	/**
	 * Run the scan as an upgraded store would.
	 *
	 * @return array The stored result.
	 */
	private function scan(): array {
		\CFWC_Legacy_Presets::maybe_scan( '1.4.0' );
		$result = get_option( \CFWC_Legacy_Presets::RESULT_OPTION );
		$this->assertIsArray( $result );
		return $result;
	}

	/**
	 * Find the stored rule with a label.
	 *
	 * @param string $label Rule label.
	 * @return array
	 */
	private function rule_by_label( string $label ): array {
		foreach ( get_option( 'cfwc_rules', array() ) as $rule ) {
			if ( $label === $rule['label'] ) {
				return $rule;
			}
		}
		$this->fail( "No rule labelled {$label}." );
	}

	/**
	 * Replace one stored rule's fields.
	 *
	 * @param string $label  Label of the rule to change.
	 * @param array  $fields Fields to set.
	 */
	private function edit_rule( string $label, array $fields ): void {
		$rules = get_option( 'cfwc_rules', array() );
		foreach ( $rules as $index => $rule ) {
			if ( $label === $rule['label'] ) {
				$rules[ $index ] = array_merge( $rule, $fields );
			}
		}
		update_option( 'cfwc_rules', $rules );
	}

	/**
	 * EU-27 added but never saved: 27 matches.
	 */
	public function test_eu27_import_shape_is_flagged_27_times(): void {
		$this->apply_legacy_preset( 'eu_all_to_us' );

		$result = $this->scan();

		$this->assertCount( 27, $result['rules'] );
		$this->assertSame( array( 'EU to US Import Tariffs (2025 Agreement)' ), reset( $result['rules'] )['presets'] );
		$this->assertFalse( $result['fresh_install'] );
		$this->assertSame( CFWC_VERSION, $result['version'] );
		$this->assertIsInt( $result['scanned_at'] );
	}

	/**
	 * EU-27 after a settings save (the saved shape): still 27 matches.
	 */
	public function test_eu27_saved_shape_is_flagged_27_times(): void {
		$this->apply_legacy_preset( 'eu_all_to_us' );
		$this->save_through_settings();

		$this->assertCount( 27, $this->scan()['rules'] );
	}

	/**
	 * Every one of the 87 rules matches in both shapes, legacy country keys included.
	 */
	public function test_every_preset_rule_matches_in_both_shapes(): void {
		$templates = new \CFWC_Legacy_Templates_1_3_8();
		foreach ( array_keys( $templates->get_templates() ) as $preset_id ) {
			// Replace mode stores the rules as declared, legacy country keys included.
			$this->assertIsArray( $templates->apply_template( $preset_id, false ) );
			$raw_rules = get_option( 'cfwc_rules' );
			$matches   = \CFWC_Legacy_Presets::find_matches( $raw_rules );
			$this->assertCount( count( $raw_rules ), $matches, "Import shape of {$preset_id}." );

			$this->save_through_settings();
			$saved_rules = get_option( 'cfwc_rules' );
			$this->assertCount( count( $saved_rules ), \CFWC_Legacy_Presets::find_matches( $saved_rules ), "Saved shape of {$preset_id}." );
			delete_option( 'cfwc_rules' );
		}
	}

	/**
	 * The 1.2.1 China preset, added with the 1.2.1 code: all 15 rules match on the first scan.
	 */
	public function test_release_121_china_preset_is_fully_flagged(): void {
		$templates = new \CFWC_Legacy_Templates_1_2_1();
		$this->assertIsArray( $templates->apply_template( 'china_to_us', true ) );
		$this->assertCount( 15, get_option( 'cfwc_rules' ) );

		$result = $this->scan();

		$this->assertCount( 15, $result['rules'] );
		$this->assertSame(
			array( 'China to US Import Tariffs (2025)' ),
			$result['rules'][ $this->rule_by_label( 'China Apparel (Section 301 + Fentanyl)' )['rule_id'] ]['presets']
		);
	}

	/**
	 * Every rule of the 1.2.1 presets matches in both shapes.
	 */
	public function test_every_release_121_preset_rule_matches_in_both_shapes(): void {
		$templates = new \CFWC_Legacy_Templates_1_2_1();
		foreach ( array_keys( $templates->get_templates() ) as $preset_id ) {
			$this->assertIsArray( $templates->apply_template( $preset_id, false ) );
			$raw_rules = get_option( 'cfwc_rules' );
			$this->assertCount( count( $raw_rules ), \CFWC_Legacy_Presets::find_matches( $raw_rules ), "Import shape of {$preset_id}." );

			$this->save_through_settings();
			$saved_rules = get_option( 'cfwc_rules' );
			$this->assertCount( count( $saved_rules ), \CFWC_Legacy_Presets::find_matches( $saved_rules ), "Saved shape of {$preset_id}." );
			delete_option( 'cfwc_rules' );
		}
	}

	/**
	 * A label with an ampersand matches in both shapes and when stored encoded.
	 */
	public function test_ampersand_label_matches_in_both_shapes(): void {
		$this->apply_legacy_preset( 'china_to_us' );
		$import_rule = $this->rule_by_label( 'China Toys & Games' );
		$this->assertNotSame( '', \CFWC_Legacy_Presets::signature_key( $import_rule ) );
		$this->assertArrayHasKey( $import_rule['rule_id'], \CFWC_Legacy_Presets::find_matches( array( $import_rule ) ) );

		$this->save_through_settings();
		$saved_rule = $this->rule_by_label( 'China Toys & Games' );
		$this->assertArrayHasKey( $saved_rule['rule_id'], \CFWC_Legacy_Presets::find_matches( array( $saved_rule ) ) );

		$encoded          = $saved_rule;
		$encoded['label'] = 'China Toys &amp; Games';
		$this->assertArrayHasKey( $encoded['rule_id'], \CFWC_Legacy_Presets::find_matches( array( $encoded ) ) );
	}

	/**
	 * An edited label or rate is no longer a preset rule.
	 */
	public function test_edited_label_or_rate_is_not_flagged(): void {
		$this->apply_legacy_preset( 'eu_all_to_us' );
		$this->edit_rule( 'US-EU Tariff (Germany)', array( 'label' => 'Germany duty (checked 2026)' ) );
		$this->edit_rule( 'US-EU Tariff (France)', array( 'rate' => 14.9 ) );
		$this->save_through_settings();

		$result = $this->scan();

		$this->assertCount( 25, $result['rules'] );
		$this->assertArrayNotHasKey( $this->rule_by_label( 'Germany duty (checked 2026)' )['rule_id'], $result['rules'] );
		$this->assertArrayNotHasKey( $this->rule_by_label( 'US-EU Tariff (France)' )['rule_id'], $result['rules'] );
	}

	/**
	 * A manual rule equal to a preset rule is flagged; the rate type does not matter.
	 */
	public function test_manual_rule_equal_to_a_preset_rule_is_flagged(): void {
		$this->save_through_settings(
			array(
				array(
					'label'        => 'US Tariff (Switzerland)',
					'from_country' => 'CH',
					'to_country'   => 'US',
					'type'         => 'percentage',
					'rate'         => '39',
					'match_type'   => 'all',
				),
				array(
					'label'        => 'Manual GB duty',
					'from_country' => 'GB',
					'to_country'   => 'US',
					'type'         => 'percentage',
					'rate'         => '12.5',
					'match_type'   => 'all',
				),
			)
		);

		$result = $this->scan();

		$this->assertCount( 1, $result['rules'] );
		$presets = reset( $result['rules'] )['presets'];
		sort( $presets );
		// The same rule shipped in two presets.
		$this->assertSame( array( 'Switzerland to US (39%)', 'US High Tariff Countries (30%+)' ), $presets );
	}

	/**
	 * Empty country fields fall back to the legacy keys; a decimal rate stored as text matches.
	 */
	public function test_legacy_country_keys_and_decimal_rates_match(): void {
		$rules = array(
			array(
				'rule_id'        => 'legacy_to',
				'from_country'   => 'DE',
				'to_country'     => '',
				'country'        => 'US',
				'origin_country' => '',
				'label'          => 'US-EU Tariff (Germany)',
				'type'           => 'percentage',
				'rate'           => 15,
				'match_type'     => 'all',
			),
			array(
				'rule_id'         => 'legacy_from',
				'from_country'    => '',
				'origin_country'  => 'CN',
				'to_country'      => 'US',
				'label'           => 'China Electric Vehicles (Section 301)',
				'type'            => 'percentage',
				'rate'            => '102.50',
				'hs_code_pattern' => '8703.80*',
				'match_type'      => 'hs_code',
			),
		);

		$this->assertSame( array( 'legacy_to', 'legacy_from' ), array_keys( \CFWC_Legacy_Presets::find_matches( $rules ) ) );
	}

	/**
	 * Requests after the scan never load the signature table.
	 */
	public function test_signature_table_is_not_loaded_after_the_scan(): void {
		$this->scan();
		$property = new \ReflectionProperty( \CFWC_Legacy_Presets::class, 'signatures' );
		$property->setAccessible( true );
		$property->setValue( null, null );

		\Customs_Fees_WooCommerce::instance()->maybe_run_migrations();

		$this->assertNull( $property->getValue() );
	}

	/**
	 * HS patterns are split, trimmed and joined again; order still counts.
	 */
	public function test_hs_pattern_is_trimmed_but_not_reordered(): void {
		$this->apply_legacy_preset( 'china_to_us' );
		$this->edit_rule( 'China Apparel (Section 301)', array( 'hs_code_pattern' => ' 61* , 62* ' ) );
		$this->edit_rule( 'China Solar/Semiconductors (50%)', array( 'hs_code_pattern' => '8542*,8541*' ) );

		$result = $this->scan();

		$this->assertArrayHasKey( $this->rule_by_label( 'China Apparel (Section 301)' )['rule_id'], $result['rules'] );
		$this->assertArrayNotHasKey( $this->rule_by_label( 'China Solar/Semiconductors (50%)' )['rule_id'], $result['rules'] );
		$this->assertCount( 15, $result['rules'] );
	}

	/**
	 * A rule from a third-party template is not flagged.
	 */
	public function test_third_party_template_rule_is_not_flagged(): void {
		add_filter(
			'cfwc_preset_templates',
			static function ( $templates ) {
				$templates['acme_mx'] = array(
					'name'        => 'Acme Mexico Duty',
					'description' => 'Third-party template.',
					'rules'       => array(
						array(
							'country'        => 'MX',
							'origin_country' => '',
							'type'           => 'percentage',
							'rate'           => 16,
							'label'          => 'Acme MX Duty',
						),
					),
				);
				return $templates;
			}
		);
		$this->assertIsArray( ( new \CFWC_Templates() )->apply_template( 'acme_mx', true ) );

		$this->assertSame( array(), $this->scan()['rules'] );
	}

	/**
	 * A store with no rules gets an empty result and no error.
	 */
	public function test_zero_rules_store_gets_an_empty_result(): void {
		$result = $this->scan();

		$this->assertSame( array(), $result['rules'] );
		$this->assertFalse( $result['fresh_install'] );
		$this->assertArrayNotHasKey( 'error', $result );
	}

	/**
	 * A fresh install (no cfwc_version before this request and no rules) is recorded but not scanned.
	 */
	public function test_fresh_install_is_not_scanned(): void {
		\CFWC_Legacy_Presets::maybe_scan( false );
		$result = get_option( \CFWC_Legacy_Presets::RESULT_OPTION );

		$this->assertTrue( $result['fresh_install'] );
		$this->assertSame( array(), $result['rules'] );
		$this->assertSame( '1', (string) get_option( \CFWC_Legacy_Presets::SCANNED_OPTION ) );
		$this->assertTrue( (bool) get_option( \CFWC_Legacy_Presets::DISMISSED_OPTION ), 'A fresh install never sees the notice.' );
		$this->assertDismissalIsAutoloaded();
	}

	/**
	 * No stored version but preset rules (a subsite network-activated on 1.0.0 to 1.1.9): scanned, not dismissed.
	 */
	public function test_missing_version_with_rules_is_scanned(): void {
		$this->apply_legacy_preset( 'us_general' );

		\CFWC_Legacy_Presets::maybe_scan( false );
		$result = get_option( \CFWC_Legacy_Presets::RESULT_OPTION );

		$this->assertFalse( $result['fresh_install'] );
		$this->assertCount( 1, $result['rules'] );
		$this->assertFalse( get_option( \CFWC_Legacy_Presets::DISMISSED_OPTION ) );
		$this->assertStringContainsString( '1 of your rules appears', $this->notice_html() );
	}

	/**
	 * Make every write of the scan result fail.
	 */
	private function fail_result_write(): void {
		// Returning the old value makes update_option() write nothing and return false.
		add_filter(
			'pre_update_option_' . \CFWC_Legacy_Presets::RESULT_OPTION,
			static function ( $value, $old_value ) {
				unset( $value );
				return $old_value;
			},
			10,
			2
		);
	}

	/**
	 * When the result cannot be stored, the flag is removed and the next request scans again.
	 */
	public function test_failed_result_write_lets_the_next_request_scan(): void {
		$this->apply_legacy_preset( 'us_general' );
		$this->fail_result_write();

		\CFWC_Legacy_Presets::maybe_scan( '1.4.0' );
		remove_all_filters( 'pre_update_option_' . \CFWC_Legacy_Presets::RESULT_OPTION );

		$this->assertFalse( get_option( \CFWC_Legacy_Presets::RESULT_OPTION ) );
		$this->assertFalse( get_option( \CFWC_Legacy_Presets::SCANNED_OPTION ) );
		$this->assertFalse( get_option( \CFWC_Legacy_Presets::DISMISSED_OPTION ) );

		\CFWC_Legacy_Presets::maybe_scan( '1.4.0' );

		$this->assertCount( 1, get_option( \CFWC_Legacy_Presets::RESULT_OPTION )['rules'] );
		$this->assertSame( '1', (string) get_option( \CFWC_Legacy_Presets::SCANNED_OPTION ) );
	}

	/**
	 * A result that cannot be stored is logged.
	 */
	public function test_failed_result_write_is_logged(): void {
		$logger = $this->createMock( \WC_Logger_Interface::class );
		$logger->expects( $this->once() )
			->method( 'error' )
			->with( $this->stringContains( 'Legacy preset scan' ), array( 'source' => 'customs-fees' ) );
		$use_mock = static function () use ( $logger ) {
			return $logger;
		};
		add_filter( 'woocommerce_logging_class', $use_mock );
		$this->fail_result_write();

		\CFWC_Legacy_Presets::maybe_scan( '1.4.0' );
		remove_filter( 'woocommerce_logging_class', $use_mock );
	}

	/**
	 * Whether the plugin was activated just before the first request.
	 *
	 * @return array<string,array{0:bool}>
	 */
	public function activation_data(): array {
		return array(
			'activation pending'    => array( true ),
			'no activation pending' => array( false ),
		);
	}

	/**
	 * A fresh install whose first result write fails is still a fresh install on the next request.
	 *
	 * @dataProvider activation_data
	 *
	 * @param bool $activated Whether cfwc_activated is set.
	 */
	public function test_fresh_install_survives_a_failed_result_write( bool $activated ): void {
		$plugin = \Customs_Fees_WooCommerce::instance();
		delete_option( 'cfwc_version' );
		delete_option( 'cfwc_activated' );
		if ( $activated ) {
			\Customs_Fees_WooCommerce::activate();
		}

		// First admin request: init, then admin_init.
		$this->fail_result_write();
		$plugin->maybe_run_migrations();
		$plugin->maybe_activate();
		remove_all_filters( 'pre_update_option_' . \CFWC_Legacy_Presets::RESULT_OPTION );

		$this->assertFalse( get_option( \CFWC_Legacy_Presets::RESULT_OPTION ) );
		$this->assertFalse( get_option( 'cfwc_activated' ) );

		// Second admin request.
		$plugin->maybe_run_migrations();
		$plugin->maybe_activate();

		$this->assertTrue( get_option( \CFWC_Legacy_Presets::RESULT_OPTION )['fresh_install'] );
		$this->assertSame( '', $this->notice_html() );
		$this->assertSame( CFWC_VERSION, get_option( 'cfwc_version' ), 'The version is stored once the scan is recorded.' );
	}

	/**
	 * A failed result write holds back the version only on a fresh install.
	 */
	public function test_failed_result_write_keeps_the_version_bump_on_other_stores(): void {
		$this->apply_legacy_preset( 'us_general' );
		$this->fail_result_write();

		foreach ( array( '1.4.0', false ) as $previous_version ) {
			delete_option( 'cfwc_version' );
			if ( $previous_version ) {
				update_option( 'cfwc_version', $previous_version );
			}
			\Customs_Fees_WooCommerce::instance()->maybe_run_migrations();
			$this->assertSame( CFWC_VERSION, get_option( 'cfwc_version' ) );
		}
		remove_all_filters( 'pre_update_option_' . \CFWC_Legacy_Presets::RESULT_OPTION );

		\Customs_Fees_WooCommerce::instance()->maybe_run_migrations();
		$result = get_option( \CFWC_Legacy_Presets::RESULT_OPTION );

		$this->assertFalse( $result['fresh_install'] );
		$this->assertCount( 1, $result['rules'] );
	}

	/**
	 * Render the one-time notice.
	 *
	 * @return string
	 */
	private function notice_html(): string {
		ob_start();
		\CFWC_Legacy_Presets::maybe_show_notice();
		return (string) ob_get_clean();
	}

	/**
	 * Stores that can see the notice are not marked dismissed by the scan.
	 */
	public function test_scan_does_not_dismiss_the_notice_on_an_upgraded_store(): void {
		$this->scan();
		$this->assertFalse( get_option( \CFWC_Legacy_Presets::DISMISSED_OPTION ), 'No matches: the short notice shows.' );

		delete_option( \CFWC_Legacy_Presets::SCANNED_OPTION );
		$this->apply_legacy_preset( 'eu_all_to_us' );
		$this->assertCount( 27, $this->scan()['rules'] );
		$this->assertFalse( get_option( \CFWC_Legacy_Presets::DISMISSED_OPTION ), 'Matches: the count notice shows.' );
	}

	/**
	 * The dismissal option the scan writes is autoloaded.
	 */
	private function assertDismissalIsAutoloaded(): void {
		global $wpdb;

		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", \CFWC_Legacy_Presets::DISMISSED_OPTION ) );
		$this->assertContains( $autoload, array( 'yes', 'on', 'auto', 'auto-on' ) );
	}

	/**
	 * The second request does not scan again, even when the rules changed.
	 */
	public function test_second_run_does_not_rescan(): void {
		$this->apply_legacy_preset( 'us_general' );
		$first = $this->scan();

		$this->apply_legacy_preset( 'eu_all_to_us' );
		\CFWC_Legacy_Presets::maybe_scan( '1.4.0' );

		$this->assertSame( $first, get_option( \CFWC_Legacy_Presets::RESULT_OPTION ) );
		$this->assertCount( 1, $first['rules'] );
	}

	/**
	 * The flag is written once with a constant value, and the result is not autoloaded.
	 */
	public function test_flag_and_result_storage(): void {
		global $wpdb;

		$this->scan();

		$this->assertSame( '1', (string) get_option( \CFWC_Legacy_Presets::SCANNED_OPTION ) );
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", \CFWC_Legacy_Presets::RESULT_OPTION ) );
		$this->assertContains( $autoload, array( 'no', 'off' ) );
	}

	/**
	 * The scan only reads cfwc_rules and leaves the rules cache alone.
	 */
	public function test_scan_does_not_change_rules_or_cache(): void {
		$this->apply_legacy_preset( 'eu_vat' );
		$this->apply_legacy_preset( 'china_to_us' );
		$before = maybe_serialize( get_option( 'cfwc_rules' ) );
		set_transient( 'cfwc_rules_cache', array( 'sentinel' ), HOUR_IN_SECONDS );

		$this->scan();

		$this->assertSame( $before, maybe_serialize( get_option( 'cfwc_rules' ) ) );
		$this->assertSame( array( 'sentinel' ), get_transient( 'cfwc_rules_cache' ) );
	}

	/**
	 * A failing scan stores an error marker and never throws.
	 */
	public function test_scan_failure_stores_an_error_marker(): void {
		add_filter(
			'pre_option_cfwc_rules',
			static function () {
				throw new \RuntimeException( 'Simulated read failure' );
			}
		);

		\CFWC_Legacy_Presets::maybe_scan( '1.4.0' );
		remove_all_filters( 'pre_option_cfwc_rules' );
		$result = get_option( \CFWC_Legacy_Presets::RESULT_OPTION );

		$this->assertSame( 'Simulated read failure', $result['error'] );
		$this->assertSame( array(), $result['rules'] );
		$this->assertTrue( (bool) get_option( \CFWC_Legacy_Presets::DISMISSED_OPTION ), 'A failed scan never shows the notice.' );
		$this->assertDismissalIsAutoloaded();
	}

	/**
	 * The migration runner scans once and passes the version from before this request.
	 */
	public function test_migration_runner_scans_upgraded_store(): void {
		$this->apply_legacy_preset( 'us_general' );
		update_option( 'cfwc_version', '1.4.0' );

		\Customs_Fees_WooCommerce::instance()->maybe_run_migrations();
		$result = get_option( \CFWC_Legacy_Presets::RESULT_OPTION );

		$this->assertFalse( $result['fresh_install'] );
		$this->assertCount( 1, $result['rules'] );
		$this->assertSame( CFWC_VERSION, get_option( 'cfwc_version' ) );
	}

	/**
	 * Without a stored cfwc_version the runner records a fresh install.
	 */
	public function test_migration_runner_records_fresh_install(): void {
		delete_option( 'cfwc_version' );

		\Customs_Fees_WooCommerce::instance()->maybe_run_migrations();

		$this->assertTrue( get_option( \CFWC_Legacy_Presets::RESULT_OPTION )['fresh_install'] );
		$this->assertTrue( (bool) get_option( \CFWC_Legacy_Presets::DISMISSED_OPTION ) );
	}

	/**
	 * A 1.0.0 to 1.1.9 store with no stored version (a network-activated subsite):
	 * the runner gives the rules their ids first, then the scan flags all of them.
	 */
	public function test_runner_flags_release_119_rules_without_a_stored_version(): void {
		update_option( 'cfwc_rules', $this->release_119_rules() );
		delete_option( 'cfwc_version' );
		delete_option( 'cfwc_rules_migrated_perrule_valuation' );

		\Customs_Fees_WooCommerce::instance()->maybe_run_migrations();
		$result = get_option( \CFWC_Legacy_Presets::RESULT_OPTION );

		$this->assertFalse( $result['fresh_install'] );
		$this->assertCount( 15, $result['rules'] );
		$this->assertFalse( get_option( \CFWC_Legacy_Presets::DISMISSED_OPTION ) );
	}

	/**
	 * Another request took the migration flag and did not save the rule ids yet:
	 * nothing is recorded, and the first run after the ids are saved finds every rule.
	 */
	public function test_scan_waits_until_matching_rules_have_ids(): void {
		update_option( 'cfwc_rules', $this->release_119_rules() );
		update_option( 'cfwc_version', '1.1.9' );
		update_option( 'cfwc_rules_migrated_perrule_valuation', 1 );

		\Customs_Fees_WooCommerce::instance()->maybe_run_migrations();

		$this->assertFalse( get_option( \CFWC_Legacy_Presets::RESULT_OPTION ), 'No result while the ids are missing.' );
		$this->assertFalse( get_option( \CFWC_Legacy_Presets::SCANNED_OPTION ), 'The scan is still open.' );
		$this->assertSame( '', $this->notice_html() );

		update_option( 'cfwc_rules', \CFWC_Settings::migrate_rules( get_option( 'cfwc_rules' ) ) );
		\Customs_Fees_WooCommerce::instance()->maybe_run_migrations();

		$this->assertCount( 15, get_option( \CFWC_Legacy_Presets::RESULT_OPTION )['rules'] );
		$this->assertSame( '1', (string) get_option( \CFWC_Legacy_Presets::SCANNED_OPTION ) );
	}

	/**
	 * A second request that runs in the middle of the migration does not stop
	 * the first request from finding every rule.
	 */
	public function test_request_during_the_migration_does_not_block_the_scan(): void {
		update_option( 'cfwc_rules', $this->release_119_rules() );
		update_option( 'cfwc_version', '1.1.9' );
		delete_option( 'cfwc_rules_migrated_perrule_valuation' );
		$second_requests = 0;
		// Runs after the migration flag is taken and before the ids are saved.
		add_filter(
			'pre_update_option_cfwc_rules',
			static function ( $value ) use ( &$second_requests ) {
				++$second_requests;
				\Customs_Fees_WooCommerce::instance()->maybe_run_migrations();
				return $value;
			}
		);

		\Customs_Fees_WooCommerce::instance()->maybe_run_migrations();
		remove_all_filters( 'pre_update_option_cfwc_rules' );

		$this->assertSame( 1, $second_requests );
		$this->assertCount( 15, get_option( \CFWC_Legacy_Presets::RESULT_OPTION )['rules'] );
	}

	/**
	 * Rules without ids that match no preset do not hold back the scan.
	 */
	public function test_other_rules_without_ids_do_not_block_the_scan(): void {
		$this->apply_legacy_preset( 'us_general' );
		$rules   = get_option( 'cfwc_rules' );
		$rules[] = array(
			'from_country' => 'GB',
			'to_country'   => 'US',
			'label'        => 'Manual GB duty',
			'type'         => 'percentage',
			'rate'         => 12.5,
		);
		update_option( 'cfwc_rules', $rules );
		update_option( 'cfwc_rules_migrated_perrule_valuation', 1 );

		\Customs_Fees_WooCommerce::instance()->maybe_run_migrations();

		$this->assertCount( 1, get_option( \CFWC_Legacy_Presets::RESULT_OPTION )['rules'] );
		$this->assertSame( '1', (string) get_option( \CFWC_Legacy_Presets::SCANNED_OPTION ) );
	}

	/**
	 * Live matches drop rules edited or deleted after the scan.
	 */
	public function test_live_matches_recheck_the_signature(): void {
		$this->apply_legacy_preset( 'uk_vat' );
		$this->scan();
		$this->assertCount( 2, \CFWC_Legacy_Presets::get_live_matches() );

		$this->edit_rule( 'UK VAT (Import)', array( 'rate' => 21 ) );
		$this->assertCount( 1, \CFWC_Legacy_Presets::get_live_matches() );

		update_option( 'cfwc_rules', array() );
		$this->assertSame( array(), \CFWC_Legacy_Presets::get_live_matches() );
	}

	/**
	 * A rule added after the scan is never a live match, even when it matches.
	 */
	public function test_rule_added_after_scan_is_not_a_live_match(): void {
		$this->scan();
		$this->apply_legacy_preset( 'us_general' );

		$this->assertSame( array(), \CFWC_Legacy_Presets::get_live_matches() );
	}

	/**
	 * On a store with matches, a matching rule added after the scan gets no badge.
	 */
	public function test_rule_added_after_scan_with_matches_is_not_a_live_match(): void {
		$this->apply_legacy_preset( 'eu_all_to_us' );
		$this->scan();
		$this->apply_legacy_preset( 'us_general' );
		$added_id = $this->rule_by_label( 'US Tariff (General)' )['rule_id'];

		$this->assertCount( 27, \CFWC_Legacy_Presets::get_live_matches() );
		$this->assertArrayNotHasKey( $added_id, \CFWC_Legacy_Presets::get_live_matches() );
		$this->assertNotContains( $added_id, \CFWC_Legacy_Presets::get_legacy_rule_ids( get_option( 'cfwc_rules' ) ) );
	}

	/**
	 * Signature fields, each with a changed value.
	 *
	 * @return array<string,array{0:array<string,string>}>
	 */
	public function changed_signature_field_data(): array {
		return array(
			'from country' => array( array( 'from_country' => 'VN' ) ),
			'to country'   => array( array( 'to_country' => 'CA' ) ),
			'type'         => array( array( 'type' => 'fixed' ) ),
			'HS pattern'   => array( array( 'hs_code_pattern' => '61*' ) ),
			'match type'   => array( array( 'match_type' => 'all' ) ),
		);
	}

	/**
	 * A preset rule with any one signature field changed is not flagged.
	 *
	 * @dataProvider changed_signature_field_data
	 *
	 * @param array<string,string> $fields Fields to change on the rule.
	 */
	public function test_rule_with_a_changed_signature_field_is_not_flagged( array $fields ): void {
		$this->apply_legacy_preset( 'china_to_us' );
		$this->save_through_settings();
		$this->edit_rule( 'China Apparel (Section 301)', $fields );

		$result = $this->scan();

		$this->assertCount( 15, $result['rules'] );
		$this->assertArrayNotHasKey( $this->rule_by_label( 'China Apparel (Section 301)' )['rule_id'], $result['rules'] );
	}

	/**
	 * Uninstall removes the new options.
	 */
	public function test_uninstall_removes_the_new_options(): void {
		$this->scan();
		update_option( 'cfwc_dismissed_legacy_presets_notice', true );

		\Customs_Fees_WooCommerce::uninstall();

		$this->assertFalse( get_option( \CFWC_Legacy_Presets::SCANNED_OPTION ) );
		$this->assertFalse( get_option( \CFWC_Legacy_Presets::RESULT_OPTION ) );
		$this->assertFalse( get_option( 'cfwc_dismissed_legacy_presets_notice' ) );
	}

	/**
	 * Multisite: each site has its own flag and result.
	 */
	public function test_scan_is_per_site_on_multisite(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Runs with WP_MULTISITE=1.' );
		}

		$this->apply_legacy_preset( 'eu_all_to_us' );
		$this->scan();

		$blog_id = self::factory()->blog->create();
		switch_to_blog( $blog_id );
		try {
			$this->assertFalse( get_option( \CFWC_Legacy_Presets::SCANNED_OPTION ) );
			\CFWC_Legacy_Presets::maybe_scan( '1.4.0' );
			$this->assertSame( array(), get_option( \CFWC_Legacy_Presets::RESULT_OPTION )['rules'] );
		} finally {
			restore_current_blog();
		}

		$this->assertCount( 27, get_option( \CFWC_Legacy_Presets::RESULT_OPTION )['rules'] );
	}
}
