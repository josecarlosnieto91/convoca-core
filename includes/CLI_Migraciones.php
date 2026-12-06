<?php
/**
 * Migraciones de esquema por consola.
 *
 * `maybe_upgrade()` corre en `admin_init`, así que en un sitio donde nadie entre al panel la migración
 * no se ejecuta nunca — y una migración que no corre no es «pendiente», es una que se da por hecha
 * (core#121, #133).
 *
 * @package Convoca\Core
 */

namespace Convoca\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_CLI' ) ) {
	return;
}

/**
 * Estado y ejecución de las migraciones de esquema.
 */
class CLI_Migraciones {

	/**
	 * Ejecuta las migraciones pendientes.
	 *
	 * ## OPTIONS
	 *
	 * [--estado]
	 * : Solo muestra el estado, sin ejecutar nada.
	 *
	 * ## EXAMPLES
	 *
	 *     wp convoca-core migrar --estado
	 *     wp convoca-core migrar
	 *
	 * @param array<int, string>    $args       Argumentos posicionales.
	 * @param array<string, string> $assoc_args Opciones.
	 * @return void
	 */
	public function __invoke( $args, $assoc_args ): void {
		unset( $args );

		$gestor   = new Common_Upgrade_Manager();
		$guardada = (string) get_option( 'convoca_common_db_version', '' );
		$actual   = defined( 'CONVOCA_COMMON_DB_VERSION' ) ? CONVOCA_COMMON_DB_VERSION : '0.0.0';

		if ( isset( $assoc_args['estado'] ) ) {
			\WP_CLI::log( sprintf( 'Esquema guardado: %s', '' === $guardada ? '(nada)' : $guardada ) );
			\WP_CLI::log( sprintf( 'Esquema del código: %s', $actual ) );

			$pendiente = '' === $guardada || version_compare( $guardada, $actual, '<' );
			\WP_CLI::log( $pendiente ? 'Hay migraciones pendientes.' : 'Al día.' );

			return;
		}

		// Se fuerza el chequeo: en consola la caché de 24 h no tiene sentido y escondería el trabajo.
		$gestor->force_version_check();

		$despues = (string) get_option( 'convoca_common_db_version', '' );
		\WP_CLI::success( sprintf( 'Esquema: %s.', '' === $despues ? '(nada)' : $despues ) );

		if ( '' !== $despues && version_compare( $despues, $actual, '<' ) ) {
			\WP_CLI::warning( 'Sigue pendiente: alguna migración no ha terminado. Mira el registro de sistema.' );
		}
	}
}
