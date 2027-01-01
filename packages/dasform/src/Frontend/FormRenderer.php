<?php
/**
 * Form output.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Frontend;

use DasForm\Capabilities;
use DasForm\Fields\Field;
use DasForm\Fields\FieldTypes;
use DasForm\Forms\Confirmation;
use DasForm\Forms\Form;
use DasForm\Forms\FormRepository;
use DasForm\Logic\FormState;
use DasForm\Submissions\SpamGuard;

/**
 * Prints a form that works as plain HTML, with the attributes the Interactivity API needs to improve it.
 */
final class FormRenderer {

	public const STYLE  = 'dasform-form';
	public const MODULE = '@dasform/form';

	/**
	 * What the field and step blocks being rendered need. Null outside a form.
	 *
	 * @var array{form: Form, id: string, state: FormState, errors: array<string, string>, step: int}|null
	 */
	private ?array $current = null;

	/**
	 * How many times each form was printed on this page.
	 *
	 * @var array<int, int>
	 */
	private array $counts = array();

	/**
	 * Creates the renderer.
	 *
	 * @param FormRepository $forms   Forms.
	 * @param FormRequest    $request Result of a plain HTML submission.
	 */
	public function __construct(
		private readonly FormRepository $forms,
		private readonly FormRequest $request,
	) {}

	/**
	 * Renders a form.
	 *
	 * @param int $form_id Form ID.
	 */
	public function render( int $form_id ): string {
		$form = $this->forms->find_published( $form_id );

		if ( null === $form || null !== $this->current ) {
			return current_user_can( Capabilities::MANAGE_FORMS )
				? '<p class="dasform-notice">' . esc_html__( 'This form is not published. Only form managers see this message.', 'dasform' ) . '</p>'
				: '';
		}

		wp_enqueue_style( self::STYLE );
		wp_enqueue_script_module( self::MODULE );

		$this->counts[ $form_id ] = ( $this->counts[ $form_id ] ?? 0 ) + 1;

		$id     = 'dasform-' . $form_id . ( $this->counts[ $form_id ] > 1 ? '-' . $this->counts[ $form_id ] : '' );
		$done   = $this->request->was_sent( $form_id );
		$result = $this->request->result( $form_id );
		$state  = FormState::compute( $form->logic(), $this->request->input( $form_id ) ?? $this->starting_values( $form ) );
		$errors = $result->errors ?? array();

		$this->current = array(
			'form'   => $form,
			'id'     => $id,
			'state'  => $state,
			'errors' => $errors,
			'step'   => $this->starting_step( $form, $state, $errors ),
		);

		try {
			$body = '';
			foreach ( $form->block['innerBlocks'] as $block ) {
				$body .= render_block( $block );
			}

			return $this->wrap( $form, $id, $body, $done, $result->message ?? '' );
		} finally {
			$this->current = null;
		}
	}

	/**
	 * Renders a step. Used as a block callback.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Rendered fields.
	 */
	public function render_step( array $attributes, string $content ): string {
		if ( null === $this->current ) {
			return '';
		}

		$index = (int) ( $attributes['index'] ?? 0 );
		$title = wp_strip_all_tags( (string) ( $attributes['title'] ?? '' ) );

		return sprintf(
			'<div class="dasform-step" role="group" tabindex="-1"%s data-wp-context=\'%s\' data-wp-bind--hidden="state.isStepHidden"%s>%s%s</div>',
			'' !== $title ? ' aria-label="' . esc_attr( $title ) . '"' : '',
			$this->json( array( 'stepIndex' => $index ) ),
			$index !== $this->current['step'] ? ' hidden' : '',
			'' !== $title ? '<h3 class="dasform-step__title">' . esc_html( $title ) . '</h3>' : '',
			$content
		);
	}

	/**
	 * Renders a field. Used as a block callback.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public function render_field( array $attributes ): string {
		$field = $this->current['form']->fields[ (string) ( $attributes['name'] ?? '' ) ] ?? null;

		if ( null === $this->current || null === $field ) {
			return '';
		}

		$value = $this->current['state']->values[ $field->name ];
		$error = $this->current['errors'][ $field->name ] ?? '';
		$id    = $this->current['id'] . '-' . $field->name;

		if ( 'hidden' === $field->type ) {
			return sprintf( '<input type="hidden" name="dasform[%s]" value="%s">', esc_attr( $field->name ), esc_attr( is_string( $value ) ? $value : '' ) );
		}

		$inputs = new InputRenderer( $field, $id, $value, '' !== $error, $this->can_be_hidden( $field ) );
		$html   = $inputs->render();

		/**
		 * Filters the input markup of a field, without its label, help and error. Custom field types print their input here.
		 *
		 * @since 0.1.0
		 *
		 * @param string               $html  Input markup.
		 * @param Field                $field Field.
		 * @param string|array<string> $value Current value.
		 * @param string               $id    ID the label points to.
		 */
		$html  = (string) apply_filters( 'dasform_field_input', $html, $field, $value, $id );
		$group = $inputs->is_group();
		$label = esc_html( $field->label )
			. ( $field->required ? ' <span class="dasform-required" aria-hidden="true">*</span>' : '' );
		$help  = $field->attribute( 'help' );

		return sprintf(
			'<%1$s class="dasform-field dasform-field--%2$s" data-field="%3$s" data-wp-context=\'%4$s\' data-wp-bind--hidden="state.isFieldHidden" data-wp-class--has-error="state.fieldError" data-wp-watch="callbacks.markInvalid"%5$s>',
			$group ? 'fieldset' : 'div',
			esc_attr( $field->type ),
			esc_attr( $field->name ),
			$this->json( array( 'field' => $field->name ) ),
			$this->current['state']->visible[ $field->name ] ? '' : ' hidden'
		)
			. ( $group ? '<legend>' . $label . '</legend>' : '<label for="' . esc_attr( $id ) . '">' . $label . '</label>' )
			. $html
			. ( '' !== $help ? '<p class="dasform-help" id="' . esc_attr( $id ) . '-help">' . esc_html( $help ) . '</p>' : '' )
			. '<p class="dasform-error" id="' . esc_attr( $id ) . '-error" data-wp-text="state.fieldError" data-wp-bind--hidden="!state.fieldError"' . ( '' === $error ? ' hidden' : '' ) . '>' . esc_html( $error ) . '</p>'
			. ( $group ? '</fieldset>' : '</div>' );
	}

	/**
	 * Wraps the fields in a form.
	 *
	 * @param Form   $form    Form.
	 * @param string $id      ID of the wrapper.
	 * @param string $body    Rendered fields.
	 * @param bool   $done    Whether the form was just sent.
	 * @param string $message Message about the whole form.
	 */
	private function wrap( Form $form, string $id, string $body, bool $done, string $message ): string {
		$settings = $form->settings();
		$submit   = is_string( $settings['submitLabel'] ?? null ) && '' !== trim( $settings['submitLabel'] ) ? $settings['submitLabel'] : __( 'Send', 'dasform' );
		$steps    = count( $form->steps ) > 0;

		ob_start();
		?>
		<div class="dasform" id="<?php echo esc_attr( $id ); ?>" data-wp-interactive="dasform" data-wp-context='<?php echo $this->context( $form, $done, $message ); // phpcs:ignore WordPress.Security.EscapeOutput -- json() makes it safe in an attribute. ?>'>
			<noscript><style>.dasform [hidden].dasform-field,.dasform [hidden].dasform-step{display:block!important}.dasform-js{display:none!important}</style></noscript>
			<form class="dasform-form" method="post" data-wp-init="callbacks.init" data-wp-on--submit="actions.submit" data-wp-bind--hidden="context.form.done"<?php echo $done ? ' hidden' : ''; ?>>
				<input type="hidden" name="<?php echo esc_attr( FormRequest::FIELD ); ?>" value="<?php echo esc_attr( (string) $form->id ); ?>">
				<input type="hidden" name="<?php echo esc_attr( SpamGuard::TOKEN ); ?>" value="<?php echo esc_attr( SpamGuard::token( $form->id ) ); ?>">
				<div class="dasform-website" aria-hidden="true">
					<label for="<?php echo esc_attr( $id ); ?>-website"><?php esc_html_e( 'Leave this empty', 'dasform' ); ?></label>
					<input type="text" id="<?php echo esc_attr( $id ); ?>-website" name="<?php echo esc_attr( SpamGuard::HONEYPOT ); ?>" tabindex="-1" autocomplete="off">
				</div>
				<p class="dasform-message" role="alert" tabindex="-1" data-wp-text="context.form.message" data-wp-bind--hidden="!context.form.message"<?php echo '' === $message ? ' hidden' : ''; ?>><?php echo esc_html( $message ); ?></p>
				<?php if ( $steps ) : ?>
					<p class="dasform-progress dasform-js" aria-live="polite" data-wp-text="state.progress"></p>
				<?php endif; ?>
				<?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- Rendered blocks. ?>
				<?php
				/**
				 * Fires before the submit button. CAPTCHA providers print their widget here.
				 *
				 * @since 0.1.0
				 *
				 * @param Form $form Form.
				 */
				do_action( 'dasform_before_submit', $form );
				?>
				<div class="dasform-actions">
					<?php if ( $steps ) : ?>
						<button type="button" class="dasform-button dasform-button--back wp-element-button dasform-js" data-wp-on--click="actions.back" data-wp-bind--hidden="state.isFirstStep" hidden><?php esc_html_e( 'Back', 'dasform' ); ?></button>
						<button type="button" class="dasform-button wp-element-button dasform-js" data-wp-on--click="actions.next" data-wp-bind--hidden="state.isLastStep" hidden><?php esc_html_e( 'Next', 'dasform' ); ?></button>
					<?php endif; ?>
					<button type="submit" class="dasform-button wp-element-button" data-wp-bind--hidden="!state.isLastStep" data-wp-bind--disabled="context.form.busy"><?php echo esc_html( $submit ); ?></button>
				</div>
			</form>
			<div class="dasform-confirmation" role="status" tabindex="-1" data-wp-bind--hidden="!context.form.done"<?php echo $done ? '' : ' hidden'; ?>><?php echo $done ? wp_kses_post( Confirmation::for_form( $form )->message ) : ''; ?></div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Returns the data the browser needs. Never add settings such as notifications here.
	 *
	 * @param Form   $form    Form.
	 * @param bool   $done    Whether the form was just sent.
	 * @param string $message Message about the whole form.
	 */
	private function context( Form $form, bool $done, string $message ): string {
		// One object, so that steps and fields change the form's state instead of a copy in their own context.
		$state = array(
			'endpoint' => rest_url( 'dasform/v1/forms/' . $form->id . '/submissions' ),
			'schema'   => $form->logic(),
			'visible'  => (object) ( $this->current['state']->visible ?? array() ),
			'steps'    => $this->current['state']->steps ?? array(),
			'values'   => (object) array(),
			'errors'   => (object) ( $this->current['errors'] ?? array() ),
			'step'     => $this->current['step'] ?? 0,
			'message'  => $message,
			'done'     => $done,
			'busy'     => false,
			'strings'  => array(
				'required' => __( 'This field is required.', 'dasform' ),
				'address'  => __( 'Enter a street, city and postal code.', 'dasform' ),
				'invalid'  => __( 'Check the highlighted fields and try again.', 'dasform' ),
				'network'  => __( 'Your submission could not be sent. Check your connection and try again.', 'dasform' ),
				/* translators: 1: current step number. 2: number of steps. */
				'progress' => __( 'Step %1$d of %2$d', 'dasform' ),
			),
		);

		return $this->json( array( 'form' => $state ) );
	}

	/**
	 * Returns the values a form starts with: defaults, or query parameters where a field allows one.
	 *
	 * @param Form $form Form.
	 * @return array<string, string|array<string>>
	 */
	private function starting_values( Form $form ): array {
		return array_map(
			static function ( Field $field ): string|array {
				$raw = $field->default_value;

				// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- A starting value, cleaned by the field type.
				if ( '' !== $field->prefill && isset( $_GET[ $field->prefill ] ) ) {
					$raw = wp_unslash( $_GET[ $field->prefill ] );
				}
				// phpcs:enable

				if ( 'checkbox' === $field->type && is_string( $raw ) ) {
					$raw = explode( ',', $raw );
				}

				return FieldTypes::get( $field->type )->sanitize( $raw, $field );
			},
			$form->fields
		);
	}

	/**
	 * Returns the step to open: the first with an error, or the first visible one.
	 *
	 * @param Form                  $form   Form.
	 * @param FormState             $state  Form state.
	 * @param array<string, string> $errors Messages keyed by field name.
	 */
	private function starting_step( Form $form, FormState $state, array $errors ): int {
		foreach ( $form->fields as $field ) {
			if ( isset( $errors[ $field->name ] ) && null !== $field->step ) {
				return $field->step;
			}
		}

		return (int) array_search( true, $state->steps, true );
	}

	/**
	 * Whether conditions can hide a field. Such a field cannot use the `required` attribute, because
	 * without JavaScript the browser would insist on a value even when the field does not apply.
	 *
	 * @param Field $field Field.
	 */
	private function can_be_hidden( Field $field ): bool {
		$step = null === $field->step ? array() : ( $this->current['form']->steps[ $field->step ]['conditions'] ?? array() );

		return ! empty( $field->conditions['rules'] ) || ! empty( $step['rules'] );
	}

	/**
	 * Encodes data for a single-quoted attribute.
	 *
	 * @param array<string, mixed> $data Data.
	 */
	private function json( array $data ): string {
		return (string) wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP );
	}
}
