<?php
/**
 * Pruebas del catálogo: contadores de facetas contra una cuenta hecha por otro
 * camino, y el acierto del categorizador.
 */

// En una variable de verdad global: wp eval-file corre dentro de una función,
// así que un $fallas suelto acá no es el mismo que ve ok().
$GLOBALS['micat_fallas'] = 0;

function ok( $bien, $texto ) {
	if ( $bien ) {
		WP_CLI::log( '  OK   ' . $texto );
	} else {
		$GLOBALS['micat_fallas'] ++;
		WP_CLI::log( '  FALLA ' . $texto );
	}
}

/**
 * Cuenta por el camino lento: WP_Query con meta_query, sin la tabla de consulta
 * de WooCommerce. Si los dos caminos coinciden, el rápido está bien.
 */
function contar_lento( $state, $extra_cat = null, $omitir = array() ) {
	$tax = array(
		'relation' => 'AND',
		array(
			'taxonomy' => 'product_visibility',
			'field'    => 'name',
			'terms'    => array( 'exclude-from-catalog' ),
			'operator' => 'NOT IN',
		),
	);

	$cats = null !== $extra_cat ? array( $extra_cat ) : $state['cat'];

	if ( $cats && ! in_array( 'cat', $omitir, true ) ) {
		$tax[] = array(
			'taxonomy' => 'product_cat',
			'field'    => 'slug',
			'terms'    => $cats,
			'operator' => 'IN',
		);
	}

	$meta = array( 'relation' => 'AND' );

	if ( ! in_array( 'precio', $omitir, true ) ) {
		if ( '' !== $state['min'] ) {
			$meta[] = array(
				'key'     => '_price',
				'value'   => $state['min'],
				'compare' => '>=',
				'type'    => 'DECIMAL(10,2)',
			);
		}

		if ( '' !== $state['max'] ) {
			$meta[] = array(
				'key'     => '_price',
				'value'   => $state['max'],
				'compare' => '<=',
				'type'    => 'DECIMAL(10,2)',
			);
		}
	}

	if ( ! in_array( 'stock', $omitir, true ) && '' !== $state['stock'] ) {
		$meta[] = array(
			'key'     => '_stock_status',
			'value'   => 'outofstock',
			'compare' => 'si' === $state['stock'] ? '!=' : '=',
		);
	}

	$args = array(
		'post_type'      => 'product',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'tax_query'      => $tax,
	);

	if ( count( $meta ) > 1 ) {
		$args['meta_query'] = $meta;
	}

	if ( ! in_array( 'oferta', $omitir, true ) && ! empty( $state['oferta'] ) ) {
		$en_oferta = wc_get_product_ids_on_sale();

		if ( ! $en_oferta ) {
			return 0;
		}

		$args['post__in'] = $en_oferta;
	}

	$ids = get_posts( $args );

	// El buscador por nombre se aplica acá, en PHP, para no depender del filtro
	// posts_search del plugin.
	if ( '' !== $state['q'] ) {
		$palabras = micat_words( $state['q'] );
		$ids      = array_filter(
			$ids,
			function ( $id ) use ( $palabras ) {
				$t = micat_normalize( get_the_title( $id ) );

				foreach ( $palabras as $p ) {
					if ( false === strpos( $t, $p ) ) {
						return false;
					}
				}

				return true;
			}
		);
	}

	return count( $ids );
}

WP_CLI::log( '' );
WP_CLI::log( '== 1. Total del catálogo ==' );

$d     = MICAT_Query::defaults();
$r     = MICAT_Query::run( $d, array( 'por_pagina' => 12 ) );
$lento = contar_lento( $d );

ok( $r['total'] === $lento, "sin filtros: plugin {$r['total']}, cuenta aparte {$lento}" );
ok( 12 === count( $r['ids'] ), 'trae 12 en la primera página: ' . count( $r['ids'] ) );
ok( $r['paginas'] === (int) ceil( $lento / 12 ), "páginas: {$r['paginas']}" );

WP_CLI::log( '' );
WP_CLI::log( '== 2. Contadores de facetas con varias combinaciones ==' );

$casos = array(
	'sin filtros'                => array(),
	'solo cargadores'            => array( 'cat' => array( 'cargadores' ) ),
	'dos categorías'             => array( 'cat' => array( 'cargadores', 'cables' ) ),
	'busca "cable"'              => array( 'q' => 'cable' ),
	'precio 2000-5000'           => array(
		'min' => 2000,
		'max' => 5000,
	),
	'disponibles'                => array( 'stock' => 'si' ),
	'agotados'                   => array( 'stock' => 'no' ),
	'en oferta'                  => array( 'oferta' => 1 ),
	'cat + precio + disponibles' => array(
		'cat'   => array( 'electronica' ),
		'min'   => 5000,
		'stock' => 'si',
	),
	'busca + precio + oferta'    => array(
		'q'      => 'cargador',
		'max'    => 20000,
		'oferta' => 0,
	),
);

foreach ( $casos as $nombre => $parche ) {
	$state = array_merge( MICAT_Query::defaults(), $parche );
	$r     = MICAT_Query::run( $state, array( 'por_pagina' => 12 ) );

	$esperado = contar_lento( $state );
	ok( $r['total'] === $esperado, "[$nombre] total: plugin {$r['total']}, aparte {$esperado}" );

	// Cada faceta de categoría se cuenta ignorando el filtro de categoría, igual
	// que hace el plugin.
	$malas = array();

	foreach ( $r['facetas']['categorias'] as $f ) {
		$esp = contar_lento( $state, $f['slug'] );

		if ( (int) $f['n'] !== $esp ) {
			$malas[] = "{$f['slug']} dice {$f['n']} y son {$esp}";
		}
	}

	ok( ! $malas, "[$nombre] facetas de categoría (" . count( $r['facetas']['categorias'] ) . '): ' .
		( $malas ? implode( '; ', array_slice( $malas, 0, 3 ) ) : 'todas bien' ) );

	// Disponibilidad y ofertas, cada una ignorando la suya.
	$esp_si = contar_lento( array_merge( $state, array( 'stock' => 'si' ) ) );
	$esp_no = contar_lento( array_merge( $state, array( 'stock' => 'no' ) ) );

	ok(
		(int) $r['facetas']['stock']['si'] === $esp_si && (int) $r['facetas']['stock']['no'] === $esp_no,
		"[$nombre] faceta disponibilidad: plugin {$r['facetas']['stock']['si']}/{$r['facetas']['stock']['no']}, aparte {$esp_si}/{$esp_no}"
	);

	$esp_of = contar_lento( array_merge( $state, array( 'oferta' => 1 ) ) );
	ok( (int) $r['facetas']['oferta'] === $esp_of, "[$nombre] faceta ofertas: plugin {$r['facetas']['oferta']}, aparte {$esp_of}" );

	// Los tramos de precio tienen que sumar todo lo que hay ignorando el precio.
	$suma_tramos = 0;

	foreach ( $r['facetas']['tramos'] as $t ) {
		$suma_tramos += (int) $t['n'];
	}

	$sin_precio = contar_lento( $state, null, array( 'precio' ) );
	ok( $suma_tramos === $sin_precio, "[$nombre] tramos de precio suman {$suma_tramos}, sin filtro de precio hay {$sin_precio}" );
}

WP_CLI::log( '' );
WP_CLI::log( '== 3. Las facetas dejan cambiar de opinión ==' );

$state = array_merge( MICAT_Query::defaults(), array( 'cat' => array( 'cargadores' ) ) );
$r     = MICAT_Query::run( $state, array( 'por_pagina' => 12 ) );
$otras = 0;

foreach ( $r['facetas']['categorias'] as $f ) {
	if ( 'cargadores' !== $f['slug'] && $f['n'] > 0 ) {
		$otras ++;
	}
}

ok( $otras > 0, "con Cargadores puesto, otras {$otras} categorías siguen con contador" );

WP_CLI::log( '' );
WP_CLI::log( '== 4. Paginación y orden ==' );

$p1 = MICAT_Query::run( array_merge( MICAT_Query::defaults(), array( 'orden' => 'precio_asc' ) ), array( 'por_pagina' => 10 ) );
$p2 = MICAT_Query::run( array_merge( MICAT_Query::defaults(), array( 'orden' => 'precio_asc', 'pagina' => 2 ) ), array( 'por_pagina' => 10 ) );

ok( ! array_intersect( $p1['ids'], $p2['ids'] ), 'las páginas 1 y 2 no repiten productos' );

$precios = array();

foreach ( array_merge( $p1['ids'], $p2['ids'] ) as $id ) {
	$precios[] = (float) get_post_meta( $id, '_price', true );
}

$ordenado = $precios;
sort( $ordenado );
ok( $precios === $ordenado, 'precio_asc viene de menor a mayor' );

$alto = MICAT_Query::run( array_merge( MICAT_Query::defaults(), array( 'pagina' => 9999 ) ), array( 'por_pagina' => 12 ) );
ok( $alto['pagina'] === $alto['paginas'], "pedir la página 9999 cae en la última ({$alto['pagina']})" );

WP_CLI::log( '' );
WP_CLI::log( '== 5. Estado de filtros: ida y vuelta ==' );

$crudo  = array(
	'q'      => '  Cable usb ',
	'cat'    => 'cables,cargadores',
	'min'    => '5000',
	'max'    => '1000',
	'stock'  => 'si',
	'oferta' => '1',
	'orden'  => 'precio_desc',
	'pagina' => '3',
);
$state2 = MICAT_Query::parse( $crudo );

ok( 'Cable usb' === $state2['q'], "el texto queda limpio: '{$state2['q']}'" );
ok( array( 'cables', 'cargadores' ) === $state2['cat'], 'las categorías llegan como lista' );
ok( 1000.0 === $state2['min'] && 5000.0 === $state2['max'], "min/max al revés se dan vuelta: {$state2['min']}-{$state2['max']}" );

$tramo = MICAT_Query::parse( array( 'precio' => '2000-5000' ) );
ok( 2000.0 === $tramo['min'] && 5000.0 === $tramo['max'], 'un tramo sin JavaScript llena min y max' );

$basura = MICAT_Query::parse( array( 'orden' => 'drop table', 'pagina' => '-5', 'cat' => array( '<script>' ) ) );
ok( 'relevancia' === $basura['orden'], 'un orden inventado cae en el de siempre' );
ok( 1 === $basura['pagina'], 'una página negativa cae en 1' );

$url = MICAT_Query::url( $state2, 'http://localhost:8899/?post_type=product' );
$ida = MICAT_Query::parse( wp_parse_args( wp_parse_url( $url, PHP_URL_QUERY ) ) );

ok( $ida['cat'] === $state2['cat'] && $ida['min'] === $state2['min'] && $ida['q'] === $state2['q'],
	'el estado sobrevive el viaje a la dirección y de vuelta' );
ok( false === strpos( $url, 'orden=relevancia' ), 'lo que está por omisión no ensucia la dirección' );

WP_CLI::log( '' );
WP_CLI::log( '== 6. Esconder los agotados ==' );

$sin_agotados = MICAT_Query::run( MICAT_Query::defaults(), array( 'por_pagina' => 12, 'ocultar_agotados' => 1 ) );
$con_agotados = MICAT_Query::run( MICAT_Query::defaults(), array( 'por_pagina' => 12 ) );
$disponibles  = contar_lento( array_merge( MICAT_Query::defaults(), array( 'stock' => 'si' ) ) );

ok( $sin_agotados['total'] === $disponibles, "escondiendo agotados quedan {$sin_agotados['total']}, disponibles hay {$disponibles}" );
ok( $sin_agotados['total'] < $con_agotados['total'], "y son menos que los {$con_agotados['total']} de todo el catálogo" );
ok( 0 === (int) $sin_agotados['facetas']['stock']['no'], 'la faceta de agotados queda en cero' );

WP_CLI::log( '' );
WP_CLI::log( '== 7. Acotar por categoría del widget ==' );

$solo = MICAT_Query::run( MICAT_Query::defaults(), array( 'por_pagina' => 500, 'incluir' => array( 'cargadores' ) ) );
ok( $solo['total'] === contar_lento( MICAT_Query::defaults(), 'cargadores' ), "incluir=cargadores da {$solo['total']}" );

$fuera = MICAT_Query::run( MICAT_Query::defaults(), array( 'por_pagina' => 500, 'excluir' => array( 'cargadores' ) ) );
ok( $fuera['total'] === $con_agotados['total'] - $solo['total'], "excluir=cargadores da {$fuera['total']}" );

WP_CLI::log( '' );
WP_CLI::log( '== 8. Categorizador: cuánto acierta ==' );

$m = MICAT_Classifier::holdout();

WP_CLI::log( "  dejando uno afuera por vez sobre {$m['total']} productos ya clasificados" );
WP_CLI::log( "  acierta el {$m['acierto']}%  ({$m['aciertos']} de {$m['total']}), sin pistas en {$m['sin_opinion']}" );
WP_CLI::log( "  categorias en juego: {$m['categorias']}" );
WP_CLI::log( '  acierto por tramo de confianza:' );

foreach ( $m['tramos'] as $t ) {
	WP_CLI::log( sprintf( '    >= %3d%%   %3d casos   %s',
		$t['desde'], $t['n'], null === $t['acierto'] ? '-' : $t['acierto'] . '% bien' ) );
}

WP_CLI::log( "  ya estan en mas de una categoria: {$m['con_varias']}" );

if ( ! empty( $m['distintas'] ) ) {
	WP_CLI::log( '  propuso otra categoria, por ejemplo:' );

	foreach ( array_slice( $m['distintas'], 0, 8 ) as $f ) {
		WP_CLI::log( sprintf( '    %-44s propuso %-13s ya tenia %-22s (%d%%)',
			mb_substr( $f['titulo'], 0, 44 ), $f['propuesta'],
			mb_substr( implode( '+', $f['tenia'] ), 0, 22 ), round( $f['confianza'] * 100 ) ) );
	}
}

WP_CLI::log( '' );
WP_CLI::log( '== 9. Categorias que faltan ==' );

$faltan_todo = MICAT_Classifier::missing_categories();
$faltan      = $faltan_todo['lista'];

ok( $faltan_todo['total'] >= count( $faltan ), "el total antes del recorte ({$faltan_todo['total']}) no es menor que lo que se muestra (" . count( $faltan ) . ')' );

// El número de la tabla contra el criterio con el que create_category()
// busca de verdad: decía 15 y tocaba 17, y el dueño lee los dos.
$sin_cat = MICAT_Classifier::uncategorized();
$difieren = array();

foreach ( $faltan as $f ) {
	$buscada = $f['palabra'];
	$buscada = strlen( $buscada ) > 3 && 's' === substr( $buscada, -1 ) ? substr( $buscada, 0, -1 ) : $buscada;
	$tocaria = 0;

	foreach ( $sin_cat as $nombre_p ) {
		foreach ( micat_words( $nombre_p ) as $w ) {
			$w = strlen( $w ) > 3 && 's' === substr( $w, -1 ) ? substr( $w, 0, -1 ) : $w;

			if ( $w === $buscada ) {
				$tocaria ++;
				break;
			}
		}
	}

	if ( (int) $f['n'] !== $tocaria ) {
		$difieren[] = "{$f['palabra']}: dice {$f['n']}, tocaría $tocaria";
	}
}

ok( ! $difieren, 'cada candidata cuenta lo que la acción va a tocar' . ( $difieren ? ': ' . implode( ' | ', $difieren ) : '' ) );
ok( is_array( $faltan ), 'propone ' . count( $faltan ) . ' categorias nuevas' );

$existentes = array();
foreach ( micat_catalog_categories() as $t ) { $existentes[] = strtolower( $t->name ); }

$repetida = array();
foreach ( $faltan as $f ) {
	if ( in_array( strtolower( $f['nombre'] ), $existentes, true ) ) { $repetida[] = $f['nombre']; }
	WP_CLI::log( sprintf( '    %-14s %4d productos', $f['nombre'], $f['n'] ) );
}

ok( ! $repetida, 'ninguna repite una categoria que ya existe' );

$flojas = array();
foreach ( $faltan as $f ) { if ( $f['n'] < 5 ) { $flojas[] = $f['nombre']; } }
ok( ! $flojas, 'ninguna junta menos de 5 productos' );

$pendientes = MICAT_Classifier::pending_count();
WP_CLI::log( "  sin categoría: {$pendientes}" );

$prop = MICAT_Classifier::pending( array( 'por_pagina' => 10, 'min_confianza' => 0 ) );
WP_CLI::log( '  propuestas de ejemplo:' );

foreach ( $prop['filas'] as $fila ) {
	$t = $fila['term'] ? get_term( $fila['term'], 'product_cat' ) : null;

	WP_CLI::log( sprintf( '    %-46s -> %-14s %d%%',
		mb_substr( $fila['titulo'], 0, 46 ),
		$t instanceof WP_Term ? $t->name : '(nada)',
		round( $fila['confianza'] * 100 ) ) );
}

// --- Entrada anónima: acotada en cantidad, no solo saneada por valor -------
// Cada slug pasaba por sanitize_title, pero nada miraba cuántos venían. Con
// 2.000, chips() copia el estado entero una vez por slug y la respuesta se va a
// 29 MB; con 6.000 el proceso muere con la memoria agotada. MAX_IDS no protege
// de esto: acota las filas que salen, no la cardinalidad de lo que entra.
WP_CLI::log( '' );
WP_CLI::log( 'entrada anónima acotada en cantidad:' );

$muchos = array();

for ( $i = 0; $i < 2000; $i ++ ) {
	$muchos[] = 'inventada-' . $i;
}

$estado_dos = MICAT_Query::parse( array( 'cat' => implode( ',', $muchos ) ) );

ok( count( $estado_dos['cat'] ) <= 50, 'cat: quedaron ' . count( $estado_dos['cat'] ) . ' de 2.000 slugs (tope 50)' );

$args_dos = MICAT_Render::args( array() );
$r_dos    = MICAT_Query::run( $estado_dos, $args_dos );
$kb       = strlen( MICAT_Render::main( $estado_dos, $r_dos, $args_dos ) ) / 1024;

ok( $kb < 64, sprintf( 'main: %s KB de HTML con 2.000 slugs (tope 64)', number_format( $kb, 1 ) ) );

// El buscador: una cláusula LIKE por palabra, sin tope de cuántas.
$largo    = trim( str_repeat( 'cable ', 4000 ) );
$estado_q = MICAT_Query::parse( array( 'q' => $largo ) );

ok( strlen( $estado_q['q'] ) <= 100, 'q: ' . strlen( $estado_q['q'] ) . ' caracteres de 23.999 (tope 100)' );

$suelta = new WP_Query();
$suelta->set( 'micat_search', $largo );
$likes = substr_count( MICAT_Query::title_search( '', $suelta ), 'LIKE' );

ok( $likes <= 10, "buscador: $likes cláusulas LIKE (tope 10)" );

// Y los dos de AJAX, que arman una cláusula tax_query cada uno.
$privado = new ReflectionMethod( 'MICAT_Ajax', 'clean_args' );
$privado->setAccessible( true );
$limpio = $privado->invoke(
	null,
	array(
		'incluir' => $muchos,
		'excluir' => $muchos,
	)
);

ok( count( $limpio['incluir'] ) <= 50, 'incluir: ' . count( $limpio['incluir'] ) . ' de 2.000 (tope 50)' );
ok( count( $limpio['excluir'] ) <= 50, 'excluir: ' . count( $limpio['excluir'] ) . ' de 2.000 (tope 50)' );

// La dirección que vuelve al HTML se compara por host y no por prefijo: con
// strpos(), "http://sitio.atacante.cl/" empezaba con "http://sitio" y pasaba.
add_filter( 'wp_doing_ajax', '__return_true' );

$propia        = home_url( '/catalogo/' );
$_POST['url']  = $propia;
$acepta        = micat_current_url();
$ajena         = rtrim( home_url(), '/' ) . '.atacante.cl/catalogo/';
$_POST['url']  = $ajena;
$rechaza       = micat_current_url();

unset( $_POST['url'] );
remove_filter( 'wp_doing_ajax', '__return_true' );

ok( $acepta === $propia, 'url: la del propio sitio se acepta' );
ok( $rechaza !== $ajena, "url: otro host se rechaza ($ajena)" );

WP_CLI::log( '' );

if ( $GLOBALS['micat_fallas'] ) {
	WP_CLI::error( $GLOBALS['micat_fallas'] . ' pruebas fallaron' );
}

WP_CLI::success( 'todas las pruebas pasaron' );
