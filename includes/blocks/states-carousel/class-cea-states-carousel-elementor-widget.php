<?php
/**
 * The cea_states_carousel Elementor widget.
 *
 * Only ever require()'d from
 * CEA_States_Carousel_Block::elementor_widget_class(), itself only ever
 * called from CEA_Block_Registry::init_elementor(), itself only ever
 * invoked from Elementor's own `elementor/widgets/register` hook — so by
 * the time this file loads, \Elementor\Widget_Base is guaranteed to
 * already exist. Same pattern as class-cea-states-map-elementor-widget.php.
 *
 * @package CEA_Plugin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Displays the states carousel inside an Elementor-built page.
 *
 * render() delegates to CEA_States_Carousel_Block::render() — the exact
 * same implementation the Gutenberg block uses — so front-end markup and
 * asset enqueuing are identical between the two builders.
 */
final class CEA_States_Carousel_Elementor_Widget extends \Elementor\Widget_Base {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cea_states_carousel';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'US States Carousel', 'cea-plugin' );
	}

	/**
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-slider-push';
	}

	/**
	 * @return array
	 */
	public function get_categories() {
		return array( 'cea' );
	}

	/**
	 * @return array
	 */
	public function get_keywords() {
		return array( 'carousel', 'states', 'flags', 'usa', 'cea' );
	}

	/**
	 * Registers the widget's controls.
	 *
	 * No color/style controls: this block takes no attributes at all (see
	 * docs/STATES-CAROUSEL-PLAN.md) — which states appear, and their flag
	 * images, are both managed globally on CEA > State Links, not per
	 * placement, matching CEA_States_Map_Elementor_Widget's "manage
	 * elsewhere" notice pattern.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->start_controls_section(
			'section_states',
			array(
				'label' => __( 'States', 'cea-plugin' ),
			)
		);

		$this->add_control(
			'manage_links_notice',
			array(
				'type' => \Elementor\Controls_Manager::RAW_HTML,
				'raw'  => sprintf(
					'<a href="%s" target="_blank" rel="noopener">%s</a>',
					esc_url( admin_url( 'admin.php?page=cea-state-links' ) ),
					esc_html__( 'Manage state links and flag images', 'cea-plugin' )
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Renders the widget's front-end markup.
	 *
	 * @return void
	 */
	protected function render() {
		$states_carousel_block = new CEA_States_Carousel_Block();

		// CEA_States_Carousel_Block::render() already returns safe,
		// pre-escaped markup (every dynamic value escaped at construction
		// time).
		echo $states_carousel_block->render( array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
