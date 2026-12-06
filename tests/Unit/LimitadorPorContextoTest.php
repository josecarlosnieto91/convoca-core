<?php

/**
 * El cupo por persona significa cosas distintas según dónde esté el formulario.
 *
 * Decisión del 06/12/2026 (core#111 + members#46): en el **acceso** agotar el cupo por identidad cierra
 * la puerta —el atacante va contra una cuenta concreta—; en un **formulario público**, no —el correo lo
 * escribe cualquiera y bloquear por identidad deja que un tercero eche a una socia—. Y en ningún caso el
 * refuerzo baja el tope de conexión hasta `$max`: eso tumbaría una sede entera por los intentos de uno.
 *
 * @package Convoca\Core\Tests
 */

namespace Convoca\Core\Tests;

use Convoca\Core\Utils;
use PHPUnit\Framework\TestCase;

/**
 * El limitador, por contexto.
 */
final class LimitadorPorContextoTest extends TestCase {

	/**
	 * Entorno limpio: los contadores viven en opciones y se acumulan entre casos.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['_wp_stores'] = array();
		$_SERVER['REMOTE_ADDR'] = '198.51.100.10';
	}

	/**
	 * En el acceso, agotar el cupo por persona cierra la puerta.
	 */
	public function test_en_el_acceso_el_cupo_por_persona_cierra_la_puerta(): void {
		$max = 3;

		for ( $i = 0; $i < $max; $i++ ) {
			Utils::check_rate_limit( 'login', $max, 900, 'ada@example.test', true );
		}

		$this->assertFalse(
			Utils::check_rate_limit( 'login', $max, 900, 'ada@example.test', true ),
			'la cuarta vez ya no pasa: la cuenta está protegida de que le adivinen la contraseña'
		);
	}

	/**
	 * En un formulario público, agotarlo **no** cierra la puerta: sigue adelante.
	 */
	public function test_en_un_formulario_publico_el_cupo_por_persona_no_cierra_la_puerta(): void {
		$max = 3;

		for ( $i = 0; $i < $max; $i++ ) {
			Utils::check_rate_limit( 'alta_socio', $max, 3600, 'ana@example.test' );
		}

		$this->assertTrue(
			Utils::check_rate_limit( 'alta_socio', $max, 3600, 'ana@example.test' ),
			'no se deja fuera a nadie por enviar intentos con su correo'
		);
	}

	/**
	 * Y otra persona de la misma conexión pasa aunque la primera haya agotado su cupo.
	 *
	 * Es el requisito de members#46: una sede con una sola línea.
	 */
	public function test_otra_persona_de_la_misma_conexion_pasa(): void {
		$max = 3;

		for ( $i = 0; $i < $max + 2; $i++ ) {
			Utils::check_rate_limit( 'alta_socio', $max, 3600, 'ana@example.test' );
		}

		$this->assertTrue(
			Utils::check_rate_limit( 'alta_socio', $max, 3600, 'bea@example.test' ),
			'los intentos de Ana no cierran la puerta de Bea'
		);
	}

	/**
	 * El refuerzo de conexión no baja hasta `$max`.
	 *
	 * Con el tope en `$max`, agotar el cupo de una persona dejaba la conexión entera fuera: el arreglo
	 * de core#111 reintroducía el defecto de members#46 por la puerta de atrás.
	 */
	public function test_el_refuerzo_no_baja_el_tope_hasta_el_cupo_por_persona(): void {
		$max = 5;
		$ip  = '198.51.100.10';

		// La primera persona agota su cupo.
		for ( $i = 0; $i < $max; $i++ ) {
			Utils::check_rate_limit( 'alta_socio', $max, 3600, 'ana@example.test' );
		}

		// Con el tope reforzado en `max(2*5, 5+10) = 15`, caben diez personas más desde la misma IP.
		$pasadas = 0;
		for ( $i = 0; $i < 10; $i++ ) {
			if ( Utils::check_rate_limit( 'alta_socio', $max, 3600, 'persona' . $i . '@example.test' ) ) {
				++$pasadas;
			}
		}

		$this->assertSame( 10, $pasadas, 'diez personas más desde la misma conexión pasan' );
	}

	/**
	 * La firma sigue admitiendo las cuatro formas de antes: quien no pase el quinto argumento no rompe.
	 */
	public function test_la_firma_antigua_sigue_valiendo(): void {
		$this->assertTrue( Utils::check_rate_limit( 'prueba_firma', 5, 60 ) );
		$this->assertTrue( Utils::check_rate_limit( 'prueba_firma', 5, 60, 'quien@example.test' ) );
	}
}
