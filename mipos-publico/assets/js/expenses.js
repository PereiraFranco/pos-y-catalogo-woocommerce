/**
 * Compra de mercadería: elegir los productos que entraron.
 *
 * Sirve para dos pantallas:
 *
 * - **Gastos**, donde el bloque de productos aparece solo al elegir la categoría
 *   "mercadería" (por eso el `select` y el `alternarBloque()`).
 * - **Compras Productos**, que es siempre mercadería: ahí no hay `select`, el
 *   bloque está siempre a la vista y además se guarda un **borrador** de lo que
 *   se lleva anotado.
 *
 * Al guardar, cada línea suma stock y deja el costo del producto en lo que se
 * pagó; el monto se calcula con la suma pero se puede editar, porque puede
 * incluir flete o un redondeo que no entra al inventario.
 */
( function () {
	'use strict';

	var cfg  = window.MIPOS_GASTOS || {};
	var i18n = cfg.i18n || {};

	var cat     = document.getElementById( 'mipos-expense-cat' );
	var bloque  = document.getElementById( 'mipos-compra' );
	var buscar  = document.getElementById( 'mipos-compra-buscar' );
	var boton   = document.getElementById( 'mipos-compra-agregar' );
	var results = document.getElementById( 'mipos-compra-resultados' );
	var tabla   = document.getElementById( 'mipos-compra-tabla' );
	var cuerpo  = document.getElementById( 'mipos-compra-lineas' );
	var suma    = document.getElementById( 'mipos-compra-suma' );
	var monto   = document.getElementById( 'mipos-expense-amount' );
	var aviso   = document.getElementById( 'mipos-compra-aviso' );
	var dto     = document.getElementById( 'mipos-compra-dto' );
	var dtoTodos = document.getElementById( 'mipos-compra-dto-todos' );

	// `cat` es opcional: en Compras Productos no existe.
	if ( ! bloque || ! monto ) {
		return;
	}

	var CLAVE_BORRADOR = 'mipos_compra_borrador';

	var lineas = [];

	// El dueño tocó el monto a mano. Solo decide si el borrador se lo lleva.
	var montoEditado = false;

	// Lo último que la pantalla puso en el monto.
	//
	// Es lo que decide si el monto sigue a la suma o no, y sustituye al
	// booleano de arriba para eso. Con el booleano, haber escrito el monto una
	// vez — en cualquier sesión, porque viaja en el borrador — lo dejaba
	// congelado para siempre: al poner un descuento, la suma bajaba y el monto
	// se quedaba en el de antes.
	var montoPuesto = null;

	function esc( v ) {
		return String( v === null || v === undefined ? '' : v )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#039;' );
	}

	function money( value ) {
		var c = cfg.currency || { symbol: '$', decimals: 0, decimal: ',', thousand: '.', position: 'left' };
		var fixed = Math.abs( Number( value ) || 0 ).toFixed( c.decimals );
		var partes = fixed.split( '.' );
		var ent = partes[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, c.thousand );
		var num = partes[ 1 ] ? ent + c.decimal + partes[ 1 ] : ent;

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

	function api( path, params ) {
		var q = Object.keys( params || {} ).map( function ( k ) {
			return encodeURIComponent( k ) + '=' + encodeURIComponent( params[ k ] );
		} ).join( '&' );

		// Con enlaces permanentes simples la raíz ya trae `?`
		// (`/index.php?rest_route=/mipos/v1`): ahí el separador es `&`.
		var base = cfg.root || '';
		var url = base + path + ( q ? ( base.indexOf( '?' ) !== -1 ? '&' : '?' ) + q : '' );

		return fetch( url, {
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce }
		} ).then( function ( r ) {
			return r.json().then( function ( d ) {
				if ( ! r.ok ) {
					throw new Error( d && d.message ? d.message : 'Error' );
				}

				return d;
			} );
		} );
	}

	function miniatura( item ) {
		if ( ! item.image ) {
			return '<span class="mipos-thumb mipos-thumb--vacia" aria-hidden="true"></span>';
		}

		return '<img class="mipos-thumb" src="' + esc( item.image ) + '" alt="" loading="lazy">';
	}

	/* ---------- se muestra solo en mercadería ---------- */

	function alternarBloque() {
		// Sin selector de categoría, la pantalla entera es de mercadería.
		var esMercaderia = ! cat || 'mercaderia' === cat.value;

		bloque.hidden = ! esMercaderia;

		if ( ! esMercaderia ) {
			results.hidden = true;
		}

		pintar();
	}


	/* ---------- el descuento del proveedor ----------

	   Dos niveles: uno general, que se le pone a todo lo que se va agregando, y
	   el de cada línea, que gana sobre el general. En cuanto se toca el de una
	   línea, esa línea **deja de seguir** al general: si después el general pasa
	   de 10 a 12, el producto excluido sigue en el suyo. Volver a engancharlas
	   todas es el botón "Aplicar a todos".

	   Lo que se guarda es el costo YA rebajado: es lo que se pagó de verdad y
	   lo que tiene que quedar como costo del producto para que los márgenes
	   salgan bien.                                                            */

	function limitarDto( valor ) {
		return Math.min( 100, Math.max( 0, Number( valor ) || 0 ) );
	}

	function dtoGeneral() {
		return dto ? limitarDto( dto.value ) : 0;
	}

	/**
	 * Redondea a los decimales de la moneda.
	 *
	 * El costo con descuento termina siendo el costo del producto, y en el
	 * Catálogo se ve tal cual: en pesos, un costo de 899,1 se vería roto. Al
	 * redondearlo acá también cuadran el subtotal, la suma y el monto, porque
	 * todos salen de este mismo número.
	 *
	 * @param {number} valor El monto.
	 * @return {number}
	 */
	function redondear( valor ) {
		var c = cfg.currency || {};
		var decimales = undefined === c.decimals ? 0 : Number( c.decimals );
		var factor = Math.pow( 10, decimales );

		return Math.round( ( Number( valor ) || 0 ) * factor ) / factor;
	}

	/**
	 * El costo de una línea con su descuento aplicado.
	 *
	 * @param {Object} l La línea.
	 * @return {number}
	 */
	function neto( l ) {
		var bruto = Number( l.unit_cost ) || 0;

		return redondear( bruto * ( 1 - limitarDto( l.dto ) / 100 ) );
	}

	/**
	 * "última compra: $57.150" bajo el costo.
	 *
	 * Solo cuando lo pagado la vez pasada NO es el costo de lista: ahí es un
	 * dato (te lo dejaron más barato), y si son iguales solo sería repetir el
	 * número que ya está en el campo de al lado.
	 *
	 * @param {Object} l La línea.
	 * @return {string}
	 */
	function textoPagado( l ) {
		var pagado = Number( l.pagado ) || 0;

		if ( pagado <= 0 || pagado === ( Number( l.unit_cost ) || 0 ) ) {
			return '';
		}

		return ( i18n.ultimaCompra || 'última compra: %s' ).replace( '%s', money( pagado ) );
	}

	/**
	 * "= $57.150 c/u" debajo del descuento. Sin descuento no dice nada: el
	 * costo de la izquierda ya es el bueno.
	 *
	 * @param {Object} l La línea.
	 * @return {string}
	 */
	function textoNeto( l ) {
		if ( limitarDto( l.dto ) <= 0 ) {
			return '';
		}

		return ( i18n.quedaEn || '= %s c/u' ).replace( '%s', money( neto( l ) ) );
	}

	/**
	 * Pone al día una fila sin repintar la tabla, que robaría el foco mientras
	 * se escribe.
	 *
	 * @param {HTMLElement} fila La fila.
	 * @param {number}      i    Su índice.
	 */
	function refrescarFila( fila, i ) {
		var l = lineas[ i ];
		var oculto = fila.querySelector( '.mipos-compra__enviar' );
		var quedan = fila.querySelector( '.mipos-compra__neto' );
		var pagado = fila.querySelector( '.mipos-compra__pagado' );
		var sub    = fila.querySelector( '.mipos-compra__subtotal' );

		if ( oculto ) {
			oculto.value = neto( l );
		}

		if ( quedan ) {
			quedan.textContent = textoNeto( l );
		}

		if ( pagado ) {
			// Si el costo se teclea a mano hasta igualar lo pagado, la nota
			// sobra; y al revés, vuelve a hacer falta.
			pagado.textContent = textoPagado( l );
		}

		if ( sub ) {
			sub.textContent = money( ( Number( l.qty ) || 0 ) * neto( l ) );
		}
	}

	/* ---------- líneas de la compra ---------- */

	function total() {
		var t = 0;

		lineas.forEach( function ( l ) {
			t += ( Number( l.qty ) || 0 ) * neto( l );
		} );

		return Math.round( t * 100 ) / 100;
	}

	/**
	 * Lo mismo pero sin descuentos, para poder decir cuánto se ahorró.
	 *
	 * @return {number}
	 */
	function totalBruto() {
		var t = 0;

		lineas.forEach( function ( l ) {
			t += ( Number( l.qty ) || 0 ) * ( Number( l.unit_cost ) || 0 );
		} );

		return Math.round( t * 100 ) / 100;
	}

	function pintar() {
		var hay = lineas.length > 0;

		tabla.hidden = ! hay;
		suma.hidden = ! hay;

		var filas = '';

		lineas.forEach( function ( l, i ) {
			filas += '<tr>' +
				'<td data-colname="' + esc( i18n.producto || 'Producto' ) + '">' +
					miniatura( l ) +
					'<span>' + esc( l.name ) + '</span>' +
					'<input type="hidden" name="items[' + i + '][product_id]" value="' + esc( l.product_id ) + '">' +
				'</td>' +
				'<td class="mipos-num" data-colname="' + esc( i18n.cantidad || 'Cantidad' ) + '">' +
					'<input type="number" class="mipos-compra__qty" data-i="' + i + '" name="items[' + i + '][qty]" min="0" step="any" inputmode="decimal" value="' + esc( l.qty ) + '">' +
				'</td>' +
				'<td class="mipos-num" data-colname="' + esc( i18n.costo || 'Costo c/u' ) + '">' +
					// El campo que se ve es el costo de LISTA, el del papel del
					// proveedor: viaja como `list_cost` y se guarda aparte, para
					// que la compra siguiente arranque de ahí y no del precio ya
					// rebajado. Lo que viaja como `unit_cost` — el que manda en
					// los márgenes — es el de al lado, ya con el descuento.
					'<input type="number" class="mipos-compra__costo" data-i="' + i + '" name="items[' + i + '][list_cost]" min="0" step="any" inputmode="decimal" value="' + esc( l.unit_cost ) + '">' +
					'<input type="hidden" class="mipos-compra__enviar" name="items[' + i + '][unit_cost]" value="' + esc( neto( l ) ) + '">' +
					'<span class="mipos-compra__pagado">' + esc( textoPagado( l ) ) + '</span>' +
				'</td>' +
				'<td class="mipos-num mipos-compra__celda-dto" data-colname="' + esc( i18n.dto || 'Dto %' ) + '">' +
					'<input type="number" class="mipos-compra__dto-linea' + ( l.dtoPropio ? ' is-propio' : '' ) + '" data-i="' + i + '" min="0" max="100" step="any" inputmode="decimal" placeholder="0"' +
						( l.dtoPropio ? ' title="' + esc( i18n.dtoPropio || 'Tiene su propio descuento: no sigue al general.' ) + '"' : '' ) +
						' value="' + ( limitarDto( l.dto ) > 0 ? esc( l.dto ) : '' ) + '">' +
					'<span class="mipos-compra__neto">' + esc( textoNeto( l ) ) + '</span>' +
				'</td>' +
				'<td class="mipos-num mipos-compra__subtotal" data-colname="' + esc( i18n.subtotal || 'Subtotal' ) + '">' +
					money( ( Number( l.qty ) || 0 ) * neto( l ) ) +
				'</td>' +
				'<td><button type="button" class="mipos-remove mipos-compra__quitar" data-i="' + i + '" aria-label="' + esc( i18n.quitar || 'Quitar' ) + '">&times;</button></td>' +
				'</tr>';
		} );

		cuerpo.innerHTML = filas;
		refrescarSuma();
	}

	function refrescarSuma() {
		var t = total();

		var bruto = totalBruto();
		var texto = ( i18n.sumaProductos || 'Suma de los productos' ) + ': ' + money( t );

		// Con descuento se dice de dónde sale: es el número que se compara
		// contra el papel del proveedor.
		if ( bruto > t ) {
			texto += ' · ' + ( i18n.conDescuento || 'antes %1$s, descuento %2$s' )
				.replace( '%1$s', money( bruto ) )
				.replace( '%2$s', money( bruto - t ) );
		}

		suma.textContent = texto;

		// El monto sigue a la suma mientras sea nuestro: o está vacío, o tiene
		// exactamente el número que le pusimos la vez pasada. En cuanto hay otra
		// cosa — el total de la factura con flete, por ejemplo — se respeta.
		var nuestro = '' === String( monto.value ).trim() ||
			( null !== montoPuesto && Number( monto.value ) === Number( montoPuesto ) );

		if ( lineas.length && nuestro ) {
			monto.value = t;
		}

		// Se apunta siempre, también cuando no se pisó: así, un monto que viene
		// del borrador y coincide con la suma vuelve a considerarse nuestro en
		// el siguiente cambio.
		if ( lineas.length ) {
			montoPuesto = t;
		}

		revisarDiferencia();
	}

	/**
	 * Avisa si el monto no calza con la suma de los productos. No se corrige
	 * solo: la diferencia puede ser un flete o un redondeo, y eso lo sabe el
	 * dueño, no nosotros.
	 */
	function revisarDiferencia() {
		if ( ! lineas.length || bloque.hidden ) {
			aviso.hidden = true;
			return;
		}

		var dif = Math.round( ( ( Number( monto.value ) || 0 ) - total() ) * 100 ) / 100;

		if ( 0 === dif ) {
			aviso.hidden = true;
			return;
		}

		aviso.hidden = false;
		aviso.textContent = dif > 0 ?
			( i18n.difMas || 'El monto tiene %s de más que los productos.' ).replace( '%s', money( dif ) ) :
			( i18n.difMenos || 'El monto tiene %s de menos que los productos.' ).replace( '%s', money( Math.abs( dif ) ) );
	}

	function agregar( producto ) {
		var ya = null;

		lineas.forEach( function ( l ) {
			if ( l.product_id === producto.id ) {
				ya = l;
			}
		} );

		if ( ya ) {
			ya.qty = ( Number( ya.qty ) || 0 ) + 1;
		} else {
			lineas.push( {
				product_id: producto.id,
				name: producto.name,
				image: producto.image || '',
				qty: 1,
				// Arranca con el costo de LISTA del proveedor. Solo si nunca se
				// anotó uno se cae al último pagado, que es lo que había antes.
				unit_cost: Number( producto.list_cost ) || Number( producto.cost ) || 0,
				// Lo que se pagó la última vez, para poder enseñarlo debajo.
				pagado: Number( producto.cost ) || 0,
				// Y con el descuento general puesto, que para eso está.
				dto: dtoGeneral(),
				dtoPropio: false
			} );
		}

		results.hidden = true;
		buscar.value = '';
		pintar();
	}

	/* ---------- búsqueda ---------- */

	function buscarProductos() {
		var termino = buscar.value.trim();

		if ( termino.length < 2 ) {
			return;
		}

		api( '/search', { term: termino } )
			.then( function ( productos ) {
				if ( ! productos.length ) {
					results.innerHTML = '<p class="mipos-empty">' + esc( i18n.sinResultados || 'Sin resultados' ) + '</p>';
					results.hidden = false;
					return;
				}

				var html = '';

				productos.forEach( function ( p ) {
					html += '<button type="button" class="mipos-result mipos-result--producto" data-product="' +
						esc( JSON.stringify( p ) ) + '">' +
						miniatura( p ) +
						'<span class="mipos-result__name">' + esc( p.name ) + '</span>' +
						'<span class="mipos-result__meta">' + esc( p.barcode || p.sku || '' ) +
						( null === p.stock ? '' : ' · stock ' + esc( p.stock ) ) + '</span>' +
						// El de lista, que es con el que va a entrar a la compra.
						'<span class="mipos-result__price">' + money( Number( p.list_cost ) || Number( p.cost ) || 0 ) + '</span>' +
						'</button>';
				} );

				results.innerHTML = html;
				results.hidden = false;
			} )
			.catch( function () {
				results.innerHTML = '<p class="mipos-empty">' + esc( i18n.sinResultados || 'Sin resultados' ) + '</p>';
				results.hidden = false;
			} );
	}

	/* ---------- borrador de la compra ----------

	   Anotar una compra a proveedor lleva rato: se va sacando producto por
	   producto de las cajas, en el local, muchas veces con el teléfono. Si el
	   navegador se cierra a media faena, se perdía todo lo tecleado.

	   Va en `localStorage` y no en cookies, aunque el encargo hablara de
	   cookies: una cookie viaja al servidor en CADA petición y tope en 4 KB,
	   y esto no tiene por qué salir del navegador. Es lo mismo que usa el
	   carrito del POS.

	   Solo se enciende donde hace falta (`cfg.borrador`), o guardar un gasto
	   cualquiera dejaría un borrador colgando en Gastos.                     */

	var campos = [ 'mipos-expense-date', 'mipos-expense-supplier', 'mipos-expense-desc', 'mipos-expense-method', 'mipos-compra-dto' ];
	var avisoBorrador = document.getElementById( 'mipos-borrador' );

	function almacen() {
		// En una ventana privada `localStorage` puede lanzar al tocarlo, no
		// solo venir vacío.
		try {
			return window.localStorage;
		} catch ( e ) {
			return null;
		}
	}

	function guardarBorrador() {
		if ( ! cfg.borrador ) {
			return;
		}

		var store = almacen();

		if ( ! store ) {
			return;
		}

		var datos = { lineas: lineas, montoEditado: montoEditado, campos: {} };

		campos.forEach( function ( id ) {
			var el = document.getElementById( id );

			if ( el ) {
				datos.campos[ id ] = el.value;
			}
		} );

		if ( montoEditado ) {
			datos.campos[ 'mipos-expense-amount' ] = monto.value;
		}

		// Un borrador sin nada anotado es basura: mejor no dejarlo.
		var vacio = ! lineas.length &&
			! ( datos.campos[ 'mipos-expense-supplier' ] || '' ).trim() &&
			! ( datos.campos[ 'mipos-expense-desc' ] || '' ).trim();

		try {
			if ( vacio ) {
				store.removeItem( CLAVE_BORRADOR );
			} else {
				store.setItem( CLAVE_BORRADOR, JSON.stringify( datos ) );
			}
		} catch ( e ) {}
	}

	function borrarBorrador() {
		var store = almacen();

		try {
			if ( store ) {
				store.removeItem( CLAVE_BORRADOR );
			}
		} catch ( e ) {}

		if ( avisoBorrador ) {
			avisoBorrador.hidden = true;
		}
	}

	function restaurarBorrador() {
		if ( ! cfg.borrador ) {
			return;
		}

		// Se acaba de guardar una compra: el borrador ya cumplió.
		if ( cfg.guardado ) {
			borrarBorrador();
			return;
		}

		var store = almacen();
		var crudo = null;

		try {
			crudo = store ? store.getItem( CLAVE_BORRADOR ) : null;
		} catch ( e ) {}

		if ( ! crudo ) {
			return;
		}

		var datos;

		try {
			datos = JSON.parse( crudo );
		} catch ( e ) {
			borrarBorrador();
			return;
		}

		if ( ! datos || ! datos.campos ) {
			return;
		}

		Object.keys( datos.campos ).forEach( function ( id ) {
			var el = document.getElementById( id );

			if ( el && datos.campos[ id ] ) {
				el.value = datos.campos[ id ];
			}
		} );

		montoEditado = !! datos.montoEditado;
		lineas = Array.isArray( datos.lineas ) ? datos.lineas : [];
		pintar();

		if ( avisoBorrador ) {
			avisoBorrador.hidden = false;
		}
	}

	/* ---------- producto recién creado ----------

	   La ventana de alta rápida avisa con `mipos:product-created` (lo mismo que
	   ya escucha el carrito del POS), así que comprando a un proveedor se puede
	   crear lo que no estaba y sigue en la misma compra, sin volver a buscarlo. */

	document.addEventListener( 'mipos:product-created', function ( evento ) {
		// En Gastos el bloque de mercadería está escondido salvo en esa
		// categoría. Sin esta guarda, crear un producto desde la barra superior
		// mientras se anota un gasto de arriendo le metería una línea invisible.
		if ( bloque.hidden ) {
			return;
		}

		agregar( evento.detail );
		guardarBorrador();
	} );

	/* ---------- enganches ---------- */

	if ( cat ) {
		cat.addEventListener( 'change', alternarBloque );
	}
	boton.addEventListener( 'click', buscarProductos );

	// Enter en el buscador busca; no envía el formulario del gasto.
	buscar.addEventListener( 'keydown', function ( e ) {
		if ( 'Enter' === e.key ) {
			e.preventDefault();
			buscarProductos();
		}
	} );

	results.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '.mipos-result' );

		if ( b ) {
			agregar( JSON.parse( b.getAttribute( 'data-product' ) ) );
		}
	} );

	cuerpo.addEventListener( 'input', function ( e ) {
		var i = e.target.getAttribute( 'data-i' );

		if ( null === i ) {
			return;
		}

		if ( e.target.classList.contains( 'mipos-compra__qty' ) ) {
			lineas[ i ].qty = e.target.value;
		} else if ( e.target.classList.contains( 'mipos-compra__costo' ) ) {
			lineas[ i ].unit_cost = e.target.value;
		} else if ( e.target.classList.contains( 'mipos-compra__dto-linea' ) ) {
			lineas[ i ].dto = e.target.value;

			// Tocar el descuento de una línea la desengancha del general para
			// siempre — hasta que se pulse "Aplicar a todos" —, que es
			// justamente el producto excluido del 10 %.
			lineas[ i ].dtoPropio = true;
			e.target.classList.add( 'is-propio' );
			e.target.title = i18n.dtoPropio || 'Tiene su propio descuento: no sigue al general.';
		} else {
			return;
		}

		refrescarFila( e.target.closest( 'tr' ), i );
		refrescarSuma();
	} );

	// Al salir del campo, el número se deja dentro de 0-100 para que coincida
	// con lo que se calculó. De paso desbloquea el envío: con `max="100"`, un
	// 150 deja el formulario inválido y el botón Guardar no hace nada.
	cuerpo.addEventListener( 'change', function ( e ) {
		if ( ! e.target.classList.contains( 'mipos-compra__dto-linea' ) ) {
			return;
		}

		var i = e.target.getAttribute( 'data-i' );
		var limpio = limitarDto( e.target.value );

		if ( '' !== e.target.value.trim() && Number( e.target.value ) !== limpio ) {
			e.target.value = limpio > 0 ? limpio : '';
			lineas[ i ].dto = limpio;
			refrescarFila( e.target.closest( 'tr' ), i );
			refrescarSuma();
			guardarBorrador();
		}
	} );

	cuerpo.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '.mipos-compra__quitar' );

		if ( ! b ) {
			return;
		}

		lineas.splice( Number( b.getAttribute( 'data-i' ) ), 1 );
		pintar();
	} );

	if ( dto ) {
		dto.addEventListener( 'input', function () {
			// Solo alcanza a las que no tienen el suyo.
			lineas.forEach( function ( l ) {
				if ( ! l.dtoPropio ) {
					l.dto = dtoGeneral();
				}
			} );

			pintar();
			guardarBorrador();
		} );
	}

	if ( dto ) {
		dto.addEventListener( 'change', function () {
			var limpio = limitarDto( dto.value );

			if ( '' !== dto.value.trim() && Number( dto.value ) !== limpio ) {
				dto.value = limpio > 0 ? limpio : '';
				dto.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			}
		} );
	}

	if ( dtoTodos ) {
		dtoTodos.addEventListener( 'click', function () {
			// La salida para cuando se cambió uno por error o el proveedor
			// terminó haciendo el mismo descuento en todo.
			lineas.forEach( function ( l ) {
				l.dto = dtoGeneral();
				l.dtoPropio = false;
			} );

			pintar();
			guardarBorrador();
		} );
	}

	monto.addEventListener( 'input', function () {
		montoEditado = true;
		revisarDiferencia();
		guardarBorrador();
	} );

	if ( cfg.borrador ) {
		campos.forEach( function ( id ) {
			var el = document.getElementById( id );

			if ( el ) {
				el.addEventListener( 'input', guardarBorrador );
				el.addEventListener( 'change', guardarBorrador );
			}
		} );

		// Las líneas cambian por muchos caminos (agregar, editar cantidad,
		// quitar) y todos terminan pasando por acá.
		cuerpo.addEventListener( 'input', guardarBorrador );
		cuerpo.addEventListener( 'click', guardarBorrador );
		results.addEventListener( 'click', guardarBorrador );

		// Al enviar no se borra: si el guardado falla, el borrador tiene que
		// seguir ahí. Lo limpia el `cfg.guardado` de la vuelta.
		if ( avisoBorrador ) {
			var descartar = avisoBorrador.querySelector( '[data-descartar]' );

			if ( descartar ) {
				descartar.addEventListener( 'click', function () {
					lineas = [];
					montoEditado = false;
					monto.value = '';
					campos.forEach( function ( id ) {
						var el = document.getElementById( id );

						if ( el && 'mipos-expense-date' !== id && 'mipos-expense-method' !== id ) {
							el.value = '';
						}
					} );
					borrarBorrador();
					pintar();
				} );
			}
		}
	}


	/* ---------- escanear con la camara ----------

	   Aca el flujo es otro que en el Catalogo: alli se le PONE el codigo a un
	   producto; aca se LEE el codigo para meter el producto a la compra. Se
	   resuelve con el mismo `/lookup` que usa la pantalla Vender.

	   Escanear dos veces el mismo producto suma una unidad, porque `agregar()`
	   ya lo hace: sirve para ir contando lo que sale de la caja. La espera de
	   1,5 s del lector evita que una sola pasada cuente cinco.                */

	var botonCamara = document.getElementById( 'mipos-compra-escanear' );
	var sinCamara   = document.getElementById( 'mipos-compra-camara-no' );

	if ( botonCamara && window.MIPOS_SCANNER && window.MIPOS_SCANNER.disponible() ) {
		botonCamara.hidden = false;

		if ( sinCamara ) {
			sinCamara.hidden = true;
		}

		botonCamara.addEventListener( 'click', function () {
			window.MIPOS_SCANNER.abrir( function ( codigo ) {
				return api( '/lookup', { code: codigo } ).then( function ( producto ) {
					agregar( producto );
					guardarBorrador();

					// El nombre encima del video: es la unica forma de saber que
					// entro el correcto sin bajar la vista al listado. Y cuantas
					// van, como en Vender: sostener el producto suma una unidad
					// cada segundo y medio, y sin el numero no se notaba.
					var linea = lineas.filter( function ( l ) {
						return l.product_id === producto.id;
					} )[ 0 ];

					if ( linea && Number( linea.qty ) > 1 ) {
						return producto.name + ' · ' +
							( i18n.enCompra || '%s en la compra' ).replace( '%s', linea.qty );
					}

					return producto.name;
				} ).catch( function ( e ) {
					return e.message;
				} );
			} );
		} );
	}

	alternarBloque();
	restaurarBorrador();
}() );
