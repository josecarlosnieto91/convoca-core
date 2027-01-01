<?php
/**
 * Contraste del Panel de Control: «/ total» y «Sin datos todavía» cumplen AA (issue #167).
 *
 * Defecto que fija esta prueba (medido con axe): `.conv-card-total` usaba `#94a3b8` sobre blanco
 * (2,56:1) y `.conv-chart-empty` usaba `#999` sobre blanco (2,84:1). Texto normal de 13 px exige
 * 4,5:1.
 *
 * @package Convoca\Core\Tests\Unit
 */

namespace Convoca\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Contraste de los textos secundarios del Panel.
 */
class ContrasteDelPanelTest extends TestCase {

	private function raiz(): string {
		return dirname( __DIR__, 2 );
	}

	/** Luminancia relativa según WCAG 2.x. */
	private function luminancia( string $hex ): float {
		$hex = ltrim( $hex, '#' );
		$c   = array();
		foreach ( array( 0, 2, 4 ) as $i ) {
			$v   = hexdec( substr( $hex, $i, 2 ) ) / 255;
			$c[] = $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
		}

		return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
	}

	private function ratio( string $a, string $b ): float {
		$la = $this->luminancia( $a );
		$lb = $this->luminancia( $b );

		return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
	}

	/**
	 * El color elegido cumple AA sobre blanco.
	 */
	public function test_el_token_cumple_aa_sobre_blanco(): void {
		$this->assertGreaterThanOrEqual( 4.5, $this->ratio( '#50575e', '#ffffff' ) );
	}

	/**
	 * `.conv-card-total` ya no usa el gris claro que no se lee.
	 */
	public function test_el_total_de_las_tarjetas_cumple_aa(): void {
		$fuente = (string) file_get_contents( $this->raiz() . '/includes/admin-appearance.php' );

		$this->assertSame(
			1,
			preg_match( '/\.conv-card-total\s*\{([^}]*)\}/', $fuente, $m ),
			'la regla .conv-card-total existe'
		);
		$this->assertStringNotContainsString( '#94a3b8', $m[1], 'el gris de 2,56:1 no cumple AA' );
		$this->assertSame( 1, preg_match( '/color:\s*(#[0-9a-f]{6})/i', $m[1], $c ) );
		$this->assertGreaterThanOrEqual( 4.5, $this->ratio( $c[1], '#ffffff' ), 'el texto del total se lee' );
	}

	/**
	 * «Sin datos todavía» también.
	 */
	public function test_el_estado_vacio_del_grafico_cumple_aa(): void {
		$fuente = (string) file_get_contents( $this->raiz() . '/includes/Admin_Analytics.php' );

		$this->assertSame( 1, preg_match( '/conv-chart-empty.{0,400}?color:\s*(#[0-9a-f]{3,6})/s', $fuente, $m ) );
		$this->assertNotSame( '#999', strtolower( $m[1] ), 'el #999 de 2,84:1 no cumple AA' );
		$this->assertGreaterThanOrEqual( 4.5, $this->ratio( $m[1], '#ffffff' ), 'el aviso se lee' );
	}
}
