<?php
/**
 * Shortcodes públicos de TestimoniosWP:
 * - [twp_view id="123"] (y alias [testimonios_wp id="123"])
 * - [twp_badge group="" style="inline|floating" position="bottom-right|bottom-left" title="..."]
 *
 * @package TestimoniosWP\Frontend
 */

declare(strict_types=1);

namespace TestimoniosWP\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registra los shortcodes del plugin.
 */
final class Shortcodes {

	/**
	 * Registra los shortcodes en WordPress.
	 */
	public function register(): void {
		add_shortcode( 'twp_view', array( $this, 'handle_view_shortcode' ) );
		add_shortcode( 'testimonios_wp', array( $this, 'handle_view_shortcode' ) );
		add_shortcode( 'twp_badge', array( $this, 'handle_badge_shortcode' ) );
		add_shortcode( 'twp_form', array( $this, 'handle_form_shortcode' ) );
	}

	/**
	 * Renderiza un formulario de envío de testimonios.
	 *
	 * @param array<string, mixed>|string $atts Atributos del shortcode.
	 * @return string
	 */
	public function handle_form_shortcode( array|string $atts ): string {
		$atts = shortcode_atts(
			array(
				'id' => 0,
			),
			is_array( $atts ) ? $atts : array(),
			'twp_form'
		);

		return FormRenderer::render( absint( $atts['id'] ) );
	}

	/**
	 * Renderiza una vista de testimonios.
	 *
	 * @param array<string, mixed>|string $atts Atributos del shortcode.
	 * @return string
	 */
	public function handle_view_shortcode( array|string $atts ): string {
		$atts = shortcode_atts(
			array(
				'id'     => 0,
				'layout' => '',
				'theme'  => '',
			),
			is_array( $atts ) ? $atts : array(),
			'twp_view'
		);

		$view_id  = absint( $atts['id'] );
		$override = array();

		if ( '' !== trim( (string) $atts['layout'] ) ) {
			$override['layout'] = sanitize_key( (string) $atts['layout'] );
		}
		if ( '' !== trim( (string) $atts['theme'] ) ) {
			$override['theme'] = sanitize_key( (string) $atts['theme'] );
		}

		return Renderer::render_view( $view_id, empty( $override ) ? null : $override );
	}

	/**
	 * Renderiza el Review Badge / Trust Widget.
	 *
	 * @param array<string, mixed>|string $atts Atributos del shortcode.
	 * @return string
	 */
	public function handle_badge_shortcode( array|string $atts ): string {
		$atts = shortcode_atts(
			array(
				'group'    => '',
				'style'    => 'inline',
				'position' => 'bottom-right',
				'title'    => __( 'Excelente calificación', 'testimonios-wp' ),
			),
			is_array( $atts ) ? $atts : array(),
			'twp_badge'
		);

		return Renderer::render_trust_badge( $atts );
	}
}
