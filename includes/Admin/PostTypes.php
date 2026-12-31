<?php
/**
 * Registro de Custom Post Types, Taxonomías, columnas personalizadas,
 * reordenamiento Drag & Drop (menu_order) y duplicación en 1 clic.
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
 * Gestor de CPT twp_testimonial y Taxonomía twp_group.
 */
final class PostTypes {

	/**
	 * Slug del CPT principal de testimonios.
	 */
	public const CPT_TESTIMONIAL = 'twp_testimonial';

	/**
	 * Slug de la taxonomía de grupos/categorías.
	 */
	public const TAX_GROUP = 'twp_group';

	/**
	 * Registra los hooks de CPT, taxonomías, columnas, duplicación y reordenamiento.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_post_types' ), 5 );
		add_action( 'init', array( $this, 'register_taxonomies' ), 6 );

		if ( is_admin() ) {
			add_filter( 'manage_' . self::CPT_TESTIMONIAL . '_posts_columns', array( $this, 'customize_columns' ) );
			add_action( 'manage_' . self::CPT_TESTIMONIAL . '_posts_custom_column', array( $this, 'render_column_content' ), 10, 2 );
			add_filter( 'manage_edit-' . self::CPT_TESTIMONIAL . '_sortable_columns', array( $this, 'sortable_columns' ) );
			add_filter( 'post_row_actions', array( $this, 'add_duplicate_row_action' ), 10, 2 );
			add_action( 'admin_action_twp_duplicate_testimonial', array( $this, 'handle_duplicate_action' ) );
			add_action( 'wp_ajax_twp_reorder_testimonials', array( $this, 'handle_ajax_reorder' ) );
			add_action( 'pre_get_posts', array( $this, 'default_admin_order' ) );
		}
	}

	/**
	 * Registra el Custom Post Type twp_testimonial.
	 */
	public function register_post_types(): void {
		$labels = array(
			'name'                  => _x( 'Testimonios', 'Post type general name', 'testimonios-wp' ),
			'singular_name'         => _x( 'Testimonio', 'Post type singular name', 'testimonios-wp' ),
			'menu_name'             => _x( 'TestimoniosWP', 'Admin Menu text', 'testimonios-wp' ),
			'name_admin_bar'        => _x( 'Testimonio', 'Add New on Toolbar', 'testimonios-wp' ),
			'add_new'               => __( 'Añadir nuevo', 'testimonios-wp' ),
			'add_new_item'          => __( 'Añadir nuevo testimonio', 'testimonios-wp' ),
			'new_item'              => __( 'Nuevo testimonio', 'testimonios-wp' ),
			'edit_item'             => __( 'Editar testimonio', 'testimonios-wp' ),
			'view_item'             => __( 'Ver testimonio', 'testimonios-wp' ),
			'all_items'             => __( 'Todos los testimonios', 'testimonios-wp' ),
			'search_items'          => __( 'Buscar testimonios', 'testimonios-wp' ),
			'not_found'             => __( 'No se encontraron testimonios.', 'testimonios-wp' ),
			'not_found_in_trash'    => __( 'No hay testimonios en la papelera.', 'testimonios-wp' ),
			'featured_image'        => __( 'Foto / Avatar del revisor', 'testimonios-wp' ),
			'set_featured_image'    => __( 'Establecer foto / avatar', 'testimonios-wp' ),
			'remove_featured_image' => __( 'Quitar foto / avatar', 'testimonios-wp' ),
			'use_featured_image'    => __( 'Usar como foto / avatar', 'testimonios-wp' ),
		);

		$args = array(
			'labels'             => $labels,
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => true,
			'show_in_menu'       => false, // Gestionado por Menu.php con contador de pendientes e ícono SVG.
			'show_in_admin_bar'  => true,
			'show_in_rest'       => true,
			'rest_base'          => 'twp-testimonials',
			'query_var'          => false,
			'rewrite'            => false,
			'capability_type'    => 'post',
			'has_archive'        => false,
			'hierarchical'       => false,
			'menu_position'      => 26,
			'supports'           => array( 'title', 'editor', 'thumbnail', 'page-attributes' ),
			'taxonomies'         => array( self::TAX_GROUP ),
		);

		register_post_type( self::CPT_TESTIMONIAL, $args );
	}

	/**
	 * Registra la taxonomía jerárquica twp_group.
	 */
	public function register_taxonomies(): void {
		$labels = array(
			'name'              => _x( 'Grupos de Testimonios', 'taxonomy general name', 'testimonios-wp' ),
			'singular_name'     => _x( 'Grupo', 'taxonomy singular name', 'testimonios-wp' ),
			'search_items'      => __( 'Buscar grupos', 'testimonios-wp' ),
			'all_items'         => __( 'Todos los grupos', 'testimonios-wp' ),
			'parent_item'       => __( 'Grupo padre', 'testimonios-wp' ),
			'parent_item_colon' => __( 'Grupo padre:', 'testimonios-wp' ),
			'edit_item'         => __( 'Editar grupo', 'testimonios-wp' ),
			'update_item'       => __( 'Actualizar grupo', 'testimonios-wp' ),
			'add_new_item'      => __( 'Añadir nuevo grupo', 'testimonios-wp' ),
			'new_item_name'     => __( 'Nombre del nuevo grupo', 'testimonios-wp' ),
			'menu_name'         => __( 'Grupos', 'testimonios-wp' ),
		);

		$args = array(
			'hierarchical'      => true,
			'labels'            => $labels,
			'show_ui'           => true,
			'show_admin_column' => false,
			'show_in_rest'      => true,
			'query_var'         => false,
			'rewrite'           => false,
		);

		register_taxonomy( self::TAX_GROUP, array( self::CPT_TESTIMONIAL ), $args );
	}

	/**
	 * Define las columnas personalizadas en el listado de testimonios.
	 *
	 * @param array<string, string> $columns Columnas existentes.
	 * @return array<string, string>
	 */
	public function customize_columns( array $columns ): array {
		return array(
			'cb'             => $columns['cb'] ?? '<input type="checkbox" />',
			'twp_drag'       => '<span class="screen-reader-text">' . esc_html__( 'Ordenar', 'testimonios-wp' ) . '</span>&#8597;',
			'twp_avatar'     => esc_html__( 'Avatar', 'testimonios-wp' ),
			'title'          => esc_html__( 'Título', 'testimonios-wp' ),
			'twp_reviewer'   => esc_html__( 'Revisor / Empresa', 'testimonios-wp' ),
			'twp_rating'     => esc_html__( 'Valoración', 'testimonios-wp' ),
			'twp_groups'     => esc_html__( 'Grupos', 'testimonios-wp' ),
			'twp_badges'     => esc_html__( 'Estado / Video', 'testimonios-wp' ),
			'date'           => esc_html__( 'Fecha', 'testimonios-wp' ),
		);
	}

	/**
	 * Renderiza el contenido de cada columna personalizada.
	 *
	 * @param string $column  Clave de columna.
	 * @param int    $post_id ID del testimonio.
	 */
	public function render_column_content( string $column, int $post_id ): void {
		switch ( $column ) {
			case 'twp_drag':
				echo '<span class="twp-drag-handle" draggable="true" title="' . esc_attr__( 'Arrastra para reordenar', 'testimonios-wp' ) . '" data-post-id="' . esc_attr( (string) $post_id ) . '">&#9776;</span>';
				break;

			case 'twp_avatar':
				$thumb = get_the_post_thumbnail( $post_id, array( 44, 44 ), array( 'class' => 'twp-admin-avatar' ) );
				if ( '' !== $thumb ) {
					echo wp_kses_post( $thumb );
				} else {
					$name    = (string) get_post_meta( $post_id, '_twp_author_name', true );
					$initial = '' !== $name ? mb_strtoupper( mb_substr( $name, 0, 1 ) ) : 'T';
					printf( '<span class="twp-admin-avatar twp-admin-avatar--placeholder">%s</span>', esc_html( $initial ) );
				}
				break;

			case 'twp_reviewer':
				$name    = (string) get_post_meta( $post_id, '_twp_author_name', true );
				$role    = (string) get_post_meta( $post_id, '_twp_author_role', true );
				$company = (string) get_post_meta( $post_id, '_twp_author_company', true );
				$sub     = trim( $role . ( '' !== $role && '' !== $company ? ' · ' : '' ) . $company );

				echo '<strong>' . esc_html( '' !== $name ? $name : '—' ) . '</strong>';
				if ( '' !== $sub ) {
					echo '<br><span class="twp-muted">' . esc_html( $sub ) . '</span>';
				}
				break;

			case 'twp_rating':
				$rating = (float) get_post_meta( $post_id, '_twp_rating', true );
				if ( $rating <= 0 ) {
					echo '<span class="twp-muted">—</span>';
					break;
				}
				$full = (int) floor( $rating );
				$half = ( $rating - $full ) >= 0.5 ? 1 : 0;
				$str  = str_repeat( '★', $full ) . ( $half ? '½' : '' ) . str_repeat( '☆', max( 0, 5 - $full - $half ) );
				printf(
					'<span class="twp-stars-badge" title="%s">%s <small>(%s)</small></span>',
					esc_attr( number_format( $rating, 1 ) . '/5' ),
					esc_html( $str ),
					esc_html( number_format( $rating, 1 ) )
				);
				break;

			case 'twp_groups':
				$terms = get_the_terms( $post_id, self::TAX_GROUP );
				if ( is_array( $terms ) && ! empty( $terms ) ) {
					$names = array_map( static fn( $t ): string => $t->name, $terms );
					echo esc_html( implode( ', ', $names ) );
				} else {
					echo '<span class="twp-muted">—</span>';
				}
				break;

			case 'twp_badges':
				$verified  = (bool) get_post_meta( $post_id, '_twp_verified', true );
				$video_url = (string) get_post_meta( $post_id, '_twp_video_url', true );

				if ( $verified ) {
					echo '<span class="twp-pill twp-pill--verified">' . esc_html__( 'Verificado', 'testimonios-wp' ) . '</span> ';
				}
				if ( '' !== $video_url ) {
					echo '<span class="twp-pill twp-pill--video">' . esc_html__( 'Video', 'testimonios-wp' ) . '</span>';
				}
				if ( ! $verified && '' === $video_url ) {
					echo '<span class="twp-muted">—</span>';
				}
				break;
		}
	}

	/**
	 * Define qué columnas son ordenables.
	 *
	 * @param array<string, string> $columns Columnas ordenables.
	 * @return array<string, string>
	 */
	public function sortable_columns( array $columns ): array {
		$columns['twp_rating'] = 'twp_rating';
		return $columns;
	}

	/**
	 * Ordena el listado administrativo por menu_order por defecto si el usuario no eligió otro orden.
	 *
	 * @param \WP_Query $query Consulta principal del listado.
	 */
	public function default_admin_order( \WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( self::CPT_TESTIMONIAL !== $query->get( 'post_type' ) ) {
			return;
		}

		$orderby = (string) $query->get( 'orderby' );
		if ( '' === $orderby ) {
			$query->set( 'orderby', array( 'menu_order' => 'ASC', 'date' => 'DESC' ) );
		} elseif ( 'twp_rating' === $orderby ) {
			$query->set( 'meta_key', '_twp_rating' );
			$query->set( 'orderby', 'meta_value_num' );
		}
	}

	/**
	 * Añade la acción rápida "Duplicar" en cada fila de testimonios.
	 *
	 * @param array<string, string> $actions Acciones actuales.
	 * @param WP_Post               $post    Objeto post.
	 * @return array<string, string>
	 */
	public function add_duplicate_row_action( mixed $actions, mixed $post ): mixed {
		if ( ! is_array( $actions ) || ! $post instanceof WP_Post || self::CPT_TESTIMONIAL !== $post->post_type || ! current_user_can( 'edit_posts' ) ) {
			return $actions;
		}

		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'twp_duplicate_testimonial',
					'post_id' => $post->ID,
				),
				admin_url( 'admin.php' )
			),
			'twp_duplicate_' . $post->ID
		);

		$actions['twp_duplicate'] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $url ),
			esc_html__( 'Duplicar', 'testimonios-wp' )
		);

		return $actions;
	}

	/**
	 * Duplica un testimonio incluyendo todos sus metadatos, imagen destacada y grupos.
	 */
	public function handle_duplicate_action(): void {
		$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;
		if ( $post_id <= 0 ) {
			wp_die( esc_html__( 'ID de testimonio no válido.', 'testimonios-wp' ), 400 );
		}

		Security::verify_admin_action( 'twp_duplicate_' . $post_id, '_wpnonce', 'edit_posts' );

		$original = get_post( $post_id );
		if ( ! $original instanceof WP_Post || self::CPT_TESTIMONIAL !== $original->post_type ) {
			wp_die( esc_html__( 'Testimonio no encontrado.', 'testimonios-wp' ), 404 );
		}

		$new_id = wp_insert_post(
			array(
				'post_type'    => self::CPT_TESTIMONIAL,
				'post_title'   => $original->post_title . ' ' . __( '(Copia)', 'testimonios-wp' ),
				'post_content' => $original->post_content,
				'post_status'  => 'draft',
				'post_author'  => get_current_user_id(),
				'menu_order'   => $original->menu_order + 1,
			),
			true
		);

		if ( is_wp_error( $new_id ) ) {
			wp_die( esc_html( $new_id->get_error_message() ), 500 );
		}

		// Copiar metadatos propios del testimonio.
		$meta = get_post_meta( $post_id );
		if ( is_array( $meta ) ) {
			foreach ( $meta as $meta_key => $values ) {
				if ( ! str_starts_with( (string) $meta_key, '_twp_' ) && '_thumbnail_id' !== $meta_key ) {
					continue;
				}
				foreach ( $values as $raw_value ) {
					update_post_meta( $new_id, (string) $meta_key, Security::safe_unserialize( (string) $raw_value ) );
				}
			}
		}

		// Copiar términos de taxonomía.
		$terms = wp_get_object_terms( $post_id, self::TAX_GROUP, array( 'fields' => 'ids' ) );
		if ( is_array( $terms ) && ! empty( $terms ) ) {
			wp_set_object_terms( $new_id, array_map( 'intval', $terms ), self::TAX_GROUP );
		}

		wp_safe_redirect( admin_url( 'post.php?action=edit&post=' . $new_id ) );
		exit;
	}

	/**
	 * Guarda el nuevo orden Drag & Drop (menu_order) mediante AJAX con consultas preparadas.
	 */
	public function handle_ajax_reorder(): void {
		Security::verify_ajax_request( 'twp_reorder_testimonials', 'nonce', 'edit_others_posts' );

		$raw_order = isset( $_POST['order'] ) ? sanitize_text_field( wp_unslash( $_POST['order'] ) ) : '';
		$ids       = array_values( array_filter( array_map( 'absint', explode( ',', $raw_order ) ) ) );

		if ( empty( $ids ) ) {
			wp_send_json_error( array( 'message' => __( 'Lista de orden vacía.', 'testimonios-wp' ) ), 400 );
		}

		global $wpdb;

		foreach ( $ids as $position => $post_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$wpdb->posts,
				array( 'menu_order' => (int) $position ),
				array(
					'ID'        => $post_id,
					'post_type' => self::CPT_TESTIMONIAL,
				),
				array( '%d' ),
				array( '%d', '%s' )
			);
			clean_post_cache( $post_id );
		}

		wp_send_json_success( array( 'updated' => count( $ids ) ) );
	}
}
