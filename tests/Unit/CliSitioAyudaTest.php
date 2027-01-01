<?php
/**
 * La ayuda de `wp convoca-core sitio` propone subcomandos que existen (issue #176).
 *
 * El docblock del subcomando imprimía `claves-legado` (con guion) cuando el método es
 * `claves_legado`: copiar el ejemplo daba «'claves-legado' is not a registered subcommand».
 *
 * @package Convoca\Core\Tests\Unit
 */

namespace Convoca\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Doble de usuario para `class_alias()`: PHP 8.2 no deja aliasar clases internas como `stdClass`.
 */
class Convoca_Wp_Cli_Stub {}

if ( ! class_exists( 'WP_CLI' ) ) {
	class_alias( Convoca_Wp_Cli_Stub::class, 'WP_CLI' );
}
if ( ! class_exists( 'WP_CLI_Command' ) ) {
	class_alias( Convoca_Wp_Cli_Stub::class, 'WP_CLI_Command' );
}

require_once dirname( __DIR__, 2 ) . '/includes/CLI_Site.php';

/**
 * Ayuda del comando de consola.
 */
class CliSitioAyudaTest extends TestCase {

	private function fuente(): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/CLI_Site.php' );
	}

	/**
	 * Todos los ejemplos de la ayuda usan el nombre real (el del método) de un subcomando.
	 */
	public function test_los_ejemplos_nombran_subcomandos_reales(): void {
		$fuente = $this->fuente();

		$this->assertSame( 1, preg_match_all( '/^\s*\*\s+wp convoca-core sitio ([a-z0-9_-]+)/m', $fuente, $m ) > 0 ? 1 : 0 );
		$this->assertNotEmpty( $m[1], 'hay ejemplos en la ayuda' );

		foreach ( array_unique( $m[1] ) as $subcomando ) {
			$this->assertStringNotContainsString( '-', $subcomando, "«{$subcomando}» usa guion y no es un subcomando registrado" );
			$this->assertTrue( method_exists( \Convoca\Core\CLI_Site::class, $subcomando ), "el ejemplo nombra «{$subcomando}», que no existe" );
		}
	}

	/**
	 * Los ejemplos con opciones las llevan en la misma línea (la ayuda partía `--claves`).
	 */
	public function test_los_ejemplos_con_opciones_caben_en_una_linea(): void {
		$fuente = $this->fuente();

		$this->assertStringNotContainsString( 'claves-legado', $fuente );
		$this->assertSame( 1, preg_match( '/^\s*\*\s+wp convoca-core sitio claves_legado --claves="[^"]+"\s*$/m', $fuente ), 'el ejemplo con --claves está entero en una línea' );
	}
}
