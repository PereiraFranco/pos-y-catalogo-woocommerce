<?php
/**
 * Comprobante de abono: el papel que se lleva el cliente cuando paga una parte
 * de lo que debe.
 *
 * Hasta ahora un abono no dejaba nada en la mano del cliente. La venta fiada sí
 * tiene boleta; el pago, que es la otra mitad de la misma conversación, no. Lo
 * único que quedaba era la palabra de los dos y una fila en la ficha.
 *
 * Va en **rollo y no en hoja A4** por dos razones concretas, las dos del
 * mostrador: la única impresora de la tienda es la térmica de 58 mm —una hoja
 * A4 ahí no se imprime, se deforma— y el cajón de dinero cuelga de esa
 * impresora por RJ11, así que **imprimir el comprobante abre el cajón** justo
 * cuando hay que guardar la plata que el cliente acaba de pasar. Los documentos
 * A4 del plugin (estado de cuenta, resumen del cliente) son para mandar; este
 * es para entregar.
 *
 * Para mandarlo igual, lleva los mismos botones de imagen que los A4: el
 * documento se envuelve en `.hoja` con una `.barra`, que es lo único que
 * `doc.js` necesita para ofrecer "Descargar imagen" y "Compartir".
 *
 * La geometría de impresión sale de los MISMOS ajustes que la boleta y del
 * mismo `MIPOS_Receipt::content_width()`: el ancho del área imprimible y el
 * margen izquierdo que la térmica necesita porque no imprime en el borde del
 * papel. El CSS está escrito aparte y no compartido con la boleta a propósito:
 * ahí la hoja es el propio `<body>` y acá es un `.hoja` dentro, porque
 * `html2canvas` necesita un elemento al que agarrarse. Lo que decide los
 * milímetros es una sola función; lo que cambia es a qué selector se le pegan.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Arma e imprime el comprobante de un abono.
 */
class MIPOS_Payment_Doc {

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_post_mipos_payment_receipt', array( $this, 'output' ) );
	}

	/**
	 * URL firmada del comprobante de un movimiento.
	 *
	 * El nonce va atado al movimiento, como el de la boleta va atado al pedido:
	 * una URL no sirve para ver el abono de otro cliente.
	 *
	 * Sin `wp_nonce_url()` y con los extras DEBAJO, por lo mismo que en
	 * `MIPOS_Receipt::url()`: esa función devuelve la URL escapada para HTML y
	 * esta también viaja por JSON hasta el POS, donde esa forma rompe el nonce.
	 * Y un extra que pise `entry_id` firmaría un movimiento y pediría otro.
	 *
	 * @param int   $entry_id Movimiento del libro.
	 * @param array $extra    Parámetros de más, por ejemplo `auto`.
	 * @return string
	 */
	public static function url( $entry_id, $extra = array() ) {
		return add_query_arg(
			array_merge(
				$extra,
				array(
					'action'   => 'mipos_payment_receipt',
					'entry_id' => (int) $entry_id,
					'_wpnonce' => wp_create_nonce( 'mipos_payment_receipt_' . (int) $entry_id ),
				)
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Todo lo que necesita el comprobante.
	 *
	 * El saldo de antes y el de después se calculan **por orden de anotación**
	 * (`id`), no por fecha: lo que el comprobante promete es "cuando registré
	 * esto, tu cuenta quedó en tanto". Con un abono fechado hacia atrás las dos
	 * cuentas no dan lo mismo, y la que se puede sostener frente al cliente es
	 * la del momento en que se anotó, que es la que él vio en pantalla.
	 *
	 * @param int $entry_id Movimiento.
	 * @return array|null Null si no existe o no es un abono.
	 */
	public static function data( $entry_id ) {
		$entry = MIPOS_Ledger::entry( $entry_id );

		if ( ! $entry || 'payment' !== $entry->type ) {
			return null;
		}

		$customer = MIPOS_Customers::get( $entry->customer_id );

		if ( ! $customer ) {
			return null;
		}

		$monto   = abs( (float) $entry->amount );
		$despues = MIPOS_Ledger::balance_at( (int) $entry->customer_id, (int) $entry->id );
		$vendedor = (int) $entry->created_by ? get_userdata( (int) $entry->created_by ) : null;

		return array(
			'entry'    => $entry,
			'customer' => $customer,
			'amount'   => $monto,
			'before'   => mipos_round( $despues + $monto ),
			'after'    => $despues,
			// El de hoy, para cuando el comprobante se reimprime meses después:
			// si desde entonces compró o abonó, el papel tiene que decirlo o
			// parecerá que la cuenta sigue en el número de aquel día.
			'today'    => MIPOS_Customers::balance( (int) $entry->customer_id ),
			'seller'   => $vendedor ? $vendedor->display_name : '',
		);
	}

	/**
	 * Entrega el comprobante.
	 */
	public function output() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para ver este comprobante.', 'mipos' ) );
		}

		$entry_id = isset( $_GET['entry_id'] ) ? absint( $_GET['entry_id'] ) : 0;

		check_admin_referer( 'mipos_payment_receipt_' . $entry_id );

		$datos = self::data( $entry_id );

		if ( ! $datos ) {
			wp_die( esc_html__( 'Ese abono ya no existe.', 'mipos' ) );
		}

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );

		// `auto` manda sobre el ajuste y en los dos sentidos, igual que en la
		// boleta: "Ver" no dispara el diálogo de impresión e "Imprimir" sí,
		// porque el marco escondido depende de que el documento se mande a
		// imprimir solo. Sin el parámetro, lo que digan los ajustes.
		$args = array();

		if ( isset( $_GET['auto'] ) ) {
			$args['auto'] = '1' === $_GET['auto'];
		}

		$this->render( $datos, $args );
		exit;
	}

	/**
	 * Dibuja el comprobante.
	 *
	 * @param array $datos Ver data().
	 * @param array $args  auto (bool) para forzar o apagar la impresión sola.
	 */
	private function render( $datos, $args = array() ) {
		$settings = MIPOS_Settings::all();

		$args = wp_parse_args(
			$args,
			array(
				'auto' => 'yes' === $settings['receipt_auto'],
			)
		);

		$entry    = $datos['entry'];
		$cliente  = $datos['customer'];
		$content  = MIPOS_Receipt::content_width( $settings['receipt_width'] );
		$ancho    = '58' === (string) $settings['receipt_width'] ? 58 : 80;
		$logo     = MIPOS_Settings::logo_url( 'medium' );
		$titulo   = __( 'Comprobante de abono', 'mipos' );
		$volver   = admin_url( 'admin.php?page=mipos-clientes&action=view&id=' . (int) $cliente->id );
		// Solo cuando de verdad cambió: si nadie compró ni abonó desde entonces
		// repetir el mismo número dos veces confunde más de lo que aclara.
		$mostrar_hoy = abs( $datos['today'] - $datos['after'] ) >= 0.5;
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo esc_html( sprintf( /* translators: número del abono */ __( 'Comprobante de abono #%s', 'mipos' ), $entry->id ) ); ?></title>
	<style>
		<?php
		// Mismo criterio que la boleta: "size: 58mm auto" suena razonable, pero
		// con un driver que no reconoce ese tamaño el navegador compone sobre
		// una hoja mucho más larga que el rollo y la impresora saca papel de
		// más. Por defecto el largo lo decide el driver.
		if ( 'css' === $settings['receipt_page'] ) :
			?>
			@page { size: <?php echo (int) $ancho; ?>mm auto; margin: 0; }
		<?php else : ?>
			@page { margin: 0; }
		<?php endif; ?>
		html { margin: 0; padding: 0; }
		* { box-sizing: border-box; }
		body {
			font: 12px/1.35 "Courier New", ui-monospace, monospace;
			width: <?php echo (int) $content; ?>mm;
			max-width: 100%;
			/* Las térmicas no imprimen en el borde mismo del papel: sin este
			   margen el comprobante sale cortado por la izquierda. Es el mismo
			   ajuste que la boleta, ya afinado en la tienda. */
			margin: 0 0 0 <?php echo (int) $settings['receipt_margin_left']; ?>mm;
			padding: 4mm 0 8mm;
			color: #000;
			background: #fff;
			-webkit-print-color-adjust: exact;
			print-color-adjust: exact;
		}
		.logo { text-align: center; margin-bottom: 4px; }
		.logo img {
			width: <?php echo (int) $settings['receipt_logo_width']; ?>%;
			max-width: 100%;
			height: auto;
			filter: grayscale(100%) contrast(120%);
		}
		h1 { font-size: 14px; margin: 0 0 2px; text-align: center; text-transform: uppercase; }
		h2 { font-size: 13px; margin: 6px 0 2px; text-align: center; text-transform: uppercase; }
		.c { text-align: center; }
		.muted { font-size: 11px; }
		.rule { border-top: 1px dashed #000; margin: 6px 0; }
		table { width: 100%; border-collapse: collapse; }
		td { padding: 1px 0; vertical-align: top; }
		td.amount { text-align: right; white-space: nowrap; padding-left: 6px; }
		.total td { font-size: 16px; font-weight: bold; padding-top: 3px; border-top: 1px solid #000; }
		.badge { border: 1px solid #000; padding: 3px; text-align: center; font-weight: bold; margin: 6px 0; }
		.firma { margin-top: 14px; border-top: 1px solid #000; padding-top: 3px; text-align: center; }

		/* La barra no sale impresa: es la del navegador, con los botones de
		   imagen que le cuelga doc.js. */
		.barra { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 12px; }

		.barra button, .barra a {
			font: inherit;
			font-size: 13px;
			padding: 9px 16px;
			border-radius: 4px;
			border: 1px solid #2271b1;
			background: #2271b1;
			color: #fff;
			cursor: pointer;
			text-decoration: none;
		}

		.barra a.sec, .barra button.sec { background: #fff; color: #2271b1; }

		@media print { .barra { display: none; } }

		/* -------------------------------------------------------------------
		   SÓLO PANTALLA, como en la boleta: nada de esto sale impreso. A 48 mm
		   caben 25 caracteres y mirarlo así en el monitor no se lee; acá el
		   comprobante se dibuja como una tarjeta más ancha y centrada.

		   `.hoja` tiene que llevar un `max-width` EN PÍXELES: es de donde
		   `doc.js` saca el ancho con el que retrata la imagen que se manda por
		   WhatsApp. Con un `100%` ahí, `parseFloat` lee 100 y la imagen saldría
		   de 100 px de ancho. */
		@media screen {
			html { background: #f0f0f1; padding: 18px 12px; }

			body {
				width: auto;
				max-width: none;
				margin: 0;
				padding: 0;
				font-size: 14px;
				line-height: 1.45;
			}

			.hoja {
				max-width: 420px;
				margin: 0 auto;
				background: #fff;
				padding: 18px 20px 24px;
				border-radius: 6px;
				box-shadow: 0 1px 8px rgba( 0, 0, 0, 0.18 );
			}

			.barra { max-width: 420px; margin: 0 auto 12px; }
			h1 { font-size: 17px; }
			h2 { font-size: 15px; }
			.muted { font-size: 12px; }
			.rule { margin: 10px 0; }
			td { padding: 3px 0; }
			td.amount { padding-left: 14px; }
			.total td { font-size: 19px; padding-top: 6px; }
			.badge { font-size: 15px; padding: 8px; margin: 12px 0; }
		}

		@media screen and (max-width: 460px) {
			html { padding: 10px 8px; }
			.hoja { padding: 14px 14px 18px; }
			body { font-size: 13px; }
			.total td { font-size: 17px; }
		}
	</style>
</head>
<body>

	<div class="barra">
		<button type="button" onclick="window.print()"><?php esc_html_e( 'Imprimir', 'mipos' ); ?></button>
		<a class="sec" href="<?php echo esc_url( $volver ); ?>"><?php esc_html_e( 'Volver a la ficha', 'mipos' ); ?></a>
	</div>

	<div class="hoja">

		<?php if ( $logo ) : ?>
			<div class="logo"><img src="<?php echo esc_url( $logo ); ?>" alt=""></div>
		<?php endif; ?>

		<?php if ( 'yes' === $settings['receipt_show_name'] && $settings['receipt_business'] ) : ?>
			<h1><?php echo esc_html( $settings['receipt_business'] ); ?></h1>
		<?php endif; ?>

		<div class="c muted">
			<?php if ( $settings['receipt_tax_id'] ) : ?>
				<?php echo esc_html( $settings['receipt_tax_id'] ); ?><br>
			<?php endif; ?>
			<?php if ( $settings['receipt_address'] ) : ?>
				<?php echo esc_html( $settings['receipt_address'] ); ?><br>
			<?php endif; ?>
			<?php if ( $settings['receipt_phone'] ) : ?>
				<?php echo esc_html( $settings['receipt_phone'] ); ?>
			<?php endif; ?>
		</div>

		<div class="rule"></div>

		<h2><?php echo esc_html( $titulo ); ?></h2>

		<div class="muted">
			<?php esc_html_e( 'Nº', 'mipos' ); ?><?php echo esc_html( $entry->id ); ?><br>
			<?php echo esc_html( mysql2date( 'd/m/Y H:i', $entry->created_at ) ); ?>
			<?php if ( $datos['seller'] ) : ?>
				<br><?php esc_html_e( 'Atendió:', 'mipos' ); ?> <?php echo esc_html( $datos['seller'] ); ?>
			<?php endif; ?>
			<br><?php esc_html_e( 'Cliente:', 'mipos' ); ?> <?php echo esc_html( $cliente->name ); ?>
			<?php if ( $cliente->document ) : ?>
				(<?php echo esc_html( $cliente->document ); ?>)
			<?php endif; ?>
		</div>

		<div class="rule"></div>

		<table>
			<tr>
				<td><?php esc_html_e( 'Deuda anterior', 'mipos' ); ?></td>
				<td class="amount"><?php echo esc_html( mipos_price_text( $datos['before'] ) ); ?></td>
			</tr>
			<tr>
				<td><?php esc_html_e( 'Abono', 'mipos' ); ?></td>
				<td class="amount">-<?php echo esc_html( mipos_price_text( $datos['amount'] ) ); ?></td>
			</tr>
			<tr class="total">
				<td><?php esc_html_e( 'SALDO', 'mipos' ); ?></td>
				<td class="amount"><?php echo esc_html( mipos_price_text( $datos['after'] ) ); ?></td>
			</tr>
		</table>

		<div class="rule"></div>

		<table>
			<tr>
				<td><?php esc_html_e( 'Pagó con', 'mipos' ); ?></td>
				<td class="amount"><?php echo esc_html( $entry->method ? mipos_payment_method_label( $entry->method ) : __( 'Sin medio', 'mipos' ) ); ?></td>
			</tr>
		</table>

		<?php if ( $entry->note ) : ?>
			<?php
			// La nota es donde `MIPOS_Ledger::payment()` deja escrito "Pagó
			// $20.000, vuelto $2.000" cuando el cliente pasó de más en efectivo.
			// Por eso se imprime tal cual: ahí está el vuelto.
			?>
			<div class="muted"><?php echo esc_html( $entry->note ); ?></div>
		<?php endif; ?>

		<?php if ( $datos['after'] <= 0 ) : ?>
			<div class="badge"><?php esc_html_e( 'CUENTA AL DÍA', 'mipos' ); ?></div>
		<?php endif; ?>

		<?php if ( $mostrar_hoy ) : ?>
			<div class="rule"></div>
			<table>
				<tr>
					<td>
						<?php
						printf(
							/* translators: fecha de hoy */
							esc_html__( 'Saldo al %s', 'mipos' ),
							esc_html( wp_date( 'd/m/Y' ) )
						);
						?>
					</td>
					<td class="amount"><?php echo esc_html( mipos_price_text( $datos['today'] ) ); ?></td>
				</tr>
			</table>
			<div class="muted"><?php esc_html_e( 'Hubo movimientos después de este abono.', 'mipos' ); ?></div>
		<?php endif; ?>

		<?php
		// "Recibimos" y no "Recibí": el que entrega este papel es el negocio, y
		// la raya de arriba es donde firma quien cobró. En el estado de cuenta
		// dice "Recibí conforme" porque ahí firma el cliente al recibir la hoja;
		// acá es al revés.
		?>
		<div class="firma muted"><?php esc_html_e( 'Recibimos conforme', 'mipos' ); ?></div>

		<?php if ( $settings['receipt_footer'] ) : ?>
			<div class="rule"></div>
			<p class="c muted"><?php echo nl2br( esc_html( $settings['receipt_footer'] ) ); ?></p>
		<?php endif; ?>
	</div>

	<?php if ( $args['auto'] ) : ?>
		<script>
			window.addEventListener( 'load', function () {
				window.print();
			} );
		</script>
	<?php endif; ?>

		<?php
		// Los botones de imagen salen de aquí: `doc.js` busca `.hoja` y `.barra`
		// y les cuelga "Descargar imagen" y "Compartir". Es lo que permite
		// mandar el comprobante por WhatsApp sin imprimirlo.
		MIPOS_Doc::foot(
			array(
				/* translators: número del abono */
				'archivo' => sprintf( __( 'abono-%s', 'mipos' ), $entry->id ),
				'titulo'  => $titulo . ' — ' . $cliente->name,
				// El texto compartido manda a usar "Guardar como PDF o imprimir",
				// que es el botón de las hojas A4. Acá el botón se llama solo
				// "Imprimir".
				'i18n'    => array(
					'errorImagen' => __( 'No se pudo generar la imagen. Usa "Imprimir".', 'mipos' ),
				),
			)
		);
	}
}
