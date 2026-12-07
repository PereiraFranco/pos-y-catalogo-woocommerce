<?php
/**
 * Opciones del plugin.
 *
 * @package MiCatalogo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lectura y guardado de las opciones.
 */
class MICAT_Settings {

	const OPTION = 'micat_opciones';

	/**
	 * Cache de la lectura, para no pegarle a la base en cada tarjeta.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Valores de fábrica.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// Los tres vienen apagados a propósito: se encienden de a uno y se mira
			// cada página con calma antes de seguir con la siguiente.
			'takeover'          => 0,
			'takeover_busqueda' => 0,
			'takeover_producto' => 0,
			// Los mismos valores del widget de /productos/, que es el aspecto que se
			// quiere en toda la tienda.
			'por_pagina'     => 15,
			'columnas'       => 5,
			'columnas_tab'   => 5,
			'columnas_cel'   => 3,
			'posicion'       => 'izquierda',
			'orden'          => 'relevancia',
			'mostrar_buscar' => 1,
			'mostrar_cat'    => 1,
			'mostrar_precio' => 1,
			'mostrar_stock'  => 1,
			'mostrar_oferta' => 1,
			'mostrar_orden'  => 1,
			'ocultar_agotados' => 0,
			'boton_carrito'  => 1,
			'color'          => '#006837',
		);
	}

	/**
	 * Todas las opciones.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		}

		return self::$cache;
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

		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Guarda, dejando cada valor en su tipo.
	 *
	 * @param array $input Datos del formulario.
	 * @return array Lo guardado.
	 */
	public static function save( $input ) {
		$out       = self::defaults();
		$numericas = array( 'por_pagina', 'columnas', 'columnas_tab', 'columnas_cel' );
		$casillas  = array(
			'takeover',
			'takeover_busqueda',
			'takeover_producto',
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
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}

		foreach ( $numericas as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$out[ $key ] = max( 1, (int) $input[ $key ] );
			}
		}

		$out['por_pagina'] = min( 96, $out['por_pagina'] );

		foreach ( array( 'columnas', 'columnas_tab', 'columnas_cel' ) as $key ) {
			$out[ $key ] = min( 6, $out[ $key ] );
		}

		if ( isset( $input['posicion'] ) && in_array( $input['posicion'], array( 'izquierda', 'arriba', 'cajon' ), true ) ) {
			$out['posicion'] = $input['posicion'];
		}

		if ( isset( $input['orden'] ) && isset( MICAT_Query::sorts()[ $input['orden'] ] ) ) {
			$out['orden'] = $input['orden'];
		}

		if ( isset( $input['color'] ) ) {
			$color = sanitize_hex_color( $input['color'] );

			if ( $color ) {
				$out['color'] = $color;
			}
		}

		update_option( self::OPTION, $out );
		self::$cache = $out;

		return $out;
	}

	/**
	 * Los ajustes en la forma que espera MICAT_Query::run().
	 *
	 * @return array
	 */
	public static function query_args() {
		return array(
			'por_pagina' => (int) self::get( 'por_pagina' ),
			'incluir'    => array(),
			'excluir'    => array(),
		);
	}
}
