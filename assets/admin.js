/* SiteBrain AI Chatbot - wp-admin screens (bundled with the plugin, no external code). */
( function () {
	'use strict';
	var cfg = window.sitebrainAdmin || {};

	function format( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return String( text ).replace( /%(\d+\$)?d/g, function ( m, pos ) {
			var v = pos ? args[ parseInt( pos, 10 ) - 1 ] : args[ i++ ];
			return String( v );
		} );
	}

	// Tabs of the Get started screen (links still work without JavaScript).
	document.querySelectorAll( '.sitebrain-tabs [data-tab]' ).forEach( function ( tab ) {
		tab.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			var name = tab.getAttribute( 'data-tab' );
			document.querySelectorAll( '.sitebrain-tabs [data-tab]' ).forEach( function ( t ) {
				var on = t === tab;
				t.classList.toggle( 'nav-tab-active', on );
				t.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			} );
			document.querySelectorAll( '.sitebrain-panel' ).forEach( function ( p ) {
				p.hidden = p.getAttribute( 'data-panel' ) !== name;
			} );
		} );
	} );

	// "Use the color set on sitebrain.io.vn" disables the color input (so no color is saved).
	document.querySelectorAll( 'input[data-toggle]' ).forEach( function ( box ) {
		var target = document.querySelector( box.getAttribute( 'data-toggle' ) );
		if ( ! target ) {
			return;
		}
		box.addEventListener( 'change', function () {
			target.disabled = box.checked;
		} );
	} );

	// Confirm before disconnecting / cancelling an order (also forms added later, hence on the document, first).
	document.addEventListener(
		'submit',
		function ( e ) {
			var form = e.target;
			if ( form && form.matches && form.matches( 'form[data-confirm]' ) && ! window.confirm( form.getAttribute( 'data-confirm' ) ) ) {
				e.preventDefault();
				e.stopImmediatePropagation();
			}
		},
		true
	);

	// Prevent double submits (sign-up and chatbot creation take a few seconds).
	document.querySelectorAll( '.sitebrain form' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			if ( e.defaultPrevented ) {
				return;
			}
			form.querySelectorAll( '[type=submit]' ).forEach( function ( b ) {
				b.disabled = true;
				b.classList.add( 'sitebrain-busy' );
			} );
		} );
	} );

	var i18n = cfg.i18n || {};

	function post( fields ) {
		var body = fields instanceof window.FormData ? fields : new window.FormData();
		if ( ! ( fields instanceof window.FormData ) ) {
			Object.keys( fields ).forEach( function ( k ) {
				body.append( k, fields[ k ] );
			} );
		}
		return window.fetch( cfg.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' } ).then( function ( r ) {
			return r.json();
		} );
	}

	// ---------------------------------------------------------------- Plan & billing
	var slot = document.getElementById( 'sitebrain-order-slot' );
	var buy = document.querySelector( 'form.sitebrain-buy' );

	function setText( selector, value ) {
		document.querySelectorAll( selector ).forEach( function ( el ) {
			el.textContent = value;
		} );
	}

	// The order waiting for payment: ask wp-admin (which asks SiteBrain with the site token) every 5 seconds.
	function watchOrder() {
		var box = slot && slot.querySelector( '.sitebrain-order[data-status="pending"]' );
		if ( ! box || ! cfg.ajaxUrl ) {
			return;
		}
		var id = box.getAttribute( 'data-order' );
		var started = Date.now();
		function current() {
			var b = slot.querySelector( '.sitebrain-order' );
			return b && b.getAttribute( 'data-order' ) === id;
		}
		function later() {
			if ( current() ) {
				window.setTimeout( ask, Date.now() - started > 30 * 60000 ? 15000 : 5000 );
			}
		}
		function ask() {
			if ( ! current() ) {
				return; // Another order was made meanwhile.
			}
			post( { action: 'sitebrain_order_status', _ajax_nonce: cfg.billingNonce, order: id } )
				.then( function ( res ) {
					if ( ! res || ! res.success || ! current() ) {
						later();
						return;
					}
					var d = res.data;
					if ( 'pending' === d.status ) {
						later();
						return;
					}
					slot.innerHTML = d.html;
					if ( 'paid' === d.status ) {
						setText( '[data-sb="plan"]', d.plan );
						setText( '[data-sb="until"]', d.until );
						setText( '[data-sb="usage"]', d.usage );
						document.querySelectorAll( '.sitebrain-until' ).forEach( function ( el ) {
							el.hidden = ! d.until;
						} );
						document.querySelectorAll( '.sitebrain-plans th[data-plan] .sitebrain-badge' ).forEach( function ( el ) {
							el.hidden = el.parentNode.getAttribute( 'data-plan' ) !== d.planId;
						} );
					}
				} )
				.catch( later );
		}
		later();
	}

	if ( buy && slot ) {
		var prices = {};
		try {
			prices = JSON.parse( buy.getAttribute( 'data-prices' ) || '{}' );
		} catch ( err ) {
			prices = {};
		}
		var totalBox = buy.querySelector( '.sitebrain-total' );
		var errBox = buy.querySelector( '.sitebrain-buy-error' );
		var value = function ( name ) {
			var el = buy.querySelector( '[name="' + name + '"]:checked' ) || buy.querySelector( 'select[name="' + name + '"]' );
			return el ? el.value : '';
		};
		var total = function () {
			var p = prices[ value( 'plan' ) ] && prices[ value( 'plan' ) ][ value( 'months' ) ];
			totalBox.textContent = p ? ( 'paypal' === value( 'method' ) ? p.usd : p.vnd ) : '–';
		};
		var unlock = function () {
			buy.querySelectorAll( '[type=submit]' ).forEach( function ( b ) {
				b.disabled = false;
				b.classList.remove( 'sitebrain-busy' );
			} );
		};
		buy.addEventListener( 'change', total );
		total();
		buy.addEventListener( 'submit', function ( e ) {
			if ( e.defaultPrevented || ! window.fetch ) {
				return; // Without fetch the form posts to admin-post.php (QR on the next page / PayPal in this tab).
			}
			e.preventDefault();
			var paypal = 'paypal' === value( 'method' );
			// Opened now, while handling the click, so that pop-up blockers allow it; PayPal is loaded into it below.
			var tab = paypal ? window.open( '', '_blank' ) : null;
			errBox.hidden = true;
			post( new window.FormData( buy ) )
				.then( function ( res ) {
					unlock();
					if ( ! res || ! res.success ) {
						if ( tab ) {
							tab.close();
						}
						errBox.textContent = ( res && res.data && res.data.message ) || i18n.orderErr;
						errBox.hidden = false;
						return;
					}
					slot.innerHTML = res.data.html;
					if ( tab ) {
						if ( res.data.approveUrl ) {
							tab.opener = null;
							tab.location.href = res.data.approveUrl;
						} else {
							tab.close();
						}
					}
					slot.scrollIntoView( { behavior: 'smooth', block: 'start' } );
					watchOrder();
				} )
				.catch( function () {
					unlock();
					if ( tab ) {
						tab.close();
					}
					errBox.textContent = i18n.orderErr;
					errBox.hidden = false;
				} );
		} );
	}
	watchOrder();

	// ---------------------------------------------------------------- learning progress
	// Ask wp-admin (which asks SiteBrain with the site token) every 4 seconds.
	var box = document.querySelector( '.sitebrain-progress[data-running="1"]' );
	if ( ! box || ! cfg.ajaxUrl ) {
		return;
	}
	var bar = box.querySelector( 'progress' );
	var text = box.querySelector( '.sitebrain-progress-text' );
	var errorBox = box.querySelector( '.sitebrain-progress-error' );

	function poll() {
		var body = new window.FormData();
		body.append( 'action', 'sitebrain_status' );
		body.append( '_ajax_nonce', cfg.nonce );
		window.fetch( cfg.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( res ) {
				if ( ! res || ! res.success ) {
					window.setTimeout( poll, 8000 );
					return;
				}
				var p = res.data;
				bar.max = Math.max( 1, p.queued );
				if ( p.running ) {
					bar.value = p.done;
					text.textContent = format( i18n.learning, p.done, p.queued, p.pages );
					window.setTimeout( poll, 4000 );
					return;
				}
				bar.value = bar.max;
				box.setAttribute( 'data-running', '0' );
				text.textContent = p.pages > 0 ? format( 1 === p.pages ? i18n.ready1 : i18n.ready, p.pages ) : i18n.failed;
				if ( ! p.pages && errorBox ) {
					errorBox.querySelector( '.sitebrain-error' ).textContent = p.error || '';
					errorBox.hidden = false;
				}
			} )
			.catch( function () {
				window.setTimeout( poll, 8000 );
			} );
	}
	window.setTimeout( poll, 3000 );
} )();
