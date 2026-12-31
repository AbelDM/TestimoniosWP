<?php
/**
 * Internacionalización del plugin TestimoniosWP.
 *
 * @package TestimoniosWP\Core
 */

declare(strict_types=1);

namespace TestimoniosWP\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Carga el textdomain del plugin.
 */
final class I18n {

	/**
	 * Registra los hooks de internacionalización.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'load_textdomain' ), 0 );
	}

	/**
	 * Carga archivos de traducción desde /languages.
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain(
			'testimonios-wp',
			false,
			dirname( TESTWP_PLUGIN_BASENAME ) . '/languages'
		);
	}
}
