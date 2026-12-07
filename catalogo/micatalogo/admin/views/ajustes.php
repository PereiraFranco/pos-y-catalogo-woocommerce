<?php
/**
 * Vista: ajustes del catálogo.
 *
 * @package MiCatalogo
 *
 * @var array $o          Opciones guardadas.
 * @var int   $pendientes Productos sin categoría.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap micat-admin">
	<h1><?php esc_html_e( 'Ajustes del catálogo', 'micatalogo' ); ?></h1>

	<?php if ( ! empty( $_GET['guardado'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
		<div class="notice notice-success is-dismissible">
			<p><?php esc_html_e( 'Ajustes guardados.', 'micatalogo' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( $pendientes ) : ?>
		<div class="notice notice-info">
			<p>
				<?php
				printf(
					/* translators: %s: cuántos productos */
					esc_html__( 'Hay %s productos sin categoría. El filtro por categoría no los va a alcanzar.', 'micatalogo' ),
					'<strong>' . esc_html( number_format_i18n( $pendientes ) ) . '</strong>'
				);
				?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=micatalogo-clasificar' ) ); ?>">
					<?php esc_html_e( 'Categorizarlos en lote', 'micatalogo' ); ?>
				</a>
			</p>
		</div>
	<?php endif; ?>

	<form method="post" action="">
		<?php wp_nonce_field( 'micat_ajustes' ); ?>
		<input type="hidden" name="micat_accion" value="ajustes">

		<h2 class="title"><?php esc_html_e( 'Dónde se muestra', 'micatalogo' ); ?></h2>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Usar el estilo del catálogo en', 'micatalogo' ); ?></th>
				<td>
					<?php
					$paginas = array(
						'takeover'          => __( 'Categorías y tienda', 'micatalogo' ),
						'takeover_busqueda' => __( 'Búsqueda de productos', 'micatalogo' ),
						'takeover_producto' => __( 'Ficha de producto', 'micatalogo' ),
					);

					foreach ( $paginas as $clave => $label ) :
						?>
						<label style="display:block;margin-bottom:4px">
							<input type="checkbox" name="<?php echo esc_attr( $clave ); ?>" value="1" <?php checked( $o[ $clave ] ); ?>>
							<?php echo esc_html( $label ); ?>
						</label>
					<?php endforeach; ?>

					<p class="description">
						<?php esc_html_e( 'Vienen apagados a propósito: conviene encenderlos de a uno y revisar cada página antes de seguir. Al apagar uno, esa página vuelve a la plantilla que tenía, porque no se borra nada.', 'micatalogo' ); ?>
					</p>
					<p class="description">
						<?php esc_html_e( 'Mientras uno esté encendido, lo que edites en Elementor para esa página no se verá: la dibuja este plugin.', 'micatalogo' ); ?>
					</p>

					<?php if ( ! MICAT_Takeover::supported() ) : ?>
						<p class="micat-ojo">
							<?php
							printf(
								/* translators: %s: nombre del tema */
								esc_html__( 'Con el tema que está puesto (%s) estos interruptores no hacen nada: es un tema de bloques, y las plantillas de este plugin necesitan un tema clásico. Usa el widget de Elementor o el shortcode en una página propia.', 'micatalogo' ),
								esc_html( wp_get_theme()->get( 'Name' ) )
							);
							?>
						</p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Shortcode', 'micatalogo' ); ?></th>
				<td>
					<code>[micatalogo]</code>
					<p class="description">
						<?php esc_html_e( 'Acepta: por_pagina, columnas, columnas_tab, columnas_cel, posicion (izquierda, arriba, cajon), orden, titulo, color, incluir, excluir, y las de mostrar_ (buscar, cat, precio, stock, oferta, orden).', 'micatalogo' ); ?><br>
						<?php esc_html_e( 'Por ejemplo:', 'micatalogo' ); ?>
						<code>[micatalogo columnas="4" incluir="bebidas, snacks" titulo="Para el recreo"]</code>
					</p>
				</td>
			</tr>
		</table>

		<h2 class="title"><?php esc_html_e( 'Cómo se ve', 'micatalogo' ); ?></h2>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="micat-por-pagina"><?php esc_html_e( 'Productos por página', 'micatalogo' ); ?></label></th>
				<td>
					<input type="number" id="micat-por-pagina" name="por_pagina" min="1" max="96" value="<?php echo esc_attr( $o['por_pagina'] ); ?>" class="small-text">
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Columnas', 'micatalogo' ); ?></th>
				<td>
					<label><?php esc_html_e( 'Escritorio', 'micatalogo' ); ?>
						<input type="number" name="columnas" min="1" max="6" value="<?php echo esc_attr( $o['columnas'] ); ?>" class="small-text">
					</label>
					<label><?php esc_html_e( 'Tablet', 'micatalogo' ); ?>
						<input type="number" name="columnas_tab" min="1" max="6" value="<?php echo esc_attr( $o['columnas_tab'] ); ?>" class="small-text">
					</label>
					<label><?php esc_html_e( 'Teléfono', 'micatalogo' ); ?>
						<input type="number" name="columnas_cel" min="1" max="6" value="<?php echo esc_attr( $o['columnas_cel'] ); ?>" class="small-text">
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="micat-posicion"><?php esc_html_e( 'Dónde van los filtros', 'micatalogo' ); ?></label></th>
				<td>
					<select id="micat-posicion" name="posicion">
						<?php
						$posiciones = array(
							'izquierda' => __( 'A la izquierda', 'micatalogo' ),
							'arriba'    => __( 'Arriba, en una fila', 'micatalogo' ),
							'cajon'     => __( 'Escondidos en un cajón', 'micatalogo' ),
						);

						foreach ( $posiciones as $clave => $label ) :
							?>
							<option value="<?php echo esc_attr( $clave ); ?>" <?php selected( $o['posicion'], $clave ); ?>>
								<?php echo esc_html( $label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<p class="description">
						<?php esc_html_e( 'En el teléfono siempre van en un cajón, sea cual sea esta opción.', 'micatalogo' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="micat-orden"><?php esc_html_e( 'Orden inicial', 'micatalogo' ); ?></label></th>
				<td>
					<select id="micat-orden" name="orden">
						<?php foreach ( MICAT_Query::sorts() as $clave => $label ) : ?>
							<option value="<?php echo esc_attr( $clave ); ?>" <?php selected( $o['orden'], $clave ); ?>>
								<?php echo esc_html( $label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="micat-color"><?php esc_html_e( 'Color', 'micatalogo' ); ?></label></th>
				<td>
					<input type="color" id="micat-color" name="color" value="<?php echo esc_attr( $o['color'] ); ?>">
					<p class="description"><?php esc_html_e( 'Se usa en los botones, las fichas de filtro y lo que está marcado.', 'micatalogo' ); ?></p>
				</td>
			</tr>
		</table>

		<h2 class="title"><?php esc_html_e( 'Qué filtros se ofrecen', 'micatalogo' ); ?></h2>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Filtros', 'micatalogo' ); ?></th>
				<td>
					<?php
					$filtros = array(
						'mostrar_buscar' => __( 'Buscador por nombre', 'micatalogo' ),
						'mostrar_cat'    => __( 'Categoría', 'micatalogo' ),
						'mostrar_precio' => __( 'Precio', 'micatalogo' ),
						'mostrar_stock'  => __( 'Disponibilidad', 'micatalogo' ),
						'mostrar_oferta' => __( 'En oferta', 'micatalogo' ),
						'mostrar_orden'  => __( 'Selector de orden', 'micatalogo' ),
					);

					foreach ( $filtros as $clave => $label ) :
						?>
						<label style="display:block;margin-bottom:4px">
							<input type="checkbox" name="<?php echo esc_attr( $clave ); ?>" value="1" <?php checked( $o[ $clave ] ); ?>>
							<?php echo esc_html( $label ); ?>
						</label>
					<?php endforeach; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Agotados', 'micatalogo' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="ocultar_agotados" value="1" <?php checked( $o['ocultar_agotados'] ); ?>>
						<?php esc_html_e( 'No mostrar los productos agotados', 'micatalogo' ); ?>
					</label>
					<p class="description">
						<?php esc_html_e( 'Si hay muchos agotados, esconderlos cambia bastante lo que se ve.', 'micatalogo' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Botón en la tarjeta', 'micatalogo' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="boton_carrito" value="1" <?php checked( $o['boton_carrito'] ); ?>>
						<?php esc_html_e( 'Mostrar el botón de agregar al carrito', 'micatalogo' ); ?>
					</label>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Guardar ajustes', 'micatalogo' ), 'primary', 'submit', true, MICAT_Admin::solo_lectura() ? array( 'disabled' => 'disabled' ) : null ); ?>
	</form>
</div>
