<?php
/**
 * Unit tests for the one-time notice about the override change in 1.4.1.
 *
 * Covers CUSFEES-51: only stores whose fees can change see the notice, and
 * it stays away after it is dismissed.
 *
 * @package Customs_Fees_For_WooCommerce
 */

declare( strict_types=1 );

namespace WooCommerce\CustomsFees\Tests\Unit;

require_once dirname( __DIR__, 2 ) . '/includes/admin/class-cfwc-admin.php';

/**
 * @covers \CFWC_Rule_Matcher::override_change_affects
 * @covers \CFWC_Admin::maybe_show_override_change_notice
 */
class Override_Change_Notice_Test extends \WC_Unit_Test_Case {

	/**
	 * Set up test fixtures.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->reset_options();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
	}

	/**
	 * Tear down test fixtures.
	 */
	public function tearDown(): void {
		$this->reset_options();
		parent::tearDown();
	}

	/**
	 * Delete the options these tests write.
	 */
	private function reset_options(): void {
		delete_option( 'cfwc_rules' );
		delete_option( 'cfwc_override_change_affects' );
		delete_option( 'cfwc_dismissed_override_change_notice' );
	}

	/**
	 * Build a rule.
	 *
	 * @param string $stacking Stacking mode.
	 * @param int    $priority Priority.
	 * @param array  $fields   Other fields to set.
	 * @return array Rule data.
	 */
	private static function rule( string $stacking, int $priority, array $fields = array() ): array {
		return array_merge(
			array(
				'country'       => 'AU',
				'to_country'    => 'AU',
				'from_country'  => '',
				'match_type'    => 'all',
				'type'          => 'percentage',
				'rate'          => 10,
				'amount'        => 0,
				'stacking_mode' => $stacking,
				'priority'      => $priority,
			),
			$fields
		);
	}

	/**
	 * Saved rules, and whether a fee can change.
	 *
	 * @return array<string,array{0:mixed,1:bool}>
	 */
	public function stores(): array {
		$add      = self::rule( 'add', 5 );
		$override = self::rule( 'override', 5 );
		$to       = static function ( string $country ): array {
			return array(
				'country'    => $country,
				'to_country' => $country,
			);
		};
		$from     = static function ( string $country ): array {
			return array( 'from_country' => $country );
		};
		$category = array(
			'match_type'   => 'category',
			'category_ids' => array( 1 ),
		);

		$broken_rules = array(
			'not a rule',
			null,
			self::rule( 'override', 9, array( 'to_country' => array( 'AU' ) ) ),
			self::rule( 'add', 5, array( 'from_country' => array( 'CN' ) ) ),
			self::rule( 'override', 9, array( 'from_country' => new \stdClass() ) ),
			self::rule( 'override', 9, array( 'to_country' => 12 ) ),
			self::rule( 'override', 9, array( 'hs_code_pattern' => array( '61' ) ) ),
		);

		return array(
			'no rules'                                   => array( array(), false ),
			'broken option value'                        => array( 'broken', false ),
			'add rules only'                             => array( array( $add, self::rule( 'add', 9 ) ), false ),
			'add and exclusive rules'                    => array( array( $add, self::rule( 'exclusive', 9 ) ), false ),
			'one override rule alone'                    => array( array( $override ), false ),
			'override above an add rule'                 => array( array( $add, self::rule( 'override', 9 ) ), true ),
			'override below an add rule'                 => array( array( $add, self::rule( 'override', 1 ) ), true ),
			'equal priority, override saved last'        => array( array( $add, $override ), false ),
			'equal priority, override saved first'       => array( array( $override, $add ), true ),
			'equal priority, more specific override'     => array( array( $add, self::rule( 'override', 5, $category ) ), true ),
			'two overrides with equal priority'          => array( array( $override, $override ), true ),
			'different destinations'                     => array( array( $add, self::rule( 'override', 9, $to( 'US' ) ) ), false ),
			'any destination and one country'            => array( array( $add, self::rule( 'override', 9, $to( '' ) ) ), true ),
			'EU and an EU country'                       => array( array( self::rule( 'add', 5, $to( 'EU' ) ), self::rule( 'override', 9, $to( 'DE' ) ) ), true ),
			'an EU country and an EU override'           => array( array( self::rule( 'add', 5, $to( 'DE' ) ), self::rule( 'override', 9, $to( 'EU' ) ) ), true ),
			'EU and another country'                     => array( array( self::rule( 'add', 5, $to( 'EU' ) ), self::rule( 'override', 9, $to( 'GB' ) ) ), false ),
			'different origins'                          => array( array( self::rule( 'add', 5, $from( 'CN' ) ), self::rule( 'override', 9, $from( 'JP' ) ) ), false ),
			'override and exclusive rules only'          => array( array( self::rule( 'override', 9 ), self::rule( 'exclusive', 0 ) ), false ),
			'also shows where an exclusive rule applies' => array( array( $add, self::rule( 'override', 9 ), self::rule( 'exclusive', 0 ) ), true ),
			'exclusive rule for Malta, rules for the EU' => array( array( self::rule( 'add', 5, $to( 'EU' ) ), self::rule( 'override', 9, $to( 'EU' ) ), self::rule( 'exclusive', 0, $to( 'MT' ) ) ), true ),
			'other rule has a zero rate'                 => array( array( self::rule( 'add', 5, array( 'rate' => 0 ) ), self::rule( 'override', 9 ) ), false ),
			'override has a zero rate'                   => array( array( $add, self::rule( 'override', 9, array( 'rate' => 0 ) ) ), true ),
			'two overrides, equal priority, one with an origin' => array( array( $override, self::rule( 'override', 5, $from( 'CN' ) ) ), true ),
			'broken rules only'                          => array( $broken_rules, false ),
			'broken rules next to good rules'            => array( array_merge( $broken_rules, array( $add, self::rule( 'override', 9 ) ) ), true ),
			'legacy rule without the new fields'         => array(
				array(
					array(
						'country' => 'AU',
						'type'    => 'flat',
						'amount'  => 5,
					),
					self::rule( 'override', 9 ),
				),
				true,
			),
		);
	}

	/**
	 * @testdox Notice after the update: $_dataName
	 *
	 * @dataProvider stores
	 *
	 * @param mixed $rules    Saved rules.
	 * @param bool  $expected Whether the notice shows.
	 */
	public function test_notice_shows_only_when_a_fee_can_change( $rules, bool $expected ): void {
		update_option( 'cfwc_rules', $rules );

		\Customs_Fees_WooCommerce::instance()->maybe_run_migrations();

		$this->assertSame( $expected ? 'yes' : 'no', get_option( 'cfwc_override_change_affects' ) );
		$this->assertSame( $expected, '' !== $this->notice_html() );
	}

	/**
	 * @testdox Rules added after the update never bring up the notice.
	 */
	public function test_check_runs_once(): void {
		\Customs_Fees_WooCommerce::instance()->maybe_run_migrations();
		update_option( 'cfwc_rules', array( self::rule( 'add', 5 ), self::rule( 'override', 9 ) ) );
		\Customs_Fees_WooCommerce::instance()->maybe_run_migrations();

		$this->assertSame( '', $this->notice_html() );
	}

	/**
	 * @testdox The notice links to the rules, and hides when dismissed or for a customer.
	 */
	public function test_notice_link_dismissal_and_capability(): void {
		update_option( 'cfwc_override_change_affects', 'yes' );
		$html = $this->notice_html();
		$this->assertStringContainsString( 'page=wc-settings&#038;tab=tax&#038;section=customs', $html );
		$this->assertStringContainsString( "dismiss_key: 'override_change'", $html );

		update_option( 'cfwc_dismissed_override_change_notice', true );
		$this->assertSame( '', $this->notice_html() );

		delete_option( 'cfwc_dismissed_override_change_notice' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->assertSame( '', $this->notice_html() );
	}

	/**
	 * Render the notice.
	 *
	 * @return string
	 */
	private function notice_html(): string {
		ob_start();
		( new \CFWC_Admin() )->maybe_show_override_change_notice();
		return trim( (string) ob_get_clean() );
	}
}
