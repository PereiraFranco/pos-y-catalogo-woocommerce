<?php
/**
 * Boleta / comprobante de venta para impresora térmica.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Genera e imprime el comprobante.
 */
class MIPOS_Receipt {

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_post_mipos_receipt', array( $this, 'output' ) );
		add_action( 'admin_post_mipos_receipt_preview', array( $this, 'preview' ) );
		add_action( 'add_meta_boxes', array( $this, 'metabox' ) );
	}


	/**
	 * Ancho imprimible del rollo, en milímetros.
	 *
	 * No es el ancho del papel: en un rollo de 58 mm el cabezal solo imprime
	 * unos 48 mm (384 puntos a 203 ppp), y en uno de 80 mm unos 72 mm. Pasarse
	 * de ahí hace que el navegador parta la boleta en varias páginas y la
	 * impresora saque metros de papel casi en blanco.
	 *
	 * @param string $paper Ancho del rollo ('58' u '80').
	 * @return int
	 */
	public static function content_width( $paper ) {
		$custom = (int) MIPOS_Settings::get( 'receipt_content_width', 0 );

		if ( $custom >= 30 && $custom <= 80 ) {
			return $custom;
		}

		return '58' === (string) $paper ? 48 : 72;
	}

	/**
	 * URL firmada para imprimir un pedido.
	 *
	 * @param int   $order_id Pedido.
	 * @param array $extra    Parámetros de más, por ejemplo `auto`.
	 * @return string
	 */
	public static function url( $order_id, $extra = array() ) {
		// Sin wp_nonce_url a propósito: esa función devuelve la URL escapada
		// para HTML (& como &#038;), y esta URL también viaja por JSON hasta el
		// POS, donde esa forma escapada rompe los parámetros y el nonce falla.
		// Los extras van DEBAJO: no pueden pisar la acción, el pedido ni el nonce.
		// Hoy los pone el propio plugin, pero es la clase de parámetro que termina
		// llegando de una URL, y ahí pisar el `order_id` sería firmar un pedido y
		// pedir otro.
		return add_query_arg(
			array_merge(
				$extra,
				array(
					'action'   => 'mipos_receipt',
					'order_id' => (int) $order_id,
					'_wpnonce' => wp_create_nonce( 'mipos_receipt_' . (int) $order_id ),
				)
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * URL de la vista previa con datos de ejemplo.
	 *
	 * @param array $args Parámetros extra (por ejemplo un ancho distinto).
	 * @return string
	 */
	public static function preview_url( $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'action'   => 'mipos_receipt_preview',
					'_wpnonce' => wp_create_nonce( 'mipos_receipt_preview' ),
				),
				$args
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Muestra la boleta con datos de ejemplo, para ver cómo va a quedar.
	 */
	public function preview() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para ver esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_receipt_preview' );

		$width = isset( $_GET['ancho'] ) && '58' === $_GET['ancho'] ? '58' : '';

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );

		$this->render(
			self::sample_data(),
			array(
				'auto'    => false,
				'width'   => $width,
				// Dentro del recuadro de la vista previa los botones estorban;
				// al abrirla en una pestaña aparte sí se muestran.
				'toolbar' => empty( $_GET['sin_barra'] ),
				// El recuadro de Ajustes la pide al ancho del rollo; en una
				// pestaña aparte se ve cómoda como cualquier otra boleta.
				'papel'   => ! empty( $_GET['papel'] ),
			)
		);
		exit;
	}

	/**
	 * Datos de ejemplo para la vista previa.
	 *
	 * @return array
	 */
	public static function sample_data() {
		return array(
			'number'    => '1042',
			'date'      => wp_date( 'd/m/Y H:i' ),
			'date_raw'  => wp_date( 'Y-m-d' ),
			'seller'    => wp_get_current_user()->display_name,
			'customer'  => __( 'Cliente de ejemplo', 'mipos' ),
			'document'  => '12.345.678-9',
			'items'     => array(
				array(
					'name' => __( 'Cable tipo C grueso', 'mipos' ),
					'qty'  => 2,
					'unit' => 3990,
					'line' => 7980,
				),
				array(
					'name' => __( 'Audífonos Bluetooth M19', 'mipos' ),
					'qty'  => 1,
					'unit' => 7990,
					'line' => 7990,
					// Uno con garantía, para ver en la vista previa cómo queda.
					'warranty' => 6,
				),
				array(
					'name' => __( 'Memoria SD 32 GB', 'mipos' ),
					'qty'  => 1,
					'unit' => 6990,
					'line' => 6990,
				),
			),
			'fees'      => array(),
			'tax'       => 0,
			'total'     => 22960,
			'method'    => __( 'Efectivo', 'mipos' ),
			'cash'      => 25000,
			'change'    => 2040,
			'is_credit' => false,
			'balance'   => 0,
			'note'      => '',
			'voided'    => false,
			'cambio'    => 0,
			'cambio_num' => '',
			'preview'   => true,
		);
	}

	/**
	 * Convierte un pedido en los datos que necesita la boleta.
	 *
	 * @param WC_Order $order Pedido.
	 * @return array
	 */
	public static function data_from_order( $order ) {
		$customer_id = (int) $order->get_meta( '_mipos_customer_id' );
		$customer    = $customer_id ? MIPOS_Customers::get( $customer_id ) : null;
		$seller_id   = (int) $order->get_meta( '_mipos_seller_id' );
		$seller      = $seller_id ? get_userdata( $seller_id ) : null;

		$items = array();

		foreach ( $order->get_items() as $item ) {
			$quantity = (float) $item->get_quantity();
			$line     = (float) $item->get_total() + (float) $item->get_total_tax();

			$items[] = array(
				'name' => $item->get_name(),
				'qty'  => $quantity,
				'unit' => $quantity ? $line / $quantity : $line,
				'line' => $line,
				// Los meses son los que se copiaron al vender, no los que el
				// producto tenga hoy: la boleta dice lo que se prometió.
				'warranty' => (int) $item->get_meta( '_mipos_warranty_months' ),
			);
		}

		$fees = array();

		foreach ( $order->get_fees() as $fee ) {
			$fees[] = array(
				'name'  => $fee->get_name(),
				'total' => (float) $fee->get_total(),
			);
		}

		return array(
			'number'    => $order->get_order_number(),
			'date'      => $order->get_date_created() ? $order->get_date_created()->date_i18n( 'd/m/Y H:i' ) : '',
			// En crudo para calcular hasta cuándo cubre la garantía.
			'date_raw'  => $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d' ) : wp_date( 'Y-m-d' ),
			'seller'    => $seller ? $seller->display_name : '',
			'customer'  => $customer ? $customer->name : '',
			'document'  => $customer ? $customer->document : '',
			'items'     => $items,
			'fees'      => $fees,
			'tax'       => (float) $order->get_total_tax(),
			'total'     => (float) $order->get_total(),
			'method'    => $order->get_payment_method_title(),
			// Las partes del pago. Una venta de un solo medio trae una sola, así
			// que el papel se dibuja igual sin preguntar de qué tipo es.
			'payments'  => MIPOS_Order::payments( $order ),
			'cash'      => (float) $order->get_meta( '_mipos_cash_received' ),
			'change'    => (float) $order->get_meta( '_mipos_change' ),
			'is_credit' => 'yes' === $order->get_meta( '_mipos_credit' ),
			'balance'   => $customer ? MIPOS_Customers::balance( $customer->id ) : 0,
			'note'      => $order->get_customer_note(),
			// Una venta anulada también se puede mirar e imprimir desde el
			// listado, así que el documento tiene que decirlo: si no, sale
			// idéntico al de una venta buena.
			'voided'    => $order->has_status( array( 'cancelled', 'refunded' ) ),
			// Un cambio: lo que se le abonó por lo que trajo de vuelta. El total
			// de arriba es lo que vale la venta y está bien; esto es lo que hace
			// que el papel diga lo que de verdad pasó de mano.
			'cambio'     => (float) $order->get_meta( '_mipos_cambio_monto' ),
			'cambio_num' => (string) $order->get_meta( '_mipos_cambio_numero' ),
			'preview'   => false,
		);
	}

	/**
	 * Devuelve el HTML del comprobante y termina la petición.
	 */
	public function output() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para ver este comprobante.', 'mipos' ) );
		}

		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;

		check_admin_referer( 'mipos_receipt_' . $order_id );

		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			wp_die( esc_html__( 'Pedido no encontrado.', 'mipos' ) );
		}

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );

		// `auto` manda sobre el ajuste, y en los DOS sentidos: "Ver boleta" la
		// abre sin diálogo de impresión —mirar una venta vieja no es querer
		// imprimirla— e "Imprimir" tiene que forzarlo, porque el marco escondido
		// que usa el listado depende de que el documento se mande a imprimir
		// solo. Sin el parámetro, el camino de siempre: lo que digan los ajustes.
		$args = array();

		if ( isset( $_GET['auto'] ) ) {
			$args['auto'] = '1' === $_GET['auto'];
		}

		$this->render( self::data_from_order( $order ), $args );
		exit;
	}

	/**
	 * Imprime el documento.
	 *
	 * @param array $data Datos de la venta (ver data_from_order y sample_data).
	 * @param array $args auto (bool), width ('58'/'80') y papel (bool) para
	 *                    forzarlos. Con papel en true la boleta se ve en
	 *                    pantalla al ancho real del rollo: es lo que necesita
	 *                    el recuadro de Ajustes, que existe justamente para
	 *                    mostrar cómo va a quedar impresa.
	 */
	private function render( $data, $args = array() ) {
		$settings = MIPOS_Settings::all();

		$args = wp_parse_args(
			$args,
			array(
				'auto'    => 'yes' === $settings['receipt_auto'],
				'width'   => '',
				'toolbar' => true,
				'papel'   => false,
			)
		);

		$paper   = $args['width'] ? $args['width'] : $settings['receipt_width'];
		$width   = '58' === $paper ? 58 : 80;
		$content = self::content_width( $paper );
		$auto    = (bool) $args['auto'];

		$is_credit  = ! empty( $data['is_credit'] );
		// Lo que quedó a la cuenta. En una venta fiada entera es el total; en una
		// mixta, solo su parte, y el sello de abajo tiene que decir cuál.
		$mipos_partes = isset( $data['payments'] ) ? (array) $data['payments'] : array();
		$mipos_fiado  = MIPOS_Order::credit_part( $mipos_partes );
		$cash       = (float) $data['cash'];
		$change     = (float) $data['change'];
		$logo       = MIPOS_Settings::logo_url( 'medium' );
		$logo_width = (int) $settings['receipt_logo_width'];
		$show_name  = 'yes' === $settings['receipt_show_name'];
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo esc_html( sprintf( __( 'Comprobante #%s', 'mipos' ), $data['number'] ) ); ?></title>
	<style>
		<?php
		// "size: 80mm auto" suena razonable, pero cuando el driver no reconoce
		// ese tamaño el navegador compone la boleta sobre una hoja mucho más
		// larga que el rollo: la impresora saca papel de más y el contenido
		// queda fuera. Por eso, por defecto, el largo lo decide el driver.
		if ( 'css' === $settings['receipt_page'] ) :
			?>
			@page { size: <?php echo (int) $width; ?>mm auto; margin: 0; }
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
			   margen la boleta sale cortada por la izquierda. */
			margin: 0 0 0 <?php echo (int) $settings['receipt_margin_left']; ?>mm;
			padding: 4mm 0 8mm;
			color: #000;
			background: #fff;
			/* El logo tiene que salir impreso, no solo verse en pantalla. */
			-webkit-print-color-adjust: exact;
			print-color-adjust: exact;
		}
		.logo { text-align: center; margin-bottom: 4px; }
		.logo img {
			width: <?php echo (int) $logo_width; ?>%;
			max-width: 100%;
			height: auto;
			/* Las térmicas imprimen en blanco y negro: mejor asegurar contraste. */
			filter: grayscale(100%) contrast(120%);
		}
		h1 { font-size: 14px; margin: 0 0 2px; text-align: center; text-transform: uppercase; }
		.c { text-align: center; }
		.r { text-align: right; }
		.muted { font-size: 11px; }
		.rule { border-top: 1px dashed #000; margin: 6px 0; }
		table { width: 100%; border-collapse: collapse; }
		td { padding: 1px 0; vertical-align: top; }
		td.amount { text-align: right; white-space: nowrap; padding-left: 6px; }
		.item-sub { font-size: 11px; padding-bottom: 3px; }
		.total td { font-size: 16px; font-weight: bold; padding-top: 3px; }
		.badge { border: 1px solid #000; padding: 3px; text-align: center; font-weight: bold; margin: 6px 0; }
		.toolbar { text-align: center; margin-top: 10px; }
		.toolbar button { font: inherit; padding: 6px 12px; cursor: pointer; }
		@media print { .toolbar { display: none; } }

		/* -------------------------------------------------------------------
		   SÓLO PANTALLA. Nada de esto sale impreso: la boleta impresa sigue
		   saliendo con las reglas de arriba (ancho del área imprimible, 12 px
		   y el margen izquierdo que la térmica necesita porque no imprime en
		   el borde del papel).

		   Va AL FINAL a propósito: sus reglas tienen la misma especificidad
		   que las de arriba, así que puesta antes perdería por orden contra
		   `h1 { font-size: 14px }` y compañía. */
<?php if ( $args['papel'] ) : ?>
		/* Modo papel: el recuadro de Ajustes ES la hoja. Ese iframe mide justo
		   el ancho del rollo (`.mipos-paper--58` son 219 px = 58 mm; `--80`,
		   302 px = 80 mm), así que acá no se centra nada ni se pinta fondo
		   gris: queda **exactamente la geometría de impresión** — el área útil
		   a partir del margen izquierdo de los ajustes — sobre papel blanco.

		   Antes este modo centraba el área útil (48 mm) sobre un fondo gris, o
		   sea dibujaba la ZONA IMPRIMIBLE como si fuera el PAPEL: el texto
		   quedaba pegado a los dos bordes del blanco y parecía cortado, cuando
		   en el rollo de verdad le sobran 5 mm por lado. Con el papel entero a
		   la vista se ve dónde va a caer lo impreso, que es justo para lo que
		   sirve el recuadro: **permite mirar el efecto del margen izquierdo
		   antes de gastar papel.** Si el margen es tan grande que el contenido
		   ya no cabe en el rollo, se sale del recuadro y `.mipos-paper` lo
		   recorta — que es lo mismo que hará la impresora. */
		@media screen {
			html { background: #fff; }
		}
<?php else : ?>
		/* Mirarla en el monitor o en el teléfono es otra cosa: a 48 mm caben
		   unos 25 caracteres y los nombres de producto y los totales se
		   parten en dos. Acá la boleta se dibuja como una hoja más ancha y
		   centrada, con la letra algo mayor. */
		@media screen {
			html {
				background: #f0f0f1;
				padding: 18px 12px;
			}

			body {
				width: 420px;
				max-width: 100%;
				font-size: 14px;
				line-height: 1.45;
				margin-left: auto;
				margin-right: auto;
				padding: 18px 20px 24px;
				border-radius: 6px;
				box-shadow: 0 1px 8px rgba( 0, 0, 0, 0.18 );
			}

			h1 { font-size: 17px; }
			.muted { font-size: 12px; }
			.item-sub { font-size: 12px; padding-bottom: 5px; }
			.rule { margin: 10px 0; }
			td { padding: 3px 0; }
			td.amount { padding-left: 14px; }
			.total td { font-size: 19px; padding-top: 6px; }
			.badge { font-size: 15px; padding: 8px; margin: 12px 0; }
			.toolbar { margin-top: 18px; }

			.toolbar button {
				padding: 9px 18px;
				border: 1px solid #000;
				border-radius: 4px;
				background: #fff;
			}
		}

		/* En el teléfono la hoja ocupa el ancho que haya y la letra baja un
		   punto. */
		@media screen and (max-width: 460px) {
			html { padding: 10px 8px; }

			body {
				font-size: 13px;
				padding: 14px 14px 18px;
			}

			.total td { font-size: 17px; }
		}
<?php endif; ?>
	</style>
</head>
<body>

	<?php if ( $logo ) : ?>
		<div class="logo"><img src="<?php echo esc_url( $logo ); ?>" alt=""></div>
	<?php endif; ?>

	<?php if ( $show_name && $settings['receipt_business'] ) : ?>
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

	<div class="muted">
		<?php esc_html_e( 'Comprobante', 'mipos' ); ?> #<?php echo esc_html( $data['number'] ); ?><br>
		<?php echo esc_html( $data['date'] ); ?>
		<?php if ( $data['seller'] ) : ?>
			<br><?php esc_html_e( 'Atendió:', 'mipos' ); ?> <?php echo esc_html( $data['seller'] ); ?>
		<?php endif; ?>
		<?php if ( $data['customer'] ) : ?>
			<br><?php esc_html_e( 'Cliente:', 'mipos' ); ?> <?php echo esc_html( $data['customer'] ); ?>
			<?php if ( $data['document'] ) : ?>
				(<?php echo esc_html( $data['document'] ); ?>)
			<?php endif; ?>
		<?php endif; ?>
	</div>

	<div class="rule"></div>

	<table>
		<?php foreach ( $data['items'] as $item ) : ?>
			<tr>
				<td colspan="2"><?php echo esc_html( $item['name'] ); ?></td>
			</tr>
			<tr class="item-sub">
				<td><?php echo esc_html( wc_stock_amount( $item['qty'] ) ); ?> × <?php echo esc_html( mipos_price_text( $item['unit'] ) ); ?></td>
				<td class="amount"><?php echo esc_html( mipos_price_text( $item['line'] ) ); ?></td>
			</tr>
			<?php if ( ! empty( $item['warranty'] ) ) : ?>
				<tr class="item-sub">
					<td colspan="2">
						<?php
						$mipos_hasta = mipos_warranty_until( $data['date_raw'], $item['warranty'] );

						printf(
							/* translators: 1: meses de garantía, 2: fecha hasta la que cubre */
							esc_html__( 'Garantía %1$d meses · hasta %2$s', 'mipos' ),
							(int) $item['warranty'],
							esc_html( $mipos_hasta ? mysql2date( 'd/m/Y', $mipos_hasta ) : '' )
						);
						?>
					</td>
				</tr>
			<?php endif; ?>
		<?php endforeach; ?>

		<?php foreach ( $data['fees'] as $fee ) : ?>
			<tr>
				<td><?php echo esc_html( $fee['name'] ); ?></td>
				<td class="amount"><?php echo esc_html( mipos_price_text( $fee['total'] ) ); ?></td>
			</tr>
		<?php endforeach; ?>
	</table>

	<div class="rule"></div>

	<table>
		<?php if ( $data['tax'] > 0 ) : ?>
			<tr>
				<td><?php esc_html_e( 'Neto', 'mipos' ); ?></td>
				<td class="amount"><?php echo esc_html( mipos_price_text( $data['total'] - $data['tax'] ) ); ?></td>
			</tr>
			<tr>
				<td><?php esc_html_e( 'Impuesto', 'mipos' ); ?></td>
				<td class="amount"><?php echo esc_html( mipos_price_text( $data['tax'] ) ); ?></td>
			</tr>
		<?php endif; ?>
		<tr class="total">
			<td><?php esc_html_e( 'TOTAL', 'mipos' ); ?></td>
			<td class="amount"><?php echo esc_html( mipos_price_text( $data['total'] ) ); ?></td>
		</tr>
		<?php if ( ! empty( $data['cambio'] ) ) : ?>
			<?php $mipos_pagar = mipos_round( max( 0, (float) $data['total'] - (float) $data['cambio'] ) ); ?>
			<tr>
				<td>
					<?php
					printf(
						/* translators: número de la boleta que trajo de vuelta */
						esc_html__( 'Cambio boleta #%s', 'mipos' ),
						esc_html( $data['cambio_num'] )
					);
					?>
				</td>
				<td class="amount">-<?php echo esc_html( mipos_price_text( $data['cambio'] ) ); ?></td>
			</tr>
			<tr class="total">
				<td>
					<?php
					// Cuando lo que trajo vale más, no hay nada que cobrar: hay algo
					// que devolverle, y el papel tiene que decir cuál de las dos.
					echo esc_html( $mipos_pagar > 0 ? __( 'A PAGAR', 'mipos' ) : __( 'A DEVOLVER', 'mipos' ) );
					?>
				</td>
				<td class="amount">
					<?php echo esc_html( mipos_price_text( $mipos_pagar > 0 ? $mipos_pagar : mipos_round( (float) $data['cambio'] - (float) $data['total'] ) ) ); ?>
				</td>
			</tr>
		<?php endif; ?>
		<?php if ( count( $mipos_partes ) > 1 ) : ?>
			<?php
			// Repartido: cada forma con lo suyo. El cliente tiene que poder ver en
			// el papel cuánto puso por cada lado, que es lo que va a reclamar si
			// no cuadra.
			?>
			<?php foreach ( $mipos_partes as $mipos_parte ) : ?>
				<tr>
					<td><?php echo esc_html( $mipos_parte['label'] ); ?></td>
					<td class="amount"><?php echo esc_html( mipos_price_text( $mipos_parte['amount'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			<?php if ( $cash > 0 ) : ?>
				<tr>
					<td><?php esc_html_e( 'Paga con', 'mipos' ); ?></td>
					<td class="amount"><?php echo esc_html( mipos_price_text( $cash ) ); ?></td>
				</tr>
			<?php endif; ?>
		<?php else : ?>
			<tr>
				<td><?php echo esc_html( $data['method'] ); ?></td>
				<td class="amount">
					<?php echo $cash > 0 ? esc_html( mipos_price_text( $cash ) ) : ''; ?>
				</td>
			</tr>
		<?php endif; ?>
		<?php if ( $change > 0 ) : ?>
			<tr>
				<td><?php esc_html_e( 'Vuelto', 'mipos' ); ?></td>
				<td class="amount"><?php echo esc_html( mipos_price_text( $change ) ); ?></td>
			</tr>
		<?php endif; ?>
	</table>

	<?php if ( ! empty( $data['voided'] ) ) : ?>
		<div class="badge"><?php esc_html_e( 'VENTA ANULADA', 'mipos' ); ?></div>
	<?php endif; ?>

	<?php if ( $is_credit ) : ?>
		<?php if ( count( $mipos_partes ) > 1 ) : ?>
			<div class="badge">
				<?php
				printf(
					/* translators: lo que quedó fiado de una venta pagada en parte */
					esc_html__( 'QUEDAN FIADOS %s', 'mipos' ),
					esc_html( mipos_price_text( $mipos_fiado ) )
				);
				?>
			</div>
		<?php else : ?>
			<div class="badge"><?php esc_html_e( 'VENTA FIADA — NO PAGADA', 'mipos' ); ?></div>
		<?php endif; ?>
		<?php if ( $data['customer'] && 'yes' === $settings['receipt_balance'] ) : ?>
			<table>
				<tr>
					<td><?php esc_html_e( 'Saldo total del cliente', 'mipos' ); ?></td>
					<td class="amount"><?php echo esc_html( mipos_price_text( $data['balance'] ) ); ?></td>
				</tr>
			</table>
		<?php endif; ?>
	<?php endif; ?>

	<?php if ( $data['note'] ) : ?>
		<div class="rule"></div>
		<div class="muted"><?php echo esc_html( $data['note'] ); ?></div>
	<?php endif; ?>

	<?php if ( $settings['receipt_footer'] ) : ?>
		<div class="rule"></div>
		<p class="c muted"><?php echo nl2br( esc_html( $settings['receipt_footer'] ) ); ?></p>
	<?php endif; ?>

	<?php if ( $args['toolbar'] ) : ?>
		<div class="toolbar">
			<button type="button" onclick="window.print()"><?php esc_html_e( 'Imprimir', 'mipos' ); ?></button>
			<?php if ( empty( $data['preview'] ) ) : ?>
				<button type="button" onclick="window.close()"><?php esc_html_e( 'Cerrar', 'mipos' ); ?></button>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( $auto ) : ?>
		<script>
			window.addEventListener( 'load', function () {
				window.print();
			} );
		</script>
	<?php endif; ?>
</body>
</html>
		<?php
	}

	/**
	 * Caja "POS" en la pantalla del pedido.
	 */
	public function metabox() {
		$screens = array( 'shop_order' );

		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}

		foreach ( array_unique( array_filter( $screens ) ) as $screen ) {
			add_meta_box(
				'mipos-order',
				__( 'Venta en el POS', 'mipos' ),
				array( $this, 'metabox_content' ),
				$screen,
				'side',
				'high'
			);
		}
	}

	/**
	 * Contenido de la caja.
	 *
	 * @param WP_Post|WC_Order $post_or_order Pedido.
	 */
	public function metabox_content( $post_or_order ) {
		$order = $post_or_order instanceof WP_Post ? wc_get_order( $post_or_order->ID ) : $post_or_order;

		if ( ! $order ) {
			return;
		}

		$customer_id = (int) $order->get_meta( '_mipos_customer_id' );
		$customer    = $customer_id ? MIPOS_Customers::get( $customer_id ) : null;
		$is_credit   = 'yes' === $order->get_meta( '_mipos_credit' );
		$paid        = (float) $order->get_meta( '_mipos_paid' );
		$seller_id   = (int) $order->get_meta( '_mipos_seller_id' );
		$seller      = $seller_id ? get_userdata( $seller_id ) : null;

		echo '<p>';

		if ( $seller ) {
			printf(
				'<strong>%s</strong> %s<br>',
				esc_html__( 'Vendedor:', 'mipos' ),
				esc_html( $seller->display_name )
			);
		}

		if ( $customer ) {
			printf(
				'<strong>%s</strong> <a href="%s">%s</a><br>',
				esc_html__( 'Cliente:', 'mipos' ),
				esc_url( admin_url( 'admin.php?page=mipos-clientes&action=view&id=' . $customer_id ) ),
				esc_html( $customer->name )
			);
		}

		if ( $is_credit ) {
			printf(
				'<strong>%s</strong> %s %s<br>',
				esc_html__( 'Fiado:', 'mipos' ),
				esc_html( mipos_price_text( $paid ) ),
				esc_html( sprintf( __( 'pagado de %s', 'mipos' ), mipos_price_text( (float) $order->get_total() ) ) )
			);
		}

		echo '</p>';

		printf(
			'<a href="%s" target="_blank" rel="noopener" class="button button-primary">%s</a>',
			esc_url( self::url( $order->get_id() ) ),
			esc_html__( 'Imprimir boleta', 'mipos' )
		);
	}
}
