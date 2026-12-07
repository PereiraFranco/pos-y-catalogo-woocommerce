<?php
/**
 * Un producto con nombre no se queda con la dirección del borrador automático.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cuida el slug de los productos al guardarlos.
 *
 * WooCommerce titula "AUTO-DRAFT" a todo producto en borrador automático, en
 * cualquier idioma (`WC_Post_Data::wp_insert_post_data()`), y WordPress saca el
 * slug del título cuando el producto sale de borrador. Si se publica antes de
 * tener nombre, o si alguien manda como slug el que sugiere
 * `get_sample_permalink()`, queda `/producto/auto-draft-N/`. Y ahí se queda aunque
 * después se le ponga nombre: un slug que ya existe no se recalcula.
 *
 * El POS no crea productos así; 76 de la tienda nacieron de esa forma en 2025,
 * antes de este plugin. La guardia es para que ningún otro camino vuelva a
 * hacerlo, venga de donde venga.
 */
class MIPOS_Product_Slug {

	/**
	 * Hooks. Prioridad 20 para correr después de WooCommerce, que usa este mismo
	 * filtro para poner el título de arriba.
	 */
	public function __construct() {
		add_filter( 'wp_insert_post_data', array( $this, 'soltar_slug_de_borrador' ), 20 );
	}

	/**
	 * Vacía el slug de borrador para que WordPress lo saque del nombre.
	 *
	 * Vaciarlo basta: si llega vacío a un producto que no es borrador,
	 * `wp_insert_post()` lo arma desde el título y le pone sufijo si hace falta; y
	 * a un borrador se lo deja vacío hasta publicarlo. Si ya estaba publicado,
	 * `wp_check_for_changed_slugs()` anota el viejo en `_wp_old_slug` y la dirección
	 * vieja sigue respondiendo con un 301.
	 *
	 * @param array $data Datos del post, con barras.
	 * @return array
	 */
	public function soltar_slug_de_borrador( $data ) {
		if ( 'product' !== $data['post_type'] || ! preg_match( '/^auto-draft(-\d+)?$/', $data['post_name'] ) ) {
			return $data;
		}

		$nombre = trim( wp_unslash( $data['post_title'] ) );

		// Sin nombre todavía no hay de dónde sacar otro. Al ponérselo se vuelve a
		// pasar por acá.
		if ( '' === $nombre || 'AUTO-DRAFT' === $nombre ) {
			return $data;
		}

		$data['post_name'] = '';

		return $data;
	}
}
