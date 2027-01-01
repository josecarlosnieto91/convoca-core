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

namespace Convoca\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ── Admin Appearance (Prompts 19, 20) ────────────────── */

/**
 * Hide Screen Options tab on Convoca custom admin pages.
 */
function convoca_hide_screen_options( bool $show_screen, \WP_Screen $screen ): bool {
	$convoca_slugs = array( 'conv-', 'convoca-' );
	foreach ( $convoca_slugs as $prefix ) {
		if ( str_contains( $screen->id, $prefix ) || str_contains( $screen->base, $prefix ) ) {
			return false;
		}
	}
	return $show_screen;
}

/**
 * Custom admin footer text.
 */
function convoca_admin_footer( string $text ): string {
	// El nombre del sitio y la URL del pie salen escapados: el nombre lo escribe quien administra el
	// sitio y la URL puede venir de un filtro, así que los dos son datos ajenos a esta función
	// (core#130). `esc_html` para el texto y `esc_url` para el destino.
	return sprintf(
		'© %d <a href="%s" target="_blank" rel="noopener noreferrer">%s</a> — %s',
		(int) wp_date( 'Y' ),
		esc_url( (string) apply_filters( 'convoca_admin_appearance_url', 'https://getconvoca.app' ) ),
		esc_html( (string) get_bloginfo( 'name' ) ),
		esc_html__( 'Plataforma de gestión de la asociación.', 'convoca-core' )
	);
}

/**
 * Replace WP version in footer with Convoca version.
 */
function convoca_admin_footer_version( string $version ): string {
	return 'Convoca v' . CONVOCA_COMMON_VERSION;
}

/**
 * Remove the Help tab on Convoca admin pages.
 */
function convoca_remove_help_tab(): void {
	$screen = get_current_screen();
	if ( ! $screen ) {
		return;
	}
	$convoca_slugs = array( 'conv-', 'convoca-' );
	foreach ( $convoca_slugs as $prefix ) {
		if ( str_contains( $screen->id, $prefix ) || str_contains( $screen->base, $prefix ) ) {
			$screen->remove_help_tabs();
			return;
		}
	}
}

/**
 * Remove the submitdiv metabox from all managed CPTs.
 */
function convoca_remove_submitdiv(): void {
	$cpts = array( 'miembro', 'actividad', 'inscripcion', 'pago', 'centro_turno', 'convoca_evaluacion', 'proyecto', 'registro_hora', 'convoca_documento' );
	foreach ( $cpts as $cpt ) {
		remove_meta_box( 'submitdiv', $cpt, 'side' );
	}
}
add_action( 'admin_head', 'Convoca\\Core\\convoca_remove_submitdiv' );

/**
 * Customize the "New" admin bar menu to point to custom editors.
 */
add_action( 'admin_bar_menu', 'Convoca\\Core\\convoca_customize_new_menu', 999 );

function convoca_customize_new_menu( \WP_Admin_Bar $wp_admin_bar ): void {
	$custom_links = array(
		'new-miembro'       => admin_url( 'admin.php?page=conv-member-editor' ),
		'new-actividad'     => admin_url( 'admin.php?page=convoca-actividad-editor' ),
		'new-proyecto'      => admin_url( 'admin.php?page=conv-proyecto-editor' ),
		'new-registro_hora' => admin_url( 'admin.php?page=conv-horas-editor' ),
		'new-centro_turno'  => admin_url( 'edit.php?post_type=centro_turno&page=convoca_shifts_turno_rapido' ),
	);

	$remove_nodes = array( 'new-inscripcion', 'new-pago', 'new-conv_evaluacion', 'new-convoca_documento' );

	foreach ( $custom_links as $node_id => $url ) {
		$node = $wp_admin_bar->get_node( $node_id );
		if ( $node instanceof \stdClass ) {
			$node->href = $url;
			$wp_admin_bar->add_node( $node );
		}
	}

	foreach ( $remove_nodes as $node_id ) {
		$wp_admin_bar->remove_node( $node_id );
	}
}

/**
 * Add wizard link to admin bar.
 */
function convoca_add_wizard_link( \WP_Admin_Bar $wp_admin_bar ): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$wp_admin_bar->add_node(
		array(
			'id'     => 'conv-wizard',
			'title'  => '🔧 ' . esc_html__( 'Asistente Convoca', 'convoca-core' ),
			'href'   => admin_url( 'admin.php?page=conv-setup-wizard' ),
			'parent' => 'top-secondary',
		)
	);
}

/**
 * Generate and stream a PDF from a list table.
 *
 * @param string $title   Title of the report.
 * @param array<int, mixed> $headers Column headers.
 * @param array<int, mixed> $rows    Data rows (arrays of strings).
 * @param string $filename Output filename (without .pdf).
 */
function convoca_export_pdf( string $title, array $headers, array $rows, string $filename ): void {
	if ( ! class_exists( 'Dompdf\Dompdf' ) ) {
		wp_die( esc_html__( 'La librería Dompdf no está instalada. Contacta con el administrador.', 'convoca-core' ) );
	}

	$html  = '<html><head><meta charset="UTF-8"><style>
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10pt; color: #333; }
        h1 { font-size: 18pt; color: #1d2327; margin-bottom: 5px; }
        .subtitle { color: #666; font-size: 9pt; margin-bottom: 20px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th { background: #1d2327; color: #fff; padding: 8px 10px; text-align: left; font-size: 9pt; }
        td { padding: 6px 10px; border-bottom: 1px solid #e0e0e0; font-size: 9pt; }
        tr:nth-child(even) td { background: #f8f8f8; }
        .footer { position: fixed; bottom: 0; width: 100%; text-align: center; font-size: 8pt; color: #999; border-top: 1px solid #e0e0e0; padding-top: 5px; }
    </style></head><body>';
	$html .= '<h1>' . esc_html( $title ) . '</h1>';
	$html .= '<div class="subtitle">' . esc_html__( 'Generado el', 'convoca-core' ) . ' ' . wp_date( 'd/m/Y H:i' ) . '</div>';
	$html .= '<table><thead><tr>';
	foreach ( $headers as $h ) {
		$html .= '<th>' . esc_html( $h ) . '</th>';
	}
	$html .= '</tr></thead><tbody>';
	foreach ( $rows as $row ) {
		$html .= '<tr>';
		foreach ( $row as $cell ) {
			$html .= '<td>' . esc_html( $cell ) . '</td>';
		}
		$html .= '</tr>';
	}
	$html .= '</tbody></table>';
	// El pie del PDF: nombre del sitio escapado y **una vez**. Estaba repetido («Asociación —
	// Asociación — 2026») y sin escapar, que es la mitad de core#130 que faltaba.
	$html .= '<div class="footer">' . esc_html( (string) get_bloginfo( 'name' ) ) . ' — ' . esc_html( (string) wp_date( 'Y' ) ) . '</div>';
	$html .= '</body></html>';

	$dompdf_options = new \Dompdf\Options();
	$dompdf_options->set( 'defaultFont', 'Helvetica' );
	$dompdf_options->set( 'isRemoteEnabled', false );
	$dompdf_options->set( 'isPhpEnabled', false );
	$dompdf_options->set( 'isJavascriptEnabled', false );

	try {
		$dompdf = new \Dompdf\Dompdf( $dompdf_options );
		$dompdf->loadHtml( $html );
		$dompdf->setPaper( 'A4', 'landscape' );
		$dompdf->render();
	} catch ( \Throwable $e ) {
		\Convoca\Core\Logger::error( 'Error generando PDF export: ' . $e->getMessage(), 'System' );
		wp_die( esc_html__( 'Error al generar el PDF. Contacta con el administrador.', 'convoca-core' ) );
	}

	header( 'Content-Type: application/pdf' );
	header( 'Content-Disposition: attachment; filename="' . $filename . '-' . wp_date( 'Y-m-d' ) . '.pdf"' );
	header( 'Pragma: no-cache' );
	echo $dompdf->output(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PDF output, escaping would corrupt the file
	exit;
}

/**
 * Admin POST handler: Export payments as PDF.
 */
add_action(
	'admin_post_convoca_export_payments_pdf',
	function () {
		if ( ! wp_verify_nonce( $_GET['_wpnonce'] ?? '', 'convoca_gateway_export_payments_pdf' ) ) {
			wp_die( esc_html__( 'Nonce inválido.', 'convoca-core' ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-core' ) );
		}

		$headers = array( __( 'ID de pedido', 'convoca-core' ), __( 'Importe', 'convoca-core' ), __( 'Estado', 'convoca-core' ), __( 'Método', 'convoca-core' ), __( 'Fecha', 'convoca-core' ) );
		$rows    = array();

		// Se lee por la fachada del núcleo (`Payments`), no por las clases del gateway: el núcleo es el
		// que define el contrato y no debe nombrar a otro plugin. Si no hay pasarela, el listado sale sin
		// filas —igual que antes, que dejaba las cabeceras y nada más—.
		if ( \Convoca\Core\Payments::is_available() ) {
			$pagina = 1;
			$lote   = 500; // Pagos por tanda: ni la tabla entera en memoria ni una consulta de metas por pago.

			do {
				$ids = get_posts(
					array(
						'post_type'      => 'pago',
						'post_status'    => 'publish',
						'posts_per_page' => $lote,
						'paged'          => $pagina,
						'fields'         => 'ids',
						'orderby'        => 'ID',
						'order'          => 'ASC',
					)
				);

				// Una consulta de metas por tanda, no una por pago (core#117).
				if ( $ids ) {
					update_meta_cache( 'post', $ids );
				}

				foreach ( $ids as $pago_id ) {
					$m      = \Convoca\Core\Payments::get( (int) $pago_id );
					$rows[] = array(
						$m['order_id'] ?? '',
						\Convoca\Core\Payments::format_amount( (int) ( $m['amount_cents'] ?? 0 ) ),
						$m['status'] ?? '',
						$m['method'] ?? '',
						$m['created_at'] ?? '',
					);
				}

				++$pagina;
			} while ( count( $ids ) === $lote );
		}

		convoca_export_pdf( __( 'Listado de Pagos', 'convoca-core' ), $headers, $rows, 'pagos-convoca' );
	}
);

/**
 * Admin POST handler: Export current logs as CSV.
 */

/**
 * Escapa una celda para el CSV: comillas dobles y neutralización de fórmulas.
 *
 * @param mixed $valor Celda.
 * @return string
 */
function convoca_logs_csv_celda( $valor ): string {
	$texto = (string) $valor;

	// Una celda que empieza por =, +, - o @ la ejecuta Excel: se antepone un apóstrofo.
	$texto = \Convoca\Core\Utils::neutralizar_formula( $texto );

	// Solo se entrecomilla si hace falta: el CSV sigue siendo el mismo de antes.
	if ( '' !== $texto && false !== strpbrk( $texto, ",\"\r\n" ) ) {
		return '"' . str_replace( '"', '""', $texto ) . '"';
	}

	return $texto;
}

/**
 * Una fila del CSV de registros.
 *
 * @param array<string,mixed> $fila Registro.
 * @return string
 */
function convoca_logs_csv_fila( array $fila ): string {
	return implode(
		',',
		array(
			convoca_logs_csv_celda( $fila['created_at'] ?? '' ),
			convoca_logs_csv_celda( $fila['level'] ?? '' ),
			convoca_logs_csv_celda( $fila['context'] ?? '' ),
			convoca_logs_csv_celda( $fila['message'] ?? '' ),
			convoca_logs_csv_celda( $fila['user_id'] ?? '' ),
			convoca_logs_csv_celda( $fila['object_id'] ?? '' ),
		)
	) . "\r\n";
}

/**
 * Construye el CSV de registros con BOM y celdas neutralizadas.
 *
 * @param array<int,array<string,mixed>> $rows Filas de la tabla de registros.
 * @return string CSV completo.
 */
function convoca_logs_csv( array $rows ): string {
	$csv  = "\xEF\xBB\xBF"; // UTF-8 BOM.
	$csv .= implode( ',', array( 'created_at', 'level', 'context', 'message', 'user_id', 'object_id' ) ) . "\r\n";

	foreach ( $rows as $row ) {
		$csv .= convoca_logs_csv_fila( $row );
	}

	return $csv;
}

add_action(
	'admin_post_convoca_export_logs_csv',
	function () {
		if ( ! wp_verify_nonce( $_GET['_wpnonce'] ?? '', 'convoca_export_logs_csv' ) ) {
			wp_die( esc_html__( 'Nonce inválido.', 'convoca-core' ) );
		}
		if ( ! current_user_can( Utils::CAP_MANAGE_LOGS ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-core' ) );
		}

		// Buffer everything so stray output can be discarded before headers.
		ob_start();

		global $wpdb;
		$table = $wpdb->prefix . 'convoca_logs';

		$where = array( '1=1' );
		$args  = array();

		$filter_context   = sanitize_text_field( wp_unslash( $_GET['filter_context'] ?? '' ) );
		$filter_level     = sanitize_text_field( wp_unslash( $_GET['filter_level'] ?? '' ) );
		$filter_date_from = sanitize_text_field( wp_unslash( $_GET['filter_date_from'] ?? '' ) );
		$filter_date_to   = sanitize_text_field( wp_unslash( $_GET['filter_date_to'] ?? '' ) );
		$search           = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );

		if ( $filter_context ) {
			$where[] = 'context = %s';
			$args[]  = $filter_context;
		}
		if ( $filter_level ) {
			$where[] = 'level = %s';
			$args[]  = $filter_level;
		}
		if ( $filter_date_from ) {
			$where[] = 'created_at >= %s';
			$args[]  = $filter_date_from . ' 00:00:00';
		}
		if ( $filter_date_to ) {
			$where[] = 'created_at <= %s';
			$args[]  = $filter_date_to . ' 23:59:59';
		}
		if ( $search ) {
			$where[] = '(message LIKE %s OR context LIKE %s)';
			$args[]  = '%' . $wpdb->esc_like( $search ) . '%';
			$args[]  = '%' . $wpdb->esc_like( $search ) . '%';
		}

		$where_clause = implode( ' AND ', $where );
		$sql          = "SELECT created_at, level, context, message, user_id, object_id FROM $table WHERE $where_clause ORDER BY created_at DESC";

		// Discard any buffered output to keep the CSV stream clean.
		ob_end_clean();

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="convoca-logs-' . wp_date( 'Ymd' ) . '.csv"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		echo "\xEF\xBB\xBF"; // UTF-8 BOM.
		echo 'created_at,level,context,message,user_id,object_id' . "\r\n";

		// Se vuelca por tandas: la tabla entera en memoria tumbaba la exportación en sitios con
		// histórico largo (core#116).
		$tanda  = 1000;
		$offset = 0;

		do {
			$args_tanda = array_merge( $args, array( $tanda, $offset ) );

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql built with placeholders; $wpdb->prepare handles all $args via spread.
			$filas = (array) $wpdb->get_results( $wpdb->prepare( $sql . ' LIMIT %d OFFSET %d', ...$args_tanda ), ARRAY_A );

			foreach ( $filas as $fila ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV con comillas controladas.
				echo convoca_logs_csv_fila( $fila );
			}

			$offset += $tanda;
		} while ( count( $filas ) === $tanda );

		die();
	}
);

/**
 * Campos de filtro de la pantalla de registros (en este orden en la URL y en el formulario).
 *
 * @return array<int,string>
 */
function convoca_logs_campos_de_filtro(): array {
	return array( 'filter_context', 'filter_level', 'filter_date_from', 'filter_date_to', 's' );
}

/**
 * ¿Este POST es el envío de «Filtrar» o de «Buscar» en Registros? (issue #163)
 *
 * El formulario de la tabla es POST —el borrado masivo necesita nonce y `$_POST['log_ids']`—
 * y comparte espacio con las acciones en bloque, así que hay que distinguir los filtros de
 * una acción masiva para redirigir solo los primeros a la URL.
 *
 * @return bool
 */
function convoca_logs_es_envio_de_filtros(): bool {
	if ( ! isset( $_POST['filter_action'] ) && ! isset( $_POST['s'] ) ) {
		return false;
	}

	if ( ! empty( $_POST['log_ids'] ) ) {
		return false;
	}

	foreach ( array( 'action', 'action2' ) as $campo ) {
		$valor = isset( $_POST[ $campo ] ) ? sanitize_key( wp_unslash( (string) $_POST[ $campo ] ) ) : '';
		if ( '' !== $valor && '-1' !== $valor ) {
			return false;
		}
	}

	return true;
}

/**
 * Redirige el envío de «Filtrar»/«Buscar» a la misma pantalla con los filtros en GET (issue #163).
 *
 * Corre en `admin_init`, **antes** de que `admin-header.php` imprima nada: desde el render
 * callback las cabeceras ya están enviadas, `wp_safe_redirect()` falla con «headers already
 * sent» y el `exit` dejaba la pantalla en blanco (core#163, ronda 3). Solo actúa en la
 * pantalla de Registros y con permiso para verla; el resto de envíos POST (borrado masivo,
 * purga y retención) pasan de largo y los maneja la propia pantalla.
 *
 * @return void
 */
function convoca_logs_redirigir_filtros(): void {
	if ( wp_doing_ajax() || ! isset( $_GET['page'] ) || 'conv-logs-central' !== sanitize_key( wp_unslash( (string) $_GET['page'] ) ) ) {
		return;
	}

	if ( ! current_user_can( 'manage_convoca_logs' ) && ! current_user_can( 'manage_options' ) ) {
		return;
	}

	if ( ! convoca_logs_es_envio_de_filtros() ) {
		return;
	}

	$destino = admin_url( 'admin.php?page=conv-logs-central' );
	foreach ( convoca_logs_campos_de_filtro() as $clave ) {
		$valor = sanitize_text_field( wp_unslash( (string) ( $_POST[ $clave ] ?? '' ) ) );
		if ( '' !== $valor ) {
			$destino = add_query_arg( $clave, $valor, $destino );
		}
	}
	wp_safe_redirect( $destino );
	exit;
}

/**
 * Engancha la redirección de filtros en `admin_init` (issue #163, ronda 3).
 *
 * @return void
 */
function convoca_logs_enganchar_redireccion(): void {
	add_action( 'admin_init', 'Convoca\\Core\\convoca_logs_redirigir_filtros' );
}
convoca_logs_enganchar_redireccion();

/**
 * URL de «Exportar CSV» con los filtros activos (que ya viven en GET).
 *
 * @return string
 */
function convoca_logs_export_url(): string {
	$export_args = array( 'action' => 'convoca_export_logs_csv' );
	foreach ( convoca_logs_campos_de_filtro() as $f ) {
		if ( isset( $_GET[ $f ] ) && '' !== $_GET[ $f ] ) {
			$export_args[ $f ] = sanitize_text_field( wp_unslash( $_GET[ $f ] ) );
		}
	}

	return wp_nonce_url( add_query_arg( $export_args, admin_url( 'admin-post.php' ) ), 'convoca_export_logs_csv' );
}

/**
 * Campos ocultos con los filtros activos dentro del formulario POST de la tabla.
 *
 * @return void
 */
function convoca_logs_campos_ocultos(): void {
	foreach ( convoca_logs_campos_de_filtro() as $campo_filtro ) {
		if ( isset( $_GET[ $campo_filtro ] ) && '' !== $_GET[ $campo_filtro ] ) {
			printf(
				'<input type="hidden" name="%1$s" value="%2$s">',
				esc_attr( $campo_filtro ),
				esc_attr( sanitize_text_field( wp_unslash( $_GET[ $campo_filtro ] ) ) )
			);
		}
	}
}

/**
 * Centralized Logs page.
 */
function convoca_logs_page(): void {
	if ( ! current_user_can( 'manage_convoca_logs' ) && ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'No tienes permisos.', 'convoca-core' ) );
	}

	// Guardar ajustes de retención por nivel.
	$aviso_retencion = false;
	if ( isset( $_POST['convoca_log_retention_save'] ) ) {
		check_admin_referer( 'convoca_log_retention' );
		$retention = array(
			'info'    => absint( wp_unslash( $_POST['retention_info'] ?? 14 ) ),
			'warning' => absint( wp_unslash( $_POST['retention_warning'] ?? 30 ) ),
			'error'   => absint( wp_unslash( $_POST['retention_error'] ?? 90 ) ),
		);
		update_option( 'convoca_log_retention_days', $retention );
		$aviso_retencion = true;
	}

	// Los filtros viven en la URL (issue #163): el envío de «Filtrar» o «Buscar» redirige a la
	// misma pantalla con los filtros en GET desde `admin_init` (convoca_logs_redirigir_filtros),
	// antes de las cabeceras. Aquí ya no se redirige: en el render callback las cabeceras están
	// enviadas y la pantalla se quedaba en blanco (core#163, ronda 3).

	// [PSR-4] Admin_Logs_List is autoloaded from includes/Admin_Logs_List.php
	$table = new \Convoca\Core\Admin_Logs_List();
	$table->prepare_items();

	$retention = \Convoca\Core\Logger::get_log_retention_days();

	// URL de exportación preservando los filtros actuales (ya en GET tras el redirect de #163).
	$export_url = convoca_logs_export_url();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Registros del Sistema', 'convoca-core' ); ?></h1>
		<?php if ( $aviso_retencion ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Retención guardada.', 'convoca-core' ); ?></p></div>
		<?php endif; ?>
		<?php if ( '' !== $table->aviso ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $table->aviso ); ?></p></div>
		<?php endif; ?>
		<?php if ( $table->approx_total ) : ?>
			<p class="description"><?php esc_html_e( '⚠️ El contador de registros es aproximado para tablas grandes (>10.000 filas). Usa filtros para obtener un recuento exacto.', 'convoca-core' ); ?></p>
		<?php endif; ?>
		<div class="convoca-log-toolbar" style="display:flex;gap:16px;flex-wrap:wrap;align-items:flex-start;margin:8px 0 16px;">
			<div style="flex:1 1 240px;min-width:0;">
				<form method="post" style="background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:16px;">
					<h2 style="margin-top:0;"><?php esc_html_e( 'Retención de logs por nivel', 'convoca-core' ); ?></h2>
					<p class="description" style="margin-top:0;"><?php esc_html_e( 'Días que se conservan los registros de cada nivel antes de su borrado automático.', 'convoca-core' ); ?></p>
					<?php wp_nonce_field( 'convoca_log_retention' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="retention_info"><?php esc_html_e( 'Información (días)', 'convoca-core' ); ?></label></th>
							<td><input type="number" min="1" max="3650" step="1" id="retention_info" name="retention_info" value="<?php echo esc_attr( (string) $retention['info'] ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="retention_warning"><?php esc_html_e( 'Aviso (días)', 'convoca-core' ); ?></label></th>
							<td><input type="number" min="1" max="3650" step="1" id="retention_warning" name="retention_warning" value="<?php echo esc_attr( (string) $retention['warning'] ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="retention_error"><?php esc_html_e( 'Error (días)', 'convoca-core' ); ?></label></th>
							<td><input type="number" min="1" max="3650" step="1" id="retention_error" name="retention_error" value="<?php echo esc_attr( (string) $retention['error'] ); ?>"></td>
						</tr>
					</table>
					<?php submit_button( __( 'Guardar retención', 'convoca-core' ), 'primary', 'convoca_log_retention_save', false ); ?>
				</form>
			</div>
			<div style="display:flex;align-items:center;padding-top:16px;">
				<a class="button button-secondary" href="<?php echo esc_url( $export_url ); ?>"><?php esc_html_e( 'Exportar CSV', 'convoca-core' ); ?></a>
			</div>
		</div>
		<?php
		/*
		 * `method="post"` y con nonce: el borrado masivo espera `$_POST['log_ids']` y
		 * `check_admin_referer( 'bulk-logs' )`, así que con el formulario en GET no se ejecutaba
		 * **nunca** (core#127). Los filtros activos se conservan como campos ocultos para que la
		 * tabla siga mostrando lo mismo después de borrar.
		 */
		?>
		<form method="post" id="convoca-logs-form">
			<?php wp_nonce_field( 'bulk-logs' ); ?>
			<input type="hidden" name="page" value="conv-logs-central">
			<?php convoca_logs_campos_ocultos(); ?>
			<?php $table->search_box( __( 'Buscar en logs', 'convoca-core' ), 'log_search' ); ?>
			<div class="convoca-logs">
				<?php $table->display(); ?>
			</div>
		</form>
	</div>
	<div id="conv-log-modal-backdrop" class="conv-log-modal-backdrop" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:100000;align-items:center;justify-content:center;">
		<div id="conv-log-modal" role="dialog" aria-modal="true" aria-labelledby="conv-log-modal-title" tabindex="-1" style="background:#fff;border-radius:8px;max-width:600px;width:90%;max-height:80vh;overflow:auto;padding:24px;box-shadow:0 4px 24px rgba(0,0,0,0.2);">
			<h3 id="conv-log-modal-title" style="margin-top:0;"><?php esc_html_e( 'Detalle del Log', 'convoca-core' ); ?></h3>
			<pre id="conv-log-message-content" style="white-space:pre-wrap;word-break:break-word;background:#f8fafc;padding:12px;border-radius:4px;font-size:13px;line-height:1.5;"></pre>
			<button type="button" id="conv-log-modal-close" style="margin-top:12px;" class="button"><?php esc_html_e( 'Cerrar', 'convoca-core' ); ?></button>
		</div>
	</div>
	<script>
	(function(){
		var backdrop = document.getElementById('conv-log-modal-backdrop');
		var modal = document.getElementById('conv-log-modal');
		var content = document.getElementById('conv-log-message-content');
		var cerrar = document.getElementById('conv-log-modal-close');
		var disparador = null;

		function enfocables(){
			return Array.prototype.slice.call(modal.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])')).filter(function(el){
				return !el.disabled && el.offsetParent !== null;
			});
		}

		function abrir(btn){
			disparador = btn;
			content.textContent = btn.getAttribute('data-log-message');
			backdrop.style.display = 'flex';
			cerrar.focus();
		}

		function cerrarModal(){
			backdrop.style.display = 'none';
			if (disparador) { disparador.focus(); }
		}

		document.querySelectorAll('.view-log-detail').forEach(function(el){
			el.addEventListener('click', function(e){
				e.preventDefault();
				abrir(el);
			});
		});

		cerrar.addEventListener('click', cerrarModal);
		backdrop.addEventListener('click', function(e){
			if (e.target === backdrop) { cerrarModal(); }
		});

		document.addEventListener('keydown', function(e){
			if (backdrop.style.display === 'none') { return; }
			if (e.key === 'Escape' || e.key === 'Esc') {
				e.preventDefault();
				cerrarModal();
				return;
			}
			if (e.key === 'Tab') {
				var lista = enfocables();
				if (!lista.length) { e.preventDefault(); modal.focus(); return; }
				var primero = lista[0];
				var ultimo = lista[lista.length - 1];
				if (e.shiftKey && (document.activeElement === primero || document.activeElement === modal)) {
					e.preventDefault();
					ultimo.focus();
				} else if (!e.shiftKey && document.activeElement === ultimo) {
					e.preventDefault();
					primero.focus();
				}
			}
		});
	})();
	</script>
	<script>
	(function(){
		var form = document.getElementById('convoca-logs-form');
		if (!form) { return; }
		form.addEventListener('submit', function(e){
			var a1 = form.querySelector('select[name="action"]');
			var a2 = form.querySelector('select[name="action2"]');
			var accion = (a1 && a1.value !== '-1') ? a1.value : (a2 ? a2.value : '');
			// Confirmación antes de una acción destructiva (issue #174).
			if (accion === 'delete' && !window.confirm('<?php echo esc_js( __( '¿Eliminar los registros seleccionados?', 'convoca-core' ) ); ?>')) {
				e.preventDefault();
				return;
			}
			if (accion === 'purge_30' && !window.confirm('<?php echo esc_js( __( '¿Purgar los registros de más de 30 días?', 'convoca-core' ) ); ?>')) {
				e.preventDefault();
			}
		});
	})();
	</script>
	<?php
}

/**

/**
 * Unified Dashboard page.
 */
function convoca_dashboard_page(): void {
	if ( ! current_user_can( 'view_reports' ) && ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'No tienes permisos.', 'convoca-core' ) );
	}

	$force = isset( $_GET['refresh'] );
	$data  = \Convoca\Core\Admin_Analytics::get_all( $force );
	$m     = $data['members'];
	$i     = $data['inscriptions'];
	$p     = $data['payments'];
	$t     = $data['turnos'];
	$trend = $data['trends'];

	\Convoca\Core\Admin_Analytics::enqueue_chartjs();

	$cards = array(
		array(
			'icon'  => '👥',
			'label' => __( 'Socios activos', 'convoca-core' ),
			'value' => $m['activos'],
			'total' => $m['total'],
			'url'   => admin_url( 'admin.php?page=conv-members' ),
		),
		array(
			'icon'  => '🆕',
			'label' => __( 'Altas este mes', 'convoca-core' ),
			'value' => $m['nuevos_mes'],
			'total' => '',
			'url'   => admin_url( 'admin.php?page=conv-members' ),
		),
		array(
			'icon'  => '📝',
			'label' => __( 'Inscripciones confirmadas', 'convoca-core' ),
			'value' => $i['confirmadas'],
			'total' => $i['total'],
			'url'   => admin_url( 'admin.php?page=convoca-enroll' ),
		),
		array(
			'icon'  => '⏳',
			'label' => __( 'En lista de espera', 'convoca-core' ),
			'value' => $i['lista_espera'],
			'total' => '',
			'url'   => admin_url( 'admin.php?page=convoca-enroll' ),
		),
		array(
			'icon'  => '💰',
			'label' => __( 'Ingresos este mes', 'convoca-core' ),
			'value' => $p['total_mes_fmt'],
			'total' => '',
			'url'   => admin_url( 'admin.php?page=conv-gateway-payments' ),
		),
		array(
			'icon'  => '🟡',
			'label' => __( 'Turnos sin cubrir', 'convoca-core' ),
			'value' => $t['disponibles'],
			'total' => $t['total'],
			'url'   => admin_url( 'edit.php?post_type=centro_turno' ),
		),
	);
	?>
	<div class="wrap">
	<h1><?php esc_html_e( 'Panel de Control Convoca', 'convoca-core' ); ?></h1>
	<p>
		<a href="<?php echo esc_url( add_query_arg( 'refresh', '1' ) ); ?>" class="convoca-btn convoca-btn-outline">🔄 <?php esc_html_e( 'Actualizar datos', 'convoca-core' ); ?></a>
		<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=convoca_generate_memory' ), 'convoca_generate_memory' ) ); ?>" class="convoca-btn convoca-btn-primary" style="margin-left:8px;">📄 <?php esc_html_e( 'Generar memoria PDF', 'convoca-core' ); ?></a>
	</p>

	<?php echo \Convoca\Core\Admin_Analytics::render_pendientes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- el método escapa cada dato. ?>

		<div class="conv-analytics-cards">
			<?php foreach ( $cards as $card ) : ?>
				<a href="<?php echo esc_url( $card['url'] ); ?>" class="conv-analytics-card">
					<div class="conv-card-icon"><?php echo esc_html( $card['icon'] ); ?></div>
					<div class="conv-card-value"><?php echo esc_html( $card['value'] ); ?></div>
					<?php
					if ( $card['total'] ) :
						?>
						<div class="conv-card-total">/ <?php echo esc_html( $card['total'] ); ?> total</div><?php endif; ?>
					<div class="conv-card-label"><?php echo esc_html( $card['label'] ); ?></div>
				</a>
			<?php endforeach; ?>
		</div>

		<div class="conv-analytics-charts">
			<div class="conv-chart-card">
				<h3>📈 <?php esc_html_e( 'Tendencia (6 meses)', 'convoca-core' ); ?></h3>
				<?php
				// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- render_chart() devuelve HTML con wp_json_encode (escape contexto JS); salida segura.
				echo \Convoca\Core\Admin_Analytics::render_chart(
					'chartTrends',
					'line',
					$trend['labels'],
					array(
						array(
							'label'  => 'Altas socios',
							'data'   => $trend['members'],
							'color'  => '#1d2327',
							'border' => '#1d2327',
						),
						array(
							'label'  => 'Inscripciones',
							'data'   => $trend['inscriptions'],
							'color'  => 'rgba(255,135,0,0.2)',
							'border' => '#2271b1',
						),
					)
				);
				// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
				?>
			</div>
			<div class="conv-chart-card">
				<h3>💰 <?php esc_html_e( 'Ingresos mensuales', 'convoca-core' ); ?></h3>
				<?php
				// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- render_chart() devuelve HTML con wp_json_encode (escape contexto JS); salida segura.
				echo \Convoca\Core\Admin_Analytics::render_chart(
					'chartPayments',
					'bar',
					$trend['labels'],
					array(
						array(
							'label'  => 'Ingresos (€)',
							'data'   => $trend['payments'],
							'color'  => '#059669',
							'border' => '#059669',
						),
					)
				);
				// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
				?>
			</div>
			<div class="conv-chart-card">
				<h3>📊 <?php esc_html_e( 'Inscripciones por estado', 'convoca-core' ); ?></h3>
				<?php
				// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- render_chart() devuelve HTML con wp_json_encode (escape contexto JS); salida segura.
				echo \Convoca\Core\Admin_Analytics::render_chart(
					'chartInscriptionStates',
					'doughnut',
					array( 'Confirmadas', 'Pendientes', 'Espera', 'Canceladas' ),
					array(
						array(
							'label' => 'Estado',
							'data'  => array( $i['confirmadas'], $i['pendientes'], $i['lista_espera'], $i['canceladas'] ),
							'color' => array( '#059669', '#f59e0b', '#3b82f6', '#ef4444' ),
						),
					)
				);
				// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
				?>
			</div>
			<div class="conv-chart-card">
				<h3>💳 <?php esc_html_e( 'Métodos de pago (mes)', 'convoca-core' ); ?></h3>
				<?php
				// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- render_chart() devuelve HTML con wp_json_encode (escape contexto JS); salida segura.
				echo \Convoca\Core\Admin_Analytics::render_chart(
					'chartPayMethods',
					'doughnut',
					array( 'Tarjeta', 'Bizum', 'Otros' ),
					array(
						array(
							'label' => 'Método',
							'data'  => array( $p['methods_pct']['tarjeta'], $p['methods_pct']['bizum'], $p['methods_pct']['otros'] ?? 0 ),
							'color' => array( '#0073aa', '#46b450', '#94a3b8' ),
						),
					)
				);
				// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
				?>
			</div>
			<div class="conv-chart-card conv-chart-card--wide">
				<h3>📋 <?php esc_html_e( 'Últimos 7 días — Pagos', 'convoca-core' ); ?></h3>
				<?php
				// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- render_chart() devuelve HTML con wp_json_encode (escape contexto JS); salida segura.
				echo \Convoca\Core\Admin_Analytics::render_chart(
					'chart7days',
					'bar',
					array_column( $p['last_7_days'], 'label' ),
					array(
						array(
							'label'  => 'Importe (€)',
							'data'   => array_map( fn( $d ) => round( $d['total'] / 100, 2 ), $p['last_7_days'] ),
							'color'  => '#2271b1',
							'border' => '#e67a00',
						),
					),
					array( 'height' => '160px' )
				);
				// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
				?>
			</div>
		</div>
	</div>

	<style>
	.conv-analytics-cards {
		display: grid;
		grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
		gap: 16px;
		margin: 20px 0;
	}
	.conv-analytics-card {
		display: block;
		background: #fff;
		border-radius: 12px;
		padding: 20px;
		box-shadow: 0 2px 8px rgba(0,0,0,.06);
		border: 1px solid #e2e8f0;
		text-decoration: none;
		transition: transform .2s, box-shadow .2s;
	}
	.conv-analytics-card:hover {
		transform: translateY(-3px);
		box-shadow: 0 6px 16px rgba(0,0,0,.1);
	}
	.conv-card-icon { font-size: 28px; margin-bottom: 6px; }
	.conv-card-value { font-size: 26px; font-weight: 800; color: #1d2327; line-height: 1.2; }
	.conv-card-total { font-size: 13px; color: #50575e; }
	.conv-card-label { font-size: 12px; color: #64748b; margin-top: 4px; }

	.conv-analytics-charts {
		display: grid;
		/* `min(350px, 100%)`: a 320 px de viewport la columna se encoge y no desborda (issue #169). */
		grid-template-columns: repeat(auto-fit, minmax(min(350px, 100%), 1fr));
		gap: 20px;
		margin-top: 24px;
	}
	.conv-chart-card {
		background: #fff;
		border-radius: 12px;
		padding: 20px;
		box-shadow: 0 2px 8px rgba(0,0,0,.06);
		border: 1px solid #e2e8f0;
		min-width: 0;
	}
	.conv-chart-card h3 {
		margin: 0 0 16px;
		font-size: 15px;
		color: #1d2327;
		border-bottom: 2px solid #2271b1;
		padding-bottom: 8px;
	}
	.conv-chart-card--wide { grid-column: 1 / -1; }
	@media (max-width: 600px) {
		.conv-analytics-charts { grid-template-columns: 1fr; }
		.conv-analytics-cards { grid-template-columns: repeat(2, 1fr); }
	}
	</style>
	<?php
}

/**
 * Métricas del sistema para el panel.
 *
 * @return array<string, mixed>
 */
function convoca_build_metrics(): array {
	global $wpdb;
	$metrics = array();

	// Socios: los estados los aporta el módulo por el filtro `convoca_member_states`.
	$estados = apply_filters( 'convoca_member_states', array() );
	if ( array() !== $estados ) {
		$counts = array();
		foreach ( $estados as $slug => $label ) {
			$counts[ $slug ] = ( new \WP_Query(
				array(
					'post_type'      => 'miembro',
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_query'     => array(
						array(
							'key'   => '_convoca_estado_miembro',
							'value' => $slug,
						),
					),
				)
			) )->found_posts;
		}
		$metrics['members_total']   = array_sum( $counts );
		$metrics['members_activos'] = $counts['activo'] ?? 0;
		$metrics['members_url']     = admin_url( 'admin.php?page=conv-members' );
	}

	$metrics['members_new_month'] = (int) $wpdb->get_var(
		"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'miembro' AND post_status IN ( " . \Convoca\Core\Admin_Analytics::in_vivos() . ' ) AND MONTH(post_date) = MONTH(NOW()) AND YEAR(post_date) = YEAR(NOW())'
	);

	if ( \Convoca\Core\Features::has( 'enroll' ) ) {
		$pendientes_pago                          = new \WP_Query(
			array(
				'post_type'      => 'inscripcion',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'   => '_convoca_estado',
						'value' => 'pendiente_pago',
					),
				),
			)
		);
		$metrics['inscripciones_pendientes_pago'] = $pendientes_pago->found_posts;
		$metrics['inscripciones_url']             = admin_url( 'admin.php?page=convoca-core-enroll' );
	}

	if ( $wpdb->get_var( "SHOW TABLES LIKE '{$wpdb->prefix}postmeta'" ) ) {
		$metrics['payments_month'] = (float) $wpdb->get_var(
			"SELECT SUM(meta_value + 0) FROM {$wpdb->postmeta} pm
             JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = '_convoca_amount_cents' AND p.post_type = 'pago'
             AND MONTH(p.post_date) = MONTH(NOW()) AND YEAR(p.post_date) = YEAR(NOW())"
		) / 100;
		$metrics['payments_url']   = admin_url( 'admin.php?page=conv-gateway-payments' );
	}

	$metrics['turnos_sin_cubrir'] = (int) $wpdb->get_var(
		"SELECT COUNT(*) FROM {$wpdb->postmeta} pm
         JOIN {$wpdb->posts} p ON p.ID = pm.post_id
         WHERE pm.meta_key = '_estado' AND pm.meta_value = 'abierto_disponible'
         AND p.post_type = 'centro_turno' AND p.post_status IN ( " . \Convoca\Core\Admin_Analytics::in_vivos() . ' )
         AND p.post_date >= NOW()'
	);
	$metrics['turnos_url']        = admin_url( 'edit.php?post_type=centro_turno&page=convoca-shifts-turnos-list' );

	return $metrics;
}
