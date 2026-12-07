<?php
/**
 * Shortcode [micatalogo].
 *
 * @package MiCatalogo
 */

defined( 'ABSPATH' ) || exit;

/**
 * El catálogo como shortcode.
 *
 * El widget de Elementor es una cáscara delgada sobre esto, así que el catálogo
 * también sirve donde Elementor no llega.
 */
class MICAT_Shortcode {

	/**
	 * Cuántos se dibujaron en esta página, para darle a cada uno su identificador.
	 *
	 * @var int
	 */
	private static $n = 0;

	/**
	 * Engancha.
	 */
	public function __construct() {
		add_shortcode( 'micatalogo', array( $this, 'render' ) );
	}

	/**
	 * Dibuja.
	 *
	 * @param array $atts Atributos.
	 * @return string
	 */
	public function render( $atts ) {
		$atts = self::shortcode_atts( $atts );

		MICAT_Assets::enqueue();

		self::$n ++;
		$atts['id'] = 'micat-' . self::$n;

		$orden = isset( $atts['orden'] ) ? $atts['orden'] : MICAT_Settings::get( 'orden' );
		$state = MICAT_Query::parse( $_GET, $orden ); // phpcs:ignore WordPress.Security.NonceVerification

		return MICAT_Render::catalog( $state, $atts );
	}

	/**
	 * Traduce los atributos del shortcode a los ajustes del renderizador.
	 *
	 * Lo que no venga se queda con lo que diga Ajustes, no con un valor fijo acá:
	 * así cambiar el ajuste cambia todos los catálogos de una.
	 *
	 * @param array $atts Atributos.
	 * @return array
	 */
	public static function shortcode_atts( $atts ) {
		$atts = is_array( $atts ) ? $atts : array();
		$out  = array();

		// Los mismos topes que el AJAX (`MICAT_Ajax::clean_args()`): el
		// shortcode lo escribe quien edita una página, que no siempre es el
		// dueño, y `por_pagina="100000"` dibujaba el catálogo entero.
		$enteros = array(
			'por_pagina'   => 96,
			'columnas'     => 6,
			'columnas_tab' => 6,
			'columnas_cel' => 6,
		);

		foreach ( $enteros as $key => $tope ) {
			if ( isset( $atts[ $key ] ) ) {
				$out[ $key ] = min( $tope, max( 1, (int) $atts[ $key ] ) );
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
			if ( isset( $atts[ $key ] ) ) {
				$out[ $key ] = in_array( strtolower( (string) $atts[ $key ] ), array( '1', 'si', 'sí', 'yes', 'true' ), true ) ? 1 : 0;
			}
		}

		if ( isset( $atts['posicion'] ) && in_array( $atts['posicion'], array( 'izquierda', 'arriba', 'cajon' ), true ) ) {
			$out['posicion'] = $atts['posicion'];
		}

		if ( isset( $atts['orden'] ) && isset( MICAT_Query::sorts()[ $atts['orden'] ] ) ) {
			$out['orden'] = $atts['orden'];
		}

		if ( isset( $atts['titulo'] ) ) {
			$out['titulo'] = sanitize_text_field( $atts['titulo'] );
		}

		if ( isset( $atts['color'] ) ) {
			$color = sanitize_hex_color( $atts['color'] );

			if ( $color ) {
				$out['color'] = $color;
			}
		}

		foreach ( array( 'incluir', 'excluir' ) as $key ) {
			if ( isset( $atts[ $key ] ) ) {
				$out[ $key ] = micat_slug_list( $atts[ $key ] );
			}
		}

		return $out;
	}
}
