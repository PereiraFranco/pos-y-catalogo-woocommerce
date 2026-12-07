<?php
/**
 * Listado de clientes.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended
$mipos_term   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$mipos_estado = isset( $_GET['estado'] ) ? sanitize_key( wp_unslash( $_GET['estado'] ) ) : '';
$mipos_min    = isset( $_GET['min'] ) && '' !== $_GET['min'] ? wc_format_decimal( wp_unslash( $_GET['min'] ) ) : '';
$mipos_max    = isset( $_GET['max'] ) && '' !== $_GET['max'] ? wc_format_decimal( wp_unslash( $_GET['max'] ) ) : '';
$mipos_dias   = isset( $_GET['dias'] ) ? absint( $_GET['dias'] ) : 0;
$mipos_orden  = isset( $_GET['orden'] ) ? sanitize_key( wp_unslash( $_GET['orden'] ) ) : 'nombre';
$mipos_page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
// phpcs:enable WordPress.Security.NonceVerification.Recommended

$mipos_estados = MIPOS_Customers::states();
$mipos_ordenes = MIPOS_Customers::orders();

if ( ! isset( $mipos_estados[ $mipos_estado ] ) ) {
	$mipos_estado = '';
}

// Vale un orden con nombre —`antiguedad`, al que apuntan enlaces de otras
// pantallas— o uno por columna, `columna_direccion`. Cualquier otra cosa cae en
// el nombre.
$mipos_cols     = MIPOS_Customers::sort_columns();
$mipos_partes   = explode( '_', $mipos_orden );
$mipos_col      = isset( $mipos_cols[ $mipos_partes[0] ] ) && isset( $mipos_partes[1] ) ? $mipos_partes[0] : '';
$mipos_col_dir  = $mipos_col && 'asc' === $mipos_partes[1] ? 'asc' : 'desc';

if ( ! $mipos_col && ! isset( $mipos_ordenes[ $mipos_orden ] ) ) {
	$mipos_orden = 'nombre';
}

$mipos_per     = 25;
$mipos_filtros = array(
	'estado'   => $mipos_estado,
	'min_debt' => $mipos_min,
	'max_debt' => $mipos_max,
	'dias'     => $mipos_dias,
	'orderby'  => $mipos_orden,
);

$mipos_rows = MIPOS_Customers::search(
	$mipos_term,
	array_merge(
		$mipos_filtros,
		array(
			'limit'  => $mipos_per,
			'offset' => ( $mipos_page - 1 ) * $mipos_per,
		)
	)
);

$mipos_total   = MIPOS_Customers::count( $mipos_term, $mipos_filtros );
$mipos_resumen = MIPOS_Customers::totals( $mipos_term, $mipos_filtros );
$mipos_deuda   = MIPOS_Ledger::total_debt();
$mipos_filtrado = ( '' !== $mipos_term || '' !== $mipos_estado || '' !== $mipos_min || '' !== $mipos_max || $mipos_dias > 0 );

// Cobranza: quiénes deben hace rato. Se calcula con el MISMO filtro al que
// lleva el enlace, así que el número del aviso y el de la lista calzan. Si ya
// estás mirando ese filtro, el aviso sobra.
$mipos_viejos_dias = 60;
$mipos_viejos      = $mipos_dias >= $mipos_viejos_dias
	? array( 'deudores' => 0, 'deuda' => 0.0 )
	: MIPOS_Customers::totals( '', array( 'dias' => $mipos_viejos_dias ) );
?>
<div class="wrap mipos-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Clientes y fiados', 'mipos' ); ?></h1>
	<a href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-clientes', array( 'action' => 'new' ) ) ); ?>" class="page-title-action"><?php esc_html_e( 'Añadir cliente', 'mipos' ); ?></a>
	<?php if ( $mipos_viejos['deudores'] > 0 ) : ?>
		<div class="notice notice-warning mipos-aviso-cobranza">
			<p>
				<?php
				printf(
					/* translators: 1: cuántos clientes, 2: días, 3: cuánto deben */
					esc_html( _n( '%1$d cliente no abona hace más de %2$d días: %3$s.', '%1$d clientes no abonan hace más de %2$d días: %3$s.', (int) $mipos_viejos['deudores'], 'mipos' ) ),
					(int) $mipos_viejos['deudores'],
					(int) $mipos_viejos_dias,
					esc_html( mipos_price_text( $mipos_viejos['deuda'] ) )
				);
				?>
				<a href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-clientes', array( 'estado' => 'debe', 'dias' => $mipos_viejos_dias, 'orden' => 'antiguedad' ) ) ); ?>"><?php esc_html_e( 'Verlos', 'mipos' ); ?></a>
			</p>
		</div>
	<?php endif; ?>

	<?php
	// La hoja y el CSV traen SIEMPRE a todos los deudores, sin los filtros de
	// arriba: son para salir a cobrar, y una lista a medio filtrar hace cobrar
	// de menos sin que nadie note que faltaba gente.
	?>
	<a
		class="page-title-action"
		target="_blank"
		rel="noopener"
		href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mipos_debts_report' ), 'mipos_debts_report' ) ); ?>"
	><?php esc_html_e( 'Hoja de fiados', 'mipos' ); ?></a>
	<a
		class="page-title-action"
		href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mipos_debts_csv' ), 'mipos_debts_csv' ) ); ?>"
	><?php esc_html_e( 'Fiados en CSV', 'mipos' ); ?></a>
	<hr class="wp-header-end">

	<?php MIPOS_Admin::notices(); ?>

	<div class="mipos-summary">
		<div class="mipos-summary__item">
			<span class="mipos-summary__label">
				<?php echo $mipos_filtrado ? esc_html__( 'Clientes en el filtro', 'mipos' ) : esc_html__( 'Clientes registrados', 'mipos' ); ?>
			</span>
			<strong><?php echo esc_html( number_format_i18n( $mipos_resumen['clientes'] ) ); ?></strong>
		</div>
		<div class="mipos-summary__item">
			<span class="mipos-summary__label"><?php esc_html_e( 'Deben', 'mipos' ); ?></span>
			<strong><?php echo esc_html( number_format_i18n( $mipos_resumen['deudores'] ) ); ?></strong>
		</div>
		<div class="mipos-summary__item">
			<span class="mipos-summary__label">
				<?php echo $mipos_filtrado ? esc_html__( 'Fiado en el filtro', 'mipos' ) : esc_html__( 'Total fiado pendiente', 'mipos' ); ?>
			</span>
			<strong><?php echo wp_kses_post( wc_price( $mipos_resumen['deuda'] ) ); ?></strong>
			<?php if ( $mipos_filtrado ) : ?>
				<span class="mipos-summary__foot">
					<?php
					printf(
						/* translators: total debt of all customers */
						esc_html__( 'de %s en total', 'mipos' ),
						esc_html( mipos_price_text( $mipos_deuda ) )
					);
					?>
				</span>
			<?php endif; ?>
		</div>
	</div>

	<form method="get" class="mipos-filters">
		<input type="hidden" name="page" value="mipos-clientes">
		<?php MIPOS_Modal::form_field(); ?>

		<p class="mipos-filters__row">
			<label class="mipos-filters__field">
				<span><?php esc_html_e( 'Buscar', 'mipos' ); ?></span>
				<input type="search" name="s" value="<?php echo esc_attr( $mipos_term ); ?>" placeholder="<?php esc_attr_e( 'Nombre, teléfono, RUT…', 'mipos' ); ?>">
			</label>

			<label class="mipos-filters__field">
				<span><?php esc_html_e( 'Estado', 'mipos' ); ?></span>
				<select name="estado">
					<?php foreach ( $mipos_estados as $mipos_key => $mipos_label ) : ?>
						<option value="<?php echo esc_attr( $mipos_key ); ?>" <?php selected( $mipos_estado, $mipos_key ); ?>><?php echo esc_html( $mipos_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>

			<label class="mipos-filters__field mipos-filters__field--small">
				<span><?php esc_html_e( 'Debe desde', 'mipos' ); ?></span>
				<input type="number" name="min" min="0" step="any" value="<?php echo esc_attr( $mipos_min ); ?>" placeholder="0">
			</label>

			<label class="mipos-filters__field mipos-filters__field--small">
				<span><?php esc_html_e( 'Debe hasta', 'mipos' ); ?></span>
				<input type="number" name="max" min="0" step="any" value="<?php echo esc_attr( $mipos_max ); ?>" placeholder="<?php esc_attr_e( 'sin tope', 'mipos' ); ?>">
			</label>

			<label class="mipos-filters__field">
				<span><?php esc_html_e( 'Sin abonar hace', 'mipos' ); ?></span>
				<select name="dias">
					<?php
					$mipos_plazos = array(
						0   => __( 'cualquier fecha', 'mipos' ),
						7   => __( 'más de 1 semana', 'mipos' ),
						15  => __( 'más de 15 días', 'mipos' ),
						30  => __( 'más de 1 mes', 'mipos' ),
						60  => __( 'más de 2 meses', 'mipos' ),
						90  => __( 'más de 3 meses', 'mipos' ),
						180 => __( 'más de 6 meses', 'mipos' ),
						365 => __( 'más de 1 año', 'mipos' ),
					);

					foreach ( $mipos_plazos as $mipos_key => $mipos_label ) :
						?>
						<option value="<?php echo esc_attr( $mipos_key ); ?>" <?php selected( $mipos_dias, $mipos_key ); ?>><?php echo esc_html( $mipos_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>

			<label class="mipos-filters__field">
				<span><?php esc_html_e( 'Ordenar por', 'mipos' ); ?></span>
				<?php
				// Con una columna ordenada, el orden entra en el desplegable como una
				// opción más y marcada: si no, apretar "Filtrar" devolvería la tabla a
				// su orden de fábrica sin que nadie lo pidiera.
				$mipos_ops = $mipos_ordenes;

				if ( $mipos_col ) {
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
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Filtrar', 'mipos' ); ?></button>
				<?php if ( $mipos_filtrado || 'nombre' !== $mipos_orden ) : ?>
					<a class="button" href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-clientes' ) ); ?>"><?php esc_html_e( 'Limpiar', 'mipos' ); ?></a>
				<?php endif; ?>
			</span>
		</p>
	</form>

	<?php
	// Cinco de las seis columnas ordenan. "Contacto" no: ordenar por teléfono no
	// contesta ninguna pregunta, y un encabezado que parece un botón y no hace
	// nada es peor que uno que no lo parece.
	$mipos_th = array(
		'nombre' => __( 'Cliente', 'mipos' ),
		'cupo'   => __( 'Cupo', 'mipos' ),
		'debe'   => __( 'Debe', 'mipos' ),
		'abono'  => __( 'Último abono', 'mipos' ),
		'fiado'  => __( 'Último fiado', 'mipos' ),
	);

	$mipos_th_orden = array(
		'orden'    => $mipos_col,
		'dir'      => $mipos_col_dir,
		'columnas' => $mipos_cols,
		'arg'      => 'orden',
		'arg_pag'  => 'paged',
	);

	// En el teléfono la tabla son tarjetas y el `<thead>` no se dibuja, así que
	// los encabezados que ordenan no existen ahí: la tira los reemplaza.
	// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
	echo MIPOS_Admin::sort_chips( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		array_merge( $mipos_th_orden, array( 'etiquetas' => $mipos_th ) )
	);
	?>

	<table class="wp-list-table widefat fixed striped mipos-cards">
		<thead>
			<tr>
				<?php
				// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
				echo MIPOS_Admin::sort_th( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					array_merge( $mipos_th_orden, array( 'etiqueta' => $mipos_th['nombre'], 'clave' => 'nombre' ) )
				);
				?>
				<th><?php esc_html_e( 'Contacto', 'mipos' ); ?></th>
				<?php
				foreach ( array( 'cupo', 'debe', 'abono', 'fiado' ) as $mipos_clave ) {
					// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
					echo MIPOS_Admin::sort_th( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						array_merge( $mipos_th_orden, array( 'etiqueta' => $mipos_th[ $mipos_clave ], 'clave' => $mipos_clave ) )
					);
				}
				?>
			</tr>
		</thead>
		<tbody>
		<?php if ( empty( $mipos_rows ) ) : ?>
			<tr>
				<td colspan="6">
					<?php if ( $mipos_filtrado ) : ?>
						<?php esc_html_e( 'Ningún cliente calza con este filtro.', 'mipos' ); ?>
						<a href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-clientes' ) ); ?>"><?php esc_html_e( 'Ver todos', 'mipos' ); ?></a>
					<?php else : ?>
						<?php esc_html_e( 'Todavía no hay clientes. Añade el primero para poder vender fiado.', 'mipos' ); ?>
					<?php endif; ?>
				</td>
			</tr>
		<?php else : ?>
			<?php
			foreach ( $mipos_rows as $mipos_row ) :
				$mipos_balance = mipos_round( (float) $mipos_row->balance );
				$mipos_view    = MIPOS_Modal::url(
					'mipos-clientes',
					array(
						'action' => 'view',
						'id'     => (int) $mipos_row->id,
					)
				);
				$mipos_abonar  = MIPOS_Modal::url(
					'mipos-clientes',
					array(
						'action' => 'view',
						'id'     => (int) $mipos_row->id,
						'abonar' => 1,
					)
				);
				$mipos_d_pago  = mipos_days_since( $mipos_row->last_payment );
				$mipos_d_fiado = mipos_days_since( $mipos_row->last_charge );
				$mipos_sobre   = $mipos_row->credit_enabled && (float) $mipos_row->credit_limit > 0 && $mipos_balance > (float) $mipos_row->credit_limit;
				?>
				<tr>
					<td>
						<strong><a href="<?php echo esc_url( $mipos_view ); ?>"><?php echo esc_html( $mipos_row->name ); ?></a></strong>
						<?php if ( $mipos_row->document ) : ?>
							<div class="mipos-hint"><?php echo esc_html( $mipos_row->document ); ?></div>
						<?php endif; ?>
					</td>
					<td data-colname="<?php esc_attr_e( 'Contacto', 'mipos' ); ?>">
						<?php echo esc_html( $mipos_row->phone ); ?>
						<?php if ( $mipos_row->email ) : ?>
							<div class="mipos-hint"><?php echo esc_html( $mipos_row->email ); ?></div>
						<?php endif; ?>
					</td>
					<td data-colname="<?php esc_attr_e( 'Cupo', 'mipos' ); ?>">
						<?php
						if ( ! $mipos_row->credit_enabled ) {
							echo '<span class="mipos-hint">' . esc_html__( 'Sin fiado', 'mipos' ) . '</span>';
						} elseif ( (float) $mipos_row->credit_limit <= 0 ) {
							esc_html_e( 'Sin tope', 'mipos' );
						} else {
							echo wp_kses_post( wc_price( $mipos_row->credit_limit ) );
						}

						if ( $mipos_sobre ) {
							echo '<div class="mipos-tag mipos-tag--alert">' . esc_html__( 'pasado de cupo', 'mipos' ) . '</div>';
						}
						?>
					</td>
					<td data-colname="<?php esc_attr_e( 'Debe', 'mipos' ); ?>">
						<?php if ( $mipos_balance > 0 ) : ?>
							<div class="mipos-debe">
								<strong class="mipos-debt"><?php echo wp_kses_post( wc_price( $mipos_balance ) ); ?></strong>
								<a class="button button-small mipos-abonar" href="<?php echo esc_url( $mipos_abonar ); ?>"><?php esc_html_e( 'Abonar', 'mipos' ); ?></a>
								<a
									class="button button-small"
									href="<?php echo esc_url( MIPOS_Debt_Doc::url( (int) $mipos_row->id ) ); ?>"
									target="_blank"
									rel="noopener"
								><?php esc_html_e( 'Estado de cuenta', 'mipos' ); ?></a>
							</div>
						<?php else : ?>
							<span class="mipos-hint"><?php esc_html_e( 'Al día', 'mipos' ); ?></span>
						<?php endif; ?>
					</td>
					<td data-colname="<?php esc_attr_e( 'Último abono', 'mipos' ); ?>">
						<?php if ( null === $mipos_d_pago ) : ?>
							<span class="mipos-hint"><?php esc_html_e( 'nunca', 'mipos' ); ?></span>
						<?php else : ?>
							<?php echo esc_html( mysql2date( 'd/m/Y', $mipos_row->last_payment ) ); ?>
							<div class="mipos-hint <?php echo ( $mipos_balance > 0 && $mipos_d_pago >= 60 ) ? 'mipos-debt' : ''; ?>">
								<?php
								printf(
									/* translators: number of days */
									esc_html( _n( 'hace %d día', 'hace %d días', $mipos_d_pago, 'mipos' ) ),
									(int) $mipos_d_pago
								);
								?>
							</div>
						<?php endif; ?>
					</td>
					<td data-colname="<?php esc_attr_e( 'Último fiado', 'mipos' ); ?>">
						<?php if ( null === $mipos_d_fiado ) : ?>
							<span class="mipos-hint">&mdash;</span>
						<?php else : ?>
							<?php echo esc_html( mysql2date( 'd/m/Y', $mipos_row->last_charge ) ); ?>
							<div class="mipos-hint">
								<?php
								printf(
									/* translators: number of days */
									esc_html( _n( 'hace %d día', 'hace %d días', $mipos_d_fiado, 'mipos' ) ),
									(int) $mipos_d_fiado
								);
								?>
							</div>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		<?php endif; ?>
		</tbody>
	</table>

	<?php MIPOS_Admin::pager( $mipos_total, $mipos_per, $mipos_page ); ?>
</div>
