<?php
/**
 * Plugin Name:       POS y Fiados — Demo pública
 * Description:       Versión de demostración del punto de venta: cada visitante entra con una cuenta temporal, ve solo sus datos y todo se reinicia cada día.
 * Version:           1.86.3-demo.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Franco Pereira
 * License:           GPL-2.0-or-later
 * Text Domain:       mipos
 * Domain Path:       /languages
 * WC requires at least: 7.0
 * WC tested up to:   9.9
 */

defined( 'ABSPATH' ) || exit;

// Esta copia y el plugin original declaran las mismas clases: con los dos
// activos, el segundo en cargar daría un error fatal y tumbaría el sitio.
if ( defined( 'MIPOS_VERSION' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'La demo pública de POS y Fiados no se puede activar junto al plugin original. Desactiva uno de los dos.', 'mipos' ) . '</p></div>';
		}
	);
	return;
}

define( 'MIPOS_VERSION', '1.86.3-demo.1' );
define( 'MIPOS_FILE', __FILE__ );
define( 'MIPOS_PATH', plugin_dir_path( __FILE__ ) );
define( 'MIPOS_URL', plugin_dir_url( __FILE__ ) );
define( 'MIPOS_DB_VERSION', '9' );

// Los topes del redondeo del efectivo: el ajuste no pasa de $50 ni del 5 % de la
// venta. Van acá y no dentro de la función para poder nombrarlos en la pantalla
// de Ajustes con la misma cifra que usa el cálculo.
define( 'MIPOS_ROUND_MAX', 50 );
define( 'MIPOS_ROUND_PCT', 0.05 );
// Capacidad propia y no `manage_woocommerce`: el visitante de la demo necesita
// entrar al POS, pero esa otra capacidad le abriría todo WooCommerce (pedidos,
// productos, clientes y ajustes de la tienda).
define( 'MIPOS_CAP', 'mipos_usar' );

// El separador de los CSV que escribimos. Punto y coma porque es el separador
// de listas de Excel en español: con comas, el archivo entero cae en la
// primera columna. No se declara con una línea `sep=` a propósito: eso le
// rompe los acentos a Excel. Ver `mipos_csv_start()`.
define( 'MIPOS_CSV_SEP', ';' );

require_once MIPOS_PATH . 'includes/functions.php';
require_once MIPOS_PATH . 'includes/class-mipos-demo.php';
require_once MIPOS_PATH . 'includes/class-mipos-demo-datos.php';
require_once MIPOS_PATH . 'includes/class-mipos-demo-acceso.php';
require_once MIPOS_PATH . 'includes/class-mipos-demo-guardia.php';
require_once MIPOS_PATH . 'includes/class-mipos-demo-reinicio.php';
require_once MIPOS_PATH . 'includes/class-mipos-install.php';
require_once MIPOS_PATH . 'includes/class-mipos-settings.php';
require_once MIPOS_PATH . 'includes/class-mipos-product-fields.php';
require_once MIPOS_PATH . 'includes/class-mipos-product-slug.php';
require_once MIPOS_PATH . 'includes/class-mipos-barcode.php';
require_once MIPOS_PATH . 'includes/class-mipos-barcode-svg.php';
require_once MIPOS_PATH . 'includes/class-mipos-customers.php';
require_once MIPOS_PATH . 'includes/class-mipos-ledger.php';
require_once MIPOS_PATH . 'includes/class-mipos-payments.php';
require_once MIPOS_PATH . 'includes/class-mipos-order.php';
require_once MIPOS_PATH . 'includes/class-mipos-quick-add.php';
require_once MIPOS_PATH . 'includes/class-mipos-reports.php';
require_once MIPOS_PATH . 'includes/class-mipos-products-report.php';
require_once MIPOS_PATH . 'includes/class-mipos-charts.php';
require_once MIPOS_PATH . 'includes/class-mipos-receipt.php';
require_once MIPOS_PATH . 'includes/class-mipos-cutoff.php';
require_once MIPOS_PATH . 'includes/class-mipos-expenses.php';
require_once MIPOS_PATH . 'includes/class-mipos-cash-in.php';
require_once MIPOS_PATH . 'includes/class-mipos-history.php';
require_once MIPOS_PATH . 'includes/class-mipos-history-orders.php';
require_once MIPOS_PATH . 'includes/class-mipos-import.php';
require_once MIPOS_PATH . 'includes/class-mipos-backup.php';
require_once MIPOS_PATH . 'includes/class-mipos-quotes.php';
require_once MIPOS_PATH . 'includes/class-mipos-sales.php';
require_once MIPOS_PATH . 'includes/class-mipos-returns.php';
require_once MIPOS_PATH . 'includes/class-mipos-catalog.php';
require_once MIPOS_PATH . 'includes/class-mipos-rest.php';
require_once MIPOS_PATH . 'includes/class-mipos-admin.php';
require_once MIPOS_PATH . 'includes/class-mipos-modal.php';
require_once MIPOS_PATH . 'includes/class-mipos-doc.php';
require_once MIPOS_PATH . 'includes/class-mipos-inventory.php';
require_once MIPOS_PATH . 'includes/class-mipos-debt-doc.php';
require_once MIPOS_PATH . 'includes/class-mipos-customer-doc.php';
require_once MIPOS_PATH . 'includes/class-mipos-payment-doc.php';
require_once MIPOS_PATH . 'includes/class-mipos-quote-doc.php';
require_once MIPOS_PATH . 'includes/class-mipos-labels-doc.php';
require_once MIPOS_PATH . 'includes/class-mipos-price-labels-doc.php';
require_once MIPOS_PATH . 'includes/class-mipos-month-doc.php';
require_once MIPOS_PATH . 'includes/class-mipos-restock-doc.php';
require_once MIPOS_PATH . 'includes/class-mipos-dormant-doc.php';
require_once MIPOS_PATH . 'includes/class-mipos-pwa.php';

register_activation_hook( __FILE__, array( 'MIPOS_Install', 'install' ) );

// Al desactivar se quita el evento del respaldo: un evento apuntando a una
// función que ya no existe se queda dando vueltas en la tabla de opciones.
register_deactivation_hook( __FILE__, array( 'MIPOS_Backup', 'desprogramar' ) );
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( MIPOS_Demo_Reinicio::EVENTO );
		wp_clear_scheduled_hook( MIPOS_Demo_Reinicio::EVENTO_TANDA );
	}
);

/**
 * Declara compatibilidad con HPOS (tablas de pedidos de alto rendimiento).
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MIPOS_FILE, true );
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
					echo '<div class="notice notice-error"><p>' . esc_html__( 'POS y Fiados necesita WooCommerce activo para funcionar.', 'mipos' ) . '</p></div>';
				}
			);
			return;
		}

		load_plugin_textdomain( 'mipos', false, dirname( plugin_basename( MIPOS_FILE ) ) . '/languages' );

		// La demo va primero: sus filtros tienen que estar puestos antes de que
		// cualquier otra clase consulte una tabla, un producto o un pedido.
		require_once MIPOS_PATH . 'includes/class-mipos-demo-producto-ajeno.php';
		MIPOS_Demo::init();
		MIPOS_Demo_Acceso::init();
		MIPOS_Demo_Guardia::init();
		MIPOS_Demo_Reinicio::init();

		MIPOS_Install::maybe_upgrade();

		new MIPOS_Product_Fields();
		new MIPOS_Product_Slug();
		new MIPOS_Settings();
		new MIPOS_Receipt();
		new MIPOS_Cutoff();
		new MIPOS_Products_Report();
		new MIPOS_Expenses();
		new MIPOS_Cash_In();
		new MIPOS_Payments();
		new MIPOS_History();
		new MIPOS_History_Orders();
		new MIPOS_Import();
		new MIPOS_Backup();
		new MIPOS_Quotes();
		new MIPOS_Sales();
		new MIPOS_Returns();
		new MIPOS_REST();

		// La ventana emergente dibuja las pantallas del panel y reutiliza la
		// ventana de alta rápida, así que necesita ambas instancias.
		$quick = new MIPOS_Quick_Add();
		$admin = new MIPOS_Admin();

		new MIPOS_Modal( $admin, $quick );
		new MIPOS_Inventory();
		new MIPOS_Debt_Doc();
		new MIPOS_Customer_Doc();
		new MIPOS_Payment_Doc();
		new MIPOS_Quote_Doc();
		new MIPOS_Labels_Doc();
		new MIPOS_Price_Labels_Doc();
		new MIPOS_Month_Doc();
		new MIPOS_Restock_Doc();
		new MIPOS_Dormant_Doc();
		new MIPOS_PWA();
	}
);

/**
 * Enlace directo al POS desde la lista de plugins.
 */
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=mipos' ) ) . '">' . esc_html__( 'Abrir POS', 'mipos' ) . '</a>';
		return $links;
	}
);
