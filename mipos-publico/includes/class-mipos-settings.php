<?php
/**
 * Ajustes del plugin.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Opciones guardadas en una sola entrada de la tabla de opciones.
 */
class MIPOS_Settings {

	const OPTION = 'mipos_settings';

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_post_mipos_save_settings', array( $this, 'save' ) );
	}

	/**
	 * Valores por defecto.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'receipt_business'   => get_bloginfo( 'name' ),
			'receipt_tax_id'     => '',
			'receipt_address'    => '',
			'receipt_phone'      => '',
			'receipt_footer'     => __( '¡Gracias por su compra!', 'mipos' ),
			'receipt_width'      => '80',
			'receipt_auto'        => 'yes',
			'receipt_auto_credit' => 'yes',
			'receipt_balance'     => 'yes',
			'receipt_logo'       => 0,
			'receipt_logo_width' => 55,
			'receipt_show_name'  => 'yes',
			'receipt_page'       => 'driver',
			'receipt_print_mode' => 'frame',
			'receipt_content_width' => 0,
			'quote_valid_days'   => 7,
			'receipt_email'      => '',
			'quote_footer'       => __( 'Este documento es una cotización y está sujeto a cambios. Para más información, contáctanos.', 'mipos' ),
			'receipt_margin_left' => 2,
			'low_margin'         => 15,
			'cash_float'         => 0,
			// Apagado de fábrica: enciende un cambio en lo que se COBRA, y eso lo
			// decide él, no una actualización que le llega sola.
			'cash_rounding'      => 0,
			// Encendido de fábrica, al revés: no cambia ninguna cifra, solo deja
			// una copia guardada. Lo que sí sería una decisión suya es apagarlo.
			'backup_auto'        => 'yes',
			// El primer ajuste que NO es un valor suelto. Se guarda con lista
			// blanca y tope, como el detalle del arqueo en MIPOS_Cutoff.
			'quick_products'     => array(),
		);
	}

	/**
	 * Pestañas de la pantalla de ajustes.
	 *
	 * @return array
	 */
	public static function tabs() {
		return array(
			'boleta'  => __( 'Boleta', 'mipos' ),
			'general' => __( 'General', 'mipos' ),
		);
	}

	/**
	 * URL del logo de la boleta, si hay uno cargado.
	 *
	 * @param string $size Tamaño de la imagen.
	 * @return string
	 */
	public static function logo_url( $size = 'medium' ) {
		$id = (int) self::get( 'receipt_logo', 0 );

		if ( ! $id ) {
			return '';
		}

		$url = wp_get_attachment_image_url( $id, $size );

		return $url ? $url : '';
	}

	/**
	 * Imágenes de la biblioteca, para elegir el logo sin subir nada.
	 *
	 * @param string $search Texto a buscar en el nombre.
	 * @param int    $limit  Cuántas traer.
	 * @return array Lista de arrays con id, url y titulo.
	 */
	public static function library_images( $search = '', $limit = 24 ) {
		$args = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => array( 'image/png', 'image/jpeg', 'image/gif', 'image/webp' ),
			'posts_per_page' => (int) $limit,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'fields'         => 'ids',
			'no_found_rows'  => true,
		);

		$search = trim( (string) $search );

		if ( '' !== $search ) {
			$args['s'] = $search;
		}

		$out = array();

		foreach ( get_posts( $args ) as $id ) {
			$url = wp_get_attachment_image_url( $id, 'thumbnail' );

			if ( ! $url ) {
				continue;
			}

			$out[] = array(
				'id'     => (int) $id,
				'url'    => $url,
				'titulo' => get_the_title( $id ),
			);
		}

		return $out;
	}

	/**
	 * Todas las opciones.
	 *
	 * @return array
	 */
	public static function all() {
		return wp_parse_args( (array) MIPOS_Demo::opcion_get( self::OPTION, array() ), self::defaults() );
	}

	/**
	 * Una opción.
	 *
	 * @param string $key     Clave.
	 * @param mixed  $default Valor si no existe.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::all();

		if ( ! isset( $all[ $key ] ) || '' === $all[ $key ] ) {
			return null === $default ? '' : $default;
		}

		return $all[ $key ];
	}

	/**
	 * Guarda el formulario de ajustes.
	 */
	public function save() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_save_settings' );

		$current = self::all();
		$tab     = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'boleta';

		if ( ! isset( self::tabs()[ $tab ] ) ) {
			$tab = 'boleta';
		}

		// Cada pestaña guarda lo suyo y deja intacto lo de la otra.
		if ( 'general' === $tab ) {
			$current['low_margin'] = isset( $_POST['low_margin'] ) ? max( 0, (float) $_POST['low_margin'] ) : 15;
			$current['cash_float'] = isset( $_POST['cash_float'] ) ? max( 0, (float) $_POST['cash_float'] ) : 0;

			// Lista blanca: 0 es no redondear, y los otros tres son los múltiplos
			// que se ofrecen. Cualquier otra cosa apaga el redondeo en vez de
			// inventar un múltiplo.
			$pedido = isset( $_POST['cash_rounding'] ) ? (int) $_POST['cash_rounding'] : 0;
			$current['cash_rounding'] = in_array( $pedido, array( 10, 50, 100 ), true ) ? $pedido : 0;

			$current['backup_auto'] = isset( $_POST['backup_auto'] ) ? 'yes' : 'no';

			// Los botones fijos. Lista blanca de verdad: solo ids que existan,
			// que se puedan vender y que no estén repetidos, con el tope de los
			// huecos que hay. Lo que no pase por acá no llega a guardarse.
			$fijos = array();

			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$pedidos = isset( $_POST['quick_products'] ) && is_array( $_POST['quick_products'] )
				? wp_unslash( $_POST['quick_products'] )
				: array();

			foreach ( $pedidos as $pedido ) {
				$id = absint( $pedido );

				if ( ! $id || in_array( $id, $fijos, true ) ) {
					continue;
				}

				$product = wc_get_product( $id );

				if ( ! $product || ! $product->exists() || $product->is_type( 'variable' ) ) {
					continue;
				}

				$fijos[] = $id;

				if ( count( $fijos ) >= MIPOS_QUICK_SLOTS ) {
					break;
				}
			}

			$current['quick_products'] = $fijos;

			// El ranking se recalcula: ver la rejilla vieja durante una hora
			// después de fijar algo sería desconcertante.
			MIPOS_Products_Report::forget_top();
		} else {
			$current['receipt_business']   = isset( $_POST['receipt_business'] ) ? sanitize_text_field( wp_unslash( $_POST['receipt_business'] ) ) : '';
			$current['receipt_tax_id']     = isset( $_POST['receipt_tax_id'] ) ? sanitize_text_field( wp_unslash( $_POST['receipt_tax_id'] ) ) : '';
			$current['receipt_address']    = isset( $_POST['receipt_address'] ) ? sanitize_text_field( wp_unslash( $_POST['receipt_address'] ) ) : '';
			$current['receipt_phone']      = isset( $_POST['receipt_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['receipt_phone'] ) ) : '';
			$current['receipt_footer']     = isset( $_POST['receipt_footer'] ) ? sanitize_textarea_field( wp_unslash( $_POST['receipt_footer'] ) ) : '';
			$current['receipt_width']      = ( isset( $_POST['receipt_width'] ) && '58' === $_POST['receipt_width'] ) ? '58' : '80';
			$current['receipt_auto']        = isset( $_POST['receipt_auto'] ) ? 'yes' : 'no';
			$current['receipt_auto_credit'] = isset( $_POST['receipt_auto_credit'] ) ? 'yes' : 'no';
			$current['receipt_balance']    = isset( $_POST['receipt_balance'] ) ? 'yes' : 'no';
			$current['receipt_show_name']  = isset( $_POST['receipt_show_name'] ) ? 'yes' : 'no';
			$current['receipt_page']       = ( isset( $_POST['receipt_page'] ) && 'css' === $_POST['receipt_page'] ) ? 'css' : 'driver';
			$current['receipt_print_mode'] = ( isset( $_POST['receipt_print_mode'] ) && 'window' === $_POST['receipt_print_mode'] ) ? 'window' : 'frame';
			$current['receipt_content_width'] = isset( $_POST['receipt_content_width'] ) ? max( 0, min( 80, (int) $_POST['receipt_content_width'] ) ) : 0;
			$current['quote_valid_days']      = isset( $_POST['quote_valid_days'] ) ? max( 0, min( 365, (int) $_POST['quote_valid_days'] ) ) : 7;
			$current['receipt_email']         = isset( $_POST['receipt_email'] ) ? sanitize_email( wp_unslash( $_POST['receipt_email'] ) ) : '';
			$current['quote_footer']          = isset( $_POST['quote_footer'] ) ? sanitize_textarea_field( wp_unslash( $_POST['quote_footer'] ) ) : '';
			$current['receipt_margin_left']   = isset( $_POST['receipt_margin_left'] ) ? max( 0, min( 15, (int) $_POST['receipt_margin_left'] ) ) : 2;
			$current['receipt_logo_width'] = isset( $_POST['receipt_logo_width'] ) ? min( 100, max( 20, (int) $_POST['receipt_logo_width'] ) ) : 55;

			$logo = $this->handle_logo( (int) $current['receipt_logo'] );

			if ( is_wp_error( $logo ) ) {
				$this->back( $tab, '', $logo->get_error_message() );
			}

			$current['receipt_logo'] = $logo;
		}

		MIPOS_Demo::opcion_set( self::OPTION, $current );

		$this->back( $tab, 'settings' );
	}

	/**
	 * Sube el logo nuevo, o borra el que había.
	 *
	 * Se sube con el formulario normal en vez de la biblioteca de medios: así
	 * funciona igual dentro de la ventana emergente, que no carga los scripts
	 * pesados del panel.
	 *
	 * @param int $current ID del logo actual.
	 * @return int|WP_Error ID del logo que queda.
	 */
	private function handle_logo( $current ) {
		if ( ! empty( $_POST['receipt_logo_remove'] ) ) {
			return 0;
		}

		// Elegir una imagen que ya está en la biblioteca no pasa por ninguna
		// subida, así que funciona aunque el servidor rechace los envíos con
		// archivo.
		if ( ! empty( $_POST['receipt_logo_id'] ) ) {
			$chosen = absint( $_POST['receipt_logo_id'] );

			if ( $chosen && wp_attachment_is_image( $chosen ) ) {
				return $chosen;
			}

			return new WP_Error( 'mipos_bad_pick', __( 'Esa imagen ya no está en la biblioteca.', 'mipos' ) );
		}

		if ( empty( $_FILES['receipt_logo_file']['name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			return $current;
		}

		if ( ! current_user_can( 'upload_files' ) ) {
			return new WP_Error( 'mipos_no_upload', __( 'Tu usuario no puede subir archivos.', 'mipos' ) );
		}

		$type = wp_check_filetype( sanitize_file_name( wp_unslash( $_FILES['receipt_logo_file']['name'] ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		if ( ! in_array( $type['ext'], array( 'png', 'jpg', 'jpeg', 'gif', 'webp' ), true ) ) {
			return new WP_Error( 'mipos_bad_logo', __( 'El logo tiene que ser una imagen PNG, JPG, GIF o WEBP.', 'mipos' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// Un logo de boleta se imprime a 5 cm: no necesita las veinte medidas
		// que registran entre el tema, WooCommerce y los demás plugins.
		// Generarlas todas es trabajo pesado que en un servidor lento puede
		// pasarse del tiempo máximo y cortar la petición, que es justo lo que
		// se ve como "error crítico". Para esta subida se deja lo mínimo.
		$only_ours = function ( $sizes ) {
			return array_intersect_key( $sizes, array_flip( array( 'thumbnail', 'medium' ) ) );
		};

		$smaller = function () {
			return 1200;
		};

		add_filter( 'intermediate_image_sizes_advanced', $only_ours, 99 );
		add_filter( 'big_image_size_threshold', $smaller, 99 );

		try {
			$id = media_handle_upload( 'receipt_logo_file', 0 );
		} catch ( Throwable $e ) {
			$id = new WP_Error(
				'mipos_logo_failed',
				sprintf(
					/* translators: error message */
					__( 'No se pudo procesar la imagen: %s. Prueba con un archivo más liviano, por ejemplo un PNG de 600 px de ancho.', 'mipos' ),
					$e->getMessage()
				)
			);
		}

		remove_filter( 'intermediate_image_sizes_advanced', $only_ours, 99 );
		remove_filter( 'big_image_size_threshold', $smaller, 99 );

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		return (int) $id;
	}

	/**
	 * Vuelve a la pantalla de ajustes.
	 *
	 * @param string $tab     Pestaña activa.
	 * @param string $message Clave del aviso.
	 * @param string $error   Mensaje de error.
	 */
	private function back( $tab, $message = '', $error = '' ) {
		$args = array(
			'page' => 'mipos-ajustes',
			'tab'  => $tab,
		);

		if ( $message ) {
			$args['mipos_msg'] = $message;
		}

		if ( $error ) {
			$args['mipos_err'] = rawurlencode( $error );
		}

		if ( ! empty( $_POST['mipos_modal'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$args['mipos_modal'] = 1;
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}
}
