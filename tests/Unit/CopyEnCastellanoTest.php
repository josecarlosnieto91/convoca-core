<?php
/**
 * Copy en castellano y títulos sin emoji (issue #177).
 *
 * - «Access denied.» en Notificaciones (el resto dice «No tienes permisos.»);
 * - «Order ID» en el PDF de pagos;
 * - emojis al inicio de los `<h1>`/`<h2>` del panel, que los lectores de pantalla leen en voz alta.
 *
 * @package Convoca\Core\Tests\Unit
 */

namespace Convoca\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Textos de cara al usuario.
 */
class CopyEnCastellanoTest extends TestCase {

	private function raiz(): string {
		return dirname( __DIR__, 2 );
	}

	private function ficheros_de_includes(): array {
		$ficheros = array();
		$iter     = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $this->raiz() . '/includes' ) );
		foreach ( $iter as $f ) {
			if ( 'php' === strtolower( $f->getExtension() ) ) {
				$ficheros[] = $f->getPathname();
			}
		}

		return $ficheros;
	}

	/**
	 * Sin textos en inglés en la interfaz.
	 */
	public function test_no_queda_copy_en_ingles(): void {
		foreach ( $this->ficheros_de_includes() as $ruta ) {
			$fuente = (string) file_get_contents( $ruta );
			$this->assertStringNotContainsString( 'Access denied.', $fuente, basename( $ruta ) . ' dice «Access denied.»' );
			$this->assertStringNotContainsString( "'Order ID'", $fuente, basename( $ruta ) . ' dice «Order ID»' );
		}
	}

	/**
	 * Ningún `<h1>`/`<h2>` empieza por emoji: se anuncian en voz alta y no son el patrón del panel.
	 */
	public function test_los_titulos_del_panel_no_llevan_emoji(): void {
		$malos = array();
		foreach ( $this->ficheros_de_includes() as $ruta ) {
			$fuente = (string) file_get_contents( $ruta );
			if ( preg_match_all( '/<h[12][^>]*>[^<\n]{0,10}([\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE0F}])/u', $fuente, $m, PREG_OFFSET_CAPTURE ) ) {
				foreach ( $m[0] as $hit ) {
					$malos[] = basename( $ruta ) . ': ' . trim( $hit[0] );
				}
			}
		}

		$this->assertSame( array(), $malos, "Títulos con emoji inicial:\n  - " . implode( "\n  - ", $malos ) );
	}
}
