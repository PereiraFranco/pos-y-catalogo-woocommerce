<?php
/**
 * Pantalla de importación.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

$mipos_types  = MIPOS_Import::types();
$mipos_result = get_transient( 'mipos_import_' . get_current_user_id() );

if ( $mipos_result ) {
	delete_transient( 'mipos_import_' . get_current_user_id() );
}
?>
<div class="wrap mipos-wrap mipos-wrap--narrow">
	<h1><?php esc_html_e( 'Importar datos', 'mipos' ); ?></h1>
	<p class="mipos-hint"><?php esc_html_e( 'Sube un CSV para cargar clientes, deudas de fiado, costos de productos o gastos. Puedes probar primero sin guardar nada.', 'mipos' ); ?></p>

	<?php if ( $mipos_result ) : ?>
		<div class="mipos-panel mipos-result">
			<h2>
				<?php
				echo $mipos_result['dry_run']
					? esc_html__( 'Resultado de la prueba (no se guardó nada)', 'mipos' )
					: esc_html__( 'Importación terminada', 'mipos' );
				?>
			</h2>

			<p>
				<strong><?php echo esc_html( $mipos_result['type'] ); ?></strong> —
				<?php
				printf(
					/* translators: 1: rows read, 2: created, 3: updated, 4: skipped */
					esc_html__( '%1$d filas leídas · %2$d nuevas · %3$d actualizadas · %4$d omitidas', 'mipos' ),
					(int) $mipos_result['total'],
					(int) $mipos_result['created'],
					(int) $mipos_result['updated'],
					(int) $mipos_result['skipped']
				);
				?>
			</p>

			<?php if ( ! empty( $mipos_result['notes'] ) ) : ?>
				<ul class="mipos-result__list">
					<?php foreach ( array_slice( $mipos_result['notes'], 0, 15 ) as $mipos_note ) : ?>
						<li><?php echo esc_html( $mipos_note ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<?php if ( ! empty( $mipos_result['errors'] ) ) : ?>
				<h3><?php esc_html_e( 'Filas que necesitan tu atención', 'mipos' ); ?></h3>
				<ul class="mipos-result__list mipos-result__list--error">
					<?php foreach ( array_slice( $mipos_result['errors'], 0, 25 ) as $mipos_error ) : ?>
						<li><?php echo esc_html( $mipos_error ); ?></li>
					<?php endforeach; ?>
				</ul>
				<?php if ( count( $mipos_result['errors'] ) > 25 ) : ?>
					<p class="mipos-hint">
						<?php
						printf(
							/* translators: number of remaining errors */
							esc_html__( 'y %d más.', 'mipos' ),
							count( $mipos_result['errors'] ) - 25
						);
						?>
					</p>
				<?php endif; ?>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<div class="mipos-panel">
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
			<input type="hidden" name="action" value="mipos_import">
			<?php wp_nonce_field( 'mipos_import' ); ?>
			<?php MIPOS_Modal::form_field(); ?>

			<div class="mipos-field">
				<span class="mipos-label"><?php esc_html_e( '¿Qué estás subiendo?', 'mipos' ); ?></span>
				<div class="mipos-methods">
					<?php foreach ( $mipos_types as $mipos_key => $mipos_type ) : ?>
						<label class="mipos-method">
							<input type="radio" name="tipo" value="<?php echo esc_attr( $mipos_key ); ?>" <?php checked( 'clientes', $mipos_key ); ?>>
							<span><?php echo esc_html( $mipos_type['label'] ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="mipos-field">
				<label for="mipos-file"><?php esc_html_e( 'Archivo CSV', 'mipos' ); ?></label>
				<input type="file" id="mipos-file" name="archivo" accept=".csv,text/csv" required>
			</div>

			<div class="mipos-field">
				<label class="mipos-check">
					<input type="checkbox" name="prueba" value="1" checked>
					<span><?php esc_html_e( 'Solo probar: leer el archivo y avisarme qué pasaría, sin guardar', 'mipos' ); ?></span>
				</label>
			</div>

			<div class="mipos-field" id="mipos-sobrescribir">
				<label class="mipos-check">
					<input type="checkbox" name="sobrescribir_saldo" value="1">
					<span><?php esc_html_e( 'Reemplazar el saldo de los clientes que ya deben algo', 'mipos' ); ?></span>
				</label>
				<p class="mipos-hint">
					<?php esc_html_e( 'Solo para "Clientes y saldos de fiado". Sin marcar, a quien ya debe algo no se le toca el saldo: es lo que evita duplicar la deuda si vuelves a subir el mismo archivo. Marcada, el saldo del archivo pasa a ser el bueno y la diferencia queda anotada como un ajuste en su ficha.', 'mipos' ); ?>
				</p>
			</div>

			<button type="submit" class="button button-primary"><?php esc_html_e( 'Procesar archivo', 'mipos' ); ?></button>
		</form>
	</div>

	<div class="mipos-panel">
		<h2><?php esc_html_e( 'Respaldo de costos', 'mipos' ); ?></h2>
		<p class="mipos-hint">
			<?php esc_html_e( 'Descarga el costo y el código de barras de todos tus productos. Conviene hacerlo antes de cualquier importación que toque costos: si algo sale mal, este mismo archivo se vuelve a subir aquí como "Costos y códigos de barras" y todo queda como estaba.', 'mipos' ); ?>
		</p>
		<p class="mipos-hint">
			<?php esc_html_e( 'El exportador de WooCommerce no incluye estos dos datos, porque son campos propios del POS.', 'mipos' ); ?>
		</p>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mipos_backup_costs' ), 'mipos_backup_costs' ) ); ?>">
				<?php esc_html_e( 'Descargar respaldo de costos', 'mipos' ); ?>
			</a>
		</p>
	</div>

	<div class="mipos-panel">
		<h2><?php esc_html_e( 'Respaldo completo', 'mipos' ); ?></h2>
		<p class="mipos-hint">
			<?php esc_html_e( 'Un ZIP con todo lo que solo vive en el POS: clientes, libro de fiados, gastos, ingresos de efectivo, cotizaciones e histórico, cada uno en su CSV. Las ventas no van: esas son pedidos de WooCommerce y las trae cualquier respaldo del sitio.', 'mipos' ); ?>
		</p>
		<p class="mipos-hint">
			<?php esc_html_e( 'Sirve para tener la plata y los fiados guardados fuera del hosting. Bájalo de vez en cuando y déjalo en el computador o en el teléfono.', 'mipos' ); ?>
		</p>
		<p>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mipos_backup_all' ), 'mipos_backup_all' ) ); ?>">
				<?php esc_html_e( 'Descargar respaldo completo (ZIP)', 'mipos' ); ?>
			</a>
		</p>

		<?php
		// Los que se guardaron solos. El de arriba es "quiero uno ahora"; esto es
		// la red que corre sin que nadie se acuerde.
		$mipos_guardados = MIPOS_Backup::archivos();
		$mipos_atraso    = MIPOS_Backup::atrasado();
		?>

		<h3><?php esc_html_e( 'Los que se guardaron solos', 'mipos' ); ?></h3>

		<?php if ( ! MIPOS_Backup::activo() ) : ?>
			<p class="mipos-hint">
				<?php esc_html_e( 'El respaldo automático está apagado. Se enciende en Ajustes → General.', 'mipos' ); ?>
			</p>
		<?php elseif ( ! $mipos_guardados ) : ?>
			<p class="mipos-hint">
				<?php esc_html_e( 'Todavía no hay ninguno. El primero se guarda la próxima madrugada, la primera vez que alguien entre al sitio después de esa hora: así funciona el reloj de WordPress.', 'mipos' ); ?>
			</p>
		<?php else : ?>
			<?php if ( $mipos_atraso ) : ?>
				<p class="mipos-hint mipos-atraso">
					<?php
					printf(
						/* translators: días desde el último respaldo */
						esc_html__( 'El último tiene %s días. Si el sitio pasa mucho rato sin visitas, el reloj de WordPress no se dispara.', 'mipos' ),
						esc_html( number_format_i18n( $mipos_atraso ) )
					);
					?>
				</p>
			<?php endif; ?>

			<table class="wp-list-table widefat fixed striped mipos-cards">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Cuándo', 'mipos' ); ?></th>
						<th class="mipos-num"><?php esc_html_e( 'Tamaño', 'mipos' ); ?></th>
						<th><span class="screen-reader-text"><?php esc_html_e( 'Descargar', 'mipos' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $mipos_guardados as $mipos_copia ) : ?>
						<tr>
							<td data-colname="<?php esc_attr_e( 'Cuándo', 'mipos' ); ?>">
								<?php echo esc_html( wp_date( 'd/m/Y H:i', $mipos_copia['fecha'] ) ); ?>
							</td>
							<td class="mipos-num" data-colname="<?php esc_attr_e( 'Tamaño', 'mipos' ); ?>">
								<?php echo esc_html( size_format( $mipos_copia['bytes'], 1 ) ); ?>
							</td>
							<td>
								<a class="button button-small" href="<?php echo esc_url( MIPOS_Backup::url( $mipos_copia['nombre'] ) ); ?>">
									<?php esc_html_e( 'Descargar', 'mipos' ); ?>
								</a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<p class="mipos-hint">
				<?php
				printf(
					/* translators: cuántos se conservan */
					esc_html__( 'Se conservan los %s últimos. Están en una carpeta tapada del servidor y solo se bajan desde aquí, porque llevan los teléfonos y las deudas de tus clientes.', 'mipos' ),
					esc_html( number_format_i18n( MIPOS_Backup::GUARDAR ) )
				);
				?>
			</p>
		<?php endif; ?>
	</div>

	<div class="mipos-panel">
		<h2><?php esc_html_e( 'Cómo tiene que venir cada archivo', 'mipos' ); ?></h2>

		<?php foreach ( $mipos_types as $mipos_key => $mipos_type ) : ?>
			<h3><?php echo esc_html( $mipos_type['label'] ); ?></h3>
			<p><code><?php echo esc_html( implode( ',', $mipos_type['columns'] ) ); ?></code></p>
			<p class="mipos-hint"><?php echo esc_html( $mipos_type['help'] ); ?></p>
			<p>
				<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin-post.php?action=mipos_template&tipo=' . $mipos_key ) ); ?>">
					<?php esc_html_e( 'Descargar plantilla vacía', 'mipos' ); ?>
				</a>
			</p>
		<?php endforeach; ?>

		<p class="mipos-hint">
			<?php esc_html_e( 'Acepta separador coma o punto y coma, y números escritos como 12.500 o 12500. Las columnas que no reconoce las ignora, así que puedes dejar las que traiga tu archivo original.', 'mipos' ); ?>
		</p>
	</div>
</div>
