<?php
/**
 * Categorizador en lote.
 *
 * De los 700 productos de la tienda, poco más de un cuarto tiene categoría. Un
 * filtro por categoría sobre eso no sirve de mucho, así que esto propone una
 * categoría para los que no tienen, aprendiendo de los que sí.
 *
 * Propone; no decide. Sin marcar nada, no cambia nada.
 *
 * @package MiCatalogo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Propuesta de categorías a partir del nombre del producto.
 */
class MICAT_Classifier {

	const TRANSIENT = 'micat_modelo';

	/**
	 * Reglas fijas para lo que el aprendizaje no alcanza a cubrir.
	 *
	 * Son el nombre de la categoría (o su slug) y las palabras que la delatan. Si
	 * la categoría no existe en la tienda, la regla se ignora sola.
	 *
	 * @return array
	 */
	public static function rules() {
		return apply_filters(
			'micat_reglas',
			array(
				'iluminacion' => array( 'ampolleta', 'ampolletas', 'foco', 'focos', 'tubo', 'luminaria', 'linterna', 'led', 'lampara', 'velador' ),
				'cargadores'  => array( 'cargador', 'cargadores', 'carga', 'adaptador' ),
				'cables'      => array( 'cable', 'cables', 'alargador', 'extension' ),
				'pilas'       => array( 'pila', 'pilas', 'bateria', 'baterias', 'aaa' ),
				'camaras'     => array( 'camara', 'camaras', 'webcam' ),
				'audio'       => array( 'audifono', 'audifonos', 'parlante', 'parlantes', 'microfono' ),
				'vasos'       => array( 'termo', 'mug', 'vaso', 'vasos', 'taza', 'tazas', 'botella' ),
				'oficina'     => array( 'lapiz', 'lapices', 'cuaderno', 'corchetera', 'tijera', 'pegamento', 'resma' ),
				'herramientas' => array( 'alicate', 'destornillador', 'martillo', 'llave', 'huincha', 'sierra' ),
				'hogar'       => array( 'escoba', 'colador', 'olla', 'sarten', 'percha', 'basurero' ),
			)
		);
	}

	/**
	 * Engancha.
	 */
	public function __construct() {
		// Si cambian las categorías de un producto, lo aprendido queda viejo.
		add_action( 'set_object_terms', array( $this, 'forget' ), 10, 0 );
		add_action( 'save_post_product', array( $this, 'forget' ), 10, 0 );
	}

	/**
	 * Tira a la basura el modelo guardado.
	 */
	public function forget() {
		delete_transient( self::TRANSIENT );
	}

	/**
	 * Lo aprendido de los productos que ya tienen categoría.
	 *
	 * @param bool  $fresco Si se recalcula sin mirar la caché.
	 * @param array $excluir Identificadores a dejar fuera (para medir el acierto).
	 * @return array
	 */
	public static function model( $fresco = false, $excluir = array() ) {
		if ( ! $fresco && ! $excluir ) {
			$guardado = get_transient( self::TRANSIENT );

			if ( is_array( $guardado ) ) {
				return $guardado;
			}
		}

		global $wpdb;

		$sin = (int) get_option( 'default_product_cat' );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_title, tt.term_id
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				WHERE p.post_type = 'product'
					AND p.post_status = 'publish'
					AND tt.taxonomy = 'product_cat'
					AND tt.term_id <> %d",
				$sin
			)
		);
		// phpcs:enable

		$excluir = array_map( 'absint', (array) $excluir );
		$modelo  = array(
			'palabras' => array(),
			'total'    => array(),
			'cats'     => array(),
			'n'        => 0,
		);

		$vistos = array();

		foreach ( $rows as $row ) {
			$id = (int) $row->ID;

			if ( in_array( $id, $excluir, true ) ) {
				continue;
			}

			$term = (int) $row->term_id;

			if ( ! isset( $modelo['cats'][ $term ] ) ) {
				$modelo['cats'][ $term ] = 0;
			}

			$modelo['cats'][ $term ] ++;

			if ( ! isset( $vistos[ $id ] ) ) {
				$vistos[ $id ]   = true;
				$modelo['n'] ++;
			}

			// Las palabras se cuentan una vez por producto: que el nombre repita
			// "cable" dos veces no lo hace más cable.
			foreach ( array_unique( micat_words( $row->post_title ) ) as $palabra ) {
				if ( ! isset( $modelo['palabras'][ $palabra ] ) ) {
					$modelo['palabras'][ $palabra ] = array();
					$modelo['total'][ $palabra ]    = 0;
				}

				if ( ! isset( $modelo['palabras'][ $palabra ][ $term ] ) ) {
					$modelo['palabras'][ $palabra ][ $term ] = 0;
				}

				$modelo['palabras'][ $palabra ][ $term ] ++;
				$modelo['total'][ $palabra ] ++;
			}
		}

		if ( ! $excluir ) {
			set_transient( self::TRANSIENT, $modelo, HOUR_IN_SECONDS );
		}

		return $modelo;
	}

	/**
	 * Las reglas fijas traducidas a identificadores de categoría de esta tienda.
	 *
	 * @return array palabra => term_id.
	 */
	private static function rule_map() {
		static $mapa = null;

		if ( null !== $mapa ) {
			return $mapa;
		}

		$mapa = array();

		foreach ( self::rules() as $clave => $palabras ) {
			$term = get_term_by( 'slug', $clave, 'product_cat' );

			if ( ! $term ) {
				$term = get_term_by( 'name', $clave, 'product_cat' );
			}

			if ( ! $term ) {
				continue;
			}

			foreach ( $palabras as $palabra ) {
				$mapa[ micat_normalize( $palabra ) ] = (int) $term->term_id;
			}
		}

		return $mapa;
	}

	/**
	 * Propone una categoría para un nombre de producto.
	 *
	 * El puntaje de cada categoría es la suma, palabra por palabra, de qué tan
	 * propia es esa palabra de esa categoría, pesada por lo rara que es la
	 * palabra en el catálogo: "cable" aparece en todas partes y distingue poco;
	 * "corchetera" aparece en una sola y vale mucho más.
	 *
	 * La confianza no es solo cuánto se despegó la primera: también cuánta
	 * evidencia hay detrás. Si una palabra se vio una sola vez, en un solo
	 * producto, no alcanza para estar seguro aunque ninguna otra categoría
	 * compita. Sin esto, propuestas sacadas de un solo producto salían al 100% y
	 * quedaban marcadas para aplicar sin que nadie las mirara.
	 *
	 * @param string $titulo Nombre del producto.
	 * @param array  $modelo Lo aprendido.
	 * @return array ('term' => int|0, 'confianza' => float, 'puntajes' => array)
	 */
	public static function suggest( $titulo, $modelo ) {
		$puntajes = array();
		$apoyos   = array();
		$usadas   = array();
		$claves   = array();
		$palabras = array_unique( micat_words( $titulo ) );
		$n        = max( 1, (int) $modelo['n'] );

		foreach ( $palabras as $palabra ) {
			if ( empty( $modelo['palabras'][ $palabra ] ) ) {
				continue;
			}

			$total = max( 1, (int) $modelo['total'][ $palabra ] );
			// Las palabras raras distinguen más, pero el logaritmo las deja
			// informativas sin volverlas decisivas por sí solas.
			$peso  = log( 1 + $n / $total );

			foreach ( $modelo['palabras'][ $palabra ] as $term => $veces ) {
				// Al medir se saca un producto del modelo, y eso puede dejar
				// conteos en cero: esos no son evidencia de nada.
				if ( $veces <= 0 ) {
					continue;
				}

				if ( ! isset( $puntajes[ $term ] ) ) {
					$puntajes[ $term ] = 0.0;
					$apoyos[ $term ]   = 0;
					$usadas[ $term ]   = 0;
				}

				$puntajes[ $term ] += ( $veces / ( $total + 1 ) ) * $peso;
				// Cuántos productos ya clasificados respaldan esta categoría.
				$apoyos[ $term ]   += (int) $veces;
				// Y con cuántas palabras distintas del nombre.
				$usadas[ $term ] ++;
				// Qué palabras fueron: es lo que deja ver de un vistazo por qué
				// propone lo que propone, y cazar un error que se repite en
				// cuarenta productos sin revisarlos uno por uno.
				$claves[ $term ][ $palabra ] = ( isset( $claves[ $term ][ $palabra ] ) ? $claves[ $term ][ $palabra ] : 0 ) + (int) $veces;
			}
		}

		// Las reglas fijas cubren lo que el aprendizaje no alcanza, y empujan sin
		// atropellar: suman, no reemplazan.
		$reglas = self::rule_map();

		foreach ( $palabras as $palabra ) {
			if ( ! isset( $reglas[ $palabra ] ) ) {
				continue;
			}

			$term = $reglas[ $palabra ];

			if ( ! isset( $puntajes[ $term ] ) ) {
				$puntajes[ $term ] = 0.0;
				$apoyos[ $term ]   = 0;
				$usadas[ $term ]   = 0;
			}

			$puntajes[ $term ] += 0.6;
			// Una regla escrita a mano vale como un par de productos vistos, y la
			// palabra que la disparó cuenta como palabra reconocida.
			$apoyos[ $term ]   += 2;
			$usadas[ $term ] ++;
			$claves[ $term ][ $palabra ] = ( isset( $claves[ $term ][ $palabra ] ) ? $claves[ $term ][ $palabra ] : 0 ) + 2;
		}

		if ( ! $puntajes ) {
			return array(
				'term'      => 0,
				'confianza' => 0.0,
				'porque'    => array(),
				'otras'     => array(),
				'ranking'   => array(),
			);
		}

		arsort( $puntajes );

		$suma = array_sum( $puntajes );

		// Se puntúan las tres primeras, no solo la ganadora: un producto puede
		// estar en varias categorías sin ningún problema (un cargador USB es
		// Electrónica y es Hogar), así que la segunda no es "lo que no es" sino
		// otra categoría que puede corresponder igual.
		$ranking = array();

		foreach ( array_slice( $puntajes, 0, 3, true ) as $term => $puntaje ) {
			$apoyo = isset( $apoyos[ $term ] ) ? (int) $apoyos[ $term ] : 0;
			$cuant = isset( $usadas[ $term ] ) ? (int) $usadas[ $term ] : 0;

			// Cuánto se despegó, por cuánta evidencia hay detrás: cuántos
			// productos ya clasificados la respaldan, y con cuántas palabras
			// distintas del nombre. Lo segundo importa porque una sola palabra
			// calificadora alcanza para arrastrar un nombre entero: "iphone"
			// aparecía solo en productos de Cargadores, así que cualquier
			// audífono para iPhone caía ahí con toda seguridad. Con una palabra
			// sola la confianza no pasa de la mitad.
			$concentracion = $suma > 0 ? $puntaje / $suma : 0.0;
			$evidencia     = ( $apoyo / ( $apoyo + 2 ) ) * ( $cuant / ( $cuant + 1 ) );

			$porque = isset( $claves[ $term ] ) ? $claves[ $term ] : array();
			arsort( $porque );

			$ranking[] = array(
				'term'      => (int) $term,
				'confianza' => round( $concentracion * $evidencia, 4 ),
				'apoyo'     => $apoyo,
				'palabras'  => $cuant,
				'porque'    => array_slice( array_keys( $porque ), 0, 4 ),
			);
		}

		// El ranking entero, antes de recortarlo: las pantallas muestran todas
		// las categorías para marcar, y ésta es la que sabe cuáles propondría y
		// con cuánta seguridad cada una.
		$completo = $ranking;

		$primera = array_shift( $ranking );

		// Una segunda categoría se ofrece solo si se sostiene sola y no es un
		// resto lejano de la primera.
		$otras = array();

		foreach ( $ranking as $otra ) {
			if ( $otra['confianza'] >= 0.2 && $otra['confianza'] >= $primera['confianza'] * 0.45 ) {
				$otras[] = $otra;
			}
		}

		return array_merge(
			$primera,
			array(
				'otras'   => $otras,
				'ranking' => $completo,
			)
		);
	}

	/**
	 * Productos sin categoría, con su propuesta.
	 *
	 * @param array $args 'pagina', 'por_pagina', 'min_confianza', 'buscar'.
	 * @return array ('filas' => array, 'total' => int)
	 */
	public static function pending( $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'pagina'        => 1,
				'por_pagina'    => 50,
				'min_confianza' => 0,
				'buscar'        => '',
			)
		);

		$modelo = self::model();
		$filas  = array();

		foreach ( self::uncategorized() as $id => $titulo ) {
			if ( '' !== $args['buscar'] && false === stripos( $titulo, $args['buscar'] ) ) {
				continue;
			}

			$p = self::suggest( $titulo, $modelo );

			if ( $p['confianza'] * 100 < $args['min_confianza'] ) {
				continue;
			}

			// Solo las que se sostienen solas. El ranking crudo trae siempre
			// tres, y pintar una del 1% como sugerida es ruido —encima el botón
			// que marca las sugeridas de toda la página se la llevaría puesta—.
			//
			// La ganadora también pasa por el piso, y no entraba: con "Seguridad
			// mínima: todas" la última página traía cincuenta ganadoras al 7%
			// marcadas como sugeridas, y abajo del 30% el acierto medido se cae
			// a la mitad. La barra y el porcentaje de la columna "Seguridad" se
			// siguen mostrando —son informativos— y la casilla se sigue
			// ofreciendo; lo que no corresponde es que el botón de lote se la
			// lleve.
			$firmes = $p['confianza'] >= 0.2 ? array( $p['term'] ) : array();

			foreach ( $p['otras'] as $otra ) {
				$firmes[] = $otra['term'];
			}

			$ranking = array();

			foreach ( $p['ranking'] as $cand ) {
				if ( in_array( $cand['term'], $firmes, true ) ) {
					$ranking[] = $cand;
				}
			}

			$filas[] = array(
				'id'        => $id,
				'titulo'    => $titulo,
				'term'      => $p['term'],
				'confianza' => $p['confianza'],
				'porque'    => isset( $p['porque'] ) ? $p['porque'] : array(),
				'otras'     => isset( $p['otras'] ) ? $p['otras'] : array(),
				'ranking'   => $ranking,
			);
		}

		// Primero los que están más seguros: son los que se pueden aprobar de
		// corrido sin pensar cada uno.
		usort(
			$filas,
			function ( $a, $b ) {
				return $b['confianza'] <=> $a['confianza'];
			}
		);

		$total      = count( $filas );
		$por_pagina = max( 1, (int) $args['por_pagina'] );
		$pagina     = max( 1, (int) $args['pagina'] );

		return array(
			'filas'   => array_slice( $filas, ( $pagina - 1 ) * $por_pagina, $por_pagina ),
			'total'   => $total,
			'paginas' => max( 1, (int) ceil( $total / $por_pagina ) ),
			'pagina'  => $pagina,
		);
	}

	/**
	 * Productos que ya tienen categoría y podrían llevar alguna más.
	 *
	 * Un cargador USB es Electrónica y también es Hogar: tener una categoría no
	 * quiere decir que estén completas. Acá se busca lo contrario que en
	 * pending(): categorías que el producto todavía no tiene y que el
	 * categorizador propondría igual.
	 *
	 * Se le resta el producto al modelo antes de preguntarle. Sin eso el
	 * producto se respalda a sí mismo —sus palabras ya cuentan para las
	 * categorías que tiene— y esas tapan a cualquier otra.
	 *
	 * Los porcentajes de acá son más bajos que los de pending(), y no por ser
	 * peores: la confianza es cuánto se despegó la candidata del resto, y acá la
	 * que se lleva la mayor parte del puntaje es justamente una de las que el
	 * producto ya tiene, que queda descartada. Un 20% acá pesa como mucho más
	 * allá, así que el corte por omisión es más bajo.
	 *
	 * @param array $args 'pagina', 'por_pagina', 'min_confianza', 'buscar'.
	 * @return array ('filas' => array, 'total' => int, 'paginas' => int, 'pagina' => int)
	 */
	public static function extras( $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'pagina'        => 1,
				'por_pagina'    => 50,
				'min_confianza' => 10,
				'buscar'        => '',
			)
		);

		$reales = self::labeled();
		$modelo = self::model( true );
		$filas  = array();

		foreach ( $reales as $id => $real ) {
			if ( '' !== $args['buscar'] && false === stripos( $real['titulo'], $args['buscar'] ) ) {
				continue;
			}

			self::tweak( $modelo, $real['titulo'], $real['terms'], -1 );
			$p = self::suggest( $real['titulo'], $modelo );
			self::tweak( $modelo, $real['titulo'], $real['terms'], 1 );

			$nuevas = array();

			foreach ( $p['ranking'] as $cand ) {
				if ( in_array( $cand['term'], $real['terms'], true ) ) {
					continue;
				}

				if ( $cand['confianza'] * 100 < $args['min_confianza'] ) {
					continue;
				}

				$nuevas[] = $cand;
			}

			if ( ! $nuevas ) {
				continue;
			}

			// El corte absoluto lo pone el selector de la pantalla; faltaba el
			// relativo, el mismo que usa suggest() para ofrecer una segunda: una
			// candidata que quedó muy atrás de la primera es un resto, y el
			// botón que marca las sugeridas de toda la página se la llevaría.
			$piso   = $nuevas[0]['confianza'] * 0.45;
			$nuevas = array_values(
				array_filter(
					$nuevas,
					function ( $cand ) use ( $piso ) {
						return $cand['confianza'] >= $piso;
					}
				)
			);

			$filas[] = array(
				'id'        => $id,
				'titulo'    => $real['titulo'],
				'tiene'     => $real['terms'],
				'ranking'   => $nuevas,
				'term'      => $nuevas[0]['term'],
				'confianza' => $nuevas[0]['confianza'],
				'porque'    => $nuevas[0]['porque'],
			);
		}

		usort(
			$filas,
			function ( $a, $b ) {
				return $b['confianza'] <=> $a['confianza'];
			}
		);

		// El transient no se borra: model( true ) lo guardó limpio antes de
		// cualquier resta, y lo que se resta y se suma es la copia en memoria.
		// Borrarlo haría que la próxima pantalla pague un modelo nuevo de gusto.

		$total      = count( $filas );
		$por_pagina = max( 1, (int) $args['por_pagina'] );
		$pagina     = max( 1, (int) $args['pagina'] );

		return array(
			'filas'   => array_slice( $filas, ( $pagina - 1 ) * $por_pagina, $por_pagina ),
			'total'   => $total,
			'paginas' => max( 1, (int) ceil( $total / $por_pagina ) ),
			'pagina'  => $pagina,
		);
	}

	/**
	 * El cuerpo de la consulta de los que no tienen categoría.
	 *
	 * Lo comparten la lista y el conteo: el menú solo necesita el número, en
	 * cada carga de cada pantalla del panel, y traer quinientas filas para
	 * contarlas es trabajo de gusto.
	 *
	 * Los dos argumentos son texto de este archivo, nunca de la petición.
	 *
	 * @param string $campos Lo que va después del SELECT.
	 * @param string $orden  Cláusula ORDER BY, si hace falta.
	 * @return string
	 */
	private static function uncategorized_query( $campos, $orden = '' ) {
		global $wpdb;

		$sin = (int) get_option( 'default_product_cat' );

		// Qué estados cuentan como "producto de la tienda" para el panel. Los
		// privados y borradores también, de fábrica: el dueño los categoriza
		// antes de publicarlos. La demo pública los saca con el filtro, porque
		// ahí los privados son las copias de cada visitante del POS.
		$estados = (string) apply_filters( 'micat_estados_panel', "'publish', 'draft', 'private'" );
		$estados = preg_match( "/^\s*'[a-z_-]+'(\s*,\s*'[a-z_-]+')*\s*$/", $estados ) ? $estados : "'publish'";

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		return $wpdb->prepare(
			"SELECT {$campos}
			FROM {$wpdb->posts} p
			WHERE p.post_type = 'product'
				AND p.post_status IN ( {$estados} )
				AND NOT EXISTS (
					SELECT 1
					FROM {$wpdb->term_relationships} tr
					INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
					WHERE tr.object_id = p.ID
						AND tt.taxonomy = 'product_cat'
						AND tt.term_id <> %d
				) {$orden}",
			$sin
		);
		// phpcs:enable
	}

	/**
	 * Los productos sin categoría de verdad, con su nombre.
	 *
	 * "Sin categorizar" cuenta como sin categoría: es lo que WooCommerce pone
	 * cuando nadie eligió nada.
	 *
	 * El nombre viene en el mismo SELECT, como en labeled(). Pedirlo después
	 * con get_the_title() de a uno son quinientas consultas por carga, y
	 * create_category() las pagaba una vez por cada categoría marcada.
	 *
	 * @return array id => nombre.
	 */
	public static function uncategorized() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$filas = $wpdb->get_results( self::uncategorized_query( 'p.ID, p.post_title', 'ORDER BY p.post_title ASC' ) );

		$out = array();

		foreach ( $filas as $fila ) {
			$out[ absint( $fila->ID ) ] = $fila->post_title;
		}

		return $out;
	}

	/**
	 * Identificadores de los productos sin categoría de verdad.
	 *
	 * @return array
	 */
	public static function uncategorized_ids() {
		return array_keys( self::uncategorized() );
	}

	/**
	 * Cuántos productos no tienen categoría.
	 *
	 * @return int
	 */
	public static function pending_count() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->get_var( self::uncategorized_query( 'COUNT(*)' ) );
	}

	/**
	 * Guarda las categorías marcadas.
	 *
	 * Cada producto puede llevar más de una: un cargador USB es Electrónica y es
	 * Hogar, y no hay por qué elegir.
	 *
	 * @param array $mapa  id => term_id, o id => array de term_id.
	 * @param bool  $sumar Agregar a las que ya tiene en vez de reemplazarlas.
	 * @return array ('ok' => int, 'errores' => array, 'salteados' => int)
	 */
	public static function apply( $mapa, $sumar = false ) {
		$ok        = 0;
		$errores   = array();
		$salteados = 0;

		// El camino que reemplaza solo puede tocar productos que sigan sin
		// categoría. Entre que la pantalla se dibujó y este guardado, el dueño
		// pudo haberle puesto categorías a mano —la fila enlaza al editor del
		// producto en otra pestaña— o pudo haberlas puesto otra pantalla del
		// plugin. Escribir sin volver a mirar las borraría, y no hay deshacer.
		// Es la misma defensa que create_category(), que también los vuelve a
		// buscar en el momento de guardar. Una sola consulta, antes del bucle.
		$siguen_sin = $sumar ? null : array_flip( self::uncategorized_ids() );

		foreach ( $mapa as $id => $terms ) {
			$id     = absint( $id );
			$buenos = array();

			foreach ( (array) $terms as $term ) {
				$term = absint( $term );

				if ( $term && term_exists( $term, 'product_cat' ) ) {
					$buenos[] = $term;
				}
			}

			$buenos = array_values( array_unique( $buenos ) );

			if ( ! $id || ! $buenos ) {
				continue;
			}

			if ( 'product' !== get_post_type( $id ) ) {
				$errores[] = $id;
				continue;
			}

			// Que ya tenga categoría no es un error de nadie: es trabajo hecho
			// después de dibujar la pantalla. Se cuenta aparte y se avisa.
			if ( null !== $siguen_sin && ! isset( $siguen_sin[ $id ] ) ) {
				$salteados ++;
				continue;
			}

			// Para los que no tenían nada se reemplaza, así se va también el
			// "Sin categorizar" que traían. Para los que ya tienen se suma: la
			// idea es agregarle una categoría más, no cambiarle las que tiene.
			$r = wp_set_object_terms( $id, $buenos, 'product_cat', (bool) $sumar );

			if ( is_wp_error( $r ) ) {
				$errores[] = $id;
				continue;
			}

			$ok ++;
		}

		delete_transient( self::TRANSIENT );

		if ( $ok && function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients();
		}

		return array(
			'ok'        => $ok,
			'errores'   => $errores,
			'salteados' => $salteados,
		);
	}

	/**
	 * Categorías que faltan, deducidas de los productos sin clasificar.
	 *
	 * El categorizador solo puede elegir entre las categorías que existen, así
	 * que un producto que en realidad pide una categoría nueva cae en la más
	 * parecida. Esto mira el problema al revés: busca palabras que se repiten en
	 * los productos sin categoría y que ninguna categoría de la tienda cubre, y
	 * las ordena por cuántos productos entrarían.
	 *
	 * @param int $minimo Cuántos productos tiene que juntar para valer la pena.
	 * @return array ('lista' => array, 'total' => int)
	 */
	public static function missing_categories( $minimo = 5 ) {
		$modelo   = self::model();
		$donde    = array();
		$por_sing = array();
		$cabeza   = array();
		$titulo   = array();

		foreach ( self::uncategorized() as $id => $nombre ) {
			$titulo[ $id ] = $nombre;
			$palabras      = micat_words( $nombre );

			foreach ( array_unique( $palabras ) as $palabra ) {
				$donde[ $palabra ][] = $id;
				// Y agrupados por singular, que es el criterio con el que
				// create_category() los va a buscar cuando se cree de verdad.
				// Contar con uno y tocar con otro hacía que la tabla dijera 15
				// y el aviso del guardado dijera 17.
				$por_sing[ self::singular( $palabra ) ][ $id ] = true;
			}

			// Con cuántos nombres arranca cada palabra. En español el sustantivo
			// va primero: "Perfume Hombre Brave" o "Soporte Celular Cuna" nombran
			// una categoría, mientras que "led", "bluetooth" o "recargable" casi
			// siempre van detrás, porque califican y no clasifican.
			if ( $palabras ) {
				$primera            = $palabras[0];
				$cabeza[ $primera ] = ( isset( $cabeza[ $primera ] ) ? $cabeza[ $primera ] : 0 ) + 1;
			}
		}

		// Las categorías que ya existen, para no proponer de nuevo algo que ya
		// está. Se comparan sin el plural, así "cable" reconoce a "Cables".
		$existen = array();

		// Con las vacías: una categoría creada a mano y todavía sin productos ya
		// existe, y volver a proponerla como faltante no tiene sentido.
		foreach ( micat_catalog_categories( array( 'vacias' => true ) ) as $term ) {
			foreach ( micat_words( $term->name ) as $palabra ) {
				$existen[ self::singular( $palabra ) ] = true;
			}

			$existen[ self::singular( micat_normalize( $term->name ) ) ] = true;
		}

		$salida = array();

		foreach ( $donde as $palabra => $suyos ) {
			if ( count( $suyos ) < $minimo || strlen( $palabra ) < 4 ) {
				continue;
			}

			if ( isset( $existen[ self::singular( $palabra ) ] ) ) {
				continue;
			}

			$manda = isset( $cabeza[ $palabra ] ) ? $cabeza[ $palabra ] : 0;

			if ( $manda < 3 || $manda / count( $suyos ) < 0.3 ) {
				continue;
			}

			// Si la palabra ya es la marca de una categoría que existe, no falta
			// nada: lo que falta es clasificar esos productos, no crear otra.
			if ( ! empty( $modelo['palabras'][ $palabra ] ) ) {
				$total = max( 1, (int) $modelo['total'][ $palabra ] );
				$mayor = max( $modelo['palabras'][ $palabra ] );

				if ( $total >= 3 && $mayor / $total >= 0.6 ) {
					continue;
				}
			}

			// Singular y plural son la misma categoría: "audifono" y "audifonos"
			// no son dos cosas distintas.
			$clave = self::singular( $palabra );

			if ( ! isset( $salida[ $clave ] ) ) {
				$salida[ $clave ] = array(
					'palabras' => array(),
					'ids'      => array(),
					'cabeza'   => 0,
					'mejor'    => '',
					'mejor_n'  => 0,
				);
			}

			$salida[ $clave ]['palabras'][] = $palabra;
			$salida[ $clave ]['ids']        = array_merge( $salida[ $clave ]['ids'], $suyos );
			$salida[ $clave ]['cabeza']    += $manda;

			// El nombre lo pone la forma que más aparece.
			if ( count( $suyos ) > $salida[ $clave ]['mejor_n'] ) {
				$salida[ $clave ]['mejor']   = $palabra;
				$salida[ $clave ]['mejor_n'] = count( $suyos );
			}
		}

		$lista = array();

		foreach ( $salida as $clave => $datos ) {
			// Los ids son los que la acción va a tocar, no los de las formas que
			// sobrevivieron a los filtros: los cortes de arriba deciden si la
			// candidata entra en la tabla, no cuántos productos se lleva.
			$ids_unicos = array_keys( $por_sing[ $clave ] );
			$ejemplos   = array();

			foreach ( array_slice( $ids_unicos, 0, 8 ) as $id ) {
				$ejemplos[] = $titulo[ $id ];
			}

			$lista[] = array(
				'palabra'  => $datos['mejor'],
				'palabras' => $datos['palabras'],
				'nombre'   => self::titlecase( $datos['mejor'] ),
				'n'        => count( $ids_unicos ),
				'cabeza'   => $datos['cabeza'],
				'ejemplos' => $ejemplos,
			);
		}

		usort(
			$lista,
			function ( $a, $b ) {
				return $b['n'] <=> $a['n'];
			}
		);

		// El recorte se informa en vez de quedar mudo: sin el total, bajar el
		// mínimo dejaba la tabla igual y el selector parecía roto.
		return array(
			'lista' => array_slice( $lista, 0, 20 ),
			'total' => count( $lista ),
		);
	}

	/**
	 * La palabra sin el plural, para comparar nombres de categoría.
	 *
	 * No pretende ser gramática: solo que "cables" y "cable" caigan en la misma
	 * casilla.
	 *
	 * @param string $palabra Palabra.
	 * @return string
	 */
	private static function singular( $palabra ) {
		if ( strlen( $palabra ) > 3 && 's' === substr( $palabra, -1 ) ) {
			return substr( $palabra, 0, -1 );
		}

		return $palabra;
	}

	/**
	 * La palabra con mayúscula inicial, respetando los acentos.
	 *
	 * @param string $palabra Palabra.
	 * @return string
	 */
	private static function titlecase( $palabra ) {
		if ( function_exists( 'mb_convert_case' ) ) {
			return mb_convert_case( $palabra, MB_CASE_TITLE, 'UTF-8' );
		}

		return ucfirst( $palabra );
	}

	/**
	 * Crea una categoría y le mete los productos sin clasificar que la nombran.
	 *
	 * Se vuelven a buscar acá y no se confía en lo que llegó del formulario: así
	 * no se toca ningún producto que ya tenga categoría, ni aunque el formulario
	 * venga viejo.
	 *
	 * @param string $nombre  Nombre de la categoría nueva.
	 * @param string $palabra Palabra que tienen que tener en el nombre.
	 * @return array ('term' => int, 'asignados' => int, 'error' => string)
	 */
	public static function create_category( $nombre, $palabra ) {
		$nombre  = trim( wp_strip_all_tags( $nombre ) );
		$palabra = micat_normalize( $palabra );

		if ( '' === $nombre || '' === $palabra ) {
			return array(
				'term'      => 0,
				'asignados' => 0,
				'error'     => __( 'Falta el nombre.', 'micatalogo' ),
			);
		}

		$term = get_term_by( 'name', $nombre, 'product_cat' );

		if ( ! $term ) {
			$r = wp_insert_term( $nombre, 'product_cat' );

			if ( is_wp_error( $r ) ) {
				return array(
					'term'      => 0,
					'asignados' => 0,
					'error'     => $r->get_error_message(),
				);
			}

			$term_id = (int) $r['term_id'];
		} else {
			$term_id = (int) $term->term_id;
		}

		$asignados = 0;

		foreach ( self::uncategorized() as $id => $nombre_producto ) {
			$suyas = array_map( array( __CLASS__, 'singular' ), micat_words( $nombre_producto ) );

			if ( ! in_array( self::singular( $palabra ), $suyas, true ) ) {
				continue;
			}

			$r = wp_set_object_terms( $id, array( $term_id ), 'product_cat', false );

			if ( ! is_wp_error( $r ) ) {
				$asignados ++;
			}
		}

		delete_transient( self::TRANSIENT );

		if ( $asignados && function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients();
		}

		return array(
			'term'      => $term_id,
			'asignados' => $asignados,
			'error'     => '',
		);
	}

	/**
	 * Suma o resta un producto del modelo, en memoria.
	 *
	 * Sirve para medir sin reconstruir el modelo entero una vez por producto.
	 *
	 * @param array  $modelo Modelo, por referencia.
	 * @param string $titulo Nombre.
	 * @param array  $terms  Categorías del producto.
	 * @param int    $signo  1 para sumar, -1 para restar.
	 */
	private static function tweak( &$modelo, $titulo, $terms, $signo ) {
		$modelo['n'] += $signo;

		foreach ( $terms as $term ) {
			if ( isset( $modelo['cats'][ $term ] ) ) {
				$modelo['cats'][ $term ] += $signo;
			}
		}

		foreach ( array_unique( micat_words( $titulo ) ) as $palabra ) {
			if ( ! isset( $modelo['total'][ $palabra ] ) ) {
				continue;
			}

			foreach ( $terms as $term ) {
				if ( isset( $modelo['palabras'][ $palabra ][ $term ] ) ) {
					$modelo['palabras'][ $palabra ][ $term ] += $signo;
					$modelo['total'][ $palabra ]             += $signo;
				}
			}
		}
	}

	/**
	 * Los productos que ya tienen categoría, con su nombre y sus categorías.
	 *
	 * @return array id => array('titulo' => string, 'terms' => array)
	 */
	private static function labeled() {
		global $wpdb;

		$sin = (int) get_option( 'default_product_cat' );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_title, tt.term_id
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				WHERE p.post_type = 'product'
					AND p.post_status = 'publish'
					AND tt.taxonomy = 'product_cat'
					AND tt.term_id <> %d
				ORDER BY p.ID ASC",
				$sin
			)
		);
		// phpcs:enable

		$out = array();

		foreach ( $rows as $row ) {
			$id = (int) $row->ID;

			if ( ! isset( $out[ $id ] ) ) {
				$out[ $id ] = array(
					'titulo' => $row->post_title,
					'terms'  => array(),
				);
			}

			$out[ $id ]['terms'][] = (int) $row->term_id;
		}

		return $out;
	}

	/**
	 * Mide el acierto contra los productos que ya tienen categoría.
	 *
	 * Deja uno afuera por vez: le esconde la categoría a un producto, lo adivina
	 * con lo aprendido de todos los demás, y sigue con el siguiente. Así cada
	 * producto clasificado aporta un caso de prueba, en vez de reservar un tercio
	 * y medir sobre un puñado.
	 *
	 * Devuelve además el acierto por tramo de confianza: es lo que permite decir
	 * desde qué número conviene aprobar en lote y desde cuál hay que mirar.
	 *
	 * @return array
	 */
	public static function holdout() {
		$reales = self::labeled();
		$modelo = self::model( true );

		$tramos = array(
			array(
				'desde' => 70,
				'n'     => 0,
				'ok'    => 0,
			),
			array(
				'desde' => 50,
				'n'     => 0,
				'ok'    => 0,
			),
			array(
				'desde' => 30,
				'n'     => 0,
				'ok'    => 0,
			),
			array(
				'desde' => 0,
				'n'     => 0,
				'ok'    => 0,
			),
		);

		$aciertos    = 0;
		$sin_opinion = 0;
		$distintas   = array();
		$con_varias  = 0;

		foreach ( $reales as $id => $real ) {
			if ( count( $real['terms'] ) > 1 ) {
				$con_varias ++;
			}

			self::tweak( $modelo, $real['titulo'], $real['terms'], -1 );
			$p = self::suggest( $real['titulo'], $modelo );
			self::tweak( $modelo, $real['titulo'], $real['terms'], 1 );

			$bien = $p['term'] && in_array( $p['term'], $real['terms'], true );
			$pct  = $p['confianza'] * 100;

			// Sin break: cada producto cuenta en todos los tramos que alcanza,
			// que es lo que promete el rótulo "del N% para arriba" y lo que sirve
			// para decidir el tamaño del lote. Con el break los tramos eran
			// disjuntos: "del 50% para arriba: 18" en realidad eran 30, y el
			// dueño decidía con menos de la mitad del número real.
			foreach ( $tramos as $i => $tramo ) {
				if ( $pct >= $tramo['desde'] ) {
					$tramos[ $i ]['n'] ++;

					if ( $bien ) {
						$tramos[ $i ]['ok'] ++;
					}
				}
			}

			if ( ! $p['term'] ) {
				$sin_opinion ++;
				continue;
			}

			if ( $bien ) {
				$aciertos ++;
				continue;
			}

			if ( count( $distintas ) < 25 ) {
				$propuesta = get_term( $p['term'], 'product_cat' );
				$tenia     = array();

				// Todas las que tiene, no solo la primera: si está en dos, las dos
				// cuentan como buenas y hay que poder verlas.
				foreach ( $real['terms'] as $t ) {
					$term = get_term( $t, 'product_cat' );

					if ( $term instanceof WP_Term ) {
						$tenia[] = $term->name;
					}
				}

				$distintas[] = array(
					'titulo'    => $real['titulo'],
					'propuesta' => $propuesta instanceof WP_Term ? $propuesta->name : '?',
					'tenia'     => $tenia,
					'confianza' => $p['confianza'],
				);
			}
		}

		foreach ( $tramos as $i => $tramo ) {
			$tramos[ $i ]['acierto'] = $tramo['n'] ? round( $tramo['ok'] / $tramo['n'] * 100, 1 ) : null;
		}

		$total = count( $reales );

		// El modelo guardado quedó manoseado por las restas; mejor que se vuelva
		// a armar limpio la próxima vez.
		delete_transient( self::TRANSIENT );

		return array(
			'total'       => $total,
			'aciertos'    => $aciertos,
			'sin_opinion' => $sin_opinion,
			'acierto'     => $total ? round( $aciertos / $total * 100, 1 ) : 0.0,
			'tramos'      => $tramos,
			'categorias'  => count( $modelo['cats'] ),
			'con_varias'  => $con_varias,
			'distintas'   => $distintas,
		);
	}
}
