<?php
/**
 * Funciones de ayuda.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Devuelve el costo de un producto. Las variaciones heredan el costo del padre
 * cuando no tienen uno propio.
 *
 * @param int|WC_Product $product Producto o ID.
 * @return float
 */
function mipos_get_product_list_cost( $product ) {
	if ( is_numeric( $product ) ) {
		$product = wc_get_product( (int) $product );
	}

	if ( ! $product instanceof WC_Product ) {
		return 0.0;
	}

	$costo = $product->get_meta( MIPOS_Product_Fields::LIST_COST_KEY, true );

	if ( ( '' === $costo || null === $costo ) && $product->get_parent_id() ) {
		$padre = wc_get_product( $product->get_parent_id() );

		if ( $padre ) {
			$costo = $padre->get_meta( MIPOS_Product_Fields::LIST_COST_KEY, true );
		}
	}

	// Cero, no el costo pagado: quien pregunta decide con qué rellenar el hueco.
	return ( '' === $costo || null === $costo ) ? 0.0 : (float) $costo;
}

/**
 * Devuelve el costo de un producto. Las variaciones heredan el costo del padre
 * cuando no tienen uno propio.
 *
 * @param int|WC_Product $product Producto o ID.
 * @return float
 */
function mipos_get_product_cost( $product ) {
	if ( is_numeric( $product ) ) {
		$product = wc_get_product( (int) $product );
	}
	if ( ! $product instanceof WC_Product ) {
		return 0.0;
	}

	$cost = $product->get_meta( MIPOS_Product_Fields::COST_KEY, true );

	if ( ( '' === $cost || null === $cost ) && $product->get_parent_id() ) {
		$parent = wc_get_product( $product->get_parent_id() );
		if ( $parent ) {
			$cost = $parent->get_meta( MIPOS_Product_Fields::COST_KEY, true );
		}
	}

	if ( '' === $cost || null === $cost ) {
		return 0.0;
	}

	return (float) wc_format_decimal( $cost );
}

/**
 * Devuelve el código de barras guardado en un producto.
 *
 * @param int|WC_Product $product Producto o ID.
 * @return string
 */
function mipos_get_product_barcode( $product ) {
	if ( is_numeric( $product ) ) {
		$product = wc_get_product( (int) $product );
	}
	if ( ! $product instanceof WC_Product ) {
		return '';
	}

	return (string) $product->get_meta( MIPOS_Product_Fields::BARCODE_KEY, true );
}

/**
 * Margen sobre el precio de venta, en porcentaje.
 *
 * @param float $price Precio de venta.
 * @param float $cost  Costo.
 * @return float|null Null si no se puede calcular.
 */
function mipos_calc_margin( $price, $cost ) {
	$price = (float) $price;
	$cost  = (float) $cost;

	if ( $price <= 0 || $cost <= 0 ) {
		return null;
	}

	return ( ( $price - $cost ) / $price ) * 100;
}


/**
 * Lo que sube el cobro en efectivo por redondear, o 0 si no se redondea.
 *
 * **Hacia arriba y nunca hacia abajo.** Al múltiplo más cercano parecía lo
 * prudente hasta que se miraron sus totales: con precios terminados en 90, un
 * carro de seis productos suma `...940` y el múltiplo de $100 más cercano lo
 * bajaría a `...900`, regalando $40 en una venta donde él no regala nada.
 *
 * Y con dos topes, porque hacia arriba sin freno sí puede cobrar de más: el
 * ajuste no pasa de **$50** ni del **5 % de la venta**. Así se redondea la venta
 * de uno a cinco productos —4.990 → 5.000, 8.980 → 9.000, 23.950 → 24.000— y se
 * cobra exacto cuando llegar al múltiplo costaría demasiado: un carro de 28.940
 * (faltarían $60) o un producto de $250 (los $50 que faltan son un 20 %).
 *
 * @param float $pagar Lo que se le cobra en el mostrador, ya sin lo que trae de vuelta.
 * @return float El ajuste, siempre positivo o 0.
 */
function mipos_cash_rounding( $pagar ) {
	$paso  = (int) MIPOS_Settings::get( 'cash_rounding', 0 );
	$pagar = (float) $pagar;

	if ( $paso < 1 || $pagar <= 0 ) {
		return 0.0;
	}

	$objetivo = ceil( $pagar / $paso ) * $paso;
	$ajuste   = mipos_round( $objetivo - $pagar );

	if ( $ajuste <= 0 || $ajuste > MIPOS_ROUND_MAX || $ajuste > $pagar * MIPOS_ROUND_PCT ) {
		return 0.0;
	}

	return $ajuste;
}

/**
 * Parte el orden que llega de la URL: `columna_direccion`.
 *
 * **Sin columna válida no hay dirección que valga.** Un `?por=_asc` —columna
 * vacía, dirección buena— daría vuelta la tabla sin que nadie haya nombrado una
 * columna, y una tabla que se da vuelta sola es una tabla en la que uno deja de
 * confiar.
 *
 * La columna se busca siempre en la lista blanca de quien llama, así que lo que
 * venga de fuera no llega nunca a una consulta.
 *
 * @param string $valor    Lo que traía la URL.
 * @param array  $columnas Clave => dirección de la primera vez.
 * @param string $defecto  Columna por omisión.
 * @return array columna y dir.
 */
function mipos_parse_sort( $valor, $columnas, $defecto ) {
	$partes  = explode( '_', (string) $valor );
	$pedida  = isset( $partes[0] ) ? $partes[0] : '';
	$columna = isset( $columnas[ $pedida ] ) ? $pedida : $defecto;

	// La dirección cuenta solo si viene escrita de verdad. Con `?por=nombre_`
	// —guión y nada detrás— lo anterior leía un "desc" explícito, así que
	// `nombre` y `nombre_` ordenaban al revés el uno del otro.
	$dir = $columna === $pedida && isset( $partes[1] ) && in_array( $partes[1], array( 'asc', 'desc' ), true )
		? $partes[1]
		: ( isset( $columnas[ $columna ] ) ? $columnas[ $columna ] : 'desc' );

	return array(
		'columna' => $columna,
		'dir'     => $dir,
	);
}

/**
 * Ordena una lista de filas por uno de sus campos.
 *
 * Para las tablas que ya tienen sus filas en memoria — las de Reportes —, no
 * para las que ordena la base de datos.
 *
 * **Cómo compara**: si los dos valores son números, como números; si no, como
 * texto, sin distinguir acentos ni mayúsculas, porque "Ácido" va antes que
 * "Bolsa" y no después de "Zapato".
 *
 * Los desempates hacen que el orden sea **estable de verdad**: sin ellos, dos
 * filas con la misma cifra pueden salir en distinto orden en cada carga, y
 * entonces la paginación enseña una fila dos veces o ninguna.
 *
 * @param array  $filas      Filas.
 * @param string $campo      Campo por el que ordenar.
 * @param string $dir        asc o desc.
 * @param array  $desempates Campo => dirección, en orden de importancia.
 * @return array
 */
function mipos_sort_rows( $filas, $campo, $dir = 'desc', $desempates = array() ) {
	$signo = 'asc' === $dir ? 1 : -1;

	/**
	 * Compara dos valores del mismo campo.
	 *
	 * @param mixed $uno Uno.
	 * @param mixed $dos Otro.
	 * @return int
	 */
	$comparar = static function ( $uno, $dos ) {
		if ( is_numeric( $uno ) && is_numeric( $dos ) ) {
			return (float) $uno <=> (float) $dos;
		}

		return strnatcasecmp( remove_accents( (string) $uno ), remove_accents( (string) $dos ) );
	};

	usort(
		$filas,
		static function ( $a, $b ) use ( $campo, $signo, $desempates, $comparar ) {
			$cmp = $comparar(
				isset( $a[ $campo ] ) ? $a[ $campo ] : null,
				isset( $b[ $campo ] ) ? $b[ $campo ] : null
			);

			if ( 0 !== $cmp ) {
				return $signo * $cmp;
			}

			foreach ( $desempates as $otro => $otra_dir ) {
				if ( $otro === $campo ) {
					continue;
				}

				$cmp = $comparar(
					isset( $a[ $otro ] ) ? $a[ $otro ] : null,
					isset( $b[ $otro ] ) ? $b[ $otro ] : null
				);

				if ( 0 !== $cmp ) {
					return ( 'asc' === $otra_dir ? 1 : -1 ) * $cmp;
				}
			}

			return 0;
		}
	);

	return $filas;
}

/**
 * Métodos de pago disponibles en el POS.
 *
 * @return array
 */
function mipos_payment_methods() {
	return apply_filters(
		'mipos_payment_methods',
		array(
			'cash'     => __( 'Efectivo', 'mipos' ),
			'debit'    => __( 'Débito', 'mipos' ),
			'credit'   => __( 'Crédito', 'mipos' ),
			'transfer' => __( 'Transferencia', 'mipos' ),
			'fiado'    => __( 'Fiado (cuenta del cliente)', 'mipos' ),
		)
	);
}

/**
 * Etiqueta legible de un método de pago.
 *
 * @param string $method Clave del método.
 * @return string
 */
function mipos_payment_method_label( $method ) {
	$methods = mipos_payment_methods();
	return isset( $methods[ $method ] ) ? $methods[ $method ] : $method;
}

/**
 * Etiqueta corta, para cuando van varias juntas.
 *
 * "Efectivo + Fiado (cuenta del cliente)" no cabe en la columna de Ventas ni en
 * los 58 mm de la boleta. Solo se acortan las que lo necesitan; el resto usa su
 * etiqueta de siempre, así que no hay una segunda lista que se olvide de crecer
 * cuando alguien añada un método con el filtro.
 *
 * @param string $method Clave del método.
 * @return string
 */
function mipos_payment_method_short( $method ) {
	$cortas = apply_filters(
		'mipos_payment_method_shorts',
		array(
			'fiado' => __( 'Fiado', 'mipos' ),
		)
	);

	return isset( $cortas[ $method ] ) ? $cortas[ $method ] : mipos_payment_method_label( $method );
}

/**
 * Datos de moneda para el JavaScript del POS.
 *
 * @return array
 */
function mipos_currency_settings() {
	return array(
		'symbol'    => html_entity_decode( get_woocommerce_currency_symbol() ),
		'decimals'  => wc_get_price_decimals(),
		'decimal'   => wc_get_price_decimal_separator(),
		'thousand'  => wc_get_price_thousand_separator(),
		'position'  => get_option( 'woocommerce_currency_pos', 'left' ),
	);
}

/**
 * Cuántos botones rápidos caben en la rejilla de Vender.
 *
 * El tope de la lista de fijos es el mismo: fijar más de los que caben sería
 * prometer un botón que nunca se dibuja.
 */
define( 'MIPOS_QUICK_SLOTS', 12 );

/**
 * Los productos de los botones rápidos de Vender.
 *
 * Primero los que el dueño fijó en Ajustes, y el resto de los huecos se rellena
 * con los más vendidos, saltándose los que ya están fijados para no repetirlos.
 *
 * Cada uno sale con la forma de `MIPOS_Barcode::to_array()`, que es exactamente
 * el objeto que espera `addProduct()` en el POS: así el botón agrega al carrito
 * sin pedirle nada al servidor.
 *
 * @return array
 */
function mipos_quick_products() {
	$fijos = array_map( 'intval', (array) MIPOS_Settings::get( 'quick_products', array() ) );
	$ids   = array();

	foreach ( $fijos as $id ) {
		if ( $id && ! in_array( $id, $ids, true ) ) {
			$ids[] = $id;
		}
	}

	foreach ( MIPOS_Products_Report::top_sellers() as $id ) {
		if ( count( $ids ) >= MIPOS_QUICK_SLOTS ) {
			break;
		}

		if ( ! in_array( $id, $ids, true ) ) {
			$ids[] = $id;
		}
	}

	$out = array();

	foreach ( array_slice( $ids, 0, MIPOS_QUICK_SLOTS ) as $id ) {
		$product = wc_get_product( $id );

		if ( ! $product || ! $product->exists() ) {
			continue;
		}

		// Un producto variable no se puede vender: hay que elegir la variación.
		// Un botón que al tocarlo da error es peor que no tener el botón.
		if ( $product->is_type( 'variable' ) ) {
			continue;
		}

		if ( ! in_array( $product->get_status(), array( 'publish', 'private' ), true ) ) {
			continue;
		}

		$datos = MIPOS_Barcode::to_array( $product );

		// Sin precio no hay botón. Tocarlo agregaría una línea en cero y la
		// venta saldría cobrando de menos sin que nadie lo note: peor que no
		// tener el atajo. Aparece en cuanto se le ponga precio en el Catálogo.
		if ( $datos['price'] <= 0 ) {
			continue;
		}

		$out[] = $datos;
	}

	return $out;
}

/**
 * Precio en texto plano, para mensajes y notas de pedido.
 *
 * @param float $amount Monto.
 * @return string
 */
function mipos_price_text( $amount ) {
	return trim( wp_strip_all_tags( html_entity_decode( wc_price( (float) $amount ) ) ) );
}

/**
 * Redondea usando los decimales configurados en la tienda.
 *
 * @param float $amount Monto.
 * @return float
 */
function mipos_round( $amount ) {
	return round( (float) $amount, wc_get_price_decimals() );
}

/**
 * Meses de garantía de un producto, mirando al padre si es una variación.
 *
 * La garantía se pone en el producto, no en cada variación: una consola tiene
 * la misma garantía venga del color que venga.
 *
 * @param WC_Product|int $product Producto o su id.
 * @return int Meses, 0 si no tiene.
 */
function mipos_get_product_warranty( $product ) {
	$product = is_numeric( $product ) ? wc_get_product( $product ) : $product;

	if ( ! $product ) {
		return 0;
	}

	$meses = (int) $product->get_meta( MIPOS_Product_Fields::WARRANTY_KEY );

	if ( ! $meses && $product->get_parent_id() ) {
		$meses = (int) get_post_meta( $product->get_parent_id(), MIPOS_Product_Fields::WARRANTY_KEY, true );
	}

	return max( 0, $meses );
}

/**
 * Hasta cuándo cubre una garantía, o cadena vacía si no hay.
 *
 * @param string $fecha Fecha de la venta (Y-m-d o mysql).
 * @param int    $meses Meses de garantía.
 * @return string Y-m-d.
 */
function mipos_warranty_until( $fecha, $meses ) {
	$meses = (int) $meses;

	if ( $meses <= 0 || ! $fecha ) {
		return '';
	}

	// La zona, puesta desde el principio. Con `strtotime()` la fecha se leía
	// como medianoche en UTC y `wp_date()` la volvía a dibujar en la del
	// negocio, que va detrás: la garantía terminaba un día ANTES de lo
	// prometido, y ese día sale impreso en la boleta del cliente. Trampa 44.
	try {
		$desde = new DateTimeImmutable( $fecha, wp_timezone() );
	} catch ( Exception $e ) {
		return '';
	}

	// Sumar meses desborda igual que siempre: del 31 de enero, un mes son los
	// primeros días de marzo. Queda a favor del cliente y no se toca.
	return $desde->modify( '+' . $meses . ' months' )->format( 'Y-m-d' );
}

/**
 * Arranca un CSV pensado para abrirse en Excel de un doble clic.
 *
 * Escribe **solo el BOM**, y ahí está todo el asunto:
 *
 * - Con el BOM, Excel reconoce el archivo como UTF-8 y los acentos y las eñes
 *   salen bien. Sin él, "García" se abre como "GarcÃ­a".
 * - Las columnas las separa con `MIPOS_CSV_SEP` (punto y coma), que es el
 *   separador de listas de Excel en español. Con comas, cada fila cae entera
 *   en la primera columna.
 *
 * La tentación es escribir además la línea `sep=;`, que le dice el separador a
 * Excel sin depender de la configuración del computador. **No se puede**: en
 * cuanto Excel encuentra esa línea se salta la detección de UTF-8 y lee el
 * archivo como ANSI, o sea que arregla las columnas y rompe los acentos. Se
 * probó en el Excel del dueño y pasó exactamente eso (1.66.0 → 1.66.1). Entre
 * las dos, manda el BOM: el separador ya calza con su Excel.
 *
 * El importador entiende igual la línea `sep=` si la trae un archivo de fuera.
 *
 * @param resource $handle Archivo abierto.
 * @return string El separador que hay que pasarle a cada `fputcsv()`.
 */
function mipos_csv_start( $handle ) {
	fwrite( $handle, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions

	return MIPOS_CSV_SEP;
}

/**
 * Número para una celda de CSV, con el separador decimal de la tienda.
 *
 * Con `12345.00` en un Excel en español la celda queda como **texto**: no se
 * puede sumar ni ordenar. Se escribe con el separador que la tienda usa para
 * los precios (`,` acá), que es el mismo que espera el Excel del dueño y el
 * mismo que `wc_format_decimal()` sabe leer de vuelta al importar.
 *
 * Sin separador de miles a propósito: eso sí que confundiría al parseo.
 *
 * Los montos NO pasan por `mipos_csv_cell()`: un `-500,00` empieza por `-` y
 * acabaría con un apóstrofe delante, que es justo lo que no queremos.
 *
 * @param mixed $value    Monto.
 * @param int   $decimals Decimales.
 * @return string
 */
function mipos_csv_number( $value, $decimals = 2 ) {
	return number_format( (float) $value, $decimals, wc_get_price_decimal_separator(), '' );
}

/**
 * Deja una celda de CSV que Excel no vaya a ejecutar.
 *
 * Excel y LibreOffice tratan como **fórmula** toda celda que empiece por `=`,
 * `+`, `-` o `@` (y por tabulador o retorno de carro, que además rompen la
 * fila). Los nombres de producto vienen del importador y el teléfono del
 * cliente lo escribe él: `-Cable 3.5` sale como error de fórmula y
 * `+56 9 1234 5678` se evalúa como una suma. Con un apóstrofe delante, Excel
 * lo muestra tal cual y no lo interpreta.
 *
 * Los números pasan intactos a propósito: `-500.00` es una cifra, no una
 * fórmula, y con apóstrofe dejaría de sumar en la planilla.
 *
 * @param mixed $value Valor de la celda.
 * @return string
 */
function mipos_csv_cell( $value ) {
	$value = (string) $value;

	if ( '' === $value || is_numeric( $value ) ) {
		return $value;
	}

	return false !== strpos( "=+-@\t\r", $value[0] ) ? "'" . $value : $value;
}

/**
 * Días transcurridos desde una fecha. Null si la fecha viene vacía.
 *
 * @param string|null $date Fecha en formato MySQL.
 * @return int|null
 */
function mipos_days_since( $date ) {
	if ( empty( $date ) ) {
		return null;
	}

	$then = strtotime( $date );

	if ( ! $then ) {
		return null;
	}

	// created_at se guarda con current_time( 'mysql' ), o sea en la hora local
	// del sitio. Se compara contra ese mismo reloj para que la resta sea
	// correcta sea cual sea la zona horaria configurada.
	$now = strtotime( current_time( 'mysql' ) );

	return max( 0, (int) floor( ( $now - $then ) / DAY_IN_SECONDS ) );
}
