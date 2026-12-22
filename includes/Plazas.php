<?php
/**
 * Plazas: la mecánica de aforo, una sola vez para todo el ecosistema.
 *
 * Por qué existe (core#140, auditoría 2026-12): `enroll` contaba plazas con un metadato y un UPDATE atómico,
 * `courses` guardaba `plazas` en la convocatoria y `shifts` no tenía aforo. Cada plugin resolvía la carrera
 * del sobreaforo a su manera —o no la resolvía—, así que el mismo defecto había que arreglarlo dos veces.
 *
 * Aquí vive la cuenta y el estado de cada plaza. La entidad (actividad, convocatoria, turno) y su pantalla
 * siguen siendo del plugin: esto no toca CPT, ni metas, ni plantillas.
 *
 * Estados: `en_espera` → `reservada` → `confirmada` → (`asistida` | `liberada`), y `caducada` cuando vence
 * una reserva sin confirmar. Una plaza `confirmada` no caduca nunca.
 *
 * @package Convoca\Core
 */

namespace Convoca\Core;

/**
 * Mecánica única de plazas.
 */
class Plazas {

	/** Tabla de plazas. */
	const TABLA = 'convoca_plazas';

	/** Tabla del aforo de cada objeto. */
	const TABLA_OBJETOS = 'convoca_plazas_objetos';

	/** Gancho del barrido de reservas vencidas. */
	const CRON_CADUCADAS = 'convoca_plazas_caducadas';

	/** Estados válidos. */
	const ESTADOS = array( 'en_espera', 'reservada', 'confirmada', 'asistida', 'liberada', 'caducada' );

	/** Estados que ocupan plaza. */
	const OCUPAN = array( 'reservada', 'confirmada', 'asistida' );

	/**
	 * Nombre completo de una tabla.
	 *
	 * @param string $tabla TABLA o TABLA_OBJETOS.
	 * @return string
	 */
	private static function tabla( string $tabla ): string {
		global $wpdb;

		return $wpdb->prefix . $tabla;
	}

	/**
	 * Crea o actualiza las dos tablas. Idempotente.
	 *
	 * @return void
	 */
	public static function instalar(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$plazas  = self::tabla( self::TABLA );
		$objetos = self::tabla( self::TABLA_OBJETOS );

		dbDelta(
			"CREATE TABLE $plazas (
				id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
				objeto_tipo VARCHAR(32) NOT NULL,
				objeto_id BIGINT(20) UNSIGNED NOT NULL,
				persona_ref BIGINT(20) UNSIGNED NULL DEFAULT NULL,
				prioridad TINYINT(3) NOT NULL DEFAULT 0,
				estado VARCHAR(16) NOT NULL DEFAULT 'reservada',
				caduca_en DATETIME NULL DEFAULT NULL,
				creada_en DATETIME NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY sin_duplicados (objeto_tipo,objeto_id,persona_ref),
				KEY por_objeto (objeto_tipo,objeto_id,estado),
				KEY por_vencer (estado,caduca_en)
			) $charset;"
		);

		dbDelta(
			"CREATE TABLE $objetos (
				objeto_tipo VARCHAR(32) NOT NULL,
				objeto_id BIGINT(20) UNSIGNED NOT NULL,
				aforo INT(10) UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY  (objeto_tipo,objeto_id)
			) $charset;"
		);

		self::persona_anulable();
	}

	/**
	 * Deja `persona_ref` anulable y limpia los ceros que dejó la versión anterior.
	 *
	 * `dbDelta` no cambia la nulabilidad de una columna existente (compara el `CREATE` y se queda como
	 * está): medido en la demo, el esquema subía a 1.4.0 con la columna todavía en `NOT NULL` y el alta
	 * anónima seguía fallando. Va con `ALTER` explícito y convierte a `NULL` las filas con `0`, que son
	 * justo las anónimas de antes. Idempotente.
	 *
	 * @return void
	 */
	private static function persona_anulable(): void {
		global $wpdb;

		$tabla = self::tabla( self::TABLA );
		$col   = $wpdb->get_row( "SHOW COLUMNS FROM $tabla LIKE 'persona_ref'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		if ( ! is_object( $col ) || 'NO' !== (string) ( $col->Null ?? 'YES' ) ) {
			return;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "ALTER TABLE $tabla MODIFY persona_ref BIGINT(20) UNSIGNED NULL DEFAULT NULL" );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "UPDATE $tabla SET persona_ref = NULL WHERE persona_ref = 0" );
	}

	/**
	 * Fija el aforo de un objeto. Idempotente.
	 *
	 * No deja bajarlo por debajo de las plazas ya ocupadas: eso dejaría el objeto sobrevendido y sin forma
	 * de saber a quién se echa.
	 *
	 * @param string $tipo   Tipo de objeto (`actividad`, `convocatoria`…).
	 * @param int    $objeto Id del objeto.
	 * @param int    $aforo  Plazas totales.
	 * @return true|\WP_Error
	 */
	public static function fijar_aforo( string $tipo, int $objeto, int $aforo ) {
		global $wpdb;

		$aforo    = max( 0, $aforo );
		$ocupadas = self::ocupadas( $tipo, $objeto );

		if ( $aforo > 0 && $aforo < $ocupadas ) {
			return new \WP_Error(
				'aforo_por_debajo',
				sprintf(
					/* translators: 1: aforo pedido, 2: plazas ocupadas */
					__( 'No se puede dejar el aforo en %1$d: hay %2$d plazas ocupadas.', 'convoca-core' ),
					$aforo,
					$ocupadas
				),
				array( 'ocupadas' => $ocupadas )
			);
		}

		$tabla = self::tabla( self::TABLA_OBJETOS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO $tabla (objeto_tipo, objeto_id, aforo) VALUES (%s, %d, %d)
				 ON DUPLICATE KEY UPDATE aforo = VALUES(aforo)",
				$tipo,
				$objeto,
				$aforo
			)
		);

		return true;
	}

	/**
	 * Aforo fijado de un objeto (0 si no se ha fijado).
	 *
	 * @param string $tipo   Tipo.
	 * @param int    $objeto Id.
	 * @return int
	 */
	public static function aforo( string $tipo, int $objeto ): int {
		global $wpdb;

		$tabla = self::tabla( self::TABLA_OBJETOS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT aforo FROM $tabla WHERE objeto_tipo = %s AND objeto_id = %d", $tipo, $objeto )
		);
	}

	/**
	 * ¿El objeto está sin límite de plazas?
	 *
	 * `aforo()` devuelve 0 tanto cuando el objeto no está modelado en la tabla como cuando se dejó a
	 * propósito sin límite (un curso con «Plazas sin límite»). En los dos casos no hay tope que
	 * respetar: tratarlo como «cero plazas» cerraba la matrícula de cursos abiertos, que es lo que se
	 * veía en la ficha anunciando «Plazas sin límite» y en el motor diciendo «No quedan plazas».
	 *
	 * @param string $tipo   Tipo.
	 * @param int    $objeto Id.
	 * @return bool
	 */
	public static function ilimitado( string $tipo, int $objeto ): bool {
		return self::aforo( $tipo, $objeto ) <= 0;
	}

	/**
	 * Plazas ocupadas (reservadas, confirmadas o asistidas).
	 *
	 * @param string $tipo   Tipo.
	 * @param int    $objeto Id.
	 * @return int
	 */
	private static function ocupadas( string $tipo, int $objeto ): int {
		global $wpdb;

		$tabla   = self::tabla( self::TABLA );
		$marcas  = implode( ',', array_fill( 0, count( self::OCUPAN ), '%s' ) );
		$valores = array_merge( array( $tipo, $objeto ), self::OCUPAN );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM $tabla
				 WHERE objeto_tipo = %s AND objeto_id = %d AND estado IN ($marcas)",
				...$valores
			)
		);
	}

	/**
	 * Plazas libres. Puede ser negativo si alguien bajó el aforo a mano en la base: se recorta a 0.
	 *
	 * @param string $tipo   Tipo.
	 * @param int    $objeto Id.
	 * @return int
	 */
	public static function libres( string $tipo, int $objeto ): int {
		$aforo = self::aforo( $tipo, $objeto );

		if ( $aforo <= 0 ) {
			return 0;
		}

		return max( 0, $aforo - self::ocupadas( $tipo, $objeto ) );
	}

	/**
	 * Reserva una plaza.
	 *
	 * Con el aforo completo devuelve `sin_plazas`, salvo que se pida `args['espera'] = true`: entonces deja
	 * la plaza en `en_espera` para que `promover()` la recoja en orden de llegada.
	 *
	 * @param string $tipo     Tipo de objeto.
	 * @param int    $objeto   Id del objeto.
	 * @param int    $persona  Ficha de la persona (0 si no tiene).
	 * @param array<string, mixed> $args `espera` (bool), `caduca_en` (timestamp), `prioridad` (int),
	 *                                   `origen` (texto libre).
	 * @return int|\WP_Error Id de la plaza.
	 */
	public static function reservar( string $tipo, int $objeto, int $persona, array $args = array() ) {
		global $wpdb;

		$viva = self::ya_tiene( $tipo, $objeto, $persona );

		if ( $viva > 0 ) {
			return $viva;
		}

		$llave = 'plazas_' . md5( $tipo . '|' . $objeto );
		$dueno = Utils::acquire_lock( $llave, 10 );

		if ( false === $dueno ) {
			return new \WP_Error( 'ocupado', __( 'Se está reservando otra plaza en este momento. Inténtalo en unos segundos.', 'convoca-core' ) );
		}

		try {
			$estado = 'reservada';

			if ( ! self::ilimitado( $tipo, $objeto ) && self::libres( $tipo, $objeto ) <= 0 ) {
				if ( empty( $args['espera'] ) ) {
					return new \WP_Error( 'sin_plazas', __( 'No quedan plazas.', 'convoca-core' ) );
				}
				$estado = 'en_espera';
			}

			$ahora  = current_time( 'mysql', true );
			$caduca = null;

			if ( 'reservada' === $estado ) {
				$caduca = isset( $args['caduca_en'] )
					? gmdate( 'Y-m-d H:i:s', (int) $args['caduca_en'] )
					: gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
			}

			// La clave única (objeto, persona) no deja una segunda fila para la misma persona: si la
			// anterior quedó liberada o caducada, se reactiva. Antes se intentaba insertar y el alta
			// fallaba con «no se pudo guardar la plaza» al volver a inscribirse tras cancelar.
			$previa = $persona > 0 ? self::estado_de( $tipo, $objeto, $persona ) : null;

			if ( is_array( $previa ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$ok = $wpdb->update(
					self::tabla( self::TABLA ),
					array(
						'prioridad' => (int) ( $args['prioridad'] ?? 0 ),
						'estado'    => $estado,
						'caduca_en' => $caduca,
						'creada_en' => $ahora,
					),
					array( 'id' => (int) $previa['id'] ),
					array( '%d', '%s', '%s', '%s' ),
					array( '%d' )
				);

				if ( false === $ok ) {
					return new \WP_Error( 'no_guardada', __( 'No se pudo guardar la plaza.', 'convoca-core' ) );
				}

				return (int) $previa['id'];
			}

			return self::guardar(
				array(
					'objeto_tipo' => $tipo,
					'objeto_id'   => $objeto,
					'persona_ref' => $persona,
					'prioridad'   => (int) ( $args['prioridad'] ?? 0 ),
					'estado'      => $estado,
					'caduca_en'   => $caduca,
					'creada_en'   => $ahora,
				)
			);
		} finally {
			Utils::release_lock( $llave, (string) $dueno );
		}
	}

	/**
	 * Pasa una plaza a `confirmada`. Idempotente.
	 *
	 * @param int $plaza Id de la plaza.
	 * @return true|\WP_Error
	 */
	public static function confirmar( int $plaza ) {
		$fila = self::estado( $plaza );

		if ( null === $fila ) {
			return new \WP_Error( 'no_existe', __( 'Esa plaza no existe.', 'convoca-core' ) );
		}

		$previo = self::revisar_confirmacion( $fila );

		if ( null !== $previo ) {
			return $previo;
		}

		$tipo   = (string) $fila['objeto_tipo'];
		$objeto = (int) $fila['objeto_id'];

		// El aforo se comprueba y se cambia el estado dentro del mismo cerrojo que usan reservar()
		// y promover(): fuera de él, dos confirmaciones simultáneas leían el mismo hueco y las dos
		// pasaban a `confirmada` (H-047).
		$llave = 'plazas_' . md5( $tipo . '|' . $objeto );
		$dueno = Utils::acquire_lock( $llave, 10 );

		if ( false === $dueno ) {
			return new \WP_Error( 'ocupado', __( 'Se está confirmando otra plaza en este momento. Inténtalo en unos segundos.', 'convoca-core' ) );
		}

		try {
			// Otra petición pudo cambiarla antes de que tuviéramos el cerrojo: se relee.
			$previo = self::revisar_confirmacion( self::estado( $plaza ), $tipo, $objeto );

			if ( null !== $previo ) {
				return $previo;
			}

			return self::cambiar_estado( $plaza, 'confirmada', null );
		} finally {
			Utils::release_lock( $llave, (string) $dueno );
		}
	}

	/**
	 * Decide si una plaza se puede confirmar: true si ya lo está, `WP_Error` si no procede y
	 * null si hay que seguir. Con `$tipo` y `$objeto` comprueba además el aforo de la espera.
	 *
	 * @param array<string, mixed>|null $fila   Fila de la plaza.
	 * @param string                     $tipo   Tipo de objeto de la plaza (vacío para no mirar aforo).
	 * @param int                        $objeto Id del objeto.
	 * @return true|\WP_Error|null
	 */
	private static function revisar_confirmacion( $fila, string $tipo = '', int $objeto = 0 ) {
		if ( null === $fila ) {
			return new \WP_Error( 'no_existe', __( 'Esa plaza no existe.', 'convoca-core' ) );
		}

		if ( 'confirmada' === $fila['estado'] ) {
			return true;
		}

		if ( ! in_array( $fila['estado'], array( 'reservada', 'en_espera' ), true ) ) {
			return new \WP_Error( 'estado_no_valido', __( 'Esa plaza ya no se puede confirmar.', 'convoca-core' ) );
		}

		if ( '' !== $tipo && 'en_espera' === $fila['estado'] && ! self::ilimitado( $tipo, $objeto ) && self::libres( $tipo, $objeto ) <= 0 ) {
			return new \WP_Error( 'sin_plazas', __( 'No quedan plazas para confirmar esta reserva.', 'convoca-core' ) );
		}

		return null;
	}

	/**
	 * Libera una plaza y, si hay espera, promueve a la siguiente persona.
	 *
	 * @param int $plaza Id de la plaza.
	 * @return true|\WP_Error
	 */
	public static function liberar( int $plaza ) {
		$fila = self::estado( $plaza );

		if ( null === $fila ) {
			return new \WP_Error( 'no_existe', __( 'Esa plaza no existe.', 'convoca-core' ) );
		}

		$ok = self::cambiar_estado( $plaza, 'liberada', null );

		if ( true === $ok ) {
			self::promover( (string) $fila['objeto_tipo'], (int) $fila['objeto_id'] );
		}

		return $ok;
	}

	/**
	 * Promueve de la lista de espera tantas plazas como huecos haya.
	 *
	 * @param string $tipo   Tipo.
	 * @param int    $objeto Id.
	 * @return int Plazas promovidas.
	 */
	public static function promover( string $tipo, int $objeto ): int {
		global $wpdb;

		// Sin tope de aforo no hay tope de promociones: se atiende la cola entera. Si no, `libres()` a 0
		// por «sin límite» dejaría a la gente esperando una plaza que nadie va a liberar nunca.
		$libres = self::ilimitado( $tipo, $objeto ) ? PHP_INT_MAX : self::libres( $tipo, $objeto );

		if ( $libres <= 0 ) {
			return 0;
		}

		$tabla = self::tabla( self::TABLA );
		$llave = 'plazas_' . md5( $tipo . '|' . $objeto );
		$dueno = Utils::acquire_lock( $llave, 10 );

		if ( false === $dueno ) {
			return 0;
		}

		$promovidas     = 0;
		$ids_promovidas = array();

		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT id FROM $tabla
					 WHERE objeto_tipo = %s AND objeto_id = %d AND estado = 'en_espera'
					 ORDER BY prioridad DESC, creada_en ASC, id ASC LIMIT %d",
					$tipo,
					$objeto,
					$libres
				)
			);

			foreach ( (array) $ids as $id ) {
				if ( true === self::cambiar_estado( (int) $id, 'reservada', gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ) ) {
					++$promovidas;
					$ids_promovidas[] = (int) $id;
				}
			}
		} finally {
			Utils::release_lock( $llave, (string) $dueno );
		}

		// Los avisos se disparan FUERA del cerrojo: quien los escucha (enroll) puede volver a
		// llamar a Plazas::confirmar() para dejar la plaza de la promoción en `confirmada`, y
		// con el cerrojo aún tomado en esta misma petición esa confirmación devolvía `ocupado`
		// y la plaza se quedaba en `reservada` (medido en la QA de la Fase A).
		foreach ( $ids_promovidas as $id_promovida ) {
			/**
			 * Una plaza ha salido de la lista de espera.
			 *
			 * Core mueve la plaza, pero no sabe si detrás hay una inscripción, una matrícula o un
			 * turno: quien la creó escucha esto y actualiza su propia entidad (en `enroll`, el
			 * estado de la inscripción y el aviso a la persona). Sin esto, alguien promovido se
			 * quedaba «en lista de espera» con plaza reservada.
			 *
			 * @param int    $plaza  Id de la plaza promovida.
			 * @param string $tipo   Tipo de objeto.
			 * @param int    $objeto Id del objeto.
			 */
			do_action( 'convoca_plaza_promovida', (int) $id_promovida, $tipo, $objeto );
		}

		return $promovidas;
	}

	/**
	 * Barrido: caduca las reservas vencidas y promueve su lista de espera.
	 *
	 * @return int Plazas caducadas.
	 */
	public static function caducar_vencidas(): int {
		global $wpdb;

		$tabla = self::tabla( self::TABLA );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$objetos = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DISTINCT objeto_tipo, objeto_id FROM $tabla
				 WHERE estado = 'reservada' AND caduca_en IS NOT NULL AND caduca_en < %s",
				current_time( 'mysql', true )
			)
		);

		if ( empty( $objetos ) ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$caducadas = (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE $tabla SET estado = 'caducada', caduca_en = NULL
				 WHERE estado = 'reservada' AND caduca_en IS NOT NULL AND caduca_en < %s",
				current_time( 'mysql', true )
			)
		);

		foreach ( (array) $objetos as $objeto ) {
			self::promover( (string) $objeto->objeto_tipo, (int) $objeto->objeto_id );
		}

		return $caducadas;
	}

	/**
	 * Guarda la fila de una plaza.
	 *
	 * @param array<string, mixed> $fila Columnas ya normalizadas.
	 * @return int|\WP_Error
	 */
	private static function guardar( array $fila ) {
		global $wpdb;

		// Sin persona no hay a quién deduplicar: la fila va con NULL para que la clave única
		// (objeto, persona) no impida la segunda inscripción anónima de la misma actividad. Con 0 se
		// colapsaban todas en una (medido en la demo: 7 inscripciones, 1 plaza).
		if ( (int) ( $fila['persona_ref'] ?? 0 ) <= 0 ) {
			$fila['persona_ref'] = null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$ok = $wpdb->insert(
			self::tabla( self::TABLA ),
			$fila,
			array( '%s', '%d', '%d', '%d', '%s', '%s', '%s' )
		);

		if ( ! $ok ) {
			return new \WP_Error( 'no_guardada', __( 'No se pudo guardar la plaza.', 'convoca-core' ) );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Una plaza por id.
	 *
	 * @param int $plaza Id.
	 * @return array<string, mixed>|null
	 */
	public static function estado( int $plaza ): ?array {
		global $wpdb;

		$tabla = self::tabla( self::TABLA );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$fila = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $tabla WHERE id = %d", $plaza ), ARRAY_A );

		return is_array( $fila ) ? $fila : null;
	}

	/**
	 * Id de la plaza viva de una persona, o 0 si no tiene.
	 *
	 * Sin ficha no hay identidad que deduplicar: `persona_ref = 0` se repite y el único no aplica.
	 *
	 * @param string $tipo    Tipo.
	 * @param int    $objeto  Id.
	 * @param int    $persona Ficha (0 si no tiene).
	 * @return int
	 */
	private static function ya_tiene( string $tipo, int $objeto, int $persona ): int {
		if ( $persona <= 0 ) {
			return 0;
		}

		$existente = self::estado_de( $tipo, $objeto, $persona );

		if ( null === $existente ) {
			return 0;
		}

		$vivas = array( 'reservada', 'confirmada', 'asistida', 'en_espera' );

		return in_array( $existente['estado'], $vivas, true ) ? (int) $existente['id'] : 0;
	}

	/**
	 * La plaza viva de una persona en un objeto, si la tiene.
	 *
	 * @param string $tipo    Tipo.
	 * @param int    $objeto  Id.
	 * @param int    $persona Ficha.
	 * @return array<string, mixed>|null
	 */
	private static function estado_de( string $tipo, int $objeto, int $persona ): ?array {
		global $wpdb;

		$tabla = self::tabla( self::TABLA );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$fila = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM $tabla WHERE objeto_tipo = %s AND objeto_id = %d AND persona_ref = %d ORDER BY id DESC LIMIT 1",
				$tipo,
				$objeto,
				$persona
			),
			ARRAY_A
		);

		return is_array( $fila ) ? $fila : null;
	}

	/**
	 * Cambia el estado de una plaza.
	 *
	 * @param int         $plaza  Id.
	 * @param string      $estado Nuevo estado.
	 * @param string|null $caduca Caducidad nueva (null la borra).
	 * @return true|\WP_Error
	 */
	private static function cambiar_estado( int $plaza, string $estado, ?string $caduca ) {
		global $wpdb;

		if ( ! in_array( $estado, self::ESTADOS, true ) ) {
			return new \WP_Error( 'estado_invalido', __( 'Estado de plaza desconocido.', 'convoca-core' ) );
		}

		$tabla = self::tabla( self::TABLA );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ok = $wpdb->query(
			$wpdb->prepare(
				"UPDATE $tabla SET estado = %s, caduca_en = %s WHERE id = %d",
				$estado,
				$caduca,
				$plaza
			)
		);

		if ( false === $ok ) {
			return new \WP_Error( 'no_actualizada', __( 'No se pudo actualizar la plaza.', 'convoca-core' ) );
		}

		return true;
	}
}
