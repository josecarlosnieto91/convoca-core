<?php
/**
 * `/.well-known/convoca-license.txt` (license-api#48).
 *
 * @package Convoca\Core\Tests
 */

namespace Convoca\Core\Tests;

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/includes/Well_Known.php';

/**
 * El fichero que acredita el dominio.
 */
class WellKnownTest extends TestCase {

	/**
	 * Deja el estado limpio entre casos.
	 */
	protected function setUp(): void {
		parent::setUp();
		delete_option( \Convoca\Core\CONVOCA_WELL_KNOWN_OPTION );
	}

	/**
	 * Una activación guarda el token y el fichero lo publica.
	 */
	public function test_el_token_del_servidor_se_publica(): void {
		\Convoca\Core\well_known_publicar( '0123456789abcdef0123456789abcdef' );

		$this->assertSame( '0123456789abcdef0123456789abcdef', \Convoca\Core\well_known_challenge() );
	}

	/**
	 * Sin token guardado no hay nada que publicar: la ruta devuelve 404, no un 200 vacío.
	 */
	public function test_sin_token_no_hay_nada_que_publicar(): void {
		$this->assertSame( '', \Convoca\Core\well_known_challenge() );
	}

	/**
	 * Un token que no es hexadecimal no se guarda: no publicamos lo que nos manden.
	 */
	public function test_lo_que_no_parece_un_token_no_se_guarda(): void {
		\Convoca\Core\well_known_publicar( '<script>alert(1)</script>' );

		$this->assertSame( '', \Convoca\Core\well_known_challenge() );
	}

	/**
	 * Un token demasiado corto no sirve para acreditar nada.
	 */
	public function test_un_token_corto_no_se_guarda(): void {
		\Convoca\Core\well_known_publicar( 'abc123' );

		$this->assertSame( '', \Convoca\Core\well_known_challenge() );
	}

	/**
	 * Si el servidor deja de mandarlo, se borra: un token viejo no acredita nada.
	 */
	public function test_un_token_vacio_borra_el_anterior(): void {
		\Convoca\Core\well_known_publicar( '0123456789abcdef0123456789abcdef' );
		\Convoca\Core\well_known_publicar( '' );

		$this->assertSame( '', \Convoca\Core\well_known_challenge() );
	}

	/**
	 * Lo que no es una cadena tampoco se guarda (un array de la respuesta no es un token).
	 */
	public function test_lo_que_no_es_cadena_no_se_guarda(): void {
		\Convoca\Core\well_known_publicar( array( '0123456789abcdef' ) );

		$this->assertSame( '', \Convoca\Core\well_known_challenge() );
	}

	/**
	 * La ruta registrada es la del contrato, con el punto inicial: `/.well-known/`, no `/.well-known.`
	 */
	public function test_la_ruta_es_la_del_contrato(): void {
		$this->assertSame( '.well-known/convoca-license.txt', \Convoca\Core\CONVOCA_WELL_KNOWN_RUTA );
	}
}
