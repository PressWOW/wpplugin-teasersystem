<?php
/**
 * Main plugin orchestrator.
 *
 * @package PressWOW\TeaserSystem
 */

declare( strict_types=1 );

namespace PressWOW\TeaserSystem;

use PressWOW\TeaserSystem\Abilities\Abilities_Registrar;
use PressWOW\TeaserSystem\Admin\Editor_Assets;
use PressWOW\TeaserSystem\Admin\Meta_Registrar;
use PressWOW\TeaserSystem\Admin\Template_Status_UI;
use PressWOW\TeaserSystem\Blocks\Block_Registrar;
use PressWOW\TeaserSystem\Blocks\Teaser_Block;
use PressWOW\TeaserSystem\Integrations\Bulk_Edit_Integration;
use PressWOW\TeaserSystem\Integrations\Multilingual_Integration;
use PressWOW\TeaserSystem\PostTypes\Teaser_Template_Post_Type;
use PressWOW\TeaserSystem\REST\Teaser_Controller;
use PressWOW\TeaserSystem\Services\Post_Type_Service;
use PressWOW\TeaserSystem\Services\Teaser_Renderer;
use PressWOW\TeaserSystem\Services\Template_Service;

final class Plugin {

	/** @var array<string, class-string> */
	private const SERVICE_MAP = array(
		'post_type_service'         => Post_Type_Service::class,
		'multilingual_integration'  => Multilingual_Integration::class,
		'template_service'          => Template_Service::class,
		'teaser_renderer'           => Teaser_Renderer::class,
		'teaser_block'              => Teaser_Block::class,
		'teaser_template_post_type' => Teaser_Template_Post_Type::class,
		'meta_registrar'            => Meta_Registrar::class,
		'bulk_edit_integration'     => Bulk_Edit_Integration::class,
		'block_registrar'           => Block_Registrar::class,
		'template_status_ui'        => Template_Status_UI::class,
		'editor_assets'             => Editor_Assets::class,
		'teaser_controller'         => Teaser_Controller::class,
		'abilities_registrar'       => Abilities_Registrar::class,
	);

	private static ?Plugin $instance = null;

	/** @var array<class-string, object> */
	private array $services = array();

	private bool $initialized = false;

	public static function instance(): self {
		return self::$instance ??= new self();
	}

	private function __construct() {}

	private function __clone() {}

	public function init(): void {
		if ( $this->initialized ) {
			return;
		}
		$this->initialized = true;

		$this->get( Multilingual_Integration::class )->register_hooks();
		$this->get( Template_Service::class )->register_hooks();
		$this->get( Teaser_Template_Post_Type::class )->register_hooks();
		$this->get( Meta_Registrar::class )->register_hooks();
		$this->get( Bulk_Edit_Integration::class )->register_hooks();
		$this->get( Block_Registrar::class )->register_hooks();

		if ( is_admin() ) {
			$this->get( Template_Status_UI::class )->register_hooks();
			$this->get( Editor_Assets::class )->register_hooks();
		}

		add_action( 'rest_api_init', array( $this, 'register_rest_hooks' ), 5 );
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_ability_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	public function register_rest_hooks(): void {
		$this->get( Teaser_Controller::class )->register_routes();
	}

	public function register_ability_category(): void {
		$this->get( Abilities_Registrar::class )->register_category();
	}

	public function register_abilities(): void {
		$this->get( Abilities_Registrar::class )->register_abilities();
	}

	public function get_service( string $name ): ?object {
		if ( ! $this->initialized || ! isset( self::SERVICE_MAP[ $name ] ) ) {
			return null;
		}
		return $this->get( self::SERVICE_MAP[ $name ] );
	}

	/**
	 * @template T of object
	 * @param class-string<T> $class_name Service class.
	 * @return T
	 */
	private function get( string $class_name ): object {
		/** @var T $service */
		$service = $this->services[ $class_name ] ??= match ( $class_name ) {
			Post_Type_Service::class         => new Post_Type_Service(),
			Multilingual_Integration::class  => new Multilingual_Integration(),
			Template_Service::class          => new Template_Service( $this->get( Post_Type_Service::class ), $this->get( Multilingual_Integration::class ) ),
			Teaser_Renderer::class           => new Teaser_Renderer( $this->get( Template_Service::class ), $this->get( Multilingual_Integration::class ) ),
			Teaser_Block::class              => new Teaser_Block( $this->get( Teaser_Renderer::class ) ),
			Teaser_Template_Post_Type::class => new Teaser_Template_Post_Type(),
			Meta_Registrar::class            => new Meta_Registrar( $this->get( Post_Type_Service::class ) ),
			Bulk_Edit_Integration::class     => new Bulk_Edit_Integration( $this->get( Post_Type_Service::class ) ),
			Block_Registrar::class           => new Block_Registrar( $this->get( Teaser_Block::class ) ),
			Template_Status_UI::class        => new Template_Status_UI(),
			Editor_Assets::class             => new Editor_Assets( $this->get( Post_Type_Service::class ) ),
			Teaser_Controller::class         => new Teaser_Controller( $this->get( Post_Type_Service::class ), $this->get( Template_Service::class ), $this->get( Teaser_Renderer::class ), $this->get( Multilingual_Integration::class ) ),
			Abilities_Registrar::class       => new Abilities_Registrar( $this->get( Template_Service::class ), $this->get( Post_Type_Service::class ) ),
			default                          => throw new \InvalidArgumentException( 'Unknown service.' ),
		};
		return $service;
	}
}
