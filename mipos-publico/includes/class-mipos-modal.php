<?php
/**
 * Abre cualquier pantalla del POS dentro de una ventana emergente.
 *
 * La ventana es un iframe que carga la misma página de administración con
 * ?mipos_modal=1. Así no hay pantallas duplicadas: la misma vista sirve para
 * el popup y para la página completa.
 *
 * La página se arma por el camino normal de WordPress y solo se le esconde el
 * marco (menú, barra superior, pie). Antes se interceptaba la petición en
 * admin_init para dibujarla a mano, pero eso corre antes de que WordPress cree
 * la pantalla actual: get_current_screen() devolvía null, y cualquier plugin
 * que la leyera durante admin_enqueue_scripts reventaba dentro del iframe.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renderizado en modo ventana.
 */
class MIPOS_Modal {

	/**
	 * Pantallas de administración.
	 *
	 * @var MIPOS_Admin
	 */
	private $admin;

	/**
	 * Ventana de alta rápida de productos.
	 *
	 * @var MIPOS_Quick_Add
	 */
	private $quick;

	/**
	 * Páginas que se pueden abrir en ventana.
	 *
	 * @return array Slug => título.
	 */
	public static function views() {
		return array(
			'mipos'           => __( 'Punto de venta', 'mipos' ),
			'mipos-ventas'    => __( 'Ventas', 'mipos' ),
			'mipos-clientes'  => __( 'Clientes y fiados', 'mipos' ),
			'mipos-abonos'    => __( 'Abonos', 'mipos' ),
			'mipos-reportes'  => __( 'Reportes', 'mipos' ),
			'mipos-productos' => __( 'Productos vendidos', 'mipos' ),
			'mipos-catalogo'  => __( 'Catálogo', 'mipos' ),
			'mipos-gastos'    => __( 'Gastos', 'mipos' ),
			'mipos-compras'   => __( 'Compras Productos', 'mipos' ),
			'mipos-cotizaciones' => __( 'Cotizaciones', 'mipos' ),
			'mipos-historico' => __( 'Histórico', 'mipos' ),
			'mipos-importar'  => __( 'Importar datos', 'mipos' ),
			'mipos-ajustes'   => __( 'Ajustes', 'mipos' ),
		);
	}

	/**
	 * Método de MIPOS_Admin que dibuja cada pantalla.
	 *
	 * @return array Slug => método.
	 */
	private static function renderers() {
		return array(
			'mipos'           => 'render_pos',
			'mipos-ventas'    => 'render_sales',
			'mipos-clientes'  => 'render_customers',
			'mipos-abonos'    => 'render_payments',
			'mipos-reportes'  => 'render_reports',
			'mipos-productos' => 'render_products',
			'mipos-catalogo'  => 'render_catalog',
			'mipos-gastos'    => 'render_expenses',
			'mipos-compras'   => 'render_purchases',
			'mipos-cotizaciones' => 'render_quotes',
			'mipos-historico' => 'render_history',
			'mipos-importar'  => 'render_import',
			'mipos-ajustes'   => 'render_settings',
		);
	}

	/**
	 * Hooks.
	 *
	 * @param MIPOS_Admin     $admin Pantallas de administración.
	 * @param MIPOS_Quick_Add $quick Ventana de alta rápida.
	 */
	public function __construct( $admin, $quick ) {
		$this->admin = $admin;
		$this->quick = $quick;

		add_action( 'admin_init', array( $this, 'setup' ) );
	}

	/**
	 * ¿Estamos dentro de la ventana?
	 *
	 * @return bool
	 */
	public static function is_modal() {
		return ! empty( $_REQUEST['mipos_modal'] ); // phpcs:ignore WordPress.Security.NonceVerification
	}

	/**
	 * URL de una pantalla del POS, respetando el modo ventana.
	 *
	 * @param string $page Slug de la página.
	 * @param array  $args Parámetros extra.
	 * @return string
	 */
	public static function url( $page, $args = array() ) {
		$args['page'] = $page;

		if ( self::is_modal() ) {
			$args['mipos_modal'] = 1;
		}

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Campo oculto para que los formularios no se salgan de la ventana.
	 */
	public static function form_field() {
		if ( self::is_modal() ) {
			echo '<input type="hidden" name="mipos_modal" value="1">';
		}
	}

	/**
	 * Deja la pantalla en modo ventana: sin barra superior, sin menú y sin pie.
	 */
	public function setup() {
		if ( ! self::is_modal() ) {
			return;
		}

		$page      = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$views     = self::views();
		$renderers = self::renderers();

		if ( ! isset( $views[ $page ], $renderers[ $page ] ) ) {
			return;
		}

		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para ver esta pantalla.', 'mipos' ) );
		}

		$this->render( $page, $views[ $page ], $renderers[ $page ] );
	}

	/**
	 * Estilos del panel que sí necesitan nuestras pantallas.
	 *
	 * Se piden por nombre en vez de cargar el paquete completo del panel: así
	 * la ventana trae lo justo y no arrastra nada de otros plugins.
	 *
	 * @return array
	 */
	private static function core_styles() {
		return apply_filters( 'mipos_modal_styles', array( 'dashicons', 'common', 'forms', 'buttons', 'list-tables' ) );
	}

	/**
	 * Los archivos del plugin que quedaron encolados para esta pantalla.
	 *
	 * Antes esta lista estaba escrita a mano (`array( 'mipos', 'mipos-quick' )`)
	 * y **cada archivo nuevo se quedaba fuera de la ventana sin que nadie lo
	 * notara**: la pantalla se veía igual pero sin su JavaScript, así que el
	 * vuelto del abono y el selector de productos de la compra no funcionaban
	 * dentro de la ventana. Preguntando por la cola se acaba el problema para
	 * todo lo que venga.
	 *
	 * Sigue imprimiéndose solo lo nuestro: de eso se trata que la ventana arme
	 * su propia página.
	 *
	 * @param WP_Scripts|WP_Styles $registro Cola de scripts o de estilos.
	 * @return array Handles.
	 */
	private static function own_handles( $registro ) {
		$nuestros = array();

		foreach ( (array) $registro->queue as $handle ) {
			if ( 'mipos' === $handle || 0 === strpos( $handle, 'mipos-' ) ) {
				$nuestros[] = $handle;
			}
		}

		return $nuestros;
	}

	/**
	 * Dibuja la ventana como una página propia y termina la petición.
	 *
	 * A diferencia de esconder el panel con CSS, acá no se ejecuta el ciclo
	 * normal del área de administración: no corren admin_head, admin_notices ni
	 * admin_footer, así que ningún otro plugin puede escribir dentro de la
	 * ventana. Lo que se ve es solo la vista del POS.
	 *
	 * @param string $page     Slug de la pantalla.
	 * @param string $title    Título de la ventana.
	 * @param string $renderer Método de MIPOS_Admin que la dibuja.
	 */
	private function render( $page, $title, $renderer ) {
		nocache_headers();

		// Deja los assets encolados, pero sin imprimir nada más que los nuestros.
		MIPOS_Admin::enqueue( $page );
		$this->quick->assets();

		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo esc_html( $title ); ?></title>
	<?php
	wp_print_styles( self::core_styles() );
	wp_print_styles( self::own_handles( wp_styles() ) );
	?>
	<style>
		html, body { background: #f6f7f7; margin: 0; padding: 0; }
		body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif; font-size: 13px; line-height: 1.4em; color: #3c434a; }
		.mipos-frame { padding: 16px 20px 40px; }
		.mipos-frame .wrap { margin: 0; padding: 0; max-width: none; }
		.mipos-frame h1:first-child { margin-top: 0; }
	</style>
</head>
<body class="wp-admin wp-core-ui mipos-frame-body">
	<div class="mipos-frame">
		<?php call_user_func( array( $this->admin, $renderer ) ); ?>
	</div>
	<?php
	$this->quick->modal();
	$this->frame_script();
	wp_print_scripts( self::own_handles( wp_scripts() ) );
	?>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Mantiene la navegación dentro de la ventana y saca fuera lo que no es del POS.
	 */
	public function frame_script() {
		?>
		<script>
		( function () {
			function adapt() {
				document.querySelectorAll( 'a[href]' ).forEach( function ( link ) {
					var href = link.getAttribute( 'href' );

					if ( ! href || '#' === href.charAt( 0 ) || /^(javascript|mailto|tel):/i.test( href ) ) {
						return;
					}

					// Algunos enlaces tienen que SACARTE de la ventana: cargar
					// una cotización en el carrito necesita el POS entero, no un
					// recuadro. Sin esto, `page=mipos` se abriría dentro.
					if ( link.hasAttribute( 'data-mipos-salir' ) ) {
						link.target = '_top';
						return;
					}

					if ( href.indexOf( 'page=mipos' ) !== -1 ) {
						if ( href.indexOf( 'mipos_modal' ) === -1 ) {
							link.setAttribute( 'href', href + ( href.indexOf( '?' ) === -1 ? '?' : '&' ) + 'mipos_modal=1' );
						}
					} else if ( ! link.target ) {
						// Pedidos, productos, medios: se abren fuera de la ventana.
						link.target = '_blank';
						link.rel = 'noopener';
					}
				} );

				document.querySelectorAll( 'form' ).forEach( function ( form ) {
					if ( form.querySelector( '[name="mipos_modal"]' ) ) {
						return;
					}

					var field = document.createElement( 'input' );
					field.type = 'hidden';
					field.name = 'mipos_modal';
					field.value = '1';
					form.appendChild( field );
				} );
			}

			adapt();
			document.addEventListener( 'DOMContentLoaded', adapt );
		}() );
		</script>
		<?php
	}
}
