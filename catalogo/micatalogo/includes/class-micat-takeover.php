<?php
/**
 * Usar el estilo del catálogo en las páginas de la tienda.
 *
 * @package MiCatalogo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pone las plantillas del plugin en categorías, búsqueda y ficha de producto.
 *
 * Cada una tiene su interruptor y todos vienen apagados: apagar uno devuelve esa
 * página a la plantilla que tenía, porque acá no se borra ni se edita nada.
 */
class MICAT_Takeover {

	/**
	 * Prioridad en 'template_include'.
	 *
	 * Tiene que correr después de los constructores que usa la tienda: Royal Addons
	 * entra en la 12 y Magical Products Display en la 997 y la 998. Por eso esto no
	 * se cuelga de los ganchos de WooCommerce: Magical Products Display les hace
	 * remove_all_actions(), y el catálogo que colgaba de
	 * 'woocommerce_no_products_found' nunca llegaba a dibujarse.
	 */
	const PRIORIDAD = 9999;

	/**
	 * Engancha.
	 */
	public function __construct() {
		add_filter( 'template_include', array( $this, 'template' ), self::PRIORIDAD );
	}

	/**
	 * Si los interruptores se pueden usar con el tema que está puesto.
	 *
	 * Las plantillas llaman a get_header() y get_footer(), que un tema de bloques
	 * no tiene. Antes que dejar una página rota, no se toca nada y se avisa en
	 * Ajustes.
	 *
	 * @return bool
	 */
	public static function supported() {
		return ! function_exists( 'wp_is_block_theme' ) || ! wp_is_block_theme();
	}

	/**
	 * Qué página del plugin corresponde a la que se está viendo.
	 *
	 * Usa los condicionales de WordPress, así que vale desde 'wp' en adelante.
	 *
	 * @return string 'archivo', 'busqueda', 'producto' o vacío.
	 */
	public static function page_type() {
		if ( is_admin() || ! function_exists( 'is_shop' ) || ! self::supported() ) {
			return '';
		}

		// El editor de Elementor necesita su propia plantilla para poder dibujar.
		if ( isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return '';
		}

		// Va primero porque una búsqueda de productos también es el archivo de
		// productos. Una búsqueda general del sitio no se toca.
		if ( is_search() ) {
			return MICAT_Settings::get( 'takeover_busqueda' ) && is_post_type_archive( 'product' ) ? 'busqueda' : '';
		}

		if ( is_singular( 'product' ) ) {
			return MICAT_Settings::get( 'takeover_producto' ) ? 'producto' : '';
		}

		if ( MICAT_Settings::get( 'takeover' ) && ( is_shop() || is_tax( 'product_cat' ) || is_tax( 'product_tag' ) ) ) {
			return 'archivo';
		}

		return '';
	}

	/**
	 * Si el plugin está dibujando la página que se está viendo.
	 *
	 * @return bool
	 */
	public static function active() {
		return '' !== self::page_type();
	}

	/**
	 * Cambia la plantilla por la del plugin, si corresponde.
	 *
	 * La consulta principal no se toca: así Rank Math y FiboSearch siguen viendo los
	 * datos de verdad de la página.
	 *
	 * @param string $template Plantilla que eligió WordPress.
	 * @return string
	 */
	public function template( $template ) {
		switch ( self::page_type() ) {
			case 'producto':
				MICAT_Ficha::setup();
				return MICAT_PATH . 'templates/producto.php';

			case 'archivo':
			case 'busqueda':
				return MICAT_PATH . 'templates/archivo.php';
		}

		return $template;
	}

	/**
	 * Lo que se buscó.
	 *
	 * @return string
	 */
	private static function search_term() {
		return MICAT_Query::clean_search( get_search_query( false ) );
	}

	/**
	 * El título de la página.
	 *
	 * @return string Sin escapar.
	 */
	public static function title() {
		if ( is_search() ) {
			/* translators: %s: lo que se buscó */
			return sprintf( __( 'Resultados de búsqueda: “%s”', 'micatalogo' ), self::search_term() );
		}

		if ( is_tax() ) {
			return single_term_title( '', false );
		}

		$tienda = wc_get_page_id( 'shop' );
		$titulo = $tienda > 0 ? get_the_title( $tienda ) : '';

		return '' !== $titulo ? $titulo : __( 'Productos', 'micatalogo' );
	}

	/**
	 * Dibuja el catálogo, acotado a lo que la dirección pide.
	 *
	 * Así los enlaces del menú que ya existen siguen llevando a donde llevaban.
	 *
	 * @return string
	 */
	public static function catalog() {
		$args  = array( 'id' => 'micat-tienda' );
		$input = $_GET; // phpcs:ignore WordPress.Security.NonceVerification
		$paged = (int) get_query_var( 'paged' );

		// Los enlaces viejos, como /categoria/x/page/2/, tienen que seguir cayendo en
		// la misma página.
		if ( $paged > 1 && empty( $input['pagina'] ) ) {
			$input['pagina'] = $paged;
		}

		$termino    = get_queried_object();
		$en_termino = $termino instanceof WP_Term;

		if ( $en_termino && 'product_cat' === $termino->taxonomy ) {
			// La categoría de la dirección se fija en 'incluir' y no en el estado:
			// así manda siempre y no se puede desmarcar para salirse de ella.
			$args['incluir']     = array( $termino->slug );
			$args['mostrar_cat'] = 0;
		}

		if ( $en_termino && 'product_tag' === $termino->taxonomy ) {
			$args['etiqueta'] = $termino->slug;
		}

		if ( is_search() ) {
			// Lo mismo con la búsqueda: los filtros acotan dentro de ella y «Limpiar»
			// no la borra. El buscador del catálogo se oculta porque el del encabezado
			// ya está a la vista.
			$args['busqueda']       = self::search_term();
			$args['mostrar_buscar'] = 0;
		}

		$state = MICAT_Query::parse( $input, MICAT_Settings::get( 'orden' ) );

		return MICAT_Render::catalog( $state, $args );
	}
}
