<?php
/**
 * La aportación del evento vive con la inscripción, no en la caja que se presenta como SEO
 * (core#146).
 *
 * El campo está en la misma caja que las fechas, y esa caja decía «rellena estos campos solo si
 * quieres datos estructurados». Pero la aportación gobierna el cobro: con importe, la inscripción
 * nace pendiente de pago y se crea un pago en el gateway.
 *
 * @package Convoca\Core
 */

namespace Convoca\Core\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Caja «Evento».
 */
final class CajaEventoAportacionTest extends TestCase {

	/**
	 * Fuente del módulo de evento.
	 *
	 * @return string
	 */
	private function fuente(): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fichero local del repo.
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/event-meta.php' );
	}

	/**
	 * El precio se pinta después del bloque de inscripción.
	 */
	public function test_la_aportacion_va_con_la_inscripcion(): void {
		$fuente = $this->fuente();

		$registro = strpos( $fuente, 'function event_registration_box_html' );
		$precio   = strpos( $fuente, 'name="convoca_event_price"' );

		$this->assertNotFalse( $registro );
		$this->assertNotFalse( $precio );
		$this->assertGreaterThan( $registro, $precio, 'el campo de aportación está en el bloque de inscripción' );
	}

	/**
	 * Y no queda una segunda copia en la caja de fechas (dos campos con el mismo nombre).
	 */
	public function test_el_campo_no_esta_duplicado(): void {
		$this->assertSame( 1, substr_count( $this->fuente(), 'name="convoca_event_price"' ), 'un solo campo' );
	}

	/**
	 * La ayuda ya no dice que la caja entera es solo SEO.
	 */
	public function test_la_ayuda_no_presenta_la_caja_como_seo(): void {
		$fuente = $this->fuente();

		$this->assertStringNotContainsString( 'only if you want search engines to index this content as an event', $fuente );
		$this->assertStringContainsString( 'they decide whether the enrolment is free or creates a payment', $fuente );
	}
}
