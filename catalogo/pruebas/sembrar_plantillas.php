<?php
/**
 * Arma en el contenedor las plantillas que usa la tienda real.
 *
 * La tienda no dibuja sus páginas con WooCommerce a secas: categorías y búsqueda
 * salen de Magical Products Display, la ficha de Royal Addons y el encabezado de
 * Header Footer Elementor. Probar sin esto dio verde en un interruptor que en la
 * tienda real habría dejado el listado vacío.
 *
 * Se puede correr las veces que haga falta: reusa lo que ya creó.
 *
 * También deja las direcciones como en la tienda (/categoria/x/, /producto/x/): sin
 * eso no se puede probar un enlace viejo como /categoria/x/page/2/. Las reglas nuevas
 * recién se pueden escribir en un proceso aparte, por eso van dos comandos:
 *
 * wp --allow-root eval-file /zip/catalogo/pruebas/sembrar_plantillas.php
 * wp --allow-root rewrite flush --hard
 */

/**
 * Crea o actualiza una plantilla de Elementor.
 *
 * @param string $slug    Dirección interna.
 * @param string $tipo    Tipo de entrada.
 * @param array  $widgets Widgets, en orden.
 * @param array  $meta    Metadatos propios del plugin dueño.
 * @return int
 */
function micat_plantilla( $slug, $tipo, $widgets, $meta ) {
	$hay = get_page_by_path( $slug, OBJECT, $tipo );

	$id = $hay ? $hay->ID : wp_insert_post(
		array(
			'post_type'   => $tipo,
			'post_status' => 'publish',
			'post_title'  => $slug,
			'post_name'   => $slug,
		)
	);

	$elementos = array();

	foreach ( $widgets as $i => $widget ) {
		$elementos[] = array(
			'id'         => substr( md5( $slug . $i ), 0, 7 ),
			'elType'     => 'widget',
			'widgetType' => $widget['tipo'],
			'settings'   => isset( $widget['ajustes'] ) ? $widget['ajustes'] : array(),
			'elements'   => array(),
		);
	}

	$datos = array(
		array(
			'id'       => substr( md5( $slug ), 0, 7 ),
			'elType'   => 'container',
			'settings' => array(),
			'elements' => $elementos,
		),
	);

	update_post_meta( $id, '_elementor_edit_mode', 'builder' );
	update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( $datos ) ) );

	foreach ( $meta as $clave => $valor ) {
		update_post_meta( $id, $clave, $valor );
	}

	return (int) $id;
}

// Categorías y búsqueda: Magical Products Display. Sin condiciones, vale para todo
// el archivo, igual que la plantilla 6459 de la tienda.
$mpd = micat_plantilla(
	'prueba-archivo-mpd',
	'mpd_template',
	array(
		array( 'tipo' => 'mpd-archive-title' ),
		array( 'tipo' => 'mpd-result-count' ),
		array( 'tipo' => 'mpd-products-archive' ),
		array( 'tipo' => 'mpd-pagination' ),
	),
	array(
		'_mpd_template_type'       => 'archive-product',
		'_elementor_template_type' => 'mpd-template',
		// Con encabezado y pie del sitio, como la 6459 de la tienda.
		'_wp_page_template'        => 'elementor_header_footer',
	)
);

$general                     = (array) get_option( 'mpd_general_settings', array() );
$general['enable_templates'] = 'yes';
update_option( 'mpd_general_settings', $general );
delete_transient( 'mpd_templates_archive-product' );

// Ficha: Royal Addons, con los widgets de la plantilla 3983 de la tienda.
$wpr = micat_plantilla(
	'user-product-prueba-ficha',
	'wpr_templates',
	array(
		array( 'tipo' => 'wpr-product-media' ),
		array( 'tipo' => 'wpr-product-title' ),
		array( 'tipo' => 'wpr-product-price' ),
		array( 'tipo' => 'wpr-product-stock' ),
		array( 'tipo' => 'wpr-product-add-to-cart' ),
		array( 'tipo' => 'wpr-product-tabs' ),
	),
	array(
		'_wpr_template_type'       => 'product_single',
		'_elementor_template_type' => 'wpr-theme-builder',
	)
);

update_option(
	'wpr_product_single_conditions',
	wp_json_encode( array( 'user-product-prueba-ficha' => array( 'product_single/product' ) ) )
);

// Encabezado y pie: Header Footer Elementor, con un texto que las pruebas buscan.
$lugares = array(
	'rule'     => array( 'basic-global' ),
	'specific' => array(),
);

$cabecera = micat_plantilla(
	'prueba-cabecera',
	'elementor-hf',
	array(
		array(
			'tipo'    => 'heading',
			'ajustes' => array( 'title' => 'CABECERA-DE-PRUEBA' ),
		),
	),
	array(
		'ehf_template_type'            => 'type_header',
		'ehf_target_include_locations' => $lugares,
	)
);

$pie = micat_plantilla(
	'prueba-pie',
	'elementor-hf',
	array(
		array(
			'tipo'    => 'heading',
			'ajustes' => array( 'title' => 'PIE-DE-PRUEBA' ),
		),
	),
	array(
		'ehf_template_type'            => 'type_footer',
		'ehf_target_include_locations' => $lugares,
	)
);

update_option( 'permalink_structure', '/%postname%/' );
update_option(
	'woocommerce_permalinks',
	array_merge(
		(array) get_option( 'woocommerce_permalinks', array() ),
		array(
			'product_base'  => '/producto',
			'category_base' => 'categoria',
			'tag_base'      => 'etiqueta',
		)
	)
);

if ( class_exists( '\Elementor\Plugin' ) ) {
	\Elementor\Plugin::$instance->files_manager->clear_cache();
}

WP_CLI::success( "plantillas listas: archivo $mpd, ficha $wpr, cabecera $cabecera, pie $pie" );
