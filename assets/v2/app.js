/* The v2 dashboard (prototype): one static page, the views are drawn here from JSON.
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
	var state = { nonce: '', n: '', data: '', user: 0, usage: null, logout: '' };
	var memory = {};
	var current = null;
	var timings = { navigations: [] };
	var STORE_AGE = 5 * 60 * 1000;

	window.__v2 = timings;

	try { strings = JSON.parse( doc.getElementById( 'bs-v2-strings' ).textContent ) || {}; } catch ( e ) { strings = {}; }

	function now() { return window.performance && performance.now ? performance.now() : Date.now(); }

	/* Small element builder: h( 'a', { 'class': 'x', href: '/' }, [ child, 'text' ] ). Text children are text nodes. */
	function h( tag, attrs, children ) {
		var el = doc.createElement( tag );
		var key;
		attrs = attrs || {};
		for ( key in attrs ) {
			if ( Object.prototype.hasOwnProperty.call( attrs, key ) && null !== attrs[ key ] && false !== attrs[ key ] && undefined !== attrs[ key ] ) {
				el.setAttribute( key, true === attrs[ key ] ? '' : String( attrs[ key ] ) );
			}
		}
		( children || [] ).forEach( function ( child ) {
			if ( null === child || undefined === child || false === child ) { return; }
			el.appendChild( 'object' === typeof child ? child : doc.createTextNode( String( child ) ) );
		} );
		return el;
	}

	function clear( el ) { while ( el.firstChild ) { el.removeChild( el.firstChild ); } }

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

	function bar( item ) {
		var known = null !== item.percent && undefined !== item.percent;
		var text = item.text ? item.text : ( known ? Math.round( item.percent ) + '%' : '' );
		var el = h( 'span', { 'class': 'beltoft-services-bar', 'data-usage-bar': item.key || null, 'data-mem-state': item.state || null, hidden: ! known }, [
			h( 'span', {}, [ item.label ] ),
			h( 'span', { 'class': 'beltoft-services-bar__track', role: 'img', 'aria-label': ( item.label + ' ' + ( known ? text : '' ) ).trim() }, [ h( 'i', { 'data-usage-fill': true, style: 'width:' + ( known ? Math.round( item.percent ) : 0 ) + '%' } ) ] ),
			h( 'span', { 'data-usage-text': true }, [ text ] )
		] );
		if ( item.sub ) { el.appendChild( h( 'small', { 'class': 'beltoft-services-bar__sub', 'data-usage-sub': true }, [ item.sub ] ) ); }
		return el;
	}

	function bars( id, list ) {
		var el = h( 'span', { 'class': 'beltoft-services-srv__bars', 'data-usage-resource': id } );
		( list || [] ).forEach( function ( item ) { el.appendChild( bar( item ) ); } );
		return el;
	}

	// A server row: the markup of templates/account/servers-list.php, so account.css draws it as it draws the classic list.
	function serverRow( row, live ) {
		live = live || {};
		return h( 'a', { 'class': 'beltoft-services-srv', id: 'beltoft-service-' + row.id, href: row.route ? routeUrl( row.route ) : row.url, 'data-v2': row.route ? true : null, 'data-row': row.id }, [
			h( 'span', { 'class': 'beltoft-services-srv__id' }, [
				h( 'span', { 'data-live': 'state' }, [ stateDot( live.tone, live.state || '' ) ] ),
				h( 'span', { 'class': 'beltoft-services-srv__name' }, [ row.name ] ),
				row.details ? h( 'span', { 'class': 'beltoft-services-srv__sub' }, [ row.details ] ) : null
			] ),
			h( 'span', { 'class': 'beltoft-services-srv__state', 'data-live': 'note' }, [ live.note ? h( 'span', { 'class': 'beltoft-services-srv__sub' }, [ live.note ] ) : null ] ),
			h( 'span', { 'data-live': 'bars' }, [ bars( row.id, live.bars ) ] ),
			h( 'span', { 'class': 'beltoft-services-srv__go', 'aria-hidden': 'true' }, [ '›' ] )
		] );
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

		slot( section( strings.servers, { href: routeUrl( 'servers' ), v2: true }, strings.back, data.servers.length ? h( 'div', { 'class': 'beltoft-services-servers' }, data.servers.map( function ( row ) { return serverRow( row, live[ row.id ] ); } ) ) : h( 'p', { 'class': 'beltoft-licenses__empty' }, [ strings.empty ] ), 'beltoft-services-ov__servers' ), 1 );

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

	function renderServers( body ) {
		var data = body.data;
		var live = ( body.live && body.live.rows ) || {};
		var wrap = h( 'div', {} );

		title.textContent = strings.servers || '';

		if ( ! data.rows.length ) {
			wrap.appendChild( h( 'p', { 'class': 'beltoft-licenses__empty' }, [ strings.empty ] ) );
		} else {
			wrap.appendChild( h( 'div', { 'class': 'beltoft-services-servers' }, data.rows.map( function ( row ) { return serverRow( row, live[ row.id ] ); } ) ) );
		}

		if ( data.buttons && data.buttons.length ) {
			wrap.appendChild( h( 'p', { 'class': 'bs-v2__actions' }, data.buttons.map( function ( b ) { return h( 'a', { 'class': 'button bs-btn', href: b.url }, [ b.label ] ); } ) ) );
		}

		return wrap;
	}

	function fact( label, value, copy, labels ) {
		return h( 'div', {}, [ h( 'dt', {}, [ label ] ), h( 'dd', {}, [ copy ? h( 'code', {}, [ value ] ) : value, copy ? ' ' : null, copy ? h( 'button', { type: 'button', 'class': 'beltoft-services-copy', 'data-copy': copy, 'data-copied': labels.copied }, [ labels.copy ] ) : null ] ) ] );
	}

	function renderServer( body ) {
		var d = body.data;
		var live = ( body.live && body.live.server ) || {};
		var labels = d.labels;
		var host = d.ip || d.ip6;
		var slug = body.route.split( '/' )[ 1 ];
		var wrap = h( 'div', { 'class': 'bs-v2__server' } );
		var facts = h( 'dl', { 'class': 'beltoft-services-facts' } );
		var tabs = h( 'nav', { 'class': 'beltoft-services-tabs', 'aria-label': strings.servers }, d.tabs.map( function ( tab ) {
			var overview = 'overview' === tab.slug;
			return h( 'a', { href: overview ? routeUrl( 'servers/' + slug ) : tab.url, 'aria-current': overview ? 'page' : null, 'data-v2': overview ? true : null, title: overview ? null : strings.other_tab }, [ tab.title ] );
		} ) );

		title.textContent = d.name;
		wrap.appendChild( h( 'p', { 'class': 'bs-v2__back' }, [ h( 'a', { href: routeUrl( 'servers' ), 'data-v2': true }, [ '‹ ' + strings.back ] ) ] ) );
		wrap.appendChild( h( 'div', { 'class': 'beltoft-services-servers' }, [
			h( 'div', { 'class': 'beltoft-services-srv', 'data-row': d.id }, [
				h( 'span', { 'class': 'beltoft-services-srv__id' }, [ h( 'span', { 'data-live': 'state' }, [ stateDot( live.tone, live.state || '' ) ] ), d.renews ? h( 'span', { 'class': 'beltoft-services-srv__sub' }, [ d.renews ] ) : null ] ),
				h( 'span', { 'class': 'beltoft-services-srv__state', 'data-live': 'note' }, [ live.note ? h( 'span', { 'class': 'beltoft-services-srv__sub' }, [ live.note ] ) : null ] ),
				h( 'span', { 'data-live': 'bars' }, [ bars( d.id, live.bars ) ] )
			] )
		] ) );
		wrap.appendChild( tabs );

		if ( host ) {
			if ( d.ip ) { facts.appendChild( fact( labels.ip, d.ip, d.ip, labels ) ); }
			if ( d.ip6 ) { facts.appendChild( fact( labels.ip6, d.ip6, d.ip6, labels ) ); }
			facts.appendChild( fact( labels.login, 'ssh ' + d.ssh_user + '@' + host, 'ssh ' + d.ssh_user + '@' + host, labels ) );
		}
		facts.appendChild( fact( labels.plan, d.plan ) );
		if ( d.network ) { facts.appendChild( fact( labels.network, d.network ) ); }
		if ( d.system ) { facts.appendChild( fact( labels.system, d.system ) ); }
		wrap.appendChild( facts );

		if ( body.live && body.live.cost ) { wrap.appendChild( h( 'p', { 'class': 'beltoft-services-cost' }, [ body.live.cost ] ) ); }
		wrap.appendChild( h( 'p', { 'class': 'bs-v2__actions' }, [ h( 'a', { 'class': 'button bs-btn', href: d.classic }, [ strings.classic ] ) ] ) );

		wrap.addEventListener( 'click', function ( event ) {
			var button = event.target.closest ? event.target.closest( '.beltoft-services-copy' ) : null;
			if ( button && window.beltoftApi ) { window.beltoftApi.copy( button.getAttribute( 'data-copy' ), button ); }
		} );

		return wrap;
	}

	// -- painting and routing -------------------------------------------------------------------------------------

	function loadLiveScript() {
		var src;
		if ( window.__v2LiveLoaded || ! state.usage || ! view.querySelector( '[data-usage-resource] .beltoft-services-bar' ) ) { return; }
		window.__v2LiveLoaded = true;
		window.beltoftServicesUsage = state.usage;
		src = doc.querySelector( 'script[src*="v2/app.js"]' ).getAttribute( 'src' ).replace( 'v2/app.js', 'usage-live.js' );
		doc.head.appendChild( h( 'script', { src: src, defer: true } ) );
	}

	function markMenu( route ) {
		var first = route.split( '/' )[ 0 ];
		doc.querySelectorAll( '.bs-v2__rail a[data-v2]' ).forEach( function ( link ) {
			var r = link.getAttribute( 'data-route' );
			if ( ( '' === r && '' === first ) || ( '' !== r && r === first ) ) { link.setAttribute( 'aria-current', 'page' ); } else { link.removeAttribute( 'aria-current' ); }
		} );
	}

	function paint( route, body, source, started, focus ) {
		var node;
		if ( 'server' === body.name ) { node = renderServer( body ); } else if ( 'servers' === body.name ) { node = renderServers( body ); } else { node = renderOverview( body ); }

		clear( view );
		view.appendChild( node );
		main.setAttribute( 'aria-busy', 'false' );
		doc.title = ( title.textContent ? title.textContent + ' | ' : '' ) + baseTitle;
		markMenu( route );
		current = route;
		timings.navigations.push( { route: route, source: source, ms: Math.round( now() - started ) } );

		if ( focus ) { title.focus(); }
		loadLiveScript();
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
						return fetchView( route, true );
					} );
				}
				return body;
			} );
		} );
	}

	function repaintIfChanged( route, before, after ) {
		if ( JSON.stringify( before ) !== JSON.stringify( after ) && currentRoute() === route ) { paint( route, after, 'refresh', now(), false ); }
	}

	function go( route, push ) {
		var started = now();
		var cached = memory[ route ];

		if ( push ) { history.pushState( { route: route }, '', routeUrl( route ) ); }

		if ( cached ) {
			paint( route, cached, 'memory', started, true );
		} else {
			main.setAttribute( 'aria-busy', 'true' );
			clear( view );
			view.appendChild( h( 'div', { 'class': 'bs-v2__skeleton', 'aria-hidden': 'true' }, [ h( 'i' ), h( 'i' ), h( 'i' ) ] ) );
		}

		// Revalidate behind a painted view, or fetch a view that is not known yet.
		return fetchView( route ).then( function ( body ) {
			if ( ! body ) { return; }
			if ( body.code ) {
				if ( ! cached ) { fail( route ); }
				return;
			}
			body.status = 200;
			memory[ route ] = body;
			storeSet( route, body );
			if ( currentRoute() !== route ) { return; }
			if ( ! cached ) { paint( route, body, 'network', started, true ); } else { repaintIfChanged( route, cached, body ); }
		} ).catch( function () { if ( ! cached ) { fail( route ); } } );
	}

	// -- start ----------------------------------------------------------------------------------------------------

	function start() {
		var route = currentRoute();
		var stored = storeGet( route );
		var bootStarted = now();
		var query = '&lang=' + encodeURIComponent( lang ) + '&route=' + encodeURIComponent( route );

		timings.shell_ready = Math.round( now() );

		// A copy of the last visit paints first (this tab, at most five minutes old, same build); the boot then confirms who is here.
		if ( stored && stored.payload && stored.payload.name ) {
			memory[ route ] = stored.payload;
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
				memory[ route ] = first;
				storeSet( route, first );
				if ( stored && current === route ) { repaintIfChanged( route, stored.payload, first ); } else { paint( route, first, 'boot', bootStarted, false ); }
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

	window.addEventListener( 'popstate', function () { if ( state.nonce ) { go( currentRoute(), false ); } } );

	start();
}() );
