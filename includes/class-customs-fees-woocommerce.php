<?php
/**
 * Main plugin class file for Customs Fees for WooCommerce.
 *
 * Defines the core plugin class and lifecycle handlers.
 *
 * @package CustomsFeesForWooCommerce
 * @since 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin class.
 *
 * @since 1.0.0
 */
final class Customs_Fees_WooCommerce {

	/**
	 * Plugin instance.
	 *
	 * @since 1.0.0
	 * @var Customs_Fees_WooCommerce|null
	 */
	private static $instance = null;

	/**
	 * Plugin loader instance.
	 *
	 * @since 1.0.0
	 * @var CFWC_Loader|null
	 */
	private $loader = null;

	/**
	 * Get plugin instance.
	 *
	 * @since 1.0.0
	 * @return Customs_Fees_WooCommerce
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	private function __construct() {
		// Check dependencies.
		if ( ! $this->check_dependencies() ) {
			return;
		}

		// Handle activation on admin_init like AutomateWoo does.
		add_action( 'admin_init', array( $this, 'maybe_activate' ), 20 );

		// Run data migrations on every request so frontend cart calculations
		// see migrated rules even before any admin user logs in. Guarded by
		// option flags so the work only runs once per site.
		add_action( 'init', array( $this, 'maybe_run_migrations' ), 5 );

		// Initialize the plugin.
		$this->init();
	}

	/**
	 * Check plugin dependencies.
	 *
	 * @since 1.0.0
	 * @return bool True if all dependencies are met.
	 */
	private function check_dependencies() {
		// Check if WooCommerce is active.
		if ( ! $this->is_woocommerce_active() ) {
			add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
			return false;
		}

		return true;
	}

	/**
	 * Check if WooCommerce is active.
	 *
	 * @since 1.0.0
	 * @return bool True if WooCommerce is active.
	 */
	private function is_woocommerce_active() {
		return in_array( 'woocommerce/woocommerce.php', apply_filters( 'active_plugins', get_option( 'active_plugins' ) ), true )
			|| ( is_multisite() && array_key_exists( 'woocommerce/woocommerce.php', get_site_option( 'active_sitewide_plugins', array() ) ) );
	}

	/**
	 * Display admin notice if WooCommerce is not active.
	 *
	 * @since 1.0.0
	 */
	public function woocommerce_missing_notice() {
		?>
		<div class="notice notice-error">
			<p><?php esc_html_e( 'Customs Fees for WooCommerce requires WooCommerce to be installed and active.', 'customs-fees-for-woocommerce' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Initialize the plugin.
	 *
	 * @since 1.0.0
	 */
	private function init() {
		// Load the loader class.
		require_once CFWC_PLUGIN_DIR . 'includes/class-cfwc-loader.php';

		// Initialize the loader.
		$this->loader = CFWC_Loader::instance();
		$this->loader->init();
	}

	/**
	 * Handle activation setup.
	 *
	 * @since 1.0.0
	 */
	public function maybe_activate() {
		if ( get_option( 'cfwc_activated' ) ) {
			// Set activation time for notice display.
			update_option( 'cfwc_activation_time', time() );

			// Set default options.
			if ( false === get_option( 'cfwc_rules' ) ) {
				add_option( 'cfwc_rules', array() );
			}
			// maybe_run_migrations() stores cfwc_version. It runs earlier, on `init`.

			// Clear the activation flag.
			delete_option( 'cfwc_activated' );
		}

		// Per-rule field migration is now run unconditionally on `init` via
		// maybe_run_migrations() so frontend requests see migrated data
		// before any admin user logs in.
	}

	/**
	 * Run idempotent data migrations on every request.
	 *
	 * Guarded by dedicated option flags so each migration runs at most once
	 * per site. Hooked early on `init` so the calculator sees migrated rules
	 * during checkout calculations even before any admin page is loaded.
	 *
	 * @since 1.2.0
	 */
	public function maybe_run_migrations() {
		// Read before the version bump below. False means that no version was
		// stored; maybe_scan() decides if that is a fresh install.
		$previous_version = get_option( 'cfwc_version' );

		// Migration: per-rule valuation fields (rule_id, valuation_method,
		// base_includes) introduced for the per-rule valuation feature.
		//
		// add_option() is atomic at the DB layer: only the first concurrent
		// request after upgrade succeeds, so the migration body runs exactly
		// once even if multiple PHP workers hit init() in parallel. Using a
		// non-atomic get_option/update_option pair here previously allowed
		// concurrent workers to each read the pre-migration rules and race
		// their update_option('cfwc_rules', ...) writes.
		if ( add_option( 'cfwc_rules_migrated_perrule_valuation', 1 ) ) {
			if ( class_exists( 'CFWC_Settings' ) && method_exists( 'CFWC_Settings', 'migrate_rules' ) ) {
				$rules = get_option( 'cfwc_rules', array() );
				$rules = CFWC_Settings::migrate_rules( $rules );
				update_option( 'cfwc_rules', $rules );
			}
			delete_transient( 'cfwc_rules_cache' );
		}

		// Check once if the override change in 1.4.1 can change fees here. Read only.
		if ( false === get_option( 'cfwc_override_change_affects' ) && class_exists( 'CFWC_Rule_Matcher' ) ) {
			add_option( 'cfwc_override_change_affects', CFWC_Rule_Matcher::override_change_affects( get_option( 'cfwc_rules', array() ) ) ? 'yes' : 'no' );
		}

		// Scan once for rules that came from the presets removed in 1.4.0.
		// Read only: cfwc_rules is not changed, so the rules cache stays valid.
		if ( class_exists( 'CFWC_Legacy_Presets' ) && ! CFWC_Legacy_Presets::maybe_scan( $previous_version ) ) {
			// The result of a fresh install was not stored. Do not store the version
			// here, or the next request treats the site as an upgrade.
			return;
		}

		// Keep cfwc_version aligned with the running plugin so future
		// migrations can gate on version_compare against the real release.
		if ( defined( 'CFWC_VERSION' ) && get_option( 'cfwc_version' ) !== CFWC_VERSION ) {
			update_option( 'cfwc_version', CFWC_VERSION );
		}
	}

	/**
	 * Get the plugin loader.
	 *
	 * @since 1.0.0
	 * @return CFWC_Loader|null The loader instance.
	 */
	public function get_loader() {
		return $this->loader;
	}

	/**
	 * Cloning is forbidden.
	 *
	 * @since 1.0.0
	 */
	public function __clone() {
		_doing_it_wrong( __FUNCTION__, esc_html__( 'Cloning is forbidden.', 'customs-fees-for-woocommerce' ), '1.0.0' );
	}

	/**
	 * Unserializing instances of this class is forbidden.
	 *
	 * @since 1.0.0
	 */
	public function __wakeup() {
		_doing_it_wrong( __FUNCTION__, esc_html__( 'Unserializing instances of this class is forbidden.', 'customs-fees-for-woocommerce' ), '1.0.0' );
	}

	/**
	 * Initialize the plugin on plugins_loaded.
	 *
	 * @since 1.0.0
	 */
	public static function plugin_init() {
		// Check if WooCommerce is active.
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		// Global for backwards compatibility.
		$GLOBALS['customs_fees_woocommerce'] = self::instance();
	}

	/**
	 * Plugin activation handler.
	 *
	 * @since 1.0.0
	 */
	public static function activate() {
		// Just set activation flag - nothing else!
		add_option( 'cfwc_activated', true );
	}

	/**
	 * Plugin deactivation handler.
	 *
	 * @since 1.0.0
	 */
	public static function deactivate() {
		// Clear activation time and dismissed notice.
		delete_option( 'cfwc_activation_time' );
		delete_option( 'cfwc_dismissed_setup_notice' );

		// Clear cache transient.
		delete_transient( 'cfwc_rules_cache' );
	}

	/**
	 * Plugin uninstall handler.
	 *
	 * @since 1.0.0
	 */
	public static function uninstall() {
		// Check if we should remove data.
		$remove_data = apply_filters( 'cfwc_uninstall_remove_data', true );

		if ( ! $remove_data ) {
			return;
		}

		// Remove options.
		delete_option( 'cfwc_rules' );
		delete_option( 'cfwc_version' );
		delete_option( 'cfwc_legacy_presets_scanned' );
		delete_option( 'cfwc_legacy_preset_rules' );
		delete_option( 'cfwc_dismissed_legacy_presets_notice' );
		delete_option( 'cfwc_override_change_affects' );
		delete_option( 'cfwc_dismissed_override_change_notice' );

		// Remove transients.
		delete_transient( 'cfwc_rules_cache' );

		// Remove product meta - using direct queries for complete cleanup during uninstall.
		// Note: These queries use meta_key which can be slower, but this is acceptable for uninstall operations which only run once when the plugin is deleted.
		global $wpdb;

		// Remove HS code meta.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		$wpdb->delete(
			$wpdb->postmeta,
			array( 'meta_key' => '_cfwc_hs_code' ) // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		);
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		// Remove country of origin meta.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		$wpdb->delete(
			$wpdb->postmeta,
			array( 'meta_key' => '_cfwc_country_of_origin' ) // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		);
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		// Clear any cached data.
		wp_cache_flush();
	}
}
