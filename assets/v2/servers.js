/* The server section of the v2 dashboard: the list, one server's header and its Overview tab, and the helpers every tab shares (calling the
 * plugin's own REST routes, running an action with its result, the tab bar). The other tabs are in server-tabs.js and register in
 * window.bsV2Servers.panes. Drawn only with the components of ui.js.
 *
 * Data: the server view from the dashboard's data call (static part, cached per customer, with every tab's pane) and its live part (power,
 * bars, the actions offered now). Actions go to the existing routes (POST resources/<id>/actions/<action> and the feature routes), with the
 * existing step-up. ctx comes from app.js: { holder, routeUrl, reload, navigate, classic, shell, tab }.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var h = ui.h;
	var panes = {};

	function fill( text, a, b ) {
		var n = 0;
		var parts = [ a, b ];
		return String( text || '' ).replace( /%(\d\$)?[sd]/g, function () { var part = parts[ n ]; n += 1; return undefined === part ? '' : String( part ); } );
	}

	// -- calling the routes ---------------------------------------------------------------------------------------

	function call( ctx, path, method, body ) {
		return window.beltoftApi.call( path, { method: method || 'GET', body: body, holder: ctx.holder } );
	}

	/* The words for a refused call: the server's own text for a 422, else a fixed line. */
	function problem( d, reply ) {
		if ( reply.expired ) { return d.t.expired; }
		if ( 429 === reply.status ) { return d.t.tooMany; }
		if ( reply.data && 'string' === typeof reply.data.message && ( 422 === reply.status || 409 === reply.status ) ) { return reply.data.message; }
		return d.t.failed;
	}

	/* Runs an action of the server and shows what happens: a toast that says it is working, then the outcome the job recorded (never a
	 * success it did not record), then the view is read again. o: { start, done, step (a step-up purpose), keep (do not reload) }.
	 * Resolves to true when the action worked. */
	function act( ctx, d, action, args, o ) {
		var opts = o || {};
		var toast = ui.toast( opts.start || d.t.queued, 'busy', d.t.ok );

		function post( code ) {
			var body = { args: args || {} };
			if ( code ) { body.step_code = code; }
			return call( ctx, d.id + '/actions/' + action, 'POST', body );
		}

		function after( reply ) {
			if ( 403 === reply.status && reply.data && 'step_up' === reply.data.code && opts.step ) {
				return window.beltoftApi.stepUp( opts.step, { holder: ctx.holder } ).then( function ( code ) {
					if ( ! code ) { toast.close(); return false; }
					return post( code ).then( after );
				} );
			}
			if ( 200 === reply.status && reply.data && reply.data.redirect ) {
				window.location.href = reply.data.redirect;
				return false;
			}
			if ( 202 !== reply.status ) {
				toast.fail( problem( d, reply ) );
				return false;
			}
			return window.beltoftApi.follow( reply.data, { holder: ctx.holder } ).then( function ( result ) {
				if ( null === result ) { toast.update( d.t.queued, 'info' ); } else if ( ! result.ok ) { toast.fail( result.text || d.t.failed ); } else { toast.done( opts.done || d.t.done ); }
				return !! ( result && result.ok );
			} );
		}

		return post( '' ).then( after ).then( function ( ok ) {
			return opts.keep ? ok : ctx.reload().then( function () { return ok; }, function () { return ok; } );
		}, function () { toast.fail( d.t.failed ); return false; } );
	}

	// -- the list -------------------------------------------------------------------------------------------------

	function usage( id, bars ) {
		var box = h( 'div', { 'class': 'v2-usage', 'data-usage-resource': id } );
		( bars || [] ).forEach( function ( bar ) {
			var node = ui.stat( { label: bar.label, percent: bar.percent, value: bar.text || '', key: bar.key, state: bar.state, sub: bar.sub } );
			if ( null === bar.percent || undefined === bar.percent ) { node.hidden = 'ok' !== bar.state && 'mem' === bar.key ? false : ! bar.text; }
			box.appendChild( node );
		} );
		return box;
	}

	function renderList( body, ctx ) {
		var rows = body.data.rows;
		var live = ( body.live && body.live.rows ) || {};
		var wrap = h( 'div', { 'class': 'v2-page' } );
		var shell = ctx.shell;

		wrap.appendChild( ui.pageHeader( { title: shell.servers, actions: ( body.data.buttons || [] ).map( function ( b ) { return ui.button( { label: b.label, tone: 'primary', href: b.url } ); } ) } ) );

		if ( ! rows.length ) {
			wrap.appendChild( ui.empty( shell.empty ) );
			return wrap;
		}

		wrap.appendChild( ui.table( {
			label: shell.servers,
			cls: 'v2-table--servers',
			columns: [
				{ label: shell.server, width: 'wide', node: function ( row ) { return h( 'span', { 'class': 'v2-cell-name' }, [ h( 'a', { href: row.route ? ctx.routeUrl( row.route ) : row.url, 'data-v2': row.route ? true : null }, [ row.name ] ), row.details ? h( 'span', { 'class': 'v2-muted' }, [ row.details ] ) : null ] ); } },
				{ label: shell.state, node: function ( row ) { var l = live[ row.id ] || {}; return h( 'span', { 'class': 'v2-cell-state' }, [ ui.status( l.tone, l.state || '' ), l.note ? h( 'span', { 'class': 'v2-muted' }, [ l.note ] ) : null ] ); } },
				{ label: shell.usage, node: function ( row ) { return usage( row.id, ( live[ row.id ] || {} ).bars ); } },
				{ label: null, sr: shell.renews, width: 'narrow', node: function ( row ) { return h( 'span', { 'class': 'v2-muted' }, [ row.renews || '' ] ); } }
			],
			rows: rows
		} ) );

		return wrap;
	}

	// -- one server -----------------------------------------------------------------------------------------------

	function powerButton( ctx, d, name ) {
		var t = d.t;
		if ( 'start' === name ) {
			return ui.button( { label: t.start, tone: 'secondary', onClick: function () { return act( ctx, d, 'start', {}, { start: t.startStart, done: t.running } ); } } );
		}
		return ui.dangerButton( { label: t[ name ], tone: 'secondary', confirmTone: 'primary', confirmLabel: t[ name + 'Yes' ], text: t[ name + 'Text' ], t: t,
			onConfirm: function () { return act( ctx, d, name, {}, { start: t[ name + 'Start' ], done: t[ name + 'Done' ] } ); } } );
	}

	function renameNode( ctx, d, pane ) {
		var t = d.t;
		var open;
		if ( ! pane || ! pane.can_rename ) { return h( 'h2', { 'class': 'v2-header__title' }, [ d.name ] ); }
		open = h( 'button', { type: 'button', 'class': 'v2-header__rename', 'aria-label': fill( t.renameLabel, d.name ) }, [ h( 'span', {}, [ d.name ] ), h( 'span', { 'class': 'v2-header__hint', 'aria-hidden': 'true' }, [ t.rename ] ) ] );
		open.addEventListener( 'click', function () {
			var f = ui.field( { label: t.serverName, name: 'name', value: pane.server_name || d.name, maxlength: 63, spellcheck: false, hint: t.nameHelp } );
			ui.modal( { title: t.rename, body: f.node, submit: t.save, cancel: t.cancel, returnFocus: open, onSubmit: function ( close ) {
				return act( ctx, d, 'rename', { name: f.input.value }, { start: t.renameStart, done: t.renameDone } ).then( function ( ok ) { if ( ok ) { close(); } } );
			} } );
		} );
		return h( 'h2', { 'class': 'v2-header__title' }, [ open ] );
	}

	function header( body, ctx ) {
		var d = body.data;
		var live = body.live || {};
		var l = live.server || {};
		var head = live.head || {};
		var pane = d.panes.overview;
		var node = ui.pageHeader( {
			back: { href: ctx.routeUrl( 'servers' ), label: ctx.shell.back, v2: true },
			titleNode: renameNode( ctx, d, pane ),
			status: ui.status( l.tone, l.state || '' ),
			meta: [ d.plan_name && d.plan_name !== d.name ? d.plan_name : '', d.renews ],
			actions: ( head.actions || [] ).map( function ( name ) { return powerButton( ctx, d, name ); } )
		} );
		var wrap = h( 'div', { 'class': 'v2-server-head' }, [ node ] );

		if ( l.note ) { wrap.appendChild( h( 'p', { 'class': 'v2-muted' }, [ l.note ] ) ); }
		if ( head.group && 'ready' !== head.group && head.message ) { wrap.appendChild( ui.notice( 'failed' === head.group ? 'error' : 'info', head.message ) ); }
		if ( head.billing ) { wrap.appendChild( h( 'p', { 'class': 'v2-muted' }, [ head.billing ] ) ); }
		if ( pane && pane.hostname_pending ) { wrap.appendChild( ui.notice( 'info', d.t.hostnameNote ) ); }
		return wrap;
	}

	function renderServer( body, ctx, tab ) {
		var d = body.data;
		var slug = ctx.slug;
		var active = d.tabs.some( function ( x ) { return x.slug === tab; } ) ? tab : 'overview';
		var wrap = h( 'div', { 'class': 'v2-page v2-server' } );
		var pane = h( 'div', { 'class': 'v2-pane', id: 'v2-pane', role: 'tabpanel', 'aria-labelledby': 'v2-tab-' + active, tabindex: '-1' } );
		var current = d.tabs.filter( function ( x ) { return x.slug === active; } )[ 0 ];

		wrap.appendChild( header( body, ctx ) );
		wrap.appendChild( ui.tabBar( d.t.sections, d.tabs.map( function ( x ) { return { slug: x.slug, title: x.title, href: ctx.routeUrl( 'servers/' + slug + ( 'overview' === x.slug ? '' : '/' + x.slug ) ) }; } ), active, function ( to ) { ctx.navigate( 'servers/' + slug + ( 'overview' === to ? '' : '/' + to ), true ); } ) );

		if ( panes[ active ] && d.panes[ active ] ) {
			pane.appendChild( panes[ active ]( d.panes[ active ], d, body.live || {}, ctx ) );
		} else {
			pane.appendChild( ui.notice( 'info', d.t.noPane, [ ui.button( { label: ctx.shell.other_tab, href: current ? current.classic : d.classic, tone: 'secondary' } ) ] ) );
		}

		wrap.appendChild( pane );
		return wrap;
	}

	// -- overview -------------------------------------------------------------------------------------------------

	function ipv4Block( ctx, d, v ) {
		var t = d.t;
		var kids = [];

		if ( ! v.addresses.length ) {
			kids.push( h( 'p', { 'class': 'v2-muted' }, [ t.ipv6only ] ) );
		} else {
			var anyState = v.addresses.some( function ( r ) { return ! r.live || r.guest; } );
			kids.push( ui.table( { label: t.ipv4, columns: [
				{ label: t.address, node: function ( r ) { return h( 'span', { 'class': 'v2-cell-name' }, [ ui.copyable( r.address, t ), h( 'span', { 'class': 'v2-muted' }, [ ( 'main' === r.role ? t.mainAddress : t.extraAddress ) + ( r.live && r.ending ? ', ' + fill( t.ends, r.ending ) : '' ) ] ) ] ); } },
				anyState ? { label: t.status, node: function ( r ) { return ! r.live ? ui.status( 'busy', t.beingAdded ) : ( 'applied' === r.guest ? ui.status( 'ok', t.setUp ) : ( 'not_set_up' === r.guest ? ui.status( 'busy', t.notSetUp ) : '' ) ); } } : null,
				{ sr: t.actions, node: function ( r ) {
					if ( r.remove_url ) { return ui.dangerButton( { label: t.remove, small: true, text: t.ipv4RemoveAsk, t: t, onConfirm: function () { return link( ctx, d, r.remove_url ); } } ); }
					if ( r.undo_url ) { return ui.button( { label: t.keepIt, small: true, onClick: function () { return link( ctx, d, r.undo_url ); } } ); }
					return '';
				} }
			].filter( Boolean ), rows: v.addresses } ) );
			if ( v.guest ) {
				if ( 'applied' === v.guest.state && ! v.guest.persisted ) { kids.push( ui.notice( 'warn', t.ipv4NotKept ) ); } else if ( v.guest.state && 'applied' !== v.guest.state ) { kids.push( ui.notice( 'warn', t.ipv4NotApplied ) ); }
				if ( v.guest.can_apply ) { kids.push( h( 'p', {}, [ ui.button( { label: t.applyAgain, small: true, onClick: function () { return act( ctx, d, v.guest.action, {}, { start: t.queued, done: t.done } ); } } ) ] ) ); }
			}
			if ( Object.keys( v.setup ).length ) {
				kids.push( h( 'details', { 'class': 'v2-details', open: v.guest && v.guest.state && 'applied' !== v.guest.state ? true : null }, [ h( 'summary', {}, [ t.ipv4Setup ] ), h( 'p', { 'class': 'v2-muted' }, [ t.ipv4SetupText ] ),
					Object.keys( v.setup ).filter( function ( k ) { return v.setup[ k ]; } ).map( function ( k ) { return h( 'div', {}, [ h( 'p', { 'class': 'v2-strong' }, [ { netplan: 'Netplan', ifupdown: 'ifupdown (/etc/network/interfaces)', networkmanager: 'NetworkManager' }[ k ] || k ] ), h( 'pre', { 'class': 'v2-code' }, [ h( 'code', {}, [ v.setup[ k ] ] ) ] ) ] ); } ) ] ) );
			}
		}

		if ( v.busy ) { kids.push( h( 'p', { 'class': 'v2-muted' }, [ t.ipv4Busy ] ) ); } else if ( v.sold_out ) { kids.push( h( 'p', { 'class': 'v2-muted' }, [ t.ipv4SoldOut ] ) ); } else if ( v.add_url ) {
			if ( v.first_restarts ) { kids.push( h( 'p', { 'class': 'v2-muted' }, [ t.ipv4FirstRestarts ] ) ); }
			kids.push( h( 'p', { 'class': 'v2-actions' }, [ ui.button( { label: t.buyIpv4, tone: 'primary', href: v.add_url } ), v.add_price ? h( 'span', { 'class': 'v2-muted' }, [ fill( t.price, v.add_price ) ] ) : null ] ) );
		}

		return ui.section( t.ipv4, kids );
	}

	/* A WooCommerce Subscriptions link (cancel, undo) is a GET that does its work and redirects: it is done in the background, then the view is read again. */
	function link( ctx, d, url ) {
		var toast = ui.toast( d.t.working, 'busy', d.t.ok );
		return window.fetch( url, { credentials: 'same-origin' } ).then( function ( reply ) {
			if ( ! reply.ok ) { throw new Error( 'refused' ); }
			toast.done( d.t.done );
			return ctx.reload();
		} ).catch( function () { toast.fail( d.t.failed ); } );
	}

	function monitoring( ctx, d, m ) {
		var t = d.t;
		var range = 'hour';
		var notice = h( 'p', { 'class': 'v2-muted', role: 'status' }, [ t.loadingUsage ] );
		var grid = h( 'div', { 'class': 'v2-charts' } );
		var buttons = h( 'div', { 'class': 'v2-segment', role: 'group', 'aria-label': t.timeRange } );
		var wrapper = h( 'div', {} );
		var serial = 0;
		var timer = 0;

		function chart( title, cls ) {
			var plot = h( 'div', { 'class': 'v2-chart__plot' } );
			var now = h( 'span', { 'class': 'v2-chart__now' } );
			return { node: h( 'div', { 'class': 'v2-chart ' + ( cls || '' ) }, [ h( 'div', { 'class': 'v2-chart__top' }, [ h( 'h4', { 'class': 'v2-chart__title' }, [ title ] ), now ] ), plot ] ), plot: plot, now: now };
		}

		var charts = { cpu: chart( t.cpu ), mem: chart( t.memory ), net: chart( t.network ), io: chart( t.diskActivity ) };

		function fmt( n, unit ) { return ( n < 10 ? n.toFixed( 2 ) : n.toFixed( 1 ) ).replace( /\.?0+$/, '' ) + ( '%' === unit ? '%' : ' ' + unit ); }

		function draw( key, points, a, b, unit, div, max ) {
			var c = charts[ key ];
			var peak = 0;
			var mapped = points.map( function ( p ) { return { a: 'number' === typeof p[ a ] ? p[ a ] / div : null, b: b && 'number' === typeof p[ b ] ? p[ b ] / div : null }; } );
			ui.clear( c.plot );
			ui.clear( c.now );
			mapped.forEach( function ( p ) { [ 'a', 'b' ].forEach( function ( k ) { if ( null !== p[ k ] && p[ k ] > peak ) { peak = p[ k ]; } } ); } );
			if ( ! mapped.length ) { return; }
			c.plot.appendChild( ui.lineChart( { points: mapped, max: max || Math.max( peak, 0.01 ), label: c.node.querySelector( 'h4' ).textContent, aria: c.node.querySelector( 'h4' ).textContent + ', ' + fill( t.peak, fmt( peak, unit ) ) } ) );
			c.now.appendChild( h( 'span', {}, [ fill( t.peak, fmt( peak, unit ) ) ] ) );
		}

		function load( quiet ) {
			var mine = ++serial;
			if ( ! quiet ) { notice.textContent = t.loadingUsage; }
			call( ctx, d.id + '/metrics?range=' + range ).then( function ( reply ) {
				var points;
				var mem;
				var memPoints;
				if ( mine !== serial ) { return; }
				if ( ! reply.ok || ! reply.parsed ) { throw new Error( 'metrics' ); }
				points = Array.isArray( reply.data.points ) ? reply.data.points : [];
				mem = reply.data.memory || { points: [] };
				memPoints = ( mem.points || [] ).filter( function ( p ) { return 'number' === typeof p.percent; } );
				notice.textContent = points.length || memPoints.length ? '' : t.noData;
				grid.hidden = ! ( points.length || memPoints.length );
				draw( 'cpu', points, 'cpu', null, '%', 1, 100 );
				draw( 'mem', memPoints, 'percent', null, '%', 1, 100 );
				draw( 'net', points, 'netin', 'netout', 'MB/s', 1048576, 0 );
				draw( 'io', points, 'diskread', 'diskwrite', 'MB/s', 1048576, 0 );
			} ).catch( function () { if ( mine === serial && ! quiet ) { notice.textContent = t.usageUnavailable; } } );
		}

		[ [ 'hour', t.range1h ], [ 'day', t.range1d ], [ 'month', t.range30d ] ].forEach( function ( r ) {
			var b = h( 'button', { type: 'button', 'class': 'v2-segment__item', 'aria-pressed': r[ 0 ] === range ? 'true' : 'false' }, [ r[ 1 ] ] );
			b.addEventListener( 'click', function () {
				range = r[ 0 ];
				buttons.querySelectorAll( 'button' ).forEach( function ( o ) { o.setAttribute( 'aria-pressed', o === b ? 'true' : 'false' ); } );
				load( false );
			} );
			buttons.appendChild( b );
		} );

		Object.keys( charts ).forEach( function ( k ) { grid.appendChild( charts[ k ].node ); } );
		wrapper.appendChild( h( 'div', { 'class': 'v2-toolbar' }, [ buttons ] ) );
		wrapper.appendChild( notice );
		( m.states || [] ).forEach( function ( s ) { wrapper.appendChild( h( 'p', { 'class': 'v2-muted' }, [ s ] ) ); } );
		if ( m.alerts_shown ) { wrapper.appendChild( alertSwitch( ctx, d, m ) ); }
		wrapper.appendChild( grid );
		load( false );
		timer = window.setInterval( function () { if ( ! wrapper.isConnected ) { window.clearInterval( timer ); return; } if ( 'visible' === document.visibilityState ) { load( true ); } }, 60000 );
		return ui.section( t.monitoring, wrapper );
	}

	function alertSwitch( ctx, d, m ) {
		var t = d.t;
		var input = h( 'input', { type: 'checkbox', id: ui.uid( 'v2-alerts' ), checked: m.alerts_on ? true : null } );
		var note = h( 'span', { 'class': 'v2-muted', role: 'status' }, [ '' ] );
		input.addEventListener( 'change', function () {
			var want = input.checked;
			input.disabled = true;
			note.textContent = t.alertsSaving;
			call( ctx, d.id + '/usage-alerts', 'POST', { on: want } ).then( function ( reply ) {
				if ( ! reply.ok || ! reply.parsed ) { throw new Error( 'alerts' ); }
				input.checked = !! reply.data.on;
				note.textContent = input.checked ? t.alertsOn : t.alertsOff;
			} ).catch( function () { input.checked = ! want; note.textContent = t.alertsFailed; } ).then( function () { input.disabled = false; } );
		} );
		return h( 'p', { 'class': 'v2-switch' }, [ h( 'label', { 'for': input.id }, [ input, h( 'span', {}, [ t.alertsLabel ] ) ] ), note ] );
	}

	function deleteBlock( ctx, d, del ) {
		var t = d.t;
		var kids = [ h( 'p', {}, [ del.text ] ) ];
		if ( del.licence ) { kids.push( h( 'p', {}, [ del.licence ] ) ); }
		if ( del.blocker ) { kids.push( ui.notice( 'warn', del.blocker ) ); } else {
			kids.push( h( 'p', {}, [ ui.dangerButton( { label: del.title, text: del.ask, phrase: del.word, t: t, onConfirm: function ( word ) {
				return call( ctx, d.id + '/delete', 'POST', { confirm: word } ).then( function ( reply ) {
					if ( 202 === reply.status ) { ui.toast( reply.data.message || t.queued, 'ok', t.ok ); window.setTimeout( function () { ctx.navigate( 'servers', true ); }, 1500 ); return; }
					ui.toast( problem( d, reply ), 'error', t.ok );
				} );
			} } ) ] ) );
		}
		return h( 'section', { 'class': 'v2-section v2-danger' }, [ h( 'h3', { 'class': 'v2-section__title' }, [ del.title ] ), kids ] );
	}

	panes.overview = function ( p, d, live, ctx ) {
		var t = d.t;
		var host = d.ip || d.ip6;
		var l = live.server || {};
		var rows = [];
		var left;
		var right;
		// A disk bar with no reading yet is not drawn: the figure read every six hours takes its place below.
		var bars = ( l.bars || [] ).filter( function ( b ) { return 'disk' !== b.key || null !== b.percent; } );
		var wrap = h( 'div', { 'class': 'v2-overview' } );

		if ( d.ip ) { rows.push( { label: d.labels.ip, copy: d.ip } ); }
		if ( d.ip6 ) { rows.push( { label: d.labels.ip6, copy: d.ip6 } ); }
		if ( host ) { rows.push( { label: d.labels.login, copy: 'ssh ' + d.ssh_user + '@' + host } ); }
		rows.push( { label: d.labels.plan, value: d.plan } );
		if ( d.network ) { rows.push( { label: d.labels.network, value: d.network } ); }
		if ( d.system ) { rows.push( { label: d.labels.system, value: d.system } ); }

		left = ui.section( null, ui.facts( rows, t ) );
		var diskNow = p.metrics && p.metrics.disk ? p.metrics.disk : null;
		var box = bars.length || diskNow ? usage( d.id, bars ) : null;

		// The disk reading sits with the other bars (the live script keeps the bar of a running server; this is the figure read every six hours).
		if ( box && diskNow && ! bars.some( function ( b ) { return 'disk' === b.key; } ) ) {
			box.appendChild( ui.stat( { label: t.disk, percent: diskNow.pct, value: null === diskNow.pct ? diskNow.line : diskNow.pct + '%', sub: null === diskNow.pct ? '' : diskNow.line + '. ' + diskNow.note } ) );
		}
		right = box || live.cost ? ui.section( t.usage, box, live.cost || null ) : null;

		wrap.appendChild( h( 'div', { 'class': 'v2-grid' }, [ left, right ] ) );

		if ( p.managed ) {
			wrap.appendChild( ui.section( t.managed, [ h( 'p', {}, [ p.managed.text ] ), p.managed.active ? null : h( 'p', { 'class': 'v2-actions' }, [ ui.button( { label: t.buyManaged, tone: 'primary', href: p.managed.add_url } ), p.managed.add_price ? h( 'span', { 'class': 'v2-muted' }, [ fill( t.price, p.managed.add_price ) ] ) : null ] ) ] ) );
		}
		if ( p.ipv4 ) { wrap.appendChild( ipv4Block( ctx, d, p.ipv4 ) ); }
		if ( p.metrics ) { wrap.appendChild( monitoring( ctx, d, p.metrics ) ); }
		if ( p.delete ) { wrap.appendChild( deleteBlock( ctx, d, p.delete ) ); }
		return wrap;
	};

	window.bsV2Servers = { renderList: renderList, renderServer: renderServer, panes: panes, act: act, call: call, problem: problem, fill: fill, link: link, usage: usage };
}() );
