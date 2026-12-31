<?php
/**
 * Renderizador de Formularios de Envío (Inline, Popup/Modal, Grabador WebRTC
 * y Landing Page móvil para Enlace Mágico / QR).
 *
 * @package TestimoniosWP\Frontend
 */

declare(strict_types=1);

namespace TestimoniosWP\Frontend;

use TestimoniosWP\Admin\FormBuilder;
use TestimoniosWP\Admin\Metaboxes;
use TestimoniosWP\Admin\Settings;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renderiza formularios públicos de recolección de testimonios.
 */
final class FormRenderer {

	/**
	 * Contador secuencial de formularios en página.
	 *
	 * @var int
	 */
	private static int $form_seq = 0;

	/**
	 * Registra el manejador del Enlace Mágico (?twp_collect=ID) y assets de formulario.
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'template_redirect', array( $this, 'maybe_render_magic_link_page' ) );
	}

	/**
	 * Registra (sin encolar todavía) los assets Vanilla ES6+ del formulario.
	 */
	public function register_assets(): void {
		wp_register_style(
			'testwp-form',
			TESTWP_PLUGIN_URL . 'assets/css/form.css',
			array(),
			TESTWP_VERSION
		);

		wp_register_script(
			'testwp-form',
			TESTWP_PLUGIN_URL . 'assets/js/form.js',
			array(), // CERO jQuery.
			TESTWP_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Encola los assets del formulario y el script de CAPTCHA si está activo.
	 */
	private static function enqueue_assets(): void {
		$settings = Settings::get_all();

		wp_enqueue_style( 'testwp-form' );
		wp_enqueue_script( 'testwp-form' );

		wp_localize_script(
			'testwp-form',
			'twpFormData',
			array(
				'ajaxUrl'             => admin_url( 'admin-ajax.php' ),
				'maxImageMb'          => (int) $settings['max_image_size_mb'],
				'maxVideoMb'          => (int) $settings['max_video_size_mb'],
				'maxVideoDurationSec' => (int) $settings['max_video_duration_sec'],
				'captchaProvider'     => (string) $settings['captcha_provider'],
				'captchaSiteKey'      => (string) $settings['captcha_site_key'],
				'i18n'                => array(
					'sending'           => __( 'Enviando tu testimonio...', 'testimonios-wp' ),
					'cameraUnsupported' => __( 'Tu navegador no soporta grabación de video directa. Puedes subir un archivo MP4 o WebM.', 'testimonios-wp' ),
					'cameraDenied'      => __( 'No se pudo acceder a la cámara o micrófono. Verifica los permisos.', 'testimonios-wp' ),
					'recording'         => __( 'Grabando...', 'testimonios-wp' ),
					'videoReady'        => __( 'Video grabado listo para enviar.', 'testimonios-wp' ),
					'videoTooLarge'     => __( 'El video supera el tamaño máximo permitido.', 'testimonios-wp' ),
					'networkError'      => __( 'Error de conexión. Intenta nuevamente.', 'testimonios-wp' ),
				),
			)
		);

		$provider = (string) $settings['captcha_provider'];
		$site_key = (string) $settings['captcha_site_key'];

		if ( '' !== $site_key ) {
			if ( 'turnstile' === $provider ) {
				wp_enqueue_script( 'twp-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', array(), null, true );
			} elseif ( 'recaptcha_v2' === $provider ) {
				wp_enqueue_script( 'twp-recaptcha', 'https://www.google.com/recaptcha/api.js', array(), null, true );
			} elseif ( 'recaptcha_v3' === $provider ) {
				wp_enqueue_script( 'twp-recaptcha-v3', 'https://www.google.com/recaptcha/api.js?render=' . rawurlencode( $site_key ), array(), null, true );
			}
		}
	}

	/**
	 * Renderiza una página limpia y optimizada para móvil cuando se accede por ?twp_collect=ID.
	 */
	public function maybe_render_magic_link_page(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['twp_collect'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$form_id = absint( $_GET['twp_collect'] );
		$post    = $form_id > 0 ? get_post( $form_id ) : null;

		if ( ! $post instanceof WP_Post || FormBuilder::CPT_FORM !== $post->post_type || 'publish' !== $post->post_status ) {
			return;
		}

		status_header( 200 );
		nocache_headers();
		$this->register_assets();
		$form_html = self::render( $form_id, true );
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>" />
			<meta name="viewport" content="width=device-width, initial-scale=1" />
			<meta name="robots" content="noindex, nofollow" />
			<title><?php echo esc_html( $post->post_title . ' — ' . get_bloginfo( 'name' ) ); ?></title>
			<?php wp_head(); ?>
		</head>
		<body class="twp-magic-body">
			<main class="twp-magic-container">
				<header class="twp-magic-header">
					<h1><?php echo esc_html( get_bloginfo( 'name' ) ); ?></h1>
					<p><?php echo esc_html( $post->post_title ); ?></p>
				</header>
				<?php echo $form_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</main>
			<?php wp_footer(); ?>
		</body>
		</html>
		<?php
		exit;
	}

	/**
	 * Renderiza el formulario en modo inline o popup.
	 *
	 * @param int  $form_id      ID del CPT twp_form.
	 * @param bool $force_inline Si es true, fuerza renderizado inline (usado en Enlace Mágico).
	 * @return string
	 */
	public static function render( int $form_id, bool $force_inline = false ): string {
		$form_post = $form_id > 0 ? get_post( $form_id ) : null;
		if ( ! $form_post instanceof WP_Post || FormBuilder::CPT_FORM !== $form_post->post_type ) {
			return '';
		}

		self::enqueue_assets();

		++self::$form_seq;
		$uid       = 'twp-form-' . $form_id . '-' . self::$form_seq;
		$cfg       = FormBuilder::get_config( $form_id );
		$settings  = Settings::get_all();
		$mode      = $force_inline ? 'inline' : (string) $cfg['display_mode'];
		$countries = Metaboxes::get_countries();

		$form_inner = self::render_form_markup( $form_id, $uid, $cfg, $settings, $countries );
		$css_vars   = sprintf(
			'--twp-form-primary:%s;--twp-fbtn-bg:%s;--twp-fbtn-bg-hover:%s;--twp-fbtn-text:%s;--twp-fbtn-text-hover:%s;--twp-fbtn-size:%dpx;--twp-fbtn-weight:%s;--twp-fbtn-radius:%dpx;',
			esc_attr( (string) ( $cfg['primary_color'] ?? '#2563eb' ) ),
			esc_attr( (string) ( $cfg['btn_bg'] ?? $cfg['primary_color'] ?? '#2563eb' ) ),
			esc_attr( (string) ( $cfg['btn_bg_hover'] ?? '#1d4ed8' ) ),
			esc_attr( (string) ( $cfg['btn_text_color'] ?? '#ffffff' ) ),
			esc_attr( (string) ( $cfg['btn_text_hover'] ?? '#ffffff' ) ),
			(int) ( $cfg['btn_font_size'] ?? 15 ),
			esc_attr( (string) ( $cfg['btn_font_weight'] ?? '600' ) ),
			(int) ( $cfg['btn_radius'] ?? 10 )
		);

		if ( 'popup' === $mode ) {
			ob_start();
			?>
			<div class="twp-form-popup-wrap" style="<?php echo esc_attr( $css_vars ); ?>">
				<button type="button" class="twp-form-trigger" data-twp-open-form="<?php echo esc_attr( $uid ); ?>">
					<?php echo esc_html( (string) $cfg['popup_button_label'] ); ?>
				</button>
				<div class="twp-form-modal" id="<?php echo esc_attr( $uid ); ?>-modal" data-twp-form-modal hidden role="dialog" aria-modal="true" style="<?php echo esc_attr( $css_vars ); ?>">
					<div class="twp-form-modal__dialog">
						<div class="twp-form-modal__topbar">
							<button type="button" class="twp-form-modal__close" data-twp-close-form aria-label="<?php esc_attr_e( 'Cerrar', 'testimonios-wp' ); ?>">&times;</button>
						</div>
						<div class="twp-form-modal__body">
							<?php echo $form_inner; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</div>
					</div>
				</div>
			</div>
			<?php
			return (string) ob_get_clean();
		}

		return '<div class="twp-form-inline-wrap" style="' . esc_attr( $css_vars ) . '">' . $form_inner . '</div>';
	}

	/**
	 * Genera el marcado HTML del <form> con todos los campos activos.
	 *
	 * @param int                   $form_id   ID del formulario.
	 * @param string                $uid       ID único DOM.
	 * @param array<string, mixed>  $cfg       Configuración del formulario.
	 * @param array<string, mixed>  $settings  Ajustes globales.
	 * @param array<string, string> $countries Catálogo de países.
	 * @return string
	 */
	private static function render_form_markup( int $form_id, string $uid, array $cfg, array $settings, array $countries ): string {
		$fields         = is_array( $cfg['fields'] ) ? $cfg['fields'] : array();
		$default_rating = (int) ( $cfg['default_rating'] ?? 5 );
		$provider       = (string) ( $settings['captcha_provider'] ?? 'none' );
		$site_key       = (string) ( $settings['captcha_site_key'] ?? '' );

		ob_start();
		?>
		<form id="<?php echo esc_attr( $uid ); ?>" class="twp-submit-form" data-twp-submit-form method="post" enctype="multipart/form-data" novalidate>
			<input type="hidden" name="action" value="twp_submit_form" />
			<input type="hidden" name="form_id" value="<?php echo esc_attr( (string) $form_id ); ?>" />
			<input type="hidden" name="nonce" value="<?php echo esc_attr( wp_create_nonce( 'twp_submit_form_' . $form_id ) ); ?>" />

			<?php foreach ( $fields as $key => $field ) : ?>
				<?php
				if ( empty( $field['enabled'] ) ) {
					continue;
				}
				$label    = (string) ( $field['label'] ?? $key );
				$required = ! empty( $field['required'] );
				$req_attr = $required ? 'required' : '';
				$req_mark = $required ? ' <span class="twp-req" aria-hidden="true">*</span>' : '';
				$fid      = $uid . '-' . $key;
				?>
				<div class="twp-fgroup twp-fgroup--<?php echo esc_attr( (string) $key ); ?>">
					<?php if ( 'consent' === $key ) : ?>
						<label class="twp-fcheck" for="<?php echo esc_attr( $fid ); ?>">
							<input type="checkbox" id="<?php echo esc_attr( $fid ); ?>" name="consent" value="1" <?php echo esc_attr( $req_attr ); ?> />
							<span><?php echo esc_html( $label ); ?><?php echo $req_mark; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						</label>

					<?php elseif ( 'rating' === $key ) : ?>
						<label><?php echo esc_html( $label ); ?><?php echo $req_mark; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
						<div class="twp-star-input" data-twp-star-input>
							<input type="hidden" name="rating" value="<?php echo esc_attr( (string) $default_rating ); ?>" />
							<?php for ( $s = 1; $s <= 5; $s++ ) : ?>
								<button type="button" class="twp-star-btn<?php echo $s <= $default_rating ? ' is-selected' : ''; ?>" data-star-value="<?php echo esc_attr( (string) $s ); ?>" aria-label="<?php echo esc_attr( $s . ' ★' ); ?>">★</button>
							<?php endfor; ?>
						</div>

					<?php elseif ( 'content' === $key ) : ?>
						<label for="<?php echo esc_attr( $fid ); ?>"><?php echo esc_html( $label ); ?><?php echo $req_mark; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
						<textarea id="<?php echo esc_attr( $fid ); ?>" name="content" rows="4" <?php echo esc_attr( $req_attr ); ?>></textarea>

					<?php elseif ( 'country' === $key ) : ?>
						<label for="<?php echo esc_attr( $fid ); ?>"><?php echo esc_html( $label ); ?><?php echo $req_mark; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
						<select id="<?php echo esc_attr( $fid ); ?>" name="country_code" <?php echo esc_attr( $req_attr ); ?>>
							<?php foreach ( $countries as $code => $cname ) : ?>
								<option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $cname ); ?></option>
							<?php endforeach; ?>
						</select>

					<?php elseif ( 'avatar_upload' === $key ) : ?>
						<label for="<?php echo esc_attr( $fid ); ?>"><?php echo esc_html( $label ); ?><?php echo $req_mark; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
						<input type="file" id="<?php echo esc_attr( $fid ); ?>" name="twp_avatar_file" accept="image/jpeg,image/png,image/webp" <?php echo esc_attr( $req_attr ); ?> />
						<small class="twp-fhint">
							<?php
							printf(
								/* translators: %d: Max image size in MB. */
								esc_html__( 'Formatos: JPG, PNG o WebP (máx. %d MB).', 'testimonios-wp' ),
								(int) $settings['max_image_size_mb']
							);
							?>
						</small>

					<?php elseif ( 'video_record' === $key ) : ?>
						<label><?php echo esc_html( $label ); ?><?php echo $req_mark; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
						<div class="twp-webrtc" data-twp-webrtc>
							<div class="twp-webrtc__preview-wrap" hidden data-twp-webrtc-wrap>
								<video class="twp-webrtc__video" data-twp-webrtc-live muted playsinline></video>
								<video class="twp-webrtc__video" data-twp-webrtc-playback controls playsinline hidden></video>
								<span class="twp-webrtc__timer" data-twp-webrtc-timer>00:00</span>
							</div>
							<div class="twp-webrtc__actions">
								<button type="button" class="twp-btn-sec" data-twp-rec-start><?php esc_html_e( 'Grabar con cámara', 'testimonios-wp' ); ?></button>
								<button type="button" class="twp-btn-danger" data-twp-rec-stop hidden><?php esc_html_e( 'Detener grabación', 'testimonios-wp' ); ?></button>
								<button type="button" class="twp-btn-sec" data-twp-rec-reset hidden><?php esc_html_e( 'Grabar de nuevo', 'testimonios-wp' ); ?></button>
							</div>
							<div class="twp-webrtc__upload">
								<small class="twp-fhint"><?php esc_html_e( 'O sube un video desde tu dispositivo (MP4 / WebM):', 'testimonios-wp' ); ?></small>
								<input type="file" name="twp_video_file" accept="video/mp4,video/webm" data-twp-video-input />
							</div>
							<div class="twp-webrtc__status" data-twp-webrtc-status aria-live="polite"></div>
						</div>

					<?php else : ?>
						<?php
						$input_type = match ( $key ) {
							'author_email' => 'email',
							'company_url',
							'video_url'    => 'url',
							'phone'        => 'tel',
							default        => 'text',
						};
						?>
						<label for="<?php echo esc_attr( $fid ); ?>"><?php echo esc_html( $label ); ?><?php echo $req_mark; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
						<input type="<?php echo esc_attr( $input_type ); ?>" id="<?php echo esc_attr( $fid ); ?>" name="<?php echo esc_attr( (string) $key ); ?>" <?php echo esc_attr( $req_attr ); ?> />
					<?php endif; ?>
				</div>
			<?php endforeach; ?>

			<?php if ( '' !== $site_key && 'turnstile' === $provider ) : ?>
				<div class="twp-fgroup">
					<div class="cf-turnstile" data-sitekey="<?php echo esc_attr( $site_key ); ?>"></div>
				</div>
			<?php elseif ( '' !== $site_key && 'recaptcha_v2' === $provider ) : ?>
				<div class="twp-fgroup">
					<div class="g-recaptcha" data-sitekey="<?php echo esc_attr( $site_key ); ?>"></div>
				</div>
			<?php elseif ( '' !== $site_key && 'recaptcha_v3' === $provider ) : ?>
				<input type="hidden" name="twp_captcha_token" value="" data-twp-recaptcha-v3 />
			<?php endif; ?>

			<div class="twp-fgroup twp-fgroup--submit">
				<button type="submit" class="twp-submit-btn" data-twp-submit-btn>
					<?php echo esc_html( (string) $cfg['submit_button_label'] ); ?>
				</button>
			</div>

			<div class="twp-form-feedback" data-twp-form-feedback aria-live="polite"></div>

			<?php if ( ! empty( $settings['enable_honeypot'] ) ) : ?>
				<div class="twp-hp" aria-hidden="true" style="display:none !important;visibility:hidden !important;height:0 !important;width:0 !important;overflow:hidden !important;position:absolute !important;left:-99999px !important;">
					<input type="text" name="twp_website_hp" value="" tabindex="-1" autocomplete="off" style="display:none !important;" />
				</div>
			<?php endif; ?>
		</form>
		<?php
		return (string) ob_get_clean();
	}
}
