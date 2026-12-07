<?php
/**
 * Seguridad de la entrada anónima y del panel (1.4.0).
 *
 *   docker exec francolab-cli-1 wp --path=/var/www/html eval-file /lab/catalogo/pruebas/probar_seguridad.php
 *
 * (En el entorno de la tienda, `scratchpad-cli-1` y la ruta `/zip/catalogo/pruebas/`.)
 *
 * Solo lee y escribe transients propios, que borra al final.
 */

global $wpdb;

$fallas = 0;
$check  = function ( $bien, $texto ) use ( &$fallas ) {
	if ( ! $bien ) {
		++$fallas;
	}
	printf( "%s %s\n", $bien ? 'OK   ' : 'FALLA', $texto );
};

$sin_error = function ( $fn ) {
	try {
		$fn();
		return '';
	} catch ( \Throwable $e ) {
		return get_class( $e ) . ': ' . $e->getMessage();
	}
};

// --- 1. Tipos que no son texto: nada de TypeError -------------------------
$e = $sin_error(
	function () {
		MICAT_Query::parse(
			array(
				'orden'  => array( 'x' ),
				'cat'    => array( array( 'x' ), 'ok' ),
				'min'    => array( '1' ),
				'max'    => array( 'a' => 1 ),
				'precio' => array( 'x' ),
				'stock'  => array( 'si' ),
				'pagina' => array( 2 ),
				'q'      => array( 'x' ),
			)
		);
	}
);
$check( '' === $e, 'parse() con arreglos en cada parámetro no lanza ' . $e );

$clean = new ReflectionMethod( 'MICAT_Ajax', 'clean_args' );
$clean->setAccessible( true );
$e = $sin_error(
	function () use ( $clean ) {
		$clean->invoke(
			null,
			wp_json_encode(
				array(
					'orden'    => array( 1 ),
					'color'    => array( 1 ),
					'incluir'  => array( array( 1 ) ),
					'excluir'  => 'suelto',
					'titulo'   => array( 1 ),
					'id'       => array( 1 ),
					'posicion' => array( 1 ),
					'busqueda' => array( 1 ),
				)
			)
		);
	}
);
$check( '' === $e, 'clean_args() con arreglos en el JSON no lanza ' . $e );

$e = $sin_error(
	function () {
		$_POST['url'] = array( 'x' );
		add_filter( 'wp_doing_ajax', '__return_true' );
		micat_current_url();
		remove_filter( 'wp_doing_ajax', '__return_true' );
		unset( $_POST['url'] );
	}
);
$check( '' === $e, 'micat_current_url() con url[] en el POST no lanza ' . $e );

// --- 2. Recortar antes de sanear --------------------------------------------
$grande = str_repeat( 'a,', 2600000 ); // ~5 MB.
$t0     = microtime( true );
$estado = MICAT_Query::parse( array( 'cat' => $grande ) );
$dt     = microtime( true ) - $t0;
$check( $dt < 0.5, sprintf( 'cat de 5 MB se resuelve en %.3f s', $dt ) );
$check( count( $estado['cat'] ) <= MICAT_Query::MAX_CATS, 'y no pasa de MAX_CATS' );

$t0 = microtime( true );
$q  = MICAT_Query::clean_search( str_repeat( 'palabra ', 650000 ) );
$dt = microtime( true ) - $t0;
$check( $dt < 0.5 && mb_strlen( $q ) <= MICAT_Query::MAX_Q, sprintf( 'búsqueda de 5 MB: %.3f s y %d caracteres', $dt, mb_strlen( $q ) ) );

$slugs = MICAT_Query::slugs( array_fill( 0, 100000, 'cables' ) );
$check( array( 'cables' ) === $slugs, 'un arreglo de 100.000 slugs iguales queda en uno' );

// --- 3. orden=nombre sin una consulta por producto ---------------------------
wp_cache_flush();
$antes = $wpdb->num_queries;
MICAT_Query::run( MICAT_Query::parse( array( 'orden' => 'nombre' ) ), MICAT_Render::args( array( 'por_pagina' => 12 ) ) );
$consultas = $wpdb->num_queries - $antes;
$total     = (int) wp_count_posts( 'product' )->publish;
$check( $consultas < 40, sprintf( 'orden=nombre: %d consultas con %d productos', $consultas, $total ) );

// --- 4. Tope de por_pagina en el shortcode -----------------------------------
$atts = MICAT_Shortcode::shortcode_atts( array( 'por_pagina' => '100000', 'columnas' => '50' ) );
$check( 96 === $atts['por_pagina'] && 6 === $atts['columnas'], 'shortcode: por_pagina=100000 queda en 96 y columnas=50 en 6' );

// --- 5. Sitio en subcarpeta ---------------------------------------------------
$casa = function () {
	return 'http://ejemplo.test/demo';
};
add_filter( 'home_url', $casa );
$_SERVER['REQUEST_URI'] = '/demo/catalogo/?q=cable';
$url                    = micat_current_url();
remove_filter( 'home_url', $casa );
$check( false === strpos( $url, '/demo/demo/' ) && 0 === strpos( $url, 'http://ejemplo.test/demo/catalogo/' ), 'subcarpeta: ' . $url );

$_SERVER['HTTP_HOST'] = 'malo.example';
$url                  = micat_current_url();
$check( false === strpos( $url, 'malo.example' ), 'el host sale de home_url(), no de la cabecera Host' );

// --- 6. Límite del AJAX público ----------------------------------------------
$_SERVER['REMOTE_ADDR'] = '203.0.113.' . wp_rand( 1, 250 );
$cortes                 = 0;
for ( $i = 0; $i < 61; $i++ ) {
	if ( is_wp_error( MICAT_Ajax::limite() ) ) {
		++$cortes;
	}
}
$check( 1 === $cortes, 'el AJAX corta la petición 61 del minuto' );

// --- 7. Permisos filtrables y solo lectura -----------------------------------
$check( 'manage_woocommerce' === MICAT_Admin::CAP, 'la capacidad de fábrica sigue siendo manage_woocommerce' );
$cap = function () {
	return 'otra_capacidad';
};
add_filter( 'micat_capacidad', $cap );
$check( 'otra_capacidad' === MICAT_Admin::cap(), 'micat_capacidad la cambia' );
remove_filter( 'micat_capacidad', $cap );

$solo = has_filter( 'micat_solo_lectura' ) ? null : false;
if ( false === $solo ) {
	$check( false === MICAT_Admin::solo_lectura( 1 ), 'solo lectura apagada de fábrica' );
}
add_filter( 'micat_solo_lectura', '__return_true' );
$check( true === MICAT_Admin::solo_lectura( 1 ), 'micat_solo_lectura la enciende' );
remove_filter( 'micat_solo_lectura', '__return_true' );

// --- 8. Estados del panel filtrables -----------------------------------------
$q = new ReflectionMethod( 'MICAT_Classifier', 'uncategorized_query' );
$q->setAccessible( true );
$sql = $q->invoke( null, 'p.ID' );
$check( false !== strpos( $sql, "'publish'" ), 'la consulta de sin categoría arma sus estados' );
$malo = function () {
	return "'publish') OR 1=1 -- ";
};
add_filter( 'micat_estados_panel', $malo, 99 );
$sql = $q->invoke( null, 'p.ID' );
remove_filter( 'micat_estados_panel', $malo, 99 );
$check( false === strpos( $sql, 'OR 1=1' ), 'un valor raro en micat_estados_panel no llega al SQL' );

// --- Limpieza --------------------------------------------------------------------
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%micat\\_rl\\_%' OR option_name LIKE '\\_transient\\_timeout\\_micat\\_rl\\_%'" ); // phpcs:ignore

printf( "\n%s\n", $fallas ? $fallas . ' FALLAS' : 'TODO BIEN' );
