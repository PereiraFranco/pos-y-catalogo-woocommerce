/* Ventana emergente que aloja las pantallas del POS */
( function () {
	'use strict';

	var cfg = window.MIPOS_MODAL || {};
	var shell = null;
	var frame = null;
	var titleEl = null;
	var fullLink = null;
	var lastFocus = null;

	function build() {
		if ( shell ) {
			return;
		}

		shell = document.createElement( 'div' );
		shell.className = 'miposm';
		shell.hidden = true;
		shell.innerHTML =
			'<div class="miposm__backdrop" data-miposm-close></div>' +
			'<div class="miposm__box" role="dialog" aria-modal="true" aria-labelledby="miposm-title">' +
				'<header class="miposm__head">' +
					'<h2 id="miposm-title"></h2>' +
					'<div class="miposm__actions">' +
						'<a class="miposm__full" target="_blank" rel="noopener"></a>' +
						'<button type="button" class="miposm__x" data-miposm-close aria-label="' +
							( cfg.i18n && cfg.i18n.close ? cfg.i18n.close : 'Cerrar' ) + '">&times;</button>' +
					'</div>' +
				'</header>' +
				'<div class="miposm__body"><div class="miposm__loading"></div><iframe title=""></iframe></div>' +
			'</div>';

		document.body.appendChild( shell );

		frame = shell.querySelector( 'iframe' );
		titleEl = shell.querySelector( '#miposm-title' );
		fullLink = shell.querySelector( '.miposm__full' );
		fullLink.textContent = cfg.i18n && cfg.i18n.full ? cfg.i18n.full : 'Abrir en pantalla completa';

		shell.addEventListener( 'click', function ( event ) {
			if ( event.target.closest( '[data-miposm-close]' ) ) {
				close();
			}
		} );

		frame.addEventListener( 'load', function () {
			shell.classList.remove( 'is-loading' );
		} );
	}

	function open( url, title ) {
		build();

		lastFocus = document.activeElement;
		titleEl.textContent = title || '';
		frame.title = title || '';
		fullLink.href = url.replace( /[?&]mipos_modal=1/, '' );

		shell.classList.add( 'is-loading' );
		shell.hidden = false;
		document.body.classList.add( 'miposm-open' );
		frame.src = url;
	}

	function close() {
		if ( ! shell || shell.hidden ) {
			return;
		}

		shell.hidden = true;
		frame.src = 'about:blank';
		document.body.classList.remove( 'miposm-open' );

		if ( lastFocus && lastFocus.focus ) {
			lastFocus.focus();
		}

		// Si la pantalla de abajo muestra datos del POS, se refresca al cerrar.
		if ( cfg.reloadOnClose ) {
			window.location.reload();
		}
	}

	function modalUrl( href ) {
		return href + ( href.indexOf( '?' ) === -1 ? '?' : '&' ) + 'mipos_modal=1';
	}

	document.addEventListener( 'click', function ( event ) {
		var trigger = event.target.closest( '.mipos-modal-trigger a, a.mipos-modal-trigger, [data-mipos-modal]' );

		if ( ! trigger ) {
			return;
		}

		var href = trigger.getAttribute( 'data-mipos-modal' ) || trigger.getAttribute( 'href' );

		if ( ! href || href === '#' ) {
			return;
		}

		// Los marcados como `mipos-modal-desk` abren la ventana solo en el
		// computador; en el teléfono se siguen como cualquier enlace.
		//
		// `closest` y no `classList`: WordPress pone la clase del nodo en el
		// `<li>` de la barra, no en el `<a>` —por eso el selector de arriba
		// empieza por `.mipos-modal-trigger a`—, así que hay que subir a
		// buscarla. De paso funciona igual si algún día va en el propio enlace.
		//
		// Una media query y no un olfateo del navegador: con los portátiles
		// táctiles, detectar el dedo nunca acierta. 782 px es el corte que ya
		// usan WordPress y todo el CSS del plugin.
		if ( trigger.closest( '.mipos-modal-desk' ) &&
			window.matchMedia( '( max-width: 782px )' ).matches ) {
			return;
		}

		event.preventDefault();
		open( modalUrl( href ), trigger.getAttribute( 'data-mipos-title' ) || trigger.textContent.trim() );
	} );

	document.addEventListener( 'keydown', function ( event ) {
		if ( 'Escape' === event.key && shell && ! shell.hidden ) {
			close();
		}
	} );

	window.miposModal = {
		open: function ( href, title ) {
			open( modalUrl( href ), title );
		},
		close: close
	};
}() );
