<?php
/**
 * Endpoints REST que consume la pantalla del POS.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * API interna: mipos/v1.
 */
class MIPOS_REST {

	const NS = 'mipos/v1';

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Solo personal de la tienda.
	 *
	 * @return bool
	 */
	public function permission() {
		return current_user_can( MIPOS_CAP );
	}

	/**
	 * Registro de rutas.
	 */
	public function register_routes() {
		register_rest_route(
			self::NS,
			'/lookup',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'lookup' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'code' => array( 'required' => true ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/search',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'search' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);

		register_rest_route(
			self::NS,
			'/customers',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_customers' ),
					'permission_callback' => array( $this, 'permission' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_customer' ),
					'permission_callback' => array( $this, 'permission' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/returnable/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'returnable' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);

		register_rest_route(
			self::NS,
			'/payments',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_payment' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'customer_id' => array( 'required' => true ),
					'amount'      => array( 'required' => true ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/loans',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_loan' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'customer_id' => array( 'required' => true ),
					'amount'      => array( 'required' => true ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/checkout',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'checkout' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);

		register_rest_route(
			self::NS,
			'/quotes',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save_quote' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);

		register_rest_route(
			self::NS,
			'/quotes/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_quote' ),
					'permission_callback' => array( $this, 'permission' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_quote' ),
					'permission_callback' => array( $this, 'permission' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_quote' ),
					'permission_callback' => array( $this, 'permission' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/products',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_product' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);

		register_rest_route(
			self::NS,
			'/products/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'update_product' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);

		register_rest_route(
			self::NS,
			'/products/(?P<id>\d+)/image',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'upload_image' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
	}

	/**
	 * Corrige campos sueltos de un producto desde el Catálogo.
	 *
	 * Solo llegan los campos que la fila mandó: guardar el código en el modo
	 * rápido no puede pisar el precio de paso.
	 *
	 * @param WP_REST_Request $request Petición.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_product( $request ) {
		$campos = array();

		foreach ( array( 'precio', 'costo', 'stock', 'codigo', 'garantia' ) as $campo ) {
			if ( null !== $request->get_param( $campo ) ) {
				$campos[ $campo ] = $request->get_param( $campo );
			}
		}

		if ( ! $campos ) {
			return new WP_Error( 'mipos_nothing', __( 'No mandaste nada que cambiar.', 'mipos' ), array( 'status' => 400 ) );
		}

		$res = MIPOS_Catalog::update( (int) $request->get_param( 'id' ), $campos );

		if ( is_wp_error( $res ) ) {
			$res->add_data( array( 'status' => 400 ) );
			return $res;
		}

		return rest_ensure_response( $res );
	}

	/**
	 * Alta rápida de producto.
	 *
	 * @param WP_REST_Request $request Petición.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_product( $request ) {
		$product = MIPOS_Quick_Add::create_product(
			array(
				'name'        => $request->get_param( 'name' ),
				'barcode'     => $request->get_param( 'barcode' ),
				'sku'         => $request->get_param( 'sku' ),
				'price'       => $request->get_param( 'price' ),
				'cost'        => $request->get_param( 'cost' ),
				'stock'       => $request->get_param( 'stock' ),
				'category'    => $request->get_param( 'category' ),
				'status'      => $request->get_param( 'status' ),
				'description' => $request->get_param( 'description' ),
			)
		);

		if ( is_wp_error( $product ) ) {
			$product->add_data( array( 'status' => 400 ) );
			return $product;
		}

		return rest_ensure_response( MIPOS_Barcode::to_array( $product ) );
	}

	/**
	 * Sube la imagen y la deja como destacada del producto.
	 *
	 * @param WP_REST_Request $request Petición.
	 * @return WP_REST_Response|WP_Error
	 */
	public function upload_image( $request ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return new WP_Error( 'mipos_no_upload', __( 'Tu usuario no puede subir archivos.', 'mipos' ), array( 'status' => 403 ) );
		}

		$product = wc_get_product( absint( $request['id'] ) );

		if ( ! $product ) {
			return new WP_Error( 'mipos_not_found', __( 'Producto no encontrado.', 'mipos' ), array( 'status' => 404 ) );
		}

		$files = $request->get_file_params();

		if ( empty( $files['file'] ) ) {
			return new WP_Error( 'mipos_no_file', __( 'No llegó ninguna imagen.', 'mipos' ), array( 'status' => 400 ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$attachment_id = media_handle_upload( 'file', 0 );

		if ( is_wp_error( $attachment_id ) ) {
			$attachment_id->add_data( array( 'status' => 400 ) );
			return $attachment_id;
		}

		$product->set_image_id( $attachment_id );
		$product->save();

		return rest_ensure_response(
			array(
				'id'    => $attachment_id,
				'image' => wp_get_attachment_image_url( $attachment_id, 'thumbnail' ),
			)
		);
	}

	/**
	 * Resuelve un código escaneado.
	 *
	 * @param WP_REST_Request $request Petición.
	 * @return WP_REST_Response|WP_Error
	 */
	public function lookup( $request ) {
		$code    = sanitize_text_field( $request->get_param( 'code' ) );
		$product = MIPOS_Barcode::find_product( $code );

		if ( ! $product ) {
			return new WP_Error(
				'mipos_not_found',
				sprintf(
					/* translators: scanned code */
					__( 'Ningún producto con el código %s.', 'mipos' ),
					$code
				),
				array( 'status' => 404 )
			);
		}

		if ( 'variable' === $product->get_type() ) {
			return new WP_Error(
				'mipos_variable',
				__( 'Ese código es de un producto con variaciones. Asigna el código a cada variación.', 'mipos' ),
				array( 'status' => 400 )
			);
		}

		return rest_ensure_response( MIPOS_Barcode::to_array( $product ) );
	}

	/**
	 * Búsqueda parcial de productos.
	 *
	 * @param WP_REST_Request $request Petición.
	 * @return WP_REST_Response
	 */
	public function search( $request ) {
		$term     = sanitize_text_field( (string) $request->get_param( 'term' ) );
		$products = MIPOS_Barcode::search( $term );
		$out      = array();

		foreach ( $products as $product ) {
			$out[] = MIPOS_Barcode::to_array( $product );
		}

		return rest_ensure_response( $out );
	}

	/**
	 * Listado/búsqueda de clientes.
	 *
	 * @param WP_REST_Request $request Petición.
	 * @return WP_REST_Response
	 */
	public function get_customers( $request ) {
		$term = sanitize_text_field( (string) $request->get_param( 'search' ) );
		$rows = MIPOS_Customers::search( $term, array( 'limit' => 20 ) );
		$out  = array();

		foreach ( $rows as $row ) {
			$out[] = MIPOS_Customers::to_array( $row );
		}

		return rest_ensure_response( $out );
	}

	/**
	 * Alta rápida de cliente desde el POS.
	 *
	 * @param WP_REST_Request $request Petición.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_customer( $request ) {
		$id = MIPOS_Customers::save(
			array(
				'name'           => $request->get_param( 'name' ),
				'phone'          => $request->get_param( 'phone' ),
				'email'          => $request->get_param( 'email' ),
				'document'       => $request->get_param( 'document' ),
				'credit_enabled' => $request->get_param( 'credit_enabled' ),
				'credit_limit'   => $request->get_param( 'credit_limit' ),
			)
		);

		if ( is_wp_error( $id ) ) {
			$id->add_data( array( 'status' => 400 ) );
			return $id;
		}

		return rest_ensure_response( MIPOS_Customers::to_array( MIPOS_Customers::get( $id ) ) );
	}

	/**
	 * Registra un abono de un cliente fiado, sin salir del punto de venta.
	 *
	 * @param WP_REST_Request $request Petición.
	 * @return WP_REST_Response|WP_Error
	 */
	/**
	 * Qué queda por devolver de una venta, para el cambio del POS.
	 *
	 * Solo lectura: devuelve las líneas con lo que se vendió, lo ya devuelto y lo
	 * que queda, más el factor de descuento para que el POS pueda decir cuánto
	 * vale lo que traen ANTES de registrar nada.
	 *
	 * @param WP_REST_Request $request Petición.
	 * @return WP_REST_Response|WP_Error
	 */
	public function returnable( $request ) {
		$order_id = (int) $request->get_param( 'id' );
		$order    = $order_id ? wc_get_order( $order_id ) : null;

		if ( ! $order || 'shop_order' !== $order->get_type() ) {
			return new WP_Error( 'mipos_no_order', __( 'Esa boleta no existe.', 'mipos' ), array( 'status' => 404 ) );
		}

		if ( 'yes' !== $order->get_meta( '_mipos' ) ) {
			return new WP_Error( 'mipos_not_pos', __( 'Solo se pueden cambiar productos de ventas hechas en el POS.', 'mipos' ), array( 'status' => 400 ) );
		}

		if ( $order->has_status( array( 'cancelled', 'refunded' ) ) ) {
			return new WP_Error( 'mipos_void_order', __( 'Esa venta está anulada: no hay nada que cambiar.', 'mipos' ), array( 'status' => 400 ) );
		}

		$lineas = array();
		$factor = MIPOS_Returns::discount_factor( $order );

		foreach ( MIPOS_Returns::lines_left( $order ) as $item_id => $linea ) {
			$lineas[] = array(
				'item_id'  => (int) $item_id,
				'nombre'   => $linea['nombre'],
				'vendidas' => (float) $linea['vendidas'],
				'quedan'   => (float) $linea['quedan'],
				// Lo que el cliente pagó por unidad, con el descuento de la venta
				// ya repartido: es lo que se le va a abonar por traerla de vuelta.
				'precio'   => mipos_round( $linea['precio'] * $factor ),
			);
		}

		$fecha = $order->get_date_created();

		return rest_ensure_response(
			array(
				'id'      => $order->get_id(),
				'number'  => $order->get_order_number(),
				'fecha'   => $fecha ? $fecha->date_i18n( 'd/m/Y' ) : '',
				'cliente' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
				'lineas'  => $lineas,
			)
		);
	}

	public function create_payment( $request ) {
		$result = MIPOS_Ledger::payment(
			(int) $request->get_param( 'customer_id' ),
			$request->get_param( 'amount' ),
			sanitize_key( (string) $request->get_param( 'method' ) ),
			sanitize_text_field( (string) $request->get_param( 'note' ) ),
			sanitize_text_field( (string) $request->get_param( 'date' ) )
		);

		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 400 ) );
			return $result;
		}

		// El comprobante para el cliente, firmado y listo para imprimir, igual
		// que la boleta viaja en la respuesta de la venta. Con `auto=1` porque
		// el POS lo carga en un marco escondido, que depende de que el propio
		// documento se mande a imprimir al terminar de cargar.
		if ( ! empty( $result['entry_id'] ) ) {
			$result['receipt_url'] = MIPOS_Payment_Doc::url(
				(int) $result['entry_id'],
				array( 'auto' => 1 )
			);
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Presta plata a un cliente.
	 *
	 * @param WP_REST_Request $request Petición.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_loan( $request ) {
		$result = MIPOS_Ledger::loan(
			(int) $request->get_param( 'customer_id' ),
			$request->get_param( 'amount' ),
			sanitize_key( (string) $request->get_param( 'method' ) ),
			sanitize_text_field( (string) $request->get_param( 'note' ) ),
			sanitize_text_field( (string) $request->get_param( 'date' ) )
		);

		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 400 ) );
			return $result;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Cierra la venta.
	 *
	 * @param WP_REST_Request $request Petición.
	 * @return WP_REST_Response|WP_Error
	 */
	public function checkout( $request ) {
		$items = $request->get_param( 'items' );

		if ( ! is_array( $items ) ) {
			return new WP_Error( 'mipos_bad_request', __( 'No llegaron productos.', 'mipos' ), array( 'status' => 400 ) );
		}

		$cambio = $request->get_param( 'cambio' );
		$metodo = sanitize_key( (string) $request->get_param( 'payment_method' ) );

		// Las partes se validan acá y otra vez dentro de `create()`. Es la misma
		// función, así que no pueden separarse: acá hacen falta **antes** de nada
		// para saber a dónde va lo devuelto.
		$partes = MIPOS_Order::parse_payments( $request->get_param( 'payments' ) );

		if ( is_wp_error( $partes ) ) {
			$partes->add_data( array( 'status' => 400 ) );
			return $partes;
		}

		$destino = MIPOS_Returns::exchange_destination( $metodo, $partes );
		$traido  = null;

		// **Se comprueba antes de crear nada.** Un cambio son dos operaciones y
		// tienen que ir las dos: si la devolución no es posible, esto se corta acá
		// y no queda ni media venta hecha.
		if ( is_array( $cambio ) && ! empty( $cambio['order_id'] ) ) {
			$mal_repartido = MIPOS_Returns::mixed_exchange( $partes );

			if ( $mal_repartido ) {
				return new WP_Error( 'mipos_mixed_exchange', $mal_repartido, array( 'status' => 400 ) );
			}

			$traido = MIPOS_Returns::check_exchange(
				$cambio['order_id'],
				isset( $cambio['lines'] ) ? (array) $cambio['lines'] : array(),
				isset( $cambio['stock'] ) ? sanitize_key( (string) $cambio['stock'] ) : 'vuelve',
				$destino,
				(int) $request->get_param( 'customer_id' )
			);

			if ( is_wp_error( $traido ) ) {
				$traido->add_data( array( 'status' => 400 ) );
				return $traido;
			}
		}

		$order = MIPOS_Order::create(
			array(
				'items'          => $items,
				// Lo que trae de vuelta no cambia lo que vale la venta; cambia lo
				// que se le cobra, que es contra lo que se calcula el vuelto.
				'credit'         => $traido ? $traido['monto'] : 0,
				'customer_id'    => (int) $request->get_param( 'customer_id' ),
				'payment_method' => $metodo,
				'payments'       => $request->get_param( 'payments' ),
				'discount'       => $request->get_param( 'discount' ),
				'note'           => (string) $request->get_param( 'note' ),
				'cash_received'  => $request->get_param( 'cash_received' ),
				// Viaja hasta `mipos_sale_created` sin tocar create():
				// wp_parse_args() conserva las claves que no conoce.
				'quote_id'       => (int) $request->get_param( 'quote_id' ),
				'date'           => (string) $request->get_param( 'date' ),
			)
		);

		if ( is_wp_error( $order ) ) {
			$order->add_data( array( 'status' => 400 ) );
			return $order;
		}

		if ( $traido ) {
			$devolucion = MIPOS_Returns::create(
				array(
					'order_id' => $traido['order']->get_id(),
					'lines'    => $traido['lines'],
					'stock'    => isset( $cambio['stock'] ) ? sanitize_key( (string) $cambio['stock'] ) : 'vuelve',
					// La regla que hace cuadrar la caja: por donde se paga la venta
					// se devuelve lo traído, y las dos se cancelan salvo la
					// diferencia, que es lo único que se mueve de verdad.
					'destino'  => $destino,
					// Y se le abona al cliente de la venta NUEVA, que es quien se
					// lleva la mercadería. El de la boleta vieja puede ser otro.
					'customer_id' => (int) $order->get_meta( '_mipos_customer_id' ),
					'note'     => sprintf(
						/* translators: número de la venta nueva */
						__( 'Cambio por la venta #%s', 'mipos' ),
						$order->get_order_number()
					),
				)
			);

			if ( is_wp_error( $devolucion ) ) {
				// La venta ya estaba creada y la devolución falló: se deshace
				// ENTERA, o quedaría mercadería cobrada dos veces. `undo()` es
				// quien sabe qué escribió la venta fuera de sí misma —el stock, el
				// cargo del fiado y la cotización marcada como vendida—; acá antes
				// solo se reponía el stock y el cargo se quedaba en el libro como
				// deuda fantasma.
				MIPOS_Order::undo( $order );

				$devolucion->add_data( array( 'status' => 400 ) );
				return $devolucion;
			}

			// Cada una apunta a la otra: desde la venta nueva se llega a la vieja y
			// al revés, que es lo que se pregunta cuando aparece una devolución
			// grande en los informes.
			// **Lo que se guarda y se imprime es lo que de verdad se devolvió**, no
			// la estimación con la que se pidió la plata. Las dos se calculan con
			// el mismo descuento pero en distinto orden —una redondea el precio
			// unitario y la otra reparte contra lo que queda por devolver, que es
			// lo que exige la trampa 59— y con tres cuotas de $3.333 se separan un
			// peso. El `credit` que fue a la venta es forzosamente una estimación
			// (hace falta ANTES de crearla); el papel no tiene por qué serlo.
			$devuelto = mipos_round( (float) $devolucion['total'] );

			$order->update_meta_data( '_mipos_cambio_order', $traido['order']->get_id() );
			$order->update_meta_data( '_mipos_cambio_numero', $traido['order']->get_order_number() );
			$order->update_meta_data( '_mipos_cambio_monto', $devuelto );
			$order->update_meta_data( '_mipos_cambio_refund', $devolucion['refund_id'] );
			$order->save();

			$traido['order']->add_order_note(
				sprintf(
					/* translators: 1: número de la venta nueva, 2: monto abonado */
					__( 'Cambio de producto: se llevó la venta #%1$s y se le abonaron %2$s por lo que trajo.', 'mipos' ),
					$order->get_order_number(),
					mipos_price_text( $devuelto )
				)
			);
		}

		$salida = MIPOS_Order::to_array( $order );

		if ( $traido ) {
			$salida['cambio'] = array(
				'numero' => $traido['order']->get_order_number(),
				'monto'  => $devuelto,
				'pagar'  => mipos_round( max( 0.0, (float) $order->get_total() - $devuelto ) ),
				// Lo que hay que devolverle cuando se lleva algo más barato.
				'vuelta' => mipos_round( max( 0.0, $devuelto - (float) $order->get_total() ) ),
			);
		}

		return rest_ensure_response( $salida );
	}

	/**
	 * Guarda una cotización (nueva o existente).
	 *
	 * @param WP_REST_Request $request Petición.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_quote( $request ) {
		$items = $request->get_param( 'items' );

		if ( ! is_array( $items ) ) {
			return new WP_Error( 'mipos_bad_request', __( 'No llegaron productos.', 'mipos' ), array( 'status' => 400 ) );
		}

		$quote = MIPOS_Quotes::save_from_cart(
			array(
				'quote_id'      => (int) $request->get_param( 'id' ),
				'items'         => $items,
				'customer_id'   => (int) $request->get_param( 'customer_id' ),
				'customer_name' => (string) $request->get_param( 'customer_name' ),
				'discount'      => $request->get_param( 'discount' ),
				'note'          => (string) $request->get_param( 'note' ),
				'valid_days'    => (int) $request->get_param( 'valid_days' ),
			)
		);

		if ( is_wp_error( $quote ) ) {
			$quote->add_data( array( 'status' => 400 ) );
			return $quote;
		}

		return rest_ensure_response( $quote );
	}

	/**
	 * Devuelve una cotización para cargarla en el carrito.
	 *
	 * @param WP_REST_Request $request Petición.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_quote( $request ) {
		$quote = MIPOS_Quotes::get( (int) $request->get_param( 'id' ) );

		if ( ! $quote ) {
			return new WP_Error( 'mipos_quote_missing', __( 'Esa cotización ya no existe.', 'mipos' ), array( 'status' => 404 ) );
		}

		return rest_ensure_response( MIPOS_Quotes::to_array( $quote ) );
	}

	/**
	 * Borra una cotización.
	 *
	 * @param WP_REST_Request $request Petición.
	 * @return WP_REST_Response
	 */
	public function delete_quote( $request ) {
		MIPOS_Quotes::delete( (int) $request->get_param( 'id' ) );

		return rest_ensure_response( array( 'deleted' => true ) );
	}
}
