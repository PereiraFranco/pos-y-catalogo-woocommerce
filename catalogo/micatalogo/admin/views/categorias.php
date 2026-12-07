<?php
/**
 * Vista: categorías que parecen faltar.
 *
 * @package MiCatalogo
 *
 * @var array $faltantes  Candidatas que se muestran, ordenadas por cuántos
 *                        productos entrarían. Vienen recortadas.
 * @var int   $candidatas Cuántas había antes del recorte.
 * @var int   $minimo     Cuántos productos tiene que juntar una palabra.
 * @var int   $pendientes Productos sin categoría.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap micat-admin">
	<h1><?php esc_html_e( 'Categorías que parecen faltar', 'micatalogo' ); ?></h1>

	<?php // phpcs:disable WordPress.Security.NonceVerification ?>
	<?php if ( isset( $_GET['creadas'] ) ) : ?>
		<div class="notice notice-success is-dismissible">
			<p>
				<?php
				$creadas   = (int) $_GET['creadas'];
				$asignados = isset( $_GET['asignados'] ) ? (int) $_GET['asignados'] : 0;

				printf(
					/* translators: 1: cuántas categorías, 2: cuántos productos */
					esc_html( _n( 'Se creó %1$s categoría y se le asignaron %2$s productos.', 'Se crearon %1$s categorías y se les asignaron %2$s productos.', $creadas, 'micatalogo' ) ),
					'<strong>' . esc_html( number_format_i18n( $creadas ) ) . '</strong>',
					'<strong>' . esc_html( number_format_i18n( $asignados ) ) . '</strong>'
				);
				?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=micatalogo-clasificar' ) ); ?>">
					<?php esc_html_e( 'Seguir categorizando el resto', 'micatalogo' ); ?>
				</a>
			</p>
		</div>
	<?php endif; ?>
	<?php // phpcs:enable ?>

	<p class="micat-intro">
		<?php esc_html_e( 'Palabras que se repiten en los productos sin categoría y que ninguna categoría de la tienda cubre, ordenadas por cuántos productos entrarían. Al crear una, esos productos quedan dentro al toque, y el categorizador empieza a reconocerla para los demás.', 'micatalogo' ); ?>
	</p>

	<p class="micat-intro micat-ojo">
		<?php esc_html_e( 'Conviene empezar por acá y no por el categorizador: este solo puede elegir entre las categorías que existen, así que un producto que en realidad pide una categoría nueva va a caer en la más parecida, con una seguridad que parece razonable. Cada categoría que se crea se lleva sus productos y además le enseña al categorizador.', 'micatalogo' ); ?>
	</p>

	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="micat-filtros-admin">
		<input type="hidden" name="page" value="micatalogo-categorias">

		<label>
			<?php esc_html_e( 'Desde cuántos productos', 'micatalogo' ); ?>
			<select name="minimo">
				<?php foreach ( MICAT_Admin::MINIMOS as $valor ) : ?>
					<option value="<?php echo esc_attr( $valor ); ?>" <?php selected( $minimo, $valor ); ?>>
						<?php echo esc_html( number_format_i18n( $valor ) ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</label>

		<button type="submit" class="button"><?php esc_html_e( 'Aplicar', 'micatalogo' ); ?></button>

		<span class="description">
			<?php esc_html_e( 'Bajar el mínimo trae más candidatas, y también más basura.', 'micatalogo' ); ?>
		</span>
	</form>

	<?php
	// La tabla muestra hasta veinte. Sin decirlo, bajar el mínimo con muchas
	// candidatas dejaba la tabla igual y el selector parecía roto.
	if ( $candidatas > count( $faltantes ) ) :
		?>
		<p class="description">
			<?php
			printf(
				/* translators: 1: cuántas se muestran, 2: cuántas hay */
				esc_html__( 'Se muestran las %1$s con más productos, de %2$s candidatas. Subir el mínimo deja menos y mejores.', 'micatalogo' ),
				esc_html( number_format_i18n( count( $faltantes ) ) ),
				esc_html( number_format_i18n( $candidatas ) )
			);
			?>
		</p>
	<?php endif; ?>

	<?php if ( empty( $faltantes ) ) : ?>
		<div class="notice notice-success">
			<p>
				<?php if ( ! $pendientes ) : ?>
					<?php esc_html_e( 'Todos los productos tienen categoría, así que no hay de dónde deducir ninguna que falte.', 'micatalogo' ); ?>
				<?php else : ?>
					<?php esc_html_e( 'No se repite ninguna palabra suficientes veces como para justificar una categoría nueva. Prueba a bajar el mínimo.', 'micatalogo' ); ?>
				<?php endif; ?>
			</p>
		</div>
	<?php else : ?>
		<form method="post" action="">
			<?php wp_nonce_field( 'micat_crear_categorias' ); ?>
			<input type="hidden" name="micat_accion" value="crear_categorias">
			<input type="hidden" name="minimo" value="<?php echo esc_attr( $minimo ); ?>">

			<table class="widefat striped micat-faltantes">
				<thead>
					<tr>
						<td class="check-column"></td>
						<th><?php esc_html_e( 'Nombre de la categoría', 'micatalogo' ); ?></th>
						<th><?php esc_html_e( 'Productos', 'micatalogo' ); ?></th>
						<th><?php esc_html_e( 'Cuáles', 'micatalogo' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $faltantes as $falta ) : ?>
						<tr>
							<th scope="row" class="check-column">
								<input type="checkbox" name="crear[]" value="<?php echo esc_attr( $falta['palabra'] ); ?>">
							</th>
							<td class="micat-faltantes-nombre">
								<input type="text" class="regular-text"
									name="nombre_nueva[<?php echo esc_attr( $falta['palabra'] ); ?>]"
									value="<?php echo esc_attr( $falta['nombre'] ); ?>">
							</td>
							<td class="micat-faltantes-n" data-colname="<?php esc_attr_e( 'Productos', 'micatalogo' ); ?>">
								<strong><?php echo esc_html( number_format_i18n( $falta['n'] ) ); ?></strong>
							</td>
							<td data-colname="<?php esc_attr_e( 'Cuáles', 'micatalogo' ); ?>">
								<details>
									<summary><?php echo esc_html( $falta['ejemplos'][0] ); ?></summary>
									<ul class="micat-ejemplos">
										<?php foreach ( array_slice( $falta['ejemplos'], 1 ) as $ejemplo ) : ?>
											<li><?php echo esc_html( $ejemplo ); ?></li>
										<?php endforeach; ?>
										<?php if ( $falta['n'] > count( $falta['ejemplos'] ) ) : ?>
											<li class="micat-nada">
												<?php
												printf(
													/* translators: %s: cuántos más */
													esc_html__( 'y %s más', 'micatalogo' ),
													esc_html( number_format_i18n( $falta['n'] - count( $falta['ejemplos'] ) ) )
												);
												?>
											</li>
										<?php endif; ?>
									</ul>
								</details>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<p class="micat-acciones">
				<button type="submit" class="button button-primary" <?php disabled( MICAT_Admin::solo_lectura() ); ?>>
					<?php esc_html_e( 'Crear las marcadas y meterles sus productos', 'micatalogo' ); ?>
				</button>
				<span class="description">
					<?php esc_html_e( 'El nombre se puede cambiar antes de crear. Solo toca productos que hoy no tienen categoría.', 'micatalogo' ); ?>
				</span>
			</p>
		</form>
	<?php endif; ?>

	<p class="micat-intro">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=micatalogo-clasificar' ) ); ?>">
			<?php
			printf(
				/* translators: %s: cuántos productos */
				esc_html__( 'Ir a categorizar los %s productos que no tienen categoría', 'micatalogo' ),
				esc_html( number_format_i18n( $pendientes ) )
			);
			?>
		</a>
	</p>
</div>
