<?php

/**
 * Entrada de la importación y borrado masivo de registros.
 *
 * - `hash_equals()` con un array es un fatal en mitad de la importación (core#129).
 * - El borrado masivo de logs nunca se ejecutaba: el formulario era GET y el manejador espera POST
 *   con nonce (core#127).
 *
 * @package Convoca\Core\Tests
 */

namespace Convoca\Core\Tests;

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/includes/Utils.php';
require_once dirname( __DIR__, 2 ) . '/includes/Logger.php';

/**
 * Lo que se rompía con una entrada manipulada.
 */
final class EntradaManipuladaTest extends TestCase {

	/**
	 * Un token que llega como array no revienta la importación: se trata como inválido.
	 *
	 * Se llama al manejador **real**: con `hash_equals( $preview['token'], array )` esto era un
	 * `TypeError` fatal, no un `wp_die`.
	 */
	public function test_un_token_en_array_no_revienta(): void {
		if ( ! class_exists( 'Convoca\\Core\\Admin_Backup' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/Admin_Backup.php';
		}

		$GLOBALS['_wp_die_llamado'] = null;
		$GLOBALS['_wp_die_lanza']   = true;

		set_transient( 'convoca_import_preview_' . get_current_user_id(), array( 'sin' => 'token' ), 60 );
		$_POST['session_token'] = array( 'manipulado' );

		$respuesta = new \Convoca\Core\Admin_Backup();
		$metodo    = new \ReflectionMethod( $respuesta, 'handle_import_run' );

		try {
			$metodo->invoke( $respuesta );
			$this->fail( 'debería haber parado con wp_die' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'Token de sesión inválido', $e->getMessage() );
		} catch ( \TypeError $e ) {
			$this->fail( 'TypeError de hash_equals: ' . $e->getMessage() );
		} finally {
			unset( $_POST['session_token'] );
			$GLOBALS['_wp_die_lanza'] = false;
		}
	}

	/**
	 * Y un transient que no es un array tampoco.
	 */
	public function test_un_transient_que_no_es_array_no_revienta(): void {
		if ( ! class_exists( 'Convoca\\Core\\Admin_Backup' ) ) {
			require_once dirname( __DIR__, 2 ) . '/includes/Admin_Backup.php';
		}

		$GLOBALS['_wp_die_lanza'] = true;

		set_transient( 'convoca_import_preview_' . get_current_user_id(), 'no soy un array', 60 );
		$_POST['session_token'] = 'abc';

		$respuesta = new \Convoca\Core\Admin_Backup();
		$metodo    = new \ReflectionMethod( $respuesta, 'handle_import_run' );

		try {
			$metodo->invoke( $respuesta );
			$this->fail( 'debería haber parado con wp_die' );
		} catch ( \RuntimeException $e ) {
			$this->assertStringContainsString( 'Token de sesión inválido', $e->getMessage() );
		} finally {
			unset( $_POST['session_token'] );
			$GLOBALS['_wp_die_lanza'] = false;
		}
	}

	// ── #127 ───────────────────────────────────────────────────────────────────────────

	/**
	 * El formulario de la tabla de registros es POST y lleva el nonce del borrado masivo.
	 *
	 * Con `method="get"` el manejador —que comprueba `$_POST['log_ids']` y
	 * `check_admin_referer( 'bulk-logs' )`— no se ejecutaba nunca.
	 */
	public function test_el_formulario_de_logs_es_post_y_lleva_el_nonce(): void {
		$vista = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/admin-appearance.php' );

		$desde = (int) strpos( $vista, '$table->display()' );
		$this->assertGreaterThan( 0, $desde, 'la tabla de registros tiene que pintarse' );

		// El formulario que envuelve la tabla: se mira hacia atrás desde el display.
		$antes = substr( $vista, max( 0, $desde - 1200 ), 1200 );

		$this->assertStringContainsString( '<form method="post">', $antes, 'el formulario tiene que ser POST' );
		$this->assertStringContainsString( "wp_nonce_field( 'bulk-logs' )", $antes, 'y llevar el nonce del borrado' );
	}

	/**
	 * Y los filtros se conservan como campos ocultos, para no perder la vista al borrar.
	 */
	public function test_los_filtros_viajan_con_el_formulario(): void {
		$vista = (string) file_get_contents( dirname( __DIR__, 2 ) . '/includes/admin-appearance.php' );

		$this->assertStringContainsString( 'filter_level', $vista );
		$this->assertStringContainsString( 'type="hidden" name="%1$s"', $vista );
	}
}
