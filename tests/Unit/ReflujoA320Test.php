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

	/**
	 * Copia de Seguridad: la rejilla de dos columnas tiene clase y media query (issue #179).
	 */
	public function test_la_copia_de_seguridad_encoge_a_una_columna(): void {
		$css     = (string) file_get_contents( $this->raiz() . '/assets/css/convoca-common.css' );
		$backup  = (string) file_get_contents( $this->raiz() . '/includes/Admin_Backup.php' );

		$this->assertStringContainsString( '.conv-backup-grid', $css );
		$this->assertMatchesRegularExpression( '/@media\s*\(\s*max-width:\s*782px\s*\)\s*\{[^}]*\.conv-backup-grid\s*\{[^}]*grid-template-columns:\s*1fr/s', $css );
		$this->assertStringContainsString( 'class="conv-backup-grid"', $backup );
		$this->assertStringNotContainsString( 'grid-template-columns:1fr 1fr', $backup, 'la rejilla fija desbordaba a 390 y 320' );
	}

	/**
	 * Asistente: los pasos y la tarjeta tienen clase para encoger (issue #179).
	 */
	public function test_el_asistente_encoge_pasos_y_tarjeta(): void {
		$css     = (string) file_get_contents( $this->raiz() . '/assets/css/convoca-common.css' );
		$wizard  = (string) file_get_contents( $this->raiz() . '/includes/Admin_Setup_Wizard.php' );

		$this->assertMatchesRegularExpression( '/\.conv-wizard-steps\s*>\s*\*\s*\{[^}]*min-width:\s*0/s', $css );
		$this->assertMatchesRegularExpression( '/@media\s*\(\s*max-width:\s*782px\s*\)\s*\{.*?\.conv-wizard-card\s*\{[^}]*padding:\s*20px/s', $css );
		$this->assertMatchesRegularExpression( '/@media\s*\(\s*max-width:\s*782px\s*\)\s*\{.*?\.conv-wizard-steps\s*\{[^}]*padding:\s*12px 8px/s', $css );
		$this->assertStringContainsString( 'class="conv-wizard-steps"', $wizard );
		$this->assertStringContainsString( 'class="conv-wizard-card"', $wizard );
		$this->assertStringContainsString( 'class="conv-wizard-step-label"', $wizard );
		$this->assertStringNotContainsString( 'opacity:0.5', $wizard, 'la opacidad del paso pendiente ya no se usa' );
	}
}
