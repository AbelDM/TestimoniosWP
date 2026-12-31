<?php
/**
 * Motor de consultas avanzadas con caché en Transients, invalidación automática,
 * cálculo de promedios y contadores dinámicos para filtros AJAX.
 *
 * @package TestimoniosWP\Frontend
 */

declare(strict_types=1);

namespace TestimoniosWP\Frontend;

use TestimoniosWP\Admin\PostTypes;
use TestimoniosWP\Admin\Settings;
use WP_Post;
use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Constructor de consultas y caché para TestimoniosWP.
 */
final class QueryBuilder {

	/**
	 * Prefijo de clave de caché en transients.
	 */
	public const CACHE_PREFIX = 'twp_qcache_';

	/**
	 * Registra hooks de invalidación automática de caché al modificar testimonios o grupos.
	 */
	public static function register_cache_invalidation(): void {
		add_action( 'save_post_' . PostTypes::CPT_TESTIMONIAL, array( self::class, 'flush_cache' ) );
		add_action( 'deleted_post', array( self::class, 'flush_cache' ) );
		add_action( 'edited_' . PostTypes::TAX_GROUP, array( self::class, 'flush_cache' ) );
		add_action( 'created_' . PostTypes::TAX_GROUP, array( self::class, 'flush_cache' ) );
		add_action( 'delete_' . PostTypes::TAX_GROUP, array( self::class, 'flush_cache' ) );
	}

	/**
	 * Vacía toda la caché de consultas del plugin usando consulta preparada.
	 */
	public static function flush_cache(): void {
		global $wpdb;

		$like_transient = $wpdb->esc_like( '_transient_' . self::CACHE_PREFIX ) . '%';
		$like_timeout   = $wpdb->esc_like( '_transient_timeout_' . self::CACHE_PREFIX ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$like_transient,
				$like_timeout
			)
		);
	}

	/**
	 * Ejecuta una consulta paginada y filtrable de testimonios con caché opcional.
	 *
	 * @param array<string, mixed> $config  Configuración de la vista.
	 * @param array<string, mixed> $runtime Filtros activos en tiempo de ejecución (page, group, rating, search).
	 * @return array{posts: list<WP_Post>, found_posts: int, max_pages: int, current_page: int}
	 */
	public static function query( array $config, array $runtime = array() ): array {
		$page       = max( 1, absint( $runtime['page'] ?? 1 ) );
		$group_id   = absint( $runtime['group'] ?? 0 );
		$min_star   = isset( $runtime['rating'] ) && '' !== (string) $runtime['rating'] ? (float) $runtime['rating'] : (float) ( $config['min_rating'] ?? 0 );
		$search     = sanitize_text_field( (string) ( $runtime['search'] ?? '' ) );
		$per_page   = max( 1, min( 100, absint( $config['per_page'] ?? 9 ) ) );
		$orderby    = (string) ( $config['orderby'] ?? 'menu_order' );
		$order      = 'DESC' === strtoupper( (string) ( $config['order'] ?? 'ASC' ) ) ? 'DESC' : 'ASC';

		$settings  = Settings::get_all();
		$use_cache = ! empty( $settings['enable_cache'] ) && 'rand' !== $orderby && '' === $search;
		$cache_key = self::CACHE_PREFIX . md5( (string) wp_json_encode( array( $config, $page, $group_id, $min_star ) ) );

		if ( $use_cache ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) && isset( $cached['post_ids'] ) ) {
				$posts = array();
				foreach ( $cached['post_ids'] as $pid ) {
					$p = get_post( (int) $pid );
					if ( $p instanceof WP_Post && 'publish' === $p->post_status ) {
						$posts[] = $p;
					}
				}
				return array(
					'posts'        => $posts,
					'found_posts'  => (int) $cached['found_posts'],
					'max_pages'    => (int) $cached['max_pages'],
					'current_page' => $page,
				);
			}
		}

		$args = array(
			'post_type'      => PostTypes::CPT_TESTIMONIAL,
			'post_status'    => 'publish',
			'posts_per_page' => $per_page,
			'paged'          => $page,
		);

		// Origen de testimonios.
		$source = (string) ( $config['query_source'] ?? 'latest' );
		if ( 'specific' === $source && ! empty( $config['specific_ids'] ) ) {
			$ids = array_values( array_filter( array_map( 'absint', explode( ',', (string) $config['specific_ids'] ) ) ) );
			if ( ! empty( $ids ) ) {
				$args['post__in'] = $ids;
			}
		}

		if ( ! empty( $config['exclude_ids'] ) ) {
			$ex = array_values( array_filter( array_map( 'absint', explode( ',', (string) $config['exclude_ids'] ) ) ) );
			if ( ! empty( $ex ) ) {
				$args['post__not_in'] = $ex;
			}
		}

		// Taxonomía.
		$tax_terms = array();
		if ( $group_id > 0 ) {
			$tax_terms = array( $group_id );
		} elseif ( 'group' === $source && ! empty( $config['group_ids'] ) && is_array( $config['group_ids'] ) ) {
			$tax_terms = array_values( array_filter( array_map( 'absint', $config['group_ids'] ) ) );
		}

		if ( ! empty( $tax_terms ) ) {
			$args['tax_query'] = array(
				array(
					'taxonomy' => PostTypes::TAX_GROUP,
					'field'    => 'term_id',
					'terms'    => $tax_terms,
				),
			);
		}

		// Filtro por calificación.
		if ( $min_star > 0 ) {
			$args['meta_query'] = array(
				array(
					'key'     => '_twp_rating',
					'value'   => $min_star,
					'compare' => '>=',
					'type'    => 'DECIMAL(3,1)',
				),
			);
		}

		// Búsqueda en vivo: busca en título, contenido, nombre del revisor, cargo, organización y ubicación.
		if ( '' !== $search ) {
			global $wpdb;
			$like = '%' . $wpdb->esc_like( $search ) . '%';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$matched_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT p.ID
					 FROM {$wpdb->posts} p
					 LEFT JOIN {$wpdb->postmeta} pm
					   ON p.ID = pm.post_id
					   AND pm.meta_key IN ('_twp_author_name', '_twp_author_role', '_twp_author_company', '_twp_location')
					 WHERE p.post_type = %s
					   AND p.post_status = 'publish'
					   AND (
						   p.post_title LIKE %s
						   OR p.post_content LIKE %s
						   OR pm.meta_value LIKE %s
					   )",
					PostTypes::CPT_TESTIMONIAL,
					$like,
					$like,
					$like
				)
			);

			$matched_ids = array_values( array_filter( array_map( 'absint', is_array( $matched_ids ) ? $matched_ids : array() ) ) );

			if ( ! empty( $args['post__in'] ) && is_array( $args['post__in'] ) ) {
				$matched_ids = array_values( array_intersect( $args['post__in'], $matched_ids ) );
			}

			$args['post__in'] = ! empty( $matched_ids ) ? $matched_ids : array( 0 );
		}

		// Ordenamiento.
		if ( 'rating' === $orderby ) {
			$args['meta_key'] = '_twp_rating';
			$args['orderby']  = 'meta_value_num';
			$args['order']    = $order;
		} elseif ( 'rand' === $orderby ) {
			$args['orderby'] = 'rand';
		} elseif ( 'date' === $orderby ) {
			$args['orderby'] = 'date';
			$args['order']   = $order;
		} else {
			$args['orderby'] = array(
				'menu_order' => $order,
				'date'       => 'DESC',
			);
		}

		$query = new WP_Query( $args );
		$posts = array_values( array_filter( $query->posts, static fn( $p ): bool => $p instanceof WP_Post ) );

		$result = array(
			'posts'        => $posts,
			'found_posts'  => (int) $query->found_posts,
			'max_pages'    => (int) $query->max_num_pages,
			'current_page' => $page,
		);

		if ( $use_cache ) {
			$ttl = max( 60, absint( $settings['cache_ttl_seconds'] ?? 3600 ) );
			set_transient(
				$cache_key,
				array(
					'post_ids'    => array_map( static fn( WP_Post $p ): int => $p->ID, $posts ),
					'found_posts' => $result['found_posts'],
					'max_pages'   => $result['max_pages'],
				),
				$ttl
			);
		}

		return $result;
	}

	/**
	 * Calcula promedio de estrellas y total de reseñas publicadas (opcionalmente por grupo).
	 *
	 * @param array<int, int> $group_ids IDs de grupo opcionales.
	 * @return array{count: int, average: float}
	 */
	public static function get_aggregate_stats( array $group_ids = array() ): array {
		$group_ids = array_values( array_filter( array_map( 'absint', $group_ids ) ) );
		$cache_key = self::CACHE_PREFIX . 'agg_' . md5( (string) wp_json_encode( $group_ids ) );
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) && isset( $cached['count'], $cached['average'] ) ) {
			return array(
				'count'   => (int) $cached['count'],
				'average' => (float) $cached['average'],
			);
		}

		global $wpdb;

		if ( empty( $group_ids ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT COUNT(p.ID) AS total_count, AVG(CAST(pm.meta_value AS DECIMAL(3,2))) AS avg_rating
					 FROM {$wpdb->posts} p
					 INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_twp_rating'
					 WHERE p.post_type = %s AND p.post_status = 'publish' AND CAST(pm.meta_value AS DECIMAL(3,2)) > 0",
					PostTypes::CPT_TESTIMONIAL
				)
			);
		} else {
			$placeholders = implode( ',', array_fill( 0, count( $group_ids ), '%d' ) );
			$params       = array_merge( array( PostTypes::CPT_TESTIMONIAL, PostTypes::TAX_GROUP ), $group_ids );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT COUNT(DISTINCT p.ID) AS total_count, AVG(CAST(pm.meta_value AS DECIMAL(3,2))) AS avg_rating
					 FROM {$wpdb->posts} p
					 INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_twp_rating'
					 INNER JOIN {$wpdb->term_relationships} tr ON p.ID = tr.object_id
					 INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
					 WHERE p.post_type = %s AND p.post_status = 'publish' AND tt.taxonomy = %s AND tt.term_id IN ($placeholders)
					 AND CAST(pm.meta_value AS DECIMAL(3,2)) > 0",
					...$params
				)
			);
		}

		$stats = array(
			'count'   => isset( $row->total_count ) ? (int) $row->total_count : 0,
			'average' => isset( $row->avg_rating ) ? round( (float) $row->avg_rating, 2 ) : 0.0,
		);

		set_transient( $cache_key, $stats, 1800 );

		return $stats;
	}

	/**
	 * Devuelve el conteo de testimonios por calificación (5, 4, 3, 2, 1 estrellas).
	 *
	 * @return array<int, int>
	 */
	public static function get_rating_counts(): array {
		$cache_key = self::CACHE_PREFIX . 'star_counts';
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT FLOOR(CAST(pm.meta_value AS DECIMAL(3,1))) AS star_bucket, COUNT(p.ID) AS total
				 FROM {$wpdb->posts} p
				 INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_twp_rating'
				 WHERE p.post_type = %s AND p.post_status = 'publish'
				 GROUP BY star_bucket",
				PostTypes::CPT_TESTIMONIAL
			)
		);

		$counts = array( 5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0 );
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$bucket = (int) $r->star_bucket;
				if ( isset( $counts[ $bucket ] ) ) {
					$counts[ $bucket ] = (int) $r->total;
				}
			}
		}

		set_transient( $cache_key, $counts, 1800 );
		return $counts;
	}
}
