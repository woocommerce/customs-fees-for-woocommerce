<?php
/**
 * Unit tests for the template AJAX actions.
 *
 * @package Customs_Fees_For_WooCommerce
 */

declare( strict_types=1 );

namespace WooCommerce\CustomsFees\Tests\Unit;

/**
 * @covers \CFWC_Templates::ajax_get_templates
 * @covers \CFWC_Templates::ajax_apply_template
 * @covers \CFWC_Templates::ajax_load_template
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
		unset( $_REQUEST['nonce'], $_POST['template_id'], $_POST['append'] );
		delete_option( 'cfwc_rules' );
		parent::tearDown();
	}

	/**
	 * Call an action as an administrator and return the JSON response.
	 *
	 * @param string $action AJAX action name.
	 * @return string
	 */
	private function action_response( string $action ): string {
		$this->_setRole( 'administrator' );
		$nonce             = wp_create_nonce( 'cfwc_admin_nonce' );
		$_POST['nonce']    = $nonce;
		$_REQUEST['nonce'] = $nonce;

		try {
			$this->_handleAjax( $action );
		} catch ( \WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		return $this->_last_response;
	}

	/**
	 * Call the cfwc_get_templates action as an administrator and return the JSON response.
	 *
	 * @return string
	 */
	private function get_templates_response(): string {
		return $this->action_response( 'cfwc_get_templates' );
	}

	/**
	 * A template as a third party would add it through the filter.
	 *
	 * @return array<string,mixed>
	 */
	private function acme_mx_template(): array {
		return array(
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
	}

	/**
	 * Add the acme_mx template through the cfwc_preset_templates filter.
	 */
	private function add_acme_mx_template(): void {
		$template = $this->acme_mx_template();
		add_filter(
			'cfwc_preset_templates',
			function ( $templates ) use ( $template ) {
				$templates['acme_mx'] = $template;
				return $templates;
			}
		);
	}

	/**
	 * A rule saved before a template is applied.
	 *
	 * @return array<int,array<string,string>>
	 */
	private function saved_manual_rules(): array {
		return array(
			array(
				'rule_id' => 'manual_rule',
				'label'   => 'Manual rule',
			),
		);
	}

	/**
	 * @testdox The cfwc_get_templates action returns the templates added through the filter.
	 */
	public function test_get_templates_action_returns_filter_templates(): void {
		$this->add_acme_mx_template();

		$response = json_decode( $this->get_templates_response(), true );

		$this->assertTrue( $response['success'], 'The action did not succeed.' );
		$this->assertSame( array( 'acme_mx' => $this->acme_mx_template() ), $response['data'], 'The action did not return the filter template.' );
	}

	/**
	 * @testdox The cfwc_get_templates action returns an empty object without templates.
	 */
	public function test_get_templates_action_returns_empty_object_without_templates(): void {
		$this->assertSame( '{"success":true,"data":{}}', $this->get_templates_response(), 'An empty list is not sent as an empty object.' );
	}

	/**
	 * The actions that apply a template: the current one and the legacy one.
	 *
	 * @return array<string,array{0:string}>
	 */
	public function apply_template_action_data(): array {
		return array(
			'cfwc_apply_template' => array( 'cfwc_apply_template' ),
			'cfwc_load_template'  => array( 'cfwc_load_template' ),
		);
	}

	/**
	 * @testdox The $action action returns the "Failed to apply preset." error for an unknown template id.
	 *
	 * @dataProvider apply_template_action_data
	 *
	 * @param string $action AJAX action name.
	 */
	public function test_apply_template_action_rejects_unknown_id( string $action ): void {
		$this->add_acme_mx_template();
		$existing = $this->saved_manual_rules();
		update_option( 'cfwc_rules', $existing );
		$_POST['template_id'] = 'nope_xyz';
		$_POST['append']      = 'true';

		$response = $this->action_response( $action );

		$this->assertSame( '{"success":false,"data":{"message":"Failed to apply preset."}}', $response, 'The action did not send the existing error.' );
		$this->assertSame( $existing, get_option( 'cfwc_rules' ), 'The saved rules changed.' );
	}

	/**
	 * @testdox The $action action appends the posted filter template to the saved rules.
	 *
	 * @dataProvider apply_template_action_data
	 *
	 * @param string $action AJAX action name.
	 */
	public function test_apply_template_action_appends_posted_template( string $action ): void {
		$this->add_acme_mx_template();
		update_option( 'cfwc_rules', $this->saved_manual_rules() );
		$_POST['template_id'] = 'acme_mx';
		$_POST['append']      = 'true';

		$response = json_decode( $this->action_response( $action ), true );
		$saved    = get_option( 'cfwc_rules' );

		$this->assertTrue( $response['success'], 'The action did not succeed.' );
		$this->assertSame( '1 preset rules added successfully.', $response['data']['message'], 'The action did not send the append message.' );
		$this->assertSame( 1, $response['data']['added'], 'The action did not report one added rule.' );
		$this->assertSame( 0, $response['data']['duplicates'], 'The action reported duplicates.' );
		$this->assertSame( $saved, $response['data']['rules'], 'The action did not send the saved rules.' );
		$this->assertSame( array( 'Manual rule', 'Acme MX Duty' ), array_column( $saved, 'label' ), 'The template rule was not saved after the existing rule.' );
	}

	/**
	 * @testdox The $action action replaces the saved rules with the posted filter template.
	 *
	 * @dataProvider apply_template_action_data
	 *
	 * @param string $action AJAX action name.
	 */
	public function test_apply_template_action_replaces_rules_with_posted_template( string $action ): void {
		$this->add_acme_mx_template();
		update_option( 'cfwc_rules', $this->saved_manual_rules() );
		$_POST['template_id'] = 'acme_mx';
		$_POST['append']      = 'false';

		$response = json_decode( $this->action_response( $action ), true );
		$saved    = get_option( 'cfwc_rules' );

		$this->assertTrue( $response['success'], 'The action did not succeed.' );
		$this->assertSame( 'All rules replaced with preset.', $response['data']['message'], 'The action did not send the replace message.' );
		$this->assertSame( 1, $response['data']['added'], 'The action did not report one added rule.' );
		$this->assertSame( $saved, $response['data']['rules'], 'The action did not send the saved rules.' );
		$this->assertSame( array( 'Acme MX Duty' ), array_column( $saved, 'label' ), 'The saved rule was not replaced by the template rule.' );
	}
}
