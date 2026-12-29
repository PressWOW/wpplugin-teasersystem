<?php
/**
 * Teaser renderer.
 *
 * @package PressWOW\TeaserSystem\Services
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem\Services;

use PressWOW\TeaserSystem\Integrations\Multilingual_Integration;
use PressWOW\TeaserSystem\Meta_Keys;
use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;

class Teaser_Renderer {

	private const MAX_RENDER_DEPTH = 5;

	private int $render_depth = 0;

	private int $active_post_id = 0;

	/** @var array<int, array{0: string, 1: array<int, array<string, mixed>>}> */
	private array $parsed_blocks = array();

	public function __construct(
		private readonly Template_Service $template_service,
		private readonly Multilingual_Integration $multilingual_integration
	) {}

	public function render( int $post_id, int $template_id = 0, bool $is_preview = false, int $context_post_id = 0, string $wrapper_attributes = '' ): string {
		if ( $this->render_depth >= self::MAX_RENDER_DEPTH ) {
			return $this->fail( $is_preview, __( 'Teaser rendering stopped because templates are nested too deeply.', 'presswow-teasersystem' ) );
		}
		if ( $post_id <= 0 ) {
			return $this->fail( $is_preview, __( 'Select a post to preview this teaser.', 'presswow-teasersystem' ) );
		}

		$post = $this->resolve_target_post( $post_id, $context_post_id );
		if ( ! $post instanceof \WP_Post ) {
			return $this->fail( $is_preview, __( 'Select a post to preview this teaser.', 'presswow-teasersystem' ) );
		}
		if ( ! $this->can_read_selected_post( $post ) ) {
			return $this->fail( $is_preview, __( 'The selected post is not readable by the current user.', 'presswow-teasersystem' ) );
		}

		$resolved_id = $this->template_service->resolve_template_id( (int) $post->ID, $template_id );
		if ( $resolved_id <= 0 ) {
			return $this->fail( $is_preview, __( 'No teaser template is assigned to this post type.', 'presswow-teasersystem' ) );
		}

		$template = get_post( $resolved_id );
		if ( ! $template instanceof \WP_Post || ! Teaser_Template_Post_Type::is_usable_post( $template ) ) {
			return $this->fail( $is_preview, __( 'The selected teaser template is not available.', 'presswow-teasersystem' ) );
		}

		$content = $this->render_template_blocks( $template, $post );
		/**
		 * Filters rendered teaser template HTML after placeholder replacement and before wrapper markup.
		 *
		 * @param string   $content  Rendered teaser HTML.
		 * @param \WP_Post $post     Target post being teased.
		 * @param \WP_Post $template Teaser template post.
		 */
		$filtered = apply_filters( 'pwts_teaser_rendered_content', $content, $post, $template );
		$content  = is_string( $filtered ) ? $filtered : $content;
		if ( '' === trim( $content ) ) {
			return $this->fail( $is_preview, __( 'This teaser template rendered no content.', 'presswow-teasersystem' ) );
		}

		$attrs        = sprintf(
			'%s data-pwts-teaser data-pwts-post-id="%d" data-pwts-template-id="%d"',
			'' !== $wrapper_attributes ? $wrapper_attributes : 'class="pwts-teaser"',
			(int) $post->ID,
			(int) $template->ID
		);
		$is_clickable = (bool) get_post_meta( (int) $template->ID, Meta_Keys::WHOLE_CLICKABLE, true );
		$inner        = $is_clickable ? sprintf( '<a class="pwts-teaser__link" href="%s">%s</a>', esc_url( (string) get_permalink( $post ) ), $content ) : $content;

		return sprintf( '<div %s>%s</div>', $attrs, $inner );
	}

	private function resolve_target_post( int $post_id, int $context_post_id ): ?\WP_Post {
		$translated_id = $this->multilingual_integration->get_target_for_current_language( $post_id, $context_post_id );
		if ( $translated_id > 0 && $translated_id !== $post_id ) {
			$translated = get_post( $translated_id );
			if ( $translated instanceof \WP_Post && $this->can_read_selected_post( $translated ) ) {
				return $translated;
			}
		}

		$post = get_post( $post_id );
		return $post instanceof \WP_Post ? $post : null;
	}

	private function can_read_selected_post( \WP_Post $post ): bool {
		return ( 'publish' === $post->post_status && is_post_publicly_viewable( $post ) ) || current_user_can( 'read_post', $post->ID );
	}

	private function render_template_blocks( \WP_Post $template, \WP_Post $selected_post ): string {
		++$this->render_depth;
		$previous_active      = $this->active_post_id;
		$this->active_post_id = (int) $selected_post->ID;
		$context_filter       = static function ( mixed $ctx ) use ( $selected_post ): array {
			$ctx             = is_array( $ctx ) ? $ctx : array();
			$ctx['postId']   = (int) $selected_post->ID;
			$ctx['postType'] = (string) $selected_post->post_type;
			return $ctx;
		};

		global $post;
		$previous_global = $post ?? null;

		try {
			add_filter( 'render_block_context', $context_filter, 1 );
			if ( 1 === $this->render_depth ) {
				add_filter( 'the_title', array( $this, 'filter_title' ), 1, 2 );
				add_filter( 'get_the_excerpt', array( $this, 'filter_excerpt' ), 1, 2 );
				add_filter( 'post_thumbnail_id', array( $this, 'filter_thumbnail_id' ), 1, 2 );
			}

			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Temporarily swaps the global post so nested block rendering uses the selected teaser post.
			$post = $selected_post;
			setup_postdata( $selected_post );

			$tid    = (int) $template->ID;
			$cached = $this->parsed_blocks[ $tid ] ?? null;
			if ( null === $cached || $cached[0] !== $template->post_content ) {
				$cached                      = array( $template->post_content, parse_blocks( $template->post_content ) );
				$this->parsed_blocks[ $tid ] = $cached;
			}

			$output = '';
			foreach ( $cached[1] as $parsed_block ) {
				$output .= render_block( $parsed_block );
			}

			return str_contains( $output, '%' ) ? $this->replace_placeholders( $output, $selected_post ) : $output;
		} finally {
			remove_filter( 'render_block_context', $context_filter, 1 );

			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the global post after temporary teaser rendering.
			$post = $previous_global;
			$previous_global instanceof \WP_Post ? setup_postdata( $previous_global ) : wp_reset_postdata();

			$this->active_post_id = $previous_active;
			--$this->render_depth;
			if ( 0 === $this->render_depth ) {
				remove_filter( 'the_title', array( $this, 'filter_title' ), 1 );
				remove_filter( 'get_the_excerpt', array( $this, 'filter_excerpt' ), 1 );
				remove_filter( 'post_thumbnail_id', array( $this, 'filter_thumbnail_id' ), 1 );
			}
		}
	}

	private function replace_placeholders( string $content, \WP_Post $selected_post ): string {
		$map = array();
		if ( str_contains( $content, '%title%' ) ) {
			$map['%title%'] = esc_html( (string) get_the_title( $selected_post ) );
		}
		if ( str_contains( $content, '%excerpt%' ) ) {
			$map['%excerpt%'] = esc_html( (string) get_the_excerpt( $selected_post ) );
		}
		if ( str_contains( $content, '%link%' ) ) {
			$map['%link%'] = esc_url( (string) get_permalink( $selected_post ) );
		}
		return array() === $map ? $content : strtr( $content, $map );
	}

	public function filter_title( mixed $title, mixed $post_id = 0 ): string {
		return $this->text_override( $title, is_numeric( $post_id ) ? (int) $post_id : 0, Meta_Keys::TITLE_OVERRIDE );
	}

	public function filter_excerpt( mixed $excerpt, mixed $post = null ): string {
		return $this->text_override( $excerpt, $post instanceof \WP_Post ? (int) $post->ID : 0, Meta_Keys::EXCERPT_OVERRIDE );
	}

	public function filter_thumbnail_id( mixed $thumbnail_id, mixed $post = null ): mixed {
		$post_id = $post instanceof \WP_Post ? (int) $post->ID : ( is_numeric( $post ) ? (int) $post : 0 );
		if ( $post_id <= 0 || $post_id !== $this->active_post_id ) {
			return $thumbnail_id;
		}
		$override_id = absint( get_post_meta( $post_id, Meta_Keys::IMAGE_OVERRIDE_ID, true ) );
		return $override_id > 0 && 'attachment' === get_post_type( $override_id ) ? $override_id : $thumbnail_id;
	}

	private function text_override( mixed $value, int $post_id, string $meta_key ): string {
		$fallback = is_scalar( $value ) ? (string) $value : '';
		if ( $post_id <= 0 || $post_id !== $this->active_post_id ) {
			return $fallback;
		}
		$override = get_post_meta( $post_id, $meta_key, true );
		return is_string( $override ) && '' !== $override ? $override : $fallback;
	}

	private function fail( bool $is_preview, string $message ): string {
		return $is_preview ? sprintf( '<div class="pwts-teaser-notice pwts-teaser-notice--error">%s</div>', esc_html( $message ) ) : '';
	}
}
