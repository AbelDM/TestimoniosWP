<?php
/**
 * Generador de Rich Snippets JSON-LD (AggregateRating + Review).
 *
 * Incluye detección para evitar duplicar Schema cuando otro plugin SEO
 * ya lo emite, y evita inyecciones duplicadas en una misma página.
 *
 * @package TestimoniosWP\Frontend
 */

declare(strict_types=1);

namespace TestimoniosWP\Frontend;

use TestimoniosWP\Admin\Settings;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Emisor de JSON-LD estructurado para SEO.
 */
final class SchemaJSONLD {

	/**
	 * Controla que no se emita el mismo bloque JSON-LD dos veces por vista.
	 *
	 * @var array<string, bool>
	 */
	private static array $emitted = array();

	/**
	 * Detecta si un plugin SEO principal está activo y gestiona Schema.
	 *
	 * @return bool
	 */
	private static function has_conflicting_seo_schema(): bool {
		return defined( 'WPSEO_VERSION' )
			|| defined( 'RANK_MATH_VERSION' )
			|| defined( 'SEOPRESS_VERSION' )
			|| defined( 'AIOSEO_VERSION' );
	}

	/**
	 * Renderiza el bloque <script type="application/ld+json"> si corresponde.
	 *
	 * @param array<int, WP_Post> $posts      Testimonios mostrados.
	 * @param array<string, mixed> $config    Configuración de la vista.
	 * @param array{count: int, average: float} $aggregate Estadísticas globales de la consulta.
	 * @param string              $unique_key Clave única de vista.
	 * @return string
	 */
	public static function render( array $posts, array $config, array $aggregate, string $unique_key ): string {
		$global_settings = Settings::get_all();

		if ( empty( $global_settings['enable_schema_jsonld'] ) || empty( $config['enable_schema'] ) ) {
			return '';
		}

		if ( ! empty( $global_settings['avoid_duplicate_schema'] ) && self::has_conflicting_seo_schema() ) {
			return '';
		}

		if ( isset( self::$emitted[ $unique_key ] ) || $aggregate['count'] <= 0 || $aggregate['average'] <= 0 ) {
			return '';
		}

		self::$emitted[ $unique_key ] = true;

		$item_name = trim( (string) ( $config['schema_item_name'] ?? '' ) );
		if ( '' === $item_name ) {
			$item_name = get_bloginfo( 'name' );
		}

		$reviews = array();
		foreach ( array_slice( $posts, 0, 20 ) as $post ) {
			$rating = (float) get_post_meta( $post->ID, '_twp_rating', true );
			if ( $rating <= 0 ) {
				continue;
			}
			$author_name = (string) get_post_meta( $post->ID, '_twp_author_name', true );
			$custom_date = (string) get_post_meta( $post->ID, '_twp_testimonial_date', true );
			$body        = wp_strip_all_tags( strip_shortcodes( $post->post_content ) );

			$reviews[] = array(
				'@type'         => 'Review',
				'author'        => array(
					'@type' => 'Person',
					'name'  => '' !== $author_name ? $author_name : __( 'Cliente', 'testimonios-wp' ),
				),
				'datePublished' => '' !== $custom_date ? $custom_date : get_the_date( 'Y-m-d', $post ),
				'name'          => $post->post_title,
				'reviewBody'    => mb_substr( trim( $body ), 0, 500 ),
				'reviewRating'  => array(
					'@type'       => 'Rating',
					'ratingValue' => number_format( $rating, 1, '.', '' ),
					'bestRating'  => '5',
					'worstRating' => '1',
				),
			);
		}

		$schema = array(
			'@context'        => 'https://schema.org',
			'@type'           => 'Product',
			'name'            => $item_name,
			'aggregateRating' => array(
				'@type'       => 'AggregateRating',
				'ratingValue' => number_format( $aggregate['average'], 2, '.', '' ),
				'reviewCount' => $aggregate['count'],
				'bestRating'  => '5',
				'worstRating' => '1',
			),
		);

		if ( ! empty( $reviews ) ) {
			$schema['review'] = $reviews;
		}

		$json = wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $json ) ) {
			return '';
		}

		return '<script type="application/ld+json">' . $json . '</script>';
	}
}
