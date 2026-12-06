<?php

/**
 * El contador de límites superados cuenta lo que de verdad se escribe.
 *
 * Buscaba `%Rate limit exceeded%` mientras el aviso dice «Límite de intentos superado»: la alerta de
 * fuerza bruta estaba muerta y el resumen siempre daba cero (core#120).
 *
 * @package Convoca\Core\Tests
 */

namespace Convoca\Core\Tests;

use Convoca\Core\Security_Monitor;
use Convoca\Core\Utils;
use PHPUnit\Framework\TestCase;

/**
 * Una marca, no dos textos que se parecen.
 */
final class ContadorDeLimitesTest extends TestCase {

	/**
	 * La marca está declarada y no vacía.
	 */
	public function test_la_marca_del_limite_existe(): void {
		$this->assertNotSame( '', Utils::MARCA_LIMITE );
	}

	/**
	 * El aviso que se escribe empieza por la marca: si alguien cambia el texto, cambia el contador.
	 */
	public function test_el_aviso_empieza_por_la_marca(): void {
		$utils = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/Utils.php' );

		$this->assertStringContainsString( 'self::MARCA_LIMITE .', $utils, 'el aviso se compone con la constante, no con un texto suelto' );
		$this->assertStringNotContainsString( "Logger::warning( 'Límite de intentos superado", $utils, 'y no con el texto escrito a mano' );
	}

	/**
	 * Y el contador busca la marca, no un texto en inglés.
	 */
	public function test_el_contador_busca_la_marca(): void {
		$monitor = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/Security_Monitor.php' );

		$this->assertStringNotContainsString( 'Rate limit exceeded', $monitor, 'el texto que nunca existió' );
		$this->assertStringContainsString( 'Utils::MARCA_LIMITE', $monitor, 'tiene que buscar la misma marca que se escribe' );
	}

	/**
	 * Las dos mitades usan la misma cadena, que es lo que impide que vuelvan a separarse.
	 */
	public function test_las_dos_mitades_coinciden(): void {
		$utils   = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/Utils.php' );
		$monitor = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/Security_Monitor.php' );

		$this->assertStringContainsString( 'const MARCA_LIMITE', $utils );
		$this->assertStringContainsString( 'Utils::MARCA_LIMITE', $monitor );
	}
}
