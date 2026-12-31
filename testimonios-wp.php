<?php
/**
 * Plugin Name:       TestimoniosWP
 * Plugin URI:        https://github.com/AbelDM/TestimoniosWP
 * Description:       Sistema profesional de testimonios, reseñas, video-testimonios WebRTC, layouts avanzados sin jQuery, Schema JSON-LD, formularios ilimitados con QR/Webhooks e Inteligencia Artificial.
 * Version:           1.0.2
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Abel Daza
 * Author URI:        https://wa.me/51994447715
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       testimonios-wp
 * Domain Path:       /languages
 *
 * @package TestimoniosWP
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Constantes globales del plugin TestimoniosWP.
 */
if ( ! defined( 'TESTWP_VERSION' ) ) {
	define( 'TESTWP_VERSION', '1.0.2' );
}
if ( ! defined( 'TESTWP_PLUGIN_FILE' ) ) {
	define( 'TESTWP_PLUGIN_FILE', __FILE__ );
}
if ( ! defined( 'TESTWP_PLUGIN_BASENAME' ) ) {
	define( 'TESTWP_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
}
if ( ! defined( 'TESTWP_PLUGIN_DIR' ) ) {
	define( 'TESTWP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'TESTWP_PLUGIN_URL' ) ) {
	define( 'TESTWP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}
if ( ! defined( 'TESTWP_SUPPORT_WHATSAPP' ) ) {
	define( 'TESTWP_SUPPORT_WHATSAPP', '+51 994447715' );
}
if ( ! defined( 'TESTESTWP_SUPPORT_WHATSAPP_URL' ) ) {
	define( 'TESTESTWP_SUPPORT_WHATSAPP_URL', 'https://wa.me/51994447715' );
}

/**
 * Verificación temprana de versión mínima de PHP.
 */
if ( version_compare( PHP_VERSION, '8.1.0', '<' ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			$message = sprintf(
				/* translators: %s: Required PHP version. */
				esc_html__( 'TestimoniosWP requiere PHP %s o superior. Por favor actualiza tu versión de PHP para activar el plugin.', 'testimonios-wp' ),
				'8.1'
			);
			printf( '<div class="notice notice-error"><p>%s</p></div>', $message );
		}
	);
	return;
}

/**
 * Autoloader PSR-4 para el namespace TestimoniosWP\.
 */
$twp_autoloader = TESTWP_PLUGIN_DIR . 'includes/Core/Autoloader.php';
if ( ! is_readable( $twp_autoloader ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'TestimoniosWP: falta el archivo includes/Core/Autoloader.php. Reinstala el plugin desde el archivo ZIP oficial.', 'testimonios-wp' )
			);
		}
	);
	return;
}

require_once $twp_autoloader;
\TestimoniosWP\Core\Autoloader::register();

/**
 * Hooks de activación y desactivación.
 */
register_activation_hook( __FILE__, array( \TestimoniosWP\Core\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \TestimoniosWP\Core\Deactivator::class, 'deactivate' ) );

/**
 * Función auxiliar para obtener la instancia principal del plugin.
 *
 * @return \TestimoniosWP\Core\Plugin
 */
if ( ! function_exists( 'testimonioswp_plugin' ) ) {
	function testimonioswp_plugin(): \TestimoniosWP\Core\Plugin {
		return \TestimoniosWP\Core\Plugin::instance();
	}
}

/**
 * Inicializar TestimoniosWP una vez cargados todos los plugins.
 */
add_action(
	'plugins_loaded',
	static function (): void {
		testimonioswp_plugin()->boot();
	},
	10
);
