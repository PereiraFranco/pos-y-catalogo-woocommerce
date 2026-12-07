<?php
/**
 * La ficha de producto con el estilo del catálogo.
 *
 * @package MiCatalogo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Agrega a la ficha nativa de WooCommerce lo que no trae de por sí.
 *
 * La ficha sigue siendo la de WooCommerce: variaciones, avisos del carrito, galería,
 * pestañas y datos estructurados son suyos, y lo que otros plugins cuelgan de esos
 * ganchos sigue funcionando. Acá solo se cambian las tarjetas de abajo y se suma el
 * compartir; el aspecto lo pone ficha.css.
 */
class MICAT_Ficha {

	const COOKIE = 'micat_vistos';

	/**
	 * Cuántos productos recuerda la cookie.
	 */
	const MAX_VISTOS = 8;

	/**
	 * Cuántas tarjetas lleva cada sección.
	 */
	const TARJETAS = 5;

	/**
	 * Engancha.
	 */
	public function __construct() {
		// Antes de que salga cualquier cosa: una cookie va en las cabeceras.
		add_action( 'template_redirect', array( $this, 'remember' ), 20 );
	}

	/**
	 * Anota el producto que se está viendo.
	 */
	public function remember() {
		if ( 'producto' !== MICAT_Takeover::page_type() ) {
			return;
		}

		$vistos = array_merge( array( (int) get_queried_object_id() ), self::seen() );
		$vistos = array_slice( array_values( array_unique( $vistos ) ), 0, self::MAX_VISTOS );

		wc_setcookie( self::COOKIE, implode( '|', $vistos ), time() + 30 * DAY_IN_SECONDS, is_ssl(), true );
	}

	/**
	 * Los productos vistos, del más reciente al más viejo.
	 *
	 * La cookie la controla quien visita, así que puede traer cualquier cosa: solo
	 * se aceptan números y hasta el tope.
	 *
	 * @return array
	 */
	public static function seen() {
		$raw = isset( $_COOKIE[ self::COOKIE ] ) ? wp_unslash( $_COOKIE[ self::COOKIE ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}

		$ids = array_slice( explode( '|', $raw ), 0, self::MAX_VISTOS );

		return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	}

	/**
	 * Prepara los ganchos. Se llama solo si el plugin va a dibujar la ficha.
	 */
	public static function setup() {
		remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_upsell_display', 15 );
		remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_related_products', 20 );

		add_action( 'woocommerce_after_single_product_summary', array( __CLASS__, 'sections' ), 20 );
		add_action( 'woocommerce_share', array( __CLASS__, 'share' ) );

		// Las etiquetas de la tienda son internas, como «destacados»: relacionar por
		// etiqueta ofrecería un cable al lado de una cámara.
		add_filter( 'woocommerce_product_related_posts_relate_by_tag', '__return_false' );
	}

	/**
	 * Los enlaces para compartir.
	 *
	 * Son enlaces simples y no un paquete de botones: no cargan nada de terceros.
	 */
	public static function share() {
		$url    = get_permalink();
		$titulo = get_the_title();

		$enlaces = array(
			'WhatsApp' => 'https://wa.me/?text=' . rawurlencode( $titulo . ' ' . $url ),
			'Facebook' => 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode( $url ),
			__( 'Correo', 'micatalogo' ) => 'mailto:?subject=' . rawurlencode( $titulo ) . '&body=' . rawurlencode( $url ),
		);

		echo '<div class="micat-compartir"><span>' . esc_html__( 'Compartir:', 'micatalogo' ) . '</span>';

		foreach ( $enlaces as $nombre => $enlace ) {
			echo '<a href="' . esc_url( $enlace, array( 'https', 'mailto' ) ) . '" target="_blank" rel="noopener nofollow">' . esc_html( $nombre ) . '</a>';
		}

		echo '</div>';
	}

	/**
	 * Las tarjetas de abajo de la ficha.
	 */
	public static function sections() {
		global $product;

		if ( ! $product instanceof WC_Product ) {
			return;
		}

		$id = $product->get_id();

		// Se piden de más porque después se sacan los agotados: ofrecer algo que no
		// se puede comprar no ayuda a nadie.
		$relacionados = array_merge(
			$product->get_upsell_ids(),
			wc_get_related_products( $id, self::TARJETAS * 3 )
		);

		self::section( __( 'Productos relacionados', 'micatalogo' ), $relacionados, $id, true );
		self::section( __( 'Productos vistos recientemente', 'micatalogo' ), self::seen(), $id, false );
	}

	/**
	 * Una sección de tarjetas. Si no queda ninguna, no se dibuja.
	 *
	 * @param string $titulo           Título.
	 * @param array  $ids              Productos.
	 * @param int    $actual           El producto de la ficha, que nunca se ofrece.
	 * @param bool   $solo_disponibles Si se sacan los agotados.
	 */
	private static function section( $titulo, $ids, $actual, $solo_disponibles ) {
		$args     = MICAT_Render::args();
		$tarjetas = '';
		$cuantas  = 0;

		foreach ( array_unique( array_map( 'absint', $ids ) ) as $id ) {
			if ( $id === (int) $actual || $cuantas >= self::TARJETAS ) {
				continue;
			}

			$candidato = wc_get_product( $id );

			if ( ! $candidato || ! $candidato->is_visible() ) {
				continue;
			}

			if ( $solo_disponibles && ! $candidato->is_in_stock() ) {
				continue;
			}

			$tarjetas .= MICAT_Render::card( $id, $args );
			++$cuantas;
		}

		if ( ! $cuantas ) {
			return;
		}

		echo '<section class="micat-ficha-seccion">';
		echo '<h2>' . esc_html( $titulo ) . '</h2>';
		echo '<div class="micat-grid">' . $tarjetas . '</div>'; // phpcs:ignore WordPress.Security.EscapingOutput
		echo '</section>';
	}
}
