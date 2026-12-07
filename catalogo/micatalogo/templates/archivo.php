<?php
/**
 * Plantilla: categorías, tienda y búsqueda de productos.
 *
 * @package MiCatalogo
 */

defined( 'ABSPATH' ) || exit;

get_header();

$micat_termino = get_queried_object();
?>
<main id="content" class="micat-pagina">
	<?php woocommerce_breadcrumb(); ?>

	<h1 class="micat-pagina-titulo"><?php echo esc_html( MICAT_Takeover::title() ); ?></h1>

	<?php if ( $micat_termino instanceof WP_Term && '' !== $micat_termino->description ) : ?>
		<div class="micat-pagina-desc"><?php echo wp_kses_post( wc_format_content( $micat_termino->description ) ); ?></div>
	<?php endif; ?>

	<?php echo MICAT_Takeover::catalog(); // phpcs:ignore WordPress.Security.EscapingOutput ?>
</main>
<?php
get_footer();
