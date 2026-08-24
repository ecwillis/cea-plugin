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

		foreach ( CEA_Us_States::get_all() as $code => $name ) {
			$svg_id = strtolower( $code );

			if ( ! isset( $elements_by_id[ $svg_id ] ) ) {
				continue; // Defensive; states-map-smoke.php already asserts every code has a matching id.
			}

			$target = $elements_by_id[ $svg_id ];

			if ( isset( $links[ $code ] ) ) {
				$this->activate_state( $dom, $target, $name, $links[ $code ] );
			} else {
				$this->deactivate_state( $target );
			}
		}

		$svg_element = $dom->getElementsByTagName( 'svg' )->item( 0 );

		return $svg_element ? $dom->saveXML( $svg_element ) : '';
	}

	/**
	 * Wraps a state's shape in a real anchor linking to its configured page.
	 *
	 * @param DOMDocument                  $dom    Owning document.
	 * @param DOMElement                   $target The state's <g>/<path>/<polygon>/<polyline>.
	 * @param string                       $name   Full state name.
	 * @param array{url: string, label: string} $link Configured link.
	 * @return void
	 */
	private function activate_state( DOMDocument $dom, DOMElement $target, $name, array $link ) {
		$label = '' !== $link['label']
			/* translators: 1: State name, 2: Custom label. */
			? sprintf( __( '%1$s: %2$s', 'cea-plugin' ), $name, $link['label'] )
			: $name;

		$anchor = $dom->createElementNS( self::SVG_NS, 'a' );
		$anchor->setAttribute( 'href', esc_url( $link['url'] ) );
		$anchor->setAttributeNS( self::XLINK_NS, 'xlink:href', esc_url( $link['url'] ) );
		$anchor->setAttribute( 'class', 'cea-states-map__state cea-states-map__state--active' );
		$anchor->setAttribute( 'aria-label', $label );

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
