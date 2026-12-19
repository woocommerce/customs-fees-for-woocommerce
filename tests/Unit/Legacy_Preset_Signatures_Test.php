<?php
/**
 * Unit tests for the frozen signature table of the removed presets.
 *
 * Covers CUSFEES-43: includes/data/legacy-preset-signatures.php must be the
 * exact output of tests/bin/generate-legacy-preset-signatures.php for the
 * 1.3.8 preset class vendored under tests/fixtures/legacy/.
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
	 * Rows built from the vendored 1.3.8 class.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function rows_from_fixture(): array {
		return \CFWC_Legacy_Preset_Signature_Generator::build_rows(
			\CFWC_Legacy_Preset_Signature_Generator::load_templates( $this->root )
		);
	}

	/**
	 * The fixture still holds the catalogue the issue names: 27 presets, 87 rules.
	 */
	public function test_fixture_holds_27_presets_and_87_rules(): void {
		$rows = $this->rows_from_fixture();

		$this->assertCount( 87, $rows );
		$this->assertCount( 27, array_unique( array_column( $rows, 'preset' ) ) );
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
	 * Spot checks: the EU-27 preset and a legacy-shape EU VAT rule.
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
	}
}
