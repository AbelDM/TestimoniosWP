<?php
/**
 * Cliente HTTP seguro para proveedores de IA BYOK (Google Gemini, OpenAI, Groq).
 *
 * Las API Keys se descifran únicamente en memoria del servidor mediante Security::decrypt()
 * y todas las llamadas salientes utilizan wp_safe_remote_post() sobre HTTPS.
 *
 * @package TestimoniosWP\AI
 */

declare(strict_types=1);

namespace TestimoniosWP\AI;

use TestimoniosWP\Core\Security;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Conector unificado de modelos LLM (Gemini / OpenAI / Groq).
 */
final class AiClient {

	/**
	 * Devuelve los ajustes guardados del módulo de IA.
	 *
	 * @return array<string, string>
	 */
	public static function get_settings(): array {
		$saved = get_option( 'testwp_ai_settings', array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		return array_merge(
			array(
				'provider'    => 'gemini', // gemini | openai | groq.
				'model'       => 'gemini-2.5-flash',
				'api_key_enc' => '',
			),
			$saved
		);
	}

	/**
	 * Envía un prompt de sistema + usuario al proveedor configurado y devuelve el texto generado.
	 *
	 * @param string $system_prompt Instrucciones del sistema.
	 * @param string $user_prompt   Solicitud del usuario.
	 * @param bool   $expect_json   Si es true, solicita salida JSON estructurada.
	 * @return string|WP_Error
	 */
	public static function complete( string $system_prompt, string $user_prompt, bool $expect_json = false ): string|WP_Error {
		$cfg     = self::get_settings();
		$api_key = Security::decrypt( (string) $cfg['api_key_enc'] );

		if ( '' === $api_key ) {
			return new WP_Error(
				'twp_ai_no_key',
				__( 'Configura primero tu API Key cifrada en TestimoniosWP → Inteligencia Artificial.', 'testimonios-wp' )
			);
		}

		$provider = (string) $cfg['provider'];
		$model    = trim( (string) $cfg['model'] );

		return match ( $provider ) {
			'openai' => self::call_openai_compatible(
				'https://api.openai.com/v1/chat/completions',
				'' !== $model ? $model : 'gpt-4o-mini',
				$api_key,
				$system_prompt,
				$user_prompt,
				$expect_json
			),
			'groq'   => self::call_openai_compatible(
				'https://api.groq.com/openai/v1/chat/completions',
				'' !== $model ? $model : 'llama-3.3-70b-versatile',
				$api_key,
				$system_prompt,
				$user_prompt,
				$expect_json
			),
			default  => self::call_gemini(
				'' !== $model ? $model : 'gemini-2.5-flash',
				$api_key,
				$system_prompt,
				$user_prompt,
				$expect_json
			),
		};
	}

	/**
	 * Llama a la API REST de Google Gemini mediante wp_safe_remote_post().
	 *
	 * @param string $model         Nombre del modelo Gemini.
	 * @param string $api_key       API Key descifrada.
	 * @param string $system_prompt Prompt de sistema.
	 * @param string $user_prompt   Prompt de usuario.
	 * @param bool   $expect_json   Si requiere JSON.
	 * @return string|WP_Error
	 */
	private static function call_gemini( string $model, string $api_key, string $system_prompt, string $user_prompt, bool $expect_json ): string|WP_Error {
		$safe_model = preg_replace( '/[^a-zA-Z0-9._-]/', '', $model );
		$endpoint   = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( (string) $safe_model ) . ':generateContent';

		$payload = array(
			'systemInstruction' => array(
				'parts' => array( array( 'text' => $system_prompt ) ),
			),
			'contents'          => array(
				array(
					'role'  => 'user',
					'parts' => array( array( 'text' => $user_prompt ) ),
				),
			),
			'generationConfig'  => array(
				'temperature' => $expect_json ? 0.2 : 0.5,
			),
		);

		if ( $expect_json ) {
			$payload['generationConfig']['responseMimeType'] = 'application/json';
		}

		$response = wp_safe_remote_post(
			$endpoint,
			array(
				'timeout' => 30,
				'headers' => array(
					'Content-Type'   => 'application/json; charset=utf-8',
					'x-goog-api-key' => $api_key,
				),
				'body'    => (string) wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 || ! is_array( $data ) ) {
			$err_msg = is_array( $data ) && isset( $data['error']['message'] ) ? (string) $data['error']['message'] : __( 'Error al comunicar con Google Gemini.', 'testimonios-wp' );
			return new WP_Error( 'twp_gemini_error', sanitize_text_field( $err_msg ) );
		}

		$text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
		if ( ! is_string( $text ) || '' === trim( $text ) ) {
			return new WP_Error( 'twp_gemini_empty', __( 'La IA devolvió una respuesta vacía.', 'testimonios-wp' ) );
		}

		return trim( $text );
	}

	/**
	 * Llama a endpoints compatibles con OpenAI Chat Completions (OpenAI / Groq).
	 *
	 * @param string $endpoint      URL HTTPS del endpoint.
	 * @param string $model         Nombre del modelo.
	 * @param string $api_key       API Key descifrada.
	 * @param string $system_prompt Prompt de sistema.
	 * @param string $user_prompt   Prompt de usuario.
	 * @param bool   $expect_json   Si requiere JSON.
	 * @return string|WP_Error
	 */
	private static function call_openai_compatible( string $endpoint, string $model, string $api_key, string $system_prompt, string $user_prompt, bool $expect_json ): string|WP_Error {
		$payload = array(
			'model'       => $model,
			'temperature' => $expect_json ? 0.2 : 0.5,
			'messages'    => array(
				array( 'role' => 'system', 'content' => $system_prompt ),
				array( 'role' => 'user', 'content' => $user_prompt ),
			),
		);

		if ( $expect_json ) {
			$payload['response_format'] = array( 'type' => 'json_object' );
		}

		$response = wp_safe_remote_post(
			$endpoint,
			array(
				'timeout' => 30,
				'headers' => array(
					'Content-Type'  => 'application/json; charset=utf-8',
					'Authorization' => 'Bearer ' . $api_key,
				),
				'body'    => (string) wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 || ! is_array( $data ) ) {
			$err_msg = is_array( $data ) && isset( $data['error']['message'] ) ? (string) $data['error']['message'] : __( 'Error al comunicar con el proveedor de IA.', 'testimonios-wp' );
			return new WP_Error( 'twp_ai_http_error', sanitize_text_field( $err_msg ) );
		}

		$text = $data['choices'][0]['message']['content'] ?? '';
		if ( ! is_string( $text ) || '' === trim( $text ) ) {
			return new WP_Error( 'twp_ai_empty', __( 'El modelo devolvió una respuesta vacía.', 'testimonios-wp' ) );
		}

		return trim( $text );
	}
}
