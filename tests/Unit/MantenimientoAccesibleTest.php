<?php
/**
 * Pantallas de mantenimiento: etiquetas, avisos y jerarquía (core#179).
 *
 * Estas pantallas son de uso poco frecuente (copia de seguridad, cola de correo, asistente,
 * desinstalación, notificaciones) y por eso nadie las mira hasta el día que hacen falta. Lo que
 * se fija aquí es lo que el análisis UX (U18) vio en el código: campos sin nombre accesible,
 * avisos que no dicen qué pasó, acciones destructivas sin confirmación y pasos del asistente
 * que solo se distinguen por color.
 *
 * @package Convoca\Core\Tests
 */

namespace Convoca\Core\Tests;

use Convoca\Core\Admin\Cola_De_Correo;
use Convoca\Core\Admin_Backup;
use Convoca\Core\Admin_Setup_Wizard;
use Convoca\Core\Notifications;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/includes/Utils.php';
require_once dirname( __DIR__, 2 ) . '/includes/Logger.php';
require_once dirname( __DIR__, 2 ) . '/includes/Features.php';
require_once dirname( __DIR__, 2 ) . '/includes/Backups.php';
require_once dirname( __DIR__, 2 ) . '/includes/Cifrado.php';
require_once dirname( __DIR__, 2 ) . '/includes/Opciones_Cifradas.php';
require_once dirname( __DIR__, 2 ) . '/includes/Admin_Backup.php';
require_once dirname( __DIR__, 2 ) . '/includes/Admin_Setup_Wizard.php';
require_once dirname( __DIR__, 2 ) . '/includes/Uninstall_Settings.php';
require_once dirname( __DIR__, 2 ) . '/includes/Notifications.php';
require_once dirname( __DIR__, 2 ) . '/includes/Admin/Cola_De_Correo.php';
require_once dirname( __DIR__, 2 ) . '/includes/admin-global-menu.php';

if ( ! defined( 'CONVOCA_IMAGES_URL' ) ) {
	define( 'CONVOCA_IMAGES_URL', 'https://example.test/img/' );
}
if ( ! defined( 'CONVOCA_COMMON_URL' ) ) {
	define( 'CONVOCA_COMMON_URL', 'https://example.test/convoca-core/' );
}
if ( ! defined( 'CONVOCA_COMMON_VERSION' ) ) {
	define( 'CONVOCA_COMMON_VERSION', '2.6.7' );
}

/**
 * Pantallas de mantenimiento.
 */
final class MantenimientoAccesibleTest extends TestCase {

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
		$this->previo            = $GLOBALS['_wp_stores'] ?? array();
		$GLOBALS['_wp_filters']  = array();
		$GLOBALS['_wp_hooks']    = array();
		$GLOBALS['_wp_stores']   = array(
			'options'      => array(),
			'transients'   => array( 'convoca_logger_table_exists' => 1 ),
			'post_meta'    => array(),
			'posts'        => array(),
			'user_meta'    => array(),
			'usuarios'     => array(),
			'queries'      => array(),
			'db_inserts'   => array(),
			'db_updates'   => array(),
			'db_deletes'   => array(),
			'results'      => array(),
			'get_var_mapa' => array(),
		);
		$GLOBALS['_test_caps']   = array( 'manage_options' => true, 'common_manage_backup' => true );
		$GLOBALS['_test_user_id'] = 1;
		$_GET                    = array();
		$_POST                   = array();
	}

	/**
	 * Devuelve el almacén a como estaba.
	 */
	protected function tearDown(): void {
		$GLOBALS['_wp_stores'] = $this->previo;
		unset( $GLOBALS['_test_caps'], $GLOBALS['_test_user_id'] );
		$_GET  = array();
		$_POST = array();
	}

	/**
	 * Captura la salida de una función que pinta.
	 *
	 * @param callable $fn Pintado.
	 * @return string
	 */
	private function pinta( callable $fn ): string {
		ob_start();
		try {
			$fn();
		} finally {
			$html = (string) ob_get_clean();
		}

		return $html;
	}

	/**
	 * Copia de seguridad: el fichero tiene etiqueta y las casillas de la vista previa, nombre.
	 */
	public function test_copia_de_seguridad_con_etiquetas_y_scope(): void {
		$backup = new Admin_Backup();

		$html = $this->pinta( array( $backup, 'render' ) );
		$this->assertStringContainsString( '<label for="convoca-backup-zip"', $html, 'la entrada de fichero tiene etiqueta' );
		$this->assertStringContainsString( 'id="convoca-backup-zip"', $html );
		$this->assertStringContainsString( 'style="margin:5px 0 0;color:#50575e;"', $html, 'el subtítulo usa el token con contraste (issue #179)' );
		$this->assertStringNotContainsString( 'color:#64748b', $html, 'no queda el gris de 4,18:1 sobre #f0f0f0' );
		$this->assertStringContainsString( 'class="conv-backup-grid"', $html, 'la rejilla tiene clase para encoger a 320' );

		$GLOBALS['_wp_stores']['transients'][ 'convoca_import_preview_' . get_current_user_id() ] = array(
			'token'    => 'tok',
			'entities' => array(
				'miembros' => array( 'label' => 'Miembros / Socios', 'count' => 2 ),
			),
		);

		$html = $this->pinta( array( $backup, 'render' ) );
		$this->assertStringContainsString( 'aria-label="Seleccionar todas las entidades"', $html, 'la casilla de seleccionar todo tiene nombre' );
		$this->assertStringContainsString( 'aria-label="Incluir Miembros / Socios"', $html, 'cada entidad dice cuál incluye' );
		$this->assertStringContainsString( '<th scope="col"', $html, 'las cabeceras llevan scope' );
	}

	/**
	 * Cola de correo: el aviso dice qué correo y qué pasó, el estado sale en castellano,
	 * las cabeceras llevan scope y descartar pide confirmación.
	 */
	public function test_cola_de_correo_avisa_con_detalle_y_pide_confirmacion(): void {
		$GLOBALS['_wp_stores']['results'] = array(
			(object) array(
				'id'              => 21,
				'created_at'      => '2027-01-01 10:00:00',
				'next_attempt_at' => '2027-01-01 10:01:00',
				'attempts'        => 1,
				'status'          => 'pendiente',
				'recipients'      => wp_json_encode( array( 'socia@example.test' ) ),
				'subject'         => 'Alta de socia',
				'plugin'          => 'convoca-members',
				'template'        => 'alta_socia',
				'last_error'      => 'Rechazado.',
			),
		);
		$_GET = array(
			'hecho'     => '1',
			'operacion' => 'reintentar',
			'fila'      => '21',
		);

		$html = $this->pinta( array( Cola_De_Correo::class, 'render' ) );

		$this->assertStringContainsString( 'Correo #21 devuelto a la cola para reintentarlo.', $html );
		$this->assertStringContainsString( '¿Descartar este correo?', $html, 'descartar pide confirmación' );
		$this->assertStringContainsString( 'Pendiente', $html, 'el estado sale en castellano' );
		$this->assertStringNotContainsString( '>pendiente<', $html, 'no se pinta el valor crudo de la base' );
		$this->assertStringContainsString( '<th scope="col">', $html, 'cabeceras con scope' );

		$_GET = array(
			'hecho'     => '0',
			'operacion' => 'descartar',
			'fila'      => '21',
		);

		$html = $this->pinta( array( Cola_De_Correo::class, 'render' ) );
		$this->assertStringContainsString( 'No se pudo descartar el correo #21.', $html );
	}

	/**
	 * Asistente: los pasos dicen su estado en texto (no solo por color) y el enlace de
	 * omitir tiene contraste.
	 */
	public function test_asistente_pasos_con_texto_y_omitir_legible(): void {
		$wizard  = new Admin_Setup_Wizard();
		$reflejo = new \ReflectionMethod( Admin_Setup_Wizard::class, 'render_steps' );

		$pasos = $this->pinta(
			static function () use ( $reflejo, $wizard ): void {
				$reflejo->invoke( $wizard, 2 );
			}
		);

		$this->assertStringContainsString( 'Paso Infraestructura: completado', $pasos );
		$this->assertStringContainsString( 'Paso Páginas: paso actual', $pasos );
		$this->assertStringContainsString( 'Paso Membresía: pendiente', $pasos );
		$this->assertStringContainsString( 'aria-current="step"', $pasos, 'el paso actual se marca para lector de pantalla' );
		$this->assertStringContainsString( 'background:#047857', $pasos, 'completado con verde AA' );
		$this->assertStringContainsString( 'background:#1d4ed8', $pasos, 'paso actual con azul AA' );
		$this->assertStringContainsString( 'background:#475569', $pasos, 'pendiente con gris AA, sin opacidad' );
		$this->assertStringNotContainsString( '#94a3b8', $pasos, 'fuera el gris al 50% de 1,94:1' );
		$this->assertStringNotContainsString( 'opacity:0.5', $pasos, 'la opacidad bajaba el contraste real' );
		$this->assertStringContainsString( 'class="conv-wizard-step-label"', $pasos, 'etiqueta que parte en varias líneas a 320' );

		$_GET['step'] = '1';
		$html         = $this->pinta( array( $wizard, 'render' ) );
		unset( $_GET['step'] );

		$this->assertStringContainsString( 'color:#475569;text-decoration:underline', $html, 'el enlace de omitir cumple contraste y va subrayado' );
		$this->assertStringNotContainsString( 'color:#94a3b8;text-decoration:none', $html, 'no queda el gris claro sin subrayado' );
	}

	/**
	 * Desinstalación: al guardar se avisa, y el aviso no se queda pegado a la siguiente visita.
	 */
	public function test_desinstalacion_avisa_al_guardar(): void {
		$_POST['convoca_uninstall_nonce']     = 'vale';
		$_POST['convoca_uninstall_keep_data'] = '1';

		\Convoca\Core\convoca_maybe_save_uninstall_settings();
		$_POST = array();

		$html = $this->pinta( '\Convoca\Core\convoca_uninstall_settings_page' );
		$this->assertStringContainsString( 'Ajuste de desinstalación guardado.', $html, 'guardar da acuse' );

		$html = $this->pinta( '\Convoca\Core\convoca_uninstall_settings_page' );
		$this->assertStringNotContainsString( 'Ajuste de desinstalación guardado.', $html, 'el aviso es de una sola vez' );
	}

	/**
	 * Notificaciones: la columna Tipo lleva texto además del emoji y las cabeceras, scope.
	 */
	public function test_notificaciones_con_tipo_en_texto_y_scope(): void {
		$GLOBALS['_wp_stores']['user_meta'][1][ Notifications::META_KEY ] = array(
			array(
				'id'    => 'a',
				'type'  => 'warning',
				'title' => 'Tu cuota vence pronto',
				'url'   => 'https://example.test/mi-area',
				'time'  => '2027-01-01 10:00:00',
				'read'  => false,
			),
			array(
				'id'    => 'b',
				'type'  => 'info',
				'title' => 'Alta completada',
				'url'   => 'https://example.test/mi-area',
				'time'  => '2027-01-01 09:00:00',
				'read'  => true,
			),
		);

		$html = $this->pinta( '\Convoca\Core\convoca_notifications_page' );

		$this->assertStringContainsString( 'Aviso', $html, 'el tipo se lee, no es solo un emoji' );
		$this->assertStringContainsString( '<span aria-hidden="true">', $html, 'el emoji va oculto para lector de pantalla, con su texto al lado' );
		$this->assertStringContainsString( '<th scope="col">', $html, 'cabeceras con scope' );
		$this->assertStringContainsString( 'Tu cuota vence pronto', $html );
		$this->assertStringContainsString( 'color:#b32d2e', $html, 'No leída con rojo AA sobre #f6f7f7' );
		$this->assertStringContainsString( 'color:#0a7c3f', $html, 'Leída con verde AA sobre #f6f7f7' );
		$this->assertStringNotContainsString( '#d63638', $html, 'fuera el rojo de 4,40:1' );
		$this->assertStringNotContainsString( '#46b450', $html, 'fuera el verde de 2,48:1' );
	}

	/**
	 * Los colores nuevos cumplen AA en sus fondos (issue #179).
	 */
	public function test_los_contrastes_de_mantenimiento_cumplen_aa(): void {
		$this->assertGreaterThanOrEqual( 4.5, $this->ratio( '#50575e', '#f0f0f0' ), 'subtítulo de Copia de Seguridad' );
		$this->assertGreaterThanOrEqual( 4.5, $this->ratio( '#b32d2e', '#f6f7f7' ), 'No leída en Notificaciones' );
		$this->assertGreaterThanOrEqual( 4.5, $this->ratio( '#0a7c3f', '#f6f7f7' ), 'Leída en Notificaciones' );
		foreach ( array( '#475569', '#047857', '#1d4ed8' ) as $color ) {
			$this->assertGreaterThanOrEqual( 4.5, $this->ratio( '#ffffff', $color ), "número de paso sobre {$color}" );
			$this->assertGreaterThanOrEqual( 4.5, $this->ratio( $color, '#f8fafc' ), "texto de paso {$color} sobre #f8fafc" );
		}
		$this->assertGreaterThanOrEqual( 4.5, $this->ratio( '#1e293b', '#f8fafc' ), 'etiqueta del paso actual' );
	}

	/** Luminancia relativa según WCAG 2.x. */
	private function luminancia( string $hex ): float {
		$hex = ltrim( $hex, '#' );
		$c   = array();
		foreach ( array( 0, 2, 4 ) as $i ) {
			$v   = hexdec( substr( $hex, $i, 2 ) ) / 255;
			$c[] = $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
		}

		return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
	}

	/** Contraste entre dos colores. */
	private function ratio( string $a, string $b ): float {
		$la = $this->luminancia( $a );
		$lb = $this->luminancia( $b );

		return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
	}
}
