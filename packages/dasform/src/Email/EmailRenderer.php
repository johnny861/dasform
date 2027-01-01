<?php
/**
 * Email output.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Email;

use DasForm\PostTypes;

/**
 * Turns email blocks into HTML that email clients can show: tables with inline styles.
 */
final class EmailRenderer {

	/**
	 * Core blocks allowed in emails.
	 */
	private const CORE_BLOCKS = array( 'core/paragraph', 'core/heading', 'core/list', 'core/image' );

	private const TABLE = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">';

	private const DEFAULTS = array(
		'width'           => 600,
		'backgroundColor' => '#f4f4f5',
		'contentColor'    => '#ffffff',
		'textColor'       => '#1e1e1e',
		'linkColor'       => '#1d4ed8',
	);

	private const CSS = <<<'CSS'
		p, li { margin: 0 0 16px; font-size: 16px; line-height: 1.5; }
		li { margin: 0 0 8px; }
		ul, ol { margin: 0 0 16px; padding: 0 0 0 24px; }
		h1, h2, h3, h4 { margin: 0 0 16px; line-height: 1.25; font-weight: 700; }
		h1 { font-size: 28px; }
		h2 { font-size: 24px; }
		h3 { font-size: 20px; }
		h4 { font-size: 16px; }
		img { border: 0; display: block; height: auto; max-width: 100%; }
		figure { margin: 0 0 16px; }
		figcaption { font-size: 14px; line-height: 1.5; }
		.has-text-align-center, .aligncenter { text-align: center; }
		.has-text-align-right, .alignright { text-align: right; }
		.dasform-fields { margin: 0 0 16px; border-collapse: collapse; }
		.dasform-label { width: 35%; padding: 8px 12px 8px 0; border-bottom: 1px solid #d4d4d8; font-size: 14px; line-height: 1.5; }
		.dasform-value { padding: 8px 0; border-bottom: 1px solid #d4d4d8; font-size: 14px; line-height: 1.5; }
		@media (max-width: 600px) {
			.dasform-column { display: block !important; width: 100% !important; padding-left: 0 !important; padding-right: 0 !important; }
		}
		CSS;

	/**
	 * Renders a template, falling back to a message when there is none.
	 *
	 * @param int       $template_id Email template ID, or 0.
	 * @param string    $message     Message, as limited HTML.
	 * @param string    $title       Title of the document.
	 * @param MergeTags $tags        Merge tags.
	 */
	public function render( int $template_id, string $message, string $title, MergeTags $tags ): string {
		$post = $template_id > 0 ? get_post( $template_id ) : null;

		return null !== $post && PostTypes::EMAIL === $post->post_type && 'publish' === $post->post_status
			? $this->render_content( $post->post_content, $title, $tags )
			: $this->document( wpautop( wp_kses_post( $message ) ), array(), $title, $tags );
	}

	/**
	 * Renders the block content of a template.
	 *
	 * @param string    $content Block markup.
	 * @param string    $title   Title of the document.
	 * @param MergeTags $tags    Merge tags.
	 */
	public function render_content( string $content, string $title, MergeTags $tags ): string {
		foreach ( parse_blocks( $content ) as $block ) {
			if ( 'dasform/email' === $block['blockName'] ) {
				return $this->document( $this->blocks( $block['innerBlocks'] ), $block['attrs'], $title, $tags );
			}
		}

		return $this->document( '', array(), $title, $tags );
	}

	/**
	 * Makes a plain text version of an email.
	 *
	 * @param string $html HTML document.
	 */
	public static function plain_text( string $html ): string {
		$text = (string) preg_replace( '#<(head|style)\b.*?</\1>#is', '', $html );
		$text = (string) preg_replace_callback(
			'#<a\b[^>]*href="([^"]*)"[^>]*>(.*?)</a>#is',
			static function ( array $matches ): string {
				$label = trim( wp_strip_all_tags( $matches[2] ) );
				return $label === $matches[1] || str_ends_with( $matches[1], ':' . $label ) ? $label : $label . ' (' . $matches[1] . ')';
			},
			$text
		);
		$text = (string) preg_replace( array( '/\s+/', '#</th>#i', '#<br\s*/?>|</(p|h[1-6]|li|tr|table|figure)>#i' ), array( ' ', ': ', "\n" ), $text );
		// Tags are removed before entities are decoded, so text such as "<b>" typed by a visitor stays.
		$text = html_entity_decode( (string) preg_replace( '/<[^>]*>/', '', $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return trim( (string) preg_replace( array( '/ *\n */', '/\n{3,}/' ), array( "\n", "\n\n" ), $text ) );
	}

	/**
	 * Renders blocks one after another.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 */
	private function blocks( array $blocks ): string {
		return implode( '', array_map( fn ( array $block ): string => $this->block( $block ), $blocks ) );
	}

	/**
	 * Renders one block. Blocks that do not belong in an email give nothing.
	 *
	 * @param array<string, mixed> $block Parsed block.
	 */
	private function block( array $block ): string {
		$attrs = $block['attrs'];
		$inner = $block['innerBlocks'];

		return match ( $block['blockName'] ) {
			'dasform/email-section'    => $this->section( $attrs, $this->blocks( $inner ) ),
			'dasform/email-columns'    => $this->columns( $inner ),
			'dasform/email-button'     => $this->button( $attrs ),
			'dasform/email-divider'    => self::TABLE . '<tr><td style="padding:8px 0 24px"><div style="border-top:1px solid ' . $this->color( $attrs, 'color', '#d4d4d8' ) . ';font-size:0;line-height:0">&nbsp;</div></td></tr></table>',
			'dasform/email-spacer'     => sprintf( '%1$s<tr><td height="%2$d" style="height:%2$dpx;font-size:0;line-height:0">&nbsp;</td></tr></table>', self::TABLE, $this->size( $attrs, 'height', 24, 200 ) ),
			'dasform/email-all-fields' => '{all_fields}',
			default                    => in_array( $block['blockName'], self::CORE_BLOCKS, true ) ? render_block( $block ) : '',
		};
	}

	/**
	 * Renders a section.
	 *
	 * @param array<string, mixed> $attrs   Attributes.
	 * @param string               $content Rendered inner blocks.
	 */
	private function section( array $attrs, string $content ): string {
		$background = $this->color( $attrs, 'backgroundColor', '' );
		$text       = $this->color( $attrs, 'textColor', '' );

		return sprintf(
			'%s<tr><td%s style="padding:%dpx;%s%s">%s</td></tr></table>',
			self::TABLE,
			'' !== $background ? ' bgcolor="' . $background . '"' : '',
			$this->size( $attrs, 'padding', 24, 100 ),
			'' !== $background ? "background-color:$background;" : '',
			'' !== $text ? "color:$text;" : '',
			$content
		);
	}

	/**
	 * Renders columns as table cells.
	 *
	 * @param array<int, array<string, mixed>> $columns Column blocks.
	 */
	private function columns( array $columns ): string {
		$html = '';

		foreach ( $columns as $column ) {
			$html .= sprintf(
				'<td class="dasform-column" width="%1$d%%" valign="top" style="width:%1$d%%;padding:0 8px">%2$s</td>',
				$this->size( $column['attrs'], 'width', intdiv( 100, count( $columns ) ), 100 ),
				$this->blocks( $column['innerBlocks'] )
			);
		}

		return '' === $html ? '' : self::TABLE . '<tr>' . $html . '</tr></table>';
	}

	/**
	 * Renders a button. Its URL is completed and checked when merge tags are replaced.
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private function button( array $attrs ): string {
		$background = $this->color( $attrs, 'backgroundColor', '#1d4ed8' );
		$align      = in_array( $attrs['align'] ?? '', array( 'center', 'right' ), true ) ? $attrs['align'] : 'left';
		$url        = is_string( $attrs['url'] ?? null ) ? trim( $attrs['url'] ) : '';
		$label      = is_string( $attrs['label'] ?? null ) ? wp_strip_all_tags( $attrs['label'] ) : '';

		if ( '' === $url || '' === $label ) {
			return '';
		}

		return sprintf(
			'%1$s<tr><td align="%2$s" style="padding:0 0 16px"><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td bgcolor="%3$s" style="background-color:%3$s;border-radius:4px"><a href="%4$s" style="display:inline-block;padding:12px 24px;color:%5$s;font-size:16px;font-weight:700;text-decoration:none">%6$s</a></td></tr></table></td></tr></table>',
			self::TABLE,
			$align,
			$background,
			// Without a merge tag the URL is final. With one, MergeTags::html() cleans it.
			str_contains( $url, '{' ) ? esc_attr( $url ) : esc_url( $url, array( 'http', 'https', 'mailto', 'tel' ) ),
			$this->color( $attrs, 'textColor', '#ffffff' ),
			esc_html( $label )
		);
	}

	/**
	 * Wraps content in a complete document, replaces merge tags and inlines the CSS.
	 *
	 * @param string               $content Rendered blocks.
	 * @param array<string, mixed> $attrs   Attributes of the email block.
	 * @param string               $title   Title of the document.
	 * @param MergeTags            $tags    Merge tags.
	 */
	private function document( string $content, array $attrs, string $title, MergeTags $tags ): string {
		$width      = $this->size( $attrs, 'width', self::DEFAULTS['width'], 900 );
		$background = $this->color( $attrs, 'backgroundColor', self::DEFAULTS['backgroundColor'] );
		$surface    = $this->color( $attrs, 'contentColor', self::DEFAULTS['contentColor'] );
		$text       = $this->color( $attrs, 'textColor', self::DEFAULTS['textColor'] );
		$link       = $this->color( $attrs, 'linkColor', self::DEFAULTS['linkColor'] );

		/**
		 * Filters the CSS of emails. Rules for `tag`, `.class` and `tag.class` are inlined; others go in a style element.
		 *
		 * @since 0.1.0
		 *
		 * @param string $css CSS.
		 */
		$css     = (string) apply_filters( 'dasform_email_css', "a { color: $link; }\n" . self::CSS . $this->palette() );
		$inlined = CssInliner::inline( $tags->html( $content ), $css );

		return '<!DOCTYPE html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"' . ( is_rtl() ? ' dir="rtl"' : '' ) . '><head><meta charset="utf-8">'
			. '<meta name="viewport" content="width=device-width, initial-scale=1"><title>' . esc_html( $title ) . '</title>'
			. '<style>' . str_replace( '<', '', $inlined['css'] ) . '</style></head>'
			. '<body style="margin:0;padding:0;background-color:' . $background . '">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' . $background . '"><tr><td align="center" style="padding:24px 12px">'
			. sprintf( '<table role="presentation" width="%1$d" cellpadding="0" cellspacing="0" border="0" bgcolor="%2$s" style="width:100%%;max-width:%1$dpx;background-color:%2$s">', $width, $surface )
			. '<tr><td align="left" style="padding:32px 24px 16px;color:' . $text . ';font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.5">'
			. $inlined['html']
			. '</td></tr></table></td></tr></table></body></html>';
	}

	/**
	 * Returns rules for the theme's color classes, which core blocks use.
	 */
	private function palette(): string {
		$css = '';

		foreach ( (array) wp_get_global_settings( array( 'color', 'palette' ) ) as $colors ) {
			foreach ( (array) $colors as $color ) {
				$hex = is_array( $color ) ? (string) sanitize_hex_color( (string) ( $color['color'] ?? '' ) ) : '';

				if ( '' !== $hex ) {
					$slug = _wp_to_kebab_case( (string) $color['slug'] );
					$css .= ".has-$slug-color { color: $hex; } .has-$slug-background-color { background-color: $hex; }\n";
				}
			}
		}

		return $css;
	}

	/**
	 * Reads a color attribute.
	 *
	 * @param array<string, mixed> $attrs    Attributes.
	 * @param string               $key      Attribute name.
	 * @param string               $fallback Color used when the attribute is missing or not a hex color.
	 */
	private function color( array $attrs, string $key, string $fallback ): string {
		$color = sanitize_hex_color( is_string( $attrs[ $key ] ?? null ) ? $attrs[ $key ] : '' );

		return is_string( $color ) && '' !== $color ? $color : $fallback;
	}

	/**
	 * Reads a size attribute.
	 *
	 * @param array<string, mixed> $attrs    Attributes.
	 * @param string               $key      Attribute name.
	 * @param int                  $fallback Size used when the attribute is missing or 0.
	 * @param int                  $max      Largest size.
	 */
	private function size( array $attrs, string $key, int $fallback, int $max ): int {
		$size = isset( $attrs[ $key ] ) && is_numeric( $attrs[ $key ] ) ? (int) $attrs[ $key ] : 0;

		return 0 < $size ? min( $size, $max ) : $fallback;
	}
}
