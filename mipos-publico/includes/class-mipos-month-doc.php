<?php
/**
 * Resumen del mes: una hoja con los números del mes cerrado.
 *
 * Es para mirar el mes completo de una vez —o pasárselo a quien lleve las
 * cuentas— sin ir panel por panel en Reportes. Todos los números salen de las
 * mismas funciones que dibujan esa pantalla, así que no pueden discrepar.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Arma e imprime el resumen mensual.
 */
class MIPOS_Month_Doc {

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_post_mipos_month_report', array( $this, 'output' ) );
	}

	/**
	 * URL firmada del resumen de un mes.
	 *
	 * @param string $mes AAAA-MM.
	 * @return string
	 */
	public static function url( $mes ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'mipos_month_report',
					'mes'    => $mes,
				),
				admin_url( 'admin-post.php' )
			),
			'mipos_month_report'
		);
	}

	/**
	 * Entrega la hoja.
	 */
	public function output() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_month_report' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$mes = isset( $_GET['mes'] ) ? sanitize_text_field( wp_unslash( $_GET['mes'] ) ) : '';

		if ( ! preg_match( '/^\d{4}-\d{2}$/', $mes ) ) {
			$mes = wp_date( 'Y-m' );
		}

		// Todo en la zona del negocio y de una sola pieza. Antes esto era
		// `wp_date( 'Y-m-t', strtotime( $desde ) )`, y ahí había un rebote:
		// `strtotime()` lee la medianoche en UTC y `wp_date()` la vuelve a
		// escribir en Santiago, o sea cuatro horas antes. El primero de agosto
		// caía en el 31 de julio, la `t` contaba los días de julio y el rango
		// salía al revés: del 01/08 al 31/07. Con el rango invertido no hay
		// ventas, ni gastos, ni fiado; solo la deuda total, que no filtra por
		// fecha, seguía apareciendo. Una hoja entera en cero por una resta de
		// husos horarios.
		$primero = new DateTimeImmutable( $mes . '-01', wp_timezone() );
		$desde   = $primero->format( 'Y-m-d' );
		$hasta   = $primero->modify( 'last day of this month' )->format( 'Y-m-d' );

		nocache_headers();
		$this->render( $desde, $hasta );
	}

	/**
	 * Dibuja la hoja.
	 *
	 * @param string $desde Primer día del mes.
	 * @param string $hasta Último día del mes.
	 */
	private function render( $desde, $hasta ) {
		// Un rango al revés no da error en ninguna consulta: da cero en todo, y
		// una hoja de ceros parece un mes sin ventas. Mejor decirlo.
		if ( $hasta < $desde ) {
			wp_die( esc_html__( 'Las fechas del resumen salieron al revés. Vuelve a Reportes e inténtalo de nuevo.', 'mipos' ) );
		}

		$datos  = MIPOS_Reports::get_data( $desde, $hasta );
		$gastos = MIPOS_Expenses::totals( $desde, $hasta, true );
		$neto   = $datos['profit'] - $gastos['operating'];
		$titulo = sprintf(
			/* translators: mes del resumen */
			__( 'Resumen de %s', 'mipos' ),
			mysql2date( 'F \d\e Y', $desde )
		);

		MIPOS_Doc::head( $titulo );

		MIPOS_Doc::toolbar(
			array(
				'volver'       => admin_url( 'admin.php?page=mipos-reportes' ),
				'volver_texto' => __( 'Volver a Reportes', 'mipos' ),
			)
		);
		?>

	<div class="hoja">
		<h1><?php echo esc_html( $titulo ); ?></h1>

		<?php MIPOS_Doc::business_header(); ?>

		<div class="meta">
			<span>
				<?php
				printf(
					/* translators: 1: primer día, 2: último día */
					esc_html__( 'Del %1$s al %2$s', 'mipos' ),
					esc_html( mysql2date( 'd/m/Y', $desde ) ),
					esc_html( mysql2date( 'd/m/Y', $hasta ) )
				);
				?>
			</span>
			<span><?php echo esc_html( wp_date( 'd-m-Y H:i' ) ); ?></span>
		</div>

		<table class="detalle">
			<tbody>
				<tr>
					<th><?php esc_html_e( 'Ventas', 'mipos' ); ?></th>
					<td class="num"><strong><?php echo esc_html( mipos_price_text( $datos['sales'] ) ); ?></strong></td>
					<td>
						<?php
						printf(
							/* translators: 1: boletas, 2: unidades, 3: ticket promedio */
							esc_html__( '%1$d boletas · %2$s unidades · ticket %3$s', 'mipos' ),
							(int) $datos['orders_count'],
							esc_html( number_format_i18n( $datos['units'] ) ),
							esc_html( mipos_price_text( $datos['avg_ticket'] ) )
						);
						?>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Costo de lo vendido', 'mipos' ); ?></th>
					<td class="num">−<?php echo esc_html( mipos_price_text( $datos['cost'] ) ); ?></td>
					<td><?php esc_html_e( 'lo que costó la mercadería que salió', 'mipos' ); ?></td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Ganancia bruta', 'mipos' ); ?></th>
					<td class="num"><strong><?php echo esc_html( mipos_price_text( $datos['profit'] ) ); ?></strong></td>
					<td>
						<?php
						printf(
							/* translators: margen */
							esc_html__( 'margen %s%%', 'mipos' ),
							esc_html( number_format_i18n( $datos['margin'], 1 ) )
						);
						?>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Gastos del mes', 'mipos' ); ?></th>
					<td class="num">−<?php echo esc_html( mipos_price_text( $gastos['operating'] ) ); ?></td>
					<td><?php esc_html_e( 'sin contar retiros de efectivo ni gastos importados', 'mipos' ); ?></td>
				</tr>
				<tr class="total">
					<th><?php esc_html_e( 'Utilidad final', 'mipos' ); ?></th>
					<td class="num"><strong><?php echo esc_html( mipos_price_text( $neto ) ); ?></strong></td>
					<td><?php esc_html_e( 'ganancia bruta menos los gastos', 'mipos' ); ?></td>
				</tr>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'En qué se gastó', 'mipos' ); ?></h2>

		<?php if ( empty( $gastos['by_category'] ) ) : ?>
			<p class="sin"><?php esc_html_e( 'No hubo gastos anotados en el mes.', 'mipos' ); ?></p>
		<?php else : ?>
			<table class="detalle">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Categoría', 'mipos' ); ?></th>
						<th class="num"><?php esc_html_e( 'Total', 'mipos' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $gastos['by_category'] as $mipos_cat => $mipos_total ) : ?>
						<tr>
							<td><?php echo esc_html( MIPOS_Expenses::category_label( $mipos_cat ) ); ?></td>
							<td class="num"><?php echo esc_html( mipos_price_text( $mipos_total ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Fiados', 'mipos' ); ?></h2>

		<table class="detalle">
			<tbody>
				<tr>
					<th><?php esc_html_e( 'Se fió en el mes', 'mipos' ); ?></th>
					<td class="num"><?php echo esc_html( mipos_price_text( $datos['credit_new'] ) ); ?></td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Se abonó en el mes', 'mipos' ); ?></th>
					<td class="num"><?php echo esc_html( mipos_price_text( $datos['credit_paid'] ) ); ?></td>
				</tr>
				<tr class="total">
					<th><?php esc_html_e( 'Deuda total hoy', 'mipos' ); ?></th>
					<td class="num"><strong><?php echo esc_html( mipos_price_text( MIPOS_Ledger::total_debt() ) ); ?></strong></td>
				</tr>
			</tbody>
		</table>

		<?php if ( ! empty( $datos['categories'] ) ) : ?>
			<h2><?php esc_html_e( 'Qué dejó la plata', 'mipos' ); ?></h2>

			<table class="detalle">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Categoría', 'mipos' ); ?></th>
						<th class="num"><?php esc_html_e( 'Vendido', 'mipos' ); ?></th>
						<th class="num"><?php esc_html_e( 'Ganancia', 'mipos' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( array_slice( $datos['categories'], 0, 8, true ) as $mipos_cat => $mipos_datos ) : ?>
						<tr>
							<td><?php echo esc_html( $mipos_cat ); ?></td>
							<td class="num"><?php echo esc_html( mipos_price_text( $mipos_datos['sales'] ) ); ?></td>
							<td class="num"><?php echo esc_html( mipos_price_text( $mipos_datos['profit'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php
		$mipos_top = array_slice( $datos['products'], 0, 8, true );
		?>

		<?php if ( ! empty( $mipos_top ) ) : ?>
			<h2><?php esc_html_e( 'Los que más se vendieron', 'mipos' ); ?></h2>

			<table class="detalle">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Producto', 'mipos' ); ?></th>
						<th class="num"><?php esc_html_e( 'Unidades', 'mipos' ); ?></th>
						<th class="num"><?php esc_html_e( 'Vendido', 'mipos' ); ?></th>
						<th class="num"><?php esc_html_e( 'Ganancia', 'mipos' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $mipos_top as $mipos_prod ) : ?>
						<tr>
							<td><?php echo esc_html( $mipos_prod['name'] ); ?></td>
							<td class="num"><?php echo esc_html( number_format_i18n( $mipos_prod['units'] ) ); ?></td>
							<td class="num"><?php echo esc_html( mipos_price_text( $mipos_prod['sales'] ) ); ?></td>
							<td class="num"><?php echo esc_html( mipos_price_text( $mipos_prod['profit'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<p class="nota">
			<?php esc_html_e( 'Las ventas incluyen las del POS y las de la tienda online. La utilidad final no descuenta los retiros de efectivo: esa plata no es un gasto, es tuya y sale del cajón.', 'mipos' ); ?>
		</p>
	</div>

		<?php
		MIPOS_Doc::foot(
			array(
				'archivo' => 'resumen-' . substr( $desde, 0, 7 ),
				'titulo'  => $titulo,
			)
		);
	}
}
