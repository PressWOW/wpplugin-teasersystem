<?php
/**
 * WordPress Abilities API registrar for Teaser System.
 *
 * @package PressWOW\TeaserSystem\Abilities
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Abilities;

use PressWOW\TeaserSystem\Services\Post_Type_Service;
use PressWOW\TeaserSystem\Services\Template_Service;

final class Abilities_Registrar {

	public const CATEGORY_SLUG = 'presswow-teasersystem';

	public function __construct(
		private readonly Template_Service $template_service,
		private readonly Post_Type_Service $post_type_service
	) {}

	public function register_category(): void {
		wp_register_ability_category(
			self::CATEGORY_SLUG,
			array(
				'label'       => __( 'PressWOW Teaser System', 'presswow-teasersystem' ),
				'description' => __( 'Read-only abilities for listing teaser templates and resolving template assignments.', 'presswow-teasersystem' ),
			)
		);
	}

	public function register_abilities(): void {
		$prop = static function ( string $type, ?string $desc = null, ?int $min = null, ?int $default_val = null ): array {
			$schema = array( 'type' => $type );
			if ( null !== $desc ) {
				$schema['description'] = $desc;
			}
			if ( null !== $min ) {
				$schema['minimum'] = $min;
			}
			if ( null !== $default_val ) {
				$schema['default'] = $default_val;
			}
			return $schema;
		};
		$list = static fn( array $items ): array => array(
			'type'  => 'array',
			'items' => $items,
		);
		$obj  = static function ( array $props, array $req = array(), bool $with_default = false ): array {
			$schema = array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => $props,
			);
			if ( array() !== $req ) {
				$schema['required'] = $req;
			}
			if ( $with_default ) {
				$schema['default'] = array();
			}
			return $schema;
		};
		$base = array(
			'category'              => self::CATEGORY_SLUG,
			'required_capabilities' => array( 'edit_posts' ),
			'meta'                  => array(
				'annotations'  => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
				'public'       => true,
				'show_in_rest' => true,
			),
		);

		$tpl_item = $obj(
			array(
				'id'                  => $prop( 'integer' ),
				'title'               => $prop( 'string' ),
				'assigned_post_types' => $list( $prop( 'string' ) ),
				'default_post_types'  => $list( $prop( 'string' ) ),
				'whole_clickable'     => $prop( 'boolean' ),
				'translation_ids'     => $list( $prop( 'integer' ) ),
			),
			array( 'id', 'title', 'assigned_post_types', 'default_post_types', 'whole_clickable', 'translation_ids' )
		);

		$abilities = array(
			array(
				'presswow-teasersystem/list-templates',
				__( 'List teaser templates', 'presswow-teasersystem' ),
				__( 'Return usable teaser templates, optionally filtered to a public post type.', 'presswow-teasersystem' ),
				'can_list_templates',
				'execute_list_templates',
				$obj(
					array(
						'post_type'       => $prop( 'string', __( 'Optional public post type slug used to filter assigned templates.', 'presswow-teasersystem' ) ),
						'context_post_id' => $prop( 'integer', __( 'Optional readable context post ID used when filtering by post_type.', 'presswow-teasersystem' ), 0 ),
					),
					array(),
					true
				),
				$obj( array( 'templates' => $list( $tpl_item ) ), array( 'templates' ) ),
			),
			array(
				'presswow-teasersystem/resolve-template',
				__( 'Resolve teaser template', 'presswow-teasersystem' ),
				__( 'Resolve the effective teaser template ID for a target post.', 'presswow-teasersystem' ),
				'can_resolve_template',
				'execute_resolve_template',
				$obj(
					array(
						'post_id'              => $prop( 'integer', __( 'Target post ID to resolve a template for.', 'presswow-teasersystem' ), 1 ),
						'explicit_template_id' => $prop( 'integer', __( 'Optional explicit teaser template ID.', 'presswow-teasersystem' ), 0, 0 ),
					),
					array( 'post_id' )
				),
				$obj(
					array(
						'post_id'     => $prop( 'integer' ),
						'template_id' => $prop( 'integer' ),
						'resolved'    => $prop( 'boolean' ),
					),
					array( 'post_id', 'template_id', 'resolved' )
				),
			),
		);

		foreach ( $abilities as list( $name, $label, $desc, $perm, $exec, $input, $output ) ) {
			wp_register_ability(
				$name,
				$base + array(
					'label'               => $label,
					'description'         => $desc,
					'permission_callback' => array( $this, $perm ),
					'execute_callback'    => array( $this, $exec ),
					'input_schema'        => $input,
					'output_schema'       => $output,
				)
			);
		}
	}

	public function can_list_templates( mixed $input ): bool {
		return $this->can_read_post_input( $input, 'context_post_id', true );
	}

	/** @return array<string, mixed>|\WP_Error */
	public function execute_list_templates( mixed $input ): array|\WP_Error {
		$args       = is_array( $input ) ? $input : array();
		$post_type  = is_scalar( $args['post_type'] ?? null ) ? sanitize_key( (string) $args['post_type'] ) : '';
		$context_id = self::absint_field( $args, 'context_post_id' );

		if ( $context_id > 0 && ! get_post( $context_id ) instanceof \WP_Post ) {
			return new \WP_Error( 'presswow_teasersystem_post_not_found', __( 'Context post was not found.', 'presswow-teasersystem' ), array( 'status' => 404 ) );
		}
		if ( '' !== $post_type && ! $this->post_type_service->is_public_post_type( $post_type ) ) {
			return new \WP_Error( 'presswow_teasersystem_invalid_post_type', __( 'Post type is not eligible for teaser templates.', 'presswow-teasersystem' ), array( 'status' => 400 ) );
		}

		$raw = '' !== $post_type ? $this->template_service->get_templates_for_post_type( $post_type, $context_id ) : $this->template_service->get_all_template_data();

		return array(
			'templates' => array_values(
				array_map(
					static fn( array $item ): array => array(
						'id'                  => (int) $item['id'],
						'title'               => (string) $item['title'],
						'assigned_post_types' => array_values( array_map( 'strval', $item['assignedPostTypes'] ) ),
						'default_post_types'  => array_values( array_map( 'strval', $item['defaultPostTypes'] ) ),
						'whole_clickable'     => (bool) $item['wholeClickable'],
						'translation_ids'     => array_values( array_map( 'intval', $item['translationIds'] ) ),
					),
					$raw
				)
			),
		);
	}

	public function can_resolve_template( mixed $input ): bool {
		return $this->can_read_post_input( $input, 'post_id', false );
	}

	/** @return array<string, mixed>|\WP_Error */
	public function execute_resolve_template( mixed $input ): array|\WP_Error {
		$args        = is_array( $input ) ? $input : array();
		$post_id     = self::absint_field( $args, 'post_id' );
		$explicit_id = self::absint_field( $args, 'explicit_template_id' );
		$post        = get_post( $post_id );

		if ( ! $post instanceof \WP_Post ) {
			return new \WP_Error( 'presswow_teasersystem_post_not_found', __( 'Target post was not found.', 'presswow-teasersystem' ), array( 'status' => 404 ) );
		}
		if ( ! $this->post_type_service->is_public_post_type( $post->post_type ) ) {
			return new \WP_Error( 'presswow_teasersystem_invalid_post_type', __( 'Target post type is not eligible for teaser templates.', 'presswow-teasersystem' ), array( 'status' => 400 ) );
		}

		$template_id = $this->template_service->resolve_template_id( $post_id, $explicit_id );
		return array(
			'post_id'     => $post_id,
			'template_id' => $template_id,
			'resolved'    => $template_id > 0,
		);
	}

	private function can_read_post_input( mixed $input, string $key, bool $allow_missing_id ): bool {
		$post_id = is_array( $input ) ? self::absint_field( $input, $key ) : 0;
		return $post_id <= 0 ? $allow_missing_id : ( ! get_post( $post_id ) instanceof \WP_Post || current_user_can( 'read_post', $post_id ) );
	}

	/** @param array<mixed> $args */
	private static function absint_field( array $args, string $key ): int {
		$raw = $args[ $key ] ?? 0;
		return is_numeric( $raw ) ? absint( $raw ) : 0;
	}
}
