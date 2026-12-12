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
 * Upgrade Manager for Convoca Core.
 *
 * Handles database structure upgrades for the common plugin.
 *
 * To add a new upgrade:
 * 1. Increment CONVOCA_COMMON_DB_VERSION in convoca-common.php
 * 2. Add a callback: '1.0.1' => [$this, 'upgrade_to_1_0_1']
 * 3. Implement the private method with idempotent logic.
 *
 * @package Convoca\Core
 */

namespace Convoca\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Common_Upgrade_Manager extends Upgrade_Manager {

	public function __construct() {
		$this->init();
		add_action( 'admin_init', array( $this, 'revisar_tablas' ), 20 );
	}

	/**
	 * ¿Están todas las tablas del núcleo?
	 *
	 * El marcador de esquema no basta: un sitio que llegó a una versión **sin** su migración se
	 * queda marcado como migrado con la tabla sin crear, y `maybe_upgrade()` ya no vuelve a mirar
	 * (core#152 — pasó en la demo y en la tienda: marcador 1.5.0 y `convoca_mail_queue` ausente).
	 * Esto comprueba el **resultado** y no la intención: si falta una tabla, se crea.
	 *
	 * Cuesta cinco `SHOW TABLES` cada 12 horas y nada más.
	 */
	public function revisar_tablas(): void {
		if ( get_transient( 'convoca_esquema_comprobado' ) ) {
			return;
		}

		$faltan = $this->tablas_que_faltan();

		if ( ! empty( $faltan ) ) {
			Installer::db_init();

			Logger::warning(
				'Faltaban tablas del núcleo y se han creado: ' . implode( ', ', $faltan ),
				'System'
			);
		}

		set_transient( 'convoca_esquema_comprobado', 1, 12 * HOUR_IN_SECONDS );
	}

	/**
	 * Tablas del núcleo que no existen en esta base.
	 *
	 * Separado de `revisar_tablas()` para poder probar la decisión sin ejecutar DDL: `db_init()`
	 * usa `dbDelta`, que en la batería de pruebas no existe.
	 *
	 * @return string[]
	 */
	public function tablas_que_faltan(): array {
		global $wpdb;

		$faltan = array();

		foreach ( self::tablas() as $tabla ) {
			$existe = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tabla ) );

			if ( ! $existe ) {
				$faltan[] = $tabla;
			}
		}

		return $faltan;
	}

	/**
	 * Tablas que crea `Installer::db_init()`.
	 *
	 * @return string[]
	 */
	public static function tablas(): array {
		global $wpdb;

		return array(
			$wpdb->prefix . 'convoca_logs',
			$wpdb->prefix . 'convoca_locks',
			$wpdb->prefix . 'convoca_mail_queue',
			$wpdb->prefix . 'convoca_plazas',
			$wpdb->prefix . 'convoca_plazas_objetos',
		);
	}

	protected function get_db_version(): string {
		return defined( 'CONVOCA_COMMON_DB_VERSION' ) ? CONVOCA_COMMON_DB_VERSION : '0.0.0';
	}

	protected function get_option_name(): string {
		return 'convoca_common_db_version';
	}

	protected function get_transient_prefix(): string {
		return 'convoca_common';
	}

	/**
	 * Callbacks de migración indexados por versión.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_upgrade_callbacks(): array {
		return array(
			'1.0.1' => array( $this, 'upgrade_to_1_0_1' ),
			// Numeración de **esquema**, no de plugin. Estaba como `2.3.28` mientras
			// `CONVOCA_COMMON_DB_VERSION` es 1.1.0: `run_upgrades` exige `$version <= $to`, así que
			// `2.3.28 <= 1.1.0` nunca se cumplía y la limpieza no se ejecutaba jamás (core#121).
			'1.2.0' => array( $this, 'upgrade_to_1_2_0' ),
			'1.3.0' => array( $this, 'upgrade_to_1_3_0' ),
			'1.4.0' => array( $this, 'upgrade_to_1_4_0' ),
			'1.4.1' => array( $this, 'upgrade_to_1_4_0' ),
			// 1.5.0 llegó con la cola de correo (core#151) y **sin** entrada aquí: `run_upgrades`
			// no ejecutaba nada y el marcador avanzaba igual, así que en un sitio actualizado la
			// tabla no se creaba nunca (core#152). `db_init` es idempotente (`dbDelta`).
			'1.5.0' => array( Installer::class, 'db_init' ),
		);
	}

	/**
	 * Reparación de esquema: `db_init` crea o actualiza todas las tablas del núcleo.
	 */
	protected function reparar_esquema(): void {
		Installer::db_init();
	}

	/**
	 * Paso 2.3.28: retirar las tablas del prefijo viejo que dejó la migración del 09/10/2026.
	 *
	 * En la demo quedaron 7 tablas `wp_conv_*` junto a sus `wp_convoca_*` equivalentes, una de ellas con
	 * datos (`wp_conv_media_templates`, 8 filas). El código ya no las usa —todo se construye con
	 * `$wpdb->prefix . 'convoca_*'`—, pero una tabla duplicada con datos invita a que alguien lea la vieja
	 * (issue #12), y en un sitio con otro prefijo el problema se multiplica.
	 *
	 * La limpieza es CONSERVADORA a propósito: **no borra nada por defecto**. Un conteo igual no demuestra
	 * que el contenido sea el mismo (core#61), así que solo se borra cuando una persona ha marcado la
	 * migración como verificada (`convoca_migracion_prefijo_verificada`) y, además, la nueva tiene al
	 * menos tantas filas. Si no, se deja y se avisa en el log.
	 *
	 * @return array<string, mixed> Resumen: [ tabla_vieja => estado ].
	 */
	public static function limpiar_tablas_del_prefijo_viejo(): array {
		global $wpdb;

		$resumen = array();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$tablas = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'conv_' ) . '%' ) );

		foreach ( (array) $tablas as $vieja ) {
			$sufijo = substr( $vieja, strlen( $wpdb->prefix . 'conv_' ) );
			$nueva  = $wpdb->prefix . 'convoca_' . $sufijo;

			// Si no existe la nueva, esto no es el resto de una migración de prefijo: no se toca.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $nueva ) ) !== $nueva ) {
				$resumen[ $vieja ] = 'se deja: no hay tabla nueva equivalente';
				continue;
			}

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$filas_viejas = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$vieja`" );
			$filas_nuevas = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$nueva`" );
			// phpcs:enable

			if ( $filas_viejas > $filas_nuevas ) {
				$resumen[ $vieja ] = sprintf( 'se deja: tiene %d filas y la nueva %d', $filas_viejas, $filas_nuevas );
				\Convoca\Core\Logger::warning(
					sprintf( 'Tabla del prefijo viejo con más filas que su equivalente: %s (%d) frente a %s (%d). No se borra.', $vieja, $filas_viejas, $nueva, $filas_nuevas ),
					'Common/Upgrade'
				);
				continue;
			}

			// Conteo igual o menor no demuestra contenido igual: sin marca humana, se deja.
			if ( ! get_option( 'convoca_migracion_prefijo_verificada', false ) ) {
				$resumen[ $vieja ] = sprintf( 'se deja: migración no verificada (%d filas frente a %d)', $filas_viejas, $filas_nuevas );
				\Convoca\Core\Logger::warning(
					sprintf( 'Tabla del prefijo viejo sin verificación: %s (%d) frente a %s (%d). No se borra; marca convoca_migracion_prefijo_verificada cuando hayas comprobado el contenido.', $vieja, $filas_viejas, $nueva, $filas_nuevas ),
					'Common/Upgrade'
				);
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DROP TABLE IF EXISTS `$vieja`" );

			$resumen[ $vieja ] = sprintf( 'borrada: %d filas frente a %d de %s', $filas_viejas, $filas_nuevas, $nueva );
			\Convoca\Core\Logger::info(
				sprintf( 'Tabla del prefijo viejo retirada: %s (%d filas); su equivalente %s tiene %d.', $vieja, $filas_viejas, $nueva, $filas_nuevas ),
				'Common/Upgrade'
			);
		}

		return $resumen;
	}

	/**
	 * Upgrade 1.2.0 (antes numerada 2.3.28): retirar los restos de la migración de prefijo
	 * (issue #12). Es idempotente y conservadora: sin la marca humana de verificación no borra nada.
	 */
	protected function upgrade_to_1_2_0(): void {
		self::limpiar_tablas_del_prefijo_viejo();
	}

	/**
	 * Upgrade to 1.0.1: Add whatsapp_reminder_sent column to convoca_logs table.
	 *
	 * This column tracks whether a WhatsApp reminder has been sent for a log entry.
	 * Idempotent: checks if column exists before adding.
	 */
	protected function upgrade_to_1_0_1(): void {
		global $wpdb;
		$table  = $wpdb->prefix . 'convoca_logs';
		$column = 'whatsapp_reminder_sent';

		// Check if table exists first.
		$table_exists = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema = %s AND table_name = %s',
				$wpdb->dbname,
				$table
			)
		);

		if ( ! $table_exists ) {
			return;
		}

		// Check if column already exists.
		$column_exists = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM information_schema.columns
             WHERE table_schema = %s AND table_name = %s AND column_name = %s',
				$wpdb->dbname,
				$table,
				$column
			)
		);

		if ( ! $column_exists ) {
			$wpdb->query( "ALTER TABLE $table ADD COLUMN $column TINYINT(1) DEFAULT 0" );
		}
	}

	/**
	 * Paso 1.3.0: crear las tablas de la primitiva de plazas (core#140).
	 *
	 * Va por migración de esquema y no solo por activación: los sitios ya instalados no vuelven a pasar por
	 * `Installer::instalar()` al actualizar el plugin, y sin las tablas `Plazas::reservar()` no tiene dónde
	 * escribir.
	 *
	 * @return void
	 */
	protected function upgrade_to_1_3_0(): void {
		Plazas::instalar();
	}

	/**
	 * Paso 1.4.0: `persona_ref` anulable en la tabla de plazas (core#140).
	 *
	 * Con `NOT NULL DEFAULT 0` la clave única (objeto, persona) solo dejaba una plaza anónima por
	 * actividad: la segunda inscripción sin socio fallaba con «no se pudo guardar la plaza». Medido en la
	 * demo, 7 inscripciones daban 1 plaza. `dbDelta` cambia la columna a NULL sin tocar las filas.
	 *
	 * @return void
	 */
	protected function upgrade_to_1_4_0(): void {
		Plazas::instalar();
	}
}
