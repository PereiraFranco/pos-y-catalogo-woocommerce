<?php
/**
 * Abonos: toda la plata que entró a pagar fiados, en una lista que se filtra.
 *
 * Hasta acá un abono se veía en dos sitios y en ninguno entero: Reportes da el
 * total del período y los diez clientes que más pusieron, y la ficha del cliente
 * da los de uno solo. "¿Quién me abonó el martes por transferencia?" no tenía
 * dónde contestarse.
 *
 * **La definición es la de Reportes, a propósito y al pie de la letra**:
 * `type = 'payment'` y la fecha del movimiento entre las 00:00:00 del primer
 * día y las 23:59:59 del último. Con el mismo período y sin otros filtros, el
 * total de esta pantalla es el "+ $X en abonos" de la tarjeta "Plata que entró"
 * al peso, y el número de clientes es el de "Quién abonó". Si algún día una de
 * las dos cambia de criterio, la otra tiene que cambiar con ella: de eso
 * depende que los enlaces de Reportes lleven a una lista que suma lo mismo que
 * el número que se tocó.
 *
 * El monto es lo que **bajó la deuda**, no lo que el cliente pasó por el
 * mostrador: si pagó $10.000 una deuda de $7.500, el abono es de $7.500 y la
 * nota dice "Pagó $10.000, vuelto $2.500". Es lo que se queda en el cajón y lo
 * mismo que cuenta el corte de caja.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * El listado de abonos.
 */
class MIPOS_Payments {

	/**
	 * Filas por página.
	 */
	const POR_PAGINA = 50;

	/**
	 * Slug de la pantalla.
	 */
	const PAGINA = 'mipos-abonos';

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_post_mipos_payments_csv', array( $this, 'export_csv' ) );
	}

	/**
	 * Con qué se puede pagar un abono.
	 *
	 * Los del POS menos el fiado: pagar una deuda con la cuenta del cliente no
	 * significa nada.
	 *
	 * @return array clave => etiqueta.
	 */
	public static function methods() {
		$medios = mipos_payment_methods();

		unset( $medios['fiado'] );

		return $medios;
	}

	/**
	 * Los filtros, leídos de la URL.
	 *
	 * **Una sola lectura para la pantalla y para la planilla**: si cada una
	 * leyera los suyos, un día el CSV traería otra cosa que lo que se está
	 * mirando y nadie sabría por qué no cuadran.
	 *
	 * @param array|null $src De dónde leer. Por omisión, `$_GET`.
	 * @return array from, to, key, cliente, s, medio, min, max, quien, por.
	 */
	public static function filters( $src = null ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$src = null === $src ? $_GET : (array) $src;

		$texto = static function ( $clave ) use ( $src ) {
			return isset( $src[ $clave ] ) && is_scalar( $src[ $clave ] )
				? sanitize_text_field( wp_unslash( (string) $src[ $clave ] ) )
				: '';
		};

		// El período por omisión es "este mes", como en Gastos: es un libro de
		// plata y se mira por meses. Desde Reportes se llega siempre con el
		// período puesto.
		$periodo = MIPOS_Reports::resolve_range(
			'' !== $texto( 'range' ) ? sanitize_key( $texto( 'range' ) ) : 'month',
			$texto( 'from' ),
			$texto( 'to' )
		);

		$medio = sanitize_key( $texto( 'medio' ) );

		if ( ! isset( self::methods()[ $medio ] ) ) {
			$medio = '';
		}

		$min = self::monto( $texto( 'min' ) );
		$max = self::monto( $texto( 'max' ) );

		// Al revés se dan vuelta, igual que las fechas: un filtro que no
		// devuelve nada por haberlos escrito en el orden contrario no le sirve
		// a nadie.
		if ( '' !== $min && '' !== $max && $min > $max ) {
			$cambio = $min;
			$min    = $max;
			$max    = $cambio;
		}

		return array(
			'from'    => $periodo['from'],
			'to'      => $periodo['to'],
			'key'     => $periodo['key'],
			'cliente' => absint( $texto( 'cliente' ) ),
			's'       => $texto( 's' ),
			'medio'   => $medio,
			'min'     => $min,
			'max'     => $max,
			'quien'   => absint( $texto( 'quien' ) ),
			'por'     => sanitize_key( $texto( 'por' ) ),
		);
	}

	/**
	 * Un monto escrito en el filtro, o vacío si no hay filtro.
	 *
	 * `wc_format_decimal()` **no rechaza el signo** (trampa 81): sin esto, un
	 * `-500` en "desde" filtraba por montos negativos, que no existen, y la
	 * lista salía vacía sin que se entendiera por qué. Cero o menos es lo mismo
	 * que no poner nada.
	 *
	 * @param string $raw Lo que vino.
	 * @return float|string
	 */
	private static function monto( $raw ) {
		$raw = trim( (string) $raw );

		if ( '' === $raw ) {
			return '';
		}

		$n = (float) wc_format_decimal( $raw );

		return $n > 0 ? $n : '';
	}

	/**
	 * ¿Hay algún filtro puesto, aparte del período?
	 *
	 * @param array $f Filtros.
	 * @return bool
	 */
	public static function filtered( $f ) {
		return $f['cliente'] || '' !== $f['s'] || '' !== $f['medio'] || '' !== $f['min'] || '' !== $f['max'] || $f['quien'];
	}

	/**
	 * El WHERE de los filtros. **El único sitio que lo arma**: lo usan la
	 * lista, el conteo, los totales y la planilla, y escrito cuatro veces un
	 * día una de las cuatro contaría otra cosa (trampas 52 y 83).
	 *
	 * @param array $f      Filtros.
	 * @param array $params Se le agregan los valores, en orden.
	 * @return string
	 */
	private static function where( $f, &$params ) {
		global $wpdb;

		// Lo mismo que cuenta Reportes: ver el comentario de la clase.
		$where    = array( "l.type = 'payment'", 'l.created_at BETWEEN %s AND %s' );
		$params[] = $f['from'] . ' 00:00:00';
		$params[] = $f['to'] . ' 23:59:59';

		if ( $f['cliente'] ) {
			$where[]  = 'l.customer_id = %d';
			$params[] = (int) $f['cliente'];
		}

		if ( '' !== $f['s'] ) {
			// El nombre, el teléfono y el RUT del cliente, y la nota del abono,
			// que es donde queda "Pagó $10.000, vuelto $2.500" o lo que se haya
			// escrito a mano ("pagó la hija").
			$like    = '%' . $wpdb->esc_like( $f['s'] ) . '%';
			$where[] = '( c.name LIKE %s OR c.phone LIKE %s OR c.document LIKE %s OR l.note LIKE %s )';
			array_push( $params, $like, $like, $like, $like );
		}

		if ( '' !== $f['medio'] ) {
			$where[]  = 'l.method = %s';
			$params[] = $f['medio'];
		}

		// El monto se guarda en negativo —baja la deuda—, así que se compara
		// con el signo dado vuelta.
		if ( '' !== $f['min'] ) {
			$where[]  = '-l.amount >= %f';
			$params[] = (float) $f['min'];
		}

		if ( '' !== $f['max'] ) {
			$where[]  = '-l.amount <= %f';
			$params[] = (float) $f['max'];
		}

		if ( $f['quien'] ) {
			$where[]  = 'l.created_by = %d';
			$params[] = (int) $f['quien'];
		}

		return implode( ' AND ', $where );
	}

	/**
	 * El FROM con el cliente y quien lo anotó.
	 *
	 * **LEFT JOIN y no INNER**: el total de Reportes (`ledger_summary()`) no
	 * cruza con los clientes, así que un abono cuyo cliente ya no estuviera
	 * contaría allá y desaparecería acá. Hoy no pasa —borrar un cliente borra su
	 * libro—, pero si algún día pasa, los dos números tienen que seguir dando lo
	 * mismo y la fila sale con el cliente en blanco.
	 *
	 * @return string
	 */
	private static function from() {
		global $wpdb;

		return MIPOS_Install::ledger_table() . ' l
			LEFT JOIN ' . MIPOS_Install::customers_table() . ' c ON c.id = l.customer_id
			LEFT JOIN ' . $wpdb->users . ' u ON u.ID = l.created_by';
	}

	/**
	 * Las columnas por las que se ordena.
	 *
	 * @return array clave => dirección de la primera vez.
	 */
	public static function sort_columns() {
		return array(
			'fecha'   => 'desc',
			'cliente' => 'asc',
			'monto'   => 'desc',
		);
	}

	/**
	 * El ORDER BY de `columna_direccion`. De la URL nunca sale SQL: la columna
	 * se busca en un mapa.
	 *
	 * @param string $por columna_direccion.
	 * @return string
	 */
	private static function order_by( $por ) {
		$mapa = array(
			'fecha'   => 'l.created_at',
			'cliente' => 'c.name',
			// En positivo: "de mayor a menor" tiene que ser el abono más grande
			// primero, y en el libro el más grande es el más negativo.
			'monto'   => '-l.amount',
		);

		$orden = mipos_parse_sort( $por, self::sort_columns(), 'fecha' );
		$dir   = 'asc' === $orden['dir'] ? 'ASC' : 'DESC';

		// El id desempata: sin él, dos abonos de la misma hora pueden salir en
		// distinto orden en cada carga y uno aparecer en dos páginas.
		return $mapa[ $orden['columna'] ] . ' ' . $dir . ', l.id ' . $dir;
	}

	/**
	 * Una página de abonos.
	 *
	 * @param array $f      Filtros.
	 * @param int   $limit  Cuántos.
	 * @param int   $offset Desde cuál.
	 * @return array
	 */
	public static function search( $f, $limit = self::POR_PAGINA, $offset = 0 ) {
		global $wpdb;

		$params = array();
		$where  = self::where( $f, $params );

		$params[] = (int) $limit;
		$params[] = (int) $offset;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'SELECT l.id, l.customer_id, l.amount, l.method, l.note, l.created_by, l.created_at,
					c.name AS cliente, c.phone AS telefono, c.document AS rut,
					u.display_name AS quien
				FROM ' . self::from() . '
				WHERE ' . $where . '
				ORDER BY ' . self::order_by( $f['por'] ) . '
				LIMIT %d OFFSET %d',
				$params
			)
		);
	}

	/**
	 * Cuántos abonos, cuánta plata y de cuántos clientes, **sin tope de
	 * página**, más el reparto por medio de pago.
	 *
	 * Dos consultas y no una: el reparto agrupa y el total no.
	 *
	 * @param array $f Filtros.
	 * @return array abonos, clientes, total, medios (clave => total y abonos).
	 */
	public static function summary( $f ) {
		global $wpdb;

		$params = array();
		$where  = self::where( $f, $params );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$fila = $wpdb->get_row(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'SELECT COUNT(*) AS abonos, COUNT( DISTINCT l.customer_id ) AS clientes,
					COALESCE( SUM( -l.amount ), 0 ) AS total
				FROM ' . self::from() . '
				WHERE ' . $where,
				$params
			)
		);

		$params = array();
		$where  = self::where( $f, $params );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$grupos = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'SELECT l.method, COUNT(*) AS abonos, COALESCE( SUM( -l.amount ), 0 ) AS total
				FROM ' . self::from() . '
				WHERE ' . $where . '
				GROUP BY l.method
				ORDER BY total DESC',
				$params
			)
		);

		$medios = array();

		foreach ( (array) $grupos as $g ) {
			$medios[ (string) $g->method ] = array(
				'total'  => mipos_round( (float) $g->total ),
				'abonos' => (int) $g->abonos,
			);
		}

		return array(
			'abonos'   => $fila ? (int) $fila->abonos : 0,
			'clientes' => $fila ? (int) $fila->clientes : 0,
			'total'    => $fila ? mipos_round( (float) $fila->total ) : 0.0,
			'medios'   => $medios,
		);
	}

	/**
	 * Cómo quedó la cuenta de cada cliente justo después de cada abono.
	 *
	 * **La misma cuenta que el comprobante** (`MIPOS_Ledger::balance_at()`):
	 * suma por orden de anotación (`id`) y no por fecha. Un abono se puede
	 * fechar hacia atrás, y lo que se le prometió al cliente en su papel es
	 * "cuando lo anoté, tu cuenta quedó en tanto". Si esta columna dijera otra
	 * cosa, la lista y el comprobante del mismo abono no coincidirían.
	 *
	 * **Una consulta para la página entera**, no una por fila. Se trocea de a
	 * 500 para la planilla, que puede traer miles.
	 *
	 * @param array $filas Abonos, con id y customer_id.
	 * @return array id => saldo.
	 */
	public static function balances_after( $filas ) {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'intval', wp_list_pluck( (array) $filas, 'id' ) ) ) ) );
		$out = array();

		if ( ! $ids ) {
			return $out;
		}

		$tabla = MIPOS_Install::ledger_table();

		foreach ( array_chunk( $ids, 500 ) as $tanda ) {
			$marcas = implode( ',', array_fill( 0, count( $tanda ), '%d' ) );

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT p.id, COALESCE( SUM( m.amount ), 0 ) AS saldo
					FROM {$tabla} p
					INNER JOIN {$tabla} m ON m.customer_id = p.customer_id AND m.id <= p.id
					WHERE p.id IN ( {$marcas} )
					GROUP BY p.id",
					$tanda
				)
			);

			foreach ( (array) $rows as $row ) {
				$out[ (int) $row->id ] = mipos_round( (float) $row->saldo );
			}
		}

		return $out;
	}

	/**
	 * Quiénes han anotado abonos, para el filtro "Registró".
	 *
	 * El filtro solo se ofrece si son dos o más: con una sola persona en la
	 * caja sería un desplegable de una opción.
	 *
	 * @return array id => nombre.
	 */
	public static function users() {
		global $wpdb;

		$tabla = MIPOS_Install::ledger_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col( "SELECT DISTINCT created_by FROM {$tabla} WHERE type = 'payment' AND created_by > 0" );
		$out = array();

		foreach ( array_map( 'intval', (array) $ids ) as $id ) {
			$user = get_userdata( $id );

			if ( $user ) {
				$out[ $id ] = $user->display_name;
			}
		}

		asort( $out );

		return $out;
	}

	/**
	 * El día del primer abono de un cliente, para ofrecer "todos sus abonos".
	 *
	 * @param int $customer_id Cliente.
	 * @return string Y-m-d, o vacío si nunca abonó.
	 */
	public static function first_date( $customer_id ) {
		global $wpdb;

		$tabla = MIPOS_Install::ledger_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$fecha = $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT MIN( created_at ) FROM {$tabla} WHERE type = 'payment' AND customer_id = %d",
				(int) $customer_id
			)
		);

		return $fecha ? substr( (string) $fecha, 0, 10 ) : '';
	}

	/**
	 * La dirección de la pantalla, respetando la ventana.
	 *
	 * @param array $args Parámetros.
	 * @return string
	 */
	public static function url( $args = array() ) {
		return MIPOS_Modal::url( self::PAGINA, $args );
	}

	/**
	 * Lo que tiene que llevar un enlace para abrir la pantalla en un período.
	 *
	 * Un período de los de siempre viaja por su nombre —`range=month`— para que
	 * la pantalla de llegada lo marque como elegido; uno a medida, con sus dos
	 * fechas. Es el que usan los enlaces de Reportes: el que toca "$45.000 en
	 * abonos" tiene que llegar a una lista que sume $45.000.
	 *
	 * @param array $period from, to, key, como los da `resolve_range()`.
	 * @return array
	 */
	public static function period_args( $period ) {
		$presets = MIPOS_Reports::presets();

		if ( isset( $period['key'] ) && isset( $presets[ $period['key'] ] ) ) {
			return array( 'range' => $period['key'] );
		}

		return array(
			'range' => 'custom',
			'from'  => $period['from'],
			'to'    => $period['to'],
		);
	}

	/**
	 * La planilla de lo que se está mirando.
	 *
	 * El período viaja con sus dos fechas y no por su nombre: "este mes"
	 * apretado el 31 a las 23:59 y bajado a las 00:01 sería otro mes.
	 *
	 * @param array $f Filtros.
	 * @return string
	 */
	public static function csv_url( $f ) {
		$args = array(
			'action' => 'mipos_payments_csv',
			'range'  => 'custom',
			'from'   => $f['from'],
			'to'     => $f['to'],
		);

		foreach ( array( 'cliente', 's', 'medio', 'min', 'max', 'quien', 'por' ) as $clave ) {
			if ( '' !== (string) $f[ $clave ] && '0' !== (string) $f[ $clave ] ) {
				$args[ $clave ] = $f[ $clave ];
			}
		}

		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), 'mipos_payments_csv' );
	}

	/**
	 * Los abonos filtrados, en una planilla: una fila por abono y el total al
	 * final.
	 *
	 * Trae lo mismo que la pantalla y en el mismo orden, sin el corte de
	 * página. El tope de 20.000 filas está para que un enlace con el período
	 * mal puesto no se lleve el servidor; un negocio de barrio no llega.
	 */
	public function export_csv() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_payments_csv' );

		$f     = self::filters();
		$filas = self::search( $f, 20000, 0 );
		$saldo = self::balances_after( $filas );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=abonos-' . $f['from'] . '-a-' . $f['to'] . '.csv' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$sep = mipos_csv_start( $out );

		fputcsv(
			$out,
			array(
				__( 'Fecha', 'mipos' ),
				__( 'Hora', 'mipos' ),
				__( 'Cliente', 'mipos' ),
				__( 'Teléfono', 'mipos' ),
				__( 'RUT', 'mipos' ),
				__( 'Monto', 'mipos' ),
				__( 'Medio de pago', 'mipos' ),
				__( 'Nota', 'mipos' ),
				__( 'Quedó debiendo', 'mipos' ),
				__( 'Registró', 'mipos' ),
			),
			$sep
		);

		$total = 0.0;

		foreach ( $filas as $fila ) {
			$monto  = -(float) $fila->amount;
			$total += $monto;

			fputcsv(
				$out,
				array(
					mysql2date( 'd-m-Y', $fila->created_at ),
					mysql2date( 'H:i', $fila->created_at ),
					mipos_csv_cell( (string) $fila->cliente ),
					mipos_csv_cell( (string) $fila->telefono ),
					mipos_csv_cell( (string) $fila->rut ),
					mipos_csv_number( $monto ),
					mipos_csv_cell( mipos_payment_method_label( $fila->method ) ),
					mipos_csv_cell( (string) $fila->note ),
					isset( $saldo[ (int) $fila->id ] ) ? mipos_csv_number( $saldo[ (int) $fila->id ] ) : '',
					mipos_csv_cell( (string) $fila->quien ),
				),
				$sep
			);
		}

		fputcsv(
			$out,
			array(
				'',
				'',
				mipos_csv_cell(
					sprintf(
						/* translators: cuántos abonos */
						__( 'TOTAL de %s abonos', 'mipos' ),
						number_format_i18n( count( $filas ) )
					)
				),
				'',
				'',
				mipos_csv_number( $total ),
				'',
				'',
				'',
				'',
			),
			$sep
		);

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
}
