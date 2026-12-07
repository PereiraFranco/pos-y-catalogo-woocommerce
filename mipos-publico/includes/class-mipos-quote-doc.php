<?php
/**
 * Documento de cotización: lo que se le manda al cliente.
 *
 * Hoja A4 apaisada, sobre el molde compartido de MIPOS_Doc, con las columnas
 * del ejemplo que trajo el dueño: miniatura, código, cantidad, precio unitario
 * y valor, con el total en grande abajo.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Arma e imprime una cotización.
 */
class MIPOS_Quote_Doc {

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_post_mipos_quote_doc', array( $this, 'output' ) );
	}

	/**
	 * URL firmada del documento.
	 *
	 * Se arma con `add_query_arg` + `wp_create_nonce` y NO con `wp_nonce_url`:
	 * esta URL viaja dentro de la respuesta JSON de `/quotes` hasta el POS, y
	 * `wp_nonce_url` devuelve la URL escapada para HTML (`&` como `&#038;`),
	 * que por JSON llega rota y hace fallar el nonce. Es la misma trampa que
	 * está documentada en MIPOS_Receipt::url().
	 *
	 * @param int $quote_id Cotización.
	 * @return string
	 */
	public static function url( $quote_id ) {
		return add_query_arg(
			array(
				'action'   => 'mipos_quote_doc',
				'quote_id' => (int) $quote_id,
				'_wpnonce' => wp_create_nonce( 'mipos_quote_doc_' . (int) $quote_id ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Miniaturas de todas las líneas, en UNA consulta.
	 *
	 * Pedir la imagen producto por producto son tantas consultas como líneas.
	 * Con una cotización de diez ítems da igual, pero es exactamente el patrón
	 * que hizo estallar el informe de inventario (537 consultas, error 500 en
	 * el servidor real), así que se resuelve de entrada.
	 *
	 * @param array $items Líneas de la cotización.
	 * @return array product_id => URL.
	 */
	private static function thumbnails( $items ) {
		global $wpdb;

		$ids = array();

		foreach ( $items as $item ) {
			if ( $item->product_id ) {
				$ids[] = (int) $item->product_id;
			}
		}

		$ids = array_unique( $ids );

		if ( ! $ids ) {
			return array();
		}

		$lista = implode( ',', array_map( 'absint', $ids ) );

		// Una variación hereda la imagen de su padre cuando no tiene propia,
		// igual que hace MIPOS_Barcode::to_array().
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$filas = $wpdb->get_results(
			"SELECT p.ID, p.post_parent, m.meta_value AS thumb
			FROM {$wpdb->posts} p
			LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_thumbnail_id'
			WHERE p.ID IN ({$lista})"
		);

		$adjuntos = array();
		$padres   = array();

		foreach ( $filas as $fila ) {
			if ( $fila->thumb ) {
				$adjuntos[ (int) $fila->ID ] = (int) $fila->thumb;
			} elseif ( $fila->post_parent ) {
				$padres[ (int) $fila->ID ] = (int) $fila->post_parent;
			}
		}

		if ( $padres ) {
			$lista_padres = implode( ',', array_map( 'absint', array_unique( $padres ) ) );

			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$dep = $wpdb->get_results(
				"SELECT post_id, meta_value FROM {$wpdb->postmeta}
				WHERE meta_key = '_thumbnail_id' AND post_id IN ({$lista_padres})"
			);

			$por_padre = array();

			foreach ( $dep as $fila ) {
				$por_padre[ (int) $fila->post_id ] = (int) $fila->meta_value;
			}

			foreach ( $padres as $hijo => $padre ) {
				if ( isset( $por_padre[ $padre ] ) ) {
					$adjuntos[ $hijo ] = $por_padre[ $padre ];
				}
			}
		}

		$urls = array();

		foreach ( $adjuntos as $product_id => $attachment_id ) {
			$url = wp_get_attachment_image_url( $attachment_id, 'thumbnail' );

			if ( $url ) {
				$urls[ $product_id ] = $url;
			}
		}

		return $urls;
	}

	/**
	 * Imprime el documento.
	 */
	public function output() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para ver esto.', 'mipos' ) );
		}

		$id = isset( $_GET['quote_id'] ) ? absint( $_GET['quote_id'] ) : 0;

		check_admin_referer( 'mipos_quote_doc_' . $id );

		$quote = MIPOS_Quotes::get( $id );

		if ( ! $quote ) {
			wp_die( esc_html__( 'Esa cotización ya no existe.', 'mipos' ) );
		}

		nocache_headers();
		$this->render( $quote );
		exit;
	}

	/**
	 * CSS propio de la cotización.
	 *
	 * @return string
	 */
	private static function estilos() {
		return '
		.cotiza-cab { display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; }
		.cotiza-cab__fecha { text-align: right; color: #50575e; white-space: nowrap; }
		.cotiza-cab__num { font-size: 15px; font-weight: 700; color: #1d2327; }

		/* Etiqueta a la izquierda y valor a la derecha, como el ejemplo. */
		.cotiza-datos { margin: 10px 0 4px; }
		.cotiza-dato {
			display: flex;
			justify-content: space-between;
			gap: 20px;
			padding: 5px 0;
			border-bottom: 1px solid #f0f0f1;
		}
		.cotiza-dato span:last-child { font-weight: 600; text-align: right; }

		table.detalle td.mini { width: 54px; padding: 5px 4px; }
		.mini img {
			width: 46px;
			height: 46px;
			object-fit: cover;
			border: 1px solid #dcdcde;
			border-radius: 3px;
			display: block;
		}
		.mini-vacia {
			width: 46px;
			height: 46px;
			border: 1px dashed #dcdcde;
			border-radius: 3px;
		}
		td.prod { font-weight: 600; }
		.vence { margin-top: 10px; font-weight: 600; }
		';
	}

	/**
	 * Dibuja la hoja.
	 *
	 * @param object $quote Cotización con sus líneas.
	 */
	private function render( $quote ) {
		$ajustes = MIPOS_Settings::all();
		$minis   = self::thumbnails( $quote->items );
		$vendedor = $quote->created_by ? get_userdata( $quote->created_by ) : null;
		$volver  = admin_url( 'admin.php?page=mipos-cotizaciones' );

		MIPOS_Doc::head(
			/* translators: número de la cotización */
			sprintf( __( 'Cotización %s', 'mipos' ), $quote->number ),
			array(
				'orientacion' => 'landscape',
				'ancho_hoja'  => '297mm',
				'estilos'     => self::estilos(),
			)
		);

		MIPOS_Doc::toolbar(
			array(
				'volver'       => $volver,
				'volver_texto' => __( 'Volver a Cotizaciones', 'mipos' ),
			)
		);
		?>

	<div class="hoja">
		<div class="cotiza-cab">
			<div><?php MIPOS_Doc::business_header(); ?></div>
			<div class="cotiza-cab__fecha">
				<span class="cotiza-cab__num"><?php echo esc_html( $quote->number ); ?></span><br>
				<?php echo esc_html( mysql2date( 'd \d\e F \d\e Y', $quote->quote_date ) ); ?>
			</div>
		</div>

		<h1><?php esc_html_e( 'Cotización', 'mipos' ); ?></h1>

		<div class="cotiza-datos">
			<div class="cotiza-dato">
				<span><?php esc_html_e( 'Nombre del cliente', 'mipos' ); ?></span>
				<span><?php echo esc_html( $quote->customer_name ? $quote->customer_name : __( '—', 'mipos' ) ); ?></span>
			</div>
			<?php if ( $quote->customer_phone ) : ?>
				<div class="cotiza-dato">
					<span><?php esc_html_e( 'Teléfono', 'mipos' ); ?></span>
					<span><?php echo esc_html( $quote->customer_phone ); ?></span>
				</div>
			<?php endif; ?>
			<div class="cotiza-dato">
				<span><?php esc_html_e( 'Vendedor', 'mipos' ); ?></span>
				<span><?php echo esc_html( $vendedor ? $vendedor->display_name : __( '—', 'mipos' ) ); ?></span>
			</div>
		</div>

		<div class="tabla-scroll">
		<table class="detalle">
			<thead>
				<tr>
					<th colspan="2"><?php esc_html_e( 'Productos', 'mipos' ); ?></th>
					<th><?php esc_html_e( 'Código', 'mipos' ); ?></th>
					<th class="num"><?php esc_html_e( 'Cantidad', 'mipos' ); ?></th>
					<th class="num"><?php esc_html_e( 'Precio unitario', 'mipos' ); ?></th>
					<th class="num"><?php esc_html_e( 'Valor', 'mipos' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $quote->items as $mipos_item ) : ?>
					<tr>
						<td class="mini">
							<?php if ( isset( $minis[ (int) $mipos_item->product_id ] ) ) : ?>
								<img src="<?php echo esc_url( $minis[ (int) $mipos_item->product_id ] ); ?>" alt="">
							<?php else : ?>
								<div class="mini-vacia"></div>
							<?php endif; ?>
						</td>
						<td class="prod"><?php echo esc_html( $mipos_item->name ); ?></td>
						<td><?php echo esc_html( $mipos_item->sku ? $mipos_item->sku : '—' ); ?></td>
						<td class="num"><?php echo esc_html( wc_stock_amount( $mipos_item->qty ) ); ?></td>
						<td class="num"><?php echo esc_html( mipos_price_text( $mipos_item->price ) ); ?></td>
						<td class="num"><?php echo esc_html( mipos_price_text( (float) $mipos_item->price * (float) $mipos_item->qty ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
			<?php if ( $quote->discount > 0 ) : ?>
				<tfoot>
					<tr>
						<th colspan="5"><?php esc_html_e( 'Descuento', 'mipos' ); ?></th>
						<th class="num">-<?php echo esc_html( mipos_price_text( $quote->discount ) ); ?></th>
					</tr>
				</tfoot>
			<?php endif; ?>
		</table>
		</div>

		<div class="destacado">
			<span class="destacado__rotulo"><?php esc_html_e( 'Total', 'mipos' ); ?></span>
			<span class="destacado__valor"><?php echo esc_html( mipos_price_text( $quote->total ) ); ?></span>
		</div>

		<?php if ( $quote->valid_until ) : ?>
			<p class="vence">
				<?php
				printf(
					/* translators: fecha hasta la que vale */
					esc_html__( 'Válida hasta el %s.', 'mipos' ),
					esc_html( mysql2date( 'd/m/Y', $quote->valid_until ) )
				);
				?>
			</p>
		<?php endif; ?>

		<?php if ( $quote->note ) : ?>
			<p class="nota"><?php echo esc_html( $quote->note ); ?></p>
		<?php endif; ?>

		<?php if ( $ajustes['quote_footer'] ) : ?>
			<p class="nota"><?php echo esc_html( $ajustes['quote_footer'] ); ?></p>
		<?php endif; ?>
	</div>

		<?php
		MIPOS_Doc::foot(
			array(
				'archivo' => sanitize_title( $quote->number ),
				/* translators: número de la cotización */
				'titulo'  => sprintf( __( 'Cotización %s', 'mipos' ), $quote->number ),
			)
		);
	}
}
