<?php
/**
 * Cuenta corriente del cliente: cargos (fiados) y abonos.
 *
 * Convención de signos: monto positivo aumenta la deuda, negativo la reduce.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Movimientos de cuenta.
 */
class MIPOS_Ledger {

	/**
	 * Inserta un movimiento.
	 *
	 * @param array $args customer_id, type, amount, order_id, method, note.
	 * @return int ID del movimiento.
	 */
	public static function insert( $args ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'customer_id' => 0,
				'type'        => 'charge',
				'amount'      => 0,
				'order_id'    => 0,
				'method'      => '',
				'note'        => '',
				// Para las ventas fechadas hacia atrás: el movimiento tiene que
				// caer el mismo día que la venta, o el corte de ese día no
				// cuadra con lo que se fió.
				'created_at'  => '',
			)
		);

		$escrito = $wpdb->insert(
			MIPOS_Install::ledger_table(),
			array(
				'customer_id' => (int) $args['customer_id'],
				'order_id'    => (int) $args['order_id'],
				'type'        => sanitize_key( $args['type'] ),
				'amount'      => (float) $args['amount'],
				'method'      => sanitize_text_field( $args['method'] ),
				'note'        => sanitize_text_field( $args['note'] ),
				'created_by'  => get_current_user_id(),
				'created_at'  => $args['created_at'] ? $args['created_at'] : current_time( 'mysql' ),
			),
			array( '%d', '%d', '%s', '%f', '%s', '%s', '%d', '%s' )
		);

		// **Si no se escribió, cero.** `$wpdb->insert_id` conserva el id del
		// INSERT anterior cuando el nuevo falla, así que devolverlo a ciegas daba
		// el id de otro movimiento — y desde 1.76.0 ese id **firma la URL de un
		// comprobante**: se le habría ofrecido al cliente el comprobante del abono
		// de otra persona. Antes solo se perdía una fila en silencio.
		if ( false === $escrito ) {
			return 0;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Cómo se llama cada tipo de movimiento.
	 *
	 * Vive aquí y no en la vista porque ahora hay dos sitios que los pintan: la
	 * ficha del cliente y el documento de deuda. Escritas dos veces se
	 * desincronizan.
	 *
	 * @return array
	 */
	public static function type_labels() {
		return array(
			'charge'     => __( 'Fiado', 'mipos' ),
			'loan'       => __( 'Préstamo', 'mipos' ),
			'payment'    => __( 'Abono', 'mipos' ),
			'return'     => __( 'Devolución', 'mipos' ),
			'adjustment' => __( 'Ajuste', 'mipos' ),
		);
	}

	/**
	 * Etiqueta de un tipo de movimiento. Si no lo conoce devuelve la clave
	 * cruda, para no romper con datos viejos.
	 *
	 * @param string $type Tipo.
	 * @return string
	 */
	public static function type_label( $type ) {
		$labels = self::type_labels();

		return isset( $labels[ $type ] ) ? $labels[ $type ] : $type;
	}

	/**
	 * Registra un fiado (aumenta la deuda).
	 *
	 * @param int    $customer_id Cliente.
	 * @param float  $amount      Monto positivo.
	 * @param int    $order_id    Pedido asociado.
	 * @param string $note        Nota.
	 * @return int
	 */
	public static function charge( $customer_id, $amount, $order_id = 0, $note = '', $created_at = '' ) {
		return self::insert(
			array(
				'customer_id' => $customer_id,
				'type'        => 'charge',
				'created_at'  => $created_at,
				'amount'      => abs( (float) $amount ),
				'order_id'    => $order_id,
				'note'        => $note,
			)
		);
	}

	/**
	 * Registra un préstamo de plata: sube la deuda como un fiado, pero sin
	 * mercadería de por medio.
	 *
	 * Tiene **tipo propio** y no reusa `charge` por dos motivos. En la ficha del
	 * cliente hay que poder distinguir "se llevó mercadería" de "le pasé plata",
	 * que es otra conversación. Y sobre todo: un préstamo en efectivo **saca
	 * plata del cajón** y un fiado no, así que el corte de caja tiene que poder
	 * separarlos — con `type = 'charge'` habría que adivinarlo por el medio de
	 * pago, que en los fiados de venta va vacío.
	 *
	 * Se guarda el medio (efectivo, tarjeta, transferencia) porque es lo que
	 * decide si el cajón se mueve: por transferencia sale del banco, no de la
	 * caja.
	 *
	 * Pide las mismas condiciones que fiar: es deuda igual, y quien no tiene
	 * fiado habilitado tampoco debería llevarse plata prestada sin pensarlo.
	 *
	 * La **fecha se puede mover hacia atrás** porque esto no siempre se anota el
	 * día que pasó: si se apunta al día siguiente, el movimiento tiene que caer
	 * el día que salió la plata o el corte de caja de esa jornada no cuadra —
	 * `ledger_totals()` filtra justamente por `created_at`. Quien decide es
	 * `MIPOS_Order::parse_date()`, el mismo de las ventas fechadas: solo
	 * AAAA-MM-DD y nada hacia adelante.
	 *
	 * @param int    $customer_id Cliente.
	 * @param float  $amount      Monto prestado.
	 * @param string $method      Cómo se le entregó.
	 * @param string $note        Nota.
	 * @param string $date        Día del préstamo (AAAA-MM-DD). Vacío es hoy.
	 * @return array|WP_Error
	 */
	public static function loan( $customer_id, $amount, $method = 'cash', $note = '', $date = '' ) {
		$amount   = mipos_round( abs( (float) $amount ) );
		$method   = $method ? sanitize_key( $method ) : 'cash';
		$customer = MIPOS_Customers::get( $customer_id );

		if ( $amount <= 0 ) {
			return new WP_Error( 'mipos_bad_amount', __( 'Escribe cuánto le prestas.', 'mipos' ) );
		}

		$puede = MIPOS_Customers::can_charge( $customer, $amount );

		if ( is_wp_error( $puede ) ) {
			return $puede;
		}

		$fecha = MIPOS_Order::parse_date( $date );

		self::insert(
			array(
				'customer_id' => (int) $customer_id,
				'type'        => 'loan',
				'amount'      => $amount,
				'method'      => $method,
				'note'        => $note,
				'created_at'  => $fecha ? $fecha->format( 'Y-m-d H:i:s' ) : '',
			)
		);

		return array(
			'amount'      => $amount,
			'method'      => $method,
			// Vacía si quedó con la de hoy: así el POS avisa "con fecha ..." solo
			// cuando el préstamo se fechó hacia atrás.
			'date'        => $fecha ? $fecha->format( 'Y-m-d' ) : '',
			'customer'    => $customer->name,
			'new_balance' => MIPOS_Customers::balance( $customer_id ),
		);
	}

	/**
	 * Registra un abono y lo aplica a los pedidos fiados más antiguos.
	 *
	 * En efectivo el cliente puede pasar más de lo que debe: la deuda se salda
	 * completa y la diferencia es **vuelto**, no saldo a favor, así que no entra
	 * al libro. Con los demás medios de pago se asume que el monto es exacto,
	 * porque ahí no hay vuelto que dar.
	 *
	 * La fecha se puede mover hacia atrás, igual que en el préstamo: si el abono
	 * se anota al día siguiente, la plata entró al cajón el día anterior y el
	 * corte de esa jornada tiene que contarla. Lo que se salda —los pedidos
	 * fiados más antiguos— no cambia por la fecha.
	 *
	 * @param int    $customer_id Cliente.
	 * @param float  $amount      Monto que entrega el cliente.
	 * @param string $method      Medio de pago.
	 * @param string $note        Nota.
	 * @param string $date        Día del abono (AAAA-MM-DD). Vacío es hoy.
	 * @return array|WP_Error Resumen del abono.
	 */
	public static function payment( $customer_id, $amount, $method = 'cash', $note = '', $date = '' ) {
		$amount   = mipos_round( abs( (float) $amount ) );
		$method   = $method ? $method : 'cash';
		$customer = MIPOS_Customers::get( $customer_id );

		if ( ! $customer ) {
			return new WP_Error( 'mipos_no_customer', __( 'Cliente no encontrado.', 'mipos' ) );
		}

		if ( $amount <= 0 ) {
			return new WP_Error( 'mipos_bad_amount', __( 'El abono debe ser mayor que cero.', 'mipos' ) );
		}

		$balance = MIPOS_Customers::balance( $customer_id );

		if ( $balance <= 0 ) {
			return new WP_Error( 'mipos_no_debt', __( 'Este cliente no debe nada.', 'mipos' ) );
		}

		// Lo que baja la deuda nunca pasa del saldo; el resto es vuelto.
		$applied = min( $amount, $balance );
		$change  = mipos_round( $amount - $applied );

		if ( $change > 0 && 'cash' !== $method ) {
			return new WP_Error(
				'mipos_overpay',
				sprintf(
					/* translators: current balance */
					__( 'El abono supera la deuda actual (%s). En efectivo se acepta y se calcula el vuelto; con los otros medios de pago el monto tiene que ser exacto.', 'mipos' ),
					mipos_price_text( $balance )
				)
			);
		}

		// Queda escrito en el movimiento cuánto pasó y cuánto se le devolvió,
		// que es lo que después permite cuadrar la caja.
		if ( $change > 0 ) {
			$detalle = sprintf(
				/* translators: 1: cash handed over, 2: change given back */
				__( 'Pagó %1$s, vuelto %2$s', 'mipos' ),
				mipos_price_text( $amount ),
				mipos_price_text( $change )
			);

			$note = $note ? $note . ' · ' . $detalle : $detalle;
		}

		$fecha = MIPOS_Order::parse_date( $date );

		$entry_id = self::insert(
			array(
				'customer_id' => $customer_id,
				'type'        => 'payment',
				'amount'      => -$applied,
				'method'      => $method,
				'note'        => $note,
				'created_at'  => $fecha ? $fecha->format( 'Y-m-d H:i:s' ) : '',
			)
		);

		$settled = self::allocate_payment( $customer_id, $applied );

		return array(
			// El id del movimiento: es lo que identifica al comprobante que se
			// le entrega al cliente. Sin esto, quien registra el abono no tiene
			// forma de pedir SU comprobante y tendría que buscarlo a ojo entre
			// los movimientos de la ficha.
			'entry_id'    => $entry_id,
			'amount'      => $applied,
			'received'    => $amount,
			'change'      => $change,
			// Vacía si quedó con la de hoy, para avisar solo cuando se fechó atrás.
			'date'        => $fecha ? $fecha->format( 'Y-m-d' ) : '',
			'new_balance' => MIPOS_Customers::balance( $customer_id ),
			'settled'     => $settled,
		);
	}

	/**
	 * Devolución que se abona a la cuenta: rebaja lo que el cliente debe.
	 *
	 * Tiene **tipo propio** por lo mismo que el préstamo: en la ficha del cliente
	 * "devolución" y "abono" son dos conversaciones distintas, y sobre todo el
	 * corte de caja tiene que poder separarlas — un abono es plata que entró al
	 * cajón y una devolución es deuda que se borra **sin que entre nada**. Contada
	 * como abono, el corte pediría en la caja una plata que nunca llegó.
	 *
	 * Va sin medio de pago a propósito: no movió el cajón.
	 *
	 * @param int    $customer_id Cliente.
	 * @param float  $amount      Lo devuelto, en positivo.
	 * @param int    $order_id    Venta que se devolvió.
	 * @param string $note        Nota.
	 * @param string $created_at  Fecha y hora ya resueltas.
	 * @return array Pedidos que quedaron saldados.
	 */
	public static function return_credit( $customer_id, $amount, $order_id = 0, $note = '', $created_at = '' ) {
		$amount = mipos_round( abs( (float) $amount ) );

		self::insert(
			array(
				'customer_id' => (int) $customer_id,
				'type'        => 'return',
				'amount'      => -$amount,
				'order_id'    => (int) $order_id,
				'method'      => '',
				'note'        => $note,
				'created_at'  => $created_at,
			)
		);

		// Igual que un abono: sin repartirlo, la ficha seguiría mostrando
		// pendiente una venta que ya nadie debe. Empezando por la venta que se
		// devolvió, que es de donde salió la plata.
		return self::allocate_payment( $customer_id, $amount, 'devolucion', (int) $order_id );
	}

	/**
	 * Ajuste hecho a mano desde la ficha del cliente, con sus reglas.
	 *
	 * Está separado de `adjust()` a propósito: `adjust()` es la anotación
	 * cruda y la usa el importador de saldos iniciales sin más control. Esta
	 * es la operación con reglas, y es la que debe usar cualquier pantalla.
	 *
	 * La fecha también se puede mover hacia atrás: un cobro equivocado del martes
	 * se anota el jueves, y la corrección tiene que quedar el martes para que los
	 * reportes de ese día digan la verdad.
	 *
	 * @param int    $customer_id Cliente.
	 * @param float  $amount      Positivo sube la deuda, negativo la rebaja.
	 * @param string $note        Motivo. Obligatorio.
	 * @param string $date        Día del ajuste (AAAA-MM-DD). Vacío es hoy.
	 * @return array|WP_Error
	 */
	public static function manual_adjust( $customer_id, $amount, $note, $date = '' ) {
		$amount   = mipos_round( (float) $amount );
		$note     = trim( (string) $note );
		$customer = MIPOS_Customers::get( $customer_id );

		if ( ! $customer ) {
			return new WP_Error( 'mipos_no_customer', __( 'Cliente no encontrado.', 'mipos' ) );
		}

		if ( 0.0 === $amount ) {
			return new WP_Error( 'mipos_bad_amount', __( 'El ajuste tiene que ser distinto de cero.', 'mipos' ) );
		}

		if ( '' === $note ) {
			return new WP_Error( 'mipos_no_note', __( 'Escribe el motivo del ajuste: es lo que después explica por qué cambió la deuda.', 'mipos' ) );
		}

		$balance = MIPOS_Customers::balance( $customer_id );

		// Dejar la cuenta a favor rompería el resto: ni el cupo disponible ni
		// la columna "Debe" saben qué hacer con un saldo negativo.
		if ( $amount < 0 && abs( $amount ) > $balance ) {
			return new WP_Error(
				'mipos_below_zero',
				sprintf(
					/* translators: current balance */
					__( 'No puedes rebajar más de lo que debe (%s).', 'mipos' ),
					mipos_price_text( $balance )
				)
			);
		}

		$fecha = MIPOS_Order::parse_date( $date );

		self::adjust( $customer_id, $amount, $note, $fecha ? $fecha->format( 'Y-m-d H:i:s' ) : '' );

		// Si la deuda baja, también se saldan las ventas fiadas más antiguas;
		// si no, la ficha seguiría mostrando pendientes que ya no se deben.
		$settled = $amount < 0 ? self::allocate_payment( $customer_id, abs( $amount ), 'ajuste' ) : array();

		return array(
			'amount'      => $amount,
			'date'        => $fecha ? $fecha->format( 'Y-m-d' ) : '',
			'new_balance' => MIPOS_Customers::balance( $customer_id ),
			'settled'     => $settled,
		);
	}

	/**
	 * Anotación cruda de un ajuste, sin validar nada.
	 *
	 * Para las pantallas, usar `manual_adjust()`.
	 *
	 * @param int    $customer_id Cliente.
	 * @param float  $amount      Monto con signo.
	 * @param string $note        Motivo.
	 * @param string $created_at  Fecha y hora ya resueltas, como en `charge()`.
	 * @return int
	 */
	public static function adjust( $customer_id, $amount, $note = '', $created_at = '' ) {
		return self::insert(
			array(
				'customer_id' => $customer_id,
				'type'        => 'adjustment',
				'amount'      => (float) $amount,
				'note'        => $note,
				'created_at'  => $created_at,
			)
		);
	}

	/**
	 * Aplica un abono a los pedidos fiados pendientes, del más antiguo al más nuevo.
	 *
	 * @param int    $customer_id Cliente.
	 * @param float  $amount      Monto disponible.
	 * @param string $concepto    'abono', 'ajuste' o 'devolucion'; cambia la nota.
	 * @param int    $primero     Pedido que se salda antes que los demás.
	 * @return array IDs de pedidos que quedaron pagados.
	 */
	private static function allocate_payment( $customer_id, $amount, $concepto = 'abono', $primero = 0 ) {
		$remaining = (float) $amount;
		$settled   = array();
		$abiertos  = self::open_credit_orders( $customer_id );

		// Un abono salda del más antiguo al más nuevo, que es lo justo. Una
		// devolución no: sale de una venta concreta y tiene que saldar ESA
		// primero, o la devolución de una venta de hoy aparecería pagando una de
		// hace un mes y las dos fichas quedarían contando historias distintas.
		if ( $primero ) {
			$delante = array();
			$resto   = array();

			foreach ( $abiertos as $entry ) {
				if ( (int) $entry['order']->get_id() === $primero ) {
					$delante[] = $entry;
				} else {
					$resto[] = $entry;
				}
			}

			$abiertos = array_merge( $delante, $resto );
		}

		foreach ( $abiertos as $entry ) {
			if ( $remaining <= 0 ) {
				break;
			}

			$order = $entry['order'];
			$due   = $entry['due'];
			$apply = min( $remaining, $due );

			$paid = (float) $order->get_meta( '_mipos_paid' ) + $apply;
			$order->update_meta_data( '_mipos_paid', mipos_round( $paid ) );
			$order->save();

			$remaining -= $apply;

			$saldadas = array(
				'abono'      => __( 'Fiado pagado por completo.', 'mipos' ),
				'ajuste'     => __( 'Fiado saldado por un ajuste manual.', 'mipos' ),
				'devolucion' => __( 'Fiado saldado con la devolución de la mercadería.', 'mipos' ),
			);

			$etiquetas = array(
				'abono'      => __( 'Abono', 'mipos' ),
				'ajuste'     => __( 'Ajuste', 'mipos' ),
				'devolucion' => __( 'Devolución', 'mipos' ),
			);

			$etiqueta = isset( $etiquetas[ $concepto ] ) ? $etiquetas[ $concepto ] : $etiquetas['abono'];

			if ( mipos_round( $paid ) >= mipos_round( (float) $order->get_total() ) ) {
				$order->add_order_note(
					isset( $saldadas[ $concepto ] ) ? $saldadas[ $concepto ] : $saldadas['abono']
				);
				$order->payment_complete();

				if ( ! $order->has_status( 'completed' ) ) {
					$order->update_status( 'completed', __( 'Fiado pagado.', 'mipos' ) );
				}

				$settled[] = $order->get_id();
			} else {
				$order->add_order_note(
					sprintf(
						/* translators: 1: concepto (abono/ajuste/devolución), 2: monto aplicado, 3: saldo pendiente */
						__( '%1$s de %2$s. Saldo del pedido: %3$s.', 'mipos' ),
						$etiqueta,
						mipos_price_text( $apply ),
						mipos_price_text( (float) $order->get_total() - $paid )
					)
				);
			}
		}

		return $settled;
	}

	/**
	 * Pedidos fiados con saldo pendiente, del más antiguo al más nuevo.
	 * Se apoya en la tabla propia para no depender de meta_query sobre pedidos.
	 *
	 * @param int $customer_id Cliente.
	 * @return array Lista de array( 'order' => WC_Order, 'due' => float ).
	 */
	public static function open_credit_orders( $customer_id ) {
		global $wpdb;

		$table = MIPOS_Install::ledger_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$order_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT order_id FROM {$table}
				WHERE customer_id = %d AND type = 'charge' AND order_id > 0
				ORDER BY order_id ASC",
				(int) $customer_id
			)
		);

		$order_ids = array_map( 'intval', (array) $order_ids );

		if ( ! $order_ids ) {
			return array();
		}

		// Los pedidos se piden DE UNA VEZ. Cargarlos uno por uno cuesta tres
		// consultas cada uno: con 20 fiados abiertos eran 60, y esto lo llama
		// tanto la ficha del cliente como cada abono, porque `allocate_payment()`
		// lo usa para repartir la plata. Medido en el entorno de pruebas con
		// caché en frío: 60 consultas contra 16.
		//
		// **`post__in`, nunca `include`**: `wc_get_orders()` ignora `include` sin
		// avisar y devuelve los pedidos más recientes. Ver trampa 8 del resumen.
		$orders = wc_get_orders(
			array(
				'limit'    => count( $order_ids ),
				'type'     => 'shop_order',
				'post__in' => $order_ids,
			)
		);

		$por_id = array();

		foreach ( $orders as $order ) {
			$por_id[ (int) $order->get_id() ] = $order;
		}

		$open = array();

		// Se recorre la lista de ids pedida y no la devuelta, para conservar el
		// orden de más antiguo a más nuevo: de eso depende que un abono salde
		// primero las ventas viejas. Y lo que el filtro no haya traído se pide
		// suelto: si alguna vez vuelve a fallar, se paga en consultas y no en
		// pedidos equivocados.
		foreach ( $order_ids as $order_id ) {
			$order = isset( $por_id[ $order_id ] ) ? $por_id[ $order_id ] : wc_get_order( $order_id );

			if ( ! $order ) {
				continue;
			}

			$due = mipos_round( (float) $order->get_total() - (float) $order->get_meta( '_mipos_paid' ) );

			if ( $due > 0 ) {
				$open[] = array(
					'order' => $order,
					'due'   => $due,
				);
			}
		}

		return $open;
	}

	/**
	 * Qué se llevó en cada venta, para un montón de pedidos de una sola vez.
	 *
	 * La nota del movimiento dice "Venta fiada #9819", que no le dice nada a
	 * nadie. Los productos están en el pedido, que es donde está la verdad.
	 *
	 * Va por SQL directo a las tablas de líneas y **no** por `wc_get_orders()` +
	 * `get_items()`, porque `get_items()` carga las líneas con **una consulta por
	 * pedido**: 20 pedidos costaban 13 consultas de más. Así es **una sola**,
	 * sin importar cuántos pedidos sean. Medido, no estimado.
	 *
	 * `woocommerce_order_items` sigue existiendo con HPOS activo: HPOS movió los
	 * pedidos a tablas propias, pero no sus líneas.
	 *
	 * Se filtra `order_item_type = 'line_item'`, que deja fuera la línea de
	 * "Descuento" (es de tipo `fee`) igual que hace `get_items()` sin argumentos.
	 *
	 * @param array $order_ids Ids de pedido.
	 * @return array order_id => "2 × Coca-Cola 1,5 L, Pan".
	 */
	public static function products_by_order( $order_ids ) {
		global $wpdb;

		$order_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $order_ids ) ) ) );

		if ( ! $order_ids ) {
			return array();
		}

		$items    = $wpdb->prefix . 'woocommerce_order_items';
		$itemmeta = $wpdb->prefix . 'woocommerce_order_itemmeta';
		$marcas   = implode( ',', array_fill( 0, count( $order_ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT oi.order_id, oi.order_item_name AS nombre, oim.meta_value AS qty
				FROM {$items} oi
				LEFT JOIN {$itemmeta} oim
					ON oim.order_item_id = oi.order_item_id AND oim.meta_key = '_qty'
				WHERE oi.order_item_type = 'line_item' AND oi.order_id IN ( {$marcas} )
				ORDER BY oi.order_id ASC, oi.order_item_id ASC",
				$order_ids
			)
		);

		$partes = array();

		foreach ( $rows as $row ) {
			$cantidad = (float) $row->qty;

			$partes[ (int) $row->order_id ][] = $cantidad > 1 ?
				sprintf( '%1$s × %2$s', wc_stock_amount( $cantidad ), $row->nombre ) :
				$row->nombre;
		}

		$out = array();

		foreach ( $partes as $order_id => $lista ) {
			$out[ $order_id ] = implode( ', ', $lista );
		}

		return $out;
	}

	/**
	 * Borra el cargo de un fiado. Lo usa la pantalla de Ventas al anular una
	 * venta o al dejar de ser fiada.
	 *
	 * No toca los abonos: quien llama tiene que haber comprobado antes que el
	 * pedido no tenga plata aplicada, porque deshacer eso obligaría a desarmar
	 * el reparto que hizo `allocate_payment()` sobre otros pedidos.
	 *
	 * @param int $order_id Pedido.
	 * @return int Filas borradas.
	 */
	public static function delete_charge( $order_id ) {
		global $wpdb;

		$order_id = (int) $order_id;

		if ( ! $order_id ) {
			return 0;
		}

		return (int) $wpdb->delete(
			MIPOS_Install::ledger_table(),
			array(
				'order_id' => $order_id,
				'type'     => 'charge',
			),
			array( '%d', '%s' )
		);
	}

	/**
	 * Un movimiento suelto, por su id.
	 *
	 * @param int $id Movimiento.
	 * @return object|null
	 */
	public static function entry( $id ) {
		global $wpdb;

		$id = (int) $id;

		if ( ! $id ) {
			return null;
		}

		$table = MIPOS_Install::ledger_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );

		return $row ? $row : null;
	}

	/**
	 * Cómo quedó la cuenta justo después de anotar un movimiento.
	 *
	 * Suma **por orden de anotación** (`id`) y no por fecha, y la diferencia es
	 * real: un abono se puede fechar hacia atrás, así que ordenado por fecha se
	 * colaría delante de movimientos que ya estaban escritos y el número no
	 * sería el que se vio en pantalla al registrarlo. El comprobante le promete
	 * al cliente "tu cuenta quedó en tanto", y eso es lo del momento de anotar.
	 *
	 * @param int $customer_id Cliente.
	 * @param int $entry_id    Hasta este movimiento, incluido.
	 * @return float
	 */
	public static function balance_at( $customer_id, $entry_id ) {
		global $wpdb;

		$table = MIPOS_Install::ledger_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE( SUM( amount ), 0 ) FROM {$table} WHERE customer_id = %d AND id <= %d",
				(int) $customer_id,
				(int) $entry_id
			)
		);

		return mipos_round( (float) $total );
	}

	/**
	 * Movimientos de un cliente en un rango de fechas, del más nuevo al más
	 * viejo.
	 *
	 * Filtra por `created_at`, que es la fecha del movimiento y no la de
	 * anotación: un abono del martes escrito el jueves tiene que salir en el
	 * resumen del martes, igual que cuenta en el corte de caja de ese día.
	 *
	 * @param int    $customer_id Cliente.
	 * @param string $from        Desde Y-m-d.
	 * @param string $to          Hasta Y-m-d.
	 * @param int    $limit       Tope de filas.
	 * @return array
	 */
	public static function entries_between( $customer_id, $from, $to, $limit = 500 ) {
		global $wpdb;

		$table = MIPOS_Install::ledger_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table}
				WHERE customer_id = %d AND created_at BETWEEN %s AND %s
				ORDER BY created_at DESC, id DESC
				LIMIT %d",
				(int) $customer_id,
				$from . ' 00:00:00',
				$to . ' 23:59:59',
				(int) $limit
			)
		);
	}

	/**
	 * Movimientos de un cliente.
	 *
	 * @param int $customer_id Cliente.
	 * @param int $limit       Límite.
	 * @param int $offset      Offset.
	 * @return array
	 */
	public static function entries( $customer_id, $limit = 100, $offset = 0 ) {
		global $wpdb;

		$table = MIPOS_Install::ledger_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE customer_id = %d ORDER BY id DESC LIMIT %d OFFSET %d",
				(int) $customer_id,
				(int) $limit,
				(int) $offset
			)
		);
	}

	/**
	 * Total fiado pendiente de toda la tienda.
	 *
	 * @return float
	 */
	public static function total_debt() {
		global $wpdb;

		$table = MIPOS_Install::ledger_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = $wpdb->get_var( "SELECT COALESCE(SUM(amount), 0) FROM {$table}" );

		return mipos_round( (float) $total );
	}
}
