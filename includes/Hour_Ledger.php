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
 * Ciclo de vida de las horas de voluntariado acreditadas (`registro_hora`).
 *
 * Un hecho de voluntariado —una asistencia a una actividad o un turno realizado— tiene
 * **un único** registro de horas, vinculado a su origen. Retirar el hecho lo **invalida**
 * (no lo borra) y volver a marcarlo lo **reactiva**, así que marcar/desmarcar nunca acumula.
 *
 * Los consumidores (Members, certificados, renovación) exigen `_convoca_estado = 'aprobada'`,
 * de modo que invalidar basta para que las horas dejen de contar sin tocar convoca-members.
 *
 * @package Convoca\Core
 */
namespace Convoca\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Hour_Ledger {

	/**
	 * Tipos de hecho de origen.
	 */
	const ORIGEN_INSCRIPCION = 'inscripcion';
	const ORIGEN_TURNO       = 'turno';

	/**
	 * Horas de una actividad a quien la imparte (monitor o responsable) sin estar inscrito (enroll#19).
	 *
	 * El libro identifica cada registro por origen + `origen_id`, y aquí el hecho es «esta persona en esta
	 * actividad», así que el id codifica los dos: `actividad × 1.000.000 + usuario`. Los ids de usuario de
	 * WordPress no llegan al millón ni de lejos; si algún día llegaran, la codificación habría que cambiarla.
	 */
	const ORIGEN_RESPONSABLE = 'responsable';

	/**
	 * Estados de una acreditación.
	 */
	const ESTADO_APROBADA = 'aprobada';
	const ESTADO_ANULADA  = 'anulada';

	/**
	 * Último motivo por el que `credit()` devolvió 0.
	 *
	 * Vacío si no hubo error; `datos` u `ocupado`.
	 *
	 * @var string
	 */
	private static string $ultimo_error = '';

	/**
	 * ¿Puede esta persona acreditar horas de voluntariado o monitorado?
	 *
	 * Decisión de producto (JC, 21/10/2026): **sin la gestión de personas no se acreditan horas**. El
	 * valor por defecto es que NO, y quien las gestiona (Convoca Members) contesta con el filtro. Así
	 * el núcleo no nombra a ningún addon y un sitio sin esa gestión no acredita nada, que es lo que se
	 * ha decidido (antes se acreditaba por el camino de los roles, que cada plugin se fabricaba).
	 *
	 * Ojo: los dos productores del libro (`enroll/Volunteer_Hour_Tracker` y `shifts/Hour_Sync`) tienen
	 * que preguntar aquí ANTES de escribir. Si aparece un tercero que no pregunta, se verá en la
	 * revisión de `credit()`.
	 *
	 * @param int $user_id Usuario de WordPress.
	 * @return bool
	 */
	public static function puede_acreditar_horas( int $user_id ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}

		/**
		 * ¿Quién puede acreditar horas?
		 *
		 * @param bool $puede   Por defecto no: el permiso lo aporta quien gestiona las personas.
		 * @param int  $user_id Usuario de WordPress.
		 */
		return (bool) apply_filters( 'convoca_can_credit_hours', false, $user_id );
	}

	/**
	 * Toma el cerrojo del hecho, reintentando un momento si está ocupado.
	 *
	 * @param string $clave Cerrojo.
	 * @return string|false Token, o `false` si sigue ocupado.
	 */
	private static function bloquear( string $clave ) {
		$lock = \Convoca\Core\Utils::acquire_lock( $clave, 30 );

		for ( $intento = 0; ! $lock && $intento < 3; $intento++ ) {
			usleep( 200000 ); // 0,2 s.
			$lock = \Convoca\Core\Utils::acquire_lock( $clave, 30 );
		}

		return $lock;
	}

	/**
	 * Reactiva la acreditación de un hecho que ya tenía registro (no se duplica).
	 *
	 * @param int                  $log_id Registro.
	 * @param array<string, mixed> $datos  origen, origen_id, user_id, hours y fecha.
	 * @return int Registro.
	 */
	private static function reactivar( int $log_id, array $datos ): int {
		$origen    = (string) ( $datos['origen'] ?? '' );
		$origen_id = (int) ( $datos['origen_id'] ?? 0 );
		$user_id   = (int) ( $datos['user_id'] ?? 0 );
		$hours     = (float) ( $datos['hours'] ?? 0 );
		$fecha     = (string) ( $datos['fecha'] ?? '' );

		update_post_meta( $log_id, '_convoca_horas', $hours );
		update_post_meta( $log_id, '_convoca_fecha', $fecha );
		update_post_meta( $log_id, '_convoca_estado', self::ESTADO_APROBADA );
		delete_post_meta( $log_id, '_convoca_anulada_en' );
		delete_post_meta( $log_id, '_convoca_anulada_motivo' );

		// Un registro anulado pudo quedar con otro autor o estado: se normaliza.
		update_post_meta( $log_id, '_convoca_usuario_id', $user_id );

		if ( 'publish' !== get_post_status( $log_id ) ) {
			wp_update_post(
				array(
					'ID'          => $log_id,
					'post_status' => 'publish',
				)
			);
		}

		self::link_origin( $log_id, $origen, $origen_id );

		Logger::info(
			sprintf( 'Acreditación reactivada: registro #%d (%s #%d, %.2f h)', $log_id, $origen, $origen_id, $hours ),
			'Core/HourLedger',
			$log_id
		);

		return $log_id;
	}

	/**
	 * Motivo del último fallo de `credit()`.
	 *
	 * @return string
	 */
	public static function ultimo_error(): string {
		return self::$ultimo_error;
	}

	/**
	 * Acredita las horas de un hecho: reutiliza su registro si ya existe (reactivándolo)
	 * y solo crea uno nuevo cuando el hecho no tiene acreditación previa.
	 *
	 * @param string $origen    Tipo de origen (`inscripcion` o `turno`).
	 * @param int    $origen_id ID del hecho (inscripción o turno).
	 * @param int    $user_id   Usuario que realizó el hecho.
	 * @param float  $hours     Horas acreditadas.
	 * @param array<string, mixed> $args      title, tareas, actividad_id, fecha.
	 * @return int ID del registro, o 0 si no se pudo acreditar.
	 */
	public static function credit( string $origen, int $origen_id, int $user_id, float $hours, array $args = array() ): int {
		self::$ultimo_error = '';

		if ( $origen_id <= 0 || $user_id <= 0 || $hours <= 0 ) {
			self::$ultimo_error = 'datos';
			return 0;
		}

		if ( ! post_type_exists( 'registro_hora' ) ) {
			Logger::warning(
				"Horas de voluntariado no registradas: el CPT 'registro_hora' no está disponible. Activa convoca-members.",
				'Core/HourLedger',
				$origen_id
			);
			return 0;
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return 0;
		}

		$fecha = (string) ( $args['fecha'] ?? wp_date( 'Y-m-d' ) );

		// Buscar e insertar son dos pasos: sin cerrojo, dos productores crean dos registros (core#45).
		// Si el cerrojo está ocupado se reintenta un momento antes de rendirse: un check-in doble o
		// un cerrojo huérfano dejaban a la persona sin horas y sin aviso (core#114). Cuando se
		// rinde, `ultimo_error()` dice que fue por ocupación, no porque no se pueda acreditar.
		$lock_key = 'hour_credit_' . $origen . '_' . $origen_id;
		$lock     = self::bloquear( $lock_key );

		if ( ! $lock ) {
			self::$ultimo_error = 'ocupado';

			Logger::warning(
				"Horas no acreditadas: el cerrojo de {$origen} #{$origen_id} sigue ocupado tras reintentar.",
				'Core/HourLedger',
				$origen_id
			);

			return 0;
		}

		$log_id = self::find( $origen, $origen_id );

		if ( $log_id ) {
			\Convoca\Core\Utils::release_lock( $lock_key );

			return self::reactivar(
				(int) $log_id,
				array(
					'origen'    => $origen,
					'origen_id' => $origen_id,
					'user_id'   => $user_id,
					'hours'     => $hours,
					'fecha'     => $fecha,
				)
			);
		}

		$log_id = wp_insert_post(
			array(
				'post_type'   => 'registro_hora',
				'post_status' => 'publish',
				'post_author' => $user_id,
				'post_title'  => (string) ( $args['title'] ?? sprintf( 'Horas %s #%d - %s', $origen, $origen_id, $user->display_name ) ),
			)
		);

		if ( ! $log_id ) {
			\Convoca\Core\Utils::release_lock( $lock_key );
			return 0;
		}

		update_post_meta( $log_id, '_convoca_usuario_id', $user_id );
		update_post_meta( $log_id, '_convoca_fecha', $fecha );
		update_post_meta( $log_id, '_convoca_horas', $hours );
		update_post_meta( $log_id, '_convoca_estado', self::ESTADO_APROBADA );
		update_post_meta( $log_id, '_convoca_actividad_id', (int) ( $args['actividad_id'] ?? 0 ) );
		update_post_meta( $log_id, '_convoca_tareas', (string) ( $args['tareas'] ?? '' ) );
		self::link_origin( $log_id, $origen, $origen_id );

		self::vincular_socio( $log_id, $user, $origen, $origen_id );

		\Convoca\Core\Utils::release_lock( $lock_key );
		return (int) $log_id;
	}

	/**
	 * Vincula el registro con la ficha de socio por correo.
	 *
	 * @param int      $log_id    Registro de horas.
	 * @param \WP_User $user      Usuario.
	 * @param string   $origen    Origen.
	 * @param int      $origen_id ID del origen.
	 * @return void
	 */
	private static function vincular_socio( int $log_id, \WP_User $user, string $origen, int $origen_id ): void {
		// Vínculo con el socio: Members lee `_convoca_member_id` (clave compartida).
		$members = get_posts(
			array(
				'post_type'      => 'miembro',
				'meta_key'       => '_convoca_email',
				'meta_value'     => $user->user_email,
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( ! empty( $members ) ) {
			// convoca-acoplamiento-ignore: el meta va sobre el registro del LIBRO (post propio del núcleo), no sobre la
			// ficha: es la referencia de qué socio son estas horas. Como acoplamiento es real (el nombre
			// del meta es de Members), queda a la vista para decidir en F1 si pasa al contrato.
			update_post_meta( $log_id, '_convoca_member_id', (int) $members[0] );
			return;
		}

		Logger::info(
			sprintf( 'Horas acreditadas sin socio vinculado (%s #%d): el usuario %d no tiene ficha de socio.', $origen, $origen_id, $user->ID ),
			'Core/HourLedger',
			$log_id
		);
	}

	/**
	 * Invalida la acreditación de un hecho (sin borrar el registro, que queda auditable).
	 *
	 * @param string $origen    Tipo de origen.
	 * @param int    $origen_id ID del hecho.
	 * @param string $motivo    Motivo de la anulación, para el histórico.
	 * @return bool Verdadero si había una acreditación que invalidar.
	 */
	public static function revoke( string $origen, int $origen_id, string $motivo = '' ): bool {
		$log_id = self::find( $origen, $origen_id );
		if ( ! $log_id ) {
			Logger::info(
				sprintf( 'Sin acreditación que retirar para %s #%d.', $origen, $origen_id ),
				'Core/HourLedger',
				$origen_id
			);
			return false;
		}

		update_post_meta( $log_id, '_convoca_estado', self::ESTADO_ANULADA );
		update_post_meta( $log_id, '_convoca_anulada_en', current_time( 'mysql' ) );
		update_post_meta( $log_id, '_convoca_anulada_motivo', $motivo );

		Logger::info(
			sprintf( 'Acreditación retirada: registro #%d (%s #%d). %s', $log_id, $origen, $origen_id, $motivo ),
			'Core/HourLedger',
			$log_id
		);

		return true;
	}

	/**
	 * Registro de horas vigente de un hecho, si lo tiene.
	 *
	 * @param string $origen    Tipo de origen.
	 * @param int    $origen_id ID del hecho.
	 * @return int ID del registro, o 0.
	 */
	public static function find( string $origen, int $origen_id ): int {
		if ( $origen_id <= 0 || ! post_type_exists( 'registro_hora' ) ) {
			return 0;
		}

		// 1) Vínculo explícito con el hecho.
		$vinculados = get_posts(
			array(
				'post_type'      => 'registro_hora',
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'meta_query'     => array(
					array(
						'key'   => '_convoca_origen',
						'value' => $origen,
					),
					array(
						'key'   => '_convoca_origen_id',
						'value' => (string) $origen_id,
					),
				),
			)
		);

		if ( ! empty( $vinculados ) ) {
			return (int) $vinculados[0];
		}

		return self::find_unlinked( $origen, $origen_id );
	}

	/**
	 * Acreditaciones históricas sin vínculo: se reutilizan solo si la correspondencia es
	 * inequívoca (un único candidato con el mismo hecho). Nunca se adivina entre varios.
	 *
	 * @param string $origen    Tipo de origen.
	 * @param int    $origen_id ID del hecho.
	 * @return int ID del registro, o 0.
	 */
	private static function find_unlinked( string $origen, int $origen_id ): int {
		// El vínculo fiable de un turno histórico lo pone la migración del plugin: aquí solo
		// se reconstruye el de una inscripción, donde usuario + actividad identifican el hecho.
		if ( self::ORIGEN_INSCRIPCION !== $origen ) {
			return 0;
		}

		$user_id      = (int) get_post_meta( $origen_id, '_convoca_usuario_id', true );
		$actividad_id = (int) get_post_meta( $origen_id, '_convoca_actividad_id', true );

		if ( $user_id <= 0 ) {
			$email   = (string) get_post_meta( $origen_id, '_convoca_email', true );
			$user    = $email ? get_user_by( 'email', $email ) : false;
			$user_id = $user ? (int) $user->ID : 0;
		}

		if ( $user_id <= 0 || $actividad_id <= 0 ) {
			return 0;
		}

		$candidatos = get_posts(
			array(
				'post_type'      => 'registro_hora',
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 10,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'meta_query'     => array(
					array(
						'key'   => '_convoca_usuario_id',
						'value' => (string) $user_id,
					),
					array(
						'key'   => '_convoca_actividad_id',
						'value' => (string) $actividad_id,
					),
					array(
						'key'     => '_convoca_origen_id',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		if ( count( $candidatos ) !== 1 ) {
			if ( count( $candidatos ) > 1 ) {
				Logger::warning(
					sprintf(
						'Acreditaciones históricas ambiguas para %s #%d: %d candidatos sin vínculo; no se reutiliza ninguna.',
						$origen,
						$origen_id,
						count( $candidatos )
					),
					'Core/HourLedger',
					$origen_id
				);
			}
			return 0;
		}

		$log_id = (int) $candidatos[0];
		self::link_origin( $log_id, $origen, $origen_id );

		Logger::info(
			sprintf( 'Registro histórico #%d enlazado a %s #%d (correspondencia inequívoca).', $log_id, $origen, $origen_id ),
			'Core/HourLedger',
			$log_id
		);

		return $log_id;
	}

	/**
	 * Escribe (o corrige) el vínculo del registro con su hecho de origen.
	 */
	private static function link_origin( int $log_id, string $origen, int $origen_id ): void {
		update_post_meta( $log_id, '_convoca_origen', $origen );
		update_post_meta( $log_id, '_convoca_origen_id', $origen_id );
	}

	/**
	 * Registros de horas de un usuario, opcionalmente solo los acreditados.
	 *
	 * @param int  $user_id  Usuario de WordPress.
	 * @param bool $solo_aprobadas Limitar a los acreditados.
	 * @return array<int, int> IDs de registro_hora.
	 */
	public static function credits_for_user( int $user_id, bool $solo_aprobadas = false ): array {
		if ( $user_id <= 0 || ! post_type_exists( 'registro_hora' ) ) {
			return array();
		}

		$meta_query = array(
			array(
				'key'   => '_convoca_usuario_id',
				'value' => (string) $user_id,
			),
		);

		if ( $solo_aprobadas ) {
			$meta_query[] = array(
				'key'   => '_convoca_estado',
				'value' => self::ESTADO_APROBADA,
			);
		}

		$ids = get_posts(
			array(
				'post_type'      => 'registro_hora',
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'meta_query'     => $meta_query,
			)
		);

		return array_map( 'intval', (array) $ids );
	}
}
