<?php
/**
 * La secuencia de socios es de `convoca-members` (core#212): core no la borra.
 *
 * Por qué existe: `uninstall.php` de core metía `convoca_member_sequence` en la lista de tablas
 * propias y la borraba al desinstalar. La tabla la escribe `members` (insert atómico por socio) y
 * es donde vive el número de socio: desinstalar core se llevaba por delante la numeración de una
 * asociación que seguía usando members. Core solo la crea para que exista al instalar; los datos no
 * son suyos.
 *
 * @package Convoca\Core
 */

namespace Convoca\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;

class SecuenciaDeSociosTest extends TestCase {

	private function uninstall(): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/uninstall.php' );
	}

	public function test_core_no_borra_la_tabla_de_la_secuencia(): void {
		$txt = $this->uninstall();

		// Solo cuenta la lista que se recorre para borrar: un comentario puede (y debe) nombrarla.
		$inicio = strpos( $txt, '$tables_convoca = array(' );
		$this->assertNotFalse( $inicio, 'No se encuentra la lista de tablas a borrar.' );
		$fin   = strpos( $txt, ');', $inicio );
		$lista = substr( $txt, $inicio, $fin - $inicio );

		$this->assertStringNotContainsString(
			"'convoca_member_sequence'",
			$lista,
			'La tabla de la secuencia la escribe members: core no puede borrarla al desinstalarse.'
		);
	}

	public function test_el_instalador_deja_dicho_de_quien_son_los_datos(): void {
		$installer = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/Installer.php' );

		$this->assertStringContainsString( 'convoca_member_sequence', $installer, 'Core la crea para que exista al instalar.' );
		$this->assertMatchesRegularExpression(
			'/convoca[-_ ]?members/i',
			$installer,
			'El comentario de la tabla tiene que decir que los datos y el número son de members.'
		);
	}
}
