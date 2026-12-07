<?php
/**
 * Pantalla del histórico importado (ventas y gastos de antes del plugin).
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

$mipos_totals = MIPOS_History::totals_by_year();
$mipos_years  = array_keys( $mipos_totals );
rsort( $mipos_years );

$mipos_selected = isset( $_GET['anio'] ) ? absint( $_GET['anio'] ) : ( $mipos_years ? $mipos_years[0] : 0 );

if ( ! in_array( $mipos_selected, $mipos_years, true ) ) {
	$mipos_selected = $mipos_years ? $mipos_years[0] : 0;
}

// La columna y la dirección, juntas. `get_year()` valida cuál existe.
$mipos_por   = isset( $_GET['por'] ) ? sanitize_key( wp_unslash( $_GET['por'] ) ) : 'fecha_desc';
$mipos_cols  = MIPOS_History::sort_columns();
$mipos_por_p = mipos_parse_sort( $mipos_por, $mipos_cols, 'fecha' );
$mipos_col   = $mipos_por_p['columna'];
$mipos_dir   = $mipos_por_p['dir'];

$mipos_orden = array(
	'orden'    => $mipos_col,
	'dir'      => $mipos_dir,
	'columnas' => $mipos_cols,
	'arg'      => 'por',
	'arg_pag'  => 'paged',
);

// "Descripción" no entra: es el texto largo de cada movimiento y ordenarlo
// alfabéticamente no contesta ninguna pregunta.
$mipos_th = array(
	'fecha' => __( 'Fecha', 'mipos' ),
	'tipo'  => __( 'Tipo', 'mipos' ),
	'quien' => __( 'Contraparte', 'mipos' ),
	'medio' => __( 'Medio de pago', 'mipos' ),
	'monto' => __( 'Monto', 'mipos' ),
);

$mipos_rows = $mipos_selected ? MIPOS_History::get_year( $mipos_selected, 300, $mipos_por ) : array();
$mipos_type_labels = MIPOS_History::types();
?>
<div class="wrap mipos-wrap">
	<h1><?php esc_html_e( 'Histórico', 'mipos' ); ?></h1>

	<?php MIPOS_Admin::notices(); ?>

	<p class="mipos-hint">
		<?php esc_html_e( 'Ventas, abonos y gastos de antes de usar este plugin, importados desde el sistema anterior. No traen costo por producto, así que no se puede calcular margen ni ganancia bruta de esos años — solo ingresos, abonos y gastos, tal como venían en el reporte original.', 'mipos' ); ?>
	</p>

	<?php if ( empty( $mipos_years ) ) : ?>

		<div class="mipos-panel">
			<p class="mipos-empty"><?php esc_html_e( 'Todavía no hay historial importado.', 'mipos' ); ?></p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-importar' ) ); ?>">
					<?php esc_html_e( 'Ir a Importar datos', 'mipos' ); ?>
				</a>
			</p>
		</div>

	<?php else : ?>

		<div class="mipos-kpis">
			<?php foreach ( $mipos_years as $mipos_year ) : ?>
				<?php $mipos_y = $mipos_totals[ $mipos_year ]; ?>
				<div class="mipos-kpi <?php echo $mipos_year === $mipos_selected ? 'mipos-kpi--accent' : ''; ?>">
					<span class="mipos-kpi__label"><?php echo esc_html( $mipos_year ); ?></span>
					<strong class="<?php echo $mipos_y['utilidad'] < 0 ? 'mipos-debt' : ''; ?>"><?php echo esc_html( mipos_price_text( $mipos_y['utilidad'] ) ); ?></strong>
					<span class="mipos-kpi__foot">
						<?php
						printf(
							/* translators: 1: income, 2: expenses, 3: number of transactions */
							esc_html__( '+%1$s ingresos · -%2$s gastos · %3$d movimientos', 'mipos' ),
							esc_html( mipos_price_text( $mipos_y['ingresos'] + $mipos_y['abonos_venta'] ) ),
							esc_html( mipos_price_text( $mipos_y['gastos'] + $mipos_y['abonos_gasto'] ) ),
							(int) $mipos_y['transacciones']
						);
						?>
					</span>
				</div>
			<?php endforeach; ?>
		</div>

		<div class="mipos-panel">
			<div class="mipos-panel__head">
				<h2><?php esc_html_e( 'Utilidad por año', 'mipos' ); ?></h2>
				<div class="mipos-legend">
					<span><i style="background:<?php echo esc_attr( MIPOS_Charts::palette()[0] ); ?>"></i><?php esc_html_e( 'Utilidad', 'mipos' ); ?></span>
					<span><i style="background:#c3ccd6"></i><?php esc_html_e( 'Gastos + abonos a gastos', 'mipos' ); ?></span>
				</div>
			</div>
			<div class="mipos-chart-wrap">
				<?php echo MIPOS_Charts::year_bars( $mipos_totals ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>
			<p class="mipos-hint mipos-only-phone"><?php esc_html_e( 'Desliza el gráfico de lado para ver todos los años.', 'mipos' ); ?></p>
		</div>

		<section class="mipos-panel">
			<div class="mipos-panel__head">
				<h2><?php esc_html_e( 'Movimientos del año', 'mipos' ); ?></h2>
				<div class="mipos-range">
					<?php foreach ( $mipos_years as $mipos_year ) : ?>
						<a
							class="mipos-range__item <?php echo $mipos_year === $mipos_selected ? 'is-active' : ''; ?>"
							href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-historico', array( 'anio' => $mipos_year ) ) ); ?>"
						><?php echo esc_html( $mipos_year ); ?></a>
					<?php endforeach; ?>
				</div>
			</div>

			<?php if ( empty( $mipos_rows ) ) : ?>
				<p class="mipos-empty"><?php esc_html_e( 'Sin movimientos para este año.', 'mipos' ); ?></p>
			<?php else : ?>
				<?php
				// En el teléfono la tabla son tarjetas y el `<thead>` no se dibuja.
				// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
				echo MIPOS_Admin::sort_chips( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					array_merge( $mipos_orden, array( 'etiquetas' => $mipos_th ) )
				);
				?>

				<table class="wp-list-table widefat fixed striped mipos-cards">
					<thead>
						<tr>
							<?php
							// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
							foreach ( array( 'fecha', 'tipo' ) as $mipos_clave ) {
								echo MIPOS_Admin::sort_th( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									array_merge( $mipos_orden, array( 'etiqueta' => $mipos_th[ $mipos_clave ], 'clave' => $mipos_clave ) )
								);
							}
							?>
							<th><?php esc_html_e( 'Descripción', 'mipos' ); ?></th>
							<?php
							foreach ( array( 'quien', 'medio', 'monto' ) as $mipos_clave ) {
								echo MIPOS_Admin::sort_th( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									array_merge( $mipos_orden, array( 'etiqueta' => $mipos_th[ $mipos_clave ], 'clave' => $mipos_clave ) )
								);
							}
							?>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $mipos_rows as $mipos_row ) : ?>
						<tr>
							<td><?php echo esc_html( mysql2date( 'd/m/Y', $mipos_row->tx_date ) ); ?></td>
							<td data-colname="<?php esc_attr_e( 'Tipo', 'mipos' ); ?>"><?php echo esc_html( isset( $mipos_type_labels[ $mipos_row->tx_type ] ) ? $mipos_type_labels[ $mipos_row->tx_type ] : $mipos_row->tx_type ); ?></td>
							<td data-colname="<?php esc_attr_e( 'Descripción', 'mipos' ); ?>"><?php echo esc_html( $mipos_row->description ); ?></td>
							<td data-colname="<?php esc_attr_e( 'Contraparte', 'mipos' ); ?>"><?php echo esc_html( $mipos_row->contact ); ?></td>
							<td data-colname="<?php esc_attr_e( 'Medio de pago', 'mipos' ); ?>"><?php echo esc_html( $mipos_row->payment_method ); ?></td>
							<td data-colname="<?php esc_attr_e( 'Monto', 'mipos' ); ?>"><?php echo esc_html( mipos_price_text( $mipos_row->amount ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p class="mipos-hint"><?php esc_html_e( 'Se muestran como máximo los 300 movimientos más recientes de este año.', 'mipos' ); ?></p>
			<?php endif; ?>
		</section>

		<div class="mipos-panel">
			<h2><?php esc_html_e( 'Borrar historial importado', 'mipos' ); ?></h2>
			<p class="mipos-hint"><?php esc_html_e( 'Borra todo el historial importado, de todos los años. Úsalo si te equivocaste al importar y quieres volver a subir el archivo desde cero. No afecta a los pedidos ni a los clientes del plugin.', 'mipos' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="mipos_clear_history">
				<?php wp_nonce_field( 'mipos_clear_history' ); ?>
				<?php MIPOS_Modal::form_field(); ?>
				<button type="submit" class="button" onclick="return confirm('<?php echo esc_js( __( '¿Borrar todo el historial importado? No se puede deshacer.', 'mipos' ) ); ?>');">
					<?php esc_html_e( 'Borrar historial importado', 'mipos' ); ?>
				</button>
			</form>
		</div>

	<?php endif; ?>

	<?php $mipos_hist_orders = MIPOS_History_Orders::count(); ?>

	<div class="mipos-panel">
		<h2><?php esc_html_e( 'Ventas históricas como pedidos', 'mipos' ); ?></h2>

			<?php if ( $mipos_hist_orders > 0 ) : ?>
				<p>
					<?php
					printf(
						/* translators: 1: number of orders, 2: link to reports */
						esc_html__( 'Hay %1$d pedidos creados a partir del historial de ventas. Gracias a ellos %2$s puede calcular ganancia y margen de esos años.', 'mipos' ),
						(int) $mipos_hist_orders,
						'<a href="' . esc_url( MIPOS_Modal::url( 'mipos-reportes' ) ) . '">' . esc_html__( 'Reportes', 'mipos' ) . '</a>'
					);
					?>
				</p>
				<p class="mipos-hint">
					<?php esc_html_e( 'El costo de cada línea es el costo actual del producto, no el que tenía cuando se vendió, así que el margen de años anteriores es una aproximación. Estos pedidos no descontaron stock ni enviaron correos.', 'mipos' ); ?>
				</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="mipos_clear_hist_orders">
					<?php wp_nonce_field( 'mipos_clear_hist_orders' ); ?>
					<?php MIPOS_Modal::form_field(); ?>
					<button type="submit" class="button" onclick="return confirm('<?php echo esc_js( __( '¿Borrar los pedidos creados desde el historial? Los pedidos reales de la tienda no se tocan.', 'mipos' ) ); ?>');">
						<?php esc_html_e( 'Borrar los pedidos históricos', 'mipos' ); ?>
					</button>
				</form>
			<?php else : ?>
				<p class="mipos-hint">
					<?php esc_html_e( 'Todavía no has creado pedidos a partir del historial. Si lo haces, Reportes podrá mostrar la ganancia y el margen de los años anteriores, no solo los totales de esta pantalla. Se carga desde Importar datos, con la opción "Ventas del sistema anterior".', 'mipos' ); ?>
				</p>
				<p>
					<a class="button" href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-importar' ) ); ?>">
						<?php esc_html_e( 'Ir a Importar datos', 'mipos' ); ?>
					</a>
				</p>
		<?php endif; ?>
	</div>
</div>
