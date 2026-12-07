<?php
/**
 * Pantalla de gastos.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

$mipos_range  = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : 'month';
$mipos_from   = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
$mipos_to     = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';
$mipos_period = MIPOS_Reports::resolve_range( $mipos_range, $mipos_from, $mipos_to );
$mipos_totals = MIPOS_Expenses::totals( $mipos_period['from'], $mipos_period['to'] );

// Filtrar por proveedor: se llega tocando su fila en el panel de arriba.
$mipos_prov   = isset( $_GET['proveedor'] ) ? sanitize_text_field( wp_unslash( $_GET['proveedor'] ) ) : '';
$mipos_list   = MIPOS_Expenses::get_range( $mipos_period['from'], $mipos_period['to'], 500, false, $mipos_prov );

// A quién le compró en este período. Una consulta.
$mipos_provs  = MIPOS_Expenses::suppliers( $mipos_period['from'], $mipos_period['to'] );
$mipos_prov_c = MIPOS_Expenses::supplier_columns();
$mipos_prov_p = mipos_parse_sort(
	isset( $_GET['prov_por'] ) ? sanitize_key( wp_unslash( $_GET['prov_por'] ) ) : 'total_desc',
	$mipos_prov_c,
	'total'
);
$mipos_provs  = mipos_sort_rows( $mipos_provs, $mipos_prov_p['columna'], $mipos_prov_p['dir'], array( 'nombre' ) );

$mipos_prov_orden = array(
	'orden'    => $mipos_prov_p['columna'],
	'dir'      => $mipos_prov_p['dir'],
	'columnas' => $mipos_prov_c,
	'arg'      => 'prov_por',
	'arg_pag'  => 'paged',
	'ancla'    => 'mipos-proveedores',
);

// Los nombres ya usados, para escribirlos una sola vez en la vida.
$mipos_prov_nombres = MIPOS_Expenses::supplier_names();

/**
 * La URL de la pantalla con el período puesto y lo que se le agregue.
 *
 * El período viaja en todos los enlaces: si no, tocar un proveedor devolvería
 * la pantalla a "este mes" sin que nadie lo pidiera.
 *
 * @param array $extra Parámetros de más.
 * @return string
 */
$mipos_url = function ( $extra = array() ) use ( $mipos_period ) {
	return MIPOS_Modal::url(
		'mipos-gastos',
		array_merge(
			array(
				'range' => 'custom',
				'from'  => $mipos_period['from'],
				'to'    => $mipos_period['to'],
			),
			$extra
		)
	);
};

// Qué productos trajo cada compra de mercadería, en UNA consulta para toda la
// tabla. Sin esto habría que pedirlos por fila.
$mipos_detalle = MIPOS_Expenses::items_for_expenses( wp_list_pluck( $mipos_list, 'id' ) );
$mipos_cats   = MIPOS_Expenses::categories();
$mipos_ingresos = MIPOS_Cash_In::get_range( $mipos_period['from'], $mipos_period['to'] );
$mipos_ing_tot  = MIPOS_Cash_In::totals( $mipos_period['from'], $mipos_period['to'] );

// Se llega con ?nuevo=1 desde el botón "+ Gasto" de la pantalla Vender: el
// cursor cae en el formulario, y de paso el navegador lo trae a la vista.
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$mipos_nuevo  = ! empty( $_GET['nuevo'] );

?>
<div class="wrap mipos-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Gastos', 'mipos' ); ?></h1>
	<a
		class="page-title-action mipos-modal-trigger"
		href="<?php echo esc_url( admin_url( 'admin.php?page=mipos-gastos&retirar=1' ) ); ?>"
		data-mipos-title="<?php esc_attr_e( 'Retirar efectivo', 'mipos' ); ?>"
	><?php esc_html_e( 'Retirar efectivo', 'mipos' ); ?></a>
	<a
		class="page-title-action mipos-modal-trigger"
		href="<?php echo esc_url( admin_url( 'admin.php?page=mipos-gastos&ingresar=1' ) ); ?>"
		data-mipos-title="<?php esc_attr_e( 'Ingresar efectivo', 'mipos' ); ?>"
	><?php esc_html_e( 'Ingresar efectivo', 'mipos' ); ?></a>
	<a
		class="page-title-action mipos-modal-trigger"
		href="<?php echo esc_url( admin_url( 'admin.php?page=mipos-gastos&merma=1' ) ); ?>"
		data-mipos-title="<?php esc_attr_e( 'Anotar una merma', 'mipos' ); ?>"
	><?php esc_html_e( 'Anotar merma', 'mipos' ); ?></a>
	<?php if ( ! MIPOS_Modal::is_modal() ) : ?>
		<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=mipos' ) ); ?>"><?php esc_html_e( 'Ir a vender', 'mipos' ); ?></a>
	<?php endif; ?>
	<hr class="wp-header-end">

	<?php MIPOS_Admin::notices(); ?>

	<div class="mipos-range">
		<?php foreach ( MIPOS_Reports::presets() as $mipos_key => $mipos_label ) : ?>
			<a
				class="mipos-range__item <?php echo $mipos_period['key'] === $mipos_key ? 'is-active' : ''; ?>"
				href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-gastos', array( 'range' => $mipos_key ) ) ); ?>"
			><?php echo esc_html( $mipos_label ); ?></a>
		<?php endforeach; ?>

		<form method="get" class="mipos-range__custom">
			<input type="hidden" name="page" value="mipos-gastos">
			<input type="hidden" name="range" value="custom">
			<?php MIPOS_Modal::form_field(); ?>
			<label for="mipos-expense-from"><?php esc_html_e( 'Desde', 'mipos' ); ?></label>
			<input type="date" id="mipos-expense-from" name="from" value="<?php echo esc_attr( $mipos_period['from'] ); ?>">
			<label for="mipos-expense-to"><?php esc_html_e( 'Hasta', 'mipos' ); ?></label>
			<input type="date" id="mipos-expense-to" name="to" value="<?php echo esc_attr( $mipos_period['to'] ); ?>">
			<button type="submit" class="button"><?php esc_html_e( 'Ver', 'mipos' ); ?></button>
		</form>
	</div>

	<p class="mipos-hint">
		<?php
		printf(
			/* translators: 1: start date, 2: end date */
			esc_html__( 'Período: %1$s a %2$s.', 'mipos' ),
			esc_html( mysql2date( 'd/m/Y', $mipos_period['from'] ) ),
			esc_html( mysql2date( 'd/m/Y', $mipos_period['to'] ) )
		);
		?>
		<a href="<?php echo esc_url( MIPOS_Expenses::csv_url( $mipos_period['from'], $mipos_period['to'], $mipos_prov ) ); ?>">
			<?php esc_html_e( 'Descargar estos gastos (CSV)', 'mipos' ); ?>
		</a>
	</p>

	<div class="mipos-kpis">
		<div class="mipos-kpi">
			<span class="mipos-kpi__label"><?php esc_html_e( 'Gastos operativos', 'mipos' ); ?></span>
			<strong><?php echo wp_kses_post( wc_price( $mipos_totals['operating'] ) ); ?></strong>
			<span class="mipos-kpi__foot"><?php esc_html_e( 'lo que cuesta tener el local abierto', 'mipos' ); ?></span>
		</div>
		<div class="mipos-kpi">
			<span class="mipos-kpi__label"><?php esc_html_e( 'Compra de mercadería', 'mipos' ); ?></span>
			<strong><?php echo wp_kses_post( wc_price( $mipos_totals['stock'] ) ); ?></strong>
			<span class="mipos-kpi__foot"><?php esc_html_e( 'no se resta a la utilidad: ya entra como costo al vender', 'mipos' ); ?></span>
		</div>
		<div class="mipos-kpi">
			<span class="mipos-kpi__label"><?php esc_html_e( 'Salida de caja total', 'mipos' ); ?></span>
			<strong><?php echo wp_kses_post( wc_price( $mipos_totals['all'] ) ); ?></strong>
			<span class="mipos-kpi__foot"><?php echo esc_html( count( $mipos_list ) ); ?> <?php esc_html_e( 'movimientos', 'mipos' ); ?></span>
		</div>
	</div>

	<?php if ( $mipos_totals['imported'] > 0 ) : ?>
		<p class="mipos-hint">
			<?php
			printf(
				/* translators: imported expenses amount */
				esc_html__( 'Del total, %s viene del sistema anterior (filas marcadas “histórico”). Esos gastos no se restan en Reportes, porque sus ventas tampoco están ahí.', 'mipos' ),
				esc_html( mipos_price_text( $mipos_totals['imported'] ) )
			);
			?>
		</p>
	<?php endif; ?>

	<div class="mipos-two-col">
		<section class="mipos-panel">
			<h2><?php esc_html_e( 'Anotar un gasto', 'mipos' ); ?></h2>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="mipos_save_expense">
				<?php wp_nonce_field( 'mipos_save_expense' ); ?>
				<?php MIPOS_Modal::form_field(); ?>

				<div class="mipos-field">
					<label for="mipos-expense-date"><?php esc_html_e( 'Fecha', 'mipos' ); ?></label>
					<input type="date" id="mipos-expense-date" name="date" value="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" required>
				</div>
				<div class="mipos-field">
					<label for="mipos-expense-cat"><?php esc_html_e( 'Categoría', 'mipos' ); ?></label>
					<select id="mipos-expense-cat" name="category">
						<?php foreach ( $mipos_cats as $mipos_key => $mipos_label ) : ?>
							<option value="<?php echo esc_attr( $mipos_key ); ?>" <?php selected( 'servicios', $mipos_key ); ?>><?php echo esc_html( $mipos_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="mipos-field">
					<label for="mipos-expense-desc"><?php esc_html_e( 'Descripción', 'mipos' ); ?></label>
					<input type="text" id="mipos-expense-desc" name="description" placeholder="<?php esc_attr_e( 'Ej: luz del local, mes de marzo', 'mipos' ); ?>" <?php echo $mipos_nuevo ? 'autofocus' : ''; ?>>
				</div>
				<div class="mipos-field">
					<label for="mipos-expense-supplier"><?php esc_html_e( 'Proveedor', 'mipos' ); ?></label>
					<?php
					// Con la lista de los que ya existen: escribir "Distrib. Sur" donde
					// siempre se puso "Distribuidora Sur" parte el proveedor en dos, y
					// eso no se nota hasta que el panel de arriba muestra los dos.
					?>
					<input type="text" id="mipos-expense-supplier" name="supplier" list="mipos-proveedores-lista" autocomplete="off">
					<datalist id="mipos-proveedores-lista">
						<?php foreach ( $mipos_prov_nombres as $mipos_nombre ) : ?>
							<option value="<?php echo esc_attr( $mipos_nombre ); ?>"></option>
						<?php endforeach; ?>
					</datalist>
				</div>
				<?php
				// Compra de mercadería: se eligen los productos que entraron.
				// El bloque lo muestra y esconde el JS según la categoría.
				?>
				<div class="mipos-field mipos-compra" id="mipos-compra" hidden>
					<span class="mipos-label"><?php esc_html_e( 'Productos comprados', 'mipos' ); ?></span>
					<p class="mipos-hint"><?php esc_html_e( 'Búscalos por nombre o código. Al guardar, la cantidad entra al stock y el costo del producto queda en lo que pagaste.', 'mipos' ); ?></p>

					<div class="mipos-compra__buscar">
						<input type="text" id="mipos-compra-buscar" placeholder="<?php esc_attr_e( 'Buscar producto…', 'mipos' ); ?>" autocomplete="off">
						<button type="button" class="button" id="mipos-compra-agregar"><?php esc_html_e( 'Buscar', 'mipos' ); ?></button>
					</div>
					<div id="mipos-compra-resultados" class="mipos-results" hidden></div>

					<?php
					// El descuento general no se manda al servidor: lo único que viaja es el
					// costo ya rebajado de cada línea. Guardar el porcentaje pediría una
					// columna nueva en la tabla de la compra, y lo que hace falta saber
					// después es a cómo quedó el producto, no cómo se negoció.
					?>
					<div class="mipos-compra__dto">
						<label for="mipos-compra-dto"><?php esc_html_e( 'Descuento del proveedor', 'mipos' ); ?></label>
						<span class="mipos-compra__dto-campo">
							<input type="number" id="mipos-compra-dto" min="0" max="100" step="any" inputmode="decimal" placeholder="0">
							<span aria-hidden="true">%</span>
						</span>
						<button type="button" class="button button-small" id="mipos-compra-dto-todos"><?php esc_html_e( 'Aplicar a todos', 'mipos' ); ?></button>
						<span class="mipos-hint"><?php esc_html_e( 'Se lo pone a los productos que vayas agregando. Si a alguno no se lo hacen, o le hacen otro, cámbialo en su fila: ese deja de seguir al general.', 'mipos' ); ?></span>
					</div>

					<table class="mipos-compra__tabla" id="mipos-compra-tabla" hidden>
						<thead>
							<tr>
								<th><?php esc_html_e( 'Producto', 'mipos' ); ?></th>
								<th class="mipos-num"><?php esc_html_e( 'Cantidad', 'mipos' ); ?></th>
								<th class="mipos-num"><?php esc_html_e( 'Costo c/u', 'mipos' ); ?></th>
								<th class="mipos-num"><?php esc_html_e( 'Dto %', 'mipos' ); ?></th>
								<th class="mipos-num"><?php esc_html_e( 'Subtotal', 'mipos' ); ?></th>
								<th><span class="screen-reader-text"><?php esc_html_e( 'Quitar', 'mipos' ); ?></span></th>
							</tr>
						</thead>
						<tbody id="mipos-compra-lineas"></tbody>
					</table>

					<p class="mipos-compra__suma" id="mipos-compra-suma" hidden></p>
				</div>

				<div class="mipos-field">
					<label for="mipos-expense-amount"><?php esc_html_e( 'Monto', 'mipos' ); ?></label>
					<input type="number" id="mipos-expense-amount" name="amount" min="0" step="any" required>
					<p class="mipos-hint" id="mipos-compra-aviso" hidden></p>
				</div>
				<div class="mipos-field">
					<label for="mipos-expense-method"><?php esc_html_e( 'Medio de pago', 'mipos' ); ?></label>
					<?php
					// La lista propia de los gastos: la del POS incluye "Fiado (cuenta
					// del cliente)", y pagar el arriendo con la cuenta de un cliente no
					// significa nada.
					?>
					<select id="mipos-expense-method" name="method">
						<?php foreach ( MIPOS_Expenses::payment_methods() as $mipos_key => $mipos_label ) : ?>
							<?php if ( 'fiado' === $mipos_key ) { continue; } ?>
							<option value="<?php echo esc_attr( $mipos_key ); ?>"><?php echo esc_html( $mipos_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>

				<button type="submit" class="button button-primary"><?php esc_html_e( 'Guardar gasto', 'mipos' ); ?></button>
			</form>
		</section>

		<section class="mipos-panel">
			<h2><?php esc_html_e( 'Por categoría', 'mipos' ); ?></h2>

			<?php if ( empty( $mipos_totals['by_category'] ) ) : ?>
				<p class="mipos-empty"><?php esc_html_e( 'Sin gastos en este período.', 'mipos' ); ?></p>
			<?php else : ?>
				<ul class="mipos-rank">
					<?php
					$mipos_max = max( $mipos_totals['by_category'] );

					foreach ( $mipos_totals['by_category'] as $mipos_cat => $mipos_amount ) :
						$mipos_pct = $mipos_max > 0 ? ( $mipos_amount / $mipos_max ) * 100 : 0;
						?>
						<li>
							<div class="mipos-rank__head">
								<span><?php echo esc_html( MIPOS_Expenses::category_label( $mipos_cat ) ); ?></span>
								<strong><?php echo esc_html( mipos_price_text( $mipos_amount ) ); ?></strong>
							</div>
							<div class="mipos-rank__bar">
								<span style="width:<?php echo esc_attr( round( $mipos_pct, 1 ) ); ?>%;background:<?php echo 'mercaderia' === $mipos_cat ? '#8a94a6' : '#c2410c'; ?>"></span>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
	</div>

	<section class="mipos-panel">
		<h2><?php esc_html_e( 'Entradas de efectivo del período', 'mipos' ); ?></h2>

		<?php if ( empty( $mipos_ingresos ) ) : ?>
			<p class="mipos-empty"><?php esc_html_e( 'No entró plata al cajón en estas fechas, fuera de las ventas.', 'mipos' ); ?></p>
		<?php else : ?>
			<p class="mipos-hint">
				<?php
				printf(
					/* translators: 1: total que entró, 2: parte que cuenta como ingreso del negocio */
					esc_html__( 'Entraron %1$s al cajón. De eso, %2$s está marcado como ingreso del negocio; el resto solo mueve efectivo y no toca la ganancia.', 'mipos' ),
					esc_html( mipos_price_text( $mipos_ing_tot['total'] ) ),
					esc_html( mipos_price_text( $mipos_ing_tot['profit'] ) )
				);
				?>
			</p>

			<table class="wp-list-table widefat fixed striped mipos-cards">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Fecha', 'mipos' ); ?></th>
						<th><?php esc_html_e( 'De dónde salió', 'mipos' ); ?></th>
						<th><?php esc_html_e( 'Cuenta como ingreso', 'mipos' ); ?></th>
						<th><?php esc_html_e( 'Monto', 'mipos' ); ?></th>
						<th></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $mipos_ingresos as $mipos_ing ) : ?>
					<tr>
						<td><?php echo esc_html( mysql2date( 'd/m/Y', $mipos_ing->income_date ) ); ?></td>
						<td data-colname="<?php esc_attr_e( 'De dónde salió', 'mipos' ); ?>"><?php echo esc_html( $mipos_ing->description ); ?></td>
						<td data-colname="<?php esc_attr_e( 'Cuenta como ingreso', 'mipos' ); ?>">
							<?php echo $mipos_ing->counts_profit ? esc_html__( 'Sí', 'mipos' ) : esc_html__( 'No, solo mueve caja', 'mipos' ); ?>
						</td>
						<td data-colname="<?php esc_attr_e( 'Monto', 'mipos' ); ?>">+<?php echo esc_html( mipos_price_text( $mipos_ing->amount ) ); ?></td>
						<td>
							<a
								class="mipos-delete"
								href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mipos_delete_cash_in&id=' . (int) $mipos_ing->id . ( MIPOS_Modal::is_modal() ? '&mipos_modal=1' : '' ) ), 'mipos_delete_cash_in_' . (int) $mipos_ing->id ) ); ?>"
								onclick="return confirm('<?php echo esc_js( __( '¿Eliminar este ingreso?', 'mipos' ) ); ?>');"
							><?php esc_html_e( 'Eliminar', 'mipos' ); ?></a>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</section>

	<section class="mipos-panel" id="mipos-proveedores">
		<h2><?php esc_html_e( 'A quién le compro', 'mipos' ); ?></h2>

		<?php if ( empty( $mipos_provs ) ) : ?>
			<p class="mipos-empty">
				<?php esc_html_e( 'Ningún gasto de estas fechas tiene proveedor anotado. El campo "Proveedor" del formulario es el que llena esta tabla.', 'mipos' ); ?>
			</p>
		<?php else : ?>
			<?php
			$mipos_prov_th = array(
				'nombre'  => __( 'Proveedor', 'mipos' ),
				'compras' => __( 'Compras', 'mipos' ),
				'total'   => __( 'Total', 'mipos' ),
				'ultima'  => __( 'Última', 'mipos' ),
			);

			// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
			echo MIPOS_Admin::sort_chips( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				array_merge( $mipos_prov_orden, array( 'etiquetas' => $mipos_prov_th ) )
			);
			?>

			<table class="wp-list-table widefat fixed striped mipos-cards">
				<thead>
					<tr>
						<?php
						foreach ( $mipos_prov_th as $mipos_clave => $mipos_et ) {
							// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
							echo MIPOS_Admin::sort_th( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								array_merge(
									$mipos_prov_orden,
									array(
										'etiqueta' => $mipos_et,
										'clave'    => $mipos_clave,
										'clase'    => 'nombre' === $mipos_clave ? '' : 'mipos-num',
									)
								)
							);
						}
						?>
						<?php
						// `mipos-num` en el `<th>` y no solo en la celda: en estas tablas
						// la alineación la decide la clase del encabezado (trampas 13 y
						// 14). Las otras cuatro columnas la reciben de `sort_th()`.
						?>
						<th class="mipos-num"><?php esc_html_e( 'De eso, mercadería', 'mipos' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $mipos_provs as $mipos_p ) : ?>
						<tr>
							<td>
								<a href="<?php echo esc_url( $mipos_url( array( 'proveedor' => $mipos_p['nombre'] ) ) ); ?>#mipos-movimientos">
									<?php echo esc_html( $mipos_p['nombre'] ); ?>
								</a>
							</td>
							<td class="mipos-num" data-colname="<?php esc_attr_e( 'Compras', 'mipos' ); ?>">
								<?php echo esc_html( number_format_i18n( $mipos_p['compras'] ) ); ?>
							</td>
							<td class="mipos-num" data-colname="<?php esc_attr_e( 'Total', 'mipos' ); ?>">
								<?php echo esc_html( mipos_price_text( $mipos_p['total'] ) ); ?>
							</td>
							<td class="mipos-num" data-colname="<?php esc_attr_e( 'Última', 'mipos' ); ?>">
								<?php echo esc_html( mysql2date( 'd/m/Y', $mipos_p['ultima'] ) ); ?>
								<?php if ( null !== $mipos_p['dias'] ) : ?>
									<span class="mipos-hint">
										<?php
										// "hace 0 días" no lo dice nadie.
										if ( 0 === (int) $mipos_p['dias'] ) {
											esc_html_e( 'hoy', 'mipos' );
										} elseif ( 1 === (int) $mipos_p['dias'] ) {
											esc_html_e( 'ayer', 'mipos' );
										} else {
											printf(
												/* translators: días desde la última compra */
												esc_html__( 'hace %s días', 'mipos' ),
												esc_html( number_format_i18n( $mipos_p['dias'] ) )
											);
										}
										?>
									</span>
								<?php endif; ?>
							</td>
							<td class="mipos-num" data-colname="<?php esc_attr_e( 'De eso, mercadería', 'mipos' ); ?>">
								<?php echo $mipos_p['mercaderia'] > 0 ? esc_html( mipos_price_text( $mipos_p['mercaderia'] ) ) : '<span class="mipos-hint">&mdash;</span>'; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<p class="mipos-hint">
				<?php esc_html_e( 'Toca un proveedor para ver solo sus movimientos. Son los gastos con proveedor anotado: el arriendo y la luz también cuentan si les pusiste a quién se le paga.', 'mipos' ); ?>
			</p>

			<?php
			// Juntar dos nombres del mismo proveedor. Mayúsculas y tildes ya se
			// agrupan solas —lo hace la colación de la columna—, así que esto es
			// para los que están escritos de otra manera: "Distrib. Sur" y
			// "Distribuidora Sur".
			?>
			<details class="mipos-renombrar">
				<summary><?php esc_html_e( '¿El mismo proveedor aparece dos veces?', 'mipos' ); ?></summary>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mipos-renombrar__form">
					<input type="hidden" name="action" value="mipos_rename_supplier">
					<?php wp_nonce_field( 'mipos_rename_supplier' ); ?>
					<?php MIPOS_Modal::form_field(); ?>

					<label for="mipos-prov-de"><?php esc_html_e( 'Cambiar', 'mipos' ); ?></label>
					<select id="mipos-prov-de" name="de" required>
						<option value=""><?php esc_html_e( 'Elige uno…', 'mipos' ); ?></option>
						<?php foreach ( $mipos_prov_nombres as $mipos_nombre ) : ?>
							<option value="<?php echo esc_attr( $mipos_nombre ); ?>"><?php echo esc_html( $mipos_nombre ); ?></option>
						<?php endforeach; ?>
					</select>

					<label for="mipos-prov-a"><?php esc_html_e( 'por', 'mipos' ); ?></label>
					<input type="text" id="mipos-prov-a" name="a" list="mipos-proveedores-lista" required>

					<button type="submit" class="button"><?php esc_html_e( 'Cambiar el nombre', 'mipos' ); ?></button>

					<span class="mipos-hint">
						<?php esc_html_e( 'Cambia el nombre en todos sus gastos, también en los de otras fechas. Si escribes el nombre de otro proveedor que ya existe, los dos quedan como uno solo.', 'mipos' ); ?>
					</span>
				</form>
			</details>
		<?php endif; ?>
	</section>

	<section class="mipos-panel" id="mipos-movimientos">
		<h2><?php esc_html_e( 'Movimientos del período', 'mipos' ); ?></h2>

		<?php if ( '' !== $mipos_prov ) : ?>
			<p class="mipos-hint">
				<?php
				printf(
					/* translators: nombre del proveedor por el que se filtra */
					esc_html__( 'Solo los de %s.', 'mipos' ),
					'<strong>' . esc_html( $mipos_prov ) . '</strong>'
				);
				?>
				<a href="<?php echo esc_url( $mipos_url() ); ?>#mipos-movimientos"><?php esc_html_e( 'Ver todos', 'mipos' ); ?></a>
			</p>
		<?php endif; ?>

		<?php if ( empty( $mipos_list ) ) : ?>
			<p class="mipos-empty"><?php esc_html_e( 'Todavía no hay gastos anotados en estas fechas.', 'mipos' ); ?></p>
		<?php else : ?>
			<table class="wp-list-table widefat fixed striped mipos-cards">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Fecha', 'mipos' ); ?></th>
						<th><?php esc_html_e( 'Categoría', 'mipos' ); ?></th>
						<th><?php esc_html_e( 'Descripción', 'mipos' ); ?></th>
						<th><?php esc_html_e( 'Proveedor', 'mipos' ); ?></th>
						<th><?php esc_html_e( 'Monto', 'mipos' ); ?></th>
						<th></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $mipos_list as $mipos_row ) : ?>
					<tr>
						<td><?php echo esc_html( mysql2date( 'd/m/Y', $mipos_row->expense_date ) ); ?></td>
						<td data-colname="<?php esc_attr_e( 'Categoría', 'mipos' ); ?>">
							<?php echo esc_html( MIPOS_Expenses::category_label( $mipos_row->category ) ); ?>
							<?php if ( isset( $mipos_row->source ) && MIPOS_Expenses::IMPORTED === $mipos_row->source ) : ?>
								<span class="mipos-tag"><?php esc_html_e( 'histórico', 'mipos' ); ?></span>
							<?php endif; ?>
						</td>
						<td data-colname="<?php esc_attr_e( 'Descripción', 'mipos' ); ?>"><?php echo esc_html( $mipos_row->description ); ?></td>
						<td data-colname="<?php esc_attr_e( 'Proveedor', 'mipos' ); ?>"><?php echo esc_html( $mipos_row->supplier ); ?></td>
						<td data-colname="<?php esc_attr_e( 'Monto', 'mipos' ); ?>"><?php echo esc_html( mipos_price_text( $mipos_row->amount ) ); ?></td>
						<td>
							<a
								class="mipos-delete"
								href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mipos_delete_expense&id=' . (int) $mipos_row->id . ( MIPOS_Modal::is_modal() ? '&mipos_modal=1' : '' ) ), 'mipos_delete_expense_' . (int) $mipos_row->id ) ); ?>"
								onclick="return confirm('<?php echo esc_js( __( '¿Eliminar este gasto?', 'mipos' ) ); ?>');"
							><?php esc_html_e( 'Eliminar', 'mipos' ); ?></a>
						</td>
					</tr>
					<?php if ( ! empty( $mipos_detalle[ (int) $mipos_row->id ] ) ) : ?>
						<?php
						// El detalle va en su propia fila y no dentro de la celda: la tabla es
						// `fixed`, o sea que la celda mide lo que mide su columna, y ahí dentro
						// el nombre de un producto se parte palabra por palabra. Es lo mismo
						// que hace Ventas con el formulario de corrección.
						?>
						<tr class="mipos-detalle-fila">
							<td colspan="6">
								<details class="mipos-compra-detalle">
									<summary>
										<?php
										printf(
											/* translators: cuántos productos trajo la compra */
											esc_html( _n( 'Ver el producto', 'Ver los %d productos', count( $mipos_detalle[ (int) $mipos_row->id ] ), 'mipos' ) ),
											count( $mipos_detalle[ (int) $mipos_row->id ] )
										);
										?>
									</summary>
									<ul class="mipos-compra-detalle__lista">
										<?php foreach ( $mipos_detalle[ (int) $mipos_row->id ] as $mipos_linea ) : ?>
											<li>
												<span class="mipos-compra-detalle__nombre">
													<?php echo esc_html( $mipos_linea['nombre'] ? $mipos_linea['nombre'] : __( '(producto borrado)', 'mipos' ) ); ?>
												</span>
												<span class="mipos-compra-detalle__num">
													<?php
													printf(
														/* translators: 1: unidades, 2: costo unitario, 3: subtotal */
														esc_html__( '%1$s × %2$s = %3$s', 'mipos' ),
														esc_html( wc_stock_amount( $mipos_linea['qty'] ) ),
														esc_html( mipos_price_text( $mipos_linea['unit_cost'] ) ),
														esc_html( mipos_price_text( $mipos_linea['qty'] * $mipos_linea['unit_cost'] ) )
													);
													?>
												</span>
											</li>
										<?php endforeach; ?>
									</ul>
								</details>
							</td>
						</tr>
					<?php endif; ?>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</section>
</div>
