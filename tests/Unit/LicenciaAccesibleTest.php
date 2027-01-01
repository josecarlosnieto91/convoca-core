<?php
/**
 * Pantalla de Licencia accesible: contraste, campo de clave con etiqueta y tipo traducido (issue #168).
 *
 * Defectos que fija esta prueba (axe + medición): tarjetas PRO con `opacity:0.6` (título 3,39:1)
 * y etiqueta «PRO» en `#94a3b8` (1,70:1); badge «Invalida» en `#64748b` sobre `#f1f5f9` (4,34:1);
 * campo de clave sin `<label>`; y «Tipo: unlimited» tal cual.
 *
 * @package Convoca\Core\Tests\Unit
 */

namespace Convoca\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/includes/License_Manager.php';

/**
 * Pantalla de Licencia.
 */
class LicenciaAccesibleTest extends TestCase {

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
	 * Pinta la pantalla con la licencia indicada.
	 *
	 * @param array<string, mixed> $licencia Datos guardados en `convoca_license`.
	 */
	private function pintar( array $licencia ): string {
		$GLOBALS['_test_caps']                      = array( 'manage_options' => true );
		$GLOBALS['_wp_stores']['options']           = (array) ( $GLOBALS['_wp_stores']['options'] ?? array() );
		$GLOBALS['_wp_stores']['options']['convoca_license'] = $licencia;

		ob_start();
		try {
			\Convoca\Core\License_Manager::render_page();
		} finally {
			$html = (string) ob_get_clean();
		}

		return $html;
	}

	/**
	 * El campo de clave tiene etiqueta visible y `id`.
	 */
	public function test_el_campo_de_clave_tiene_etiqueta(): void {
		$html = $this->pintar(
			array(
				'key'      => '',
				'status'   => 'inactive',
				'type'     => 'free',
				'features' => array(),
				'expires'  => '',
			)
		);

		$this->assertStringContainsString( '<label for="convoca-license-key"', $html );
		$this->assertStringContainsString( 'Clave de licencia', $html );
		$this->assertStringContainsString( 'id="convoca-license-key"', $html );
	}

	/**
	 * Las tarjetas no disponibles no se apagan con `opacity` y su «PRO» se lee.
	 */
	public function test_las_tarjetas_pro_cumplen_contraste(): void {
		$html = $this->pintar(
			array(
				'key'      => '',
				'status'   => 'invalid',
				'type'     => 'free',
				'features' => array(),
				'expires'  => '',
			)
		);

		$this->assertStringNotContainsString( 'opacity:0.6', $html, 'el opacity dejaba el título en 3,39:1' );
		$this->assertStringNotContainsString( 'color:#94a3b8', $html, 'el «PRO» en #94a3b8 daba 1,70:1' );
		$this->assertSame( 1, preg_match( '/font-size:11px;color:(#[0-9a-f]{6})/', $html, $m ), 'el «PRO» lleva color propio' );
		$this->assertGreaterThanOrEqual( 4.5, $this->ratio( $m[1], '#ffffff' ), 'el «PRO» se lee sobre la tarjeta' );
	}

	/**
	 * El badge de estado no disponible también cumple AA.
	 */
	public function test_el_badge_de_estado_cumple_contraste(): void {
		$html = $this->pintar(
			array(
				'key'      => '',
				'status'   => 'invalid',
				'type'     => 'free',
				'features' => array(),
				'expires'  => '',
			)
		);

		$this->assertStringNotContainsString( 'background:#f1f5f9;color:#64748b', $html, '#64748b sobre #f1f5f9 es 4,34:1' );
		$this->assertSame( 1, preg_match( '/background:#f1f5f9;color:(#[0-9a-f]{6})/', $html, $m ) );
		$this->assertGreaterThanOrEqual( 4.5, $this->ratio( $m[1], '#f1f5f9' ), 'el estado se lee' );
	}

	/**
	 * El tipo se dice en castellano: «unlimited» es «Ilimitada».
	 */
	public function test_el_tipo_de_licencia_esta_traducido(): void {
		$html = $this->pintar(
			array(
				'key'      => 'AAAA-BBBB-CCCC-DDDD',
				'status'   => 'active',
				'type'     => 'unlimited',
				'features' => array(),
				'expires'  => '',
			)
		);

		$this->assertStringNotContainsString( '>unlimited<', $html, 'no se imprime el valor crudo' );
		$this->assertStringContainsString( 'Ilimitada', $html );
	}
}
