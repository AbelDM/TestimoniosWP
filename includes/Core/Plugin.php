<?php
/**
 * Orquestador principal de TestimoniosWP.
 *
 * @package TestimoniosWP\Core
 */

declare(strict_types=1);

namespace TestimoniosWP\Core;

use TestimoniosWP\Admin\FormBuilder;
use TestimoniosWP\Admin\ImportExport;
use TestimoniosWP\Admin\Menu;
use TestimoniosWP\Admin\Metaboxes;
use TestimoniosWP\Admin\PostTypes;
use TestimoniosWP\Admin\Settings;
use TestimoniosWP\Admin\ViewsBuilder;
use TestimoniosWP\AI\AiAssistant;
use TestimoniosWP\Blocks\BlockRegistrar;
use TestimoniosWP\Frontend\AjaxHandlers;
use TestimoniosWP\Frontend\Assets;
use TestimoniosWP\Frontend\FormHandler;
use TestimoniosWP\Frontend\FormRenderer;
use TestimoniosWP\Frontend\QueryBuilder;
use TestimoniosWP\Frontend\Shortcodes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contenedor e inicializador principal del plugin.
 */
final class Plugin {

	/**
	 * Instancia única (Singleton).
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Evita doble inicialización.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Constructor privado.
	 */
	private function __construct() {}

	/**
	 * Devuelve la instancia única del plugin.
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
	 * Inicializa todos los módulos registrados del plugin.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		// Núcleo.
		( new I18n() )->register();
		( new Updater() )->register();

		// Tipos de contenido y taxonomías (disponibles en admin y frontend).
		( new PostTypes() )->register();
		( new ViewsBuilder() )->register();
		( new FormBuilder() )->register();

		// Frontend, Shortcodes, Formularios, Bloques Gutenberg, IA y Caché.
		QueryBuilder::register_cache_invalidation();
		( new Assets() )->register();
		( new Shortcodes() )->register();
		( new AjaxHandlers() )->register();
		( new FormRenderer() )->register();
		( new FormHandler() )->register();
		( new BlockRegistrar() )->register();
		( new AiAssistant() )->register();

		// Módulos exclusivos de administración.
		if ( is_admin() ) {
			( new Menu() )->register();
			( new Metaboxes() )->register();
			( new Settings() )->register();
			( new ImportExport() )->register();

			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
			add_action( 'admin_notices', array( $this, 'maybe_show_activation_error' ) );
		}

		add_action( 'init', array( $this, 'maybe_flush_rewrite_rules' ), 99 );
	}

	/**
	 * Refresca rewrite rules de forma diferida tras la activación.
	 */
	public function maybe_flush_rewrite_rules(): void {
		if ( '1' === (string) get_option( 'testwp_flush_rewrite_rules', '' ) ) {
			delete_option( 'testwp_flush_rewrite_rules' );
			flush_rewrite_rules();
		}
	}

	/**
	 * Muestra cualquier error capturado durante la activación.
	 */
	public function maybe_show_activation_error(): void {
		$err = get_transient( 'testwp_activation_error' );
		if ( is_string( $err ) && '' !== $err ) {
			delete_transient( 'testwp_activation_error' );
			printf(
				'<div class="notice notice-error"><p><strong>TestimoniosWP:</strong> %s</p></div>',
				esc_html( $err )
			);
		}
	}

	/**
	 * Carga CSS y JS (Vanilla ES6+) únicamente en pantallas pertenecientes a TestimoniosWP.
	 *
	 * @param mixed $hook_suffix Sufijo de la pantalla actual de WordPress.
	 */
	public function enqueue_admin_assets( mixed $hook_suffix = '' ): void {
		$hook_suffix = (string) $hook_suffix;
		$screen      = get_current_screen();
		if ( null === $screen ) {
			return;
		}

		$is_twp_screen = str_contains( $hook_suffix, 'testwp-' )
			|| str_contains( $hook_suffix, 'twp-' )
			|| str_contains( $hook_suffix, 'testimonios-wp' )
			|| in_array( $screen->post_type, array( 'twp_testimonial', 'twp_view', 'twp_form' ), true )
			|| 'twp_group' === $screen->taxonomy;

		if ( ! $is_twp_screen ) {
			return;
		}

		wp_enqueue_media();

		wp_enqueue_style(
			'testwp-admin',
			TESTWP_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			TESTWP_VERSION
		);

		wp_enqueue_script(
			'testwp-admin',
			TESTWP_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			TESTWP_VERSION,
			true
		);

		wp_localize_script(
			'testwp-admin',
			'twpAdminData',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'reorderNonce' => wp_create_nonce( 'twp_reorder_testimonials' ),
				'postType'     => $screen->post_type,
				'i18n'         => array(
					'selectPoster'  => __( 'Seleccionar imagen de portada del video', 'testimonios-wp' ),
					'useImage'      => __( 'Usar esta imagen', 'testimonios-wp' ),
					'remove'        => __( 'Eliminar', 'testimonios-wp' ),
					'fieldLabel'    => __( 'Etiqueta (ej. Servicio adquirido)', 'testimonios-wp' ),
					'fieldValue'    => __( 'Valor (ej. Plan Empresarial)', 'testimonios-wp' ),
					'socialUrl'     => __( 'https://...', 'testimonios-wp' ),
					'orderSaved'    => __( 'Orden guardado correctamente.', 'testimonios-wp' ),
					'orderError'    => __( 'No se pudo guardar el nuevo orden.', 'testimonios-wp' ),
				),
			)
		);
	}
}
