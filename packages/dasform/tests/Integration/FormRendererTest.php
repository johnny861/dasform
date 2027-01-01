<?php
/**
 * Form output tests.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Tests\Integration;

/**
 * Covers the HTML of embedded forms.
 */
final class FormRendererTest extends IntegrationTestCase {

	/**
	 * Renders the embed block.
	 *
	 * @param int $id Form ID.
	 */
	private function embed( int $id ): string {
		return do_blocks( "<!-- wp:dasform/form-embed {\"formId\":$id} /-->" );
	}

	/**
	 * Settings such as notification addresses never reach the page, and labels are escaped.
	 */
	public function test_output_is_safe(): void {
		$form = $this->form(
			$this->field(
				'text',
				'name',
				array(
					'label'       => 'Name <img src=x onerror=alert(1)>',
					'placeholder' => '"><script>',
					'help'        => "It's <b>",
				)
			),
			array( 'notifications' => array( array( 'to' => 'secret@example.com' ) ) )
		);
		$html = $this->embed( $form->id );

		self::assertStringContainsString( 'name="dasform[name]"', $html );
		self::assertStringNotContainsString( 'secret@example.com', $html );
		self::assertStringNotContainsString( '<img', $html );
		self::assertStringNotContainsString( '<script>', $html );
		self::assertStringContainsString( '&lt;b&gt;', $html );
	}

	/**
	 * The same form can appear twice without repeating IDs.
	 */
	public function test_ids_are_unique(): void {
		$form = $this->form( $this->field( 'text', 'name' ) . $this->field( 'text', 'name' ) );
		preg_match_all( '/ id="([^"]+)"/', $this->embed( $form->id ) . $this->embed( $form->id ), $ids );

		self::assertNotEmpty( $ids[1] );
		self::assertSame( array_unique( $ids[1] ), $ids[1] );
	}

	/**
	 * Visitors do not see unpublished forms.
	 */
	public function test_unpublished_form(): void {
		$form = $this->form( $this->field( 'text', 'name' ), array(), 'draft' );
		self::assertStringContainsString( 'not published', $this->embed( $form->id ) );

		$this->login( '' );
		self::assertSame( '', $this->embed( $form->id ) );
	}

	/**
	 * Only fields that name a parameter take their value from the URL.
	 */
	public function test_prefill(): void {
		$form               = $this->form(
			$this->field(
				'hidden',
				'source',
				array(
					'defaultValue' => 'direct',
					'prefillParam' => 'utm_source',
				)
			) . $this->field( 'text', 'name', array( 'defaultValue' => 'Default' ) )
		);
		$_GET['utm_source'] = '"news';
		$_GET['name']       = 'ignored';
		$html               = $this->embed( $form->id );
		unset( $_GET['utm_source'], $_GET['name'] );

		self::assertStringContainsString( 'value="&quot;news"', $html );
		self::assertStringContainsString( 'value="Default"', $html );
	}

	/**
	 * Fields that conditions can hide are not `required` in HTML, because the browser would insist on them.
	 */
	public function test_required_attribute(): void {
		$conditions = array( 'rules' => array( array( 'field' => 'a' ) ) );
		$form       = $this->form(
			$this->field( 'text', 'a', array( 'required' => true ) )
			. $this->field(
				'text',
				'b',
				array(
					'required'   => true,
					'conditions' => $conditions,
				)
			)
		);

		self::assertSame( 1, substr_count( $this->embed( $form->id ), 'required="required"' ) );
	}
}
