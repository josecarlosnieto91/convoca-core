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
 * Centralized log viewer for the convoca_logs table.
 *
 * @package Convoca\Core
 */

namespace Convoca\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class Admin_Logs_List extends \WP_List_Table {

	/**
	 * Total aproximado de filas (false si no se ha calculado).
	 *
	 * @var int|bool
	 */
	public $approx_total = false;

	/**
	 * Aviso de la última acción masiva (cuántos registros se borraron), para pintarlo arriba.
	 *
	 * @var string
	 */
	public $aviso = '';

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'log',
				'plural'   => 'logs',
				'ajax'     => false,
				'screen'   => 'conv-logs',
			)
		);
	}

	public function get_columns(): array {
		return array(
			'cb'         => __( '<input type="checkbox">', 'convoca-core' ),
			'created_at' => __( 'Fecha', 'convoca-core' ),
			'level'      => __( 'Nivel', 'convoca-core' ),
			'context'    => __( 'Contexto', 'convoca-core' ),
			'message'    => __( 'Mensaje', 'convoca-core' ),
			'user_id'    => __( 'Usuario', 'convoca-core' ),
			'object_id'  => __( 'Objeto', 'convoca-core' ),
		);
	}

	public function get_sortable_columns(): array {
		return array(
			'created_at' => array( 'created_at', true ),
			'level'      => array( 'level', false ),
			'context'    => array( 'context', false ),
		);
	}

	/**
	 * Casilla de selección de la fila.
	 *
	 * Lleva nombre accesible (issue #164): un lector de pantalla anuncia qué registro se marca,
	 * con su fecha si la fila la trae.
	 *
	 * @param object{id: int|string, created_at?: string}|array{id?: int|string} $item Fila del listado.
	 */
	protected function column_cb( $item ): string {
		$id    = is_object( $item ) ? (int) $item->id : (int) ( $item['id'] ?? 0 );
		$fecha = '';
		if ( is_object( $item ) && ! empty( $item->created_at ) ) {
			$ts    = strtotime( (string) $item->created_at );
			$fecha = $ts ? wp_date( 'd/m/Y H:i', $ts ) : '';
		}
		$etiqueta = '' !== $fecha
			? sprintf(
				/* translators: %s: date and time of the log entry. */
				__( 'Seleccionar registro del %s', 'convoca-core' ),
				$fecha
			)
			: sprintf(
				/* translators: %d: log entry identifier. */
				__( 'Seleccionar registro #%d', 'convoca-core' ),
				$id
			);

		return sprintf(
			'<input type="checkbox" name="log_ids[]" value="%d" aria-label="%s">',
			$id,
			esc_attr( $etiqueta )
		);
	}

	/**
	 * Fecha de la entrada.
	 *
	 * @param mixed $item
	 */
	protected function column_created_at( $item ): string {
		return '<strong>' . esc_html( (string) wp_date( 'd/m/Y H:i:s', (int) strtotime( (string) $item->created_at ) ) ) . '</strong>';
	}

	/**
	 * Nivel de la entrada.
	 *
	 * @param mixed $item
	 */
	protected function column_level( $item ): string {
		return Utils::render_log_level_badge( $item->level );
	}

	/**
	 * Contexto de la entrada.
	 *
	 * @param mixed $item
	 */
	protected function column_context( $item ): string {
		return '<code style="background:#f1f5f9;color:#475569;padding:2px 6px;border-radius:4px;">' . esc_html( $item->context ) . '</code>';
	}

	/**
	 * Mensaje de la entrada.
	 *
	 * El «ver más» es un `<button type="button">` (issue #165): un enlace o botón real entra en el
	 * orden de Tab y se activa con Intro/Espacio; antes era un `<span>` que solo respondía al ratón.
	 *
	 * @param mixed $item
	 */
	protected function column_message( $item ): string {
		$msg = esc_html( mb_substr( $item->message, 0, 200 ) );
		if ( mb_strlen( $item->message ) > 200 ) {
			$msg .= ' <button type="button" class="view-log-detail convoca-link-button" data-log-message="' . esc_attr( $item->message ) . '">' . esc_html__( 'ver más', 'convoca-core' ) . '</button>';
		}
		return $msg;
	}

	/**
	 * Usuario que originó la entrada.
	 *
	 * @param mixed $item
	 */
	protected function column_user_id( $item ): string {
		if ( ! $item->user_id ) {
			return '<span style="color:#94a3b8;">—</span>';
		}
		$u = get_userdata( $item->user_id );
		return $u ? esc_html( $u->display_name ) : '#' . $item->user_id;
	}

	/**
	 * Objeto afectado.
	 *
	 * @param mixed $item
	 */
	protected function column_object_id( $item ): string {
		return $item->object_id ? '<span style="background:#e0f2fe;color:#0369a1;padding:2px 5px;border-radius:4px;font-size:11px;">#' . (int) $item->object_id . '</span>' : '<span style="color:#94a3b8;">—</span>';
	}

	public function get_bulk_actions(): array {
		return array(
			'delete'   => __( 'Eliminar seleccionados', 'convoca-core' ),
			'purge_30' => __( 'Purgar > 30 días', 'convoca-core' ),
		);
	}

	public function prepare_items(): void {
		global $wpdb;
		$table    = $wpdb->prefix . 'convoca_logs';
		$per_page = 40;
		$page     = $this->get_pagenum();

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );
		$this->process_bulk_action();

		$where = array( '1=1' );
		$args  = array();

		// Filters. La URL (GET) manda tras el redirect de #163; se mira POST como respaldo para
		// el render que sigue a una acción en bloque, que reenvía los filtros como campos ocultos.
		$fuente = static fn( string $clave ): string => sanitize_text_field(
			wp_unslash( (string) ( $_GET[ $clave ] ?? $_POST[ $clave ] ?? '' ) )
		);

		$filter_context   = $fuente( 'filter_context' );
		$filter_level     = $fuente( 'filter_level' );
		$filter_date_from = $fuente( 'filter_date_from' );
		$filter_date_to   = $fuente( 'filter_date_to' );
		$search           = $fuente( 's' );

		if ( $filter_context ) {
			$where[] = 'context = %s';
			$args[]  = $filter_context; }
		if ( $filter_level ) {
			$where[] = 'level = %s';
			$args[]  = $filter_level; }
		if ( $filter_date_from ) {
			$where[] = 'created_at >= %s';
			$args[]  = $filter_date_from . ' 00:00:00'; }
		if ( $filter_date_to ) {
			$where[] = 'created_at <= %s';
			$args[]  = $filter_date_to . ' 23:59:59'; }
		if ( $search ) {
			$where[] = '(message LIKE %s OR context LIKE %s)';
			$args[]  = '%' . $wpdb->esc_like( $search ) . '%';
			$args[]  = '%' . $wpdb->esc_like( $search ) . '%';
		}

		$where_clause = implode( ' AND ', $where );
		$offset       = ( $page - 1 ) * $per_page;

		// El contador aproximado de `information_schema` solo se usa en tablas grandes de verdad
		// (issue #174): con 132 filas aparecía el aviso permanente «es aproximado para tablas
		// grandes (>10.000 filas)». Por debajo del umbral se cuenta exacto.
		$total = 0;
		if ( empty( $args ) ) {
			$approx = (int) $wpdb->get_var( "SELECT TABLE_ROWS FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table'" );
			if ( $approx > 10000 ) {
				$total              = $approx;
				$this->approx_total = true;
			} else {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- nombre de tabla propio, sin input.
				$total = (int) $wpdb->get_var( "SELECT COUNT(id) FROM $table" );
			}
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $where_clause se compone solo con fragmentos fijos y marcadores, y los valores van en $args.
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(id) FROM $table WHERE $where_clause", $args ) );
		}

		/*
		 * El orden se valida contra **las columnas que la tabla ofrece**, no contra la forma del texto
		 * (core#128). `sanitize_sql_orderby()` evita la inyección, pero deja pasar cualquier nombre:
		 * `?orderby=level` producía `ORDER BY level DESC`, que en esta tabla no existe, y el listado
		 * salía vacío sin ningún error. Y `?order=created_at` metía una columna donde va la dirección.
		 *
		 * `get_sortable_columns()` es la lista de lo que se puede ordenar; lo demás cae al valor por
		 * defecto. De paso, nadie puede ordenar por una columna sin índice.
		 */
		$ordenables = array_keys( $this->get_sortable_columns() );
		$pedido     = sanitize_key( (string) ( $_GET['orderby'] ?? '' ) );

		$orderby = in_array( $pedido, $ordenables, true ) ? $pedido : 'created_at';

		$direccion = strtoupper( sanitize_text_field( wp_unslash( (string) ( $_GET['order'] ?? '' ) ) ) );
		$order     = in_array( $direccion, array( 'ASC', 'DESC' ), true ) ? $direccion : 'DESC';

		$sql       = "SELECT * FROM $table WHERE $where_clause ORDER BY $orderby $order LIMIT %d OFFSET %d";
		$full_args = array_merge( $args, array( $per_page, $offset ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is dynamically built with placeholders; $wpdb->prepare handles all $full_args via spread
		$results     = $wpdb->get_results( $wpdb->prepare( $sql, $full_args ) );
		$this->items = is_array( $results ) ? $results : array();

		// Ajustar paginación cuando approx_total da un valor inflado.
		// (information_schema.TABLE_ROWS es aproximado en InnoDB)
		$actual_count = count( $this->items );
		if ( $this->approx_total && $actual_count < $per_page && $page === 1 ) {
			$total = $actual_count;
		} elseif ( $this->approx_total && $actual_count === 0 ) {
			$total = 0;
		}

		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
	}

	public function process_bulk_action(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'convoca_logs';

		if ( $this->current_action() === 'delete' && isset( $_POST['log_ids'] ) ) {
			check_admin_referer( 'bulk-logs' );
			$ids = array_map( 'absint', (array) $_POST['log_ids'] );
			if ( ! empty( $ids ) ) {
				$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
				// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $placeholders son %d generados sobre $ids (ya pasados por absint).
				$borrados    = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE id IN ($placeholders)", $ids ) );
				$this->aviso = sprintf(
					/* translators: %d: number of deleted log entries. */
					_n( '%d registro eliminado.', '%d registros eliminados.', $borrados, 'convoca-core' ),
					$borrados
				);
			}
		}

		if ( $this->current_action() === 'purge_30' ) {
			check_admin_referer( 'bulk-logs' );
			$date    = wp_date( 'Y-m-d H:i:s', strtotime( '-30 days' ) );
			$deleted = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE created_at < %s", $date ) );
			if ( $deleted ) {
				\Convoca\Core\Logger::info( "Purga manual: $deleted registros antiguos eliminados.", 'System' );
			}
			$this->aviso = sprintf(
				/* translators: %d: number of purged log entries. */
				_n( '%d registro antiguo purgado.', '%d registros antiguos purgados.', $deleted, 'convoca-core' ),
				$deleted
			);
		}
	}

	/**
	 * Override display with safe guard para contextos sin admin screen (WP-CLI, REST).
	 */
	public function display(): void {
		if ( $this->screen === null ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'La vista de logs requiere el panel de administración.', 'convoca-core' ) . '</p></div>';
			return;
		}
		parent::display();
	}

	public function extra_tablenav( $which ): void {
		if ( $which !== 'top' ) {
			return;
		}

		$filter_context   = sanitize_text_field( wp_unslash( (string) ( $_GET['filter_context'] ?? $_POST['filter_context'] ?? '' ) ) );
		$filter_level     = sanitize_text_field( wp_unslash( (string) ( $_GET['filter_level'] ?? $_POST['filter_level'] ?? '' ) ) );
		$filter_date_from = sanitize_text_field( wp_unslash( (string) ( $_GET['filter_date_from'] ?? $_POST['filter_date_from'] ?? '' ) ) );
		$filter_date_to   = sanitize_text_field( wp_unslash( (string) ( $_GET['filter_date_to'] ?? $_POST['filter_date_to'] ?? '' ) ) );

		global $wpdb;
		$table    = $wpdb->prefix . 'convoca_logs';
		$contexts = $wpdb->get_col( "SELECT DISTINCT context FROM $table ORDER BY context" );
		$levels   = array( 'info', 'warning', 'error', 'success' );
		wp_nonce_field( 'bulk-logs' );
		?>
		<div class="alignleft actions" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
			<select name="filter_context" aria-label="<?php esc_attr_e( 'Filtrar por plugin', 'convoca-core' ); ?>">
				<option value=""><?php esc_html_e( 'Todos los plugins', 'convoca-core' ); ?></option>
				<?php foreach ( $contexts as $c ) : ?>
					<option value="<?php echo esc_attr( $c ); ?>" <?php selected( $filter_context, $c ); ?>><?php echo esc_html( $c ); ?></option>
				<?php endforeach; ?>
			</select>
			<select name="filter_level" aria-label="<?php esc_attr_e( 'Filtrar por nivel', 'convoca-core' ); ?>">
				<option value=""><?php esc_html_e( 'Todos los niveles', 'convoca-core' ); ?></option>
				<?php foreach ( $levels as $l ) : ?>
					<option value="<?php echo esc_attr( $l ); ?>" <?php selected( $filter_level, $l ); ?>><?php echo esc_html( Utils::log_level_label( $l ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<input type="date" name="filter_date_from" value="<?php echo esc_attr( $filter_date_from ); ?>" aria-label="<?php esc_attr_e( 'Desde', 'convoca-core' ); ?>">
			<input type="date" name="filter_date_to" value="<?php echo esc_attr( $filter_date_to ); ?>" aria-label="<?php esc_attr_e( 'Hasta', 'convoca-core' ); ?>">
			<?php submit_button( __( 'Filtrar', 'convoca-core' ), 'convoca-btn convoca-btn-outline', 'filter_action', false ); ?>
		</div>
		<?php
	}
}
