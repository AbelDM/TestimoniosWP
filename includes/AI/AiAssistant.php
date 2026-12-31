<?php
/**
 * Módulo de Inteligencia Artificial (BYOK):
 * - Configuración cifrada (AES-256) de API Keys (Gemini / OpenAI / Groq).
 * - AI Review Summary: resumen ejecutivo de sentimiento, fortalezas y mejoras + shortcode [twp_ai_summary].
 * - Build with AI: crea automáticamente una Vista (twp_view) a partir de un prompt en lenguaje natural.
 *
 * @package TestimoniosWP\AI
 */

declare(strict_types=1);

namespace TestimoniosWP\AI;

use TestimoniosWP\Admin\PostTypes;
use TestimoniosWP\Admin\ViewsBuilder;
use TestimoniosWP\Core\Security;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Interfaz administrativa y acciones de IA de TestimoniosWP.
 */
final class AiAssistant {

	/**
	 * Slug de la página de IA.
	 */
	public const PAGE_SLUG = 'testwp-ai';

	/**
	 * Opción donde se guarda el último resumen generado.
	 */
	private const SUMMARY_OPTION = 'testwp_ai_last_summary';

	/**
	 * Registra acciones admin y shortcode de resumen IA.
	 */
	public function register(): void {
		add_shortcode( 'twp_ai_summary', array( $this, 'render_summary_shortcode' ) );

		if ( is_admin() ) {
			add_action( 'admin_post_twp_save_ai_settings', array( $this, 'handle_save_settings' ) );
			add_action( 'admin_post_twp_ai_generate_summary', array( $this, 'handle_generate_summary' ) );
			add_action( 'admin_post_twp_ai_build_view', array( $this, 'handle_build_view' ) );
		}
	}

	/**
	 * Guarda proveedor, modelo y API Key cifrada con AES-256.
	 */
	public function handle_save_settings(): void {
		Security::verify_admin_action( 'twp_save_ai_settings_action', '_wpnonce', 'manage_options' );

		$current  = AiClient::get_settings();
		$provider = isset( $_POST['ai_provider'] ) ? sanitize_key( wp_unslash( $_POST['ai_provider'] ) ) : 'gemini';
		$provider = in_array( $provider, array( 'gemini', 'openai', 'groq' ), true ) ? $provider : 'gemini';
		$model    = isset( $_POST['ai_model'] ) ? sanitize_text_field( wp_unslash( $_POST['ai_model'] ) ) : '';
		$raw_key  = isset( $_POST['ai_api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['ai_api_key'] ) ) ) : '';

		$api_key_enc = (string) $current['api_key_enc'];
		if ( '' !== $raw_key ) {
			$api_key_enc = Security::encrypt( $raw_key );
		} elseif ( ! empty( $_POST['clear_ai_key'] ) ) {
			$api_key_enc = '';
		}

		update_option(
			'testwp_ai_settings',
			array(
				'provider'    => $provider,
				'model'       => $model,
				'api_key_enc' => $api_key_enc,
			)
		);

		$this->redirect_with_notice( 'saved' );
	}

	/**
	 * Genera un resumen ejecutivo de los testimonios publicados reales.
	 */
	public function handle_generate_summary(): void {
		Security::verify_admin_action( 'twp_ai_summary_action', '_wpnonce', 'manage_options' );

		$group_id = isset( $_POST['summary_group_id'] ) ? absint( $_POST['summary_group_id'] ) : 0;

		$args = array(
			'post_type'      => PostTypes::CPT_TESTIMONIAL,
			'post_status'    => 'publish',
			'posts_per_page' => 50,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		if ( $group_id > 0 ) {
			$args['tax_query'] = array(
				array(
					'taxonomy' => PostTypes::TAX_GROUP,
					'field'    => 'term_id',
					'terms'    => array( $group_id ),
				),
			);
		}

		$posts = get_posts( $args );
		if ( empty( $posts ) ) {
			$this->redirect_with_notice( 'no_reviews' );
		}

		$lines = array();
		foreach ( $posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$rating  = (string) get_post_meta( $post->ID, '_twp_rating', true );
			$content = trim( wp_strip_all_tags( $post->post_content ) );
			if ( '' !== $content ) {
				$lines[] = sprintf( '- [%s★] %s: %s', '' !== $rating ? $rating : '5', $post->post_title, mb_substr( $content, 0, 320 ) );
			}
		}

		$system = 'Eres un analista senior de experiencia de cliente. Analiza reseñas reales y responde en español claro y profesional usando exactamente 3 secciones con encabezados en negrita: Sentimiento General, Puntos Fuertes (viñetas) y Áreas de Mejora (viñetas). No inventes datos que no estén en las reseñas.';
		$user   = "Analiza los siguientes testimonios publicados:\n\n" . implode( "\n", $lines );

		$result = AiClient::complete( $system, $user, false );
		if ( is_wp_error( $result ) ) {
			$this->redirect_with_notice( 'error', $result->get_error_message() );
		}

		update_option(
			self::SUMMARY_OPTION,
			array(
				'text'       => wp_kses_post( wpautop( $result ) ),
				'count'      => count( $lines ),
				'updated_at' => current_time( 'mysql' ),
			)
		);

		$this->redirect_with_notice( 'summary_ok' );
	}

	/**
	 * Build with AI: genera automáticamente una nueva Vista twp_view a partir de un prompt.
	 */
	public function handle_build_view(): void {
		Security::verify_admin_action( 'twp_ai_build_view_action', '_wpnonce', 'edit_posts' );

		$prompt = isset( $_POST['view_prompt'] ) ? sanitize_textarea_field( wp_unslash( $_POST['view_prompt'] ) ) : '';
		if ( '' === trim( $prompt ) ) {
			$this->redirect_with_notice( 'error', __( 'Describe el diseño que deseas generar.', 'testimonios-wp' ) );
		}

		$allowed_layouts = implode( ', ', array_keys( ViewsBuilder::get_layouts() ) );
		$allowed_themes  = implode( ', ', array_keys( ViewsBuilder::get_themes() ) );
		$allowed_stars   = implode( ', ', array_keys( ViewsBuilder::get_star_styles() ) );

		$system = "Eres un arquitecto de UI para TestimoniosWP. Devuelve ÚNICAMENTE un objeto JSON válido (sin markdown ni texto extra) con las claves: view_title (string corto), layout (uno de: {$allowed_layouts}), theme (uno de: {$allowed_themes}), star_style (uno de: {$allowed_stars}), cols_desktop (1-6), cols_tablet (1-4), cols_mobile (1-2), primary_color (hex #RRGGBB), secondary_color (hex #RRGGBB), card_bg (hex #RRGGBB), text_color (hex #RRGGBB), star_color (hex #RRGGBB), border_radius (0-40), shadow_style (none|soft|strong|inset), alignment (left|center|right), show_quotes (bool), show_group_filter (bool), show_search (bool), pagination_type (none|numbers|load_more|infinite).";

		$result = AiClient::complete( $system, $prompt, true );
		if ( is_wp_error( $result ) ) {
			$this->redirect_with_notice( 'error', $result->get_error_message() );
		}

		// Limpiar posibles bloques ```json ... ``` si el modelo los incluyó.
		$clean_json = preg_replace( '/^```(?:json)?\s*|\s*```$/i', '', trim( $result ) );
		$decoded    = json_decode( (string) $clean_json, true );

		if ( ! is_array( $decoded ) ) {
			$this->redirect_with_notice( 'error', __( 'La IA no devolvió un JSON válido. Intenta describir el layout con más claridad.', 'testimonios-wp' ) );
		}

		$title = sanitize_text_field( (string) ( $decoded['view_title'] ?? __( 'Vista generada con IA', 'testimonios-wp' ) ) );
		$cfg   = ViewsBuilder::sanitize_config( array_merge( ViewsBuilder::get_default_config(), $decoded ) );

		$view_id = wp_insert_post(
			array(
				'post_type'   => ViewsBuilder::CPT_VIEW,
				'post_title'  => $title,
				'post_status' => 'publish',
				'post_author' => get_current_user_id(),
			),
			true
		);

		if ( is_wp_error( $view_id ) ) {
			$this->redirect_with_notice( 'error', $view_id->get_error_message() );
		}

		update_post_meta( (int) $view_id, ViewsBuilder::META_CONFIG, $cfg );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => self::PAGE_SLUG,
					'twp_ai_notice'  => 'view_created',
					'twp_ai_view_id' => (int) $view_id,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Shortcode [twp_ai_summary] que muestra el resumen ejecutivo guardado (sin llamadas API en frontend).
	 *
	 * @return string
	 */
	public function render_summary_shortcode(): string {
		$summary = get_option( self::SUMMARY_OPTION, array() );
		if ( ! is_array( $summary ) || empty( $summary['text'] ) ) {
			return '';
		}

		ob_start();
		?>
		<aside class="testwp-ai-summary-box" style="padding:20px 24px;border-radius:14px;border:1px solid rgba(37,99,235,0.2);background:#f8fafc;">
			<h3 style="margin-top:0;font-size:1.05rem;"><?php esc_html_e( 'Resumen Inteligente de Reseñas', 'testimonios-wp' ); ?></h3>
			<div><?php echo wp_kses_post( (string) $summary['text'] ); ?></div>
		</aside>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Renderiza la página administrativa del Módulo de Inteligencia Artificial.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos para acceder a esta sección.', 'testimonios-wp' ) );
		}

		$cfg     = AiClient::get_settings();
		$summary = get_option( self::SUMMARY_OPTION, array() );
		$groups  = get_terms( array( 'taxonomy' => PostTypes::TAX_GROUP, 'hide_empty' => false ) );
		if ( is_wp_error( $groups ) ) {
			$groups = array();
		}
		?>
		<div class="wrap twp-wrap">
			<h1><?php esc_html_e( 'Inteligencia Artificial (BYOK — Claves Cifradas)', 'testimonios-wp' ); ?></h1>

			<?php $this->render_notices(); ?>

			<div class="twp-card">
				<h2><?php esc_html_e( '1. Configuración de Proveedor IA (AES-256)', 'testimonios-wp' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="twp_save_ai_settings" />
					<?php wp_nonce_field( 'twp_save_ai_settings_action' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="ai_provider"><?php esc_html_e( 'Proveedor', 'testimonios-wp' ); ?></label></th>
							<td>
								<select id="ai_provider" name="ai_provider">
									<option value="gemini" <?php selected( $cfg['provider'], 'gemini' ); ?>>Google Gemini</option>
									<option value="openai" <?php selected( $cfg['provider'], 'openai' ); ?>>OpenAI</option>
									<option value="groq" <?php selected( $cfg['provider'], 'groq' ); ?>>Groq</option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="ai_model"><?php esc_html_e( 'Modelo', 'testimonios-wp' ); ?></label></th>
							<td>
								<input type="text" class="regular-text" id="ai_model" name="ai_model" value="<?php echo esc_attr( $cfg['model'] ); ?>" placeholder="gemini-2.5-flash / gpt-4o-mini / llama-3.3-70b-versatile" />
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="ai_api_key"><?php esc_html_e( 'API Key (Cifrada en BD)', 'testimonios-wp' ); ?></label></th>
							<td>
								<input type="password" class="regular-text" id="ai_api_key" name="ai_api_key" value="" autocomplete="new-password" placeholder="<?php echo '' !== $cfg['api_key_enc'] ? esc_attr__( '•••••••••••••••• (guardada y cifrada)', 'testimonios-wp' ) : ''; ?>" />
								<?php if ( '' !== $cfg['api_key_enc'] ) : ?>
									<label style="margin-left:10px;"><input type="checkbox" name="clear_ai_key" value="1" /> <?php esc_html_e( 'Borrar API Key', 'testimonios-wp' ); ?></label>
								<?php endif; ?>
								<p class="description"><?php esc_html_e( 'Se cifra con AES-256-GCM/CBC usando AUTH_KEY/SECURE_AUTH_KEY y nunca se expone al navegador.', 'testimonios-wp' ); ?></p>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Guardar configuración IA', 'testimonios-wp' ) ); ?>
				</form>
			</div>

			<div class="twp-card">
				<h2><?php esc_html_e( '2. AI Review Summary (Resumen Ejecutivo)', 'testimonios-wp' ); ?></h2>
				<p><?php esc_html_e( 'Genera un resumen ejecutivo de tus testimonios publicados reales (sentimiento general, puntos fuertes y áreas de mejora). Usa el shortcode [twp_ai_summary] para mostrarlo en el frontend.', 'testimonios-wp' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
					<input type="hidden" name="action" value="twp_ai_generate_summary" />
					<?php wp_nonce_field( 'twp_ai_summary_action' ); ?>
					<select name="summary_group_id">
						<option value="0"><?php esc_html_e( 'Todos los grupos', 'testimonios-wp' ); ?></option>
						<?php foreach ( $groups as $term ) : ?>
							<option value="<?php echo esc_attr( (string) $term->term_id ); ?>"><?php echo esc_html( $term->name ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Generar resumen ahora', 'testimonios-wp' ); ?></button>
				</form>

				<?php if ( is_array( $summary ) && ! empty( $summary['text'] ) ) : ?>
					<div style="margin-top:16px;padding:16px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;">
						<p class="twp-muted" style="margin-top:0;">
							<?php
							printf(
								/* translators: 1: Review count, 2: Timestamp. */
								esc_html__( 'Basado en %1$d reseñas · Actualizado: %2$s', 'testimonios-wp' ),
								(int) ( $summary['count'] ?? 0 ),
								esc_html( (string) ( $summary['updated_at'] ?? '' ) )
							);
							?>
						</p>
						<?php echo wp_kses_post( (string) $summary['text'] ); ?>
					</div>
				<?php endif; ?>
			</div>

			<div class="twp-card">
				<h2><?php esc_html_e( '3. Build with AI (Generador de Vistas por Prompt)', 'testimonios-wp' ); ?></h2>
				<p><?php esc_html_e( 'Describe el diseño que necesitas y la IA creará automáticamente una Vista lista con su shortcode.', 'testimonios-wp' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="twp_ai_build_view" />
					<?php wp_nonce_field( 'twp_ai_build_view_action' ); ?>
					<textarea name="view_prompt" rows="3" class="large-text" placeholder="<?php esc_attr_e( 'Ej. Carrusel de 3 columnas con estrellas ámbar, tema oscuro elegante, tarjetas redondeadas y búsqueda AJAX.', 'testimonios-wp' ); ?>"></textarea>
					<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Crear Vista con IA', 'testimonios-wp' ); ?></button></p>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Redirige con un código de aviso.
	 *
	 * @param string $code Código de aviso.
	 * @param string $msg  Mensaje opcional.
	 */
	private function redirect_with_notice( string $code, string $msg = '' ): void {
		$args = array(
			'page'          => self::PAGE_SLUG,
			'twp_ai_notice' => $code,
		);
		if ( '' !== $msg ) {
			$args['twp_ai_msg'] = rawurlencode( $msg );
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Renderiza avisos administrativos del módulo IA.
	 */
	private function render_notices(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['twp_ai_notice'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$code = sanitize_key( wp_unslash( $_GET['twp_ai_notice'] ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg = isset( $_GET['twp_ai_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['twp_ai_msg'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$vid = isset( $_GET['twp_ai_view_id'] ) ? absint( $_GET['twp_ai_view_id'] ) : 0;

		if ( 'saved' === $code ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Configuración de IA guardada y cifrada correctamente.', 'testimonios-wp' ) . '</p></div>';
		} elseif ( 'summary_ok' === $code ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Resumen ejecutivo generado correctamente.', 'testimonios-wp' ) . '</p></div>';
		} elseif ( 'no_reviews' === $code ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'No hay testimonios publicados para analizar.', 'testimonios-wp' ) . '</p></div>';
		} elseif ( 'view_created' === $code && $vid > 0 ) {
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s <code>[twp_view id="%d"]</code> · <a href="%s">%s</a></p></div>',
				esc_html__( '¡Vista creada con IA! Shortcode:', 'testimonios-wp' ),
				$vid,
				esc_url( admin_url( 'post.php?action=edit&post=' . $vid ) ),
				esc_html__( 'Editar vista', 'testimonios-wp' )
			);
		} elseif ( 'error' === $code ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( '' !== $msg ? $msg : __( 'Ocurrió un error al procesar la solicitud de IA.', 'testimonios-wp' ) ) . '</p></div>';
		}
	}
}
