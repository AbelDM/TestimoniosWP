<?php
/**
 * Video Facade (Lazy Load) para YouTube, Vimeo y videos MP4/WebM locales/grabados.
 *
 * Renderiza únicamente una miniatura ligera + botón Play y difiere la carga del
 * iframe/reproductor hasta que el usuario hace clic (modo inline o Popup/Lightbox).
 *
 * @package TestimoniosWP\Frontend
 */

declare(strict_types=1);

namespace TestimoniosWP\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Generador de fachadas ligeras de video.
 */
final class VideoFacade {

	/**
	 * Analiza una URL de video y devuelve proveedor, URL de embed segura y poster por defecto.
	 *
	 * @param string $url            URL del video.
	 * @param string $source_hint    Sugerencia del admin ('auto', 'youtube', 'vimeo', 'self').
	 * @param string $custom_poster  Miniatura personalizada opcional.
	 * @return array{provider: string, embed_url: string, poster: string}|null
	 */
	public static function parse( string $url, string $source_hint = 'auto', string $custom_poster = '' ): ?array {
		$url = trim( $url );
		if ( '' === $url ) {
			return null;
		}

		// YouTube.
		if ( 'youtube' === $source_hint || ( 'auto' === $source_hint && ( str_contains( $url, 'youtube.com' ) || str_contains( $url, 'youtu.be' ) ) ) ) {
			if ( preg_match( '/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/', $url, $m ) === 1 ) {
				$yt_id = $m[1];
				return array(
					'provider'  => 'youtube',
					'embed_url' => 'https://www.youtube-nocookie.com/embed/' . $yt_id . '?autoplay=1&rel=0',
					'poster'    => '' !== $custom_poster ? $custom_poster : 'https://i.ytimg.com/vi/' . $yt_id . '/hqdefault.jpg',
				);
			}
		}

		// Vimeo.
		if ( 'vimeo' === $source_hint || ( 'auto' === $source_hint && str_contains( $url, 'vimeo.com' ) ) ) {
			if ( preg_match( '/vimeo\.com\/(?:video\/)?(\d+)/', $url, $m ) === 1 ) {
				$vm_id = $m[1];
				return array(
					'provider'  => 'vimeo',
					'embed_url' => 'https://player.vimeo.com/video/' . $vm_id . '?autoplay=1&dnt=1',
					'poster'    => $custom_poster,
				);
			}
		}

		// Archivo local/remoto MP4 o WebM.
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$ext  = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		if ( 'self' === $source_hint || in_array( $ext, array( 'mp4', 'webm' ), true ) ) {
			return array(
				'provider'  => 'self',
				'embed_url' => $url,
				'poster'    => $custom_poster,
			);
		}

		return null;
	}

	/**
	 * Renderiza el HTML de la fachada de video sin cargar ningún iframe ni stream inicial.
	 *
	 * @param string $url           URL del video.
	 * @param string $source_hint   Sugerencia de fuente.
	 * @param string $custom_poster Poster personalizado.
	 * @param string $open_mode     'popup' o 'inline'.
	 * @param string $alt_label     Texto accesible para la miniatura/botón.
	 * @return string
	 */
	public static function render( string $url, string $source_hint = 'auto', string $custom_poster = '', string $open_mode = 'popup', string $alt_label = '' ): string {
		$parsed = self::parse( $url, $source_hint, $custom_poster );
		if ( null === $parsed ) {
			return '';
		}

		$mode  = 'inline' === $open_mode ? 'inline' : 'popup';
		$label = '' !== $alt_label
			? sprintf( /* translators: %s: Author name. */ __( 'Reproducir video testimonio de %s', 'testimonios-wp' ), $alt_label )
			: __( 'Reproducir video testimonio', 'testimonios-wp' );

		ob_start();
		?>
		<div class="twp-video-facade"
			data-twp-video-facade
			data-provider="<?php echo esc_attr( $parsed['provider'] ); ?>"
			data-embed-url="<?php echo esc_url( $parsed['embed_url'] ); ?>"
			data-open-mode="<?php echo esc_attr( $mode ); ?>">
			<?php if ( '' !== $parsed['poster'] ) : ?>
				<img src="<?php echo esc_url( $parsed['poster'] ); ?>" alt="<?php echo esc_attr( $label ); ?>" loading="lazy" decoding="async" class="twp-video-facade__poster" />
			<?php else : ?>
				<div class="twp-video-facade__placeholder" aria-hidden="true"></div>
			<?php endif; ?>
			<button type="button" class="twp-video-facade__play" aria-label="<?php echo esc_attr( $label ); ?>">
				<?php echo Icons::play_icon(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</button>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
