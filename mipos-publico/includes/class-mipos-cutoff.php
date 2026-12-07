<?php
/**
 * Corte de caja: el resumen que se imprime al cerrar el día.
 *
 * Responde a la pregunta práctica del cierre: cuánta plata debería haber en el
 * cajón, cuánto se vendió y por qué medio, y qué salió de la caja.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Arma e imprime el corte.
 */
class MIPOS_Cutoff {

	const OPENING_OPTION = 'mipos_cash_opening';
	const COUNT_OPTION   = 'mipos_cash_counts';

	/**
	 * Marca de que la reparación de la trampa 44 ya se hizo.
	 *
	 * Autocargada a propósito: se pregunta en cada petición y así no cuesta una
	 * consulta, que es lo que costaría guardarla con autoload en no.
	 */
	const FIXED_OPTION = 'mipos_cash_opening_fixed';

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_post_mipos_cutoff', array( $this, 'output' ) );
		add_action( 'admin_post_mipos_cash_open', array( $this, 'save_opening' ) );
		add_action( 'admin_post_mipos_cash_count', array( $this, 'save_count' ) );
	}

	/**
	 * A dónde volver después de guardar: al mismo día que se estaba mirando.
	 *
	 * Los dos formularios del panel cuelgan de un día concreto, que puede no ser
	 * hoy. Sin esto, guardar devolvía al período por defecto —los últimos 30
	 * días, o sea el cajón de HOY— y el número recién anotado no se veía por
	 * ninguna parte: parecía que no había guardado nada.
	 *
	 * @param string $date  El día que se estaba mirando.
	 * @param array  $extra Lo propio de cada aviso.
	 * @return array
	 */
	private static function back_args( $date, $extra = array() ) {
		$args = array_merge( array( 'page' => 'mipos-reportes' ), $extra );

		if ( wp_date( 'Y-m-d' ) !== $date ) {
			$args['range'] = 'custom';
			$args['from']  = $date;
			$args['to']    = $date;
		}

		if ( ! empty( $_POST['mipos_modal'] ) ) {
			$args['mipos_modal'] = 1;
		}

		return $args;
	}

	/**
	 * Los billetes y las monedas que circulan, de mayor a menor.
	 *
	 * Se cuenta con esto en la mano, así que el orden es el del fajo: primero
	 * los billetes, después las monedas.
	 *
	 * @return array
	 */
	public static function denominations() {
		return apply_filters(
			'mipos_cash_denominations',
			array( 20000, 10000, 5000, 2000, 1000, 500, 100, 50, 10 )
		);
	}

	/**
	 * El arqueo guardado de un día, o null si ese día no se contó.
	 *
	 * @param string $date Fecha Y-m-d.
	 * @return array|null contado, esperado, detalle, nota, hora.
	 */
	public static function count_for( $date ) {
		$saved = (array) MIPOS_Demo::opcion_get( self::COUNT_OPTION, array() );

		return isset( $saved[ $date ] ) ? $saved[ $date ] : null;
	}

	/**
	 * Guarda el conteo del cajón de un día.
	 *
	 * Lo contado pasa a ser el efectivo inicial del día siguiente: es la misma
	 * plata, no hay por qué escribirla dos veces. Queda editable con el campo
	 * de siempre, porque a veces se saca efectivo después de contar.
	 */
	public function save_count() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_cash_count' );

		$date = isset( $_POST['fecha'] ) ? sanitize_text_field( wp_unslash( $_POST['fecha'] ) ) : '';

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$date = wp_date( 'Y-m-d' );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$cantidades = isset( $_POST['cantidad'] ) && is_array( $_POST['cantidad'] ) ? wp_unslash( $_POST['cantidad'] ) : array();
		$detalle    = array();
		$contado    = 0.0;

		// Lista blanca: solo las denominaciones que conocemos, y en enteros.
		foreach ( self::denominations() as $valor ) {
			$cuantos = isset( $cantidades[ $valor ] ) ? absint( $cantidades[ $valor ] ) : 0;

			if ( $cuantos > 0 ) {
				$detalle[ $valor ] = $cuantos;
				$contado          += $cuantos * $valor;
			}
		}

		$datos    = self::data( $date, $date );
		$esperado = (float) $datos['expected_cash'];

		$saved = (array) MIPOS_Demo::opcion_get( self::COUNT_OPTION, array() );

		$saved[ $date ] = array(
			'contado'  => mipos_round( $contado ),
			'esperado' => mipos_round( $esperado ),
			'detalle'  => $detalle,
			'nota'     => isset( $_POST['nota'] ) ? sanitize_text_field( wp_unslash( $_POST['nota'] ) ) : '',
			'hora'     => current_time( 'mysql' ),
		);

		// Igual que el efectivo inicial: esto es ayuda para el cierre diario, no
		// un archivo histórico.
		if ( count( $saved ) > 400 ) {
			krsort( $saved );
			$saved = array_slice( $saved, 0, 400, true );
		}

		MIPOS_Demo::opcion_set( self::COUNT_OPTION, $saved, false );

		if ( ! empty( $_POST['fondo'] ) ) {
			// OJO con sumar el día con `strtotime()`: lee la fecha como medianoche
			// en UTC y `wp_date()` la vuelve a dibujar en la zona del negocio, que
			// va detrás. El día sumado se lo comía el rebote y el inicial terminaba
			// escrito en el MISMO día que se contó — trampa 44. Con la zona puesta
			// desde el principio, `+1 day` es un día de calendario, así que el
			// cambio de hora de septiembre y de abril tampoco lo mueve.
			$manana    = ( new DateTimeImmutable( $date, wp_timezone() ) )->modify( '+1 day' )->format( 'Y-m-d' );
			$aperturas = (array) MIPOS_Demo::opcion_get( self::OPENING_OPTION, array() );

			$aperturas[ $manana ] = mipos_round( $contado );

			MIPOS_Demo::opcion_set( self::OPENING_OPTION, $aperturas, false );
		}

		$args = self::back_args(
			$date,
			array(
				'mipos_msg' => 'cash_count',
				'mipos_dif' => mipos_round( $contado - $esperado ),
			)
		);

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * El último cierre guardado ANTES de una fecha.
	 *
	 * La plata del cajón es la misma de anoche, así que el arqueo de hoy puede
	 * partir de los billetes que se contaron la última vez en lugar de escribir
	 * otra vez lo mismo. Sirve además cuando el traspaso automático cayó en un
	 * día en que el local no abrió.
	 *
	 * @param string $date Fecha Y-m-d.
	 * @return array|null El conteo con su día en `fecha`, o null si no hay.
	 */
	public static function last_count( $date ) {
		$saved = (array) MIPOS_Demo::opcion_get( self::COUNT_OPTION, array() );

		if ( ! $saved ) {
			return null;
		}

		// Las claves son Y-m-d: ordenarlas como texto las ordena como fechas.
		krsort( $saved, SORT_STRING );

		foreach ( $saved as $cuando => $conteo ) {
			if ( $cuando < $date ) {
				$conteo['fecha'] = $cuando;

				return $conteo;
			}
		}

		return null;
	}

	/**
	 * Endereza, una sola vez, los iniciales que escribió torcidos la trampa 44.
	 *
	 * Hasta 1.73.1 el traspaso guardaba lo contado en el efectivo inicial del
	 * MISMO día en vez del siguiente. Eso deja dos daños: el día siguiente no
	 * hereda nada, y el día contado arranca con la plata del cierre, así que su
	 * "debería haber" sale inflado justo en lo que se contó.
	 *
	 * Se mueve SOLO lo que lleva la huella exacta del error —un inicial igual,
	 * al peso, a lo contado ese mismo día— y solo si el día siguiente no tiene
	 * ya un inicial propio que pisar. Va del día más nuevo al más viejo para que
	 * dos cierres seguidos se destraben: al mover el de arriba queda libre el
	 * hueco que necesita el de abajo.
	 *
	 * @return int Cuántos movió.
	 */
	public static function repair_openings() {
		if ( MIPOS_Demo::opcion_get( self::FIXED_OPTION ) ) {
			return 0;
		}

		// Solo desde el panel. Esto reescribe cifras de plata y no tiene por qué
		// dispararlo la primera visita anónima que caiga en la portada: ahí nadie
		// lo ve y nadie puede reaccionar. El dueño entra al panel el mismo día que
		// actualiza, así que no se retrasa nada.
		if ( ! is_admin() ) {
			return 0;
		}

		$conteos  = (array) MIPOS_Demo::opcion_get( self::COUNT_OPTION, array() );
		$abrio    = (array) MIPOS_Demo::opcion_get( self::OPENING_OPTION, array() );
		// La huella se busca SIEMPRE contra la foto original: si se mirara el
		// arreglo a medio hacer, un día movido serviría de excusa para mover otro.
		$original = $abrio;
		$movidos  = 0;

		krsort( $conteos, SORT_STRING );

		foreach ( $conteos as $dia => $conteo ) {
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $dia ) || ! isset( $original[ $dia ], $conteo['contado'] ) ) {
				continue;
			}

			if ( abs( (float) $original[ $dia ] - (float) $conteo['contado'] ) > 0.5 ) {
				continue;
			}

			$manana = ( new DateTimeImmutable( (string) $dia, wp_timezone() ) )->modify( '+1 day' )->format( 'Y-m-d' );

			if ( isset( $abrio[ $manana ] ) ) {
				continue;
			}

			$abrio[ $manana ] = $original[ $dia ];
			unset( $abrio[ $dia ] );
			$movidos ++;
		}

		if ( $movidos ) {
			// Copia de lo anterior antes de tocarlo. Es plata, se reescribe sola una
			// única vez, y la huella podría acertar en un día escrito a mano: sin
			// esta copia no habría forma de volver atrás.
			MIPOS_Demo::opcion_set( self::OPENING_OPTION . '_previo', $original, false );
			MIPOS_Demo::opcion_set( self::OPENING_OPTION, $abrio, false );
		}

		MIPOS_Demo::opcion_set( self::FIXED_OPTION, 1 );

		return $movidos;
	}

	/**
	 * Efectivo con el que abrió la caja ese día.
	 *
	 * Si no se anotó nada para esa fecha, se usa el fondo fijo de los ajustes.
	 *
	 * @param string $date Fecha Y-m-d.
	 * @return float
	 */
	public static function opening_cash( $date ) {
		$saved = (array) MIPOS_Demo::opcion_get( self::OPENING_OPTION, array() );

		if ( isset( $saved[ $date ] ) ) {
			return (float) $saved[ $date ];
		}

		return (float) MIPOS_Settings::get( 'cash_float', 0 );
	}

	/**
	 * ¿Se anotó a mano el efectivo inicial de ese día?
	 *
	 * @param string $date Fecha Y-m-d.
	 * @return bool
	 */
	public static function has_opening( $date ) {
		$saved = (array) MIPOS_Demo::opcion_get( self::OPENING_OPTION, array() );

		return isset( $saved[ $date ] );
	}

	/**
	 * Guarda el efectivo inicial de un día.
	 */
	public function save_opening() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_cash_open' );

		$date = isset( $_POST['fecha'] ) ? sanitize_text_field( wp_unslash( $_POST['fecha'] ) ) : '';

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$date = wp_date( 'Y-m-d' );
		}

		$saved = (array) MIPOS_Demo::opcion_get( self::OPENING_OPTION, array() );

		if ( isset( $_POST['quitar'] ) ) {
			unset( $saved[ $date ] );
		} else {
			// Sin `isset` era un aviso de PHP en cuanto llegara un envío sin el campo,
			// y `max( 0, ... )` devuelve un ENTERO cuando los dos son iguales (trampa
			// 58), así que el cero va flotante.
			$mipos_monto    = isset( $_POST['monto'] ) ? wp_unslash( $_POST['monto'] ) : 0; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$saved[ $date ] = max( 0.0, (float) wc_format_decimal( $mipos_monto ) );
		}

		// Solo se guardan los últimos meses: esto es una ayuda para el cierre
		// diario, no un registro histórico.
		if ( count( $saved ) > 400 ) {
			krsort( $saved );
			$saved = array_slice( $saved, 0, 400, true );
		}

		MIPOS_Demo::opcion_set( self::OPENING_OPTION, $saved, false );

		$args = self::back_args( $date, array( 'mipos_msg' => 'cash_open' ) );

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * URL firmada del corte.
	 *
	 * @param string $from Desde Y-m-d.
	 * @param string $to   Hasta Y-m-d.
	 * @return string
	 */
	public static function url( $from, $to ) {
		return add_query_arg(
			array(
				'action'   => 'mipos_cutoff',
				'desde'    => $from,
				'hasta'    => $to,
				'_wpnonce' => wp_create_nonce( 'mipos_cutoff' ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Efectivo que entró por cobros de fiado, y el total abonado.
	 *
	 * @param string $from Desde.
	 * @param string $to   Hasta.
	 * @return array cash, total, charged, lent_cash, returned.
	 */
	private static function ledger_totals( $from, $to ) {
		global $wpdb;

		$table = MIPOS_Install::ledger_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					-- Las devoluciones abonadas a la cuenta bajan la deuda igual que un
					-- abono, pero NO son plata cobrada: no entró nada al cajón. Contadas
					-- como abono, el corte pediría en la caja una plata que nunca llegó.
					COALESCE( SUM( CASE WHEN amount < 0 AND method = 'cash' AND type <> 'return' THEN -amount ELSE 0 END ), 0 ) AS cash,
					COALESCE( SUM( CASE WHEN amount < 0 AND type <> 'return' THEN -amount ELSE 0 END ), 0 ) AS total,
					COALESCE( SUM( CASE WHEN amount > 0 THEN amount ELSE 0 END ), 0 ) AS charged,
					COALESCE( SUM( CASE WHEN type = 'return' THEN -amount ELSE 0 END ), 0 ) AS returned,
					-- La plata prestada en efectivo sale del cajón. Por transferencia
					-- o tarjeta sale del banco, y la caja no se entera.
					COALESCE( SUM( CASE WHEN type = 'loan' AND method = 'cash' THEN amount ELSE 0 END ), 0 ) AS lent_cash
				FROM {$table}
				WHERE created_at BETWEEN %s AND %s",
				$from . ' 00:00:00',
				$to . ' 23:59:59'
			)
		);

		return array(
			'cash'      => $row ? (float) $row->cash : 0.0,
			'total'     => $row ? (float) $row->total : 0.0,
			'charged'   => $row ? (float) $row->charged : 0.0,
			'lent_cash' => $row ? (float) $row->lent_cash : 0.0,
			'returned'  => $row ? (float) $row->returned : 0.0,
		);
	}

	/**
	 * Gastos del período pagados en efectivo, y el total.
	 *
	 * Los gastos importados del sistema anterior no cuentan: son de otra época
	 * y no salieron de esta caja.
	 *
	 * @param string $from Desde.
	 * @param string $to   Hasta.
	 * @return array cash, total, rows.
	 */
	private static function expense_totals( $from, $to ) {
		$rows  = MIPOS_Expenses::get_range( $from, $to, 200, true );
		$cash  = 0.0;
		$total = 0.0;

		foreach ( $rows as $row ) {
			$amount = (float) $row->amount;
			$total += $amount;

			// La merma sí es gasto (esa plata no vuelve) pero NO salió del
			// cajón: se perdió mercadería. Va sin medio de pago, así que sin
			// esta línea contaría como efectivo y el corte pediría plata que
			// nunca salió.
			if ( MIPOS_Expenses::WASTE === $row->source ) {
				continue;
			}

			if ( 'cash' === $row->method || '' === $row->method ) {
				$cash += $amount;
			}
		}

		return array(
			'cash'  => $cash,
			'total' => $total,
			'rows'  => $rows,
		);
	}

	/**
	 * Ingresos de efectivo del período.
	 *
	 * Es el espejo de expense_totals(): la plata que entró al cajón sin ser
	 * una venta. Aquí importa el efectivo, no la ganancia, así que entra
	 * completo, esté o no marcado como ingreso del negocio.
	 *
	 * @param string $from Desde.
	 * @param string $to   Hasta.
	 * @return array cash, total, rows.
	 */
	private static function income_totals( $from, $to ) {
		$totals = MIPOS_Cash_In::totals( $from, $to );

		return array(
			'cash'  => $totals['cash'],
			'total' => $totals['total'],
			'rows'  => MIPOS_Cash_In::get_range( $from, $to, 200 ),
		);
	}

	/**
	 * Todos los números del corte.
	 *
	 * @param string $from Desde Y-m-d.
	 * @param string $to   Hasta Y-m-d.
	 * @return array
	 */
	public static function data( $from, $to ) {
		// Reportes pide los MISMOS números dos veces por carga —una para el panel
		// del arqueo y otra para el JS que suma los billetes en vivo— y cada
		// vuelta recorre hasta 2.000 pedidos más el libro, los gastos y los
		// ingresos. Dentro de una misma petición no hay forma de que cambien:
		// `save_count()` es el único que escribe, y escribe DESPUÉS de leer y
		// termina redirigiendo.
		//
		// OJO al probar: esto NO sirve para medir antes/después dentro del mismo
		// proceso —devuelve dos veces lo mismo y los deltas salen en cero—. En una
		// prueba, se crea primero el movimiento y se llama una sola vez.
		static $cache = array();

		$clave = $from . '|' . $to;

		if ( isset( $cache[ $clave ] ) ) {
			return $cache[ $clave ];
		}

		$timezone = wp_timezone();
		$start    = new DateTimeImmutable( $from . ' 00:00:00', $timezone );
		$end      = new DateTimeImmutable( $to . ' 23:59:59', $timezone );

		$orders = wc_get_orders(
			array(
				'limit'        => 2000,
				'type'         => 'shop_order',
				'status'       => MIPOS_Reports::counted_statuses(),
				'date_created' => $start->getTimestamp() . '...' . $end->getTimestamp(),
				'orderby'      => 'date',
				'order'        => 'ASC',
			)
		);

		$methods = array();
		$labels  = mipos_payment_methods();

		$out = array(
			'from'      => $from,
			'to'        => $to,
			'orders'    => 0,
			'units'     => 0,
			'sales'     => 0.0,
			'tax'       => 0.0,
			'cost'      => 0.0,
			'profit'    => 0.0,
			'cash'      => 0.0,
			'credit'    => 0.0,
			'refunded'  => 0.0,
		);

		foreach ( $orders as $order ) {
			$tax   = (float) $order->get_total_tax();
			$net   = (float) $order->get_total() - $tax;
			$cost  = 0.0;
			$units = 0;

			foreach ( $order->get_items() as $item ) {
				$quantity = (float) $item->get_quantity();
				$units   += $quantity;
				$unit     = $item->get_meta( '_mipos_unit_cost', true );

				if ( '' === $unit || null === $unit ) {
					$product = $item->get_product();
					$unit    = $product ? mipos_get_product_cost( $product ) : 0;
				}

				$cost += (float) $unit * $quantity;
			}

			$out['orders'] ++;
			$out['units']  += $units;
			$out['sales']  += $net;
			$out['tax']    += $tax;
			$out['cost']   += $cost;
			$out['profit'] += $net - $cost;

			// Una venta pagada con dos medios suma en los dos, cada uno por su
			// parte. Por eso se recorren las partes y no la forma de pago del
			// pedido: en una mixta, el cajón solo recibió lo que dice su fila de
			// efectivo, y eso es lo que tiene que cuadrar al contar los billetes.
			foreach ( MIPOS_Order::payments( $order ) as $parte ) {
				$key = $parte['method'];

				if ( ! isset( $methods[ $key ] ) ) {
					$methods[ $key ] = array(
						'label' => isset( $labels[ $key ] ) ? $labels[ $key ] : $parte['label'],
						'total' => 0.0,
						'count' => 0,
					);
				}

				$methods[ $key ]['total'] += $parte['amount'];
				$methods[ $key ]['count'] ++;

				if ( 'cash' === $key ) {
					$out['cash'] += $parte['amount'];
				}
			}

			// Lo que se fió **ese día**, que es el cargo y no lo que queda por
			// pagar: leyéndolo de `_mipos_paid`, un abono de la semana que viene
			// cambiaría hacia atrás el corte de hoy. `credit_part()` es 0 en una
			// venta pagada, así que no hace falta preguntar si es fiada.
			$out['credit'] += MIPOS_Order::credit_part( MIPOS_Order::payments( $order ) );
		}

		uasort(
			$methods,
			function ( $a, $b ) {
				if ( $a['total'] === $b['total'] ) {
					return 0;
				}
				return $a['total'] < $b['total'] ? 1 : -1;
			}
		);

		$ledger   = self::ledger_totals( $from, $to );
		$expenses = self::expense_totals( $from, $to );
		$income   = self::income_totals( $from, $to );

		// Las devoluciones se buscan por SU fecha, no por la de la venta. Antes se
		// sumaba `get_total_refunded()` de los pedidos del período, o sea que una
		// devolución de hoy sobre una venta del mes pasado descuadraba el corte de
		// AQUEL día y no tocaba el de hoy, que es el día en que la plata salió del
		// cajón. Y del total solo baja la caja lo que se devolvió en efectivo: lo
		// abonado a la cuenta del cliente no movió el cajón.
		$returns = MIPOS_Returns::in_range( $from, $to );

		$out['returns']  = $returns;
		$out['refunded'] = $returns['cash'];

		// El efectivo inicial es el del primer día del período.
		$float = self::opening_cash( $from );

		$out['methods']        = $methods;
		$out['ledger']         = $ledger;
		$out['expenses']       = $expenses;
		$out['income']         = $income;
		$out['float']          = $float;
		$out['margin']         = $out['sales'] > 0 ? ( $out['profit'] / $out['sales'] ) * 100 : 0;

		// Lo que debería haber en el cajón al cerrar.
		//
		// Los préstamos en efectivo se restan como un gasto aunque NO sean un
		// gasto: la plata salió del cajón igual, y volverá como abono. Por eso
		// no entran en `expense_totals()` — no bajan la ganancia — pero sí aquí.
		$out['expected_cash'] = $float + $out['cash'] + $ledger['cash'] + $income['cash']
			- $expenses['cash'] - $out['refunded'] - $ledger['lent_cash'];

		$cache[ $clave ] = $out;

		return $out;
	}

	/**
	 * Imprime el corte.
	 */
	public function output() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para ver esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_cutoff' );

		$today = wp_date( 'Y-m-d' );
		$from  = isset( $_GET['desde'] ) ? sanitize_text_field( wp_unslash( $_GET['desde'] ) ) : $today;
		$to    = isset( $_GET['hasta'] ) ? sanitize_text_field( wp_unslash( $_GET['hasta'] ) ) : $today;

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ) {
			$from = $today;
		}

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ) {
			$to = $today;
		}

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );

		$this->render( self::data( $from, $to ) );
		exit;
	}

	/**
	 * Dibuja el documento, con el mismo formato que la boleta.
	 *
	 * @param array $data Datos del corte.
	 */
	private function render( $data ) {
		$settings = MIPOS_Settings::all();
		$width    = '58' === $settings['receipt_width'] ? 58 : 80;
		$content  = MIPOS_Receipt::content_width( $settings['receipt_width'] );
		$logo     = MIPOS_Settings::logo_url( 'medium' );
		$same_day = $data['from'] === $data['to'];
		// El arqueo guardado de ese día, si lo hay. Solo tiene sentido en un
		// corte de un día: un conteo es de un cajón y de una tarde.
		$arqueo = $same_day ? self::count_for( $data['from'] ) : null;
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php esc_html_e( 'Corte de caja', 'mipos' ); ?></title>
	<style>
		<?php if ( 'css' === $settings['receipt_page'] ) : ?>
			@page { size: <?php echo (int) $width; ?>mm auto; margin: 0; }
		<?php else : ?>
			@page { margin: 0; }
		<?php endif; ?>
		html { margin: 0; padding: 0; }
		* { box-sizing: border-box; }
		body {
			font: 12px/1.35 "Courier New", ui-monospace, monospace;
			width: <?php echo (int) $content; ?>mm;
			max-width: 100%;
			/* Las térmicas no imprimen en el borde mismo del papel: sin este
			   margen la boleta sale cortada por la izquierda. */
			margin: 0 0 0 <?php echo (int) $settings['receipt_margin_left']; ?>mm;
			padding: 4mm 0 8mm;
			color: #000;
			background: #fff;
			-webkit-print-color-adjust: exact;
			print-color-adjust: exact;
		}

		.logo { text-align: center; margin-bottom: 4px; }
		.logo img { width: <?php echo (int) $settings['receipt_logo_width']; ?>%; height: auto; filter: grayscale(100%) contrast(120%); }
		h1 { font-size: 14px; margin: 0 0 2px; text-align: center; text-transform: uppercase; }
		h2 { font-size: 12px; margin: 8px 0 2px; text-transform: uppercase; }
		.c { text-align: center; }
		.muted { font-size: 11px; }
		.rule { border-top: 1px dashed #000; margin: 6px 0; }
		table { width: 100%; border-collapse: collapse; }
		td { padding: 1px 0; vertical-align: top; }
		td.amount { text-align: right; white-space: nowrap; padding-left: 6px; }
		.big td { font-size: 15px; font-weight: bold; padding-top: 3px; }
		.box { border: 1px solid #000; padding: 4px; margin: 6px 0; }
		/* Línea para anotar a mano al cerrar la caja.

		   Antes eran 15 guiones bajos con `white-space: nowrap` heredado de
		   `.amount`. Entre "Diferencia" (19,05 mm) y esos 28,58 mm de guiones,
		   la tabla pedía 49,22 mm: 1,22 mm MÁS ANCHA que el área imprimible de
		   48 mm, y se comía por la derecha. Una celda vacía con borde inferior
		   no impone ancho mínimo, así que la tabla ya no se pasa. */
		td.blank { border-bottom: 1px solid #000; width: 55%; }
		.box td { font-size: 15px; font-weight: bold; }
		.toolbar { text-align: center; margin-top: 10px; }
		.toolbar button { font: inherit; padding: 6px 12px; cursor: pointer; }
		@media print { .toolbar { display: none; } }

		/* -------------------------------------------------------------------
		   SÓLO PANTALLA. De aquí no sale nada impreso: el corte impreso sigue
		   usándose con las reglas de arriba (ancho del área imprimible, 12 px,
		   margen izquierdo para la térmica, que no imprime en el borde).

		   El ancho del papel no sirve para mirar: a 48 mm caben unos 25
		   caracteres y los renglones se parten en dos ("Costo de lo /
		   vendido", "Gastos del / período", "Total / salidas"). En pantalla el
		   corte se dibuja como una hoja más ancha y centrada, con la letra un
		   poco mayor, para que cada línea entre completa.

		   Este bloque va AL FINAL a propósito: sus reglas tienen la misma
		   especificidad que las de arriba, así que puesto antes perdería por
		   orden contra `h1 { font-size: 14px }` y compañía. */
		@media screen {
			html {
				background: #f0f0f1;
				padding: 18px 12px;
			}

			body {
				width: 420px;
				max-width: 100%;
				font-size: 14px;
				line-height: 1.45;
				margin-left: auto;
				margin-right: auto;
				padding: 18px 20px 24px;
				border-radius: 6px;
				box-shadow: 0 1px 8px rgba( 0, 0, 0, 0.18 );
			}

			h1 { font-size: 17px; }
			h2 { font-size: 13px; margin-top: 14px; }
			.muted { font-size: 12px; }
			.rule { margin: 10px 0; }
			td { padding: 3px 0; }
			td.amount { padding-left: 14px; }
			.big td { font-size: 18px; padding-top: 6px; }
			.box { padding: 8px 10px; margin: 12px 0; }
			.box td { font-size: 18px; }
			.toolbar { margin-top: 18px; }

			.toolbar button {
				padding: 9px 18px;
				border: 1px solid #000;
				border-radius: 4px;
				background: #fff;
			}
		}

		/* En el teléfono la hoja ocupa el ancho que haya y la letra baja un
		   punto: con 375 px de pantalla quedan ~42 caracteres por línea, de
		   sobra para el renglón más largo del corte. */
		@media screen and (max-width: 460px) {
			html { padding: 10px 8px; }

			body {
				font-size: 13px;
				padding: 14px 14px 18px;
			}

			.big td,
			.box td { font-size: 16px; }
		}
	</style>
</head>
<body>

	<?php if ( $logo ) : ?>
		<div class="logo"><img src="<?php echo esc_url( $logo ); ?>" alt=""></div>
	<?php endif; ?>

	<h1><?php esc_html_e( 'Corte de caja', 'mipos' ); ?></h1>
	<div class="c muted">
		<?php echo esc_html( $settings['receipt_business'] ); ?><br>
		<?php
		if ( $same_day ) {
			echo esc_html( mysql2date( 'd/m/Y', $data['from'] ) );
		} else {
			printf(
				/* translators: 1: start date, 2: end date */
				esc_html__( 'del %1$s al %2$s', 'mipos' ),
				esc_html( mysql2date( 'd/m/Y', $data['from'] ) ),
				esc_html( mysql2date( 'd/m/Y', $data['to'] ) )
			);
		}
		?>
		<br>
		<?php
		printf(
			/* translators: 1: user name, 2: time */
			esc_html__( 'Cerrado por %1$s a las %2$s', 'mipos' ),
			esc_html( wp_get_current_user()->display_name ),
			esc_html( wp_date( 'H:i' ) )
		);
		?>
	</div>

	<div class="rule"></div>

	<h2><?php esc_html_e( 'Ventas', 'mipos' ); ?></h2>
	<table>
		<tr>
			<td><?php esc_html_e( 'Boletas', 'mipos' ); ?></td>
			<td class="amount"><?php echo esc_html( number_format_i18n( $data['orders'] ) ); ?></td>
		</tr>
		<tr>
			<td><?php esc_html_e( 'Unidades', 'mipos' ); ?></td>
			<td class="amount"><?php echo esc_html( number_format_i18n( $data['units'] ) ); ?></td>
		</tr>
		<?php if ( $data['tax'] > 0 ) : ?>
			<tr>
				<td><?php esc_html_e( 'Neto', 'mipos' ); ?></td>
				<td class="amount"><?php echo esc_html( mipos_price_text( $data['sales'] ) ); ?></td>
			</tr>
			<tr>
				<td><?php esc_html_e( 'Impuestos', 'mipos' ); ?></td>
				<td class="amount"><?php echo esc_html( mipos_price_text( $data['tax'] ) ); ?></td>
			</tr>
		<?php endif; ?>
		<tr class="big">
			<td><?php esc_html_e( 'TOTAL VENDIDO', 'mipos' ); ?></td>
			<td class="amount"><?php echo esc_html( mipos_price_text( $data['sales'] + $data['tax'] ) ); ?></td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Por forma de pago', 'mipos' ); ?></h2>
	<?php
	// El número entre paréntesis son boletas, y una pagada con dos medios está
	// en las dos filas: los totales suman las ventas, la cuenta no.
	?>
	<table>
		<?php if ( empty( $data['methods'] ) ) : ?>
			<tr><td class="muted"><?php esc_html_e( 'Sin ventas en el período.', 'mipos' ); ?></td></tr>
		<?php else : ?>
			<?php foreach ( $data['methods'] as $method ) : ?>
				<tr>
					<td><?php echo esc_html( $method['label'] ); ?> <span class="muted">(<?php echo (int) $method['count']; ?>)</span></td>
					<td class="amount"><?php echo esc_html( mipos_price_text( $method['total'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		<?php endif; ?>
	</table>

	<?php if ( ! empty( $data['returns']['count'] ) ) : ?>
		<h2><?php esc_html_e( 'Devoluciones', 'mipos' ); ?></h2>
		<table>
			<tr>
				<td>
					<?php esc_html_e( 'Se devolvió', 'mipos' ); ?>
					<span class="muted">(<?php echo (int) $data['returns']['count']; ?>)</span>
				</td>
				<td class="amount">-<?php echo esc_html( mipos_price_text( $data['returns']['total'] ) ); ?></td>
			</tr>
			<?php if ( $data['returns']['cash'] > 0 ) : ?>
				<tr>
					<td class="muted"><?php esc_html_e( 'de eso, del cajón', 'mipos' ); ?></td>
					<td class="amount muted">-<?php echo esc_html( mipos_price_text( $data['returns']['cash'] ) ); ?></td>
				</tr>
			<?php endif; ?>
			<?php if ( $data['returns']['cuenta'] > 0 ) : ?>
				<tr>
					<td class="muted"><?php esc_html_e( 'rebajado de cuentas', 'mipos' ); ?></td>
					<td class="amount muted">-<?php echo esc_html( mipos_price_text( $data['returns']['cuenta'] ) ); ?></td>
				</tr>
			<?php endif; ?>
		</table>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Ganancia', 'mipos' ); ?></h2>
	<table>
		<tr>
			<td><?php esc_html_e( 'Costo de lo vendido', 'mipos' ); ?></td>
			<td class="amount"><?php echo esc_html( mipos_price_text( $data['cost'] ) ); ?></td>
		</tr>
		<tr>
			<td><?php esc_html_e( 'Ganancia bruta', 'mipos' ); ?></td>
			<td class="amount"><?php echo esc_html( mipos_price_text( $data['profit'] ) ); ?></td>
		</tr>
		<tr>
			<td><?php esc_html_e( 'Margen', 'mipos' ); ?></td>
			<td class="amount"><?php echo esc_html( number_format_i18n( $data['margin'], 1 ) ); ?>%</td>
		</tr>
		<?php if ( ! empty( $data['returns']['count'] ) ) : ?>
			<?php
			// La ganancia de arriba es la de lo VENDIDO, y el bloque es una lista de
			// hechos, no una resta con resultado. Sin esta línea, "ganancia bruta"
			// leída al lado de las devoluciones parece lo que quedó en el bolsillo.
			// Lo que se deshace es la ganancia de lo devuelto: la plata que volvió
			// menos el costo que volvió con ella.
			?>
			<tr>
				<td><?php esc_html_e( 'Menos lo devuelto', 'mipos' ); ?></td>
				<td class="amount">-<?php echo esc_html( mipos_price_text( $data['returns']['total'] - $data['returns']['costo'] ) ); ?></td>
			</tr>
		<?php endif; ?>
		<?php if ( $data['expenses']['total'] > 0 ) : ?>
			<tr>
				<td><?php esc_html_e( 'Gastos del período', 'mipos' ); ?></td>
				<td class="amount">-<?php echo esc_html( mipos_price_text( $data['expenses']['total'] ) ); ?></td>
			</tr>
		<?php endif; ?>
	</table>

	<?php if ( $data['credit'] > 0 || $data['ledger']['total'] > 0 || $data['ledger']['charged'] > 0 ) : ?>
		<h2><?php esc_html_e( 'Fiados', 'mipos' ); ?></h2>
		<table>
			<tr>
				<td><?php esc_html_e( 'Se fió', 'mipos' ); ?></td>
				<td class="amount"><?php echo esc_html( mipos_price_text( $data['ledger']['charged'] ) ); ?></td>
			</tr>
			<tr>
				<td><?php esc_html_e( 'Se cobró', 'mipos' ); ?></td>
				<td class="amount"><?php echo esc_html( mipos_price_text( $data['ledger']['total'] ) ); ?></td>
			</tr>
			<tr>
				<td class="muted"><?php esc_html_e( 'de eso, en efectivo', 'mipos' ); ?></td>
				<td class="amount muted"><?php echo esc_html( mipos_price_text( $data['ledger']['cash'] ) ); ?></td>
			</tr>
		</table>
	<?php endif; ?>

	<?php if ( ! empty( $data['income']['rows'] ) ) : ?>
		<h2><?php esc_html_e( 'Entradas de efectivo', 'mipos' ); ?></h2>
		<table>
			<?php foreach ( $data['income']['rows'] as $mipos_ingreso ) : ?>
				<tr>
					<td><?php echo esc_html( $mipos_ingreso->description ); ?></td>
					<td class="amount">+<?php echo esc_html( mipos_price_text( $mipos_ingreso->amount ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			<tr class="big">
				<td><?php esc_html_e( 'Total entradas', 'mipos' ); ?></td>
				<td class="amount">+<?php echo esc_html( mipos_price_text( $data['income']['cash'] ) ); ?></td>
			</tr>
		</table>
	<?php endif; ?>

	<?php if ( ! empty( $data['expenses']['rows'] ) ) : ?>
		<h2><?php esc_html_e( 'Salidas de efectivo', 'mipos' ); ?></h2>
		<table>
			<?php foreach ( $data['expenses']['rows'] as $expense ) : ?>
				<?php if ( 'cash' !== $expense->method && '' !== $expense->method ) { continue; } ?>
				<tr>
					<td><?php echo esc_html( $expense->description ? $expense->description : MIPOS_Expenses::category_label( $expense->category ) ); ?></td>
					<td class="amount">-<?php echo esc_html( mipos_price_text( $expense->amount ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			<tr class="big">
				<td><?php esc_html_e( 'Total salidas', 'mipos' ); ?></td>
				<td class="amount">-<?php echo esc_html( mipos_price_text( $data['expenses']['cash'] ) ); ?></td>
			</tr>
		</table>
	<?php endif; ?>

	<div class="rule"></div>

	<h2><?php esc_html_e( 'Dinero en caja', 'mipos' ); ?></h2>
	<table>
		<?php if ( $data['float'] > 0 ) : ?>
			<tr>
				<td><?php esc_html_e( 'Fondo inicial', 'mipos' ); ?></td>
				<td class="amount"><?php echo esc_html( mipos_price_text( $data['float'] ) ); ?></td>
			</tr>
		<?php endif; ?>
		<tr>
			<td><?php esc_html_e( 'Ventas en efectivo', 'mipos' ); ?></td>
			<td class="amount">+<?php echo esc_html( mipos_price_text( $data['cash'] ) ); ?></td>
		</tr>
		<?php if ( $data['ledger']['cash'] > 0 ) : ?>
			<tr>
				<td><?php esc_html_e( 'Abonos en efectivo', 'mipos' ); ?></td>
				<td class="amount">+<?php echo esc_html( mipos_price_text( $data['ledger']['cash'] ) ); ?></td>
			</tr>
		<?php endif; ?>
		<?php if ( $data['income']['cash'] > 0 ) : ?>
			<tr>
				<td><?php esc_html_e( 'Entradas en efectivo', 'mipos' ); ?></td>
				<td class="amount">+<?php echo esc_html( mipos_price_text( $data['income']['cash'] ) ); ?></td>
			</tr>
		<?php endif; ?>
		<?php if ( $data['expenses']['cash'] > 0 ) : ?>
			<tr>
				<td><?php esc_html_e( 'Salidas en efectivo', 'mipos' ); ?></td>
				<td class="amount">-<?php echo esc_html( mipos_price_text( $data['expenses']['cash'] ) ); ?></td>
			</tr>
		<?php endif; ?>
		<?php if ( $data['ledger']['lent_cash'] > 0 ) : ?>
			<?php
			// La plata prestada sale del cajón y el DEBE HABER ya la restaba,
			// pero el papel no la nombraba: la suma impresa no daba el total
			// impreso y el hueco no se podía explicar con el lápiz, que es
			// justo para lo que se imprime un corte.
			//
			// Va aparte de "Salidas" y no dentro: un gasto no vuelve, y esto
			// vuelve como abono. Por eso tampoco baja la ganancia.
			?>
			<tr>
				<td><?php esc_html_e( 'Préstamos en efectivo', 'mipos' ); ?></td>
				<td class="amount">-<?php echo esc_html( mipos_price_text( $data['ledger']['lent_cash'] ) ); ?></td>
			</tr>
		<?php endif; ?>
		<?php if ( $data['refunded'] > 0 ) : ?>
			<tr>
				<td><?php esc_html_e( 'Devoluciones', 'mipos' ); ?></td>
				<td class="amount">-<?php echo esc_html( mipos_price_text( $data['refunded'] ) ); ?></td>
			</tr>
		<?php endif; ?>
	</table>

	<div class="box">
		<table>
			<tr>
				<td><?php esc_html_e( 'DEBE HABER', 'mipos' ); ?></td>
				<td class="amount"><?php echo esc_html( mipos_price_text( $data['expected_cash'] ) ); ?></td>
			</tr>
		</table>
	</div>

	<?php
	// Si el día se contó en el sistema, el corte sale con los números puestos;
	// si no, con las líneas en blanco de siempre para escribirlas a mano.
	//
	// La diferencia se calcula contra el DEBE HABER de ARRIBA y no contra el
	// `esperado` que se guardó al contar: así la hoja cuadra consigo misma. Si
	// entre el conteo y la impresión hubo movimientos, los dos números difieren
	// y eso se dice en una línea, en vez de dejar una resta que no da.
	?>
	<table>
		<?php if ( $arqueo ) : ?>
			<?php $mipos_resta = (float) $arqueo['contado'] - (float) $data['expected_cash']; ?>
			<tr>
				<td>
					<?php esc_html_e( 'Contado', 'mipos' ); ?>
					<span class="muted">(<?php echo esc_html( mysql2date( 'H:i', $arqueo['hora'] ) ); ?>)</span>
				</td>
				<td class="amount"><?php echo esc_html( mipos_price_text( $arqueo['contado'] ) ); ?></td>
			</tr>
			<tr>
				<td><?php esc_html_e( 'Diferencia', 'mipos' ); ?></td>
				<td class="amount">
					<?php
					echo esc_html(
						abs( $mipos_resta ) < 0.5
							? __( 'cuadra', 'mipos' )
							: ( $mipos_resta > 0 ? '+' : '−' ) . mipos_price_text( abs( $mipos_resta ) )
					);
					?>
				</td>
			</tr>
			<?php if ( abs( (float) $arqueo['esperado'] - (float) $data['expected_cash'] ) > 0.5 ) : ?>
				<tr>
					<td colspan="2" class="muted">
						<?php esc_html_e( 'Después del conteo hubo movimientos: la diferencia es contra lo que debe haber ahora.', 'mipos' ); ?>
					</td>
				</tr>
			<?php endif; ?>
		<?php else : ?>
			<tr>
				<td><?php esc_html_e( 'Contado', 'mipos' ); ?></td>
				<td class="amount blank"></td>
			</tr>
			<tr>
				<td><?php esc_html_e( 'Diferencia', 'mipos' ); ?></td>
				<td class="amount blank"></td>
			</tr>
		<?php endif; ?>
	</table>

	<div class="rule"></div>
	<p class="c muted"><?php esc_html_e( 'Documento interno de control de caja.', 'mipos' ); ?></p>

	<div class="toolbar">
		<button type="button" onclick="window.print()"><?php esc_html_e( 'Imprimir', 'mipos' ); ?></button>
	</div>
</body>
</html>
		<?php
	}
}
