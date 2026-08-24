<?php
/**
 * The cea/states-carousel block type.
 *
 * @package CEA_Plugin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders a JS-driven carousel of every configured state: that state's
 * uploaded flag image above its name, linking to its configured page.
 *
 * Which states appear is global (CEA_State_Links_Settings::get_links()),
 * the same directory the US States Map block reads — so this block has no
 * picker of its own, matching CEA_States_Map_Block's approach. See
 * docs/STATES-CAROUSEL-PLAN.md.
 */
final class CEA_States_Carousel_Block extends CEA_Block_Base {

	/**
	 * @return string
	 */
	public function slug() {
		return 'cea/states-carousel';
	}

	/**
	 * @return string
	 */
	public function build_path() {
		return CEA_PLUGIN_DIR . 'build/blocks/states-carousel';
	}

	/**
	 * Returns the Elementor widget class for this block type, lazily
	 * loading its file first.
	 *
	 * Only ever called from CEA_Block_Registry::init_elementor(), itself
	 * only ever invoked from Elementor's own `elementor/widgets/register`
	 * hook — so \Elementor\Widget_Base is guaranteed to already exist by
	 * the time this require runs. Same pattern as
	 * CEA_States_Map_Block::elementor_widget_class().
	 *
	 * @return string
	 */
	public function elementor_widget_class() {
		require_once __DIR__ . '/class-cea-states-carousel-elementor-widget.php';

		return CEA_States_Carousel_Elementor_Widget::class;
	}

	/**
	 * Renders the block's front-end markup.
	 *
	 * @param array $attributes Unused; this block takes no attributes — see docs/STATES-CAROUSEL-PLAN.md.
	 * @return string
	 */
	public function render( array $attributes ) {
		$links = CEA_State_Links_Settings::get_links();

		if ( empty( $links ) ) {
			if ( current_user_can( 'edit_posts' ) ) {
				return '<p class="cea-states-carousel__placeholder">' . esc_html__( 'No states have pages yet — add some under CEA > State Links.', 'cea-plugin' ) . '</p>';
			}

			return '';
		}

		$states = CEA_Us_States::get_all();
		$items  = '';

		foreach ( $links as $code => $link ) {
			if ( ! isset( $states[ $code ] ) ) {
				continue; // Defensive; sanitize() already only accepts known codes.
			}

			$items .= $this->build_item( $code, $states[ $code ], $link );
		}

		if ( '' === $items ) {
			return '';
		}

		wp_enqueue_style( 'cea-states-carousel', CEA_PLUGIN_URL . 'assets/public/states-carousel.css', array(), CEA_PLUGIN_VERSION );
		wp_enqueue_script( 'cea-states-carousel', CEA_PLUGIN_URL . 'assets/public/states-carousel.js', array(), CEA_PLUGIN_VERSION, true );

		return sprintf(
			'<div class="cea-states-carousel" data-cea-carousel>
				<button type="button" class="cea-states-carousel__arrow cea-states-carousel__arrow--prev" data-cea-carousel-prev aria-label="%1$s">%2$s</button>
				<ul class="cea-states-carousel__track" data-cea-carousel-track role="list">%3$s</ul>
				<button type="button" class="cea-states-carousel__arrow cea-states-carousel__arrow--next" data-cea-carousel-next aria-label="%4$s">%5$s</button>
			</div>',
			esc_attr__( 'Previous state', 'cea-plugin' ),
			'&#8249;',
			$items,
			esc_attr__( 'Next state', 'cea-plugin' ),
			'&#8250;'
		);
	}

	/**
	 * Builds one carousel item: flag (or a placeholder, for a state with no
	 * uploaded flag) above the state's name, the whole thing a link to its
	 * configured page.
	 *
	 * @param string                                        $code  State code, e.g. 'TX'.
	 * @param string                                        $name  Full state name.
	 * @param array{url: string, label: string, flag_id: int} $link Configured link.
	 * @return string
	 */
	private function build_item( $code, $name, array $link ) {
		$flag_id  = isset( $link['flag_id'] ) ? absint( $link['flag_id'] ) : 0;
		// Re-validated here, not just trusted from storage: defensive
		// against an attachment deleted from the media library after this
		// entry was saved, same reasoning as the admin screen's own
		// $has_flag check in CEA_State_Links_Settings_Page::render_row().
		$has_flag = $flag_id > 0 && wp_attachment_is_image( $flag_id );

		if ( $has_flag ) {
			// alt="" deliberately: the state name is already visible text
			// right below the image inside the same link, so a screen
			// reader announcing the image too would just repeat it.
			$image = wp_get_attachment_image(
				$flag_id,
				'thumbnail',
				false,
				array(
					'class'   => 'cea-states-carousel__flag',
					'alt'     => '',
					'loading' => 'lazy',
				)
			);
		} else {
			$image = sprintf(
				'<span class="cea-states-carousel__flag cea-states-carousel__flag--placeholder" aria-hidden="true">%s</span>',
				esc_html( $code )
			);
		}

		return sprintf(
			'<li class="cea-states-carousel__item">
				<a class="cea-states-carousel__link" href="%1$s">
					%2$s
					<span class="cea-states-carousel__name">%3$s</span>
				</a>
			</li>',
			esc_url( $link['url'] ),
			$image,
			esc_html( $name )
		);
	}
}
