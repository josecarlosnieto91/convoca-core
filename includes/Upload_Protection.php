<?php
/**
 * Protección de los directorios de subidas con datos personales.
 *
 * Convoca guarda en `uploads` los acuerdos firmados (`convoca-documentos`), las memorias
 * mensuales (`convoca-memorias`) y los ZIP temporales de importación (`convoca-imports`).
 * Ninguno debe servirse por URL directa: se descargan por un manejador con permiso.
 *
 * El `.htaccess` solo lo aplica Apache. Las instalaciones con nginx lo ignoran, por eso la
 * regla de servidor viaja versionada en `deploy/nginx/convoca-uploads.conf` y se documenta
 * aquí. En una actualización se reparan los `.htaccess` antiguos que este mismo plugin creó
 * (el de firmas permitía `pdf` y `sig` con `Allow from all`); un `.htaccess` ajeno se respeta.
 *
 * @package Convoca\Core
 */

namespace Convoca\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reglas de acceso directo a los directorios de subidas propios.
 */
final class Upload_Protection {

	/**
	 * Directorios dentro de `uploads` que no se sirven por URL.
	 *
	 * @var string[]
	 */
	public const DIRECTORIOS = array( 'convoca-documentos', 'convoca-memorias', 'convoca-imports' );

	/**
	 * Reglas para Apache. Deniega todo el directorio, sin excepciones para pdf/sig/zip.
	 *
	 * @var string
	 */
	public const REGLAS = "Options -ExecCGI\nphp_flag engine off\nOrder deny,allow\nDeny from all\n";

	/**
	 * Regla equivalente para nginx (copiada también a deploy/nginx/convoca-uploads.conf).
	 *
	 * @var string
	 */
	public const REGLA_NGINX = 'location ~* ^/wp-content/uploads/(convoca-documentos|convoca-memorias|convoca-imports)/ { deny all; return 404; }';

	/**
	 * ¿El `.htaccess` es uno de los que ha generado este plugin (actual o antiguo)?
	 *
	 * Un archivo ajeno con reglas propias no se considera propio y no se pisa.
	 *
	 * @param string $contenido Contenido actual del `.htaccess`.
	 * @return bool
	 */
	public static function es_propio( string $contenido ): bool {
		$limpio = trim( $contenido );

		if ( '' === $limpio ) {
			return false;
		}

		if ( self::REGLAS === $contenido || trim( self::REGLAS ) === $limpio ) {
			return true;
		}

		// El antiguo de Memory_Report y Admin_Backup.
		if ( 'Deny from all' === $limpio ) {
			return true;
		}

		// El antiguo de Signature, que dejaba pdf y sig descargables con Allow from all.
		if ( false !== stripos( $contenido, 'Allow from all' ) && false !== stripos( $contenido, '.pdf' ) ) {
			return true;
		}

		// Otra versión propia del bloque de bloqueo total.
		return false !== strpos( $contenido, 'Options -ExecCGI' )
			&& false !== strpos( $contenido, 'php_flag engine off' )
			&& false !== strpos( $contenido, 'Deny from all' );
	}

	/**
	 * Asegura el `.htaccess` y el `index.php` de un directorio.
	 *
	 * Crea el `.htaccess` si falta, reescribe el que sea propio y antiguo, y respeta el que
	 * haya puesto otra persona.
	 *
	 * @param string $dir Directorio a proteger.
	 * @return bool
	 */
	public static function asegurar( string $dir ): bool {
		if ( ! is_dir( $dir ) && function_exists( 'wp_mkdir_p' ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		$htaccess_file = trailingslashit( $dir ) . '.htaccess';
		$index_file    = trailingslashit( $dir ) . 'index.php';

		if ( ! self::asegurar_htaccess( $htaccess_file ) ) {
			return false;
		}

		if ( ! file_exists( $index_file ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- índice vacío de un directorio propio.
			if ( false === file_put_contents( $index_file, "<?php\n// Silence is golden.\n" ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Deja el `.htaccess` del directorio con las reglas propias, respetando el ajeno.
	 *
	 * @param string $htaccess_file Ruta del `.htaccess`.
	 * @return bool
	 */
	private static function asegurar_htaccess( string $htaccess_file ): bool {
		$actual = null;

		if ( file_exists( $htaccess_file ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- lectura de un fichero propio del plugin.
			$actual = file_get_contents( $htaccess_file );
			if ( false === $actual ) {
				return false;
			}
		}

		$debe_escribir = null === $actual || ( trim( $actual ) !== trim( self::REGLAS ) && self::es_propio( (string) $actual ) );
		if ( ! $debe_escribir ) {
			return true;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- protección de un directorio propio.
		return false !== file_put_contents( $htaccess_file, self::REGLAS );
	}

	/**
	 * Reescribe los `.htaccess` antiguos de los directorios de subidas que ya existan.
	 *
	 * Se llama en cada actualización del plugin y en `admin_init` (idempotente: si el archivo
	 * ya es correcto no se toca). No crea directorios que no existan.
	 *
	 * @return array<string, bool> Estado por directorio.
	 */
	public static function reparar_directorios(): array {
		$resultado = array();

		if ( ! function_exists( 'wp_upload_dir' ) ) {
			return $resultado;
		}

		$uploads = wp_upload_dir( null, false );

		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return $resultado;
		}

		$base = rtrim( (string) $uploads['basedir'], '/\\' );

		foreach ( self::DIRECTORIOS as $directorio ) {
			$ruta = $base . '/' . $directorio;

			if ( is_dir( $ruta ) ) {
				$resultado[ $directorio ] = self::asegurar( $ruta );
			}
		}

		return $resultado;
	}
}
