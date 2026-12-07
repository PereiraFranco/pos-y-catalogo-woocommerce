<?php
/**
 * Productos vendidos.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended
$mipos_period = MIPOS_Products_Report::resolve(
	array(
		'tipo'  => isset( $_GET['tipo'] ) ? sanitize_key( wp_unslash( $_GET['tipo'] ) ) : 'dia',
		'fecha' => isset( $_GET['fecha'] ) ? sanitize_text_field( wp_unslash( $_GET['fecha'] ) ) : '',
		'mes'   => isset( $_GET['mes'] ) ? sanitize_text_field( wp_unslash( $_GET['mes'] ) ) : '',
		'anio'  => isset( $_GET['anio'] ) ? sanitize_text_field( wp_unslash( $_GET['anio'] ) ) : '',
		'desde' => isset( $_GET['desde'] ) ? sanitize_text_field( wp_unslash( $_GET['desde'] ) ) : '',
		'hasta' => isset( $_GET['hasta'] ) ? sanitize_text_field( wp_unslash( $_GET['hasta'] ) ) : '',
	)
);

$mipos_search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$mipos_orden  = isset( $_GET['orden'] ) ? sanitize_key( wp_unslash( $_GET['orden'] ) ) : 'unidades';
// phpcs:enable WordPress.Security.NonceVerification.Recommended

$mipos_ordenes = MIPOS_Products_Report::orders();

// Vale un orden con nombre —los cinco del desplegable— o uno por columna,
// `columna_direccion`. Cualquier otra cosa cae en el de siempre.
$mipos_cols    = MIPOS_Products_Report::sort_columns();
$mipos_partes  = explode( '_', $mipos_orden );
$mipos_col     = isset( $mipos_cols[ $mipos_partes[0] ] ) ? $mipos_partes[0] : '';
$mipos_col_dir = $mipos_col && isset( $mipos_partes[1] )
	? ( 'asc' === $mipos_partes[1] ? 'asc' : 'desc' )
	: ( $mipos_col ? $mipos_cols[ $mipos_col ] : 'desc' );

if ( ! $mipos_col && ! isset( $mipos_ordenes[ $mipos_orden ] ) ) {
	$mipos_orden = 'unidades';
	$mipos_col   = 'unidades';
}

$mipos_th = array(
	'nombre'   => __( 'Producto', 'mipos' ),
	'unidades' => __( 'Unidades', 'mipos' ),
	'ventas'   => __( 'Vendido', 'mipos' ),
	'costo'    => __( 'Costo', 'mipos' ),
	'ganancia' => __( 'Ganancia', 'mipos' ),
	'margen'   => __( 'Margen', 'mipos' ),
	'boletas'  => __( 'Boletas', 'mipos' ),
);

$mipos_th_orden = array(
	'orden'    => $mipos_col,
	'dir'      => $mipos_col_dir,
	'columnas' => $mipos_cols,
	'arg'      => 'orden',
	'arg_pag'  => 'paged',
);

$mipos_data   = MIPOS_Products_Report::get_data( $mipos_period['from'], $mipos_period['to'], array( 'search' => $mipos_search, 'orderby' => $mipos_orden ) );
$mipos_rows   = $mipos_data['rows'];
$mipos_totals = $mipos_data['totals'];

$mipos_csv = wp_nonce_url(
	add_query_arg(
		array(
			'action' => 'mipos_products_csv',
			'tipo'   => $mipos_period['tipo'],
			'fecha'  => $mipos_period['fecha'],
			'mes'    => $mipos_period['mes'],
			'anio'   => $mipos_period['anio'],
			'desde'  => $mipos_period['desde'],
			'hasta'  => $mipos_period['hasta'],
			's'      => $mipos_search,
			'orden'  => $mipos_orden,
		),
		admin_url( 'admin-post.php' )
	),
	'mipos_products_csv'
);

$mipos_pdf = wp_nonce_url(
	add_query_arg(
		array(
			'action' => 'mipos_products_report',
			'tipo'   => $mipos_period['tipo'],
			'fecha'  => $mipos_period['fecha'],
			'mes'    => $mipos_period['mes'],
			'anio'   => $mipos_period['anio'],
			'desde'  => $mipos_period['desde'],
			'hasta'  => $mipos_period['hasta'],
			's'      => $mipos_search,
			'orden'  => $mipos_orden,
		),
		admin_url( 'admin-post.php' )
	),
	'mipos_products_report'
);
?>
<div class="wrap mipos-wrap">
	<h1><?php esc_html_e( 'Productos vendidos', 'mipos' ); ?></h1>

	<?php MIPOS_Admin::notices(); ?>

	<form method="get" class="mipos-filters">
		<input type="hidden" name="page" value="mipos-productos">
		<?php MIPOS_Modal::form_field(); ?>

		<p class="mipos-filters__row">
			<label class="mipos-filters__field">
				<span><?php esc_html_e( 'Período', 'mipos' ); ?></span>
				<select name="tipo" id="mipos-period-type">
					<?php foreach ( MIPOS_Products_Report::periods() as $mipos_key => $mipos_label ) : ?>
						<option value="<?php echo esc_attr( $mipos_key ); ?>" <?php selected( $mipos_period['tipo'], $mipos_key ); ?>><?php echo esc_html( $mipos_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>

			<label class="mipos-filters__field" data-period="dia semana">
				<span><?php echo 'semana' === $mipos_period['tipo'] ? esc_html__( 'Un día de la semana', 'mipos' ) : esc_html__( 'Fecha', 'mipos' ); ?></span>
				<input type="date" name="fecha" value="<?php echo esc_attr( $mipos_period['fecha'] ); ?>">
			</label>

			<label class="mipos-filters__field" data-period="mes">
				<span><?php esc_html_e( 'Mes', 'mipos' ); ?></span>
				<input type="month" name="mes" value="<?php echo esc_attr( $mipos_period['mes'] ); ?>">
			</label>

			<label class="mipos-filters__field mipos-filters__field--small" data-period="anio">
				<span><?php esc_html_e( 'Año', 'mipos' ); ?></span>
				<input type="number" name="anio" min="2000" max="2100" step="1" value="<?php echo esc_attr( $mipos_period['anio'] ); ?>">
			</label>

			<label class="mipos-filters__field" data-period="rango">
				<span><?php esc_html_e( 'Desde', 'mipos' ); ?></span>
				<input type="date" name="desde" value="<?php echo esc_attr( $mipos_period['desde'] ); ?>">
			</label>

			<label class="mipos-filters__field" data-period="rango">
				<span><?php esc_html_e( 'Hasta', 'mipos' ); ?></span>
				<input type="date" name="hasta" value="<?php echo esc_attr( $mipos_period['hasta'] ); ?>">
			</label>

			<label class="mipos-filters__field">
				<span><?php esc_html_e( 'Buscar producto', 'mipos' ); ?></span>
				<input type="search" name="s" value="<?php echo esc_attr( $mipos_search ); ?>" placeholder="<?php esc_attr_e( 'Nombre…', 'mipos' ); ?>">
			</label>

			<label class="mipos-filters__field">
				<span><?php esc_html_e( 'Ordenar por', 'mipos' ); ?></span>
				<?php
				// Con una columna ordenada, ese orden entra en el desplegable como una
				// opción más y marcada: si no, cambiar las fechas o buscar devolvería la
				// tabla a su orden de fábrica sin que nadie lo pidiera.
				$mipos_ops = $mipos_ordenes;

				if ( ! isset( $mipos_ordenes[ $mipos_orden ] ) ) {
					$mipos_ops = array( $mipos_orden => __( 'La columna que elegiste', 'mipos' ) ) + $mipos_ops;
				}
				?>
				<select name="orden">
					<?php foreach ( $mipos_ops as $mipos_key => $mipos_label ) : ?>
						<option value="<?php echo esc_attr( $mipos_key ); ?>" <?php selected( $mipos_orden, $mipos_key ); ?>><?php echo esc_html( $mipos_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>

			<span class="mipos-filters__actions">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Ver', 'mipos' ); ?></button>
			</span>
		</p>
	</form>

	<script>
	// Muestra solo los campos del período elegido.
	( function () {
		var select = document.getElementById( 'mipos-period-type' );

		if ( ! select ) {
			return;
		}

		function apply() {
			var tipo = select.value;

			document.querySelectorAll( '[data-period]' ).forEach( function ( field ) {
				var shows = field.getAttribute( 'data-period' ).split( ' ' );
				field.style.display = shows.indexOf( tipo ) === -1 ? 'none' : '';
			} );
		}

		select.addEventListener( 'change', apply );
		apply();
	}() );
	</script>

	<div class="mipos-summary">
		<div class="mipos-summary__item">
			<span class="mipos-summary__label"><?php esc_html_e( 'Período', 'mipos' ); ?></span>
			<strong class="mipos-summary__period"><?php echo esc_html( $mipos_period['label'] ); ?></strong>
			<span class="mipos-summary__foot">
				<?php
				printf(
					/* translators: number of sales */
					esc_html( _n( '%s venta', '%s ventas', (int) $mipos_totals['orders'], 'mipos' ) ),
					esc_html( number_format_i18n( $mipos_totals['orders'] ) )
				);
				?>
			</span>
		</div>
		<div class="mipos-summary__item">
			<span class="mipos-summary__label"><?php esc_html_e( 'Unidades vendidas', 'mipos' ); ?></span>
			<strong><?php echo esc_html( number_format_i18n( $mipos_totals['units'] ) ); ?></strong>
			<span class="mipos-summary__foot">
				<?php
				printf(
					/* translators: number of distinct products */
					esc_html__( '%s productos distintos', 'mipos' ),
					esc_html( number_format_i18n( $mipos_totals['shown'] ) )
				);
				?>
			</span>
		</div>
		<div class="mipos-summary__item">
			<span class="mipos-summary__label"><?php esc_html_e( 'Vendido', 'mipos' ); ?></span>
			<strong><?php echo wp_kses_post( wc_price( $mipos_totals['sales'] ) ); ?></strong>
			<span class="mipos-summary__foot"><?php echo esc_html( sprintf( __( 'costo %s', 'mipos' ), mipos_price_text( $mipos_totals['cost'] ) ) ); ?></span>
		</div>
		<div class="mipos-summary__item mipos-kpi--accent">
			<span class="mipos-summary__label"><?php esc_html_e( 'Ganancia', 'mipos' ); ?></span>
			<strong><?php echo wp_kses_post( wc_price( $mipos_totals['profit'] ) ); ?></strong>
			<span class="mipos-summary__foot"><?php echo esc_html( sprintf( __( 'margen %s%%', 'mipos' ), number_format_i18n( $mipos_totals['margin'], 1 ) ) ); ?></span>
		</div>
	</div>

	<p>
		<a class="button button-primary" target="_blank" rel="noopener" href="<?php echo esc_url( $mipos_pdf ); ?>"><?php esc_html_e( 'Hoja para imprimir o PDF', 'mipos' ); ?></a>
		<a class="button" href="<?php echo esc_url( $mipos_csv ); ?>"><?php esc_html_e( 'Descargar en CSV', 'mipos' ); ?></a>
		<a class="button" href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-reportes' ) ); ?>"><?php esc_html_e( 'Ver Reportes', 'mipos' ); ?></a>
	</p>

	<?php
	// En el teléfono la tabla son tarjetas y el `<thead>` no se dibuja.
	// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
	echo MIPOS_Admin::sort_chips( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		array_merge( $mipos_th_orden, array( 'etiquetas' => $mipos_th ) )
	);
	?>

	<table class="wp-list-table widefat fixed striped mipos-products-table mipos-cards">
		<thead>
			<tr>
				<?php
				foreach ( $mipos_th as $mipos_clave => $mipos_et ) {
					// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
					echo MIPOS_Admin::sort_th( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						array_merge(
							$mipos_th_orden,
							array(
								'etiqueta' => $mipos_et,
								'clave'    => $mipos_clave,
								'clase'    => 'nombre' === $mipos_clave ? '' : 'mipos-num',
							)
						)
					);
				}
				?>
				<th><?php esc_html_e( 'Forma de pago', 'mipos' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php if ( empty( $mipos_rows ) ) : ?>
			<tr class="mipos-cards__empty">
				<td colspan="8">
					<?php if ( '' !== $mipos_search ) : ?>
						<?php esc_html_e( 'Ningún producto con ese nombre se vendió en este período.', 'mipos' ); ?>
					<?php else : ?>
						<?php esc_html_e( 'No hay ventas en este período.', 'mipos' ); ?>
					<?php endif; ?>
				</td>
			</tr>
		<?php else : ?>
			<?php $mipos_low = (float) MIPOS_Settings::get( 'low_margin', 15 ); ?>
			<?php foreach ( $mipos_rows as $mipos_row ) : ?>
				<tr>
					<td>
						<?php $mipos_editar = $mipos_row['id'] ? get_edit_post_link( $mipos_row['id'] ) : ''; ?>
						<?php if ( $mipos_editar ) : ?>
							<a href="<?php echo esc_url( $mipos_editar ); ?>"><?php echo esc_html( $mipos_row['name'] ); ?></a>
						<?php else : ?>
							<?php echo esc_html( $mipos_row['name'] ); ?>
						<?php endif; ?>
						<?php if ( ! empty( $mipos_row['discount_orders'] ) ) : ?>
							<?php
							// Dice en qué producto se hizo el descuento. El monto es el de
							// la venta, no la parte que le tocaría a este producto: por eso
							// no se resta aquí y se repite si la venta llevaba dos productos.
							?>
							<span class="mipos-hint mipos-fila-dto">
								<?php
								printf(
									/* translators: 1: cuántas ventas, 2: descuento de esas ventas */
									esc_html( _n( 'Salió en %1$d venta con %2$s de descuento', 'Salió en %1$d ventas con %2$s de descuento', (int) $mipos_row['discount_orders'], 'mipos' ) ),
									(int) $mipos_row['discount_orders'],
									esc_html( mipos_price_text( $mipos_row['discount'] ) )
								);
								?>
							</span>
						<?php endif; ?>
					</td>
					<td class="mipos-num" data-colname="<?php esc_attr_e( 'Unidades', 'mipos' ); ?>"><strong><?php echo esc_html( number_format_i18n( $mipos_row['units'] ) ); ?></strong></td>
					<td class="mipos-num" data-colname="<?php esc_attr_e( 'Vendido', 'mipos' ); ?>"><?php echo esc_html( mipos_price_text( $mipos_row['sales'] ) ); ?></td>
					<td class="mipos-num" data-colname="<?php esc_attr_e( 'Costo', 'mipos' ); ?>"><?php echo esc_html( mipos_price_text( $mipos_row['cost'] ) ); ?></td>
					<td class="mipos-num" data-colname="<?php esc_attr_e( 'Ganancia', 'mipos' ); ?>"><?php echo esc_html( mipos_price_text( $mipos_row['profit'] ) ); ?></td>
					<td class="mipos-num <?php echo $mipos_row['margin'] < $mipos_low ? 'mipos-debt' : ''; ?>" data-colname="<?php esc_attr_e( 'Margen', 'mipos' ); ?>">
						<?php echo esc_html( number_format_i18n( $mipos_row['margin'], 1 ) ); ?>%
					</td>
					<td class="mipos-num" data-colname="<?php esc_attr_e( 'Boletas', 'mipos' ); ?>"><?php echo esc_html( number_format_i18n( $mipos_row['orders'] ) ); ?></td>
					<td data-colname="<?php esc_attr_e( 'Forma de pago', 'mipos' ); ?>"><?php echo esc_html( isset( $mipos_row['methods_text'] ) ? $mipos_row['methods_text'] : '' ); ?></td>
				</tr>
			<?php endforeach; ?>
		<?php endif; ?>
		</tbody>
		<?php if ( ! empty( $mipos_rows ) ) : ?>
			<tfoot>
				<?php if ( ! empty( $mipos_totals['returns'] ) ) : ?>
					<?php
					// Las devoluciones YA están restadas en las filas de arriba, así que
					// esta fila no suma ni resta: dice de cuánto se está hablando. Sin
					// ella, un producto en cero o en negativo no tendría explicación.
					?>
					<tr>
						<th colspan="8" class="mipos-hint">
							<?php
							printf(
								/* translators: 1: cuántas devoluciones, 2: cuánto se devolvió */
								esc_html( _n( 'Incluye %1$d devolución del período por %2$s, ya restada de las filas.', 'Incluye %1$d devoluciones del período por %2$s, ya restadas de las filas.', (int) $mipos_totals['returns_count'], 'mipos' ) ),
								(int) $mipos_totals['returns_count'],
								esc_html( mipos_price_text( $mipos_totals['returns'] ) )
							);
							?>
						</th>
					</tr>
				<?php endif; ?>
				<?php if ( abs( $mipos_totals['discounts'] ) > 0.5 ) : ?>
					<?php
					// El descuento es de la venta, no de un producto: por eso va en su
					// propia fila y no repartido entre los de arriba. Sin esta fila la
					// tabla sumaba más de lo que se cobró. Ver trampa 40.
					?>
					<tr>
						<th>
							<?php
							if ( $mipos_totals['discounts'] < 0 ) {
								printf(
									/* translators: cuántas ventas llevaron descuento */
									esc_html( _n( 'Descuento de %s venta', 'Descuentos de %s ventas', (int) $mipos_totals['discount_orders'], 'mipos' ) ),
									esc_html( number_format_i18n( $mipos_totals['discount_orders'] ) )
								);
							} else {
								// Puede quedar POSITIVO: si en el período se devolvió el
								// descuento de una venta de otro mes, lo que hay es descuento
								// que volvió. Antes la fila solo se pintaba en negativo, así
								// que desaparecía y el pie sumaba un número sin explicación.
								esc_html_e( 'Descuentos devueltos de ventas de otro período', 'mipos' );
							}
							?>
						</th>
						<th></th>
						<th class="mipos-num" data-colname="<?php esc_attr_e( 'Vendido', 'mipos' ); ?>"><?php echo esc_html( mipos_price_text( $mipos_totals['discounts'] ) ); ?></th>
						<th></th>
						<th class="mipos-num" data-colname="<?php esc_attr_e( 'Ganancia', 'mipos' ); ?>"><?php echo esc_html( mipos_price_text( $mipos_totals['discounts'] ) ); ?></th>
						<th></th>
						<th></th>
						<th></th>
					</tr>
				<?php endif; ?>
				<tr>
					<th><?php esc_html_e( 'Total', 'mipos' ); ?></th>
					<th class="mipos-num" data-colname="<?php esc_attr_e( 'Unidades', 'mipos' ); ?>"><?php echo esc_html( number_format_i18n( $mipos_totals['units'] ) ); ?></th>
					<th class="mipos-num" data-colname="<?php esc_attr_e( 'Vendido', 'mipos' ); ?>"><?php echo esc_html( mipos_price_text( $mipos_totals['sales'] ) ); ?></th>
					<th class="mipos-num" data-colname="<?php esc_attr_e( 'Costo', 'mipos' ); ?>"><?php echo esc_html( mipos_price_text( $mipos_totals['cost'] ) ); ?></th>
					<th class="mipos-num" data-colname="<?php esc_attr_e( 'Ganancia', 'mipos' ); ?>"><?php echo esc_html( mipos_price_text( $mipos_totals['profit'] ) ); ?></th>
					<th class="mipos-num" data-colname="<?php esc_attr_e( 'Margen', 'mipos' ); ?>"><?php echo esc_html( number_format_i18n( $mipos_totals['margin'], 1 ) ); ?>%</th>
					<?php // Las ventas del período, no la suma de la columna: un producto puede salir en varias. ?>
					<th class="mipos-num" data-colname="<?php esc_attr_e( 'Boletas', 'mipos' ); ?>"><?php echo esc_html( number_format_i18n( $mipos_totals['orders'] ) ); ?></th>
					<th></th>
				</tr>
			</tfoot>
		<?php endif; ?>
	</table>

	<p class="mipos-hint">
		<?php esc_html_e( 'La ganancia es lo vendido menos el costo que tenía el producto en el momento de la venta. Los productos sin costo cargado aparecen con 100% de margen.', 'mipos' ); ?>
		<?php esc_html_e( 'Cada producto se muestra a precio de lista por las unidades que salieron; los descuentos que hiciste en la venta se restan al final, porque son de la venta entera y no de un producto.', 'mipos' ); ?>
		<?php esc_html_e( 'Debajo del producto dice si salió en una venta con descuento y de cuánto era: ese monto es el de la venta completa —se repite si la venta llevaba varios productos— y por eso no se suma ahí, sino una sola vez en la fila del descuento, al pie de la tabla.', 'mipos' ); ?>
	</p>
</div>
