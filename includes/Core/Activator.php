<?php
/**
 * Rutinas de activación de TestimoniosWP.
 *
 * Inicia completamente limpio: NO inserta testimonios falsos ni datos inventados.
 *
 * @package TestimoniosWP\Core
 */

declare(strict_types=1);

namespace TestimoniosWP\Core;

use TestimoniosWP\Admin\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activador del plugin con soporte Multisite.
 */
final class Activator {

	/**
	 * Ejecuta la activación del plugin.
	 *
	 * @param mixed $network_wide Si se activa a nivel de red en Multisite.
	 */
	public static function activate( mixed $network_wide = false ): void {
		try {
			$is_network = (bool) $network_wide;
			if ( is_multisite() && $is_network ) {
				$site_ids = get_sites( array( 'fields' => 'ids' ) );
				foreach ( $site_ids as $site_id ) {
					switch_to_blog( (int) $site_id );
					self::activate_single_site();
					restore_current_blog();
				}
				return;
			}

			self::activate_single_site();
		} catch ( \Throwable $e ) {
			set_transient( 'testwp_activation_error', $e->getMessage() . ' in ' . basename( $e->getFile() ) . ':' . $e->getLine(), 300 );
		}
	}

	/**
	 * Inicializa opciones por defecto y programa el refresco de rewrite rules.
	 */
	private static function activate_single_site(): void {
		$defaults = self::get_default_settings();
		$current  = get_option( 'testwp_settings', array() );

		if ( ! is_array( $current ) ) {
			$current = array();
		}

		update_option( 'testwp_settings', array_merge( $defaults, $current ) );
		update_option( 'testwp_version', TESTWP_VERSION );
		update_option( 'testwp_flush_rewrite_rules', '1' );
	}

	/**
	 * Devuelve la configuración por defecto del plugin.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_settings(): array {
		return array(
			// Moderación y flujo de reseñas.
			'default_submission_status' => 'pending',
			'auto_publish_min_rating'   => 0.0, // 0 = desactivado; 4.0 o 5.0 para auto-publicar.
			'verified_label'            => 'Cliente Verificado',
			'default_avatar_url'        => '',
			// Seguridad y Anti-Spam.
			'enable_honeypot'           => true,
			'rate_limit_max_requests'   => 5,
			'rate_limit_window_seconds' => 3600,
			'captcha_provider'          => 'none', // none | recaptcha_v2 | recaptcha_v3 | turnstile.
			'captcha_site_key'          => '',
			'captcha_secret_key_enc'    => '',
			'recaptcha_v3_threshold'    => 0.5,
			// Límites de carga de archivos.
			'max_image_size_mb'         => 5,
			'max_video_size_mb'         => 30,
			'max_video_duration_sec'    => 90,
			// SEO y Rendimiento.
			'enable_schema_jsonld'      => true,
			'avoid_duplicate_schema'    => true,
			'enable_cache'              => true,
			'cache_ttl_seconds'         => 3600,
			// Actualizaciones GitHub.
			'github_info_url'           => 'https://raw.githubusercontent.com/AbelDM/wp-plugins-updates/main/testimonios-wp/info.json',
			// Desinstalación.
			'delete_data_on_uninstall'  => false,
		);
	}
}
