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
 * Convoca Internal Notifications System.
 *
 * Stores notifications per user and displays a bell icon
 * in the admin bar with a dropdown of unread items.
 *
 * @package Convoca\Core
 */

namespace Convoca\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Notifications {

	const META_KEY = '_convoca_notifications';

	/**
	 * Initialize hooks.
	 */
	public static function init(): void {
		// Admin bar bell icon.
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar_bell' ), 100 );
		add_action( 'wp_ajax_convoca_notifications_mark_read', array( __CLASS__, 'ajax_mark_read' ) );
		add_action( 'wp_ajax_convoca_notifications_dismiss', array( __CLASS__, 'ajax_dismiss' ) );

		// CSS del dropdown — registrado AQUÍ (no dentro de admin_bar_bell, que corre
		// al final del body vía admin_bar_menu y ya es tarde para admin_head/wp_head).
		add_action( 'wp_head', array( __CLASS__, 'enqueue_styles' ) );
		add_action( 'admin_head', array( __CLASS__, 'enqueue_styles' ) );

		// Event hooks.
		// Dos productores, un mismo aviso: el formulario público emite el singular y
		// `Process_Member` el plural (core#59). Se escuchan los dos.
		add_action( 'convoca_member_created', array( __CLASS__, 'on_member_created' ), 10, 2 );
		add_action( 'convoca_members_created', array( __CLASS__, 'on_member_created' ), 10, 2 );
		add_action( 'convoca_gateway_payment_failed', array( __CLASS__, 'on_payment_failed' ), 10, 2 );
		add_action( 'convoca_members_hours_submitted', array( __CLASS__, 'on_hours_submitted' ), 10, 2 );
		add_action( 'convoca_inscripcion_pendiente_pago', array( __CLASS__, 'on_inscripcion_pendiente' ), 10, 2 );
		add_action( 'convoca_voluntario_pendiente', array( __CLASS__, 'on_voluntario_pendiente' ), 10 );
		add_action( 'convoca_members_unsubscribe_request', array( __CLASS__, 'on_unsubscribe_request' ), 10 );

		// Enhanced hooks: push + member notifications.
		add_action( 'convoca_voluntario_aprobado', array( __CLASS__, 'on_voluntario_aprobado' ), 10 );
	}

	/* ── Storage ── */

	/**
	 * Añade un aviso a los usuarios que deben verlo.
	 *
	 * Antes iba a `administrator` **y** `monitor_actividad` siempre: un monitor de actividades recibía
	 * el nombre de quien pide la baja y los pagos fallidos, que no gestiona ni le tocan (core#136).
	 * Ahora cada aviso declara la capacidad que da derecho a verlo, y sin capacidad solo llega a los
	 * administradores.
	 *
	 * @param string   $title        Título del aviso.
	 * @param string   $url          Enlace.
	 * @param string   $type         info|warning|error.
	 * @param string[] $capabilities Capacidades que dan derecho a recibirlo. Vacío = solo administradores.
	 */
	public static function add( string $title, string $url, string $type = 'info', array $capabilities = array() ): void {
		$admins       = self::destinatarios_de( $capabilities );
		$notification = array(
			'id'    => uniqid( 'convoca_', true ),
			'title' => $title,
			'url'   => $url,
			'type'  => $type,
			'time'  => current_time( 'mysql' ),
			'read'  => false,
		);

		foreach ( $admins as $user_id ) {
			$notifications = get_user_meta( $user_id, self::META_KEY, true ) ?: array();
			array_unshift( $notifications, $notification );
			// Keep max 50 per user.
			$notifications = array_slice( $notifications, 0, 50 );
			update_user_meta( $user_id, self::META_KEY, $notifications );
		}
	}

	/**
	 * Quién recibe un aviso, según la capacidad que lo justifica.
	 *
	 * Se miran solo los roles que pueden tener avisos (administrador, monitor de actividades y
	 * responsable de tienda) y se comprueba la capacidad con `user_can()`, que es la única fuente de
	 * verdad: el mapa de roles de `Capabilities` puede cambiar y una lista copiada aquí se quedaría
	 * vieja.
	 *
	 * @param string[] $capabilities Capacidades que dan derecho al aviso.
	 * @return int[]
	 */
	private static function destinatarios_de( array $capabilities ): array {
		$candidatos = get_users(
			array(
				'role__in' => array( 'administrator', 'monitor_actividad', 'shop_manager' ),
				'fields'   => 'ID',
			)
		);

		if ( empty( $capabilities ) ) {
			// Sin capacidad declarada, administradores por **rol**: es la definición de administrador y
			// no depende de que alguien haya repartido `manage_options` a mano.
			$admins = get_users(
				array(
					'role__in' => array( 'administrator' ),
					'fields'   => 'ID',
				)
			);
			return array_map( 'intval', $admins );
		}

		$destinatarios = array();
		foreach ( $candidatos as $user_id ) {
			foreach ( $capabilities as $capacidad ) {
				if ( user_can( (int) $user_id, $capacidad ) ) {
					$destinatarios[] = (int) $user_id;
					break;
				}
			}
		}

		return $destinatarios;
	}

	/* ── Member Notifications (post meta) ── */

	/**
	 * Add a notification for a specific member (saves as post meta).
	 */
	public static function add_member( int $member_id, string $title, string $url = '', string $type = 'info' ): void {
		$notification = array(
			'id'    => uniqid( 'convoca_m_', true ),
			'title' => $title,
			'url'   => $url,
			'type'  => $type,
			'time'  => current_time( 'mysql' ),
			'read'  => false,
		);

		$notifications = get_post_meta( $member_id, self::META_KEY, true ) ?: array();
		array_unshift( $notifications, $notification );
		// Keep max 50 per member.
		$notifications = array_slice( $notifications, 0, 50 );
		update_post_meta( $member_id, self::META_KEY, $notifications );
	}

	/**
	 * Get notifications for a specific member.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_member( int $member_id, int $limit = 10 ): array {
		$all = get_post_meta( $member_id, self::META_KEY, true ) ?: array();
		return array_slice( $all, 0, $limit );
	}

	/**
	 * Count unread notifications for a specific member.
	 */
	public static function count_member_unread( int $member_id ): int {
		$all = get_post_meta( $member_id, self::META_KEY, true ) ?: array();
		return count( array_filter( $all, fn( $n ) => empty( $n['read'] ) ) );
	}

	/**
	 * Mark a member notification as read.
	 */
	public static function mark_member_read( int $member_id, string $notification_id ): void {
		$notifications = get_post_meta( $member_id, self::META_KEY, true ) ?: array();
		foreach ( $notifications as &$n ) {
			if ( $n['id'] === $notification_id ) {
				$n['read'] = true;
				break;
			}
		}
		update_post_meta( $member_id, self::META_KEY, $notifications );
	}

	/**
	 * Mark all member notifications as read.
	 */
	public static function mark_member_all_read( int $member_id ): void {
		$notifications = get_post_meta( $member_id, self::META_KEY, true ) ?: array();
		foreach ( $notifications as &$n ) {
			$n['read'] = true;
		}
		update_post_meta( $member_id, self::META_KEY, $notifications );
	}

	/**
	 * Get notifications for the current user.
	 *
	 * @return array<string, mixed>
	 */
	public static function get( int $limit = 10, bool $unread_only = false ): array {
		$all = get_user_meta( get_current_user_id(), self::META_KEY, true ) ?: array();
		if ( $unread_only ) {
			$all = array_filter( $all, fn( $n ) => empty( $n['read'] ) );
		}
		return array_slice( $all, 0, $limit );
	}

	/**
	 * Count unread notifications.
	 */
	public static function count_unread(): int {
		$all = get_user_meta( get_current_user_id(), self::META_KEY, true ) ?: array();
		return count( array_filter( $all, fn( $n ) => empty( $n['read'] ) ) );
	}

	/* ── Admin Bar Bell ── */

	public static function admin_bar_bell( \WP_Admin_Bar $wp_admin_bar ): void {
		if ( ! is_admin() || ! is_user_logged_in() ) {
			return;
		}

		$count  = self::count_unread();
		$unread = self::get( 5, true );
		$badge  = $count > 0 ? ' <span class="conv-bell-count" aria-hidden="true">' . $count . '</span>' : '';

		// La campana es un enlace enfocable con nombre accesible (issue #175): antes era un
		// `<div>` sin `href` que no entraba en el orden de Tab y solo se abría con ratón. La
		// barra de WordPress da a los nodos con hijos la clase `menupop`, cuyo teclado
		// (Intro/Espacio para abrir, Escape para cerrar) ya atiende `admin-bar.js`.
		$etiqueta = sprintf(
			/* translators: %d: number of unread notifications. */
			__( 'Notificaciones (%d)', 'convoca-core' ),
			$count
		);

		$wp_admin_bar->add_node(
			array(
				'id'     => 'conv-notifications',
				'title'  => '<span class="screen-reader-text">' . esc_html( $etiqueta ) . '</span>'
					. '<span class="conv-bell-icon' . ( $count > 0 ? ' conv-bell-has-unread' : '' ) . '" aria-hidden="true">🔔</span>'
					. $badge,
				'href'   => '#',
				'parent' => 'top-secondary',
			)
		);

		// Dropdown.
		$wp_admin_bar->add_node(
			array(
				'id'     => 'conv-notifications-list',
				'parent' => 'conv-notifications',
				'title'  => self::render_dropdown( $unread, $count ),
			)
		);
	}

	/**
	 * Pinta el desplegable de avisos.
	 *
	 * @param array<string, mixed> $notifications
	 */
	private static function render_dropdown( array $notifications, int $total ): string {
		$html  = '<div class="conv-notif-dropdown">';
		$html .= '<div class="conv-notif-header">';
		/* translators: %d: number of notifications */
		$html .= '<strong>' . sprintf( __( 'Notificaciones (%d)', 'convoca-core' ), $total ) . '</strong>';
		if ( $total > 0 ) {
			$html .= ' <a href="#" class="conv-notif-mark-all" style="float:right;font-size:12px;">' . __( 'Marcar todas leídas', 'convoca-core' ) . '</a>';
		}
		$html .= '</div>';
		$html .= '<div class="conv-notif-list">';

		if ( empty( $notifications ) ) {
			$html .= '<div class="conv-notif-empty">' . __( 'No hay notificaciones.', 'convoca-core' ) . '</div>';
		} else {
			foreach ( $notifications as $n ) {
				$class = empty( $n['read'] ) ? 'conv-notif-item conv-notif-unread' : 'conv-notif-item';
				$icon  = match ( $n['type'] ?? 'info' ) {
					'success' => '✅',
					'warning' => '⚠️',
					'error'   => '❌',
					default   => 'ℹ️',
				};
				$html .= '<div class="' . $class . '" data-id="' . esc_attr( $n['id'] ) . '">';
				$html .= '<a href="' . esc_url( $n['url'] ) . '" class="conv-notif-link">';
				$html .= '<span class="conv-notif-icon">' . $icon . '</span>';
				$html .= '<span class="conv-notif-title">' . esc_html( $n['title'] ) . '</span>';
				$html .= '<span class="conv-notif-time">' . human_time_diff( strtotime( $n['time'] ), current_datetime()->getTimestamp() ) . ' ' . __( 'atrás', 'convoca-core' ) . '</span>';
				$html .= '</a>';
				$html .= '<a href="#" class="conv-notif-dismiss" title="' . __( 'Descartar', 'convoca-core' ) . '">✕</a>';
				$html .= '</div>';
			}
		}

		$html .= '</div>';
		$html .= '<div class="conv-notif-footer">';
		$html .= '<a href="' . esc_url( admin_url( 'admin.php?page=conv-notificaciones' ) ) . '">' . __( 'Ver todas', 'convoca-core' ) . '</a>';
		$html .= '</div>';
		$html .= '</div>';

		return $html;
	}

	public static function enqueue_styles(): void {
		?>
		<style>
		#wp-admin-bar-conv-notifications .conv-bell-icon { font-size: 18px; line-height: 26px; }
		#wp-admin-bar-conv-notifications .conv-bell-has-unread { animation: conv-bell-ring 0.5s ease 3; }
		@keyframes conv-bell-ring { 0%,100%{transform:rotate(0)} 25%{transform:rotate(15deg)} 75%{transform:rotate(-15deg)} }
		#wp-admin-bar-conv-notifications .conv-bell-count {
			display: inline-block; background: #dc3232; color: #fff; border-radius: 50%;
			padding: 1px 6px; font-size: 10px; font-weight: 700; line-height: 16px;
			min-width: 16px; text-align: center; vertical-align: top; margin-left: -2px;
		}
		#wpadminbar .conv-notif-dropdown { width: 320px !important; max-width: 320px; max-height: 400px; overflow-y: auto; font-size: 13px; }
		#wpadminbar .conv-notif-dropdown, #wpadminbar .conv-notif-dropdown * { box-sizing: border-box; }
		/* Neutralizar la estructura de submenú nativa de la admin bar para este menú:
			el .ab-item interno tiene height fija (26px) y el .ab-sub-wrapper pinta su
			fondo negro sin crecer -> se veía un segundo marco negro bajo el panel. */
		#wp-admin-bar-conv-notifications .ab-sub-wrapper,
		#wp-admin-bar-conv-notifications .ab-sub-wrapper .ab-submenu,
		#wp-admin-bar-conv-notifications .ab-sub-wrapper .ab-submenu li,
		#wp-admin-bar-conv-notifications .ab-sub-wrapper .ab-submenu li .ab-item {
			background: transparent !important;
			box-shadow: none !important;
			border: 0 !important;
			height: auto !important;
			min-height: 0 !important;
			line-height: normal !important;
			padding: 0 !important;
			margin: 0 !important;
			overflow: visible !important;
			width: auto !important;
			min-width: 0 !important;
			color: #1d2327 !important;
		}
		#wp-admin-bar-conv-notifications .ab-sub-wrapper { position: absolute; left: auto; right: 0; }
		#wpadminbar .conv-notif-dropdown { background: #fff; border: 1px solid #c3c4c7; border-radius: 4px; box-shadow: 0 6px 18px rgba(0, 0, 0, 0.25); }
		#wpadminbar .conv-notif-dropdown .conv-notif-header { padding: 10px 12px; border-bottom: 1px solid #e0e0e0; background: #f8f9fa; white-space: normal; }
		#wpadminbar .conv-notif-dropdown .conv-notif-header a { text-decoration: none; }
		#wpadminbar .conv-notif-dropdown .conv-notif-header strong { color: #1d2327; }
		#wpadminbar .conv-notif-dropdown .conv-notif-list { max-height: 300px; overflow-y: auto; white-space: normal; }
		#wpadminbar .conv-notif-dropdown .conv-notif-empty { padding: 20px; text-align: center; color: #999; }
		#wpadminbar .conv-notif-dropdown .conv-notif-item { display: flex; align-items: center; border-bottom: 1px solid #f0f0f1; padding: 0; width: 100%; }
		#wpadminbar .conv-notif-dropdown .conv-notif-unread { background: #f0f7ff; }
		#wpadminbar .conv-notif-dropdown .conv-notif-link { display: flex; align-items: center; gap: 8px; padding: 10px 12px; text-decoration: none; flex: 1; color: #1d2327; min-width: 0; max-width: 100%; }
		#wpadminbar .conv-notif-dropdown .conv-notif-link:hover { background: #f0f0f1; }
		#wpadminbar .conv-notif-dropdown .conv-notif-link, #wpadminbar .conv-notif-dropdown .conv-notif-link * { color: #1d2327 !important; }
		#wpadminbar .conv-notif-dropdown .conv-notif-icon { flex-shrink: 0; font-size: 16px; }
		#wpadminbar .conv-notif-dropdown .conv-notif-title { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 12px; line-height: 1.3; }
		#wpadminbar .conv-notif-dropdown .conv-notif-time { flex-shrink: 0; display: block; font-size: 10px; color: #999; margin-top: 2px; white-space: nowrap; }
		#wpadminbar .conv-notif-dropdown .conv-notif-dismiss { padding: 10px; color: #999; text-decoration: none; cursor: pointer; flex-shrink: 0; }
		#wpadminbar .conv-notif-dropdown .conv-notif-dismiss:hover { color: #dc3232; }
		#wpadminbar .conv-notif-dropdown .conv-notif-footer { padding: 8px 12px; text-align: center; border-top: 1px solid #e0e0e0; background: #f8f9fa; white-space: normal; }
		#wpadminbar .conv-notif-dropdown .conv-notif-footer a { text-decoration: none; font-weight: 600; color: #2271b1; }
		</style>
		<script>
		(function() {
			document.addEventListener('click', function(e) {
				// Mark as read on link click.
				var link = e.target.closest('.conv-notif-link');
				if (link) {
					var item = link.closest('.conv-notif-item');
					if (item && item.classList.contains('conv-notif-unread')) {
						var id = item.dataset.id;
						var fd = new FormData();
						fd.append('action', 'convoca_notifications_mark_read');
						fd.append('id', id);
						fd.append('nonce', '<?php echo esc_attr( wp_create_nonce( 'convoca_notifications_ajax' ) ); ?>');
						fetch(ajaxurl, { method: 'POST', body: fd });
						item.classList.remove('conv-notif-unread');
						}
						}
						// Dismiss single.
						var dismiss = e.target.closest('.conv-notif-dismiss');
						if (dismiss) {
						e.preventDefault();
						var item = dismiss.closest('.conv-notif-item');
						if (item) {
						var id = item.dataset.id;
						var fd = new FormData();
						fd.append('action', 'convoca_notifications_dismiss');
						fd.append('id', id);
						fd.append('nonce', '<?php echo esc_attr( wp_create_nonce( 'convoca_notifications_ajax' ) ); ?>');
						fetch(ajaxurl, { method: 'POST', body: fd }).then(function() { item.remove(); });
					}
				}
				// Mark all read.
				var markAll = e.target.closest('.conv-notif-mark-all');
				if (markAll) {
					e.preventDefault();
					document.querySelectorAll('.conv-notif-item.conv-notif-unread').forEach(function(item) {
						var id = item.dataset.id;
						var fd = new FormData();
						fd.append('action', 'convoca_notifications_mark_read');
						fd.append('id', id);
						fd.append('nonce', '<?php echo esc_attr( wp_create_nonce( 'convoca_notifications_ajax' ) ); ?>');
						fetch(ajaxurl, { method: 'POST', body: fd });
						item.classList.remove('conv-notif-unread');
					});
				}
			});
		})();
		</script>
		<?php
	}

	/* ── AJAX ── */

	public static function ajax_mark_read(): void {
		check_ajax_referer( 'convoca_notifications_ajax', 'nonce' );
		if ( ! is_user_logged_in() ) {
			return;
		}
		$id = sanitize_text_field( wp_unslash( $_POST['id'] ?? '' ) );
		if ( ! $id ) {
			return;
		}

		$notifications = get_user_meta( get_current_user_id(), self::META_KEY, true ) ?: array();
		foreach ( $notifications as &$n ) {
			if ( $n['id'] === $id ) {
				$n['read'] = true;
				break;
			}
		}
		update_user_meta( get_current_user_id(), self::META_KEY, $notifications );
		wp_send_json_success();
	}

	public static function ajax_dismiss(): void {
		check_ajax_referer( 'convoca_notifications_ajax', 'nonce' );
		if ( ! is_user_logged_in() ) {
			return;
		}
		$id = sanitize_text_field( wp_unslash( $_POST['id'] ?? '' ) );
		if ( ! $id ) {
			return;
		}

		$notifications = get_user_meta( get_current_user_id(), self::META_KEY, true ) ?: array();
		$notifications = array_filter( $notifications, fn( $n ) => $n['id'] !== $id );
		update_user_meta( get_current_user_id(), self::META_KEY, array_values( $notifications ) );
		wp_send_json_success();
	}

	/* ── Event Hooks ── */

	/**
	 * Aviso al crear un socio.
	 *
	 * @param int                $member_id Id del socio.
	 * @param array<string, mixed> $data    Datos del socio.
	 */
	public static function on_member_created( int $member_id, array $data ): void {
		/* translators: %s: member name */
		$title = sprintf( __( 'Nuevo socio pendiente: %s', 'convoca-core' ), $data['nombre'] ?? '' );
		$url   = admin_url( 'admin.php?page=conv-members&member_id=' . $member_id );

		self::add( $title, $url, 'info' );
		self::push( __( 'Nuevo socio', 'convoca-core' ), $title );
	}

	public static function on_payment_failed( int $pago_id, string $order_id ): void {
		/* translators: %s: order ID */
		$title = sprintf( __( 'Pago fallido: %s', 'convoca-core' ), $order_id );
		$url   = admin_url( 'admin.php?page=conv-gateway-payments-detail&id=' . $pago_id );

		self::add( $title, $url, 'error', array( 'convoca_manage_payments' ) );
		self::push( __( 'Pago fallido', 'convoca-core' ), $title, 'urgent', array( 'warning' ) );

		// Also notify the member if we can find the member ID from the pago.
		$member_id = get_post_meta( $pago_id, '_convoca_origin_id', true );
		if ( $member_id ) {
			self::add_member(
				(int) $member_id,
				/* translators: %s: order ID */
				sprintf( __( '❌ Tu pago (%s) no pudo procesarse. Revisa tu método de pago.', 'convoca-core' ), $order_id ),
				'',
				'error'
			);
		}
	}

	public static function on_hours_submitted( int $record_id, string $member_name ): void {
		/* translators: %s: member name */
		$title = sprintf( __( 'Horas pendientes de aprobar: %s', 'convoca-core' ), $member_name );
		$url   = admin_url( 'admin.php?page=conv-horas' );

		self::add( $title, $url, 'warning', array( 'convoca_manage_hours' ) );
		self::push( __( 'Horas voluntariado', 'convoca-core' ), $title, 'default', array( 'clock' ) );
	}

	public static function on_inscripcion_pendiente( int $inscripcion_id, string $nombre ): void {
		/* translators: %s: person name */
		$title = sprintf( __( 'Inscripción pendiente de pago: %s', 'convoca-core' ), $nombre );
		$url   = admin_url( 'admin.php?page=convoca-core-enroll&inscripcion_id=' . $inscripcion_id );

		self::add( $title, $url, 'warning', array( 'manage_inscripciones' ) );
		self::push( __( 'Pago pendiente', 'convoca-core' ), $title, 'high', array( 'warning' ) );

		// Try to find the member related to this inscription.
		$email = get_post_meta( $inscripcion_id, '_convoca_email', true );
		if ( $email ) {
			$members = get_posts(
				array(
					'post_type'      => 'miembro',
					'posts_per_page' => 1,
					'meta_query'     => array(
						array(
							'key'   => '_convoca_email',
							'value' => $email,
						),
					),
					'fields'         => 'ids',
				)
			);
			if ( ! empty( $members ) ) {
				self::add_member(
					(int) $members[0],
					sprintf( __( '⚠️ Tienes una inscripción pendiente de pago. Revisa tu panel para completarla.', 'convoca-core' ), $nombre ),
					'',
					'warning'
				);
			}
		}
	}

	public static function on_voluntario_pendiente( int $user_id ): void {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}

		/* translators: %s: user display name */
		$title = sprintf( __( 'Nueva solicitud de voluntariado: %s', 'convoca-core' ), $user->display_name );
		$url   = admin_url( 'edit.php?post_type=centro_turno&page=convoca_shifts_voluntarios_pendientes' );

		self::add( $title, $url, 'info', array( 'convoca_shifts_manage_turnos' ) );
		self::push( __( 'Voluntariado', 'convoca-core' ), $title, 'high', array( 'raising_hand' ) );
	}

	public static function on_unsubscribe_request( int $member_id ): void {
		$post = get_post( $member_id );
		if ( ! $post ) {
			return;
		}

		/* translators: %s: post title */
		$title = sprintf( __( 'Solicitud de baja: %s', 'convoca-core' ), $post->post_title );
		$url   = admin_url( 'admin.php?page=conv-members&id=' . $member_id );

		self::add( $title, $url, 'warning' );
		self::push( __( 'Solicitud de baja', 'convoca-core' ), $title, 'high', array( 'warning' ) );
	}

	/**
	 * Fired when a volunteer is approved.
	 * Notifies the member via their member panel.
	 */
	public static function on_voluntario_aprobado( int $user_id ): void {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}

		// Try to find the member by email.
		$members = get_posts(
			array(
				'post_type'      => 'miembro',
				'posts_per_page' => 1,
				'meta_query'     => array(
					array(
						'key'   => '_convoca_email',
						'value' => $user->user_email,
					),
				),
				'fields'         => 'ids',
			)
		);

		if ( ! empty( $members ) ) {
			self::add_member(
				(int) $members[0],
				__( '🎉 ¡Tu solicitud de voluntariado ha sido aprobada! Bienvenido/a al equipo.', 'convoca-core' ),
				'',
				'success'
			);
		}
	}

	/* ── Push helper ── */

	/**
	 * Helper to send push notification.
	 *
	 * @param array<int, string> $tags
	 */
	private static function push( string $title, string $message, string $priority = 'default', array $tags = array() ): void {
		if ( class_exists( '\Convoca\Core\Push_Notifier' ) ) {
			\Convoca\Core\Push_Notifier::notify_admins( $title, $message, $priority, $tags );
		}
	}
}
