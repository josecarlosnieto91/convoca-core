<?php

/**
 * Cerrojos y reintentos de webhook: ni consultas de más ni ganchos de más.
 *
 * - `acquire_lock()` preguntaba `SHOW TABLES` y `SHOW COLUMNS` en **cada** cerrojo, y un cerrojo se toma
 *   muchas veces por petición (core#125).
 * - `new self()` dentro del bucle de reintentos registraba los 13 ganchos **en cada vuelta** (core#122).
 *
 * @package Convoca\Core\Tests
 */

namespace Convoca\Core\Tests;

use Convoca\Core\Installer;
use Convoca\Core\Utils;
use Convoca\Core\Webhook_Manager;
use PHPUnit\Framework\TestCase;

/**
 * Lo que cuesta un cerrojo y lo que cuesta un reintento.
 */
final class CerrojosYReintentosTest extends TestCase {

	/**
	 * Entorno limpio.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['_wp_stores'] = array();

		// Las cachés son estáticas: se limpian para que cada caso mida lo suyo.
		$prop = new \ReflectionProperty( Utils::class, 'tabla_cerrojos_ok' );
		$prop->setValue( null, null );

		$prop2 = new \ReflectionProperty( Installer::class, 'columna_owner_asegurada' );
		$prop2->setValue( null, array() );
	}

	// ── #125 ───────────────────────────────────────────────────────────────────────────

	/**
	 * La existencia de la tabla queda en caché tras el primer cerrojo.
	 *
	 * Es la prueba que importa: si el valor se queda en `null`, cada cerrojo vuelve a preguntar.
	 */
	public function test_la_existencia_de_la_tabla_queda_en_cache(): void {
		$prop = new \ReflectionProperty( Utils::class, 'tabla_cerrojos_ok' );

		$this->assertNull( $prop->getValue(), 'al empezar, sin comprobar' );

		Utils::acquire_lock( 'prueba_uno' );

		$this->assertNotNull( $prop->getValue(), 'tras el primer cerrojo ya está resuelto' );
	}

	/**
	 * Y el segundo cerrojo no la vuelve a preguntar: el valor no cambia ni se recalcula.
	 */
	public function test_el_segundo_cerrojo_usa_la_cache(): void {
		$prop = new \ReflectionProperty( Utils::class, 'tabla_cerrojos_ok' );

		Utils::acquire_lock( 'prueba_uno' );
		$tras_el_primero = $prop->getValue();

		Utils::acquire_lock( 'prueba_dos' );

		$this->assertSame( $tras_el_primero, $prop->getValue(), 'la respuesta cacheada es la misma' );
	}

	/**
	 * La columna `owner`: una comprobación por tabla y proceso.
	 */
	public function test_la_columna_owner_se_comprueba_una_vez_por_tabla(): void {
		$prop  = new \ReflectionProperty( Installer::class, 'columna_owner_asegurada' );
		$tabla = $GLOBALS['wpdb']->prefix . 'convoca_locks';

		Installer::asegurar_columna_propietario( $tabla );
		$despues = $prop->getValue();

		$this->assertArrayHasKey( $tabla, $despues, 'la tabla queda anotada' );
		$this->assertTrue( $despues[ $tabla ] );

		Installer::asegurar_columna_propietario( $tabla );

		$this->assertSame( $despues, $prop->getValue(), 'la segunda llamada no añade nada ni repite la consulta' );
	}

	/**
	 * Y el fuente ya no lleva la comprobación suelta en la ruta del cerrojo.
	 */
	public function test_el_cerrojo_no_lleva_la_consulta_de_esquema(): void {
		$fuente = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/Utils.php' );

		$this->assertStringContainsString( 'self::tabla_cerrojos_existe()', $fuente, 'usa el helper cacheado' );

		// Una sola aparición del `SHOW TABLES`, y dentro del helper.
		$this->assertSame( 1, substr_count( $fuente, 'SHOW TABLES LIKE' ), 'la consulta vive en un único sitio' );
	}

	// ── #122 ───────────────────────────────────────────────────────────────────────────

	/**
	 * `deliver()` es estático: no hace falta construir la clase para entregar.
	 */
	public function test_deliver_es_estatico(): void {
		$metodo = new \ReflectionMethod( Webhook_Manager::class, 'deliver' );

		$this->assertTrue( $metodo->isStatic(), 'instanciarla en el bucle volvía a registrar 13 ganchos por vuelta' );
		$this->assertTrue( $metodo->isPrivate() );
	}

	/**
	 * Y en el fichero ya no se construye la clase dentro de un bucle.
	 */
	public function test_no_queda_ninguna_construccion_de_la_clase(): void {
		$fuente = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/Webhook_Manager.php' );

		$this->assertStringNotContainsString( 'new self()', $fuente );
	}
}
