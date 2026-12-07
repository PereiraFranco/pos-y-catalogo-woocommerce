<?php
/**
 * Pantalla de cotizaciones.
 *
 * El detalle de cada una es su propio documento: abrirlo muestra todo lo que
 * hay que ver, así que no hay una ficha aparte que mantenga los mismos datos
 * dos veces.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended
$mipos_term   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$mipos_estado = isset( $_GET['estado'] ) ? sanitize_key( wp_unslash( $_GET['estado'] ) ) : '';
$mipos_page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
// La columna y la dirección, juntas. `search()` valida cuál existe.
$mipos_por    = isset( $_GET['por'] ) ? sanitize_key( wp_unslash( $_GET['por'] ) ) : 'numero_desc';
$mipos_cols   = MIPOS_Quotes::sort_columns();
$mipos_por_p  = mipos_parse_sort( $mipos_por, $mipos_cols, 'numero' );
$mipos_col    = $mipos_por_p['columna'];
$mipos_dir    = $mipos_por_p['dir'];
// phpcs:enable WordPress.Security.NonceVerification.Recommended

$mipos_estados = MIPOS_Quotes::states();

if ( $mipos_estado && ! isset( $mipos_estados[ $mipos_estado ] ) ) {
	$mipos_estado = '';
}

$mipos_per   = 25;
$mipos_args  = array( 'status' => $mipos_estado, 'search' => $mipos_term, 'por' => $mipos_por );
$mipos_total = MIPOS_Quotes::count( $mipos_args );
$mipos_orden = array(
	'orden'    => $mipos_col,
	'dir'      => $mipos_dir,
	'columnas' => $mipos_cols,
	'arg'      => 'por',
	'arg_pag'  => 'paged',
);

$mipos_th = array(
	'numero'  => __( 'Número', 'mipos' ),
	'fecha'   => __( 'Fecha', 'mipos' ),
	'cliente' => __( 'Cliente', 'mipos' ),
	'total'   => __( 'Total', 'mipos' ),
	'estado'  => __( 'Estado', 'mipos' ),
);

$mipos_list  = MIPOS_Quotes::search(
	array_merge(
		$mipos_args,
		array(
			'limit'  => $mipos_per,
			'offset' => ( $mipos_page - 1 ) * $mipos_per,
		)
	)
);

$mipos_filtrado = ( '' !== $mipos_term ) || ( '' !== $mipos_estado );
$mipos_abiertas = MIPOS_Quotes::count( array( 'status' => 'abierta' ) );
$mipos_vendidas = MIPOS_Quotes::count( array( 'status' => 'vendida' ) );
?>
<div class="wrap mipos-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Cotizaciones', 'mipos' ); ?></h1>
	<?php if ( ! MIPOS_Modal::is_modal() ) : ?>
		<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=mipos' ) ); ?>"><?php esc_html_e( 'Ir a vender', 'mipos' ); ?></a>
	<?php endif; ?>
	<hr class="wp-header-end">

	<?php MIPOS_Admin::notices(); ?>

	<p class="mipos-hint">
		<?php esc_html_e( 'Las cotizaciones no mueven stock ni entran en los reportes. Se crean desde Vender, con el botón "Guardar cotización".', 'mipos' ); ?>
	</p>

	<div class="mipos-summary">
		<div class="mipos-summary__item">
			<span class="mipos-summary__label">
				<?php echo $mipos_filtrado ? esc_html__( 'En el filtro', 'mipos' ) : esc_html__( 'Cotizaciones', 'mipos' ); ?>
			</span>
			<strong><?php echo esc_html( number_format_i18n( $mipos_total ) ); ?></strong>
		</div>
		<div class="mipos-summary__item">
			<span class="mipos-summary__label"><?php esc_html_e( 'Abiertas', 'mipos' ); ?></span>
			<strong><?php echo esc_html( number_format_i18n( $mipos_abiertas ) ); ?></strong>
		</div>
		<div class="mipos-summary__item">
			<span class="mipos-summary__label"><?php esc_html_e( 'Vendidas', 'mipos' ); ?></span>
			<strong><?php echo esc_html( number_format_i18n( $mipos_vendidas ) ); ?></strong>
		</div>
	</div>

	<form method="get" class="mipos-filters">
		<input type="hidden" name="page" value="mipos-cotizaciones">
		<?php MIPOS_Modal::form_field(); ?>

		<p class="mipos-filters__row">
			<label class="mipos-filters__field">
				<span><?php esc_html_e( 'Buscar', 'mipos' ); ?></span>
				<input type="search" name="s" value="<?php echo esc_attr( $mipos_term ); ?>" placeholder="<?php esc_attr_e( 'Número, cliente o nota…', 'mipos' ); ?>">
			</label>

			<label class="mipos-filters__field">
				<span><?php esc_html_e( 'Estado', 'mipos' ); ?></span>
				<select name="estado">
					<option value=""><?php esc_html_e( 'Todas', 'mipos' ); ?></option>
					<?php foreach ( $mipos_estados as $mipos_key => $mipos_label ) : ?>
						<option value="<?php echo esc_attr( $mipos_key ); ?>" <?php selected( $mipos_estado, $mipos_key ); ?>><?php echo esc_html( $mipos_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		</p>

		<p class="mipos-filters__actions">
			<button type="submit" class="button"><?php esc_html_e( 'Filtrar', 'mipos' ); ?></button>
			<?php if ( $mipos_filtrado ) : ?>
				<a class="button-link" href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-cotizaciones' ) ); ?>"><?php esc_html_e( 'Limpiar', 'mipos' ); ?></a>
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

	<table class="wp-list-table widefat fixed striped mipos-cards">
		<thead>
			<tr>
				<?php
				foreach ( $mipos_th as $mipos_clave => $mipos_et ) {
					// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
					echo MIPOS_Admin::sort_th( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						array_merge( $mipos_orden, array( 'etiqueta' => $mipos_et, 'clave' => $mipos_clave ) )
					);
				}
				?>
				<th></th>
			</tr>
		</thead>
		<tbody>
		<?php if ( empty( $mipos_list ) ) : ?>
			<tr class="mipos-cards__empty">
				<td colspan="6">
					<?php
					echo $mipos_filtrado ?
						esc_html__( 'Ninguna cotización con ese filtro.', 'mipos' ) :
						esc_html__( 'Todavía no hay cotizaciones. Se crean desde Vender, con el botón "Guardar cotización".', 'mipos' );
					?>
				</td>
			</tr>
		<?php else : ?>
			<?php
			foreach ( $mipos_list as $mipos_row ) :
				$mipos_id     = (int) $mipos_row->id;
				$mipos_vencida = $mipos_row->valid_until && $mipos_row->valid_until < wp_date( 'Y-m-d' );
				$mipos_modal   = MIPOS_Modal::is_modal() ? '&mipos_modal=1' : '';
				?>
				<tr>
					<td><strong><?php echo esc_html( $mipos_row->number ); ?></strong></td>
					<td data-colname="<?php esc_attr_e( 'Fecha', 'mipos' ); ?>">
						<?php echo esc_html( mysql2date( 'd/m/Y', $mipos_row->quote_date ) ); ?>
						<?php if ( $mipos_row->valid_until ) : ?>
							<span class="mipos-hint">
								<?php if ( $mipos_vencida ) : ?>
									<?php esc_html_e( 'vencida', 'mipos' ); ?>
								<?php else : ?>
									<?php
									printf(
										/* translators: fecha de vencimiento */
										esc_html__( 'vale hasta %s', 'mipos' ),
										esc_html( mysql2date( 'd/m/Y', $mipos_row->valid_until ) )
									);
									?>
								<?php endif; ?>
							</span>
						<?php endif; ?>
					</td>
					<td data-colname="<?php esc_attr_e( 'Cliente', 'mipos' ); ?>">
						<?php echo esc_html( $mipos_row->customer_name ? $mipos_row->customer_name : '—' ); ?>
					</td>
					<td data-colname="<?php esc_attr_e( 'Total', 'mipos' ); ?>">
						<?php echo wp_kses_post( wc_price( $mipos_row->total ) ); ?>
					</td>
					<td data-colname="<?php esc_attr_e( 'Estado', 'mipos' ); ?>">
						<span class="mipos-tag"><?php echo esc_html( MIPOS_Quotes::state_label( $mipos_row->status ) ); ?></span>
						<?php if ( $mipos_row->order_id ) : ?>
							<?php
							// La dirección se le pide al pedido y no se arma a mano:
							// con HPOS la venta no es una entrada de WordPress, y
							// `post.php?post=<id>` responde 403. Los otros tres
							// sitios del plugin que enlazan a un pedido ya lo hacen
							// así; este se había quedado atrás.
							$mipos_ped = wc_get_order( (int) $mipos_row->order_id );
							?>
							<?php if ( $mipos_ped ) : ?>
								<a href="<?php echo esc_url( $mipos_ped->get_edit_order_url() ); ?>" target="_blank" rel="noopener">
									<?php
									printf(
										/* translators: número del pedido */
										esc_html__( 'pedido #%s', 'mipos' ),
										esc_html( $mipos_ped->get_order_number() )
									);
									?>
								</a>
							<?php else : ?>
								<?php
								// Marcada vendida y su venta ya no existe: decirlo,
								// que es justo lo que hay que revisar.
								printf(
									/* translators: número del pedido */
									esc_html__( 'pedido #%d (ya no existe)', 'mipos' ),
									(int) $mipos_row->order_id
								);
								?>
							<?php endif; ?>
						<?php endif; ?>
					</td>
					<td>
						<a class="button button-small" href="<?php echo esc_url( MIPOS_Quote_Doc::url( $mipos_id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Ver', 'mipos' ); ?></a>

						<?php if ( 'vendida' !== $mipos_row->status ) : ?>
							<?php
							// Cargar la cotización necesita el POS entero, no el
							// recuadro de la ventana: `data-mipos-salir` le dice al
							// script del marco que abra en la pestaña completa.
							$mipos_editar = admin_url( 'admin.php?page=mipos&cotizacion=' . $mipos_id );
							?>
							<a class="button button-small" href="<?php echo esc_url( $mipos_editar ); ?>" data-mipos-salir="1"><?php esc_html_e( 'Editar', 'mipos' ); ?></a>
							<a href="<?php echo esc_url( $mipos_editar ); ?>" data-mipos-salir="1"><?php esc_html_e( 'Registrar venta', 'mipos' ); ?></a>
						<?php endif; ?>

						<?php if ( 'vendida' === $mipos_row->status ) : ?>
							<?php
							// La salida cuando el enganche está mal: la cotización
							// vuelve a abierta y la venta se queda como está, porque
							// esa venta sí existió.
							?>
							<a
								href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mipos_quote_unlink&id=' . $mipos_id . $mipos_modal ), 'mipos_quote_unlink_' . $mipos_id ) ); ?>"
								onclick="return confirm('<?php echo esc_js( __( '¿Soltar esta cotización de esa venta? La venta no se toca; la cotización vuelve a quedar abierta.', 'mipos' ) ); ?>');"
							><?php esc_html_e( 'No era esta venta', 'mipos' ); ?></a>
						<?php endif; ?>

						<?php if ( 'abierta' === $mipos_row->status ) : ?>
							<a
								href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mipos_quote_status&estado=anulada&id=' . $mipos_id . $mipos_modal ), 'mipos_quote_status_' . $mipos_id ) ); ?>"
								onclick="return confirm('<?php echo esc_js( __( '¿Anular esta cotización?', 'mipos' ) ); ?>');"
							><?php esc_html_e( 'Anular', 'mipos' ); ?></a>
						<?php elseif ( 'anulada' === $mipos_row->status ) : ?>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mipos_quote_status&estado=abierta&id=' . $mipos_id . $mipos_modal ), 'mipos_quote_status_' . $mipos_id ) ); ?>"><?php esc_html_e( 'Reabrir', 'mipos' ); ?></a>
						<?php endif; ?>

						<a
							class="mipos-delete"
							href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mipos_delete_quote&id=' . $mipos_id . $mipos_modal ), 'mipos_delete_quote_' . $mipos_id ) ); ?>"
							onclick="return confirm('<?php echo esc_js( __( '¿Eliminar esta cotización? No se puede deshacer.', 'mipos' ) ); ?>');"
						><?php esc_html_e( 'Eliminar', 'mipos' ); ?></a>
					</td>
				</tr>
			<?php endforeach; ?>
		<?php endif; ?>
		</tbody>
	</table>

	<?php MIPOS_Admin::pager( $mipos_total, $mipos_per, $mipos_page ); ?>
</div>
