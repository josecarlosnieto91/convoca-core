<?php

/**
 * Los ajustes del respaldo salen y vuelven por la **misma** lista.
 *
 * Estaba copiada en dos sitios —al exportar y al restaurar— y añadir una opción en uno solo rompía la
 * copia en silencio: se exportaba algo que la restauración descartaba sin avisar (core#137).
 *
 * @package Convoca\Core\Tests
 */

namespace Convoca\Core\Tests;

use Convoca\Core\Admin_Backup;
use PHPUnit\Framework\TestCase;

/**
 * Una lista, una constante.
 */
final class AjustesDelRespaldoTest extends TestCase {

	/**
	 * El fuente del respaldo.
	 *
	 * @return string
	 */
	private function fuente(): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/Admin_Backup.php' );
	}

	/**
	 * La constante existe y lleva las siete opciones.
	 */
	public function test_la_lista_es_una_constante(): void {
		$prop = new \ReflectionClassConstant( Admin_Backup::class, 'AJUSTES_RESPALDABLES' );

		$ajustes = (array) $prop->getValue();

		$this->assertCount( 7, $ajustes, 'las siete opciones de siempre' );
		$this->assertContains( 'convoca_gateway_settings', $ajustes );
		$this->assertContains( 'convoca_members_settings', $ajustes );
		$this->assertContains( 'convoca_shifts_calendar_page_url', $ajustes );
	}

	/**
	 * Y no queda ninguna lista copiada.
	 *
	 * Una lista se reconoce por llevar **varias** de estas opciones en la misma línea. Un uso suelto
	 * —quitar el secreto de la pasarela antes de exportar, por ejemplo— es legítimo y no cuenta.
	 */
	public function test_no_queda_ninguna_copia_de_la_lista(): void {
		$opciones = (array) ( new \ReflectionClassConstant( Admin_Backup::class, 'AJUSTES_RESPALDABLES' ) )->getValue();

		foreach ( explode( "\n", $this->fuente() ) as $numero => $linea ) {
			$cuantas = 0;
			foreach ( $opciones as $opcion ) {
				if ( false !== strpos( $linea, "'" . $opcion . "'" ) ) {
					++$cuantas;
				}
			}

			$this->assertLessThan(
				2,
				$cuantas,
				'línea ' . ( $numero + 1 ) . ': vuelve a haber una lista escrita a mano'
			);
		}
	}

	/**
	 * Exportar y restaurar usan la constante, no una lista propia.
	 */
	public function test_los_dos_caminos_usan_la_constante(): void {
		$fuente = $this->fuente();

		$this->assertSame(
			2,
			substr_count( $fuente, 'self::AJUSTES_RESPALDABLES' ),
			'exportar y restaurar'
		);
	}
}
