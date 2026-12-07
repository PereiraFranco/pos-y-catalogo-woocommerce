<?php
/**
 * Panel de administración.
 *
 * @package MiCatalogo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Menú, guardado y vistas del panel.
 */
class MICAT_Admin {

	const CAP = 'manage_woocommerce';

	/**
	 * Los mínimos que ofrece la pantalla de las categorías que faltan.
	 *
	 * Vive acá y no en la vista porque el saneado tiene que caer en uno de
	 * estos: un valor fuera de la lista deja el selector sin ninguna opción
	 * marcada y el próximo «Aplicar» cambia el filtro sin que nadie lo toque.
	 */
	const MINIMOS = array( 3, 5, 10, 20 );

	/**
	 * Avisos a mostrar arriba de la página.
	 *
	 * @var array
	 */
	private $avisos = array();

	/**
	 * Engancha.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_notices', array( $this, 'aviso_solo_lectura' ) );
	}

	/**
	 * La capacidad para ver el panel del catálogo.
	 *
	 * Filtrable para poder darle el panel a un rol que no tiene
	 * `manage_woocommerce` (que abriría todo WooCommerce), como el visitante de
	 * la demo pública.
	 *
	 * @return string
	 */
	public static function cap() {
		return (string) apply_filters( 'micat_capacidad', self::CAP );
	}

	/**
	 * ¿El usuario puede mirar el panel pero no escribir?
	 *
	 * Ver y guardar son cosas distintas: en la demo pública cualquiera puede
	 * mirar lo que propone el categorizador, pero crear categorías o
	 * reasignar productos cambiaría la tienda pública para todos, sin
	 * deshacer. Apagado de fábrica.
	 *
	 * @param int $user_id Usuario (0 = el actual).
	 * @return bool
	 */
	public static function solo_lectura( $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();

		return (bool) apply_filters( 'micat_solo_lectura', false, $user_id );
	}

	/**
	 * Aviso arriba de las pantallas del catálogo en modo solo lectura.
	 */
	public function aviso_solo_lectura() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$pagina = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( 0 !== strpos( $pagina, 'micatalogo' ) || ! self::solo_lectura() ) {
			return;
		}

		printf(
			'<div class="notice notice-info"><p>%s</p></div>',
			esc_html__( 'Modo de solo lectura: puedes ver todo lo que propone el categorizador y medir qué tan bien adivina, pero los cambios no se guardan.', 'micatalogo' )
		);
	}

	/**
	 * Menú propio.
	 */
	public function menu() {
		add_menu_page(
			__( 'Catálogo', 'micatalogo' ),
			__( 'Catálogo', 'micatalogo' ),
			self::cap(),
			'micatalogo',
			array( $this, 'page_settings' ),
			'dashicons-grid-view',
			57
		);

		add_submenu_page(
			'micatalogo',
			__( 'Ajustes del catálogo', 'micatalogo' ),
			__( 'Ajustes', 'micatalogo' ),
			self::cap(),
			'micatalogo',
			array( $this, 'page_settings' )
		);

		// Solo para quien ve el menú: el conteo pide una sugerencia por cada
		// producto sin categoría, y `admin_menu` corre en cada pantalla del
		// panel para cualquier usuario con sesión.
		$pendientes = current_user_can( self::cap() ) ? MICAT_Classifier::pending_count() : 0;

		// Antes que «Categorizar», porque es el orden en que conviene usarlas:
		// crear las categorías que faltan se lleva sus productos y encima le
		// enseña al categorizador.
		add_submenu_page(
			'micatalogo',
			__( 'Categorías que parecen faltar', 'micatalogo' ),
			__( 'Categorías que faltan', 'micatalogo' ),
			self::cap(),
			'micatalogo-categorias',
			array( $this, 'page_categories' )
		);

		// Dos pantallas y no una: ponerle la primera categoría a un producto que
		// no tiene ninguna y sumarle una más a uno que ya tiene son dos trabajos
		// distintos. El primero reemplaza —se lleva el "Sin categorizar"— y el
		// segundo agrega sin tocar lo que ya está.
		add_submenu_page(
			'micatalogo',
			__( 'Productos sin categoría', 'micatalogo' ),
			$pendientes
				? sprintf(
					/* translators: %s: cuántos productos faltan */
					__( 'Sin categoría %s', 'micatalogo' ),
					'<span class="awaiting-mod">' . number_format_i18n( $pendientes ) . '</span>'
				)
				: __( 'Sin categoría', 'micatalogo' ),
			self::cap(),
			'micatalogo-clasificar',
			array( $this, 'page_classify' )
		);

		add_submenu_page(
			'micatalogo',
			__( 'Sumar categorías a los que ya tienen', 'micatalogo' ),
			__( 'Sumar categorías', 'micatalogo' ),
			self::cap(),
			'micatalogo-extras',
			array( $this, 'page_extras' )
		);
	}

	/**
	 * Las casillas de todas las categorías para un producto.
	 *
	 * Todas, y no un par de desplegables: un producto puede estar en cuantas
	 * corresponda, y con desplegables hay que decidir de antemano cuántos se
	 * ofrecen. Las que el categorizador propondría van primero, con su
	 * porcentaje, pero ninguna viene marcada.
	 *
	 * Lo usan las dos pantallas de categorizar, así que vive acá en vez de
	 * copiado en las dos vistas.
	 *
	 * @param int   $id         Producto.
	 * @param array $categorias Términos de product_cat.
	 * @param array $ranking    Candidatas con su confianza.
	 * @param array $excluir    Términos que no son opción (los que ya tiene).
	 */
	public static function cat_boxes( $id, $categorias, $ranking, $excluir = array() ) {
		$conf = array();

		foreach ( (array) $ranking as $cand ) {
			$conf[ (int) $cand['term'] ] = (float) $cand['confianza'];
		}

		$sugeridas = array();
		$resto     = array();

		foreach ( $categorias as $term ) {
			if ( in_array( (int) $term->term_id, array_map( 'intval', (array) $excluir ), true ) ) {
				continue;
			}

			if ( isset( $conf[ (int) $term->term_id ] ) ) {
				$sugeridas[] = $term;
			} else {
				$resto[] = $term;
			}
		}

		usort(
			$sugeridas,
			function ( $a, $b ) use ( $conf ) {
				return $conf[ (int) $b->term_id ] <=> $conf[ (int) $a->term_id ];
			}
		);

		echo '<div class="micat-cats">';

		foreach ( $sugeridas as $term ) {
			printf(
				'<label class="micat-cat micat-sug"><input type="checkbox" name="cats[%1$d][]" value="%2$d" data-sug="1"> %3$s <span class="micat-pct">%4$s%%</span></label>',
				(int) $id,
				(int) $term->term_id,
				esc_html( $term->name ),
				esc_html( (string) round( $conf[ (int) $term->term_id ] * 100 ) )
			);
		}

		if ( $sugeridas && $resto ) {
			echo '<span class="micat-corte"></span>';
		}

		foreach ( $resto as $term ) {
			printf(
				'<label class="micat-cat"><input type="checkbox" name="cats[%1$d][]" value="%2$d"> %3$s</label>',
				(int) $id,
				(int) $term->term_id,
				esc_html( $term->name )
			);
		}

		echo '</div>';
	}

	/**
	 * Estilos del panel.
	 *
	 * @param string $hook Página actual.
	 */
	public function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'micatalogo' ) ) {
			return;
		}

		wp_enqueue_style( 'micatalogo-admin', MICAT_URL . 'assets/css/admin.css', array(), MICAT_VERSION );
		// El bloque de «marcar las sugeridas» estaba duplicado byte a byte en
		// las dos vistas que lo usan.
		wp_enqueue_script( 'micatalogo-admin', MICAT_URL . 'assets/js/admin.js', array(), MICAT_VERSION, true );
	}

	/**
	 * Procesa los formularios.
	 */
	public function handle() {
		if ( ! isset( $_POST['micat_accion'] ) || ! current_user_can( self::cap() ) ) {
			return;
		}

		$accion = sanitize_key( wp_unslash( $_POST['micat_accion'] ) );

		check_admin_referer( 'micat_' . $accion );

		if ( self::solo_lectura() ) {
			// Medir no escribe nada del catálogo (solo un transient con el
			// resultado), pero recorre todo el modelo: una vez por minuto.
			$clave = 'micat_medir_' . get_current_user_id();

			if ( 'medir' !== $accion || get_transient( $clave ) ) {
				$this->redirect( 'medir' === $accion ? 'micatalogo-clasificar' : 'micatalogo', array( 'solo_lectura' => 1 ) );
			}

			set_transient( $clave, 1, MINUTE_IN_SECONDS );
		}

		if ( 'ajustes' === $accion ) {
			MICAT_Settings::save( wp_unslash( $_POST ) );

			$this->redirect( 'micatalogo', array( 'guardado' => 1 ) );
		}

		// Las dos pantallas guardan igual: un producto puede llevar cuantas
		// categorías se le marquen. La diferencia es que «sumar» agrega a las que
		// ya tiene y «clasificar» reemplaza, para sacar el "Sin categorizar".
		if ( 'clasificar' === $accion || 'sumar' === $accion ) {
			$sumar = 'sumar' === $accion;
			$mapa  = array();

			// Solo lo marcado. Sin marcas no se toca nada: el categorizador
			// propone, no decide.
			foreach ( (array) ( isset( $_POST['cats'] ) ? wp_unslash( $_POST['cats'] ) : array() ) as $id => $terms ) {
				$id = absint( $id );

				if ( ! $id ) {
					continue;
				}

				$terms = array_filter( array_map( 'absint', (array) $terms ) );

				if ( $terms ) {
					$mapa[ $id ] = $terms;
				}
			}

			$r = MICAT_Classifier::apply( $mapa, $sumar );

			$this->redirect(
				$sumar ? 'micatalogo-extras' : 'micatalogo-clasificar',
				array(
					'aplicados' => $r['ok'],
					'fallidos'  => count( $r['errores'] ),
					// Los que ya tenían categoría al momento de guardar: no se
					// tocaron, y hay que decirlo, o el dueño cree que se guardó
					// algo que no se guardó.
					'salteados' => $r['salteados'],
					// Se vuelve con los filtros que estaban puestos: perderlos en
					// cada guardado obliga a rearmarlos cincuenta veces.
					'min'       => isset( $_POST['min'] ) ? absint( wp_unslash( $_POST['min'] ) ) : 0,
					'buscar'    => isset( $_POST['buscar'] ) ? sanitize_text_field( wp_unslash( $_POST['buscar'] ) ) : '',
				)
			);
		}

		if ( 'crear_categorias' === $accion ) {
			$creadas   = 0;
			$asignados = 0;

			foreach ( (array) ( isset( $_POST['crear'] ) ? wp_unslash( $_POST['crear'] ) : array() ) as $palabra ) {
				$palabra = sanitize_text_field( $palabra );
				$nombre  = isset( $_POST['nombre_nueva'][ $palabra ] )
					? sanitize_text_field( wp_unslash( $_POST['nombre_nueva'][ $palabra ] ) )
					: '';

				$r = MICAT_Classifier::create_category( $nombre, $palabra );

				if ( $r['term'] ) {
					$creadas ++;
					$asignados += $r['asignados'];
				}
			}

			$this->redirect(
				'micatalogo-categorias',
				array(
					'creadas'   => $creadas,
					'asignados' => $asignados,
					'minimo'    => isset( $_POST['minimo'] ) ? absint( wp_unslash( $_POST['minimo'] ) ) : 5,
				)
			);
		}

		if ( 'medir' === $accion ) {
			set_transient( 'micat_medicion', MICAT_Classifier::holdout(), 10 * MINUTE_IN_SECONDS );

			$this->redirect( 'micatalogo-clasificar', array( 'medido' => 1 ) );
		}
	}

	/**
	 * Vuelve a la página con el resultado en la dirección.
	 *
	 * Se arma con add_query_arg y no con wp_nonce_url: ese escapa el & como
	 * &#038; y la dirección deja de servir.
	 *
	 * @param string $slug Página.
	 * @param array  $args Parámetros.
	 */
	private function redirect( $slug, $args ) {
		$url = add_query_arg(
			array_merge( array( 'page' => $slug ), $args ),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Página de ajustes.
	 */
	public function page_settings() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'No tienes permiso para ver esto.', 'micatalogo' ) );
		}

		$o          = MICAT_Settings::all();
		$pendientes = MICAT_Classifier::pending_count();

		require MICAT_PATH . 'admin/views/ajustes.php';
	}

	/**
	 * Página de las categorías que parecen faltar.
	 */
	public function page_categories() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'No tienes permiso para ver esto.', 'micatalogo' ) );
		}

		// A uno de los valores que ofrece el selector, no a un rango: con
		// cualquier otro no quedaba marcada ninguna opción y el próximo
		// «Aplicar» cambiaba el filtro solo.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$pedido = isset( $_GET['minimo'] ) ? (int) $_GET['minimo'] : 5;
		$minimo = in_array( $pedido, self::MINIMOS, true ) ? $pedido : 5;

		$faltan     = MICAT_Classifier::missing_categories( $minimo );
		$faltantes  = $faltan['lista'];
		$candidatas = $faltan['total'];
		$pendientes = MICAT_Classifier::pending_count();

		require MICAT_PATH . 'admin/views/categorias.php';
	}

	/**
	 * Página del categorizador.
	 */
	public function page_classify() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'No tienes permiso para ver esto.', 'micatalogo' ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		// Por omisión se muestran las que la medición da por buenas: bajo el 30%
		// el acierto se cae a la mitad, así que ese montón se mira aparte.
		$min    = isset( $_GET['min'] ) ? max( 0, min( 100, (int) $_GET['min'] ) ) : 30;
		$buscar = isset( $_GET['buscar'] ) ? sanitize_text_field( wp_unslash( $_GET['buscar'] ) ) : '';
		$pagina = isset( $_GET['pagina'] ) ? max( 1, (int) $_GET['pagina'] ) : 1;
		// phpcs:enable

		$datos = MICAT_Classifier::pending(
			array(
				'pagina'        => $pagina,
				'por_pagina'    => 50,
				'min_confianza' => $min,
				'buscar'        => $buscar,
			)
		);

		// Con las vacías incluidas: una categoría recién creada a mano tiene que
		// aparecer acá aunque todavía no tenga ningún producto.
		$categorias = micat_catalog_categories( array( 'vacias' => true ) );
		$medicion   = get_transient( 'micat_medicion' );

		require MICAT_PATH . 'admin/views/clasificar.php';
	}

	/**
	 * Página para sumarles categorías a los que ya tienen alguna.
	 */
	public function page_extras() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'No tienes permiso para ver esto.', 'micatalogo' ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		// Más bajo que en la otra pantalla a propósito: acá la categoría que se
		// lleva el puntaje es una que el producto ya tiene, y queda descartada,
		// así que lo que sobra arranca más abajo.
		$min    = isset( $_GET['min'] ) ? max( 0, min( 100, (int) $_GET['min'] ) ) : 10;
		$buscar = isset( $_GET['buscar'] ) ? sanitize_text_field( wp_unslash( $_GET['buscar'] ) ) : '';
		$pagina = isset( $_GET['pagina'] ) ? max( 1, (int) $_GET['pagina'] ) : 1;
		// phpcs:enable

		$datos = MICAT_Classifier::extras(
			array(
				'pagina'        => $pagina,
				'por_pagina'    => 50,
				'min_confianza' => $min,
				'buscar'        => $buscar,
			)
		);

		// Con las vacías incluidas: una categoría recién creada a mano tiene que
		// aparecer acá aunque todavía no tenga ningún producto.
		$categorias = micat_catalog_categories( array( 'vacias' => true ) );

		require MICAT_PATH . 'admin/views/extras.php';
	}
}
