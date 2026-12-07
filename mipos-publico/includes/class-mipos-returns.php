<?php
/**
 * Devoluciones: el cliente trae de vuelta algo que compró.
 *
 * Tres decisiones mandan sobre todo lo demás:
 *
 * 1. **La venta vieja no se toca.** Sigue con su estado, su fecha y sus líneas.
 *    Una devolución es un hecho NUEVO, del día en que ocurrió, y así es como
 *    tiene que aparecer en los informes: si se editara la venta, el día en que
 *    se vendió cambiaría hacia atrás y el corte de caja de aquella jornada —que
 *    ya se imprimió y se cuadró— dejaría de cuadrar.
 * 2. **Se guarda como un `shop_order_refund` de WooCommerce**, hijo del pedido.
 *    No es una tabla nueva: WooCommerce ya sabe guardar cantidades por línea,
 *    devolver stock y mostrarlo en la ficha del pedido.
 * 3. **Línea por línea.** Se devuelve lo que el cliente trajo, no la venta
 *    entera, y se puede volver a devolver después lo que quedó.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registra y consulta devoluciones.
 */
class MIPOS_Returns {

	/**
	 * Tope de devoluciones que se leen de un período.
	 */
	const MAX = 2000;

	/**
	 * A dónde puede ir la plata que se devuelve.
	 *
	 * Los medios de pago de siempre menos el fiado —devolver "a crédito" no
	 * significa nada— más uno propio: rebajar lo que el cliente debe. Ese es el
	 * caso de la venta fiada que se devuelve antes de pagarla.
	 *
	 * @return array
	 */
	public static function destinations() {
		$out = array();

		foreach ( mipos_payment_methods() as $key => $label ) {
			if ( 'fiado' === $key ) {
				continue;
			}

			$out[ $key ] = $label;
		}

		$out['cuenta'] = __( 'Rebajar lo que debe', 'mipos' );

		return $out;
	}

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_post_mipos_return', array( $this, 'handle' ) );
		add_filter( 'woocommerce_order_fully_refunded_status', array( $this, 'keep_status' ), 10, 2 );
		add_filter( 'woocommerce_email_enabled_customer_refunded_order', array( $this, 'no_email' ), 10, 2 );
	}

	/**
	 * Una venta devuelta entera NO pasa a "Devuelta".
	 *
	 * WooCommerce, al devolver hasta el último peso, cambia el estado del pedido
	 * a `refunded`. Acá eso rompería el modelo entero: `refunded` está fuera de
	 * `counted_statuses()`, así que la venta desaparecería del día en que se
	 * vendió — y lo que tiene que pasar es que la devolución reste el día en que
	 * ocurrió, dejando el día de la venta como estaba.
	 *
	 * Solo se toca lo que vendió el POS. Lo de la tienda online sigue con el
	 * comportamiento de WooCommerce, que es el que esperan sus propios informes.
	 *
	 * @param string $status   Estado que propone WooCommerce.
	 * @param int    $order_id Pedido.
	 * @return string|false
	 */
	public function keep_status( $status, $order_id ) {
		$order = wc_get_order( $order_id );

		if ( $order && 'yes' === $order->get_meta( '_mipos' ) ) {
			return false;
		}

		return $status;
	}

	/**
	 * La venta del mostrador no manda el correo de "pedido reembolsado".
	 *
	 * WooCommerce trae ese aviso **encendido** y con la plantilla de la tienda
	 * online. Una devolución del mostrador se resuelve cara a cara: el cliente
	 * ya tiene su plata en la mano, y recibir después un correo de una tienda
	 * web que no conoce —por un pedido que nunca hizo por internet— no aclara
	 * nada y asusta.
	 *
	 * Solo se apaga en lo que vendió el POS; los pedidos de la tienda online
	 * siguen avisando como siempre.
	 *
	 * @param bool     $enabled Lo que WooCommerce iba a hacer.
	 * @param WC_Order $order   Pedido.
	 * @return bool
	 */
	public function no_email( $enabled, $order ) {
		if ( $order instanceof WC_Order && 'yes' === $order->get_meta( '_mipos' ) ) {
			return false;
		}

		return $enabled;
	}

	/**
	 * ¿Los pedidos viven en las tablas propias de WooCommerce?
	 *
	 * @return bool
	 */
	private static function hpos() {
		return class_exists( 'Automattic\\WooCommerce\\Utilities\\OrderUtil' )
			&& Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Qué se puede devolver todavía de una venta, línea por línea.
	 *
	 * @param WC_Order $order Pedido.
	 * @return array item_id => nombre, vendidas, devueltas, quedan, precio, total.
	 */
	public static function lines_left( $order ) {
		$out = array();

		foreach ( $order->get_items() as $item_id => $item ) {
			$vendidas = (float) $item->get_quantity();
			// WooCommerce las cuenta en negativo; acá se leen en positivo.
			$devueltas = abs( (float) $order->get_qty_refunded_for_item( $item_id ) );
			$total     = (float) $item->get_total();

			$out[ (int) $item_id ] = array(
				'nombre'    => $item->get_name(),
				'vendidas'  => $vendidas,
				'devueltas' => $devueltas,
				'quedan'    => max( 0.0, $vendidas - $devueltas ),
				'precio'    => $vendidas ? $total / $vendidas : $total,
				'total'     => $total,
				'costo'     => self::unit_cost( $item ),
			);
		}

		return $out;
	}

	/**
	 * Lo que costó una unidad de esa línea CUANDO SE VENDIÓ.
	 *
	 * El costo viaja copiado en la línea a propósito: el del producto cambia con
	 * cada compra al proveedor, y la ganancia de una venta de hace tres meses es
	 * la de entonces. Si la línea no lo trae —ventas anteriores al plugin o de la
	 * tienda online— se cae al costo de hoy, que es lo único que hay.
	 *
	 * @param WC_Order_Item $item Línea.
	 * @return float
	 */
	public static function unit_cost( $item ) {
		$unit = $item->get_meta( '_mipos_unit_cost', true );

		if ( '' === $unit || null === $unit ) {
			$product = $item->get_product();

			return $product ? (float) mipos_get_product_cost( $product ) : 0.0;
		}

		return (float) $unit;
	}

	/**
	 * ¿Esta venta ya tiene alguna devolución?
	 *
	 * @param WC_Order $order Pedido.
	 * @return bool
	 */
	public static function has_returns( $order ) {
		return (float) $order->get_total_refunded() > 0 || count( $order->get_refunds() ) > 0;
	}

	/**
	 * El descuento de la venta, repartido entre lo que se devuelve.
	 *
	 * Si la venta llevó un descuento, el cliente pagó menos de lo que dicen las
	 * líneas: devolverle el precio de lista sería regalarle el descuento. El
	 * factor es lo que de verdad se pagó por cada peso de producto.
	 *
	 * @param WC_Order $order Pedido.
	 * @return float Entre 0 y 1. Sin descuento, 1.
	 */
	public static function discount_factor( $order ) {
		$productos = 0.0;
		$fees      = 0.0;

		foreach ( $order->get_items() as $item ) {
			$productos += (float) $item->get_total();
		}

		// **Solo las negativas.** El redondeo del efectivo es una línea positiva y
		// no se prorratea: no se devuelve en una devolución parcial —son los $10
		// de un vuelto que no se dio— y con un descuento al lado desvirtuaría el
		// factor. `refund_fees()` ya se salta por su cuenta las líneas positivas.
		foreach ( $order->get_fees() as $fee ) {
			if ( (float) $fee->get_total() < 0 ) {
				$fees += (float) $fee->get_total();
			}
		}

		if ( $productos <= 0 || $fees >= 0 ) {
			return 1.0;
		}

		return max( 0.0, ( $productos + $fees ) / $productos );
	}

	/**
	 * Registra una devolución.
	 *
	 * @param array $args order_id, lines (item_id => cantidad), stock
	 *                    ('vuelve'|'merma'), destino, date, note.
	 * @return array|WP_Error Resumen.
	 */
	public static function create( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'order_id' => 0,
				'lines'    => array(),
				'stock'    => 'vuelve',
				'destino'  => 'cash',
				'date'     => '',
				'note'     => '',
				// A quién se le abona cuando el destino es `cuenta`. Vacío es el
				// cliente de la boleta que se devuelve, que es lo correcto para una
				// devolución suelta. **En un cambio no lo es**: quien se lleva la
				// mercadería y asume la deuda es el de la venta nueva, y pueden ser
				// dos personas distintas.
				'customer_id' => 0,
			)
		);

		$order = $args['order_id'] ? wc_get_order( (int) $args['order_id'] ) : null;

		if ( ! $order ) {
			return new WP_Error( 'mipos_no_order', __( 'Esa venta ya no existe.', 'mipos' ) );
		}

		if ( 'yes' !== $order->get_meta( '_mipos' ) ) {
			return new WP_Error( 'mipos_not_pos', __( 'Solo se pueden devolver ventas hechas en el POS.', 'mipos' ) );
		}

		if ( $order->has_status( array( 'cancelled', 'refunded' ) ) ) {
			return new WP_Error( 'mipos_void_order', __( 'Esa venta está anulada: no hay nada que devolver.', 'mipos' ) );
		}

		$destinos = self::destinations();

		if ( ! isset( $destinos[ $args['destino'] ] ) ) {
			return new WP_Error( 'mipos_bad_destino', __( 'Elige cómo le devuelves la plata.', 'mipos' ) );
		}

		$disponible = self::lines_left( $order );
		$factor     = self::discount_factor( $order );

		// Lo que queda por devolver de productos, a precio de lista, ANTES de esta
		// vuelta. Es contra esto que se reparte el descuento: repartirlo contra el
		// total original deja el último peso sin devolver para siempre.
		$por_devolver = 0.0;

		foreach ( $disponible as $mipos_pendiente ) {
			$por_devolver += $mipos_pendiente['precio'] * $mipos_pendiente['quedan'];
		}

		$line_items = array();
		$detalle    = array();
		$bruto      = 0.0;
		$costo      = 0.0;
		$unidades   = 0.0;

		foreach ( (array) $args['lines'] as $item_id => $cantidad ) {
			$item_id  = (int) $item_id;
			$cantidad = (float) wc_format_decimal( $cantidad );

			if ( $cantidad <= 0 || ! isset( $disponible[ $item_id ] ) ) {
				continue;
			}

			$linea = $disponible[ $item_id ];

			if ( $cantidad > $linea['quedan'] ) {
				return new WP_Error(
					'mipos_too_many',
					sprintf(
						/* translators: 1: producto, 2: cuántas quedan por devolver */
						__( 'De "%1$s" solo quedan %2$s por devolver.', 'mipos' ),
						$linea['nombre'],
						wc_stock_amount( $linea['quedan'] )
					)
				);
			}

			$item  = $order->get_item( $item_id );
			$monto = mipos_round( $linea['precio'] * $cantidad );

			$line_items[ $item_id ] = array(
				'qty'          => $cantidad,
				'refund_total' => $monto,
				'refund_tax'   => self::tax_share( $item, $cantidad ),
			);

			$detalle[] = array(
				'item_id'  => $item_id,
				'nombre'   => $linea['nombre'],
				'cantidad' => $cantidad,
				'monto'    => $monto,
				'costo'    => mipos_round( $linea['costo'] * $cantidad ),
			);

			$bruto    += $monto;
			$costo    += $linea['costo'] * $cantidad;
			$unidades += $cantidad;
		}

		if ( ! $detalle ) {
			return new WP_Error( 'mipos_nothing', __( 'Escribe cuántas unidades trae de vuelta.', 'mipos' ) );
		}

		// El descuento también se devuelve en su parte: la línea de descuento es
		// un `fee` del pedido y se devuelve el trozo que le toca a lo que vuelve.
		// Si no, el informe de productos quedaría con el descuento entero puesto
		// sobre unos productos que ya no están.
		$descuento = 0.0;

		if ( $factor < 1 ) {
			$descuento = self::refund_fees( $order, $bruto, $por_devolver, $line_items );
		}

		$devuelto = mipos_round( $bruto + $descuento );

		// El techo, y no es teórico: los trozos del descuento se redondean uno a
		// uno, así que la suma de varias vueltas puede pasarse del total por un
		// peso. WooCommerce rechaza la devolución ENTERA con "Invalid refund
		// amount", y para entonces el stock ya se movió y la venta quedó trabada:
		// tiene devoluciones, así que tampoco se puede anular ni corregir. Un peso
		// de menos es la respuesta correcta — es lo que de verdad queda.
		$queda_pedido = mipos_round( (float) $order->get_remaining_refund_amount() );

		if ( $devuelto > $queda_pedido ) {
			$devuelto = $queda_pedido;
		}

		// Cero sí vale: un producto regalado que vuelve no mueve plata, pero tiene
		// que volver a la repisa. Lo que no vale es negativo.
		if ( $devuelto < 0 ) {
			return new WP_Error( 'mipos_zero', __( 'Esa devolución no suma nada.', 'mipos' ) );
		}

		$cliente_id = (int) $args['customer_id'] ? (int) $args['customer_id'] : (int) $order->get_meta( '_mipos_customer_id' );

		// Rebajar la deuda se comprueba ANTES de tocar nada: una devolución a la
		// cuenta de quien no debe nada dejaría el saldo a favor, y ni el cupo ni
		// la columna "Debe" saben qué hacer con eso.
		if ( 'cuenta' === $args['destino'] ) {
			if ( ! $cliente_id ) {
				return new WP_Error( 'mipos_no_customer', __( 'Esta venta no tiene cliente, así que no hay cuenta que rebajar. Devuelve la plata por otro medio.', 'mipos' ) );
			}

			$saldo = MIPOS_Customers::balance( $cliente_id );

			if ( $saldo < $devuelto ) {
				return new WP_Error(
					'mipos_no_debt',
					sprintf(
						/* translators: 1: lo que se devuelve, 2: lo que debe */
						__( 'Se devuelven %1$s y el cliente debe %2$s: no se puede rebajar más de lo que debe. Devuélvele la diferencia en efectivo.', 'mipos' ),
						mipos_price_text( $devuelto ),
						mipos_price_text( $saldo )
					)
				);
			}
		}

		$fecha = MIPOS_Order::parse_date( $args['date'] );
		$nota  = sanitize_text_field( $args['note'] );

		// Lista blanca, y no "todo lo que no diga merma vuelve": con lo segundo un
		// valor raro repone en silencio mercadería que tenía que irse a pérdida, y
		// el stock queda diciendo que hay algo que no existe.
		if ( ! in_array( $args['stock'], array( 'vuelve', 'merma' ), true ) ) {
			return new WP_Error( 'mipos_bad_stock', __( 'Elige si la mercadería vuelve a la repisa o se perdió.', 'mipos' ) );
		}

		$vuelve = 'vuelve' === $args['stock'];

		$motivo = sprintf(
			/* translators: 1: destino de la plata, 2: quién la registró */
			__( 'Devolución (%1$s) registrada por %2$s.', 'mipos' ),
			$destinos[ $args['destino'] ],
			wp_get_current_user()->display_name
		);

		if ( '' !== $nota ) {
			$motivo .= ' ' . $nota;
		}

		$refund = wc_create_refund(
			array(
				'order_id'      => $order->get_id(),
				'amount'        => $devuelto,
				'reason'        => $motivo,
				'line_items'    => $line_items,
				// Que el stock vuelva lo decide quien atiende, mirando lo que
				// trajo el cliente. Lo hace WooCommerce, que además deja la nota
				// en el pedido y solo devuelve lo que de verdad se descontó.
				'restock_items' => $vuelve,
			)
		);

		if ( is_wp_error( $refund ) ) {
			return $refund;
		}

		// La devolución cuenta el día en que ocurrió, no el día en que se anota:
		// de eso vive todo el modelo. Los informes la buscan por ESTA fecha.
		if ( $fecha ) {
			$refund->set_date_created( $fecha->getTimestamp() );
		}

		$refund->update_meta_data( '_mipos_return_destino', $args['destino'] );
		$refund->update_meta_data( '_mipos_return_stock', $vuelve ? 'vuelve' : 'merma' );
		$refund->update_meta_data( '_mipos_return_cost', mipos_round( $costo ) );
		$refund->update_meta_data( '_mipos_return_units', $unidades );
		$refund->save();

		// Lo que no vuelve a la repisa es plata perdida, y se anota como merma
		// para que la ganancia del mes lo diga. Sin esto, devolver mercadería
		// rota saldría gratis en los informes.
		$merma = 0;

		if ( ! $vuelve && $costo > 0 ) {
			$merma = self::waste( $order, $refund, $detalle, $costo, $fecha );
		}

		if ( 'cuenta' === $args['destino'] ) {
			MIPOS_Ledger::return_credit(
				$cliente_id,
				$devuelto,
				$order->get_id(),
				sprintf(
					/* translators: número de la venta */
					__( 'Devolución de la venta #%s', 'mipos' ),
					$order->get_order_number()
				),
				$fecha ? $fecha->format( 'Y-m-d H:i:s' ) : ''
			);
		}

		$order->add_order_note(
			sprintf(
				/* translators: 1: monto, 2: destino, 3: qué pasó con el stock */
				__( 'Devolución de %1$s (%2$s). %3$s', 'mipos' ),
				mipos_price_text( $devuelto ),
				$destinos[ $args['destino'] ],
				$vuelve ? __( 'La mercadería vuelve a la repisa.', 'mipos' ) : __( 'La mercadería no vuelve: se anotó como merma.', 'mipos' )
			)
		);

		return array(
			'refund_id' => $refund->get_id(),
			'total'     => $devuelto,
			'bruto'     => mipos_round( $bruto ),
			'descuento' => mipos_round( $descuento ),
			'costo'     => mipos_round( $costo ),
			'unidades'  => $unidades,
			'destino'   => $args['destino'],
			'stock'     => $vuelve ? 'vuelve' : 'merma',
			'merma_id'  => $merma,
			'fecha'     => $fecha ? $fecha->format( 'Y-m-d' ) : wp_date( 'Y-m-d' ),
			'lineas'    => $detalle,
		);
	}

	/**
	 * El impuesto que le toca a lo que se devuelve de una línea.
	 *
	 * Esta tienda no cobra impuesto por separado, así que casi siempre devuelve
	 * un arreglo vacío. Se calcula igual porque el día que lo cobre, una
	 * devolución sin impuesto dejaría el pedido descuadrado y WooCommerce
	 * mostrando un neto que no existe.
	 *
	 * @param WC_Order_Item $item     Línea.
	 * @param float         $cantidad Unidades que se devuelven.
	 * @return array rate_id => monto.
	 */
	private static function tax_share( $item, $cantidad ) {
		$vendidas = (float) $item->get_quantity();

		if ( ! $vendidas || ! method_exists( $item, 'get_taxes' ) ) {
			return array();
		}

		$taxes = $item->get_taxes();
		$out   = array();

		foreach ( (array) $taxes['total'] as $rate_id => $monto ) {
			if ( (float) $monto ) {
				$out[ $rate_id ] = mipos_round( ( (float) $monto / $vendidas ) * $cantidad );
			}
		}

		return $out;
	}

	/**
	 * Devuelve la parte del descuento que le toca a lo que vuelve.
	 *
	 * Se mete en `$line_items` por referencia porque `wc_create_refund()` recibe
	 * productos y descuentos en el mismo arreglo.
	 *
	 * El reparto va contra lo que QUEDA por devolver, no contra el total de la
	 * venta. Con tres unidades de 3.333 y 1.000 de descuento, repartir contra el
	 * total da 333 tres veces —999— y el peso que falta no se devuelve nunca;
	 * contra lo pendiente, la última vuelta tiene el factor en 1 y se lleva el
	 * resto exacto.
	 *
	 * @param WC_Order $order      Pedido.
	 * @param float    $bruto      Lo que suman las líneas devueltas, a precio de lista.
	 * @param float    $pendiente  Lo que quedaba por devolver antes de esta vuelta.
	 * @param array    $line_items Lo que se le va a pasar a WooCommerce.
	 * @return float Negativo: es lo que se le resta a la devolución.
	 */
	private static function refund_fees( $order, $bruto, $pendiente, &$line_items ) {
		if ( $pendiente <= 0 ) {
			return 0.0;
		}

		$parte = min( 1.0, $bruto / $pendiente );
		$total = 0.0;

		foreach ( $order->get_fees() as $fee_id => $fee ) {
			$fee_total = (float) $fee->get_total();

			if ( $fee_total >= 0 ) {
				continue;
			}

			// Lo ya devuelto de esa línea, para no pasarse entre varias vueltas.
			$ya    = abs( (float) $order->get_total_refunded_for_item( $fee_id, 'fee' ) );
			$queda = max( 0.0, abs( $fee_total ) - $ya );

			// Las dos puntas se miden igual: lo que QUEDA del descuento por la parte
			// que se lleva esta vuelta de lo que QUEDA por devolver. Multiplicar el
			// descuento entero daba un total correcto y vueltas desparejas — 3.000,
			// 2.833 y 3.166 por tres unidades idénticas.
			$monto = min( $queda * $parte, $queda );

			if ( $monto <= 0 ) {
				continue;
			}

			$monto = mipos_round( $monto );

			$line_items[ $fee_id ] = array(
				'qty'          => 0,
				'refund_total' => -$monto,
			);

			$total -= $monto;
		}

		return $total;
	}

	/**
	 * Anota la merma de lo que no volvió a la repisa.
	 *
	 * @param WC_Order         $order   Pedido.
	 * @param WC_Order_Refund  $refund  Devolución.
	 * @param array            $detalle Líneas devueltas.
	 * @param float            $costo   Costo total de lo devuelto.
	 * @param DateTimeImmutable|null $fecha Día de la devolución.
	 * @return int Id del gasto, o 0.
	 */
	private static function waste( $order, $refund, $detalle, $costo, $fecha ) {
		$partes = array();

		foreach ( $detalle as $linea ) {
			$partes[] = sprintf( '%1$s × %2$s', wc_stock_amount( $linea['cantidad'] ), $linea['nombre'] );
		}

		$gasto = MIPOS_Expenses::save(
			array(
				'date'        => $fecha ? $fecha->format( 'Y-m-d' ) : wp_date( 'Y-m-d' ),
				'category'    => 'merma',
				'description' => sprintf(
					/* translators: 1: productos devueltos, 2: número de la venta */
					__( 'Devuelto en mal estado: %1$s (venta #%2$s)', 'mipos' ),
					implode( ', ', $partes ),
					$order->get_order_number()
				),
				'amount'      => mipos_round( $costo ),
				// Sin medio de pago: esto no movió plata, se perdió mercadería.
				'method'      => '',
				'source'      => MIPOS_Expenses::WASTE,
			)
		);

		return is_wp_error( $gasto ) ? 0 : (int) $gasto;
	}

	/**
	 * Cuánto se devolvió de cada venta, para una página entera de golpe.
	 *
	 * `WC_Order::get_total_refunded()` cuesta **una consulta por pedido**, y el
	 * listado de Ventas dibuja veinticinco filas. Así es una sola para todas.
	 *
	 * @param array $order_ids Ids de venta.
	 * @return array order_id => cuánto se devolvió.
	 */
	public static function refunded_by_order( $order_ids ) {
		$order_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $order_ids ) ) ) );

		if ( ! $order_ids ) {
			return array();
		}

		// `parent` con una LISTA solo funciona con HPOS, que es lo que usa esta
		// tienda: el almacén clásico castea el arreglo a entero y devolvería
		// cualquier cosa, o sea la columna "Devuelto" en blanco y sin avisar. Ahí
		// se pregunta pedido por pedido — más consultas, pero números ciertos.
		if ( ! self::hpos() ) {
			$out = array();

			foreach ( $order_ids as $order_id ) {
				$order = wc_get_order( $order_id );
				$monto = $order ? (float) $order->get_total_refunded() : 0.0;

				if ( $monto > 0 ) {
					$out[ $order_id ] = $monto;
				}
			}

			return $out;
		}

		$refunds = wc_get_orders(
			array(
				'limit'  => self::MAX,
				'type'   => 'shop_order_refund',
				'status' => 'any',
				'parent' => $order_ids,
			)
		);

		$out = array();

		foreach ( $refunds as $refund ) {
			$padre = (int) $refund->get_parent_id();

			if ( ! isset( $out[ $padre ] ) ) {
				$out[ $padre ] = 0.0;
			}

			$out[ $padre ] += (float) $refund->get_amount();
		}

		return $out;
	}

	/**
	 * Las devoluciones de un período, por SU fecha.
	 *
	 * @param string $from Desde Y-m-d.
	 * @param string $to   Hasta Y-m-d.
	 * @return array ids, total, neto, tax, cash, cuenta, otros, count, unidades,
	 *               costo y por_dia (total, neto, costo de cada día).
	 */
	public static function in_range( $from, $to ) {
		$timezone = wp_timezone();
		$start    = new DateTimeImmutable( $from . ' 00:00:00', $timezone );
		$end      = new DateTimeImmutable( $to . ' 23:59:59', $timezone );

		$refunds = wc_get_orders(
			array(
				'limit'        => self::MAX,
				'type'         => 'shop_order_refund',
				'status'       => 'any',
				'date_created' => $start->getTimestamp() . '...' . $end->getTimestamp(),
				'orderby'      => 'date',
				'order'        => 'ASC',
			)
		);

		$out = array(
			'ids'      => array(),
			'total'    => 0.0,
			'neto'     => 0.0,
			'tax'      => 0.0,
			'cash'     => 0.0,
			'cuenta'   => 0.0,
			'otros'    => 0.0,
			'count'    => 0,
			'unidades' => 0.0,
			'costo'    => 0.0,
			'por_dia'  => array(),
		);

		foreach ( $refunds as $refund ) {
			$creado = $refund->get_date_created();

			if ( ! $creado ) {
				continue;
			}

			// `get_amount()` viene en positivo: es lo que se devolvió. El impuesto
			// sí llega en negativo, como en cualquier línea de devolución.
			$monto   = (float) $refund->get_amount();
			$tax     = abs( (float) $refund->get_total_tax() );
			$costo   = (float) $refund->get_meta( '_mipos_return_cost' );
			$destino = (string) $refund->get_meta( '_mipos_return_destino' );
			$dia     = $creado->date_i18n( 'Y-m-d' );

			$out['ids'][]    = (int) $refund->get_id();
			$out['total']   += $monto;
			$out['tax']     += $tax;
			$out['neto']    += $monto - $tax;
			$out['count'] ++;
			$out['unidades'] += (float) $refund->get_meta( '_mipos_return_units' );
			$out['costo']   += $costo;

			if ( 'cuenta' === $destino ) {
				$out['cuenta'] += $monto;
			} elseif ( 'cash' === $destino || '' === $destino ) {
				// Sin marca es una devolución hecha desde WooCommerce: se asume
				// efectivo, que es lo que descuadra la caja si se ignora.
				$out['cash'] += $monto;
			} else {
				$out['otros'] += $monto;
			}

			if ( ! isset( $out['por_dia'][ $dia ] ) ) {
				$out['por_dia'][ $dia ] = array(
					'total' => 0.0,
					'neto'  => 0.0,
					'costo' => 0.0,
				);
			}

			$out['por_dia'][ $dia ]['total'] += $monto;
			$out['por_dia'][ $dia ]['neto']  += $monto - $tax;
			$out['por_dia'][ $dia ]['costo'] += $costo;
		}

		return $out;
	}

	/**
	 * Los ids de las devoluciones de un período. Una consulta.
	 *
	 * @param string $from Desde Y-m-d.
	 * @param string $to   Hasta Y-m-d.
	 * @return array
	 */
	public static function ids_in_range( $from, $to ) {
		$timezone = wp_timezone();
		$start    = new DateTimeImmutable( $from . ' 00:00:00', $timezone );
		$end      = new DateTimeImmutable( $to . ' 23:59:59', $timezone );

		$ids = wc_get_orders(
			array(
				'limit'        => self::MAX,
				'type'         => 'shop_order_refund',
				'status'       => 'any',
				'date_created' => $start->getTimestamp() . '...' . $end->getTimestamp(),
				'return'       => 'ids',
			)
		);

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Lo devuelto de cada producto, en UNA consulta.
	 *
	 * Todo viene en NEGATIVO —las líneas de una devolución guardan cantidad y
	 * total en negativo— así que quien lo consume solo tiene que sumar.
	 *
	 * El costo no sale de la línea de la devolución, que no lo trae: sale de la
	 * línea ORIGINAL, a la que WooCommerce deja apuntando con `_refunded_item_id`.
	 * Es el costo del día en que se vendió, que es justo el que hay que deshacer.
	 *
	 * @param array $ids Ids de las devoluciones.
	 * @return array product_id => nombre, unidades, monto, costo.
	 */
	public static function product_lines( $ids ) {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );

		if ( ! $ids ) {
			return array();
		}

		$items    = $wpdb->prefix . 'woocommerce_order_items';
		$itemmeta = $wpdb->prefix . 'woocommerce_order_itemmeta';
		$marcas   = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT
					COALESCE( NULLIF( vari.meta_value, '0' ), prod.meta_value ) AS product_id,
					MAX( oi.order_item_name ) AS nombre,
					SUM( qty.meta_value ) AS unidades,
					SUM( tot.meta_value ) AS monto,
					SUM( qty.meta_value * COALESCE( costo.meta_value, 0 ) ) AS costo
				FROM {$items} oi
				INNER JOIN {$itemmeta} prod
					ON prod.order_item_id = oi.order_item_id AND prod.meta_key = '_product_id'
				INNER JOIN {$itemmeta} qty
					ON qty.order_item_id = oi.order_item_id AND qty.meta_key = '_qty'
				LEFT JOIN {$itemmeta} tot
					ON tot.order_item_id = oi.order_item_id AND tot.meta_key = '_line_total'
				LEFT JOIN {$itemmeta} vari
					ON vari.order_item_id = oi.order_item_id AND vari.meta_key = '_variation_id'
				LEFT JOIN {$itemmeta} orig
					ON orig.order_item_id = oi.order_item_id AND orig.meta_key = '_refunded_item_id'
				LEFT JOIN {$itemmeta} costo
					ON costo.order_item_id = orig.meta_value AND costo.meta_key = '_mipos_unit_cost'
				WHERE oi.order_item_type = 'line_item' AND oi.order_id IN ( {$marcas} )
				GROUP BY product_id",
				$ids
			)
		);

		$out = array();

		foreach ( $rows as $row ) {
			$out[ (int) $row->product_id ] = array(
				'id'       => (int) $row->product_id,
				'nombre'   => $row->nombre,
				'unidades' => (float) $row->unidades,
				'monto'    => (float) $row->monto,
				'costo'    => (float) $row->costo,
			);
		}

		return $out;
	}

	/**
	 * La suma de las líneas `fee` —o sea el descuento— de un juego de pedidos.
	 *
	 * Nació para el informe de productos, que necesita el descuento **devuelto**
	 * de un período y por eso recibe ids de devoluciones. Desde 1.77.1 el resumen
	 * del cliente le pasa ids de **ventas**, para poder decir por qué la tabla de
	 * productos suma más que el total (trampa 40). La consulta es la misma y no
	 * mira el tipo de pedido: lo que cambia es qué se le pregunta.
	 *
	 * @param array $ids            Ids de pedido, sean ventas o devoluciones.
	 * @param bool  $solo_negativas Solo las líneas en negativo, para quien suma ventas.
	 * @return float Con el signo que tengan las líneas: negativo si son descuentos.
	 */
	public static function fees_returned( $ids, $solo_negativas = false ) {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );

		if ( ! $ids ) {
			return 0.0;
		}

		$items    = $wpdb->prefix . 'woocommerce_order_items';
		$itemmeta = $wpdb->prefix . 'woocommerce_order_itemmeta';
		$marcas   = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// **El signo depende de qué ids llegan**, y por eso el filtro es un
		// parámetro y no una condición fija. Medido en la base con una venta de
		// $500 de descuento devuelta a medias: la línea vale **−500 en la venta**
		// y **+250 en la devolución**, porque `wc_create_refund()` invierte el
		// signo (trampa 57). Filtrar negativas aquí dentro dejaría en cero el
		// ajuste de Productos vendidos, que pasa ids de devolución.
		//
		// Quien suma VENTAS sí lo necesita: desde 1.84.0 una venta en efectivo
		// puede traer una línea positiva de redondeo, y sumarla junto al descuento
		// da una cifra que no es ninguna de las dos.
		$filtro = $solo_negativas ? ' AND tot.meta_value < 0' : '';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT COALESCE( SUM( tot.meta_value ), 0 )
				FROM {$items} oi
				INNER JOIN {$itemmeta} tot
					ON tot.order_item_id = oi.order_item_id AND tot.meta_key = '_line_total'
				WHERE oi.order_item_type = 'fee' AND oi.order_id IN ( {$marcas} ){$filtro}",
				$ids
			)
		);

		return (float) $total;
	}


	/**
	 * A qué destino va la devolución de un cambio, según cómo se pague la venta.
	 *
	 * **Es la regla que hace cuadrar la caja**, y no es evidente: en un cambio no
	 * se mueve la plata de las dos operaciones, solo la diferencia. Registrarlas
	 * completas —que es lo correcto para el stock, la ganancia y los informes—
	 * solo cuadra si las dos van por el mismo sitio y se cancelan entre ellas.
	 *
	 * Con la devolución siempre en efectivo, un cambio pagado por transferencia
	 * dejaría el corte de caja pidiendo en el cajón una plata que nunca salió.
	 *
	 * @param string     $method Forma de pago de la venta nueva.
	 * @param array|null $partes Partes, si el pago va repartido.
	 * @return string Destino válido para `create()`.
	 */
	public static function exchange_destination( $method, $partes = null ) {
		// Con el pago repartido manda la parte fiada: es la única que puede
		// recibir lo devuelto sin dejar la plata en dos sitios a la vez. Quien
		// llama ya rechazó los repartos que no la llevan — `mixed_exchange()`.
		if ( is_array( $partes ) && $partes ) {
			return MIPOS_Order::credit_part( $partes ) > 0 ? 'cuenta' : 'cash';
		}

		$method = sanitize_key( (string) $method );

		// Fiar el cambio: la venta carga la cuenta del cliente y la devolución se
		// la rebaja, así que su deuda sube solo la diferencia.
		if ( 'fiado' === $method ) {
			return 'cuenta';
		}

		// **Se valida contra las formas de PAGO, no contra los destinos.** Los dos
		// conjuntos comparten cuatro claves y se diferencian justo en las dos que
		// importan: `fiado` es forma de pago y no destino, y `cuenta` es destino y
		// **no** forma de pago. Validando contra `destinations()`, un
		// `payment_method = 'cuenta'` se colaba tal cual y rebajaba la deuda del
		// cliente por lo devuelto mientras la venta quedaba marcada como cobrada.
		// Una lista blanca de salidas no sirve para validar una entrada.
		$pagos = mipos_payment_methods();

		unset( $pagos['fiado'] );

		return isset( $pagos[ $method ] ) ? $method : 'cash';
	}

	/**
	 * Por qué este reparto no sirve para un cambio, o cadena vacía.
	 *
	 * **Una devolución va a un solo sitio.** Con una parte fiada ese sitio es la
	 * cuenta del cliente y todo cuadra: la venta le carga su parte, la devolución
	 * se la rebaja y por el mostrador pasa solo la diferencia. Repartiendo entre
	 * efectivo y transferencia no hay un único destino al que mandar lo devuelto,
	 * y elegir uno a dedo deja el corte pidiendo en el cajón una plata que nunca
	 * salió — que es lo que la decisión 50 evita desde que existe el cambio.
	 *
	 * @param array|null $partes Partes, si el pago va repartido.
	 * @return string
	 */
	public static function mixed_exchange( $partes ) {
		if ( ! is_array( $partes ) || ! $partes ) {
			return '';
		}

		if ( MIPOS_Order::credit_part( $partes ) > 0 ) {
			return '';
		}

		return __( 'En un cambio, el pago repartido tiene que llevar una parte fiada: lo que trae de vuelta se le abona a su cuenta y no hay otro sitio donde ponerlo. Si no va nada fiado, cobra el cambio por un solo medio.', 'mipos' );
	}

	/**
	 * ¿Se puede devolver esto? Comprobación **de solo lectura**, para hacerla
	 * ANTES de crear nada.
	 *
	 * Un cambio son dos operaciones y tienen que ir las dos o ninguna. Todo lo que
	 * se puede saber **antes de que la venta exista** se pregunta acá, y recién
	 * después se crea: la venta que no existe, la que no es del POS, la que está
	 * anulada, una cantidad mayor de la que queda, un `stock` fuera de la lista y
	 * —cuando lo devuelto va a la cuenta— que la boleta vieja tenga cliente. Ese
	 * último era el disparador de la deuda fantasma: fallaba **después** de crear
	 * la venta fiada, y el cargo se quedaba en el libro.
	 *
	 * **Lo que a propósito NO se comprueba acá es el saldo.** `create()` exige que
	 * el cliente deba al menos lo que se le devuelve, y en un cambio fiado la
	 * venta nueva **es parte de esa deuda**: preguntarlo antes, con el saldo de
	 * este momento, rechazaría el caso normal de quien no debe nada, trae $2.000 y
	 * se lleva $5.000 fiado. Esa se queda donde la deuda nueva ya existe, con el
	 * deshacer de `MIPOS_Order::undo()` como red.
	 *
	 * @param int    $order_id    Venta que trae de vuelta.
	 * @param array  $lines       item_id => cantidad.
	 * @param string $stock       Qué se hace con lo devuelto.
	 * @param string $destino     A dónde va la plata.
	 * @param int    $customer_id Cliente de la venta NUEVA.
	 * @return array|WP_Error order, monto y lines limpias.
	 */
	public static function check_exchange( $order_id, $lines, $stock = 'vuelve', $destino = 'cash', $customer_id = 0 ) {
		// Un arreglo casteado a entero da 1, así que `order_id = [2147, 2148]`
		// terminaba pidiendo el pedido **#1**. Se rechaza en vez de adivinar.
		if ( ! is_scalar( $order_id ) ) {
			return new WP_Error( 'mipos_no_order', __( 'Esa boleta no existe.', 'mipos' ) );
		}

		if ( ! in_array( $stock, array( 'vuelve', 'merma' ), true ) ) {
			return new WP_Error( 'mipos_bad_stock', __( 'Elige si la mercadería vuelve a la repisa o se perdió.', 'mipos' ) );
		}

		$order = $order_id ? wc_get_order( (int) $order_id ) : null;

		if ( ! $order || 'shop_order' !== $order->get_type() ) {
			return new WP_Error( 'mipos_no_order', __( 'Esa boleta no existe.', 'mipos' ) );
		}

		if ( 'yes' !== $order->get_meta( '_mipos' ) ) {
			return new WP_Error( 'mipos_not_pos', __( 'Solo se pueden cambiar productos de ventas hechas en el POS.', 'mipos' ) );
		}

		if ( $order->has_status( array( 'cancelled', 'refunded' ) ) ) {
			return new WP_Error( 'mipos_void_order', __( 'Esa venta está anulada: no hay nada que cambiar.', 'mipos' ) );
		}

		$disponible = self::lines_left( $order );
		$factor     = self::discount_factor( $order );
		$limpias    = array();
		$monto      = 0.0;

		foreach ( (array) $lines as $item_id => $cantidad ) {
			// `wc_format_decimal()` devuelve un arreglo tal cual y castearlo da 1:
			// una cantidad malformada se convertía en una unidad que mueve plata y
			// stock. Lo que no es un número se rechaza, no se interpreta.
			if ( ! is_scalar( $cantidad ) ) {
				return new WP_Error( 'mipos_bad_qty', __( 'Alguna cantidad no es un número.', 'mipos' ) );
			}

			$item_id  = (int) $item_id;
			$cantidad = (float) wc_format_decimal( $cantidad );

			if ( $cantidad <= 0 || ! isset( $disponible[ $item_id ] ) ) {
				continue;
			}

			if ( $cantidad > $disponible[ $item_id ]['quedan'] ) {
				return new WP_Error(
					'mipos_too_many',
					sprintf(
						/* translators: 1: producto, 2: cuántas quedan por devolver */
						__( 'De %1$s quedan %2$s por devolver.', 'mipos' ),
						$disponible[ $item_id ]['nombre'],
						wc_stock_amount( $disponible[ $item_id ]['quedan'] )
					)
				);
			}

			$limpias[ $item_id ] = $cantidad;
			$monto              += $disponible[ $item_id ]['precio'] * $cantidad;
		}

		if ( ! $limpias ) {
			return new WP_Error( 'mipos_nothing', __( 'Marca qué trae de vuelta.', 'mipos' ) );
		}

		// **Una boleta fiada que todavía no se paga no se puede cambiar así.**
		// Devolver la mercadería tendría que borrar esa deuda, y cobrar la venta
		// nueva por otro medio deja la plata en dos sitios a la vez: haría falta
		// pago mixto —parte a la cuenta, parte en efectivo—, que el plugin no
		// tiene. Medido antes de cerrarlo: la tienda devolvía $5.970 en efectivo
		// de mercadería que nadie había pagado y la deuda seguía viva.
		//
		// El único caso que sí cuadra, y está medido, es la misma persona
		// llevándose lo nuevo también fiado: el abono a su cuenta salda la boleta
		// vieja y la venta nueva carga lo suyo.
		$suyo      = (int) $order->get_meta( '_mipos_customer_id' );
		$pendiente = 'yes' === $order->get_meta( '_mipos_credit' )
			? mipos_round( (float) $order->get_total() - (float) $order->get_meta( '_mipos_paid' ) )
			: 0.0;

		if ( $pendiente > 0 && ( 'cuenta' !== $destino || ! $suyo || $suyo !== (int) $customer_id ) ) {
			return new WP_Error(
				'mipos_credit_pending',
				sprintf(
					/* translators: lo que queda por pagar de esa boleta */
					__( 'Esa boleta está fiada y le quedan %s por pagar. Devuélvela primero desde Ventas eligiendo "Rebajar lo que debe", y después haz la venta nueva.', 'mipos' ),
					mipos_price_text( $pendiente )
				)
			);
		}

		return array(
			'order' => $order,
			'lines' => $limpias,
			// A lo que el cliente pagó de verdad: si la venta llevaba descuento, lo
			// que trae de vuelta vale su parte, no el precio de lista. Es el mismo
			// prorrateo que hace `create()`, acá solo para poder decir la cifra
			// antes de registrar nada.
			'monto' => mipos_round( $monto * $factor ),
		);
	}

	/**
	 * Registra la devolución que llega del formulario.
	 */
	public function handle() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;

		check_admin_referer( 'mipos_return_' . $order_id );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$crudas = isset( $_POST['cantidad'] ) && is_array( $_POST['cantidad'] ) ? wp_unslash( $_POST['cantidad'] ) : array();
		$lineas = array();

		foreach ( $crudas as $item_id => $cantidad ) {
			$lineas[ (int) $item_id ] = (float) wc_format_decimal( sanitize_text_field( $cantidad ) );
		}

		$resultado = self::create(
			array(
				'order_id' => $order_id,
				'lines'    => $lineas,
				'stock'    => isset( $_POST['stock'] ) ? sanitize_key( wp_unslash( $_POST['stock'] ) ) : 'vuelve',
				'destino'  => isset( $_POST['destino'] ) ? sanitize_key( wp_unslash( $_POST['destino'] ) ) : 'cash',
				'date'     => isset( $_POST['fecha'] ) ? sanitize_text_field( wp_unslash( $_POST['fecha'] ) ) : '',
				'note'     => isset( $_POST['nota'] ) ? sanitize_text_field( wp_unslash( $_POST['nota'] ) ) : '',
			)
		);

		$args = array( 'page' => 'mipos-ventas' );

		if ( is_wp_error( $resultado ) ) {
			$args['mipos_err'] = rawurlencode( $resultado->get_error_message() );
			// Se vuelve al mismo formulario, con lo que se estaba haciendo a la
			// vista: mandarlo al listado pelado obliga a empezar de nuevo.
			$args['devolver'] = $order_id;
		} else {
			$args['mipos_msg'] = 'return_done';
			$args['mipos_dev'] = $resultado['total'];
		}

		if ( ! empty( $_POST['mipos_modal'] ) ) {
			$args['mipos_modal'] = 1;
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) . '#venta-' . $order_id );
		exit;
	}
}
