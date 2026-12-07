<?php
/**
 * Hoja de etiquetas de PRECIO para la góndola.
 *
 * Hermana de MIPOS_Labels_Doc, y no la reemplaza: aquella es chica, se pega en
 * el producto y existe para que el lector la lea. Esta es grande, va en el
 * borde de la repisa y existe para que el cliente lea el precio desde lejos sin
 * preguntar. Donde más sirve es al subir precios: se imprimen solo los que
 * cambiaron.
 *
 * Todo lo que no sea el nombre y el precio es opcional y se elige en la propia
 * hoja, con el mismo formulario de "rehacer la hoja" de la de códigos.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Arma la hoja de etiquetas de precio.
 */
class MIPOS_Price_Labels_Doc {

	/**
	 * Tope de etiquetas por tanda.
	 *
	 * Más bajo que el de los códigos porque estas son mucho más grandes: 300 de
	 * las chicas ya son ocho hojas.
	 */
	const MAXIMO = 300;

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_post_mipos_price_labels', array( $this, 'output' ) );
	}

	/**
	 * Los tres tamaños.
	 *
	 * Valen las MISMAS dos cuentas que la hoja de códigos, y hay que rehacerlas
	 * enteras si se toca una medida:
	 *
	 * - Vertical:   ( 297 − 2 × margen_v ) / alto tiene que dar un entero.
	 * - Horizontal: columnas × ancho tiene que caber en 210 − 2 × margen_h.
	 *
	 * Sin la primera, la segunda hoja empieza a otra altura que la primera y el
	 * corte deja de calzar. Sin la segunda, la última columna se cae de la fila.
	 *
	 * @return array
	 */
	public static function medidas() {
		return array(
			'chica'   => array(
				/* translators: medidas de la etiqueta de góndola */
				'nombre'    => __( 'Chica · 48 × 30 mm · 36 por hoja', 'mipos' ),
				'columnas'  => 4,
				'ancho'     => 48,
				'alto'      => 30,
				'margen_h'  => 9,
				'margen_v'  => 13.5,
				'nombre_pt' => 7,
				'precio_pt' => 16,
				'antes_pt'  => 7,
				'barras'    => 6,
			),
			'mediana' => array(
				'nombre'    => __( 'Mediana · 64 × 39 mm · 21 por hoja', 'mipos' ),
				'columnas'  => 3,
				'ancho'     => 64,
				'alto'      => 39,
				'margen_h'  => 9,
				'margen_v'  => 12,
				'nombre_pt' => 8.5,
				'precio_pt' => 22,
				'antes_pt'  => 8.5,
				'barras'    => 7.5,
			),
			'grande'  => array(
				'nombre'    => __( 'Grande · 96 × 54,6 mm · 10 por hoja', 'mipos' ),
				'columnas'  => 2,
				'ancho'     => 96,
				'alto'      => 54.6,
				'margen_h'  => 9,
				'margen_v'  => 12,
				'nombre_pt' => 11,
				'precio_pt' => 32,
				'antes_pt'  => 11,
				'barras'    => 9,
			),
		);
	}

	/**
	 * El precio partido en símbolo y número.
	 *
	 * `mipos_price_text()` devuelve "$3.200" de una pieza y no hay forma de
	 * poner el símbolo chico y los números enormes, que es justo lo que hace
	 * legible una etiqueta de góndola desde lejos.
	 *
	 * @param float $monto Precio.
	 * @return array simbolo, numero, izquierda.
	 */
	public static function partir_precio( $monto ) {
		$simbolo = html_entity_decode( get_woocommerce_currency_symbol() );
		$texto   = mipos_price_text( $monto );
		$numero  = trim( str_replace( $simbolo, '', $texto ) );

		return array(
			'simbolo'   => $simbolo,
			'numero'    => $numero,
			'izquierda' => 0 === strpos( ltrim( $texto ), $simbolo ),
		);
	}

	/**
	 * Lee la petición y dibuja.
	 */
	public function output() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_barcode_labels' );

		$medidas = self::medidas();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$tamano = isset( $_GET['tamano'] ) ? sanitize_key( wp_unslash( $_GET['tamano'] ) ) : 'mediana';
		$copias = isset( $_GET['copias'] ) ? absint( $_GET['copias'] ) : 1;

		// Los tres extras. `antes` viene puesto de fábrica porque es el que más
		// sirve: una etiqueta de oferta sin el precio viejo no se lee como
		// oferta. Los otros dos van apagados. Igual que en la hoja de códigos,
		// el formulario manda siempre el valor con un campo oculto delante, o
		// una casilla sin marcar no mandaría nada y no habría cómo apagarla.
		$antes  = isset( $_GET['antes'] ) ? ( '1' === (string) $_GET['antes'] ) : true;
		$codigo = ! empty( $_GET['codigo'] );
		$fecha  = ! empty( $_GET['fecha'] );
		$corte  = isset( $_GET['corte'] ) ? ( '1' === (string) $_GET['corte'] ) : true;
		$crudo  = isset( $_GET['ids'] ) ? wp_unslash( $_GET['ids'] ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! isset( $medidas[ $tamano ] ) ) {
			$tamano = 'mediana';
		}

		$copias = max( 1, min( 100, $copias ) );

		$ids = is_array( $crudo )
			? array_map( 'absint', $crudo )
			: array_map( 'absint', preg_split( '/[,\s]+/', sanitize_text_field( $crudo ) ) );

		$ids = array_filter( $ids );

		nocache_headers();

		$this->render(
			$ids ? MIPOS_Catalog::por_ids( $ids ) : array(),
			array(
				'tamano' => $tamano,
				'copias' => $copias,
				'antes'  => $antes,
				'codigo' => $codigo,
				'fecha'  => $fecha,
				'corte'  => $corte,
				'ids'    => $ids,
			)
		);

		exit;
	}

	/**
	 * El CSS propio de la hoja.
	 *
	 * `inline-block` y nunca una rejilla, por lo mismo que la hoja de códigos:
	 * al imprimir varias páginas `display: grid` parte las filas distinto en
	 * cada navegador y una etiqueta cortada entre dos hojas no sirve.
	 *
	 * @param array $m     Medidas del tamaño.
	 * @param bool  $corte Si se dibujan las líneas de recorte.
	 * @return string
	 */
	private function estilos( $m, $corte ) {
		ob_start();
		?>
		@page { size: A4 portrait; margin: <?php echo esc_html( $m['margen_v'] ); ?>mm <?php echo esc_html( $m['margen_h'] ); ?>mm; }

		.hoja {
			max-width: 210mm;
			padding: <?php echo esc_html( $m['margen_v'] ); ?>mm <?php echo esc_html( $m['margen_h'] ); ?>mm;
		}

		@media screen and ( min-width: 830px ) {
			.hoja { width: 210mm; }
		}

		/* Sin `font-size: 0` el espacio entre dos `inline-block` del HTML se
		   dibuja como un hueco y la última columna se cae de la fila. */
		.rejilla { font-size: 0; }

		.etiqueta {
			display: inline-block;
			vertical-align: top;
			width: <?php echo esc_html( $m['ancho'] ); ?>mm;
			height: <?php echo esc_html( $m['alto'] ); ?>mm;
			padding: 2mm;
			text-align: center;
			overflow: hidden;
			break-inside: avoid;
			<?php if ( $corte ) : ?>
			border: 0.2mm dashed #c3c4c7;
			<?php endif; ?>
		}

		/* Dos renglones exactos y corta: un nombre largo no puede empujar el
		   precio fuera de la etiqueta. */
		.etiqueta__nombre {
			display: block;
			font-size: <?php echo esc_html( $m['nombre_pt'] ); ?>pt;
			line-height: 1.15;
			height: <?php echo esc_html( 2 * 1.15 * $m['nombre_pt'] * 0.3528 ); ?>mm;
			overflow: hidden;
			color: #1d2327;
		}

		.etiqueta__precio {
			display: block;
			font-size: <?php echo esc_html( $m['precio_pt'] ); ?>pt;
			font-weight: 700;
			line-height: 1.1;
			letter-spacing: -0.01em;
			white-space: nowrap;
		}

		/* El símbolo, chico y arriba: lo que se lee desde lejos es el número. */
		.etiqueta__simbolo {
			font-size: <?php echo esc_html( round( $m['precio_pt'] * 0.5, 1 ) ); ?>pt;
			vertical-align: <?php echo esc_html( 0.28 * $m['precio_pt'] ); ?>%;
			margin-right: 0.3mm;
		}

		.etiqueta__antes {
			display: block;
			font-size: <?php echo esc_html( $m['antes_pt'] ); ?>pt;
			color: #646970;
			text-decoration: line-through;
			line-height: 1.2;
		}

		.etiqueta .codigo { display: block; margin: 0.5mm auto 0; }

		.etiqueta__fecha {
			display: block;
			font-size: 5pt;
			color: #8c8f94;
			line-height: 1.1;
		}

		.opciones {
			max-width: 210mm;
			margin: 0 auto 14px;
			background: #fff;
			border: 1px solid #dcdcde;
			border-radius: 4px;
			padding: 12px 14px;
			display: flex;
			gap: 14px;
			align-items: flex-end;
			flex-wrap: wrap;
		}

		.opciones label { display: block; font-size: 12px; color: #50575e; }
		.opciones label span { display: block; margin-bottom: 3px; }
		.opciones select, .opciones input[type="number"] { font: inherit; font-size: 13px; padding: 5px 6px; border: 1px solid #8c8f94; border-radius: 4px; }
		.opciones .marcas { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
		.opciones .marcas label { display: flex; gap: 5px; align-items: center; }
		.opciones button { font: inherit; font-size: 13px; padding: 7px 14px; border-radius: 4px; border: 1px solid #2271b1; background: #fff; color: #2271b1; cursor: pointer; }
		.opciones__nota { flex: 1 0 100%; margin: 4px 0 0; color: #646970; font-size: 12px; }

		.aviso {
			max-width: 210mm;
			margin: 0 auto 14px;
			border-left: 4px solid #dba617;
			background: #fff;
			padding: 10px 14px;
			font-size: 12px;
		}

		.aviso strong { display: block; }
		.aviso__lista { display: block; color: #50575e; }
		.aviso__consejo { display: block; margin-top: 5px; }

		@media print {
			.opciones, .aviso { display: none; }
			.hoja { padding: 0; }
		}
		<?php
		return ob_get_clean();
	}

	/**
	 * Dibuja la hoja.
	 *
	 * @param array $filas    Productos del catálogo.
	 * @param array $opciones tamano, copias, antes, codigo, fecha, corte, ids.
	 */
	private function render( $filas, $opciones ) {
		$medidas = self::medidas();
		$m       = $medidas[ $opciones['tamano'] ];
		$titulo  = __( 'Etiquetas de precio', 'mipos' );
		$hoy     = wp_date( 'd/m/Y' );

		$sin_precio = array();
		$etiquetas  = array();

		foreach ( $filas as $fila ) {
			// El precio que se cobra de verdad: el de oferta si la hay.
			$precio = '' === $fila['venta'] ? $fila['precio'] : $fila['venta'];

			// Sin precio, la etiqueta saldría en blanco. Es el equivalente al
			// "sin código" de la hoja de barras: fuera, y se avisa cuáles.
			if ( '' === $precio || $precio <= 0 ) {
				$sin_precio[] = $fila['nombre'];
				continue;
			}

			// Solo se tacha cuando de verdad hay dos precios distintos.
			$normal = ( '' !== $fila['precio'] && $fila['precio'] > $precio ) ? $fila['precio'] : '';

			$svg = '';

			if ( $opciones['codigo'] && '' !== trim( $fila['codigo'] ) ) {
				$svg = MIPOS_Barcode_SVG::svg(
					$fila['codigo'],
					array(
						'ancho_max' => $m['ancho'] - 6,
						'alto'      => $m['barras'],
					)
				);
			}

			$etiquetas[] = array(
				'nombre' => $fila['nombre'],
				'precio' => $precio,
				'normal' => $normal,
				'svg'    => $svg,
			);
		}

		$total = count( $etiquetas ) * $opciones['copias'];
		$tope  = $total > self::MAXIMO;

		MIPOS_Doc::head(
			$titulo,
			array( 'estilos' => $this->estilos( $m, $opciones['corte'] ) )
		);

		MIPOS_Doc::toolbar(
			array(
				'volver'       => admin_url( 'admin.php?page=mipos-catalogo' ),
				'volver_texto' => __( 'Volver al Catálogo', 'mipos' ),
			)
		);
		?>

	<form class="opciones" method="get" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="mipos_price_labels">
		<input type="hidden" name="ids" value="<?php echo esc_attr( implode( ',', $opciones['ids'] ) ); ?>">
		<?php wp_nonce_field( 'mipos_barcode_labels' ); ?>

		<label>
			<span><?php esc_html_e( 'Tamaño de la etiqueta', 'mipos' ); ?></span>
			<select name="tamano">
				<?php foreach ( $medidas as $mipos_clave => $mipos_datos ) : ?>
					<option value="<?php echo esc_attr( $mipos_clave ); ?>" <?php selected( $mipos_clave, $opciones['tamano'] ); ?>>
						<?php echo esc_html( $mipos_datos['nombre'] ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</label>

		<label>
			<span><?php esc_html_e( 'Copias de cada uno', 'mipos' ); ?></span>
			<input type="number" name="copias" min="1" max="100" value="<?php echo esc_attr( $opciones['copias'] ); ?>" style="width: 5em;">
		</label>

		<div class="marcas">
			<label>
				<input type="hidden" name="antes" value="0">
				<input type="checkbox" name="antes" value="1" <?php checked( $opciones['antes'] ); ?>>
				<?php esc_html_e( 'Precio anterior tachado', 'mipos' ); ?>
			</label>
			<label>
				<input type="checkbox" name="codigo" value="1" <?php checked( $opciones['codigo'] ); ?>>
				<?php esc_html_e( 'Código de barras', 'mipos' ); ?>
			</label>
			<label>
				<input type="checkbox" name="fecha" value="1" <?php checked( $opciones['fecha'] ); ?>>
				<?php esc_html_e( 'Fecha de impresión', 'mipos' ); ?>
			</label>
			<label>
				<input type="hidden" name="corte" value="0">
				<input type="checkbox" name="corte" value="1" <?php checked( $opciones['corte'] ); ?>>
				<?php esc_html_e( 'Líneas para recortar', 'mipos' ); ?>
			</label>
		</div>

		<button type="submit"><?php esc_html_e( 'Rehacer la hoja', 'mipos' ); ?></button>

		<p class="opciones__nota"><?php esc_html_e( 'Al imprimir, elige tamaño real o 100 %. Si la impresora “ajusta a la página”, las etiquetas salen más chicas de lo que dice aquí.', 'mipos' ); ?></p>
	</form>

	<?php if ( $sin_precio ) : ?>
		<div class="aviso">
			<strong><?php esc_html_e( 'Estos no salen porque no tienen precio:', 'mipos' ); ?></strong>
			<span class="aviso__lista"><?php echo esc_html( implode( ' · ', $sin_precio ) ); ?></span>
			<span class="aviso__consejo"><?php esc_html_e( 'Pónselo en el Catálogo y vuelve a imprimir.', 'mipos' ); ?></span>
		</div>
	<?php endif; ?>

	<?php if ( $tope ) : ?>
		<div class="aviso">
			<strong>
				<?php
				printf(
					/* translators: 1: cuántas se pidieron, 2: el tope */
					esc_html__( 'Pediste %1$s etiquetas y el tope es %2$s.', 'mipos' ),
					esc_html( number_format_i18n( $total ) ),
					esc_html( number_format_i18n( self::MAXIMO ) )
				);
				?>
			</strong>
			<?php esc_html_e( 'Se imprimen las primeras. Haz el resto en una segunda tanda.', 'mipos' ); ?>
		</div>
	<?php endif; ?>

	<div class="hoja">
		<?php if ( ! $etiquetas ) : ?>
			<p class="sin"><?php esc_html_e( 'No hay nada que imprimir: ninguno de los productos elegidos tiene precio.', 'mipos' ); ?></p>
		<?php else : ?>
			<div class="rejilla">
				<?php
				$mipos_puestas = 0;

				foreach ( $etiquetas as $mipos_etiqueta ) :
					for ( $mipos_copia = 0; $mipos_copia < $opciones['copias']; $mipos_copia++ ) :
						if ( $mipos_puestas >= self::MAXIMO ) {
							break 2;
						}

						$mipos_puestas++;
						$mipos_partido = self::partir_precio( $mipos_etiqueta['precio'] );
						?>
						<div class="etiqueta">
							<span class="etiqueta__nombre"><?php echo esc_html( $mipos_etiqueta['nombre'] ); ?></span>

							<?php if ( $opciones['antes'] && '' !== $mipos_etiqueta['normal'] ) : ?>
								<span class="etiqueta__antes"><?php echo esc_html( mipos_price_text( $mipos_etiqueta['normal'] ) ); ?></span>
							<?php endif; ?>

							<span class="etiqueta__precio">
								<?php if ( $mipos_partido['izquierda'] ) : ?>
									<span class="etiqueta__simbolo"><?php echo esc_html( $mipos_partido['simbolo'] ); ?></span><?php echo esc_html( $mipos_partido['numero'] ); ?>
								<?php else : ?>
									<?php echo esc_html( $mipos_partido['numero'] ); ?><span class="etiqueta__simbolo"><?php echo esc_html( $mipos_partido['simbolo'] ); ?></span>
								<?php endif; ?>
							</span>

							<?php if ( $mipos_etiqueta['svg'] ) : ?>
								<?php
								// El SVG lo arma MIPOS_Barcode_SVG con datos ya
								// escapados; no viene de fuera.
								echo $mipos_etiqueta['svg']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								?>
							<?php endif; ?>

							<?php if ( $opciones['fecha'] ) : ?>
								<span class="etiqueta__fecha"><?php echo esc_html( $hoy ); ?></span>
							<?php endif; ?>
						</div>
						<?php
					endfor;
				endforeach;
				?>
			</div>
		<?php endif; ?>
	</div>

		<?php
		MIPOS_Doc::foot(
			array(
				'archivo' => 'etiquetas-de-precio',
				'titulo'  => $titulo,
			)
		);
	}
}
