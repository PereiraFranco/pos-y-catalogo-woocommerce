<?php
/**
 * Pantalla de abonos: toda la plata que entró a pagar fiados.
 *
 * Los números de arriba y los de Reportes salen de la misma definición
 * (`MIPOS_Payments`), así que con el mismo período dan lo mismo al peso.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

$mipos_f = MIPOS_Payments::filters();

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$mipos_page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
$mipos_per    = MIPOS_Payments::POR_PAGINA;
$mipos_res    = MIPOS_Payments::summary( $mipos_f );
$mipos_list   = MIPOS_Payments::search( $mipos_f, $mipos_per, ( $mipos_page - 1 ) * $mipos_per );
$mipos_saldo  = MIPOS_Payments::balances_after( $mipos_list );
$mipos_medios = MIPOS_Payments::methods();
$mipos_users  = MIPOS_Payments::users();
$mipos_filtro = MIPOS_Payments::filtered( $mipos_f );

// "Registró" —el filtro y la columna— solo cuando anotan dos o más personas:
// con una sola sería la misma palabra en todas las filas.
$mipos_varios = count( $mipos_users ) > 1;

$mipos_cols  = MIPOS_Payments::sort_columns();
$mipos_por_p = mipos_parse_sort( $mipos_f['por'], $mipos_cols, 'fecha' );
$mipos_orden = array(
	'orden'    => $mipos_por_p['columna'],
	'dir'      => $mipos_por_p['dir'],
	'columnas' => $mipos_cols,
	'arg'      => 'por',
	'arg_pag'  => 'paged',
);
$mipos_th    = array(
	'fecha'   => __( 'Fecha', 'mipos' ),
	'cliente' => __( 'Cliente', 'mipos' ),
	'monto'   => __( 'Monto', 'mipos' ),
);

// El cliente elegido: se llega así desde el ranking de Reportes.
$mipos_cli = $mipos_f['cliente'] ? MIPOS_Customers::get( $mipos_f['cliente'] ) : null;

// Todo lo que no es el período. Viaja en los botones de fechas y en el
// formulario de fechas, para que cambiar de mes no borre el filtro que se puso;
// y al revés, el período viaja en el formulario de filtros.
$mipos_keep = array_filter(
	array(
		'cliente' => $mipos_f['cliente'] ? $mipos_f['cliente'] : '',
		's'       => $mipos_f['s'],
		'medio'   => $mipos_f['medio'],
		'min'     => $mipos_f['min'],
		'max'     => $mipos_f['max'],
		'quien'   => $mipos_f['quien'] ? $mipos_f['quien'] : '',
		'por'     => $mipos_f['por'],
	),
	static function ( $v ) {
		return '' !== (string) $v;
	}
);

$mipos_periodo = MIPOS_Payments::period_args( $mipos_f );

/**
 * Campos ocultos con esos valores.
 *
 * @param array $args nombre => valor.
 */
$mipos_ocultos = static function ( $args ) {
	foreach ( $args as $mipos_k => $mipos_v ) {
		printf( '<input type="hidden" name="%1$s" value="%2$s">', esc_attr( $mipos_k ), esc_attr( $mipos_v ) );
	}
};
?>
<div class="wrap mipos-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Abonos', 'mipos' ); ?></h1>
	<?php if ( ! MIPOS_Modal::is_modal() ) : ?>
		<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=mipos' ) ); ?>"><?php esc_html_e( 'Ir a vender', 'mipos' ); ?></a>
	<?php endif; ?>
	<hr class="wp-header-end">

	<?php MIPOS_Admin::notices(); ?>

	<p class="mipos-hint">
		<?php esc_html_e( 'Toda la plata que entró a pagar fiados. Los abonos se registran en Vender (Abonar) o en la ficha del cliente; acá se miran.', 'mipos' ); ?>
	</p>

	<div class="mipos-range">
		<?php foreach ( MIPOS_Reports::presets() as $mipos_key => $mipos_label ) : ?>
			<a
				class="mipos-range__item <?php echo $mipos_f['key'] === $mipos_key ? 'is-active' : ''; ?>"
				href="<?php echo esc_url( MIPOS_Payments::url( array_merge( $mipos_keep, array( 'range' => $mipos_key ) ) ) ); ?>"
			><?php echo esc_html( $mipos_label ); ?></a>
		<?php endforeach; ?>

		<form method="get" class="mipos-range__custom">
			<input type="hidden" name="page" value="<?php echo esc_attr( MIPOS_Payments::PAGINA ); ?>">
			<input type="hidden" name="range" value="custom">
			<?php MIPOS_Modal::form_field(); ?>
			<?php $mipos_ocultos( $mipos_keep ); ?>
			<label for="mipos-abonos-from"><?php esc_html_e( 'Desde', 'mipos' ); ?></label>
			<input type="date" id="mipos-abonos-from" name="from" value="<?php echo esc_attr( $mipos_f['from'] ); ?>">
			<label for="mipos-abonos-to"><?php esc_html_e( 'Hasta', 'mipos' ); ?></label>
			<input type="date" id="mipos-abonos-to" name="to" value="<?php echo esc_attr( $mipos_f['to'] ); ?>">
			<button type="submit" class="button"><?php esc_html_e( 'Ver', 'mipos' ); ?></button>
		</form>
	</div>

	<div class="mipos-docs">
		<a class="button" href="<?php echo esc_url( MIPOS_Payments::csv_url( $mipos_f ) ); ?>"><?php esc_html_e( 'Bajar en CSV', 'mipos' ); ?></a>
		<a class="button" href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-reportes', $mipos_periodo ) ); ?>"><?php esc_html_e( 'Reportes de estas fechas', 'mipos' ); ?></a>
	</div>

	<p class="mipos-hint">
		<?php
		printf(
			/* translators: 1: desde, 2: hasta */
			esc_html__( 'Período: %1$s a %2$s.', 'mipos' ),
			esc_html( mysql2date( 'd/m/Y', $mipos_f['from'] ) ),
			esc_html( mysql2date( 'd/m/Y', $mipos_f['to'] ) )
		);
		?>
	</p>

	<?php if ( $mipos_f['cliente'] ) : ?>
		<?php
		// Se llega así desde el ranking de Reportes. Se dice con el nombre y con
		// las salidas a mano: a su ficha, a todos sus abonos de siempre y a la
		// lista sin él.
		$mipos_primero = MIPOS_Payments::first_date( $mipos_f['cliente'] );
		$mipos_sin_cli = $mipos_keep;
		unset( $mipos_sin_cli['cliente'] );
		?>
		<p class="mipos-abonos-cliente">
			<?php
			// En un `<span>`: la fila es un flex, y suelta la frase eran tres
			// piezas con el hueco del `gap` entre el nombre y el punto.
			?>
			<span>
				<?php
				printf(
					/* translators: nombre del cliente */
					esc_html__( 'Solo los abonos de %s.', 'mipos' ),
					'<strong>' . esc_html( $mipos_cli ? $mipos_cli->name : __( 'un cliente que ya no existe', 'mipos' ) ) . '</strong>'
				);
				?>
			</span>
			<?php if ( $mipos_cli ) : ?>
				<a href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-clientes', array( 'action' => 'view', 'id' => (int) $mipos_cli->id ) ) ); ?>"><?php esc_html_e( 'Ver su ficha', 'mipos' ); ?></a>
			<?php endif; ?>
			<?php if ( $mipos_primero && ( $mipos_primero < $mipos_f['from'] || wp_date( 'Y-m-d' ) > $mipos_f['to'] ) ) : ?>
				<a href="<?php echo esc_url( MIPOS_Payments::url( array_merge( $mipos_keep, array( 'range' => 'custom', 'from' => $mipos_primero, 'to' => wp_date( 'Y-m-d' ) ) ) ) ); ?>"><?php esc_html_e( 'Todos sus abonos, desde el primero', 'mipos' ); ?></a>
			<?php endif; ?>
			<a href="<?php echo esc_url( MIPOS_Payments::url( array_merge( $mipos_sin_cli, $mipos_periodo ) ) ); ?>"><?php esc_html_e( 'Ver los de todos', 'mipos' ); ?></a>
		</p>
	<?php endif; ?>

	<div class="mipos-summary mipos-summary--abonos">
		<div class="mipos-summary__item">
			<span class="mipos-summary__label">
				<?php echo $mipos_filtro ? esc_html__( 'Abonado, con el filtro', 'mipos' ) : esc_html__( 'Abonado', 'mipos' ); ?>
			</span>
			<strong><?php echo esc_html( mipos_price_text( $mipos_res['total'] ) ); ?></strong>
			<span class="mipos-summary__foot">
				<?php
				printf(
					/* translators: 1: cuántos abonos, 2: de cuántos clientes */
					esc_html( _n( '%1$s abono', '%1$s abonos', $mipos_res['abonos'], 'mipos' ) ) . ' · ' . esc_html( _n( 'de %2$s cliente', 'de %2$s clientes', $mipos_res['clientes'], 'mipos' ) ),
					esc_html( number_format_i18n( $mipos_res['abonos'] ) ),
					esc_html( number_format_i18n( $mipos_res['clientes'] ) )
				);
				?>
			</span>
		</div>

		<?php if ( $mipos_res['medios'] ) : ?>
			<div class="mipos-summary__item mipos-summary__item--medios">
				<span class="mipos-summary__label"><?php esc_html_e( 'Cómo pagaron', 'mipos' ); ?></span>
				<?php foreach ( $mipos_res['medios'] as $mipos_medio => $mipos_m ) : ?>
					<span class="mipos-summary__foot mipos-abonos-medio">
						<span><?php echo esc_html( mipos_payment_method_label( $mipos_medio ) ); ?></span>
						<span>
							<?php
							printf(
								/* translators: 1: monto, 2: cuántos abonos */
								esc_html( _n( '%1$s · %2$s abono', '%1$s · %2$s abonos', $mipos_m['abonos'], 'mipos' ) ),
								esc_html( mipos_price_text( $mipos_m['total'] ) ),
								esc_html( number_format_i18n( $mipos_m['abonos'] ) )
							);
							?>
						</span>
					</span>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>

	<form method="get" class="mipos-filters">
		<input type="hidden" name="page" value="<?php echo esc_attr( MIPOS_Payments::PAGINA ); ?>">
		<?php MIPOS_Modal::form_field(); ?>
		<?php
		// El período y el cliente viajan escondidos: el cliente se elige desde
		// Reportes o se quita con su enlace, y el período tiene sus botones.
		$mipos_ocultos( $mipos_periodo );
		$mipos_ocultos( array_intersect_key( $mipos_keep, array( 'cliente' => 1, 'por' => 1 ) ) );
		?>

		<p class="mipos-filters__row">
			<label class="mipos-filters__field mipos-filters__field--wide">
				<span><?php esc_html_e( 'Buscar', 'mipos' ); ?></span>
				<input type="search" name="s" value="<?php echo esc_attr( $mipos_f['s'] ); ?>" placeholder="<?php esc_attr_e( 'Cliente, teléfono, RUT o nota…', 'mipos' ); ?>">
			</label>

			<label class="mipos-filters__field">
				<span><?php esc_html_e( 'Medio de pago', 'mipos' ); ?></span>
				<select name="medio">
					<option value=""><?php esc_html_e( 'Todos', 'mipos' ); ?></option>
					<?php foreach ( $mipos_medios as $mipos_k => $mipos_et ) : ?>
						<option value="<?php echo esc_attr( $mipos_k ); ?>" <?php selected( $mipos_f['medio'], $mipos_k ); ?>><?php echo esc_html( $mipos_et ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>

			<label class="mipos-filters__field mipos-filters__field--small">
				<span><?php esc_html_e( 'Monto desde', 'mipos' ); ?></span>
				<input type="number" name="min" min="0" step="any" value="<?php echo esc_attr( $mipos_f['min'] ); ?>" placeholder="0">
			</label>

			<label class="mipos-filters__field mipos-filters__field--small">
				<span><?php esc_html_e( 'Monto hasta', 'mipos' ); ?></span>
				<input type="number" name="max" min="0" step="any" value="<?php echo esc_attr( $mipos_f['max'] ); ?>" placeholder="<?php esc_attr_e( 'sin tope', 'mipos' ); ?>">
			</label>

			<?php if ( $mipos_varios ) : ?>
				<label class="mipos-filters__field">
					<span><?php esc_html_e( 'Registró', 'mipos' ); ?></span>
					<select name="quien">
						<option value=""><?php esc_html_e( 'Cualquiera', 'mipos' ); ?></option>
						<?php foreach ( $mipos_users as $mipos_uid => $mipos_nombre ) : ?>
							<option value="<?php echo esc_attr( $mipos_uid ); ?>" <?php selected( $mipos_f['quien'], $mipos_uid ); ?>><?php echo esc_html( $mipos_nombre ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			<?php endif; ?>
		</p>

		<p class="mipos-filters__actions">
			<button type="submit" class="button"><?php esc_html_e( 'Filtrar', 'mipos' ); ?></button>
			<?php if ( $mipos_filtro ) : ?>
				<a class="button-link" href="<?php echo esc_url( MIPOS_Payments::url( $mipos_periodo ) ); ?>"><?php esc_html_e( 'Limpiar', 'mipos' ); ?></a>
			<?php endif; ?>
		</p>
	</form>

	<?php
	// En el teléfono la tabla son tarjetas y el `<thead>` no se dibuja.
	// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
	echo MIPOS_Admin::sort_chips( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		array_merge( $mipos_orden, array( 'etiquetas' => $mipos_th ) )
	);
	?>

	<?php
	// Sin `fixed`, como Precios de compra: con columnas de anchos tan distintos
	// el reparto parejo dejaba el cliente y la nota en 116 px a 1280 de ancho.
	?>
	<table class="wp-list-table widefat striped mipos-cards mipos-abonos-table">
		<thead>
			<tr>
				<?php
				foreach ( $mipos_th as $mipos_clave => $mipos_et ) {
					// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
					echo MIPOS_Admin::sort_th( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						array_merge(
							$mipos_orden,
							array(
								'etiqueta' => $mipos_et,
								'clave'    => $mipos_clave,
								'clase'    => 'mipos-abonos-col--' . $mipos_clave . ( 'monto' === $mipos_clave ? ' mipos-num' : '' ),
							)
						)
					);
				}
				?>
				<th class="mipos-abonos-col--medio"><?php esc_html_e( 'Medio', 'mipos' ); ?></th>
				<th><?php esc_html_e( 'Nota', 'mipos' ); ?></th>
				<th class="mipos-num mipos-abonos-col--saldo"><?php esc_html_e( 'Quedó debiendo', 'mipos' ); ?></th>
				<?php if ( $mipos_varios ) : ?>
					<th class="mipos-abonos-col--quien"><?php esc_html_e( 'Registró', 'mipos' ); ?></th>
				<?php endif; ?>
				<th class="mipos-abonos-col--acciones"><span class="screen-reader-text"><?php esc_html_e( 'Comprobante', 'mipos' ); ?></span></th>
			</tr>
		</thead>
		<tbody>
		<?php if ( ! $mipos_list ) : ?>
			<tr>
				<td colspan="<?php echo $mipos_varios ? 8 : 7; ?>" class="mipos-empty">
					<?php
					echo $mipos_filtro
						? esc_html__( 'Ningún abono de estas fechas calza con el filtro.', 'mipos' )
						: esc_html__( 'Nadie abonó en estas fechas.', 'mipos' );
					?>
				</td>
			</tr>
		<?php else : ?>
			<?php foreach ( $mipos_list as $mipos_row ) : ?>
				<?php
				$mipos_monto = -(float) $mipos_row->amount;
				$mipos_queda = isset( $mipos_saldo[ (int) $mipos_row->id ] ) ? $mipos_saldo[ (int) $mipos_row->id ] : null;
				?>
				<tr>
					<td class="mipos-abonos-col--fecha">
						<?php echo esc_html( mysql2date( 'd/m/Y', $mipos_row->created_at ) ); ?>
						<span class="mipos-hint"><?php echo esc_html( mysql2date( 'H:i', $mipos_row->created_at ) ); ?></span>
					</td>
					<td data-colname="<?php esc_attr_e( 'Cliente', 'mipos' ); ?>">
						<?php if ( $mipos_row->cliente ) : ?>
							<span class="mipos-abonos-quien">
								<a href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-clientes', array( 'action' => 'view', 'id' => (int) $mipos_row->customer_id ) ) ); ?>"><?php echo esc_html( $mipos_row->cliente ); ?></a>
								<?php if ( $mipos_row->telefono ) : ?>
									<span class="mipos-hint"><?php echo esc_html( $mipos_row->telefono ); ?></span>
								<?php endif; ?>
							</span>
						<?php else : ?>
							—
						<?php endif; ?>
					</td>
					<td class="mipos-num mipos-credit mipos-abonos-col--monto" data-colname="<?php esc_attr_e( 'Monto', 'mipos' ); ?>"><strong><?php echo esc_html( mipos_price_text( $mipos_monto ) ); ?></strong></td>
					<td class="mipos-abonos-col--medio" data-colname="<?php esc_attr_e( 'Medio', 'mipos' ); ?>"><?php echo esc_html( mipos_payment_method_label( $mipos_row->method ) ); ?></td>
					<?php
					// Sin espacios dentro cuando no hay nota: en el teléfono la celda
					// vacía se esconde con `:empty`, y un salto de línea ya no es vacío.
					?>
					<td data-colname="<?php esc_attr_e( 'Nota', 'mipos' ); ?>"><?php echo esc_html( $mipos_row->note ); ?></td>
					<td class="mipos-num mipos-abonos-col--saldo" data-colname="<?php esc_attr_e( 'Quedó debiendo', 'mipos' ); ?>"><?php
					if ( null === $mipos_queda ) {
						echo '—';
					} elseif ( $mipos_queda <= 0 ) {
						esc_html_e( 'al día', 'mipos' );
					} else {
						echo esc_html( mipos_price_text( $mipos_queda ) );
					}
					?></td>
					<?php if ( $mipos_varios ) : ?>
						<td data-colname="<?php esc_attr_e( 'Registró', 'mipos' ); ?>"><?php echo esc_html( $mipos_row->quien ? $mipos_row->quien : '—' ); ?></td>
					<?php endif; ?>
					<td class="mipos-abonos-col--acciones">
						<?php
						// Se abre sin mandar a imprimir, igual que desde la ficha:
						// reimprimir un abono viejo casi siempre es para mandarlo. El
						// comprobante trae Imprimir, Descargar imagen y Compartir.
						?>
						<a
							class="button button-small"
							target="_blank"
							rel="noopener"
							href="<?php echo esc_url( MIPOS_Payment_Doc::url( (int) $mipos_row->id, array( 'auto' => 0 ) ) ); ?>"
						><?php esc_html_e( 'Comprobante', 'mipos' ); ?></a>
					</td>
				</tr>
			<?php endforeach; ?>
		<?php endif; ?>
		</tbody>
	</table>

	<?php MIPOS_Admin::pager( $mipos_res['abonos'], $mipos_per, $mipos_page ); ?>

	<?php if ( $mipos_list ) : ?>
		<p class="mipos-hint">
			<?php esc_html_e( 'El monto es lo que bajó la deuda: si pagó de más en efectivo, la nota dice cuánto pasó y cuánto vuelto se le dio. "Quedó debiendo" es cómo quedó su cuenta al anotar ese abono, lo mismo que dice su comprobante.', 'mipos' ); ?>
		</p>
	<?php endif; ?>
</div>
