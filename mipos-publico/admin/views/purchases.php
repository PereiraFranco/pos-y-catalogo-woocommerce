<?php
/**
 * Pantalla de compras de mercadería.
 *
 * Es el mismo gasto de categoría "mercadería" que ya se podía anotar desde
 * Gastos — misma tabla, mismo guardado, misma cuenta en Reportes y en el corte.
 * Lo que cambia es el mostrador: acá no hay que elegir categoría, el buscador de
 * productos está siempre a la vista, y **lo que se lleva tecleado sobrevive a
 * cerrar la página**, que es lo que hacía falta comprando dentro del local con
 * el teléfono en la mano.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

$mipos_range  = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : 'month';
$mipos_from   = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
$mipos_to     = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';
$mipos_period = MIPOS_Reports::resolve_range( $mipos_range, $mipos_from, $mipos_to );

// Solo las compras de mercadería: el resto de los gastos vive en su pantalla.
//
// El filtro lo hace el SQL. Antes se pedían los gastos y se filtraban después
// en PHP, con una llamada que además pasaba `true` donde va el límite: eso es
// `LIMIT 1`, o sea que venía UN gasto y, si no era una compra, la lista salía
// vacía aunque hubiera compras.
$mipos_compras = MIPOS_Expenses::purchases_in_range( $mipos_period['from'], $mipos_period['to'] );

// Cuántos productos trajo cada una y cuáles, en dos consultas para toda la
// tabla.
$mipos_items   = MIPOS_Expenses::items_by_expense( wp_list_pluck( $mipos_compras, 'id' ) );
$mipos_detalle = MIPOS_Expenses::items_for_expenses( wp_list_pluck( $mipos_compras, 'id' ) );
$mipos_total = 0.0;

foreach ( $mipos_compras as $mipos_row ) {
	$mipos_total += (float) $mipos_row->amount;
}
?>
<div class="wrap mipos-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Compras Productos', 'mipos' ); ?></h1>
	<?php if ( ! MIPOS_Modal::is_modal() ) : ?>
		<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=mipos-gastos' ) ); ?>"><?php esc_html_e( 'Otros gastos', 'mipos' ); ?></a>
	<?php endif; ?>
	<hr class="wp-header-end">

	<?php MIPOS_Admin::notices(); ?>

	<p class="mipos-hint">
		<?php esc_html_e( 'Lo que le compras a un proveedor. Al guardar, la cantidad entra al stock y el costo de cada producto queda en lo que pagaste esta vez. Queda anotado como gasto de mercadería, igual que si lo hubieras hecho desde Gastos.', 'mipos' ); ?>
	</p>

	<div class="mipos-range">
		<?php foreach ( MIPOS_Reports::presets() as $mipos_key => $mipos_label ) : ?>
			<a
				class="mipos-range__item <?php echo $mipos_period['key'] === $mipos_key ? 'is-active' : ''; ?>"
				href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-compras', array( 'range' => $mipos_key ) ) ); ?>"
			><?php echo esc_html( $mipos_label ); ?></a>
		<?php endforeach; ?>
	</div>

	<?php
	// Los dos paneles a lo ancho, uno debajo del otro, y no en dos columnas: el
	// formulario tiene una tabla de productos con cuatro columnas de números y
	// la lista de compras es otra tabla. A media pantalla las dos quedaban
	// apretadas y con la tabla deslizándose de lado.
	?>
	<section class="mipos-panel">
		<h2><?php esc_html_e( 'Anotar una compra', 'mipos' ); ?></h2>

		<div class="notice notice-info inline mipos-borrador" id="mipos-borrador" hidden>
			<p>
				<strong><?php esc_html_e( 'Tienes una compra a medio anotar.', 'mipos' ); ?></strong>
				<?php esc_html_e( 'La recuperamos tal como la dejaste. Sigue agregando productos y guarda cuando termines.', 'mipos' ); ?>
			</p>
			<p>
				<button type="button" class="button button-small" data-descartar><?php esc_html_e( 'Descartar y empezar de nuevo', 'mipos' ); ?></button>
			</p>
		</div>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mipos-compra-form">
			<input type="hidden" name="action" value="mipos_save_expense">
			<input type="hidden" name="origen" value="compras">
			<input type="hidden" name="category" value="mercaderia">
			<?php wp_nonce_field( 'mipos_save_expense' ); ?>
			<?php MIPOS_Modal::form_field(); ?>

			<div class="mipos-field-row">
				<div class="mipos-field">
					<label for="mipos-expense-date"><?php esc_html_e( 'Fecha', 'mipos' ); ?></label>
					<input type="date" id="mipos-expense-date" name="date" value="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" required>
				</div>
				<div class="mipos-field">
					<label for="mipos-expense-supplier"><?php esc_html_e( 'Proveedor', 'mipos' ); ?></label>
					<?php
					// La misma lista que en Gastos: los proveedores se escriben una vez
					// y después se eligen, o el mismo termina partido en dos nombres.
					$mipos_prov_nombres = MIPOS_Expenses::supplier_names();
					?>
					<input type="text" id="mipos-expense-supplier" name="supplier" list="mipos-proveedores-lista" autocomplete="off" placeholder="<?php esc_attr_e( 'Ej: distribuidora del barrio', 'mipos' ); ?>">
					<datalist id="mipos-proveedores-lista">
						<?php foreach ( $mipos_prov_nombres as $mipos_nombre ) : ?>
							<option value="<?php echo esc_attr( $mipos_nombre ); ?>"></option>
						<?php endforeach; ?>
					</datalist>
				</div>
			</div>

			<div class="mipos-field">
				<label for="mipos-expense-desc"><?php esc_html_e( 'Descripción', 'mipos' ); ?></label>
				<input type="text" id="mipos-expense-desc" name="description" placeholder="<?php esc_attr_e( 'Ej: pedido del martes', 'mipos' ); ?>">
			</div>

			<?php
			// Mismos `id` que en Gastos a propósito: los usa el mismo
			// `expenses.js`. Acá no hay selector de categoría, así que el
			// bloque no se esconde nunca.
			?>
			<div class="mipos-field mipos-compra" id="mipos-compra">
				<span class="mipos-label"><?php esc_html_e( 'Productos comprados', 'mipos' ); ?></span>
				<p class="mipos-hint"><?php esc_html_e( 'Búscalos por nombre o código. Puedes ir agregándolos mientras desembalas: no se pierden si cierras.', 'mipos' ); ?></p>

				<div class="mipos-compra__buscar">
					<input type="text" id="mipos-compra-buscar" placeholder="<?php esc_attr_e( 'Buscar producto…', 'mipos' ); ?>" autocomplete="off">
					<button type="button" class="button" id="mipos-compra-agregar"><?php esc_html_e( 'Buscar', 'mipos' ); ?></button>
					<?php
					// `data-mipos-quick-add` es lo único que hace falta: `quick-add.js`
					// escucha ese atributo en cualquier elemento y abre su ventana, que
					// ya pide nombre, costo, precio y código. Al crearlo emite
					// `mipos:product-created` y `expenses.js` lo mete como línea.
					?>
					<button type="button" class="button" data-mipos-quick-add><?php esc_html_e( '+ Producto nuevo', 'mipos' ); ?></button>
					<?php
					// Lo enciende `expenses.js` si el navegador trae `BarcodeDetector`.
					// Donde no puede, en su lugar queda la línea de abajo diciendo dónde
					// sí — esconder las dos cosas dejaba la función invisible.
					?>
					<button type="button" class="button button-primary" id="mipos-compra-escanear" hidden><?php esc_html_e( 'Escanear con la cámara', 'mipos' ); ?></button>
				</div>
				<p class="mipos-hint"><?php esc_html_e( 'Si el proveedor te trae algo que todavía no está en el catálogo, créalo aquí mismo: entra solo como línea de esta compra.', 'mipos' ); ?></p>
				<p class="mipos-hint" id="mipos-compra-camara-no">
					<?php esc_html_e( 'Desde el teléfono sale además un botón para ir escaneando los productos con la cámara, uno tras otro. Este navegador no puede: funciona en Android con Chrome o Edge.', 'mipos' ); ?>
				</p>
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

			<div class="mipos-field-row">
				<div class="mipos-field">
					<label for="mipos-expense-amount"><?php esc_html_e( 'Monto pagado', 'mipos' ); ?></label>
					<input type="number" id="mipos-expense-amount" name="amount" min="0" step="any" required>
					<p class="mipos-hint" id="mipos-compra-aviso" hidden></p>
				</div>
				<div class="mipos-field">
					<label for="mipos-expense-method"><?php esc_html_e( 'Medio de pago', 'mipos' ); ?></label>
					<select id="mipos-expense-method" name="method">
						<?php foreach ( mipos_payment_methods() as $mipos_key => $mipos_label ) : ?>
							<?php if ( 'fiado' === $mipos_key ) { continue; } ?>
							<option value="<?php echo esc_attr( $mipos_key ); ?>"><?php echo esc_html( $mipos_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>

			<button type="submit" class="button button-primary"><?php esc_html_e( 'Guardar compra', 'mipos' ); ?></button>

			<p class="mipos-hint">
				<?php esc_html_e( 'Lo que anotas se va guardando solo en este navegador y este aparato. Si empiezas en el teléfono no aparece en el computador, y una ventana de incógnito lo pierde al cerrarse.', 'mipos' ); ?>
			</p>
		</form>
	</section>

	<section class="mipos-panel">
		<div class="mipos-panel__head">
			<h2><?php esc_html_e( 'Compras del período', 'mipos' ); ?></h2>
			<?php
			// La pantalla de precios NO depende del período de acá: mira todas
			// las compras de siempre, que es la pregunta que viene a responder.
			?>
			<a class="button" href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-compras', array( 'vista' => 'precios' ) ) ); ?>"><?php esc_html_e( 'Ver precios de compra', 'mipos' ); ?></a>
		</div>

		<?php if ( empty( $mipos_compras ) ) : ?>
			<p class="mipos-empty"><?php esc_html_e( 'No hay compras de mercadería anotadas en estas fechas.', 'mipos' ); ?></p>
		<?php else : ?>
			<p class="mipos-hint">
				<?php
				printf(
					/* translators: 1: number of purchases, 2: total spent */
					esc_html( _n( '%1$d compra por %2$s.', '%1$d compras por %2$s.', count( $mipos_compras ), 'mipos' ) ),
					count( $mipos_compras ),
					esc_html( mipos_price_text( $mipos_total ) )
				);
				?>
			</p>

			<table class="wp-list-table widefat fixed striped mipos-cards">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Fecha', 'mipos' ); ?></th>
						<th><?php esc_html_e( 'Proveedor', 'mipos' ); ?></th>
						<th><?php esc_html_e( 'Productos', 'mipos' ); ?></th>
						<th><?php esc_html_e( 'Monto', 'mipos' ); ?></th>
						<th></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $mipos_compras as $mipos_row ) : ?>
					<?php $mipos_det = isset( $mipos_items[ (int) $mipos_row->id ] ) ? $mipos_items[ (int) $mipos_row->id ] : null; ?>
					<tr>
						<td><?php echo esc_html( mysql2date( 'd/m/Y', $mipos_row->expense_date ) ); ?></td>
						<td data-colname="<?php esc_attr_e( 'Proveedor', 'mipos' ); ?>">
							<?php echo esc_html( $mipos_row->supplier ? $mipos_row->supplier : '—' ); ?>
							<?php if ( $mipos_row->description ) : ?>
								<span class="mipos-hint"><?php echo esc_html( $mipos_row->description ); ?></span>
							<?php endif; ?>
						</td>
						<td data-colname="<?php esc_attr_e( 'Productos', 'mipos' ); ?>">
							<?php if ( $mipos_det ) : ?>
								<?php
								printf(
									/* translators: 1: number of product lines, 2: total units */
									esc_html( _n( '%1$d producto · %2$s unidades', '%1$d productos · %2$s unidades', $mipos_det['lineas'], 'mipos' ) ),
									(int) $mipos_det['lineas'],
									esc_html( wc_stock_amount( $mipos_det['unidades'] ) )
								);
								?>
							<?php else : ?>
								<span class="mipos-hint"><?php esc_html_e( 'sin detalle', 'mipos' ); ?></span>
							<?php endif; ?>
						</td>
						<td data-colname="<?php esc_attr_e( 'Monto', 'mipos' ); ?>"><?php echo esc_html( mipos_price_text( $mipos_row->amount ) ); ?></td>
						<td>
							<a
								class="mipos-delete"
								href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mipos_delete_expense&origen=compras&id=' . (int) $mipos_row->id . ( MIPOS_Modal::is_modal() ? '&mipos_modal=1' : '' ) ), 'mipos_delete_expense_' . (int) $mipos_row->id ) ); ?>"
								onclick="return confirm('<?php echo esc_js( __( '¿Eliminar esta compra? El stock que entró se devuelve.', 'mipos' ) ); ?>');"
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
							<td colspan="5">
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
