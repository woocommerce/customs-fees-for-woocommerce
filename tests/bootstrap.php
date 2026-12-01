<?php
/**
 * PHPUnit bootstrap for Customs Fees for WooCommerce unit tests.
 *
 * Mirrors the ShipStation extension setup: it loads WooCommerce's legacy test
 * bootstrap (which boots WordPress + WooCommerce against the throwaway test DB),
 * then the plugin under test. Unlike ShipStation, the plugin has no file-scope
 * side effects, so the whole plugin is loaded normally — its loader is gated
 * behind is_woocommerce_active(), which reads the active_plugins option, so we
 * mark WooCommerce active for the run via the active_plugins filter.
 *
 * Run with:  composer test   (which calls tests/bin/run-tests.sh)
 *
 * @package Customs_Fees_For_WooCommerce
 */

// Test env (tests/bin/, version 1.0.2). `composer test` sets WP_TESTS_DIR,
// WC_DEVELOP_DIR, WP_CORE_DIR and WP_TESTS_CONFIG_FILE_PATH. For
// vendor/bin/phpunit run by hand, use what the last `composer test` in this
// checkout wrote: tests/.wp-tests-config.php (this plugin's DB) and
// tests/.wp-tests-env.php (the trees of that run). The shared
// wp-tests-config.php is rewritten by other plugins' setups, so a run that
// read it could connect to, and wipe, another plugin's test database.
if ( ! defined( 'WP_TESTS_CONFIG_FILE_PATH' ) ) {
	( static function ( $tests_dir ) {
		$fail = static function ( $message ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI bootstrap error before WP loads; WP_Filesystem unavailable.
			fwrite( STDERR, $message . PHP_EOL );
			exit( 1 );
		};
		$config = getenv( 'WP_TESTS_CONFIG_FILE_PATH' );
		if ( $config && ! is_readable( $config ) ) {
			$fail( "WP_TESTS_CONFIG_FILE_PATH points to {$config}, which cannot be read. Run composer test." );
		}
		if ( $config && getenv( 'WP_TESTS_DIR' ) && getenv( 'WC_DEVELOP_DIR' ) ) {
			define( 'WP_TESTS_CONFIG_FILE_PATH', $config );
			return;
		}
		// vendor/bin/phpunit run by hand: use the files the last `composer test` wrote.
		$env_file = $tests_dir . '/.wp-tests-env.php';
		if ( ! is_readable( $env_file ) ) {
			$fail( "Could not find {$env_file}. Run composer test first: it writes this file." );
		}
		$env = include $env_file;
		foreach ( array( 'stamp', 'wp_tests_dir', 'wp_core_dir', 'wc_develop_dir', 'wp_version', 'wc_version' ) as $key ) {
			if ( ! is_array( $env ) || ! isset( $env[ $key ] ) || ! is_string( $env[ $key ] ) ) {
				$fail( "{$env_file} is not valid. Run composer test once: it writes this file again." );
			}
		}
		if ( ! $config ) {
			$config = $tests_dir . '/.wp-tests-config.php';
			if ( ! is_readable( $config ) ) {
				$fail( "Could not find {$config}. Run composer test first: it writes this file." );
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file, read before WP loads.
			if ( false === strpos( (string) file_get_contents( $config ), '// wc-test-env run: ' . $env['stamp'] . "\n" ) ) {
				$fail( "{$config} and {$env_file} are not from the same composer test. Run composer test once." );
			}
		}
		$check = array(
			$env['wp_core_dir'] . '/wp-includes/version.php',
			$env['wp_tests_dir'] . '/includes/functions.php',
			$env['wc_develop_dir'] . '/tests/legacy/bootstrap.php',
		);
		foreach ( $check as $path ) {
			if ( ! is_file( $path ) ) {
				$fail( "{$path} is missing, but the last composer test recorded it in {$env_file}. Run composer test once." );
			}
		}
		$versions = array(
			'WordPress'   => array( $check[0], '/\$wp_version\s*=\s*\'([^\']*)\'/', $env['wp_version'] ),
			'WooCommerce' => array( $env['wc_develop_dir'] . '/woocommerce.php', '/^[ \t\/*#@]*Version:[ \t]*(\S+)/mi', $env['wc_version'] ),
		);
		foreach ( $versions as $name => $version ) {
			if ( '' === $version[2] ) {
				continue; // The last composer test could not read it.
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file, read as text before WP loads.
			$text  = is_readable( $version[0] ) ? (string) file_get_contents( $version[0] ) : '';
			$found = preg_match( $version[1], $text, $match ) ? $match[1] : 'unknown';
			if ( $found !== $version[2] ) {
				$fail( "{$name} in {$version[0]} is {$found}. That does not match {$version[2]}, the version recorded by the last composer test in {$env_file}. The tree changed after that run. Run composer test once." );
			}
		}
		foreach ( array( 'WP_TESTS_DIR' => 'wp_tests_dir', 'WC_DEVELOP_DIR' => 'wc_develop_dir', 'WP_CORE_DIR' => 'wp_core_dir' ) as $name => $key ) {
			if ( ! getenv( $name ) ) {
				putenv( "{$name}={$env[ $key ]}" );
			}
		}
		define( 'WP_TESTS_CONFIG_FILE_PATH', $config );
	} )( __DIR__ );
}

// The block above sets WC_DEVELOP_DIR and WP_TESTS_DIR: `composer test` exports
// them, and a hand run gets the trees of the last `composer test`.
$wc_root = (string) getenv( 'WC_DEVELOP_DIR' );

if ( ! file_exists( $wc_root . '/tests/legacy/bootstrap.php' ) ) {
	// exit() with a string argument prints it and exits 0. A broken bootstrap
	// must not report green, so write to STDERR and exit non-zero.
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI bootstrap error before WP loads; WP_Filesystem unavailable.
	fwrite( STDERR, "Could not find the WC test bootstrap at {$wc_root}/tests/legacy/bootstrap.php. Run composer test, which sets up the test environment, or set WC_DEVELOP_DIR to a WooCommerce checkout (plugins/woocommerce)." . PHP_EOL );
	exit( 1 );
}

$wp_tests_dir = (string) getenv( 'WP_TESTS_DIR' );

if ( ! file_exists( $wp_tests_dir . '/includes/functions.php' ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI bootstrap error before WP loads; WP_Filesystem unavailable.
	fwrite( STDERR, "Could not find {$wp_tests_dir}/includes/functions.php. Run composer test, which sets up the test environment." . PHP_EOL );
	exit( 1 );
}

// Give access to tests_add_filter().
require_once $wp_tests_dir . '/includes/functions.php';

if ( ! defined( 'WC_UNIT_TESTING' ) ) {
	define( 'WC_UNIT_TESTING', true );
}

/**
 * Load the plugin under test once WordPress reaches muplugins_loaded.
 *
 * WooCommerce itself is loaded by WC's legacy bootstrap; this only needs to
 * pull in the plugin's main file, which registers the plugins_loaded init hook.
 */
function _cfwc_manually_load_plugin() {
	require dirname( __DIR__ ) . '/customs-fees-for-woocommerce.php';
}
tests_add_filter( 'muplugins_loaded', '_cfwc_manually_load_plugin' );

/**
 * Mark WooCommerce active so the plugin's is_woocommerce_active() gate passes.
 *
 * The test database has an empty active_plugins option, so without this the
 * plugin's loader never runs and the CFWC_* classes never load.
 *
 * @param mixed $plugins Active plugins list.
 * @return array Active plugins including WooCommerce.
 */
function _cfwc_force_woocommerce_active( $plugins ) {
	$plugins = (array) $plugins;
	if ( ! in_array( 'woocommerce/woocommerce.php', $plugins, true ) ) {
		$plugins[] = 'woocommerce/woocommerce.php';
	}
	return $plugins;
}
tests_add_filter( 'active_plugins', '_cfwc_force_woocommerce_active' );

// Load WC's legacy bootstrap (boots WordPress + WooCommerce).
require $wc_root . '/tests/legacy/bootstrap.php';

// Composer autoloader for the PSR-4 test namespace (WooCommerce\CustomsFees\Tests\).
require_once dirname( __DIR__ ) . '/vendor/autoload.php';
