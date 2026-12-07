<?php
// Mide cuánto tarda cada parte de preparar una cuenta. Deja la demo reiniciada.
$id = wp_insert_user( array( 'user_login' => 'demo_medir', 'user_pass' => wp_generate_password(), 'user_email' => 'm@demo.invalid', 'role' => MIPOS_Demo::ROL ) );
wp_set_current_user( $id );
$t = microtime( true );
MIPOS_Demo::como( $id, function () use ( $id, &$t ) {
	MIPOS_Install::create_tables();
	printf( "tablas %.2f s\n", microtime( true ) - $t ); $t = microtime( true );
	$m = new ReflectionMethod( 'MIPOS_Demo_Acceso', 'clonar_productos' ); $m->setAccessible( true );
	wp_defer_term_counting( true ); $mapa = $m->invoke( null, $id ); wp_defer_term_counting( false );
	printf( "clonar %.2f s\n", microtime( true ) - $t ); $t = microtime( true );
	$m = new ReflectionMethod( 'MIPOS_Demo_Acceso', 'sembrar_movimientos' ); $m->setAccessible( true );
	$m->invoke( null, $mapa );
	printf( "movimientos %.2f s\n", microtime( true ) - $t );
} );
wp_set_current_user( 0 );
do { $r = MIPOS_Demo_Reinicio::reiniciar(); } while ( ! empty( $r['quedan'] ) );
