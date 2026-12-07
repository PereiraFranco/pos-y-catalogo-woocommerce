<?php
/**
 * Retiro de efectivo de la caja.
 *
 * Se abre como ventana emergente desde Vender y desde Gastos, no como parte de
 * ninguna pantalla: sacar plata del cajón es una acción suelta, no algo que se
 * consulte.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

$mipos_hoy = wp_date( 'Y-m-d' );
?>
<div class="wrap mipos-wrap mipos-wrap--narrow">

	<?php if ( ! MIPOS_Modal::is_modal() ) : ?>
		<h1><?php esc_html_e( 'Retirar efectivo de la caja', 'mipos' ); ?></h1>
	<?php endif; ?>

	<?php MIPOS_Admin::notices(); ?>

	<div class="mipos-panel">
		<p class="mipos-hint">
			<?php esc_html_e( 'Para cuando sacas plata del cajón: la llevas al banco, la guardas, o la ocupas para algo. Baja el efectivo en caja para que el corte del día cuadre.', 'mipos' ); ?>
		</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="mipos_withdraw_cash">
			<?php wp_nonce_field( 'mipos_withdraw_cash' ); ?>
			<?php MIPOS_Modal::form_field(); ?>

			<div class="mipos-field">
				<label for="mipos-retiro-monto"><?php esc_html_e( 'Monto', 'mipos' ); ?></label>
				<input type="number" id="mipos-retiro-monto" name="amount" min="0" step="any" inputmode="decimal" required autofocus>
			</div>

			<div class="mipos-field">
				<label for="mipos-retiro-motivo"><?php esc_html_e( 'Para qué', 'mipos' ); ?></label>
				<input type="text" id="mipos-retiro-motivo" name="description" placeholder="<?php esc_attr_e( 'Ej: depósito al banco', 'mipos' ); ?>" required>
			</div>

			<div class="mipos-field">
				<label for="mipos-retiro-fecha"><?php esc_html_e( 'Fecha', 'mipos' ); ?></label>
				<input type="date" id="mipos-retiro-fecha" name="date" value="<?php echo esc_attr( $mipos_hoy ); ?>" required>
			</div>

			<div class="mipos-field">
				<label class="mipos-check">
					<input type="checkbox" name="es_gasto" value="1">
					<span><?php esc_html_e( 'Además es un gasto del negocio', 'mipos' ); ?></span>
				</label>
				<p class="mipos-hint">
					<?php esc_html_e( 'Déjala sin marcar si solo estás moviendo la plata (al banco, a tu bolsillo): baja el efectivo pero no la ganancia. Márcala si con esa plata pagaste algo del negocio.', 'mipos' ); ?>
				</p>
			</div>

			<button type="submit" class="button button-primary button-hero mipos-checkout"><?php esc_html_e( 'Anotar retiro', 'mipos' ); ?></button>
		</form>
	</div>
</div>
