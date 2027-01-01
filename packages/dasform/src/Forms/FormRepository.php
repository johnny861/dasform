<?php
/**
 * Form loading.
 *
 * @package DasForm
 */

declare( strict_types=1 );

namespace DasForm\Forms;

use DasForm\Fields\Field;
use DasForm\Fields\FieldTypes;
use DasForm\PostTypes;
use WP_Post;

/**
 * Builds forms from their saved blocks.
 */
final class FormRepository {

	public const FORM_BLOCK   = 'dasform/form';
	public const STEP_BLOCK   = 'dasform/step';
	public const FIELD_PREFIX = 'dasform/field-';

	/**
	 * Loads a form in any status.
	 *
	 * @param int $id Post ID.
	 */
	public function find( int $id ): ?Form {
		$post = get_post( $id );

		return $post instanceof WP_Post && PostTypes::FORM === $post->post_type ? $this->from_post( $post ) : null;
	}

	/**
	 * Loads a form that visitors may use.
	 *
	 * @param int $id Post ID.
	 */
	public function find_published( int $id ): ?Form {
		return 'publish' === get_post_status( $id ) ? $this->find( $id ) : null;
	}

	/**
	 * Lists every form that is not in the trash.
	 *
	 * @return list<WP_Post>
	 */
	public function all(): array {
		return array_values(
			get_posts(
				array(
					'post_type'   => PostTypes::FORM,
					'post_status' => array( 'publish', 'draft', 'private', 'pending', 'future' ),
					'numberposts' => -1,
					'orderby'     => 'title',
					'order'       => 'ASC',
				)
			)
		);
	}

	/**
	 * Builds a form from a post.
	 *
	 * @param WP_Post $post Post.
	 */
	public function from_post( WP_Post $post ): ?Form {
		foreach ( parse_blocks( $post->post_content ) as $block ) {
			if ( self::FORM_BLOCK === $block['blockName'] ) {
				$fields = array();
				$steps  = array();
				$block  = $this->collect( $block, $fields, $steps, null );

				return new Form( $post->ID, $post->post_title, $fields, $steps, $block );
			}
		}

		return null;
	}

	/**
	 * Walks the block tree, collecting fields and steps and giving every field a unique name.
	 *
	 * @param array<string, mixed>                                 $block  Parsed block.
	 * @param array<string, Field>                                 $fields Fields found so far.
	 * @param list<array{title: string, conditions: array<mixed>}> $steps Steps found so far.
	 * @param int|null                                             $step   Index of the current step.
	 * @return array<string, mixed> The block with unique field names.
	 */
	private function collect( array $block, array &$fields, array &$steps, ?int $step ): array {
		$name  = (string) ( $block['blockName'] ?? '' );
		$attrs = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array();

		if ( self::STEP_BLOCK === $name ) {
			$step    = count( $steps );
			$steps[] = array(
				'title'      => wp_strip_all_tags( is_string( $attrs['title'] ?? null ) ? $attrs['title'] : '' ),
				'conditions' => is_array( $attrs['conditions'] ?? null ) ? $attrs['conditions'] : array(),
			);

			$attrs['index'] = $step;
		}

		if ( str_starts_with( $name, self::FIELD_PREFIX ) ) {
			$type = substr( $name, strlen( self::FIELD_PREFIX ) );

			if ( FieldTypes::has( $type ) ) {
				$attrs['name']            = $this->unique_name( $attrs, $type, $fields );
				$fields[ $attrs['name'] ] = Field::from_attributes( $type, $attrs, $step );
			}
		}

		$inner = array();
		foreach ( is_array( $block['innerBlocks'] ?? null ) ? $block['innerBlocks'] : array() as $child ) {
			$inner[] = $this->collect( $child, $fields, $steps, $step );
		}

		$block['attrs']       = $attrs;
		$block['innerBlocks'] = $inner;

		return $block;
	}

	/**
	 * Returns a valid name no earlier field uses.
	 *
	 * @param array<string, mixed> $attrs  Field attributes.
	 * @param string               $type   Field type ID.
	 * @param array<string, Field> $fields Fields found so far.
	 */
	private function unique_name( array $attrs, string $type, array $fields ): string {
		$name = is_string( $attrs['name'] ?? null ) ? $attrs['name'] : '';
		$name = '' !== $name ? $name : wp_strip_all_tags( is_string( $attrs['label'] ?? null ) ? $attrs['label'] : '' );
		$name = trim( (string) preg_replace( '/[^a-z0-9_]+/', '_', strtolower( remove_accents( $name ) ) ), '_' );
		$name = 1 === preg_match( '/^[a-z]/', $name ) ? $name : trim( $type . '_' . $name, '_' );
		$name = substr( $name, 0, 60 );

		$unique = $name;
		for ( $suffix = 2; isset( $fields[ $unique ] ); $suffix++ ) {
			$unique = $name . '_' . $suffix;
		}

		return $unique;
	}
}
