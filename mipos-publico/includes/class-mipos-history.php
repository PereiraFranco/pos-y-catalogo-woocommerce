<?php
/**
 * Historial de ventas y gastos de antes del plugin, importado desde otro sistema.
 *
 * No son pedidos de WooCommerce ni pasan por MIPOS_Reports: son solo los totales que
 * traía el sistema anterior (sin costo por producto, así que no se puede calcular
 * margen ni ganancia bruta de esos períodos).
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Guarda y agrega las filas del historial importado.
 */
class MIPOS_History {

	/**
	 * Tipos de movimiento válidos.
	 *
	 * @return array
	 */
	public static function types() {
		return array(
			'venta'       => __( 'Venta', 'mipos' ),
			'abono_venta' => __( 'Abono a venta (fiado)', 'mipos' ),
			'gasto'       => __( 'Gasto', 'mipos' ),
			'abono_gasto' => __( 'Abono a gasto', 'mipos' ),
		);
	}

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_post_mipos_clear_history', array( $this, 'handle_clear' ) );
	}

	/**
	 * ¿Ya existe una fila con ese año y correlativo?
	 *
	 * @param int $year Año de origen.
	 * @param int $line Correlativo dentro del año.
	 * @return int ID existente o 0.
	 */
	public static function exists( $year, $line ) {
		global $wpdb;

		$table = MIPOS_Install::history_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE source_year = %d AND line_no = %d",
				(int) $year,
				(int) $line
			)
		);
	}

	/**
	 * Inserta o actualiza una fila del historial.
	 *
	 * @param array $data date, type, description, contact, payment_method, amount, source_year, line_no.
	 * @return int|false ID, o false si la base de datos rechazó la fila.
	 */
	public static function save_row( $data ) {
		global $wpdb;

		$table = MIPOS_Install::history_table();

		$fields = array(
			'tx_date'        => $data['date'],
			'tx_type'        => $data['type'],
			'description'    => isset( $data['description'] ) ? sanitize_text_field( $data['description'] ) : '',
			'contact'        => isset( $data['contact'] ) ? sanitize_text_field( $data['contact'] ) : '',
			'payment_method' => isset( $data['payment_method'] ) ? sanitize_text_field( $data['payment_method'] ) : '',
			'amount'         => (float) $data['amount'],
			'source_year'    => (int) $data['source_year'],
			'line_no'        => (int) $data['line_no'],
		);

		$formats = array( '%s', '%s', '%s', '%s', '%s', '%f', '%d', '%d' );

		$id = self::exists( $data['source_year'], $data['line_no'] );

		if ( $id ) {
			$done = $wpdb->update( $table, $fields, array( 'id' => $id ), $formats, array( '%d' ) );
			return false === $done ? false : $id;
		}

		$fields['created_at'] = current_time( 'mysql' );
		$formats[]             = '%s';

		if ( false === $wpdb->insert( $table, $fields, $formats ) ) {
			return false;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Totales por año, con el mismo desglose que traía el sistema anterior.
	 *
	 * @return array Año => array( ingresos, abonos_venta, gastos, abonos_gasto, utilidad, transacciones ).
	 */
	public static function totals_by_year() {
		global $wpdb;

		$table = MIPOS_Install::history_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			"SELECT source_year, tx_type, SUM( amount ) AS total, COUNT(*) AS n
			FROM {$table}
			GROUP BY source_year, tx_type
			ORDER BY source_year ASC"
		);

		$years = array();

		foreach ( $rows as $row ) {
			$year = (int) $row->source_year;

			if ( ! isset( $years[ $year ] ) ) {
				$years[ $year ] = array(
					'ingresos'     => 0.0,
					'abonos_venta' => 0.0,
					'gastos'       => 0.0,
					'abonos_gasto' => 0.0,
					'transacciones' => 0,
				);
			}

			$total = (float) $row->total;
			$n     = (int) $row->n;

			switch ( $row->tx_type ) {
				case 'venta':
					$years[ $year ]['ingresos'] = $total;
					break;
				case 'abono_venta':
					$years[ $year ]['abonos_venta'] = $total;
					break;
				case 'gasto':
					$years[ $year ]['gastos'] = $total;
					break;
				case 'abono_gasto':
					$years[ $year ]['abonos_gasto'] = $total;
					break;
			}

			$years[ $year ]['transacciones'] += $n;
		}

		foreach ( $years as $year => $data ) {
			$years[ $year ]['utilidad'] = $data['ingresos'] + $data['abonos_venta'] - $data['gastos'] - $data['abonos_gasto'];
		}

		return $years;
	}

	/**
	 * Filas de un año, más recientes primero.
	 *
	 * @param int    $year  Año de origen.
	 * @param int    $limit Máximo de filas.
	 * @param string $por   columna_direccion.
	 * @return array
	 */
	public static function get_year( $year, $limit = 300, $por = '' ) {
		global $wpdb;

		$table = MIPOS_Install::history_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT * FROM {$table} WHERE source_year = %d ORDER BY " . self::order_by( $por ) . " LIMIT %d",
				(int) $year,
				(int) $limit
			)
		);
	}

	/**
	 * Las columnas por las que se puede ordenar el histórico.
	 *
	 * @return array clave => dirección de la primera vez.
	 */
	public static function sort_columns() {
		return array(
			'fecha'  => 'desc',
			'tipo'   => 'asc',
			'quien'  => 'asc',
			'medio'  => 'asc',
			'monto'  => 'desc',
		);
	}

	/**
	 * El ORDER BY de `columna_direccion`.
	 *
	 * **De la URL nunca sale SQL**: la columna se busca en un mapa y la dirección
	 * sale de una comparación. Lo que no calce ordena como siempre.
	 *
	 * @param string $por columna_direccion.
	 * @return string
	 */
	private static function order_by( $por ) {
		$mapa = array(
			'fecha' => 'tx_date',
			'tipo'  => 'tx_type',
			'quien' => 'contact',
			'medio' => 'payment_method',
			'monto' => 'amount',
		);

		$orden   = mipos_parse_sort( $por, self::sort_columns(), 'fecha' );
		$columna = $mapa[ $orden['columna'] ];
		$sql     = 'asc' === $orden['dir'] ? 'ASC' : 'DESC';

		// `line_no` de desempate: así dos cargas del mismo año devuelven el mismo
		// orden y no cambia lo que se ve de una vez a otra.
		return $columna . ' ' . $sql . ', line_no DESC';
	}

	/**
	 * Años disponibles, más reciente primero.
	 *
	 * @return array
	 */
	public static function available_years() {
		global $wpdb;

		$table = MIPOS_Install::history_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array_map( 'intval', $wpdb->get_col( "SELECT DISTINCT source_year FROM {$table} ORDER BY source_year DESC" ) );
	}

	/**
	 * Borra todo el historial importado.
	 */
	public static function clear_all() {
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . MIPOS_Install::history_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Maneja el botón "Borrar historial importado".
	 */
	public function handle_clear() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_clear_history' );

		self::clear_all();

		$args = array(
			'page'      => 'mipos-historico',
			'mipos_msg' => 'history_cleared',
		);

		if ( ! empty( $_REQUEST['mipos_modal'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$args['mipos_modal'] = 1;
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}
}
