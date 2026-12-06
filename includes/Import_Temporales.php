<?php
/**
 * Temporales de la importación: cancelar y purgar.
 *
 * Vive aparte de `Admin_Backup` porque son dos operaciones cortas y esa clase ya pasa del umbral de
 * tamaño. Aquí está borrar el ZIP de una vista previa que se cancela y la purga de los abandonados
 * (core#107).
 *
 * @package Convoca\Core
 */

namespace Convoca\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ficheros temporales de la importación.
 */
class Import_Temporales {

	/**
	 * Carpeta de las importaciones, dentro de `uploads`.
	 */
	private const DIR = 'convoca-imports';

	/**
	 * Cancela la importación pendiente: borra el ZIP temporal y la vista previa.
	 *
	 * El enlace decía «Cancelar y borrar temporal» pero solo navegaba: el ZIP con datos personales
	 * se quedaba en `uploads/` para siempre (core#107).
	 *
	 * @return void
	 */
	public static function cancelar(): void {
		check_admin_referer( 'convoca_import_cancel' );

		if ( ! current_user_can( 'common_manage_backup' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-core' ) );
		}

		$preview = get_transient( 'convoca_import_preview_' . get_current_user_id() );

		if ( is_array( $preview ) && ! empty( $preview['token'] ) ) {
			$ruta = self::ruta( (string) $preview['token'] );

			if ( file_exists( $ruta ) ) {
				wp_delete_file( $ruta );
			}
		}

		delete_transient( 'convoca_import_preview_' . get_current_user_id() );

		wp_safe_redirect( admin_url( 'admin.php?page=conv-backup&import_cancelado=1' ) );
		exit;
	}

	/**
	 * Borra los ZIP de importación abandonados (más de una hora).
	 *
	 * Un ZIP de vista previa caducada se quedaba en `uploads/` con DNI y correos dentro (core#107).
	 *
	 * @return int Ficheros borrados.
	 */
	public static function purgar(): int {
		$dir = self::directorio();

		if ( ! is_dir( $dir ) ) {
			return 0;
		}

		$borrados = 0;
		$limite   = time() - HOUR_IN_SECONDS;
		$ficheros = glob( $dir . '/import-*.zip' );

		foreach ( is_array( $ficheros ) ? $ficheros : array() as $ruta ) {
			if ( is_file( $ruta ) && (int) filemtime( $ruta ) < $limite ) {
				wp_delete_file( $ruta );
				++$borrados;
			}
		}

		return $borrados;
	}

	/**
	 * Ruta del ZIP de una importación.
	 *
	 * @param string $token Token de la vista previa.
	 * @return string
	 */
	private static function ruta( string $token ): string {
		return self::directorio() . '/import-' . $token . '.zip';
	}

	/**
	 * Directorio de las importaciones.
	 *
	 * @return string
	 */
	private static function directorio(): string {
		$subidas = wp_upload_dir();

		return $subidas['basedir'] . '/' . self::DIR;
	}
}
