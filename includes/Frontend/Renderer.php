<?php
/**
 * Motor de Renderizado Frontend de TestimoniosWP.
 *
 * Soporta 13 layouts, 15 temas visuales, 15 estilos de estrellas,
 * múltiples instancias independientes en la misma página sin colisión,
 * Video Facade, filtros/búsqueda/paginación AJAX, Leer más (inline/popup),
 * Review Badge / Trust Widget y Schema JSON-LD.
 *
 * Privacidad estricta: NUNCA expone _twp_author_email ni _twp_phone.
 *
 * @package TestimoniosWP\Frontend
 */

declare(strict_types=1);

namespace TestimoniosWP\Frontend;

use TestimoniosWP\Admin\Metaboxes;
use TestimoniosWP\Admin\PostTypes;
use TestimoniosWP\Admin\Settings;
use TestimoniosWP\Admin\ViewsBuilder;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renderizador principal de vistas y widgets de confianza.
 */
final class Renderer {

	/**
	 * Contador secuencial para garantizar IDs únicos por instancia en la misma página.
	 *
	 * @var int
	 */
	private static int $instance_seq = 0;

	/**
	 * Renderiza una vista guardada por ID o una configuración directa (usada por Gutenberg/IA).
	 *
	 * @param int                       $view_id         ID del CPT twp_view (0 si es ad-hoc).
	 * @param array<string, mixed>|null $override_config Configuración opcional para sobreescribir.
	 * @return string HTML completo de la vista.
	 */
	public static function render_view( int $view_id = 0, ?array $override_config = null ): string {
		$config = $view_id > 0 ? ViewsBuilder::get_config( $view_id ) : ViewsBuilder::get_default_config();
		if ( is_array( $override_config ) && ! empty( $override_config ) ) {
			$config = ViewsBuilder::sanitize_config( array_merge( $config, $override_config ) );
		}

		Assets::enqueue( (string) ( $config['google_font'] ?? '' ) );

		++self::$instance_seq;
		$instance_id = 'twp-inst-' . $view_id . '-' . self::$instance_seq;

		$result    = QueryBuilder::query( $config, array( 'page' => 1 ) );
		$posts     = $result['posts'];
		$layout    = (string) $config['layout'];
		$theme     = (string) $config['theme'];
		$is_slider = in_array( $layout, array( 'carousel', 'slider', 'thumbnail_slider', 'stacked' ), true );

		$group_ids = 'group' === (string) $config['query_source'] ? (array) $config['group_ids'] : array();
		$aggregate = QueryBuilder::get_aggregate_stats( $group_ids );

		$css_vars = self::build_inline_css_vars( $config );

		$classes = array(
			'twp-root',
			'twp-layout-' . $layout,
			'twp-theme-' . $theme,
			'twp-shadow-' . (string) $config['shadow_style'],
			'twp-align-' . (string) $config['alignment'],
		);

		if ( ! empty( $config['equal_height'] ) ) {
			$classes[] = 'twp-equal-height';
		}
		if ( ! empty( $config['avatar_zoom'] ) ) {
			$classes[] = 'twp-avatar-zoom';
		}
		if ( ! empty( $config['avatar_shadow'] ) ) {
			$classes[] = 'twp-avatar-shadow';
		}

		$client_config = array(
			'viewId'         => $view_id,
			'instanceId'     => $instance_id,
			'layout'         => $layout,
			'sliderEffect'   => (string) $config['slider_effect'],
			'autoplay'       => ! empty( $config['autoplay'] ),
			'autoplaySpeed'  => (int) $config['autoplay_speed'],
			'loop'           => ! empty( $config['loop'] ),
			'colsDesktop'    => (int) $config['cols_desktop'],
			'colsTablet'     => (int) $config['cols_tablet'],
			'colsMobile'     => (int) $config['cols_mobile'],
			'paginationType' => (string) $config['pagination_type'],
			'currentPage'    => 1,
			'maxPages'       => $result['max_pages'],
			'configToken'    => $view_id > 0 ? '' : base64_encode( (string) wp_json_encode( $config ) ),
		);

		ob_start();
		?>
		<section
			id="<?php echo esc_attr( $instance_id ); ?>"
			class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>"
			style="<?php echo esc_attr( $css_vars ); ?>"
			data-twp-instance="<?php echo esc_attr( $instance_id ); ?>"
			data-twp-config="<?php echo esc_attr( (string) wp_json_encode( $client_config ) ); ?>"
			aria-label="<?php esc_attr_e( 'Testimonios de clientes', 'testimonios-wp' ); ?>">

			<?php echo self::render_toolbar( $config ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

			<div class="twp-stage<?php echo $is_slider ? ' twp-slider-stage twp-effect-' . esc_attr( (string) $config['slider_effect'] ) : ''; ?>" data-twp-stage>
				<div class="twp-items" data-twp-items>
					<?php echo self::render_cards_html( $posts, $config ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>

				<?php if ( 'marquee' === $layout && count( $posts ) > 1 ) : ?>
					<div class="twp-items twp-marquee-clone" aria-hidden="true">
						<?php echo self::render_cards_html( $posts, $config ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
				<?php endif; ?>

				<?php if ( $is_slider && count( $posts ) > 1 ) : ?>
					<?php if ( ! empty( $config['show_arrows'] ) ) : ?>
						<button type="button" class="twp-nav twp-nav--prev" data-twp-prev aria-label="<?php esc_attr_e( 'Anterior', 'testimonios-wp' ); ?>">&#8249;</button>
						<button type="button" class="twp-nav twp-nav--next" data-twp-next aria-label="<?php esc_attr_e( 'Siguiente', 'testimonios-wp' ); ?>">&#8250;</button>
					<?php endif; ?>

					<?php if ( 'thumbnail_slider' === $layout ) : ?>
						<?php $global_def_avatar = (string) ( Settings::get_all()['default_avatar_url'] ?? '' ); ?>
						<div class="twp-thumbs" data-twp-thumbs role="tablist">
							<?php foreach ( $posts as $idx => $t_post ) : ?>
								<?php
								$t_name  = (string) get_post_meta( $t_post->ID, '_twp_author_name', true );
								$t_thumb = get_the_post_thumbnail_url( $t_post->ID, 'thumbnail' );
								$t_img   = ( is_string( $t_thumb ) && '' !== $t_thumb ) ? $t_thumb : $global_def_avatar;
								$t_init  = '' !== $t_name ? mb_strtoupper( mb_substr( $t_name, 0, 1 ) ) : 'T';
								?>
								<button type="button" class="twp-thumb<?php echo 0 === $idx ? ' is-active' : ''; ?>" data-twp-slide-to="<?php echo esc_attr( (string) $idx ); ?>" aria-label="<?php echo esc_attr( $t_name ); ?>">
									<?php if ( '' !== $t_img ) : ?>
										<img src="<?php echo esc_url( $t_img ); ?>" alt="<?php echo esc_attr( $t_name ); ?>" loading="lazy" />
									<?php else : ?>
										<span><?php echo esc_html( $t_init ); ?></span>
									<?php endif; ?>
								</button>
							<?php endforeach; ?>
						</div>
					<?php elseif ( ! empty( $config['show_dots'] ) ) : ?>
						<div class="twp-dots" data-twp-dots role="tablist"></div>
					<?php endif; ?>
				<?php endif; ?>
			</div>

			<?php echo self::render_pagination( $config, 1, $result['max_pages'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

			<?php echo SchemaJSONLD::render( $posts, $config, $aggregate, $instance_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Renderiza la lista de tarjetas de testimonios (reutilizado por carga inicial y AJAX).
	 *
	 * @param list<WP_Post>        $posts  Testimonios a renderizar.
	 * @param array<string, mixed> $config Configuración de vista.
	 * @return string
	 */
	public static function render_cards_html( array $posts, array $config ): string {
		if ( empty( $posts ) ) {
			return '<div class="twp-empty">' . esc_html__( 'Aún no hay testimonios publicados para mostrar.', 'testimonios-wp' ) . '</div>';
		}

		$global_settings = Settings::get_all();
		$verified_label  = (string) ( $global_settings['verified_label'] ?? __( 'Cliente Verificado', 'testimonios-wp' ) );
		$countries       = Metaboxes::get_countries();

		$html = '';
		foreach ( $posts as $index => $post ) {
			$html .= self::render_single_card( $post, $config, $verified_label, $countries, $index );
		}

		return $html;
	}

	/**
	 * Renderiza una tarjeta individual de testimonio.
	 *
	 * @param WP_Post               $post           Objeto testimonio.
	 * @param array<string, mixed>  $config         Configuración de vista.
	 * @param string                $verified_label Texto de verificación.
	 * @param array<string, string> $countries      Mapa de países con bandera.
	 * @param int                   $index          Índice en la lista.
	 * @return string
	 */
	private static function render_single_card( WP_Post $post, array $config, string $verified_label, array $countries, int $index ): string {
		$author_name    = (string) get_post_meta( $post->ID, '_twp_author_name', true );
		$author_role    = (string) get_post_meta( $post->ID, '_twp_author_role', true );
		$author_company = (string) get_post_meta( $post->ID, '_twp_author_company', true );
		$company_url    = (string) get_post_meta( $post->ID, '_twp_company_url', true );
		$rating         = (float) get_post_meta( $post->ID, '_twp_rating', true );
		$location       = (string) get_post_meta( $post->ID, '_twp_location', true );
		$country_code   = (string) get_post_meta( $post->ID, '_twp_country_code', true );
		$custom_date    = (string) get_post_meta( $post->ID, '_twp_testimonial_date', true );
		$verified       = (bool) get_post_meta( $post->ID, '_twp_verified', true );
		$item_shape     = (string) get_post_meta( $post->ID, '_twp_avatar_shape', true );
		$video_url      = (string) get_post_meta( $post->ID, '_twp_video_url', true );
		$video_source   = (string) get_post_meta( $post->ID, '_twp_video_source', true );
		$video_poster   = (string) get_post_meta( $post->ID, '_twp_video_poster', true );
		$socials        = get_post_meta( $post->ID, '_twp_social_profiles', true );
		$custom_fields  = get_post_meta( $post->ID, '_twp_custom_fields', true );

		$avatar_shape = ( '' !== $item_shape && 'inherit' !== $item_shape ) ? $item_shape : (string) $config['avatar_shape'];
		$display_date = '' !== $custom_date ? date_i18n( get_option( 'date_format' ), strtotime( $custom_date ) ) : get_the_date( '', $post );
		$full_content = trim( wp_kses_post( wpautop( $post->post_content ) ) );
		$plain_text   = trim( wp_strip_all_tags( $post->post_content ) );
		$excerpt_lim  = (int) ( $config['excerpt_words'] ?? 0 );
		$needs_more   = $excerpt_lim > 0 && str_word_count( $plain_text ) > $excerpt_lim;
		$short_text   = $needs_more ? wp_trim_words( $plain_text, $excerpt_lim, '…' ) : '';
		$read_mode    = (string) ( $config['read_more_mode'] ?? 'expand' );
		$read_label   = (string) ( $config['read_more_label'] ?? __( 'Leer más', 'testimonios-wp' ) );

		$country_label  = ( '' !== $country_code && isset( $countries[ $country_code ] ) ) ? $countries[ $country_code ] : '';
		$loc_parts      = array_filter( array( $location, $country_label ) );
		$location_text  = implode( ', ', $loc_parts );
		$thumb_id       = get_post_thumbnail_id( $post->ID );
		$default_avatar = (string) ( $global_settings['default_avatar_url'] ?? '' );
		$avatar_url     = $thumb_id ? (string) wp_get_attachment_image_url( $thumb_id, 'medium' ) : $default_avatar;

		// Grupos para Isotope client-side.
		$terms      = get_the_terms( $post->ID, PostTypes::TAX_GROUP );
		$term_slugs = is_array( $terms ) ? implode( ' ', array_map( static fn( $t ): string => (string) $t->term_id, $terms ) ) : '';

		$card_classes = array( 'twp-card' );
		if ( 0 === $index && in_array( (string) $config['layout'], array( 'bento', 'spotlight' ), true ) ) {
			$card_classes[] = 'twp-card--featured';
		}

		ob_start();
		?>
		<article class="<?php echo esc_attr( implode( ' ', $card_classes ) ); ?>"
			data-twp-card
			data-groups="<?php echo esc_attr( $term_slugs ); ?>"
			data-rating="<?php echo esc_attr( (string) floor( $rating ) ); ?>">

			<?php if ( ! empty( $config['show_quotes'] ) ) : ?>
				<div class="twp-card__quote" aria-hidden="true"><?php echo Icons::quote_icon(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			<?php endif; ?>

			<?php if ( ! empty( $config['show_video'] ) && '' !== $video_url ) : ?>
				<div class="twp-card__video">
					<?php
					echo VideoFacade::render(
						$video_url,
						$video_source,
						$video_poster,
						(string) $config['video_open_mode'],
						$author_name
					); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					?>
				</div>
			<?php endif; ?>

			<div class="twp-card__body">
				<?php if ( ! empty( $config['show_title'] ) && '' !== trim( $post->post_title ) ) : ?>
					<h3 class="twp-card__title"><?php echo esc_html( $post->post_title ); ?></h3>
				<?php endif; ?>

				<?php if ( ! empty( $config['show_content'] ) && '' !== $full_content ) : ?>
					<div class="twp-card__content" data-twp-content-wrap>
						<?php if ( $needs_more ) : ?>
							<div class="twp-card__excerpt" data-twp-excerpt><p><?php echo esc_html( $short_text ); ?></p></div>
							<div class="twp-card__full" data-twp-full hidden><?php echo $full_content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
							<button type="button"
								class="twp-read-more"
								data-twp-read-more="<?php echo esc_attr( $read_mode ); ?>"
								data-author="<?php echo esc_attr( $author_name ); ?>"
								data-role="<?php echo esc_attr( $author_role ); ?>"
								data-company="<?php echo esc_attr( $author_company ); ?>"
								data-location="<?php echo esc_attr( $location_text ); ?>"
								data-avatar="<?php echo esc_url( $avatar_url ); ?>"
								data-avatar-shape="<?php echo esc_attr( $avatar_shape ); ?>"
								data-title="<?php echo esc_attr( $post->post_title ); ?>">
								<?php echo esc_html( $read_label ); ?>
							</button>
						<?php else : ?>
							<div class="twp-card__full"><?php echo $full_content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $config['show_custom_fields'] ) && is_array( $custom_fields ) && ! empty( $custom_fields ) ) : ?>
					<dl class="twp-card__custom-fields">
						<?php foreach ( $custom_fields as $cf ) : ?>
							<?php
							$cf_label = (string) ( $cf['label'] ?? '' );
							$cf_value = (string) ( $cf['value'] ?? '' );
							if ( '' === $cf_label && '' === $cf_value ) {
								continue;
							}
							?>
							<div class="twp-cf-item">
								<?php if ( '' !== $cf_label ) : ?>
									<dt><?php echo esc_html( $cf_label ); ?>:</dt>
								<?php endif; ?>
								<dd><?php echo esc_html( $cf_value ); ?></dd>
							</div>
						<?php endforeach; ?>
					</dl>
				<?php endif; ?>
			</div>

			<footer class="twp-card__footer">
				<?php if ( ! empty( $config['show_avatar'] ) ) : ?>
					<div class="twp-avatar twp-avatar--<?php echo esc_attr( $avatar_shape ); ?>">
						<?php
						$thumb_id       = get_post_thumbnail_id( $post->ID );
						$default_avatar = (string) ( Settings::get_all()['default_avatar_url'] ?? '' );
						if ( $thumb_id ) {
							echo wp_get_attachment_image(
								$thumb_id,
								'medium',
								false,
								array(
									'loading'  => 'lazy',
									'decoding' => 'async',
									'alt'      => esc_attr( $author_name ),
								)
							);
						} elseif ( '' !== $default_avatar ) {
							printf(
								'<img src="%s" alt="%s" loading="lazy" decoding="async" />',
								esc_url( $default_avatar ),
								esc_attr( $author_name )
							);
						} else {
							$initial = '' !== $author_name ? mb_strtoupper( mb_substr( $author_name, 0, 1 ) ) : '★';
							echo '<span class="twp-avatar__initial" aria-hidden="true">' . esc_html( $initial ) . '</span>';
						}
						?>
					</div>
				<?php endif; ?>

				<div class="twp-author">
					<?php if ( ! empty( $config['show_author_name'] ) && '' !== $author_name ) : ?>
						<div class="twp-author__name-row">
							<strong class="twp-author__name"><?php echo esc_html( $author_name ); ?></strong>
							<?php if ( ! empty( $config['show_verified'] ) && $verified ) : ?>
								<span class="twp-verified" title="<?php echo esc_attr( $verified_label ); ?>">
									<?php echo Icons::verified_icon(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									<span><?php echo esc_html( $verified_label ); ?></span>
								</span>
							<?php endif; ?>
						</div>
					<?php endif; ?>

					<?php if ( ! empty( $config['show_role_company'] ) && ( '' !== $author_role || '' !== $author_company ) ) : ?>
						<div class="twp-author__meta">
							<?php if ( '' !== $author_role ) : ?>
								<span><?php echo esc_html( $author_role ); ?></span>
							<?php endif; ?>
							<?php if ( '' !== $author_role && '' !== $author_company ) : ?>
								<span aria-hidden="true"> · </span>
							<?php endif; ?>
							<?php if ( '' !== $author_company ) : ?>
								<?php if ( '' !== $company_url ) : ?>
									<a href="<?php echo esc_url( $company_url ); ?>" target="_blank" rel="noopener noreferrer nofollow"><?php echo esc_html( $author_company ); ?></a>
								<?php else : ?>
									<span><?php echo esc_html( $author_company ); ?></span>
								<?php endif; ?>
							<?php endif; ?>
						</div>
					<?php endif; ?>

					<div class="twp-author__sub">
						<?php if ( ! empty( $config['show_location'] ) && ! empty( $loc_parts ) ) : ?>
							<span class="twp-author__location"><?php echo esc_html( implode( ', ', $loc_parts ) ); ?></span>
						<?php endif; ?>
					</div>

					<?php if ( ! empty( $config['show_socials'] ) && is_array( $socials ) && ! empty( $socials ) ) : ?>
						<div class="twp-socials">
							<?php foreach ( $socials as $soc ) : ?>
								<?php
								$net = sanitize_key( (string) ( $soc['network'] ?? '' ) );
								$url = esc_url( (string) ( $soc['url'] ?? '' ) );
								if ( '' === $net || '' === $url ) {
									continue;
								}
								?>
								<a href="<?php echo esc_url( $url ); ?>" class="twp-social-link" target="_blank" rel="noopener noreferrer nofollow" aria-label="<?php echo esc_attr( ucfirst( $net ) ); ?>">
									<?php echo Icons::social_icon( $net ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								</a>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
			</footer>
		</article>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Renderiza la barra de filtros AJAX (Grupos, Estrellas) y búsqueda en vivo.
	 *
	 * @param array<string, mixed> $config Configuración de la vista.
	 * @return string
	 */
	private static function render_toolbar( array $config ): string {
		$is_isotope   = 'isotope' === (string) $config['layout'];
		$show_groups  = ! empty( $config['show_group_filter'] ) || $is_isotope;
		$show_ratings = ! empty( $config['show_rating_filter'] );
		$show_search  = ! empty( $config['show_search'] );

		if ( ! $show_groups && ! $show_ratings && ! $show_search ) {
			return '';
		}

		ob_start();
		?>
		<div class="twp-toolbar" data-twp-toolbar>
			<?php if ( $show_groups ) : ?>
				<?php
				$terms = get_terms(
					array(
						'taxonomy'   => PostTypes::TAX_GROUP,
						'hide_empty' => true,
					)
				);
				if ( is_array( $terms ) && ! empty( $terms ) ) :
					?>
					<div class="twp-filter-pills" role="group" aria-label="<?php esc_attr_e( 'Filtrar por grupo', 'testimonios-wp' ); ?>">
						<button type="button" class="twp-pill-btn is-active" data-twp-filter-group="0">
							<?php esc_html_e( 'Todos', 'testimonios-wp' ); ?>
						</button>
						<?php foreach ( $terms as $term ) : ?>
							<button type="button" class="twp-pill-btn" data-twp-filter-group="<?php echo esc_attr( (string) $term->term_id ); ?>">
								<?php echo esc_html( $term->name ); ?>
								<span class="twp-pill-count"><?php echo esc_html( (string) $term->count ); ?></span>
							</button>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( $show_ratings ) : ?>
				<?php $star_counts = QueryBuilder::get_rating_counts(); ?>
				<div class="twp-filter-pills" role="group" aria-label="<?php esc_attr_e( 'Filtrar por calificación', 'testimonios-wp' ); ?>">
					<button type="button" class="twp-pill-btn is-active" data-twp-filter-rating="">
						<?php esc_html_e( 'Todas ★', 'testimonios-wp' ); ?>
					</button>
					<?php for ( $s = 5; $s >= 1; $s-- ) : ?>
						<?php if ( ( $star_counts[ $s ] ?? 0 ) > 0 ) : ?>
							<button type="button" class="twp-pill-btn" data-twp-filter-rating="<?php echo esc_attr( (string) $s ); ?>">
								<?php echo esc_html( $s . ' ★' ); ?>
								<span class="twp-pill-count"><?php echo esc_html( (string) $star_counts[ $s ] ); ?></span>
							</button>
						<?php endif; ?>
					<?php endfor; ?>
				</div>
			<?php endif; ?>

			<?php if ( $show_search ) : ?>
				<div class="twp-search-box">
					<input type="search" class="twp-search-input" data-twp-search placeholder="<?php esc_attr_e( 'Buscar testimonios...', 'testimonios-wp' ); ?>" aria-label="<?php esc_attr_e( 'Buscar testimonios', 'testimonios-wp' ); ?>" />
				</div>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Renderiza los controles de paginación AJAX (numbers, load_more, infinite).
	 *
	 * @param array<string, mixed> $config       Configuración de vista.
	 * @param int                  $current_page Página actual.
	 * @param int                  $max_pages    Total de páginas.
	 * @return string
	 */
	public static function render_pagination( array $config, int $current_page, int $max_pages ): string {
		$type = (string) ( $config['pagination_type'] ?? 'none' );
		if ( 'none' === $type || $max_pages <= 1 ) {
			return '';
		}

		ob_start();
		?>
		<div class="twp-pagination twp-pagination--<?php echo esc_attr( $type ); ?>" data-twp-pagination data-max-pages="<?php echo esc_attr( (string) $max_pages ); ?>">
			<?php if ( 'numbers' === $type ) : ?>
				<?php for ( $p = 1; $p <= $max_pages; $p++ ) : ?>
					<button type="button" class="twp-page-btn<?php echo $p === $current_page ? ' is-active' : ''; ?>" data-twp-page="<?php echo esc_attr( (string) $p ); ?>">
						<?php echo esc_html( (string) $p ); ?>
					</button>
				<?php endfor; ?>
			<?php elseif ( 'load_more' === $type && $current_page < $max_pages ) : ?>
				<button type="button" class="twp-load-more-btn" data-twp-load-more data-next-page="<?php echo esc_attr( (string) ( $current_page + 1 ) ); ?>">
					<?php esc_html_e( 'Cargar más testimonios', 'testimonios-wp' ); ?>
				</button>
			<?php elseif ( 'infinite' === $type && $current_page < $max_pages ) : ?>
				<div class="twp-infinite-sentinel" data-twp-infinite-sentinel data-next-page="<?php echo esc_attr( (string) ( $current_page + 1 ) ); ?>">
					<span class="twp-spinner" aria-hidden="true"></span>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Renderiza el Review Badge / Trust Widget (embebible o flotante).
	 *
	 * @param array<string, mixed> $atts Atributos del badge.
	 * @return string
	 */
	public static function render_trust_badge( array $atts = array() ): string {
		Assets::enqueue();

		$group_ids = array();
		if ( ! empty( $atts['group'] ) ) {
			$group_ids = array_values( array_filter( array_map( 'absint', explode( ',', (string) $atts['group'] ) ) ) );
		}

		$stats    = QueryBuilder::get_aggregate_stats( $group_ids );
		$style    = 'floating' === (string) ( $atts['style'] ?? 'inline' ) ? 'floating' : 'inline';
		$position = 'bottom-left' === (string) ( $atts['position'] ?? 'bottom-right' ) ? 'bottom-left' : 'bottom-right';
		$title    = sanitize_text_field( (string) ( $atts['title'] ?? __( 'Excelente calificación', 'testimonios-wp' ) ) );

		if ( $stats['count'] <= 0 ) {
			return '';
		}

		ob_start();
		?>
		<aside class="twp-trust-badge twp-trust-badge--<?php echo esc_attr( $style ); ?> twp-pos-<?php echo esc_attr( $position ); ?>" data-twp-trust-badge aria-label="<?php echo esc_attr( $title ); ?>">
			<?php if ( 'floating' === $style ) : ?>
				<button type="button" class="twp-trust-badge__close" data-twp-badge-close aria-label="<?php esc_attr_e( 'Cerrar', 'testimonios-wp' ); ?>">&times;</button>
			<?php endif; ?>
			<div class="twp-trust-badge__score"><?php echo esc_html( number_format( $stats['average'], 1 ) ); ?></div>
			<div class="twp-trust-badge__info">
				<strong class="twp-trust-badge__title"><?php echo esc_html( $title ); ?></strong>
				<?php echo Icons::render_stars( $stats['average'], 'classic' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span class="twp-trust-badge__count">
					<?php
					printf(
						/* translators: %d: Total verified reviews. */
						esc_html( _n( 'Basado en %d reseña', 'Basado en %d reseñas', $stats['count'], 'testimonios-wp' ) ),
						$stats['count']
					);
					?>
				</span>
			</div>
		</aside>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Construye las variables CSS aisladas a nivel de instancia.
	 *
	 * @param array<string, mixed> $config Configuración de la vista.
	 * @return string
	 */
	private static function build_inline_css_vars( array $config ): string {
		$vars = array(
			'--twp-primary'      => (string) $config['primary_color'],
			'--twp-secondary'    => (string) $config['secondary_color'],
			'--twp-card-bg'      => (string) $config['card_bg'],
			'--twp-title-color'  => (string) ( $config['title_color'] ?? '#0f172a' ),
			'--twp-title-size'   => (int) ( $config['title_size'] ?? 18 ) . 'px',
			'--twp-title-weight' => (string) ( $config['title_weight'] ?? '700' ),
			'--twp-text'               => (string) $config['text_color'],
			'--twp-text-size'          => (int) ( $config['text_size'] ?? 15 ) . 'px',
			'--twp-text-weight'        => (string) ( $config['text_weight'] ?? '400' ),
			'--twp-popup-title-color'  => (string) ( $config['popup_title_color'] ?? '#0f172a' ),
			'--twp-popup-title-size'   => (int) ( $config['popup_title_size'] ?? 22 ) . 'px',
			'--twp-popup-title-weight' => (string) ( $config['popup_title_weight'] ?? '700' ),
			'--twp-popup-text-color'   => (string) ( $config['popup_text_color'] ?? '#1e293b' ),
			'--twp-popup-text-size'    => (int) ( $config['popup_text_size'] ?? 16 ) . 'px',
			'--twp-popup-text-weight'  => (string) ( $config['popup_text_weight'] ?? '400' ),
			'--twp-btn-bg'       => (string) ( $config['btn_bg'] ?? $config['primary_color'] ),
			'--twp-btn-bg-hover' => (string) ( $config['btn_bg_hover'] ?? '#1d4ed8' ),
			'--twp-btn-text'     => (string) ( $config['btn_text_color'] ?? '#ffffff' ),
			'--twp-btn-text-hov' => (string) ( $config['btn_text_hover'] ?? '#ffffff' ),
			'--twp-btn-size'     => (int) ( $config['btn_font_size'] ?? 14 ) . 'px',
			'--twp-btn-weight'   => (string) ( $config['btn_font_weight'] ?? '600' ),
			'--twp-btn-radius'   => (int) ( $config['btn_radius'] ?? 10 ) . 'px',
			'--twp-avatar-size'  => (int) ( $config['avatar_size'] ?? 96 ) . 'px',
			'--twp-star-color'   => (string) $config['star_color'],
			'--twp-radius'       => (int) $config['border_radius'] . 'px',
			'--twp-gap'          => (int) $config['gap'] . 'px',
			'--twp-cols-desktop' => (string) (int) $config['cols_desktop'],
			'--twp-cols-tablet'  => (string) (int) $config['cols_tablet'],
			'--twp-cols-mobile'  => (string) (int) $config['cols_mobile'],
		);

		if ( ! empty( $config['google_font'] ) ) {
			$vars['--twp-font-family'] = "'" . (string) $config['google_font'] . "', system-ui, -apple-system, sans-serif";
		}

		$out = '';
		foreach ( $vars as $prop => $val ) {
			$out .= $prop . ':' . $val . ';';
		}

		return $out;
	}
}
