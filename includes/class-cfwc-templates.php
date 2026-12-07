<?php
/**
 * Templates handler for preset rule configurations.
 *
 * @package CustomsFeesForWooCommerce
 * @since   1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CFWC_Templates class.
 *
 * Applies preset templates that third parties add through the
 * cfwc_preset_templates filter. The plugin ships no built-in presets.
 *
 * @since 1.0.0
 */
class CFWC_Templates {

	/**
	 * Available preset templates.
	 *
	 * @since 1.0.0
	 * @var array
	 */
	private $templates = array();

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		// Templates are loaded on demand to avoid issues with translation functions.
	}

	/**
	 * Initialize the templates handler.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		// Add AJAX handlers for template loading.
		add_action( 'wp_ajax_cfwc_load_template', array( $this, 'ajax_load_template' ) );
		add_action( 'wp_ajax_cfwc_get_templates', array( $this, 'ajax_get_templates' ) );
		add_action( 'wp_ajax_cfwc_apply_template', array( $this, 'ajax_apply_template' ) );
	}

	/**
	 * Load available templates.
	 *
	 * The plugin ships no built-in presets. Templates come only from the
	 * cfwc_preset_templates filter, so the preset loader shows only when a
	 * third party supplies templates.
	 *
	 * @since 1.0.0
	 */
	private function load_templates() {
		/**
		 * Filter available templates.
		 *
		 * The plugin no longer ships built-in templates, so the default is an
		 * empty array. Each entry is keyed by a template id that
		 * sanitize_text_field() leaves unchanged, and needs a `name` string
		 * that is not blank and a `rules` array with at least one rule that
		 * is a non-empty array; `description` is optional. Other entries are
		 * dropped.
		 *
		 * @since 1.0.0
		 * @param array $templates Available templates. Empty by default.
		 */
		$templates = apply_filters( 'cfwc_preset_templates', array() );

		// A callback can return anything; the view and the admin script expect an array.
		if ( ! is_array( $templates ) ) {
			$templates = array();
		}

		// Drop entries the settings view cannot render, so one broken template
		// does not break the whole settings screen.
		$this->templates = array();
		foreach ( $templates as $template_id => $template ) {
			// ajax_apply_template() sanitizes the posted id, so an id that
			// sanitizing changes could be listed but never applied.
			if ( sanitize_text_field( (string) $template_id ) !== (string) $template_id ) {
				continue;
			}
			if ( ! is_array( $template )
				|| ! isset( $template['name'] ) || ! is_string( $template['name'] ) || '' === trim( $template['name'] )
				|| ! isset( $template['rules'] ) || ! is_array( $template['rules'] ) ) {
				continue;
			}
			// Keep only non-empty array rows, the same test save_rules() uses. A
			// template with no rule left would make "Replace All Rules" delete
			// every saved rule.
			$template['rules'] = array_values(
				array_filter(
					$template['rules'],
					function ( $rule ) {
						return is_array( $rule ) && ! empty( $rule );
					}
				)
			);
			if ( empty( $template['rules'] ) ) {
				continue;
			}
			if ( ! isset( $template['description'] ) || ! is_string( $template['description'] ) ) {
				$template['description'] = '';
			}
			$this->templates[ $template_id ] = $template;
		}
	}

	/**
	 * Get all templates.
	 *
	 * @since 1.0.0
	 * @return array Templates.
	 */
	public function get_templates() {
		// Load templates on demand if not already loaded.
		if ( empty( $this->templates ) ) {
			$this->load_templates();
		}
		return $this->templates;
	}

	/**
	 * Get a specific template.
	 *
	 * @since 1.0.0
	 * @param string $template_id Template ID.
	 * @return array|false Template data or false if not found.
	 */
	public function get_template( $template_id ) {
		// Ensure templates are loaded.
		if ( empty( $this->templates ) ) {
			$this->load_templates();
		}
		return isset( $this->templates[ $template_id ] ) ? $this->templates[ $template_id ] : false;
	}

	/**
	 * Apply a template to current rules.
	 *
	 * @since 1.0.0
	 * @param string $template_id Template ID.
	 * @param bool   $append      Whether to append to existing rules or replace.
	 * @return array|false Array with status and counts, or false on error.
	 */
	public function apply_template( $template_id, $append = false ) {
		$template = $this->get_template( $template_id );

		if ( ! $template ) {
			return false;
		}

		$existing_rules  = get_option( 'cfwc_rules', array() );
		$added_count     = 0;
		$duplicate_count = 0;

		// Normalize template rules before applying.
		$template_rules = class_exists( 'CFWC_Settings' ) && method_exists( 'CFWC_Settings', 'migrate_rules' )
			? CFWC_Settings::migrate_rules( $template['rules'] )
			: $template['rules'];

		if ( $append ) {
			// Two-pass append. Pass 1 normalizes each incoming rule and
			// classifies it as either a true duplicate of an existing rule
			// (same from/to/label) or a colliding rule_id that needs
			// suffixing, populating a single $id_remap that covers both
			// cases. Pass 2 applies the remap to rule_id and base_includes
			// and appends the survivors. Doing this in two passes is what
			// lets a compound preset like "Canada GST & Duty" remap the
			// GST rule's base_includes onto a pre-existing duty rule with a
			// different rule_id, regardless of the order the preset lists
			// them in.
			$rules             = $existing_rules;
			$existing_rule_ids = array();
			foreach ( $existing_rules as $existing_rule ) {
				if ( ! empty( $existing_rule['rule_id'] ) ) {
					$existing_rule_ids[ $existing_rule['rule_id'] ] = true;
				}
			}

			$id_remap     = array();
			$is_duplicate = array();
			$normalized   = array();

			foreach ( $template_rules as $index => $new_rule ) {
				if ( ! isset( $new_rule['from_country'] ) && isset( $new_rule['origin_country'] ) ) {
					$new_rule['from_country'] = $new_rule['origin_country'];
				}
				if ( ! isset( $new_rule['to_country'] ) && isset( $new_rule['country'] ) ) {
					$new_rule['to_country'] = $new_rule['country'];
				}
				$normalized[ $index ] = $new_rule;

				$new_from    = $new_rule['from_country'] ?? '';
				$new_to      = $new_rule['to_country'] ?? '';
				$new_label   = $new_rule['label'] ?? '';
				$original_id = $new_rule['rule_id'] ?? '';

				// Exact-duplicate detection: same from/to/label as an
				// existing rule. Record the existing rule's id so any
				// sibling that depends on this template rule can be
				// rewired to the existing one.
				foreach ( $existing_rules as $existing_rule ) {
					$existing_from  = $existing_rule['from_country'] ?? $existing_rule['origin_country'] ?? $existing_rule['country'] ?? '';
					$existing_to    = $existing_rule['to_country'] ?? $existing_rule['country'] ?? '';
					$existing_label = $existing_rule['label'] ?? '';

					if ( $existing_from === $new_from &&
						$existing_to === $new_to &&
						$existing_label === $new_label ) {
						$is_duplicate[ $index ] = true;
						if ( '' !== $original_id && ! empty( $existing_rule['rule_id'] ) ) {
							$id_remap[ $original_id ] = $existing_rule['rule_id'];
						}
						break;
					}
				}

				// rule_id collision suffixing for the survivors. A rule
				// already marked as an exact duplicate doesn't need a
				// suffix — it will be skipped — but its id is still in
				// $id_remap above so dependents resolve to the existing
				// rule's id.
				if ( ! isset( $is_duplicate[ $index ] ) && '' !== $original_id && isset( $existing_rule_ids[ $original_id ] ) ) {
					$suffix    = 2;
					$candidate = $original_id . '_' . $suffix;
					while ( isset( $existing_rule_ids[ $candidate ] ) || in_array( $candidate, $id_remap, true ) ) {
						++$suffix;
						$candidate = $original_id . '_' . $suffix;
					}
					$id_remap[ $original_id ] = $candidate;
				}
			}

			foreach ( $normalized as $index => $new_rule ) {
				$original_id = $new_rule['rule_id'] ?? '';
				if ( '' !== $original_id && isset( $id_remap[ $original_id ] ) ) {
					$new_rule['rule_id'] = $id_remap[ $original_id ];
				}
				if ( ! empty( $new_rule['base_includes'] ) && is_array( $new_rule['base_includes'] ) ) {
					$new_rule['base_includes'] = array_map(
						function ( $dep_id ) use ( $id_remap ) {
							return $id_remap[ $dep_id ] ?? $dep_id;
						},
						$new_rule['base_includes']
					);
				}

				if ( isset( $is_duplicate[ $index ] ) ) {
					++$duplicate_count;
					continue;
				}

				$rules[] = $new_rule;
				if ( ! empty( $new_rule['rule_id'] ) ) {
					$existing_rule_ids[ $new_rule['rule_id'] ] = true;
				}
				++$added_count;
			}
		} else {
			// Replace all rules.
			$rules       = $template_rules;
			$added_count = count( $template_rules );
		}

		update_option( 'cfwc_rules', $rules );

		// Clear cache.
		CFWC_Calculator::clear_cache();

		// Re-derive the cycle-error notice from the merged rule set. A
		// template can introduce or resolve cycles depending on what it
		// adds or replaces, so admin needs to reflect that immediately.
		CFWC_Calculator::refresh_cycle_notice( $rules );

		return array(
			'success'     => true,
			'added'       => $added_count,
			'duplicates'  => $duplicate_count,
			'total_rules' => count( $rules ),
		);
	}

	/**
	 * AJAX handler to apply a template.
	 *
	 * @since 1.0.0
	 */
	public function ajax_apply_template() {
		check_ajax_referer( 'cfwc_admin_nonce', 'nonce' );

		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- manage_woocommerce is a standard WooCommerce capability.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( -1 );
		}

		$template_id = sanitize_text_field( wp_unslash( $_POST['template_id'] ?? '' ) );
		$append      = isset( $_POST['append'] ) && 'true' === $_POST['append'];

		$result = $this->apply_template( $template_id, $append );

		if ( $result && is_array( $result ) ) {
			// Build appropriate message based on results.
			$message = '';

			if ( $append ) {
				if ( $result['duplicates'] > 0 && $result['added'] > 0 ) {
					$message = sprintf(
						/* translators: %1$d: number of rules added, %2$d: number of duplicates skipped */
						__( 'Added %1$d new rules. Skipped %2$d duplicates.', 'customs-fees-for-woocommerce' ),
						$result['added'],
						$result['duplicates']
					);
				} elseif ( $result['duplicates'] > 0 && 0 === $result['added'] ) {
					$message = __( 'All preset rules already exist. No rules added.', 'customs-fees-for-woocommerce' );
				} else {
					$message = sprintf(
						/* translators: %d: number of rules added */
						__( '%d preset rules added successfully.', 'customs-fees-for-woocommerce' ),
						$result['added']
					);
				}
			} else {
				$message = __( 'All rules replaced with preset.', 'customs-fees-for-woocommerce' );
			}

			wp_send_json_success(
				array(
					'message'    => $message,
					'rules'      => get_option( 'cfwc_rules', array() ),
					'added'      => $result['added'],
					'duplicates' => $result['duplicates'],
				)
			);
		} else {
			wp_send_json_error(
				array(
					'message' => __( 'Failed to apply preset.', 'customs-fees-for-woocommerce' ),
				)
			);
		}
	}

	/**
	 * AJAX handler to load a template (legacy).
	 *
	 * @since 1.0.0
	 */
	public function ajax_load_template() {
		$this->ajax_apply_template();
	}

	/**
	 * AJAX handler to get all templates.
	 *
	 * @since 1.0.0
	 */
	public function ajax_get_templates() {
		check_ajax_referer( 'cfwc_admin_nonce', 'nonce' );

		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- manage_woocommerce is a standard WooCommerce capability.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( -1 );
		}

		// An object, so an empty list is {} here too, like cfwc_admin.templates.
		wp_send_json_success( (object) $this->get_templates() );
	}
}
