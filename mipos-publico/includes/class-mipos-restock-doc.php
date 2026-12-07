<?php
/**
 * Qué reponer: la lista para llevar al proveedor.
 *
 * La misma lista del panel de Reportes, pero en una hoja que se imprime o se
 * guarda como PDF. Sale **entera**: paginar es cosa de la pantalla, para no
 * tener que desplazarse; el papel se lleva a la compra y ahí se quiere todo de
 * una vez.
 *
 * Los números salen de `MIPOS_Inventory::to_restock()`, la misma función que
 * dibuja el panel, así que la hoja y la pantalla no pueden discrepar.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Arma e imprime la lista de reposición.
 */
class MIPOS_Restock_Doc {

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_post_mipos_restock_report', array( $this, 'output' ) );
	}

	/**
	 * URL firmada de la lista, con los filtros que se estén viendo.
	 *
	 * @param float $minimo Unidades o menos para considerarlo bajo.
	 * @param int   $dias   Ventana de ventas.
	 * @return string
	 */
	public static function url( $minimo, $dias ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'mipos_restock_report',
					'min'    => $minimo,
					'dias'   => $dias,
				),
				admin_url( 'admin-post.php' )
			),
			'mipos_restock_report'
		);
	}

	/**
	 * Entrega la hoja.
	 */
	public function output() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_restock_report' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$minimo = isset( $_GET['min'] ) ? (float) wp_unslash( $_GET['min'] ) : 3;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$dias = isset( $_GET['dias'] ) ? (int) wp_unslash( $_GET['dias'] ) : 30;

		nocache_headers();

		$this->render(
			MIPOS_Inventory::to_restock(
				array(
					'minimo' => $minimo,
					'dias'   => $dias,
					// Sin corte: `PHP_INT_MAX` y no un número grande a dedo,
					// que tarde o temprano se queda corto sin avisar.
					'limite' => PHP_INT_MAX,
				)
			)
		);
	}

	/**
	 * Dibuja la hoja.
	 *
	 * @param array $datos Lo que devuelve MIPOS_Inventory::to_restock().
	 */
	private function render( $datos ) {
		$titulo = __( 'Qué reponer', 'mipos' );

		MIPOS_Doc::head(
			$titulo,
			array(
				// La columna para anotar a mano: un recuadro vacío con ancho fijo,
				// para que se note que hay que escribir ahí.
				'estilos' => '.anotar { width: 60px; border-left: 1px solid #dcdcde; }',
			)
		);

		MIPOS_Doc::toolbar(
			array(
				'volver'       => admin_url( 'admin.php?page=mipos-reportes#mipos-reponer' ),
				'volver_texto' => __( 'Volver a Reportes', 'mipos' ),
			)
		);
		?>

	<div class="hoja">
		<h1><?php echo esc_html( $titulo ); ?></h1>

		<?php MIPOS_Doc::business_header(); ?>

		<div class="meta">
			<span>
				<?php
				printf(
					/* translators: 1: stock mínimo, 2: días de la ventana */
					esc_html__( '%1$s unidades o menos · vendidos en los últimos %2$d días', 'mipos' ),
					esc_html( wc_stock_amount( $datos['minimo'] ) ),
					(int) $datos['dias']
				);
				?>
			</span>
			<span><?php echo esc_html( wp_date( 'd-m-Y H:i' ) ); ?></span>
		</div>

		<div class="destacado">
			<span class="destacado__rotulo"><?php esc_html_e( 'Productos por reponer', 'mipos' ); ?></span>
			<span class="destacado__valor"><?php echo esc_html( number_format_i18n( $datos['total'] ) ); ?></span>
		</div>

		<?php if ( empty( $datos['filas'] ) ) : ?>
			<p class="sin"><?php esc_html_e( 'No hay nada bajo con esos filtros. Nada que comprar por ahora.', 'mipos' ); ?></p>
		<?php else : ?>
			<div class="tabla-scroll">
				<table class="detalle">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Producto', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Stock', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Mínimo', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Vendidas', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Le quedan', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Costo', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Traer', 'mipos' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $datos['filas'] as $mipos_fila ) : ?>
							<tr>
								<td><?php echo esc_html( $mipos_fila['nombre'] ); ?></td>
								<td class="num <?php echo $mipos_fila['stock'] <= 0 ? 'debe' : ''; ?>">
									<?php echo esc_html( wc_stock_amount( $mipos_fila['stock'] ) ); ?>
								</td>
								<td class="num"><?php echo esc_html( wc_stock_amount( $mipos_fila['minimo'] ) ); ?></td>
								<td class="num"><?php echo esc_html( wc_stock_amount( $mipos_fila['vendidas'] ) ); ?></td>
								<td class="num">
									<?php
									if ( $mipos_fila['stock'] <= 0 ) {
										echo '<span class="debe">' . esc_html__( 'sin stock', 'mipos' ) . '</span>';
									} else {
										printf(
											/* translators: días de stock que quedan al ritmo de venta */
											esc_html( _n( '%d día', '%d días', (int) $mipos_fila['dias'], 'mipos' ) ),
											(int) $mipos_fila['dias']
										);
									}
									?>
								</td>
								<td class="num"><?php echo esc_html( $mipos_fila['costo'] ? mipos_price_text( $mipos_fila['costo'] ) : '—' ); ?></td>
								<?php
								// Una columna en blanco para anotar a mano cuánto se
								// pide. La lista se lleva al proveedor en papel y ahí
								// el lápiz es más rápido que cualquier pantalla.
								?>
								<td class="num anotar"></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>

		<p class="nota">
			<?php esc_html_e( 'Solo aparece lo que se vendió en la ventana: algo en cero que hace meses no sale no es urgente. "Le quedan" son los días que aguanta el stock al ritmo de venta de esos días, y por eso lo de arriba se acaba antes. Si un producto tiene su propio aviso de stock bajo en WooCommerce, manda ese y no el mínimo de esta hoja.', 'mipos' ); ?>
		</p>
	</div>

		<?php
		MIPOS_Doc::foot(
			array(
				'archivo' => 'que-reponer-' . wp_date( 'Y-m-d' ),
				'titulo'  => $titulo,
			)
		);
	}
}
