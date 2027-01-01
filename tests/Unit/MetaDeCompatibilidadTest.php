<?php
/**
 * Metadatos de compatibilidad coherentes: cabecera, readme.txt y matriz de CI.
 *
 * Por qué existe: la cabecera decía `Tested up to: 7.1.3`, `readme.txt` decía 7.2 y el Plugin Check
 * fijaba 7.1.3; y la matriz de PHPUnit solo probaba 8.2/8.3 mientras el ecosistema corre en 8.5
 * (issue #159). El texto se vigila aquí para que las tres fuentes no vuelvan a separarse.
 *
 * @package Convoca\Core\Tests\Unit
 */

namespace Convoca\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Cabecera, readme.txt y CI dicen lo mismo.
 */
class MetaDeCompatibilidadTest extends TestCase {

	private function raiz(): string {
		return dirname( __DIR__, 2 );
	}

	/**
	 * Valor de la cabecera del plugin (`Tested up to`, `Requires PHP`…).
	 */
	private function cabecera( string $campo ): string {
		$txt = (string) file_get_contents( $this->raiz() . '/convoca-core.php' );
		$this->assertSame( 1, preg_match( '/^\s*\*\s*' . preg_quote( $campo, '/' ) . ':\s*(\S+)/m', $txt, $m ), "la cabecera declara «{$campo}»" );

		return $m[1];
	}

	/**
	 * `Tested up to` coincide en la cabecera, en readme.txt y con el WordPress que fija el Plugin Check.
	 */
	public function test_tested_up_to_es_el_mismo_en_cabecera_readme_y_plugin_check(): void {
		$cabecera = $this->cabecera( 'Tested up to' );

		$readme = (string) file_get_contents( $this->raiz() . '/readme.txt' );
		$this->assertSame( 1, preg_match( '/^Tested up to:\s*(\S+)/m', $readme, $m_readme ) );
		$this->assertSame( $cabecera, $m_readme[1], 'readme.txt y la cabecera dicen la misma versión de WordPress' );

		$ci = (string) file_get_contents( $this->raiz() . '/.github/workflows/ci.yml' );
		$this->assertSame( 1, preg_match( "/^\s*WP_VERSION:\s*'([^']+)'/m", $ci, $m_ci ) );
		$this->assertSame( $cabecera, $m_ci[1], 'el Plugin Check del CI prueba la misma versión de WordPress' );
	}

	/**
	 * La matriz de PHPUnit prueba PHP 8.4 y 8.5 (además del mínimo declarado).
	 */
	public function test_la_matriz_de_phpunit_prueba_php_84_y_85(): void {
		$ci = (string) file_get_contents( $this->raiz() . '/.github/workflows/ci.yml' );

		$this->assertSame( 1, preg_match( "/matrix:\s*\n\s*php:\s*\[([^\]]+)\]/", $ci, $m ), 'la matriz de test declara sus PHP' );
		preg_match_all( "/'([0-9]+\.[0-9]+)'/", $m[1], $versiones );
		$matriz = $versiones[1];

		foreach ( array( '8.4', '8.5' ) as $v ) {
			$this->assertContains( $v, $matriz, "la matriz de PHPUnit no prueba PHP {$v}" );
		}
		$this->assertContains( $this->cabecera( 'Requires PHP' ), $matriz, 'ni el mínimo de la cabecera' );
	}
}
