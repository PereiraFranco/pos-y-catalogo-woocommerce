<?php
/**
 * Creación de tablas propias.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Instalación y actualización del esquema.
 */
class MIPOS_Install {

	/**
	 * Nombre real de una tabla propia.
	 *
	 * En la demo cada visitante tiene sus propias tablas (`mipos_u{ID}_...`): es
	 * lo que aísla sus clientes, fiados, gastos y cotizaciones de los de los
	 * demás sin tocar ninguna consulta, porque todas piden el nombre acá.
	 * Ningún archivo puede escribir un nombre de tabla a mano.
	 *
	 * @param string $nombre Nombre corto.
	 * @return string
	 */
	public static function tabla( $nombre ) {
		global $wpdb;
		return $wpdb->prefix . 'mipos_' . MIPOS_Demo::sufijo_tabla() . $nombre;
	}

	/**
	 * Tabla de clientes.
	 *
	 * @return string
	 */
	public static function customers_table() {
		return self::tabla( 'customers' );
	}

	/**
	 * Tabla de movimientos de cuenta (fiados y abonos).
	 *
	 * @return string
	 */
	public static function ledger_table() {
		return self::tabla( 'ledger' );
	}

	/**
	 * Tabla de gastos.
	 *
	 * @return string
	 */
	public static function expenses_table() {
		return self::tabla( 'expenses' );
	}

	/**
	 * Detalle de los gastos de mercadería: qué productos entraron con cada
	 * compra. Se guarda para poder devolver el stock si el gasto se borra.
	 *
	 * @return string
	 */
	public static function expense_items_table() {
		return self::tabla( 'expense_items' );
	}

	/**
	 * Tabla de ingresos de efectivo: la plata que entra al cajón y no es una
	 * venta. Va aparte de los gastos a propósito — ver el docblock de
	 * MIPOS_Cash_In.
	 *
	 * @return string
	 */
	public static function cash_in_table() {
		return self::tabla( 'cash_in' );
	}

	/**
	 * Tabla de cotizaciones.
	 *
	 * Van en tablas propias y no como pedidos de WooCommerce: convertir una
	 * cotización mutando el pedido dejaría `_mipos_unit_cost` con la foto del
	 * día de la cotización y no el de la venta. Además `MIPOS_Order::create()`
	 * fuerza `payment_complete()` u `on-hold`, y las dos transiciones mueven
	 * stock. Así, "no toca stock ni reportes" es cierto por construcción.
	 *
	 * @return string
	 */
	public static function quotes_table() {
		return self::tabla( 'quotes' );
	}

	/**
	 * Líneas de cada cotización.
	 *
	 * @return string
	 */
	public static function quote_items_table() {
		return self::tabla( 'quote_items' );
	}

	/**
	 * Tabla del historial importado (ventas y gastos de antes del plugin).
	 *
	 * @return string
	 */
	public static function history_table() {
		return self::tabla( 'history' );
	}

	/**
	 * Se ejecuta al activar el plugin.
	 */
	public static function install() {
		// Las tablas base, las del administrador: aunque active un visitante
		// (no puede, pero si algún día el rol cambia) no se crean las suyas acá.
		MIPOS_Demo::como(
			0,
			function () {
				self::create_tables();
			}
		);
		update_option( 'mipos_db_version', MIPOS_DB_VERSION );
		MIPOS_Demo_Acceso::registrar_rol();
	}

	/**
	 * Crea o actualiza las tablas si cambió la versión del esquema.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'mipos_db_version' ) !== MIPOS_DB_VERSION ) {
			self::install();
		}

		// Arreglos de DATOS, que no son del esquema y por eso no cuelgan de la
		// versión de las tablas: cada uno lleva su propia marca autocargada y se
		// va solo en cuanto la ve puesta. Sobre los datos del administrador.
		MIPOS_Demo::como( 0, array( 'MIPOS_Cutoff', 'repair_openings' ) );
	}

	/**
	 * Crea las tablas con dbDelta. Pública porque la demo la llama para crear
	 * las de cada visitante nuevo (con `MIPOS_Demo::como()`).
	 */
	public static function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$collate   = $wpdb->get_charset_collate();
		$customers = self::customers_table();
		$ledger    = self::ledger_table();

		$sql_customers = "CREATE TABLE {$customers} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  name varchar(191) NOT NULL DEFAULT '',
  phone varchar(60) NOT NULL DEFAULT '',
  email varchar(191) NOT NULL DEFAULT '',
  document varchar(60) NOT NULL DEFAULT '',
  address varchar(255) NOT NULL DEFAULT '',
  credit_enabled tinyint(1) NOT NULL DEFAULT 0,
  credit_limit decimal(18,4) NOT NULL DEFAULT 0,
  notes text NULL,
  created_at datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY customer_name (name),
  KEY phone (phone),
  KEY user_id (user_id)
) {$collate};";

		$sql_ledger = "CREATE TABLE {$ledger} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
  order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  type varchar(20) NOT NULL DEFAULT 'charge',
  amount decimal(18,4) NOT NULL DEFAULT 0,
  method varchar(50) NOT NULL DEFAULT '',
  note varchar(255) NOT NULL DEFAULT '',
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY customer_id (customer_id),
  KEY order_id (order_id)
) {$collate};";

		$expenses = self::expenses_table();

		$sql_expenses = "CREATE TABLE {$expenses} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  expense_date date NOT NULL,
  category varchar(40) NOT NULL DEFAULT 'otros',
  description varchar(255) NOT NULL DEFAULT '',
  supplier varchar(191) NOT NULL DEFAULT '',
  amount decimal(18,4) NOT NULL DEFAULT 0,
  method varchar(50) NOT NULL DEFAULT '',
  source varchar(20) NOT NULL DEFAULT '',
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY expense_date (expense_date),
  KEY category (category),
  KEY source (source)
) {$collate};";

		$cash_in = self::cash_in_table();

		$sql_cash_in = "CREATE TABLE {$cash_in} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  income_date date NOT NULL,
  description varchar(255) NOT NULL DEFAULT '',
  amount decimal(18,4) NOT NULL DEFAULT 0,
  method varchar(50) NOT NULL DEFAULT 'cash',
  counts_profit tinyint(1) NOT NULL DEFAULT 0,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY income_date (income_date),
  KEY counts_profit (counts_profit)
) {$collate};";

		$quotes = self::quotes_table();

		// El nombre y el teléfono del cliente van copiados aquí a propósito: se
		// cotiza a gente que todavía no es cliente, y borrar un cliente no debe
		// vaciar cotizaciones viejas.
		$sql_quotes = "CREATE TABLE {$quotes} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  number varchar(20) NOT NULL DEFAULT '',
  quote_date date NOT NULL,
  valid_until date NULL DEFAULT NULL,
  customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
  customer_name varchar(191) NOT NULL DEFAULT '',
  customer_phone varchar(60) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'abierta',
  discount decimal(18,4) NOT NULL DEFAULT 0,
  total decimal(18,4) NOT NULL DEFAULT 0,
  note text NULL,
  order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NULL DEFAULT NULL,
  updated_at datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY number (number),
  KEY quote_date (quote_date),
  KEY status (status),
  KEY customer_id (customer_id),
  KEY order_id (order_id)
) {$collate};";

		$quote_items = self::quote_items_table();

		// `cost` solo se usa en las líneas de cobro libre. En los productos
		// queda en cero a propósito: el costo de la venta lo pone
		// MIPOS_Order::create() cuando se registra, con el valor de ESE día.
		// Guardar aquí el costo de catálogo sería una foto que se pudre.
		$sql_quote_items = "CREATE TABLE {$quote_items} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  quote_id bigint(20) unsigned NOT NULL DEFAULT 0,
  product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  name varchar(255) NOT NULL DEFAULT '',
  sku varchar(100) NOT NULL DEFAULT '',
  qty decimal(18,4) NOT NULL DEFAULT 0,
  price decimal(18,4) NOT NULL DEFAULT 0,
  cost decimal(18,4) NOT NULL DEFAULT 0,
  is_free tinyint(1) NOT NULL DEFAULT 0,
  line_no smallint(5) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY quote_id (quote_id)
) {$collate};";

		dbDelta( $sql_customers );
		dbDelta( $sql_ledger );
		dbDelta( $sql_expenses );
		dbDelta( $sql_cash_in );
		dbDelta( $sql_quotes );
		dbDelta( $sql_quote_items );

		$expense_items = self::expense_items_table();

		// Qué productos entraron con cada compra de mercadería. Guardar la
		// cantidad y el costo del momento es lo que permite devolver el stock
		// si el gasto se borra.
		//
		// `list_cost` es el costo de LISTA del proveedor, antes del descuento
		// (esquema 9). `unit_cost` sigue siendo el neto, el que manda en los
		// márgenes. Se guardan los dos porque responden preguntas distintas:
		// "cuánto me costó" y "a cómo lo tiene el proveedor". Hasta el esquema 8
		// el de lista solo se escribía pisando el meta del producto, así que las
		// compras anteriores se quedan en cero y la pantalla de precios lo dice.
		$sql_expense_items = "CREATE TABLE {$expense_items} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  expense_id bigint(20) unsigned NOT NULL DEFAULT 0,
  product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  qty decimal(18,4) NOT NULL DEFAULT 0,
  unit_cost decimal(18,4) NOT NULL DEFAULT 0,
  list_cost decimal(18,4) NOT NULL DEFAULT 0,
  created_at datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY expense_id (expense_id),
  KEY product_id (product_id)
) {$collate};";

		dbDelta( $sql_expense_items );

		$history = self::history_table();

		// La descripción va como text: el sistema anterior mete la lista completa
		// de productos de una compra en ese campo y pasa largo de los 255.
		$sql_history = "CREATE TABLE {$history} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  tx_date date NOT NULL,
  tx_type varchar(20) NOT NULL DEFAULT '',
  description text NULL,
  contact varchar(191) NOT NULL DEFAULT '',
  payment_method varchar(60) NOT NULL DEFAULT '',
  amount decimal(18,4) NOT NULL DEFAULT 0,
  source_year smallint(4) unsigned NOT NULL DEFAULT 0,
  line_no smallint(5) unsigned NOT NULL DEFAULT 0,
  created_at datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY year_line (source_year, line_no),
  KEY tx_date (tx_date),
  KEY tx_type (tx_type)
) {$collate};";

		dbDelta( $sql_history );
	}
}
