<?php
/**
 * Reinicio y cupos de la demo pública.
 *
 *   docker exec francolab-cli-1 wp --path=/var/www/html eval-file /lab/pruebas-demo/probar_reinicio.php
 *
 * Crea dos visitantes con su tienda, una venta del administrador y una tabla
 * huérfana; reinicia, y comprueba que de los visitantes no queda NADA y que lo
 * del administrador y las plantillas siguen ahí. Deja la demo reiniciada.
 */

global $wpdb;

$fallas = 0;
$check  = function ( $bien, $texto ) use ( &$fallas ) {
	if ( ! $bien ) {
		++$fallas;
	}
	printf( "%s %s\n", $bien ? 'ok   ' : 'FALLA', $texto );
};

$visitante = function () {
	$id = wp_insert_user(
		array(
			'user_login' => 'demo_prueba_' . wp_generate_password( 6, false ),
			'user_pass'  => wp_generate_password( 20 ),
			'user_email' => 'x' . wp_generate_password( 6, false ) . '@demo.invalid',
			'role'       => MIPOS_Demo::ROL,
		)
	);
	wp_set_current_user( $id );
	MIPOS_Demo_Acceso::preparar( $id );
	wp_set_current_user( 0 );
	return $id;
};

$contar_tablas = function () use ( $wpdb ) {
	return count( $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'mipos_u' ) . '%' ) ) );
};

MIPOS_Demo_Reinicio::reiniciar();

// --- Datos de prueba ---------------------------------------------------------
$t0 = microtime( true );
$a  = $visitante();
$check( true, sprintf( 'preparar una cuenta: %.1f s', microtime( true ) - $t0 ) );
$b = $visitante();

$check( 16 === $contar_tablas(), 'dos visitantes = 16 tablas propias' );
$check( 56 === count( MIPOS_Demo_Reinicio::productos_con_dueno( $a ) ), 'A tiene 56 clones' );
$check( count( MIPOS_Demo_Reinicio::pedidos_con_dueno( $a ) ) >= 12, 'A tiene sus ventas de ejemplo' );

// El cliente 1 de A y el cliente 1 de B son personas distintas: cada uno en su tabla.
wp_set_current_user( $a );
MIPOS_Customers::save( array( 'name' => 'Solo de A' ) );
$de_a = wp_list_pluck( MIPOS_Customers::search( 'Solo de A' ), 'name' );
wp_set_current_user( $b );
$de_b = wp_list_pluck( MIPOS_Customers::search( 'Solo de A' ), 'name' );
$check( $de_a && ! $de_b, 'un cliente de A no aparece al buscar como B' );

// Ajustes por visitante.
wp_set_current_user( $a );
MIPOS_Demo::opcion_set( MIPOS_Settings::OPTION, array_merge( MIPOS_Settings::all(), array( 'receipt_business' => 'Tienda de A' ) ) );
wp_set_current_user( $b );
$check( 'Tienda de A' !== MIPOS_Settings::get( 'receipt_business' ), 'los ajustes de A no le cambian la boleta a B' );
wp_set_current_user( 0 );
$check( 'Tienda de A' !== MIPOS_Settings::get( 'receipt_business' ), 'ni al administrador' );

// Cupos.
add_filter(
	'mipos_demo_cupos',
	function ( $c ) {
		$c['venta'] = 2;
		return $c;
	}
);
wp_set_current_user( $a );
delete_user_meta( $a, MIPOS_Demo::META_CUPOS );
$r1 = MIPOS_Demo::cupo( 'venta' );
$r2 = MIPOS_Demo::cupo( 'venta' );
$r3 = MIPOS_Demo::cupo( 'venta' );
$check( true === $r1 && true === $r2 && is_wp_error( $r3 ), 'el cupo corta en la venta 3 de 2' );
wp_set_current_user( $b );
$check( true === MIPOS_Demo::cupo( 'venta' ), 'el cupo de A no gasta el de B' );
wp_set_current_user( 0 );
$check( true === MIPOS_Demo::cupo( 'venta' ), 'el administrador no tiene cupo' );

// El administrador vende una plantilla: esa venta no es de nadie y sobrevive.
$admins = get_users( array( 'role' => 'administrator', 'fields' => 'ID', 'number' => 1 ) );
wp_set_current_user( (int) $admins[0] );
$plantilla = (int) MIPOS_Demo_Reinicio::sembrar() ? (int) get_posts(
	array(
		'post_type'      => 'product',
		'meta_key'       => MIPOS_Demo_Acceso::META_PLANTILLA,
		'posts_per_page' => 1,
		'fields'         => 'ids',
	)
)[0] : 0;
$venta_admin = MIPOS_Order::create(
	array(
		'items'          => array(
			array(
				'product_id' => $plantilla,
				'qty'        => 3,
			),
		),
		'payment_method' => 'cash',
	)
);
$check( ! is_wp_error( $venta_admin ), 'el administrador vende una plantilla' );
$id_admin = is_wp_error( $venta_admin ) ? 0 : $venta_admin->get_id();
$check( 0 === MIPOS_Demo::dueno_de_pedido( $id_admin ), 'la venta del administrador no lleva dueño' );
wp_set_current_user( 0 );

// Una tabla huérfana, como la que deja un reinicio cortado.
$wpdb->query( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}mipos_u999999_customers ( id int )" ); // phpcs:ignore
$check( 17 === $contar_tablas(), 'tabla huérfana creada' );

// --- Reinicio ---------------------------------------------------------------
do {
	$r = MIPOS_Demo_Reinicio::reiniciar();
} while ( ! empty( $r['quedan'] ) );
wp_clear_scheduled_hook( MIPOS_Demo_Reinicio::EVENTO_TANDA );

$check( 0 === MIPOS_Demo_Acceso::activas(), 'no quedan cuentas de visitante' );
$check( 0 === $contar_tablas(), 'no quedan tablas de visitantes (ni la huérfana)' );
$check( 0 === count( MIPOS_Demo_Reinicio::pedidos_con_dueno() ), 'no quedan pedidos de visitantes' );
$quedan_clones = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", MIPOS_Demo::META_DUENO ) );
$check( 0 === $quedan_clones, 'no quedan productos de visitantes' );
$check( (bool) wc_get_order( $id_admin ), 'la venta del administrador sigue ahí' );

$plantillas = get_posts(
	array(
		'post_type'      => 'product',
		'meta_key'       => MIPOS_Demo_Acceso::META_PLANTILLA,
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);
$check( 56 === count( $plantillas ), 'siguen las 56 plantillas' );

$p = wc_get_product( $plantilla );
$fila = null;
foreach ( MIPOS_Demo_Datos::productos() as $f ) {
	if ( $f['sku'] === $p->get_sku() ) {
		$fila = $f;
	}
}
$check( $fila && (int) $p->get_stock_quantity() === (int) $fila['stock'], 'el stock de la plantilla vuelve al de la siembra' );
$check( (bool) wp_next_scheduled( MIPOS_Demo_Reinicio::EVENTO ), 'el próximo reinicio queda programado' );

// Limpieza: la venta del administrador.
if ( $id_admin ) {
	wc_get_order( $id_admin )->delete( true );
}
MIPOS_Demo_Reinicio::sembrar();

printf( "\n%s\n", $fallas ? $fallas . ' FALLAS' : 'TODO BIEN' );
