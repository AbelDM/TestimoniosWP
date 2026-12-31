<?php
/**
 * Autoloader PSR-4 para el namespace TestimoniosWP\.
 *
 * @package TestimoniosWP\Core
 */

declare(strict_types=1);

namespace TestimoniosWP\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Clase Autoloader PSR-4.
 */
final class Autoloader {

	/**
	 * Prefijo de namespace raíz.
	 */
	private const PREFIX = 'TestimoniosWP\\';

	/**
	 * Indica si el autoloader ya fue registrado.
	 *
	 * @var bool
	 */
	private static bool $registered = false;

	/**
	 * Registra la función de autocarga en SPL.
	 */
	public static function register(): void {
		if ( self::$registered ) {
			return;
		}

		spl_autoload_register( array( self::class, 'load' ) );
		self::$registered = true;
	}

	/**
	 * Carga el archivo PHP correspondiente a una clase dentro de TestimoniosWP\.
	 *
	 * @param string $class Nombre completo de la clase.
	 */
	public static function load( string $class ): void {
		if ( ! str_starts_with( $class, self::PREFIX ) ) {
			return;
		}

		$relative_class = substr( $class, strlen( self::PREFIX ) );
		$relative_path  = str_replace( '\\', DIRECTORY_SEPARATOR, $relative_class ) . '.php';
		$file           = TESTWP_PLUGIN_DIR . 'includes' . DIRECTORY_SEPARATOR . $relative_path;

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
