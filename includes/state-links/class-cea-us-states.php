<?php
/**
 * Canonical 50-state reference list.
 *
 * The single source of truth for "which state codes are valid" — the
 * settings sanitizer, the admin screen's dropdown, and the states-map
 * block's render step all read from this rather than duplicating the
 * list. Codes match the ids in assets/public/us-states-map.svg exactly
 * (lowercased there; uppercase here, the conventional USPS form) — see
 * docs/STATES-MAP-PLAN.md, section 3.
 *
 * Washington DC is intentionally excluded: it isn't a state, and the
 * source SVG doesn't include it — see docs/STATES-MAP-PLAN.md, "Open
 * items for later".
 *
 * @package CEA_Plugin
 */

defined( 'ABSPATH' ) || exit;

/**
 * The 50 US states, USPS code => full name.
 */
final class CEA_Us_States {

	/**
	 * State codes and names.
	 *
	 * @var array<string, string>
	 */
	const STATES = array(
		'AL' => 'Alabama',
		'AK' => 'Alaska',
		'AZ' => 'Arizona',
		'AR' => 'Arkansas',
		'CA' => 'California',
		'CO' => 'Colorado',
		'CT' => 'Connecticut',
		'DE' => 'Delaware',
		'FL' => 'Florida',
		'GA' => 'Georgia',
		'HI' => 'Hawaii',
		'ID' => 'Idaho',
		'IL' => 'Illinois',
		'IN' => 'Indiana',
		'IA' => 'Iowa',
		'KS' => 'Kansas',
		'KY' => 'Kentucky',
		'LA' => 'Louisiana',
		'ME' => 'Maine',
		'MD' => 'Maryland',
		'MA' => 'Massachusetts',
		'MI' => 'Michigan',
		'MN' => 'Minnesota',
		'MS' => 'Mississippi',
		'MO' => 'Missouri',
		'MT' => 'Montana',
		'NE' => 'Nebraska',
		'NV' => 'Nevada',
		'NH' => 'New Hampshire',
		'NJ' => 'New Jersey',
		'NM' => 'New Mexico',
		'NY' => 'New York',
		'NC' => 'North Carolina',
		'ND' => 'North Dakota',
		'OH' => 'Ohio',
		'OK' => 'Oklahoma',
		'OR' => 'Oregon',
		'PA' => 'Pennsylvania',
		'RI' => 'Rhode Island',
		'SC' => 'South Carolina',
		'SD' => 'South Dakota',
		'TN' => 'Tennessee',
		'TX' => 'Texas',
		'UT' => 'Utah',
		'VT' => 'Vermont',
		'VA' => 'Virginia',
		'WA' => 'Washington',
		'WV' => 'West Virginia',
		'WI' => 'Wisconsin',
		'WY' => 'Wyoming',
	);

	/**
	 * Returns all state codes and names.
	 *
	 * @return array<string, string>
	 */
	public static function get_all() {
		return self::STATES;
	}

	/**
	 * Returns whether a code is one of the 50 states.
	 *
	 * @param mixed $code Candidate state code.
	 * @return bool
	 */
	public static function is_valid_code( $code ) {
		return is_string( $code ) && isset( self::STATES[ strtoupper( $code ) ] );
	}

	/**
	 * Returns a state's full name, or '' if the code isn't valid.
	 *
	 * @param mixed $code State code.
	 * @return string
	 */
	public static function get_name( $code ) {
		if ( ! is_string( $code ) ) {
			return '';
		}

		$code = strtoupper( $code );

		return isset( self::STATES[ $code ] ) ? self::STATES[ $code ] : '';
	}
}
