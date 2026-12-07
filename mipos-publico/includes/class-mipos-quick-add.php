<?php
/**
 * Alta rápida de productos desde la barra superior.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Menú en la barra de administración y ventana de alta rápida.
 */
class MIPOS_Quick_Add {

	/**
	 * Evita imprimir la ventana dos veces.
	 *
	 * @var bool
	 */
	private $printed = false;

	/**
	 * Hooks.
	 */
	public function __construct() {
		/*
		 * Prioridad 35. En la barra superior los nodos salen en el orden en que
		 * se agregan, y los de WordPress se enganchan así: logo (10), mis sitios
		 * (20), nombre del sitio (30), actualizaciones (50), comentarios (60),
		 * "+ Nuevo" (70), "Editar" (80).
		 *
		 * Con 80 la caja quedaba al final de la fila. Con 15 se pasaba de largo y
		 * quedaba delante del logo y del nombre del sitio, que es lo primero que
		 * uno busca para volver al inicio. 35 la deja justo después del nombre
		 * del sitio y antes de todo lo demás.
		 */
		add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 35 );

		/*
		 * Prioridad 100 y en un gancho aparte: WordPress agrega su "+ Nuevo" en
		 * la 70, o sea DESPUÉS de la 35 de arriba. Quitarlo desde ahí no haría
		 * nada — todavía no existe — y el fallo sería mudo.
		 */
		add_action( 'admin_bar_menu', array( $this, 'quitar_nuevo' ), 100 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_footer', array( $this, 'modal' ) );
		add_action( 'wp_footer', array( $this, 'modal' ) );
	}

	/**
	 * ¿Mostramos el acceso rápido?
	 *
	 * @return bool
	 */
	private function available() {
		return current_user_can( MIPOS_CAP ) && ( is_admin_bar_showing() || MIPOS_Modal::is_modal() );
	}

	/**
	 * Nodos de la barra superior.
	 *
	 * @param WP_Admin_Bar $bar Barra.
	 */
	public function admin_bar( $bar ) {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			return;
		}

		/*
		 * El padre NO lleva enlace: `href => '#'` a propósito.
		 *
		 * Con el enlace al POS y la clase `mipos-modal-trigger` puestos, en el
		 * teléfono tocar "POS" abría Vender de una y las otras cinco opciones
		 * quedaban inalcanzables — ahí el menú lateral está plegado detrás de la
		 * hamburguesa, o sea que no había segundo camino.
		 *
		 * Con `'#'` manda `mobileHover()` de `admin-bar.js`, que al detectar
		 * pantalla táctil hace `preventDefault()` y despliega el submenú. En el
		 * computador el submenú sigue saliendo al pasar el cursor.
		 *
		 * `'#'` y no `false`: con `false` WordPress dibuja un `<div>` en vez de
		 * un `<a>` y el nodo deja de alcanzarse con el teclado. Y `modal.js` ya
		 * ignora los `href` que valen `'#'`, así que la ventana emergente no se
		 * mete — es el mismo truco que usa el botón "+ Producto" de aquí abajo.
		 */
		$bar->add_node(
			array(
				'id'    => 'mipos-pos',
				'title' => '<span class="ab-icon dashicons dashicons-cart"></span><span class="ab-label">' . __( 'POS', 'mipos' ) . '</span>',
				'href'  => '#',
				'meta'  => array(
					'title' => __( 'Ver las pantallas del POS', 'mipos' ),
				),
			)
		);

		$bar->add_node(
			array(
				'id'    => 'mipos-quick-product',
				'title' => '<span class="ab-icon dashicons dashicons-plus-alt2"></span><span class="ab-label">' . __( 'Producto', 'mipos' ) . '</span>',
				'href'  => '#',
				'meta'  => array(
					'class' => 'mipos-quick-trigger',
					'title' => __( 'Crear un producto sin salir de esta pantalla', 'mipos' ),
				),
			)
		);

		/*
		 * El mismo botón "+", pero para el teléfono: ahí lleva a Compras
		 * Productos y **navega de verdad**, sin ventana emergente. Anotar una
		 * compra con el teléfono en la mano es una faena larga, de varios
		 * minutos, y una ventana encima de otra pantalla estorba más de lo que
		 * ayuda; además esa pantalla guarda un borrador, así que se puede salir
		 * y volver sin perder nada.
		 *
		 * Son **dos nodos y no uno que cambie de comportamiento**: así quien
		 * decide es una media query de CSS y no un olfateo del navegador, que
		 * con los portátiles táctiles nunca acierta. En el escritorio este nodo
		 * está escondido y se ve el de arriba; bajo 782 px, al revés.
		 *
		 * Sin `mipos-modal-trigger`: es lo único que hace falta para que
		 * `modal.js` lo deje pasar y el enlace se siga como cualquier otro.
		 */
		$bar->add_node(
			array(
				'id'    => 'mipos-compras-movil',
				// Caja y no otro "+": en el teléfono WordPress esconde las
				// etiquetas y este botón queda pegado a su "+ Nuevo". Dos cruces
				// idénticas una al lado de la otra, sin texto, no se distinguen.
				'title' => '<span class="ab-icon dashicons dashicons-archive"></span><span class="ab-label">' . __( 'Compras', 'mipos' ) . '</span>',
				'href'  => admin_url( 'admin.php?page=mipos-compras' ),
				'meta'  => array(
					'title' => __( 'Anotar una compra a proveedor', 'mipos' ),
				),
			)
		);

		// Solo lo del día a día. Histórico, Importar y Ajustes se usan de vez en
		// cuando, así que viven en el menú lateral del panel y no llenan la
		// barra superior. Gastos sí está: se anota sobre la marcha, en medio
		// del día, y buscarlo en el menú lateral costaba.
		$children = apply_filters(
			'mipos_admin_bar_items',
			array(
				'mipos-pos-sell'      => array( __( 'Vender', 'mipos' ), 'mipos' ),
				'mipos-pos-customers' => array( __( 'Clientes y fiados', 'mipos' ), 'mipos-clientes' ),
				'mipos-pos-reports'   => array( __( 'Reportes', 'mipos' ), 'mipos-reportes' ),
				'mipos-pos-products'  => array( __( 'Productos vendidos', 'mipos' ), 'mipos-productos' ),
				'mipos-pos-expenses'  => array( __( 'Gastos', 'mipos' ), 'mipos-gastos' ),
			)
		);

		foreach ( $children as $id => $child ) {
			$bar->add_node(
				array(
					'parent' => 'mipos-pos',
					'id'     => $id,
					'title'  => $child[0],
					'href'   => admin_url( 'admin.php?page=' . $child[1] ),
					// `mipos-modal-desk`: la ventana emergente solo en el
					// computador. En el teléfono el iframe queda dentro de 375 px
					// —con su propia barra de desplazamiento adentro— cuando al
					// lado hay una pantalla completa a un toque. Los botones
					// cortos ("+ Gasto", retirar e ingresar efectivo, merma) NO
					// la llevan: ahí la ventana sigue siendo lo más rápido.
					'meta'   => array( 'class' => 'mipos-modal-trigger mipos-modal-desk' ),
				)
			);
		}

	}

	/**
	 * Saca el "+ Nuevo" de WordPress de la barra superior.
	 *
	 * En esta tienda no se escriben entradas ni páginas, y para crear un producto
	 * ya están el botón **+ Producto** de esta misma barra y el de la pantalla
	 * Vender. Dejarlo era un botón de más que no lleva a ninguna parte útil, y en
	 * el teléfono además ocupaba uno de los pocos huecos que hay.
	 *
	 * Se puede devolver sin tocar código:
	 * `add_filter( 'mipos_ocultar_nuevo', '__return_false' );`
	 *
	 * @param WP_Admin_Bar $bar Barra.
	 */
	public function quitar_nuevo( $bar ) {
		if ( ! apply_filters( 'mipos_ocultar_nuevo', true ) ) {
			return;
		}

		$bar->remove_node( 'new-content' );
	}

	/**
	 * CSS y JS de la ventana rápida (se carga en todo el admin y en el frente).
	 */
	public function assets() {
		if ( ! $this->available() ) {
			return;
		}

		wp_enqueue_style( 'mipos-quick', MIPOS_URL . 'assets/css/quick-add.css', array(), MIPOS_VERSION );
		wp_enqueue_script( 'mipos-quick', MIPOS_URL . 'assets/js/quick-add.js', array(), MIPOS_VERSION, true );

		if ( ! MIPOS_Modal::is_modal() ) {
			wp_enqueue_style( 'mipos-modal', MIPOS_URL . 'assets/css/modal.css', array(), MIPOS_VERSION );
			wp_enqueue_script( 'mipos-modal', MIPOS_URL . 'assets/js/modal.js', array(), MIPOS_VERSION, true );
			wp_localize_script(
				'mipos-modal',
				'MIPOS_MODAL',
				array(
					'reloadOnClose' => (bool) ( isset( $_GET['page'] ) && 0 === strpos( sanitize_key( wp_unslash( $_GET['page'] ) ), 'mipos' ) ), // phpcs:ignore WordPress.Security.NonceVerification
					'i18n'          => array(
						'close' => __( 'Cerrar', 'mipos' ),
						'full'  => __( 'Abrir en pantalla completa', 'mipos' ),
					),
				)
			);
		}

		wp_localize_script(
			'mipos-quick',
			'MIPOS_QUICK',
			array(
				'root'  => esc_url_raw( rest_url( MIPOS_REST::NS ) ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
				'i18n'  => array(
					'saving'   => __( 'Guardando…', 'mipos' ),
					'created'  => __( 'Producto creado', 'mipos' ),
					'another'  => __( 'Añadir otro', 'mipos' ),
					'view'     => __( 'Ver ficha', 'mipos' ),
					'needName' => __( 'Ponle un nombre al producto.', 'mipos' ),
					'error'    => __( 'No se pudo guardar. Revisa los datos e intenta de nuevo.', 'mipos' ),
					'uploading' => __( 'Subiendo imagen…', 'mipos' ),
					'noImage'  => __( 'El producto se creó, pero la imagen no se pudo subir.', 'mipos' ),
				),
			)
		);
	}

	/**
	 * Ventana modal en el pie de página.
	 */
	public function modal() {
		if ( $this->printed || ! $this->available() ) {
			return;
		}

		$this->printed = true;
		?>
		<div id="miposq" class="miposq" hidden>
			<div class="miposq__backdrop" data-miposq-close></div>

			<div class="miposq__box" role="dialog" aria-modal="true" aria-labelledby="miposq-title">
				<header class="miposq__head">
					<h2 id="miposq-title"><?php esc_html_e( 'Producto nuevo', 'mipos' ); ?></h2>
					<button type="button" class="miposq__x" data-miposq-close aria-label="<?php esc_attr_e( 'Cerrar', 'mipos' ); ?>">&times;</button>
				</header>

				<div class="miposq__body">
					<div id="miposq-alert" class="miposq__alert" hidden></div>

					<div class="miposq__grid">
						<label class="miposq__field miposq__field--full">
							<span><?php esc_html_e( 'Nombre', 'mipos' ); ?> *</span>
							<input type="text" id="miposq-name" autocomplete="off">
						</label>

						<label class="miposq__field">
							<span><?php esc_html_e( 'Código de barras', 'mipos' ); ?></span>
							<input type="text" id="miposq-barcode" autocomplete="off" placeholder="<?php esc_attr_e( 'Escanea aquí', 'mipos' ); ?>">
						</label>

						<label class="miposq__field">
							<span><?php esc_html_e( 'SKU', 'mipos' ); ?></span>
							<input type="text" id="miposq-sku" autocomplete="off">
						</label>

						<label class="miposq__field">
							<span><?php esc_html_e( 'Precio de venta', 'mipos' ); ?> *</span>
							<input type="number" id="miposq-price" min="0" step="any">
						</label>

						<label class="miposq__field">
							<span><?php esc_html_e( 'Costo', 'mipos' ); ?></span>
							<input type="number" id="miposq-cost" min="0" step="any">
						</label>

						<div class="miposq__field miposq__margin" id="miposq-margin" hidden></div>

						<label class="miposq__field">
							<span><?php esc_html_e( 'Stock inicial', 'mipos' ); ?></span>
							<input type="number" id="miposq-stock" step="any" placeholder="<?php esc_attr_e( 'Vacío = sin control', 'mipos' ); ?>">
						</label>

						<label class="miposq__field">
							<span><?php esc_html_e( 'Categoría', 'mipos' ); ?></span>
							<?php
							wp_dropdown_categories(
								array(
									'taxonomy'         => 'product_cat',
									'name'             => 'miposq_category',
									'id'               => 'miposq-category',
									'show_option_none' => __( 'Sin categoría', 'mipos' ),
									'option_none_value' => '0',
									'hide_empty'       => false,
									'hierarchical'     => true,
									'orderby'          => 'name',
								)
							);
							?>
						</label>

						<label class="miposq__field">
							<span><?php esc_html_e( 'Estado', 'mipos' ); ?></span>
							<select id="miposq-status">
								<option value="publish"><?php esc_html_e( 'Publicado', 'mipos' ); ?></option>
								<option value="draft"><?php esc_html_e( 'Borrador', 'mipos' ); ?></option>
							</select>
						</label>

						<div class="miposq__field miposq__field--full">
							<span><?php esc_html_e( 'Imagen', 'mipos' ); ?></span>
							<div class="miposq__image">
								<img id="miposq-preview" alt="" hidden>
								<input type="file" id="miposq-file" accept="image/*">
							</div>
						</div>

						<label class="miposq__field miposq__field--full">
							<span><?php esc_html_e( 'Descripción corta', 'mipos' ); ?></span>
							<textarea id="miposq-description" rows="2"></textarea>
						</label>
					</div>
				</div>

				<footer class="miposq__foot">
					<button type="button" class="button" data-miposq-close><?php esc_html_e( 'Cancelar', 'mipos' ); ?></button>
					<button type="button" class="button button-primary" id="miposq-save"><?php esc_html_e( 'Crear producto', 'mipos' ); ?></button>
				</footer>
			</div>
		</div>
		<?php
	}

	/**
	 * Crea el producto.
	 *
	 * @param array $data Datos saneados de la petición.
	 * @return WC_Product|WP_Error
	 */
	public static function create_product( $data ) {
		$name = isset( $data['name'] ) ? sanitize_text_field( $data['name'] ) : '';

		if ( '' === $name ) {
			return new WP_Error( 'mipos_no_name', __( 'El producto necesita un nombre.', 'mipos' ) );
		}

		$price = isset( $data['price'] ) ? wc_format_decimal( $data['price'] ) : '';

		if ( '' === $price ) {
			return new WP_Error( 'mipos_no_price', __( 'Ponle un precio de venta para poder cobrarlo en el POS.', 'mipos' ) );
		}

		$barcode = isset( $data['barcode'] ) ? sanitize_text_field( $data['barcode'] ) : '';

		if ( $barcode ) {
			$existing = MIPOS_Barcode::find_product_id( $barcode );

			if ( $existing ) {
				return new WP_Error(
					'mipos_dup_barcode',
					sprintf(
						/* translators: product name */
						__( 'Ese código de barras ya lo tiene "%s".', 'mipos' ),
						get_the_title( $existing )
					)
				);
			}
		}

		$product = new WC_Product_Simple();
		$product->set_name( $name );
		$product->set_status( isset( $data['status'] ) && 'draft' === $data['status'] ? 'draft' : 'publish' );
		$product->set_catalog_visibility( 'visible' );

		// Lo que crea un visitante es privado y lleva su marca: no sale en la
		// tienda pública (micatalogo) ni en el POS de los demás, y el reinicio
		// lo encuentra.
		if ( MIPOS_Demo::dueno() ) {
			$product->set_status( 'private' );
			$product->update_meta_data( MIPOS_Demo::META_DUENO, MIPOS_Demo::dueno() );
		}
		$product->set_regular_price( $price );

		if ( ! empty( $data['description'] ) ) {
			$product->set_short_description( sanitize_textarea_field( $data['description'] ) );
		}

		if ( ! empty( $data['sku'] ) ) {
			try {
				$product->set_sku( sanitize_text_field( $data['sku'] ) );
			} catch ( Exception $e ) {
				return new WP_Error( 'mipos_dup_sku', __( 'Ese SKU ya está en uso por otro producto.', 'mipos' ) );
			}
		}

		if ( isset( $data['stock'] ) && '' !== $data['stock'] ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( wc_stock_amount( $data['stock'] ) );
		}

		if ( ! empty( $data['category'] ) ) {
			$product->set_category_ids( array( (int) $data['category'] ) );
		}

		$product->update_meta_data( MIPOS_Product_Fields::BARCODE_KEY, $barcode );
		$product->update_meta_data(
			MIPOS_Product_Fields::COST_KEY,
			isset( $data['cost'] ) && '' !== $data['cost'] ? wc_format_decimal( $data['cost'] ) : ''
		);

		$product_id = $product->save();

		if ( ! $product_id ) {
			return new WP_Error( 'mipos_save_failed', __( 'No se pudo crear el producto.', 'mipos' ) );
		}

		do_action( 'mipos_product_created', $product, $data );

		return $product;
	}
}
