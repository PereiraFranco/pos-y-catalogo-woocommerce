<?php
/**
 * Campos de costo y código de barras en la ficha de producto.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Añade "Costo" y "Código de barras" a productos simples y variaciones.
 */
class MIPOS_Product_Fields {

	const COST_KEY    = '_mipos_cost';

	/**
	 * El costo de LISTA del proveedor, antes del descuento.
	 *
	 * Va aparte de `_mipos_cost` porque responden preguntas distintas:
	 * `_mipos_cost` es lo que se pagó de verdad — con el descuento aplicado —
	 * y es el que manda en los márgenes; este es a cómo lo tiene el proveedor.
	 *
	 * Sin separarlos, la compra siguiente arrancaba del costo ya rebajado y el
	 * descuento se aplicaba sobre el descuento anterior, bajando el costo un
	 * poco más en cada compra.
	 */
	const LIST_COST_KEY = '_mipos_list_cost';
	const BARCODE_KEY = '_mipos_barcode';

	/**
	 * Meses de garantía del producto. Vacío o 0 es "sin garantía".
	 *
	 * @var string
	 */
	const WARRANTY_KEY = '_mipos_warranty';

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'woocommerce_product_options_pricing', array( $this, 'simple_cost_field' ) );
		add_action( 'woocommerce_product_options_inventory_product_data', array( $this, 'simple_barcode_field' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_product' ) );

		add_action( 'woocommerce_variation_options_pricing', array( $this, 'variation_cost_field' ), 10, 3 );
		add_action( 'woocommerce_variation_options_inventory', array( $this, 'variation_barcode_field' ), 10, 3 );
		add_action( 'woocommerce_admin_process_variation_object', array( $this, 'save_variation' ), 10, 2 );

		add_filter( 'manage_edit-product_columns', array( $this, 'columns' ), 20 );
		add_action( 'manage_product_posts_custom_column', array( $this, 'column_content' ), 20, 2 );

		add_action( 'admin_notices', array( $this, 'duplicate_notice' ) );
		add_action( 'admin_head', array( $this, 'column_styles' ) );
	}

	/**
	 * Campo de costo en la pestaña "General".
	 */
	public function simple_cost_field() {
		woocommerce_wp_text_input(
			array(
				'id'          => self::COST_KEY,
				'label'       => sprintf( __( 'Costo (%s)', 'mipos' ), get_woocommerce_currency_symbol() ),
				'data_type'   => 'price',
				'desc_tip'    => true,
				'description' => __( 'Lo que te costó el producto. Se usa para calcular el margen y la utilidad de cada venta.', 'mipos' ),
			)
		);
	}

	/**
	 * Campo de código de barras en la pestaña "Inventario".
	 */
	public function simple_barcode_field() {
		woocommerce_wp_text_input(
			array(
				'id'          => self::BARCODE_KEY,
				'label'       => __( 'Código de barras', 'mipos' ),
				'desc_tip'    => true,
				'description' => __( 'EAN, UPC o el código que use tu etiqueta. Es lo que busca el POS al escanear.', 'mipos' ),
			)
		);
	}

	/**
	 * Campo de costo en cada variación.
	 *
	 * @param int     $loop      Índice.
	 * @param array   $data      Datos de la variación.
	 * @param WP_Post $variation Post de la variación.
	 */
	public function variation_cost_field( $loop, $data, $variation ) {
		woocommerce_wp_text_input(
			array(
				'id'            => 'variable_mipos_cost_' . $loop,
				'name'          => 'variable_mipos_cost[' . $loop . ']',
				'value'         => get_post_meta( $variation->ID, self::COST_KEY, true ),
				'label'         => sprintf( __( 'Costo (%s)', 'mipos' ), get_woocommerce_currency_symbol() ),
				'data_type'     => 'price',
				'wrapper_class' => 'form-row form-row-full',
				'desc_tip'      => true,
				'description'   => __( 'Si lo dejas vacío se usa el costo del producto padre.', 'mipos' ),
			)
		);
	}

	/**
	 * Campo de código de barras en cada variación.
	 *
	 * @param int     $loop      Índice.
	 * @param array   $data      Datos de la variación.
	 * @param WP_Post $variation Post de la variación.
	 */
	public function variation_barcode_field( $loop, $data, $variation ) {
		woocommerce_wp_text_input(
			array(
				'id'            => 'variable_mipos_barcode_' . $loop,
				'name'          => 'variable_mipos_barcode[' . $loop . ']',
				'value'         => get_post_meta( $variation->ID, self::BARCODE_KEY, true ),
				'label'         => __( 'Código de barras', 'mipos' ),
				'wrapper_class' => 'form-row form-row-full',
			)
		);
	}

	/**
	 * Guarda los campos del producto simple/variable.
	 *
	 * @param WC_Product $product Producto.
	 */
	public function save_product( $product ) {
		// WooCommerce ya validó el nonce del formulario de producto.
		$cost = isset( $_POST[ self::COST_KEY ] ) ? wc_clean( wp_unslash( $_POST[ self::COST_KEY ] ) ) : '';
		$product->update_meta_data( self::COST_KEY, '' === $cost ? '' : wc_format_decimal( $cost ) );

		$barcode = isset( $_POST[ self::BARCODE_KEY ] ) ? wc_clean( wp_unslash( $_POST[ self::BARCODE_KEY ] ) ) : '';
		$product->update_meta_data( self::BARCODE_KEY, $barcode );

		$this->flag_duplicate( $barcode, $product->get_id() );
	}

	/**
	 * Guarda los campos de una variación.
	 *
	 * @param WC_Product_Variation $variation Variación.
	 * @param int                  $i         Índice.
	 */
	public function save_variation( $variation, $i ) {
		if ( isset( $_POST['variable_mipos_cost'][ $i ] ) ) {
			$cost = wc_clean( wp_unslash( $_POST['variable_mipos_cost'][ $i ] ) );
			$variation->update_meta_data( self::COST_KEY, '' === $cost ? '' : wc_format_decimal( $cost ) );
		}

		if ( isset( $_POST['variable_mipos_barcode'][ $i ] ) ) {
			$barcode = wc_clean( wp_unslash( $_POST['variable_mipos_barcode'][ $i ] ) );
			$variation->update_meta_data( self::BARCODE_KEY, $barcode );
			$this->flag_duplicate( $barcode, $variation->get_id() );
		}
	}

	/**
	 * Deja un aviso si el código de barras ya está en otro producto.
	 *
	 * @param string $barcode    Código.
	 * @param int    $product_id Producto actual.
	 */
	private function flag_duplicate( $barcode, $product_id ) {
		if ( '' === $barcode ) {
			return;
		}

		$other = MIPOS_Barcode::find_product_id( $barcode, $product_id );

		if ( $other ) {
			set_transient(
				'mipos_dup_barcode_' . get_current_user_id(),
				array(
					'barcode' => $barcode,
					'other'   => $other,
				),
				60
			);
		}
	}

	/**
	 * Muestra el aviso de código duplicado.
	 */
	public function duplicate_notice() {
		$data = get_transient( 'mipos_dup_barcode_' . get_current_user_id() );

		if ( ! $data ) {
			return;
		}

		delete_transient( 'mipos_dup_barcode_' . get_current_user_id() );

		printf(
			'<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
			sprintf(
				/* translators: 1: barcode, 2: link to the other product */
				esc_html__( 'El código de barras %1$s ya está usado por %2$s. Al escanearlo, el POS cargará el primero que encuentre.', 'mipos' ),
				'<code>' . esc_html( $data['barcode'] ) . '</code>',
				'<a href="' . esc_url( get_edit_post_link( $data['other'] ) ) . '">' . esc_html( get_the_title( $data['other'] ) ) . '</a>'
			)
		);
	}

	/**
	 * Columnas de costo y margen en la lista de productos.
	 *
	 * @param array $columns Columnas.
	 * @return array
	 */
	public function columns( $columns ) {
		$new = array();

		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'price' === $key ) {
				$new['mipos_cost']   = __( 'Costo', 'mipos' );
				$new['mipos_margin'] = __( 'Margen', 'mipos' );
			}
		}

		if ( ! isset( $new['mipos_cost'] ) ) {
			$new['mipos_cost']   = __( 'Costo', 'mipos' );
			$new['mipos_margin'] = __( 'Margen', 'mipos' );
		}

		return $new;
	}

	/**
	 * Contenido de las columnas.
	 *
	 * @param string $column  Columna.
	 * @param int    $post_id Producto.
	 */
	public function column_content( $column, $post_id ) {
		if ( 'mipos_cost' !== $column && 'mipos_margin' !== $column ) {
			return;
		}

		$product = wc_get_product( $post_id );

		if ( ! $product ) {
			return;
		}

		$cost = mipos_get_product_cost( $product );

		if ( 'mipos_cost' === $column ) {
			echo $cost > 0 ? wp_kses_post( wc_price( $cost ) ) : '<span class="mipos-muted">&mdash;</span>';
			return;
		}

		$margin = mipos_calc_margin( $product->get_price(), $cost );

		if ( null === $margin ) {
			echo '<span class="mipos-muted">&mdash;</span>';
			return;
		}

		$low   = (float) MIPOS_Settings::get( 'low_margin', 15 );
		$class = $margin < $low ? 'mipos-margin-low' : 'mipos-margin-ok';
		printf( '<span class="%1$s">%2$s%%</span>', esc_attr( $class ), esc_html( number_format_i18n( $margin, 1 ) ) );
	}

	/**
	 * Estilos mínimos para las columnas.
	 */
	public function column_styles() {
		$screen = get_current_screen();

		if ( ! $screen || 'edit-product' !== $screen->id ) {
			return;
		}

		echo '<style>.mipos-muted{color:#8c8f94}.mipos-margin-low{color:#b32d2e;font-weight:600}.mipos-margin-ok{color:#1c6e33;font-weight:600}</style>';
	}
}
