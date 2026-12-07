<?php
/**
 * Vista: sumarles categorías a los productos que ya tienen alguna.
 *
 * @package MiCatalogo
 *
 * @var array  $datos      Filas, total y páginas.
 * @var array  $categorias Términos de product_cat.
 * @var int    $min        Confianza mínima pedida.
 * @var string $buscar     Texto buscado.
 */

defined( 'ABSPATH' ) || exit;

$base = admin_url( 'admin.php?page=micatalogo-extras' );
?>
<div class="wrap micat-admin">
	<h1><?php esc_html_e( 'Sumar categorías a los que ya tienen', 'micatalogo' ); ?></h1>

	<?php // phpcs:disable WordPress.Security.NonceVerification ?>
	<?php if ( isset( $_GET['aplicados'] ) ) : ?>
		<div class="notice notice-success is-dismissible">
			<p>
				<?php
				$aplicados = (int) $_GET['aplicados'];

				printf(
					/* translators: %s: cuántos productos */
					esc_html( _n( 'Se le sumaron categorías a %s producto.', 'Se les sumaron categorías a %s productos.', $aplicados, 'micatalogo' ) ),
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
				?>
			</p>
		</div>
	<?php endif; ?>
	<?php // phpcs:enable ?>

	<p class="micat-intro">
		<?php esc_html_e( 'Tener una categoría no quiere decir estar completo: un cargador USB es Electrónica y también es Hogar. Acá están los productos que ya tienen categoría y a los que el categorizador le pondría alguna otra además de las que tienen. Lo que marques se agrega: no se toca ninguna de las que ya están.', 'micatalogo' ); ?>
	</p>

	<p class="micat-intro micat-ojo">
		<?php esc_html_e( 'Para preguntarle esto se le esconde el producto al categorizador antes de hacerlo opinar. Si no, el producto se respalda a sí mismo —sus propias palabras ya cuentan para las categorías que tiene— y esas tapan a cualquier otra. Por eso esta pantalla tarda un poco más que las demás.', 'micatalogo' ); ?>
	</p>

	<p class="micat-intro micat-ojo">
		<?php esc_html_e( 'Los porcentajes de acá son más bajos que los de «Sin categoría», y no por ser peores: la seguridad mide cuánto se despegó la candidata del resto, y acá la que se lleva la mayor parte del puntaje es justamente una de las que el producto ya tiene, que queda descartada. Un 20% en esta pantalla vale como bastante más en la otra, así que el corte viene más abajo.', 'micatalogo' ); ?>
	</p>

	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="micat-filtros-admin">
		<input type="hidden" name="page" value="micatalogo-extras">

		<label>
			<?php esc_html_e( 'Seguridad mínima', 'micatalogo' ); ?>
			<select name="min">
				<?php foreach ( array( 0, 10, 20, 30, 50 ) as $valor ) : ?>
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
				<?php esc_html_e( 'A ningún producto clasificado le cabe otra categoría con esa seguridad. Prueba a bajarla: acá los números son más bajos que en la otra pantalla.', 'micatalogo' ); ?>
			</p>
		</div>
	<?php else : ?>
		<form method="post" action="">
			<?php wp_nonce_field( 'micat_sumar' ); ?>
			<input type="hidden" name="micat_accion" value="sumar">
			<input type="hidden" name="min" value="<?php echo esc_attr( $min ); ?>">
			<input type="hidden" name="buscar" value="<?php echo esc_attr( $buscar ); ?>">

			<p class="micat-cuenta-admin">
				<?php
				printf(
					/* translators: 1: en esta página, 2: en total */
					esc_html__( 'Mostrando %1$s de %2$s productos a los que les cabría otra categoría.', 'micatalogo' ),
					esc_html( number_format_i18n( count( $datos['filas'] ) ) ),
					esc_html( number_format_i18n( $datos['total'] ) )
				);
				?>
			</p>

			<table class="widefat striped micat-tabla">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Producto', 'micatalogo' ); ?></th>
						<th><?php esc_html_e( 'Ya tiene', 'micatalogo' ); ?></th>
						<th class="micat-th-cats">
							<span><?php esc_html_e( 'Categorías para sumarle', 'micatalogo' ); ?></span>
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
							<td class="micat-tiene" data-colname="<?php esc_attr_e( 'Ya tiene', 'micatalogo' ); ?>">
								<?php
								foreach ( $fila['tiene'] as $t ) :
									$term = get_term( $t, 'product_cat' );

									if ( ! $term instanceof WP_Term ) :
										continue;
									endif;
									?>
									<span class="micat-chip-admin"><?php echo esc_html( $term->name ); ?></span>
								<?php endforeach; ?>
							</td>
							<td data-colname="<?php esc_attr_e( 'Para sumarle', 'micatalogo' ); ?>">
								<?php
								// Las que ya tiene no son opción para sumar: están en la
								// columna de al lado. Las demás van todas, con las
								// propuestas primero y ninguna marcada.
								MICAT_Admin::cat_boxes( $fila['id'], $categorias, $fila['ranking'], $fila['tiene'] );
								?>
							</td>
							<td class="micat-conf" data-colname="<?php esc_attr_e( 'Seguridad', 'micatalogo' ); ?>">
								<span class="micat-barra" aria-hidden="true">
									<span class="micat-barra-rel" style="width:<?php echo esc_attr( $pct ); ?>%"></span>
								</span>
								<span class="micat-conf-n"><?php echo esc_html( $pct . '%' ); ?></span>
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
					<?php esc_html_e( 'Sumar las categorías marcadas', 'micatalogo' ); ?>
				</button>
				<span class="description">
					<?php esc_html_e( 'Se agregan a las que el producto ya tiene. Los que no tengan nada marcado quedan como están.', 'micatalogo' ); ?>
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
