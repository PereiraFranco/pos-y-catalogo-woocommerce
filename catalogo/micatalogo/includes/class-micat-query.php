<?php
/**
 * El motor del catálogo: traduce los filtros a productos y cuenta las facetas.
 *
 * @package MiCatalogo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Consulta de productos con filtros.
 */
class MICAT_Query {

	/**
	 * Tope de productos que se traen para filtrar en PHP.
	 *
	 * El catálogo de esta tienda anda por los 700, así que traer los identificadores
	 * de una y filtrarlos acá sale más barato —y mucho más simple— que armar una
	 * consulta con cinco uniones. Si algún día pasa de este tope, el aviso de
	 * micat_truncated() lo deja ver en vez de devolver resultados incompletos en
	 * silencio.
	 */
	const MAX_IDS = 5000;

	/**
	 * Topes de la entrada: cuántas categorías y cuánto texto se aceptan.
	 *
	 * El catálogo entra por la dirección y sin sesión, así que cualquiera elige
	 * cuántos valores manda. Sanear cada uno no alcanza: lo que cuesta es la
	 * cantidad. Cada slug es una cláusula del tax_query y una ficha en chips(),
	 * que para armarla copia el estado entero; con 2.000 la respuesta pasa de
	 * 50 MB y con 6.000 el proceso muere con la memoria agotada. MAX_IDS no
	 * sirve para esto: acota las filas que salen, no lo que entra.
	 *
	 * 50 categorías: la tienda real tiene unas 100 y nadie filtra por más de un
	 * puñado —con veinte fichas puestas la barra ya no se lee—, así que la mitad
	 * del catálogo de categorías es holgado de sobra.
	 *
	 * 100 caracteres de búsqueda y 10 palabras: el nombre de producto más largo
	 * de esta tienda tiene 62 caracteres y 8 palabras útiles, y el buscador arma
	 * una cláusula LIKE sobre post_title por palabra. Quien escriba más que el
	 * nombre más largo del catálogo no va a encontrar nada igual.
	 */
	const MAX_CATS = 50;
	const MAX_Q = 100;
	const MAX_PALABRAS = 10;

	/**
	 * Si la última consulta se topó con MAX_IDS.
	 *
	 * @var bool
	 */
	public static $truncated = false;

	/**
	 * Estado de filtros por omisión.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'q'      => '',
			'cat'    => array(),
			'min'    => '',
			'max'    => '',
			'stock'  => '',   // '' todos, 'si' solo disponibles, 'no' solo agotados.
			'oferta' => 0,
			'orden'  => 'relevancia',
			'pagina' => 1,
		);
	}

	/**
	 * Formas de ordenar.
	 *
	 * @return array
	 */
	public static function sorts() {
		return array(
			'relevancia'  => __( 'Más relevantes', 'micatalogo' ),
			'vendidos'    => __( 'Más vendidos', 'micatalogo' ),
			'nuevos'      => __( 'Más nuevos', 'micatalogo' ),
			'precio_asc'  => __( 'Precio: de menor a mayor', 'micatalogo' ),
			'precio_desc' => __( 'Precio: de mayor a menor', 'micatalogo' ),
			'nombre'      => __( 'Nombre (A-Z)', 'micatalogo' ),
		);
	}

	/**
	 * Tramos de precio.
	 *
	 * Salen de cómo están repartidos los precios de esta tienda: dos tercios del
	 * catálogo está bajo los $10.000, así que los tramos de abajo son más finos.
	 * Un deslizador lineal de $125 a $129.990 dejaría casi todo apelotonado al
	 * principio.
	 *
	 * @return array
	 */
	public static function price_brackets() {
		return apply_filters(
			'micat_price_brackets',
			array(
				array(
					'key' => '0-2000',
					'min' => 0,
					'max' => 2000,
				),
				array(
					'key' => '2000-5000',
					'min' => 2000,
					'max' => 5000,
				),
				array(
					'key' => '5000-10000',
					'min' => 5000,
					'max' => 10000,
				),
				array(
					'key' => '10000-20000',
					'min' => 10000,
					'max' => 20000,
				),
				array(
					'key' => '20000-50000',
					'min' => 20000,
					'max' => 50000,
				),
				array(
					'key' => '50000-0',
					'min' => 50000,
					'max' => 0,
				),
			)
		);
	}

	/**
	 * Deja el estado de filtros en su forma canónica.
	 *
	 * La misma función la usan la carga normal, el AJAX y el shortcode, para que
	 * "lo que está filtrado" signifique exactamente lo mismo en los tres caminos.
	 *
	 * @param array  $input         Datos sueltos (normalmente $_GET).
	 * @param string $orden_inicial Orden que pide el widget cuando nadie eligió otro.
	 * @return array
	 */
	public static function parse( $input, $orden_inicial = '' ) {
		$input = is_array( $input ) ? $input : array();
		$state = self::defaults();

		// El orden inicial del widget manda solo mientras quien mira no elija otro.
		if ( $orden_inicial && isset( self::sorts()[ $orden_inicial ] ) ) {
			$state['orden'] = $orden_inicial;
		}

		// Todo lo que sigue llega sin sesión y con el tipo que quiera quien
		// arma la dirección: `?orden[]=x` es un arreglo, y un arreglo usado como
		// clave o pasado a una función de texto es un TypeError en PHP 8 (un 500
		// barato). Cada valor se mira con `is_scalar()` / `is_string()` antes.
		if ( isset( $input['q'] ) ) {
			// Cortado al entrar, no al usarse: de acá sale a la cláusula LIKE,
			// a la ficha del filtro y al value del campo.
			$state['q'] = self::clean_search( wp_unslash( $input['q'] ) );
		}

		if ( isset( $input['cat'] ) ) {
			$state['cat'] = self::slugs( $input['cat'] );
		}

		foreach ( array( 'min', 'max' ) as $key ) {
			if ( isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) && '' !== $input[ $key ] ) {
				$value = (float) wc_format_decimal( wp_unslash( $input[ $key ] ) );

				if ( $value > 0 ) {
					$state[ $key ] = $value;
				}
			}
		}

		// Los tramos de precio viajan como una sola opción ('precio=2000-5000')
		// porque sin JavaScript un radio no puede llenar dos campos. Si además
		// vinieron min/max explícitos, esos mandan.
		if ( isset( $input['precio'] ) && is_string( $input['precio'] ) && '' === $state['min'] && '' === $state['max'] ) {
			foreach ( self::price_brackets() as $tramo ) {
				if ( $tramo['key'] !== $input['precio'] ) {
					continue;
				}

				$state['min'] = $tramo['min'] ? (float) $tramo['min'] : '';
				$state['max'] = $tramo['max'] ? (float) $tramo['max'] : '';
				break;
			}
		}

		// Si vienen al revés se dan vuelta, en vez de devolver cero resultados.
		if ( '' !== $state['min'] && '' !== $state['max'] && $state['min'] > $state['max'] ) {
			$swap         = $state['min'];
			$state['min'] = $state['max'];
			$state['max'] = $swap;
		}

		if ( isset( $input['stock'] ) && is_string( $input['stock'] ) && in_array( $input['stock'], array( 'si', 'no' ), true ) ) {
			$state['stock'] = $input['stock'];
		}

		$state['oferta'] = empty( $input['oferta'] ) ? 0 : 1;

		if ( isset( $input['orden'] ) && is_string( $input['orden'] ) && isset( self::sorts()[ $input['orden'] ] ) ) {
			$state['orden'] = $input['orden'];
		}

		if ( isset( $input['pagina'] ) && is_scalar( $input['pagina'] ) ) {
			$state['pagina'] = max( 1, (int) $input['pagina'] );
		}

		return $state;
	}

	/**
	 * ¿Hay algún filtro puesto?
	 *
	 * @param array $state Estado.
	 * @return bool
	 */
	public static function is_filtered( $state ) {
		return '' !== $state['q']
			|| ! empty( $state['cat'] )
			|| '' !== $state['min']
			|| '' !== $state['max']
			|| '' !== $state['stock']
			|| ! empty( $state['oferta'] );
	}

	/**
	 * Arma la dirección que representa un estado de filtros.
	 *
	 * @param array  $state Estado.
	 * @param string $base  Dirección base; por omisión la actual.
	 * @return string
	 */
	public static function url( $state, $base = '' ) {
		$base     = $base ? $base : micat_current_url();
		$defaults = self::defaults();
		$args     = array();

		foreach ( $state as $key => $value ) {
			if ( 'cat' === $key ) {
				$value = implode( ',', (array) $value );

				if ( '' !== $value ) {
					$args['cat'] = $value;
				}
				continue;
			}

			// Lo que está en su valor por omisión no ensucia la dirección.
			if ( (string) $value !== (string) $defaults[ $key ] && '' !== (string) $value ) {
				$args[ $key ] = $value;
			}
		}

		// 'precio' es la forma en que viajan los tramos cuando no hay JavaScript;
		// una vez traducido a min/max no tiene que quedar dando vueltas.
		$base = remove_query_arg( array_merge( array_keys( $defaults ), array( 'precio', 'paged', 'added-to-cart', 'add-to-cart' ) ), $base );

		return $args ? add_query_arg( $args, $base ) : $base;
	}

	/**
	 * Identificadores de producto que pasan los filtros de base de datos.
	 *
	 * Acá van solo el texto y las categorías: el precio, el stock y las ofertas se
	 * resuelven después sobre la tabla de consulta de WooCommerce, que los tiene
	 * todos juntos y evita tres uniones con la tabla de metadatos.
	 *
	 * @param array $state Estado.
	 * @param array $args  Ajustes del widget (categorías permitidas).
	 * @param bool  $skip_cat Si se ignora el filtro de categoría (para contar facetas).
	 * @return array
	 */
	private static function candidate_ids( $state, $args, $skip_cat = false ) {
		$tax = array(
			'relation' => 'AND',
			array(
				'taxonomy' => 'product_visibility',
				'field'    => 'name',
				'terms'    => array( 'exclude-from-catalog' ),
				'operator' => 'NOT IN',
			),
		);

		// "No mostrar los agotados" se resuelve acá y no filtrando después, porque
		// WooCommerce ya marca esos productos con el término de visibilidad
		// 'outofstock'. Así tampoco aparecen en los contadores de las facetas.
		if ( ! empty( $args['ocultar_agotados'] ) ) {
			$tax[0]['terms'][] = 'outofstock';
		}

		if ( ! $skip_cat && ! empty( $state['cat'] ) ) {
			$tax[] = array(
				'taxonomy' => 'product_cat',
				'field'    => 'slug',
				'terms'    => $state['cat'],
				'operator' => 'IN',
			);
		}

		// Las categorías que el widget dejó fuera mandan siempre, estén o no
		// marcadas en los filtros.
		if ( ! empty( $args['incluir'] ) ) {
			$tax[] = array(
				'taxonomy' => 'product_cat',
				'field'    => 'slug',
				'terms'    => $args['incluir'],
				'operator' => 'IN',
			);
		}

		if ( ! empty( $args['excluir'] ) ) {
			$tax[] = array(
				'taxonomy' => 'product_cat',
				'field'    => 'slug',
				'terms'    => $args['excluir'],
				'operator' => 'NOT IN',
			);
		}

		// Cuando el catálogo toma el archivo de una etiqueta, esa etiqueta acota
		// todo: si no, se verían los 700 productos bajo el título de la etiqueta.
		if ( ! empty( $args['etiqueta'] ) ) {
			$tax[] = array(
				'taxonomy' => 'product_tag',
				'field'    => 'slug',
				'terms'    => (array) $args['etiqueta'],
				'operator' => 'IN',
			);
		}

		$query_args = array(
			'post_type'              => 'product',
			'post_status'            => 'publish',
			'posts_per_page'         => self::MAX_IDS,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'tax_query'              => $tax, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			'orderby'                => 'ID',
			'order'                  => 'ASC',
		);

		// La búsqueda de la página manda siempre, igual que 'incluir'; lo que se
		// escriba en el buscador del catálogo acota dentro de ella.
		$fija   = isset( $args['busqueda'] ) ? $args['busqueda'] : '';
		$search = trim( $fija . ' ' . $state['q'] );

		if ( '' !== $search ) {
			$query_args['micat_search'] = $search;
		}

		// Prioridad alta porque FiboSearch reescribe esta cláusula en la prioridad 501,
		// en toda consulta de una página con ?dgwt_wcas=1, y la deja vacía. Con la 10,
		// la búsqueda del encabezado devolvía la tienda entera.
		add_filter( 'posts_search', array( __CLASS__, 'title_search' ), 9999, 2 );
		$query = new WP_Query( $query_args );
		remove_filter( 'posts_search', array( __CLASS__, 'title_search' ), 9999 );

		$ids = $query->posts;

		if ( count( $ids ) >= self::MAX_IDS ) {
			self::$truncated = true;
		}

		return $ids;
	}

	/**
	 * Limpia un texto de búsqueda que llega de afuera.
	 *
	 * @param mixed $raw Texto.
	 * @return string
	 */
	public static function clean_search( $raw ) {
		if ( ! is_scalar( $raw ) ) {
			return '';
		}

		// Se corta ANTES de sanear y otra vez después. `sanitize_text_field()`
		// recorre la cadena entera: con 5 MB en el POST del AJAX, el tope de
		// después no salvaba el trabajo de antes. Cuatro veces el tope deja
		// lugar a las etiquetas y espacios que el saneado va a quitar.
		$raw = mb_substr( (string) $raw, 0, self::MAX_Q * 4 );

		return mb_substr( sanitize_text_field( $raw ), 0, self::MAX_Q );
	}

	/**
	 * Lista de slugs de categoría que llega de afuera (dirección, AJAX, JSON).
	 *
	 * El tope se aplica a la entrada CRUDA, antes de sanear, y otra vez al
	 * final. Hasta la 1.3.0 se saneaba todo y después se cortaba a MAX_CATS:
	 * una cadena `a,a,a,…` de varios MB pasaba millones de veces por
	 * `sanitize_title()` antes del corte. Elementos que no son texto (un
	 * arreglo dentro del arreglo) se descartan: `sanitize_title()` de un
	 * arreglo es un TypeError.
	 *
	 * @param mixed $raw Texto separado por comas o arreglo.
	 * @return string[]
	 */
	public static function slugs( $raw ) {
		$crudo = self::MAX_CATS * 4;

		if ( is_array( $raw ) ) {
			$piezas = array_slice( $raw, 0, $crudo );
		} elseif ( is_scalar( $raw ) ) {
			$piezas = array_slice( explode( ',', substr( (string) $raw, 0, $crudo * 200 ), $crudo + 1 ), 0, $crudo );
		} else {
			return array();
		}

		$out = array();

		foreach ( $piezas as $pieza ) {
			if ( ! is_scalar( $pieza ) ) {
				continue;
			}

			$slug = sanitize_title( substr( (string) $pieza, 0, 200 ) );

			if ( '' !== $slug ) {
				$out[] = $slug;
			}
		}

		// Primero sin repetidas y después el tope, para no gastar el cupo en
		// el mismo slug repetido mil veces.
		return array_slice( array_values( array_unique( $out ) ), 0, self::MAX_CATS );
	}

	/**
	 * Buscador por nombre.
	 *
	 * El buscador de WordPress mira también la descripción, y acá solo un tercio de
	 * los productos tiene, así que buscar "cable" sacaba cosas que apenas lo
	 * mencionaban de paso. Esto exige que el nombre tenga todas las palabras.
	 *
	 * @param string   $search Cláusula original.
	 * @param WP_Query $query  Consulta.
	 * @return string
	 */
	public static function title_search( $search, $query ) {
		global $wpdb;

		$term = $query->get( 'micat_search' );

		if ( ! $term ) {
			return $search;
		}

		$where = '';

		// Una cláusula LIKE por palabra, así que la cuenta se acota.
		foreach ( array_slice( micat_words( $term ), 0, self::MAX_PALABRAS ) as $word ) {
			$like   = '%' . $wpdb->esc_like( $word ) . '%';
			$where .= $wpdb->prepare( " AND {$wpdb->posts}.post_title LIKE %s", $like ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		// Si lo buscado eran solo palabras cortas o números, se busca tal cual.
		if ( '' === $where ) {
			$like  = '%' . $wpdb->esc_like( $term ) . '%';
			$where = $wpdb->prepare( " AND {$wpdb->posts}.post_title LIKE %s", $like ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		return $where;
	}

	/**
	 * Trae precio, stock, oferta y ventas de la tabla de consulta de WooCommerce.
	 *
	 * @param array $ids Identificadores.
	 * @return array id => array.
	 */
	private static function lookup( $ids ) {
		global $wpdb;

		if ( empty( $ids ) ) {
			return array();
		}

		$in = implode( ',', array_map( 'absint', $ids ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			"SELECT product_id, min_price, max_price, onsale, stock_status, total_sales
			FROM {$wpdb->prefix}wc_product_meta_lookup
			WHERE product_id IN ({$in})"
		);
		// phpcs:enable

		$out = array();

		foreach ( $rows as $row ) {
			$out[ (int) $row->product_id ] = array(
				'precio'   => null === $row->min_price ? 0.0 : (float) $row->min_price,
				'max'      => null === $row->max_price ? 0.0 : (float) $row->max_price,
				'oferta'   => (int) $row->onsale,
				'stock'    => $row->stock_status,
				'vendidos' => (int) $row->total_sales,
			);
		}

		return $out;
	}

	/**
	 * Aplica los filtros que se resuelven sobre la tabla de consulta.
	 *
	 * @param array $ids    Identificadores.
	 * @param array $data   Datos de lookup().
	 * @param array $state  Estado.
	 * @param array $omitir Qué filtros saltarse (para contar facetas).
	 * @return array
	 */
	private static function apply( $ids, $data, $state, $omitir = array() ) {
		$out = array();

		foreach ( $ids as $id ) {
			if ( ! isset( $data[ $id ] ) ) {
				continue;
			}

			$row = $data[ $id ];

			if ( ! in_array( 'precio', $omitir, true ) ) {
				if ( '' !== $state['min'] && $row['precio'] < $state['min'] ) {
					continue;
				}

				if ( '' !== $state['max'] && $row['precio'] > $state['max'] ) {
					continue;
				}
			}

			if ( ! in_array( 'stock', $omitir, true ) && '' !== $state['stock'] ) {
				$disponible = 'outofstock' !== $row['stock'];

				if ( ( 'si' === $state['stock'] ) !== $disponible ) {
					continue;
				}
			}

			if ( ! in_array( 'oferta', $omitir, true ) && $state['oferta'] && ! $row['oferta'] ) {
				continue;
			}

			$out[] = $id;
		}

		return $out;
	}

	/**
	 * Ordena los identificadores.
	 *
	 * @param array  $ids   Identificadores.
	 * @param array  $data  Datos de lookup().
	 * @param string $orden Clave de orden.
	 * @return array
	 */
	private static function sort( $ids, $data, $orden ) {
		if ( 'relevancia' === $orden ) {
			return $ids;
		}

		$titles = array();

		if ( 'nombre' === $orden ) {
			// Una consulta para todos los títulos y no una por producto: con
			// `fields => ids` WordPress no dejó los posts en caché, y
			// `get_the_title()` los pedía de a uno (700 consultas por petición
			// anónima con `?orden=nombre`).
			_prime_post_caches( $ids, false, false );

			foreach ( $ids as $id ) {
				$titles[ $id ] = micat_normalize( get_the_title( $id ) );
			}
		}

		usort(
			$ids,
			function ( $a, $b ) use ( $data, $orden, $titles ) {
				switch ( $orden ) {
					case 'precio_asc':
						return $data[ $a ]['precio'] <=> $data[ $b ]['precio'];
					case 'precio_desc':
						return $data[ $b ]['precio'] <=> $data[ $a ]['precio'];
					case 'vendidos':
						return $data[ $b ]['vendidos'] <=> $data[ $a ]['vendidos'];
					case 'nombre':
						return strcmp( $titles[ $a ], $titles[ $b ] );
					case 'nuevos':
					default:
						return $b <=> $a;
				}
			}
		);

		return $ids;
	}

	/**
	 * Cuenta cuántos de estos productos hay en cada categoría.
	 *
	 * Una sola consulta sobre las relaciones de términos, en vez de una por
	 * categoría.
	 *
	 * @param array $ids Identificadores.
	 * @return array term_id => cuántos.
	 */
	private static function count_by_category( $ids ) {
		global $wpdb;

		if ( empty( $ids ) ) {
			return array();
		}

		$in = implode( ',', array_map( 'absint', $ids ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			"SELECT tt.term_id, COUNT(*) AS n
			FROM {$wpdb->term_relationships} tr
			INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
			WHERE tt.taxonomy = 'product_cat' AND tr.object_id IN ({$in})
			GROUP BY tt.term_id"
		);
		// phpcs:enable

		$out = array();

		foreach ( $rows as $row ) {
			$out[ (int) $row->term_id ] = (int) $row->n;
		}

		return $out;
	}

	/**
	 * Corre la consulta completa: productos de la página y contadores de facetas.
	 *
	 * @param array $state Estado de filtros.
	 * @param array $args  Ajustes del widget.
	 * @return array
	 */
	public static function run( $state, $args = array() ) {
		self::$truncated = false;

		$args = wp_parse_args(
			$args,
			array(
				'por_pagina' => 12,
				'incluir'    => array(),
				'excluir'    => array(),
				'etiqueta'   => '',
				'ocultar_agotados' => 0,
			)
		);

		// Con el filtro de categoría puesto y sin él: lo segundo es lo que permite
		// seguir viendo cuántos hay en las otras categorías.
		$con_cat = self::candidate_ids( $state, $args, false );
		$sin_cat = empty( $state['cat'] ) ? $con_cat : self::candidate_ids( $state, $args, true );

		$data = self::lookup( array_unique( array_merge( $con_cat, $sin_cat ) ) );

		$ids = self::apply( $con_cat, $data, $state );
		$ids = self::sort( $ids, $data, $state['orden'] );

		$total      = count( $ids );
		$por_pagina = max( 1, (int) $args['por_pagina'] );
		$paginas    = max( 1, (int) ceil( $total / $por_pagina ) );
		$pagina     = min( max( 1, (int) $state['pagina'] ), $paginas );
		$pagina_ids = array_slice( $ids, ( $pagina - 1 ) * $por_pagina, $por_pagina );

		return array(
			'ids'        => $pagina_ids,
			'total'      => $total,
			'pagina'     => $pagina,
			'paginas'    => $paginas,
			'por_pagina' => $por_pagina,
			'facetas'    => self::facets( $state, $args, $con_cat, $sin_cat, $data ),
			'truncado'   => self::$truncated,
		);
	}

	/**
	 * Contadores de cada faceta.
	 *
	 * Cada una se cuenta ignorando su propio filtro: si no, al marcar "Cargadores"
	 * todas las demás categorías mostrarían cero y no se podría cambiar de opinión
	 * sin limpiar antes.
	 *
	 * @param array $state   Estado.
	 * @param array $args    Ajustes.
	 * @param array $con_cat Identificadores con el filtro de categoría.
	 * @param array $sin_cat Identificadores sin él.
	 * @param array $data    Datos de lookup().
	 * @return array
	 */
	private static function facets( $state, $args, $con_cat, $sin_cat, $data ) {
		// Categorías: se ignora el filtro de categoría, pero no los demás.
		$para_cat = self::apply( $sin_cat, $data, $state );
		$por_term = self::count_by_category( $para_cat );

		$categorias = array();

		foreach ( micat_catalog_categories( $args ) as $term ) {
			$n = isset( $por_term[ $term->term_id ] ) ? $por_term[ $term->term_id ] : 0;

			if ( ! $n && ! in_array( $term->slug, $state['cat'], true ) ) {
				continue;
			}

			$categorias[] = array(
				'slug'   => $term->slug,
				'nombre' => $term->name,
				'n'      => $n,
				'activo' => in_array( $term->slug, $state['cat'], true ),
			);
		}

		// Precio: se ignora el filtro de precio.
		$para_precio = self::apply( $con_cat, $data, $state, array( 'precio' ) );
		$tramos      = array();

		foreach ( self::price_brackets() as $tramo ) {
			$n = 0;

			foreach ( $para_precio as $id ) {
				$p = $data[ $id ]['precio'];

				if ( $p >= $tramo['min'] && ( 0 === $tramo['max'] || $p < $tramo['max'] ) ) {
					$n ++;
				}
			}

			if ( ! $n ) {
				continue;
			}

			// Un tramo está puesto si el min y el max coinciden con los suyos. Se
			// compara como número porque "sin tope" viaja como '' en el estado y
			// como 0 en el tramo.
			$tramo['n']      = $n;
			$tramo['activo'] = ( (float) $state['min'] === (float) $tramo['min'] )
				&& ( (float) $state['max'] === (float) $tramo['max'] );
			$tramos[]        = $tramo;
		}

		// Disponibilidad y ofertas: cada una ignorando la suya.
		$para_stock  = self::apply( $con_cat, $data, $state, array( 'stock' ) );
		$para_oferta = self::apply( $con_cat, $data, $state, array( 'oferta' ) );

		$disponibles = 0;
		$agotados    = 0;

		foreach ( $para_stock as $id ) {
			if ( 'outofstock' === $data[ $id ]['stock'] ) {
				$agotados ++;
			} else {
				$disponibles ++;
			}
		}

		$en_oferta = 0;

		foreach ( $para_oferta as $id ) {
			if ( $data[ $id ]['oferta'] ) {
				$en_oferta ++;
			}
		}

		// El rango real que tiene sentido ofrecer en el deslizador.
		$precios = array();

		foreach ( $para_precio as $id ) {
			$precios[] = $data[ $id ]['precio'];
		}

		return array(
			'categorias' => $categorias,
			'tramos'     => $tramos,
			'stock'      => array(
				'si' => $disponibles,
				'no' => $agotados,
			),
			'oferta'     => $en_oferta,
			'rango'      => array(
				'min' => $precios ? (float) min( $precios ) : 0,
				'max' => $precios ? (float) max( $precios ) : 0,
			),
		);
	}
}
