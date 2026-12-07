<?php
/**
 * Instalación en el teléfono ("Agregar a pantalla de inicio").
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sirve el manifiesto y los avisos que necesita cada sistema.
 *
 * El manifiesto se sirve por admin-ajax y no por REST a propósito: así su URL
 * cuelga de /wp-admin/, que es justo el ámbito que queremos para la app. Todo
 * lo que está bajo /wp-admin/ se abre dentro de la app; el resto del sitio (la
 * tienda pública) se abre en el navegador normal, que es lo deseable.
 */
class MIPOS_PWA {

	/**
	 * Enganches.
	 */
	public function __construct() {
		add_action( 'wp_ajax_mipos_manifest', array( $this, 'serve_manifest' ) );
		add_action( 'wp_ajax_nopriv_mipos_manifest', array( $this, 'serve_manifest' ) );
		add_action( 'admin_head', array( $this, 'head_tags' ) );
	}

	/**
	 * ¿Se ofrece la instalación a este usuario?
	 *
	 * Solo a quien puede vender. Y solo en el panel: si el manifiesto se
	 * anunciara en la tienda pública, el navegador le ofrecería "instalar el
	 * POS" a los clientes.
	 *
	 * @return bool
	 */
	private function available() {
		return (bool) apply_filters( 'mipos_pwa_enabled', current_user_can( MIPOS_CAP ) );
	}

	/**
	 * URL del manifiesto.
	 *
	 * @return string
	 */
	public static function manifest_url() {
		return add_query_arg( 'action', 'mipos_manifest', admin_url( 'admin-ajax.php' ) );
	}

	/**
	 * Datos del manifiesto. Se puede cambiar todo con el filtro `mipos_manifest`.
	 *
	 * @return array
	 */
	public static function manifest() {
		$img = MIPOS_URL . 'assets/img/';
		$ver = '?ver=' . MIPOS_VERSION;

		return apply_filters(
			'mipos_manifest',
			array(
				'name'             => 'POS Demo',
				'short_name'       => 'POS Demo',
				'lang'             => 'es-CL',
				'dir'              => 'ltr',
				'description'      => __( 'Caja, fiados y reportes de la tienda.', 'mipos' ),
				// Abre directo en la caja: es a lo que se entra a vender.
				'start_url'        => admin_url( 'admin.php?page=mipos' ),
				'scope'            => admin_url(),
				'display'          => 'standalone',
				'background_color' => '#006837',
				'theme_color'      => '#8BC349',
				'icons'            => array(
					array(
						'src'     => $img . 'icon-192.png' . $ver,
						'sizes'   => '192x192',
						'type'    => 'image/png',
						'purpose' => 'any',
					),
					array(
						'src'     => $img . 'icon-512.png' . $ver,
						'sizes'   => '512x512',
						'type'    => 'image/png',
						'purpose' => 'any',
					),
					// Android recorta el icono a la forma del lanzador y solo
					// garantiza el 80% central: esta versión trae el logo
					// reducido para que no le corte el anillo.
					array(
						'src'     => $img . 'icon-maskable-512.png' . $ver,
						'sizes'   => '512x512',
						'type'    => 'image/png',
						'purpose' => 'maskable',
					),
				),
				'shortcuts'        => array(
					array(
						'name' => __( 'Clientes y fiados', 'mipos' ),
						'url'  => admin_url( 'admin.php?page=mipos-clientes' ),
					),
					array(
						'name' => __( 'Reportes', 'mipos' ),
						'url'  => admin_url( 'admin.php?page=mipos-reportes' ),
					),
				),
			)
		);
	}

	/**
	 * Entrega el manifiesto como JSON.
	 */
	public function serve_manifest() {
		// admin-ajax.php ya manda sus cabeceras de no-caché antes de llegar
		// aquí; se las dejamos. El manifiesto pesa menos de 1 KB y así un
		// cambio de icono o de nombre toma efecto en cuanto se actualiza el
		// plugin, sin esperar a que expire nada.
		header( 'Content-Type: application/manifest+json; charset=utf-8' );

		echo wp_json_encode( self::manifest(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/**
	 * Avisos en la cabecera del panel.
	 *
	 * Android e iOS no leen lo mismo: Android usa el manifiesto, iOS lo ignora
	 * para el icono y para abrir sin barra, y necesita sus propias etiquetas.
	 */
	public function head_tags() {
		if ( ! $this->available() ) {
			return;
		}

		$manifest = self::manifest();

		printf(
			'<link rel="manifest" href="%s">' . "\n",
			esc_url( self::manifest_url() )
		);

		printf(
			'<meta name="theme-color" content="%s">' . "\n",
			esc_attr( $manifest['theme_color'] )
		);

		// iOS: sin esto se abre con la barra del navegador.
		echo '<meta name="apple-mobile-web-app-capable" content="yes">' . "\n";
		echo '<meta name="apple-mobile-web-app-status-bar-style" content="default">' . "\n";

		printf(
			'<meta name="apple-mobile-web-app-title" content="%s">' . "\n",
			esc_attr( $manifest['short_name'] )
		);

		// iOS ignora los iconos del manifiesto y compone la transparencia sobre
		// negro, por eso este lleva el fondo horneado.
		printf(
			'<link rel="apple-touch-icon" href="%s">' . "\n",
			esc_url( MIPOS_URL . 'assets/img/apple-touch-icon.png' )
		);
	}
}
