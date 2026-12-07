<?php
/**
 * Datos inventados de la demo pública.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Productos, clientes y gastos de ejemplo.
 *
 * Todo inventado: un almacén de barrio genérico, sin nombres ni datos de
 * ninguna tienda real. Los productos son las PLANTILLAS: viven publicados (los
 * muestra micatalogo) y cada visitante recibe una copia privada.
 *
 * Una parte va **sin categoría a propósito**: es lo que el categorizador de
 * micatalogo tiene que proponer. Por eso los nombres siguen el patrón de sus
 * hermanos con categoría ("Cable Lightning 2 m" sin categoría al lado de
 * "Cable USB-C 1 m" en Tecnología): así se ve cómo aprende de los nombres.
 */
class MIPOS_Demo_Datos {

	/**
	 * Categorías: slug => nombre.
	 *
	 * @return array
	 */
	public static function categorias() {
		return array(
			'abarrotes'  => 'Abarrotes',
			'bebidas'    => 'Bebidas',
			'limpieza'   => 'Limpieza',
			'libreria'   => 'Librería',
			'tecnologia' => 'Tecnología',
			'hogar'      => 'Hogar',
			'snacks'     => 'Snacks',
		);
	}

	/**
	 * Productos plantilla: sku, nombre, categoría ('' = sin categoría), precio,
	 * costo y stock. El código de barras sale del sku (`ean13()`).
	 *
	 * @return array
	 */
	public static function productos() {
		$filas = array(
			// sku, nombre, categoría, precio, costo, stock.
			array( 'ABA-01', 'Arroz grado 1 1 kg', 'abarrotes', 1490, 1050, 40 ),
			array( 'ABA-02', 'Fideos spaghetti 400 g', 'abarrotes', 890, 590, 60 ),
			array( 'ABA-03', 'Azúcar granulada 1 kg', 'abarrotes', 1290, 900, 35 ),
			array( 'ABA-04', 'Aceite maravilla 1 L', 'abarrotes', 2490, 1850, 24 ),
			array( 'ABA-05', 'Harina sin polvos 1 kg', 'abarrotes', 1190, 820, 30 ),
			array( 'ABA-06', 'Lentejas 1 kg', 'abarrotes', 2190, 1580, 18 ),
			array( 'ABA-07', 'Café instantáneo 170 g', 'abarrotes', 4990, 3600, 12 ),
			array( 'ABA-08', 'Atún en lomitos 160 g', 'abarrotes', 1890, 1300, 36 ),
			array( 'ABA-09', 'Fideos corbatitas 400 g', '', 890, 590, 40 ),
			array( 'ABA-10', 'Arroz integral 1 kg', '', 1790, 1250, 20 ),

			array( 'BEB-01', 'Bebida cola 1,5 L', 'bebidas', 1990, 1300, 48 ),
			array( 'BEB-02', 'Agua mineral sin gas 1,6 L', 'bebidas', 990, 600, 60 ),
			array( 'BEB-03', 'Jugo de naranja 1 L', 'bebidas', 1490, 980, 30 ),
			array( 'BEB-04', 'Bebida limón 1,5 L', 'bebidas', 1890, 1250, 30 ),
			array( 'BEB-05', 'Néctar de durazno 1 L', 'bebidas', 1290, 850, 24 ),
			array( 'BEB-06', 'Jugo de manzana 1 L', '', 1490, 980, 24 ),
			array( 'BEB-07', 'Agua mineral con gas 1,6 L', '', 990, 600, 36 ),

			array( 'LIM-01', 'Detergente líquido 3 L', 'limpieza', 6990, 4900, 15 ),
			array( 'LIM-02', 'Lavaloza 750 ml', 'limpieza', 1590, 1050, 30 ),
			array( 'LIM-03', 'Cloro tradicional 1 L', 'limpieza', 990, 620, 40 ),
			array( 'LIM-04', 'Papel higiénico 4 rollos', 'limpieza', 2290, 1600, 30 ),
			array( 'LIM-05', 'Limpiavidrios 500 ml', 'limpieza', 1790, 1150, 18 ),
			array( 'LIM-06', 'Detergente en polvo 1 kg', '', 2990, 2100, 20 ),
			array( 'LIM-07', 'Lavaloza limón 500 ml', '', 1290, 850, 24 ),

			array( 'LIB-01', 'Cuaderno universitario 100 hojas', 'libreria', 1990, 1200, 50 ),
			array( 'LIB-02', 'Lápiz pasta azul', 'libreria', 290, 150, 120 ),
			array( 'LIB-03', 'Lápiz grafito HB', 'libreria', 250, 120, 120 ),
			array( 'LIB-04', 'Goma de borrar', 'libreria', 390, 200, 80 ),
			array( 'LIB-05', 'Destacador amarillo', 'libreria', 790, 450, 60 ),
			array( 'LIB-06', 'Pegamento en barra 21 g', 'libreria', 990, 600, 40 ),
			array( 'LIB-07', 'Cuaderno college 80 hojas', '', 1490, 900, 40 ),
			array( 'LIB-08', 'Lápiz pasta negro', '', 290, 150, 100 ),
			array( 'LIB-09', 'Destacador verde', '', 790, 450, 40 ),

			array( 'TEC-01', 'Cable USB-C 1 m', 'tecnologia', 2990, 1500, 25 ),
			array( 'TEC-02', 'Cargador de pared USB', 'tecnologia', 4990, 2700, 15 ),
			array( 'TEC-03', 'Audífonos con cable', 'tecnologia', 3990, 2100, 12 ),
			array( 'TEC-04', 'Pilas AA alcalinas 2 unidades', 'tecnologia', 1490, 850, 40 ),
			array( 'TEC-05', 'Mouse inalámbrico', 'tecnologia', 6990, 3900, 8 ),
			array( 'TEC-06', 'Pendrive 32 GB', 'tecnologia', 5990, 3500, 10 ),
			array( 'TEC-07', 'Cable Lightning 2 m', '', 3490, 1800, 15 ),
			array( 'TEC-08', 'Pilas AAA alcalinas 2 unidades', '', 1490, 850, 30 ),
			array( 'TEC-09', 'Cargador de auto USB', '', 3990, 2200, 10 ),

			array( 'HOG-01', 'Ampolleta LED 9 W', 'hogar', 1990, 1100, 30 ),
			array( 'HOG-02', 'Vela aromática', 'hogar', 2490, 1300, 15 ),
			array( 'HOG-03', 'Pinzas de ropa 24 unidades', 'hogar', 1490, 800, 20 ),
			array( 'HOG-04', 'Bolsas de basura 10 unidades', 'hogar', 1290, 750, 40 ),
			array( 'HOG-05', 'Fósforos 10 cajas', 'hogar', 990, 600, 30 ),
			array( 'HOG-06', 'Ampolleta LED 12 W', '', 2490, 1400, 20 ),
			array( 'HOG-07', 'Bolsas de basura grandes 10 unidades', '', 1790, 1050, 25 ),

			array( 'SNK-01', 'Papas fritas 110 g', 'snacks', 1490, 950, 40 ),
			array( 'SNK-02', 'Galletas de chocolate 120 g', 'snacks', 890, 540, 50 ),
			array( 'SNK-03', 'Barra de cereal', 'snacks', 390, 220, 80 ),
			array( 'SNK-04', 'Maní salado 100 g', 'snacks', 990, 600, 30 ),
			array( 'SNK-05', 'Chocolate de leche 100 g', 'snacks', 1590, 1000, 30 ),
			array( 'SNK-06', 'Galletas de vainilla 120 g', '', 890, 540, 40 ),
			array( 'SNK-07', 'Chocolate amargo 100 g', '', 1790, 1150, 20 ),
		);

		$salida = array();

		foreach ( $filas as $i => $f ) {
			$salida[] = array(
				'sku'       => $f[0],
				'nombre'    => $f[1],
				'categoria' => $f[2],
				'precio'    => $f[3],
				'costo'     => $f[4],
				'stock'     => $f[5],
				'codigo'    => self::ean13( '200' . str_pad( (string) ( $i + 1 ), 9, '0', STR_PAD_LEFT ) ),
			);
		}

		return $salida;
	}

	/**
	 * EAN-13 válido a partir de 12 dígitos. El prefijo 200-299 está reservado
	 * para uso interno de cada tienda: nunca choca con un código de fábrica.
	 *
	 * @param string $doce Doce dígitos.
	 * @return string
	 */
	public static function ean13( $doce ) {
		$suma = 0;

		for ( $i = 0; $i < 12; $i++ ) {
			$suma += (int) $doce[ $i ] * ( 0 === $i % 2 ? 1 : 3 );
		}

		return $doce . ( ( 10 - ( $suma % 10 ) ) % 10 );
	}

	/**
	 * Clientes de ejemplo (nombres inventados).
	 *
	 * @return array
	 */
	public static function clientes() {
		return array(
			array(
				'name'           => 'María González (ejemplo)',
				'phone'          => '+56 9 1111 1111',
				'document'       => '11.111.111-1',
				'address'        => 'Pasaje Los Olmos 123',
				'credit_enabled' => 1,
				'credit_limit'   => 50000,
				'notes'          => 'Clienta de ejemplo: compra fiado y abona los viernes.',
			),
			array(
				'name'           => 'Juan Pérez (ejemplo)',
				'phone'          => '+56 9 2222 2222',
				'document'       => '22.222.222-2',
				'credit_enabled' => 1,
				'credit_limit'   => 30000,
			),
			array(
				'name'  => 'Carolina Soto (ejemplo)',
				'phone' => '+56 9 3333 3333',
			),
			array(
				'name'           => 'Pedro Rojas (ejemplo)',
				'phone'          => '+56 9 4444 4444',
				'credit_enabled' => 1,
				'credit_limit'   => 20000,
			),
		);
	}

	/**
	 * Gastos de ejemplo de los últimos días.
	 *
	 * @return array
	 */
	public static function gastos() {
		return array(
			// Montos chicos a propósito: con 14 ventas de ejemplo, un arriendo
			// real dejaría la utilidad en rojo en la primera pantalla que ve el
			// visitante.
			array(
				'category'    => 'equipamiento',
				'description' => 'Repisa para el mostrador',
				'supplier'    => 'Ferretería Ejemplo',
				'amount'      => 24990,
				'method'      => 'debit',
				'dias'        => 12,
			),
			array(
				'category'    => 'servicios',
				'description' => 'Cuenta de luz',
				'supplier'    => 'Compañía Eléctrica',
				'amount'      => 18500,
				'method'      => 'transfer',
				'dias'        => 6,
			),
			array(
				'category'    => 'servicios',
				'description' => 'Internet',
				'supplier'    => 'Proveedor de Internet',
				'amount'      => 14990,
				'method'      => 'debit',
				'dias'        => 4,
			),
			array(
				'category'    => 'otros',
				'description' => 'Bolsas para el mostrador',
				'supplier'    => 'Distribuidora Ejemplo',
				'amount'      => 4500,
				'method'      => 'cash',
				'dias'        => 2,
			),
		);
	}
}
