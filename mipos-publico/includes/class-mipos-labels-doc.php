<?php
/**
 * Hoja de etiquetas con los códigos de barras del catálogo.
 *
 * Para el producto que NO trae código impreso de fábrica: el que se envasa en
 * la tienda, el que llegó suelto, el que se le inventó un código para poder
 * venderlo con el lector. Se imprime la etiqueta, se pega, y ese producto pasa
 * a venderse pasando el lector como cualquier otro.
 *
 * **Se imprime el código que el producto YA tiene**, no uno nuevo: la etiqueta
 * tiene que devolver al escanearla exactamente la misma cadena que está
 * guardada, o el POS no encuentra el producto. De elegir la simbología que
 * cumple eso se encarga MIPOS_Barcode_SVG.
 *
 * Es una hoja A4 que imprime el navegador, con el molde de MIPOS_Doc, igual
 * que los otros seis documentos. Sin librería de PDF y sin librería de códigos
 * de barras.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Arma la hoja de etiquetas.
 */
class MIPOS_Labels_Doc {

	/**
	 * Tope de etiquetas por hoja.
	 *
	 * Con el tamaño chico son 65 por página: 600 son nueve hojas y ya es un
	 * trabajo de imprenta, no una etiqueta que se pega en el mostrador. El tope
	 * está para que un "copias = 999" mal tecleado no tire el servidor.
	 */
	const MAXIMO = 600;

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_post_mipos_barcode_labels', array( $this, 'output' ) );
	}

	/**
	 * Los tres tamaños de etiqueta.
	 *
	 * Las medidas están pensadas para que las filas entren justas en el alto
	 * útil de una A4, así que la segunda hoja empieza a la misma altura que la
	 * primera. Si se cambia una medida hay que rehacer la cuenta:
	 * ( 297 - 2 × margen_v ) / alto tiene que dar un número entero.
	 *
	 * @return array
	 */
	public static function medidas() {
		return array(
			'chica'   => array(
				/* translators: medidas de la etiqueta */
				'nombre'   => __( 'Chica · 38 × 21 mm · 65 por hoja', 'mipos' ),
				'columnas' => 5,
				'ancho'    => 38,
				'alto'     => 21.2,
				'margen_h' => 10,
				'margen_v' => 10.7,
				'barras'   => 7.5,
				'nombre_pt' => 5.2,
				'digitos_pt' => 5.6,
				'precio_pt' => 6.5,
			),
			'mediana' => array(
				'nombre'   => __( 'Mediana · 48 × 26 mm · 40 por hoja', 'mipos' ),
				'columnas' => 4,
				'ancho'    => 48,
				'alto'     => 26,
				'margen_h' => 9,
				'margen_v' => 18.5,
				'barras'   => 9.5,
				'nombre_pt' => 6,
				'digitos_pt' => 6.5,
				'precio_pt' => 8,
			),
			'grande'  => array(
				'nombre'   => __( 'Grande · 64 × 34 mm · 24 por hoja', 'mipos' ),
				'columnas' => 3,
				'ancho'    => 64,
				'alto'     => 34,
				'margen_h' => 9,
				'margen_v' => 12.5,
				'barras'   => 13,
				'nombre_pt' => 7.5,
				'digitos_pt' => 8,
				'precio_pt' => 10,
			),
		);
	}

	/**
	 * URL firmada de la hoja.
	 *
	 * @param array $ids  Productos.
	 * @param array $args tamano, copias, precio.
	 * @return string
	 */
	public static function url( $ids, $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'tamano' => 'mediana',
				'copias' => 1,
				'precio' => 0,
				'corte'  => 1,
			)
		);

		return add_query_arg(
			array(
				'action'   => 'mipos_barcode_labels',
				'ids'      => implode( ',', array_map( 'absint', (array) $ids ) ),
				'tamano'   => $args['tamano'],
				'copias'   => (int) $args['copias'],
				'precio'   => $args['precio'] ? 1 : 0,
				'corte'    => $args['corte'] ? 1 : 0,
				'_wpnonce' => wp_create_nonce( 'mipos_barcode_labels' ),
			),
			admin_url( 'admin-post.php' )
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
		$precio = ! empty( $_GET['precio'] );
		// Sin el parámetro — que es como se llega desde el Catálogo — las
		// líneas van puestas: lo normal es recortar. El formulario de la hoja sí
		// manda siempre el valor, con un campo oculto delante de la casilla,
		// porque una casilla sin marcar no manda nada y sin eso no habría forma
		// de apagarlas.
		$corte  = isset( $_GET['corte'] ) ? ( '1' === (string) $_GET['corte'] ) : true;
		$crudo  = isset( $_GET['ids'] ) ? wp_unslash( $_GET['ids'] ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! isset( $medidas[ $tamano ] ) ) {
			$tamano = 'mediana';
		}

		$copias = max( 1, min( 100, $copias ) );

		// Del Catálogo llegan como `ids[]`, una casilla por producto; del
		// formulario de esta misma hoja, como una lista separada por comas.
		$ids = is_array( $crudo )
			? array_map( 'absint', $crudo )
			: array_map( 'absint', preg_split( '/[,\s]+/', sanitize_text_field( $crudo ) ) );

		$ids = array_filter( $ids );

		$filas = $ids ? MIPOS_Catalog::por_ids( $ids ) : array();

		nocache_headers();

		$this->render(
			$filas,
			array(
				'tamano' => $tamano,
				'copias' => $copias,
				'precio' => $precio,
				'corte'  => $corte,
				'ids'    => $ids,
			)
		);

		exit;
	}

	/**
	 * El CSS propio de la hoja de etiquetas.
	 *
	 * Las etiquetas van en `inline-block` y no en una rejilla: al imprimir
	 * varias páginas, `display: grid` parte las filas de forma distinta según
	 * el navegador, y una etiqueta cortada por la mitad entre dos hojas no
	 * sirve para nada. El `inline-block` con alto fijo se reparte igual en
	 * todos.
	 *
	 * @param array $m     Medidas del tamaño elegido.
	 * @param bool  $corte Si se dibujan las líneas para recortar.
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

		/* Con sitio de sobra, la hoja se dibuja al ancho EXACTO del papel para que
		   la vista previa no mienta: cuatro etiquetas por fila piden 192 mm y, si
		   se deja encoger unos milímetros — la barra de desplazamiento ya se come
		   cuatro —, en pantalla se reacomodan a tres mientras que en el papel
		   salen cuatro. Más abajo se prefiere que se reacomoden antes que una hoja
		   que se sale de la pantalla. */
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
			padding: 1mm 1.5mm;
			text-align: center;
			overflow: hidden;
			break-inside: avoid;
			<?php if ( $corte ) : ?>
			border: 0.2mm dashed #c3c4c7;
			<?php endif; ?>
		}

		.etiqueta__nombre {
			display: block;
			font-size: <?php echo esc_html( $m['nombre_pt'] ); ?>pt;
			line-height: 1.15;
			height: <?php echo esc_html( 2 * 1.15 * $m['nombre_pt'] * 0.3528 ); ?>mm;
			overflow: hidden;
			color: #1d2327;
		}

		.etiqueta .codigo { display: block; margin: 0.6mm auto 0.3mm; }

		.etiqueta__digitos {
			display: block;
			font-family: ui-monospace, "Courier New", monospace;
			font-size: <?php echo esc_html( $m['digitos_pt'] ); ?>pt;
			letter-spacing: 0.08em;
			line-height: 1;
		}

		.etiqueta__precio {
			display: block;
			font-size: <?php echo esc_html( $m['precio_pt'] ); ?>pt;
			font-weight: 700;
			line-height: 1.3;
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
		.opciones .marcas { display: flex; gap: 12px; align-items: center; }
		.opciones .marcas label { display: flex; gap: 5px; align-items: center; }
		.opciones button { font: inherit; font-size: 13px; padding: 7px 14px; border-radius: 4px; border: 1px solid #2271b1; background: #fff; color: #2271b1; cursor: pointer; }

		/* La nota ocupa su propio renglón: la barra es `flex`, así que se le da
		   el ancho entero para que baje. */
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
	 * @param array $filas     Productos del catálogo.
	 * @param array $opciones  tamano, copias, precio, corte, ids.
	 */
	private function render( $filas, $opciones ) {
		$medidas = self::medidas();
		$m       = $medidas[ $opciones['tamano'] ];
		$titulo  = __( 'Códigos de barras', 'mipos' );

		// El ancho que le queda al dibujo dentro de la etiqueta, descontando el
		// margen interior.
		$ancho_util = $m['ancho'] - 3;

		$sin_codigo = array();
		$apretados  = array();
		$etiquetas  = array();

		foreach ( $filas as $fila ) {
			if ( '' === trim( $fila['codigo'] ) ) {
				$sin_codigo[] = $fila['nombre'];
				continue;
			}

			$svg = MIPOS_Barcode_SVG::svg(
				$fila['codigo'],
				array(
					'ancho_max' => $ancho_util,
					'alto'      => $m['barras'],
				)
			);

			if ( '' === $svg ) {
				$sin_codigo[] = $fila['nombre'];
				continue;
			}

			$medida = MIPOS_Barcode_SVG::medida( $fila['codigo'], $ancho_util );

			if ( ! $medida['cabe'] ) {
				$apretados[] = $fila['nombre'];
			}

			$etiquetas[] = array(
				'nombre' => $fila['nombre'],
				'codigo' => $fila['codigo'],
				'precio' => '' === $fila['venta'] ? $fila['precio'] : $fila['venta'],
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
		<input type="hidden" name="action" value="mipos_barcode_labels">
		<input type="hidden" name="ids" value="<?php echo esc_attr( implode( ',', $opciones['ids'] ) ); ?>">
		<?php wp_nonce_field( 'mipos_barcode_labels' ); ?>

		<label>
			<span><?php esc_html_e( 'Tamaño de la etiqueta', 'mipos' ); ?></span>
			<select name="tamano">
				<?php foreach ( $medidas as $clave => $datos ) : ?>
					<option value="<?php echo esc_attr( $clave ); ?>" <?php selected( $clave, $opciones['tamano'] ); ?>>
						<?php echo esc_html( $datos['nombre'] ); ?>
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
				<input type="checkbox" name="precio" value="1" <?php checked( $opciones['precio'] ); ?>>
				<?php esc_html_e( 'Poner el precio', 'mipos' ); ?>
			</label>
			<label>
				<input type="hidden" name="corte" value="0">
				<input type="checkbox" name="corte" value="1" <?php checked( $opciones['corte'] ); ?>>
				<?php esc_html_e( 'Líneas para recortar', 'mipos' ); ?>
			</label>
		</div>

		<button type="submit"><?php esc_html_e( 'Rehacer la hoja', 'mipos' ); ?></button>

		<?php
		// Lo primero que sale mal al imprimir etiquetas: la impresora encoge la
		// hoja para que "quepa" y las medidas dejan de ser las que dice el
		// selector. No se puede forzar desde acá; se avisa.
		?>
		<p class="opciones__nota"><?php esc_html_e( 'Al imprimir, elige tamaño real o 100 %. Si la impresora “ajusta a la página”, las etiquetas salen más chicas de lo que dice aquí.', 'mipos' ); ?></p>
	</form>

		<?php if ( $sin_codigo ) : ?>
			<div class="aviso">
				<strong><?php esc_html_e( 'Estos no salen porque no tienen código:', 'mipos' ); ?></strong>
				<span class="aviso__lista"><?php echo esc_html( implode( ' · ', $sin_codigo ) ); ?></span>
				<span class="aviso__consejo"><?php esc_html_e( 'Pónselo en el Catálogo y vuelve a imprimir.', 'mipos' ); ?></span>
			</div>
		<?php endif; ?>

		<?php if ( $apretados ) : ?>
			<div class="aviso">
				<strong><?php esc_html_e( 'Estos códigos quedan muy finos en este tamaño y el lector puede fallar:', 'mipos' ); ?></strong>
				<span class="aviso__lista"><?php echo esc_html( implode( ' · ', $apretados ) ); ?></span>
				<span class="aviso__consejo"><?php esc_html_e( 'Prueba con una etiqueta más grande. Si aun así sigue avisando, el código es demasiado largo para el papel: cámbiaselo por uno más corto en el Catálogo.', 'mipos' ); ?></span>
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
			<p class="sin"><?php esc_html_e( 'No hay nada que imprimir: ninguno de los productos elegidos tiene código de barras.', 'mipos' ); ?></p>
		<?php else : ?>
			<div class="rejilla">
				<?php
				$puestas = 0;

				foreach ( $etiquetas as $etiqueta ) :
					for ( $copia = 0; $copia < $opciones['copias']; $copia++ ) :
						if ( $puestas >= self::MAXIMO ) {
							break 2;
						}

						$puestas++;
						?>
						<div class="etiqueta">
							<span class="etiqueta__nombre"><?php echo esc_html( $etiqueta['nombre'] ); ?></span>
							<?php
							// El SVG lo arma MIPOS_Barcode_SVG con datos ya
							// escapados; no viene de fuera.
							echo $etiqueta['svg']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							?>
							<span class="etiqueta__digitos"><?php echo esc_html( $etiqueta['codigo'] ); ?></span>
							<?php if ( $opciones['precio'] && '' !== $etiqueta['precio'] ) : ?>
								<span class="etiqueta__precio"><?php echo esc_html( mipos_price_text( $etiqueta['precio'] ) ); ?></span>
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
				'archivo' => 'codigos-de-barras',
				'titulo'  => $titulo,
			)
		);
	}
}
