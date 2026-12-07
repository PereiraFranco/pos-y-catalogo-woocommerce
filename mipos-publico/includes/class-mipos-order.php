<?php
/**
 * Creación de pedidos desde el POS.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Convierte el carrito del POS en un pedido real de WooCommerce.
 */
class MIPOS_Order {

	/**
	 * Lo que se guarda en `_payment_method` cuando el pago va repartido.
	 *
	 * **No está en `mipos_payment_methods()` y no debe estarlo.** Esa lista es la
	 * de formas de pago que se pueden ELEGIR —cada parte de un pago mixto es una
	 * de ellas—, y esto es un valor DERIVADO que solo escribe el plugin. Confundir
	 * los dos conjuntos es exactamente la trampa 69, que costó una deuda borrada
	 * y un vuelto ordenado sin que nadie pagara.
	 */
	const MIXED = 'mixto';

	/**
	 * La meta que marca de qué es cada línea de cargo del pedido.
	 *
	 * Por meta y no por el nombre: el nombre es traducible, y quien tenga que
	 * distinguir el redondeo de un descuento no puede depender de un texto.
	 */
	const FEE_TYPE = '_mipos_fee';

	/**
	 * Cuánto de un pedido es redondeo del efectivo.
	 *
	 * @param WC_Order $order Pedido.
	 * @return float
	 */
	public static function rounding_of( $order ) {
		$total = 0.0;

		foreach ( $order->get_fees() as $fee ) {
			if ( 'redondeo' === $fee->get_meta( self::FEE_TYPE ) ) {
				$total += (float) $fee->get_total();
			}
		}

		return mipos_round( $total );
	}

	/**
	 * Quita el redondeo de un pedido. **No recalcula ni guarda**: eso lo hace
	 * quien llama, que es el que sabe qué más va a tocar.
	 *
	 * @param WC_Order $order Pedido.
	 * @return bool Si había algo que quitar.
	 */
	public static function drop_rounding( $order ) {
		$habia = false;

		foreach ( $order->get_fees() as $id => $fee ) {
			if ( 'redondeo' === $fee->get_meta( self::FEE_TYPE ) ) {
				$order->remove_item( $id );
				$habia = true;
			}
		}

		return $habia;
	}

	/**
	 * Valida las partes de un pago repartido.
	 *
	 * Devuelve `null` cuando no viene ninguna —el camino de todos los días, con
	 * una sola forma de pago, no pasa por aquí—, un WP_Error cuando vienen mal, o
	 * la lista limpia.
	 *
	 * **La suma NO se comprueba acá**: el total de la venta no existe hasta que
	 * WooCommerce calcula el pedido, así que esa comprobación vive en `create()`,
	 * después de `calculate_totals()`. Acá se valida todo lo que sí se puede
	 * saber de antemano.
	 *
	 * @param mixed $raw Lo que llegó del POS.
	 * @return array|WP_Error|null
	 */
	public static function parse_payments( $raw ) {
		if ( ! is_array( $raw ) || ! $raw ) {
			return null;
		}

		$metodos = mipos_payment_methods();
		$partes  = array();
		$vistos  = array();

		foreach ( $raw as $parte ) {
			if ( ! is_array( $parte ) || ! isset( $parte['method'], $parte['amount'] ) ) {
				return new WP_Error( 'mipos_bad_payment', __( 'El pago repartido llegó mal armado.', 'mipos' ) );
			}

			// Escalares, y nada más. Un arreglo acá reventaría sanitize_key() con
			// un aviso de PHP y seguiría de largo con una clave vacía.
			if ( ! is_scalar( $parte['method'] ) || ! is_scalar( $parte['amount'] ) ) {
				return new WP_Error( 'mipos_bad_payment', __( 'El pago repartido llegó mal armado.', 'mipos' ) );
			}

			$metodo = sanitize_key( (string) $parte['method'] );
			$monto  = mipos_round( (float) wc_format_decimal( $parte['amount'] ) );

			if ( ! isset( $metodos[ $metodo ] ) ) {
				return new WP_Error( 'mipos_bad_method', __( 'Esa forma de pago no existe.', 'mipos' ) );
			}

			// Dos filas del mismo medio no aportan nada y sí confunden el corte:
			// "Efectivo $2.000 + Efectivo $3.000" son $5.000 en efectivo.
			if ( isset( $vistos[ $metodo ] ) ) {
				return new WP_Error(
					'mipos_dup_method',
					sprintf(
						/* translators: nombre de la forma de pago repetida */
						__( '%s está dos veces. Súmalas en una sola fila.', 'mipos' ),
						mipos_payment_method_short( $metodo )
					)
				);
			}

			if ( $monto <= 0 ) {
				return new WP_Error(
					'mipos_bad_amount',
					sprintf(
						/* translators: nombre de la forma de pago sin monto */
						__( 'Falta cuánto se paga con %s.', 'mipos' ),
						mipos_payment_method_short( $metodo )
					)
				);
			}

			$vistos[ $metodo ] = true;

			$partes[] = array(
				'method' => $metodo,
				'amount' => $monto,
			);
		}

		// Con una sola parte no hay nada que repartir. Y no se deja pasar en
		// silencio como venta normal: el POS manda `payment_method = mixto`, así
		// que caería en "esa forma de pago no existe" y el mensaje no diría nada.
		if ( count( $partes ) < 2 ) {
			return new WP_Error(
				'mipos_one_payment',
				__( 'Un pago repartido necesita al menos dos formas de pago.', 'mipos' )
			);
		}

		return $partes;
	}

	/**
	 * Las partes con que se pagó una venta, sea mixta o de un solo medio.
	 *
	 * **Éste es el único sitio desde donde se leen.** El corte, los reportes, la
	 * boleta y Productos vendidos pasan todos por acá, así que una venta vieja
	 * —sin `_mipos_pagos`— y una mixta se recorren igual y la cifra no se calcula
	 * de tres maneras distintas (trampa 68).
	 *
	 * @param WC_Order $order Pedido.
	 * @return array Lista de method, amount y label.
	 */
	public static function payments( $order ) {
		$crudo = $order->get_meta( '_mipos_pagos' );

		if ( is_string( $crudo ) && '' !== $crudo ) {
			$crudo = json_decode( $crudo, true );
		}

		if ( is_array( $crudo ) && $crudo ) {
			$partes = array();

			foreach ( $crudo as $parte ) {
				if ( ! is_array( $parte ) || ! isset( $parte['method'], $parte['amount'] ) ) {
					continue;
				}

				$metodo = sanitize_key( (string) $parte['method'] );

				$partes[] = array(
					'method' => $metodo,
					'amount' => mipos_round( (float) $parte['amount'] ),
					'label'  => mipos_payment_method_label( $metodo ),
				);
			}

			if ( $partes ) {
				return $partes;
			}
		}

		// Una venta de un solo medio es una lista de una parte: así quien lee no
		// tiene que preguntar de qué tipo es la venta.
		$metodo = str_replace( 'mipos_', '', (string) $order->get_payment_method() );
		$metodo = $metodo ? $metodo : 'otro';
		$label  = mipos_payment_methods();

		return array(
			array(
				'method' => $metodo,
				'amount' => mipos_round( (float) $order->get_total() ),
				'label'  => isset( $label[ $metodo ] ) ? $label[ $metodo ] : $order->get_payment_method_title(),
			),
		);
	}

	/**
	 * Si esta venta se pagó repartida.
	 *
	 * @param WC_Order $order Pedido.
	 * @return bool
	 */
	public static function is_mixed( $order ) {
		return 'mipos_' . self::MIXED === (string) $order->get_payment_method();
	}

	/**
	 * Cuánto de una venta quedó fiado.
	 *
	 * Para una venta fiada entera es el total; para una mixta, solo su parte
	 * fiada; para el resto, cero. Es lo que se le carga a la cuenta del cliente y
	 * lo que falta por pagar el día de la venta.
	 *
	 * @param array $partes Lo que devolvió `payments()` o `parse_payments()`.
	 * @return float
	 */
	public static function credit_part( $partes ) {
		return self::part_of( $partes, 'fiado' );
	}

	/**
	 * Cuánto de una venta se pagó con un medio concreto.
	 *
	 * @param array  $partes Lo que devolvió `payments()`.
	 * @param string $metodo Clave del método.
	 * @return float
	 */
	public static function part_of( $partes, $metodo ) {
		$suma = 0.0;

		foreach ( (array) $partes as $parte ) {
			if ( isset( $parte['method'], $parte['amount'] ) && $metodo === $parte['method'] ) {
				$suma += (float) $parte['amount'];
			}
		}

		return mipos_round( $suma );
	}

	/**
	 * El reparto con sus montos: "Efectivo $10.000 + Fiado $5.000".
	 *
	 * @param array $partes Partes ya validadas.
	 * @return string
	 */
	public static function payments_text( $partes ) {
		$trozos = array();

		foreach ( (array) $partes as $parte ) {
			$trozos[] = mipos_payment_method_short( $parte['method'] ) . ' ' . mipos_price_text( $parte['amount'] );
		}

		return implode( ' + ', $trozos );
	}

	/**
	 * El título que se guarda en el pedido: "Efectivo + Fiado".
	 *
	 * @param array $partes Partes ya validadas.
	 * @return string
	 */
	public static function mixed_title( $partes ) {
		$nombres = array();

		foreach ( (array) $partes as $parte ) {
			$nombres[] = mipos_payment_method_short( $parte['method'] );
		}

		return implode( ' + ', $nombres );
	}

	/**
	 * Crea la venta.
	 *
	 * @param array $args items, customer_id, payment_method, payments, discount, note, cash_received.
	 * @return WC_Order|WP_Error
	 */
	public static function create( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'items'          => array(),
				'customer_id'    => 0,
				'payment_method' => 'cash',
				'discount'       => 0,
				'note'           => '',
				'cash_received'  => 0,
				// Lo que el cliente trae de vuelta en un cambio, ya valorado. La
				// venta se registra ENTERA —el pedido vale lo que vale— y esto solo
				// decide **cuánto se le cobra en el mostrador**, que es lo que hay
				// que restarle a lo que entrega para calcular el vuelto. Sin esto,
				// una venta de $5.990 con $3.990 de cambio le daba $3.000 de vuelto
				// a quien pasó $5.000 por una diferencia de $2.000.
				'credit'         => 0,
				// Fecha de la venta. Vacía es hoy; sirve para anotar al día
				// siguiente una venta que se olvidó.
				'date'           => '',
				// Las partes de un pago repartido. Vacío es el camino de todos los
				// días: una sola forma de pago en `payment_method`.
				'payments'       => array(),
			)
		);

		$fecha_venta = self::parse_date( $args['date'] );

		if ( empty( $args['items'] ) ) {
			return new WP_Error( 'mipos_empty_cart', __( 'El carrito está vacío.', 'mipos' ) );
		}

		// **La forma de pago tiene que ser una de las que existen.** Hasta 1.79.0
		// esto solo ensuciaba una etiqueta; con el cambio de producto pasó a ser
		// una palanca de plata, porque ese valor elige a dónde va la devolución.
		// Medido: con `payment_method = 'cuenta'` la venta salía cobrada, la deuda
		// del cliente bajaba $3.980 y el POS mandaba entregar $780 de vuelto sin
		// que nadie pagara nada.
		$partes = self::parse_payments( $args['payments'] );

		if ( is_wp_error( $partes ) ) {
			return $partes;
		}

		// Con partes válidas la forma de pago guardada es `mixto`, que es derivado
		// y no se elige. Sin ellas se exige que lo elegido exista: un
		// `payment_method = 'mixto'` suelto, sin partes, cae acá y se rechaza.
		if ( ! $partes && ! isset( mipos_payment_methods()[ $args['payment_method'] ] ) ) {
			return new WP_Error( 'mipos_bad_method', __( 'Esa forma de pago no existe.', 'mipos' ) );
		}

		$is_credit = $partes ? self::credit_part( $partes ) > 0 : ( 'fiado' === $args['payment_method'] );
		$customer  = $args['customer_id'] ? MIPOS_Customers::get( (int) $args['customer_id'] ) : null;

		if ( $is_credit && ! $customer ) {
			return new WP_Error( 'mipos_no_customer', __( 'Selecciona un cliente para vender fiado.', 'mipos' ) );
		}

		// Validación previa de productos y stock.
		$lines = array();

		foreach ( $args['items'] as $item ) {
			$product_id = isset( $item['product_id'] ) ? (int) $item['product_id'] : 0;
			$qty        = isset( $item['qty'] ) ? (float) $item['qty'] : 0;
			$product    = $product_id ? wc_get_product( $product_id ) : null;

			// Cobro libre: una línea escrita a mano, sin producto del catálogo.
			//
			// La bandera se exige explícita en vez de deducirla de un
			// product_id vacío: el rechazo de más abajo es la red que atrapa
			// los carritos viejos que apuntan a productos borrados, y si el
			// servidor adivinara "esto es libre" esa red se caería para todos.
			if ( ! empty( $item['libre'] ) ) {
				$nombre = isset( $item['name'] ) ? sanitize_text_field( wp_unslash( $item['name'] ) ) : '';

				if ( '' === $nombre ) {
					return new WP_Error(
						'mipos_libre_sin_nombre',
						__( 'El cobro libre necesita un nombre.', 'mipos' )
					);
				}

				if ( $qty <= 0 ) {
					return new WP_Error(
						'mipos_bad_qty',
						sprintf(
							/* translators: nombre del cobro libre */
							__( 'Cantidad inválida para %s.', 'mipos' ),
							$nombre
						)
					);
				}

				$precio_libre = isset( $item['price'] ) ? (float) wc_format_decimal( $item['price'] ) : 0.0;
				$costo_libre  = isset( $item['cost'] ) ? (float) wc_format_decimal( $item['cost'] ) : 0.0;

				// Ni el precio ni el costo pueden ser negativos. `wc_format_decimal()`
				// no mira el signo, y una línea en negativo es plata que sale del
				// total de la venta —y del corte— sin que nada la explique.
				if ( $precio_libre < 0 || $costo_libre < 0 ) {
					return new WP_Error(
						'mipos_precio_negativo',
						sprintf(
							/* translators: nombre del cobro libre */
							__( 'El precio de %s no puede ser negativo.', 'mipos' ),
							$nombre
						)
					);
				}

				$lines[] = array(
					'libre'   => true,
					'product' => null,
					'name'    => $nombre,
					'qty'     => $qty,
					'price'   => $precio_libre,
					'cost'    => $costo_libre,
				);

				continue;
			}

			if ( ! $product || ! $product->exists() ) {
				return new WP_Error(
					'mipos_bad_product',
					sprintf(
						/* translators: product id */
						__( 'El producto #%d ya no existe.', 'mipos' ),
						$product_id
					)
				);
			}

			if ( $qty <= 0 ) {
				return new WP_Error(
					'mipos_bad_qty',
					sprintf(
						/* translators: product name */
						__( 'Cantidad inválida para %s.', 'mipos' ),
						$product->get_name()
					)
				);
			}

			$allow_oversell = apply_filters( 'mipos_allow_oversell', false, $product );

			if ( ! $allow_oversell && $product->managing_stock() && ! $product->backorders_allowed() && ! $product->has_enough_stock( $qty ) ) {
				return new WP_Error(
					'mipos_no_stock',
					sprintf(
						/* translators: 1: product name, 2: available stock */
						__( 'Stock insuficiente de %1$s: quedan %2$s.', 'mipos' ),
						$product->get_name(),
						wc_stock_amount( $product->get_stock_quantity() )
					)
				);
			}

			// El precio se puede cambiar en el carrito —para eso está la celda—,
			// pero no darlo vuelta: lo mismo que en el cobro libre.
			$precio_linea = ( isset( $item['price'] ) && '' !== $item['price'] )
				? (float) wc_format_decimal( $item['price'] )
				: null;

			if ( null !== $precio_linea && $precio_linea < 0 ) {
				return new WP_Error(
					'mipos_precio_negativo',
					sprintf(
						/* translators: nombre del producto */
						__( 'El precio de %s no puede ser negativo.', 'mipos' ),
						$product->get_name()
					)
				);
			}

			$lines[] = array(
				'product' => $product,
				'qty'     => $qty,
				'price'   => $precio_linea,
			);
		}

		$order = wc_create_order(
			array(
				'created_via' => 'mipos',
				'status'      => 'pending',
			)
		);

		if ( is_wp_error( $order ) ) {
			return $order;
		}

		foreach ( $lines as $line ) {
			// El cobro libre se arma a mano, como las ventas históricas
			// (ver MIPOS_History_Orders::create_order): un WC_Order_Item_Product
			// sin producto asociado. Conserva cantidad y precio unitario, entra
			// en get_items() y por eso cuenta en los reportes, que ya agrupan
			// las líneas sin producto por md5 del nombre.
			//
			// El costo se escribe ACÁ y no en el bucle de más abajo, porque
			// aquel pregunta por el producto y esta línea no tiene. La
			// invariante es: toda línea sin producto trae su _mipos_unit_cost
			// puesto desde su construcción, o sale con 100% de margen.
			if ( ! empty( $line['libre'] ) ) {
				$total_linea = $line['price'] * $line['qty'];
				$suelto      = new WC_Order_Item_Product();

				$suelto->set_name( $line['name'] );
				$suelto->set_quantity( $line['qty'] );
				$suelto->set_subtotal( $total_linea );
				$suelto->set_total( $total_linea );
				$suelto->add_meta_data( '_mipos_unit_cost', $line['cost'], true );
				$suelto->add_meta_data( '_mipos_libre', 'yes', true );

				$order->add_item( $suelto );

				continue;
			}

			$product = $line['product'];
			$qty     = $line['qty'];
			$extra   = array();

			if ( null !== $line['price'] ) {
				$unit_ex = (float) wc_get_price_excluding_tax( $product, array( 'price' => $line['price'] ) );
				$extra   = array(
					'subtotal' => $unit_ex * $qty,
					'total'    => $unit_ex * $qty,
				);
			}

			$item_id = $order->add_product( $product, $qty, $extra );

			if ( ! $item_id ) {
				$order->delete( true );
				return new WP_Error(
					'mipos_add_item_failed',
					sprintf(
						/* translators: product name */
						__( 'No se pudo agregar %s al pedido.', 'mipos' ),
						$product->get_name()
					)
				);
			}
		}

		$discount = (float) wc_format_decimal( $args['discount'] );

		if ( $discount > 0 ) {
			$fee = new WC_Order_Item_Fee();
			$fee->set_name( __( 'Descuento', 'mipos' ) );
			$fee->set_amount( -$discount );
			$fee->set_total( -$discount );
			$fee->set_tax_status( 'none' );
			$order->add_item( $fee );
		}

		if ( $customer ) {
			// Sin `set_customer_id()` ni correo de facturación, a propósito: en
			// la demo pública el visitante escribe el correo del cliente, y con
			// él puesto cada venta haría que WooCommerce le mande un correo real
			// a esa dirección. Un formulario abierto que manda correos a quien
			// uno quiera es un servicio de spam gratis.

			$parts = explode( ' ', $customer->name, 2 );
			$order->set_billing_first_name( $parts[0] );
			$order->set_billing_last_name( isset( $parts[1] ) ? $parts[1] : '' );

			if ( $customer->phone ) {
				$order->set_billing_phone( $customer->phone );
			}

			if ( $customer->address ) {
				$order->set_billing_address_1( $customer->address );
			}

			$order->update_meta_data( '_mipos_customer_id', (int) $customer->id );
		}

		// La fecha se pone antes de calcular totales y de cambiar de estado:
		// así la venta cae en el día correcto para Reportes y el corte de caja,
		// que consultan por `date_created`.
		if ( $fecha_venta ) {
			$order->set_date_created( $fecha_venta->getTimestamp() );
			$order->update_meta_data( '_mipos_fecha_manual', 'yes' );
		}

		$order->update_meta_data( '_mipos', 'yes' );
		$order->update_meta_data( '_mipos_seller_id', get_current_user_id() );
		if ( $partes ) {
			$order->set_payment_method( 'mipos_' . self::MIXED );
			$order->set_payment_method_title( self::mixed_title( $partes ) );
			$order->update_meta_data( '_mipos_pagos', wp_json_encode( $partes ) );
		} else {
			$order->set_payment_method( 'mipos_' . sanitize_key( $args['payment_method'] ) );
			$order->set_payment_method_title( mipos_payment_method_label( $args['payment_method'] ) );
		}

		if ( $args['note'] ) {
			$order->set_customer_note( sanitize_textarea_field( $args['note'] ) );
		}

		$order->calculate_totals( true );

		// **El redondeo del efectivo.** Lo que se cobra en el mostrador sube al
		// múltiplo elegido y ese peso entra como una línea más de la venta, para
		// que la boleta diga lo que se cobró y el cajón cuadre con el corte sin
		// tocar el corte.
		//
		// Solo cuando la venta entera se paga en efectivo: sin partes y sin fiado.
		// En un pago repartido los montos los escribe él y la suma se comprueba
		// contra el total **al peso** unas líneas más abajo, así que redondear ahí
		// obligaría al navegador a acertar exactamente la misma cifra que el
		// servidor o la venta se rechazaría con un mensaje que no explica nada.
		//
		// Y sobre lo que se COBRA, no sobre el total: en un cambio de producto hay
		// que restarle antes lo que el cliente trae de vuelta, que es lo que hace
		// que quede redondo lo que de verdad pasa por el mostrador.
		if ( ! $partes && 'cash' === $args['payment_method'] ) {
			$ajuste = mipos_cash_rounding(
				mipos_round( (float) $order->get_total() - (float) $args['credit'] )
			);

			if ( $ajuste > 0 ) {
				$fee = new WC_Order_Item_Fee();
				$fee->set_name( __( 'Redondeo', 'mipos' ) );
				$fee->set_amount( $ajuste );
				$fee->set_total( $ajuste );
				$fee->set_tax_status( 'none' );
				$fee->add_meta_data( self::FEE_TYPE, 'redondeo', true );
				$order->add_item( $fee );

				// Otra vez, porque el total lo pone WooCommerce y no yo.
				$order->calculate_totals( true );
			}
		}

		$total = mipos_round( (float) $order->get_total() );

		// **Las partes tienen que sumar el total, al peso.** Recién acá se puede
		// comprobar: hasta que WooCommerce no calcula el pedido no hay total
		// contra el cual sumar. Y tiene que ser exacto, no aproximado: la
		// diferencia iría a parar al corte como efectivo que no está en el cajón.
		if ( $partes ) {
			$suma = 0.0;

			foreach ( $partes as $parte ) {
				$suma += $parte['amount'];
			}

			if ( mipos_round( $suma ) !== $total ) {
				$order->delete( true );

				return new WP_Error(
					'mipos_payments_mismatch',
					sprintf(
						/* translators: 1: suma de las partes, 2: total de la venta */
						__( 'Lo repartido suma %1$s y la venta es de %2$s.', 'mipos' ),
						mipos_price_text( mipos_round( $suma ) ),
						mipos_price_text( $total )
					)
				);
			}
		}

		// Lo que queda a la cuenta del cliente: el total en una venta fiada entera,
		// solo su parte en una mixta.
		$fiado_monto = $partes ? self::credit_part( $partes ) : ( $is_credit ? $total : 0.0 );

		// El cupo se revisa recién aquí, cuando ya se conoce el total. Y se revisa
		// contra lo que de verdad se le va a cargar: en una venta mixta, pedirle
		// cupo por el total sería negarle una compra que sí puede pagar.
		if ( $is_credit ) {
			$can = MIPOS_Customers::can_charge( $customer, $fiado_monto );

			if ( is_wp_error( $can ) ) {
				$order->delete( true );
				return $can;
			}
		}

		// Guarda el costo unitario del momento en cada línea, para reportes futuros.
		//
		// El `if ( $product )` deja fuera a propósito las líneas del cobro
		// libre, que no tienen producto: esas ya traen su costo escrito desde
		// que se construyeron, más arriba. Si algún día aparece otro tipo de
		// línea sin producto, tiene que traer su _mipos_unit_cost puesto o
		// aparecerá con costo 0, o sea 100% de margen, en todos los reportes.
		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();

			if ( $product ) {
				$item->add_meta_data( '_mipos_unit_cost', mipos_get_product_cost( $product ), true );

				// La garantía se COPIA en la línea, no se lee del producto
				// después: si mañana le cambias los meses, esta venta tiene que
				// seguir diciendo lo que prometiste hoy. Mismo criterio que el
				// costo de arriba.
				$garantia = mipos_get_product_warranty( $product );

				if ( $garantia > 0 ) {
					$item->add_meta_data( '_mipos_warranty_months', $garantia, true );
				}

				$item->save();
			}
		}

		// **Cuánto de esta venta se paga en efectivo**, que es contra lo que se
		// calcula el vuelto. En una venta mixta es su parte; en una normal, lo que
		// hay que pagar —el total menos lo que trae de vuelta en un cambio, que
		// son dos cifras distintas—; y en cualquier otra forma de pago, nada.
		//
		// Ese último caso es nuevo y arregla algo viejo: la casilla "Paga con" se
		// esconde al elegir transferencia pero **no se vacía**, así que lo escrito
		// para la venta anterior se guardaba igual y la boleta imprimía un vuelto
		// que nadie entregó.
		$efectivo = $partes
			? self::part_of( $partes, 'cash' )
			: ( 'cash' === $args['payment_method'] ? mipos_round( max( 0.0, $total - (float) $args['credit'] ) ) : 0.0 );

		$cash_received = (float) wc_format_decimal( $args['cash_received'] );

		if ( $efectivo > 0 && $cash_received > 0 ) {
			$order->update_meta_data( '_mipos_cash_received', $cash_received );
			$order->update_meta_data( '_mipos_change', mipos_round( max( 0, $cash_received - $efectivo ) ) );
		}

		// Lo pagado es el total menos lo que quedó a la cuenta. Para una venta
		// fiada entera da 0 y para una pagada da el total, que es lo de siempre;
		// una mixta cae en medio, y de esta cifra cuelga TODO lo que ya existía
		// —lo que falta por pagar, el reparto de los abonos, la ficha del cliente,
		// la hoja de cobranza— sin tocar una línea de ello.
		$pagado = mipos_round( $total - $fiado_monto );

		$order->update_meta_data( '_mipos_paid', $pagado );

		if ( $is_credit ) {
			$order->update_meta_data( '_mipos_credit', 'yes' );
			// Lo que pagó EN EL MOSTRADOR, que no es lo mismo que un abono
			// posterior. Sin esta marca, una venta mixta nace con "abonos" a los
			// ojos de Ventas y no se dejaría corregir desde el primer día.
			$order->update_meta_data( '_mipos_paid_at_sale', $pagado );
			$order->save();
			$order->update_status( 'on-hold', __( 'Venta fiada desde el POS.', 'mipos' ) );

			MIPOS_Ledger::charge(
				$customer->id,
				$fiado_monto,
				$order->get_id(),
				$partes
					? sprintf(
						/* translators: order number */
						__( 'Parte fiada de la venta #%s', 'mipos' ),
						$order->get_order_number()
					)
					: sprintf(
						/* translators: order number */
						__( 'Venta fiada #%s', 'mipos' ),
						$order->get_order_number()
					),
				$fecha_venta ? $fecha_venta->format( 'Y-m-d H:i:s' ) : ''
			);
		} else {
			$order->save();
			$order->payment_complete();

			if ( ! $order->has_status( 'completed' ) ) {
				$order->update_status( 'completed', __( 'Venta pagada en el POS.', 'mipos' ) );
			}
		}

		$order->add_order_note(
			sprintf(
				/* translators: 1: payment method, 2: user who made the sale */
				__( 'Venta registrada en el POS (%1$s) por %2$s.', 'mipos' ),
				// En una mixta, el reparto con sus montos: es lo que hay que poder
				// leer después para saber qué entró por dónde.
				$partes ? self::payments_text( $partes ) : mipos_payment_method_label( $args['payment_method'] ),
				wp_get_current_user()->display_name
			)
		);

		do_action( 'mipos_sale_created', $order, $args );

		return $order;
	}

	/**
	 * Las garantías de una tanda de pedidos, en UNA consulta.
	 *
	 * Igual que `MIPOS_Ledger::products_by_order()`: cargar los pedidos para
	 * leerles las líneas cuesta una consulta por pedido (trampa 29), y esto lo
	 * pinta un listado de 25 filas.
	 *
	 * @param array $order_ids Ids de pedido.
	 * @return array order_id => array de array( nombre, meses ).
	 */
	public static function warranties_by_order( $order_ids ) {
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
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT oi.order_id, oi.order_item_name AS nombre, oim.meta_value AS meses
				FROM {$items} oi
				INNER JOIN {$itemmeta} oim
					ON oim.order_item_id = oi.order_item_id AND oim.meta_key = '_mipos_warranty_months'
				WHERE oi.order_item_type = 'line_item' AND oi.order_id IN ( {$marcas} )
				ORDER BY oi.order_id ASC, oi.order_item_id ASC",
				$order_ids
			)
		);

		$out = array();

		foreach ( $rows as $row ) {
			$meses = (int) $row->meses;

			if ( $meses > 0 ) {
				$out[ (int) $row->order_id ][] = array(
					'nombre' => $row->nombre,
					'meses'  => $meses,
				);
			}
		}

		return $out;
	}

	/**
	 * Convierte la fecha que manda el POS en un objeto, o null si no sirve.
	 *
	 * Se acepta solo AAAA-MM-DD y **no se admiten fechas futuras**: fechar una
	 * venta hacia adelante la escondería del corte de hoy sin que nadie lo
	 * note. La hora es la de ahora, para que el orden dentro del día tenga
	 * sentido; si el día es otro, va al final de esa jornada.
	 *
	 * @param string $date AAAA-MM-DD.
	 * @return DateTimeImmutable|null
	 */
	public static function parse_date( $date ) {
		$date = trim( (string) $date );

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return null;
		}

		$timezone = wp_timezone();
		$hoy      = wp_date( 'Y-m-d' );

		if ( $date >= $hoy ) {
			return null;
		}

		$fecha = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $date . ' 23:59:00', $timezone );

		return $fecha ? $fecha : null;
	}


	/**
	 * Deshace una venta **recién creada**, entera.
	 *
	 * Existe por un fallo medido: el cambio de producto creaba la venta, la
	 * devolución fallaba, y el deshacer solo reponía el stock y borraba el
	 * pedido. El **cargo del fiado** se quedaba en el libro apuntando a un
	 * pedido que ya no existe — deuda fantasma de un cliente real, sumando en la
	 * columna "Debe", en la hoja de cobranza y en el corte, **sin ninguna
	 * pantalla que pueda quitarla**, porque Ventas trabaja desde el pedido.
	 *
	 * La regla que deja escrita: **borrar el pedido no deshace lo que el pedido
	 * escribió fuera de sí mismo.** Hoy son tres cosas —el stock, el cargo del
	 * libro y la cotización que quedó marcada como vendida— y por eso esto es un
	 * método y no tres líneas sueltas en quien llama: la próxima vez que algo se
	 * cuelgue de `mipos_sale_created` se deshace **acá**, en el mismo sitio, y no
	 * en el que se acuerde.
	 *
	 * Solo para una venta recién creada que nadie más tocó. Para anular una venta
	 * vieja está la pantalla de Ventas, que la deja en "anulada" en vez de
	 * borrarla: una venta que existió tiene que poder encontrarse después.
	 *
	 * @param WC_Order $order Venta a deshacer.
	 */
	public static function undo( $order ) {
		if ( ! $order ) {
			return;
		}

		$order_id = $order->get_id();

		// 1. El stock. WooCommerce no lo repone al borrar un pedido.
		wc_maybe_increase_stock_levels( $order_id );

		// 2. El cargo del fiado, si la venta lo escribió. Es la misma llamada que
		// hace Ventas al anular.
		MIPOS_Ledger::delete_charge( $order_id );

		// 3. La cotización que `mipos_sale_created` marcó como vendida: vuelve a
		// estar abierta, o quedaría cerrada por una venta que no existe.
		$quote_id = (int) $order->get_meta( '_mipos_quote_id' );

		if ( $quote_id ) {
			MIPOS_Quotes::set_status( $quote_id, 'abierta' );
		}

		// 4. Y el punto de extensión simétrico del de la creación: lo que se
		// cuelgue de `mipos_sale_created` tiene dónde deshacerse.
		do_action( 'mipos_sale_undone', $order );

		$order->delete( true );
	}

	/**
	 * Datos del pedido para la respuesta de la API y el recibo.
	 *
	 * @param WC_Order $order Pedido.
	 * @return array
	 */
	public static function to_array( $order ) {
		$items = array();

		foreach ( $order->get_items() as $item ) {
			$items[] = array(
				'name'  => $item->get_name(),
				'qty'   => $item->get_quantity(),
				'total' => (float) $item->get_total(),
			);
		}

		$customer_id = (int) $order->get_meta( '_mipos_customer_id' );
		$customer    = $customer_id ? MIPOS_Customers::get( $customer_id ) : null;

		return array(
			'id'             => $order->get_id(),
			'number'         => $order->get_order_number(),
			'total'          => (float) $order->get_total(),
			'items'          => $items,
			'payment_title'  => $order->get_payment_method_title(),
			// El reparto, para que la venta recién hecha pueda enseñarlo sin
			// volver a pedirle nada al servidor.
			'payments'       => self::payments( $order ),
			'is_credit'      => 'yes' === $order->get_meta( '_mipos_credit' ),
			// Lo que quedó a la cuenta: en una mixta no es el total.
			'credit_amount'  => mipos_round( (float) $order->get_total() - (float) $order->get_meta( '_mipos_paid' ) ),
			'change'         => (float) $order->get_meta( '_mipos_change' ),
			'cash_received'  => (float) $order->get_meta( '_mipos_cash_received' ),
			'customer'       => $customer ? $customer->name : '',
			'customer_balance' => $customer ? MIPOS_Customers::balance( $customer->id ) : 0,
			'date'           => $order->get_date_created() ? $order->get_date_created()->date_i18n( 'd/m/Y H:i' ) : '',
			'edit_url'       => $order->get_edit_order_url(),
			'receipt_url'    => MIPOS_Receipt::url( $order->get_id() ),
		);
	}
}
