<?php

/**
 * Convoca Core
 *
 * @package    Convoca\Core
 * @subpackage Admin
 *
 * @copyright  Copyright (C) 2026 Jose Carlos Nieto Ramos
 * @license    GPL-2.0-or-later
 */

/**
 * Pantalla «Cola de correo» (core#151).
 *
 * Existe porque el aviso del panel tiene que llevar a algún sitio donde se pueda hacer algo: mirar
 * qué correos fallaron, cuántas veces se intentó, con qué error, reintentar uno a mano o darlo por
 * perdido. Sin esta pantalla, el aviso solo diría «algo va mal».
 *
 * Vive bajo «Convoca → Sistema»: es una pantalla de mantenimiento, no del día a día.
 *
 * @package Convoca\Core
 */
namespace Convoca\Core\Admin;

use Convoca\Core\Mail_Queue;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Cola_De_Correo {

	/** Acción de `admin-post` para reintentar o descartar. */
	public const ACCION = 'convoca_mail_queue_accion';

	/** Slug de la pantalla. */
	public const SLUG = 'conv-mail-queue';

	/**
	 * Engancha el menú y el manejador de acciones.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACCION, array( __CLASS__, 'accion' ) );
	}

	/**
	 * Da de alta la pantalla. Se llama desde `admin_menu` en `admin-global-menu.php`.
	 */
	public static function menu(): void {
		// Oculta (padre ''): se llega desde el índice «Sistema» (core#162).
		add_submenu_page(
			'',
			__( 'Cola de correo', 'convoca-core' ),
			__( 'Cola de correo', 'convoca-core' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Atiende «Reintentar ahora» y «Descartar».
	 */
	public static function accion(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-core' ) );
		}

		$id        = isset( $_POST['fila'] ) ? absint( wp_unslash( $_POST['fila'] ) ) : 0;
		$operacion = isset( $_POST['operacion'] ) ? sanitize_key( wp_unslash( $_POST['operacion'] ) ) : '';

		check_admin_referer( self::ACCION . '_' . $id );

		$hecho = false;
		if ( 'reintentar' === $operacion ) {
			$hecho = Mail_Queue::reintentar( $id );
		} elseif ( 'descartar' === $operacion ) {
			$hecho = Mail_Queue::descartar( $id );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'      => self::SLUG,
					'estado'    => sanitize_key( (string) ( $_REQUEST['estado'] ?? '' ) ),
					'hecho'     => $hecho ? '1' : '0',
					'operacion' => $operacion,
					'fila'      => $id,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Pinta la pantalla.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos.', 'convoca-core' ) );
		}

		$estado = self::estado_pedido();

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Cola de correo', 'convoca-core' ) . '</h1>';
		echo '<p>' . esc_html__( 'Correos que fallaron al enviarse y esperan reintento. Se reintentan solos con espera creciente; aquí se pueden mirar, reintentar a mano o dar por perdidos.', 'convoca-core' ) . '</p>';

		self::aviso_de_accion();
		self::filtros( $estado );

		$filas = Mail_Queue::listar( $estado, 200 );

		if ( empty( $filas ) ) {
			echo '<p><em>' . esc_html__( 'No hay correos en este estado.', 'convoca-core' ) . '</em></p></div>';
			return;
		}

		echo '<table class="widefat striped">';
		self::cabecera();
		echo '<tbody>';

		foreach ( $filas as $fila ) {
			self::fila( $fila, $estado );
		}

		echo '</tbody></table>';
		echo '</div>';
	}

	/**
	 * Estado pedido por la URL, saneado contra los estados reales.
	 *
	 * @return string
	 */
	private static function estado_pedido(): string {
		$estado = isset( $_GET['estado'] ) ? sanitize_key( wp_unslash( $_GET['estado'] ) ) : '';

		return in_array( $estado, Mail_Queue::ESTADOS, true ) ? $estado : '';
	}

	/**
	 * Aviso de «hecho» o de «no se pudo», si se viene de una acción.
	 *
	 * Dice qué correo y qué ocurrió (issue #179): «Hecho.» a secas no sirve para saber
	 * si se reintentó o se descartó, ni cuál de las filas.
	 */
	private static function aviso_de_accion(): void {
		if ( ! isset( $_GET['hecho'] ) ) {
			return;
		}

		$bien      = '1' === (string) $_GET['hecho'];
		$operacion = isset( $_GET['operacion'] ) ? sanitize_key( wp_unslash( $_GET['operacion'] ) ) : '';
		$fila      = isset( $_GET['fila'] ) ? absint( wp_unslash( $_GET['fila'] ) ) : 0;
		$clase     = $bien ? 'notice-success' : 'notice-error';
		$texto     = self::texto_de_aviso( $bien, $operacion, $fila );

		echo '<div class="notice ' . esc_attr( $clase ) . ' is-dismissible"><p>' . esc_html( $texto ) . '</p></div>';
	}

	/**
	 * Texto del aviso según la operación y el resultado.
	 *
	 * @param bool   $bien      Si la acción salió bien.
	 * @param string $operacion Operación pedida.
	 * @param int    $fila      Id de la fila.
	 * @return string
	 */
	private static function texto_de_aviso( bool $bien, string $operacion, int $fila ): string {
		if ( $fila <= 0 || ! in_array( $operacion, array( 'reintentar', 'descartar' ), true ) ) {
			return $bien ? __( 'Acción completada.', 'convoca-core' ) : __( 'No se pudo completar la acción.', 'convoca-core' );
		}

		if ( 'reintentar' === $operacion ) {
			return $bien
				/* translators: %d: mail queue row id. */
				? sprintf( __( 'Correo #%d devuelto a la cola para reintentarlo.', 'convoca-core' ), $fila )
				/* translators: %d: mail queue row id. */
				: sprintf( __( 'No se pudo reintentar el correo #%d.', 'convoca-core' ), $fila );
		}

		return $bien
			/* translators: %d: mail queue row id. */
			? sprintf( __( 'Correo #%d descartado: queda marcado como muerto y no se reintenta.', 'convoca-core' ), $fila )
			/* translators: %d: mail queue row id. */
			: sprintf( __( 'No se pudo descartar el correo #%d.', 'convoca-core' ), $fila );
	}

	/**
	 * Enlaces de filtro por estado.
	 *
	 * @param string $estado Estado activo.
	 */
	private static function filtros( string $estado ): void {
		$pestanas = array(
			''          => __( 'Todas', 'convoca-core' ),
			'pendiente' => __( 'Pendientes', 'convoca-core' ),
			'muerto'    => __( 'Con error', 'convoca-core' ),
			'enviando'  => __( 'En curso', 'convoca-core' ),
		);

		echo '<p>';
		foreach ( $pestanas as $clave => $etiqueta ) {
			$url    = add_query_arg(
				array(
					'page'   => self::SLUG,
					'estado' => $clave,
				),
				admin_url( 'admin.php' )
			);
			$actual = $estado === $clave ? ' font-weight:700;' : '';
			echo '<a href="' . esc_url( $url ) . '" style="margin-right:14px;' . esc_attr( $actual ) . '">' . esc_html( $etiqueta ) . '</a>';
		}
		echo '</p>';
	}

	/**
	 * Cabecera de la tabla.
	 */
	private static function cabecera(): void {
		$titulos = array(
			__( 'Id', 'convoca-core' ),
			__( 'Cuándo', 'convoca-core' ),
			__( 'Destinatarios', 'convoca-core' ),
			__( 'Asunto', 'convoca-core' ),
			__( 'Origen', 'convoca-core' ),
			__( 'Intentos', 'convoca-core' ),
			__( 'Estado', 'convoca-core' ),
			__( 'Próximo intento', 'convoca-core' ),
			__( 'Último error', 'convoca-core' ),
			__( 'Acciones', 'convoca-core' ),
		);

		echo '<thead><tr>';
		foreach ( $titulos as $titulo ) {
			echo '<th scope="col">' . esc_html( $titulo ) . '</th>';
		}
		echo '</tr></thead>';
	}

	/**
	 * Nombre del estado tal como lo ven las pestañas (issue #179).
	 *
	 * Los valores de la base siguen en inglés; la tabla no los pinta crudos.
	 *
	 * @param string $estado Estado almacenado.
	 * @return string
	 */
	private static function etiqueta_estado( string $estado ): string {
		return match ( $estado ) {
			'pendiente' => __( 'Pendiente', 'convoca-core' ),
			'muerto'    => __( 'Con error', 'convoca-core' ),
			'enviando'  => __( 'En curso', 'convoca-core' ),
			default     => $estado,
		};
	}

	/**
	 * Una fila de la tabla.
	 *
	 * @param array<string, mixed> $fila   Fila de la cola.
	 * @param string               $estado Filtro activo.
	 */
	private static function fila( array $fila, string $estado ): void {
		$id            = (int) ( $fila['id'] ?? 0 );
		$destinatarios = json_decode( (string) ( $fila['recipients'] ?? '' ), true );
		$destinatarios = is_array( $destinatarios ) ? implode( ', ', $destinatarios ) : (string) ( $fila['recipients'] ?? '' );
		$proximo       = (string) ( $fila['next_attempt_at'] ?? '' );

		echo '<tr>';
		echo '<td>' . $id . '</td>';
		echo '<td>' . esc_html( self::local( (string) ( $fila['created_at'] ?? '' ) ) ) . '</td>';
		echo '<td>' . esc_html( $destinatarios ) . '</td>';
		echo '<td>' . esc_html( (string) ( $fila['subject'] ?? '' ) ) . '</td>';
		echo '<td>' . esc_html( trim( (string) ( $fila['plugin'] ?? '' ) . '/' . (string) ( $fila['template'] ?? '' ), '/' ) ) . '</td>';
		echo '<td>' . (int) ( $fila['attempts'] ?? 0 ) . '</td>';
		echo '<td>' . esc_html( self::etiqueta_estado( (string) ( $fila['status'] ?? '' ) ) ) . '</td>';
		echo '<td>' . esc_html( '' !== $proximo ? self::local( $proximo ) : '—' ) . '</td>';
		echo '<td>' . esc_html( (string) ( $fila['last_error'] ?? '' ) ) . '</td>';
		echo '<td>' . self::botones( $id, (string) ( $fila['status'] ?? '' ), $estado ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- lo construye `botones()` con todo escapado.
		echo '</tr>';
	}

	/**
	 * Botones de la fila. Solo se ofrecen los que tienen sentido para su estado.
	 *
	 * @param int    $id     Id de la fila.
	 * @param string $estado Estado actual.
	 * @param string $filtro Filtro de la pantalla, para volver a él.
	 * @return string HTML.
	 */
	private static function botones( int $id, string $estado, string $filtro ): string {
		if ( 'enviando' === $estado ) {
			return '—';
		}

		$salida = '';

		// Una fila muerta no se reintenta sola: el botón es justo lo que la revive.
		if ( 'muerto' === $estado ) {
			$salida .= self::formulario( $id, 'reintentar', __( 'Reintentar ahora', 'convoca-core' ), $filtro );
		} else {
			// Pendiente: va a reintentarse sola; lo que se puede hacer es darla por perdida.
			$salida .= self::formulario( $id, 'descartar', __( 'Descartar', 'convoca-core' ), $filtro );
		}

		return '' !== $salida ? $salida : '—';
	}

	/**
	 * Formulario de una acción, con su nonce.
	 *
	 * @param int    $id        Id de la fila.
	 * @param string $operacion Operación.
	 * @param string $etiqueta  Texto del botón.
	 * @param string $filtro    Filtro actual.
	 * @return string HTML.
	 */
	private static function formulario( int $id, string $operacion, string $etiqueta, string $filtro ): string {
		$confirmar = 'descartar' === $operacion
			? ' onclick="return confirm(\'' . esc_js( __( '¿Descartar este correo? Queda marcado como muerto y no se volverá a intentar.', 'convoca-core' ) ) . '\');"'
			: '';
		$html      = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline;margin-right:6px;">';
		$html     .= wp_nonce_field( self::ACCION . '_' . $id, '_wpnonce', true, false );
		$html     .= '<input type="hidden" name="action" value="' . esc_attr( self::ACCION ) . '">';
		$html     .= '<input type="hidden" name="fila" value="' . (int) $id . '">';
		$html     .= '<input type="hidden" name="operacion" value="' . esc_attr( $operacion ) . '">';
		$html     .= '<input type="hidden" name="estado" value="' . esc_attr( $filtro ) . '">';
		$html     .= '<button type="submit" class="button button-small"' . $confirmar . '>' . esc_html( $etiqueta ) . '</button>';
		$html     .= '</form>';

		return $html;
	}

	/**
	 * Fecha UTC de la tabla en la hora del sitio.
	 *
	 * @param string $utc Fecha `Y-m-d H:i:s` en UTC.
	 * @return string
	 */
	private static function local( string $utc ): string {
		$local = get_date_from_gmt( $utc, 'Y-m-d H:i' );

		return '' !== (string) $local ? (string) $local : $utc;
	}
}
