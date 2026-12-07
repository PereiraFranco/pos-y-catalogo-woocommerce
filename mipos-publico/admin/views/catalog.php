<?php
/**
 * Catálogo: corregir precio, costo, stock y código sin salir de la lista.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

$mipos_busca  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$mipos_modo   = isset( $_GET['sin_codigo'] ) && '1' === $_GET['sin_codigo'];
$mipos_pagina = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;

// El filtro de margen sale de la lista blanca de `margin_filters()`. En el modo
// lector no se ofrece: ahí no se ven ni precio ni costo, así que filtrar por el
// margen escondería filas sin decir por qué.
$mipos_filtros = MIPOS_Catalog::margin_filters();
$mipos_filtro  = isset( $_GET['margen'] ) ? sanitize_key( wp_unslash( $_GET['margen'] ) ) : '';
$mipos_filtro  = ( ! $mipos_modo && isset( $mipos_filtros[ $mipos_filtro ] ) ) ? $mipos_filtro : '';

// El porcentaje desde el que un margen es "bajo", que es el mismo ajuste con que
// se pinta de rojo en la lista de productos de WooCommerce.
$mipos_low = (float) MIPOS_Settings::get( 'low_margin', 15 );

// La columna y la dirección, juntas. `get_page()` valida cuál existe.
$mipos_por   = isset( $_GET['por'] ) ? sanitize_key( wp_unslash( $_GET['por'] ) ) : 'nombre_asc';
$mipos_cols  = MIPOS_Catalog::sort_columns();
$mipos_por_p = mipos_parse_sort( $mipos_por, $mipos_cols, 'nombre' );
$mipos_col   = $mipos_por_p['columna'];
$mipos_dir   = $mipos_por_p['dir'];

$mipos_orden = array(
	'orden'    => $mipos_col,
	'dir'      => $mipos_dir,
	'columnas' => $mipos_cols,
	'arg'      => 'por',
	'arg_pag'  => 'paged',
);

$mipos_datos = MIPOS_Catalog::get_page(
	array(
		'search'     => $mipos_busca,
		'sin_codigo' => $mipos_modo,
		'margen'     => $mipos_filtro,
		'page'       => $mipos_pagina,
		'por'        => $mipos_por,
	)
);

$mipos_faltan = MIPOS_Catalog::sin_codigo_count();
?>
<div class="wrap mipos-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Catálogo', 'mipos' ); ?></h1>
	<?php if ( ! MIPOS_Modal::is_modal() ) : ?>
		<a class="page-title-action" href="<?php echo esc_url( admin_url( 'edit.php?post_type=product' ) ); ?>"><?php esc_html_e( 'Productos en WooCommerce', 'mipos' ); ?></a>
	<?php endif; ?>
	<hr class="wp-header-end">

	<?php MIPOS_Admin::notices(); ?>

	<p class="mipos-hint">
		<?php esc_html_e( 'Corrige precio, costo, stock y código de barras aquí mismo: cada campo se guarda solo al salir de él, y el botón Guardar cambios recoge lo que haya quedado a medias. Para el nombre, la categoría, la imagen o la descripción, el enlace de cada producto lleva al editor de WooCommerce.', 'mipos' ); ?>
	</p>

	<div class="mipos-range">
		<a
			class="mipos-range__item <?php echo $mipos_modo ? '' : 'is-active'; ?>"
			href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-catalogo', array( 's' => $mipos_busca ) ) ); ?>"
		><?php esc_html_e( 'Todos', 'mipos' ); ?></a>
		<a
			class="mipos-range__item <?php echo $mipos_modo ? 'is-active' : ''; ?>"
			href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-catalogo', array( 'sin_codigo' => 1, 's' => $mipos_busca ) ) ); ?>"
		>
			<?php
			printf(
				/* translators: cuántos productos no tienen código */
				esc_html__( 'Poner códigos (%s)', 'mipos' ),
				esc_html( number_format_i18n( $mipos_faltan ) )
			);
			?>
		</a>
	</div>

	<?php if ( $mipos_modo ) : ?>
		<div class="notice notice-info inline">
			<p>
				<strong><?php esc_html_e( 'Modo lector.', 'mipos' ); ?></strong>
				<?php esc_html_e( 'El cursor está puesto en el primer producto. Escanea con el lector y el código se guarda solo y salta al siguiente: no toques el teclado ni el ratón. Los que vas marcando se quedan en la lista con su visto.', 'mipos' ); ?>
			</p>
			<?php
			// El bloque se ve SIEMPRE. Antes se escondía entero donde el navegador
			// no trae `BarcodeDetector` — en el computador, por ejemplo — y el
			// resultado fue que nadie supo nunca que la función existía. Ahora el
			// botón aparece donde funciona y, donde no, se dice dónde buscarlo.
			?>
			<p id="mipos-cat-camara">
				<button type="button" class="button button-primary" id="mipos-cat-escanear" hidden><?php esc_html_e( 'Escanear con la cámara', 'mipos' ); ?></button>
				<span class="mipos-hint" id="mipos-cat-camara-no">
					<?php esc_html_e( '¿No tienes el lector a mano? Abre esta misma pantalla desde el teléfono y sale un botón para escanear con la cámara. Este navegador no puede: funciona en Android con Chrome o Edge.', 'mipos' ); ?>
				</span>
			</p>
		</div>
	<?php endif; ?>

	<?php
	// El buscador vale para las dos pestañas. En "Poner códigos" es lo que
	// evita tener que pasar páginas para encontrar UN producto al que ponerle
	// el código: se busca, queda una fila, se pita y listo.
	?>
	<div class="mipos-filters">
		<form method="get" class="mipos-filters__row">
			<input type="hidden" name="page" value="mipos-catalogo">
			<?php if ( $mipos_modo ) : ?>
				<input type="hidden" name="sin_codigo" value="1">
			<?php endif; ?>
			<?php MIPOS_Modal::form_field(); ?>
			<label class="mipos-filters__field">
				<span><?php esc_html_e( 'Buscar', 'mipos' ); ?></span>
				<?php
				// En "Poner códigos" no se ofrece buscar por código: son justamente
				// los que no tienen, así que no encontraría nunca nada.
				$mipos_pista = $mipos_modo
					? __( 'Nombre o SKU…', 'mipos' )
					: __( 'Nombre, SKU o código…', 'mipos' );
				?>
				<input type="search" name="s" value="<?php echo esc_attr( $mipos_busca ); ?>" placeholder="<?php echo esc_attr( $mipos_pista ); ?>">
			</label>
			<?php if ( ! $mipos_modo ) : ?>
				<label class="mipos-filters__field">
					<span><?php esc_html_e( 'Margen', 'mipos' ); ?></span>
					<select name="margen">
						<option value=""><?php esc_html_e( 'Todos', 'mipos' ); ?></option>
						<?php foreach ( $mipos_filtros as $mipos_key => $mipos_label ) : ?>
							<option value="<?php echo esc_attr( $mipos_key ); ?>"<?php selected( $mipos_filtro, $mipos_key ); ?>><?php echo esc_html( $mipos_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			<?php endif; ?>
			<div class="mipos-filters__actions">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Buscar', 'mipos' ); ?></button>
				<a class="button" href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-catalogo', $mipos_modo ? array( 'sin_codigo' => 1 ) : array() ) ); ?>"><?php esc_html_e( 'Limpiar', 'mipos' ); ?></a>
			</div>
		</form>
	</div>

	<?php if ( empty( $mipos_datos['rows'] ) ) : ?>
		<div class="mipos-panel">
			<p class="mipos-empty">
				<?php
				if ( $mipos_modo && '' !== $mipos_busca ) {
					esc_html_e( 'Ninguno de los que faltan calza con esa búsqueda.', 'mipos' );
				} elseif ( $mipos_modo ) {
					esc_html_e( 'Todos los productos tienen código. 👌', 'mipos' );
				} else {
					esc_html_e( 'Ningún producto calza con esa búsqueda.', 'mipos' );
				}
				?>
			</p>
		</div>
	<?php else : ?>

		<p class="mipos-hint">
			<?php
			printf(
				/* translators: 1: mostrados, 2: total */
				esc_html__( 'Mostrando %1$d de %2$d productos.', 'mipos' ),
				count( $mipos_datos['rows'] ),
				(int) $mipos_datos['total']
			);
			?>
			<?php if ( 'bajo_costo' === $mipos_filtro ) : ?>
				<?php esc_html_e( 'Cada uno de estos se vende por menos de lo que costó, o justo por lo que costó. El margen se mide sobre el precio que se cobra hoy: si hay oferta, la oferta.', 'mipos' ); ?>
			<?php elseif ( 'sin_costo' === $mipos_filtro ) : ?>
				<?php esc_html_e( 'Sin costo anotado no se puede saber si dejan ganancia. El costo lo pone la compra al proveedor, o se escribe aquí mismo.', 'mipos' ); ?>
			<?php endif; ?>
		</p>

		<?php
		// El formulario envuelve la tabla para que las casillas viajen solas al
		// documento. Se abre en otra pestaña: así la lista queda como estaba,
		// con lo marcado, por si hay que reimprimir con otro tamaño.
		?>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" target="_blank" class="mipos-cat-form">
			<?php
		// La acción la fija el botón que se pulse, porque el formulario es uno
		// solo para las dos hojas. Tiene que ser un CAMPO y no el `name` del
		// botón: cuando hay cambios sin guardar, el JS guarda y reenvía con
		// `form.submit()`, y ese reenvío no lleva el botón que lo disparó.
		?>
		<input type="hidden" name="action" id="mipos-cat-accion" value="mipos_barcode_labels">
			<?php wp_nonce_field( 'mipos_barcode_labels', '_wpnonce', false ); ?>

			<div class="mipos-cat-acciones">
				<?php
				// Los campos se guardan solos al salir de ellos; el botón es para el
				// que quedó a medio escribir y para ver de un vistazo si falta algo.
				// Lo enciende el JS cuando hay cambios sin guardar.
				?>
				<button type="button" class="button button-primary mipos-cat-guardar" disabled><?php esc_html_e( 'Guardar cambios', 'mipos' ); ?></button>
				<button type="submit" class="button" id="mipos-cat-imprimir" data-accion="mipos_barcode_labels" disabled><?php esc_html_e( 'Imprimir códigos', 'mipos' ); ?></button>
			<button type="submit" class="button" id="mipos-cat-precios" data-accion="mipos_price_labels" disabled><?php esc_html_e( 'Etiquetas de precio', 'mipos' ); ?></button>
				<label class="mipos-cat-todos">
					<input type="checkbox" id="mipos-cat-marcar-todos">
					<?php esc_html_e( 'Marcar todos los de esta página', 'mipos' ); ?>
				</label>

				<?php if ( ! $mipos_modo ) : ?>
					<?php
					// Poner la misma garantía a varios: escribe los meses en la
					// columna de cada marcado y los deja pendientes. Guardar es lo
					// de siempre, así que no hace falta ni una ruta nueva.
					?>
					<span class="mipos-cat-lote">
						<label for="mipos-cat-garantia-lote"><?php esc_html_e( 'Garantía', 'mipos' ); ?></label>
						<input type="number" id="mipos-cat-garantia-lote" min="0" step="1" inputmode="numeric" placeholder="<?php esc_attr_e( 'meses', 'mipos' ); ?>">
						<button type="button" class="button" id="mipos-cat-garantia-aplicar" disabled><?php esc_html_e( 'Poner a los marcados', 'mipos' ); ?></button>
					</span>
				<?php endif; ?>
				<span class="mipos-cat-resumen" aria-live="polite"></span>
				<span class="mipos-hint"><?php esc_html_e( 'Los códigos se pegan en el producto y los lee el lector. Las etiquetas de precio son grandes y van en el borde de la repisa, para que el cliente lo lea sin preguntar.', 'mipos' ); ?></span>
			</div>

			<?php if ( ! $mipos_modo ) : ?>
				<?php
				// Subir precios a los marcados. **No guarda nada**: escribe el precio
				// nuevo en la celda de cada fila y la deja pendiente, igual que el
				// lote de garantía. El que guarda es el botón de siempre, así que la
				// vista previa es la tabla misma y se puede corregir una fila a mano
				// antes de aceptar.
				?>
				<div class="mipos-cat-lote-precios">
					<strong><?php esc_html_e( 'Subir precios a los marcados', 'mipos' ); ?></strong>

					<label for="mipos-cat-precio-modo">
						<span><?php esc_html_e( 'Cómo', 'mipos' ); ?></span>
						<select id="mipos-cat-precio-modo">
							<option value="paso"><?php esc_html_e( 'Un paso de la escalera', 'mipos' ); ?></option>
							<option value="pct"><?php esc_html_e( 'Un porcentaje', 'mipos' ); ?></option>
							<option value="monto"><?php esc_html_e( 'Un monto fijo', 'mipos' ); ?></option>
							<option value="margen"><?php esc_html_e( 'Dejarlos en el margen que quiero', 'mipos' ); ?></option>
						</select>
					</label>

					<label for="mipos-cat-precio-valor">
						<span id="mipos-cat-precio-etiqueta"><?php esc_html_e( 'Cuántos pasos', 'mipos' ); ?></span>
						<input type="number" id="mipos-cat-precio-valor" min="0" step="any" inputmode="decimal" value="1">
					</label>

					<label for="mipos-cat-precio-redondeo">
						<span><?php esc_html_e( 'Redondeo', 'mipos' ); ?></span>
						<select id="mipos-cat-precio-redondeo">
							<option value="peldano"><?php esc_html_e( 'Al peldaño (…490 / …990)', 'mipos' ); ?></option>
							<option value="noventa"><?php esc_html_e( 'Que termine en 90', 'mipos' ); ?></option>
							<option value="cien"><?php esc_html_e( 'Múltiplo de $100', 'mipos' ); ?></option>
							<option value="nada"><?php esc_html_e( 'Sin redondear', 'mipos' ); ?></option>
						</select>
					</label>

					<button type="button" class="button" id="mipos-cat-precio-aplicar" disabled><?php esc_html_e( 'Poner a los marcados', 'mipos' ); ?></button>
					<button type="button" class="button" id="mipos-cat-precio-deshacer" hidden><?php esc_html_e( 'Deshacer', 'mipos' ); ?></button>

					<span class="mipos-cat-precio-resumen" aria-live="polite"></span>

					<span class="mipos-hint">
						<?php esc_html_e( 'Nada se guarda hasta que aprietes Guardar cambios: lo que ves en la tabla es lo que va a quedar. El peldaño es el de tus propios precios —990, 1.490, 1.990, 2.490— y bajo los $1.000 se redondea al $10, para que un producto de 300 no salte a 490.', 'mipos' ); ?>
					</span>
				</div>
			<?php endif; ?>

		<?php
		// En la vista de códigos no se enseñan precio, costo, stock ni garantía,
		// así que la tira tampoco los ofrece: mandaría a ordenar por una columna
		// que no está a la vista.
		$mipos_th = $mipos_modo
			? array( 'nombre' => __( 'Producto', 'mipos' ) )
			: array(
				'nombre'   => __( 'Producto', 'mipos' ),
				'precio'   => __( 'Precio', 'mipos' ),
				'costo'    => __( 'Costo', 'mipos' ),
				'margen'   => __( 'Margen', 'mipos' ),
				'stock'    => __( 'Stock', 'mipos' ),
				'garantia' => __( 'Garantía', 'mipos' ),
			);

		// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
		echo MIPOS_Admin::sort_chips( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			array_merge( $mipos_orden, array( 'etiquetas' => $mipos_th ) )
		);
		?>

		<table class="wp-list-table widefat fixed striped mipos-cards mipos-catalogo<?php echo $mipos_modo ? ' mipos-catalogo--codigos' : ''; ?>">
			<thead>
				<tr>
					<?php
					// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
					echo MIPOS_Admin::sort_th( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						array_merge( $mipos_orden, array( 'etiqueta' => __( 'Producto', 'mipos' ), 'clave' => 'nombre' ) )
					);
					?>
					<?php if ( ! $mipos_modo ) : ?>
						<?php
						foreach ( array( 'precio', 'costo', 'margen', 'stock' ) as $mipos_clave ) {
							// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
							echo MIPOS_Admin::sort_th( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								array_merge( $mipos_orden, array( 'etiqueta' => $mipos_th[ $mipos_clave ], 'clave' => $mipos_clave, 'clase' => 'mipos-num' ) )
							);
						}
						?>
					<?php endif; ?>
					<th><?php esc_html_e( 'Código de barras', 'mipos' ); ?></th>
					<?php if ( ! $mipos_modo ) : ?>
						<?php
						// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
						echo MIPOS_Admin::sort_th( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							array_merge( $mipos_orden, array( 'etiqueta' => $mipos_th['garantia'], 'clave' => 'garantia', 'clase' => 'mipos-num' ) )
						);
						?>
					<?php endif; ?>
					<th><span class="screen-reader-text"><?php esc_html_e( 'Estado', 'mipos' ); ?></span></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $mipos_datos['rows'] as $mipos_fila ) : ?>
				<?php
				// Con oferta viva, subir el precio normal no cambia lo que se cobra:
				// WooCommerce deja `_price` en la oferta. La fila lo lleva escrito
				// para que el lote pueda contarlas y decirlo.
				$mipos_en_oferta = '' !== $mipos_fila['venta'] && '' !== $mipos_fila['precio']
					&& abs( (float) $mipos_fila['venta'] - (float) $mipos_fila['precio'] ) > 0.001;
				?>
				<tr data-id="<?php echo esc_attr( $mipos_fila['id'] ); ?>"<?php echo $mipos_en_oferta ? ' data-oferta="1"' : ''; ?>>
					<td>
						<?php
						// La casilla va DENTRO de la celda del nombre y no en una
						// columna propia: en el teléfono la primera celda es el
						// título de la tarjeta, y una columna de casillas delante
						// habría dejado la tarjeta encabezada por un cuadradito.
						?>
						<?php
						// La casilla ya no exige código de barras: además de elegir
						// qué imprimir, sirve para poner la misma garantía a varios
						// de una vez. La hoja de etiquetas sigue avisando cuáles se
						// quedaron fuera por no tener código.
						?>
						<span class="mipos-cat-fila"><input type="checkbox" name="ids[]" value="<?php echo esc_attr( $mipos_fila['id'] ); ?>" class="mipos-cat-elegir" aria-label="<?php echo esc_attr( sprintf( /* translators: nombre del producto */ __( 'Elegir %s', 'mipos' ), $mipos_fila['nombre'] ) ); ?>"><span>
							<?php if ( $mipos_fila['editar'] ) : ?>
								<a href="<?php echo esc_url( $mipos_fila['editar'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $mipos_fila['nombre'] ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $mipos_fila['nombre'] ); ?>
							<?php endif; ?>
						</span></span>
						<?php if ( $mipos_fila['sku'] ) : ?>
							<span class="mipos-hint"><?php echo esc_html( $mipos_fila['sku'] ); ?></span>
						<?php endif; ?>
						<?php if ( $mipos_fila['borrador'] ) : ?>
							<span class="mipos-tag"><?php esc_html_e( 'borrador', 'mipos' ); ?></span>
						<?php endif; ?>
					</td>

					<?php if ( ! $mipos_modo ) : ?>
						<td class="mipos-num" data-colname="<?php esc_attr_e( 'Precio', 'mipos' ); ?>">
							<input type="number" class="mipos-cat-campo" data-campo="precio" min="0" step="any" inputmode="decimal" value="<?php echo esc_attr( $mipos_fila['precio'] ); ?>">
						</td>
						<td class="mipos-num" data-colname="<?php esc_attr_e( 'Costo', 'mipos' ); ?>">
							<input type="number" class="mipos-cat-campo" data-campo="costo" min="0" step="any" inputmode="decimal" value="<?php echo esc_attr( $mipos_fila['costo'] ); ?>">
						</td>
						<td class="mipos-num" data-colname="<?php esc_attr_e( 'Margen', 'mipos' ); ?>">
							<?php
							// Sobre `venta` y no sobre `precio`: lo que deja un producto
							// es lo que se le cobra hoy, o sea el precio de oferta si la
							// tiene. Y con la misma función que la lista de productos de
							// WooCommerce, para que las dos pantallas no discrepen.
							$mipos_margen = mipos_calc_margin( $mipos_fila['venta'], $mipos_fila['costo'] );

							if ( null === $mipos_margen ) {
								echo '<span class="mipos-hint" title="' . esc_attr__( 'Sin costo anotado, o sin precio', 'mipos' ) . '">&mdash;</span>';
							} else {
								printf(
									'<span class="%1$s">%2$s%%</span>',
									esc_attr( $mipos_margen < $mipos_low ? 'mipos-margin-low' : 'mipos-margin-ok' ),
									esc_html( number_format_i18n( $mipos_margen, 1 ) )
								);
							}

							// Con oferta puesta, el margen sale de un precio que NO es el de
							// la celda de al lado: 5.990 de precio, 3.000 de costo y −50,8 %
							// de margen parece un error hasta que se dice que lo que se cobra
							// son 1.990. La celda se explica sola o no sirve.
							if ( '' !== $mipos_fila['venta'] && '' !== $mipos_fila['precio']
								&& abs( (float) $mipos_fila['venta'] - (float) $mipos_fila['precio'] ) > 0.001 ) {
								printf(
									'<span class="mipos-hint">%s</span>',
									esc_html(
										sprintf(
											/* translators: precio de oferta con que se calcula el margen */
											__( 'sobre la oferta %s', 'mipos' ),
											mipos_price_text( $mipos_fila['venta'] )
										)
									)
								);
							}
							?>
						</td>
						<td class="mipos-num" data-colname="<?php esc_attr_e( 'Stock', 'mipos' ); ?>">
							<?php if ( $mipos_fila['controla'] ) : ?>
								<input type="number" class="mipos-cat-campo" data-campo="stock" step="any" inputmode="decimal" value="<?php echo esc_attr( $mipos_fila['stock'] ); ?>">
							<?php else : ?>
								<span class="mipos-hint"><?php esc_html_e( 'sin control', 'mipos' ); ?></span>
							<?php endif; ?>
						</td>
					<?php endif; ?>

					<td data-colname="<?php esc_attr_e( 'Código de barras', 'mipos' ); ?>">
						<input
							type="text"
							class="mipos-cat-campo mipos-cat-codigo"
							data-campo="codigo"
							autocomplete="off"
							value="<?php echo esc_attr( $mipos_fila['codigo'] ); ?>"
							placeholder="<?php esc_attr_e( 'escanea o escribe', 'mipos' ); ?>"
						>
					</td>

					<?php if ( ! $mipos_modo ) : ?>
						<td class="mipos-num" data-colname="<?php esc_attr_e( 'Garantía', 'mipos' ); ?>">
							<input
								type="number"
								class="mipos-cat-campo mipos-cat-garantia"
								data-campo="garantia"
								min="0"
								step="1"
								inputmode="numeric"
								value="<?php echo esc_attr( $mipos_fila['garantia'] ? $mipos_fila['garantia'] : '' ); ?>"
								placeholder="<?php esc_attr_e( 'meses', 'mipos' ); ?>"
								aria-label="<?php echo esc_attr( sprintf( /* translators: nombre del producto */ __( 'Meses de garantía de %s', 'mipos' ), $mipos_fila['nombre'] ) ); ?>"
							>
						</td>
					<?php endif; ?>

					<td class="mipos-cat-estado"><span class="mipos-cat-marca" aria-live="polite"></span></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

			<?php
			// El mismo botón al pie: con 50 productos por página, terminar de
			// corregir abajo y tener que subir a guardar es un viaje al pedo.
			?>
			<div class="mipos-cat-acciones mipos-cat-acciones--pie">
				<button type="button" class="button button-primary mipos-cat-guardar" disabled><?php esc_html_e( 'Guardar cambios', 'mipos' ); ?></button>
				<span class="mipos-cat-resumen" aria-live="polite"></span>
			</div>
		</form>

		<?php MIPOS_Admin::pager( $mipos_datos['total'], MIPOS_Catalog::POR_PAGINA, $mipos_pagina ); ?>

	<?php endif; ?>
</div>
