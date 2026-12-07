<?php
/**
 * Cotizaciones: lo que se le promete a un cliente antes de venderle.
 *
 * Una cotización **no toca stock ni reportes**, y eso no es una regla que haya
 * que recordar: es cierto por construcción, porque vive en tablas propias y no
 * pasa por `MIPOS_Order::create()`. Cuando la cotización se convierte en venta,
 * se carga en el carrito y se cobra por el camino de siempre, así el costo de
 * cada línea se fotografía el día de la VENTA y no el de la cotización.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * CRUD de cotizaciones.
 */
class MIPOS_Quotes {

	/**
	 * Estados posibles. Tres y no más: una tienda de barrio no necesita un
	 * flujo de aprobación.
	 *
	 * @return array
	 */
	public static function states() {
		return array(
			'abierta' => __( 'Abierta', 'mipos' ),
			'vendida' => __( 'Vendida', 'mipos' ),
			'anulada' => __( 'Anulada', 'mipos' ),
		);
	}

	/**
	 * Etiqueta de un estado.
	 *
	 * @param string $state Estado.
	 * @return string
	 */
	public static function state_label( $state ) {
		$states = self::states();

		return isset( $states[ $state ] ) ? $states[ $state ] : $state;
	}

	/**
	 * Hooks.
	 */
	public function __construct() {
		// Cuando una venta nace de una cotización, se marca la cotización.
		// `wp_parse_args()` en MIPOS_Order::create() conserva las claves extra,
		// así que `quote_id` llega hasta acá sin tocar esa función.
		add_action( 'mipos_sale_created', array( $this, 'on_sale_created' ), 10, 2 );
		add_action( 'admin_post_mipos_delete_quote', array( $this, 'handle_delete' ) );
		add_action( 'admin_post_mipos_quote_status', array( $this, 'handle_status' ) );
		add_action( 'admin_post_mipos_quote_unlink', array( $this, 'handle_unlink' ) );
	}

	/**
	 * Borra una cotización desde el listado.
	 */
	public function handle_delete() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;

		check_admin_referer( 'mipos_delete_quote_' . $id );

		self::delete( $id );
		$this->back( 'quote_deleted' );
	}

	/**
	 * Anula o reabre una cotización.
	 *
	 * No deja tocar las vendidas: esas ya tienen un pedido detrás y cambiarles
	 * el estado dejaría el `order_id` apuntando a una venta con una cotización
	 * que dice otra cosa.
	 */
	public function handle_status() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;

		check_admin_referer( 'mipos_quote_status_' . $id );

		$estado = isset( $_GET['estado'] ) ? sanitize_key( wp_unslash( $_GET['estado'] ) ) : '';
		$quote  = self::get( $id );

		if ( ! $quote ) {
			$this->back( '', __( 'Esa cotización ya no existe.', 'mipos' ) );
		}

		if ( 'vendida' === $quote->status || 'vendida' === $estado ) {
			$this->back( '', __( 'Una cotización vendida no cambia de estado desde acá: se cobra o se anula el pedido.', 'mipos' ) );
		}

		self::set_status( $id, $estado );
		$this->back( 'anulada' === $estado ? 'quote_void' : 'quote_open' );
	}

	/**
	 * Vuelve al listado de cotizaciones.
	 *
	 * @param string $message Clave del aviso.
	 * @param string $error   Mensaje de error.
	 */
	private function back( $message = '', $error = '' ) {
		$args = array( 'page' => 'mipos-cotizaciones' );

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

	/**
	 * Una cotización con sus líneas.
	 *
	 * @param int $id ID.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;

		$table = MIPOS_Install::quotes_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$quote = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $id ) );

		if ( ! $quote ) {
			return null;
		}

		$quote->items = self::items( $quote->id );

		return $quote;
	}

	/**
	 * Líneas de una cotización.
	 *
	 * @param int $quote_id Cotización.
	 * @return array
	 */
	public static function items( $quote_id ) {
		global $wpdb;

		$table = MIPOS_Install::quote_items_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT * FROM {$table} WHERE quote_id = %d ORDER BY line_no ASC, id ASC",
				(int) $quote_id
			)
		);
	}

	/**
	 * Lista cotizaciones.
	 *
	 * @param array $args status, search, limit, offset.
	 * @return array
	 */
	public static function search( $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'status' => '',
				'search' => '',
				'limit'  => 50,
				'offset' => 0,
			)
		);

		$table = MIPOS_Install::quotes_table();
		$where = array( '1=1' );
		$prep  = array();

		if ( $args['status'] && isset( self::states()[ $args['status'] ] ) ) {
			$where[] = 'status = %s';
			$prep[]  = $args['status'];
		}

		if ( '' !== trim( (string) $args['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( trim( $args['search'] ) ) . '%';
			$where[] = '( customer_name LIKE %s OR number LIKE %s OR note LIKE %s )';
			$prep[]  = $like;
			$prep[]  = $like;
			$prep[]  = $like;
		}

		$sql = 'SELECT * FROM ' . $table . ' WHERE ' . implode( ' AND ', $where ) .
			' ORDER BY ' . self::order_by( isset( $args['por'] ) ? $args['por'] : '' ) . ' LIMIT %d OFFSET %d';

		$prep[] = (int) $args['limit'];
		$prep[] = (int) $args['offset'];

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results( $wpdb->prepare( $sql, $prep ) );
	}

	/**
	 * Cuántas cotizaciones hay con esos filtros.
	 *
	 * @param array $args Ver search().
	 * @return int
	 */
	/**
	 * Las columnas por las que se puede ordenar el listado.
	 *
	 * @return array clave => dirección de la primera vez.
	 */
	public static function sort_columns() {
		return array(
			'numero' => 'desc',
			'fecha'  => 'desc',
			'cliente' => 'asc',
			'total'  => 'desc',
			'estado' => 'asc',
		);
	}

	/**
	 * El ORDER BY de `columna_direccion`.
	 *
	 * **De la URL nunca sale SQL**: la columna se busca en un mapa y la dirección
	 * sale de una comparación. Lo que no calce ordena como siempre, por la más
	 * nueva primero.
	 *
	 * @param string $por columna_direccion.
	 * @return string
	 */
	private static function order_by( $por ) {
		$mapa = array(
			// Por `id` y no por el texto del número: el número lleva ceros
			// delante y ordenado como texto el 10 iría antes que el 9.
			'numero'  => 'id',
			'fecha'   => 'quote_date',
			'cliente' => 'customer_name',
			'total'   => 'total',
			'estado'  => 'status',
		);

		$orden   = mipos_parse_sort( $por, self::sort_columns(), 'numero' );
		$columna = $mapa[ $orden['columna'] ];
		$sql     = 'asc' === $orden['dir'] ? 'ASC' : 'DESC';

		// El id de desempate deja el orden igual en cada carga, que es lo que
		// evita que una fila salga dos veces al pasar de página.
		return 'id' === $columna ? 'id ' . $sql : $columna . ' ' . $sql . ', id DESC';
	}

	public static function count( $args = array() ) {
		global $wpdb;

		$args  = wp_parse_args( $args, array( 'status' => '', 'search' => '' ) );
		$table = MIPOS_Install::quotes_table();
		$where = array( '1=1' );
		$prep  = array();

		if ( $args['status'] && isset( self::states()[ $args['status'] ] ) ) {
			$where[] = 'status = %s';
			$prep[]  = $args['status'];
		}

		if ( '' !== trim( (string) $args['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( trim( $args['search'] ) ) . '%';
			$where[] = '( customer_name LIKE %s OR number LIKE %s OR note LIKE %s )';
			$prep[]  = $like;
			$prep[]  = $like;
			$prep[]  = $like;
		}

		$sql = 'SELECT COUNT(*) FROM ' . $table . ' WHERE ' . implode( ' AND ', $where );

		if ( $prep ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return (int) $wpdb->get_var( $wpdb->prepare( $sql, $prep ) );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $sql );
	}

	/**
	 * Crea o actualiza una cotización desde el carrito del POS.
	 *
	 * Cada línea de producto se resuelve para copiar el nombre y el SKU del
	 * momento: el documento lleva columna "código", y el producto puede cambiar
	 * de nombre o desaparecer sin que la cotización vieja quede ilegible.
	 *
	 * **No valida stock a propósito**: cotizar algo que no está en bodega es
	 * justamente para lo que sirve una cotización. El stock se revisa al
	 * cobrar.
	 *
	 * @param array $args items, customer_id, customer_name, discount, note,
	 *                    valid_days y quote_id (para actualizar).
	 * @return array|WP_Error
	 */
	public static function save_from_cart( $args ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'quote_id'      => 0,
				'items'         => array(),
				'customer_id'   => 0,
				'customer_name' => '',
				'discount'      => 0,
				'note'          => '',
				'valid_days'    => 0,
			)
		);

		if ( empty( $args['items'] ) || ! is_array( $args['items'] ) ) {
			return new WP_Error( 'mipos_empty_quote', __( 'La cotización está vacía.', 'mipos' ) );
		}

		$lines = array();
		$total = 0.0;
		$n     = 0;

		foreach ( $args['items'] as $item ) {
			$qty = isset( $item['qty'] ) ? (float) $item['qty'] : 0;

			if ( $qty <= 0 ) {
				continue;
			}

			$precio = isset( $item['price'] ) ? (float) wc_format_decimal( $item['price'] ) : 0.0;

			if ( ! empty( $item['libre'] ) ) {
				$nombre = isset( $item['name'] ) ? sanitize_text_field( $item['name'] ) : '';

				if ( '' === $nombre ) {
					return new WP_Error( 'mipos_libre_sin_nombre', __( 'El cobro libre necesita un nombre.', 'mipos' ) );
				}

				$lines[] = array(
					'product_id' => 0,
					'name'       => $nombre,
					'sku'        => '',
					'qty'        => $qty,
					'price'      => $precio,
					'cost'       => isset( $item['cost'] ) ? (float) wc_format_decimal( $item['cost'] ) : 0.0,
					'is_free'    => 1,
					'line_no'    => $n++,
				);

				$total += $precio * $qty;
				continue;
			}

			$product_id = isset( $item['product_id'] ) ? (int) $item['product_id'] : 0;
			$product    = $product_id ? wc_get_product( $product_id ) : null;

			if ( ! $product || ! $product->exists() ) {
				return new WP_Error(
					'mipos_bad_product',
					sprintf(
						/* translators: id del producto */
						__( 'El producto #%d ya no existe.', 'mipos' ),
						$product_id
					)
				);
			}

			// Si el cajero no tocó el precio, manda el del catálogo de hoy.
			if ( ! isset( $item['price'] ) || '' === $item['price'] ) {
				$precio = (float) wc_get_price_to_display( $product );
			}

			// `get_name()` y no `get_formatted_name()`: esta última le pega el
			// SKU entre paréntesis y en el documento el código ya tiene su
			// propia columna.
			//
			// Con las variaciones basta `get_name()`: ya viene con los
			// atributos dentro ("Cable tipo C - 1 metro"), así que agregarlos
			// aparte los duplicaba.
			$nombre = wp_strip_all_tags( $product->get_name() );

			$lines[] = array(
				'product_id' => $product_id,
				'name'       => $nombre,
				'sku'        => $product->get_sku(),
				'qty'        => $qty,
				'price'      => $precio,
				'cost'       => 0.0,
				'is_free'    => 0,
				'line_no'    => $n++,
			);

			$total += $precio * $qty;
		}

		if ( ! $lines ) {
			return new WP_Error( 'mipos_empty_quote', __( 'La cotización está vacía.', 'mipos' ) );
		}

		$descuento = max( 0, (float) wc_format_decimal( $args['discount'] ) );
		$total     = max( 0, $total - $descuento );

		$dias  = (int) $args['valid_days'];
		$hoy   = wp_date( 'Y-m-d' );
		// Igual que la garantía: con `strtotime()` el día sumado se lo comía el
		// rebote UTC -> zona del negocio, y la cotización vencía un día antes de
		// lo que dice el documento que entregó. Trampa 44.
		$hasta = $dias > 0
			? ( new DateTimeImmutable( $hoy, wp_timezone() ) )->modify( '+' . $dias . ' days' )->format( 'Y-m-d' )
			: null;

		$cliente = $args['customer_id'] ? MIPOS_Customers::get( (int) $args['customer_id'] ) : null;
		$nombre  = sanitize_text_field( $args['customer_name'] );

		if ( '' === $nombre && $cliente ) {
			$nombre = $cliente->name;
		}

		$fields = array(
			'quote_date'     => $hoy,
			'valid_until'    => $hasta,
			'customer_id'    => $cliente ? (int) $cliente->id : 0,
			'customer_name'  => $nombre,
			'customer_phone' => $cliente ? $cliente->phone : '',
			'discount'       => $descuento,
			'total'          => $total,
			'note'           => sanitize_textarea_field( $args['note'] ),
			'updated_at'     => current_time( 'mysql' ),
		);

		$formats = array( '%s', '%s', '%d', '%s', '%s', '%f', '%f', '%s', '%s' );
		$table   = MIPOS_Install::quotes_table();
		$id      = (int) $args['quote_id'];

		if ( $id ) {
			$existente = self::get( $id );

			if ( ! $existente ) {
				return new WP_Error( 'mipos_quote_missing', __( 'Esa cotización ya no existe.', 'mipos' ) );
			}

			if ( 'vendida' === $existente->status ) {
				return new WP_Error( 'mipos_quote_sold', __( 'Esa cotización ya se registró como venta: no se puede cambiar.', 'mipos' ) );
			}

			$wpdb->update( $table, $fields, array( 'id' => $id ), $formats, array( '%d' ) );
			$wpdb->delete( MIPOS_Install::quote_items_table(), array( 'quote_id' => $id ), array( '%d' ) );
		} else {
			$fields['status']     = 'abierta';
			$fields['created_by'] = get_current_user_id();
			$fields['created_at'] = current_time( 'mysql' );

			$wpdb->insert(
				$table,
				$fields,
				array_merge( $formats, array( '%s', '%d', '%s' ) )
			);

			$id = (int) $wpdb->insert_id;

			if ( ! $id ) {
				return new WP_Error( 'mipos_quote_failed', __( 'No se pudo guardar la cotización.', 'mipos' ) );
			}

			// El número se deriva del id: se inserta primero y se numera
			// después. Un UPDATE de más, y a cambio cero carreras y ninguna
			// opción que mantener al día.
			$wpdb->update(
				$table,
				array( 'number' => sprintf( 'COT-%05d', $id ) ),
				array( 'id' => $id ),
				array( '%s' ),
				array( '%d' )
			);
		}

		foreach ( $lines as $line ) {
			$line['quote_id'] = $id;
			$wpdb->insert(
				MIPOS_Install::quote_items_table(),
				$line,
				array( '%d', '%s', '%s', '%f', '%f', '%f', '%d', '%d', '%d' )
			);
		}

		return self::to_array( self::get( $id ) );
	}

	/**
	 * Borra una cotización y sus líneas.
	 *
	 * @param int $id ID.
	 */
	public static function delete( $id ) {
		global $wpdb;

		$wpdb->delete( MIPOS_Install::quote_items_table(), array( 'quote_id' => (int) $id ), array( '%d' ) );
		$wpdb->delete( MIPOS_Install::quotes_table(), array( 'id' => (int) $id ), array( '%d' ) );
	}

	/**
	 * Cambia el estado.
	 *
	 * @param int    $id     ID.
	 * @param string $status Estado nuevo.
	 */
	public static function set_status( $id, $status ) {
		global $wpdb;

		if ( ! isset( self::states()[ $status ] ) ) {
			return;
		}

		$wpdb->update(
			MIPOS_Install::quotes_table(),
			array(
				'status'     => $status,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => (int) $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Marca la cotización cuando su venta se concreta.
	 *
	 * Cuelga de `mipos_sale_created`, el punto de extensión que el plugin ya
	 * declaraba: así registrar la venta no obliga a tocar
	 * `MIPOS_Order::create()`.
	 *
	 * @param WC_Order $order Pedido.
	 * @param array    $args  Argumentos con los que se creó.
	 */
	public function on_sale_created( $order, $args ) {
		$quote_id = isset( $args['quote_id'] ) ? (int) $args['quote_id'] : 0;

		if ( ! $quote_id ) {
			return;
		}

		$quote = self::get( $quote_id );

		if ( ! $quote || 'vendida' === $quote->status ) {
			return;
		}

		// La red de atrás: si esta venta no lleva **ni uno** de los productos de
		// la cotización, no es su venta. Queda dicho en el pedido, para que no
		// sea un silencio.
		if ( ! self::sale_matches_quote( $order, $quote ) ) {
			$order->add_order_note(
				sprintf(
					/* translators: número de la cotización */
					__( 'No se marcó la cotización %s como vendida: esta venta no lleva ninguno de sus productos.', 'mipos' ),
					$quote->number
				)
			);
			$order->save();

			return;
		}

		global $wpdb;

		$wpdb->update(
			MIPOS_Install::quotes_table(),
			array(
				'status'     => 'vendida',
				'order_id'   => $order->get_id(),
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $quote_id ),
			array( '%s', '%d', '%s' ),
			array( '%d' )
		);

		$order->update_meta_data( '_mipos_quote_id', $quote_id );
		$order->update_meta_data( '_mipos_quote_number', $quote->number );
		$order->save();
	}

	/**
	 * ¿Esta venta puede ser la de esta cotización?
	 *
	 * Mira si comparten **al menos un producto**. Compartir uno no demuestra que
	 * sea la misma venta —se puede vender solo una parte, o agregar cosas— pero
	 * **no compartir ninguno demuestra que no lo es**, y con eso alcanza para no
	 * escribir nada.
	 *
	 * Es la red de atrás del POS, que es quien decide de verdad: el navegador
	 * puede mandar un `quote_id` que quedó pegado en un carrito de otro día o de
	 * otro aparato.
	 *
	 * Los cobros libres se comparan por nombre, que es lo único que tienen.
	 *
	 * @param WC_Order $order Pedido.
	 * @param object   $quote Cotización con sus líneas.
	 * @return bool
	 */
	private static function sale_matches_quote( $order, $quote ) {
		$dela = array();

		foreach ( (array) $quote->items as $item ) {
			if ( (int) $item->product_id > 0 ) {
				$dela[] = 'p:' . (int) $item->product_id;
			} else {
				$dela[] = 'libre:' . mb_strtolower( trim( (string) $item->name ) );
			}
		}

		if ( ! $dela ) {
			return true;
		}

		foreach ( $order->get_items() as $linea ) {
			$ids = array( (int) $linea->get_product_id(), (int) $linea->get_variation_id() );

			foreach ( $ids as $id ) {
				if ( $id > 0 && in_array( 'p:' . $id, $dela, true ) ) {
					return true;
				}
			}

			if ( in_array( 'libre:' . mb_strtolower( trim( (string) $linea->get_name() ) ), $dela, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Suelta una cotización de la venta a la que quedó enganchada.
	 *
	 * La venta **no se toca**: existió y se cobró. Lo que se deshace es la
	 * marca, que es lo que puede estar mal — un `quote_id` que quedó pegado en
	 * el carrito y cerró una cotización que nadie vendió.
	 */
	public function handle_unlink() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;

		check_admin_referer( 'mipos_quote_unlink_' . $id );

		$quote = self::get( $id );

		if ( ! $quote ) {
			$this->back( '', __( 'Esa cotización ya no existe.', 'mipos' ) );
		}

		if ( 'vendida' !== $quote->status ) {
			$this->back( '', __( 'Esa cotización no está marcada como vendida.', 'mipos' ) );
		}

		$order = (int) $quote->order_id ? wc_get_order( (int) $quote->order_id ) : null;

		if ( $order ) {
			$order->delete_meta_data( '_mipos_quote_id' );
			$order->delete_meta_data( '_mipos_quote_number' );
			$order->add_order_note(
				sprintf(
					/* translators: número de la cotización */
					__( 'Se soltó la cotización %s: esta venta no era la suya.', 'mipos' ),
					$quote->number
				)
			);
			$order->save();
		}

		global $wpdb;

		$wpdb->update(
			MIPOS_Install::quotes_table(),
			array(
				'status'     => 'abierta',
				'order_id'   => 0,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => (int) $id ),
			array( '%s', '%d', '%s' ),
			array( '%d' )
		);

		$this->back( 'quote_unlinked' );
	}

	/**
	 * Forma de la cotización para la API y para cargarla en el carrito.
	 *
	 * @param object $quote Cotización con sus líneas.
	 * @return array
	 */
	public static function to_array( $quote ) {
		if ( ! $quote ) {
			return array();
		}

		$items = array();

		foreach ( $quote->items as $item ) {
			$items[] = array(
				'product_id' => (int) $item->product_id,
				'name'       => $item->name,
				'sku'        => $item->sku,
				'qty'        => (float) $item->qty,
				'price'      => (float) $item->price,
				'cost'       => (float) $item->cost,
				'libre'      => (bool) $item->is_free,
			);
		}

		return array(
			'id'            => (int) $quote->id,
			'number'        => $quote->number,
			// Firmada con add_query_arg + wp_create_nonce, NO con
			// wp_nonce_url: esta URL viaja por JSON hasta el POS y el escape
			// de HTML (& como &#038;) rompería el nonce.
			'doc_url'       => MIPOS_Quote_Doc::url( $quote->id ),
			'date'          => $quote->quote_date,
			'valid_until'   => $quote->valid_until,
			'customer_id'   => (int) $quote->customer_id,
			'customer_name' => $quote->customer_name,
			'status'        => $quote->status,
			'status_label'  => self::state_label( $quote->status ),
			'discount'      => (float) $quote->discount,
			'total'         => (float) $quote->total,
			'note'          => $quote->note,
			'order_id'      => (int) $quote->order_id,
			'items'         => $items,
		);
	}
}
