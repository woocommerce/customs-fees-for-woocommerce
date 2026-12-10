<?php
/**
 * Unit tests for the preset template list after the built-in presets were removed.
 *
 * Covers CUSFEES-40: the plugin ships no built-in presets. Templates come only
 * from the cfwc_preset_templates filter, and the settings screen shows the
 * preset loader only when that filter supplies at least one template.
 *
 * @package Customs_Fees_For_WooCommerce
 */

declare( strict_types=1 );

namespace WooCommerce\CustomsFees\Tests\Unit;

/**
 * @covers \CFWC_Templates::get_templates
 * @covers \CFWC_Templates::apply_template
 */
class Templates_Filter_Test extends \WC_Unit_Test_Case {

	/**
	 * The System Under Test.
	 *
	 * @var \CFWC_Templates
	 */
	private $sut;

	/**
	 * Set up test fixtures.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->sut = new \CFWC_Templates();
		delete_option( 'cfwc_rules' );
	}

	/**
	 * Tear down test fixtures.
	 */
	public function tearDown(): void {
		remove_all_filters( 'cfwc_preset_templates' );
		delete_option( 'cfwc_rules' );
		parent::tearDown();
	}

	/**
	 * A template as a third party would add it through the filter.
	 *
	 * @return array<string,mixed>
	 */
	private function third_party_template(): array {
		return array(
			'name'        => 'Acme Mexico Duty',
			'description' => 'Third-party template.',
			'rules'       => array(
				array(
					'rule_id'        => 'acme_mx_duty',
					'country'        => 'MX',
					'origin_country' => '',
					'type'           => 'percentage',
					'rate'           => 10,
					'amount'         => 0,
					'label'          => 'Acme MX Duty',
					'taxable'        => false,
					'tax_class'      => '',
				),
			),
		);
	}

	/**
	 * Add the third-party template through the cfwc_preset_templates filter.
	 */
	private function add_third_party_template(): void {
		$template = $this->third_party_template();
		add_filter(
			'cfwc_preset_templates',
			function ( $templates ) use ( $template ) {
				$templates['acme_mx'] = $template;
				return $templates;
			}
		);
	}

	/**
	 * Render the settings rules view and return its HTML.
	 *
	 * @param array $templates Templates passed to the view.
	 * @return string
	 */
	private function render_rules_view( array $templates ): string {
		$rules = array();
		ob_start();
		include dirname( __DIR__, 2 ) . '/includes/admin/views/rules-section.php';
		return (string) ob_get_clean();
	}

	/**
	 * @testdox get_templates() returns no templates on a plain install.
	 */
	public function test_get_templates_is_empty_without_filter(): void {
		$this->assertSame( array(), $this->sut->get_templates() );
	}

	/**
	 * @testdox get_templates() returns a filter-provided template unchanged.
	 */
	public function test_get_templates_returns_filter_template_unchanged(): void {
		$this->add_third_party_template();

		$this->assertSame(
			array( 'acme_mx' => $this->third_party_template() ),
			$this->sut->get_templates()
		);
	}

	/**
	 * @testdox get_templates() returns an empty array when the filter returns a non-array.
	 */
	public function test_get_templates_ignores_non_array_filter_result(): void {
		add_filter(
			'cfwc_preset_templates',
			function () {
				return 'not an array';
			}
		);

		$this->assertSame( array(), $this->sut->get_templates() );
	}

	/**
	 * Template ids that no filter provides.
	 *
	 * @return array<string,array{0:string}>
	 */
	public function unknown_template_id_data(): array {
		return array(
			'random id' => array( 'nope_xyz' ),
			'empty id'  => array( '' ),
		);
	}

	/**
	 * @testdox apply_template() returns false and keeps the saved rules for an unknown id.
	 *
	 * @dataProvider unknown_template_id_data
	 *
	 * @param string $template_id Template id that is not provided.
	 */
	public function test_apply_template_rejects_unknown_id( string $template_id ): void {
		$this->add_third_party_template();
		$existing = array(
			array(
				'rule_id' => 'manual_rule',
				'label'   => 'Manual rule',
			),
		);
		update_option( 'cfwc_rules', $existing );

		$this->assertFalse( $this->sut->apply_template( $template_id, true ) );
		$this->assertFalse( $this->sut->apply_template( $template_id, false ) );
		$this->assertSame( $existing, get_option( 'cfwc_rules' ) );
	}

	/**
	 * A rule saved before a template is applied.
	 *
	 * @return array<string,mixed>
	 */
	private function manual_rule(): array {
		return array(
			'rule_id'      => 'manual_rule',
			'to_country'   => 'DE',
			'from_country' => '',
			'type'         => 'percentage',
			'rate'         => 4,
			'label'        => 'Manual rule',
		);
	}

	/**
	 * Labels of the saved rules, in order.
	 *
	 * @return string[]
	 */
	private function saved_labels(): array {
		return array_column( get_option( 'cfwc_rules', array() ), 'label' );
	}

	/**
	 * @testdox apply_template() appends a filter-provided template to the saved rules.
	 */
	public function test_apply_template_appends_filter_template(): void {
		$this->add_third_party_template();
		update_option( 'cfwc_rules', array( $this->manual_rule() ) );

		$result = $this->sut->apply_template( 'acme_mx', true );

		$this->assertSame(
			array(
				'success'     => true,
				'added'       => 1,
				'duplicates'  => 0,
				'total_rules' => 2,
			),
			$result,
			'Appending should report one added rule next to the saved one.'
		);
		$this->assertSame( array( 'Manual rule', 'Acme MX Duty' ), $this->saved_labels(), 'The saved rule should be kept and the template rule added after it.' );
	}

	/**
	 * @testdox apply_template() replaces the saved rules with a filter-provided template.
	 */
	public function test_apply_template_replaces_rules_with_filter_template(): void {
		$this->add_third_party_template();
		$second_rule            = $this->manual_rule();
		$second_rule['rule_id'] = 'manual_rule_2';
		$second_rule['label']   = 'Second manual rule';
		update_option( 'cfwc_rules', array( $this->manual_rule(), $second_rule ) );

		$result = $this->sut->apply_template( 'acme_mx', false );

		$this->assertSame(
			array(
				'success'     => true,
				'added'       => 1,
				'duplicates'  => 0,
				'total_rules' => 1,
			),
			$result,
			'Replacing should report the template rule as the only rule.'
		);
		$this->assertSame( array( 'Acme MX Duty' ), $this->saved_labels(), 'Only the template rule should be saved.' );
	}

	/**
	 * @testdox The settings screen has no preset loader and no preset wording without templates.
	 */
	public function test_rules_view_omits_preset_loader_without_templates(): void {
		$html = $this->render_rules_view( array() );

		$this->assertStringNotContainsString( 'cfwc-preset-loader', $html );
		$this->assertStringNotContainsString( 'cfwc-preset-select', $html );
		$this->assertStringNotContainsString( 'preset', strtolower( wp_strip_all_tags( $html ) ) );
		$this->assertStringContainsString(
			'No rules configured. Click &quot;Add New Rule&quot; to create your first rule.',
			$html
		);
	}

	/**
	 * @testdox The settings screen shows the preset loader with a filter-provided template.
	 */
	public function test_rules_view_shows_preset_loader_with_a_template(): void {
		$html = $this->render_rules_view( array( 'acme_mx' => $this->third_party_template() ) );

		$this->assertStringContainsString( 'cfwc-preset-loader', $html );
		$this->assertStringContainsString( 'value="acme_mx"', $html );
	}

	/**
	 * Add a well-formed template next to malformed ones through the filter.
	 */
	private function add_mixed_templates(): void {
		$template = $this->third_party_template();
		add_filter(
			'cfwc_preset_templates',
			function ( $templates ) use ( $template ) {
				$templates['not_an_array']   = 'Broken template';
				$templates['no_rules']       = array( 'name' => 'No rules' );
				$templates['rules_string']   = array(
					'name'  => 'Rules not an array',
					'rules' => 'none',
				);
				$templates['no_name']        = array( 'rules' => array() );
				$templates['empty_name']     = array(
					'name'  => '',
					'rules' => array(),
				);
				$templates['acme_mx']        = $template;
				$templates['no_description'] = array(
					'name'  => 'No description',
					'rules' => $template['rules'],
				);
				return $templates;
			}
		);
	}

	/**
	 * @testdox get_templates() drops malformed filter entries and keeps well-formed ones.
	 */
	public function test_get_templates_drops_malformed_entries(): void {
		$this->add_mixed_templates();
		$template = $this->third_party_template();

		$this->assertSame(
			array(
				'acme_mx'        => $template,
				'no_description' => array(
					'name'        => 'No description',
					'rules'       => $template['rules'],
					'description' => '',
				),
			),
			$this->sut->get_templates()
		);
	}

	/**
	 * @testdox The settings screen renders only the well-formed templates from a mixed filter result.
	 */
	public function test_rules_view_renders_mixed_filter_result(): void {
		$this->add_mixed_templates();

		$html = $this->render_rules_view( $this->sut->get_templates() );

		$this->assertStringContainsString( 'value="acme_mx"', $html );
		$this->assertStringContainsString( 'value="no_description"', $html );
		$this->assertStringNotContainsString( 'value="not_an_array"', $html );
		$this->assertStringNotContainsString( 'value="no_rules"', $html );
		$this->assertStringNotContainsString( 'value="no_name"', $html );
	}

	/**
	 * Template names that have no visible text.
	 *
	 * @return array<string,array{0:string}>
	 */
	public function blank_template_name_data(): array {
		return array(
			'spaces'          => array( '   ' ),
			'tab and newline' => array( "\t\n" ),
		);
	}

	/**
	 * @testdox get_templates() drops a template whose name is only whitespace.
	 *
	 * @dataProvider blank_template_name_data
	 *
	 * @param string $name Template name.
	 */
	public function test_get_templates_drops_blank_name( string $name ): void {
		$template         = $this->third_party_template();
		$template['name'] = $name;
		add_filter(
			'cfwc_preset_templates',
			function ( $templates ) use ( $template ) {
				$templates['blank_name'] = $template;
				return $templates;
			}
		);

		$this->assertSame( array(), $this->sut->get_templates(), 'A template with a blank name was kept.' );
	}

	/**
	 * Template ids that sanitize_text_field() changes, so the import request
	 * can never match them.
	 *
	 * @return array<string,array{0:string}>
	 */
	public function unsanitized_template_id_data(): array {
		return array(
			'double space'   => array( 'acme  mx' ),
			'leading space'  => array( ' acme_mx' ),
			'trailing space' => array( 'acme_mx ' ),
			'html tag'       => array( '<b>acme_mx</b>' ),
			'tab'            => array( "acme\tmx" ),
		);
	}

	/**
	 * @testdox get_templates() drops a template whose id the import request cannot match.
	 *
	 * @dataProvider unsanitized_template_id_data
	 *
	 * @param string $template_id Template id.
	 */
	public function test_get_templates_drops_id_changed_by_sanitizing( string $template_id ): void {
		$template = $this->third_party_template();
		add_filter(
			'cfwc_preset_templates',
			function ( $templates ) use ( $template, $template_id ) {
				$templates[ $template_id ] = $template;
				$templates['acme_mx']      = $template;
				return $templates;
			}
		);

		$this->assertSame( array( 'acme_mx' => $template ), $this->sut->get_templates() );
	}

	/**
	 * @testdox get_templates() keeps a numeric template id.
	 */
	public function test_get_templates_keeps_numeric_id(): void {
		$template = $this->third_party_template();
		add_filter(
			'cfwc_preset_templates',
			function ( $templates ) use ( $template ) {
				$templates[] = $template;
				return $templates;
			}
		);

		$this->assertSame( array( 0 => $template ), $this->sut->get_templates() );
	}

	/**
	 * Rule lists that leave no usable rule.
	 *
	 * @return array<string,array{0:array}>
	 */
	public function rules_without_usable_rows_data(): array {
		return array(
			'empty rules'     => array( array() ),
			'no array rows'   => array( array( 'junk', 5 ) ),
			'empty array row' => array( array( array() ) ),
		);
	}

	/**
	 * @testdox get_templates() drops a template with no rule that is a non-empty array.
	 *
	 * @dataProvider rules_without_usable_rows_data
	 *
	 * @param array $rules Rules of the filter template.
	 */
	public function test_get_templates_drops_template_without_usable_rules( array $rules ): void {
		add_filter(
			'cfwc_preset_templates',
			function ( $templates ) use ( $rules ) {
				$templates['no_usable_rules'] = array(
					'name'  => 'No usable rules',
					'rules' => $rules,
				);
				return $templates;
			}
		);

		$this->assertSame( array(), $this->sut->get_templates(), 'A template with no usable rule was kept.' );
	}

	/**
	 * @testdox get_templates() keeps only the rule rows that are non-empty arrays.
	 */
	public function test_get_templates_keeps_only_usable_rule_rows(): void {
		$template = $this->third_party_template();
		add_filter(
			'cfwc_preset_templates',
			function ( $templates ) use ( $template ) {
				$template['rules']    = array( 'junk', array(), $template['rules'][0], 5 );
				$templates['acme_mx'] = $template;
				return $templates;
			}
		);

		$templates = $this->sut->get_templates();

		$this->assertSame( $template['rules'], $templates['acme_mx']['rules'], 'Only the usable rule rows should be kept.' );
	}

	/**
	 * @testdox apply_template() keeps the saved rules for a template with an empty rules array.
	 */
	public function test_apply_template_keeps_saved_rules_for_empty_template(): void {
		add_filter(
			'cfwc_preset_templates',
			function ( $templates ) {
				$templates['empty_rules'] = array(
					'name'  => 'Empty rules',
					'rules' => array(),
				);
				return $templates;
			}
		);
		$existing = array(
			array(
				'rule_id' => 'manual_rule',
				'label'   => 'Manual rule',
			),
		);
		update_option( 'cfwc_rules', $existing );

		$this->assertFalse( $this->sut->apply_template( 'empty_rules', false ), 'An empty template was applied.' );
		$this->assertSame( $existing, get_option( 'cfwc_rules' ), 'The saved rules changed.' );
	}
}
