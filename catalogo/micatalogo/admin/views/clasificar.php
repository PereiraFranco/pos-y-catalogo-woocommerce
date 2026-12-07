<?php
/**
 * Vista: ponerle categorías a los productos que no tienen ninguna.
 *
 * @package MiCatalogo
 *
 * @var array        $datos      Filas, total y páginas.
 * @var array        $categorias Términos de product_cat.
 * @var array|false  $medicion   Último resultado de la medición de acierto.
 * @var int          $min        Confianza mínima pedida.
 * @var string       $buscar     Texto buscado.
 */

defined( 'ABSPATH' ) || exit;

$base = admin_url( 'admin.php?page=micatalogo-clasificar' );
?>
<div class="wrap micat-admin">
	<h1><?php esc_html_e( 'Productos sin categoría', 'micatalogo' ); ?></h1>

	<?php // phpcs:disable WordPress.Security.NonceVerification ?>
	<?php if ( isset( $_GET['aplicados'] ) ) : ?>
		<div class="notice notice-success is-dismissible">
			<p>
				<?php
				$aplicados = (int) $_GET['aplicados'];

				printf(
					/* translators: %s: cuántos productos */
					esc_html( _n( 'Se guardó la categoría de %s producto.', 'Se guardó la categoría de %s productos.', $aplicados, 'micatalogo' ) ),
					'<strong>' . esc_html( number_format_i18n( $aplicados ) ) . '</strong>'
				);

				if ( ! empty( $_GET['fallidos'] ) ) {
					echo ' ';
					printf(
						/* translators: %s: cuántos fallaron */
						esc_html__( '%s no se pudieron guardar.', 'micatalogo' ),
						esc_html( number_format_i18n( (int) $_GET['fallidos'] ) )
					);
				}

				// Los que entre que se dibujó la pantalla y el guardado ya
				// recibieron categoría por otro lado. No se tocaron a propósito:
				// este formulario reemplaza, y les habría borrado lo que les
				// pusieron.
				if ( ! empty( $_GET['salteados'] ) ) {
					echo ' ';
					printf(
						/* translators: %s: cuántos se saltearon */
						esc_html( _n( '%s ya tenía categoría y no se tocó.', '%s ya tenían categoría y no se tocaron.', (int) $_GET['salteados'], 'micatalogo' ) ),
						esc_html( number_format_i18n( (int) $_GET['salteados'] ) )
					);
				}
				?>
			</p>
		</div>
	<?php endif; ?>
	<?php // phpcs:enable ?>

	<p class="micat-intro">
		<?php esc_html_e( 'Las propuestas salen de los productos que ya tienen categoría: se miran las palabras de sus nombres y se compara. Nada viene marcado y nada se guarda hasta que marques las casillas y aprietes el botón de abajo.', 'micatalogo' ); ?>
	</p>

	<p class="micat-intro micat-ojo">
		<?php esc_html_e( 'Ojo con una cosa: el categorizador solo puede elegir entre las categorías que ya existen. Un producto que en realidad pide una categoría nueva va a caer en la más parecida, con una seguridad que parece razonable. Las palabras de la columna «Por qué» dicen en qué se basó, así que un error repetido se ve de una. Y si lo que falta es una categoría, hay una pantalla aparte para eso.', 'micatalogo' ); ?>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=micatalogo-categorias' ) ); ?>">
			<?php esc_html_e( 'Ver las categorías que parecen faltar', 'micatalogo' ); ?>
		</a>
	</p>

	<div class="micat-medicion">
		<form method="post" action="" style="display:inline">
			<?php wp_nonce_field( 'micat_medir' ); ?>
			<input type="hidden" name="micat_accion" value="medir">
			<button type="submit" class="button">
				<?php esc_html_e( 'Medir qué tan bien adivina', 'micatalogo' ); ?>
			</button>
		</form>

		<?php if ( is_array( $medicion ) ) : ?>
			<p class="micat-medicion-resultado">
				<?php
				printf(
					/* translators: 1: porcentaje, 2: aciertos, 3: total, 4: cuántas categorías */
					esc_html__( 'Acierta el %1$s%% : %2$s de %3$s. A cada producto ya clasificado se le escondieron sus categorías y se las hizo adivinar con lo aprendido de todos los demás, entre %4$s categorías. Cuenta como acierto proponer cualquiera de las que el producto ya tenía.', 'micatalogo' ),
					'<strong>' . esc_html( number_format_i18n( $medicion['acierto'], 1 ) ) . '</strong>',
					esc_html( number_format_i18n( $medicion['aciertos'] ) ),
					esc_html( number_format_i18n( $medicion['total'] ) ),
					esc_html( number_format_i18n( $medicion['categorias'] ) )
				);

				if ( $medicion['sin_opinion'] ) {
					echo ' ';
					printf(
						/* translators: %s: cuántos */
						esc_html__( 'De esos, %s no le dieron ninguna pista.', 'micatalogo' ),
						esc_html( number_format_i18n( $medicion['sin_opinion'] ) )
					);
				}

				if ( ! empty( $medicion['con_varias'] ) ) {
					echo ' ';
					printf(
						/* translators: %s: cuántos */
						esc_html__( '%s de ellos ya están en más de una categoría.', 'micatalogo' ),
						esc_html( number_format_i18n( $medicion['con_varias'] ) )
					);
				}
				?>
			</p>

			<?php if ( ! empty( $medicion['tramos'] ) ) : ?>
				<table class="widefat striped micat-tramos">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Seguridad', 'micatalogo' ); ?></th>
							<th><?php esc_html_e( 'Casos', 'micatalogo' ); ?></th>
							<th><?php esc_html_e( 'Propuso una que ya tenía', 'micatalogo' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $medicion['tramos'] as $tramo ) : ?>
							<tr>
								<td>
									<?php
									printf(
										/* translators: %s: porcentaje */
										esc_html__( 'del %s%% para arriba', 'micatalogo' ),
										esc_html( $tramo['desde'] )
									);
									?>
								</td>
								<td><?php echo esc_html( number_format_i18n( $tramo['n'] ) ); ?></td>
								<td>
									<?php
									echo null === $tramo['acierto']
										? '—'
										: esc_html( number_format_i18n( $tramo['acierto'], 1 ) . '%' );
									?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description">
					<?php esc_html_e( 'Esta tabla es la que dice desde qué número conviene aprobar en lote y desde cuál hay que mirar uno por uno.', 'micatalogo' ); ?>
				</p>
			<?php endif; ?>

			<?php if ( ! empty( $medicion['distintas'] ) ) : ?>
				<details class="micat-fallos">
					<summary><?php esc_html_e( 'Ver dónde propuso otra categoría', 'micatalogo' ); ?></summary>

					<p class="description micat-ojo">
						<?php esc_html_e( 'Esto no es una lista de errores. Un producto puede estar en varias categorías sin ningún problema: un cargador USB es Electrónica y también es Hogar. Acá el categorizador propuso una que el producto todavía no tenía; a veces está mal, y a veces es la segunda categoría que le faltaba.', 'micatalogo' ); ?>
					</p>

					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Producto', 'micatalogo' ); ?></th>
								<th><?php esc_html_e( 'Propuso', 'micatalogo' ); ?></th>
								<th><?php esc_html_e( 'Ya tenía', 'micatalogo' ); ?></th>
								<th><?php esc_html_e( 'Seguridad', 'micatalogo' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $medicion['distintas'] as $caso ) : ?>
								<tr>
									<td><?php echo esc_html( $caso['titulo'] ); ?></td>
									<td><?php echo esc_html( $caso['propuesta'] ); ?></td>
									<td><?php echo esc_html( implode( ', ', $caso['tenia'] ) ); ?></td>
									<td><?php echo esc_html( round( $caso['confianza'] * 100 ) . '%' ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</details>
			<?php endif; ?>
		<?php endif; ?>
	</div>

	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="micat-filtros-admin">
		<input type="hidden" name="page" value="micatalogo-clasificar">

		<label>
			<?php esc_html_e( 'Seguridad mínima', 'micatalogo' ); ?>
			<select name="min">
				<?php foreach ( array( 0, 30, 50, 70, 85 ) as $valor ) : ?>
					<option value="<?php echo esc_attr( $valor ); ?>" <?php selected( $min, $valor ); ?>>
						<?php echo esc_html( $valor ? $valor . '%' : __( 'todas', 'micatalogo' ) ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</label>

		<label>
			<?php esc_html_e( 'Buscar', 'micatalogo' ); ?>
			<input type="search" name="buscar" value="<?php echo esc_attr( $buscar ); ?>">
		</label>

		<button type="submit" class="button"><?php esc_html_e( 'Aplicar', 'micatalogo' ); ?></button>

		<?php if ( $min || '' !== $buscar ) : ?>
			<a class="button-link" href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Limpiar', 'micatalogo' ); ?></a>
		<?php endif; ?>
	</form>

	<?php if ( ! $datos['total'] ) : ?>
		<div class="notice notice-success">
			<p>
				<?php if ( MICAT_Classifier::pending_count() ) : ?>
					<?php esc_html_e( 'Ningún producto sin categoría llega a esa seguridad mínima. Prueba a bajarla.', 'micatalogo' ); ?>
				<?php else : ?>
					<?php esc_html_e( 'Todos los productos tienen categoría.', 'micatalogo' ); ?>
				<?php endif; ?>
			</p>
		</div>
	<?php else : ?>
		<form method="post" action="">
			<?php wp_nonce_field( 'micat_clasificar' ); ?>
			<input type="hidden" name="micat_accion" value="clasificar">
			<input type="hidden" name="min" value="<?php echo esc_attr( $min ); ?>">
			<input type="hidden" name="buscar" value="<?php echo esc_attr( $buscar ); ?>">

			<p class="micat-cuenta-admin">
				<?php
				printf(
					/* translators: 1: en esta página, 2: en total */
					esc_html__( 'Mostrando %1$s de %2$s productos sin categoría.', 'micatalogo' ),
					esc_html( number_format_i18n( count( $datos['filas'] ) ) ),
					esc_html( number_format_i18n( $datos['total'] ) )
				);
				?>
			</p>

			<table class="widefat striped micat-tabla">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Producto', 'micatalogo' ); ?></th>
						<th class="micat-th-cats">
							<span><?php esc_html_e( 'Categorías', 'micatalogo' ); ?></span>
							<button type="button" class="button-link micat-marcar-sug">
								<?php esc_html_e( 'marcar las sugeridas de toda la página', 'micatalogo' ); ?>
							</button>
						</th>
						<th><?php esc_html_e( 'Seguridad', 'micatalogo' ); ?></th>
						<th><?php esc_html_e( 'Por qué', 'micatalogo' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $datos['filas'] as $fila ) : ?>
						<?php $pct = (int) round( $fila['confianza'] * 100 ); ?>
						<tr>
							<td class="micat-titulo-fila">
								<?php // Sin enlace para quien no puede editar el producto: get_edit_post_link() le devuelve null. ?>
								<?php $micat_editar = get_edit_post_link( $fila['id'] ); ?>
								<?php if ( $micat_editar ) : ?>
								<a href="<?php echo esc_url( $micat_editar ); ?>" target="_blank" rel="noopener">
									<?php echo esc_html( $fila['titulo'] ); ?>
								</a>
								<?php else : ?>
									<?php echo esc_html( $fila['titulo'] ); ?>
								<?php endif; ?>
							</td>
							<td data-colname="<?php esc_attr_e( 'Categorías', 'micatalogo' ); ?>">
								<?php
								// Todas las categorías y no un par de desplegables: un producto
								// puede estar en cuantas corresponda. Las que propondría el
								// categorizador van primero, con su porcentaje, pero ninguna
								// viene marcada.
								MICAT_Admin::cat_boxes( $fila['id'], $categorias, $fila['ranking'] );
								?>
							</td>
							<td class="micat-conf" data-colname="<?php esc_attr_e( 'Seguridad', 'micatalogo' ); ?>">
								<?php if ( $fila['term'] ) : ?>
									<span class="micat-barra" aria-hidden="true">
										<span class="micat-barra-rel" style="width:<?php echo esc_attr( $pct ); ?>%"></span>
									</span>
									<span class="micat-conf-n"><?php echo esc_html( $pct . '%' ); ?></span>
								<?php else : ?>
									<em><?php esc_html_e( 'sin pistas', 'micatalogo' ); ?></em>
								<?php endif; ?>
							</td>
							<td class="micat-porque" data-colname="<?php esc_attr_e( 'Por qué', 'micatalogo' ); ?>">
								<?php if ( ! empty( $fila['porque'] ) ) : ?>
									<?php foreach ( $fila['porque'] as $palabra ) : ?>
										<code><?php echo esc_html( $palabra ); ?></code>
									<?php endforeach; ?>
								<?php else : ?>
									<span class="micat-nada">—</span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<p class="micat-acciones">
				<button type="submit" class="button button-primary" <?php disabled( MICAT_Admin::solo_lectura() ); ?>>
					<?php esc_html_e( 'Guardar las categorías marcadas', 'micatalogo' ); ?>
				</button>
				<span class="description">
					<?php esc_html_e( 'Se guarda cada producto que tenga al menos una categoría marcada, con todas las que le marcaste. Los demás quedan como están.', 'micatalogo' ); ?>
				</span>
			</p>
		</form>

		<?php if ( $datos['paginas'] > 1 ) : ?>
			<div class="tablenav">
				<div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'      => add_query_arg(
									array(
										'min'    => $min,
										'buscar' => $buscar,
										'pagina' => '%#%',
									),
									$base
								),
								'format'    => '',
								'current'   => $datos['pagina'],
								'total'     => $datos['paginas'],
								'prev_text' => '‹',
								'next_text' => '›',
							)
						)
					);
					?>
				</div>
			</div>
		<?php endif; ?>
	<?php endif; ?>
</div>
