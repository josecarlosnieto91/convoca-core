<?php
/**
 * Protección de los directorios de subidas con datos personales (H-212).
 *
 * Los .htaccess antiguos de convoca-documentos, convoca-memorias y convoca-imports dejaban
 * los PDF, los sellos .sig y los ZIP descargables por URL. Nginx ignora .htaccess, así que
 * además de reparar los ficheros existentes en una actualización hace falta una regla de
 * servidor versionada en el repositorio.
 *
 * @package Convoca\Core\Tests
 */

namespace Convoca\Core\Tests;

use Convoca\Core\Upload_Protection;
use PHPUnit\Framework\TestCase;

/**
 * Reparación de permisos en uploads y regla nginx.
 */
final class UploadProtectionTest extends TestCase {

	/**
	 * Directorio temporal de la prueba.
	 *
	 * @var string
	 */
	private string $dir;

	/**
	 * Prepara el caso.
	 */
	protected function setUp(): void {
		$this->dir = ( getenv( 'TMPDIR' ) ?: sys_get_temp_dir() ) . '/convoca-uploads-proteccion-' . bin2hex( random_bytes( 6 ) );
		mkdir( $this->dir, 0700, true );
	}

	/**
	 * Recoge el directorio temporal.
	 */
	protected function tearDown(): void {
		if ( ! is_dir( $this->dir ) ) {
			return;
		}
		$it = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $this->dir, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $it as $fichero ) {
			$fichero->isDir() ? @rmdir( $fichero->getPathname() ) : @unlink( $fichero->getPathname() );
		}
		@rmdir( $this->dir );
	}

	/**
	 * En una actualización se reescriben los .htaccess antiguos de los tres directorios.
	 */
	public function test_repara_los_htaccess_antiguos_de_los_tres_directorios(): void {
		$legacy_firma = "Options -ExecCGI\nphp_flag engine off\n<FilesMatch \"\\.(pdf|sig)$\">\n    Order allow,deny\n    Allow from all\n    Satisfy any\n</FilesMatch>\nOrder deny,allow\nDeny from all\n";
		$legacy_simple = "Deny from all\n";

		$documentos = $this->dir . '/convoca-documentos';
		$memorias   = $this->dir . '/convoca-memorias';
		$imports    = $this->dir . '/convoca-imports';
		mkdir( $documentos, 0700, true );
		mkdir( $memorias, 0700, true );
		mkdir( $imports, 0700, true );
		file_put_contents( $documentos . '/.htaccess', $legacy_firma );
		file_put_contents( $memorias . '/.htaccess', $legacy_simple );
		file_put_contents( $imports . '/.htaccess', $legacy_simple );

		$GLOBALS['_wp_stores']['upload_dir'] = $this->dir;

		Upload_Protection::reparar_directorios();

		foreach ( array( $documentos, $memorias, $imports ) as $carpeta ) {
			$reglas = (string) file_get_contents( $carpeta . '/.htaccess' );
			$this->assertSame( Upload_Protection::REGLAS, $reglas, 'el .htaccess queda con la regla correcta en ' . basename( $carpeta ) );
			$this->assertStringNotContainsString( 'Allow from all', $reglas, 'sin excepciones para pdf/sig' );
			$this->assertStringContainsString( 'Deny from all', $reglas );
			$this->assertStringContainsString( 'php_flag engine off', $reglas );
			$this->assertFileExists( $carpeta . '/index.php', 'y sin listado de directorio' );
		}
	}

	/**
	 * La actualización del plugin engancha la reparación (admin_init y upgrader_process_complete).
	 */
	public function test_la_actualizacion_llama_a_la_reparacion(): void {
		$plugin = (string) file_get_contents( dirname( __DIR__, 2 ) . '/convoca-core.php' );

		$this->assertStringContainsString( 'Upload_Protection', $plugin );
		$this->assertStringContainsString( 'reparar_directorios', $plugin );
		$this->assertStringContainsString( 'upgrader_process_complete', $plugin );
	}

	/**
	 * La regla de nginx está versionada en el repositorio y cubre los tres prefijos.
	 */
	public function test_la_regla_de_nginx_esta_versionada(): void {
		$ruta = dirname( __DIR__, 2 ) . '/deploy/nginx/convoca-uploads.conf';

		$this->assertFileExists( $ruta, 'la regla de nginx vive en el repo, no solo en el .htaccess' );
		$regla = (string) file_get_contents( $ruta );

		foreach ( array( 'convoca-documentos', 'convoca-memorias', 'convoca-imports' ) as $prefijo ) {
			$this->assertStringContainsString( $prefijo, $regla, "cubre {$prefijo}" );
		}
		$this->assertStringContainsString( 'deny all', $regla );
		$this->assertStringContainsString( 'wp-content/uploads', $regla );
	}
}
