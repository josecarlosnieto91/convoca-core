<?php

/**
 * Convoca Core
 *
 * @package    Convoca\Core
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
 * Datos de evento de una entrada («este contenido es un evento») y su acceso.
 *
 * Vive en Core, no en el theme: son datos y su formulario de edición, no
 * presentación. El theme sigue publicando el schema.org y pintando las fechas,
 * pero lee los datos por aquí.
 *
 * Nota de convivencia con instalaciones antiguas: las claves heredadas
 * (las claves heredadas del sitio) NO se cablean aquí. El sitio que las tenga declara su
 * mapa con el filtro `convoca_event_meta_legacy_keys`, de modo que Convoca no
 * arrastra el nombre de ninguna asociación.
 *
 * @package Convoca\Core
 */

namespace Convoca\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Claves de meta que forman el evento de una entrada.
 *
 * @return array<int,string>
 */
function event_meta_keys(): array {
	return array(
		'_convoca_has_event',
		'_convoca_event_start_date',
		'_convoca_event_end_date',
		'_convoca_event_address',
		'_convoca_event_price',
		'_convoca_event_registration',
		'_convoca_event_places',
		'_convoca_event_deadline',
	);
}

/**
 * Normaliza un precio escrito por quien edita.
 *
 * Devuelve el precio con dos decimales y punto (`60.00`, `60.50`) o cadena vacía
 * si no es un número válido o es negativo. Se acepta la coma decimal porque es lo
 * que escribe media España: sin esto, «60,50» se descartaba en silencio y el
 * evento acababa publicado como gratuito en los datos estructurados.
 *
 * @param string $valor Valor tal cual llega del formulario.
 * @return string Precio normalizado, o '' si no sirve.
 */
function event_price_sanitize( string $valor ): string {
	$valor = trim( str_replace( ',', '.', $valor ) );

	if ( '' === $valor || ! is_numeric( $valor ) || (float) $valor < 0 ) {
		return '';
	}

	return number_format( (float) $valor, 2, '.', '' );
}

/**
 * Lee una meta de evento, con caída a las claves heredadas que declare el sitio.
 *
 * Lee PRIMERO la clave canónica y, si está vacía, la heredada que devuelva el
 * filtro `convoca_event_meta_legacy_keys` (mapa clave canónica => clave antigua).
 * Al guardar desde el formulario se escribe siempre la clave canónica, así el
 * dato se migra solo la próxima vez que se edita la entrada.
 *
 * @param int    $post_id  Identificador de la entrada.
 * @param string $meta_key Clave canónica (p. ej. '_convoca_event_start_date').
 * @return string Valor, o cadena vacía si no hay dato.
 */
function event_meta( int $post_id, string $meta_key ): string {
	$value = get_post_meta( $post_id, $meta_key, true );
	if ( '' !== (string) $value ) {
		return (string) $value;
	}

	$legacy = (array) apply_filters( 'convoca_event_meta_legacy_keys', array() );
	if ( isset( $legacy[ $meta_key ] ) && '' !== (string) $legacy[ $meta_key ] ) {
		return (string) get_post_meta( $post_id, (string) $legacy[ $meta_key ], true );
	}

	return '';
}

/**
 * Formatea la fecha del evento de una entrada.
 *
 * Sin fecha de evento devuelve cadena vacía: la fecha de publicación NO se
 * disfraza de fecha de actividad.
 *
 * @param int $post_id Identificador de la entrada.
 * @return string Texto de la fecha, o cadena vacía.
 */
function event_when( int $post_id ): string {
	$ini = (string) event_meta( $post_id, '_convoca_event_start_date' );
	if ( '' === $ini ) {
		return '';
	}

	$fin = (string) event_meta( $post_id, '_convoca_event_end_date' );

	try {
		$inicio = new \DateTimeImmutable( $ini, wp_timezone() );
	} catch ( \Exception $e ) {
		return $ini;
	}

	$text = (string) wp_date( 'j \d\e F, H:i', $inicio->getTimestamp() );

	if ( '' !== $fin && substr( $fin, 0, 10 ) !== substr( $ini, 0, 10 ) ) {
		try {
			$final = new \DateTimeImmutable( $fin, wp_timezone() );
			$text  = sprintf( '%s – %s', $text, (string) wp_date( 'j \d\e F', $final->getTimestamp() ) );
		} catch ( \Exception $e ) {
			$text = sprintf( '%s – %s', $text, $fin );
		}
	}

	return $text;
}

/**
 * Lugar del evento de una entrada.
 *
 * Se queda con el municipio/lugar: lo que va tras la primera coma suele ser la
 * dirección postal completa, que no aporta en una tarjeta.
 *
 * @param int $post_id Identificador de la entrada.
 * @return string Lugar, o cadena vacía.
 */
function event_where( int $post_id ): string {
	$dir = event_meta( $post_id, '_convoca_event_address' );
	$dir = trim( (string) preg_replace( '/\s+/', ' ', $dir ) );

	if ( strlen( $dir ) > 60 ) {
		$partes = explode( ',', $dir );
		$dir    = trim( $partes[0] );
	}

	return $dir;
}

/**
 * Normaliza una fecha y hora escrita por quien edita.
 *
 * Acepta lo que mandan los campos del panel (`2026-12-01T18:00`), lo que ya está
 * guardado (`2026-12-01 18:00:00`) y una fecha suelta. Devuelve `Y-m-d H:i:s` en
 * la zona del sitio, o cadena vacía si no se entiende: un plazo ilegible se trata
 * como «sin plazo», nunca como cerrado.
 *
 * @param string $valor Valor tal cual llega del formulario.
 * @return string Fecha normalizada, o '' si no sirve.
 */
function event_datetime_sanitize( string $valor ): string {
	$valor = trim( $valor );

	if ( '' === $valor ) {
		return '';
	}

	// El `!` del formato pone a cero lo que no venga en la cadena: sin él, PHP
	// rellena los segundos con la hora actual y un plazo «a las 18:00» acabaría
	// guardado a las 18:00:37.
	foreach ( array( '!Y-m-d\TH:i', '!Y-m-d H:i:s', '!Y-m-d H:i', '!Y-m-d' ) as $formato ) {
		$fecha = \DateTimeImmutable::createFromFormat( $formato, $valor, wp_timezone() );

		if ( ! $fecha instanceof \DateTimeImmutable ) {
			continue;
		}

		$errores = \DateTimeImmutable::getLastErrors();
		if ( is_array( $errores ) && ( $errores['warning_count'] > 0 || $errores['error_count'] > 0 ) ) {
			continue;
		}

		return $fecha->format( 'Y-m-d H:i:s' );
	}

	return '';
}

/**
 * Fecha límite de inscripción de una entrada.
 *
 * @param int $post_id Identificador de la entrada.
 * @return string Fecha `Y-m-d H:i:s`, o cadena vacía si no tiene.
 */
function event_deadline( int $post_id ): string {
	return (string) event_meta( $post_id, '_convoca_event_deadline' );
}

/**
 * Plazas de la inscripción de una entrada.
 *
 * @param int $post_id Identificador de la entrada.
 * @return int Plazas totales; 0 significa sin límite.
 */
function event_places( int $post_id ): int {
	return max( 0, (int) event_meta( $post_id, '_convoca_event_places' ) );
}

/**
 * ¿Esta entrada admite inscripción ahora mismo?
 *
 * Es la única puerta: tiene que ser un evento, tener la casilla de inscripción
 * marcada y no haber pasado su fecha límite. Un plazo ilegible NO cierra la
 * inscripción: un dato corrupto no puede dejar a la gente fuera.
 *
 * @param int $post_id Identificador de la entrada.
 * @return bool
 */
function event_registration_open( int $post_id ): bool {
	if ( '1' !== (string) event_meta( $post_id, '_convoca_has_event' ) ) {
		return false;
	}

	if ( '1' !== (string) event_meta( $post_id, '_convoca_event_registration' ) ) {
		return false;
	}

	$limite = event_deadline( $post_id );

	if ( '' === $limite ) {
		return true;
	}

	try {
		$fin = new \DateTimeImmutable( $limite, wp_timezone() );
	} catch ( \Exception $e ) {
		return true;
	}

	return $fin->getTimestamp() >= time();
}

/**
 * Registra el formulario «Evento» en la ficha de edición de la entrada.
 */
function event_meta_box(): void {
	add_meta_box(
		'convoca_event_meta',
		__( 'Event', 'convoca-core' ),
		__NAMESPACE__ . '\\event_meta_box_html',
		'post',
		'side',
		'default'
	);
}
add_action( 'add_meta_boxes', __NAMESPACE__ . '\\event_meta_box' );

/**
 * Pinta el bloque de evento en la ficha de edición.
 *
 * @param \WP_Post $post Entrada que se está editando.
 * @return void
 */
function event_meta_box_html( $post ): void {
	wp_nonce_field( 'convoca_event_meta', 'convoca_event_meta_nonce' );

	$has_event = event_meta( (int) $post->ID, '_convoca_has_event' );
	$inicio    = event_meta( (int) $post->ID, '_convoca_event_start_date' );
	$fin       = event_meta( (int) $post->ID, '_convoca_event_end_date' );
	$direccion = event_meta( (int) $post->ID, '_convoca_event_address' );
	?>
	<p>
		<label for="convoca_has_event">
			<input type="checkbox" id="convoca_has_event" name="convoca_has_event" value="1" <?php checked( $has_event, '1' ); ?>>
			<?php esc_html_e( 'This content is an event', 'convoca-core' ); ?>
		</label>
	</p>
	<p>
		<label for="convoca_event_start_date"><?php esc_html_e( 'Start date and time', 'convoca-core' ); ?></label>
		<input type="datetime-local" id="convoca_event_start_date" name="convoca_event_start_date"
			value="<?php echo esc_attr( $inicio ); ?>" style="width:100%">
	</p>
	<p>
		<label for="convoca_event_end_date"><?php esc_html_e( 'End date and time', 'convoca-core' ); ?></label>
		<input type="datetime-local" id="convoca_event_end_date" name="convoca_event_end_date"
			value="<?php echo esc_attr( $fin ); ?>" style="width:100%">
	</p>
	<p>
		<label for="convoca_event_address"><?php esc_html_e( 'Address / location', 'convoca-core' ); ?></label>
		<input type="text" id="convoca_event_address" name="convoca_event_address"
			value="<?php echo esc_attr( $direccion ); ?>" placeholder="<?php esc_attr_e( 'e.g. Main Street 1, Your Town, Spain', 'convoca-core' ); ?>" style="width:100%">
	</p>
	<p style="color:#666;font-size:12px;margin-top:8px;">
		<?php esc_html_e( 'Dates and address also feed the structured data search engines read. The price and the registration live below, with the places: they decide whether the enrolment is free or creates a payment.', 'convoca-core' ); ?>
	</p>
	<?php
	event_registration_box_html( (int) $post->ID );
}

/**
 * Pinta los campos de inscripción de la caja de evento.
 *
 * @param int $post_id Identificador de la entrada.
 * @return void
 */
function event_registration_box_html( int $post_id ): void {
	$registro = event_meta( $post_id, '_convoca_event_registration' );
	$plazas   = event_places( $post_id );
	$limite   = event_deadline( $post_id );
	?>
	<hr>
	<p>
		<label for="convoca_event_registration">
			<input type="checkbox" id="convoca_event_registration" name="convoca_event_registration" value="1" <?php checked( $registro, '1' ); ?>>
			<?php esc_html_e( 'Open registration', 'convoca-core' ); ?>
		</label>
	</p>
	<p>
		<label for="convoca_event_price"><?php esc_html_e( 'Price per person (EUR)', 'convoca-core' ); ?></label>
		<input type="number" id="convoca_event_price" name="convoca_event_price" step="0.01" min="0"
			value="<?php echo esc_attr( event_meta( $post_id, '_convoca_event_price' ) ); ?>" placeholder="0.00" style="width:100%">
		<span style="display:block;color:#666;font-size:12px;">
			<?php esc_html_e( 'Leave empty for free. With an amount, the enrolment starts as «pending payment» and a payment is created in the gateway.', 'convoca-core' ); ?>
		</span>
	</p>
	<p>
		<label for="convoca_event_places"><?php esc_html_e( 'Places available', 'convoca-core' ); ?></label>
		<input type="number" id="convoca_event_places" name="convoca_event_places" step="1" min="0"
			value="<?php echo esc_attr( $plazas > 0 ? (string) $plazas : '' ); ?>"
			placeholder="<?php esc_attr_e( 'No limit', 'convoca-core' ); ?>" style="width:100%">
	</p>
	<p>
		<label for="convoca_event_deadline"><?php esc_html_e( 'Registration deadline', 'convoca-core' ); ?></label>
		<input type="datetime-local" id="convoca_event_deadline" name="convoca_event_deadline"
			value="<?php echo esc_attr( '' !== $limite ? substr( str_replace( ' ', 'T', $limite ), 0, 16 ) : '' ); ?>" style="width:100%">
	</p>
	<p style="color:#666;font-size:12px;">
		<?php esc_html_e( 'Registration is handled by Convoca Enroll. Without the checkbox this content is only an announcement: no form, no places and no emails.', 'convoca-core' ); ?>
	</p>
	<?php
}

/**
 * Guarda los datos del evento.
 *
 * Escribe siempre las claves canónicas; las heredadas se siguen leyendo hasta
 * que el contenido se vuelve a editar.
 *
 * @param int $post_id Identificador de la entrada.
 * @return void
 */
/**
 * ¿Se puede guardar el evento de esta entrada?
 *
 * Las seis condiciones del `save_post` en una sola pregunta: sin nonce, en autoguardado, sin permiso,
 * en una revisión, en un autoguardado de WP o en un tipo que no es `post`, no se toca nada.
 *
 * @param int $post_id Identificador de la entrada.
 * @return bool
 */
function event_meta_save_allowed( int $post_id ): bool {
	if ( ! isset( $_POST['convoca_event_meta_nonce'] ) ) {
		return false;
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['convoca_event_meta_nonce'] ) ), 'convoca_event_meta' ) ) {
		return false;
	}
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return false;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return false;
	}
	// `save_post` es global: fuera revisiones, autoguardados y tipos donde el campo ni se muestra.
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return false;
	}

	return 'post' === get_post_type( $post_id );
}

function event_meta_save( int $post_id ): void {
	if ( ! event_meta_save_allowed( $post_id ) ) {
		return;
	}

	update_post_meta( $post_id, '_convoca_has_event', isset( $_POST['convoca_has_event'] ) ? '1' : '0' );

	foreach ( array(
		'convoca_event_start_date' => '_convoca_event_start_date',
		'convoca_event_end_date'   => '_convoca_event_end_date',
		'convoca_event_address'    => '_convoca_event_address',
	) as $field => $meta_key ) {
		if ( ! isset( $_POST[ $field ] ) ) {
			continue;
		}
		$value = sanitize_text_field( wp_unslash( $_POST[ $field ] ) );
		if ( '' !== $value ) {
			update_post_meta( $post_id, $meta_key, $value );
		} else {
			delete_post_meta( $post_id, $meta_key );
		}
	}

	// El precio no es texto libre: se normaliza aparte. Vacío o inválido borra el
	// meta (evento gratuito), que es el comportamiento de siempre.
	if ( isset( $_POST['convoca_event_price'] ) ) {
		$precio = event_price_sanitize( sanitize_text_field( wp_unslash( $_POST['convoca_event_price'] ) ) );
		if ( '' !== $precio ) {
			update_post_meta( $post_id, '_convoca_event_price', $precio );
		} else {
			delete_post_meta( $post_id, '_convoca_event_price' );
		}
	}

	event_registration_save( $post_id );
}

/**
 * Guarda los datos de inscripción de una entrada.
 *
 * La casilla se escribe siempre (1 o 0) porque apagarla tiene que poder deshacerse. Plazas y plazo
 * se borran cuando quedan vacíos: 0 plazas es «sin límite», no «cerrado», y un plazo vacío es «sin
 * plazo».
 *
 * @param int $post_id Identificador de la entrada.
 * @return void
 */
function event_registration_save( int $post_id ): void {
	// Inscripción: la casilla se escribe siempre (1 o 0) porque apagarla tiene que
	// poder deshacerse. Plazas y plazo se borran cuando quedan vacíos: 0 plazas es
	// «sin límite», no «cerrado», y un plazo vacío es «sin plazo».
	update_post_meta( $post_id, '_convoca_event_registration', isset( $_POST['convoca_event_registration'] ) ? '1' : '0' );

	if ( isset( $_POST['convoca_event_places'] ) ) {
		$plazas = max( 0, (int) sanitize_text_field( wp_unslash( $_POST['convoca_event_places'] ) ) );
		if ( $plazas > 0 ) {
			update_post_meta( $post_id, '_convoca_event_places', (string) $plazas );
		} else {
			delete_post_meta( $post_id, '_convoca_event_places' );
		}
	}

	if ( isset( $_POST['convoca_event_deadline'] ) ) {
		$limite = event_datetime_sanitize( sanitize_text_field( wp_unslash( $_POST['convoca_event_deadline'] ) ) );
		if ( '' !== $limite ) {
			update_post_meta( $post_id, '_convoca_event_deadline', $limite );
		} else {
			delete_post_meta( $post_id, '_convoca_event_deadline' );
		}
	}
}
add_action( 'save_post', __NAMESPACE__ . '\\event_meta_save' );
