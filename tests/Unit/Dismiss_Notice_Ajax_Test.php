<?php
/**
 * Unit tests for the cfwc_dismiss_settings_notice AJAX action.
 *
 * Covers CUSFEES-43: shop managers can dismiss the plugin's notices, and only
 * the known notice keys are saved.
 *
 * @package Customs_Fees_For_WooCommerce
 */

declare( strict_types=1 );

namespace WooCommerce\CustomsFees\Tests\Unit;

/**
 * @covers \CFWC_Onboarding::ajax_dismiss_settings_notice
 */
class Dismiss_Notice_Ajax_Test extends \WP_Ajax_UnitTestCase {

	/**
	 * Handler under test, registered for these tests only.
	 *
	 * @var array{0:\CFWC_Onboarding,1:string}
	 */
	private $handler;

	/**
	 * Set up test fixtures.
	 */
	public function setUp(): void {
		parent::setUp();
		require_once dirname( __DIR__, 2 ) . '/includes/admin/class-cfwc-onboarding.php';
		// Skip the constructor, so the class adds no other hooks.
		$onboarding    = ( new \ReflectionClass( \CFWC_Onboarding::class ) )->newInstanceWithoutConstructor();
		$this->handler = array( $onboarding, 'ajax_dismiss_settings_notice' );
		add_action( 'wp_ajax_cfwc_dismiss_settings_notice', $this->handler );
		// The bootstrap runs the migrations on a fresh install, and that scan marks the notice dismissed.
		foreach ( array( 'legacy_presets', 'override_change', 'setup_status', 'anything_else' ) as $key ) {
			delete_option( 'cfwc_dismissed_' . $key . '_notice' );
		}
	}

	/**
	 * Tear down test fixtures.
	 */
	public function tearDown(): void {
		remove_action( 'wp_ajax_cfwc_dismiss_settings_notice', $this->handler );
		unset( $_POST['nonce'], $_REQUEST['nonce'], $_POST['dismiss_key'] );
		foreach ( array( 'legacy_presets', 'override_change', 'setup_status', 'anything_else' ) as $key ) {
			delete_option( 'cfwc_dismissed_' . $key . '_notice' );
		}
		parent::tearDown();
	}

	/**
	 * Post a dismissal as a role.
	 *
	 * @param string $role Role name.
	 * @param string $key  Dismiss key.
	 */
	private function dismiss_as( string $role, string $key ): void {
		$this->_setRole( $role );
		$nonce                = wp_create_nonce( 'cfwc_dismiss_settings_notice' );
		$_POST['nonce']       = $nonce;
		$_REQUEST['nonce']    = $nonce;
		$_POST['dismiss_key'] = $key;

		try {
			$this->_handleAjax( 'cfwc_dismiss_settings_notice' );
		} catch ( \WPAjaxDieContinueException $e ) {
			unset( $e );
		} catch ( \WPAjaxDieStopException $e ) {
			unset( $e );
		}
	}

	/**
	 * A shop manager can dismiss the legacy preset notice.
	 */
	public function test_shop_manager_dismisses_legacy_presets_notice(): void {
		$this->dismiss_as( 'shop_manager', 'legacy_presets' );

		$this->assertTrue( (bool) get_option( 'cfwc_dismissed_legacy_presets_notice' ) );
	}

	/**
	 * A shop manager can dismiss the override change notice.
	 */
	public function test_shop_manager_dismisses_override_change_notice(): void {
		$this->dismiss_as( 'shop_manager', 'override_change' );

		$this->assertTrue( (bool) get_option( 'cfwc_dismissed_override_change_notice' ) );
	}

	/**
	 * The existing setup status key still works for administrators.
	 */
	public function test_administrator_dismisses_setup_status_notice(): void {
		$this->dismiss_as( 'administrator', 'setup_status' );

		$this->assertTrue( (bool) get_option( 'cfwc_dismissed_setup_status_notice' ) );
	}

	/**
	 * Unknown keys are rejected and write no option.
	 */
	public function test_unknown_key_is_rejected(): void {
		$this->dismiss_as( 'administrator', 'anything_else' );

		$this->assertFalse( get_option( 'cfwc_dismissed_anything_else_notice' ) );
	}

	/**
	 * A request without a valid nonce writes nothing.
	 */
	public function test_invalid_nonce_is_rejected(): void {
		$this->_setRole( 'shop_manager' );
		$_POST['nonce']       = 'invalid';
		$_REQUEST['nonce']    = 'invalid';
		$_POST['dismiss_key'] = 'legacy_presets';

		try {
			$this->_handleAjax( 'cfwc_dismiss_settings_notice' );
		} catch ( \WPAjaxDieStopException $e ) {
			unset( $e );
		}

		$this->assertFalse( get_option( 'cfwc_dismissed_legacy_presets_notice' ) );
	}

	/**
	 * Users without manage_woocommerce cannot dismiss.
	 */
	public function test_user_without_manage_woocommerce_is_rejected(): void {
		$this->dismiss_as( 'editor', 'legacy_presets' );

		$this->assertFalse( get_option( 'cfwc_dismissed_legacy_presets_notice' ) );
	}
}
