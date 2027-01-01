<?php
/**
 * Las dos pantallas del panel: el escritorio y el registro.
 *
 * Aquí lo que se prueba es lo que un administrador ve y lo que un formulario puede cambiar:
 *
 * - **permisos**: sin capacidad no se pinta nada, y el registro acepta dos capacidades distintas;
 * - **la retención de registros** sólo se guarda con su nonce, y se guarda saneada (números, no texto);
 * - **el botón de actualizar actualiza**: con `refresh` se salta la caché;
 * - **los filtros viajan**: al exportar se conservan el nivel, el contexto y las fechas.
 *
 * @package Convoca\Core\Tests
 */

namespace Convoca\Core\Tests;

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/includes/Utils.php';
require_once dirname( __DIR__, 2 ) . '/includes/Logger.php';
require_once dirname( __DIR__, 2 ) . '/includes/Features.php';
require_once dirname( __DIR__, 2 ) . '/includes/Admin_Analytics.php';
require_once dirname( __DIR__, 2 ) . '/includes/Admin_Logs_List.php';
require_once dirname( __DIR__, 2 ) . '/includes/admin-appearance.php';

if ( ! defined( 'CONVOCA_COMMON_VERSION' ) ) {
	define( 'CONVOCA_COMMON_VERSION', '2.0.0' );
}
if ( ! defined( 'CONVOCA_COMMON_URL' ) ) {
	define( 'CONVOCA_COMMON_URL', 'https://example.test/plugin/' );
}
if ( ! defined( 'CONVOCA_IMAGES_URL' ) ) {
	define( 'CONVOCA_IMAGES_URL', 'https://example.test/img/' );
}

/**
 * Pantallas del panel.
 */
final class AdminPagesTest extends TestCase {

	/**
	 * Prepara el caso.
	 */
	protected function setUp(): void {
		// Se limpia también el nonce y la acción de cualquier prueba anterior: `Admin_Logs_List::process_bulk_action()`
		// los mira, y con `nonces_validos` declarado un `_wpnonce` residual mataba esta prueba según el orden.
		unset(
			$_GET['refresh'],
			$_POST['convoca_log_retention_save'],
			$_POST['retention_info'],
			$_POST['retention_warning'],
			$_POST['retention_error'],
			$_POST['_wpnonce'],
			$_POST['log_ids'],
			$_REQUEST['action'],
			$_REQUEST['action2'],
			$_REQUEST['_wpnonce']
		);
		foreach ( array( 'filter_context', 'filter_level', 'filter_date_from', 'filter_date_to', 's', 'paged' ) as $f ) {
			unset( $_GET[ $f ] );
		}
		$GLOBALS['_wp_stores'] = array(
			'options'         => array( 'admin_email' => 'junta@example.test' ),
			'post_meta'       => array(),
			'transients'      => array(),
			'posts'           => array(),
			'usuarios'        => array(),
			'db_inserts'      => array(),
			'queries'         => array(),
			'db_reads'        => array(),
			'get_var_mapa'    => array(),
			'get_row_mapa'    => array(),
			'scripts'         => array(),
			'enqueues'        => array(),
			'nonces_validos'  => array( 'bueno' ),
		);
		$GLOBALS['_test_caps']    = array();
		$GLOBALS['_wp_die_lanza'] = true;
	}

	/**
	 * Pinta una pantalla y devuelve su HTML.
	 *
	 * @param callable $pantalla Función que pinta.
	 * @return string
	 */
	private function pintar( callable $pantalla ): string {
		ob_start();
		try {
			$pantalla();
		} finally {
			$html = (string) ob_get_clean();
		}

		return $html;
	}

	/**
	 * El escritorio exige ver informes.
	 */
	public function test_el_escritorio_sin_permiso_muere(): void {
		$GLOBALS['_test_caps'] = array( 'manage_options' => false, 'view_reports' => false );

		$this->expectException( \RuntimeException::class );
		\Convoca\Core\convoca_dashboard_page();
	}

	/**
	 * Con permiso, el escritorio enseña sus tarjetas y carga su gráfico.
	 */
	public function test_el_escritorio_pinta(): void {
		$html = $this->pintar( 'Convoca\Core\convoca_dashboard_page' );

		$this->assertStringContainsString( 'Socios activos', $html );
		$this->assertStringContainsString( 'Altas este mes', $html );
		$this->assertStringContainsString( 'conv-members', $html, 'con enlace a socios' );
		$this->assertArrayHasKey( 'chart-js', $GLOBALS['_wp_stores']['scripts'], 'y con Chart.js encolado' );
	}

	/**
	 * **El botón de actualizar actualiza**: con la caché caliente, `refresh` vuelve a consultar la base.
	 */
	public function test_el_boton_de_actualizar_se_salta_la_cache(): void {
		$this->pintar( 'Convoca\Core\convoca_dashboard_page' );
		$lecturas = count( $GLOBALS['_wp_stores']['db_reads'] );
		$GLOBALS['_wp_stores']['db_reads'] = array();

		$this->pintar( 'Convoca\Core\convoca_dashboard_page' );
		$this->assertSame( array(), $GLOBALS['_wp_stores']['db_reads'], 'sin refresh, tira de caché' );

		$_GET['refresh'] = '1';
		$this->pintar( 'Convoca\Core\convoca_dashboard_page' );
		$this->assertGreaterThan( 0, count( $GLOBALS['_wp_stores']['db_reads'] ), 'con refresh, consulta de nuevo' );
		$this->assertGreaterThan( 0, $lecturas );
	}

	/**
	 * El registro exige una capacidad propia **o** `manage_options`.
	 */
	public function test_el_registro_sin_permiso_muere(): void {
		$GLOBALS['_test_caps'] = array(
			'manage_convoca_logs' => false,
			'manage_options'      => false,
		);

		$this->expectException( \RuntimeException::class );
		\Convoca\Core\convoca_logs_page();
	}

	/**
	 * Y con la capacidad propia entra, sin necesidad de ser administrador total.
	 */
	public function test_el_registro_entra_con_su_capacidad(): void {
		$GLOBALS['_test_caps'] = array(
			'manage_convoca_logs' => true,
			'manage_options'      => false,
		);

		$html = $this->pintar( 'Convoca\Core\convoca_logs_page' );

		$this->assertNotSame( '', $html, 'la pantalla se pinta' );
	}

	/**
	 * La pantalla de Registros pinta la tabla de verdad (regresión #181): el `display()` va
	 * dentro de PHP y envuelto en `.convoca-logs`. Sin `<?php`, la plantilla imprimía el código
	 * como texto y la tabla, los filtros y el modal se quedaban sin contenido.
	 */
	public function test_el_registro_pinta_la_tabla_y_no_el_codigo_php(): void {
		$GLOBALS['_test_caps'] = array( 'manage_convoca_logs' => true );

		$html = $this->pintar( 'Convoca\\Core\\convoca_logs_page' );

		$this->assertStringContainsString( 'La vista de logs requiere el panel de administración.', $html, 'display() se ejecuta dentro de PHP' );
		$this->assertStringNotContainsString( '$table->display();', $html, 'el código PHP no se imprime como texto' );
		$this->assertMatchesRegularExpression( '/<div class="convoca-logs">\s*<div class="notice notice-warning">/', $html, 'la salida de la tabla va dentro de su contenedor' );
	}

	/**
	 * **La retención se guarda saneada**, no como texto: son días, no comentarios.
	 */
	public function test_la_retencion_se_guarda_saneada(): void {
		$GLOBALS['_test_caps'] = array( 'manage_convoca_logs' => true );
		$_POST['convoca_log_retention_save'] = '1';
		$_POST['_wpnonce']                   = 'bueno';
		$_POST['retention_info']             = '7abc';
		$_POST['retention_warning']          = '15';
		$_POST['retention_error']            = '60<script>';

		$this->pintar( 'Convoca\Core\convoca_logs_page' );

		$this->assertSame(
			array( 'info' => 7, 'warning' => 15, 'error' => 60 ),
			$GLOBALS['_wp_stores']['options']['convoca_log_retention_days'] ?? null
		);
	}

	/**
	 * Con la marca del formulario pero **nonce inválido**, tampoco: el nonce no es decorativo.
	 */
	public function test_la_retencion_exige_nonce(): void {
		$GLOBALS['_test_caps'] = array( 'manage_convoca_logs' => true );
		$GLOBALS['_wp_stores']['nonces_validos'] = array( 'bueno' );
		$_POST['convoca_log_retention_save'] = '1';
		$_POST['_wpnonce']                   = 'malo';
		$_POST['retention_info']             = '7';

		try {
			$this->pintar( 'Convoca\Core\convoca_logs_page' );
		} catch ( \RuntimeException $e ) {
			// El arnés mata como `wp_die`; lo que importa es que no se guardó.
		}

		$this->assertArrayNotHasKey( 'convoca_log_retention_days', $GLOBALS['_wp_stores']['options'] );
	}

	/**
	 * Sin la marca del formulario no se guarda nada: abrir la pantalla no cambia la retención.
	 */
	public function test_sin_formulario_no_se_guarda_la_retencion(): void {
		$GLOBALS['_test_caps'] = array( 'manage_convoca_logs' => true );

		$this->pintar( 'Convoca\Core\convoca_logs_page' );

		$this->assertArrayNotHasKey( 'convoca_log_retention_days', $GLOBALS['_wp_stores']['options'] );
	}


	/**
	 * La exportación de registros va por tandas: no carga la tabla entera en memoria (core#116).
	 */
	public function test_la_exportacion_de_registros_va_por_tandas(): void {
		$fuente = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/admin-appearance.php' );

		$this->assertStringContainsString( 'LIMIT %d OFFSET %d', $fuente, 'consulta por tandas' );
		$this->assertMatchesRegularExpression( '/while \( count\( \$filas \) === \$tanda \)/', $fuente, 'hasta agotar' );
		$this->assertStringNotContainsString( 'echo convoca_logs_csv( ', $fuente, 'sin volcar el CSV entero de golpe' );
	}

	/** La fila del CSV usa la misma neutralización, en streaming. */
	public function test_la_fila_del_csv_neutraliza_igual(): void {
		$fila = \Convoca\Core\convoca_logs_csv_fila(
			array(
				'created_at' => '2026-01-01 10:00:00',
				'level'      => 'info',
				'context'    => 'Prueba, con coma',
				'message'    => '=SUM(1+1)',
				'user_id'    => 1,
				'object_id'  => 2,
			)
		);

		$this->assertStringEndsWith( "\r\n", $fila );
		$this->assertStringContainsString( "'=SUM(1+1)", $fila, 'fórmula neutralizada' );
		$this->assertStringContainsString( '"Prueba, con coma"', $fila, 'y comas entrecomilladas' );
	}

	/** El CSV de registros neutraliza fórmulas y conserva el BOM. */
	public function test_el_csv_de_registros_neutraliza_formulas(): void {
		$csv = \Convoca\Core\convoca_logs_csv(
			array(
				array(
					'created_at' => '2026-01-01 10:00:00',
					'level'      => 'info',
					'context'    => 'Prueba',
					'message'    => '=SUM(1+1)',
					'user_id'    => 1,
					'object_id'  => 2,
				),
			)
		);

		$this->assertStringStartsWith( "\xEF\xBB\xBF", $csv, 'BOM para Excel' );
		$this->assertStringContainsString( "'=SUM(1+1)", $csv, 'la fórmula va neutralizada' );
	}

	/**
	 * Al exportar se conservan los filtros: si no, se descarga «todo» creyendo que es «lo filtrado».
	 */
	public function test_la_exportacion_conserva_los_filtros(): void {
		$GLOBALS['_test_caps'] = array( 'manage_convoca_logs' => true );
		$_GET['filter_level']      = 'error';
		$_GET['filter_context']    = 'Common/Security';
		$_GET['filter_date_from']  = '2026-10-01';
		$_GET['s']                 = 'acceso';

		$html = $this->pintar( 'Convoca\Core\convoca_logs_page' );

		$this->assertStringContainsString( 'convoca_export_logs_csv', $html, 'hay enlace de exportación' );
		$this->assertStringContainsString( 'filter_level=error', $html );
		$this->assertStringContainsString( 'filter_date_from=2026-10-01', $html );
		$this->assertStringContainsString( 's=acceso', $html );
	}

	/**
	 * Guardar la retención deja aviso visible (issue #174).
	 */
	public function test_guardar_retencion_deja_aviso(): void {
		$GLOBALS['_test_caps'] = array( 'manage_convoca_logs' => true );
		$_POST['convoca_log_retention_save'] = '1';
		$_POST['_wpnonce']                   = 'bueno';
		$_POST['retention_info']             = '14';
		$_POST['retention_warning']          = '30';
		$_POST['retention_error']            = '90';

		$html = $this->pintar( 'Convoca\\Core\\convoca_logs_page' );

		unset( $_POST['convoca_log_retention_save'], $_POST['_wpnonce'], $_POST['retention_info'], $_POST['retention_warning'], $_POST['retention_error'] );
		$this->assertStringContainsString( 'Retención guardada.', $html );
	}

	/**
	 * El modal de detalle es un diálogo modal con nombre, cierre con Escape, foco atrapado y
	 * devuelto al disparador (issue #165).
	 */
	public function test_el_modal_de_detalle_es_un_dialogo_accesible(): void {
		$GLOBALS['_test_caps'] = array( 'manage_convoca_logs' => true );

		$html = $this->pintar( 'Convoca\\Core\\convoca_logs_page' );

		$this->assertStringContainsString( 'role="dialog"', $html );
		$this->assertStringContainsString( 'aria-modal="true"', $html );
		$this->assertStringContainsString( 'aria-labelledby="conv-log-modal-title"', $html );
		$this->assertStringContainsString( 'id="conv-log-modal-title"', $html, 'el nombre accesible apunta al título' );
		$this->assertStringContainsString( 'id="conv-log-modal-close"', $html );
		// El manejador de teclado: Escape cierra, Tab atrapa el foco y se devuelve al disparador.
		$this->assertStringContainsString( "e.key === 'Escape'", $html );
		$this->assertStringContainsString( "e.key === 'Tab'", $html );
		$this->assertStringContainsString( 'disparador.focus()', $html );
		$this->assertStringNotContainsString( 'onclick="this.style.display=\'none\'"', $html, 'sin onclick inline en el fondo' );
	}

	/**
	 * Enviar «Filtrar» (formulario POST) redirige a la misma pantalla con los filtros en la URL
	 * (issue #163), y la redirección va en `admin_init` —antes de que WordPress imprima las
	 * cabeceras—: desde el render callback `wp_safe_redirect()` fallaba con «headers already
	 * sent» y el `exit` dejaba la pantalla en blanco (core#163, ronda 3).
	 */
	public function test_enviar_filtros_redirige_con_los_filtros_en_la_url(): void {
		\Convoca\Core\convoca_logs_enganchar_redireccion();
		$this->assertContains(
			'Convoca\\Core\\convoca_logs_redirigir_filtros',
			(array) ( $GLOBALS['_wp_hooks']['admin_init'] ?? array() ),
			'la redirección de filtros se engancha en admin_init, antes de las cabeceras'
		);
		$fuente = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/admin-appearance.php' );
		$this->assertMatchesRegularExpression(
			'/^convoca_logs_enganchar_redireccion\(\);$/m',
			$fuente,
			'y se llama al cargar el fichero: si se quita, en WordPress no se engancha nada'
		);

		$GLOBALS['_test_caps']     = array( 'manage_convoca_logs' => true );
		$GLOBALS['_wp_redirects']  = array();
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_GET['page']              = 'conv-logs-central';
		$_POST                     = array(
			'page'             => 'conv-logs-central',
			'filter_action'    => 'Filtrar',
			'filter_level'     => 'error',
			'filter_context'   => 'Core/Lock',
			'filter_date_from' => '2026-12-01',
			'filter_date_to'   => '2026-12-31',
			's'                => 'acceso',
			'action'           => '-1',
		);

		try {
			\Convoca\Core\convoca_logs_redirigir_filtros();
			$this->fail( 'tenía que redirigir a la URL con los filtros' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'wp_safe_redirect', $e->getMessage() );
		} finally {
			unset( $_SERVER['REQUEST_METHOD'], $_GET['page'] );
			$_POST = array();
		}

		$url = (string) ( $GLOBALS['_wp_redirects'][0]['url'] ?? '' );
		$this->assertStringContainsString( 'page=conv-logs-central', $url );
		$this->assertStringContainsString( 'filter_level=error', $url );
		$this->assertStringContainsString( 'filter_context=Core%2FLock', $url );
		$this->assertStringContainsString( 'filter_date_from=2026-12-01', $url );
		$this->assertStringContainsString( 'filter_date_to=2026-12-31', $url );
		$this->assertStringContainsString( 's=acceso', $url );
	}

	/**
	 * El render de Registros no redirige aunque el POST traiga filtros: a esas alturas las
	 * cabeceras ya están enviadas y era justo lo que dejaba la pantalla en blanco (core#163).
	 */
	public function test_la_pantalla_de_registros_no_redirige_durante_el_render(): void {
		$GLOBALS['_test_caps']    = array( 'manage_convoca_logs' => true );
		$GLOBALS['_wp_redirects'] = array();
		$_GET['page']             = 'conv-logs-central';
		$_POST                    = array(
			'page'          => 'conv-logs-central',
			'filter_action' => 'Filtrar',
			'filter_level'  => 'error',
			'action'        => '-1',
		);

		try {
			$html = $this->pintar( 'Convoca\\Core\\convoca_logs_page' );
		} finally {
			unset( $_GET['page'] );
			$_POST = array();
		}

		$this->assertSame( array(), $GLOBALS['_wp_redirects'], 'el render no intenta redirigir con las cabeceras enviadas' );
		$this->assertStringContainsString( 'convoca-logs', $html, 'y la pantalla se pinta entera' );
	}

	/**
	 * La redirección de filtros solo actúa en Registros y con permiso: en otra pantalla no
	 * hace nada, y el borrado masivo o guardar la retención siguen su curso sin redirigir.
	 */
	public function test_la_redireccion_de_filtros_solo_actua_en_registros(): void {
		$GLOBALS['_test_caps']    = array( 'manage_convoca_logs' => true );
		$GLOBALS['_wp_redirects'] = array();
		$_POST                    = array(
			'filter_action' => 'Filtrar',
			'filter_level'  => 'error',
			's'             => 'acceso',
			'action'        => '-1',
		);

		try {
			$_GET['page'] = 'conv-dashboard';
			\Convoca\Core\convoca_logs_redirigir_filtros();
			$this->assertSame( array(), $GLOBALS['_wp_redirects'], 'otra pantalla no redirige' );

			$_GET['page']      = 'conv-logs-central';
			$GLOBALS['_test_caps'] = array(
				'manage_convoca_logs' => false,
				'manage_options'      => false,
			);
			\Convoca\Core\convoca_logs_redirigir_filtros();
			$this->assertSame( array(), $GLOBALS['_wp_redirects'], 'sin permiso no redirige: la pantalla niega el acceso' );

			$GLOBALS['_test_caps'] = array( 'manage_convoca_logs' => true );
			$_POST['action']       = 'delete';
			$_POST['log_ids']      = array( '5' );
			\Convoca\Core\convoca_logs_redirigir_filtros();
			$this->assertSame( array(), $GLOBALS['_wp_redirects'], 'el borrado masivo no redirige' );

			$_POST = array(
				'convoca_log_retention_save' => '1',
				'retention_info'             => '7',
			);
			\Convoca\Core\convoca_logs_redirigir_filtros();
			$this->assertSame( array(), $GLOBALS['_wp_redirects'], 'guardar la retención no redirige' );
		} finally {
			unset( $_GET['page'] );
			$_POST = array();
		}
	}

	/**
	 * Buscar también es un envío de filtros (campo `s`), pero una acción en bloque no: el
	 * borrado masivo conserva sus casillas marcadas y no se redirige.
	 */
	public function test_el_borrado_masivo_no_se_confunde_con_los_filtros(): void {
		$_POST = array( 'filter_action' => 'Filtrar', 'action' => '-1' );
		$this->assertTrue( \Convoca\Core\convoca_logs_es_envio_de_filtros(), 'filtrar redirige' );

		$_POST = array( 's' => 'acceso' );
		$this->assertTrue( \Convoca\Core\convoca_logs_es_envio_de_filtros(), 'buscar redirige' );

		$_POST = array( 'action' => 'delete', 'log_ids' => array( '5' ), 's' => 'acceso' );
		$this->assertFalse( \Convoca\Core\convoca_logs_es_envio_de_filtros(), 'borrar no redirige' );

		$_POST = array( 'action' => 'purge_30', 'filter_level' => 'error', 's' => 'acceso' );
		$this->assertFalse( \Convoca\Core\convoca_logs_es_envio_de_filtros(), 'purgar no redirige' );

		$_POST = array( 'convoca_log_retention_save' => '1', 'retention_info' => '7' );
		$this->assertFalse( \Convoca\Core\convoca_logs_es_envio_de_filtros(), 'guardar retención no es filtrar' );

		$_POST = array();
	}
}
