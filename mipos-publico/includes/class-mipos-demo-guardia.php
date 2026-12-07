<?php
/**
 * Encierro del visitante de la demo pública.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lo que el visitante NO puede hacer, en un solo lugar.
 *
 * `MIPOS_Demo` separa los datos de cada visitante; esta clase cierra el resto:
 * el panel de WordPress fuera del POS, la API REST que no es del POS, las
 * acciones que no tienen sentido en una demo (respaldos guardados, borrar el
 * histórico de todos), los correos, y el volumen (cupos y límite de
 * peticiones). Las acciones se cortan ANTES de que corra el manejador del
 * plugin, así que una pantalla nueva del POS queda cubierta por la lista y no
 * por un `if` que alguien tiene que acordarse de poner.
 */
class MIPOS_Demo_Guardia {

	/**
	 * Peticiones por minuto que acepta el POS de un mismo visitante.
	 */
	const PETICIONES_POR_MINUTO = 120;

	/**
	 * Ganchos.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'encerrar_panel' ), 1 );
		// Las pantallas que el rol no puede ver ni llegan a `admin_init`:
		// WordPress las corta antes con un 403. Mejor devolverlo al POS.
		add_action( 'admin_page_access_denied', array( __CLASS__, 'denegado' ), 1 );
		add_action( 'admin_init', array( __CLASS__, 'acciones' ), 2 );
		add_action( 'admin_menu', array( __CLASS__, 'limpiar_menu' ), 999 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'barra' ), 999 );
		add_action( 'wp_before_admin_bar_render', array( __CLASS__, 'barra_limpia' ) );
		add_filter( 'admin_footer_text', array( __CLASS__, 'pie' ), 999 );
		add_filter( 'update_footer', array( __CLASS__, 'pie' ), 999 );
		add_action( 'all_admin_notices', array( __CLASS__, 'aviso' ) );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'rest' ), 1, 3 );
		add_filter( 'pre_wp_mail', array( __CLASS__, 'correo' ), 1, 2 );
		add_filter( 'auth_cookie_expiration', array( __CLASS__, 'duracion_sesion' ), 10, 2 );
		add_filter( 'logout_redirect', array( __CLASS__, 'al_salir' ), 10, 3 );

		// WooCommerce echa del panel (a "Mi cuenta") y le esconde la barra
		// superior a todo usuario sin `edit_posts`. El visitante no la tiene a
		// propósito, así que hay que decirle a WooCommerce que lo deje pasar.
		add_filter( 'woocommerce_prevent_admin_access', array( __CLASS__, 'dejar_pasar' ) );
		add_filter( 'woocommerce_disable_admin_bar', array( __CLASS__, 'dejar_pasar' ) );

		// Lo que vale para todo el sitio, con o sin sesión.
		add_action( 'init', array( __CLASS__, 'sin_xmlrpc' ), 0 );
		add_filter( 'wp_is_application_passwords_available', '__return_false' );
		add_action( 'template_redirect', array( __CLASS__, 'sin_autores' ), 1 );
		add_action( 'send_headers', array( __CLASS__, 'cabeceras' ) );

		// La tienda pública es de muestra: se mira y se llena el carrito (para
		// ver el catálogo funcionando), pero no se compra, no se registra nadie
		// y no se comenta. Cada una de esas puertas termina en un correo a una
		// dirección que escribe un desconocido, o en texto suyo publicado.
		add_action( 'template_redirect', array( __CLASS__, 'tienda_de_muestra' ), 5 );
		add_action( 'woocommerce_before_checkout_process', array( __CLASS__, 'sin_compras' ) );
		add_filter( 'pre_option_users_can_register', '__return_zero' );
		add_filter( 'pre_option_woocommerce_enable_myaccount_registration', array( __CLASS__, 'no' ) );
		add_filter( 'pre_option_woocommerce_enable_reviews', array( __CLASS__, 'no' ) );
		add_filter( 'comments_open', '__return_false', 99 );
		add_filter( 'pings_open', '__return_false', 99 );
		add_action( 'admin_init', array( __CLASS__, 'cabeceras' ), 0 );
	}

	/*
	 * ------------------------------------------------------------------
	 * Panel
	 * ------------------------------------------------------------------
	 */

	/**
	 * Fuera de las pantallas del POS y de micatalogo, el visitante vuelve a
	 * Vender. El panel de WordPress no tiene nada que mostrarle y cada pantalla
	 * que se le deja ver es superficie de ataque gratis.
	 */
	public static function encerrar_panel() {
		if ( ! MIPOS_Demo::es_visitante() || wp_doing_ajax() ) {
			return;
		}

		global $pagenow;

		if ( 'admin-post.php' === $pagenow ) {
			return;
		}

		$pagina = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		if ( 'admin.php' === $pagenow && ( 0 === strpos( $pagina, 'mipos' ) || 0 === strpos( $pagina, 'micatalogo' ) ) ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=mipos' ) );
		exit;
	}

	/**
	 * Para los filtros de WooCommerce que echan del panel o esconden la barra.
	 *
	 * @param bool $echar Lo que WooCommerce iba a hacer.
	 * @return bool
	 */
	public static function dejar_pasar( $echar ) {
		return MIPOS_Demo::es_visitante() ? false : $echar;
	}

	/**
	 * Una pantalla que el rol no puede abrir: vuelta al POS, sin el 403.
	 */
	public static function denegado() {
		if ( MIPOS_Demo::es_visitante() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=mipos' ) );
			exit;
		}
	}

	/**
	 * Saca del menú lo que el rol trae de WordPress (Escritorio, Perfil).
	 */
	public static function limpiar_menu() {
		if ( ! MIPOS_Demo::es_visitante() ) {
			return;
		}

		remove_menu_page( 'index.php' );
		remove_menu_page( 'profile.php' );
	}

	/**
	 * Barra superior: fuera lo de WordPress, y un aviso de demo con "Salir".
	 *
	 * @param WP_Admin_Bar $barra Barra.
	 */
	public static function barra( $barra ) {
		if ( ! MIPOS_Demo::es_visitante() ) {
			return;
		}

		$barra->add_node(
			array(
				'id'     => 'mipos-demo',
				'parent' => 'top-secondary',
				'title'  => esc_html__( 'Modo demo · Salir', 'mipos' ),
				'href'   => wp_logout_url(),
				'meta'   => array(
					'title' => self::texto_reinicio(),
				),
			)
		);
	}

	/**
	 * Quita lo de WordPress de la barra. Va en `wp_before_admin_bar_render`, que
	 * corre después de que todos agregaron lo suyo: hacerlo en `admin_bar_menu`
	 * depende de ganarle en prioridad a cada uno.
	 */
	public static function barra_limpia() {
		global $wp_admin_bar;

		if ( ! MIPOS_Demo::es_visitante() || ! $wp_admin_bar ) {
			return;
		}

		foreach ( array( 'wp-logo', 'comments', 'new-content', 'updates', 'search', 'my-account', 'customize', 'edit-profile', 'user-actions' ) as $nodo ) {
			$wp_admin_bar->remove_node( $nodo );
		}
	}

	/**
	 * El pie del panel ("Gracias por crear con WordPress" y la versión): la
	 * versión exacta de WordPress no tiene por qué verla un desconocido.
	 *
	 * @param string $texto Texto.
	 * @return string
	 */
	public static function pie( $texto ) {
		return MIPOS_Demo::es_visitante() ? '' : $texto;
	}

	/**
	 * Aviso en las pantallas del POS (la ventana emergente no lo muestra: no
	 * corre los avisos del panel, a propósito).
	 */
	public static function aviso() {
		if ( ! MIPOS_Demo::es_visitante() ) {
			return;
		}

		printf(
			'<div class="notice notice-info mipos-demo-aviso"><p><strong>%1$s</strong> %2$s</p></div>',
			esc_html__( 'Estás en la demo pública.', 'mipos' ),
			esc_html( self::texto_reinicio() )
		);
	}

	/**
	 * El texto que explica qué es esta cuenta.
	 *
	 * @return string
	 */
	public static function texto_reinicio() {
		return sprintf(
			/* translators: hora del reinicio */
			__( 'Esta tienda es solo tuya: nadie más ve lo que vendas o anotes. Todo se borra cada día a las %s (hora de Chile).', 'mipos' ),
			MIPOS_Demo_Reinicio::HORA . ':00'
		);
	}

	/*
	 * ------------------------------------------------------------------
	 * Acciones del panel (admin-post.php)
	 * ------------------------------------------------------------------
	 */

	/**
	 * Acciones que no existen en la demo.
	 *
	 * - `backup_file`: los respaldos guardados son del administrador y llevan
	 *   las tablas base.
	 * - `clear_hist_orders` / `hist_continue`: borran o crean pedidos del
	 *   histórico en tandas, sobre todo el sitio.
	 *
	 * @return string[]
	 */
	public static function bloqueadas() {
		return array( 'mipos_backup_file', 'mipos_clear_hist_orders', 'mipos_hist_continue' );
	}

	/**
	 * Qué cupo gasta cada acción que escribe. Lo que no está acá es de solo
	 * lectura (documentos, CSV) y solo pasa por el límite de peticiones.
	 *
	 * @return array acción => tipo de cupo.
	 */
	public static function cupos_por_accion() {
		return array(
			'mipos_save_customer'   => 'cliente',
			'mipos_add_payment'     => 'abono',
			'mipos_adjust_debt'     => 'abono',
			'mipos_cash_in'         => 'ingreso',
			'mipos_save_expense'    => 'gasto',
			'mipos_withdraw_cash'   => 'gasto',
			'mipos_waste'           => 'gasto',
			'mipos_return'          => 'devolucion',
			'mipos_import'          => 'importacion',
			'mipos_delete_customer' => 'edicion',
			'mipos_delete_cash_in'  => 'edicion',
			'mipos_delete_expense'  => 'edicion',
			'mipos_rename_supplier' => 'edicion',
			'mipos_edit_sale'       => 'edicion',
			'mipos_void_sale'       => 'edicion',
			'mipos_delete_quote'    => 'edicion',
			'mipos_quote_status'    => 'edicion',
			'mipos_quote_unlink'    => 'edicion',
			'mipos_save_settings'   => 'edicion',
			'mipos_cash_open'       => 'edicion',
			'mipos_cash_count'      => 'edicion',
			'mipos_clear_history'   => 'edicion',
		);
	}

	/**
	 * Corta o cobra cupo antes de que el manejador del plugin corra.
	 *
	 * Va en `admin_init`, que en admin-post.php se dispara antes que
	 * `admin_post_{acción}`. También crea las tablas del visitante si faltan.
	 */
	public static function acciones() {
		if ( ! MIPOS_Demo::es_visitante() ) {
			return;
		}

		MIPOS_Demo::asegurar_tablas();

		global $pagenow;

		if ( 'admin-post.php' !== $pagenow ) {
			return;
		}

		$accion = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		if ( in_array( $accion, self::bloqueadas(), true ) ) {
			wp_die( esc_html__( 'Esto no está disponible en la demo.', 'mipos' ), esc_html__( 'Demo', 'mipos' ), array( 'response' => 403, 'back_link' => true ) );
		}

		$limite = self::limite_peticiones();

		if ( is_wp_error( $limite ) ) {
			wp_die( esc_html( $limite->get_error_message() ), esc_html__( 'Demo', 'mipos' ), array( 'response' => 429, 'back_link' => true ) );
		}

		$cupos = self::cupos_por_accion();

		if ( isset( $cupos[ $accion ] ) && 'POST' === strtoupper( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' ) ) {
			MIPOS_Demo::cupo_o_morir( $cupos[ $accion ] );
		}
	}

	/*
	 * ------------------------------------------------------------------
	 * API REST
	 * ------------------------------------------------------------------
	 */

	/**
	 * Qué cupo gasta cada ruta REST que escribe.
	 *
	 * @param string $ruta   Ruta, sin la barra inicial.
	 * @param string $metodo Método HTTP.
	 * @return string Tipo de cupo, o '' si no gasta.
	 */
	public static function cupo_de_ruta( $ruta, $metodo ) {
		if ( 'GET' === $metodo ) {
			return '';
		}

		$mapa = array(
			'#^mipos/v1/checkout$#'         => 'venta',
			'#^mipos/v1/customers$#'        => 'cliente',
			'#^mipos/v1/payments$#'         => 'abono',
			'#^mipos/v1/loans$#'            => 'abono',
			'#^mipos/v1/quotes(/\d+)?$#'    => 'cotizacion',
			'#^mipos/v1/products$#'         => 'producto',
			'#^mipos/v1/products/\d+$#'     => 'edicion',
		);

		foreach ( $mapa as $patron => $tipo ) {
			if ( preg_match( $patron, $ruta ) ) {
				return 'DELETE' === $metodo ? 'edicion' : $tipo;
			}
		}

		return 'edicion';
	}

	/**
	 * La API REST, para el visitante, es solo la del POS. Y para nadie sin
	 * sesión la lista de usuarios: es la forma más barata de sacar los nombres
	 * de usuario de un sitio WordPress.
	 *
	 * @param mixed           $resultado Respuesta ya decidida (normalmente null).
	 * @param WP_REST_Server  $servidor  Servidor.
	 * @param WP_REST_Request $peticion  Petición.
	 * @return mixed
	 */
	public static function rest( $resultado, $servidor, $peticion ) {
		if ( null !== $resultado ) {
			return $resultado;
		}

		$ruta = ltrim( (string) $peticion->get_route(), '/' );

		// La compra por la API de bloques de WooCommerce (el checkout nuevo).
		if ( 0 === strpos( $ruta, 'wc/store/v1/checkout' ) || 0 === strpos( $ruta, 'wc/store/checkout' ) ) {
			return new WP_Error( 'mipos_demo', __( 'Esta tienda es de demostración: no se pueden hacer pedidos.', 'mipos' ), array( 'status' => 403 ) );
		}

		if ( ! is_user_logged_in() ) {
			if ( 0 === strpos( $ruta, 'wp/v2/users' ) ) {
				return new WP_Error( 'rest_forbidden', __( 'No disponible.', 'mipos' ), array( 'status' => 401 ) );
			}
			return $resultado;
		}

		if ( ! MIPOS_Demo::es_visitante() ) {
			return $resultado;
		}

		if ( 0 !== strpos( $ruta, 'mipos/v1/' ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Esto no está disponible en la demo.', 'mipos' ), array( 'status' => 403 ) );
		}

		// Las imágenes: el rol no tiene `upload_files` y la ruta ya lo mira,
		// pero es una subida de archivos de un desconocido y vale cortarla aquí.
		if ( preg_match( '#^mipos/v1/products/\d+/image$#', $ruta ) ) {
			return new WP_Error( 'mipos_demo', __( 'En la demo no se suben imágenes.', 'mipos' ), array( 'status' => 403 ) );
		}

		$limite = self::limite_peticiones();

		if ( is_wp_error( $limite ) ) {
			return $limite;
		}

		$tipo = self::cupo_de_ruta( $ruta, strtoupper( $peticion->get_method() ) );

		if ( $tipo ) {
			$ok = MIPOS_Demo::cupo( $tipo );

			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
		}

		return $resultado;
	}

	/**
	 * Límite de peticiones por minuto del visitante, para REST y admin-post.
	 *
	 * @return true|WP_Error
	 */
	public static function limite_peticiones() {
		$clave = 'mipos_demo_rpm_' . get_current_user_id() . '_' . gmdate( 'YmdHi' );
		$n     = (int) get_transient( $clave );

		if ( $n >= self::PETICIONES_POR_MINUTO ) {
			return new WP_Error( 'mipos_demo_lento', __( 'Demasiadas peticiones seguidas. Espera un minuto.', 'mipos' ), array( 'status' => 429 ) );
		}

		set_transient( $clave, $n + 1, 2 * MINUTE_IN_SECONDS );

		return true;
	}

	/*
	 * ------------------------------------------------------------------
	 * Correo y sesión
	 * ------------------------------------------------------------------
	 */

	/**
	 * El sitio de la demo solo le escribe al administrador.
	 *
	 * El POS ya no pone el correo del cliente en el pedido, pero WooCommerce,
	 * WordPress y otros plugins tienen sus propios correos (recuperar
	 * contraseña, pedidos, avisos), y varios salen después, desde WP-Cron, sin
	 * usuario. Cortar en `wp_mail()` por destinatario cubre todo eso: un
	 * formulario público no puede convertirse en un servicio para mandar
	 * correos a quien uno quiera.
	 *
	 * @param null|bool $antes Respuesta previa.
	 * @param array     $datos Argumentos de `wp_mail()`.
	 * @return null|bool
	 */
	public static function correo( $antes, $datos = array() ) {
		if ( null !== $antes ) {
			return $antes;
		}

		if ( MIPOS_Demo::dueno() || MIPOS_Demo::es_visitante() ) {
			return false;
		}

		$para = isset( $datos['to'] ) ? $datos['to'] : array();
		$para = is_array( $para ) ? $para : explode( ',', (string) $para );
		$para = array_filter( array_map( 'trim', $para ) );
		$admin = strtolower( (string) get_option( 'admin_email' ) );

		foreach ( $para as $uno ) {
			// "Nombre <correo>" o el correo solo.
			if ( preg_match( '/<([^>]+)>/', $uno, $m ) ) {
				$uno = $m[1];
			}

			if ( strtolower( trim( $uno ) ) !== $admin ) {
				return false;
			}
		}

		return $para ? null : false;
	}

	/**
	 * La sesión del visitante dura 6 horas.
	 *
	 * @param int $duracion Segundos.
	 * @param int $user_id  Usuario.
	 * @return int
	 */
	public static function duracion_sesion( $duracion, $user_id ) {
		return MIPOS_Demo::es_visitante( $user_id ) ? 6 * HOUR_IN_SECONDS : $duracion;
	}

	/**
	 * Al salir, el visitante vuelve al portafolio.
	 *
	 * @param string  $destino Destino.
	 * @param string  $pedido  Destino pedido.
	 * @param WP_User $user    Usuario que sale.
	 * @return string
	 */
	public static function al_salir( $destino, $pedido, $user ) {
		if ( $user instanceof WP_User && in_array( MIPOS_Demo::ROL, (array) $user->roles, true ) ) {
			return MIPOS_Demo_Acceso::url_portafolio();
		}

		return $destino;
	}

	/*
	 * ------------------------------------------------------------------
	 * Todo el sitio
	 * ------------------------------------------------------------------
	 */

	/**
	 * Para los `pre_option_` que tienen que decir que no.
	 *
	 * @return string
	 */
	public static function no() {
		return 'no';
	}

	/**
	 * La caja y "Mi cuenta" de WooCommerce no existen en la demo: la caja
	 * vuelve al carrito con un aviso, y el visitante del POS que llega a "Mi
	 * cuenta" (cambiar correo, contraseña, direcciones) vuelve al POS.
	 */
	public static function tienda_de_muestra() {
		if ( ! function_exists( 'is_checkout' ) ) {
			return;
		}

		if ( MIPOS_Demo::es_visitante() && is_account_page() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=mipos' ) );
			exit;
		}

		if ( is_checkout() && ! is_wc_endpoint_url( 'order-received' ) ) {
			wc_add_notice( __( 'Esta tienda es de demostración: se puede llenar el carrito, pero no comprar.', 'mipos' ), 'notice' );
			wp_safe_redirect( wc_get_cart_url() );
			exit;
		}
	}

	/**
	 * Por si se llega a procesar una compra igual (el checkout clásico por
	 * AJAX no pasa por `template_redirect`).
	 *
	 * @throws Exception Siempre: WooCommerce lo muestra como aviso.
	 */
	public static function sin_compras() {
		throw new Exception( esc_html__( 'Esta tienda es de demostración: no se pueden hacer pedidos.', 'mipos' ) );
	}

	/**
	 * XML-RPC fuera, entero. El filtro `xmlrpc_enabled` solo apaga los métodos
	 * con contraseña: `system.multicall` sigue vivo y es la forma clásica de
	 * probar cientos de contraseñas en una sola petición.
	 */
	public static function sin_xmlrpc() {
		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			status_header( 403 );
			exit;
		}
	}

	/**
	 * `/?author=1` redirige a `/author/admin/` y entrega el nombre de usuario.
	 */
	public static function sin_autores() {
		if ( isset( $_GET['author'] ) || is_author() ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	/**
	 * Cabeceras de seguridad básicas. La cámara se deja para el mismo sitio:
	 * el escáner del POS la usa.
	 */
	public static function cabeceras() {
		if ( headers_sent() ) {
			return;
		}

		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );
		header( 'Permissions-Policy: camera=(self), microphone=(), geolocation=()' );
	}
}
