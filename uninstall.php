<?php
/**
 * Desinstalación limpia de TestimoniosWP.
 *
 * Solo elimina datos si el administrador activó explícitamente la opción
 * "Eliminar todos los datos al desinstalar" en los ajustes del plugin.
 *
 * @package TestimoniosWP
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Ejecuta la limpieza para el sitio actual.
 */
function testimonioswp_uninstall_site_data(): void {
	$settings = get_option( 'testwp_settings', array() );

	if ( ! is_array( $settings ) || empty( $settings['delete_data_on_uninstall'] ) ) {
		return;
	}

	global $wpdb;

	$post_types = array( 'twp_testimonial', 'twp_view', 'twp_form' );

	foreach ( $post_types as $post_type ) {
		$post_ids = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		foreach ( $post_ids as $post_id ) {
			wp_delete_post( (int) $post_id, true );
		}
	}

	$terms = get_terms(
		array(
			'taxonomy'   => 'twp_group',
			'hide_empty' => false,
			'fields'     => 'ids',
		)
	);

	if ( is_array( $terms ) ) {
		foreach ( $terms as $term_id ) {
			wp_delete_term( (int) $term_id, 'twp_group' );
		}
	}

	$options = array(
		'testwp_settings',
		'testwp_version',
		'testwp_db_version',
		'testwp_ai_settings',
	);

	foreach ( $options as $option ) {
		delete_option( $option );
	}

	// Eliminar transients propios con consulta preparada.
	$like_transient = $wpdb->esc_like( '_transient_testwp_' ) . '%';
	$like_timeout   = $wpdb->esc_like( '_transient_timeout_testwp_' ) . '%';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$like_transient,
			$like_timeout
		)
	);
}

if ( is_multisite() ) {
	$site_ids = get_sites( array( 'fields' => 'ids' ) );
	foreach ( $site_ids as $site_id ) {
		switch_to_blog( (int) $site_id );
		testimonioswp_uninstall_site_data();
		restore_current_blog();
	}
} else {
	testimonioswp_uninstall_site_data();
}
