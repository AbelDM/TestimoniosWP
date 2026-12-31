<?php
/**
 * Página de Ajustes de TestimoniosWP (General, Seguridad Anti-Spam,
 * Actualizaciones por GitHub con botón manual y Soporte WhatsApp).
 *
 * @package TestimoniosWP\Admin
 */

declare(strict_types=1);

namespace TestimoniosWP\Admin;

use TestimoniosWP\Core\Activator;
use TestimoniosWP\Core\Security;
use TestimoniosWP\Core\Updater;
use TestimoniosWP\Frontend\QueryBuilder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gestor de Ajustes del plugin.
 */
final class Settings {

	/**
	 * Slug de la página de ajustes.
	 */
	public const PAGE_SLUG = 'testwp-settings';

	/**
	 * Registra hooks de guardado seguro de ajustes.
	 */
	public function register(): void {
		add_action( 'admin_post_testwp_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_testwp_flush_cache', array( $this, 'handle_flush_cache' ) );
	}

	/**
	 * Vacía manualmente la caché de consultas del plugin.
	 */
	public function handle_flush_cache(): void {
		Security::verify_admin_action( 'testwp_flush_cache_action', '_wpnonce', 'manage_options' );

		QueryBuilder::flush_cache();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'              => self::PAGE_SLUG,
					'tab'               => 'general',
					'twp_cache_flushed' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Devuelve los ajustes combinados con los valores por defecto.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_all(): array {
		$saved = get_option( 'testwp_settings', array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		return array_merge( Activator::get_default_settings(), $saved );
	}

	/**
	 * Procesa y guarda los ajustes validando nonce y capacidad manage_options.
	 */
	public function handle_save_settings(): void {
		Security::verify_admin_action( 'testwp_save_settings_action', '_wpnonce', 'manage_options' );

		$tab      = isset( $_POST['twp_tab'] ) ? sanitize_key( wp_unslash( $_POST['twp_tab'] ) ) : 'general';
		$settings = self::get_all();

		if ( 'general' === $tab ) {
			$raw_status = isset( $_POST['default_submission_status'] ) ? sanitize_key( wp_unslash( $_POST['default_submission_status'] ) ) : 'pending';
			$settings['default_submission_status'] = in_array( $raw_status, array( 'pending', 'draft', 'private', 'publish' ), true ) ? $raw_status : 'pending';

			$auto_pub = isset( $_POST['auto_publish_min_rating'] ) ? (float) wp_unslash( $_POST['auto_publish_min_rating'] ) : 0.0;
			$settings['auto_publish_min_rating'] = ( $auto_pub >= 0.0 && $auto_pub <= 5.0 ) ? round( $auto_pub * 2 ) / 2 : 0.0;

			$settings['verified_label']           = isset( $_POST['verified_label'] ) ? sanitize_text_field( wp_unslash( $_POST['verified_label'] ) ) : 'Cliente Verificado';
			$settings['default_avatar_url']       = isset( $_POST['default_avatar_url'] ) ? esc_url_raw( wp_unslash( $_POST['default_avatar_url'] ) ) : '';
			$settings['max_image_size_mb']        = max( 1, min( 25, absint( $_POST['max_image_size_mb'] ?? 5 ) ) );
			$settings['max_video_size_mb']        = max( 5, min( 200, absint( $_POST['max_video_size_mb'] ?? 30 ) ) );
			$settings['max_video_duration_sec']   = max( 10, min( 300, absint( $_POST['max_video_duration_sec'] ?? 90 ) ) );
			$settings['enable_schema_jsonld']     = ! empty( $_POST['enable_schema_jsonld'] );
			$settings['avoid_duplicate_schema']   = ! empty( $_POST['avoid_duplicate_schema'] );
			$settings['enable_cache']             = ! empty( $_POST['enable_cache'] );
			$settings['delete_data_on_uninstall'] = ! empty( $_POST['delete_data_on_uninstall'] );
		} elseif ( 'security' === $tab ) {
			$settings['enable_honeypot']           = ! empty( $_POST['enable_honeypot'] );
			$settings['rate_limit_max_requests']   = max( 1, min( 100, absint( $_POST['rate_limit_max_requests'] ?? 5 ) ) );
			$settings['rate_limit_window_seconds'] = max( 60, min( 86400, absint( $_POST['rate_limit_window_seconds'] ?? 3600 ) ) );

			$raw_provider = isset( $_POST['captcha_provider'] ) ? sanitize_key( wp_unslash( $_POST['captcha_provider'] ) ) : 'none';
			$settings['captcha_provider'] = in_array( $raw_provider, array( 'none', 'recaptcha_v2', 'recaptcha_v3', 'turnstile' ), true ) ? $raw_provider : 'none';

			$settings['captcha_site_key'] = isset( $_POST['captcha_site_key'] ) ? sanitize_text_field( wp_unslash( $_POST['captcha_site_key'] ) ) : '';

			$raw_secret = isset( $_POST['captcha_secret_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['captcha_secret_key'] ) ) ) : '';
			if ( '' !== $raw_secret ) {
				$settings['captcha_secret_key_enc'] = Security::encrypt( $raw_secret );
			} elseif ( ! empty( $_POST['clear_captcha_secret'] ) ) {
				$settings['captcha_secret_key_enc'] = '';
			}

			$threshold = isset( $_POST['recaptcha_v3_threshold'] ) ? (float) wp_unslash( $_POST['recaptcha_v3_threshold'] ) : 0.5;
			$settings['recaptcha_v3_threshold'] = max( 0.1, min( 0.9, $threshold ) );
		} elseif ( 'updates' === $tab ) {
			$raw_url = isset( $_POST['github_info_url'] ) ? trim( esc_url_raw( wp_unslash( $_POST['github_info_url'] ) ) ) : '';
			if ( '' === $raw_url || str_starts_with( strtolower( $raw_url ), 'https://' ) ) {
				$settings['github_info_url'] = $raw_url;
				delete_transient( Updater::CACHE_KEY );
			}
		}

		update_option( 'testwp_settings', $settings );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'        => self::PAGE_SLUG,
					'tab'         => $tab,
					'twp_updated' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Renderiza la página de ajustes por pestañas.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos para acceder a los ajustes.', 'testimonios-wp' ) );
		}

		$tab      = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
		$tab      = in_array( $tab, array( 'general', 'security', 'updates' ), true ) ? $tab : 'general';
		$settings = self::get_all();
		?>
		<div class="wrap twp-wrap">
			<h1><?php esc_html_e( 'Ajustes de TestimoniosWP', 'testimonios-wp' ); ?></h1>

			<?php $this->render_notices(); ?>

			<nav class="nav-tab-wrapper twp-tabs">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&tab=general' ) ); ?>" class="nav-tab <?php echo 'general' === $tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'General y Moderación', 'testimonios-wp' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&tab=security' ) ); ?>" class="nav-tab <?php echo 'security' === $tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Seguridad y Anti-Spam', 'testimonios-wp' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&tab=updates' ) ); ?>" class="nav-tab <?php echo 'updates' === $tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Actualizaciones (GitHub)', 'testimonios-wp' ); ?>
				</a>
			</nav>

			<div class="twp-card">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="testwp_save_settings" />
					<input type="hidden" name="twp_tab" value="<?php echo esc_attr( $tab ); ?>" />
					<?php wp_nonce_field( 'testwp_save_settings_action' ); ?>

					<?php if ( 'general' === $tab ) : ?>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="default_submission_status"><?php esc_html_e( 'Estado por defecto de nuevas reseñas', 'testimonios-wp' ); ?></label></th>
								<td>
									<select id="default_submission_status" name="default_submission_status">
										<option value="pending" <?php selected( (string) $settings['default_submission_status'], 'pending' ); ?>><?php esc_html_e( 'Pendiente de revisión (Recomendado)', 'testimonios-wp' ); ?></option>
										<option value="draft" <?php selected( (string) $settings['default_submission_status'], 'draft' ); ?>><?php esc_html_e( 'Borrador', 'testimonios-wp' ); ?></option>
										<option value="private" <?php selected( (string) $settings['default_submission_status'], 'private' ); ?>><?php esc_html_e( 'Privado', 'testimonios-wp' ); ?></option>
										<option value="publish" <?php selected( (string) $settings['default_submission_status'], 'publish' ); ?>><?php esc_html_e( 'Publicado inmediatamente', 'testimonios-wp' ); ?></option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="auto_publish_min_rating"><?php esc_html_e( 'Auto-publicar si calificación ≥', 'testimonios-wp' ); ?></label></th>
								<td>
									<select id="auto_publish_min_rating" name="auto_publish_min_rating">
										<option value="0" <?php selected( (float) $settings['auto_publish_min_rating'], 0.0 ); ?>><?php esc_html_e( 'Desactivado (moderar todas)', 'testimonios-wp' ); ?></option>
										<option value="4" <?php selected( (float) $settings['auto_publish_min_rating'], 4.0 ); ?>>4.0 ★ o superior</option>
										<option value="4.5" <?php selected( (float) $settings['auto_publish_min_rating'], 4.5 ); ?>>4.5 ★ o superior</option>
										<option value="5" <?php selected( (float) $settings['auto_publish_min_rating'], 5.0 ); ?>>Solo 5.0 ★</option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="verified_label"><?php esc_html_e( 'Texto de etiqueta verificado', 'testimonios-wp' ); ?></label></th>
								<td><input type="text" class="regular-text" id="verified_label" name="verified_label" value="<?php echo esc_attr( (string) $settings['verified_label'] ); ?>" /></td>
							</tr>
							<tr>
								<th scope="row"><label for="default_avatar_url"><?php esc_html_e( 'Foto por defecto (testimonios sin imagen)', 'testimonios-wp' ); ?></label></th>
								<td>
									<div class="twp-media-row" style="max-width:520px;">
										<input type="url" class="regular-text" id="default_avatar_url" name="default_avatar_url" value="<?php echo esc_url( (string) ( $settings['default_avatar_url'] ?? '' ) ); ?>" placeholder="https://..." />
										<button type="button" class="button button-secondary" data-twp-media-target="#default_avatar_url"><?php esc_html_e( 'Subir / Elegir foto', 'testimonios-wp' ); ?></button>
									</div>
									<?php if ( ! empty( $settings['default_avatar_url'] ) ) : ?>
										<div style="margin-top:8px;">
											<img src="<?php echo esc_url( (string) $settings['default_avatar_url'] ); ?>" alt="" style="width:64px;height:64px;object-fit:cover;border-radius:50%;border:1px solid #cbd5e1;" />
										</div>
									<?php endif; ?>
									<p class="description"><?php esc_html_e( 'Se mostrará automáticamente en las tarjetas de testimonios que no tengan foto propia.', 'testimonios-wp' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Límites de archivos (Formularios)', 'testimonios-wp' ); ?></th>
								<td>
									<label><?php esc_html_e( 'Imagen máx (MB):', 'testimonios-wp' ); ?> <input type="number" class="small-text" min="1" max="25" name="max_image_size_mb" value="<?php echo esc_attr( (string) $settings['max_image_size_mb'] ); ?>" /></label>
									&nbsp;&nbsp;
									<label><?php esc_html_e( 'Video máx (MB):', 'testimonios-wp' ); ?> <input type="number" class="small-text" min="5" max="200" name="max_video_size_mb" value="<?php echo esc_attr( (string) $settings['max_video_size_mb'] ); ?>" /></label>
									&nbsp;&nbsp;
									<label><?php esc_html_e( 'Duración máx WebRTC (seg):', 'testimonios-wp' ); ?> <input type="number" class="small-text" min="10" max="300" name="max_video_duration_sec" value="<?php echo esc_attr( (string) $settings['max_video_duration_sec'] ); ?>" /></label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'SEO Schema JSON-LD y Caché', 'testimonios-wp' ); ?></th>
								<td>
									<label><input type="checkbox" name="enable_schema_jsonld" value="1" <?php checked( ! empty( $settings['enable_schema_jsonld'] ) ); ?> /> <?php esc_html_e( 'Activar Rich Snippets JSON-LD (AggregateRating + Review)', 'testimonios-wp' ); ?></label><br>
									<label><input type="checkbox" name="avoid_duplicate_schema" value="1" <?php checked( ! empty( $settings['avoid_duplicate_schema'] ) ); ?> /> <?php esc_html_e( 'Evitar duplicar Schema si otro plugin SEO ya lo emite', 'testimonios-wp' ); ?></label><br>
									<label><input type="checkbox" name="enable_cache" value="1" <?php checked( ! empty( $settings['enable_cache'] ) ); ?> /> <?php esc_html_e( 'Activar caché de consultas con Transients', 'testimonios-wp' ); ?></label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Desinstalación', 'testimonios-wp' ); ?></th>
								<td>
									<label><input type="checkbox" name="delete_data_on_uninstall" value="1" <?php checked( ! empty( $settings['delete_data_on_uninstall'] ) ); ?> /> <?php esc_html_e( 'Eliminar permanentemente todos los testimonios y ajustes al desinstalar el plugin', 'testimonios-wp' ); ?></label>
								</td>
							</tr>
						</table>

					<?php elseif ( 'security' === $tab ) : ?>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Campo Honeypot Anti-Bot', 'testimonios-wp' ); ?></th>
								<td>
									<label><input type="checkbox" name="enable_honeypot" value="1" <?php checked( ! empty( $settings['enable_honeypot'] ) ); ?> /> <?php esc_html_e( 'Activar trampa Honeypot invisible en todos los formularios públicos', 'testimonios-wp' ); ?></label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Rate Limiting por IP', 'testimonios-wp' ); ?></th>
								<td>
									<label><?php esc_html_e( 'Máximo de envíos:', 'testimonios-wp' ); ?> <input type="number" class="small-text" min="1" max="100" name="rate_limit_max_requests" value="<?php echo esc_attr( (string) $settings['rate_limit_max_requests'] ); ?>" /></label>
									&nbsp;<?php esc_html_e( 'cada', 'testimonios-wp' ); ?>&nbsp;
									<label><input type="number" class="small-text" min="60" max="86400" name="rate_limit_window_seconds" value="<?php echo esc_attr( (string) $settings['rate_limit_window_seconds'] ); ?>" /> <?php esc_html_e( 'segundos', 'testimonios-wp' ); ?></label>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="captcha_provider"><?php esc_html_e( 'Proveedor Anti-Spam (CAPTCHA)', 'testimonios-wp' ); ?></label></th>
								<td>
									<select id="captcha_provider" name="captcha_provider">
										<option value="none" <?php selected( (string) $settings['captcha_provider'], 'none' ); ?>><?php esc_html_e( 'Desactivado (Solo Honeypot + Rate Limit)', 'testimonios-wp' ); ?></option>
										<option value="turnstile" <?php selected( (string) $settings['captcha_provider'], 'turnstile' ); ?>>Cloudflare Turnstile</option>
										<option value="recaptcha_v2" <?php selected( (string) $settings['captcha_provider'], 'recaptcha_v2' ); ?>>Google reCAPTCHA v2</option>
										<option value="recaptcha_v3" <?php selected( (string) $settings['captcha_provider'], 'recaptcha_v3' ); ?>>Google reCAPTCHA v3</option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="captcha_site_key"><?php esc_html_e( 'Site Key (Clave pública)', 'testimonios-wp' ); ?></label></th>
								<td><input type="text" class="regular-text" id="captcha_site_key" name="captcha_site_key" value="<?php echo esc_attr( (string) $settings['captcha_site_key'] ); ?>" /></td>
							</tr>
							<tr>
								<th scope="row"><label for="captcha_secret_key"><?php esc_html_e( 'Secret Key (Cifrada AES-256)', 'testimonios-wp' ); ?></label></th>
								<td>
									<input type="password" class="regular-text" id="captcha_secret_key" name="captcha_secret_key" value="" autocomplete="new-password" placeholder="<?php echo ! empty( $settings['captcha_secret_key_enc'] ) ? esc_attr__( '•••••••••••••••• (guardada y cifrada)', 'testimonios-wp' ) : ''; ?>" />
									<?php if ( ! empty( $settings['captcha_secret_key_enc'] ) ) : ?>
										<label style="margin-left:10px;"><input type="checkbox" name="clear_captcha_secret" value="1" /> <?php esc_html_e( 'Borrar clave guardada', 'testimonios-wp' ); ?></label>
									<?php endif; ?>
									<p class="description"><?php esc_html_e( 'Se cifra en base de datos con AES-256-GCM/CBC y nunca se envía al navegador.', 'testimonios-wp' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="recaptcha_v3_threshold"><?php esc_html_e( 'Umbral reCAPTCHA v3 (0.1 - 0.9)', 'testimonios-wp' ); ?></label></th>
								<td><input type="number" step="0.1" min="0.1" max="0.9" class="small-text" id="recaptcha_v3_threshold" name="recaptcha_v3_threshold" value="<?php echo esc_attr( (string) $settings['recaptcha_v3_threshold'] ); ?>" /></td>
							</tr>
						</table>

					<?php elseif ( 'updates' === $tab ) : ?>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Versión instalada', 'testimonios-wp' ); ?></th>
								<td><strong>v<?php echo esc_html( TESTWP_VERSION ); ?></strong></td>
							</tr>
							<tr>
								<th scope="row"><label for="github_info_url"><?php esc_html_e( 'URL de info.json (GitHub Releases)', 'testimonios-wp' ); ?></label></th>
								<td>
									<input type="url" class="large-text" id="github_info_url" name="github_info_url" value="<?php echo esc_url( (string) $settings['github_info_url'] ); ?>" />
									<p class="description"><?php esc_html_e( 'Debe usar HTTPS. TestimoniosWP consulta este archivo con wp_safe_remote_get() y lo integra con el actualizador nativo de WordPress.', 'testimonios-wp' ); ?></p>
								</td>
							</tr>
						</table>
					<?php endif; ?>

					<?php submit_button( __( 'Guardar cambios', 'testimonios-wp' ) ); ?>
				</form>

				<?php if ( 'general' === $tab ) : ?>
					<hr />
					<h3><?php esc_html_e( 'Caché de Consultas', 'testimonios-wp' ); ?></h3>
					<p><?php esc_html_e( 'Vacía los transients de consultas y estadísticas si necesitas regenerar los conteos inmediatamente.', 'testimonios-wp' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="testwp_flush_cache" />
						<?php wp_nonce_field( 'testwp_flush_cache_action' ); ?>
						<button type="submit" class="button button-secondary">
							<?php esc_html_e( 'Vaciar caché', 'testimonios-wp' ); ?>
						</button>
					</form>
				<?php elseif ( 'updates' === $tab ) : ?>
					<hr />
					<h3><?php esc_html_e( 'Comprobación manual de actualizaciones', 'testimonios-wp' ); ?></h3>
					<p><?php esc_html_e( 'Limpia la caché de actualizaciones y consulta inmediatamente el manifiesto info.json en GitHub.', 'testimonios-wp' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="testwp_check_updates" />
						<?php wp_nonce_field( 'testwp_check_updates_action' ); ?>
						<button type="submit" class="button button-secondary">
							<?php esc_html_e( 'Buscar actualizaciones ahora', 'testimonios-wp' ); ?>
						</button>
					</form>
				<?php endif; ?>
			</div>

			<div class="twp-footer-support">
				<span><?php esc_html_e( 'Desarrollado por Abel Daza.', 'testimonios-wp' ); ?></span>
				<a href="<?php echo esc_url( TESTESTWP_SUPPORT_WHATSAPP_URL ); ?>" target="_blank" rel="noopener noreferrer">
					<?php
					printf(
						/* translators: %s: Support WhatsApp number. */
						esc_html__( 'Soporte técnico por WhatsApp: %s', 'testimonios-wp' ),
						esc_html( TESTWP_SUPPORT_WHATSAPP )
					);
					?>
				</a>
			</div>
		</div>
		<?php
	}

	/**
	 * Muestra avisos administrativos seguros tras guardar ajustes o comprobar actualizaciones.
	 */
	private function render_notices(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['twp_updated'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Ajustes guardados correctamente.', 'testimonios-wp' ) . '</p></div>';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['twp_cache_flushed'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Caché de TestimoniosWP vaciada correctamente.', 'testimonios-wp' ) . '</p></div>';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['twp_update_status'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$status = sanitize_key( wp_unslash( $_GET['twp_update_status'] ) );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$remote_ver = isset( $_GET['twp_remote_ver'] ) ? sanitize_text_field( wp_unslash( $_GET['twp_remote_ver'] ) ) : '';

			if ( 'available' === $status ) {
				printf(
					'<div class="notice notice-info is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
					sprintf(
						/* translators: %s: Remote version string. */
						esc_html__( 'Hay una nueva versión disponible de TestimoniosWP: v%s.', 'testimonios-wp' ),
						esc_html( $remote_ver )
					),
					esc_url( admin_url( 'plugins.php' ) ),
					esc_html__( 'Ir a Plugins para actualizar', 'testimonios-wp' )
				);
			} elseif ( 'up_to_date' === $status ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'TestimoniosWP está actualizado a la última versión disponible.', 'testimonios-wp' ) . '</p></div>';
			} else {
				echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'No se pudo obtener info.json desde la URL configurada. Verifica que el release exista y sea accesible por HTTPS.', 'testimonios-wp' ) . '</p></div>';
			}
		}
	}
}
