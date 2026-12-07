<?php
/**
 * Pantalla del punto de venta.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap mipos-wrap">

	<div class="mipos-topbar">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Punto de venta', 'mipos' ); ?></h1>
		<?php
		// Abre la pantalla de Gastos tal cual, en una ventana encima: sin salir
		// de la venta y sin duplicar el formulario.
		?>
		<a
			class="page-title-action mipos-modal-trigger"
			href="<?php echo esc_url( admin_url( 'admin.php?page=mipos-gastos&nuevo=1' ) ); ?>"
			data-mipos-title="<?php esc_attr_e( 'Anotar un gasto', 'mipos' ); ?>"
		><?php esc_html_e( '+ Gasto', 'mipos' ); ?></a>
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
		<?php
		// El cambio va con estos tres y no con los botones del cobro: es de los
		// que **empiezan** algo. No necesita carrito — primero se carga lo que el
		// cliente trae de vuelta y después se escanea lo que se lleva, que es el
		// orden en que pasa en el mostrador.
		//
		// Es un botón y no un enlace como los otros tres: su ventana la dibuja
		// `pos.js` con lo que devuelve `/returnable`, no es otra pantalla metida
		// dentro.
		?>
		<button type="button" class="page-title-action" id="mipos-cambio-open"><?php esc_html_e( 'Cambio de producto', 'mipos' ); ?></button>
		<p class="mipos-hint mipos-only-desk"><?php esc_html_e( 'Escanea con el lector o escribe el código y pulsa Enter. Si el cursor se salió del campo, la tecla F3 lo devuelve. ¿No tienes el lector a mano? Abre esta misma pantalla desde el teléfono: ahí el botón Escáner lee el código con la cámara.', 'mipos' ); ?></p>
		<p class="mipos-hint mipos-only-phone">
			<?php esc_html_e( 'Escribe el código o el nombre y toca el producto en la lista.', 'mipos' ); ?>
			<?php // Lo esconde `pos.js` en cuanto el botón Escáner sí aparece. ?>
			<span id="mipos-venta-camara-no"><?php esc_html_e( 'Para leer el código con la cámara hace falta Android con Chrome o Edge.', 'mipos' ); ?></span>
		</p>
	</div>

	<div id="mipos-alert" class="mipos-alert" role="status" aria-live="polite" hidden></div>

	<div class="mipos-layout">

		<section class="mipos-panel mipos-panel--cart">
			<?php
			// Las ventas apartadas. Se dibuja sola desde `pos.js`; va encima del
			// buscador porque es lo primero que hay que ver al volver al
			// mostrador, antes de empezar a escanear la siguiente.
			?>
			<div id="mipos-esperas" class="mipos-esperas" hidden></div>

			<?php
			// Los botones de lo que más se vende. Se dibuja solo desde `pos.js` con lo
			// que viene en `MIPOS.rapidos`, ya calculado en PHP: cero peticiones al
			// abrir la pantalla.
			//
			// Va ENCIMA del buscador, pegado a la tira de esperas: lo que más se vende
			// es justamente lo que no tiene código de barras, así que el toque tiene
			// que estar antes que el campo de escaneo y no debajo del todo.
			?>
			<div id="mipos-rapidos" class="mipos-rapidos" hidden></div>

			<form id="mipos-scan-form" class="mipos-scan" autocomplete="off">
				<label class="screen-reader-text" for="mipos-scan"><?php esc_html_e( 'Código de barras', 'mipos' ); ?></label>
				<input type="text" id="mipos-scan" placeholder="<?php esc_attr_e( 'Código de barras, SKU o nombre…', 'mipos' ); ?>" enterkeyhint="search">
				<div class="mipos-scan__actions" id="mipos-scan-actions">
					<button type="button" class="button" data-mipos-quick-add title="<?php esc_attr_e( 'Crear un producto que todavía no existe', 'mipos' ); ?>"><?php esc_html_e( '+ Producto', 'mipos' ); ?></button>
					<button type="button" class="button" id="mipos-libre-open" title="<?php esc_attr_e( 'Cobrar algo que no es un producto del catálogo', 'mipos' ); ?>"><?php esc_html_e( '+ Cobro libre', 'mipos' ); ?></button>
					<?php
					// Lo enciende `pos.js` si el navegador trae `BarcodeDetector`.
					// Donde no puede no se deja un botón que falla al tocarlo; lo
					// que se dice dónde sí funciona son las líneas de ayuda de
					// arriba, para que la función no quede invisible.
					?>
					<button type="button" class="button" id="mipos-venta-escanear" title="<?php esc_attr_e( 'Leer el código con la cámara del teléfono', 'mipos' ); ?>" hidden><?php esc_html_e( 'Escáner', 'mipos' ); ?></button>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Agregar', 'mipos' ); ?></button>
				</div>
			</form>

			<div id="mipos-results" class="mipos-results" hidden></div>

			<table class="mipos-cart">
				<thead>
					<tr>
						<th class="col-name"><?php esc_html_e( 'Producto', 'mipos' ); ?></th>
						<th class="col-qty"><?php esc_html_e( 'Cant.', 'mipos' ); ?></th>
						<th class="col-price"><?php esc_html_e( 'Precio', 'mipos' ); ?></th>
						<th class="col-total"><?php esc_html_e( 'Total', 'mipos' ); ?></th>
						<th class="col-actions"><span class="screen-reader-text"><?php esc_html_e( 'Acciones', 'mipos' ); ?></span></th>
					</tr>
				</thead>
				<tbody id="mipos-cart-body"></tbody>
			</table>

			<p id="mipos-cart-empty" class="mipos-empty"><?php esc_html_e( 'Escanea un código para empezar la venta.', 'mipos' ); ?></p>
		</section>

		<aside class="mipos-panel mipos-panel--checkout">
			<div class="mipos-checkout__cols">

			<div class="mipos-checkout__col">
			<div class="mipos-field">
				<label for="mipos-customer-search"><?php esc_html_e( 'Cliente', 'mipos' ); ?></label>
				<input type="text" id="mipos-customer-search" placeholder="<?php esc_attr_e( 'Buscar por nombre o teléfono…', 'mipos' ); ?>" autocomplete="off">
				<div id="mipos-customer-results" class="mipos-results mipos-results--inline" hidden></div>
				<div id="mipos-customer-selected" class="mipos-customer" hidden>
					<div>
						<strong id="mipos-customer-name"></strong>
						<span id="mipos-customer-meta" class="mipos-hint"></span>
					</div>
					<div class="mipos-customer__acciones">
						<button type="button" class="button button-small" id="mipos-pay-open" hidden><?php esc_html_e( 'Abonar', 'mipos' ); ?></button>
						<?php
						// Prestar plata: sube la deuda como un fiado, pero sin
						// mercadería. Sale donde están las otras acciones del cliente
						// porque, como abonar, necesita uno elegido.
						?>
						<button type="button" class="button button-small" id="mipos-loan-open" hidden><?php esc_html_e( 'Prestar', 'mipos' ); ?></button>
						<button type="button" class="button-link" id="mipos-customer-clear"><?php esc_html_e( 'Quitar', 'mipos' ); ?></button>
					</div>
				</div>
				<button type="button" class="button-link" id="mipos-customer-new"><?php esc_html_e( '+ Cliente nuevo', 'mipos' ); ?></button>
			</div>

			<div class="mipos-field">
				<label for="mipos-discount"><?php esc_html_e( 'Descuento', 'mipos' ); ?></label>
				<input type="number" id="mipos-discount" min="0" step="any" value="0" inputmode="decimal">
			</div>

			<div class="mipos-totals">
				<div class="mipos-total-row">
					<span><?php esc_html_e( 'Subtotal', 'mipos' ); ?></span>
					<span id="mipos-subtotal">—</span>
				</div>
				<div class="mipos-total-row mipos-total-row--big">
					<span><?php esc_html_e( 'Total', 'mipos' ); ?></span>
					<span id="mipos-total">—</span>
				</div>
				<?php
				// Con un cambio cargado, "Total" deja de ser lo que se cobra: se le
				// resta lo que trae de vuelta y lo que hay que pedirle es la
				// diferencia. Las tres filas se ven juntas para que la resta esté a
				// la vista y nadie cobre el total por error.
				?>
				<div class="mipos-total-row mipos-cambio-row" id="mipos-cambio-row" hidden>
					<span id="mipos-cambio-rotulo"><?php esc_html_e( 'Trae de vuelta', 'mipos' ); ?></span>
					<span id="mipos-cambio-monto">—</span>
				</div>
				<div class="mipos-total-row mipos-total-row--big" id="mipos-pagar-row" hidden>
					<span id="mipos-pagar-rotulo"><?php esc_html_e( 'A pagar', 'mipos' ); ?></span>
					<span id="mipos-pagar">—</span>
				</div>
				<?php
				// Mientras el carrito traiga una cotización, se dice acá —donde se
				// cobra— y no solo en el cartel de arriba, que se tapa con la
				// siguiente pantalla. Con su botón para soltarla: cobrar es lo que
				// la marca como vendida, así que tiene que poder verse y deshacerse
				// justo antes.
				?>
				<div class="mipos-total-row mipos-cotiza-row" id="mipos-cotiza-row" hidden>
					<span>
						<?php esc_html_e( 'Al cobrar se cierra', 'mipos' ); ?>
						<strong id="mipos-cotiza-num"></strong>
					</span>
					<button type="button" class="button-link mipos-cotiza-soltar" id="mipos-cotiza-soltar"><?php esc_html_e( 'Soltar', 'mipos' ); ?></button>
				</div>

				<?php
				// Lo que hay que pedirle de verdad cuando el redondeo está puesto.
				// Se ve solo si cambia algo, y dice cuánto es el ajuste: un número
				// distinto del total sin explicación es un número que no se cobra.
				?>
				<div class="mipos-total-row mipos-total-row--big mipos-cobrar-row" id="mipos-cobrar-row" hidden>
					<span>
						<?php esc_html_e( 'Se cobra', 'mipos' ); ?>
						<span class="mipos-hint" id="mipos-redondeo-nota"></span>
					</span>
					<span id="mipos-cobrar">—</span>
				</div>
			</div>
			</div><!-- /col -->

			<div class="mipos-checkout__col">
			<div class="mipos-field">
				<span class="mipos-label"><?php esc_html_e( 'Forma de pago', 'mipos' ); ?></span>
				<div class="mipos-methods">
					<?php foreach ( mipos_payment_methods() as $key => $label ) : ?>
						<label class="mipos-method">
							<input type="radio" name="mipos_payment" value="<?php echo esc_attr( $key ); ?>" <?php checked( 'cash', $key ); ?>>
							<span><?php echo esc_html( $label ); ?></span>
						</label>
					<?php endforeach; ?>
					<?php
					// "Repartido" va con las formas de pago porque en el mostrador es
					// una más ("te pago la mitad en efectivo y la mitad por
					// transferencia"), pero **no es una forma de pago**: es el aviso
					// de que vienen varias. Por eso el valor no sale de
					// mipos_payment_methods() sino de la constante — ver trampa 69.
					?>
					<label class="mipos-method">
						<input type="radio" name="mipos_payment" value="<?php echo esc_attr( MIPOS_Order::MIXED ); ?>">
						<span><?php esc_html_e( 'Repartido (dos o más)', 'mipos' ); ?></span>
					</label>
				</div>

				<?php
				// El cascarón va en PHP y las filas en JavaScript: así el bloque
				// existe antes de que cargue el script y no parpadea al entrar.
				?>
				<div class="mipos-mixto" id="mipos-mixto" hidden>
					<p class="mipos-hint" id="mipos-mixto-cambio" hidden></p>
					<div id="mipos-mixto-filas"></div>
					<div class="mipos-mixto__pie">
						<button type="button" class="button-link" id="mipos-mixto-add"><?php esc_html_e( '+ Otra forma', 'mipos' ); ?></button>
						<span class="mipos-mixto__falta" id="mipos-mixto-falta"></span>
					</div>
				</div>
			</div>

			<div class="mipos-field">
				<label for="mipos-fecha"><?php esc_html_e( 'Día de la venta', 'mipos' ); ?></label>
				<input type="date" id="mipos-fecha" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" value="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
				<p class="mipos-hint" id="mipos-fecha-aviso" hidden></p>
			</div>

			</div><!-- /col -->

			<div class="mipos-checkout__col">
			<div class="mipos-field" id="mipos-cash-field">
				<label for="mipos-cash"><?php esc_html_e( 'Paga con', 'mipos' ); ?></label>
				<input type="number" id="mipos-cash" min="0" step="any" placeholder="0" inputmode="decimal">
				<p class="mipos-hint" id="mipos-change"></p>
			</div>

			<div class="mipos-field">
				<label for="mipos-note"><?php esc_html_e( 'Nota (opcional)', 'mipos' ); ?></label>
				<input type="text" id="mipos-note" placeholder="<?php esc_attr_e( 'Ej: entrega el sábado', 'mipos' ); ?>">
			</div>

			<button type="button" class="button button-primary button-hero mipos-checkout" id="mipos-checkout" disabled>
				<?php esc_html_e( 'Cobrar', 'mipos' ); ?>
			</button>

			<?php
			// Los atajos, solo en el computador: en el teléfono no hay teclas de
			// función y la línea sería ruido. Se esconde con CSS, no con PHP,
			// porque el ancho lo sabe el navegador y no el servidor.
			?>
			<p class="mipos-hint mipos-atajos mipos-only-desk">
				<?php esc_html_e( 'Atajos: F2 cobrar · F3 escanear · F4 cliente · F8 fiado · F9 cámara', 'mipos' ); ?>
			</p>
			<?php
			// Dejar en espera y cotizar se parecen, pero no son lo mismo: la
			// cotización es un documento para el cliente, con número y hoja
			// imprimible; la espera es el carrito de quien fue a buscar plata.
			?>
			<button type="button" class="button" id="mipos-cotizar" disabled><?php esc_html_e( 'Guardar cotización', 'mipos' ); ?></button>

			<?php
			// Las dos que sacan el carrito de en medio van juntas en una línea: una lo
			// guarda para después y la otra lo tira.
			?>
			<div class="mipos-venta__fila">
				<button type="button" class="button" id="mipos-espera" disabled><?php esc_html_e( 'Dejar en espera', 'mipos' ); ?></button>
				<button type="button" class="button-link mipos-clear" id="mipos-clear"><?php esc_html_e( 'Vaciar carrito', 'mipos' ); ?></button>
			</div>
			</div><!-- /col -->

			</div><!-- /cols -->
		</aside>
	</div>

	<div id="mipos-last-sale" class="mipos-last-sale" hidden></div>

	<!-- Barra fija del teléfono: se esconde sola cuando el botón Cobrar ya se ve. -->
	<div id="mipos-bar" class="mipos-bar" hidden>
		<div class="mipos-bar__sum">
			<span id="mipos-bar-count" class="mipos-bar__count"></span>
			<strong id="mipos-bar-total">—</strong>
		</div>
		<button type="button" class="button button-primary" id="mipos-bar-go"><?php esc_html_e( 'Ir a cobrar', 'mipos' ); ?></button>
	</div>

	<!-- Cobro libre: una línea escrita a mano, sin producto de WooCommerce.
	     Para lo que se cobra una vez y no vale la pena tener en el catálogo
	     (impresión de stickers, un arreglo, un servicio). -->
	<!-- Cambio de producto: trae algo de una boleta vieja y se lleva otra cosa.
	     Las dos mitades se registran enteras —la devolución y la venta— y al
	     cliente se le cobra solo la diferencia. Va acá y no en Ventas porque la
	     mitad que falta es un carrito, y el carrito vive en esta pantalla. -->
	<div id="mipos-cambio-modal" class="mipos-modal" hidden>
		<div class="mipos-modal__box" role="dialog" aria-modal="true" aria-labelledby="mipos-cambio-title">
			<h2 id="mipos-cambio-title"><?php esc_html_e( 'Cambio de producto', 'mipos' ); ?></h2>
			<p class="mipos-hint"><?php esc_html_e( 'Escribe el número de la boleta con la que se llevó lo que trae de vuelta. Después escanea lo que se lleva ahora y se cobra la diferencia.', 'mipos' ); ?></p>

			<div class="mipos-field">
				<label for="mipos-cambio-num"><?php esc_html_e( 'Nº de boleta', 'mipos' ); ?></label>
				<div class="mipos-field-row">
					<input type="number" id="mipos-cambio-num" min="1" step="1" inputmode="numeric" placeholder="<?php esc_attr_e( 'Ej: 10429', 'mipos' ); ?>">
					<button type="button" class="button" id="mipos-cambio-buscar"><?php esc_html_e( 'Buscar', 'mipos' ); ?></button>
				</div>
				<p class="mipos-hint" id="mipos-cambio-aviso"></p>
			</div>

			<div id="mipos-cambio-venta" hidden>
				<p class="mipos-hint" id="mipos-cambio-datos"></p>

				<table class="mipos-cambio-lineas">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Producto', 'mipos' ); ?></th>
							<th class="mipos-cambio-num"><?php esc_html_e( 'Quedan', 'mipos' ); ?></th>
							<th class="mipos-cambio-num"><?php esc_html_e( 'Trae', 'mipos' ); ?></th>
						</tr>
					</thead>
					<tbody id="mipos-cambio-filas"></tbody>
				</table>

				<div class="mipos-field">
					<span class="mipos-label"><?php esc_html_e( 'Lo que trae de vuelta', 'mipos' ); ?></span>
					<div class="mipos-methods">
						<label class="mipos-method">
							<input type="radio" name="mipos_cambio_stock" value="vuelve" checked>
							<span><?php esc_html_e( 'Vuelve a la repisa', 'mipos' ); ?></span>
						</label>
						<label class="mipos-method">
							<input type="radio" name="mipos_cambio_stock" value="merma">
							<span><?php esc_html_e( 'No sirve: se perdió', 'mipos' ); ?></span>
						</label>
					</div>
				</div>

				<div class="mipos-total-row mipos-total-row--big">
					<span><?php esc_html_e( 'Se le abona', 'mipos' ); ?></span>
					<span id="mipos-cambio-total">—</span>
				</div>
			</div>

			<div class="mipos-modal__actions">
				<button type="button" class="button" id="mipos-cambio-cancel"><?php esc_html_e( 'Cancelar', 'mipos' ); ?></button>
				<button type="button" class="button button-primary" id="mipos-cambio-ok" disabled><?php esc_html_e( 'Cargar el cambio', 'mipos' ); ?></button>
			</div>
		</div>
	</div>

	<div id="mipos-libre-modal" class="mipos-modal" hidden>
		<div class="mipos-modal__box" role="dialog" aria-modal="true" aria-labelledby="mipos-libre-title">
			<h2 id="mipos-libre-title"><?php esc_html_e( 'Cobro libre', 'mipos' ); ?></h2>
			<p class="mipos-hint"><?php esc_html_e( 'Se agrega al carrito como una línea más. No crea un producto ni mueve el stock.', 'mipos' ); ?></p>

			<div class="mipos-field">
				<label for="mipos-libre-nombre"><?php esc_html_e( 'Qué se cobra', 'mipos' ); ?></label>
				<input type="text" id="mipos-libre-nombre" placeholder="<?php esc_attr_e( 'Ej: impresión y corte de stickers', 'mipos' ); ?>">
			</div>

			<div class="mipos-field-row">
				<div class="mipos-field">
					<label for="mipos-libre-precio"><?php esc_html_e( 'Precio', 'mipos' ); ?></label>
					<input type="number" id="mipos-libre-precio" min="0" step="any" inputmode="decimal" placeholder="0">
				</div>

				<div class="mipos-field">
					<label for="mipos-libre-qty"><?php esc_html_e( 'Cantidad', 'mipos' ); ?></label>
					<input type="number" id="mipos-libre-qty" min="0" step="any" inputmode="decimal" value="1">
				</div>
			</div>

			<div class="mipos-field">
				<label for="mipos-libre-costo"><?php esc_html_e( 'Costo (opcional)', 'mipos' ); ?></label>
				<input type="number" id="mipos-libre-costo" min="0" step="any" inputmode="decimal" placeholder="0">
				<p class="mipos-hint"><?php esc_html_e( 'Lo que te costó a ti. Si lo dejas vacío queda en cero y esta venta aparecerá con 100% de margen en los reportes.', 'mipos' ); ?></p>
			</div>

			<div class="mipos-modal__actions">
				<button type="button" class="button" id="mipos-libre-cancel"><?php esc_html_e( 'Cancelar', 'mipos' ); ?></button>
				<button type="button" class="button button-primary" id="mipos-libre-save"><?php esc_html_e( 'Agregar al carrito', 'mipos' ); ?></button>
			</div>
		</div>
	</div>

	<!-- Cotización: lo que hay en el carrito, guardado sin vender ni mover
	     stock. El carrito NO se vacía: lo más común es cotizar y acto seguido
	     cobrar lo mismo. -->
	<div id="mipos-cotiza-modal" class="mipos-modal" hidden>
		<div class="mipos-modal__box" role="dialog" aria-modal="true" aria-labelledby="mipos-cotiza-title">
			<h2 id="mipos-cotiza-title"><?php esc_html_e( 'Guardar cotización', 'mipos' ); ?></h2>
			<p class="mipos-hint" id="mipos-cotiza-resumen"></p>

			<div class="mipos-field">
				<label for="mipos-cotiza-cliente"><?php esc_html_e( 'Para quién', 'mipos' ); ?></label>
				<input type="text" id="mipos-cotiza-cliente" placeholder="<?php esc_attr_e( 'Nombre del cliente', 'mipos' ); ?>">
				<p class="mipos-hint"><?php esc_html_e( 'No hace falta que sea un cliente del sistema.', 'mipos' ); ?></p>
			</div>

			<div class="mipos-field">
				<label for="mipos-cotiza-dias"><?php esc_html_e( 'Válida por (días)', 'mipos' ); ?></label>
				<input type="number" id="mipos-cotiza-dias" min="0" max="365" step="1" value="<?php echo esc_attr( MIPOS_Settings::get( 'quote_valid_days', 7 ) ); ?>">
			</div>

			<div class="mipos-field">
				<label for="mipos-cotiza-nota"><?php esc_html_e( 'Nota (opcional)', 'mipos' ); ?></label>
				<input type="text" id="mipos-cotiza-nota">
			</div>

			<div class="mipos-modal__actions">
				<button type="button" class="button" id="mipos-cotiza-cancel"><?php esc_html_e( 'Cancelar', 'mipos' ); ?></button>
				<button type="button" class="button button-primary" id="mipos-cotiza-save"><?php esc_html_e( 'Guardar cotización', 'mipos' ); ?></button>
			</div>
		</div>
	</div>

	<!-- Abono del fiado sin salir de la venta. -->
	<div id="mipos-pay-modal" class="mipos-modal" hidden>
		<div class="mipos-modal__box" role="dialog" aria-modal="true" aria-labelledby="mipos-pay-title">
			<h2 id="mipos-pay-title"><?php esc_html_e( 'Registrar abono', 'mipos' ); ?></h2>
			<p class="mipos-hint" id="mipos-pay-who"></p>

			<div class="mipos-field">
				<span class="mipos-label"><?php esc_html_e( 'Medio de pago', 'mipos' ); ?></span>
				<div class="mipos-methods">
					<?php foreach ( mipos_payment_methods() as $mipos_key => $mipos_label ) : ?>
						<?php if ( 'fiado' === $mipos_key ) : continue; endif; ?>
						<label class="mipos-method">
							<input type="radio" name="mipos_pay_method" value="<?php echo esc_attr( $mipos_key ); ?>" <?php checked( 'cash', $mipos_key ); ?>>
							<span><?php echo esc_html( $mipos_label ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="mipos-field">
				<label for="mipos-pay-amount"><?php esc_html_e( 'Monto que entrega', 'mipos' ); ?></label>
				<input type="number" id="mipos-pay-amount" min="0" step="any" inputmode="decimal" placeholder="0">
				<p class="mipos-hint" id="mipos-pay-change"></p>
			</div>

			<div class="mipos-field">
				<label for="mipos-pay-fecha"><?php esc_html_e( 'Día del abono', 'mipos' ); ?></label>
				<?php
				// Como el préstamo: si se anota al día siguiente, la plata entró al
				// cajón el día anterior y el corte de ese día tiene que contarla.
				?>
				<input type="date" id="mipos-pay-fecha" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" value="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
				<p class="mipos-hint" id="mipos-pay-fecha-aviso" hidden></p>
			</div>

			<div class="mipos-field">
				<label for="mipos-pay-note"><?php esc_html_e( 'Nota (opcional)', 'mipos' ); ?></label>
				<input type="text" id="mipos-pay-note">
			</div>

			<div class="mipos-modal__actions">
				<button type="button" class="button" id="mipos-pay-cancel"><?php esc_html_e( 'Cancelar', 'mipos' ); ?></button>
				<button type="button" class="button button-primary" id="mipos-pay-save"><?php esc_html_e( 'Registrar abono', 'mipos' ); ?></button>
			</div>
		</div>
	</div>

	<div id="mipos-loan-modal" class="mipos-modal" hidden>
		<div class="mipos-modal__box" role="dialog" aria-modal="true" aria-labelledby="mipos-loan-title">
			<h2 id="mipos-loan-title"><?php esc_html_e( 'Prestar plata', 'mipos' ); ?></h2>
			<p class="mipos-hint" id="mipos-loan-who"></p>

			<div class="mipos-field">
				<span class="mipos-label"><?php esc_html_e( 'Cómo se la entregas', 'mipos' ); ?></span>
				<div class="mipos-methods">
					<?php foreach ( mipos_payment_methods() as $mipos_key => $mipos_label ) : ?>
						<?php if ( 'fiado' === $mipos_key ) : continue; endif; ?>
						<label class="mipos-method">
							<input type="radio" name="mipos_loan_method" value="<?php echo esc_attr( $mipos_key ); ?>" <?php checked( 'cash', $mipos_key ); ?>>
							<span><?php echo esc_html( $mipos_label ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
				<p class="mipos-hint"><?php esc_html_e( 'En efectivo la plata sale del cajón y el corte de caja lo descuenta. Por transferencia o tarjeta sale del banco, y la caja no se mueve.', 'mipos' ); ?></p>
			</div>

			<div class="mipos-field">
				<label for="mipos-loan-amount"><?php esc_html_e( 'Cuánto le prestas', 'mipos' ); ?></label>
				<input type="number" id="mipos-loan-amount" min="0" step="any" inputmode="decimal" placeholder="0">
				<?php
				// Los montos de siempre, para no teclear en el mostrador. Los
				// pone el JS con la moneda ya formateada.
				?>
				<div class="mipos-loan__rapidos" id="mipos-loan-rapidos"></div>
				<p class="mipos-hint" id="mipos-loan-saldo"></p>
			</div>

			<div class="mipos-field">
				<label for="mipos-loan-fecha"><?php esc_html_e( 'Día del préstamo', 'mipos' ); ?></label>
				<?php
				// El préstamo no siempre se anota el día que pasó. El tope y el valor
				// los vuelve a poner el JS al abrir la ventana, porque la página puede
				// llevar horas abierta y haber cambiado el día.
				?>
				<input type="date" id="mipos-loan-fecha" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" value="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
				<p class="mipos-hint" id="mipos-loan-fecha-aviso" hidden></p>
			</div>

			<div class="mipos-field">
				<label for="mipos-loan-note"><?php esc_html_e( 'Nota (opcional)', 'mipos' ); ?></label>
				<input type="text" id="mipos-loan-note" placeholder="<?php esc_attr_e( 'Ej: para la micro', 'mipos' ); ?>">
			</div>

			<div class="mipos-modal__actions">
				<button type="button" class="button" id="mipos-loan-cancel"><?php esc_html_e( 'Cancelar', 'mipos' ); ?></button>
				<button type="button" class="button button-primary" id="mipos-loan-save"><?php esc_html_e( 'Registrar préstamo', 'mipos' ); ?></button>
			</div>
		</div>
	</div>

	<div id="mipos-modal" class="mipos-modal" hidden>
		<div class="mipos-modal__box" role="dialog" aria-modal="true" aria-labelledby="mipos-modal-title">
			<h2 id="mipos-modal-title"><?php esc_html_e( 'Cliente nuevo', 'mipos' ); ?></h2>
			<div class="mipos-field">
				<label for="mipos-new-name"><?php esc_html_e( 'Nombre', 'mipos' ); ?></label>
				<input type="text" id="mipos-new-name">
			</div>
			<div class="mipos-field">
				<label for="mipos-new-phone"><?php esc_html_e( 'Teléfono', 'mipos' ); ?></label>
				<input type="tel" id="mipos-new-phone" inputmode="tel">
			</div>
			<div class="mipos-field">
				<label class="mipos-check">
					<input type="checkbox" id="mipos-new-credit">
					<span><?php esc_html_e( 'Permitir fiado', 'mipos' ); ?></span>
				</label>
			</div>
			<div class="mipos-field" id="mipos-new-limit-field" hidden>
				<label for="mipos-new-limit"><?php esc_html_e( 'Cupo máximo (0 = sin tope)', 'mipos' ); ?></label>
				<input type="number" id="mipos-new-limit" min="0" step="any" value="0" inputmode="decimal">
			</div>
			<div class="mipos-modal__actions">
				<button type="button" class="button" id="mipos-new-cancel"><?php esc_html_e( 'Cancelar', 'mipos' ); ?></button>
				<button type="button" class="button button-primary" id="mipos-new-save"><?php esc_html_e( 'Guardar cliente', 'mipos' ); ?></button>
			</div>
		</div>
	</div>
</div>
