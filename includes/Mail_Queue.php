<?php

/**
 * Convoca Core
 *
 * @package    Convoca\Core
 * @subpackage Includes
 *
 * @copyright  Copyright (C) 2026 Jose Carlos Nieto Ramos
 * @license    GPL-2.0-or-later
 */

/**
 * Cola de correo con reintentos (core#151).
 *
 * `Mailer::send()` sigue intentando el envío **en el momento**: si sale, no se guarda nada. Solo
 * cuando `wp_mail()` falla se deja la fila aquí y el cron la reintenta con espera creciente. Así un
 * correo de verificación no se vuelve asíncrono por la cara, y un fallo del servidor de correo deja
 * de ser un aviso perdido.
 *
 * Lo que se guarda es el correo **ya montado** (HTML con el envoltorio, cabeceras y adjuntos): al
 * reintentar no se vuelve a renderizar la plantilla. Si el adjunto era un fichero temporal que ya
 * no está, ese reintento fallará y quedará escrito el motivo — es mejor un error explícito que un
 * correo sin adjunto.
 *
 * Estados: `pendiente` (esperando su turno), `enviando` (reclamada por un proceso) y `muerto`
 * (agotó los intentos). Nada se borra al agotarse: la fila queda para poder mirarla desde la
 * pantalla de la cola, y el registro guarda el último error.
 *
 * @package Convoca\Core
 */
namespace Convoca\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Mail_Queue {

	/** Gancho del cron de reintentos. */
	public const HOOK = 'convoca_mail_retry';

	/**
	 * Intentos totales por correo: el del momento del envío más los cuatro reintentos de la escalera.
	 */
	public const MAX_INTENTOS = 6;

	/**
	 * Espera antes de cada reintento, en segundos: 1, 5, 15, 60 y 240 minutos (cinco reintentos).
	 *
	 * Se agota a propósito: una dirección que no existe no se arregla al sexto intento, y un
	 * servidor caído que no vuelve en cuatro horas ya necesita que alguien lo mire.
	 *
	 * @var array<int, int>
	 */
	private const RETRASOS = array( 60, 300, 900, 3600, 14400 );

	/** Estados posibles de una fila. */
	public const ESTADOS = array( 'pendiente', 'enviando', 'muerto' );

	/**
	 * ¿La tabla ya se ha comprobado en este proceso?
	 *
	 * @var bool
	 */
	private static bool $tabla_lista = false;

	/**
	 * Engancha el cron, el aviso del panel y deja la tabla lista.
	 */
	public static function init(): void {
		add_action( self::HOOK, array( __CLASS__, 'procesar' ) );
		add_filter( 'convoca_dashboard_pendientes', array( __CLASS__, 'anunciar_pendientes' ) );

		// La tabla no se comprueba aquí: sería una consulta en cada petición del sitio para algo que
		// solo hace falta cuando un correo falla o cuando corre el cron. `encolar()` y `procesar()` la
		// aseguran por su cuenta, y el instalador la crea de entrada.

		// Red de seguridad: los reintentos urgentes se programan uno a uno, esto cubre el caso de
		// que un evento suelto se pierda (un `wp cron` que no llega, un proceso que muere).
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'hourly', self::HOOK );
		}
	}

	/**
	 * Nombre de la tabla.
	 *
	 * @return string
	 */
	public static function tabla(): string {
		global $wpdb;

		return $wpdb->prefix . 'convoca_mail_queue';
	}

	/**
	 * Deja un correo en la cola para reintentarlo.
	 *
	 * @param array<string, mixed> $correo Destinatarios, asunto, cuerpo, cabeceras, adjuntos, plugin y plantilla.
	 * @param string               $motivo Qué pasó en el primer intento.
	 * @return int Id de la fila, o 0 si no se pudo guardar.
	 */
	public static function encolar( array $correo, string $motivo = '' ): int {
		self::asegurar_tabla();

		global $wpdb;

		$fila = self::fila_inicial( $correo, $motivo );
		if ( null === $fila ) {
			return 0;
		}

		$guardado = $wpdb->insert(
			self::tabla(),
			$fila,
			array( '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( ! $guardado ) {
			Logger::error( 'No se pudo encolar el correo: ' . $wpdb->last_error, 'Core/Mailer' );
			return 0;
		}

		$id      = (int) $wpdb->insert_id;
		$retraso = (int) self::retraso( 1 );

		// El primer reintento no espera a la pasada horaria.
		wp_schedule_single_event( time() + $retraso, self::HOOK );

		Logger::warning(
			sprintf(
				'Correo %d encolado para reintento en %d s (%s/%s).',
				$id,
				$retraso,
				(string) ( $correo['plugin'] ?? 'convoca-core' ),
				(string) ( $correo['template'] ?? 'sin plantilla' )
			),
			'Core/Mailer'
		);

		return $id;
	}

	/**
	 * Fila tal cual se guarda, o null si no hay destinatarios.
	 *
	 * @param array<string, mixed> $correo Correo ya montado.
	 * @param string               $motivo Qué pasó en el primer intento.
	 * @return array<string, mixed>|null
	 */
	private static function fila_inicial( array $correo, string $motivo ): ?array {
		$destinatarios = array_values( array_filter( array_map( 'strval', (array) ( $correo['to'] ?? array() ) ) ) );
		if ( empty( $destinatarios ) ) {
			return null;
		}

		// Todo el reloj de esta tabla va en UTC (`gmdate`), como los eventos de WordPress: mezclar
		// hora local al escribir con UTC al comparar adelanta o atrasa los reintentos una hora.
		$retraso = (int) self::retraso( 1 );

		return array(
			'created_at'      => gmdate( 'Y-m-d H:i:s' ),
			'next_attempt_at' => gmdate( 'Y-m-d H:i:s', time() + $retraso ),
			'attempts'        => 1,
			'status'          => 'pendiente',
			'recipients'      => wp_json_encode( $destinatarios ),
			'subject'         => (string) ( $correo['subject'] ?? '' ),
			'body'            => (string) ( $correo['body'] ?? '' ),
			'headers'         => wp_json_encode( array_values( (array) ( $correo['headers'] ?? array() ) ) ),
			'attachments'     => wp_json_encode( array_values( (array) ( $correo['attachments'] ?? array() ) ) ),
			'plugin'          => (string) ( $correo['plugin'] ?? '' ),
			'template'        => (string) ( $correo['template'] ?? '' ),
			'last_error'      => '' !== $motivo ? $motivo : __( 'El envío falló.', 'convoca-core' ),
		);
	}

	/**
	 * Espera antes del siguiente intento, o null si ya no quedan.
	 *
	 * @param int $intentos Intentos ya realizados.
	 * @return int|null Segundos de espera.
	 */
	public static function retraso( int $intentos ): ?int {
		$indice = max( 0, $intentos - 1 );

		return self::RETRASOS[ $indice ] ?? null;
	}

	/**
	 * Procesa las filas que ya tocan. Lo llama el cron.
	 */
	public static function procesar(): void {
		self::asegurar_tabla();

		// Un solo procesador a la vez: dos pasadas a la vez mandarían el mismo correo dos veces.
		$dueno = Utils::acquire_lock( 'convoca_mail_retry', 5 * MINUTE_IN_SECONDS );
		if ( ! $dueno ) {
			return;
		}

		try {
			self::procesar_con_cerrojo();
		} finally {
			// Se suelta al terminar: si la pasada acaba en un segundo, el cerrojo no puede quedarse
			// cinco minutos bloqueando los reintentos siguientes.
			Utils::release_lock( 'convoca_mail_retry', $dueno );
		}
	}

	/**
	 * Cuerpo de la pasada, ya con el cerrojo tomado.
	 */
	private static function procesar_con_cerrojo(): void {
		foreach ( self::filas_vencidas() as $fila ) {
			self::atender( (array) $fila );
		}
	}

	/**
	 * Filas que ya toca mandar, devolviendo antes a la cola las que quedaron a medias.
	 *
	 * Una fila «enviando» de hace más de diez minutos es de un proceso que murió.
	 *
	 * @return array<int, object>
	 */
	private static function filas_vencidas(): array {
		global $wpdb;
		$tabla = self::tabla();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- nombre de tabla propio.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE $tabla SET status = 'pendiente' WHERE status = 'enviando' AND next_attempt_at < %s",
				gmdate( 'Y-m-d H:i:s', time() - 10 * MINUTE_IN_SECONDS )
			)
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- nombre de tabla propio.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM $tabla WHERE status = 'pendiente' AND next_attempt_at <= %s ORDER BY id ASC LIMIT 20",
				gmdate( 'Y-m-d H:i:s' )
			)
		);
	}

	/**
	 * Reclama una fila y la manda; si sale, la borra, y si no, la reprograma.
	 *
	 * @param array<string, mixed> $fila Fila de la cola.
	 */
	private static function atender( array $fila ): void {
		global $wpdb;
		$tabla = self::tabla();
		$id    = (int) $fila['id'];

		// Reclamo atómico: si otra pasada la cogió, esta no la manda.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- nombre de tabla propio.
		$reclamada = $wpdb->query(
			$wpdb->prepare( "UPDATE $tabla SET status = 'enviando' WHERE id = %d AND status = 'pendiente'", $id )
		);
		if ( ! $reclamada ) {
			return;
		}

		if ( ! self::entregar( $fila ) ) {
			self::reprogramar( $fila );
			return;
		}

		$wpdb->delete( $tabla, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- entrega única.
		Logger::info( sprintf( 'Correo %d entregado al reintento %d.', $id, (int) $fila['attempts'] ), 'Core/Mailer' );

		/**
		 * Un correo que había fallado acaba de entregarse.
		 *
		 * @param int                  $id       Id de la fila.
		 * @param array<string, mixed> $fila     Fila completa (destinatarios, asunto, plugin, plantilla).
		 * @param int                  $intentos Intentos realizados.
		 */
		do_action( 'convoca_mail_entregado', $id, $fila, (int) $fila['attempts'] );
	}

	/**
	 * Guarda el fallo y decide si hay otro intento o el correo se da por muerto.
	 *
	 * @param array<string, mixed> $fila Fila de la cola.
	 */
	private static function reprogramar( array $fila ): void {
		global $wpdb;
		$tabla    = self::tabla();
		$id       = (int) $fila['id'];
		$intentos = (int) $fila['attempts'];
		$retraso  = self::retraso( $intentos );

		if ( null === $retraso ) {
			$wpdb->update(
				$tabla,
				array(
					'status'     => 'muerto',
					'attempts'   => $intentos,
					'last_error' => __( 'Agotó los intentos.', 'convoca-core' ),
				),
				array( 'id' => $id )
			);

			Logger::error(
				sprintf( 'Correo %d agotó los %d intentos. Queda en la cola como muerto.', $id, self::MAX_INTENTOS ),
				'Core/Mailer'
			);
			return;
		}

		$wpdb->update(
			$tabla,
			array(
				'status'          => 'pendiente',
				'attempts'        => $intentos + 1,
				'next_attempt_at' => gmdate( 'Y-m-d H:i:s', time() + $retraso ),
				'last_error'      => __( 'El envío falló otra vez.', 'convoca-core' ),
			),
			array( 'id' => $id )
		);

		wp_schedule_single_event( time() + $retraso, self::HOOK );

		Logger::warning(
			sprintf( 'Correo %d falló en el intento %d; se reintenta en %d s.', $id, $intentos, $retraso ),
			'Core/Mailer'
		);
	}

	/**
	 * Manda una fila tal cual se guardó.
	 *
	 * @param array<string, mixed> $fila Fila de la cola.
	 * @return bool Verdadero si el servidor de correo lo aceptó.
	 */
	private static function entregar( array $fila ): bool {
		$destinatarios = json_decode( (string) ( $fila['recipients'] ?? '' ), true );
		$headers       = json_decode( (string) ( $fila['headers'] ?? '' ), true );
		$adjuntos      = json_decode( (string) ( $fila['attachments'] ?? '' ), true );

		$destinatarios = is_array( $destinatarios ) ? array_values( array_filter( $destinatarios, 'is_string' ) ) : array();
		if ( empty( $destinatarios ) ) {
			return false;
		}

		return (bool) wp_mail(
			$destinatarios,
			(string) ( $fila['subject'] ?? '' ),
			(string) ( $fila['body'] ?? '' ),
			is_array( $headers ) ? array_values( $headers ) : array(),
			is_array( $adjuntos ) ? array_values( array_filter( $adjuntos, 'is_string' ) ) : array()
		);
	}

	/**
	 * Vuelve a poner una fila en la cola, para el botón «Reintentar ahora».
	 *
	 * @param int $id Id de la fila.
	 * @return bool
	 */
	public static function reintentar( int $id ): bool {
		self::asegurar_tabla();

		if ( $id <= 0 ) {
			return false;
		}

		global $wpdb;

		$actualizada = $wpdb->update(
			self::tabla(),
			array(
				'status'          => 'pendiente',
				'attempts'        => 1,
				'next_attempt_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => $id )
		);

		if ( ! $actualizada ) {
			return false;
		}

		wp_schedule_single_event( time() + 1, self::HOOK );

		return true;
	}

	/**
	 * Da una fila por perdida sin borrarla.
	 *
	 * @param int $id Id de la fila.
	 * @return bool
	 */
	public static function descartar( int $id ): bool {
		self::asegurar_tabla();

		if ( $id <= 0 ) {
			return false;
		}

		global $wpdb;

		return (bool) $wpdb->update(
			self::tabla(),
			array(
				'status'     => 'muerto',
				'last_error' => __( 'Descartado a mano desde la cola.', 'convoca-core' ),
			),
			array( 'id' => $id )
		);
	}

	/**
	 * Cuenta filas en un estado.
	 *
	 * @param string $estado Estado; vacío cuenta todas menos las muertas.
	 * @return int
	 */
	public static function contar( string $estado = '' ): int {
		if ( '' === $estado || ! in_array( $estado, self::ESTADOS, true ) ) {
			return 0;
		}

		self::asegurar_tabla();

		global $wpdb;
		$tabla = self::tabla();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- nombre de tabla propio.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $tabla WHERE status = %s", $estado ) );
	}

	/**
	 * Filas para la pantalla de la cola.
	 *
	 * @param string $estado Estado por el que filtrar; vacío, todas.
	 * @param int    $limite Máximo de filas.
	 * @return array<int, array<string, mixed>>
	 */
	public static function listar( string $estado = '', int $limite = 100 ): array {
		self::asegurar_tabla();

		global $wpdb;
		$tabla  = self::tabla();
		$limite = max( 1, min( 500, $limite ) );

		if ( '' !== $estado && in_array( $estado, self::ESTADOS, true ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- nombre de tabla propio.
			return array_map(
				static function ( $fila ): array {
					return (array) $fila;
				},
				(array) $wpdb->get_results(
					$wpdb->prepare( "SELECT * FROM $tabla WHERE status = %s ORDER BY id DESC LIMIT %d", $estado, $limite )
				)
			);
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- nombre de tabla propio.
		return array_map(
			static function ( $fila ): array {
				return (array) $fila;
			},
			(array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $tabla ORDER BY id DESC LIMIT %d", $limite ) )
		);
	}

	/**
	 * Aporta al panel los correos que necesitan que alguien mire.
	 *
	 * @param array<string, array{texto: string, cuenta: int, url: string}> $items Avisos ya aportados.
	 * @return array<string, array{texto: string, cuenta: int, url: string}>
	 */
	public static function anunciar_pendientes( array $items ): array {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $items;
		}

		$items['correos_con_error'] = array(
			'texto'  => __( 'correos con error en la cola', 'convoca-core' ),
			'cuenta' => self::contar( 'muerto' ),
			'url'    => admin_url( 'admin.php?page=conv-mail-queue&estado=muerto' ),
		);

		$items['correos_en_espera'] = array(
			'texto'  => __( 'correos esperando reintento', 'convoca-core' ),
			'cuenta' => self::contar( 'pendiente' ),
			'url'    => admin_url( 'admin.php?page=conv-mail-queue&estado=pendiente' ),
		);

		return $items;
	}

	/**
	 * Crea la tabla si el sitio viene de una versión sin ella.
	 *
	 * Idempotente y sin pasar por la activación: un sitio ya activo no vuelve a activarse nunca, y
	 * sin esto la cola fallaría en el primer fallo de correo de un sitio antiguo.
	 */
	public static function asegurar_tabla(): void {
		if ( self::$tabla_lista ) {
			return;
		}

		global $wpdb;
		$tabla = self::tabla();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- comprobación de existencia, una vez por proceso.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tabla ) ) !== $tabla ) {
			self::crear_tabla();
		}

		self::$tabla_lista = true;
	}

	/**
	 * Crea (o actualiza) la tabla de la cola.
	 */
	private static function crear_tabla(): void {
		global $wpdb;

		$tabla           = self::tabla();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE $tabla (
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

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- comprobación tras crearla.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tabla ) ) !== $tabla ) {
			Logger::error( "No se pudo crear la tabla de la cola de correo ($tabla).", 'Core/Mailer' );
		}
	}
}
