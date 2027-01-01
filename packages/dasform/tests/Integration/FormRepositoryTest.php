<?php
/**
 * Form loading tests.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Tests\Integration;

/**
 * Covers reading forms from block markup.
 */
final class FormRepositoryTest extends IntegrationTestCase {

	/**
	 * Fields are found at any depth, with valid, unique names.
	 */
	public function test_fields_get_unique_names(): void {
		$form = $this->form(
			$this->field( 'text', 'name' )
			. '<!-- wp:group --><div class="wp-block-group">' . $this->field( 'text', 'name' ) . '</div><!-- /wp:group -->'
			. $this->field( 'email', '', array( 'label' => 'Your É-mail!' ) )
			. $this->field( 'text', '', array( 'label' => '2nd line' ) )
			. $this->field( 'nonsense', 'ignored' )
		);

		self::assertSame( array( 'name', 'name_2', 'your_e_mail', 'text_2nd_line' ), array_keys( $form->fields ) );
	}

	/**
	 * Fields know which step they are in.
	 */
	public function test_steps(): void {
		$form = $this->form(
			'<!-- wp:dasform/step {"title":"One"} -->' . $this->field( 'text', 'a' ) . '<!-- /wp:dasform/step -->'
			. '<!-- wp:dasform/step {"title":"Two"} -->' . $this->field( 'text', 'b' ) . '<!-- /wp:dasform/step -->'
		);

		self::assertSame( array( 'One', 'Two' ), array_column( $form->steps, 'title' ) );
		self::assertSame( 0, $form->fields['a']->step );
		self::assertSame( 1, $form->fields['b']->step );
	}

	/**
	 * Settings have safe defaults.
	 */
	public function test_settings(): void {
		$form = $this->form( '' );
		self::assertTrue( $form->stores_submissions() );
		self::assertSame( 0, $form->retention_days() );

		$form = $this->form(
			'',
			array(
				'storeSubmissions' => false,
				'retentionDays'    => 30,
			)
		);
		self::assertFalse( $form->stores_submissions() );
		self::assertSame( 30, $form->retention_days() );
	}
}
