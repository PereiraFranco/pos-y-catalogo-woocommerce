<?php
/**
 * Ajustes.
 *
 * @package MiPOS
 */

defined( 'ABSPATH' ) || exit;

$mipos_settings = MIPOS_Settings::all();
$mipos_tabs     = MIPOS_Settings::tabs();
$mipos_tab      = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'boleta'; // phpcs:ignore WordPress.Security.NonceVerification

if ( ! isset( $mipos_tabs[ $mipos_tab ] ) ) {
	$mipos_tab = 'boleta';
}

$mipos_logo   = MIPOS_Settings::logo_url( 'medium' );
$mipos_logo_q = isset( $_GET['logo_q'] ) ? sanitize_text_field( wp_unslash( $_GET['logo_q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
$mipos_library = ( 'general' === $mipos_tab ) ? array() : MIPOS_Settings::library_images( $mipos_logo_q );
?>
<div class="wrap mipos-wrap">
	<h1><?php esc_html_e( 'Ajustes del POS', 'mipos' ); ?></h1>

	<?php MIPOS_Admin::notices(); ?>

	<h2 class="nav-tab-wrapper">
		<?php foreach ( $mipos_tabs as $mipos_key => $mipos_label ) : ?>
			<a
				class="nav-tab <?php echo $mipos_tab === $mipos_key ? 'nav-tab-active' : ''; ?>"
				href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-ajustes', array( 'tab' => $mipos_key ) ) ); ?>"
			><?php echo esc_html( $mipos_label ); ?></a>
		<?php endforeach; ?>
	</h2>

	<?php if ( 'general' === $mipos_tab ) : ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="mipos_save_settings">
			<input type="hidden" name="tab" value="general">
			<?php wp_nonce_field( 'mipos_save_settings' ); ?>
			<?php MIPOS_Modal::form_field(); ?>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="mipos-low-margin"><?php esc_html_e( 'Avisar bajo este margen', 'mipos' ); ?></label></th>
					<td>
						<input type="number" id="mipos-low-margin" name="low_margin" min="0" max="100" step="0.1" value="<?php echo esc_attr( $mipos_settings['low_margin'] ); ?>"> %
						<p class="description"><?php esc_html_e( 'En la lista de productos, los márgenes por debajo de este valor se marcan en rojo.', 'mipos' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="mipos-cash-float"><?php esc_html_e( 'Fondo de caja', 'mipos' ); ?></label></th>
					<td>
						<input type="number" id="mipos-cash-float" name="cash_float" min="0" step="any" value="<?php echo esc_attr( $mipos_settings['cash_float'] ); ?>">
						<p class="description"><?php esc_html_e( 'La plata con la que parte el cajón cada día, para dar vuelto. Se suma en el corte de caja al calcular cuánto debería haber al cerrar. Déjalo en 0 si no usas fondo fijo.', 'mipos' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="mipos-cash-rounding"><?php esc_html_e( 'Redondear lo que se cobra en efectivo', 'mipos' ); ?></label></th>
					<td>
						<?php $mipos_redondeos = array( 0 => __( 'No redondear', 'mipos' ), 10 => __( 'Al $10 de arriba', 'mipos' ), 50 => __( 'Al $50 de arriba', 'mipos' ), 100 => __( 'Al $100 de arriba', 'mipos' ) ); ?>
						<select id="mipos-cash-rounding" name="cash_rounding">
							<?php foreach ( $mipos_redondeos as $mipos_paso => $mipos_label ) : ?>
								<option value="<?php echo esc_attr( $mipos_paso ); ?>"<?php selected( (int) $mipos_settings['cash_rounding'], $mipos_paso ); ?>><?php echo esc_html( $mipos_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description">
							<?php esc_html_e( 'Con esto puesto, una venta en efectivo de $4.990 se cobra $5.000 y la boleta lleva una línea "Redondeo $10". Así el cajón cuadra con el corte al peso, en vez de terminar el día con plata de más que nadie sabe de dónde salió.', 'mipos' ); ?>
						</p>
						<p class="description">
							<?php
							printf(
								/* translators: 1: tope en pesos, 2: tope en porcentaje */
								esc_html__( 'Siempre hacia arriba, nunca hacia abajo, y solo si la diferencia no pasa de %1$s ni del %2$s de la venta. Por eso un carro grande que quedaría en $28.940 se cobra exacto —llegar a $29.000 costaría $60— y un producto de $250 no se cobra $300. Solo el efectivo: la transferencia y el fiado se cobran al peso, y el pago repartido tampoco se toca.', 'mipos' ),
								esc_html( mipos_price_text( MIPOS_ROUND_MAX ) ),
								esc_html( number_format_i18n( MIPOS_ROUND_PCT * 100 ) . '%' )
							);
							?>
						</p>
						<p class="description">
							<?php esc_html_e( 'Si tus precios terminan en 90, el que hace algo es el de $100: los otros dos casi nunca cambian nada, porque el total ya es múltiplo de $10.', 'mipos' ); ?>
						</p>
					</td>
				</tr>

				<tr>
					<th scope="row"><?php esc_html_e( 'Respaldo automático', 'mipos' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="backup_auto" value="yes" <?php checked( 'yes', $mipos_settings['backup_auto'] ); ?>>
							<?php esc_html_e( 'Guardar un respaldo cada semana en el servidor', 'mipos' ); ?>
						</label>
						<p class="description">
							<?php
							printf(
								/* translators: cuántos respaldos se conservan */
								esc_html__( 'Un ZIP con los clientes, el libro de fiados, los gastos, los ingresos, las cotizaciones y el histórico. Se conservan los %s últimos y se borran los más viejos. Los pedidos no van: esos los trae cualquier respaldo del sitio.', 'mipos' ),
								esc_html( number_format_i18n( MIPOS_Backup::GUARDAR ) )
							);
							?>
						</p>
						<p class="description">
							<?php
							printf(
								/* translators: a los cuántos días se avisa */
								esc_html__( 'Se bajan desde Importar datos. Si pasan más de %s días sin que se haga uno, Reportes lo avisa.', 'mipos' ),
								esc_html( number_format_i18n( MIPOS_Backup::AVISO_DIAS ) )
							);
							?>
						</p>
					</td>
				</tr>

				<tr>
					<th scope="row"><?php esc_html_e( 'Botones fijos en Vender', 'mipos' ); ?></th>
					<td>
						<?php
						// Buscar y agregar, y no una lista de casillas: con unos
						// cientos de productos una lista completa no se usa.
						$mipos_fijos = (array) MIPOS_Settings::get( 'quick_products', array() );
						?>
						<div id="mipos-fijos" class="mipos-fijos">
							<ul id="mipos-fijos-lista" class="mipos-fijos__lista">
								<?php foreach ( $mipos_fijos as $mipos_fijo_id ) : ?>
									<?php
									$mipos_fijo = wc_get_product( (int) $mipos_fijo_id );

									if ( ! $mipos_fijo ) {
										continue;
									}
									?>
									<li class="mipos-fijo" data-id="<?php echo esc_attr( $mipos_fijo_id ); ?>">
										<input type="hidden" name="quick_products[]" value="<?php echo esc_attr( $mipos_fijo_id ); ?>">
										<span class="mipos-fijo__nombre"><?php echo esc_html( wp_strip_all_tags( $mipos_fijo->get_formatted_name() ) ); ?></span>
										<button type="button" class="button-link mipos-fijo__quitar" aria-label="<?php echo esc_attr( sprintf( /* translators: nombre del producto */ __( 'Quitar %s', 'mipos' ), $mipos_fijo->get_name() ) ); ?>">&times;</button>
									</li>
								<?php endforeach; ?>
							</ul>

							<div class="mipos-fijos__buscar">
								<label class="screen-reader-text" for="mipos-fijos-buscar"><?php esc_html_e( 'Buscar producto', 'mipos' ); ?></label>
								<input type="search" id="mipos-fijos-buscar" placeholder="<?php esc_attr_e( 'nombre o código…', 'mipos' ); ?>">
								<button type="button" class="button" id="mipos-fijos-buscar-ir"><?php esc_html_e( 'Buscar', 'mipos' ); ?></button>
								<span class="mipos-hint" id="mipos-fijos-cuenta"></span>
							</div>

							<div id="mipos-fijos-resultados" class="mipos-fijos__resultados" hidden></div>
						</div>

						<p class="description">
							<?php
							printf(
								/* translators: cuántos botones caben */
								esc_html__( 'En la pantalla Vender hay %d botones para agregar productos de un toque. Los que elijas acá van siempre primero; los huecos que sobren se rellenan solos con lo que más vendiste en los últimos 30 días.', 'mipos' ),
								(int) MIPOS_QUICK_SLOTS
							);
							?>
						</p>
						<p class="description">
							<?php esc_html_e( 'Los productos con variaciones no se pueden fijar: hay que elegir la variación concreta, igual que al venderlos.', 'mipos' ); ?>
						</p>
					</td>
				</tr>
			</table>

			<p class="submit">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Guardar ajustes', 'mipos' ); ?></button>
			</p>
		</form>

	<?php else : ?>

		<?php // Va fuera del formulario de ajustes: no se pueden anidar formularios. ?>
		<form id="mipos-logo-search" method="get">
			<input type="hidden" name="page" value="mipos-ajustes">
			<input type="hidden" name="tab" value="boleta">
			<?php MIPOS_Modal::form_field(); ?>
		</form>

		<div class="mipos-receipt-layout">

			<div class="mipos-receipt-form">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
					<input type="hidden" name="action" value="mipos_save_settings">
					<input type="hidden" name="tab" value="boleta">
					<?php wp_nonce_field( 'mipos_save_settings' ); ?>
					<?php MIPOS_Modal::form_field(); ?>

					<h2><?php esc_html_e( 'Logo', 'mipos' ); ?></h2>

					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Imagen', 'mipos' ); ?></th>
							<td>
								<?php if ( $mipos_logo ) : ?>
									<p class="mipos-logo-current">
										<img src="<?php echo esc_url( $mipos_logo ); ?>" alt="">
									</p>
									<label class="mipos-check">
										<input type="checkbox" name="receipt_logo_remove" value="1">
										<?php esc_html_e( 'Quitar el logo', 'mipos' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'Para cambiarlo, sube otra imagen aquí abajo.', 'mipos' ); ?></p>
								<?php endif; ?>

								<p class="mipos-label"><?php esc_html_e( 'Elegir una imagen que ya está en tu WordPress', 'mipos' ); ?></p>

								<p class="mipos-media__search">
									<input
										type="search"
										name="logo_q"
										form="mipos-logo-search"
										value="<?php echo esc_attr( $mipos_logo_q ); ?>"
										placeholder="<?php esc_attr_e( 'Buscar por nombre…', 'mipos' ); ?>"
									>
									<button type="submit" form="mipos-logo-search" class="button"><?php esc_html_e( 'Buscar', 'mipos' ); ?></button>
									<?php if ( '' !== $mipos_logo_q ) : ?>
										<a class="button" href="<?php echo esc_url( MIPOS_Modal::url( 'mipos-ajustes', array( 'tab' => 'boleta' ) ) ); ?>"><?php esc_html_e( 'Ver recientes', 'mipos' ); ?></a>
									<?php endif; ?>
								</p>

								<?php if ( empty( $mipos_library ) && '' === $mipos_logo_q ) : ?>
									<p class="mipos-hint"><?php esc_html_e( 'Todavía no hay imágenes en la biblioteca.', 'mipos' ); ?></p>
								<?php else : ?>
									<div class="mipos-media">
										<label class="mipos-media__item mipos-media__item--none">
											<input type="radio" name="receipt_logo_id" value="0" checked>
											<span><?php esc_html_e( 'No cambiar', 'mipos' ); ?></span>
										</label>

										<?php foreach ( $mipos_library as $mipos_img ) : ?>
											<label class="mipos-media__item <?php echo (int) $mipos_settings['receipt_logo'] === $mipos_img['id'] ? 'is-current' : ''; ?>">
												<input type="radio" name="receipt_logo_id" value="<?php echo esc_attr( $mipos_img['id'] ); ?>">
												<img src="<?php echo esc_url( $mipos_img['url'] ); ?>" alt="<?php echo esc_attr( $mipos_img['titulo'] ); ?>" loading="lazy">
											</label>
										<?php endforeach; ?>
									</div>

									<?php if ( empty( $mipos_library ) ) : ?>
										<p class="mipos-hint"><?php esc_html_e( 'Ninguna imagen coincide con esa búsqueda.', 'mipos' ); ?></p>
									<?php endif; ?>
								<?php endif; ?>

								<p class="mipos-hint">
									<?php esc_html_e( 'Se muestran las 24 imágenes más recientes. Si tu logo no está aquí, búscalo por nombre con el buscador de arriba, o súbelo con el campo de abajo.', 'mipos' ); ?>
								</p>

								<p class="mipos-label"><?php esc_html_e( 'O subir una imagen nueva', 'mipos' ); ?></p>
								<p>
									<input
										type="file"
										id="mipos-logo-file"
										name="receipt_logo_file"
										accept="image/png,image/jpeg,image/gif,image/webp"
										data-max="<?php echo esc_attr( wp_max_upload_size() ); ?>"
									>
								</p>
								<p class="description">
									<?php esc_html_e( 'PNG, JPG, GIF o WEBP. Las impresoras térmicas imprimen en blanco y negro, así que un logo de trazo grueso y buen contraste sale mucho mejor que uno con degradados o colores claros.', 'mipos' ); ?>
								</p>
								<p class="description">
									<?php
									printf(
										/* translators: maximum upload size */
										esc_html__( 'Tamaño máximo que acepta tu servidor: %s. Con 600 px de ancho sobra: en el papel se imprime a unos 5 cm.', 'mipos' ),
										esc_html( size_format( wp_max_upload_size() ) )
									);
									?>
								</p>
								<script>
								( function () {
									var input = document.getElementById( 'mipos-logo-file' );

									if ( ! input ) {
										return;
									}

									// Si el archivo pasa el límite del servidor, PHP descarta el
									// envío entero y WordPress responde "el enlace ha caducado",
									// que no dice nada. Mejor avisar antes.
									input.addEventListener( 'change', function () {
										var max = parseInt( input.getAttribute( 'data-max' ), 10 );

										if ( input.files.length && max && input.files[0].size > max ) {
											window.alert( <?php echo wp_json_encode( __( 'Esa imagen pesa más de lo que acepta el servidor. Usa una más liviana o redúcela a 600 px de ancho.', 'mipos' ) ); ?> );
											input.value = '';
										}
									} );
								}() );
								</script>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="mipos-logo-width"><?php esc_html_e( 'Tamaño del logo', 'mipos' ); ?></label></th>
							<td>
								<input type="number" id="mipos-logo-width" name="receipt_logo_width" min="20" max="100" step="5" value="<?php echo esc_attr( $mipos_settings['receipt_logo_width'] ); ?>"> %
								<p class="description"><?php esc_html_e( 'Porcentaje del ancho del papel que ocupa el logo.', 'mipos' ); ?></p>
							</td>
						</tr>
					</table>

					<h2><?php esc_html_e( 'Datos del negocio', 'mipos' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Salen impresos en la cabecera del comprobante.', 'mipos' ); ?></p>

					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="mipos-business"><?php esc_html_e( 'Nombre del negocio', 'mipos' ); ?></label></th>
							<td>
								<input type="text" id="mipos-business" name="receipt_business" class="regular-text" value="<?php echo esc_attr( $mipos_settings['receipt_business'] ); ?>">
								<p>
									<label class="mipos-check">
										<input type="checkbox" name="receipt_show_name" value="yes" <?php checked( $mipos_settings['receipt_show_name'], 'yes' ); ?>>
										<?php esc_html_e( 'Imprimir el nombre además del logo', 'mipos' ); ?>
									</label>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="mipos-taxid"><?php esc_html_e( 'RUT / identificación', 'mipos' ); ?></label></th>
							<td><input type="text" id="mipos-taxid" name="receipt_tax_id" class="regular-text" value="<?php echo esc_attr( $mipos_settings['receipt_tax_id'] ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="mipos-address"><?php esc_html_e( 'Dirección', 'mipos' ); ?></label></th>
							<td><input type="text" id="mipos-address" name="receipt_address" class="regular-text" value="<?php echo esc_attr( $mipos_settings['receipt_address'] ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="mipos-phone"><?php esc_html_e( 'Teléfono', 'mipos' ); ?></label></th>
							<td><input type="text" id="mipos-phone" name="receipt_phone" class="regular-text" value="<?php echo esc_attr( $mipos_settings['receipt_phone'] ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="mipos-email"><?php esc_html_e( 'Correo', 'mipos' ); ?></label></th>
							<td>
								<input type="email" id="mipos-email" name="receipt_email" class="regular-text" value="<?php echo esc_attr( $mipos_settings['receipt_email'] ); ?>">
								<p class="description"><?php esc_html_e( 'Sale en las cotizaciones. En la boleta no cabe.', 'mipos' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="mipos-footer"><?php esc_html_e( 'Mensaje final', 'mipos' ); ?></label></th>
							<td>
								<textarea id="mipos-footer" name="receipt_footer" class="regular-text" rows="3"><?php echo esc_textarea( $mipos_settings['receipt_footer'] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'Puedes usar varias líneas: por ejemplo el horario o las redes sociales.', 'mipos' ); ?></p>
							</td>
						</tr>
					</table>

					<h2><?php esc_html_e( 'Cotizaciones', 'mipos' ); ?></h2>

					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="mipos-quote-days"><?php esc_html_e( 'Válidas por', 'mipos' ); ?></label></th>
							<td>
								<input type="number" id="mipos-quote-days" name="quote_valid_days" min="0" max="365" step="1" value="<?php echo esc_attr( $mipos_settings['quote_valid_days'] ); ?>"> <?php esc_html_e( 'días', 'mipos' ); ?>
								<p class="description"><?php esc_html_e( 'Lo que viene puesto al guardar una cotización. Con 0 queda sin vencimiento.', 'mipos' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="mipos-quote-footer"><?php esc_html_e( 'Nota al pie', 'mipos' ); ?></label></th>
							<td>
								<textarea id="mipos-quote-footer" name="quote_footer" class="regular-text" rows="3"><?php echo esc_textarea( $mipos_settings['quote_footer'] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'Va al final del documento de cotización.', 'mipos' ); ?></p>
							</td>
						</tr>
					</table>

					<h2><?php esc_html_e( 'Impresión', 'mipos' ); ?></h2>

					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="mipos-width"><?php esc_html_e( 'Ancho del papel', 'mipos' ); ?></label></th>
							<td>
								<select id="mipos-width" name="receipt_width">
									<option value="80" <?php selected( $mipos_settings['receipt_width'], '80' ); ?>><?php esc_html_e( '80 mm (lo más común)', 'mipos' ); ?></option>
									<option value="58" <?php selected( $mipos_settings['receipt_width'], '58' ); ?>><?php esc_html_e( '58 mm (impresora chica)', 'mipos' ); ?></option>
								</select>
								<?php
								$mipos_auto_w = '58' === (string) $mipos_settings['receipt_width'] ? 48 : 72;
								$mipos_real_w = MIPOS_Receipt::content_width( $mipos_settings['receipt_width'] );
								?>
								<p class="description">
									<?php
									printf(
										/* translators: printable width in mm */
										esc_html__( 'En este rollo el cabezal alcanza a imprimir unos %s mm: el papel siempre es más ancho que el área imprimible.', 'mipos' ),
										esc_html( $mipos_auto_w )
									);
									?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="mipos-content-width"><?php esc_html_e( 'Ajuste fino del ancho', 'mipos' ); ?></label></th>
							<td>
								<input type="number" id="mipos-content-width" name="receipt_content_width" min="0" max="80" step="1" value="<?php echo esc_attr( $mipos_settings['receipt_content_width'] ); ?>"> mm
								<p class="description">
									<?php
									if ( (int) $mipos_settings['receipt_content_width'] > 0 ) {
										printf(
											/* translators: 1: width in use, 2: automatic width */
											esc_html__( 'Ahora mismo la boleta se arma a %1$s mm porque tienes puesto este ajuste. Ponlo en 0 para volver al automático (%2$s mm).', 'mipos' ),
											'<strong>' . esc_html( $mipos_real_w ) . '</strong>',
											esc_html( $mipos_auto_w )
										);
									} else {
										printf(
											/* translators: automatic width in mm */
											esc_html__( 'En 0 usa el valor automático: %s mm. Cámbialo solo si la boleta sale cortada o demasiado angosta.', 'mipos' ),
											'<strong>' . esc_html( $mipos_auto_w ) . '</strong>'
										);
									}
									?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="mipos-margin-left"><?php esc_html_e( 'Margen izquierdo', 'mipos' ); ?></label></th>
							<td>
								<input type="number" id="mipos-margin-left" name="receipt_margin_left" min="0" max="15" step="1" value="<?php echo esc_attr( $mipos_settings['receipt_margin_left'] ); ?>"> mm
								<p class="description"><?php esc_html_e( 'Separación desde el borde izquierdo del papel. Las térmicas no imprimen en el borde mismo: si la boleta sale cortada por la izquierda, sube este número de a 1 mm.', 'mipos' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="mipos-print-mode"><?php esc_html_e( 'Cómo imprimir', 'mipos' ); ?></label></th>
							<td>
								<select id="mipos-print-mode" name="receipt_print_mode">
									<option value="frame" <?php selected( $mipos_settings['receipt_print_mode'], 'frame' ); ?>><?php esc_html_e( 'Sin abrir ninguna pestaña', 'mipos' ); ?></option>
									<option value="window" <?php selected( $mipos_settings['receipt_print_mode'], 'window' ); ?>><?php esc_html_e( 'En una pestaña aparte', 'mipos' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Si la impresión falla, prueba la segunda opción: verás la boleta en pantalla y podrás confirmar que el contenido es correcto antes de imprimir.', 'mipos' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="mipos-page"><?php esc_html_e( 'Tamaño de página', 'mipos' ); ?></label></th>
							<td>
								<select id="mipos-page" name="receipt_page">
									<option value="driver" <?php selected( $mipos_settings['receipt_page'], 'driver' ); ?>><?php esc_html_e( 'Lo decide la impresora (recomendado)', 'mipos' ); ?></option>
									<option value="css" <?php selected( $mipos_settings['receipt_page'], 'css' ); ?>><?php esc_html_e( 'Forzarlo desde el plugin', 'mipos' ); ?></option>
								</select>
								<p class="description">
									<?php esc_html_e( 'Si la impresora saca papel en blanco de más, deja la primera opción y corrige el tamaño del papel en el driver, como se explica más abajo. La segunda solo sirve si el driver no se deja configurar.', 'mipos' ); ?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Al cobrar', 'mipos' ); ?></th>
							<td>
								<label class="mipos-check">
									<input type="checkbox" name="receipt_auto" value="yes" <?php checked( $mipos_settings['receipt_auto'], 'yes' ); ?>>
									<?php esc_html_e( 'Abrir la boleta e imprimir automáticamente', 'mipos' ); ?>
								</label>
								<br>
								<label class="mipos-check">
									<input type="checkbox" name="receipt_auto_credit" value="yes" <?php checked( $mipos_settings['receipt_auto_credit'], 'yes' ); ?>>
									<?php esc_html_e( 'Imprimir también en las ventas fiadas', 'mipos' ); ?>
								</label>
								<br>
								<label class="mipos-check">
									<input type="checkbox" name="receipt_balance" value="yes" <?php checked( $mipos_settings['receipt_balance'], 'yes' ); ?>>
									<?php esc_html_e( 'Mostrar el saldo total del cliente en las ventas fiadas', 'mipos' ); ?>
								</label>
							</td>
						</tr>
					</table>

					<h2><?php esc_html_e( 'Si sale papel en blanco', 'mipos' ); ?></h2>

					<p class="description">
						<?php esc_html_e( 'Cuando la impresora avanza mucho papel y no imprime nada, la causa casi siempre es una de dos: la boleta está armada más ancha de lo que la impresora puede imprimir, o el driver tiene puesta una hoja enorme (A4, Carta, o un rollo de varios metros) en vez del tamaño del recibo. En los dos casos el navegador reparte la boleta en muchas páginas y la impresora las va sacando.', 'mipos' ); ?>
					</p>

					<ol class="mipos-steps">
						<li><?php esc_html_e( 'Revisa que arriba, en "Ancho del papel", esté elegido el ancho real de tu rollo. Una boleta de 80 mm en una impresora de 58 no cabe: el navegador la parte en varias páginas y salen metros de papel casi vacío.', 'mipos' ); ?></li>
						<li><?php esc_html_e( 'Windows → Configuración → Bluetooth y dispositivos → Impresoras y escáneres → tu impresora térmica.', 'mipos' ); ?></li>
						<li><?php esc_html_e( 'Entra a "Preferencias de impresión" y busca "Tamaño del papel".', 'mipos' ); ?></li>
						<li><?php esc_html_e( 'Elige el rollo que corresponda. En las de 58 mm suele aparecer como "58 x 210 mm" o "48 x 210 mm"; en las de 80 mm, "80(72.1) x 297 mm". Evita las opciones larguísimas tipo "58 x 3276 mm": con esas la impresora saca el rollo entero.', 'mipos' ); ?></li>
						<li><?php esc_html_e( 'Si hay una opción de corte o "Paper Cut", déjala en cortar al final del documento.', 'mipos' ); ?></li>
						<li><?php esc_html_e( 'Comprueba también que la impresora esté instalada con su propio driver y no como "Generic / Text Only": ese no sabe imprimir páginas web y saca el papel en blanco.', 'mipos' ); ?></li>
						<li><?php esc_html_e( 'Guarda y prueba con el botón de aquí abajo.', 'mipos' ); ?></li>
					</ol>

					<p>
						<a class="button" href="<?php echo esc_url( MIPOS_Receipt::preview_url() ); ?>" target="_blank" rel="noopener">
							<?php esc_html_e( 'Imprimir una boleta de prueba', 'mipos' ); ?>
						</a>
					</p>

					<p class="description">
						<?php esc_html_e( 'Se abre la boleta de ejemplo en otra pestaña; pulsa Imprimir ahí. En el diálogo del navegador, la primera vez: elige la impresora térmica, pon los márgenes en "Ninguno", la escala en 100% y desactiva "Encabezados y pies de página". Edge recuerda esa configuración para las siguientes.', 'mipos' ); ?>
					</p>

					<h2><?php esc_html_e( 'Cajón de dinero', 'mipos' ); ?></h2>

					<p class="description">
						<?php esc_html_e( 'Si el cajón está conectado a la impresora térmica (el cable tipo teléfono que va al puerto DK o CASH DRAWER), se abre solo cada vez que la impresora imprime. Como la boleta sale con cada venta, el cajón se abre con cada venta: no hay que configurar nada acá, sino activarlo una vez en el driver de la impresora.', 'mipos' ); ?>
					</p>

					<ol class="mipos-steps">
						<li><?php esc_html_e( 'En Windows: Configuración → Bluetooth y dispositivos → Impresoras y escáneres.', 'mipos' ); ?></li>
						<li><?php esc_html_e( 'Entra a tu impresora térmica → Preferencias de impresión.', 'mipos' ); ?></li>
						<li><?php esc_html_e( 'Busca la sección del cajón —suele llamarse "Cash Drawer", "Peripherals" o "Abrir cajón"— y elige que se abra antes o después de imprimir.', 'mipos' ); ?></li>
						<li><?php esc_html_e( 'Guarda y haz una venta de prueba.', 'mipos' ); ?></li>
					</ol>

					<p class="description">
						<?php esc_html_e( 'Como el cajón se abre al imprimir, la casilla "Imprimir también en las ventas fiadas" decide de paso si se abre en esas ventas. En un fiado no entra plata a la caja, así que suele convenir desmarcarla.', 'mipos' ); ?>
					</p>

					<h2><?php esc_html_e( 'Imprimir sin confirmar', 'mipos' ); ?></h2>

					<p class="description">
						<?php esc_html_e( 'Al cobrar, la boleta se manda a imprimir sola y sin abrir ninguna pestaña. Lo único que aparece es el diálogo de impresión del navegador, donde hay que confirmar. Si quieres que salga directo, sin ese diálogo, hay que abrir el navegador en modo impresión automática:', 'mipos' ); ?>
					</p>

					<ol class="mipos-steps">
						<li><?php esc_html_e( 'Haz un acceso directo de Edge en el escritorio (clic derecho sobre el icono → Enviar a → Escritorio).', 'mipos' ); ?></li>
						<li><?php esc_html_e( 'Clic derecho en ese acceso directo → Propiedades.', 'mipos' ); ?></li>
						<li>
							<?php esc_html_e( 'Al final del campo "Destino", después de las comillas, deja un espacio y agrega:', 'mipos' ); ?>
							<code>--kiosk-printing</code>
						</li>
						<li><?php esc_html_e( 'Acepta y abre el POS siempre desde ese acceso directo. Antes, imprime una boleta a mano y deja elegida la impresora térmica: esa pasa a ser la que use.', 'mipos' ); ?></li>
					</ol>

					<p class="description">
						<?php esc_html_e( 'Con eso, cobrar imprime la boleta y abre el cajón sin tocar nada más. Funciona igual en Chrome.', 'mipos' ); ?>
					</p>

					<p class="submit">
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Guardar y ver el resultado', 'mipos' ); ?></button>
					</p>
				</form>
			</div>

			<div class="mipos-receipt-preview">
				<div class="mipos-panel">
					<div class="mipos-panel__head">
						<h2><?php esc_html_e( 'Vista previa', 'mipos' ); ?></h2>
						<span class="mipos-hint"><?php echo esc_html( sprintf( __( '%s mm', 'mipos' ), $mipos_settings['receipt_width'] ) ); ?></span>
					</div>

					<p class="mipos-hint">
						<?php esc_html_e( 'Así queda la boleta con datos de ejemplo, al ancho real del papel. Se actualiza cada vez que guardas.', 'mipos' ); ?>
					</p>

					<div class="mipos-paper mipos-paper--<?php echo esc_attr( $mipos_settings['receipt_width'] ); ?>">
						<iframe
							src="<?php echo esc_url( MIPOS_Receipt::preview_url( array( 'sin_barra' => 1, 'papel' => 1 ) ) ); ?>"
							title="<?php esc_attr_e( 'Vista previa de la boleta', 'mipos' ); ?>"
							loading="lazy"
						></iframe>
					</div>

					<p>
						<a class="button" href="<?php echo esc_url( MIPOS_Receipt::preview_url() ); ?>" target="_blank" rel="noopener">
							<?php esc_html_e( 'Abrir en pestaña nueva', 'mipos' ); ?>
						</a>
					</p>
					<p class="mipos-hint">
						<?php esc_html_e( 'Desde ahí puedes imprimirla de prueba o, en el diálogo de impresión, elegir "Guardar como PDF" si la necesitas en archivo.', 'mipos' ); ?>
					</p>
				</div>
			</div>

		</div>

	<?php endif; ?>

	<hr>

	<h2><?php esc_html_e( 'Sobre la boleta', 'mipos' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Este comprobante es un documento interno de la venta: sirve para el cliente y para tu control, pero no reemplaza a la boleta electrónica emitida ante el SII. Si necesitas emitir documentos tributarios, hay que integrar un proveedor de facturación electrónica.', 'mipos' ); ?>
	</p>
</div>
