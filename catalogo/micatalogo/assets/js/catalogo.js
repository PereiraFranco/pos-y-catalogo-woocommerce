/**
 * Catálogo con filtros: filtra sin recargar la página.
 *
 * Sin jQuery, igual que el POS. El HTML lo arma PHP (MICAT_Render) tanto en la
 * primera carga como en cada refresco, así que acá no hay plantillas: solo se
 * reemplazan dos trozos y se actualiza la dirección.
 */
( function () {
	'use strict';

	var CLAVES = [ 'q', 'cat', 'min', 'max', 'stock', 'oferta', 'orden', 'pagina' ];

	/**
	 * Un catálogo de la página.
	 *
	 * @param {HTMLElement} root Envoltorio .micat.
	 */
	function Catalogo( root ) {
		this.root = root;
		this.form = root.querySelector( '.micat-form' );

		if ( ! this.form ) {
			return;
		}

		try {
			this.config = JSON.parse( root.getAttribute( 'data-micat' ) || '{}' );
		} catch ( e ) {
			this.config = {};
		}

		if ( ! this.config.ajax || ! this.config.nonce ) {
			return;
		}

		this.panel = root.querySelector( '[data-micat-panel]' );
		this.main = root.querySelector( '[data-micat-main]' );
		this.peticion = null;
		this.espera = null;
		this.base = this.config.url || window.location.href;

		this.escuchar();
		root.classList.add( 'micat-js' );

		// La entrada actual del historial queda marcada como nuestra. Sin esto,
		// el primer Atrás volvía a la dirección sin filtros pero la grilla se
		// quedaba filtrada: popstate llegaba sin estado y el manejador lo
		// descartaba por no reconocerlo.
		try {
			window.history.replaceState( { micat: this.config.id }, '', window.location.href );
		} catch ( e ) {}
	}

	/**
	 * Engancha los eventos. Todo por delegación: el panel y los resultados se
	 * reemplazan enteros en cada refresco, así que escuchar en los nodos de
	 * adentro dejaría de funcionar al segundo filtro.
	 */
	Catalogo.prototype.escuchar = function () {
		var self = this;

		// Con JavaScript andando el envío normal del formulario no corresponde.
		this.form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			self.pedir( 1 );
		} );

		this.root.addEventListener( 'change', function ( e ) {
			var t = e.target;

			if ( t.matches( '[data-micat-precio]' ) ) {
				self.tramo( t );
				self.pedir( 1 );
				return;
			}

			if ( t.matches( '[data-micat-filtro], [data-micat-orden]' ) ) {
				self.pedir( 1 );
			}
		} );

		// El texto y los montos esperan un rato: refrescar en cada tecla manda
		// una consulta por letra.
		this.root.addEventListener( 'input', function ( e ) {
			var t = e.target;

			if ( t.matches( '[data-micat-q]' ) ) {
				self.mostrarLimpiarQ( '' !== t.value );
				self.rebote( 350 );
				return;
			}

			if ( t.matches( '[data-micat-min], [data-micat-max]' ) ) {
				self.sacarTramo();
				self.rebote( 500 );
			}
		} );

		this.root.addEventListener( 'click', function ( e ) {
			var limpiar = e.target.closest( '[data-micat-limpiar]' );

			if ( limpiar ) {
				e.preventDefault();
				self.limpiar();
				return;
			}

			var limpiarQ = e.target.closest( '[data-micat-limpiar-q]' );

			if ( limpiarQ ) {
				e.preventDefault();
				var campo = self.root.querySelector( '[data-micat-q]' );

				if ( campo ) {
					campo.value = '';
					self.mostrarLimpiarQ( false );
					self.pedir( 1 );
				}

				return;
			}

			var chip = e.target.closest( '[data-micat-chip]' );

			if ( chip ) {
				e.preventDefault();
				self.quitar( chip.getAttribute( 'data-micat-chip' ) );
				return;
			}

			var pagina = e.target.closest( '[data-micat-pagina]' );

			if ( pagina ) {
				e.preventDefault();
				self.pedir( parseInt( pagina.getAttribute( 'data-micat-pagina' ), 10 ) || 1, true );
				return;
			}

			if ( e.target.closest( '[data-micat-abrir]' ) ) {
				e.preventDefault();
				self.cajon( true );
				return;
			}

			// Cerrar: el botón, o el fondo oscuro fuera del panel.
			if ( e.target.closest( '[data-micat-cerrar]' ) ||
				( e.target.matches( '[data-micat-wrap]' ) && self.root.classList.contains( 'micat-abierto' ) ) ) {
				e.preventDefault();
				self.cajon( false );
			}
		} );

		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && self.root.classList.contains( 'micat-abierto' ) ) {
				self.cajon( false );
			}
		} );

		// El botón Atrás del navegador tiene que deshacer el último filtro.
		window.addEventListener( 'popstate', function ( e ) {
			if ( ! e.state || e.state.micat !== self.config.id ) {
				return;
			}

			self.desdeUrl( window.location.href );
			self.pedir( null, false, true );
		} );
	};

	/**
	 * Al elegir un tramo, llena los montos; al borrarlos, destilda el tramo.
	 *
	 * @param {HTMLElement} radio Opción elegida.
	 */
	Catalogo.prototype.tramo = function ( radio ) {
		var min = this.root.querySelector( '[data-micat-min]' );
		var max = this.root.querySelector( '[data-micat-max]' );
		var dmin = radio.getAttribute( 'data-min' );
		var dmax = radio.getAttribute( 'data-max' );

		if ( min ) {
			min.value = dmin && '0' !== dmin ? dmin : '';
		}

		if ( max ) {
			max.value = dmax && '0' !== dmax ? dmax : '';
		}
	};

	/**
	 * Destilda el tramo de precio cuando se escribe un monto a mano.
	 */
	Catalogo.prototype.sacarTramo = function () {
		var vacio = this.root.querySelector( '[data-micat-precio][value=""]' );

		if ( vacio ) {
			vacio.checked = true;
		}
	};

	/**
	 * Muestra u oculta la cruz del buscador.
	 *
	 * @param {boolean} ver Si se muestra.
	 */
	Catalogo.prototype.mostrarLimpiarQ = function ( ver ) {
		var b = this.root.querySelector( '[data-micat-limpiar-q]' );

		if ( b ) {
			b.hidden = ! ver;
		}
	};

	/**
	 * Espera antes de pedir, y cancela la espera anterior.
	 *
	 * @param {number} ms Milisegundos.
	 */
	Catalogo.prototype.rebote = function ( ms ) {
		var self = this;

		window.clearTimeout( this.espera );
		this.espera = window.setTimeout( function () {
			self.pedir( 1 );
		}, ms );
	};

	/**
	 * El estado de filtros leído del formulario.
	 *
	 * @return {Object} Estado.
	 */
	Catalogo.prototype.estado = function () {
		var r = this.root;
		var cats = [];

		r.querySelectorAll( 'input[name="cat[]"]:checked' ).forEach( function ( c ) {
			cats.push( c.value );
		} );

		var stock = r.querySelector( 'input[name="stock"]:checked' );
		var oferta = r.querySelector( 'input[name="oferta"]' );
		var q = r.querySelector( '[data-micat-q]' );
		var min = r.querySelector( '[data-micat-min]' );
		var max = r.querySelector( '[data-micat-max]' );
		var orden = r.querySelector( '[data-micat-orden]' );

		return {
			q: q ? q.value : '',
			cat: cats.join( ',' ),
			min: min ? min.value : '',
			max: max ? max.value : '',
			stock: stock ? stock.value : '',
			oferta: oferta && oferta.checked ? 1 : 0,
			orden: orden ? orden.value : ( this.config.args && this.config.args.orden ) || '',
			pagina: 1
		};
	};

	/**
	 * Vuelca un estado en los campos del formulario.
	 *
	 * Se usa con el botón Atrás: la dirección es la fuente de verdad, y los
	 * campos tienen que reflejarla antes de pedir.
	 *
	 * @param {string} url Dirección.
	 */
	Catalogo.prototype.desdeUrl = function ( url ) {
		var p;

		try {
			p = new URL( url, window.location.origin ).searchParams;
		} catch ( e ) {
			return;
		}

		var r = this.root;
		var q = r.querySelector( '[data-micat-q]' );

		if ( q ) {
			q.value = p.get( 'q' ) || '';
			this.mostrarLimpiarQ( '' !== q.value );
		}

		var cats = ( p.get( 'cat' ) || '' ).split( ',' ).filter( Boolean );

		r.querySelectorAll( 'input[name="cat[]"]' ).forEach( function ( c ) {
			c.checked = cats.indexOf( c.value ) !== -1;
		} );

		[ [ 'min', '[data-micat-min]' ], [ 'max', '[data-micat-max]' ] ].forEach( function ( par ) {
			var campo = r.querySelector( par[ 1 ] );

			if ( campo ) {
				campo.value = p.get( par[ 0 ] ) || '';
			}
		} );

		var stock = p.get( 'stock' ) || '';

		r.querySelectorAll( 'input[name="stock"]' ).forEach( function ( c ) {
			c.checked = c.value === stock;
		} );

		var oferta = r.querySelector( 'input[name="oferta"]' );

		if ( oferta ) {
			oferta.checked = '1' === p.get( 'oferta' );
		}

		var orden = r.querySelector( '[data-micat-orden]' );

		if ( orden && p.get( 'orden' ) ) {
			orden.value = p.get( 'orden' );
		}

		this.pagina = parseInt( p.get( 'pagina' ), 10 ) || 1;
	};

	/**
	 * Borra todos los filtros.
	 */
	Catalogo.prototype.limpiar = function () {
		var r = this.root;

		r.querySelectorAll( 'input[name="cat[]"], input[name="oferta"]' ).forEach( function ( c ) {
			c.checked = false;
		} );

		r.querySelectorAll( 'input[name="stock"][value=""], [data-micat-precio][value=""]' ).forEach( function ( c ) {
			c.checked = true;
		} );

		[ '[data-micat-q]', '[data-micat-min]', '[data-micat-max]' ].forEach( function ( sel ) {
			var campo = r.querySelector( sel );

			if ( campo ) {
				campo.value = '';
			}
		} );

		this.mostrarLimpiarQ( false );
		this.cajon( false );
		this.pedir( 1 );
	};

	/**
	 * Quita un filtro suelto, el de una ficha.
	 *
	 * @param {string} json Lo que pide quitar la ficha.
	 */
	Catalogo.prototype.quitar = function ( json ) {
		var quita;

		try {
			quita = JSON.parse( json );
		} catch ( e ) {
			return;
		}

		var r = this.root;

		Object.keys( quita ).forEach( function ( clave ) {
			if ( 'cat' === clave ) {
				var casilla = r.querySelector( 'input[name="cat[]"][value="' + CSS.escape( quita[ clave ] ) + '"]' );

				if ( casilla ) {
					casilla.checked = false;
				}

				return;
			}

			if ( 'oferta' === clave ) {
				var oferta = r.querySelector( 'input[name="oferta"]' );

				if ( oferta ) {
					oferta.checked = false;
				}

				return;
			}

			if ( 'stock' === clave ) {
				var todos = r.querySelector( 'input[name="stock"][value=""]' );

				if ( todos ) {
					todos.checked = true;
				}

				return;
			}

			if ( 'min' === clave || 'max' === clave ) {
				var campo = r.querySelector( '[data-micat-' + clave + ']' );

				if ( campo ) {
					campo.value = '';
				}

				var vacio = r.querySelector( '[data-micat-precio][value=""]' );

				if ( vacio ) {
					vacio.checked = true;
				}

				return;
			}

			if ( 'q' === clave ) {
				var q = r.querySelector( '[data-micat-q]' );

				if ( q ) {
					q.value = '';
				}
			}
		} );

		var campoQ = r.querySelector( '[data-micat-q]' );

		this.mostrarLimpiarQ( !! ( campoQ && campoQ.value ) );
		this.pedir( 1 );
	};

	/**
	 * Abre o cierra el cajón de filtros del teléfono.
	 *
	 * @param {boolean} abrir Si se abre.
	 */
	Catalogo.prototype.cajon = function ( abrir ) {
		this.root.classList.toggle( 'micat-abierto', !! abrir );

		var boton = this.root.querySelector( '[data-micat-abrir]' );

		if ( boton ) {
			boton.setAttribute( 'aria-expanded', abrir ? 'true' : 'false' );
		}

		// Con el cajón abierto, el fondo no se tiene que poder desplazar.
		document.body.style.overflow = abrir ? 'hidden' : '';
	};

	/**
	 * Pide los resultados y reemplaza el panel y la grilla.
	 *
	 * @param {number}  pagina    Página; null deja la que haya.
	 * @param {boolean} subir     Si se sube la vista al catálogo.
	 * @param {boolean} sin_push  Si no hay que tocar el historial (viene de Atrás).
	 */
	Catalogo.prototype.pedir = function ( pagina, subir, sin_push ) {
		var self = this;
		var estado = this.estado();

		estado.pagina = pagina || this.pagina || 1;
		this.pagina = estado.pagina;

		window.clearTimeout( this.espera );

		// Una respuesta vieja que llega tarde no tiene que pisar a la nueva.
		if ( this.peticion ) {
			this.peticion.abort();
		}

		var cuerpo = new URLSearchParams();

		cuerpo.set( 'action', 'micat_filter' );
		cuerpo.set( 'nonce', this.config.nonce );
		cuerpo.set( 'args', JSON.stringify( this.config.args || {} ) );
		cuerpo.set( 'url', this.base );

		CLAVES.forEach( function ( clave ) {
			cuerpo.set( 'estado[' + clave + ']', estado[ clave ] );
		} );

		this.cargando( true );

		var control = new AbortController();
		this.peticion = control;

		window.fetch( this.config.ajax, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: cuerpo.toString(),
			signal: control.signal
		} )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( r ) {
				if ( ! r || ! r.success || ! r.data ) {
					throw new Error( 'respuesta inesperada' );
				}

				self.peticion = null;
				self.pintar( r.data, subir, sin_push );
			} )
			.catch( function ( err ) {
				if ( err && 'AbortError' === err.name ) {
					return;
				}

				self.peticion = null;
				self.cargando( false );
				// Si el filtrado por AJAX falla, se recarga con los filtros en la
				// dirección: es más lento, pero el catálogo no queda colgado.
				window.location.href = self.urlDe( estado );
			} );
	};

	/**
	 * Mete en la página lo que vino.
	 *
	 * @param {Object}  datos    Respuesta.
	 * @param {boolean} subir    Si se sube la vista.
	 * @param {boolean} sin_push Si no hay que tocar el historial.
	 */
	Catalogo.prototype.pintar = function ( datos, subir, sin_push ) {
		if ( this.panel && datos.panel ) {
			this.panel.innerHTML = datos.panel;
		}

		if ( this.main && datos.main ) {
			this.main.innerHTML = datos.main;
		}

		this.cargando( false );
		this.pagina = datos.pagina || 1;

		// La dirección nueva pasa a ser la base: así los enlaces que arma PHP en
		// el próximo refresco (agregar al carrito, paginación) salen con los
		// filtros que están puestos ahora.
		if ( datos.url ) {
			this.base = datos.url;
		}

		var n = this.root.querySelector( '[data-micat-n]' );

		if ( n ) {
			n.textContent = datos.n;
			n.hidden = ! datos.n;
		}

		if ( ! sin_push && datos.url ) {
			window.history.pushState( { micat: this.config.id }, '', datos.url );
		}

		if ( subir ) {
			var arriba = this.root.getBoundingClientRect().top + window.pageYOffset - 20;

			window.scrollTo( {
				top: arriba < 0 ? 0 : arriba,
				behavior: 'smooth'
			} );
		}
	};

	/**
	 * La dirección que corresponde a un estado, para el camino de respaldo.
	 *
	 * @param {Object} estado Estado.
	 * @return {string} Dirección.
	 */
	Catalogo.prototype.urlDe = function ( estado ) {
		var url;

		try {
			url = new URL( this.base, window.location.origin );
		} catch ( e ) {
			url = new URL( window.location.href );
		}

		CLAVES.forEach( function ( clave ) {
			url.searchParams.delete( clave );
		} );

		url.searchParams.delete( 'precio' );

		CLAVES.forEach( function ( clave ) {
			var v = estado[ clave ];

			// Lo vacío y lo que está en su valor de siempre no ensucia la dirección.
			if ( null === v || void 0 === v || '' === v ) {
				return;
			}

			if ( ( 'oferta' === clave || 'pagina' === clave ) && Number( v ) <= ( 'pagina' === clave ? 1 : 0 ) ) {
				return;
			}

			url.searchParams.set( clave, v );
		} );

		return url.toString();
	};

	/**
	 * Tarjetas fantasma mientras llega la respuesta.
	 *
	 * @param {boolean} si Si está cargando.
	 */
	Catalogo.prototype.cargando = function ( si ) {
		this.root.classList.toggle( 'micat-cargando', !! si );

		if ( ! si || ! this.main ) {
			return;
		}

		// Solo si todavía no hay nada que atenuar: con una grilla ya pintada, se
		// deja atenuada y no se sustituye, que es menos brusco.
		if ( this.main.querySelector( '.micat-grid' ) ) {
			return;
		}

		var cuantas = ( this.config.args && this.config.args.por_pagina ) || 12;
		var html = '<div class="micat-fantasmas">';

		for ( var i = 0; i < cuantas; i++ ) {
			html += '<div class="micat-fantasma"><div class="micat-fantasma-foto"></div>' +
				'<div class="micat-fantasma-linea"></div>' +
				'<div class="micat-fantasma-linea corta"></div></div>';
		}

		this.main.innerHTML = html + '</div>';
	};

	/**
	 * Arranca los catálogos que haya en la página.
	 */
	function arrancar() {
		document.querySelectorAll( '.micat[data-micat]' ).forEach( function ( root ) {
			if ( root.dataset.micatListo ) {
				return;
			}

			root.dataset.micatListo = '1';
			new Catalogo( root );
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', arrancar );
	} else {
		arrancar();
	}

	// Elementor vuelve a montar los widgets en el editor y al cambiar de pestaña.
	window.addEventListener( 'elementor/frontend/init', function () {
		if ( window.elementorFrontend && window.elementorFrontend.hooks ) {
			window.elementorFrontend.hooks.addAction( 'frontend/element_ready/micatalogo.default', arrancar );
		}
	} );
}() );
