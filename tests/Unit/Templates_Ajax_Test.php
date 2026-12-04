<?php
/**
 * Unit tests for the cfwc_get_templates AJAX action.
 *
 * @package Customs_Fees_For_WooCommerce
 */

declare( strict_types=1 );

namespace WooCommerce\CustomsFees\Tests\Unit;

/**
 * @covers \CFWC_Templates::ajax_get_templates
 */
class Templates_Ajax_Test extends \WP_Ajax_UnitTestCase {

	/**
	 * Set up test fixtures.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->reset_registered_handler();
	}

	/**
	 * Clear the templates the registered handler loaded in an earlier test.
	 *
	 * The plugin registers one CFWC_Templates instance for the whole test run,
	 * and it keeps the templates it loaded. A real AJAX request gets a new one.
	 */
	private function reset_registered_handler(): void {
		global $wp_filter;

		foreach ( $wp_filter['wp_ajax_cfwc_get_templates']->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof \CFWC_Templates ) {
					$property = new \ReflectionProperty( \CFWC_Templates::class, 'templates' );
					$property->setAccessible( true );
					$property->setValue( $callback['function'][0], array() );
				}
			}
		}
	}

	/**
	 * Tear down test fixtures.
	 */
	public function tearDown(): void {
		remove_all_filters( 'cfwc_preset_templates' );
		$this->reset_registered_handler();
		unset( $_REQUEST['nonce'] );
		parent::tearDown();
	}

	/**
	 * Call the action as an administrator and return the JSON response.
	 *
	 * @return string
	 */
	private function get_templates_response(): string {
		$this->_setRole( 'administrator' );
		$nonce             = wp_create_nonce( 'cfwc_admin_nonce' );
		$_POST['nonce']    = $nonce;
		$_REQUEST['nonce'] = $nonce;

		try {
			$this->_handleAjax( 'cfwc_get_templates' );
		} catch ( \WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		return $this->_last_response;
	}

	/**
	 * @testdox The cfwc_get_templates action returns the templates added through the filter.
	 */
	public function test_get_templates_action_returns_filter_templates(): void {
		$template = array(
			'name'        => 'Acme Mexico Duty',
			'description' => 'Third-party template.',
			'rules'       => array(
				array(
					'country' => 'MX',
					'type'    => 'percentage',
					'rate'    => 10,
					'label'   => 'Acme MX Duty',
				),
			),
		);
		add_filter(
			'cfwc_preset_templates',
			function ( $templates ) use ( $template ) {
				$templates['acme_mx'] = $template;
				return $templates;
			}
		);

		$response = json_decode( $this->get_templates_response(), true );

		$this->assertTrue( $response['success'], 'The action did not succeed.' );
		$this->assertSame( array( 'acme_mx' => $template ), $response['data'], 'The action did not return the filter template.' );
	}

	/**
	 * @testdox The cfwc_get_templates action returns an empty object without templates.
	 */
	public function test_get_templates_action_returns_empty_object_without_templates(): void {
		$this->assertSame( '{"success":true,"data":{}}', $this->get_templates_response(), 'An empty list is not sent as an empty object.' );
	}
}
