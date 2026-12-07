<?php
/**
 * Ingreso de efectivo a la caja.
 *
 * El espejo del retiro: se abre como ventana emergente desde Vender y desde
 * Gastos, porque meter plata al cajón es una acción suelta, no algo que se
 * consulte.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

$mipos_hoy = wp_date( 'Y-m-d' );
?>
<div class="wrap mipos-wrap mipos-wrap--narrow">

	<?php if ( ! MIPOS_Modal::is_modal() ) : ?>
		<h1><?php esc_html_e( 'Ingresar efectivo a la caja', 'mipos' ); ?></h1>
	<?php endif; ?>

	<?php MIPOS_Admin::notices(); ?>

	<div class="mipos-panel">
		<p class="mipos-hint">
			<?php esc_html_e( 'Para cuando metes plata al cajón que no viene de una venta: pones cambio para dar vuelto, devuelves lo que habías sacado, o traes plata de tu bolsillo. Sube el efectivo en caja para que el corte del día cuadre.', 'mipos' ); ?>
		</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="mipos_cash_in">
			<?php wp_nonce_field( 'mipos_cash_in' ); ?>
			<?php MIPOS_Modal::form_field(); ?>

			<div class="mipos-field">
				<label for="mipos-ingreso-monto"><?php esc_html_e( 'Monto', 'mipos' ); ?></label>
				<input type="number" id="mipos-ingreso-monto" name="amount" min="0" step="any" inputmode="decimal" required autofocus>
			</div>

			<div class="mipos-field">
				<label for="mipos-ingreso-motivo"><?php esc_html_e( 'De dónde salió', 'mipos' ); ?></label>
				<input type="text" id="mipos-ingreso-motivo" name="description" placeholder="<?php esc_attr_e( 'Ej: cambio para el cajón', 'mipos' ); ?>" required>
			</div>

			<div class="mipos-field">
				<label for="mipos-ingreso-fecha"><?php esc_html_e( 'Fecha', 'mipos' ); ?></label>
				<input type="date" id="mipos-ingreso-fecha" name="date" value="<?php echo esc_attr( $mipos_hoy ); ?>" required>
			</div>

			<div class="mipos-field">
				<label class="mipos-check">
					<input type="checkbox" name="es_ingreso" value="1">
					<span><?php esc_html_e( 'Además es un ingreso del negocio', 'mipos' ); ?></span>
				</label>
				<p class="mipos-hint">
					<?php esc_html_e( 'Déjala sin marcar si solo estás moviendo la plata (pones cambio, devuelves lo que sacaste): sube el efectivo pero no la ganancia. Márcala si esa plata la ganó el negocio por algo que no fue una venta del POS.', 'mipos' ); ?>
				</p>
			</div>

			<button type="submit" class="button button-primary button-hero mipos-checkout"><?php esc_html_e( 'Anotar ingreso', 'mipos' ); ?></button>
		</form>
	</div>
</div>
