const { test, expect } = require( '@playwright/test' );
const { login, php } = require( './utils' );

test( 'a form can be built, published and embedded', async ( { page } ) => {
	const errors = [];
	page.on( 'pageerror', ( error ) => errors.push( String( error ) ) );
	const title = 'Built in editor ' + Date.now();

	await login( page );
	await page.goto( '/wp-admin/post-new.php?post_type=dasform_form' );
	await page.waitForFunction( () =>
		window.wp?.data
			?.select( 'core/block-editor' )
			?.getBlocks()
			.some( ( { name } ) => name === 'dasform/form' )
	);
	await page.evaluate( () => {
		window.wp.data
			.dispatch( 'core/preferences' )
			.set( 'core/edit-post', 'welcomeGuide', false );
	} );
	const canvas = ( await page
		.locator( 'iframe[name="editor-canvas"]' )
		.count() )
		? page.frameLocator( 'iframe[name="editor-canvas"]' )
		: page;

	await expect( canvas.locator( '.dasform-field' ) ).toHaveCount( 3 );
	await expect( canvas.getByText( 'is not included' ) ).toHaveCount( 0 );

	// A copy gets its own name, and the name follows the label until publishing.
	const attributes = await page.evaluate( async ( postTitle ) => {
		const { select, dispatch } = window.wp.data;
		const editor = select( 'core/block-editor' );
		const form = editor.getBlocks()[ 0 ];
		await dispatch( 'core/block-editor' ).duplicateBlocks( [
			form.innerBlocks[ 0 ].clientId,
		] );
		await dispatch( 'core/editor' ).editPost( { title: postTitle } );
		await new Promise( ( resolve ) => setTimeout( resolve, 500 ) );
		return editor
			.getBlocks()[ 0 ]
			.innerBlocks.map( ( block ) => block.attributes.name );
	}, title );
	expect( attributes ).toEqual( [ 'name', 'name_2', 'email', 'message' ] );

	const label = canvas.locator( '.dasform-label [contenteditable]' ).nth( 1 );
	await label.click();
	await page.keyboard.press( 'ControlOrMeta+a' );
	await page.keyboard.type( 'Company name' );

	const id = await page.evaluate( async () => {
		const { select, dispatch } = window.wp.data;
		await dispatch( 'core/editor' ).editPost( { status: 'publish' } );
		await dispatch( 'core/editor' ).savePost();
		return select( 'core/editor' ).getCurrentPostId();
	} );
	const names = php( `
		$form = ( new DasForm\\Forms\\FormRepository() )->find_published( ${ id } );
		echo '<<<' . wp_json_encode( array( array_keys( $form->fields ), $form->settings()['notifications'][0]['to'] ) ) . '>>>';
	` );
	expect( names ).toEqual( [
		[ 'name', 'company_name', 'email', 'message' ],
		'{admin_email}',
	] );

	await page.goto( '/wp-admin/post-new.php?post_type=page' );
	await page.waitForFunction( () =>
		window.wp?.blocks?.getBlockType( 'dasform/form-embed' )
	);
	await page.evaluate( ( formId ) => {
		const { dispatch } = window.wp.data;
		dispatch( 'core/preferences' ).set(
			'core/edit-post',
			'welcomeGuide',
			false
		);
		dispatch( 'core/block-editor' ).insertBlocks(
			window.wp.blocks.createBlock( 'dasform/form-embed', { formId } )
		);
	}, id );
	const preview = ( await page
		.locator( 'iframe[name="editor-canvas"]' )
		.count() )
		? page.frameLocator( 'iframe[name="editor-canvas"]' )
		: page;
	await expect( preview.getByText( 'Company name' ) ).toBeVisible();
	expect( errors ).toEqual( [] );
} );
