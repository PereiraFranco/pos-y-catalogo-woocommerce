<?php
/**
 * Documento de deuda: lo que un cliente debe, en una hoja para entregarle o
 * mandarle.
 *
 * Responde la pregunta que hace el cliente en el mostrador: cuánto debo, de
 * qué compras viene, y qué he ido abonando. Antes había que dictárselo.
 *
 * Es una hoja A4 que el navegador imprime o guarda como PDF, usando el molde
 * compartido de MIPOS_Doc. Sin librerías.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Arma e imprime el estado de cuenta de un cliente.
 */
class MIPOS_Debt_Doc {

	/**
	 * Cuántos movimientos se listan. Más que esto deja de ser un documento
	 * para entregar y pasa a ser un informe.
	 */
	const MAX_MOVIMIENTOS = 60;

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_post_mipos_customer_debt', array( $this, 'output' ) );
		add_action( 'admin_post_mipos_debts_report', array( $this, 'output_list' ) );
		add_action( 'admin_post_mipos_debts_csv', array( $this, 'output_list_csv' ) );
	}

	/**
	 * URL firmada del documento.
	 *
	 * El nonce va atado al cliente, como el de la boleta va atado al pedido:
	 * así una URL no sirve para ver la deuda de otro.
	 *
	 * @param int $customer_id Cliente.
	 * @return string
	 */
	public static function url( $customer_id ) {
		return add_query_arg(
			array(
				'action'      => 'mipos_customer_debt',
				'customer_id' => (int) $customer_id,
				'_wpnonce'    => wp_create_nonce( 'mipos_customer_debt_' . (int) $customer_id ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Todo lo que necesita el documento.
	 *
	 * @param int $customer_id Cliente.
	 * @return array|null
	 */
	public static function data( $customer_id ) {
		$customer = MIPOS_Customers::get( $customer_id );

		if ( ! $customer ) {
			return null;
		}

		$entries = MIPOS_Ledger::entries( $customer->id, self::MAX_MOVIMIENTOS );

		return array(
			'customer'  => $customer,
			'balance'   => MIPOS_Customers::balance( $customer->id ),
			'available' => MIPOS_Customers::credit_available( $customer ),
			'open'      => MIPOS_Ledger::open_credit_orders( $customer->id ),
			'entries'   => $entries,
			'productos' => MIPOS_Ledger::products_by_order(
				wp_list_pluck(
					array_filter(
						$entries,
						static function ( $entry ) {
							return 'charge' === $entry->type && $entry->order_id;
						}
					),
					'order_id'
				)
			),
		);
	}

	/**
	 * Todos los que deben algo, del que más al que menos.
	 *
	 * **Una sola consulta**, y a propósito **sin los filtros de la pantalla**: la
	 * lista se saca para salir a cobrar, y una hoja a medio filtrar es peor que
	 * ninguna — se cobra de menos sin que nadie note que faltaba gente. La hoja
	 * lo dice en una línea para que quede claro que está completa.
	 *
	 * `estado => 'debe'` es lo que filtra por saldo. **`only_credit` NO sirve**:
	 * ese filtra por *fiado habilitado*, que es otra cosa.
	 *
	 * @return array Filas de cliente con balance, last_payment y last_charge.
	 */
	private static function deudores() {
		return MIPOS_Customers::search(
			'',
			array(
				'estado'  => 'debe',
				'orderby' => 'deuda',
				'limit'   => 2000,
			)
		);
	}

	/**
	 * Días desde una fecha, o null si nunca hubo.
	 *
	 * @param string|null $fecha Fecha del movimiento.
	 * @return int|null
	 */
	private static function dias_desde( $fecha ) {
		if ( empty( $fecha ) ) {
			return null;
		}

		$dias = ( time() - mysql2date( 'U', $fecha, false ) ) / DAY_IN_SECONDS;

		return max( 0, (int) floor( $dias ) );
	}

	/**
	 * La hoja con lo que debe cada cliente.
	 */
	public function output_list() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para ver esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_debts_report' );

		nocache_headers();
		$this->render_list( self::deudores() );
	}

	/**
	 * Lo mismo, en CSV para abrir con Excel.
	 */
	public function output_list_csv() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para ver esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_debts_csv' );

		$filas = self::deudores();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=fiados-' . wp_date( 'Y-m-d' ) . '.csv' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$sep = mipos_csv_start( $out );

		fputcsv( $out, array( 'cliente', 'telefono', 'documento', 'debe', 'ultimo_abono', 'dias_sin_abonar', 'ultimo_fiado' ), $sep );

		$total = 0.0;

		foreach ( $filas as $fila ) {
			$dias  = self::dias_desde( $fila->last_payment );
			$total += (float) $fila->balance;

			fputcsv(
				$out,
				array(
					// Texto que escribió alguien: por `mipos_csv_cell()` para que Excel
					// no lo lea como fórmula. El teléfono es el caso de todos los días:
					// +56 9 ... empieza por `+`.
					mipos_csv_cell( $fila->name ),
					mipos_csv_cell( $fila->phone ),
					mipos_csv_cell( $fila->document ),
					mipos_csv_number( $fila->balance ),
					$fila->last_payment ? mysql2date( 'Y-m-d', $fila->last_payment ) : '',
					null === $dias ? '' : $dias,
					$fila->last_charge ? mysql2date( 'Y-m-d', $fila->last_charge ) : '',
				),
				$sep
			);
		}

		fputcsv( $out, array(), $sep );
		fputcsv( $out, array( __( 'Deudores', 'mipos' ), count( $filas ) ), $sep );
		fputcsv( $out, array( __( 'Total fiado', 'mipos' ), mipos_csv_number( $total ) ), $sep );

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/**
	 * Dibuja la hoja de deudores.
	 *
	 * @param array $filas Clientes con deuda.
	 */
	private function render_list( $filas ) {
		$titulo = __( 'Fiados por cobrar', 'mipos' );
		$total  = 0.0;

		foreach ( $filas as $fila ) {
			$total += (float) $fila->balance;
		}

		MIPOS_Doc::head( $titulo );

		MIPOS_Doc::toolbar(
			array(
				'volver'       => admin_url( 'admin.php?page=mipos-clientes' ),
				'volver_texto' => __( 'Volver a Clientes', 'mipos' ),
			)
		);
		?>

	<div class="hoja">
		<h1><?php echo esc_html( $titulo ); ?></h1>

		<?php MIPOS_Doc::business_header(); ?>

		<div class="meta">
			<span><?php echo esc_html( wp_date( 'd-m-Y H:i' ) ); ?></span>
			<span><?php esc_html_e( 'Todos los clientes con deuda, sin filtros.', 'mipos' ); ?></span>
		</div>

		<div class="destacado">
			<span class="destacado__rotulo"><?php esc_html_e( 'Total por cobrar', 'mipos' ); ?></span>
			<span class="destacado__valor debe"><?php echo esc_html( mipos_price_text( $total ) ); ?></span>
		</div>

		<?php if ( empty( $filas ) ) : ?>
			<p class="sin"><?php esc_html_e( 'Nadie debe nada. 👌', 'mipos' ); ?></p>
		<?php else : ?>
			<div class="tabla-scroll">
				<table class="detalle">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Cliente', 'mipos' ); ?></th>
							<th><?php esc_html_e( 'Contacto', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Debe', 'mipos' ); ?></th>
							<th><?php esc_html_e( 'Último abono', 'mipos' ); ?></th>
							<th><?php esc_html_e( 'Último fiado', 'mipos' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php
					foreach ( $filas as $fila ) :
						$dias = self::dias_desde( $fila->last_payment );
						?>
						<tr>
							<td><?php echo esc_html( $fila->name ); ?></td>
							<td><?php echo esc_html( $fila->phone ? $fila->phone : '—' ); ?></td>
							<td class="num debe"><?php echo esc_html( mipos_price_text( $fila->balance ) ); ?></td>
							<td>
								<?php if ( null === $dias ) : ?>
									<span class="sin"><?php esc_html_e( 'nunca', 'mipos' ); ?></span>
								<?php else : ?>
									<?php echo esc_html( mysql2date( 'd/m/Y', $fila->last_payment ) ); ?>
									<span class="sin">
										<?php
										printf(
											/* translators: cantidad de días */
											esc_html( _n( 'hace %d día', 'hace %d días', $dias, 'mipos' ) ),
											(int) $dias
										);
										?>
									</span>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( $fila->last_charge ) : ?>
									<?php echo esc_html( mysql2date( 'd/m/Y', $fila->last_charge ) ); ?>
								<?php else : ?>
									<span class="sin"><?php esc_html_e( 'nunca', 'mipos' ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
					<tfoot>
						<tr>
							<th>
								<?php
								printf(
									/* translators: cantidad de clientes que deben */
									esc_html( _n( '%s cliente', '%s clientes', count( $filas ), 'mipos' ) ),
									esc_html( number_format_i18n( count( $filas ) ) )
								);
								?>
							</th>
							<th></th>
							<th class="num"><?php echo esc_html( mipos_price_text( $total ) ); ?></th>
							<th></th>
							<th></th>
						</tr>
					</tfoot>
				</table>
			</div>
		<?php endif; ?>

		<p class="nota">
			<?php esc_html_e( 'Documento informativo. Para el detalle de una cuenta, el estado de cuenta de ese cliente.', 'mipos' ); ?>
		</p>
	</div>

		<?php
		MIPOS_Doc::foot(
			array(
				'archivo' => 'fiados-' . wp_date( 'Y-m-d' ),
				'titulo'  => $titulo,
			)
		);
	}

	/**
	 * Imprime el documento.
	 */
	public function output() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para ver esto.', 'mipos' ) );
		}

		$id = isset( $_GET['customer_id'] ) ? absint( $_GET['customer_id'] ) : 0;

		check_admin_referer( 'mipos_customer_debt_' . $id );

		$datos = self::data( $id );

		if ( ! $datos ) {
			wp_die( esc_html__( 'Ese cliente ya no existe.', 'mipos' ) );
		}

		nocache_headers();
		$this->render( $datos );
		exit;
	}

	/**
	 * Dibuja la hoja.
	 *
	 * @param array $datos Ver data().
	 */
	private function render( $datos ) {
		$cliente  = $datos['customer'];
		$generado = wp_date( 'd-m-Y H:i' );
		$volver   = admin_url( 'admin.php?page=mipos-clientes&action=view&id=' . (int) $cliente->id );

		MIPOS_Doc::head(
			/* translators: nombre del cliente */
			sprintf( __( 'Estado de cuenta — %s', 'mipos' ), $cliente->name )
		);

		MIPOS_Doc::toolbar(
			array(
				'volver'       => $volver,
				'volver_texto' => __( 'Volver a la ficha', 'mipos' ),
			)
		);
		?>

	<div class="hoja">
		<h1><?php esc_html_e( 'Estado de cuenta', 'mipos' ); ?></h1>

		<?php MIPOS_Doc::business_header(); ?>

		<div class="meta">
			<span><strong><?php echo esc_html( $cliente->name ); ?></strong></span>
			<?php if ( $cliente->document ) : ?>
				<span><?php echo esc_html( $cliente->document ); ?></span>
			<?php endif; ?>
			<?php if ( $cliente->phone ) : ?>
				<span><?php echo esc_html( $cliente->phone ); ?></span>
			<?php endif; ?>
			<span>
				<?php
				printf(
					/* translators: fecha y hora */
					esc_html__( 'Al %s', 'mipos' ),
					esc_html( $generado )
				);
				?>
			</span>
		</div>

		<div class="destacado">
			<span class="destacado__rotulo"><?php esc_html_e( 'Debe', 'mipos' ); ?></span>
			<span class="destacado__valor"><?php echo esc_html( mipos_price_text( $datos['balance'] ) ); ?></span>
		</div>

		<?php if ( $datos['open'] ) : ?>
			<h2><?php esc_html_e( 'Compras fiadas pendientes', 'mipos' ); ?></h2>
			<div class="tabla-scroll">
			<table class="detalle">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Boleta', 'mipos' ); ?></th>
						<th><?php esc_html_e( 'Fecha', 'mipos' ); ?></th>
						<th class="num"><?php esc_html_e( 'Total', 'mipos' ); ?></th>
						<th class="num"><?php esc_html_e( 'Abonado', 'mipos' ); ?></th>
						<th class="num"><?php esc_html_e( 'Pendiente', 'mipos' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php
					$mipos_suma = 0.0;
					foreach ( $datos['open'] as $mipos_fila ) :
						$mipos_pedido = $mipos_fila['order'];
						$mipos_total  = (float) $mipos_pedido->get_total();
						$mipos_pagado = (float) $mipos_pedido->get_meta( '_mipos_paid' );
						$mipos_suma  += (float) $mipos_fila['due'];
						?>
						<tr>
							<td>#<?php echo esc_html( $mipos_pedido->get_order_number() ); ?></td>
							<td><?php echo esc_html( mysql2date( 'd/m/Y', $mipos_pedido->get_date_created() ? $mipos_pedido->get_date_created()->date( 'Y-m-d H:i:s' ) : '' ) ); ?></td>
							<td class="num"><?php echo esc_html( mipos_price_text( $mipos_total ) ); ?></td>
							<td class="num"><?php echo esc_html( mipos_price_text( $mipos_pagado ) ); ?></td>
							<td class="num debe"><?php echo esc_html( mipos_price_text( $mipos_fila['due'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
				<tfoot>
					<tr>
						<th colspan="4"><?php esc_html_e( 'Total pendiente', 'mipos' ); ?></th>
						<th class="num"><?php echo esc_html( mipos_price_text( $mipos_suma ) ); ?></th>
					</tr>
				</tfoot>
			</table>
			</div>
		<?php endif; ?>

		<?php if ( $datos['entries'] ) : ?>
			<h2><?php esc_html_e( 'Movimientos', 'mipos' ); ?></h2>
			<div class="tabla-scroll">
			<table class="detalle">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Fecha', 'mipos' ); ?></th>
						<th><?php esc_html_e( 'Tipo', 'mipos' ); ?></th>
						<th><?php esc_html_e( 'Detalle', 'mipos' ); ?></th>
						<th class="num"><?php esc_html_e( 'Monto', 'mipos' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $datos['entries'] as $mipos_mov ) : ?>
						<?php $mipos_monto = (float) $mipos_mov->amount; ?>
						<tr>
							<td><?php echo esc_html( mysql2date( 'd/m/Y H:i', $mipos_mov->created_at ) ); ?></td>
							<td><?php echo esc_html( MIPOS_Ledger::type_label( $mipos_mov->type ) ); ?></td>
							<td>
								<?php
								// El tipo también: una devolución trae el `order_id` de la
								// venta devuelta y se quedaba con los productos de la venta
								// entera junto al monto de lo que de verdad volvió.
								?>
								<?php if ( 'charge' === $mipos_mov->type && isset( $datos['productos'][ (int) $mipos_mov->order_id ] ) ) : ?>
									<?php echo esc_html( $datos['productos'][ (int) $mipos_mov->order_id ] ); ?>
									<span class="sin">
										<?php
										printf(
											/* translators: número de la boleta */
											esc_html__( '(boleta #%s)', 'mipos' ),
											esc_html( $mipos_mov->order_id )
										);
										?>
									</span>
								<?php else : ?>
									<?php echo esc_html( $mipos_mov->note ); ?>
								<?php endif; ?>
								<?php if ( $mipos_mov->method ) : ?>
									(<?php echo esc_html( mipos_payment_method_label( $mipos_mov->method ) ); ?>)
								<?php endif; ?>
							</td>
							<td class="num <?php echo $mipos_monto > 0 ? 'debe' : 'abono'; ?>">
								<?php echo esc_html( ( $mipos_monto > 0 ? '+' : '−' ) . mipos_price_text( abs( $mipos_monto ) ) ); ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			</div>

			<?php if ( count( $datos['entries'] ) >= self::MAX_MOVIMIENTOS ) : ?>
				<p class="nota">
					<?php
					printf(
						/* translators: cantidad de movimientos */
						esc_html__( 'Se muestran los %d movimientos más recientes.', 'mipos' ),
						(int) self::MAX_MOVIMIENTOS
					);
					?>
				</p>
			<?php endif; ?>
		<?php endif; ?>

		<div class="firmas">
			<div><?php esc_html_e( 'Recibí conforme', 'mipos' ); ?></div>
			<div><?php esc_html_e( 'Fecha', 'mipos' ); ?></div>
		</div>

		<p class="nota">
			<?php esc_html_e( 'Documento informativo del estado de la cuenta. No reemplaza a la boleta de cada compra.', 'mipos' ); ?>
		</p>
	</div>

		<?php
		MIPOS_Doc::foot(
			array(
				/* translators: nombre del cliente */
				'archivo' => sprintf( __( 'estado-de-cuenta-%s', 'mipos' ), sanitize_title( $cliente->name ) ),
				'titulo'  => sprintf( __( 'Estado de cuenta — %s', 'mipos' ), $cliente->name ),
			)
		);
	}
}
