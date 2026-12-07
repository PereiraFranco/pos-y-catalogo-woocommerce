<?php
/**
 * Dibujar un código de barras. Sin librería.
 *
 * Es la misma decisión que con los PDF: el navegador imprime y nosotros
 * ponemos el dibujo. Un código de barras son barras negras de ancho fijo, y
 * las tablas que dicen cuáles van son públicas y no cambian desde 1973. Meter
 * una librería para esto serían kilos de código de terceros para escribir
 * rectángulos.
 *
 * Se dibuja en SVG y no con `<div>`: el SVG lo imprime la impresora a SU
 * resolución, así que las barras salen con el borde limpio. Con divs, el
 * navegador redondea cada barra al píxel de pantalla y a 0,3 mm de ancho eso
 * es la diferencia entre que el lector lea y que no.
 *
 * **Lo que sale escaneado tiene que ser exactamente lo que está guardado en el
 * producto**, o el POS no lo encuentra. Por eso:
 *
 * - 13 dígitos con su dígito de control correcto -> EAN-13, que es lo que trae
 *   impreso la mercadería y lo que mejor lee cualquier lector.
 * - 8 dígitos con control correcto -> EAN-8.
 * - Cualquier otra cosa -> Code 128, que acepta letras, guiones y largos
 *   raros, y devuelve el texto tal cual.
 *
 * Un código de 13 dígitos con el control MAL no se dibuja como EAN-13: el
 * lector lo leería como otro número, o no lo leería. Ese cae a Code 128.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Códigos de barras en SVG.
 */
class MIPOS_Barcode_SVG {

	/**
	 * Ancho mínimo de la barra fina, en milímetros.
	 *
	 * Por debajo de esto una impresora de tinta o láser corriente empasta las
	 * barras y el lector falla. Es el límite para avisar de que el código no
	 * cabe en la etiqueta elegida.
	 */
	const MODULO_MIN = 0.25;

	/**
	 * Ancho máximo de la barra fina, en milímetros.
	 *
	 * Sin tope, un código corto en una etiqueta grande se estira hasta parecer
	 * un cebra gigante. 0,42 mm es un poco más que el tamaño nominal del EAN-13
	 * (0,33 mm), o sea grande pero normal.
	 */
	const MODULO_MAX = 0.42;

	/**
	 * Módulos en blanco a cada lado.
	 *
	 * No es decoración: el lector necesita ese blanco para saber dónde empieza
	 * el código. Una etiqueta recortada al ras de las barras no se lee.
	 */
	const SILENCIO = 10;

	/**
	 * Las tres tablas de EAN: siete módulos por dígito.
	 *
	 * L y G son las dos mitades izquierdas (la G es la R al revés), R es la
	 * derecha. Cuál se usa en cada posición lo dice `paridad()`.
	 *
	 * @return array
	 */
	private static function tablas_ean() {
		return array(
			'L' => array( '0001101', '0011001', '0010011', '0111101', '0100011', '0110001', '0101111', '0111011', '0110111', '0001011' ),
			'G' => array( '0100111', '0110011', '0011011', '0100001', '0011101', '0111001', '0000101', '0010001', '0001001', '0010111' ),
			'R' => array( '1110010', '1100110', '1101100', '1000010', '1011100', '1001110', '1010000', '1000100', '1001000', '1110100' ),
		);
	}

	/**
	 * El primer dígito del EAN-13 no se dibuja: se codifica en la mezcla de L
	 * y G de los seis siguientes. Por eso caben 13 dígitos en 12 posiciones.
	 *
	 * @return array
	 */
	private static function paridad() {
		return array( 'LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG', 'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL' );
	}

	/**
	 * Los 106 dibujos del Code 128, ya en unos y ceros: once módulos cada uno.
	 *
	 * Del 0 al 102 son los datos; el 103, 104 y 105 son los tres arranques (A,
	 * B y C). La parada va aparte porque es la única de trece módulos.
	 *
	 * La tabla NO está escrita a mano: se copió de una implementación de
	 * referencia. Un solo dígito cambiado aquí dibuja un código que se ve
	 * perfecto y se lee como otro número.
	 *
	 * @return array
	 */
	private static function patrones_128() {
		return explode(
			' ',
			'11011001100 11001101100 11001100110 10010011000 10010001100 ' .
			'10001001100 10011001000 10011000100 10001100100 11001001000 ' .
			'11001000100 11000100100 10110011100 10011011100 10011001110 ' .
			'10111001100 10011101100 10011100110 11001110010 11001011100 ' .
			'11001001110 11011100100 11001110100 11101101110 11101001100 ' .
			'11100101100 11100100110 11101100100 11100110100 11100110010 ' .
			'11011011000 11011000110 11000110110 10100011000 10001011000 ' .
			'10001000110 10110001000 10001101000 10001100010 11010001000 ' .
			'11000101000 11000100010 10110111000 10110001110 10001101110 ' .
			'10111011000 10111000110 10001110110 11101110110 11010001110 ' .
			'11000101110 11011101000 11011100010 11011101110 11101011000 ' .
			'11101000110 11100010110 11101101000 11101100010 11100011010 ' .
			'11101111010 11001000010 11110001010 10100110000 10100001100 ' .
			'10010110000 10010000110 10000101100 10000100110 10110010000 ' .
			'10110000100 10011010000 10011000010 10000110100 10000110010 ' .
			'11000010010 11001010000 11110111010 11000010100 10001111010 ' .
			'10100111100 10010111100 10010011110 10111100100 10011110100 ' .
			'10011110010 11110100100 11110010100 11110010010 11011011110 ' .
			'11011110110 11110110110 10101111000 10100011110 10001011110 ' .
			'10111101000 10111100010 11110101000 11110100010 10111011110 ' .
			'10111101110 11101011110 11110101110 11010000100 11010010000 ' .
			'11010011100'
		);
	}

	/**
	 * La parada, con su barra final de dos módulos.
	 */
	const PARADA_128 = '1100011101011';

	/**
	 * Dígito de control de un EAN, con los pesos 3 y 1 desde el final.
	 *
	 * @param string $digitos Los dígitos SIN el de control.
	 * @return int
	 */
	private static function control_ean( $digitos ) {
		$cuantos = strlen( $digitos );
		$suma    = 0;

		for ( $i = 0; $i < $cuantos; $i++ ) {
			// El último dígito de datos siempre pesa 3, y de ahí alternando
			// hacia atrás. Así vale igual para el EAN-13 y para el EAN-8.
			$peso  = ( 0 === ( ( $cuantos - 1 - $i ) % 2 ) ) ? 3 : 1;
			$suma += $peso * (int) $digitos[ $i ];
		}

		return ( 10 - ( $suma % 10 ) ) % 10;
	}

	/**
	 * Qué simbología le toca a este código.
	 *
	 * @param string $codigo Código guardado en el producto.
	 * @return string 'ean13', 'ean8', 'code128' o '' si no se puede dibujar.
	 */
	public static function tipo( $codigo ) {
		$codigo = trim( (string) $codigo );

		if ( '' === $codigo ) {
			return '';
		}

		if ( preg_match( '/^\d{13}$/', $codigo ) && (int) $codigo[12] === self::control_ean( substr( $codigo, 0, 12 ) ) ) {
			return 'ean13';
		}

		if ( preg_match( '/^\d{8}$/', $codigo ) && (int) $codigo[7] === self::control_ean( substr( $codigo, 0, 7 ) ) ) {
			return 'ean8';
		}

		// Code 128 dibuja el ASCII imprimible. Un código con acentos o con la
		// ñ no es un código de barras de verdad y no hay dónde meterlo.
		if ( preg_match( '/^[\x20-\x7E]+$/', $codigo ) ) {
			return 'code128';
		}

		return '';
	}

	/**
	 * Las barras, como una tira de unos y ceros (1 = negro).
	 *
	 * @param string $codigo Código.
	 * @return string '' si no se puede.
	 */
	public static function modulos( $codigo ) {
		$codigo = trim( (string) $codigo );

		switch ( self::tipo( $codigo ) ) {
			case 'ean13':
				return self::ean13( $codigo );
			case 'ean8':
				return self::ean8( $codigo );
			case 'code128':
				return self::code128( $codigo );
		}

		return '';
	}

	/**
	 * EAN-13: guarda, seis dígitos, guarda central, seis dígitos, guarda.
	 *
	 * @param string $codigo 13 dígitos.
	 * @return string
	 */
	private static function ean13( $codigo ) {
		$tablas  = self::tablas_ean();
		$paridad = self::paridad();
		$mezcla  = $paridad[ (int) $codigo[0] ];

		$bits = '101';

		for ( $i = 1; $i <= 6; $i++ ) {
			$cual  = $mezcla[ $i - 1 ];
			$bits .= $tablas[ $cual ][ (int) $codigo[ $i ] ];
		}

		$bits .= '01010';

		for ( $i = 7; $i <= 12; $i++ ) {
			$bits .= $tablas['R'][ (int) $codigo[ $i ] ];
		}

		return $bits . '101';
	}

	/**
	 * EAN-8: cuatro y cuatro, siempre L a la izquierda.
	 *
	 * @param string $codigo 8 dígitos.
	 * @return string
	 */
	private static function ean8( $codigo ) {
		$tablas = self::tablas_ean();
		$bits   = '101';

		for ( $i = 0; $i < 4; $i++ ) {
			$bits .= $tablas['L'][ (int) $codigo[ $i ] ];
		}

		$bits .= '01010';

		for ( $i = 4; $i < 8; $i++ ) {
			$bits .= $tablas['R'][ (int) $codigo[ $i ] ];
		}

		return $bits . '101';
	}

	/**
	 * Code 128.
	 *
	 * Si el código es todo dígitos se usa el juego C, que mete dos dígitos en
	 * cada símbolo: la etiqueta sale casi a la mitad de ancha, que en una de
	 * 38 mm es la diferencia entre que quepa y que no. Con largo impar, el
	 * primer dígito va en el juego B y se cambia a C para el resto.
	 *
	 * @param string $texto Código.
	 * @return string
	 */
	private static function code128( $texto ) {
		$patrones = self::patrones_128();
		$largo    = strlen( $texto );
		$digitos  = (bool) preg_match( '/^\d+$/', $texto );

		$valores = array();

		if ( $digitos && $largo >= 2 ) {
			$desde = 0;

			if ( 0 === $largo % 2 ) {
				$inicio = 105; // Arranca en el juego C.
			} else {
				$inicio    = 104; // Arranca en B por el dígito suelto…
				$valores[] = ord( $texto[0] ) - 32;
				$valores[] = 99; // …y se cambia a C.
				$desde     = 1;
			}

			for ( $i = $desde; $i < $largo; $i += 2 ) {
				$valores[] = (int) substr( $texto, $i, 2 );
			}
		} else {
			$inicio = 104; // Juego B: todo el ASCII imprimible.

			for ( $i = 0; $i < $largo; $i++ ) {
				$valores[] = ord( $texto[ $i ] ) - 32;
			}
		}

		// El control es la suma del arranque más cada valor por su posición.
		$suma = $inicio;

		foreach ( $valores as $pos => $valor ) {
			$suma += ( $pos + 1 ) * $valor;
		}

		$simbolos = array_merge( array( $inicio ), $valores, array( $suma % 103 ) );

		$bits = '';

		foreach ( $simbolos as $simbolo ) {
			$bits .= $patrones[ $simbolo ];
		}

		return $bits . self::PARADA_128;
	}

	/**
	 * Cuánto mide el código dibujado, en milímetros.
	 *
	 * Sirve para decidir antes de dibujar si cabe en la etiqueta.
	 *
	 * @param string $codigo    Código.
	 * @param float  $ancho_max Ancho disponible en mm.
	 * @return array modulo (mm de la barra fina), ancho (mm del dibujo), cabe.
	 */
	public static function medida( $codigo, $ancho_max ) {
		$bits = self::modulos( $codigo );

		if ( '' === $bits ) {
			return array(
				'modulo' => 0,
				'ancho'  => 0,
				'cabe'   => false,
			);
		}

		$total  = strlen( $bits ) + ( 2 * self::SILENCIO );
		$modulo = min( $ancho_max / $total, self::MODULO_MAX );

		return array(
			'modulo' => $modulo,
			'ancho'  => $modulo * $total,
			'cabe'   => $modulo >= self::MODULO_MIN,
		);
	}

	/**
	 * El código dibujado, listo para meter en el HTML.
	 *
	 * @param string $codigo Código.
	 * @param array  $args   ancho_max y alto, en milímetros.
	 * @return string SVG, o '' si el código no se puede dibujar.
	 */
	public static function svg( $codigo, $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'ancho_max' => 34,
				'alto'      => 11,
			)
		);

		$bits = self::modulos( $codigo );

		if ( '' === $bits ) {
			return '';
		}

		$medida = self::medida( $codigo, $args['ancho_max'] );
		$total  = strlen( $bits ) + ( 2 * self::SILENCIO );

		// Las barras pegadas se dibujan como un solo rectángulo. Son la mitad
		// de rectángulos y, sobre todo, no queda una costura blanca entre dos
		// barras vecinas cuando la impresora redondea.
		$rects = '';
		$i     = 0;

		while ( $i < strlen( $bits ) ) {
			if ( '1' !== $bits[ $i ] ) {
				$i++;
				continue;
			}

			$largo = 0;

			while ( $i + $largo < strlen( $bits ) && '1' === $bits[ $i + $largo ] ) {
				$largo++;
			}

			$rects .= sprintf(
				'<rect x="%d" y="0" width="%d" height="%d"/>',
				$i + self::SILENCIO,
				$largo,
				100
			);

			$i += $largo;
		}

		// El viewBox va en módulos y el tamaño en milímetros: así el navegador
		// escala sin que nosotros redondeemos nada.
		return sprintf(
			'<svg class="codigo" xmlns="http://www.w3.org/2000/svg" width="%1$smm" height="%2$smm" viewBox="0 0 %3$d 100" preserveAspectRatio="none" shape-rendering="crispEdges" role="img" aria-label="%4$s">%5$s</svg>',
			esc_attr( number_format( $medida['ancho'], 3, '.', '' ) ),
			esc_attr( number_format( (float) $args['alto'], 3, '.', '' ) ),
			(int) $total,
			esc_attr( $codigo ),
			$rects
		);
	}
}
