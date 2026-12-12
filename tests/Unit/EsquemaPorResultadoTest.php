<?php
/**
 * El esquema se comprueba por el resultado, no por el marcador (core#152).
 *
 * Lo que pasó de verdad, medido en la demo y en la tienda el 12/12/2026: `convoca_common_db_version`
 * en 1.5.0 y `convoca_mail_queue` **sin existir**. `maybe_upgrade()` ya no vuelve a mirar cuando el
 * marcador alcanza la versión, así que el fallo era permanente. Esta comprobación no cree al
 * marcador: pregunta si la tabla está.
 *
 * @package Convoca\Core\Tests
 */

namespace Convoca\Core\Tests;

use Convoca\Core\Common_Upgrade_Manager;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/includes/Utils.php';
require_once dirname( __DIR__, 2 ) . '/includes/Logger.php';
require_once dirname( __DIR__, 2 ) . '/includes/Upgrade_Manager.php';
require_once dirname( __DIR__, 2 ) . '/includes/Migration_History.php';
require_once dirname( __DIR__, 2 ) . '/includes/Installer.php';
require_once dirname( __DIR__, 2 ) . '/includes/Common_Upgrade_Manager.php';

/**
 * Comprobación de tablas.
 */
final class EsquemaPorResultadoTest extends TestCase {

	/**
	 * Estado global previo.
	 *
	 * @var array
	 */
	private array $previo = array();

	/**
	 * Prepara el caso.
	 */
	protected function setUp(): void {
		global $wpdb;

		$this->previo = $GLOBALS['_wp_stores'] ?? array();

		$GLOBALS['_wp_stores'] = array(
			'options'      => array(),
			'transients'   => array(),
			'queries'      => array(),
			'get_var_mapa' => array(),
		);

		$wpdb->prefix = 'wp_';
	}

	/**
	 * Devuelve el almacén a como estaba.
	 */
	protected function tearDown(): void {
		$GLOBALS['_wp_stores'] = $this->previo;
	}

	/**
	 * Las cinco tablas que crea `db_init()`.
	 */
	public function test_las_tablas_que_vigila_son_las_que_crea_db_init(): void {
		$tablas = Common_Upgrade_Manager::tablas();

		foreach ( array( 'convoca_logs', 'convoca_locks', 'convoca_mail_queue', 'convoca_plazas', 'convoca_plazas_objetos' ) as $esperada ) {
			$this->assertContains( 'wp_' . $esperada, $tablas, "Falta {$esperada} en la lista de tablas vigiladas." );
		}
	}

	/**
	 * Con una tabla ausente, la decisión es «falta esta y solo esta».
	 */
	public function test_detecta_la_tabla_que_falta(): void {
		// Catálogo de la base: todo menos la cola de correo, que es lo que se encontró en la demo.
		$GLOBALS['_wp_stores']['tablas'] = array(
			'wp_convoca_logs',
			'wp_convoca_locks',
			'wp_convoca_plazas',
			'wp_convoca_plazas_objetos',
		);

		$gestor = new Common_Upgrade_Manager();

		$faltan = $gestor->tablas_que_faltan();

		$this->assertContains(
			'wp_convoca_mail_queue',
			$faltan,
			'El marcador estaba en 1.5.0 y la tabla de la cola no existía (core#152).'
		);
		$this->assertNotContains( 'wp_convoca_logs', $faltan, 'Las que sí están no se tocan.' );
	}

	/**
	 * Con todas presentes, no falta ninguna.
	 */
	public function test_con_todas_las_tablas_no_falta_ninguna(): void {
		$GLOBALS['_wp_stores']['tablas'] = Common_Upgrade_Manager::tablas();

		$gestor = new Common_Upgrade_Manager();

		$this->assertSame( array(), $gestor->tablas_que_faltan() );
	}

	/**
	 * La comprobación no se repite en cada carga: queda marcada doce horas.
	 */
	public function test_la_comprobacion_queda_marcada(): void {
		$gestor = new Common_Upgrade_Manager();

		ob_start();
		$gestor->revisar_tablas();
		ob_end_clean();

		$this->assertNotEmpty(
			get_transient( 'convoca_esquema_comprobado' ),
			'Sin la marca, cada `admin_init` haría cinco SHOW TABLES.'
		);
	}

	/**
	 * Y si ya está marcada, no consulta nada.
	 */
	public function test_con_la_marca_puesta_no_consulta(): void {
		set_transient( 'convoca_esquema_comprobado', 1, 3600 );

		$GLOBALS['_wp_stores']['queries'] = array();

		$gestor = new Common_Upgrade_Manager();
		$gestor->revisar_tablas();

		$this->assertSame( array(), (array) $GLOBALS['_wp_stores']['queries'] );
	}
}
