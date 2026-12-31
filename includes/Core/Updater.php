<?php
/**
 * Actualizador automático nativo vía GitHub Releases (info.json).
 *
 * Sin librerías externas: se integra con update_plugins, plugins_api,
 * utiliza wp_safe_remote_get() con caché en transient y botón manual
 * "Buscar actualizaciones ahora" en los ajustes.
 *
 * @package TestimoniosWP\Core
 */

declare(strict_types=1);

namespace TestimoniosWP\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gestor de actualizaciones desde GitHub.
 */
final class Updater {

	/**
	 * Clave del transient para almacenar la respuesta de info.json.
	 */
	public const CACHE_KEY = 'testwp_github_update_info';

	/**
	 * Duración de caché en segundos (12 horas).
	 */
	private const CACHE_TTL = 43200;

	/**
	 * Slug del plugin.
	 */
	private const SLUG = 'testimonios-wp';

	/**
	 * Registra los filtros y acciones de actualización.
	 */
	public function register(): void {
		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'inject_update' ) );
		add_filter( 'plugins_api', array( $this, 'plugin_info_modal' ), 20, 3 );
		add_action( 'upgrader_process_complete', array( $this, 'purge_cache_after_upgrade' ), 10, 2 );
		add_action( 'admin_post_testwp_check_updates', array( $this, 'handle_manual_check' ) );
		add_filter( 'plugin_action_links_' . TESTWP_PLUGIN_BASENAME, array( $this, 'add_plugin_action_links' ) );
	}

	/**
	 * Añade el enlace "Buscar actualizaciones" y "Ajustes" directamente en la lista de Plugins.
	 *
	 * @param mixed $links Enlaces actuales del plugin.
	 * @return mixed
	 */
	public function add_plugin_action_links( mixed $links ): mixed {
		if ( ! is_array( $links ) ) {
			return $links;
		}

		$check_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=testwp_check_updates' ),
			'testwp_check_updates_action'
		);

		$settings_url = admin_url( 'admin.php?page=testwp-settings' );

		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( $check_url ), esc_html__( 'Buscar actualizaciones', 'testimonios-wp' ) ),
			sprintf( '<a href="%s">%s</a>', esc_url( $settings_url ), esc_html__( 'Ajustes', 'testimonios-wp' ) )
		);

		return $links;
	}

	/**
	 * Obtiene la URL configurada para info.json validando protocolo HTTPS.
	 *
	 * @return string
	 */
	public function get_info_url(): string {
		$settings = get_option( 'testwp_settings', array() );
		$url      = is_array( $settings ) ? (string) ( $settings['github_info_url'] ?? '' ) : '';
		$url      = trim( $url );

		if ( '' === $url ) {
			return '';
		}

		$validated = wp_http_validate_url( $url );
		if ( false === $validated || ! str_starts_with( strtolower( $validated ), 'https://' ) ) {
			return '';
		}

		return $validated;
	}

	/**
	 * Consulta el archivo remoto info.json usando wp_safe_remote_get() con caché.
	 *
	 * @param bool $force_refresh Si es true, omite la caché del transient.
	 * @return array<string, mixed>|null Datos decodificados o null si falla.
	 */
	public function fetch_remote_info( bool $force_refresh = false ): ?array {
		if ( ! $force_refresh ) {
			$cached = get_transient( self::CACHE_KEY );
			if ( is_array( $cached ) ) {
				return $cached;
			}
			if ( 'error' === $cached ) {
				return null;
			}
		}

		$url = $this->get_info_url();
		if ( '' === $url ) {
			return null;
		}

		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout' => 10,
				'headers' => array(
					'Accept'     => 'application/json',
					'User-Agent' => 'TestimoniosWP/' . TESTWP_VERSION . '; ' . home_url( '/' ),
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			set_transient( self::CACHE_KEY, 'error', 900 );
			return null;
		}

		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || empty( $data['version'] ) || empty( $data['download_url'] ) ) {
			set_transient( self::CACHE_KEY, 'error', 900 );
			return null;
		}

		$download_url = wp_http_validate_url( (string) $data['download_url'] );
		if ( false === $download_url || ! str_starts_with( strtolower( $download_url ), 'https://' ) ) {
			return null;
		}

		$normalized = array(
			'name'           => sanitize_text_field( (string) ( $data['name'] ?? 'TestimoniosWP' ) ),
			'slug'           => self::SLUG,
			'version'        => sanitize_text_field( (string) $data['version'] ),
			'author'         => sanitize_text_field( (string) ( $data['author'] ?? 'Abel Daza' ) ),
			'author_profile' => esc_url_raw( (string) ( $data['author_profile'] ?? TESTESTWP_SUPPORT_WHATSAPP_URL ) ),
			'homepage'       => esc_url_raw( (string) ( $data['homepage'] ?? 'https://github.com/AbelDM/TestimoniosWP' ) ),
			'download_url'   => $download_url,
			'requires'       => sanitize_text_field( (string) ( $data['requires'] ?? '6.5' ) ),
			'tested'         => sanitize_text_field( (string) ( $data['tested'] ?? get_bloginfo( 'version' ) ) ),
			'requires_php'   => sanitize_text_field( (string) ( $data['requires_php'] ?? '8.1' ) ),
			'last_updated'   => sanitize_text_field( (string) ( $data['last_updated'] ?? '' ) ),
			'sections'       => array(
				'description'  => wp_kses_post( (string) ( $data['sections']['description'] ?? '' ) ),
				'installation' => wp_kses_post( (string) ( $data['sections']['installation'] ?? '' ) ),
				'changelog'    => wp_kses_post( (string) ( $data['sections']['changelog'] ?? '' ) ),
			),
			'banners'        => array(
				'low'  => esc_url_raw( (string) ( $data['banners']['low'] ?? '' ) ),
				'high' => esc_url_raw( (string) ( $data['banners']['high'] ?? '' ) ),
			),
			'icons'          => array(
				'svg' => TESTWP_PLUGIN_URL . 'assets/images/icon-128x128.svg',
				'1x'  => TESTWP_PLUGIN_URL . 'assets/images/icon-128x128.svg',
				'2x'  => TESTWP_PLUGIN_URL . 'assets/images/icon-128x128.svg',
			),
		);

		set_transient( self::CACHE_KEY, $normalized, self::CACHE_TTL );

		return $normalized;
	}

	/**
	 * Inyecta la actualización disponible en el transient update_plugins de WordPress.
	 *
	 * @param mixed $transient Objeto transient de actualizaciones de plugins.
	 * @return mixed
	 */
	public function inject_update( mixed $transient ): mixed {
		if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
			return $transient;
		}

		$remote = $this->fetch_remote_info( false );
		if ( null === $remote ) {
			return $transient;
		}

		$meets_wp  = version_compare( get_bloginfo( 'version' ), (string) $remote['requires'], '>=' );
		$meets_php = version_compare( PHP_VERSION, (string) $remote['requires_php'], '>=' );

		if ( $meets_wp && $meets_php && version_compare( TESTWP_VERSION, (string) $remote['version'], '<' ) ) {
			$plugin_obj               = new \stdClass();
			$plugin_obj->slug         = self::SLUG;
			$plugin_obj->plugin       = TESTWP_PLUGIN_BASENAME;
			$plugin_obj->new_version  = (string) $remote['version'];
			$plugin_obj->url          = (string) $remote['homepage'];
			$plugin_obj->package      = (string) $remote['download_url'];
			$plugin_obj->tested       = (string) $remote['tested'];
			$plugin_obj->requires_php = (string) $remote['requires_php'];
			$plugin_obj->icons        = $remote['icons'];

			$transient->response[ TESTWP_PLUGIN_BASENAME ] = $plugin_obj;
		} else {
			$no_update               = new \stdClass();
			$no_update->slug         = self::SLUG;
			$no_update->plugin       = TESTWP_PLUGIN_BASENAME;
			$no_update->new_version  = TESTWP_VERSION;
			$no_update->url          = (string) $remote['homepage'];
			$no_update->package      = '';
			$no_update->tested       = (string) $remote['tested'];
			$no_update->requires_php = (string) $remote['requires_php'];

			$transient->no_update[ TESTWP_PLUGIN_BASENAME ] = $no_update;
		}

		return $transient;
	}

	/**
	 * Proporciona los datos del modal "Ver detalles de la versión" (plugins_api).
	 *
	 * @param mixed $result Resultado actual.
	 * @param mixed $action Acción solicitada.
	 * @param mixed $args   Argumentos de la solicitud.
	 * @return mixed
	 */
	public function plugin_info_modal( mixed $result, mixed $action, mixed $args ): mixed {
		if ( 'plugin_information' !== (string) $action ) {
			return $result;
		}

		if ( ! is_object( $args ) || empty( $args->slug ) || self::SLUG !== (string) $args->slug ) {
			return $result;
		}

		$remote = $this->fetch_remote_info( false );
		if ( null === $remote ) {
			return $result;
		}

		$info                 = new \stdClass();
		$info->name           = $remote['name'];
		$info->slug           = $remote['slug'];
		$info->version        = $remote['version'];
		$info->author         = sprintf( '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>', esc_url( $remote['author_profile'] ), esc_html( $remote['author'] ) );
		$info->homepage       = $remote['homepage'];
		$info->requires       = $remote['requires'];
		$info->tested         = $remote['tested'];
		$info->requires_php   = $remote['requires_php'];
		$info->last_updated   = $remote['last_updated'];
		$info->download_link  = $remote['download_url'];
		$info->sections       = $remote['sections'];
		$info->banners        = array_filter( $remote['banners'] );
		$info->icons          = $remote['icons'];

		return $info;
	}

	/**
	 * Limpia la caché de actualizaciones tras completar una actualización del plugin.
	 *
	 * @param mixed $upgrader Instancia del actualizador.
	 * @param mixed $options  Detalles de la actualización.
	 */
	public function purge_cache_after_upgrade( mixed $upgrader, mixed $options = array() ): void {
		if ( is_array( $options ) && 'update' === ( $options['action'] ?? '' ) && 'plugin' === ( $options['type'] ?? '' ) ) {
			delete_transient( self::CACHE_KEY );
		}
	}

	/**
	 * Maneja el botón manual "Buscar actualizaciones ahora" en la página de ajustes.
	 */
	public function handle_manual_check(): void {
		Security::verify_admin_action( 'testwp_check_updates_action', '_wpnonce', 'update_plugins' );

		delete_transient( self::CACHE_KEY );
		delete_site_transient( 'update_plugins' );

		$remote = $this->fetch_remote_info( true );
		$status = 'error';
		$ver    = TESTWP_VERSION;

		if ( is_array( $remote ) ) {
			$ver = (string) $remote['version'];
			if ( version_compare( TESTWP_VERSION, $ver, '<' ) ) {
				$status = 'available';
			} else {
				$status = 'up_to_date';
			}
		}

		// Refrescar el listado nativo de WordPress.
		wp_update_plugins();

		$redirect_url = add_query_arg(
			array(
				'page'              => 'testwp-settings',
				'tab'               => 'updates',
				'twp_update_status' => $status,
				'twp_remote_ver'    => rawurlencode( $ver ),
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $redirect_url );
		exit;
	}
}
