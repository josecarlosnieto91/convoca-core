<?php
/**
 * Plazas: la mecánica única de aforo (core#140).
 *
 * Lo que se prueba aquí es la lógica que no depende del motor: quién entra, quién espera, quién no puede
 * confirmar y que un aforo no se baje por debajo de lo ocupado. La carrera del sobreaforo se acredita contra
 * MySQL real (dos conexiones), no con este doble: el doble no ejecuta el SELECT ... FOR UPDATE.
 *
 * @package Convoca\Core
 */

namespace Convoca\Core\Tests\Unit;

use Convoca\Core\Plazas;
use PHPUnit\Framework\TestCase;

class PlazasTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['_wp_stores'] = array(
			'db_inserts'   => array(),
			'queries'      => array(),
			'get_var_mapa' => array(),
			'get_row_mapa' => array(),
			'options'      => array(),
		);
		unset( $GLOBALS['_wp_insert_id'] );
	}

	public function test_no_deja_bajar_el_aforo_por_debajo_de_lo_ocupado(): void {
		$GLOBALS['_wp_stores']['get_var_mapa'] = array( 'COUNT(*)' => 3 );

		$r = Plazas::fijar_aforo( 'actividad', 7, 2 );

		$this->assertInstanceOf( \WP_Error::class, $r );
		$this->assertSame( 'aforo_por_debajo', $r->get_error_code() );
		$this->assertSame( 3, $r->get_error_data()['ocupadas'] );
	}

	/**
	 * core#142: un objeto sin aforo en la tabla no está «cerrado», está sin límite.
	 */
	public function test_un_objeto_sin_aforo_admite_reserva(): void {
		$GLOBALS['_wp_stores']['get_var_mapa'] = array(
			'SELECT aforo' => null,
			'COUNT(*)'     => 0,
		);

		$this->assertTrue( Plazas::ilimitado( 'curso', 12477 ), 'sin fila no hay tope' );

		$r = Plazas::reservar( 'curso', 12477, 0 );

		$this->assertIsInt( $r, 'sin aforo la reserva tiene que entrar' );
		$this->assertGreaterThan( 0, $r );
	}

	/**
	 * core#142: el 0 explícito («plazas sin límite» en la ficha) significa lo mismo que no tener fila.
	 */
	public function test_un_aforo_cero_es_sin_limite(): void {
		$GLOBALS['_wp_stores']['get_var_mapa'] = array(
			'SELECT aforo' => 0,
			'COUNT(*)'     => 4,
		);

		$this->assertTrue( Plazas::ilimitado( 'curso', 12567 ) );
		$this->assertIsInt( Plazas::reservar( 'curso', 12567, 0 ), 'con cuatro dentro y sin tope, entra' );
	}

	/**
	 * Y con tope y hueco también, para que el arreglo no haya abierto la puerta de par en par.
	 */
	public function test_con_aforo_y_hueco_la_reserva_entra(): void {
		$GLOBALS['_wp_stores']['get_var_mapa'] = array(
			'SELECT aforo' => 5,
			'COUNT(*)'     => 2,
		);

		$this->assertFalse( Plazas::ilimitado( 'curso', 9 ) );
		$this->assertIsInt( Plazas::reservar( 'curso', 9, 0 ) );
	}

	public function test_reservar_sin_plazas_devuelve_error(): void {
		$GLOBALS['_wp_stores']['get_var_mapa'] = array(
			'SELECT aforo' => 1,
			'COUNT(*)'     => 1,
		);

		$r = Plazas::reservar( 'actividad', 7, 55 );

		$this->assertInstanceOf( \WP_Error::class, $r );
		$this->assertSame( 'sin_plazas', $r->get_error_code() );
		$this->assertSame( array(), $GLOBALS['_wp_stores']['db_inserts'], 'sin plaza no se guarda nada' );
	}

	public function test_reservar_con_espera_deja_la_plaza_en_cola(): void {
		$GLOBALS['_wp_stores']['get_var_mapa'] = array(
			'SELECT aforo' => 1,
			'COUNT(*)'     => 1,
		);
		$GLOBALS['_wp_insert_id']              = 77;

		$id = Plazas::reservar( 'actividad', 7, 55, array( 'espera' => true ) );

		$this->assertSame( 77, $id );
		$fila = end( $GLOBALS['_wp_stores']['db_inserts'] );
		$this->assertSame( 'en_espera', $fila['data']['estado'], 'con el aforo lleno, a la cola' );
		$this->assertNull( $fila['data']['caduca_en'], 'una plaza en espera no caduca' );
	}

	public function test_reservar_dos_veces_devuelve_la_misma_plaza(): void {
		$GLOBALS['_wp_stores']['get_var_mapa'] = array(
			'SELECT aforo' => 10,
			'COUNT(*)'     => 1,
		);
		$GLOBALS['_wp_stores']['get_row_mapa'] = array(
			'persona_ref' => array(
				'id'          => 9,
				'objeto_tipo' => 'actividad',
				'objeto_id'   => 7,
				'persona_ref' => 55,
				'estado'      => 'confirmada',
			),
		);

		$id = Plazas::reservar( 'actividad', 7, 55 );

		$this->assertSame( 9, $id, 'la plaza que ya tenía' );
		$this->assertSame( array(), $GLOBALS['_wp_stores']['db_inserts'], 'no se crea una segunda' );
	}

	public function test_dos_inscripciones_anonimas_son_dos_plazas(): void {
		$GLOBALS['_wp_stores']['get_var_mapa'] = array(
			'SELECT aforo' => 5,
			'COUNT(*)'     => 0,
		);

		$GLOBALS['_wp_insert_id'] = 41;
		$una                      = Plazas::reservar( 'actividad', 7, 0 );
		$GLOBALS['_wp_insert_id'] = 42;
		$otra                     = Plazas::reservar( 'actividad', 7, 0 );

		$this->assertSame( 41, $una );
		$this->assertSame( 42, $otra, 'la segunda persona anónima también tiene plaza' );
		$this->assertCount( 2, $GLOBALS['_wp_stores']['db_inserts'], 'dos filas, no una' );
		$this->assertNull( $GLOBALS['_wp_stores']['db_inserts'][0]['data']['persona_ref'], 'sin persona no se guarda 0' );
		$this->assertNull( $GLOBALS['_wp_stores']['db_inserts'][1]['data']['persona_ref'] );
	}

	public function test_reservar_tras_liberar_reactiva_la_misma_plaza(): void {
		$GLOBALS['_wp_stores']['get_var_mapa'] = array(
			'SELECT aforo' => 5,
			'COUNT(*)'     => 0,
		);
		$GLOBALS['_wp_stores']['get_row_mapa'] = array(
			'persona_ref' => array(
				'id'          => 9,
				'objeto_tipo' => 'actividad',
				'objeto_id'   => 7,
				'persona_ref' => 55,
				'estado'      => 'liberada',
			),
		);

		$id = Plazas::reservar( 'actividad', 7, 55 );

		$this->assertSame( 9, $id, 'reutiliza la fila que quedó liberada' );
		$this->assertSame( array(), $GLOBALS['_wp_stores']['db_inserts'], 'no intenta insertar otra' );
		$this->assertSame( 'reservada', $GLOBALS['_wp_stores']['db_updates'][0]['data']['estado'] );
	}

	public function test_confirmar_es_idempotente(): void {
		$GLOBALS['_wp_stores']['get_row_mapa'] = array(
			'WHERE id' => array(
				'id'          => 9,
				'objeto_tipo' => 'actividad',
				'objeto_id'   => 7,
				'persona_ref' => 55,
				'estado'      => 'confirmada',
			),
		);

		$this->assertTrue( Plazas::confirmar( 9 ) );
		$this->assertSame( array(), $GLOBALS['_wp_stores']['queries'], 'no se escribe dos veces' );
	}

	public function test_no_se_confirma_desde_la_cola_sin_hueco(): void {
		$GLOBALS['_wp_stores']['get_row_mapa'] = array(
			'WHERE id' => array(
				'id'          => 9,
				'objeto_tipo' => 'actividad',
				'objeto_id'   => 7,
				'estado'      => 'en_espera',
			),
		);
		$GLOBALS['_wp_stores']['get_var_mapa'] = array(
			'SELECT aforo' => 1,
			'COUNT(*)'     => 1,
		);

		$r = Plazas::confirmar( 9 );

		$this->assertInstanceOf( \WP_Error::class, $r );
		$this->assertSame( 'sin_plazas', $r->get_error_code() );
		$escrituras_plaza = array_filter(
			(array) $GLOBALS['_wp_stores']['queries'],
			static fn( $q ): bool => false !== strpos( (string) $q, 'wp_convoca_plazas' )
		);
		$this->assertSame( array(), $escrituras_plaza, 'no se escribe la plaza' );
	}

	/**
	 * Confirmar toma el cerrojo del objeto: con la carrera en marcha no se lee el aforo fuera de él (H-047).
	 */
	public function test_confirmar_respeta_el_cerrojo_del_objeto(): void {
		$llave = 'convoca_lock_plazas_' . md5( 'actividad|7' );
		$GLOBALS['_wp_stores']['locks'][ $llave ] = time() + 30;
		$GLOBALS['_wp_stores']['get_row_mapa']   = array(
			'WHERE id' => array(
				'id'          => 9,
				'objeto_tipo' => 'actividad',
				'objeto_id'   => 7,
				'estado'      => 'en_espera',
			),
		);
		$GLOBALS['_wp_stores']['get_var_mapa'] = array(
			'SELECT aforo' => 1,
			'COUNT(*)'     => 0,
		);

		$r = Plazas::confirmar( 9 );

		$this->assertInstanceOf( \WP_Error::class, $r, 'sin el cerrojo no se confirma' );
		$this->assertSame( 'ocupado', $r->get_error_code() );
		$actualizaciones = array_filter(
			(array) ( $GLOBALS['_wp_stores']['queries'] ?? array() ),
			static fn( $q ): bool => false !== strpos( (string) $q, 'UPDATE wp_convoca_plazas' )
		);
		$this->assertSame( array(), $actualizaciones, 'no se escribe la plaza fuera del cerrojo' );
	}

	public function test_no_se_confirma_una_plaza_liberada(): void {
		$GLOBALS['_wp_stores']['get_row_mapa'] = array(
			'WHERE id' => array( 'id' => 9, 'estado' => 'liberada' ),
		);

		$r = Plazas::confirmar( 9 );

		$this->assertInstanceOf( \WP_Error::class, $r );
		$this->assertSame( 'estado_no_valido', $r->get_error_code() );
	}

	public function test_la_espera_guarda_la_prioridad(): void {
		$GLOBALS['_wp_stores']['get_var_mapa'] = array(
			'SELECT aforo' => 1,
			'COUNT(*)'     => 1,
		);

		Plazas::reservar( 'actividad', 7, 55, array( 'espera' => true, 'prioridad' => 1 ) );

		$fila = end( $GLOBALS['_wp_stores']['db_inserts'] );
		$this->assertSame( 1, $fila['data']['prioridad'], 'un socio espera por delante (enroll: es_socio DESC)' );
	}

	public function test_sin_reservas_vencidas_el_barrido_no_hace_nada(): void {
		$this->assertSame( 0, Plazas::caducar_vencidas(), 'sin vencidas no toca la base' );
	}

	public function test_promover_avisa_con_el_cerrojo_ya_suelto(): void {
		$GLOBALS['_wp_stores']['get_var_mapa'] = array(
			'SELECT aforo' => 2,
			'COUNT(*)'     => 0,
		);
		$GLOBALS['_wp_stores']['col']          = array( 9 );

		$llave = 'convoca_lock_plazas_' . md5( 'actividad|7' );
		$visto = null;
		$cb    = static function () use ( &$visto, $llave ): void {
			$visto = $GLOBALS['_wp_stores']['locks'][ $llave ] ?? null;
		};
		add_action( 'convoca_plaza_promovida', $cb, 10, 0 );

		$n = Plazas::promover( 'actividad', 7 );

		remove_action( 'convoca_plaza_promovida', $cb, 10 );

		$this->assertSame( 1, $n );
		$this->assertNull( $visto, 'el aviso de promoción se dispara con el cerrojo ya liberado (quien lo escucha puede confirmar la plaza)' );
	}
}
