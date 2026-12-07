/**
 * Catálogo: guardar cada campo al vuelo y el modo lector de códigos.
 *
 * El modo lector es lo que justifica la pantalla: con 517 productos y casi
 * ninguno con código, ponerlos entrando uno a uno a WooCommerce no se termina
 * nunca. Acá se agarra el producto, se pita, y el cursor salta solo al
 * siguiente — sin tocar el teclado ni el ratón.
 *
 * El lector USB escribe el código y manda un Enter, así que el Enter es la
 * señal de "listo, guarda". La cámara del teléfono entra por el mismo sitio.
 */
( function () {
	'use strict';

	var cfg  = window.MIPOS_CATALOGO || {};
	var i18n = cfg.i18n || {};

	var tabla = document.querySelector( '.mipos-catalogo' );

	if ( ! tabla ) {
		return;
	}

	var modoCodigos = tabla.classList.contains( 'mipos-catalogo--codigos' );

	/**
	 * Lo que el servidor tiene guardado de este campo.
	 *
	 * `getAttribute` devuelve `null` cuando el atributo no está y `''` cuando
	 * está y es vacío — que es como queda un código recién borrado. Con `||`
	 * esos dos casos se confunden y el campo vaciado se ve como pendiente para
	 * siempre, además de reguardarse cada vez que se sale de él.
	 *
	 * @param {HTMLElement} campo El input.
	 * @return {string}
	 */
	function guardado( campo ) {
		var puesto = campo.getAttribute( 'data-guardado' );

		return null === puesto ? campo.defaultValue : puesto;
	}

	/**
	 * Guarda un campo de una fila.
	 *
	 * @param {HTMLElement} campo El input.
	 * @return {Promise} Se resuelve con true si guardó.
	 */
	function guardar( campo ) {
		var fila  = campo.closest( 'tr' );
		var marca = fila.querySelector( '.mipos-cat-marca' );
		var id    = fila.getAttribute( 'data-id' );
		var cual  = campo.getAttribute( 'data-campo' );
		var valor = campo.value.trim();

		// Sin cambios no se molesta al servidor: en el modo lector se pasa por
		// filas ya hechas y no tiene sentido reguardarlas.
		if ( valor === guardado( campo ) ) {
			return Promise.resolve( true );
		}

		var cuerpo = {};
		cuerpo[ cual ] = valor;

		marca.className = 'mipos-cat-marca is-guardando';
		marca.textContent = i18n.guardando || '…';

		return fetch( cfg.root + '/products/' + id, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce
			},
			body: JSON.stringify( cuerpo )
		} ).then( function ( r ) {
			return r.json().then( function ( datos ) {
				if ( ! r.ok ) {
					throw new Error( datos && datos.message ? datos.message : ( i18n.error || 'Error' ) );
				}
				return datos;
			} );
		} ).then( function ( datos ) {
			// Se pinta lo que el servidor dice que quedó, no lo que se tecleó:
			// WooCommerce normaliza los decimales.
			if ( null !== datos[ cual ] && undefined !== datos[ cual ] ) {
				campo.value = datos[ cual ];
			}

			campo.setAttribute( 'data-guardado', campo.value.trim() );
			campo.classList.remove( 'is-error' );
			campo.classList.remove( 'is-pendiente' );

			marca.className = 'mipos-cat-marca is-ok';
			marca.textContent = '✓';
			marca.removeAttribute( 'title' );

			contarPendientes();

			return true;
		} ).catch( function ( e ) {
			// Sigue pendiente: no se guardó.
			campo.classList.add( 'is-error' );
			marca.className = 'mipos-cat-marca is-error';
			marca.textContent = '✕';
			marca.setAttribute( 'title', e.message );

			// El mensaje entero, que en el móvil no hay `title` que valga.
			var aviso = fila.querySelector( '.mipos-cat-aviso' );

			if ( ! aviso ) {
				aviso = document.createElement( 'div' );
				aviso.className = 'mipos-cat-aviso';
				campo.parentNode.appendChild( aviso );
			}

			aviso.textContent = e.message;

			contarPendientes();

			return false;
		} );
	}

	function limpiarAviso( campo ) {
		var aviso = campo.closest( 'td' ).querySelector( '.mipos-cat-aviso' );

		if ( aviso ) {
			aviso.remove();
		}
	}

	/* ---------- guardado normal: al salir del campo ---------- */

	tabla.addEventListener( 'change', function ( e ) {
		if ( ! e.target.classList.contains( 'mipos-cat-campo' ) ) {
			return;
		}

		// En el modo lector manda el Enter, no el `change`: si guardara aquí
		// también, cada escaneo saldría dos veces.
		if ( modoCodigos && e.target.classList.contains( 'mipos-cat-codigo' ) ) {
			return;
		}

		limpiarAviso( e.target );
		guardar( e.target );
	} );



	/* ---------- guardar el progreso ----------

	   Cada campo se guarda solo al salir de él, pero eso deja dos huecos: el
	   que quedó a medio escribir con el cursor todavía dentro, y el que no se
	   sabe si llegó. Los botones cierran los dos: dicen cuántos cambios hay
	   sin guardar y los mandan de una.                                       */

	var botonesGuardar = [].slice.call( document.querySelectorAll( '.mipos-cat-guardar' ) );
	var resumenes      = [].slice.call( document.querySelectorAll( '.mipos-cat-resumen' ) );

	// Mientras la tanda va, el botón es de solo mirar: dice por dónde va y no
	// se puede volver a pulsar.
	var enMarcha = false;

	/**
	 * Los campos con algo escrito que el servidor todavía no tiene.
	 *
	 * @return {Array}
	 */
	function pendientes() {
		return [].slice.call( tabla.querySelectorAll( '.mipos-cat-campo' ) ).filter( function ( campo ) {
			return campo.value.trim() !== guardado( campo );
		} );
	}

	/**
	 * El resultado de la tanda, en las dos barras.
	 *
	 * @param {string}  texto Lo que se dice.
	 * @param {boolean} malo  Si algo quedó sin guardar.
	 */
	function decir( texto, malo ) {
		resumenes.forEach( function ( sitio ) {
			sitio.textContent = texto || '';
			sitio.classList.toggle( 'is-error', !! malo );
		} );
	}

	/**
	 * Pone al día los botones y la marca de cada fila.
	 *
	 * @return {number} Cuántos quedan sin guardar.
	 */
	function contarPendientes() {
		var lista = pendientes();

		// A mitad de una tanda todavía quedan pendientes, así que esto volvería
		// a encender el botón y pisaría el "Guardando 2 de 3…".
		if ( ! enMarcha ) {
			botonesGuardar.forEach( function ( boton ) {
				boton.disabled = 0 === lista.length;
				boton.textContent = lista.length
					? ( i18n.guardarVarios || 'Guardar cambios (%s)' ).replace( '%s', lista.length )
					: ( i18n.guardar || 'Guardar cambios' );
			} );
		}

		return lista.length;
	}

	/**
	 * La marca de la fila, según le quede o no algo sin guardar.
	 *
	 * No pisa el "guardando…" ni el ✕ de un error: esos dicen algo más
	 * urgente que "pendiente".
	 *
	 * @param {HTMLElement} fila La fila.
	 */
	function marcarFila( fila ) {
		var marca = fila.querySelector( '.mipos-cat-marca' );

		if ( ! marca || marca.classList.contains( 'is-guardando' ) || marca.classList.contains( 'is-error' ) ) {
			return;
		}

		var hay = [].slice.call( fila.querySelectorAll( '.mipos-cat-campo' ) ).some( function ( campo ) {
			return campo.value.trim() !== guardado( campo );
		} );

		if ( hay ) {
			marca.className = 'mipos-cat-marca is-pendiente';
			marca.textContent = '•';
			marca.setAttribute( 'title', i18n.sinGuardar || 'sin guardar' );
		} else if ( marca.classList.contains( 'is-pendiente' ) ) {
			// Se escribió y se deshizo: la fila vuelve a estar como estaba.
			marca.className = 'mipos-cat-marca';
			marca.textContent = '';
			marca.removeAttribute( 'title' );
		}
	}

	// Se mira mientras se teclea, no al salir del campo: el botón tiene que
	// encenderse en cuanto hay algo que guardar, que para eso está.
	tabla.addEventListener( 'input', function ( e ) {
		if ( ! e.target.classList.contains( 'mipos-cat-campo' ) ) {
			return;
		}

		e.target.classList.toggle( 'is-pendiente', e.target.value.trim() !== guardado( e.target ) );
		marcarFila( e.target.closest( 'tr' ) );
		contarPendientes();
	} );

	/**
	 * Manda todo lo pendiente, de a uno.
	 *
	 * De a uno y no todos juntos: cincuenta peticiones a la vez a un hosting
	 * compartido es la mejor forma de que la mitad vuelva con error.
	 *
	 * @return {Promise} Se resuelve con cuántos fallaron.
	 */
	function guardarTodo() {
		var lista = pendientes();

		if ( ! lista.length ) {
			return Promise.resolve( 0 );
		}

		var fallos = 0;

		enMarcha = true;

		decir( '' );
		botonesGuardar.forEach( function ( boton ) {
			boton.disabled = true;
		} );

		return lista.reduce( function ( cadena, campo, i ) {
			return cadena.then( function () {
				botonesGuardar.forEach( function ( boton ) {
					boton.textContent = ( i18n.guardandoTodos || 'Guardando %1$s de %2$s…' )
						.replace( '%1$s', i + 1 )
						.replace( '%2$s', lista.length );
				} );

				limpiarAviso( campo );

				return guardar( campo ).then( function ( ok ) {
					if ( ! ok ) {
						fallos++;
					}
				} );
			} );
		}, Promise.resolve() ).then( function () {
			enMarcha = false;
			contarPendientes();

			decir(
				fallos
					? ( i18n.algoFallo || 'Quedan %s sin guardar.' ).replace( '%s', fallos )
					: ( i18n.todoGuardado || 'Listo: %s guardados.' ).replace( '%s', lista.length ),
				fallos > 0
			);

			return fallos;
		} );
	}

	botonesGuardar.forEach( function ( boton ) {
		boton.addEventListener( 'click', function () {
			guardarTodo();
		} );
	} );

	// Irse con algo a medias sería perderlo sin enterarse. El navegador enseña
	// su propio texto; lo único que se puede hacer es pedir la pregunta.
	window.addEventListener( 'beforeunload', function ( e ) {
		if ( pendientes().length ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );

	contarPendientes();

	/* ---------- elegir productos para imprimir sus codigos ---------- */

	var botonImprimir = document.getElementById( 'mipos-cat-imprimir' );
	var botonPrecios  = document.getElementById( 'mipos-cat-precios' );
	var campoAccion   = document.getElementById( 'mipos-cat-accion' );
	var marcarTodos   = document.getElementById( 'mipos-cat-marcar-todos' );

	// Cada botón deja escrita SU acción antes de que el formulario se envíe.
	// El click siempre llega antes que el submit, así que el campo ya va bien
	// tanto en el envío normal como en el reenvío que hace `guardarTodo()`,
	// que es el que perdería el botón.
	[ botonImprimir, botonPrecios ].forEach( function ( boton ) {
		if ( ! boton || ! campoAccion ) {
			return;
		}

		boton.addEventListener( 'click', function () {
			campoAccion.value = boton.getAttribute( 'data-accion' );
		} );
	} );

	/**
	 * Deja el boton diciendo cuantas etiquetas van.
	 */
	function contarElegidos() {
		if ( ! botonImprimir ) {
			return;
		}

		var elegidos = tabla.querySelectorAll( '.mipos-cat-elegir:checked' ).length;

		botonImprimir.disabled = 0 === elegidos;
		botonImprimir.textContent = elegidos
			? ( i18n.imprimirVarios || 'Imprimir códigos (%s)' ).replace( '%s', elegidos )
			: ( i18n.imprimir || 'Imprimir códigos' );

		if ( botonPrecios ) {
			botonPrecios.disabled = 0 === elegidos;
			botonPrecios.textContent = elegidos
				? ( i18n.preciosVarios || 'Etiquetas de precio (%s)' ).replace( '%s', elegidos )
				: ( i18n.precios || 'Etiquetas de precio' );
		}

		if ( marcarTodos ) {
			var disponibles = tabla.querySelectorAll( '.mipos-cat-elegir:not(:disabled)' ).length;
			marcarTodos.checked = disponibles > 0 && elegidos === disponibles;
		}
	}

	tabla.addEventListener( 'change', function ( e ) {
		if ( e.target.classList.contains( 'mipos-cat-elegir' ) ) {
			contarElegidos();
			revisarLote();
		}
	} );

	if ( marcarTodos ) {
		marcarTodos.addEventListener( 'change', function () {
			var casillas = tabla.querySelectorAll( '.mipos-cat-elegir:not(:disabled)' );

			for ( var i = 0; i < casillas.length; i++ ) {
				casillas[ i ].checked = marcarTodos.checked;
			}

			contarElegidos();
			revisarLote();
		} );
	}

	/* ---------- la misma garantía a varios ---------- */

	var garantiaLote    = document.getElementById( 'mipos-cat-garantia-lote' );
	var garantiaAplicar = document.getElementById( 'mipos-cat-garantia-aplicar' );

	/**
	 * Los botones de lote se encienden cuando hay algo marcado. Los meses de
	 * garantía pueden ir vacíos: vacío es "sin garantía", que es una respuesta
	 * tan válida como 6.
	 */
	function revisarLote() {
		var hay = tabla.querySelectorAll( '.mipos-cat-elegir:checked' ).length;

		[ garantiaAplicar, precioAplicar ].forEach( function ( boton ) {
			if ( boton ) {
				boton.disabled = 0 === hay;
			}
		} );
	}

	if ( garantiaAplicar ) {
		garantiaAplicar.addEventListener( 'click', function () {
			var meses    = garantiaLote.value.trim();
			var marcadas = tabla.querySelectorAll( '.mipos-cat-elegir:checked' );
			var puestas  = 0;

			Array.prototype.forEach.call( marcadas, function ( casilla ) {
				var fila  = casilla.closest( 'tr' );
				var campo = fila.querySelector( '.mipos-cat-garantia' );

				if ( ! campo || campo.value.trim() === meses ) {
					return;
				}

				// Se escribe el valor y se marca la fila como pendiente: guardar
				// es el botón de siempre. Así el conteo de pendientes, el aviso al
				// salir y el guardado en serie funcionan sin saber de esto.
				campo.value = meses;
				campo.classList.add( 'is-pendiente' );
				puestas ++;
			} );

			contarPendientes();

			if ( puestas ) {
				garantiaAplicar.textContent = ( i18n.garantiaPuesta || 'Puesta en %s' ).replace( '%s', puestas );

				window.setTimeout( function () {
					garantiaAplicar.textContent = i18n.garantiaAplicar || 'Poner a los marcados';
				}, 2500 );
			}
		} );
	}

	/* ---------- subir precios a varios ---------- */

	var precioModo     = document.getElementById( 'mipos-cat-precio-modo' );
	var precioValor    = document.getElementById( 'mipos-cat-precio-valor' );
	var precioRedondeo = document.getElementById( 'mipos-cat-precio-redondeo' );
	var precioAplicar  = document.getElementById( 'mipos-cat-precio-aplicar' );
	var precioDeshacer = document.getElementById( 'mipos-cat-precio-deshacer' );
	var precioRotulo   = document.getElementById( 'mipos-cat-precio-etiqueta' );
	var precioResumen  = document.querySelector( '.mipos-cat-precio-resumen' );

	// El lote de vuelta atrás: el precio que tenía cada campo antes de que este
	// panel lo tocara. Vive en la pantalla y se pierde al recargar, y el panel
	// lo dice.
	var precioLote = [];

	/**
	 * Cuántos decimales admite la moneda. En pesos chilenos, ninguno.
	 *
	 * @return {number}
	 */
	function decimales() {
		return cfg.currency && 'number' === typeof cfg.currency.decimals ? cfg.currency.decimals : 0;
	}

	/**
	 * Un monto para leerlo. La versión completa —posición del símbolo, negativos—
	 * vive en `pos.js`, que es donde hace falta; acá solo se dice "antes $4.990".
	 *
	 * @param {number} valor El monto.
	 * @return {string}
	 */
	function money( valor ) {
		var c     = cfg.currency || {};
		var fijo  = ( Number( valor ) || 0 ).toFixed( decimales() );
		var trozo = fijo.split( '.' );
		var ent   = trozo[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, c.thousand || '.' );

		return ( c.symbol || '$' ) + ( trozo[ 1 ] ? ent + ( c.decimal || ',' ) + trozo[ 1 ] : ent );
	}

	/**
	 * Al múltiplo de `paso` más cercano, o al de arriba.
	 *
	 * @param {number}  valor  El monto.
	 * @param {number}  paso   El múltiplo.
	 * @param {boolean} arriba Hacia arriba en vez de al más cercano.
	 * @return {number}
	 */
	function aMultiplo( valor, paso, arriba ) {
		var veces = valor / paso;

		return ( arriba ? Math.ceil( veces ) : Math.round( veces ) ) * paso;
	}

	/**
	 * Desde dónde manda la escalera de $500.
	 *
	 * **990 y no 1.000**: 990 es `500 × 2 − 10`, o sea un peldaño de pleno
	 * derecho y el más usado de los baratos —once productos del inventario lo
	 * tienen—. Con el corte en 1.000 caía en la banda de abajo y "un paso" lo
	 * llevaba a 1.000 en vez de a 1.490, que es rompérselo.
	 */
	var PELDANO_DESDE = 990;

	/**
	 * El peldaño de la escalera de precios de la tienda: `500 × n − 10`.
	 *
	 * 490, 990, 1.490, 1.990, 2.490… Contado sobre los 705 productos del
	 * inventario, el 91,5 % está justo ahí: 634 terminan en 990 y 11 en 490, y
	 * ninguno termina en 90 fuera de esa escalera.
	 *
	 * Bajo los $1.000 no hay escalera de $500 que valga —un producto de 300
	 * saltaría a 490, que es un 63 % de subida—, así que ahí se redondea al $10.
	 *
	 * @param {number}  valor  El monto.
	 * @param {boolean} arriba Hacia arriba en vez de al más cercano.
	 * @return {number}
	 */
	function aPeldano( valor, arriba ) {
		if ( valor < PELDANO_DESDE ) {
			return Math.max( 10, aMultiplo( valor, 10, arriba ) );
		}

		return Math.max( 490, aMultiplo( valor + 10, 500, arriba ) - 10 );
	}

	/**
	 * El más cercano que termine en 90: `100 × n + 90`.
	 *
	 * @param {number}  valor  El monto.
	 * @param {boolean} arriba Hacia arriba en vez de al más cercano.
	 * @return {number}
	 */
	function aNoventa( valor, arriba ) {
		if ( valor < 100 ) {
			return Math.max( 10, aMultiplo( valor, 10, arriba ) );
		}

		return Math.max( 90, aMultiplo( valor - 90, 100, arriba ) + 90 );
	}

	/**
	 * Redondea con la regla elegida.
	 *
	 * @param {number}  valor  El monto.
	 * @param {string}  regla  peldano|noventa|cien|nada.
	 * @param {boolean} arriba Hacia arriba en vez de al más cercano.
	 * @return {number}
	 */
	function redondear( valor, regla, arriba ) {
		switch ( regla ) {
			case 'peldano':
				return aPeldano( valor, arriba );
			case 'noventa':
				return aNoventa( valor, arriba );
			case 'cien':
				return Math.max( 0, aMultiplo( valor, 100, arriba ) );
		}

		return Number( ( Number( valor ) || 0 ).toFixed( decimales() ) );
	}

	/**
	 * Un paso de la escalera, hacia arriba.
	 *
	 * Bajo los $1.000 el paso es el $100 de arriba —125 → 200, 300 → 400—, que es
	 * la forma que tienen sus precios baratos; el $10 de `aPeldano()` ahí sería un
	 * paso que no se ve.
	 *
	 * @param {number} valor El monto.
	 * @return {number}
	 */
	function subirPaso( valor ) {
		if ( valor < PELDANO_DESDE ) {
			return aMultiplo( valor + 1, 100, true );
		}

		return aPeldano( valor + 1, true );
	}

	/**
	 * El precio nuevo de una fila, o null si no se puede calcular.
	 *
	 * @param {number} viejo El precio de ahora.
	 * @param {number} costo El costo, para el modo margen.
	 * @param {string} modo  paso|pct|monto|margen.
	 * @param {number} valor Lo que se escribió en el panel.
	 * @param {string} regla El redondeo.
	 * @return {?number}
	 */
	function precioNuevo( viejo, costo, modo, valor, regla ) {
		if ( ! ( viejo > 0 ) && 'margen' !== modo ) {
			return null;
		}

		var pasos;
		var salida;
		var i;

		switch ( modo ) {
			case 'paso':
				pasos  = Math.max( 1, Math.round( valor || 1 ) );
				salida = viejo;

				// Tope de 20: el campo es un número libre y una subida de mil pasos
				// no es una intención, es un dedo pegado a la tecla.
				for ( i = 0; i < pasos && i < 20; i++ ) {
					salida = subirPaso( salida );
				}

				return salida;

			case 'pct':
				return redondear( viejo * ( 1 + ( valor || 0 ) / 100 ), regla, false );

			case 'monto':
				return redondear( viejo + ( valor || 0 ), regla, false );

			case 'margen':
				// Sin costo no hay margen que poner, y con 100 % o más la división no
				// existe.
				if ( ! ( costo > 0 ) || ! ( valor > 0 ) || valor >= 100 ) {
					return null;
				}

				// Hacia arriba: redondear hacia abajo dejaría el margen por debajo del
				// que se pidió, que es justo lo que se estaba arreglando.
				return redondear( costo / ( 1 - valor / 100 ), regla, true );
		}

		return null;
	}

	/**
	 * Escribe el precio nuevo en la celda y la deja pendiente.
	 *
	 * @param {HTMLElement} campo El input del precio.
	 * @param {number}      nuevo El precio nuevo.
	 * @param {number}      viejo El que tenía, para el "antes".
	 */
	function escribirPrecio( campo, nuevo, viejo ) {
		campo.value = String( nuevo );
		campo.classList.add( 'is-pendiente' );

		var celda = campo.closest( 'td' );
		var antes = celda ? celda.querySelector( '.mipos-cat-antes' ) : null;

		if ( celda && ! antes ) {
			antes = document.createElement( 'span' );
			antes.className = 'mipos-hint mipos-cat-antes';
			celda.appendChild( antes );
		}

		if ( antes ) {
			antes.textContent = ( i18n.precioAntes || 'antes %s' ).replace( '%s', money( viejo ) );
		}

		marcarFila( campo.closest( 'tr' ) );
	}

	/**
	 * El botón de deshacer, con cuántos lleva el lote.
	 */
	function verDeshacer() {
		if ( ! precioDeshacer ) {
			return;
		}

		precioDeshacer.hidden = 0 === precioLote.length;
		precioDeshacer.textContent = precioLote.length
			? ( i18n.precioDeshacerVarios || 'Deshacer (%s)' ).replace( '%s', precioLote.length )
			: ( i18n.precioDeshacer || 'Deshacer' );
	}

	/**
	 * Calcula y escribe el precio de todos los marcados.
	 */
	function aplicarPrecios() {
		var modo  = precioModo.value;
		var valor = Number( precioValor.value );
		var regla = 'paso' === modo ? 'peldano' : precioRedondeo.value;

		var marcadas = tabla.querySelectorAll( '.mipos-cat-elegir:checked' );
		var puestos  = 0;
		var iguales  = 0;
		var sinDatos = 0;
		var bajan    = 0;
		var ofertas  = 0;

		precioLote = [];

		Array.prototype.forEach.call( marcadas, function ( casilla ) {
			var fila   = casilla.closest( 'tr' );
			var campo  = fila.querySelector( '[data-campo="precio"]' );
			var cCosto = fila.querySelector( '[data-campo="costo"]' );

			if ( ! campo ) {
				return;
			}

			var viejo = Number( campo.value );
			var costo = cCosto ? Number( cCosto.value ) : 0;
			var nuevo = precioNuevo( viejo, costo, modo, valor, regla );

			// Con oferta viva, lo que se cobra es la oferta: subir el normal no
			// baja del filtro "se venden bajo el costo" ni mueve el margen. Se
			// cuenta para decirlo, porque el precio sí cambia y el resumen diría
			// que quedó arreglado.
			if ( fila.hasAttribute( 'data-oferta' ) ) {
				ofertas ++;
			}

			if ( null === nuevo || ! ( nuevo > 0 ) ) {
				sinDatos ++;
				return;
			}

			if ( nuevo === viejo ) {
				iguales ++;
				return;
			}

			precioLote.push( { campo: campo, viejo: campo.value } );
			escribirPrecio( campo, nuevo, viejo );
			puestos ++;

			if ( nuevo < viejo ) {
				bajan ++;
			}
		} );

		contarPendientes();
		verDeshacer();

		if ( ! precioResumen ) {
			return;
		}

		var partes = [];

		if ( puestos ) {
			/* translators: cuántos productos quedaron con precio nuevo */
			partes.push( ( i18n.precioPuestos || '%s con precio nuevo' ).replace( '%s', puestos ) );
		}

		if ( ofertas ) {
			partes.push( ( i18n.precioOfertas || '%s en oferta: lo que se cobra es la oferta, no este precio' ).replace( '%s', ofertas ) );
		}

		if ( bajan ) {
			// "Dejarlos en el margen que quiero" baja el precio de los que ya daban
			// más margen del pedido. No es un error, pero el panel se llama "Subir
			// precios": si baja, se dice.
			partes.push( ( i18n.precioBajan || '%s bajan de precio' ).replace( '%s', bajan ) );
		}

		if ( iguales ) {
			// Que un 10 % no mueva un precio de 1.990 no es un error: el paso de su
			// escalera es más grande que la subida que pidió. Decirlo es la única
			// forma de que no parezca que el botón no hizo nada.
			partes.push( ( i18n.precioIguales || '%s se quedan igual' ).replace( '%s', iguales ) );
		}

		if ( sinDatos ) {
			partes.push( ( i18n.precioSinDatos || '%s sin precio o sin costo' ).replace( '%s', sinDatos ) );
		}

		precioResumen.textContent = partes.join( ' · ' );
	}

	/**
	 * Vuelve a poner los precios que había antes del último lote.
	 */
	function deshacerPrecios() {
		precioLote.forEach( function ( item ) {
			item.campo.value = item.viejo;
			item.campo.classList.toggle( 'is-pendiente', item.campo.value.trim() !== guardado( item.campo ) );

			var antes = item.campo.closest( 'td' ).querySelector( '.mipos-cat-antes' );

			if ( antes ) {
				antes.remove();
			}

			marcarFila( item.campo.closest( 'tr' ) );
		} );

		var cuantos = precioLote.length;

		precioLote = [];
		contarPendientes();
		verDeshacer();

		if ( precioResumen ) {
			precioResumen.textContent = ( i18n.precioDeshecho || 'Devueltos %s a su precio anterior' ).replace( '%s', cuantos );
		}
	}

	/**
	 * El rótulo del campo según el modo, y el redondeo apagado donde no aplica.
	 */
	function verModo() {
		if ( ! precioModo || ! precioRotulo ) {
			return;
		}

		var rotulos = {
			paso:   i18n.precioPasos || 'Cuántos pasos',
			pct:    i18n.precioPct || 'Por ciento',
			monto:  i18n.precioMonto || 'Cuántos pesos',
			margen: i18n.precioMargen || 'Margen que quiero (%)'
		};

		var porOmision = {
			paso:   '1',
			pct:    '10',
			monto:  '',
			margen: String( cfg.margen || 15 )
		};

		precioRotulo.textContent = rotulos[ precioModo.value ] || '';
		precioValor.value = porOmision[ precioModo.value ];
		precioValor.step = 'paso' === precioModo.value ? '1' : 'any';

		// En "un paso" el redondeo no se elige: el paso ES la escalera.
		if ( precioRedondeo ) {
			precioRedondeo.disabled = 'paso' === precioModo.value;
		}
	}

	if ( precioModo ) {
		precioModo.addEventListener( 'change', verModo );
		verModo();
	}

	if ( precioAplicar ) {
		precioAplicar.addEventListener( 'click', aplicarPrecios );
	}

	if ( precioDeshacer ) {
		precioDeshacer.addEventListener( 'click', deshacerPrecios );
	}

	// Enter en un campo que no sea el del codigo guardaria... y de paso
	// enviaria el formulario de impresion, que ahora envuelve la tabla. Se
	// corta aca: Enter saca el foco, y al salir del campo se guarda solo.
	tabla.addEventListener( 'keydown', function ( e ) {
		if (
			'Enter' === e.key &&
			e.target.classList.contains( 'mipos-cat-campo' ) &&
			! e.target.classList.contains( 'mipos-cat-codigo' )
		) {
			e.preventDefault();
			e.target.blur();
		}
	} );

	contarElegidos();
	revisarLote();

	// Imprimir con un código a medio corregir sacaría la etiqueta con el
	// código VIEJO, que es peor que no sacarla: se pega y no lee lo que
	// corresponde. Se guarda primero, y si algo falló no se imprime.
	var formImprimir = document.querySelector( '.mipos-cat-form' );

	if ( formImprimir ) {
		formImprimir.addEventListener( 'submit', function ( e ) {
			if ( ! pendientes().length ) {
				return;
			}

			e.preventDefault();

			guardarTodo().then( function ( fallos ) {
				if ( ! fallos ) {
					// `submit()` no vuelve a disparar este evento, y sí respeta
					// el `target="_blank"` del formulario.
					formImprimir.submit();
				}
			} );
		} );
	}

	/* ---------- modo lector ---------- */

	if ( ! modoCodigos ) {
		return;
	}

	var campos = [].slice.call( tabla.querySelectorAll( '.mipos-cat-codigo' ) );

	/**
	 * Pasa el cursor al siguiente producto que siga sin código.
	 *
	 * Se salta los ya hechos en vez de recargar la lista: si las filas
	 * desaparecieran al guardarlas, la de abajo subiría justo cuando vas a
	 * escanearla y terminarías marcando la equivocada.
	 *
	 * @param {number} desde Índice actual.
	 */
	function siguiente( desde ) {
		for ( var i = desde + 1; i < campos.length; i++ ) {
			if ( '' === campos[ i ].value.trim() ) {
				campos[ i ].focus();
				campos[ i ].scrollIntoView( { block: 'center' } );
				return;
			}
		}

		// No queda ninguno en esta página.
		var fin = document.getElementById( 'mipos-cat-fin' );

		if ( ! fin ) {
			fin = document.createElement( 'p' );
			fin.id = 'mipos-cat-fin';
			fin.className = 'mipos-cat-fin';
			fin.textContent = i18n.finPagina || 'Listo con esta página.';
			tabla.parentNode.insertBefore( fin, tabla.nextSibling );
		}

		fin.scrollIntoView( { block: 'center' } );
	}

	tabla.addEventListener( 'keydown', function ( e ) {
		if ( 'Enter' !== e.key || ! e.target.classList.contains( 'mipos-cat-codigo' ) ) {
			return;
		}

		// El lector manda Enter; sin esto se enviaría el formulario de la página.
		e.preventDefault();

		var campo = e.target;
		var i     = campos.indexOf( campo );

		limpiarAviso( campo );

		if ( '' === campo.value.trim() ) {
			siguiente( i );
			return;
		}

		guardar( campo ).then( function ( ok ) {
			if ( ok ) {
				siguiente( i );
			} else {
				// Código repetido: el cursor NO se mueve, para poder corregir
				// sin perder el sitio.
				campo.select();
			}
		} );
	} );

	// El cursor arranca en el primero que falte.
	for ( var i = 0; i < campos.length; i++ ) {
		if ( '' === campos[ i ].value.trim() ) {
			campos[ i ].focus();
			break;
		}
	}

	/* ---------- la cámara, si el navegador la trae ---------- */

	var botonCamara = document.getElementById( 'mipos-cat-escanear' );
	var sinCamara   = document.getElementById( 'mipos-cat-camara-no' );

	// El botón solo donde de verdad funciona; donde no, se deja el texto que
	// explica dónde sí. Esconder las dos cosas — que es lo que hacía antes —
	// dejaba la función invisible para siempre.
	if ( botonCamara && window.MIPOS_SCANNER && window.MIPOS_SCANNER.disponible() ) {
		botonCamara.hidden = false;

		if ( sinCamara ) {
			sinCamara.hidden = true;
		}

		// El último campo de código que tuvo el foco. Tocar el botón de la cámara
		// le quita el foco al campo elegido —y desde 1.86.2 la ventana se lo da a
		// su botón Cerrar—, así que sin esto el primer código iba siempre a la
		// primera fila vacía y no a la que se eligió.
		var elegido = null;

		tabla.addEventListener( 'focusin', function ( e ) {
			if ( e.target.classList && e.target.classList.contains( 'mipos-cat-codigo' ) ) {
				elegido = e.target;
			}
		} );

		botonCamara.addEventListener( 'click', function () {
			window.MIPOS_SCANNER.abrir( function ( codigo ) {
				var campo = document.activeElement;

				if ( ! campo || ! campo.classList || ! campo.classList.contains( 'mipos-cat-codigo' ) ) {
					campo = null;
				}

				// El elegido, si sigue vacío.
				if ( ! campo && elegido && -1 !== campos.indexOf( elegido ) && '' === elegido.value.trim() ) {
					campo = elegido;
				}

				// Y si no, el primero que siga vacío.
				if ( ! campo ) {
					campo = campos.filter( function ( c ) {
						return '' === c.value.trim();
					} )[ 0 ];
				}

				if ( ! campo ) {
					return false;
				}

				campo.value = codigo;

				var i = campos.indexOf( campo );

				return guardar( campo ).then( function ( ok ) {
					if ( ok ) {
						siguiente( i );
					}

					// Se sigue escaneando: el error, si lo hubo, encima del vídeo.
					// Si se guardó, qué hacer ahora: la lectura siguiente espera a
					// que se aparte este producto (`cuadroVacio`).
					return ok
						? ( i18n.camaraSiguiente || '%s guardado. Aparta el producto y apunta al siguiente.' ).replace( '%s', codigo )
						: ( campo.closest( 'td' ).querySelector( '.mipos-cat-aviso' ) || {} ).textContent;
				} );
			}, { cuadroVacio: true } );
		} );
	}
}() );
