<?php
/**
 * State Links administrator screen.
 *
 * @package CEA_Plugin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders and processes the CEA > State Links settings screen.
 */
final class CEA_State_Links_Settings_Page {

	/** CEA submenu slug. */
	const SUBMENU_SLUG = 'cea-state-links';

	/**
	 * This screen's admin hook suffix.
	 *
	 * Captured from add_submenu_page()'s own return value rather than
	 * guessed/hardcoded as a string. WordPress derives a submenu's hook
	 * prefix from sanitize_title() of the *parent menu's title* ("CEA" ->
	 * "cea"), not the parent's slug ("cea-plugin") — so the real hook
	 * here is `cea_page_cea-state-links`, not the `cea-plugin_page_...`
	 * a reasonable-looking guess would produce. Confirmed directly
	 * against WP core's add_menu_page()/get_plugin_page_hookname() source
	 * after the guessed string silently broke asset enqueuing (the
	 * screen loaded, but state-links.js never did) — see
	 * docs/STATES-MAP-PLAN.md.
	 *
	 * @var string
	 */
	private static $hook_suffix = '';

	/**
	 * Registers administrator hooks.
	 *
	 * @return void
	 */
	public static function register_hooks() {
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_menu', array( __CLASS__, 'register_page' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * Registers the state-links option and its settings field.
	 *
	 * @return void
	 */
	public static function register_settings() {
		CEA_State_Links_Settings::register();

		add_settings_section(
			'cea_state_links_section',
			__( 'State links', 'cea-plugin' ),
			array( __CLASS__, 'render_section_description' ),
			self::SUBMENU_SLUG
		);

		add_settings_field(
			'cea_state_links_rows',
			__( 'States', 'cea-plugin' ),
			array( __CLASS__, 'render_rows_field' ),
			self::SUBMENU_SLUG,
			'cea_state_links_section'
		);
	}

	/**
	 * Registers the page under the CEA menu.
	 *
	 * @return void
	 */
	public static function register_page() {
		self::$hook_suffix = (string) add_submenu_page(
			'cea-plugin',
			__( 'State Links', 'cea-plugin' ),
			__( 'State Links', 'cea-plugin' ),
			'manage_options',
			self::SUBMENU_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Enqueues the repeater UI's assets, only on this screen.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function enqueue_assets( $hook ) {
		if ( '' === self::$hook_suffix || self::$hook_suffix !== $hook ) {
			return;
		}

		wp_enqueue_media(); // Registers the wp.media() picker used by the flag-image control below.
		wp_enqueue_style( 'cea-state-links-admin', CEA_PLUGIN_URL . 'assets/admin/state-links.css', array(), CEA_PLUGIN_VERSION );
		wp_enqueue_script( 'cea-state-links-admin', CEA_PLUGIN_URL . 'assets/admin/state-links.js', array( 'jquery' ), CEA_PLUGIN_VERSION, true );
		wp_localize_script(
			'cea-state-links-admin',
			'ceaStateLinksAdmin',
			array(
				'removeConfirm'    => __( 'Remove this state link?', 'cea-plugin' ),
				'flagPickerTitle'  => __( 'Select a flag image', 'cea-plugin' ),
				'flagPickerButton' => __( 'Use this image', 'cea-plugin' ),
			)
		);
	}

	/**
	 * Renders the settings page.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage state links.', 'cea-plugin' ) );
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'CEA State Links', 'cea-plugin' ); ?></h1>

			<?php settings_errors(); ?>

			<form action="options.php" method="post">
				<?php
				settings_fields( CEA_State_Links_Settings::GROUP );
				do_settings_sections( self::SUBMENU_SLUG );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Renders the settings-section description.
	 *
	 * @return void
	 */
	public static function render_section_description() {
		echo '<p>' . esc_html__( 'Add a link for any state that has a page on this site. The US States Map block/widget highlights every state listed below and links to its page; every other state renders in a neutral color with no link.', 'cea-plugin' ) . '</p>';
	}

	/**
	 * Renders the state-links repeater table.
	 *
	 * @return void
	 */
	public static function render_rows_field() {
		$links  = CEA_State_Links_Settings::get_links();
		$states = CEA_Us_States::get_all();
		?>
		<table class="wp-list-table widefat fixed striped" id="cea-state-links-table">
			<thead>
				<tr>
					<th style="width: 18%;"><?php echo esc_html__( 'State', 'cea-plugin' ); ?></th>
					<th style="width: 30%;"><?php echo esc_html__( 'URL', 'cea-plugin' ); ?></th>
					<th style="width: 17%;"><?php echo esc_html__( 'Label (optional)', 'cea-plugin' ); ?></th>
					<th style="width: 25%;"><?php echo esc_html__( 'Flag image (optional)', 'cea-plugin' ); ?></th>
					<th></th>
				</tr>
			</thead>
			<tbody id="cea-state-links-rows" data-cea-list="state-links">
				<?php foreach ( $links as $code => $entry ) : ?>
					<?php self::render_row( $code, $entry, $states ); ?>
				<?php endforeach; ?>
			</tbody>
		</table>

		<p>
			<button type="button" class="button" data-cea-add="state-link"><?php echo esc_html__( 'Add a state', 'cea-plugin' ); ?></button>
		</p>

		<script type="text/html" id="tmpl-cea-state-link-row">
			<?php self::render_row( '__INDEX__', array( 'url' => '', 'label' => '', 'flag_id' => 0 ), $states, true ); ?>
		</script>
		<?php
	}

	/**
	 * Renders one state-link row.
	 *
	 * @param string $index       Row index — a real state code for an existing row, or `__INDEX__` for the JS template.
	 * @param array{url: string, label: string, flag_id: int} $entry Row data.
	 * @param array<string, string> $states      All 50 states, code => name.
	 * @param bool   $is_template Whether this is the empty JS-cloned template row.
	 * @return void
	 */
	private static function render_row( $index, array $entry, array $states, $is_template = false ) {
		$name     = CEA_State_Links_Settings::OPTION_NAME . '[rows][' . $index . ']';
		$flag_id  = isset( $entry['flag_id'] ) ? absint( $entry['flag_id'] ) : 0;
		$has_flag = $flag_id > 0 && wp_attachment_is_image( $flag_id );
		?>
		<tr class="cea-state-link-row">
			<td>
				<select name="<?php echo esc_attr( $name ); ?>[state]">
					<option value=""><?php echo esc_html__( '— Select a state —', 'cea-plugin' ); ?></option>
					<?php foreach ( $states as $code => $state_name ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>" <?php selected( ! $is_template && $code === $index ); ?>><?php echo esc_html( $state_name ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
			<td>
				<input type="text" class="widefat" placeholder="https://example.com/jobs/california/" name="<?php echo esc_attr( $name ); ?>[url]" value="<?php echo esc_attr( $entry['url'] ); ?>">
			</td>
			<td>
				<input type="text" class="widefat" name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( $entry['label'] ); ?>">
			</td>
			<td>
				<div class="cea-state-link-flag" data-cea-flag-field>
					<img
						src="<?php echo $has_flag ? esc_url( wp_get_attachment_image_url( $flag_id, 'thumbnail' ) ) : ''; ?>"
						class="cea-state-link-flag__preview"
						alt=""
						<?php echo $has_flag ? '' : 'hidden'; ?>
					>
					<input type="hidden" name="<?php echo esc_attr( $name ); ?>[flag_id]" value="<?php echo esc_attr( $has_flag ? $flag_id : 0 ); ?>" data-cea-flag-input>
					<button type="button" class="button" data-cea-select-flag><?php echo esc_html__( 'Select image', 'cea-plugin' ); ?></button>
					<button type="button" class="button-link-delete" data-cea-remove-flag <?php echo $has_flag ? '' : 'hidden'; ?>><?php echo esc_html__( 'Remove', 'cea-plugin' ); ?></button>
				</div>
			</td>
			<td>
				<button type="button" class="button-link-delete" data-cea-remove><?php echo esc_html__( 'Remove', 'cea-plugin' ); ?></button>
			</td>
		</tr>
		<?php
	}
}
