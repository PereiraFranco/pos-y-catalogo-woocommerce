<?php
/**
 * Gráficos en SVG, sin librerías externas.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Dibuja los gráficos de la pantalla de reportes.
 */
class MIPOS_Charts {

	/**
	 * Paleta del plugin.
	 *
	 * @return array
	 */
	public static function palette() {
		return array( '#1f8a70', '#2271b1', '#c2410c', '#7c3aed', '#b8860b', '#0f766e', '#9d174d', '#475569' );
	}

	/**
	 * Números cortos para los ejes: 1250000 -> 1,3M.
	 *
	 * @param float $value Valor.
	 * @return string
	 */
	public static function short_number( $value ) {
		$value = (float) $value;

		if ( abs( $value ) >= 1000000 ) {
			return number_format_i18n( $value / 1000000, 1 ) . 'M';
		}

		if ( abs( $value ) >= 1000 ) {
			return number_format_i18n( $value / 1000, 0 ) . 'k';
		}

		return number_format_i18n( $value, 0 );
	}

	/**
	 * Barras apiladas de una serie de tiempo: costo abajo, ganancia arriba.
	 *
	 * Cada tramo puede traer su `label` (el rótulo corto del eje) y su `title`
	 * (el largo del globito). Si no los trae, la clave se formatea como fecha,
	 * que es lo que hacía antes de que la serie pudiera ir por horas o por meses:
	 * quien llame con una serie diaria pelada sigue viendo lo mismo.
	 *
	 * @param array $series Tramo => label, title, sales, cost, profit, orders.
	 * @return string SVG.
	 */
	public static function daily_bars( $series ) {
		$count = count( $series );

		if ( ! $count ) {
			return '';
		}

		$width   = max( 620, min( 1200, $count * 26 ) );
		$height  = 260;
		$pad_l   = 52;
		$pad_r   = 10;
		$pad_t   = 14;
		$pad_b   = 30;
		$plot_w  = $width - $pad_l - $pad_r;
		$plot_h  = $height - $pad_t - $pad_b;
		$max     = 0;
		$step    = $plot_w / $count;
		$bar_w   = max( 3, $step * 0.62 );
		$every   = (int) max( 1, ceil( $count / 12 ) );
		$palette = self::palette();

		foreach ( $series as $day ) {
			$max = max( $max, $day['sales'] );
		}

		if ( $max <= 0 ) {
			$max = 1;
		}

		// Redondea el techo para que las líneas guía queden en números limpios.
		$magnitude = pow( 10, max( 0, floor( log10( $max ) ) ) );
		$max       = ceil( $max / $magnitude ) * $magnitude;

		$svg = '<svg class="mipos-chart" viewBox="0 0 ' . $width . ' ' . $height . '" role="img" xmlns="http://www.w3.org/2000/svg">';

		// Líneas guía.
		for ( $i = 0; $i <= 4; $i ++ ) {
			$y     = $pad_t + ( $plot_h * $i / 4 );
			$value = $max * ( 1 - $i / 4 );

			$svg .= '<line x1="' . $pad_l . '" y1="' . round( $y, 1 ) . '" x2="' . ( $width - $pad_r ) . '" y2="' . round( $y, 1 ) . '" stroke="#e5e7eb" stroke-width="1" />';
			$svg .= '<text x="' . ( $pad_l - 8 ) . '" y="' . round( $y + 4, 1 ) . '" text-anchor="end" font-size="11" fill="#6b7280">' . esc_html( self::short_number( $value ) ) . '</text>';
		}

		$index = 0;

		foreach ( $series as $day => $values ) {
			$x       = $pad_l + ( $step * $index ) + ( ( $step - $bar_w ) / 2 );
			$sales   = (float) $values['sales'];
			$cost    = (float) $values['cost'];
			$profit  = (float) $values['profit'];
			$total_h = $sales > 0 ? ( $sales / $max ) * $plot_h : 0;
			$label   = isset( $values['label'] ) ? $values['label'] : mysql2date( 'd/m', $day );

			$tooltip = sprintf(
				/* translators: 1: date, 2: sales, 3: cost, 4: profit, 5: orders */
				__( '%1$s — Ventas %2$s · Costo %3$s · Ganancia %4$s (%5$d ventas)', 'mipos' ),
				isset( $values['title'] ) ? $values['title'] : mysql2date( 'd/m/Y', $day ),
				mipos_price_text( $sales ),
				mipos_price_text( $cost ),
				mipos_price_text( $profit ),
				(int) $values['orders']
			);

			if ( $total_h > 0 ) {
				if ( $profit < 0 ) {
					$svg .= '<rect x="' . round( $x, 1 ) . '" y="' . round( $pad_t + $plot_h - $total_h, 1 ) . '" width="' . round( $bar_w, 1 ) . '" height="' . round( $total_h, 1 ) . '" fill="#b32d2e"><title>' . esc_html( $tooltip ) . '</title></rect>';
				} else {
					$cost_h   = $sales > 0 ? ( $cost / $max ) * $plot_h : 0;
					$profit_h = max( 0, $total_h - $cost_h );

					$svg .= '<g><title>' . esc_html( $tooltip ) . '</title>';
					$svg .= '<rect x="' . round( $x, 1 ) . '" y="' . round( $pad_t + $plot_h - $cost_h, 1 ) . '" width="' . round( $bar_w, 1 ) . '" height="' . round( $cost_h, 1 ) . '" fill="#c3ccd6" />';
					$svg .= '<rect x="' . round( $x, 1 ) . '" y="' . round( $pad_t + $plot_h - $total_h, 1 ) . '" width="' . round( $bar_w, 1 ) . '" height="' . round( $profit_h, 1 ) . '" fill="' . $palette[0] . '" />';
					$svg .= '</g>';
				}
			}

			if ( 0 === $index % $every ) {
				$svg .= '<text x="' . round( $x + $bar_w / 2, 1 ) . '" y="' . ( $height - 10 ) . '" text-anchor="middle" font-size="11" fill="#6b7280">' . esc_html( $label ) . '</text>';
			}

			$index ++;
		}

		$svg .= '<line x1="' . $pad_l . '" y1="' . ( $pad_t + $plot_h ) . '" x2="' . ( $width - $pad_r ) . '" y2="' . ( $pad_t + $plot_h ) . '" stroke="#9ca3af" stroke-width="1" />';
		$svg .= '</svg>';

		return $svg;
	}

	/**
	 * Barras de una sola serie, con su etiqueta debajo.
	 *
	 * Para preguntas de "cuándo": a qué hora y qué día se vende. No separa costo
	 * de ganancia como el gráfico diario — acá lo que importa es la forma, no la
	 * composición.
	 *
	 * @param array  $items Cada uno con label, value y (opcional) tooltip.
	 * @param string $color Color de las barras.
	 * @return string SVG.
	 */
	public static function simple_bars( $items, $color = '' ) {
		$count = count( $items );

		if ( ! $count ) {
			return '';
		}

		// El ancho de cada columna sale del rótulo más largo, no de un número
		// fijo. Este gráfico nació para horas y días ("9h", "Lun"), y con 46 de
		// ancho por barra los nombres de categoría ("Sin categoría",
		// "Tecnología") se montaban unos sobre otros.
		$largo = 0;

		foreach ( $items as $item ) {
			$largo = max( $largo, mb_strlen( (string) $item['label'] ) );
		}

		$color  = $color ? $color : self::palette()[1];
		$pad_l  = 48;
		$pad_r  = 10;
		$pad_t  = 12;
		$letra  = 6.6; // Ancho medio de un carácter a 11 px, con holgura.
		$plot_h = 142;
		$columna = max( 46, $largo * $letra + 12 );

		// Si los rótulos caben derechos dentro de 900 de ancho, van derechos.
		// Si no —trece categorías de la tienda, con "Sin categoría" y
		// "Uncategorized" de trece letras—, van inclinados: así caben enteros
		// en columnas de 60, y no hay que cortarlos ni hacer el dibujo más
		// ancho que la pantalla.
		$inclinar = $pad_l + $pad_r + $count * $columna > 900;
		$tope_inc = 22; // Inclinados, más de esto se corta con "…".

		if ( $inclinar ) {
			$width = (int) ceil( max( 320, min( 900, $pad_l + $pad_r + $count * 60 ) ) );
			$pad_b = (int) ceil( 18 + min( $largo, $tope_inc ) * $letra * 0.58 ); // sen 35° ≈ 0,57.
		} else {
			$width = (int) ceil( max( 320, $pad_l + $pad_r + $count * $columna ) );
			$pad_b = 26;
		}

		$height = $pad_t + $plot_h + $pad_b;
		$plot_w = $width - $pad_l - $pad_r;
		$step   = $plot_w / $count;
		$bar_w  = max( 4, min( 48, $step * 0.6 ) );
		$max    = 0;
		$caben  = $inclinar ? $tope_inc : max( 3, (int) floor( ( $step - 6 ) / $letra ) );

		foreach ( $items as $item ) {
			$max = max( $max, (float) $item['value'] );
		}

		if ( $max <= 0 ) {
			$max = 1;
		}

		$magnitude = pow( 10, max( 0, floor( log10( $max ) ) ) );
		$max       = ceil( $max / $magnitude ) * $magnitude;

		// El `min-width` va aquí y no en el CSS porque solo este dibujo sabe
		// cuánto mide: `.mipos-chart` trae 560 px fijos, pensados para el
		// gráfico de ventas por día. Con 7 barras esto mide 322, y estirarlo a
		// 560 agrandaba las letras casi al doble.
		//
		// Y un `max-width`: el CSS estira `.mipos-chart` al ancho del panel, y un
		// dibujo de 368 en un panel de 1.100 dejaba la letra de 11 px en 33. Más
		// de 1,6 veces su tamaño ya no se agranda.
		$svg = '<svg class="mipos-chart" style="min-width:' . (int) $width . 'px;max-width:' . (int) ceil( $width * 1.6 ) . 'px" viewBox="0 0 ' . $width . ' ' . $height . '" role="img" xmlns="http://www.w3.org/2000/svg">';

		for ( $i = 0; $i <= 2; $i ++ ) {
			$y     = $pad_t + ( $plot_h * $i / 2 );
			$value = $max * ( 1 - $i / 2 );

			$svg .= '<line x1="' . $pad_l . '" y1="' . round( $y, 1 ) . '" x2="' . ( $width - $pad_r ) . '" y2="' . round( $y, 1 ) . '" stroke="#e5e7eb" stroke-width="1" />';
			$svg .= '<text x="' . ( $pad_l - 8 ) . '" y="' . round( $y + 4, 1 ) . '" text-anchor="end" font-size="11" fill="#6b7280">' . esc_html( self::short_number( $value ) ) . '</text>';
		}

		$index = 0;

		foreach ( $items as $item ) {
			$valor = (float) $item['value'];
			$alto  = $valor > 0 ? ( $valor / $max ) * $plot_h : 0;
			$x     = $pad_l + ( $step * $index ) + ( ( $step - $bar_w ) / 2 );

			if ( $alto > 0 ) {
				$svg .= '<rect x="' . round( $x, 1 ) . '" y="' . round( $pad_t + $plot_h - $alto, 1 ) . '" width="' . round( $bar_w, 1 ) . '" height="' . round( $alto, 1 ) . '" fill="' . esc_attr( $color ) . '" rx="2">';
				$svg .= '<title>' . esc_html( isset( $item['tooltip'] ) ? $item['tooltip'] : $item['label'] ) . '</title>';
				$svg .= '</rect>';
			}

			$rotulo = (string) $item['label'];

			if ( mb_strlen( $rotulo ) > $caben ) {
				$rotulo = rtrim( mb_substr( $rotulo, 0, $caben - 1 ) ) . '…';
			}

			$cx = round( $x + $bar_w / 2, 1 );

			if ( $inclinar ) {
				// Anclado por el final y girado sobre la barra: el texto baja
				// hacia la izquierda y termina justo debajo de su columna.
				$cy   = $pad_t + $plot_h + 14;
				$svg .= '<text x="' . $cx . '" y="' . $cy . '" text-anchor="end" transform="rotate(-35 ' . $cx . ' ' . $cy . ')" font-size="11" fill="#6b7280">' . esc_html( $rotulo ) . '</text>';
			} else {
				$svg .= '<text x="' . $cx . '" y="' . ( $height - 8 ) . '" text-anchor="middle" font-size="11" fill="#6b7280">' . esc_html( $rotulo ) . '</text>';
			}

			$index ++;
		}

		$svg .= '<line x1="' . $pad_l . '" y1="' . ( $pad_t + $plot_h ) . '" x2="' . ( $width - $pad_r ) . '" y2="' . ( $pad_t + $plot_h ) . '" stroke="#9ca3af" stroke-width="1" />';
		$svg .= '</svg>';

		return $svg;
	}

	/**
	 * Barras apiladas de caja: lo que salió abajo, lo que quedó arriba, y el alto
	 * total es lo que entró.
	 *
	 * Nació para el Histórico —datos importados sin costo por producto, donde no
	 * hay "costo de lo vendido" que graficar, solo caja— y sirve igual para
	 * cualquier tramo de tiempo. Por eso el rótulo puede venir en los datos: si no
	 * viene, se usa la clave, que es lo que hacía cuando la clave era siempre un
	 * año.
	 *
	 * `abonos_venta` y `abonos_gasto` son opcionales y valen 0: el Histórico los
	 * necesita porque sus importados traen abonos aparte, y nadie más.
	 *
	 * @param array $series Tramo => array( label, ingresos, abonos_venta, gastos, abonos_gasto, utilidad ).
	 * @return string SVG.
	 */
	public static function year_bars( $series ) {
		$count = count( $series );

		if ( ! $count ) {
			return '';
		}

		// El tope sube de 900 a 1.200 y el ancho mínimo de barra baja de 20 a 6: con
		// cuatro años los dos números daban lo mismo que antes —440 px de lienzo y
		// barras de 47— pero con treinta días las barras de 20 px se montaban unas
		// sobre otras. El mínimo existe para que una sola barra no salga como un
		// hilo, no para imponer un ancho.
		$width   = max( 320, min( 1200, $count * 110 ) );
		$height  = 240;
		$pad_l   = 52;
		$pad_r   = 10;
		$pad_t   = 14;
		$pad_b   = 30;
		$plot_w  = $width - $pad_l - $pad_r;
		$plot_h  = $height - $pad_t - $pad_b;
		$step    = $plot_w / $count;
		$bar_w   = max( 6, $step * 0.5 );
		$every   = (int) max( 1, ceil( $count / 12 ) );
		$palette = self::palette();
		$max     = 0;

		foreach ( $series as $year_data ) {
			$in  = (float) $year_data['ingresos'] + ( isset( $year_data['abonos_venta'] ) ? (float) $year_data['abonos_venta'] : 0 );
			$out = (float) $year_data['gastos'] + ( isset( $year_data['abonos_gasto'] ) ? (float) $year_data['abonos_gasto'] : 0 );
			$max = max( $max, $in, $out );
		}

		if ( $max <= 0 ) {
			$max = 1;
		}

		$magnitude = pow( 10, max( 0, floor( log10( $max ) ) ) );
		$max       = ceil( $max / $magnitude ) * $magnitude;

		$svg = '<svg class="mipos-chart" viewBox="0 0 ' . $width . ' ' . $height . '" role="img" xmlns="http://www.w3.org/2000/svg">';

		for ( $i = 0; $i <= 4; $i ++ ) {
			$y     = $pad_t + ( $plot_h * $i / 4 );
			$value = $max * ( 1 - $i / 4 );

			$svg .= '<line x1="' . $pad_l . '" y1="' . round( $y, 1 ) . '" x2="' . ( $width - $pad_r ) . '" y2="' . round( $y, 1 ) . '" stroke="#e5e7eb" stroke-width="1" />';
			$svg .= '<text x="' . ( $pad_l - 8 ) . '" y="' . round( $y + 4, 1 ) . '" text-anchor="end" font-size="11" fill="#6b7280">' . esc_html( self::short_number( $value ) ) . '</text>';
		}

		$index = 0;

		foreach ( $series as $year => $values ) {
			$x        = $pad_l + ( $step * $index ) + ( ( $step - $bar_w ) / 2 );
			$cash_in  = (float) $values['ingresos'] + ( isset( $values['abonos_venta'] ) ? (float) $values['abonos_venta'] : 0 );
			$cash_out = (float) $values['gastos'] + ( isset( $values['abonos_gasto'] ) ? (float) $values['abonos_gasto'] : 0 );
			$utilidad = (float) $values['utilidad'];
			$label    = isset( $values['label'] ) ? $values['label'] : $year;

			// **Cuando se pierde, la barra mide lo que SALIÓ.** Medírla por lo que
			// entró dejaba en blanco los tramos más caros: un día con $320.000 de
			// arriendo y ninguna venta daba altura cero, o sea que el gasto más
			// grande del mes no se dibujaba. El rojo ya dice que se perdió; el alto
			// tiene que decir cuánto se fue.
			$alto_base = $utilidad < 0 ? $cash_out : $cash_in;
			$total_h   = $alto_base > 0 ? ( $alto_base / $max ) * $plot_h : 0;

			// El globito puede venir escrito de fuera: el Histórico habla de
			// entradas y salidas de caja, y Reportes de lo vendido contra lo que
			// costó. Llamar "entradas" a lo vendido mezclaría las dos preguntas que
			// la decisión 49 separa con tanto cuidado.
			$tooltip = isset( $values['tooltip'] ) ? $values['tooltip'] : sprintf(
				/* translators: 1: year, 2: income, 3: expenses, 4: profit */
				__( '%1$s — Entradas %2$s · Salidas %3$s · Utilidad %4$s', 'mipos' ),
				isset( $values['title'] ) ? $values['title'] : $label,
				mipos_price_text( $cash_in ),
				mipos_price_text( $cash_out ),
				mipos_price_text( $utilidad )
			);

			if ( $total_h > 0 ) {
				if ( $utilidad < 0 ) {
					$svg .= '<rect x="' . round( $x, 1 ) . '" y="' . round( $pad_t + $plot_h - $total_h, 1 ) . '" width="' . round( $bar_w, 1 ) . '" height="' . round( $total_h, 1 ) . '" fill="#b32d2e"><title>' . esc_html( $tooltip ) . '</title></rect>';
				} else {
					$cash_out_h = $cash_in > 0 ? ( $cash_out / $max ) * $plot_h : 0;
					$utilidad_h = max( 0, $total_h - $cash_out_h );

					$svg .= '<g><title>' . esc_html( $tooltip ) . '</title>';
					$svg .= '<rect x="' . round( $x, 1 ) . '" y="' . round( $pad_t + $plot_h - $cash_out_h, 1 ) . '" width="' . round( $bar_w, 1 ) . '" height="' . round( $cash_out_h, 1 ) . '" fill="#c3ccd6" />';
					$svg .= '<rect x="' . round( $x, 1 ) . '" y="' . round( $pad_t + $plot_h - $total_h, 1 ) . '" width="' . round( $bar_w, 1 ) . '" height="' . round( $utilidad_h, 1 ) . '" fill="' . $palette[0] . '" />';
					$svg .= '</g>';
				}
			}

			// Con muchas barras los rótulos se pisan, así que se saltan como en el
			// gráfico diario. Con pocas —los años del Histórico— `$every` vale 1 y
			// salen todos, igual que antes.
			if ( 0 === $index % $every ) {
				$svg .= '<text x="' . round( $x + $bar_w / 2, 1 ) . '" y="' . ( $height - 10 ) . '" text-anchor="middle" font-size="12" fill="#6b7280">' . esc_html( $label ) . '</text>';
			}

			$index ++;
		}

		$svg .= '<line x1="' . $pad_l . '" y1="' . ( $pad_t + $plot_h ) . '" x2="' . ( $width - $pad_r ) . '" y2="' . ( $pad_t + $plot_h ) . '" stroke="#9ca3af" stroke-width="1" />';
		$svg .= '</svg>';

		return $svg;
	}

	/**
	 * Dona de participación (formas de pago).
	 *
	 * @param array $slices Etiqueta => monto.
	 * @return string SVG.
	 */
	public static function donut( $slices ) {
		$total = array_sum( $slices );

		if ( $total <= 0 ) {
			return '';
		}

		$radius        = 62;
		$stroke        = 26;
		$circumference = 2 * M_PI * $radius;
		$palette       = self::palette();
		$offset        = 0;
		$index         = 0;

		$svg  = '<svg class="mipos-donut" viewBox="0 0 170 170" role="img" xmlns="http://www.w3.org/2000/svg">';
		$svg .= '<g transform="translate(85,85) rotate(-90)">';

		foreach ( $slices as $label => $value ) {
			$portion = $value / $total;
			$length  = $circumference * $portion;
			$color   = $palette[ $index % count( $palette ) ];

			$svg .= '<circle r="' . $radius . '" fill="none" stroke="' . esc_attr( $color ) . '" stroke-width="' . $stroke . '"';
			$svg .= ' stroke-dasharray="' . round( $length, 2 ) . ' ' . round( $circumference - $length, 2 ) . '"';
			$svg .= ' stroke-dashoffset="' . round( -$offset, 2 ) . '">';
			$svg .= '<title>' . esc_html( $label . ' — ' . mipos_price_text( $value ) . ' (' . number_format_i18n( $portion * 100, 1 ) . '%)' ) . '</title>';
			$svg .= '</circle>';

			$offset += $length;
			$index ++;
		}

		$svg .= '</g>';
		$svg .= '<text x="85" y="82" text-anchor="middle" font-size="13" font-weight="600" fill="#1d2327">' . esc_html( self::short_number( $total ) ) . '</text>';
		$svg .= '<text x="85" y="98" text-anchor="middle" font-size="10" fill="#6b7280">' . esc_html__( 'total', 'mipos' ) . '</text>';
		$svg .= '</svg>';

		return $svg;
	}
}
