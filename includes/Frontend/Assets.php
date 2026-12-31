<?php
/**
 * Gestión condicional de assets de frontend (Vanilla ES6+ y CSS moderno, CERO jQuery).
 *
 * @package TestimoniosWP\Frontend
 */

declare(strict_types=1);

namespace TestimoniosWP\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registra y encola assets únicamente cuando se utilizan en la página.
 */
final class Assets {

	/**
	 * Fuentes Google ya encoladas para evitar duplicados.
	 *
	 * @var array<string, bool>
	 */
	private static array $enqueued_fonts = array();

	/**
	 * Registra los hooks de registro de scripts/estilos.
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	/**
	 * Registra (sin encolar todavía) el CSS y JS del frontend.
	 */
	public function register_assets(): void {
		wp_register_style(
			'twp-frontend',
			TWP_PLUGIN_URL . 'assets/css/frontend.css',
			array(),
			TWP_VERSION
		);

		wp_register_script(
			'twp-frontend',
			TWP_PLUGIN_URL . 'assets/js/frontend.js',
			array(), // CERO jQuery.
			TWP_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_localize_script(
			'twp-frontend',
			'twpFrontendData',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'twp_frontend_ajax' ),
				'i18n'    => array(
					'loading'    => __( 'Cargando...', 'testimonios-wp' ),
					'loadMore'   => __( 'Cargar más', 'testimonios-wp' ),
					'readMore'   => __( 'Leer más', 'testimonios-wp' ),
					'readLess'   => __( 'Leer menos', 'testimonios-wp' ),
					'close'      => __( 'Cerrar', 'testimonios-wp' ),
					'noResults'  => __( 'No se encontraron testimonios que coincidan con tu búsqueda.', 'testimonios-wp' ),
					'error'      => __( 'Ocurrió un error al cargar los testimonios.', 'testimonios-wp' ),
				),
			)
		);
	}

	/**
	 * Encola los assets del frontend y opcionalmente una Google Font.
	 *
	 * @param string $google_font Nombre de la Google Font o vacío.
	 */
	public static function enqueue( string $google_font = '' ): void {
		wp_enqueue_style( 'twp-frontend' );
		wp_enqueue_script( 'twp-frontend' );

		$google_font = trim( $google_font );
		if ( '' !== $google_font && ! isset( self::$enqueued_fonts[ $google_font ] ) ) {
			self::$enqueued_fonts[ $google_font ] = true;
			$family = str_replace( ' ', '+', $google_font ) . ':wght@400;500;600;700';
			$handle = 'twp-gfont-' . sanitize_key( $google_font );
			wp_enqueue_style(
				$handle,
				'https://fonts.googleapis.com/css2?family=' . rawurlencode( $family ) . '&display=swap',
				array(),
				null
			);
		}
	}
}
