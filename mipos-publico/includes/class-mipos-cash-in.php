<?php
/**
 * Ingresos de efectivo: la plata que entra al cajón y no es una venta.
 *
 * El espejo del retiro. Sirve para el aporte del dueño, un traspaso desde el
 * banco, o el cambio que se pone en la caja para poder dar vuelto.
 *
 * Va en tabla propia y NO en `wp_mipos_expenses` a propósito. Esa tabla tiene
 * una invariante de la que dependen tres lectores que no la comprueban:
 * *`amount` siempre es positivo y siempre significa que salió plata*.
 *
 * - `MIPOS_Expenses::save()` rechaza los montos que no sean mayores que cero.
 * - El ranking por categoría de la pantalla de Gastos calcula un `max()` y
 *   anchos en porcentaje: con un negativo las barras se rompen.
 * - Los signos `-` y `+` del corte de caja están escritos a mano en el HTML,
 *   así que un negativo saldría impreso como "-−5.000".
 *
 * Meter los ingresos ahí con una marca de origen nueva tampoco: `get_range()`
 * y `totals()` ya filtran distinto entre sí, y cualquier lector futuro que se
 * olvidara de la marca contaría el ingreso **como gasto**, o sea se
 * equivocaría en la dirección "el negocio perdió plata", en silencio.
 *
 * Con tabla propia el signo vive donde ya vive hoy: en qué lista estás.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Entradas de efectivo a la caja.
 */
class MIPOS_Cash_In {

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_post_mipos_cash_in', array( $this, 'handle_save' ) );
		add_action( 'admin_post_mipos_delete_cash_in', array( $this, 'handle_delete' ) );
	}

	/**
	 * Inserta un ingreso.
	 *
	 * @param array $data Datos.
	 * @return int|WP_Error
	 */
	public static function save( $data ) {
		global $wpdb;

		$amount = isset( $data['amount'] ) ? (float) wc_format_decimal( $data['amount'] ) : 0;

		if ( $amount <= 0 ) {
			return new WP_Error( 'mipos_bad_amount', __( 'El ingreso debe tener un monto mayor que cero.', 'mipos' ) );
		}

		$date = isset( $data['date'] ) ? sanitize_text_field( $data['date'] ) : '';

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$date = wp_date( 'Y-m-d' );
		}

		$fields = array(
			'income_date'   => $date,
			'description'   => isset( $data['description'] ) ? sanitize_text_field( $data['description'] ) : '',
			'amount'        => $amount,
			'method'        => isset( $data['method'] ) ? sanitize_text_field( $data['method'] ) : 'cash',
			'counts_profit' => ! empty( $data['counts_profit'] ) ? 1 : 0,
			'created_by'    => get_current_user_id(),
			'created_at'    => current_time( 'mysql' ),
		);

		$wpdb->insert(
			MIPOS_Install::cash_in_table(),
			$fields,
			array( '%s', '%s', '%f', '%s', '%d', '%d', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * Lista los ingresos de un período.
	 *
	 * @param string $from  Desde Y-m-d.
	 * @param string $to    Hasta Y-m-d.
	 * @param int    $limit Máximo.
	 * @return array
	 */
	public static function get_range( $from, $to, $limit = 500 ) {
		global $wpdb;

		$table = MIPOS_Install::cash_in_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT * FROM {$table} WHERE income_date BETWEEN %s AND %s ORDER BY income_date DESC, id DESC LIMIT %d",
				$from,
				$to,
				(int) $limit
			)
		);
	}

	/**
	 * Totales del período.
	 *
	 * `cash` es lo que entró al cajón y hace cuadrar el corte. `profit` es solo
	 * la parte marcada como ingreso del negocio, que es la que puede sumar a la
	 * utilidad: la plata que uno pone de su bolsillo para tener cambio no es
	 * una ganancia.
	 *
	 * @param string $from Desde.
	 * @param string $to   Hasta.
	 * @return array cash, total, profit.
	 */
	public static function totals( $from, $to ) {
		global $wpdb;

		$table = MIPOS_Install::cash_in_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT
					COALESCE( SUM( CASE WHEN method = 'cash' OR method = '' THEN amount ELSE 0 END ), 0 ) AS cash,
					COALESCE( SUM( amount ), 0 ) AS total,
					COALESCE( SUM( CASE WHEN counts_profit = 1 THEN amount ELSE 0 END ), 0 ) AS profit
				FROM {$table}
				WHERE income_date BETWEEN %s AND %s",
				$from,
				$to
			)
		);

		return array(
			'cash'   => $row ? (float) $row->cash : 0.0,
			'total'  => $row ? (float) $row->total : 0.0,
			'profit' => $row ? (float) $row->profit : 0.0,
		);
	}

	/**
	 * Borra un ingreso.
	 *
	 * No hay nada que revertir: un ingreso no mueve stock ni toca el costo de
	 * ningún producto, a diferencia de un gasto de mercadería.
	 *
	 * @param int $id ID.
	 */
	public static function delete( $id ) {
		global $wpdb;

		$wpdb->delete( MIPOS_Install::cash_in_table(), array( 'id' => (int) $id ), array( '%d' ) );
	}

	/**
	 * Guarda el formulario de ingreso.
	 */
	public function handle_save() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_cash_in' );

		$monto     = isset( $_POST['amount'] ) ? (float) wc_format_decimal( wp_unslash( $_POST['amount'] ) ) : 0; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$motivo    = isset( $_POST['description'] ) ? sanitize_text_field( wp_unslash( $_POST['description'] ) ) : '';
		$fecha     = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
		$es_ingreso = ! empty( $_POST['es_ingreso'] );

		// La ventana vuelve a sí misma, igual que la del retiro: si redirigiera
		// a la pantalla de Gastos, el recuadro compacto se convertiría de golpe
		// en la pestaña entera.
		$volver = array( 'ingresar' => 1 );

		if ( $monto <= 0 ) {
			$this->back( '', __( 'El ingreso tiene que ser mayor que cero.', 'mipos' ), $volver );
		}

		if ( '' === trim( $motivo ) ) {
			$this->back( '', __( 'Escribe de dónde salió la plata: es lo que después explica el descuadre de la caja.', 'mipos' ), $volver );
		}

		$result = self::save(
			array(
				'date'          => $fecha,
				'description'   => $motivo,
				'amount'        => $monto,
				'method'        => 'cash',
				'counts_profit' => $es_ingreso,
			)
		);

		if ( is_wp_error( $result ) ) {
			$this->back( '', $result->get_error_message(), $volver );
		}

		$this->back( 'cash_in', '', $volver );
	}

	/**
	 * Elimina un ingreso.
	 */
	public function handle_delete() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;

		check_admin_referer( 'mipos_delete_cash_in_' . $id );

		self::delete( $id );
		$this->back( 'cash_in_deleted' );
	}

	/**
	 * Vuelve a la pantalla de gastos.
	 *
	 * @param string $message Clave del aviso.
	 * @param string $error   Mensaje de error.
	 * @param array  $extra   Parámetros extra de la URL.
	 */
	private function back( $message = '', $error = '', $extra = array() ) {
		$args = array_merge( array( 'page' => 'mipos-gastos' ), $extra );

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
