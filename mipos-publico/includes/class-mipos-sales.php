<?php
/**
 * Pantalla de ventas: ver lo vendido y corregir lo que se registró mal.
 *
 * El caso que la motiva es concreto: se cobró una venta como pagada y en
 * realidad era fiada. Hasta ahora el único camino era el editor de pedidos de
 * WooCommerce, que no sabe nada de la cuenta del cliente y por lo tanto dejaba
 * la deuda sin anotar.
 *
 * Lo que se puede cambiar es a propósito poco: forma de pago, cliente, fecha y
 * nota, más anular. **No se editan productos ni cantidades**: eso recalcularía
 * costos y stock y es otra pantalla entera. Para eso está WooCommerce.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Listado y corrección de ventas.
 */
class MIPOS_Sales {

	/**
	 * Cuántas ventas por página.
	 */
	const POR_PAGINA = 25;

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_post_mipos_edit_sale', array( $this, 'handle_edit' ) );
		add_action( 'admin_post_mipos_sales_csv', array( $this, 'export_csv' ) );
		add_action( 'admin_post_mipos_void_sale', array( $this, 'handle_void' ) );
	}

	/**
	 * Estados que se listan por omisión.
	 *
	 * Los tres que cuentan en los reportes más los dos que dicen "esto ya no
	 * cuenta", porque una venta anulada hay que poder encontrarla después.
	 *
	 * @return array
	 */
	public static function listed_statuses() {
		return array_merge( MIPOS_Reports::counted_statuses(), array( 'cancelled', 'refunded' ) );
	}


	/**
	 * Tope de ventas que puede traer una búsqueda antes de cruzarla con las
	 * fechas. Con más que esto, lo que hace falta es escribir mejor el término.
	 */
	const MAX_BUSQUEDA = 500;

	/**
	 * A qué ventas puede referirse lo que se escribió en el buscador.
	 *
	 * Tres caminos, y se **suman**: uno escribe "3990" pensando en el número de
	 * la boleta y otro pensando en el precio, y "cable" es un producto pero
	 * también podría ser el apodo de un cliente. Preguntar por los tres sale más
	 * barato que hacer elegir.
	 *
	 * - **El número**: solo si el término **entero** es un número, quitándole el
	 *   `#` y los espacios. Sacar los dígitos de cualquier término era peor que
	 *   inútil: "Cable 3.5" pedía la boleta **#35**, que existe y es un detergente
	 *   de agosto, y salía en la lista con sus botones de Corregir y Anular al
	 *   lado. Con 10.500 pedidos en la tienda, casi cualquier número de dos a
	 *   cuatro cifras acierta en una venta que no tiene nada que ver.
	 * - **El cliente**: por la tabla del plugin, que es la que busca por nombre,
	 *   teléfono, RUT y correo de una sola vez. **No busca por el nombre de
	 *   facturación** del pedido: en las ventas del POS ese nombre sale del mismo
	 *   cliente, así que no añade nada, y en las de la tienda online vive en una
	 *   tabla distinta según el almacén de pedidos — una consulta que funcionaría
	 *   con HPOS y no sin él.
	 * - **El producto**: por el nombre guardado EN LA LÍNEA del pedido, no por el
	 *   catálogo de hoy. Es lo correcto y además lo único que funciona: si el
	 *   producto se renombró o se borró, la venta sigue diciendo lo que se
	 *   vendió. `woocommerce_order_items` existe con HPOS y sin él.
	 *
	 * @param string $term Lo que se escribió.
	 * @return array Ids de pedido, sin repetir.
	 */
	public static function search_ids( $term ) {
		global $wpdb;

		$term = trim( (string) $term );

		if ( '' === $term ) {
			return array();
		}

		$ids    = array();
		$numero = str_replace( array( '#', ' ', "\t" ), '', $term );

		if ( ctype_digit( $numero ) && (int) $numero > 0 ) {
			$ids[] = (int) $numero;
		}

		$clientes = MIPOS_Customers::search( $term, array( 'limit' => 200 ) );

		if ( $clientes ) {
			$suyos = wc_get_orders(
				array(
					'limit'      => self::MAX_BUSQUEDA,
					'type'       => 'shop_order',
					'status'     => self::listed_statuses(),
					'return'     => 'ids',
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'     => '_mipos_customer_id',
							'value'   => wp_list_pluck( $clientes, 'id' ),
							'compare' => 'IN',
						),
					),
				)
			);

			$ids = array_merge( $ids, array_map( 'intval', (array) $suyos ) );
		}

		$items = $wpdb->prefix . 'woocommerce_order_items';
		$like  = '%' . $wpdb->esc_like( $term ) . '%';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$filas = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT order_id FROM {$items}
				WHERE order_item_type = 'line_item' AND order_item_name LIKE %s"
				// Recortado ACÁ y no solo después: los clones de todos los
				// visitantes se llaman igual, y con el LIMIT sobre todo el sitio
				// las ventas de otros desplazaban las propias.
				. MIPOS_Demo::sql_pedidos( 'order_id' ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				. ' LIMIT %d',
				$like,
				self::MAX_BUSQUEDA
			)
		);

		$ids = array_merge( $ids, array_map( 'intval', (array) $filas ) );

		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Una página de ventas.
	 *
	 * Ojo con `get_items()`: carga las líneas con una consulta POR PEDIDO. Acá
	 * no se toca ni una sola vez; el detalle de productos de toda la tabla sale
	 * de `MIPOS_Ledger::products_by_order()`, que cuesta una consulta para
	 * todas juntas.
	 *
	 * @param array $args from, to, method, status, page y s (búsqueda).
	 * @return array orders, total, pages y otras_fechas (cuántas calzan con lo
	 *               buscado FUERA de estas fechas; 0 si la página trajo algo o si
	 *               no se buscó nada).
	 */
	public static function get_page( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'from'   => '',
				'to'     => '',
				'method' => '',
				'status' => '',
				'page'   => 1,
				's'      => '',
				// `fecha_desc` por omisión: lo último vendido arriba, que es como
				// se ha mirado esta pantalla desde siempre.
				'por'    => 'fecha_desc',
			)
		);

		$timezone = wp_timezone();
		$start    = new DateTimeImmutable( $args['from'] . ' 00:00:00', $timezone );
		$end      = new DateTimeImmutable( $args['to'] . ' 23:59:59', $timezone );

		$query = array(
			'limit'        => self::POR_PAGINA,
			'paged'        => max( 1, (int) $args['page'] ),
			'paginate'     => true,
			'type'         => 'shop_order',
			'status'       => $args['status'] ? array( $args['status'] ) : self::listed_statuses(),
			'date_created' => $start->getTimestamp() . '...' . $end->getTimestamp(),
		);

		// El orden sale de una lista blanca; de la URL solo llega cuál. `orderby`
		// y `order` van tal cual a `wc_get_orders()`, que sabe ordenar por los dos
		// en las dos formas de guardar pedidos.
		$orden = mipos_parse_sort( $args['por'], self::sort_columns(), 'fecha' );

		$query['orderby'] = 'total' === $orden['columna'] ? 'total' : 'date';
		$query['order']   = 'asc' === $orden['dir'] ? 'ASC' : 'DESC';

		if ( $args['method'] ) {
			$query['payment_method'] = 'mipos_' . sanitize_key( $args['method'] );
		}

		$ids = array();

		if ( '' !== trim( (string) $args['s'] ) ) {
			$ids = self::search_ids( $args['s'] );

			// **Sin resultados se sale acá mismo.** `post__in` con un arreglo
			// vacío no filtra nada: WordPress lo ignora y devuelve la tienda
			// entera, así que una búsqueda sin coincidencias mostraría todas las
			// ventas como si el buscador no existiera.
			if ( ! $ids ) {
				return array(
					'orders'       => array(),
					'total'        => 0,
					'pages'        => 0,
					'otras_fechas' => 0,
				);
			}

			$query['post__in'] = $ids;
		}

		$res   = wc_get_orders( $query );
		$otras = 0;

		// La búsqueda calzó con algo pero no en estas fechas: se pregunta cuántas
		// hay sin la restricción de días, para poder ofrecer el camino en vez de
		// decir "no hay" —que sería mentira—. Es una consulta más y **solo en ese
		// caso**, no en cada búsqueda.
		//
		// Se pregunta con la misma consulta y no con `count( $ids )`, que es lo
		// que hacía antes: esos ids salen de la tabla de líneas sin filtrar por
		// tipo ni estado, así que ahí entran también las líneas de una DEVOLUCIÓN
		// —que es otro pedido— y los estados que este listado no muestra. Medido:
		// decía 13 y el listado enseñaba 12.
		if ( $ids && ! $res->orders ) {
			$sin_fechas = $query;

			unset( $sin_fechas['date_created'] );

			$sin_fechas['limit'] = 1;
			$sin_fechas['paged'] = 1;

			$otro  = wc_get_orders( $sin_fechas );
			$otras = (int) $otro->total;
		}

		return array(
			'orders'       => $res->orders,
			'total'        => (int) $res->total,
			'pages'        => (int) $res->max_num_pages,
			'otras_fechas' => $otras,
		);
	}

	/**
	 * ¿Esta venta se puede corregir desde acá?
	 *
	 * Solo las del POS. Una venta de la tienda online trae pasarela de pago,
	 * envío y estados que este plugin no conoce: tocarla desde acá sería
	 * romperla a ciegas.
	 *
	 * @param WC_Order $order Pedido.
	 * @return bool
	 */
	public static function is_editable( $order ) {
		return 'yes' === $order->get_meta( '_mipos' ) && ! $order->has_status( array( 'cancelled', 'refunded' ) );
	}

	/**
	 * Las columnas de la tabla por las que se puede ordenar.
	 *
	 * **Solo dos**, y es a propósito. El cliente se guarda como un id en un meta,
	 * así que ordenar por él daría un orden por número disfrazado de alfabético;
	 * los productos son las líneas del pedido y no una columna; y la forma de
	 * pago y el estado no los sabe ordenar `wc_get_orders()` — hacerlo a mano
	 * obligaría a traerse la tienda entera para reordenarla en PHP.
	 *
	 * @return array clave => dirección de la primera vez.
	 */
	public static function sort_columns() {
		return array(
			'fecha' => 'desc',
			'total' => 'desc',
		);
	}

	/**
	 * Motivo por el que una venta fiada no se puede tocar, o cadena vacía.
	 *
	 * Deshacer un fiado que ya tiene abonos obligaría a desarmar el reparto que
	 * hizo `MIPOS_Ledger::allocate_payment()` sobre otros pedidos del mismo
	 * cliente, y eso descuadra la cuenta en silencio. Mejor negarse y decir qué
	 * hacer.
	 *
	 * @param WC_Order $order Pedido.
	 * @return string
	 */
	public static function locked_reason( $order ) {
		// Lo que pagó **en el mostrador** no es un abono: una venta repartida
		// nace con una parte pagada, y sin descontarla quedaría trabada desde el
		// primer día. En las ventas de antes este meta no existe y vale 0, que es
		// exactamente como se comportaban.
		$paid = (float) $order->get_meta( '_mipos_paid' ) - (float) $order->get_meta( '_mipos_paid_at_sale' );

		if ( 'yes' === $order->get_meta( '_mipos_credit' ) && $paid > 0 ) {
			return sprintf(
				/* translators: amount already paid against this credit sale */
				__( 'Esta venta fiada ya tiene %s abonados. Para cambiarla, primero ajusta la deuda del cliente a mano desde su ficha.', 'mipos' ),
				mipos_price_text( $paid )
			);
		}

		return '';
	}

	/**
	 * Por qué una venta con devoluciones no se toca desde acá.
	 *
	 * Corregirla o anularla desharía cosas que la devolución ya hizo: el stock
	 * volvería dos veces y la plata devuelta se contaría otra vez. Deshacer la
	 * devolución es cosa de la ficha del pedido en WooCommerce, que es donde
	 * WooCommerce las sabe borrar.
	 *
	 * @param WC_Order   $order  Pedido.
	 * @param float|null $monto  Lo devuelto, si quien llama ya lo tiene. Sin esto
	 *                           se le pregunta al pedido, que cuesta una consulta.
	 * @return string
	 */
	public static function returned_reason( $order, $monto = null ) {
		return sprintf(
			/* translators: cuánto se devolvió de esa venta */
			__( 'Esta venta tiene %s devueltos. Para corregirla o anularla, borra antes la devolución desde la ficha del pedido en WooCommerce.', 'mipos' ),
			mipos_price_text( null === $monto ? $order->get_total_refunded() : $monto )
		);
	}


	/**
	 * URL firmada de la planilla de un mes.
	 *
	 * @param string $mes AAAA-MM.
	 * @return string
	 */
	public static function csv_url( $mes ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'mipos_sales_csv',
					'mes'    => $mes,
				),
				admin_url( 'admin-post.php' )
			),
			'mipos_sales_csv'
		);
	}

	/**
	 * La planilla del mes: una fila por venta.
	 *
	 * Es el detalle que el resumen del mes no da. Se piden de 200 en 200 porque
	 * un mes son cientos de pedidos y traerlos de una es la trampa 7.
	 */
	public function export_csv() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_sales_csv' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$mes = isset( $_GET['mes'] ) ? sanitize_text_field( wp_unslash( $_GET['mes'] ) ) : '';

		if ( ! preg_match( '/^\d{4}-\d{2}$/', $mes ) ) {
			$mes = wp_date( 'Y-m' );
		}

		// El mes entero, de una pieza y en la zona del negocio: `strtotime` +
		// `wp_date` se llevaban el primero de mes al último del anterior (trampa 44).
		$primero = new DateTimeImmutable( $mes . '-01', wp_timezone() );
		$desde   = $primero->setTime( 0, 0, 0 );
		$hasta   = $primero->modify( 'last day of this month' )->setTime( 23, 59, 59 );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=ventas-' . $mes . '.csv' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$sep = mipos_csv_start( $out );

		fputcsv(
			$out,
			array(
				__( 'Boleta', 'mipos' ),
				__( 'Fecha', 'mipos' ),
				__( 'Hora', 'mipos' ),
				__( 'Cliente', 'mipos' ),
				__( 'RUT', 'mipos' ),
				__( 'Productos', 'mipos' ),
				__( 'Unidades', 'mipos' ),
				__( 'Bruto', 'mipos' ),
				__( 'Descuento', 'mipos' ),
				__( 'Redondeo', 'mipos' ),
				__( 'Total', 'mipos' ),
				__( 'Forma de pago', 'mipos' ),
				__( 'Estado', 'mipos' ),
				__( 'Devuelto', 'mipos' ),
			),
			$sep
		);

		$pagina  = 1;
		$totales = array(
			'ventas'    => 0,
			'bruto'     => 0.0,
			'descuento' => 0.0,
			'redondeo'  => 0.0,
			'total'     => 0.0,
			'devuelto'  => 0.0,
		);

		do {
			$pedidos = wc_get_orders(
				array(
					'limit'        => 200,
					'paged'        => $pagina,
					'type'         => 'shop_order',
					'status'       => self::listed_statuses(),
					'date_created' => $desde->getTimestamp() . '...' . $hasta->getTimestamp(),
					'orderby'      => 'date',
					'order'        => 'ASC',
				)
			);

			foreach ( $pedidos as $pedido ) {
				$fecha = $pedido->get_date_created();

				$unidades = 0.0;
				$lineas   = 0;

				foreach ( $pedido->get_items() as $item ) {
					$unidades += (float) $item->get_quantity();
					$lineas ++;
				}

				$descuento = 0.0;

				foreach ( $pedido->get_fees() as $fee ) {
					if ( (float) $fee->get_total() < 0 ) {
						$descuento += (float) $fee->get_total();
					}
				}

				$redondeo = MIPOS_Order::rounding_of( $pedido );

				// El bruto se DERIVA del total y no se suma de las líneas: las
				// ventas importadas del sistema anterior no tienen líneas —se
				// armaron con el total y nada más— y salían con Bruto 0 junto a un
				// Total de 1.001, o sea una fila que no cuadra consigo misma.
				// Así las cuatro columnas cuadran siempre:
				// bruto − descuento + redondeo = total.
				$bruto = mipos_round( (float) $pedido->get_total() + abs( $descuento ) - $redondeo );
				$cliente  = (int) $pedido->get_meta( '_mipos_customer_id' );
				$cliente  = $cliente ? MIPOS_Customers::get( $cliente ) : null;
				$partes   = MIPOS_Order::payments( $pedido );
				$devuelto = (float) $pedido->get_total_refunded();

				fputcsv(
					$out,
					array(
						mipos_csv_cell( $pedido->get_order_number() ),
						$fecha ? $fecha->date_i18n( 'd-m-Y' ) : '',
						$fecha ? $fecha->date_i18n( 'H:i' ) : '',
						mipos_csv_cell( $cliente ? $cliente->name : '' ),
						mipos_csv_cell( $cliente && $cliente->document ? $cliente->document : '' ),
						$lineas,
						mipos_csv_number( $unidades, 0 ),
						mipos_csv_number( $bruto ),
						mipos_csv_number( abs( $descuento ) ),
						mipos_csv_number( $redondeo ),
						mipos_csv_number( $pedido->get_total() ),
						mipos_csv_cell( MIPOS_Order::payments_text( $partes ) ),
						mipos_csv_cell( wc_get_order_status_name( $pedido->get_status() ) ),
						mipos_csv_number( $devuelto ),
					),
					$sep
				);

				$totales['ventas'] ++;
				$totales['bruto']     += $bruto;
				$totales['descuento'] += abs( $descuento );
				$totales['redondeo']  += $redondeo;
				$totales['total']     += (float) $pedido->get_total();
				$totales['devuelto']  += $devuelto;
			}

			$pagina ++;
		} while ( count( $pedidos ) === 200 && $pagina < 100 );

		// La fila de totales, al final y rotulada: es lo primero que mira quien
		// abre esto, y así no hay que fiarse de que la suma de la planilla esté
		// bien hecha.
		fputcsv(
			$out,
			array(
				'',
				'',
				'',
				mipos_csv_cell( sprintf( /* translators: cuántas ventas */ __( 'TOTAL de %s ventas', 'mipos' ), number_format_i18n( $totales['ventas'] ) ) ),
				'',
				'',
				'',
				mipos_csv_number( $totales['bruto'] ),
				mipos_csv_number( $totales['descuento'] ),
				mipos_csv_number( $totales['redondeo'] ),
				mipos_csv_number( $totales['total'] ),
				'',
				'',
				mipos_csv_number( $totales['devuelto'] ),
			),
			$sep
		);

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/**
	 * Corrige una venta.
	 */
	public function handle_edit() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		$id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;

		check_admin_referer( 'mipos_edit_sale_' . $id );

		$order = $id ? wc_get_order( $id ) : null;

		if ( ! $order ) {
			$this->back( '', __( 'Esa venta ya no existe.', 'mipos' ) );
		}

		if ( ! self::is_editable( $order ) ) {
			$this->back( '', __( 'Solo se pueden corregir las ventas hechas en el POS que sigan vigentes.', 'mipos' ) );
		}

		if ( MIPOS_Returns::has_returns( $order ) ) {
			$this->back( '', self::returned_reason( $order ) );
		}

		$metodo      = isset( $_POST['method'] ) ? sanitize_key( wp_unslash( $_POST['method'] ) ) : '';
		$cliente_id  = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		$fecha_cruda = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
		$nota        = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';

		// Una venta repartida trae en el desplegable su propia opción, `mixto`,
		// que quiere decir "deja el reparto como está". No se puede llegar a ella
		// desde una venta normal: el reparto se arma al vender, con los montos
		// delante, y no hay dónde escribirlos acá.
		$era_mixta   = MIPOS_Order::is_mixed( $order );
		$sigue_mixta = MIPOS_Order::MIXED === $metodo;

		if ( $sigue_mixta && ! $era_mixta ) {
			$this->back( '', __( 'El pago repartido se arma al vender, no desde acá.', 'mipos' ) );
		}

		if ( ! $sigue_mixta && ! isset( mipos_payment_methods()[ $metodo ] ) ) {
			$this->back( '', __( 'Esa forma de pago no existe.', 'mipos' ) );
		}

		// Una venta que deja de ser en efectivo no puede quedarse con el
		// redondeo: ese peso se cobró porque el cliente pagó con billetes. Va
		// antes de leer el total, porque de ahí cuelgan el cargo del fiado y el
		// cupo del cliente.
		//
		// Al revés **no**: pasar una venta a efectivo no le agrega un redondeo.
		// Quitar un cobro que no se hizo siempre es seguro; agregarlo cambiaría
		// después de los hechos lo que se le cobró a alguien que ya se fue.
		if ( ! $sigue_mixta && 'cash' !== $metodo ) {
			$quitado = MIPOS_Order::drop_rounding( $order );

			// Y con él, lo que el cliente entregó en billetes: una venta que pasa
			// a transferencia no tiene "Paga con" ni vuelto, y la boleta los
			// imprimía igual porque las dos metas seguían puestas.
			if ( '' !== (string) $order->get_meta( '_mipos_cash_received' ) ) {
				$order->delete_meta_data( '_mipos_cash_received' );
				$order->delete_meta_data( '_mipos_change' );
				$quitado = true;
			}

			if ( $quitado ) {
				$order->calculate_totals( true );
				$order->save();
			}
		}

		$partes     = $era_mixta ? MIPOS_Order::payments( $order ) : array();
		$era_fiado  = 'yes' === $order->get_meta( '_mipos_credit' );
		$sera_fiado = $sigue_mixta ? MIPOS_Order::credit_part( $partes ) > 0 : 'fiado' === $metodo;
		$total      = mipos_round( (float) $order->get_total() );

		// Lo que se le carga a la cuenta: el total en una venta fiada entera, su
		// parte en una repartida.
		$fiado_monto = $sigue_mixta ? MIPOS_Order::credit_part( $partes ) : $total;

		// La fecha se valida con la misma regla que al vender: solo AAAA-MM-DD
		// y nunca hacia el futuro, que escondería la venta del corte de hoy.
		$fecha  = MIPOS_Order::parse_date( $fecha_cruda );
		$actual = $order->get_date_created();
		$cambia_fecha = $fecha && ( ! $actual || $fecha->format( 'Y-m-d' ) !== $actual->date_i18n( 'Y-m-d' ) );

		$cliente_viejo = (int) $order->get_meta( '_mipos_customer_id' );
		$cambia_cliente = $cliente_id !== $cliente_viejo;

		// Cualquier cosa que obligue a rehacer el movimiento del cliente.
		//
		// `$era_mixta !== $sigue_mixta` es lo que atrapa el caso que el fiado en
		// parte trajo: una venta repartida que se corrige a "Fiado" sigue siendo
		// fiada —el primer término no salta— pero pasa a deber el total en vez de
		// su parte. Sin esto quedaba diciendo que se fiaron $5.980 con un cargo de
		// $3.980 en el libro: $2.000 de aire en el corte del día.
		$rehacer_cargo = ( $era_fiado !== $sera_fiado )
			|| ( $era_mixta !== $sigue_mixta )
			|| ( $era_fiado && ( $cambia_cliente || $cambia_fecha ) );

		if ( $rehacer_cargo && $era_fiado ) {
			$motivo = self::locked_reason( $order );

			if ( $motivo ) {
				$this->back( '', $motivo );
			}
		}

		$cliente = $cliente_id ? MIPOS_Customers::get( $cliente_id ) : null;

		if ( $cliente_id && ! $cliente ) {
			$this->back( '', __( 'Ese cliente ya no existe.', 'mipos' ) );
		}

		if ( $sera_fiado ) {
			if ( ! $cliente ) {
				$this->back( '', __( 'El fiado necesita un cliente: sin cliente no hay a quién cobrarle.', 'mipos' ) );
			}

			// El cupo se revisa contra la deuda de ahora. Si el cargo viejo
			// sigue puesto se descuenta, o el propio pedido se contaría dos
			// veces contra su propio cupo — **y al llegar acá está puesto
			// siempre**, porque el borrado viene más abajo. La condición de antes
			// lo descontaba solo cuando el cargo no se iba a rehacer, que es
			// justo el caso en que da lo mismo.
			//
			// Lo cargado no es el total: en una venta repartida es su parte, y eso
			// es lo que `_mipos_paid_at_sale` deja saber sin tener que ir al libro.
			// Los abonos posteriores no cuentan acá — bajan la deuda, no el cargo —
			// y de todas formas `locked_reason()` no deja tocar una venta que ya
			// los tiene.
			$ya_cargado = $era_fiado ? mipos_round( $total - (float) $order->get_meta( '_mipos_paid_at_sale' ) ) : 0;
			$puede      = MIPOS_Customers::can_charge( $cliente, $fiado_monto - $ya_cargado );

			if ( is_wp_error( $puede ) ) {
				$this->back( '', $puede->get_error_message() );
			}
		}

		if ( $rehacer_cargo && $era_fiado ) {
			MIPOS_Ledger::delete_charge( $order->get_id() );
		}

		// --- Datos del pedido ---
		if ( $cambia_fecha ) {
			$order->set_date_created( $fecha->getTimestamp() );
			$order->update_meta_data( '_mipos_fecha_manual', 'yes' );
		}

		if ( ! $sigue_mixta ) {
			// Dejar de ser repartida es una decisión, y hay que borrar el reparto:
			// el corte, los reportes y la boleta leen `_mipos_pagos` antes que
			// nada, así que dejarlo puesto haría que una venta al contado siguiera
			// contándose por partes.
			if ( $era_mixta ) {
				$order->delete_meta_data( '_mipos_pagos' );
			}

			$order->set_payment_method( 'mipos_' . $metodo );
			$order->set_payment_method_title( mipos_payment_method_label( $metodo ) );
		}

		$order->set_customer_note( $nota );

		if ( $cliente ) {
			$order->update_meta_data( '_mipos_customer_id', (int) $cliente->id );
			$partes = explode( ' ', $cliente->name, 2 );
			$order->set_billing_first_name( $partes[0] );
			$order->set_billing_last_name( isset( $partes[1] ) ? $partes[1] : '' );

			if ( $cliente->phone ) {
				$order->set_billing_phone( $cliente->phone );
			}
		} elseif ( $cambia_cliente ) {
			$order->delete_meta_data( '_mipos_customer_id' );
			$order->set_billing_first_name( '' );
			$order->set_billing_last_name( '' );
		}

		if ( $sera_fiado ) {
			$order->update_meta_data( '_mipos_credit', 'yes' );

			if ( $rehacer_cargo ) {
				// Lo pagado es el total menos lo que queda a la cuenta: 0 en una
				// venta fiada entera, su parte pagada en una repartida.
				$order->update_meta_data( '_mipos_paid', mipos_round( $total - $fiado_monto ) );
				$order->update_meta_data( '_mipos_paid_at_sale', mipos_round( $total - $fiado_monto ) );
			}

			$order->save();

			if ( ! $order->has_status( 'on-hold' ) ) {
				$order->update_status( 'on-hold', __( 'Pasada a venta fiada desde la pantalla de Ventas.', 'mipos' ) );
			}

			if ( $rehacer_cargo ) {
				$fecha_cargo = $order->get_date_created();

				MIPOS_Ledger::charge(
					$cliente->id,
					$fiado_monto,
					$order->get_id(),
					$sigue_mixta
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
					$fecha_cargo ? $fecha_cargo->date( 'Y-m-d H:i:s' ) : ''
				);
			}
		} else {
			$order->delete_meta_data( '_mipos_credit' );
			$order->delete_meta_data( '_mipos_paid_at_sale' );
			$order->update_meta_data( '_mipos_paid', $total );
			$order->save();

			if ( ! $order->has_status( 'completed' ) ) {
				$order->update_status( 'completed', __( 'Marcada como pagada desde la pantalla de Ventas.', 'mipos' ) );
			}
		}

		$order->add_order_note(
			sprintf(
				/* translators: 1: payment method, 2: user who edited */
				__( 'Venta corregida (%1$s) por %2$s.', 'mipos' ),
				$sigue_mixta ? $order->get_payment_method_title() : mipos_payment_method_label( $metodo ),
				wp_get_current_user()->display_name
			)
		);

		$this->back( 'sale_saved' );
	}

	/**
	 * Anula una venta.
	 *
	 * Pasarla a `cancelled` hace dos cosas solas y por eso no hay código para
	 * ninguna: WooCommerce **devuelve el stock** (y solo si de verdad se había
	 * descontado), y el estado queda fuera de `counted_statuses()`, así que la
	 * venta desaparece de Reportes, del corte y de Productos vendidos.
	 */
	public function handle_void() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;

		check_admin_referer( 'mipos_void_sale_' . $id );

		$order = $id ? wc_get_order( $id ) : null;

		if ( ! $order || ! self::is_editable( $order ) ) {
			$this->back( '', __( 'Esa venta no se puede anular desde acá.', 'mipos' ) );
		}

		$motivo = self::locked_reason( $order );

		if ( $motivo ) {
			$this->back( '', $motivo );
		}

		// Anular una venta con devoluciones devolvería el stock DOS veces —una la
		// devolución y otra la anulación— y dejaría la plata devuelta contada dos
		// veces en el corte. Primero se deshace la devolución.
		if ( MIPOS_Returns::has_returns( $order ) ) {
			$this->back( '', self::returned_reason( $order ) );
		}

		MIPOS_Ledger::delete_charge( $order->get_id() );

		$order->update_status(
			'cancelled',
			sprintf(
				/* translators: user who cancelled the sale */
				__( 'Venta anulada desde el POS por %s. El stock vuelve a bodega.', 'mipos' ),
				wp_get_current_user()->display_name
			)
		);

		$this->back( 'sale_voided' );
	}

	/**
	 * Vuelve al listado conservando la ventana emergente.
	 *
	 * @param string $message Mensaje.
	 * @param string $error   Error.
	 */
	private function back( $message = '', $error = '' ) {
		$args = array( 'page' => 'mipos-ventas' );

		if ( $message ) {
			$args['mipos_msg'] = $message;
		}

		if ( $error ) {
			$args['mipos_err'] = rawurlencode( $error );
		}

		if ( ! empty( $_REQUEST['mipos_modal'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$args['mipos_modal'] = 1;
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}
}
