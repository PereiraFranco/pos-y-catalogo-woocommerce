<?php
/**
 * Importación de datos desde CSV.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lee un CSV y lo vuelca en el plugin.
 */
class MIPOS_Import {

	const MAX_ROWS = 5000;

	/**
	 * Topes de la demo pública: alcanzan para probar con un archivo de ejemplo
	 * y no para llenar la base.
	 */
	const MAX_ROWS_DEMO  = 200;
	const MAX_BYTES_DEMO = 204800;

	/**
	 * Hooks.
	 */
	/**
	 * ¿Reemplazar el saldo de los clientes que ya deben algo?
	 *
	 * Apagada por defecto a propósito. El comportamiento normal es cargar el
	 * saldo inicial **solo si la cuenta está en cero**, para que reimportar el
	 * mismo archivo no duplique la deuda. Encendida, el saldo del archivo pasa
	 * a ser el saldo bueno y la diferencia se anota como un ajuste.
	 *
	 * @var bool
	 */
	private $overwrite_balance = false;

	public function __construct() {
		add_action( 'admin_post_mipos_import', array( $this, 'handle' ) );
		add_action( 'admin_post_mipos_template', array( $this, 'template' ) );
		add_action( 'admin_post_mipos_backup_costs', array( $this, 'backup_costs' ) );
		add_action( 'admin_post_mipos_backup_all', array( $this, 'backup_all' ) );
		add_action( 'admin_post_mipos_hist_continue', array( $this, 'continue_queue' ) );
	}

	/**
	 * Tipos de archivo que se pueden importar.
	 *
	 * @return array
	 */
	public static function types() {
		return array(
			'clientes'  => array(
				'label'   => __( 'Clientes y saldos de fiado', 'mipos' ),
				'columns' => array( 'nombre', 'telefono', 'documento', 'email', 'direccion', 'fiado', 'cupo', 'saldo_inicial', 'notas' ),
				'help'    => __( 'Obligatoria: nombre. "fiado" acepta si/no, "cupo" 0 significa sin tope y "saldo_inicial" carga lo que el cliente ya debe. A quien ya debe algo no se le toca el saldo, salvo que marques "Reemplazar el saldo".', 'mipos' ),
			),
			'productos' => array(
				'label'   => __( 'Costos y códigos de barras de productos', 'mipos' ),
				'columns' => array( 'id', 'sku', 'codigo_barras', 'nombre', 'costo' ),
				'help'    => __( 'Actualiza productos que ya existen. Los busca por id, luego por sku, luego por código de barras y por último por nombre exacto.', 'mipos' ),
			),
			'gastos'    => array(
				'label'   => __( 'Gastos', 'mipos' ),
				'columns' => array( 'fecha', 'categoria', 'descripcion', 'proveedor', 'monto', 'medio_pago' ),
				'help'    => __( 'La fecha va como AAAA-MM-DD. Si la categoría no coincide con ninguna de la lista, el gasto entra como "otros".', 'mipos' ),
			),
			'gastos_historicos' => array(
				'label'   => __( 'Gastos del sistema anterior', 'mipos' ),
				'columns' => array( 'fecha', 'categoria', 'descripcion', 'proveedor', 'monto', 'medio_pago' ),
				'help'    => __( 'Mismas columnas que "Gastos", pero quedan marcados como históricos: se ven en la pantalla de Gastos y Reportes no los resta, porque las ventas de esos períodos están en Histórico y no como pedidos de WooCommerce.', 'mipos' ),
			),
			'ventas_historicas' => array(
				'label'   => __( 'Ventas del sistema anterior (crea pedidos)', 'mipos' ),
				'columns' => array( 'anio', 'linea', 'fecha', 'producto', 'producto_id', 'cantidad', 'total_linea', 'costo_unitario', 'medio_pago', 'cliente' ),
				'help'    => __( 'Crea un pedido de WooCommerce por cada venta antigua, con el costo de cada producto, para que Reportes pueda calcular ganancia y margen de esos años. No descuenta stock ni envía correos. Las filas con el mismo "anio" y "linea" forman un mismo pedido. Se puede deshacer desde la pantalla Histórico.', 'mipos' ),
			),
			'historico' => array(
				'label'   => __( 'Histórico de otro sistema (ventas y gastos)', 'mipos' ),
				'columns' => array( 'fecha', 'tipo', 'descripcion', 'contraparte', 'medio_pago', 'monto', 'anio', 'linea' ),
				'help'    => __( 'Para cargar el historial de ventas y gastos de antes de este plugin. "tipo" es venta, abono_venta, gasto o abono_gasto. "anio" y "linea" identifican cada fila para que reimportar el mismo archivo no la duplique. No calcula margen: este historial no trae costo por producto.', 'mipos' ),
			),
		);
	}

	/**
	 * Procesa el formulario de importación.
	 */
	public function handle() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para importar datos.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_import' );

		$type    = isset( $_POST['tipo'] ) ? sanitize_key( wp_unslash( $_POST['tipo'] ) ) : '';
		$dry_run = ! empty( $_POST['prueba'] );
		$types   = self::types();

		// Solo la usa la importación de clientes; el resto la ignora.
		$this->overwrite_balance = ! empty( $_POST['sobrescribir_saldo'] );

		if ( ! isset( $types[ $type ] ) ) {
			$this->finish( array( 'errors' => array( __( 'Elige qué tipo de archivo estás subiendo.', 'mipos' ) ) ) );
		}

		if ( empty( $_FILES['archivo']['tmp_name'] ) || ! is_uploaded_file( $_FILES['archivo']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$this->finish( array( 'errors' => array( __( 'No llegó ningún archivo.', 'mipos' ) ) ) );
		}

		// En la demo: archivos chicos, y solo escriben los tipos que caen en
		// las tablas del visitante. Productos tocaría sus clones por nombre
		// (aceptable) pero las ventas históricas crean pedidos por tandas en
		// segundo plano: eso queda en "solo probar".
		if ( MIPOS_Demo::dueno() ) {
			if ( filesize( $_FILES['archivo']['tmp_name'] ) > self::MAX_BYTES_DEMO ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				$this->finish( array( 'errors' => array( __( 'En la demo el archivo puede pesar hasta 200 KB.', 'mipos' ) ) ) );
			}

			if ( ! $dry_run && ! in_array( $type, array( 'clientes', 'gastos', 'productos' ), true ) ) {
				$this->finish( array( 'errors' => array( __( 'En la demo este tipo de archivo solo se puede probar: deja marcada la casilla "solo probar".', 'mipos' ) ) ) );
			}
		}

		$rows = $this->read_csv( $_FILES['archivo']['tmp_name'], $type ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		if ( is_wp_error( $rows ) ) {
			$this->finish( array( 'errors' => array( $rows->get_error_message() ) ) );
		}

		$method = 'import_' . $type;
		$result = $this->$method( $rows, $dry_run );

		$result['type']    = $types[ $type ]['label'];
		$result['dry_run'] = $dry_run;
		$result['total']   = count( $rows );

		$this->finish( $result );
	}

	/**
	 * Las tablas propias del plugin, para el respaldo completo.
	 *
	 * Los pedidos NO están: son de WooCommerce y los trae cualquier respaldo del
	 * sitio. Lo que se respalda aquí es lo que **solo vive acá** — si se pierde
	 * la base, esto no lo recupera nadie.
	 *
	 * @return array archivo => tabla.
	 */
	public static function own_tables() {
		return array(
			'clientes'     => MIPOS_Install::customers_table(),
			'libro-fiados' => MIPOS_Install::ledger_table(),
			'gastos'       => MIPOS_Install::expenses_table(),
			'gastos-lineas' => MIPOS_Install::expense_items_table(),
			'ingresos'     => MIPOS_Install::cash_in_table(),
			'cotizaciones' => MIPOS_Install::quotes_table(),
			'cotizaciones-lineas' => MIPOS_Install::quote_items_table(),
			'historico'    => MIPOS_Install::history_table(),
		);
	}

	/**
	 * Un zip con todas las tablas del plugin en CSV.
	 *
	 * Cada tabla va tal cual, con sus columnas de verdad: esto no es para volver
	 * a importarlo por las pantallas (los formatos de importación son otros),
	 * es la copia que salva los datos si se cae la base.
	 */
	public function backup_all() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_backup_all' );

		$ruta  = wp_tempnam( 'mipos-respaldo' );
		$hecho = self::build_zip( $ruta );

		if ( is_wp_error( $hecho ) ) {
			wp_delete_file( $ruta );
			wp_die( esc_html( $hecho->get_error_message() ), esc_html__( 'Respaldo', 'mipos' ), array( 'back_link' => true ) );
		}

		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename=mipos-respaldo-' . wp_date( 'Y-m-d' ) . '.zip' );
		header( 'Content-Length: ' . filesize( $ruta ) );

		readfile( $ruta ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		wp_delete_file( $ruta );
		exit;
	}

	/**
	 * Arma el zip del respaldo en la ruta que se le diga.
	 *
	 * Sale aparte de `backup_all()` —que además lo manda al navegador— porque el
	 * respaldo automático necesita justo esta mitad: armar el archivo y dejarlo
	 * escrito, sin cabeceras ni `exit`.
	 *
	 * @param string $ruta A dónde escribirlo.
	 * @return array|WP_Error Filas por tabla.
	 */
	public static function build_zip( $ruta ) {
		global $wpdb;

		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error(
				'mipos_no_zip',
				__( 'Este servidor no puede armar archivos ZIP. Descarga los respaldos de a uno desde cada pantalla.', 'mipos' )
			);
		}

		$zip = new ZipArchive();

		if ( true !== $zip->open( $ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			return new WP_Error( 'mipos_no_zip_file', __( 'No se pudo crear el archivo del respaldo.', 'mipos' ) );
		}

		$resumen = array();
		$filas   = array();

		foreach ( self::own_tables() as $nombre => $tabla ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$datos = $wpdb->get_results( "SELECT * FROM {$tabla}", ARRAY_A );
			$total = count( $datos );

			$resumen[]        = $nombre . ': ' . $total;
			$filas[ $nombre ] = $total;

			$salida = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$sep    = mipos_csv_start( $salida );

			if ( $datos ) {
				fputcsv( $salida, array_keys( $datos[0] ), $sep );

				foreach ( $datos as $fila ) {
					fputcsv( $salida, array_map( 'mipos_csv_cell', $fila ), $sep );
				}
			}

			rewind( $salida );
			$zip->addFromString( $nombre . '.csv', stream_get_contents( $salida ) );
			fclose( $salida ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}

		// Una nota dentro del zip: dentro de un año, esto explica qué es.
		$zip->addFromString(
			'LEEME.txt',
			sprintf(
				/* translators: 1: fecha, 2: sitio, 3: resumen de filas */
				__( "Respaldo de mipos del %1\$s.\n\nTienda: %2\$s\n\nSon las tablas propias del plugin en CSV, separadas por punto y coma.\nLos pedidos no van: esos son de WooCommerce y los trae el respaldo del sitio.\n\nFilas por archivo:\n%3\$s\n", 'mipos' ),
				wp_date( 'd-m-Y H:i' ),
				get_bloginfo( 'name' ),
				implode( "\n", $resumen )
			)
		);

		$zip->close();

		return $filas;
	}

	/**
	 * Lee el CSV a un array de filas asociativas.
	 *
	 * @param string $path Ruta temporal.
	 * @param string $type Tipo de importación, para saber qué alias aplicar.
	 * @return array|WP_Error
	 */
	private function read_csv( $path, $type = '' ) {
		$handle = fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		if ( ! $handle ) {
			return new WP_Error( 'mipos_unreadable', __( 'No se pudo leer el archivo.', 'mipos' ) );
		}

		$first = fgets( $handle );

		if ( false === $first ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			return new WP_Error( 'mipos_empty', __( 'El archivo está vacío.', 'mipos' ) );
		}

		// Excel y otras herramientas escriben a veces una primera línea `sep=;`
		// para declarar el separador. Si está, manda sobre la adivinanza de abajo
		// y **no** es la cabecera: hay que saltársela. (Los nuestros ya no la
		// llevan: rompía los acentos — ver `mipos_csv_start()`.)
		$saltar = false;

		if ( preg_match( '/^sep=(.)$/i', trim( preg_replace( '/^\xEF\xBB\xBF/', '', $first ) ), $marca ) ) {
			$delimiter = $marca[1];
			$saltar    = true;
		} else {
			// Excel en español suele exportar con punto y coma.
			$delimiter = ( substr_count( $first, ';' ) > substr_count( $first, ',' ) ) ? ';' : ',';
		}

		rewind( $handle );

		if ( $saltar ) {
			fgets( $handle );
		}

		$header = fgetcsv( $handle, 0, $delimiter );

		if ( ! $header ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			return new WP_Error( 'mipos_no_header', __( 'La primera fila debe tener los nombres de las columnas.', 'mipos' ) );
		}

		$header[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $header[0] );
		$header    = array_map(
			function ( $name ) {
				$name = strtolower( trim( (string) $name ) );
				$name = remove_accents( $name );
				return preg_replace( '/[^a-z0-9_]+/', '_', $name );
			},
			$header
		);

		$rows  = array();
		$line  = $saltar ? 2 : 1;
		$count = 0;

		while ( false !== ( $data = fgetcsv( $handle, 0, $delimiter ) ) ) {
			$line ++;

			if ( 1 === count( $data ) && ( null === $data[0] || '' === trim( (string) $data[0] ) ) ) {
				continue;
			}

			$row = array( '_line' => $line );

			foreach ( $header as $index => $name ) {
				if ( '' === $name ) {
					continue;
				}

				$key   = $this->canonical( $name, $type );
				$value = isset( $data[ $index ] ) ? trim( (string) $data[ $index ] ) : '';

				// Si dos columnas apuntan al mismo campo (por ejemplo dos plugins
				// de costo), gana la primera que traiga algo.
				if ( isset( $row[ $key ] ) && '' !== $row[ $key ] ) {
					continue;
				}

				$row[ $key ] = $value;
			}

			$rows[] = $row;
			$count ++;

			if ( $count >= ( MIPOS_Demo::dueno() ? self::MAX_ROWS_DEMO : self::MAX_ROWS ) ) {
				break;
			}
		}

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		return $rows;
	}

	/**
	 * Traduce nombres de columna habituales al nombre que usa el importador.
	 * Así un export de WooCommerce o de otra app entra sin tener que rearmarlo.
	 *
	 * Los alias van por tipo a propósito: "producto" significa el nombre del
	 * producto en un archivo de costos, pero es una columna propia en el de
	 * ventas históricas. Aplicar todos los alias a todos los archivos hacía
	 * que columnas distintas terminaran pisándose.
	 *
	 * @param string $name Columna normalizada.
	 * @param string $type Tipo de importación.
	 * @return string
	 */
	private function canonical( $name, $type = '' ) {
		$productos = array(
			'post_id'                   => 'id',
			'id_producto'               => 'id',
			'_sku'                      => 'sku',
			'name'                      => 'nombre',
			'title'                     => 'nombre',
			'post_title'                => 'nombre',
			'producto'                  => 'nombre',
			'cost'                      => 'costo',
			'precio_de_costo'           => 'costo',
			'precio_costo'              => 'costo',
			'purchase_price'            => 'costo',
			'_purchase_price'           => 'costo',
			'atum_purchase_price'       => 'costo',
			'meta__atum_purchase_price' => 'costo',
			'_wc_cog_cost'              => 'costo',
			'wc_cog_cost'               => 'costo',
			'meta__wc_cog_cost'         => 'costo',
			'cost_of_goods'             => 'costo',
			'meta__mipos_cost'          => 'costo',
			'codigo_de_barras'          => 'codigo_barras',
			'barcode'                   => 'codigo_barras',
			'ean'                       => 'codigo_barras',
			'ean13'                     => 'codigo_barras',
			'gtin'                      => 'codigo_barras',
			'upc'                       => 'codigo_barras',
			'meta__barcode'             => 'codigo_barras',
			'meta__mipos_barcode'       => 'codigo_barras',
		);

		$clientes = array(
			'name'     => 'nombre',
			'cliente'  => 'nombre',
			'contacto' => 'nombre',
			'phone'    => 'telefono',
			'celular'  => 'telefono',
			'rut'      => 'documento',
			'saldo'    => 'saldo_inicial',
			'deuda'    => 'saldo_inicial',
			'limite'   => 'cupo',
		);

		$gastos = array(
			'date'          => 'fecha',
			'valor'         => 'monto',
			'amount'        => 'monto',
			'detalle'       => 'descripcion',
			'description'   => 'descripcion',
			'supplier'      => 'proveedor',
			'category'      => 'categoria',
			'm_de_pago'     => 'medio_pago',
			'metodo_pago'   => 'medio_pago',
			'forma_de_pago' => 'medio_pago',
		);

		switch ( $type ) {
			case 'productos':
				$map = $productos;
				break;
			case 'clientes':
				$map = $clientes;
				break;
			case 'gastos':
			case 'gastos_historicos':
				$map = $gastos;
				break;
			default:
				// "historico" y "ventas_historicas" traen los nombres exactos.
				$map = array();
				break;
		}

		return isset( $map[ $name ] ) ? $map[ $name ] : $name;
	}

	/**
	 * Convierte "12.500" o "12,5" a número.
	 *
	 * @param string $value Valor del CSV.
	 * @return float
	 */
	private function number( $value ) {
		$value = preg_replace( '/[^0-9,.\-]/', '', (string) $value );

		if ( '' === $value ) {
			return 0.0;
		}

		// Si tiene ambos separadores, el último es el decimal.
		if ( false !== strpos( $value, ',' ) && false !== strpos( $value, '.' ) ) {
			$value = ( strrpos( $value, ',' ) > strrpos( $value, '.' ) )
				? str_replace( '.', '', str_replace( ',', '.', $value ) )
				: str_replace( ',', '', $value );
		} elseif ( false !== strpos( $value, ',' ) ) {
			$value = str_replace( ',', '.', $value );
		}

		return (float) $value;
	}

	/**
	 * Importa clientes.
	 *
	 * @param array $rows    Filas.
	 * @param bool  $dry_run Solo simular.
	 * @return array
	 */
	private function import_clientes( $rows, $dry_run ) {
		global $wpdb;

		$out   = array(
			'created' => 0,
			'updated' => 0,
			'skipped' => 0,
			'errors'  => array(),
			'notes'   => array(),
		);
		$table = MIPOS_Install::customers_table();

		foreach ( $rows as $row ) {
			$name = isset( $row['nombre'] ) ? trim( $row['nombre'] ) : '';

			if ( '' === $name ) {
				$out['skipped'] ++;
				$out['errors'][] = sprintf( __( 'Fila %d: sin nombre.', 'mipos' ), $row['_line'] );
				continue;
			}

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$existing = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE name = %s", $name ) );
			$credit   = isset( $row['fiado'] ) ? in_array( strtolower( $row['fiado'] ), array( 'si', 'sí', 'yes', '1', 'x' ), true ) : false;
			$balance  = isset( $row['saldo_inicial'] ) ? $this->number( $row['saldo_inicial'] ) : 0;

			$data = array(
				'name'           => $name,
				'phone'          => isset( $row['telefono'] ) ? $row['telefono'] : '',
				'document'       => isset( $row['documento'] ) ? $row['documento'] : '',
				'email'          => isset( $row['email'] ) ? $row['email'] : '',
				'address'        => isset( $row['direccion'] ) ? $row['direccion'] : '',
				'notes'          => isset( $row['notas'] ) ? $row['notas'] : '',
				'credit_enabled' => ( $credit || $balance > 0 ) ? 1 : 0,
				'credit_limit'   => isset( $row['cupo'] ) ? $this->number( $row['cupo'] ) : 0,
			);

			if ( $dry_run ) {
				$out[ $existing ? 'updated' : 'created' ] ++;

				// La prueba tiene que contar también qué pasaría con el saldo:
				// es lo único de esta importación que no se deshace solo.
				$actual = $existing ? MIPOS_Customers::balance( $existing ) : 0.0;

				if ( $balance > 0 && 0.0 === $actual ) {
					$out['notes'][] = sprintf( __( '%1$s: se le cargaría un saldo de %2$s', 'mipos' ), $name, mipos_price_text( $balance ) );
				} elseif ( $actual > 0 && $this->overwrite_balance ) {
					$out['notes'][] = sprintf(
						/* translators: 1: cliente, 2: saldo actual, 3: saldo del archivo */
						__( '%1$s: pasaría de %2$s a %3$s', 'mipos' ),
						$name,
						mipos_price_text( $actual ),
						mipos_price_text( $balance )
					);
				} elseif ( $actual > 0 ) {
					$out['notes'][] = sprintf(
						/* translators: 1: cliente, 2: saldo actual */
						__( '%1$s: ya debe %2$s, no se le tocaría el saldo', 'mipos' ),
						$name,
						mipos_price_text( $actual )
					);
				}

				continue;
			}

			$id = MIPOS_Customers::save( $data, $existing );

			if ( is_wp_error( $id ) ) {
				$out['skipped'] ++;
				$out['errors'][] = sprintf( __( 'Fila %1$d: %2$s', 'mipos' ), $row['_line'], $id->get_error_message() );
				continue;
			}

			$out[ $existing ? 'updated' : 'created' ] ++;

			// El saldo inicial solo se carga si la cuenta está en cero, para que
			// reimportar el mismo archivo no duplique la deuda.
			//
			// Con "sobrescribir" encendida el archivo manda: se anota la
			// DIFERENCIA para que la cuenta quede exactamente en el saldo del
			// archivo, sin borrar el historial de movimientos.
			$actual = MIPOS_Customers::balance( $id );

			if ( ! isset( $row['saldo_inicial'] ) || '' === trim( (string) $row['saldo_inicial'] ) ) {
				continue;
			}

			if ( 0.0 === $actual ) {
				if ( $balance > 0 ) {
					MIPOS_Ledger::adjust( $id, $balance, __( 'Saldo inicial importado', 'mipos' ) );
					$out['notes'][] = sprintf( __( '%1$s: saldo inicial de %2$s', 'mipos' ), $name, mipos_price_text( $balance ) );
				}

				continue;
			}

			if ( ! $this->overwrite_balance ) {
				$out['notes'][] = sprintf(
					/* translators: 1: cliente, 2: saldo actual */
					__( '%1$s: ya debía %2$s, no se tocó (marca "reemplazar el saldo" si quieres que mande el archivo)', 'mipos' ),
					$name,
					mipos_price_text( $actual )
				);
				continue;
			}

			$diferencia = mipos_round( $balance - $actual );

			if ( 0.0 === $diferencia ) {
				continue;
			}

			MIPOS_Ledger::adjust(
				$id,
				$diferencia,
				sprintf(
					/* translators: saldo que trae el archivo */
					__( 'Saldo reemplazado por importación: queda en %s', 'mipos' ),
					mipos_price_text( $balance )
				)
			);

			$out['notes'][] = sprintf(
				/* translators: 1: cliente, 2: saldo anterior, 3: saldo nuevo, 4: diferencia */
				__( '%1$s: de %2$s a %3$s (%4$s)', 'mipos' ),
				$name,
				mipos_price_text( $actual ),
				mipos_price_text( $balance ),
				( $diferencia > 0 ? '+' : '-' ) . mipos_price_text( abs( $diferencia ) )
			);
		}

		return $out;
	}

	/**
	 * Importa costos y códigos de barras.
	 *
	 * @param array $rows    Filas.
	 * @param bool  $dry_run Solo simular.
	 * @return array
	 */
	private function import_productos( $rows, $dry_run ) {
		$out = array(
			'created' => 0,
			'updated' => 0,
			'skipped' => 0,
			'errors'  => array(),
			'notes'   => array(),
		);

		foreach ( $rows as $row ) {
			$product = null;

			if ( ! empty( $row['id'] ) ) {
				$product = wc_get_product( (int) $row['id'] );
			}

			if ( ! $product && ! empty( $row['sku'] ) ) {
				$found = MIPOS_Demo::id_por_sku( $row['sku'] );

				if ( $found ) {
					$product = wc_get_product( $found );
				}
			}

			if ( ! $product && ! empty( $row['codigo_barras'] ) ) {
				$found = MIPOS_Barcode::find_product_id( $row['codigo_barras'] );

				if ( $found ) {
					$product = wc_get_product( $found );
				}
			}

			if ( ! $product && ! empty( $row['nombre'] ) ) {
				$match = get_posts(
					MIPOS_Demo::args_productos(
						array(
							'post_type'              => 'product',
							'title'                  => $row['nombre'],
							'posts_per_page'         => 1,
							'fields'                 => 'ids',
							'post_status'            => array( 'publish', 'draft', 'private' ),
							'no_found_rows'          => true,
							'update_post_term_cache' => false,
						)
					)
				);

				if ( ! empty( $match ) ) {
					$product = wc_get_product( (int) $match[0] );
				}
			}

			if ( ! $product ) {
				$out['skipped'] ++;
				$out['errors'][] = sprintf(
					__( 'Fila %1$d: no encontré el producto "%2$s".', 'mipos' ),
					$row['_line'],
					isset( $row['nombre'] ) ? $row['nombre'] : ( isset( $row['sku'] ) ? $row['sku'] : '?' )
				);
				continue;
			}

			$changed = false;

			if ( isset( $row['costo'] ) && '' !== $row['costo'] ) {
				$cost = $this->number( $row['costo'] );

				if ( $cost > 0 ) {
					if ( ! $dry_run ) {
						$product->update_meta_data( MIPOS_Product_Fields::COST_KEY, wc_format_decimal( $cost ) );
					}
					$changed = true;
				}
			}

			if ( ! empty( $row['codigo_barras'] ) ) {
				$other = MIPOS_Barcode::find_product_id( $row['codigo_barras'], $product->get_id() );

				if ( $other ) {
					$out['errors'][] = sprintf(
						__( 'Fila %1$d: el código %2$s ya lo usa otro producto, no se cambió.', 'mipos' ),
						$row['_line'],
						$row['codigo_barras']
					);
				} else {
					if ( ! $dry_run ) {
						$product->update_meta_data( MIPOS_Product_Fields::BARCODE_KEY, sanitize_text_field( $row['codigo_barras'] ) );
					}
					$changed = true;
				}
			}

			if ( ! $changed ) {
				$out['skipped'] ++;
				continue;
			}

			if ( ! $dry_run ) {
				$product->save();
			}

			$out['updated'] ++;
		}

		return $out;
	}

	/**
	 * Importa gastos que vienen del sistema anterior. Quedan marcados para que
	 * Reportes no los reste.
	 *
	 * @param array $rows    Filas.
	 * @param bool  $dry_run Solo simular.
	 * @return array
	 */
	private function import_gastos_historicos( $rows, $dry_run ) {
		return $this->import_gastos( $rows, $dry_run, MIPOS_Expenses::IMPORTED );
	}

	/**
	 * Importa gastos.
	 *
	 * @param array  $rows    Filas.
	 * @param bool   $dry_run Solo simular.
	 * @param string $source  Origen a guardar ('' = gasto propio).
	 * @return array
	 */
	private function import_gastos( $rows, $dry_run, $source = '' ) {
		$out = array(
			'created' => 0,
			'updated' => 0,
			'skipped' => 0,
			'errors'  => array(),
			'notes'   => array(),
		);

		$sum = 0.0;

		foreach ( $rows as $row ) {
			$amount = isset( $row['monto'] ) ? $this->number( $row['monto'] ) : 0;

			if ( $amount <= 0 ) {
				$out['skipped'] ++;
				$out['errors'][] = sprintf( __( 'Fila %d: monto vacío o inválido.', 'mipos' ), $row['_line'] );
				continue;
			}

			if ( $dry_run ) {
				$out['created'] ++;
				$sum += $amount;
				continue;
			}

			$id = MIPOS_Expenses::save(
				array(
					'date'        => isset( $row['fecha'] ) ? $row['fecha'] : '',
					'category'    => isset( $row['categoria'] ) ? $row['categoria'] : 'otros',
					'description' => isset( $row['descripcion'] ) ? $row['descripcion'] : '',
					'supplier'    => isset( $row['proveedor'] ) ? $row['proveedor'] : '',
					'amount'      => $amount,
					'method'      => isset( $row['medio_pago'] ) ? $row['medio_pago'] : '',
					'source'      => $source,
				)
			);

			if ( is_wp_error( $id ) ) {
				$out['skipped'] ++;
				$out['errors'][] = sprintf( __( 'Fila %1$d: %2$s', 'mipos' ), $row['_line'], $id->get_error_message() );
				continue;
			}

			$out['created'] ++;
			$sum += $amount;
		}

		if ( $sum > 0 ) {
			$out['notes'][] = sprintf( __( 'Total cargado: %s', 'mipos' ), mipos_price_text( $sum ) );
		}

		return $out;
	}

	/**
	 * Importa el historial de ventas y gastos de otro sistema.
	 *
	 * @param array $rows    Filas.
	 * @param bool  $dry_run Solo simular.
	 * @return array
	 */
	private function import_historico( $rows, $dry_run ) {
		$out = array(
			'created' => 0,
			'updated' => 0,
			'skipped' => 0,
			'errors'  => array(),
			'notes'   => array(),
		);

		$valid_types = array_keys( MIPOS_History::types() );

		foreach ( $rows as $row ) {
			$date = isset( $row['fecha'] ) ? trim( $row['fecha'] ) : '';
			$type = isset( $row['tipo'] ) ? sanitize_key( $row['tipo'] ) : '';
			$year = isset( $row['anio'] ) ? absint( $row['anio'] ) : 0;
			$line = isset( $row['linea'] ) ? absint( $row['linea'] ) : 0;

			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
				$out['skipped'] ++;
				$out['errors'][] = sprintf( __( 'Fila %d: fecha inválida, debe ser AAAA-MM-DD.', 'mipos' ), $row['_line'] );
				continue;
			}

			if ( ! in_array( $type, $valid_types, true ) ) {
				$out['skipped'] ++;
				$out['errors'][] = sprintf( __( 'Fila %1$d: tipo "%2$s" no reconocido.', 'mipos' ), $row['_line'], isset( $row['tipo'] ) ? $row['tipo'] : '' );
				continue;
			}

			if ( ! $year || ! $line ) {
				$out['skipped'] ++;
				$out['errors'][] = sprintf( __( 'Fila %d: le falta "anio" o "linea".', 'mipos' ), $row['_line'] );
				continue;
			}

			$exists = MIPOS_History::exists( $year, $line );

			if ( ! $dry_run ) {
				$saved = MIPOS_History::save_row(
					array(
						'date'           => $date,
						'type'           => $type,
						'description'    => isset( $row['descripcion'] ) ? $row['descripcion'] : '',
						'contact'        => isset( $row['contraparte'] ) ? $row['contraparte'] : '',
						'payment_method' => isset( $row['medio_pago'] ) ? $row['medio_pago'] : '',
						'amount'         => isset( $row['monto'] ) ? $this->number( $row['monto'] ) : 0,
						'source_year'    => $year,
						'line_no'        => $line,
					)
				);

				if ( false === $saved ) {
					$out['skipped'] ++;
					$out['errors'][] = sprintf( __( 'Fila %d: la base de datos rechazó el movimiento y no se guardó.', 'mipos' ), $row['_line'] );
					continue;
				}
			}

			$out[ $exists ? 'updated' : 'created' ] ++;
		}

		return $out;
	}

	/**
	 * Importa las ventas del sistema anterior creando pedidos de WooCommerce.
	 *
	 * Son miles de pedidos, así que no caben en una sola petición: se arma una
	 * cola y se procesa por tandas, mostrando el avance.
	 *
	 * @param array $rows    Filas.
	 * @param bool  $dry_run Solo simular.
	 * @return array
	 */
	private function import_ventas_historicas( $rows, $dry_run ) {
		$out = array(
			'created' => 0,
			'updated' => 0,
			'skipped' => 0,
			'errors'  => array(),
			'notes'   => array(),
		);

		$ventas = array();

		foreach ( $rows as $row ) {
			$anio  = isset( $row['anio'] ) ? absint( $row['anio'] ) : 0;
			$linea = isset( $row['linea'] ) ? absint( $row['linea'] ) : 0;
			$fecha = isset( $row['fecha'] ) ? trim( $row['fecha'] ) : '';

			if ( ! $anio || ! $linea ) {
				$out['skipped'] ++;
				$out['errors'][] = sprintf( __( 'Fila %d: le falta "anio" o "linea".', 'mipos' ), $row['_line'] );
				continue;
			}

			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $fecha ) ) {
				$out['skipped'] ++;
				$out['errors'][] = sprintf( __( 'Fila %d: fecha inválida, debe ser AAAA-MM-DD.', 'mipos' ), $row['_line'] );
				continue;
			}

			$key = $anio . '-' . $linea;

			if ( ! isset( $ventas[ $key ] ) ) {
				$ventas[ $key ] = array(
					'date'     => $fecha . ' 12:00:00',
					'method'   => isset( $row['medio_pago'] ) ? sanitize_key( $row['medio_pago'] ) : '',
					'customer' => isset( $row['cliente'] ) ? sanitize_text_field( $row['cliente'] ) : '',
					'lines'    => array(),
				);
			}

			$ventas[ $key ]['lines'][] = array(
				'name'       => isset( $row['producto'] ) ? sanitize_text_field( $row['producto'] ) : __( 'Producto', 'mipos' ),
				'product_id' => isset( $row['producto_id'] ) ? absint( $row['producto_id'] ) : 0,
				'qty'        => isset( $row['cantidad'] ) ? max( 1, absint( $row['cantidad'] ) ) : 1,
				'total'      => isset( $row['total_linea'] ) ? $this->number( $row['total_linea'] ) : 0,
				'cost'       => isset( $row['costo_unitario'] ) ? $this->number( $row['costo_unitario'] ) : 0,
			);
		}

		if ( $dry_run ) {
			$hechas = MIPOS_History_Orders::imported_keys();
			$nuevas = 0;

			foreach ( $ventas as $key => $venta ) {
				if ( isset( $hechas[ $key ] ) ) {
					$out['updated'] ++;
				} else {
					$nuevas ++;
				}
			}

			$out['created'] = $nuevas;
			$out['notes'][] = sprintf(
				/* translators: 1: orders to create, 2: lines */
				__( 'Se crearían %1$d pedidos a partir de %2$d líneas.', 'mipos' ),
				$nuevas,
				count( $rows )
			);
			$out['notes'][] = __( 'No se descuenta stock ni se envían correos.', 'mipos' );

			return $out;
		}

		MIPOS_Demo::opcion_set( 'mipos_hist_queue', $ventas, false );
		MIPOS_Demo::opcion_set(
			'mipos_hist_progress',
			array(
				'total'   => count( $ventas ),
				'created' => 0,
				'skipped' => $out['skipped'],
				'errors'  => $out['errors'],
			),
			false
		);

		$this->run_queue();
	}

	/**
	 * Siguiente tanda, llamada por la página de avance.
	 */
	public function continue_queue() {
		check_admin_referer( 'mipos_hist_continue' );
		$this->run_queue();
	}

	/**
	 * Procesa una tanda de la cola. Si queda trabajo muestra el avance y
	 * recarga; si terminó, va a la pantalla de resultado.
	 */
	public function run_queue() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		$queue    = MIPOS_Demo::opcion_get( 'mipos_hist_queue', array() );
		$progress = MIPOS_Demo::opcion_get(
			'mipos_hist_progress',
			array(
				'total'   => 0,
				'created' => 0,
				'skipped' => 0,
				'errors'  => array(),
			)
		);

		MIPOS_History_Orders::quiet_mode();

		$hechas = MIPOS_History_Orders::imported_keys();
		$inicio = time();
		$nuevas = array();

		while ( ! empty( $queue ) && ( time() - $inicio ) < 15 ) {
			$key   = key( $queue );
			$venta = $queue[ $key ];
			unset( $queue[ $key ] );

			if ( isset( $hechas[ $key ] ) ) {
				$progress['skipped'] ++;
				continue;
			}

			$id = MIPOS_History_Orders::create( $key, $venta );

			if ( is_wp_error( $id ) ) {
				$progress['skipped'] ++;

				if ( count( $progress['errors'] ) < 50 ) {
					$progress['errors'][] = sprintf( __( 'Venta %1$s: %2$s', 'mipos' ), $key, $id->get_error_message() );
				}
				continue;
			}

			$nuevas[] = $key;
			$progress['created'] ++;
		}

		MIPOS_History_Orders::remember_many( $nuevas );
		MIPOS_Demo::opcion_set( 'mipos_hist_queue', $queue, false );
		MIPOS_Demo::opcion_set( 'mipos_hist_progress', $progress, false );

		if ( ! empty( $queue ) ) {
			$this->render_progress( count( $queue ), $progress );
		}

		MIPOS_Demo::opcion_borrar( 'mipos_hist_queue' );
		MIPOS_Demo::opcion_borrar( 'mipos_hist_progress' );

		$this->finish(
			array(
				'created' => $progress['created'],
				'updated' => 0,
				'skipped' => $progress['skipped'],
				'errors'  => $progress['errors'],
				'notes'   => array(
					sprintf(
						/* translators: number of orders */
						__( 'Se crearon %d pedidos con el historial de ventas. Ya puedes ver esos períodos en Reportes.', 'mipos' ),
						$progress['created']
					),
				),
				'type'    => __( 'Ventas del sistema anterior', 'mipos' ),
				'dry_run' => false,
				'total'   => $progress['total'],
			)
		);
	}

	/**
	 * Página de avance que se recarga sola hasta terminar.
	 *
	 * @param int   $quedan   Ventas pendientes.
	 * @param array $progress Estado.
	 */
	private function render_progress( $quedan, $progress ) {
		$hechas = (int) $progress['created'] + (int) $progress['skipped'];
		$total  = max( 1, (int) $progress['total'] );
		$pct    = min( 100, round( $hechas / $total * 100 ) );

		$args = array( 'action' => 'mipos_hist_continue' );

		if ( ! empty( $_REQUEST['mipos_modal'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$args['mipos_modal'] = 1;
		}

		$url = wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), 'mipos_hist_continue' );

		nocache_headers();
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta http-equiv="refresh" content="1;url=<?php echo esc_url( $url ); ?>">
	<title><?php esc_html_e( 'Importando ventas…', 'mipos' ); ?></title>
	<style>
		body { font-family: -apple-system, "Segoe UI", Roboto, sans-serif; background: #f6f7f7; color: #1d2327; padding: 60px 20px; text-align: center; }
		.caja { max-width: 460px; margin: 0 auto; background: #fff; border: 1px solid #dcdcde; border-radius: 8px; padding: 28px; }
		h1 { font-size: 18px; margin: 0 0 6px; }
		p { color: #50575e; margin: 6px 0; }
		.barra { background: #e7e9ec; border-radius: 999px; height: 12px; overflow: hidden; margin: 18px 0 10px; }
		.barra span { display: block; height: 100%; background: #1f8a70; width: <?php echo (int) $pct; ?>%; }
		strong { font-size: 26px; display: block; margin-top: 4px; }
	</style>
</head>
<body>
	<div class="caja">
		<h1><?php esc_html_e( 'Creando los pedidos del historial', 'mipos' ); ?></h1>
		<div class="barra"><span></span></div>
		<strong><?php echo (int) $pct; ?>%</strong>
		<p>
			<?php
			printf(
				/* translators: 1: done, 2: total */
				esc_html__( '%1$d de %2$d ventas procesadas', 'mipos' ),
				(int) $hechas,
				(int) $progress['total']
			);
			?>
		</p>
		<p><?php esc_html_e( 'No cierres esta pestaña. La página sigue sola.', 'mipos' ); ?></p>
	</div>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Descarga el costo y el código de barras de todos los productos.
	 *
	 * Sale con las mismas columnas que lee el importador de "Costos y códigos
	 * de barras", así que este mismo archivo sirve para volver atrás: se sube
	 * por esa pantalla y cada producto recupera lo que tenía.
	 *
	 * Hace falta porque el exportador de WooCommerce no incluye estos dos
	 * datos: son campos propios del plugin.
	 */
	public function backup_costs() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_backup_costs' );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=respaldo-costos-' . wp_date( 'Y-m-d' ) . '.csv' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$sep = mipos_csv_start( $out );

		fputcsv( $out, array( 'id', 'sku', 'codigo_barras', 'nombre', 'costo' ), $sep );

		// Por tandas: una tienda con muchos productos no cabe en memoria de una.
		$pagina = 1;

		do {
			$productos = wc_get_products(
				array(
					'limit'    => 200,
					'page'     => $pagina,
					'orderby'  => 'ID',
					'order'    => 'ASC',
					'status'   => array( 'publish', 'private', 'draft' ),
					'type'     => array( 'simple', 'variation' ),
				)
			);

			foreach ( $productos as $producto ) {
				fputcsv(
					$out,
					array(
						$producto->get_id(),
						mipos_csv_cell( $producto->get_sku() ),
						mipos_csv_cell( mipos_get_product_barcode( $producto ) ),
						mipos_csv_cell( wp_strip_all_tags( $producto->get_name() ) ),
						mipos_csv_number( mipos_get_product_cost( $producto ) ),
					),
					$sep
				);
			}

			$pagina++;
		} while ( count( $productos ) === 200 );

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/**
	 * Descarga una plantilla vacía.
	 */
	public function template() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para descargar esto.', 'mipos' ) );
		}

		$type  = isset( $_GET['tipo'] ) ? sanitize_key( wp_unslash( $_GET['tipo'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$types = self::types();

		if ( ! isset( $types[ $type ] ) ) {
			wp_die( esc_html__( 'Plantilla no encontrada.', 'mipos' ) );
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=mipos-' . $type . '.csv' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$sep = mipos_csv_start( $out );

		fputcsv( $out, $types[ $type ]['columns'], $sep );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/**
	 * Guarda el resultado y vuelve a la pantalla.
	 *
	 * @param array $result Resumen.
	 */
	private function finish( $result ) {
		set_transient( 'mipos_import_' . get_current_user_id(), $result, 300 );

		$args = array( 'page' => 'mipos-importar' );

		if ( ! empty( $_POST['mipos_modal'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$args['mipos_modal'] = 1;
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}
}
