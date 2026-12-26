<?php
/**
 * Plugin loader class.
 *
 * Handles the plugin initialization and hook registration.
 *
 * @package CustomsFeesForWooCommerce
 * @since 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CFWC_Loader class.
 *
 * @since 1.0.0
 */
class CFWC_Loader {

	/**
	 * The single instance of the class.
	 *
	 * @since 1.0.0
	 * @var CFWC_Loader|null
	 */
	protected static $instance = null;

	/**
	 * Calculator instance.
	 *
	 * @since 1.0.0
	 * @var CFWC_Calculator|null
	 */
	private $calculator = null;

	/**
	 * Main instance.
	 *
	 * Ensures only one instance of the class is loaded or can be loaded.
	 *
	 * @since 1.0.0
	 * @return CFWC_Loader Main instance.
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
	public function __construct() {
		// Constructor intentionally left empty.
		// Use init() method for initialization.
	}

	/**
	 * Initialize the loader.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		// Load dependencies first.
		$this->load_dependencies();

		// Initialize classes.
		$this->init_classes();

		// Register hooks.
		$this->register_hooks();
	}

	/**
	 * Load plugin dependencies.
	 *
	 * @since 1.0.0
	 */
	private function load_dependencies() {
		// Get plugin directory with defensive check for PHPStan.
		$plugin_dir = defined( 'CFWC_PLUGIN_DIR' ) ? CFWC_PLUGIN_DIR : plugin_dir_path( __DIR__ );

		// Load core classes.
		require_once $plugin_dir . 'includes/class-cfwc-settings.php';
		require_once $plugin_dir . 'includes/class-cfwc-rule-matcher.php';
		require_once $plugin_dir . 'includes/class-cfwc-calculator.php';
		require_once $plugin_dir . 'includes/class-cfwc-products.php';
		require_once $plugin_dir . 'includes/class-cfwc-products-variation-support.php';
		require_once $plugin_dir . 'includes/class-cfwc-display.php';
		require_once $plugin_dir . 'includes/class-cfwc-emails.php';
		require_once $plugin_dir . 'includes/class-cfwc-templates.php';
		require_once $plugin_dir . 'includes/class-cfwc-legacy-presets.php';

		// Load admin classes if in admin.
		if ( is_admin() ) {
			require_once $plugin_dir . 'includes/admin/class-cfwc-admin.php';
			// Include export/import handler for CSV functionality.
			require_once $plugin_dir . 'includes/class-cfwc-export-import.php';
			// Include onboarding handler.
			require_once $plugin_dir . 'includes/admin/class-cfwc-onboarding.php';
		}
	}

	/**
	 * Initialize classes.
	 *
	 * @since 1.0.0
	 */
	private function init_classes() {
		// Initialize settings.
		$settings = new CFWC_Settings();
		$settings->init();

		// Initialize products (doesn't have init method).
		new CFWC_Products();

		// Initialize display (constructor handles initialization).
		new CFWC_Display();

		// Initialize emails.
		$emails = new CFWC_Emails();
		$emails->init();

		// Initialize templates.
		$templates = new CFWC_Templates();
		$templates->init();

		// Rules that came from the removed presets: cache hooks on every request, the notice in admin only.
		CFWC_Legacy_Presets::init();

		// Initialize admin if in admin.
		if ( is_admin() ) {
			$admin = new CFWC_Admin();
			$admin->init();

			// Initialize export/import handler.
			new CFWC_Export_Import();

			// Initialize onboarding handler.
			new CFWC_Onboarding();
		}

		// Initialize calculator for later use.
		$this->calculator = new CFWC_Calculator();
		$this->calculator->init();
	}

	/**
	 * Register plugin hooks.
	 *
	 * @since 1.0.0
	 */
	private function register_hooks() {
		// Core plugin hooks.
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'before_woocommerce_init', array( $this, 'declare_compatibility' ) );

		// Cart calculation hooks.
		add_action( 'woocommerce_cart_calculate_fees', array( $this, 'add_customs_fees' ) );

		// Plugin action links.
		$plugin_basename = defined( 'CFWC_PLUGIN_BASENAME' ) ? CFWC_PLUGIN_BASENAME : 'customs-fees-for-woocommerce/customs-fees-for-woocommerce.php';
		add_filter( 'plugin_action_links_' . $plugin_basename, array( $this, 'add_action_links' ) );

		// Plugin row meta links (Docs, Feature Request).
		add_filter( 'plugin_row_meta', array( $this, 'add_plugin_row_meta' ), 10, 2 );

		// Admin hooks.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

		// AJAX hooks.
		add_action( 'wp_ajax_cfwc_save_rules', array( $this, 'ajax_save_rules' ) );
		add_action( 'wp_ajax_cfwc_delete_rule', array( $this, 'ajax_delete_rule' ) );
		add_action( 'wp_ajax_cfwc_load_template', array( $this, 'ajax_load_template' ) );

		// Add custom cron schedules if needed.
		add_filter( 'cron_schedules', array( $this, 'add_cron_schedules' ) );
	}

	/**
	 * Load plugin textdomain.
	 *
	 * @since 1.0.0
	 * @deprecated 1.0.1 WordPress automatically loads translations for plugins hosted on WordPress.org since 4.6
	 */
	public function load_textdomain() {
		// WordPress 4.6+ automatically loads translations for plugins hosted on WordPress.org.
		// This method is kept empty for backward compatibility.
		// Translations are loaded automatically by WordPress.
	}

	/**
	 * Declare compatibility with WooCommerce features.
	 *
	 * @since 1.0.0
	 */
	public function declare_compatibility() {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			// HPOS compatibility.
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				CFWC_PLUGIN_FILE,
				true
			);

			// Cart/Checkout blocks compatibility.
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'cart_checkout_blocks',
				CFWC_PLUGIN_FILE,
				true
			);
		}
	}

	/**
	 * Add customs fees to cart.
	 *
	 * @since 1.0.0
	 * @param WC_Cart $cart Cart object.
	 */
	public function add_customs_fees( $cart ) {
		// Don't add fees in admin or if cart is empty.
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}

		if ( $cart->is_empty() ) {
			return;
		}

		// A cloned cart (a Subscriptions recurring cart) does not own the session and may ship nothing.
		$is_main_cart = $cart === WC()->cart;

		if ( ! $is_main_cart && ! $this->should_charge_cloned_cart( $cart ) ) {
			return;
		}

		// Calculate fees using calculator. Entries come back through the cfwc_calculated_fees
		// filter, so drop anything the display and order meta could not render.
		$fees = $this->usable_fee_entries( $this->calculator->calculate_fees( $cart ) );

		// Debug logging for calculated fees.
		$this->debug_log( 'Calculated Fees', $fees );

		if ( $is_main_cart ) {
			WC()->session->set( 'cfwc_fees_breakdown', $fees );
			if ( ! empty( $fees ) && class_exists( 'CFWC_Settings' ) ) {
				WC()->session->set( 'cfwc_tooltip_text', CFWC_Settings::get_default_help_text() );
			}
		}

		if ( empty( $fees ) ) {
			return;
		}

		// A customs fee already on the cart stands, such as one a renewal cart restored
		// from its order, so the session must not describe ours instead.
		if ( $this->has_customs_fee( $cart ) ) {
			if ( $is_main_cart ) {
				WC()->session->set( 'cfwc_fees_breakdown', array() );
			}
			$this->debug_log( 'Customs Fees Not Added', 'The cart already has a customs fee.' );
			return;
		}

		// Each fee carries its own breakdown for display and order meta.
		foreach ( $this->get_cart_fee_args( $fees ) as $fee_args ) {
			$added = $cart->fees_api()->add_fee( $fee_args );
			if ( is_wp_error( $added ) ) {
				// The shopper is not charged this amount, so leave a trace in the logs of every store.
				wc_get_logger()->error(
					sprintf( 'The fee "%1$s" of %2$s was not added to the cart: %3$s', $fee_args['name'], $fee_args['amount'], $added->get_error_message() ),
					array( 'source' => 'customs-fees' )
				);
				continue;
			}

			$this->debug_log(
				'Added Customs Fee',
				array(
					'name'            => $fee_args['name'],
					'total'           => $fee_args['amount'],
					'breakdown_count' => count( $fee_args['cfwc_breakdown'] ),
				)
			);
		}
	}

	/**
	 * Whether the cart already has a fee that this plugin adds.
	 *
	 * A fee restored from an order has no breakdown, only its name and the id that WooCommerce makes from it.
	 *
	 * @since 1.4.1
	 * @param WC_Cart $cart Cart object.
	 * @return bool
	 */
	private function has_customs_fee( $cart ) {
		$fee_id = sanitize_title( self::get_fee_name() );

		foreach ( $cart->fees_api()->get_fees() as $id => $fee ) {
			$is_restored = sanitize_title( $fee->name ) === (string) $id && self::is_customs_fee_name( $fee->name );
			if ( isset( $fee->cfwc_breakdown ) || $fee_id === (string) $id || $is_restored ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Build the cart fees: one for each tax setting among the entries.
	 *
	 * Entries that share one tax setting give one fee. So do all entries when taxes are off, and when
	 * the entries of one tax setting add up to less than zero, because WooCommerce spreads the tax of
	 * a negative fee over the whole cart.
	 *
	 * @since 1.4.1
	 * @param array $fees Usable fee entries.
	 * @return array Arguments for WC_Cart_Fees::add_fee().
	 */
	private function get_cart_fee_args( $fees ) {
		$groups  = array();
		$amounts = array();
		$free    = array();

		foreach ( $fees as $fee ) {
			$amount = (float) $fee['amount'];
			if ( 0.0 === $amount ) {
				$free[] = $fee;
				continue;
			}
			$group              = CFWC_Calculator::get_tax_group( ! empty( $fee['taxable'] ), $fee['tax_class'] ?? '' );
			$groups[ $group ][] = $fee;
			$amounts[ $group ]  = ( $amounts[ $group ] ?? 0.0 ) + $amount;
		}

		if ( ! wc_tax_enabled() || ! $groups || min( $amounts ) < 0 ) {
			return array( $this->combine_fees( $fees ) );
		}

		// The untaxed group goes first and keeps the known name and id.
		$untaxed = CFWC_Calculator::get_tax_group( false );
		if ( isset( $groups[ $untaxed ] ) ) {
			$groups = array( $untaxed => $groups[ $untaxed ] ) + $groups;
		}

		$several       = count( $groups ) > 1;
		$several_taxed = count( $groups ) - (int) isset( $groups[ $untaxed ] ) > 1;
		$first         = array_key_first( $groups );
		$fee_args      = array();

		foreach ( $groups as $group => $group_fees ) {
			$args = $this->combine_fees( $group_fees );

			if ( $several && $untaxed !== $group ) {
				$args['tax_class'] = substr( $group, strlen( CFWC_Calculator::get_tax_group( true ) ) );
				$args['name']      = $several_taxed ? self::get_tax_class_fee_name( $args['tax_class'] ) : self::get_taxable_fee_name();
				// WooCommerce cuts an id made from the name at 200 characters and drops a fee with a known id.
				$args['id'] = 'cfwc-' . $group;
			}

			if ( $several ) {
				// The order meta lists the entries of all fees.
				$args['cfwc_full_breakdown'] = $fees;
				$args['cfwc_is_first']       = $first === $group;
			}

			// The first fee also lists the entries of zero, which have no effect on its tax.
			if ( $free && $first === $group ) {
				$args['cfwc_breakdown'] = $several ? array_merge( $group_fees, $free ) : $fees;
			}

			$fee_args[] = $args;
		}

		return $fee_args;
	}

	/**
	 * Combine fee entries into one cart fee.
	 *
	 * @since 1.4.1
	 * @param array $fees Usable fee entries.
	 * @return array Arguments for WC_Cart_Fees::add_fee().
	 */
	private function combine_fees( $fees ) {
		$total_amount = 0.0;
		$any_taxable  = false;
		$tax_class    = '';

		foreach ( $fees as $fee ) {
			$total_amount += (float) $fee['amount'];
			if ( ! empty( $fee['taxable'] ) ) {
				$any_taxable = true;
			}
			// Use the first tax class found.
			if ( empty( $tax_class ) && ! empty( $fee['tax_class'] ) ) {
				$tax_class = (string) $fee['tax_class'];
			}
		}

		return array(
			'name'           => self::get_fee_name(),
			'amount'         => $total_amount,
			'taxable'        => $any_taxable,
			'tax_class'      => $tax_class,
			'cfwc_breakdown' => $fees,
		);
	}

	/**
	 * Whether a name is one that this plugin gives to a cart fee.
	 *
	 * Any text is accepted in place of the tax class name, because the store can rename or delete
	 * the class after the order that a fee is restored from.
	 *
	 * @internal
	 *
	 * @since 1.4.1
	 * @param string $name Fee name.
	 * @return bool
	 */
	public static function is_customs_fee_name( $name ) {
		$name = (string) $name;
		if ( self::get_fee_name() === $name || self::get_taxable_fee_name() === $name ) {
			return true;
		}

		$parts  = explode( "\n", self::format_tax_class_fee_name( "\n" ), 2 );
		$before = $parts[0];
		$after  = $parts[1] ?? '';

		return strlen( $name ) > strlen( $before . $after )
			&& ( '' === $before || 0 === strpos( $name, $before ) )
			&& ( '' === $after || substr( $name, -strlen( $after ) ) === $after );
	}

	/**
	 * Name of the only fee, or of the untaxed fee when there are several.
	 *
	 * @since 1.4.1
	 * @return string
	 */
	private static function get_fee_name() {
		return __( 'Customs & Import Fees', 'customs-fees-for-woocommerce' );
	}

	/**
	 * Name of the taxed fee beside an untaxed one.
	 *
	 * @since 1.4.1
	 * @return string
	 */
	private static function get_taxable_fee_name() {
		/* translators: %s: Fee name, "Customs & Import Fees". Shoppers see this for the part of the fees that is taxed. */
		return sprintf( __( '%s (taxable)', 'customs-fees-for-woocommerce' ), self::get_fee_name() );
	}

	/**
	 * Name of a taxed fee when several tax classes apply.
	 *
	 * @since 1.4.1
	 * @param string $tax_class Tax class slug, empty for the standard class.
	 * @return string
	 */
	private static function get_tax_class_fee_name( $tax_class ) {
		$class_name = __( 'Standard rate', 'customs-fees-for-woocommerce' );

		foreach ( WC_Tax::get_tax_rate_classes() as $class ) {
			if ( $tax_class === $class->slug ) {
				$class_name = $class->name;
			}
		}

		return self::format_tax_class_fee_name( $class_name );
	}

	/**
	 * Put a tax class name into the name of a taxed fee.
	 *
	 * @since 1.4.1
	 * @param string $class_name Tax class name.
	 * @return string
	 */
	private static function format_tax_class_fee_name( $class_name ) {
		/* translators: 1: Fee name, "Customs & Import Fees". 2: Tax class name, such as "Reduced rate". */
		return sprintf( __( '%1$s (%2$s)', 'customs-fees-for-woocommerce' ), self::get_fee_name(), $class_name );
	}

	/**
	 * Keep only the fee entries the display and order meta can render.
	 *
	 * @since 1.3.6
	 * @param mixed $fees Fee entries, as returned through the cfwc_calculated_fees filter.
	 * @return array Entries with a label and a numeric amount.
	 */
	private function usable_fee_entries( $fees ) {
		$usable = array();

		foreach ( (array) $fees as $fee ) {
			if ( is_array( $fee ) && isset( $fee['label'], $fee['amount'] ) && is_numeric( $fee['amount'] ) ) {
				$usable[] = $fee;
			}
		}

		return $usable;
	}

	/**
	 * Whether a cloned cart should be charged a customs fee.
	 *
	 * @since 1.3.6
	 * @param WC_Cart $cart Cart object.
	 * @return bool
	 */
	private function should_charge_cloned_cart( $cart ) {
		// Core reports needs_shipping() false for every cart when the store has no
		// shipping methods, so the flag is only meaningful once shipping is configured.
		if ( ! wc_shipping_enabled() || 0 === wc_get_shipping_method_count( true ) ) {
			return true;
		}

		// Subscriptions marks a one-time-shipping recurring cart as not shipping through
		// the woocommerce_cart_needs_shipping filter, which is the only signal it gives.
		return (bool) $cart->needs_shipping();
	}

	/**
	 * Add plugin action links.
	 *
	 * @since 1.0.0
	 * @param array $links Existing links.
	 * @return array Modified links.
	 */
	public function add_action_links( $links ) {
		$plugin_links = array(
			'<a href="' . admin_url( 'admin.php?page=wc-settings&tab=tax&section=customs' ) . '">' . esc_html__( 'Settings', 'customs-fees-for-woocommerce' ) . '</a>',
		);

		return array_merge( $plugin_links, $links );
	}

	/**
	 * Add plugin row meta links.
	 *
	 * Adds Docs and Feature Request links to the plugin meta row on the plugins page.
	 *
	 * @since 1.1.3
	 * @param array  $links Plugin row meta links.
	 * @param string $file  Plugin file path.
	 * @return array Modified links.
	 */
	public function add_plugin_row_meta( $links, $file ) {
		$plugin_basename = defined( 'CFWC_PLUGIN_BASENAME' ) ? CFWC_PLUGIN_BASENAME : 'customs-fees-for-woocommerce/customs-fees-for-woocommerce.php';

		if ( $plugin_basename === $file ) {
			$row_meta = array(
				'docs'            => '<a href="' . esc_url( 'https://woocommerce.com/document/customs-fees/' ) . '" aria-label="' . esc_attr__( 'View Customs Fees documentation', 'customs-fees-for-woocommerce' ) . '">' . esc_html__( 'Docs', 'customs-fees-for-woocommerce' ) . '</a>',
				'feature_request' => '<a href="' . esc_url( 'https://github.com/woocommerce/customs-fees-for-woocommerce/issues' ) . '" aria-label="' . esc_attr__( 'Submit a feature request', 'customs-fees-for-woocommerce' ) . '">' . esc_html__( 'Feature request', 'customs-fees-for-woocommerce' ) . '</a>',
			);

			return array_merge( $links, $row_meta );
		}

		return $links;
	}

	/**
	 * Debug logging helper.
	 *
	 * @since 1.0.0
	 * @param string $message Log message.
	 * @param mixed  $data    Data to log.
	 */
	private function debug_log( $message, $data = null ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			$log_message = 'CFWC ' . $message;
			if ( null !== $data ) {
				$log_message .= ': ' . wp_json_encode( $data );
			}
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug only
			error_log( $log_message );
		}
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @since 1.0.0
	 * @param string $hook_suffix The current admin page.
	 */
	public function enqueue_admin_assets( $hook_suffix ) {
		// Only load on WooCommerce settings page.
		if ( 'woocommerce_page_wc-settings' !== $hook_suffix ) {
			return;
		}

		// Check if we're on our settings tab.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['tab'] ) || 'cfwc' !== $_GET['tab'] ) {
			return;
		}

		// Get plugin URL with defensive check for PHPStan.
		$plugin_url = defined( 'CFWC_PLUGIN_URL' ) ? CFWC_PLUGIN_URL : plugin_dir_url( __DIR__ );
		$version    = defined( 'CFWC_VERSION' ) ? CFWC_VERSION : '1.0.0';
		$suffix     = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';

		// Enqueue styles.
		wp_enqueue_style(
			'cfwc-admin',
			$plugin_url . 'assets/css/admin' . $suffix . '.css',
			array(),
			$version
		);

		// Enqueue scripts.
		wp_enqueue_script(
			'cfwc-admin',
			$plugin_url . 'assets/js/admin' . $suffix . '.js',
			array( 'jquery', 'jquery-ui-dialog', 'jquery-ui-sortable' ),
			$version,
			true
		);

		// Localize script with data.
		wp_localize_script(
			'cfwc-admin',
			'cfwc_admin',
			array(
				'ajax_url'  => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'cfwc-admin' ),
				'countries' => WC()->countries->get_countries(),
				'currency'  => get_woocommerce_currency_symbol(),
				'templates' => $this->get_available_templates(),
				'i18n'      => array(
					'confirm_delete'   => __( 'Are you sure you want to delete this rule?', 'customs-fees-for-woocommerce' ),
					'confirm_template' => __( 'This will replace all existing rules. Continue?', 'customs-fees-for-woocommerce' ),
					'saving'           => __( 'Saving...', 'customs-fees-for-woocommerce' ),
					'saved'            => __( 'Settings saved!', 'customs-fees-for-woocommerce' ),
					'error'            => __( 'An error occurred. Please try again.', 'customs-fees-for-woocommerce' ),
					'add_rule'         => __( 'Add Rule', 'customs-fees-for-woocommerce' ),
					'edit_rule'        => __( 'Edit Rule', 'customs-fees-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * Get available fee templates.
	 *
	 * @since 1.0.0
	 * @return array Available templates.
	 */
	private function get_available_templates() {
		return array(
			'us_general'     => __( 'U.S. General Import (2025 rules)', 'customs-fees-for-woocommerce' ),
			'us_electronics' => __( 'U.S. Electronics Import', 'customs-fees-for-woocommerce' ),
			'us_textiles'    => __( 'U.S. Textiles & Apparel', 'customs-fees-for-woocommerce' ),
			'eu_to_us'       => __( 'EU to U.S. Standard', 'customs-fees-for-woocommerce' ),
			'uk_to_us'       => __( 'UK to U.S. Standard', 'customs-fees-for-woocommerce' ),
			'simplified'     => __( 'Simple 10% All Countries', 'customs-fees-for-woocommerce' ),
		);
	}

	/**
	 * AJAX handler for saving rules.
	 *
	 * @since 1.0.0
	 */
	public function ajax_save_rules() {
		// Security checks will be handled in the AJAX class.
		wp_die( 'Handler not implemented yet.' );
	}

	/**
	 * AJAX handler for deleting a rule.
	 *
	 * @since 1.0.0
	 */
	public function ajax_delete_rule() {
		// Security checks will be handled in the AJAX class.
		wp_die( 'Handler not implemented yet.' );
	}

	/**
	 * AJAX handler for loading a template.
	 *
	 * @since 1.0.0
	 */
	public function ajax_load_template() {
		// Security checks will be handled in the AJAX class.
		wp_die( 'Handler not implemented yet.' );
	}

	/**
	 * Add custom cron schedules.
	 *
	 * @since 1.0.0
	 * @param array $schedules Existing cron schedules.
	 * @return array Modified cron schedules.
	 */
	public function add_cron_schedules( $schedules ) {
		// Add weekly schedule if not exists.
		if ( ! isset( $schedules['weekly'] ) ) {
			$schedules['weekly'] = array(
				'interval' => WEEK_IN_SECONDS,
				'display'  => __( 'Once Weekly', 'customs-fees-for-woocommerce' ),
			);
		}

		return $schedules;
	}
}
