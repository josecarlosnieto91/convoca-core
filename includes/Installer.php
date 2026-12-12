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
 * Database installation and maintenance.
 *
 * @package Convoca\Core
 */

namespace Convoca\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Installer {


	/**
	 * Añade la columna `owner` a instalaciones anteriores a #46.
	 *
	 * @param string $locks_table Tabla de cerrojos.
	 * @return void
	 */
	public static function asegurar_columna_propietario( string $locks_table ): void {
		// Una vez por proceso y por tabla. Antes se hacía `SHOW COLUMNS` en **cada** cerrojo, y un
		// cerrojo se toma muchas veces por petición (créditos de horas, webhooks, importaciones):
		// siete consultas por cerrojo, dos de ellas de metadatos del esquema (core#125).
		if ( self::$columna_owner_asegurada[ $locks_table ] ?? false ) {
			return;
		}

		global $wpdb;
		$tiene_owner = $wpdb->get_var( "SHOW COLUMNS FROM $locks_table LIKE 'owner'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( empty( $tiene_owner ) ) {
			$wpdb->query( "ALTER TABLE $locks_table ADD COLUMN owner varchar(64) NOT NULL DEFAULT ''" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		self::$columna_owner_asegurada[ $locks_table ] = true;
	}

	/**
	 * Tablas cuya columna `owner` ya se ha comprobado en este proceso.
	 *
	 * @var array<string, bool>
	 */
	private static array $columna_owner_asegurada = array();

	/**
	 * Create/Update custom DB tables.
	 */
	public static function db_init(): void {
		global $wpdb;
		$charset_collate = $wpdb->get_charset_collate();

		// 1. Centralized logs (wp_convoca_logs).
		$table_logs = $wpdb->prefix . 'convoca_logs';

		$sql_logs = "CREATE TABLE $table_logs (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            created_at datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
            level varchar(20) DEFAULT 'info' NOT NULL,
            context varchar(50) DEFAULT 'General' NOT NULL,
            message longtext NOT NULL,
            user_id bigint(20) DEFAULT NULL,
            object_id bigint(20) DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY level (level),
            KEY context (context),
            KEY object_id (object_id),
            KEY created_at (created_at),
            KEY level_created (level, created_at)
        ) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_logs );

		// Ensure composite index for filtered queries (context + level + created_at).
		$index_check = $wpdb->get_results( "SHOW INDEX FROM $table_logs WHERE Key_name = 'context_level_created'" );
		if ( empty( $index_check ) ) {
			$wpdb->query( "ALTER TABLE $table_logs ADD INDEX context_level_created (context, level, created_at)" );
		}

		// Verify table was created.
		$table_exists = $wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $table_logs )
		);

		if ( ! $table_exists ) {
			if ( ! empty( $wpdb->last_error ) ) {
				Logger::error( 'Failed to create convoca_logs table: ' . $wpdb->last_error, 'System' );
			} else {
				Logger::error( 'Failed to create convoca_logs table: unknown error', 'System' );
			}
		} else {
			// Invalidate logger cache now that the table exists.
			delete_transient( 'convoca_logger_table_exists' );
		}

		update_option( 'convoca_common_db_version', CONVOCA_COMMON_DB_VERSION );

		// 2. Webhook retries (wp_convoca_webhook_retries).
		$table_retries = $wpdb->prefix . 'convoca_webhook_retries';
		$sql_retries   = "CREATE TABLE $table_retries (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            webhook_id varchar(50) NOT NULL,
            webhook_url text NOT NULL,
            webhook_secret text DEFAULT NULL,
            payload longtext NOT NULL,
            status varchar(20) DEFAULT 'pending' NOT NULL,
            attempt int(11) DEFAULT 1 NOT NULL,
            scheduled_at datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
            created_at datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
            PRIMARY KEY  (id),
            KEY webhook_id (webhook_id),
            KEY scheduled_at (scheduled_at),
            KEY status (status)
        ) $charset_collate;";
		dbDelta( $sql_retries );
		// Ensure index exists for existing installations.
		$index_status = $wpdb->get_results( "SHOW INDEX FROM $table_retries WHERE Key_name = 'status'" );
		if ( empty( $index_status ) ) {
			$wpdb->query( "ALTER TABLE $table_retries ADD INDEX status (status)" );
		}

		// 3. Locks table (wp_convoca_locks).
		$table_locks = $wpdb->prefix . 'convoca_locks';
		$sql_locks   = "CREATE TABLE $table_locks (
            lock_key varchar(100) NOT NULL,
            expires int(11) NOT NULL,
            created_at datetime NOT NULL,
            owner varchar(64) NOT NULL DEFAULT '',
            PRIMARY KEY  (lock_key),
            KEY expires (expires)
        ) $charset_collate;";
		dbDelta( $sql_locks );

		// 3 bis. Cola de correo (wp_convoca_mail_queue). La crea también `Mail_Queue::asegurar_tabla()`
		// para los sitios que ya estaban activos y nunca vuelven a pasar por la activación (core#151).
		$table_mail = $wpdb->prefix . 'convoca_mail_queue';
		$sql_mail   = "CREATE TABLE $table_mail (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            created_at datetime NOT NULL,
            next_attempt_at datetime NOT NULL,
            attempts int(11) DEFAULT 1 NOT NULL,
            status varchar(20) DEFAULT 'pendiente' NOT NULL,
            recipients text NOT NULL,
            subject varchar(255) DEFAULT '' NOT NULL,
            body longtext NOT NULL,
            headers longtext DEFAULT NULL,
            attachments longtext DEFAULT NULL,
            plugin varchar(60) DEFAULT '' NOT NULL,
            template varchar(80) DEFAULT '' NOT NULL,
            last_error text DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY status (status),
            KEY next_attempt_at (next_attempt_at)
        ) $charset_collate;";
		dbDelta( $sql_mail );

		// 4. Tabla de la secuencia de socios. Se crea aquí para que exista al instalar, pero **los datos no
		// son de core**: el número de socio lo escribe y lo posee `convoca-members` (insert atómico por
		// socio). Core no borra esta tabla al desinstalarse (core#212).
		$table_seq = $wpdb->prefix . 'convoca_member_sequence';
		$sql_seq   = "CREATE TABLE $table_seq (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            member_id BIGINT(20) UNSIGNED NOT NULL,
            PRIMARY KEY  (id),
            KEY member_id (member_id)
        ) $charset_collate;";
		dbDelta( $sql_seq );

		// 5. Plazas: la mecánica de aforo compartida (core#140). Tablas y cron de caducidad.
		Plazas::instalar();

		if ( ! wp_next_scheduled( Plazas::CRON_CADUCADAS ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', Plazas::CRON_CADUCADAS );
		}

		// Schedule daily log cleanup.
		if ( ! wp_next_scheduled( 'convoca_log_cleanup' ) ) {
			wp_schedule_event( time(), 'daily', 'convoca_log_cleanup' );
		}
		// Schedule daily log purge (60-day retention).
		if ( ! wp_next_scheduled( 'convoca_log_purge' ) ) {
			wp_schedule_event( time(), 'daily', 'convoca_log_purge' );
		}
		// Purga diaria de los contadores del limitador de intentos (core#111).
		if ( ! wp_next_scheduled( 'convoca_rate_limit_purge' ) ) {
			wp_schedule_event( time(), 'daily', 'convoca_rate_limit_purge' );
		}
		// Memoria mensual automática: el gancho existía pero nadie lo programaba (core#115).
		if ( ! wp_next_scheduled( 'convoca_weekly_event' ) ) {
			wp_schedule_event( time(), 'weekly', 'convoca_weekly_event' );
		}
		// Purga horaria de los ZIP de importación abandonados (core#107).
		if ( ! wp_next_scheduled( 'convoca_import_purge' ) ) {
			wp_schedule_event( time(), 'hourly', 'convoca_import_purge' );
		}

		// Run migrations.
		self::ensure_member_access_codes();
		Cron_Limpieza::limpiar();
	}

	/**
	 * Cleanup scheduled action callback.
	 */
	public static function run_cleanup(): void {
		Logger::cleanup();
	}

	/**
	 * Purge old logs (60-day retention).
	 */
	public static function run_purge(): void {
		Logger::purge_old_logs();
	}

	/**
	 * Migration: Ensure all members have an access code.
	 * Uses direct SQL for atomicity and to avoid offset-based pagination issues.
	 */
	public static function ensure_member_access_codes(): void {
		global $wpdb;
		$meta_key   = '_convoca_access_code';
		$batch_size = 100;
		$start_time = time();
		$max_time   = 25;

		// Acquire lock to prevent concurrent runs.
		if ( ! Utils::acquire_lock( 'convoca_access_code_generation', 300 ) ) {
			return;
		}

		try {
			do {
				$ids = $wpdb->get_col(
					$wpdb->prepare(
						"SELECT p.ID FROM %i p
				LEFT JOIN %i pm ON p.ID = pm.post_id AND pm.meta_key = %s
				WHERE p.post_type = 'miembro' AND pm.meta_id IS NULL
				LIMIT %d",
						$wpdb->posts,
						$wpdb->postmeta,
						$meta_key,
						$batch_size
					)
				);

				if ( empty( $ids ) ) {
					return;
				}

				// Insert por fila con $wpdb->insert() (el lock acquire_lock de arriba
				// ya serializa; INSERT IGNORE multi-row no lo acepta PCP).
				foreach ( $ids as $member_id ) {
					$code = Utils::generate_access_code();
					$wpdb->insert(
						$wpdb->postmeta,
						array(
							'post_id'    => (int) $member_id,
							'meta_key'   => $meta_key,
							'meta_value' => $code,
						),
						array( '%d', '%s', '%s' )
					);
				}

				if ( time() - $start_time >= $max_time ) {
					break;
				}
			} while ( true );

			if ( ! wp_next_scheduled( 'convoca_continue_access_codes' ) ) {
				wp_schedule_event( time() + 300, 'hourly', 'convoca_continue_access_codes' );
			}
		} finally {
			Utils::release_lock( 'convoca_access_code_generation' );
		}
	}

	/**
	 * Continue processing access codes from cron.
	 */
	public static function continue_access_codes(): void {
		self::ensure_member_access_codes();

		// If all done, clear the cron.
		global $wpdb;
		$remaining = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} p
             LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_convoca_access_code'
             WHERE p.post_type = 'miembro' AND pm.meta_id IS NULL"
		);
		if ( $remaining === 0 ) {
			wp_clear_scheduled_hook( 'convoca_continue_access_codes' );
		}
	}
}
