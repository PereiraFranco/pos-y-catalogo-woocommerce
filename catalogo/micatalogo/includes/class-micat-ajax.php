<?php
/**
 * Filtrado sin recargar la página.
 *
 * @package MiCatalogo
 */

defined( 'ABSPATH' ) || exit;

/**
 * El extremo AJAX del catálogo.
 */
class MICAT_Ajax {

	/**
	 * Engancha las dos versiones: el catálogo es público.
	 */
	public function __construct() {
		add_action( 'wp_ajax_micat_filter', array( $this, 'filter' ) );
		add_action( 'wp_ajax_nopriv_micat_filter', array( $this, 'filter' ) );
	}

	/**
	 * Devuelve el panel y la zona de resultados ya dibujados.
	 *
	 * Devuelve HTML y no datos porque lo dibuja el mismo PHP que la primera carga:
	 * una plantilla aparte en JavaScript es la forma clásica de que la grilla
	 * filtrada termine viéndose distinta.
	 */
	public function filter() {
		$limite = self::limite();

		if ( is_wp_error( $limite ) ) {
			wp_send_json_error( array( 'mensaje' => $limite->get_error_message() ), 429 );
		}

		check_ajax_referer( 'micat_filter', 'nonce' );

		$args  = self::clean_args( isset( $_POST['args'] ) ? wp_unslash( $_POST['args'] ) : '' );
		$state = MICAT_Query::parse(
			isset( $_POST['estado'] ) ? wp_unslash( $_POST['estado'] ) : array(),
			isset( $args['orden'] ) ? $args['orden'] : ''
		);

		$result = MICAT_Query::run( $state, MICAT_Render::args( $args ) );

		wp_send_json_success(
			array(
				'panel'  => MICAT_Render::panel( $state, $result, $args ),
				'main'   => MICAT_Render::main( $state, $result, $args ),
				'url'    => MICAT_Query::url( $state ),
				'total'  => (int) $result['total'],
				'n'      => MICAT_Render::count_active( $state ),
				'pagina' => (int) $result['pagina'],
			)
		);
	}

	/**
	 * Límite de peticiones por IP y por minuto.
	 *
	 * El AJAX es público y cada petición cuesta dos `WP_Query` más hasta 96
	 * productos dibujados: sin límite, un script que lo martilla tumba el
	 * sitio. El nonce no frena eso, porque es el mismo para todos los
	 * visitantes y se lee del HTML. La IP se guarda solo como huella.
	 *
	 * Filtros: `micat_limite_ajax` (por minuto, 0 = sin límite) y `micat_ip`
	 * (de qué cabecera fiarse detrás de un proxy).
	 *
	 * @return true|WP_Error
	 */
	public static function limite() {
		$tope = (int) apply_filters( 'micat_limite_ajax', 60 );

		if ( $tope <= 0 ) {
			return true;
		}

		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip    = (string) apply_filters( 'micat_ip', $ip );
		$clave = 'micat_rl_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ), 0, 24 ) . '_' . gmdate( 'YmdHi' );
		$n     = (int) get_transient( $clave );

		if ( $n >= $tope ) {
			return new WP_Error( 'micat_lento', __( 'Demasiadas búsquedas seguidas. Espera un minuto.', 'micatalogo' ) );
		}

		set_transient( $clave, $n + 1, 2 * MINUTE_IN_SECONDS );

		return true;
	}

	/**
	 * Limpia los ajustes que llegan del navegador.
	 *
	 * Vienen del HTML, así que son del cliente: no deciden permisos, pero sí
	 * cuánto trabajo pide la consulta, y eso hay que acotarlo.
	 *
	 * @param mixed $raw JSON o arreglo.
	 * @return array
	 */
	private static function clean_args( $raw ) {
		$in = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
		$in = is_array( $in ) ? $in : array();

		$topes = array(
			'por_pagina'   => 96,
			'columnas'     => 6,
			'columnas_tab' => 6,
			'columnas_cel' => 6,
		);

		$out = array();

		foreach ( $topes as $key => $tope ) {
			if ( isset( $in[ $key ] ) ) {
				$out[ $key ] = min( $tope, max( 1, (int) $in[ $key ] ) );
			}
		}

		$casillas = array(
			'mostrar_buscar',
			'mostrar_cat',
			'mostrar_precio',
			'mostrar_stock',
			'mostrar_oferta',
			'mostrar_orden',
			'ocultar_agotados',
			'boton_carrito',
		);

		foreach ( $casillas as $key ) {
			if ( isset( $in[ $key ] ) ) {
				$out[ $key ] = empty( $in[ $key ] ) ? 0 : 1;
			}
		}

		// Cada valor se mira con `is_string()` / `is_scalar()` antes de usarlo:
		// el JSON lo arma el navegador, y `{"orden":[1]}` como clave de un
		// arreglo es un TypeError (un 500 sin sesión).
		if ( isset( $in['posicion'] ) && is_string( $in['posicion'] ) && in_array( $in['posicion'], array( 'izquierda', 'arriba', 'cajon' ), true ) ) {
			$out['posicion'] = $in['posicion'];
		}

		if ( isset( $in['orden'] ) && is_string( $in['orden'] ) && isset( MICAT_Query::sorts()[ $in['orden'] ] ) ) {
			$out['orden'] = $in['orden'];
		}

		if ( isset( $in['titulo'] ) && is_scalar( $in['titulo'] ) ) {
			$out['titulo'] = sanitize_text_field( mb_substr( (string) $in['titulo'], 0, 200 ) );
		}

		if ( isset( $in['id'] ) && is_scalar( $in['id'] ) ) {
			$out['id'] = sanitize_html_class( $in['id'] );
		}

		// La búsqueda de la página viaja con los ajustes, y como viene del navegador
		// lleva el mismo tope que el buscador.
		if ( isset( $in['busqueda'] ) ) {
			$out['busqueda'] = MICAT_Query::clean_search( $in['busqueda'] );
		}

		if ( isset( $in['color'] ) && is_string( $in['color'] ) ) {
			$color = sanitize_hex_color( $in['color'] );

			if ( $color ) {
				$out['color'] = $color;
			}
		}

		foreach ( array( 'incluir', 'excluir' ) as $key ) {
			if ( ! isset( $in[ $key ] ) ) {
				continue;
			}

			// Mismo tope que los filtros de la dirección, y por lo mismo: cada
			// slug es una cláusula del tax_query y esto llega sin sesión.
			$out[ $key ] = MICAT_Query::slugs( is_array( $in[ $key ] ) ? $in[ $key ] : array( $in[ $key ] ) );
		}

		return $out;
	}
}
