<?php
/**
 * Controladores AJAX públicos para filtros por grupo/estrellas,
 * búsqueda en vivo y paginación AJAX (Números, Cargar más, Infinite Scroll).
 *
 * @package TestimoniosWP\Frontend
 */

declare(strict_types=1);

namespace TestimoniosWP\Frontend;

use TestimoniosWP\Admin\ViewsBuilder;
use TestimoniosWP\Core\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Endpoints AJAX del frontend.
 */
final class AjaxHandlers {

	/**
	 * Registra los hooks AJAX para usuarios autenticados y visitantes.
	 */
	public function register(): void {
		add_action( 'wp_ajax_twp_filter_view', array( $this, 'handle_filter_view' ) );
		add_action( 'wp_ajax_nopriv_twp_filter_view', array( $this, 'handle_filter_view' ) );
	}

	/**
	 * Devuelve HTML renderizado de tarjetas y paginación para los filtros solicitados.
	 */
	public function handle_filter_view(): void {
		Security::verify_ajax_request( 'twp_frontend_ajax', 'nonce', null );

		// Rate limit generoso para prevenir abuso automatizado de búsqueda AJAX.
		if ( ! Security::check_rate_limit( 'ajax_filter', 120, 60 ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Demasiadas solicitudes. Intenta de nuevo en unos segundos.', 'testimonios-wp' ) ),
				429
			);
		}

		$view_id = isset( $_POST['view_id'] ) ? absint( $_POST['view_id'] ) : 0;
		$page    = isset( $_POST['page'] ) ? max( 1, absint( $_POST['page'] ) ) : 1;
		$group   = isset( $_POST['group'] ) ? absint( $_POST['group'] ) : 0;
		$rating  = isset( $_POST['rating'] ) ? sanitize_text_field( wp_unslash( $_POST['rating'] ) ) : '';
		$search  = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$token   = isset( $_POST['config_token'] ) ? sanitize_text_field( wp_unslash( $_POST['config_token'] ) ) : '';

		if ( $view_id > 0 ) {
			$config = ViewsBuilder::get_config( $view_id );
		} elseif ( '' !== $token ) {
			$decoded = json_decode( (string) base64_decode( $token, true ), true );
			$config  = is_array( $decoded ) ? ViewsBuilder::sanitize_config( $decoded ) : ViewsBuilder::get_default_config();
		} else {
			$config = ViewsBuilder::get_default_config();
		}

		$query_result = QueryBuilder::query(
			$config,
			array(
				'page'   => $page,
				'group'  => $group,
				'rating' => $rating,
				'search' => $search,
			)
		);

		wp_send_json_success(
			array(
				'html'        => Renderer::render_cards_html( $query_result['posts'], $config ),
				'pagination'  => Renderer::render_pagination( $config, $page, $query_result['max_pages'] ),
				'found_posts' => $query_result['found_posts'],
				'max_pages'   => $query_result['max_pages'],
				'page'        => $page,
			)
		);
	}
}
