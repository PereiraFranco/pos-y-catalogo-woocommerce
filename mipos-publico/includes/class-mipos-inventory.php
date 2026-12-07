<?php
/**
 * Informe de inventario, con el aspecto de los del sistema anterior.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Arma la lista completa del inventario y la dibuja como página imprimible.
 *
 * No lleva ninguna librería de PDF: se arma una página con `@media print` y el
 * PDF lo hace el navegador con "Guardar como PDF". Es el mismo camino que ya
 * usan la boleta y el corte de caja, no agrega dependencias y funciona igual en
 * el computador y en el teléfono.
 */
class MIPOS_Inventory {

	/**
	 * Enganches.
	 */
	public function __construct() {
		add_action( 'admin_post_mipos_inventory_report', array( $this, 'output' ) );
		add_action( 'admin_post_mipos_inventory_csv', array( $this, 'output_csv' ) );
	}

	/**
	 * Recorre los productos y calcula los totales.
	 *
	 * Lee por tandas para no quedarse sin memoria en una tienda grande.
	 *
	 * @return array
	 */
	public static function data() {
		global $wpdb;

		// Una sola consulta, no un objeto WC_Product por producto. Cargarlos
		// uno a uno costaba más de 500 consultas en una tienda de 500
		// artículos: en local eran menos de un segundo, pero en un servidor
		// compartido se pasaba del tiempo límite y devolvía error 500.
		$filas = array();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			"SELECT p.ID, p.post_title, p.post_type, p.post_parent,
				MAX( CASE WHEN m.meta_key = '_manage_stock' THEN m.meta_value END ) AS manage_stock,
				MAX( CASE WHEN m.meta_key = '_stock'        THEN m.meta_value END ) AS stock,
				MAX( CASE WHEN m.meta_key = '_price'        THEN m.meta_value END ) AS price,
				MAX( CASE WHEN m.meta_key = '_mipos_cost'   THEN m.meta_value END ) AS cost,
				MAX( CASE WHEN m.meta_key = '_low_stock_amount' THEN m.meta_value END ) AS low_stock
			FROM {$wpdb->posts} p
			LEFT JOIN {$wpdb->postmeta} m
				ON m.post_id = p.ID
				AND m.meta_key IN ( '_manage_stock', '_stock', '_price', '_mipos_cost', '_low_stock_amount' )
			WHERE p.post_type IN ( 'product', 'product_variation' )
				AND p.post_status IN ( 'publish', 'private' )
				" . MIPOS_Demo::sql_productos( 'p' ) . "
				-- Fuera los productos con variaciones: el stock y el valor
				-- viven en cada variación, así que el padre solo agregaría una
				-- fila sin cantidad y descuadraría el conteo de productos.
				AND p.ID NOT IN (
					SELECT DISTINCT post_parent
					FROM {$wpdb->posts}
					WHERE post_type = 'product_variation' AND post_parent > 0
				)
			GROUP BY p.ID
			ORDER BY p.post_title ASC"
		);
		// phpcs:enable

		// Las variaciones heredan del padre el nombre y, si no tienen, el
		// costo. Se resuelve con una segunda consulta y no producto a producto.
		$padres = array();
		$ids    = array();

		foreach ( $rows as $row ) {
			if ( 'product_variation' === $row->post_type && $row->post_parent ) {
				$ids[] = (int) $row->post_parent;
			}
		}

		if ( $ids ) {
			$lista = implode( ',', array_map( 'absint', array_unique( $ids ) ) );

			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$padres = $wpdb->get_results(
				"SELECT p.ID, p.post_title,
					MAX( CASE WHEN m.meta_key = '_mipos_cost' THEN m.meta_value END ) AS cost
				FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_mipos_cost'
				WHERE p.ID IN ( {$lista} )
				GROUP BY p.ID",
				OBJECT_K
			);
			// phpcs:enable
		}

		foreach ( $rows as $row ) {
			$padre  = ( 'product_variation' === $row->post_type && isset( $padres[ $row->post_parent ] ) )
				? $padres[ $row->post_parent ]
				: null;
			$nombre = trim( (string) $row->post_title );

			if ( '' === $nombre && $padre ) {
				$nombre = $padre->post_title;
			}

			$controla = 'yes' === $row->manage_stock;
			$cantidad = $controla ? (float) $row->stock : null;
			$costo    = (float) $row->cost;

			if ( ! $costo && $padre ) {
				$costo = (float) $padre->cost;
			}

			$precio = (float) $row->price;

			$filas[] = array(
				'id'       => (int) $row->ID,
				// El padre, para quien tenga que cruzar con las ventas: hay
				// ventas viejas anotadas contra el producto padre, de cuando
				// todavía no tenía variaciones.
				'padre'    => (int) $row->post_parent,
				'nombre'   => wp_strip_all_tags( $nombre ),
				'cantidad' => $cantidad,
				'costo'    => $costo,
				'precio'   => $precio,
				// El aviso de stock bajo de WooCommerce, si el producto lo tiene
				// puesto. Null es "usa el mínimo general".
				'minimo'   => ( '' === $row->low_stock || null === $row->low_stock ) ? null : (float) $row->low_stock,
				// Con stock sin controlar no hay valorización posible.
				'total_costo'  => null === $cantidad ? 0 : $cantidad * $costo,
				'total_precio' => null === $cantidad ? 0 : $cantidad * $precio,
			);
		}

		$costo_total  = 0;
		$precio_total = 0;
		$unidades     = 0;
		$sin_control  = 0;
		$sin_costo    = 0;

		foreach ( $filas as $fila ) {
			$costo_total  += $fila['total_costo'];
			$precio_total += $fila['total_precio'];

			if ( null === $fila['cantidad'] ) {
				$sin_control++;
			} else {
				$unidades += $fila['cantidad'];
			}

			if ( ! $fila['costo'] ) {
				$sin_costo++;
			}
		}

		return array(
			'filas'        => $filas,
			'productos'    => count( $filas ),
			'unidades'     => $unidades,
			'costo_total'  => mipos_round( $costo_total ),
			'precio_total' => mipos_round( $precio_total ),
			'ganancia'     => mipos_round( $precio_total - $costo_total ),
			'sin_control'  => $sin_control,
			'sin_costo'    => $sin_costo,
		);
	}

	/**
	 * Cuántas unidades se vendieron de una fila del inventario.
	 *
	 * Para una variación suma lo suyo **y lo de su padre**. Suena raro, pero en
	 * esta tienda hay ventas anotadas contra el producto padre —de cuando aún
	 * era simple— y ventas nuevas contra la variación. Mirando solo la variación,
	 * un cable que se vende a diario aparecería como capital dormido.
	 *
	 * Se prefiere quedar corto: no marcar algo que sí se mueve es un error más
	 * barato que decirle al dueño que su mercadería viva es plata muerta.
	 *
	 * @param array $fila    Fila de `data()`.
	 * @param array $vendido Lo que devuelve `MIPOS_Products_Report::units_sold()`.
	 * @return float
	 */
	private static function sold_for( $fila, $vendido ) {
		$total = isset( $vendido[ $fila['id'] ] ) ? (float) $vendido[ $fila['id'] ] : 0.0;

		if ( ! empty( $fila['padre'] ) && isset( $vendido[ $fila['padre'] ] ) ) {
			$total += (float) $vendido[ $fila['padre'] ];
		}

		return $total;
	}

	/**
	 * Qué pedidos tocaron estos productos.
	 *
	 * El cruce producto↔pedido, escrito **una sola vez**: lo usan el ranking (que
	 * ordena) y las fechas (que se enseñan), y escrito dos veces sería cuestión
	 * de tiempo que dijeran cosas distintas.
	 *
	 * Se consultan las tablas de LÍNEAS directamente, que son las mismas con HPOS
	 * y sin él; los pedidos se piden siempre por `wc_get_orders()`, que es quien
	 * sabe dónde viven.
	 *
	 * @param array $ids Ids de producto o de variación.
	 * @return array order_id => lista de ids de producto.
	 */
	private static function sold_orders( $ids ) {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );

		if ( ! $ids ) {
			return array();
		}

		$items    = $wpdb->prefix . 'woocommerce_order_items';
		$itemmeta = $wpdb->prefix . 'woocommerce_order_itemmeta';
		$marcas   = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// Mismo cruce que `units_sold()`: la variación manda cuando la hay, y si
		// no, el producto. Escrito de otra manera acá se separarían.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$filas = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT oi.order_id,
					COALESCE( NULLIF( vari.meta_value, '0' ), prod.meta_value ) AS product_id
				FROM {$items} oi
				INNER JOIN {$itemmeta} prod
					ON prod.order_item_id = oi.order_item_id AND prod.meta_key = '_product_id'
				LEFT JOIN {$itemmeta} vari
					ON vari.order_item_id = oi.order_item_id AND vari.meta_key = '_variation_id'
				WHERE oi.order_item_type = 'line_item'
					AND COALESCE( NULLIF( vari.meta_value, '0' ), prod.meta_value ) IN ( {$marcas} )
				GROUP BY oi.order_id, product_id",
				$ids
			)
		);

		$por_pedido = array();

		foreach ( $filas as $fila ) {
			$por_pedido[ (int) $fila->order_id ][] = (int) $fila->product_id;
		}

		return $por_pedido;
	}

	/**
	 * Qué tan reciente es la última venta de cada producto, **sin fechas**.
	 *
	 * Para ORDENAR no hace falta saber el día: basta saber cuál va después. Se
	 * piden los pedidos ordenados por fecha con `return => 'ids'`, que no
	 * construye un solo objeto, y la posición en esa lista es el orden. Así se
	 * puede ordenar el catálogo entero sin cargar cientos de pedidos, que es lo
	 * que tumbaría un servidor compartido.
	 *
	 * El que nunca se vendió vale 0, o sea lo más viejo de todo.
	 *
	 * @param array $ids Ids de producto o de variación.
	 * @return array id => posición (más alto, más reciente).
	 */
	public static function sold_rank( $ids ) {
		$por_pedido = self::sold_orders( $ids );

		if ( ! $por_pedido ) {
			return array();
		}

		// `post__in` y nunca `include`, que con HPOS se ignora (trampa 8). Y con
		// la lista vacía no se llama: un `post__in` vacío devuelve TODO.
		$pedidos = wc_get_orders(
			array(
				'limit'    => -1,
				'type'     => 'shop_order',
				'status'   => MIPOS_Reports::counted_statuses(),
				'post__in' => array_keys( $por_pedido ),
				'orderby'  => 'date',
				'order'    => 'ASC',
				'return'   => 'ids',
			)
		);

		$rank = array();
		$i    = 0;

		foreach ( $pedidos as $pedido ) {
			$i ++;

			if ( ! isset( $por_pedido[ (int) $pedido ] ) ) {
				continue;
			}

			// Se recorre de viejo a nuevo, así que el último gana sin comparar.
			foreach ( $por_pedido[ (int) $pedido ] as $producto ) {
				$rank[ $producto ] = $i;
			}
		}

		return $rank;
	}

	/**
	 * Cuándo se vendió por última vez cada uno de estos productos.
	 *
	 * Acá sí se cargan los pedidos, porque hace falta la fecha para escribirla.
	 * Por eso se llama **solo con las filas que se van a enseñar**.
	 *
	 * @param array $ids Ids de producto o de variación.
	 * @return array id => Y-m-d, solo los que se vendieron alguna vez.
	 */
	public static function last_sold( $ids ) {
		$por_pedido = self::sold_orders( $ids );

		if ( ! $por_pedido ) {
			return array();
		}

		$pedidos = wc_get_orders(
			array(
				'limit'    => -1,
				'type'     => 'shop_order',
				'status'   => MIPOS_Reports::counted_statuses(),
				'post__in' => array_keys( $por_pedido ),
				'return'   => 'objects',
			)
		);

		$out = array();

		foreach ( $pedidos as $pedido ) {
			$fecha = $pedido->get_date_created();

			if ( ! $fecha ) {
				continue;
			}

			$dia = $fecha->date_i18n( 'Y-m-d' );

			foreach ( $por_pedido[ $pedido->get_id() ] as $producto ) {
				if ( ! isset( $out[ $producto ] ) || $dia > $out[ $producto ] ) {
					$out[ $producto ] = $dia;
				}
			}
		}

		return $out;
	}

	/**
	 * Qué conviene reponer: lo que se está acabando **de lo que se vende**.
	 *
	 * Un producto en cero que no se vendió en la ventana no aparece: si hace un
	 * mes que no sale, reponerlo no es urgente y la lista se llenaría de cosas
	 * muertas. El orden es por días que le quedan, no por nombre — arriba lo que
	 * se acaba antes.
	 *
	 * El mínimo por producto sale del aviso de stock bajo de WooCommerce si está
	 * puesto; si no, del general.
	 *
	 * @param array $args minimo, dias, limite, pagina.
	 * @return array filas, total, minimo, dias, limite, pagina, paginas.
	 */
	public static function to_restock( $args = array() ) {
		$args = wp_parse_args(
			apply_filters( 'mipos_restock_args', $args ),
			array(
				'minimo' => 3,
				'dias'   => 30,
				'limite' => 10,
				'pagina' => 1,
				// Por omisión, lo que se acaba antes arriba: es la pregunta del
				// panel.
				'orden'  => 'quedan',
				'dir'    => 'asc',
			)
		);

		// Los números se sanean una vez acá arriba porque ahora llegan de la
		// URL: un cero en los días dividiría por cero más abajo, y un texto
		// cualquiera vale 0 al convertirlo. Mínimo 0 sí es una respuesta
		// legítima —"solo lo que está en cero"—, así que ese no se fuerza a 1.
		$minimo = max( 0.0, (float) $args['minimo'] );
		$dias   = max( 1, (int) $args['dias'] );
		$limite = max( 1, (int) $args['limite'] );
		$pagina = max( 1, (int) $args['pagina'] );
		$elegido = mipos_parse_sort( $args['orden'] . '_' . $args['dir'], self::restock_columns(), 'quedan' );
		$orden   = $elegido['columna'];
		$dir     = $elegido['dir'];

		// La ventana, entera en la zona del negocio. Con `strtotime()` los días
		// se restaban en UTC y `wp_date()` escribía el resultado en Santiago,
		// así que de madrugada la ventana empezaba un día antes de lo que decía
		// el rótulo.
		$hoy     = new DateTimeImmutable( 'now', wp_timezone() );
		$hasta   = $hoy->format( 'Y-m-d' );
		$desde   = $hoy->modify( '-' . $dias . ' days' )->format( 'Y-m-d' );
		$vendido = MIPOS_Products_Report::units_sold( $desde, $hasta );

		$filas = array();

		foreach ( self::data()['filas'] as $fila ) {
			// Sin control de stock no hay nada que avisar.
			if ( null === $fila['cantidad'] ) {
				continue;
			}

			$suyo = null === $fila['minimo'] ? $minimo : $fila['minimo'];

			if ( $fila['cantidad'] > $suyo ) {
				continue;
			}

			$unidades = self::sold_for( $fila, $vendido );

			if ( $unidades <= 0 ) {
				continue;
			}

			// Días que aguanta al ritmo de la ventana. Sin stock es 0 y va primero.
			$diario = $unidades / $dias;

			$filas[] = array(
				'id'       => $fila['id'],
				'nombre'   => $fila['nombre'],
				'stock'    => $fila['cantidad'],
				'vendidas' => $unidades,
				'dias'     => $diario > 0 ? (int) floor( $fila['cantidad'] / $diario ) : 0,
				'costo'    => $fila['costo'],
				'minimo'   => $suyo,
			);
		}

		// A igual urgencia, primero lo que más se vende; y el nombre al final, para
		// que el orden sea el mismo en cada carga.
		$filas = mipos_sort_rows(
			$filas,
			'quedan' === $orden ? 'dias' : $orden,
			$dir,
			array(
				'vendidas' => 'desc',
				'nombre'   => 'asc',
			)
		);

		$total   = count( $filas );
		$paginas = max( 1, (int) ceil( $total / $limite ) );

		// Si se pide una página que ya no existe —se filtró más fino con el
		// número de página puesto en la URL— se cae a la última en vez de
		// mostrar una tabla vacía sin explicación.
		$pagina = min( $pagina, $paginas );

		return array(
			'filas'   => array_slice( $filas, ( $pagina - 1 ) * $limite, $limite ),
			'total'   => $total,
			'minimo'  => $minimo,
			'dias'    => $dias,
			'limite'  => $limite,
			'pagina'  => $pagina,
			'paginas' => $paginas,
			'orden'   => $orden,
			'dir'     => $dir,
		);
	}

	/**
	 * Las columnas por las que se puede ordenar "qué reponer".
	 *
	 * `quedan` ordena por los días que le quedan al stock, que en la fila es el
	 * campo `dias` — y `dias` a secas ya es el filtro de la ventana, así que se
	 * le da otro nombre para que la URL no diga dos cosas con la misma palabra.
	 *
	 * @return array clave => dirección de la primera vez.
	 */
	public static function restock_columns() {
		return array(
			'nombre'   => 'asc',
			'stock'    => 'asc',
			'vendidas' => 'desc',
			'quedan'   => 'asc',
			'costo'    => 'desc',
		);
	}

	/**
	 * Capital dormido: la plata metida en lo que no se mueve.
	 *
	 * El reverso de `to_restock()`. Aquel busca lo que se está acabando **de lo
	 * que se vende**; este busca lo contrario: lo que tiene stock y **no se
	 * vendió ni una unidad** en la ventana. Ordenado por plata parada, no por
	 * nombre ni por cantidad: veinte tornillos de cien pesos no son el problema,
	 * lo es la consola que lleva medio año en la repisa.
	 *
	 * Lo que no controla stock queda fuera: sin cantidad no hay plata que
	 * contar. Lo que está en cero también — no se vende, pero tampoco tiene
	 * nada parado.
	 *
	 * @param array $args dias, limite, pagina.
	 * @return array filas, total, parado, sin_costo, dias, limite, pagina, paginas.
	 */
	public static function dormant( $args = array() ) {
		$args = wp_parse_args(
			apply_filters( 'mipos_dormant_args', $args ),
			array(
				'dias'   => 60,
				'limite' => 10,
				'pagina' => 1,
				// Por omisión, lo que más plata tiene parada arriba: es la
				// pregunta del panel.
				'orden'  => 'parado',
				'dir'    => 'desc',
			)
		);

		$dias   = max( 1, (int) $args['dias'] );
		$limite = max( 1, (int) $args['limite'] );
		$pagina = max( 1, (int) $args['pagina'] );
		$elegido = mipos_parse_sort( $args['orden'] . '_' . $args['dir'], self::dormant_columns(), 'parado' );
		$orden   = $elegido['columna'];
		$dir     = $elegido['dir'];

		$hoy     = new DateTimeImmutable( 'now', wp_timezone() );
		$hasta   = $hoy->format( 'Y-m-d' );
		$desde   = $hoy->modify( '-' . $dias . ' days' )->format( 'Y-m-d' );
		$vendido = MIPOS_Products_Report::units_sold( $desde, $hasta );

		$filas     = array();
		$parado    = 0.0;
		$sin_costo = 0;

		foreach ( self::data()['filas'] as $fila ) {
			if ( null === $fila['cantidad'] || $fila['cantidad'] <= 0 ) {
				continue;
			}

			// Una sola unidad vendida en la ventana ya lo saca de la lista: la
			// pregunta es qué NO se mueve, no qué se mueve poco.
			if ( self::sold_for( $fila, $vendido ) > 0 ) {
				continue;
			}

			if ( $fila['costo'] <= 0 ) {
				$sin_costo ++;
			}

			$filas[] = array(
				'id'     => $fila['id'],
				'nombre' => $fila['nombre'],
				'stock'  => $fila['cantidad'],
				'costo'  => $fila['costo'],
				'precio' => $fila['precio'],
				'parado' => $fila['total_costo'],
			);

			$parado += $fila['total_costo'];
		}

		// Ordenar por la última venta necesita saberla de TODAS las filas, no solo
		// de las que se enseñan. Por eso se usa el ranking, que no carga pedidos.
		if ( 'ultima' === $orden ) {
			$rank = self::sold_rank( wp_list_pluck( $filas, 'id' ) );

			foreach ( $filas as $i => $fila ) {
				$filas[ $i ]['rank'] = isset( $rank[ $fila['id'] ] ) ? $rank[ $fila['id'] ] : 0;
			}
		}

		// A igual valor, primero lo que más unidades tiene —es lo que más espacio de
		// repisa ocupa— y el nombre al final, para que dos cargas de la misma
		// página no devuelvan órdenes distintos.
		$filas = mipos_sort_rows(
			$filas,
			'ultima' === $orden ? 'rank' : $orden,
			$dir,
			array(
				'stock'  => 'desc',
				'nombre' => 'asc',
			)
		);

		$total   = count( $filas );
		$paginas = max( 1, (int) ceil( $total / $limite ) );
		$pagina  = min( $pagina, $paginas );

		$pagina_filas = array_slice( $filas, ( $pagina - 1 ) * $limite, $limite );

		// La última venta, **solo de las filas que se van a enseñar**. Es lo que
		// deja comprobar de un vistazo que el panel tiene razón: sin fecha, un
		// producto que se vendió hace setenta días aparece con toda la razón del
		// mundo y parece un error.
		$ultimas = self::last_sold( wp_list_pluck( $pagina_filas, 'id' ) );

		foreach ( $pagina_filas as $i => $fila ) {
			$pagina_filas[ $i ]['ultima_venta'] = isset( $ultimas[ $fila['id'] ] ) ? $ultimas[ $fila['id'] ] : '';
		}

		return array(
			'filas'     => $pagina_filas,
			'total'     => $total,
			// La suma es de TODO lo dormido, no solo de la página que se ve.
			'parado'    => mipos_round( $parado ),
			'sin_costo' => $sin_costo,
			'dias'      => $dias,
			'limite'    => $limite,
			'pagina'    => $pagina,
			'paginas'   => $paginas,
			'orden'     => $orden,
			'dir'       => $dir,
		);
	}

	/**
	 * Las columnas por las que se puede ordenar el capital dormido.
	 *
	 * La clave es el campo de la fila; el valor, hacia dónde ordena la **primera**
	 * vez que se toca. Las cifras empiezan de mayor a menor —lo más caro, lo que
	 * más stock tiene— y el nombre de la A a la Z.
	 *
	 * **La fecha va al revés que cualquier otra fecha**: de la más vieja a la más
	 * nueva, con lo que nunca se vendió arriba del todo. Este panel no pregunta
	 * qué se vendió último sino qué lleva más tiempo sin venderse, y esa es la
	 * respuesta.
	 *
	 * @return array
	 */
	public static function dormant_columns() {
		return array(
			'nombre' => 'asc',
			'stock'  => 'desc',
			'costo'  => 'desc',
			'parado' => 'desc',
			'precio' => 'desc',
			'ultima' => 'asc',
		);
	}

	/**
	 * Entrega la página del informe.
	 */
	public function output() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_inventory_report' );

		nocache_headers();
		$this->render( self::data() );
	}

	/**
	 * El mismo informe, pero en CSV para abrir con Excel.
	 *
	 * Arriba va el mismo bloque de encabezado que traía el archivo de
	 * inventario del sistema anterior (tienda, teléfono, cuántos productos, cuánto vale)
	 * y después la tabla, para que se lea igual que aquellos.
	 */
	public function output_csv() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_inventory_csv' );

		$datos    = self::data();
		$negocio  = MIPOS_Settings::get( 'receipt_business', get_bloginfo( 'name' ) );
		$telefono = MIPOS_Settings::get( 'receipt_phone', '' );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=inventario-' . wp_date( 'Y-m-d' ) . '.csv' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$sep = mipos_csv_start( $out );

		fputcsv( $out, array( mipos_csv_cell( $negocio ) ), $sep );

		if ( $telefono ) {
			fputcsv( $out, array( __( 'Teléfono:', 'mipos' ), mipos_csv_cell( $telefono ) ), $sep );
		}

		fputcsv( $out, array( __( 'Productos:', 'mipos' ), $datos['productos'] ), $sep );
		fputcsv( $out, array( __( 'Unidades en stock:', 'mipos' ), $datos['unidades'] ), $sep );
		fputcsv( $out, array( __( 'Costo total de inventario:', 'mipos' ), mipos_csv_number( $datos['costo_total'] ) ), $sep );
		fputcsv( $out, array( __( 'Precio total de venta:', 'mipos' ), mipos_csv_number( $datos['precio_total'] ) ), $sep );
		fputcsv( $out, array( __( 'Ganancia si se vende todo:', 'mipos' ), mipos_csv_number( $datos['ganancia'] ) ), $sep );
		fputcsv( $out, array( __( 'Generado:', 'mipos' ), wp_date( 'd-m-Y H:i' ) ), $sep );
		fputcsv( $out, array(), $sep );

		fputcsv(
			$out,
			array(
				__( 'Producto', 'mipos' ),
				__( 'Cantidad', 'mipos' ),
				__( 'Costo unitario', 'mipos' ),
				__( 'Precio unitario', 'mipos' ),
				__( 'Costo inventario', 'mipos' ),
				__( 'Precio inventario', 'mipos' ),
			),
			$sep
		);

		foreach ( $datos['filas'] as $fila ) {
			fputcsv(
				$out,
				array(
					mipos_csv_cell( $fila['nombre'] ),
					// Vacío y no 0: el producto no lleva control de stock, que
					// no es lo mismo que tener cero unidades.
					null === $fila['cantidad'] ? '' : $fila['cantidad'],
					mipos_csv_number( $fila['costo'] ),
					mipos_csv_number( $fila['precio'] ),
					mipos_csv_number( $fila['total_costo'] ),
					mipos_csv_number( $fila['total_precio'] ),
				),
				$sep
			);
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/**
	 * Dibuja la página y termina la petición.
	 *
	 * @param array $datos Salida de data().
	 */
	private function render( $datos ) {
		$negocio  = MIPOS_Settings::get( 'receipt_business', get_bloginfo( 'name' ) );
		$telefono = MIPOS_Settings::get( 'receipt_phone', '' );
		$direccion = MIPOS_Settings::get( 'receipt_address', '' );
		$generado = wp_date( 'd-m-Y H:i' );

		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php esc_html_e( 'Informe de inventario', 'mipos' ); ?></title>
	<style>
		@page { size: A4 portrait; margin: 14mm 12mm; }

		* { box-sizing: border-box; }

		body {
			font: 11px/1.4 -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
			color: #1d2327;
			background: #f0f0f1;
			margin: 0;
			padding: 20px;
		}

		.hoja {
			background: #fff;
			max-width: 210mm;
			margin: 0 auto;
			padding: 18mm 14mm;
			box-shadow: 0 1px 6px rgba( 0, 0, 0, 0.15 );
		}

		h1 { font-size: 19px; margin: 0 0 10px; font-weight: 600; }

		.tienda { margin-bottom: 14px; }
		.tienda strong { display: block; font-size: 13px; }
		.tienda span { display: block; color: #50575e; }

		.meta {
			display: flex;
			flex-wrap: wrap;
			gap: 18px;
			border-top: 1px solid #dcdcde;
			border-bottom: 1px solid #dcdcde;
			padding: 8px 0;
			margin-bottom: 14px;
			color: #50575e;
		}

		/* Bloque de totales, con el mismo aire que el balance del sistema anterior. */
		.totales { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
		.totales td { padding: 5px 0; }
		.totales .valor { text-align: right; font-weight: 600; white-space: nowrap; }
		.totales .signo { width: 18px; text-align: center; color: #646970; }
		.totales tr.final td { border-top: 2px solid #1d2327; font-size: 14px; padding-top: 8px; }

		table.detalle { width: 100%; border-collapse: collapse; }

		table.detalle th {
			text-align: left;
			font-size: 10px;
			text-transform: uppercase;
			letter-spacing: 0.04em;
			color: #50575e;
			border-bottom: 1.5px solid #1d2327;
			padding: 6px 4px;
		}

		table.detalle td {
			padding: 4px;
			border-bottom: 1px solid #ececec;
			vertical-align: top;
		}

		table.detalle tbody tr:nth-child(even) { background: #fafafa; }

		.num { text-align: right; white-space: nowrap; }
		.sin { color: #8c8f94; }

		tfoot th {
			border-top: 1.5px solid #1d2327;
			border-bottom: 0;
			padding-top: 8px;
			font-size: 11px;
			text-transform: none;
			color: #1d2327;
		}

		.nota { margin-top: 14px; color: #646970; font-size: 10px; }

		.barra {
			max-width: 210mm;
			margin: 0 auto 14px;
			display: flex;
			gap: 8px;
			align-items: center;
		}

		.barra button, .barra a {
			font: inherit;
			font-size: 13px;
			padding: 9px 16px;
			border-radius: 4px;
			border: 1px solid #2271b1;
			background: #2271b1;
			color: #fff;
			cursor: pointer;
			text-decoration: none;
		}

		.barra a.sec { background: #fff; color: #2271b1; }

		@media print {
			body { background: #fff; padding: 0; }
			.hoja { box-shadow: none; max-width: none; margin: 0; padding: 0; }
			.barra { display: none; }
			table.detalle { font-size: 9.5px; }
			table.detalle thead { display: table-header-group; }
			table.detalle tr { break-inside: avoid; }
		}
	</style>
</head>
<body>

	<div class="barra">
		<button type="button" onclick="window.print()"><?php esc_html_e( 'Guardar como PDF o imprimir', 'mipos' ); ?></button>
		<a class="sec" href="<?php echo esc_url( admin_url( 'admin.php?page=mipos-reportes' ) ); ?>"><?php esc_html_e( 'Volver a Reportes', 'mipos' ); ?></a>
	</div>

	<div class="hoja">
		<h1><?php esc_html_e( 'Informe de inventario', 'mipos' ); ?></h1>

		<div class="tienda">
			<strong><?php echo esc_html( $negocio ); ?></strong>
			<?php if ( $direccion ) : ?>
				<span><?php echo esc_html( $direccion ); ?></span>
			<?php endif; ?>
			<?php if ( $telefono ) : ?>
				<span><?php echo esc_html( $telefono ); ?></span>
			<?php endif; ?>
		</div>

		<div class="meta">
			<span><?php printf( esc_html__( 'Generado: %s', 'mipos' ), esc_html( $generado ) ); ?></span>
			<span><?php printf( esc_html__( 'Productos: %s', 'mipos' ), esc_html( number_format_i18n( $datos['productos'] ) ) ); ?></span>
			<span><?php printf( esc_html__( 'Unidades en stock: %s', 'mipos' ), esc_html( number_format_i18n( $datos['unidades'] ) ) ); ?></span>
		</div>

		<table class="totales">
			<tr>
				<td><?php esc_html_e( 'Precio total de venta', 'mipos' ); ?></td>
				<td class="valor"><?php echo esc_html( mipos_price_text( $datos['precio_total'] ) ); ?></td>
				<td class="signo">&minus;</td>
			</tr>
			<tr>
				<td><?php esc_html_e( 'Costo total del inventario', 'mipos' ); ?></td>
				<td class="valor"><?php echo esc_html( mipos_price_text( $datos['costo_total'] ) ); ?></td>
				<td class="signo">=</td>
			</tr>
			<tr class="final">
				<td><?php esc_html_e( 'Ganancia si se vende todo', 'mipos' ); ?></td>
				<td class="valor"><?php echo esc_html( mipos_price_text( $datos['ganancia'] ) ); ?></td>
				<td class="signo"></td>
			</tr>
		</table>

		<table class="detalle">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Producto', 'mipos' ); ?></th>
					<th class="num"><?php esc_html_e( 'Cant.', 'mipos' ); ?></th>
					<th class="num"><?php esc_html_e( 'Costo unitario', 'mipos' ); ?></th>
					<th class="num"><?php esc_html_e( 'Precio unitario', 'mipos' ); ?></th>
					<th class="num"><?php esc_html_e( 'Costo inventario', 'mipos' ); ?></th>
					<th class="num"><?php esc_html_e( 'Precio inventario', 'mipos' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $datos['filas'] as $fila ) : ?>
					<tr>
						<td><?php echo esc_html( $fila['nombre'] ); ?></td>
						<td class="num">
							<?php if ( null === $fila['cantidad'] ) : ?>
								<span class="sin"><?php esc_html_e( 'sin control', 'mipos' ); ?></span>
							<?php else : ?>
								<?php echo esc_html( number_format_i18n( $fila['cantidad'] ) ); ?>
							<?php endif; ?>
						</td>
						<td class="num"><?php echo esc_html( mipos_price_text( $fila['costo'] ) ); ?></td>
						<td class="num"><?php echo esc_html( mipos_price_text( $fila['precio'] ) ); ?></td>
						<td class="num"><?php echo esc_html( mipos_price_text( $fila['total_costo'] ) ); ?></td>
						<td class="num"><?php echo esc_html( mipos_price_text( $fila['total_precio'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
			<tfoot>
				<tr>
					<th><?php esc_html_e( 'Total', 'mipos' ); ?></th>
					<th class="num"><?php echo esc_html( number_format_i18n( $datos['unidades'] ) ); ?></th>
					<th class="num"></th>
					<th class="num"></th>
					<th class="num"><?php echo esc_html( mipos_price_text( $datos['costo_total'] ) ); ?></th>
					<th class="num"><?php echo esc_html( mipos_price_text( $datos['precio_total'] ) ); ?></th>
				</tr>
			</tfoot>
		</table>

		<?php if ( $datos['sin_costo'] || $datos['sin_control'] ) : ?>
			<p class="nota">
				<?php if ( $datos['sin_costo'] ) : ?>
					<?php
					printf(
						/* translators: number of products without cost */
						esc_html__( '%s productos no tienen costo cargado: entran al informe con costo 0, así que la ganancia sale más alta de lo real.', 'mipos' ),
						esc_html( number_format_i18n( $datos['sin_costo'] ) )
					);
					?>
				<?php endif; ?>
				<?php if ( $datos['sin_control'] ) : ?>
					<?php
					printf(
						/* translators: number of products without stock control */
						esc_html__( '%s productos no llevan control de stock y no suman al valor del inventario.', 'mipos' ),
						esc_html( number_format_i18n( $datos['sin_control'] ) )
					);
					?>
				<?php endif; ?>
			</p>
		<?php endif; ?>
	</div>

</body>
</html>
		<?php
		exit;
	}
}
