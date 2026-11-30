/* The v2 dashboard: one static page, the views are drawn here from JSON (the server section in servers.js and server-tabs.js, with the components of ui.js).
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
	var baseTitle = doc.title;
	var state = { nonce: '', n: '', data: '', user: 0, usage: null, logout: '', holder: null };
	var memory = {};
	var current = null;
	var timings = { navigations: [] };
	var STORE_AGE = 5 * 60 * 1000;

	window.__v2 = timings;

	try { strings = JSON.parse( doc.getElementById( 'bs-v2-strings' ).textContent ) || {}; } catch ( e ) { strings = {}; }

	function now() { return window.performance && performance.now ? performance.now() : Date.now(); }

	var ui = window.bsV2UI;
	var h = ui.h;
	var clear = ui.clear;
	var S = window.bsV2Servers;

	function routeUrl( route ) { return base + ( route ? route.replace( /^\/+|\/+$/g, '' ) + '/' : '' ); }

	function currentRoute() {
		var path = location.pathname;
		if ( 0 !== path.indexOf( basePath ) ) { return ''; }
		return path.slice( basePath.length ).replace( /^\/+|\/+$/g, '' );
	}

	// -- storage (the last view, for a fast return; this tab only, cleared at logout) -----------------------

	function storeKey( route ) { return 'bsv2:' + build + ':' + route; }

	function storeGet( route ) {
		try {
			var raw = sessionStorage.getItem( storeKey( route ) );
			var got = raw ? JSON.parse( raw ) : null;
			return got && got.at && Date.now() - got.at < STORE_AGE ? got : null;
		} catch ( e ) { return null; }
	}

	function storeSet( route, payload ) {
		try {
			sessionStorage.setItem( 'bsv2:user', String( state.user ) );
			sessionStorage.setItem( storeKey( route ), JSON.stringify( { at: Date.now(), payload: payload } ) );
		} catch ( e ) { /* storage may be off */ }
	}

	function storeClear() {
		try {
			Object.keys( sessionStorage ).forEach( function ( key ) { if ( 0 === key.indexOf( 'bsv2:' ) ) { sessionStorage.removeItem( key ); } } );
		} catch ( e ) { /* ignore */ }
		memory = {};
	}

	// -- pieces ---------------------------------------------------------------------------------------------------

	function stateDot( tone, text ) { return h( 'span', { 'class': 'beltoft-services-state is-' + ( tone || 'off' ) }, [ text ] ); }

	// The server rows of the overview: the same table as the server list.
	function serverTable( rows, live ) {
		return S.renderList( { data: { rows: rows, buttons: [] }, live: { rows: live } }, ctx() ).querySelector( '.v2-table' );
	}

	function section( heading, link, linkText, body, cls ) {
		return h( 'section', { 'class': 'beltoft-services-ov__section ' + ( cls || '' ) }, [
			h( 'div', { 'class': 'beltoft-services-ov__head' }, [ h( 'h2', {}, [ heading ] ), link ? h( 'a', { href: link.href, 'data-v2': link.v2 ? true : null }, [ linkText ] ) : null ] ),
			body
		] );
	}

	function plainRows( rows ) {
		return h( 'div', { 'class': 'beltoft-services-ov__rows' }, rows.map( function ( row ) {
			return h( 'a', { 'class': 'beltoft-services-ov__row', href: row.url }, [
				h( 'span', { 'class': 'beltoft-services-ov__id' }, [ h( 'b', {}, [ row.name ] ), row.sub ? h( 'span', { 'class': 'beltoft-services-srv__sub' }, [ row.sub ] ) : null ] ),
				h( 'span', { 'class': 'beltoft-services-ov__end' }, [ stateDot( row.tone, row.state ), row.renews ? h( 'span', { 'class': 'beltoft-services-srv__sub' }, [ row.renews ] ) : null ] )
			] );
		} ) );
	}

	// -- views ----------------------------------------------------------------------------------------------------

	function renderOverview( body ) {
		var data = body.data;
		var live = ( body.live && body.live.servers ) || {};
		var wrap = h( 'div', { 'class': 'beltoft-services-overview' } );
		var cols = h( 'div', { 'class': 'beltoft-services-ov__cols' } );
		var col = h( 'div', { 'class': 'beltoft-services-ov__col' } );

		title.textContent = strings.overview || '';

		if ( data.attention && data.attention.length ) {
			wrap.appendChild( h( 'div', { 'class': 'beltoft-services-ov__attention', role: 'status' }, data.attention.map( function ( item ) {
				return h( 'div', {}, [ stateDot( item.tone, item.state ), h( 'span', {}, [ h( 'b', {}, [ item.name ] ), ( item.sep || '' ) + ' ' + item.text ] ), h( 'a', { href: item.link }, [ item.label ] ) ] );
			} ) ) );
		}

		if ( data.welcome && data.welcome.cards && ! data.server_count && ! data.sections.some( function ( s ) { return s.rows.length; } ) ) {
			wrap.appendChild( h( 'section', { 'class': 'beltoft-services-ov__welcome' }, [
				h( 'h2', {}, [ data.welcome.name ? strings.welcome + ', ' + data.welcome.name : strings.welcome ] ),
				h( 'div', { 'class': 'beltoft-services-ov__cards' }, data.welcome.cards.map( function ( card, i ) {
					return h( 'div', { 'class': 'beltoft-services-ov__card' }, [ h( 'span', { 'class': 'beltoft-services-ov__label' }, [ card.label ] ), h( 'h3', {}, [ card.title ] ), h( 'p', {}, [ card.text ] ), h( 'a', { 'class': 'beltoft-services-ov__btn' + ( 0 === i ? '' : ' is-ghost' ), href: card.url }, [ card.button ] ) ] );
				} ) )
			] ) );
		}

		function slot( node, n ) { col.appendChild( h( 'div', { 'class': 'beltoft-services-ov__slot', style: 'order:' + n }, [ node ] ) ); }

		slot( section( strings.servers, { href: routeUrl( 'servers' ), v2: true }, strings.back, data.servers.length ? serverTable( data.servers, live ) : ui.empty( strings.empty ), 'beltoft-services-ov__servers' ), 1 );

		data.sections.forEach( function ( s ) {
			var n = 'domains' === s.key ? 2 : ( 'licenses' === s.key ? 3 : ( 'apps' === s.key || 'mail' === s.key ? 4 : 1 ) );
			slot( section( s.heading, s.url ? { href: s.url } : null, s.more, s.rows.length ? plainRows( s.rows ) : h( 'p', { 'class': 'beltoft-licenses__empty' }, [ s.empty ] ), 'beltoft-services-ov__' + s.key ), n );
		} );

		if ( data.payment ) {
			slot( section( strings.billing, data.payment.url ? { href: data.payment.url } : null, strings.billing_link, h( 'div', { 'class': 'beltoft-services-ov__money' }, [
				h( 'div', { 'class': 'beltoft-services-ov__moneyhead' }, [ h( 'span', { 'class': 'beltoft-services-ov__label' }, [ strings.next ] ), h( 'span', { 'class': 'beltoft-services-ov__big' }, [ data.payment.amount ] ) ] ),
				h( 'dl', {}, [ h( 'dt', {}, [ strings.due ] ), h( 'dd', {}, [ data.payment.date ] ), data.payment.covers ? h( 'dt', {}, [ strings.covers ] ) : null, data.payment.covers ? h( 'dd', {}, [ data.payment.covers ] ) : null, data.payment.card ? h( 'dt', {}, [ data.payment.label ] ) : null, data.payment.card ? h( 'dd', {}, [ data.payment.card ] ) : null ] )
			] ), 'beltoft-services-ov__billing' ), 5 );
		}

		cols.appendChild( col );
		wrap.appendChild( cols );
		wrap.appendChild( h( 'p', { 'class': 'bs-v2__more' }, [ strings.more + ' ', h( 'a', { href: classic }, [ strings.classic ] ) ] ) );
		return wrap;
	}

	// -- painting and routing -------------------------------------------------------------------------------------

	/* The route of the address and the route the data comes from: servers/<slug>/<tab> reads servers/<slug> (every tab is in that answer,
	 * so a tab switch is made from memory). */
	function dataRoute( route ) {
		var parts = route.split( '/' );
		return 'servers' === parts[ 0 ] && parts.length > 2 ? parts.slice( 0, 2 ).join( '/' ) : route;
	}

	function tabOf( route ) { var parts = route.split( '/' ); return 'servers' === parts[ 0 ] && parts.length > 2 ? parts[ 2 ] : 'overview'; }

	// What the views get from the page: how to call the routes, link, reload and switch.
	function ctx() {
		var route = currentRoute();
		return {
			holder: state.holder, usage: state.usage, routeUrl: routeUrl, classic: classic, shell: strings, slug: route.split( '/' )[ 1 ] || '',
			navigate: function ( to, push ) { return go( to, push ), undefined; },
			reload: function () { return reload( currentRoute() ); }
		};
	}

	function loadScript( file ) {
		var src = doc.querySelector( 'script[src*="v2/app.js"]' ).getAttribute( 'src' ).replace( 'v2/app.js', file );
		doc.head.appendChild( h( 'script', { src: src, defer: true } ) );
	}

	// The bars of a view are kept current by the existing live script, loaded once when a view with bars is on screen.
	function loadLiveScript() {
		if ( window.__v2LiveLoaded || ! state.usage || ! view.querySelector( '[data-usage-resource] [data-usage-bar]' ) ) { return; }
		window.__v2LiveLoaded = true;
		window.beltoftServicesUsage = state.usage;
		loadScript( 'usage-live.js' );
	}

	function markMenu( route ) {
		var first = route.split( '/' )[ 0 ];
		doc.querySelectorAll( '.bs-v2__rail a[data-v2]' ).forEach( function ( link ) {
			var r = link.getAttribute( 'data-route' );
			if ( ( '' === r && '' === first ) || ( '' !== r && r === first ) ) { link.setAttribute( 'aria-current', 'page' ); } else { link.removeAttribute( 'aria-current' ); }
		} );
	}

	// Is the customer in the middle of something (a field has the focus, a question or a form is open)? Then a refresh does not redraw the view.
	function busyView() {
		var el = doc.activeElement;
		// A question whose answer is being carried out is no longer a question: the view may be drawn with the outcome.
		var asking = Array.prototype.some.call( view.querySelectorAll( '.v2-confirm__ask' ), function ( box ) { return ! box.querySelector( '[aria-busy]' ); } );
		return !! ( doc.querySelector( 'dialog[open]' ) || asking || ( el && view.contains( el ) && /^(INPUT|TEXTAREA|SELECT)$/.test( el.tagName ) && ! ( el.closest( '.v2-confirm__ask' ) && el.closest( '.v2-confirm__ask' ).querySelector( '[aria-busy]' ) ) ) );
	}

	var pollTimer = 0;

	function paint( route, body, source, started, focus ) {
		var node;
		var tab = tabOf( route );
		var active = doc.activeElement && view.contains( doc.activeElement ) ? doc.activeElement.getAttribute( 'data-tab' ) : null;
		var held;
		var head;

		window.clearTimeout( pollTimer );

		// A pane the customer is in the middle of (an open console, a firewall list that is not sent yet, a password on screen) is left as it
		// is when the server is read again: only the head (name, state, power buttons, progress) is drawn anew.
		held = 'refresh' === source && 'server' === body.name && current === route ? view.querySelector( '[data-v2-hold], [data-console-screen]:not([hidden])' ) : null;
		head = held ? view.querySelector( '.v2-server-head' ) : null;
		if ( held && head ) {
			head.parentNode.replaceChild( S.header( body, ctx() ), head );
			schedule( route, body, tab );
			return;
		}

		if ( 'server' === body.name ) { title.textContent = body.data.name; node = S.renderServer( body, ctx(), tab ); } else if ( 'servers' === body.name ) { title.textContent = strings.servers || ''; node = S.renderList( body, ctx() ); } else { node = renderOverview( body ); }

		clear( view );
		view.appendChild( node );
		main.setAttribute( 'aria-busy', 'false' );
		doc.title = ( title.textContent ? title.textContent + ' | ' : '' ) + baseTitle;
		markMenu( route );
		current = route;
		timings.navigations.push( { route: route, source: source, ms: Math.round( now() - started ) } );

		// A tab switch keeps the focus on the tab, a new page puts it on the heading.
		if ( active ) { var again = view.querySelector( 'a[data-tab="' + active + '"]' ); if ( again ) { again.focus(); } } else if ( focus ) { title.focus(); }
		loadLiveScript();
		schedule( route, body, tab );
	}

	function schedule( route, body, tab ) {
		// A server that is working is read again every few seconds, so its state settles without a click.
		if ( 'server' === body.name && body.live && ( ( body.live.head && body.live.head.busy ) || ( body.live.server && 'busy' === body.live.server.tone ) ) ) {
			pollTimer = window.setTimeout( function () { if ( currentRoute() === route && ! busyView() ) { reload( route ); } }, 5000 );
		} else if ( 'server' === body.name && 'app' === tab && body.data.panes.app ) {
			// The App tab waits for an install or a domain change: the same pace the classic page reloads at.
			var wait = body.data.panes.app;
			var chg = wait.domain_block ? wait.domain_block.state : '';
			var ms = wait.dns ? 60000 : ( 'installing' === wait.kind || 'waiting' === wait.kind ? 20000 : ( 'applying' === chg ? 15000 : ( 'waiting' === chg ? 60000 : 0 ) ) );
			if ( ms ) { pollTimer = window.setTimeout( function () { if ( currentRoute() === route && ! busyView() && ! doc.hidden ) { reload( route ); } }, ms ); }
		}
	}

	function fail( route ) {
		clear( view );
		view.appendChild( h( 'div', { 'class': 'bs-v2__error', role: 'alert' }, [
			h( 'p', {}, [ strings.failed ] ),
			h( 'p', {}, [ h( 'button', { type: 'button', 'class': 'button bs-btn', 'data-retry': true }, [ strings.retry ] ), ' ', h( 'a', { href: classic }, [ strings.classic ] ) ] )
		] ) );
		view.querySelector( '[data-retry]' ).addEventListener( 'click', function () { go( route, false ); } );
		main.setAttribute( 'aria-busy', 'false' );
	}

	function toLogin() {
		storeClear();
		location.href = ( root.getAttribute( 'data-login' ) || ( location.origin + '/wp-login.php' ) ) + '?redirect_to=' + encodeURIComponent( location.href );
	}

	// The page's own data call goes through admin-ajax.php (lighter than REST: about 100 ms less); a nonce that ran out is renewed once by a new boot.
	function fetchView( route, renewed ) {
		var url = state.data + '&lang=' + encodeURIComponent( lang ) + '&route=' + encodeURIComponent( route ) + '&n=' + encodeURIComponent( state.n );
		return window.fetch( url, { credentials: 'same-origin', cache: 'no-store' } ).then( function ( reply ) {
			if ( 401 === reply.status ) { toLogin(); return null; }
			return reply.json().then( function ( body ) {
				if ( 403 === reply.status && body && 'beltoft_services_v2_nonce' === body.code && ! renewed ) {
					return window.fetch( bootUrl + '&lang=' + encodeURIComponent( lang ) + '&route=' + encodeURIComponent( route ), { credentials: 'same-origin', cache: 'no-store' } ).then( function ( r ) { return r.json(); } ).then( function ( boot ) {
						if ( ! boot || ! boot.n ) { throw new Error( 'boot' ); }
						state.nonce = boot.nonce; state.n = boot.n; state.usage = boot.usage;
						state.holder.nonce = boot.nonce;
						return fetchView( route, true );
					} );
				}
				return body;
			} );
		} );
	}

	function remember( route, body ) {
		body.status = 200;
		body.at = Date.now();
		memory[ dataRoute( route ) ] = body;
		storeSet( dataRoute( route ), body );
	}

	function same( a, b ) { return JSON.stringify( [ a.data, a.live ] ) === JSON.stringify( [ b.data, b.live ] ); }

	/* Reads the view of the route again (after an action, while a job runs) and draws it, unless the customer is typing. */
	function reload( route ) {
		var key = dataRoute( route );
		return fetchView( key ).then( function ( body ) {
			if ( ! body || body.code ) { return; }
			remember( route, body );
			if ( currentRoute() === route && ! busyView() ) { paint( route, body, 'refresh', now(), false ); }
		} );
	}

	function go( route, push ) {
		var started = now();
		var key = dataRoute( route );
		var cached = memory[ key ];
		var fresh = cached && cached.at && Date.now() - cached.at < 20000;

		if ( push ) { history.pushState( { route: route }, '', routeUrl( route ) ); }

		// The deliberate moment: from memory the view is drawn at once, the live data settles in behind it.
		if ( cached ) {
			paint( route, cached, 'memory', started, ! push || key !== dataRoute( current || '' ) );
			if ( fresh ) { return Promise.resolve(); }
		} else {
			main.setAttribute( 'aria-busy', 'true' );
			clear( view );
			view.appendChild( ui.skeleton( 3 ) );
		}

		return fetchView( key ).then( function ( body ) {
			if ( ! body ) { return; }
			if ( body.code ) {
				if ( ! cached ) { fail( route ); }
				return;
			}
			remember( route, body );
			if ( currentRoute() !== route ) { return; }
			if ( ! cached ) { paint( route, body, 'network', started, true ); } else if ( ! same( cached, body ) && ! busyView() ) { paint( route, body, 'refresh', now(), false ); }
		} ).catch( function () { if ( ! cached ) { fail( route ); } } );
	}

	// -- start ----------------------------------------------------------------------------------------------------

	function start() {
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
		}

		window.fetch( bootUrl + query, { credentials: 'same-origin', cache: 'no-store' } ).then( function ( reply ) {
			if ( 401 === reply.status ) { reply.json().then( function ( body ) { if ( body && body.login ) { root.setAttribute( 'data-login', body.login ); } toLogin(); } ).catch( toLogin ); return null; }
			return reply.json();
		} ).then( function ( boot ) {
			var first;
			var last = null;
			if ( ! boot ) { return; }
			timings.boot_ms = Math.round( now() - bootStarted );

			if ( boot.build && boot.build !== build ) {
				try { if ( ! sessionStorage.getItem( 'bsv2:reloaded' ) ) { sessionStorage.setItem( 'bsv2:reloaded', '1' ); location.reload(); return; } } catch ( e ) { /* ignore */ }
			}

			// Another customer than the one the stored copy was made for: forget it and draw again.
			try { last = sessionStorage.getItem( 'bsv2:user' ); } catch ( e ) { last = null; }
			if ( last && String( boot.user.id ) !== last ) { storeClear(); if ( stored ) { clear( view ); stored = null; } }

			state.nonce = boot.nonce;
			state.holder = { root: boot.api.root, stepUpUrl: boot.api.stepUp, nonce: boot.nonce, strings: boot.api.strings || {} };
			state.n = boot.n;
			state.data = boot.data;
			state.user = boot.user.id;
			state.usage = boot.usage;
			state.logout = boot.logout;

			who.hidden = false;
			clear( who );
			who.appendChild( h( 'span', {}, [ boot.user.name ] ) );
			who.appendChild( h( 'a', { href: boot.logout, 'data-logout': true }, [ strings.logout ] ) );
			who.querySelector( '[data-logout]' ).addEventListener( 'click', storeClear );

			first = boot.first;
			if ( 200 === first.status ) {
				remember( route, first );
				if ( stored && current === route ) { if ( ! same( stored.payload, first ) ) { paint( route, first, 'refresh', now(), false ); } } else { paint( route, first, 'boot', bootStarted, false ); }
				timings.first_data = Math.round( now() );
			} else if ( ! stored ) {
				fail( route );
			}
		} ).catch( function () { if ( ! stored ) { fail( route ); } } );
	}

	doc.addEventListener( 'click', function ( event ) {
		var link = event.target.closest ? event.target.closest( 'a[data-v2]' ) : null;
		var url;
		if ( ! link || event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || '_blank' === link.getAttribute( 'target' ) || ! state.nonce ) { return; }
		url = new URL( link.href, location.href );
		if ( url.origin !== location.origin ) { return; }
		event.preventDefault();
		go( url.pathname.slice( basePath.length ).replace( /^\/+|\/+$/g, '' ), true );
	} );

	// The console script (the existing one) reports through the classic status bar; here its messages are toasts.
	window.beltoftStatus = window.beltoftStatus || ( function () {
		function open( text, tone ) { return ui.toast( text, tone, strings.ok || 'OK' ); }
		return {
			busy: function ( text, scope, button ) { if ( button ) { button.disabled = true; } return open( text, 'busy' ); },
			done: function ( handle, text ) { ( handle || open( text, 'ok' ) ).done( text ); },
			fail: function ( handle, text ) { ( handle || open( text, 'error' ) ).fail( text ); },
			info: function ( text ) { open( text, 'info' ); },
			locked: function () { return false; },
			phrase: function ( input ) { return input ? input.value : ''; }
		};
	}() );

	window.addEventListener( 'popstate', function () { if ( state.nonce ) { go( currentRoute(), false ); } } );

	start();
}() );
