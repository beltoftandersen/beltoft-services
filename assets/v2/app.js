/* The v2 dashboard: one static page; this file is its engine (boot, routing, data, redraw). The views are drawn by their own scripts, which register
 * with ui.view() (overview.js, servers.js and the tab scripts of the features), from the components of ui.js.
 *
 * Flow: the page (user-free, cached) loads this script; start() asks admin-ajax who is there and for the first view (one request: the
 * answer holds the REST nonce); later views are read from the REST route and kept in memory, so going back to a view paints at once and
 * refreshes behind it. Every text from the server is put in with textContent, never as HTML. The status poll of the server bars is the
 * existing assets/usage-live.js, loaded once when a view with bars is on screen.
 *
 * window.__v2 holds timings for the measurements (no data of the customer).
 */
( function () {
	'use strict';

	var doc = document;
	var root = doc.documentElement;
	var lang = root.getAttribute( 'lang' ) || 'en';
	var base = root.getAttribute( 'data-base' ) || '/';
	var classic = root.getAttribute( 'data-classic' ) || '/';
	var bootUrl = root.getAttribute( 'data-boot' ) || '';
	var build = root.getAttribute( 'data-build' ) || '';
	var basePath = new URL( base, location.href ).pathname;
	var strings = {};
	var view = doc.getElementById( 'bs-v2-view' );
	var title = doc.getElementById( 'bs-v2-title' );
	var main = doc.getElementById( 'bs-v2-main' );
	var who = doc.getElementById( 'bs-v2-who' );
	var menuButton = doc.getElementById( 'bs-v2-menu' );
	var menuHere = doc.getElementById( 'bs-v2-menu-here' );
	var hereHref = '';
	var rail = doc.getElementById( 'bs-v2-rail' );
	var baseTitle = doc.title;
	var state = { nonce: '', n: '', data: '', user: 0, usage: null, logout: '', holder: null, holderSet: null };
	// The holder of the REST calls, known when the boot answer came: a call made earlier (a page drawn from the stored copy) waits for it.
	var holderLater = new Promise( function ( resolve ) {
		state.holderSet = resolve;
	} );
	var memory = {};
	var kinds = {};
	var current = null;
	var timings = { navigations: [] };
	// Set when the customer did something (a write went out, a view was told to read again): the next page drawn is read fresh.
	var acted = false;
	var countsTimer = 0;
	var countsBusy = false;
	var countsLast = 0;
	var STORE_AGE = 5 * 60 * 1000;

	window.__v2 = timings;

	try {
		strings = JSON.parse( doc.getElementById( 'bs-v2-strings' ).textContent ) || {};
	} catch ( e ) {
		strings = {};
	}

	function now() {
		return window.performance && performance.now ? performance.now() : Date.now();
	}

	var ui = window.bsV2UI;
	var h = ui.h;
	var clear = ui.clear;

	function routeUrl( route ) {
		return base + ( route ? route.replace( /^\/+|\/+$/g, '' ) + '/' : '' );
	}

	function currentRoute() {
		var path = location.pathname;
		if ( 0 !== path.indexOf( basePath ) ) {
			return '';
		}
		return path.slice( basePath.length ).replace( /^\/+|\/+$/g, '' );
	}

	// -- storage (the last view, for a fast return; this tab only, cleared at logout) -----------------------

	// The mark of this login (a cookie the server sets, a hash and nothing else). Every copy is kept and read under it, and nothing is kept or
	// read without it: the page is the same for everybody, so before the boot answers this is all the script knows about who is here.
	function loginMark() {
		var m = doc.cookie.match( /(?:^|; )bsv2_who=([a-f0-9]+)/ );
		return m ? m[ 1 ] : '';
	}

	function storeKey( route ) {
		var mark = loginMark();
		return mark ? 'bsv2:' + build + ':' + mark + ':' + route : '';
	}

	function storeGet( route ) {
		try {
			var key = storeKey( route );
			var raw = key ? sessionStorage.getItem( key ) : null;
			var got = raw ? JSON.parse( raw ) : null;
			return got && got.at && Date.now() - got.at < STORE_AGE ? got : null;
		} catch ( e ) {
			return null;
		}
	}

	function storeSet( route, payload ) {
		var key = storeKey( route );
		if ( ! key ) {
			return;
		}
		try {
			sessionStorage.setItem( 'bsv2:user', String( state.user ) );
			sessionStorage.setItem( key, JSON.stringify( { at: Date.now(), payload: payload } ) );
		} catch ( e ) {
			/* storage may be off */
		}
	}

	// Forgets what is kept of an area (its list and its detail pages: every address under its first segment), in memory and in the session.
	function dropArea( route ) {
		var first = String( route || '' ).split( '/' )[ 0 ];
		var prefix = storeKey( first );
		var mine = function ( key ) {
			return '' === first ? '' === key : key === first || 0 === key.indexOf( first + '/' );
		};

		Object.keys( memory ).forEach( function ( key ) {
			if ( mine( key ) ) {
				delete memory[ key ];
			}
		} );
		if ( ! prefix ) {
			return;
		}
		try {
			Object.keys( sessionStorage ).forEach( function ( key ) {
				var head = storeKey( '' );
				if ( 0 === key.indexOf( head ) && mine( key.slice( head.length ) ) ) {
					sessionStorage.removeItem( key );
				}
			} );
		} catch ( e ) {
			/* ignore */
		}
	}

	// The customer did something that changes what the lists say: the area they are in and the overview are read fresh from now on.
	function didSomething() {
		acted = true;
		dropArea( currentRoute() );
		dropArea( '' );
		askCounts();
	}

	function storeClear() {
		try {
			Object.keys( sessionStorage ).forEach( function ( key ) {
				if ( 0 === key.indexOf( 'bsv2:' ) ) {
					sessionStorage.removeItem( key );
				}
			} );
		} catch ( e ) {
			/* ignore */
		}
		memory = {};
		kinds = {};
	}

	// -- views --------------------------------------------------------------------------------------------------

	/* A view is registered by its own script with ui.view( def ) (overview.js, servers.js). def:
	 *   segment    the first part of its addresses ('' is the overview);
	 *   names      the names its data comes under (the view's route() in PHP);
	 *   noStore    optional: names (of those in names) whose answer is kept in memory only, never in the browser's session storage;
	 *   dataRoute  optional: the route its data is read from when several addresses share one answer (a server and its tabs);
	 *   title      function ( body, words ) -> the page title;
	 *   render     function ( body, ctx, route ) -> node;
	 *   partial    optional: function ( body, ctx, view ) -> true when it drew only a part itself (a pane the customer is working in);
	 *   wait       optional: function ( body, route ) -> milliseconds until the view is read again by itself, 0 for never;
	 *   frame      optional: function ( route, ctx, known, onScreen ) -> the page while its data is read (ui.frame): what is known is drawn
	 *              for real. known( name ) gives the cached part (data, never live) of the last answer of that name, or null; onScreen is
	 *              the answer the customer is looking at now, or null.
	 * This file knows no view by name. */
	function viewFor( route ) {
		var first = route.split( '/' )[ 0 ];
		var found = null;
		ui.views.forEach( function ( def ) {
			if ( def.segment === first ) {
				found = def;
			}
		} );
		return found;
	}

	function viewOf( body, route ) {
		var found = null;
		ui.views.forEach( function ( def ) {
			if ( def.names.indexOf( body.name ) >= 0 ) {
				found = def;
			}
		} );
		return found || viewFor( route );
	}

	function dataRoute( route ) {
		var def = viewFor( route );
		return def && def.dataRoute ? def.dataRoute( route ) : route;
	}

	function changedHands() {
		if ( undefined === state.mark || loginMark() === state.mark ) {
			return false;
		}
		storeClear();
		clear( view );
		window.location.reload();
		return true;
	}

	function storeSweep() {
		var keep = storeKey( '' );
		try {
			Object.keys( sessionStorage ).forEach( function ( key ) {
				if (
					0 === key.indexOf( 'bsv2:' ) &&
					'bsv2:user' !== key &&
					'bsv2:reloaded' !== key &&
					( ! keep || 0 !== key.indexOf( keep ) )
				) {
					sessionStorage.removeItem( key );
				}
			} );
		} catch ( e ) {
			/* ignore */
		}
	}

	// -- what is known before the data comes ------------------------------------------------------------------------

	/* The cached part of the last answer of each name (words, tab list: never the live part), kept for this tab's session: a view draws
	 * the frame of a page it has not read yet from it. Forgotten with the rest at logout and when another customer is here (storeClear). */

	function known( name ) {
		var raw;
		if ( ! kinds[ name ] ) {
			try {
				raw = storeKey( '~kind:' + name ) ? sessionStorage.getItem( storeKey( '~kind:' + name ) ) : null;
				kinds[ name ] = raw ? JSON.parse( raw ) : null;
			} catch ( e ) {
				kinds[ name ] = null;
			}
		}
		return kinds[ name ] || null;
	}

	function keepKind( body ) {
		if ( ! body || ! body.name || ! body.data ) {
			return;
		}
		kinds[ body.name ] = body.data;
		if ( ! storeKey( '' ) ) {
			return;
		}
		try {
			sessionStorage.setItem( storeKey( '~kind:' + body.name ), JSON.stringify( body.data ) );
		} catch ( e ) {
			/* storage may be off */
		}
	}

	/* The scripts of an area that are loaded when one of its addresses is opened (the page lists them by the first part of the address):
	 * they run in the order given. Resolves when they are in, also when one failed (the view is then simply not there). */
	var lazy = {};
	var lazyDone = {};

	try {
		lazy = JSON.parse( doc.getElementById( 'bs-v2-lazy' ).textContent ) || {};
	} catch ( e ) {
		lazy = {};
	}

	function ensure( route ) {
		var first = route.split( '/' )[ 0 ];
		var list = Object.prototype.hasOwnProperty.call( lazy, first ) && Array.isArray( lazy[ first ] ) ? lazy[ first ] : [];
		if ( ! list.length ) {
			return null;
		}
		if ( ! lazyDone[ first ] ) {
			lazyDone[ first ] = new Promise( function ( resolve ) {
				var left = list.length;
				function one() {
					left -= 1;
					if ( left <= 0 ) {
						resolve();
					}
				}
				list.forEach( function ( src ) {
					var el = doc.createElement( 'script' );
					el.src = src;
					el.async = false;
					el.onload = one;
					el.onerror = one;
					doc.head.appendChild( el );
				} );
			} ).then( function () {
				lazyDone[ first ] = true;
			} );
		}
		return true === lazyDone[ first ] ? null : lazyDone[ first ];
	}

	/* While the next page is read the page the customer is on stays as it is, and a thin line runs at the top (the busy state of the main
	 * part draws it). Only when there is no page to keep (the first one of a visit, or after a failure) the frame of the page is drawn. */
	function pageKept() {
		return null !== current && !! view.firstChild && ! view.querySelector( '.bs-v2__error' );
	}

	function drawWaiting( route ) {
		if ( pageKept() ) {
			return;
		}
		drawLoading( route );
	}

	/* The page while its data is read: the view's own frame, else lines in the shape of the address (a list, or a page with tabs). */
	function drawLoading( route ) {
		var def = viewFor( route );
		var parts = route ? route.split( '/' ) : [];
		var on = current && viewFor( current ) === def ? memory[ dataRoute( current ) ] || null : null;
		var node = null;
		try {
			node = def && def.frame ? def.frame( route, ctx(), known, on ) : null;
		} catch ( e ) {
			node = null;
		}
		clear( view );
		view.appendChild(
			node ||
				ui.frame(
					parts.length > 1
						? { detail: true, tabs: 4, sections: [ null, null ] }
						: parts.length
						? { sections: [ null ] }
						: { head: false, cols: true, sections: [ null, null, null, null ] }
				)
		);
	}

	// What the views get from the page: how to call the routes, link, reload and switch.
	function ctx() {
		var route = currentRoute();
		return {
			// Read when used, not when drawn: a page painted from the stored copy is drawn before the boot answer set them.
			get holder() {
				return state.holder || { pending: holderLater };
			},
			get usage() {
				return state.usage;
			},
			routeUrl: routeUrl,
			classic: classic,
			shell: strings,
			route: route,
			slug: route.split( '/' )[ 1 ] || '',
			navigate: function ( to, push ) {
				return go( to, push ), undefined;
			},
			reload: function () {
				didSomething();
				return reload( currentRoute() );
			},
			// The answer of another view (its data and live part), read without drawing it: a step of one page that holds a form of another.
			read: function ( to ) {
				return fetchView( dataRoute( to ) );
			}
		};
	}

	function loadScript( file ) {
		var src = doc.querySelector( 'script[src*="v2/app.js"]' ).getAttribute( 'src' ).replace( 'v2/app.js', file );
		doc.head.appendChild( h( 'script', { src: src, defer: true } ) );
	}

	// The bars of a view are kept current by the existing live script, loaded once when a view with bars is on screen.
	function loadLiveScript() {
		if ( window.__v2LiveLoaded || ! state.usage || ! view.querySelector( '[data-usage-resource] [data-usage-bar]' ) ) {
			return;
		}
		window.__v2LiveLoaded = true;
		window.beltoftServicesUsage = state.usage;
		loadScript( 'usage-live.js' );
	}

	/* keep: the name in the bar stays that of the page still shown (the menu already marks where the customer is going). */
	function markMenu( route, keep ) {
		var first = route.split( '/' )[ 0 ];
		var here = '';
		var href = '';
		doc.querySelectorAll( '.bs-v2__rail a[data-v2]' ).forEach( function ( link ) {
			var r = link.getAttribute( 'data-route' );
			if ( ( '' === r && '' === first ) || ( '' !== r && r === first ) ) {
				link.setAttribute( 'aria-current', 'page' );
				href = link.getAttribute( 'href' ) || '';
				// The name without the number a count part puts beside it.
				here = link.firstChild ? link.firstChild.textContent : '';
			} else {
				link.removeAttribute( 'aria-current' );
			}
		} );
		if ( menuHere && ! keep ) {
			menuHere.textContent = here;
			menuHere.classList.remove( 'is-trail' );
			hereHref = href;
		}
	}

	// A page whose heading says what the bar already says (the list of an area) does not say it twice: the heading of the page stays for
	// screen readers (the h1), its line in the view is taken out. A page of one thing (a service, an order page) has its own name.
	function namedByBar() {
		var head = view.querySelector( '.v2-header' );
		var name = head ? head.querySelector( '.v2-header__title' ) : null;
		var own = '';
		var area = '';
		if ( head && name && head.classList.contains( 'is-detail' ) && menuHere && '' !== menuHere.textContent ) {
			// A page of one thing: the bar reads "Area / name", as the classic bar does (markMenu wrote the area again for this page).
			var copy = name.cloneNode( true );
			copy.querySelectorAll( '.v2-header__hint' ).forEach( function ( hint ) {
				hint.remove();
			} );
			own = copy.textContent.trim();
			if ( '' !== own ) {
				// The trail: the area is a link to its list, the page that is open is plain text.
				area = menuHere.textContent;
				menuHere.textContent = '';
				menuHere.appendChild( '' !== hereHref ? ui.h( 'a', { href: hereHref, 'data-v2': true }, [ area ] ) : doc.createTextNode( area ) );
				menuHere.appendChild( doc.createTextNode( ' / ' ) );
				menuHere.appendChild( ui.h( 'span', { 'aria-current': 'page' }, [ own ] ) );
				menuHere.classList.add( 'is-trail' );
			}
		}
		if ( head ) {
			head.classList.toggle(
				'is-in-bar',
				!! name &&
					! head.classList.contains( 'is-detail' ) &&
					! head.querySelector( '.v2-header__back' ) &&
					!! menuHere &&
					'' !== menuHere.textContent &&
					name.textContent === menuHere.textContent
			);
		}
	}

	// The folded menu: below the breakpoint the rail is a list behind one button (the style hides it until data-open). It closes when a
	// link is chosen, on Escape (the focus goes back to the button) and on a click outside; opening puts the focus on the current entry.
	function menuOpen( open, focus ) {
		var target;
		menuButton.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		if ( open ) {
			rail.setAttribute( 'data-open', '' );
			target = rail.querySelector( 'a[aria-current="page"]' ) || rail.querySelector( 'a:not([hidden])' );
			if ( focus && target ) {
				target.focus();
			}
		} else {
			rail.removeAttribute( 'data-open' );
		}
	}

	function foldMenu() {
		if ( ! menuButton || ! rail ) {
			return;
		}
		menuButton.addEventListener( 'click', function () {
			menuOpen( 'true' !== menuButton.getAttribute( 'aria-expanded' ), true );
		} );
		rail.addEventListener( 'click', function ( event ) {
			if ( event.target.closest && event.target.closest( 'a' ) ) {
				menuOpen( false );
			}
		} );
		doc.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key && 'true' === menuButton.getAttribute( 'aria-expanded' ) ) {
				menuOpen( false );
				if ( rail.contains( doc.activeElement ) ) {
					menuButton.focus();
				}
			}
		} );
		doc.addEventListener( 'click', function ( event ) {
			if (
				'true' === menuButton.getAttribute( 'aria-expanded' ) &&
				! rail.contains( event.target ) &&
				! menuButton.contains( event.target )
			) {
				menuOpen( false );
			}
		} );
	}

	// The Create menu of the bar (a details element, so it opens without this script): it closes when an entry is chosen, on Escape (the
	// focus goes back to its button) and on a click outside.
	function createMenu() {
		var box = doc.getElementById( 'bs-v2-create' );
		if ( ! box ) {
			return;
		}
		doc.addEventListener( 'click', function ( event ) {
			if ( box.open && ( ! box.contains( event.target ) || ( event.target.closest && event.target.closest( 'a' ) ) ) ) {
				box.open = false;
			}
		} );
		doc.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key && box.open ) {
				box.open = false;
				box.querySelector( 'summary' ).focus();
			}
		} );
	}

	// Is the customer in the middle of something (a field has the focus, a question or a form is open)? Then a refresh does not redraw the view.
	function busyView() {
		var el = doc.activeElement;
		// A question whose answer is being carried out is no longer a question: the view may be drawn with the outcome.
		var asking = Array.prototype.some.call( view.querySelectorAll( '.v2-confirm__ask' ), function ( box ) {
			return ! box.querySelector( '[aria-busy]' );
		} );
		// A tick box, a radio or a button that has the focus after a click is no typing; a disabled field neither (a switch being carried out).
		var typing =
			el &&
			view.contains( el ) &&
			! el.disabled &&
			/^(INPUT|TEXTAREA|SELECT)$/.test( el.tagName ) &&
			! ( 'INPUT' === el.tagName && /^(checkbox|radio|button|submit|reset|image)$/i.test( el.type || '' ) );
		var answered = typing && el.closest( '.v2-confirm__ask' ) && el.closest( '.v2-confirm__ask' ).querySelector( '[aria-busy]' );
		// The step "Review and pay" (its frame, or a hidden one still waiting for its payment) is never drawn over by a refresh.
		return !! ( doc.querySelector( 'dialog[open]' ) || asking || view.querySelector( '.v2-pay' ) || ( typing && ! answered ) );
	}

	var pollTimer = 0;
	var loadTimer = 0;

	function paint( route, body, source, started, focus ) {
		var def = viewOf( body, route );
		var active = doc.activeElement && view.contains( doc.activeElement ) ? doc.activeElement.getAttribute( 'data-tab' ) : null;
		var again;

		window.clearTimeout( pollTimer );
		window.clearTimeout( loadTimer );
		if ( ! def ) {
			fail( route );
			return;
		}

		// A service the customer only sees (held by the e-mail address alone) is drawn without anything that acts.
		ui.setReadOnly( !! ( body && body.live && true === body.live.read_only ) );

		// A view may keep what the customer is working in and draw only a part of itself when it is read again.
		if ( 'refresh' === source && current === route && def.partial && def.partial( body, ctx(), view ) ) {
			schedule( def, route, body );
			return;
		}

		title.textContent = def.title( body, strings ) || '';
		clear( view );
		if ( ui.isReadOnly() && strings.readOnly ) {
			view.appendChild( ui.notice( 'info', strings.readOnly ) );
		}
		view.appendChild( def.render( body, ctx(), route ) );
		main.setAttribute( 'aria-busy', 'false' );
		doc.title = ( title.textContent ? title.textContent + ' | ' : '' ) + baseTitle;
		markMenu( route );
		namedByBar();
		current = route;
		timings.navigations.push( { route: route, source: source, ms: Math.round( now() - started ) } );

		// A tab switch keeps the focus on the tab, a new page puts it on the heading.
		if ( active ) {
			again = view.querySelector( 'a[data-tab="' + active + '"]' );
			if ( again ) {
				again.focus();
			}
		} else if ( focus ) {
			title.focus();
		}
		loadLiveScript();
		schedule( def, route, body );
	}

	// A view that waits for something (a job, an install) is read again by itself. A tab nobody looks at, or a customer in the middle of
	// something, puts the read off by the same wait instead of dropping it.
	function schedule( def, route, body ) {
		var ms = def && def.wait ? def.wait( body, route ) : 0;
		if ( ! ms ) {
			return;
		}
		pollTimer = window.setTimeout( function tick() {
			if ( currentRoute() !== route ) {
				return;
			}
			if ( doc.hidden || busyView() ) {
				pollTimer = window.setTimeout( tick, ms );
				return;
			}
			reload( route );
		}, ms );
	}

	function fail( route ) {
		window.clearTimeout( loadTimer );
		clear( view );
		view.appendChild(
			h( 'div', { class: 'bs-v2__error', role: 'alert' }, [
				h( 'p', {}, [ strings.failed ] ),
				h( 'p', {}, [
					h( 'button', { type: 'button', class: 'button bs-btn', 'data-retry': true }, [ strings.retry ] ),
					strings.classic ? ' ' : null,
					strings.classic ? h( 'a', { href: classic }, [ strings.classic ] ) : null
				] )
			] )
		);
		view.querySelector( '[data-retry]' ).addEventListener( 'click', function () {
			go( route, false );
		} );
		main.setAttribute( 'aria-busy', 'false' );
	}

	// The session is gone (the server answered 401, or the cookie of a call is dead): to the login page, the address the server named.
	function toLogin( body ) {
		if ( body && body.login ) {
			root.setAttribute( 'data-login', body.login );
		}
		storeClear();
		location.href =
			( root.getAttribute( 'data-login' ) || location.origin + '/wp-login.php' ) +
			'?redirect_to=' +
			encodeURIComponent( location.href );
	}

	// The page's own data call goes through admin-ajax.php (lighter than REST: about 100 ms less); a nonce that ran out is renewed once by a new boot.
	function fetchView( route, renewed ) {
		var url =
			state.data +
			'&lang=' +
			encodeURIComponent( lang ) +
			'&route=' +
			encodeURIComponent( route ) +
			'&n=' +
			encodeURIComponent( state.n );
		return window.fetch( url, { credentials: 'same-origin', cache: 'no-store' } ).then( function ( reply ) {
			if ( 401 === reply.status ) {
				reply.json().then( toLogin, function () {
					toLogin();
				} );
				return null;
			}
			return reply.json().then( function ( body ) {
				if ( 403 === reply.status && body && 'beltoft_services_v2_nonce' === body.code && ! renewed ) {
					return window
						.fetch( bootUrl + '&lang=' + encodeURIComponent( lang ) + '&route=' + encodeURIComponent( route ), {
							credentials: 'same-origin',
							cache: 'no-store'
						} )
						.then( function ( r ) {
							return r.json();
						} )
						.then( function ( boot ) {
							if ( ! boot || ! boot.n ) {
								throw new Error( 'boot' );
							}
							state.nonce = boot.nonce;
							state.n = boot.n;
							state.usage = boot.usage;
							state.holder.nonce = boot.nonce;
							return fetchView( route, true );
						} );
				}
				return body;
			} );
		} );
	}

	// -- the numbers beside the menu, and the calls of the page --------------------------------------------------------

	/* What the boot says about this customer alone is drawn by the parts of the scripts ('boot.<key>'). Used at the start and again after
	 * the customer has done something (a delete or a purchase changes the numbers). */
	function drawExtras( extras ) {
		Object.keys( extras || {} ).forEach( function ( key ) {
			if ( ui.parts[ 'boot.' + key ] ) {
				ui.parts[ 'boot.' + key ]( extras[ key ], doc );
			}
		} );
	}

	/* The numbers are asked from the same boot call as at the start (never from a copy kept for a route: they are this customer's alone). */
	function askCounts() {
		window.clearTimeout( countsTimer );
		// At most one read in five seconds, whatever the views do.
		countsTimer = window.setTimeout(
			function () {
				countsLast = Date.now();
				if ( countsBusy || ! state.nonce ) {
					return;
				}
				countsBusy = true;
				window
					.fetch( bootUrl + '&lang=' + encodeURIComponent( lang ) + '&route=', { credentials: 'same-origin', cache: 'no-store' } )
					.then( function ( reply ) {
						return 200 === reply.status ? reply.json() : null;
					} )
					.then( function ( boot ) {
						// Another customer than the one this page is for is never drawn.
						if ( boot && boot.user && boot.user.id === state.user ) {
							drawExtras( boot.extras );
						}
					} )
					.catch( function () {
						/* the numbers stay as they were */
					} )
					.then( function () {
						countsBusy = false;
					} );
			},
			Math.max( 800, 5000 - ( Date.now() - countsLast ) )
		);
	}

	/* The calls the views make to the REST routes go through window.beltoftApi.call (assets/api.js, shared with the classic pages, left as it
	 * is). Here, on this page only: a write marks that the customer did something; an answer of a dead session (401, or a nonce that is
	 * refused again after the one retry with the fresh nonce api.js stored) leads to the login page, as a view read does. */
	function guardCalls() {
		var api = window.beltoftApi;
		var original = api && api.call;

		if ( ! original ) {
			return;
		}
		api.call = function ( target, options ) {
			var method = ( options && options.method ) || 'GET';
			var mine = 'GET' !== method;

			function judged( reply ) {
				if ( reply && ( 401 === reply.status || reply.expired ) ) {
					return window
						.fetch( bootUrl + '&lang=' + encodeURIComponent( lang ) + '&route=' + encodeURIComponent( '' ), {
							credentials: 'same-origin',
							cache: 'no-store'
						} )
						.then( function ( check ) {
							if ( 401 !== check.status ) {
								return reply;
							}
							return check.json().then(
								function ( body ) {
									toLogin( body );
									return reply;
								},
								function () {
									toLogin();
									return reply;
								}
							);
						} )
						.catch( function () {
							return reply;
						} );
				}
				return reply;
			}

			return original( target, options ).then( function ( reply ) {
				if ( reply && reply.expired ) {
					// The nonce ran out: api.js has kept the fresh one from the answer; the call that was refused ran nothing, so it is sent once more.
					return original( target, options ).then( function ( again ) {
						if ( mine && again && ! again.expired && 401 !== again.status ) {
							didSomething();
						}
						return judged( again );
					} );
				}
				if ( mine ) {
					didSomething();
				}
				return judged( reply );
			} );
		};
	}

	function remember( route, body ) {
		body.status = 200;
		body.at = Date.now();
		var def = viewOf( body, route );
		memory[ dataRoute( route ) ] = body;
		// An answer a view marks as not to be stored (its live part holds something the customer would not want left in the browser's
		// storage, such as a licence key) stays in memory for this page only.
		if ( ! ( def && def.noStore && def.noStore.indexOf( body.name ) >= 0 ) ) {
			storeSet( dataRoute( route ), body );
		}
		keepKind( body );
	}

	function same( a, b ) {
		return JSON.stringify( [ a.data, a.live ] ) === JSON.stringify( [ b.data, b.live ] );
	}

	/* Reads the view of the route again (after an action, while a job runs) and draws it, unless the customer is typing. */
	function reload( route ) {
		var key = dataRoute( route );
		return fetchView( key ).then(
			function ( body ) {
				if ( ! body || body.code ) {
					rearm( route );
					return;
				}
				remember( route, body );
				if ( currentRoute() === route && ! busyView() ) {
					paint( route, body, 'refresh', now(), false );
				} else {
					rearm( route );
				}
			},
			function () {
				rearm( route );
			}
		);
	}

	/* A read that drew nothing (the customer was typing, the call was refused or failed) must not end the wait of a view that reads
	 * itself again: the wait is set anew from the last answer the page holds. */
	function rearm( route ) {
		var body = memory[ dataRoute( route ) ];
		var def = body ? viewOf( body, route ) : null;
		window.clearTimeout( pollTimer );
		if ( def && currentRoute() === route ) {
			schedule( def, route, body );
		}
	}

	// A dialog of the page the customer leaves (Back with a form open) is closed and taken away.
	function closeDialogs() {
		doc.querySelectorAll( 'dialog.v2-modal' ).forEach( function ( dialog ) {
			if ( dialog.close ) {
				try {
					dialog.close();
				} catch ( e ) {
					/* already closed */
				}
			}
			if ( dialog.parentNode ) {
				dialog.parentNode.removeChild( dialog );
			}
		} );
	}

	function go( route, push, extra ) {
		var wait;
		closeDialogs();
		// After something the customer did, the page they come to is read fresh, not drawn from what was kept.
		if ( acted ) {
			acted = false;
			dropArea( route );
			dropArea( '' );
		}
		// Before anything is drawn (also the frame of a page while its scripts load): is this still the login the page started under?
		if ( changedHands() ) {
			return;
		}
		wait = ensure( route );
		if ( wait ) {
			// The scripts of this area are not on the page yet: the address and the menu change at once, the frame stands until they are in.
			if ( push ) {
				history.pushState( { route: route }, '', routeUrl( route ) + ( extra || '' ) );
			}
			markMenu( route, pageKept() );
			main.setAttribute( 'aria-busy', 'true' );
			drawWaiting( route );
			return wait.then( function () {
				return currentRoute() === route ? went( route, false ) : undefined;
			} );
		}
		return went( route, push, extra );
	}

	function went( route, push, extra ) {
		var started = now();
		var key = dataRoute( route );
		var cached = memory[ key ];
		var fresh = cached && cached.at && Date.now() - cached.at < 20000;

		if ( push ) {
			history.pushState( { route: route }, '', routeUrl( route ) + ( extra || '' ) );
		}

		// Another login than the one this page was started under (logged out and in again in another tab): what the page remembers is of
		// the earlier login, so the page starts again instead of drawing it.
		if ( changedHands() ) {
			return Promise.resolve();
		}

		// The deliberate moment: from memory the view is drawn at once, the live data settles in behind it.
		if ( cached ) {
			paint( route, cached, 'memory', started, ! push || key !== dataRoute( current || '' ) );
			if ( fresh ) {
				return Promise.resolve();
			}
		} else {
			// An answer that comes at once is drawn at once; only a wait the customer would notice shows the frame of the page.
			main.setAttribute( 'aria-busy', 'true' );
			markMenu( route, pageKept() );
			window.clearTimeout( loadTimer );
			loadTimer = window.setTimeout( function () {
				if ( currentRoute() === route && 'true' === main.getAttribute( 'aria-busy' ) ) {
					drawWaiting( route );
				}
			}, 120 );
		}

		return fetchView( key )
			.then( function ( body ) {
				if ( ! body ) {
					return;
				}
				if ( body.code ) {
					if ( ! cached ) {
						fail( route );
					}
					return;
				}
				remember( route, body );
				if ( currentRoute() !== route ) {
					return;
				}
				if ( ! cached ) {
					paint( route, body, 'network', started, true );
				} else if ( ! same( cached, body ) && ! busyView() ) {
					paint( route, body, 'refresh', now(), false );
				}
			} )
			.catch( function () {
				if ( ! cached ) {
					fail( route );
				}
			} );
	}

	// -- start ----------------------------------------------------------------------------------------------------

	function start() {
		var wait;
		foldMenu();
		createMenu();
		markMenu( currentRoute() );
		wait = ensure( currentRoute() );
		if ( wait ) {
			markMenu( currentRoute() );
			wait.then( boot );
		} else {
			boot();
		}
	}

	function boot() {
		var route = currentRoute();
		var stored = storeGet( dataRoute( route ) );
		var bootStarted = now();
		var query = '&lang=' + encodeURIComponent( lang ) + '&route=' + encodeURIComponent( route );

		timings.shell_ready = Math.round( now() );

		// A copy of the last visit paints first (this tab, at most five minutes old, same build); the boot then confirms who is here.
		if ( stored && stored.payload && stored.payload.name ) {
			memory[ dataRoute( route ) ] = stored.payload;
			paint( route, stored.payload, 'stored', bootStarted, false );
			timings.stored_paint = Math.round( now() );
		} else {
			markMenu( route );
			drawLoading( route );
		}

		window
			.fetch( bootUrl + query, { credentials: 'same-origin', cache: 'no-store' } )
			.then( function ( reply ) {
				if ( 401 === reply.status ) {
					reply
						.json()
						.then( toLogin )
						.catch( function () {
							toLogin();
						} );
					return null;
				}
				return reply.json();
			} )
			.then( function ( boot ) {
				var first;
				var railLogout;
				var last = null;
				if ( ! boot ) {
					return;
				}
				timings.boot_ms = Math.round( now() - bootStarted );

				if ( boot.build && boot.build === build ) {
					// This tab runs the current build: a later deploy may reload it once again.
					try {
						sessionStorage.removeItem( 'bsv2:reloaded' );
					} catch ( e ) {
						/* ignore */
					}
				}
				if ( boot.build && boot.build !== build ) {
					try {
						if ( ! sessionStorage.getItem( 'bsv2:reloaded' ) ) {
							sessionStorage.setItem( 'bsv2:reloaded', '1' );
							location.reload();
							return;
						}
					} catch ( e ) {
						/* ignore */
					}
				}

				// Another customer than the one the stored copy was made for: forget it and draw again.
				try {
					last = sessionStorage.getItem( 'bsv2:user' );
				} catch ( e ) {
					last = null;
				}
				if ( last && String( boot.user.id ) !== last ) {
					storeClear();
					if ( stored ) {
						clear( view );
						stored = null;
					}
				}
				// Copies kept under the mark of an earlier login in this tab are of no use any more: remove them.
				storeSweep();

				state.nonce = boot.nonce;
				state.holder = { root: boot.api.root, stepUpUrl: boot.api.stepUp, nonce: boot.nonce, strings: boot.api.strings || {} };
				state.holderSet( state.holder );
				state.n = boot.n;
				state.data = boot.data;
				state.user = boot.user.id;
				state.mark = loginMark();
				state.usage = boot.usage;
				state.logout = boot.logout;
				// What the boot says about this customer alone (the numbers beside the menu, the notices that wait): each key is drawn by the part
				// a script registered as 'boot.<key>'. The engine names none.
				drawExtras( boot.extras );

				// A menu entry that names a flag (data-when) is shown to the customers whose boot answer holds that flag.
				doc.querySelectorAll( '.bs-v2__rail a[data-when]' ).forEach( function ( link ) {
					link.hidden = ( boot.menu || [] ).indexOf( link.getAttribute( 'data-when' ) ) < 0;
				} );

				who.hidden = false;
				clear( who );
				who.appendChild( h( 'strong', {}, [ boot.user.name ] ) );
				if ( boot.user.email ) {
					who.appendChild( h( 'span', {}, [ boot.user.email ] ) );
				}
				// The rail's Log out has no address in the shared page (the link carries this customer's nonce): the boot answer gives it.
				railLogout = doc.getElementById( 'bs-v2-rail-logout' );
				if ( railLogout ) {
					railLogout.href = boot.logout;
					railLogout.hidden = false;
					railLogout.addEventListener( 'click', storeClear );
				}

				first = boot.first;
				if ( 200 === first.status ) {
					remember( route, first );
					if ( stored && current === route ) {
						if ( ! same( stored.payload, first ) ) {
							paint( route, first, 'refresh', now(), false );
						}
					} else {
						paint( route, first, 'boot', bootStarted, false );
					}
					timings.first_data = Math.round( now() );
				} else if ( ! stored ) {
					fail( route );
				}
			} )
			.catch( function () {
				if ( ! stored ) {
					fail( route );
				}
			} );
	}

	doc.addEventListener( 'click', function ( event ) {
		var link = event.target.closest ? event.target.closest( 'a[data-v2]' ) : null;
		var url;
		if (
			! link ||
			event.defaultPrevented ||
			event.button ||
			event.metaKey ||
			event.ctrlKey ||
			event.shiftKey ||
			event.altKey ||
			'_blank' === link.getAttribute( 'target' ) ||
			! state.nonce
		) {
			return;
		}
		url = new URL( link.href, location.href );
		if ( url.origin !== location.origin ) {
			return;
		}
		event.preventDefault();
		go( url.pathname.slice( basePath.length ).replace( /^\/+|\/+$/g, '' ), true, url.search + url.hash );
	} );

	// The console script (the existing one) reports through the classic status bar; here its messages are toasts.
	window.beltoftStatus =
		window.beltoftStatus ||
		( function () {
			function open( text, tone ) {
				return ui.toast( text, tone, strings.ok || 'OK' );
			}
			return {
				busy: function ( text, scope, button ) {
					if ( button ) {
						button.disabled = true;
					}
					return open( text, 'busy' );
				},
				done: function ( handle, text ) {
					( handle || open( text, 'ok' ) ).done( text );
				},
				fail: function ( handle, text ) {
					( handle || open( text, 'error' ) ).fail( text );
				},
				info: function ( text ) {
					open( text, 'info' );
				},
				locked: function () {
					return false;
				},
				phrase: function ( input ) {
					return input ? input.value : '';
				}
			};
		} )();

	window.addEventListener( 'popstate', function () {
		// The step "Review and pay" has an entry of its own in the history: Back from it closes the step (pay.js) and the page is not read again.
		// The step's own listener cannot go first (this one was added earlier), so the step is looked for here.
		if ( state.nonce && ! view.querySelector( '.v2-pay:not([hidden])' ) ) {
			go( currentRoute(), false );
		}
	} );

	guardCalls();
	start();
} )();
