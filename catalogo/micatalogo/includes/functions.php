<?php
/**
 * Funciones de ayuda.
 *
 * @package MiCatalogo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Precio en texto plano, con el formato de la tienda.
 *
 * @param float $amount Monto.
 * @return string
 */
function micat_price( $amount ) {
	return trim( wp_strip_all_tags( html_entity_decode( wc_price( (float) $amount ) ) ) );
}

/**
 * Normaliza un texto para comparar: sin tildes, en minúsculas y sin signos.
 *
 * Se usa tanto en el buscador como en el categorizador, así que vive acá para que
 * los dos entiendan lo mismo por "parecido".
 *
 * @param string $text Texto.
 * @return string
 */
function micat_normalize( $text ) {
	$text = (string) $text;
	$text = remove_accents( $text );
	$text = strtolower( $text );
	$text = preg_replace( '/[^a-z0-9ñ ]+/u', ' ', $text );

	return trim( preg_replace( '/\s+/', ' ', $text ) );
}

/**
 * Parte un texto en palabras útiles, dejando fuera las que no distinguen nada.
 *
 * @param string $text Texto.
 * @return array
 */
function micat_words( $text ) {
	$stop = array(
		'de', 'del', 'la', 'el', 'los', 'las', 'con', 'y', 'para', 'en', 'a', 'un',
		'una', 'por', 'sin', 'al', 'o', 'su', 'mas', 'tipo',
	);

	$words = array();

	foreach ( explode( ' ', micat_normalize( $text ) ) as $word ) {
		// Las de una letra y los números sueltos no ayudan a reconocer nada;
		// "12v" o "3x3" sí, porque llevan letra.
		if ( strlen( $word ) < 3 || in_array( $word, $stop, true ) || ctype_digit( $word ) ) {
			continue;
		}

		$words[] = $word;
	}

	return $words;
}

/**
 * La dirección de la página actual, sin los parámetros de los filtros.
 *
 * No se usa add_query_arg( null, null ) porque en las peticiones AJAX apunta a
 * admin-ajax.php, y lo que se necesita es la página donde está el catálogo.
 *
 * @return string
 */
function micat_current_url() {
	if ( wp_doing_ajax() && ! empty( $_POST['url'] ) && is_string( $_POST['url'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		$url = esc_url_raw( wp_unslash( $_POST['url'] ) ); // phpcs:ignore WordPress.Security.NonceVerification

		// Solo direcciones de este sitio: la dirección vuelve al HTML. Se
		// compara el host y no el prefijo, porque "https://sitio.cl.otro.com"
		// empieza con "https://sitio.cl" y pasaba el strpos().
		if ( wp_parse_url( $url, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			return micat_sin_pagina( $url );
		}
	}

	// El esquema y el host salen de `home_url()` y la ruta de `REQUEST_URI`,
	// que ya trae la subcarpeta. Antes se pasaba REQUEST_URI entero a
	// `home_url()`, y con el sitio en `/demo` quedaba `/demo/demo/...`: el
	// formulario, las fichas, la paginación y el carrito apuntaban a una
	// página que no existe. El host NO sale de la cabecera Host, que la
	// escribe el visitante y esta dirección vuelve al HTML.
	$casa = wp_parse_url( home_url() );
	$base = ( isset( $casa['scheme'] ) ? $casa['scheme'] : 'http' ) . '://' . ( isset( $casa['host'] ) ? $casa['host'] : '' )
		. ( isset( $casa['port'] ) ? ':' . $casa['port'] : '' );
	$ruta = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

	return micat_sin_pagina( esc_url_raw( $base . '/' . ltrim( (string) $ruta, '/' ) ) );
}

/**
 * Le saca a una dirección la página de WordPress.
 *
 * Los enlaces viejos de la tienda traen la página en la dirección
 * (/categoria/x/page/2/), pero el catálogo la lleva en 'pagina'. Si quedara en la
 * base, pasar a la página 3 daría /categoria/x/page/2/?pagina=3.
 *
 * @param string $url Dirección.
 * @return string
 */
function micat_sin_pagina( $url ) {
	return preg_replace( '#/page/\d+/?(?=\?|$)#', '/', $url );
}

/**
 * Categorías de producto que el catálogo puede ofrecer como filtro.
 *
 * @param array $args 'incluir' y 'excluir' por slug, y 'vacias' para traer
 *                    también las que no tienen productos (el panel las necesita).
 * @return array Términos.
 */
function micat_catalog_categories( $args = array() ) {
	$query = array(
		'taxonomy'   => 'product_cat',
		// Para quien compra, una categoría vacía es una puerta a una pieza sin
		// nada. En el panel es lo contrario: una categoría recién creada tiene
		// que poder recibir productos, así que ahí se piden también las vacías.
		'hide_empty' => empty( $args['vacias'] ),
		'orderby'    => 'name',
		'order'      => 'ASC',
	);

	if ( ! empty( $args['incluir'] ) ) {
		$query['slug'] = (array) $args['incluir'];
	}

	if ( ! empty( $args['excluir'] ) ) {
		$fuera = array();

		foreach ( (array) $args['excluir'] as $slug ) {
			$term = get_term_by( 'slug', $slug, 'product_cat' );

			if ( $term ) {
				$fuera[] = $term->term_id;
			}
		}

		if ( $fuera ) {
			$query['exclude'] = $fuera;
		}
	}

	$terms = get_terms( $query );

	if ( is_wp_error( $terms ) ) {
		return array();
	}

	// "Sin categorizar" no le dice nada a quien compra.
	$sin = (int) get_option( 'default_product_cat' );

	return array_values(
		array_filter(
			$terms,
			function ( $term ) use ( $sin ) {
				return $term->term_id !== $sin;
			}
		)
	);
}

/**
 * Convierte una lista escrita a mano ("camaras, pilas") en slugs.
 *
 * @param string $text Texto.
 * @return array
 */
function micat_slug_list( $text ) {
	$out = array();

	foreach ( explode( ',', (string) $text ) as $piece ) {
		$piece = trim( $piece );

		if ( '' === $piece ) {
			continue;
		}

		// Acepta tanto el slug como el nombre visible de la categoría.
		$term = get_term_by( 'slug', sanitize_title( $piece ), 'product_cat' );

		if ( ! $term ) {
			$term = get_term_by( 'name', $piece, 'product_cat' );
		}

		if ( $term ) {
			$out[] = $term->slug;
		}
	}

	return array_values( array_unique( $out ) );
}
