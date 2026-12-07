<?php
/**
 * Listado de ventas, con la corrección de cada una a un clic.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

$mipos_range   = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : 'month';
$mipos_from    = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
$mipos_to      = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';
$mipos_period  = MIPOS_Reports::resolve_range( $mipos_range, $mipos_from, $mipos_to );
$mipos_metodo  = isset( $_GET['metodo'] ) ? sanitize_key( wp_unslash( $_GET['metodo'] ) ) : '';
$mipos_estado  = isset( $_GET['estado'] ) ? sanitize_key( wp_unslash( $_GET['estado'] ) ) : '';
$mipos_pagina  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
$mipos_abierta = isset( $_GET['editar'] ) ? absint( $_GET['editar'] ) : 0;
$mipos_devolver = isset( $_GET['devolver'] ) ? absint( $_GET['devolver'] ) : 0;
$mipos_busca    = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
// La columna y la dirección, juntas. `get_page()` valida cuál existe.
$mipos_por      = isset( $_GET['por'] ) ? sanitize_key( wp_unslash( $_GET['por'] ) ) : 'fecha_desc';
$mipos_por_p    = mipos_parse_sort( $mipos_por, MIPOS_Sales::sort_columns(), 'fecha' );
$mipos_por_col  = $mipos_por_p['columna'];
$mipos_por_dir  = $mipos_por_p['dir'];

$mipos_datos = MIPOS_Sales::get_page(
	array(
		'from'   => $mipos_period['from'],
		'to'     => $mipos_period['to'],
		'method' => $mipos_metodo,
		'status' => $mipos_estado,
		'page'   => $mipos_pagina,
		's'      => $mipos_busca,
		'por'    => $mipos_por,
	)
);

// Qué se llevó cada venta: UNA consulta para toda la página, nunca `get_items()`
// dentro del bucle, que carga las líneas con una consulta por pedido.
// Las garantías de la página, en otra consulta única: es el dato que se busca
// cuando alguien vuelve con algo malo.
$mipos_garantias = MIPOS_Order::warranties_by_order(
	array_map(
		static function ( $mipos_o ) {
			return $mipos_o->get_id();
		},
		$mipos_datos['orders']
	)
);

// Cuánto se devolvió de cada venta de la página, en UNA consulta para todas:
// preguntárselo a cada pedido cuesta una por fila.
$mipos_devueltos = MIPOS_Returns::refunded_by_order(
	array_map(
		static function ( $mipos_o ) {
			return $mipos_o->get_id();
		},
		$mipos_datos['orders']
	)
);

$mipos_destinos = MIPOS_Returns::destinations();

$mipos_productos = MIPOS_Ledger::products_by_order(
	array_map(
		static function ( $mipos_o ) {
			return $mipos_o->get_id();
		},
		$mipos_datos['orders']
	)
);

// La lista de clientes solo hace falta para el formulario de la venta que se
// esté corrigiendo. Dibujar el desplegable en las 25 filas dejaba una página de
// 297 KB — el mismo `<select>` de clientes repetido veinticinco veces — que en
// el teléfono es plata y espera de sobra.
$mipos_clientes = $mipos_abierta ? MIPOS_Customers::search( '', array( 'limit' => 500, 'orderby' => 'nombre' ) ) : array();

// Los filtros puestos, para que "Corregir" no los pierda al recargar.
$mipos_filtros = array(
	'range'  => 'custom',
	'from'   => $mipos_period['from'],
	'to'     => $mipos_period['to'],
	'metodo' => $mipos_metodo,
	'estado' => $mipos_estado,
	'paged'  => $mipos_pagina,
	's'      => $mipos_busca,
);
$mipos_metodos  = mipos_payment_methods();
$mipos_estados  = array(
	'completed'  => __( 'Pagada', 'mipos' ),
	'on-hold'    => __( 'Fiada pendiente', 'mipos' ),
	'processing' => __( 'En proceso', 'mipos' ),
	'cancelled'  => __( 'Anulada', 'mipos' ),
	'refunded'   => __( 'Devuelta', 'mipos' ),
);
?>
<div class="wrap mipos-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Ventas', 'mipos' ); ?></h1>
	<?php if ( ! MIPOS_Modal::is_modal() ) : ?>
		<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=mipos' ) ); ?>"><?php esc_html_e( 'Ir a vender', 'mipos' ); ?></a>
	<?php endif; ?>
	<hr class="wp-header-end">

	<?php MIPOS_Admin::notices(); ?>

	<p class="mipos-hint">
		<?php esc_html_e( 'Todo lo vendido, para revisar y corregir. Se puede cambiar la forma de pago, el cliente, el día y la nota, o anular la venta. Los productos y las cantidades no se tocan desde acá.', 'mipos' ); ?>
	</p>

	<div class="mipos-range">
		<?php
		foreach ( MIPOS_Reports::presets() as $mipos_key => $mipos_label ) :
			// La pastilla se lleva la búsqueda puesta. Sin esto, el camino natural
			// después de leer "hay 12 ventas con X, pero no en estas fechas" —pulsar
			// "Este año"— borraba justamente lo que se estaba buscando. Los otros
			// filtros siguen limpiándose, que es lo que estas pastillas hicieron
			// siempre.
			$mipos_pastilla = array( 'range' => $mipos_key );

			if ( '' !== $mipos_busca ) {
				$mipos_pastilla['s'] = $mipos_busca;
			}
			?>
			<a
				class="mipos-range__item <?php echo $mipos_period['key'] === $mipos_key ? 'is-active' : ''; ?>"
				href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-ventas', $mipos_pastilla ) ); ?>"
			><?php echo esc_html( $mipos_label ); ?></a>
		<?php endforeach; ?>
	</div>

	<div class="mipos-filters">
		<form method="get" class="mipos-filters__row">
			<input type="hidden" name="page" value="mipos-ventas">
			<input type="hidden" name="range" value="custom">
			<?php MIPOS_Modal::form_field(); ?>

			<label class="mipos-filters__field mipos-filters__field--wide">
				<span><?php esc_html_e( 'Buscar', 'mipos' ); ?></span>
				<input
					type="search"
					name="s"
					value="<?php echo esc_attr( $mipos_busca ); ?>"
					placeholder="<?php esc_attr_e( 'Nº de boleta, cliente o producto', 'mipos' ); ?>"
				>
			</label>

			<label class="mipos-filters__field">
				<span><?php esc_html_e( 'Desde', 'mipos' ); ?></span>
				<input type="date" name="from" value="<?php echo esc_attr( $mipos_period['from'] ); ?>">
			</label>

			<label class="mipos-filters__field">
				<span><?php esc_html_e( 'Hasta', 'mipos' ); ?></span>
				<input type="date" name="to" value="<?php echo esc_attr( $mipos_period['to'] ); ?>">
			</label>

			<label class="mipos-filters__field">
				<span><?php esc_html_e( 'Forma de pago', 'mipos' ); ?></span>
				<select name="metodo">
					<option value=""><?php esc_html_e( 'todas', 'mipos' ); ?></option>
					<?php foreach ( $mipos_metodos as $mipos_key => $mipos_label ) : ?>
						<option value="<?php echo esc_attr( $mipos_key ); ?>" <?php selected( $mipos_metodo, $mipos_key ); ?>><?php echo esc_html( $mipos_label ); ?></option>
					<?php endforeach; ?>
					<?php
					// Filtrando por Efectivo salen las pagadas **solo** en efectivo;
					// las repartidas tienen su propia entrada, porque una venta que
					// usó dos medios no es ninguno de los dos.
					?>
					<option value="<?php echo esc_attr( MIPOS_Order::MIXED ); ?>" <?php selected( $mipos_metodo, MIPOS_Order::MIXED ); ?>><?php esc_html_e( 'Repartido (dos formas)', 'mipos' ); ?></option>
				</select>
			</label>

			<label class="mipos-filters__field">
				<span><?php esc_html_e( 'Estado', 'mipos' ); ?></span>
				<select name="estado">
					<option value=""><?php esc_html_e( 'todos', 'mipos' ); ?></option>
					<?php foreach ( $mipos_estados as $mipos_key => $mipos_label ) : ?>
						<option value="<?php echo esc_attr( $mipos_key ); ?>" <?php selected( $mipos_estado, $mipos_key ); ?>><?php echo esc_html( $mipos_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>

			<div class="mipos-filters__actions">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Filtrar', 'mipos' ); ?></button>
				<a class="button" href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-ventas' ) ); ?>"><?php esc_html_e( 'Limpiar', 'mipos' ); ?></a>
			</div>
		</form>
	</div>

	<?php if ( empty( $mipos_datos['orders'] ) ) : ?>
		<div class="mipos-panel">
			<?php if ( '' !== $mipos_busca && ! empty( $mipos_datos['otras_fechas'] ) ) : ?>
				<?php
				// El caso de todos los días: se busca algo de hace meses con el
				// filtro puesto en "este mes". En vez de decir "no hay" —que sería
				// mentira— se dice dónde están y se ofrece el camino.
				?>
				<p class="mipos-empty">
					<?php
					printf(
						/* translators: 1: cuántas ventas calzan, 2: lo que se buscó */
						esc_html( _n( 'Hay %1$d venta con "%2$s", pero no en estas fechas.', 'Hay %1$d ventas con "%2$s", pero no en estas fechas.', (int) $mipos_datos['otras_fechas'], 'mipos' ) ),
						(int) $mipos_datos['otras_fechas'],
						esc_html( $mipos_busca )
					);
					?>
					<a href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-ventas', array( 'range' => 'custom', 'from' => '2000-01-01', 'to' => wp_date( 'Y-m-d' ), 's' => $mipos_busca ) ) ); ?>">
						<?php esc_html_e( 'Buscar en todo el historial', 'mipos' ); ?>
					</a>
				</p>
			<?php elseif ( '' !== $mipos_busca ) : ?>
				<p class="mipos-empty">
					<?php
					printf(
						/* translators: lo que se buscó */
						esc_html__( 'Ninguna venta calza con "%s". Se busca por número de boleta, por cliente y por el nombre del producto.', 'mipos' ),
						esc_html( $mipos_busca )
					);
					?>
				</p>
			<?php else : ?>
				<p class="mipos-empty"><?php esc_html_e( 'No hay ventas con estos filtros.', 'mipos' ); ?></p>
			<?php endif; ?>
		</div>
	<?php else : ?>

		<p class="mipos-hint">
			<?php
			printf(
				/* translators: 1: shown count, 2: total count */
				esc_html__( 'Mostrando %1$d de %2$d ventas.', 'mipos' ),
				count( $mipos_datos['orders'] ),
				(int) $mipos_datos['total']
			);
			?>
		</p>

		<?php
		// Solo dos columnas ordenan, y las otras cinco se quedan como están: un
		// encabezado que parece un botón y ordena "más o menos" es peor que uno
		// que no lo parece.
		$mipos_th_orden = array(
			'orden'    => $mipos_por_col,
			'dir'      => $mipos_por_dir,
			'columnas' => MIPOS_Sales::sort_columns(),
			'arg'      => 'por',
			'arg_pag'  => 'paged',
		);

		// En el teléfono la tabla son tarjetas y el `<thead>` no se dibuja.
		// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
		echo MIPOS_Admin::sort_chips( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			array_merge(
				$mipos_th_orden,
				array(
					'etiquetas' => array(
						'fecha' => __( 'Fecha', 'mipos' ),
						'total' => __( 'Total', 'mipos' ),
					),
				)
			)
		);
		?>

		<table class="wp-list-table widefat fixed striped mipos-cards mipos-sales-table">
			<thead>
				<tr>
					<?php
					// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
					echo MIPOS_Admin::sort_th( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						array_merge( $mipos_th_orden, array( 'etiqueta' => __( 'Venta', 'mipos' ), 'clave' => 'fecha' ) )
					);
					?>
					<th><?php esc_html_e( 'Cliente', 'mipos' ); ?></th>
					<th><?php esc_html_e( 'Productos', 'mipos' ); ?></th>
					<th><?php esc_html_e( 'Forma de pago', 'mipos' ); ?></th>
					<th><?php esc_html_e( 'Estado', 'mipos' ); ?></th>
					<?php
					// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
					echo MIPOS_Admin::sort_th( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						array_merge( $mipos_th_orden, array( 'etiqueta' => __( 'Total', 'mipos' ), 'clave' => 'total' ) )
					);
					?>
					<th><span class="screen-reader-text"><?php esc_html_e( 'Acciones', 'mipos' ); ?></span></th>
				</tr>
			</thead>
			<tbody>
			<?php
			foreach ( $mipos_datos['orders'] as $mipos_order ) :
				$mipos_oid      = (int) $mipos_order->get_id();
				$mipos_fecha    = $mipos_order->get_date_created();
				$mipos_editable = MIPOS_Sales::is_editable( $mipos_order );
				$mipos_devuelto = isset( $mipos_devueltos[ $mipos_oid ] ) ? (float) $mipos_devueltos[ $mipos_oid ] : 0.0;
				// Con devoluciones, el formulario de corregir ni se abre: el enlace ya
				// no se ofrece, pero la URL sigue existiendo y es mejor explicar que
				// dejar llenarlo entero para rechazarlo al enviar.
				$mipos_trabado  = $mipos_devuelto > 0
					? MIPOS_Sales::returned_reason( $mipos_order, $mipos_devuelto )
					: MIPOS_Sales::locked_reason( $mipos_order );
				$mipos_cli_id   = (int) $mipos_order->get_meta( '_mipos_customer_id' );
				$mipos_metodo_a = str_replace( 'mipos_', '', $mipos_order->get_payment_method() );
				$mipos_nombre   = trim( $mipos_order->get_billing_first_name() . ' ' . $mipos_order->get_billing_last_name() );
				?>
				<tr id="venta-<?php echo esc_attr( $mipos_oid ); ?>">
					<td>
						<strong>#<?php echo esc_html( $mipos_order->get_order_number() ); ?></strong>
						<span class="mipos-hint"><?php echo esc_html( $mipos_fecha ? $mipos_fecha->date_i18n( 'd/m/Y H:i' ) : '' ); ?></span>
					</td>
					<td data-colname="<?php esc_attr_e( 'Cliente', 'mipos' ); ?>">
						<?php echo esc_html( $mipos_nombre ? $mipos_nombre : __( 'Sin cliente', 'mipos' ) ); ?>
					</td>
					<td data-colname="<?php esc_attr_e( 'Productos', 'mipos' ); ?>">
						<?php echo esc_html( isset( $mipos_productos[ $mipos_oid ] ) ? $mipos_productos[ $mipos_oid ] : '—' ); ?>

						<?php if ( ! empty( $mipos_garantias[ $mipos_oid ] ) ) : ?>
							<?php foreach ( $mipos_garantias[ $mipos_oid ] as $mipos_gar ) : ?>
								<?php
								$mipos_desde = $mipos_fecha ? $mipos_fecha->date( 'Y-m-d' ) : '';
								$mipos_hasta = mipos_warranty_until( $mipos_desde, $mipos_gar['meses'] );
								$mipos_viva  = $mipos_hasta && $mipos_hasta >= wp_date( 'Y-m-d' );
								?>
								<span class="mipos-hint mipos-garantia <?php echo $mipos_viva ? 'is-viva' : ''; ?>">
									<?php
									printf(
										$mipos_viva
											/* translators: 1: producto, 2: fecha hasta la que cubre */
											? esc_html__( 'Garantía de %1$s: vigente hasta el %2$s', 'mipos' )
											/* translators: 1: producto, 2: fecha en que venció */
											: esc_html__( 'Garantía de %1$s: venció el %2$s', 'mipos' ),
										esc_html( $mipos_gar['nombre'] ),
										esc_html( $mipos_hasta ? mysql2date( 'd/m/Y', $mipos_hasta ) : '' )
									);
									?>
								</span>
							<?php endforeach; ?>
						<?php endif; ?>
					</td>
					<td data-colname="<?php esc_attr_e( 'Forma de pago', 'mipos' ); ?>">
						<?php echo esc_html( $mipos_order->get_payment_method_title() ); ?>
					</td>
					<td data-colname="<?php esc_attr_e( 'Estado', 'mipos' ); ?>">
						<?php
						// Con las palabras del negocio y no las de WooCommerce: un
						// fiado pendiente ahí dice "En espera", que no significa
						// nada en el mostrador. Si aparece un estado que no está
						// en la lista, manda el nombre de WooCommerce.
						$mipos_est = $mipos_order->get_status();
						echo esc_html( isset( $mipos_estados[ $mipos_est ] ) ? $mipos_estados[ $mipos_est ] : wc_get_order_status_name( $mipos_est ) );
						?>

						<?php if ( $mipos_devuelto > 0 ) : ?>
							<?php
							// Un fiado devuelto entero queda "Pagada" porque el cliente ya no lo
							// debe —lo contrario lo dejaría contando como deuda para siempre— pero
							// leído solo miente por omisión: no lo pagó, lo devolvió.
							?>
							<span class="mipos-hint">
								<?php
								echo esc_html(
									$mipos_devuelto >= (float) $mipos_order->get_total() - 0.5
										? __( 'devuelta entera', 'mipos' )
										: __( 'con devolución', 'mipos' )
								);
								?>
							</span>
						<?php endif; ?>
					</td>
					<td data-colname="<?php esc_attr_e( 'Total', 'mipos' ); ?>">
						<?php echo esc_html( mipos_price_text( $mipos_order->get_total() ) ); ?>
						<?php if ( $mipos_devuelto > 0 ) : ?>
							<span class="mipos-hint mipos-devuelto">
								<?php
								printf(
									/* translators: cuánto se devolvió de esta venta */
									esc_html__( 'Devuelto: %s', 'mipos' ),
									esc_html( mipos_price_text( $mipos_devuelto ) )
								);
								?>
							</span>
						<?php endif; ?>
					</td>
					<td>
						<span class="mipos-acciones">
							<?php
							// La boleta, en las dos formas y para cualquier venta, anulada
							// incluida: el documento estampa que lo está.
							//
							// "Ver" la abre SIN diálogo de impresión (`auto=0`), porque mirar
							// una venta vieja no es querer imprimirla. "Imprimir" lo fuerza
							// (`auto=1`): `sales.js` la carga en un marco escondido, y ese
							// camino depende de que el documento se imprima solo. Sin JS el
							// enlace sigue sirviendo — abre la boleta y ella se imprime.
							?>
							<a
								class="button button-small"
								href="<?php echo esc_url( MIPOS_Receipt::url( $mipos_oid, array( 'auto' => 0 ) ) ); ?>"
								target="_blank"
								rel="noopener"
							><?php esc_html_e( 'Ver boleta', 'mipos' ); ?></a>

							<a
								class="button button-small"
								href="<?php echo esc_url( MIPOS_Receipt::url( $mipos_oid, array( 'auto' => 1 ) ) ); ?>"
								target="_blank"
								rel="noopener"
								data-mipos-print
							><?php esc_html_e( 'Imprimir', 'mipos' ); ?></a>

							<?php if ( ! $mipos_editable ) : ?>
								<a class="button button-small" href="<?php echo esc_url( $mipos_order->get_edit_order_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Ver en WooCommerce', 'mipos' ); ?></a>
							<?php elseif ( $mipos_abierta !== $mipos_oid ) : ?>
								<?php
								// Una venta con devoluciones no se corrige ni se anula desde acá: eso
								// desharía lo que la devolución ya hizo. Al pulsar se explica, y acá
								// directamente no se ofrece.
								?>
								<?php if ( $mipos_devuelto <= 0 ) : ?>
									<a class="button button-small" href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-ventas', array_merge( $mipos_filtros, array( 'editar' => $mipos_oid ) ) ) . '#venta-' . $mipos_oid ); ?>"><?php esc_html_e( 'Corregir', 'mipos' ); ?></a>
								<?php endif; ?>
							<?php else : ?>
								<a class="button button-small" href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-ventas', $mipos_filtros ) . '#venta-' . $mipos_oid ); ?>"><?php esc_html_e( 'Cerrar', 'mipos' ); ?></a>
							<?php endif; ?>

							<?php if ( $mipos_editable ) : ?>
								<?php if ( $mipos_devolver !== $mipos_oid ) : ?>
									<a class="button button-small" href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-ventas', array_merge( $mipos_filtros, array( 'devolver' => $mipos_oid ) ) ) . '#venta-' . $mipos_oid ); ?>"><?php esc_html_e( 'Devolver', 'mipos' ); ?></a>
								<?php else : ?>
									<a class="button button-small" href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-ventas', $mipos_filtros ) . '#venta-' . $mipos_oid ); ?>"><?php esc_html_e( 'Cerrar devolución', 'mipos' ); ?></a>
								<?php endif; ?>
								<?php
								// Devolver y cambiar no son lo mismo y por eso son dos
								// botones: devolver termina acá y saca plata del cajón;
								// cambiar sigue en Vender, que es donde está el carrito
								// con lo que se lleva a cambio.
								?>
								<?php
								// `data-mipos-salir` para que, si algún día se llega a
								// Ventas dentro de la ventana emergente, el POS se abra
								// en la pantalla entera y no dentro del recuadro. Es lo
								// mismo que resolvió la decisión 16 para "Editar" de
								// Cotizaciones; los otros botones de esta fila usan
								// `MIPOS_Modal::url()` y este no puede, porque va al POS.
								?>
								<a class="button button-small" data-mipos-salir href="<?php echo esc_url( admin_url( 'admin.php?page=mipos&cambio=' . $mipos_oid ) ); ?>"><?php esc_html_e( 'Cambiar', 'mipos' ); ?></a>
							<?php endif; ?>
						</span>
					</td>
				</tr>
				<?php if ( $mipos_editable && $mipos_abierta === $mipos_oid ) : ?>
				<tr class="mipos-sale-edit">
					<td colspan="7">
						<?php if ( $mipos_trabado ) : ?>
							<p class="mipos-hint"><?php echo esc_html( $mipos_trabado ); ?></p>
						<?php else : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mipos-sale-form">
									<input type="hidden" name="action" value="mipos_edit_sale">
									<input type="hidden" name="order_id" value="<?php echo esc_attr( $mipos_oid ); ?>">
									<?php wp_nonce_field( 'mipos_edit_sale_' . $mipos_oid ); ?>
									<?php MIPOS_Modal::form_field(); ?>

									<div class="mipos-field-row">
										<div class="mipos-field">
											<label for="mipos-metodo-<?php echo esc_attr( $mipos_oid ); ?>"><?php esc_html_e( 'Forma de pago', 'mipos' ); ?></label>
											<select id="mipos-metodo-<?php echo esc_attr( $mipos_oid ); ?>" name="method">
												<?php if ( MIPOS_Order::is_mixed( $mipos_order ) ) : ?>
													<?php
													// **Sin esto, corregirle la fecha la convertía en venta al
													// contado.** `mixto` no está entre las formas elegibles, así
													// que ninguna opción coincidía y el navegador dejaba marcada
													// la primera. Elegir otra sigue deshaciendo el reparto, pero
													// ahora hay que ir a buscarla.
													?>
													<option value="<?php echo esc_attr( MIPOS_Order::MIXED ); ?>" selected><?php echo esc_html( $mipos_order->get_payment_method_title() ); ?></option>
												<?php endif; ?>
												<?php foreach ( $mipos_metodos as $mipos_key => $mipos_label ) : ?>
													<option value="<?php echo esc_attr( $mipos_key ); ?>" <?php selected( $mipos_metodo_a, $mipos_key ); ?>><?php echo esc_html( $mipos_label ); ?></option>
												<?php endforeach; ?>
											</select>
										</div>

										<div class="mipos-field">
											<label for="mipos-cliente-<?php echo esc_attr( $mipos_oid ); ?>"><?php esc_html_e( 'Cliente', 'mipos' ); ?></label>
											<select id="mipos-cliente-<?php echo esc_attr( $mipos_oid ); ?>" name="customer_id">
												<option value="0"><?php esc_html_e( 'Sin cliente', 'mipos' ); ?></option>
												<?php foreach ( $mipos_clientes as $mipos_c ) : ?>
													<option value="<?php echo esc_attr( (int) $mipos_c->id ); ?>" <?php selected( $mipos_cli_id, (int) $mipos_c->id ); ?>><?php echo esc_html( $mipos_c->name ); ?></option>
												<?php endforeach; ?>
											</select>
										</div>
									</div>

									<div class="mipos-field-row">
										<div class="mipos-field">
											<label for="mipos-fecha-<?php echo esc_attr( $mipos_oid ); ?>"><?php esc_html_e( 'Día de la venta', 'mipos' ); ?></label>
											<input
												type="date"
												id="mipos-fecha-<?php echo esc_attr( $mipos_oid ); ?>"
												name="date"
												max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>"
												value="<?php echo esc_attr( $mipos_fecha ? $mipos_fecha->date_i18n( 'Y-m-d' ) : wp_date( 'Y-m-d' ) ); ?>"
											>
										</div>

										<div class="mipos-field">
											<label for="mipos-nota-<?php echo esc_attr( $mipos_oid ); ?>"><?php esc_html_e( 'Nota', 'mipos' ); ?></label>
											<input type="text" id="mipos-nota-<?php echo esc_attr( $mipos_oid ); ?>" name="note" value="<?php echo esc_attr( $mipos_order->get_customer_note() ); ?>">
										</div>
									</div>

									<p class="mipos-hint">
										<?php esc_html_e( 'Cambiar la forma de pago cambia el corte de caja de ese día. Pasarla a fiado le suma la deuda al cliente con la fecha de la venta.', 'mipos' ); ?>
									</p>

									<button type="submit" class="button button-primary"><?php esc_html_e( 'Guardar cambios', 'mipos' ); ?></button>

									<a
										class="mipos-delete"
										href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mipos_void_sale&id=' . $mipos_oid . ( MIPOS_Modal::is_modal() ? '&mipos_modal=1' : '' ) ), 'mipos_void_sale_' . $mipos_oid ) ); ?>"
										onclick="return confirm('<?php echo esc_js( __( '¿Anular esta venta? El stock vuelve a bodega y deja de contar en los reportes.', 'mipos' ) ); ?>');"
									><?php esc_html_e( 'Anular la venta', 'mipos' ); ?></a>
								</form>
						<?php endif; ?>
					</td>
				</tr>
				<?php endif; ?>

				<?php if ( $mipos_editable && $mipos_devolver === $mipos_oid ) : ?>
				<tr class="mipos-sale-edit">
					<td colspan="7">
						<?php
						// Todo lo caro de esta caja se calcula SOLO cuando está abierta: hay
						// una fila abierta como mucho, así que no cuesta en las otras 24.
						$mipos_dev_lineas = MIPOS_Returns::lines_left( $mipos_order );
						$mipos_dev_factor = MIPOS_Returns::discount_factor( $mipos_order );
						$mipos_dev_hechas = $mipos_order->get_refunds();
						$mipos_dev_saldo  = $mipos_cli_id ? MIPOS_Customers::balance( $mipos_cli_id ) : 0.0;
						$mipos_dev_quedan = 0.0;

						foreach ( $mipos_dev_lineas as $mipos_l ) {
							$mipos_dev_quedan += $mipos_l['quedan'];
						}
						?>

						<h3 class="mipos-dev__titulo">
							<?php
							printf(
								/* translators: número de la venta */
								esc_html__( 'Devolver de la venta #%s', 'mipos' ),
								esc_html( $mipos_order->get_order_number() )
							);
							?>
						</h3>

						<?php if ( $mipos_dev_hechas ) : ?>
							<ul class="mipos-dev__hechas">
								<?php foreach ( $mipos_dev_hechas as $mipos_hecha ) : ?>
									<?php
									$mipos_h_dia     = $mipos_hecha->get_date_created();
									$mipos_h_destino = (string) $mipos_hecha->get_meta( '_mipos_return_destino' );
									?>
									<li>
										<span><?php echo esc_html( $mipos_h_dia ? $mipos_h_dia->date_i18n( 'd/m/Y' ) : '' ); ?></span>
										<strong><?php echo esc_html( mipos_price_text( $mipos_hecha->get_amount() ) ); ?></strong>
										<span class="mipos-hint">
											<?php echo esc_html( isset( $mipos_destinos[ $mipos_h_destino ] ) ? $mipos_destinos[ $mipos_h_destino ] : __( 'sin anotar', 'mipos' ) ); ?>
											<?php if ( 'merma' === $mipos_hecha->get_meta( '_mipos_return_stock' ) ) : ?>
												· <?php esc_html_e( 'fue a merma', 'mipos' ); ?>
											<?php endif; ?>
										</span>
									</li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>

						<?php if ( $mipos_dev_quedan <= 0 ) : ?>
							<p class="mipos-empty"><?php esc_html_e( 'De esta venta ya se devolvió todo.', 'mipos' ); ?></p>
						<?php else : ?>
							<form
								method="post"
								action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
								class="mipos-sale-form mipos-dev"
								data-mipos-dev
								data-factor="<?php echo esc_attr( $mipos_dev_factor ); ?>"
							>
								<input type="hidden" name="action" value="mipos_return">
								<input type="hidden" name="order_id" value="<?php echo esc_attr( $mipos_oid ); ?>">
								<?php wp_nonce_field( 'mipos_return_' . $mipos_oid ); ?>
								<?php MIPOS_Modal::form_field(); ?>

								<table class="mipos-dev__lineas">
									<thead>
										<tr>
											<th><?php esc_html_e( 'Producto', 'mipos' ); ?></th>
											<th class="mipos-num"><?php esc_html_e( 'Vendidas', 'mipos' ); ?></th>
											<th class="mipos-num"><?php esc_html_e( 'Ya devueltas', 'mipos' ); ?></th>
											<th class="mipos-num"><?php esc_html_e( 'Precio', 'mipos' ); ?></th>
											<th class="mipos-num"><?php esc_html_e( 'Trae de vuelta', 'mipos' ); ?></th>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( $mipos_dev_lineas as $mipos_item_id => $mipos_l ) : ?>
											<tr>
												<td><?php echo esc_html( $mipos_l['nombre'] ); ?></td>
												<?php
												// `data-colname` en todas: esta tabla vive DENTRO de una
												// `.mipos-cards`, y en el teléfono esa clase esconde el `thead`
												// —el de la tabla de fuera y el de esta— y saca la etiqueta de
												// este atributo. Sin él quedaban cuatro números sueltos, sin
												// decir cuál era cuál.
												?>
												<td class="mipos-num" data-colname="<?php esc_attr_e( 'Vendidas', 'mipos' ); ?>"><?php echo esc_html( wc_stock_amount( $mipos_l['vendidas'] ) ); ?></td>
												<td class="mipos-num" data-colname="<?php esc_attr_e( 'Ya devueltas', 'mipos' ); ?>"><?php echo $mipos_l['devueltas'] > 0 ? esc_html( wc_stock_amount( $mipos_l['devueltas'] ) ) : '—'; ?></td>
												<td class="mipos-num" data-colname="<?php esc_attr_e( 'Precio', 'mipos' ); ?>"><?php echo esc_html( mipos_price_text( $mipos_l['precio'] ) ); ?></td>
												<td class="mipos-num" data-colname="<?php esc_attr_e( 'Trae de vuelta', 'mipos' ); ?>">
													<?php if ( $mipos_l['quedan'] > 0 ) : ?>
														<input
															type="number"
															name="cantidad[<?php echo esc_attr( $mipos_item_id ); ?>]"
															min="0"
															max="<?php echo esc_attr( $mipos_l['quedan'] ); ?>"
															step="any"
															inputmode="decimal"
															placeholder="0"
															data-precio="<?php echo esc_attr( $mipos_l['precio'] ); ?>"
														>
													<?php else : ?>
														<span class="mipos-hint"><?php esc_html_e( 'ya devuelta', 'mipos' ); ?></span>
													<?php endif; ?>
												</td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>

								<p class="mipos-dev__total">
									<span><?php esc_html_e( 'Le devuelves', 'mipos' ); ?></span>
									<strong data-mipos-dev-total>—</strong>
								</p>

								<?php if ( $mipos_dev_factor < 1 ) : ?>
									<p class="mipos-hint">
										<?php
										printf(
											/* translators: porcentaje del descuento de la venta */
											esc_html__( 'Esta venta llevó descuento: se devuelve lo que el cliente pagó de verdad, o sea un %s%% menos que el precio de lista.', 'mipos' ),
											esc_html( number_format_i18n( ( 1 - $mipos_dev_factor ) * 100, 1 ) )
										);
										?>
									</p>
								<?php endif; ?>

								<div class="mipos-field-row">
									<div class="mipos-field">
										<span class="mipos-label"><?php esc_html_e( '¿Qué hago con la mercadería?', 'mipos' ); ?></span>
										<div class="mipos-methods">
											<label class="mipos-method">
												<input type="radio" name="stock" value="vuelve" checked>
												<span><?php esc_html_e( 'Vuelve a la repisa', 'mipos' ); ?></span>
											</label>
											<label class="mipos-method">
												<input type="radio" name="stock" value="merma">
												<span><?php esc_html_e( 'No sirve: se pierde', 'mipos' ); ?></span>
											</label>
										</div>
										<p class="mipos-hint"><?php esc_html_e( 'Si no sirve, el stock no sube y se anota como merma por lo que te costó.', 'mipos' ); ?></p>
									</div>

									<div class="mipos-field">
										<span class="mipos-label"><?php esc_html_e( '¿Cómo le devuelves la plata?', 'mipos' ); ?></span>
										<div class="mipos-methods">
											<?php foreach ( $mipos_destinos as $mipos_d_key => $mipos_d_label ) : ?>
												<?php $mipos_d_no = ( 'cuenta' === $mipos_d_key && $mipos_dev_saldo <= 0 ); ?>
												<label class="mipos-method">
													<input
														type="radio"
														name="destino"
														value="<?php echo esc_attr( $mipos_d_key ); ?>"
														<?php checked( 'cash', $mipos_d_key ); ?>
														<?php disabled( $mipos_d_no ); ?>
													>
													<span><?php echo esc_html( $mipos_d_label ); ?></span>
												</label>
											<?php endforeach; ?>
										</div>
										<p class="mipos-hint">
											<?php if ( $mipos_dev_saldo > 0 ) : ?>
												<?php
												printf(
													/* translators: lo que debe el cliente */
													esc_html__( 'Este cliente debe %s: rebajarle la cuenta es una opción.', 'mipos' ),
													esc_html( mipos_price_text( $mipos_dev_saldo ) )
												);
												?>
											<?php else : ?>
												<?php esc_html_e( 'Rebajar la cuenta solo sirve si el cliente debe algo.', 'mipos' ); ?>
											<?php endif; ?>
										</p>
									</div>
								</div>

								<div class="mipos-field-row">
									<div class="mipos-field">
										<label for="mipos-dev-fecha-<?php echo esc_attr( $mipos_oid ); ?>"><?php esc_html_e( 'Día de la devolución', 'mipos' ); ?></label>
										<?php
										// Como el abono y el préstamo: lo que se anota al día
										// siguiente tiene que caer el día en que pasó, o el corte
										// de esa jornada no cuadra.
										?>
										<input
											type="date"
											id="mipos-dev-fecha-<?php echo esc_attr( $mipos_oid ); ?>"
											name="fecha"
											max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>"
											value="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>"
										>
									</div>

									<div class="mipos-field">
										<label for="mipos-dev-nota-<?php echo esc_attr( $mipos_oid ); ?>"><?php esc_html_e( 'Nota (opcional)', 'mipos' ); ?></label>
										<input type="text" id="mipos-dev-nota-<?php echo esc_attr( $mipos_oid ); ?>" name="nota" placeholder="<?php esc_attr_e( 'Ej: venía fallado', 'mipos' ); ?>">
									</div>
								</div>

								<p class="mipos-hint">
									<?php esc_html_e( 'La venta no se toca: queda como está y la devolución resta el día en que la registras. Después de devolver, esta venta ya no se puede corregir ni anular desde acá.', 'mipos' ); ?>
								</p>

								<button type="submit" class="button button-primary"><?php esc_html_e( 'Registrar la devolución', 'mipos' ); ?></button>
							</form>
						<?php endif; ?>
					</td>
				</tr>
				<?php endif; ?>
			<?php endforeach; ?>
			</tbody>
		</table>

		<?php MIPOS_Admin::pager( $mipos_datos['total'], MIPOS_Sales::POR_PAGINA, $mipos_pagina ); ?>

	<?php endif; ?>
</div>
