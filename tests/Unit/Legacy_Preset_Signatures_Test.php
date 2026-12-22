<?php
/**
 * Unit tests for the frozen signature table of the removed presets.
 *
 * Covers CUSFEES-43: includes/data/legacy-preset-signatures.php must be the
 * exact output of tests/bin/generate-legacy-preset-signatures.php for the
 * 1.3.8 and 1.2.1 preset classes vendored under tests/fixtures/legacy/.
 *
 * @package Customs_Fees_For_WooCommerce
 */

declare( strict_types=1 );

namespace WooCommerce\CustomsFees\Tests\Unit;

require_once dirname( __DIR__ ) . '/bin/generate-legacy-preset-signatures.php';

/**
 * Legacy preset signature table tests.
 */
class Legacy_Preset_Signatures_Test extends \WC_Unit_Test_Case {

	/**
	 * Plugin root directory.
	 *
	 * @var string
	 */
	private $root;

	/**
	 * Set up test fixtures.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->root = dirname( __DIR__, 2 );
		remove_all_filters( 'cfwc_preset_templates' );
	}

	/**
	 * Rows built from the vendored classes.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function rows_from_fixture(): array {
		return \CFWC_Legacy_Preset_Signature_Generator::build_all_rows( $this->root );
	}

	/**
	 * Rows built from the vendored class of one release.
	 *
	 * @param string $release A key of the generator's FIXTURES.
	 * @return array<int,array<string,mixed>>
	 */
	private function rows_of_release( string $release ): array {
		return \CFWC_Legacy_Preset_Signature_Generator::build_rows(
			\CFWC_Legacy_Preset_Signature_Generator::load_templates( $this->root, $release )
		);
	}

	/**
	 * Signature keys of rows.
	 *
	 * @param array<int,array<string,mixed>> $rows Signature rows.
	 * @return array<int,string>
	 */
	private function keys( array $rows ): array {
		return array_values( array_unique( array_map( array( \CFWC_Legacy_Presets::class, 'signature_key' ), $rows ) ) );
	}

	/**
	 * The fixtures hold the catalogues as released: 27 presets each, 87 rules in 1.3.8, 86 in 1.2.1.
	 */
	public function test_fixtures_hold_the_released_catalogues(): void {
		$rows_138 = $this->rows_of_release( '1.3.8' );
		$this->assertCount( 87, $rows_138 );
		$this->assertCount( 27, array_unique( array_column( $rows_138, 'preset' ) ) );

		$rows_121 = $this->rows_of_release( '1.2.1' );
		$this->assertCount( 86, $rows_121 );
		$this->assertCount( 27, array_unique( array_column( $rows_121, 'preset' ) ) );
	}

	/**
	 * 1.2.1 adds the 12 China to US rules that 1.3.0 replaced, and nothing else.
	 */
	public function test_release_121_adds_twelve_china_rules(): void {
		$rows_121 = $this->rows_of_release( '1.2.1' );
		$added    = array_diff( $this->keys( $rows_121 ), $this->keys( $this->rows_of_release( '1.3.8' ) ) );

		$this->assertCount( 12, $added );
		foreach ( $rows_121 as $row ) {
			if ( in_array( \CFWC_Legacy_Presets::signature_key( $row ), $added, true ) ) {
				$this->assertSame( 'china_to_us', $row['preset'] );
			}
		}

		// The table holds every signature of both releases.
		$this->assertSame( array(), array_diff( $this->keys( $rows_121 ), $this->keys( $this->rows_from_fixture() ) ) );
		$this->assertCount( 87 + 15, $this->rows_from_fixture(), 'The 15 China rows of 1.2.1 carry another preset name, so none is a repeated row.' );
	}

	/**
	 * The committed data file is byte-identical to the generator output.
	 */
	public function test_data_file_matches_generator_output(): void {
		$file = $this->root . '/' . \CFWC_Legacy_Preset_Signature_Generator::TARGET;

		$this->assertFileExists( $file );
		$this->assertSame(
			\CFWC_Legacy_Preset_Signature_Generator::render( $this->rows_from_fixture() ),
			file_get_contents( $file ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
			'Run php tests/bin/generate-legacy-preset-signatures.php and commit the result.'
		);
	}

	/**
	 * The data file loads as the same rows the generator built.
	 */
	public function test_data_file_returns_the_rows(): void {
		$rows = include $this->root . '/' . \CFWC_Legacy_Preset_Signature_Generator::TARGET;

		$this->assertSame( $this->rows_from_fixture(), $rows );
	}

	/**
	 * Spot checks: the EU-27 preset, a legacy-shape EU VAT rule and a 1.2.1 China rule.
	 */
	public function test_known_rows_are_present(): void {
		$rows = include $this->root . '/' . \CFWC_Legacy_Preset_Signature_Generator::TARGET;

		$eu27 = array_filter(
			$rows,
			static function ( $row ) {
				return 'eu_all_to_us' === $row['preset'];
			}
		);
		$this->assertCount( 27, $eu27 );

		$this->assertContains(
			array(
				'preset'          => 'eu_vat',
				'preset_name'     => 'EU VAT & Duty',
				'from_country'    => '',
				'to_country'      => 'EU',
				'label'           => 'EU VAT (Import)',
				'type'            => 'percentage',
				'rate'            => 20.0,
				'hs_code_pattern' => '',
				'match_type'      => '',
			),
			$rows
		);

		$this->assertContains(
			array(
				'preset'          => 'china_to_us',
				'preset_name'     => 'China to US Import Tariffs (2025)',
				'from_country'    => 'CN',
				'to_country'      => 'US',
				'label'           => 'China Apparel (Section 301 + Fentanyl)',
				'type'            => 'percentage',
				'rate'            => 69.0,
				'hs_code_pattern' => '61*,62*',
				'match_type'      => 'hs_code',
			),
			$rows
		);
	}
}
