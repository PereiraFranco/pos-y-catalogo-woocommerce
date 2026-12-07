<?php
/**
 * Pantallas de administración.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Menús, assets y formularios.
 */
class MIPOS_Admin {

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_mipos_save_customer', array( $this, 'handle_save_customer' ) );
		add_action( 'in_admin_header', array( $this, 'phone_nav' ) );
		add_action( 'admin_post_mipos_add_payment', array( $this, 'handle_add_payment' ) );
		add_action( 'admin_post_mipos_adjust_debt', array( $this, 'handle_adjust_debt' ) );
		add_action( 'admin_post_mipos_delete_customer', array( $this, 'handle_delete_customer' ) );
	}

	/**
	 * Menú principal.
	 */
	public function menu() {
		/*
		 * Posición 1: arriba de todo, incluso del Escritorio, que está en la 2.
		 *
		 * Antes estaba en 55, que es el bloque de WooCommerce (55.5) y Productos
		 * (55.6): quedaba a media página de menú, por debajo de Entradas,
		 * Medios, Páginas y Comentarios, que en esta tienda no se usan. La caja
		 * es lo que se abre todos los días y tenía que buscarse.
		 *
		 * Si otro plugin ya ocupó la 1, WordPress corre el nuestro unos milésimos
		 * más abajo en vez de pisarlo (add_menu_page lo resuelve solo desde 5.3).
		 */
		add_menu_page(
			__( 'Punto de venta', 'mipos' ),
			__( 'POS', 'mipos' ),
			MIPOS_CAP,
			'mipos',
			array( $this, 'render_pos' ),
			'dashicons-cart',
			1
		);

		add_submenu_page(
			'mipos',
			__( 'Punto de venta', 'mipos' ),
			__( 'Vender', 'mipos' ),
			MIPOS_CAP,
			'mipos',
			array( $this, 'render_pos' )
		);

		add_submenu_page(
			'mipos',
			__( 'Ventas', 'mipos' ),
			__( 'Ventas', 'mipos' ),
			MIPOS_CAP,
			'mipos-ventas',
			array( $this, 'render_sales' )
		);

		add_submenu_page(
			'mipos',
			__( 'Clientes y fiados', 'mipos' ),
			__( 'Clientes y fiados', 'mipos' ),
			MIPOS_CAP,
			'mipos-clientes',
			array( $this, 'render_customers' )
		);

		// Justo debajo de Clientes y fiados: es la otra mitad del fiado, la
		// plata que vuelve. Lo pidió él como entrada propia del menú.
		add_submenu_page(
			'mipos',
			__( 'Abonos', 'mipos' ),
			__( 'Abonos', 'mipos' ),
			MIPOS_CAP,
			MIPOS_Payments::PAGINA,
			array( $this, 'render_payments' )
		);

		add_submenu_page(
			'mipos',
			__( 'Reportes', 'mipos' ),
			__( 'Reportes', 'mipos' ),
			MIPOS_CAP,
			'mipos-reportes',
			array( $this, 'render_reports' )
		);

		add_submenu_page(
			'mipos',
			__( 'Productos vendidos', 'mipos' ),
			__( 'Productos vendidos', 'mipos' ),
			MIPOS_CAP,
			'mipos-productos',
			array( $this, 'render_products' )
		);

		add_submenu_page(
			'mipos',
			__( 'Catálogo', 'mipos' ),
			__( 'Catálogo', 'mipos' ),
			MIPOS_CAP,
			'mipos-catalogo',
			array( $this, 'render_catalog' )
		);

		add_submenu_page(
			'mipos',
			__( 'Gastos', 'mipos' ),
			__( 'Gastos', 'mipos' ),
			MIPOS_CAP,
			'mipos-gastos',
			array( $this, 'render_expenses' )
		);

		add_submenu_page(
			'mipos',
			__( 'Compras Productos', 'mipos' ),
			__( 'Compras Productos', 'mipos' ),
			MIPOS_CAP,
			'mipos-compras',
			array( $this, 'render_purchases' )
		);

		add_submenu_page(
			'mipos',
			__( 'Cotizaciones', 'mipos' ),
			__( 'Cotizaciones', 'mipos' ),
			MIPOS_CAP,
			'mipos-cotizaciones',
			array( $this, 'render_quotes' )
		);

		add_submenu_page(
			'mipos',
			__( 'Histórico', 'mipos' ),
			__( 'Histórico', 'mipos' ),
			MIPOS_CAP,
			'mipos-historico',
			array( $this, 'render_history' )
		);

		add_submenu_page(
			'mipos',
			__( 'Importar datos', 'mipos' ),
			__( 'Importar datos', 'mipos' ),
			MIPOS_CAP,
			'mipos-importar',
			array( $this, 'render_import' )
		);

		add_submenu_page(
			'mipos',
			__( 'Ajustes', 'mipos' ),
			__( 'Ajustes', 'mipos' ),
			MIPOS_CAP,
			'mipos-ajustes',
			array( $this, 'render_settings' )
		);
	}

	/**
	 * Pantalla de reportes.
	 */
	public function render_reports() {
		require MIPOS_PATH . 'admin/views/reports.php';
	}

	/**
	 * Pantalla de productos vendidos.
	 */
	public function render_products() {
		require MIPOS_PATH . 'admin/views/products.php';
	}

	/**
	 * Pantalla de gastos.
	 */
	public function render_expenses() {
		// El retiro de efectivo se abre como ventana desde Vender y desde
		// Gastos. Se enruta igual que la ficha del cliente: misma pantalla del
		// panel, otra vista.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['retirar'] ) ) {
			require MIPOS_PATH . 'admin/views/withdraw.php';
			return;
		}

		// El ingreso es el espejo del retiro y se enruta igual.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['ingresar'] ) ) {
			require MIPOS_PATH . 'admin/views/cash-in.php';
			return;
		}

		// La merma va por el mismo camino: es una acción suelta, no una consulta.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['merma'] ) ) {
			require MIPOS_PATH . 'admin/views/waste.php';
			return;
		}

		require MIPOS_PATH . 'admin/views/expenses.php';
	}

	/**
	 * Pantalla de abonos: toda la plata que entró a pagar fiados.
	 */
	public function render_payments() {
		require MIPOS_PATH . 'admin/views/payments.php';
	}

	/**
	 * Pantalla de cotizaciones.
	 *
	 * Se enruta por `?action=` como la ficha del cliente. El detalle de cada
	 * cotización es su propio documento, así que por ahora solo hay listado.
	 */
	public function render_quotes() {
		require MIPOS_PATH . 'admin/views/quotes-list.php';
	}

	/**
	 * Pantalla de ventas: revisar y corregir lo ya vendido.
	 */
	public function render_sales() {
		require MIPOS_PATH . 'admin/views/sales-list.php';
	}

	/**
	 * Catálogo: corregir precios, costos, stock y códigos.
	 */
	public function render_catalog() {
		require MIPOS_PATH . 'admin/views/catalog.php';
	}

	/**
	 * Pantalla de compras de mercadería.
	 *
	 * Es el mismo gasto de categoría "mercadería" que se puede anotar desde
	 * Gastos, con dos diferencias: acá no hay que elegir la categoría y lo que
	 * se lleva tecleado sobrevive a cerrar la página.
	 */
	public function render_purchases() {
		// Los precios de compra son su propia pantalla, pero cuelgan de Compras
		// Productos en vez de sumar una entrada al menú lateral, que ya tiene
		// doce. Mismo enrutado que la ficha del cliente y el retiro de efectivo.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['vista'] ) && 'precios' === sanitize_key( wp_unslash( $_GET['vista'] ) ) ) {
			require MIPOS_PATH . 'admin/views/purchase-prices.php';
			return;
		}

		require MIPOS_PATH . 'admin/views/purchases.php';
	}

	/**
	 * Pantalla de importación.
	 */
	public function render_import() {
		require MIPOS_PATH . 'admin/views/import.php';
	}

	/**
	 * Pantalla del histórico importado.
	 */
	public function render_history() {
		require MIPOS_PATH . 'admin/views/history.php';
	}

	/**
	 * Pantalla de ajustes.
	 */
	public function render_settings() {
		require MIPOS_PATH . 'admin/views/settings.php';
	}

	/**
	 * Navegación propia para el teléfono.
	 *
	 * En pantallas chicas WordPress esconde el menú POS de la barra superior y
	 * pliega el menú lateral, así que para ir de una pantalla del plugin a otra
	 * había que abrir la hamburguesa y bucear en la lista completa del panel.
	 * Esto pone las pantallas del día a día a un toque. El CSS la muestra solo
	 * bajo los 782 px; en el escritorio sobra, porque ahí el menú se ve.
	 */
	public function phone_nav() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( 0 !== strpos( $page, 'mipos' ) || ! current_user_can( MIPOS_CAP ) ) {
			return;
		}

		// La ventana emergente es para una sola tarea: navegar desde ahí
		// confundiría más que ayudar.
		if ( MIPOS_Modal::is_modal() ) {
			return;
		}

		$items = apply_filters(
			'mipos_phone_nav_items',
			array(
				'mipos'           => __( 'Vender', 'mipos' ),
				'mipos-clientes'  => __( 'Clientes', 'mipos' ),
				'mipos-reportes'  => __( 'Reportes', 'mipos' ),
				'mipos-productos' => __( 'Vendidos', 'mipos' ),
				'mipos-gastos'    => __( 'Gastos', 'mipos' ),
			)
		);

		echo '<nav class="mipos-nav" aria-label="' . esc_attr__( 'Pantallas del POS', 'mipos' ) . '">';

		foreach ( $items as $slug => $label ) {
			printf(
				'<a class="mipos-nav__item%1$s" href="%2$s"%3$s>%4$s</a>',
				$slug === $page ? ' is-active' : '',
				esc_url( admin_url( 'admin.php?page=' . $slug ) ),
				$slug === $page ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}

		echo '</nav>';
	}

	/**
	 * CSS y JS solo en nuestras pantallas.
	 *
	 * @param string $hook Hook de la página.
	 */
	public function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'mipos' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$slug = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		self::enqueue( 'toplevel_page_mipos' === $hook ? 'mipos' : $slug );
	}

	/**
	 * Carga el CSS y el JS de una pantalla del plugin.
	 *
	 * Está separado de assets() porque la ventana emergente arma su propia
	 * página y necesita pedir los mismos archivos sin pasar por el ciclo normal
	 * del panel de WordPress.
	 *
	 * @param string $page Slug de la pantalla ('mipos' es el punto de venta).
	 */
	public static function enqueue( $page ) {
		wp_enqueue_style( 'mipos', MIPOS_URL . 'assets/css/pos.css', array(), MIPOS_VERSION );

		// El arqueo de caja: multiplica y suma los billetes en vivo.
		if ( 'mipos-reportes' === $page ) {
			wp_enqueue_script( 'mipos-cash', MIPOS_URL . 'assets/js/cash.js', array(), MIPOS_VERSION, true );

			$mipos_dia = ( isset( $_GET['from'] ) && isset( $_GET['to'] ) && $_GET['from'] === $_GET['to'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				? sanitize_text_field( wp_unslash( $_GET['from'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				: wp_date( 'Y-m-d' );

			$mipos_caja_hoy = MIPOS_Cutoff::data( $mipos_dia, $mipos_dia );

			wp_localize_script(
				'mipos-cash',
				'MIPOS_CASH',
				array(
					'expected' => (float) $mipos_caja_hoy['expected_cash'],
					'symbol'   => html_entity_decode( get_woocommerce_currency_symbol() ),
					// El de la tienda y no el del idioma: los números del panel los
					// escriben PHP y JS a la vez, uno encima del otro.
					'thousand' => wc_get_price_thousand_separator(),
					'i18n'     => array(
						'cuadra' => __( 'La caja cuadra.', 'mipos' ),
						'faltan' => __( 'Faltan %s', 'mipos' ),
						'sobran' => __( 'Sobran %s', 'mipos' ),
					),
				)
			);
		}

		// Imprimir sin que se abra una pestaña: la boleta de una venta en Ventas
		// y el comprobante de un abono en Clientes. Un solo archivo para los dos,
		// porque la decisión de cuándo NO imprimir solo —el teléfono, el ajuste
		// de ventana aparte— tiene que ser la misma en las dos pantallas.
		if ( in_array( $page, array( 'mipos-ventas', 'mipos-clientes' ), true ) ) {
			wp_enqueue_script( 'mipos-print', MIPOS_URL . 'assets/js/print.js', array(), MIPOS_VERSION, true );

			wp_localize_script(
				'mipos-print',
				'MIPOS_PRINT',
				array(
					'printMode' => MIPOS_Settings::get( 'receipt_print_mode', 'frame' ),
					'i18n'      => array(
						'printing' => __( 'Imprimiendo…', 'mipos' ),
					),
				)
			);
		}

		// El total en vivo del formulario de devolución.
		if ( 'mipos-ventas' === $page ) {
			wp_enqueue_script( 'mipos-sales', MIPOS_URL . 'assets/js/sales.js', array(), MIPOS_VERSION, true );

			wp_localize_script(
				'mipos-sales',
				'MIPOS_SALES',
				array(
					'symbol'   => html_entity_decode( get_woocommerce_currency_symbol() ),
					'thousand' => wc_get_price_thousand_separator(),
				)
			);
		}

		// El vuelto en vivo del formulario de abono.
		if ( 'mipos-clientes' === $page ) {
			wp_enqueue_script( 'mipos-payment', MIPOS_URL . 'assets/js/payment.js', array(), MIPOS_VERSION, true );

			wp_localize_script(
				'mipos-payment',
				'MIPOS_PAY',
				array(
					'currency' => mipos_currency_settings(),
					'i18n'     => array(
						'change' => __( 'Vuelto', 'mipos' ),
						'exact'  => __( 'Con este medio de pago el monto tiene que ser exacto.', 'mipos' ),
					),
				)
			);
		}

		// El selector de botones fijos, solo en Ajustes.
		if ( 'mipos-ajustes' === $page ) {
			wp_enqueue_script( 'mipos-settings', MIPOS_URL . 'assets/js/settings.js', array(), MIPOS_VERSION, true );

			wp_localize_script(
				'mipos-settings',
				'MIPOS_SETTINGS',
				array(
					'root'  => esc_url_raw( rest_url( MIPOS_REST::NS ) ),
					'nonce' => wp_create_nonce( 'wp_rest' ),
					'tope'  => MIPOS_QUICK_SLOTS,
					'i18n'  => array(
						'searching' => __( 'Buscando…', 'mipos' ),
						'noResults' => __( 'Sin resultados', 'mipos' ),
						'error'     => __( 'No se pudo buscar.', 'mipos' ),
						/* translators: 1: cuántos van, 2: cuántos caben */
						'count'     => __( '%1$s de %2$s', 'mipos' ),
						/* translators: nombre del producto */
						'remove'    => __( 'Quitar %s', 'mipos' ),
					),
				)
			);
		}

		if ( 'mipos-catalogo' === $page ) {
			// El lector de cámara va antes: `catalog.js` le pregunta si el
			// navegador puede, para decidir si enseña el botón.
			wp_enqueue_script( 'mipos-scanner', MIPOS_URL . 'assets/js/scanner.js', array(), MIPOS_VERSION, true );
			wp_localize_script( 'mipos-scanner', 'MIPOS_SCANNER_CFG', self::scanner_i18n() );

			wp_enqueue_script( 'mipos-catalog', MIPOS_URL . 'assets/js/catalog.js', array( 'mipos-scanner' ), MIPOS_VERSION, true );

			wp_localize_script(
				'mipos-catalog',
				'MIPOS_CATALOGO',
				array(
					'root'  => esc_url_raw( rest_url( MIPOS_REST::NS ) ),
					'nonce' => wp_create_nonce( 'wp_rest' ),
					// Para escribir "antes $4.990" y para saber si la moneda lleva
					// decimales: en pesos, los precios son enteros.
					'currency' => mipos_currency_settings(),
					// El margen de Ajustes, que es con el que viene puesto el modo
					// "dejarlos en el margen que quiero".
					'margen'   => (float) MIPOS_Settings::get( 'low_margin', 15 ),
					'i18n'  => array(
						'guardando' => __( 'guardando…', 'mipos' ),
						'error'     => __( 'No se pudo guardar.', 'mipos' ),
						'finPagina' => __( 'Listo con esta página. Pasa a la siguiente para seguir.', 'mipos' ),
						/* translators: el código que se acaba de guardar */
						'camaraSiguiente' => __( '%s guardado. Aparta el producto y apunta al siguiente.', 'mipos' ),
						'guardar'   => __( 'Guardar cambios', 'mipos' ),
						/* translators: cuántos campos quedan sin guardar */
						'guardarVarios' => __( 'Guardar cambios (%s)', 'mipos' ),
						/* translators: 1: cuál va, 2: cuántos son */
						'guardandoTodos' => __( 'Guardando %1$s de %2$s…', 'mipos' ),
						/* translators: cuántos cambios se guardaron */
						'todoGuardado' => __( 'Listo: %s guardados.', 'mipos' ),
						/* translators: cuántos no se pudieron guardar */
						'algoFallo' => __( 'Quedan %s sin guardar: mira las filas con ✕.', 'mipos' ),
						'sinGuardar' => __( 'sin guardar', 'mipos' ),
						'imprimir'  => __( 'Imprimir códigos', 'mipos' ),
						'precios'   => __( 'Etiquetas de precio', 'mipos' ),
						/* translators: cuántas etiquetas de precio se imprimen */
						'preciosVarios' => __( 'Etiquetas de precio (%s)', 'mipos' ),
						'garantiaAplicar' => __( 'Poner a los marcados', 'mipos' ),
						/* translators: en cuántos productos se puso la garantía */
						'garantiaPuesta'  => __( 'Puesta en %s', 'mipos' ),
						/* translators: cuántos productos van marcados */
						'imprimirVarios' => __( 'Imprimir códigos (%s)', 'mipos' ),
						/* translators: el precio que tenía antes del lote */
						'precioAntes'    => __( 'antes %s', 'mipos' ),
						/* translators: cuántos quedaron con precio nuevo */
						'precioPuestos'  => __( '%s con precio nuevo', 'mipos' ),
						/* translators: cuántos no se movieron */
						'precioIguales'  => __( '%s se quedan igual: el paso de tu escalera es más grande que la subida', 'mipos' ),
						/* translators: cuántos no se pudieron calcular */
						'precioSinDatos' => __( '%s sin precio o sin costo', 'mipos' ),
						/* translators: cuántos quedaron más baratos que antes */
						'precioBajan'    => __( '%s bajan de precio', 'mipos' ),
						/* translators: cuántos de los marcados están en oferta */
						'precioOfertas'  => __( '%s en oferta: lo que se cobra ahí es la oferta, no este precio', 'mipos' ),
						'precioDeshacer' => __( 'Deshacer', 'mipos' ),
						/* translators: cuántos precios se pueden deshacer */
						'precioDeshacerVarios' => __( 'Deshacer (%s)', 'mipos' ),
						/* translators: cuántos volvieron a su precio anterior */
						'precioDeshecho' => __( 'Devueltos %s a su precio anterior', 'mipos' ),
						'precioPasos'    => __( 'Cuántos pasos', 'mipos' ),
						'precioPct'      => __( 'Por ciento', 'mipos' ),
						'precioMonto'    => __( 'Cuántos pesos', 'mipos' ),
						'precioMargen'   => __( 'Margen que quiero (%)', 'mipos' ),
					),
				)
			);
		}

		// Selector de productos de la compra de mercadería: lo usan Gastos y
		// Compras Productos. El borrador solo se enciende en la segunda.
		if ( 'mipos-gastos' === $page || 'mipos-compras' === $page ) {
			$mipos_deps = array();

			// El lector de cámara solo en Compras: en Gastos el bloque de
			// mercadería es un camino secundario y no tiene su botón.
			if ( 'mipos-compras' === $page ) {
				wp_enqueue_script( 'mipos-scanner', MIPOS_URL . 'assets/js/scanner.js', array(), MIPOS_VERSION, true );
				wp_localize_script( 'mipos-scanner', 'MIPOS_SCANNER_CFG', self::scanner_i18n() );
				$mipos_deps[] = 'mipos-scanner';
			}

			wp_enqueue_script( 'mipos-expenses', MIPOS_URL . 'assets/js/expenses.js', $mipos_deps, MIPOS_VERSION, true );

			wp_localize_script(
				'mipos-expenses',
				'MIPOS_GASTOS',
				array(
					'root'     => esc_url_raw( rest_url( MIPOS_REST::NS ) ),
					'nonce'    => wp_create_nonce( 'wp_rest' ),
					'currency' => mipos_currency_settings(),
					'borrador' => 'mipos-compras' === $page,
					// Se vuelve de guardar bien: el borrador ya cumplió y se tira.
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended
					'guardado' => isset( $_GET['mipos_msg'] ) && 'purchase' === $_GET['mipos_msg'],
					'i18n'     => array(
						'producto'      => __( 'Producto', 'mipos' ),
						/* translators: cuántas unidades van en la compra */
						'enCompra'      => __( '%s en la compra', 'mipos' ),
						'cantidad'      => __( 'Cantidad', 'mipos' ),
						'costo'         => __( 'Costo c/u', 'mipos' ),
						'dto'           => __( 'Dto %', 'mipos' ),
						/* translators: lo que se pagó por el producto la vez anterior */
						'ultimaCompra'  => __( 'última compra: %s', 'mipos' ),
						'dtoPropio'     => __( 'Tiene su propio descuento: no sigue al general.', 'mipos' ),
						/* translators: costo con el descuento aplicado */
						'quedaEn'       => __( '= %s c/u', 'mipos' ),
						/* translators: 1: suma sin descuento, 2: cuánto se descontó */
						'conDescuento'  => __( 'antes %1$s, descuento %2$s', 'mipos' ),
						'subtotal'      => __( 'Subtotal', 'mipos' ),
						'quitar'        => __( 'Quitar', 'mipos' ),
						'sinResultados' => __( 'Sin resultados', 'mipos' ),
						'sumaProductos' => __( 'Suma de los productos', 'mipos' ),
						/* translators: amount of the difference */
						'difMas'        => __( 'El monto tiene %s de más que los productos. Se anota igual; al stock entra solo lo de la lista.', 'mipos' ),
						/* translators: amount of the difference */
						'difMenos'      => __( 'El monto tiene %s de menos que los productos.', 'mipos' ),
					),
				)
			);
		}

		if ( 'mipos' !== $page ) {
			return;
		}

		// El lector de cámara va antes: `pos.js` le pregunta si el navegador
		// puede para decidir si enseña el botón Escáner.
		wp_enqueue_script( 'mipos-scanner', MIPOS_URL . 'assets/js/scanner.js', array(), MIPOS_VERSION, true );
		wp_localize_script( 'mipos-scanner', 'MIPOS_SCANNER_CFG', self::scanner_i18n() );

		wp_enqueue_script( 'mipos', MIPOS_URL . 'assets/js/pos.js', array( 'mipos-scanner' ), MIPOS_VERSION, true );

		wp_localize_script(
			'mipos',
			'MIPOS',
			array(
				'root'      => esc_url_raw( rest_url( MIPOS_REST::NS ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'currency'  => mipos_currency_settings(),
				'store'     => get_bloginfo( 'name' ),
				'methods'   => mipos_payment_methods(),
				// El redondeo del efectivo, para poder anticiparlo en pantalla. El
				// que decide es el servidor: acá solo se dibuja.
				'cashRounding' => (int) MIPOS_Settings::get( 'cash_rounding', 0 ),
				'roundMax'     => MIPOS_ROUND_MAX,
				'roundPct'     => MIPOS_ROUND_PCT,
				'autoPrint' => 'yes' === MIPOS_Settings::get( 'receipt_auto', 'yes' ),
				'autoPrintCredit' => 'yes' === MIPOS_Settings::get( 'receipt_auto_credit', 'yes' ),
				'printMode' => MIPOS_Settings::get( 'receipt_print_mode', 'frame' ),
				'customers' => admin_url( 'admin.php?page=mipos-clientes' ),
				// Ya calculados acá: la rejilla se dibuja sin pedir nada.
				'rapidos'   => mipos_quick_products(),
				'i18n'      => array(
					'notFound'      => __( 'Producto no encontrado', 'mipos' ),
					/* translators: número de la cotización que se soltó sola */
					'cotizaSuelta'  => __( 'Se soltó %s: el carrito ya no es el de esa cotización.', 'mipos' ),
					/* translators: número de la cotización que se soltó a mano */
					'cotizaSoltada' => __( '%s queda como estaba: esta venta no la cierra.', 'mipos' ),
					/* translators: cuánto sube el cobro por redondear */
					'redondeo'      => __( '(redondeo %s)', 'mipos' ),
					'emptyCart'     => __( 'Escanea un código para empezar la venta.', 'mipos' ),
					'noCustomer'    => __( 'Sin cliente', 'mipos' ),
					'creditNeeds'   => __( 'El fiado necesita un cliente seleccionado.', 'mipos' ),
					/* translators: lo que falta por repartir entre las formas de pago */
					'mixedLeft'     => __( 'Falta repartir %s', 'mipos' ),
					/* translators: lo repartido de más */
					'mixedOver'     => __( 'Te pasaste por %s', 'mipos' ),
					'mixedOk'       => __( 'Cuadra', 'mipos' ),
					/* translators: forma de pago a la que le falta el monto */
					'mixedMissing'  => __( 'Falta cuánto se paga con %s', 'mipos' ),
					'mixedInvalid'  => __( 'Reparte el total exacto de la venta entre las formas de pago.', 'mipos' ),
					/* translators: lo que el cliente trae de vuelta en un cambio */
					'mixedExchange' => __( 'Reparte el total de la venta. Lo que trae de vuelta (%s) se le abona a su cuenta, así que una de las formas tiene que ser Fiado.', 'mipos' ),
					/* translators: la parte de la venta que quedó a la cuenta del cliente */
					'mixedCredit'   => __( 'Quedan fiados %s', 'mipos' ),
					'confirmClear'  => __( '¿Vaciar el carrito?', 'mipos' ),
					'saleDone'      => __( 'Venta registrada', 'mipos' ),
					'receipt'       => __( 'Comprobante', 'mipos' ),
					'change'        => __( 'Vuelto', 'mipos' ),
					'balanceAfter'  => __( 'Saldo del cliente', 'mipos' ),
					'searching'     => __( 'Buscando…', 'mipos' ),
					'noResults'     => __( 'Sin resultados', 'mipos' ),
					'owes'          => __( 'debe', 'mipos' ),
					'paymentDone'   => __( 'Abono registrado', 'mipos' ),
					'printPayment'  => __( 'Imprimir comprobante', 'mipos' ),
					'giveChange'    => __( 'entrega de vuelto', 'mipos' ),
					'savePayment'   => __( 'Registrar abono', 'mipos' ),
					'loanDone'      => __( 'Préstamo registrado', 'mipos' ),
					'loanAmountNeeded' => __( 'Escribe cuánto le prestas.', 'mipos' ),
					'saveLoan'      => __( 'Registrar préstamo', 'mipos' ),
					/* translators: cupo que le queda al cliente */
					'creditLeft'    => __( 'Cupo disponible: %s', 'mipos' ),
					'creditNoCap'   => __( 'Fiado sin tope.', 'mipos' ),
					'payAmountNeeded' => __( 'Escribe el monto del abono.', 'mipos' ),
					'payExact'      => __( 'Con este medio de pago el monto tiene que ser exacto.', 'mipos' ),
					'inCart'        => __( '%s en el carrito', 'mipos' ),
					'oneItem'       => __( '1 artículo', 'mipos' ),
					'manyItems'     => __( '%s artículos', 'mipos' ),
					'networkError'  => __( 'No se pudo conectar. Revisa la conexión e intenta de nuevo.', 'mipos' ),
					'holdTitle'     => __( 'En espera', 'mipos' ),
					'holdAsk'       => __( '¿Cómo la reconoces después? (ej: la señora del pan)', 'mipos' ),
					/* translators: número de la venta en espera sin nombre */
					'holdUnnamed'   => __( 'Venta %s', 'mipos' ),
					'holdLine'      => __( '1 producto', 'mipos' ),
					/* translators: cuántos productos distintos tiene la venta apartada */
					'holdLines'     => __( '%s productos', 'mipos' ),
					/* translators: tope de ventas en espera */
					'holdFull'      => __( 'Ya tienes %s ventas en espera. Retoma o descarta alguna.', 'mipos' ),
					'holdReplace'   => __( 'Esto reemplaza el carrito de ahora. ¿Seguir?', 'mipos' ),
					/* translators: nombre de la venta que se retoma */
					'holdBack'      => __( 'Retomaste: %s', 'mipos' ),
					/* translators: nombre de la venta que se descarta */
					'holdDrop'      => __( '¿Descartar "%s"? No se puede deshacer.', 'mipos' ),
					/* translators: nombre de la venta que se descarta */
					'holdDropOne'   => __( 'Descartar %s', 'mipos' ),
					'holdNoRoom'    => __( 'No se pudo guardar la venta en espera.', 'mipos' ),
					'quickTitle'    => __( 'Los que más vendes', 'mipos' ),
					'cambioTrae'     => __( 'Trae de la boleta', 'mipos' ),
					'cambioPagar'    => __( 'A pagar', 'mipos' ),
					'cambioDevolver' => __( 'A devolver', 'mipos' ),
					'cambioNumero'   => __( 'Escribe el número de la boleta.', 'mipos' ),
					'cambioBoleta'   => __( 'Boleta', 'mipos' ),
					'cambioDevuelta' => __( 'ya devuelta', 'mipos' ),
					'cambioCargado'  => __( 'Cambio cargado', 'mipos' ),
					'cambioAhora'    => __( 'ahora escanea lo que se lleva', 'mipos' ),
				),
			)
		);
	}

	/**
	 * Pantalla del POS.
	 */
	public function render_pos() {
		require MIPOS_PATH . 'admin/views/pos.php';
	}

	/**
	 * Pantalla de clientes.
	 */
	public function render_customers() {
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : 'list';
		$id     = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;

		if ( 'view' === $action && $id ) {
			$customer = MIPOS_Customers::get( $id );

			if ( $customer ) {
				require MIPOS_PATH . 'admin/views/customer-detail.php';
				return;
			}
		}

		if ( 'edit' === $action || 'new' === $action ) {
			$customer = $id ? MIPOS_Customers::get( $id ) : null;
			require MIPOS_PATH . 'admin/views/customer-form.php';
			return;
		}

		require MIPOS_PATH . 'admin/views/customers-list.php';
	}

	/**
	 * Guarda un cliente desde el formulario.
	 */
	public function handle_save_customer() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_save_customer' );

		$id     = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		$result = MIPOS_Customers::save( wp_unslash( $_POST ), $id );

		if ( is_wp_error( $result ) ) {
			$this->redirect_back(
				array(
					'action'    => $id ? 'edit' : 'new',
					'id'        => $id,
					'mipos_err' => rawurlencode( $result->get_error_message() ),
				)
			);
		}

		$this->redirect_back(
			array(
				'action'    => 'view',
				'id'        => $result,
				'mipos_msg' => 'saved',
			)
		);
	}

	/**
	 * Registra un abono.
	 */
	public function handle_add_payment() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_add_payment' );

		$customer_id = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		$amount      = isset( $_POST['amount'] ) ? wc_format_decimal( wp_unslash( $_POST['amount'] ) ) : 0;
		$method      = isset( $_POST['method'] ) ? sanitize_key( wp_unslash( $_POST['method'] ) ) : 'cash';
		$note        = isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '';
		$fecha       = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';

		$result = MIPOS_Ledger::payment( $customer_id, $amount, $method, $note, $fecha );

		if ( is_wp_error( $result ) ) {
			$this->redirect_back(
				array(
					'action'    => 'view',
					'id'        => $customer_id,
					'mipos_err' => rawurlencode( $result->get_error_message() ),
				)
			);
		}

		$args = array(
			'action'    => 'view',
			'id'        => $customer_id,
			'mipos_msg' => 'payment',
		);

		// El movimiento recién escrito: con esto el aviso puede ofrecer SU
		// comprobante en vez de mandar a buscarlo entre los movimientos.
		if ( ! empty( $result['entry_id'] ) ) {
			$args['mipos_pago'] = (int) $result['entry_id'];
		}

		// Si pasó de más en efectivo, hay que decirle cuánto vuelto dar.
		if ( ! empty( $result['change'] ) ) {
			$args['mipos_change'] = $result['change'];
		}

		// Y si el abono quedó fechado hacia atrás, que el aviso lo diga.
		if ( ! empty( $result['date'] ) ) {
			$args['mipos_date'] = $result['date'];
		}

		$this->redirect_back( $args );
	}

	/**
	 * Cambia la deuda a mano, sin venta ni abono de por medio.
	 */
	public function handle_adjust_debt() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_adjust_debt' );

		$customer_id = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0;
		$monto       = isset( $_POST['amount'] ) ? (float) wc_format_decimal( wp_unslash( $_POST['amount'] ) ) : 0;
		$sentido     = isset( $_POST['direction'] ) ? sanitize_key( wp_unslash( $_POST['direction'] ) ) : 'add';
		$note        = isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '';
		$fecha       = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';

		// El formulario pide el monto siempre en positivo y el sentido aparte:
		// escribir "-500" para rebajar se presta a errores.
		$firmado = 'subtract' === $sentido ? -1 * abs( $monto ) : abs( $monto );

		$result = MIPOS_Ledger::manual_adjust( $customer_id, $firmado, $note, $fecha );

		if ( is_wp_error( $result ) ) {
			$this->redirect_back(
				array(
					'action'    => 'view',
					'id'        => $customer_id,
					'mipos_err' => rawurlencode( $result->get_error_message() ),
				)
			);
		}

		$args = array(
			'action'    => 'view',
			'id'        => $customer_id,
			'mipos_msg' => 'adjust',
		);

		if ( ! empty( $result['date'] ) ) {
			$args['mipos_date'] = $result['date'];
		}

		$this->redirect_back( $args );
	}

	/**
	 * Elimina un cliente.
	 */
	public function handle_delete_customer() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;

		check_admin_referer( 'mipos_delete_customer_' . $id );

		$result = MIPOS_Customers::delete( $id );

		if ( is_wp_error( $result ) ) {
			$this->redirect_back(
				array(
					'action'    => 'view',
					'id'        => $id,
					'mipos_err' => rawurlencode( $result->get_error_message() ),
				)
			);
		}

		$this->redirect_back( array( 'mipos_msg' => 'deleted' ) );
	}

	/**
	 * Vuelve a la pantalla de clientes con parámetros.
	 *
	 * @param array $args Parámetros.
	 */
	private function redirect_back( $args ) {
		if ( ! empty( $_REQUEST['mipos_modal'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$args['mipos_modal'] = 1;
		}

		$page = isset( $args['page'] ) ? $args['page'] : 'mipos-clientes';
		unset( $args['page'] );

		$url = add_query_arg(
			array_merge( array( 'page' => $page ), $args ),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Los textos del lector de cámara.
	 *
	 * Lo usan el Catálogo y Compras Productos: un solo sitio, para que no se
	 * desincronicen.
	 *
	 * @return array
	 */
	private static function scanner_i18n() {
		return array(
			'i18n' => array(
				'cerrar'     => __( 'Cerrar', 'mipos' ),
				// Lo que anuncia el lector de pantalla al abrirse la ventana.
				'titulo'     => __( 'Leer el código con la cámara', 'mipos' ),
				'buscando'   => __( 'Apunta al código…', 'mipos' ),
				'sinPermiso' => __( 'No diste permiso para usar la cámara.', 'mipos' ),
				'sinCamara'  => __( 'No se pudo abrir la cámara.', 'mipos' ),
			),
		);
	}

	/**
	 * Paginador con botones que se pueden tocar con el dedo.
	 *
	 * Reemplaza a `paginate_links()`, que dibuja enlaces de 18 px: en el
	 * teléfono se falla más de lo que se acierta.
	 *
	 * Los enlaces se arman con `add_query_arg( 'paged', N )` **sobre la URL de
	 * ahora**, igual que hacía `paginate_links()`. Así conserva solos los
	 * filtros y el `mipos_modal=1`, sin que cada pantalla tenga que ir
	 * enumerando sus parámetros — que es lo que hacía la de Ventas, y se
	 * rompía callado en cuanto se agregaba un filtro nuevo.
	 *
	 * Con muchas páginas **no se imprimen todas**: primera, última, la actual y
	 * sus vecinas, y «…» en los huecos. Cuarenta botones son peor que los
	 * enlaces chicos de WordPress.
	 *
	 * Con `$ancla` los enlaces terminan en `#loquesea`, para volver al bloque
	 * que se está paginando y no al principio de la pantalla. Hace falta cuando
	 * lo paginado es un panel al final de una página larga, como "qué reponer"
	 * en Reportes; las pantallas que son una tabla y nada más no la necesitan.
	 *
	 * `$arg` es el nombre del parámetro de página. Hace falta cuando hay DOS
	 * bloques paginados en la misma pantalla —"qué reponer" y "capital dormido"
	 * en Reportes—: con el `paged` pelado se pisarían el número entre ellos.
	 *
	 * @param int    $total   Cuántas filas hay en total.
	 * @param int    $per     Filas por página.
	 * @param int    $current Página actual.
	 * @param string $ancla   Opcional. Id al que volver, con o sin `#`.
	 * @param string $arg     Opcional. Parámetro de página; por defecto `paged`.
	 */
	/**
	 * Un encabezado de tabla que ordena al tocarlo.
	 *
	 * Devuelve el `<th>` entero, ya escapado. La dirección se calcula sola: la
	 * columna que ya manda se da vuelta, y una nueva empieza por donde tenga
	 * sentido —lo más caro o lo más reciente primero, los nombres de la A a la Z—.
	 *
	 * La URL se arma con `add_query_arg()` sobre la de ahora, igual que el
	 * paginador, así que conserva el período, los filtros del panel y los del
	 * panel de al lado. Y **vuelve a la página 1**: quedarse en la siete después
	 * de reordenar es mirar filas al azar.
	 *
	 * La columna y la dirección viajan juntas en **un solo parámetro**
	 * (`columna_direccion`), para que el selector que hace lo mismo en el teléfono
	 * —donde no hay encabezados que tocar— no tenga que ponerse de acuerdo con
	 * esto en dos sitios.
	 *
	 * @param array $args etiqueta, clave, orden, dir, columnas, arg, arg_pag, ancla, clase.
	 * @return string
	 */
	public static function sort_th( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'etiqueta' => '',
				'clave'    => '',
				'orden'    => '',
				'dir'      => 'desc',
				'columnas' => array(),
				'arg'      => 'orden',
				'arg_pag'  => 'paged',
				'ancla'    => '',
				'clase'    => '',
			)
		);

		$activa = $args['clave'] === $args['orden'];

		// La flecha dice hacia dónde está ordenado AHORA, no hacia dónde llevaría
		// el clic: es lo que se lee sin pensar.
		$flecha = $activa ? ( 'asc' === $args['dir'] ? ' ↑' : ' ↓' ) : '';
		$aria   = $activa ? ( 'asc' === $args['dir'] ? 'ascending' : 'descending' ) : 'none';

		return sprintf(
			'<th class="%1$s mipos-th-orden%2$s" aria-sort="%3$s"><a href="%4$s">%5$s%6$s</a></th>',
			esc_attr( $args['clase'] ),
			$activa ? ' is-activa' : '',
			esc_attr( $aria ),
			esc_url( self::sort_url( $args ) ),
			esc_html( $args['etiqueta'] ),
			esc_html( $flecha )
		);
	}

	/**
	 * A dónde lleva tocar una columna.
	 *
	 * El único sitio que decide cómo viaja el orden. Tiran de él los encabezados
	 * y la tira de atajos del teléfono: escrito dos veces, un día dirían cosas
	 * distintas.
	 *
	 * @param array $args clave, orden, dir, columnas, arg, arg_pag, ancla.
	 * @return string
	 */
	private static function sort_url( $args ) {
		$activa = $args['clave'] === $args['orden'];
		$suya   = isset( $args['columnas'][ $args['clave'] ] ) ? $args['columnas'][ $args['clave'] ] : 'desc';

		// La que manda se da vuelta; una nueva empieza por lo suyo.
		$siguiente = $activa ? ( 'asc' === $args['dir'] ? 'desc' : 'asc' ) : $suya;

		$url = add_query_arg(
			array(
				$args['arg']     => $args['clave'] . '_' . $siguiente,
				$args['arg_pag'] => 1,
			)
		);

		$ancla = $args['ancla'];

		if ( '' !== $ancla && '#' !== $ancla[0] ) {
			$ancla = '#' . $ancla;
		}

		return $url . $ancla;
	}

	/**
	 * La tira de atajos para ordenar, **solo en el teléfono**.
	 *
	 * Ahí las tablas se vuelven tarjetas y el `<thead>` se esconde, así que los
	 * encabezados que ordenan no existen. Esto los reemplaza con los mismos
	 * enlaces: sin formulario, sin JavaScript y con un toque en vez de dos.
	 *
	 * @param array $args etiquetas (clave => texto), orden, dir, columnas, arg, arg_pag, ancla.
	 * @return string
	 */
	public static function sort_chips( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'etiquetas' => array(),
				'orden'     => '',
				'dir'       => 'desc',
				'columnas'  => array(),
				'arg'       => 'orden',
				'arg_pag'   => 'paged',
				'ancla'     => '',
			)
		);

		if ( ! $args['etiquetas'] ) {
			return '';
		}

		$salida = '<div class="mipos-only-phone mipos-orden-tira">'
			. '<span class="mipos-orden-tira__rotulo">' . esc_html__( 'Ordenar por', 'mipos' ) . '</span>';

		foreach ( $args['etiquetas'] as $clave => $etiqueta ) {
			$activa = $clave === $args['orden'];
			$flecha = $activa ? ( 'asc' === $args['dir'] ? ' ↑' : ' ↓' ) : '';

			$salida .= sprintf(
				'<a class="mipos-orden-tira__item%1$s" href="%2$s">%3$s%4$s</a>',
				$activa ? ' is-activa' : '',
				esc_url( self::sort_url( array_merge( $args, array( 'clave' => $clave ) ) ) ),
				esc_html( $etiqueta ),
				esc_html( $flecha )
			);
		}

		return $salida . '</div>';
	}

	public static function pager( $total, $per, $current, $ancla = '', $arg = 'paged' ) {
		$per     = max( 1, (int) $per );
		$paginas = (int) ceil( (int) $total / $per );

		if ( $paginas < 2 ) {
			return;
		}

		$current = min( max( 1, (int) $current ), $paginas );

		if ( '' !== $ancla && '#' !== $ancla[0] ) {
			$ancla = '#' . $ancla;
		}

		/**
		 * La dirección de una página, sobre la URL de ahora.
		 *
		 * @param int $n Número de página.
		 * @return string
		 */
		$enlace = static function ( $n ) use ( $ancla, $arg ) {
			return add_query_arg( $arg, $n ) . $ancla;
		};

		// Qué números se ven. Hasta siete páginas caben todas.
		if ( $paginas <= 7 ) {
			$numeros = range( 1, $paginas );
		} else {
			$numeros = array( 1, $current - 1, $current, $current + 1, $paginas );
			$numeros = array_filter(
				$numeros,
				static function ( $n ) use ( $paginas ) {
					return $n >= 1 && $n <= $paginas;
				}
			);
			$numeros = array_values( array_unique( $numeros ) );
			sort( $numeros );
		}

		echo '<nav class="mipos-pager" aria-label="' . esc_attr__( 'Páginas', 'mipos' ) . '">';

		if ( $current > 1 ) {
			printf(
				'<a class="mipos-pager__item" href="%1$s" aria-label="%2$s">&laquo;</a>',
				esc_url( $enlace( $current - 1 ) ),
				esc_attr__( 'Página anterior', 'mipos' )
			);
		}

		$previo = 0;

		foreach ( $numeros as $n ) {
			if ( $previo && $n > $previo + 1 ) {
				echo '<span class="mipos-pager__hueco" aria-hidden="true">&hellip;</span>';
			}

			printf(
				'<a class="mipos-pager__item%1$s" href="%2$s"%3$s>%4$s</a>',
				$n === $current ? ' is-active' : '',
				esc_url( $enlace( $n ) ),
				$n === $current ? ' aria-current="page"' : '',
				esc_html( number_format_i18n( $n ) )
			);

			$previo = $n;
		}

		if ( $current < $paginas ) {
			printf(
				'<a class="mipos-pager__item" href="%1$s" aria-label="%2$s">&raquo;</a>',
				esc_url( $enlace( $current + 1 ) ),
				esc_attr__( 'Página siguiente', 'mipos' )
			);
		}

		echo '</nav>';
	}

	/**
	 * Muestra los avisos de las acciones.
	 */
	public static function notices() {
		if ( isset( $_GET['mipos_err'] ) ) {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html( rawurldecode( sanitize_text_field( wp_unslash( $_GET['mipos_err'] ) ) ) )
			);
		}

		if ( ! isset( $_GET['mipos_msg'] ) ) {
			return;
		}

		$messages = array(
			'saved'    => __( 'Cliente guardado.', 'mipos' ),
			'payment'  => __( 'Abono registrado.', 'mipos' ),
			'adjust'   => __( 'Deuda ajustada.', 'mipos' ),
			'deleted'  => __( 'Cliente eliminado.', 'mipos' ),
			'settings' => __( 'Ajustes guardados.', 'mipos' ),
			'expense'  => __( 'Gasto guardado.', 'mipos' ),
			'purchase' => __( 'Compra guardada. El stock y los costos quedaron al día.', 'mipos' ),
			'sale_saved'  => __( 'Venta corregida.', 'mipos' ),
			'sale_voided' => __( 'Venta anulada. El stock volvió a bodega y ya no cuenta en los reportes.', 'mipos' ),
			'withdraw' => __( 'Retiro de efectivo anotado.', 'mipos' ),
			'cash_in'  => __( 'Ingreso de efectivo anotado.', 'mipos' ),
			'waste'    => __( 'Merma anotada: bajó el stock y quedó como gasto. El efectivo del cajón no se movió.', 'mipos' ),
			'cash_in_deleted' => __( 'Ingreso de efectivo eliminado.', 'mipos' ),
			'quote_deleted' => __( 'Cotización eliminada.', 'mipos' ),
			'quote_void'    => __( 'Cotización anulada.', 'mipos' ),
			'quote_open'    => __( 'Cotización reabierta.', 'mipos' ),
			'quote_unlinked' => __( 'Cotización soltada de esa venta: vuelve a quedar abierta. La venta no se tocó.', 'mipos' ),
			'expense_deleted' => __( 'Gasto eliminado.', 'mipos' ),
			'supplier_renamed' => __( 'Proveedor renombrado.', 'mipos' ),
			'history_cleared' => __( 'Historial importado borrado.', 'mipos' ),
			'cash_open' => __( 'Efectivo inicial guardado.', 'mipos' ),
			'cash_count' => __( 'Cierre de caja guardado.', 'mipos' ),
			'return_done' => __( 'Devolución registrada.', 'mipos' ),
			'hist_orders_cleared' => __( 'Se borraron los pedidos creados desde el historial.', 'mipos' ),
			'hist_orders_partial' => __( 'Se borró una parte de los pedidos. Vuelve a pulsar el botón para seguir con el resto.', 'mipos' ),
		);

		$key = sanitize_key( wp_unslash( $_GET['mipos_msg'] ) );

		if ( isset( $messages[ $key ] ) ) {
			$texto = $messages[ $key ];

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( 'payment' === $key && ! empty( $_GET['mipos_change'] ) ) {
				$texto .= ' ' . sprintf(
					/* translators: change to give back */
					__( 'Entrega %s de vuelto.', 'mipos' ),
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended
					mipos_price_text( (float) wp_unslash( $_GET['mipos_change'] ) )
				);
			}

			// Cuántos gastos cambiaron de nombre: si sale 0, el nombre viejo ya no
			// estaba y conviene saberlo en vez de ver "listo" y nada más.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( 'supplier_renamed' === $key && isset( $_GET['mipos_filas'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$filas = (int) wp_unslash( $_GET['mipos_filas'] );

				$texto .= ' ' . sprintf(
					/* translators: cuántos gastos cambiaron de proveedor */
					_n( 'Cambió en %s gasto.', 'Cambió en %s gastos.', $filas, 'mipos' ),
					number_format_i18n( $filas )
				);
			}

			// El arqueo dice de una si cuadró o no: es el dato por el que se cuenta.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( 'cash_count' === $key && isset( $_GET['mipos_dif'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$dif = (float) wc_format_decimal( wp_unslash( $_GET['mipos_dif'] ) );

				if ( abs( $dif ) < 0.5 ) {
					$texto .= ' ' . __( 'La caja cuadró.', 'mipos' );
				} else {
					$texto .= ' ' . sprintf(
						/* translators: diferencia del arqueo */
						$dif < 0 ? __( 'Faltaron %s.', 'mipos' ) : __( 'Sobraron %s.', 'mipos' ),
						mipos_price_text( abs( $dif ) )
					);
				}
			}

			// Cuánto se devolvió, que es el número por el que se pregunta.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( 'return_done' === $key && isset( $_GET['mipos_dev'] ) ) {
				$texto .= ' ' . sprintf(
					/* translators: monto devuelto */
					__( 'Se devolvieron %s.', 'mipos' ),
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended
					mipos_price_text( (float) wc_format_decimal( wp_unslash( $_GET['mipos_dev'] ) ) )
				);
			}

			// Los movimientos que se anotan al día siguiente llevan su fecha: sin
			// esto no habría forma de notar que no quedó en el día de hoy.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$dia = isset( $_GET['mipos_date'] ) ? sanitize_text_field( wp_unslash( $_GET['mipos_date'] ) ) : '';

			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $dia ) ) {
				$texto .= ' ' . sprintf(
					/* translators: día con el que quedó el movimiento */
					__( 'Quedó con fecha %s.', 'mipos' ),
					mysql2date( 'd/m/Y', $dia . ' 00:00:00' )
				);
			}

			// El comprobante del abono recién registrado. Dos botones y no uno:
			// "Ver" para mirarlo o mandarlo —el documento trae sus propios
			// botones de imagen— e "Imprimir" para que salga por la térmica sin
			// abrir pestaña, que además es lo que abre el cajón para guardar la
			// plata que el cliente acaba de pasar.
			$mipos_botones = '';

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( 'payment' === $key && ! empty( $_GET['mipos_pago'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$mipos_pago = absint( wp_unslash( $_GET['mipos_pago'] ) );

				$mipos_botones = sprintf(
					' <a class="button button-small" target="_blank" rel="noopener" href="%1$s">%2$s</a> <a class="button button-small button-primary" data-mipos-print target="_blank" rel="noopener" href="%3$s">%4$s</a>',
					esc_url( MIPOS_Payment_Doc::url( $mipos_pago, array( 'auto' => 0 ) ) ),
					esc_html__( 'Ver comprobante', 'mipos' ),
					esc_url( MIPOS_Payment_Doc::url( $mipos_pago, array( 'auto' => 1 ) ) ),
					esc_html__( 'Imprimir comprobante', 'mipos' )
				);
			}

			printf(
				'<div class="notice notice-success is-dismissible"><p>%s%s</p></div>',
				esc_html( $texto ),
				// Armado justo arriba con esc_url() y esc_html__() en cada hueco.
				// No pasa por wp_kses_post() porque ahí se perdería
				// `data-mipos-print`, que es lo que hace que imprima sin pestaña.
				$mipos_botones // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			);
		}
	}
}
