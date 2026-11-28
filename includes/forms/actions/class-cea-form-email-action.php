<?php
/**
 * Form email action.
 *
 * @package CEA_Plugin
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends a form submission through wp_mail().
 */
final class CEA_Form_Email_Action {

	/**
	 * Returns the registry definition.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_definition() {
		return array(
			'label'             => __( 'Email notification', 'cea-plugin' ),
			'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
			'validate_callback' => array( __CLASS__, 'validate_settings' ),
			'render_callback'   => array( __CLASS__, 'render_settings' ),
			'execute_callback'  => array( __CLASS__, 'execute' ),
		);
	}

	/**
	 * Returns default email settings.
	 *
	 * @return array<string, string>
	 */
	public static function get_defaults() {
		return array(
			'to'             => sanitize_email( get_option( 'admin_email', '' ) ),
			'reply_to_field' => '',
			'subject'        => __( 'New {{form.title}} submission', 'cea-plugin' ),
			'message'        => __( "A new submission was received:\n\n{{all_fields}}", 'cea-plugin' ),
		);
	}

	/**
	 * Sanitizes email action settings.
	 *
	 * @param array<string, mixed> $settings Submitted settings.
	 * @param array<string, mixed> $existing Existing settings.
	 * @return array<string, string>
	 */
	public static function sanitize_settings( $settings, $existing = array() ) {
		unset( $existing );

		$defaults = self::get_defaults();

		return array(
			'to'             => isset( $settings['to'] ) ? sanitize_text_field( $settings['to'] ) : $defaults['to'],
			'reply_to_field' => isset( $settings['reply_to_field'] ) && is_scalar( $settings['reply_to_field'] )
				? sanitize_key( (string) $settings['reply_to_field'] )
				: $defaults['reply_to_field'],
			'subject'        => isset( $settings['subject'] ) ? sanitize_text_field( $settings['subject'] ) : $defaults['subject'],
			'message'        => isset( $settings['message'] ) ? sanitize_textarea_field( $settings['message'] ) : $defaults['message'],
		);
	}

	/**
	 * Validates email action settings.
	 *
	 * @param array<string, mixed> $settings Email settings.
	 * @param array<string, mixed> $context  Optional validation context.
	 * @return true|WP_Error
	 */
	public static function validate_settings( $settings, $context = array() ) {
		$recipients = self::parse_recipients( isset( $settings['to'] ) ? $settings['to'] : '' );

		if ( is_wp_error( $recipients ) ) {
			return $recipients;
		}

		if ( empty( $settings['subject'] ) ) {
			return new WP_Error( 'cea_form_email_subject', __( 'Email actions require a subject.', 'cea-plugin' ) );
		}

		if ( empty( $settings['message'] ) ) {
			return new WP_Error( 'cea_form_email_message', __( 'Email actions require a message.', 'cea-plugin' ) );
		}

		$reply_to_field = isset( $settings['reply_to_field'] ) ? $settings['reply_to_field'] : '';

		if ( ! is_string( $reply_to_field ) || $reply_to_field !== sanitize_key( $reply_to_field ) ) {
			return new WP_Error( 'cea_form_email_reply_to_field', __( 'Select a valid Reply-To email field.', 'cea-plugin' ) );
		}

		if ( '' !== $reply_to_field && isset( $context['fields'] ) && is_array( $context['fields'] ) ) {
			foreach ( $context['fields'] as $field ) {
				if ( isset( $field['key'], $field['type'] ) && $reply_to_field === $field['key'] && 'email' === $field['type'] ) {
					return true;
				}
			}

			return new WP_Error( 'cea_form_email_reply_to_field', __( 'The Reply-To field is missing or is not an email field.', 'cea-plugin' ) );
		}

		return true;
	}

	/**
	 * Renders email action settings.
	 *
	 * @param string               $name     Base field name.
	 * @param array<string, mixed> $settings Email settings.
	 * @param array<string, mixed> $context  Optional rendering context.
	 * @return void
	 */
	public static function render_settings( $name, $settings, $context = array() ) {
		$settings = wp_parse_args( $settings, self::get_defaults() );
		$fields   = isset( $context['fields'] ) && is_array( $context['fields'] ) ? $context['fields'] : array();
		$matched  = false;
		?>
		<p>
			<label>
				<strong><?php echo esc_html__( 'Recipients', 'cea-plugin' ); ?></strong>
				<input type="text" class="widefat" name="<?php echo esc_attr( $name ); ?>[to]" value="<?php echo esc_attr( $settings['to'] ); ?>">
			</label>
			<span class="description"><?php echo esc_html__( 'Separate multiple email addresses with commas.', 'cea-plugin' ); ?></span>
		</p>
		<p>
			<label>
				<strong><?php echo esc_html__( 'Reply-To field', 'cea-plugin' ); ?></strong>
				<select class="widefat" name="<?php echo esc_attr( $name ); ?>[reply_to_field]" data-cea-reply-to-field>
					<option value=""><?php echo esc_html__( 'None', 'cea-plugin' ); ?></option>
					<?php foreach ( $fields as $field ) : ?>
						<?php if ( empty( $field['key'] ) || ! isset( $field['type'] ) || 'email' !== $field['type'] ) : ?>
							<?php continue; ?>
						<?php endif; ?>
						<?php $matched = $matched || $settings['reply_to_field'] === $field['key']; ?>
						<option value="<?php echo esc_attr( $field['key'] ); ?>" <?php selected( $settings['reply_to_field'], $field['key'] ); ?>><?php echo esc_html( $field['label'] . ' (' . $field['key'] . ')' ); ?></option>
					<?php endforeach; ?>
					<?php if ( '' !== $settings['reply_to_field'] && ! $matched ) : ?>
						<option value="<?php echo esc_attr( $settings['reply_to_field'] ); ?>" selected><?php echo esc_html__( 'Unavailable field', 'cea-plugin' ); ?> (<?php echo esc_html( $settings['reply_to_field'] ); ?>)</option>
					<?php endif; ?>
				</select>
			</label>
			<span class="description"><?php echo esc_html__( 'Optional. Choose the Email field containing the submitter’s address. If left blank by the submitter, no Reply-To header is added.', 'cea-plugin' ); ?></span>
		</p>
		<p>
			<label>
				<strong><?php echo esc_html__( 'Subject', 'cea-plugin' ); ?></strong>
				<input type="text" class="widefat" name="<?php echo esc_attr( $name ); ?>[subject]" value="<?php echo esc_attr( $settings['subject'] ); ?>">
			</label>
		</p>
		<p>
			<label>
				<strong><?php echo esc_html__( 'Message', 'cea-plugin' ); ?></strong>
				<textarea class="widefat" rows="7" name="<?php echo esc_attr( $name ); ?>[message]"><?php echo esc_textarea( $settings['message'] ); ?></textarea>
			</label>
			<span class="description"><?php echo esc_html__( 'Tokens: {{all_fields}}, {{field.FIELD_KEY}}, {{form.title}}, {{site.name}}, {{site.url}}, {{submitted_at}}.', 'cea-plugin' ); ?></span>
		</p>
		<?php
	}

	/**
	 * Sends an email action.
	 *
	 * @param array<string, mixed> $submission Submission data.
	 * @param array<string, mixed> $settings   Email settings.
	 * @return true|WP_Error
	 */
	public static function execute( $submission, $settings ) {
		$valid = self::validate_settings( $settings );

		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$headers        = array();
		$reply_to_field = isset( $settings['reply_to_field'] ) ? $settings['reply_to_field'] : '';

		if ( '' !== $reply_to_field ) {
			$field = isset( $submission['fields'][ $reply_to_field ] ) ? $submission['fields'][ $reply_to_field ] : array();

			if ( ! isset( $field['type'] ) || 'email' !== $field['type'] ) {
				return new WP_Error( 'cea_form_email_reply_to_field', __( 'The Reply-To field is missing or is not an email field.', 'cea-plugin' ) );
			}

			$value = isset( $field['value'] ) ? $field['value'] : '';

			if ( ! is_string( $value ) || false !== strpos( $value, "\r" ) || false !== strpos( $value, "\n" ) || ( '' !== $value && ! is_email( $value ) ) ) {
				return new WP_Error( 'cea_form_email_reply_to_address', __( 'The Reply-To field must contain a valid email address.', 'cea-plugin' ) );
			}

			if ( '' !== $value ) {
				$headers[] = 'Reply-To: ' . sanitize_email( $value );
			}
		}

		$recipients = self::parse_recipients( $settings['to'] );
		$subject    = sanitize_text_field( CEA_Form_Action_Dispatcher::replace_tokens( $settings['subject'], $submission ) );
		$message    = CEA_Form_Action_Dispatcher::replace_tokens( $settings['message'], $submission );
		$sent       = wp_mail( $recipients, $subject, $message, $headers );

		return $sent
			? true
			: new WP_Error( 'cea_form_email_failed', __( 'WordPress could not send the form notification email.', 'cea-plugin' ) );
	}

	/**
	 * Parses and validates recipient addresses.
	 *
	 * @param mixed $value Recipient list.
	 * @return array<int, string>|WP_Error
	 */
	private static function parse_recipients( $value ) {
		$parts      = preg_split( '/[\s,;]+/', is_string( $value ) ? trim( $value ) : '' );
		$recipients = array();

		foreach ( is_array( $parts ) ? $parts : array() as $part ) {
			if ( '' === $part ) {
				continue;
			}

			if ( ! is_email( $part ) || false !== strpos( $part, "\n" ) || false !== strpos( $part, "\r" ) ) {
				return new WP_Error( 'cea_form_email_recipient', __( 'Email actions require valid recipient addresses.', 'cea-plugin' ) );
			}

			$recipients[] = sanitize_email( $part );
		}

		if ( empty( $recipients ) ) {
			return new WP_Error( 'cea_form_email_recipient', __( 'Email actions require at least one recipient.', 'cea-plugin' ) );
		}

		return array_values( array_unique( $recipients ) );
	}
}
