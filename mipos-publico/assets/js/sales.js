/**
 * Ventas: el total de la devolución, en vivo.
 *
 * Imprimir la boleta sin abrir pestaña está en `print.js`, que hace lo mismo
 * para el comprobante de abono de la ficha del cliente. Aquí quedó lo que solo
 * pasa en esta pantalla.
 *
 * @package MiPOS
 */

( function () {
	'use strict';

	var tabla = document.querySelector( '.mipos-sales-table' );

	if ( ! tabla ) {
		return;
	}

	var cfg  = window.MIPOS_SALES || {};

	/**
	 * Pesos redondos, con el separador de la TIENDA y no el del idioma de
	 * WordPress: el formulario los muestra al lado de los que escribe PHP.
	 *
	 * @param {number} valor El monto.
	 * @return {string} Con símbolo y puntos de mil.
	 */
	function money( valor ) {
		var miles = String( Math.round( Math.abs( valor ) ) )
			.replace( /\B(?=(\d{3})+(?!\d))/g, cfg.thousand || '.' );

		return ( valor < 0 ? '-' : '' ) + ( cfg.symbol || '$' ) + miles;
	}

	// El total de la devolución, en vivo. Aplica el mismo descuento que aplicará
	// el servidor: lo que se devuelve es lo que el cliente pagó de verdad, no el
	// precio de lista. Hay una caja abierta como mucho.
	var dev = document.querySelector( '[data-mipos-dev]' );

	if ( dev ) {
		var salida = dev.querySelector( '[data-mipos-dev-total]' );
		var campos = dev.querySelectorAll( '[data-precio]' );
		var factor = parseFloat( dev.getAttribute( 'data-factor' ) );

		if ( ! factor || factor <= 0 ) {
			factor = 1;
		}

		var calcular = function () {
			var total = 0;

			Array.prototype.forEach.call( campos, function ( campo ) {
				var cantidad = Math.max( 0, parseFloat( campo.value ) || 0 );
				var tope     = parseFloat( campo.getAttribute( 'max' ) ) || 0;

				// El navegador solo avisa del `max` al enviar; acá se corrige al
				// escribir, que es cuando la cifra de abajo tiene que ser verdad.
				if ( cantidad > tope ) {
					cantidad    = tope;
					campo.value = tope;
				}

				total += cantidad * ( parseFloat( campo.getAttribute( 'data-precio' ) ) || 0 );
			} );

			total = Math.round( total * factor );

			if ( salida ) {
				salida.textContent = total > 0 ? money( total ) : '—';
			}
		};

		Array.prototype.forEach.call( campos, function ( campo ) {
			campo.addEventListener( 'input', calcular );
		} );

		calcular();
	}
}() );
