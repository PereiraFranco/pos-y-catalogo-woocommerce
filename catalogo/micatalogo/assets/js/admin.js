/**
 * Panel: marcar de una las categorías que el categorizador propone.
 *
 * Vivía suelto en la vista, con un comentario que decía que era lo único que
 * necesitaba JavaScript ahí. Dejó de ser cierto con la segunda pantalla: el
 * mismo bloque estaba duplicado byte a byte en las dos.
 */
( function () {
	'use strict';

	document.querySelectorAll( '.micat-marcar-sug' ).forEach( function ( boton ) {
		boton.addEventListener( 'click', function () {
			// Solo las que se sostienen solas llevan data-sug: una candidata por
			// debajo del piso se sigue ofreciendo, pero el botón no se la lleva.
			var sug = boton.closest( 'table' ).querySelectorAll( 'input[data-sug]' );

			// Marca; y si ya estaban todas marcadas, desmarca.
			var todas = Array.prototype.every.call( sug, function ( c ) {
				return c.checked;
			} );

			sug.forEach( function ( c ) {
				c.checked = ! todas;
			} );
		} );
	} );
}() );
