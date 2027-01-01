const { test, expect } = require( '@playwright/test' );
const { createPost, login } = require( './utils' );

test( 'a validation rule can be set up and runs in the browser', async ( {
	page,
} ) => {
	const errors = [];
	page.on( 'pageerror', ( error ) => errors.push( String( error ) ) );
	const form = createPost(
		'dasform_form',
		'Validation form',
		'<!-- wp:dasform/form --><!-- wp:dasform/field-text {"name":"code","label":"Code"} /--><!-- wp:dasform/field-phone {"name":"phone","label":"Phone","validation":{"type":"phone_us"}} /--><!-- /wp:dasform/form -->'
	);
	const embed = createPost(
		'page',
		'Validation page',
		`<!-- wp:dasform/form-embed {"formId":${ form.id }} /-->`
	);

	await login( page );
	await page.goto( `/wp-admin/post.php?post=${ form.id }&action=edit` );
	await page.waitForFunction(
		() =>
			window.wp?.data?.select( 'core/block-editor' )?.getBlocks()[ 0 ]
				?.innerBlocks.length === 2
	);
	await page.evaluate( () =>
		window.wp.data
			.dispatch( 'core/preferences' )
			.set( 'core/edit-post', 'welcomeGuide', false )
	);
	const format = page.getByLabel( 'Expected format' );
	const panel = page.getByRole( 'button', {
		name: 'Validation',
		exact: true,
	} );
	await expect( async () => {
		await page.evaluate( () => {
			const { dispatch, select } = window.wp.data;
			dispatch( 'core/block-editor' ).selectBlock(
				select( 'core/block-editor' ).getBlocks()[ 0 ].innerBlocks[ 0 ]
					.clientId
			);
			dispatch( 'core/edit-post' ).openGeneralSidebar(
				'edit-post/block'
			);
		} );
		await expect( panel ).toBeVisible( { timeout: 1000 } );
	} ).toPass();
	await panel.click();
	await format.selectOption( 'custom' );

	const pattern = page.getByLabel( 'Regular expression', { exact: true } );
	const sample = page.getByLabel( 'Try a sample answer' );
	await pattern.fill( '[A-Z' );
	await expect( page.getByText( 'has an error' ) ).toBeVisible();
	await pattern.fill( '[A-Z]{2}\\d{4}' );
	await sample.fill( 'AB12' );
	await expect( page.getByText( 'The sample is refused.' ) ).toBeVisible();
	await sample.fill( 'AB1234' );
	await expect( page.getByText( 'The sample is accepted.' ) ).toBeVisible();
	await page.getByLabel( 'Error message' ).fill( 'Use "AB1234" & co.' );
	await page.evaluate( () =>
		window.wp.data.dispatch( 'core/editor' ).savePost()
	);

	await page.goto( embed.url );
	await page.waitForFunction(
		() => document.querySelector( 'form.dasform-form' ).noValidate
	);
	const error = page.locator( '.dasform-error:visible' );
	const code = page.getByRole( 'textbox', { name: 'Code' } );
	const phone = page.getByRole( 'textbox', { name: 'Phone' } );
	await code.fill( 'nope' );
	await code.blur();
	await expect( error ).toHaveText( 'Use "AB1234" & co.' );
	await code.fill( 'AB1234' );
	await expect( error ).toHaveCount( 0 );
	await phone.fill( '555-0123' );
	await phone.blur();
	await expect( error ).toContainText( '10-digit US' );
	await phone.fill( '(212) 555-0123' );
	await expect( error ).toHaveCount( 0 );
	expect( errors ).toEqual( [] );
} );
