<?php
/**
 * Procesador Seguro de Envíos de Formularios, Subidas de Archivos/Videos WebRTC,
 * Moderación Automática por Estrellas, Correos y Webhooks Firmados HMAC-SHA256.
 *
 * @package TestimoniosWP\Frontend
 */

declare(strict_types=1);

namespace TestimoniosWP\Frontend;

use TestimoniosWP\Admin\FormBuilder;
use TestimoniosWP\Admin\Metaboxes;
use TestimoniosWP\Admin\PostTypes;
use TestimoniosWP\Admin\Settings;
use TestimoniosWP\Core\Security;
use WP_Error;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manejador Zero-Trust de formularios de testimonios.
 */
final class FormHandler {

	/**
	 * Registra los endpoints AJAX y el hook de transición de estado para aprobación.
	 */
	public function register(): void {
		add_action( 'wp_ajax_twp_submit_form', array( $this, 'handle_submit' ) );
		add_action( 'wp_ajax_nopriv_twp_submit_form', array( $this, 'handle_submit' ) );
		add_action( 'transition_post_status', array( $this, 'on_testimonial_published' ), 10, 3 );
	}

	/**
	 * Procesa un envío público del formulario con validación multicapa.
	 */
	public function handle_submit(): void {
		$form_id = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0;
		if ( $form_id <= 0 || FormBuilder::CPT_FORM !== get_post_type( $form_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Formulario no válido.', 'testimonios-wp' ) ), 400 );
		}

		// 1. Verificación CSRF Nonce.
		Security::verify_ajax_request( 'twp_submit_form_' . $form_id, 'nonce', null );

		$settings = Settings::get_all();
		$cfg      = FormBuilder::get_config( $form_id );

		// 2. Verificación Honeypot.
		if ( ! empty( $settings['enable_honeypot'] ) && ! Security::verify_honeypot( $_POST ) ) {
			wp_send_json_error( array( 'message' => __( 'Solicitud rechazada por el filtro anti-spam.', 'testimonios-wp' ) ), 400 );
		}

		// 3. Rate Limiting por IP.
		$max_req = (int) ( $settings['rate_limit_max_requests'] ?? 5 );
		$window  = (int) ( $settings['rate_limit_window_seconds'] ?? 3600 );
		if ( ! Security::check_rate_limit( 'form_submit', $max_req, $window ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Has alcanzado el límite temporal de envíos. Por favor intenta más tarde.', 'testimonios-wp' ) ),
				429
			);
		}

		// 4. Verificación CAPTCHA (Turnstile o reCAPTCHA v2/v3).
		$captcha_token = '';
		if ( isset( $_POST['cf-turnstile-response'] ) ) {
			$captcha_token = sanitize_text_field( wp_unslash( $_POST['cf-turnstile-response'] ) );
		} elseif ( isset( $_POST['g-recaptcha-response'] ) ) {
			$captcha_token = sanitize_text_field( wp_unslash( $_POST['g-recaptcha-response'] ) );
		} elseif ( isset( $_POST['twp_captcha_token'] ) ) {
			$captcha_token = sanitize_text_field( wp_unslash( $_POST['twp_captcha_token'] ) );
		}

		$captcha_check = Security::verify_captcha( $captcha_token );
		if ( is_wp_error( $captcha_check ) ) {
			wp_send_json_error( array( 'message' => $captcha_check->get_error_message() ), 400 );
		}

		// 5. Sanitización y validación de campos obligatorios.
		$fields = is_array( $cfg['fields'] ) ? $cfg['fields'] : array();

		$author_name    = isset( $_POST['author_name'] ) ? sanitize_text_field( wp_unslash( $_POST['author_name'] ) ) : '';
		$author_email   = isset( $_POST['author_email'] ) ? sanitize_email( wp_unslash( $_POST['author_email'] ) ) : '';
		$author_role    = isset( $_POST['author_role'] ) ? sanitize_text_field( wp_unslash( $_POST['author_role'] ) ) : '';
		$author_company = isset( $_POST['author_company'] ) ? sanitize_text_field( wp_unslash( $_POST['author_company'] ) ) : '';
		$company_url    = isset( $_POST['company_url'] ) ? esc_url_raw( wp_unslash( $_POST['company_url'] ) ) : '';
		$title          = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$content        = isset( $_POST['content'] ) ? sanitize_textarea_field( wp_unslash( $_POST['content'] ) ) : '';
		$location       = isset( $_POST['location'] ) ? sanitize_text_field( wp_unslash( $_POST['location'] ) ) : '';
		$phone          = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
		$video_url      = isset( $_POST['video_url'] ) ? esc_url_raw( wp_unslash( $_POST['video_url'] ) ) : '';
		$raw_country    = isset( $_POST['country_code'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['country_code'] ) ) ) : '';
		$countries      = Metaboxes::get_countries();
		$country_code   = isset( $countries[ $raw_country ] ) ? $raw_country : '';
		$raw_rating     = isset( $_POST['rating'] ) ? (float) wp_unslash( $_POST['rating'] ) : (float) ( $cfg['default_rating'] ?? 5 );
		$rating         = max( 0.5, min( 5.0, round( $raw_rating * 2 ) / 2 ) );

		if ( ! empty( $fields['author_name']['enabled'] ) && ! empty( $fields['author_name']['required'] ) && '' === $author_name ) {
			wp_send_json_error( array( 'message' => __( 'Por favor ingresa tu nombre completo.', 'testimonios-wp' ) ), 400 );
		}
		if ( ! empty( $fields['author_email']['enabled'] ) && ! empty( $fields['author_email']['required'] ) && ! is_email( $author_email ) ) {
			wp_send_json_error( array( 'message' => __( 'Por favor ingresa un correo electrónico válido.', 'testimonios-wp' ) ), 400 );
		}
		if ( ! empty( $fields['content']['enabled'] ) && ! empty( $fields['content']['required'] ) && '' === $content ) {
			wp_send_json_error( array( 'message' => __( 'Por favor escribe tu testimonio.', 'testimonios-wp' ) ), 400 );
		}
		if ( ! empty( $fields['consent']['enabled'] ) && ! empty( $fields['consent']['required'] ) && empty( $_POST['consent'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Debes aceptar la autorización para publicar tu testimonio.', 'testimonios-wp' ) ), 400 );
		}

		// 6. Validar y subir Avatar (opcional).
		$avatar_attachment_id = 0;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! empty( $_FILES['twp_avatar_file']['name'] ) && is_array( $_FILES['twp_avatar_file'] ) ) {
			$avatar_res = $this->handle_secure_upload( $_FILES['twp_avatar_file'], 'image', (int) $settings['max_image_size_mb'] );
			if ( is_wp_error( $avatar_res ) ) {
				wp_send_json_error( array( 'message' => $avatar_res->get_error_message() ), 400 );
			}
			$avatar_attachment_id = (int) $avatar_res['attachment_id'];
		}

		// 7. Validar y subir Video grabado WebRTC o archivo MP4/WebM (opcional).
		$uploaded_video_url = '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! empty( $_FILES['twp_video_file']['name'] ) && is_array( $_FILES['twp_video_file'] ) ) {
			$video_res = $this->handle_secure_upload( $_FILES['twp_video_file'], 'video', (int) $settings['max_video_size_mb'] );
			if ( is_wp_error( $video_res ) ) {
				wp_send_json_error( array( 'message' => $video_res->get_error_message() ), 400 );
			}
			$uploaded_video_url = (string) $video_res['url'];
		}

		// 8. Determinar estado de moderación (Auto-publicar si calificación >= X estrellas).
		$post_status    = (string) ( $settings['default_submission_status'] ?? 'pending' );
		$override       = (float) ( $cfg['auto_publish_override'] ?? -1.0 );
		$min_auto_stars = $override >= 0.0 ? $override : (float) ( $settings['auto_publish_min_rating'] ?? 0.0 );

		if ( $min_auto_stars > 0.0 && $rating >= $min_auto_stars ) {
			$post_status = 'publish';
		}

		$post_title = '' !== $title ? $title : sprintf(
			/* translators: %s: Author name. */
			__( 'Testimonio de %s', 'testimonios-wp' ),
			'' !== $author_name ? $author_name : __( 'Cliente', 'testimonios-wp' )
		);

		$post_id = wp_insert_post(
			array(
				'post_type'    => PostTypes::CPT_TESTIMONIAL,
				'post_title'   => $post_title,
				'post_content' => $content,
				'post_status'  => $post_status,
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'No se pudo guardar tu testimonio. Intenta de nuevo.', 'testimonios-wp' ) ), 500 );
		}

		// Guardar metadatos.
		update_post_meta( $post_id, '_twp_author_name', $author_name );
		update_post_meta( $post_id, '_twp_author_email', $author_email );
		update_post_meta( $post_id, '_twp_author_role', $author_role );
		update_post_meta( $post_id, '_twp_author_company', $author_company );
		update_post_meta( $post_id, '_twp_company_url', $company_url );
		update_post_meta( $post_id, '_twp_rating', number_format( $rating, 1, '.', '' ) );
		update_post_meta( $post_id, '_twp_location', $location );
		update_post_meta( $post_id, '_twp_country_code', $country_code );
		update_post_meta( $post_id, '_twp_phone', $phone );
		update_post_meta( $post_id, '_twp_source_form_id', $form_id );

		if ( '' !== $uploaded_video_url ) {
			update_post_meta( $post_id, '_twp_video_source', 'self' );
			update_post_meta( $post_id, '_twp_video_url', $uploaded_video_url );
		} elseif ( '' !== $video_url ) {
			update_post_meta( $post_id, '_twp_video_source', 'auto' );
			update_post_meta( $post_id, '_twp_video_url', $video_url );
		}

		if ( $avatar_attachment_id > 0 ) {
			set_post_thumbnail( $post_id, $avatar_attachment_id );
		}

		if ( ! empty( $cfg['assign_group_id'] ) ) {
			wp_set_object_terms( $post_id, array( (int) $cfg['assign_group_id'] ), PostTypes::TAX_GROUP );
		}

		// 9. Notificaciones por correo y Webhook HMAC.
		$this->send_admin_notification( $post_id, $cfg, $author_name, $rating, $post_status );

		if ( 'publish' === $post_status ) {
			$this->send_client_email( $post_id, $cfg, 'approved' );
			update_post_meta( $post_id, '_twp_approved_notified', '1' );
		} else {
			$this->send_client_email( $post_id, $cfg, 'received' );
		}

		if ( ! empty( $cfg['webhook_enabled'] ) && ! empty( $cfg['webhook_on_received'] ) ) {
			$this->dispatch_webhook( $post_id, $cfg, 'testimonial.received' );
		}

		wp_send_json_success(
			array(
				'message' => (string) $cfg['success_message'],
				'status'  => $post_status,
			)
		);
	}

	/**
	 * Dispara correo "Aprobado y publicado" y Webhook cuando un testimonio pendiente es publicado.
	 *
	 * @param string  $new_status Nuevo estado.
	 * @param string  $old_status Estado anterior.
	 * @param WP_Post $post       Post modificado.
	 */
	public function on_testimonial_published( mixed $new_status, mixed $old_status, mixed $post ): void {
		if ( ! $post instanceof WP_Post || PostTypes::CPT_TESTIMONIAL !== $post->post_type || 'publish' !== (string) $new_status || 'publish' === (string) $old_status ) {
			return;
		}

		if ( '1' === (string) get_post_meta( $post->ID, '_twp_approved_notified', true ) ) {
			return;
		}

		$form_id = (int) get_post_meta( $post->ID, '_twp_source_form_id', true );
		if ( $form_id <= 0 ) {
			return;
		}

		$cfg = FormBuilder::get_config( $form_id );
		update_post_meta( $post->ID, '_twp_approved_notified', '1' );

		$this->send_client_email( $post->ID, $cfg, 'approved' );

		if ( ! empty( $cfg['webhook_enabled'] ) && ! empty( $cfg['webhook_on_approved'] ) ) {
			$this->dispatch_webhook( $post->ID, $cfg, 'testimonial.approved' );
		}
	}

	/**
	 * Valida y mueve un archivo subido a la librería de medios de WordPress de forma segura.
	 *
	 * @param array<string, mixed> $file        Elemento de $_FILES.
	 * @param string               $category    'image' o 'video'.
	 * @param int                  $max_size_mb Límite en MB.
	 * @return array{attachment_id: int, url: string}|WP_Error
	 */
	private function handle_secure_upload( array $file, string $category, int $max_size_mb ): array|WP_Error {
		$validated = Security::validate_uploaded_file( $file, $category, $max_size_mb );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$allowed_mimes = 'video' === $category
			? array( 'mp4' => 'video/mp4', 'webm' => 'video/webm' )
			: array( 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' );

		$moved = wp_handle_upload(
			$file,
			array(
				'test_form' => false,
				'mimes'     => $allowed_mimes,
			)
		);

		if ( isset( $moved['error'] ) || empty( $moved['file'] ) || empty( $moved['url'] ) ) {
			return new WP_Error( 'twp_upload_move', __( 'No se pudo almacenar el archivo subido.', 'testimonios-wp' ) );
		}

		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => (string) $moved['type'],
				'post_title'     => sanitize_file_name( pathinfo( (string) $moved['file'], PATHINFO_FILENAME ) ),
				'post_content'   => '',
				'post_status'    => 'inherit',
			),
			(string) $moved['file']
		);

		if ( is_wp_error( $attachment_id ) ) {
			return $attachment_id;
		}

		if ( 'image' === $category ) {
			$meta = wp_generate_attachment_metadata( (int) $attachment_id, (string) $moved['file'] );
			if ( is_array( $meta ) ) {
				wp_update_attachment_metadata( (int) $attachment_id, $meta );
			}
		}

		return array(
			'attachment_id' => (int) $attachment_id,
			'url'           => (string) $moved['url'],
		);
	}

	/**
	 * Envía notificación al administrador o lista de administradores.
	 *
	 * @param int                  $post_id     ID del testimonio.
	 * @param array<string, mixed> $cfg         Configuración del formulario.
	 * @param string               $author_name Nombre del cliente.
	 * @param float                $rating      Calificación.
	 * @param string               $status      Estado asignado.
	 */
	private function send_admin_notification( int $post_id, array $cfg, string $author_name, float $rating, string $status ): void {
		if ( empty( $cfg['notify_admin'] ) ) {
			return;
		}

		$emails = array_values( array_filter( array_map( 'sanitize_email', array_map( 'trim', explode( ',', (string) ( $cfg['admin_emails'] ?? '' ) ) ) ) ) );
		if ( empty( $emails ) ) {
			return;
		}

		$subject = sprintf(
			/* translators: 1: Site name, 2: Rating. */
			__( '[%1$s] Nuevo testimonio recibido (%2$s ★)', 'testimonios-wp' ),
			get_bloginfo( 'name' ),
			number_format( $rating, 1 )
		);

		$body = sprintf(
			"Se ha recibido un nuevo testimonio en %s.\n\nRevisor: %s\nCalificación: %s / 5\nEstado actual: %s\nRevisar en el panel: %s\n",
			get_bloginfo( 'name' ),
			$author_name,
			number_format( $rating, 1 ),
			$status,
			admin_url( 'post.php?action=edit&post=' . $post_id )
		);

		wp_mail( $emails, $subject, $body );
	}

	/**
	 * Envía correo transaccional al cliente ('received' o 'approved').
	 *
	 * @param int                  $post_id ID del testimonio.
	 * @param array<string, mixed> $cfg     Configuración del formulario.
	 * @param string               $type    'received' o 'approved'.
	 */
	private function send_client_email( int $post_id, array $cfg, string $type ): void {
		$email = sanitize_email( (string) get_post_meta( $post_id, '_twp_author_email', true ) );
		if ( ! is_email( $email ) ) {
			return;
		}

		if ( 'received' === $type && empty( $cfg['notify_client_recv'] ) ) {
			return;
		}
		if ( 'approved' === $type && empty( $cfg['notify_client_pub'] ) ) {
			return;
		}

		$name   = (string) get_post_meta( $post_id, '_twp_author_name', true );
		$rating = (string) get_post_meta( $post_id, '_twp_rating', true );
		$title  = get_the_title( $post_id );

		$replacements = array(
			'{name}'      => '' !== $name ? $name : __( 'Cliente', 'testimonios-wp' ),
			'{title}'     => $title,
			'{rating}'    => $rating,
			'{site_name}' => get_bloginfo( 'name' ),
		);

		$subject_tpl = 'approved' === $type ? (string) $cfg['client_pub_subject'] : (string) $cfg['client_recv_subject'];
		$body_tpl    = 'approved' === $type ? (string) $cfg['client_pub_body'] : (string) $cfg['client_recv_body'];

		$subject = strtr( $subject_tpl, $replacements );
		$body    = strtr( $body_tpl, $replacements );

		wp_mail( $email, $subject, $body );
	}

	/**
	 * Envía un Webhook firmado con HMAC-SHA256 usando wp_safe_remote_post() (protección SSRF).
	 *
	 * @param int                  $post_id ID del testimonio.
	 * @param array<string, mixed> $cfg     Configuración del formulario.
	 * @param string               $event   Nombre del evento ('testimonial.received' | 'testimonial.approved').
	 */
	private function dispatch_webhook( int $post_id, array $cfg, string $event ): void {
		$url = wp_http_validate_url( (string) ( $cfg['webhook_url'] ?? '' ) );
		if ( false === $url || ! str_starts_with( strtolower( $url ), 'https://' ) ) {
			return;
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$payload_array = array(
			'event'     => $event,
			'timestamp' => gmdate( 'c' ),
			'site'      => home_url( '/' ),
			'data'      => array(
				'id'           => $post->ID,
				'status'       => $post->post_status,
				'title'        => $post->post_title,
				'content'      => wp_strip_all_tags( $post->post_content ),
				'author_name'  => (string) get_post_meta( $post->ID, '_twp_author_name', true ),
				'author_role'  => (string) get_post_meta( $post->ID, '_twp_author_role', true ),
				'company'      => (string) get_post_meta( $post->ID, '_twp_author_company', true ),
				'rating'       => (float) get_post_meta( $post->ID, '_twp_rating', true ),
				'video_url'    => (string) get_post_meta( $post->ID, '_twp_video_url', true ),
			),
		);

		$body    = (string) wp_json_encode( $payload_array );
		$headers = array(
			'Content-Type' => 'application/json; charset=utf-8',
			'X-TWP-Event'  => $event,
		);

		$secret = Security::decrypt( (string) ( $cfg['webhook_secret_enc'] ?? '' ) );
		if ( '' !== $secret ) {
			$headers['X-TWP-Signature'] = Security::sign_webhook_payload( $body, $secret );
		}

		wp_safe_remote_post(
			$url,
			array(
				'timeout'  => 8,
				'blocking' => false,
				'headers'  => $headers,
				'body'     => $body,
			)
		);
	}
}
