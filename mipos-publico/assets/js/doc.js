/* global html2canvas, MIPOS_DOC */
/**
 * Botones "Descargar imagen" y "Compartir" de los documentos tamaño carta.
 *
 * El PDF lo sigue haciendo el navegador con window.print(). Esto es solo para
 * la imagen, que es lo que de verdad se manda por WhatsApp.
 */
( function () {
	'use strict';

	var cfg = window.MIPOS_DOC || {};
	var i18n = cfg.i18n || {};

	var hoja = document.querySelector( '.hoja' );
	var barra = document.querySelector( '.barra' );

	if ( ! hoja || ! barra || 'undefined' === typeof html2canvas ) {
		return;
	}

	/**
	 * ¿Este navegador sabe compartir archivos?
	 *
	 * Se pregunta por la capacidad y no por si la pantalla es táctil: Firefox
	 * de Android y Safari en modo escritorio no comparten archivos aunque el
	 * dedo sí toque.
	 */
	function puedeCompartir() {
		if ( ! navigator.canShare || ! navigator.share || 'undefined' === typeof File ) {
			return false;
		}

		try {
			var sonda = new File( [ '' ], 'x.png', { type: 'image/png' } );
			return navigator.canShare( { files: [ sonda ] } );
		} catch ( e ) {
			return false;
		}
	}

	function aviso( texto ) {
		var p = document.getElementById( 'mipos-doc-aviso' );

		if ( ! p ) {
			p = document.createElement( 'p' );
			p.id = 'mipos-doc-aviso';
			p.style.cssText = 'margin:0;color:#b32d2e;font-size:12px;flex-basis:100%';
			barra.appendChild( p );
		}

		p.textContent = texto || '';
	}

	/**
	 * Dibuja la hoja en un canvas.
	 *
	 * html2canvas retrata la vista de PANTALLA, no la de impresión. En un
	 * teléfono de 375 px la hoja está estrujada y la imagen saldría con el
	 * texto reacomodado, nada parecido al PDF. Por eso se le fija el ancho de
	 * hoja durante la captura y se le devuelve el suyo al terminar.
	 *
	 * @param {Function} listo Recibe el canvas.
	 * @param {Function} falla Recibe el error.
	 */
	function capturar( listo, falla ) {
		var anchoPrevio = hoja.style.width;
		var padPrevio = hoja.style.padding;

		// El ancho se saca de la propia hoja (`max-width`, que son los 210 mm
		// del A4, o 297 si es apaisada) en vez de traerlo de la configuración.
		// Antes venía un número fijo de 900 px que el `max-width` capaba a 794
		// sin decir nada: el valor de la config era mentira. Así además la
		// captura se adapta sola a un documento apaisado.
		var anchoHoja = parseFloat( window.getComputedStyle( hoja ).maxWidth );

		if ( ! anchoHoja ) {
			anchoHoja = cfg.anchoCaptura || 900;
		}

		hoja.style.width = anchoHoja + 'px';
		hoja.style.padding = '48px 40px';

		html2canvas( hoja, {
			scale: 2,
			backgroundColor: '#ffffff',
			useCORS: true,
			logging: false,
			windowWidth: anchoHoja + 120
		} ).then( function ( canvas ) {
			hoja.style.width = anchoPrevio;
			hoja.style.padding = padPrevio;
			listo( canvas );
		} ).catch( function ( error ) {
			hoja.style.width = anchoPrevio;
			hoja.style.padding = padPrevio;
			falla( error );
		} );
	}

	/**
	 * Del canvas al archivo.
	 *
	 * `toBlob` puede lanzar SecurityError si el canvas quedó contaminado, que
	 * es lo que pasa cuando el logo se sirve desde otro dominio (un CDN de
	 * imágenes, por ejemplo). No es recuperable: se avisa y se manda a usar el
	 * PDF, que no tiene ese problema.
	 *
	 * @param {Function} listo Recibe el blob.
	 * @param {Function} falla Se llama si no hubo blob.
	 */
	function aBlob( canvas, listo, falla ) {
		try {
			canvas.toBlob( function ( blob ) {
				if ( ! blob ) {
					falla();
					return;
				}

				listo( blob );
			}, 'image/png' );
		} catch ( e ) {
			falla();
		}
	}

	function nombreArchivo() {
		return ( cfg.archivo || 'documento' ) + '.png';
	}

	function conBoton( boton, texto, tarea ) {
		var original = boton.textContent;

		boton.disabled = true;
		boton.textContent = texto;
		aviso( '' );

		tarea( function () {
			boton.disabled = false;
			boton.textContent = original;
		} );
	}

	function descargar( boton ) {
		conBoton( boton, i18n.generando, function ( fin ) {
			var rendirse = function () {
				aviso( i18n.errorImagen );
				fin();
			};

			capturar( function ( canvas ) {
				aBlob( canvas, function ( blob ) {
					var url = URL.createObjectURL( blob );
					var a = document.createElement( 'a' );

					a.href = url;
					a.download = nombreArchivo();
					document.body.appendChild( a );
					a.click();
					a.remove();

					// Darle tiempo al navegador a empezar la descarga.
					setTimeout( function () {
						URL.revokeObjectURL( url );
					}, 10000 );

					fin();
				}, rendirse );
			}, rendirse );
		} );
	}

	function compartir( boton ) {
		conBoton( boton, i18n.generando, function ( fin ) {
			var rendirse = function () {
				aviso( i18n.errorImagen );
				fin();
			};

			capturar( function ( canvas ) {
				aBlob( canvas, function ( blob ) {
					var archivo = new File( [ blob ], nombreArchivo(), { type: 'image/png' } );

					navigator.share( {
						files: [ archivo ],
						title: cfg.titulo || ''
					} ).catch( function ( error ) {
						// Cancelar el diálogo no es un error que valga la pena
						// mostrar: el usuario ya sabe que canceló.
						if ( error && 'AbortError' !== error.name ) {
							aviso( i18n.errorCompartir );
						}
					} ).then( fin, fin );
				}, rendirse );
			}, rendirse );
		} );
	}

	var btnDescargar = document.createElement( 'button' );
	btnDescargar.type = 'button';
	btnDescargar.className = 'sec';
	btnDescargar.textContent = i18n.descargar;
	btnDescargar.addEventListener( 'click', function () {
		descargar( btnDescargar );
	} );
	barra.appendChild( btnDescargar );

	if ( puedeCompartir() ) {
		var btnCompartir = document.createElement( 'button' );
		btnCompartir.type = 'button';
		btnCompartir.textContent = i18n.compartir;
		btnCompartir.addEventListener( 'click', function () {
			compartir( btnCompartir );
		} );
		barra.appendChild( btnCompartir );
	}
}() );
