/* Elegir los productos fijos de los botones rápidos de Vender.
 *
 * Buscar y agregar, en vez de una lista de casillas: con unos cientos de
 * productos una lista completa es inservible. Reusa la misma ruta `/search`
 * que el POS y la pantalla de compras, así que devuelve lo mismo que ellos.  */
( function () {
	'use strict';

	var cfg  = window.MIPOS_SETTINGS || {};
	var i18n = cfg.i18n || {};

	var caja      = document.getElementById( 'mipos-fijos' );
	var buscador  = document.getElementById( 'mipos-fijos-buscar' );
	var boton     = document.getElementById( 'mipos-fijos-buscar-ir' );
	var resultados = document.getElementById( 'mipos-fijos-resultados' );
	var lista     = document.getElementById( 'mipos-fijos-lista' );

	if ( ! caja || ! lista ) {
		return;
	}

	var tope = Number( cfg.tope ) || 12;

	/**
	 * Arma la URL del endpoint.
	 *
	 * Soporta enlaces permanentes bonitos (`/wp-json/mipos/v1`) y simples
	 * (`?rest_route=/mipos/v1`), que es como está esta tienda. Pegar
	 * `'/search?term=' + x` a la segunda forma da una URL con dos `?` y el
	 * servidor contesta 404. Es la misma función que usa `pos.js`.
	 *
	 * @param {string} camino Ruta bajo el namespace.
	 * @param {Object} params Parámetros de consulta.
	 * @return {string}
	 */
	function url( camino, params ) {
		var base  = cfg.root || '';
		var query = Object.keys( params || {} ).map( function ( clave ) {
			return encodeURIComponent( clave ) + '=' + encodeURIComponent( params[ clave ] );
		} ).join( '&' );

		if ( base.indexOf( '?' ) !== -1 ) {
			return base + camino + ( query ? '&' + query : '' );
		}

		return base + camino + ( query ? '?' + query : '' );
	}

	function esc( valor ) {
		return String( valor )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#039;' );
	}

	/**
	 * Los ids que ya están puestos.
	 *
	 * @return {Array}
	 */
	function puestos() {
		return Array.prototype.map.call(
			lista.querySelectorAll( '[data-id]' ),
			function ( fila ) {
				return Number( fila.getAttribute( 'data-id' ) );
			}
		);
	}

	/**
	 * Deja el aviso de cuántos caben todavía.
	 */
	function contar() {
		var cuantos = puestos().length;
		var aviso   = document.getElementById( 'mipos-fijos-cuenta' );

		if ( aviso ) {
			aviso.textContent = ( i18n.count || '%1$s de %2$s' )
				.replace( '%1$s', cuantos )
				.replace( '%2$s', tope );
		}

		if ( buscador ) {
			buscador.disabled = cuantos >= tope;
		}

		if ( boton ) {
			boton.disabled = cuantos >= tope;
		}
	}

	/**
	 * Agrega un producto a la lista.
	 *
	 * @param {Object} producto El de `/search`.
	 */
	function agregar( producto ) {
		if ( puestos().indexOf( Number( producto.id ) ) !== -1 ) {
			return;
		}

		if ( puestos().length >= tope ) {
			return;
		}

		var fila = document.createElement( 'li' );

		fila.className = 'mipos-fijo';
		fila.setAttribute( 'data-id', producto.id );
		fila.innerHTML =
			'<input type="hidden" name="quick_products[]" value="' + esc( producto.id ) + '">' +
			'<span class="mipos-fijo__nombre">' + esc( producto.name ) + '</span>' +
			'<button type="button" class="button-link mipos-fijo__quitar" aria-label="' +
				esc( ( i18n.remove || 'Quitar %s' ).replace( '%s', producto.name ) ) + '">&times;</button>';

		lista.appendChild( fila );
		contar();
	}

	/**
	 * Busca y pinta los resultados.
	 */
	function buscar() {
		var termino = buscador.value.trim();

		if ( termino.length < 2 ) {
			return;
		}

		resultados.textContent = i18n.searching || 'Buscando…';
		resultados.hidden = false;

		fetch( url( '/search', { term: termino } ), {
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce }
		} )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( productos ) {
				if ( ! productos || ! productos.length ) {
					resultados.textContent = i18n.noResults || 'Sin resultados';
					return;
				}

				var html = '';

				productos.forEach( function ( producto ) {
					html += '<button type="button" class="mipos-fijo__opcion" data-product=\'' +
						esc( JSON.stringify( producto ) ) + '\'>' +
						esc( producto.name ) +
						'</button>';
				} );

				resultados.innerHTML = html;
			} )
			.catch( function () {
				resultados.textContent = i18n.error || 'No se pudo buscar.';
			} );
	}

	if ( boton ) {
		boton.addEventListener( 'click', buscar );
	}

	if ( buscador ) {
		// Enter busca y NO envía el formulario de ajustes, que guardaría a
		// medias mientras se está eligiendo.
		buscador.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
				buscar();
			}
		} );
	}

	resultados.addEventListener( 'click', function ( e ) {
		var opcion = e.target.closest( '.mipos-fijo__opcion' );

		if ( ! opcion ) {
			return;
		}

		agregar( JSON.parse( opcion.getAttribute( 'data-product' ) ) );
		resultados.hidden = true;
		buscador.value = '';
	} );

	lista.addEventListener( 'click', function ( e ) {
		var quitar = e.target.closest( '.mipos-fijo__quitar' );

		if ( ! quitar ) {
			return;
		}

		quitar.closest( '.mipos-fijo' ).remove();
		contar();
	} );

	contar();
}() );
