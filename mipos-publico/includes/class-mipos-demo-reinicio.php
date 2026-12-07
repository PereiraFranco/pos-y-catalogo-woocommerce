<?php
/**
 * Reinicio diario de la demo pública y siembra de los productos plantilla.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Borra todo lo que crearon los visitantes y deja las plantillas como nuevas.
 *
 * Corre todos los días a las 04:00 (hora de Chile), por tandas para no pasarse
 * del tiempo límite de PHP con cientos de cuentas: cada tanda borra
 * `TANDA` visitantes y, si quedan más, se vuelve a programar al minuto.
 *
 * WP-Cron se dispara con las visitas: en un sitio sin tráfico a las 4 de la
 * mañana el reinicio corre con la primera visita después. Para que sea a la
 * hora, DEMO.md explica cómo dejar un cron real del hosting.
 */
class MIPOS_Demo_Reinicio {

	const EVENTO       = 'mipos_demo_reinicio';
	const EVENTO_TANDA = 'mipos_demo_reinicio_tanda';
	const HORA         = '04';
	const TANDA        = 25;
	const OPCION       = 'mipos_demo_ultimo_reinicio';
	const META_IMAGEN  = '_mipos_demo_imagen';

	/**
	 * Ganchos.
	 */
	public static function init() {
		add_action( self::EVENTO, array( __CLASS__, 'reiniciar' ) );
		add_action( self::EVENTO_TANDA, array( __CLASS__, 'reiniciar' ) );
		add_action( 'init', array( __CLASS__, 'asegurar_evento' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_mipos_demo_reiniciar', array( __CLASS__, 'manejar_boton' ) );
		add_action( 'admin_post_mipos_demo_sembrar', array( __CLASS__, 'manejar_boton' ) );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			WP_CLI::add_command( 'mipos-demo', 'MIPOS_Demo_CLI' );
		}
	}

	/**
	 * Próximo instante de las 04:00 en Chile.
	 *
	 * Se calcula cada día y se programa como evento suelto (no `daily`): un
	 * evento diario se corre una hora con el cambio de horario de invierno y
	 * de verano, y a las 3 o a las 5 ya no coincide con lo que dice la demo.
	 *
	 * @return int
	 */
	public static function proximo() {
		$zona  = new DateTimeZone( 'America/Santiago' );
		$ahora = new DateTimeImmutable( 'now', $zona );
		$hoy   = $ahora->setTime( (int) self::HORA, 0 );

		return ( $hoy > $ahora ? $hoy : $hoy->modify( '+1 day' ) )->getTimestamp();
	}

	/**
	 * Que siempre haya un reinicio programado.
	 */
	public static function asegurar_evento() {
		if ( ! wp_next_scheduled( self::EVENTO ) ) {
			wp_schedule_single_event( self::proximo(), self::EVENTO );
		}
	}

	/*
	 * ------------------------------------------------------------------
	 * Reinicio
	 * ------------------------------------------------------------------
	 */

	/**
	 * Una tanda del reinicio. La última barre huérfanos, resiembra las
	 * plantillas y programa el de mañana.
	 *
	 * @return array Resumen de la tanda.
	 */
	public static function reiniciar() {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}

		require_once ABSPATH . 'wp-admin/includes/user.php';

		$visitantes = get_users(
			array(
				'role'   => MIPOS_Demo::ROL,
				'fields' => 'ID',
				'number' => self::TANDA,
			)
		);

		foreach ( $visitantes as $user_id ) {
			self::borrar_visitante( (int) $user_id );
		}

		$quedan = MIPOS_Demo_Acceso::activas();

		if ( $quedan > 0 ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::EVENTO_TANDA );

			return array(
				'borrados' => count( $visitantes ),
				'quedan'   => $quedan,
			);
		}

		$huerfanos = self::barrer_huerfanos();
		$sembrados = self::sembrar();
		self::limpiar_transients();

		$resumen = array(
			'cuando'    => time(),
			'borrados'  => count( $visitantes ),
			'huerfanos' => $huerfanos,
			'sembrados' => $sembrados,
			'quedan'    => 0,
		);

		update_option( self::OPCION, $resumen, false );

		wp_clear_scheduled_hook( self::EVENTO );
		wp_schedule_single_event( self::proximo(), self::EVENTO );

		return $resumen;
	}

	/**
	 * Borra todo lo de un visitante y al visitante.
	 *
	 * @param int $user_id Visitante.
	 */
	public static function borrar_visitante( $user_id ) {
		global $wpdb;

		if ( ! MIPOS_Demo::es_visitante( $user_id ) ) {
			return;
		}

		self::borrar_pedidos( self::pedidos_con_dueno( $user_id ) );
		self::borrar_productos( self::productos_con_dueno( $user_id ) );

		foreach ( MIPOS_Demo::tablas_de( $user_id ) as $tabla ) {
			$wpdb->query( "DROP TABLE IF EXISTS `{$tabla}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		}

		// Sin reasignar: lo que le quede (no debería quedar nada) se va con él.
		wp_delete_user( $user_id );
	}

	/**
	 * Ids de pedidos y reembolsos con la marca de un dueño (o de cualquiera).
	 *
	 * Por SQL y no por `wc_get_orders()`: esa función pasa por el recorte de la
	 * demo, que es justo lo que aquí no se quiere.
	 *
	 * @param int|null $user_id Dueño (null = todos los que tengan marca).
	 * @return int[]
	 */
	public static function pedidos_con_dueno( $user_id = null ) {
		global $wpdb;

		// Sin HPOS los pedidos viven en `posts` y comparten `postmeta` con los
		// productos, que llevan la misma marca: hay que filtrar por tipo o se
		// cuelan los clones.
		if ( MIPOS_Demo::hpos() ) {
			$sql = "SELECT m.order_id FROM {$wpdb->prefix}wc_orders_meta m WHERE m.meta_key = %s";
		} else {
			$sql = "SELECT m.post_id FROM {$wpdb->postmeta} m
				INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type IN ( 'shop_order', 'shop_order_refund', 'shop_order_placehold' )
				WHERE m.meta_key = %s";
		}

		$args = array( MIPOS_Demo::META_DUENO );

		if ( null !== $user_id ) {
			$sql   .= ' AND m.meta_value = %s';
			$args[] = (string) $user_id;
		}

		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( $sql, $args ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Ids de productos de un visitante: los que son suyos por autor.
	 *
	 * @param int $user_id Visitante.
	 * @return int[]
	 */
	public static function productos_con_dueno( $user_id ) {
		global $wpdb;

		return array_map(
			'intval',
			$wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_author = %d AND post_type IN ( 'product', 'product_variation' )",
					$user_id
				)
			)
		);
	}

	/**
	 * Borra pedidos (los reembolsos primero, porque cuelgan del pedido).
	 *
	 * @param int[] $ids Pedidos.
	 */
	private static function borrar_pedidos( $ids ) {
		$pedidos = array();

		foreach ( $ids as $id ) {
			$o = wc_get_order( $id );

			if ( ! $o ) {
				continue;
			}

			if ( 'shop_order_refund' === $o->get_type() ) {
				$o->delete( true );
				continue;
			}

			$pedidos[] = $o;
		}

		foreach ( $pedidos as $o ) {
			$o->delete( true );
		}
	}

	/**
	 * Borra productos. Las imágenes NO: son las de las plantillas, compartidas.
	 *
	 * @param int[] $ids Productos.
	 */
	private static function borrar_productos( $ids ) {
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );

			if ( $p ) {
				$p->delete( true );
			} else {
				wp_delete_post( $id, true );
			}
		}
	}

	/**
	 * Lo que quedó sin dueño: tablas, pedidos y productos de visitantes que ya
	 * no existen (un reinicio cortado a la mitad, un usuario borrado a mano).
	 *
	 * @return int Cuántas cosas se borraron.
	 */
	public static function barrer_huerfanos() {
		global $wpdb;

		$n      = 0;
		$patron = $wpdb->esc_like( $wpdb->prefix . 'mipos_u' ) . '%';

		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $patron ) ) as $tabla ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( ! preg_match( '/^' . preg_quote( $wpdb->prefix, '/' ) . 'mipos_u(\d+)_[a-z_]+$/', $tabla, $m ) ) {
				continue;
			}

			if ( ! MIPOS_Demo::es_visitante( (int) $m[1] ) ) {
				$wpdb->query( "DROP TABLE IF EXISTS `{$tabla}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
				++$n;
			}
		}

		$huerfanos = array();

		foreach ( self::pedidos_con_dueno() as $id ) {
			if ( ! MIPOS_Demo::es_visitante( MIPOS_Demo::dueno_de_pedido( $id ) ) ) {
				$huerfanos[] = $id;
			}
		}

		self::borrar_pedidos( $huerfanos );
		$n += count( $huerfanos );

		$productos = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m
				INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type IN ( 'product', 'product_variation' )
				WHERE m.meta_key = %s",
				MIPOS_Demo::META_DUENO
			)
		);

		$borrar = array();

		foreach ( $productos as $fila ) {
			if ( ! MIPOS_Demo::es_visitante( (int) $fila->meta_value ) ) {
				$borrar[] = (int) $fila->post_id;
			}
		}

		self::borrar_productos( $borrar );

		return $n + count( $borrar );
	}

	/**
	 * Los transients del plugin: límites por IP, rankings, importaciones.
	 */
	private static function limpiar_transients() {
		global $wpdb;

		$nombres = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT option_name FROM {$wpdb->options}
			WHERE option_name LIKE '\\_transient\\_mipos\\_%'"
		);

		foreach ( $nombres as $nombre ) {
			delete_transient( substr( $nombre, strlen( '_transient_' ) ) );
		}
	}

	/*
	 * ------------------------------------------------------------------
	 * Plantillas
	 * ------------------------------------------------------------------
	 */

	/**
	 * Crea o deja como nuevas las categorías, imágenes y productos plantilla.
	 * Idempotente: se puede correr las veces que haga falta.
	 *
	 * @return int Productos sembrados.
	 */
	public static function sembrar() {
		return MIPOS_Demo::como(
			0,
			function () {
				$terminos = array();

				foreach ( MIPOS_Demo_Datos::categorias() as $slug => $nombre ) {
					$t = get_term_by( 'slug', $slug, 'product_cat' );

					if ( ! $t ) {
						$t = wp_insert_term( $nombre, 'product_cat', array( 'slug' => $slug ) );
						$t = is_wp_error( $t ) ? null : get_term( $t['term_id'], 'product_cat' );
					}

					if ( $t ) {
						$terminos[ $slug ] = (int) $t->term_id;
					}
				}

				$autor = self::autor_plantillas();
				$n     = 0;

				foreach ( MIPOS_Demo_Datos::productos() as $fila ) {
					$id = self::plantilla_por_sku( $fila['sku'] );
					$p  = $id ? wc_get_product( $id ) : new WC_Product_Simple();

					if ( ! $p ) {
						continue;
					}

					$p->set_name( $fila['nombre'] );
					$p->set_status( 'publish' );
					$p->set_catalog_visibility( 'visible' );
					$p->set_regular_price( (string) $fila['precio'] );
					$p->set_sale_price( '' );
					$p->set_manage_stock( true );
					$p->set_stock_quantity( $fila['stock'] );
					$p->set_category_ids( $fila['categoria'] && isset( $terminos[ $fila['categoria'] ] ) ? array( $terminos[ $fila['categoria'] ] ) : array() );

					if ( ! $id ) {
						try {
							$p->set_sku( $fila['sku'] );
						} catch ( Exception $e ) {
							continue;
						}
					}

					$imagen = self::imagen( $fila['sku'], $fila['nombre'] );

					if ( $imagen ) {
						$p->set_image_id( $imagen );
					}

					$p->update_meta_data( MIPOS_Product_Fields::BARCODE_KEY, $fila['codigo'] );
					$p->update_meta_data( MIPOS_Product_Fields::COST_KEY, (string) $fila['costo'] );
					$p->update_meta_data( MIPOS_Product_Fields::LIST_COST_KEY, (string) $fila['costo'] );
					$p->update_meta_data( MIPOS_Demo_Acceso::META_PLANTILLA, 'yes' );
					$p->delete_meta_data( MIPOS_Demo::META_DUENO );

					$guardado = $p->save();

					if ( $guardado && $autor ) {
						wp_update_post(
							array(
								'ID'          => $guardado,
								'post_author' => $autor,
							)
						);
					}

					++$n;
				}

				// Las categorías sin productos visibles no aparecen en los
				// filtros públicos hasta que WooCommerce recuenta.
				if ( function_exists( 'wc_recount_all_terms' ) ) {
					wc_recount_all_terms();
				}

				return $n;
			}
		);
	}

	/**
	 * Id de la plantilla con ese SKU (no de un clon: esos llevan dueño).
	 *
	 * @param string $sku SKU.
	 * @return int
	 */
	private static function plantilla_por_sku( $sku ) {
		global $wpdb;

		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_sku' AND s.meta_value = %s
				INNER JOIN {$wpdb->postmeta} t ON t.post_id = p.ID AND t.meta_key = %s
				WHERE p.post_type = 'product' AND p.post_status <> 'trash'
				ORDER BY p.ID ASC LIMIT 1",
				$sku,
				MIPOS_Demo_Acceso::META_PLANTILLA
			)
		);
	}

	/**
	 * Autor de las plantillas: el primer administrador.
	 *
	 * @return int
	 */
	private static function autor_plantillas() {
		$admins = get_users(
			array(
				'role'    => 'administrator',
				'fields'  => 'ID',
				'number'  => 1,
				'orderby' => 'ID',
			)
		);

		return $admins ? (int) $admins[0] : 0;
	}

	/**
	 * La imagen de un producto plantilla, subida una sola vez a la biblioteca
	 * desde `demo/imagenes/`.
	 *
	 * @param string $sku    SKU.
	 * @param string $nombre Nombre, para el texto alternativo.
	 * @return int Id del adjunto, o 0.
	 */
	private static function imagen( $sku, $nombre ) {
		$ya = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => self::META_IMAGEN, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $sku, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		if ( $ya ) {
			return (int) $ya[0];
		}

		$archivo = MIPOS_PATH . 'demo/imagenes/' . strtolower( $sku ) . '.png';

		if ( ! is_readable( $archivo ) ) {
			return 0;
		}

		require_once ABSPATH . 'wp-admin/includes/image.php';

		$subida = wp_upload_bits( 'demo-' . strtolower( $sku ) . '.png', null, file_get_contents( $archivo ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		if ( ! empty( $subida['error'] ) ) {
			return 0;
		}

		$id = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/png',
				'post_title'     => $nombre,
				'post_status'    => 'inherit',
			),
			$subida['file']
		);

		if ( ! $id || is_wp_error( $id ) ) {
			return 0;
		}

		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $subida['file'] ) );
		update_post_meta( $id, self::META_IMAGEN, $sku );
		update_post_meta( $id, '_wp_attachment_image_alt', $nombre );

		return (int) $id;
	}

	/*
	 * ------------------------------------------------------------------
	 * Pantalla del administrador
	 * ------------------------------------------------------------------
	 */

	/**
	 * Submenú "Demo" bajo POS, solo para el administrador.
	 */
	public static function menu() {
		add_submenu_page(
			'mipos',
			__( 'Demo pública', 'mipos' ),
			__( 'Demo pública', 'mipos' ),
			'manage_options',
			'mipos-demo',
			array( __CLASS__, 'pantalla' )
		);
	}

	/**
	 * Estado de la demo y los dos botones.
	 */
	public static function pantalla() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$ultimo  = get_option( self::OPCION, array() );
		$proximo = wp_next_scheduled( self::EVENTO );
		$formato = get_option( 'date_format' ) . ' H:i';
		$msg     = isset( $_GET['hecho'] ) ? sanitize_key( wp_unslash( $_GET['hecho'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Demo pública', 'mipos' ); ?></h1>
			<?php if ( $msg ) : ?>
				<div class="notice notice-success"><p><?php echo esc_html( 'sembrar' === $msg ? __( 'Plantillas sembradas.', 'mipos' ) : __( 'Reinicio hecho (o en curso, si había muchas cuentas).', 'mipos' ) ); ?></p></div>
			<?php endif; ?>
			<table class="widefat striped" style="max-width:640px">
				<tbody>
					<tr><th><?php esc_html_e( 'Cuentas de visitante activas', 'mipos' ); ?></th><td><?php echo esc_html( (string) MIPOS_Demo_Acceso::activas() ); ?> / <?php echo esc_html( (string) MIPOS_Demo_Acceso::MAX_ACTIVAS ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Último reinicio', 'mipos' ); ?></th><td><?php echo ! empty( $ultimo['cuando'] ) ? esc_html( wp_date( $formato, (int) $ultimo['cuando'] ) . ' · ' . sprintf( /* translators: 1: cuentas, 2: huérfanos */ __( '%1$d cuentas, %2$d huérfanos', 'mipos' ), (int) $ultimo['borrados'], (int) $ultimo['huerfanos'] ) ) : '—'; ?></td></tr>
					<tr><th><?php esc_html_e( 'Próximo reinicio', 'mipos' ); ?></th><td><?php echo $proximo ? esc_html( wp_date( $formato, $proximo ) ) : '—'; ?></td></tr>
					<tr><th><?php esc_html_e( 'Productos plantilla', 'mipos' ); ?></th><td><?php echo esc_html( (string) count( MIPOS_Demo_Datos::productos() ) ); ?></td></tr>
				</tbody>
			</table>
			<p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
					<input type="hidden" name="action" value="mipos_demo_reiniciar">
					<?php wp_nonce_field( 'mipos_demo_reiniciar' ); ?>
					<button class="button button-primary" onclick="return confirm('<?php echo esc_js( __( '¿Borrar ahora todas las cuentas de visitante y lo que crearon?', 'mipos' ) ); ?>')"><?php esc_html_e( 'Reiniciar ahora', 'mipos' ); ?></button>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
					<input type="hidden" name="action" value="mipos_demo_sembrar">
					<?php wp_nonce_field( 'mipos_demo_sembrar' ); ?>
					<button class="button"><?php esc_html_e( 'Volver a sembrar las plantillas', 'mipos' ); ?></button>
				</form>
			</p>
			<p class="description"><?php esc_html_e( 'La entrada para los visitantes es:', 'mipos' ); ?> <code><?php echo esc_html( add_query_arg( MIPOS_Demo_Acceso::PARAM, '1', home_url( '/' ) ) ); ?></code></p>
		</div>
		<?php
	}

	/**
	 * Los botones de la pantalla.
	 */
	public static function manejar_boton() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		$accion = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		check_admin_referer( $accion );

		if ( 'mipos_demo_sembrar' === $accion ) {
			self::sembrar();
			$hecho = 'sembrar';
		} else {
			self::reiniciar();
			$hecho = 'reiniciar';
		}

		wp_safe_redirect( admin_url( 'admin.php?page=mipos-demo&hecho=' . $hecho ) );
		exit;
	}
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {

	/**
	 * Comandos de la demo pública.
	 */
	class MIPOS_Demo_CLI {

		/**
		 * Borra todas las cuentas de visitante y lo que crearon, y resiembra.
		 *
		 * @subcommand reiniciar
		 */
		public function reiniciar() {
			do {
				$r = MIPOS_Demo_Reinicio::reiniciar();
				WP_CLI::log( wp_json_encode( $r ) );
			} while ( ! empty( $r['quedan'] ) );

			wp_clear_scheduled_hook( MIPOS_Demo_Reinicio::EVENTO_TANDA );
			WP_CLI::success( 'Demo reiniciada.' );
		}

		/**
		 * Crea o deja como nuevos los productos plantilla.
		 *
		 * @subcommand sembrar
		 */
		public function sembrar() {
			WP_CLI::success( MIPOS_Demo_Reinicio::sembrar() . ' productos plantilla.' );
		}

		/**
		 * Cuántas cuentas hay y cuándo es el próximo reinicio.
		 *
		 * @subcommand estado
		 */
		public function estado() {
			$proximo = wp_next_scheduled( MIPOS_Demo_Reinicio::EVENTO );
			WP_CLI::log( 'Cuentas activas: ' . MIPOS_Demo_Acceso::activas() );
			WP_CLI::log( 'Próximo reinicio: ' . ( $proximo ? wp_date( 'Y-m-d H:i', $proximo ) : '—' ) );
		}
	}
}
