<?php

/**
 * Convoca Core
 *
 * @package    Convoca\Core
 * @subpackage Includes
 *
 * @copyright  Copyright (C) 2026 Jose Carlos Nieto Ramos
 * @license    GPL-2.0-or-later
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 */

/**
 * Admin Analytics — panel de control unificado con gráficas.
 *
 * Proporciona datos agregados de todos los plugins del ecosistema
 * (miembros, inscripciones, pagos, turnos) y helpers para generar
 * gráficas Chart.js.
 *
 * @package Convoca\Core
 */

namespace Convoca\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin_Analytics {

	/** Cache TTL (seconds). */
	const CACHE_TTL = 300;

	/** Metric groups (used for partial invalidation). */
	const CACHE_PREFIX = 'convoca_analytics_';

	/**
	 * Estados de post "vivos": los que lista un panel de administración.
	 *
	 * Es lo que significa `any` en WP_Query: quedan fuera `trash`, `auto-draft` e `inherit`. Un
	 * contador que filtra solo `publish` y un listado que enseña `any` no cuadran nunca — la fila
	 * se ve y el número dice cero. Coincide con `Admin_List::ESTADOS_LISTADOS` (members) y
	 * `Admin_Turnos_List::ESTADOS_LISTADOS` (shifts).
	 *
	 * @var string[]
	 */
	const ESTADOS_VIVOS = array( 'publish', 'pending', 'draft', 'private', 'future' );

	/**
	 * Get all metrics aggregated across plugins.
	 *
	 * @param bool $force_refresh Skip transient cache.
	 * @return array<string, mixed>
	 */
	public static function get_all( bool $force_refresh = false ): array {
		$cache_key = self::CACHE_PREFIX . 'all';
		if ( ! $force_refresh ) {
			$data = get_transient( $cache_key );
			if ( false !== $data ) {
				return $data;
			}
		}

		$data = array(
			'members'      => self::get_member_stats(),
			'inscriptions' => self::get_inscription_stats(),
			'payments'     => self::get_payment_stats(),
			'turnos'       => self::get_turno_stats(),
			'trends'       => self::get_trends(),
			'timestamp'    => current_time( 'mysql' ),
		);

		set_transient( $cache_key, $data, self::CACHE_TTL );
		return $data;
	}

	/* ── Members ──────────────────────────────────── */

	/**
	 * Los estados vivos como lista literal para un `IN (...)`.
	 *
	 * Son constantes del código, no datos: no hay nada que escapar y evita repetir el `prepare()`
	 * en cada contador. Con datos de usuario, `prepare()` siempre.
	 *
	 * @return string
	 */
	public static function in_vivos(): string {
		return "'" . implode( "','", self::ESTADOS_VIVOS ) . "'";
	}

	/**
	 * Member statistics: counts by estado, new this month, expiring soon.
	 *
	 * @return array<string, mixed>
	 */

	public static function get_member_stats(): array {
		global $wpdb;

		$default = array(
			'total'           => 0,
			'activos'         => 0,
			'pendientes_pago' => 0,
			'pendientes_doc'  => 0,
			'nuevos_mes'      => 0,
			'vencen_7d'       => 0,
			// Sin el plugin de socios también viaja: quien pinta el panel lee esta clave siempre, y con el atajo
			// de «no hay socios» se quedaba pidiendo un índice que no existía.
			'activos_pct'     => 0,
		);

		if ( ! \Convoca\Core\Features::has( 'members' ) ) {
			return $default;
		}

		$estados_vivos = implode( ', ', array_fill( 0, count( self::ESTADOS_VIVOS ), '%s' ) );
		$campo         = "{$wpdb->posts}.post_type = 'miembro' AND {$wpdb->posts}.post_status IN ( {$estados_vivos} )";
		$valores       = self::ESTADOS_VIVOS;

		// Active.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- placeholders generados, no datos.
		$counts = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
                SUM(IF(pm.meta_value = 'activo', 1, 0)) AS activos,
                SUM(IF(pm.meta_value = 'pendiente_pago', 1, 0)) AS pendientes_pago,
                SUM(IF(pm.meta_value = 'pendiente_documentacion', 1, 0)) AS pendientes_doc
             FROM {$wpdb->postmeta} pm
             JOIN {$wpdb->posts} ON {$wpdb->posts}.ID = pm.post_id AND $campo
             WHERE pm.meta_key = '_convoca_estado_miembro'",
				$valores
			)
		);

		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders generados, no datos.
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'miembro' AND post_status IN ( {$estados_vivos} )",
				self::ESTADOS_VIVOS
			)
		);

		$nuevos_mes = (int) $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders generados, no datos.
				"SELECT COUNT(*) FROM {$wpdb->posts}
             WHERE post_type = 'miembro' AND post_status IN ( {$estados_vivos} )
             AND MONTH(post_date) = MONTH(NOW()) AND YEAR(post_date) = YEAR(NOW())",
				self::ESTADOS_VIVOS
			)
		);

		$hoy       = wp_date( 'Y-m-d' );
		$semana    = wp_date( 'Y-m-d', strtotime( '+7 days' ) );
		$vencen_7d = (int) $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders generados, no datos.
				"SELECT COUNT(*) FROM {$wpdb->posts} p
             JOIN {$wpdb->postmeta} pe ON p.ID = pe.post_id AND pe.meta_key = '_convoca_estado_miembro' AND pe.meta_value = 'activo'
             JOIN {$wpdb->postmeta} pr ON p.ID = pr.post_id AND pr.meta_key = '_convoca_fecha_renovacion'
             WHERE p.post_type = 'miembro' AND p.post_status IN ( {$estados_vivos} )
             AND CAST(pr.meta_value AS DATE) BETWEEN %s AND %s",
				array_merge( self::ESTADOS_VIVOS, array( $hoy, $semana ) )
			)
		);

		return array(
			'total'           => $total,
			'activos'         => (int) ( $counts->activos ?? 0 ),
			'pendientes_pago' => (int) ( $counts->pendientes_pago ?? 0 ),
			'pendientes_doc'  => (int) ( $counts->pendientes_doc ?? 0 ),
			'nuevos_mes'      => $nuevos_mes,
			'vencen_7d'       => $vencen_7d,
			'activos_pct'     => $total > 0 ? round( ( ( $counts->activos ?? 0 ) / $total ) * 100 ) : 0,
		);
	}

	/* ── Inscriptions ─────────────────────────────── */

	/**
	 * Inscription statistics: by status, occupation %, waitlist.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_inscription_stats(): array {
		global $wpdb;

		$default = array(
			'total'        => 0,
			'confirmadas'  => 0,
			'pendientes'   => 0,
			'lista_espera' => 0,
			'canceladas'   => 0,
			'actividades'  => 0,
			'proximas'     => 0,
		);

		if ( ! \Convoca\Core\Features::has( 'enroll' ) ) {
			return $default;
		}

		$stats = $wpdb->get_row(
			"SELECT
                COUNT(*) AS total,
                SUM(IF(pm.meta_value = 'confirmada', 1, 0)) AS confirmadas,
                SUM(IF(pm.meta_value = 'pendiente_pago', 1, 0)) AS pendientes,
                SUM(IF(pm.meta_value = 'lista_espera', 1, 0)) AS lista_espera,
                SUM(IF(pm.meta_value = 'cancelada', 1, 0)) AS canceladas
             FROM {$wpdb->postmeta} pm
             JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = '_convoca_estado'
               AND p.post_type = 'inscripcion'
               AND p.post_status IN ( " . self::in_vivos() . ' )'
		);

		// Active activities.
		$actividades = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts}
             WHERE post_type = 'actividad' AND post_status IN ( " . self::in_vivos() . ' )'
		);

		// Upcoming activities (future).
		$proximas = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} p
             JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_convoca_fecha_inicio'
             WHERE p.post_type = 'actividad' AND p.post_status IN ('publish','future')
             AND pm.meta_value > NOW()"
		);

		return array(
			'total'        => (int) ( $stats->total ?? 0 ),
			'confirmadas'  => (int) ( $stats->confirmadas ?? 0 ),
			'pendientes'   => (int) ( $stats->pendientes ?? 0 ),
			'lista_espera' => (int) ( $stats->lista_espera ?? 0 ),
			'canceladas'   => (int) ( $stats->canceladas ?? 0 ),
			'actividades'  => $actividades,
			'proximas'     => $proximas,
		);
	}

	/* ── Payments ─────────────────────────────────── */

	/**
	 * Payment statistics: month totals, method breakdown, 7-day history.
	 *
	 * @return array<string, mixed> mixed> mixed>
	 */
	public static function get_payment_stats(): array {
		global $wpdb;

		$default = array(
			'total_mes'     => 0,
			'total_mes_fmt' => '0,00€',
			'cantidad_mes'  => 0,
			'hoy'           => 0,
			'methods'       => array(
				'tarjeta' => 0,
				'bizum'   => 0,
			),
			'methods_pct'   => array(
				'tarjeta' => 0,
				'bizum'   => 0,
				'otros'   => 0,
			),
			'last_7_days'   => array(),
		);

		if ( ! \Convoca\Core\Features::has( 'gateway' ) ) {
			return $default;
		}

		$mes_inicio = strtotime( 'first day of this month' );
		$hoy_inicio = strtotime( 'today' );

		// Paid payments this month.
		$pagos = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, pm2.meta_value AS amount, pm3.meta_value AS method, pm4.meta_value AS paid_at
             FROM {$wpdb->posts} p
             JOIN {$wpdb->postmeta} pm1 ON p.ID = pm1.post_id AND pm1.meta_key = '_convoca_status' AND pm1.meta_value = 'paid'
             JOIN {$wpdb->postmeta} pm2 ON p.ID = pm2.post_id AND pm2.meta_key = '_convoca_amount_cents'
             LEFT JOIN {$wpdb->postmeta} pm3 ON p.ID = pm3.post_id AND pm3.meta_key = '_convoca_method'
             LEFT JOIN {$wpdb->postmeta} pm4 ON p.ID = pm4.post_id AND pm4.meta_key = '_convoca_paid_at'
             WHERE p.post_type = 'pago' AND p.post_status IN ( " . self::in_vivos() . ' )
               AND p.post_date >= %s',
				wp_date( 'Y-m-d H:i:s', $mes_inicio )
			)
		);

		if ( empty( $pagos ) ) {
			return $default;
		}

		$total_mes = 0;
		$hoy       = 0;
		$methods   = array(
			'tarjeta' => 0,
			'bizum'   => 0,
		);

		foreach ( $pagos as $p ) {
			$amount     = (int) ( $p->amount ?? 0 );
			$total_mes += $amount;
			$method     = $p->method ?? 'otros';
			if ( ! isset( $methods[ $method ] ) ) {
				$methods[ $method ] = 0;
			}
			++$methods[ $method ];

			if ( $p->paid_at && strtotime( $p->paid_at ) >= $hoy_inicio ) {
				++$hoy;
			}
		}

		$total_methods = array_sum( $methods );
		$methods_pct   = array();
		foreach ( $methods as $k => $v ) {
			$methods_pct[ $k ] = $total_methods > 0 ? round( ( $v / $total_methods ) * 100 ) : 0;
		}

		// 7-day history
		$semana_inicio = $hoy_inicio - 6 * DAY_IN_SECONDS;
		$dias          = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(p.post_date) AS day,
                    COUNT(*) AS cnt,
                    COALESCE(SUM(CAST(ma.meta_value AS UNSIGNED)), 0) AS total
             FROM {$wpdb->posts} p
             JOIN {$wpdb->postmeta} ms ON p.ID = ms.post_id AND ms.meta_key = '_convoca_status' AND ms.meta_value = 'paid'
             JOIN {$wpdb->postmeta} ma ON p.ID = ma.post_id AND ma.meta_key = '_convoca_amount_cents'
             WHERE p.post_type = 'pago' AND p.post_status IN ( " . self::in_vivos() . ' )
               AND p.post_date >= %s
             GROUP BY DATE(p.post_date) ORDER BY day ASC',
				wp_date( 'Y-m-d H:i:s', $semana_inicio )
			)
		);

		$map = array();
		foreach ( $dias as $r ) {
			$map[ $r->day ] = array(
				'count' => (int) $r->cnt,
				'total' => (int) $r->total,
			);
		}

		$semana = array();
		for ( $i = 6; $i >= 0; $i-- ) {
			$ts       = strtotime( "-{$i} days", $hoy_inicio );
			$key      = wp_date( 'Y-m-d', $ts );
			$semana[] = array(
				'label'     => wp_date( 'd M', $ts ),
				'count'     => $map[ $key ]['count'] ?? 0,
				'total'     => $map[ $key ]['total'] ?? 0,
				'total_fmt' => self::format_cents( $map[ $key ]['total'] ?? 0 ),
			);
		}

		return array(
			'total_mes'     => $total_mes,
			'total_mes_fmt' => self::format_cents( $total_mes ),
			'cantidad_mes'  => count( $pagos ),
			'hoy'           => $hoy,
			'methods'       => $methods,
			'methods_pct'   => $methods_pct,
			'last_7_days'   => $semana,
		);
	}

	/* ── Turnos (centro-social) ───────────────────── */

	/**
	 * Estadísticas de turnos.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_turno_stats(): array {
		global $wpdb;

		$stats = $wpdb->get_row(
			"SELECT
                COUNT(*) AS total,
                SUM(IF(pm.meta_value = 'cerrado', 1, 0)) AS cerrados,
                SUM(IF(pm.meta_value = 'abierto_disponible', 1, 0)) AS disponibles,
                SUM(IF(pm.meta_value = 'abierto_ocupado', 1, 0)) AS ocupados
             FROM {$wpdb->postmeta} pm
             JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = '_estado'
               AND p.post_type = 'centro_turno'
               AND p.post_status IN ( " . self::in_vivos() . ' )'
		);

		return array(
			'total'       => (int) ( $stats->total ?? 0 ),
			'cerrados'    => (int) ( $stats->cerrados ?? 0 ),
			'disponibles' => (int) ( $stats->disponibles ?? 0 ),
			'ocupados'    => (int) ( $stats->ocupados ?? 0 ),
		);
	}

	/* ── Trends (6-month) ─────────────────────────── */

	/**
	 * 6-month trends: members, inscriptions, payments.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_trends(): array {
		global $wpdb;

		$months = array();
		for ( $i = 5; $i >= 0; $i-- ) {
			$ts       = strtotime( "-{$i} months" );
			$months[] = array(
				'label'      => wp_date( 'M', $ts ),
				'year_month' => wp_date( 'Y-m', $ts ),
			);
		}

		$members_trend      = array();
		$inscriptions_trend = array();
		$payments_trend     = array();
		$labels             = array();

		foreach ( $months as $m ) {
			$labels[] = $m['label'];
			$ym       = $m['year_month'];

			// Members created that month.
			$members_trend[] = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->posts}
                 WHERE post_type = 'miembro' AND post_status IN ( " . self::in_vivos() . " )
                 AND DATE_FORMAT(post_date, '%%Y-%%m') = %s",
					$ym
				)
			);

			// Inscriptions created that month.
			$inscriptions_trend[] = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->posts}
                 WHERE post_type = 'inscripcion' AND post_status IN ( " . self::in_vivos() . " )
                 AND DATE_FORMAT(post_date, '%%Y-%%m') = %s",
					$ym
				)
			);

			// Payment amount that month.
			$payments_trend[] = (float) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COALESCE(SUM(CAST(pm.meta_value AS UNSIGNED)), 0) / 100
                 FROM {$wpdb->posts} p
                 JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_convoca_amount_cents'
                 JOIN {$wpdb->postmeta} ps ON p.ID = ps.post_id AND ps.meta_key = '_convoca_status' AND ps.meta_value = 'paid'
                 WHERE p.post_type = 'pago' AND p.post_status IN ( " . self::in_vivos() . " )
                 AND DATE_FORMAT(p.post_date, '%%Y-%%m') = %s",
					$ym
				)
			);
		}

		return array(
			'labels'       => $labels,
			'members'      => $members_trend,
			'inscriptions' => $inscriptions_trend,
			'payments'     => $payments_trend,
		);
	}

	/* ── Helpers ──────────────────────────────────── */

	/**
	 * Format cents to € string.
	 */
	public static function format_cents( int $cents ): string {
		return number_format( $cents / 100, 2, ',', '.' ) . '€';
	}

	/**
	 * Render Chart.js script tag if not already enqueued.
	 */
	public static function enqueue_chartjs(): void {
		if ( wp_script_is( 'chart-js', 'registered' ) ) {
			return;
		}
		// Chart.js servido localmente (wp.org prohíbe offloading a CDNs externos).
		wp_enqueue_script( 'chart-js', CONVOCA_COMMON_URL . 'assets/js/chart.umd.min.js', array(), '4.4.1', true );
	}

	/**
	 * Render inline chart HTML + JS for a line/bar chart.
	 *
	 * @param string $canvas_id DOM id.
	 * @param string $type      'line'|'bar'|'pie'|'doughnut '
	 * @param array<int, mixed> $labels    X-axis / segment labels.
	 * @param array<int, mixed> $datasets  Array of ['label','data','color'].
	 * @param array<string, mixed> $opts      Extra Chart.js options.
	 * @return string HTML with <canvas> + inline <script>.
	 */
	public static function render_chart( string $canvas_id, string $type, array $labels, array $datasets, array $opts = array() ): string {
		$json_data = array();

		// Si TODOS los valores de TODOS los datasets son 0, no hay nada que
		// dibujar: Chart.js deja el canvas en blanco (parece roto). Renderizar
		// un placeholder «Sin datos» en su lugar.
		$all_zero = true;
		foreach ( $datasets as $ds ) {
			$data = $ds['data'] ?? array();
			foreach ( (array) $data as $v ) {
				if ( (float) $v !== 0.0 ) {
					$all_zero = false;
					break 2;
				}
			}
		}
		if ( $all_zero && ! empty( $datasets ) ) {
			$height = $opts['height'] ?? '200px';
			return '<div class="conv-chart-empty" style="height:' . esc_attr( $height ) . ';display:flex;align-items:center;justify-content:center;color:#50575e;font-style:italic;border:1px dashed #dcdcde;border-radius:8px;">'
				. esc_html__( 'Sin datos todavía', 'convoca-core' ) . '</div>';
		}

		foreach ( $datasets as $ds ) {
			$entry = array(
				'label'           => $ds['label'] ?? '',
				'data'            => $ds['data'] ?? array(),
				'backgroundColor' => $ds['color'] ?? ( $type === 'line' ? 'rgba(50,0,40,0.1)' : '#FF8700' ),
				'borderColor'     => $ds['border'] ?? ( $type === 'line' ? '#320028' : '#FF8700' ),
				'fill'            => $type === 'line',
				'tension'         => 0.4,
			);
			if ( $type === 'line' ) {
				$entry['pointRadius']      = 4;
				$entry['pointHoverRadius'] = 6;
			}
			$json_data[] = $entry;
		}

		// `wp_json_encode()` NO escapa `<`, `>` ni `&` por sí solo (eso lo hacen los flags `JSON_HEX_*`): sin
		// ellos, una etiqueta con `</script>` cierra el bloque y lo que venga detrás se ejecuta como HTML.
		$chart_opts = wp_json_encode(
			array(
				'responsive'          => true,
				'maintainAspectRatio' => true,
				'plugins'             => array(
					// La leyenda también en los `doughnut` de un solo dataset (issue #166): el
					// anillo de «Inscripciones por estado» tiene cuatro categorías y sin leyenda
					// no hay forma de saber qué color es cada una.
					'legend' => array( 'display' => count( $datasets ) > 1 || in_array( $type, array( 'pie', 'doughnut' ), true ) ),
				),
				'scales'              => ( $type !== 'pie' && $type !== 'doughnut' ) ? array(
					'y' => array( 'beginAtZero' => true ),
				) : new \stdClass(),
			),
			JSON_THROW_ON_ERROR
		);

		$labels_json = wp_json_encode( $labels, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		$data_json   = wp_json_encode( $json_data, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );

		$extra_css = $opts['css'] ?? '';
		$height    = $opts['height'] ?? '200px';

		// Alternativa accesible del gráfico (issue #166): el `aria-label` resume los datos en texto
		// (etiqueta y valor de cada punto), así que un lector de pantalla no anuncia solo «canvas».
		$resumen = array();
		foreach ( $datasets as $ds ) {
			$valores = (array) ( $ds['data'] ?? array() );
			$pares   = array();
			foreach ( $valores as $indice => $valor ) {
				$nombre  = isset( $labels[ $indice ] ) ? (string) $labels[ $indice ] : (string) $indice;
				$pares[] = $nombre . ' ' . (string) $valor;
			}
			$etiqueta_ds = isset( $ds['label'] ) && '' !== (string) $ds['label'] ? (string) $ds['label'] . ': ' : '';
			$resumen[]   = $etiqueta_ds . implode( ', ', $pares );
		}
		$aria_label = isset( $opts['aria_label'] ) && '' !== (string) $opts['aria_label']
			? (string) $opts['aria_label']
			: sprintf(
				/* translators: %s: summary of the chart data (labels and values). */
				__( 'Gráfico: %s', 'convoca-core' ),
				implode( '. ', $resumen )
			);

		// Heredoc prohibido por PCP. HTML construido por líneas con wp_json_encode
		// ya aplicado a los datos (escape contexto JS) y esc_attr/esc_js en el resto.
		$out  = '<canvas id="' . esc_attr( $canvas_id ) . '" role="img" aria-label="' . esc_attr( $aria_label ) . '" style="height:' . esc_attr( $height ) . ';width:100%;' . esc_attr( $extra_css ) . '"></canvas>' . "\n";
		$out .= "<script>\n";
		$out .= "document.addEventListener('DOMContentLoaded', function() {\n";
		$out .= "    var ctx = document.getElementById('" . esc_js( $canvas_id ) . "');\n";
		$out .= "    if (!ctx) return;\n";
		$out .= "    new Chart(ctx, {\n";
		$out .= "        type: '" . esc_js( $type ) . "',\n";
		$out .= "        data: { labels: {$labels_json}, datasets: {$data_json} },\n";
		$out .= "        options: {$chart_opts}\n";
		$out .= "    });\n";
		$out .= "});\n";
		$out .= "</script>\n";

		return $out;
	}

	/**
	 * Lo que hoy pide una decisión, aportado por cada módulo (core#150).
	 *
	 * El filtro recibe un array vacío y cada plugin añade entradas con la forma
	 * `clave => array( 'texto', 'cuenta', 'url' )`. La cuenta tiene que salir de **la misma consulta**
	 * que usa su listado filtrado: si se calcula aparte, el panel acaba diciendo un número y el
	 * listado otro.
	 *
	 * Se normaliza y se descarta lo que no encaja, para que un módulo viejo o mal escrito no rompa el
	 * panel: cero pendientes no es un aviso, es ruido.
	 *
	 * @return array<string, array{texto: string, cuenta: int, url: string}>
	 */
	public static function pendientes(): array {
		$crudo = apply_filters( 'convoca_dashboard_pendientes', array() );

		if ( ! is_array( $crudo ) ) {
			return array();
		}

		$limpio = array();

		foreach ( $crudo as $clave => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$texto  = isset( $item['texto'] ) ? trim( (string) $item['texto'] ) : '';
			$cuenta = isset( $item['cuenta'] ) ? (int) $item['cuenta'] : 0;
			$url    = isset( $item['url'] ) ? (string) $item['url'] : '';

			if ( '' === $texto || '' === $url || $cuenta <= 0 ) {
				continue;
			}

			$limpio[ sanitize_key( (string) $clave ) ] = array(
				'texto'  => $texto,
				'cuenta' => $cuenta,
				'url'    => $url,
			);
		}

		return $limpio;
	}

	/**
	 * Bloque «Pendiente de acción» del panel. Sin pendientes no se pinta nada.
	 *
	 * @return string HTML listo para imprimir.
	 */
	public static function render_pendientes(): string {
		$items = self::pendientes();

		if ( array() === $items ) {
			return '';
		}

		$out  = '<div class="conv-pendientes" style="background:#fff;border:1px solid #dcdcde;border-left:4px solid #dba617;border-radius:8px;padding:14px 18px;margin:16px 0;">';
		$out .= '<h2 style="margin:0 0 10px;font-size:15px;">' . esc_html__( 'Pendiente de acción', 'convoca-core' ) . '</h2>';
		$out .= '<ul style="margin:0;padding-left:18px;">';

		foreach ( $items as $item ) {
			$out .= '<li style="margin:6px 0;">';
			// Objetivo de 24×24 px (WCAG 2.5.8, core#182): el enlace tiene altura de línea de 24 px
			// y sigue partiendo en varias líneas a 320 px gracias a `max-width:100%`.
			$out .= '<a href="' . esc_url( $item['url'] ) . '" style="display:inline-block;min-height:24px;line-height:24px;max-width:100%;">';
			$out .= '<strong>' . esc_html( (string) $item['cuenta'] ) . '</strong> ' . esc_html( $item['texto'] );
			$out .= '</a>';
			$out .= '</li>';
		}

		$out .= '</ul></div>';

		return $out;
	}
}
