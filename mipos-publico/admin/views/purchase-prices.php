<?php
/**
 * Precios de compra: a cómo se compró cada producto, y cómo fue cambiando.
 *
 * Es para sentarse a revisar en bloque —a quién le subió el precio— y no para
 * consultar uno suelto. Por eso ordena por variación de entrada: arriba lo que
 * más subió desde la compra anterior.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended
$mipos_buscar = isset( $_GET['buscar'] ) ? sanitize_text_field( wp_unslash( $_GET['buscar'] ) ) : '';
$mipos_orden  = isset( $_GET['orden'] ) ? sanitize_key( wp_unslash( $_GET['orden'] ) ) : 'variacion';
$mipos_pagina = isset( $_GET['paged'] ) ? max( 1, (int) wp_unslash( $_GET['paged'] ) ) : 1;
// phpcs:enable WordPress.Security.NonceVerification.Recommended

$mipos_ordenes = array(
	'variacion' => __( 'Lo que más subió', 'mipos' ),
	'fecha'     => __( 'Comprado hace poco', 'mipos' ),
	'nombre'    => __( 'Por nombre', 'mipos' ),
);

if ( ! isset( $mipos_ordenes[ $mipos_orden ] ) ) {
	$mipos_orden = 'variacion';
}

$mipos_todo = MIPOS_Expenses::price_history(
	array(
		'buscar' => $mipos_buscar,
		'orden'  => $mipos_orden,
	)
);

$mipos_por_pagina = 25;
$mipos_total      = count( $mipos_todo );
$mipos_paginas    = max( 1, (int) ceil( $mipos_total / $mipos_por_pagina ) );
$mipos_pagina     = min( $mipos_pagina, $mipos_paginas );
$mipos_filas      = array_slice( $mipos_todo, ( $mipos_pagina - 1 ) * $mipos_por_pagina, $mipos_por_pagina, true );

// Cuántas compras viejas no tienen el costo de lista guardado. Hasta el esquema
// 9 ese dato solo se escribía pisando el meta del producto, así que las líneas
// anteriores están en cero y conviene decirlo antes de que parezca un error.
$mipos_sin_lista = 0;

foreach ( $mipos_todo as $mipos_fila ) {
	if ( $mipos_fila['ultima']['lista'] <= 0 ) {
		$mipos_sin_lista ++;
	}
}

// El mismo ±% en la fila y en cada compra del detalle, escrito una sola vez.
// Devuelve marcado ya armado: los números pasan por `esc_html()` acá dentro.
$mipos_cambio = static function ( $variacion ) {
	if ( null === $variacion ) {
		return '<span class="mipos-hint">' . esc_html__( 'primera', 'mipos' ) . '</span>';
	}

	// Menos de una décima arriba o abajo es el mismo precio con otro redondeo:
	// escrito como "+0,0%" haría dudar de si subió o no.
	if ( abs( $variacion ) < 0.05 ) {
		return '<span class="mipos-hint">' . esc_html__( 'igual', 'mipos' ) . '</span>';
	}

	return sprintf(
		'<strong class="%1$s">%2$s%3$s%%</strong>',
		$variacion > 0 ? 'mipos-debt' : 'mipos-credit',
		$variacion > 0 ? '+' : '−',
		esc_html( number_format_i18n( abs( $variacion ), 1 ) )
	);
};
?>
<div class="wrap mipos-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Precios de compra', 'mipos' ); ?></h1>
	<a class="page-title-action" href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-compras' ) ); ?>"><?php esc_html_e( 'Volver a Compras Productos', 'mipos' ); ?></a>
	<hr class="wp-header-end">

	<?php MIPOS_Admin::notices(); ?>

	<p class="mipos-hint">
		<?php esc_html_e( 'Cada producto que alguna vez entró con una compra, con lo que costó la última vez y todos los precios anteriores. El costo es el que se pagó de verdad, ya con el descuento del proveedor aplicado.', 'mipos' ); ?>
	</p>

	<div class="mipos-range">
		<form method="get" class="mipos-range__custom">
			<input type="hidden" name="page" value="mipos-compras">
			<input type="hidden" name="vista" value="precios">
			<?php MIPOS_Modal::form_field(); ?>
			<label for="mipos-precio-buscar"><?php esc_html_e( 'Buscar', 'mipos' ); ?></label>
			<input type="search" id="mipos-precio-buscar" name="buscar" value="<?php echo esc_attr( $mipos_buscar ); ?>" placeholder="<?php esc_attr_e( 'nombre del producto…', 'mipos' ); ?>">
			<label for="mipos-precio-orden"><?php esc_html_e( 'Ordenar por', 'mipos' ); ?></label>
			<select id="mipos-precio-orden" name="orden">
				<?php foreach ( $mipos_ordenes as $mipos_clave => $mipos_texto ) : ?>
					<option value="<?php echo esc_attr( $mipos_clave ); ?>" <?php selected( $mipos_clave, $mipos_orden ); ?>><?php echo esc_html( $mipos_texto ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="button"><?php esc_html_e( 'Ver', 'mipos' ); ?></button>
		</form>
	</div>

	<?php if ( ! $mipos_total ) : ?>
		<p class="mipos-empty">
			<?php
			if ( '' !== $mipos_buscar ) {
				esc_html_e( 'Ningún producto comprado coincide con esa búsqueda.', 'mipos' );
			} else {
				esc_html_e( 'Todavía no hay compras con productos anotados. Se llena solo a medida que registres compras en Compras Productos.', 'mipos' );
			}
			?>
		</p>
	<?php else : ?>
		<p class="mipos-hint">
			<?php
			printf(
				/* translators: cuántos productos comprados hay */
				esc_html( _n( '%s producto comprado.', '%s productos comprados.', $mipos_total, 'mipos' ) ),
				esc_html( number_format_i18n( $mipos_total ) )
			);
			?>
		</p>

		<table class="wp-list-table widefat striped mipos-cards mipos-precios">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Producto', 'mipos' ); ?></th>
					<th class="mipos-num"><?php esc_html_e( 'Última compra', 'mipos' ); ?></th>
					<th class="mipos-num"><?php esc_html_e( 'Precios anteriores', 'mipos' ); ?></th>
					<th class="mipos-num"><?php esc_html_e( 'Cambio', 'mipos' ); ?></th>
					<th><?php esc_html_e( 'Cuándo y a quién', 'mipos' ); ?></th>
					<th class="mipos-num"><?php esc_html_e( 'Veces', 'mipos' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $mipos_filas as $mipos_fila ) : ?>
					<?php $mipos_editar = $mipos_fila['id'] ? get_edit_post_link( $mipos_fila['id'] ) : ''; ?>
					<tr>
						<td>
							<?php if ( $mipos_editar ) : ?>
								<a href="<?php echo esc_url( $mipos_editar ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $mipos_fila['nombre'] ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $mipos_fila['nombre'] ); ?>
							<?php endif; ?>
						</td>

						<td class="mipos-num" data-colname="<?php esc_attr_e( 'Última compra', 'mipos' ); ?>">
							<strong><?php echo esc_html( mipos_price_text( $mipos_fila['ultima']['costo'] ) ); ?></strong>
							<?php if ( $mipos_fila['ultima']['lista'] > 0 && $mipos_fila['ultima']['lista'] > $mipos_fila['ultima']['costo'] ) : ?>
								<span class="mipos-precios__nota">
									<?php
									printf(
										/* translators: costo de lista del proveedor */
										esc_html__( 'lista %s', 'mipos' ),
										esc_html( mipos_price_text( $mipos_fila['ultima']['lista'] ) )
									);
									?>
								</span>
							<?php endif; ?>
						</td>

						<td class="mipos-num" data-colname="<?php esc_attr_e( 'Precios anteriores', 'mipos' ); ?>">
							<?php if ( ! $mipos_fila['previa'] ) : ?>
								—
							<?php else : ?>
								<?php
								// Todos, del más nuevo al más viejo, y no solo el de la compra
								// anterior: lo que se viene a mirar acá es cómo se fue moviendo el
								// precio. La fecha de cada uno va en el `title`, y entera en el
								// detalle de abajo para el teléfono, que no tiene dónde posarse.
								?>
								<span class="mipos-precios__cadena">
									<?php foreach ( array_slice( $mipos_fila['compras'], 1 ) as $mipos_antes ) : ?>
										<span title="<?php echo esc_attr( mysql2date( 'd/m/Y', $mipos_antes['fecha'] ) ); ?>"><?php echo esc_html( mipos_price_text( $mipos_antes['costo'] ) ); ?></span>
									<?php endforeach; ?>
								</span>
							<?php endif; ?>
						</td>

						<td class="mipos-num" data-colname="<?php esc_attr_e( 'Cambio', 'mipos' ); ?>">
							<?php echo wp_kses_post( $mipos_cambio( $mipos_fila['variacion'] ) ); ?>
						</td>

						<td data-colname="<?php esc_attr_e( 'Cuándo y a quién', 'mipos' ); ?>">
							<?php echo esc_html( mysql2date( 'd/m/Y', $mipos_fila['ultima']['fecha'] ) ); ?>
							<?php if ( $mipos_fila['ultima']['proveedor'] ) : ?>
								· <?php echo esc_html( $mipos_fila['ultima']['proveedor'] ); ?>
							<?php endif; ?>
						</td>

						<td class="mipos-num" data-colname="<?php esc_attr_e( 'Veces', 'mipos' ); ?>">
							<?php echo esc_html( number_format_i18n( $mipos_fila['veces'] ) ); ?>
						</td>
					</tr>

					<?php if ( $mipos_fila['veces'] > 1 ) : ?>
						<?php
						// El detalle va en una segunda fila con `colspan`, que es el
						// patrón que ya usan Ventas y Compras: dentro de una celda
						// normal quedaría preso del ancho de su columna (trampa 38).
						?>
						<tr class="mipos-precios__detalle">
							<td colspan="6">
								<details>
									<summary>
										<?php
										printf(
											/* translators: cuántas compras tiene el producto */
											esc_html__( 'Ver el detalle de las %s compras', 'mipos' ),
											esc_html( number_format_i18n( $mipos_fila['veces'] ) )
										);
										?>
									</summary>
									<ul class="mipos-precios__lista">
										<?php foreach ( $mipos_fila['compras'] as $mipos_compra ) : ?>
											<li>
												<span><?php echo esc_html( mysql2date( 'd/m/Y', $mipos_compra['fecha'] ) ); ?></span>
												<span>
													<?php
													printf(
														/* translators: 1: unidades, 2: costo unitario */
														esc_html__( '%1$s × %2$s', 'mipos' ),
														esc_html( wc_stock_amount( $mipos_compra['qty'] ) ),
														esc_html( mipos_price_text( $mipos_compra['costo'] ) )
													);
													?>
												</span>
												<?php // Cada compra contra la suya anterior, no contra la última. ?>
												<span><?php echo wp_kses_post( $mipos_cambio( $mipos_compra['variacion'] ) ); ?></span>
												<span class="mipos-hint">
													<?php echo esc_html( $mipos_compra['proveedor'] ? $mipos_compra['proveedor'] : $mipos_compra['detalle'] ); ?>
												</span>
											</li>
										<?php endforeach; ?>
									</ul>

									<?php if ( $mipos_fila['maximo'] > $mipos_fila['minimo'] ) : ?>
										<p class="mipos-hint">
											<?php
											printf(
												/* translators: 1: el costo más bajo que se pagó, 2: el más alto */
												esc_html__( 'Lo más barato que lo compraste fue a %1$s y lo más caro a %2$s.', 'mipos' ),
												esc_html( mipos_price_text( $mipos_fila['minimo'] ) ),
												esc_html( mipos_price_text( $mipos_fila['maximo'] ) )
											);
											?>
										</p>
									<?php endif; ?>
								</details>
							</td>
						</tr>
					<?php endif; ?>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php MIPOS_Admin::pager( $mipos_total, $mipos_por_pagina, $mipos_pagina ); ?>
	<?php endif; ?>

	<?php
	// Los límites, dichos acá y no escondidos: si no, los números parecen
	// mentir y no se sabe por qué.
	?>
	<p class="mipos-hint">
		<?php esc_html_e( 'Solo aparecen las compras anotadas con sus productos desde Compras Productos. Las que se importaron del sistema anterior no traían el detalle por producto, y borrar una compra borra también su rastro de precios.', 'mipos' ); ?>
		<?php if ( $mipos_sin_lista > 0 ) : ?>
			<?php
			printf(
				/* translators: cuántos productos no tienen costo de lista guardado */
				esc_html( _n( 'Además, %d producto no tiene guardado el costo de lista del proveedor: ese dato se empezó a guardar en esta versión y aparecerá en las compras nuevas.', 'Además, %d productos no tienen guardado el costo de lista del proveedor: ese dato se empezó a guardar en esta versión y aparecerá en las compras nuevas.', $mipos_sin_lista, 'mipos' ) ),
				(int) $mipos_sin_lista
			);
			?>
		<?php endif; ?>
	</p>
</div>
