<?php
/**
 * Blocks.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm;

use DasForm\Forms\FormRepository;
use DasForm\Frontend\FormRenderer;
use WP_Block_Editor_Context;

/**
 * Registers the blocks and their assets.
 */
final class Blocks {

	/**
	 * Creates the service.
	 *
	 * @param FormRenderer $renderer Form renderer.
	 */
	public function __construct( private readonly FormRenderer $renderer ) {}

	/**
	 * Registers everything. Hooked to `init`.
	 */
	public function register(): void {
		$url   = untrailingslashit( plugins_url( '', dirname( __DIR__ ) . '/dasform.php' ) );
		$asset = $this->asset( 'editor' );
		$view  = $this->asset( 'view' );

		wp_register_style( FormRenderer::STYLE, "$url/assets/form.css", array(), Plugin::VERSION );
		wp_register_style( 'dasform-editor', "$url/assets/editor.css", array( 'wp-components' ), Plugin::VERSION );
		wp_register_script( 'dasform-editor', "$url/build/editor.js", $asset['dependencies'], $asset['version'], array( 'in_footer' => true ) );
		wp_set_script_translations( 'dasform-editor', 'dasform' );
		wp_register_script_module( FormRenderer::MODULE, "$url/build/view.js", $view['dependencies'], $view['version'] );

		foreach ( (array) glob( dirname( __DIR__ ) . '/blocks/*/block.json' ) as $path ) {
			$name = basename( dirname( (string) $path ) );
			register_block_type(
				(string) $path,
				array(
					'render_callback'      => $this->callback( $name ),
					'editor_style_handles' => array( 'dasform-editor' ),
				)
			);
		}

		// The value is a merge tag, which is replaced when the email is sent.
		register_block_bindings_source(
			'dasform/merge-tag',
			array(
				'label'              => __( 'DasForm merge tag', 'dasform' ),
				'get_value_callback' => static fn ( array $args ): ?string => 1 === preg_match( '/^[a-z0-9_:]+$/', (string) ( $args['tag'] ?? '' ) ) ? '{' . $args['tag'] . '}' : null,
			)
		);

		add_filter( 'block_categories_all', array( $this, 'add_category' ), 10, 2 );
	}

	/**
	 * Adds the DasForm block category to the form and email editors.
	 *
	 * @param array<int, array<string, mixed>> $categories Categories.
	 * @param WP_Block_Editor_Context          $context    Editor context.
	 * @return array<int, array<string, mixed>>
	 */
	public function add_category( array $categories, WP_Block_Editor_Context $context ): array {
		if ( in_array( $context->post->post_type ?? '', array( PostTypes::FORM, PostTypes::EMAIL ), true ) ) {
			array_unshift(
				$categories,
				array(
					'slug'  => 'dasform',
					'title' => __( 'DasForm', 'dasform' ),
				)
			);
		}

		return $categories;
	}

	/**
	 * Returns the render callback of a block.
	 *
	 * @param string $name Block name without the namespace.
	 */
	private function callback( string $name ): callable {
		$prefix = substr( FormRepository::FIELD_PREFIX, strlen( 'dasform/' ) );

		return match ( true ) {
			str_starts_with( $name, $prefix ) => fn ( array $attributes ): string => $this->renderer->render_field( $attributes ),
			'step' === $name                  => fn ( array $attributes, string $content ): string => $this->renderer->render_step( $attributes, $content ),
			'form-embed' === $name            => $this->embed( ... ),
			// The form and email blocks give nothing on their own. FormRenderer and EmailRenderer print them.
			default                           => static fn (): string => '',
		};
	}

	/**
	 * Renders the embed block.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	private function embed( array $attributes ): string {
		$html = $this->renderer->render( (int) ( $attributes['formId'] ?? 0 ) );

		return '' === $html ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}

	/**
	 * Reads the dependencies of a built script.
	 *
	 * @param string $name Script name.
	 * @return array{dependencies: list<non-empty-string>, version: string}
	 */
	private function asset( string $name ): array {
		$path  = dirname( __DIR__ ) . "/build/$name.asset.php";
		$asset = is_readable( $path ) ? require $path : array();

		return array(
			'dependencies' => $asset['dependencies'] ?? array(),
			'version'      => $asset['version'] ?? Plugin::VERSION,
		);
	}
}
