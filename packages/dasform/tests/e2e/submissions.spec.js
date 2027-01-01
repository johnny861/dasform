const { test, expect } = require( '@playwright/test' );
const { createPost, login, php } = require( './utils' );

test( 'submissions can be searched, read, trashed and exported', async ( {
	page,
} ) => {
	const title = 'Admin list ' + Date.now();
	const form = createPost(
		'dasform_form',
		title,
		'<!-- wp:dasform/form --><!-- wp:dasform/field-text {"name":"name","label":"Name"} /--><!-- /wp:dasform/form -->'
	);
	php( `
		$repo = new DasForm\\Submissions\\SubmissionRepository();
		for ( $i = 1; $i <= 25; $i++ ) {
			$value = new DasForm\\Submissions\\SubmissionValue( 'name', 'Name', 'text', false, "Person <b>$i</b>" );
			$repo->insert( new DasForm\\Submissions\\Submission( 0, ${ form.id }, 'unread', '', gmdate( 'Y-m-d H:i:s' ), array( 'name' => $value ) ) );
		}
		echo '<<<1>>>';
	` );

	await login( page );
	await page.goto(
		'/wp-admin/edit.php?post_type=dasform_form&page=dasform-submissions'
	);
	await page.selectOption( '#dasform-form-filter', { label: title } );
	await page.click( 'input[name="filter_action"]' );
	await expect( page.locator( '.displaying-num' ).first() ).toHaveText(
		'25 items'
	);
	await expect( page.locator( '#the-list tr' ) ).toHaveCount( 20 );

	await page.fill( '#dasform-submission-search-input', 'Person' );
	await page.click( '#search-submit' );
	await page.locator( '.tablenav.top .next-page' ).click();
	await expect( page.locator( '#the-list tr' ) ).toHaveCount( 5 );
	await expect( page ).toHaveURL( /s=Person/ );

	await page.locator( '#the-list input[type=checkbox]' ).first().check();
	await page.selectOption( '#bulk-action-selector-top', 'trash' );
	await page.click( '#doaction' );
	await expect( page.locator( '.displaying-num' ).first() ).toHaveText(
		'24 items'
	);
	await expect( page.locator( '.subsubsub .trash' ) ).toContainText( '(1)' );

	const download = page.waitForEvent( 'download' );
	await page.click( '#dasform_export' );
	expect( ( await download ).suggestedFilename() ).toMatch( /\.csv$/ );

	await page.locator( '#the-list .row-title' ).first().click();
	await expect(
		page.getByRole( 'cell', { name: 'Person <b>25</b>' } )
	).toBeVisible();
	await page.click( 'text=← All submissions' );
	await page.selectOption( '#dasform-form-filter', { label: title } );
	await page.click( 'input[name="filter_action"]' );
	await expect( page.locator( '.subsubsub .unread' ) ).toContainText(
		'(23)'
	);
} );
