<?php
/**
 * Cálculo de los datos de los reportes.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Agrega ventas, costos, utilidad y fiados de un período.
 */
class MIPOS_Reports {

	/**
	 * Estados que cuentan como venta realizada.
	 *
	 * @return array
	 */
	public static function counted_statuses() {
		return apply_filters( 'mipos_report_statuses', array( 'completed', 'processing', 'on-hold' ) );
	}

	/**
	 * Rangos predefinidos.
	 *
	 * @return array
	 */
	public static function presets() {
		return array(
			'today'      => __( 'Hoy', 'mipos' ),
			'7'          => __( 'Últimos 7 días', 'mipos' ),
			'30'         => __( 'Últimos 30 días', 'mipos' ),
			'month'      => __( 'Este mes', 'mipos' ),
			'last_month' => __( 'Mes pasado', 'mipos' ),
			'year'       => __( 'Este año', 'mipos' ),
		);
	}

	/**
	 * Convierte el rango pedido en fechas concretas.
	 *
	 * @param string $range Clave del rango.
	 * @param string $from  Fecha inicial personalizada.
	 * @param string $to    Fecha final personalizada.
	 * @return array from, to, key.
	 */
	public static function resolve_range( $range, $from = '', $to = '' ) {
		$now   = new DateTimeImmutable( 'now', wp_timezone() );
		$today = $now->format( 'Y-m-d' );

		// Las fechas del rango a medida llegan de la URL y pueden ser cualquier
		// cosa. Sin esta comprobación, `?range=custom&from=zzz` no daba un período
		// vacío: reventaba con `DateMalformedStringException` en las OCHO pantallas
		// que arman un `DateTimeImmutable` con esto —Ventas, Reportes, Productos,
		// el corte y las devoluciones—, con la traza y la ruta del servidor a la
		// vista. Una fecha imposible cae al período por defecto, que es lo que se
		// estaba mirando antes de escribirla mal.
		//
		// **La forma no alcanza, y esa fue la mitad que faltó la primera vez.**
		// `2026-13-01` y `9999-99-99` pasan la regex y revientan igual; `2026-02-30`
		// no revienta pero PHP lo convierte en el 1 de marzo sin avisar, y
		// `0000-00-00` acaba imprimiendo "del 29/11/-0001" en pantalla. `checkdate()`
		// es quien sabe si ese día existe. Ver trampa 64.
		$mipos_fecha_ok = static function ( $fecha ) {
			if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $fecha, $mipos_partes ) ) {
				return false;
			}

			return checkdate( (int) $mipos_partes[2], (int) $mipos_partes[3], (int) $mipos_partes[1] );
		};

		if ( 'custom' === $range && $mipos_fecha_ok( $from ) && $mipos_fecha_ok( $to ) ) {
			// Si vienen al revés, se dan vuelta en vez de devolver un período vacío.
			if ( $from > $to ) {
				$swap = $from;
				$from = $to;
				$to   = $swap;
			}

			return array(
				'from' => $from,
				'to'   => $to,
				'key'  => 'custom',
			);
		}

		switch ( $range ) {
			case 'today':
				$start = $today;
				$end   = $today;
				break;
			case '7':
				$start = $now->modify( '-6 days' )->format( 'Y-m-d' );
				$end   = $today;
				break;
			case 'month':
				$start = $now->format( 'Y-m-01' );
				$end   = $today;
				break;
			case 'last_month':
				$start = $now->modify( 'first day of last month' )->format( 'Y-m-d' );
				$end   = $now->modify( 'last day of last month' )->format( 'Y-m-d' );
				break;
			case 'year':
				$start = $now->format( 'Y-01-01' );
				$end   = $today;
				break;
			case '30':
			default:
				$range = '30';
				$start = $now->modify( '-29 days' )->format( 'Y-m-d' );
				$end   = $today;
				break;
		}

		return array(
			'from' => $start,
			'to'   => $end,
			'key'  => $range,
		);
	}


	/**
	 * El mismo día del mes (o del año) de más atrás, sin que se desborde.
	 *
	 * `modify( '-1 month' )` sobre un 31 de marzo devuelve el 3 de marzo: PHP
	 * resta el mes y después arrastra los días que sobran. Se evita saltando
	 * desde el día 1 y recién ahí poniendo el día, capado al último que tenga ese
	 * mes.
	 *
	 * @param DateTimeImmutable $fecha  Fecha de partida.
	 * @param int               $meses  Cuántos meses hacia atrás.
	 * @return DateTimeImmutable
	 */
	private static function meses_atras( DateTimeImmutable $fecha, $meses ) {
		$dia     = (int) $fecha->format( 'j' );
		$primero = $fecha->modify( 'first day of this month' )->modify( '-' . (int) $meses . ' months' );

		return $primero->setDate(
			(int) $primero->format( 'Y' ),
			(int) $primero->format( 'n' ),
			min( $dia, (int) $primero->format( 't' ) )
		);
	}

	/**
	 * Con qué período se compara el que se está mirando.
	 *
	 * No es siempre "la misma cantidad de días pegada hacia atrás", porque eso no
	 * es lo que uno pregunta:
	 *
	 * - **Este mes** (del 1 al 17) va contra el **1 al 17 del mes pasado**. La
	 *   ventana pegada sería del 15 al 31 de agosto, que mezcla dos meses y no
	 *   responde "¿voy mejor que el mes pasado?".
	 * - **Este año**, igual pero doce meses atrás.
	 * - **Mes pasado** va contra el mes entero anterior.
	 * - **Hoy** va contra ayer.
	 * - Los demás —7 días, 30 días, un rango a medida— van contra la ventana
	 *   pegada del mismo largo, que ahí sí es lo que se pregunta.
	 *
	 * Todo con `DateTimeImmutable` y la zona del sitio, nunca con `strtotime()`:
	 * trampa 44.
	 *
	 * @param string $from Desde Y-m-d.
	 * @param string $to   Hasta Y-m-d.
	 * @param string $key  Clave del rango que se está viendo.
	 * @return array from, to y label.
	 */
	public static function previous_range( $from, $to, $key = '' ) {
		// **En UTC, no en la zona del negocio**, y no es un descuido: acá entran
		// fechas Y-m-d y salen fechas Y-m-d, sin instantes de por medio. Con la
		// zona de Chile, el domingo en que el reloj se adelanta **no tiene
		// medianoche** —el 6 de septiembre de 2026 salta de las 23:59 a la
		// 01:00—, y `diff()->days` cuenta TIEMPO TRANSCURRIDO: del 6 al 12 daba
		// 5 días y 23 horas, o sea 5, y la ventana anterior salía de seis días en
		// vez de siete. Medido. UTC no tiene cambio de hora y los días duran
		// todos lo mismo. Ver trampa 63.
		$zona  = new DateTimeZone( 'UTC' );
		$desde = new DateTimeImmutable( $from . ' 00:00:00', $zona );
		$hasta = new DateTimeImmutable( $to . ' 00:00:00', $zona );

		switch ( $key ) {
			case 'month':
				$d = self::meses_atras( $desde, 1 );
				$h = self::meses_atras( $hasta, 1 );
				break;
			case 'year':
				$d = self::meses_atras( $desde, 12 );
				$h = self::meses_atras( $hasta, 12 );
				break;
			case 'last_month':
				$d = self::meses_atras( $desde, 1 );
				$h = $d->modify( 'last day of this month' );
				break;
			default:
				// La ventana pegada, del mismo largo. `days` incluye los dos
				// extremos recién sumándole uno: del 1 al 7 son 7 días, no 6.
				$dias = (int) $desde->diff( $hasta )->days + 1;
				$h    = $desde->modify( '-1 day' );
				$d    = $h->modify( '-' . ( $dias - 1 ) . ' days' );
				break;
		}

		return array(
			'from'  => $d->format( 'Y-m-d' ),
			'to'    => $h->format( 'Y-m-d' ),
			'label' => sprintf(
				/* translators: 1: fecha inicial, 2: fecha final */
				__( 'del %1$s al %2$s', 'mipos' ),
				$d->format( 'd/m/Y' ),
				$h->format( 'd/m/Y' )
			),
		);
	}

	/**
	 * Cuánto cambió un número contra el del período anterior.
	 *
	 * Sin base no hay porcentaje: de cero a mil no es "infinito por ciento", es
	 * "antes no había nada", y así se dice.
	 *
	 * @param float $ahora Lo del período que se mira.
	 * @param float $antes Lo del período anterior.
	 * @return array pct (float|null), sube (bool), antes y dif.
	 */
	public static function delta( $ahora, $antes ) {
		$ahora = (float) $ahora;
		$antes = (float) $antes;

		return array(
			'pct'   => abs( $antes ) < 0.005 ? null : ( ( $ahora - $antes ) / abs( $antes ) ) * 100,
			'sube'  => $ahora >= $antes,
			'antes' => $antes,
			'dif'   => $ahora - $antes,
		);
	}

	/**
	 * La línea que va debajo del número en la tarjeta.
	 *
	 * Devuelve HTML armado acá y no en la vista porque son cuatro tarjetas y la
	 * regla de qué es bueno cambia en una de ellas: en **gastos**, subir es malo.
	 *
	 * @param float $ahora        Lo del período.
	 * @param float $antes        Lo del anterior.
	 * @param bool  $mas_es_mejor Si subir es una buena noticia.
	 * @return string HTML, o cadena vacía si no hay nada que comparar.
	 */
	public static function delta_html( $ahora, $antes, $mas_es_mejor = true ) {
		$d = self::delta( $ahora, $antes );

		// Los dos en cero: no hubo nada ni antes ni ahora, y una línea que diga
		// "0%" es ruido.
		if ( abs( (float) $ahora ) < 0.005 && abs( $d['antes'] ) < 0.005 ) {
			return '';
		}

		$buena = $d['sube'] === (bool) $mas_es_mejor;
		$clase = $buena ? 'is-buena' : 'is-mala';

		if ( null === $d['pct'] ) {
			$texto = __( 'antes no hubo nada', 'mipos' );
		} elseif ( $d['antes'] < 0 ) {
			// **Sobre una pérdida no se calcula porcentaje.** De −$272.912 a
			// $739.110 la fórmula daba "+370,8%", que no quiere decir nada: el
			// porcentaje compara contra una base, y una base negativa no lo es.
			// Ahí se dice la diferencia en plata, que siempre significa lo mismo.
			$texto = sprintf(
				/* translators: 1: diferencia con signo, 2: el monto del período anterior */
				__( '%1$s · antes %2$s', 'mipos' ),
				( $d['dif'] >= 0 ? '+' : '−' ) . mipos_price_text( abs( $d['dif'] ) ),
				( $d['antes'] < 0 ? '−' : '' ) . mipos_price_text( abs( $d['antes'] ) )
			);
		} else {
			$texto = sprintf(
				/* translators: 1: variación con signo, 2: el monto del período anterior */
				__( '%1$s%% · antes %2$s', 'mipos' ),
				( $d['pct'] >= 0 ? '+' : '−' ) . number_format_i18n( abs( $d['pct'] ), 1 ),
				mipos_price_text( $d['antes'] )
			);
		}

		return sprintf(
			'<span class="mipos-kpi__delta %1$s">%2$s</span>',
			esc_attr( $clase ),
			esc_html( $texto )
		);
	}

	/**
	 * Datos del período.
	 *
	 * @param string $from Fecha inicial Y-m-d.
	 * @param string $to   Fecha final Y-m-d.
	 * @return array
	 */
	public static function get_data( $from, $to ) {
		$timezone = wp_timezone();
		$start    = new DateTimeImmutable( $from . ' 00:00:00', $timezone );
		$end      = new DateTimeImmutable( $to . ' 23:59:59', $timezone );

		$orders = wc_get_orders(
			array(
				'limit'        => 5000,
				'type'         => 'shop_order',
				'status'       => self::counted_statuses(),
				'date_created' => $start->getTimestamp() . '...' . $end->getTimestamp(),
				'orderby'      => 'date',
				'order'        => 'ASC',
			)
		);

		$grano = self::series_grain( $from, $to );

		$data = array(
			'orders_count'   => 0,
			'units'          => 0,
			'sales'          => 0.0,
			'tax'            => 0.0,
			'cost'           => 0.0,
			'profit'         => 0.0,
			'credit_sales'   => 0.0,
			// Lo vendido que se cobró en el momento, **en bruto**: es plata que
			// entró al cajón o a la cuenta del banco, y la plata se cuenta como
			// llegó. Las demás cifras de esta pantalla van en neto; hoy da igual
			// porque la tienda tiene los impuestos apagados, pero si algún día se
			// encienden, esta tiene que seguir diciendo lo que se recibió.
			'paid_sales'     => 0.0,
			'grain'          => $grano,
			'series'         => self::empty_series( $from, $to, $grano ),
			'methods'        => array(),
			'products'       => array(),
			// Cuándo se vende. Se llenan en el mismo bucle de abajo: no cuestan
			// ni una consulta más.
			'by_hour'        => array(),
			'by_weekday'     => array(),
			'categories'     => array(),
			'channels'       => array(
				'pos' => 0.0,
				'web' => 0.0,
			),
		);

		foreach ( $orders as $order ) {
			$created = $order->get_date_created();

			if ( ! $created ) {
				continue;
			}

			// La fecha del pedido viene en la zona del sitio, que es la que manda:
			// en UTC la tienda parecería vender de madrugada.
			$bucket  = self::series_key( $created, $grano );
			$day     = $bucket['key'];
			$tax     = (float) $order->get_total_tax();
			$net     = (float) $order->get_total() - $tax;
			$cost    = 0.0;
			$units   = 0;
			$channel = 'mipos' === $order->get_created_via() ? 'pos' : 'web';

			foreach ( $order->get_items() as $item ) {
				$quantity = (float) $item->get_quantity();
				$units   += $quantity;
				$unit     = $item->get_meta( '_mipos_unit_cost', true );

				if ( '' === $unit || null === $unit ) {
					// Pedidos anteriores al plugin o de la tienda online: se usa el costo actual.
					$product = $item->get_product();
					$unit    = $product ? mipos_get_product_cost( $product ) : 0;
				}

				$line_cost = (float) $unit * $quantity;
				$cost     += $line_cost;

				$product_id = $item->get_product_id();
				$key        = $product_id ? $product_id : md5( $item->get_name() );

				if ( ! isset( $data['products'][ $key ] ) ) {
					$data['products'][ $key ] = array(
						'name'   => $item->get_name(),
						'units'  => 0,
						'sales'  => 0.0,
						'cost'   => 0.0,
						'profit' => 0.0,
						'id'     => $product_id,
					);
				}

				$line_net = (float) $item->get_total();

				$data['products'][ $key ]['units']  += $quantity;
				$data['products'][ $key ]['sales']  += $line_net;
				$data['products'][ $key ]['cost']   += $line_cost;
				$data['products'][ $key ]['profit'] += $line_net - $line_cost;
			}

			$data['orders_count'] ++;
			$data['units']  += $units;
			$data['sales']  += $net;
			$data['tax']    += $tax;
			$data['cost']   += $cost;
			$data['profit'] += $net - $cost;
			$data['channels'][ $channel ] += $net;

			// Una venta mixta es las dos cosas a la vez, cada una por su parte:
			// lo que quedó a la cuenta es venta fiada y lo demás es plata que
			// entró. Contarla entera de un lado descuadraría "Plata que entró",
			// que es justo la tarjeta que existe para no contar dos veces.
			$partes = MIPOS_Order::payments( $order );
			$fiado  = MIPOS_Order::credit_part( $partes );
			$bruto  = (float) $order->get_total();
			$pagado = mipos_round( $bruto - $fiado );

			if ( $fiado > 0 ) {
				$data['credit_sales'] += $bruto > 0 ? $net * ( $fiado / $bruto ) : 0.0;
			}

			if ( $pagado > 0 ) {
				$data['paid_sales'] += $pagado;
			}

			// El neto se reparte entre las formas de pago que usó. **El último
			// trozo se lleva lo que sobra** en vez de calcularse aparte: repartir
			// y redondear cada trozo no suma el total (trampa 59).
			$repartido = 0.0;
			$ultima    = count( $partes ) - 1;

			foreach ( $partes as $i => $parte ) {
				$trozo = $i === $ultima
					? mipos_round( $net - $repartido )
					: mipos_round( $bruto > 0 ? $net * ( $parte['amount'] / $bruto ) : 0.0 );

				$repartido += $trozo;
				$method     = $parte['label'] ? $parte['label'] : __( 'Sin especificar', 'mipos' );

				if ( ! isset( $data['methods'][ $method ] ) ) {
					$data['methods'][ $method ] = 0.0;
				}

				$data['methods'][ $method ] += $trozo;
			}

			if ( isset( $data['series'][ $day ] ) ) {
				$data['series'][ $day ]['sales']  += $net;
				$data['series'][ $day ]['cost']   += $cost;
				$data['series'][ $day ]['profit'] += $net - $cost;
				$data['series'][ $day ]['orders'] ++;
			}

			// La hora y el día de la semana salen de la fecha del pedido, ya
			// cargada. `date_i18n` respeta la zona horaria del sitio; usar la
			// hora UTC correría todo tres horas y diría que la tienda vende de
			// madrugada.
			$hora = (int) $created->date_i18n( 'G' );
			$dow  = (int) $created->date_i18n( 'N' );

			if ( ! isset( $data['by_hour'][ $hora ] ) ) {
				$data['by_hour'][ $hora ] = array(
					'sales'  => 0.0,
					'orders' => 0,
				);
			}

			if ( ! isset( $data['by_weekday'][ $dow ] ) ) {
				$data['by_weekday'][ $dow ] = array(
					'sales'  => 0.0,
					'orders' => 0,
				);
			}

			$data['by_hour'][ $hora ]['sales'] += $net;
			$data['by_hour'][ $hora ]['orders'] ++;
			$data['by_weekday'][ $dow ]['sales'] += $net;
			$data['by_weekday'][ $dow ]['orders'] ++;
		}

		// ---- Las devoluciones, el día en que ocurrieron ----
		//
		// No se tocan las ventas viejas: la venta de marzo siguió siendo la venta
		// de marzo. Lo que se devolvió en abril resta en abril, que es cuando salió
		// la plata y volvió la mercadería. Por eso se buscan por la fecha de la
		// DEVOLUCIÓN y no por la del pedido.
		//
		// Lo que NO se toca a propósito: `orders_count`, las formas de pago y los
		// gráficos de a qué hora y qué día se vende. Una devolución no es media
		// venta ni deshace la hora en que se vendió; contarla ahí sería inventar.
		// La pantalla lo dice con todas sus letras.
		$returns = MIPOS_Returns::in_range( $from, $to );
		$devueltos = MIPOS_Returns::product_lines( $returns['ids'] );

		$data['returns']       = $returns['total'];
		$data['returns_count'] = $returns['count'];
		$data['returns_units'] = $returns['unidades'];
		// Lo vendido ANTES de restar, que es de donde sale el ticket promedio: el
		// ticket es cuánto compra el que compra, y una devolución no es media
		// venta. Repartir las devoluciones entre las ventas del día lo haría decir
		// que la gente compra menos de lo que compró.
		$data['sales_gross']   = $data['sales'];

		$data['units']  -= $returns['unidades'];
		$data['sales']  -= $returns['neto'];
		$data['tax']    -= $returns['tax'];
		$data['cost']   -= $returns['costo'];
		$data['profit'] -= $returns['neto'] - $returns['costo'];

		// Las devoluciones vienen agrupadas por día, así que caben en cualquier
		// grano salvo el de horas: **una devolución no tiene hora de venta**. Es
		// la misma regla que ya gobierna "A qué hora se vende" tres párrafos más
		// arriba —contarla ahí sería inventar— y la pantalla lo dice cuando el
		// gráfico va por horas.
		if ( 'hour' !== $grano ) {
			$zona = wp_timezone();

			foreach ( $returns['por_dia'] as $dia => $resta ) {
				$bucket = self::series_key( new DateTimeImmutable( $dia, $zona ), $grano );
				$clave  = $bucket['key'];

				if ( ! isset( $data['series'][ $clave ] ) ) {
					continue;
				}

				$data['series'][ $clave ]['sales']  -= $resta['neto'];
				$data['series'][ $clave ]['cost']   -= $resta['costo'];
				$data['series'][ $clave ]['profit'] -= $resta['neto'] - $resta['costo'];
			}
		}

		if ( 'hour' === $grano ) {
			$data['series'] = self::trim_series( $data['series'] );
		}

		// Las líneas devueltas ya vienen en negativo: acá solo se suman. Un
		// producto devuelto de una venta de OTRO período aparece con números
		// negativos, y está bien que aparezca: en este período eso es lo que pasó.
		foreach ( $devueltos as $product_id => $linea ) {
			$key = $product_id ? $product_id : md5( $linea['nombre'] );

			if ( ! isset( $data['products'][ $key ] ) ) {
				$data['products'][ $key ] = array(
					'name'   => $linea['nombre'],
					'units'  => 0,
					'sales'  => 0.0,
					'cost'   => 0.0,
					'profit' => 0.0,
					'id'     => $product_id,
				);
			}

			$data['products'][ $key ]['units']  += $linea['unidades'];
			$data['products'][ $key ]['sales']  += $linea['monto'];
			$data['products'][ $key ]['cost']   += $linea['costo'];
			$data['products'][ $key ]['profit'] += $linea['monto'] - $linea['costo'];
		}

		$data['categories'] = self::by_category( $data['products'] );

		$data['avg_ticket'] = $data['orders_count'] ? $data['sales_gross'] / $data['orders_count'] : 0;
		$data['margin']     = $data['sales'] > 0 ? ( $data['profit'] / $data['sales'] ) * 100 : 0;

		uasort(
			$data['products'],
			function ( $a, $b ) {
				if ( $a['profit'] === $b['profit'] ) {
					return 0;
				}
				return $a['profit'] < $b['profit'] ? 1 : -1;
			}
		);

		arsort( $data['methods'] );

		$ledger              = self::ledger_totals( $from, $to );
		$data['credit_new']  = $ledger['charged'];
		$data['credit_paid']     = $ledger['paid'];
		$data['credit_returned'] = $ledger['returned'];
		// Los abonos solos. `credit_paid` es "deuda rebajada" y ahí dentro van
		// también los ajustes y las devoluciones a la cuenta: dos formas de bajar
		// la deuda en las que nadie pasó plata.
		$data['credit_payments'] = $ledger['payments'];

		// **La plata que entró de verdad en el período.** No es "Ventas" con otro
		// nombre y tampoco es una segunda forma de contar lo mismo:
		//
		// - Una **venta fiada** entra en "Ventas" el día que se vende, y acá no
		//   entra nunca; entra el día que la pagan, como abono. Así cada peso se
		//   cuenta una sola vez y en el día que de verdad pasó por el mostrador.
		// - Los **abonos** son la otra mitad, y son `payments` y no `credit_paid`:
		//   ahí dentro hay ajustes a mano y devoluciones a la cuenta, que bajan la
		//   deuda sin que nadie pase plata.
		// - Una **devolución pagada en plata** sale del cajón, así que resta. La
		//   que se abona a la cuenta del cliente no mueve plata y no resta.
		//
		// Lo que NO entra, a propósito: los retiros y los ingresos de efectivo del
		// dueño (es su plata, no ingreso del negocio) y los préstamos (sale plata,
		// pero es deuda que vuelve, no un gasto ni un ingreso negativo). Eso lo
		// cuadra el corte de caja, que es de dónde está la plata, no de cuánta
		// entró.
		$data['income'] = mipos_round(
			$data['paid_sales']
			+ $ledger['payments']
			- ( $returns['cash'] + $returns['otros'] )
		);
		$data['debt_total']  = MIPOS_Ledger::total_debt();

		// El ranking se queda en diez; **el conteo y el total, no**. Sacarlos de la
		// lista capada hacía que con once clientes la pantalla dijera "10 clientes
		// abonaron $X" con $X siendo los diez primeros — y ese total se resta en
		// otros dos sitios para calcular los ajustes a mano, así que los abonos
		// del cliente once acababan rotulados como ajustes.
		$data['payers'] = self::payers( $from, $to );
		$resumen        = self::ledger_summary( $from, $to, array( 'payment' ) );

		$data['payers_count'] = $resumen['clientes'];
		$data['payers_total'] = $resumen['total'];

		$data['credited'] = self::credited( $from, $to );
		$resumen_fiado    = self::ledger_summary( $from, $to, array( 'charge', 'loan' ) );

		$data['credited_count'] = $resumen_fiado['clientes'];
		$data['credited_total'] = $resumen_fiado['total'];

		return $data;
	}

	/**
	 * Cada cuánto agrupa el gráfico principal, según el largo del rango.
	 *
	 * Un día se mira por horas y cuatro años por meses: el mismo dibujo con una
	 * barra por día sería una sola barra en el primer caso y mil quinientas en el
	 * segundo. Antes era siempre por día **con un tope mudo de 400**, así que un
	 * rango largo enseñaba el principio y callaba el resto.
	 *
	 * La cuenta va en **UTC**: la zona del sitio solo sirve para convertir un día
	 * en instantes, y un día con cambio de hora mide 23 o 25 horas, con lo que
	 * `diff()->days` se queda corto (trampa 63).
	 *
	 * @param string $from Desde Y-m-d.
	 * @param string $to   Hasta Y-m-d.
	 * @return string hour, day, week o month.
	 */
	public static function series_grain( $from, $to ) {
		$utc   = new DateTimeZone( 'UTC' );
		$desde = new DateTimeImmutable( $from, $utc );
		$hasta = new DateTimeImmutable( $to, $utc );
		$dias  = (int) $desde->diff( $hasta )->days + 1;

		if ( $dias <= 1 ) {
			return 'hour';
		}

		if ( $dias <= 92 ) {
			return 'day';
		}

		if ( $dias <= 400 ) {
			return 'week';
		}

		return 'month';
	}

	/**
	 * En qué bucket cae una fecha, y cómo se rotula.
	 *
	 * **Éste es el único sitio que decide la clave.** Los tres que la usan —armar
	 * la serie vacía, meter las ventas y restar las devoluciones— pasan por acá,
	 * porque una clave calculada de tres maneras se separa en cuanto una cambie.
	 *
	 * Devuelve también los dos rótulos, porque el gráfico ya no puede sacarlos de
	 * la clave: uno corto para el eje y uno largo para el globito.
	 *
	 * @param DateTimeInterface $fecha Fecha en la zona del sitio.
	 * @param string            $grano hour, day, week o month.
	 * @return array key, label y title.
	 */
	public static function series_key( $fecha, $grano ) {
		if ( 'hour' === $grano ) {
			return array(
				'key'   => $fecha->format( 'Y-m-d H' ),
				'label' => $fecha->format( 'H' ) . ':00',
				'title' => $fecha->format( 'd/m H' ) . ':00',
			);
		}

		if ( 'month' === $grano ) {
			return array(
				'key'   => $fecha->format( 'Y-m' ),
				'label' => $fecha->format( 'm/Y' ),
				// `wp_date()` y no `format()`: el nombre del mes sale en el idioma del
				// sitio. El `ucfirst` es el mismo criterio que usa Productos
				// vendidos, porque en español los meses van en minúscula.
				'title' => ucfirst( wp_date( 'F Y', $fecha->getTimestamp() ) ),
			);
		}

		if ( 'week' === $grano ) {
			// El lunes de esa semana. `N` es 1 el lunes, así que restar N-1 días
			// lleva siempre al lunes sin depender del idioma ni del `start_of_week`
			// de WordPress, que es para el calendario y no para esto.
			$lunes = $fecha->modify( '-' . ( (int) $fecha->format( 'N' ) - 1 ) . ' days' );

			return array(
				'key'   => $lunes->format( 'Y-m-d' ),
				'label' => $lunes->format( 'd/m' ),
				'title' => sprintf(
					/* translators: día en que empieza la semana */
					__( 'semana del %s', 'mipos' ),
					$lunes->format( 'd/m/Y' )
				),
			);
		}

		return array(
			'key'   => $fecha->format( 'Y-m-d' ),
			'label' => $fecha->format( 'd/m' ),
			'title' => $fecha->format( 'd/m/Y' ),
		);
	}

	/**
	 * Serie vacía, para que los tramos sin ventas aparezcan igual.
	 *
	 * @param string $from Inicio.
	 * @param string $to   Fin.
	 * @return array
	 */
	private static function empty_series( $from, $to, $grano ) {
		$series   = array();
		$timezone = wp_timezone();
		$start    = new DateTimeImmutable( $from, $timezone );
		$end      = new DateTimeImmutable( $to . ' 23:59:59', $timezone );

		// Se recorre con el paso más fino de cada grano y se deja que
		// `series_key()` agrupe: un bucle de meses tendría que saber cuántos días
		// tiene cada uno, y uno de semanas, dónde cae el lunes. Ya lo sabe ella.
		$paso = 'hour' === $grano ? 'PT1H' : 'P1D';

		// **Sin tope.** El tope viejo de 400 días cortaba el gráfico en silencio;
		// lo que evita que un rango largo dibuje mil barras es el grano, no un
		// corte: cuatro años son 48 meses.
		$period = new DatePeriod( $start, new DateInterval( $paso ), $end );

		foreach ( $period as $momento ) {
			$bucket = self::series_key( $momento, $grano );

			if ( isset( $series[ $bucket['key'] ] ) ) {
				continue;
			}

			$series[ $bucket['key'] ] = array(
				'label'  => $bucket['label'],
				// El rótulo largo viaja con el tramo hasta el globito del gráfico:
				// la clave ya no es una fecha y el motor no puede deducirlo.
				'title'  => $bucket['title'],
				'sales'  => 0.0,
				'cost'   => 0.0,
				'profit' => 0.0,
				'orders' => 0,
			);
		}

		return $series;
	}

	/**
	 * Quita las horas de los extremos en las que no se vendió nada.
	 *
	 * Un día entero son 24 barras y la tienda no abre 24 horas: las de la
	 * madrugada solo alejan las que importan. Se recortan **después** de llenar
	 * la serie, que es cuando se sabe cuáles tienen algo, y solo por los bordes:
	 * un hueco en medio de la jornada es información.
	 *
	 * @param array $series Serie ya llena.
	 * @return array
	 */
	private static function trim_series( $series ) {
		$con_algo = array();

		foreach ( $series as $clave => $tramo ) {
			if ( $tramo['orders'] > 0 || abs( $tramo['sales'] ) > 0.001 ) {
				$con_algo[] = $clave;
			}
		}

		if ( ! $con_algo ) {
			return $series;
		}

		$claves  = array_keys( $series );
		$primera = array_search( $con_algo[0], $claves, true );
		$ultima  = array_search( end( $con_algo ), $claves, true );

		return array_slice( $series, $primera, $ultima - $primera + 1, true );
	}

	/**
	 * Fiados otorgados y abonos recibidos en el período.
	 *
	 * @param string $from Inicio.
	 * @param string $to   Fin.
	 * @return array
	 */
	private static function ledger_totals( $from, $to ) {
		global $wpdb;

		$table = MIPOS_Install::ledger_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COALESCE( SUM( CASE WHEN amount > 0 THEN amount ELSE 0 END ), 0 ) AS charged,
					COALESCE( SUM( CASE WHEN amount < 0 THEN -amount ELSE 0 END ), 0 ) AS paid,
					-- Las devoluciones abonadas a la cuenta bajan la deuda igual, pero no
					-- son ni un abono ni un ajuste a mano: son su propia cosa y se dicen
					-- con su nombre.
					COALESCE( SUM( CASE WHEN type = 'return' THEN -amount ELSE 0 END ), 0 ) AS returned,
					-- **Solo los abonos**, que es la única de las tres formas de bajar
					-- la deuda en la que alguien pasó plata por el mostrador. `paid` de
					-- arriba suma también los ajustes a mano y las devoluciones a la
					-- cuenta: usarlo como ingreso diría que entró plata que no entró.
					COALESCE( SUM( CASE WHEN type = 'payment' THEN -amount ELSE 0 END ), 0 ) AS payments
				FROM {$table}
				WHERE created_at BETWEEN %s AND %s",
				$from . ' 00:00:00',
				$to . ' 23:59:59'
			)
		);

		return array(
			'charged'  => $row ? (float) $row->charged : 0.0,
			'paid'     => $row ? (float) $row->paid : 0.0,
			'returned' => $row ? (float) $row->returned : 0.0,
			'payments' => $row ? (float) $row->payments : 0.0,
		);
	}

	/**
	 * Reparte lo vendido por categoría de producto.
	 *
	 * **Una consulta para todos los productos**, no una por producto: pedir los
	 * términos con `wp_get_post_terms()` dentro del bucle costaría tantas
	 * consultas como productos distintos se hayan vendido (trampa 7, la misma
	 * historia del informe de inventario).
	 *
	 * Un producto puede estar en varias categorías. Se le asigna **una sola** —
	 * la primera por id— para que la suma de las categorías dé exactamente lo
	 * vendido: contarlo en todas inflaría el total y el panel dejaría de cuadrar
	 * con los KPI de arriba. Lo que no tiene categoría va a "Sin categoría".
	 *
	 * **Y la categoría por omisión de WooCommerce no cuenta como categoría.**
	 * WooCommerce nunca deja un producto suelto: al que no tiene le pone
	 * "Uncategorized", que es un término real. Sin descartarla, el panel enseñaba
	 * esa palabra en inglés como si fuera un rubro y la rama de "Sin categoría"
	 * no se usaba jamás. Si el producto además está en una de verdad, gana esa.
	 *
	 * @param array $products Productos del período, como los arma `get_data()`.
	 * @return array Categoría => sales, cost, profit, units.
	 */
	private static function by_category( $products ) {
		global $wpdb;

		if ( ! $products ) {
			return array();
		}

		$ids = array();

		foreach ( $products as $key => $product ) {
			if ( ! empty( $product['id'] ) ) {
				$ids[] = (int) $product['id'];
			}
		}

		$por_producto = array();

		if ( $ids ) {
			$ids    = array_values( array_unique( $ids ) );
			$marcas = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT tr.object_id, t.term_id, t.name
					FROM {$wpdb->term_relationships} tr
					INNER JOIN {$wpdb->term_taxonomy} tt
						ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'product_cat'
					INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
					WHERE tr.object_id IN ( {$marcas} )
					ORDER BY tr.object_id ASC, t.term_id ASC",
					$ids
				)
			);

			$omision = (int) get_option( 'default_product_cat' );

			foreach ( $rows as $row ) {
				$id = (int) $row->object_id;

				// La de por omisión no cuenta: el producto cae a "Sin categoría" si
				// no tiene ninguna otra, que es lo que de verdad pasa con él.
				if ( $omision && (int) $row->term_id === $omision ) {
					continue;
				}

				// La primera gana: ver el comentario de arriba.
				if ( ! isset( $por_producto[ $id ] ) ) {
					$por_producto[ $id ] = $row->name;
				}
			}
		}

		$sin  = __( 'Sin categoría', 'mipos' );
		$out  = array();

		foreach ( $products as $product ) {
			$id     = ! empty( $product['id'] ) ? (int) $product['id'] : 0;
			$nombre = ( $id && isset( $por_producto[ $id ] ) ) ? $por_producto[ $id ] : $sin;

			if ( ! isset( $out[ $nombre ] ) ) {
				$out[ $nombre ] = array(
					'sales'  => 0.0,
					'cost'   => 0.0,
					'profit' => 0.0,
					'units'  => 0,
				);
			}

			$out[ $nombre ]['sales']  += (float) $product['sales'];
			$out[ $nombre ]['cost']   += (float) $product['cost'];
			$out[ $nombre ]['profit'] += (float) $product['profit'];
			$out[ $nombre ]['units']  += (float) $product['units'];
		}

		uasort(
			$out,
			function ( $a, $b ) {
				return $b['profit'] <=> $a['profit'];
			}
		);

		return $out;
	}

	/**
	 * Clientes que abonaron en el período, del que más puso al que menos.
	 *
	 * Filtra por `type = 'payment'` y no por el signo del monto, a diferencia de
	 * `ledger_totals()`, que suma todo lo negativo. La diferencia es real y es a
	 * propósito: un **ajuste** que rebaja la deuda también es un monto negativo,
	 * pero no es un abono — nadie pasó plata. Por eso el total de esta lista
	 * puede ser menor que el "abonado en el período" de la tarjeta, y la vista
	 * muestra los dos para que la diferencia se vea en vez de esconderse.
	 *
	 * @param string $from  Inicio.
	 * @param string $to    Fin.
	 * @param int    $limit Cantidad.
	 * @return array Filas con id, name y paid.
	 */
	/**
	 * Cuántos clientes y cuánta plata, **sin tope**.
	 *
	 * Compañero de `payers()` y `credited()`, que traen solo los diez primeros
	 * para el ranking. Los montos del libro son negativos cuando bajan la deuda y
	 * positivos cuando la suben, así que el signo se endereza según el tipo y el
	 * total siempre sale positivo.
	 *
	 * @param string $from  Desde Y-m-d.
	 * @param string $to    Hasta Y-m-d.
	 * @param array  $tipos Tipos del libro a sumar.
	 * @return array clientes y total.
	 */
	public static function ledger_summary( $from, $to, $tipos ) {
		global $wpdb;

		$ledger = MIPOS_Install::ledger_table();
		$tipos  = array_values( array_filter( array_map( 'sanitize_key', (array) $tipos ) ) );

		if ( ! $tipos ) {
			return array(
				'clientes' => 0,
				'total'    => 0.0,
			);
		}

		$signo  = in_array( 'payment', $tipos, true ) ? '-' : '';
		$marcas = implode( ',', array_fill( 0, count( $tipos ), '%s' ) );
		$args   = array_merge( $tipos, array( $from . ' 00:00:00', $to . ' 23:59:59' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$fila = $wpdb->get_row(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT COUNT( DISTINCT l.customer_id ) AS clientes,
					COALESCE( SUM( {$signo}l.amount ), 0 ) AS total
				FROM {$ledger} l
				WHERE l.type IN ( {$marcas} ) AND l.created_at BETWEEN %s AND %s",
				$args
			)
		);

		return array(
			'clientes' => $fila ? (int) $fila->clientes : 0,
			'total'    => $fila ? (float) $fila->total : 0.0,
		);
	}

	public static function payers( $from, $to, $limit = 10 ) {
		global $wpdb;

		$ledger    = MIPOS_Install::ledger_table();
		$customers = MIPOS_Install::customers_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.id, c.name, SUM( -l.amount ) AS paid
				FROM {$ledger} l
				INNER JOIN {$customers} c ON c.id = l.customer_id
				WHERE l.type = 'payment' AND l.created_at BETWEEN %s AND %s
				GROUP BY c.id, c.name
				HAVING paid > 0
				ORDER BY paid DESC
				LIMIT %d",
				$from . ' 00:00:00',
				$to . ' 23:59:59',
				(int) $limit
			)
		);
	}

	/**
	 * A quién se le fió en el período, del que más se llevó al que menos.
	 *
	 * Cuenta los fiados y los **préstamos**: los dos son deuda que salió en el
	 * período, con mercadería o con plata.
	 *
	 * Es el espejo de `payers()`: filtra por tipo y no por el signo
	 * del monto, porque un **ajuste** que sube la deuda también es positivo y no
	 * es un fiado — nadie se llevó mercadería. Por eso el total de esta lista
	 * puede ser menor que el "fiado nuevo" de la tarjeta, y la vista enseña la
	 * diferencia en vez de esconderla.
	 *
	 * Reemplazó a la lista de "clientes que más deben", que era una foto del
	 * saldo de HOY y no tenía nada que ver con el período elegido arriba: en una
	 * pantalla donde todo lo demás se mueve con las fechas, era el único dato
	 * que no. Para ver quién debe está Clientes y fiados, con su filtro y su
	 * hoja para imprimir.
	 *
	 * @param string $from  Inicio.
	 * @param string $to    Fin.
	 * @param int    $limit Cantidad.
	 * @return array Filas con id, name y charged.
	 */
	public static function credited( $from, $to, $limit = 10 ) {
		global $wpdb;

		$ledger    = MIPOS_Install::ledger_table();
		$customers = MIPOS_Install::customers_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.id, c.name, SUM( l.amount ) AS charged
				FROM {$ledger} l
				INNER JOIN {$customers} c ON c.id = l.customer_id
				WHERE l.type IN ( 'charge', 'loan' ) AND l.created_at BETWEEN %s AND %s
				GROUP BY c.id, c.name
				HAVING charged > 0
				ORDER BY charged DESC
				LIMIT %d",
				$from . ' 00:00:00',
				$to . ' 23:59:59',
				(int) $limit
			)
		);
	}
}
