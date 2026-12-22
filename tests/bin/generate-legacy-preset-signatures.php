<?php
/**
 * Generates includes/data/legacy-preset-signatures.php.
 *
 * Reads the presets that 1.3.8 and 1.2.1 shipped from the frozen copies of the
 * class in tests/fixtures/legacy/ and writes one row for every rule they could
 * add. The two catalogues hold every rule of releases 1.0.0 to 1.3.8.
 * Legacy_Preset_Signatures_Test runs the same code and fails when the data
 * file differs from its output.
 *
 * Run from the plugin root: php tests/bin/generate-legacy-preset-signatures.php
 *
 * @package Customs_Fees_For_WooCommerce
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.PHP.DevelopmentFunctions.error_log_var_export, Universal.Files.SeparateFunctionsFromOO.Mixed -- A CLI build script that runs without WordPress.

/**
 * Builds and renders the legacy preset signature table.
 */
class CFWC_Legacy_Preset_Signature_Generator {

	/**
	 * Frozen preset classes by release: path relative to the plugin root, and
	 * class name. 1.3.8 comes first, so its rows keep their place in the table.
	 * 1.2.1 adds the 12 China to US rules that 1.3.0 replaced. 1.0.0 to 1.1.9
	 * add no rule that these two lack, so they have no fixture.
	 */
	const FIXTURES = array(
		'1.3.8' => array( 'tests/fixtures/legacy/class-cfwc-legacy-templates-1-3-8.php', 'CFWC_Legacy_Templates_1_3_8' ),
		'1.2.1' => array( 'tests/fixtures/legacy/class-cfwc-legacy-templates-1-2-1.php', 'CFWC_Legacy_Templates_1_2_1' ),
	);

	/**
	 * Path of the generated table, relative to the plugin root.
	 */
	const TARGET = 'includes/data/legacy-preset-signatures.php';

	/**
	 * Load the preset catalogue of one release from its fixture.
	 *
	 * Only the cfwc_preset_templates filter can change it, so callers remove
	 * every callback on that filter first.
	 *
	 * @param string $root    Plugin root directory.
	 * @param string $release A key of FIXTURES.
	 * @return array<string,array<string,mixed>> Templates keyed by preset id.
	 */
	public static function load_templates( $root, $release ) {
		require_once $root . '/' . self::FIXTURES[ $release ][0];

		$class    = self::FIXTURES[ $release ][1];
		$instance = new $class();
		$loader   = new ReflectionMethod( $instance, 'load_templates' );
		$loader->setAccessible( true );
		$loader->invoke( $instance );

		$property = new ReflectionProperty( $instance, 'templates' );
		$property->setAccessible( true );

		return $property->getValue( $instance );
	}

	/**
	 * Rows of every fixture, in FIXTURES order, without repeated rows.
	 *
	 * A rule that two releases shipped with the same values and the same
	 * preset name gives one row. When only the preset name changed, both rows
	 * stay, so the match lists both names.
	 *
	 * @param string $root Plugin root directory.
	 * @return array<int,array<string,mixed>> Signature rows.
	 */
	public static function build_all_rows( $root ) {
		$rows = array();

		foreach ( array_keys( self::FIXTURES ) as $release ) {
			foreach ( self::build_rows( self::load_templates( $root, $release ) ) as $row ) {
				if ( ! in_array( $row, $rows, true ) ) {
					$rows[] = $row;
				}
			}
		}

		return $rows;
	}

	/**
	 * Turn the templates into one signature row per preset rule.
	 *
	 * Values are copied as the preset declared them. Empty country keys fall
	 * back to the legacy keys, as everywhere else in the plugin. Missing
	 * fields stay empty: CFWC_Legacy_Presets::signature_key() applies the
	 * defaults to the table and to saved rules in the same way.
	 *
	 * @param array<string,array<string,mixed>> $templates Templates keyed by preset id.
	 * @return array<int,array<string,mixed>> Signature rows.
	 */
	public static function build_rows( array $templates ) {
		$rows = array();

		foreach ( $templates as $preset_id => $template ) {
			foreach ( $template['rules'] as $rule ) {
				$from = isset( $rule['from_country'] ) ? (string) $rule['from_country'] : '';
				if ( '' === $from && isset( $rule['origin_country'] ) ) {
					$from = (string) $rule['origin_country'];
				}
				$to = isset( $rule['to_country'] ) ? (string) $rule['to_country'] : '';
				if ( '' === $to && isset( $rule['country'] ) ) {
					$to = (string) $rule['country'];
				}

				$rows[] = array(
					'preset'          => (string) $preset_id,
					'preset_name'     => (string) $template['name'],
					'from_country'    => $from,
					'to_country'      => $to,
					'label'           => isset( $rule['label'] ) ? (string) $rule['label'] : '',
					'type'            => isset( $rule['type'] ) ? (string) $rule['type'] : '',
					'rate'            => isset( $rule['rate'] ) ? (float) $rule['rate'] : 0.0,
					'hs_code_pattern' => isset( $rule['hs_code_pattern'] ) ? (string) $rule['hs_code_pattern'] : '',
					'match_type'      => isset( $rule['match_type'] ) ? (string) $rule['match_type'] : '',
				);
			}
		}

		return $rows;
	}

	/**
	 * Render the rows as the PHP data file.
	 *
	 * @param array<int,array<string,mixed>> $rows Signature rows.
	 * @return string File contents.
	 */
	public static function render( array $rows ) {
		$out  = "<?php\n";
		$out .= "/**\n";
		$out .= " * Signatures of the rules that the removed built-in presets could add.\n";
		$out .= " *\n";
		$out .= " * Generated by tests/bin/generate-legacy-preset-signatures.php from the\n";
		$out .= " * presets of releases 1.3.8 (identical from 1.3.0 to 1.3.8) and 1.2.1\n";
		$out .= " * (identical in 1.2.0), which hold every rule of releases 1.0.0 to 1.3.8.\n";
		$out .= " * Do not edit by hand: Legacy_Preset_Signatures_Test fails when this file\n";
		$out .= " * and the generator output differ.\n";
		$out .= " *\n";
		$out .= ' * Presets: ' . count( array_unique( array_column( $rows, 'preset' ) ) ) . '. Rules: ' . count( $rows ) . ".\n";
		$out .= " *\n";
		$out .= " * @package CustomsFeesForWooCommerce\n";
		$out .= " * @since   1.4.1\n";
		$out .= " */\n\n";
		$out .= "// Exit if accessed directly.\n";
		$out .= "if ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n\n";
		$out .= "return array(\n";

		foreach ( $rows as $row ) {
			$width = max( array_map( 'strlen', array_keys( $row ) ) ) + 2;
			$out  .= "\tarray(\n";
			foreach ( $row as $key => $value ) {
				$out .= "\t\t" . str_pad( "'" . $key . "'", $width ) . ' => ' . self::export( $value ) . ",\n";
			}
			$out .= "\t),\n";
		}

		$out .= ");\n";

		return $out;
	}

	/**
	 * Export one scalar value as PHP source.
	 *
	 * @param mixed $value String or float.
	 * @return string PHP literal.
	 */
	private static function export( $value ) {
		if ( is_float( $value ) ) {
			$text = rtrim( rtrim( sprintf( '%.4F', $value ), '0' ), '.' );
			return false === strpos( $text, '.' ) ? $text . '.0' : $text;
		}

		return var_export( (string) $value, true );
	}
}

// Run as a script: stub the few WordPress functions the fixture calls and write the file.
if ( PHP_SAPI === 'cli' && isset( $argv[0] ) && realpath( $argv[0] ) === __FILE__ ) {
	if ( ! defined( 'ABSPATH' ) ) {
		define( 'ABSPATH', __DIR__ . '/' );
	}
	if ( ! function_exists( '__' ) ) {
		/**
		 * Return the untranslated string.
		 *
		 * @param string $text Text.
		 * @return string
		 */
		function __( $text ) {
			return $text;
		}
	}
	if ( ! function_exists( 'apply_filters' ) ) {
		/**
		 * Return the value unfiltered.
		 *
		 * @param string $hook  Hook name.
		 * @param mixed  $value Value.
		 * @return mixed
		 */
		function apply_filters( $hook, $value ) {
			return $value;
		}
	}

	$cfwc_root = dirname( __DIR__, 2 );
	$cfwc_rows = CFWC_Legacy_Preset_Signature_Generator::build_all_rows( $cfwc_root );
	file_put_contents( $cfwc_root . '/' . CFWC_Legacy_Preset_Signature_Generator::TARGET, CFWC_Legacy_Preset_Signature_Generator::render( $cfwc_rows ) );
	echo 'Wrote ' . count( $cfwc_rows ) . ' rules to ' . CFWC_Legacy_Preset_Signature_Generator::TARGET . "\n";
}
