<?php
/**
 * Reflujo a 320 px en Panel, Licencia y Registros (issue #169, WCAG 1.4.10).
 *
 * Las tres pantallas desbordaban en horizontal a 320 px: la rejilla de gráficos tenía columnas
 * de 350 px fijas, la barra de retención de Registros un `min-width:320px` y la de Licencia dos
 * columnas sin media query. La medición real a 320 px es con navegador (fase 07 / demo); aquí
 * se vigila que la regla que lo causa no vuelva.
 *
 * @package Convoca\Core\Tests\Unit
 */

namespace Convoca\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Reglas de reflujo.
 */
class ReflujoA320Test extends TestCase {

	private function raiz(): string {
		return dirname( __DIR__, 2 );
	}

	/**
	 * Panel: la rejilla de gráficos encoge en vez de imponer 350 px.
	 */
	public function test_la_rejilla_de_graficos_del_panel_encoge(): void {
		$fuente = (string) file_get_contents( $this->raiz() . '/includes/admin-appearance.php' );

		$this->assertStringContainsString( 'minmax(min(350px, 100%), 1fr)', $fuente );
		$this->assertStringNotContainsString( 'minmax(350px, 1fr)', $fuente, 'una columna mínima de 350 px desborda a 320' );
	}

	/**
	 * Registros: la barra de retención no impone 320 px de mínimo.
	 */
	public function test_la_barra_de_registros_no_impone_320_px(): void {
		$fuente = (string) file_get_contents( $this->raiz() . '/includes/admin-appearance.php' );

		$this->assertStringNotContainsString( 'min-width:320px', $fuente );
		$this->assertStringContainsString( 'min-width:0;', $fuente );
	}

	/**
	 * Licencia: rejilla con clase propia y media query que la pasa a una columna.
	 */
	public function test_la_rejilla_de_licencia_tiene_media_query(): void {
		$css = (string) file_get_contents( $this->raiz() . '/assets/css/convoca-common.css' );

		$this->assertStringContainsString( '.conv-license-grid', $css );
		$this->assertMatchesRegularExpression( '/@media\s*\(\s*max-width:\s*782px\s*\)\s*\{\s*\.conv-license-grid\s*\{[^}]*grid-template-columns:\s*1fr/s', $css );

		$licencia = (string) file_get_contents( $this->raiz() . '/includes/License_Manager.php' );
		$this->assertStringContainsString( 'class="conv-license-grid"', $licencia );
		$this->assertStringNotContainsString( 'grid-template-columns:1fr 1fr', $licencia );
	}
}
