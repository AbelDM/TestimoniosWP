<?php
/**
 * Registro de Bloques Nativos de Gutenberg (API v3, compatibles con editor iframed)
 * y Patrones de Bloques listos para usar.
 *
 * @package TestimoniosWP\Blocks
 */

declare(strict_types=1);

namespace TestimoniosWP\Blocks;

use TestimoniosWP\Admin\FormBuilder;
use TestimoniosWP\Admin\ViewsBuilder;
use TestimoniosWP\Frontend\FormRenderer;
use TestimoniosWP\Frontend\Renderer;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registra bloques y patrones de TestimoniosWP en Gutenberg.
 */
final class BlockRegistrar {

	/**
	 * Registra los hooks de bloques y patrones.
	 */
	public function register(): void {
		add_filter( 'block_categories_all', array( $this, 'register_block_category' ), 10, 2 );
		add_action( 'init', array( $this, 'register_blocks' ), 15 );
		add_action( 'init', array( $this, 'register_patterns' ), 16 );
	}

	/**
	 * Añade la categoría de bloques TestimoniosWP.
	 *
	 * @param array<int, array<string, mixed>> $categories Categorías existentes.
	 * @param mixed                            $context    Contexto del editor.
	 * @return array<int, array<string, mixed>>
	 */
	public function register_block_category( mixed $categories, mixed $context ): array {
		if ( ! is_array( $categories ) ) {
			$categories = array();
		}
		array_unshift(
			$categories,
			array(
				'slug'  => 'testimonios-wp',
				'title' => __( 'TestimoniosWP', 'testimonios-wp' ),
				'icon'  => 'format-quote',
			)
		);

		return $categories;
	}

	/**
	 * Registra el script del editor y los 3 bloques vía block.json.
	 */
	public function register_blocks(): void {
		wp_register_script(
			'testwp-blocks-editor',
			TESTWP_PLUGIN_URL . 'assets/js/blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render' ),
			TESTWP_VERSION,
			true
		);

		// Proveer listas de vistas y formularios existentes al editor (solo en admin/editor).
		if ( is_admin() ) {
			$views = get_posts(
				array(
					'post_type'      => ViewsBuilder::CPT_VIEW,
					'post_status'    => 'publish',
					'posts_per_page' => 100,
				)
			);
			$forms = get_posts(
				array(
					'post_type'      => FormBuilder::CPT_FORM,
					'post_status'    => 'publish',
					'posts_per_page' => 100,
				)
			);

			$view_opts = array( array( 'label' => __( '— Vista rápida (sin guardar) —', 'testimonios-wp' ), 'value' => 0 ) );
			foreach ( $views as $v ) {
				if ( $v instanceof WP_Post ) {
					$view_opts[] = array( 'label' => $v->post_title . ' (#' . $v->ID . ')', 'value' => $v->ID );
				}
			}

			$form_opts = array( array( 'label' => __( '— Seleccionar formulario —', 'testimonios-wp' ), 'value' => 0 ) );
			foreach ( $forms as $f ) {
				if ( $f instanceof WP_Post ) {
					$form_opts[] = array( 'label' => $f->post_title . ' (#' . $f->ID . ')', 'value' => $f->ID );
				}
			}

			$layout_opts = array( array( 'label' => __( 'Usar layout de la vista', 'testimonios-wp' ), 'value' => '' ) );
			foreach ( ViewsBuilder::get_layouts() as $k => $l ) {
				$layout_opts[] = array( 'label' => $l, 'value' => $k );
			}

			$theme_opts = array( array( 'label' => __( 'Usar tema de la vista', 'testimonios-wp' ), 'value' => '' ) );
			foreach ( ViewsBuilder::get_themes() as $k => $l ) {
				$theme_opts[] = array( 'label' => $l, 'value' => $k );
			}

			wp_localize_script(
				'testwp-blocks-editor',
				'twpBlocksData',
				array(
					'views'   => $view_opts,
					'forms'   => $form_opts,
					'layouts' => $layout_opts,
					'themes'  => $theme_opts,
				)
			);
		}

		register_block_type(
			TESTWP_PLUGIN_DIR . 'includes/Blocks/view',
			array(
				'render_callback' => array( $this, 'render_view_block' ),
			)
		);

		register_block_type(
			TESTWP_PLUGIN_DIR . 'includes/Blocks/form',
			array(
				'render_callback' => array( $this, 'render_form_block' ),
			)
		);

		register_block_type(
			TESTWP_PLUGIN_DIR . 'includes/Blocks/badge',
			array(
				'render_callback' => array( $this, 'render_badge_block' ),
			)
		);
	}

	/**
	 * Render dinámico del bloque testimonios-wp/view.
	 *
	 * @param array<string, mixed> $attributes Atributos del bloque.
	 * @return string
	 */
	public function render_view_block( array $attributes ): string {
		$view_id  = absint( $attributes['viewId'] ?? 0 );
		$override = array();

		if ( ! empty( $attributes['layout'] ) ) {
			$override['layout'] = sanitize_key( (string) $attributes['layout'] );
		}
		if ( ! empty( $attributes['theme'] ) ) {
			$override['theme'] = sanitize_key( (string) $attributes['theme'] );
		}

		return Renderer::render_view( $view_id, empty( $override ) ? null : $override );
	}

	/**
	 * Render dinámico del bloque testimonios-wp/form.
	 *
	 * @param array<string, mixed> $attributes Atributos del bloque.
	 * @return string
	 */
	public function render_form_block( array $attributes ): string {
		$form_id = absint( $attributes['formId'] ?? 0 );
		if ( $form_id <= 0 ) {
			return '<div class="twp-empty">' . esc_html__( 'Selecciona un formulario de TestimoniosWP en el panel lateral del bloque.', 'testimonios-wp' ) . '</div>';
		}

		return FormRenderer::render( $form_id );
	}

	/**
	 * Render dinámico del bloque testimonios-wp/badge.
	 *
	 * @param array<string, mixed> $attributes Atributos del bloque.
	 * @return string
	 */
	public function render_badge_block( array $attributes ): string {
		$html = Renderer::render_trust_badge( $attributes );
		if ( '' === $html ) {
			return '<div class="twp-empty">' . esc_html__( 'El Trust Badge aparecerá automáticamente cuando publiques tu primer testimonio con valoración.', 'testimonios-wp' ) . '</div>';
		}

		return $html;
	}

	/**
	 * Registra Patrones de Bloques listos para usar en el insertador de Gutenberg.
	 */
	public function register_patterns(): void {
		if ( ! function_exists( 'register_block_pattern_category' ) || ! function_exists( 'register_block_pattern' ) ) {
			return;
		}

		register_block_pattern_category(
			'testimonios-wp',
			array(
				'label' => __( 'TestimoniosWP', 'testimonios-wp' ),
			)
		);

		register_block_pattern(
			'testimonios-wp/social-proof-grid',
			array(
				'title'       => __( 'Sección de Prueba Social (Trust Badge + Grid)', 'testimonios-wp' ),
				'description' => __( 'Encabezado centrado con Trust Badge de calificación y grilla moderna de testimonios.', 'testimonios-wp' ),
				'categories'  => array( 'testimonios-wp' ),
				'content'     => '<!-- wp:group {"align":"wide","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide"><!-- wp:heading {"textAlign":"center"} -->
<h2 class="wp-block-heading has-text-align-center">' . esc_html__( 'Lo que dicen nuestros clientes', 'testimonios-wp' ) . '</h2>
<!-- /wp:heading -->
<!-- wp:testimonios-wp/badge {"style":"inline"} /-->
<!-- wp:testimonios-wp/view {"layout":"grid","theme":"elevated"} /--></div>
<!-- /wp:group -->',
			)
		);

		register_block_pattern(
			'testimonios-wp/carousel-spotlight',
			array(
				'title'       => __( 'Carrusel de Testimonios Destacados', 'testimonios-wp' ),
				'description' => __( 'Carrusel responsive de 3 columnas con tema Glassmorphism.', 'testimonios-wp' ),
				'categories'  => array( 'testimonios-wp' ),
				'content'     => '<!-- wp:group {"align":"wide","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide"><!-- wp:heading {"textAlign":"center"} -->
<h2 class="wp-block-heading has-text-align-center">' . esc_html__( 'Historias reales de éxito', 'testimonios-wp' ) . '</h2>
<!-- /wp:heading -->
<!-- wp:testimonios-wp/view {"layout":"carousel","theme":"elevated"} /--></div>
<!-- /wp:group -->',
			)
		);
	}
}
