<?php
/**
 * The cea/states-map block type.
 *
 * @package CEA_Plugin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders an inline, real-anchor US states map.
 *
 * Every state with a configured link becomes a real `<a href>` wrapping
 * its shape — no JavaScript is required for click-through, hover, or
 * keyboard access, which is the concrete meaning of "static, minimal JS,
 * SEO-friendly" for this block. See docs/STATES-MAP-PLAN.md, section 6.
 */
final class CEA_States_Map_Block extends CEA_Block_Base {

	/** Default highlight (active state) color. */
	const DEFAULT_HIGHLIGHT_COLOR = '#2563eb';

	/** Default base (inactive state) color. */
	const DEFAULT_BASE_COLOR = '#d1d5db';

	/** Default state boundary (stroke) color. */
	const DEFAULT_STROKE_COLOR = '#000000';

	/** SVG namespace. */
	const SVG_NS = 'http://www.w3.org/2000/svg';

	/** XLink namespace, set alongside plain href for older UA compatibility. */
	const XLINK_NS = 'http://www.w3.org/1999/xlink';

	/** XHTML namespace, for the hover-label <foreignObject> content. */
	const XHTML_NS = 'http://www.w3.org/1999/xhtml';

	/** Template's viewBox width (assets/public/us-states-map.svg). */
	const VIEWBOX_WIDTH = 600;

	/** Template's viewBox height. */
	const VIEWBOX_HEIGHT = 400;

	/** Hover-label box width, in template viewBox units. */
	const LABEL_WIDTH = 100;

	/** Hover-label box height, in template viewBox units. */
	const LABEL_HEIGHT = 22;

	/** Gap between a state's anchor point and the bottom of its label. */
	const LABEL_GAP = 6;

	/** Minimum distance a label is kept from the viewBox edge. */
	const LABEL_EDGE_MARGIN = 2;

	/**
	 * Per-state hover-label anchor points, in template viewBox coordinates.
	 *
	 * Each point is that state's shape's area-weighted polygon centroid
	 * (shoelace formula), computed from the actual path/polygon/polyline
	 * geometry in the SVG template — not a bounding-box midpoint, which
	 * lands outside the shape entirely for concave/split states (Florida's
	 * L-shape, Michigan's two peninsulas). For the handful of states whose
	 * parts are too scattered for even an area-weighted centroid to land on
	 * any of them (Hawaii's separate islands), the point is that state's
	 * single largest sub-part's own centroid instead. Every point below was
	 * verified — not assumed — to fall inside its own state's actual
	 * polygon via a real point-in-polygon test, and cross-checked visually
	 * by rendering all 50 as dots on the map. See docs/STATES-MAP-PLAN.md.
	 *
	 * @var array<string, array{0: float, 1: float}>
	 */
	const LABEL_ANCHORS = array(
		'AL' => array( 415.6, 260.6 ),
		'AK' => array( 71.4, 318.1 ),
		'AZ' => array( 127.5, 232.8 ),
		'AR' => array( 348.2, 235.7 ),
		'CA' => array( 48.7, 175.4 ),
		'CO' => array( 203.6, 174.6 ),
		'CT' => array( 547.5, 109.6 ),
		'DE' => array( 527.4, 152.7 ),
		'FL' => array( 475.4, 311.6 ),
		'GA' => array( 455.4, 257.5 ),
		'HI' => array( 210.1, 357.4 ),
		'ID' => array( 119.8, 86.7 ),
		'IL' => array( 379.5, 160.5 ),
		'IN' => array( 410.7, 159.6 ),
		'IA' => array( 332.6, 134.3 ),
		'KS' => array( 281.1, 185.8 ),
		'KY' => array( 425.4, 191.6 ),
		'LA' => array( 356.0, 289.4 ),
		'ME' => array( 567.3, 48.9 ),
		'MD' => array( 513.7, 154.7 ),
		'MA' => array( 554.3, 98.2 ),
		'MI' => array( 413.2, 96.9 ),
		'MN' => array( 322.4, 75.4 ),
		'MS' => array( 382.3, 264.0 ),
		'MO' => array( 345.7, 186.6 ),
		'MT' => array( 174.4, 56.9 ),
		'NE' => array( 267.0, 142.2 ),
		'NV' => array( 85.5, 152.4 ),
		'NH' => array( 551.4, 78.3 ),
		'NJ' => array( 532.4, 134.3 ),
		'NM' => array( 191.2, 238.9 ),
		'NY' => array( 514.8, 98.0 ),
		'NC' => array( 495.2, 209.1 ),
		'ND' => array( 262.9, 58.7 ),
		'OH' => array( 446.9, 149.2 ),
		'OK' => array( 290.5, 227.0 ),
		'OR' => array( 60.0, 79.7 ),
		'PA' => array( 497.8, 131.8 ),
		'RI' => array( 558.5, 105.5 ),
		'SC' => array( 482.1, 235.2 ),
		'SD' => array( 263.7, 101.0 ),
		'TN' => array( 416.3, 216.6 ),
		'TX' => array( 268.3, 284.7 ),
		'UT' => array( 138.2, 162.3 ),
		'VT' => array( 539.4, 75.8 ),
		'VA' => array( 495.8, 180.6 ),
		'WA' => array( 72.9, 33.0 ),
		'WV' => array( 473.8, 168.3 ),
		'WI' => array( 366.1, 96.5 ),
		'WY' => array( 188.1, 116.1 ),
	);

	/**
	 * @return string
	 */
	public function slug() {
		return 'cea/states-map';
	}

	/**
	 * @return string
	 */
	public function build_path() {
		return CEA_PLUGIN_DIR . 'build/blocks/states-map';
	}

	/**
	 * Coerces raw block/widget attributes into the shape render() expects.
	 *
	 * @param array $attributes Raw attributes from the Gutenberg block or Elementor widget.
	 * @return array{highlightColor: string, baseColor: string, strokeColor: string}
	 */
	public function normalize_attributes( array $attributes ) {
		return array(
			'highlightColor' => $this->normalize_hex_color( isset( $attributes['highlightColor'] ) ? $attributes['highlightColor'] : null, self::DEFAULT_HIGHLIGHT_COLOR ),
			'baseColor'      => $this->normalize_hex_color( isset( $attributes['baseColor'] ) ? $attributes['baseColor'] : null, self::DEFAULT_BASE_COLOR ),
			'strokeColor'    => $this->normalize_hex_color( isset( $attributes['strokeColor'] ) ? $attributes['strokeColor'] : null, self::DEFAULT_STROKE_COLOR ),
		);
	}

	/**
	 * Returns the Elementor widget class for this block type, lazily
	 * loading its file first.
	 *
	 * Only ever called from CEA_Block_Registry::init_elementor(), itself
	 * only ever invoked from Elementor's own `elementor/widgets/register`
	 * hook — so \Elementor\Widget_Base is guaranteed to already exist by
	 * the time this require runs. See CEA_Form_Block::elementor_widget_class()
	 * for the same pattern, and docs/BLOCKS-PLAN.md, section 7.
	 *
	 * @return string
	 */
	public function elementor_widget_class() {
		require_once __DIR__ . '/class-cea-states-map-elementor-widget.php';

		return CEA_States_Map_Elementor_Widget::class;
	}

	/**
	 * Renders the block's front-end markup.
	 *
	 * @param array $attributes Raw or normalized attributes; either is accepted.
	 * @return string
	 */
	public function render( array $attributes ) {
		$normalized = $this->normalize_attributes( $attributes );
		$links      = CEA_State_Links_Settings::get_links();
		$svg        = $this->build_svg_markup( $links );

		if ( '' === $svg ) {
			return '';
		}

		wp_enqueue_style( 'cea-states-map', CEA_PLUGIN_URL . 'assets/public/states-map.css', array(), CEA_PLUGIN_VERSION );

		$empty_notice = '';

		if ( empty( $links ) && current_user_can( 'edit_posts' ) ) {
			$empty_notice = '<p class="cea-states-map__placeholder">' . esc_html__( 'No states have pages yet — add some under CEA > State Links.', 'cea-plugin' ) . '</p>';
		}

		return sprintf(
			'<div class="cea-states-map" role="group" aria-label="%1$s" style="--cea-map-highlight: %2$s; --cea-map-base: %3$s; --cea-map-stroke: %4$s;">%5$s</div>%6$s',
			esc_attr__( 'Map of U.S. states with available pages', 'cea-plugin' ),
			esc_attr( $normalized['highlightColor'] ),
			esc_attr( $normalized['baseColor'] ),
			esc_attr( $normalized['strokeColor'] ),
			$svg,
			$empty_notice
		);
	}

	/**
	 * Builds the inline SVG markup: every configured state wrapped in a
	 * real `<a href>`, every other state left inert.
	 *
	 * @param array<string, array{url: string, label: string}> $links Configured state links.
	 * @return string Empty string if the template failed to load.
	 */
	private function build_svg_markup( array $links ) {
		$template_path = CEA_PLUGIN_DIR . 'assets/public/us-states-map.svg';

		if ( ! file_exists( $template_path ) ) {
			return '';
		}

		$dom                     = new DOMDocument();
		$dom->preserveWhiteSpace = false;
		$dom->formatOutput       = false;

		$previous_setting = libxml_use_internal_errors( true );
		$loaded            = $dom->load( $template_path );
		libxml_use_internal_errors( $previous_setting );

		if ( ! $loaded ) {
			return '';
		}

		$elements_by_id = array();

		foreach ( $dom->getElementsByTagName( '*' ) as $element ) {
			if ( $element->hasAttribute( 'id' ) ) {
				$elements_by_id[ $element->getAttribute( 'id' ) ] = $element;
			}
		}

		$svg_element = $dom->getElementsByTagName( 'svg' )->item( 0 );
		$tooltips    = array();

		foreach ( CEA_Us_States::get_all() as $code => $name ) {
			$svg_id = strtolower( $code );

			if ( ! isset( $elements_by_id[ $svg_id ] ) ) {
				continue; // Defensive; states-map-smoke.php already asserts every code has a matching id.
			}

			$target = $elements_by_id[ $svg_id ];

			if ( isset( $links[ $code ] ) ) {
				$this->activate_state( $dom, $target, $code, $name, $links[ $code ] );

				if ( $svg_element ) {
					$tooltip = $this->build_tooltip( $dom, $code, $name );

					if ( $tooltip ) {
						$tooltips[] = $tooltip;
					}
				}
			} else {
				$this->deactivate_state( $target );
			}
		}

		// Appended after the main loop (not per-state, inline) so every
		// tooltip paints on top of every state shape regardless of that
		// state's position in the original template's draw order.
		foreach ( $tooltips as $tooltip ) {
			$svg_element->appendChild( $tooltip );
		}

		return $svg_element ? $dom->saveXML( $svg_element ) : '';
	}

	/**
	 * Wraps a state's shape in a real anchor linking to its configured page.
	 *
	 * @param DOMDocument                        $dom    Owning document.
	 * @param DOMElement                         $target The state's <g>/<path>/<polygon>/<polyline>.
	 * @param string                             $code   State code, e.g. 'CA'.
	 * @param string                             $name   Full state name.
	 * @param array{url: string, label: string}  $link   Configured link.
	 * @return void
	 */
	private function activate_state( DOMDocument $dom, DOMElement $target, $code, $name, array $link ) {
		$label = '' !== $link['label']
			/* translators: 1: State name, 2: Custom label. */
			? sprintf( __( '%1$s: %2$s', 'cea-plugin' ), $name, $link['label'] )
			: $name;

		$anchor = $dom->createElementNS( self::SVG_NS, 'a' );
		$anchor->setAttribute( 'href', esc_url( $link['url'] ) );
		$anchor->setAttributeNS( self::XLINK_NS, 'xlink:href', esc_url( $link['url'] ) );
		$anchor->setAttribute( 'class', 'cea-states-map__state cea-states-map__state--active' );
		$anchor->setAttribute( 'aria-label', $label );
		// Links this anchor to its hover-label <foreignObject> — see
		// build_tooltip() and the :has() rules in states-map.css. Deliberately
		// a separate attribute from aria-label: the hover label always shows
		// the plain state name only, never the admin's custom label text.
		$anchor->setAttribute( 'data-cea-tip-for', strtolower( $code ) );

		$title = $dom->createElementNS( self::SVG_NS, 'title' );
		$title->textContent = $label;
		$anchor->appendChild( $title );

		$target->parentNode->replaceChild( $anchor, $target );
		$anchor->appendChild( $target );
	}

	/**
	 * Marks a state's shape as inert: not a link, hidden from assistive tech.
	 *
	 * @param DOMElement $target The state's <g>/<path>/<polygon>/<polyline>.
	 * @return void
	 */
	private function deactivate_state( DOMElement $target ) {
		$existing_class = $target->getAttribute( 'class' );
		$target->setAttribute( 'class', trim( $existing_class . ' cea-states-map__state cea-states-map__state--inactive' ) );
		$target->setAttribute( 'aria-hidden', 'true' );
	}

	/**
	 * Builds a hover-label <foreignObject> for an active state: a real,
	 * visibly styled tooltip (states-map.css), not just the browser's
	 * native title tooltip on the <a> — shown only for linked states, and
	 * always the plain state name, never the admin's custom label. Shown
	 * on hover/focus via a plain CSS `:has()` rule per state in
	 * states-map.css targeting this element's data-cea-tip attribute — no
	 * JavaScript. Positioned at that state's precomputed LABEL_ANCHORS
	 * point, clamped to stay within the template's viewBox so edge states
	 * (California, Maine, ...) don't render off the map. Verified this
	 * approach directly in a real browser before committing to it: SVG's
	 * `::after` generated content computes a style but never actually
	 * paints, so a <foreignObject> with real (X)HTML content inside is
	 * used instead — see docs/STATES-MAP-PLAN.md.
	 *
	 * @param DOMDocument $dom  Owning document.
	 * @param string      $code State code, e.g. 'CA'.
	 * @param string      $name Full state name.
	 * @return DOMElement|null Null if this code has no known label anchor.
	 */
	private function build_tooltip( DOMDocument $dom, $code, $name ) {
		if ( ! isset( self::LABEL_ANCHORS[ $code ] ) ) {
			return null; // Defensive; states-map-smoke.php asserts every code has an anchor.
		}

		list( $anchor_x, $anchor_y ) = self::LABEL_ANCHORS[ $code ];

		$x = min(
			max( $anchor_x - self::LABEL_WIDTH / 2, self::LABEL_EDGE_MARGIN ),
			self::VIEWBOX_WIDTH - self::LABEL_WIDTH - self::LABEL_EDGE_MARGIN
		);
		$y = min(
			max( $anchor_y - self::LABEL_HEIGHT - self::LABEL_GAP, self::LABEL_EDGE_MARGIN ),
			self::VIEWBOX_HEIGHT - self::LABEL_HEIGHT - self::LABEL_EDGE_MARGIN
		);

		$foreign_object = $dom->createElementNS( self::SVG_NS, 'foreignObject' );
		$foreign_object->setAttribute( 'class', 'cea-states-map__tooltip' );
		$foreign_object->setAttribute( 'data-cea-tip', strtolower( $code ) );
		$foreign_object->setAttribute( 'x', (string) round( $x, 1 ) );
		$foreign_object->setAttribute( 'y', (string) round( $y, 1 ) );
		$foreign_object->setAttribute( 'width', (string) self::LABEL_WIDTH );
		$foreign_object->setAttribute( 'height', (string) self::LABEL_HEIGHT );

		// Deliberately createElement() (no namespace) plus a literal xmlns
		// attribute, not createElementNS(). Inside an SVG-rooted document,
		// createElementNS() with the XHTML namespace makes DOMDocument
		// invent an auto-generated "default:" prefix on serialization
		// (saveXML() produces "<default:div xmlns='...'>"), and browsers
		// parse that as one literal tag name ("default:div"), which no
		// plain `div` CSS selector or querySelector('div') ever matches —
		// silently breaking every rule in states-map.css that targets the
		// tooltip's inner div. Confirmed this exact failure directly in a
		// real browser before finding this fix, not assumed — see
		// docs/STATES-MAP-PLAN.md. This form serializes as a clean,
		// unprefixed "<div xmlns='...'>", which real browsers correctly
		// treat as a plain HTML div once foreignObject content switches
		// them back into HTML parsing rules.
		$div = $dom->createElement( 'div' );
		$div->setAttribute( 'xmlns', self::XHTML_NS );
		$div->textContent = $name;
		$foreign_object->appendChild( $div );

		return $foreign_object;
	}

	/**
	 * Validates a hex color attribute, falling back to a default.
	 *
	 * @param mixed  $value   Raw attribute value.
	 * @param string $default Fallback color.
	 * @return string
	 */
	private function normalize_hex_color( $value, $default ) {
		if ( ! is_string( $value ) ) {
			return $default;
		}

		$sanitized = sanitize_hex_color( $value );

		return $sanitized ? $sanitized : $default;
	}
}
