<?php
/**
 * Metaboxes completos del CPT twp_testimonial (16+ campos del revisor,
 * 25+ perfiles sociales SVG, Video Testimonio y Campos Personalizados Ilimitados).
 *
 * @package TestimoniosWP\Admin
 */

declare(strict_types=1);

namespace TestimoniosWP\Admin;

use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gestor de Metaboxes para Testimonios.
 */
final class Metaboxes {

	/**
	 * Acción del nonce de guardado.
	 */
	private const NONCE_ACTION = 'twp_save_testimonial_meta';

	/**
	 * Campo del nonce.
	 */
	private const NONCE_FIELD = 'twp_testimonial_meta_nonce';

	/**
	 * Registra los hooks de metaboxes.
	 */
	public function register(): void {
		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
		add_action( 'save_post_' . PostTypes::CPT_TESTIMONIAL, array( $this, 'save_meta_boxes' ), 10, 2 );
	}

	/**
	 * Devuelve el catálogo de 26 redes sociales soportadas.
	 *
	 * @return array<string, string>
	 */
	public static function get_social_networks(): array {
		return array(
			'website'     => 'Sitio Web',
			'facebook'    => 'Facebook',
			'x'           => 'X (Twitter)',
			'instagram'   => 'Instagram',
			'linkedin'    => 'LinkedIn',
			'youtube'     => 'YouTube',
			'tiktok'      => 'TikTok',
			'whatsapp'    => 'WhatsApp',
			'telegram'    => 'Telegram',
			'threads'     => 'Threads',
			'github'      => 'GitHub',
			'behance'     => 'Behance',
			'dribbble'    => 'Dribbble',
			'pinterest'   => 'Pinterest',
			'reddit'      => 'Reddit',
			'snapchat'    => 'Snapchat',
			'medium'      => 'Medium',
			'vimeo'       => 'Vimeo',
			'twitch'      => 'Twitch',
			'discord'     => 'Discord',
			'spotify'     => 'Spotify',
			'soundcloud'  => 'SoundCloud',
			'google'      => 'Google Reviews',
			'trustpilot'  => 'Trustpilot',
			'tripadvisor' => 'TripAdvisor',
			'yelp'        => 'Yelp',
		);
	}

	/**
	 * Devuelve el catálogo de países con bandera emoji.
	 *
	 * @return array<string, string>
	 */
	public static function get_countries(): array {
		return array(
			''   => __( '— Seleccionar país —', 'testimonios-wp' ),
			'PE' => '🇵🇪 Perú',
			'ES' => '🇪🇸 España',
			'MX' => '🇲🇽 México',
			'CO' => '🇨🇴 Colombia',
			'AR' => '🇦🇷 Argentina',
			'CL' => '🇨🇱 Chile',
			'EC' => '🇪🇨 Ecuador',
			'BO' => '🇧🇴 Bolivia',
			'UY' => '🇺🇾 Uruguay',
			'PY' => '🇵🇾 Paraguay',
			'VE' => '🇻🇪 Venezuela',
			'CR' => '🇨🇷 Costa Rica',
			'PA' => '🇵🇦 Panamá',
			'GT' => '🇬🇹 Guatemala',
			'DO' => '🇩🇴 República Dominicana',
			'US' => '🇺🇸 Estados Unidos',
			'CA' => '🇨🇦 Canadá',
			'BR' => '🇧🇷 Brasil',
			'GB' => '🇬🇧 Reino Unido',
			'DE' => '🇩🇪 Alemania',
			'FR' => '🇫🇷 Francia',
			'IT' => '🇮🇹 Italia',
			'PT' => '🇵🇹 Portugal',
			'AU' => '🇦🇺 Australia',
		);
	}

	/**
	 * Registra los metaboxes en la pantalla de edición de twp_testimonial.
	 */
	public function add_meta_boxes(): void {
		add_meta_box(
			'twp_reviewer_details',
			__( 'Información del Revisor y Valoración', 'testimonios-wp' ),
			array( $this, 'render_reviewer_metabox' ),
			PostTypes::CPT_TESTIMONIAL,
			'normal',
			'high'
		);

		add_meta_box(
			'twp_video_testimonial',
			__( 'Video Testimonio (YouTube, Vimeo o MP4/WebM)', 'testimonios-wp' ),
			array( $this, 'render_video_metabox' ),
			PostTypes::CPT_TESTIMONIAL,
			'normal',
			'default'
		);

		add_meta_box(
			'twp_social_profiles_box',
			__( 'Perfiles Sociales del Revisor (26 redes)', 'testimonios-wp' ),
			array( $this, 'render_social_metabox' ),
			PostTypes::CPT_TESTIMONIAL,
			'normal',
			'default'
		);

		add_meta_box(
			'twp_custom_fields_box',
			__( 'Campos Personalizados Ilimitados', 'testimonios-wp' ),
			array( $this, 'render_custom_fields_metabox' ),
			PostTypes::CPT_TESTIMONIAL,
			'normal',
			'default'
		);
	}

	/**
	 * Renderiza el metabox principal con los datos del revisor.
	 *
	 * @param WP_Post $post Objeto testimonio actual.
	 */
	public function render_reviewer_metabox( WP_Post $post ): void {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		$author_name    = (string) get_post_meta( $post->ID, '_twp_author_name', true );
		$author_email   = (string) get_post_meta( $post->ID, '_twp_author_email', true );
		$author_role    = (string) get_post_meta( $post->ID, '_twp_author_role', true );
		$author_company = (string) get_post_meta( $post->ID, '_twp_author_company', true );
		$company_url    = (string) get_post_meta( $post->ID, '_twp_company_url', true );
		$rating         = (string) get_post_meta( $post->ID, '_twp_rating', true );
		$rating_val     = '' === $rating ? '5.0' : $rating;
		$avatar_shape   = (string) get_post_meta( $post->ID, '_twp_avatar_shape', true );
		$location       = (string) get_post_meta( $post->ID, '_twp_location', true );
		$country_code   = (string) get_post_meta( $post->ID, '_twp_country_code', true );
		$phone          = (string) get_post_meta( $post->ID, '_twp_phone', true );
		$custom_date    = (string) get_post_meta( $post->ID, '_twp_testimonial_date', true );
		$verified       = (bool) get_post_meta( $post->ID, '_twp_verified', true );

		$countries = self::get_countries();
		?>
		<div class="twp-meta-grid">
			<div class="twp-field">
				<label for="twp_author_name"><?php esc_html_e( 'Nombre completo *', 'testimonios-wp' ); ?></label>
				<input type="text" id="twp_author_name" name="twp_author_name" value="<?php echo esc_attr( $author_name ); ?>" placeholder="Ej. María Fernanda López" />
			</div>

			<div class="twp-field">
				<label for="twp_author_email">
					<?php esc_html_e( 'Email del revisor', 'testimonios-wp' ); ?>
					<span class="twp-private-badge"><?php esc_html_e( 'Privado', 'testimonios-wp' ); ?></span>
				</label>
				<input type="email" id="twp_author_email" name="twp_author_email" value="<?php echo esc_attr( $author_email ); ?>" placeholder="cliente@empresa.com" />
				<p class="description"><?php esc_html_e( 'Solo para notificaciones y gestión interna. Nunca se expone en el frontend.', 'testimonios-wp' ); ?></p>
			</div>

			<div class="twp-field">
				<label for="twp_author_role"><?php esc_html_e( 'Cargo / Posición', 'testimonios-wp' ); ?></label>
				<input type="text" id="twp_author_role" name="twp_author_role" value="<?php echo esc_attr( $author_role ); ?>" placeholder="Ej. Directora de Marketing" />
			</div>

			<div class="twp-field">
				<label for="twp_author_company"><?php esc_html_e( 'Empresa / Organización', 'testimonios-wp' ); ?></label>
				<input type="text" id="twp_author_company" name="twp_author_company" value="<?php echo esc_attr( $author_company ); ?>" placeholder="Ej. Estudio Creativo SAC" />
			</div>

			<div class="twp-field">
				<label for="twp_company_url"><?php esc_html_e( 'URL de Empresa / Sitio Web', 'testimonios-wp' ); ?></label>
				<input type="url" id="twp_company_url" name="twp_company_url" value="<?php echo esc_url( $company_url ); ?>" placeholder="https://ejemplo.com" />
			</div>

			<div class="twp-field">
				<label for="twp_rating"><?php esc_html_e( 'Valoración por estrellas (0.5 a 5.0)', 'testimonios-wp' ); ?></label>
				<div class="twp-rating-picker">
					<select id="twp_rating" name="twp_rating">
						<?php
						for ( $r = 5.0; $r >= 0.5; $r -= 0.5 ) {
							$formatted = number_format( $r, 1, '.', '' );
							printf(
								'<option value="%1$s" %2$s>%1$s ★</option>',
								esc_attr( $formatted ),
								selected( $rating_val, $formatted, false )
							);
						}
						?>
					</select>
					<span class="twp-rating-preview" data-twp-rating-preview></span>
				</div>
			</div>

			<div class="twp-field">
				<label for="twp_location"><?php esc_html_e( 'Ubicación / Ciudad', 'testimonios-wp' ); ?></label>
				<input type="text" id="twp_location" name="twp_location" value="<?php echo esc_attr( $location ); ?>" placeholder="Ej. Lima" />
			</div>

			<div class="twp-field">
				<label for="twp_country_code"><?php esc_html_e( 'País (con bandera)', 'testimonios-wp' ); ?></label>
				<select id="twp_country_code" name="twp_country_code">
					<?php foreach ( $countries as $code => $label ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $country_code, $code ); ?>>
							<?php echo esc_html( $label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>

			<div class="twp-field">
				<label for="twp_phone">
					<?php esc_html_e( 'Teléfono', 'testimonios-wp' ); ?>
					<span class="twp-private-badge"><?php esc_html_e( 'Privado', 'testimonios-wp' ); ?></span>
				</label>
				<input type="tel" id="twp_phone" name="twp_phone" value="<?php echo esc_attr( $phone ); ?>" placeholder="+51 999 000 000" />
			</div>

			<div class="twp-field">
				<label for="twp_testimonial_date"><?php esc_html_e( 'Fecha del testimonio', 'testimonios-wp' ); ?></label>
				<input type="date" id="twp_testimonial_date" name="twp_testimonial_date" value="<?php echo esc_attr( $custom_date ); ?>" />
				<p class="description"><?php esc_html_e( 'Opcional. Si se deja vacío se usa la fecha de publicación.', 'testimonios-wp' ); ?></p>
			</div>

			<div class="twp-field">
				<label for="twp_avatar_shape"><?php esc_html_e( 'Estilo preferido de Avatar', 'testimonios-wp' ); ?></label>
				<select id="twp_avatar_shape" name="twp_avatar_shape">
					<option value="inherit" <?php selected( $avatar_shape, 'inherit' ); ?>><?php esc_html_e( 'Heredar de la vista', 'testimonios-wp' ); ?></option>
					<option value="circle" <?php selected( $avatar_shape, 'circle' ); ?>><?php esc_html_e( 'Circular', 'testimonios-wp' ); ?></option>
					<option value="rounded" <?php selected( $avatar_shape, 'rounded' ); ?>><?php esc_html_e( 'Redondeada', 'testimonios-wp' ); ?></option>
					<option value="square" <?php selected( $avatar_shape, 'square' ); ?>><?php esc_html_e( 'Cuadrada', 'testimonios-wp' ); ?></option>
				</select>
			</div>

			<div class="twp-field twp-field--checkbox">
				<label>
					<input type="checkbox" name="twp_verified" value="1" <?php checked( $verified ); ?> />
					<strong><?php esc_html_e( 'Etiqueta "Cliente Verificado"', 'testimonios-wp' ); ?></strong>
				</label>
				<p class="description"><?php esc_html_e( 'Muestra el distintivo de verificación junto al nombre del revisor.', 'testimonios-wp' ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Renderiza el metabox de Video Testimonio.
	 *
	 * @param WP_Post $post Objeto testimonio actual.
	 */
	public function render_video_metabox( WP_Post $post ): void {
		$video_url    = (string) get_post_meta( $post->ID, '_twp_video_url', true );
		$video_source = (string) get_post_meta( $post->ID, '_twp_video_source', true );
		$video_poster = (string) get_post_meta( $post->ID, '_twp_video_poster', true );
		?>
		<div class="twp-meta-grid">
			<div class="twp-field">
				<label for="twp_video_source"><?php esc_html_e( 'Fuente de Video', 'testimonios-wp' ); ?></label>
				<select id="twp_video_source" name="twp_video_source">
					<option value="auto" <?php selected( $video_source, 'auto' ); ?>><?php esc_html_e( 'Detección automática', 'testimonios-wp' ); ?></option>
					<option value="youtube" <?php selected( $video_source, 'youtube' ); ?>>YouTube</option>
					<option value="vimeo" <?php selected( $video_source, 'vimeo' ); ?>>Vimeo</option>
					<option value="self" <?php selected( $video_source, 'self' ); ?>><?php esc_html_e( 'MP4 / WebM local o grabado', 'testimonios-wp' ); ?></option>
				</select>
			</div>

			<div class="twp-field twp-field--wide">
				<label for="twp_video_url"><?php esc_html_e( 'URL del Video', 'testimonios-wp' ); ?></label>
				<input type="url" id="twp_video_url" name="twp_video_url" value="<?php echo esc_url( $video_url ); ?>" placeholder="https://www.youtube.com/watch?v=... o https://tusitio.com/video.mp4" />
				<p class="description"><?php esc_html_e( 'En el frontend se renderiza con Video Facade (carga diferida al hacer clic).', 'testimonios-wp' ); ?></p>
			</div>

			<div class="twp-field twp-field--wide">
				<label for="twp_video_poster"><?php esc_html_e( 'Miniatura / Poster personalizado (opcional)', 'testimonios-wp' ); ?></label>
				<div class="twp-media-row">
					<input type="url" id="twp_video_poster" name="twp_video_poster" value="<?php echo esc_url( $video_poster ); ?>" placeholder="https://..." />
					<button type="button" class="button" data-twp-media-target="#twp_video_poster"><?php esc_html_e( 'Elegir imagen', 'testimonios-wp' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Renderiza el metabox repeater de Perfiles Sociales.
	 *
	 * @param WP_Post $post Objeto testimonio actual.
	 */
	public function render_social_metabox( WP_Post $post ): void {
		$profiles = get_post_meta( $post->ID, '_twp_social_profiles', true );
		if ( ! is_array( $profiles ) ) {
			$profiles = array();
		}
		$networks = self::get_social_networks();
		?>
		<div class="twp-repeater" data-twp-repeater="social">
			<div class="twp-repeater__rows" data-twp-repeater-rows>
				<?php foreach ( $profiles as $profile ) : ?>
					<?php
					$net = sanitize_key( (string) ( $profile['network'] ?? 'website' ) );
					$url = esc_url( (string) ( $profile['url'] ?? '' ) );
					?>
					<div class="twp-repeater__row">
						<select name="twp_social_network[]">
							<?php foreach ( $networks as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $net, $key ); ?>>
									<?php echo esc_html( $label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<input type="url" name="twp_social_url[]" value="<?php echo esc_attr( $url ); ?>" placeholder="https://..." />
						<button type="button" class="button twp-repeater__remove" data-twp-remove-row>&times;</button>
					</div>
				<?php endforeach; ?>
			</div>

			<template data-twp-repeater-template>
				<div class="twp-repeater__row">
					<select name="twp_social_network[]">
						<?php foreach ( $networks as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<input type="url" name="twp_social_url[]" value="" placeholder="https://..." />
					<button type="button" class="button twp-repeater__remove" data-twp-remove-row>&times;</button>
				</div>
			</template>

			<button type="button" class="button button-secondary" data-twp-add-row>
				<?php esc_html_e( '+ Añadir perfil social', 'testimonios-wp' ); ?>
			</button>
		</div>
		<?php
	}

	/**
	 * Renderiza el metabox repeater de Campos Personalizados Ilimitados.
	 *
	 * @param WP_Post $post Objeto testimonio actual.
	 */
	public function render_custom_fields_metabox( WP_Post $post ): void {
		$fields = get_post_meta( $post->ID, '_twp_custom_fields', true );
		if ( ! is_array( $fields ) ) {
			$fields = array();
		}
		?>
		<div class="twp-repeater" data-twp-repeater="custom_fields">
			<div class="twp-repeater__rows" data-twp-repeater-rows>
				<?php foreach ( $fields as $field ) : ?>
					<div class="twp-repeater__row">
						<input type="text" name="twp_custom_label[]" value="<?php echo esc_attr( (string) ( $field['label'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Etiqueta (ej. Servicio adquirido)', 'testimonios-wp' ); ?>" />
						<input type="text" name="twp_custom_value[]" value="<?php echo esc_attr( (string) ( $field['value'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Valor (ej. Plan Empresarial)', 'testimonios-wp' ); ?>" />
						<button type="button" class="button twp-repeater__remove" data-twp-remove-row>&times;</button>
					</div>
				<?php endforeach; ?>
			</div>

			<template data-twp-repeater-template>
				<div class="twp-repeater__row">
					<input type="text" name="twp_custom_label[]" value="" placeholder="<?php esc_attr_e( 'Etiqueta (ej. Servicio adquirido)', 'testimonios-wp' ); ?>" />
					<input type="text" name="twp_custom_value[]" value="" placeholder="<?php esc_attr_e( 'Valor (ej. Plan Empresarial)', 'testimonios-wp' ); ?>" />
					<button type="button" class="button twp-repeater__remove" data-twp-remove-row>&times;</button>
				</div>
			</template>

			<button type="button" class="button button-secondary" data-twp-add-row>
				<?php esc_html_e( '+ Añadir campo personalizado', 'testimonios-wp' ); ?>
			</button>
		</div>
		<?php
	}

	/**
	 * Guarda y sanitiza todos los metadatos del testimonio con verificación estricta.
	 *
	 * @param int     $post_id ID del post.
	 * @param WP_Post $post    Objeto post.
	 */
	public function save_meta_boxes( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) || PostTypes::CPT_TESTIMONIAL !== $post->post_type ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Campos de texto y URLs.
		$author_name    = isset( $_POST['twp_author_name'] ) ? sanitize_text_field( wp_unslash( $_POST['twp_author_name'] ) ) : '';
		$author_email   = isset( $_POST['twp_author_email'] ) ? sanitize_email( wp_unslash( $_POST['twp_author_email'] ) ) : '';
		$author_role    = isset( $_POST['twp_author_role'] ) ? sanitize_text_field( wp_unslash( $_POST['twp_author_role'] ) ) : '';
		$author_company = isset( $_POST['twp_author_company'] ) ? sanitize_text_field( wp_unslash( $_POST['twp_author_company'] ) ) : '';
		$company_url    = isset( $_POST['twp_company_url'] ) ? esc_url_raw( wp_unslash( $_POST['twp_company_url'] ) ) : '';
		$location       = isset( $_POST['twp_location'] ) ? sanitize_text_field( wp_unslash( $_POST['twp_location'] ) ) : '';
		$phone          = isset( $_POST['twp_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['twp_phone'] ) ) : '';

		// Valoración acotada entre 0.5 y 5.0 en incrementos de 0.5.
		$raw_rating = isset( $_POST['twp_rating'] ) ? (float) wp_unslash( $_POST['twp_rating'] ) : 5.0;
		$rating     = max( 0.5, min( 5.0, round( $raw_rating * 2 ) / 2 ) );

		// País validado contra lista blanca.
		$raw_country  = isset( $_POST['twp_country_code'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['twp_country_code'] ) ) ) : '';
		$countries    = self::get_countries();
		$country_code = isset( $countries[ $raw_country ] ) ? $raw_country : '';

		// Fecha YYYY-MM-DD.
		$raw_date    = isset( $_POST['twp_testimonial_date'] ) ? sanitize_text_field( wp_unslash( $_POST['twp_testimonial_date'] ) ) : '';
		$custom_date = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw_date ) === 1 ? $raw_date : '';

		// Forma de avatar.
		$raw_shape    = isset( $_POST['twp_avatar_shape'] ) ? sanitize_key( wp_unslash( $_POST['twp_avatar_shape'] ) ) : 'inherit';
		$avatar_shape = in_array( $raw_shape, array( 'inherit', 'circle', 'rounded', 'square' ), true ) ? $raw_shape : 'inherit';

		// Verificado.
		$verified = ! empty( $_POST['twp_verified'] ) ? '1' : '0';

		// Video.
		$raw_vsource  = isset( $_POST['twp_video_source'] ) ? sanitize_key( wp_unslash( $_POST['twp_video_source'] ) ) : 'auto';
		$video_source = in_array( $raw_vsource, array( 'auto', 'youtube', 'vimeo', 'self' ), true ) ? $raw_vsource : 'auto';
		$video_url    = isset( $_POST['twp_video_url'] ) ? esc_url_raw( wp_unslash( $_POST['twp_video_url'] ) ) : '';
		$video_poster = isset( $_POST['twp_video_poster'] ) ? esc_url_raw( wp_unslash( $_POST['twp_video_poster'] ) ) : '';

		update_post_meta( $post_id, '_twp_author_name', $author_name );
		update_post_meta( $post_id, '_twp_author_email', $author_email );
		update_post_meta( $post_id, '_twp_author_role', $author_role );
		update_post_meta( $post_id, '_twp_author_company', $author_company );
		update_post_meta( $post_id, '_twp_company_url', $company_url );
		update_post_meta( $post_id, '_twp_rating', number_format( $rating, 1, '.', '' ) );
		update_post_meta( $post_id, '_twp_location', $location );
		update_post_meta( $post_id, '_twp_country_code', $country_code );
		update_post_meta( $post_id, '_twp_phone', $phone );
		update_post_meta( $post_id, '_twp_testimonial_date', $custom_date );
		update_post_meta( $post_id, '_twp_avatar_shape', $avatar_shape );
		update_post_meta( $post_id, '_twp_verified', $verified );
		update_post_meta( $post_id, '_twp_video_source', $video_source );
		update_post_meta( $post_id, '_twp_video_url', $video_url );
		update_post_meta( $post_id, '_twp_video_poster', $video_poster );

		// Perfiles sociales.
		$allowed_networks = self::get_social_networks();
		$social_networks  = isset( $_POST['twp_social_network'] ) && is_array( $_POST['twp_social_network'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['twp_social_network'] ) ) : array();
		$social_urls      = isset( $_POST['twp_social_url'] ) && is_array( $_POST['twp_social_url'] ) ? array_map( 'esc_url_raw', wp_unslash( $_POST['twp_social_url'] ) ) : array();
		$clean_socials    = array();

		foreach ( $social_networks as $idx => $network ) {
			$url = $social_urls[ $idx ] ?? '';
			if ( '' !== $url && isset( $allowed_networks[ $network ] ) ) {
				$clean_socials[] = array(
					'network' => $network,
					'url'     => $url,
				);
			}
		}
		update_post_meta( $post_id, '_twp_social_profiles', $clean_socials );

		// Campos personalizados ilimitados.
		$custom_labels = isset( $_POST['twp_custom_label'] ) && is_array( $_POST['twp_custom_label'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['twp_custom_label'] ) ) : array();
		$custom_values = isset( $_POST['twp_custom_value'] ) && is_array( $_POST['twp_custom_value'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['twp_custom_value'] ) ) : array();
		$clean_customs = array();

		foreach ( $custom_labels as $idx => $label ) {
			$value = $custom_values[ $idx ] ?? '';
			if ( '' !== $label || '' !== $value ) {
				$clean_customs[] = array(
					'label' => $label,
					'value' => $value,
				);
			}
		}
		update_post_meta( $post_id, '_twp_custom_fields', $clean_customs );
	}
}
