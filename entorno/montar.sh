#!/bin/sh
# Deja el entorno local de la demo listo desde cero. Se puede volver a correr:
# cada paso mira si ya está hecho.
#
#   docker compose -p francolab exec cli sh /lab/entorno/montar.sh
set -e
cd /var/www/html

URL="http://localhost:8898"

if ! wp core is-installed 2>/dev/null; then
	wp core install --url="$URL" --title="Demo de portafolio" \
		--admin_user=admin --admin_password=admin --admin_email=admin@demo.invalid --skip-email
fi

# La imagen trae 6.5 y WooCommerce actual pide una versión más nueva.
wp core update
wp core update-db

wp option update timezone_string "America/Santiago"
wp option update permalink_structure "/%postname%/"
wp rewrite flush --hard || true

wp plugin is-installed woocommerce || wp plugin install woocommerce
wp plugin activate woocommerce

# Tema clásico: las plantillas de micatalogo llaman a get_header()/get_footer().
wp theme is-installed hello-elementor || wp theme install hello-elementor
wp theme activate hello-elementor

wp option update woocommerce_currency CLP
wp option update woocommerce_price_num_decimals 0
wp option update woocommerce_price_thousand_sep "."
wp option update woocommerce_price_decimal_sep ","

# En español de Chile: fechas, meses y los textos del panel.
wp language core is-installed es_CL || wp language core install es_CL
wp site switch-language es_CL
wp language plugin install woocommerce es_CL || true

# HPOS, como en una tienda nueva de WooCommerce.
wp wc hpos enable || true
wp option update woocommerce_coming_soon no || true

wp plugin activate micatalogo || true
wp plugin activate mipos-publico || true

if [ -z "$(wp post list --post_type=page --name=catalogo --field=ID)" ]; then
	wp post create --post_type=page --post_status=publish --post_title="Catálogo" \
		--post_name=catalogo --post_content='[micatalogo]'
fi

wp mipos-demo sembrar || true

echo "listo: $URL  (admin / admin)"
