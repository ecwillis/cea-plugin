<?php
/**
 * Mutating WordPress CLI integration tests for the US States Carousel
 * feature, and the flag-image upload feature it depends on.
 *
 * The state-links option is restored to its original value (or deleted, if
 * it didn't exist) in a cleanup block.
 *
 * For the "a real image attachment / a real non-image post" fixtures below,
 * this deliberately *borrows* whatever real attachment/post IDs already
 * exist on the site read-only, rather than creating temporary ones via
 * wp_upload_bits(): this test suite runs as a non-www-data CLI user without
 * filesystem write access to wp-content/uploads (confirmed directly — a
 * real EACCES-style failure, not assumed), and creating a throwaway
 * attachment isn't worth either weakening that directory's permissions or
 * requiring www-data to run tests. Neither borrowed row is ever modified or
 * deleted — only its ID is read and used inside our own cea_state_links
 * option value.
 *
 * Run with:
 * wp eval-file wp-content/plugins/cea-plugin/tests/states-carousel-integration.php --path=/path/to/wordpress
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
function cea_states_carousel_integration_assert( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

$previous_user   = get_current_user_id();
$had_option      = ( false !== get_option( CEA_State_Links_Settings::OPTION_NAME, false ) );
$previous_option = get_option( CEA_State_Links_Settings::OPTION_NAME, array() );

$image_attachment_id     = 0;
$non_image_attachment_id = 0;

try {
	// --- get_links() normalizes legacy (pre-flag_id) stored data ----------
	//
	// Deliberately run before CEA_State_Links_Settings_Page::register_settings()
	// below: once that registers the sanitize_option filter, update_option()
	// would immediately normalize this shape for us, defeating the point of
	// this test. CEA_Plugin::init() only calls register_settings() on
	// admin_init, which never fires in this WP_CLI context — see
	// states-map-integration.php for the same reasoning applied to admin
	// rendering — so no such filter exists yet at this point in the script.
	//
	// Regression coverage for real live data this schema change had to stay
	// compatible with: entries saved before `flag_id` existed have no such
	// key at all in the raw stored option, not just an empty/zero value.
	update_option(
		CEA_State_Links_Settings::OPTION_NAME,
		array( 'NC' => array( 'url' => '/north-carolina', 'label' => '' ) ) // Old shape; no flag_id key.
	);
	$raw = get_option( CEA_State_Links_Settings::OPTION_NAME );
	cea_states_carousel_integration_assert(
		! array_key_exists( 'flag_id', $raw['NC'] ),
		'Test setup error: the raw fixture unexpectedly already has a flag_id key (is a sanitize filter already active?).'
	);
	$normalized = CEA_State_Links_Settings::get_links();
	cea_states_carousel_integration_assert(
		isset( $normalized['NC']['flag_id'] ) && 0 === $normalized['NC']['flag_id'],
		'get_links() did not normalize a legacy entry missing the flag_id key.'
	);
	cea_states_carousel_integration_assert( '/north-carolina' === $normalized['NC']['url'], 'get_links() lost the URL while normalizing a legacy entry.' );

	wp_set_current_user( 1 ); // The test env's one administrator.

	// CEA_State_Links_Settings_Page::register_hooks() is is_admin()-gated in
	// CEA_Plugin::init(), which is false in this CLI context, so this calls
	// what admin_init would have called directly.
	CEA_State_Links_Settings_Page::register_settings();

	// --- Borrow real, already-existing rows read-only (see file docblock) ---

	global $wpdb;
	$image_attachment_id = (int) $wpdb->get_var(
		"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type LIKE 'image/%' ORDER BY ID ASC LIMIT 1"
	);
	$non_image_attachment_id = (int) $wpdb->get_var(
		"SELECT ID FROM {$wpdb->posts} WHERE post_type != 'attachment' AND post_status = 'publish' ORDER BY ID ASC LIMIT 1"
	);

	if ( ! $image_attachment_id || ! wp_attachment_is_image( $image_attachment_id ) ) {
		WP_CLI::warning( 'No real image attachment exists on this site to borrow for the flag-rendering assertions — skipping those.' );
		$image_attachment_id = 0;
	}

	if ( ! $non_image_attachment_id || wp_attachment_is_image( $non_image_attachment_id ) ) {
		WP_CLI::warning( 'No real non-image post exists on this site to borrow for the flag-rejection assertion — skipping it.' );
		$non_image_attachment_id = 0;
	}

	// --- sanitize(): a real, valid image is kept; a real, non-image post is rejected ---
	if ( $image_attachment_id && $non_image_attachment_id ) {
		$sanitized = CEA_State_Links_Settings::sanitize(
			array(
				'rows' => array(
					array( 'state' => 'CA', 'url' => 'https://example.com/ca/', 'flag_id' => $image_attachment_id ),
					array( 'state' => 'TX', 'url' => 'https://example.com/tx/', 'flag_id' => $non_image_attachment_id ),
				),
			)
		);
		cea_states_carousel_integration_assert( $image_attachment_id === $sanitized['CA']['flag_id'], 'A valid image attachment ID was not kept by sanitize().' );
		cea_states_carousel_integration_assert( 0 === $sanitized['TX']['flag_id'], 'A real, non-image attachment ID was not rejected by sanitize().' );
	}

	// --- CEA_States_Carousel_Block::render() -------------------------------
	update_option(
		CEA_State_Links_Settings::OPTION_NAME,
		array(
			'rows' => array(
				array( 'state' => 'CA', 'url' => 'https://example.com/ca/', 'label' => 'CA jobs', 'flag_id' => $image_attachment_id ),
				array( 'state' => 'TX', 'url' => '/jobs/texas/', 'label' => '', 'flag_id' => 0 ),
			),
		)
	);

	$block = new CEA_States_Carousel_Block();
	$html  = $block->render( array() );

	cea_states_carousel_integration_assert( '' !== $html, 'The block produced no output with a non-empty directory.' );
	cea_states_carousel_integration_assert( 2 === substr_count( $html, 'cea-states-carousel__item' ), 'Expected exactly 2 carousel items, one per configured state.' );
	cea_states_carousel_integration_assert( false !== strpos( $html, 'href="https://example.com/ca/"' ), 'The California item did not link to its configured URL.' );
	cea_states_carousel_integration_assert( false !== strpos( $html, '>California<' ), 'The California item did not show the state name.' );

	if ( $image_attachment_id ) {
		$flag_url = wp_get_attachment_image_url( $image_attachment_id, 'thumbnail' );
		cea_states_carousel_integration_assert(
			false !== strpos( $html, 'src="' . $flag_url . '"' ),
			'The state with an uploaded flag did not render a real <img> pointing at that attachment.'
		);
	}

	cea_states_carousel_integration_assert( false !== strpos( $html, 'href="/jobs/texas/"' ), 'The Texas item did not link to its configured URL.' );
	cea_states_carousel_integration_assert(
		false !== strpos( $html, 'cea-states-carousel__flag--placeholder" aria-hidden="true">TX<' ),
		'The state with no uploaded flag did not fall back to the code placeholder.'
	);
	cea_states_carousel_integration_assert(
		false !== strpos( $html, 'data-cea-carousel-prev' ) && false !== strpos( $html, 'data-cea-carousel-next' ),
		'The carousel is missing its arrow controls.'
	);

	// A flag_id pointing at an attachment deleted after being saved must
	// fall back to the placeholder too, not fatal or render a broken <img>
	// — defends CEA_States_Carousel_Block::build_item()'s render-time
	// re-validation (wp_attachment_is_image()), not just sanitize()'s.
	update_option(
		CEA_State_Links_Settings::OPTION_NAME,
		array( 'rows' => array( array( 'state' => 'WA', 'url' => '/wa/', 'flag_id' => 999999999 ) ) )
	);
	$stale_flag_html = $block->render( array() );
	cea_states_carousel_integration_assert(
		false !== strpos( $stale_flag_html, 'cea-states-carousel__flag--placeholder" aria-hidden="true">WA<' ),
		'A stale/nonexistent flag_id did not fall back to the placeholder.'
	);

	// --- Elementor widget (soft dependency: only if Elementor is active) --
	if ( did_action( 'elementor/loaded' ) ) {
		update_option(
			CEA_State_Links_Settings::OPTION_NAME,
			array( 'rows' => array( array( 'state' => 'CA', 'url' => 'https://example.com/ca/', 'flag_id' => $image_attachment_id ) ) )
		);

		$widget_types = \Elementor\Plugin::$instance->widgets_manager->get_widget_types();
		cea_states_carousel_integration_assert( isset( $widget_types['cea_states_carousel'] ), 'The cea_states_carousel Elementor widget did not register.' );

		// Instantiates through Elementor's own create_element_instance(),
		// the same path a real Elementor-built page uses.
		$instance = \Elementor\Plugin::$instance->elements_manager->create_element_instance(
			array(
				'id'         => 'cea' . substr( md5( wp_generate_password( 8, false, false ) ), 0, 6 ),
				'elType'     => 'widget',
				'widgetType' => 'cea_states_carousel',
				'settings'   => array(),
			)
		);
		cea_states_carousel_integration_assert( null !== $instance, 'Elementor could not instantiate the cea_states_carousel widget.' );

		ob_start();
		$instance->render_content();
		$widget_html = ob_get_clean();

		cea_states_carousel_integration_assert(
			false !== strpos( $widget_html, 'href="https://example.com/ca/"' ),
			'The Elementor widget did not render the configured link.'
		);
	}

	// The block-renderer REST route is what Gutenberg's ServerSideRender
	// component actually calls for the editor preview.
	update_option(
		CEA_State_Links_Settings::OPTION_NAME,
		array( 'rows' => array( array( 'state' => 'CA', 'url' => 'https://example.com/ca/', 'flag_id' => $image_attachment_id ) ) )
	);

	rest_get_server();
	$ssr_request  = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/cea/states-carousel' );
	$ssr_request->set_param( 'context', 'edit' );
	$ssr_response = rest_do_request( $ssr_request );
	cea_states_carousel_integration_assert( 200 === $ssr_response->get_status(), 'The block-renderer REST route did not render cea/states-carousel.' );
	cea_states_carousel_integration_assert(
		false !== strpos( $ssr_response->get_data()['rendered'], 'cea-states-carousel' ),
		'The block-renderer REST route did not return the carousel markup.'
	);

	// --- Empty-directory placeholder: shown to an editor, never to a visitor ---
	update_option( CEA_State_Links_Settings::OPTION_NAME, array( 'rows' => array() ) );

	wp_set_current_user( 1 );
	cea_states_carousel_integration_assert(
		false !== strpos( $block->render( array() ), 'cea-states-carousel__placeholder' ),
		'An editor did not see the empty-directory placeholder.'
	);

	wp_set_current_user( 0 );
	cea_states_carousel_integration_assert( '' === $block->render( array() ), 'An anonymous visitor saw output for an empty directory.' );

	WP_CLI::success( 'CEA US states carousel integration tests passed.' );
} finally {
	wp_set_current_user( $previous_user );

	// $image_attachment_id / $non_image_attachment_id are real, pre-existing
	// rows borrowed read-only (see file docblock) — never created by this
	// test, so never deleted by it either.

	if ( $had_option ) {
		update_option( CEA_State_Links_Settings::OPTION_NAME, $previous_option );
	} else {
		delete_option( CEA_State_Links_Settings::OPTION_NAME );
	}
}
