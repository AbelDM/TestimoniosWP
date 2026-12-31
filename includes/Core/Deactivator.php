<?php
/**
 * Rutinas de desactivación de TestimoniosWP.
 *
 * @package TestimoniosWP\Core
 */

declare(strict_types=1);

namespace TestimoniosWP\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Desactivador del plugin.
 */
final class Deactivator {

	/**
	 * Limpia transients temporales y reglas de reescritura sin borrar contenido del usuario.
	 *
	 * @param bool $network_wide Si se desactiva a nivel de red en Multisite.
	 */
	public static function deactivate( bool $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			$site_ids = get_sites( array( 'fields' => 'ids' ) );
			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::deactivate_single_site();
				restore_current_blog();
			}
			return;
		}

		self::deactivate_single_site();
	}

	/**
	 * Limpia caché temporal del sitio actual.
	 */
	private static function deactivate_single_site(): void {
		delete_transient( Updater::CACHE_KEY );
		flush_rewrite_rules();
	}
}
