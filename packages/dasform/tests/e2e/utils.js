const { execFileSync } = require( 'node:child_process' );
const path = require( 'node:path' );

const root = path.resolve( __dirname, '../../../..' );
const config =
	process.env.WP_BASE_URL === 'http://localhost:8891'
		? '.wp-env.min.json'
		: '.wp-env.test.json';

/**
 * Runs PHP on the test site.
 *
 * @param {string} code PHP that echoes JSON.
 * @return {unknown} Decoded output.
 */
function php( code ) {
	const encoded = Buffer.from( code ).toString( 'base64' );
	const output = execFileSync(
		'npx',
		[
			'wp-env',
			`--config=${ config }`,
			'run',
			'cli',
			'wp',
			'eval',
			`eval( base64_decode( '${ encoded }' ) );`,
			'--user=admin',
		],
		{ cwd: root, encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'pipe' ] }
	);
	return JSON.parse( output.match( /<<<(.*)>>>/s )[ 1 ] );
}

/**
 * Creates a post and returns its ID and link.
 *
 * @param {string} type    Post type.
 * @param {string} title   Title.
 * @param {string} content Block markup.
 * @return {{id: number, url: string}} Post.
 */
function createPost( type, title, content ) {
	const data = Buffer.from( JSON.stringify( [ type, title, content ] ) );
	return php( `
		$d = json_decode( base64_decode( '${ data.toString( 'base64' ) }' ) );
		$id = wp_insert_post( wp_slash( array( 'post_type' => $d[0], 'post_title' => $d[1], 'post_content' => $d[2], 'post_status' => 'publish' ) ) );
		echo '<<<' . wp_json_encode( array( 'id' => $id, 'url' => home_url( '/?p=' . $id ) ) ) . '>>>';
	` );
}

/**
 * Logs in as the administrator.
 *
 * @param {import('@playwright/test').Page} page Page.
 */
async function login( page ) {
	await page.goto( '/wp-login.php' );
	await page.fill( '#user_login', 'admin' );
	await page.fill( '#user_pass', 'password' );
	await page.click( '#wp-submit' );
	await page.waitForURL( /wp-admin/ );
}

module.exports = { php, createPost, login };
