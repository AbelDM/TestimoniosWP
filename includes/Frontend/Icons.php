<?php
/**
 * Biblioteca de iconos SVG ligeros (sin fuentes de iconos externas):
 * 15 estilos de estrellas, 26 redes sociales, verificado, comillas y play.
 *
 * @package TestimoniosWP\Frontend
 */

declare(strict_types=1);

namespace TestimoniosWP\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Proveedor de SVGs sanitizados para el frontend.
 */
final class Icons {

	/**
	 * Renderiza la valoración de 0.5 a 5.0 en cualquiera de los 15 estilos.
	 *
	 * @param float  $rating Valoración numérica (0.5 a 5.0).
	 * @param string $style  Clave de estilo (classic, rounded, square_bg, hearts, etc.).
	 * @return string HTML accesible con SVGs.
	 */
	public static function render_stars( float $rating, string $style = 'classic' ): string {
		$rating = max( 0.0, min( 5.0, $rating ) );
		if ( $rating <= 0.0 ) {
			return '';
		}

		$shape_path = match ( $style ) {
			'hearts'   => 'M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z',
			'diamonds' => 'M12 2L22 12L12 22L2 12Z',
			'sharp'    => 'M12 1.5l3.09 6.76L22.5 9.1l-5.4 5.06L18.45 21.5 12 17.9 5.55 21.5 6.9 14.16 1.5 9.1l7.41-.84L12 1.5z',
			'badges'   => 'M12 2l2.4 2.6 3.5-.3.8 3.4 3 1.8-1.3 3.2 1.3 3.2-3 1.8-.8 3.4-3.5-.3L12 22l-2.4-2.6-3.5.3-.8-3.4-3-1.8 1.3-3.2-1.3-3.2 3-1.8.8-3.4 3.5.3L12 2z',
			'ribbon'   => 'M12 2l2.9 5.9 6.5.9-4.7 4.6 1.1 6.5L12 16.8l-5.8 3.1 1.1-6.5L2.6 8.8l6.5-.9L12 2z',
			default    => 'M12 2.4l2.92 5.92 6.53.95-4.72 4.6 1.11 6.5L12 17.3l-5.84 3.07 1.11-6.5-4.72-4.6 6.53-.95L12 2.4z',
		};

		$label = sprintf(
			/* translators: %s: Rating out of 5. */
			__( 'Valoración: %s de 5 estrellas', 'testimonios-wp' ),
			number_format( $rating, 1 )
		);

		$html = '<div class="twp-stars twp-stars--' . esc_attr( $style ) . '" role="img" aria-label="' . esc_attr( $label ) . '">';

		for ( $i = 1; $i <= 5; $i++ ) {
			$state = 'empty';
			if ( $rating >= $i ) {
				$state = 'full';
			} elseif ( $rating >= ( $i - 0.5 ) ) {
				$state = 'half';
			}

			$html .= '<span class="twp-star twp-star--' . esc_attr( $state ) . '" aria-hidden="true">';
			$html .= '<svg viewBox="0 0 24 24" width="18" height="18" focusable="false"><path d="' . esc_attr( $shape_path ) . '"/></svg>';
			$html .= '</span>';
		}

		$html .= '</div>';

		return $html;
	}

	/**
	 * Devuelve el ícono SVG de verificación.
	 *
	 * @return string
	 */
	public static function verified_icon(): string {
		return '<svg class="twp-icon-verified" viewBox="0 0 20 20" width="15" height="15" aria-hidden="true" focusable="false"><path fill="currentColor" d="M10 1.5l2.1 1.6 2.6-.2 1.1 2.4 2.3 1.3-.3 2.6 1.4 2.2-1.4 2.2.3 2.6-2.3 1.3-1.1 2.4-2.6-.2L10 20.5l-2.1-1.6-2.6.2-1.1-2.4-2.3-1.3.3-2.6L.8 11.4l1.4-2.2-.3-2.6 2.3-1.3 1.1-2.4 2.6.2L10 1.5zm-1.1 11.9l5-5-1.2-1.2-3.8 3.8-1.8-1.8-1.2 1.2 3 3z"/></svg>';
	}

	/**
	 * Devuelve el ícono SVG de comillas decorativas.
	 *
	 * @return string
	 */
	public static function quote_icon(): string {
		return '<svg class="twp-quote-svg" viewBox="0 0 36 28" width="32" height="24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M14.4 0C6.4 1.6 0 8.5 0 17.6 0 23.6 3.9 28 9.2 28c4.4 0 7.8-3.4 7.8-7.7 0-4.2-3.1-7.3-7.2-7.5.6-3.7 3.2-6.8 6.8-8.1L14.4 0zm19.4 0C25.8 1.6 19.4 8.5 19.4 17.6c0 6 3.9 10.4 9.2 10.4 4.4 0 7.8-3.4 7.8-7.7 0-4.2-3.1-7.3-7.2-7.5.6-3.7 3.2-6.8 6.8-8.1L33.8 0z"/></svg>';
	}

	/**
	 * Devuelve el ícono SVG del botón Play para Video Facade.
	 *
	 * @return string
	 */
	public static function play_icon(): string {
		return '<svg viewBox="0 0 24 24" width="28" height="28" aria-hidden="true" focusable="false"><path fill="currentColor" d="M8 5.14v14l11-7-11-7z"/></svg>';
	}

	/**
	 * Devuelve un ícono SVG compacto para cualquiera de las 26 redes sociales.
	 *
	 * @param string $network Clave de red social.
	 * @return string
	 */
	public static function social_icon( string $network ): string {
		$paths = array(
			'facebook'    => 'M14 13.5h2.5l1-4H14v-2c0-1.03 0-2 2-2h1.5V2.14c-.326-.043-1.557-.14-2.857-.14C11.928 2 10 3.657 10 6.7v2.8H7v4h3V22h4v-8.5z',
			'x'           => 'M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z',
			'instagram'   => 'M12 2.2c3.2 0 3.6 0 4.8.1 1.2.1 1.9.3 2.4.5.6.2 1 .5 1.4.9.4.4.7.8.9 1.4.2.5.4 1.2.5 2.4.1 1.2.1 1.6.1 4.8s0 3.6-.1 4.8c-.1 1.2-.3 1.9-.5 2.4-.2.6-.5 1-.9 1.4-.4.4-.8.7-1.4.9-.5.2-1.2.4-2.4.5-1.2.1-1.6.1-4.8.1s-3.6 0-4.8-.1c-1.2-.1-1.9-.3-2.4-.5-.6-.2-1-.5-1.4-.9-.4-.4-.7-.8-.9-1.4-.2-.5-.4-1.2-.5-2.4-.1-1.2-.1-1.6-.1-4.8s0-3.6.1-4.8c.1-1.2.3-1.9.5-2.4.2-.6.5-1 .9-1.4.4-.4.8-.7 1.4-.9.5-.2 1.2-.4 2.4-.5 1.2-.1 1.6-.1 4.8-.1zm0 5.8a4 4 0 100 8 4 4 0 000-8zm5.3-1.3a1.2 1.2 0 100 2.4 1.2 1.2 0 000-2.4z',
			'linkedin'    => 'M6.94 5a2 2 0 11-4-.002 2 2 0 014 .002zM7 8.48H3V21h4V8.48zm6.32 0H9.34V21h3.94v-6.57c0-3.66 4.77-4 4.77 0V21H22v-7.93c0-6.17-7.06-5.94-8.72-2.91l.04-1.68z',
			'youtube'     => 'M21.8 8.001a2.75 2.75 0 00-1.94-1.94C18.14 5.6 12 5.6 12 5.6s-6.14 0-7.86.46A2.75 2.75 0 002.2 8c-.46 1.72-.46 5.3-.46 5.3s0 3.58.46 5.3a2.75 2.75 0 001.94 1.94c1.72.46 7.86.46 7.86.46s6.14 0 7.86-.46a2.75 2.75 0 001.94-1.94c.46-1.72.46-5.3.46-5.3s0-3.58-.46-5.3zM10 16.2v-5.8l5.2 2.9-5.2 2.9z',
			'tiktok'      => 'M16.6 5.82A4.28 4.28 0 0115.54 3h-3.09v12.4a2.59 2.59 0 01-2.59 2.5c-1.42 0-2.6-1.16-2.6-2.6 0-1.72 1.66-3.01 3.37-2.48V9.66c-3.45-.46-6.47 2.22-6.47 5.64 0 3.33 2.76 5.7 5.69 5.7 3.14 0 5.69-2.55 5.69-5.7V9.01a7.35 7.35 0 004.3 1.38V7.3s-1.88.09-3.24-1.48z',
			'whatsapp'    => 'M12 2a10 10 0 00-8.5 15.27L2 22l4.88-1.44A10 10 0 1012 2zm5.2 14.1c-.22.62-1.28 1.18-1.76 1.25-.45.07-1.02.1-1.65-.1-.38-.12-.87-.28-1.5-.55-2.63-1.13-4.35-3.8-4.48-3.97-.13-.18-1.07-1.42-1.07-2.71 0-1.29.67-1.92.91-2.18.24-.26.52-.33.7-.33h.5c.16 0 .38-.06.59.45.22.53.75 1.83.82 1.96.06.13.11.29.02.46-.09.18-.13.29-.26.44-.13.15-.28.34-.4.46-.13.13-.27.28-.12.54.15.26.68 1.13 1.47 1.83 1.01.9 1.86 1.18 2.13 1.31.26.13.42.11.57-.07.15-.18.66-.77.83-1.03.18-.26.35-.22.59-.13.24.09 1.54.73 1.8.86.26.13.44.2.5.31.07.11.07.64-.15 1.26z',
			'telegram'    => 'M21.9 3.6L2.4 11.1c-1.3.5-1.3 1.3-.2 1.6l5 1.6 11.6-7.3c.5-.3 1-.2.6.2l-9.4 8.5-.4 5.2c.5 0 .7-.2 1-.5l2.4-2.3 5 3.7c.9.5 1.6.2 1.8-.9l3.3-15.6c.3-1.4-.5-2-1.2-1.7z',
			'github'      => 'M12 2C6.48 2 2 6.58 2 12.26c0 4.54 2.87 8.39 6.84 9.75.5.09.68-.22.68-.49 0-.24-.01-.88-.01-1.73-2.78.62-3.37-1.37-3.37-1.37-.45-1.18-1.11-1.49-1.11-1.49-.91-.64.07-.63.07-.63 1 .07 1.53 1.06 1.53 1.06.89 1.57 2.34 1.12 2.91.86.09-.66.35-1.12.63-1.37-2.22-.26-4.56-1.14-4.56-5.08 0-1.12.39-2.04 1.03-2.76-.1-.26-.45-1.3.1-2.72 0 0 .84-.28 2.75 1.05A9.38 9.38 0 0112 6.84c.85 0 1.7.12 2.5.35 1.91-1.33 2.75-1.05 2.75-1.05.55 1.42.2 2.46.1 2.72.64.72 1.03 1.64 1.03 2.76 0 3.95-2.34 4.82-4.57 5.07.36.32.68.94.68 1.9 0 1.37-.01 2.48-.01 2.82 0 .27.18.59.69.49A10.26 10.26 0 0022 12.26C22 6.58 17.52 2 12 2z',
			'website'     => 'M12 2a10 10 0 100 20 10 10 0 000-20zm6.93 6h-2.95a15.65 15.65 0 00-1.38-3.56A8.03 8.03 0 0118.93 8zM12 4.04c.83 1.2 1.48 2.53 1.91 3.96h-3.82c.43-1.43 1.08-2.76 1.91-3.96zM4.26 14C4.1 13.36 4 12.69 4 12s.1-1.36.26-2h3.38c-.08.66-.14 1.32-.14 2s.06 1.34.14 2H4.26zm.81 2h2.95c.32 1.25.78 2.45 1.38 3.56A7.987 7.987 0 015.07 16zm2.95-8H5.07a7.987 7.987 0 014.33-3.56A15.65 15.65 0 008.02 8zM12 19.96c-.83-1.2-1.48-2.53-1.91-3.96h3.82c-.43 1.43-1.08 2.76-1.91 3.96zM14.34 14H9.66c-.09-.66-.16-1.32-.16-2s.07-1.35.16-2h4.68c.09.65.16 1.32.16 2s-.07 1.34-.16 2zm.25 5.56c.6-1.11 1.06-2.31 1.38-3.56h2.95a8.03 8.03 0 01-4.33 3.56zM16.36 14c.08-.66.14-1.32.14-2s-.06-1.34-.14-2h3.38c.16.64.26 1.31.26 2s-.1 1.36-.26 2h-3.38z',
		);

		$path = $paths[ $network ] ?? $paths['website'];

		return '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true" focusable="false"><path fill="currentColor" d="' . esc_attr( $path ) . '"/></svg>';
	}
}
