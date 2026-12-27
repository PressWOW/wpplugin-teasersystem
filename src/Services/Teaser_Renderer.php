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

/**
 * Renders selected posts through teaser templates.
 */
class Teaser_Renderer {

	private const MAX_RENDER_DEPTH = 5;

	/**
	 * Render depth guard.
	 *
	 * @var int
	 */
	private int $render_depth = 0;

	/**
	 * Active selected post ID during teaser rendering.
	 *
	 * @var int
	 */
	private int $active_post_id = 0;

	/**
	 * Constructor.
	 *
	 * @param Template_Service     $template_service     Template service.
	 * @param Multilingual_Integration $multilingual_integration Provider-neutral multilingual integration.
	 */
	public function __construct(
		private Template_Service $template_service,
		private Multilingual_Integration $multilingual_integration
	) {}

	/**
	 * Render a teaser.
	 *
	 * @param int    $post_id           Selected post ID.
	 * @param int    $template_id       Explicit template ID, 0 for default.
	 * @param bool   $is_preview        Whether this is editor preview.
	 * @param int    $context_post_id   Post supplying the current language for target resolution (e.g. the page being edited). 0 uses the active frontend language.
	 * @param string $wrapper_attributes WordPress block wrapper attributes.
	 * @return string
	 */
	public function render( int $post_id, int $template_id = 0, bool $is_preview = false, int $context_post_id = 0, string $wrapper_attributes = '' ): string {
		if ( $this->render_depth >= self::MAX_RENDER_DEPTH ) {
			return $is_preview ? $this->notice( __( 'Teaser rendering stopped because templates are nested too deeply.', 'presswow-teasersystem' ) ) : '';
		}

		if ( $post_id <= 0 ) {
			return $is_preview ? $this->notice( __( 'Select a post to preview this teaser.', 'presswow-teasersystem' ) ) : '';
		}

		$post_id = $this->resolve_target_post_id( $post_id, $context_post_id );

		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post ) {
			return $is_preview ? $this->notice( __( 'Select a post to preview this teaser.', 'presswow-teasersystem' ) ) : '';
		}

		if ( ! $this->can_read_selected_post( $post ) ) {
			return $is_preview ? $this->notice( __( 'The selected post is not readable by the current user.', 'presswow-teasersystem' ) ) : '';
		}

		$resolved_template_id = $this->template_service->resolve_template_id( $post_id, $template_id );
		if ( $resolved_template_id <= 0 ) {
			return $is_preview ? $this->notice( __( 'No teaser template is assigned to this post type.', 'presswow-teasersystem' ) ) : '';
		}

		$template = get_post( $resolved_template_id );
		if ( ! $template instanceof \WP_Post || ! $this->template_service->is_usable_template( $resolved_template_id ) ) {
			return $is_preview ? $this->notice( __( 'The selected teaser template is not available.', 'presswow-teasersystem' ) ) : '';
		}

		$content = $this->render_template_blocks( $template, $post );
		/**
		 * Filter rendered teaser template content before wrapper markup is added.
		 *
		 * @param string   $content  Rendered content.
		 * @param \WP_Post $post     Selected post.
		 * @param \WP_Post $template Template post.
		 */
		$filtered = apply_filters( 'pwts_teaser_rendered_content', $content, $post, $template );
		$content  = is_string( $filtered ) ? $filtered : $content;
		if ( '' === trim( $content ) ) {
			return $is_preview ? $this->notice( __( 'This teaser template rendered no content.', 'presswow-teasersystem' ) ) : '';
		}

		return $this->wrap_content( $content, $template, $post, $wrapper_attributes );
	}

	/**
	 * Resolve the selected target to its current-language translation.
	 *
	 * When Polylang is active and a translation exists for the current language,
	 * the whole teaser (title, excerpt, image, template, and link) renders from
	 * that translation. The original target is kept when there is no translation
	 * or the translation is not readable in the current context, so a published
	 * source never collapses to an unviewable draft translation.
	 *
	 * @param int $post_id         Selected target post ID.
	 * @param int $context_post_id Post supplying the current language. 0 uses the active frontend language.
	 * @return int
	 */
	private function resolve_target_post_id( int $post_id, int $context_post_id ): int {
		if ( $post_id <= 0 ) {
			return $post_id;
		}

		$translated_id = $this->multilingual_integration->get_target_for_current_language( $post_id, $context_post_id );
		if ( $translated_id <= 0 || $translated_id === $post_id ) {
			return $post_id;
		}

		$translated_post = get_post( $translated_id );
		if ( $translated_post instanceof \WP_Post && $this->can_read_selected_post( $translated_post ) ) {
			return $translated_id;
		}

		return $post_id;
	}

	/**
	 * Determine if selected post is readable.
	 *
	 * @param \WP_Post $post Selected post.
	 * @return bool
	 */
	private function can_read_selected_post( \WP_Post $post ): bool {
		if ( 'publish' === $post->post_status && is_post_publicly_viewable( $post ) ) {
			return true;
		}

		return current_user_can( 'read_post', $post->ID );
	}

	/**
	 * Render template blocks using selected post context.
	 *
	 * @param \WP_Post $template Template post.
	 * @param \WP_Post $selected_post Selected post.
	 * @return string
	 */
	private function render_template_blocks( \WP_Post $template, \WP_Post $selected_post ): string {
		++$this->render_depth;
		$previous_active_post_id = $this->active_post_id;
		$this->active_post_id    = (int) $selected_post->ID;

		$context_filter = static function ( mixed $context ) use ( $selected_post ): array {
			$context             = is_array( $context ) ? $context : array();
			$context['postId']   = (int) $selected_post->ID;
			$context['postType'] = (string) $selected_post->post_type;
			return $context;
		};

		global $post;
		$previous_global_post = $post ?? null;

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

			$output = '';
			foreach ( parse_blocks( $template->post_content ) as $parsed_block ) {
				$output .= render_block( $parsed_block );
			}

			return $this->replace_placeholders( $output, $selected_post );
		} finally {
			remove_filter( 'render_block_context', $context_filter, 1 );

			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the global post after temporary teaser rendering.
			$post = $previous_global_post;
			if ( $previous_global_post instanceof \WP_Post ) {
				setup_postdata( $previous_global_post );
			} else {
				wp_reset_postdata();
			}

			$this->active_post_id = $previous_active_post_id;
			--$this->render_depth;

			if ( 0 === $this->render_depth ) {
				remove_filter( 'the_title', array( $this, 'filter_title' ), 1 );
				remove_filter( 'get_the_excerpt', array( $this, 'filter_excerpt' ), 1 );
				remove_filter( 'post_thumbnail_id', array( $this, 'filter_thumbnail_id' ), 1 );
			}
		}
	}

	/**
	 * Replace text placeholders in rendered template content.
	 *
	 * @param string   $content       Rendered content.
	 * @param \WP_Post $selected_post Selected post.
	 * @return string
	 */
	private function replace_placeholders( string $content, \WP_Post $selected_post ): string {
		$has_title_placeholder   = str_contains( $content, '%title%' );
		$has_excerpt_placeholder = str_contains( $content, '%excerpt%' );
		$has_link_placeholder    = str_contains( $content, '%link%' );

		if ( ! $has_title_placeholder && ! $has_excerpt_placeholder && ! $has_link_placeholder ) {
			return $content;
		}

		return strtr(
			$content,
			array(
				'%title%'   => esc_html( (string) get_the_title( $selected_post ) ),
				'%excerpt%' => esc_html( (string) get_the_excerpt( $selected_post ) ),
				'%link%'    => esc_url( (string) get_permalink( $selected_post ) ),
			)
		);
	}

	/**
	 * Filter title during teaser rendering.
	 *
	 * @param mixed $title   Filtered title.
	 * @param mixed $post_id Post ID.
	 * @return string
	 */
	public function filter_title( mixed $title, mixed $post_id = 0 ): string {
		$title_str = is_scalar( $title ) ? (string) $title : '';
		$id        = is_numeric( $post_id ) ? (int) $post_id : 0;

		if ( $id <= 0 || $id !== $this->active_post_id ) {
			return $title_str;
		}

		$override = get_post_meta( $id, Meta_Keys::TITLE_OVERRIDE, true );

		return is_string( $override ) && '' !== $override ? $override : $title_str;
	}

	/**
	 * Filter excerpt during teaser rendering.
	 *
	 * @param mixed $excerpt Excerpt.
	 * @param mixed $post    Post.
	 * @return string
	 */
	public function filter_excerpt( mixed $excerpt, mixed $post = null ): string {
		$excerpt_str = is_scalar( $excerpt ) ? (string) $excerpt : '';

		if ( ! $post instanceof \WP_Post || (int) $post->ID !== $this->active_post_id ) {
			return $excerpt_str;
		}

		$override = get_post_meta( (int) $post->ID, Meta_Keys::EXCERPT_OVERRIDE, true );

		return is_string( $override ) && '' !== $override ? $override : $excerpt_str;
	}

	/**
	 * Filter thumbnail ID during teaser rendering.
	 *
	 * @param mixed $thumbnail_id Thumbnail ID.
	 * @param mixed $post         Post ID or object.
	 * @return mixed
	 */
	public function filter_thumbnail_id( mixed $thumbnail_id, mixed $post = null ): mixed {
		$post_id = $post instanceof \WP_Post ? (int) $post->ID : ( is_numeric( $post ) ? (int) $post : 0 );
		if ( $post_id <= 0 || $post_id !== $this->active_post_id ) {
			return $thumbnail_id;
		}

		$override_id = absint( get_post_meta( $post_id, Meta_Keys::IMAGE_OVERRIDE_ID, true ) );
		if ( $override_id > 0 && 'attachment' === get_post_type( $override_id ) ) {
			return $override_id;
		}

		return $thumbnail_id;
	}

	/**
	 * Wrap rendered content.
	 *
	 * @param string   $content            Rendered content.
	 * @param \WP_Post $template           Template post.
	 * @param \WP_Post $post               Selected post.
	 * @param string   $wrapper_attributes WordPress block wrapper attributes.
	 * @return string
	 */
	private function wrap_content( string $content, \WP_Post $template, \WP_Post $post, string $wrapper_attributes ): string {
		if ( '' === $wrapper_attributes ) {
			$wrapper_attributes = 'class="pwts-teaser"';
		}

		$attrs = sprintf(
			'%s data-pwts-teaser data-pwts-post-id="%d" data-pwts-template-id="%d"',
			$wrapper_attributes,
			(int) $post->ID,
			(int) $template->ID
		);

		if ( (bool) get_post_meta( (int) $template->ID, Meta_Keys::WHOLE_CLICKABLE, true ) ) {
			return sprintf(
				'<div %1$s><a class="pwts-teaser__link" href="%2$s">%3$s</a></div>',
				$attrs,
				esc_url( (string) get_permalink( $post ) ),
				$content
			);
		}

		return sprintf( '<div %1$s>%2$s</div>', $attrs, $content );
	}

	/**
	 * Render editor notice.
	 *
	 * @param string $message Notice message.
	 * @param string $type    Notice type.
	 * @return string
	 */
	private function notice( string $message, string $type = 'error' ): string {
		return sprintf(
			'<div class="pwts-teaser-notice pwts-teaser-notice--%1$s">%2$s</div>',
			esc_attr( $type ),
			esc_html( $message )
		);
	}
}
