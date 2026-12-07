<?php
// Resumen de lo que tiene cada visitante. Solo lee.
global $wpdb;
foreach ( get_users( array( 'role' => MIPOS_Demo::ROL ) ) as $u ) {
	$tablas = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'mipos_u' . $u->ID . '_' ) . '%' ) );
	$prods  = count( MIPOS_Demo_Reinicio::productos_con_dueno( $u->ID ) );
	$peds   = count( MIPOS_Demo_Reinicio::pedidos_con_dueno( $u->ID ) );
	wp_set_current_user( $u->ID );
	$cli = count( MIPOS_Customers::search( '', array( 'limit' => 100 ) ) );
	$hoy = wp_date( 'Y-m-d' );
	$r   = MIPOS_Reports::get_data( wp_date( 'Y-m-d', strtotime( '-15 days' ) ), $hoy );
	printf( "%s: %d tablas, %d productos, %d pedidos, %d clientes, ventas 15d=%s, deuda=%s\n", $u->user_login, count( $tablas ), $prods, $peds, $cli, isset( $r['sales'] ) ? $r['sales'] : json_encode( array_keys( $r ) ), MIPOS_Ledger::total_debt() );
}
wp_set_current_user( 0 );
printf( "plantillas: %d, pedidos sin dueño: %d\n", count( get_posts( array( 'post_type' => 'product', 'meta_key' => MIPOS_Demo_Acceso::META_PLANTILLA, 'posts_per_page' => -1, 'fields' => 'ids' ) ) ), count( wc_get_orders( array( 'limit' => -1, 'return' => 'ids' ) ) ) - count( MIPOS_Demo_Reinicio::pedidos_con_dueno() ) );
