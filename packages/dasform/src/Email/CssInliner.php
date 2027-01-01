<?php
/**
 * CSS inliner.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Email;

/**
 * Copies CSS rules into style attributes, because many email clients ignore stylesheets.
 *
 * Supports the selectors `tag`, `.class` and `tag.class`. Everything else, such as media queries, is
 * returned separately for a style element.
 */
final class CssInliner {

	/**
	 * Inlines CSS.
	 *
	 * @param string $html HTML.
	 * @param string $css  CSS.
	 * @return array{html: string, css: string} The HTML, and the rules that could not be inlined.
	 */
	public static function inline( string $html, string $css ): array {
		list( $rules, $rest ) = self::parse( $css );

		$tags = new \WP_HTML_Tag_Processor( $html );

		while ( $tags->next_tag() ) {
			$tag     = strtolower( (string) $tags->get_tag() );
			$classes = $tags->get_attribute( 'class' );
			$classes = is_string( $classes ) ? (array) preg_split( '/\s+/', $classes, -1, PREG_SPLIT_NO_EMPTY ) : array();
			$styles  = '';

			foreach ( $rules as $rule ) {
				if ( ( '' === $rule['tag'] || $rule['tag'] === $tag ) && ( '' === $rule['class'] || in_array( $rule['class'], $classes, true ) ) ) {
					$styles .= $rule['declarations'];
				}
			}

			if ( '' !== $styles ) {
				// The element's own styles come last, so they win.
				$own = $tags->get_attribute( 'style' );
				$tags->set_attribute( 'style', $styles . ( is_string( $own ) ? $own : '' ) );
			}
		}

		return array(
			'html' => $tags->get_updated_html(),
			'css'  => $rest,
		);
	}

	/**
	 * Splits CSS into rules that can be inlined, ordered by specificity, and the rest.
	 *
	 * @param string $css CSS.
	 * @return array{list<array{tag: string, class: string, declarations: string}>, string}
	 */
	private static function parse( string $css ): array {
		$css   = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
		$rest  = '';
		$rules = array();

		// At-rules with a block, such as media queries, hold nested braces.
		$css = (string) preg_replace_callback(
			'/@[^{;]+\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}/',
			static function ( array $matches ) use ( &$rest ): string {
				$rest .= trim( $matches[0] ) . "\n";
				return '';
			},
			$css
		);

		preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $css, $blocks, PREG_SET_ORDER );

		foreach ( $blocks as $block ) {
			$declarations = rtrim( trim( (string) preg_replace( '/\s+/', ' ', $block[2] ) ), ';' );

			foreach ( explode( ',', $block[1] ) as $selector ) {
				$selector = trim( $selector );

				if ( '' === $declarations || 1 !== preg_match( '/^([a-z][a-z0-9]*)?(?:\.([\w-]+))?$/i', $selector, $parts ) || '' === $selector ) {
					$rest .= '' === $declarations ? '' : $selector . '{' . $declarations . "}\n";
					continue;
				}

				$rules[] = array(
					'tag'          => strtolower( $parts[1] ?? '' ),
					'class'        => $parts[2] ?? '',
					'declarations' => $declarations . ';',
				);
			}
		}

		$weight = static fn ( array $rule ): int => ( '' !== $rule['class'] ? 2 : 0 ) + ( '' !== $rule['tag'] ? 1 : 0 );
		usort( $rules, static fn ( array $a, array $b ): int => $weight( $a ) <=> $weight( $b ) );

		return array( $rules, trim( $rest ) );
	}
}
