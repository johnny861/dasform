const { test, expect } = require( '@playwright/test' );
const { createPost, php } = require( './utils' );

const field = ( type, name, attributes = {} ) =>
	`<!-- wp:dasform/field-${ type } ${ JSON.stringify( {
		name,
		label: name[ 0 ].toUpperCase() + name.slice( 1 ),
		...attributes,
	} ) } /-->`;

const rule = ( name, operator, value ) => ( {
	action: 'show',
	match: 'all',
	rules: [ { field: name, operator, value } ],
} );

function createForm( inner, settings = {} ) {
	const form = createPost(
		'dasform_form',
		'E2E form',
		`<!-- wp:dasform/form ${ JSON.stringify(
			settings
		) } -->${ inner }<!-- /wp:dasform/form -->`
	);
	const page = createPost(
		'page',
		'E2E page',
		`<!-- wp:dasform/form-embed {"formId":${ form.id }} /-->`
	);
	return { id: form.id, url: page.url };
}

const stored = ( id ) =>
	php( `
		$repo = new DasForm\\Submissions\\SubmissionRepository();
		$all = array_map(
			fn( $s ) => array_map( fn( $v ) => $v->value, $s->values ),
			$repo->query( new DasForm\\Submissions\\SubmissionQuery( form_id: ${ id } ) )
		);
		echo '<<<' . wp_json_encode( $all ) . '>>>';
	` );

// Until the script is ready, the form behaves as plain HTML.
const open = async ( page, url ) => {
	await page.goto( url );
	await page.waitForFunction(
		() => document.querySelector( 'form.dasform-form' ).noValidate
	);
};

// The time trap refuses forms sent within two seconds.
const wait = () => new Promise( ( resolve ) => setTimeout( resolve, 3000 ) );

const TOPICS = {
	options: [
		{ label: 'Sales', value: 'sales' },
		{ label: 'Other', value: 'other' },
	],
};

// Fails a test on any script error.
test.beforeEach( ( { page } ) => {
	page.on( 'pageerror', ( error ) => {
		throw error;
	} );
} );

test( 'validates live and submits', async ( { page } ) => {
	const form = createForm(
		field( 'text', 'name', { required: true } ) +
			field( 'email', 'email', {
				required: true,
				help: 'We reply here',
			} ) +
			field( 'checkbox', 'topics', { required: true, ...TOPICS } ) +
			field( 'address', 'home' )
	);
	await open( page, form.url );
	const send = page.getByRole( 'button', { name: 'Send' } );

	await send.click();
	await expect( page.locator( '.dasform-error:visible' ) ).toHaveCount( 3 );
	await expect( page.locator( '.dasform-message' ) ).toBeVisible();
	const name = page.getByRole( 'textbox', { name: 'Name' } );
	await expect( name ).toBeFocused();
	await expect( name ).toHaveAttribute( 'aria-invalid', 'true' );

	await name.fill( 'Ada' );
	await expect( name ).toHaveAttribute( 'aria-invalid', 'false' );
	await expect( name ).toHaveValue( 'Ada' );

	const email = page.getByRole( 'textbox', { name: 'Email' } );
	await expect( email ).toHaveAccessibleDescription( /We reply here/ );
	await email.fill( 'nope' );
	await page.getByLabel( 'Sales' ).check();
	await page.getByLabel( 'City' ).fill( 'Rome' );
	await expect( page.locator( '.dasform-error:visible' ) ).toHaveCount( 1 );

	// The browser accepts this address and the server does not.
	await email.fill( 'ada@example' );
	await wait();
	await send.click();
	await expect( page.locator( '.dasform-error:visible' ) ).toContainText(
		'name@example.com'
	);
	await expect( email ).toBeFocused();

	await email.fill( 'ada@example.com' );
	await send.click();
	const confirmation = page.locator( '.dasform-confirmation' );
	await expect( confirmation ).toContainText( 'Thank you' );
	await expect( confirmation ).toBeFocused();
	await expect( page.locator( 'form.dasform-form' ) ).toBeHidden();

	const [ values ] = stored( form.id );
	expect( values ).toMatchObject( {
		name: 'Ada',
		email: 'ada@example.com',
		topics: [ 'sales' ],
		home: { city: 'Rome' },
	} );
} );

const steps =
	`<!-- wp:dasform/step {"title":"Order"} -->${
		field( 'select', 'topic', { required: true, ...TOPICS } ) +
		field( 'number', 'quantity', {
			required: true,
			conditions: rule( 'topic', 'is', 'sales' ),
		} ) +
		field( 'calculation', 'total', { formula: '{quantity} * 19.99' } )
	}<!-- /wp:dasform/step -->` +
	`<!-- wp:dasform/step ${ JSON.stringify( {
		title: 'Large order',
		conditions: rule( 'total', 'gt', '100' ),
	} ) } -->${ field( 'text', 'company', {
		required: true,
	} ) }<!-- /wp:dasform/step -->` +
	`<!-- wp:dasform/step {"title":"Contact"} -->${ field( 'text', 'name', {
		required: true,
	} ) }<!-- /wp:dasform/step -->`;

test( 'steps, conditions and calculations work together', async ( {
	page,
} ) => {
	const form = createForm( steps );
	await open( page, form.url );
	const next = page.getByRole( 'button', { name: 'Next' } );
	const back = page.getByRole( 'button', { name: 'Back' } );
	const send = page.getByRole( 'button', { name: 'Send' } );
	const quantity = page.getByLabel( 'Quantity' );

	await expect( page.locator( '.dasform-progress' ) ).toHaveText(
		'Step 1 of 2'
	);
	await expect( quantity ).toBeHidden();
	await expect( back ).toBeHidden();
	await expect( send ).toBeHidden();

	await next.click();
	await expect( page.locator( '.dasform-error:visible' ) ).toHaveCount( 1 );

	await page.getByLabel( 'Topic' ).selectOption( 'sales' );
	await quantity.fill( '3' );
	await expect( page.locator( 'output' ) ).toHaveText( '59.97' );
	await quantity.fill( '10' );
	await expect( page.locator( 'output' ) ).toHaveText( '199.90' );
	await expect( page.locator( '.dasform-progress' ) ).toHaveText(
		'Step 1 of 3'
	);

	// Enter moves on instead of sending.
	await quantity.press( 'Enter' );
	await expect( page.getByLabel( 'Company' ) ).toBeVisible();
	await back.click();
	await quantity.fill( '2' );
	await next.click();

	await expect( page.getByLabel( 'Company' ) ).toBeHidden();
	await expect( next ).toBeHidden();
	await page.getByLabel( 'Name' ).fill( 'Ada' );
	await wait();
	await send.click();
	await expect( page.locator( '.dasform-confirmation' ) ).toBeVisible();

	expect( stored( form.id ) ).toEqual( [
		{ topic: 'sales', quantity: '2', total: '39.98', name: 'Ada' },
	] );
} );

test( 'redirects after sending', async ( { page } ) => {
	const form = createForm( field( 'text', 'name' ), {
		confirmation: { type: 'redirect', url: 'http://localhost:1/thanks' },
	} );
	await page.route( 'http://localhost:1/thanks', ( route ) =>
		route.fulfill( { body: 'Redirected' } )
	);
	await open( page, form.url );
	await wait();
	await page.getByRole( 'button', { name: 'Send' } ).click();
	await expect( page.locator( 'body' ) ).toHaveText( 'Redirected' );
} );

test( 'bots that fill the honeypot are filed as spam', async ( { page } ) => {
	const form = createForm( field( 'text', 'name' ) );
	await open( page, form.url );
	await page.evaluate( () => {
		document.querySelector( '[name=dasform_website]' ).value = 'x';
	} );
	await page.getByRole( 'button', { name: 'Send' } ).click();
	await expect( page.locator( '.dasform-confirmation' ) ).toBeVisible();
	expect( stored( form.id ) ).toEqual( [] );
} );

test.describe( 'without JavaScript', () => {
	test.use( { javaScriptEnabled: false } );

	test( 'every field is reachable and the form submits', async ( {
		page,
	} ) => {
		const form = createForm( steps );
		await page.goto( form.url );
		await expect(
			page.getByRole( 'button', { name: 'Next' } )
		).toBeHidden();

		// Nothing is hidden, because only the server can apply the conditions.
		await page.getByLabel( 'Topic' ).selectOption( 'sales' );
		await page.getByLabel( 'Quantity' ).fill( '10' );
		await page.getByLabel( 'Name' ).fill( 'Ada <b>' );
		await wait();
		await page.getByRole( 'button', { name: 'Send' } ).click();

		await expect( page.locator( '.dasform-message' ) ).toBeVisible();
		await expect( page.locator( '.dasform-error:visible' ) ).toHaveText(
			'Company is required.'
		);
		await expect( page.getByLabel( 'Topic' ) ).toHaveValue( 'sales' );
		await page.getByLabel( 'Company' ).fill( 'Engines Ltd' );
		await wait();
		await page.getByRole( 'button', { name: 'Send' } ).click();

		await expect( page.locator( '.dasform-confirmation' ) ).toContainText(
			'Thank you'
		);
		await expect( page ).toHaveURL( /dasform_sent=\d+#dasform-\d+/ );
		expect( stored( form.id ) ).toHaveLength( 1 );
	} );
} );
