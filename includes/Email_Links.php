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
 * Enlaces de correo: resolver la página real, no escribir la ruta.
 *
 * Un enlace escrito a mano (`home_url('/mi-area/')`) es un 404 esperando: en un
 * sitio cuyo panel se llama `/panel-socio/`, el CTA principal de TODOS los
 * correos —y el enlace del pie— llevaban a una página que no existe. Aquí se
 * resuelve la página que de verdad lleva el shortcode (o el slug esperado) y, si
 * no hay ninguna, el enlace **no se imprime**: mejor sin enlace que con un 404.
 *
 * Todo es sustituible por filtro, para que un sitio apunte donde quiera sin
 * tocar el plugin.
 *
 * @package Convoca\Core
 */

namespace Convoca\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Email_Links {

	/**
	 * Primera página publicada que lleva alguno de estos shortcodes, o que usa
	 * alguno de los slugs indicados.
	 *
	 * @param array<int,string> $shortcodes Tags a buscar, en orden de preferencia.
	 * @param array<int,string> $slugs      Slugs alternativos si no hay shortcode.
	 * @return \WP_Post|null
	 */
	private static function primera_pagina( array $shortcodes, array $slugs = array() ): ?object {
		foreach ( $shortcodes as $tag ) {
			$page = self::pagina_con_shortcode( $tag );

			if ( null !== $page ) {
				return $page;
			}
		}

		foreach ( $slugs as $slug ) {
			$page = get_page_by_path( $slug );
			if ( $page && 'publish' === $page->post_status ) {
				return $page;
			}
		}

		return null;
	}

	/**
	 * Página publicada que lleva un shortcode, sin cargar todo el sitio.
	 *
	 * Antes se traían TODAS las páginas con su contenido (`posts_per_page => -1`) y se filtraban en
	 * PHP, en cada llamada y dos veces por correo: un envío de 500 correos eran mil consultas con
	 * todo el contenido del sitio (core#118). Ahora es una consulta por shortcode, cacheada, y se
	 * invalida al guardar una página.
	 *
	 * @param string $tag Shortcode.
	 * @return \WP_Post|null Página, o `null`.
	 */
	private static function pagina_con_shortcode( string $tag ): ?\WP_Post {
		$clave = 'convoca_email_pagina_' . md5( $tag );
		$id    = get_transient( $clave );

		if ( false === $id ) {
			global $wpdb;

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$id = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts}
					 WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s
					 ORDER BY ID ASC LIMIT 1",
					'%[' . $wpdb->esc_like( $tag ) . '%'
				)
			);
			// phpcs:enable

			set_transient( $clave, $id, 12 * HOUR_IN_SECONDS );
		}

		$id = (int) $id;

		if ( $id <= 0 ) {
			return null;
		}

		$page = get_post( $id );

		if ( ! $page || 'publish' !== $page->post_status || ! has_shortcode( (string) $page->post_content, $tag ) ) {
			return null;
		}

		return $page;
	}

	/**
	 * Borra las páginas memorizadas cuando se guarda una.
	 *
	 * @param int $post_id Página guardada.
	 * @return void
	 */
	public static function invalidar_cache( int $post_id ): void {
		if ( 'page' !== get_post_type( $post_id ) ) {
			return;
		}

		foreach ( array( 'convoca_mi_area', 'convoca_mi_perfil' ) as $tag ) {
			delete_transient( 'convoca_email_pagina_' . md5( $tag ) );
		}
	}

	/**
	 * URL del área privada del socio: lo que alimenta `{login_url}` y el CTA
	 * «Acceder a Mi Área».
	 *
	 * @return string Cadena vacía si el sitio no tiene ninguna página de panel.
	 */
	public static function panel(): string {
		$page = self::primera_pagina(
			array( 'convoca_mi_area', 'convoca_mi_perfil' ),
			array( 'panel-socio', 'mi-area', 'area-socios', 'mi-area-socio' )
		);

		$url = $page ? (string) get_permalink( $page->ID ) : '';

		/**
		 * Filtra la URL del área privada que usan los correos.
		 *
		 * @param string $url URL resuelta ('' si no hay ninguna página).
		 */
		return (string) apply_filters( 'convoca_email_panel_url', $url );
	}

	/**
	 * Enlaces del pie de los correos: etiqueta => URL.
	 *
	 * La etiqueta es el **título real** de la página encontrada, así que el pie
	 * nunca anuncia algo que no existe; los enlaces que no resuelven no aparecen.
	 *
	 * @return array<string,string>
	 */
	public static function footer(): array {
		$links = array();

		$panel = self::primera_pagina(
			array( 'convoca_mi_area', 'convoca_mi_perfil' ),
			array( 'panel-socio', 'mi-area', 'area-socios', 'mi-area-socio' )
		);
		if ( $panel ) {
			$links[ self::etiqueta( $panel, __( 'Mi Área', 'convoca-core' ) ) ] = (string) get_permalink( $panel->ID );
		}

		$candidatos = array(
			array( 'contacto', 'contacta', 'contactanos', 'contacto-y-directorio' ),
			array( 'aviso-legal', 'politica-de-privacidad', 'privacidad', 'politica-de-cookies-ue' ),
		);

		foreach ( $candidatos as $slugs ) {
			$page = self::primera_pagina( array(), $slugs );
			if ( $page ) {
				$links[ self::etiqueta( $page, '' ) ] = (string) get_permalink( $page->ID );
			}
		}

		/**
		 * Filtra los enlaces del pie de los correos.
		 *
		 * @param array<string,string> $links Etiqueta => URL, ya resueltos.
		 */
		return (array) apply_filters( 'convoca_email_footer_links', $links );
	}

	/**
	 * Etiqueta visible de una página del pie: su título, y si no lo tiene, el
	 * texto por defecto.
	 *
	 * @param object $page         Página resuelta.
	 * @param string $por_defecto  Texto si la página no tiene título.
	 * @return string
	 */
	private static function etiqueta( object $page, string $por_defecto ): string {
		$titulo = isset( $page->post_title ) ? trim( (string) $page->post_title ) : '';

		return '' !== $titulo ? $titulo : $por_defecto;
	}
}

add_action( 'save_post_page', array( 'Convoca\\Core\\Email_Links', 'invalidar_cache' ), 10, 1 );
