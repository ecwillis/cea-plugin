<?php
/**
 * Non-mutating WordPress CLI smoke tests for the US States Carousel feature.
 *
 * Also covers the flag-image upload feature (CEA_State_Links_Settings'
 * `flag_id` field and the State Links admin screen's flag picker) built
 * alongside this block — that work had only ad hoc/manual verification
 * until this test was written.
 *
 * Run with:
 * wp eval-file wp-content/plugins/cea-plugin/tests/states-carousel-smoke.php --path=/path/to/wordpress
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
function cea_states_carousel_smoke_assert( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

cea_states_carousel_smoke_assert( class_exists( 'CEA_States_Carousel_Block' ), 'CEA_States_Carousel_Block did not load.' );

// --- cea/states-carousel block registration --------------------------------

cea_states_carousel_smoke_assert(
	WP_Block_Type_Registry::get_instance()->is_registered( 'cea/states-carousel' ),
	'cea/states-carousel block is not registered. Run `npm run build` in the plugin directory first.'
);

// Elementor is a soft dependency: nothing here should assume it's active,
// but if it is, the widget and its category should actually register.
if ( did_action( 'elementor/loaded' ) ) {
	$widget_types = \Elementor\Plugin::$instance->widgets_manager->get_widget_types();
	cea_states_carousel_smoke_assert( isset( $widget_types['cea_states_carousel'] ), 'The cea_states_carousel Elementor widget did not register.' );
	cea_states_carousel_smoke_assert( 'CEA_States_Carousel_Elementor_Widget' === get_class( $widget_types['cea_states_carousel'] ), 'The cea_states_carousel Elementor widget registered the wrong class.' );
}

// --- Public assets exist -----------------------------------------------

$css_path = CEA_PLUGIN_DIR . 'assets/public/states-carousel.css';
$js_path  = CEA_PLUGIN_DIR . 'assets/public/states-carousel.js';
cea_states_carousel_smoke_assert( file_exists( $css_path ), 'assets/public/states-carousel.css is missing.' );
cea_states_carousel_smoke_assert( file_exists( $js_path ), 'assets/public/states-carousel.js is missing.' );

$js = file_get_contents( $js_path );
cea_states_carousel_smoke_assert( false !== strpos( $js, 'data-cea-carousel-track' ), 'states-carousel.js lost its track selector.' );
cea_states_carousel_smoke_assert(
	false !== strpos( $js, 'data-cea-carousel-prev' ) && false !== strpos( $js, 'data-cea-carousel-next' ),
	'states-carousel.js lost an arrow-button selector.'
);

// --- CEA_State_Links_Settings::sanitize() flag_id validation (pure) --------

$missing_flag = CEA_State_Links_Settings::sanitize(
	array( 'rows' => array( array( 'state' => 'OR', 'url' => 'https://example.com/or/' ) ) )
);
cea_states_carousel_smoke_assert(
	isset( $missing_flag['OR'] ) && 0 === $missing_flag['OR']['flag_id'],
	'An omitted flag_id did not default to 0.'
);

$zero_flag = CEA_State_Links_Settings::sanitize(
	array( 'rows' => array( array( 'state' => 'OR', 'url' => 'https://example.com/or/', 'flag_id' => 0 ) ) )
);
cea_states_carousel_smoke_assert( 0 === $zero_flag['OR']['flag_id'], 'flag_id 0 was not accepted.' );

// An ID with no matching attachment at all (let alone an image) must fail
// closed to 0, not be trusted as-is — it's used directly in
// wp_get_attachment_image() by CEA_States_Carousel_Block::build_item().
$nonexistent_flag = CEA_State_Links_Settings::sanitize(
	array( 'rows' => array( array( 'state' => 'OR', 'url' => 'https://example.com/or/', 'flag_id' => 999999999 ) ) )
);
cea_states_carousel_smoke_assert( 0 === $nonexistent_flag['OR']['flag_id'], 'A nonexistent flag attachment ID was not rejected to 0.' );

$malicious_flag = CEA_State_Links_Settings::sanitize(
	array( 'rows' => array( array( 'state' => 'OR', 'url' => 'https://example.com/or/', 'flag_id' => '<script>' ) ) )
);
cea_states_carousel_smoke_assert( 0 === $malicious_flag['OR']['flag_id'], 'A non-numeric flag_id was not safely defaulted to 0.' );

// --- Admin screen: flag picker markup (reads, never writes, the live directory) ---

cea_states_carousel_smoke_assert( class_exists( 'CEA_State_Links_Settings_Page' ), 'CEA_State_Links_Settings_Page did not load.' );

ob_start();
CEA_State_Links_Settings_Page::render_rows_field();
$rows_html = ob_get_clean();

cea_states_carousel_smoke_assert( false !== strpos( $rows_html, 'Flag image (optional)' ), 'The admin screen lost its flag-image column header.' );
cea_states_carousel_smoke_assert( false !== strpos( $rows_html, 'data-cea-select-flag' ), 'The admin screen lost its flag picker button.' );
cea_states_carousel_smoke_assert( false !== strpos( $rows_html, 'data-cea-flag-input' ), 'The admin screen lost its flag_id hidden input.' );
cea_states_carousel_smoke_assert( false !== strpos( $rows_html, '[flag_id]' ), "The admin screen's flag input is not named with the [flag_id] key sanitize() expects." );

// The JS-cloned template row must start with flag_id=0, matching every
// other blank field in a freshly added row.
$template_html = substr( $rows_html, (int) strpos( $rows_html, 'tmpl-cea-state-link-row' ) );
cea_states_carousel_smoke_assert( false !== strpos( $template_html, '[flag_id]" value="0"' ), 'The JS row template does not start with a blank (0) flag_id.' );

// --- Admin screen: wp_enqueue_media() is actually called on this screen ---
//
// Regression coverage for the flag picker's real dependency: state-links.js
// calls wp.media(), a global only registered by wp_enqueue_media() (see
// CEA_State_Links_Settings_Page::enqueue_assets()) — confirmed live against
// this WordPress version that 'media-editor' is the script handle it
// actually queues, rather than assumed.
cea_states_carousel_smoke_assert( class_exists( 'CEA_Forms_Admin' ), 'CEA_Forms_Admin did not load (needed to register the parent CEA menu).' );

$previous_user = get_current_user_id();
wp_set_current_user( 1 ); // add_submenu_page() requires current_user_can() to actually register.

CEA_Forms_Admin::register_root_page();
CEA_State_Links_Settings_Page::register_page();

$expected_hook = get_plugin_page_hookname( CEA_State_Links_Settings_Page::SUBMENU_SLUG, 'cea-plugin' );
CEA_State_Links_Settings_Page::enqueue_assets( $expected_hook );

cea_states_carousel_smoke_assert(
	wp_script_is( 'media-editor', 'enqueued' ),
	'wp_enqueue_media() was not called on the State Links admin screen — the flag picker would not work.'
);

wp_dequeue_script( 'cea-state-links-admin' );
wp_dequeue_style( 'cea-state-links-admin' );
wp_set_current_user( $previous_user );

WP_CLI::success( 'CEA US states carousel smoke tests passed.' );
