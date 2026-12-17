/**
 * Affiliate Click Insights beacon.
 *
 * Sends one small request when a visitor clicks an affiliate link. No cookies,
 * no storage, no visitor IDs. The link itself is never changed or redirected.
 */
( function () {
	'use strict';

	var cfg = window.acliConfig;
	if ( ! cfg || ! cfg.endpoint ) {
		return;
	}

	var hosts = cfg.hosts || [];
	var paths = cfg.paths || [];
	var siteHost = location.hostname.replace( /^www\./, '' );
	var lastKey = '';
	var lastTime = 0;

	function hostMatches( host ) {
		host = host.replace( /^www\./, '' ).toLowerCase();
		for ( var i = 0; i < hosts.length; i++ ) {
			var d = hosts[ i ];
			if ( host === d || host.slice( -( d.length + 1 ) ) === '.' + d ) {
				return true;
			}
		}
		return false;
	}

	function isAffiliate( a ) {
		var url;
		try {
			url = new URL( a.href, location.href );
		} catch ( e ) {
			return false;
		}
		if ( url.protocol !== 'http:' && url.protocol !== 'https:' ) {
			return false;
		}
		if ( hostMatches( url.hostname ) ) {
			return true;
		}
		if ( paths.length && url.hostname.replace( /^www\./, '' ) === siteHost ) {
			var p = url.pathname.toLowerCase();
			if ( p.slice( -1 ) !== '/' ) {
				p += '/';
			}
			for ( var i = 0; i < paths.length; i++ ) {
				if ( p.indexOf( paths[ i ] ) === 0 ) {
					return true;
				}
			}
		}
		return false;
	}

	function buttonType( a ) {
		var tagged = a.closest( '[data-acli-button]' );
		if ( tagged ) {
			return tagged.getAttribute( 'data-acli-button' );
		}
		if ( a.querySelector( 'img' ) ) {
			return 'image';
		}
		var cls = ( a.className && a.className.baseVal !== undefined ? a.className.baseVal : a.className ) || '';
		if ( /button|btn/i.test( cls ) || a.getAttribute( 'role' ) === 'button' || a.closest( '.wp-block-button' ) ) {
			return 'button';
		}
		if ( a.closest( 'table' ) ) {
			return 'table';
		}
		return 'text';
	}

	function sectionFor( a ) {
		var headings = document.querySelectorAll( 'h2, h3' );
		var found = '';
		for ( var i = 0; i < headings.length; i++ ) {
			// DOCUMENT_POSITION_FOLLOWING (4): the link comes after this heading.
			if ( headings[ i ].compareDocumentPosition( a ) & 4 ) {
				found = headings[ i ].textContent;
			} else {
				break;
			}
		}
		return found.replace( /\s+/g, ' ' ).trim().slice( 0, 150 );
	}

	function positionOf( a ) {
		var links = document.querySelectorAll( 'a[href]' );
		var n = 0;
		for ( var i = 0; i < links.length; i++ ) {
			if ( isAffiliate( links[ i ] ) ) {
				n++;
				if ( links[ i ] === a ) {
					return n;
				}
			}
		}
		return 0;
	}

	function labelFor( a ) {
		var text = a.getAttribute( 'data-acli-label' ) || a.textContent || '';
		if ( ! text.trim() ) {
			var img = a.querySelector( 'img[alt]' );
			text = img ? img.getAttribute( 'alt' ) : a.getAttribute( 'aria-label' ) || '';
		}
		return text.replace( /\s+/g, ' ' ).trim().slice( 0, 191 );
	}

	function send( a ) {
		var href = a.href;
		var now = Date.now();
		if ( href === lastKey && now - lastTime < 1500 ) {
			return;
		}
		lastKey = href;
		lastTime = now;

		var body = JSON.stringify( {
			url: href,
			post: cfg.postId || 0,
			label: labelFor( a ),
			button: buttonType( a ),
			section: sectionFor( a ),
			position: positionOf( a )
		} );

		var sent = false;
		if ( navigator.sendBeacon ) {
			try {
				sent = navigator.sendBeacon( cfg.endpoint, new Blob( [ body ], { type: 'application/json' } ) );
			} catch ( e ) {
				sent = false;
			}
		}
		if ( ! sent && window.fetch ) {
			fetch( cfg.endpoint, {
				method: 'POST',
				body: body,
				keepalive: true,
				credentials: 'omit',
				headers: { 'Content-Type': 'application/json' }
			} ).catch( function () {} );
		}
	}

	function onClick( e ) {
		if ( e.type === 'auxclick' && e.button !== 1 ) {
			return;
		}
		var a = e.target && e.target.closest ? e.target.closest( 'a[href]' ) : null;
		if ( a && isAffiliate( a ) ) {
			send( a );
		}
	}

	document.addEventListener( 'click', onClick, true );
	document.addEventListener( 'auxclick', onClick, true );
} )();
