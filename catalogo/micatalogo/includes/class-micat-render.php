<?php
/**
 * Dibuja el catálogo.
 *
 * Los mismos métodos sirven para el primer pintado en PHP y para el refresco por
 * AJAX. No hay una plantilla en JavaScript: es la forma clásica de que la grilla
 * filtrada termine viéndose distinta de la primera carga.
 *
 * @package MiCatalogo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renderizado del catálogo.
 */
class MICAT_Render {

	/**
	 * Completa los ajustes que llegan del widget o del shortcode.
	 *
	 * @param array $args Ajustes.
	 * @return array
	 */
	public static function args( $args = array() ) {
		$o = MICAT_Settings::all();

		return wp_parse_args(
			$args,
			array(
				'por_pagina'       => (int) $o['por_pagina'],
				'columnas'         => (int) $o['columnas'],
				'columnas_tab'     => (int) $o['columnas_tab'],
				'columnas_cel'     => (int) $o['columnas_cel'],
				'posicion'         => $o['posicion'],
				'orden'            => $o['orden'],
				'mostrar_buscar'   => (int) $o['mostrar_buscar'],
				'mostrar_cat'      => (int) $o['mostrar_cat'],
				'mostrar_precio'   => (int) $o['mostrar_precio'],
				'mostrar_stock'    => (int) $o['mostrar_stock'],
				'mostrar_oferta'   => (int) $o['mostrar_oferta'],
				'mostrar_orden'    => (int) $o['mostrar_orden'],
				'ocultar_agotados' => (int) $o['ocultar_agotados'],
				'boton_carrito'    => (int) $o['boton_carrito'],
				'color'            => $o['color'],
				'incluir'          => array(),
				'excluir'          => array(),
				'etiqueta'         => '',
				'busqueda'         => '',
				'titulo'           => '',
				'id'               => 'micat-1',
			)
		);
	}

	/**
	 * El catálogo completo.
	 *
	 * @param array $state Estado de filtros.
	 * @param array $args  Ajustes.
	 * @return string
	 */
	public static function catalog( $state, $args = array() ) {
		$args = self::args( $args );

		$result = MICAT_Query::run( $state, $args );
		$id     = $args['id'];

		$config = array(
			'id'    => $id,
			'nonce' => wp_create_nonce( 'micat_filter' ),
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'args'  => self::public_args( $args ),
			'url'   => micat_current_url(),
		);

		$clases = array( 'micat', 'micat-pos-' . $args['posicion'] );

		$html  = '<div id="' . esc_attr( $id ) . '" class="' . esc_attr( implode( ' ', $clases ) ) . '"';
		$html .= ' style="' . esc_attr( self::style_vars( $args ) ) . '"';
		$html .= ' data-micat="' . esc_attr( wp_json_encode( $config ) ) . '">';

		if ( $args['titulo'] ) {
			$html .= '<h2 class="micat-titulo">' . esc_html( $args['titulo'] ) . '</h2>';
		}

		// Todo va dentro de un formulario GET: si el JavaScript no carga, los
		// filtros siguen funcionando recargando la página.
		$html .= '<form class="micat-form" method="get" action="' . esc_url( self::form_action() ) . '">';
		$html .= self::hidden_fields();
		$html .= self::toolbar( $state, $args );
		$html .= '<div class="micat-layout">';
		$html .= '<div class="micat-panel-wrap" data-micat-wrap>';
		$html .= '<div class="micat-panel" data-micat-panel>' . self::panel( $state, $result, $args ) . '</div>';
		$html .= '</div>';
		$html .= '<div class="micat-main" data-micat-main>' . self::main( $state, $result, $args ) . '</div>';
		$html .= '</div>';
		$html .= '</form>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Las variables de estilo: columnas y color.
	 *
	 * Las usan el catálogo y la ficha de producto, así las tarjetas de una y otra
	 * salen iguales.
	 *
	 * @param array $args Ajustes.
	 * @return string
	 */
	public static function style_vars( $args ) {
		return sprintf(
			'--micat-cols:%d;--micat-cols-tab:%d;--micat-cols-cel:%d;--micat-color:%s;',
			max( 1, $args['columnas'] ),
			max( 1, $args['columnas_tab'] ),
			max( 1, $args['columnas_cel'] ),
			$args['color']
		);
	}

	/**
	 * Los ajustes que el JavaScript necesita saber.
	 *
	 * @param array $args Ajustes.
	 * @return array
	 */
	private static function public_args( $args ) {
		$out = array();

		foreach ( array( 'por_pagina', 'posicion', 'orden', 'titulo', 'color', 'id', 'busqueda' ) as $key ) {
			$out[ $key ] = $args[ $key ];
		}

		foreach ( array( 'columnas', 'columnas_tab', 'columnas_cel', 'mostrar_buscar', 'mostrar_cat', 'mostrar_precio', 'mostrar_stock', 'mostrar_oferta', 'mostrar_orden', 'ocultar_agotados', 'boton_carrito' ) as $key ) {
			$out[ $key ] = (int) $args[ $key ];
		}

		$out['incluir'] = array_values( (array) $args['incluir'] );
		$out['excluir'] = array_values( (array) $args['excluir'] );

		return $out;
	}

	/**
	 * Dirección a la que apunta el formulario: la página actual, sin parámetros.
	 *
	 * @return string
	 */
	private static function form_action() {
		$parts = wp_parse_url( micat_current_url() );
		$base  = ( isset( $parts['scheme'] ) ? $parts['scheme'] : 'https' ) . '://' .
			( isset( $parts['host'] ) ? $parts['host'] : '' );

		if ( ! empty( $parts['port'] ) ) {
			$base .= ':' . $parts['port'];
		}

		return $base . ( isset( $parts['path'] ) ? $parts['path'] : '/' );
	}

	/**
	 * Campos ocultos para no perder lo que ya traía la dirección.
	 *
	 * La tienda vive en /?post_type=product, así que si el formulario no reenvía
	 * ese parámetro, al filtrar se cae a la portada.
	 *
	 * @return string
	 */
	private static function hidden_fields() {
		$parts = wp_parse_url( micat_current_url() );
		$html  = '';

		if ( empty( $parts['query'] ) ) {
			return $html;
		}

		$vars = array();
		wp_parse_str( $parts['query'], $vars );

		$propios = array_merge( array_keys( MICAT_Query::defaults() ), array( 'precio', 'paged' ) );

		foreach ( $vars as $key => $value ) {
			if ( in_array( $key, $propios, true ) || is_array( $value ) ) {
				continue;
			}

			$html .= '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
		}

		return $html;
	}

	/**
	 * Barra de arriba: buscador y orden.
	 *
	 * No se vuelve a dibujar en los refrescos por AJAX, para no perder el cursor
	 * mientras se escribe.
	 *
	 * @param array $state Estado.
	 * @param array $args  Ajustes.
	 * @return string
	 */
	private static function toolbar( $state, $args ) {
		$n    = self::count_active( $state );
		$html = '<div class="micat-toolbar">';

		if ( $args['mostrar_buscar'] ) {
			$html .= '<div class="micat-buscar">';
			$html .= '<svg class="micat-buscar-icono" viewBox="0 0 24 24" aria-hidden="true" focusable="false">';
			$html .= '<circle cx="11" cy="11" r="7"></circle><line x1="16.5" y1="16.5" x2="21" y2="21"></line>';
			$html .= '</svg>';
			$html .= '<label class="screen-reader-text" for="' . esc_attr( $args['id'] ) . '-q">' .
				esc_html__( 'Buscar productos', 'micatalogo' ) . '</label>';
			$html .= '<input type="search" id="' . esc_attr( $args['id'] ) . '-q" name="q" value="' . esc_attr( $state['q'] ) . '"' .
				' placeholder="' . esc_attr__( 'Buscar productos…', 'micatalogo' ) . '" autocomplete="off" data-micat-q>';
			$html .= '<button type="button" class="micat-buscar-limpiar" data-micat-limpiar-q' .
				( '' === $state['q'] ? ' hidden' : '' ) . ' aria-label="' .
				esc_attr__( 'Limpiar la búsqueda', 'micatalogo' ) . '">&times;</button>';
			$html .= '</div>';
		}

		if ( $args['mostrar_orden'] ) {
			$html .= '<div class="micat-orden">';
			$html .= '<label class="screen-reader-text" for="' . esc_attr( $args['id'] ) . '-orden">' .
				esc_html__( 'Ordenar por', 'micatalogo' ) . '</label>';
			$html .= '<select id="' . esc_attr( $args['id'] ) . '-orden" name="orden" data-micat-orden>';

			foreach ( MICAT_Query::sorts() as $key => $label ) {
				$html .= '<option value="' . esc_attr( $key ) . '"' . selected( $state['orden'], $key, false ) . '>' .
					esc_html( $label ) . '</option>';
			}

			$html .= '</select>';
			$html .= '</div>';
		}

		// En el teléfono los filtros viven en un cajón; este botón lo abre y dice
		// cuántos hay puestos.
		$html .= '<button type="button" class="micat-abrir-filtros" data-micat-abrir aria-expanded="false">';
		$html .= '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">';
		$html .= '<line x1="3" y1="6" x2="21" y2="6"></line><line x1="6" y1="12" x2="18" y2="12"></line>';
		$html .= '<line x1="10" y1="18" x2="14" y2="18"></line>';
		$html .= '</svg>';
		$html .= '<span>' . esc_html__( 'Filtrar', 'micatalogo' ) . '</span>';
		$html .= '<span class="micat-abrir-n" data-micat-n' . ( $n ? '' : ' hidden' ) . '>' . esc_html( $n ) . '</span>';
		$html .= '</button>';

		$html .= '<noscript><button type="submit" class="micat-boton micat-boton-filtrar">' .
			esc_html__( 'Filtrar', 'micatalogo' ) . '</button></noscript>';

		$html .= '</div>';

		return $html;
	}

	/**
	 * Cuántos filtros hay puestos.
	 *
	 * @param array $state Estado.
	 * @return int
	 */
	public static function count_active( $state ) {
		$n = count( $state['cat'] );

		if ( '' !== $state['min'] || '' !== $state['max'] ) {
			$n ++;
		}

		if ( '' !== $state['stock'] ) {
			$n ++;
		}

		if ( ! empty( $state['oferta'] ) ) {
			$n ++;
		}

		return $n;
	}

	/**
	 * El panel de filtros.
	 *
	 * @param array $state  Estado.
	 * @param array $result Resultado de MICAT_Query::run().
	 * @param array $args   Ajustes.
	 * @return string
	 */
	public static function panel( $state, $result, $args ) {
		$args = self::args( $args );
		$f    = $result['facetas'];
		$html = '';

		$html .= '<div class="micat-panel-cabecera">';
		$html .= '<h3>' . esc_html__( 'Filtros', 'micatalogo' ) . '</h3>';
		$html .= '<button type="button" class="micat-cerrar-filtros" data-micat-cerrar aria-label="' .
			esc_attr__( 'Cerrar los filtros', 'micatalogo' ) . '">&times;</button>';
		$html .= '</div>';

		if ( MICAT_Query::is_filtered( $state ) ) {
			$html .= '<button type="button" class="micat-limpiar" data-micat-limpiar>' .
				esc_html__( 'Limpiar todo', 'micatalogo' ) . '</button>';
		}

		if ( $args['mostrar_cat'] && ! empty( $f['categorias'] ) ) {
			$html .= self::group(
				__( 'Categoría', 'micatalogo' ),
				self::checkboxes( 'cat[]', $f['categorias'] ),
				count( $f['categorias'] ) > 8
			);
		}

		if ( $args['mostrar_precio'] && ! empty( $f['tramos'] ) ) {
			$html .= self::group( __( 'Precio', 'micatalogo' ), self::prices( $state, $f ), false );
		}

		if ( $args['mostrar_stock'] && ! $args['ocultar_agotados'] ) {
			$etiquetas = array(
				'si' => __( 'Disponibles', 'micatalogo' ),
				'no' => __( 'Agotados', 'micatalogo' ),
			);
			$opciones  = array();

			foreach ( $etiquetas as $key => $label ) {
				if ( ! $f['stock'][ $key ] && $state['stock'] !== $key ) {
					continue;
				}

				$opciones[] = array(
					'slug'   => $key,
					'nombre' => $label,
					'n'      => $f['stock'][ $key ],
					'activo' => $state['stock'] === $key,
				);
			}

			if ( $opciones ) {
				$html .= self::group(
					__( 'Disponibilidad', 'micatalogo' ),
					self::radios( 'stock', $opciones, __( 'Todos', 'micatalogo' ) ),
					false
				);
			}
		}

		if ( $args['mostrar_oferta'] ) {
			$html .= self::group(
				__( 'Ofertas', 'micatalogo' ),
				self::checkboxes(
					'oferta',
					array(
						array(
							'slug'   => '1',
							'nombre' => __( 'En oferta', 'micatalogo' ),
							'n'      => (int) $f['oferta'],
							'activo' => ! empty( $state['oferta'] ),
						),
					)
				),
				false
			);
		}

		return $html;
	}

	/**
	 * Un grupo del panel.
	 *
	 * @param string $titulo    Título.
	 * @param string $contenido Contenido.
	 * @param bool   $scroll    Si la lista es larga y conviene acotarla.
	 * @return string
	 */
	private static function group( $titulo, $contenido, $scroll = false ) {
		$html  = '<div class="micat-grupo' . ( $scroll ? ' micat-grupo-scroll' : '' ) . '">';
		$html .= '<h4 class="micat-grupo-titulo">' . esc_html( $titulo ) . '</h4>';
		$html .= '<div class="micat-grupo-cuerpo">' . $contenido . '</div>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Lista de casillas con su contador.
	 *
	 * @param string $name     Nombre del campo.
	 * @param array  $opciones Opciones.
	 * @return string
	 */
	private static function checkboxes( $name, $opciones ) {
		$html = '<ul class="micat-opciones">';

		foreach ( $opciones as $op ) {
			// Una opción que daría cero se deja ver pero no se puede marcar: que
			// desaparezca mientras se filtra hace que la lista salte.
			$vacia = empty( $op['n'] ) && empty( $op['activo'] );

			$html .= '<li class="micat-opcion' . ( $vacia ? ' micat-opcion-vacia' : '' ) . '">';
			$html .= '<label>';
			$html .= '<input type="checkbox" name="' . esc_attr( $name ) . '" value="' . esc_attr( $op['slug'] ) . '"' .
				checked( ! empty( $op['activo'] ), true, false ) .
				( $vacia ? ' disabled' : '' ) . ' data-micat-filtro>';
			$html .= '<span class="micat-opcion-nombre">' . esc_html( $op['nombre'] ) . '</span>';
			$html .= '<span class="micat-opcion-n">' . esc_html( number_format_i18n( (int) $op['n'] ) ) . '</span>';
			$html .= '</label>';
			$html .= '</li>';
		}

		$html .= '</ul>';

		return $html;
	}

	/**
	 * Lista de opciones excluyentes, con una para "sin filtro".
	 *
	 * @param string $name     Nombre del campo.
	 * @param array  $opciones Opciones.
	 * @param string $todos    Etiqueta de la opción vacía.
	 * @return string
	 */
	private static function radios( $name, $opciones, $todos ) {
		$alguna = false;

		foreach ( $opciones as $op ) {
			if ( ! empty( $op['activo'] ) ) {
				$alguna = true;
			}
		}

		$html  = '<ul class="micat-opciones">';
		$html .= '<li class="micat-opcion"><label>';
		$html .= '<input type="radio" name="' . esc_attr( $name ) . '" value=""' .
			checked( $alguna, false, false ) . ' data-micat-filtro>';
		$html .= '<span class="micat-opcion-nombre">' . esc_html( $todos ) . '</span>';
		$html .= '</label></li>';

		foreach ( $opciones as $op ) {
			$vacia = empty( $op['n'] ) && empty( $op['activo'] );

			$html .= '<li class="micat-opcion' . ( $vacia ? ' micat-opcion-vacia' : '' ) . '"><label>';
			$html .= '<input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $op['slug'] ) . '"' .
				checked( ! empty( $op['activo'] ), true, false ) . ( $vacia ? ' disabled' : '' ) . ' data-micat-filtro>';
			$html .= '<span class="micat-opcion-nombre">' . esc_html( $op['nombre'] ) . '</span>';
			$html .= '<span class="micat-opcion-n">' . esc_html( number_format_i18n( (int) $op['n'] ) ) . '</span>';
			$html .= '</label></li>';
		}

		$html .= '</ul>';

		return $html;
	}

	/**
	 * El filtro de precio: tramos y un rango a mano.
	 *
	 * @param array $state Estado.
	 * @param array $f     Facetas.
	 * @return string
	 */
	private static function prices( $state, $f ) {
		$a_mano   = ( '' !== $state['min'] || '' !== $state['max'] );
		$en_tramo = false;

		foreach ( $f['tramos'] as $tramo ) {
			if ( ! empty( $tramo['activo'] ) ) {
				$en_tramo = true;
			}
		}

		$html  = '<ul class="micat-opciones">';
		$html .= '<li class="micat-opcion"><label>';
		$html .= '<input type="radio" name="precio" value=""' . checked( $en_tramo, false, false ) . ' data-micat-precio>';
		$html .= '<span class="micat-opcion-nombre">' . esc_html__( 'Cualquier precio', 'micatalogo' ) . '</span>';
		$html .= '</label></li>';

		foreach ( $f['tramos'] as $tramo ) {
			if ( ! $tramo['max'] ) {
				/* translators: %s: monto */
				$label = sprintf( __( 'Más de %s', 'micatalogo' ), micat_price( $tramo['min'] ) );
			} elseif ( ! $tramo['min'] ) {
				/* translators: %s: monto */
				$label = sprintf( __( 'Hasta %s', 'micatalogo' ), micat_price( $tramo['max'] ) );
			} else {
				$label = micat_price( $tramo['min'] ) . ' – ' . micat_price( $tramo['max'] );
			}

			$html .= '<li class="micat-opcion"><label>';
			$html .= '<input type="radio" name="precio" value="' . esc_attr( $tramo['key'] ) . '"' .
				checked( ! empty( $tramo['activo'] ), true, false ) .
				' data-micat-precio data-min="' . esc_attr( $tramo['min'] ) . '" data-max="' . esc_attr( $tramo['max'] ) . '">';
			$html .= '<span class="micat-opcion-nombre">' . esc_html( $label ) . '</span>';
			$html .= '<span class="micat-opcion-n">' . esc_html( number_format_i18n( (int) $tramo['n'] ) ) . '</span>';
			$html .= '</label></li>';
		}

		$html .= '</ul>';

		$html .= '<div class="micat-rango">';
		$html .= '<input type="number" name="min" inputmode="numeric" min="0" step="1" value="' . esc_attr( $state['min'] ) . '"' .
			' placeholder="' . esc_attr( (string) round( $f['rango']['min'] ) ) . '"' .
			' aria-label="' . esc_attr__( 'Precio mínimo', 'micatalogo' ) . '" data-micat-min>';
		$html .= '<span class="micat-rango-sep">–</span>';
		$html .= '<input type="number" name="max" inputmode="numeric" min="0" step="1" value="' . esc_attr( $state['max'] ) . '"' .
			' placeholder="' . esc_attr( (string) round( $f['rango']['max'] ) ) . '"' .
			' aria-label="' . esc_attr__( 'Precio máximo', 'micatalogo' ) . '" data-micat-max>';
		$html .= '</div>';

		if ( $a_mano && ! $en_tramo ) {
			$html .= '<p class="micat-rango-nota">' . esc_html(
				sprintf(
					/* translators: 1: monto mínimo, 2: monto máximo */
					__( 'Mostrando de %1$s a %2$s.', 'micatalogo' ),
					'' === $state['min'] ? micat_price( 0 ) : micat_price( $state['min'] ),
					'' === $state['max'] ? __( 'sin tope', 'micatalogo' ) : micat_price( $state['max'] )
				)
			) . '</p>';
		}

		return $html;
	}

	/**
	 * La zona de resultados: fichas de filtros, cuenta, grilla y paginación.
	 *
	 * @param array $state  Estado.
	 * @param array $result Resultado.
	 * @param array $args   Ajustes.
	 * @return string
	 */
	public static function main( $state, $result, $args ) {
		$args  = self::args( $args );
		$html  = self::chips( $state );
		$html .= '<p class="micat-cuenta" aria-live="polite">';

		if ( $result['total'] ) {
			$desde = ( $result['pagina'] - 1 ) * $result['por_pagina'] + 1;
			$hasta = min( $result['total'], $desde + $result['por_pagina'] - 1 );

			$html .= esc_html(
				sprintf(
					/* translators: 1: desde, 2: hasta, 3: total */
					__( 'Mostrando %1$s–%2$s de %3$s productos', 'micatalogo' ),
					number_format_i18n( $desde ),
					number_format_i18n( $hasta ),
					number_format_i18n( $result['total'] )
				)
			);
		} else {
			$html .= esc_html__( 'Ningún producto coincide con estos filtros', 'micatalogo' );
		}

		$html .= '</p>';

		if ( ! empty( $result['truncado'] ) ) {
			$html .= '<p class="micat-aviso">' . esc_html__(
				'El catálogo superó el tope de productos que se filtran de una vez; estos resultados pueden estar incompletos.',
				'micatalogo'
			) . '</p>';
		}

		if ( $result['total'] ) {
			$html .= '<div class="micat-grid">';

			foreach ( $result['ids'] as $i => $id ) {
				// La primera foto de la primera página es la que se ve primero:
				// esa se carga ya, el resto cuando haga falta.
				$html .= self::card( $id, $args, $state, 0 === $i && 1 === (int) $result['pagina'] );
			}

			$html .= '</div>';
			$html .= self::pagination( $state, $result );
		} else {
			$html .= '<div class="micat-vacio">';
			$html .= '<p>' . esc_html__( 'Prueba a quitar algún filtro o a buscar con otra palabra.', 'micatalogo' ) . '</p>';

			if ( MICAT_Query::is_filtered( $state ) ) {
				$html .= '<button type="button" class="micat-boton" data-micat-limpiar>' .
					esc_html__( 'Limpiar todo', 'micatalogo' ) . '</button>';
			}

			$html .= '</div>';
		}

		return $html;
	}

	/**
	 * Fichas de los filtros puestos, cada una con su "quitar".
	 *
	 * @param array $state Estado.
	 * @return string
	 */
	private static function chips( $state ) {
		$chips = array();

		if ( '' !== $state['q'] ) {
			$chips[] = array(
				'quita' => array( 'q' => '' ),
				/* translators: %s: texto buscado */
				'label' => sprintf( __( 'Busca: %s', 'micatalogo' ), $state['q'] ),
			);
		}

		foreach ( $state['cat'] as $slug ) {
			$term = get_term_by( 'slug', $slug, 'product_cat' );

			$chips[] = array(
				'quita' => array( 'cat' => $slug ),
				'label' => $term ? $term->name : $slug,
			);
		}

		if ( '' !== $state['min'] || '' !== $state['max'] ) {
			if ( '' === $state['max'] ) {
				/* translators: %s: monto */
				$label = sprintf( __( 'Más de %s', 'micatalogo' ), micat_price( $state['min'] ) );
			} elseif ( '' === $state['min'] ) {
				/* translators: %s: monto */
				$label = sprintf( __( 'Hasta %s', 'micatalogo' ), micat_price( $state['max'] ) );
			} else {
				$label = micat_price( $state['min'] ) . ' – ' . micat_price( $state['max'] );
			}

			$chips[] = array(
				'quita' => array(
					'min' => '',
					'max' => '',
				),
				'label' => $label,
			);
		}

		if ( '' !== $state['stock'] ) {
			$chips[] = array(
				'quita' => array( 'stock' => '' ),
				'label' => 'si' === $state['stock']
					? __( 'Disponibles', 'micatalogo' )
					: __( 'Agotados', 'micatalogo' ),
			);
		}

		if ( ! empty( $state['oferta'] ) ) {
			$chips[] = array(
				'quita' => array( 'oferta' => 0 ),
				'label' => __( 'En oferta', 'micatalogo' ),
			);
		}

		if ( ! $chips ) {
			return '';
		}

		$html = '<div class="micat-chips">';

		foreach ( $chips as $chip ) {
			$nuevo = $state;

			foreach ( $chip['quita'] as $key => $value ) {
				if ( 'cat' === $key ) {
					$nuevo['cat'] = array_values( array_diff( $nuevo['cat'], array( $value ) ) );
				} else {
					$nuevo[ $key ] = $value;
				}
			}

			$nuevo['pagina'] = 1;

			$html .= '<a class="micat-chip" href="' . esc_url( MICAT_Query::url( $nuevo ) ) . '"' .
				' data-micat-chip="' . esc_attr( wp_json_encode( $chip['quita'] ) ) . '">';
			$html .= '<span>' . esc_html( $chip['label'] ) . '</span>';
			$html .= '<span class="micat-chip-x" aria-hidden="true">&times;</span>';
			$html .= '<span class="screen-reader-text">' . esc_html__( 'Quitar este filtro', 'micatalogo' ) . '</span>';
			$html .= '</a>';
		}

		$html .= '<a class="micat-chip micat-chip-todo" href="' . esc_url( MICAT_Query::url( MICAT_Query::defaults() ) ) . '"' .
			' data-micat-limpiar>' . esc_html__( 'Limpiar todo', 'micatalogo' ) . '</a>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Una tarjeta de producto.
	 *
	 * @param int   $id    Identificador.
	 * @param array $args  Ajustes.
	 * @param array $state   Estado de filtros, para los enlaces de la tarjeta.
	 * @param bool  $primera Si es la primera foto que se va a ver.
	 * @return string
	 */
	public static function card( $id, $args, $state = null, $primera = false ) {
		$product = wc_get_product( $id );

		if ( ! $product ) {
			return '';
		}

		$nombre  = $product->get_name();
		$agotado = ! $product->is_in_stock();
		$enlace  = get_permalink( $id );

		$html  = '<article class="micat-card' . ( $agotado ? ' micat-card-agotado' : '' ) . '">';
		$html .= '<a class="micat-card-foto" href="' . esc_url( $enlace ) . '" tabindex="-1" aria-hidden="true">';
		$html .= self::img_attrs(
			$product->get_image( 'woocommerce_thumbnail', array( 'class' => 'micat-card-img' ) ),
			$primera
		);

		$html .= '<div class="micat-insignias">';

		if ( $product->is_on_sale() ) {
			$pct = self::discount( $product );

			$html .= '<span class="micat-insignia micat-insignia-oferta">' .
				( $pct ? esc_html( sprintf( '-%d%%', $pct ) ) : esc_html__( 'Oferta', 'micatalogo' ) ) .
				'</span>';
		}

		if ( $agotado ) {
			$html .= '<span class="micat-insignia micat-insignia-agotado">' .
				esc_html__( 'Agotado', 'micatalogo' ) . '</span>';
		}

		$html .= '</div>';
		$html .= '</a>';

		$html .= '<div class="micat-card-cuerpo">';
		$html .= '<h3 class="micat-card-titulo"><a href="' . esc_url( $enlace ) . '" title="' . esc_attr( $nombre ) . '">' .
			esc_html( $nombre ) . '</a></h3>';

		$precio = $product->get_price_html();

		if ( $precio ) {
			$html .= '<div class="micat-card-precio">' . wp_kses_post( $precio ) . '</div>';
		}

		if ( $args['boton_carrito'] ) {
			$html .= self::button( $product, $state );
		}

		$html .= '</div>';
		$html .= '</article>';

		return $html;
	}

	/**
	 * Fija a mano cómo se carga la foto.
	 *
	 * WordPress decide 'loading', 'decoding' y 'fetchpriority' según el contexto,
	 * y en admin-ajax (que para él es el panel) decide distinto que en el
	 * frontend: así la grilla que llegaba al filtrar traía un HTML distinto al de
	 * la primera carga. Fijándolos acá, lo que sale del plugin es siempre igual.
	 *
	 * Después, en la página, el filtro de contenido de WordPress puede volver a
	 * agregar los suyos y dejarlos repetidos. Es inofensivo —el navegador se
	 * queda con el primero, que dice lo mismo— y le pasa a cualquier plugin; no
	 * vale la pena pelearlo.
	 *
	 * @param string $html    La etiqueta img que armó WooCommerce.
	 * @param bool   $primera Si es la primera foto que se va a ver.
	 * @return string
	 */
	private static function img_attrs( $html, $primera ) {
		$html = preg_replace( '/\s(?:loading|decoding|fetchpriority)="[^"]*"/', '', $html );

		$attrs = $primera
			? 'loading="eager" decoding="async" fetchpriority="high" '
			: 'loading="lazy" decoding="async" ';

		return preg_replace( '/<img\s/', '<img ' . $attrs, $html, 1 );
	}

	/**
	 * Porcentaje de descuento, si se puede calcular.
	 *
	 * @param WC_Product $product Producto.
	 * @return int
	 */
	private static function discount( $product ) {
		$normal = (float) $product->get_regular_price();
		$ahora  = (float) $product->get_price();

		if ( $normal <= 0 || $ahora <= 0 || $ahora >= $normal ) {
			return 0;
		}

		return (int) round( ( 1 - $ahora / $normal ) * 100 );
	}

	/**
	 * El botón de la tarjeta.
	 *
	 * Es un enlace y no un formulario: la tarjeta vive dentro del formulario de
	 * filtros, y un formulario dentro de otro no es HTML válido.
	 *
	 * @param WC_Product $product Producto.
	 * @param array      $state   Estado de filtros.
	 * @return string
	 */
	private static function button( $product, $state = null ) {
		if ( ! $product->is_purchasable() || ! $product->is_in_stock() || $product->is_type( 'variable' ) ) {
			return '<a class="micat-boton micat-boton-ver" href="' . esc_url( get_permalink( $product->get_id() ) ) . '">' .
				esc_html__( 'Ver producto', 'micatalogo' ) . '</a>';
		}

		$clases = array( 'micat-boton', 'micat-boton-carrito', 'add_to_cart_button' );

		if ( $product->supports( 'ajax_add_to_cart' ) ) {
			$clases[] = 'ajax_add_to_cart';
		}

		// La dirección se arma a partir del estado de los filtros, y no con
		// $product->add_to_cart_url(): ese usa la dirección de la petición, que
		// en un refresco por AJAX es admin-ajax.php, y el botón terminaba
		// apuntando ahí. Saliendo del estado queda igual por los dos caminos —
		// es lo que se compara en las pruebas— y, sin JavaScript, vuelve al
		// catálogo con los mismos filtros puestos.
		$base = MICAT_Query::url( null === $state ? MICAT_Query::defaults() : $state );
		$url  = add_query_arg( 'add-to-cart', $product->get_id(), $base );

		return sprintf(
			'<a class="%1$s" href="%2$s" data-product_id="%3$d" data-quantity="1" rel="nofollow">%4$s</a>',
			esc_attr( implode( ' ', $clases ) ),
			esc_url( $url ),
			(int) $product->get_id(),
			esc_html__( 'Agregar', 'micatalogo' )
		);
	}

	/**
	 * Paginación.
	 *
	 * @param array $state  Estado.
	 * @param array $result Resultado.
	 * @return string
	 */
	private static function pagination( $state, $result ) {
		if ( $result['paginas'] < 2 ) {
			return '';
		}

		$actual = (int) $result['pagina'];
		$total  = (int) $result['paginas'];

		$html  = '<nav class="micat-pag" aria-label="' . esc_attr__( 'Páginas del catálogo', 'micatalogo' ) . '">';
		$html .= self::page_link( $state, max( 1, $actual - 1 ), '‹ ' . __( 'Anterior', 'micatalogo' ), 1 === $actual );

		// Primera, última y una ventana alrededor de la actual: con 59 páginas,
		// pintarlas todas no sirve de nada.
		$mostrar = array( 1, $total, $actual, $actual - 1, $actual + 1 );

		if ( $actual <= 3 ) {
			$mostrar = array_merge( $mostrar, array( 2, 3, 4 ) );
		}

		if ( $actual >= $total - 2 ) {
			$mostrar = array_merge( $mostrar, array( $total - 1, $total - 2, $total - 3 ) );
		}

		$mostrar = array_filter(
			array_unique( $mostrar ),
			function ( $n ) use ( $total ) {
				return $n >= 1 && $n <= $total;
			}
		);
		sort( $mostrar );

		$anterior = 0;

		foreach ( $mostrar as $n ) {
			if ( $anterior && $n > $anterior + 1 ) {
				$html .= '<span class="micat-pag-salto">…</span>';
			}

			$html    .= self::page_link( $state, $n, number_format_i18n( $n ), false, $n === $actual );
			$anterior = $n;
		}

		$html .= self::page_link( $state, min( $total, $actual + 1 ), __( 'Siguiente', 'micatalogo' ) . ' ›', $actual === $total );
		$html .= '</nav>';

		return $html;
	}

	/**
	 * Un enlace de paginación.
	 *
	 * @param array  $state   Estado.
	 * @param int    $pagina  Página.
	 * @param string $label   Texto.
	 * @param bool   $apagado Si está deshabilitado.
	 * @param bool   $actual  Si es la página actual.
	 * @return string
	 */
	private static function page_link( $state, $pagina, $label, $apagado = false, $actual = false ) {
		$clases = array( 'micat-pag-item' );

		if ( $actual ) {
			$clases[] = 'micat-pag-actual';
		}

		if ( $apagado ) {
			return '<span class="' . esc_attr( implode( ' ', $clases ) . ' micat-pag-apagado' ) . '">' .
				esc_html( $label ) . '</span>';
		}

		$nuevo           = $state;
		$nuevo['pagina'] = (int) $pagina;

		return '<a class="' . esc_attr( implode( ' ', $clases ) ) . '" href="' . esc_url( MICAT_Query::url( $nuevo ) ) . '"' .
			' data-micat-pagina="' . esc_attr( $pagina ) . '"' . ( $actual ? ' aria-current="page"' : '' ) . '>' .
			esc_html( $label ) . '</a>';
	}
}
