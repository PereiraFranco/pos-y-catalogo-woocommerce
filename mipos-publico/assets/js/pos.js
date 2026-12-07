/* global MIPOS */
( function () {
	'use strict';

	var cfg = window.MIPOS || {};
	var i18n = cfg.i18n || {};
	var STORAGE_KEY = 'mipos_cart_v1';
	var BACKUP_KEY = 'mipos_cart_backup';

	// Las ventas dejadas en pausa. Van en el navegador y no en el servidor a
	// propósito: una espera dura minutos y es de ESTE mostrador. Lo que sí se
	// pierde es cambiarse de aparato, y por eso el tope es bajo — si hiciera
	// falta guardar algo de verdad, eso ya es una cotización.
	var HOLDS_KEY = 'mipos_holds_v1';
	var MAX_ESPERAS = 5;

	var state = {
		items: [],
		customer: null,
		discount: 0,
		// Cotización que se está editando, si se llegó con ?cotizacion=N.
		quoteId: 0,
		quoteNumber: '',
		// Qué productos tenía la cotización cuando se cargó. Es lo que deja
		// saber si el carrito de ahora **sigue siendo** el de ella.
		quoteItems: [],
		quoteCustomer: '',
		// Lo que el cliente trae de vuelta en un cambio: la boleta vieja, qué
		// líneas trae, qué hacer con esa mercadería y cuánto se le abona. Se
		// carga antes de escanear lo que se lleva y viaja con la venta: el
		// servidor registra la devolución y la venta en la misma operación.
		cambio: null
	};

	// ¿El botón Cobrar de verdad está a la vista? Lo responde el observador de
	// más abajo; mientras no haya respuesta se asume que no.
	var cobrarALaVista = false;

	// Identidad de cada línea del carrito.
	//
	// Antes la fila se identificaba con el id del producto, leído del DOM con
	// `Number( fila.getAttribute( 'data-id' ) )`. Eso deja fuera cualquier
	// línea que no sea un producto de WooCommerce: un cobro libre no tiene id,
	// y `Number( 'libre-1' )` es NaN, o sea una fila que no se puede editar ni
	// quitar. Con un identificador propio, de la línea y no del producto, el
	// carrito acepta lo que sea.
	var siguienteUid = 1;

	function nuevoUid() {
		return 'l' + ( siguienteUid++ );
	}

	var $ = function ( id ) {
		return document.getElementById( id );
	};

	var el = {
		scanForm: $( 'mipos-scan-form' ),
		scan: $( 'mipos-scan' ),
		scanActions: $( 'mipos-scan-actions' ),
		camara: $( 'mipos-venta-escanear' ),
		camaraNo: $( 'mipos-venta-camara-no' ),
		results: $( 'mipos-results' ),
		cartBody: $( 'mipos-cart-body' ),
		cartEmpty: $( 'mipos-cart-empty' ),
		subtotal: $( 'mipos-subtotal' ),
		total: $( 'mipos-total' ),
		cambioOpen: $( 'mipos-cambio-open' ),
		cambioModal: $( 'mipos-cambio-modal' ),
		cambioNum: $( 'mipos-cambio-num' ),
		cambioBuscar: $( 'mipos-cambio-buscar' ),
		cambioAviso: $( 'mipos-cambio-aviso' ),
		cambioVenta: $( 'mipos-cambio-venta' ),
		cambioDatos: $( 'mipos-cambio-datos' ),
		cambioFilas: $( 'mipos-cambio-filas' ),
		cambioTotal: $( 'mipos-cambio-total' ),
		cambioOk: $( 'mipos-cambio-ok' ),
		cambioCancel: $( 'mipos-cambio-cancel' ),
		cambioRow: $( 'mipos-cambio-row' ),
		cambioRotulo: $( 'mipos-cambio-rotulo' ),
		cambioMonto: $( 'mipos-cambio-monto' ),
		pagarRow: $( 'mipos-pagar-row' ),
		pagarRotulo: $( 'mipos-pagar-rotulo' ),
		pagar: $( 'mipos-pagar' ),
		cotizaRow: $( 'mipos-cotiza-row' ),
		cotizaNum: $( 'mipos-cotiza-num' ),
		cotizaSoltar: $( 'mipos-cotiza-soltar' ),
		cobrarRow: $( 'mipos-cobrar-row' ),
		cobrar: $( 'mipos-cobrar' ),
		redondeoNota: $( 'mipos-redondeo-nota' ),
		discount: $( 'mipos-discount' ),
		checkout: $( 'mipos-checkout' ),
		clear: $( 'mipos-clear' ),
		alert: $( 'mipos-alert' ),
		cash: $( 'mipos-cash' ),
		cashField: $( 'mipos-cash-field' ),
		change: $( 'mipos-change' ),
		mixto: $( 'mipos-mixto' ),
		mixtoFilas: $( 'mipos-mixto-filas' ),
		mixtoAdd: $( 'mipos-mixto-add' ),
		mixtoFalta: $( 'mipos-mixto-falta' ),
		mixtoCambio: $( 'mipos-mixto-cambio' ),
		note: $( 'mipos-note' ),
		fecha: $( 'mipos-fecha' ),
		fechaAviso: $( 'mipos-fecha-aviso' ),
		lastSale: $( 'mipos-last-sale' ),
		bar: $( 'mipos-bar' ),
		barCount: $( 'mipos-bar-count' ),
		barTotal: $( 'mipos-bar-total' ),
		barGo: $( 'mipos-bar-go' ),
		cotizar: $( 'mipos-cotizar' ),
		rapidos: $( 'mipos-rapidos' ),
		espera: $( 'mipos-espera' ),
		esperas: $( 'mipos-esperas' ),
		cotizaModal: $( 'mipos-cotiza-modal' ),
		cotizaResumen: $( 'mipos-cotiza-resumen' ),
		cotizaCliente: $( 'mipos-cotiza-cliente' ),
		cotizaDias: $( 'mipos-cotiza-dias' ),
		cotizaNota: $( 'mipos-cotiza-nota' ),
		cotizaCancel: $( 'mipos-cotiza-cancel' ),
		cotizaSave: $( 'mipos-cotiza-save' ),
		libreOpen: $( 'mipos-libre-open' ),
		libreModal: $( 'mipos-libre-modal' ),
		libreNombre: $( 'mipos-libre-nombre' ),
		librePrecio: $( 'mipos-libre-precio' ),
		libreQty: $( 'mipos-libre-qty' ),
		libreCosto: $( 'mipos-libre-costo' ),
		libreCancel: $( 'mipos-libre-cancel' ),
		libreSave: $( 'mipos-libre-save' ),
		payOpen: $( 'mipos-pay-open' ),
		loanOpen: $( 'mipos-loan-open' ),
		loanModal: $( 'mipos-loan-modal' ),
		loanWho: $( 'mipos-loan-who' ),
		loanAmount: $( 'mipos-loan-amount' ),
		loanRapidos: $( 'mipos-loan-rapidos' ),
		loanSaldo: $( 'mipos-loan-saldo' ),
		loanFecha: $( 'mipos-loan-fecha' ),
		loanFechaAviso: $( 'mipos-loan-fecha-aviso' ),
		loanNote: $( 'mipos-loan-note' ),
		loanCancel: $( 'mipos-loan-cancel' ),
		loanSave: $( 'mipos-loan-save' ),
		payModal: $( 'mipos-pay-modal' ),
		payWho: $( 'mipos-pay-who' ),
		payAmount: $( 'mipos-pay-amount' ),
		payChange: $( 'mipos-pay-change' ),
		payFecha: $( 'mipos-pay-fecha' ),
		payFechaAviso: $( 'mipos-pay-fecha-aviso' ),
		payNote: $( 'mipos-pay-note' ),
		payCancel: $( 'mipos-pay-cancel' ),
		paySave: $( 'mipos-pay-save' ),
		customerSearch: $( 'mipos-customer-search' ),
		customerResults: $( 'mipos-customer-results' ),
		customerSelected: $( 'mipos-customer-selected' ),
		customerName: $( 'mipos-customer-name' ),
		customerMeta: $( 'mipos-customer-meta' ),
		customerClear: $( 'mipos-customer-clear' ),
		customerNew: $( 'mipos-customer-new' ),
		modal: $( 'mipos-modal' ),
		newName: $( 'mipos-new-name' ),
		newPhone: $( 'mipos-new-phone' ),
		newCredit: $( 'mipos-new-credit' ),
		newLimitField: $( 'mipos-new-limit-field' ),
		newLimit: $( 'mipos-new-limit' ),
		newSave: $( 'mipos-new-save' ),
		newCancel: $( 'mipos-new-cancel' )
	};

	/* ---------- utilidades ---------- */

	// En el teléfono no hay lector de códigos ni tecla F2: devolver el foco al
	// campo solo reabre el teclado y tapa el carrito que se acaba de armar.
	var esTactil = window.matchMedia && window.matchMedia( '(pointer: coarse)' ).matches;

	function enfocarEscaneo() {
		if ( esTactil ) {
			el.scan.blur();
			return;
		}

		el.scan.focus();
	}

	function esc( value ) {
		return String( value === null || value === undefined ? '' : value )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#39;' );
	}

	/**
	 * Miniatura del producto, para el carrito y para la lista de resultados.
	 * Sin imagen se deja el hueco igual, para que los nombres de todas las
	 * filas arranquen a la misma altura.
	 *
	 * @param {Object} item Producto o línea del carrito.
	 * @return {string} HTML.
	 */
	function miniatura( item ) {
		if ( ! item.image ) {
			return '<span class="mipos-thumb mipos-thumb--vacia" aria-hidden="true"></span>';
		}

		return '<img class="mipos-thumb" src="' + esc( item.image ) + '" alt="" loading="lazy">';
	}

	function money( value ) {
		var c = cfg.currency || { symbol: '$', decimals: 2, decimal: ',', thousand: '.', position: 'left' };
		var negative = Number( value ) < 0;
		var fixed = Math.abs( Number( value ) || 0 ).toFixed( c.decimals );
		var parts = fixed.split( '.' );
		var int = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, c.thousand );
		var num = parts[ 1 ] ? int + c.decimal + parts[ 1 ] : int;
		var out;

		switch ( c.position ) {
			case 'right':
				out = num + c.symbol;
				break;
			case 'left_space':
				out = c.symbol + ' ' + num;
				break;
			case 'right_space':
				out = num + ' ' + c.symbol;
				break;
			default:
				out = c.symbol + num;
		}

		return negative ? '-' + out : out;
	}

	function notify( message, type ) {
		if ( ! el.alert ) {
			return;
		}

		el.alert.textContent = message;
		el.alert.className = 'mipos-alert mipos-alert--' + ( type || 'info' );
		el.alert.hidden = false;

		window.clearTimeout( notify.timer );
		notify.timer = window.setTimeout( function () {
			el.alert.hidden = true;
		}, 'error' === type ? 7000 : 4000 );
	}

	/**
	 * Arma la URL del endpoint. Soporta enlaces permanentes bonitos
	 * (/wp-json/mipos/v1) y simples (?rest_route=/mipos/v1).
	 */
	function buildUrl( path, params ) {
		var base = cfg.root || '';
		var query = '';

		if ( params ) {
			query = Object.keys( params ).map( function ( key ) {
				return encodeURIComponent( key ) + '=' + encodeURIComponent( params[ key ] );
			} ).join( '&' );
		}

		if ( base.indexOf( '?' ) !== -1 ) {
			return base + path + ( query ? '&' + query : '' );
		}

		return base + path + ( query ? '?' + query : '' );
	}

	function api( path, options ) {
		options = options || {};

		return fetch( buildUrl( path, options.params ), {
			method: options.method || 'GET',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce
			},
			body: options.body ? JSON.stringify( options.body ) : undefined
		} ).then( function ( response ) {
			return response.json().then( function ( data ) {
				if ( ! response.ok ) {
					throw new Error( data && data.message ? data.message : i18n.networkError );
				}
				return data;
			} );
		} );
	}

	// Lo que `restore()` leyó del cobro guardado, para reponerlo en el
	// arranque, cuando la pantalla ya existe.
	var cobroPendiente = null;

	function paymentMethod() {
		var checked = document.querySelector( 'input[name="mipos_payment"]:checked' );
		return checked ? checked.value : 'cash';
	}

	// Lo que se manda como forma de pago cuando el cobro va repartido. **No es
	// una forma de pago**: es el aviso de que vienen varias, y el servidor la
	// rechaza si llega sola, sin las partes — trampa 69.
	var MIXTO = 'mixto';

	/**
	 * Redondea como el servidor: a los decimales de la moneda.
	 *
	 * Hace falta para comparar. Sin esto, 3333.33 + 3333.33 + 3333.34 no es
	 * 10000 en coma flotante y "Cuadra" no se encendía nunca.
	 *
	 * @param {number} n Cifra.
	 * @return {number}
	 */
	function redondear( n ) {
		var f = Math.pow( 10, ( cfg.currency && cfg.currency.decimals ) || 0 );
		return Math.round( ( Number( n ) || 0 ) * f ) / f;
	}

	/**
	 * Cuánto de este reparto va por un medio concreto.
	 *
	 * @param {Array}  partes Lo que devolvió `leerPartes()`.
	 * @param {string} metodo Clave del método.
	 * @return {number}
	 */
	function parteDe( partes, metodo ) {
		var suma = 0;

		( partes || [] ).forEach( function ( parte ) {
			if ( parte.method === metodo ) {
				suma += Number( parte.amount ) || 0;
			}
		} );

		return redondear( suma );
	}

	/**
	 * Si el reparto incluye este medio, aunque sea sin monto todavía.
	 *
	 * @param {Array}  partes Lo que devolvió `leerPartes()`.
	 * @param {string} metodo Clave del método.
	 * @return {boolean}
	 */
	function llevaMetodo( partes, metodo ) {
		return ( partes || [] ).some( function ( parte ) {
			return parte.method === metodo;
		} );
	}

	/**
	 * Las opciones del desplegable de una fila.
	 *
	 * @param {string} marcado Clave ya elegida.
	 * @return {string}
	 */
	function opcionesMetodo( marcado ) {
		var html = '';

		Object.keys( cfg.methods || {} ).forEach( function ( clave ) {
			html += '<option value="' + esc( clave ) + '"' +
				( clave === marcado ? ' selected' : '' ) + '>' +
				esc( cfg.methods[ clave ] ) + '</option>';
		} );

		return html;
	}

	/**
	 * Una fila del reparto.
	 *
	 * @param {Object} parte method y amount.
	 * @return {string}
	 */
	function filaMixta( parte ) {
		parte = parte || {};

		return '<div class="mipos-mixto__fila">' +
			'<select class="mipos-mixto__metodo" aria-label="Forma de pago">' +
				opcionesMetodo( parte.method ) +
			'</select>' +
			'<input type="number" class="mipos-mixto__monto" min="0" step="any" inputmode="decimal" ' +
				'placeholder="0" aria-label="Monto" value="' +
				( Number( parte.amount ) > 0 ? esc( parte.amount ) : '' ) + '">' +
			'<button type="button" class="mipos-mixto__quitar" aria-label="Quitar esta forma">&times;</button>' +
		'</div>';
	}

	/**
	 * Con qué dos formas empieza el reparto.
	 *
	 * Efectivo y transferencia, que es el reparto de todos los días ("te pago
	 * diez lucas en efectivo y el resto te lo transfiero"). Si alguien cambió la
	 * lista con el filtro, las dos primeras que haya.
	 *
	 * @return {Array}
	 */
	function partesPorOmision() {
		var claves = Object.keys( cfg.methods || {} );
		var primera = claves.indexOf( 'cash' ) >= 0 ? 'cash' : claves[0];
		var segunda = claves.indexOf( 'transfer' ) >= 0 ? 'transfer' : null;

		if ( ! segunda ) {
			segunda = claves.filter( function ( c ) {
				return c !== primera;
			} )[0];
		}

		return [
			{ method: primera, amount: 0 },
			{ method: segunda, amount: 0 }
		];
	}

	/**
	 * El reparto tal como está en la pantalla.
	 *
	 * @return {Array}
	 */
	function leerPartes() {
		var partes = [];

		if ( ! el.mixtoFilas ) {
			return partes;
		}

		Array.prototype.forEach.call(
			el.mixtoFilas.querySelectorAll( '.mipos-mixto__fila' ),
			function ( fila ) {
				var sel = fila.querySelector( '.mipos-mixto__metodo' );
				var campo = fila.querySelector( '.mipos-mixto__monto' );

				partes.push( {
					method: sel ? sel.value : '',
					amount: campo ? redondear( campo.value ) : 0
				} );
			}
		);

		return partes;
	}

	/**
	 * Dibuja el reparto.
	 *
	 * @param {Array} partes Lo guardado, o nada para empezar de cero.
	 */
	function ponerPartes( partes ) {
		if ( ! el.mixtoFilas ) {
			return;
		}

		var lista = Array.isArray( partes ) && partes.length ? partes : partesPorOmision();
		var html = '';

		lista.forEach( function ( parte ) {
			html += filaMixta( parte );
		} );

		el.mixtoFilas.innerHTML = html;
	}

	/**
	 * Si lo repartido cuadra con la venta.
	 *
	 * Con cualquier otra forma de pago devuelve `true`: no hay nada que cuadrar.
	 *
	 * @return {boolean}
	 */
	function mixtoValido() {
		if ( MIXTO !== paymentMethod() ) {
			return true;
		}

		var partes = leerPartes();

		if ( partes.length < 2 ) {
			return false;
		}

		var vistos = {};
		var suma = 0;
		var ok = true;

		partes.forEach( function ( parte ) {
			if ( ! parte.method || vistos[ parte.method ] || parte.amount <= 0 ) {
				ok = false;
			}

			vistos[ parte.method ] = true;
			suma += parte.amount;
		} );

		return ok && redondear( suma ) === redondear( totals().total );
	}

	/**
	 * Cobrar se puede cuando hay carrito y lo repartido cuadra.
	 */
	function actualizarCobrar() {
		if ( el.checkout ) {
			el.checkout.disabled = 0 === state.items.length || ! mixtoValido();
		}
	}

	/**
	 * Enseña el reparto y dice lo que falta.
	 */
	function renderMixto() {
		var esMixto = MIXTO === paymentMethod();

		if ( el.mixto ) {
			el.mixto.hidden = ! esMixto;
		}

		if ( ! esMixto ) {
			actualizarCobrar();
			return;
		}

		if ( el.mixtoFilas && ! el.mixtoFilas.querySelectorAll( '.mipos-mixto__fila' ).length ) {
			ponerPartes( null );
		}

		var sums = totals();
		var partes = leerPartes();
		var suma = 0;

		partes.forEach( function ( parte ) {
			suma += parte.amount;
		} );

		// **El resto se pone solo.** Con dos formas de pago una es siempre la
		// resta de la otra, que es como se dice en el mostrador: "te pago diez
		// lucas en efectivo y el resto lo transfiero". Escribiendo en una, la otra
		// se calcula — nunca la que se está escribiendo, claro.
		//
		// Con tres o más ya no hay una sola respuesta, así que ahí solo se rellena
		// una fila que esté vacía. Y por eso no vale la regla de la fila vacía
		// para dos: borrar un monto para reescribirlo lo devolvía solo.
		var campos = el.mixtoFilas.querySelectorAll( '.mipos-mixto__monto' );
		var escribiendo = Array.prototype.indexOf.call( campos, document.activeElement );

		if ( 2 === partes.length && escribiendo >= 0 ) {
			var otra = 1 - escribiendo;
			var resto = Math.max( 0, redondear( sums.total - partes[ escribiendo ].amount ) );

			campos[ otra ].value = resto ? resto : '';
			partes[ otra ].amount = resto;
		} else {
			var vacias = [];

			partes.forEach( function ( parte, i ) {
				if ( ! parte.amount ) {
					vacias.push( i );
				}
			} );

			if ( 1 === vacias.length ) {
				var campo = campos[ vacias[0] ];
				var pendiente = redondear( sums.total - suma );

				if ( campo && pendiente > 0 && document.activeElement !== campo ) {
					campo.value = pendiente;
					partes[ vacias[0] ].amount = pendiente;
				}
			}
		}

		// Se vuelve a sumar después de rellenar: lo que se acaba de poner cuenta.
		suma = 0;

		partes.forEach( function ( parte ) {
			suma += parte.amount;
		} );

		var falta = redondear( sums.total - suma );

		if ( el.mixtoFalta ) {
			var texto = '';
			var clase = '';

			// Una fila sin monto con la suma justa: pasa al borrar un monto para
			// reescribirlo, porque la otra se queda con el total entero. Decía
			// "Cuadra" con Cobrar apagado, que es lo contrario de lo que pasa.
			var sinMonto = '';

			partes.forEach( function ( parte ) {
				if ( ! sinMonto && parte.amount <= 0 ) {
					sinMonto = parte.method;
				}
			} );

			if ( ! state.items.length ) {
				texto = '';
			} else if ( falta > 0 ) {
				texto = ( i18n.mixedLeft || 'Falta repartir %s' ).replace( '%s', money( falta ) );
				clase = 'mipos-mixto__falta--mal';
			} else if ( falta < 0 ) {
				texto = ( i18n.mixedOver || 'Te pasaste por %s' ).replace( '%s', money( -falta ) );
				clase = 'mipos-mixto__falta--mal';
			} else if ( sinMonto ) {
				texto = ( i18n.mixedMissing || 'Falta cuánto se paga con %s' )
					.replace( '%s', ( cfg.methods && cfg.methods[ sinMonto ] ) || sinMonto );
				clase = 'mipos-mixto__falta--mal';
			} else {
				texto = i18n.mixedOk || 'Cuadra';
				clase = 'mipos-mixto__falta--ok';
			}

			el.mixtoFalta.textContent = texto;
			el.mixtoFalta.className = 'mipos-mixto__falta ' + clase;
		}

		// Con un cambio cargado hay que repartir el TOTAL, no lo que se cobra en
		// el mostrador: lo que trae de vuelta se le abona a su cuenta, así que esa
		// parte tiene que ir fiada. Sin decirlo, el cajero reparte lo que dice "A
		// pagar" y el servidor se lo rechaza sin que se entienda por qué.
		if ( el.mixtoCambio ) {
			el.mixtoCambio.hidden = ! state.cambio;

			if ( state.cambio ) {
				el.mixtoCambio.textContent = (
					i18n.mixedExchange ||
					'Reparte el total de la venta. Lo que trae de vuelta (%s) se le abona a su cuenta, así que una de las formas tiene que ser Fiado.'
				).replace( '%s', money( sums.credit ) );
			}
		}

		actualizarCobrar();
	}


	/**
	 * Pone la forma de pago.
	 *
	 * @param {string} valor Clave del método.
	 */
	function ponerMetodo( valor ) {
		var radio = document.querySelector( 'input[name="mipos_payment"][value="' + valor + '"]' );

		if ( radio ) {
			radio.checked = true;
			renderChange();
		}
	}

	/**
	 * Los cuatro datos del cobro que no viven en `state` sino en la pantalla.
	 *
	 * Forma de pago, nota, efectivo recibido y día de la venta se leían del DOM
	 * justo antes de cobrar y nunca se guardaban: recargar la página los perdía,
	 * y una venta puesta en espera los perdería igual. Se leen y se reponen en
	 * bloque para no tener que acordarse de los cuatro en cada sitio.
	 *
	 * @return {Object}
	 */
	function datosCobro() {
		return {
			metodo: paymentMethod(),
			nota: el.note ? el.note.value : '',
			efectivo: el.cash ? el.cash.value : '',
			fecha: el.fecha ? el.fecha.value : '',
			// El reparto va acá y no en `state` porque es un dato de la pantalla,
			// como los otros cuatro. Y por estar acá queda dado de alta en los
			// tres sitios que reponen un carrito, que es lo que la trampa 66 dice
			// que se olvida cuando cada uno repone campo por campo.
			partes: leerPartes()
		};
	}

	/**
	 * Devuelve a la pantalla lo que guardó `datosCobro()`.
	 *
	 * @param {Object} datos Lo guardado, o nada.
	 */
	function ponerDatosCobro( datos ) {
		if ( ! datos ) {
			return;
		}

		// El reparto, antes de la forma de pago: `ponerMetodo()` dibuja el vuelto,
		// que en un cobro repartido sale de la fila de efectivo.
		if ( datos.partes && datos.partes.length ) {
			ponerPartes( datos.partes );
		}

		if ( datos.metodo ) {
			ponerMetodo( datos.metodo );
		}

		if ( el.note ) {
			el.note.value = datos.nota || '';
		}

		if ( el.cash ) {
			el.cash.value = datos.efectivo || '';
		}

		if ( el.fecha && datos.fecha ) {
			el.fecha.value = datos.fecha;
			renderFecha();
		}

		renderMixto();
		renderChange();
	}

	/* ---------- persistencia ---------- */

	function save() {
		try {
			// El `cobro` viaja aparte del `state` porque son datos de la
			// pantalla, no del carrito: el carrito sigue siendo la única
			// verdad de lo que se vende.
			var guardado = JSON.parse( JSON.stringify( state ) );

			guardado.cobro = datosCobro();

			window.localStorage.setItem( STORAGE_KEY, JSON.stringify( guardado ) );
		} catch ( e ) {
			// Sin localStorage el POS igual funciona, solo no recuerda el carrito.
		}
	}

	function restore() {
		try {
			var raw = window.localStorage.getItem( STORAGE_KEY );
			if ( raw ) {
				var parsed = JSON.parse( raw );
				state.items = Array.isArray( parsed.items ) ? parsed.items : [];
				state.customer = parsed.customer || null;
				state.discount = Number( parsed.discount ) || 0;
				state.quoteId = Number( parsed.quoteId ) || 0;
				state.quoteNumber = parsed.quoteNumber || '';
				state.quoteCustomer = parsed.quoteCustomer || '';
				state.quoteItems = Array.isArray( parsed.quoteItems ) ? parsed.quoteItems : [];
				// El cambio cargado vuelve con el carrito. Sin esto, recargar la
				// página dejaba los productos y se llevaba lo que el cliente trajo
				// de vuelta: la pantalla pasaba de "A pagar $2.010" a "$5.990" sin
				// ninguna señal, y se le cobraba de más.
				state.cambio = parsed.cambio || null;

				// Solo si quedó algo en el carrito: reponer la nota o el
				// efectivo de una venta ya cobrada sería basura pegada a la
				// siguiente.
				if ( state.items.length ) {
					cobroPendiente = parsed.cobro || null;
				}
			}
		} catch ( e ) {
			state.items = [];
		}

		// Un carrito vacío no arrastra la cotización: si se guardó así, es que
		// se cobró o se vació, y al recargar no hay que volver a "Actualizar
		// COT-000…" sin nada dentro.
		if ( ! state.items.length ) {
			state.quoteId = 0;
			state.quoteNumber = '';
			state.quoteCustomer = '';
			// Igual que la cotización: un carrito vacío guardado es uno que se
			// cobró o se vació, y el cambio de esa venta ya se registró.
			state.cambio = null;
		}

		// Un carrito guardado por una versión anterior no trae `uid`. Sin esto
		// todas las filas saldrían con `data-uid=""`, que empata con todas: los
		// botones + / − y la ✕ dejarían de funcionar sin dar ningún error.
		//
		// El contador también tiene que quedar por encima de los uid
		// restaurados, o la primera línea nueva chocaría con una guardada.
		state.items.forEach( function ( item ) {
			if ( ! item.uid ) {
				item.uid = nuevoUid();
				return;
			}

			var n = parseInt( String( item.uid ).replace( /^l/, '' ), 10 );

			if ( n >= siguienteUid ) {
				siguienteUid = n + 1;
			}
		} );
	}

	/* ---------- carrito ---------- */

	function addProduct( product ) {
		var existing = null;

		state.items.forEach( function ( item ) {
			if ( item.id === product.id ) {
				existing = item;
			}
		} );

		if ( existing ) {
			existing.qty = Number( existing.qty ) + 1;
		} else {
			state.items.push( {
				uid: nuevoUid(),
				id: product.id,
				name: product.name,
				price: product.price,
				basePrice: product.price,
				qty: 1,
				stock: product.stock,
				manageStock: product.manage_stock,
				image: product.image || ''
			} );
		}

		if ( product.manage_stock && ! product.backorders ) {
			var line = existing || state.items[ state.items.length - 1 ];
			if ( Number( product.stock ) < line.qty ) {
				notify( product.name + ': stock ' + Number( product.stock ), 'warning' );
			}
		}

		render();
	}

	/**
	 * Suma o resta una unidad desde los botones del teléfono. Si la línea baja
	 * a cero, el producto sale del carrito.
	 *
	 * @param {string} uid   Línea del carrito.
	 * @param {number} delta +1 o -1.
	 */
	function cambiarCantidad( uid, delta ) {
		state.items.forEach( function ( item ) {
			if ( item.uid === uid ) {
				item.qty = Math.round( ( Number( item.qty ) + delta ) * 1000 ) / 1000;
			}
		} );

		state.items = state.items.filter( function ( item ) {
			return item.qty > 0;
		} );

		render();
	}

	function removeItem( uid ) {
		state.items = state.items.filter( function ( item ) {
			return item.uid !== uid;
		} );
		render();
	}

	/**
	 * Lo que sube el cobro por redondear, o 0.
	 *
	 * **La misma regla que `mipos_cash_rounding()` en el servidor**: hacia
	 * arriba, solo en efectivo, y solo si el ajuste no pasa de los dos topes.
	 * Está escrita dos veces a propósito —acá se anticipa, allá se decide— y las
	 * dos se comprueban con los mismos totales.
	 *
	 * @param {number} pagar Lo que se le cobra en el mostrador.
	 * @return {number}
	 */
	function redondeoCaja( pagar ) {
		var paso = Number( cfg.cashRounding ) || 0;

		// En un pago repartido los montos los escribe él y tienen que sumar el
		// total al peso, así que ahí no se redondea.
		if ( ! paso || pagar <= 0 || 'cash' !== paymentMethod() ) {
			return 0;
		}

		var ajuste = redondear( Math.ceil( pagar / paso ) * paso - pagar );

		if ( ajuste <= 0 || ajuste > ( cfg.roundMax || 50 ) || ajuste > pagar * ( cfg.roundPct || 0.05 ) ) {
			return 0;
		}

		return ajuste;
	}

	function totals() {
		var subtotal = 0;

		state.items.forEach( function ( item ) {
			subtotal += Number( item.price ) * Number( item.qty );
		} );

		var discount = Number( state.discount ) || 0;
		var total = Math.max( 0, subtotal - discount );
		// Lo que trae de vuelta no cambia lo que VALE la venta —el pedido se
		// registra entero— sino lo que hay que cobrarle en el mostrador.
		var credit = state.cambio ? Number( state.cambio.monto ) || 0 : 0;

		var pagar    = Math.max( 0, total - credit );
		var redondeo = redondeoCaja( pagar );

		return {
			subtotal: subtotal,
			discount: discount,
			total: total,
			credit: credit,
			pagar: pagar,
			// Lo que de verdad hay que pedirle, con el redondeo puesto.
			redondeo: redondeo,
			cobrar: pagar + redondeo,
			// Cuando lo que trae vale más que lo que se lleva, la diferencia va
			// para el otro lado y hay que devolvérsela.
			vuelta: Math.max( 0, credit - total )
		};
	}

	function render() {
		// **Una cotización sigue enganchada mientras el carrito siga siendo el de
		// ella.** Cambiar cantidades o precios, o vender solo una parte, sigue
		// siendo esa cotización; que aparezca un producto que ella no tenía, no.
		//
		// Hasta 1.85.1 solo se soltaba con el carrito en CERO líneas, y por eso
		// una cotización terminó marcada como vendida por una venta que no era la
		// suya: se le quitó una línea, se le agregaron otras tres —el carrito
		// nunca pasó por cero— y el enganche siguió puesto hasta el cobro.
		if ( state.quoteId && ( ! state.items.length || carritoDiverge() ) ) {
			var sueltaPorCambio = state.items.length > 0;
			var sueltaNumero    = state.quoteNumber;

			soltarCotiza();
			el.lastSale.hidden = true;

			if ( sueltaPorCambio ) {
				notify(
					( i18n.cotizaSuelta || 'Se soltó %s: el carrito ya no es el de esa cotización.' ).replace( '%s', sueltaNumero ),
					'info'
				);
			}
		}

		var sums = totals();
		var rows = '';

		state.items.forEach( function ( item ) {
			var stockNote = item.manageStock && Number( item.stock ) < Number( item.qty ) ?
				'<span class="mipos-stock-warn">stock ' + esc( item.stock ) + '</span>' : '';

			rows += '<tr data-uid="' + esc( item.uid ) + '">' +
				'<td class="col-name">' + miniatura( item ) + '<span>' + esc( item.name ) + ' ' + stockNote + '</span></td>' +
				'<td class="col-qty">' +
					'<button type="button" class="mipos-step" data-delta="-1" aria-label="Quitar uno">&minus;</button>' +
					'<input type="number" class="mipos-qty" min="0" step="any" inputmode="decimal" value="' + esc( item.qty ) + '" aria-label="Cantidad">' +
					'<button type="button" class="mipos-step" data-delta="1" aria-label="Agregar uno">+</button>' +
				'</td>' +
				'<td class="col-price"><input type="number" class="mipos-price" min="0" step="any" inputmode="decimal" value="' + esc( item.price ) + '" aria-label="Precio"></td>' +
				'<td class="col-total">' + money( item.price * item.qty ) + '</td>' +
				'<td class="col-actions"><button type="button" class="mipos-remove" aria-label="Quitar">&times;</button></td>' +
				'</tr>';
		} );

		el.cartBody.innerHTML = rows;
		el.cartEmpty.hidden = state.items.length > 0;
		el.subtotal.textContent = money( sums.subtotal );
		el.total.textContent = money( sums.total );

		if ( el.cambioRow && el.pagarRow ) {
			el.cambioRow.hidden = ! state.cambio;
			// La diferencia no existe hasta que hay algo en el carrito. Con el
			// carrito vacío la resta daba "A devolver" el monto entero, que es
			// cierto solo si el cliente se va sin llevarse nada — y a esa altura
			// todavía no se ha escaneado lo que viene a buscar. Cobrar está
			// deshabilitado igual, pero un número así invita a sacar plata.
			el.pagarRow.hidden = ! state.cambio || ! state.items.length;

			if ( state.cambio ) {
				el.cambioRotulo.textContent = ( i18n.cambioTrae || 'Trae de la boleta' ) + ' #' + state.cambio.numero;
				el.cambioMonto.textContent = '−' + money( sums.credit );
				// Con lo que trae valiendo más que lo que se lleva, la fila cambia
				// de nombre: no hay nada que cobrar, hay algo que devolver.
				el.pagarRotulo.textContent = sums.vuelta > 0 ? ( i18n.cambioDevolver || 'A devolver' ) : ( i18n.cambioPagar || 'A pagar' );
				el.pagar.textContent = money( sums.vuelta > 0 ? sums.vuelta : sums.pagar );
			}
		}

		if ( el.cotizaRow ) {
			el.cotizaRow.hidden = ! state.quoteId;

			if ( state.quoteId ) {
				el.cotizaNum.textContent = state.quoteNumber;
			}
		}

		if ( el.cobrarRow ) {
			// Solo cuando cambia algo: con el redondeo apagado, o cuando el total
			// ya es redondo, esta fila no tiene nada que decir.
			el.cobrarRow.hidden = ! sums.redondeo;

			if ( sums.redondeo ) {
				el.cobrar.textContent = money( sums.cobrar );
				el.redondeoNota.textContent = ( i18n.redondeo || 'redondeo %s' ).replace( '%s', money( sums.redondeo ) );
			}
		}

		// El carrito cambió, así que lo repartido ya no cuadra con el total: hay
		// que volver a decirlo y volver a mirar si Cobrar se puede apretar.
		renderMixto();

		if ( el.cotizar ) {
			el.cotizar.disabled = 0 === state.items.length;
			el.cotizar.textContent = state.quoteId ?
				'Actualizar ' + state.quoteNumber :
				'Guardar cotización';
		}

		if ( el.espera ) {
			el.espera.disabled = 0 === state.items.length;
		}

		renderCustomer();
		renderChange();
		renderBar();
		renderEsperas();
		save();
	}

	/**
	 * Barra fija del teléfono. El CSS la esconde en el escritorio; acá solo se
	 * decide si tiene sentido mostrarla: hay carrito y el botón Cobrar de
	 * verdad quedó fuera de la pantalla.
	 */
	function renderBar() {
		if ( ! el.bar ) {
			return;
		}

		var sums = totals();
		var unidades = 0;

		state.items.forEach( function ( item ) {
			unidades += Number( item.qty ) || 0;
		} );

		// 1,5 kg no debe verse como "1.5000000001 artículos".
		unidades = Math.round( unidades * 1000 ) / 1000;

		el.barCount.textContent = 1 === unidades ?
			( i18n.oneItem || '1 artículo' ) :
			( i18n.manyItems || '%s artículos' ).replace( '%s', unidades );
		el.barTotal.textContent = money( sums.total );
		el.bar.hidden = 0 === state.items.length || cobrarALaVista;
	}

	function renderCustomer() {
		if ( ! state.customer ) {
			// Limpiar de verdad: si queda el nombre del cliente anterior y
			// algún día la caja vuelve a mostrarse, aparecería un cliente que
			// ya no está seleccionado.
			el.customerSelected.hidden = true;
			el.customerSearch.hidden = false;
			el.customerName.textContent = '';
			el.customerMeta.textContent = '';

			if ( el.payOpen ) {
				el.payOpen.hidden = true;
			}

			if ( el.loanOpen ) {
				el.loanOpen.hidden = true;
			}

			return;
		}

		var meta = [];

		if ( state.customer.phone ) {
			meta.push( state.customer.phone );
		}

		if ( state.customer.balance > 0 ) {
			meta.push( 'debe ' + money( state.customer.balance ) );
		}

		if ( state.customer.credit_enabled ) {
			meta.push(
				null === state.customer.credit_available ?
					'fiado sin tope' :
					'cupo ' + money( state.customer.credit_available )
			);
		}

		el.customerName.textContent = state.customer.name;
		el.customerMeta.textContent = meta.join( ' · ' );
		el.customerSelected.hidden = false;
		el.customerSearch.hidden = true;

		// Abonar solo tiene sentido si hay deuda que bajar.
		if ( el.payOpen ) {
			el.payOpen.hidden = ! ( state.customer.balance > 0 );
		}

		// Prestar, solo a quien tiene fiado habilitado: el servidor pide lo mismo
		// que para fiar, así que un botón para los demás solo daría error.
		if ( el.loanOpen ) {
			el.loanOpen.hidden = ! state.customer.credit_enabled;
		}
	}

	/* ---------- cargar una cotización en el carrito ---------- */

	/**
	 * Trae una cotización y la deja en el carrito.
	 *
	 * Es el único momento destructivo del POS: reemplaza lo que haya. Por eso
	 * pregunta antes y guarda una copia de respaldo, que se puede recuperar
	 * desde el aviso.
	 *
	 * @param {number} id Cotización.
	 */
	function cargarCotiza( id ) {
		if ( state.items.length ) {
			var sigue = window.confirm(
				'Tienes ' + state.items.length +
				( 1 === state.items.length ? ' artículo' : ' artículos' ) +
				' en el carrito. Cargar la cotización los reemplaza. ¿Seguir?'
			);

			if ( ! sigue ) {
				notify( 'No se cargó la cotización: el carrito quedó como estaba.', 'warning' );
				return;
			}

			try {
				window.localStorage.setItem( BACKUP_KEY, JSON.stringify( state ) );
			} catch ( e ) {
				// Sin localStorage no hay respaldo, pero el resto funciona.
			}
		}

		api( '/quotes/' + id )
			.then( function ( cotiza ) {
				state.items = cotiza.items.map( function ( item ) {
					if ( item.libre ) {
						return {
							uid: nuevoUid(),
							libre: true,
							id: 0,
							name: item.name,
							price: item.price,
							basePrice: item.price,
							cost: item.cost || 0,
							qty: item.qty,
							stock: null,
							manageStock: false,
							image: ''
						};
					}

					return {
						uid: nuevoUid(),
						id: item.product_id,
						name: item.name,
						price: item.price,
						basePrice: item.price,
						qty: item.qty,
						stock: null,
						manageStock: false,
						image: '',
						// SIN ESTO se vende al precio del catálogo de hoy y no al
						// que se cotizó: el carrito solo manda el precio cuando la
						// línea viene marcada a mano.
						custom: true
					};
				} );

				state.discount = Number( cotiza.discount ) || 0;
				state.quoteId = cotiza.id;
				state.quoteNumber = cotiza.number;
				state.quoteCustomer = cotiza.customer_name || '';
				// Lo que la cotización traía, para saber después si el carrito
				// sigue siendo el de ella.
				state.quoteItems = clavesCarrito();
				el.discount.value = state.discount;

				if ( el.note && cotiza.note ) {
					el.note.value = cotiza.note;
				}

				render();
				avisarCotizaCargada();
			} )
			.catch( function ( error ) {
				notify( error.message, 'error' );
			} );
	}

	/**
	 * Aviso de que el carrito trae una cotización, con la salida para
	 * recuperar el carrito anterior.
	 */
	function avisarCotizaCargada() {
		var respaldo = null;

		try {
			respaldo = window.localStorage.getItem( BACKUP_KEY );
		} catch ( e ) {
			respaldo = null;
		}

		var html = '<h2>' + esc( 'Editando ' + state.quoteNumber ) + '</h2>' +
			'<p>' + esc( 'Cobra para registrarla como venta, o vuelve a guardarla para actualizarla.' ) + '</p>';

		if ( respaldo ) {
			html += '<p><button type="button" class="button" id="mipos-recuperar">' +
				esc( 'Recuperar el carrito anterior' ) + '</button></p>';
		}

		el.lastSale.innerHTML = html;
		el.lastSale.hidden = false;

		var boton = $( 'mipos-recuperar' );

		if ( boton ) {
			boton.addEventListener( 'click', recuperarCarrito );
		}
	}

	function recuperarCarrito() {
		try {
			var crudo = window.localStorage.getItem( BACKUP_KEY );

			if ( ! crudo ) {
				return;
			}

			var previo = JSON.parse( crudo );

			state.items = Array.isArray( previo.items ) ? previo.items : [];
			state.customer = previo.customer || null;
			state.discount = Number( previo.discount ) || 0;
			state.quoteId = Number( previo.quoteId ) || 0;
			state.quoteNumber = previo.quoteNumber || '';
			state.quoteCustomer = previo.quoteCustomer || '';
			state.quoteItems = Array.isArray( previo.quoteItems ) ? previo.quoteItems : [];
			state.cambio = previo.cambio || null;
			el.discount.value = state.discount;

			window.localStorage.removeItem( BACKUP_KEY );
			el.lastSale.hidden = true;
			render();
			notify( 'Carrito recuperado.', 'success' );
		} catch ( e ) {
			notify( 'No se pudo recuperar el carrito.', 'error' );
		}
	}

	/* ---------- botones de lo más vendido ---------- */

	/**
	 * Dibuja la rejilla con lo que vino calculado del servidor.
	 *
	 * Se pinta una sola vez al arrancar: el ranking no cambia mientras se
	 * vende, y repintarlo en cada `render()` haría parpadear los botones justo
	 * cuando el dedo va hacia uno.
	 */
	function renderRapidos() {
		var lista = cfg.rapidos || [];

		if ( ! el.rapidos || ! lista.length ) {
			return;
		}

		var html = '<span class="mipos-rapidos__rotulo">' +
			esc( i18n.quickTitle || 'Los que más vendes' ) + '</span>';

		lista.forEach( function ( producto ) {
			html += '<button type="button" class="mipos-rapido" data-product=\'' +
				esc( JSON.stringify( producto ) ) + '\'>' +
				miniatura( producto ) +
				'<span class="mipos-rapido__nombre">' + esc( producto.name ) + '</span>' +
				'<span class="mipos-rapido__precio">' + money( producto.price ) + '</span>' +
				'</button>';
		} );

		el.rapidos.innerHTML = html;
		el.rapidos.hidden = false;
	}

	/* ---------- ventas en espera ---------- */

	/**
	 * El almacén del navegador, o nada si no se puede tocar.
	 *
	 * En una ventana privada `localStorage` puede lanzar al TOCARLO, no solo
	 * venir vacío. Mismo resguardo que el borrador de Compras Productos.
	 *
	 * @return {Storage|null}
	 */
	function almacen() {
		try {
			return window.localStorage;
		} catch ( e ) {
			return null;
		}
	}

	/**
	 * Las ventas en espera guardadas.
	 *
	 * @return {Array}
	 */
	function leerEsperas() {
		var store = almacen();

		if ( ! store ) {
			return [];
		}

		try {
			var crudo = store.getItem( HOLDS_KEY );
			var lista = crudo ? JSON.parse( crudo ) : [];

			return Array.isArray( lista ) ? lista : [];
		} catch ( e ) {
			return [];
		}
	}

	/**
	 * Guarda la lista.
	 *
	 * @param {Array} lista Las esperas.
	 */
	function escribirEsperas( lista ) {
		var store = almacen();

		if ( ! store ) {
			return;
		}

		try {
			store.setItem( HOLDS_KEY, JSON.stringify( lista ) );
		} catch ( e ) {
			notify( i18n.holdNoRoom || 'No se pudo guardar la venta en espera.', 'error' );
		}
	}

	/**
	 * Aparta la venta de ahora y deja el mostrador libre.
	 */
	function dejarEnEspera() {
		if ( ! state.items.length ) {
			return;
		}

		var lista = leerEsperas();

		if ( lista.length >= MAX_ESPERAS ) {
			notify(
				( i18n.holdFull || 'Ya tienes %s ventas en espera. Retoma o descarta alguna.' )
					.replace( '%s', MAX_ESPERAS ),
				'error'
			);
			return;
		}

		var nombre = window.prompt(
			i18n.holdAsk || '¿Cómo la reconoces después? (ej: la señora del pan)',
			''
		);

		// Cancelar deja todo como estaba; un nombre vacío es válido y se
		// numera solo, porque en el mostrador no siempre hay tiempo de teclear.
		if ( null === nombre ) {
			return;
		}

		nombre = nombre.trim();

		lista.push( {
			id: 'e' + Date.now(),
			nombre: nombre || ( i18n.holdUnnamed || 'Venta %s' ).replace( '%s', lista.length + 1 ),
			cuando: Date.now(),
			// Copia profunda: si se guardara la referencia, seguir vendiendo
			// modificaría la venta apartada sin que nadie lo pidiera.
			state: JSON.parse( JSON.stringify( state ) ),
			cobro: datosCobro()
		} );

		escribirEsperas( lista );

		// El cliente y la forma de pago se van CON la venta apartada: si se
		// quedaran puestos, la del cliente siguiente saldría fiada a nombre del
		// anterior.
		limpiarVenta( { cliente: true, pago: true } );
		el.lastSale.hidden = true;
		render();
		enfocarEscaneo();
	}

	/**
	 * Vuelve a poner una venta apartada en el mostrador.
	 *
	 * @param {string} id Cuál.
	 */
	function retomarEspera( id ) {
		var lista = leerEsperas();
		var i;

		for ( i = 0; i < lista.length; i++ ) {
			if ( lista[ i ].id === id ) {
				break;
			}
		}

		if ( i === lista.length ) {
			return;
		}

		// Retomar REEMPLAZA lo que haya, igual que cargar una cotización. Si el
		// mostrador está ocupado hay que avisar, o se pierde una venta a medio
		// hacer sin que nadie la haya descartado.
		if ( state.items.length &&
			! window.confirm( i18n.holdReplace || 'Esto reemplaza el carrito de ahora. ¿Seguir?' ) ) {
			return;
		}

		var espera = lista[ i ];
		var previo = espera.state || {};

		// Campo por campo, como `restore()` y `recuperarCarrito()`: asignar el
		// objeto entero dejaría entrar lo que hubiera guardado una versión
		// anterior, con las claves que ya no existen.
		state.items = Array.isArray( previo.items ) ? previo.items : [];
		state.customer = previo.customer || null;
		state.discount = Number( previo.discount ) || 0;
		state.quoteId = Number( previo.quoteId ) || 0;
		state.quoteNumber = previo.quoteNumber || '';
		state.quoteCustomer = previo.quoteCustomer || '';
		state.quoteItems = Array.isArray( previo.quoteItems ) ? previo.quoteItems : [];
		state.cambio = previo.cambio || null;

		el.discount.value = state.discount;
		ponerDatosCobro( espera.cobro );

		lista.splice( i, 1 );
		escribirEsperas( lista );

		el.lastSale.hidden = true;
		render();
		enfocarEscaneo();
		notify( ( i18n.holdBack || 'Retomaste: %s' ).replace( '%s', espera.nombre ), 'success' );
	}

	/**
	 * Tira una venta apartada.
	 *
	 * @param {string} id Cuál.
	 */
	function descartarEspera( id ) {
		var lista = leerEsperas();
		var queda = [];
		var fuera = null;

		lista.forEach( function ( espera ) {
			if ( espera.id === id ) {
				fuera = espera;
			} else {
				queda.push( espera );
			}
		} );

		if ( ! fuera ) {
			return;
		}

		if ( ! window.confirm(
			( i18n.holdDrop || '¿Descartar "%s"? No se puede deshacer.' ).replace( '%s', fuera.nombre )
		) ) {
			return;
		}

		escribirEsperas( queda );
		renderEsperas();
	}

	/**
	 * Dibuja la tira de ventas apartadas.
	 */
	function renderEsperas() {
		if ( ! el.esperas ) {
			return;
		}

		var lista = leerEsperas();

		el.esperas.hidden = 0 === lista.length;

		if ( ! lista.length ) {
			el.esperas.innerHTML = '';
			return;
		}

		var fichas = '<span class="mipos-esperas__rotulo">' +
			esc( i18n.holdTitle || 'En espera' ) + '</span>';

		lista.forEach( function ( espera ) {
			// Productos distintos y no unidades: lo que sirve para reconocer la
			// venta que quedó esperando es cuántas cosas lleva, no cuántas de
			// cada una.
			var cuantos = ( espera.state && espera.state.items ) ? espera.state.items.length : 0;
			var detalle = 1 === cuantos ?
				( i18n.holdLine || '1 producto' ) :
				( i18n.holdLines || '%s productos' ).replace( '%s', cuantos );

			fichas += '<span class="mipos-espera">' +
				'<button type="button" class="mipos-espera__retomar" data-espera="' + esc( espera.id ) + '">' +
					esc( espera.nombre ) +
					' <small>' + esc( detalle ) + '</small>' +
				'</button>' +
				'<button type="button" class="mipos-espera__tirar" data-tirar="' + esc( espera.id ) + '" aria-label="' +
					esc( ( i18n.holdDropOne || 'Descartar %s' ).replace( '%s', espera.nombre ) ) + '">&times;</button>' +
			'</span>';
		} );

		el.esperas.innerHTML = fichas;
	}

	/**
	 * Deja el mostrador listo para la venta siguiente.
	 *
	 * Esto estaba escrito dos veces —al final de `checkout()` y en el botón
	 * "Vaciar carrito"— y ninguna limpiaba lo mismo: el cobro borraba la nota,
	 * el efectivo y la fecha; el botón, no. Con las ventas en espera serían
	 * TRES sitios que tienen que coincidir, así que primero se junta en uno.
	 *
	 * El cliente NO se suelta por defecto, y es a propósito: al cobrar queda
	 * puesto para la venta siguiente, que en el mostrador suele ser del mismo.
	 * Solo lo suelta quien pide `cliente: true` — poner una venta en espera,
	 * donde el cliente se va con ella.
	 *
	 * @param {Object} opciones cliente: soltar al cliente. pago: volver a efectivo.
	 */
	function limpiarVenta( opciones ) {
		opciones = opciones || {};

		state.items = [];
		state.discount = 0;
		state.cambio = null;
		soltarCotiza();

		el.discount.value = 0;
		el.cash.value = '';
		el.note.value = '';

		// El reparto de la venta anterior no sirve para la siguiente, ni siquiera
		// si la forma de pago se queda puesta: los montos eran de aquel total.
		if ( el.mixtoFilas ) {
			el.mixtoFilas.innerHTML = '';
		}

		// La fecha vuelve a hoy sola: dejarla puesta haría que la siguiente
		// venta también se fuera al pasado sin que nadie lo note.
		if ( el.fecha ) {
			el.fecha.value = hoy();
			renderFecha();
		}

		if ( opciones.cliente ) {
			state.customer = null;
		}

		if ( opciones.pago ) {
			ponerMetodo( 'cash' );
		}
	}

	/**
	 * Deja de estar editando una cotización.
	 */
	function soltarCotiza() {
		state.quoteId = 0;
		state.quoteNumber = '';
		state.quoteCustomer = '';
		state.quoteItems = [];
	}

	/**
	 * La identidad de una línea para comparar carritos.
	 *
	 * El producto, o el nombre si es un cobro libre: un cobro libre no tiene id
	 * y dos escritos igual son el mismo para esto.
	 *
	 * @param {Object} item Línea del carrito.
	 * @return {string}
	 */
	function claveLinea( item ) {
		return item.libre
			? 'libre:' + String( item.name || '' ).trim().toLowerCase()
			: 'p:' + item.id;
	}

	/**
	 * Los productos que hay ahora en el carrito, sin repetir.
	 *
	 * @return {Array}
	 */
	function clavesCarrito() {
		var claves = [];

		state.items.forEach( function ( item ) {
			var clave = claveLinea( item );

			if ( claves.indexOf( clave ) === -1 ) {
				claves.push( clave );
			}
		} );

		return claves;
	}

	/**
	 * ¿El carrito dejó de ser el de la cotización que trae enganchada?
	 *
	 * Solo mira si **apareció** algo que ella no tenía. Quitar líneas o cambiar
	 * cantidades no la suelta: vender cuatro de las cinco cámaras cotizadas
	 * sigue siendo cerrar esa cotización.
	 *
	 * Con `quoteItems` vacío —un carrito guardado por una versión anterior—
	 * devuelve false y manda la red del servidor, que no la marca si la venta no
	 * lleva ni uno de sus productos.
	 *
	 * @return {boolean}
	 */
	function carritoDiverge() {
		if ( ! Array.isArray( state.quoteItems ) || ! state.quoteItems.length ) {
			return false;
		}

		return state.items.some( function ( item ) {
			return state.quoteItems.indexOf( claveLinea( item ) ) === -1;
		} );
	}

	/* ---------- líneas para el servidor ---------- */

	/**
	 * Las líneas del carrito tal como las espera el servidor.
	 *
	 * La usan el cobro y la cotización: escribir el mapeo dos veces es pedir
	 * que se separen el día que cambie el formato.
	 *
	 * La bandera `libre` va explícita, no deducida de `product_id == 0`: el
	 * servidor rechaza los items sin producto válido, y esa red de seguridad
	 * (carritos viejos que apuntan a productos borrados) tiene que seguir en
	 * pie para todo lo demás.
	 */
	function lineasParaServidor() {
		return state.items.map( function ( item ) {
			if ( item.libre ) {
				return {
					libre: true,
					name: item.name,
					qty: item.qty,
					price: item.price,
					cost: item.cost || 0
				};
			}

			return {
				product_id: item.id,
				qty: item.qty,
				// Solo se envía el precio si el cajero lo cambió a mano.
				price: item.custom ? item.price : ''
			};
		} );
	}

	/* ---------- cotización ---------- */

	function abrirCotiza() {
		if ( ! state.items.length ) {
			return;
		}

		var sums = totals();

		el.cotizaResumen.textContent = state.items.length + ' ' +
			( 1 === state.items.length ? 'artículo' : 'artículos' ) + ' · ' + money( sums.total );
		// Al editar manda el nombre que ya tenía la cotización, que puede no
		// ser un cliente del sistema.
		el.cotizaCliente.value = state.quoteCustomer ||
			( state.customer ? state.customer.name : '' );
		el.cotizaNota.value = el.note.value || '';
		el.cotizaModal.hidden = false;
		el.cotizaCliente.focus();
	}

	function cerrarCotiza() {
		el.cotizaModal.hidden = true;
		enfocarEscaneo();
	}

	function guardarCotiza() {
		var sums = totals();
		var etiqueta = el.cotizaSave.textContent;

		el.cotizaSave.disabled = true;
		el.cotizaSave.textContent = '…';

		api( state.quoteId ? '/quotes/' + state.quoteId : '/quotes', {
			method: 'POST',
			body: {
				items: lineasParaServidor(),
				customer_id: state.customer ? state.customer.id : 0,
				customer_name: el.cotizaCliente.value,
				discount: sums.discount,
				note: el.cotizaNota.value,
				valid_days: Number( el.cotizaDias.value ) || 0
			}
		} )
			.then( function ( cotiza ) {
				var actualizada = state.quoteId === cotiza.id;

				cerrarCotiza();
				state.quoteId = cotiza.id;
				state.quoteNumber = cotiza.number;
				state.quoteCustomer = cotiza.customer_name || '';
				// Guardar deja la cotización enganchada al carrito con el que se
				// guardó: si después se le cambian los productos, se suelta sola.
				state.quoteItems = clavesCarrito();
				mostrarCotiza( cotiza );
				render();

				// El carrito NO se vacía: lo más común es cotizar y acto
				// seguido cobrar lo mismo.
				notify(
					cotiza.number + ' — ' + ( actualizada ? 'cotización actualizada' : 'cotización guardada' ),
					'success'
				);
			} )
			.catch( function ( error ) {
				notify( error.message, 'error' );
			} )
			.then( function () {
				el.cotizaSave.disabled = false;
				el.cotizaSave.textContent = etiqueta;
			} );
	}

	function mostrarCotiza( cotiza ) {
		var html = '<h2>' + esc( 'Cotización' ) + ' ' + esc( cotiza.number ) + '</h2>' +
			'<p><strong>' + money( cotiza.total ) + '</strong>';

		if ( cotiza.customer_name ) {
			html += ' · ' + esc( cotiza.customer_name );
		}

		if ( cotiza.valid_until ) {
			html += ' · válida hasta ' + esc( cotiza.valid_until );
		}

		html += '</p>';

		if ( cotiza.doc_url ) {
			html += '<p><a class="button" href="' + esc( cotiza.doc_url ) + '" target="_blank" rel="noopener">' +
				esc( 'Ver el documento' ) + '</a></p>';
		}

		el.lastSale.innerHTML = html;
		el.lastSale.hidden = false;
	}

	/* ---------- cobro libre ---------- */

	/**
	 * Una línea escrita a mano, sin producto de WooCommerce.
	 *
	 * No pasa por `addProduct()` a propósito: esa función fusiona por id de
	 * producto, y dos cobros libres distintos jamás deben fusionarse. Como esta
	 * línea nunca entra por ahí, no hay ninguna regla que recordar.
	 *
	 * `stock`, `manageStock` e `image` van con valores neutros para no tener
	 * que ramificar `render()`: la miniatura vacía y el aviso de stock ya saben
	 * qué hacer con null y false.
	 */
	function agregarLibre( nombre, precio, cantidad, costo ) {
		state.items.push( {
			uid: nuevoUid(),
			libre: true,
			id: 0,
			name: nombre,
			price: precio,
			basePrice: precio,
			cost: costo,
			qty: cantidad,
			stock: null,
			manageStock: false,
			image: ''
		} );

		render();
	}

	function abrirLibre() {
		el.libreNombre.value = '';
		el.librePrecio.value = '';
		el.libreCosto.value = '';
		el.libreQty.value = 1;
		el.libreModal.hidden = false;
		el.libreNombre.focus();
	}

	function cerrarLibre() {
		el.libreModal.hidden = true;
		enfocarEscaneo();
	}

	function guardarLibre() {
		var nombre = String( el.libreNombre.value || '' ).trim();
		var precio = Number( el.librePrecio.value );
		var cantidad = Number( el.libreQty.value );

		if ( ! nombre ) {
			notify( 'Escribe qué se está cobrando.', 'error' );
			el.libreNombre.focus();
			return;
		}

		if ( ! ( precio >= 0 ) ) {
			notify( 'Ponle un precio.', 'error' );
			el.librePrecio.focus();
			return;
		}

		if ( ! ( cantidad > 0 ) ) {
			notify( 'La cantidad tiene que ser mayor que cero.', 'error' );
			el.libreQty.focus();
			return;
		}

		agregarLibre( nombre, precio, cantidad, Number( el.libreCosto.value ) || 0 );
		cerrarLibre();
		notify( nombre + ' — agregado al carrito', 'success' );
	}

	/* ---------- cambio de producto ----------
	 *
	 * Primero se carga lo que trae de vuelta (de una boleta vieja) y después se
	 * escanea lo que se lleva, que es el orden en que pasa en el mostrador. Las
	 * dos mitades viajan juntas al cobrar: el servidor registra la devolución y
	 * la venta en la misma operación, o no registra ninguna.
	 */

	// La boleta que se está mirando en la ventanita, antes de aceptarla.
	var cambioVenta = null;

	function abrirCambio() {
		cambioVenta = null;
		el.cambioAviso.textContent = '';
		el.cambioVenta.hidden = true;
		el.cambioOk.disabled = true;
		el.cambioModal.hidden = false;
		el.cambioNum.value = state.cambio ? state.cambio.numero : '';
		el.cambioNum.focus();
		el.cambioNum.select();
	}

	function cerrarCambio() {
		el.cambioModal.hidden = true;
	}

	/**
	 * Lo que se le abona por lo que trae, con lo marcado ahora mismo.
	 *
	 * @return {number} El monto.
	 */
	function cambioSuma() {
		var suma = 0;

		if ( ! cambioVenta ) {
			return 0;
		}

		Array.prototype.forEach.call( el.cambioFilas.querySelectorAll( '[data-precio]' ), function ( campo ) {
			var cantidad = Math.max( 0, Number( campo.value ) || 0 );
			var tope = Number( campo.getAttribute( 'max' ) ) || 0;

			// El navegador solo avisa del `max` al enviar un formulario, y acá no
			// hay formulario: se corrige al escribir, que es cuando la cifra de
			// abajo tiene que ser verdad.
			if ( cantidad > tope ) {
				cantidad = tope;
				campo.value = tope;
			}

			suma += cantidad * ( Number( campo.getAttribute( 'data-precio' ) ) || 0 );
		} );

		return Math.round( suma );
	}

	function pintarCambioTotal() {
		var suma = cambioSuma();

		el.cambioTotal.textContent = suma > 0 ? money( suma ) : '—';
		el.cambioOk.disabled = suma <= 0;
	}

	function buscarBoleta() {
		var numero = Number( el.cambioNum.value ) || 0;

		if ( numero <= 0 ) {
			el.cambioAviso.textContent = i18n.cambioNumero || 'Escribe el número de la boleta.';
			return;
		}

		el.cambioBuscar.disabled = true;
		el.cambioAviso.textContent = i18n.searching || 'Buscando…';

		api( '/returnable/' + numero )
			.then( function ( venta ) {
				cambioVenta = venta;

				var filas = '';

				venta.lineas.forEach( function ( linea ) {
					// Las líneas sin nada por devolver se muestran igual, en gris:
					// esconderlas haría pensar que la boleta no traía eso.
					filas += '<tr>' +
						'<td>' + esc( linea.nombre ) + '<span class="mipos-hint"> ' + money( linea.precio ) + ' c/u</span></td>' +
						'<td class="mipos-cambio-num">' + esc( linea.quedan ) + '</td>' +
						'<td class="mipos-cambio-num">' +
						( linea.quedan > 0 ?
							'<input type="number" min="0" step="any" inputmode="decimal" value="0" max="' + esc( linea.quedan ) + '" data-item="' + esc( linea.item_id ) + '" data-precio="' + esc( linea.precio ) + '">' :
							'<span class="mipos-hint">' + esc( i18n.cambioDevuelta || 'ya devuelta' ) + '</span>' ) +
						'</td>' +
						'</tr>';
				} );

				el.cambioFilas.innerHTML = filas;
				el.cambioDatos.textContent = ( i18n.cambioBoleta || 'Boleta' ) + ' #' + venta.number +
					( venta.fecha ? ' · ' + venta.fecha : '' ) +
					( venta.cliente ? ' · ' + venta.cliente : '' );
				el.cambioVenta.hidden = false;
				el.cambioAviso.textContent = '';

				pintarCambioTotal();

				var primero = el.cambioFilas.querySelector( 'input[data-item]' );

				if ( primero ) {
					primero.focus();
					primero.select();
				}
			} )
			.catch( function ( error ) {
				cambioVenta = null;
				el.cambioVenta.hidden = true;
				el.cambioOk.disabled = true;
				el.cambioAviso.textContent = error.message;
			} )
			.then( function () {
				el.cambioBuscar.disabled = false;
			} );
	}

	function cargarCambio() {
		var suma = cambioSuma();

		if ( ! cambioVenta || suma <= 0 ) {
			return;
		}

		var lines = {};

		Array.prototype.forEach.call( el.cambioFilas.querySelectorAll( '[data-item]' ), function ( campo ) {
			var cantidad = Math.max( 0, Number( campo.value ) || 0 );

			if ( cantidad > 0 ) {
				lines[ campo.getAttribute( 'data-item' ) ] = cantidad;
			}
		} );

		var stock = document.querySelector( 'input[name="mipos_cambio_stock"]:checked' );

		state.cambio = {
			orderId: cambioVenta.id,
			numero: cambioVenta.number,
			lines: lines,
			stock: stock ? stock.value : 'vuelve',
			monto: suma
		};

		cerrarCambio();
		render();
		notify( ( i18n.cambioCargado || 'Cambio cargado' ) + ': ' + money( suma ) + ' · ' + ( i18n.cambioAhora || 'ahora escanea lo que se lleva' ), 'ok' );
		enfocarEscaneo();
	}

	/* ---------- abono del fiado ---------- */

	function metodoAbono() {
		var marcado = document.querySelector( 'input[name="mipos_pay_method"]:checked' );
		return marcado ? marcado.value : 'cash';
	}

	/**
	 * Vuelto del abono. Solo en efectivo: en los otros medios se asume que el
	 * monto es exacto, porque no hay vuelto que dar.
	 */
	function renderVuelto() {
		if ( ! el.payChange ) {
			return;
		}

		var deuda = state.customer ? Number( state.customer.balance ) || 0 : 0;
		var entrega = Number( el.payAmount.value ) || 0;
		var sobra = Math.round( ( entrega - deuda ) * 100 ) / 100;

		if ( 'cash' !== metodoAbono() ) {
			el.payChange.textContent = sobra > 0 ?
				( i18n.payExact || 'Con este medio de pago el monto debe ser exacto.' ) :
				'';
			return;
		}

		el.payChange.textContent = sobra > 0 ?
			( i18n.change || 'Vuelto' ) + ': ' + money( sobra ) :
			'';
	}


	/* ---------- prestar plata ----------

	   Es el reverso del abono: en vez de bajar la deuda, la sube. La diferencia
	   con un fiado normal es que no hay mercadería de por medio y que, en
	   efectivo, la plata sale del cajón — por eso se guarda el medio.        */

	// Los montos que se prestan de verdad en el mostrador.
	var MONTOS_PRESTAMO = [ 5000, 10000, 20000 ];

	function metodoPrestamo() {
		var elegido = document.querySelector( 'input[name="mipos_loan_method"]:checked' );

		return elegido ? elegido.value : 'cash';
	}

	function pintarRapidos() {
		if ( ! el.loanRapidos ) {
			return;
		}

		var html = '';

		MONTOS_PRESTAMO.forEach( function ( monto ) {
			html += '<button type="button" class="button button-small" data-monto="' + monto + '">' +
				money( monto ) + '</button>';
		} );

		el.loanRapidos.innerHTML = html;
	}

	function abrirPrestamo() {
		if ( ! state.customer ) {
			return;
		}

		var linea = state.customer.name;

		if ( state.customer.balance > 0 ) {
			linea += ' · ' + ( i18n.owes || 'debe' ) + ' ' + money( state.customer.balance );
		}

		el.loanWho.textContent = linea;
		el.loanAmount.value = '';
		el.loanNote.value = '';

		// La fecha vuelve a hoy en cada apertura, y el tope se recalcula acá y no
		// en el HTML: la página puede llevar horas abierta y haber cambiado el día.
		if ( el.loanFecha ) {
			el.loanFecha.max = hoy();
			el.loanFecha.value = hoy();
			renderFechaPrestamo();
		}

		// El cupo, que es lo que decide si el préstamo va a pasar.
		el.loanSaldo.textContent = ( null === state.customer.credit_available || undefined === state.customer.credit_available )
			? ( i18n.creditNoCap || 'Fiado sin tope.' )
			: ( i18n.creditLeft || 'Cupo disponible: %s' ).replace( '%s', money( state.customer.credit_available ) );

		el.loanModal.hidden = false;
		el.loanAmount.focus();
	}

	function cerrarPrestamo() {
		el.loanModal.hidden = true;
	}

	function guardarPrestamo() {
		var monto = Number( el.loanAmount.value ) || 0;

		if ( monto <= 0 ) {
			notify( i18n.loanAmountNeeded || 'Escribe cuánto le prestas.', 'error' );
			return;
		}

		el.loanSave.disabled = true;
		el.loanSave.textContent = '…';

		api( '/loans', {
			method: 'POST',
			body: {
				customer_id: state.customer.id,
				amount: monto,
				method: metodoPrestamo(),
				note: el.loanNote.value,
				date: fechaPuesta( el.loanFecha )
			}
		} )
			.then( function ( prestamo ) {
				state.customer.balance = prestamo.new_balance;

				// El cupo baja con lo prestado, igual que al fiar.
				if ( null !== state.customer.credit_available && undefined !== state.customer.credit_available ) {
					state.customer.credit_available = Number( state.customer.credit_available ) - Number( prestamo.amount );
				}

				var texto = ( i18n.loanDone || 'Préstamo registrado' ) + ': ' + money( prestamo.amount ) +
					' · ' + ( i18n.balanceAfter || 'Saldo del cliente' ) + ': ' + money( prestamo.new_balance );

				// Si quedó fechado hacia atrás hay que decirlo: es lo que explica que
				// no aparezca en el corte de hoy.
				if ( prestamo.date ) {
					texto += ' · con fecha ' + prestamo.date;
				}

				cerrarPrestamo();
				notify( texto, 'ok' );
				render();
			} )
			.catch( function ( error ) {
				notify( error.message, 'error' );
			} )
			.then( function () {
				el.loanSave.disabled = false;
				el.loanSave.textContent = i18n.saveLoan || 'Registrar préstamo';
			} );
	}

	function abrirAbono() {
		if ( ! state.customer || ! ( state.customer.balance > 0 ) ) {
			return;
		}

		el.payWho.textContent = state.customer.name + ' · ' +
			( i18n.owes || 'debe' ) + ' ' + money( state.customer.balance );
		el.payAmount.value = state.customer.balance;
		el.payNote.value = '';

		// El día vuelve a hoy en cada apertura, igual que en el préstamo.
		if ( el.payFecha ) {
			el.payFecha.max = hoy();
			el.payFecha.value = hoy();
			renderFechaAbono();
		}

		renderVuelto();
		el.payModal.hidden = false;
		el.payAmount.focus();
		el.payAmount.select();
	}

	function cerrarAbono() {
		el.payModal.hidden = true;
	}

	function guardarAbono() {
		var monto = Number( el.payAmount.value ) || 0;

		if ( monto <= 0 ) {
			notify( i18n.payAmountNeeded || 'Escribe el monto del abono.', 'error' );
			return;
		}

		el.paySave.disabled = true;
		el.paySave.textContent = '…';

		api( '/payments', {
			method: 'POST',
			body: {
				customer_id: state.customer.id,
				amount: monto,
				method: metodoAbono(),
				note: el.payNote.value,
				date: fechaPuesta( el.payFecha )
			}
		} )
			.then( function ( abono ) {
				state.customer.balance = abono.new_balance;

				// El cupo disponible sube junto con la deuda que se bajó.
				if ( null !== state.customer.credit_available && undefined !== state.customer.credit_available ) {
					state.customer.credit_available = Number( state.customer.credit_available ) + Number( abono.amount );
				}

				var aviso = ( i18n.paymentDone || 'Abono registrado' ) + ': ' + money( abono.amount );

				if ( abono.change > 0 ) {
					aviso += ' · ' + ( i18n.giveChange || 'Entrega de vuelto' ) + ' ' + money( abono.change );
				}

				aviso += ' · ' + ( i18n.balanceAfter || 'Saldo del cliente' ) + ': ' + money( abono.new_balance );

				// Si quedó fechado hacia atrás hay que decirlo: es lo que explica que
				// no aparezca en el corte de hoy.
				if ( abono.date ) {
					aviso += ' · con fecha ' + abono.date;
				}

				cerrarAbono();
				notify( aviso, 'ok' );
				render();

				// Misma regla que la boleta de una venta: se imprime solo si la
				// caja está puesta en auto-imprimir y nunca desde el teléfono,
				// donde la térmica no está y el diálogo solo tapa la pantalla.
				// En la tienda, además, imprimir es lo que abre el cajón.
				if ( cfg.autoPrint && ! esTactil && abono.receipt_url ) {
					printInBackground( abono.receipt_url );
				}

				// Después de render(): si el carrito quedó vacío con una
				// cotización cargada, render() limpia este mismo recuadro.
				showPayment( abono );
			} )
			.catch( function ( error ) {
				notify( error.message, 'error' );
			} )
			.then( function () {
				el.paySave.disabled = false;
				el.paySave.textContent = i18n.savePayment || 'Registrar abono';
			} );
	}

	function renderChange() {
		var method = paymentMethod();
		var partes = MIXTO === method ? leerPartes() : null;
		// La casilla aparece en cuanto hay efectivo de por medio, aunque todavía
		// no tenga monto: si dependiera del monto, escribir en ella la haría
		// aparecer y desaparecer sola.
		var hayEfectivo = partes ? llevaMetodo( partes, 'cash' ) : 'cash' === method;

		el.cashField.hidden = ! hayEfectivo;

		if ( ! hayEfectivo ) {
			el.change.textContent = '';
			return;
		}

		var received = Number( el.cash.value ) || 0;
		// Contra lo que se paga EN EFECTIVO. En una venta normal es lo que hay que
		// pagar —que en un cambio no es el total—, y en una repartida es su fila
		// de efectivo. El servidor calcula lo mismo, con las partes que le llegan.
		// Contra lo que se COBRA, que con el redondeo puesto no es lo que vale la
		// venta: si el vuelto se calculara contra el total, entregaría $10 de más
		// en cada venta redondeada.
		var total = partes ? parteDe( partes, 'cash' ) : totals().cobrar;

		el.change.textContent = received > 0 && received >= total ?
			( i18n.change || 'Vuelto' ) + ': ' + money( received - total ) : '';
	}

	if ( el.cotizaSoltar ) {
		el.cotizaSoltar.addEventListener( 'click', function () {
			var numero = state.quoteNumber;

			soltarCotiza();
			el.lastSale.hidden = true;
			render();
			notify( ( i18n.cotizaSoltada || '%s queda como estaba: esta venta no la cierra.' ).replace( '%s', numero ), 'info' );
		} );
	}

	/* ---------- escaneo y búsqueda ---------- */

	function handleScan( code ) {
		if ( ! code ) {
			return;
		}

		el.results.hidden = true;

		api( '/lookup', { params: { code: code } } )
			.then( function ( product ) {
				addProduct( product );
				el.scan.value = '';
				enfocarEscaneo();
			} )
			.catch( function ( error ) {
				if ( code.length >= 2 ) {
					searchProducts( code, error.message );
				} else {
					notify( error.message, 'error' );
				}
			} );
	}


	/**
	 * Leer el código con la cámara del teléfono.
	 *
	 * No es el mismo camino que el del lector: acá no se cae a la búsqueda por
	 * nombre cuando el código no existe, porque dentro de la cámara no hay una
	 * lista donde elegir. Se dice encima del vídeo y se sigue apuntando.
	 *
	 * Volver a escanear el mismo producto suma una unidad — `addProduct` ya lo
	 * hace —, que es cómo se cargan varias del mismo artículo sin tocar la
	 * pantalla.
	 */
	function escanearConCamara() {
		window.MIPOS_SCANNER.abrir( function ( codigo ) {
			return api( '/lookup', { params: { code: codigo } } )
				.then( function ( product ) {
					addProduct( product );

					// El campo queda limpio: al cerrar la cámara no debe quedar
					// un código a medio escribir esperando un Enter.
					el.scan.value = '';
					el.results.hidden = true;

					// El nombre y cuántas van encima del vídeo: es la única
					// forma de saber qué entró sin bajar la vista al carrito, y
					// deja ver de una que apuntar dos veces al mismo suma otra
					// unidad en vez de dejarlo pasado por alto.
					var linea = null;

					state.items.forEach( function ( item ) {
						if ( item.id === product.id ) {
							linea = item;
						}
					} );

					if ( linea && Number( linea.qty ) > 1 ) {
						return product.name + ' · ' +
							( i18n.inCart || '%s en el carrito' ).replace( '%s', linea.qty );
					}

					return product.name;
				} )
				.catch( function ( error ) {
					return error.message;
				} );
		} );
	}

	function searchProducts( term, fallbackMessage ) {
		api( '/search', { params: { term: term } } )
			.then( function ( products ) {
				if ( ! products.length ) {
					notify( fallbackMessage || i18n.noResults, 'error' );
					el.results.hidden = true;
					return;
				}

				var html = '';

				products.forEach( function ( product ) {
					html += '<button type="button" class="mipos-result mipos-result--producto" data-product=\'' +
						esc( JSON.stringify( product ) ) + '\'>' +
						miniatura( product ) +
						'<span class="mipos-result__name">' + esc( product.name ) + '</span>' +
						'<span class="mipos-result__meta">' + esc( product.barcode || product.sku || '' ) +
						( null === product.stock ? '' : ' · stock ' + esc( product.stock ) ) + '</span>' +
						'<span class="mipos-result__price">' + money( product.price ) + '</span>' +
						'</button>';
				} );

				el.results.innerHTML = html;
				el.results.hidden = false;
			} )
			.catch( function ( error ) {
				notify( error.message, 'error' );
			} );
	}

	/* ---------- clientes ---------- */

	var customerTimer = null;

	function searchCustomers( term ) {
		api( '/customers', { params: { search: term } } )
			.then( function ( customers ) {
				if ( ! customers.length ) {
					el.customerResults.innerHTML = '<p class="mipos-empty">' + esc( i18n.noResults ) + '</p>';
					el.customerResults.hidden = false;
					return;
				}

				var html = '';

				customers.forEach( function ( customer ) {
					html += '<button type="button" class="mipos-result" data-customer=\'' +
						esc( JSON.stringify( customer ) ) + '\'>' +
						'<span class="mipos-result__name">' + esc( customer.name ) + '</span>' +
						'<span class="mipos-result__meta">' + esc( customer.phone || '' ) +
						( customer.balance > 0 ? ' · debe ' + money( customer.balance ) : '' ) + '</span>' +
						'</button>';
				} );

				el.customerResults.innerHTML = html;
				el.customerResults.hidden = false;
			} )
			.catch( function ( error ) {
				notify( error.message, 'error' );
			} );
	}

	function selectCustomer( customer ) {
		state.customer = customer;
		el.customerResults.hidden = true;
		el.customerSearch.value = '';
		render();
	}

	/* ---------- día de la venta ---------- */

	function hoy() {
		var d = new Date();
		var mes = String( d.getMonth() + 1 );
		var dia = String( d.getDate() );

		return d.getFullYear() + '-' +
			( mes.length < 2 ? '0' + mes : mes ) + '-' +
			( dia.length < 2 ? '0' + dia : dia );
	}

	/**
	 * La fecha de un campo, o cadena vacía si es la de hoy.
	 *
	 * Devolver vacío cuando es hoy deja el camino de siempre intacto: el
	 * servidor no toca la fecha y todo sigue como estaba.
	 */
	function fechaPuesta( campo ) {
		if ( ! campo || ! campo.value || campo.value === hoy() ) {
			return '';
		}

		return campo.value;
	}

	function fechaElegida() {
		return fechaPuesta( el.fecha );
	}

	/**
	 * Deja claro cuándo algo NO es de hoy: es lo que después explica por qué no
	 * aparece en el corte de la jornada.
	 */
	function avisarFecha( campo, aviso, plantilla ) {
		if ( ! aviso ) {
			return;
		}

		var elegida = fechaPuesta( campo );

		aviso.hidden = ! elegida;
		aviso.textContent = elegida ? plantilla.replace( '%s', elegida ) : '';
	}

	function renderFecha() {
		avisarFecha( el.fecha, el.fechaAviso, 'Esta venta se va a registrar con fecha %s, no hoy.' );
	}

	function renderFechaPrestamo() {
		avisarFecha( el.loanFecha, el.loanFechaAviso, 'Este préstamo se va a registrar con fecha %s, no hoy.' );
	}

	function renderFechaAbono() {
		avisarFecha( el.payFecha, el.payFechaAviso, 'Este abono se va a registrar con fecha %s, no hoy.' );
	}

	/* ---------- cobro ---------- */

	function checkout() {
		var method = paymentMethod();
		var sums = totals();
		var partes = MIXTO === method ? leerPartes() : null;

		if ( ! state.items.length ) {
			return;
		}

		if ( partes && ! mixtoValido() ) {
			notify( i18n.mixedInvalid || 'Reparte el total exacto de la venta entre las formas de pago.', 'error' );
			return;
		}

		// Cualquier parte fiada necesita cliente, igual que una venta fiada
		// entera: sin cliente no hay a quién cobrarle.
		var vaFiado = partes ? llevaMetodo( partes, 'fiado' ) : 'fiado' === method;

		if ( vaFiado && ! state.customer ) {
			notify( i18n.creditNeeds, 'error' );
			return;
		}

		var label = el.checkout.textContent;

		// En las ventas fiadas no entra plata a la caja. Si el cajón de dinero
		// cuelga de la impresora, no imprimir es también no abrirlo.
		//
		// Desde el teléfono tampoco se imprime solo: la térmica cuelga del
		// computador, así que el diálogo de impresión no haría más que tapar la
		// pantalla (y bloquear el JS de la pestaña). El botón "Imprimir boleta"
		// de la venta recién hecha sigue estando.
		// En una venta repartida sí entra plata al cajón —su parte en efectivo—,
		// así que se imprime y el cajón se abre. Lo que no imprime solo es la
		// venta fiada ENTERA, donde no entró nada.
		var willPrint = cfg.autoPrint && ( ! vaFiado || partes || cfg.autoPrintCredit ) && ! esTactil;

		el.checkout.disabled = true;
		el.checkout.textContent = '…';

		api( '/checkout', {
			method: 'POST',
			body: {
				items: lineasParaServidor(),
				// Va en la misma petición a propósito: el servidor registra la
				// devolución y la venta juntas, o no registra ninguna.
				cambio: state.cambio ? {
					order_id: state.cambio.orderId,
					lines: state.cambio.lines,
					stock: state.cambio.stock
				} : null,
				customer_id: state.customer ? state.customer.id : 0,
				payment_method: method,
				// Vacío en el camino de todos los días. Con partes, el servidor las
				// valida otra vez —suma, medios repetidos, montos— porque un botón
				// deshabilitado no es una validación.
				payments: partes,
				discount: sums.discount,
				note: el.note.value,
				cash_received: Number( el.cash.value ) || 0,
				// Llega hasta `mipos_sale_created` y marca la cotización como
				// vendida, sin que MIPOS_Order::create() sepa de cotizaciones.
				quote_id: state.quoteId || 0,
				// Solo viaja si el cajero la cambió: el camino de todos los días
				// manda cadena vacía y el servidor pone la hora de ahora.
				date: fechaElegida()
			}
		} )
			.then( function ( order ) {
				if ( willPrint && order.receipt_url ) {
					printInBackground( order.receipt_url );
				}

				showSale( order );
				limpiarVenta();

				if ( order.is_credit && state.customer ) {
					state.customer.balance = order.customer_balance;
				}

				render();
				enfocarEscaneo();
			} )
			.catch( function ( error ) {
				notify( error.message, 'error' );
			} )
			.then( function () {
				el.checkout.disabled = 0 === state.items.length;
				el.checkout.textContent = label;
			} );
	}

	function showSale( order ) {
		var lines = '<h2>' + esc( i18n.saleDone ) + ' #' + esc( order.number ) + '</h2>' +
			'<p><strong>' + money( order.total ) + '</strong> · ' + esc( order.payment_title );

		if ( order.cambio ) {
			// Lo primero que se mira después de un cambio: cuánto se le abonó y
			// cuánto había que cobrarle. El total de arriba es lo que vale la
			// venta, que en un cambio no es lo que pasó de mano.
			lines += ' · ' + esc( i18n.cambioTrae || 'Trae de la boleta' ) + ' #' + esc( order.cambio.numero ) +
				' −' + money( order.cambio.monto ) +
				' · ' + ( order.cambio.vuelta > 0 ?
					esc( i18n.cambioDevolver || 'A devolver' ) + ' ' + money( order.cambio.vuelta ) :
					esc( i18n.cambioPagar || 'A pagar' ) + ' ' + money( order.cambio.pagar ) );
		}

		if ( order.payments && order.payments.length > 1 ) {
			// El reparto, con sus montos: es lo primero que se mira para saber
			// cuánto hay que haber recibido por cada lado.
			lines += ' · ' + order.payments.map( function ( parte ) {
				return esc( parte.label ) + ' ' + money( parte.amount );
			} ).join( ' + ' );
		}

		if ( order.change > 0 ) {
			lines += ' · ' + esc( i18n.change ) + ' ' + money( order.change );
		}

		if ( order.is_credit ) {
			if ( order.payments && order.payments.length > 1 ) {
				lines += ' · ' + ( i18n.mixedCredit || 'Quedan fiados %s' ).replace( '%s', money( order.credit_amount ) );
			}

			lines += ' · ' + esc( i18n.balanceAfter ) + ': ' + money( order.customer_balance );
		}

		lines += '</p><p>' +
			'<button type="button" class="button" id="mipos-print">Imprimir boleta</button> ' +
			'<a class="button" href="' + esc( order.edit_url ) + '" target="_blank" rel="noopener">Ver pedido</a>' +
			'</p>';

		el.lastSale.innerHTML = lines;
		el.lastSale.hidden = false;

		notify( i18n.saleDone + ' #' + order.number, 'success' );

		var printButton = $( 'mipos-print' );

		if ( printButton ) {
			printButton.addEventListener( 'click', function () {
				printReceipt( order );
			} );
		}
	}

	function printReceipt( order ) {
		if ( ! order.receipt_url ) {
			return;
		}

		window.open( order.receipt_url, 'mipos_receipt', 'width=400,height=680' );
	}

	/**
	 * Deja a la vista el abono recién registrado, con su comprobante.
	 *
	 * El aviso de arriba se borra solo a los pocos segundos; esto se queda hasta
	 * la próxima venta, que es el tiempo que tarda el cliente en pedir "¿me das
	 * un papelito?".
	 *
	 * @param {Object} abono Lo que devolvió /payments.
	 */
	function showPayment( abono ) {
		if ( ! abono.receipt_url ) {
			return;
		}

		var lines = '<h2>' + esc( i18n.paymentDone || 'Abono registrado' ) + '</h2>' +
			'<p><strong>' + money( abono.amount ) + '</strong>';

		if ( abono.change > 0 ) {
			lines += ' · ' + esc( i18n.giveChange || 'entrega de vuelto' ) + ' ' + money( abono.change );
		}

		lines += ' · ' + esc( i18n.balanceAfter || 'Saldo del cliente' ) + ': ' + money( abono.new_balance ) +
			'</p><p>' +
			'<button type="button" class="button" id="mipos-print-abono">' +
			esc( i18n.printPayment || 'Imprimir comprobante' ) + '</button>' +
			'</p>';

		el.lastSale.innerHTML = lines;
		el.lastSale.hidden = false;

		var boton = $( 'mipos-print-abono' );

		if ( boton ) {
			boton.addEventListener( 'click', function () {
				printInBackground( abono.receipt_url );
			} );
		}
	}

	// Imprime sin abrir ninguna ventana: la boleta se carga en un marco
	// escondido y ese marco se manda a imprimir solo. El cajero no ve nada más
	// que el diálogo de impresión del navegador.
	function printInBackground( url ) {
		// Si el marco escondido da problemas con la impresora, se puede volver
		// a la ventana aparte desde Ajustes.
		if ( 'window' === cfg.printMode ) {
			window.open( url, 'mipos_receipt', 'width=400,height=680' );
			return;
		}

		var frame = document.getElementById( 'mipos-print-frame' );

		if ( ! frame ) {
			frame = document.createElement( 'iframe' );
			frame.id = 'mipos-print-frame';
			frame.setAttribute( 'aria-hidden', 'true' );
			frame.setAttribute( 'tabindex', '-1' );
			// Fuera de la pantalla, pero con tamaño real: un marco oculto con
			// display:none o visibility:hidden no se dibuja, y lo que no se
			// dibuja no se imprime.
			frame.style.cssText = 'position:fixed;left:-10000px;top:0;width:400px;height:600px;border:0;';
			document.body.appendChild( frame );
		}

		// Cada venta recarga el marco; el propio documento de la boleta se
		// manda a imprimir al terminar de cargar (incluidas las imágenes).
		frame.src = url;
	}

	/* ---------- eventos ---------- */

	if ( el.cambioOpen ) {
		el.cambioOpen.addEventListener( 'click', abrirCambio );
		el.cambioCancel.addEventListener( 'click', cerrarCambio );
		el.cambioBuscar.addEventListener( 'click', buscarBoleta );
		el.cambioOk.addEventListener( 'click', cargarCambio );

		// Enter en el número busca, en vez de no hacer nada: es un campo suelto,
		// sin formulario que lo envíe.
		el.cambioNum.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
				buscarBoleta();
			}
		} );

		el.cambioFilas.addEventListener( 'input', pintarCambioTotal );
	}

	function bind() {
		el.scanForm.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			handleScan( el.scan.value.trim() );
		} );

		// La cámara solo donde el navegador puede. Donde no, el botón no
		// aparece y queda la línea que explica dónde sí: esconder las dos
		// cosas dejaba la función invisible.
		if ( el.camara && window.MIPOS_SCANNER && window.MIPOS_SCANNER.disponible() ) {
			el.camara.hidden = false;

			if ( el.camaraNo ) {
				el.camaraNo.hidden = true;
			}

			// Con cuatro botones la rejilla es de dos por dos; con tres,
			// "Agregar" ocupa la fila entera en vez de dejar medio hueco.
			if ( el.scanActions ) {
				el.scanActions.classList.add( 'is-camara' );
			}

			el.camara.addEventListener( 'click', escanearConCamara );
		}

		el.results.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '.mipos-result' );

			if ( ! button ) {
				return;
			}

			addProduct( JSON.parse( button.getAttribute( 'data-product' ) ) );
			el.results.hidden = true;
			el.scan.value = '';
			enfocarEscaneo();
		} );

		el.cartBody.addEventListener( 'click', function ( event ) {
			var fila = event.target.closest( 'tr' );

			if ( ! fila ) {
				return;
			}

			if ( event.target.classList.contains( 'mipos-remove' ) ) {
				removeItem( fila.getAttribute( 'data-uid' ) );
				return;
			}

			var paso = event.target.closest( '.mipos-step' );

			if ( ! paso ) {
				return;
			}

			cambiarCantidad(
				fila.getAttribute( 'data-uid' ),
				Number( paso.getAttribute( 'data-delta' ) )
			);
		} );

		el.cartBody.addEventListener( 'change', function ( event ) {
			var row = event.target.closest( 'tr' );

			if ( ! row ) {
				return;
			}

			var uid = row.getAttribute( 'data-uid' );

			state.items.forEach( function ( item ) {
				if ( item.uid !== uid ) {
					return;
				}

				if ( event.target.classList.contains( 'mipos-qty' ) ) {
					item.qty = Number( event.target.value );
				}

				if ( event.target.classList.contains( 'mipos-price' ) ) {
					item.price = Number( event.target.value );
					item.custom = true;
				}
			} );

			state.items = state.items.filter( function ( item ) {
				return item.qty > 0;
			} );

			render();
		} );

		el.discount.addEventListener( 'input', function () {
			state.discount = Number( el.discount.value ) || 0;
			render();
		} );

		el.cash.addEventListener( 'input', renderChange );

		Array.prototype.forEach.call(
			document.querySelectorAll( 'input[name="mipos_payment"]' ),
			function ( input ) {
				input.addEventListener( 'change', function () {
					renderMixto();
					renderChange();
					save();
				} );
			}
		);

		if ( el.mixtoFilas ) {
			// Delegado: las filas se dibujan y se borran, así que escuchar en cada
			// una dejaría huérfanos los oyentes de las que ya no están.
			el.mixtoFilas.addEventListener( 'input', function () {
				renderMixto();
				renderChange();
				save();
			} );

			el.mixtoFilas.addEventListener( 'change', function () {
				renderMixto();
				renderChange();
				save();
			} );

			el.mixtoFilas.addEventListener( 'click', function ( evento ) {
				var quitar = evento.target.closest( '.mipos-mixto__quitar' );

				if ( ! quitar ) {
					return;
				}

				// Con dos filas no se quita ninguna: repartir entre una sola forma
				// de pago no es repartir, y dejar el bloque vacío no diría nada.
				if ( el.mixtoFilas.querySelectorAll( '.mipos-mixto__fila' ).length <= 2 ) {
					return;
				}

				quitar.parentNode.parentNode.removeChild( quitar.parentNode );
				renderMixto();
				renderChange();
				save();
			} );
		}

		if ( el.mixtoAdd ) {
			el.mixtoAdd.addEventListener( 'click', function () {
				var partes = leerPartes();

				if ( partes.length >= Object.keys( cfg.methods || {} ).length ) {
					return;
				}

				// La que se agrega es la primera forma que todavía no está: dos
				// filas del mismo medio las rechaza el servidor, y ofrecerlas sería
				// invitar al error.
				var libre = Object.keys( cfg.methods || {} ).filter( function ( clave ) {
					return ! llevaMetodo( partes, clave );
				} )[0];

				el.mixtoFilas.insertAdjacentHTML( 'beforeend', filaMixta( { method: libre, amount: 0 } ) );
				renderMixto();
				renderChange();
				save();
			} );
		}

		el.checkout.addEventListener( 'click', checkout );

		if ( el.barGo ) {
			el.barGo.addEventListener( 'click', function () {
				// Deja el botón Cobrar abajo de la pantalla: encima quedan los
				// totales y las formas de pago, que es lo que hay que mirar
				// antes de cobrar.
				el.checkout.scrollIntoView( { behavior: 'smooth', block: 'end' } );
			} );
		}

		if ( el.fecha ) {
			el.fecha.addEventListener( 'change', renderFecha );
		}

		if ( el.rapidos ) {
			// Delegación con el producto entero en `data-product`, igual que los
			// resultados de la búsqueda: el botón ya trae todo lo que necesita
			// `addProduct()` y no hay que ir al servidor.
			el.rapidos.addEventListener( 'click', function ( e ) {
				var boton = e.target.closest( '.mipos-rapido' );

				if ( ! boton ) {
					return;
				}

				addProduct( JSON.parse( boton.getAttribute( 'data-product' ) ) );
				enfocarEscaneo();
			} );
		}

		if ( el.espera ) {
			el.espera.addEventListener( 'click', dejarEnEspera );
		}

		if ( el.esperas ) {
			el.esperas.addEventListener( 'click', function ( e ) {
				var tirar = e.target.closest( '[data-tirar]' );

				if ( tirar ) {
					descartarEspera( tirar.getAttribute( 'data-tirar' ) );
					return;
				}

				var retomar = e.target.closest( '[data-espera]' );

				if ( retomar ) {
					retomarEspera( retomar.getAttribute( 'data-espera' ) );
				}
			} );
		}

		el.clear.addEventListener( 'click', function () {
			if ( ! state.items.length || window.confirm( i18n.confirmClear ) ) {
				// Vaciar ahora también limpia la nota, el efectivo y la fecha,
				// que antes se quedaban pegados a la venta siguiente. Es el
				// efecto de juntar el vaciado en un solo sitio, y es lo que uno
				// espera de un botón que se llama "Vaciar carrito".
				limpiarVenta();
				el.lastSale.hidden = true;
				render();
				enfocarEscaneo();
			}
		} );

		el.customerSearch.addEventListener( 'input', function () {
			var term = el.customerSearch.value.trim();

			window.clearTimeout( customerTimer );

			if ( term.length < 2 ) {
				el.customerResults.hidden = true;
				return;
			}

			customerTimer = window.setTimeout( function () {
				searchCustomers( term );
			}, 250 );
		} );

		el.customerResults.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '.mipos-result' );

			if ( ! button ) {
				return;
			}

			selectCustomer( JSON.parse( button.getAttribute( 'data-customer' ) ) );
		} );

		el.customerClear.addEventListener( 'click', function () {
			state.customer = null;
			render();
		} );

		if ( el.cotizar ) {
			el.cotizar.addEventListener( 'click', abrirCotiza );
			el.cotizaCancel.addEventListener( 'click', cerrarCotiza );
			el.cotizaSave.addEventListener( 'click', guardarCotiza );

			el.cotizaModal.addEventListener( 'click', function ( event ) {
				if ( event.target === el.cotizaModal ) {
					cerrarCotiza();
				}
			} );
		}


		if ( el.loanOpen ) {
			el.loanOpen.addEventListener( 'click', abrirPrestamo );
			el.loanCancel.addEventListener( 'click', cerrarPrestamo );
			el.loanSave.addEventListener( 'click', guardarPrestamo );

			if ( el.loanFecha ) {
				el.loanFecha.addEventListener( 'change', renderFechaPrestamo );
			}

			// Los montos de siempre llenan el campo de una.
			el.loanRapidos.addEventListener( 'click', function ( event ) {
				var boton = event.target.closest( '[data-monto]' );

				if ( boton ) {
					el.loanAmount.value = boton.getAttribute( 'data-monto' );
					el.loanAmount.focus();
				}
			} );

			el.loanModal.addEventListener( 'keydown', function ( event ) {
				if ( 'Enter' === event.key ) {
					event.preventDefault();
					guardarPrestamo();
				}
			} );

			el.loanModal.addEventListener( 'click', function ( event ) {
				if ( event.target === el.loanModal ) {
					cerrarPrestamo();
				}
			} );

			pintarRapidos();
		}

		if ( el.libreOpen ) {
			el.libreOpen.addEventListener( 'click', abrirLibre );
			el.libreCancel.addEventListener( 'click', cerrarLibre );
			el.libreSave.addEventListener( 'click', guardarLibre );

			// Enter en cualquier campo guarda, como en el resto de las ventanas.
			el.libreModal.addEventListener( 'keydown', function ( event ) {
				if ( 'Enter' === event.key ) {
					event.preventDefault();
					guardarLibre();
				}
			} );

			// Tocar fuera de la ventana la cierra.
			el.libreModal.addEventListener( 'click', function ( event ) {
				if ( event.target === el.libreModal ) {
					cerrarLibre();
				}
			} );
		}

		if ( el.payOpen ) {
			el.payOpen.addEventListener( 'click', abrirAbono );
			el.payCancel.addEventListener( 'click', cerrarAbono );
			el.paySave.addEventListener( 'click', guardarAbono );
			el.payAmount.addEventListener( 'input', renderVuelto );

			if ( el.payFecha ) {
				el.payFecha.addEventListener( 'change', renderFechaAbono );
			}

			Array.prototype.forEach.call(
				document.querySelectorAll( 'input[name="mipos_pay_method"]' ),
				function ( input ) {
					input.addEventListener( 'change', renderVuelto );
				}
			);

			// Tocar fuera de la ventana la cierra, igual que la de cliente nuevo.
			el.payModal.addEventListener( 'click', function ( event ) {
				if ( event.target === el.payModal ) {
					cerrarAbono();
				}
			} );
		}

		el.customerNew.addEventListener( 'click', function () {
			el.modal.hidden = false;
			el.newName.value = el.customerSearch.value;
			el.newName.focus();
		} );

		el.newCredit.addEventListener( 'change', function () {
			el.newLimitField.hidden = ! el.newCredit.checked;
		} );

		el.newCancel.addEventListener( 'click', function () {
			el.modal.hidden = true;
		} );

		el.newSave.addEventListener( 'click', function () {
			var name = el.newName.value.trim();

			if ( ! name ) {
				el.newName.focus();
				return;
			}

			api( '/customers', {
				method: 'POST',
				body: {
					name: name,
					phone: el.newPhone.value.trim(),
					credit_enabled: el.newCredit.checked ? 1 : 0,
					credit_limit: Number( el.newLimit.value ) || 0
				}
			} )
				.then( function ( customer ) {
					selectCustomer( customer );
					el.modal.hidden = true;
					el.newName.value = '';
					el.newPhone.value = '';
					el.newCredit.checked = false;
					el.newLimitField.hidden = true;
				} )
				.catch( function ( error ) {
					notify( error.message, 'error' );
				} );
		} );

		// Acá hubo un F2 que devolvía el cursor al campo del código. Era de antes
		// de la tabla `ATAJOS`, donde F2 cobra: las dos cosas pasaban a la vez, y
		// quien lo apretaba para recuperar el cursor con productos en el carrito,
		// cobraba. Devolver el cursor es F3, que es lo que dice la leyenda.
		document.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key && ! el.modal.hidden ) {
				el.modal.hidden = true;
			}

			if ( 'Escape' === event.key && el.payModal && ! el.payModal.hidden ) {
				cerrarAbono();
			}
		} );

		// Un producto creado en la ventana rápida entra directo al carrito.
		document.addEventListener( 'mipos:product-created', function ( event ) {
			if ( ! event.detail || ! event.detail.id ) {
				return;
			}

			addProduct( event.detail );
			notify( event.detail.name + ' — agregado al carrito', 'success' );
		} );
	}

	/**
	 * Vigila el botón Cobrar. Mientras está a la vista, la barra fija sobra:
	 * mostrar dos botones de cobro a la vez solo confunde.
	 */
	function vigilarCobrar() {
		if ( ! el.bar || ! window.IntersectionObserver ) {
			return;
		}

		new window.IntersectionObserver( function ( entradas ) {
			cobrarALaVista = entradas[ 0 ].isIntersecting;
			renderBar();
		}, { threshold: 0.6 } ).observe( el.checkout );
	}

	/* ---------- atajos de teclado ----------

	   Solo teclas de función: no hay que preocuparse de si el foco está en un
	   campo, porque no escriben nada. Se evitan F1, F5, F11 y F12, que el
	   navegador no suelta.                                                   */

	var ATAJOS = {
		F2: function () {
			if ( el.checkout && ! el.checkout.disabled ) {
				el.checkout.click();
			}
		},
		F3: function () {
			enfocarEscaneo();
		},
		F4: function () {
			if ( el.customerSearch && ! el.customerSearch.hidden ) {
				el.customerSearch.focus();
				el.customerSearch.select();
			}
		},
		F8: function () {
			var fiado = document.querySelector( 'input[name="mipos_payment"][value="fiado"]' );

			if ( fiado ) {
				fiado.checked = true;
				fiado.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
		},
		F9: function () {
			if ( el.camara && ! el.camara.hidden ) {
				el.camara.click();
			}
		}
	};

	function atajos( event ) {
		// Con una ventana abierta manda la ventana: cobrar por atajo mientras se
		// registra un abono sería una sorpresa cara.
		//
		// Cuentan como ventana las CUATRO que se abren encima de Vender, no solo
		// las `.mipos-modal`: la cámara (`.mipos-camara`, de `scanner.js`), la de
		// "+ Producto" (`.miposq`, en este mismo documento: sus campos mandan el
		// `keydown` hasta acá) y la de "+ Gasto / Retirar / Ingresar efectivo"
		// (`.miposm`, un iframe, con el foco a veces todavía en esta página). Con
		// cualquiera de las tres F2 cobraba por detrás, medido. Una ventana nueva
		// encima de Vender tiene que entrar en esta lista.
		var abierta = document.querySelector(
			'.mipos-modal:not([hidden]), .mipos-camara:not([hidden]), .miposq:not([hidden]), .miposm:not([hidden])'
		);

		if ( abierta || event.ctrlKey || event.altKey || event.metaKey ) {
			return;
		}

		var accion = ATAJOS[ event.key ];

		if ( accion ) {
			event.preventDefault();
			accion();
		}
	}

	/* ---------- arranque ---------- */

	if ( el.scanForm ) {
		restore();
		bind();
		document.addEventListener( 'keydown', atajos );
		vigilarCobrar();
		el.discount.value = state.discount;
		renderRapidos();
		ponerDatosCobro( cobroPendiente );
		cobroPendiente = null;
		render();
		enfocarEscaneo();

		// Se llega desde el listado con ?cotizacion=N. Se limpia la URL para
		// que recargar la página no vuelva a preguntar ni a pisar el carrito.
		var pedida = Number( new URLSearchParams( window.location.search ).get( 'cotizacion' ) ) || 0;

		if ( pedida ) {
			if ( window.history && window.history.replaceState ) {
				var limpia = new URL( window.location.href );
				limpia.searchParams.delete( 'cotizacion' );
				window.history.replaceState( {}, '', limpia.toString() );
			}

			cargarCotiza( pedida );
		}

		// Y con ?cambio=N desde el botón "Cambiar" de Ventas: la ventanita se abre
		// con esa boleta ya buscada, que es lo que uno viene a hacer. Misma
		// limpieza de la URL que la cotización, por lo mismo: recargar no tiene
		// que volver a abrirla.
		var cambiar = Number( new URLSearchParams( window.location.search ).get( 'cambio' ) ) || 0;

		if ( cambiar && el.cambioOpen ) {
			if ( window.history && window.history.replaceState ) {
				var sinCambio = new URL( window.location.href );
				sinCambio.searchParams.delete( 'cambio' );
				window.history.replaceState( {}, '', sinCambio.toString() );
			}

			abrirCambio();
			el.cambioNum.value = cambiar;
			buscarBoleta();
		}
	}
}() );
