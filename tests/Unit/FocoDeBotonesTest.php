<?php
/**
 * Foco visible en los botones `.convoca-btn` y CSS sin el paréntesis de sobra (issue #173).
 *
 * Medido con teclado real: `.convoca-btn` no cambiaba con el foco (outline 0, sin box-shadow),
 * mientras el botón nativo de WordPress sí. Y dos `border-color` tenían un paréntesis de más
 * (`var(--conv-accent-strong));`) que invalidaba la declaración.
 *
 * @package Convoca\Core\Tests\Unit
 */

namespace Convoca\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Foco y sintaxis del CSS de botones.
 */
class FocoDeBotonesTest extends TestCase {

	private function css(): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/convoca-common.css' );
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
	 * Los botones muestran foco con teclado.
	 */
	public function test_los_botones_tienen_foco_visible(): void {
		$css = $this->css();

		$this->assertSame( 1, preg_match( '/\.convoca-btn:focus-visible\s*\{([^}]*)\}/', $css, $m ), '.convoca-btn:focus-visible existe' );
		$regla = $m[1];
		$this->assertStringContainsString( 'outline:', $regla );
		$this->assertStringContainsString( 'outline-offset: 2px', $regla );
		$this->assertSame( 1, preg_match( '/outline:\s*2px solid (#[0-9a-f]{6})/i', $regla, $c ) );
		$this->assertGreaterThanOrEqual( 3.0, $this->ratio( $c[1], '#ffffff' ), 'el anillo se distingue del fondo (1.4.11)' );
	}

	/**
	 * Sin paréntesis sobrantes en las declaraciones del CSS.
	 */
	public function test_el_css_no_tiene_el_parentesis_de_sobra(): void {
		$this->assertStringNotContainsString( 'var(--conv-accent-strong));', $this->css() );
	}
}
