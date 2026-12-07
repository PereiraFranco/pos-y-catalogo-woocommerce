<?php
/**
 * Ficha del cliente: saldo, abonos y movimientos.
 *
 * @package MiPOS
 *
 * @var object $customer Cliente.
 */

defined( 'ABSPATH' ) || exit;

// Se llega con ?abonar=1 desde el botón "Abonar" del listado: en ese caso el
// cursor cae solo en el monto, para no tener que buscar el campo.
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$mipos_ir_abono  = ! empty( $_GET['abonar'] );

$mipos_balance   = MIPOS_Customers::balance( $customer->id );
$mipos_available = MIPOS_Customers::credit_available( $customer );
$mipos_open      = MIPOS_Ledger::open_credit_orders( $customer->id );
$mipos_entries   = MIPOS_Ledger::entries( $customer->id, 100 );

// Qué se llevó en cada venta fiada, para toda la tabla **de una vez**. Resolver
// esto movimiento por movimiento sería una consulta por fila y esta tabla llega
// a 100: es el patrón que hizo estallar el informe de inventario.
$mipos_productos = MIPOS_Ledger::products_by_order(
	wp_list_pluck(
		array_filter(
			$mipos_entries,
			static function ( $mipos_e ) {
				return 'charge' === $mipos_e->type && $mipos_e->order_id;
			}
		),
		'order_id'
	)
);
?>
<div class="wrap mipos-wrap">
	<h1 class="wp-heading-inline"><?php echo esc_html( $customer->name ); ?></h1>
	<a href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-clientes', array( 'action' => 'edit', 'id' => (int) $customer->id ) ) ); ?>" class="page-title-action"><?php esc_html_e( 'Editar', 'mipos' ); ?></a>
	<a href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-clientes' ) ); ?>" class="page-title-action"><?php esc_html_e( 'Volver al listado', 'mipos' ); ?></a>
	<?php if ( $mipos_balance > 0 ) : ?>
		<a
			href="<?php echo esc_url( MIPOS_Debt_Doc::url( (int) $customer->id ) ); ?>"
			class="page-title-action"
			target="_blank"
			rel="noopener"
		><?php esc_html_e( 'Estado de cuenta', 'mipos' ); ?></a>
	<?php endif; ?>
	<?php
	// Sin argumentos sale la hoja completa y con todo el historial, que es lo
	// que se quiere el 90% de las veces. Elegir qué sale es el panel de abajo.
	?>
	<a
		href="<?php echo esc_url( MIPOS_Customer_Doc::url( (int) $customer->id ) ); ?>"
		class="page-title-action"
		target="_blank"
		rel="noopener"
	><?php esc_html_e( 'Resumen del cliente', 'mipos' ); ?></a>
	<hr class="wp-header-end">

	<?php MIPOS_Admin::notices(); ?>

	<div class="mipos-summary">
		<div class="mipos-summary__item">
			<span class="mipos-summary__label"><?php esc_html_e( 'Debe', 'mipos' ); ?></span>
			<strong class="<?php echo $mipos_balance > 0 ? 'mipos-debt' : ''; ?>"><?php echo wp_kses_post( wc_price( $mipos_balance ) ); ?></strong>
		</div>
		<div class="mipos-summary__item">
			<span class="mipos-summary__label"><?php esc_html_e( 'Cupo disponible', 'mipos' ); ?></span>
			<strong>
				<?php
				if ( ! $customer->credit_enabled ) {
					esc_html_e( 'Fiado no habilitado', 'mipos' );
				} elseif ( null === $mipos_available ) {
					esc_html_e( 'Sin tope', 'mipos' );
				} else {
					echo wp_kses_post( wc_price( max( 0, $mipos_available ) ) );
				}
				?>
			</strong>
		</div>
		<div class="mipos-summary__item">
			<span class="mipos-summary__label"><?php esc_html_e( 'Contacto', 'mipos' ); ?></span>
			<strong><?php echo esc_html( $customer->phone ? $customer->phone : '—' ); ?></strong>
		</div>
	</div>

	<div class="mipos-two-col">

		<section class="mipos-panel">
			<h2><?php esc_html_e( 'Registrar abono', 'mipos' ); ?></h2>

			<?php if ( $mipos_balance <= 0 ) : ?>
				<p class="mipos-empty"><?php esc_html_e( 'Este cliente está al día. No hay nada que abonar.', 'mipos' ); ?></p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="mipos_add_payment">
					<input type="hidden" name="customer_id" value="<?php echo esc_attr( $customer->id ); ?>">
					<?php wp_nonce_field( 'mipos_add_payment' ); ?>
					<?php MIPOS_Modal::form_field(); ?>

					<div class="mipos-field">
						<label for="mipos-amount"><?php esc_html_e( 'Monto', 'mipos' ); ?></label>
						<input type="number" id="mipos-amount" name="amount" min="0" step="any" inputmode="decimal" data-deuda="<?php echo esc_attr( $mipos_balance ); ?>" required <?php echo $mipos_ir_abono ? 'autofocus' : ''; ?>>
						<p class="mipos-hint" id="mipos-amount-change"></p>
					</div>
					<div class="mipos-field">
						<label for="mipos-method"><?php esc_html_e( 'Medio de pago', 'mipos' ); ?></label>
						<select id="mipos-method" name="method">
							<?php
							foreach ( mipos_payment_methods() as $mipos_key => $mipos_label ) :
								if ( 'fiado' === $mipos_key ) {
									continue;
								}
								?>
								<option value="<?php echo esc_attr( $mipos_key ); ?>"><?php echo esc_html( $mipos_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="mipos-field">
						<label for="mipos-fecha-abono"><?php esc_html_e( 'Día del abono', 'mipos' ); ?></label>
						<input type="date" id="mipos-fecha-abono" name="date" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" value="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
						<p class="description"><?php esc_html_e( 'Si lo anotas al día siguiente, pon el día en que te pagó: ese es el corte de caja que tiene que cuadrar.', 'mipos' ); ?></p>
					</div>
					<div class="mipos-field">
						<label for="mipos-note"><?php esc_html_e( 'Nota', 'mipos' ); ?></label>
						<input type="text" id="mipos-note" name="note">
					</div>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Registrar abono', 'mipos' ); ?></button>
					<p class="description"><?php esc_html_e( 'El abono se aplica primero a las ventas fiadas más antiguas. Si paga en efectivo con más de lo que debe, aquí abajo sale el vuelto que hay que darle.', 'mipos' ); ?></p>
				</form>
			<?php endif; ?>
		</section>

		<section class="mipos-panel">
			<h2><?php esc_html_e( 'Ventas fiadas pendientes', 'mipos' ); ?></h2>

			<?php if ( empty( $mipos_open ) ) : ?>
				<p class="mipos-empty"><?php esc_html_e( 'No hay ventas fiadas pendientes.', 'mipos' ); ?></p>
			<?php else : ?>
				<table class="widefat striped mipos-cards">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Pedido', 'mipos' ); ?></th>
							<th><?php esc_html_e( 'Fecha', 'mipos' ); ?></th>
							<th><?php esc_html_e( 'Total', 'mipos' ); ?></th>
							<th><?php esc_html_e( 'Pendiente', 'mipos' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $mipos_open as $mipos_item ) : ?>
						<tr>
							<td><a href="<?php echo esc_url( $mipos_item['order']->get_edit_order_url() ); ?>">#<?php echo esc_html( $mipos_item['order']->get_order_number() ); ?></a></td>
							<td data-colname="<?php esc_attr_e( 'Fecha', 'mipos' ); ?>"><?php echo esc_html( $mipos_item['order']->get_date_created() ? $mipos_item['order']->get_date_created()->date_i18n( 'd/m/Y' ) : '' ); ?></td>
							<td data-colname="<?php esc_attr_e( 'Total', 'mipos' ); ?>"><?php echo wp_kses_post( wc_price( $mipos_item['order']->get_total() ) ); ?></td>
							<td data-colname="<?php esc_attr_e( 'Pendiente', 'mipos' ); ?>"><strong><?php echo wp_kses_post( wc_price( $mipos_item['due'] ) ); ?></strong></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</section>
	</div>

	<section class="mipos-panel">
		<h2><?php esc_html_e( 'Resumen para el cliente', 'mipos' ); ?></h2>
		<p class="mipos-hint"><?php esc_html_e( 'Una hoja con lo que ha comprado, lo que más se lleva, cómo paga y lo que ha ido abonando. Para entregársela o mandársela por WhatsApp. Es aparte del estado de cuenta, que solo habla de la deuda.', 'mipos' ); ?></p>

		<?php
		// Va por GET y no por POST porque no guarda nada: lo que se elige aquí
		// viaja en la URL de la hoja, así que el documento se puede volver a
		// abrir, guardar como marcador o mandar tal cual. El nonce va de la mano,
		// atado a este cliente.
		?>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" target="_blank" rel="noopener" class="mipos-resumen">
			<input type="hidden" name="action" value="mipos_customer_report">
			<input type="hidden" name="customer_id" value="<?php echo esc_attr( $customer->id ); ?>">
			<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'mipos_customer_report_' . (int) $customer->id ) ); ?>">

			<div class="mipos-resumen__opciones">
				<div class="mipos-field">
					<label for="mipos-resumen-rango"><?php esc_html_e( 'De qué fechas', 'mipos' ); ?></label>
					<select id="mipos-resumen-rango" name="range">
						<?php foreach ( MIPOS_Customer_Doc::ranges() as $mipos_key => $mipos_label ) : ?>
							<option value="<?php echo esc_attr( $mipos_key ); ?>"><?php echo esc_html( $mipos_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>

				<?php
				// Sin JavaScript se ven siempre y funcionan igual: solo las mira el
				// servidor cuando el rango es "entre dos fechas".
				?>
				<div class="mipos-field" data-mipos-fechas>
					<label for="mipos-resumen-desde"><?php esc_html_e( 'Desde', 'mipos' ); ?></label>
					<input type="date" id="mipos-resumen-desde" name="from" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
				</div>

				<div class="mipos-field" data-mipos-fechas>
					<label for="mipos-resumen-hasta"><?php esc_html_e( 'Hasta', 'mipos' ); ?></label>
					<input type="date" id="mipos-resumen-hasta" name="to" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
				</div>

				<div class="mipos-field">
					<label for="mipos-resumen-filas"><?php esc_html_e( 'Cuántas filas por lista', 'mipos' ); ?></label>
					<select id="mipos-resumen-filas" name="filas">
						<?php
						foreach ( array( 10, 25, 50, 100, 300 ) as $mipos_cuantas ) :
							?>
							<option value="<?php echo esc_attr( $mipos_cuantas ); ?>" <?php selected( 25, $mipos_cuantas ); ?>><?php echo esc_html( number_format_i18n( $mipos_cuantas ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>

			<fieldset class="mipos-resumen__secciones">
				<legend><?php esc_html_e( 'Qué quieres que salga', 'mipos' ); ?></legend>
				<?php foreach ( MIPOS_Customer_Doc::sections() as $mipos_key => $mipos_label ) : ?>
					<label class="mipos-check">
						<input type="checkbox" name="sec[]" value="<?php echo esc_attr( $mipos_key ); ?>" checked>
						<span><?php echo esc_html( $mipos_label ); ?></span>
					</label>
				<?php endforeach; ?>
			</fieldset>

			<button type="submit" class="button button-primary"><?php esc_html_e( 'Ver resumen', 'mipos' ); ?></button>
			<p class="description"><?php esc_html_e( 'Las notas del cliente no salen nunca: son apuntes tuyos y esta hoja se le entrega a él.', 'mipos' ); ?></p>
		</form>
	</section>

	<section class="mipos-panel">
		<h2><?php esc_html_e( 'Corregir la deuda a mano', 'mipos' ); ?></h2>
		<p class="mipos-hint"><?php esc_html_e( 'Para cuadrar la cuenta sin que haya una venta ni un pago: un cobro equivocado, una deuda vieja que no estaba anotada, o una parte que le perdonaste.', 'mipos' ); ?></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mipos-ajuste">
			<input type="hidden" name="action" value="mipos_adjust_debt">
			<input type="hidden" name="customer_id" value="<?php echo esc_attr( $customer->id ); ?>">
			<?php wp_nonce_field( 'mipos_adjust_debt' ); ?>
			<?php MIPOS_Modal::form_field(); ?>

			<div class="mipos-field">
				<span class="mipos-label"><?php esc_html_e( 'Qué hacer', 'mipos' ); ?></span>
				<div class="mipos-methods">
					<label class="mipos-method">
						<input type="radio" name="direction" value="add" checked>
						<span><?php esc_html_e( 'Aumentar la deuda', 'mipos' ); ?></span>
					</label>
					<label class="mipos-method">
						<input type="radio" name="direction" value="subtract" <?php disabled( $mipos_balance <= 0 ); ?>>
						<span><?php esc_html_e( 'Rebajar la deuda', 'mipos' ); ?></span>
					</label>
				</div>
			</div>

			<div class="mipos-field">
				<label for="mipos-adjust-amount"><?php esc_html_e( 'Monto', 'mipos' ); ?></label>
				<input type="number" id="mipos-adjust-amount" name="amount" min="0" step="any" inputmode="decimal" required>
			</div>

			<div class="mipos-field">
				<label for="mipos-adjust-note"><?php esc_html_e( 'Motivo', 'mipos' ); ?></label>
				<input type="text" id="mipos-adjust-note" name="note" placeholder="<?php esc_attr_e( 'Ej: le cobré de más el martes', 'mipos' ); ?>" required>
			</div>

			<div class="mipos-field">
				<label for="mipos-fecha-ajuste"><?php esc_html_e( 'Día del ajuste', 'mipos' ); ?></label>
				<input type="date" id="mipos-fecha-ajuste" name="date" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" value="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
				<p class="description"><?php esc_html_e( 'Si la corrección es de un día anterior, ponlo aquí: el movimiento queda con esa fecha en los reportes.', 'mipos' ); ?></p>
			</div>

			<button type="submit" class="button button-primary"><?php esc_html_e( 'Guardar ajuste', 'mipos' ); ?></button>
			<p class="description"><?php esc_html_e( 'Queda anotado como "Ajuste" en los movimientos, con el motivo. Al rebajar, se van saldando las ventas fiadas más antiguas.', 'mipos' ); ?></p>
		</form>
	</section>

	<section class="mipos-panel">
		<h2><?php esc_html_e( 'Movimientos', 'mipos' ); ?></h2>

		<?php if ( empty( $mipos_entries ) ) : ?>
			<p class="mipos-empty"><?php esc_html_e( 'Sin movimientos todavía.', 'mipos' ); ?></p>
		<?php else : ?>
			<table class="wp-list-table widefat fixed striped mipos-cards">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Fecha', 'mipos' ); ?></th>
						<th><?php esc_html_e( 'Tipo', 'mipos' ); ?></th>
						<th><?php esc_html_e( 'Detalle', 'mipos' ); ?></th>
						<th><?php esc_html_e( 'Monto', 'mipos' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $mipos_entries as $mipos_entry ) :
					$mipos_amount = (float) $mipos_entry->amount;
					?>
					<tr>
						<td><?php echo esc_html( mysql2date( 'd/m/Y H:i', $mipos_entry->created_at ) ); ?></td>
						<td data-colname="<?php esc_attr_e( 'Tipo', 'mipos' ); ?>"><?php echo esc_html( MIPOS_Ledger::type_label( $mipos_entry->type ) ); ?></td>
						<td data-colname="<?php esc_attr_e( 'Detalle', 'mipos' ); ?>">
							<?php
							// El tipo también, no solo el pedido: una DEVOLUCIÓN trae el
							// `order_id` de la venta que se devolvió, y con solo el
							// `isset()` se quedaba con los productos de la venta entera
							// —los tres— al lado del monto de la unidad que volvió.
							?>
							<?php if ( 'charge' === $mipos_entry->type && isset( $mipos_productos[ (int) $mipos_entry->order_id ] ) ) : ?>
								<?php echo esc_html( $mipos_productos[ (int) $mipos_entry->order_id ] ); ?>
								<span class="mipos-hint">
									<?php
									printf(
										/* translators: número de la boleta */
										esc_html__( '(boleta #%s)', 'mipos' ),
										esc_html( $mipos_entry->order_id )
									);
									?>
								</span>
							<?php else : ?>
								<?php echo esc_html( $mipos_entry->note ); ?>
							<?php endif; ?>
							<?php if ( $mipos_entry->method ) : ?>
								<span class="mipos-hint">(<?php echo esc_html( mipos_payment_method_label( $mipos_entry->method ) ); ?>)</span>
							<?php endif; ?>
							<?php if ( 'payment' === $mipos_entry->type ) : ?>
								<?php
								// Se abre sin mandar a imprimir: reimprimir un abono de hace un
								// mes casi siempre es para mandarlo, no para gastar papel. El
								// propio comprobante trae Imprimir, Descargar imagen y Compartir.
								?>
								<a
									class="button button-small"
									target="_blank"
									rel="noopener"
									href="<?php echo esc_url( MIPOS_Payment_Doc::url( (int) $mipos_entry->id, array( 'auto' => 0 ) ) ); ?>"
								><?php esc_html_e( 'Comprobante', 'mipos' ); ?></a>
							<?php endif; ?>
						</td>
						<td class="<?php echo $mipos_amount > 0 ? 'mipos-debt' : 'mipos-credit'; ?>" data-colname="<?php esc_attr_e( 'Monto', 'mipos' ); ?>">
							<?php echo wp_kses_post( wc_price( abs( $mipos_amount ) ) ); ?>
							<?php echo $mipos_amount > 0 ? '' : '<span class="mipos-hint"> ↓</span>'; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</section>

	<?php if ( $customer->notes ) : ?>
		<section class="mipos-panel">
			<h2><?php esc_html_e( 'Notas', 'mipos' ); ?></h2>
			<?php // El campo es un textarea: si se escribió en varias líneas, se lee en varias líneas. ?>
			<p><?php echo nl2br( esc_html( $customer->notes ) ); ?></p>
		</section>
	<?php endif; ?>

	<p>
		<a class="mipos-delete" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mipos_delete_customer&id=' . (int) $customer->id . ( MIPOS_Modal::is_modal() ? '&mipos_modal=1' : '' ) ), 'mipos_delete_customer_' . (int) $customer->id ) ); ?>" onclick="return confirm('<?php echo esc_js( __( '¿Eliminar este cliente y su historial?', 'mipos' ) ); ?>');">
			<?php esc_html_e( 'Eliminar cliente', 'mipos' ); ?>
		</a>
	</p>
</div>
