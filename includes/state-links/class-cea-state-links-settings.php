<?php
/**
 * State → link directory storage.
 *
 * One small site-wide option, not a post type: this is closer to the
 * SMTP/Mailchimp settings (a single config blob) than to Forms (many
 * independent, revisable records) — see docs/STATES-MAP-PLAN.md, section 2.
 *
 * @package CEA_Plugin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Manages the site-wide state → link directory.
 */
final class CEA_State_Links_Settings {

	/** Settings API group. */
	const GROUP = 'cea_state_links';

	/** Directory option name. */
	const OPTION_NAME = 'cea_state_links';

	/**
	 * Creates the non-autoloaded option on activation.
	 *
	 * @return void
	 */
	public static function activate() {
		add_option( self::OPTION_NAME, array(), '', false );
	}

	/**
	 * Ensures the option exists for already-active installations.
	 *
	 * @return void
	 */
	public static function ensure_option() {
		if ( false === get_option( self::OPTION_NAME, false ) ) {
			add_option( self::OPTION_NAME, array(), '', false );
		}
	}

	/**
	 * Registers the option with the WordPress Settings API.
	 *
	 * @return void
	 */
	public static function register() {
		self::ensure_option();

		register_setting(
			self::GROUP,
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Returns the current directory: state code => { url, label, flag_id }.
	 *
	 * Normalizes every entry to always have all three keys, so callers
	 * never need an isset() check of their own — entries saved before
	 * `flag_id` existed (e.g. a live site's pre-carousel data) are missing
	 * that key in the raw stored option, not just conceptually "empty".
	 *
	 * @return array<string, array{url: string, label: string, flag_id: int}>
	 */
	public static function get_links() {
		$saved = get_option( self::OPTION_NAME, array() );
		$saved = is_array( $saved ) ? $saved : array();

		foreach ( $saved as $code => $entry ) {
			$saved[ $code ] = wp_parse_args(
				is_array( $entry ) ? $entry : array(),
				array(
					'url'     => '',
					'label'   => '',
					'flag_id' => 0,
				)
			);
		}

		return $saved;
	}

	/**
	 * Sanitizes submitted directory rows into
	 * { CODE => { url, label, flag_id } }, keyed and de-duplicated by
	 * state code.
	 *
	 * Accepts `['rows' => [ ['state' => ..., 'url' => ..., 'label' => ..., 'flag_id' => ...], ... ]]`
	 * — the shape the admin screen's repeater submits (see
	 * CEA_State_Links_Settings_Page). Every row is validated independently;
	 * a bad row is dropped with an admin notice rather than blocking the
	 * whole save.
	 *
	 * Also accepts its own output shape (`{ CODE => { url, label, flag_id } }`)
	 * so a direct `update_option()` call round-trips correctly —
	 * `update_option()` re-runs this callback on *every* call for an
	 * option with a registered `sanitize_option_*` filter, not just
	 * admin-form submissions, so anything that ever calls
	 * `update_option( self::OPTION_NAME, ... )` directly (a migration
	 * script, `wp option update`, ...) would otherwise silently wipe the
	 * option. Caught by testing the real WP Settings API pipeline
	 * directly, not assumed.
	 *
	 * @param mixed $input Submitted directory structure.
	 * @return array<string, array{url: string, label: string, flag_id: int}>
	 */
	public static function sanitize( $input ) {
		$rows = self::normalize_to_rows( $input );

		$result           = array();
		$has_duplicate    = false;
		$has_incomplete   = false;
		$has_invalid_url  = false;
		$has_invalid_flag = false;

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$code = ( isset( $row['state'] ) && is_scalar( $row['state'] ) )
				? strtoupper( trim( (string) $row['state'] ) )
				: '';

			if ( '' === $code ) {
				continue; // An unfilled "Add" row; not an error.
			}

			if ( ! CEA_Us_States::is_valid_code( $code ) ) {
				continue; // Unknown code; nothing safe to report it against.
			}

			$url_raw = ( isset( $row['url'] ) && is_scalar( $row['url'] ) )
				? trim( (string) $row['url'] )
				: '';

			if ( '' === $url_raw ) {
				$has_incomplete = true;
				continue;
			}

			$url = esc_url_raw( $url_raw, array( 'http', 'https' ) );

			if ( '' === $url ) {
				$has_invalid_url = true;
				continue;
			}

			if ( isset( $result[ $code ] ) ) {
				$has_duplicate = true;
			}

			$label = ( isset( $row['label'] ) && is_scalar( $row['label'] ) )
				? sanitize_text_field( (string) $row['label'] )
				: '';

			$flag_id_raw = ( isset( $row['flag_id'] ) && is_scalar( $row['flag_id'] ) )
				? absint( $row['flag_id'] )
				: 0;

			$flag_id = 0;

			if ( $flag_id_raw > 0 ) {
				// Fail closed: an ID that isn't actually an image
				// attachment (deleted, wrong post type, someone hand-
				// editing the form) is dropped rather than trusted, since
				// it's used directly in wp_get_attachment_image() later.
				if ( wp_attachment_is_image( $flag_id_raw ) ) {
					$flag_id = $flag_id_raw;
				} else {
					$has_invalid_flag = true;
				}
			}

			$result[ $code ] = array(
				'url'     => $url,
				'label'   => $label,
				'flag_id' => $flag_id,
			);
		}

		if ( $has_incomplete ) {
			add_settings_error(
				self::OPTION_NAME,
				'cea_state_links_incomplete',
				__( 'A state was selected without a URL, so that row was not saved.', 'cea-plugin' ),
				'warning'
			);
		}

		if ( $has_invalid_url ) {
			add_settings_error(
				self::OPTION_NAME,
				'cea_state_links_invalid_url',
				__( 'A row had a URL that could not be saved. Only http(s) URLs and same-site paths are accepted.', 'cea-plugin' ),
				'error'
			);
		}

		if ( $has_invalid_flag ) {
			add_settings_error(
				self::OPTION_NAME,
				'cea_state_links_invalid_flag',
				__( 'A flag image could not be verified and was not saved. Re-select the image and save again.', 'cea-plugin' ),
				'warning'
			);
		}

		if ( $has_duplicate ) {
			add_settings_error(
				self::OPTION_NAME,
				'cea_state_links_duplicate',
				__( 'Only one link per state is kept; duplicate rows for the same state were merged.', 'cea-plugin' ),
				'warning'
			);
		}

		ksort( $result );

		return $result;
	}

	/**
	 * Normalizes either accepted input shape into a flat row list.
	 *
	 * @param mixed $input Submitted directory structure.
	 * @return array<int, array<string, mixed>>
	 */
	private static function normalize_to_rows( $input ) {
		if ( ! is_array( $input ) ) {
			return array();
		}

		if ( isset( $input['rows'] ) && is_array( $input['rows'] ) ) {
			return $input['rows'];
		}

		// Not the admin form's submission shape — check whether it's this
		// method's own final output shape instead (see the docblock on
		// sanitize() above) rather than assuming it is; anything else is
		// simply not a shape this class recognizes.
		$rows = array();

		foreach ( $input as $code => $entry ) {
			if ( ! is_string( $code ) || ! is_array( $entry ) ) {
				return array();
			}

			$rows[] = array_merge( array( 'state' => $code ), $entry );
		}

		return $rows;
	}
}
