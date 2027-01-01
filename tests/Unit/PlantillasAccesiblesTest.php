<?php
/**
 * Plantillas PDF: logo decorativo, plantillas sin restos internos y subtítulo de tarea (issue #178).
 *
 * Medido en la pantalla: el logo de `assets/images/logo.png` se anunciaba con el nombre del
 * sitio (`alt="Convoca Dev"`), las cuatro plantillas mostraban un comentario con una clase
 * interna (`BDV_Signature`), no declaraban idioma y el subtítulo hablaba de «infraestructura».
 *
 * @package Convoca\Core\Tests\Unit
 */

namespace Convoca\Core\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Pantalla y plantillas de documentos.
 */
class PlantillasAccesiblesTest extends TestCase {

	private function raiz(): string {
		return dirname( __DIR__, 2 );
	}

	/**
	 * El logo del encabezado es decorativo: `alt=""` en las dos pantallas.
	 */
	public function test_el_logo_es_decorativo_en_las_dos_pantallas(): void {
		foreach ( array( 'includes/Admin_Templates.php', 'includes/Admin_Backup.php' ) as $fichero ) {
			$fuente = (string) file_get_contents( $this->raiz() . '/' . $fichero );
			$this->assertMatchesRegularExpression( '/logo\.png\' \); \?>" alt=""/', $fuente, $fichero . ': el logo lleva alt vacío' );
			$this->assertStringNotContainsString( 'alt="<?php echo esc_attr( get_bloginfo( \'name\' ) ); ?>"', $fuente, $fichero . ': el alt no puede ser el nombre del sitio' );
		}
	}

	/**
	 * Las cuatro plantillas declaran idioma y no muestran nombres de clases internas.
	 */
	public function test_las_plantillas_tienen_lang_y_sin_restos_internos(): void {
		foreach ( glob( $this->raiz() . '/assets/templates/*.html' ) as $plantilla ) {
			$html = (string) file_get_contents( $plantilla );

			$this->assertStringContainsString( '<html lang="es">', $html, basename( $plantilla ) . ' declara su idioma' );
			$this->assertStringNotContainsString( 'BDV_Signature', $html, basename( $plantilla ) . ' no enseña la clase interna' );
		}
	}

	/**
	 * El subtítulo describe la tarea de quien edita, no «infraestructura».
	 */
	public function test_el_subtitulo_habla_de_la_tarea(): void {
		$fuente = (string) file_get_contents( $this->raiz() . '/includes/Admin_Templates.php' );

		$this->assertStringNotContainsString( 'Utilidades comunes e infraestructura de documentos', $fuente );
		$this->assertStringContainsString( 'Edita el diseño HTML de los documentos PDF', $fuente );
	}
}
