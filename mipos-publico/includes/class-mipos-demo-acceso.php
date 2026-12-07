<?php
/**
 * Entrada a la demo pública: la página con el botón, la cuenta temporal y la
 * tienda de ejemplo que recibe cada visitante.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cuentas temporales.
 *
 * Por qué una cuenta por visitante y no un usuario `demo/demo` publicado: con
 * un usuario compartido todos pisan lo de todos, y el primero que llega con
 * malas intenciones le deja la tienda llena de basura al entrevistador que
 * entra después. Con una cuenta propia cada uno ve su tienda limpia, con datos
 * de ejemplo, y lo que haga no le llega a nadie.
 *
 * La cuenta no tiene contraseña conocida ni correo real: se entra solo por el
 * botón, y la sesión se pierde al salir o a las 6 horas.
 */
class MIPOS_Demo_Acceso {

	const PARAM          = 'mipos_demo';
	const NONCE          = 'mipos_demo_entrar';
	const POR_HORA       = 3;
	const POR_DIA        = 10;
	const MAX_ACTIVAS    = 300;
	const META_CREADO    = '_mipos_demo_creado';
	const META_PLANTILLA = '_mipos_demo_plantilla';

	/**
	 * Ganchos.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'pagina' ), 0 );
	}

	/**
	 * Rol del visitante: lo justo para ver el POS. Sin `upload_files`, sin
	 * `manage_woocommerce`, sin `edit_posts`. El administrador recibe la
	 * capacidad del POS para poder entrar a revisar.
	 */
	public static function registrar_rol() {
		if ( ! get_role( MIPOS_Demo::ROL ) ) {
			add_role(
				MIPOS_Demo::ROL,
				__( 'Visitante de la demo', 'mipos' ),
				array(
					'read'    => true,
					MIPOS_CAP => true,
				)
			);
		}

		$admin = get_role( 'administrator' );

		if ( $admin && ! $admin->has_cap( MIPOS_CAP ) ) {
			$admin->add_cap( MIPOS_CAP );
		}
	}

	/**
	 * A dónde vuelve el visitante al salir. Se define en `wp-config.php`:
	 * `define( 'MIPOS_DEMO_PORTAFOLIO', 'https://tu-portafolio.cl/' );`
	 *
	 * @return string
	 */
	public static function url_portafolio() {
		$url = defined( 'MIPOS_DEMO_PORTAFOLIO' ) ? MIPOS_DEMO_PORTAFOLIO : home_url( '/' );
		return esc_url_raw( apply_filters( 'mipos_demo_portafolio', $url ) );
	}

	/*
	 * ------------------------------------------------------------------
	 * La página de entrada
	 * ------------------------------------------------------------------
	 */

	/**
	 * `/?mipos_demo=1`: muestra la página o crea la cuenta.
	 */
	public static function pagina() {
		if ( ! isset( $_GET[ self::PARAM ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		nocache_headers();

		if ( MIPOS_Demo::es_visitante() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=mipos' ) );
			exit;
		}

		$error = '';

		if ( 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '' ) ) {
			$res = self::entrar();

			if ( ! is_wp_error( $res ) ) {
				wp_safe_redirect( admin_url( 'admin.php?page=mipos' ) );
				exit;
			}

			$error = $res->get_error_message();
			status_header( 429 === (int) $res->get_error_data() ? 429 : 400 );
		}

		self::dibujar( $error );
		exit;
	}

	/**
	 * La marca de tiempo firmada que viaja en el formulario.
	 *
	 * Un robot que hace POST directo sin cargar la página no la tiene, y uno
	 * que la carga y envía en el mismo instante tampoco pasa (mínimo 2
	 * segundos). No es un captcha: es lo que filtra a los robots tontos sin
	 * molestar a la persona.
	 *
	 * @param int $ts Instante.
	 * @return string
	 */
	private static function firma( $ts ) {
		return $ts . '.' . hash_hmac( 'sha256', 'mipos-demo|' . $ts, wp_salt( 'nonce' ) );
	}

	/**
	 * La IP del visitante, solo como huella: nunca se guarda en claro.
	 *
	 * Detrás de un proxy (Cloudflare, un balanceador) `REMOTE_ADDR` es el del
	 * proxy; para eso está el filtro, que decide de qué cabecera fiarse.
	 *
	 * @return string
	 */
	private static function huella_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip = (string) apply_filters( 'mipos_demo_ip', $ip );

		return substr( hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * Valida el formulario, aplica los límites y crea la cuenta.
	 *
	 * @return true|WP_Error
	 */
	private static function entrar() {
		// phpcs:disable WordPress.Security.NonceVerification -- se verifica en la línea siguiente.
		$nonce   = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		$trampa  = isset( $_POST['sitio_web'] ) ? (string) wp_unslash( $_POST['sitio_web'] ) : '';
		$firmado = isset( $_POST['t'] ) ? sanitize_text_field( wp_unslash( $_POST['t'] ) ) : '';
		// phpcs:enable

		if ( ! wp_verify_nonce( $nonce, self::NONCE ) || '' !== $trampa ) {
			return new WP_Error( 'mipos_demo', __( 'La página caducó. Recárgala y vuelve a intentarlo.', 'mipos' ), 400 );
		}

		$partes = explode( '.', $firmado, 2 );
		$ts     = isset( $partes[0] ) ? (int) $partes[0] : 0;
		$edad   = time() - $ts;

		if ( ! hash_equals( self::firma( $ts ), $firmado ) || $edad < 2 || $edad > HOUR_IN_SECONDS ) {
			return new WP_Error( 'mipos_demo', __( 'La página caducó. Recárgala y vuelve a intentarlo.', 'mipos' ), 400 );
		}

		$huella = self::huella_ip();
		$hora   = 'mipos_demo_h_' . $huella;
		$dia    = 'mipos_demo_d_' . $huella;

		if ( (int) get_transient( $hora ) >= self::POR_HORA || (int) get_transient( $dia ) >= self::POR_DIA ) {
			return new WP_Error( 'mipos_demo', __( 'Ya abriste varias demos desde esta conexión. Vuelve a intentarlo en un rato.', 'mipos' ), 429 );
		}

		if ( self::activas() >= self::MAX_ACTIVAS ) {
			return new WP_Error( 'mipos_demo', __( 'La demo está llena en este momento. Vuelve a intentarlo en un rato.', 'mipos' ), 429 );
		}

		// Se cuenta antes de crear: si la creación falla a medias, el intento
		// igual gastó trabajo del servidor.
		set_transient( $hora, (int) get_transient( $hora ) + 1, HOUR_IN_SECONDS );
		set_transient( $dia, (int) get_transient( $dia ) + 1, DAY_IN_SECONDS );

		$user_id = self::crear_cuenta();

		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		wp_set_current_user( $user_id );
		self::preparar( $user_id );
		wp_set_auth_cookie( $user_id, false, is_ssl() );

		return true;
	}

	/**
	 * Cuántas cuentas de visitante existen ahora.
	 *
	 * @return int
	 */
	public static function activas() {
		$q = new WP_User_Query(
			array(
				'role'        => MIPOS_Demo::ROL,
				'fields'      => 'ID',
				'number'      => 1,
				'count_total' => true,
			)
		);

		return (int) $q->get_total();
	}

	/**
	 * Crea el usuario. Contraseña aleatoria que no se guarda en ninguna parte y
	 * correo en `.invalid`, un dominio reservado que nunca recibe nada.
	 *
	 * @return int|WP_Error
	 */
	private static function crear_cuenta() {
		$clave   = strtolower( wp_generate_password( 10, false, false ) );
		$user_id = wp_insert_user(
			array(
				'user_login'   => 'demo_' . $clave,
				'user_pass'    => wp_generate_password( 32, true, true ),
				'user_email'   => 'demo_' . $clave . '@demo.invalid',
				'display_name' => __( 'Visitante', 'mipos' ),
				'role'         => MIPOS_Demo::ROL,
			)
		);

		if ( is_wp_error( $user_id ) ) {
			return new WP_Error( 'mipos_demo', __( 'No se pudo abrir la demo. Vuelve a intentarlo.', 'mipos' ), 400 );
		}

		update_user_meta( $user_id, self::META_CREADO, time() );
		update_user_meta( $user_id, 'show_admin_bar_front', 'true' );

		return (int) $user_id;
	}

	/*
	 * ------------------------------------------------------------------
	 * La tienda de ejemplo
	 * ------------------------------------------------------------------
	 */

	/**
	 * Arma la tienda del visitante: tablas, productos, ajustes y movimientos de
	 * ejemplo. Corre con el visitante como usuario actual, así que todo lo que
	 * crea el propio plugin (pedidos, fiados) queda a su nombre como si lo
	 * hubiera hecho él.
	 *
	 * @param int $user_id Visitante.
	 */
	public static function preparar( $user_id ) {
		MIPOS_Demo::como(
			$user_id,
			function () use ( $user_id ) {
				MIPOS_Install::create_tables();
				update_user_meta( $user_id, MIPOS_Demo::META_DB, MIPOS_DB_VERSION );

				MIPOS_Demo::opcion_set(
					MIPOS_Settings::OPTION,
					array_merge(
						MIPOS_Settings::defaults(),
						array(
							'receipt_business' => __( 'Almacén Demo', 'mipos' ),
							'receipt_tax_id'   => '76.000.000-0',
							'receipt_address'  => __( 'Av. Siempre Viva 742, Santiago', 'mipos' ),
							'receipt_phone'    => '+56 2 2000 0000',
							'receipt_footer'   => __( "¡Gracias por su compra!\nEsto es una demo: nada de esto es real.", 'mipos' ),
							'backup_auto'      => 'no',
							'cash_float'       => 20000,
						)
					)
				);

				// Los conteos de cada categoría se recalculan una vez al final y
				// no con cada uno de los 56 productos.
				wp_defer_term_counting( true );
				$mapa = self::clonar_productos( $user_id );
				wp_defer_term_counting( false );

				self::sembrar_movimientos( $mapa );
			}
		);
	}

	/**
	 * Clona las plantillas como productos privados del visitante.
	 *
	 * Privados para que no salgan en la tienda pública ni en el POS de otros;
	 * la imagen es la misma de la plantilla (se comparte el adjunto, no se
	 * copia el archivo).
	 *
	 * @param int $user_id Visitante.
	 * @return array sku => id del clon.
	 */
	private static function clonar_productos( $user_id ) {
		$mapa       = array();
		$plantillas = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'meta_key'       => self::META_PLANTILLA, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);

		foreach ( $plantillas as $id ) {
			// Se lee la plantilla sin pasar por el recorte de la demo: es del
			// administrador.
			$p = MIPOS_Demo::como(
				0,
				function () use ( $id ) {
					return wc_get_product( $id );
				}
			);

			if ( ! $p ) {
				continue;
			}

			$c = new WC_Product_Simple();
			$c->set_name( $p->get_name() );
			$c->set_status( 'private' );
			$c->set_catalog_visibility( 'hidden' );
			$c->set_regular_price( $p->get_regular_price() );
			$c->set_sale_price( $p->get_sale_price() );
			$c->set_manage_stock( true );
			$c->set_stock_quantity( $p->get_stock_quantity() );
			$c->set_category_ids( $p->get_category_ids() );
			$c->set_image_id( $p->get_image_id() );
			$c->set_short_description( $p->get_short_description() );

			if ( $p->get_sku() ) {
				$c->set_sku( $p->get_sku() );
			}

			foreach ( array( MIPOS_Product_Fields::BARCODE_KEY, MIPOS_Product_Fields::COST_KEY, MIPOS_Product_Fields::LIST_COST_KEY, MIPOS_Product_Fields::WARRANTY_KEY ) as $clave ) {
				$valor = $p->get_meta( $clave );
				if ( '' !== $valor && null !== $valor ) {
					$c->update_meta_data( $clave, $valor );
				}
			}

			$c->update_meta_data( MIPOS_Demo::META_DUENO, $user_id );
			$c->save();

			// WooCommerce pone de autor al usuario actual, que aquí es el
			// visitante. Si alguna vez no lo es (otra ruta de llamada), se
			// corrige: el autor es lo que recorta el POS.
			if ( (int) get_post_field( 'post_author', $c->get_id() ) !== $user_id ) {
				wp_update_post(
					array(
						'ID'          => $c->get_id(),
						'post_author' => $user_id,
					)
				);
			}

			$mapa[ $p->get_sku() ? $p->get_sku() : 'id' . $id ] = $c->get_id();
		}

		return $mapa;
	}

	/**
	 * Clientes, ventas de los últimos días, un fiado con abono, gastos y una
	 * cotización: lo justo para que Reportes, el corte de caja y la ficha del
	 * cliente no se vean vacíos la primera vez.
	 *
	 * Pasa por las mismas funciones que usa la pantalla, así que los números
	 * cuadran entre sí igual que en una tienda de verdad.
	 *
	 * @param array $mapa sku => id del clon.
	 */
	private static function sembrar_movimientos( $mapa ) {
		$ids = array_values( $mapa );

		if ( count( $ids ) < 6 ) {
			return;
		}

		$clientes = array();

		foreach ( MIPOS_Demo_Datos::clientes() as $datos ) {
			$id = MIPOS_Customers::save( $datos );

			if ( ! is_wp_error( $id ) ) {
				$clientes[] = (int) $id;
			}
		}

		$hoy    = new DateTimeImmutable( 'now', wp_timezone() );
		$medios = array( 'cash', 'cash', 'cash', 'debit', 'transfer', 'credit' );

		// Ventas de los últimos 10 días: siempre los mismos productos para
		// cada visitante (semilla fija), así la demo se ve igual para todos.
		mt_srand( 20261123 );

		// 14 ventas en 10 días: alcanza para que el gráfico tenga forma, y cada
		// una cuesta un pedido completo de WooCommerce mientras el visitante
		// espera mirando el botón.
		for ( $i = 0; $i < 14; $i++ ) {
			$dias   = (int) floor( $i / 1.4 );
			$lineas = array();

			for ( $j = 0, $n = mt_rand( 1, 4 ); $j < $n; $j++ ) {
				$lineas[] = array(
					'product_id' => $ids[ mt_rand( 0, count( $ids ) - 1 ) ],
					'qty'        => mt_rand( 1, 3 ),
				);
			}

			$fiado = $clientes && in_array( $i, array( 4, 9 ), true );

			MIPOS_Order::create(
				array(
					'items'          => $lineas,
					'payment_method' => $fiado ? 'fiado' : $medios[ $i % count( $medios ) ],
					'customer_id'    => $fiado ? $clientes[ 4 === $i ? 0 : 1 ] : 0,
					'date'           => $hoy->modify( '-' . $dias . ' days' )->format( 'Y-m-d' ),
				)
			);
		}

		mt_srand();

		if ( $clientes ) {
			MIPOS_Ledger::payment( $clientes[0], 3000, 'cash', __( 'Abono de ejemplo', 'mipos' ), $hoy->modify( '-1 days' )->format( 'Y-m-d' ) );
		}

		foreach ( MIPOS_Demo_Datos::gastos() as $gasto ) {
			$gasto['date'] = $hoy->modify( '-' . $gasto['dias'] . ' days' )->format( 'Y-m-d' );
			unset( $gasto['dias'] );
			MIPOS_Expenses::save( $gasto );
		}

		MIPOS_Quotes::save_from_cart(
			array(
				'items'         => array(
					array(
						'product_id' => $ids[0],
						'qty'        => 10,
					),
					array(
						'product_id' => $ids[3],
						'qty'        => 6,
					),
				),
				'customer_name' => __( 'Colegio Los Aromos', 'mipos' ),
				'note'          => __( 'Cotización de ejemplo para fin de año.', 'mipos' ),
				'valid_days'    => 15,
			)
		);
	}

	/*
	 * ------------------------------------------------------------------
	 * HTML
	 * ------------------------------------------------------------------
	 */

	/**
	 * La página de entrada. HTML propio, sin el tema: se ve igual en cualquier
	 * instalación y no carga nada de terceros.
	 *
	 * @param string $error Mensaje para mostrar.
	 */
	private static function dibujar( $error ) {
		$accion = add_query_arg( self::PARAM, '1', home_url( '/' ) );
		$volver = self::url_portafolio();
		?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php esc_html_e( 'Probar el POS — Demo', 'mipos' ); ?></title>
<?php
// Esta página no pasa por el tema ni por wp_head(): el ícono del sitio
// (Ajustes → Generales) hay que pedirlo aparte. Sin ícono configurado no
// escribe nada.
wp_site_icon();
?>
<style>
:root{--fondo:#f6f4ef;--tinta:#1d1b18;--suave:#5f5a52;--marca:#0f6b4f;--sobre-marca:#fff;--borde:#ddd7cc;--caja:#fff}
@media (prefers-color-scheme:dark){:root{--fondo:#151412;--tinta:#f1ede6;--suave:#b3ab9f;--marca:#4fc79c;--sobre-marca:#0b1f18;--borde:#36322c;--caja:#1e1c19}}
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:grid;place-items:center;background:var(--fondo);color:var(--tinta);font:16px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;padding:24px}
main{max-width:520px;width:100%;background:var(--caja);border:1px solid var(--borde);border-radius:14px;padding:32px}
h1{font-size:1.6rem;line-height:1.2;margin:0 0 8px}
p{color:var(--suave);margin:0 0 16px}
ul{margin:0 0 24px;padding-left:20px}
li{margin:6px 0}
button{width:100%;font:inherit;font-weight:600;padding:14px 18px;border:0;border-radius:10px;background:var(--marca);color:var(--sobre-marca);cursor:pointer}
button:disabled{opacity:.75;cursor:progress}
button:focus-visible,a:focus-visible{outline:3px solid var(--marca);outline-offset:3px}
.error{background:#fdecea;color:#8a1c12;border-radius:8px;padding:10px 14px;margin-bottom:16px}
.trampa{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}
.pie{display:flex;justify-content:space-between;gap:12px;margin-top:18px;font-size:.92rem}
a{color:var(--marca)}
</style>
</head>
<body>
<main>
	<h1><?php esc_html_e( 'Prueba el punto de venta', 'mipos' ); ?></h1>
	<p><?php esc_html_e( 'Un clic y entras a una tienda de ejemplo, lista para vender.', 'mipos' ); ?></p>
	<ul>
		<li><?php esc_html_e( 'La tienda es solo tuya: nadie más ve lo que vendes, fías o anotas.', 'mipos' ); ?></li>
		<li><?php esc_html_e( 'Trae productos, clientes y ventas de ejemplo para que veas los reportes.', 'mipos' ); ?></li>
		<li><?php esc_html_e( 'Sin registro ni correo. Todo se borra cada día a las 04:00 (hora de Chile).', 'mipos' ); ?></li>
		<li><?php esc_html_e( 'Desde el teléfono (Android con Chrome) puedes escanear con la cámara.', 'mipos' ); ?></li>
	</ul>
	<?php if ( $error ) : ?>
		<div class="error" role="alert"><?php echo esc_html( $error ); ?></div>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( $accion ); ?>" onsubmit="var b=this.querySelector('button');b.disabled=true;b.textContent=b.getAttribute('data-espera');">
		<?php wp_nonce_field( self::NONCE ); ?>
		<input type="hidden" name="t" value="<?php echo esc_attr( self::firma( time() ) ); ?>">
		<div class="trampa" aria-hidden="true">
			<label><?php esc_html_e( 'No llenes este campo', 'mipos' ); ?> <input type="text" name="sitio_web" tabindex="-1" autocomplete="off"></label>
		</div>
		<button type="submit" data-espera="<?php esc_attr_e( 'Preparando tu tienda… (unos segundos)', 'mipos' ); ?>"><?php esc_html_e( 'Entrar a la demo', 'mipos' ); ?></button>
	</form>
	<div class="pie">
		<a href="<?php echo esc_url( $volver ); ?>"><?php esc_html_e( '← Volver al portafolio', 'mipos' ); ?></a>
		<a href="<?php echo esc_url( home_url( '/catalogo/' ) ); ?>"><?php esc_html_e( 'Ver el catálogo', 'mipos' ); ?></a>
	</div>
</main>
</body>
</html>
		<?php
	}
}
