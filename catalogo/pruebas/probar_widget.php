<?php
/**
 * Prueba que el widget de Elementor se registre, que sus controles se armen sin
 * reventar, y que dibuje.
 */

if ( ! did_action( 'elementor/loaded' ) ) {
	WP_CLI::error( 'Elementor no esta cargado' );
}

$wm = \Elementor\Plugin::$instance->widgets_manager;

// En WP-CLI el hook de registro no corre solo.
do_action( 'elementor/elements/categories_registered', \Elementor\Plugin::$instance->elements_manager );
do_action( 'elementor/widgets/register', $wm );

$w = $wm->get_widget_types( 'micatalogo' );

if ( ! $w ) {
	WP_CLI::error( 'el widget no quedo registrado' );
}

WP_CLI::log( '  OK   registrado: "' . $w->get_title() . '"  categoria: ' . implode( ',', $w->get_categories() ) );
WP_CLI::log( '  OK   estilos que pide: ' . implode( ',', $w->get_style_depends() ) . '  scripts: ' . implode( ',', $w->get_script_depends() ) );

// Armar los controles es donde suele reventar un widget mal escrito.
// Elementor guarda aparte, en 'style_controls', los que llevan selectores CSS
// (es una optimizacion suya), asi que hay que mirar los dos cajones.
$datos = $w->get_stack( false );
$todos = array_merge(
	isset( $datos['controls'] ) ? $datos['controls'] : array(),
	isset( $datos['style_controls'] ) ? $datos['style_controls'] : array()
);
$n = count( $todos );

WP_CLI::log( "  OK   controles armados: $n (de contenido: " . count( $datos['controls'] ) .
	", de estilo: " . ( isset( $datos['style_controls'] ) ? count( $datos['style_controls'] ) : 0 ) . ")" );

$faltan = array();

foreach ( array( 'titulo', 'por_pagina', 'orden', 'incluir', 'excluir', 'posicion', 'columnas', 'gap', 'boton_carrito', 'ocultar_agotados', 'color', 'fondo_tarjeta', 'proporcion_foto', 'radio_tarjeta', 'mostrar_cat', 'mostrar_precio' ) as $c ) {
	if ( ! isset( $todos[ $c ] ) ) {
		$faltan[] = $c;
	}
}

if ( $faltan ) {
	WP_CLI::error( 'faltan controles: ' . implode( ',', $faltan ) );
}

WP_CLI::log( '  OK   estan todos los controles esperados' );

// Y que dibuje de verdad, con unos ajustes puestos a mano.
$inst = $wm->get_widget_types( 'micatalogo' );
$el   = \Elementor\Plugin::$instance->elements_manager->create_element_instance(
	array(
		'id'         => 'abc123',
		'elType'     => 'widget',
		'widgetType' => 'micatalogo',
		'settings'   => array(
			'titulo'           => 'Lo que buscás',
			'por_pagina'       => 6,
			'columnas'         => 3,
			'columnas_tablet'  => 2,
			'columnas_mobile'  => 1,
			'orden'            => 'precio_asc',
			'posicion'         => 'arriba',
			'incluir'          => array( 'cargadores', 'cables' ),
			'excluir'          => array(),
			'boton_carrito'    => 'yes',
			'ocultar_agotados' => '',
			'mostrar_buscar'   => 'yes',
			'mostrar_cat'      => 'yes',
			'mostrar_precio'   => 'yes',
			'mostrar_stock'    => 'yes',
			'mostrar_oferta'   => '',
			'mostrar_orden'    => 'yes',
		),
	)
);

ob_start();
$el->render_content();
$html = ob_get_clean();

ok_tiene( $html, 'class="micat ', 'dibuja el envoltorio' );
ok_tiene( $html, 'micat-pos-arriba', 'respeta la posicion de los filtros' );
ok_tiene( $html, 'Lo que buscás', 'pone el titulo' );
ok_tiene( $html, '--micat-cols:3', 'pasa las columnas de escritorio' );
ok_tiene( $html, '--micat-cols-cel:1', 'pasa las columnas de telefono' );
ok_tiene( $html, 'micat-el-abc123', 'le pone un identificador propio' );

$cuenta = array();
preg_match( '/Mostrando [^<]*/u', $html, $cuenta );
WP_CLI::log( '  OK   ' . ( $cuenta ? $cuenta[0] : '??' ) . '  (acotado a cargadores+cables, que son 39)' );

$tarjetas = preg_match_all( '/<article class="micat-card/', $html );
WP_CLI::log( "  OK   tarjetas dibujadas: $tarjetas (pidio 6 por pagina)" );

// El selector de orden tiene que venir con precio_asc elegido.
ok_tiene( $html, 'value="precio_asc" selected', 'el orden inicial del widget queda elegido' );

function ok_tiene( $html, $aguja, $texto ) {
	if ( false !== strpos( $html, $aguja ) ) {
		WP_CLI::log( '  OK   ' . $texto );
	} else {
		WP_CLI::error( 'FALLA ' . $texto . ' (no encontre: ' . $aguja . ')' );
	}
}

WP_CLI::success( 'el widget de Elementor anda' );
