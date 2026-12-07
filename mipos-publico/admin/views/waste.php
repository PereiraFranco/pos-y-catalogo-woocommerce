<?php
/**
 * Merma: anotar un producto roto, vencido o perdido.
 *
 * Se abre como ventana desde Gastos, igual que el retiro y el ingreso de
 * efectivo. Va en dos pasos —buscar el producto y después anotar— a propósito:
 * una merma no es una operación de mostrador que haya que hacer en tres
 * segundos, y así no hace falta ni JavaScript ni un desplegable con los 500
 * productos dentro.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended
$mipos_busca = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
$mipos_pid   = isset( $_GET['producto'] ) ? absint( $_GET['producto'] ) : 0;
// phpcs:enable WordPress.Security.NonceVerification.Recommended

$mipos_elegido = $mipos_pid ? MIPOS_Catalog::por_ids( array( $mipos_pid ) ) : array();
$mipos_elegido = $mipos_elegido ? $mipos_elegido[0] : null;

$mipos_url_base = array(
	'page'  => 'mipos-gastos',
	'merma' => 1,
);
?>
<div class="wrap mipos-wrap mipos-wrap--narrow">

	<?php if ( ! MIPOS_Modal::is_modal() ) : ?>
		<h1><?php esc_html_e( 'Anotar una merma', 'mipos' ); ?></h1>
	<?php endif; ?>

	<?php MIPOS_Admin::notices(); ?>

	<div class="mipos-panel">
		<?php if ( ! $mipos_elegido ) : ?>
			<p class="mipos-hint">
				<?php esc_html_e( 'Lo que se rompió, se venció o se perdió. Baja el stock y queda anotado como gasto, valorizado a lo que te costó — no a lo que ibas a venderlo.', 'mipos' ); ?>
			</p>

			<form method="get">
				<input type="hidden" name="page" value="mipos-gastos">
				<input type="hidden" name="merma" value="1">
				<?php MIPOS_Modal::form_field(); ?>

				<div class="mipos-field">
					<label for="mipos-merma-buscar"><?php esc_html_e( 'Qué producto', 'mipos' ); ?></label>
					<input
						type="text"
						id="mipos-merma-buscar"
						name="q"
						value="<?php echo esc_attr( $mipos_busca ); ?>"
						placeholder="<?php esc_attr_e( 'Nombre, código de barras o SKU…', 'mipos' ); ?>"
						autocomplete="off"
						autofocus
					>
					<p class="mipos-hint"><?php esc_html_e( 'Con el lector, escanea aquí: el código entra y se busca solo.', 'mipos' ); ?></p>
				</div>

				<button type="submit" class="button button-primary"><?php esc_html_e( 'Buscar', 'mipos' ); ?></button>
			</form>

			<?php if ( '' !== $mipos_busca ) : ?>
				<?php
				$mipos_encontrados = MIPOS_Catalog::get_page(
					array(
						'search' => $mipos_busca,
						'per'    => 12,
					)
				);
				?>

				<?php if ( empty( $mipos_encontrados['rows'] ) ) : ?>
					<p class="mipos-empty"><?php esc_html_e( 'Ningún producto con ese nombre o código.', 'mipos' ); ?></p>
				<?php else : ?>
					<ul class="mipos-merma__lista">
						<?php foreach ( $mipos_encontrados['rows'] as $mipos_row ) : ?>
							<li>
								<a href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-gastos', array( 'merma' => 1, 'producto' => $mipos_row['id'] ) ) ); ?>">
									<span class="mipos-merma__nombre"><?php echo esc_html( $mipos_row['nombre'] ); ?></span>
									<span class="mipos-hint">
										<?php
										printf(
											/* translators: 1: stock, 2: costo */
											esc_html__( 'stock %1$s · costo %2$s', 'mipos' ),
											esc_html( null === $mipos_row['stock'] ? __( 'sin control', 'mipos' ) : wc_stock_amount( $mipos_row['stock'] ) ),
											esc_html( '' === $mipos_row['costo'] ? __( 'sin costo', 'mipos' ) : mipos_price_text( $mipos_row['costo'] ) )
										);
										?>
									</span>
								</a>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			<?php endif; ?>

		<?php else : ?>
			<?php
			$mipos_stock = $mipos_elegido['stock'];
			$mipos_costo = '' === $mipos_elegido['costo'] ? 0 : (float) $mipos_elegido['costo'];
			?>

			<div class="mipos-merma__elegido">
				<strong><?php echo esc_html( $mipos_elegido['nombre'] ); ?></strong>
				<span class="mipos-hint">
					<?php
					printf(
						/* translators: stock actual del producto */
						esc_html__( 'Quedan %s en stock.', 'mipos' ),
						esc_html( null === $mipos_stock ? __( 'sin control de stock', 'mipos' ) : wc_stock_amount( $mipos_stock ) )
					);
					?>
				</span>
				<a class="button-link" href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-gastos', array( 'merma' => 1 ) ) ); ?>"><?php esc_html_e( 'cambiar producto', 'mipos' ); ?></a>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="mipos_waste">
				<input type="hidden" name="product_id" value="<?php echo esc_attr( $mipos_elegido['id'] ); ?>">
				<?php wp_nonce_field( 'mipos_waste' ); ?>
				<?php MIPOS_Modal::form_field(); ?>

				<div class="mipos-field-row">
					<div class="mipos-field">
						<label for="mipos-merma-cantidad"><?php esc_html_e( 'Cuántas', 'mipos' ); ?></label>
						<input type="number" id="mipos-merma-cantidad" name="qty" min="1" step="any" value="1" inputmode="decimal" required autofocus>
					</div>

					<div class="mipos-field">
						<label for="mipos-merma-costo"><?php esc_html_e( 'Costo de cada una', 'mipos' ); ?></label>
						<input type="number" id="mipos-merma-costo" name="unit_cost" min="0" step="any" value="<?php echo esc_attr( $mipos_costo ); ?>" inputmode="decimal" required>
						<?php if ( ! $mipos_costo ) : ?>
							<p class="mipos-hint"><?php esc_html_e( 'Este producto no tiene costo cargado: escribe cuánto te costó para poder valorizar la pérdida.', 'mipos' ); ?></p>
						<?php endif; ?>
					</div>
				</div>

				<div class="mipos-field">
					<label for="mipos-merma-motivo"><?php esc_html_e( 'Qué pasó', 'mipos' ); ?></label>
					<select id="mipos-merma-motivo" name="motivo">
						<?php foreach ( MIPOS_Expenses::waste_reasons() as $mipos_key => $mipos_label ) : ?>
							<option value="<?php echo esc_attr( $mipos_key ); ?>"><?php echo esc_html( $mipos_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>

				<div class="mipos-field">
					<label for="mipos-merma-fecha"><?php esc_html_e( 'Día de la merma', 'mipos' ); ?></label>
					<input type="date" id="mipos-merma-fecha" name="date" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" value="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" required>
				</div>

				<div class="mipos-field">
					<label for="mipos-merma-nota"><?php esc_html_e( 'Nota (opcional)', 'mipos' ); ?></label>
					<input type="text" id="mipos-merma-nota" name="nota" placeholder="<?php esc_attr_e( 'Ej: se cayó del mesón', 'mipos' ); ?>">
				</div>

				<button type="submit" class="button button-primary"><?php esc_html_e( 'Anotar la merma', 'mipos' ); ?></button>
				<p class="description"><?php esc_html_e( 'Baja el stock y anota un gasto de categoría "Mermas". No toca el efectivo del cajón: no salió plata, se perdió mercadería.', 'mipos' ); ?></p>
			</form>
		<?php endif; ?>
	</div>
</div>
