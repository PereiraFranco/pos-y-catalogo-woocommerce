<?php
/**
 * Verifica las pantallas del panel: las cuatro del menú, las casillas de todas
 * las categorías, y que «sumar» agregue sin pisar lo que el producto ya tiene.
 *
 * wp --allow-root eval-file /tmp/probar_menu.php
 */

$GLOBALS['micat_fallas'] = 0;

function ok( $cond, $que ) {
	if ( $cond ) {
		echo "OK   $que\n";
	} else {
		$GLOBALS['micat_fallas'] ++;
		echo "FALLA $que\n";
	}
}

function pintar( $metodo ) {
	$admin = new MICAT_Admin();
	ob_start();
	$admin->$metodo();
	return ob_get_clean();
}

function redirige_a( $post ) {
	$destino  = '';
	$_POST    = $post;
	$_REQUEST = $post;

	$captura = function ( $url ) use ( &$destino ) {
		$destino = $url;
		throw new Exception( 'redirigio' );
	};

	add_filter( 'wp_redirect', $captura, 10, 1 );

	try {
		( new MICAT_Admin() )->handle();
	} catch ( Exception $e ) {
		// Esperado: así se evita el exit.
	}

	remove_filter( 'wp_redirect', $captura, 10 );

	$_POST    = array();
	$_REQUEST = array();

	return $destino;
}

wp_set_current_user( 1 );
wp_get_current_user()->add_cap( 'manage_woocommerce' );
set_current_screen( 'dashboard' );

// --- El menú ---------------------------------------------------------------
global $submenu, $menu;
$menu    = array();
$submenu = array();

( new MICAT_Admin() )->menu();

$slugs = array();
foreach ( (array) ( isset( $submenu['micatalogo'] ) ? $submenu['micatalogo'] : array() ) as $fila ) {
	$slugs[] = $fila[2];
}

$esperado = array( 'micatalogo', 'micatalogo-categorias', 'micatalogo-clasificar', 'micatalogo-extras' );
ok( $slugs === $esperado, 'el menú tiene las cuatro, en orden: ' . implode( ' | ', $slugs ) );

$rotulos = array();
foreach ( $submenu['micatalogo'] as $fila ) {
	$rotulos[ $fila[2] ] = wp_strip_all_tags( $fila[0] );
}

ok( false !== strpos( $rotulos['micatalogo-categorias'], 'Categorías que faltan' ), "rótulo: «{$rotulos['micatalogo-categorias']}»" );
ok( false !== strpos( $rotulos['micatalogo-clasificar'], 'Sin categoría' ), "rótulo: «{$rotulos['micatalogo-clasificar']}»" );
ok( false !== strpos( $rotulos['micatalogo-extras'], 'Sumar categorías' ), "rótulo: «{$rotulos['micatalogo-extras']}»" );

// --- Las categorías que faltan, en su propia pantalla ----------------------
$_GET = array( 'page' => 'micatalogo-categorias' );
$html = pintar( 'page_categories' );

ok( false !== strpos( $html, 'Categorías que parecen faltar' ), 'faltantes: tiene su propio título' );
ok( false !== strpos( $html, 'name="crear[]"' ), 'faltantes: trae las casillas para crear' );
ok( false !== strpos( $html, 'name="nombre_nueva[' ), 'faltantes: el nombre se puede editar' );
ok( false !== strpos( $html, 'name="_wpnonce"' ), 'faltantes: lleva su nonce' );
ok( false !== strpos( $html, 'name="minimo"' ), 'faltantes: se puede cambiar el mínimo' );

$cuantas = preg_match_all( '/name="crear\[\]"/', $html );
preg_match_all( '/micat-faltantes-n">\s*<strong>([\d\.\,]+)/u', $html, $m );
$ns = array_map(
	function ( $s ) {
		return (int) str_replace( array( '.', ',' ), '', $s );
	},
	$m[1]
);
$ordenado = $ns;
rsort( $ordenado );
ok( $cuantas > 3, "faltantes: propone varias ($cuantas)" );
ok( $ns === $ordenado, 'faltantes: ordenadas por cantidad: ' . implode( ' > ', array_slice( $ns, 0, 6 ) ) );

$_GET  = array(
	'page'   => 'micatalogo-categorias',
	'minimo' => 20,
);
$html2 = pintar( 'page_categories' );
preg_match_all( '/micat-faltantes-n">\s*<strong>([\d\.\,]+)/u', $html2, $m2 );
$chicas = array_filter(
	$m2[1],
	function ( $s ) {
		return (int) str_replace( array( '.', ',' ), '', $s ) < 20;
	}
);
ok( ! $chicas, 'faltantes: el mínimo filtra de verdad' );

$_GET  = array(
	'page'   => 'micatalogo-categorias',
	'minimo' => 999,
);
$html3 = pintar( 'page_categories' );
// El selector solo ofrece 3/5/10/20: con cualquier otro valor no quedaba
// marcada ninguna opción y el próximo «Aplicar» cambiaba el filtro solo.
$marcadas = preg_match_all( '/<option value="\\d+"\\s+selected/', $html3 );
ok( 1 === $marcadas, "faltantes: un mínimo fuera de la lista cae en uno de los que ofrece el selector ($marcadas opciones marcadas)" );
ok( false !== strpos( $html3, 'name="crear[]"' ), 'faltantes: y la pantalla sigue proponiendo' );

// El tope de veinte candidatas no puede quedar mudo: con muchas, bajar el
// mínimo dejaba la tabla idéntica y el selector parecía roto.
$_GET  = array(
	'page'   => 'micatalogo-categorias',
	'minimo' => 3,
);
$html4 = pintar( 'page_categories' );
$hay   = MICAT_Classifier::missing_categories( 3 );
$cabe  = preg_match_all( '/name="crear\\[\\]"/', $html4 );

ok( $hay['total'] > $cabe, "faltantes: hay {$hay['total']} candidatas y en la tabla caben $cabe" );
ok( false !== strpos( $html4, 'de ' . number_format_i18n( $hay['total'] ) . ' candidatas' ), 'faltantes: y la pantalla dice cuántas quedaron afuera' );

// --- Sin categoría: todas las categorías como casillas ---------------------
$todas = micat_catalog_categories( array( 'vacias' => true ) );
ok( count( $todas ) > count( micat_catalog_categories() ), 'el panel ve también las categorías vacías (' . count( $todas ) . ' contra ' . count( micat_catalog_categories() ) . ')' );

$_GET = array( 'page' => 'micatalogo-clasificar' );
$cla  = pintar( 'page_classify' );

ok( false === strpos( $cla, 'name="crear[]"' ), 'sin categoría: ya no trae el bloque de las que faltan' );
ok( false !== strpos( $cla, 'page=micatalogo-categorias' ), 'sin categoría: pero enlaza a esa pantalla' );
ok( false === strpos( $cla, 'name="cat2[' ), 'sin categoría: se fue el segundo desplegable' );
ok( false === strpos( $cla, 'name="marcar[]"' ), 'sin categoría: se fue la casilla por fila' );
ok( false !== strpos( $cla, 'name="cats[' ), 'sin categoría: guarda por categoría marcada' );
ok( false !== strpos( $cla, 'micat-marcar-sug' ), 'sin categoría: tiene el botón para marcar las sugeridas' );
ok( false !== strpos( $cla, 'Medir qué tan bien adivina' ), 'sin categoría: sigue estando la medición' );

// Anclado a la tabla de productos y no al primer <tbody> de la página: si
// alguien apretó «Medir» antes, el primero es el de la tabla de tramos y la
// prueba falla por un motivo que no tiene nada que ver con lo que mira.
preg_match( '/micat-tabla.*?<tbody>(.*?)<\/tbody>/s', $cla, $tb );
$cuerpo = isset( $tb[1] ) ? $tb[1] : '';
ok( '' !== $cuerpo, 'sin categoría: se encontró la tabla de productos' );
preg_match_all( '/<tr>(.*?)<\/tr>/s', $cuerpo, $trs );
ok( count( $trs[1] ) > 1, 'sin categoría: hay filas (' . count( $trs[1] ) . ')' );

$fila  = $trs[1][0];
$cajas = preg_match_all( '/name="cats\[(\d+)\]\[\]" value="(\d+)"/', $fila, $cc );
ok( $cajas === count( $todas ), "sin categoría: la fila ofrece las {$cajas} categorías, todas" );
ok( count( array_unique( $cc[2] ) ) === $cajas, 'sin categoría: sin repetidas' );
ok( 0 === preg_match( '/checked/', $fila ), 'sin categoría: ninguna viene marcada' );

// Ninguna sugerida floja: pintar una del 1% como sugerida es ruido, y encima el
// botón que marca toda la página se la llevaría.
preg_match_all( '/data-sug="1">[^<]*<span class="micat-pct">(\d+)%/', $cuerpo, $pcts );
$flojas = array_filter(
	$pcts[1],
	function ( $n ) {
		return (int) $n < 20;
	}
);
ok( ! $flojas, 'sin categoría: ninguna sugerida por debajo del 20% (' . count( $pcts[1] ) . ' sugeridas en la página)' );

$sug = preg_match_all( '/data-sug="1"/', $fila );
ok( $sug >= 1, "sin categoría: marca cuál propondría ($sug en la primera fila)" );
ok( false !== strpos( $fila, 'micat-pct' ), 'sin categoría: con su porcentaje al lado' );

// Las sugeridas van primero, que es el punto de ordenarlas.
$pos_sug   = strpos( $fila, 'data-sug="1"' );
$pos_plano = strpos( $fila, 'micat-corte' );
ok( false === $pos_plano || $pos_sug < $pos_plano, 'sin categoría: las sugeridas van antes del resto' );

// --- El piso del 20% para la ganadora --------------------------------------
// Con el min por omisión (30) esto no podía fallar nunca. Con «Seguridad
// mínima: todas» la última página trae las candidatas más flojas, y ahí el
// botón que marca las sugeridas de toda la página se llevaba cincuenta
// productos al 7% de un click y medio.
$todas_conf = MICAT_Classifier::pending(
	array(
		'min_confianza' => 0,
		'por_pagina'    => 50,
	)
);

function cuerpo_tabla( $html ) {
	preg_match( '/micat-tabla.*?<tbody>(.*?)<\/tbody>/s', $html, $m );

	return isset( $m[1] ) ? $m[1] : '';
}

$_GET = array(
	'page'   => 'micatalogo-clasificar',
	'min'    => 0,
	'pagina' => $todas_conf['paginas'],
);
$ultima = cuerpo_tabla( pintar( 'page_classify' ) );

preg_match_all( '/data-sug="1">[^<]*<span class="micat-pct">(\d+)%/', $ultima, $pu );
$flojas_u = array_filter(
	$pu[1],
	function ( $n ) {
		return (int) $n < 20;
	}
);

ok( substr_count( $ultima, 'name="cats[' ) > 0, "todas: la última de las {$todas_conf['paginas']} páginas trae filas" );
ok( ! $flojas_u, 'todas: en la última página ninguna sugerida por debajo del 20% (' . count( $pu[1] ) . ' sugeridas, ' . count( $flojas_u ) . ' flojas)' );

// Y que el mecanismo siga vivo: si no hubiera ninguna sugerida en ninguna
// parte, la comprobación de arriba pasaría sola sin probar nada.
$_GET = array(
	'page'   => 'micatalogo-clasificar',
	'min'    => 0,
	'pagina' => 1,
);
$primera_pag = cuerpo_tabla( pintar( 'page_classify' ) );
$sug_prim    = substr_count( $primera_pag, 'data-sug="1"' );

ok( $sug_prim > 0, "todas: en la primera página sí hay sugeridas ($sug_prim)" );

// --- Guardar varias de una -------------------------------------------------
$pend = MICAT_Classifier::pending( array( 'por_pagina' => 1 ) );
ok( ! empty( $pend['filas'] ), 'hay un producto sin categoría para probar el guardado' );

if ( ! empty( $pend['filas'] ) ) {
	$id   = $pend['filas'][0]['id'];
	$tres = array_slice( wp_list_pluck( $todas, 'term_id' ), 0, 3 );

	$destino = redirige_a(
		array(
			'micat_accion' => 'clasificar',
			'cats'         => array( $id => $tres ),
			'min'          => 50,
			'buscar'       => 'cable',
			'_wpnonce'     => wp_create_nonce( 'micat_clasificar' ),
		)
	);

	ok( false !== strpos( $destino, 'page=micatalogo-clasificar' ), 'guarda y vuelve a la misma pantalla' );
	ok( false !== strpos( $destino, 'aplicados=1' ), 'avisa que guardó uno' );
	ok( false !== strpos( $destino, 'min=50' ), 'se acuerda del filtro de seguridad' );
	ok( false !== strpos( $destino, 'buscar=cable' ), 'y del texto buscado' );

	$quedaron = wp_get_object_terms( $id, 'product_cat', array( 'fields' => 'ids' ) );
	sort( $quedaron );
	$tres_ord = $tres;
	sort( $tres_ord );
	ok( $quedaron === $tres_ord, 'el producto quedó en las tres categorías marcadas, no en una' );

	// Y el "Sin categorizar" no quedó colgado.
	$sin = (int) get_option( 'default_product_cat' );
	ok( ! in_array( $sin, $quedaron, true ), 'y se fue el «Sin categorizar»' );

	wp_set_object_terms( $id, array(), 'product_cat', false );
	delete_transient( 'micat_modelo' );
}

// --- El formulario viejo no pisa lo que se hizo a mano ---------------------
// La fila de esta pantalla enlaza al editor del producto en otra pestaña, así
// que invita a esto: el dueño le pone categorías a mano allá, vuelve al listado
// viejo, marca una y guarda. El camino que reemplaza borraría las otras, y no
// hay deshacer. La misma trampa con dos pestañas del plugin: crear una
// categoría que falta asigna productos, y el listado viejo de «Sin categoría»
// se los pisa.
$_GET  = array(
	'page' => 'micatalogo-clasificar',
	'min'  => 0,
);
$viejo = pintar( 'page_classify' );

preg_match( '/name="cats\[(\d+)\]/', $viejo, $mid );
$id_v = isset( $mid[1] ) ? (int) $mid[1] : 0;

ok( $id_v && in_array( $id_v, MICAT_Classifier::uncategorized_ids(), true ), "viejo: la fila dibujada es de un producto sin categoría ($id_v)" );

if ( $id_v ) {
	$dos = array_map( 'intval', array_slice( wp_list_pluck( $todas, 'term_id' ), 0, 2 ) );

	// Por fuera del listado, como en la otra pestaña.
	wp_set_object_terms( $id_v, $dos, 'product_cat', false );
	delete_transient( 'micat_modelo' );

	// Y recién ahora se postea la fila vieja, con una sola marcada.
	$destino = redirige_a(
		array(
			'micat_accion' => 'clasificar',
			'cats'         => array( $id_v => array( $dos[0] ) ),
			'min'          => 0,
			'buscar'       => '',
			'_wpnonce'     => wp_create_nonce( 'micat_clasificar' ),
		)
	);

	$quedo = array_map( 'intval', wp_get_object_terms( $id_v, 'product_cat', array( 'fields' => 'ids' ) ) );
	sort( $quedo );
	$dos_ord = $dos;
	sort( $dos_ord );

	ok( $quedo === $dos_ord, 'viejo: sobrevivieron las dos puestas a mano (' . implode( ',', $quedo ) . ' contra ' . implode( ',', $dos_ord ) . ')' );
	ok( false !== strpos( $destino, 'aplicados=0' ), 'viejo: no cuenta como guardado' );
	ok( false !== strpos( $destino, 'salteados=1' ), 'viejo: y lo informa como salteado' );

	wp_set_object_terms( $id_v, array(), 'product_cat', false );
	delete_transient( 'micat_modelo' );
}

// --- Sumar categorías a los que ya tienen ----------------------------------
$_GET = array( 'page' => 'micatalogo-extras' );
$ext  = pintar( 'page_extras' );

ok( false !== strpos( $ext, 'Sumar categorías a los que ya tienen' ), 'sumar: tiene su propio título' );
ok( false !== strpos( $ext, 'value="sumar"' ), 'sumar: su propia acción' );
ok( false !== strpos( $ext, 'name="_wpnonce"' ), 'sumar: lleva su nonce' );
ok( false !== strpos( $ext, 'Ya tiene' ), 'sumar: muestra lo que el producto ya tiene' );

$datos = MICAT_Classifier::extras();  // El corte por omisión, el mismo que pinta la pantalla.
ok( $datos['total'] > 5, "sumar: encontró {$datos['total']} productos a los que les cabría otra" );

if ( $datos['total'] ) {
	$f = $datos['filas'][0];

	ok( ! empty( $f['tiene'] ), 'sumar: cada fila dice qué categorías ya tiene' );
	ok( ! empty( $f['ranking'] ), 'sumar: y cuáles le sumaría' );

	$propuestas = wp_list_pluck( $f['ranking'], 'term' );
	$cruce      = array_intersect( $propuestas, $f['tiene'] );
	ok( ! $cruce, 'sumar: nunca propone una que el producto ya tiene' );
	ok( $f['confianza'] * 100 >= 10, 'sumar: respeta la seguridad mínima' );

	// Las que ya tiene no aparecen como casilla para marcar: están al lado.
	preg_match( '/micat-tabla.*?<tbody>(.*?)<\/tbody>/s', $ext, $tb2 );
	preg_match_all( '/<tr>(.*?)<\/tr>/s', isset( $tb2[1] ) ? $tb2[1] : '', $trs2 );
	$fila2 = $trs2[1][0];
	preg_match_all( '/name="cats\[' . $f['id'] . '\]\[\]" value="(\d+)"/', $fila2, $cc2 );

	if ( $cc2[1] ) {
		$ofrecidas = array_map( 'intval', $cc2[1] );
		ok( ! array_intersect( $ofrecidas, $f['tiene'] ), 'sumar: las que ya tiene no son opción para marcar' );
		ok( count( $ofrecidas ) === count( $todas ) - count( $f['tiene'] ), 'sumar: ofrece todas las demás (' . count( $ofrecidas ) . ')' );
	} else {
		ok( false, 'sumar: la primera fila de la tabla no es la del primer producto' );
	}

	// Y el guardado agrega, no reemplaza.
	$antes  = wp_get_object_terms( $f['id'], 'product_cat', array( 'fields' => 'ids' ) );
	$sumale = (int) $f['ranking'][0]['term'];

	$destino = redirige_a(
		array(
			'micat_accion' => 'sumar',
			'cats'         => array( $f['id'] => array( $sumale ) ),
			'min'          => 30,
			'buscar'       => '',
			'_wpnonce'     => wp_create_nonce( 'micat_sumar' ),
		)
	);

	ok( false !== strpos( $destino, 'page=micatalogo-extras' ), 'sumar: vuelve a su propia pantalla' );
	ok( false !== strpos( $destino, 'aplicados=1' ), 'sumar: avisa que guardó uno' );

	$despues = wp_get_object_terms( $f['id'], 'product_cat', array( 'fields' => 'ids' ) );
	ok( ! array_diff( $antes, $despues ), 'sumar: no se perdió ninguna de las que tenía' );
	ok( in_array( $sumale, $despues, true ), 'sumar: y quedó la nueva' );
	ok( count( $despues ) === count( $antes ) + 1, 'sumar: una más, ni dos ni ninguna' );

	// Dejarlo como estaba.
	wp_set_object_terms( $f['id'], array_map( 'intval', $antes ), 'product_cat', false );
	delete_transient( 'micat_modelo' );
	$vuelta = wp_get_object_terms( $f['id'], 'product_cat', array( 'fields' => 'ids' ) );
	sort( $vuelta );
	$antes_ord = array_map( 'intval', $antes );
	sort( $antes_ord );
	ok( $vuelta === $antes_ord, 'limpiado: el producto quedó como estaba' );
}

// --- La medición sigue funcionando después de todo esto --------------------
$med = MICAT_Classifier::holdout();
ok( isset( $med['acierto'] ) && $med['total'] > 0, "la medición sigue entera: {$med['acierto']}% sobre {$med['total']}" );

$_GET  = array();
$_POST = array();

echo $GLOBALS['micat_fallas'] ? "\n*** FALLAS: {$GLOBALS['micat_fallas']}\n" : "\ntodo bien\n";
