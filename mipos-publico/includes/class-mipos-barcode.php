<?php
/**
 * Búsqueda de productos por código de barras, SKU o nombre.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resolución de códigos a productos.
 */
class MIPOS_Barcode {

	/**
	 * Busca el ID de producto/variación que tenga exactamente ese código de barras.
	 *
	 * @param string $code    Código.
	 * @param int    $exclude ID a excluir (para validar duplicados).
	 * @return int 0 si no hay coincidencia.
	 */
	public static function find_product_id( $code, $exclude = 0 ) {
		global $wpdb;

		$code = trim( (string) $code );

		if ( '' === $code ) {
			return 0;
		}

		$sql  = "SELECT pm.post_id FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE pm.meta_key = %s
			AND pm.meta_value = %s
			AND p.post_type IN ('product', 'product_variation')
			AND p.post_status NOT IN ('trash', 'auto-draft')"
			. MIPOS_Demo::sql_productos( 'p' );
		$args = array( MIPOS_Product_Fields::BARCODE_KEY, $code );

		if ( $exclude ) {
			$sql   .= ' AND pm.post_id != %d';
			$args[] = (int) $exclude;
		}

		$sql .= ' ORDER BY pm.post_id ASC LIMIT 1';

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $args ) );
	}

	/**
	 * Resuelve un código escaneado a un producto.
	 * Orden: código de barras exacto -> SKU exacto -> ID numérico.
	 *
	 * @param string $code Código.
	 * @return WC_Product|null
	 */
	public static function find_product( $code ) {
		$code = trim( (string) $code );

		if ( '' === $code ) {
			return null;
		}

		$id = self::find_product_id( $code );

		if ( ! $id ) {
			$id = MIPOS_Demo::id_por_sku( $code );
		}

		// Por número, con la misma regla que el código de barras de arriba: ni la
		// papelera ni un borrador automático se venden. `wc_get_product()` no
		// mira el estado, así que hay que mirarlo acá.
		if ( ! $id && ctype_digit( $code ) ) {
			$maybe = wc_get_product( (int) $code );
			if ( $maybe && ! in_array( get_post_status( (int) $code ), array( 'trash', 'auto-draft' ), true ) ) {
				$id = (int) $code;
			}
		}

		if ( ! $id ) {
			return null;
		}

		$product = wc_get_product( $id );

		return $product ? $product : null;
	}

	/**
	 * Búsqueda parcial por código, SKU o nombre, para el buscador del POS.
	 *
	 * @param string $term  Término.
	 * @param int    $limit Máximo de resultados.
	 * @return WC_Product[]
	 */
	public static function search( $term, $limit = 15 ) {
		global $wpdb;

		$term = trim( (string) $term );

		if ( strlen( $term ) < 2 ) {
			return array();
		}

		$like = '%' . $wpdb->esc_like( $term ) . '%';

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key IN (%s, '_sku')
				AND pm.meta_value LIKE %s
				AND p.post_type IN ('product', 'product_variation')
				AND p.post_status IN ( " . MIPOS_Demo::estados_sql() . ' )'
				. MIPOS_Demo::sql_productos( 'p' ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				. ' LIMIT %d',
				MIPOS_Product_Fields::BARCODE_KEY,
				$like,
				$limit
			)
		);

		$ids = array_map( 'intval', (array) $ids );

		if ( count( $ids ) < $limit ) {
			$query = new WP_Query(
				MIPOS_Demo::args_productos(
					array(
						'post_type'      => 'product',
						's'              => $term,
						'post_status'    => 'publish',
						'posts_per_page' => $limit - count( $ids ),
						'fields'         => 'ids',
						'no_found_rows'  => true,
					)
				)
			);

			$ids = array_merge( $ids, array_map( 'intval', $query->posts ) );
		}

		$ids      = array_slice( array_unique( $ids ), 0, $limit );
		$products = array();

		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );

			if ( ! $product || 'variable' === $product->get_type() ) {
				// Los productos variables no se venden directamente: se vende la variación.
				if ( $product && 'variable' === $product->get_type() ) {
					foreach ( $product->get_children() as $child_id ) {
						$child = wc_get_product( $child_id );
						if ( $child && $child->is_purchasable() ) {
							$products[] = $child;
						}
					}
				}
				continue;
			}

			$products[] = $product;
		}

		return array_slice( $products, 0, $limit );
	}

	/**
	 * Convierte un producto al formato que consume el POS.
	 *
	 * @param WC_Product $product Producto.
	 * @return array
	 */
	public static function to_array( $product ) {
		$image_id = $product->get_image_id();

		if ( ! $image_id && $product->get_parent_id() ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( $parent ) {
				$image_id = $parent->get_image_id();
			}
		}

		$image = $image_id ? wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '';

		return array(
			'id'            => $product->get_id(),
			'name'          => wp_strip_all_tags( $product->get_formatted_name() ),
			'sku'           => $product->get_sku(),
			'barcode'       => mipos_get_product_barcode( $product ),
			'price'         => (float) wc_get_price_to_display( $product ),
			'cost'          => mipos_get_product_cost( $product ),
			// El de lista, para la pantalla de compras. Cero si nunca se anotó.
			'list_cost'     => mipos_get_product_list_cost( $product ),
			'manage_stock'  => $product->managing_stock(),
			'stock'         => $product->managing_stock() ? (float) $product->get_stock_quantity() : null,
			'in_stock'      => $product->is_in_stock(),
			'backorders'    => $product->backorders_allowed(),
			'image'         => $image,
			'edit_url'      => get_edit_post_link( $product->get_parent_id() ? $product->get_parent_id() : $product->get_id(), 'raw' ),
		);
	}
}
