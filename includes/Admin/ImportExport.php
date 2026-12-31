<?php
/**
 * Importador y Exportador CSV/JSON con protección estricta contra CSV Injection
 * y acción opcional/explícita para importar plantillas de vistas y formularios
 * (CERO testimonios inventados).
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
 * Herramientas de Exportación, Importación y Plantillas de Ejemplo.
 */
final class ImportExport {

	/**
	 * Slug de la página.
	 */
	public const PAGE_SLUG = 'testwp-import-export';

	/**
	 * Registra los handlers admin-post.
	 */
	public function register(): void {
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_post_twp_export_csv', array( $this, 'handle_export_csv' ) );
		add_action( 'admin_post_twp_export_json', array( $this, 'handle_export_json' ) );
		add_action( 'admin_post_twp_import_file', array( $this, 'handle_import_file' ) );
		add_action( 'admin_post_twp_import_templates', array( $this, 'handle_import_templates' ) );
	}

	/**
	 * Exporta todos los testimonios a CSV neutralizando celdas contra CSV Injection.
	 */
	public function handle_export_csv(): void {
		Security::verify_admin_action( 'twp_export_csv_action', '_wpnonce', 'manage_options' );

		$posts = get_posts(
			array(
				'post_type'      => PostTypes::CPT_TESTIMONIAL,
				'post_status'    => array( 'publish', 'pending', 'draft', 'private' ),
				'posts_per_page' => -1,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="testimonios-wp-' . gmdate( 'Y-m-d' ) . '.csv"' );

		$out = fopen( 'php://output', 'w' );
		if ( false === $out ) {
			exit;
		}

		// BOM UTF-8 para Excel.
		fwrite( $out, "\xEF\xBB\xBF" );

		fputcsv(
			$out,
			array(
				'title',
				'content',
				'status',
				'author_name',
				'author_email',
				'author_role',
				'author_company',
				'company_url',
				'rating',
				'location',
				'country_code',
				'verified',
				'video_url',
				'groups',
				'date',
			)
		);

		foreach ( $posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$terms       = get_the_terms( $post->ID, PostTypes::TAX_GROUP );
			$group_names = is_array( $terms ) ? implode( '|', array_map( static fn( $t ): string => $t->name, $terms ) ) : '';

			$row = array(
				$post->post_title,
				wp_strip_all_tags( $post->post_content ),
				$post->post_status,
				(string) get_post_meta( $post->ID, '_twp_author_name', true ),
				(string) get_post_meta( $post->ID, '_twp_author_email', true ),
				(string) get_post_meta( $post->ID, '_twp_author_role', true ),
				(string) get_post_meta( $post->ID, '_twp_author_company', true ),
				(string) get_post_meta( $post->ID, '_twp_company_url', true ),
				(string) get_post_meta( $post->ID, '_twp_rating', true ),
				(string) get_post_meta( $post->ID, '_twp_location', true ),
				(string) get_post_meta( $post->ID, '_twp_country_code', true ),
				(string) get_post_meta( $post->ID, '_twp_verified', true ),
				(string) get_post_meta( $post->ID, '_twp_video_url', true ),
				$group_names,
				(string) get_post_meta( $post->ID, '_twp_testimonial_date', true ),
			);

			// Protección estricta contra CSV Injection en cada celda.
			$safe_row = array_map( array( Security::class, 'sanitize_csv_cell' ), $row );
			fputcsv( $out, $safe_row );
		}

		fclose( $out );
		exit;
	}

	/**
	 * Exporta testimonios y vistas en formato JSON estructurado.
	 */
	public function handle_export_json(): void {
		Security::verify_admin_action( 'twp_export_json_action', '_wpnonce', 'manage_options' );

		$posts = get_posts(
			array(
				'post_type'      => PostTypes::CPT_TESTIMONIAL,
				'post_status'    => array( 'publish', 'pending', 'draft', 'private' ),
				'posts_per_page' => -1,
			)
		);

		$testimonials = array();
		foreach ( $posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$terms          = get_the_terms( $post->ID, PostTypes::TAX_GROUP );
			$testimonials[] = array(
				'title'          => $post->post_title,
				'content'        => $post->post_content,
				'status'         => $post->post_status,
				'author_name'    => (string) get_post_meta( $post->ID, '_twp_author_name', true ),
				'author_email'   => (string) get_post_meta( $post->ID, '_twp_author_email', true ),
				'author_role'    => (string) get_post_meta( $post->ID, '_twp_author_role', true ),
				'author_company' => (string) get_post_meta( $post->ID, '_twp_author_company', true ),
				'company_url'    => (string) get_post_meta( $post->ID, '_twp_company_url', true ),
				'rating'         => (float) get_post_meta( $post->ID, '_twp_rating', true ),
				'location'       => (string) get_post_meta( $post->ID, '_twp_location', true ),
				'country_code'   => (string) get_post_meta( $post->ID, '_twp_country_code', true ),
				'verified'       => (bool) get_post_meta( $post->ID, '_twp_verified', true ),
				'video_url'      => (string) get_post_meta( $post->ID, '_twp_video_url', true ),
				'groups'         => is_array( $terms ) ? array_map( static fn( $t ): string => $t->name, $terms ) : array(),
			);
		}

		$payload = array(
			'plugin'       => 'TestimoniosWP',
			'version'      => TESTWP_VERSION,
			'exported_at'  => gmdate( 'c' ),
			'testimonials' => $testimonials,
		);

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="testimonios-wp-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		exit;
	}

	/**
	 * Importa testimonios desde un archivo CSV o JSON validado.
	 */
	public function handle_import_file(): void {
		Security::verify_admin_action( 'twp_import_file_action', '_wpnonce', 'manage_options' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$file = isset( $_FILES['twp_import_file'] ) && is_array( $_FILES['twp_import_file'] ) ? $_FILES['twp_import_file'] : null;
		if ( null === $file || empty( $file['tmp_name'] ) || ! is_uploaded_file( (string) $file['tmp_name'] ) ) {
			$this->redirect_notice( 'error', 0 );
		}

		if ( (int) ( $file['size'] ?? 0 ) > 10 * 1024 * 1024 ) {
			$this->redirect_notice( 'too_large', 0 );
		}

		$ext      = strtolower( pathinfo( sanitize_file_name( (string) ( $file['name'] ?? '' ) ), PATHINFO_EXTENSION ) );
		$imported = 0;

		if ( 'json' === $ext ) {
			$raw  = (string) file_get_contents( (string) $file['tmp_name'] );
			$data = json_decode( $raw, true );
			$list = is_array( $data ) && isset( $data['testimonials'] ) && is_array( $data['testimonials'] ) ? $data['testimonials'] : array();
			foreach ( $list as $item ) {
				if ( is_array( $item ) && $this->insert_imported_testimonial( $item ) ) {
					++$imported;
				}
			}
		} elseif ( 'csv' === $ext ) {
			$fh = fopen( (string) $file['tmp_name'], 'r' );
			if ( false !== $fh ) {
				$header = fgetcsv( $fh );
				if ( is_array( $header ) ) {
					$header = array_map( static fn( $h ): string => sanitize_key( ltrim( (string) $h, "\xEF\xBB\xBF" ) ), $header );
					while ( false !== ( $row = fgetcsv( $fh ) ) ) {
						if ( count( $row ) !== count( $header ) ) {
							continue;
						}
						$assoc = array_combine( $header, $row );
						if ( is_array( $assoc ) ) {
							if ( isset( $assoc['groups'] ) && is_string( $assoc['groups'] ) ) {
								$assoc['groups'] = array_filter( array_map( 'trim', explode( '|', $assoc['groups'] ) ) );
							}
							if ( $this->insert_imported_testimonial( $assoc ) ) {
								++$imported;
							}
						}
					}
				}
				fclose( $fh );
			}
		} else {
			$this->redirect_notice( 'invalid_ext', 0 );
		}

		$this->redirect_notice( 'imported', $imported );
	}

	/**
	 * Acción explícita y opcional: importa únicamente plantillas de Vistas y Formularios preconfiguradas
	 * (sin insertar testimonios inventados).
	 */
	public function handle_import_templates(): void {
		Security::verify_admin_action( 'twp_import_templates_action', '_wpnonce', 'manage_options' );

		$templates = array(
			array(
				'title'  => __( 'Plantilla: Grid Corporativo 3 Columnas', 'testimonios-wp' ),
				'config' => array(
					'layout'             => 'grid',
					'theme'              => 'elevated',
					'cols_desktop'       => 3,
					'show_group_filter'  => true,
					'show_rating_filter' => true,
					'show_search'        => true,
					'pagination_type'    => 'load_more',
				),
			),
			array(
				'title'  => __( 'Plantilla: Carrusel Moderno Glass', 'testimonios-wp' ),
				'config' => array(
					'layout'       => 'carousel',
					'theme'        => 'glass',
					'cols_desktop' => 3,
					'autoplay'     => true,
				),
			),
			array(
				'title'  => __( 'Plantilla: Bento Grid Oscuro', 'testimonios-wp' ),
				'config' => array(
					'layout'     => 'bento',
					'theme'      => 'dark',
					'star_style' => 'glow',
				),
			),
		);

		$created = 0;
		foreach ( $templates as $tpl ) {
			$id = wp_insert_post(
				array(
					'post_type'   => ViewsBuilder::CPT_VIEW,
					'post_title'  => $tpl['title'],
					'post_status' => 'publish',
				),
				true
			);
			if ( ! is_wp_error( $id ) ) {
				update_post_meta( (int) $id, ViewsBuilder::META_CONFIG, ViewsBuilder::sanitize_config( array_merge( ViewsBuilder::get_default_config(), $tpl['config'] ) ) );
				++$created;
			}
		}

		// Plantilla de Formulario con Grabador WebRTC listo.
		$form_id = wp_insert_post(
			array(
				'post_type'   => FormBuilder::CPT_FORM,
				'post_title'  => __( 'Plantilla: Formulario con Video WebRTC', 'testimonios-wp' ),
				'post_status' => 'publish',
			),
			true
		);
		if ( ! is_wp_error( $form_id ) ) {
			update_post_meta( (int) $form_id, FormBuilder::META_CONFIG, FormBuilder::get_default_config() );
			++$created;
		}

		$this->redirect_notice( 'templates_ok', $created );
	}

	/**
	 * Inserta un testimonio sanitizado proveniente de CSV o JSON.
	 *
	 * @param array<string, mixed> $item Registro crudo.
	 * @return bool
	 */
	private function insert_imported_testimonial( array $item ): bool {
		$title   = sanitize_text_field( (string) ( $item['title'] ?? '' ) );
		$content = wp_kses_post( (string) ( $item['content'] ?? '' ) );
		$author  = sanitize_text_field( (string) ( $item['author_name'] ?? '' ) );

		if ( '' === $title && '' === $content && '' === $author ) {
			return false;
		}

		$raw_status = sanitize_key( (string) ( $item['status'] ?? 'publish' ) );
		$status     = in_array( $raw_status, array( 'publish', 'pending', 'draft', 'private' ), true ) ? $raw_status : 'publish';

		$post_id = wp_insert_post(
			array(
				'post_type'    => PostTypes::CPT_TESTIMONIAL,
				'post_title'   => '' !== $title ? $title : $author,
				'post_content' => $content,
				'post_status'  => $status,
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return false;
		}

		$rating = max( 0.5, min( 5.0, round( (float) ( $item['rating'] ?? 5.0 ) * 2 ) / 2 ) );

		update_post_meta( (int) $post_id, '_twp_author_name', $author );
		update_post_meta( (int) $post_id, '_twp_author_email', sanitize_email( (string) ( $item['author_email'] ?? '' ) ) );
		update_post_meta( (int) $post_id, '_twp_author_role', sanitize_text_field( (string) ( $item['author_role'] ?? '' ) ) );
		update_post_meta( (int) $post_id, '_twp_author_company', sanitize_text_field( (string) ( $item['author_company'] ?? '' ) ) );
		update_post_meta( (int) $post_id, '_twp_company_url', esc_url_raw( (string) ( $item['company_url'] ?? '' ) ) );
		update_post_meta( (int) $post_id, '_twp_rating', number_format( $rating, 1, '.', '' ) );
		update_post_meta( (int) $post_id, '_twp_location', sanitize_text_field( (string) ( $item['location'] ?? '' ) ) );
		update_post_meta( (int) $post_id, '_twp_country_code', strtoupper( sanitize_text_field( (string) ( $item['country_code'] ?? '' ) ) ) );
		update_post_meta( (int) $post_id, '_twp_verified', ! empty( $item['verified'] ) ? '1' : '0' );
		update_post_meta( (int) $post_id, '_twp_video_url', esc_url_raw( (string) ( $item['video_url'] ?? '' ) ) );

		if ( ! empty( $item['groups'] ) && is_array( $item['groups'] ) ) {
			$term_ids = array();
			foreach ( $item['groups'] as $gname ) {
				$gname = sanitize_text_field( (string) $gname );
				if ( '' === $gname ) {
					continue;
				}
				$term = term_exists( $gname, PostTypes::TAX_GROUP );
				if ( ! $term ) {
					$term = wp_insert_term( $gname, PostTypes::TAX_GROUP );
				}
				if ( is_array( $term ) && isset( $term['term_id'] ) ) {
					$term_ids[] = (int) $term['term_id'];
				}
			}
			if ( ! empty( $term_ids ) ) {
				wp_set_object_terms( (int) $post_id, $term_ids, PostTypes::TAX_GROUP );
			}
		}

		return true;
	}

	/**
	 * Renderiza la página de Importar / Exportar y Plantillas de Ejemplo.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos para acceder a esta sección.', 'testimonios-wp' ) );
		}
		?>
		<div class="wrap twp-wrap">
			<h1><?php esc_html_e( 'Importar / Exportar y Plantillas', 'testimonios-wp' ); ?></h1>

			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET['twp_ie'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$code = sanitize_key( wp_unslash( $_GET['twp_ie'] ) );
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$cnt = isset( $_GET['twp_cnt'] ) ? absint( $_GET['twp_cnt'] ) : 0;
				if ( 'imported' === $code ) {
					printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', sprintf( esc_html__( 'Se importaron %d testimonios correctamente.', 'testimonios-wp' ), $cnt ) );
				} elseif ( 'templates_ok' === $code ) {
					printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', sprintf( esc_html__( 'Se crearon %d plantillas de Vistas y Formularios listas para usar (sin testimonios inventados).', 'testimonios-wp' ), $cnt ) );
				} else {
					echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'No se pudo procesar el archivo. Verifica que sea un CSV o JSON válido (máx. 10 MB).', 'testimonios-wp' ) . '</p></div>';
				}
			}
			?>

			<div class="twp-card">
				<h2><?php esc_html_e( 'Exportar Testimonios', 'testimonios-wp' ); ?></h2>
				<p><?php esc_html_e( 'Exportación segura con protección automática contra CSV Injection.', 'testimonios-wp' ); ?></p>
				<div style="display:flex;gap:10px;flex-wrap:wrap;">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="twp_export_csv" />
						<?php wp_nonce_field( 'twp_export_csv_action' ); ?>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Descargar CSV', 'testimonios-wp' ); ?></button>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="twp_export_json" />
						<?php wp_nonce_field( 'twp_export_json_action' ); ?>
						<button type="submit" class="button button-secondary"><?php esc_html_e( 'Descargar JSON', 'testimonios-wp' ); ?></button>
					</form>
				</div>
			</div>

			<div class="twp-card">
				<h2><?php esc_html_e( 'Importar Testimonios (CSV o JSON)', 'testimonios-wp' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
					<input type="hidden" name="action" value="twp_import_file" />
					<?php wp_nonce_field( 'twp_import_file_action' ); ?>
					<input type="file" name="twp_import_file" accept=".csv,.json,text/csv,application/json" required />
					<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Importar archivo', 'testimonios-wp' ); ?></button></p>
				</form>
			</div>

			<div class="twp-card">
				<h2><?php esc_html_e( 'Plantillas de Ejemplo (Opcional)', 'testimonios-wp' ); ?></h2>
				<p><?php esc_html_e( 'Crea 3 vistas preconfiguradas (Grid Corporativo, Carrusel Glass, Bento Oscuro) y 1 formulario con grabador WebRTC. Nunca inserta testimonios falsos ni inventados.', 'testimonios-wp' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="twp_import_templates" />
					<?php wp_nonce_field( 'twp_import_templates_action' ); ?>
					<button type="submit" class="button button-secondary"><?php esc_html_e( 'Importar plantillas de ejemplo', 'testimonios-wp' ); ?></button>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Redirige con aviso de resultado.
	 *
	 * @param string $code  Código.
	 * @param int    $count Conteo.
	 */
	private function redirect_notice( string $code, int $count ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => self::PAGE_SLUG,
					'twp_ie'  => $code,
					'twp_cnt' => $count,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
