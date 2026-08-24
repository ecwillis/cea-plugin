<?php
/**
 * Non-mutating WordPress CLI smoke tests for the US States Map feature.
 *
 * Run with:
 * wp eval-file wp-content/plugins/cea-plugin/tests/states-map-smoke.php --path=/path/to/wordpress
 *
 * @package CEA_Plugin
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	throw new RuntimeException( 'Run this file with wp eval-file.' );
}

/**
 * Fails the smoke test when a condition is false.
 *
 * @param bool   $condition Condition.
 * @param string $message   Failure message.
 * @return void
 */
function cea_states_map_smoke_assert( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

cea_states_map_smoke_assert( class_exists( 'CEA_Us_States' ), 'CEA_Us_States did not load.' );
cea_states_map_smoke_assert( class_exists( 'CEA_State_Links_Settings' ), 'CEA_State_Links_Settings did not load.' );
cea_states_map_smoke_assert( class_exists( 'CEA_State_Links_Settings_Page' ), 'CEA_State_Links_Settings_Page did not load.' );

// --- CEA_Us_States --------------------------------------------------------

$all = CEA_Us_States::get_all();
cea_states_map_smoke_assert( 50 === count( $all ), 'CEA_Us_States does not have exactly 50 entries.' );
cea_states_map_smoke_assert( 50 === count( array_unique( array_keys( $all ) ) ), 'CEA_Us_States has duplicate codes.' );
cea_states_map_smoke_assert( CEA_Us_States::is_valid_code( 'ca' ), 'A lowercase valid code was rejected.' );
cea_states_map_smoke_assert( 'California' === CEA_Us_States::get_name( 'CA' ), 'CEA_Us_States::get_name() returned the wrong name.' );
cea_states_map_smoke_assert( ! CEA_Us_States::is_valid_code( 'DC' ), 'DC was accepted as a valid state code (see docs/STATES-MAP-PLAN.md).' );
cea_states_map_smoke_assert( ! CEA_Us_States::is_valid_code( 'ZZ' ), 'An invalid code was accepted.' );

// Cross-check against the actual shipped SVG rather than trusting the two
// lists to have been kept in sync by hand.
$svg_path = CEA_PLUGIN_DIR . 'assets/public/us-states-map.svg';
cea_states_map_smoke_assert( file_exists( $svg_path ), 'assets/public/us-states-map.svg is missing.' );
$svg = file_get_contents( $svg_path );
preg_match_all( '/id="([a-z]{2})"/', $svg, $svg_id_matches );
$svg_codes = array_unique( array_map( 'strtoupper', $svg_id_matches[1] ) );
sort( $svg_codes );
$php_codes = array_keys( $all );
sort( $php_codes );
cea_states_map_smoke_assert( $php_codes === $svg_codes, 'CEA_Us_States and the SVG template ids have drifted apart.' );

// --- CEA_States_Map_Block::LABEL_ANCHORS (hover-label positions) ----------

cea_states_map_smoke_assert( class_exists( 'CEA_States_Map_Block' ), 'CEA_States_Map_Block did not load.' );
$anchor_codes = array_keys( CEA_States_Map_Block::LABEL_ANCHORS );
sort( $anchor_codes );
cea_states_map_smoke_assert( $php_codes === $anchor_codes, 'LABEL_ANCHORS and CEA_Us_States have drifted apart.' );

// states-map.css must have a `:has()` show/hide rule for every one of the
// 50 states, not just whichever ones happened to be active when this was
// written — a rule for a code with no matching <a> in a given render
// simply never matches anything, so it's safe (and necessary) to ship all
// 50 unconditionally rather than generate a subset at render time.
$css_path = CEA_PLUGIN_DIR . 'assets/public/states-map.css';
cea_states_map_smoke_assert( file_exists( $css_path ), 'assets/public/states-map.css is missing.' );
$css = file_get_contents( $css_path );
preg_match_all( '/data-cea-tip-for="([a-z]+)"\]:hover\)/', $css, $hover_rule_matches );
preg_match_all( '/data-cea-tip-for="([a-z]+)"\]:focus-visible\)/', $css, $focus_rule_matches );
$hover_rule_codes  = array_unique( array_map( 'strtoupper', $hover_rule_matches[1] ) );
$focus_rule_codes  = array_unique( array_map( 'strtoupper', $focus_rule_matches[1] ) );
sort( $hover_rule_codes );
sort( $focus_rule_codes );
cea_states_map_smoke_assert( $php_codes === $hover_rule_codes, 'states-map.css is missing a :hover tooltip rule for at least one state.' );
cea_states_map_smoke_assert( $php_codes === $focus_rule_codes, 'states-map.css is missing a :focus-visible tooltip rule for at least one state.' );

// --- CEA_State_Links_Settings::sanitize() (pure function, no option writes) ---

$rejected_code = CEA_State_Links_Settings::sanitize(
	array( 'rows' => array( array( 'state' => 'ZZ', 'url' => 'https://example.com/' ) ) )
);
cea_states_map_smoke_assert( empty( $rejected_code ), 'An invalid state code was accepted.' );

$rejected_url = CEA_State_Links_Settings::sanitize(
	array( 'rows' => array( array( 'state' => 'NY', 'url' => 'javascript:alert(1)' ) ) )
);
cea_states_map_smoke_assert( empty( $rejected_url ), 'A javascript: URL was accepted.' );

$accepted_relative = CEA_State_Links_Settings::sanitize(
	array( 'rows' => array( array( 'state' => 'tx', 'url' => '/jobs/texas/' ) ) )
);
cea_states_map_smoke_assert(
	isset( $accepted_relative['TX'] ) && '/jobs/texas/' === $accepted_relative['TX']['url'],
	'A same-site relative URL was not accepted, or the state code was not uppercased.'
);

// sanitize() must also accept its own output shape idempotently — see the
// docblock on CEA_State_Links_Settings::sanitize() for why this matters
// (update_option() re-runs this callback on every call for this option,
// not just admin-form submissions).
$idempotent = CEA_State_Links_Settings::sanitize( $accepted_relative );
cea_states_map_smoke_assert( $idempotent === $accepted_relative, 'sanitize() is not idempotent on its own output shape.' );

// --- cea/states-map block registration ------------------------------------

cea_states_map_smoke_assert( class_exists( 'CEA_States_Map_Block' ), 'CEA_States_Map_Block did not load.' );
cea_states_map_smoke_assert(
	WP_Block_Type_Registry::get_instance()->is_registered( 'cea/states-map' ),
	'cea/states-map block is not registered. Run `npm run build` in the plugin directory first.'
);

// Elementor is a soft dependency: nothing here should assume it's active,
// but if it is, the widget and its category should actually register.
if ( did_action( 'elementor/loaded' ) ) {
	$widget_types = \Elementor\Plugin::$instance->widgets_manager->get_widget_types();
	cea_states_map_smoke_assert( isset( $widget_types['cea_states_map'] ), 'The cea_states_map Elementor widget did not register.' );
	cea_states_map_smoke_assert( 'CEA_States_Map_Elementor_Widget' === get_class( $widget_types['cea_states_map'] ), 'The cea_states_map Elementor widget registered the wrong class.' );
}

// --- CEA_State_Links_Settings_Page admin asset enqueuing -------------------
//
// Regression test for a real bug: the admin hook check originally
// hardcoded 'cea-plugin_page_' . SUBMENU_SLUG, assuming a submenu's hook
// prefix comes from its parent's *slug*. WordPress actually derives it
// from sanitize_title() of the parent menu's *title* ("CEA" -> "cea"), so
// the real hook is 'cea_page_cea-state-links' — the guessed string never
// matched, and the screen's JS/CSS silently never enqueued (the page
// still rendered fine, so this was easy to miss without a test). Fixed
// by capturing add_submenu_page()'s own return value instead of
// re-deriving it. This test drives the exact real admin_menu ->
// admin_enqueue_scripts sequence WordPress uses, computing the hook via
// WP core's own get_plugin_page_hookname() rather than hardcoding it
// here either — so a future menu-title change can't silently break this
// test the same way it broke the original code.
cea_states_map_smoke_assert( class_exists( 'CEA_Forms_Admin' ), 'CEA_Forms_Admin did not load (needed to register the parent CEA menu).' );

// add_menu_page()/add_submenu_page() both require current_user_can( $capability )
// to actually register (add_submenu_page() returns false otherwise) — this
// script has no current user by default under `wp eval-file`, so without
// this the whole check below would silently no-op instead of testing
// anything, the same way the original bug went unnoticed.
$previous_user = get_current_user_id();
wp_set_current_user( 1 );

CEA_Forms_Admin::register_root_page(); // Registers the top-level "cea-plugin" menu these submenus hang off of.
CEA_State_Links_Settings_Page::register_page();

$expected_hook = get_plugin_page_hookname( CEA_State_Links_Settings_Page::SUBMENU_SLUG, 'cea-plugin' );
CEA_State_Links_Settings_Page::enqueue_assets( $expected_hook );

cea_states_map_smoke_assert(
	wp_script_is( 'cea-state-links-admin', 'enqueued' ),
	'state-links.js did not enqueue on the real CEA > State Links admin hook (' . $expected_hook . ').'
);
cea_states_map_smoke_assert(
	wp_style_is( 'cea-state-links-admin', 'enqueued' ),
	'state-links.css did not enqueue on the real CEA > State Links admin hook (' . $expected_hook . ').'
);

wp_dequeue_script( 'cea-state-links-admin' );
wp_dequeue_style( 'cea-state-links-admin' );
CEA_State_Links_Settings_Page::enqueue_assets( 'some-unrelated-admin-page' );
cea_states_map_smoke_assert( ! wp_script_is( 'cea-state-links-admin', 'enqueued' ), 'state-links.js enqueued on an unrelated admin screen.' );

wp_set_current_user( $previous_user );

WP_CLI::success( 'CEA US states map smoke tests passed.' );
