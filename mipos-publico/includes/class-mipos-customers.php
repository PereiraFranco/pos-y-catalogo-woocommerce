<?php
/**
 * Clientes del POS (compradores y cuentas de fiado).
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * CRUD de clientes.
 */
class MIPOS_Customers {

	/**
	 * Obtiene un cliente.
	 *
	 * @param int $id ID.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;

		$id = (int) $id;

		if ( ! $id ) {
			return null;
		}

		$table = MIPOS_Install::customers_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );

		return $row ? $row : null;
	}

	/**
	 * Estados por los que se puede filtrar la lista.
	 *
	 * @return array
	 */
	public static function states() {
		return array(
			''            => __( 'Todos', 'mipos' ),
			'debe'        => __( 'Con deuda', 'mipos' ),
			'al_dia'      => __( 'Al día', 'mipos' ),
			'fiado'       => __( 'Con fiado habilitado', 'mipos' ),
			'sin_fiado'   => __( 'Sin fiado', 'mipos' ),
			'sobre_cupo'  => __( 'Pasados de cupo', 'mipos' ),
		);
	}

	/**
	 * Formas de ordenar la lista.
	 *
	 * @return array
	 */
	public static function orders() {
		return array(
			'nombre'     => __( 'Nombre', 'mipos' ),
			'deuda'      => __( 'Deuda (mayor primero)', 'mipos' ),
			'antiguedad' => __( 'Deuda más antigua', 'mipos' ),
			'reciente'   => __( 'Movimiento más reciente', 'mipos' ),
		);
	}

	/**
	 * Las columnas de la tabla por las que se puede ordenar.
	 *
	 * El valor es hacia dónde ordena la **primera** vez que se toca. Las fechas
	 * empiezan por la más vieja —quién lleva más tiempo sin abonar es la pregunta
	 * de esta pantalla— y las cifras de mayor a menor.
	 *
	 * @return array
	 */
	public static function sort_columns() {
		return array(
			'nombre' => 'asc',
			'cupo'   => 'desc',
			'debe'   => 'desc',
			'abono'  => 'asc',
			'fiado'  => 'asc',
		);
	}

	/**
	 * El ORDER BY de una columna, con su dirección.
	 *
	 * Devuelve cadena vacía si no es una columna conocida, y entonces manda el
	 * `switch` de los órdenes con nombre.
	 *
	 * **Nada de esto se interpola desde la URL**: la columna se busca en la lista
	 * blanca y la dirección sale de una comparación, no del texto recibido.
	 *
	 * @param string $por columna_direccion.
	 * @return string
	 */
	private static function order_by_column( $por ) {
		$columnas = self::sort_columns();
		$partes   = explode( '_', (string) $por );

		// Un orden con nombre —`antiguedad`— no es una columna: se devuelve vacío
		// y manda el `switch` de abajo.
		if ( ! isset( $columnas[ $partes[0] ] ) ) {
			return '';
		}

		$orden   = mipos_parse_sort( $por, $columnas, $partes[0] );
		$columna = $orden['columna'];
		$sube    = 'asc' === $orden['dir'];
		$sql     = $sube ? 'ASC' : 'DESC';

		switch ( $columna ) {
			case 'cupo':
				return 'c.credit_limit ' . $sql . ', c.name ASC';
			case 'debe':
				return 'COALESCE( l.balance, 0 ) ' . $sql . ', c.name ASC';
			case 'abono':
			case 'fiado':
				$campo = 'abono' === $columna ? 'l.last_payment' : 'l.last_charge';

				// El que nunca tuvo uno va **primero cuando se ordena de más
				// antiguo a más nuevo**: "nunca" es lo más antiguo que hay. Por eso
				// la bandera de nulos va al revés que la fecha.
				return $campo . ' IS NULL ' . ( $sube ? 'DESC' : 'ASC' ) . ', ' . $campo . ' ' . $sql . ', c.name ASC';
			default:
				return 'c.name ' . $sql;
		}
	}

	/**
	 * Arma el FROM con los datos de la cuenta corriente de cada cliente.
	 *
	 * El saldo, el último fiado y el último abono viven en la tabla de
	 * movimientos, así que se traen de una vez en vez de consultar cliente por
	 * cliente (que era lo que hacía la lista antes de tener filtros).
	 *
	 * @return string
	 */
	private static function from_with_ledger() {
		$customers = MIPOS_Install::customers_table();
		$ledger    = MIPOS_Install::ledger_table();

		return "FROM {$customers} c
			LEFT JOIN (
				SELECT customer_id,
					SUM( amount ) AS balance,
					MAX( CASE WHEN amount > 0 THEN created_at END ) AS last_charge,
					MAX( CASE WHEN amount < 0 THEN created_at END ) AS last_payment,
					MAX( created_at ) AS last_move
				FROM {$ledger}
				GROUP BY customer_id
			) l ON l.customer_id = c.id";
	}

	/**
	 * Condiciones comunes a search() y count().
	 *
	 * @param string $term   Texto a buscar.
	 * @param array  $args   Filtros.
	 * @param array  $params Parámetros para prepare (por referencia).
	 * @return array Lista de condiciones.
	 */
	private static function build_where( $term, $args, &$params ) {
		global $wpdb;

		$where = array( '1=1' );
		$term  = trim( (string) $term );

		if ( '' !== $term ) {
			$like    = '%' . $wpdb->esc_like( $term ) . '%';
			$where[] = '(c.name LIKE %s OR c.phone LIKE %s OR c.document LIKE %s OR c.email LIKE %s)';
			array_push( $params, $like, $like, $like, $like );
		}

		if ( ! empty( $args['only_credit'] ) ) {
			$where[] = 'c.credit_enabled = 1';
		}

		switch ( $args['estado'] ) {
			case 'debe':
				$where[] = 'COALESCE( l.balance, 0 ) > 0';
				break;
			case 'al_dia':
				$where[] = 'COALESCE( l.balance, 0 ) <= 0';
				break;
			case 'fiado':
				$where[] = 'c.credit_enabled = 1';
				break;
			case 'sin_fiado':
				$where[] = 'c.credit_enabled = 0';
				break;
			case 'sobre_cupo':
				$where[] = 'c.credit_enabled = 1 AND c.credit_limit > 0 AND COALESCE( l.balance, 0 ) > c.credit_limit';
				break;
		}

		if ( '' !== $args['min_debt'] && null !== $args['min_debt'] ) {
			$where[]  = 'COALESCE( l.balance, 0 ) >= %f';
			$params[] = (float) $args['min_debt'];
		}

		if ( '' !== $args['max_debt'] && null !== $args['max_debt'] ) {
			$where[]  = 'COALESCE( l.balance, 0 ) <= %f';
			$params[] = (float) $args['max_debt'];
		}

		// "Sin abonar hace más de N días": se mira el último abono y, si nunca
		// abonó, desde cuándo arrastra la deuda.
		if ( (int) $args['dias'] > 0 ) {
			$where[]  = 'COALESCE( l.balance, 0 ) > 0 AND COALESCE( l.last_payment, l.last_charge ) <= DATE_SUB( %s, INTERVAL %d DAY )';
			$params[] = current_time( 'mysql' );
			$params[] = (int) $args['dias'];
		}

		return $where;
	}

	/**
	 * Valores por defecto de los filtros.
	 *
	 * @param array $args Filtros recibidos.
	 * @return array
	 */
	private static function parse_args( $args ) {
		return wp_parse_args(
			$args,
			array(
				'limit'       => 20,
				'offset'      => 0,
				'only_credit' => false,
				'estado'      => '',
				'min_debt'    => '',
				'max_debt'    => '',
				'dias'        => 0,
				'orderby'     => 'nombre',
			)
		);
	}

	/**
	 * Lista/busca clientes.
	 *
	 * Cada fila trae además balance, last_charge, last_payment y last_move.
	 *
	 * @param string $term Texto a buscar (nombre, teléfono, documento, email).
	 * @param array  $args limit, offset, only_credit, estado, min_debt, max_debt, dias, orderby.
	 * @return array
	 */
	public static function search( $term = '', $args = array() ) {
		global $wpdb;

		$args   = self::parse_args( $args );
		$params = array();
		$where  = self::build_where( $term, $args, $params );

		// El orden por columna llega como `columna_direccion`. Los órdenes con
		// nombre de toda la vida —`antiguedad`, `reciente`— siguen entrando por el
		// `switch`, y hay enlaces de otras pantallas que los usan.
		$por_col = self::order_by_column( $args['orderby'] );

		if ( $por_col ) {
			$order = $por_col;
		} else {
			switch ( $args['orderby'] ) {
			case 'deuda':
				$order = 'COALESCE( l.balance, 0 ) DESC, c.name ASC';
				break;
			case 'antiguedad':
				// Los que llevan más tiempo sin abonar, primero.
				$order = 'COALESCE( l.last_payment, l.last_charge ) IS NULL, COALESCE( l.last_payment, l.last_charge ) ASC, c.name ASC';
				break;
			case 'reciente':
				$order = 'l.last_move IS NULL, l.last_move DESC, c.name ASC';
				break;
			default:
				$order = 'c.name ASC';
				break;
			}
		}

		$sql = 'SELECT c.*,
				COALESCE( l.balance, 0 ) AS balance,
				l.last_charge,
				l.last_payment,
				l.last_move
			' . self::from_with_ledger() . '
			WHERE ' . implode( ' AND ', $where ) . '
			ORDER BY ' . $order . '
			LIMIT %d OFFSET %d';

		$params[] = (int) $args['limit'];
		$params[] = (int) $args['offset'];

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return $wpdb->get_results( $wpdb->prepare( $sql, $params ) );
	}

	/**
	 * Cuenta clientes para la paginación, con los mismos filtros.
	 *
	 * @param string $term Texto a buscar.
	 * @param array  $args Filtros.
	 * @return int
	 */
	public static function count( $term = '', $args = array() ) {
		global $wpdb;

		$args   = self::parse_args( $args );
		$params = array();
		$where  = self::build_where( $term, $args, $params );

		$sql = 'SELECT COUNT(*) ' . self::from_with_ledger() . ' WHERE ' . implode( ' AND ', $where );

		if ( empty( $params ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			return (int) $wpdb->get_var( $sql );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $params ) );
	}

	/**
	 * Totales de la selección actual, para la cabecera de la lista.
	 *
	 * @param string $term Texto a buscar.
	 * @param array  $args Filtros.
	 * @return array clientes, deudores, deuda.
	 */
	public static function totals( $term = '', $args = array() ) {
		global $wpdb;

		$args   = self::parse_args( $args );
		$params = array();
		$where  = self::build_where( $term, $args, $params );

		$sql = 'SELECT COUNT(*) AS clientes,
				SUM( CASE WHEN COALESCE( l.balance, 0 ) > 0 THEN 1 ELSE 0 END ) AS deudores,
				COALESCE( SUM( CASE WHEN l.balance > 0 THEN l.balance ELSE 0 END ), 0 ) AS deuda
			' . self::from_with_ledger() . '
			WHERE ' . implode( ' AND ', $where );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$row = empty( $params ) ? $wpdb->get_row( $sql ) : $wpdb->get_row( $wpdb->prepare( $sql, $params ) );

		return array(
			'clientes' => $row ? (int) $row->clientes : 0,
			'deudores' => $row ? (int) $row->deudores : 0,
			'deuda'    => $row ? (float) $row->deuda : 0.0,
		);
	}

	/**
	 * La deuda repartida por antigüedad.
	 *
	 * "Antiguo" es lo mismo que en el filtro de la lista: días desde el último
	 * abono y, si nunca abonó, desde que arrastra la deuda. Así el panel y el
	 * filtro cuentan igual y los números calzan al pinchar.
	 *
	 * @return array Tramos con desde, hasta, clientes y deuda.
	 */
	public static function aging() {
		global $wpdb;

		$tramos = array(
			array( 0, 30 ),
			array( 31, 60 ),
			array( 61, 90 ),
			array( 91, 0 ),
		);

		$partes = array();
		$params = array( current_time( 'mysql' ) );

		foreach ( $tramos as $i => $tramo ) {
			list( $desde, $hasta ) = $tramo;

			$cond = $hasta ? "dias BETWEEN {$desde} AND {$hasta}" : "dias >= {$desde}";

			$partes[] = "SUM( CASE WHEN {$cond} THEN 1 ELSE 0 END ) AS c{$i}";
			$partes[] = "COALESCE( SUM( CASE WHEN {$cond} THEN balance ELSE 0 END ), 0 ) AS m{$i}";
		}

		$sql = 'SELECT ' . implode( ', ', $partes ) . '
			FROM (
				SELECT COALESCE( l.balance, 0 ) AS balance,
					COALESCE( DATEDIFF( %s, COALESCE( l.last_payment, l.last_charge ) ), 9999 ) AS dias
				' . self::from_with_ledger() . '
				WHERE COALESCE( l.balance, 0 ) > 0
			) t';

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( $sql, $params ) );

		$out = array();

		foreach ( $tramos as $i => $tramo ) {
			$out[] = array(
				'desde'    => $tramo[0],
				'hasta'    => $tramo[1],
				'clientes' => $row ? (int) $row->{'c' . $i} : 0,
				'deuda'    => $row ? (float) $row->{'m' . $i} : 0.0,
			);
		}

		return $out;
	}

	/**
	 * Crea o actualiza un cliente.
	 *
	 * @param array $data Datos.
	 * @param int   $id   ID a actualizar, 0 para crear.
	 * @return int|WP_Error ID del cliente.
	 */
	public static function save( $data, $id = 0 ) {
		global $wpdb;

		$table = MIPOS_Install::customers_table();
		$name  = isset( $data['name'] ) ? sanitize_text_field( $data['name'] ) : '';

		if ( '' === $name ) {
			return new WP_Error( 'mipos_no_name', __( 'El cliente necesita un nombre.', 'mipos' ) );
		}

		$fields = array(
			'name'           => $name,
			'phone'          => isset( $data['phone'] ) ? sanitize_text_field( $data['phone'] ) : '',
			'email'          => isset( $data['email'] ) ? sanitize_email( $data['email'] ) : '',
			'document'       => isset( $data['document'] ) ? sanitize_text_field( $data['document'] ) : '',
			'address'        => isset( $data['address'] ) ? sanitize_text_field( $data['address'] ) : '',
			'notes'          => isset( $data['notes'] ) ? sanitize_textarea_field( $data['notes'] ) : '',
			'credit_enabled' => ! empty( $data['credit_enabled'] ) ? 1 : 0,
			'credit_limit'   => isset( $data['credit_limit'] ) ? (float) wc_format_decimal( $data['credit_limit'] ) : 0,
			// En la demo un cliente nunca se enlaza a un usuario de WordPress: el
			// enlace le asignaría los pedidos de la venta a ese usuario, y el
			// visitante podría elegir cualquier id.
			'user_id'        => 0,
		);

		$formats = array( '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%f', '%d' );

		if ( $id ) {
			$wpdb->update( $table, $fields, array( 'id' => (int) $id ), $formats, array( '%d' ) );
			return (int) $id;
		}

		$fields['created_at'] = current_time( 'mysql' );
		$formats[]            = '%s';

		$wpdb->insert( $table, $fields, $formats );

		if ( ! $wpdb->insert_id ) {
			return new WP_Error( 'mipos_insert_failed', __( 'No se pudo guardar el cliente.', 'mipos' ) );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Elimina un cliente. No permite borrar si tiene deuda.
	 *
	 * @param int $id ID.
	 * @return true|WP_Error
	 */
	public static function delete( $id ) {
		global $wpdb;

		$id = (int) $id;

		if ( self::balance( $id ) > 0 ) {
			return new WP_Error( 'mipos_has_debt', __( 'Este cliente tiene deuda pendiente. Registra el pago antes de eliminarlo.', 'mipos' ) );
		}

		$wpdb->delete( MIPOS_Install::customers_table(), array( 'id' => $id ), array( '%d' ) );
		$wpdb->delete( MIPOS_Install::ledger_table(), array( 'customer_id' => $id ), array( '%d' ) );

		return true;
	}

	/**
	 * Saldo del cliente. Positivo = debe.
	 *
	 * @param int $id ID.
	 * @return float
	 */
	public static function balance( $id ) {
		global $wpdb;

		$table = MIPOS_Install::ledger_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(amount), 0) FROM {$table} WHERE customer_id = %d", (int) $id ) );

		return mipos_round( (float) $total );
	}

	/**
	 * Cupo disponible. Null = sin límite.
	 *
	 * @param object $customer Cliente.
	 * @return float|null
	 */
	public static function credit_available( $customer ) {
		if ( ! $customer || ! $customer->credit_enabled ) {
			return 0.0;
		}

		if ( (float) $customer->credit_limit <= 0 ) {
			return null; // Sin tope.
		}

		return mipos_round( (float) $customer->credit_limit - self::balance( $customer->id ) );
	}

	/**
	 * ¿Se le puede fiar este monto?
	 *
	 * @param object $customer Cliente.
	 * @param float  $amount   Monto.
	 * @return true|WP_Error
	 */
	public static function can_charge( $customer, $amount ) {
		if ( ! $customer ) {
			return new WP_Error( 'mipos_no_customer', __( 'Selecciona un cliente para vender fiado.', 'mipos' ) );
		}

		if ( ! $customer->credit_enabled ) {
			return new WP_Error(
				'mipos_no_credit',
				sprintf(
					/* translators: customer name */
					__( '%s no tiene fiado habilitado. Actívalo en su ficha.', 'mipos' ),
					$customer->name
				)
			);
		}

		$available = self::credit_available( $customer );

		if ( null !== $available && $amount > $available ) {
			return new WP_Error(
				'mipos_credit_limit',
				sprintf(
					/* translators: 1: cupo disponible, 2: monto que se quiere fiar o prestar */
					__( 'Cupo insuficiente: quedan %1$s disponibles y esto son %2$s.', 'mipos' ),
					mipos_price_text( max( 0, $available ) ),
					mipos_price_text( $amount )
				)
			);
		}

		return true;
	}

	/**
	 * Formato para la API.
	 *
	 * @param object $row Fila.
	 * @return array
	 */
	public static function to_array( $row ) {
		$balance   = self::balance( $row->id );
		$available = self::credit_available( $row );

		return array(
			'id'              => (int) $row->id,
			'name'            => $row->name,
			'phone'           => $row->phone,
			'email'           => $row->email,
			'document'        => $row->document,
			'credit_enabled'  => (bool) $row->credit_enabled,
			'credit_limit'    => (float) $row->credit_limit,
			'balance'         => $balance,
			'credit_available' => $available,
		);
	}
}
