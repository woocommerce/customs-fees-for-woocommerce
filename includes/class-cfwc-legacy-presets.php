<?php
/**
 * Finds saved rules that look like they came from the removed presets.
 *
 * @package CustomsFeesForWooCommerce
 * @since   1.4.1
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CFWC_Legacy_Presets class.
 *
 * Release 1.4.0 removed the built-in rate presets. A preset copied its rules
 * into cfwc_rules with no origin marker, so this class compares each saved
 * rule with the frozen signature table in includes/data/. It never changes a
 * rule: it records matches in its own option, once per site, and answers
 * whether a rule still matches when the admin screens render.
 *
 * @since 1.4.1
 */
class CFWC_Legacy_Presets {

	/**
	 * Flag option: the scan ran on this site. Written once with add_option().
	 *
	 * @var string
	 */
	const SCANNED_OPTION = 'cfwc_legacy_presets_scanned';

	/**
	 * Result option: scan date, plugin version and the matched rules.
	 *
	 * @var string
	 */
	const RESULT_OPTION = 'cfwc_legacy_preset_rules';

	/**
	 * Dismissal option of the one-time notice, written by the
	 * cfwc_dismiss_settings_notice AJAX action with the key legacy_presets,
	 * and by maybe_scan() on a fresh install or a failed scan.
	 *
	 * @var string
	 */
	const DISMISSED_OPTION = 'cfwc_dismissed_legacy_presets_notice';

	/**
	 * Guide link used until the duty-solutions guide is published.
	 *
	 * @var string
	 */
	const DEFAULT_DUTY_GUIDE_URL = 'https://woocommerce.com/document/customs-fees/';

	/**
	 * Signature table keyed by signature_key(), loaded on first use.
	 *
	 * @var array<string,array<int,string>>|null
	 */
	private static $signatures = null;

	/**
	 * Live matches for the stored rules, cached for the request.
	 *
	 * @var array<string,array{presets:array<int,string>}>|null
	 */
	private static $live_matches = null;

	/**
	 * Register the hooks.
	 *
	 * @since 1.4.1
	 */
	public static function init() {
		// A change to the rules or the scan result in this request drops the cached live matches.
		foreach ( array( 'cfwc_rules', self::RESULT_OPTION ) as $option ) {
			add_action( 'add_option_' . $option, array( __CLASS__, 'clear_live_matches_cache' ) );
			add_action( 'update_option_' . $option, array( __CLASS__, 'clear_live_matches_cache' ) );
			add_action( 'delete_option_' . $option, array( __CLASS__, 'clear_live_matches_cache' ) );
		}

		if ( is_admin() ) {
			add_action( 'admin_notices', array( __CLASS__, 'maybe_show_notice' ) );
		}
	}

	/**
	 * Forget the live matches cached for this request.
	 *
	 * @internal
	 *
	 * @since 1.4.1
	 */
	public static function clear_live_matches_cache() {
		self::$live_matches = null;
	}

	/**
	 * Show the one-time notice about rules from removed presets.
	 *
	 * Checks, in this order: capability, dismissal, scan result. The count
	 * is computed now, so edited or deleted rules no longer count. The short
	 * text shows only when the scan found no match; when it found matches
	 * and none still match, the merchant already changed them and there is
	 * no notice.
	 *
	 * @internal
	 *
	 * @since 1.4.1
	 */
	public static function maybe_show_notice() {
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- manage_woocommerce is a standard WooCommerce capability.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		if ( get_option( self::DISMISSED_OPTION ) ) {
			return;
		}

		$result = get_option( self::RESULT_OPTION );
		if ( ! is_array( $result ) || ! empty( $result['error'] ) || ! empty( $result['fresh_install'] ) ) {
			return;
		}

		$count = count( self::get_live_matches() );

		if ( $count > 0 ) {
			$message = sprintf(
				/* translators: %d: number of rules. */
				_n(
					'Customs Fees no longer ships rate presets. %d of your rules appears to come from a preset we no longer maintain, so its rate may be out of date. Please review it.',
					'Customs Fees no longer ships rate presets. %d of your rules appear to come from presets we no longer maintain, so their rates may be out of date. Please review them.',
					$count,
					'customs-fees-for-woocommerce'
				),
				$count
			);
		} elseif ( empty( $result['rules'] ) ) {
			$message = __( 'Customs Fees no longer ships rate presets. Your rules are unchanged.', 'customs-fees-for-woocommerce' );
		} else {
			return;
		}

		$rules_url = admin_url( 'admin.php?page=wc-settings&tab=tax&section=customs' );
		?>
		<div class="notice notice-warning is-dismissible cfwc-legacy-presets-notice" data-dismiss-key="legacy_presets">
			<p>
				<?php echo esc_html( $message ); ?>
				<a href="<?php echo esc_url( $rules_url ); ?>"><?php esc_html_e( 'Open rules', 'customs-fees-for-woocommerce' ); ?></a>
				|
				<a href="<?php echo esc_url( self::get_duty_guide_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Read the duty-solutions guide', 'customs-fees-for-woocommerce' ); ?></a>
			</p>
		</div>
		<script>
			jQuery( function ( $ ) {
				$( document ).on( 'click', '.cfwc-legacy-presets-notice .notice-dismiss', function () {
					$.post( ajaxurl, {
						action: 'cfwc_dismiss_settings_notice',
						dismiss_key: 'legacy_presets',
						nonce: '<?php echo esc_js( wp_create_nonce( 'cfwc_dismiss_settings_notice' ) ); ?>'
					} );
				} );
			} );
		</script>
		<?php
	}

	/**
	 * Print the permanent notice on the settings screen.
	 *
	 * Not dismissible. The inline class keeps it where it is printed, in
	 * the place of the old preset loader.
	 *
	 * @since 1.4.1
	 */
	public static function render_rates_notice() {
		$links = array(
			array( 'https://hts.usitc.gov/', __( 'USITC Harmonized Tariff Schedule', 'customs-fees-for-woocommerce' ) ),
			array( 'https://ustr.gov/', __( 'USTR', 'customs-fees-for-woocommerce' ) ),
			array( 'https://www.cbp.gov/trade', __( 'CBP', 'customs-fees-for-woocommerce' ) ),
			array( self::get_duty_guide_url(), __( 'Duty-solutions guide', 'customs-fees-for-woocommerce' ) ),
		);
		?>
		<div class="notice notice-info inline cfwc-rates-notice">
			<p>
				<?php esc_html_e( 'Tariffs and import taxes change often. Customs Fees applies only the rules you configure, and you are responsible for keeping them current.', 'customs-fees-for-woocommerce' ); ?>
			</p>
			<p>
				<?php esc_html_e( 'Check current rates:', 'customs-fees-for-woocommerce' ); ?>
				<?php
				$link_html = array();
				foreach ( $links as $link ) {
					$link_html[] = '<a href="' . esc_url( $link[0] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $link[1] ) . '</a>';
				}
				echo wp_kses_post( implode( ' | ', $link_html ) );
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Rule ids that should carry the "From a removed preset" badge now.
	 *
	 * @since 1.4.1
	 * @param mixed $rules Rules to check, or null for the stored cfwc_rules.
	 * @return array<int,string>
	 */
	public static function get_legacy_rule_ids( $rules = null ) {
		return array_map( 'strval', array_keys( self::get_live_matches( $rules ) ) );
	}

	/**
	 * Badge markup for the rules table.
	 *
	 * @since 1.4.1
	 * @return string
	 */
	public static function badge_html() {
		return ' <span class="cfwc-legacy-preset-badge" title="' .
			esc_attr__( 'This rule matches a rule from a preset that Customs Fees no longer ships. Its rate may be out of date.', 'customs-fees-for-woocommerce' ) .
			'">' . esc_html__( 'From a removed preset', 'customs-fees-for-woocommerce' ) . '</span>';
	}

	/**
	 * URL of the duty-solutions guide.
	 *
	 * @since 1.4.1
	 * @return string
	 */
	public static function get_duty_guide_url() {
		/**
		 * Filter the URL of the duty-solutions guide linked from the notices.
		 *
		 * @since 1.4.1
		 * @param string $url Guide URL.
		 */
		$url = apply_filters( 'cfwc_duty_guide_url', self::DEFAULT_DUTY_GUIDE_URL );

		if ( ! is_string( $url ) || '' === trim( $url ) ) {
			return self::DEFAULT_DUTY_GUIDE_URL;
		}

		$url = esc_url_raw( trim( $url ) );

		return '' === $url ? self::DEFAULT_DUTY_GUIDE_URL : $url;
	}

	/**
	 * Run the scan once per site.
	 *
	 * Called from Customs_Fees_WooCommerce::maybe_run_migrations(). The flag
	 * stops a second scan. add_option() with a constant value is atomic, so of
	 * several concurrent requests only the one that takes the flag stores its
	 * result.
	 *
	 * Rules from 1.0.0 to 1.1.9 have no rule_id until the valuation migration
	 * adds it. While a matching rule has no rule_id, the scan waits: it takes no
	 * flag and stores nothing. It runs on the first request after the ids are
	 * saved, by the migration or, if the migration did not finish, by the next
	 * save of the settings.
	 *
	 * A fresh install has no stored cfwc_version and no rules. The version
	 * alone is not enough: a subsite network-activated on 1.0.0 to 1.1.9 never
	 * stored it, but can hold preset rules.
	 *
	 * A fresh install or a failed scan can never show the one-time notice, so
	 * the scan also marks it dismissed. That option is autoloaded, and
	 * maybe_show_notice() then returns before it reads the result option,
	 * which is not.
	 *
	 * When the result cannot be stored, the flag is removed again, so the
	 * next request scans again. On a fresh install the caller must then not
	 * store cfwc_version, or the next request treats the site as an upgrade.
	 *
	 * @since 1.4.1
	 * @param string|false $previous_version The cfwc_version stored before this request; false when none was stored.
	 * @return bool False when the result of a fresh install could not be stored. True in every other case,
	 *              also when another request took the flag first.
	 */
	public static function maybe_scan( $previous_version ) {
		if ( get_option( self::SCANNED_OPTION ) ) {
			return true;
		}

		$result = array(
			'scanned_at'    => time(),
			'version'       => defined( 'CFWC_VERSION' ) ? CFWC_VERSION : '',
			'fresh_install' => false,
			'rules'         => array(),
		);

		try {
			$rules = get_option( 'cfwc_rules', array() );

			// A fresh install never had the presets, so there is nothing to find.
			$result['fresh_install'] = false === $previous_version && empty( $rules );
			if ( ! $result['fresh_install'] ) {
				if ( self::has_match_without_id( $rules ) ) {
					return true;
				}
				$result['rules'] = self::find_matches( $rules );
			}
		} catch ( Throwable $e ) {
			$result['error'] = $e->getMessage();
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error(
					'Legacy preset scan failed: ' . $e->getMessage(),
					array( 'source' => 'customs-fees' )
				);
			}
		}

		if ( ! add_option( self::SCANNED_OPTION, 1 ) ) {
			return true;
		}

		// update_option() also returns false when the stored value is already the same.
		if ( ! update_option( self::RESULT_OPTION, $result, false ) && get_option( self::RESULT_OPTION ) !== $result ) {
			delete_option( self::SCANNED_OPTION );
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error(
					'Legacy preset scan result could not be saved. The next request scans again.',
					array( 'source' => 'customs-fees' )
				);
			}
			return ! $result['fresh_install'];
		}

		if ( $result['fresh_install'] || isset( $result['error'] ) ) {
			update_option( self::DISMISSED_OPTION, true );
		}

		return true;
	}

	/**
	 * Whether a rule from a removed preset still waits for its rule_id.
	 *
	 * @since 1.4.1
	 * @param mixed $rules Rules as stored in cfwc_rules.
	 * @return bool
	 */
	private static function has_match_without_id( $rules ) {
		foreach ( (array) $rules as $rule ) {
			if ( is_array( $rule ) && empty( $rule['rule_id'] ) && isset( self::get_signatures()[ self::signature_key( $rule ) ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Find the rules whose signature is in the removed preset table.
	 *
	 * @internal
	 *
	 * @since 1.4.1
	 * @param mixed $rules Rules as stored in cfwc_rules.
	 * @return array<string,array{presets:array<int,string>}> Matches keyed by rule_id.
	 */
	public static function find_matches( $rules ) {
		$matches = array();
		if ( ! is_array( $rules ) ) {
			return $matches;
		}

		$signatures = self::get_signatures();
		foreach ( $rules as $rule ) {
			if ( ! is_array( $rule ) || empty( $rule['rule_id'] ) || ! is_scalar( $rule['rule_id'] ) ) {
				continue;
			}
			$key = self::signature_key( $rule );
			if ( isset( $signatures[ $key ] ) ) {
				$matches[ (string) $rule['rule_id'] ] = array( 'presets' => $signatures[ $key ] );
			}
		}

		return $matches;
	}

	/**
	 * Matches from the scan that still exist and still match now.
	 *
	 * Re-checks the signature on every call, so an edited rule drops out
	 * without any change to the save path.
	 *
	 * @internal
	 *
	 * @since 1.4.1
	 * @param mixed $rules Rules to check, or null for the stored cfwc_rules.
	 * @return array<string,array{presets:array<int,string>}> Matches keyed by rule_id.
	 */
	public static function get_live_matches( $rules = null ) {
		$result = get_option( self::RESULT_OPTION );
		if ( ! is_array( $result ) || empty( $result['rules'] ) || ! is_array( $result['rules'] ) ) {
			return array();
		}

		if ( null !== $rules ) {
			return array_intersect_key( self::find_matches( $rules ), $result['rules'] );
		}

		if ( null === self::$live_matches ) {
			self::$live_matches = array_intersect_key( self::find_matches( get_option( 'cfwc_rules', array() ) ), $result['rules'] );
		}

		return self::$live_matches;
	}

	/**
	 * Reduce a rule to the fields a preset fixed, normalized as the save path does.
	 *
	 * Used for the signature table and for stored rules, so both sides go
	 * through the same code. Empty country fields fall back to the legacy keys,
	 * as admin.js and the rules table read them.
	 *
	 * @internal
	 *
	 * @since 1.4.1
	 * @param mixed $rule A rule.
	 * @return string The key, or '' when the value is not a rule.
	 */
	public static function signature_key( $rule ) {
		if ( ! is_array( $rule ) ) {
			return '';
		}

		$from = self::text( $rule, 'from_country' );
		if ( '' === $from ) {
			$from = self::text( $rule, 'origin_country' );
		}
		$to = self::text( $rule, 'to_country' );
		if ( '' === $to ) {
			$to = self::text( $rule, 'country' );
		}

		$type       = self::text( $rule, 'type' );
		$match_type = self::text( $rule, 'match_type' );
		$rate       = isset( $rule['rate'] ) && is_numeric( $rule['rate'] ) ? (float) $rule['rate'] : 0.0;

		// The matcher splits the pattern on commas and trims each part.
		$hs_parts = array_filter(
			array_map( 'trim', explode( ',', self::text( $rule, 'hs_code_pattern' ) ) ),
			'strlen'
		);

		return (string) wp_json_encode(
			array(
				$from,
				$to,
				self::text( $rule, 'label' ),
				'' === $type ? 'percentage' : $type,
				sprintf( '%.4F', $rate ),
				implode( ',', $hs_parts ),
				'' === $match_type ? 'all' : $match_type,
			)
		);
	}

	/**
	 * The signature table, keyed by signature_key(), with the preset names.
	 *
	 * Loads includes/data/legacy-preset-signatures.php on first use only.
	 *
	 * @since 1.4.1
	 * @return array<string,array<int,string>>
	 */
	private static function get_signatures() {
		if ( null === self::$signatures ) {
			self::$signatures = array();
			$rows             = require __DIR__ . '/data/legacy-preset-signatures.php';
			foreach ( (array) $rows as $row ) {
				$key = self::signature_key( $row );
				if ( ! isset( self::$signatures[ $key ] ) ) {
					self::$signatures[ $key ] = array();
				}
				if ( ! in_array( $row['preset_name'], self::$signatures[ $key ], true ) ) {
					self::$signatures[ $key ][] = $row['preset_name'];
				}
			}
		}

		return self::$signatures;
	}

	/**
	 * Read a text field the way the settings save path stores it.
	 *
	 * @param array  $rule  A rule.
	 * @param string $field Field name.
	 * @return string
	 */
	private static function text( array $rule, $field ) {
		if ( ! isset( $rule[ $field ] ) || ! is_scalar( $rule[ $field ] ) ) {
			return '';
		}

		return wp_specialchars_decode( sanitize_text_field( (string) $rule[ $field ] ), ENT_QUOTES );
	}
}
