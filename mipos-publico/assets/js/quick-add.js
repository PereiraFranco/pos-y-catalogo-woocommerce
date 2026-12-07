/* global MIPOS_QUICK */
( function () {
	'use strict';

	var cfg = window.MIPOS_QUICK || {};
	var i18n = cfg.i18n || {};
	var modal = document.getElementById( 'miposq' );

	if ( ! modal ) {
		return;
	}

	var field = {
		name: document.getElementById( 'miposq-name' ),
		barcode: document.getElementById( 'miposq-barcode' ),
		sku: document.getElementById( 'miposq-sku' ),
		price: document.getElementById( 'miposq-price' ),
		cost: document.getElementById( 'miposq-cost' ),
		stock: document.getElementById( 'miposq-stock' ),
		category: document.getElementById( 'miposq-category' ) || { value: '0' },
		status: document.getElementById( 'miposq-status' ),
		description: document.getElementById( 'miposq-description' ),
		file: document.getElementById( 'miposq-file' ),
		preview: document.getElementById( 'miposq-preview' ),
		margin: document.getElementById( 'miposq-margin' ),
		alert: document.getElementById( 'miposq-alert' ),
		save: document.getElementById( 'miposq-save' )
	};

	function url( path ) {
		return ( cfg.root || '' ) + path;
	}

	function alertBox( message, type ) {
		field.alert.innerHTML = message;
		field.alert.className = 'miposq__alert miposq__alert--' + ( type || 'info' );
		field.alert.hidden = ! message;
	}

	function open() {
		modal.hidden = false;
		document.body.classList.add( 'miposq-open' );
		alertBox( '' );
		window.setTimeout( function () {
			field.barcode.focus();
		}, 30 );
	}

	function close() {
		modal.hidden = true;
		document.body.classList.remove( 'miposq-open' );
	}

	function reset( keepCategory ) {
		[ 'name', 'barcode', 'sku', 'price', 'cost', 'stock', 'description' ].forEach( function ( key ) {
			field[ key ].value = '';
		} );

		if ( ! keepCategory ) {
			field.category.value = '0';
		}

		field.file.value = '';
		field.preview.hidden = true;
		field.preview.removeAttribute( 'src' );
		field.margin.hidden = true;
		field.barcode.focus();
	}

	function renderMargin() {
		var price = Number( field.price.value );
		var cost = Number( field.cost.value );

		if ( ! price || ! cost ) {
			field.margin.hidden = true;
			return;
		}

		var margin = ( ( price - cost ) / price ) * 100;
		var profit = price - cost;

		field.margin.textContent = 'Margen ' + margin.toFixed( 1 ) + '% · ganas ' + profit.toLocaleString();
		field.margin.className = 'miposq__field miposq__margin' + ( margin < 0 ? ' is-negative' : '' );
		field.margin.hidden = false;
	}

	function uploadImage( productId ) {
		var file = field.file.files && field.file.files[ 0 ];

		if ( ! file ) {
			return Promise.resolve( null );
		}

		var data = new FormData();
		data.append( 'file', file, file.name );

		return fetch( url( '/products/' + productId + '/image' ), {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce },
			body: data
		} ).then( function ( response ) {
			return response.json().then( function ( payload ) {
				if ( ! response.ok ) {
					throw new Error( payload && payload.message ? payload.message : i18n.noImage );
				}
				return payload;
			} );
		} );
	}

	function save() {
		if ( ! field.name.value.trim() ) {
			alertBox( i18n.needName, 'error' );
			field.name.focus();
			return;
		}

		var label = field.save.textContent;

		field.save.disabled = true;
		field.save.textContent = i18n.saving;
		alertBox( '' );

		fetch( url( '/products' ), {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce
			},
			body: JSON.stringify( {
				name: field.name.value.trim(),
				barcode: field.barcode.value.trim(),
				sku: field.sku.value.trim(),
				price: field.price.value,
				cost: field.cost.value,
				stock: field.stock.value,
				category: field.category.value,
				status: field.status.value,
				description: field.description.value
			} )
		} ).then( function ( response ) {
			return response.json().then( function ( payload ) {
				if ( ! response.ok ) {
					throw new Error( payload && payload.message ? payload.message : i18n.error );
				}
				return payload;
			} );
		} ).then( function ( product ) {
			if ( field.file.files && field.file.files[ 0 ] ) {
				field.save.textContent = i18n.uploading;
			}

			return uploadImage( product.id )
				.then( function ( image ) {
					if ( image && image.image ) {
						product.image = image.image;
					}
					return product;
				} )
				.catch( function () {
					alertBox( i18n.noImage, 'warning' );
					return product;
				} );
		} ).then( function ( product ) {
			var message = '<strong>' + i18n.created + ':</strong> ' + product.name;

			if ( product.edit_url ) {
				message += ' <a href="' + product.edit_url + '" target="_blank" rel="noopener">' + i18n.view + '</a>';
			}

			alertBox( message, 'success' );
			reset( true );

			document.dispatchEvent( new CustomEvent( 'mipos:product-created', { detail: product } ) );
		} ).catch( function ( error ) {
			alertBox( error.message, 'error' );
		} ).then( function () {
			field.save.disabled = false;
			field.save.textContent = label;
		} );
	}

	/* Eventos */

	document.addEventListener( 'click', function ( event ) {
		var trigger = event.target.closest( '.mipos-quick-trigger a, [data-mipos-quick-add]' );

		if ( trigger ) {
			event.preventDefault();
			open();
			return;
		}

		if ( event.target.closest( '[data-miposq-close]' ) ) {
			event.preventDefault();
			close();
		}
	} );

	document.addEventListener( 'keydown', function ( event ) {
		if ( 'Escape' === event.key && ! modal.hidden ) {
			close();
		}
	} );

	field.save.addEventListener( 'click', save );
	field.price.addEventListener( 'input', renderMargin );
	field.cost.addEventListener( 'input', renderMargin );

	field.barcode.addEventListener( 'keydown', function ( event ) {
		// El lector manda Enter al terminar: pasamos al nombre en vez de enviar.
		if ( 'Enter' === event.key ) {
			event.preventDefault();
			field.name.focus();
		}
	} );

	field.file.addEventListener( 'change', function () {
		var file = field.file.files && field.file.files[ 0 ];

		if ( ! file ) {
			field.preview.hidden = true;
			return;
		}

		var reader = new FileReader();

		reader.onload = function ( event ) {
			field.preview.src = event.target.result;
			field.preview.hidden = false;
		};

		reader.readAsDataURL( file );
	} );

	window.miposOpenQuickAdd = open;
}() );
