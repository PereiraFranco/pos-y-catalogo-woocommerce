<?php
/**
 * Gastos del negocio.
 *
 * Distinción importante: la mercadería que compras al proveedor NO es un gasto
 * operativo del período, porque su costo ya entra en el reporte cuando el
 * producto se vende (costo de lo vendido). Se guarda igual para tener el
 * historial de compras, pero se excluye del cálculo de utilidad para no
 * contarla dos veces.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registro de gastos.
 */
class MIPOS_Expenses {

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_post_mipos_save_expense', array( $this, 'handle_save' ) );
		add_action( 'admin_post_mipos_expenses_csv', array( $this, 'export_csv' ) );
		add_action( 'admin_post_mipos_rename_supplier', array( $this, 'handle_rename_supplier' ) );
		add_action( 'admin_post_mipos_withdraw_cash', array( $this, 'handle_withdraw' ) );
		add_action( 'admin_post_mipos_waste', array( $this, 'handle_waste' ) );
		add_action( 'admin_post_mipos_delete_expense', array( $this, 'handle_delete' ) );
	}

	/**
	 * Categorías disponibles.
	 *
	 * @return array
	 */
	/**
	 * Con qué se puede pagar un gasto.
	 *
	 * **No son los del POS.** Esa lista incluye "Fiado (cuenta del cliente)", y
	 * pagar el arriendo con la cuenta de un cliente no significa nada. Además,
	 * el corte cuenta como efectivo lo que tenga `cash` o vacío, así que una
	 * palabra inventada acá saldría del cajón sin que nadie lo vea.
	 *
	 * @return array clave => etiqueta.
	 */
	public static function payment_methods() {
		return array(
			'cash'     => __( 'Efectivo', 'mipos' ),
			'debit'    => __( 'Débito', 'mipos' ),
			'credit'   => __( 'Crédito', 'mipos' ),
			'transfer' => __( 'Transferencia', 'mipos' ),
		);
	}

	/**
	 * Deja el nombre de un proveedor en su forma canónica.
	 *
	 * Solo los espacios: se recortan las puntas y los de en medio se juntan en
	 * uno. Medido en la base, esa es la única diferencia que la colación **no**
	 * perdona —mayúsculas y tildes sí las agrupa—, o sea la única que parte un
	 * proveedor en dos sin que se note.
	 *
	 * No se toca nada más: "Distribuidora" y "Distrib." son dos nombres
	 * distintos y solo él sabe si son el mismo, para eso está "Renombrar".
	 *
	 * @param string $nombre Lo que se escribió.
	 * @return string
	 */
	public static function normalizar_proveedor( $nombre ) {
		return trim( preg_replace( '/\s+/u', ' ', (string) $nombre ) );
	}

	/**
	 * A quién le compró y cuánto, en el período.
	 *
	 * Una consulta. Agrupa por el nombre tal como está escrito, y la colación
	 * de la columna se encarga de que mayúsculas y tildes no partan a nadie en
	 * dos.
	 *
	 * @param string $from Desde.
	 * @param string $to   Hasta.
	 * @return array Filas con nombre, compras, total, mercaderia y ultima.
	 */
	public static function suppliers( $from, $to ) {
		global $wpdb;

		$table = MIPOS_Install::expenses_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$filas = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT supplier AS nombre,
					COUNT(*) AS compras,
					SUM( amount ) AS total,
					SUM( CASE WHEN category = 'mercaderia' THEN amount ELSE 0 END ) AS mercaderia,
					MAX( expense_date ) AS ultima
				FROM {$table}
				WHERE expense_date BETWEEN %s AND %s
					AND TRIM( supplier ) <> ''
				GROUP BY supplier
				ORDER BY total DESC",
				$from,
				$to
			)
		);

		$out = array();

		foreach ( $filas as $fila ) {
			$out[] = array(
				'nombre'     => $fila->nombre,
				'compras'    => (int) $fila->compras,
				'total'      => (float) $fila->total,
				'mercaderia' => (float) $fila->mercaderia,
				'ultima'     => $fila->ultima,
				'dias'       => mipos_days_since( $fila->ultima ),
			);
		}

		return $out;
	}

	/**
	 * Las columnas por las que se puede ordenar la tabla de proveedores.
	 *
	 * @return array clave => dirección de la primera vez.
	 */
	public static function supplier_columns() {
		return array(
			'nombre'  => 'asc',
			'compras' => 'desc',
			'total'   => 'desc',
			'ultima'  => 'desc',
		);
	}

	/**
	 * Los nombres de proveedor ya usados, para no volver a escribirlos.
	 *
	 * De todas las fechas y no solo del período: la lista está para elegir el
	 * de siempre, y el de siempre puede no haber venido este mes.
	 *
	 * @return array
	 */
	public static function supplier_names() {
		global $wpdb;

		$table = MIPOS_Install::expenses_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_col(
			"SELECT supplier FROM {$table}
			WHERE TRIM( supplier ) <> ''
			GROUP BY supplier
			ORDER BY COUNT(*) DESC, supplier ASC
			LIMIT 200"
		);
	}

	/**
	 * Junta un proveedor con otro nombre.
	 *
	 * El `WHERE` va por la colación de la columna, así que renombrar
	 * "distribuidora sur" se lleva también a "Distribuidora Sur": eso es
	 * exactamente lo que se quiere al juntar variantes.
	 *
	 * @param string $de Nombre actual.
	 * @param string $a  Nombre nuevo.
	 * @return int|WP_Error Cuántas filas cambiaron.
	 */
	public static function rename_supplier( $de, $a ) {
		global $wpdb;

		$de = self::normalizar_proveedor( $de );
		$a  = self::normalizar_proveedor( $a );

		if ( '' === $de || '' === $a ) {
			return new WP_Error( 'mipos_sin_nombre', __( 'Hace falta el proveedor que quieres cambiar y el nombre nuevo.', 'mipos' ) );
		}

		if ( $de === $a ) {
			return new WP_Error( 'mipos_mismo_nombre', __( 'Ese es el mismo nombre que ya tiene.', 'mipos' ) );
		}

		$tabla = MIPOS_Install::expenses_table();

		// Cuántas **calzan**, antes de tocarlas. `$wpdb->update()` devuelve las
		// que CAMBIARON, y con la colación de la columna el `WHERE` es insensible
		// a mayúsculas: renombrar "distribuidora sur" a "Distribuidora Sur"
		// cuando las filas ya dicen eso calza con todas y cambia cero, o sea que
		// informaría "0 gastos" habiéndolas tocado todas. Y 0 tiene que seguir
		// significando "ese nombre ya no estaba".
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$calzan = (int) $wpdb->get_var(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "SELECT COUNT(*) FROM {$tabla} WHERE supplier = %s", $de )
		);

		$filas = $wpdb->update(
			$tabla,
			array( 'supplier' => $a ),
			array( 'supplier' => $de ),
			array( '%s' ),
			array( '%s' )
		);

		if ( false === $filas ) {
			return new WP_Error( 'mipos_no_renombra', __( 'No se pudo cambiar el nombre.', 'mipos' ) );
		}

		return $calzan;
	}

	/**
	 * Cambia el nombre de un proveedor desde la pantalla de Gastos.
	 */
	public function handle_rename_supplier() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_rename_supplier' );

		$de = isset( $_POST['de'] ) ? sanitize_text_field( wp_unslash( $_POST['de'] ) ) : '';
		$a  = isset( $_POST['a'] ) ? sanitize_text_field( wp_unslash( $_POST['a'] ) ) : '';

		$hecho = self::rename_supplier( $de, $a );

		if ( is_wp_error( $hecho ) ) {
			$this->back( '', $hecho->get_error_message() );
		}

		$this->back( 'supplier_renamed', '', array( 'mipos_filas' => (int) $hecho ) );
	}

	/**
	 * Las categorías de gasto.
	 *
	 * @return array
	 */
	public static function categories() {
		return apply_filters(
			'mipos_expense_categories',
			array(
				'mercaderia'   => __( 'Mercadería (compra a proveedor)', 'mipos' ),
				'arriendo'     => __( 'Arriendo', 'mipos' ),
				'servicios'    => __( 'Servicios (luz, agua, internet)', 'mipos' ),
				'sueldos'      => __( 'Sueldos', 'mipos' ),
				'marketing'    => __( 'Publicidad y ferias', 'mipos' ),
				'equipamiento' => __( 'Equipamiento del local', 'mipos' ),
				'software'     => __( 'Software y comisiones', 'mipos' ),
				'impuestos'    => __( 'Impuestos y permisos', 'mipos' ),
				'merma'        => __( 'Mermas (roto, vencido, perdido)', 'mipos' ),
				'retiro'       => __( 'Retiro de efectivo', 'mipos' ),
				'otros'        => __( 'Otros', 'mipos' ),
			)
		);
	}

	/**
	 * Nombre legible de una categoría.
	 *
	 * @param string $key Clave.
	 * @return string
	 */
	public static function category_label( $key ) {
		$all = self::categories();
		return isset( $all[ $key ] ) ? $all[ $key ] : $key;
	}

	/**
	 * Inserta o actualiza un gasto.
	 *
	 * @param array $data Datos.
	 * @param int   $id   ID a actualizar.
	 * @return int|WP_Error
	 */
	public static function save( $data, $id = 0 ) {
		global $wpdb;

		$amount = isset( $data['amount'] ) ? (float) wc_format_decimal( $data['amount'] ) : 0;

		if ( $amount <= 0 ) {
			return new WP_Error( 'mipos_bad_amount', __( 'El gasto debe tener un monto mayor que cero.', 'mipos' ) );
		}

		$date = isset( $data['date'] ) ? sanitize_text_field( $data['date'] ) : '';

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$date = wp_date( 'Y-m-d' );
		}

		$category = isset( $data['category'] ) ? sanitize_key( $data['category'] ) : 'otros';

		if ( ! isset( self::categories()[ $category ] ) ) {
			$category = 'otros';
		}

		$fields = array(
			'expense_date' => $date,
			'category'     => $category,
			'description'  => isset( $data['description'] ) ? sanitize_text_field( $data['description'] ) : '',
			'supplier'     => isset( $data['supplier'] ) ? self::normalizar_proveedor( sanitize_text_field( $data['supplier'] ) ) : '',
			'amount'       => $amount,
			'method'       => self::medio_valido( isset( $data['method'] ) ? $data['method'] : '' ),
			'source'       => isset( $data['source'] ) ? sanitize_key( $data['source'] ) : '',
		);

		$formats = array( '%s', '%s', '%s', '%s', '%f', '%s', '%s' );

		if ( $id ) {
			$wpdb->update( MIPOS_Install::expenses_table(), $fields, array( 'id' => (int) $id ), $formats, array( '%d' ) );
			return (int) $id;
		}

		$fields['created_by'] = get_current_user_id();
		$fields['created_at'] = current_time( 'mysql' );
		$formats[]            = '%d';
		$formats[]            = '%s';

		$wpdb->insert( MIPOS_Install::expenses_table(), $fields, $formats );

		return (int) $wpdb->insert_id;
	}

	/**
	 * Guarda los productos que entraron con una compra de mercadería.
	 *
	 * Hace tres cosas por cada línea: la anota, **sube el stock** y **deja el
	 * costo del producto en lo que se pagó esta vez**. Cambiar el costo no
	 * toca los reportes viejos: cada venta guardó su propio costo del momento
	 * en `_mipos_unit_cost`, así que solo cambian los márgenes de aquí en
	 * adelante.
	 *
	 * @param int   $expense_id Gasto al que pertenecen.
	 * @param array $lines      Cada una con product_id, qty, unit_cost y, si
	 *                          hubo descuento, list_cost (el costo de lista).
	 * @return array Resumen: cuántas líneas entraron y el total.
	 */
	public static function save_items( $expense_id, $lines ) {
		global $wpdb;

		$expense_id = (int) $expense_id;
		$guardadas  = 0;
		$total      = 0.0;

		foreach ( (array) $lines as $line ) {
			$product_id = isset( $line['product_id'] ) ? (int) $line['product_id'] : 0;
			$qty        = isset( $line['qty'] ) ? (float) wc_format_decimal( $line['qty'] ) : 0;
			$unit_cost  = isset( $line['unit_cost'] ) ? (float) wc_format_decimal( $line['unit_cost'] ) : 0;
			$list_cost  = isset( $line['list_cost'] ) ? (float) wc_format_decimal( $line['list_cost'] ) : 0;
			$product    = $product_id ? wc_get_product( $product_id ) : null;

			if ( ! $product || $qty <= 0 ) {
				continue;
			}

			$wpdb->insert(
				MIPOS_Install::expense_items_table(),
				array(
					'expense_id' => $expense_id,
					'product_id' => $product_id,
					'qty'        => $qty,
					'unit_cost'  => $unit_cost,
					// El de lista queda también en la LÍNEA, no solo pisando el
					// meta del producto: si no, la compra del mes pasado no
					// puede decir a cómo lo tenía el proveedor entonces.
					'list_cost'  => $list_cost,
					'created_at' => current_time( 'mysql' ),
				),
				array( '%d', '%d', '%f', '%f', '%f', '%s' )
			);

			self::mover_stock( $product, $qty );

			$cambiado = false;

			if ( $unit_cost > 0 ) {
				$product->update_meta_data( MIPOS_Product_Fields::COST_KEY, $unit_cost );
				$cambiado = true;
			}

			// El costo de lista, para que la próxima compra arranque del precio
			// del proveedor y no del que quedó con el descuento de esta.
			if ( $list_cost > 0 ) {
				$product->update_meta_data( MIPOS_Product_Fields::LIST_COST_KEY, $list_cost );
				$cambiado = true;
			}

			if ( $cambiado ) {
				$product->save();
			}

			$guardadas++;
			$total += $qty * $unit_cost;
		}

		return array(
			'lines' => $guardadas,
			'total' => mipos_round( $total ),
		);
	}

	/**
	 * Suma (o resta, con cantidad negativa) unidades al stock del producto.
	 *
	 * Solo toca los productos que llevan control de stock; en los que no, la
	 * cantidad comprada no significa nada.
	 *
	 * @param WC_Product $product Producto.
	 * @param float      $qty     Positivo entra, negativo sale.
	 */
	private static function mover_stock( $product, $qty ) {
		if ( ! $product->managing_stock() ) {
			return;
		}

		wc_update_product_stock( $product, abs( $qty ), $qty >= 0 ? 'increase' : 'decrease' );
	}

	/**
	 * Productos que entraron con un gasto.
	 *
	 * @param int $expense_id Gasto.
	 * @return array
	 */
	public static function items( $expense_id ) {
		global $wpdb;

		$table = MIPOS_Install::expense_items_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE expense_id = %d ORDER BY id", (int) $expense_id ) );
	}

	/**
	 * Cuántos productos y cuántas unidades trajo cada compra, para un montón de
	 * gastos **de una vez**.
	 *
	 * `items()` sirve para uno solo; pedirlo dentro del bucle de un listado
	 * sería una consulta por fila.
	 *
	 * @param array $expense_ids Ids de gasto.
	 * @return array expense_id => array( 'lineas' => int, 'unidades' => float ).
	 */
	public static function items_for_expenses( $expense_ids ) {
		global $wpdb;

		$expense_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $expense_ids ) ) ) );

		if ( ! $expense_ids ) {
			return array();
		}

		$table  = MIPOS_Install::expense_items_table();
		$marcas = implode( ',', array_fill( 0, count( $expense_ids ), '%d' ) );

		// Una consulta para TODAS las compras de la página, con el nombre del
		// producto de paso. Un `wc_get_product()` por línea era el camino fácil
		// y la trampa 7 de este proyecto.
		//
		// El JOIN es LEFT a propósito: si el producto se borró después, la línea
		// tiene que salir igual — la compra ocurrió —, solo que sin nombre.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT i.expense_id, i.product_id, i.qty, i.unit_cost, p.post_title AS nombre
				FROM {$table} i
				LEFT JOIN {$wpdb->posts} p ON p.ID = i.product_id
				WHERE i.expense_id IN ( {$marcas} )
				ORDER BY i.id ASC",
				$expense_ids
			)
		);

		$out = array();

		foreach ( $rows as $row ) {
			$out[ (int) $row->expense_id ][] = array(
				'product_id' => (int) $row->product_id,
				'nombre'     => (string) $row->nombre,
				'qty'        => (float) $row->qty,
				'unit_cost'  => (float) $row->unit_cost,
			);
		}

		return $out;
	}

	/**
	 * Cuántas líneas y cuántas unidades trajo cada compra.
	 *
	 * @param array $expense_ids Gastos.
	 * @return array
	 */
	public static function items_by_expense( $expense_ids ) {
		global $wpdb;

		$expense_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $expense_ids ) ) ) );

		if ( ! $expense_ids ) {
			return array();
		}

		$table  = MIPOS_Install::expense_items_table();
		$marcas = implode( ',', array_fill( 0, count( $expense_ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT expense_id, COUNT(*) AS lineas, COALESCE( SUM( qty ), 0 ) AS unidades
				FROM {$table}
				WHERE expense_id IN ( {$marcas} )
				GROUP BY expense_id",
				$expense_ids
			)
		);

		$out = array();

		foreach ( $rows as $row ) {
			$out[ (int) $row->expense_id ] = array(
				'lineas'   => (int) $row->lineas,
				'unidades' => (float) $row->unidades,
			);
		}

		return $out;
	}

	/**
	 * Elimina un gasto.
	 *
	 * Si era una compra de mercadería, **devuelve el stock** que había entrado.
	 * El costo del producto no se revierte: no sabemos cuál era antes, y de
	 * todas formas el último precio pagado sigue siendo la mejor referencia.
	 *
	 * @param int $id ID.
	 */
	public static function delete( $id ) {
		global $wpdb;

		$id = (int) $id;

		foreach ( self::items( $id ) as $item ) {
			$product = wc_get_product( (int) $item->product_id );

			if ( $product ) {
				self::mover_stock( $product, -1 * (float) $item->qty );
			}
		}

		$wpdb->delete( MIPOS_Install::expense_items_table(), array( 'expense_id' => $id ), array( '%d' ) );
		$wpdb->delete( MIPOS_Install::expenses_table(), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Gastos que vienen de otro sistema y no se cuentan en la utilidad.
	 *
	 * Las ventas de esos períodos viven en la pantalla Histórico, no como
	 * pedidos de WooCommerce. Si Reportes restara estos gastos mostraría
	 * pérdidas falsas, porque estaría restando el gasto sin sumar la venta.
	 */
	const IMPORTED = 'historico';

	/**
	 * Retiro de efectivo que NO es un gasto del negocio.
	 *
	 * Sacar plata del cajón para llevarla al banco o guardarla baja el efectivo
	 * en caja, pero la plata sigue siendo del negocio: contarla como gasto
	 * mostraría una pérdida que no existe. Por eso Reportes la deja fuera de la
	 * utilidad, igual que hace con los gastos importados.
	 *
	 * El corte de caja sí la cuenta: ahí lo que importa es cuánto efectivo
	 * quedó en el cajón.
	 *
	 * Cuando el retiro sí es un gasto de verdad, se guarda sin esta marca y
	 * cuenta como cualquier otro.
	 */
	const WITHDRAWAL = 'retiro';

	/**
	 * Mercadería perdida.
	 *
	 * Es un gasto de verdad —esa plata no vuelve— así que **sí baja la
	 * ganancia**, a diferencia del retiro. Lleva marca propia porque **no mueve
	 * el cajón**: no salió plata, se perdió stock, y el corte de caja tiene que
	 * saber distinguirlo (ver `MIPOS_Cutoff::expense_totals()`).
	 *
	 * @var string
	 */
	const WASTE = 'merma';

	/**
	 * El histórico de compras de cada producto, en UNA consulta.
	 *
	 * Devuelve una fila por producto comprado alguna vez con TODAS sus compras
	 * en `compras`, de la más nueva a la más vieja, cada una con su propia
	 * variación contra la que la precede. `ultima`, `previa` y `variacion` son
	 * atajos a las dos primeras, que es lo que va en la fila de la tabla.
	 *
	 * `minimo` y `maximo` son lo más barato y lo más caro que se pagó por él:
	 * sirven para saber si la última compra fue un mal día o el precio de ahora.
	 *
	 * Una sola consulta y `LEFT JOIN` al título: nada de `wc_get_product()`
	 * dentro del bucle, que es la trampa 7 y lo que haría inservible esta
	 * pantalla en cuanto haya unos cientos de productos.
	 *
	 * **Lo que NO aparece**, y hay que decirlo en la pantalla o los números
	 * mienten: las compras importadas del sistema anterior nunca tuvieron
	 * líneas, y borrar un gasto borra las suyas.
	 *
	 * @param array $args buscar, orden ('variacion'|'nombre'|'fecha').
	 * @return array Filas listas para pintar.
	 */
	public static function price_history( $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'buscar' => '',
				'orden'  => 'variacion',
			)
		);

		$items    = MIPOS_Install::expense_items_table();
		$expenses = MIPOS_Install::expenses_table();

		$sql = "SELECT i.product_id, i.qty, i.unit_cost, i.list_cost,
				e.expense_date, e.supplier, e.description, e.id AS expense_id,
				p.post_title AS nombre
			FROM {$items} i
			INNER JOIN {$expenses} e ON e.id = i.expense_id
			LEFT JOIN {$wpdb->posts} p ON p.ID = i.product_id
			ORDER BY i.product_id ASC, e.expense_date DESC, i.id DESC";

		$rows = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery

		$buscar = trim( (string) $args['buscar'] );
		$out    = array();

		foreach ( $rows as $row ) {
			$id = (int) $row->product_id;

			if ( ! isset( $out[ $id ] ) ) {
				$out[ $id ] = array(
					'id'      => $id,
					'nombre'  => $row->nombre ? wp_strip_all_tags( $row->nombre ) : '',
					'compras' => array(),
				);
			}

			$out[ $id ]['compras'][] = array(
				'expense_id' => (int) $row->expense_id,
				'fecha'      => $row->expense_date,
				'proveedor'  => $row->supplier,
				'detalle'    => $row->description,
				'qty'        => (float) $row->qty,
				'costo'      => (float) $row->unit_cost,
				'lista'      => (float) $row->list_cost,
			);
		}

		foreach ( $out as $id => $fila ) {
			// Un producto borrado deja sus líneas huérfanas: sin título no se
			// puede ni nombrar ni buscar, pero el número sigue siendo cierto.
			if ( '' === $fila['nombre'] ) {
				$out[ $id ]['nombre'] = __( '(producto borrado)', 'mipos' );
			}

			if ( '' !== $buscar && false === stripos( $out[ $id ]['nombre'], $buscar ) ) {
				unset( $out[ $id ] );
				continue;
			}

			$compras = $fila['compras'];
			$costos  = array();

			// La variación de CADA compra contra la suya anterior, y no solo la de
			// la última: la lista viene de la más nueva a la más vieja, así que la
			// anterior de cada una es la siguiente del arreglo. Sin una anterior no
			// hay con qué comparar: null y no cero, que se leería como "no cambió".
			foreach ( $compras as $i => $compra ) {
				$vieja = isset( $compras[ $i + 1 ] ) ? $compras[ $i + 1 ] : null;

				$compras[ $i ]['variacion'] = ( $vieja && $vieja['costo'] > 0 )
					? ( ( $compra['costo'] - $vieja['costo'] ) / $vieja['costo'] ) * 100
					: null;

				// El cero no es un precio: es una línea anotada sin costo, y
				// metida en el mínimo diría que alguna vez salió gratis.
				if ( $compra['costo'] > 0 ) {
					$costos[] = (float) $compra['costo'];
				}
			}

			$out[ $id ]['compras']   = $compras;
			$out[ $id ]['veces']     = count( $compras );
			$out[ $id ]['ultima']    = $compras[0];
			$out[ $id ]['previa']    = isset( $compras[1] ) ? $compras[1] : null;
			$out[ $id ]['unidades']  = array_sum( wp_list_pluck( $compras, 'qty' ) );
			$out[ $id ]['variacion'] = $compras[0]['variacion'];
			$out[ $id ]['minimo']    = $costos ? min( $costos ) : 0.0;
			$out[ $id ]['maximo']    = $costos ? max( $costos ) : 0.0;
		}

		$orden = $args['orden'];

		uasort(
			$out,
			function ( $a, $b ) use ( $orden ) {
				if ( 'nombre' === $orden ) {
					return strcasecmp( $a['nombre'], $b['nombre'] );
				}

				if ( 'fecha' === $orden ) {
					return strcmp( $b['ultima']['fecha'], $a['ultima']['fecha'] );
				}

				// Por variación: primero lo que más subió. Los que no tienen con
				// qué comparar van al final, no arriba con un cero inventado.
				$va = null === $a['variacion'] ? -INF : $a['variacion'];
				$vb = null === $b['variacion'] ? -INF : $b['variacion'];

				if ( $va === $vb ) {
					return strcasecmp( $a['nombre'], $b['nombre'] );
				}

				return $vb <=> $va;
			}
		);

		return $out;
	}

	/**
	 * Por qué se perdió la mercadería.
	 *
	 * @return array
	 */
	public static function waste_reasons() {
		return apply_filters(
			'mipos_waste_reasons',
			array(
				'roto'    => __( 'Se rompió', 'mipos' ),
				'vencido' => __( 'Se venció', 'mipos' ),
				'perdido' => __( 'Se perdió o lo robaron', 'mipos' ),
				'regalo'  => __( 'Se regaló o se usó en la tienda', 'mipos' ),
				'otro'    => __( 'Otro motivo', 'mipos' ),
			)
		);
	}

	/**
	 * Lista gastos de un período.
	 *
	 * @param string $from     Desde Y-m-d.
	 * @param string $to       Hasta Y-m-d.
	 * @param int    $limit    Máximo.
	 * @param bool   $only_own Excluir los importados de otro sistema.
	 * @return array
	 */
	public static function purchases_in_range( $from, $to, $limit = 500 ) {
		global $wpdb;

		$table = MIPOS_Install::expenses_table();

		// El filtro por categoría va en el SQL y no después en PHP: filtrando
		// fuera, el LIMIT recorta primero y las compras que quedan más abajo
		// desaparecen sin avisar.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT * FROM {$table}
				WHERE expense_date BETWEEN %s AND %s
					AND category = 'mercaderia'
					AND source <> %s
				ORDER BY expense_date DESC, id DESC
				LIMIT %d",
				$from,
				$to,
				self::IMPORTED,
				(int) $limit
			)
		);
	}

	/**
	 * Gastos del período.
	 *
	 * @param string $from     Desde.
	 * @param string $to       Hasta.
	 * @param int    $limit    Tope de filas.
	 * @param bool   $only_own Excluir los importados de otro sistema.
	 * @return array
	 */

	/**
	 * El medio de pago de un gasto, de la lista blanca.
	 *
	 * Lo que no esté en la lista queda **vacío**, que es lo mismo que "no se
	 * anotó" y lo que el corte ya cuenta como efectivo. Antes entraba cualquier
	 * texto: una palabra inventada no es `cash` ni vacío, así que el gasto salía
	 * del cajón sin restarse del corte.
	 *
	 * @param string $metodo Lo que llegó.
	 * @return string
	 */
	public static function medio_valido( $metodo ) {
		$metodo = sanitize_key( (string) $metodo );

		return isset( self::payment_methods()[ $metodo ] ) ? $metodo : '';
	}

	/**
	 * Cómo se pagó un gasto, en texto.
	 *
	 * Un `method` vacío **no es una merma**: el corte lo cuenta como efectivo, y
	 * las mermas se reconocen por su `source`. Decir "merma" donde hubo plata
	 * saliendo del cajón es exactamente al revés.
	 *
	 * @param object $fila Fila de gastos.
	 * @return string
	 */
	public static function medio_texto( $fila ) {
		if ( self::WASTE === $fila->source ) {
			return __( 'Merma: no salió del cajón', 'mipos' );
		}

		if ( '' === (string) $fila->method ) {
			return __( 'Efectivo (no se anotó el medio)', 'mipos' );
		}

		$metodos = self::payment_methods();

		return isset( $metodos[ $fila->method ] ) ? $metodos[ $fila->method ] : mipos_payment_method_label( $fila->method );
	}

	/**
	 * URL firmada del CSV de gastos de un período.
	 *
	 * @param string $desde     AAAA-MM-DD.
	 * @param string $hasta     AAAA-MM-DD.
	 * @param string $proveedor Si la pantalla está filtrada, el mismo filtro.
	 * @return string
	 */
	public static function csv_url( $desde, $hasta, $proveedor = '' ) {
		$args = array(
			'action' => 'mipos_expenses_csv',
			'from'   => $desde,
			'to'     => $hasta,
		);

		// El archivo tiene que traer lo que se está viendo: bajar la lista entera
		// desde una pantalla filtrada sería otra cosa distinta de la que se pidió.
		if ( '' !== self::normalizar_proveedor( $proveedor ) ) {
			$args['proveedor'] = self::normalizar_proveedor( $proveedor );
		}

		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), 'mipos_expenses_csv' );
	}

	/**
	 * Los gastos del período, en una planilla.
	 *
	 * Van todos, incluidas las mermas y los retiros, cada uno con su categoría:
	 * esconder filas en un archivo que alguien va a sumar es la manera de que
	 * los totales no cuadren con la pantalla.
	 */
	public function export_csv() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_expenses_csv' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$desde = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$hasta = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';

		// Las mismas dos comprobaciones que el resto: una fecha inventada en la
		// URL reventaba ocho pantallas (trampa 64).
		$periodo = MIPOS_Reports::resolve_range( 'custom', $desde, $hasta );
		$desde   = $periodo['from'];
		$hasta   = $periodo['to'];

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$prov = isset( $_GET['proveedor'] ) ? sanitize_text_field( wp_unslash( $_GET['proveedor'] ) ) : '';

		$filas = self::get_range( $desde, $hasta, 5000, false, $prov );
		$cats  = self::categories();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=gastos-' . $desde . '-a-' . $hasta . '.csv' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$sep = mipos_csv_start( $out );

		fputcsv(
			$out,
			array(
				__( 'Fecha', 'mipos' ),
				__( 'Categoría', 'mipos' ),
				__( 'Detalle', 'mipos' ),
				__( 'Proveedor', 'mipos' ),
				__( 'Medio de pago', 'mipos' ),
				__( 'Monto', 'mipos' ),
			),
			$sep
		);

		$total = 0.0;

		foreach ( $filas as $fila ) {
			$total += (float) $fila->amount;

			fputcsv(
				$out,
				array(
					mysql2date( 'd-m-Y', $fila->expense_date ),
					mipos_csv_cell( isset( $cats[ $fila->category ] ) ? $cats[ $fila->category ] : $fila->category ),
					mipos_csv_cell( $fila->description ),
					mipos_csv_cell( $fila->supplier ),
					mipos_csv_cell( self::medio_texto( $fila ) ),
					mipos_csv_number( $fila->amount ),
				),
				$sep
			);
		}

		fputcsv(
			$out,
			array(
				'',
				mipos_csv_cell( sprintf( /* translators: cuántos movimientos */ __( 'TOTAL de %s movimientos', 'mipos' ), number_format_i18n( count( $filas ) ) ) ),
				'',
				'',
				'',
				mipos_csv_number( $total ),
			),
			$sep
		);

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/**
	 * Los gastos de un período.
	 *
	 * @param string $from     Desde.
	 * @param string $to       Hasta.
	 * @param int    $limit    Tope de filas.
	 * @param bool   $only_own Sin los importados del sistema anterior.
	 * @return array
	 */
	public static function get_range( $from, $to, $limit = 500, $only_own = false, $supplier = '' ) {
		global $wpdb;

		$table = MIPOS_Install::expenses_table();

		// IMPORTED es una constante de la clase, no entrada del usuario.
		$filter = $only_own ? " AND source <> '" . esc_sql( self::IMPORTED ) . "'" : '';

		$params = array( $from, $to );

		// El proveedor va como parámetro y la comparación la hace la colación de
		// la columna, que es la misma con que se agrupan en el panel: así lo que
		// se ve al filtrar cuadra con el número que se tocó.
		$prov = self::normalizar_proveedor( $supplier );

		if ( '' !== $prov ) {
			$filter  .= ' AND supplier = %s';
			$params[] = $prov;
		}

		$params[] = (int) $limit;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT * FROM {$table} WHERE expense_date BETWEEN %s AND %s {$filter} ORDER BY expense_date DESC, id DESC LIMIT %d",
				$params
			)
		);
	}

	/**
	 * Totales por categoría del período.
	 *
	 * @param string $from     Desde.
	 * @param string $to       Hasta.
	 * @param bool   $only_own Excluir los importados de otro sistema.
	 * @return array by_category, operating, stock, all, imported.
	 */
	/**
	 * Cuánto se gastó cada día del período.
	 *
	 * Una consulta agregada: la usa el gráfico de Reportes que enseña, tramo a
	 * tramo, qué parte de lo vendido se fue en costo y en gastos. Separa la
	 * mercadería de lo operativo con **el mismo criterio que `totals()`** —es la
	 * única categoría que no es gasto del período sino inventario— y deja fuera
	 * los importados y los retiros por la misma razón que allá.
	 *
	 * @param string $from Desde Y-m-d.
	 * @param string $to   Hasta Y-m-d.
	 * @return array Y-m-d => array( operating, stock ).
	 */
	public static function by_day( $from, $to ) {
		global $wpdb;

		$table = MIPOS_Install::expenses_table();

		// Constantes de la clase, no entrada del usuario.
		$fuera = " AND source NOT IN ( '" . esc_sql( self::IMPORTED ) . "', '" . esc_sql( self::WITHDRAWAL ) . "' )";

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT expense_date AS dia,
					COALESCE( SUM( CASE WHEN category = 'mercaderia' THEN amount ELSE 0 END ), 0 ) AS stock,
					COALESCE( SUM( CASE WHEN category <> 'mercaderia' THEN amount ELSE 0 END ), 0 ) AS operating
				FROM {$table}
				WHERE expense_date BETWEEN %s AND %s {$fuera}
				GROUP BY expense_date",
				$from,
				$to
			)
		);

		$out = array();

		foreach ( $rows as $row ) {
			$out[ $row->dia ] = array(
				'operating' => (float) $row->operating,
				'stock'     => (float) $row->stock,
			);
		}

		return $out;
	}

	public static function totals( $from, $to, $only_own = false ) {
		global $wpdb;

		$table = MIPOS_Install::expenses_table();

		// Constantes de la clase, no entrada del usuario.
		// En la vista de utilidad se dejan fuera los gastos importados y los
		// retiros de efectivo: ninguno de los dos es un gasto de este período.
		$filter = $only_own
			? " AND source NOT IN ( '" . esc_sql( self::IMPORTED ) . "', '" . esc_sql( self::WITHDRAWAL ) . "' )"
			: '';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT category, SUM( amount ) AS total FROM {$table}
				WHERE expense_date BETWEEN %s AND %s {$filter}
				GROUP BY category ORDER BY total DESC",
				$from,
				$to
			)
		);

		$out = array(
			'by_category' => array(),
			'operating'   => 0.0,
			'stock'       => 0.0,
			'all'         => 0.0,
			'imported'    => 0.0,
			'withdrawals' => 0.0,
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out['withdrawals'] = (float) $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT COALESCE( SUM( amount ), 0 ) FROM {$table}
				WHERE expense_date BETWEEN %s AND %s AND source = %s",
				$from,
				$to,
				self::WITHDRAWAL
			)
		);

		foreach ( $rows as $row ) {
			$total = (float) $row->total;

			$out['by_category'][ $row->category ] = $total;
			$out['all']                          += $total;

			if ( 'mercaderia' === $row->category ) {
				$out['stock'] += $total;
			} else {
				$out['operating'] += $total;
			}
		}

		if ( ! $only_own ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$out['imported'] = (float) $wpdb->get_var(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT COALESCE( SUM( amount ), 0 ) FROM {$table}
					WHERE expense_date BETWEEN %s AND %s AND source = %s",
					$from,
					$to,
					self::IMPORTED
				)
			);
		}

		return $out;
	}

	/**
	 * Elimina un gasto.
	 */
	public function handle_delete() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;

		check_admin_referer( 'mipos_delete_expense_' . $id );

		self::delete( $id );

		// Se vuelve a la pantalla desde la que se borró, no siempre a Gastos.
		$desde_compras = isset( $_GET['origen'] ) && 'compras' === sanitize_key( wp_unslash( $_GET['origen'] ) );

		$this->back( 'expense_deleted', '', array(), $desde_compras ? 'mipos-compras' : 'mipos-gastos' );
	}

	/**
	 * Guarda el formulario de gasto.
	 */
	public function handle_save() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_save_expense' );

		$result = self::save(
			array(
				'date'        => isset( $_POST['date'] ) ? wp_unslash( $_POST['date'] ) : '',
				'category'    => isset( $_POST['category'] ) ? wp_unslash( $_POST['category'] ) : 'otros',
				'description' => isset( $_POST['description'] ) ? wp_unslash( $_POST['description'] ) : '',
				'supplier'    => isset( $_POST['supplier'] ) ? wp_unslash( $_POST['supplier'] ) : '',
				'amount'      => isset( $_POST['amount'] ) ? wp_unslash( $_POST['amount'] ) : 0,
				'method'      => isset( $_POST['method'] ) ? wp_unslash( $_POST['method'] ) : '',
			)
		);

		$desde_compras_err = isset( $_POST['origen'] ) && 'compras' === sanitize_key( wp_unslash( $_POST['origen'] ) );

		if ( is_wp_error( $result ) ) {
			$this->back( '', $result->get_error_message(), array(), $desde_compras_err ? 'mipos-compras' : 'mipos-gastos' );
		}

		// Compra de mercadería con productos elegidos: entran al stock y dejan
		// su costo actualizado. Solo en esa categoría; en las demás no hay
		// productos que recibir.
		$categoria = isset( $_POST['category'] ) ? sanitize_key( wp_unslash( $_POST['category'] ) ) : '';

		if ( 'mercaderia' === $categoria && ! empty( $_POST['items'] ) && is_array( $_POST['items'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$lineas = self::sanear_lineas( wp_unslash( $_POST['items'] ) );

			if ( $lineas ) {
				self::save_items( (int) $result, $lineas );
			}
		}

		// La misma acción atiende Gastos y Compras Productos: se vuelve a la
		// pantalla de donde vino, con su propio mensaje. El mensaje tiene que
		// ser distinto porque el JS borra el borrador de la compra cuando ve
		// `purchase`, y guardar un gasto cualquiera no debe borrarlo.
		$desde_compras = isset( $_POST['origen'] ) && 'compras' === sanitize_key( wp_unslash( $_POST['origen'] ) );

		$this->back( $desde_compras ? 'purchase' : 'expense', '', array(), $desde_compras ? 'mipos-compras' : 'mipos-gastos' );
	}

	/**
	 * Retira efectivo de la caja.
	 *
	 * Se guarda como un gasto de categoría "retiro" pagado en efectivo, para
	 * que el corte de caja lo descuente del cajón sin lógica aparte. Lo que
	 * decide si además baja la utilidad es la marca de origen: con
	 * `WITHDRAWAL` queda fuera de Reportes, sin ella cuenta como cualquier
	 * gasto.
	 */
	public function handle_withdraw() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_withdraw_cash' );

		$monto  = isset( $_POST['amount'] ) ? (float) wc_format_decimal( wp_unslash( $_POST['amount'] ) ) : 0;
		$motivo = isset( $_POST['description'] ) ? sanitize_text_field( wp_unslash( $_POST['description'] ) ) : '';
		$fecha  = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
		$es_gasto = ! empty( $_POST['es_gasto'] );

		// La ventana del retiro vuelve a sí misma: si redirigiera a la pantalla
		// de Gastos, el recuadro compacto se convertiría de golpe en la
		// pestaña entera.
		$volver = array( 'retirar' => 1 );

		if ( $monto <= 0 ) {
			$this->back( '', __( 'El retiro tiene que ser mayor que cero.', 'mipos' ), $volver );
		}

		if ( '' === trim( $motivo ) ) {
			$this->back( '', __( 'Escribe para qué sacaste la plata: es lo que después explica el descuadre de la caja.', 'mipos' ), $volver );
		}

		$result = self::save(
			array(
				'date'        => $fecha,
				'category'    => 'retiro',
				'description' => $motivo,
				'amount'      => $monto,
				'method'      => 'cash',
				'source'      => $es_gasto ? '' : self::WITHDRAWAL,
			)
		);

		if ( is_wp_error( $result ) ) {
			$this->back( '', $result->get_error_message(), $volver );
		}

		$this->back( 'withdraw', '', $volver );
	}

	/**
	 * Limpia las líneas que llegan del formulario.
	 *
	 * @param array $crudas Líneas del POST.
	 * @return array
	 */
	private static function sanear_lineas( $crudas ) {
		$limpias = array();

		foreach ( (array) $crudas as $linea ) {
			if ( ! is_array( $linea ) ) {
				continue;
			}

			$product_id = isset( $linea['product_id'] ) ? absint( $linea['product_id'] ) : 0;
			$qty        = isset( $linea['qty'] ) ? (float) wc_format_decimal( $linea['qty'] ) : 0;

			if ( ! $product_id || $qty <= 0 ) {
				continue;
			}

			$limpias[] = array(
				'product_id' => $product_id,
				'qty'        => $qty,
				'unit_cost'  => isset( $linea['unit_cost'] ) ? (float) wc_format_decimal( $linea['unit_cost'] ) : 0,
				// El costo de lista del proveedor, antes del descuento. Es una
				// lista blanca: lo que no se nombre acá no llega al guardado.
				'list_cost'  => isset( $linea['list_cost'] ) ? (float) wc_format_decimal( $linea['list_cost'] ) : 0,
			);
		}

		return $limpias;
	}

	/**
	 * Vuelve a la pantalla de gastos.
	 *
	 * @param string $message Clave del aviso.
	 * @param string $error   Mensaje de error.
	 */
	/**
	 * Anota una merma: baja el stock y deja el gasto.
	 *
	 * El costo se pide en el formulario, con el del producto puesto por defecto:
	 * hay productos sin costo cargado y sin un número no se puede valorizar la
	 * pérdida. No se toca `_mipos_cost` del producto — lo que se escriba aquí
	 * vale para esta merma y nada más.
	 */
	public function handle_waste() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_waste' );

		$producto_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$cantidad    = isset( $_POST['qty'] ) ? (float) wc_format_decimal( wp_unslash( $_POST['qty'] ) ) : 0;
		$costo       = isset( $_POST['unit_cost'] ) ? (float) wc_format_decimal( wp_unslash( $_POST['unit_cost'] ) ) : 0;
		$motivo      = isset( $_POST['motivo'] ) ? sanitize_key( wp_unslash( $_POST['motivo'] ) ) : 'otro';
		$fecha       = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
		$nota        = isset( $_POST['nota'] ) ? sanitize_text_field( wp_unslash( $_POST['nota'] ) ) : '';

		$volver  = array( 'merma' => 1, 'producto' => $producto_id );
		$product = $producto_id ? wc_get_product( $producto_id ) : null;

		if ( ! $product ) {
			$this->back( '', __( 'Ese producto ya no existe.', 'mipos' ), array( 'merma' => 1 ) );
		}

		if ( $cantidad <= 0 ) {
			$this->back( '', __( 'Escribe cuántas unidades se perdieron.', 'mipos' ), $volver );
		}

		// Anotar más de lo que hay es casi siempre un error de tecleo, y dejar el
		// stock en negativo después ensucia todo lo que lo lee.
		if ( $product->managing_stock() && $cantidad > (float) $product->get_stock_quantity() ) {
			$this->back(
				'',
				sprintf(
					/* translators: unidades que quedan en stock */
					__( 'No puedes anotar más de lo que hay: quedan %s.', 'mipos' ),
					wc_stock_amount( $product->get_stock_quantity() )
				),
				$volver
			);
		}

		$motivos = self::waste_reasons();

		if ( ! isset( $motivos[ $motivo ] ) ) {
			$motivo = 'otro';
		}

		if ( $costo <= 0 ) {
			$this->back( '', __( 'Escribe cuánto te costó cada una: sin eso no se puede valorizar la pérdida.', 'mipos' ), $volver );
		}

		$descripcion = sprintf(
			/* translators: 1: unidades, 2: producto, 3: motivo */
			__( 'Merma: %1$s × %2$s (%3$s)', 'mipos' ),
			wc_stock_amount( $cantidad ),
			$product->get_name(),
			mb_strtolower( $motivos[ $motivo ] )
		);

		if ( '' !== $nota ) {
			$descripcion .= ' — ' . $nota;
		}

		$result = self::save(
			array(
				'date'        => $fecha,
				'category'    => 'merma',
				'description' => $descripcion,
				'amount'      => mipos_round( $cantidad * $costo ),
				// Sin medio de pago: esto no movió plata. La marca de origen es
				// la que hace que el corte de caja no lo descuente.
				'method'      => '',
				'source'      => self::WASTE,
			)
		);

		if ( is_wp_error( $result ) ) {
			$this->back( '', $result->get_error_message(), $volver );
		}

		if ( $product->managing_stock() ) {
			wc_update_product_stock( $product, $cantidad, 'decrease' );
		}

		$this->back( 'waste', '', array( 'merma' => 1 ) );
	}

	private function back( $message = '', $error = '', $extra = array(), $page = 'mipos-gastos' ) {
		$args = array_merge( array( 'page' => $page ), $extra );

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
