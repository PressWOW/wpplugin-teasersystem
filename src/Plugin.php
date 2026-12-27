<?php
/**
 * Main plugin orchestrator.
 *
 * @package PressWOW\TeaserSystem
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem;

use PressWOW\TeaserSystem\Admin\Editor_Assets;
use PressWOW\TeaserSystem\Admin\Meta_Registrar;
use PressWOW\TeaserSystem\Admin\Template_Status_UI;
use PressWOW\TeaserSystem\Blocks\Block_Registrar;
use PressWOW\TeaserSystem\Blocks\Teaser_Block;
use PressWOW\TeaserSystem\Integrations\Bulk_Edit_Integration;
use PressWOW\TeaserSystem\Integrations\Multilingual_Integration;
use PressWOW\TeaserSystem\Integrations\Polylang_Integration;
use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;
use PressWOW\TeaserSystem\REST\Teaser_Controller;
use PressWOW\TeaserSystem\Services\Post_Type_Service;
use PressWOW\TeaserSystem\Services\Teaser_Renderer;
use PressWOW\TeaserSystem\Services\Template_Service;

/**
 * Singleton plugin container.
 */
final class Plugin {

	/**
	 * Plugin instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Service container.
	 *
	 * @var array<string, object>
	 */
	private array $services = array();

	/**
	 * Whether init() has already run.
	 *
	 * @var bool
	 */
	private bool $initialized = false;

	/**
	 * Get instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {}

	/**
	 * Prevent cloning.
	 *
	 * @return void
	 */
	private function __clone() {}

	/**
	 * Initialize plugin.
	 *
	 * @return void
	 */
	public function init(): void {
		if ( $this->initialized ) {
			return;
		}

		$this->initialized = true;
		$this->init_shared_services();
		$this->register_shared_hooks();
		$this->register_deferred_audiences();

		if ( is_admin() ) {
			$this->init_admin_services();
			$this->register_admin_hooks();
		}
	}

	/**
	 * Initialize services.
	 *
	 * @return void
	 */
	private function init_shared_services(): void {
		$this->services['post_type_service']        = new Post_Type_Service();
		$this->services['polylang_integration']     = new Polylang_Integration( $this->services['post_type_service'] );
		$this->services['multilingual_integration'] = new Multilingual_Integration( $this->services['polylang_integration'] );
		$this->services['template_service']         = new Template_Service(
			$this->services['post_type_service'],
			$this->services['multilingual_integration']
		);
		$this->services['teaser_renderer']          = new Teaser_Renderer(
			$this->services['template_service'],
			$this->services['multilingual_integration']
		);
		$this->services['teaser_block']             = new Teaser_Block( $this->services['teaser_renderer'] );

		$this->services['teaser_template_post_type'] = new Teaser_Template_Post_Type();
		$this->services['meta_registrar']            = new Meta_Registrar( $this->services['post_type_service'] );
		$this->services['bulk_edit_integration']     = new Bulk_Edit_Integration( $this->services['post_type_service'] );
		$this->services['block_registrar']           = new Block_Registrar( $this->services['teaser_block'] );
	}

	/** Compose administrator-only editor services. */
	private function init_admin_services(): void {
		$this->services['template_status_ui'] ??= new Template_Status_UI();
		$this->services['editor_assets']      ??= new Editor_Assets( $this->services['post_type_service'] );
	}

	/** Compose the REST-only teaser controller. */
	private function init_rest_services(): void {
		$this->services['teaser_controller'] ??= new Teaser_Controller(
			$this->services['post_type_service'],
			$this->services['template_service'],
			$this->services['teaser_renderer'],
			$this->services['multilingual_integration']
		);
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	private function register_shared_hooks(): void {
		$this->services['polylang_integration']->register_hooks();
		$this->services['multilingual_integration']->register_hooks();
		$this->services['template_service']->register_hooks();
		$this->services['teaser_template_post_type']->register_hooks();
		$this->services['meta_registrar']->register_hooks();
		$this->services['bulk_edit_integration']->register_hooks();
		$this->services['block_registrar']->register_hooks();
	}

	/** Register administrator-only hooks. */
	private function register_admin_hooks(): void {
		$this->services['template_status_ui']->register_hooks();
		$this->services['editor_assets']->register_hooks();
	}

	/** Register lazy REST and Abilities API composition. */
	private function register_deferred_audiences(): void {
		add_action( 'rest_api_init', array( $this, 'register_rest_hooks' ), 5 );
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_ability_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	/** Compose REST services before their route callbacks run. */
	public function register_rest_hooks(): void {
		$this->init_rest_services();
		$this->services['teaser_controller']->register_hooks();
	}

	/** Compose ability services before registering ability categories. */
	public function register_ability_category(): void {
		$this->init_ability_services();
		$this->services['abilities_registrar']->register_category();
	}

	/** Compose ability services before registering abilities. */
	public function register_abilities(): void {
		$this->init_ability_services();
		$this->services['abilities_registrar']->register_abilities();
	}

	/** Lazily construct the Abilities API registrar from shared services. */
	private function init_ability_services(): void {
		$this->services['abilities_registrar'] ??= new Abilities\Abilities_Registrar(
			$this->services['template_service'],
			$this->services['post_type_service']
		);
	}

	/**
	 * Get service.
	 *
	 * @param string $name Service name.
	 * @return object|null
	 */
	public function get_service( string $name ): ?object {
		if ( ! $this->initialized ) {
			return null;
		}

		if ( ! isset( $this->services[ $name ] ) && in_array( $name, array( 'template_status_ui', 'editor_assets' ), true ) ) {
			$this->init_admin_services();
		}

		if ( ! isset( $this->services[ $name ] ) && 'teaser_controller' === $name ) {
			$this->init_rest_services();
		}

		if ( ! isset( $this->services[ $name ] ) && 'abilities_registrar' === $name ) {
			$this->init_ability_services();
		}

		return $this->services[ $name ] ?? null;
	}
}
