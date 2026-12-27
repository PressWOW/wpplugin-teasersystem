<?php
/**
 * Meta key constants.
 *
 * @package PressWOW\TeaserSystem
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem;

/**
 * Centralized hidden meta keys.
 */
final class Meta_Keys {

	public const ASSIGNED_POST_TYPES = '_pwts_assigned_post_types';
	public const DEFAULT_POST_TYPES  = '_pwts_default_post_types';
	public const WHOLE_CLICKABLE     = '_pwts_whole_clickable';
	public const DEFAULT_TEMPLATE_ID = '_pwts_default_template_id';
	public const TITLE_OVERRIDE      = '_pwts_title_override';
	public const EXCERPT_OVERRIDE    = '_pwts_excerpt_override';
	public const IMAGE_OVERRIDE_ID   = '_pwts_image_override_id';
}
