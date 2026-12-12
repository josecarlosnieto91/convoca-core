<?php
/**
 * Cola de correo con reintentos (core#151).
 *
 * Por qué existe: hasta ahora, un `wp_mail()` que devolvía `false` se perdía y en el registro quedaba
 * una línea que nadie leía. Estos casos fijan lo que importa: **un envío que sale no deja rastro en
 * la base**, uno que falla queda encolado con su espera calculada, el cron reintenta con la escalera
 * de esperas, y al agotarse la fila se queda como muerta en vez de desaparecer.
 *
 * @package Convoca\Core\Tests
 */

namespace Convoca\Core\Tests\Unit;

use Convoca\Core\Mail_Queue;
use Convoca\Core\Mailer;
use PHPUnit\Framework\TestCase;

final class ColaDeCorreoTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['_wp_stores']['emails']     = array();
		$GLOBALS['_wp_stores']['db_inserts'] = array();
		$GLOBALS['_wp_stores']['db_updates'] = array();
		$GLOBALS['_wp_stores']['db_deletes'] = array();
		$GLOBALS['_wp_stores']['results']    = array();
		$GLOBALS['_wp_stores']['mail_falla'] = false;
	}

	protected function tearDown(): void {
		$GLOBALS['_wp_stores']['mail_falla'] = false;
		unset( $GLOBALS['_wp_stores']['results'] );
	}

	/**
	 * La escalera de esperas, tal cual: 1, 5, 15, 60 y 240 minutos; después, no hay más.
	 */
	public function test_la_escalera_de_esperas_se_agota(): void {
		$this->assertSame( 60, Mail_Queue::retraso( 1 ) );
		$this->assertSame( 300, Mail_Queue::retraso( 2 ) );
		$this->assertSame( 900, Mail_Queue::retraso( 3 ) );
		$this->assertSame( 3600, Mail_Queue::retraso( 4 ) );
		$this->assertSame( 14400, Mail_Queue::retraso( 5 ) );
		$this->assertNull( Mail_Queue::retraso( 6 ), 'sin más intentos' );
		$this->assertNull( Mail_Queue::retraso( Mail_Queue::MAX_INTENTOS + 1 ) );
	}

	/**
	 * Un correo que sale no se guarda: la cola es para los fallos, no un archivo de todo lo enviado.
	 */
	public function test_un_envio_que_sale_no_deja_rastro(): void {
		$enviado = Mailer::send( 'socia@example.test', 'Alta', 'Bienvenida' );

		$this->assertTrue( $enviado );
		$this->assertSame( array(), $this->filas_encoladas() );
	}

	/**
	 * Un envío que falla queda en la cola con sus datos y el primer reintento ya programado.
	 */
	public function test_un_envio_que_falla_queda_encolado(): void {
		$GLOBALS['_wp_stores']['mail_falla'] = true;

		$enviado = Mailer::send(
			'socia@example.test',
			'Alta de socia',
			'Bienvenida a la asociación',
			array(
				'plugin'   => 'convoca-members',
				'template' => 'alta_socia',
			)
		);

		$this->assertFalse( $enviado, 'sigue devolviendo false: no ha salido ahora' );

		$filas = $this->filas_encoladas();
		$this->assertCount( 1, $filas, 'una fila' );

		$datos = $filas[0]['data'];
		$this->assertSame( 'convoca-members', $datos['plugin'] );
		$this->assertSame( 'alta_socia', $datos['template'] );
		$this->assertSame( 'pendiente', $datos['status'] );
		$this->assertSame( 1, $datos['attempts'] );
		$this->assertSame( array( 'socia@example.test' ), json_decode( $datos['recipients'], true ) );
		$this->assertStringContainsString( 'Bienvenida a la asociación', $datos['body'] );
		$this->assertNotSame( '', $datos['next_attempt_at'], 'el primer reintento ya tiene hora' );
	}

	/**
	 * La cola se puede apagar: quien prefiera el comportamiento antiguo lo dice con un filtro.
	 */
	public function test_la_cola_se_puede_desactivar(): void {
		$GLOBALS['_wp_stores']['mail_falla'] = true;

		$apagar = static function (): bool {
			return false;
		};
		add_filter( 'convoca_activar_cola_de_correo', $apagar );

		Mailer::send( 'socia@example.test', 'Alta', 'Bienvenida' );

		remove_filter( 'convoca_activar_cola_de_correo', $apagar );

		$this->assertSame( array(), $this->filas_encoladas() );
	}

	/**
	 * La pasada del cron entrega lo que toca y, si sale, borra la fila.
	 */
	public function test_el_cron_entrega_y_limpia_la_fila(): void {
		$GLOBALS['_wp_stores']['results'] = array( $this->fila( 7, 1 ) );

		Mail_Queue::procesar();

		$this->assertCount( 1, $GLOBALS['_wp_stores']['db_deletes'], 'la fila entregada se borra' );
		$this->assertStringContainsString( 'socia@example.test', (string) ( $GLOBALS['_wp_stores']['emails'][0]['to'][0] ?? '' ) );
	}

	/**
	 * Si vuelve a fallar, la fila no se pierde: sube de intento y se reprograma.
	 */
	public function test_el_cron_reprograma_el_fallo(): void {
		$GLOBALS['_wp_stores']['results']    = array( $this->fila( 8, 1 ) );
		$GLOBALS['_wp_stores']['mail_falla'] = true;

		Mail_Queue::procesar();

		$this->assertCount( 1, $GLOBALS['_wp_stores']['db_updates'], 'una reprogramación' );

		$update = $GLOBALS['_wp_stores']['db_updates'][0];
		$this->assertSame( 'pendiente', $update['data']['status'] );
		$this->assertSame( 2, $update['data']['attempts'], 'el intento que acaba de fallar cuenta' );
		$this->assertSame( array( 'id' => 8 ), $update['where'] );
	}

	/**
	 * Agotada la escalera, la fila queda como muerta: no se borra, para poder mirarla y reintentarla.
	 */
	public function test_agotar_los_intentos_deja_la_fila_muerta(): void {
		$GLOBALS['_wp_stores']['results']    = array( $this->fila( 9, Mail_Queue::MAX_INTENTOS ) );
		$GLOBALS['_wp_stores']['mail_falla'] = true;

		Mail_Queue::procesar();

		$update = $GLOBALS['_wp_stores']['db_updates'][0];
		$this->assertSame( 'muerto', $update['data']['status'] );
		$this->assertSame( array(), $GLOBALS['_wp_stores']['db_deletes'], 'no se borra: queda el rastro' );
	}

	/**
	 * Reintentar a mano devuelve la fila a la cola con los intentos a cero.
	 */
	public function test_reintentar_a_mano_revive_la_fila(): void {
		$this->assertTrue( Mail_Queue::reintentar( 12 ) );

		$update = $GLOBALS['_wp_stores']['db_updates'][0];
		$this->assertSame( 'pendiente', $update['data']['status'] );
		$this->assertSame( 1, $update['data']['attempts'] );
		$this->assertSame( array( 'id' => 12 ), $update['where'] );
	}

	/**
	 * Descartar no borra: marca la fila como muerta con el motivo.
	 */
	public function test_descartar_marca_sin_borrar(): void {
		$this->assertTrue( Mail_Queue::descartar( 13 ) );

		$update = $GLOBALS['_wp_stores']['db_updates'][0];
		$this->assertSame( 'muerto', $update['data']['status'] );
		$this->assertSame( array(), $GLOBALS['_wp_stores']['db_deletes'] );
	}

	/**
	 * El panel recibe las dos cifras y sus enlaces filtrados.
	 */
	public function test_el_panel_recibe_las_cifras_de_la_cola(): void {
		$GLOBALS['_wp_stores']['get_var_mapa'] = array(
			"status = 'muerto'"    => '2',
			"status = 'pendiente'" => '3',
		);

		$items = Mail_Queue::anunciar_pendientes( array() );

		unset( $GLOBALS['_wp_stores']['get_var_mapa'] );

		$this->assertSame( 2, $items['correos_con_error']['cuenta'] );
		$this->assertSame( 3, $items['correos_en_espera']['cuenta'] );
		$this->assertStringContainsString( 'conv-mail-queue', $items['correos_con_error']['url'] );
		$this->assertStringContainsString( 'estado=muerto', $items['correos_con_error']['url'] );
	}

	/**
	 * Filas de la cola que han pasado por `insert`.
	 *
	 * @return array<int, array{table: string, data: array<string, mixed>}>
	 */
	private function filas_encoladas(): array {
		$tabla = Mail_Queue::tabla();

		return array_values(
			array_filter(
				(array) $GLOBALS['_wp_stores']['db_inserts'],
				static function ( $insert ) use ( $tabla ): bool {
					return isset( $insert['table'] ) && $tabla === $insert['table'];
				}
			)
		);
	}

	/**
	 * Una fila de la cola como la devolvería `$wpdb->get_results()`.
	 *
	 * @param int    $id       Id.
	 * @param int    $intentos Intentos ya hechos.
	 * @param string $estado   Estado de la fila.
	 * @return object
	 */
	private function fila( int $id, int $intentos, string $estado = 'pendiente' ): object {
		return (object) array(
			'id'              => $id,
			'created_at'      => '2026-12-12 10:00:00',
			'next_attempt_at' => '2026-12-12 10:01:00',
			'attempts'        => $intentos,
			'status'          => $estado,
			'recipients'      => wp_json_encode( array( 'socia@example.test' ) ),
			'subject'         => 'Alta de socia',
			'body'            => '<p>Bienvenida</p>',
			'headers'         => wp_json_encode( array() ),
			'attachments'     => wp_json_encode( array() ),
			'plugin'          => 'convoca-members',
			'template'        => 'alta_socia',
			'last_error'      => 'El servidor de correo rechazó el envío.',
		);
	}

	/**
	 * `listar()` filtra por estado y devuelve arrays, que es lo que consume la pantalla.
	 */
	public function test_listar_filtra_y_normaliza(): void {
		$GLOBALS['_wp_stores']['results'] = array( (object) array( 'id' => 5, 'status' => 'muerto' ) );

		$todas = Mail_Queue::listar( '', 10 );
		$this->assertIsArray( $todas[0], 'la pantalla recibe arrays, no objetos' );
		$this->assertSame( 5, $todas[0]['id'] );

		$muertas = Mail_Queue::listar( 'muerto', 10 );
		$this->assertCount( 1, $muertas );

		// Un estado inventado no filtra: cae en «todas», que es lo seguro (no esconde filas).
		$this->assertCount( 1, Mail_Queue::listar( 'estado-que-no-existe', 10 ) );
	}

	/**
	 * Contar con un estado que no existe devuelve 0 en vez de consultar a lo tonto.
	 */
	public function test_contar_ignora_estados_inventados(): void {
		$this->assertSame( 0, Mail_Queue::contar( 'inventado' ) );
		$this->assertSame( 0, Mail_Queue::contar( '' ) );
	}

	/**
	 * Reintentar o descartar sin id no toca la base.
	 */
	public function test_sin_id_no_se_toca_nada(): void {
		$this->assertFalse( Mail_Queue::reintentar( 0 ) );
		$this->assertFalse( Mail_Queue::descartar( 0 ) );
		$this->assertSame( array(), $GLOBALS['_wp_stores']['db_updates'] );
	}

	/**
	 * La pantalla se pinta entera: filtros, cabecera, la fila y sus botones.
	 *
	 * Es lo que se abre desde el aviso del panel, así que tiene que salir sin depender de nada más.
	 */
	public function test_la_pantalla_pinta_la_fila_con_sus_botones(): void {
		$GLOBALS['_wp_stores']['results'] = array( $this->fila( 21, 6, 'muerto' ) );

		$_GET = array( 'estado' => 'muerto' );

		ob_start();
		\Convoca\Core\Admin\Cola_De_Correo::render();
		$html = (string) ob_get_clean();

		unset( $_GET );

		$this->assertStringContainsString( 'Cola de correo', $html );
		$this->assertStringContainsString( 'socia@example.test', $html, 'los destinatarios, legibles' );
		$this->assertStringContainsString( 'Alta de socia', $html );
		$this->assertStringContainsString( 'Reintentar ahora', $html, 'una fila muerta se puede revivir' );
		$this->assertStringNotContainsString( 'Descartar', $html, 'y no se ofrece descartar lo ya muerto' );
	}

	/**
	 * Sin filas, la pantalla lo dice en vez de dejar una tabla vacía.
	 */
	public function test_la_pantalla_sin_filas_avisa(): void {
		$GLOBALS['_wp_stores']['results'] = array();

		ob_start();
		\Convoca\Core\Admin\Cola_De_Correo::render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'No hay correos en este estado', $html );
	}
}
