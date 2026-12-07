<?php
/**
 * Capital dormido: la hoja de lo que no se mueve.
 *
 * Hermana de `MIPOS_Restock_Doc`, y por la misma razón sale **entera**: paginar
 * es cosa de la pantalla. Esta es para sentarse a decidir qué liquidar, y para
 * eso hay que ver la lista completa de una vez.
 *
 * Los números salen de `MIPOS_Inventory::dormant()`, la misma función que dibuja
 * el panel de Reportes, así que la hoja y la pantalla no pueden discrepar.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Arma e imprime la lista de capital dormido.
 */
class MIPOS_Dormant_Doc {

	/**
	 * Hooks.
	 */
	public function __construct() {
		add_action( 'admin_post_mipos_dormant_report', array( $this, 'output' ) );
	}

	/**
	 * URL firmada de la lista, con el filtro que se esté viendo.
	 *
	 * @param int $dias Días sin vender.
	 * @return string
	 */
	public static function url( $dias ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'mipos_dormant_report',
					'dias'   => $dias,
				),
				admin_url( 'admin-post.php' )
			),
			'mipos_dormant_report'
		);
	}

	/**
	 * Entrega la hoja.
	 */
	public function output() {
		if ( ! current_user_can( MIPOS_CAP ) ) {
			wp_die( esc_html__( 'No tienes permiso para hacer esto.', 'mipos' ) );
		}

		check_admin_referer( 'mipos_dormant_report' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$dias = isset( $_GET['dias'] ) ? (int) wp_unslash( $_GET['dias'] ) : 60;

		nocache_headers();

		$this->render(
			MIPOS_Inventory::dormant(
				array(
					'dias'   => $dias,
					'limite' => PHP_INT_MAX,
				)
			)
		);
	}

	/**
	 * Dibuja la hoja.
	 *
	 * @param array $datos Lo que devuelve MIPOS_Inventory::dormant().
	 */
	private function render( $datos ) {
		$titulo = __( 'Capital dormido', 'mipos' );

		MIPOS_Doc::head(
			$titulo,
			array(
				// La columna para anotar a mano, igual que en "qué reponer".
				'estilos' => '.anotar { width: 90px; border-left: 1px solid #dcdcde; }',
			)
		);

		MIPOS_Doc::toolbar(
			array(
				'volver'       => admin_url( 'admin.php?page=mipos-reportes#mipos-dormido' ),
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
					/* translators: días sin venderse */
					esc_html__( 'Con stock y sin venderse en %d días', 'mipos' ),
					(int) $datos['dias']
				);
				?>
			</span>
			<span><?php echo esc_html( wp_date( 'd-m-Y H:i' ) ); ?></span>
		</div>

		<div class="destacado">
			<span class="destacado__rotulo"><?php esc_html_e( 'Plata parada', 'mipos' ); ?></span>
			<span class="destacado__valor"><?php echo esc_html( mipos_price_text( $datos['parado'] ) ); ?></span>
		</div>

		<?php if ( empty( $datos['filas'] ) ) : ?>
			<p class="sin"><?php esc_html_e( 'No hay nada quieto con ese filtro. Toda la mercadería se está moviendo.', 'mipos' ); ?></p>
		<?php else : ?>
			<div class="tabla-scroll">
				<table class="detalle">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Producto', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Stock', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Costo', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Plata parada', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Precio', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Última venta', 'mipos' ); ?></th>
							<th class="num"><?php esc_html_e( 'Qué hacer', 'mipos' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $datos['filas'] as $mipos_fila ) : ?>
							<tr>
								<td><?php echo esc_html( $mipos_fila['nombre'] ); ?></td>
								<td class="num"><?php echo esc_html( wc_stock_amount( $mipos_fila['stock'] ) ); ?></td>
								<td class="num"><?php echo esc_html( $mipos_fila['costo'] ? mipos_price_text( $mipos_fila['costo'] ) : '—' ); ?></td>
								<td class="num">
									<?php if ( $mipos_fila['parado'] > 0 ) : ?>
										<strong><?php echo esc_html( mipos_price_text( $mipos_fila['parado'] ) ); ?></strong>
									<?php else : ?>
										<span class="sin"><?php esc_html_e( 'sin costo', 'mipos' ); ?></span>
									<?php endif; ?>
								</td>
								<td class="num"><?php echo esc_html( $mipos_fila['precio'] ? mipos_price_text( $mipos_fila['precio'] ) : '—' ); ?></td>
								<td class="num">
									<?php
									// En el papel importa igual o más: el que va a la bodega
									// con la hoja necesita saber desde cuándo no sale.
									echo esc_html(
										! empty( $mipos_fila['ultima_venta'] )
											? mysql2date( 'd/m/Y', $mipos_fila['ultima_venta'] )
											: __( 'nunca', 'mipos' )
									);
									?>
								</td>
								<?php
								// En blanco para anotar a mano: liquidar, devolver al
								// proveedor, regalar con otra compra. Es una hoja para
								// sentarse a decidir, no para mirar.
								?>
								<td class="num anotar"></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>

		<?php if ( $datos['sin_costo'] > 0 ) : ?>
			<p class="nota">
				<?php
				printf(
					/* translators: cuántos productos no tienen costo anotado */
					esc_html( _n( '%d producto no tiene costo anotado, así que no suma a la plata parada: el total de arriba se queda corto.', '%d productos no tienen costo anotado, así que no suman a la plata parada: el total de arriba se queda corto.', $datos['sin_costo'], 'mipos' ) ),
					(int) $datos['sin_costo']
				);
				?>
			</p>
		<?php endif; ?>

		<p class="nota">
			<?php esc_html_e( 'Es lo que tiene stock y no vendió ni una unidad en la ventana. "Plata parada" es el stock por su costo: lo que pagaste y todavía no vuelve. Lo que no controla stock queda fuera, porque sin cantidad no hay nada que contar. Para una variación cuentan también las ventas anotadas a su producto padre.', 'mipos' ); ?>
		</p>
	</div>

		<?php
		MIPOS_Doc::foot(
			array(
				'archivo' => 'capital-dormido-' . wp_date( 'Y-m-d' ),
				'titulo'  => $titulo,
			)
		);
	}
}
