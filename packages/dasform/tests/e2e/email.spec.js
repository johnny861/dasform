const { test, expect } = require( '@playwright/test' );
const { createPost, login, php } = require( './utils' );

/**
 * Opens a post in the editor with the settings of its root block showing.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @param {string}                          url  Editor URL.
 * @param {string}                          root Root block name.
 */
async function openEditor( page, url, root ) {
	await page.goto( url );
	await page.waitForFunction(
		( name ) =>
			window.wp?.data
				?.select( 'core/block-editor' )
				?.getBlocks()
				.some( ( block ) => block.name === name ),
		root
	);
	await page.evaluate( () =>
		window.wp.data
			.dispatch( 'core/preferences' )
			.set( 'core/edit-post', 'welcomeGuide', false )
	);
	await selectRoot( page );
}

/**
 * Selects the root block and shows its settings.
 *
 * @param {import('@playwright/test').Page} page Page.
 */
async function selectRoot( page ) {
	await page.evaluate( () => {
		const { dispatch, select } = window.wp.data;
		dispatch( 'core/block-editor' ).selectBlock(
			select( 'core/block-editor' ).getBlocks()[ 0 ].clientId
		);
		dispatch( 'core/edit-post' ).openGeneralSidebar( 'edit-post/block' );
	} );
}

test( 'a template can be edited and previewed', async ( { page } ) => {
	const errors = [];
	page.on( 'pageerror', ( error ) => errors.push( String( error ) ) );

	await login( page );
	await openEditor(
		page,
		'/wp-admin/post-new.php?post_type=dasform_email',
		'dasform/email'
	);

	// Blocks can be inserted once the email block has been drawn.
	await page.waitForFunction( () => {
		const editor = window.wp.data.select( 'core/block-editor' );
		return editor.canInsertBlockType(
			'dasform/email-section',
			editor.getBlocks()[ 0 ].clientId
		);
	} );
	const inserted = await page.evaluate( async () => {
		const { select, dispatch } = window.wp.data;
		const { createBlock } = window.wp.blocks;
		const root = select( 'core/block-editor' ).getBlocks()[ 0 ].clientId;
		const text = () => createBlock( 'core/paragraph', { content: 'Text' } );
		dispatch( 'core/block-editor' ).insertBlocks(
			[
				createBlock( 'dasform/email-section', {}, [ text() ] ),
				createBlock( 'dasform/email-columns', {}, [
					createBlock( 'dasform/email-column', {}, [ text() ] ),
					createBlock( 'dasform/email-column', {}, [ text() ] ),
				] ),
				createBlock( 'dasform/email-button', {
					label: 'Visit',
					url: '{site_url}',
				} ),
				createBlock( 'dasform/email-divider' ),
				createBlock( 'dasform/email-spacer' ),
			],
			undefined,
			root,
			false
		);
		await new Promise( ( resolve ) => setTimeout( resolve, 500 ) );
		return select( 'core/block-editor' )
			.getBlocks( root )
			.map( ( { name } ) => name );
	} );
	expect( inserted ).toHaveLength( 8 );

	// A new post moves the focus to its title at some point while loading, so select until it holds.
	const previewButton = page.getByRole( 'button', {
		name: 'Preview with sample answers',
	} );
	await expect( async () => {
		await selectRoot( page );
		await expect( previewButton ).toBeVisible( { timeout: 1000 } );
	} ).toPass();
	await previewButton.click();
	const preview = page.frameLocator( 'iframe.dasform-preview' );
	await expect( preview.getByText( 'ada@example.com' ) ).toBeVisible();
	await expect(
		preview.getByRole( 'heading', { name: 'Sample form' } )
	).toBeVisible();
	await expect(
		preview.getByRole( 'link', { name: 'Visit' } )
	).toHaveAttribute( 'href', /^http/ );
	await page.screenshot( {
		path: `artifacts/email-${ new URL( page.url() ).port }.png`,
	} );
	expect( errors ).toEqual( [] );
} );

test( 'emails are set up on the form, sent and logged', async ( { page } ) => {
	const errors = [];
	page.on( 'pageerror', ( error ) => errors.push( String( error ) ) );
	const subject = 'Notice ' + Date.now();
	const form = createPost(
		'dasform_form',
		subject,
		'<!-- wp:dasform/form --><!-- wp:dasform/field-email {"name":"email","label":"Email"} /--><!-- /wp:dasform/form -->'
	);

	await login( page );
	await openEditor(
		page,
		`/wp-admin/post.php?post=${ form.id }&action=edit`,
		'dasform/form'
	);
	await page.getByRole( 'button', { name: 'Add email' } ).click();
	await page.getByRole( 'button', { name: 'Email: New email' } ).click();
	await page
		.getByRole( 'textbox', { name: 'To', exact: true } )
		.fill( '{field:email}' );
	await page
		.getByRole( 'textbox', { name: 'Name', exact: true } )
		.fill( subject );
	await page
		.getByRole( 'checkbox', { name: 'Send only for some answers' } )
		.check();
	await page.getByLabel( 'Test' ).selectOption( 'contains' );
	await page.getByLabel( 'Value' ).fill( '@example.com' );
	await page.screenshot( {
		path: `artifacts/form-${ new URL( page.url() ).port }.png`,
	} );
	await page.evaluate( () =>
		window.wp.data.dispatch( 'core/editor' ).savePost()
	);

	const pending = php( `
		$_SERVER['REMOTE_ADDR'] = '192.0.2.9';
		// WordPress starts WP-Cron by calling itself. Inside the container the site has another address.
		add_filter( 'cron_request', static function ( array $request ): array {
			$request['url'] = str_replace( home_url(), 'http://wordpress', $request['url'] );
			$request['args']['headers']['Host'] = wp_parse_url( home_url(), PHP_URL_HOST ) . ':' . wp_parse_url( home_url(), PHP_URL_PORT );
			$request['args']['timeout'] = 2;
			return $request;
		} );
		delete_transient( 'doing_cron' );
		$token   = DasForm\\Submissions\\SpamGuard::token( ${ form.id }, time() - 60 );
		$request = new WP_REST_Request( 'POST', '/dasform/v1/forms/${ form.id }/submissions' );
		$request->set_body_params( array( 'dasform' => array( 'email' => 'ada@example.com' ), 'dasform_token' => $token ) );
		$status = rest_do_request( $request )->get_status();
		$count  = count( as_get_scheduled_actions( array( 'hook' => 'dasform_send_notification', 'status' => 'pending' ) ) );
		echo '<<<' . wp_json_encode( array( $status, $count > 0 ) ) . '>>>';
	` );
	expect( pending ).toEqual( [ 201, true ] );

	// The email is sent in the background, without any help from the test.
	const row = page.locator( '#the-list tr', { hasText: subject } ).first();
	await expect( async () => {
		await page.goto(
			'/wp-admin/edit.php?post_type=dasform_form&page=dasform-email-log'
		);
		await expect( row ).toBeVisible( { timeout: 1000 } );
	} ).toPass( { timeout: 15000 } );
	await expect( row ).toContainText( 'a***@example.com' );
	await row.getByRole( 'link' ).last().click();
	await expect( page.locator( '#the-list' ) ).toContainText( subject );
	await expect( page.locator( 'body' ) ).toContainText( 'ada@example.com' );
	expect( errors ).toEqual( [] );
} );
