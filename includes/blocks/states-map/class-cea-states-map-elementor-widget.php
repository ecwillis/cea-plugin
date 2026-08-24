<?php
/**
 * The cea_states_map Elementor widget.
 *
 * Only ever require()'d from CEA_States_Map_Block::elementor_widget_class(),
 * itself only ever called from CEA_Block_Registry::init_elementor(), itself
 * only ever invoked from Elementor's own `elementor/widgets/register` hook
 * — so by the time this file loads, \Elementor\Widget_Base is guaranteed
 * to already exist. See docs/STATES-MAP-PLAN.md, section 5, and
 * docs/BLOCKS-PLAN.md, section 7.
 *
 * @package CEA_Plugin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Displays the US states map inside an Elementor-built page.
 *
 * render() delegates to CEA_States_Map_Block::render() — the exact same
 * implementation the Gutenberg block uses — so front-end markup and asset
 * enqueuing are identical between the two builders.
 */
final class CEA_States_Map_Elementor_Widget extends \Elementor\Widget_Base {

	/**
	 * @return string
	 */
	public function get_name() {
		return 'cea_states_map';
	}

	/**
	 * @return string
	 */
	public function get_title() {
		return __( 'US States Map', 'cea-plugin' );
	}

	/**
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-google-maps';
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
		return array( 'map', 'states', 'usa', 'cea' );
	}

	/**
	 * Registers the widget's controls.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->start_controls_section(
			'section_colors',
			array(
				'label' => __( 'Colors', 'cea-plugin' ),
			)
		);

		$this->add_control(
			'highlight_color',
			array(
				'label'   => __( 'Highlight color', 'cea-plugin' ),
				'type'    => \Elementor\Controls_Manager::COLOR,
				'default' => CEA_States_Map_Block::DEFAULT_HIGHLIGHT_COLOR,
			)
		);

		$this->add_control(
			'base_color',
			array(
				'label'   => __( 'Base color', 'cea-plugin' ),
				'type'    => \Elementor\Controls_Manager::COLOR,
				'default' => CEA_States_Map_Block::DEFAULT_BASE_COLOR,
			)
		);

		$this->add_control(
			'stroke_color',
			array(
				'label'   => __( 'Border color', 'cea-plugin' ),
				'type'    => \Elementor\Controls_Manager::COLOR,
				'default' => CEA_States_Map_Block::DEFAULT_STROKE_COLOR,
			)
		);

		$this->add_control(
			'manage_links_notice',
			array(
				'type' => \Elementor\Controls_Manager::RAW_HTML,
				'raw'  => sprintf(
					'<a href="%s" target="_blank" rel="noopener">%s</a>',
					esc_url( admin_url( 'admin.php?page=cea-state-links' ) ),
					esc_html__( 'Manage state links', 'cea-plugin' )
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
		$states_map_block = new CEA_States_Map_Block();

		// CEA_States_Map_Block::render() already returns safe, pre-escaped
		// markup (built via DOMDocument, every dynamic value escaped at
		// construction time).
		echo $states_map_block->render( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			array(
				'highlightColor' => $this->get_settings_for_display( 'highlight_color' ),
				'baseColor'      => $this->get_settings_for_display( 'base_color' ),
				'strokeColor'    => $this->get_settings_for_display( 'stroke_color' ),
			)
		);
	}
}
