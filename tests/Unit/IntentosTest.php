<?php
/**
 * Registro de intentos y huellas sin datos personales (members#105, enroll#72).
 *
 * @package Convoca\Core\Tests
 */

namespace Convoca\Core\Tests;

use Convoca\Core\Anti_Bot;
use Convoca\Core\Intentos;
use PHPUnit\Framework\TestCase;

class IntentosTest extends TestCase {

	/**
	 * La marca de tiempo y las ventanas hablan el mismo idioma: UTC (core#119).
	 *
	 * Antes se escribía con `current_time('mysql')` (hora local) y se comparaba con `gmdate()`, así
	 * que en Madrid la purga de 24 h se comía dos horas de intentos.
	 */
	public function test_la_marca_y_las_ventanas_van_en_utc(): void {
		$fuente = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/Intentos.php' );

		$this->assertStringNotContainsString( "current_time( 'mysql' )", $fuente, 'ni una fecha local' );
		$this->assertStringContainsString( "gmdate( 'Y-m-d H:i:s' )", $fuente, 'todo en UTC' );
	}

	/**
	 * El correo no se guarda: solo una huella estable.
	 */
	public function test_la_huella_del_correo_no_es_el_correo(): void {
		$uno = Intentos::identidad( 'Ada@Example.test' );
		$dos = Intentos::identidad( '  ada@example.test ' );

		$this->assertSame( $uno, $dos, 'mayúsculas y espacios dan la misma persona' );
		$this->assertNotSame( $uno, Intentos::identidad( 'grace@example.test' ) );
		$this->assertSame( 32, strlen( $uno ) );
		$this->assertStringNotContainsString( 'ada', $uno, 'no se puede leer el correo' );
		$this->assertSame( '', Intentos::identidad( '' ) );
	}

	/**
	 * La IP, igual: huella y nada más.
	 */
	public function test_la_huella_de_la_ip(): void {
		$uno = Intentos::huella_ip( '203.0.113.7' );

		$this->assertSame( $uno, Intentos::huella_ip( ' 203.0.113.7 ' ) );
		$this->assertNotSame( $uno, Intentos::huella_ip( '203.0.113.8' ) );
		$this->assertStringNotContainsString( '203.0.113', $uno );
	}

	/**
	 * Un sello vale para su momento y no para otro.
	 */
	public function test_el_sello_se_firma(): void {
		$sello = Anti_Bot::firmar( 1700000000 );

		$this->assertSame( 1700000000, Anti_Bot::leer_sello( $sello ) );
		$this->assertNull( Anti_Bot::leer_sello( '1700000000.00000000000000000000' ), 'firma falsa' );
		$this->assertNull( Anti_Bot::leer_sello( 'no-es-un-sello' ) );
		$this->assertNull( Anti_Bot::leer_sello( '' ) );
	}

	/**
	 * Las cuatro señales de bot: campo trampa, demasiado rápido, caducado o sin sello.
	 */
	public function test_las_senales_de_bot(): void {
		$ahora = 1700000000;
		$base  = array( Anti_Bot::TRAMPA => '', Anti_Bot::SELLO => Anti_Bot::firmar( $ahora - 30 ) );

		$this->assertNull( Anti_Bot::motivo( $base, $ahora ), 'una persona tarda 30 s y no toca la trampa' );

		$trampa = $base;
		$trampa[ Anti_Bot::TRAMPA ] = 'http://spam.example';
		$this->assertSame( 'honeypot', Anti_Bot::motivo( $trampa, $ahora ) );

		$rapido = $base;
		$rapido[ Anti_Bot::SELLO ] = Anti_Bot::firmar( $ahora - 1 );
		$this->assertSame( 'rapido', Anti_Bot::motivo( $rapido, $ahora ) );

		$viejo = $base;
		$viejo[ Anti_Bot::SELLO ] = Anti_Bot::firmar( $ahora - ( 25 * HOUR_IN_SECONDS ) );
		$this->assertSame( 'caducado', Anti_Bot::motivo( $viejo, $ahora ) );

		// Sin sello no se bloquea (una página cacheada puede servirse sin él), pero se puede medir.
		$sin = $base;
		unset( $sin[ Anti_Bot::SELLO ] );
		$this->assertNull( Anti_Bot::motivo( $sin, $ahora ) );
		$this->assertTrue( Anti_Bot::sin_sello( $sin ) );
		$this->assertFalse( Anti_Bot::sin_sello( $base ) );
	}

	/**
	 * Un sello falsificado es un bot, no una persona sin sello (core#110).
	 */
	public function test_un_sello_falsificado_es_bot(): void {
		$ahora = 1700000000;
		$datos = array(
			Anti_Bot::TRAMPA => '',
			Anti_Bot::SELLO  => '1700000000.deadbeefdeadbeef.deadbeefdeadbeefdead',
		);

		$this->assertSame( 'sello_falso', Anti_Bot::motivo( $datos, $ahora ) );
		$this->assertFalse( Anti_Bot::sin_sello( $datos ), 'traía sello: lo que falla es la firma' );
	}

	/**
	 * El mismo sello no vale dos veces.
	 */
	public function test_el_sello_es_de_un_solo_uso(): void {
		$ahora = 1700000000;
		$datos = array(
			Anti_Bot::TRAMPA => '',
			Anti_Bot::SELLO  => Anti_Bot::firmar( $ahora - 30 ),
		);

		// Validar NO lo gasta: quien corrige un dato y reenvía usa el mismo sello (#143).
		$this->assertNull( Anti_Bot::motivo( $datos, $ahora ) );
		$this->assertNull( Anti_Bot::motivo( $datos, $ahora ), 'el rechazo del formulario no gasta el sello' );

		// Se gasta cuando el envío se acepta, y entonces sí bloquea el reenvío.
		Anti_Bot::consumir( $datos );
		$this->assertSame( 'sello_repetido', Anti_Bot::motivo( $datos, $ahora ) );
	}

	/**
	 * `consumir()` con un sello vacío o falsificado no revienta ni bloquea nada.
	 */
	public function test_consumir_sin_sello_valido_no_hace_nada(): void {
		Anti_Bot::consumir( array( Anti_Bot::SELLO => '' ) );
		Anti_Bot::consumir( array( Anti_Bot::SELLO => '1700000000.deadbeef.deadbeef' ) );

		$datos = array(
			Anti_Bot::TRAMPA => '',
			Anti_Bot::SELLO  => Anti_Bot::firmar( 1700000000 - 30 ),
		);

		$this->assertNull( Anti_Bot::motivo( $datos, 1700000000 ) );
	}

	/**
	 * El sello va atado a la acción: el de un formulario no vale en otro.
	 */
	public function test_el_sello_esta_atado_a_la_accion(): void {
		$sello = Anti_Bot::firmar( 1700000000, 'alta_socio' );

		$this->assertSame( 1700000000, Anti_Bot::leer_sello( $sello, 'alta_socio' ) );
		$this->assertNull( Anti_Bot::leer_sello( $sello, 'baja_socio' ) );
	}

	/**
	 * Los campos ocultos llevan la trampa, el sello firmado y no estorban al teclado.
	 */
	public function test_los_campos_ocultos(): void {
		$html = Anti_Bot::campos();

		$this->assertStringContainsString( 'name="' . Anti_Bot::TRAMPA . '"', $html );
		$this->assertStringContainsString( 'name="' . Anti_Bot::SELLO . '"', $html );
		$this->assertStringContainsString( 'tabindex="-1"', $html );
		$this->assertStringContainsString( 'aria-hidden="true"', $html );
	}
}
