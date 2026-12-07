<?php
/**
 * Plugin Name:       Catálogo y Filtros para WooCommerce
 * Description:       Catálogo de productos con filtros que no recargan la página, widget de Elementor y categorizador en lote.
 * Version:           1.4.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Franco Pereira
 * License:           GPL-2.0-or-later
 * Text Domain:       micatalogo
 * WC requires at least: 7.0
 * WC tested up to:   9.9
 */

defined( 'ABSPATH' ) || exit;

define( 'MICAT_VERSION', '1.4.0' );
define( 'MICAT_FILE', __FILE__ );
define( 'MICAT_PATH', plugin_dir_path( __FILE__ ) );
define( 'MICAT_URL', plugin_dir_url( __FILE__ ) );

require_once MICAT_PATH . 'includes/functions.php';
require_once MICAT_PATH . 'includes/class-micat-settings.php';
require_once MICAT_PATH . 'includes/class-micat-query.php';
require_once MICAT_PATH . 'includes/class-micat-render.php';
require_once MICAT_PATH . 'includes/class-micat-assets.php';
require_once MICAT_PATH . 'includes/class-micat-shortcode.php';
require_once MICAT_PATH . 'includes/class-micat-ajax.php';
require_once MICAT_PATH . 'includes/class-micat-takeover.php';
require_once MICAT_PATH . 'includes/class-micat-ficha.php';
require_once MICAT_PATH . 'includes/class-micat-classifier.php';
require_once MICAT_PATH . 'includes/class-micat-admin.php';

/**
 * Declara compatibilidad con HPOS (pedidos en tablas propias de WooCommerce).
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MICAT_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>' .
						esc_html__( 'El Catálogo necesita WooCommerce activo para funcionar.', 'micatalogo' ) .
						'</p></div>';
				}
			);
			return;
		}

		new MICAT_Settings();
		new MICAT_Assets();
		new MICAT_Shortcode();
		new MICAT_Ajax();
		new MICAT_Takeover();
		new MICAT_Ficha();
		new MICAT_Classifier();
		new MICAT_Admin();
	}
);

/**
 * El widget de Elementor se registra aparte: Elementor avisa cuándo está listo, y
 * cargar la clase antes de eso revienta porque extiende una clase que todavía no existe.
 */
add_action(
	'elementor/widgets/register',
	function ( $widgets_manager ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		require_once MICAT_PATH . 'includes/class-micat-widget.php';
		$widgets_manager->register( new MICAT_Widget() );
	}
);

/**
 * Categoría propia en el panel de Elementor, para no perder el widget entre los
 * seis paquetes de addons que ya tiene el sitio.
 */
add_action(
	'elementor/elements/categories_registered',
	function ( $elements_manager ) {
		$elements_manager->add_category(
			'micatalogo',
			array(
				'title' => __( 'Catálogo', 'micatalogo' ),
				'icon'  => 'eicon-products',
			)
		);
	}
);
