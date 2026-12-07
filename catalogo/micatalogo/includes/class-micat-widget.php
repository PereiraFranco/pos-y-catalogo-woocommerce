<?php
/**
 * Widget de Elementor.
 *
 * Es una cáscara delgada sobre el shortcode: todo lo que dibuja sale de
 * MICAT_Render, así que el widget y el shortcode no se pueden desincronizar.
 *
 * @package MiCatalogo
 */

defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Typography;
use Elementor\Widget_Base;

/**
 * El catálogo como widget.
 */
class MICAT_Widget extends Widget_Base {

	/**
	 * Nombre interno.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'micatalogo';
	}

	/**
	 * Nombre visible.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Catálogo con filtros', 'micatalogo' );
	}

	/**
	 * Icono.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-products';
	}

	/**
	 * Categoría propia, para no perderlo entre los seis paquetes de addons.
	 *
	 * @return array
	 */
	public function get_categories() {
		return array( 'micatalogo' );
	}

	/**
	 * Palabras con que encontrarlo en el buscador del panel.
	 *
	 * @return array
	 */
	public function get_keywords() {
		return array( 'catalogo', 'productos', 'filtros', 'tienda', 'woocommerce', 'grilla' );
	}

	/**
	 * Estilos que necesita. Elementor los encola por su cuenta.
	 *
	 * @return array
	 */
	public function get_style_depends() {
		return array( 'micatalogo' );
	}

	/**
	 * Scripts que necesita.
	 *
	 * @return array
	 */
	public function get_script_depends() {
		return array( 'micatalogo' );
	}

	/**
	 * El catálogo se arma con los filtros de la dirección, así que no se puede
	 * guardar en la caché de HTML de Elementor.
	 *
	 * @return bool
	 */
	public function is_dynamic_content(): bool {
		return true;
	}

	/**
	 * Las categorías de la tienda, para los selectores.
	 *
	 * @return array slug => nombre.
	 */
	private function category_options() {
		$out = array();

		foreach ( micat_catalog_categories() as $term ) {
			$out[ $term->slug ] = $term->name . ' (' . $term->count . ')';
		}

		return $out;
	}

	/**
	 * Controles.
	 */
	protected function register_controls() {
		$o = MICAT_Settings::all();

		$this->start_controls_section(
			'contenido',
			array( 'label' => __( 'Catálogo', 'micatalogo' ) )
		);

		$this->add_control(
			'titulo',
			array(
				'label'       => __( 'Título', 'micatalogo' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Sin título', 'micatalogo' ),
			)
		);

		$this->add_control(
			'por_pagina',
			array(
				'label'   => __( 'Productos por página', 'micatalogo' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 1,
				'max'     => 96,
				'default' => (int) $o['por_pagina'],
			)
		);

		$this->add_control(
			'orden',
			array(
				'label'   => __( 'Orden inicial', 'micatalogo' ),
				'type'    => Controls_Manager::SELECT,
				'options' => MICAT_Query::sorts(),
				'default' => $o['orden'],
			)
		);

		$this->add_control(
			'incluir',
			array(
				'label'       => __( 'Solo estas categorías', 'micatalogo' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'options'     => $this->category_options(),
				'default'     => array(),
				'description' => __( 'Vacío quiere decir todo el catálogo. Ojo: los productos sin categoría quedan afuera si acotas por categoría.', 'micatalogo' ),
			)
		);

		$this->add_control(
			'excluir',
			array(
				'label'    => __( 'Dejar fuera estas categorías', 'micatalogo' ),
				'type'     => Controls_Manager::SELECT2,
				'multiple' => true,
				'options'  => $this->category_options(),
				'default'  => array(),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'filtros',
			array( 'label' => __( 'Filtros', 'micatalogo' ) )
		);

		$this->add_control(
			'posicion',
			array(
				'label'   => __( 'Dónde van', 'micatalogo' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'izquierda' => __( 'A la izquierda', 'micatalogo' ),
					'arriba'    => __( 'Arriba, en una fila', 'micatalogo' ),
					'cajon'     => __( 'Escondidos en un cajón', 'micatalogo' ),
				),
				'default' => $o['posicion'],
				'description' => __( 'En el teléfono siempre van en un cajón.', 'micatalogo' ),
			)
		);

		$visibles = array(
			'mostrar_buscar' => __( 'Buscador por nombre', 'micatalogo' ),
			'mostrar_cat'    => __( 'Categoría', 'micatalogo' ),
			'mostrar_precio' => __( 'Precio', 'micatalogo' ),
			'mostrar_stock'  => __( 'Disponibilidad', 'micatalogo' ),
			'mostrar_oferta' => __( 'En oferta', 'micatalogo' ),
			'mostrar_orden'  => __( 'Selector de orden', 'micatalogo' ),
		);

		foreach ( $visibles as $clave => $label ) {
			$this->add_control(
				$clave,
				array(
					'label'        => $label,
					'type'         => Controls_Manager::SWITCHER,
					'label_on'     => __( 'Sí', 'micatalogo' ),
					'label_off'    => __( 'No', 'micatalogo' ),
					'return_value' => 'yes',
					'default'      => $o[ $clave ] ? 'yes' : '',
				)
			);
		}

		$this->end_controls_section();

		$this->start_controls_section(
			'grilla',
			array( 'label' => __( 'Grilla', 'micatalogo' ) )
		);

		$this->add_responsive_control(
			'columnas',
			array(
				'label'           => __( 'Columnas', 'micatalogo' ),
				'type'            => Controls_Manager::NUMBER,
				'min'             => 1,
				'max'             => 6,
				'default'         => (int) $o['columnas'],
				'tablet_default'  => (int) $o['columnas_tab'],
				'mobile_default'  => (int) $o['columnas_cel'],
			)
		);

		$this->add_responsive_control(
			'gap',
			array(
				'label'      => __( 'Separación', 'micatalogo' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 60 ) ),
				'selectors'  => array(
					'{{WRAPPER}} .micat' => '--micat-gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'boton_carrito',
			array(
				'label'        => __( 'Botón de agregar al carrito', 'micatalogo' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => $o['boton_carrito'] ? 'yes' : '',
			)
		);

		$this->add_control(
			'ocultar_agotados',
			array(
				'label'        => __( 'Esconder los agotados', 'micatalogo' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => $o['ocultar_agotados'] ? 'yes' : '',
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'estilo_general',
			array(
				'label' => __( 'Colores', 'micatalogo' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'color',
			array(
				'label'     => __( 'Color principal', 'micatalogo' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => $o['color'],
				'selectors' => array(
					'{{WRAPPER}} .micat' => '--micat-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'fondo_tarjeta',
			array(
				'label'     => __( 'Fondo de la tarjeta', 'micatalogo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .micat' => '--micat-card-bg: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'color_texto',
			array(
				'label'     => __( 'Color del nombre', 'micatalogo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .micat' => '--micat-texto: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'color_precio',
			array(
				'label'     => __( 'Color del precio', 'micatalogo' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .micat' => '--micat-precio: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'estilo_tarjeta',
			array(
				'label' => __( 'Tarjeta', 'micatalogo' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'borde_tarjeta',
				'selector' => '{{WRAPPER}} .micat-card',
			)
		);

		$this->add_responsive_control(
			'radio_tarjeta',
			array(
				'label'      => __( 'Esquinas redondeadas', 'micatalogo' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors'  => array(
					'{{WRAPPER}} .micat' => '--micat-card-radio: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'sombra_tarjeta',
				'selector' => '{{WRAPPER}} .micat-card',
			)
		);

		$this->add_control(
			'proporcion_foto',
			array(
				'label'   => __( 'Proporción de la foto', 'micatalogo' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'1'     => __( 'Cuadrada', 'micatalogo' ),
					'0.75'  => __( 'Vertical (3:4)', 'micatalogo' ),
					'1.333' => __( 'Horizontal (4:3)', 'micatalogo' ),
				),
				'default' => '1',
				'selectors' => array(
					'{{WRAPPER}} .micat' => '--micat-foto-prop: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'tipo_titulo',
				'label'    => __( 'Tipografía del nombre', 'micatalogo' ),
				'selector' => '{{WRAPPER}} .micat-card-titulo',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'tipo_precio',
				'label'    => __( 'Tipografía del precio', 'micatalogo' ),
				'selector' => '{{WRAPPER}} .micat-card-precio',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Dibuja.
	 */
	protected function render() {
		$s = $this->get_settings_for_display();

		$args = array(
			'id'               => 'micat-el-' . $this->get_id(),
			'titulo'           => isset( $s['titulo'] ) ? $s['titulo'] : '',
			// El 96 del control solo existe en el editor: lo guardado puede
			// traer cualquier número.
			'por_pagina'       => min( 96, max( 1, (int) $s['por_pagina'] ) ),
			'orden'            => isset( MICAT_Query::sorts()[ $s['orden'] ] ) ? $s['orden'] : 'relevancia',
			'posicion'         => in_array( $s['posicion'], array( 'izquierda', 'arriba', 'cajon' ), true ) ? $s['posicion'] : 'izquierda',
			'columnas'         => $this->columns( $s, '' ),
			'columnas_tab'     => $this->columns( $s, '_tablet' ),
			'columnas_cel'     => $this->columns( $s, '_mobile' ),
			'boton_carrito'    => 'yes' === $s['boton_carrito'] ? 1 : 0,
			'ocultar_agotados' => 'yes' === $s['ocultar_agotados'] ? 1 : 0,
			'incluir'          => $this->slugs( $s['incluir'] ),
			'excluir'          => $this->slugs( $s['excluir'] ),
		);

		foreach ( array( 'mostrar_buscar', 'mostrar_cat', 'mostrar_precio', 'mostrar_stock', 'mostrar_oferta', 'mostrar_orden' ) as $clave ) {
			$args[ $clave ] = 'yes' === $s[ $clave ] ? 1 : 0;
		}

		// El color lo pone Elementor como variable CSS en el envoltorio, así que
		// acá no se repite: si no, el style en línea le gana a los controles.
		$args['color'] = MICAT_Settings::get( 'color' );

		$state = MICAT_Query::parse( $_GET, $args['orden'] ); // phpcs:ignore WordPress.Security.NonceVerification

		echo MICAT_Render::catalog( $state, $args ); // phpcs:ignore WordPress.Security.EscapingOutput
	}

	/**
	 * Columnas de un dispositivo, cayendo al de escritorio si está vacío.
	 *
	 * @param array  $s         Ajustes.
	 * @param string $sufijo    '', '_tablet' o '_mobile'.
	 * @return int
	 */
	private function columns( $s, $sufijo ) {
		$clave = 'columnas' . $sufijo;

		if ( isset( $s[ $clave ] ) && '' !== $s[ $clave ] ) {
			return min( 6, max( 1, (int) $s[ $clave ] ) );
		}

		return min( 6, max( 1, (int) $s['columnas'] ) );
	}

	/**
	 * Slugs limpios de un SELECT2.
	 *
	 * @param mixed $valor Valor del control.
	 * @return array
	 */
	private function slugs( $valor ) {
		$out = array();

		foreach ( (array) $valor as $slug ) {
			$slug = sanitize_title( $slug );

			if ( '' !== $slug ) {
				$out[] = $slug;
			}
		}

		return array_values( array_unique( $out ) );
	}
}
