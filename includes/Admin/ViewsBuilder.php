<?php
/**
 * Constructor de Vistas (Views Builder) - CPT twp_view.
 *
 * Permite crear vistas ilimitadas con 13 layouts, 15 temas visuales,
 * 15 estilos de estrellas, controles responsive, filtros AJAX, búsqueda,
 * paginación y configuración de Schema JSON-LD.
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
 * Gestor del CPT twp_view y sus metaboxes de configuración.
 */
final class ViewsBuilder {

	/**
	 * Slug del CPT de vistas.
	 */
	public const CPT_VIEW = 'twp_view';

	/**
	 * Meta key principal donde se guarda la configuración de la vista.
	 */
	public const META_CONFIG = '_twp_view_config';

	/**
	 * Acción del nonce de guardado.
	 */
	private const NONCE_ACTION = 'twp_save_view_config';

	/**
	 * Campo del nonce.
	 */
	private const NONCE_FIELD = 'twp_view_config_nonce';

	/**
	 * Registra los hooks del Views Builder.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_post_type' ), 7 );

		if ( is_admin() ) {
			add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
			add_action( 'save_post_' . self::CPT_VIEW, array( $this, 'save_config' ), 10, 2 );
			add_filter( 'manage_' . self::CPT_VIEW . '_posts_columns', array( $this, 'customize_columns' ) );
			add_action( 'manage_' . self::CPT_VIEW . '_posts_custom_column', array( $this, 'render_column' ), 10, 2 );
			add_filter( 'post_row_actions', array( $this, 'add_duplicate_action' ), 10, 2 );
			add_action( 'admin_action_twp_duplicate_view', array( $this, 'handle_duplicate' ) );
		}
	}

	/**
	 * Registra el CPT twp_view.
	 */
	public function register_post_type(): void {
		$labels = array(
			'name'               => _x( 'Vistas y Shortcodes', 'post type general name', 'testimonios-wp' ),
			'singular_name'      => _x( 'Vista', 'post type singular name', 'testimonios-wp' ),
			'add_new'            => __( 'Crear Vista', 'testimonios-wp' ),
			'add_new_item'       => __( 'Crear Nueva Vista', 'testimonios-wp' ),
			'edit_item'          => __( 'Editar Vista', 'testimonios-wp' ),
			'new_item'           => __( 'Nueva Vista', 'testimonios-wp' ),
			'all_items'          => __( 'Vistas / Shortcodes', 'testimonios-wp' ),
			'search_items'       => __( 'Buscar vistas', 'testimonios-wp' ),
			'not_found'          => __( 'No se encontraron vistas.', 'testimonios-wp' ),
			'not_found_in_trash' => __( 'No hay vistas en la papelera.', 'testimonios-wp' ),
		);

		register_post_type(
			self::CPT_VIEW,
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
	 * Catálogo de los 13 layouts soportados.
	 *
	 * @return array<string, string>
	 */
	public static function get_layouts(): array {
		return array(
			'grid'             => __( 'Grid Responsive', 'testimonios-wp' ),
			'carousel'         => __( 'Carousel Multi-columna', 'testimonios-wp' ),
			'slider'           => __( 'Slider (Slide / Fade / Flip / Spring)', 'testimonios-wp' ),
			'thumbnail_slider' => __( 'Thumbnail Slider', 'testimonios-wp' ),
			'masonry'          => __( 'Masonry', 'testimonios-wp' ),
			'isotope'          => __( 'Isotope Filter', 'testimonios-wp' ),
			'bento'            => __( 'Bento Grid', 'testimonios-wp' ),
			'marquee'          => __( 'Marquee (Ticker Continuo)', 'testimonios-wp' ),
			'list'             => __( 'Lista Clásica', 'testimonios-wp' ),
			'zigzag'           => __( 'Lista Zigzag', 'testimonios-wp' ),
			'stacked'          => __( 'Stacked Cards (Tarjetas Apiladas)', 'testimonios-wp' ),
			'spotlight'        => __( 'Spotlight Destacado', 'testimonios-wp' ),
			'polaroid'         => __( 'Polaroid', 'testimonios-wp' ),
		);
	}

	/**
	 * Catálogo de los 15 temas visuales.
	 *
	 * @return array<string, string>
	 */
	public static function get_themes(): array {
		return array(
			'clean'        => __( '01. Minimalista Limpio', 'testimonios-wp' ),
			'elevated'     => __( '02. Elevado con Sombra', 'testimonios-wp' ),
			'glass'        => __( '03. Glassmorphism', 'testimonios-wp' ),
			'gradient'     => __( '04. Degradado Moderno', 'testimonios-wp' ),
			'dark'         => __( '05. Modo Oscuro Elegante', 'testimonios-wp' ),
			'bordered'     => __( '06. Borde Acentuado', 'testimonios-wp' ),
			'inset'        => __( '07. Sombra Inset (Neumorfismo)', 'testimonios-wp' ),
			'editorial'    => __( '08. Editorial con Comillas', 'testimonios-wp' ),
			'bubble'       => __( '09. Burbuja de Diálogo', 'testimonios-wp' ),
			'top_avatar'   => __( '10. Avatar Flotante Superior', 'testimonios-wp' ),
			'left_split'   => __( '11. División Lateral', 'testimonios-wp' ),
			'badge_accent' => __( '12. Banda Superior de Acento', 'testimonios-wp' ),
			'neon'         => __( '13. Borde Neón Tech', 'testimonios-wp' ),
			'warm'         => __( '14. Papel Cálido', 'testimonios-wp' ),
			'corporate'    => __( '15. Corporativo Marino', 'testimonios-wp' ),
		);
	}

	/**
	 * Catálogo de 15 estilos de iconos de estrellas.
	 *
	 * @return array<string, string>
	 */
	public static function get_star_styles(): array {
		return array(
			'classic'     => __( 'Estrella Clásica', 'testimonios-wp' ),
			'rounded'     => __( 'Estrella Redondeada', 'testimonios-wp' ),
			'sharp'       => __( 'Estrella Afilada', 'testimonios-wp' ),
			'outlined'    => __( 'Estrella Contorno', 'testimonios-wp' ),
			'pill'        => __( 'Estrella en Píldora', 'testimonios-wp' ),
			'circle_bg'   => __( 'Círculo Relleno', 'testimonios-wp' ),
			'square_bg'   => __( 'Cuadrado (Estilo Trustpilot)', 'testimonios-wp' ),
			'hearts'      => __( 'Corazones', 'testimonios-wp' ),
			'diamonds'    => __( 'Diamantes', 'testimonios-wp' ),
			'badges'      => __( 'Medallas / Sello', 'testimonios-wp' ),
			'minimal'     => __( 'Minimalista Fino', 'testimonios-wp' ),
			'glow'        => __( 'Brillo Suave', 'testimonios-wp' ),
			'trust_green' => __( 'Verde Confianza', 'testimonios-wp' ),
			'gold_foil'   => __( 'Oro Metálico', 'testimonios-wp' ),
			'ribbon'      => __( 'Insignia Ribbon', 'testimonios-wp' ),
		);
	}

	/**
	 * Configuración por defecto de una vista.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_config(): array {
		return array(
			// Layout y Tema.
			'layout'             => 'grid',
			'theme'              => 'elevated',
			'star_style'         => 'classic',
			'slider_effect'      => 'slide', // slide | fade | flip | spring.
			'autoplay'           => true,
			'autoplay_speed'     => 5000,
			'loop'               => true,
			'show_arrows'        => true,
			'show_dots'          => true,
			// Responsive.
			'cols_desktop'       => 3,
			'cols_tablet'        => 2,
			'cols_mobile'        => 1,
			'gap'                => 20,
			// Apariencia y Fondo de Tarjeta.
			'primary_color'      => '#2563eb',
			'secondary_color'    => '#0f172a',
			'card_bg'            => '#ffffff',
			// Título de la tarjeta.
			'title_color'        => '#0f172a',
			'title_size'         => 18,
			'title_weight'       => '700',
			// Textos del testimonio.
			'text_color'         => '#1e293b',
			'text_size'          => 15,
			'text_weight'        => '400',
			// Popup del testimonio (título y contenido).
			'popup_title_color'  => '#0f172a',
			'popup_title_size'   => 22,
			'popup_title_weight' => '700',
			'popup_text_color'   => '#1e293b',
			'popup_text_size'    => 16,
			'popup_text_weight'  => '400',
			// Botones de la vista.
			'btn_bg'             => '#2563eb',
			'btn_bg_hover'       => '#1d4ed8',
			'btn_text_color'     => '#ffffff',
			'btn_text_hover'     => '#ffffff',
			'btn_font_size'      => 14,
			'btn_font_weight'    => '600',
			'btn_radius'         => 10,
			'star_color'         => '#f59e0b',
			'border_radius'      => 14,
			'shadow_style'       => 'soft', // none | soft | strong | inset.
			'alignment'          => 'left', // left | center | right.
			'equal_height'       => true,
			'show_quotes'        => true,
			'avatar_shape'       => 'circle', // circle | rounded | square.
			'avatar_size'        => 96,
			'avatar_zoom'        => true,
			'avatar_shadow'      => true,
			'google_font'        => '', // Vacío = fuente del sistema.
			// Texto y Leer Más.
			'excerpt_words'      => 35, // 0 = sin límite.
			'read_more_mode'     => 'expand', // expand | popup.
			'read_more_label'    => 'Leer más',
			// Consulta.
			'query_source'       => 'latest', // latest | group | specific.
			'group_ids'          => array(),
			'specific_ids'       => '',
			'exclude_ids'        => '',
			'orderby'            => 'menu_order', // menu_order | date | rand.
			'order'              => 'ASC',
			'per_page'           => 9,
			'min_rating'         => 0.0,
			// Filtros AJAX, Búsqueda y Paginación.
			'show_group_filter'  => false,
			'show_rating_filter' => false,
			'show_search'        => false,
			'pagination_type'    => 'none', // none | numbers | load_more | infinite.
			// Campos visibles.
			'show_avatar'        => true,
			'show_title'         => true,
			'show_content'       => true,
			'show_rating'        => false,
			'show_author_name'   => true,
			'show_role_company'  => true,
			'show_location'      => true,
			'show_date'          => false,
			'show_verified'      => true,
			'show_socials'       => true,
			'show_video'         => true,
			'video_open_mode'    => 'popup', // popup | inline.
			'show_custom_fields' => true,
			// Schema JSON-LD.
			'enable_schema'      => true,
			'schema_item_name'   => '',
		);
	}

	/**
	 * Devuelve la configuración normalizada de una vista.
	 *
	 * @param int $view_id ID de la vista.
	 * @return array<string, mixed>
	 */
	public static function get_config( int $view_id ): array {
		$saved = get_post_meta( $view_id, self::META_CONFIG, true );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		return array_merge( self::get_default_config(), $saved );
	}

	/**
	 * Registra los metaboxes del constructor de vistas.
	 */
	public function add_meta_boxes(): void {
		add_meta_box(
			'twp_view_shortcode_box',
			__( 'Shortcode de esta Vista', 'testimonios-wp' ),
			array( $this, 'render_shortcode_metabox' ),
			self::CPT_VIEW,
			'side',
			'high'
		);

		add_meta_box(
			'twp_view_builder_box',
			__( 'Configuración de la Vista (Layouts, Temas, Filtros y SEO)', 'testimonios-wp' ),
			array( $this, 'render_builder_metabox' ),
			self::CPT_VIEW,
			'normal',
			'high'
		);
	}

	/**
	 * Renderiza el metabox lateral con el shortcode listo para copiar.
	 *
	 * @param WP_Post $post Vista actual.
	 */
	public function render_shortcode_metabox( WP_Post $post ): void {
		$shortcode = sprintf( '[twp_view id="%d"]', $post->ID );
		?>
		<p class="description"><?php esc_html_e( 'Copia y pega este shortcode en cualquier página, entrada o constructor visual:', 'testimonios-wp' ); ?></p>
		<input type="text" readonly="readonly" class="widefat code" value="<?php echo esc_attr( $shortcode ); ?>" onclick="this.select();" />
		<p class="description" style="margin-top:8px;">
			<?php esc_html_e( 'También puedes insertar esta vista desde el bloque nativo de Gutenberg "TestimoniosWP".', 'testimonios-wp' ); ?>
		</p>
		<?php
	}

	/**
	 * Renderiza el metabox principal de configuración de vista.
	 *
	 * @param WP_Post $post Vista actual.
	 */
	public function render_builder_metabox( WP_Post $post ): void {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		$cfg         = self::get_config( $post->ID );
		$layouts     = self::get_layouts();
		$themes      = self::get_themes();
		$star_styles = self::get_star_styles();
		$groups      = get_terms(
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
			<h3 class="twp-section-title"><?php esc_html_e( '1. Layout y Tema Visual', 'testimonios-wp' ); ?></h3>
			<div class="twp-meta-grid">
				<div class="twp-field">
					<label for="twp_v_layout"><?php esc_html_e( 'Layout', 'testimonios-wp' ); ?></label>
					<select id="twp_v_layout" name="twp_cfg[layout]">
						<?php foreach ( $layouts as $k => $label ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( (string) $cfg['layout'], $k ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>

				<div class="twp-field">
					<label for="twp_v_theme"><?php esc_html_e( 'Tema Visual (15 temas)', 'testimonios-wp' ); ?></label>
					<select id="twp_v_theme" name="twp_cfg[theme]">
						<?php foreach ( $themes as $k => $label ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( (string) $cfg['theme'], $k ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>

				<div class="twp-field">
					<label for="twp_v_slider_effect"><?php esc_html_e( 'Efecto Slider / Carousel', 'testimonios-wp' ); ?></label>
					<select id="twp_v_slider_effect" name="twp_cfg[slider_effect]">
						<option value="slide" <?php selected( (string) $cfg['slider_effect'], 'slide' ); ?>>Slide</option>
						<option value="fade" <?php selected( (string) $cfg['slider_effect'], 'fade' ); ?>>Fade</option>
						<option value="flip" <?php selected( (string) $cfg['slider_effect'], 'flip' ); ?>>Flip 3D</option>
						<option value="spring" <?php selected( (string) $cfg['slider_effect'], 'spring' ); ?>>Spring</option>
					</select>
				</div>

				<div class="twp-field">
					<label><?php esc_html_e( 'Columnas (Desktop / Tablet / Móvil)', 'testimonios-wp' ); ?></label>
					<div class="twp-inline-3">
						<input type="number" min="1" max="6" name="twp_cfg[cols_desktop]" value="<?php echo esc_attr( (string) $cfg['cols_desktop'] ); ?>" title="Desktop" />
						<input type="number" min="1" max="4" name="twp_cfg[cols_tablet]" value="<?php echo esc_attr( (string) $cfg['cols_tablet'] ); ?>" title="Tablet" />
						<input type="number" min="1" max="2" name="twp_cfg[cols_mobile]" value="<?php echo esc_attr( (string) $cfg['cols_mobile'] ); ?>" title="Móvil" />
					</div>
				</div>

				<div class="twp-field">
					<label for="twp_v_gap"><?php esc_html_e( 'Espaciado entre tarjetas (px)', 'testimonios-wp' ); ?></label>
					<input type="number" id="twp_v_gap" min="0" max="60" name="twp_cfg[gap]" value="<?php echo esc_attr( (string) $cfg['gap'] ); ?>" />
				</div>
			</div>

			<h3 class="twp-section-title"><?php esc_html_e( '2. Tarjetas, Título, Textos y Botones', 'testimonios-wp' ); ?></h3>
			<div class="twp-meta-grid">
				<div class="twp-field">
					<label for="twp_v_bg"><?php esc_html_e( 'Color de Fondo de Tarjeta', 'testimonios-wp' ); ?></label>
					<input type="color" id="twp_v_bg" name="twp_cfg[card_bg]" value="<?php echo esc_attr( (string) $cfg['card_bg'] ); ?>" />
				</div>
				<div class="twp-field">
					<label for="twp_v_primary"><?php esc_html_e( 'Color Primario / Acento', 'testimonios-wp' ); ?></label>
					<input type="color" id="twp_v_primary" name="twp_cfg[primary_color]" value="<?php echo esc_attr( (string) $cfg['primary_color'] ); ?>" />
				</div>
				<div class="twp-field">
					<label for="twp_v_secondary"><?php esc_html_e( 'Color Secundario (Degradado)', 'testimonios-wp' ); ?></label>
					<input type="color" id="twp_v_secondary" name="twp_cfg[secondary_color]" value="<?php echo esc_attr( (string) $cfg['secondary_color'] ); ?>" />
				</div>
				<div class="twp-field">
					<label for="twp_v_title_color"><?php esc_html_e( 'Título: Color', 'testimonios-wp' ); ?></label>
					<input type="color" id="twp_v_title_color" name="twp_cfg[title_color]" value="<?php echo esc_attr( (string) $cfg['title_color'] ); ?>" />
				</div>
				<div class="twp-field">
					<label for="twp_v_title_size"><?php esc_html_e( 'Título: Tamaño (px)', 'testimonios-wp' ); ?></label>
					<input type="number" id="twp_v_title_size" min="12" max="48" name="twp_cfg[title_size]" value="<?php echo esc_attr( (string) $cfg['title_size'] ); ?>" />
				</div>
				<div class="twp-field">
					<label for="twp_v_title_weight"><?php esc_html_e( 'Título: Grosor', 'testimonios-wp' ); ?></label>
					<select id="twp_v_title_weight" name="twp_cfg[title_weight]">
						<?php foreach ( array( '400' => 'Normal (400)', '500' => 'Medium (500)', '600' => 'SemiBold (600)', '700' => 'Bold (700)', '800' => 'ExtraBold (800)' ) as $w => $wl ) : ?>
							<option value="<?php echo esc_attr( $w ); ?>" <?php selected( (string) $cfg['title_weight'], $w ); ?>><?php echo esc_html( $wl ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="twp-field">
					<label for="twp_v_text"><?php esc_html_e( 'Texto: Color', 'testimonios-wp' ); ?></label>
					<input type="color" id="twp_v_text" name="twp_cfg[text_color]" value="<?php echo esc_attr( (string) $cfg['text_color'] ); ?>" />
				</div>
				<div class="twp-field">
					<label for="twp_v_text_size"><?php esc_html_e( 'Texto: Tamaño (px)', 'testimonios-wp' ); ?></label>
					<input type="number" id="twp_v_text_size" min="11" max="32" name="twp_cfg[text_size]" value="<?php echo esc_attr( (string) $cfg['text_size'] ); ?>" />
				</div>
				<div class="twp-field">
					<label for="twp_v_text_weight"><?php esc_html_e( 'Texto: Grosor', 'testimonios-wp' ); ?></label>
					<select id="twp_v_text_weight" name="twp_cfg[text_weight]">
						<?php foreach ( array( '300' => 'Light (300)', '400' => 'Normal (400)', '500' => 'Medium (500)', '600' => 'SemiBold (600)', '700' => 'Bold (700)' ) as $w => $wl ) : ?>
							<option value="<?php echo esc_attr( $w ); ?>" <?php selected( (string) $cfg['text_weight'], $w ); ?>><?php echo esc_html( $wl ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="twp-field">
					<label for="twp_v_ptitle_color"><?php esc_html_e( 'Popup Título: Color', 'testimonios-wp' ); ?></label>
					<input type="color" id="twp_v_ptitle_color" name="twp_cfg[popup_title_color]" value="<?php echo esc_attr( (string) $cfg['popup_title_color'] ); ?>" />
				</div>
				<div class="twp-field">
					<label for="twp_v_ptitle_size"><?php esc_html_e( 'Popup Título: Tamaño (px)', 'testimonios-wp' ); ?></label>
					<input type="number" id="twp_v_ptitle_size" min="14" max="48" name="twp_cfg[popup_title_size]" value="<?php echo esc_attr( (string) $cfg['popup_title_size'] ); ?>" />
				</div>
				<div class="twp-field">
					<label for="twp_v_ptitle_weight"><?php esc_html_e( 'Popup Título: Grosor', 'testimonios-wp' ); ?></label>
					<select id="twp_v_ptitle_weight" name="twp_cfg[popup_title_weight]">
						<?php foreach ( array( '400' => 'Normal (400)', '500' => 'Medium (500)', '600' => 'SemiBold (600)', '700' => 'Bold (700)', '800' => 'ExtraBold (800)' ) as $w => $wl ) : ?>
							<option value="<?php echo esc_attr( $w ); ?>" <?php selected( (string) $cfg['popup_title_weight'], $w ); ?>><?php echo esc_html( $wl ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="twp-field">
					<label for="twp_v_ptext_color"><?php esc_html_e( 'Popup Contenido: Color', 'testimonios-wp' ); ?></label>
					<input type="color" id="twp_v_ptext_color" name="twp_cfg[popup_text_color]" value="<?php echo esc_attr( (string) $cfg['popup_text_color'] ); ?>" />
				</div>
				<div class="twp-field">
					<label for="twp_v_ptext_size"><?php esc_html_e( 'Popup Contenido: Tamaño (px)', 'testimonios-wp' ); ?></label>
					<input type="number" id="twp_v_ptext_size" min="12" max="32" name="twp_cfg[popup_text_size]" value="<?php echo esc_attr( (string) $cfg['popup_text_size'] ); ?>" />
				</div>
				<div class="twp-field">
					<label for="twp_v_ptext_weight"><?php esc_html_e( 'Popup Contenido: Grosor', 'testimonios-wp' ); ?></label>
					<select id="twp_v_ptext_weight" name="twp_cfg[popup_text_weight]">
						<?php foreach ( array( '300' => 'Light (300)', '400' => 'Normal (400)', '500' => 'Medium (500)', '600' => 'SemiBold (600)', '700' => 'Bold (700)' ) as $w => $wl ) : ?>
							<option value="<?php echo esc_attr( $w ); ?>" <?php selected( (string) $cfg['popup_text_weight'], $w ); ?>><?php echo esc_html( $wl ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="twp-field">
					<label for="twp_v_btn_bg"><?php esc_html_e( 'Botones: Fondo', 'testimonios-wp' ); ?></label>
					<input type="color" id="twp_v_btn_bg" name="twp_cfg[btn_bg]" value="<?php echo esc_attr( (string) $cfg['btn_bg'] ); ?>" />
				</div>
				<div class="twp-field">
					<label for="twp_v_btn_bg_hover"><?php esc_html_e( 'Botones: Fondo Hover', 'testimonios-wp' ); ?></label>
					<input type="color" id="twp_v_btn_bg_hover" name="twp_cfg[btn_bg_hover]" value="<?php echo esc_attr( (string) $cfg['btn_bg_hover'] ); ?>" />
				</div>
				<div class="twp-field">
					<label for="twp_v_btn_text"><?php esc_html_e( 'Botones: Color de Texto', 'testimonios-wp' ); ?></label>
					<input type="color" id="twp_v_btn_text" name="twp_cfg[btn_text_color]" value="<?php echo esc_attr( (string) $cfg['btn_text_color'] ); ?>" />
				</div>
				<div class="twp-field">
					<label for="twp_v_btn_text_hover"><?php esc_html_e( 'Botones: Color Texto Hover', 'testimonios-wp' ); ?></label>
					<input type="color" id="twp_v_btn_text_hover" name="twp_cfg[btn_text_hover]" value="<?php echo esc_attr( (string) $cfg['btn_text_hover'] ); ?>" />
				</div>
				<div class="twp-field">
					<label for="twp_v_btn_size"><?php esc_html_e( 'Botones: Tamaño Texto (px)', 'testimonios-wp' ); ?></label>
					<input type="number" id="twp_v_btn_size" min="11" max="26" name="twp_cfg[btn_font_size]" value="<?php echo esc_attr( (string) $cfg['btn_font_size'] ); ?>" />
				</div>
				<div class="twp-field">
					<label for="twp_v_btn_weight"><?php esc_html_e( 'Botones: Grosor Texto', 'testimonios-wp' ); ?></label>
					<select id="twp_v_btn_weight" name="twp_cfg[btn_font_weight]">
						<?php foreach ( array( '400' => 'Normal (400)', '500' => 'Medium (500)', '600' => 'SemiBold (600)', '700' => 'Bold (700)' ) as $w => $wl ) : ?>
							<option value="<?php echo esc_attr( $w ); ?>" <?php selected( (string) $cfg['btn_font_weight'], $w ); ?>><?php echo esc_html( $wl ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="twp-field">
					<label for="twp_v_btn_radius"><?php esc_html_e( 'Botones: Radio de Borde (px)', 'testimonios-wp' ); ?></label>
					<input type="number" id="twp_v_btn_radius" min="0" max="50" name="twp_cfg[btn_radius]" value="<?php echo esc_attr( (string) $cfg['btn_radius'] ); ?>" />
				</div>
				<div class="twp-field">
					<label for="twp_v_avatar_size"><?php esc_html_e( 'Tamaño de Foto / Avatar (px)', 'testimonios-wp' ); ?></label>
					<input type="number" id="twp_v_avatar_size" min="48" max="200" name="twp_cfg[avatar_size]" value="<?php echo esc_attr( (string) $cfg['avatar_size'] ); ?>" />
				</div>
				<div class="twp-field">
					<label for="twp_v_radius"><?php esc_html_e( 'Radio de Borde Tarjeta (px)', 'testimonios-wp' ); ?></label>
					<input type="number" id="twp_v_radius" min="0" max="40" name="twp_cfg[border_radius]" value="<?php echo esc_attr( (string) $cfg['border_radius'] ); ?>" />
				</div>
				<div class="twp-field">
					<label for="twp_v_shadow"><?php esc_html_e( 'Sombra', 'testimonios-wp' ); ?></label>
					<select id="twp_v_shadow" name="twp_cfg[shadow_style]">
						<option value="none" <?php selected( (string) $cfg['shadow_style'], 'none' ); ?>><?php esc_html_e( 'Sin sombra', 'testimonios-wp' ); ?></option>
						<option value="soft" <?php selected( (string) $cfg['shadow_style'], 'soft' ); ?>><?php esc_html_e( 'Suave (Outset)', 'testimonios-wp' ); ?></option>
						<option value="strong" <?php selected( (string) $cfg['shadow_style'], 'strong' ); ?>><?php esc_html_e( 'Pronunciada', 'testimonios-wp' ); ?></option>
						<option value="inset" <?php selected( (string) $cfg['shadow_style'], 'inset' ); ?>><?php esc_html_e( 'Interior (Inset)', 'testimonios-wp' ); ?></option>
					</select>
				</div>
				<div class="twp-field">
					<label for="twp_v_align"><?php esc_html_e( 'Alineación', 'testimonios-wp' ); ?></label>
					<select id="twp_v_align" name="twp_cfg[alignment]">
						<option value="left" <?php selected( (string) $cfg['alignment'], 'left' ); ?>><?php esc_html_e( 'Izquierda', 'testimonios-wp' ); ?></option>
						<option value="center" <?php selected( (string) $cfg['alignment'], 'center' ); ?>><?php esc_html_e( 'Centro', 'testimonios-wp' ); ?></option>
						<option value="right" <?php selected( (string) $cfg['alignment'], 'right' ); ?>><?php esc_html_e( 'Derecha', 'testimonios-wp' ); ?></option>
					</select>
				</div>
				<div class="twp-field">
					<label for="twp_v_avatar_shape"><?php esc_html_e( 'Forma de Avatar', 'testimonios-wp' ); ?></label>
					<select id="twp_v_avatar_shape" name="twp_cfg[avatar_shape]">
						<option value="circle" <?php selected( (string) $cfg['avatar_shape'], 'circle' ); ?>><?php esc_html_e( 'Circular', 'testimonios-wp' ); ?></option>
						<option value="rounded" <?php selected( (string) $cfg['avatar_shape'], 'rounded' ); ?>><?php esc_html_e( 'Redondeada', 'testimonios-wp' ); ?></option>
						<option value="square" <?php selected( (string) $cfg['avatar_shape'], 'square' ); ?>><?php esc_html_e( 'Cuadrada', 'testimonios-wp' ); ?></option>
					</select>
				</div>
				<div class="twp-field">
					<label for="twp_v_font"><?php esc_html_e( 'Google Font (Opcional)', 'testimonios-wp' ); ?></label>
					<select id="twp_v_font" name="twp_cfg[google_font]">
						<option value="" <?php selected( (string) $cfg['google_font'], '' ); ?>><?php esc_html_e( 'Fuente del tema / sistema (Más rápido)', 'testimonios-wp' ); ?></option>
						<?php foreach ( array( 'Inter', 'Plus Jakarta Sans', 'DM Sans', 'Poppins', 'Montserrat', 'Lora', 'Playfair Display', 'Roboto' ) as $font ) : ?>
							<option value="<?php echo esc_attr( $font ); ?>" <?php selected( (string) $cfg['google_font'], $font ); ?>><?php echo esc_html( $font ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="twp-field">
					<label for="twp_v_excerpt"><?php esc_html_e( 'Límite de palabras (0 = completo)', 'testimonios-wp' ); ?></label>
					<input type="number" id="twp_v_excerpt" min="0" max="500" name="twp_cfg[excerpt_words]" value="<?php echo esc_attr( (string) $cfg['excerpt_words'] ); ?>" />
				</div>
				<div class="twp-field">
					<label for="twp_v_readmore"><?php esc_html_e( 'Acción "Leer más"', 'testimonios-wp' ); ?></label>
					<select id="twp_v_readmore" name="twp_cfg[read_more_mode]">
						<option value="expand" <?php selected( (string) $cfg['read_more_mode'], 'expand' ); ?>><?php esc_html_e( 'Expandir inline (Acordeón)', 'testimonios-wp' ); ?></option>
						<option value="popup" <?php selected( (string) $cfg['read_more_mode'], 'popup' ); ?>><?php esc_html_e( 'Abrir en Popup / Modal', 'testimonios-wp' ); ?></option>
					</select>
				</div>
			</div>

			<h3 class="twp-section-title"><?php esc_html_e( '3. Consulta, Filtros AJAX, Búsqueda y Paginación', 'testimonios-wp' ); ?></h3>
			<div class="twp-meta-grid">
				<div class="twp-field">
					<label for="twp_v_source"><?php esc_html_e( 'Origen de Testimonios', 'testimonios-wp' ); ?></label>
					<select id="twp_v_source" name="twp_cfg[query_source]">
						<option value="latest" <?php selected( (string) $cfg['query_source'], 'latest' ); ?>><?php esc_html_e( 'Todos los publicados', 'testimonios-wp' ); ?></option>
						<option value="group" <?php selected( (string) $cfg['query_source'], 'group' ); ?>><?php esc_html_e( 'Filtrar por Grupos', 'testimonios-wp' ); ?></option>
						<option value="specific" <?php selected( (string) $cfg['query_source'], 'specific' ); ?>><?php esc_html_e( 'IDs Específicos', 'testimonios-wp' ); ?></option>
					</select>
				</div>

				<div class="twp-field">
					<label for="twp_v_groups"><?php esc_html_e( 'Grupos seleccionados', 'testimonios-wp' ); ?></label>
					<select id="twp_v_groups" name="twp_cfg[group_ids][]" multiple size="3">
						<?php
						$selected_groups = array_map( 'intval', (array) $cfg['group_ids'] );
						foreach ( $groups as $term ) :
							?>
							<option value="<?php echo esc_attr( (string) $term->term_id ); ?>" <?php selected( in_array( (int) $term->term_id, $selected_groups, true ) ); ?>>
								<?php echo esc_html( $term->name ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>

				<div class="twp-field">
					<label for="twp_v_specific"><?php esc_html_e( 'IDs Específicos (separados por coma)', 'testimonios-wp' ); ?></label>
					<input type="text" id="twp_v_specific" name="twp_cfg[specific_ids]" value="<?php echo esc_attr( (string) $cfg['specific_ids'] ); ?>" placeholder="Ej. 12, 18, 25" />
				</div>

				<div class="twp-field">
					<label for="twp_v_exclude"><?php esc_html_e( 'Excluir IDs (separados por coma)', 'testimonios-wp' ); ?></label>
					<input type="text" id="twp_v_exclude" name="twp_cfg[exclude_ids]" value="<?php echo esc_attr( (string) $cfg['exclude_ids'] ); ?>" placeholder="Ej. 5, 9" />
				</div>

				<div class="twp-field">
					<label for="twp_v_orderby"><?php esc_html_e( 'Ordenar por', 'testimonios-wp' ); ?></label>
					<select id="twp_v_orderby" name="twp_cfg[orderby]">
						<option value="menu_order" <?php selected( (string) $cfg['orderby'], 'menu_order' ); ?>><?php esc_html_e( 'Orden personalizado (Drag & Drop)', 'testimonios-wp' ); ?></option>
						<option value="date" <?php selected( (string) $cfg['orderby'], 'date' ); ?>><?php esc_html_e( 'Fecha de publicación', 'testimonios-wp' ); ?></option>
						<option value="rating" <?php selected( (string) $cfg['orderby'], 'rating' ); ?>><?php esc_html_e( 'Calificación de estrellas', 'testimonios-wp' ); ?></option>
						<option value="rand" <?php selected( (string) $cfg['orderby'], 'rand' ); ?>><?php esc_html_e( 'Aleatorio', 'testimonios-wp' ); ?></option>
					</select>
				</div>

				<div class="twp-field">
					<label for="twp_v_order"><?php esc_html_e( 'Dirección', 'testimonios-wp' ); ?></label>
					<select id="twp_v_order" name="twp_cfg[order]">
						<option value="ASC" <?php selected( (string) $cfg['order'], 'ASC' ); ?>>ASC</option>
						<option value="DESC" <?php selected( (string) $cfg['order'], 'DESC' ); ?>>DESC</option>
					</select>
				</div>

				<div class="twp-field">
					<label for="twp_v_per_page"><?php esc_html_e( 'Testimonios por página / carga', 'testimonios-wp' ); ?></label>
					<input type="number" id="twp_v_per_page" min="1" max="100" name="twp_cfg[per_page]" value="<?php echo esc_attr( (string) $cfg['per_page'] ); ?>" />
				</div>

				<div class="twp-field">
					<label for="twp_v_pagination"><?php esc_html_e( 'Paginación AJAX', 'testimonios-wp' ); ?></label>
					<select id="twp_v_pagination" name="twp_cfg[pagination_type]">
						<option value="none" <?php selected( (string) $cfg['pagination_type'], 'none' ); ?>><?php esc_html_e( 'Sin paginación', 'testimonios-wp' ); ?></option>
						<option value="numbers" <?php selected( (string) $cfg['pagination_type'], 'numbers' ); ?>><?php esc_html_e( 'Números AJAX', 'testimonios-wp' ); ?></option>
						<option value="load_more" <?php selected( (string) $cfg['pagination_type'], 'load_more' ); ?>><?php esc_html_e( 'Botón "Cargar más"', 'testimonios-wp' ); ?></option>
						<option value="infinite" <?php selected( (string) $cfg['pagination_type'], 'infinite' ); ?>><?php esc_html_e( 'Infinite Scroll', 'testimonios-wp' ); ?></option>
					</select>
				</div>
			</div>

			<h3 class="twp-section-title"><?php esc_html_e( '4. Controles Interactivos, Campos Visibles y Schema', 'testimonios-wp' ); ?></h3>
			<div class="twp-checkbox-grid">
				<?php
				$toggles = array(
					'show_group_filter'  => __( 'Filtro AJAX por Grupo', 'testimonios-wp' ),
					'show_search'        => __( 'Búsqueda AJAX instantánea', 'testimonios-wp' ),
					'equal_height'       => __( 'Altura igualada de tarjetas', 'testimonios-wp' ),
					'show_quotes'        => __( 'Comillas decorativas', 'testimonios-wp' ),
					'avatar_zoom'        => __( 'Efecto Zoom en Avatar', 'testimonios-wp' ),
					'avatar_shadow'      => __( 'Sombra en Avatar', 'testimonios-wp' ),
					'autoplay'           => __( 'Autoplay (Carousel/Slider)', 'testimonios-wp' ),
					'loop'               => __( 'Bucle infinito (Carousel/Slider)', 'testimonios-wp' ),
					'show_arrows'        => __( 'Flechas de navegación', 'testimonios-wp' ),
					'show_dots'          => __( 'Indicadores (Dots)', 'testimonios-wp' ),
					'show_avatar'        => __( 'Mostrar Foto / Avatar', 'testimonios-wp' ),
					'show_title'         => __( 'Mostrar Título', 'testimonios-wp' ),
					'show_author_name'   => __( 'Mostrar Nombre', 'testimonios-wp' ),
					'show_role_company'  => __( 'Mostrar Cargo y Empresa', 'testimonios-wp' ),
					'show_location'      => __( 'Mostrar Ubicación y Bandera', 'testimonios-wp' ),
					'show_verified'      => __( 'Mostrar Cliente Verificado', 'testimonios-wp' ),
					'show_socials'       => __( 'Mostrar Perfiles Sociales', 'testimonios-wp' ),
					'show_video'         => __( 'Mostrar Video Facade', 'testimonios-wp' ),
					'show_custom_fields' => __( 'Mostrar Campos Personalizados', 'testimonios-wp' ),
					'enable_schema'      => __( 'Emitir Schema JSON-LD', 'testimonios-wp' ),
				);
				foreach ( $toggles as $key => $label ) :
					?>
					<label class="twp-check-item">
						<input type="checkbox" name="twp_cfg[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $cfg[ $key ] ) ); ?> />
						<span><?php echo esc_html( $label ); ?></span>
					</label>
				<?php endforeach; ?>
			</div>

			<div class="twp-meta-grid" style="margin-top:14px;">
				<div class="twp-field">
					<label for="twp_v_video_mode"><?php esc_html_e( 'Modo de reproducción de Video', 'testimonios-wp' ); ?></label>
					<select id="twp_v_video_mode" name="twp_cfg[video_open_mode]">
						<option value="popup" <?php selected( (string) $cfg['video_open_mode'], 'popup' ); ?>><?php esc_html_e( 'Popup / Lightbox', 'testimonios-wp' ); ?></option>
						<option value="inline" <?php selected( (string) $cfg['video_open_mode'], 'inline' ); ?>><?php esc_html_e( 'Inline dentro de la tarjeta', 'testimonios-wp' ); ?></option>
					</select>
				</div>

				<div class="twp-field">
					<label for="twp_v_autoplay_speed"><?php esc_html_e( 'Velocidad Autoplay (ms)', 'testimonios-wp' ); ?></label>
					<input type="number" id="twp_v_autoplay_speed" min="1500" max="20000" step="500" name="twp_cfg[autoplay_speed]" value="<?php echo esc_attr( (string) $cfg['autoplay_speed'] ); ?>" />
				</div>

				<div class="twp-field">
					<label for="twp_v_schema_name"><?php esc_html_e( 'Nombre de Producto/Negocio para Schema JSON-LD', 'testimonios-wp' ); ?></label>
					<input type="text" id="twp_v_schema_name" name="twp_cfg[schema_item_name]" value="<?php echo esc_attr( (string) $cfg['schema_item_name'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" />
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Guarda y sanitiza la configuración de la vista.
	 *
	 * @param int     $post_id ID de la vista.
	 * @param WP_Post $post    Objeto post.
	 */
	public function save_config( int $post_id, WP_Post $post ): void {
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}

		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || self::CPT_VIEW !== $post->post_type ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw = isset( $_POST['twp_cfg'] ) && is_array( $_POST['twp_cfg'] ) ? wp_unslash( $_POST['twp_cfg'] ) : array();
		$cfg = self::sanitize_config( $raw );

		update_post_meta( $post_id, self::META_CONFIG, $cfg );
	}

	/**
	 * Sanitiza un array de configuración de vista (reutilizable desde ViewsBuilder, Bloques e IA).
	 *
	 * @param array<string, mixed> $raw Configuración cruda.
	 * @return array<string, mixed>
	 */
	public static function sanitize_config( array $raw ): array {
		$defaults    = self::get_default_config();
		$layouts     = self::get_layouts();
		$themes      = self::get_themes();
		$star_styles = self::get_star_styles();

		$layout = sanitize_key( (string) ( $raw['layout'] ?? $defaults['layout'] ) );
		$theme  = sanitize_key( (string) ( $raw['theme'] ?? $defaults['theme'] ) );
		$star   = sanitize_key( (string) ( $raw['star_style'] ?? $defaults['star_style'] ) );

		$effect = sanitize_key( (string) ( $raw['slider_effect'] ?? $defaults['slider_effect'] ) );
		$shadow = sanitize_key( (string) ( $raw['shadow_style'] ?? $defaults['shadow_style'] ) );
		$align  = sanitize_key( (string) ( $raw['alignment'] ?? $defaults['alignment'] ) );
		$shape  = sanitize_key( (string) ( $raw['avatar_shape'] ?? $defaults['avatar_shape'] ) );
		$rmode  = sanitize_key( (string) ( $raw['read_more_mode'] ?? $defaults['read_more_mode'] ) );
		$source = sanitize_key( (string) ( $raw['query_source'] ?? $defaults['query_source'] ) );
		$ordby  = sanitize_key( (string) ( $raw['orderby'] ?? $defaults['orderby'] ) );
		$order  = strtoupper( sanitize_key( (string) ( $raw['order'] ?? $defaults['order'] ) ) );
		$pag    = sanitize_key( (string) ( $raw['pagination_type'] ?? $defaults['pagination_type'] ) );
		$vmode  = sanitize_key( (string) ( $raw['video_open_mode'] ?? $defaults['video_open_mode'] ) );

		$clean_ids = static function ( string $csv ): string {
			$ids = array_values( array_filter( array_map( 'absint', explode( ',', $csv ) ) ) );
			return implode( ',', $ids );
		};

		$allowed_fonts = array( '', 'Inter', 'Plus Jakarta Sans', 'DM Sans', 'Poppins', 'Montserrat', 'Lora', 'Playfair Display', 'Roboto' );
		$gfont         = sanitize_text_field( (string) ( $raw['google_font'] ?? '' ) );

		return array(
			'layout'             => isset( $layouts[ $layout ] ) ? $layout : 'grid',
			'theme'              => isset( $themes[ $theme ] ) ? $theme : 'elevated',
			'star_style'         => isset( $star_styles[ $star ] ) ? $star : 'classic',
			'slider_effect'      => in_array( $effect, array( 'slide', 'fade', 'flip', 'spring' ), true ) ? $effect : 'slide',
			'autoplay'           => ! empty( $raw['autoplay'] ),
			'autoplay_speed'     => max( 1500, min( 20000, absint( $raw['autoplay_speed'] ?? 5000 ) ) ),
			'loop'               => ! empty( $raw['loop'] ),
			'show_arrows'        => ! empty( $raw['show_arrows'] ),
			'show_dots'          => ! empty( $raw['show_dots'] ),
			'cols_desktop'       => max( 1, min( 6, absint( $raw['cols_desktop'] ?? 3 ) ) ),
			'cols_tablet'        => max( 1, min( 4, absint( $raw['cols_tablet'] ?? 2 ) ) ),
			'cols_mobile'        => max( 1, min( 2, absint( $raw['cols_mobile'] ?? 1 ) ) ),
			'gap'                => max( 0, min( 60, absint( $raw['gap'] ?? 20 ) ) ),
			'primary_color'      => sanitize_hex_color( (string) ( $raw['primary_color'] ?? '' ) ) ?: $defaults['primary_color'],
			'secondary_color'    => sanitize_hex_color( (string) ( $raw['secondary_color'] ?? '' ) ) ?: $defaults['secondary_color'],
			'card_bg'            => sanitize_hex_color( (string) ( $raw['card_bg'] ?? '' ) ) ?: $defaults['card_bg'],
			'title_color'        => sanitize_hex_color( (string) ( $raw['title_color'] ?? '' ) ) ?: $defaults['title_color'],
			'title_size'         => max( 12, min( 48, absint( $raw['title_size'] ?? 18 ) ) ),
			'title_weight'       => in_array( (string) ( $raw['title_weight'] ?? '700' ), array( '400', '500', '600', '700', '800' ), true ) ? (string) $raw['title_weight'] : '700',
			'text_color'         => sanitize_hex_color( (string) ( $raw['text_color'] ?? '' ) ) ?: $defaults['text_color'],
			'text_size'          => max( 11, min( 32, absint( $raw['text_size'] ?? 15 ) ) ),
			'text_weight'        => in_array( (string) ( $raw['text_weight'] ?? '400' ), array( '300', '400', '500', '600', '700' ), true ) ? (string) $raw['text_weight'] : '400',
			'popup_title_color'  => sanitize_hex_color( (string) ( $raw['popup_title_color'] ?? '' ) ) ?: $defaults['popup_title_color'],
			'popup_title_size'   => max( 14, min( 48, absint( $raw['popup_title_size'] ?? 22 ) ) ),
			'popup_title_weight' => in_array( (string) ( $raw['popup_title_weight'] ?? '700' ), array( '400', '500', '600', '700', '800' ), true ) ? (string) $raw['popup_title_weight'] : '700',
			'popup_text_color'   => sanitize_hex_color( (string) ( $raw['popup_text_color'] ?? '' ) ) ?: $defaults['popup_text_color'],
			'popup_text_size'    => max( 12, min( 32, absint( $raw['popup_text_size'] ?? 16 ) ) ),
			'popup_text_weight'  => in_array( (string) ( $raw['popup_text_weight'] ?? '400' ), array( '300', '400', '500', '600', '700' ), true ) ? (string) $raw['popup_text_weight'] : '400',
			'btn_bg'             => sanitize_hex_color( (string) ( $raw['btn_bg'] ?? '' ) ) ?: $defaults['btn_bg'],
			'btn_bg_hover'       => sanitize_hex_color( (string) ( $raw['btn_bg_hover'] ?? '' ) ) ?: $defaults['btn_bg_hover'],
			'btn_text_color'     => sanitize_hex_color( (string) ( $raw['btn_text_color'] ?? '' ) ) ?: $defaults['btn_text_color'],
			'btn_text_hover'     => sanitize_hex_color( (string) ( $raw['btn_text_hover'] ?? '' ) ) ?: $defaults['btn_text_hover'],
			'btn_font_size'      => max( 11, min( 26, absint( $raw['btn_font_size'] ?? 14 ) ) ),
			'btn_font_weight'    => in_array( (string) ( $raw['btn_font_weight'] ?? '600' ), array( '400', '500', '600', '700' ), true ) ? (string) $raw['btn_font_weight'] : '600',
			'btn_radius'         => max( 0, min( 50, absint( $raw['btn_radius'] ?? 10 ) ) ),
			'star_color'         => sanitize_hex_color( (string) ( $raw['star_color'] ?? '' ) ) ?: $defaults['star_color'],
			'border_radius'      => max( 0, min( 40, absint( $raw['border_radius'] ?? 14 ) ) ),
			'shadow_style'       => in_array( $shadow, array( 'none', 'soft', 'strong', 'inset' ), true ) ? $shadow : 'soft',
			'alignment'          => in_array( $align, array( 'left', 'center', 'right' ), true ) ? $align : 'left',
			'equal_height'       => ! empty( $raw['equal_height'] ),
			'show_quotes'        => ! empty( $raw['show_quotes'] ),
			'avatar_shape'       => in_array( $shape, array( 'circle', 'rounded', 'square' ), true ) ? $shape : 'circle',
			'avatar_size'        => max( 48, min( 200, absint( $raw['avatar_size'] ?? 96 ) ) ),
			'avatar_zoom'        => ! empty( $raw['avatar_zoom'] ),
			'avatar_shadow'      => ! empty( $raw['avatar_shadow'] ),
			'google_font'        => in_array( $gfont, $allowed_fonts, true ) ? $gfont : '',
			'excerpt_words'      => max( 0, min( 500, absint( $raw['excerpt_words'] ?? 35 ) ) ),
			'read_more_mode'     => in_array( $rmode, array( 'expand', 'popup' ), true ) ? $rmode : 'expand',
			'read_more_label'    => sanitize_text_field( (string) ( $raw['read_more_label'] ?? 'Leer más' ) ),
			'query_source'       => in_array( $source, array( 'latest', 'group', 'specific' ), true ) ? $source : 'latest',
			'group_ids'          => isset( $raw['group_ids'] ) && is_array( $raw['group_ids'] ) ? array_values( array_filter( array_map( 'absint', $raw['group_ids'] ) ) ) : array(),
			'specific_ids'       => $clean_ids( (string) ( $raw['specific_ids'] ?? '' ) ),
			'exclude_ids'        => $clean_ids( (string) ( $raw['exclude_ids'] ?? '' ) ),
			'orderby'            => in_array( $ordby, array( 'menu_order', 'date', 'rating', 'rand' ), true ) ? $ordby : 'menu_order',
			'order'              => in_array( $order, array( 'ASC', 'DESC' ), true ) ? $order : 'ASC',
			'per_page'           => max( 1, min( 100, absint( $raw['per_page'] ?? 9 ) ) ),
			'min_rating'         => max( 0.0, min( 5.0, (float) ( $raw['min_rating'] ?? 0 ) ) ),
			'show_group_filter'  => ! empty( $raw['show_group_filter'] ),
			'show_rating_filter' => ! empty( $raw['show_rating_filter'] ),
			'show_search'        => ! empty( $raw['show_search'] ),
			'pagination_type'    => in_array( $pag, array( 'none', 'numbers', 'load_more', 'infinite' ), true ) ? $pag : 'none',
			'show_avatar'        => ! empty( $raw['show_avatar'] ),
			'show_title'         => ! empty( $raw['show_title'] ),
			'show_content'       => true,
			'show_rating'        => ! empty( $raw['show_rating'] ),
			'show_author_name'   => ! empty( $raw['show_author_name'] ),
			'show_role_company'  => ! empty( $raw['show_role_company'] ),
			'show_location'      => ! empty( $raw['show_location'] ),
			'show_date'          => ! empty( $raw['show_date'] ),
			'show_verified'      => ! empty( $raw['show_verified'] ),
			'show_socials'       => ! empty( $raw['show_socials'] ),
			'show_video'         => ! empty( $raw['show_video'] ),
			'video_open_mode'    => in_array( $vmode, array( 'popup', 'inline' ), true ) ? $vmode : 'popup',
			'show_custom_fields' => ! empty( $raw['show_custom_fields'] ),
			'enable_schema'      => ! empty( $raw['enable_schema'] ),
			'schema_item_name'   => sanitize_text_field( (string) ( $raw['schema_item_name'] ?? '' ) ),
		);
	}

	/**
	 * Columnas personalizadas en el listado de vistas.
	 *
	 * @param array<string, string> $columns Columnas actuales.
	 * @return array<string, string>
	 */
	public function customize_columns( array $columns ): array {
		return array(
			'cb'            => $columns['cb'] ?? '<input type="checkbox" />',
			'title'         => esc_html__( 'Nombre de la Vista', 'testimonios-wp' ),
			'twp_shortcode' => esc_html__( 'Shortcode', 'testimonios-wp' ),
			'twp_layout'    => esc_html__( 'Layout / Tema', 'testimonios-wp' ),
			'date'          => esc_html__( 'Fecha', 'testimonios-wp' ),
		);
	}

	/**
	 * Renderiza el contenido de las columnas de vistas.
	 *
	 * @param string $column  Nombre de columna.
	 * @param int    $post_id ID de la vista.
	 */
	public function render_column( string $column, int $post_id ): void {
		if ( 'twp_shortcode' === $column ) {
			printf(
				'<input type="text" readonly class="code" value="[twp_view id=&quot;%d&quot;]" onclick="this.select();" style="width:180px;" />',
				absint( $post_id )
			);
		} elseif ( 'twp_layout' === $column ) {
			$cfg     = self::get_config( $post_id );
			$layouts = self::get_layouts();
			$themes  = self::get_themes();
			echo '<strong>' . esc_html( $layouts[ $cfg['layout'] ] ?? (string) $cfg['layout'] ) . '</strong><br>';
			echo '<span class="twp-muted">' . esc_html( $themes[ $cfg['theme'] ] ?? (string) $cfg['theme'] ) . '</span>';
		}
	}

	/**
	 * Añade acción "Duplicar" con 1 clic en el listado de vistas.
	 *
	 * @param array<string, string> $actions Acciones actuales.
	 * @param WP_Post               $post    Post actual.
	 * @return array<string, string>
	 */
	public function add_duplicate_action( mixed $actions, mixed $post ): mixed {
		if ( ! is_array( $actions ) || ! $post instanceof WP_Post || self::CPT_VIEW !== $post->post_type || ! current_user_can( 'edit_posts' ) ) {
			return $actions;
		}

		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'twp_duplicate_view',
					'post_id' => $post->ID,
				),
				admin_url( 'admin.php' )
			),
			'twp_duplicate_view_' . $post->ID
		);

		$actions['twp_duplicate'] = sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Duplicar', 'testimonios-wp' ) );
		return $actions;
	}

	/**
	 * Duplica una vista con toda su configuración.
	 */
	public function handle_duplicate(): void {
		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;
		if ( $post_id <= 0 ) {
			wp_die( esc_html__( 'ID de vista no válido.', 'testimonios-wp' ), 400 );
		}

		Security::verify_admin_action( 'twp_duplicate_view_' . $post_id, '_wpnonce', 'edit_posts' );

		$original = get_post( $post_id );
		if ( ! $original instanceof WP_Post || self::CPT_VIEW !== $original->post_type ) {
			wp_die( esc_html__( 'Vista no encontrada.', 'testimonios-wp' ), 404 );
		}

		$new_id = wp_insert_post(
			array(
				'post_type'   => self::CPT_VIEW,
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
