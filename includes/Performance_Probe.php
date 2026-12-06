<?php
/**
 * Convoca Core — Performance Probe
 *
 * Profiler ligero de peticiones. Mide:
 *   - Número de consultas SQL y tiempo de las más lentas
 *   - Hooks lentos (do_action / apply_filters con duración > umbral)
 *   - Memoria y tiempo total de la petición
 *
 * Activar por petición: ?convoca_probe=1 (solo admins) o manualmente
 * con Performance_Probe::start().
 *
 * @package Convoca\Core
 */

namespace Convoca\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Performance profiler for Convoca requests.
 */
class Performance_Probe {

	/**
	 * Whether the probe is active.
	 *
	 * @var bool
	 */
	private static $active = false;

	/**
	 * Request start time.
	 *
	 * @var float
	 */
	private static $start = 0;

	/**
	 * Query timings collected.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private static $slow_queries = array();

	/**
	 * Init: auto-start on ?convoca_probe=1 for admins.
	 */
	public static function init(): void {
		if ( ! self::$active && isset( $_GET['convoca_probe'] ) && '1' === $_GET['convoca_probe'] && current_user_can( 'manage_options' ) ) {
			self::start();
			add_action( 'shutdown', array( __CLASS__, 'render' ), 999 );
		}
	}

	/**
	 * Start profiling.
	 */
	public static function start(): void {
		self::$active = true;
		self::$start  = microtime( true );

		// Contador de queries con tiempos (SAVEQUERIES habilitado).
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true );
		}

		// Hook de captura de queries lentas en shutdown.
		add_action( 'shutdown', array( __CLASS__, 'capture_slow_queries' ), 998 );

		/*
		 * Aquí se medían «hooks lentos» enganchándose a `all` con prioridad 0 y 999. No medía nada:
		 * `all` se dispara **dentro** de cada `do_action`, así que la entrada y la salida ocurren
		 * seguidas y la sección salía siempre vacía — dando a entender que no había hooks lentos.
		 * WordPress no ofrece forma pública de cronometrar un gancho entero, así que se retira en
		 * vez de dejar una métrica que miente (core#126).
		 */
	}

	/**
	 * Capture slow queries from the global $wpdb->queries.
	 */
	public static function capture_slow_queries(): void {
		global $wpdb;
		if ( ! self::$active || empty( $wpdb->queries ) ) {
			return;
		}
		foreach ( $wpdb->queries as $q ) {
			// Formato WP: [query, elapsed, caller] o [query, elapsed, caller, ...]
			$elapsed = isset( $q[1] ) ? (float) $q[1] : 0;
			if ( $elapsed >= 0.02 ) { // 20ms threshold
				$sql                  = isset( $q[0] ) ? (string) preg_replace( '/\s+/', ' ', (string) $q[0] ) : '?';
				$caller               = isset( $q[2] ) ? (string) $q[2] : '';
				self::$slow_queries[] = array(
					'sql'    => substr( $sql, 0, 120 ),
					'ms'     => round( $elapsed * 1000, 1 ),
					'caller' => $caller,
				);
			}
		}
	}

	/**
	 * Render the probe report (shutdown).
	 */
	public static function render(): void {
		if ( ! self::$active ) {
			return;
		}
		global $wpdb;
		$elapsed = microtime( true ) - self::$start;
		$mem     = memory_get_peak_usage( true ) / 1048576;

		echo "\n<!-- Convoca Performance Probe -->\n";
		echo '<pre style="background:#1e1e1e;color:#00ff88;padding:12px;font-size:11px;overflow:auto;max-height:400px;direction:ltr;text-align:left">';
		echo esc_html( "CONVOCA PERFORMANCE PROBE\n" );
		printf( esc_html( "Tiempo total: %.2fs | Memoria pico: %.1f MB | Queries: %d\n" ), (float) $elapsed, (float) $mem, (int) ( $wpdb->num_queries ?? 0 ) );
		echo "\n-- QUERIES LENTAS (>20ms) --\n";
		if ( empty( self::$slow_queries ) ) {
			echo "  (ninguna)\n";
		}
		foreach ( array_slice( self::$slow_queries, 0, 10 ) as $q ) {
			printf( esc_html( "  %.1fms  %s  [%s]\n" ), (float) $q['ms'], esc_html( (string) $q['sql'] ), esc_html( (string) $q['caller'] ) );
		}
		echo "</pre>\n";
		echo "<!-- /Convoca Performance Probe -->\n";
	}
}
