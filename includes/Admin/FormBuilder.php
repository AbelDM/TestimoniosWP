<?php
/**
 * Constructor de Formularios de Envío Ilimitados (CPT twp_form).
 *
 * Incluye modo inline/popup, campos configurables y ordenables,
 * notificaciones por email (admin, recibido, aprobado), Webhooks firmados HMAC-SHA256,
 * moderación por estrellas y Enlace Mágico / Código QR para WhatsApp.
 *
 * @package TestimoniosWP\Admin
 */

declare(strict_types=1);

namespace TestimoniosWP\Admin;

use TestimoniosWP\Core\Security;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gestor del CPT twp_form.
 */
final class FormBuilder {

	/**
	 * Slug del CPT de formularios.
	 */
	public const CPT_FORM = 'twp_form';

	/**
	 * Meta key principal de configuración del formulario.
	 */
	public const META_CONFIG = '_twp_form_config';

	/**
	 * Acción del nonce de guardado.
	 */
	private const NONCE_ACTION = 'twp_save_form_config';

	/**
	 * Campo del nonce.
	 */
	private const NONCE_FIELD = 'twp_form_config_nonce';

	/**
	 * Registra los hooks del Form Builder.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_post_type' ), 8 );

		if ( is_admin() ) {
			add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
			add_action( 'save_post_' . self::CPT_FORM, array( $this, 'save_config' ), 10, 2 );
			add_filter( 'manage_' . self::CPT_FORM . '_posts_columns', array( $this, 'customize_columns' ) );
			add_action( 'manage_' . self::CPT_FORM . '_posts_custom_column', array( $this, 'render_column' ), 10, 2 );
			add_filter( 'post_row_actions', array( $this, 'add_duplicate_action' ), 10, 2 );
			add_action( 'admin_action_twp_duplicate_form', array( $this, 'handle_duplicate' ) );
		}
	}

	/**
	 * Registra el CPT twp_form.
	 */
	public function register_post_type(): void {
		$labels = array(
			'name'               => _x( 'Formularios de Envío', 'post type general name', 'testimonios-wp' ),
			'singular_name'      => _x( 'Formulario', 'post type singular name', 'testimonios-wp' ),
			'add_new'            => __( 'Crear Formulario', 'testimonios-wp' ),
			'add_new_item'       => __( 'Crear Nuevo Formulario', 'testimonios-wp' ),
			'edit_item'          => __( 'Editar Formulario', 'testimonios-wp' ),
			'new_item'           => __( 'Nuevo Formulario', 'testimonios-wp' ),
			'all_items'          => __( 'Formularios', 'testimonios-wp' ),
			'search_items'       => __( 'Buscar formularios', 'testimonios-wp' ),
			'not_found'          => __( 'No se encontraron formularios.', 'testimonios-wp' ),
			'not_found_in_trash' => __( 'No hay formularios en la papelera.', 'testimonios-wp' ),
		);

		register_post_type(
			self::CPT_FORM,
			array(
				'labels'             => $labels,
				'public'             => false,
				'publicly_queryable' => false,
				'show_ui'            => true,
				'show_in_menu'       => false,
				'show_in_rest'       => false,
				'query_var'          => false,
				'rewrite'            => false,
				'capability_type'    => 'post',
				'supports'           => array( 'title' ),
			)
		);
	}

	/**
	 * Catálogo de campos disponibles en el formulario.
	 *
	 * @return array<string, array{label: string, enabled: bool, required: bool}>
	 */
	public static function get_default_fields(): array {
		return array(
			'author_name'    => array( 'label' => 'Nombre completo', 'enabled' => true, 'required' => true ),
			'title'          => array( 'label' => 'Título de tu testimonio', 'enabled' => true, 'required' => false ),
			'content'        => array( 'label' => 'Cuéntanos tu experiencia', 'enabled' => true, 'required' => true ),
			'author_role'    => array( 'label' => 'Cargo / Posición', 'enabled' => true, 'required' => false ),
			'author_company' => array( 'label' => 'Empresa / Organización', 'enabled' => true, 'required' => false ),
			'company_url'    => array( 'label' => 'Sitio web', 'enabled' => false, 'required' => false ),
			'location'       => array( 'label' => 'Ciudad', 'enabled' => false, 'required' => false ),
			'country'        => array( 'label' => 'País', 'enabled' => false, 'required' => false ),
			'avatar_upload'  => array( 'label' => 'Tu foto / Avatar', 'enabled' => true, 'required' => false ),
			'video_record'   => array( 'label' => 'Grabar o subir Video Testimonio', 'enabled' => true, 'required' => false ),
			'video_url'      => array( 'label' => 'Enlace de Video (YouTube / Vimeo)', 'enabled' => false, 'required' => false ),
			'consent'        => array( 'label' => 'Autorizo publicar mi testimonio en este sitio web', 'enabled' => true, 'required' => true ),
		);
	}

	/**
	 * Configuración por defecto de un formulario.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_config(): array {
		return array(
			'display_mode'          => 'inline', // inline | popup.
			'popup_button_label'    => 'Escribir un testimonio',
			'submit_button_label'   => 'Enviar testimonio',
			'success_message'       => '¡Gracias por tu testimonio! Lo hemos recibido correctamente.',
			'default_rating'        => 5,
			'assign_group_id'       => 0,
			'primary_color'         => '#2563eb',
			// Estilos completos de botones del formulario (Popup y Enviar).
			'btn_bg'                => '#2563eb',
			'btn_bg_hover'          => '#1d4ed8',
			'btn_text_color'        => '#ffffff',
			'btn_text_hover'        => '#ffffff',
			'btn_font_size'         => 15,
			'btn_font_weight'       => '600',
			'btn_radius'            => 10,
			'fields'                => self::get_default_fields(),
			// Moderación por formulario (-1 = heredar ajuste global).
			'auto_publish_override' => -1.0,
			// Emails.
			'notify_admin'          => true,
			'admin_emails'          => get_option( 'admin_email', '' ),
			'notify_client_recv'    => true,
			'client_recv_subject'   => 'Hemos recibido tu testimonio',
			'client_recv_body'      => "Hola {name},\n\nGracias por compartir tu experiencia con nosotros. Tu testimonio está en revisión y te avisaremos cuando sea publicado.",
			'notify_client_pub'     => true,
			'client_pub_subject'    => '¡Tu testimonio ya está publicado!',
			'client_pub_body'       => "Hola {name},\n\nNos alegra informarte que tu testimonio ha sido aprobado y publicado en nuestro sitio web. ¡Muchas gracias por tu confianza!",
			// Webhooks HMAC-SHA256.
			'webhook_enabled'       => false,
			'webhook_url'           => '',
			'webhook_secret_enc'    => '',
			'webhook_on_received'   => true,
			'webhook_on_approved'   => true,
		);
	}

	/**
	 * Devuelve la configuración normalizada de un formulario.
	 *
	 * @param int $form_id ID del formulario.
	 * @return array<string, mixed>
	 */
	public static function get_config( int $form_id ): array {
		$defaults = self::get_default_config();
		$saved    = get_post_meta( $form_id, self::META_CONFIG, true );
		if ( ! is_array( $saved ) ) {
			return $defaults;
		}

		$merged = array_merge( $defaults, $saved );
		if ( ! isset( $merged['fields'] ) || ! is_array( $merged['fields'] ) ) {
			$merged['fields'] = $defaults['fields'];
		} else {
			// Asegurar que existan todas las claves válidas manteniendo el orden guardado.
			$ordered = array();
			foreach ( $merged['fields'] as $k => $v ) {
				if ( isset( $defaults['fields'][ $k ] ) && is_array( $v ) ) {
					$ordered[ $k ] = array_merge( $defaults['fields'][ $k ], $v );
				}
			}
			foreach ( $defaults['fields'] as $k => $v ) {
				if ( ! isset( $ordered[ $k ] ) ) {
					$ordered[ $k ] = $v;
				}
			}
			$merged['fields'] = $ordered;
		}

		return $merged;
	}

	/**
	 * Devuelve el Enlace Mágico directo para recolectar testimonios desde móvil/WhatsApp.
	 *
	 * @param int $form_id ID del formulario.
	 * @return string
	 */
	public static function get_magic_link( int $form_id ): string {
		return add_query_arg( 'twp_collect', absint( $form_id ), home_url( '/' ) );
	}

	/**
	 * Registra los metaboxes del Form Builder.
	 */
	public function add_meta_boxes(): void {
		add_meta_box(
			'twp_form_share_box',
			__( 'Shortcode, Enlace Mágico y QR WhatsApp', 'testimonios-wp' ),
			array( $this, 'render_share_metabox' ),
			self::CPT_FORM,
			'side',
			'high'
		);

		add_meta_box(
			'twp_form_builder_box',
			__( 'Constructor de Formulario, Notificaciones y Webhooks HMAC', 'testimonios-wp' ),
			array( $this, 'render_builder_metabox' ),
			self::CPT_FORM,
			'normal',
			'high'
		);
	}

	/**
	 * Renderiza el metabox lateral con Shortcode, Enlace Mágico, QR local y botón WhatsApp.
	 *
	 * @param WP_Post $post Formulario actual.
	 */
	public function render_share_metabox( WP_Post $post ): void {
		$shortcode  = sprintf( '[twp_form id="%d"]', $post->ID );
		$magic_link = self::get_magic_link( $post->ID );
		$wa_text    = sprintf(
			/* translators: %s: Magic review collection URL. */
			__( '¡Hola! Nos encantaría conocer tu opinión. Déjanos tu testimonio en 1 minuto aquí: %s', 'testimonios-wp' ),
			$magic_link
		);
		$wa_url = 'https://wa.me/?text=' . rawurlencode( $wa_text );
		?>
		<p><strong><?php esc_html_e( 'Shortcode:', 'testimonios-wp' ); ?></strong></p>
		<input type="text" readonly class="widefat code" value="<?php echo esc_attr( $shortcode ); ?>" onclick="this.select();" />

		<p style="margin-top:12px;"><strong><?php esc_html_e( 'Enlace Mágico (Móvil / WhatsApp):', 'testimonios-wp' ); ?></strong></p>
		<input type="text" readonly class="widefat code" value="<?php echo esc_url( $magic_link ); ?>" onclick="this.select();" />

		<div class="twp-qr-box" data-twp-qr-url="<?php echo esc_url( $magic_link ); ?>" style="margin-top:12px;text-align:center;">
			<div data-twp-qr-canvas style="display:inline-block;padding:10px;background:#fff;border:1px solid #e2e8f0;border-radius:10px;"></div>
			<div style="margin-top:8px;display:flex;flex-direction:column;gap:6px;">
				<a href="<?php echo esc_url( $wa_url ); ?>" target="_blank" rel="noopener noreferrer" class="button twp-btn-whatsapp">
					<?php esc_html_e( 'Compartir enlace por WhatsApp', 'testimonios-wp' ); ?>
				</a>
				<button type="button" class="button button-secondary" data-twp-qr-download>
					<?php esc_html_e( 'Descargar QR (SVG)', 'testimonios-wp' ); ?>
				</button>
			</div>
		</div>
		<?php
	}

	/**
	 * Renderiza el metabox principal de configuración del formulario.
	 *
	 * @param WP_Post $post Formulario actual.
	 */
	public function render_builder_metabox( WP_Post $post ): void {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		$cfg    = self::get_config( $post->ID );
		$groups = get_terms(
			array(
				'taxonomy'   => PostTypes::TAX_GROUP,
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $groups ) ) {
			$groups = array();
		}
		?>
		<div class="twp-builder">
			<h3 class="twp-section-title"><?php esc_html_e( '1. Modo de Visualización y Comportamiento', 'testimonios-wp' ); ?></h3>
			<div class="twp-meta-grid">
				<div class="twp-field">
					<label for="twp_f_mode"><?php esc_html_e( 'Modo de visualización', 'testimonios-wp' ); ?></label>
					<select id="twp_f_mode" name="twp_fcfg[display_mode]">
						<option value="inline" <?php selected( (string) $cfg['display_mode'], 'inline' ); ?>><?php esc_html_e( 'En página (Inline)', 'testimonios-wp' ); ?></option>
						<option value="popup" <?php selected( (string) $cfg['display_mode'], 'popup' ); ?>><?php esc_html_e( 'Popup / Modal con botón', 'testimonios-wp' ); ?></option>
					</select>
				</div>

				<div class="twp-field">
					<label for="twp_f_popup_btn"><?php esc_html_e( 'Texto del botón Popup', 'testimonios-wp' ); ?></label>
					<input type="text" id="twp_f_popup_btn" name="twp_fcfg[popup_button_label]" value="<?php echo esc_attr( (string) $cfg['popup_button_label'] ); ?>" />
				</div>

				<div class="twp-field">
					<label for="twp_f_submit_btn"><?php esc_html_e( 'Texto del botón Enviar', 'testimonios-wp' ); ?></label>
					<input type="text" id="twp_f_submit_btn" name="twp_fcfg[submit_button_label]" value="<?php echo esc_attr( (string) $cfg['submit_button_label'] ); ?>" />
				</div>

				<div class="twp-field">
					<label for="twp_f_def_rating"><?php esc_html_e( 'Estrellas preseleccionadas', 'testimonios-wp' ); ?></label>
					<select id="twp_f_def_rating" name="twp_fcfg[default_rating]">
						<?php for ( $r = 5; $r >= 1; $r-- ) : ?>
							<option value="<?php echo esc_attr( (string) $r ); ?>" <?php selected( (int) $cfg['default_rating'], $r ); ?>><?php echo esc_html( $r . ' ★' ); ?></option>
						<?php endfor; ?>
					</select>
				</div>

				<div class="twp-field">
					<label for="twp_f_group"><?php esc_html_e( 'Asignar automáticamente al Grupo', 'testimonios-wp' ); ?></label>
					<select id="twp_f_group" name="twp_fcfg[assign_group_id]">
						<option value="0"><?php esc_html_e( '— Ninguno —', 'testimonios-wp' ); ?></option>
						<?php foreach ( $groups as $term ) : ?>
							<option value="<?php echo esc_attr( (string) $term->term_id ); ?>" <?php selected( (int) $cfg['assign_group_id'], (int) $term->term_id ); ?>><?php echo esc_html( $term->name ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>

				<div class="twp-field">
					<label for="twp_f_autopub"><?php esc_html_e( 'Auto-publicar por estrellas (Este formulario)', 'testimonios-wp' ); ?></label>
					<select id="twp_f_autopub" name="twp_fcfg[auto_publish_override]">
						<option value="-1" <?php selected( (float) $cfg['auto_publish_override'], -1.0 ); ?>><?php esc_html_e( 'Heredar ajuste global', 'testimonios-wp' ); ?></option>
						<option value="0" <?php selected( (float) $cfg['auto_publish_override'], 0.0 ); ?>><?php esc_html_e( 'Nunca auto-publicar (moderar todo)', 'testimonios-wp' ); ?></option>
						<option value="4" <?php selected( (float) $cfg['auto_publish_override'], 4.0 ); ?>>4.0 ★ o superior</option>
						<option value="4.5" <?php selected( (float) $cfg['auto_publish_override'], 4.5 ); ?>>4.5 ★ o superior</option>
						<option value="5" <?php selected( (float) $cfg['auto_publish_override'], 5.0 ); ?>>Solo 5.0 ★</option>
					</select>
				</div>

				<div class="twp-field">
					<label for="twp_f_color"><?php esc_html_e( 'Color Primario (Bordes / Foco)', 'testimonios-wp' ); ?></label>
					<input type="color" id="twp_f_color" name="twp_fcfg[primary_color]" value="<?php echo esc_attr( (string) $cfg['primary_color'] ); ?>" />
				</div>

				<div class="twp-field">
					<label for="twp_f_btn_bg"><?php esc_html_e( 'Botón: Color de Fondo', 'testimonios-wp' ); ?></label>
					<input type="color" id="twp_f_btn_bg" name="twp_fcfg[btn_bg]" value="<?php echo esc_attr( (string) $cfg['btn_bg'] ); ?>" />
				</div>

				<div class="twp-field">
					<label for="twp_f_btn_bg_hover"><?php esc_html_e( 'Botón: Fondo Hover', 'testimonios-wp' ); ?></label>
					<input type="color" id="twp_f_btn_bg_hover" name="twp_fcfg[btn_bg_hover]" value="<?php echo esc_attr( (string) $cfg['btn_bg_hover'] ); ?>" />
				</div>

				<div class="twp-field">
					<label for="twp_f_btn_text"><?php esc_html_e( 'Botón: Color de Texto', 'testimonios-wp' ); ?></label>
					<input type="color" id="twp_f_btn_text" name="twp_fcfg[btn_text_color]" value="<?php echo esc_attr( (string) $cfg['btn_text_color'] ); ?>" />
				</div>

				<div class="twp-field">
					<label for="twp_f_btn_text_hover"><?php esc_html_e( 'Botón: Color Texto Hover', 'testimonios-wp' ); ?></label>
					<input type="color" id="twp_f_btn_text_hover" name="twp_fcfg[btn_text_hover]" value="<?php echo esc_attr( (string) $cfg['btn_text_hover'] ); ?>" />
				</div>

				<div class="twp-field">
					<label for="twp_f_btn_size"><?php esc_html_e( 'Botón: Tamaño de Texto (px)', 'testimonios-wp' ); ?></label>
					<input type="number" id="twp_f_btn_size" min="11" max="28" name="twp_fcfg[btn_font_size]" value="<?php echo esc_attr( (string) $cfg['btn_font_size'] ); ?>" />
				</div>

				<div class="twp-field">
					<label for="twp_f_btn_weight"><?php esc_html_e( 'Botón: Grosor de Texto', 'testimonios-wp' ); ?></label>
					<select id="twp_f_btn_weight" name="twp_fcfg[btn_font_weight]">
						<?php foreach ( array( '400' => 'Normal (400)', '500' => 'Medium (500)', '600' => 'SemiBold (600)', '700' => 'Bold (700)', '800' => 'ExtraBold (800)' ) as $w => $wl ) : ?>
							<option value="<?php echo esc_attr( $w ); ?>" <?php selected( (string) $cfg['btn_font_weight'], $w ); ?>><?php echo esc_html( $wl ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>

				<div class="twp-field">
					<label for="twp_f_btn_radius"><?php esc_html_e( 'Botón: Radio de Borde (px)', 'testimonios-wp' ); ?></label>
					<input type="number" id="twp_f_btn_radius" min="0" max="50" name="twp_fcfg[btn_radius]" value="<?php echo esc_attr( (string) $cfg['btn_radius'] ); ?>" />
				</div>

				<div class="twp-field twp-field--wide">
					<label for="twp_f_success"><?php esc_html_e( 'Mensaje de éxito al enviar', 'testimonios-wp' ); ?></label>
					<input type="text" id="twp_f_success" name="twp_fcfg[success_message]" value="<?php echo esc_attr( (string) $cfg['success_message'] ); ?>" />
				</div>
			</div>

			<h3 class="twp-section-title"><?php esc_html_e( '2. Campos del Formulario (Arrastra para reordenar)', 'testimonios-wp' ); ?></h3>
			<div class="twp-form-fields-list" data-twp-sortable-fields>
				<?php foreach ( $cfg['fields'] as $field_key => $field_data ) : ?>
					<div class="twp-form-field-row" draggable="true" data-field-key="<?php echo esc_attr( (string) $field_key ); ?>">
						<span class="twp-drag-handle" title="<?php esc_attr_e( 'Arrastra para reordenar', 'testimonios-wp' ); ?>">&#9776;</span>
						<input type="hidden" name="twp_fcfg[field_order][]" value="<?php echo esc_attr( (string) $field_key ); ?>" />
						<label class="twp-check-item">
							<input type="checkbox" name="twp_fcfg[fields][<?php echo esc_attr( (string) $field_key ); ?>][enabled]" value="1" <?php checked( ! empty( $field_data['enabled'] ) ); ?> />
							<span><?php esc_html_e( 'Activo', 'testimonios-wp' ); ?></span>
						</label>
						<label class="twp-check-item">
							<input type="checkbox" name="twp_fcfg[fields][<?php echo esc_attr( (string) $field_key ); ?>][required]" value="1" <?php checked( ! empty( $field_data['required'] ) ); ?> />
							<span><?php esc_html_e( 'Obligatorio', 'testimonios-wp' ); ?></span>
						</label>
						<input type="text" name="twp_fcfg[fields][<?php echo esc_attr( (string) $field_key ); ?>][label]" value="<?php echo esc_attr( (string) $field_data['label'] ); ?>" />
						<code class="twp-muted"><?php echo esc_html( (string) $field_key ); ?></code>
					</div>
				<?php endforeach; ?>
			</div>

			<h3 class="twp-section-title"><?php esc_html_e( '3. Notificaciones por Correo Electrónico', 'testimonios-wp' ); ?></h3>
			<div class="twp-meta-grid">
				<div class="twp-field">
					<label><input type="checkbox" name="twp_fcfg[notify_admin]" value="1" <?php checked( ! empty( $cfg['notify_admin'] ) ); ?> /> <?php esc_html_e( 'Notificar al administrador', 'testimonios-wp' ); ?></label>
					<input type="text" name="twp_fcfg[admin_emails]" value="<?php echo esc_attr( (string) $cfg['admin_emails'] ); ?>" placeholder="admin@sitio.com, equipo@sitio.com" />
					<p class="description"><?php esc_html_e( 'Uno o varios correos separados por coma.', 'testimonios-wp' ); ?></p>
				</div>

				<div class="twp-field">
					<label><input type="checkbox" name="twp_fcfg[notify_client_recv]" value="1" <?php checked( ! empty( $cfg['notify_client_recv'] ) ); ?> /> <?php esc_html_e( 'Email al cliente: "Recibido / En revisión"', 'testimonios-wp' ); ?></label>
					<input type="text" name="twp_fcfg[client_recv_subject]" value="<?php echo esc_attr( (string) $cfg['client_recv_subject'] ); ?>" placeholder="Asunto..." />
					<textarea name="twp_fcfg[client_recv_body]" rows="3"><?php echo esc_textarea( (string) $cfg['client_recv_body'] ); ?></textarea>
				</div>

				<div class="twp-field twp-field--wide">
					<label><input type="checkbox" name="twp_fcfg[notify_client_pub]" value="1" <?php checked( ! empty( $cfg['notify_client_pub'] ) ); ?> /> <?php esc_html_e( 'Email al cliente: "Aprobado y publicado"', 'testimonios-wp' ); ?></label>
					<input type="text" name="twp_fcfg[client_pub_subject]" value="<?php echo esc_attr( (string) $cfg['client_pub_subject'] ); ?>" placeholder="Asunto..." />
					<textarea name="twp_fcfg[client_pub_body]" rows="3"><?php echo esc_textarea( (string) $cfg['client_pub_body'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Variables disponibles: {name}, {title}, {rating}, {site_name}.', 'testimonios-wp' ); ?></p>
				</div>
			</div>

			<h3 class="twp-section-title"><?php esc_html_e( '4. Webhooks Firmados (HMAC-SHA256) — Zapier / n8n / Make / Telegram', 'testimonios-wp' ); ?></h3>
			<div class="twp-meta-grid">
				<div class="twp-field">
					<label><input type="checkbox" name="twp_fcfg[webhook_enabled]" value="1" <?php checked( ! empty( $cfg['webhook_enabled'] ) ); ?> /> <?php esc_html_e( 'Activar Webhook saliente', 'testimonios-wp' ); ?></label>
					<label><input type="checkbox" name="twp_fcfg[webhook_on_received]" value="1" <?php checked( ! empty( $cfg['webhook_on_received'] ) ); ?> /> <?php esc_html_e( 'Disparar al recibir reseña', 'testimonios-wp' ); ?></label>
					<label><input type="checkbox" name="twp_fcfg[webhook_on_approved]" value="1" <?php checked( ! empty( $cfg['webhook_on_approved'] ) ); ?> /> <?php esc_html_e( 'Disparar al aprobar/publicar', 'testimonios-wp' ); ?></label>
				</div>

				<div class="twp-field">
					<label for="twp_f_wh_url"><?php esc_html_e( 'URL del Webhook (HTTPS)', 'testimonios-wp' ); ?></label>
					<input type="url" id="twp_f_wh_url" name="twp_fcfg[webhook_url]" value="<?php echo esc_url( (string) $cfg['webhook_url'] ); ?>" placeholder="https://hooks.zapier.com/..." />
				</div>

				<div class="twp-field">
					<label for="twp_f_wh_secret"><?php esc_html_e( 'Secreto de firma HMAC-SHA256 (Cifrado AES-256)', 'testimonios-wp' ); ?></label>
					<input type="password" id="twp_f_wh_secret" name="twp_fcfg[webhook_secret]" value="" autocomplete="new-password" placeholder="<?php echo ! empty( $cfg['webhook_secret_enc'] ) ? esc_attr__( '•••••••••••• (guardado y cifrado)', 'testimonios-wp' ) : esc_attr__( 'Clave secreta para cabecera X-TWP-Signature', 'testimonios-wp' ); ?>" />
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Guarda y sanitiza la configuración del formulario.
	 *
	 * @param int     $post_id ID del formulario.
	 * @param WP_Post $post    Post actual.
	 */
	public function save_config( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}

		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || self::CPT_FORM !== $post->post_type ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw      = isset( $_POST['twp_fcfg'] ) && is_array( $_POST['twp_fcfg'] ) ? wp_unslash( $_POST['twp_fcfg'] ) : array();
		$existing = self::get_config( $post_id );
		$defaults = self::get_default_fields();

		$mode = sanitize_key( (string) ( $raw['display_mode'] ?? 'inline' ) );

		// Reconstruir campos en el orden guardado.
		$order       = isset( $raw['field_order'] ) && is_array( $raw['field_order'] ) ? array_map( 'sanitize_key', $raw['field_order'] ) : array_keys( $defaults );
		$raw_fields  = isset( $raw['fields'] ) && is_array( $raw['fields'] ) ? $raw['fields'] : array();
		$clean_fields = array();

		foreach ( $order as $fk ) {
			if ( ! isset( $defaults[ $fk ] ) ) {
				continue;
			}
			$item = isset( $raw_fields[ $fk ] ) && is_array( $raw_fields[ $fk ] ) ? $raw_fields[ $fk ] : array();
			$clean_fields[ $fk ] = array(
				'label'    => sanitize_text_field( (string) ( $item['label'] ?? $defaults[ $fk ]['label'] ) ),
				'enabled'  => ! empty( $item['enabled'] ),
				'required' => ! empty( $item['required'] ),
			);
		}
		foreach ( $defaults as $fk => $def ) {
			if ( ! isset( $clean_fields[ $fk ] ) ) {
				$clean_fields[ $fk ] = $def;
			}
		}

		// Validar lista de emails de admin.
		$raw_emails   = array_map( 'trim', explode( ',', (string) ( $raw['admin_emails'] ?? '' ) ) );
		$valid_emails = array_values( array_filter( array_map( 'sanitize_email', $raw_emails ) ) );

		// URL Webhook HTTPS estricta.
		$wh_url = trim( esc_url_raw( (string) ( $raw['webhook_url'] ?? '' ) ) );
		if ( '' !== $wh_url && ! str_starts_with( strtolower( $wh_url ), 'https://' ) ) {
			$wh_url = '';
		}

		$wh_secret_enc = (string) ( $existing['webhook_secret_enc'] ?? '' );
		$new_secret    = trim( sanitize_text_field( (string) ( $raw['webhook_secret'] ?? '' ) ) );
		if ( '' !== $new_secret ) {
			$wh_secret_enc = Security::encrypt( $new_secret );
		}

		$auto_pub = isset( $raw['auto_publish_override'] ) ? (float) $raw['auto_publish_override'] : -1.0;
		if ( ! in_array( $auto_pub, array( -1.0, 0.0, 4.0, 4.5, 5.0 ), true ) ) {
			$auto_pub = -1.0;
		}

		$clean = array(
			'display_mode'          => in_array( $mode, array( 'inline', 'popup' ), true ) ? $mode : 'inline',
			'popup_button_label'    => sanitize_text_field( (string) ( $raw['popup_button_label'] ?? 'Escribir un testimonio' ) ),
			'submit_button_label'   => sanitize_text_field( (string) ( $raw['submit_button_label'] ?? 'Enviar testimonio' ) ),
			'success_message'       => sanitize_text_field( (string) ( $raw['success_message'] ?? '¡Gracias por tu testimonio!' ) ),
			'default_rating'        => max( 1, min( 5, absint( $raw['default_rating'] ?? 5 ) ) ),
			'assign_group_id'       => absint( $raw['assign_group_id'] ?? 0 ),
			'primary_color'         => sanitize_hex_color( (string) ( $raw['primary_color'] ?? '' ) ) ?: '#2563eb',
			'btn_bg'                => sanitize_hex_color( (string) ( $raw['btn_bg'] ?? '' ) ) ?: '#2563eb',
			'btn_bg_hover'          => sanitize_hex_color( (string) ( $raw['btn_bg_hover'] ?? '' ) ) ?: '#1d4ed8',
			'btn_text_color'        => sanitize_hex_color( (string) ( $raw['btn_text_color'] ?? '' ) ) ?: '#ffffff',
			'btn_text_hover'        => sanitize_hex_color( (string) ( $raw['btn_text_hover'] ?? '' ) ) ?: '#ffffff',
			'btn_font_size'         => max( 11, min( 28, absint( $raw['btn_font_size'] ?? 15 ) ) ),
			'btn_font_weight'       => in_array( (string) ( $raw['btn_font_weight'] ?? '600' ), array( '400', '500', '600', '700', '800' ), true ) ? (string) $raw['btn_font_weight'] : '600',
			'btn_radius'            => max( 0, min( 50, absint( $raw['btn_radius'] ?? 10 ) ) ),
			'fields'                => $clean_fields,
			'auto_publish_override' => $auto_pub,
			'notify_admin'          => ! empty( $raw['notify_admin'] ),
			'admin_emails'          => implode( ', ', $valid_emails ),
			'notify_client_recv'    => ! empty( $raw['notify_client_recv'] ),
			'client_recv_subject'   => sanitize_text_field( (string) ( $raw['client_recv_subject'] ?? '' ) ),
			'client_recv_body'      => sanitize_textarea_field( (string) ( $raw['client_recv_body'] ?? '' ) ),
			'notify_client_pub'     => ! empty( $raw['notify_client_pub'] ),
			'client_pub_subject'    => sanitize_text_field( (string) ( $raw['client_pub_subject'] ?? '' ) ),
			'client_pub_body'       => sanitize_textarea_field( (string) ( $raw['client_pub_body'] ?? '' ) ),
			'webhook_enabled'       => ! empty( $raw['webhook_enabled'] ),
			'webhook_url'           => $wh_url,
			'webhook_secret_enc'    => $wh_secret_enc,
			'webhook_on_received'   => ! empty( $raw['webhook_on_received'] ),
			'webhook_on_approved'   => ! empty( $raw['webhook_on_approved'] ),
		);

		update_post_meta( $post_id, self::META_CONFIG, $clean );
	}

	/**
	 * Columnas personalizadas del listado de formularios.
	 *
	 * @param array<string, string> $columns Columnas actuales.
	 * @return array<string, string>
	 */
	public function customize_columns( array $columns ): array {
		return array(
			'cb'             => $columns['cb'] ?? '<input type="checkbox" />',
			'title'          => esc_html__( 'Formulario', 'testimonios-wp' ),
			'twp_fshortcode' => esc_html__( 'Shortcode', 'testimonios-wp' ),
			'twp_fmagic'     => esc_html__( 'Enlace Mágico', 'testimonios-wp' ),
			'twp_fmode'      => esc_html__( 'Modo', 'testimonios-wp' ),
			'date'           => esc_html__( 'Fecha', 'testimonios-wp' ),
		);
	}

	/**
	 * Renderiza columnas del listado de formularios.
	 *
	 * @param string $column  Nombre de columna.
	 * @param int    $post_id ID del formulario.
	 */
	public function render_column( string $column, int $post_id ): void {
		if ( 'twp_fshortcode' === $column ) {
			printf( '<input type="text" readonly class="code" value="[twp_form id=&quot;%d&quot;]" onclick="this.select();" style="width:170px;" />', absint( $post_id ) );
		} elseif ( 'twp_fmagic' === $column ) {
			$link = self::get_magic_link( $post_id );
			printf( '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>', esc_url( $link ), esc_html__( 'Abrir enlace móvil', 'testimonios-wp' ) );
		} elseif ( 'twp_fmode' === $column ) {
			$cfg = self::get_config( $post_id );
			echo 'popup' === $cfg['display_mode'] ? esc_html__( 'Popup / Modal', 'testimonios-wp' ) : esc_html__( 'En página (Inline)', 'testimonios-wp' );
		}
	}

	/**
	 * Acción rápida "Duplicar" en el listado de formularios.
	 *
	 * @param array<string, string> $actions Acciones actuales.
	 * @param WP_Post               $post    Post actual.
	 * @return array<string, string>
	 */
	public function add_duplicate_action( mixed $actions, mixed $post ): mixed {
		if ( ! is_array( $actions ) || ! $post instanceof WP_Post || self::CPT_FORM !== $post->post_type || ! current_user_can( 'edit_posts' ) ) {
			return $actions;
		}

		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'twp_duplicate_form',
					'post_id' => $post->ID,
				),
				admin_url( 'admin.php' )
			),
			'twp_duplicate_form_' . $post->ID
		);

		$actions['twp_duplicate'] = sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Duplicar', 'testimonios-wp' ) );
		return $actions;
	}

	/**
	 * Duplica un formulario con toda su configuración.
	 */
	public function handle_duplicate(): void {
		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;
		if ( $post_id <= 0 ) {
			wp_die( esc_html__( 'ID de formulario no válido.', 'testimonios-wp' ), 400 );
		}

		Security::verify_admin_action( 'twp_duplicate_form_' . $post_id, '_wpnonce', 'edit_posts' );

		$original = get_post( $post_id );
		if ( ! $original instanceof WP_Post || self::CPT_FORM !== $original->post_type ) {
			wp_die( esc_html__( 'Formulario no encontrado.', 'testimonios-wp' ), 404 );
		}

		$new_id = wp_insert_post(
			array(
				'post_type'   => self::CPT_FORM,
				'post_title'  => $original->post_title . ' ' . __( '(Copia)', 'testimonios-wp' ),
				'post_status' => 'publish',
				'post_author' => get_current_user_id(),
			),
			true
		);

		if ( is_wp_error( $new_id ) ) {
			wp_die( esc_html( $new_id->get_error_message() ), 500 );
		}

		update_post_meta( $new_id, self::META_CONFIG, self::get_config( $post_id ) );

		wp_safe_redirect( admin_url( 'post.php?action=edit&post=' . $new_id ) );
		exit;
	}
}
