/**
 * Lo que se mueve en la ficha del cliente: el vuelto del abono y las fechas del
 * resumen.
 *
 * Las dos partes se guardan solas si su formulario no está en la página. Hace
 * falta: el formulario de abono no se dibuja cuando el cliente está al día, y
 * antes este archivo se rendía ahí mismo —con un `return` al principio— y se
 * llevaba por delante todo lo que viniera después.
 */
( function () {
	'use strict';

	var cfg  = window.MIPOS_PAY || {};
	var i18n = cfg.i18n || {};

	// Mismo formato que el resto del plugin: sale de los ajustes de WooCommerce.
	function money( value ) {
		var c = cfg.currency || { symbol: '$', decimals: 0, decimal: ',', thousand: '.', position: 'left' };
		var fixed = Math.abs( Number( value ) || 0 ).toFixed( c.decimals );
		var parts = fixed.split( '.' );
		var int = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, c.thousand );
		var num = parts[ 1 ] ? int + c.decimal + parts[ 1 ] : int;

		switch ( c.position ) {
			case 'right':
				return num + c.symbol;
			case 'left_space':
				return c.symbol + ' ' + num;
			case 'right_space':
				return num + ' ' + c.symbol;
			default:
				return c.symbol + num;
		}
	}

	/* ---------- el vuelto del abono ----------
	 *
	 * En efectivo el cliente puede pasar más de lo que debe: la deuda se salda
	 * completa y el resto es vuelto. Con los otros medios de pago se asume que
	 * el monto es exacto, así que ahí solo se avisa que se pasó.
	 */
	( function () {
		var monto = document.getElementById( 'mipos-amount' );
		var medio = document.getElementById( 'mipos-method' );
		var aviso = document.getElementById( 'mipos-amount-change' );

		if ( ! monto || ! aviso ) {
			return;
		}

		var deuda = Number( monto.getAttribute( 'data-deuda' ) ) || 0;

		function pintar() {
			var entrega = Number( monto.value ) || 0;
			var sobra = Math.round( ( entrega - deuda ) * 100 ) / 100;

			if ( sobra <= 0 ) {
				aviso.textContent = '';
				aviso.classList.remove( 'mipos-debt' );
				return;
			}

			if ( medio && 'cash' !== medio.value ) {
				aviso.textContent = i18n.exact || 'Con este medio de pago el monto tiene que ser exacto.';
				aviso.classList.add( 'mipos-debt' );
				return;
			}

			aviso.textContent = ( i18n.change || 'Vuelto' ) + ': ' + money( sobra );
			aviso.classList.remove( 'mipos-debt' );
		}

		monto.addEventListener( 'input', pintar );

		if ( medio ) {
			medio.addEventListener( 'change', pintar );
		}

		pintar();
	}() );

	/* ---------- las fechas del resumen del cliente ----------
	 *
	 * Los dos campos de fecha solo los mira el servidor cuando el rango es
	 * "entre dos fechas". Con JavaScript se esconden el resto del tiempo, para
	 * no hacer pensar que hay que llenarlos siempre; SIN JavaScript se quedan a
	 * la vista y el formulario funciona igual.
	 */
	( function () {
		var rango = document.getElementById( 'mipos-resumen-rango' );
		var fechas = document.querySelectorAll( '[data-mipos-fechas]' );

		if ( ! rango || ! fechas.length ) {
			return;
		}

		function pintarRango() {
			var mostrar = 'custom' === rango.value;

			Array.prototype.forEach.call( fechas, function ( campo ) {
				campo.hidden = ! mostrar;
			} );
		}

		rango.addEventListener( 'change', pintarRango );
		pintarRango();
	}() );
}() );
