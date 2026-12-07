<?php
/**
 * Pantalla de reportes.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

// Siete días y no treinta: la pantalla se abre para mirar cómo va hoy o cómo va
// la semana, y el mes se elige cuando se quiere el mes. Cambiarlo es esta línea.
$mipos_range  = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : '7';
$mipos_from   = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
$mipos_to     = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';
$mipos_period = MIPOS_Reports::resolve_range( $mipos_range, $mipos_from, $mipos_to );
$mipos_data   = MIPOS_Reports::get_data( $mipos_period['from'], $mipos_period['to'] );
// El margen se calcula acá para poder ordenar por él, con la misma cuenta que
// dibuja la celda. Y se ordena la lista ENTERA antes de cortar ocho: cortar
// primero daría los ocho de más ganancia puestos de otra manera, no los ocho que
// más se vendieron.
$mipos_top_por  = isset( $_GET['top_por'] ) ? sanitize_key( wp_unslash( $_GET['top_por'] ) ) : 'profit_desc';
$mipos_top_cols = array(
	'name'   => 'asc',
	'units'  => 'desc',
	'sales'  => 'desc',
	'cost'   => 'desc',
	'profit' => 'desc',
	'margen' => 'desc',
);
$mipos_top_part = mipos_parse_sort( $mipos_top_por, $mipos_top_cols, 'profit' );
$mipos_top_ord  = $mipos_top_part['columna'];
$mipos_top_dir  = $mipos_top_part['dir'];
$mipos_todos    = $mipos_data['products'];

foreach ( $mipos_todos as $mipos_k => $mipos_p ) {
	$mipos_todos[ $mipos_k ]['margen'] = $mipos_p['sales'] > 0 ? ( $mipos_p['profit'] / $mipos_p['sales'] ) * 100 : 0;
}

$mipos_top    = array_slice(
	mipos_sort_rows( $mipos_todos, $mipos_top_ord, $mipos_top_dir, array( 'name' => 'asc' ) ),
	0,
	8,
	true
);
$mipos_colors = MIPOS_Charts::palette();
// Solo los gastos propios: los importados de otro sistema se excluyen porque
// sus ventas no son pedidos de WooCommerce y restarlos daría pérdidas falsas.
$mipos_gastos = MIPOS_Expenses::totals( $mipos_period['from'], $mipos_period['to'], true );
$mipos_neto   = $mipos_data['profit'] - $mipos_gastos['operating'];

// Lo vendido, tramo a tramo, repartido en lo que se fue y lo que quedó.
//
// El grano es el del gráfico principal **salvo cuando va por horas**: un gasto
// lleva fecha y no hora, y repartirlo dentro del día sería inventar. Con un solo
// día el panel enseña las tres cifras escritas en vez de una barra sola.
$mipos_gastos_dia = MIPOS_Expenses::by_day( $mipos_period['from'], $mipos_period['to'] );
$mipos_flujo      = array();

if ( 'hour' !== $mipos_data['grain'] ) {
	foreach ( $mipos_data['series'] as $mipos_clave => $mipos_tramo ) {
		$mipos_flujo[ $mipos_clave ] = array(
			'label'    => $mipos_tramo['label'],
			'title'    => $mipos_tramo['title'],
			// El alto de la barra es lo VENDIDO, no lo cobrado: este panel cuenta
			// la utilidad, no la caja. Son las dos preguntas de la decisión 49 y
			// por eso el globito no dice "entradas".
			'ingresos' => (float) $mipos_tramo['sales'],
			'gastos'   => (float) $mipos_tramo['cost'],
			'utilidad' => 0.0,
		);
	}

	foreach ( $mipos_gastos_dia as $mipos_dia => $mipos_montos ) {
		$mipos_bucket = MIPOS_Reports::series_key( new DateTimeImmutable( $mipos_dia, wp_timezone() ), $mipos_data['grain'] );

		if ( isset( $mipos_flujo[ $mipos_bucket['key'] ] ) ) {
			$mipos_flujo[ $mipos_bucket['key'] ]['gastos'] += $mipos_montos['operating'];
		}
	}

	foreach ( $mipos_flujo as $mipos_clave => $mipos_tramo ) {
		$mipos_flujo[ $mipos_clave ]['utilidad'] = $mipos_tramo['ingresos'] - $mipos_tramo['gastos'];
		$mipos_flujo[ $mipos_clave ]['tooltip']  = sprintf(
			/* translators: 1: tramo, 2: vendido, 3: costo y gastos, 4: utilidad */
			__( '%1$s — Vendido %2$s · Costo y gastos %3$s · Utilidad %4$s', 'mipos' ),
			$mipos_tramo['title'],
			mipos_price_text( $mipos_tramo['ingresos'] ),
			mipos_price_text( $mipos_tramo['gastos'] ),
			mipos_price_text( $mipos_tramo['ingresos'] - $mipos_tramo['gastos'] )
		);
	}
}

// El período anterior, para decir si se va mejor o peor. Cuesta una segunda
// pasada de `get_data()`, pero cae sobre la caché ya caliente de la primera
// —los productos y las categorías ya están cargados— así que sale por una
// fracción: medido, 22 consultas contra las 94 de la primera.
$mipos_prev        = MIPOS_Reports::previous_range( $mipos_period['from'], $mipos_period['to'], $mipos_period['key'] );
$mipos_antes       = MIPOS_Reports::get_data( $mipos_prev['from'], $mipos_prev['to'] );
$mipos_gastos_ant  = MIPOS_Expenses::totals( $mipos_prev['from'], $mipos_prev['to'], true );
$mipos_neto_antes  = $mipos_antes['profit'] - $mipos_gastos_ant['operating'];

// Las cuatro variaciones se arman ANTES de dibujar, para saber si hay alguna: con
// los dos períodos en cero no sale ninguna, y la línea que explica contra qué se
// compara quedaba sola, hablando de algo que no está en pantalla.
//
// Son estas cuatro y no las demás a propósito: son las del resultado, las que
// tienen un "mejor" y un "peor" sin discusión. El costo de lo vendido y el fiado
// nuevo suben cuando sube la venta — pintarlos de verde o de rojo sería opinar.
$mipos_deltas = array(
	'ventas'   => MIPOS_Reports::delta_html( $mipos_data['sales'], $mipos_antes['sales'] ),
	'ganancia' => MIPOS_Reports::delta_html( $mipos_data['profit'], $mipos_antes['profit'] ),
	// La única donde subir es una mala noticia.
	'gastos'   => MIPOS_Reports::delta_html( $mipos_gastos['operating'], $mipos_gastos_ant['operating'], false ),
	'utilidad' => MIPOS_Reports::delta_html( $mipos_neto, $mipos_neto_antes ),
	'entro'    => MIPOS_Reports::delta_html( $mipos_data['income'], $mipos_antes['income'] ),
);

// Las devoluciones pagadas en plata, para poder enseñar la resta entera en el pie
// de la tarjeta. La consulta ya la hizo `get_data()`; acá solo se vuelve a pedir
// el reparto por destino, que no viaja en sus datos.
$mipos_dev = MIPOS_Returns::in_range( $mipos_period['from'], $mipos_period['to'] );
$mipos_dev_plata = $mipos_dev['cash'] + $mipos_dev['otros'];

$mipos_hay_delta = '' !== implode( '', $mipos_deltas );

// La lista de los abonos del mismo período. La usan las dos tarjetas y el panel
// "Quién abonó", y siempre desde el MONTO: el que toca "$45.000 en abonos" llega
// a una lista que suma $45.000, porque las dos cifras salen de la misma
// definición (ver MIPOS_Payments).
$mipos_abonos_args = MIPOS_Payments::period_args( $mipos_period );
$mipos_abonos_url  = MIPOS_Payments::url( $mipos_abonos_args );

/**
 * Un monto que lleva a la lista de abonos. Devuelve HTML ya escapado.
 *
 * @param float $monto Monto.
 * @param array $extra Filtros de más, por ejemplo el cliente.
 * @return string
 */
$mipos_a_abonos = static function ( $monto, $extra = array() ) use ( $mipos_abonos_args ) {
	return sprintf(
		'<a href="%1$s">%2$s</a>',
		esc_url( MIPOS_Payments::url( array_merge( $mipos_abonos_args, $extra ) ) ),
		esc_html( mipos_price_text( $monto ) )
	);
};

// Lo único que dejan pasar los pies de tarjeta que llevan ese enlace.
$mipos_solo_enlace = array( 'a' => array( 'href' => true ) );

// El día del cajón: si el período es un solo día, ese; si no, hoy. El efectivo
// en caja es una foto de AHORA, igual que el fiado por cobrar — no tiene sentido
// preguntarse "cuánto había en el cajón durante agosto".
$mipos_cut_day  = ( $mipos_period['from'] === $mipos_period['to'] ) ? $mipos_period['from'] : wp_date( 'Y-m-d' );
$mipos_open_now = MIPOS_Cutoff::opening_cash( $mipos_cut_day );
$mipos_caja     = MIPOS_Cutoff::data( $mipos_cut_day, $mipos_cut_day );
?>
<div class="wrap mipos-wrap">
	<h1><?php esc_html_e( 'Reportes', 'mipos' ); ?></h1>

	<div class="mipos-range">
		<?php foreach ( MIPOS_Reports::presets() as $mipos_key => $mipos_label ) : ?>
			<a
				class="mipos-range__item <?php echo $mipos_period['key'] === $mipos_key ? 'is-active' : ''; ?>"
				href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-reportes', array( 'range' => $mipos_key ) ) ); ?>"
			><?php echo esc_html( $mipos_label ); ?></a>
		<?php endforeach; ?>

		<form method="get" class="mipos-range__custom">
			<input type="hidden" name="page" value="mipos-reportes">
			<input type="hidden" name="range" value="custom">
			<?php MIPOS_Modal::form_field(); ?>
			<label for="mipos-from"><?php esc_html_e( 'Desde', 'mipos' ); ?></label>
			<input type="date" id="mipos-from" name="from" value="<?php echo esc_attr( $mipos_period['from'] ); ?>">
			<label for="mipos-to"><?php esc_html_e( 'Hasta', 'mipos' ); ?></label>
			<input type="date" id="mipos-to" name="to" value="<?php echo esc_attr( $mipos_period['to'] ); ?>">
			<button type="submit" class="button"><?php esc_html_e( 'Ver', 'mipos' ); ?></button>
		</form>
	</div>

	<?php
	// Los documentos van en su propia fila. Antes colgaban del mismo renglón
	// que los filtros, y en el teléfono —donde cada uno se lleva el ancho
	// completo— eso era una torre de controles antes del primer número.
	//
	// El resumen es del MES del período elegido: si estás mirando "este mes",
	// te da este mes; si elegiste un rango de agosto, te da agosto.
	$mipos_mes = substr( $mipos_period['from'], 0, 7 );
	?>
	<div class="mipos-docs">
		<a class="button" href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-productos' ) ); ?>"><?php esc_html_e( 'Productos vendidos', 'mipos' ); ?></a>

		<a
			class="button"
			href="<?php echo esc_url( MIPOS_Month_Doc::url( $mipos_mes ) ); ?>"
			target="_blank"
			rel="noopener"
		>
			<?php
			printf(
				/* translators: mes del resumen */
				esc_html__( 'Resumen de %s', 'mipos' ),
				esc_html( mysql2date( 'F', $mipos_mes . '-01' ) )
			);
			?>
		</a>

		<?php
		// El detalle del mismo mes, venta por venta, para abrirlo en una
		// planilla. El resumen de al lado es de totales y es para mirarlo.
		?>
		<a class="button" href="<?php echo esc_url( MIPOS_Sales::csv_url( $mipos_mes ) ); ?>">
			<?php
			printf(
				/* translators: mes de la planilla */
				esc_html__( 'Planilla de %s (CSV)', 'mipos' ),
				esc_html( mysql2date( 'F', $mipos_mes . '-01' ) )
			);
			?>
		</a>

		<a
			class="button button-primary"
			href="<?php echo esc_url( MIPOS_Cutoff::url( $mipos_cut_day, $mipos_cut_day ) ); ?>"
			target="_blank"
			rel="noopener"
		><?php echo $mipos_cut_day === wp_date( 'Y-m-d' ) ? esc_html__( 'Corte del día', 'mipos' ) : esc_html__( 'Corte de ese día', 'mipos' ); ?></a>

		<?php if ( $mipos_period['from'] !== wp_date( 'Y-m-d' ) || $mipos_period['to'] !== wp_date( 'Y-m-d' ) ) : ?>
			<a
				class="button"
				href="<?php echo esc_url( MIPOS_Cutoff::url( $mipos_period['from'], $mipos_period['to'] ) ); ?>"
				target="_blank"
				rel="noopener"
			><?php esc_html_e( 'Corte del período', 'mipos' ); ?></a>
		<?php endif; ?>
	</div>

	<p class="mipos-hint">
		<?php
		printf(
			/* translators: 1: start date, 2: end date */
			esc_html__( 'Período: %1$s a %2$s. Incluye ventas del POS y de la tienda online (pedidos completados, en proceso y fiados).', 'mipos' ),
			esc_html( mysql2date( 'd/m/Y', $mipos_period['from'] ) ),
			esc_html( mysql2date( 'd/m/Y', $mipos_period['to'] ) )
		);
		?>
	</p>

	<?php
	// Arqueo: contar la plata del cajón y compararla con la que debería haber.
	// Va detrás de una casilla porque no todos los días se cuenta; si el día ya
	// tiene un conteo guardado, aparece abierto con lo que se anotó.
	$mipos_arqueo = MIPOS_Cutoff::count_for( $mipos_cut_day );

	// El último cierre guardado antes de este día. Sirve para dos cosas
	// distintas: ofrecer su monto como efectivo inicial —cuando el traspaso
	// automático cayó en un día que el local no abrió— y, si este día todavía
	// no se contó, partir el conteo con esos mismos billetes.
	$mipos_ultimo   = MIPOS_Cutoff::last_count( $mipos_cut_day );
	$mipos_heredado = ( ! $mipos_arqueo && $mipos_ultimo ) ? $mipos_ultimo : null;
	$mipos_detalle  = $mipos_arqueo ? $mipos_arqueo['detalle'] : ( $mipos_heredado ? $mipos_heredado['detalle'] : array() );
	?>
	<section class="mipos-panel mipos-arqueo" id="mipos-arqueo">
		<div class="mipos-panel__head">
			<h2><?php esc_html_e( 'Arqueo de caja', 'mipos' ); ?></h2>
			<label class="mipos-check">
				<input type="checkbox" id="mipos-arqueo-abrir" <?php checked( (bool) $mipos_arqueo ); ?>>
				<span>
					<?php
					printf(
						/* translators: día que se cuenta */
						esc_html__( 'Contar el efectivo del %s', 'mipos' ),
						esc_html( mysql2date( 'd/m/Y', $mipos_cut_day ) )
					);
					?>
				</span>
			</label>

			<?php
			// El efectivo inicial vive acá y no en la barra de filtros: es de
			// donde parte la cuenta que el arqueo viene a comprobar.
			//
			// En la cabecera y NO dentro del recuadro que se despliega, porque
			// ese se esconde con la casilla sin marcar y el fondo se tiene que
			// poder cambiar sin abrir el conteo. Y FUERA del formulario del
			// conteo: son dos envíos distintos (`mipos_cash_open` y
			// `mipos_cash_count`), y un formulario dentro de otro no es HTML
			// válido — el navegador se come el interno y ese envío se pierde.
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mipos-cash-open">
				<input type="hidden" name="action" value="mipos_cash_open">
				<input type="hidden" name="fecha" value="<?php echo esc_attr( $mipos_cut_day ); ?>">
				<?php wp_nonce_field( 'mipos_cash_open' ); ?>
				<?php MIPOS_Modal::form_field(); ?>
				<label for="mipos-cash-open"><?php esc_html_e( 'Efectivo inicial', 'mipos' ); ?></label>
				<input type="number" id="mipos-cash-open" name="monto" min="0" step="any" value="<?php echo esc_attr( $mipos_open_now ); ?>">
				<button type="submit" class="button"><?php esc_html_e( 'Guardar', 'mipos' ); ?></button>
				<?php if ( MIPOS_Cutoff::has_opening( $mipos_cut_day ) ) : ?>
					<button type="submit" name="quitar" value="1" class="button-link" title="<?php esc_attr_e( 'Volver a usar el fondo fijo de Ajustes', 'mipos' ); ?>"><?php esc_html_e( 'usar el fijo', 'mipos' ); ?></button>
				<?php elseif ( $mipos_ultimo ) : ?>
					<?php
					// Lo contado en el último cierre, a un clic. El traspaso automático
					// escribe el inicial del día siguiente, que es el de mañana: si el
					// local no abrió ese día, ese inicial quedó en un día muerto y este
					// botón es el que lo trae. Lo rellena `cash.js`.
					?>
					<button
						type="button"
						class="button-link"
						id="mipos-cash-heredar"
						data-monto="<?php echo esc_attr( $mipos_ultimo['contado'] ); ?>"
					>
						<?php
						printf(
							/* translators: 1: día del último cierre, 2: cuánto se contó */
							esc_html__( 'usar lo del cierre del %1$s (%2$s)', 'mipos' ),
							esc_html( mysql2date( 'd/m/Y', $mipos_ultimo['fecha'] ) ),
							esc_html( mipos_price_text( $mipos_ultimo['contado'] ) )
						);
						?>
					</button>
				<?php endif; ?>
			</form>
		</div>

		<div id="mipos-arqueo-caja" <?php echo $mipos_arqueo ? '' : 'hidden'; ?>>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="mipos_cash_count">
				<input type="hidden" name="fecha" value="<?php echo esc_attr( $mipos_cut_day ); ?>">
				<?php wp_nonce_field( 'mipos_cash_count' ); ?>
				<?php MIPOS_Modal::form_field(); ?>

				<?php if ( $mipos_heredado ) : ?>
					<p class="mipos-arqueo__heredado" id="mipos-arqueo-heredado">
						<?php
						printf(
							/* translators: 1: día del cierre anterior, 2: cuánto se contó */
							esc_html__( 'Las cantidades vienen del cierre del %1$s (%2$s). Cuenta y corrige antes de guardar.', 'mipos' ),
							esc_html( mysql2date( 'd/m/Y', $mipos_heredado['fecha'] ) ),
							esc_html( mipos_price_text( $mipos_heredado['contado'] ) )
						);
						?>
						<button type="button" class="button-link" id="mipos-arqueo-vaciar"><?php esc_html_e( 'empezar de cero', 'mipos' ); ?></button>
					</p>
				<?php endif; ?>

				<div class="mipos-arqueo__grilla">
					<?php foreach ( MIPOS_Cutoff::denominations() as $mipos_valor ) : ?>
						<?php $mipos_cuantos = isset( $mipos_detalle[ $mipos_valor ] ) ? (int) $mipos_detalle[ $mipos_valor ] : ''; ?>
						<label class="mipos-arqueo__fila <?php echo $mipos_heredado ? 'is-heredada' : ''; ?>">
							<span class="mipos-arqueo__valor"><?php echo esc_html( mipos_price_text( $mipos_valor ) ); ?></span>
							<input
								type="number"
								name="cantidad[<?php echo esc_attr( $mipos_valor ); ?>]"
								value="<?php echo esc_attr( $mipos_cuantos ); ?>"
								data-valor="<?php echo esc_attr( $mipos_valor ); ?>"
								data-sub="mipos-sub-<?php echo esc_attr( $mipos_valor ); ?>"
								min="0"
								step="1"
								inputmode="numeric"
								placeholder="0"
							>
							<span class="mipos-arqueo__sub" id="mipos-sub-<?php echo esc_attr( $mipos_valor ); ?>">—</span>
						</label>
					<?php endforeach; ?>
				</div>

				<div class="mipos-arqueo__resumen">
					<p>
						<span><?php esc_html_e( 'Debería haber', 'mipos' ); ?></span>
						<strong><?php echo esc_html( mipos_price_text( $mipos_caja['expected_cash'] ) ); ?></strong>
					</p>
					<p>
						<span><?php esc_html_e( 'Contaste', 'mipos' ); ?></span>
						<strong id="mipos-arqueo-contado">—</strong>
					</p>
					<p id="mipos-arqueo-dif" class="mipos-arqueo__dif"></p>
				</div>

				<div class="mipos-field">
					<label for="mipos-arqueo-nota"><?php esc_html_e( 'Nota (opcional)', 'mipos' ); ?></label>
					<input type="text" id="mipos-arqueo-nota" name="nota" value="<?php echo esc_attr( $mipos_arqueo ? $mipos_arqueo['nota'] : '' ); ?>" placeholder="<?php esc_attr_e( 'Ej: quedó un vale por $2.000', 'mipos' ); ?>">
				</div>

				<label class="mipos-check">
					<input type="checkbox" name="fondo" value="1" checked>
					<span><?php esc_html_e( 'Dejar lo contado como efectivo inicial del día siguiente', 'mipos' ); ?></span>
				</label>

				<p class="mipos-arqueo__acciones">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Guardar el cierre', 'mipos' ); ?></button>

					<?php if ( $mipos_arqueo ) : ?>
						<span class="mipos-hint">
							<?php
							printf(
								/* translators: 1: hora del cierre guardado, 2: contado, 3: diferencia */
								esc_html__( 'Guardado a las %1$s: contaste %2$s (%3$s).', 'mipos' ),
								esc_html( mysql2date( 'H:i', $mipos_arqueo['hora'] ) ),
								esc_html( mipos_price_text( $mipos_arqueo['contado'] ) ),
								esc_html(
									abs( $mipos_arqueo['contado'] - $mipos_arqueo['esperado'] ) < 0.5
										? __( 'cuadró', 'mipos' )
										: sprintf(
											/* translators: diferencia del arqueo */
											__( 'diferencia de %s', 'mipos' ),
											mipos_price_text( $mipos_arqueo['contado'] - $mipos_arqueo['esperado'] )
										)
								)
							);
							?>
						</span>
					<?php endif; ?>
				</p>
			</form>
		</div>
	</section>

	<?php
	// Las fechas, dichas: un porcentaje sin decir contra qué se compara es peor
	// que no ponerlo. Y la comparación solo va en las tarjetas que son DEL
	// período; el fiado por cobrar y el efectivo en caja son una foto de hoy.
	?>
	<?php if ( $mipos_hay_delta ) : ?>
		<p class="mipos-hint mipos-kpis__contra">
			<?php
			printf(
				/* translators: período anterior con el que se compara */
				esc_html__( 'Las variaciones comparan con el período anterior, %s.', 'mipos' ),
				esc_html( $mipos_prev['label'] )
			);
			?>
		</p>
	<?php endif; ?>

	<div class="mipos-kpis">
		<div class="mipos-kpi">
			<span class="mipos-kpi__label"><?php esc_html_e( 'Ventas', 'mipos' ); ?></span>
			<strong><?php echo wp_kses_post( wc_price( $mipos_data['sales'] ) ); ?></strong>
			<span class="mipos-kpi__foot">
				<?php
				printf(
					/* translators: 1: number of sales, 2: average ticket */
					esc_html__( '%1$d ventas · ticket %2$s', 'mipos' ),
					(int) $mipos_data['orders_count'],
					esc_html( mipos_price_text( $mipos_data['avg_ticket'] ) )
				);
				?>
			</span>
			<?php
			// Lo que vendió la tienda online, y **solo si vendió algo**. El dato se
			// calculaba desde siempre y no lo miraba nadie; con la tienda parada
			// —que es lo normal— una fila diciendo "$0 en la tienda online" sería
			// ruido en la tarjeta más mirada de la pantalla.
			if ( ! empty( $mipos_data['channels']['web'] ) && $mipos_data['channels']['web'] > 0 ) :
				?>
				<span class="mipos-kpi__foot">
					<?php
					printf(
						/* translators: 1: vendido en el mostrador, 2: vendido en la tienda online */
						esc_html__( '%1$s en el mostrador · %2$s en la tienda online', 'mipos' ),
						esc_html( mipos_price_text( $mipos_data['channels']['pos'] ) ),
						esc_html( mipos_price_text( $mipos_data['channels']['web'] ) )
					);
					?>
				</span>
			<?php endif; ?>
			<?php
			// Armado en MIPOS_Reports con esc_html() y esc_attr() en cada hueco.
			echo $mipos_deltas['ventas']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		</div>

		<?php
		// Al lado de "Ventas" y no en otra fila: las dos contestan la misma
		// pregunta y la gracia está en verlas juntas. Una venta fiada entra en
		// "Ventas" el día que se vende y acá entra el día que la pagan, así que
		// cada peso se cuenta una vez en cada tarjeta, nunca dos veces en la misma.
		?>
		<div class="mipos-kpi">
			<span class="mipos-kpi__label"><?php esc_html_e( 'Plata que entró', 'mipos' ); ?></span>
			<strong><?php echo wp_kses_post( wc_price( $mipos_data['income'] ) ); ?></strong>
			<span class="mipos-kpi__foot">
				<?php
				// La resta a la vista, no una explicación: así se puede comprobar
				// sumando, que es lo que uno hace cuando dos números no calzan.
				$mipos_partes_in = array(
					sprintf(
						/* translators: lo vendido que se cobró en el momento */
						esc_html__( '%s cobrado al vender', 'mipos' ),
						esc_html( mipos_price_text( $mipos_data['paid_sales'] ) )
					),
				);

				if ( $mipos_data['credit_payments'] > 0 ) {
					$mipos_partes_in[] = sprintf(
						/* translators: lo que entró por abonos de fiados */
						esc_html__( '+ %s en abonos', 'mipos' ),
						$mipos_a_abonos( $mipos_data['credit_payments'] )
					);
				}

				if ( $mipos_dev_plata > 0 ) {
					$mipos_partes_in[] = sprintf(
						// "en plata" y no solo "devuelto": la tarjeta de Devoluciones de
						// al lado muestra el TOTAL devuelto, y ahí dentro va también lo
						// que se abonó a la cuenta del cliente, que no sacó un peso del
						// cajón. Dos números distintos en la misma fila necesitan que
						// cada uno diga qué es.
						/* translators: lo devuelto al cliente en efectivo o por transferencia */
						esc_html__( '− %s devuelto en plata', 'mipos' ),
						esc_html( mipos_price_text( $mipos_dev_plata ) )
					);
				}

				// Cada parte ya viene escapada; el único HTML es el enlace a Abonos.
				echo wp_kses( implode( ' ', $mipos_partes_in ), $mipos_solo_enlace );
				?>
			</span>
			<?php if ( $mipos_data['credit_sales'] > 0 ) : ?>
				<span class="mipos-kpi__foot">
					<?php
					printf(
						/* translators: lo que se fió en el período y todavía no se cobra */
						esc_html__( 'no incluye %s de fiados: esos entran cuando los pagan', 'mipos' ),
						esc_html( mipos_price_text( $mipos_data['credit_sales'] ) )
					);
					?>
				</span>
			<?php endif; ?>
			<?php
			echo $mipos_deltas['entro']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		</div>

		<?php if ( ! empty( $mipos_data['returns'] ) ) : ?>
			<?php
			// Solo cuando hubo: una tarjeta en cero todos los días es ruido. Las
			// ventas, el costo y la ganancia de arriba YA vienen con esto restado;
			// la tarjeta está para que el número no aparezca sin explicación.
			?>
			<div class="mipos-kpi">
				<span class="mipos-kpi__label"><?php esc_html_e( 'Devoluciones', 'mipos' ); ?></span>
				<strong class="mipos-debt">−<?php echo wp_kses_post( wc_price( $mipos_data['returns'] ) ); ?></strong>
				<span class="mipos-kpi__foot">
					<?php
					printf(
						/* translators: 1: cuántas devoluciones, 2: cuántas unidades */
						esc_html( _n( '%1$d devolución · %2$s unidades', '%1$d devoluciones · %2$s unidades', (int) $mipos_data['returns_count'], 'mipos' ) ),
						(int) $mipos_data['returns_count'],
						esc_html( number_format_i18n( $mipos_data['returns_units'] ) )
					);
					?>
				</span>
			</div>
		<?php endif; ?>

		<div class="mipos-kpi">
			<span class="mipos-kpi__label"><?php esc_html_e( 'Costo de lo vendido', 'mipos' ); ?></span>
			<strong><?php echo wp_kses_post( wc_price( $mipos_data['cost'] ) ); ?></strong>
			<span class="mipos-kpi__foot"><?php echo esc_html( number_format_i18n( $mipos_data['units'], 0 ) ); ?> <?php esc_html_e( 'unidades vendidas', 'mipos' ); ?></span>
		</div>

		<div class="mipos-kpi">
			<span class="mipos-kpi__label"><?php esc_html_e( 'Ganancia bruta', 'mipos' ); ?></span>
			<strong><?php echo wp_kses_post( wc_price( $mipos_data['profit'] ) ); ?></strong>
			<span class="mipos-kpi__foot">
				<?php
				printf(
					/* translators: margin percentage */
					esc_html__( 'margen %s%%', 'mipos' ),
					esc_html( number_format_i18n( $mipos_data['margin'], 1 ) )
				);
				?>
			</span>
			<?php
			echo $mipos_deltas['ganancia']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		</div>

		<div class="mipos-kpi">
			<span class="mipos-kpi__label"><?php esc_html_e( 'Gastos operativos', 'mipos' ); ?></span>
			<strong><?php echo wp_kses_post( wc_price( $mipos_gastos['operating'] ) ); ?></strong>
			<span class="mipos-kpi__foot">
				<?php
				printf(
					/* translators: stock purchases in the period */
					esc_html__( 'aparte: %s en mercadería', 'mipos' ),
					esc_html( mipos_price_text( $mipos_gastos['stock'] ) )
				);
				?>
			</span>
			<?php
			echo $mipos_deltas['gastos']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		</div>

		<div class="mipos-kpi mipos-kpi--accent">
			<span class="mipos-kpi__label"><?php esc_html_e( 'Utilidad final', 'mipos' ); ?></span>
			<strong class="<?php echo $mipos_neto < 0 ? 'mipos-debt' : ''; ?>"><?php echo wp_kses_post( wc_price( $mipos_neto ) ); ?></strong>
			<span class="mipos-kpi__foot"><?php esc_html_e( 'ganancia bruta menos gastos operativos', 'mipos' ); ?></span>
			<?php
			echo $mipos_deltas['utilidad']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		</div>

		<div class="mipos-kpi">
			<span class="mipos-kpi__label"><?php esc_html_e( 'Fiado por cobrar', 'mipos' ); ?></span>
			<strong class="<?php echo $mipos_data['debt_total'] > 0 ? 'mipos-debt' : ''; ?>"><?php echo wp_kses_post( wc_price( $mipos_data['debt_total'] ) ); ?></strong>
			<span class="mipos-kpi__foot"><?php esc_html_e( 'saldo de toda la tienda, no del período', 'mipos' ); ?></span>
		</div>

		<div class="mipos-kpi">
			<span class="mipos-kpi__label"><?php esc_html_e( 'Fiado en el período', 'mipos' ); ?></span>
			<strong><?php echo wp_kses_post( wc_price( $mipos_data['credit_new'] ) ); ?></strong>
			<span class="mipos-kpi__foot"><?php esc_html_e( 'lo que se fió en estas fechas', 'mipos' ); ?></span>
		</div>

		<?php
		// "Abonado" decía una cosa y contaba otra: además de los abonos entran
		// los ajustes a mano, que bajan el saldo sin que nadie pase plata. El
		// pie lo aclaraba, pero nadie lee el pie cuando el título parece claro.
		?>
		<div class="mipos-kpi">
			<span class="mipos-kpi__label"><?php esc_html_e( 'Deuda rebajada en el período', 'mipos' ); ?></span>
			<strong><?php echo wp_kses_post( wc_price( $mipos_data['credit_paid'] ) ); ?></strong>
			<span class="mipos-kpi__foot">
				<?php
				// Tres formas de que baje la deuda, y solo una es plata que entró. Se
				// nombran las que hubo, para no leer "ajustes" donde hubo una devolución.
				$mipos_partes = array();

				if ( $mipos_data['payers_total'] > 0.5 ) {
					$mipos_partes[] = sprintf(
						/* translators: cuánto entró en abonos */
						esc_html__( '%s en abonos', 'mipos' ),
						$mipos_a_abonos( $mipos_data['payers_total'] )
					);
				}

				// Escapadas al armarlas y no al imprimir: la de los abonos lleva
				// un enlace y un `esc_html()` del conjunto lo dibujaría como texto.
				if ( $mipos_data['credit_returned'] > 0.5 ) {
					$mipos_partes[] = sprintf(
						/* translators: cuánto se rebajó por devoluciones */
						esc_html__( '%s en devoluciones', 'mipos' ),
						esc_html( mipos_price_text( $mipos_data['credit_returned'] ) )
					);
				}

				$mipos_ajustes = $mipos_data['credit_paid'] - $mipos_data['payers_total'] - $mipos_data['credit_returned'];

				if ( $mipos_ajustes > 0.5 ) {
					$mipos_partes[] = sprintf(
						/* translators: cuánto se rebajó a mano */
						esc_html__( '%s por ajustes', 'mipos' ),
						esc_html( mipos_price_text( $mipos_ajustes ) )
					);
				}

				if ( $mipos_partes ) {
					echo wp_kses( implode( ' · ', $mipos_partes ), $mipos_solo_enlace );
				} else {
					esc_html_e( 'no se rebajó nada en el período', 'mipos' );
				}
				?>
			</span>
		</div>

		<div class="mipos-kpi">
			<span class="mipos-kpi__label"><?php esc_html_e( 'Efectivo en caja', 'mipos' ); ?></span>
			<strong class="<?php echo $mipos_caja['expected_cash'] < 0 ? 'mipos-debt' : ''; ?>"><?php echo wp_kses_post( wc_price( $mipos_caja['expected_cash'] ) ); ?></strong>
			<span class="mipos-kpi__foot">
				<?php
				printf(
					/* translators: 1: day of the cash count, 2: opening float */
					esc_html__( 'lo que debería haber hoy %1$s, partiendo de %2$s', 'mipos' ),
					esc_html( mysql2date( 'd/m', $mipos_cut_day ) ),
					esc_html( mipos_price_text( $mipos_caja['float'] ) )
				);
				?>
			</span>
		</div>
	</div>

	
	<?php
	// La tira de atajos. Son anclas y no pestañas a propósito: con pestañas hay
	// que acordarse de dónde estaba cada cosa, y acá se sigue pudiendo bajar por
	// la página de corrido o buscar con Ctrl+F, que es como se usa de verdad.
	?>
	<nav class="mipos-anclas" aria-label="<?php esc_attr_e( 'Secciones de Reportes', 'mipos' ); ?>">
		<a href="#mipos-b-vendi"><?php esc_html_e( 'Cuánto vendí', 'mipos' ); ?></a>
		<a href="#mipos-b-gane"><?php esc_html_e( 'Cuánto gané', 'mipos' ); ?></a>
		<a href="#mipos-b-deben"><?php esc_html_e( 'Quién me debe', 'mipos' ); ?></a>
		<a href="#mipos-b-bodega"><?php esc_html_e( 'Bodega', 'mipos' ); ?></a>
	</nav>

	<h2 class="mipos-bloque" id="mipos-b-vendi"><?php esc_html_e( 'Cuánto vendí', 'mipos' ); ?></h2>
<div class="mipos-two-col mipos-two-col--grafico">

		<section class="mipos-panel">
			<div class="mipos-panel__head">
				<h2><?php esc_html_e( 'Ventas por día', 'mipos' ); ?></h2>
				<div class="mipos-legend">
					<span><i style="background:<?php echo esc_attr( $mipos_colors[0] ); ?>"></i><?php esc_html_e( 'Ganancia', 'mipos' ); ?></span>
					<span><i style="background:#c3ccd6"></i><?php esc_html_e( 'Costo', 'mipos' ); ?></span>
				</div>
			</div>

			<?php if ( $mipos_data['sales'] > 0 ) : ?>
				<div class="mipos-chart-wrap">
					<?php echo MIPOS_Charts::daily_bars( $mipos_data['series'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
				<p class="mipos-hint mipos-only-desk"><?php esc_html_e( 'La altura total de cada barra es la venta del día. Pasa el cursor por encima para ver el detalle.', 'mipos' ); ?></p>
				<p class="mipos-hint mipos-only-phone"><?php esc_html_e( 'La altura de cada barra es la venta del día. Desliza el gráfico de lado para ver el resto de los días.', 'mipos' ); ?></p>
			<?php else : ?>
				<p class="mipos-empty"><?php esc_html_e( 'No hubo ventas en este período.', 'mipos' ); ?></p>
			<?php endif; ?>
		</section>

		<section class="mipos-panel">
			<h2><?php esc_html_e( 'Formas de pago', 'mipos' ); ?></h2>

			<?php if ( ! empty( $mipos_data['methods'] ) ) : ?>
				<div class="mipos-donut-row">
					<?php echo MIPOS_Charts::donut( $mipos_data['methods'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<ul class="mipos-legend-list">
						<?php
						$mipos_i     = 0;
						$mipos_total = array_sum( $mipos_data['methods'] );

						foreach ( $mipos_data['methods'] as $mipos_label => $mipos_value ) :
							?>
							<li>
								<i style="background:<?php echo esc_attr( $mipos_colors[ $mipos_i % count( $mipos_colors ) ] ); ?>"></i>
								<span class="mipos-legend-list__name"><?php echo esc_html( $mipos_label ); ?></span>
								<span class="mipos-legend-list__value">
									<?php echo esc_html( mipos_price_text( $mipos_value ) ); ?>
									<em><?php echo esc_html( number_format_i18n( $mipos_total ? ( $mipos_value / $mipos_total ) * 100 : 0, 0 ) ); ?>%</em>
								</span>
							</li>
							<?php
							$mipos_i ++;
						endforeach;
						?>
					</ul>
				</div>
			<?php else : ?>
				<p class="mipos-empty"><?php esc_html_e( 'Sin datos todavía.', 'mipos' ); ?></p>
			<?php endif; ?>
		</section>
	</div>

		<?php
	// Cuándo se vende: la hora y el día de la semana del período elegido. Los dos
	// salen del mismo recorrido de pedidos que ya hizo `get_data()`.
	$mipos_horas = $mipos_data['by_hour'];
	$mipos_dias  = $mipos_data['by_weekday'];

	ksort( $mipos_horas );
	ksort( $mipos_dias );
	?>
	<?php if ( ! empty( $mipos_horas ) ) : ?>
		<div class="mipos-two-col">
			<section class="mipos-panel">
				<h2><?php esc_html_e( 'A qué hora se vende', 'mipos' ); ?></h2>
				<?php
				// Solo el tramo con ventas: 24 barras para una tienda que abre a
				// las 10 y cierra a las 20 serían dos tercios de gráfico vacío.
				$mipos_desde_h = min( array_keys( $mipos_horas ) );
				$mipos_hasta_h = max( array_keys( $mipos_horas ) );
				$mipos_barras  = array();

				for ( $mipos_h = $mipos_desde_h; $mipos_h <= $mipos_hasta_h; $mipos_h ++ ) {
					$mipos_v = isset( $mipos_horas[ $mipos_h ] ) ? $mipos_horas[ $mipos_h ] : array( 'sales' => 0, 'orders' => 0 );

					$mipos_barras[] = array(
						'label'   => $mipos_h . 'h',
						'value'   => $mipos_v['sales'],
						'tooltip' => sprintf(
							/* translators: 1: hora, 2: ventas, 3: cuántas boletas */
							__( '%1$d:00 — %2$s en %3$d ventas', 'mipos' ),
							$mipos_h,
							mipos_price_text( $mipos_v['sales'] ),
							(int) $mipos_v['orders']
						),
					);
				}

				?>
				<div class="mipos-chart-wrap">
					<?php echo MIPOS_Charts::simple_bars( $mipos_barras, $mipos_colors[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
				<p class="mipos-hint"><?php esc_html_e( 'Ventas del período repartidas por hora del día.', 'mipos' ); ?></p>
			</section>

			<section class="mipos-panel">
				<h2><?php esc_html_e( 'Qué día se vende', 'mipos' ); ?></h2>
				<?php
				$mipos_nombres = array(
					1 => __( 'lun', 'mipos' ),
					2 => __( 'mar', 'mipos' ),
					3 => __( 'mié', 'mipos' ),
					4 => __( 'jue', 'mipos' ),
					5 => __( 'vie', 'mipos' ),
					6 => __( 'sáb', 'mipos' ),
					7 => __( 'dom', 'mipos' ),
				);

				$mipos_barras = array();

				foreach ( $mipos_nombres as $mipos_n => $mipos_label ) {
					$mipos_v = isset( $mipos_dias[ $mipos_n ] ) ? $mipos_dias[ $mipos_n ] : array( 'sales' => 0, 'orders' => 0 );

					$mipos_barras[] = array(
						'label'   => $mipos_label,
						'value'   => $mipos_v['sales'],
						'tooltip' => sprintf(
							/* translators: 1: día, 2: ventas, 3: cuántas boletas */
							__( '%1$s — %2$s en %3$d ventas', 'mipos' ),
							$mipos_label,
							mipos_price_text( $mipos_v['sales'] ),
							(int) $mipos_v['orders']
						),
					);
				}

				?>
				<div class="mipos-chart-wrap">
					<?php echo MIPOS_Charts::simple_bars( $mipos_barras, $mipos_colors[5] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
				<p class="mipos-hint"><?php esc_html_e( 'Todo el período junto: si son varias semanas, cada barra suma todos esos días.', 'mipos' ); ?></p>
			</section>
		</div>
	<?php endif; ?>


	<h2 class="mipos-bloque" id="mipos-b-gane"><?php esc_html_e( 'Cuánto gané y en qué se fue', 'mipos' ); ?></h2>
<div class="mipos-two-col mipos-two-col--grafico">

		<section class="mipos-panel">
			<h2><?php esc_html_e( 'En qué se va la plata', 'mipos' ); ?></h2>

			<?php if ( ! empty( $mipos_gastos['by_category'] ) ) : ?>
				<?php
				// El desglose por categoría ya venía en `MIPOS_Expenses::totals()`,
				// que esta pantalla llama desde siempre para la tarjeta de gastos: se
				// calculaba y se tiraba. El panel no cuesta una consulta.
				$mipos_cats = $mipos_gastos['by_category'];
				arsort( $mipos_cats );
				$mipos_gtotal = array_sum( $mipos_cats );
				?>
				<div class="mipos-donut-row">
					<?php echo MIPOS_Charts::donut( $mipos_cats ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<ul class="mipos-legend-list">
						<?php
						$mipos_j = 0;

						foreach ( $mipos_cats as $mipos_cat => $mipos_monto ) :
							?>
							<li>
								<i style="background:<?php echo esc_attr( $mipos_colors[ $mipos_j % count( $mipos_colors ) ] ); ?>"></i>
								<span class="mipos-legend-list__name"><?php echo esc_html( MIPOS_Expenses::category_label( $mipos_cat ) ); ?></span>
								<span class="mipos-legend-list__value">
									<?php echo esc_html( mipos_price_text( $mipos_monto ) ); ?>
									<em><?php echo esc_html( number_format_i18n( $mipos_gtotal ? ( $mipos_monto / $mipos_gtotal ) * 100 : 0, 0 ) ); ?>%</em>
								</span>
							</li>
							<?php
							$mipos_j ++;
						endforeach;
						?>
					</ul>
				</div>

				<?php
				// La mercadería va aparte en todas las cuentas de esta pantalla: es
				// inventario que se compró, no un gasto del período. Decirlo acá
				// evita que la dona y la tarjeta de gastos parezcan contradecirse.
				?>
				<p class="mipos-hint">
					<?php
					printf(
						/* translators: 1: gastos operativos, 2: compra de mercadería */
						esc_html__( '%1$s en gastos operativos y %2$s en mercadería, que no es gasto del período sino inventario comprado.', 'mipos' ),
						esc_html( mipos_price_text( $mipos_gastos['operating'] ) ),
						esc_html( mipos_price_text( $mipos_gastos['stock'] ) )
					);
					?>
				</p>
			<?php else : ?>
				<p class="mipos-empty"><?php esc_html_e( 'No hay gastos anotados en este período.', 'mipos' ); ?></p>
			<?php endif; ?>
		</section>

		<section class="mipos-panel">
			<div class="mipos-panel__head">
				<h2><?php esc_html_e( 'Lo vendido y lo que quedó', 'mipos' ); ?></h2>
				<div class="mipos-legend">
					<span><i style="background:<?php echo esc_attr( $mipos_colors[0] ); ?>"></i><?php esc_html_e( 'Utilidad', 'mipos' ); ?></span>
					<span><i style="background:#c3ccd6"></i><?php esc_html_e( 'Costo y gastos', 'mipos' ); ?></span>
				</div>
			</div>

			<?php if ( $mipos_flujo && $mipos_data['sales'] > 0 ) : ?>
				<div class="mipos-chart-wrap">
					<?php echo MIPOS_Charts::year_bars( $mipos_flujo ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
				<p class="mipos-hint"><?php esc_html_e( 'El alto de cada barra es lo vendido: abajo lo que costó la mercadería más los gastos operativos, arriba lo que quedó. En rojo, los tramos en que se gastó más de lo que se vendió.', 'mipos' ); ?></p>
				<p class="mipos-hint mipos-only-phone"><?php esc_html_e( 'Desliza el gráfico de lado.', 'mipos' ); ?></p>
			<?php elseif ( $mipos_data['sales'] > 0 ) : ?>
				<?php
				// Un solo día: una barra sola no dice nada que no digan mejor las
				// tres cifras escritas, y los gastos no tienen hora para repartirse.
				?>
				<ul class="mipos-resta">
					<li><span><?php esc_html_e( 'Vendido', 'mipos' ); ?></span><strong><?php echo esc_html( mipos_price_text( $mipos_data['sales'] ) ); ?></strong></li>
					<li><span><?php esc_html_e( 'Costo de lo vendido', 'mipos' ); ?></span><strong>&minus;&nbsp;<?php echo esc_html( mipos_price_text( $mipos_data['cost'] ) ); ?></strong></li>
					<li><span><?php esc_html_e( 'Gastos operativos', 'mipos' ); ?></span><strong>&minus;&nbsp;<?php echo esc_html( mipos_price_text( $mipos_gastos['operating'] ) ); ?></strong></li>
					<li class="mipos-resta__total"><span><?php esc_html_e( 'Quedó', 'mipos' ); ?></span><strong class="<?php echo $mipos_neto < 0 ? 'mipos-debt' : ''; ?>"><?php echo esc_html( mipos_price_text( $mipos_neto ) ); ?></strong></li>
				</ul>
			<?php else : ?>
				<p class="mipos-empty"><?php esc_html_e( 'No hubo ventas en este período.', 'mipos' ); ?></p>
			<?php endif; ?>
		</section>
	</div>

	<section class="mipos-panel" id="mipos-top">
		<h2><?php esc_html_e( 'Productos que más ganancia dejaron', 'mipos' ); ?></h2>

		<?php if ( ! empty( $mipos_top ) ) : ?>
			<?php
			$mipos_top_th = array(
				'name'   => __( 'Producto', 'mipos' ),
				'units'  => __( 'Unidades', 'mipos' ),
				'sales'  => __( 'Ventas', 'mipos' ),
				'cost'   => __( 'Costo', 'mipos' ),
				'profit' => __( 'Ganancia', 'mipos' ),
				'margen' => __( 'Margen', 'mipos' ),
			);

			$mipos_top_orden = array(
				'orden'    => $mipos_top_ord,
				'dir'      => $mipos_top_dir,
				'columnas' => $mipos_top_cols,
				'arg'      => 'top_por',
				'arg_pag'  => 'top_pag',
				'ancla'    => 'mipos-top',
			);

			// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
			echo MIPOS_Admin::sort_chips( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				array_merge( $mipos_top_orden, array( 'etiquetas' => $mipos_top_th ) )
			);
			?>

			<table class="wp-list-table widefat fixed striped mipos-cards">
				<thead>
					<tr>
						<?php
						foreach ( $mipos_top_th as $mipos_clave => $mipos_col ) {
							// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
							echo MIPOS_Admin::sort_th( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								array_merge( $mipos_top_orden, array( 'etiqueta' => $mipos_col, 'clave' => $mipos_clave ) )
							);
						}
						?>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $mipos_top as $mipos_product ) : ?>
					<tr>
						<td>
							<?php $mipos_editar = $mipos_product['id'] ? get_edit_post_link( $mipos_product['id'] ) : ''; ?>
							<?php if ( $mipos_editar ) : ?>
								<a href="<?php echo esc_url( $mipos_editar ); ?>"><?php echo esc_html( $mipos_product['name'] ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $mipos_product['name'] ); ?>
							<?php endif; ?>
						</td>
						<td data-colname="<?php esc_attr_e( 'Unidades', 'mipos' ); ?>"><?php echo esc_html( number_format_i18n( $mipos_product['units'], 0 ) ); ?></td>
						<td data-colname="<?php esc_attr_e( 'Ventas', 'mipos' ); ?>"><?php echo esc_html( mipos_price_text( $mipos_product['sales'] ) ); ?></td>
						<td data-colname="<?php esc_attr_e( 'Costo', 'mipos' ); ?>"><?php echo esc_html( mipos_price_text( $mipos_product['cost'] ) ); ?></td>
						<td data-colname="<?php esc_attr_e( 'Ganancia', 'mipos' ); ?>"><strong><?php echo esc_html( mipos_price_text( $mipos_product['profit'] ) ); ?></strong></td>
						<td data-colname="<?php esc_attr_e( 'Margen', 'mipos' ); ?>">
							<?php
							$mipos_margin = $mipos_product['sales'] > 0 ? ( $mipos_product['profit'] / $mipos_product['sales'] ) * 100 : 0;
							echo esc_html( number_format_i18n( $mipos_margin, 1 ) ) . '%';
							?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( $mipos_data['cost'] <= 0 ) : ?>
				<p class="mipos-hint"><?php esc_html_e( 'Los costos aparecen en cero porque los productos vendidos todavía no tienen costo cargado.', 'mipos' ); ?></p>
			<?php endif; ?>

			<?php
			// Estos son los ocho primeros por ganancia y no hay más: la lista
			// entera, ordenada como se quiera y con su CSV, vive en Productos
			// vendidos. Graficar ocho nombres largos en barras verticales daría
			// ocho rótulos ilegibles, así que el panel se queda en tabla y lo que
			// gana es la salida.
			?>
			<p class="mipos-hint">
				<a href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-productos' ) ); ?>"><?php esc_html_e( 'Ver todos en Productos vendidos', 'mipos' ); ?></a>
				<?php esc_html_e( '— ahí se ordenan por margen o por unidades, se buscan por nombre y se bajan en CSV.', 'mipos' ); ?>
			</p>
		<?php else : ?>
			<p class="mipos-empty"><?php esc_html_e( 'Sin ventas en el período.', 'mipos' ); ?></p>
		<?php endif; ?>
	</section>

	<?php if ( ! empty( $mipos_data['categories'] ) ) : ?>
		<section class="mipos-panel" id="mipos-categorias">
			<h2><?php esc_html_e( 'Ganancia por categoría', 'mipos' ); ?></h2>
			<p class="mipos-hint"><?php esc_html_e( 'Qué línea deja plata de verdad, no cuál vende más unidades. Cada producto cuenta en una sola categoría — la primera que tenga —, así que la suma da lo vendido del período.', 'mipos' ); ?></p>

			<?php
			// Las barras van por GANANCIA, que es lo que el panel promete en su
			// título. La tabla de abajo trae lo vendido, el costo y el margen para
			// el que quiera la cuenta entera.
			// La lista se ordena antes de dibujar: las barras y la tabla enseñan lo
			// mismo en el mismo orden, que es lo que uno espera al tocar una columna.
			$mipos_cat_por  = isset( $_GET['cat_por'] ) ? sanitize_key( wp_unslash( $_GET['cat_por'] ) ) : 'profit_desc';
			$mipos_cat_cols = array(
				'nombre' => 'asc',
				'sales'  => 'desc',
				'cost'   => 'desc',
				'profit' => 'desc',
				'margen' => 'desc',
			);
			$mipos_cat_part = mipos_parse_sort( $mipos_cat_por, $mipos_cat_cols, 'profit' );
			$mipos_cat_ord  = $mipos_cat_part['columna'];
			$mipos_cat_dir  = $mipos_cat_part['dir'];

			// El nombre de la categoría es la clave del array, y el margen no está:
			// los dos se meten en la fila para poder ordenar por ellos.
			$mipos_cats_ord = array();

			foreach ( $mipos_data['categories'] as $mipos_cat_n => $mipos_cat_d ) {
				$mipos_cat_d['nombre'] = $mipos_cat_n;
				$mipos_cat_d['margen'] = $mipos_cat_d['sales'] > 0 ? ( $mipos_cat_d['profit'] / $mipos_cat_d['sales'] ) * 100 : 0;
				$mipos_cats_ord[]      = $mipos_cat_d;
			}

			$mipos_cats_ord = mipos_sort_rows( $mipos_cats_ord, $mipos_cat_ord, $mipos_cat_dir, array( 'nombre' => 'asc' ) );

			$mipos_cat_th = array(
				'nombre' => __( 'Categoría', 'mipos' ),
				'sales'  => __( 'Vendido', 'mipos' ),
				'cost'   => __( 'Costo', 'mipos' ),
				'profit' => __( 'Ganancia', 'mipos' ),
				'margen' => __( 'Margen', 'mipos' ),
			);

			$mipos_cat_orden = array(
				'orden'    => $mipos_cat_ord,
				'dir'      => $mipos_cat_dir,
				'columnas' => $mipos_cat_cols,
				'arg'      => 'cat_por',
				'arg_pag'  => 'cat_pag',
				'ancla'    => 'mipos-categorias',
			);

			$mipos_barras_cat = array();
			$mipos_sin_cat    = 0.0;
			$mipos_vendido_ok = 0.0;
			$mipos_sin_label  = __( 'Sin categoría', 'mipos' );

			foreach ( $mipos_cats_ord as $mipos_datos ) {
				$mipos_cat         = $mipos_datos['nombre'];
				$mipos_vendido_ok += (float) $mipos_datos['sales'];

				if ( $mipos_sin_label === $mipos_cat ) {
					$mipos_sin_cat = (float) $mipos_datos['sales'];
				}

				$mipos_barras_cat[] = array(
					'label'   => $mipos_cat,
					// Una ganancia negativa no se dibuja —el motor no tiene eje bajo
					// cero— pero sí se lee en la tabla y en el globito.
					'value'   => max( 0, (float) $mipos_datos['profit'] ),
					'tooltip' => sprintf(
						/* translators: 1: categoría, 2: ganancia, 3: vendido */
						__( '%1$s — Ganancia %2$s de %3$s vendidos', 'mipos' ),
						$mipos_cat,
						mipos_price_text( $mipos_datos['profit'] ),
						mipos_price_text( $mipos_datos['sales'] )
					),
				);
			}
			?>

			<div class="mipos-chart-wrap">
				<?php echo MIPOS_Charts::simple_bars( $mipos_barras_cat, $mipos_colors[3] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>

			<?php
			// Lo que no tiene categoría no es un rubro: es lo que falta por
			// clasificar. Con el catálogo a medias esa barra es la más alta de
			// todas, y sin esta línea se lee como si fuera el negocio principal.
			if ( $mipos_sin_cat > 0 && $mipos_vendido_ok > 0 ) :
				?>
				<p class="mipos-hint">
					<?php
					printf(
						/* translators: 1: porcentaje sin categoría, 2: monto sin categoría */
						esc_html__( 'El %1$s de lo vendido (%2$s) está sin categoría. No es un rubro: son los productos que todavía no tienen una puesta en el Catálogo.', 'mipos' ),
						esc_html( number_format_i18n( ( $mipos_sin_cat / $mipos_vendido_ok ) * 100, 0 ) . '%' ),
						esc_html( mipos_price_text( $mipos_sin_cat ) )
					);
					?>
				</p>
			<?php endif; ?>

			<?php
			// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
			echo MIPOS_Admin::sort_chips( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				array_merge( $mipos_cat_orden, array( 'etiquetas' => $mipos_cat_th ) )
			);
			?>

			<table class="wp-list-table widefat striped mipos-cards">
				<thead>
					<tr>
						<?php
						foreach ( $mipos_cat_th as $mipos_clave => $mipos_col ) {
							// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
							echo MIPOS_Admin::sort_th( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								array_merge(
									$mipos_cat_orden,
									array(
										'etiqueta' => $mipos_col,
										'clave'    => $mipos_clave,
										'clase'    => 'nombre' === $mipos_clave ? '' : 'mipos-num',
									)
								)
							);
						}
						?>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $mipos_cats_ord as $mipos_datos ) : ?>
						<?php $mipos_cat = $mipos_datos['nombre']; ?>
						<?php $mipos_margen = $mipos_datos['sales'] > 0 ? ( $mipos_datos['profit'] / $mipos_datos['sales'] ) * 100 : 0; ?>
						<tr>
							<td><?php echo esc_html( $mipos_cat ); ?></td>
							<td class="mipos-num" data-colname="<?php esc_attr_e( 'Vendido', 'mipos' ); ?>"><?php echo esc_html( mipos_price_text( $mipos_datos['sales'] ) ); ?></td>
							<td class="mipos-num" data-colname="<?php esc_attr_e( 'Costo', 'mipos' ); ?>"><?php echo esc_html( mipos_price_text( $mipos_datos['cost'] ) ); ?></td>
							<td class="mipos-num" data-colname="<?php esc_attr_e( 'Ganancia', 'mipos' ); ?>"><strong><?php echo esc_html( mipos_price_text( $mipos_datos['profit'] ) ); ?></strong></td>
							<td class="mipos-num" data-colname="<?php esc_attr_e( 'Margen', 'mipos' ); ?>"><?php echo esc_html( number_format_i18n( $mipos_margen, 1 ) ); ?>%</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</section>
	<?php endif; ?>


	<h2 class="mipos-bloque" id="mipos-b-deben"><?php esc_html_e( 'Quién me debe', 'mipos' ); ?></h2>
<div class="mipos-two-col">

		<section class="mipos-panel">
			<h2><?php esc_html_e( 'Quién abonó', 'mipos' ); ?></h2>

			<?php if ( ! empty( $mipos_data['payers'] ) ) : ?>
				<p class="mipos-hint">
					<?php
					printf(
						/* translators: 1: number of customers, 2: total paid */
						esc_html( _n( '%1$d cliente abonó %2$s en el período.', '%1$d clientes abonaron %2$s en el período.', $mipos_data['payers_count'], 'mipos' ) ),
						(int) $mipos_data['payers_count'],
						$mipos_a_abonos( $mipos_data['payers_total'] ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					);
					?>
					<a class="mipos-ir-abonos" href="<?php echo esc_url( $mipos_abonos_url ); ?>"><?php esc_html_e( 'Ver cada abono', 'mipos' ); ?></a>
				</p>

				<ul class="mipos-rank">
					<?php
					$mipos_max_paid = (float) $mipos_data['payers'][0]->paid;

					foreach ( $mipos_data['payers'] as $mipos_payer ) :
						$mipos_pct = $mipos_max_paid > 0 ? ( (float) $mipos_payer->paid / $mipos_max_paid ) * 100 : 0;
						?>
						<li>
							<div class="mipos-rank__head">
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=mipos-clientes&action=view&id=' . (int) $mipos_payer->id ) ); ?>"><?php echo esc_html( $mipos_payer->name ); ?></a>
								<?php
								// El monto lleva a SUS abonos del período: el número
								// que se toca es la suma de esa lista.
								?>
								<strong><?php echo wp_kses( $mipos_a_abonos( $mipos_payer->paid, array( 'cliente' => (int) $mipos_payer->id ) ), $mipos_solo_enlace ); ?></strong>
							</div>
							<div class="mipos-rank__bar"><span style="width:<?php echo esc_attr( round( $mipos_pct, 1 ) ); ?>%;background:#2e7d32"></span></div>
						</li>
					<?php endforeach; ?>
				</ul>

				<?php
				// El ranking son los diez primeros y el conteo de arriba es el de
				// verdad, así que hay que decir cuántos no salen: si no, el que
				// cuenta los renglones cree que el número de arriba está mal.
				$mipos_faltan = (int) $mipos_data['payers_count'] - count( $mipos_data['payers'] );

				if ( $mipos_faltan > 0 ) :
					?>
					<p class="mipos-hint">
						<?php
						printf(
							esc_html(
								/* translators: cuántos clientes no caben en el ranking */
								_n( 'Y %d cliente más que no cabe en la lista.', 'Y %d clientes más que no caben en la lista.', $mipos_faltan, 'mipos' )
							),
							(int) $mipos_faltan
						);
						?>
						<a class="mipos-ir-abonos" href="<?php echo esc_url( $mipos_abonos_url ); ?>"><?php esc_html_e( 'Verlos en Abonos', 'mipos' ); ?></a>
					</p>
				<?php endif; ?>

				<?php
				// Los abonos de verdad y lo que rebajó la deuda no tienen por qué
				// dar lo mismo: un ajuste manual también baja el saldo y no es un
				// abono. Cuando pasa se dice, en vez de dejar dos números que no
				// calzan y que nadie sabe explicar.
				// Las devoluciones a la cuenta también bajan la deuda sin ser abonos,
				// pero ya tienen su propia explicación en la tarjeta de arriba: meterlas
				// acá como "ajustes a mano" es decir algo que no pasó.
				$mipos_dif = $mipos_data['credit_paid'] - $mipos_data['payers_total'] - $mipos_data['credit_returned'];

				if ( $mipos_dif > 0.5 ) :
					?>
					<p class="mipos-hint">
						<?php
						printf(
							/* translators: difference between debt reduction and real payments */
							esc_html__( 'Otros %s rebajaron deuda por ajustes a mano, no por abonos, y por eso no salen acá.', 'mipos' ),
							esc_html( mipos_price_text( $mipos_dif ) )
						);
						?>
					</p>
				<?php endif; ?>
			<?php else : ?>
				<p class="mipos-empty"><?php esc_html_e( 'Nadie abonó en este período.', 'mipos' ); ?></p>
			<?php endif; ?>
		</section>

		<section class="mipos-panel">
			<h2><?php esc_html_e( 'A quién se le fió', 'mipos' ); ?></h2>

			<?php if ( ! empty( $mipos_data['credited'] ) ) : ?>
				<p class="mipos-hint">
					<?php
					printf(
						/* translators: 1: cuántos clientes, 2: total fiado */
						esc_html( _n( '%1$d cliente se llevó fiado %2$s en el período.', '%1$d clientes se llevaron fiado %2$s en el período.', $mipos_data['credited_count'], 'mipos' ) ),
						(int) $mipos_data['credited_count'],
						esc_html( mipos_price_text( $mipos_data['credited_total'] ) )
					);
					?>
				</p>

				<ul class="mipos-rank">
					<?php
					$mipos_max_fiado = (float) $mipos_data['credited'][0]->charged;

					foreach ( $mipos_data['credited'] as $mipos_person ) :
						$mipos_pct = $mipos_max_fiado > 0 ? ( (float) $mipos_person->charged / $mipos_max_fiado ) * 100 : 0;
						?>
						<li>
							<div class="mipos-rank__head">
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=mipos-clientes&action=view&id=' . (int) $mipos_person->id ) ); ?>"><?php echo esc_html( $mipos_person->name ); ?></a>
								<strong><?php echo esc_html( mipos_price_text( $mipos_person->charged ) ); ?></strong>
							</div>
							<div class="mipos-rank__bar"><span style="width:<?php echo esc_attr( round( $mipos_pct, 1 ) ); ?>%;background:#c2410c"></span></div>
						</li>
					<?php endforeach; ?>
				</ul>

				<?php
				// El ranking son los diez primeros y el conteo de arriba es el de
				// verdad, así que hay que decir cuántos no salen: si no, el que
				// cuenta los renglones cree que el número de arriba está mal.
				$mipos_faltan = (int) $mipos_data['credited_count'] - count( $mipos_data['credited'] );

				if ( $mipos_faltan > 0 ) :
					?>
					<p class="mipos-hint">
						<?php
						printf(
							esc_html(
								/* translators: cuántos clientes no caben en el ranking */
								_n( 'Y %d cliente más que no cabe en la lista.', 'Y %d clientes más que no caben en la lista.', $mipos_faltan, 'mipos' )
							),
							(int) $mipos_faltan
						);
						?>
					</p>
				<?php endif; ?>

				<?php
				// Lo mismo que en "Quién abonó", al revés: un ajuste a mano que SUBE
				// la deuda también entra en "fiado nuevo" y no es un fiado. Cuando
				// los dos números no calzan se dice por qué.
				$mipos_dif_fiado = $mipos_data['credit_new'] - $mipos_data['credited_total'];

				if ( $mipos_dif_fiado > 0.5 ) :
					?>
					<p class="mipos-hint">
						<?php
						printf(
							/* translators: diferencia entre la deuda nueva y los fiados de verdad */
							esc_html__( 'Otros %s subieron la deuda por ajustes a mano, no por fiados, y por eso no salen acá.', 'mipos' ),
							esc_html( mipos_price_text( $mipos_dif_fiado ) )
						);
						?>
					</p>
				<?php endif; ?>
			<?php else : ?>
				<p class="mipos-empty"><?php esc_html_e( 'No se fió nada en este período.', 'mipos' ); ?></p>
			<?php endif; ?>
		</section>
	</div>

		<?php
	// La deuda por antigüedad. No depende del período elegido: es una foto de
	// ahora, como el fiado por cobrar — la pregunta es "cuánto de lo que me
	// deben está viejo", no "cuánto se fió en agosto".
	$mipos_tramos = MIPOS_Customers::aging();
	$mipos_hay_tramos = false;

	// La etiqueta de cada tramo se arma acá y la usan la dona y las tarjetas.
	// Escribirla dos veces es la manera segura de que algún día digan cosas
	// distintas sobre los mismos días.
	foreach ( $mipos_tramos as $mipos_i => $mipos_tramo ) {
		$mipos_tramos[ $mipos_i ]['label'] = $mipos_tramo['hasta']
			? sprintf(
				/* translators: 1: días desde, 2: días hasta */
				__( '%1$d a %2$d días', 'mipos' ),
				$mipos_tramo['desde'],
				$mipos_tramo['hasta']
			)
			: sprintf(
				/* translators: días */
				__( 'más de %d días', 'mipos' ),
				$mipos_tramo['desde'] - 1
			);
	}

	$mipos_dona_deuda = array();

	foreach ( $mipos_tramos as $mipos_tramo ) {
		if ( $mipos_tramo['deuda'] > 0 ) {
			$mipos_dona_deuda[ $mipos_tramo['label'] ] = (float) $mipos_tramo['deuda'];
		}
	}

	foreach ( $mipos_tramos as $mipos_tramo ) {
		if ( $mipos_tramo['clientes'] > 0 ) {
			$mipos_hay_tramos = true;
			break;
		}
	}
	?>
	<?php if ( $mipos_hay_tramos ) : ?>
		<section class="mipos-panel">
			<h2><?php esc_html_e( 'Antigüedad de la deuda', 'mipos' ); ?></h2>
			<p class="mipos-hint"><?php esc_html_e( 'Días desde el último abono; si el cliente nunca abonó, desde su último fiado. Es una foto de hoy, no del período elegido: un cliente que sigue fiando vuelve al primer tramo.', 'mipos' ); ?></p>

			<?php if ( count( $mipos_dona_deuda ) > 1 ) : ?>
				<?php
				// Con un solo tramo con deuda la dona sería un círculo entero: no
				// dice nada que no diga su tarjeta, y ocupa lo mismo.
				?>
				<div class="mipos-donut-row">
					<?php echo MIPOS_Charts::donut( $mipos_dona_deuda ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<ul class="mipos-legend-list">
						<?php
						$mipos_k      = 0;
						$mipos_dtotal = array_sum( $mipos_dona_deuda );

						foreach ( $mipos_dona_deuda as $mipos_tramo_label => $mipos_tramo_deuda ) :
							?>
							<li>
								<i style="background:<?php echo esc_attr( $mipos_colors[ $mipos_k % count( $mipos_colors ) ] ); ?>"></i>
								<span class="mipos-legend-list__name"><?php echo esc_html( $mipos_tramo_label ); ?></span>
								<span class="mipos-legend-list__value">
									<?php echo esc_html( mipos_price_text( $mipos_tramo_deuda ) ); ?>
									<em><?php echo esc_html( number_format_i18n( $mipos_dtotal ? ( $mipos_tramo_deuda / $mipos_dtotal ) * 100 : 0, 0 ) ); ?>%</em>
								</span>
							</li>
							<?php
							$mipos_k ++;
						endforeach;
						?>
					</ul>
				</div>
			<?php endif; ?>

			<div class="mipos-tramos">
				<?php foreach ( $mipos_tramos as $mipos_tramo ) : ?>
					<?php
					$mipos_etiqueta = $mipos_tramo['label'];

					$mipos_enlace = MIPOS_Modal::url(
						'mipos-clientes',
						array(
							'estado' => 'debe',
							'dias'   => max( 1, $mipos_tramo['desde'] ),
							'orden'  => 'antiguedad',
						)
					);
					?>
					<a class="mipos-tramo <?php echo $mipos_tramo['desde'] > 60 && $mipos_tramo['deuda'] > 0 ? 'is-viejo' : ''; ?>" href="<?php echo esc_url( $mipos_enlace ); ?>">
						<span class="mipos-tramo__label"><?php echo esc_html( $mipos_etiqueta ); ?></span>
						<strong><?php echo esc_html( mipos_price_text( $mipos_tramo['deuda'] ) ); ?></strong>
						<span class="mipos-tramo__foot">
							<?php
							printf(
								/* translators: cuántos clientes */
								esc_html( _n( '%d cliente', '%d clientes', $mipos_tramo['clientes'], 'mipos' ) ),
								(int) $mipos_tramo['clientes']
							);
							?>
						</span>
					</a>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>

	
	<?php
	// **Sin plegar.** Empezó siendo un `<details>` cerrado por el largo de la
	// página; Franco lo leyó como una sección vacía y después pidió dejarlo
	// desplegado y sin el botón de ocultar. Queda como los otros tres bloques,
	// que es lo que parecía desde el principio.
	?>
	<div id="mipos-b-bodega">
		<h2 class="mipos-bloque"><?php esc_html_e( 'Qué tengo en bodega', 'mipos' ); ?>
			<span class="mipos-hint"><?php esc_html_e( 'No cambia al cambiar las fechas de arriba: es una foto de hoy.', 'mipos' ); ?></span>
		</h2>

	<?php
	// El respaldo, cuando lleva mucho sin correr. No se puede descartar a mano
	// porque se apaga solo en cuanto se hace uno.
	$mipos_atraso = MIPOS_Backup::atrasado();

	if ( $mipos_atraso ) :
		?>
		<div class="notice notice-warning inline">
			<p>
				<strong><?php esc_html_e( 'Hace rato que no se guarda un respaldo.', 'mipos' ); ?></strong>
				<?php
				$mipos_dias = MIPOS_Backup::dias_sin_respaldo();

				if ( null === $mipos_dias ) {
					esc_html_e( 'Todavía no se ha hecho ninguno automático.', 'mipos' );
				} else {
					printf(
						/* translators: días desde el último respaldo */
						esc_html__( 'El último tiene %s días.', 'mipos' ),
						esc_html( number_format_i18n( $mipos_dias ) )
					);
				}
				?>
				<a href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-importar' ) ); ?>"><?php esc_html_e( 'Bajar uno a mano', 'mipos' ); ?></a>
			</p>
		</div>
	<?php endif; ?>

	<?php
	// Precios que dejan poco o nada. Una consulta, y solo se dibuja si hay algo:
	// un aviso que siempre está es un aviso que no se lee.
	$mipos_margenes = MIPOS_Catalog::margin_counts();

	if ( $mipos_margenes['bajo'] || $mipos_margenes['flaco'] ) :
		?>
		<div class="notice notice-warning inline mipos-margenes">
			<p>
				<?php if ( $mipos_margenes['bajo'] ) : ?>
					<strong>
						<a href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-catalogo', array( 'margen' => 'bajo_costo' ) ) ); ?>">
							<?php
							printf(
								/* translators: cuántos productos se venden bajo el costo */
								esc_html( _n( '%s producto se vende bajo el costo', '%s productos se venden bajo el costo', $mipos_margenes['bajo'], 'mipos' ) ),
								esc_html( number_format_i18n( $mipos_margenes['bajo'] ) )
							);
							?>
						</a>
					</strong>
					<?php esc_html_e( 'Cada uno que se venda así deja menos plata que la que costó reponerlo.', 'mipos' ); ?>
				<?php endif; ?>

				<?php if ( $mipos_margenes['flaco'] ) : ?>
					<a href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-catalogo', array( 'margen' => 'margen_bajo' ) ) ); ?>">
						<?php
						printf(
							/* translators: 1: cuántos productos, 2: el porcentaje de margen bajo */
							esc_html( _n( '%1$s con margen bajo el %2$s%%', '%1$s con margen bajo el %2$s%%', $mipos_margenes['flaco'], 'mipos' ) ),
							esc_html( number_format_i18n( $mipos_margenes['flaco'] ) ),
							esc_html( number_format_i18n( $mipos_margenes['low'], 0 ) )
						);
						?>
					</a>
					<span class="mipos-hint"><?php esc_html_e( 'El porcentaje se cambia en Ajustes.', 'mipos' ); ?></span>
				<?php endif; ?>
			</p>
		</div>
	<?php endif; ?>
	<?php
	// Qué reponer. Es un recordatorio, no una pantalla de compra. No depende del
	// período elegido arriba —la pregunta es qué se está acabando HOY—, así que
	// lleva sus propios filtros. Van con prefijo `rep_` para no chocar con los
	// del período, que viajan en la misma URL.
	//
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	// La columna y la dirección llegan juntas —`costo_desc`— igual que en las
	// demás tablas, y `to_restock()` valida cuál existe.
	$mipos_rep_por  = isset( $_GET['rep_por'] ) ? sanitize_key( wp_unslash( $_GET['rep_por'] ) ) : 'quedan_asc';
	$mipos_rep_part = mipos_parse_sort( $mipos_rep_por, MIPOS_Inventory::restock_columns(), 'quedan' );
	$mipos_rep_min  = isset( $_GET['rep_min'] ) ? (float) wp_unslash( $_GET['rep_min'] ) : 3;
	$mipos_rep_dias = isset( $_GET['rep_dias'] ) ? (int) wp_unslash( $_GET['rep_dias'] ) : 30;
	$mipos_rep_pag  = isset( $_GET['rep_pag'] ) ? (int) wp_unslash( $_GET['rep_pag'] ) : 1;

	// Si tocó los filtros, el panel se queda aunque no quede nada: si no, filtrar
	// fino haría desaparecer el formulario y no habría cómo volver atrás.
	$mipos_rep_toca = isset( $_GET['rep_min'] ) || isset( $_GET['rep_dias'] );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	$mipos_reponer = MIPOS_Inventory::to_restock(
		array(
			'orden'  => $mipos_rep_part['columna'],
			'dir'    => $mipos_rep_part['dir'],
			'minimo' => $mipos_rep_min,
			'dias'   => $mipos_rep_dias,
			'pagina' => $mipos_rep_pag,
		)
	);
	?>

	<?php if ( $mipos_reponer['total'] > 0 || $mipos_rep_toca ) : ?>
		<section class="mipos-panel" id="mipos-reponer">
			<div class="mipos-panel__head">
				<h2><?php esc_html_e( 'Qué reponer', 'mipos' ); ?></h2>

				<?php
				// El ancla en el `action`: el panel está al final de una pantalla
				// larga y sin ella cada "Ver" te devuelve arriba del todo.
				?>
				<form method="get" class="mipos-range__custom" action="<?php echo esc_url( admin_url( 'admin.php' ) . '#mipos-reponer' ); ?>">
					<input type="hidden" name="page" value="mipos-reportes">
					<input type="hidden" name="range" value="<?php echo esc_attr( $mipos_period['key'] ); ?>">
					<input type="hidden" name="from" value="<?php echo esc_attr( $mipos_period['from'] ); ?>">
					<input type="hidden" name="to" value="<?php echo esc_attr( $mipos_period['to'] ); ?>">
					<?php MIPOS_Modal::form_field(); ?>
					<label for="mipos-rep-min"><?php esc_html_e( 'Le quedan', 'mipos' ); ?></label>
					<input type="number" id="mipos-rep-min" name="rep_min" min="0" step="1" inputmode="numeric" value="<?php echo esc_attr( wc_stock_amount( $mipos_reponer['minimo'] ) ); ?>">
					<label for="mipos-rep-dias"><?php esc_html_e( 'o menos, y se vendió en', 'mipos' ); ?></label>
					<input type="number" id="mipos-rep-dias" name="rep_dias" min="1" step="1" inputmode="numeric" value="<?php echo esc_attr( $mipos_reponer['dias'] ); ?>">
					<span><?php esc_html_e( 'días', 'mipos' ); ?></span>
					<?php
					// El orden viaja con el formulario: cambiar los filtros no tiene por
					// qué devolver la tabla a su orden de fábrica.
					?>
					<input type="hidden" name="rep_por" value="<?php echo esc_attr( $mipos_reponer['orden'] . '_' . $mipos_reponer['dir'] ); ?>">
					<button type="submit" class="button"><?php esc_html_e( 'Ver', 'mipos' ); ?></button>
				</form>
			</div>

			<p class="mipos-hint">
				<?php esc_html_e( 'Ordenados por lo que se acaba antes. Solo aparece lo que se vendió en esos días: algo en cero que hace meses no sale no es urgente. Si un producto tiene su propio aviso de stock bajo en WooCommerce, manda ese.', 'mipos' ); ?>
			</p>

			<?php if ( empty( $mipos_reponer['filas'] ) ) : ?>
				<p class="mipos-empty"><?php esc_html_e( 'No hay nada bajo con esos filtros.', 'mipos' ); ?></p>
			<?php else : ?>
				<?php
				$mipos_rep_th = array(
					'nombre'   => array( __( 'Producto', 'mipos' ), '' ),
					'stock'    => array( __( 'Stock', 'mipos' ), 'mipos-num' ),
					'vendidas' => array( __( 'Vendidas', 'mipos' ), 'mipos-num' ),
					'quedan'   => array( __( 'Le quedan', 'mipos' ), 'mipos-num' ),
					'costo'    => array( __( 'Costo', 'mipos' ), 'mipos-num' ),
				);

				$mipos_rep_orden = array(
					'orden'    => $mipos_reponer['orden'],
					'dir'      => $mipos_reponer['dir'],
					'columnas' => MIPOS_Inventory::restock_columns(),
					'arg'      => 'rep_por',
					'arg_pag'  => 'rep_pag',
					'ancla'    => 'mipos-reponer',
				);

				// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
				echo MIPOS_Admin::sort_chips( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					array_merge( $mipos_rep_orden, array( 'etiquetas' => wp_list_pluck( $mipos_rep_th, 0 ) ) )
				);
				?>

				<table class="wp-list-table widefat striped mipos-cards mipos-reponer">
					<thead>
						<tr>
							<?php
							foreach ( $mipos_rep_th as $mipos_clave => $mipos_col ) {
								// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
								echo MIPOS_Admin::sort_th( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									array_merge( $mipos_rep_orden, array( 'etiqueta' => $mipos_col[0], 'clave' => $mipos_clave, 'clase' => $mipos_col[1] ) )
								);
							}
							?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $mipos_reponer['filas'] as $mipos_fila ) : ?>
							<?php $mipos_editar = get_edit_post_link( $mipos_fila['id'] ); ?>
							<tr>
								<td>
									<?php if ( $mipos_editar ) : ?>
										<a href="<?php echo esc_url( $mipos_editar ); ?>"><?php echo esc_html( $mipos_fila['nombre'] ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $mipos_fila['nombre'] ); ?>
									<?php endif; ?>
								</td>
								<td class="mipos-num <?php echo $mipos_fila['stock'] <= 0 ? 'mipos-debt' : ''; ?>" data-colname="<?php esc_attr_e( 'Stock', 'mipos' ); ?>">
									<?php echo esc_html( wc_stock_amount( $mipos_fila['stock'] ) ); ?>
								</td>
								<td class="mipos-num" data-colname="<?php esc_attr_e( 'Vendidas', 'mipos' ); ?>">
									<?php echo esc_html( wc_stock_amount( $mipos_fila['vendidas'] ) ); ?>
								</td>
								<td class="mipos-num" data-colname="<?php esc_attr_e( 'Le quedan', 'mipos' ); ?>">
									<?php
									if ( $mipos_fila['stock'] <= 0 ) {
										echo '<strong class="mipos-debt">' . esc_html__( 'sin stock', 'mipos' ) . '</strong>';
									} else {
										printf(
											/* translators: días de stock que quedan al ritmo de venta */
											esc_html( _n( '%d día', '%d días', (int) $mipos_fila['dias'], 'mipos' ) ),
											(int) $mipos_fila['dias']
										);
									}
									?>
								</td>
								<td class="mipos-num" data-colname="<?php esc_attr_e( 'Costo', 'mipos' ); ?>">
									<?php echo esc_html( $mipos_fila['costo'] ? mipos_price_text( $mipos_fila['costo'] ) : '—' ); ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<?php if ( $mipos_reponer['paginas'] > 1 ) : ?>
					<p class="mipos-hint">
						<?php
						printf(
							/* translators: cuántos productos están bajos en total */
							esc_html( _n( '%s producto bajo en total.', '%s productos bajos en total.', $mipos_reponer['total'], 'mipos' ) ),
							esc_html( number_format_i18n( $mipos_reponer['total'] ) )
						);
						?>
					</p>
				<?php endif; ?>

				<?php
				// El paginador de la casa y no el `.tablenav` de WordPress: aquel
				// trae `height: 30px` fija y flota su contenido a la derecha, así
				// que en cuanto los números no cabían en esos 30 px el flotante se
				// salía de su caja y caía ENCIMA del pie — el botón del PDF quedaba
				// tapado y no se podía pulsar. `.mipos-pager` es una fila flex, no
				// puede taparle nada a nadie, y de paso trae los botones grandes.
				MIPOS_Admin::pager(
					$mipos_reponer['total'],
					$mipos_reponer['limite'],
					$mipos_reponer['pagina'],
					'mipos-reponer',
					'rep_pag'
				);
				?>
			<?php endif; ?>

			<p class="mipos-reponer__pie">
				<a class="button" href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-compras' ) ); ?>"><?php esc_html_e( 'Ir a Compras Productos', 'mipos' ); ?></a>

				<?php
				// La hoja sale entera, sin paginar y con los filtros que se estén
				// viendo: es para llevarla al proveedor, no para mirarla acá.
				?>
				<a
					class="button"
					href="<?php echo esc_url( MIPOS_Restock_Doc::url( $mipos_reponer['minimo'], $mipos_reponer['dias'] ) ); ?>"
					target="_blank"
					rel="noopener"
				><?php esc_html_e( 'Lista para imprimir (PDF)', 'mipos' ); ?></a>
			</p>
		</section>
	<?php endif; ?>

	<?php
	// Capital dormido: el reverso de "qué reponer". Aquel dice qué comprar;
	// este, qué NO volver a comprar. Van juntos porque se miran a la vez, con
	// los mismos filtros y el mismo molde.
	//
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$mipos_dor_dias = isset( $_GET['dor_dias'] ) ? (int) wp_unslash( $_GET['dor_dias'] ) : 60;
	$mipos_dor_pag  = isset( $_GET['dor_pag'] ) ? (int) wp_unslash( $_GET['dor_pag'] ) : 1;
	// La columna y la dirección llegan juntas —`ultima_asc`— y se parten acá, que
	// es el único sitio que las parte. `dormant()` valida cuál existe.
	$mipos_dor_por  = isset( $_GET['dor_por'] ) ? sanitize_key( wp_unslash( $_GET['dor_por'] ) ) : 'parado_desc';
	$mipos_dor_part = mipos_parse_sort( $mipos_dor_por, MIPOS_Inventory::dormant_columns(), 'parado' );
	$mipos_dor_ord  = $mipos_dor_part['columna'];
	$mipos_dor_dir  = $mipos_dor_part['dir'];
	$mipos_dor_toca = isset( $_GET['dor_dias'] );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	$mipos_dormido = MIPOS_Inventory::dormant(
		array(
			'dias'   => $mipos_dor_dias,
			'pagina' => $mipos_dor_pag,
			'orden'  => $mipos_dor_ord,
			'dir'    => $mipos_dor_dir,
		)
	);
	?>

	<?php if ( $mipos_dormido['total'] > 0 || $mipos_dor_toca ) : ?>
		<section class="mipos-panel" id="mipos-dormido">
			<div class="mipos-panel__head">
				<h2><?php esc_html_e( 'Capital dormido', 'mipos' ); ?></h2>

				<form method="get" class="mipos-range__custom" action="<?php echo esc_url( admin_url( 'admin.php' ) . '#mipos-dormido' ); ?>">
					<input type="hidden" name="page" value="mipos-reportes">
					<input type="hidden" name="range" value="<?php echo esc_attr( $mipos_period['key'] ); ?>">
					<input type="hidden" name="from" value="<?php echo esc_attr( $mipos_period['from'] ); ?>">
					<input type="hidden" name="to" value="<?php echo esc_attr( $mipos_period['to'] ); ?>">
					<?php MIPOS_Modal::form_field(); ?>
					<label for="mipos-dor-dias"><?php esc_html_e( 'Sin venderse en', 'mipos' ); ?></label>
					<input type="number" id="mipos-dor-dias" name="dor_dias" min="1" step="1" inputmode="numeric" value="<?php echo esc_attr( $mipos_dormido['dias'] ); ?>">
					<?php
					// El orden viaja con el formulario para que cambiar los días no
					// devuelva la tabla a su orden de fábrica. Es un campo oculto y no un
					// desplegable porque quien ordena en el teléfono es la tira de
					// atajos de abajo, igual que en las otras tablas.
					?>
					<input type="hidden" name="dor_por" value="<?php echo esc_attr( $mipos_dormido['orden'] . '_' . $mipos_dormido['dir'] ); ?>">
					<span><?php esc_html_e( 'días', 'mipos' ); ?></span>
					<button type="submit" class="button"><?php esc_html_e( 'Ver', 'mipos' ); ?></button>
				</form>
			</div>

			<p class="mipos-hint">
				<?php
				printf(
					/* translators: 1: plata parada, 2: cuántos productos */
					esc_html__( 'Tienes %1$s parados en %2$s que no se venden. Es el stock por su costo: lo que pagaste y todavía no vuelve.', 'mipos' ),
					'<strong>' . esc_html( mipos_price_text( $mipos_dormido['parado'] ) ) . '</strong>',
					esc_html( sprintf( /* translators: cuántos productos */ _n( '%s producto', '%s productos', $mipos_dormido['total'], 'mipos' ), number_format_i18n( $mipos_dormido['total'] ) ) )
				);
				?>
			</p>

			<?php if ( empty( $mipos_dormido['filas'] ) ) : ?>
				<p class="mipos-empty"><?php esc_html_e( 'No hay nada quieto con ese filtro.', 'mipos' ); ?></p>
			<?php else : ?>
				<?php
				// Los encabezados ordenan al tocarlos, y en el teléfono lo hace la tira
				// —ahí la tabla se vuelve tarjetas y el `<thead>` no se dibuja—. La
				// columna de la fecha es la que más cuesta: hay que saberla de los 414
				// productos y no solo de los diez que se ven, y por eso `dormant()`
				// ordena con un ranking en vez de cargar pedidos.
				$mipos_dor_th = array(
				'nombre' => array( __( 'Producto', 'mipos' ), '' ),
				'stock'  => array( __( 'Stock', 'mipos' ), 'mipos-num' ),
				'costo'  => array( __( 'Costo', 'mipos' ), 'mipos-num' ),
				'parado' => array( __( 'Plata parada', 'mipos' ), 'mipos-num' ),
				'precio' => array( __( 'Precio', 'mipos' ), 'mipos-num' ),
				'ultima' => array( __( 'Última venta', 'mipos' ), 'mipos-num' ),
				);

				$mipos_dor_orden = array(
				'orden'    => $mipos_dormido['orden'],
				'dir'      => $mipos_dormido['dir'],
				'columnas' => MIPOS_Inventory::dormant_columns(),
				'arg'      => 'dor_por',
				'arg_pag'  => 'dor_pag',
				'ancla'    => 'mipos-dormido',
				);

				// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
				echo MIPOS_Admin::sort_chips( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				array_merge( $mipos_dor_orden, array( 'etiquetas' => wp_list_pluck( $mipos_dor_th, 0 ) ) )
				);
				?>

				<table class="wp-list-table widefat striped mipos-cards mipos-reponer">
					<thead>
						<tr>
							<?php
							foreach ( $mipos_dor_th as $mipos_clave => $mipos_col ) {
								// Armado en MIPOS_Admin con esc_html() y esc_url() en cada hueco.
								echo MIPOS_Admin::sort_th( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									array_merge( $mipos_dor_orden, array( 'etiqueta' => $mipos_col[0], 'clave' => $mipos_clave, 'clase' => $mipos_col[1] ) )
								);
							}
							?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $mipos_dormido['filas'] as $mipos_fila ) : ?>
							<?php $mipos_editar = get_edit_post_link( $mipos_fila['id'] ); ?>
							<tr>
								<td>
									<?php if ( $mipos_editar ) : ?>
										<a href="<?php echo esc_url( $mipos_editar ); ?>"><?php echo esc_html( $mipos_fila['nombre'] ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $mipos_fila['nombre'] ); ?>
									<?php endif; ?>
								</td>
								<td class="mipos-num" data-colname="<?php esc_attr_e( 'Stock', 'mipos' ); ?>">
									<?php echo esc_html( wc_stock_amount( $mipos_fila['stock'] ) ); ?>
								</td>
								<td class="mipos-num" data-colname="<?php esc_attr_e( 'Costo', 'mipos' ); ?>">
									<?php echo esc_html( $mipos_fila['costo'] ? mipos_price_text( $mipos_fila['costo'] ) : '—' ); ?>
								</td>
								<td class="mipos-num" data-colname="<?php esc_attr_e( 'Plata parada', 'mipos' ); ?>">
									<?php if ( $mipos_fila['parado'] > 0 ) : ?>
										<strong><?php echo esc_html( mipos_price_text( $mipos_fila['parado'] ) ); ?></strong>
									<?php else : ?>
										<span class="mipos-hint"><?php esc_html_e( 'sin costo', 'mipos' ); ?></span>
									<?php endif; ?>
								</td>
								<td class="mipos-num" data-colname="<?php esc_attr_e( 'Precio', 'mipos' ); ?>">
									<?php echo esc_html( $mipos_fila['precio'] ? mipos_price_text( $mipos_fila['precio'] ) : '—' ); ?>
								</td>
								<td class="mipos-num" data-colname="<?php esc_attr_e( 'Última venta', 'mipos' ); ?>">
									<?php
									echo esc_html(
										$mipos_fila['ultima_venta']
											? mysql2date( 'd/m/Y', $mipos_fila['ultima_venta'] )
											: __( 'nunca', 'mipos' )
									);
									?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<?php if ( $mipos_dormido['sin_costo'] > 0 ) : ?>
					<p class="mipos-hint">
						<?php
						printf(
							/* translators: cuántos productos no tienen costo anotado */
							esc_html( _n( '%d de estos no tiene costo anotado, así que no suma al total.', '%d de estos no tienen costo anotado, así que no suman al total.', $mipos_dormido['sin_costo'], 'mipos' ) ),
							(int) $mipos_dormido['sin_costo']
						);
						?>
					</p>
				<?php endif; ?>

				<?php
				// Su propio parámetro de página: con el `paged` pelado se lo
				// pelearía con "qué reponer", que está en esta misma pantalla.
				MIPOS_Admin::pager(
					$mipos_dormido['total'],
					$mipos_dormido['limite'],
					$mipos_dormido['pagina'],
					'mipos-dormido',
					'dor_pag'
				);
				?>
			<?php endif; ?>

			<p class="mipos-reponer__pie">
				<a class="button" href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-catalogo' ) ); ?>"><?php esc_html_e( 'Ir al Catálogo', 'mipos' ); ?></a>

				<a
					class="button"
					href="<?php echo esc_url( MIPOS_Dormant_Doc::url( $mipos_dormido['dias'] ) ); ?>"
					target="_blank"
					rel="noopener"
				><?php esc_html_e( 'Lista para imprimir (PDF)', 'mipos' ); ?></a>
			</p>
		</section>
	<?php endif; ?>

	<section class="mipos-panel">
		<h2><?php esc_html_e( 'Inventario', 'mipos' ); ?></h2>
		<p class="mipos-hint">
			<?php esc_html_e( 'Lo que tienes en bodega hoy, con su costo y su precio de venta. No depende del período elegido arriba: es una foto del momento.', 'mipos' ); ?>
		</p>
		<p>
			<a class="button button-primary" target="_blank" rel="noopener" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mipos_inventory_report' ), 'mipos_inventory_report' ) ); ?>">
				<?php esc_html_e( 'Informe de inventario (PDF)', 'mipos' ); ?>
			</a>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mipos_inventory_csv' ), 'mipos_inventory_csv' ) ); ?>">
				<?php esc_html_e( 'Informe de inventario (CSV/Excel)', 'mipos' ); ?>
			</a>
		</p>
		<p class="mipos-hint">
			<?php esc_html_e( 'Los dos traen lo mismo: el PDF se abre en una pestaña y ahí el botón "Guardar como PDF" usa la impresión del navegador; el CSV se abre con Excel para ordenar o filtrar.', 'mipos' ); ?>
		</p>
	</section>

	</div>

	<p class="mipos-hint">
		<?php esc_html_e( 'Ganancia bruta = venta menos el costo de la mercadería vendida. La utilidad final le resta además los gastos operativos del período. La compra de mercadería no se resta aparte: ya está contada en el costo de lo vendido.', 'mipos' ); ?>
	</p>

	<?php
	$mipos_hidden = MIPOS_Expenses::totals( $mipos_period['from'], $mipos_period['to'] );

	if ( $mipos_hidden['imported'] > 0 ) :
		?>
		<p class="mipos-hint">
			<?php
			printf(
				/* translators: 1: imported expenses amount, 2: link to the history screen */
				esc_html__( 'En este período hay además %1$s en gastos que vienen del sistema anterior. No se restan acá porque sus ventas tampoco están en este reporte: las encuentras en %2$s.', 'mipos' ),
				esc_html( mipos_price_text( $mipos_hidden['imported'] ) ),
				'<a href="' . esc_url( MIPOS_Modal::url( 'mipos-historico' ) ) . '">' . esc_html__( 'Histórico', 'mipos' ) . '</a>'
			);
			?>
		</p>
	<?php endif; ?>

	<?php if ( $mipos_hidden['withdrawals'] > 0 ) : ?>
		<p class="mipos-hint">
			<?php
			printf(
				/* translators: 1: withdrawn amount, 2: link to the expenses screen */
				esc_html__( 'También saliste %1$s de la caja en retiros de efectivo. No se restan de la ganancia porque esa plata sigue siendo del negocio: solo cambió de lugar. Sí bajan el efectivo del corte de caja, y los ves en %2$s.', 'mipos' ),
				esc_html( mipos_price_text( $mipos_hidden['withdrawals'] ) ),
				'<a href="' . esc_url( MIPOS_Modal::url( 'mipos-gastos' ) ) . '">' . esc_html__( 'Gastos', 'mipos' ) . '</a>'
			);
			?>
		</p>
	<?php endif; ?>
</div>
