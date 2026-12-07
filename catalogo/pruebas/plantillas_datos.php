<?php
/**
 * Productos de prueba para probar_plantillas.py.
 *
 * wp --allow-root eval-file /zip/catalogo/pruebas/plantillas_datos.php crear
 * wp --allow-root eval-file /zip/catalogo/pruebas/plantillas_datos.php borrar
 *
 * Los casos que el catálogo sembrado no trae: variable, en oferta, agotado, sin foto,
 * y fotos de proporciones dispares a propósito.
 */

$accion = isset( $args[0] ) ? $args[0] : 'crear';

/**
 * Los productos y fotos de prueba que hay.
 *
 * @return array
 */
function micat_zz() {
	return get_posts(
		array(
			'post_type'   => array( 'product', 'product_variation', 'attachment' ),
			'post_status' => 'any',
			'numberposts' => -1,
			'fields'      => 'ids',
			'meta_key'    => '_micat_prueba', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'  => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		)
	);
}

/**
 * Una foto de prueba.
 *
 * @param int    $ancho Ancho.
 * @param int    $alto  Alto.
 * @param string $color Color, en hexadecimal.
 * @return int
 */
function micat_foto( $ancho, $alto, $color ) {
	$img = imagecreatetruecolor( $ancho, $alto );
	$rgb = sscanf( $color, '%02x%02x%02x' );
	imagefill( $img, 0, 0, imagecolorallocate( $img, $rgb[0], $rgb[1], $rgb[2] ) );

	$dir  = wp_upload_dir();
	$ruta = trailingslashit( $dir['path'] ) . "zz-prueba-$ancho-$alto-$color.png";
	imagepng( $img, $ruta );
	imagedestroy( $img );

	$id = wp_insert_attachment(
		array(
			'post_title'     => "zz prueba $ancho x $alto",
			'post_mime_type' => 'image/png',
			'post_status'    => 'inherit',
		),
		$ruta
	);

	require_once ABSPATH . 'wp-admin/includes/image.php';
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $ruta ) );
	update_post_meta( $id, '_micat_prueba', '1' );

	return (int) $id;
}

/**
 * Un producto simple de prueba.
 *
 * @param string $nombre Nombre.
 * @param array  $cats   Slugs de categoría.
 * @param array  $datos  Lo que tiene de particular.
 * @return WC_Product_Simple
 */
function micat_simple( $nombre, $cats, $datos = array() ) {
	$p = new WC_Product_Simple();
	$p->set_name( $nombre );
	$p->set_status( 'publish' );
	$p->set_regular_price( isset( $datos['precio'] ) ? $datos['precio'] : 9990 );
	$p->set_description( 'Descripción larga de prueba.' );
	$p->set_short_description( 'Descripción corta de prueba.' );

	if ( isset( $datos['oferta'] ) ) {
		$p->set_sale_price( $datos['oferta'] );
	}

	if ( isset( $datos['stock'] ) ) {
		$p->set_manage_stock( true );
		$p->set_stock_quantity( $datos['stock'] );
	}

	if ( isset( $datos['agotado'] ) ) {
		$p->set_stock_status( 'outofstock' );
	}

	if ( isset( $datos['foto'] ) ) {
		$p->set_image_id( $datos['foto'] );
	}

	if ( isset( $datos['galeria'] ) ) {
		$p->set_gallery_image_ids( $datos['galeria'] );
	}

	$id = $p->save();

	wp_set_object_terms( $id, $cats, 'product_cat' );

	if ( isset( $datos['etiqueta'] ) ) {
		wp_set_object_terms( $id, array( $datos['etiqueta'] ), 'product_tag' );
	}

	update_post_meta( $id, '_micat_prueba', '1' );

	return wc_get_product( $id );
}

if ( 'borrar' === $accion ) {
	foreach ( micat_zz() as $id ) {
		if ( 'attachment' === get_post_type( $id ) ) {
			wp_delete_attachment( $id, true );
		} else {
			wp_delete_post( $id, true );
		}
	}

	$destacados = get_term_by( 'slug', 'zz-destacados', 'product_tag' );

	if ( $destacados ) {
		wp_delete_term( $destacados->term_id, 'product_tag' );
	}

	wc_delete_product_transients();
	echo wp_json_encode( array( 'quedan' => count( micat_zz() ) ) );
	return;
}

$cuadrada = micat_foto( 800, 800, '2f7d4f' );
$alta     = micat_foto( 400, 1000, 'b45309' );
$ancha    = micat_foto( 1200, 400, '1d4ed8' );

$oferta  = micat_simple(
	'ZZ Oferta con galería',
	array( 'camaras' ),
	array(
		'precio'  => 10000,
		'oferta'  => 8000,
		'stock'   => 4,
		'foto'    => $alta,
		'galeria' => array( $ancha, $cuadrada ),
	)
);
$agotado = micat_simple( 'ZZ Agotado', array( 'camaras' ), array( 'agotado' => 1, 'foto' => $ancha ) );
$sinfoto = micat_simple( 'ZZ Sin foto', array( 'camaras' ), array( 'stock' => 3 ) );

// Dos productos sin nada en común salvo una etiqueta interna.
$etiqueta_a = micat_simple( 'ZZ Etiqueta A', array( 'pilas' ), array( 'etiqueta' => 'zz-destacados' ) );
$etiqueta_b = micat_simple( 'ZZ Etiqueta B', array( 'vehiculos' ), array( 'etiqueta' => 'zz-destacados' ) );

// Un producto variable de verdad, con dos colores.
$atributo = new WC_Product_Attribute();
$atributo->set_name( 'Color' );
$atributo->set_options( array( 'Rojo', 'Azul' ) );
$atributo->set_visible( true );
$atributo->set_variation( true );

$variable = new WC_Product_Variable();
$variable->set_name( 'ZZ Variable' );
$variable->set_status( 'publish' );
$variable->set_attributes( array( $atributo ) );
$variable->set_image_id( $cuadrada );
$variable_id = $variable->save();

foreach ( array( 'Rojo' => 5000, 'Azul' => 6000 ) as $color => $precio ) {
	$variacion = new WC_Product_Variation();
	$variacion->set_parent_id( $variable_id );
	$variacion->set_attributes( array( 'color' => $color ) );
	$variacion->set_regular_price( $precio );
	$variacion->set_status( 'publish' );
	$vid = $variacion->save();
	update_post_meta( $vid, '_micat_prueba', '1' );
}

wp_set_object_terms( $variable_id, array( 'camaras' ), 'product_cat' );
update_post_meta( $variable_id, '_micat_prueba', '1' );
WC_Product_Variable::sync( $variable_id );

echo wp_json_encode(
	array(
		'oferta'     => $oferta->get_id(),
		'agotado'    => $agotado->get_id(),
		'sinfoto'    => $sinfoto->get_id(),
		'etiqueta_a' => $etiqueta_a->get_id(),
		'etiqueta_b' => $etiqueta_b->get_id(),
		'variable'   => $variable_id,
	)
);
