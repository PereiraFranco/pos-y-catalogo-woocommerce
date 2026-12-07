<?php
/**
 * Crea pedidos de WooCommerce a partir de las ventas del sistema anterior.
 *
 * A diferencia de la pantalla Histórico —que solo guarda totales—, acá cada
 * venta pasa a ser un pedido real, con sus líneas y el costo de cada producto.
 * Eso es lo que permite que Reportes calcule ganancia y margen de años
 * anteriores.
 *
 * Los pedidos quedan marcados con created_via = mipos-historico para poder
 * distinguirlos (y borrarlos) sin tocar los pedidos reales de la tienda.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Alta y baja de los pedidos importados.
 */
class MIPOS_History_Orders {

	const VIA      = 'mipos-historico';
	const KEY_META = '_mipos_hist_key';

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_post_mipos_clear_hist_orders', array( $this, 'handle_clear' ) );
	}

	/**
	 * Apaga los correos y el descuento de stock mientras se importa.
	 *
	 * Sin esto, crear 3.000 pedidos le mandaría 3.000 correos al cliente y
	 * dejaría el inventario en cero: la mercadería de esas ventas salió hace
	 * años, el stock actual ya lo refleja.
	 */
	public static function quiet_mode() {
		// Correos de WooCommerce.
		add_filter( 'woocommerce_email_enabled_new_order', '__return_false', 99 );
		add_filter( 'woocommerce_email_enabled_customer_processing_order', '__return_false', 99 );
		add_filter( 'woocommerce_email_enabled_customer_completed_order', '__return_false', 99 );
		add_filter( 'woocommerce_email_enabled_customer_on_hold_order', '__return_false', 99 );
		add_filter( 'woocommerce_email_enabled_customer_invoice', '__return_false', 99 );
		add_filter( 'woocommerce_email_enabled_cancelled_order', '__return_false', 99 );
		add_filter( 'woocommerce_email_enabled_failed_order', '__return_false', 99 );

		// Cualquier correo que quede suelto.
		add_filter( 'woocommerce_email_recipient_new_order', '__return_empty_string', 99 );

		// Descuento de stock.
		add_filter( 'woocommerce_can_reduce_order_stock', '__return_false', 99 );
	}

	/**
	 * Claves ya importadas.
	 *
	 * Se llevan en una opción propia en vez de consultar la base por cada
	 * venta: son miles, y una consulta por venta haría la importación
	 * eternamente lenta.
	 *
	 * @return array Clave => 1.
	 */
	public static function imported_keys() {
		$keys = MIPOS_Demo::opcion_get( 'mipos_hist_order_keys', array() );
		return is_array( $keys ) ? $keys : array();
	}

	/**
	 * Anota varias claves de una vez, al terminar cada tanda.
	 *
	 * @param array $nuevas Claves.
	 */
	public static function remember_many( $nuevas ) {
		if ( empty( $nuevas ) ) {
			return;
		}

		$keys = self::imported_keys();

		foreach ( $nuevas as $key ) {
			$keys[ $key ] = 1;
		}

		MIPOS_Demo::opcion_set( 'mipos_hist_order_keys', $keys, false );
	}

	/**
	 * Olvida todas las claves (al borrar los pedidos importados).
	 */
	public static function forget_keys() {
		MIPOS_Demo::opcion_borrar( 'mipos_hist_order_keys' );
	}

	/**
	 * Crea el pedido de una venta del historial.
	 *
	 * @param string $key   Identificador año-línea.
	 * @param array  $venta date, method, customer, lines.
	 * @return int|WP_Error ID del pedido.
	 */
	public static function create( $key, $venta ) {
		if ( empty( $venta['lines'] ) ) {
			return new WP_Error( 'mipos_no_lines', __( 'La venta no tiene líneas.', 'mipos' ) );
		}

		$order = wc_create_order( array( 'created_via' => self::VIA ) );

		if ( is_wp_error( $order ) ) {
			return $order;
		}

		foreach ( $venta['lines'] as $line ) {
			$item    = new WC_Order_Item_Product();
			$product = $line['product_id'] ? wc_get_product( $line['product_id'] ) : null;

			if ( $product ) {
				$item->set_product( $product );
			}

			// El nombre se fuerza siempre: manda el del historial, y así las
			// líneas de productos que ya no existen igual quedan legibles.
			$item->set_name( $line['name'] );
			$item->set_quantity( $line['qty'] );
			$item->set_subtotal( $line['total'] );
			$item->set_total( $line['total'] );

			// Lo que hace posible el reporte: el costo de ese producto.
			$item->add_meta_data( '_mipos_unit_cost', $line['cost'], true );

			$order->add_item( $item );
		}

		$order->set_created_via( self::VIA );
		$order->set_date_created( $venta['date'] );
		$order->set_prices_include_tax( false );

		if ( ! empty( $venta['customer'] ) ) {
			$parts = explode( ' ', $venta['customer'], 2 );
			$order->set_billing_first_name( $parts[0] );
			$order->set_billing_last_name( isset( $parts[1] ) ? $parts[1] : '' );
		}

		$method = $venta['method'] ? $venta['method'] : 'otro';
		$order->set_payment_method( 'mipos_' . sanitize_key( $method ) );
		$order->set_payment_method_title( mipos_payment_method_label( $method ) );

		$order->update_meta_data( self::KEY_META, $key );
		$order->update_meta_data( '_mipos', 'yes' );
		$order->update_meta_data( '_mipos_historico', 'yes' );

		// Marca el stock como ya descontado: esta mercadería salió del local
		// hace tiempo y el inventario actual ya lo refleja.
		$order->update_meta_data( '_order_stock_reduced', 'yes' );

		$order->calculate_totals( false );
		$order->set_status( 'completed' );
		$order->set_date_paid( $venta['date'] );
		$order->set_date_completed( $venta['date'] );
		$order->update_meta_data( '_mipos_paid', $order->get_total() );

		$order->save();

		// set_date_created a veces se pierde al guardar según el backend de
		// pedidos, así que se reafirma.
		if ( $order->get_date_created() && $order->get_date_created()->date( 'Y-m-d' ) !== substr( $venta['date'], 0, 10 ) ) {
			$order->set_date_created( $venta['date'] );
			$order->save();
		}

		return $order->get_id();
	}

	/**
	 * Cuenta los pedidos importados.
	 *
	 * @return int
	 */
	public static function count() {
		$ids = wc_get_orders(
			array(
				'limit'       => -1,
				'return'      => 'ids',
				'created_via' => self::VIA,
			)
		);

		return count( $ids );
	}

	/**
	 * Borra los pedidos importados, en tandas.
	 *
	 * @param int $batch Cuántos borrar por llamada.
	 * @return int Cuántos quedaron borrados.
	 */
	public static function delete_all( $batch = 200 ) {
		$ids = wc_get_orders(
			array(
				'limit'       => (int) $batch,
				'return'      => 'ids',
				'created_via' => self::VIA,
			)
		);

		foreach ( $ids as $id ) {
			$order = wc_get_order( $id );

			if ( $order ) {
				$order->delete( true );
			}
		}

		if ( empty( $ids ) ) {
			self::forget_keys();
		}

		return count( $ids );
	}

	/**
	 * Botón "Borrar los pedidos históricos".
	 */
	public function handle_clear() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_clear_hist_orders' );

		self::quiet_mode();

		// Varias tandas por petición, sin pasarse del tiempo de ejecución.
		$borrados = 0;
		$inicio   = time();

		do {
			$n         = self::delete_all( 100 );
			$borrados += $n;
		} while ( $n > 0 && ( time() - $inicio ) < 20 );

		$args = array(
			'page'      => 'mipos-historico',
			'mipos_msg' => self::count() > 0 ? 'hist_orders_partial' : 'hist_orders_cleared',
		);

		if ( ! empty( $_REQUEST['mipos_modal'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$args['mipos_modal'] = 1;
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}
}
