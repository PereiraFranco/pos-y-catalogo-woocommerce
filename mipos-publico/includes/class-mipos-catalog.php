<?php
/**
 * Catálogo: corregir precios, costos, stock y códigos sin entrar producto por
 * producto.
 *
 * Con 517 productos, arreglar un precio en WooCommerce son tres pantallas y dos
 * recargas. Y poner los códigos de barras uno a uno, con casi ninguno cargado,
 * es directamente inviable: hasta ahora el único camino masivo era armar un CSV
 * en Excel e importarlo.
 *
 * Esta pantalla NO reemplaza al editor de WooCommerce ni a la importación por
 * CSV. Es para el producto que tienes en la mano.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lee y guarda las filas del catálogo.
 */
class MIPOS_Catalog {

	/**
	 * Cuántos productos por página.
	 */
	const POR_PAGINA = 50;

	/**
	 * Estados de producto que se listan.
	 *
	 * Los borradores entran: son productos a medio crear que justamente hay que
	 * poder terminar desde acá. Se marcan en la tabla.
	 *
	 * @return array
	 */
	public static function estados() {
		return array( 'publish', 'private', 'draft' );
	}

	/**
	 * Una página del catálogo.
	 *
	 * **Una consulta para las filas, una para el total y una para los padres de
	 * las variaciones.** Nunca un `WC_Product` por fila: cargar el catálogo así
	 * costaba más de 500 consultas y devolvía error 500 en el servidor real
	 * (trampa 7). El molde es el de `MIPOS_Inventory::data()`.
	 *
	 * @param array $args search, sin_codigo, margen, page, per.
	 * @return array rows, total, pages, page.
	 */
	public static function get_page( $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'search'     => '',
				'sin_codigo' => false,
				'margen'     => '',
				'ids'        => array(),
				'page'       => 1,
				'per'        => self::POR_PAGINA,
			)
		);

		$per    = max( 1, (int) $args['per'] );
		$pagina = max( 1, (int) $args['page'] );

		// Las columnas agregadas se filtran con HAVING, no con WHERE: en un
		// WHERE todavía no existen. `post_title` se puede usar ahí porque
		// depende funcionalmente de `p.ID`, que es la clave del GROUP BY.
		$having = array();
		$params = array();

		if ( '' !== trim( (string) $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( trim( $args['search'] ) ) . '%';
			$having[] = '( post_title LIKE %s OR sku LIKE %s OR barcode LIKE %s )';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		if ( $args['sin_codigo'] ) {
			$having[] = "( barcode IS NULL OR barcode = '' )";
		}

		// El filtro de margen, de la lista blanca de `margin_having()`.
		list( $margen_having, $margen_params ) = self::margin_having( (string) $args['margen'] );

		if ( '' !== $margen_having ) {
			$having[] = $margen_having;
			$params   = array_merge( $params, $margen_params );
		}

		$having_sql = $having ? ' HAVING ' . implode( ' AND ', $having ) : '';

		// Los ids vienen de las casillas del listado. Van pegados al SQL como
		// enteros y no como parámetros porque son una lista de largo variable:
		// `absint` de cada uno es la desinfección. Si la lista queda vacía se
		// fuerza que no devuelva nada, porque un `IN ()` es un error de SQL.
		$ids_sql = '';

		if ( array() !== (array) $args['ids'] ) {
			$lista   = implode( ',', array_filter( array_map( 'absint', (array) $args['ids'] ) ) );
			$ids_sql = '' === $lista ? 'AND 1 = 0' : "AND p.ID IN ( {$lista} )";
		}

		$partes = self::sql_parts( $ids_sql );
		$select = $partes['select'];
		$base   = $partes['base'];

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql = $select . ' ' . $base . $having_sql .
			' ORDER BY ' . self::order_by( isset( $args['por'] ) ? $args['por'] : '' ) . ' LIMIT %d OFFSET %d';
		$q   = array_merge( $params, array( $per, ( $pagina - 1 ) * $per ) );

		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $q ) );

		// El total, para el paginador. Va aparte porque `SQL_CALC_FOUND_ROWS`
		// está obsoleto desde MySQL 8.
		$sql_total = 'SELECT COUNT(*) FROM ( ' . $select . ' ' . $base . $having_sql . ' ) t';
		$total     = (int) ( $params
			? $wpdb->get_var( $wpdb->prepare( $sql_total, $params ) )
			: $wpdb->get_var( $sql_total ) );
		// phpcs:enable

		return array(
			'rows'  => self::hidratar( $rows ),
			'total' => $total,
			'pages' => (int) ceil( $total / $per ),
			'page'  => $pagina,
		);
	}

	/**
	 * El costo que de verdad tiene el producto, como SQL.
	 *
	 * El propio, y si no tiene, el del padre: `mipos_get_product_cost()` lo hereda
	 * desde siempre y hasta 1.83.0 esta pantalla no, así que una variación con
	 * costo heredado salía con el costo en blanco. `NULLIF` porque un meta vacío
	 * no es "no hay meta" pero significa lo mismo.
	 *
	 * Sale aparte porque lo usan el SELECT y el ORDER BY, y **no puede ir por el
	 * alias**: `cost + 0` es un alias de agregado dentro de una expresión, que es
	 * la trampa 78.
	 *
	 * @return string
	 */
	private static function costo_sql() {
		return "COALESCE(
					NULLIF( MAX( CASE WHEN m.meta_key = '_mipos_cost' THEN m.meta_value END ), '' ),
					NULLIF( MAX( mp.meta_value ), '' )
				)";
	}

	/**
	 * Las dos mitades de la consulta: qué se pide y de dónde.
	 *
	 * Sale aparte porque la usan `get_page()` y `margin_counts()`. Tener las
	 * expresiones del precio y del costo escritas dos veces es la manera de que
	 * la pantalla y el contador de Reportes digan cifras distintas.
	 *
	 * @param string $ids_sql Filtro de ids, ya desinfectado, o vacío.
	 * @return array select y base.
	 */
	private static function sql_parts( $ids_sql = '' ) {
		global $wpdb;

		$estados = "'" . implode( "','", array_map( 'esc_sql', self::estados() ) ) . "'";

		$costo = self::costo_sql();

		// Solo los productos del visitante en la demo (ver MIPOS_Demo).
		$alcance = MIPOS_Demo::sql_productos( 'p' );

		// Las dos cifras con que se compara, ya como número: los metas de
		// WooCommerce son texto y sin el `+ 0` "9990" se compara antes que
		// "10990".
		$venta_num = "( MAX( CASE WHEN m.meta_key = '_price' THEN m.meta_value END ) + 0 )";
		$costo_num = "( COALESCE( {$costo}, 0 ) + 0 )";
		$hay       = "{$venta_num} > 0 AND {$costo_num} > 0";

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$base = "FROM {$wpdb->posts} p
			LEFT JOIN {$wpdb->postmeta} m
				ON m.post_id = p.ID
				AND m.meta_key IN ( '_manage_stock', '_stock', '_regular_price', '_price', '_mipos_cost', '_mipos_barcode', '_sku', '_mipos_warranty' )
			-- El costo del padre, solo para las variaciones: en un producto simple
			-- `post_parent` es 0 y no calza con nada.
			LEFT JOIN {$wpdb->postmeta} mp
				ON mp.post_id = p.post_parent
				AND mp.meta_key = '_mipos_cost'
			WHERE p.post_type IN ( 'product', 'product_variation' )
				AND p.post_status IN ( {$estados} )
				{$ids_sql}
				{$alcance}
				-- Fuera los padres con variaciones: el precio y el código viven
				-- en cada variación, y el padre solo agregaría una fila vacía.
				AND p.ID NOT IN (
					SELECT DISTINCT post_parent
					FROM {$wpdb->posts}
					WHERE post_type = 'product_variation' AND post_parent > 0
				)
			GROUP BY p.ID";

		// Ojo con el precio: se lee `_regular_price` y **no** `_price`. `_price`
		// es el efectivo (el de oferta si la hay) y guardarlo de vuelta como
		// precio normal borraría la oferta sin avisar.
		$select = "SELECT p.ID, p.post_title AS post_title, p.post_type, p.post_parent, p.post_status,
				MAX( CASE WHEN m.meta_key = '_manage_stock'   THEN m.meta_value END ) AS manage_stock,
				MAX( CASE WHEN m.meta_key = '_stock'          THEN m.meta_value END ) AS stock,
				MAX( CASE WHEN m.meta_key = '_regular_price'  THEN m.meta_value END ) AS price,
				-- El precio que se cobra de verdad: el de oferta si la hay. Es el
				-- que manda para el margen —un producto en oferta bajo el costo es
				-- justo el caso que hay que ver— pero lo que se EDITA en esta
				-- pantalla sigue siendo el normal.
				MAX( CASE WHEN m.meta_key = '_price'          THEN m.meta_value END ) AS venta,
				{$costo} AS cost,
				MAX( CASE WHEN m.meta_key = '_mipos_barcode'  THEN m.meta_value END ) AS barcode,
				MAX( CASE WHEN m.meta_key = '_mipos_warranty' THEN m.meta_value END ) AS warranty,
				MAX( CASE WHEN m.meta_key = '_sku'            THEN m.meta_value END ) AS sku,
				-- El margen, con la misma fórmula que `mipos_calc_margin()`. Lo que
				-- se MUESTRA lo calcula esa función en PHP; esto es para ordenar y
				-- filtrar, así que las dos tienen que dar lo mismo.
				CASE WHEN {$hay}
					THEN ( ( {$venta_num} - {$costo_num} ) / {$venta_num} ) * 100
					ELSE NULL END AS margen,
				-- ¿Se puede calcular? Va como columna aparte para poder ordenar
				-- `margen_hay DESC, margen ASC` con los dos alias **pelados**. Un
				-- alias de agregado dentro de una expresión —lo que sería
				-- `margen IS NULL`— es la trampa 78 y revienta la consulta entera.
				CASE WHEN {$hay} THEN 1 ELSE 0 END AS margen_hay";
		// phpcs:enable

		return array(
			'select' => $select,
			'base'   => $base,
		);
	}

	/**
	 * Los filtros de margen de la pantalla.
	 *
	 * @return array clave => etiqueta.
	 */
	public static function margin_filters() {
		$low = (float) MIPOS_Settings::get( 'low_margin', 15 );

		return array(
			'bajo_costo'  => __( 'Se venden bajo el costo', 'mipos' ),
			'margen_bajo' => sprintf(
				/* translators: porcentaje de margen bajo configurado en Ajustes */
				__( 'Margen bajo (menos de %s%%)', 'mipos' ),
				number_format_i18n( $low, 0 )
			),
			'sin_costo'   => __( 'Sin costo anotado', 'mipos' ),
		);
	}

	/**
	 * El HAVING de cada filtro de margen.
	 *
	 * Los dos alias van pelados, que es lo que MySQL deja hacer con un alias de
	 * agregado. Y el porcentaje va como parámetro, no pegado al SQL.
	 *
	 * @param string $clave Filtro pedido.
	 * @return array sql y parámetros.
	 */
	private static function margin_having( $clave ) {
		switch ( $clave ) {
			case 'bajo_costo':
				// Igual al costo también entra: vender al costo es trabajar gratis.
				return array( 'margen_hay = 1 AND margen <= 0', array() );

			case 'margen_bajo':
				// Los que están bajo el costo NO entran acá. Los dos filtros son
				// disjuntos a propósito: así las dos cifras de Reportes se suman sin
				// contar a nadie dos veces.
				return array(
					'margen_hay = 1 AND margen > 0 AND margen < %f',
					array( (float) MIPOS_Settings::get( 'low_margin', 15 ) ),
				);

			case 'sin_costo':
				return array( 'margen_hay = 0', array() );
		}

		return array( '', array() );
	}

	/**
	 * Cuántos se venden bajo el costo y cuántos con margen bajo.
	 *
	 * **Una consulta para las dos cifras**, y con las mismas expresiones que la
	 * pantalla: si Reportes dice 7 y el Catálogo filtrado muestra 6, el número de
	 * Reportes no sirve para nada.
	 *
	 * @return array bajo, flaco y el porcentaje con que se midió.
	 */
	public static function margin_counts() {
		global $wpdb;

		$low    = (float) MIPOS_Settings::get( 'low_margin', 15 );
		$partes = self::sql_parts();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'SELECT
					COALESCE( SUM( CASE WHEN margen_hay = 1 AND margen <= 0 THEN 1 ELSE 0 END ), 0 ) AS bajo,
					COALESCE( SUM( CASE WHEN margen_hay = 1 AND margen > 0 AND margen < %f THEN 1 ELSE 0 END ), 0 ) AS flaco
				FROM ( ' . $partes['select'] . ' ' . $partes['base'] . ' ) t',
				$low
			)
		);

		return array(
			'bajo'  => $row ? (int) $row->bajo : 0,
			'flaco' => $row ? (int) $row->flaco : 0,
			'low'   => $low,
		);
	}

	/**
	 * Las columnas por las que se puede ordenar el catálogo.
	 *
	 * El código de barras y el estado no entran: el código es un identificador
	 * —ordenarlo no contesta nada— y el estado son dos valores que ya se filtran
	 * arriba de la tabla.
	 *
	 * @return array clave => dirección de la primera vez.
	 */
	public static function sort_columns() {
		return array(
			'nombre'   => 'asc',
			'precio'   => 'desc',
			'costo'    => 'desc',
			// El peor margen primero: la pregunta de esta columna es cuál se está
			// vendiendo mal, no cuál se vende bien.
			'margen'   => 'asc',
			'stock'    => 'asc',
			'garantia' => 'desc',
		);
	}

	/**
	 * El ORDER BY de `columna_direccion`.
	 *
	 * **De la URL nunca sale SQL**: la columna se busca en un mapa y la dirección
	 * sale de una comparación.
	 *
	 * Las cifras van con `+ 0` porque los metas de WooCommerce se guardan como
	 * texto: sin convertirlas, "9990" quedaría antes que "10990" — el 1 va antes
	 * que el 9 en el diccionario.
	 *
	 * Y va la expresión entera en vez del alias del SELECT: MySQL **no deja usar
	 * el alias de un agregado dentro de una expresión** del ORDER BY, y devuelve
	 * "reference to group function". Son constantes nuestras, no entrada de nadie.
	 *
	 * @param string $por columna_direccion.
	 * @return string
	 */
	private static function order_by( $por ) {
		$mapa = array(
			'nombre'   => 'p.post_title',
			'precio'   => "MAX( CASE WHEN m.meta_key = '_regular_price' THEN m.meta_value END ) + 0",
			'costo'    => 'COALESCE( ' . self::costo_sql() . ', 0 ) + 0',
			'stock'    => "MAX( CASE WHEN m.meta_key = '_stock' THEN m.meta_value END ) + 0",
			'garantia' => "MAX( CASE WHEN m.meta_key = '_mipos_warranty' THEN m.meta_value END ) + 0",
		);

		$orden = mipos_parse_sort( $por, self::sort_columns(), 'nombre' );
		$sql   = 'asc' === $orden['dir'] ? 'ASC' : 'DESC';

		// El margen va por su cuenta: los que no tienen costo se van al final en
		// las dos direcciones, porque no son "el peor margen" sino que no se sabe.
		// Los dos alias van pelados a propósito (trampa 78).
		if ( 'margen' === $orden['columna'] ) {
			return 'margen_hay DESC, margen ' . $sql . ', p.post_title ASC';
		}

		$columna = $mapa[ $orden['columna'] ];

		// El nombre de desempate: dos productos con el mismo precio salen siempre
		// en el mismo orden, y así pasar de página no repite ni salta filas.
		return 'p.post_title' === $columna
			? $columna . ' ' . $sql
			: $columna . ' ' . $sql . ', p.post_title ASC';
	}

	/**
	 * Los productos de una lista de ids, para la hoja de etiquetas.
	 *
	 * Es la misma consulta del listado con otro filtro: así el nombre de las
	 * variaciones y el enlace al editor salen ya resueltos, y sigue siendo una
	 * consulta y no una por producto.
	 *
	 * @param array $ids Ids de producto o variación.
	 * @return array
	 */
	public static function por_ids( $ids ) {
		$ids = array_filter( array_map( 'absint', (array) $ids ) );

		if ( ! $ids ) {
			return array();
		}

		$datos = self::get_page(
			array(
				'ids' => $ids,
				'per' => count( $ids ),
			)
		);

		return $datos['rows'];
	}

	/**
	 * Completa el nombre de las variaciones con el del padre.
	 *
	 * Una segunda consulta para todos los padres de la página, no una por
	 * variación.
	 *
	 * @param array $rows Filas crudas.
	 * @return array
	 */
	private static function hidratar( $rows ) {
		global $wpdb;

		$padres = array();
		$ids    = array();

		foreach ( $rows as $row ) {
			if ( 'product_variation' === $row->post_type && $row->post_parent ) {
				$ids[] = (int) $row->post_parent;
			}
		}

		if ( $ids ) {
			$lista = implode( ',', array_map( 'absint', array_unique( $ids ) ) );

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$padres = $wpdb->get_results(
				"SELECT p.ID, p.post_title,
					MAX( CASE WHEN m.meta_key = '_mipos_warranty' THEN m.meta_value END ) AS warranty
				FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_mipos_warranty'
				WHERE p.ID IN ( {$lista} )
				GROUP BY p.ID",
				OBJECT_K
			);
		}

		// El enlace al editor de WooCommerce se saca DESPUÉS de calentar la
		// caché de posts de una vez. `get_edit_post_link()` pide el post si no lo
		// tiene, y eso era una consulta por fila: con 50 productos por página,
		// 50 consultas de más. La trampa 7, colada por la vista esta vez.
		$todos = array();

		foreach ( $rows as $row ) {
			$todos[] = ( 'product_variation' === $row->post_type && $row->post_parent )
				? (int) $row->post_parent
				: (int) $row->ID;
		}

		if ( $todos ) {
			_prime_post_caches( array_unique( $todos ), false, false );
		}

		$out = array();

		foreach ( $rows as $row ) {
			$nombre = trim( (string) $row->post_title );
			$padre  = ( 'product_variation' === $row->post_type && isset( $padres[ $row->post_parent ] ) )
				? $padres[ $row->post_parent ]
				: null;

			// El título de la variación YA trae el del padre ("Cable tipo C - 1
			// metro"): pegarle el padre delante lo duplica. Es la trampa 22, la
			// misma que con `get_formatted_name()`. Solo se usa el del padre
			// cuando la variación no tiene título propio.
			if ( '' === $nombre && $padre ) {
				$nombre = $padre->post_title;
			}

			$controla = 'yes' === $row->manage_stock;

			// Una variación no tiene editor propio: se edita desde su padre, y por
			// eso `get_edit_post_link()` devuelve vacío para ellas.
			$editable = ( 'product_variation' === $row->post_type && $row->post_parent )
				? (int) $row->post_parent
				: (int) $row->ID;

			$out[] = array(
				'editar'   => (string) get_edit_post_link( $editable ),
				'id'       => (int) $row->ID,
				'nombre'   => wp_strip_all_tags( $nombre ),
				'precio'   => '' === $row->price || null === $row->price ? '' : (float) $row->price,
				'venta'    => '' === $row->venta || null === $row->venta ? '' : (float) $row->venta,
				'costo'    => '' === $row->cost || null === $row->cost ? '' : (float) $row->cost,
				'stock'    => $controla ? (float) $row->stock : null,
				'controla' => $controla,
				'codigo'   => (string) $row->barcode,
				// La variación hereda la garantía del padre, como el costo.
				'garantia' => ( '' === $row->warranty || null === $row->warranty )
					? ( $padre && isset( $padre->warranty ) ? (int) $padre->warranty : 0 )
					: (int) $row->warranty,
				'sku'      => (string) $row->sku,
				'borrador' => 'draft' === $row->post_status,
				'variacion' => 'product_variation' === $row->post_type,
			);
		}

		return $out;
	}

	/**
	 * Guarda los campos que vengan de una fila.
	 *
	 * **Solo toca lo que se manda**: guardar el código en el modo rápido no
	 * puede pisar el precio de paso.
	 *
	 * Se escribe por la API de WooCommerce y no en `postmeta` a mano: al
	 * guardar, WooCommerce recalcula `_price` a partir del precio normal y del
	 * de oferta. Escribiendo el meta directo, el POS seguiría cobrando el
	 * precio viejo y nadie entendería por qué.
	 *
	 * @param int   $id     Producto o variación.
	 * @param array $campos precio, costo, stock, codigo, garantia.
	 * @return array|WP_Error Los valores como quedaron.
	 */
	public static function update( $id, $campos ) {
		$id      = (int) $id;
		$product = $id ? wc_get_product( $id ) : null;

		if ( ! $product ) {
			return new WP_Error( 'mipos_no_product', __( 'Ese producto ya no existe.', 'mipos' ) );
		}

		if ( array_key_exists( 'codigo', $campos ) ) {
			$codigo = sanitize_text_field( (string) $campos['codigo'] );

			if ( '' !== $codigo ) {
				$otro = MIPOS_Barcode::find_product_id( $codigo, $id );

				if ( $otro ) {
					return new WP_Error(
						'mipos_dup_barcode',
						sprintf(
							/* translators: nombre del producto que ya tiene el código */
							__( 'Ese código ya lo tiene "%s".', 'mipos' ),
							get_the_title( $otro )
						)
					);
				}
			}

			$product->update_meta_data( MIPOS_Product_Fields::BARCODE_KEY, $codigo );
		}

		if ( array_key_exists( 'precio', $campos ) ) {
			$precio = wc_format_decimal( $campos['precio'] );

			if ( '' === $precio ) {
				return new WP_Error( 'mipos_no_price', __( 'Sin precio no se puede cobrar en el POS.', 'mipos' ) );
			}

			// **Nunca negativo.** `wc_format_decimal()` no mira el signo, y el
			// `min="0"` del campo es del navegador: el guardado hace `fetch` sin
			// `checkValidity()`, así que no llega a evaluarse. Un precio en -500
			// no es un producto raro: es una venta con total -500 en el corte de
			// caja y en Reportes.
			if ( (float) $precio < 0 ) {
				return new WP_Error( 'mipos_precio_negativo', __( 'El precio no puede ser negativo.', 'mipos' ) );
			}

			$product->set_regular_price( $precio );
		}

		if ( array_key_exists( 'costo', $campos ) ) {
			$costo = wc_format_decimal( $campos['costo'] );

			if ( '' !== $costo && (float) $costo < 0 ) {
				return new WP_Error( 'mipos_costo_negativo', __( 'El costo no puede ser negativo.', 'mipos' ) );
			}

			$product->update_meta_data( MIPOS_Product_Fields::COST_KEY, '' === $costo ? '' : $costo );
		}

		if ( array_key_exists( 'garantia', $campos ) ) {
			$meses = max( 0, (int) $campos['garantia'] );

			// Vacío y cero son lo mismo: sin garantía. Se guarda vacío para no
			// llenar la base de ceros que no dicen nada.
			$product->update_meta_data( MIPOS_Product_Fields::WARRANTY_KEY, $meses > 0 ? $meses : '' );
		}

		// El stock solo se toca donde de verdad se lleva. En un producto sin
		// control, escribir una cantidad no significa nada y además lo
		// encendería sin que nadie lo pidiera.
		if ( array_key_exists( 'stock', $campos ) && $product->managing_stock() ) {
			$product->set_stock_quantity( wc_stock_amount( $campos['stock'] ) );
		}

		$product->save();

		$fresco = wc_get_product( $id );

		return array(
			'id'       => $id,
			'precio'   => $fresco->get_regular_price(),
			'costo'    => (string) $fresco->get_meta( MIPOS_Product_Fields::COST_KEY ),
			'stock'    => $fresco->managing_stock() ? $fresco->get_stock_quantity() : null,
			'controla' => $fresco->managing_stock(),
			'codigo'   => (string) $fresco->get_meta( MIPOS_Product_Fields::BARCODE_KEY ),
			'garantia' => (int) $fresco->get_meta( MIPOS_Product_Fields::WARRANTY_KEY ),
		);
	}

	/**
	 * Cuántos productos no tienen código todavía.
	 *
	 * @return int
	 */
	public static function sin_codigo_count() {
		$datos = self::get_page(
			array(
				'sin_codigo' => true,
				'per'        => 1,
			)
		);

		return $datos['total'];
	}
}
