/**
 * Leer códigos de barras con la cámara del teléfono.
 *
 * **Sin librería.** Los navegadores traen `BarcodeDetector` de fábrica; meter
 * un lector vendorizado serían ~200 KB y la segunda dependencia externa del
 * proyecto, cuando el propio navegador ya sabe hacerlo.
 *
 * Dónde está: Android con Chrome o Edge, sí. iPhone, no. Por eso `disponible()`
 * se pregunta antes de ofrecer nada — un botón que falla al tocarlo es peor que
 * no tener botón.
 *
 * Y necesita HTTPS: la cámara no se abre en una página sin cifrar. `localhost`
 * cuenta como segura, así que en pruebas locales funciona.
 *
 * Uso:
 *
 *     MIPOS_SCANNER.abrir( function ( codigo ) {
 *         // devuelve '' para seguir escaneando, o un texto para mostrarlo
 *         // como aviso encima del vídeo. También vale una promesa.
 *     } );
 */
window.MIPOS_SCANNER = ( function () {
	'use strict';

	var cfg  = window.MIPOS_SCANNER_CFG || {};
	var i18n = cfg.i18n || {};

	// Los que llevan los productos de tienda. Cuantos menos formatos, más
	// rápido detecta y menos se confunde.
	var FORMATOS = [ 'ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39' ];

	// Un código delante de la cámara se detecta muchas veces por segundo. Sin
	// esto, un solo producto se guardaría cinco veces seguidas.
	//
	// La espera vale **por cada código**, no solo para el último: con dos
	// códigos en el cuadro —el EAN de una caja y su número de serie— el
	// detector puede devolverlos alternados, y si solo se recordaba el último,
	// cada cambio contaba como lectura nueva. Medido con la 1.86.2: 14 lecturas
	// en 3 s, 7 del EAN, que en Vender son 7 unidades al carrito.
	var ESPERA_REPETIDO = 1500;

	// Cada cuánto se mira el fotograma. Cinco veces por segundo alcanza de
	// sobra para un código de barras y no calienta el teléfono.
	//
	// Con `requestAnimationFrame` la cadencia queda a merced del navegador y,
	// sobre todo, **no corre con la pestaña escondida**, que es justo lo que
	// hace imposible probar esto fuera de un aparato de verdad. Que la cámara no
	// trabaje de fondo ya lo garantiza el `visibilitychange` de más abajo, que
	// además la apaga en serio en vez de solo dejar de mirarla.
	var CADA_MS = 200;

	var capa    = null;
	var video   = null;
	var aviso   = null;
	var stream  = null;
	var lector  = null;
	var corriendo = false;
	// Código => cuándo se contó por última vez.
	var vistos  = {};

	// La opción `cuadroVacio` de `abrir()`. Con ella, después de una lectura no
	// se acepta otra hasta que la cámara deje de ver códigos `VACIO_MS`
	// seguidos: o sea, hasta que se aparte el producto. La pide el Catálogo,
	// donde cada lectura va a una fila distinta y una caja con el EAN y el
	// número de serie en el mismo cuadro dejaba la serie guardada en el producto
	// de abajo. Medio segundo y no un fotograma: un detector de verdad pierde un
	// cuadro de vez en cuando con el producto todavía delante.
	var VACIO_MS    = 500;
	var exigirVacio = false;
	var armado      = true;
	var vacioDesde  = 0;
	var alLeer  = null;
	var boton   = null;

	// La ventana está a la vista. No es lo mismo que `corriendo`: mientras la
	// cámara arranca —o si no se pudo abrir— la ventana está abierta y no hay
	// nada leyendo.
	var abierta = false;

	// Cada apertura lleva su número y cerrar lo cambia. Lo que llegue tarde de
	// una apertura vieja —el permiso de la cámara que el cliente concede
	// cuando la ventana ya se cerró— se reconoce por el número y se apaga sin
	// mostrarse. Sin esto la cámara quedaba encendida y leyendo a escondidas.
	var sesion  = 0;

	// Lo que tenía el foco antes de abrir, para devolvérselo al cerrar.
	var foco    = null;

	// El historial, para que el botón Atrás del teléfono cierre la ventana.
	//
	// `entrada`: qué apertura tiene su entrada puesta y todavía sin consumir. Se
	// mira esto y no `history.state`, que después de recargar con la ventana
	// abierta es una entrada vieja que no es de nadie.
	//
	// `volviendo`: hay un `history.back()` nuestro en camino. Es asíncrono, y su
	// `popstate` no es el botón Atrás.
	//
	// `pendiente`: una apertura que llegó con ese back todavía en camino. Su
	// entrada se pone cuando el back termina. Puesta antes, Chrome resuelve el
	// back contra la entrada que había al llamarlo, la ventana nueva queda sin
	// entrada propia y el siguiente Atrás se sale de la página (medido).
	var entrada   = 0;
	var volviendo = false;
	var pendiente = 0;

	/**
	 * ¿Este navegador puede?
	 *
	 * @return {boolean}
	 */
	function disponible() {
		return (
			'BarcodeDetector' in window &&
			!! ( navigator.mediaDevices && navigator.mediaDevices.getUserMedia )
		);
	}

	function construir() {
		if ( capa ) {
			return;
		}

		capa = document.createElement( 'div' );
		capa.className = 'mipos-camara';
		capa.hidden = true;
		capa.setAttribute( 'role', 'dialog' );
		capa.setAttribute( 'aria-modal', 'true' );
		capa.setAttribute( 'aria-label', i18n.titulo || 'Leer código con la cámara' );
		capa.innerHTML =
			'<div class="mipos-camara__caja">' +
				'<video class="mipos-camara__video" playsinline muted></video>' +
				'<div class="mipos-camara__mira" aria-hidden="true"></div>' +
				'<p class="mipos-camara__aviso" aria-live="polite"></p>' +
				'<button type="button" class="button mipos-camara__cerrar"></button>' +
			'</div>';

		document.body.appendChild( capa );

		video = capa.querySelector( '.mipos-camara__video' );
		aviso = capa.querySelector( '.mipos-camara__aviso' );
		boton = capa.querySelector( '.mipos-camara__cerrar' );

		// Como texto y no dentro del `innerHTML` de arriba: viene de la
		// traducción, y una traducción no tiene por qué poder meter etiquetas.
		boton.textContent = i18n.cerrar || 'Cerrar';

		boton.addEventListener( 'click', function () {
			cerrar();
		} );

		// Tocar fuera de la caja también cierra.
		capa.addEventListener( 'click', function ( e ) {
			if ( e.target === capa ) {
				cerrar();
			}
		} );
	}

	/**
	 * Apaga la cámara de verdad.
	 *
	 * Sin esto el teléfono se queda con la cámara encendida, gastando batería y
	 * con la luz avisando de que algo la está usando.
	 */
	function apagar() {
		corriendo = false;

		if ( stream ) {
			stream.getTracks().forEach( function ( pista ) {
				pista.stop();
			} );
			stream = null;
		}

		if ( video ) {
			video.srcObject = null;
		}
	}

	/**
	 * Cierra la ventana y apaga la cámara.
	 *
	 * @param {boolean} porAtras Lo pidió el botón Atrás del teléfono: la entrada
	 *                           del historial ya se consumió y no hay que sacarla.
	 */
	function cerrar( porAtras ) {
		var cerrada = sesion;

		// Lo primero: invalidar la apertura en curso, por si la cámara todavía
		// está arrancando.
		sesion++;
		apagar();

		if ( capa ) {
			capa.hidden = true;
		}

		if ( ! abierta ) {
			return;
		}

		abierta = false;

		// Sin desplazar la página: al cerrar, el que estaba vendiendo tiene que
		// seguir viendo lo mismo que antes de abrir.
		if ( foco && foco.focus && document.body.contains( foco ) ) {
			foco.focus( { preventScroll: true } );
		}

		foco = null;

		// La entrada que dejó `abrir()`.
		if ( true === porAtras ) {
			// La consumió el propio Atrás.
			entrada = 0;
		} else if ( pendiente === cerrada ) {
			// Nunca llegó a ponerse: no hay nada que sacar.
			pendiente = 0;
		} else if ( entrada ) {
			// Cerrada con el botón, tocando fuera o con Escape: la entrada sigue
			// ahí y el próximo Atrás no haría nada visible. Se saca.
			entrada   = 0;
			volviendo = true;
			window.history.back();
		}
	}

	/**
	 * Deja la entrada del historial de una apertura, o la aplaza si hay un back
	 * nuestro en camino.
	 *
	 * @param {number} mia Apertura.
	 */
	function ponerEntrada( mia ) {
		if ( volviendo ) {
			pendiente = mia;
			return;
		}

		try {
			window.history.pushState( { miposCamara: mia }, '' );
			entrada = mia;
		} catch ( e ) {
			// Sin historial se cierra igual con el botón.
		}
	}

	function decir( texto ) {
		if ( aviso ) {
			aviso.textContent = texto || '';
		}
	}

	/**
	 * El bucle de detección.
	 *
	 * Atado a su apertura y no solo a `corriendo`: cerrar y reabrir rápido deja
	 * una vuelta del bucle viejo esperando su `detect()`, y cuando vuelve,
	 * `corriendo` ya es true por la apertura nueva. Sin el número, se encadenaba
	 * junto al bucle nuevo y quedaban dos leyendo a la vez.
	 *
	 * @param {number} mia Apertura.
	 */
	function mirar( mia ) {
		if ( ! corriendo || mia !== sesion ) {
			return;
		}

		lector.detect( video ).then( function ( codigos ) {
			if ( ! corriendo || mia !== sesion ) {
				return;
			}

			var ahora = Date.now();

			// Con `cuadroVacio`, un cuadro sin códigos sostenido medio segundo
			// vuelve a dejar leer.
			if ( ! codigos.length ) {
				if ( exigirVacio && ! armado ) {
					vacioDesde = vacioDesde || ahora;

					if ( ahora - vacioDesde >= VACIO_MS ) {
						armado     = true;
						vacioDesde = 0;
					}
				}

				return;
			}

			vacioDesde = 0;

			if ( codigos.length ) {
				var valor = String( codigos[ 0 ].rawValue || '' ).trim();

				if (
					valor &&
					( ! exigirVacio || armado ) &&
					! ( vistos[ valor ] && ahora - vistos[ valor ] <= ESPERA_REPETIDO )
				) {
					armado = false;
					vistos[ valor ] = ahora;
					decir( valor );

					var respuesta = alLeer ? alLeer( valor ) : '';

					// Lo que llegue cuando ya se cerró, o de una apertura vieja,
					// no se escribe encima de la nueva.
					Promise.resolve( respuesta ).then( function ( texto ) {
						if ( texto && mia === sesion ) {
							decir( texto );
						}
					} );
				}
			}
		} ).catch( function () {
			// Un fotograma que no se pudo leer no es un error: se sigue.
		} ).then( function () {
			if ( corriendo && mia === sesion ) {
				window.setTimeout( function () {
					mirar( mia );
				}, CADA_MS );
			}
		} );
	}

	/**
	 * Abre la cámara.
	 *
	 * @param {Function} callback Recibe cada código leído.
	 * @param {Object}   opciones `cuadroVacio`: después de cada lectura, esperar a
	 *                            que se aparte el producto antes de aceptar otra.
	 */
	function abrir( callback, opciones ) {
		// Ya abierta: F9 o un doble toque no abren una segunda cámara encima.
		if ( ! disponible() || abierta ) {
			return;
		}

		var mia = ++sesion;

		abierta = true;
		alLeer  = callback;
		vistos  = {};
		foco    = document.activeElement;

		exigirVacio = !! ( opciones && opciones.cuadroVacio );
		armado      = true;
		vacioDesde  = 0;

		construir();
		capa.hidden = false;
		boton.focus( { preventScroll: true } );
		decir( i18n.buscando || 'Apunta al código…' );

		// Una entrada en el historial para que el botón Atrás del teléfono
		// cierre la ventana en vez de salirse de la pantalla. Es lo primero que
		// se toca para cerrar algo a pantalla completa en Android.
		ponerEntrada( mia );

		navigator.mediaDevices.getUserMedia( {
			// La trasera, que es con la que se apunta a un producto.
			video: { facingMode: { ideal: 'environment' } },
			audio: false
		} ).then( function ( s ) {
			// Se cerró mientras la cámara arrancaba. La primera vez el teléfono
			// pide permiso y eso dura lo que el cliente tarde en tocar: si en
			// ese rato se cerró, la cámara se apaga acá sin llegar a mostrarse.
			if ( mia !== sesion ) {
				s.getTracks().forEach( function ( pista ) {
					pista.stop();
				} );

				throw new Error( 'cerrada' );
			}

			stream = s;
			video.srcObject = s;
			return video.play();
		} ).then( function () {
			if ( mia !== sesion ) {
				return;
			}

			lector    = new window.BarcodeDetector( { formats: FORMATOS } );
			corriendo = true;
			mirar( mia );
		} ).catch( function ( e ) {
			// Cerrada en el camino: no hay nada que decirle a nadie.
			if ( mia !== sesion ) {
				return;
			}

			decir(
				'NotAllowedError' === e.name
					? ( i18n.sinPermiso || 'No diste permiso para usar la cámara.' )
					: ( i18n.sinCamara || 'No se pudo abrir la cámara.' )
			);
			apagar();
		} );
	}

	// Si la pestaña se esconde (llamada entrante, cambio de app), se apaga la
	// cámara igual: nadie quiere que siga encendida de fondo.
	//
	// Con la ventana abierta y no solo con la cámara corriendo: si se cambia de
	// app mientras la cámara arranca, al volver tiene que estar apagada.
	document.addEventListener( 'visibilitychange', function () {
		if ( document.hidden && abierta ) {
			cerrar();
		}
	} );

	// El botón Atrás del teléfono consume la entrada que dejó `abrir()`.
	window.addEventListener( 'popstate', function () {
		// El nuestro, el que manda `cerrar()`: no es el botón Atrás.
		if ( volviendo ) {
			volviendo = false;

			// Si en el camino se volvió a abrir, ahora sí va su entrada.
			if ( pendiente ) {
				var esa = pendiente;

				pendiente = 0;

				if ( abierta && esa === sesion ) {
					ponerEntrada( esa );
				}
			}

			return;
		}

		if ( abierta ) {
			cerrar( true );
		}
	} );

	// Donde haya teclado —un computador con cámara, un teclado conectado al
	// teléfono—, Escape cierra como en cualquier ventana.
	document.addEventListener( 'keydown', function ( e ) {
		if ( abierta && 'Escape' === e.key ) {
			e.preventDefault();
			cerrar();
		}
	} );

	return {
		disponible: disponible,
		abrir: abrir,
		cerrar: cerrar
	};
}() );
