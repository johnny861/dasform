<?php
/**
 * Plugin header tests.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Keeps each plugin's header, version constant and package.json in step.
 */
final class PluginHeadersTest extends TestCase {

	/**
	 * Lists every plugin in the monorepo.
	 *
	 * @return array<string, array{string, class-string, bool}>
	 */
	public static function plugins(): array {
		return array(
			'core'      => array( 'dasform', \DasForm\Plugin::class, false ),
			'mailchimp' => array( 'dasform-mailchimp', \DasFormMailchimp\Plugin::class, true ),
			'hubspot'   => array( 'dasform-hubspot', \DasFormHubSpot\Plugin::class, true ),
		);
	}

	/**
	 * Checks the headers WordPress reads against the code.
	 *
	 * @param string       $slug         Plugin slug.
	 * @param class-string $plugin_class Plugin class.
	 * @param bool         $is_companion Whether the plugin depends on DasForm.
	 */
	#[DataProvider( 'plugins' )]
	public function test_headers_match_code( string $slug, string $plugin_class, bool $is_companion ): void {
		$dir     = dirname( __DIR__, 3 ) . '/' . $slug;
		$source  = (string) file_get_contents( "$dir/$slug.php" );
		$package = json_decode( (string) file_get_contents( "$dir/package.json" ), true, 512, JSON_THROW_ON_ERROR );
		$version = constant( $plugin_class . '::VERSION' );

		self::assertSame( $version, $this->header( $source, 'Version' ) );
		self::assertSame( $version, $package['version'] );
		self::assertSame( $slug, $this->header( $source, 'Text Domain' ) );
		self::assertSame( '8.2', $this->header( $source, 'Requires PHP' ) );
		self::assertSame( '6.7', $this->header( $source, 'Requires at least' ) );
		self::assertSame( $is_companion ? 'dasform' : null, $this->header( $source, 'Requires Plugins' ) );
	}

	/**
	 * Reads one plugin header.
	 *
	 * @param string $source Plugin file contents.
	 * @param string $name   Header name.
	 */
	private function header( string $source, string $name ): ?string {
		$found = preg_match( '/^ \* ' . preg_quote( $name, '/' ) . ':\s*(.+)$/m', $source, $matches );

		return 1 === $found ? trim( $matches[1] ) : null;
	}
}
