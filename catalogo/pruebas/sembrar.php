<?php
/**
 * Siembra el catálogo de prueba con los nombres, precios y categorías reales.
 */

// El catálogo real exportado del CSV: los 501 nombres, precios, stock y
// categorías de la tienda. Con veinte productos de juguete cualquier filtro
// parece correcto.
$json = file_get_contents( '/zip/catalogo/pruebas/productos.json' );
$prods = json_decode( $json, true );

if ( ! is_array( $prods ) ) {
	WP_CLI::error( 'no pude leer el json' );
}

// Borra lo sembrado antes, para poder repetir sin duplicar.
$viejos = get_posts( array(
	'post_type'   => 'product',
	'numberposts' => -1,
	'fields'      => 'ids',
	'post_status' => 'any',
) );

foreach ( $viejos as $id ) {
	wp_delete_post( $id, true );
}

WP_CLI::log( 'borrados: ' . count( $viejos ) );

$cache_cats = array();

function micat_seed_term( $nombre, &$cache ) {
	if ( isset( $cache[ $nombre ] ) ) {
		return $cache[ $nombre ];
	}

	$term = get_term_by( 'name', $nombre, 'product_cat' );

	if ( ! $term ) {
		$r = wp_insert_term( $nombre, 'product_cat' );

		if ( is_wp_error( $r ) ) {
			return 0;
		}

		$cache[ $nombre ] = (int) $r['term_id'];
	} else {
		$cache[ $nombre ] = (int) $term->term_id;
	}

	return $cache[ $nombre ];
}

$n = 0;

foreach ( $prods as $p ) {
	$producto = new WC_Product_Simple();
	$producto->set_name( $p['nombre'] );
	$producto->set_status( 'publish' );
	$producto->set_regular_price( $p['normal'] );

	if ( ! empty( $p['rebaja'] ) ) {
		$producto->set_sale_price( $p['rebaja'] );
	}

	$producto->set_manage_stock( true );
	$producto->set_stock_quantity( (int) $p['stock'] );
	$producto->set_stock_status( (int) $p['stock'] > 0 ? 'instock' : 'outofstock' );

	$terms = array();

	foreach ( $p['cats'] as $nombre_cat ) {
		$t = micat_seed_term( $nombre_cat, $cache_cats );

		if ( $t ) {
			$terms[] = $t;
		}
	}

	if ( $terms ) {
		$producto->set_category_ids( $terms );
	}

	$producto->save();
	$n ++;

	if ( 0 === $n % 100 ) {
		WP_CLI::log( "  $n..." );
	}
}

wc_delete_product_transients();
WP_CLI::success( "sembrados: $n" );
