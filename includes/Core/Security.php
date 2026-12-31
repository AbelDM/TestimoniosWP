<?php
/**
 * Módulo de Seguridad Zero-Trust para TestimoniosWP.
 *
 * Proporciona cifrado AES-256-GCM/CBC para claves API, protección CSV Injection,
 * Rate Limiting por IP, Honeypot, verificación de reCAPTCHA v2/v3 y Cloudflare Turnstile,
 * validación estricta de archivos (MIME real + extensión), firmado HMAC-SHA256 y helpers de permisos/nonces.
 *
 * @package TestimoniosWP\Core
 */

declare(strict_types=1);

namespace TestimoniosWP\Core;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Utilidades de seguridad centralizadas.
 */
final class Security {

	/**
	 * Prefijo de texto cifrado con AES-256-GCM.
	 */
	private const CIPHER_PREFIX_GCM = 'twp_gcm:';

	/**
	 * Prefijo de texto cifrado con AES-256-CBC + HMAC-SHA256.
	 */
	private const CIPHER_PREFIX_CBC = 'twp_cbc:';

	/**
	 * Extensiones y tipos MIME estrictamente permitidos para imágenes.
	 *
	 * @var array<string, list<string>>
	 */
	public const ALLOWED_IMAGE_TYPES = array(
		'jpg'  => array( 'image/jpeg' ),
		'jpeg' => array( 'image/jpeg' ),
		'png'  => array( 'image/png' ),
		'webp' => array( 'image/webp' ),
	);

	/**
	 * Extensiones y tipos MIME estrictamente permitidos para videos.
	 *
	 * @var array<string, list<string>>
	 */
	public const ALLOWED_VIDEO_TYPES = array(
		'mp4'  => array( 'video/mp4', 'application/octet-stream' ),
		'webm' => array( 'video/webm', 'audio/webm' ),
	);

	/**
	 * Deriva una clave simétrica binaria de 32 bytes usando las claves seguras de WordPress.
	 *
	 * @param string $context Contexto de derivación (por ejemplo 'encryption' o 'hmac').
	 * @return string Clave binaria de 32 bytes.
	 */
	private static function derive_key( string $context = 'encryption' ): string {
		$auth_key        = defined( 'AUTH_KEY' ) ? (string) AUTH_KEY : '';
		$secure_auth_key = defined( 'SECURE_AUTH_KEY' ) ? (string) SECURE_AUTH_KEY : '';
		$salt            = defined( 'LOGGED_IN_SALT' ) ? (string) LOGGED_IN_SALT : '';
		$ikm             = $auth_key . '|' . $secure_auth_key . '|' . $salt . '|' . ABSPATH;

		if ( function_exists( 'hash_hkdf' ) ) {
			return hash_hkdf( 'sha256', $ikm, 32, 'testimonios-wp:' . $context );
		}

		return hash( 'sha256', 'testimonios-wp:' . $context . ':' . $ikm, true );
	}

	/**
	 * Cifra un secreto (como API Keys de IA o Turnstile/reCAPTCHA) usando AES-256-GCM
	 * con respaldo autenticado AES-256-CBC + HMAC-SHA256.
	 *
	 * @param string $plaintext Texto plano a cifrar.
	 * @return string Cadena codificada en base64 con prefijo de algoritmo, o vacío si falla.
	 */
	public static function encrypt( string $plaintext ): string {
		if ( '' === $plaintext ) {
			return '';
		}

		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return '';
		}

		$key     = self::derive_key( 'encryption' );
		$ciphers = array_map( 'strtolower', openssl_get_cipher_methods() );

		if ( in_array( 'aes-256-gcm', $ciphers, true ) ) {
			$iv         = random_bytes( 12 );
			$tag        = '';
			$ciphertext = openssl_encrypt( $plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16 );

			if ( false !== $ciphertext && '' !== $tag ) {
				return self::CIPHER_PREFIX_GCM . base64_encode( $iv . $tag . $ciphertext );
			}
		}

		if ( in_array( 'aes-256-cbc', $ciphers, true ) ) {
			$iv         = random_bytes( 16 );
			$ciphertext = openssl_encrypt( $plaintext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );

			if ( false !== $ciphertext ) {
				$hmac_key = self::derive_key( 'hmac' );
				$mac      = hash_hmac( 'sha256', $iv . $ciphertext, $hmac_key, true );
				return self::CIPHER_PREFIX_CBC . base64_encode( $iv . $mac . $ciphertext );
			}
		}

		return '';
	}

	/**
	 * Descifra un secreto previamente cifrado con Security::encrypt().
	 *
	 * @param string $encoded Valor almacenado en base de datos.
	 * @return string Texto plano o cadena vacía si falla la verificación.
	 */
	public static function decrypt( string $encoded ): string {
		if ( '' === $encoded || ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}

		$key = self::derive_key( 'encryption' );

		if ( str_starts_with( $encoded, self::CIPHER_PREFIX_GCM ) ) {
			$raw = base64_decode( substr( $encoded, strlen( self::CIPHER_PREFIX_GCM ) ), true );
			if ( false === $raw || strlen( $raw ) <= 28 ) {
				return '';
			}

			$iv         = substr( $raw, 0, 12 );
			$tag        = substr( $raw, 12, 16 );
			$ciphertext = substr( $raw, 28 );
			$plaintext  = openssl_decrypt( $ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );

			return false === $plaintext ? '' : $plaintext;
		}

		if ( str_starts_with( $encoded, self::CIPHER_PREFIX_CBC ) ) {
			$raw = base64_decode( substr( $encoded, strlen( self::CIPHER_PREFIX_CBC ) ), true );
			if ( false === $raw || strlen( $raw ) <= 48 ) {
				return '';
			}

			$iv         = substr( $raw, 0, 16 );
			$mac        = substr( $raw, 16, 32 );
			$ciphertext = substr( $raw, 48 );
			$hmac_key   = self::derive_key( 'hmac' );
			$expected   = hash_hmac( 'sha256', $iv . $ciphertext, $hmac_key, true );

			if ( ! hash_equals( $expected, $mac ) ) {
				return '';
			}

			$plaintext = openssl_decrypt( $ciphertext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );

			return false === $plaintext ? '' : $plaintext;
		}

		return '';
	}

	/**
	 * Neutraliza celdas peligrosas contra CSV Injection (Formula Injection).
	 *
	 * @param string|int|float|null $value Valor de la celda.
	 * @return string Valor seguro para exportar en CSV.
	 */
	public static function sanitize_csv_cell( string|int|float|null $value ): string {
		$string = (string) ( $value ?? '' );
		if ( '' === $string ) {
			return '';
		}

		$first_char = $string[0];
		if ( in_array( $first_char, array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $string;
		}

		// También neutralizar si hay saltos de línea seguidos de prefijos peligrosos.
		if ( preg_match( '/^[\s]*[=+\-@]/u', $string ) === 1 ) {
			return "'" . $string;
		}

		return $string;
	}

	/**
	 * Deserializa de forma segura prohibiendo instanciación de clases (previene Object Injection).
	 *
	 * @param string $data Cadena serializada.
	 * @return mixed Valor deserializado o false en caso de error.
	 */
	public static function safe_unserialize( string $data ): mixed {
		if ( ! is_serialized( $data ) ) {
			return $data;
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
		return @unserialize( trim( $data ), array( 'allowed_classes' => false ) );
	}

	/**
	 * Obtiene la dirección IP del cliente de forma segura.
	 *
	 * @return string Dirección IP validada o '0.0.0.0'.
	 */
	public static function get_client_ip(): string {
		$remote_addr = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$validated   = filter_var( $remote_addr, FILTER_VALIDATE_IP );

		return is_string( $validated ) ? $validated : '0.0.0.0';
	}

	/**
	 * Aplica Rate Limiting por IP usando transients de WordPress.
	 *
	 * @param string $action         Identificador de acción (ej. 'form_submit', 'ajax_search').
	 * @param int    $max_requests   Número máximo de solicitudes permitidas en la ventana.
	 * @param int    $window_seconds Duración de la ventana en segundos.
	 * @return bool True si la solicitud está permitida, false si excede el límite.
	 */
	public static function check_rate_limit( string $action, int $max_requests = 5, int $window_seconds = 3600 ): bool {
		$max_requests   = max( 1, $max_requests );
		$window_seconds = max( 10, $window_seconds );
		$ip_hash        = hash( 'sha256', self::get_client_ip() . '|' . $action );
		$transient_key  = 'twp_rl_' . substr( $ip_hash, 0, 32 );
		$current_count  = (int) get_transient( $transient_key );

		if ( $current_count >= $max_requests ) {
			return false;
		}

		set_transient( $transient_key, $current_count + 1, $window_seconds );
		return true;
	}

	/**
	 * Verifica el campo Honeypot anti-spam.
	 *
	 * @param array<string, mixed> $request_data Datos enviados por POST.
	 * @param string               $field_name   Nombre del campo trampa.
	 * @return bool True si es legítimo (campo vacío), false si es bot.
	 */
	public static function verify_honeypot( array $request_data, string $field_name = 'twp_website_hp' ): bool {
		if ( ! isset( $request_data[ $field_name ] ) ) {
			return true;
		}

		return '' === trim( (string) $request_data[ $field_name ] );
	}

	/**
	 * Verifica Google reCAPTCHA v2/v3 o Cloudflare Turnstile mediante wp_safe_remote_post().
	 *
	 * @param string $token Token recibido desde el frontend.
	 * @return bool|WP_Error True si la verificación pasa; WP_Error si falla.
	 */
	public static function verify_captcha( string $token ): bool|WP_Error {
		$settings = get_option( 'testwp_settings', array() );
		$provider = is_array( $settings ) ? (string) ( $settings['captcha_provider'] ?? 'none' ) : 'none';

		if ( 'none' === $provider ) {
			return true;
		}

		$token = trim( $token );
		if ( '' === $token ) {
			return new WP_Error(
				'twp_captcha_missing',
				__( 'Por favor completa la verificación de seguridad anti-spam.', 'testimonios-wp' )
			);
		}

		$encrypted_secret = is_array( $settings ) ? (string) ( $settings['captcha_secret_key_enc'] ?? '' ) : '';
		$secret_key       = self::decrypt( $encrypted_secret );

		if ( '' === $secret_key ) {
			return new WP_Error(
				'twp_captcha_misconfigured',
				__( 'La protección anti-spam no está configurada correctamente en el servidor.', 'testimonios-wp' )
			);
		}

		$endpoint = match ( $provider ) {
			'turnstile'    => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
			'recaptcha_v2',
			'recaptcha_v3' => 'https://www.google.com/recaptcha/api/siteverify',
			default        => '',
		};

		if ( '' === $endpoint ) {
			return true;
		}

		$response = wp_safe_remote_post(
			$endpoint,
			array(
				'timeout' => 10,
				'body'    => array(
					'secret'   => $secret_key,
					'response' => $token,
					'remoteip' => self::get_client_ip(),
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'twp_captcha_unreachable',
				__( 'No se pudo validar la verificación anti-spam. Intenta nuevamente.', 'testimonios-wp' )
			);
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || empty( $body['success'] ) ) {
			return new WP_Error(
				'twp_captcha_failed',
				__( 'La verificación anti-spam falló. Por favor recarga e intenta de nuevo.', 'testimonios-wp' )
			);
		}

		if ( 'recaptcha_v3' === $provider ) {
			$threshold = is_array( $settings ) ? (float) ( $settings['recaptcha_v3_threshold'] ?? 0.5 ) : 0.5;
			$score     = isset( $body['score'] ) ? (float) $body['score'] : 0.0;
			if ( $score < $threshold ) {
				return new WP_Error(
					'twp_captcha_low_score',
					__( 'Tu solicitud fue marcada como sospechosa por el filtro anti-spam.', 'testimonios-wp' )
				);
			}
		}

		return true;
	}

	/**
	 * Valida estrictamente un archivo subido comprobando tamaño, extensión y MIME real con finfo_file.
	 *
	 * @param array<string, mixed> $file          Elemento de $_FILES.
	 * @param string               $category      'image' o 'video'.
	 * @param int                  $max_size_mb   Tamaño máximo en megabytes.
	 * @return array{ext: string, type: string}|WP_Error Datos validados o WP_Error.
	 */
	public static function validate_uploaded_file( array $file, string $category = 'image', int $max_size_mb = 5 ): array|WP_Error {
		if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( (string) $file['tmp_name'] ) ) {
			return new WP_Error( 'twp_upload_invalid', __( 'Archivo subido no válido.', 'testimonios-wp' ) );
		}

		$error_code = (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE );
		if ( UPLOAD_ERR_OK !== $error_code ) {
			return new WP_Error( 'twp_upload_error', __( 'Error durante la carga del archivo.', 'testimonios-wp' ) );
		}

		$max_bytes = max( 1, $max_size_mb ) * 1024 * 1024;
		$file_size = (int) ( $file['size'] ?? 0 );
		if ( $file_size <= 0 || $file_size > $max_bytes ) {
			return new WP_Error(
				'twp_upload_size',
				sprintf(
					/* translators: %d: Max allowed size in MB. */
					__( 'El archivo excede el tamaño máximo permitido (%d MB).', 'testimonios-wp' ),
					$max_size_mb
				)
			);
		}

		$allowed_map = 'video' === $category ? self::ALLOWED_VIDEO_TYPES : self::ALLOWED_IMAGE_TYPES;
		$filename    = sanitize_file_name( (string) ( $file['name'] ?? '' ) );
		$ext         = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );

		if ( '' === $ext || ! isset( $allowed_map[ $ext ] ) ) {
			return new WP_Error(
				'twp_upload_ext',
				sprintf(
					/* translators: %s: Allowed extensions list. */
					__( 'Extensión de archivo no permitida. Permitidas: %s.', 'testimonios-wp' ),
					implode( ', ', array_keys( $allowed_map ) )
				)
			);
		}

		// Comprobar tipo MIME real desde los bytes del archivo mediante Fileinfo.
		$real_mime = '';
		if ( function_exists( 'finfo_open' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			if ( false !== $finfo ) {
				$detected = finfo_file( $finfo, (string) $file['tmp_name'] );
				finfo_close( $finfo );
				if ( is_string( $detected ) ) {
					$real_mime = strtolower( $detected );
				}
			}
		}

		// Comprobación complementaria de WordPress.
		$wp_mimes = array();
		foreach ( $allowed_map as $allowed_ext => $mimes ) {
			$wp_mimes[ $allowed_ext ] = $mimes[0];
		}

		$wp_check = wp_check_filetype_and_ext( (string) $file['tmp_name'], $filename, $wp_mimes );

		if ( '' !== $real_mime && ! in_array( $real_mime, $allowed_map[ $ext ], true ) ) {
			return new WP_Error( 'twp_upload_mime', __( 'El contenido real del archivo no coincide con su extensión.', 'testimonios-wp' ) );
		}

		if ( empty( $wp_check['ext'] ) || empty( $wp_check['type'] ) ) {
			return new WP_Error( 'twp_upload_wp_check', __( 'El archivo no superó la validación de seguridad de WordPress.', 'testimonios-wp' ) );
		}

		return array(
			'ext'  => (string) $wp_check['ext'],
			'type' => (string) $wp_check['type'],
		);
	}

	/**
	 * Genera una firma HMAC-SHA256 para payloads de Webhooks salientes.
	 *
	 * @param string $payload Cuerpo JSON del webhook.
	 * @param string $secret  Secreto configurado por el usuario.
	 * @return string Firma hexadecimal sha256=...
	 */
	public static function sign_webhook_payload( string $payload, string $secret ): string {
		return 'sha256=' . hash_hmac( 'sha256', $payload, $secret );
	}

	/**
	 * Verifica capacidad y nonce en acciones administrativas (admin-post o formularios).
	 *
	 * @param string $nonce_action Acción del nonce.
	 * @param string $nonce_field  Nombre del campo nonce en $_REQUEST.
	 * @param string $capability   Capacidad requerida.
	 */
	public static function verify_admin_action( string $nonce_action, string $nonce_field = '_wpnonce', string $capability = 'manage_options' ): void {
		if ( ! current_user_can( $capability ) ) {
			wp_die( esc_html__( 'No tienes permisos suficientes para realizar esta acción.', 'testimonios-wp' ), 403 );
		}

		$nonce = isset( $_REQUEST[ $nonce_field ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $nonce_field ] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, $nonce_action ) ) {
			wp_die( esc_html__( 'La verificación de seguridad (nonce) ha caducado o no es válida.', 'testimonios-wp' ), 403 );
		}
	}

	/**
	 * Verifica nonce y opcionalmente capacidad en peticiones AJAX.
	 *
	 * @param string      $nonce_action Acción del nonce.
	 * @param string      $nonce_field  Clave en $_REQUEST.
	 * @param string|null $capability   Capacidad requerida o null para endpoints públicos.
	 */
	public static function verify_ajax_request( string $nonce_action, string $nonce_field = 'nonce', ?string $capability = 'manage_options' ): void {
		if ( null !== $capability && ! current_user_can( $capability ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Permisos insuficientes.', 'testimonios-wp' ) ),
				403
			);
		}

		if ( ! check_ajax_referer( $nonce_action, $nonce_field, false ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Token de seguridad inválido o caducado.', 'testimonios-wp' ) ),
				403
			);
		}
	}
}
