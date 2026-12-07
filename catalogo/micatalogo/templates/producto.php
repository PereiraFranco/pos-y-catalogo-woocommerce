<?php
/**
 * Plantilla: ficha de producto.
 *
 * @package MiCatalogo
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<?php
// El ancla del «saltar al contenido» va suelta: WooCommerce tiene reglas con
// #content div.product que, con el id en el contenedor, le ganarían a ficha.css.
?>
<span id="content"></span>
<main class="micat micat-pagina micat-ficha" style="<?php echo esc_attr( MICAT_Render::style_vars( MICAT_Render::args() ) ); ?>">
	<?php woocommerce_breadcrumb(); ?>

	<?php
	while ( have_posts() ) {
		the_post();
		wc_get_template_part( 'content', 'single-product' );
	}
	?>
</main>
<?php
get_footer();
