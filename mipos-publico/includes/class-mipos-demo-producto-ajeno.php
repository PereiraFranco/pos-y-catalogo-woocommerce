<?php
/**
 * Producto ajeno de la demo.
 *
 * Va en su propio archivo y se carga recién en `plugins_loaded`: extiende una
 * clase de WooCommerce, y este plugin se carga antes que WooCommerce (orden
 * alfabético), así que declararla al incluir el resto daría un error fatal.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Clase que nombra `MIPOS_Demo::filtrar_clase_producto()` para un producto
 * ajeno: lanzar en el constructor es lo que hace que `wc_get_product()`
 * devuelva false.
 */
class MIPOS_Demo_Producto_Ajeno extends WC_Product_Simple {

	/**
	 * Nunca se construye.
	 *
	 * @param mixed $product Producto.
	 * @throws Exception Siempre.
	 */
	public function __construct( $product = 0 ) { // phpcs:ignore Generic.CodeAnalysis.UselessOverridingMethod
		throw new Exception( 'mipos_demo_producto_ajeno' );
	}
}
