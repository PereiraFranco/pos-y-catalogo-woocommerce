/**
 * Imprimir un documento del plugin sin que se abra una pestaña.
 *
 * Lo usan la boleta de cada venta (Ventas) y el comprobante de abono (Clientes
 * y fiados). Vivía dentro de `sales.js`, atado a la tabla de ventas; cuando el
 * abono necesitó lo mismo, copiarlo habría dejado dos versiones de la misma
 * decisión —la del marco escondido y la del teléfono— para desincronizarse a la
 * primera.
 *
 * **El enlace funciona igual sin este archivo**: abre el documento, que se manda
 * a imprimir solo porque la URL lleva `auto=1`. Esto solo se ahorra la pestaña,
 * que es lo que molesta cuando hay que imprimir tres seguidos.
 *
 * Marca un enlace con `data-mipos-print` y ya está.
 *
 * @package MiPOS
 */

( function () {
	'use strict';

	var cfg = window.MIPOS_PRINT || {};
	var i18n = cfg.i18n || {};

	// La térmica cuelga del computador, así que desde el teléfono el diálogo de
	// impresión no haría más que tapar la pantalla. Misma regla que el POS: ahí
	// tampoco se imprime solo en un aparato táctil.
	var esTactil = window.matchMedia && window.matchMedia( '(pointer: coarse)' ).matches;

	// El marco escondido es UNO para toda la pantalla, así que su `onload` también.
	// Con el rótulo guardado en el propio enlace, pulsar "Imprimir" en dos filas
	// seguidas dejaba al primero pegado en "Imprimiendo…" hasta recargar: el
	// segundo `onload` pisaba al primero. Acá se guarda cuál está en curso.
	var pendiente = null;

	function devolverRotulo() {
		if ( ! pendiente ) {
			return;
		}

		pendiente.enlace.textContent = pendiente.previo;
		pendiente.enlace.removeAttribute( 'data-imprimiendo' );
		pendiente = null;
	}

	/**
	 * Carga el documento en un marco escondido y deja que se imprima solo.
	 *
	 * @param {HTMLElement} enlace El "Imprimir" que se pulsó.
	 */
	function imprimir( enlace ) {
		var url = enlace.getAttribute( 'href' );

		if ( ! url ) {
			return;
		}

		if ( 'window' === cfg.printMode || esTactil ) {
			window.open( url, 'mipos_receipt', 'width=400,height=680' );
			return;
		}

		// Dos clics seguidos en el MISMO enlace: el segundo guardaría
		// "Imprimiendo…" como si fuera el rótulo original.
		if ( enlace.getAttribute( 'data-imprimiendo' ) ) {
			return;
		}

		// Y si el que estaba imprimiendo era otro, se le devuelve el suyo antes de
		// quitarle el marco.
		devolverRotulo();

		var frame = document.getElementById( 'mipos-print-frame' );

		if ( ! frame ) {
			frame = document.createElement( 'iframe' );
			frame.id = 'mipos-print-frame';
			frame.setAttribute( 'aria-hidden', 'true' );
			frame.setAttribute( 'tabindex', '-1' );
			// Fuera de la pantalla, pero con tamaño real: un marco con
			// display:none no se dibuja, y lo que no se dibuja no se imprime.
			frame.style.cssText = 'position:fixed;left:-10000px;top:0;width:400px;height:600px;border:0;';
			document.body.appendChild( frame );
		}

		pendiente = {
			enlace: enlace,
			previo: enlace.textContent,
		};

		enlace.setAttribute( 'data-imprimiendo', '1' );
		enlace.textContent = i18n.printing || 'Imprimiendo…';

		frame.onload = devolverRotulo;
		frame.src = url;
	}

	// Sobre el documento entero y no sobre una tabla: los enlaces que imprimen
	// están en una fila de Ventas, pero también en el aviso que sale arriba
	// después de registrar un abono, que se dibuja fuera de cualquier tabla.
	document.addEventListener( 'click', function ( e ) {
		var enlace = e.target && e.target.closest ? e.target.closest( '[data-mipos-print]' ) : null;

		if ( ! enlace ) {
			return;
		}

		e.preventDefault();
		imprimir( enlace );
	} );
}() );
