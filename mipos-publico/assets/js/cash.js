/**
 * Arqueo de caja: contar los billetes y las monedas del cajón.
 *
 * Multiplica cada denominación, suma en vivo y compara con lo que el corte dice
 * que debería haber. No manda nada solo: guardar es del formulario.
 *
 * @package MiPOS
 */

( function () {
	'use strict';

	var panel = document.getElementById( 'mipos-arqueo' );

	if ( ! panel ) {
		return;
	}

	var cfg      = window.MIPOS_CASH || {};
	var i18n     = cfg.i18n || {};
	var esperado = Number( cfg.expected ) || 0;

	var abrir   = document.getElementById( 'mipos-arqueo-abrir' );
	var caja    = document.getElementById( 'mipos-arqueo-caja' );
	var contado = document.getElementById( 'mipos-arqueo-contado' );
	var dif     = document.getElementById( 'mipos-arqueo-dif' );
	var campos  = panel.querySelectorAll( '[data-valor]' );

	/**
	 * Pesos redondos.
	 *
	 * No usa el formateador completo del POS a propósito: acá se cuentan
	 * billetes y monedas, o sea pesos enteros, y con el símbolo y el separador
	 * de miles alcanza.
	 *
	 * Y el separador es el de la TIENDA, no el que saldría de
	 * `toLocaleString()`: ese sigue el idioma de WordPress, así que con
	 * WordPress en inglés el panel decía "Debería haber $236.015" —escrito por
	 * PHP con el formato de WooCommerce— y justo debajo "Contaste $48,000".
	 * Los mismos pesos con dos separadores distintos, uno sobre el otro.
	 */
	function money( valor ) {
		var signo = valor < 0 ? '-' : '';
		var miles = String( Math.round( Math.abs( valor ) ) )
			.replace( /\B(?=(\d{3})+(?!\d))/g, cfg.thousand || '.' );

		return signo + ( cfg.symbol || '$' ) + miles;
	}

	function calcular() {
		var total = 0;

		Array.prototype.forEach.call( campos, function ( campo ) {
			var cantidad = Math.max( 0, parseInt( campo.value, 10 ) || 0 );
			var valor    = Number( campo.getAttribute( 'data-valor' ) ) || 0;
			var sub      = cantidad * valor;
			var celda    = document.getElementById( campo.getAttribute( 'data-sub' ) );

			if ( celda ) {
				celda.textContent = sub ? money( sub ) : '—';
			}

			total += sub;
		} );

		contado.textContent = money( total );

		// La diferencia se lee en plata, no en signo: "faltan" y "sobran" dicen
		// solos qué hacer, y cuadrar exacto merece decirlo.
		var resta = Math.round( total - esperado );

		if ( 0 === resta ) {
			dif.textContent = i18n.cuadra || 'La caja cuadra.';
			dif.className   = 'mipos-arqueo__dif is-ok';
			return;
		}

		dif.textContent = ( resta < 0 ? ( i18n.faltan || 'Faltan %s' ) : ( i18n.sobran || 'Sobran %s' ) )
			.replace( '%s', money( Math.abs( resta ) ) );
		dif.className = 'mipos-arqueo__dif ' + ( resta < 0 ? 'is-falta' : 'is-sobra' );
	}

	// Las cantidades que vienen del cierre anterior se borran de una. Lo
	// importante no es el botón sino que exista: un arqueo que aparece lleno se
	// puede guardar sin contar, que es justo lo que el arqueo viene a evitar.
	var vaciar = document.getElementById( 'mipos-arqueo-vaciar' );

	if ( vaciar ) {
		vaciar.addEventListener( 'click', function () {
			Array.prototype.forEach.call( campos, function ( campo ) {
				campo.value = '';
			} );

			Array.prototype.forEach.call(
				panel.querySelectorAll( '.is-heredada' ),
				function ( fila ) {
					fila.classList.remove( 'is-heredada' );
				}
			);

			var aviso = document.getElementById( 'mipos-arqueo-heredado' );

			if ( aviso ) {
				aviso.hidden = true;
			}

			calcular();

			if ( campos.length ) {
				campos[0].focus();
			}
		} );
	}

	// El efectivo inicial del último cierre, a un clic. Se envía solo: el botón
	// dice con todas sus letras qué monto va a quedar, así que pedir un segundo
	// clic en Guardar sería preguntar dos veces lo mismo.
	var heredar = document.getElementById( 'mipos-cash-heredar' );

	if ( heredar ) {
		heredar.addEventListener( 'click', function () {
			var campo = document.getElementById( 'mipos-cash-open' );

			if ( ! campo || ! campo.form ) {
				return;
			}

			campo.value = heredar.getAttribute( 'data-monto' );
			campo.form.submit();
		} );
	}

	if ( abrir && caja ) {
		abrir.addEventListener( 'change', function () {
			caja.hidden = ! abrir.checked;

			if ( abrir.checked && campos.length ) {
				campos[0].focus();
			}
		} );
	}

	Array.prototype.forEach.call( campos, function ( campo ) {
		campo.addEventListener( 'input', calcular );
	} );

	calcular();
}() );
