<?php
$GLOBALS['f'] = 0;
function ok( $b, $t ) { if ( $b ) { WP_CLI::log( "  OK   $t" ); } else { $GLOBALS['f']++; WP_CLI::log( "  FALLA $t" ); } }
function nombres( $id ) { return wp_get_post_terms( $id, 'product_cat', array( 'fields' => 'names' ) ); }

WP_CLI::log( '== varias categorias por producto ==' );

$sin_al_empezar = MICAT_Classifier::pending_count();

$pend = MICAT_Classifier::uncategorized_ids();
$id   = $pend[0];
$cats = micat_catalog_categories();
$a    = (int) $cats[0]->term_id;
$b    = (int) $cats[1]->term_id;

$r = MICAT_Classifier::apply( array( $id => array( $a, $b ) ) );
$puestas = nombres( $id );
sort( $puestas );
$esperado = array( $cats[0]->name, $cats[1]->name );
sort( $esperado );

ok( 1 === $r['ok'] && $puestas === $esperado,
	get_the_title( $id ) . ' quedó en: ' . implode( ' + ', $puestas ) );

// Una sola, como antes, tiene que seguir andando.
$id2 = $pend[1];
MICAT_Classifier::apply( array( $id2 => $a ) );
ok( array( $cats[0]->name ) === nombres( $id2 ), 'una sola categoría sigue funcionando' );

// Y una lista con basura adentro no rompe nada.
$id3 = $pend[2];
MICAT_Classifier::apply( array( $id3 => array( $a, 0, 999999, $a ) ) );
ok( array( $cats[0]->name ) === nombres( $id3 ), 'ignora los identificadores que no existen y los repetidos' );

// Se deshace lo de arriba: si no, cada corrida deja tres productos
// categorizados y el catálogo de prueba se va corriendo. El categorizador
// aprende de lo que hay, así que la medición del final daría distinto cada vez
// —y de hecho daba: 398 sin categoría la primera vez, 365 unas corridas
// después—.
foreach ( array( $id, $id2, $id3 ) as $vuelve ) {
	wp_set_object_terms( $vuelve, array(), 'product_cat', false );
}

delete_transient( 'micat_modelo' );
WP_CLI::log( '  (los tres productos vuelven a quedar sin categoría)' );

WP_CLI::log( '' );
WP_CLI::log( '== crear una categoria que falta ==' );

$faltan = MICAT_Classifier::missing_categories()['lista'];
ok( ! empty( $faltan ), 'propone categorías: ' . count( $faltan ) );

// La primera que proponga, sea cual sea: asi la prueba se puede repetir.
$elegida = $faltan[0];
$palabra = $elegida['palabra'];
$nombre  = 'Prueba ' . $elegida['nombre'];

WP_CLI::log( "  (se prueba con '{$palabra}', {$elegida['n']} productos)" );

$antes_sin = MICAT_Classifier::pending_count();
$r = MICAT_Classifier::create_category( $nombre, $palabra );

ok( $r['term'] > 0 && '' === $r['error'], 'se creó la categoría (term ' . $r['term'] . ')' );
ok( $r['asignados'] === $elegida['n'], "se le asignaron {$r['asignados']} productos, esperaba {$elegida['n']}" );

$t = get_term( $r['term'], 'product_cat' );
ok( $t instanceof WP_Term && $nombre === $t->name, 'con el nombre que se le puso: ' . ( $t ? $t->name : '?' ) );

$ahora_sin = MICAT_Classifier::pending_count();
ok( $ahora_sin === $antes_sin - $r['asignados'], "los sin categoría bajaron de $antes_sin a $ahora_sin" );

// Ya creada, no se vuelve a proponer.
$sigue = false;
foreach ( MICAT_Classifier::missing_categories()['lista'] as $f ) {
	if ( $palabra === $f['palabra'] ) { $sigue = true; }
}
ok( ! $sigue, 'ya creada, deja de proponerla' );

// Y ahora el categorizador la reconoce.
$m = MICAT_Classifier::model( true );
$p = MICAT_Classifier::suggest( $elegida['ejemplos'][0] . ' Modelo Nuevo', $m );
$prop = $p['term'] ? get_term( $p['term'], 'product_cat' ) : null;
ok( $prop && $nombre === $prop->name,
	'y la propone para uno nuevo igual: ' . ( $prop ? $prop->name : 'nada' ) . ' (' . round( $p['confianza'] * 100 ) . '%)' );

// Se deshace, para poder volver a correr esto.
wp_delete_term( $r['term'], 'product_cat' );
delete_transient( 'micat_modelo' );
WP_CLI::log( '  (categoría de prueba borrada)' );

WP_CLI::log( '' );
WP_CLI::log( '== la medicion no llama error a una categoria valida mas ==' );

$med = MICAT_Classifier::holdout();
ok( isset( $med['distintas'] ), 'la lista se llama "distintas", no "fallos"' );
ok( isset( $med['con_varias'] ), 'informa cuántos ya están en más de una: ' . $med['con_varias'] );

$conlista = 0;
foreach ( $med['distintas'] as $d ) { if ( count( $d['tenia'] ) > 1 ) { $conlista ++; } }
WP_CLI::log( "  acierto: {$med['acierto']}%  casos con otra propuesta: " . count( $med['distintas'] ) . ", de esos con más de una categoría propia: $conlista" );

WP_CLI::log( '' );

// Lo último: que la prueba no haya dejado nada. Una prueba que ensucia el
// catálogo hace que la siguiente mida otra cosa.
ok( MICAT_Classifier::pending_count() === $sin_al_empezar,
	"el catálogo quedó como estaba: $sin_al_empezar sin categoría" );

if ( $GLOBALS['f'] ) { WP_CLI::error( $GLOBALS['f'] . ' fallaron' ); }
WP_CLI::success( 'todo bien' );
