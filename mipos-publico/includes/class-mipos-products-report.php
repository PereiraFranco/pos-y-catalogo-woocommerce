<?php
/**
 * Qué se vendió: unidades, plata y ganancia por producto.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Agrupa las líneas de los pedidos por producto.
 */
class MIPOS_Products_Report {

	const MAX_ORDERS = 5000;

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_post_mipos_products_csv', array( $this, 'export' ) );
		add_action( 'admin_post_mipos_products_report', array( $this, 'report' ) );
	}

	/**
	 * Tipos de período que se pueden elegir.
	 *
	 * @return array
	 */
	public static function periods() {
		return array(
			'dia'    => __( 'Día', 'mipos' ),
			'semana' => __( 'Semana', 'mipos' ),
			'mes'    => __( 'Mes', 'mipos' ),
			'anio'   => __( 'Año', 'mipos' ),
			'rango'  => __( 'Entre dos fechas', 'mipos' ),
		);
	}

	/**
	 * Formas de ordenar la tabla.
	 *
	 * @return array
	 */
	public static function orders() {
		return array(
			'unidades' => __( 'Más vendidos (unidades)', 'mipos' ),
			'ventas'   => __( 'Los que más venden ($)', 'mipos' ),
			'ganancia' => __( 'Los que más ganancia dejan', 'mipos' ),
			'margen'   => __( 'Mejor margen', 'mipos' ),
			'nombre'   => __( 'Nombre', 'mipos' ),
		);
	}

	/**
	 * Convierte lo que eligió el usuario en un par de fechas.
	 *
	 * @param array $args tipo, fecha, mes, anio, desde, hasta.
	 * @return array from, to, label, tipo y los valores usados.
	 */
	public static function resolve( $args ) {
		$timezone = wp_timezone();
		$hoy      = wp_date( 'Y-m-d' );

		$tipo = isset( $args['tipo'] ) && isset( self::periods()[ $args['tipo'] ] ) ? $args['tipo'] : 'dia';

		$fecha = ( isset( $args['fecha'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $args['fecha'] ) ) ? $args['fecha'] : $hoy;
		$mes   = ( isset( $args['mes'] ) && preg_match( '/^\d{4}-\d{2}$/', $args['mes'] ) ) ? $args['mes'] : wp_date( 'Y-m' );
		$anio  = ( isset( $args['anio'] ) && preg_match( '/^\d{4}$/', (string) $args['anio'] ) ) ? (string) $args['anio'] : wp_date( 'Y' );
		$desde = ( isset( $args['desde'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $args['desde'] ) ) ? $args['desde'] : $hoy;
		$hasta = ( isset( $args['hasta'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $args['hasta'] ) ) ? $args['hasta'] : $hoy;

		switch ( $tipo ) {
			case 'semana':
				// La semana del día elegido, de lunes a domingo.
				$day   = new DateTimeImmutable( $fecha, $timezone );
				$start = $day->modify( 'monday this week' );
				$end   = $start->modify( '+6 days' );
				$from  = $start->format( 'Y-m-d' );
				$to    = $end->format( 'Y-m-d' );
				$label = sprintf(
					/* translators: 1: start date, 2: end date */
					__( 'Semana del %1$s al %2$s', 'mipos' ),
					mysql2date( 'd/m/Y', $from ),
					mysql2date( 'd/m/Y', $to )
				);
				break;

			case 'mes':
				$start = new DateTimeImmutable( $mes . '-01', $timezone );
				$from  = $start->format( 'Y-m-01' );
				$to    = $start->format( 'Y-m-t' );
				$label = ucfirst( wp_date( 'F Y', $start->getTimestamp() ) );
				break;

			case 'anio':
				$from  = $anio . '-01-01';
				$to    = $anio . '-12-31';
				$label = sprintf( __( 'Año %s', 'mipos' ), $anio );
				break;

			case 'rango':
				if ( $desde > $hasta ) {
					$swap  = $desde;
					$desde = $hasta;
					$hasta = $swap;
				}
				$from  = $desde;
				$to    = $hasta;
				$label = sprintf(
					/* translators: 1: start date, 2: end date */
					__( 'Del %1$s al %2$s', 'mipos' ),
					mysql2date( 'd/m/Y', $from ),
					mysql2date( 'd/m/Y', $to )
				);
				break;

			case 'dia':
			default:
				$from  = $fecha;
				$to    = $fecha;
				$label = ( $fecha === $hoy )
					? __( 'Hoy', 'mipos' )
					: mysql2date( 'l d/m/Y', $fecha );
				break;
		}

		return array(
			'tipo'  => $tipo,
			'from'  => $from,
			'to'    => $to,
			'label' => $label,
			'fecha' => $fecha,
			'mes'   => $mes,
			'anio'  => $anio,
			'desde' => $desde,
			'hasta' => $hasta,
		);
	}

	/**
	 * Suma las líneas de venta por producto.
	 *
	 * @param string $from    Desde Y-m-d.
	 * @param string $to      Hasta Y-m-d.
	 * @param array  $args    search, orderby.
	 * @return array rows, totals.
	 */
	public static function get_data( $from, $to, $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'search'  => '',
				'orderby' => 'unidades',
			)
		);

		$timezone = wp_timezone();
		$start    = new DateTimeImmutable( $from . ' 00:00:00', $timezone );
		$end      = new DateTimeImmutable( $to . ' 23:59:59', $timezone );

		$orders = wc_get_orders(
			array(
				'limit'        => self::MAX_ORDERS,
				'type'         => 'shop_order',
				'status'       => MIPOS_Reports::counted_statuses(),
				'date_created' => $start->getTimestamp() . '...' . $end->getTimestamp(),
				'orderby'      => 'date',
				'order'        => 'ASC',
			)
		);

		$rows   = array();
		$totals = array(
			'units'   => 0,
			'sales'   => 0.0,
			'cost'    => 0.0,
			'profit'  => 0.0,
			'orders'  => count( $orders ),
			// Los descuentos van aparte porque no son de ningún producto: se
			// guardan en negativo, que es lo que le hacen al total.
			'discounts'       => 0.0,
			'discount_orders' => 0,
		);

		$labels = mipos_payment_methods();

		foreach ( $orders as $order ) {
			// La forma de pago es del pedido, no de la línea. Un mismo producto
			// se vende en efectivo un día y fiado otro, así que se cuenta cuántas
			// veces salió con cada una.
			$metodo = str_replace( 'mipos_', '', (string) $order->get_payment_method() );
			$metodo = $metodo ? $metodo : 'otro';
			$metodo_label = isset( $labels[ $metodo ] ) ? $labels[ $metodo ] : $order->get_payment_method_title();

			if ( '' === $metodo_label ) {
				$metodo_label = __( 'Otro', 'mipos' );
			}

			// Qué productos trajo esta venta: si al final resulta que llevó
			// descuento, hay que marcarlos.
			$claves = array();

			foreach ( $order->get_items() as $item ) {
				$quantity = (float) $item->get_quantity();
				$line     = (float) $item->get_total();
				$unit     = $item->get_meta( '_mipos_unit_cost', true );

				if ( '' === $unit || null === $unit ) {
					$product = $item->get_product();
					$unit    = $product ? mipos_get_product_cost( $product ) : 0;
				}

				$cost       = (float) $unit * $quantity;
				$product_id = (int) $item->get_product_id();
				$name       = $item->get_name();
				$key        = $product_id ? 'p' . $product_id : 'n' . md5( $name );

				if ( ! isset( $rows[ $key ] ) ) {
					$rows[ $key ] = array(
						'id'     => $product_id,
						'name'   => $name,
						'units'  => 0,
						'sales'  => 0.0,
						'cost'   => 0.0,
						'profit' => 0.0,
						'orders' => 0,
						'methods' => array(),
						// Lo que se descontó en las ventas donde salió este producto.
						// NO es descuento de este producto: ver más abajo.
						'discount'        => 0.0,
						'discount_orders' => 0,
					);
				}

				$claves[ $key ] = true;

				if ( ! isset( $rows[ $key ]['methods'][ $metodo_label ] ) ) {
					$rows[ $key ]['methods'][ $metodo_label ] = 0;
				}

				$rows[ $key ]['methods'][ $metodo_label ] ++;

				$rows[ $key ]['units']  += $quantity;
				$rows[ $key ]['sales']  += $line;
				$rows[ $key ]['cost']   += $cost;
				$rows[ $key ]['profit'] += $line - $cost;

				$totals['units']  += $quantity;
				$totals['sales']  += $line;
				$totals['cost']   += $cost;
				$totals['profit'] += $line - $cost;
			}

			// "Boletas" son VENTAS, no líneas: contarlo dentro del bucle de arriba
			// hacía que un producto que sale dos veces en la misma venta —pasa
			// cuando se agrega del catálogo y además con precio libre, porque la
			// identidad de la fila es el `uid` (decisión 13)— sumara 2 boletas de
			// una sola. `$claves` ya viene deduplicado por producto.
			foreach ( array_keys( $claves ) as $clave ) {
				$rows[ $clave ]['orders'] ++;
			}

			// El descuento de la venta es una línea de tipo `fee`, y `get_items()`
			// sin argumentos devuelve **solo productos**: por eso no llegaba aquí y
			// el informe sumaba más de lo cobrado (5.000 en la tabla contra 4.500
			// en el pedido). No se reparte entre los productos a propósito: el
			// descuento es de la venta, y repartirlo inventaría una atribución que
			// nadie decidió. Ver trampa 40.
			// **Solo las negativas.** Desde 1.84.0 una venta en efectivo puede
			// llevar una línea positiva de redondeo, y sumarla aquí informaría un
			// descuento de $490 donde se descontaron $500.
			$descuento = 0.0;

			foreach ( $order->get_fees() as $fee ) {
				if ( (float) $fee->get_total() < 0 ) {
					$descuento += (float) $fee->get_total();
				}
			}

			if ( $descuento < 0 ) {
				$totals['discounts'] += $descuento;
				$totals['discount_orders'] ++;

				// Y se marca en cada producto de esa venta, para poder ver DÓNDE se
				// hizo el descuento. Es el monto de la venta, repetido en todos sus
				// productos: no se suma ni se resta en ninguna parte — sumar esta
				// columna contaría dos veces una venta con dos productos. El monto
				// que cuenta va una sola vez, en la fila "Descuentos" del pie.
				foreach ( array_keys( $claves ) as $clave ) {
					$rows[ $clave ]['discount'] += $descuento;
					$rows[ $clave ]['discount_orders'] ++;
				}
			}
		}

		// Lo devuelto en el período, restado producto por producto. Viene en
		// negativo, así que solo se suma. Un producto que se devolvió y no se
		// vendió en estos días aparece con la fila en negativo: es lo que pasó.
		$returns   = MIPOS_Returns::in_range( $from, $to );
		$devueltos = MIPOS_Returns::product_lines( $returns['ids'] );

		foreach ( $devueltos as $product_id => $linea ) {
			$key = $product_id ? 'p' . $product_id : 'n' . md5( $linea['nombre'] );

			if ( ! isset( $rows[ $key ] ) ) {
				$rows[ $key ] = array(
					'id'              => $product_id,
					'name'            => $linea['nombre'],
					'units'           => 0,
					'sales'           => 0.0,
					'cost'            => 0.0,
					'profit'          => 0.0,
					'orders'          => 0,
					'methods'         => array(),
					'discount'        => 0.0,
					'discount_orders' => 0,
				);
			}

			$rows[ $key ]['units']  += $linea['unidades'];
			$rows[ $key ]['sales']  += $linea['monto'];
			$rows[ $key ]['cost']   += $linea['costo'];
			$rows[ $key ]['profit'] += $linea['monto'] - $linea['costo'];

			$totals['units']  += $linea['unidades'];
			$totals['sales']  += $linea['monto'];
			$totals['cost']   += $linea['costo'];
			$totals['profit'] += $linea['monto'] - $linea['costo'];
		}

		// El descuento devuelto también vuelve: si no, el informe se quedaría con
		// el descuento entero de una venta cuyos productos ya no están.
		$totals['discounts'] += MIPOS_Returns::fees_returned( $returns['ids'] );

		$totals['returns']       = $returns['total'];
		$totals['returns_count'] = $returns['count'];

		// Lo vendido y la ganancia van netos, como en Reportes y en el corte de
		// caja: la plata que no entró no entró. Las filas siguen siendo precio ×
		// unidades y la fila "Descuentos" de la tabla explica la diferencia.
		$totals['sales']  += $totals['discounts'];
		$totals['profit'] += $totals['discounts'];

		$search = trim( (string) $args['search'] );

		if ( '' !== $search ) {
			$needle = function_exists( 'mb_strtolower' ) ? mb_strtolower( $search ) : strtolower( $search );

			$rows = array_filter(
				$rows,
				function ( $row ) use ( $needle ) {
					$name = function_exists( 'mb_strtolower' ) ? mb_strtolower( $row['name'] ) : strtolower( $row['name'] );
					return false !== strpos( $name, $needle );
				}
			);
		}

		foreach ( $rows as $key => $row ) {
			$rows[ $key ]['margin'] = $row['sales'] > 0 ? ( $row['profit'] / $row['sales'] ) * 100 : 0;

			arsort( $rows[ $key ]['methods'] );

			$partes = array();

			foreach ( $rows[ $key ]['methods'] as $etiqueta => $veces ) {
				$partes[] = $veces > 1 ? sprintf( '%1$s (%2$d)', $etiqueta, $veces ) : $etiqueta;
			}

			$rows[ $key ]['methods_text'] = implode( ', ', $partes );
		}

		uasort( $rows, self::sorter( $args['orderby'] ) );

		$totals['margin'] = $totals['sales'] > 0 ? ( $totals['profit'] / $totals['sales'] ) * 100 : 0;
		$totals['shown']  = count( $rows );

		return array(
			'rows'   => $rows,
			'totals' => $totals,
		);
	}

	/**
	 * Cuánto dura el ranking guardado.
	 *
	 * Vender es la pantalla que más se abre del día y `units_sold()` recorre
	 * hasta 5.000 pedidos. Un ranking de hace media hora es exactamente igual de
	 * útil que uno de hace un segundo, así que no se recalcula en cada visita.
	 */
	const TOP_CACHE = HOUR_IN_SECONDS;

	/**
	 * Los ids que más se vendieron, del que más al que menos.
	 *
	 * Se arma sobre `units_sold()` y no sobre `get_data()`, que sería lo cómodo
	 * porque ya viene ordenado: aquel construye sus ids con `get_product_id()`,
	 * que **en una variación devuelve el padre**. Un id de producto variable en
	 * un botón da un botón que al tocarlo no vende nada, porque `/lookup` los
	 * rechaza a propósito. `units_sold()` es el único que entrega ids vendibles.
	 *
	 * @param int $dias   Ventana hacia atrás.
	 * @param int $limite Cuántos ids como mucho.
	 * @return array Ids, el más vendido primero.
	 */
	public static function top_sellers( $dias = 30, $limite = 30 ) {
		$dias   = max( 1, (int) $dias );
		$limite = max( 1, (int) $limite );
		$clave  = 'mipos_top_' . MIPOS_Demo::sufijo_tabla() . $dias . '_' . $limite;

		$guardado = get_transient( $clave );

		if ( is_array( $guardado ) ) {
			return $guardado;
		}

		$hoy     = new DateTimeImmutable( 'now', wp_timezone() );
		$vendido = self::units_sold(
			$hoy->modify( '-' . $dias . ' days' )->format( 'Y-m-d' ),
			$hoy->format( 'Y-m-d' )
		);

		arsort( $vendido );

		$ids = array_slice( array_keys( $vendido ), 0, $limite );

		set_transient( $clave, $ids, self::TOP_CACHE );

		return $ids;
	}

	/**
	 * Tira el ranking guardado.
	 *
	 * Se llama al guardar los ajustes: si el dueño acaba de fijar un producto,
	 * ver la rejilla vieja durante una hora sería desconcertante.
	 */
	public static function forget_top() {
		global $wpdb;

		// Se PREGUNTA por SQL cuáles hay —no se sabe qué combinaciones de días
		// y tope se pidieron— pero se borra uno por uno con `delete_transient()`.
		//
		// Borrarlos con un DELETE directo parecía más corto y estaba mal:
		// WordPress guarda los transients también en su caché de objetos, y esa
		// no se entera de un DELETE a mano. En la misma petición `get_transient()`
		// seguía devolviendo el valor viejo, y con una caché persistente (Redis
		// y compañía) se habría quedado viejo para siempre. Lo cazó la prueba.
		$nombres = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT option_name FROM {$wpdb->options}
			WHERE option_name LIKE '_transient_mipos_top_%'"
		);

		foreach ( $nombres as $nombre ) {
			delete_transient( substr( $nombre, strlen( '_transient_' ) ) );
		}
	}

	/**
	 * Unidades vendidas por producto en un rango, en DOS consultas.
	 *
	 * `get_data()` no sirve para esto: recorre los pedidos con `get_items()`, que
	 * cuesta una consulta por pedido (trampa 29). Para un panel que se dibuja en
	 * cada visita a Reportes eso no escala, así que se piden los ids del período
	 * y se agrupan las líneas de una sola vez, como hace
	 * `MIPOS_Ledger::products_by_order()`.
	 *
	 * La clave es el id de lo que SE VENDIÓ: la variación cuando la línea trae
	 * una, y si no el producto. Es la misma identidad que usan las filas de
	 * `MIPOS_Inventory::data()`, que es con quien se cruza.
	 *
	 * Antes se agrupaba siempre por `_product_id` "porque al proveedor se le
	 * pide el producto, no la variación". Suena bien y era falso: las filas del
	 * inventario **son** las variaciones (el SQL de `data()` excluye a los
	 * padres), así que el cruce no acertaba NUNCA y ninguna variación llegó
	 * jamás a "qué reponer". Medido en la tienda: "Cable tipo C" con 53
	 * unidades vendidas atribuidas al padre, y sus dos variaciones sin cruzar.
	 *
	 * @param string $from Desde Y-m-d.
	 * @param string $to   Hasta Y-m-d.
	 * @return array id vendido => unidades.
	 */
	public static function units_sold( $from, $to ) {
		global $wpdb;

		$timezone = wp_timezone();
		$start    = new DateTimeImmutable( $from . ' 00:00:00', $timezone );
		$end      = new DateTimeImmutable( $to . ' 23:59:59', $timezone );

		$ids = wc_get_orders(
			array(
				'limit'        => self::MAX_ORDERS,
				'type'         => 'shop_order',
				'status'       => MIPOS_Reports::counted_statuses(),
				'date_created' => $start->getTimestamp() . '...' . $end->getTimestamp(),
				'return'       => 'ids',
			)
		);

		$ids = array_map( 'intval', (array) $ids );

		// Las devoluciones del período entran en la MISMA consulta: sus líneas
		// guardan la cantidad en negativo, así que el SUM de abajo las resta solo.
		// Sin esto, "qué reponer" pediría reponer lo que el cliente trajo de vuelta.
		$ids = array_merge( $ids, MIPOS_Returns::ids_in_range( $from, $to ) );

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
				// Se agrupa por la VARIACIÓN cuando la hay, y solo si no, por
				// el producto. Antes agrupaba siempre por `_product_id`, que en
				// una variación es el id del PADRE — y las filas del inventario
				// son las variaciones, así que el cruce no acertaba nunca y
				// ninguna variación aparecía en "qué reponer".
				"SELECT COALESCE( NULLIF( vari.meta_value, '0' ), prod.meta_value ) AS product_id,
					SUM( qty.meta_value ) AS unidades
				FROM {$items} oi
				INNER JOIN {$itemmeta} prod
					ON prod.order_item_id = oi.order_item_id AND prod.meta_key = '_product_id'
				INNER JOIN {$itemmeta} qty
					ON qty.order_item_id = oi.order_item_id AND qty.meta_key = '_qty'
				LEFT JOIN {$itemmeta} vari
					ON vari.order_item_id = oi.order_item_id AND vari.meta_key = '_variation_id'
				WHERE oi.order_item_type = 'line_item' AND oi.order_id IN ( {$marcas} )
				GROUP BY product_id",
				$ids
			)
		);

		$out = array();

		foreach ( $rows as $row ) {
			$id = (int) $row->product_id;

			if ( $id ) {
				$out[ $id ] = (float) $row->unidades;
			}
		}

		return $out;
	}

	/**
	 * El período, los datos y la búsqueda que vienen en la URL.
	 *
	 * Lo usan el CSV y la hoja imprimible: los dos tienen que sacar
	 * **exactamente lo que se está viendo** en pantalla, así que el troceo de la
	 * petición se hace en un solo sitio.
	 *
	 * @return array period, data, search, orderby.
	 */
	private static function from_request() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$period = self::resolve(
			array(
				'tipo'  => isset( $_GET['tipo'] ) ? sanitize_key( wp_unslash( $_GET['tipo'] ) ) : 'dia',
				'fecha' => isset( $_GET['fecha'] ) ? sanitize_text_field( wp_unslash( $_GET['fecha'] ) ) : '',
				'mes'   => isset( $_GET['mes'] ) ? sanitize_text_field( wp_unslash( $_GET['mes'] ) ) : '',
				'anio'  => isset( $_GET['anio'] ) ? sanitize_text_field( wp_unslash( $_GET['anio'] ) ) : '',
				'desde' => isset( $_GET['desde'] ) ? sanitize_text_field( wp_unslash( $_GET['desde'] ) ) : '',
				'hasta' => isset( $_GET['hasta'] ) ? sanitize_text_field( wp_unslash( $_GET['hasta'] ) ) : '',
			)
		);

		$search  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$orderby = isset( $_GET['orden'] ) ? sanitize_key( wp_unslash( $_GET['orden'] ) ) : 'unidades';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$data = self::get_data(
			$period['from'],
			$period['to'],
			array(
				'search'  => $search,
				'orderby' => $orderby,
			)
		);

		return array( $period, $data, $search, $orderby );
	}

	/**
	 * El mismo informe, en una hoja para imprimir o guardar como PDF.
	 *
	 * Sin librería de PDF: se arma con el molde compartido `MIPOS_Doc` y lo
	 * convierte el navegador, igual que el estado de cuenta y las cotizaciones.
	 * De regalo vienen los botones de imagen y compartir de `doc.js`.
	 *
	 * Va **apaisada**: son siete columnas y en retrato la de formas de pago no
	 * cabe sin partir cada palabra.
	 */
	public function report() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_products_report' );

		list( $period, $data, $search ) = self::from_request();

		nocache_headers();
		$this->render( $period, $data, $search );
	}

	/**
	 * Dibuja la hoja.
	 *
	 * @param array  $period Período resuelto.
	 * @param array  $data   Filas y totales.
	 * @param string $search Búsqueda aplicada, si la hay.
	 */
	private function render( $period, $data, $search ) {
		$totals = $data['totals'];
		$titulo = __( 'Productos vendidos', 'mipos' );

		MIPOS_Doc::head(
			$titulo,
			array(
				'orientacion' => 'landscape',
				'ancho_hoja'  => '297mm',
			)
		);

		MIPOS_Doc::toolbar(
			array(
				'volver'       => admin_url( 'admin.php?page=mipos-productos' ),
				'volver_texto' => __( 'Volver a Productos vendidos', 'mipos' ),
			)
		);
		?>

	<div class="hoja">
		<h1><?php echo esc_html( $titulo ); ?></h1>

		<?php MIPOS_Doc::business_header(); ?>

		<div class="meta">
			<span><strong><?php echo esc_html( $period['label'] ); ?></strong></span>
			<span>
				<?php
				printf(
					/* translators: 1: fecha inicial, 2: fecha final */
					esc_html__( 'Del %1$s al %2$s', 'mipos' ),
					esc_html( mysql2date( 'd/m/Y', $period['from'] ) ),
					esc_html( mysql2date( 'd/m/Y', $period['to'] ) )
				);
				?>
			</span>
			<?php if ( '' !== $search ) : ?>
				<span>
					<?php
					printf(
						/* translators: término buscado */
						esc_html__( 'Filtrado por: %s', 'mipos' ),
						esc_html( $search )
					);
					?>
				</span>
			<?php endif; ?>
			<span><?php echo esc_html( wp_date( 'd-m-Y H:i' ) ); ?></span>
		</div>

		<?php if ( empty( $data['rows'] ) ) : ?>
			<p class="sin"><?php esc_html_e( 'No se vendió nada en este período.', 'mipos' ); ?></p>
		<?php else : ?>
			<div class="tabla-scroll">
				<table class="detalle">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Producto', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Unidades', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Ventas', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Costo', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Ganancia', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Margen', 'mipos' ); ?></th>
							<th><?php esc_html_e( 'Formas de pago', 'mipos' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $data['rows'] as $fila ) : ?>
						<tr>
							<td>
								<?php echo esc_html( $fila['name'] ); ?>
								<?php if ( ! empty( $fila['discount_orders'] ) ) : ?>
									<span class="nota-fila">
										<?php
										printf(
											/* translators: 1: cuántas ventas, 2: descuento de esas ventas */
											esc_html( _n( 'Salió en %1$d venta con %2$s de descuento', 'Salió en %1$d ventas con %2$s de descuento', (int) $fila['discount_orders'], 'mipos' ) ),
											(int) $fila['discount_orders'],
											esc_html( mipos_price_text( $fila['discount'] ) )
										);
										?>
									</span>
								<?php endif; ?>
							</td>
							<td class="num"><?php echo esc_html( number_format_i18n( $fila['units'], 0 ) ); ?></td>
							<td class="num"><?php echo esc_html( mipos_price_text( $fila['sales'] ) ); ?></td>
							<td class="num"><?php echo esc_html( mipos_price_text( $fila['cost'] ) ); ?></td>
							<td class="num"><?php echo esc_html( mipos_price_text( $fila['profit'] ) ); ?></td>
							<td class="num"><?php echo esc_html( number_format_i18n( $fila['margin'], 1 ) ); ?>%</td>
							<td><?php echo esc_html( isset( $fila['methods_text'] ) ? $fila['methods_text'] : '' ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
					<tfoot>
						<?php if ( $totals['discounts'] < 0 ) : ?>
							<tr>
								<th>
									<?php
									printf(
										/* translators: cuántas ventas llevaron descuento */
										esc_html( _n( 'Descuento de %s venta', 'Descuentos de %s ventas', (int) $totals['discount_orders'], 'mipos' ) ),
										esc_html( number_format_i18n( $totals['discount_orders'] ) )
									);
									?>
								</th>
								<th></th>
								<th class="num"><?php echo esc_html( mipos_price_text( $totals['discounts'] ) ); ?></th>
								<th></th>
								<th class="num"><?php echo esc_html( mipos_price_text( $totals['discounts'] ) ); ?></th>
								<th></th>
								<th></th>
							</tr>
						<?php endif; ?>
						<tr>
							<th>
								<?php
								printf(
									/* translators: cantidad de productos distintos */
									esc_html( _n( '%s producto', '%s productos', (int) $totals['shown'], 'mipos' ) ),
									esc_html( number_format_i18n( $totals['shown'] ) )
								);
								?>
							</th>
							<th class="num"><?php echo esc_html( number_format_i18n( $totals['units'], 0 ) ); ?></th>
							<th class="num"><?php echo esc_html( mipos_price_text( $totals['sales'] ) ); ?></th>
							<th class="num"><?php echo esc_html( mipos_price_text( $totals['cost'] ) ); ?></th>
							<th class="num"><?php echo esc_html( mipos_price_text( $totals['profit'] ) ); ?></th>
							<th class="num"><?php echo esc_html( number_format_i18n( $totals['margin'], 1 ) ); ?>%</th>
							<th></th>
						</tr>
					</tfoot>
				</table>
			</div>

			<p class="nota">
				<?php
				printf(
					/* translators: cantidad de boletas del período */
					esc_html( _n( 'De %s boleta del período.', 'De %s boletas del período.', (int) $totals['orders'], 'mipos' ) ),
					esc_html( number_format_i18n( $totals['orders'] ) )
				);
				?>
				<?php if ( $totals['discounts'] < 0 ) : ?>
					<?php
					// El aviso tiene que viajar con la hoja: impresa o en PDF, las notas
					// de las filas suman más que el pie y aquí no hay pantalla alrededor
					// que lo explique.
					esc_html_e( 'El descuento que aparece bajo un producto es el de la venta entera y se repite en todos sus productos: no se suma. El monto que cuenta va una sola vez, en la fila del descuento.', 'mipos' );
					?>
				<?php endif; ?>
			</p>
		<?php endif; ?>
	</div>

		<?php
		MIPOS_Doc::foot(
			array(
				'archivo' => 'productos-vendidos-' . $period['from'] . '-a-' . $period['to'],
				'titulo'  => $titulo,
			)
		);
	}

	/**
	 * Comparador para el orden pedido.
	 *
	 * @param string $orderby Clave de orden.
	 * @return callable
	 */
	private static function sorter( $orderby ) {
		$campos = array(
			'nombre'   => 'name',
			'unidades' => 'units',
			'ventas'   => 'sales',
			'costo'    => 'cost',
			'ganancia' => 'profit',
			'margen'   => 'margin',
			'boletas'  => 'orders',
		);

		// El orden puede venir con su dirección —`ventas_asc`— o con el nombre
		// suelto de toda la vida, que ordena como ordenaba.
		$orden = mipos_parse_sort( $orderby, self::sort_columns(), 'unidades' );
		$key   = $campos[ $orden['columna'] ];
		$signo = 'asc' === $orden['dir'] ? 1 : -1;

		return function ( $a, $b ) use ( $key, $signo ) {
			// El nombre como texto y sin acentos ni mayúsculas; lo demás como
			// cifras. Y el nombre de desempate, para que dos cargas devuelvan la
			// misma página y no salte ni repita filas.
			$cmp = 'name' === $key
				? strnatcasecmp( remove_accents( $a[ $key ] ), remove_accents( $b[ $key ] ) )
				: (float) $a[ $key ] <=> (float) $b[ $key ];

			if ( 0 !== $cmp ) {
				return $signo * $cmp;
			}

			return strnatcasecmp( remove_accents( $a['name'] ), remove_accents( $b['name'] ) );
		};
	}

	/**
	 * Las columnas de la tabla por las que se puede ordenar.
	 *
	 * "Forma de pago" no entra: es la lista de las formas con que se vendió ese
	 * producto —puede traer tres— y ordenarla alfabéticamente no contesta nada.
	 *
	 * @return array clave => dirección de la primera vez.
	 */
	public static function sort_columns() {
		return array(
			'nombre'   => 'asc',
			'unidades' => 'desc',
			'ventas'   => 'desc',
			'costo'    => 'desc',
			'ganancia' => 'desc',
			'margen'   => 'desc',
			'boletas'  => 'desc',
		);
	}

	/**
	 * Descarga la tabla en CSV.
	 */
	public function export() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_products_csv' );

		list( $period, $data ) = self::from_request();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=productos-vendidos-' . $period['from'] . '-a-' . $period['to'] . '.csv' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$sep = mipos_csv_start( $out );

		// Las dos últimas columnas dicen DÓNDE se hizo el descuento, no cuánto
		// le toca a cada producto: no se suman (ver la fila `descuentos`).
		fputcsv( $out, array( 'producto', 'id', 'unidades', 'ventas', 'costo', 'ganancia', 'margen', 'boletas', 'formas_de_pago', 'ventas_con_descuento', 'descuento_de_esas_ventas_no_sumar' ), $sep );

		foreach ( $data['rows'] as $row ) {
			fputcsv(
				$out,
				array(
					// El nombre del producto lo escribe el dueño o llega del importador.
					mipos_csv_cell( $row['name'] ),
					$row['id'],
					$row['units'],
					mipos_csv_number( $row['sales'] ),
					mipos_csv_number( $row['cost'] ),
					mipos_csv_number( $row['profit'] ),
					mipos_csv_number( $row['margin'], 1 ),
					$row['orders'],
					mipos_csv_cell( isset( $row['methods_text'] ) ? $row['methods_text'] : '' ),
					(int) $row['discount_orders'],
					$row['discount'] < 0 ? mipos_csv_number( $row['discount'] ) : '',
				),
				$sep
			);
		}

		// La última fila, cuando la hay, es el descuento: sin ella la suma de la
		// columna "ventas" no da lo que se cobró. Va igual que en la pantalla.
		if ( $data['totals']['discounts'] < 0 ) {
			fputcsv(
				$out,
				array(
					'descuentos',
					'',
					'',
					mipos_csv_number( $data['totals']['discounts'] ),
					'',
					mipos_csv_number( $data['totals']['discounts'] ),
					'',
					$data['totals']['discount_orders'],
					'',
					'',
					'',
				),
				$sep
			);
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
}
