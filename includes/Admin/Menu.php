<?php
/**
 * Menú de administración de TestimoniosWP con ícono SVG personalizado,
 * contador de testimonios pendientes y Dashboard con estadísticas reales.
 *
 * @package TestimoniosWP\Admin
 */

declare(strict_types=1);

namespace TestimoniosWP\Admin;

use TestimoniosWP\AI\AiAssistant;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registra la estructura del menú en el panel lateral de WordPress.
 */
final class Menu {

	/**
	 * Slug del menú principal.
	 */
	public const MENU_SLUG = 'testwp-dashboard';

	/**
	 * Registra los hooks del menú.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'register_menus' ) );
		add_filter( 'parent_file', array( $this, 'highlight_parent_menu' ) );
		add_filter( 'submenu_file', array( $this, 'highlight_submenu' ) );
	}

	/**
	 * Devuelve el ícono SVG del plugin codificado en base64 para el menú lateral.
	 *
	 * @return string
	 */
	public static function get_menu_icon_data_uri(): string {
		$icon_file = TESTWP_PLUGIN_DIR . 'assets/images/icon.svg';
		if ( is_readable( $icon_file ) ) {
			$svg = (string) file_get_contents( $icon_file );
			if ( '' !== $svg ) {
				return 'data:image/svg+xml;base64,' . base64_encode( $svg );
			}
		}

		return 'dashicons-testimonial';
	}

	/**
	 * Cuenta los testimonios en estado pendiente.
	 *
	 * @return int
	 */
	private function get_pending_count(): int {
		$counts = wp_count_posts( PostTypes::CPT_TESTIMONIAL );
		return isset( $counts->pending ) ? (int) $counts->pending : 0;
	}

	/**
	 * Registra el menú principal y submenús de TestimoniosWP.
	 */
	public function register_menus(): void {
		$pending_count = $this->get_pending_count();
		$menu_title    = 'TestimoniosWP';

		if ( $pending_count > 0 ) {
			$menu_title .= sprintf(
				' <span class="awaiting-mod count-%1$d"><span class="pending-count" aria-hidden="true">%1$d</span><span class="screen-reader-text">%2$s</span></span>',
				$pending_count,
				sprintf(
					/* translators: %d: Number of pending testimonials. */
					_n( '%d testimonio pendiente', '%d testimonios pendientes', $pending_count, 'testimonios-wp' ),
					$pending_count
				)
			);
		}

		add_menu_page(
			__( 'TestimoniosWP', 'testimonios-wp' ),
			$menu_title,
			'edit_posts',
			self::MENU_SLUG,
			array( $this, 'render_dashboard_page' ),
			self::get_menu_icon_data_uri(),
			26
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Panel de Control', 'testimonios-wp' ),
			__( 'Panel de Control', 'testimonios-wp' ),
			'edit_posts',
			self::MENU_SLUG,
			array( $this, 'render_dashboard_page' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Todos los Testimonios', 'testimonios-wp' ),
			__( 'Todos los Testimonios', 'testimonios-wp' ),
			'edit_posts',
			'edit.php?post_type=' . PostTypes::CPT_TESTIMONIAL
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Añadir Nuevo', 'testimonios-wp' ),
			__( 'Añadir Nuevo', 'testimonios-wp' ),
			'edit_posts',
			'post-new.php?post_type=' . PostTypes::CPT_TESTIMONIAL
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Grupos', 'testimonios-wp' ),
			__( 'Grupos', 'testimonios-wp' ),
			'manage_categories',
			'edit-tags.php?taxonomy=' . PostTypes::TAX_GROUP . '&post_type=' . PostTypes::CPT_TESTIMONIAL
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Vistas / Shortcodes', 'testimonios-wp' ),
			__( 'Vistas / Shortcodes', 'testimonios-wp' ),
			'edit_posts',
			'edit.php?post_type=' . ViewsBuilder::CPT_VIEW
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Formularios', 'testimonios-wp' ),
			__( 'Formularios', 'testimonios-wp' ),
			'edit_posts',
			'edit.php?post_type=' . FormBuilder::CPT_FORM
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Inteligencia Artificial', 'testimonios-wp' ),
			__( 'Inteligencia Artificial', 'testimonios-wp' ),
			'manage_options',
			AiAssistant::PAGE_SLUG,
			array( new AiAssistant(), 'render_page' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Importar / Exportar', 'testimonios-wp' ),
			__( 'Importar / Exportar', 'testimonios-wp' ),
			'manage_options',
			ImportExport::PAGE_SLUG,
			array( new ImportExport(), 'render_page' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Ajustes', 'testimonios-wp' ),
			__( 'Ajustes', 'testimonios-wp' ),
			'manage_options',
			Settings::PAGE_SLUG,
			array( new Settings(), 'render_page' )
		);
	}

	/**
	 * Mantiene resaltado el menú padre TestimoniosWP cuando se editan CPT o taxonomías.
	 *
	 * @param mixed $parent_file Archivo padre actual.
	 * @return mixed
	 */
	public function highlight_parent_menu( mixed $parent_file ): mixed {
		$screen = get_current_screen();
		if ( null === $screen ) {
			return $parent_file;
		}

		if (
			in_array( $screen->post_type, array( PostTypes::CPT_TESTIMONIAL, 'twp_view', 'twp_form' ), true )
			|| PostTypes::TAX_GROUP === $screen->taxonomy
		) {
			return self::MENU_SLUG;
		}

		return $parent_file;
	}

	/**
	 * Mantiene resaltado el submenú activo al editar taxonomía twp_group.
	 *
	 * @param mixed $submenu_file Submenú actual.
	 * @return mixed
	 */
	public function highlight_submenu( mixed $submenu_file ): mixed {
		$screen = get_current_screen();
		if ( null !== $screen && PostTypes::TAX_GROUP === $screen->taxonomy ) {
			return 'edit-tags.php?taxonomy=' . PostTypes::TAX_GROUP . '&post_type=' . PostTypes::CPT_TESTIMONIAL;
		}

		return $submenu_file;
	}

	/**
	 * Renderiza el Dashboard principal con contadores en tiempo real.
	 */
	public function render_dashboard_page(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'No tienes permisos para ver esta página.', 'testimonios-wp' ) );
		}

		$counts    = wp_count_posts( PostTypes::CPT_TESTIMONIAL );
		$published = isset( $counts->publish ) ? (int) $counts->publish : 0;
		$pending   = isset( $counts->pending ) ? (int) $counts->pending : 0;
		$drafts    = isset( $counts->draft ) ? (int) $counts->draft : 0;
		$groups    = wp_count_terms( array( 'taxonomy' => PostTypes::TAX_GROUP, 'hide_empty' => false ) );
		$groups    = is_wp_error( $groups ) ? 0 : (int) $groups;

		// Calcular promedio real de estrellas de testimonios publicados.
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$avg_rating = (float) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT AVG(CAST(pm.meta_value AS DECIMAL(3,2)))
				 FROM {$wpdb->postmeta} pm
				 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				 WHERE p.post_type = %s AND p.post_status = 'publish' AND pm.meta_key = '_twp_rating' AND pm.meta_value > 0",
				PostTypes::CPT_TESTIMONIAL
			)
		);
		?>
		<div class="wrap twp-wrap">
			<div class="twp-header">
				<div class="twp-header__brand">
					<img src="<?php echo esc_url( TESTWP_PLUGIN_URL . 'assets/images/icon-128x128.svg' ); ?>" alt="TestimoniosWP" class="twp-header__logo" width="44" height="44" />
					<div>
						<h1><?php esc_html_e( 'TestimoniosWP', 'testimonios-wp' ); ?> <span class="twp-version-badge">v<?php echo esc_html( TESTWP_VERSION ); ?></span></h1>
						<p class="twp-muted"><?php esc_html_e( 'Gestión profesional de reseñas, video-testimonios y prueba social para WordPress.', 'testimonios-wp' ); ?></p>
					</div>
				</div>
				<div class="twp-header__actions">
					<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . PostTypes::CPT_TESTIMONIAL ) ); ?>" class="button button-primary">
						<?php esc_html_e( '+ Añadir Testimonio', 'testimonios-wp' ); ?>
					</a>
					<a href="<?php echo esc_url( TESTESTWP_SUPPORT_WHATSAPP_URL ); ?>" target="_blank" rel="noopener noreferrer" class="button twp-btn-whatsapp">
						<?php
						printf(
							/* translators: %s: WhatsApp support phone number. */
							esc_html__( 'Soporte WhatsApp (%s)', 'testimonios-wp' ),
							esc_html( TESTWP_SUPPORT_WHATSAPP )
						);
						?>
					</a>
				</div>
			</div>

			<div class="twp-stats-grid">
				<div class="twp-stat-card">
					<span class="twp-stat-card__label"><?php esc_html_e( 'Publicados', 'testimonios-wp' ); ?></span>
					<strong class="twp-stat-card__value"><?php echo esc_html( (string) $published ); ?></strong>
				</div>
				<div class="twp-stat-card twp-stat-card--accent">
					<span class="twp-stat-card__label"><?php esc_html_e( 'Pendientes de Revisión', 'testimonios-wp' ); ?></span>
					<strong class="twp-stat-card__value"><?php echo esc_html( (string) $pending ); ?></strong>
				</div>
				<div class="twp-stat-card">
					<span class="twp-stat-card__label"><?php esc_html_e( 'Valoración Promedio', 'testimonios-wp' ); ?></span>
					<strong class="twp-stat-card__value"><?php echo $avg_rating > 0 ? esc_html( number_format( $avg_rating, 2 ) . ' ★' ) : '—'; ?></strong>
				</div>
				<div class="twp-stat-card">
					<span class="twp-stat-card__label"><?php esc_html_e( 'Grupos / Borradores', 'testimonios-wp' ); ?></span>
					<strong class="twp-stat-card__value"><?php echo esc_html( $groups . ' / ' . $drafts ); ?></strong>
				</div>
			</div>

			<div class="twp-card">
				<h2><?php esc_html_e( 'Accesos Rápidos', 'testimonios-wp' ); ?></h2>
				<div class="twp-quick-links">
					<a class="twp-quick-link" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . PostTypes::CPT_TESTIMONIAL ) ); ?>">
						<strong><?php esc_html_e( 'Gestionar Testimonios', 'testimonios-wp' ); ?></strong>
						<span><?php esc_html_e( 'Edita, modera, duplica y reordena mediante arrastrar y soltar.', 'testimonios-wp' ); ?></span>
					</a>
					<a class="twp-quick-link" href="<?php echo esc_url( admin_url( 'edit-tags.php?taxonomy=' . PostTypes::TAX_GROUP . '&post_type=' . PostTypes::CPT_TESTIMONIAL ) ); ?>">
						<strong><?php esc_html_e( 'Grupos y Categorías', 'testimonios-wp' ); ?></strong>
						<span><?php esc_html_e( 'Organiza reseñas por producto, servicio o campaña.', 'testimonios-wp' ); ?></span>
					</a>
					<a class="twp-quick-link" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Settings::PAGE_SLUG ) ); ?>">
						<strong><?php esc_html_e( 'Seguridad y Actualizaciones', 'testimonios-wp' ); ?></strong>
						<span><?php esc_html_e( 'Configura Anti-Spam, moderación por estrellas y actualizaciones por GitHub.', 'testimonios-wp' ); ?></span>
					</a>
				</div>
			</div>
		</div>
		<?php
	}
}
