<?php
/**
 * Mutating WordPress CLI integration tests for the US States Map feature.
 *
 * The state-links option is restored to its original value (or deleted,
 * if it didn't exist) in a cleanup block.
 *
 * Run with:
 * wp eval-file wp-content/plugins/cea-plugin/tests/states-map-integration.php --path=/path/to/wordpress
 *
 * @package CEA_Plugin
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	throw new RuntimeException( 'Run this file with wp eval-file.' );
}

/**
 * Fails the integration test when a condition is false.
 *
 * @param bool   $condition Condition.
 * @param string $message   Failure message.
 * @return void
 */
function cea_states_map_integration_assert( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

$previous_user   = get_current_user_id();
$had_option      = ( false !== get_option( CEA_State_Links_Settings::OPTION_NAME, false ) );
$previous_option = get_option( CEA_State_Links_Settings::OPTION_NAME, array() );

try {
	wp_set_current_user( 1 ); // The test env's one administrator.

	// CEA_State_Links_Settings_Page::register_hooks() is is_admin()-gated
	// in CEA_Plugin::init(), which is false in this CLI context, so this
	// calls what admin_init would have called directly — same technique
	// tests/submissions-integration.php already uses for admin-only
	// rendering.
	CEA_State_Links_Settings_Page::register_settings();

	// Simulate the real options.php save flow: ONE update_option() call
	// with the raw admin-form submission shape, exactly as a real save
	// produces via $_POST['cea_state_links'].
	update_option(
		CEA_State_Links_Settings::OPTION_NAME,
		array(
			'rows' => array(
				'a' => array( 'state' => 'ca', 'url' => 'https://example.com/jobs/california/', 'label' => 'CA jobs' ),
				'b' => array( 'state' => 'TX', 'url' => '/jobs/texas/', 'label' => '' ),
			),
		)
	);

	$stored = CEA_State_Links_Settings::get_links();
	cea_states_map_integration_assert( array( 'CA', 'TX' ) === array_keys( $stored ), 'The real Settings API save pipeline did not produce the expected directory.' );
	cea_states_map_integration_assert( 'https://example.com/jobs/california/' === $stored['CA']['url'], 'The California URL was not stored correctly.' );
	cea_states_map_integration_assert( '/jobs/texas/' === $stored['TX']['url'], 'The relative Texas URL was not stored correctly.' );

	// A direct update_option() call with the already-final shape (e.g. a
	// migration script, `wp option update`) must round-trip unchanged,
	// not get wiped by a second, mismatched pass through sanitize().
	update_option( CEA_State_Links_Settings::OPTION_NAME, $stored );
	cea_states_map_integration_assert( $stored === CEA_State_Links_Settings::get_links(), 'A direct update_option() call with the final shape was not idempotent.' );

	// The admin screen actually reflects the saved directory.
	ob_start();
	CEA_State_Links_Settings_Page::render_page();
	$html = ob_get_clean();

	cea_states_map_integration_assert( false !== strpos( $html, '<option value="CA"' ), 'The admin screen did not render the California row.' );
	cea_states_map_integration_assert( false !== strpos( $html, "selected='selected'" ), 'The California row\'s state option was not marked selected.' );
	cea_states_map_integration_assert( false !== strpos( $html, 'value="/jobs/texas/"' ), 'The admin screen did not render the Texas URL.' );
	cea_states_map_integration_assert( false !== strpos( $html, 'value="CA jobs"' ), 'The admin screen did not render the California label.' );

	$template_html = substr( $html, (int) strpos( $html, 'tmpl-cea-state-link-row' ) );
	cea_states_map_integration_assert( false === strpos( $template_html, 'selected' ), 'The JS row template has a pre-selected state; new rows should start blank.' );

	// --- CEA_States_Map_Block::render() across states ----------------------
	$block = new CEA_States_Map_Block();
	$map   = $block->render( array( 'highlightColor' => '#16a34a', 'baseColor' => '#e5e7eb', 'strokeColor' => '#f97316' ) );

	cea_states_map_integration_assert( '' !== $map, 'The block produced no output with a non-empty directory.' );
	cea_states_map_integration_assert( false !== strpos( $map, '--cea-map-highlight: #16a34a' ), 'The custom highlight color attribute was not applied.' );
	cea_states_map_integration_assert( false !== strpos( $map, '--cea-map-stroke: #f97316' ), 'The custom stroke (border) color attribute was not applied.' );
	cea_states_map_integration_assert( false === strpos( $map, 'stroke="#000000"' ), 'A leftover inline stroke attribute would override the CSS-driven border color.' );

	$default_stroke_map = $block->render( array() );
	cea_states_map_integration_assert(
		false !== strpos( $default_stroke_map, '--cea-map-stroke: ' . CEA_States_Map_Block::DEFAULT_STROKE_COLOR ),
		'strokeColor did not fall back to the default when omitted.'
	);
	cea_states_map_integration_assert(
		false !== strpos( $block->render( array( 'strokeColor' => 'not-a-color' ) ), '--cea-map-stroke: ' . CEA_States_Map_Block::DEFAULT_STROKE_COLOR ),
		'An invalid strokeColor value was not rejected in favor of the default.'
	);
	cea_states_map_integration_assert(
		false !== strpos( $map, 'href="https://example.com/jobs/california/"' ) && false !== strpos( $map, 'aria-label="California: CA jobs"' ),
		'The active California state did not render a correct link.'
	);
	cea_states_map_integration_assert(
		false !== strpos( $map, 'href="/jobs/texas/"' ) && false !== strpos( $map, 'aria-label="Texas"' ),
		'The active Texas state (no custom label) did not render a correct link.'
	);
	cea_states_map_integration_assert( 2 === substr_count( $map, '<a ' ), 'Expected exactly 2 anchors (CA, TX), one per configured state.' );

	// --- Hover-label tooltips: linked states only, plain name only --------
	//
	// Regression coverage for a real bug found while building this: inside
	// an SVG-rooted document, DOMDocument::createElementNS() with the XHTML
	// namespace serializes as "<default:div xmlns='...'>" (an auto-generated
	// prefix), which real browsers parse as one literal tag name
	// ("default:div") that no plain `div` CSS selector ever matches —
	// silently breaking every tooltip style rule. Confirmed directly in a
	// real (Playwright-driven) browser before finding the fix
	// (createElement('div') + a literal xmlns *attribute* instead of
	// createElementNS()) — see docs/STATES-MAP-PLAN.md.
	cea_states_map_integration_assert( false === strpos( $map, 'default:div' ), 'A tooltip <div> serialized with an auto-generated namespace prefix, which browsers cannot select with a plain `div` CSS rule.' );

	cea_states_map_integration_assert( false !== strpos( $map, 'data-cea-tip-for="ca"' ), 'The California anchor is missing its tooltip-link attribute.' );
	cea_states_map_integration_assert(
		1 === preg_match( '#<foreignObject[^>]*data-cea-tip="ca"[^>]*>\s*<div[^>]*>California</div>\s*</foreignObject>#', $map ),
		'The California tooltip does not contain exactly the plain state name.'
	);
	cea_states_map_integration_assert(
		false === strpos( $map, '>California: CA jobs</div>' ),
		'The tooltip showed the combined name+label text instead of the plain state name.'
	);
	cea_states_map_integration_assert(
		1 === preg_match( '#<foreignObject[^>]*data-cea-tip="tx"[^>]*>\s*<div[^>]*>Texas</div>#', $map ),
		'The Texas tooltip (no custom label) did not show the plain state name.'
	);
	cea_states_map_integration_assert( 2 === substr_count( $map, 'class="cea-states-map__tooltip"' ), 'Expected exactly 2 tooltips, one per active state.' );
	cea_states_map_integration_assert( false === strpos( $map, 'data-cea-tip="ny"' ), 'An inactive state (New York) unexpectedly has a tooltip.' );

	cea_states_map_integration_assert( 1 === preg_match( '/<[^>]*\bid="ny"[^>]*>/', $map, $ny_tag ), 'Could not find the New York element at all.' );
	cea_states_map_integration_assert( false !== strpos( $ny_tag[0], 'aria-hidden="true"' ), 'An unconfigured state (NY) was not marked aria-hidden.' );
	cea_states_map_integration_assert( false === strpos( $ny_tag[0], 'href' ), 'An unconfigured state (NY) unexpectedly has a link.' );

	// The block-renderer REST route is what Gutenberg's ServerSideRender
	// component actually calls for the editor preview.
	rest_get_server();
	$ssr_request = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/cea/states-map' );
	$ssr_request->set_param( 'attributes', array( 'highlightColor' => '#16a34a' ) );
	$ssr_request->set_param( 'context', 'edit' );
	$ssr_response = rest_do_request( $ssr_request );
	cea_states_map_integration_assert( 200 === $ssr_response->get_status(), 'The block-renderer REST route did not render cea/states-map.' );
	cea_states_map_integration_assert(
		false !== strpos( $ssr_response->get_data()['rendered'], '#16a34a' ),
		'The block-renderer REST route did not apply the requested highlight color.'
	);

	// --- Elementor widget (soft dependency: only if Elementor is active) --
	if ( did_action( 'elementor/loaded' ) ) {
		$widget_types = \Elementor\Plugin::$instance->widgets_manager->get_widget_types();
		cea_states_map_integration_assert( isset( $widget_types['cea_states_map'] ), 'The cea_states_map Elementor widget did not register.' );

		// Instantiates through Elementor's own create_element_instance(),
		// the same path a real Elementor-built page uses.
		$render_elementor_widget = static function ( $highlight, $base, $stroke ) {
			$instance = \Elementor\Plugin::$instance->elements_manager->create_element_instance(
				array(
					'id'         => 'cea' . substr( md5( wp_generate_password( 8, false, false ) ), 0, 6 ),
					'elType'     => 'widget',
					'widgetType' => 'cea_states_map',
					'settings'   => array( 'highlight_color' => $highlight, 'base_color' => $base, 'stroke_color' => $stroke ),
				)
			);
			cea_states_map_integration_assert( null !== $instance, 'Elementor could not instantiate the cea_states_map widget.' );

			ob_start();
			$instance->render_content();
			return ob_get_clean();
		};

		$widget_html = $render_elementor_widget( '#dc2626', '#f3f4f6', '#7c3aed' );
		cea_states_map_integration_assert( false !== strpos( $widget_html, '--cea-map-highlight: #dc2626' ), 'The Elementor widget did not apply its highlight color control.' );
		cea_states_map_integration_assert( false !== strpos( $widget_html, '--cea-map-stroke: #7c3aed' ), 'The Elementor widget did not apply its border color control.' );
		cea_states_map_integration_assert(
			false !== strpos( $widget_html, 'href="https://example.com/jobs/california/"' ),
			'The Elementor widget did not render the active California link.'
		);
	}

	// Empty-directory placeholder: shown to an editor, never to a visitor.
	update_option( CEA_State_Links_Settings::OPTION_NAME, array( 'rows' => array() ) );
	$empty_map = $block->render( array() );
	cea_states_map_integration_assert( 0 === substr_count( $empty_map, '<a ' ), 'A map with no configured states unexpectedly has links.' );

	wp_set_current_user( 1 );
	cea_states_map_integration_assert(
		false !== strpos( $block->render( array() ), 'cea-states-map__placeholder' ),
		'An editor did not see the empty-directory placeholder.'
	);

	wp_set_current_user( 0 );
	cea_states_map_integration_assert(
		false === strpos( $block->render( array() ), 'cea-states-map__placeholder' ),
		'An anonymous visitor saw the empty-directory placeholder text.'
	);

	WP_CLI::success( 'CEA US states map integration tests passed.' );
} finally {
	wp_set_current_user( $previous_user );

	if ( $had_option ) {
		update_option( CEA_State_Links_Settings::OPTION_NAME, $previous_option );
	} else {
		delete_option( CEA_State_Links_Settings::OPTION_NAME );
	}
}
