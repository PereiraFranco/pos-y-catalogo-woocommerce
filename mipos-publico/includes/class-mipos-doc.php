<?php
/**
 * Molde de los documentos tamaño carta: la hoja, el encabezado del negocio y
 * la barra de botones.
 *
 * El plugin tiene dos formatos de documento. El de rollo (boleta y corte) vive
 * en MIPOS_Receipt y MIPOS_Cutoff. Este es el otro: una hoja A4 que el
 * navegador imprime o guarda como PDF, sin ninguna librería, igual que el
 * informe de inventario.
 *
 * Es un helper de métodos estáticos y no una clase base a propósito: los
 * documentos comparten decorado, no comportamiento. Cada uno es su propio
 * manejador de `admin_post_` con sus propios datos, y montar una jerarquía de
 * herencia para compartir una hoja de estilos sería peso muerto. Además, así
 * MIPOS_Inventory —que funciona y no tiene por qué tocarse— se queda como
 * está; una clase base habría obligado a migrarlo el primer día.
 *
 * El CSS va escrito aquí y no en un archivo `.css` porque estos documentos
 * arman su propio HTML fuera del ciclo del panel: depender de la cola de
 * estilos de WordPress los dejaría sin formato.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Piezas compartidas de los documentos A4.
 */
class MIPOS_Doc {

	/**
	 * Abre el documento: doctype, estilos y `<body>`.
	 *
	 * @param string $titulo Título de la pestaña.
	 * @param array  $args   orientacion ('portrait'|'landscape'), ancho_hoja y
	 *                       estilos (CSS propio del documento, que se pega al
	 *                       final para poder ganarle al compartido).
	 */
	public static function head( $titulo, $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'orientacion' => 'portrait',
				'ancho_hoja'  => '210mm',
				'estilos'     => '',
			)
		);

		$orientacion = 'landscape' === $args['orientacion'] ? 'landscape' : 'portrait';

		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo esc_html( $titulo ); ?></title>
	<style>
		@page { size: A4 <?php echo esc_html( $orientacion ); ?>; margin: 14mm 12mm; }

		* { box-sizing: border-box; }

		body {
			font: 11px/1.4 -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
			color: #1d2327;
			background: #f0f0f1;
			margin: 0;
			padding: 20px;
		}

		/* Nota debajo del dato de una celda: la venta con descuento del informe
		   de productos, por ejemplo. */
		.nota-fila {
			display: block;
			/* Relativo, no 10px fijos: al imprimir la tabla baja a 9.5px y la nota
			   se quedaba MÁS grande que el dato al que acompaña. */
			font-size: 0.9em;
			color: #50575e;
		}

		/* La hoja simulada en pantalla. Al imprimir se le quitan el fondo, la
		   sombra y los márgenes: de eso se encarga el @media print del final,
		   y los milímetros los pone @page. */
		.hoja {
			background: #fff;
			max-width: <?php echo esc_html( $args['ancho_hoja'] ); ?>;
			margin: 0 auto;
			padding: 18mm 14mm;
			box-shadow: 0 1px 6px rgba( 0, 0, 0, 0.15 );
		}

		h1 { font-size: 19px; margin: 0 0 10px; font-weight: 600; }
		h2 { font-size: 13px; margin: 18px 0 6px; font-weight: 600; }

		.tienda { margin-bottom: 14px; display: flex; gap: 12px; align-items: flex-start; }
		.tienda__logo { width: 64px; flex: none; }
		.tienda__logo img { width: 100%; height: auto; }
		.tienda strong { display: block; font-size: 13px; }
		.tienda span { display: block; color: #50575e; }

		.meta {
			display: flex;
			flex-wrap: wrap;
			gap: 18px;
			border-top: 1px solid #dcdcde;
			border-bottom: 1px solid #dcdcde;
			padding: 8px 0;
			margin-bottom: 14px;
			color: #50575e;
		}

		/* El número que el documento viene a decir. */
		.destacado {
			border: 2px solid #1d2327;
			border-radius: 4px;
			padding: 12px 16px;
			margin: 14px 0;
			display: flex;
			justify-content: space-between;
			align-items: baseline;
			gap: 16px;
		}

		.destacado__rotulo { font-size: 13px; text-transform: uppercase; letter-spacing: 0.04em; }
		.destacado__valor { font-size: 26px; font-weight: 700; white-space: nowrap; }

		table.detalle { width: 100%; border-collapse: collapse; }

		table.detalle th {
			text-align: left;
			font-size: 10px;
			text-transform: uppercase;
			letter-spacing: 0.04em;
			color: #50575e;
			border-bottom: 1.5px solid #1d2327;
			padding: 6px 4px;
		}

		table.detalle td {
			padding: 4px;
			border-bottom: 1px solid #ececec;
			vertical-align: top;
		}

		table.detalle tbody tr:nth-child(even) { background: #fafafa; }

		tfoot th {
			border-top: 1.5px solid #1d2327;
			border-bottom: 0;
			padding-top: 8px;
			font-size: 11px;
			text-transform: none;
			color: #1d2327;
		}

		.num { text-align: right; white-space: nowrap; }
		.sin { color: #8c8f94; }
		.debe { color: #b32d2e; }
		.abono { color: #007017; }
		.nota { margin-top: 14px; color: #646970; font-size: 10px; }

		.firmas { display: flex; gap: 40px; margin-top: 26px; }
		.firmas div { flex: 1; border-top: 1px solid #1d2327; padding-top: 6px; color: #50575e; }

		.barra {
			max-width: <?php echo esc_html( $args['ancho_hoja'] ); ?>;
			margin: 0 auto 14px;
			display: flex;
			gap: 8px;
			align-items: center;
			flex-wrap: wrap;
		}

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

		/* En el teléfono una hoja A4 no cabe. Las tablas tienen columnas con
		   `white-space: nowrap`, así que su ancho mínimo no baja del contenido
		   y se salen de la hoja: la última columna queda cortada por el borde
		   del papel. La página en sí no desborda — medir solo `scrollWidth` no
		   lo detecta —, se sale la tabla de SU contenedor.

		   Se resuelve con menos margen interior y dejando que cada tabla se
		   deslice dentro de su propio recuadro. Va en `@media screen` para que
		   no toque nada de lo impreso, donde en A4 sobra el ancho. */
		@media screen and ( max-width: 760px ) {
			body { padding: 10px; }
			.hoja { padding: 14px 12px; }
			.tabla-scroll { overflow-x: auto; }
			.destacado__valor { font-size: 22px; }
		}

		@media print {
			body { background: #fff; padding: 0; }
			.hoja { box-shadow: none; max-width: none; margin: 0; padding: 0; }
			.barra { display: none; }
			table.detalle { font-size: 9.5px; }
			/* Que la cabecera se repita en cada página y que ninguna fila se
			   parta entre dos hojas. */
			table.detalle thead { display: table-header-group; }
			table.detalle tr { break-inside: avoid; }
		}

		<?php
		// El CSS propio del documento va al final a propósito: con la misma
		// especificidad gana el último, así que puede afinar lo compartido sin
		// pelear con !important.
		echo $args['estilos']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		?>
	</style>
</head>
<body>
		<?php
	}

	/**
	 * Barra de botones. No sale impresa.
	 *
	 * @param array $args volver (URL) y volver_texto.
	 */
	public static function toolbar( $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'volver'       => '',
				'volver_texto' => __( 'Volver', 'mipos' ),
			)
		);
		?>
	<div class="barra">
		<button type="button" onclick="window.print()"><?php esc_html_e( 'Guardar como PDF o imprimir', 'mipos' ); ?></button>
		<?php if ( $args['volver'] ) : ?>
			<a class="sec" href="<?php echo esc_url( $args['volver'] ); ?>"><?php echo esc_html( $args['volver_texto'] ); ?></a>
		<?php endif; ?>
	</div>
		<?php
	}

	/**
	 * Encabezado con el logo y los datos del negocio.
	 */
	public static function business_header() {
		$ajustes  = MIPOS_Settings::all();
		$negocio  = $ajustes['receipt_business'] ? $ajustes['receipt_business'] : get_bloginfo( 'name' );
		$logo     = MIPOS_Settings::logo_url( 'medium' );
		?>
	<div class="tienda">
		<?php if ( $logo ) : ?>
			<div class="tienda__logo"><img src="<?php echo esc_url( $logo ); ?>" alt=""></div>
		<?php endif; ?>
		<div>
			<strong><?php echo esc_html( $negocio ); ?></strong>
			<?php if ( $ajustes['receipt_tax_id'] ) : ?>
				<span><?php echo esc_html( $ajustes['receipt_tax_id'] ); ?></span>
			<?php endif; ?>
			<?php if ( $ajustes['receipt_address'] ) : ?>
				<span><?php echo esc_html( $ajustes['receipt_address'] ); ?></span>
			<?php endif; ?>
			<?php if ( $ajustes['receipt_phone'] ) : ?>
				<span><?php echo esc_html( $ajustes['receipt_phone'] ); ?></span>
			<?php endif; ?>
			<?php if ( $ajustes['receipt_email'] ) : ?>
				<span><?php echo esc_html( $ajustes['receipt_email'] ); ?></span>
			<?php endif; ?>
		</div>
	</div>
		<?php
	}

	/**
	 * Cierra el documento, con los scripts de la imagen.
	 *
	 * Los dos `<script>` se imprimen a mano, sin `wp_enqueue_script()`, porque
	 * este documento arma su propia página fuera del ciclo del panel: no hay
	 * `wp_footer` que dispare la cola. De paso se evita del todo el filtro de
	 * `MIPOS_Modal::own_handles()`, que solo deja pasar los handles que
	 * empiezan por `mipos` — un script encolado como `html2canvas` habría
	 * desaparecido dentro de la ventana emergente sin decir nada, dejando el
	 * botón muerto.
	 *
	 * @param array $args archivo (nombre sin extensión) y titulo.
	 */
	public static function foot( $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'archivo' => 'documento',
				'titulo'  => '',
				// Para el documento cuya barra no dice "Guardar como PDF o
				// imprimir": el comprobante de abono es de rollo y ahí el botón se
				// llama solo "Imprimir", así que mandar a usar uno que no existe
				// sería mentirle justo a quien ya tuvo un problema.
				'i18n'    => array(),
			)
		);

		$config = array(
			'archivo'       => sanitize_file_name( $args['archivo'] ),
			'titulo'        => $args['titulo'],
			// Respaldo por si la hoja no declara `max-width`. Normalmente el
			// ancho lo saca doc.js de la hoja misma: html2canvas retrata la
			// vista de PANTALLA, no la de impresión, y sin fijar el ancho la
			// imagen sale con el texto reacomodado en un teléfono.
			'anchoCaptura'  => 900,
			'i18n'          => array_merge(
				array(
					'descargar'      => __( 'Descargar imagen', 'mipos' ),
					'compartir'      => __( 'Compartir', 'mipos' ),
					'generando'      => __( 'Generando…', 'mipos' ),
					'errorImagen'    => __( 'No se pudo generar la imagen. Usa "Guardar como PDF o imprimir".', 'mipos' ),
					'errorCompartir' => __( 'No se pudo compartir. Prueba con "Descargar imagen".', 'mipos' ),
				),
				$args['i18n']
			),
		);
		?>
		<?php
		// Las banderas no son decorado: `titulo` lleva el **nombre del cliente**, y
		// esto se imprime dentro de un `<script>`. Hoy no es explotable porque
		// `json_encode` escapa la barra y sin `</script>` no se puede cerrar el
		// elemento — pero esa barrera es un efecto colateral de una opción por
		// defecto de PHP, no una decisión: se rompe sola el día que alguien añada
		// `JSON_UNESCAPED_SLASHES` para que una URL se lea mejor. Con `JSON_HEX_*`
		// el `<` sale como `\u003C` y el JavaScript lo lee igual.
		?>
	<script>window.MIPOS_DOC = <?php echo wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?>;</script>
	<script src="<?php echo esc_url( MIPOS_URL . 'assets/js/vendor/html2canvas.min.js?ver=' . MIPOS_VERSION ); ?>"></script>
	<script src="<?php echo esc_url( MIPOS_URL . 'assets/js/doc.js?ver=' . MIPOS_VERSION ); ?>"></script>
</body>
</html>
		<?php
	}
}
