<?php
/**
 * Encolado de estilos y scripts.
 *
 * @package MiCatalogo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Carga los assets solo donde se usa el catálogo.
 *
 * El sitio ya trae seis paquetes de addons de Elementor en cada página; este
 * plugin no suma peso donde no hace falta.
 */
class MICAT_Assets {

	/**
	 * Si ya se encolaron.
	 *
	 * @var bool
	 */
	private static $listo = false;

	/**
	 * Engancha.
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'register' ), 5 );
	}

	/**
	 * Registra los handles y los encola si esta página los va a usar.
	 */
	public function register() {
		wp_register_style( 'micatalogo', MICAT_URL . 'assets/css/catalogo.css', array(), MICAT_VERSION );
		wp_register_script( 'micatalogo', MICAT_URL . 'assets/js/catalogo.js', array(), MICAT_VERSION, true );
		wp_register_style( 'micatalogo-ficha', MICAT_URL . 'assets/css/ficha.css', array( 'micatalogo' ), MICAT_VERSION );

		// La ficha lleva las tarjetas del catálogo, pero no sus filtros: necesita los
		// estilos y no el JavaScript.
		if ( 'producto' === MICAT_Takeover::page_type() ) {
			wp_enqueue_style( 'micatalogo-ficha' );
			return;
		}

		if ( self::needed() ) {
			self::enqueue();
		}
	}

	/**
	 * ¿Esta página va a mostrar el catálogo?
	 *
	 * El widget de Elementor no se detecta acá: declara sus dependencias y
	 * Elementor las encola por su cuenta.
	 *
	 * @return bool
	 */
	private static function needed() {
		if ( MICAT_Takeover::active() ) {
			return true;
		}

		$post = get_post();

		if ( $post && has_shortcode( (string) $post->post_content, 'micatalogo' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Encola. Se puede llamar tarde: el shortcode a veces corre después de wp_head.
	 */
	public static function enqueue() {
		if ( self::$listo ) {
			return;
		}

		self::$listo = true;

		wp_enqueue_style( 'micatalogo' );
		wp_enqueue_script( 'micatalogo' );
	}
}
