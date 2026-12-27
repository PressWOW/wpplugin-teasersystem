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

/**
 * Registers read-only WordPress abilities for querying teaser templates.
 */
final class Abilities_Registrar {

	public const CATEGORY_SLUG = 'presswow-teasersystem';

	/**
	 * Constructor.
	 *
	 * @param Template_Service  $template_service  Template lookup and resolution service.
	 * @param Post_Type_Service $post_type_service Public post-type service.
	 */
	public function __construct(
		private Template_Service $template_service,
		private Post_Type_Service $post_type_service
	) {}

	/**
	 * Register the Teaser System ability category.
	 *
	 * @return void
	 */
	public function register_category(): void {
		wp_register_ability_category(
			self::CATEGORY_SLUG,
			array(
				'label'       => __( 'PressWOW Teaser System', 'presswow-teasersystem' ),
				'description' => __( 'Read-only abilities for listing teaser templates and resolving template assignments.', 'presswow-teasersystem' ),
			)
		);
	}

	/**
	 * Register Teaser System read-only abilities.
	 *
	 * @return void
	 */
	public function register_abilities(): void {
		wp_register_ability(
			'presswow-teasersystem/list-templates',
			array(
				'label'                 => __( 'List teaser templates', 'presswow-teasersystem' ),
				'description'           => __( 'Return usable teaser templates, optionally filtered to a public post type.', 'presswow-teasersystem' ),
				'category'              => self::CATEGORY_SLUG,
				'required_capabilities' => array( 'edit_posts' ),
				'permission_callback'   => array( $this, 'can_list_templates' ),
				'execute_callback'      => array( $this, 'execute_list_templates' ),
				'input_schema'          => array(
					'type'                 => 'object',
					'default'              => array(),
					'additionalProperties' => false,
					'properties'           => array(
						'post_type'       => array(
							'type'        => 'string',
							'description' => __( 'Optional public post type slug used to filter assigned templates.', 'presswow-teasersystem' ),
						),
						'context_post_id' => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'description' => __( 'Optional readable context post ID used when filtering by post_type.', 'presswow-teasersystem' ),
						),
					),
				),
				'output_schema'         => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'templates' ),
					'properties'           => array(
						'templates' => array(
							'type'  => 'array',
							'items' => array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'required'             => array( 'id', 'title', 'assigned_post_types', 'default_post_types', 'whole_clickable', 'translation_ids' ),
								'properties'           => array(
									'id'                  => array( 'type' => 'integer' ),
									'title'               => array( 'type' => 'string' ),
									'assigned_post_types' => array(
										'type'  => 'array',
										'items' => array( 'type' => 'string' ),
									),
									'default_post_types'  => array(
										'type'  => 'array',
										'items' => array( 'type' => 'string' ),
									),
									'whole_clickable'     => array( 'type' => 'boolean' ),
									'translation_ids'     => array(
										'type'  => 'array',
										'items' => array( 'type' => 'integer' ),
									),
								),
							),
						),
					),
				),
				'meta'                  => array(
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'       => true,
					'show_in_rest' => true,
				),
			)
		);

		wp_register_ability(
			'presswow-teasersystem/resolve-template',
			array(
				'label'                 => __( 'Resolve teaser template', 'presswow-teasersystem' ),
				'description'           => __( 'Resolve the effective teaser template ID for a target post.', 'presswow-teasersystem' ),
				'category'              => self::CATEGORY_SLUG,
				'required_capabilities' => array( 'edit_posts' ),
				'permission_callback'   => array( $this, 'can_resolve_template' ),
				'execute_callback'      => array( $this, 'execute_resolve_template' ),
				'input_schema'          => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'post_id' ),
					'properties'           => array(
						'post_id'              => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => __( 'Target post ID to resolve a template for.', 'presswow-teasersystem' ),
						),
						'explicit_template_id' => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'default'     => 0,
							'description' => __( 'Optional explicit teaser template ID.', 'presswow-teasersystem' ),
						),
					),
				),
				'output_schema'         => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'post_id', 'template_id', 'resolved' ),
					'properties'           => array(
						'post_id'     => array( 'type' => 'integer' ),
						'template_id' => array( 'type' => 'integer' ),
						'resolved'    => array( 'type' => 'boolean' ),
					),
				),
				'meta'                  => array(
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'       => true,
					'show_in_rest' => true,
				),
			)
		);
	}

	/**
	 * Check read access when a context post ID is provided for listing templates.
	 *
	 * @param mixed $input Validated ability input.
	 * @return bool
	 */
	public function can_list_templates( mixed $input ): bool {
		$raw_context     = is_array( $input ) ? ( $input['context_post_id'] ?? 0 ) : 0;
		$context_post_id = is_numeric( $raw_context ) ? absint( $raw_context ) : 0;
		if ( $context_post_id <= 0 ) {
			return true;
		}

		$post = get_post( $context_post_id );
		if ( ! $post instanceof \WP_Post ) {
			return true;
		}

		return current_user_can( 'read_post', $context_post_id );
	}

	/**
	 * Execute the list-templates ability.
	 *
	 * @param mixed $input Validated ability input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function execute_list_templates( mixed $input ): array|\WP_Error {
		$args            = is_array( $input ) ? $input : array();
		$raw_post_type   = $args['post_type'] ?? '';
		$post_type       = is_scalar( $raw_post_type ) ? sanitize_key( (string) $raw_post_type ) : '';
		$raw_context     = $args['context_post_id'] ?? 0;
		$context_post_id = is_numeric( $raw_context ) ? absint( $raw_context ) : 0;

		if ( $context_post_id > 0 && ! get_post( $context_post_id ) instanceof \WP_Post ) {
			return new \WP_Error(
				'presswow_teasersystem_post_not_found',
				__( 'Context post was not found.', 'presswow-teasersystem' ),
				array( 'status' => 404 )
			);
		}

		if ( '' !== $post_type ) {
			if ( ! $this->post_type_service->is_public_post_type( $post_type ) ) {
				return new \WP_Error(
					'presswow_teasersystem_invalid_post_type',
					__( 'Post type is not eligible for teaser templates.', 'presswow-teasersystem' ),
					array( 'status' => 400 )
				);
			}

			$raw_templates = $this->template_service->get_templates_for_post_type( $post_type, $context_post_id );
		} else {
			$raw_templates = $this->template_service->get_all_template_data();
		}

		$templates = array_map(
			static fn( array $item ): array => array(
				'id'                  => (int) $item['id'],
				'title'               => (string) $item['title'],
				'assigned_post_types' => array_values( array_map( 'strval', $item['assignedPostTypes'] ) ),
				'default_post_types'  => array_values( array_map( 'strval', $item['defaultPostTypes'] ) ),
				'whole_clickable'     => (bool) $item['wholeClickable'],
				'translation_ids'     => array_values( array_map( 'intval', $item['translationIds'] ) ),
			),
			$raw_templates
		);

		return array(
			'templates' => array_values( $templates ),
		);
	}

	/**
	 * Check read access for the target post before resolving a teaser template.
	 *
	 * @param mixed $input Validated ability input.
	 * @return bool
	 */
	public function can_resolve_template( mixed $input ): bool {
		$raw_post_id = is_array( $input ) ? ( $input['post_id'] ?? 0 ) : 0;
		$post_id     = is_numeric( $raw_post_id ) ? absint( $raw_post_id ) : 0;
		if ( $post_id <= 0 ) {
			return false;
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return true;
		}

		return current_user_can( 'read_post', $post_id );
	}

	/**
	 * Execute the resolve-template ability.
	 *
	 * @param mixed $input Validated ability input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function execute_resolve_template( mixed $input ): array|\WP_Error {
		$args                 = is_array( $input ) ? $input : array();
		$raw_post_id          = $args['post_id'] ?? 0;
		$post_id              = is_numeric( $raw_post_id ) ? absint( $raw_post_id ) : 0;
		$raw_explicit         = $args['explicit_template_id'] ?? 0;
		$explicit_template_id = is_numeric( $raw_explicit ) ? absint( $raw_explicit ) : 0;
		$post                 = get_post( $post_id );

		if ( ! $post instanceof \WP_Post ) {
			return new \WP_Error(
				'presswow_teasersystem_post_not_found',
				__( 'Target post was not found.', 'presswow-teasersystem' ),
				array( 'status' => 404 )
			);
		}

		if ( ! $this->post_type_service->is_public_post_type( $post->post_type ) ) {
			return new \WP_Error(
				'presswow_teasersystem_invalid_post_type',
				__( 'Target post type is not eligible for teaser templates.', 'presswow-teasersystem' ),
				array( 'status' => 400 )
			);
		}

		$template_id = $this->template_service->resolve_template_id( $post_id, $explicit_template_id );

		return array(
			'post_id'     => $post_id,
			'template_id' => $template_id,
			'resolved'    => $template_id > 0,
		);
	}
}
