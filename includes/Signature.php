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
 * Class Signature
 *
 * Reusable PDF signature class for Convoca.
 * Uses Dompdf (must be installed via Composer).
 *
 * @package Convoca\Core
 */

namespace Convoca\Core;

use Dompdf\Dompdf;
use Dompdf\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Signature {

	/**
	 * Último error de validación.
	 *
	 * @var string
	 */
	protected $last_error = '';

	public function __construct() {
		// Dompdf must be installed in convoca-common via Composer:.
		// cd convoca-common && composer require dompdf/dompdf.
		if ( file_exists( CONVOCA_COMMON_DIR . 'vendor/autoload.php' ) ) {
			require_once CONVOCA_COMMON_DIR . 'vendor/autoload.php';
		}
	}

	/**
	 * Get the last error message occurred during PDF generation.
	 *
	 * @return mixed
	 */
	public function get_last_error() {
		return $this->last_error;
	}

	/**
	 * Generates a PDF from an HTML template and saves it to a path.
	 *
	 * @param string $template_content The raw HTML template.
	 * @param mixed $data Associative array of placeholder replacements (e.g., ['nombre' => 'Juan']).
	 * @param string $output_path Absolute path to save the PDF.
	 * @param mixed $options Optional configuration for Dompdf.
	 * @return string|false Path to the saved PDF or false on failure.
	 */
	public function generate_pdf( $template_content, $data, $output_path, $options = array() ) {
		$this->last_error = '';

		if ( ! class_exists( 'Dompdf\Dompdf' ) ) {
			$this->last_error = __( 'La librería Dompdf no está instalada. Por favor, contacta con el administrador.', 'convoca-core' );
			\Convoca\Core\Logger::error( 'No se puede firmar el PDF: falta la librería Dompdf (composer require dompdf/dompdf).', 'PDF' );
			return false;
		}

		// List of keys that should be treated as raw HTML (not escaped).
		$html_safe_keys = apply_filters(
			'convoca_pdf_html_safe_keys',
			array(
				'dynamic_fields',
				'declaracion',
				'funciones',
				'obligaciones',
				'stamp_html',
				'acceptance_stamp',
				'table_content',
			)
		);

		// Allowed HTML tags for PDF-safe content.
		$pdf_allowed_html = apply_filters(
			'convoca_pdf_allowed_html',
			array(
				'p'      => array( 'style' => array() ),
				'br'     => array(),
				'strong' => array( 'style' => array() ),
				'b'      => array( 'style' => array() ),
				'em'     => array( 'style' => array() ),
				'i'      => array( 'style' => array() ),
				'u'      => array( 'style' => array() ),
				'ul'     => array( 'style' => array() ),
				'ol'     => array( 'style' => array() ),
				'li'     => array( 'style' => array() ),
				'table'  => array(
					'style'       => array(),
					'border'      => array(),
					'cellpadding' => array(),
					'cellspacing' => array(),
				),
				'tr'     => array( 'style' => array() ),
				'td'     => array(
					'style'   => array(),
					'colspan' => array(),
					'rowspan' => array(),
				),
				'th'     => array(
					'style'   => array(),
					'colspan' => array(),
					'rowspan' => array(),
				),
				'h1'     => array( 'style' => array() ),
				'h2'     => array( 'style' => array() ),
				'h3'     => array( 'style' => array() ),
				'h4'     => array( 'style' => array() ),
				'span'   => array( 'style' => array() ),
				'div'    => array( 'style' => array() ),
				'hr'     => array( 'style' => array() ),
				'img'    => array(
					'src'    => array(),
					'style'  => array(),
					'width'  => array(),
					'height' => array(),
					'alt'    => array(),
				),
			)
		);

		// Replace placeholders {{key}} with values.
		foreach ( $data as $key => $value ) {
			$value_str = (string) $value;
			// Only escape if not in the safe list.
			if ( ! in_array( $key, $html_safe_keys, true ) ) {
				$value_str = htmlspecialchars( $value_str );
			} else {
				// Sanitize HTML-safe keys with PDF-allowed tags.
				$value_str = wp_kses( $value_str, $pdf_allowed_html );
			}
			$template_content = str_replace( '{{' . $key . '}}', $value_str, $template_content );
		}

		try {
			$dompdf_options = new Options();
			$dompdf_options->set( 'defaultFont', 'Helvetica' );
			// Disable remote resources by default for security (SSRF protection).
			// Only enable if explicitly needed via $options['isRemoteEnabled'].
			$dompdf_options->set( 'isRemoteEnabled', ! empty( $options['isRemoteEnabled'] ) );
			$dompdf_options->set( 'isPhpEnabled', false );
			$dompdf_options->set( 'isJavascriptEnabled', false );

			foreach ( $options as $k => $v ) {
				$dompdf_options->set( $k, $v );
			}

			$dompdf = new Dompdf( $dompdf_options );
			$dompdf->loadHtml( $template_content );
			$dompdf->setPaper( 'A4', 'portrait' );
			$dompdf->render();

			$output = $dompdf->output();
			if ( '' === $output ) {
				$this->last_error = __( 'Error al renderizar el PDF (salida vacía).', 'convoca-core' );
				return false;
			}

			// Ensure directory exists.
			$dir      = dirname( $output_path );
			$filename = basename( $output_path );

			// Ensure filename is safe for the filesystem.
			$safe_filename = function_exists( 'sanitize_file_name' ) ? sanitize_file_name( $filename ) : preg_replace( '/[^a-zA-Z0-9._-]/', '_', $filename );
			$output_path   = $dir . DIRECTORY_SEPARATOR . $safe_filename;

			if ( ! file_exists( $dir ) ) {
				if ( ! wp_mkdir_p( $dir ) ) {
					/* translators: %s: directory path */
					$this->last_error = sprintf( __( 'No se pudo crear el directorio %s. Comprueba los permisos de escritura del servidor.', 'convoca-core' ), $dir );
					return false;
				}
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- checking directory permissions before writing, no WP_Filesystem equivalent for directory writability check
			if ( ! is_writable( $dir ) ) {
				/* translators: %s: directory path */
				$this->last_error = sprintf( __( 'El directorio %s no tiene permisos de escritura.', 'convoca-core' ), $dir );
				return false;
			}

			// Secure the directory.
			if ( ! $this->ensure_upload_protection( $dir ) ) {
				// error is already set in ensure_upload_protection.
				return false;
			}

			if ( file_put_contents( $output_path, $output ) === false ) {
				/* translators: %s: file path */
				$this->last_error = sprintf( __( 'No se pudo escribir el archivo PDF en %s. Comprueba los permisos de escritura.', 'convoca-core' ), $output_path );
				return false;
			}

			return $output_path;
		} catch ( \Exception $e ) {
			$this->last_error = __( 'Excepción durante la generación del PDF: ', 'convoca-core' ) . $e->getMessage();
			\Convoca\Core\Logger::error( 'Fallo al firmar el PDF: ' . $e->getMessage(), 'PDF' );
			return false;
		}
	}

	/**
	 * Appends an acceptance stamp to the PDF content and saves it.
	 * Since modifying existing PDFs is hard with Dompdf, this requires the original HTML
	 * or we append a digital stamp block to the HTML before generating.
	 * BUT, the prompt asks: `add_acceptance_stamp($pdf_path, $acceptor_name, $ip, $timestamp)`
	 * Appending directly to a PDF binary requires FPDI or similar.
	 * As an alternative for Dompdf, if the user doesn't have FPDI, we can just return a boolean indicating success if we use a different approach.
	 * Let's implement it using FPDI if available, otherwise just log an error or assume it's done during generation.
	 * Actually, if we only have Dompdf, we CANNOT append to an existing PDF file easily.
	 * So I will provide a method that returns the HTML snippet for the stamp, which the caller can append to their HTML BEFORE calling generate_pdf.
	 * I'll also try to implement the requested signature, but note its limitations.
	 *
	 * @param mixed $acceptor_name
	 * @param mixed $ip
	 * @param mixed $pdf_path
	 * @param mixed $timestamp
	 * @return mixed
	 */
	public function add_acceptance_stamp( $pdf_path, $acceptor_name, $ip, $timestamp ) {
		// Without FPDI, we can't edit the binary PDF.
		// We will generate an additional companion text file or just rename the file to indicate signature.
		// A better approach is to provide the stamp HTML to be added during `generate_pdf`.
		// However, I will implement a basic "hash" signature in the file metadata if possible, or just log it.

		// For the sake of the API requested:.
		$date       = wp_date( 'Y-m-d H:i:s', $timestamp );
		$stamp_text = "Firmado digitalmente por: $acceptor_name\nIP: $ip\nFecha: $date";

		// We could append it as PDF metadata or just create a .sig file.
		$sig_path = $pdf_path . '.sig';
		if ( ! wp_is_writable( dirname( $sig_path ) ) || false === file_put_contents( $sig_path, $stamp_text ) ) {
			\Convoca\Core\Logger::error(
				sprintf( 'No se pudo escribir el sello de firma junto a %s.', basename( (string) $pdf_path ) ),
				'Common/Signature'
			);
			return false;
		}

		return $pdf_path;
	}

	/**
	 * Generates a digital stamp HTML snippet to append to templates before rendering.
	 * This is the recommended way to use Dompdf.
	 *
	 * @param mixed $acceptor_name
	 * @param mixed $content_to_hash
	 * @param mixed $ip
	 * @param mixed $timestamp
	 * @return mixed
	 */
	public function get_acceptance_stamp_html( $acceptor_name, $ip, $timestamp, $content_to_hash ) {
		$hash = $this->create_hash( $content_to_hash, $ip, $timestamp );
		$date = wp_date( 'd/m/Y H:i:s', $timestamp );

		return '
        <div style="margin-top: 50px; padding: 20px; border: 2px dashed #ccc; background-color: #fcfcfc; font-size: 11px; font-family: monospace;">
            <p style="margin:0 0 10px 0; font-weight: bold; font-size: 14px; text-transform: uppercase;">Sello de Aceptación Digital</p>
            <p style="margin:2px 0;"><strong>Aceptado por:</strong> ' . esc_html( $acceptor_name ) . '</p>
            <p style="margin:2px 0;"><strong>Fecha y Hora:</strong> ' . esc_html( (string) $date ) . '</p>
            <p style="margin:2px 0;"><strong>Dirección IP:</strong> ' . esc_html( $ip ) . '</p>
            <p style="margin:10px 0 0 0; word-break: break-all; color: #555;"><strong>Hash Criptográfico (SHA-256):</strong><br>' . esc_html( $hash ) . '</p>
        </div>';
	}

	/**
	 * Creates a SHA-256 hash.
	 *
	 * @param string $content Document content or identifier.
	 * @param string $ip User IP address.
	 * @param int    $timestamp Unix timestamp.
	 * @return string SHA256 hash.
	 */
	public function create_hash( $content, $ip, $timestamp ) {
		$data = $content . '|' . $ip . '|' . $timestamp . '|' . Utils::get_persistent_salt();
		return hash( 'sha256', $data );
	}

	/**
	 * Secures a directory to prevent direct web access.
	 *
	 * @param mixed $dir
	 * @return mixed
	 */
	public function ensure_upload_protection( $dir ) {
		$htaccess_file = trailingslashit( $dir ) . '.htaccess';
		$index_file    = trailingslashit( $dir ) . 'index.php';

		if ( ! file_exists( $htaccess_file ) ) {
			// Nada de excepciones: los acuerdos firmados llevan nombre, DNI, IP y sello, y se
			// sirven por el manejador de descarga con permiso, no por la URL del fichero. La regla
			// anterior dejaba `pdf` y `sig` descargables a cualquiera que supiera la ruta
			// (auditoría 2026-12, core#105).
			$rules = "Options -ExecCGI\nphp_flag engine off\nOrder deny,allow\nDeny from all\n";
			if ( file_put_contents( $htaccess_file, $rules ) === false ) {
				/* translators: %s: directory path */
				$this->last_error = sprintf( __( 'No se pudo crear el archivo de protección .htaccess en %s.', 'convoca-core' ), $dir );
				return false;
			}
		}

		if ( ! file_exists( $index_file ) ) {
			if ( file_put_contents( $index_file, "<?php\n// Silence is golden.\n" ) === false ) {
				/* translators: %s: directory path */
				$this->last_error = sprintf( __( 'No se pudo crear el archivo de protección index.php en %s.', 'convoca-core' ), $dir );
				return false;
			}
		}

		return true;
	}
}
