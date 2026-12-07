<?php
/**
 * Núcleo de la demo pública: quién es el dueño de los datos de esta petición y
 * cómo se le recortan las tablas, los productos, los pedidos y las opciones.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Aislamiento entre visitantes.
 *
 * El plugin original supone una tienda y un dueño. En la demo entran cientos de
 * desconocidos con el mismo rol, así que cada uno tiene que ver SOLO lo suyo.
 * Se resuelve en tres capas, elegidas para tocar el mínimo de código heredado:
 *
 * 1. Tablas propias por visitante: `MIPOS_Install::*_table()` es el único sitio
 *    que nombra tablas, y ahí se agrega `u{ID}_`. Ninguna consulta cambia.
 * 2. Productos: cada visitante recibe clones privados de las plantillas, con
 *    `post_author` = él. Las consultas de producto del plugin llevan
 *    `sql_productos()` y, de respaldo, `wc_get_product()` devuelve false para
 *    un producto ajeno dentro del POS (`filtrar_clase_producto()`).
 * 3. Pedidos: todo pedido que crea un visitante lleva `META_DUENO`. Las
 *    consultas `wc_get_orders()` se recortan por esa meta y `wc_get_order()`
 *    de uno ajeno devuelve false.
 *
 * Las capas 2 y 3 tienen las dos mitades (recortar la lista y negar la carga
 * por id) a propósito: el POS acepta ids por la URL y por REST en decenas de
 * lugares, y basta con que uno se escape para leer la venta de otro.
 */
class MIPOS_Demo {

	const ROL        = 'mipos_demo';
	const META_DUENO = '_mipos_demo_owner';
	const META_CUPOS = '_mipos_demo_cupos';
	const META_DB    = '_mipos_demo_db';

	/**
	 * Dueño forzado (null = el usuario actual). Lo usan la preparación de una
	 * cuenta y el reinicio, que trabajan sobre los datos de otro.
	 *
	 * @var int|null
	 */
	private static $como = null;

	/**
	 * Pedidos creados en esta petición por el visitante: todavía no tienen la
	 * meta guardada cuando WooCommerce los vuelve a cargar por id.
	 *
	 * @var int[]
	 */
	private static $pedidos_nuevos = array();

	/**
	 * Caché de dueños ya consultados en esta petición.
	 *
	 * @var array
	 */
	private static $duenos = array();

	/**
	 * Ganchos.
	 */
	public static function init() {
		add_filter( 'woocommerce_product_class', array( __CLASS__, 'filtrar_clase_producto' ), 999, 4 );
		add_filter( 'woocommerce_order_class', array( __CLASS__, 'filtrar_clase_pedido' ), 999, 3 );
		add_filter( 'woocommerce_order_query_args', array( __CLASS__, 'recortar_pedidos' ), 999 );
		add_action( 'woocommerce_new_order', array( __CLASS__, 'marcar_pedido' ), 1, 2 );
		add_action( 'woocommerce_create_refund', array( __CLASS__, 'marcar_reembolso' ), 1 );
		add_filter( 'wc_product_has_unique_sku', array( __CLASS__, 'sku_unico' ), 999, 3 );

		// micatalogo vive en el mismo sitio: el visitante ve el categorizador
		// pero no escribe, y los clones privados no le cuentan como productos.
		add_filter( 'micat_capacidad', array( __CLASS__, 'capacidad_micat' ) );
		add_filter( 'micat_solo_lectura', array( __CLASS__, 'micat_solo_lectura' ), 10, 2 );
		add_filter(
			'micat_estados_panel',
			function () {
				return "'publish'";
			}
		);
	}

	/*
	 * ------------------------------------------------------------------
	 * Quién es el dueño
	 * ------------------------------------------------------------------
	 */

	/**
	 * ¿El usuario es un visitante de la demo?
	 *
	 * @param int|null $user_id Usuario (null = el actual).
	 * @return bool
	 */
	public static function es_visitante( $user_id = null ) {
		$user = null === $user_id ? wp_get_current_user() : get_userdata( (int) $user_id );

		return $user && $user->exists() && in_array( self::ROL, (array) $user->roles, true );
	}

	/**
	 * Id del dueño de los datos de esta petición: el visitante, o 0 para el
	 * administrador y para las peticiones sin sesión (que usan las tablas base).
	 *
	 * @return int
	 */
	public static function dueno() {
		if ( null !== self::$como ) {
			return (int) self::$como;
		}

		if ( ! did_action( 'plugins_loaded' ) ) {
			return 0;
		}

		return self::es_visitante() ? get_current_user_id() : 0;
	}

	/**
	 * Corre `$fn` como si el dueño fuera `$user_id` (0 = tablas base).
	 *
	 * @param int      $user_id Dueño.
	 * @param callable $fn      Trabajo.
	 * @return mixed Lo que devuelva `$fn`.
	 */
	public static function como( $user_id, $fn ) {
		$antes      = self::$como;
		self::$como = (int) $user_id;

		try {
			return call_user_func( $fn );
		} finally {
			self::$como = $antes;
		}
	}

	/**
	 * Lo que va entre `mipos_` y el nombre de cada tabla.
	 *
	 * @return string
	 */
	public static function sufijo_tabla() {
		$dueno = self::dueno();
		return $dueno ? 'u' . $dueno . '_' : '';
	}

	/**
	 * Nombres de las 8 tablas propias de un visitante, para crearlas o tirarlas.
	 *
	 * @param int $user_id Visitante.
	 * @return string[]
	 */
	public static function tablas_de( $user_id ) {
		return self::como(
			$user_id,
			function () {
				return array(
					MIPOS_Install::customers_table(),
					MIPOS_Install::ledger_table(),
					MIPOS_Install::expenses_table(),
					MIPOS_Install::expense_items_table(),
					MIPOS_Install::cash_in_table(),
					MIPOS_Install::quotes_table(),
					MIPOS_Install::quote_items_table(),
					MIPOS_Install::history_table(),
				);
			}
		);
	}

	/**
	 * Crea las tablas del visitante actual si faltan o si cambió el esquema.
	 * Barato: una lectura de user meta cuando ya están.
	 */
	public static function asegurar_tablas() {
		$dueno = self::dueno();

		if ( ! $dueno || get_user_meta( $dueno, self::META_DB, true ) === MIPOS_DB_VERSION ) {
			return;
		}

		MIPOS_Install::create_tables();
		update_user_meta( $dueno, self::META_DB, MIPOS_DB_VERSION );
	}

	/*
	 * ------------------------------------------------------------------
	 * Productos
	 * ------------------------------------------------------------------
	 */

	/**
	 * Condición SQL que deja solo los productos del dueño.
	 *
	 * Para el visitante: los que son suyos (sus clones y los que creó). Para el
	 * administrador: todo menos los de los visitantes, que si no le llenarían
	 * el POS con cientos de copias de lo mismo.
	 *
	 * @param string $alias Alias de la tabla de posts en la consulta.
	 * @return string Empieza con " AND ".
	 */
	public static function sql_productos( $alias = 'p' ) {
		global $wpdb;

		$alias = preg_replace( '/[^a-z0-9_]/i', '', $alias );
		$dueno = self::dueno();

		if ( $dueno ) {
			return $wpdb->prepare( " AND {$alias}.post_author = %d", $dueno ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		return $wpdb->prepare(
			" AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} mipos_dm WHERE mipos_dm.post_id = {$alias}.ID AND mipos_dm.meta_key = %s )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			self::META_DUENO
		);
	}

	/**
	 * Estados de producto que el POS considera vendibles. Los clones del
	 * visitante son `private` para que no salgan en la tienda pública.
	 *
	 * @param string $normal Lista SQL de estados fuera de la demo.
	 * @return string Lista SQL lista para `IN ( ... )`.
	 */
	public static function estados_sql( $normal = "'publish'" ) {
		if ( ! self::dueno() ) {
			return $normal;
		}

		return false === strpos( $normal, "'private'" ) ? $normal . ", 'private'" : $normal;
	}

	/**
	 * Estados para `WP_Query`.
	 *
	 * @param string|array $normal Estados fuera de la demo.
	 * @return string|array
	 */
	public static function estados_query( $normal = 'publish' ) {
		if ( ! self::dueno() ) {
			return $normal;
		}

		return array_values( array_unique( array_merge( (array) $normal, array( 'private' ) ) ) );
	}

	/**
	 * Argumentos de `WP_Query` recortados igual que `sql_productos()`.
	 *
	 * @param array $args Argumentos.
	 * @return array
	 */
	public static function args_productos( $args ) {
		$dueno = self::dueno();

		if ( $dueno ) {
			$args['author']      = $dueno;
			$args['post_status'] = self::estados_query( isset( $args['post_status'] ) ? $args['post_status'] : 'publish' );
			return $args;
		}

		$previa             = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array();
		$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'relation' => 'AND',
			array(
				'key'     => self::META_DUENO,
				'compare' => 'NOT EXISTS',
			),
		);

		if ( $previa ) {
			$args['meta_query'][] = $previa;
		}

		return $args;
	}

	/**
	 * `wc_get_product_id_by_sku()` que mira solo los productos del dueño.
	 *
	 * Los clones repiten el SKU de su plantilla (ver `sku_unico()`), así que la
	 * búsqueda global de WooCommerce devolvería el de cualquiera.
	 *
	 * @param string $sku SKU.
	 * @return int
	 */
	public static function id_por_sku( $sku ) {
		global $wpdb;

		$sku = trim( (string) $sku );

		if ( '' === $sku ) {
			return 0;
		}

		if ( ! self::dueno() ) {
			return (int) wc_get_product_id_by_sku( $sku );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_sku'
				WHERE m.meta_value = %s
				AND p.post_type IN ( 'product', 'product_variation' )
				AND p.post_status NOT IN ( 'trash', 'auto-draft' )"
				. self::sql_productos( 'p' ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				. ' ORDER BY p.ID ASC LIMIT 1',
				$sku
			)
		);
	}

	/**
	 * El SKU es único dentro de la tienda de cada visitante, no en todo el
	 * sitio: si no, clonar las plantillas fallaría en el primer producto.
	 *
	 * @param bool   $encontrado Si WooCommerce ya vio otro con ese SKU.
	 * @param int    $product_id Producto que se guarda.
	 * @param string $sku        SKU.
	 * @return bool
	 */
	public static function sku_unico( $encontrado, $product_id, $sku ) {
		global $wpdb;

		$dueno = self::dueno();

		if ( ! $encontrado || ! $dueno ) {
			return $encontrado;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_sku'
				WHERE m.meta_value = %s AND p.ID <> %d AND p.post_author = %d
				AND p.post_type IN ( 'product', 'product_variation' )
				AND p.post_status NOT IN ( 'trash', 'auto-draft' )
				LIMIT 1",
				$sku,
				(int) $product_id,
				$dueno
			)
		);
	}

	/**
	 * ¿El producto (o el padre de la variación) es del dueño actual?
	 *
	 * @param int $product_id Producto.
	 * @return bool
	 */
	public static function producto_es_mio( $product_id ) {
		$dueno = self::dueno();

		if ( ! $dueno ) {
			return true;
		}

		$post = get_post( (int) $product_id );

		if ( ! $post ) {
			return false;
		}

		if ( 'product_variation' === $post->post_type && $post->post_parent ) {
			$post = get_post( $post->post_parent );
		}

		return $post && (int) $post->post_author === $dueno;
	}

	/**
	 * Dentro del POS, un producto ajeno no se puede cargar.
	 *
	 * `WC_Product_Factory::get_product()` devuelve false si el constructor de la
	 * clase lanza, así que basta con nombrar una clase que lance. En la tienda
	 * pública no se toca nada: allí el visitante ve las plantillas de todos.
	 *
	 * @param string $clase      Clase que WooCommerce iba a usar.
	 * @param string $tipo       Tipo de producto.
	 * @param string $post_type  `product` o `product_variation`.
	 * @param int    $product_id Producto.
	 * @return string
	 */
	public static function filtrar_clase_producto( $clase, $tipo, $post_type, $product_id ) {
		if ( self::en_el_pos() && ! self::producto_es_mio( $product_id ) ) {
			return 'MIPOS_Demo_Producto_Ajeno';
		}

		return $clase;
	}

	/*
	 * ------------------------------------------------------------------
	 * Pedidos
	 * ------------------------------------------------------------------
	 */

	/**
	 * Marca el pedido recién creado con su dueño.
	 *
	 * @param int      $order_id Pedido.
	 * @param WC_Order $order    Pedido.
	 */
	public static function marcar_pedido( $order_id, $order = null ) {
		$dueno = self::dueno();

		if ( ! $dueno ) {
			return;
		}

		self::$pedidos_nuevos[]              = (int) $order_id;
		self::$duenos[ 'o' . (int) $order_id ] = $dueno;

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$order->update_meta_data( self::META_DUENO, $dueno );
		$order->save_meta_data();
	}

	/**
	 * El reembolso hereda el dueño (se llama antes de guardarlo).
	 *
	 * @param WC_Order_Refund $refund Reembolso.
	 */
	public static function marcar_reembolso( $refund ) {
		$dueno = self::dueno();

		if ( $dueno && $refund instanceof WC_Order_Refund ) {
			$refund->update_meta_data( self::META_DUENO, $dueno );
		}
	}

	/**
	 * Toda consulta de pedidos queda recortada al dueño.
	 *
	 * @param array $args Argumentos de `wc_get_orders()`.
	 * @return array
	 */
	public static function recortar_pedidos( $args ) {
		if ( ! did_action( 'plugins_loaded' ) ) {
			return $args;
		}

		$dueno = self::dueno();

		// El administrador ve la tienda plantilla, sin las ventas de los
		// visitantes; pero solo dentro del POS, para no esconderle nada en el
		// panel de WooCommerce si un día necesita revisar un pedido de un visitante.
		if ( ! $dueno && ! self::en_el_pos( true ) ) {
			return $args;
		}

		$clausula = $dueno
			? array(
				'key'   => self::META_DUENO,
				'value' => (string) $dueno,
			)
			: array(
				'key'     => self::META_DUENO,
				'compare' => 'NOT EXISTS',
			);

		$previa = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array();

		$args['meta_query'] = $previa // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			? array(
				'relation' => 'AND',
				$previa,
				$clausula,
			)
			: array( $clausula );

		return $args;
	}

	/**
	 * Condición SQL para una columna de id de pedido: solo los del visitante.
	 *
	 * @param string $columna Columna con el id del pedido.
	 * @return string Empieza con " AND ", o vacía fuera de la demo.
	 */
	public static function sql_pedidos( $columna ) {
		global $wpdb;

		$dueno = self::dueno();

		if ( ! $dueno ) {
			return '';
		}

		$columna = preg_replace( '/[^a-z0-9_.]/i', '', $columna );

		// Que un id de producto (que también lleva la marca, en `postmeta`)
		// pase este filtro no importa: la columna es siempre de pedidos.
		if ( self::hpos() ) {
			$tabla = $wpdb->prefix . 'wc_orders_meta';
			$id    = 'order_id';
		} else {
			$tabla = $wpdb->postmeta;
			$id    = 'post_id';
		}

		return $wpdb->prepare(
			" AND {$columna} IN ( SELECT {$id} FROM {$tabla} WHERE meta_key = %s AND meta_value = %s )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			self::META_DUENO,
			(string) $dueno
		);
	}

	/**
	 * Dentro del POS, un pedido ajeno no se puede cargar.
	 *
	 * @param string|false $clase    Clase que WooCommerce iba a usar.
	 * @param string       $tipo     Tipo de pedido.
	 * @param int          $order_id Pedido.
	 * @return string|false
	 */
	public static function filtrar_clase_pedido( $clase, $tipo, $order_id ) {
		if ( self::en_el_pos() && ! self::pedido_es_mio( $order_id ) ) {
			return false;
		}

		return $clase;
	}

	/**
	 * ¿El pedido es del dueño actual?
	 *
	 * Lee la meta directo de la tabla y no con `wc_get_order()`, que llamaría
	 * otra vez a `filtrar_clase_pedido()`.
	 *
	 * @param int $order_id Pedido.
	 * @return bool
	 */
	public static function pedido_es_mio( $order_id ) {
		$dueno = self::dueno();

		if ( ! $dueno ) {
			return true;
		}

		$order_id = (int) $order_id;

		if ( in_array( $order_id, self::$pedidos_nuevos, true ) ) {
			return true;
		}

		return self::dueno_de_pedido( $order_id ) === $dueno;
	}

	/**
	 * Dueño guardado en un pedido (0 si no tiene).
	 *
	 * @param int $order_id Pedido.
	 * @return int
	 */
	public static function dueno_de_pedido( $order_id ) {
		global $wpdb;

		$clave = 'o' . (int) $order_id;

		if ( isset( self::$duenos[ $clave ] ) ) {
			return self::$duenos[ $clave ];
		}

		if ( self::hpos() ) {
			$valor = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT meta_value FROM {$wpdb->prefix}wc_orders_meta WHERE order_id = %d AND meta_key = %s LIMIT 1",
					$order_id,
					self::META_DUENO
				)
			);
		} else {
			$valor = get_post_meta( $order_id, self::META_DUENO, true );
		}

		self::$duenos[ $clave ] = (int) $valor;

		return self::$duenos[ $clave ];
	}

	/**
	 * ¿Los pedidos viven en las tablas de HPOS?
	 *
	 * @return bool
	 */
	public static function hpos() {
		return class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * ¿Esta petición es del POS (panel, admin-post o la API `mipos/v1`)?
	 *
	 * Fuera de ahí —la tienda pública, el AJAX de micatalogo— el visitante ve
	 * las plantillas como cualquiera, y el recorte no debe estorbar.
	 *
	 * @param bool $tambien_admin Contar también al administrador.
	 * @return bool
	 */
	public static function en_el_pos( $tambien_admin = false ) {
		if ( ! $tambien_admin && ! self::dueno() ) {
			return false;
		}

		if ( null !== self::$como ) {
			return true;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			$ruta = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
			return 0 === strpos( ltrim( $ruta, '/' ), 'mipos/' );
		}

		if ( ! is_admin() || wp_doing_ajax() ) {
			return false;
		}

		if ( $tambien_admin && ! self::dueno() ) {
			// El administrador solo dentro de las pantallas y acciones del POS.
			$pagina = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			$accion = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

			return 0 === strpos( $pagina, 'mipos' ) || 0 === strpos( $accion, 'mipos_' );
		}

		return true;
	}

	/*
	 * ------------------------------------------------------------------
	 * Opciones por visitante
	 * ------------------------------------------------------------------
	 */

	/**
	 * `get_option()` que, para un visitante, lee su user meta.
	 *
	 * @param string $nombre  Opción.
	 * @param mixed  $defecto Valor si no existe.
	 * @return mixed
	 */
	public static function opcion_get( $nombre, $defecto = false ) {
		$dueno = self::dueno();

		if ( ! $dueno ) {
			return get_option( $nombre, $defecto );
		}

		return metadata_exists( 'user', $dueno, $nombre ) ? get_user_meta( $dueno, $nombre, true ) : $defecto;
	}

	/**
	 * `update_option()` que, para un visitante, escribe su user meta.
	 *
	 * @param string    $nombre   Opción.
	 * @param mixed     $valor    Valor.
	 * @param bool|null $autoload Solo para la opción global.
	 * @return bool
	 */
	public static function opcion_set( $nombre, $valor, $autoload = null ) {
		$dueno = self::dueno();

		if ( ! $dueno ) {
			return update_option( $nombre, $valor, $autoload );
		}

		return (bool) update_user_meta( $dueno, $nombre, $valor );
	}

	/**
	 * `delete_option()` por visitante.
	 *
	 * @param string $nombre Opción.
	 * @return bool
	 */
	public static function opcion_borrar( $nombre ) {
		$dueno = self::dueno();

		return $dueno ? delete_user_meta( $dueno, $nombre ) : delete_option( $nombre );
	}

	/*
	 * ------------------------------------------------------------------
	 * Cupos diarios
	 * ------------------------------------------------------------------
	 */

	/**
	 * Cuánto puede crear un visitante por día, por tipo.
	 *
	 * Los números alcanzan de sobra para probar todo con calma y cortan a un
	 * robot que quiera llenar la base. Están acá y no repartidos para poder
	 * ajustarlos en un solo sitio (o con el filtro).
	 *
	 * @return array
	 */
	public static function cupos() {
		return apply_filters(
			'mipos_demo_cupos',
			array(
				'venta'       => 150,
				'cliente'     => 40,
				'producto'    => 25,
				'gasto'       => 100,
				'cotizacion'  => 40,
				'ingreso'     => 60,
				'abono'       => 150,
				'importacion' => 5,
				'devolucion'  => 50,
				'edicion'     => 400,
			)
		);
	}

	/**
	 * Consume una unidad del cupo del día. Para el administrador no hay cupo.
	 *
	 * @param string $tipo Clave de `cupos()`.
	 * @return true|WP_Error
	 */
	public static function cupo( $tipo ) {
		$dueno = self::dueno();

		if ( ! $dueno ) {
			return true;
		}

		$cupos = self::cupos();
		$tope  = isset( $cupos[ $tipo ] ) ? (int) $cupos[ $tipo ] : 50;
		$hoy   = wp_date( 'Y-m-d' );
		$usado = get_user_meta( $dueno, self::META_CUPOS, true );

		if ( ! is_array( $usado ) || ! isset( $usado['fecha'] ) || $usado['fecha'] !== $hoy ) {
			$usado = array(
				'fecha'   => $hoy,
				'conteos' => array(),
			);
		}

		$n = isset( $usado['conteos'][ $tipo ] ) ? (int) $usado['conteos'][ $tipo ] : 0;

		if ( $n >= $tope ) {
			return new WP_Error(
				'mipos_demo_cupo',
				sprintf(
					/* translators: tope diario */
					__( 'Llegaste al límite de la demo para hoy (%d). Se reinicia mañana.', 'mipos' ),
					$tope
				),
				array( 'status' => 429 )
			);
		}

		$usado['conteos'][ $tipo ] = $n + 1;
		update_user_meta( $dueno, self::META_CUPOS, $usado );

		return true;
	}

	/**
	 * Lo mismo que `cupo()`, pero corta la petición del panel con un mensaje.
	 *
	 * @param string $tipo Clave de `cupos()`.
	 */
	public static function cupo_o_morir( $tipo ) {
		$ok = self::cupo( $tipo );

		if ( is_wp_error( $ok ) ) {
			wp_die( esc_html( $ok->get_error_message() ), esc_html__( 'Demo', 'mipos' ), array( 'response' => 429, 'back_link' => true ) );
		}
	}

	/*
	 * ------------------------------------------------------------------
	 * micatalogo
	 * ------------------------------------------------------------------
	 */

	/**
	 * micatalogo usa la misma capacidad que el POS.
	 *
	 * @return string
	 */
	public static function capacidad_micat() {
		return MIPOS_CAP;
	}

	/**
	 * El visitante ve las pantallas de micatalogo sin poder escribir.
	 *
	 * @param bool $solo    Lo que venía.
	 * @param int  $user_id Usuario.
	 * @return bool
	 */
	public static function micat_solo_lectura( $solo, $user_id = 0 ) {
		return $solo || self::es_visitante( $user_id ? $user_id : null );
	}
}

