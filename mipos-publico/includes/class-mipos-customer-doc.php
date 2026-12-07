<?php
/**
 * Resumen del cliente: la hoja que responde "¿y yo qué he comprado acá?".
 *
 * Es la hermana del estado de cuenta y a propósito NO lo reemplaza. El estado
 * de cuenta responde una sola pregunta —cuánto debe y de qué viene— y por eso
 * sale siempre igual. Esta hoja es la otra mitad: qué compró, cuánto lleva
 * gastado, qué se lleva siempre, cómo paga y qué ha ido abonando. Y como esa
 * respuesta cambia según a quién se le entregue, **se elige qué sale**: cada
 * sección tiene su casilla y el rango de fechas se pone arriba.
 *
 * Lo que NO sale nunca son las **notas del cliente**: son apuntes internos
 * ("no fiarle más de X", "es el vecino del 12") y este papel se le entrega a él.
 * Es la única parte de la ficha que se queda fuera a propósito.
 *
 * De dónde salen las compras: de los pedidos con `_mipos_customer_id`, que el
 * POS escribe **cada vez que hay un cliente elegido**, se pague como se pague.
 * O sea que acá aparecen también las compras al contado, que en el libro de
 * fiados no están. Si el cliente además tiene usuario de WordPress, se suman
 * sus pedidos de la tienda online.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Arma e imprime el resumen de un cliente.
 */
class MIPOS_Customer_Doc {

	/**
	 * Tope de pedidos que se miran. Un cliente de barrio no llega ni cerca;
	 * está para que una cuenta rara no deje la página colgada.
	 */
	const MAX_PEDIDOS = 2000;

	/**
	 * Tope de filas de cada tabla, pase lo que pase.
	 */
	const MAX_FILAS = 300;

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_post_mipos_customer_report', array( $this, 'output' ) );
	}

	/**
	 * Las secciones que se pueden pedir, en el orden en que salen impresas.
	 *
	 * @return array clave => etiqueta.
	 */
	public static function sections() {
		return array(
			'numeros'     => __( 'Los números (cuánto y cuántas veces)', 'mipos' ),
			'compras'     => __( 'Últimas compras', 'mipos' ),
			'productos'   => __( 'Lo que más compra', 'mipos' ),
			'pagos'       => __( 'Cómo compra y cómo abona', 'mipos' ),
			'abonos'      => __( 'Últimos abonos', 'mipos' ),
			'movimientos' => __( 'Movimientos de la cuenta', 'mipos' ),
			'pendientes'  => __( 'Fiados pendientes', 'mipos' ),
		);
	}

	/**
	 * Rangos que ofrece el formulario.
	 *
	 * @return array
	 */
	public static function ranges() {
		return array(
			'todo'       => __( 'Todo el historial', 'mipos' ),
			'30'         => __( 'Últimos 30 días', 'mipos' ),
			'month'      => __( 'Este mes', 'mipos' ),
			'last_month' => __( 'Mes pasado', 'mipos' ),
			'year'       => __( 'Este año', 'mipos' ),
			'custom'     => __( 'Entre dos fechas', 'mipos' ),
		);
	}

	/**
	 * Convierte el rango pedido en fechas.
	 *
	 * Se apoya en `MIPOS_Reports::resolve_range()` —incluida su comprobación de
	 * fechas imposibles— y solo añade "todo el historial", que allá no existe
	 * porque un reporte siempre mira un período.
	 *
	 * @param string $range Clave.
	 * @param string $from  Desde, para el rango a medida.
	 * @param string $to    Hasta, para el rango a medida.
	 * @return array from, to, key, label.
	 */
	public static function resolve( $range, $from = '', $to = '' ) {
		if ( 'todo' === $range ) {
			return array(
				// Antes de que existiera la tienda: así "todo" es todo sin tener
				// que ir a buscar cuál fue la primera compra.
				'from'  => '2000-01-01',
				'to'    => wp_date( 'Y-m-d' ),
				'key'   => 'todo',
				'label' => __( 'Todo el historial', 'mipos' ),
			);
		}

		$periodo = MIPOS_Reports::resolve_range( $range, $from, $to );

		$periodo['label'] = sprintf(
			/* translators: 1: fecha inicial, 2: fecha final */
			__( 'Del %1$s al %2$s', 'mipos' ),
			mysql2date( 'd/m/Y', $periodo['from'] . ' 00:00:00' ),
			mysql2date( 'd/m/Y', $periodo['to'] . ' 00:00:00' )
		);

		return $periodo;
	}

	/**
	 * URL firmada de la hoja.
	 *
	 * El nonce va atado al cliente, como el del estado de cuenta: una URL no
	 * sirve para ver el resumen de otro. Los argumentos de contenido van DEBAJO
	 * para que ninguno pueda pisar la acción, el cliente ni el nonce.
	 *
	 * @param int   $customer_id Cliente.
	 * @param array $args        range, from, to, filas y sec (lista de secciones).
	 * @return string
	 */
	public static function url( $customer_id, $args = array() ) {
		return add_query_arg(
			array_merge(
				$args,
				array(
					'action'      => 'mipos_customer_report',
					'customer_id' => (int) $customer_id,
					'_wpnonce'    => wp_create_nonce( 'mipos_customer_report_' . (int) $customer_id ),
				)
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Las secciones pedidas, limpias. Sin ninguna válida, salen todas: una hoja
	 * en blanco no es lo que quiso nadie.
	 *
	 * @param array $pedidas Lo que llegó por la URL.
	 * @return array Claves válidas.
	 */
	private static function clean_sections( $pedidas ) {
		$validas = array_keys( self::sections() );
		$limpias = array_values( array_intersect( $validas, array_map( 'sanitize_key', (array) $pedidas ) ) );

		return $limpias ? $limpias : $validas;
	}

	/**
	 * Los pedidos del cliente en el período.
	 *
	 * Dos consultas y no una porque hay dos formas de que un pedido sea suyo: el
	 * meta que escribe el POS al elegirlo en el mostrador, y el usuario de
	 * WordPress si lo tiene enlazado, que es por donde entran las compras de la
	 * tienda online. Se piden los ids sueltos —que no cuesta cargar nada— y
	 * recién después se traen los pedidos de una sola vez.
	 *
	 * @param object $customer Cliente.
	 * @param string $from     Desde Y-m-d.
	 * @param string $to       Hasta Y-m-d.
	 * @return array WC_Order, del más nuevo al más viejo.
	 */
	private static function orders( $customer, $from, $to ) {
		$timezone = wp_timezone();
		$start    = new DateTimeImmutable( $from . ' 00:00:00', $timezone );
		$end      = new DateTimeImmutable( $to . ' 23:59:59', $timezone );

		$comun = array(
			'limit'        => self::MAX_PEDIDOS,
			'type'         => 'shop_order',
			// Las anuladas no son compras: no cuentan en los reportes y tampoco
			// tienen por qué salir en la hoja del cliente.
			'status'       => MIPOS_Reports::counted_statuses(),
			'date_created' => $start->getTimestamp() . '...' . $end->getTimestamp(),
			'return'       => 'ids',
		);

		$ids = wc_get_orders(
			array_merge(
				$comun,
				array(
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'   => '_mipos_customer_id',
							'value' => (int) $customer->id,
						),
					),
				)
			)
		);

		$ids = array_map( 'intval', (array) $ids );

		if ( (int) $customer->user_id ) {
			$suyos = wc_get_orders(
				array_merge(
					$comun,
					array( 'customer_id' => (int) $customer->user_id )
				)
			);

			$ids = array_merge( $ids, array_map( 'intval', (array) $suyos ) );
		}

		$ids = array_values( array_unique( array_filter( $ids ) ) );

		if ( ! $ids ) {
			return array();
		}

		// **`post__in`, nunca `include`**: `wc_get_orders()` ignora `include` sin
		// avisar y devuelve los pedidos más recientes de la tienda. Trampa 8.
		return wc_get_orders(
			array(
				'limit'    => count( $ids ),
				'type'     => 'shop_order',
				'status'   => MIPOS_Reports::counted_statuses(),
				'post__in' => $ids,
				'orderby'  => 'date',
				'order'    => 'DESC',
			)
		);
	}

	/**
	 * Lo que más se lleva, de un montón de pedidos y en UNA consulta.
	 *
	 * Es a precio de venta y **antes de devoluciones**: las líneas negativas de
	 * una devolución viven en el pedido de devolución, que no está en esta
	 * lista. Lo devuelto se muestra aparte, en los números, para que la
	 * diferencia se vea en vez de esconderse dentro de este ranking.
	 *
	 * Se agrupa por la VARIACIÓN cuando la hay y solo si no, por el producto:
	 * agrupar siempre por `_product_id` mete todas las variaciones en el padre.
	 * Las líneas sin producto —el cobro libre— se agrupan por su nombre, que es
	 * lo único que las distingue.
	 *
	 * @param array $order_ids Ids de pedido.
	 * @param int   $limite    Cuántas filas.
	 * @return array Filas con nombre, unidades y monto.
	 */
	private static function top_products( $order_ids, $limite = 12 ) {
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
				"SELECT COALESCE( NULLIF( vari.meta_value, '0' ), prod.meta_value ) AS product_id,
					MAX( oi.order_item_name ) AS nombre,
					SUM( qty.meta_value ) AS unidades,
					SUM( COALESCE( tot.meta_value, 0 ) ) AS monto
				FROM {$items} oi
				INNER JOIN {$itemmeta} prod
					ON prod.order_item_id = oi.order_item_id AND prod.meta_key = '_product_id'
				INNER JOIN {$itemmeta} qty
					ON qty.order_item_id = oi.order_item_id AND qty.meta_key = '_qty'
				LEFT JOIN {$itemmeta} tot
					ON tot.order_item_id = oi.order_item_id AND tot.meta_key = '_line_total'
				LEFT JOIN {$itemmeta} vari
					ON vari.order_item_id = oi.order_item_id AND vari.meta_key = '_variation_id'
				WHERE oi.order_item_type = 'line_item' AND oi.order_id IN ( {$marcas} )
				GROUP BY product_id,
					CASE WHEN COALESCE( NULLIF( vari.meta_value, '0' ), prod.meta_value ) = '0'
						THEN oi.order_item_name ELSE '' END
				ORDER BY monto DESC
				LIMIT %d",
				array_merge( $order_ids, array( (int) $limite ) )
			)
		);

		$out = array();

		foreach ( $rows as $row ) {
			$out[] = array(
				'nombre'   => $row->nombre,
				'unidades' => (float) $row->unidades,
				'monto'    => (float) $row->monto,
			);
		}

		return $out;
	}

	/**
	 * Cuántos movimientos de cada tipo y por cuánto, en el período. Una consulta.
	 *
	 * Se agrupa además por **medio de pago** porque de ahí sale "cómo abona":
	 * con qué paga de verdad lo que se llevó fiado. Va en la misma consulta —una
	 * columna más en el GROUP BY— y se reparte en PHP, así que no cuesta nada.
	 *
	 * @param int    $customer_id Cliente.
	 * @param string $from        Desde Y-m-d.
	 * @param string $to          Hasta Y-m-d.
	 * @return array tipos (tipo => count, total) y abono_metodos (medio => count, total).
	 */
	private static function ledger_by_type( $customer_id, $from, $to ) {
		global $wpdb;

		$table = MIPOS_Install::ledger_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT type, method, COUNT(*) AS veces, COALESCE( SUM( amount ), 0 ) AS total
				FROM {$table}
				WHERE customer_id = %d AND created_at BETWEEN %s AND %s
				GROUP BY type, method",
				(int) $customer_id,
				$from . ' 00:00:00',
				$to . ' 23:59:59'
			)
		);

		$tipos  = array();
		$medios = array();

		foreach ( $rows as $row ) {
			if ( ! isset( $tipos[ $row->type ] ) ) {
				$tipos[ $row->type ] = array(
					// El signo se guarda como está —positivo sube la deuda— y lo
					// interpreta quien lo pinta. Aquí no se toca.
					'count' => 0,
					'total' => 0.0,
				);
			}

			$tipos[ $row->type ]['count'] += (int) $row->veces;
			$tipos[ $row->type ]['total'] += (float) $row->total;

			if ( 'payment' !== $row->type ) {
				continue;
			}

			// Un abono viejo pudo quedar sin medio anotado; se agrupa aparte en
			// vez de repartirlo a ojo entre los que sí lo tienen.
			$medio = $row->method ? mipos_payment_method_label( $row->method ) : __( 'Sin anotar', 'mipos' );

			if ( ! isset( $medios[ $medio ] ) ) {
				$medios[ $medio ] = array(
					'count' => 0,
					'total' => 0.0,
				);
			}

			$medios[ $medio ]['count'] += (int) $row->veces;
			$medios[ $medio ]['total'] += abs( (float) $row->total );
		}

		uasort(
			$medios,
			static function ( $a, $b ) {
				return $b['total'] <=> $a['total'];
			}
		);

		return array(
			'tipos'  => $tipos,
			'medios' => $medios,
		);
	}

	/**
	 * Todo lo que necesita la hoja.
	 *
	 * @param int   $customer_id Cliente.
	 * @param array $args        range, from, to, filas, sec.
	 * @return array|null
	 */
	public static function data( $customer_id, $args = array() ) {
		$customer = MIPOS_Customers::get( $customer_id );

		if ( ! $customer ) {
			return null;
		}

		$args = wp_parse_args(
			$args,
			array(
				'range' => 'todo',
				'from'  => '',
				'to'    => '',
				'filas' => 25,
				'sec'   => array(),
			)
		);

		$periodo   = self::resolve( $args['range'], $args['from'], $args['to'] );
		$secciones = self::clean_sections( $args['sec'] );
		$filas     = max( 1, min( self::MAX_FILAS, (int) $args['filas'] ) );

		$orders = self::orders( $customer, $periodo['from'], $periodo['to'] );
		$ids    = array();

		foreach ( $orders as $order ) {
			$ids[] = (int) $order->get_id();
		}

		// Lo devuelto de todas las compras de una vez: `get_total_refunded()`
		// cuesta una consulta por pedido y acá pueden ser cientos.
		$devueltos = MIPOS_Returns::refunded_by_order( $ids );

		$compras = array(
			'count'    => count( $orders ),
			'total'    => 0.0,
			'devuelto' => 0.0,
			'fiadas'   => 0,
			'primera'  => '',
			'ultima'   => '',
			'rows'     => array(),
		);

		$metodos = array();

		foreach ( $orders as $order ) {
			$fecha   = $order->get_date_created();
			$dia     = $fecha ? $fecha->date( 'Y-m-d H:i:s' ) : '';
			$oid     = (int) $order->get_id();
			$total   = (float) $order->get_total();
			$metodo  = $order->get_payment_method_title();
			$fiada   = 'yes' === $order->get_meta( '_mipos_credit' );
			$vuelto  = isset( $devueltos[ $oid ] ) ? (float) $devueltos[ $oid ] : 0.0;

			$compras['total']    += $total;
			$compras['devuelto'] += $vuelto;

			if ( $fiada ) {
				$compras['fiadas']++;
			}

			// La lista viene del más nuevo al más viejo, así que la primera
			// compra es la última que se ve.
			if ( $dia ) {
				$compras['ultima']  = $compras['ultima'] ? $compras['ultima'] : $dia;
				$compras['primera'] = $dia;
			}

			$clave = $metodo ? $metodo : __( 'Sin forma de pago', 'mipos' );

			if ( ! isset( $metodos[ $clave ] ) ) {
				$metodos[ $clave ] = array(
					'count' => 0,
					'total' => 0.0,
				);
			}

			$metodos[ $clave ]['count']++;
			$metodos[ $clave ]['total'] += $total;

			if ( count( $compras['rows'] ) < $filas ) {
				$compras['rows'][] = array(
					'id'       => $oid,
					'number'   => $order->get_order_number(),
					'fecha'    => $dia,
					'total'    => $total,
					'metodo'   => $metodo,
					'fiada'    => $fiada,
					'pendiente' => $fiada ? mipos_round( $total - (float) $order->get_meta( '_mipos_paid' ) ) : 0.0,
					'devuelto' => $vuelto,
				);
			}
		}

		$compras['total']    = mipos_round( $compras['total'] );
		$compras['devuelto'] = mipos_round( $compras['devuelto'] );
		$compras['neto']     = mipos_round( $compras['total'] - $compras['devuelto'] );
		$compras['ticket']   = $compras['count'] ? mipos_round( $compras['total'] / $compras['count'] ) : 0.0;

		// Por MONTO, de mayor a menor: `arsort()` sobre arreglos compara
		// elemento por elemento y habría ordenado por cantidad de compras, que no
		// es lo que se mira en "cómo paga".
		uasort(
			$metodos,
			static function ( $a, $b ) {
				return $b['total'] <=> $a['total'];
			}
		);

		$movimientos = MIPOS_Ledger::entries_between( $customer->id, $periodo['from'], $periodo['to'], self::MAX_FILAS );

		// Los abonos salen de la misma lista ya traída: filtrar en PHP no cuesta
		// otra consulta.
		$abonos = array_values(
			array_filter(
				$movimientos,
				static function ( $mov ) {
					return 'payment' === $mov->type;
				}
			)
		);

		$libro    = self::ledger_by_type( $customer->id, $periodo['from'], $periodo['to'] );
		$listados = array_slice( $movimientos, 0, $filas );

		// Qué se llevó en cada venta que la hoja NOMBRA: las de "últimas compras"
		// y las de los fiados de "movimientos". Los dos juegos de ids se juntan
		// para pedirlos en UNA consulta, que es lo que ya costaba solo el primero.
		//
		// Solo los fiados: una devolución también trae `order_id`, pero devuelve
		// una parte de la venta y poner ahí los productos del pedido entero sería
		// mentir. Misma regla que la ficha y el estado de cuenta.
		$nombrados = in_array( 'compras', $secciones, true )
			? wp_list_pluck( $compras['rows'], 'id' )
			: array();

		if ( in_array( 'movimientos', $secciones, true ) ) {
			foreach ( $listados as $mov ) {
				if ( 'charge' === $mov->type && $mov->order_id ) {
					$nombrados[] = (int) $mov->order_id;
				}
			}
		}

		return array(
			'customer'    => $customer,
			'periodo'     => $periodo,
			'secciones'   => $secciones,
			'filas'       => $filas,
			'balance'     => MIPOS_Customers::balance( $customer->id ),
			'available'   => MIPOS_Customers::credit_available( $customer ),
			'compras'     => $compras,
			'metodos'     => $metodos,
			'productos'   => in_array( 'productos', $secciones, true ) ? self::top_products( $ids ) : array(),
			// El descuento de esas mismas ventas, para poder decir por qué la
			// tabla de productos suma más que el total. Es la MISMA consulta que
			// ya existe —la suma de las líneas `fee` de un juego de pedidos—; el
			// nombre le viene de su primer uso, en las devoluciones, y escribirla
			// otra vez para llamarla distinto sería peor.
			//
			// **Solo las negativas**: acá los ids son VENTAS, y desde 1.84.0 una
			// venta en efectivo puede traer una línea positiva de redondeo. Sin el
			// filtro, $500 de descuento y $20 de redondeo se informaban como
			// "$480 de descuentos" en el papel que se le entrega al cliente.
			'descuentos'  => in_array( 'productos', $secciones, true ) ? abs( MIPOS_Returns::fees_returned( $ids, true ) ) : 0.0,
			'libro'       => $libro['tipos'],
			// Con qué paga lo fiado: efectivo, transferencia, débito.
			'abono_medios' => $libro['medios'],
			'movimientos' => $listados,
			'abonos'      => array_slice( $abonos, 0, $filas ),
			'pendientes'  => in_array( 'pendientes', $secciones, true ) ? MIPOS_Ledger::open_credit_orders( $customer->id ) : array(),
			// Una consulta para todos los pedidos que se nombran; resolverlo fila
			// por fila era el patrón que hizo estallar el informe de inventario.
			'productos_por_pedido' => MIPOS_Ledger::products_by_order( $nombrados ),
			'tope'        => count( $orders ) >= self::MAX_PEDIDOS,
		);
	}

	/**
	 * Entrega la hoja.
	 */
	public function output() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para ver esto.', 'mipos' ) );
		}

		$id = isset( $_GET['customer_id'] ) ? absint( $_GET['customer_id'] ) : 0;

		check_admin_referer( 'mipos_customer_report_' . $id );

		$datos = self::data(
			$id,
			array(
				'range' => isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : 'todo',
				'from'  => isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '',
				'to'    => isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '',
				'filas' => isset( $_GET['filas'] ) ? absint( $_GET['filas'] ) : 25,
				'sec'   => isset( $_GET['sec'] ) ? (array) wp_unslash( $_GET['sec'] ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			)
		);

		if ( ! $datos ) {
			wp_die( esc_html__( 'Ese cliente ya no existe.', 'mipos' ) );
		}

		nocache_headers();
		$this->render( $datos );
		exit;
	}

	/**
	 * ¿Se pidió esta sección?
	 *
	 * @param array  $datos   Datos.
	 * @param string $seccion Clave.
	 * @return bool
	 */
	private static function quiere( $datos, $seccion ) {
		return in_array( $seccion, $datos['secciones'], true );
	}

	/**
	 * Dibuja la hoja.
	 *
	 * @param array $datos Ver data().
	 */
	private function render( $datos ) {
		$cliente = $datos['customer'];
		$compras = $datos['compras'];
		$libro   = $datos['libro'];
		$volver  = admin_url( 'admin.php?page=mipos-clientes&action=view&id=' . (int) $cliente->id );

		/* translators: nombre del cliente */
		$titulo = sprintf( __( 'Resumen — %s', 'mipos' ), $cliente->name );

		$abonado = isset( $libro['payment'] ) ? abs( $libro['payment']['total'] ) : 0.0;
		$abonos_n = isset( $libro['payment'] ) ? $libro['payment']['count'] : 0;
		$fiado   = isset( $libro['charge'] ) ? $libro['charge']['total'] : 0.0;
		$fiado_n = isset( $libro['charge'] ) ? $libro['charge']['count'] : 0;
		// Un préstamo sube la deuda sin mercadería de por medio. Sin esta tarjeta,
		// "Debe hoy" salía sin explicación posible: con $23.990 fiados y $17.000
		// abonados, la cuenta daba $6.990 y la hoja decía $56.990, sin que la
		// palabra "préstamo" ni la cifra aparecieran en ninguna parte.
		$prestado   = isset( $libro['loan'] ) ? $libro['loan']['total'] : 0.0;
		$prestado_n = isset( $libro['loan'] ) ? $libro['loan']['count'] : 0;

		MIPOS_Doc::head(
			$titulo,
			array(
				'estilos' => '
		/* Los números en tarjetas: son lo primero que se mira y en una tabla
		   se leen como una lista de la compra. Se acomodan solas al ancho que
		   haya, así que en el teléfono quedan de a una o de a dos. */
		.cifras {
			display: grid;
			grid-template-columns: repeat( auto-fit, minmax( 150px, 1fr ) );
			gap: 8px;
			margin: 12px 0 4px;
		}

		.cifra {
			border: 1px solid #dcdcde;
			border-radius: 4px;
			padding: 8px 10px;
		}

		.cifra__rotulo {
			display: block;
			font-size: 10px;
			text-transform: uppercase;
			letter-spacing: 0.04em;
			color: #50575e;
		}

		.cifra__valor { font-size: 15px; font-weight: 600; }
		.cifra__pie { display: block; font-size: 10px; color: #646970; }
				',
			)
		);

		MIPOS_Doc::toolbar(
			array(
				'volver'       => $volver,
				'volver_texto' => __( 'Volver a la ficha', 'mipos' ),
			)
		);
		?>

	<div class="hoja">
		<h1><?php esc_html_e( 'Resumen del cliente', 'mipos' ); ?></h1>

		<?php MIPOS_Doc::business_header(); ?>

		<div class="meta">
			<span><strong><?php echo esc_html( $cliente->name ); ?></strong></span>
			<?php if ( $cliente->document ) : ?>
				<span><?php echo esc_html( $cliente->document ); ?></span>
			<?php endif; ?>
			<?php if ( $cliente->phone ) : ?>
				<span><?php echo esc_html( $cliente->phone ); ?></span>
			<?php endif; ?>
			<span><?php echo esc_html( $datos['periodo']['label'] ); ?></span>
			<span>
				<?php
				printf(
					/* translators: fecha y hora */
					esc_html__( 'Al %s', 'mipos' ),
					esc_html( wp_date( 'd-m-Y H:i' ) )
				);
				?>
			</span>
		</div>

		<?php
		// El número grande es el que el cliente vino a preguntar. Normalmente es
		// cuánto lleva comprado; pero hay cuentas cuyo saldo viene de los fiados
		// importados del sistema anterior, que se cargaron como movimientos y no como
		// ventas del sitio (sección 8 del traspaso). Ahí no hay compras que
		// mostrar y un "COMPRADO $0" en letra grande parece una hoja rota.
		?>
		<?php if ( 0 === $compras['count'] && $datos['balance'] > 0 ) : ?>
			<div class="destacado">
				<span class="destacado__rotulo"><?php esc_html_e( 'Debe', 'mipos' ); ?></span>
				<span class="destacado__valor debe"><?php echo esc_html( mipos_price_text( $datos['balance'] ) ); ?></span>
			</div>
		<?php else : ?>
			<div class="destacado">
				<span class="destacado__rotulo"><?php esc_html_e( 'Comprado', 'mipos' ); ?></span>
				<span class="destacado__valor"><?php echo esc_html( mipos_price_text( $compras['neto'] ) ); ?></span>
			</div>
		<?php endif; ?>

		<?php if ( self::quiere( $datos, 'numeros' ) ) : ?>
			<div class="cifras">
				<div class="cifra">
					<span class="cifra__rotulo"><?php esc_html_e( 'Compras', 'mipos' ); ?></span>
					<span class="cifra__valor"><?php echo esc_html( number_format_i18n( $compras['count'] ) ); ?></span>
					<?php if ( $compras['fiadas'] > 0 ) : ?>
						<span class="cifra__pie">
							<?php
							printf(
								/* translators: cuántas de esas compras fueron fiadas */
								esc_html( _n( '%s fiada', '%s fiadas', $compras['fiadas'], 'mipos' ) ),
								esc_html( number_format_i18n( $compras['fiadas'] ) )
							);
							?>
						</span>
					<?php endif; ?>
				</div>

				<div class="cifra">
					<span class="cifra__rotulo"><?php esc_html_e( 'Compra promedio', 'mipos' ); ?></span>
					<span class="cifra__valor"><?php echo esc_html( mipos_price_text( $compras['ticket'] ) ); ?></span>
				</div>

				<?php if ( $compras['devuelto'] > 0 ) : ?>
					<div class="cifra">
						<span class="cifra__rotulo"><?php esc_html_e( 'Devuelto', 'mipos' ); ?></span>
						<span class="cifra__valor debe"><?php echo esc_html( mipos_price_text( $compras['devuelto'] ) ); ?></span>
						<span class="cifra__pie">
							<?php
							printf(
								/* translators: total comprado antes de descontar las devoluciones */
								esc_html__( 'de %s comprados', 'mipos' ),
								esc_html( mipos_price_text( $compras['total'] ) )
							);
							?>
						</span>
					</div>
				<?php endif; ?>

				<div class="cifra">
					<span class="cifra__rotulo"><?php esc_html_e( 'Abonos', 'mipos' ); ?></span>
					<span class="cifra__valor"><?php echo esc_html( mipos_price_text( $abonado ) ); ?></span>
					<span class="cifra__pie">
						<?php
						printf(
							/* translators: cuántos abonos hizo */
							esc_html( _n( '%s abono', '%s abonos', $abonos_n, 'mipos' ) ),
							esc_html( number_format_i18n( $abonos_n ) )
						);
						?>
					</span>
				</div>

				<?php if ( $fiado > 0 ) : ?>
					<div class="cifra">
						<span class="cifra__rotulo"><?php esc_html_e( 'Fiado en el período', 'mipos' ); ?></span>
						<span class="cifra__valor"><?php echo esc_html( mipos_price_text( $fiado ) ); ?></span>
						<span class="cifra__pie">
							<?php
							printf(
								/* translators: cuántas ventas fiadas */
								esc_html( _n( '%s venta', '%s ventas', $fiado_n, 'mipos' ) ),
								esc_html( number_format_i18n( $fiado_n ) )
							);
							?>
						</span>
					</div>
				<?php endif; ?>

				<?php if ( $prestado > 0 ) : ?>
					<div class="cifra">
						<span class="cifra__rotulo"><?php esc_html_e( 'Prestado en el período', 'mipos' ); ?></span>
						<span class="cifra__valor"><?php echo esc_html( mipos_price_text( $prestado ) ); ?></span>
						<span class="cifra__pie">
							<?php
							printf(
								/* translators: cuántos préstamos */
								esc_html( _n( '%s préstamo de plata', '%s préstamos de plata', $prestado_n, 'mipos' ) ),
								esc_html( number_format_i18n( $prestado_n ) )
							);
							?>
						</span>
					</div>
				<?php endif; ?>

				<div class="cifra">
					<span class="cifra__rotulo"><?php esc_html_e( 'Debe hoy', 'mipos' ); ?></span>
					<span class="cifra__valor <?php echo $datos['balance'] > 0 ? 'debe' : 'abono'; ?>">
						<?php echo esc_html( mipos_price_text( $datos['balance'] ) ); ?>
					</span>
					<?php if ( $cliente->credit_enabled ) : ?>
						<span class="cifra__pie">
							<?php
							if ( null === $datos['available'] ) {
								esc_html_e( 'fiado sin tope', 'mipos' );
							} else {
								printf(
									/* translators: cupo que le queda */
									esc_html__( 'cupo: %s', 'mipos' ),
									esc_html( mipos_price_text( max( 0.0, (float) $datos['available'] ) ) )
								);
							}
							?>
						</span>
					<?php endif; ?>
				</div>

				<?php if ( $compras['primera'] ) : ?>
					<div class="cifra">
						<span class="cifra__rotulo"><?php esc_html_e( 'Primera compra', 'mipos' ); ?></span>
						<span class="cifra__valor"><?php echo esc_html( mysql2date( 'd/m/Y', $compras['primera'] ) ); ?></span>
					</div>

					<div class="cifra">
						<span class="cifra__rotulo"><?php esc_html_e( 'Última compra', 'mipos' ); ?></span>
						<span class="cifra__valor"><?php echo esc_html( mysql2date( 'd/m/Y', $compras['ultima'] ) ); ?></span>
						<?php
						$mipos_dias = mipos_days_since( $compras['ultima'] );

						if ( null !== $mipos_dias ) :
							?>
							<span class="cifra__pie">
								<?php
								printf(
									/* translators: cuántos días */
									esc_html( _n( 'hace %d día', 'hace %d días', $mipos_dias, 'mipos' ) ),
									(int) $mipos_dias
								);
								?>
							</span>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>

			<?php if ( 0 === $compras['count'] ) : ?>
				<p class="sin">
					<?php esc_html_e( 'Sin compras a su nombre en este período. Acá solo salen las ventas en las que se eligió al cliente al cobrar; si la cuenta tiene saldo, viene de los movimientos de más abajo.', 'mipos' ); ?>
				</p>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( self::quiere( $datos, 'compras' ) && $compras['rows'] ) : ?>
			<h2><?php esc_html_e( 'Últimas compras', 'mipos' ); ?></h2>
			<div class="tabla-scroll">
				<table class="detalle">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Fecha', 'mipos' ); ?></th>
							<th><?php esc_html_e( 'Boleta', 'mipos' ); ?></th>
							<th><?php esc_html_e( 'Qué se llevó', 'mipos' ); ?></th>
							<th><?php esc_html_e( 'Pago', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Total', 'mipos' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $compras['rows'] as $mipos_fila ) : ?>
						<tr>
							<td><?php echo esc_html( mysql2date( 'd/m/Y', $mipos_fila['fecha'] ) ); ?></td>
							<td>#<?php echo esc_html( $mipos_fila['number'] ); ?></td>
							<td>
								<?php
								echo esc_html(
									isset( $datos['productos_por_pedido'][ $mipos_fila['id'] ] )
										? $datos['productos_por_pedido'][ $mipos_fila['id'] ]
										: '—'
								);
								?>
								<?php if ( $mipos_fila['devuelto'] > 0 ) : ?>
									<span class="nota-fila debe">
										<?php
										printf(
											/* translators: monto devuelto de esa compra */
											esc_html__( 'devuelto: %s', 'mipos' ),
											esc_html( mipos_price_text( $mipos_fila['devuelto'] ) )
										);
										?>
									</span>
								<?php endif; ?>
							</td>
							<td>
								<?php echo esc_html( $mipos_fila['metodo'] ); ?>
								<?php if ( $mipos_fila['fiada'] && $mipos_fila['pendiente'] > 0 ) : ?>
									<span class="nota-fila debe">
										<?php
										printf(
											/* translators: lo que queda por pagar de esa venta fiada */
											esc_html__( 'debe %s', 'mipos' ),
											esc_html( mipos_price_text( $mipos_fila['pendiente'] ) )
										);
										?>
									</span>
								<?php elseif ( $mipos_fila['fiada'] ) : ?>
									<span class="nota-fila abono"><?php esc_html_e( 'pagada', 'mipos' ); ?></span>
								<?php endif; ?>
							</td>
							<td class="num"><?php echo esc_html( mipos_price_text( $mipos_fila['total'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
					<?php if ( $compras['count'] > count( $compras['rows'] ) ) : ?>
						<tfoot>
							<tr>
								<th colspan="5">
									<?php
									printf(
										/* translators: 1: cuántas se listan, 2: cuántas hay en total */
										esc_html__( 'Se listan las %1$s más recientes de %2$s compras del período.', 'mipos' ),
										esc_html( number_format_i18n( count( $compras['rows'] ) ) ),
										esc_html( number_format_i18n( $compras['count'] ) )
									);
									?>
								</th>
							</tr>
						</tfoot>
					<?php endif; ?>
				</table>
			</div>
		<?php endif; ?>

		<?php if ( self::quiere( $datos, 'productos' ) && $datos['productos'] ) : ?>
			<h2><?php esc_html_e( 'Lo que más compra', 'mipos' ); ?></h2>
			<div class="tabla-scroll">
				<table class="detalle">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Producto', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Unidades', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Gastado', 'mipos' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $datos['productos'] as $mipos_prod ) : ?>
						<tr>
							<td><?php echo esc_html( $mipos_prod['nombre'] ); ?></td>
							<td class="num"><?php echo esc_html( wc_stock_amount( $mipos_prod['unidades'] ) ); ?></td>
							<td class="num"><?php echo esc_html( mipos_price_text( $mipos_prod['monto'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php if ( $datos['descuentos'] > 0 ) : ?>
				<?php
				// La tabla suma las líneas de producto y el descuento de la venta es
				// una línea aparte (trampa 40), así que esta lista da MÁS que el
				// total de arriba. En Reportes no importa —es un top diez que nunca
				// cuadra—, pero acá sale entera en un papel que el cliente suma con
				// el dedo.
				?>
				<p class="nota">
					<?php
					printf(
						/* translators: descuentos de venta que no están en la tabla */
						esc_html__( 'Los precios son de lista: no incluyen %s de descuentos, que sí están restados en el total de arriba.', 'mipos' ),
						esc_html( mipos_price_text( $datos['descuentos'] ) )
					);
					?>
				</p>
			<?php endif; ?>
			<?php if ( $compras['devuelto'] > 0 ) : ?>
				<p class="nota"><?php esc_html_e( 'Este ranking es de lo que se llevó, antes de descontar lo devuelto.', 'mipos' ); ?></p>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( self::quiere( $datos, 'pagos' ) && $datos['metodos'] ) : ?>
			<?php
			// "Al comprar" y no "cómo paga": el fiado es una venta que se queda
			// SIN pagar, y ponerlo en una lista de formas de pago decía lo
			// contrario de lo que pasó. Con qué paga de verdad está en la tabla
			// de abajo, que es la que tiene los medios.
			?>
			<h2><?php esc_html_e( 'Al comprar', 'mipos' ); ?></h2>
			<div class="tabla-scroll">
				<table class="detalle">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Cómo se cerró la venta', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Compras', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Monto', 'mipos' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $datos['metodos'] as $mipos_nombre => $mipos_m ) : ?>
						<tr>
							<td><?php echo esc_html( $mipos_nombre ); ?></td>
							<td class="num"><?php echo esc_html( number_format_i18n( $mipos_m['count'] ) ); ?></td>
							<td class="num"><?php echo esc_html( mipos_price_text( $mipos_m['total'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<?php if ( $datos['abono_medios'] ) : ?>
				<h2><?php esc_html_e( 'Al abonar', 'mipos' ); ?></h2>
				<div class="tabla-scroll">
					<table class="detalle">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Con qué paga lo fiado', 'mipos' ); ?></th>
								<th class="num"><?php esc_html_e( 'Abonos', 'mipos' ); ?></th>
								<th class="num"><?php esc_html_e( 'Monto', 'mipos' ); ?></th>
							</tr>
						</thead>
						<tbody>
						<?php foreach ( $datos['abono_medios'] as $mipos_medio => $mipos_a ) : ?>
							<tr>
								<td><?php echo esc_html( $mipos_medio ); ?></td>
								<td class="num"><?php echo esc_html( number_format_i18n( $mipos_a['count'] ) ); ?></td>
								<td class="num abono"><?php echo esc_html( mipos_price_text( $mipos_a['total'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( self::quiere( $datos, 'abonos' ) && $datos['abonos'] ) : ?>
			<h2><?php esc_html_e( 'Últimos abonos', 'mipos' ); ?></h2>
			<div class="tabla-scroll">
				<table class="detalle">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Fecha', 'mipos' ); ?></th>
							<th><?php esc_html_e( 'Pagó con', 'mipos' ); ?></th>
							<th><?php esc_html_e( 'Detalle', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Monto', 'mipos' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $datos['abonos'] as $mipos_ab ) : ?>
						<tr>
							<td><?php echo esc_html( mysql2date( 'd/m/Y H:i', $mipos_ab->created_at ) ); ?></td>
							<td><?php echo esc_html( $mipos_ab->method ? mipos_payment_method_label( $mipos_ab->method ) : '—' ); ?></td>
							<td><?php echo esc_html( $mipos_ab->note ); ?></td>
							<td class="num abono"><?php echo esc_html( mipos_price_text( abs( (float) $mipos_ab->amount ) ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
					<tfoot>
						<tr>
							<th colspan="3"><?php esc_html_e( 'Abonado en el período', 'mipos' ); ?></th>
							<th class="num"><?php echo esc_html( mipos_price_text( $abonado ) ); ?></th>
						</tr>
					</tfoot>
				</table>
			</div>
		<?php endif; ?>

		<?php if ( self::quiere( $datos, 'movimientos' ) && $datos['movimientos'] ) : ?>
			<h2><?php esc_html_e( 'Movimientos de la cuenta', 'mipos' ); ?></h2>
			<div class="tabla-scroll">
				<table class="detalle">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Fecha', 'mipos' ); ?></th>
							<th><?php esc_html_e( 'Tipo', 'mipos' ); ?></th>
							<th><?php esc_html_e( 'Detalle', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Monto', 'mipos' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $datos['movimientos'] as $mipos_mov ) : ?>
						<?php $mipos_monto = (float) $mipos_mov->amount; ?>
						<tr>
							<td><?php echo esc_html( mysql2date( 'd/m/Y H:i', $mipos_mov->created_at ) ); ?></td>
							<td><?php echo esc_html( MIPOS_Ledger::type_label( $mipos_mov->type ) ); ?></td>
							<td>
								<?php
								// Un fiado dice qué se llevó, no "Venta fiada #10429": el
								// número ya va al lado y repetirlo no le sirve a nadie. Lo
								// demás se queda con su nota, que ahí sí explica algo.
								//
								// Se pregunta por el TIPO y no solo por el pedido: una
								// devolución trae el `order_id` de la venta devuelta, y sin
								// eso se quedaba con los productos de la venta entera al
								// lado del monto de la unidad que volvió.
								?>
								<?php if ( 'charge' === $mipos_mov->type && isset( $datos['productos_por_pedido'][ (int) $mipos_mov->order_id ] ) ) : ?>
									<?php echo esc_html( $datos['productos_por_pedido'][ (int) $mipos_mov->order_id ] ); ?>
								<?php else : ?>
									<?php echo esc_html( $mipos_mov->note ); ?>
								<?php endif; ?>
								<?php if ( $mipos_mov->order_id ) : ?>
									<span class="sin">
										<?php
										printf(
											/* translators: número de la boleta */
											esc_html__( '(boleta #%s)', 'mipos' ),
											esc_html( $mipos_mov->order_id )
										);
										?>
									</span>
								<?php endif; ?>
								<?php if ( $mipos_mov->method ) : ?>
									<?php
									// Con qué pagó, igual que en la ficha y en el estado de
									// cuenta. Un abono sin nota dejaba la celda en blanco, y
									// esta sección se puede pedir sola: sin esto, ahí no
									// quedaría dicho en ninguna parte si fue en efectivo.
									?>
									<span class="sin">(<?php echo esc_html( mipos_payment_method_label( $mipos_mov->method ) ); ?>)</span>
								<?php endif; ?>
							</td>
							<td class="num <?php echo $mipos_monto > 0 ? 'debe' : 'abono'; ?>">
								<?php echo esc_html( ( $mipos_monto > 0 ? '+' : '−' ) . mipos_price_text( abs( $mipos_monto ) ) ); ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>

		<?php if ( self::quiere( $datos, 'pendientes' ) && $datos['pendientes'] ) : ?>
			<h2><?php esc_html_e( 'Fiados pendientes', 'mipos' ); ?></h2>
			<?php // Esto es de HOY y no del período: lo que se debe se debe, sea de cuando sea. ?>
			<div class="tabla-scroll">
				<table class="detalle">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Boleta', 'mipos' ); ?></th>
							<th><?php esc_html_e( 'Fecha', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Total', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Abonado', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Pendiente', 'mipos' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php
					$mipos_suma = 0.0;

					foreach ( $datos['pendientes'] as $mipos_p ) :
						$mipos_pedido = $mipos_p['order'];
						$mipos_suma  += (float) $mipos_p['due'];
						?>
						<tr>
							<td>#<?php echo esc_html( $mipos_pedido->get_order_number() ); ?></td>
							<td><?php echo esc_html( $mipos_pedido->get_date_created() ? $mipos_pedido->get_date_created()->date_i18n( 'd/m/Y' ) : '' ); ?></td>
							<td class="num"><?php echo esc_html( mipos_price_text( (float) $mipos_pedido->get_total() ) ); ?></td>
							<td class="num"><?php echo esc_html( mipos_price_text( (float) $mipos_pedido->get_meta( '_mipos_paid' ) ) ); ?></td>
							<td class="num debe"><?php echo esc_html( mipos_price_text( (float) $mipos_p['due'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
					<tfoot>
						<tr>
							<th colspan="4"><?php esc_html_e( 'Total pendiente', 'mipos' ); ?></th>
							<th class="num"><?php echo esc_html( mipos_price_text( $mipos_suma ) ); ?></th>
						</tr>
						<?php
						// Esta tabla solo conoce los fiados CON venta registrada. Un
						// préstamo, un ajuste a mano y los saldos que se importaron
						// del sistema anterior no tienen pedido detrás, así que "Debe hoy" salía por
						// encima de este total sin que nada lo explicara. Se nombra en
						// vez de esconderlo, como en la decisión 26.
						$mipos_resto = mipos_round( $datos['balance'] - $mipos_suma );
						?>
						<?php if ( $mipos_resto > 0 ) : ?>
							<tr>
								<th colspan="4"><?php esc_html_e( 'Además debe, sin venta registrada acá', 'mipos' ); ?></th>
								<th class="num"><?php echo esc_html( mipos_price_text( $mipos_resto ) ); ?></th>
							</tr>
							<tr>
								<th colspan="4"><?php esc_html_e( 'Debe hoy', 'mipos' ); ?></th>
								<th class="num"><?php echo esc_html( mipos_price_text( $datos['balance'] ) ); ?></th>
							</tr>
						<?php endif; ?>
					</tfoot>
				</table>
			</div>
		<?php endif; ?>

		<?php if ( $datos['tope'] ) : ?>
			<p class="nota">
				<?php
				printf(
					/* translators: tope de pedidos que se miran */
					esc_html__( 'Se miraron las %s compras más recientes del período.', 'mipos' ),
					esc_html( number_format_i18n( self::MAX_PEDIDOS ) )
				);
				?>
			</p>
		<?php endif; ?>

		<p class="nota">
			<?php esc_html_e( 'Documento informativo. No reemplaza a la boleta de cada compra ni al estado de cuenta.', 'mipos' ); ?>
		</p>
	</div>

		<?php
		MIPOS_Doc::foot(
			array(
				/* translators: nombre del cliente */
				'archivo' => sprintf( __( 'resumen-%s', 'mipos' ), sanitize_title( $cliente->name ) ),
				'titulo'  => $titulo,
			)
		);
	}
}
