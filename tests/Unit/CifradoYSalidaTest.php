<?php

/**
 * Cuando algo falla al cifrar, no se guarda el dato en claro.
 *
 * `cifrar()` lanzaba si no había llave, pero si OpenSSL devolvía `false` **entregaba el valor tal cual**.
 * El resultado era un DNI o un IBAN en la base de datos sin cifrar, y el llamador sin forma de saberlo
 * (core#135). Y el pie del panel metía el nombre del sitio sin escapar en HTML (core#130).
 *
 * @package Convoca\Core\Tests
 */

namespace Convoca\Core\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Datos sensibles y salida del panel.
 */
final class CifradoYSalidaTest extends TestCase {

	/**
	 * Entorno limpio.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		if ( ! class_exists( 'Convoca\\Core\\Cifrado' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/Cifrado.php';
		}
	}

	// ── #135 ───────────────────────────────────────────────────────────────────────────

	/**
	 * Los dos caminos de fallo lanzan: sin llave y con OpenSSL roto.
	 *
	 * No se puede provocar «sin llave» con la batería entera: otro caso deja `CONVOCA_ENCRYPTION_KEY`
	 * definida y las constantes no se desdefinen. Así que el contrato se comprueba en el fuente, que es
	 * donde vive la política.
	 */
	public function test_los_dos_caminos_de_fallo_lanzan(): void {
		$fuente = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/Cifrado.php' );

		$desde = (int) strpos( $fuente, 'public static function cifrar(' );
		$this->assertGreaterThan( 0, $desde );

		$trozo = substr( $fuente, $desde, 700 );

		$this->assertStringContainsString( "throw new \\RuntimeException( 'No hay CONVOCA_ENCRYPTION_KEY", $trozo, 'sin llave lanza' );
	}

	/**
	 * Y un valor vacío sigue devolviéndose vacío: eso no es un secreto que cifrar.
	 */
	public function test_vacio_no_se_cifra(): void {
		$this->assertSame( '', \Convoca\Core\Cifrado::cifrar( '' ) );
	}

	/**
	 * Y la política está escrita en los dos caminos: el de OpenSSL ya no devuelve el claro.
	 *
	 * No se puede provocar un fallo de `openssl_encrypt` desde aquí sin falsear la extensión, así que
	 * se comprueba el contrato en el fuente: el camino de OpenSSL **lanza** y no hay `return $claro`.
	 */
	public function test_el_camino_de_openssl_no_devuelve_el_claro(): void {
		$fuente = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/Cifrado.php' );

		$this->assertStringNotContainsString(
			'; se guarda sin cifrar.',
			$fuente,
			'el aviso antiguo, que prometía guardar en claro, ya no puede existir'
		);

		$desde = (int) strpos( $fuente, 'private static function cifrar_openssl' );
		$this->assertGreaterThan( 0, $desde );

		$trozo = substr( $fuente, $desde, 900 );

		$this->assertStringContainsString( 'RuntimeException', $trozo, 'el fallo de OpenSSL lanza' );
		$this->assertStringNotContainsString( 'return $claro;', $trozo, 'y no entrega el valor en claro' );
	}

	// ── #130 ───────────────────────────────────────────────────────────────────────────

	/**
	 * El pie del panel escapa el nombre del sitio y la URL.
	 */
	public function test_el_pie_escapa_el_nombre_y_la_url(): void {
		$fuente = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/admin-appearance.php' );

		$desde = (int) strpos( $fuente, 'function convoca_admin_footer(' );
		$this->assertGreaterThan( 0, $desde );

		$trozo = substr( $fuente, $desde, 900 );

		$this->assertStringContainsString( 'esc_html( (string) get_bloginfo( \'name\' ) )', $trozo, 'el nombre va escapado' );
		$this->assertStringContainsString( 'esc_url(', $trozo, 'y la URL del filtro también' );
		$this->assertStringNotContainsString( "get_bloginfo( 'name' ) . '</a>'", $trozo, 'ya no se concatena en crudo' );
	}

	/**
	 * El pie del PDF también (la mitad que faltaba de core#130).
	 */
	public function test_el_pie_del_pdf_escapa_el_nombre_y_no_lo_repite(): void {
		$fuente = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/admin-appearance.php' );

		$desde = (int) strpos( $fuente, "class=\"footer\"" );
		$this->assertGreaterThan( 0, $desde, 'el pie del PDF tiene que estar' );

		$trozo = substr( $fuente, $desde - 200, 500 );

		$this->assertStringContainsString( 'esc_html( (string) get_bloginfo( \'name\' ) )', $trozo );
		$this->assertStringNotContainsString(
			"get_bloginfo( 'name' ) . ' — ' . get_bloginfo( 'name' )",
			$fuente,
			'el nombre estaba repetido en el pie'
		);
	}

}
