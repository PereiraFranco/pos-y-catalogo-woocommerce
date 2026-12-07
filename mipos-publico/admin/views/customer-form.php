<?php
/**
 * Alta y edición de clientes.
 *
 * @package MiPOS
 *
 * @var object|null $customer Cliente en edición.
 */

defined( 'ABSPATH' ) || exit;

$mipos_c = isset( $customer ) ? $customer : null;
?>
<div class="wrap mipos-wrap mipos-wrap--narrow">
	<h1><?php echo $mipos_c ? esc_html__( 'Editar cliente', 'mipos' ) : esc_html__( 'Añadir cliente', 'mipos' ); ?></h1>

	<?php MIPOS_Admin::notices(); ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="mipos_save_customer">
		<input type="hidden" name="customer_id" value="<?php echo esc_attr( $mipos_c ? $mipos_c->id : 0 ); ?>">
		<?php wp_nonce_field( 'mipos_save_customer' ); ?>
		<?php MIPOS_Modal::form_field(); ?>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="mipos-name"><?php esc_html_e( 'Nombre', 'mipos' ); ?></label></th>
				<td><input type="text" id="mipos-name" name="name" class="regular-text" required value="<?php echo esc_attr( $mipos_c ? $mipos_c->name : '' ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="mipos-phone"><?php esc_html_e( 'Teléfono', 'mipos' ); ?></label></th>
				<td><input type="text" id="mipos-phone" name="phone" class="regular-text" value="<?php echo esc_attr( $mipos_c ? $mipos_c->phone : '' ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="mipos-document"><?php esc_html_e( 'RUT / documento', 'mipos' ); ?></label></th>
				<td><input type="text" id="mipos-document" name="document" class="regular-text" value="<?php echo esc_attr( $mipos_c ? $mipos_c->document : '' ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="mipos-email"><?php esc_html_e( 'Email', 'mipos' ); ?></label></th>
				<td><input type="email" id="mipos-email" name="email" class="regular-text" value="<?php echo esc_attr( $mipos_c ? $mipos_c->email : '' ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="mipos-address"><?php esc_html_e( 'Dirección', 'mipos' ); ?></label></th>
				<td><input type="text" id="mipos-address" name="address" class="regular-text" value="<?php echo esc_attr( $mipos_c ? $mipos_c->address : '' ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Fiado', 'mipos' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="credit_enabled" value="1" <?php checked( $mipos_c && $mipos_c->credit_enabled ); ?>>
						<?php esc_html_e( 'Este cliente puede llevar fiado', 'mipos' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="mipos-limit"><?php esc_html_e( 'Cupo máximo', 'mipos' ); ?></label></th>
				<td>
					<input type="number" id="mipos-limit" name="credit_limit" min="0" step="any" class="regular-text" value="<?php echo esc_attr( $mipos_c ? $mipos_c->credit_limit : 0 ); ?>">
					<p class="description"><?php esc_html_e( 'Deuda máxima que puede acumular. Deja 0 para no poner tope.', 'mipos' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="mipos-notes"><?php esc_html_e( 'Notas', 'mipos' ); ?></label></th>
				<td><textarea id="mipos-notes" name="notes" rows="3" class="large-text"><?php echo esc_textarea( $mipos_c && $mipos_c->notes ? $mipos_c->notes : '' ); ?></textarea></td>
			</tr>
		</table>

		<p class="submit">
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Guardar cliente', 'mipos' ); ?></button>
			<a href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-clientes' ) ); ?>" class="button"><?php esc_html_e( 'Cancelar', 'mipos' ); ?></a>
		</p>
	</form>
</div>
