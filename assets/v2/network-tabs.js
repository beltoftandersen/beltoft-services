/* The network tabs of a server in the v2 dashboard: Firewall, Network (private network) and IPv6. Each is a function ( pane, data, live, ctx )
 * registered in window.bsV2Servers.panes and built with the components of ui.js. The firewall reads and writes its rules through the firewall
 * route, as the classic page does; the words of these tabs come with their panes (pane.t), the shared ones with the server (data.t).
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var S = window.bsV2Servers;
	var h = ui.h;
	var panes = S.panes;
	var fill = S.fill;
	var lines = S.lines;

	/* Is the address inside one of the sources (an address or a range, IPv4 or IPv6)? The same rule as the classic firewall page. */
	function ipToInt( ip ) { var q = ip.split( '.' ); return ( ( +q[ 0 ] << 24 ) >>> 0 ) + ( +q[ 1 ] << 16 ) + ( +q[ 2 ] << 8 ) + ( +q[ 3 ] ); }

	function groups6( ip ) {
		var halves = ip.split( '::' );
		var head;
		var tail;
		var gap;
		if ( halves.length > 2 || ! /^[0-9a-f:]+$/i.test( ip ) ) { return null; }
		head = halves[ 0 ] ? halves[ 0 ].split( ':' ) : [];
		tail = 2 === halves.length && halves[ 1 ] ? halves[ 1 ].split( ':' ) : [];
		gap = 8 - head.length - tail.length;
		if ( ( 1 === halves.length && 8 !== head.length ) || ( 2 === halves.length && gap < 1 ) ) { return null; }
		return head.concat( new Array( 2 === halves.length ? gap : 0 ).fill( '0' ), tail ).map( function ( g ) { return parseInt( g || '0', 16 ); } );
	}

	function covers( sources, ip ) {
		var mine;
		if ( ! ip ) { return false; }
		mine = ip.indexOf( ':' ) >= 0 ? groups6( ip ) : null;
		return sources.some( function ( source ) {
			var bits = source.split( '/' );
			var net;
			var left;
			var i;
			var mask;
			var len;
			var mask4;
			if ( bits[ 0 ].indexOf( ':' ) >= 0 || ip.indexOf( ':' ) >= 0 ) {
				net = bits[ 0 ].indexOf( ':' ) >= 0 ? groups6( bits[ 0 ] ) : null;
				left = bits[ 1 ] ? +bits[ 1 ] : 128;
				if ( ! mine || ! net ) { return false; }
				for ( i = 0; i < 8 && left > 0; i++, left -= 16 ) {
					mask = left >= 16 ? 0xFFFF : ( 0xFFFF << ( 16 - left ) ) & 0xFFFF;
					if ( ( mine[ i ] & mask ) !== ( net[ i ] & mask ) ) { return false; }
				}
				return true;
			}
			len = bits[ 1 ] ? +bits[ 1 ] : 32;
			mask4 = 0 === len ? 0 : ( 0xFFFFFFFF << ( 32 - len ) ) >>> 0;
			return ( ipToInt( ip ) & mask4 ) >>> 0 === ( ipToInt( bits[ 0 ] ) & mask4 ) >>> 0;
		} );
	}

	// -- firewall -------------------------------------------------------------------------------------------------

	panes.firewall = function ( p, d, live, ctx ) {
		var t = S.words( d, p );
		var fs = p.strings;
		var box = h( 'div', {} );
		var state = { data: null, draft: null, saved: '', confirmOff: false, ack: false, needAck: false, toast: null, timer: 0 };
		var section = ui.section( t.firewall, box, t.firewallText );

		function key( r ) { return [ r.proto, r.from, r.to, ( r.sources || [] ).slice().sort().join( ',' ) ].join( '|' ); }
		function snap() { return JSON.stringify( { on: state.draft.on, rules: state.draft.rules.map( key ) } ); }
		function dirty() { return state.draft && snap() !== state.saved; }
		function poll( ms ) { window.clearTimeout( state.timer ); state.timer = window.setTimeout( function () { if ( box.isConnected ) { load(); } }, ms || 4000 ); }
		function working() { return state.data && ( state.data.working || 'applying' === state.data.state ) && 'failed' !== state.data.state; }
		// The rules that open SSH, and whether one of them lets the customer in from the address the page is read from.
		function sshRules() { return state.draft.rules.filter( function ( r ) { return 'tcp' === r.proto && r.from <= 22 && r.to >= 22; } ); }
		function sshOk() { return sshRules().some( function ( r ) { var src = r.sources || []; return ! src.length || covers( src, state.data.my_ip ); } ); }
		function ruleName( r ) { return String( r.proto ).toUpperCase() + ' ' + ( r.from === r.to ? r.from : r.from + '-' + r.to ); }

		function portText( r ) { return r.port || ( 'icmp' === r.proto ? 'ICMP' : ( r.from === r.to ? String( r.from ) : r.from + '-' + r.to ) + '/' + String( r.proto ).toUpperCase() ); }

		function load() {
			return S.call( ctx, d.id + '/firewall' ).then( function ( reply ) {
				var first = null === state.data;
				if ( ! reply.ok ) {
					if ( first ) { ui.clear( box ); box.appendChild( ui.notice( 'error', fs.loadFailed ) ); } else { if ( state.toast ) { state.toast.fail( fs.error ); state.toast = null; } poll( 15000 ); }
					return;
				}
				state.data = reply.data;
				if ( first || ! dirty() ) { state.draft = { on: state.data.on, rules: state.data.rules.map( function ( r ) { return JSON.parse( JSON.stringify( r ) ); } ) }; state.saved = snap(); }
				draw();
				if ( working() ) { poll(); } else if ( state.toast ) { if ( 'failed' === state.data.state ) { state.toast.fail( fs.failed ); } else { state.toast.done( fs.saved ); } state.toast = null; }
			} ).catch( function () { if ( null === state.data ) { ui.clear( box ); box.appendChild( ui.notice( 'error', fs.loadFailed ) ); } } );
		}

		function send( btn ) {
			var body = { on: state.draft.on, rules: state.draft.rules, ack_no_ssh: state.ack, confirm_off: state.confirmOff };
			return S.call( ctx, d.id + '/firewall', 'PUT', body ).then( function ( reply ) {
				if ( reply.ok ) { state.data = null; state.saved = ''; state.confirmOff = false; state.needAck = false; state.toast = ui.toast( fs.applying, 'busy', fs.ok ); return load(); }
				if ( 409 === reply.status && reply.data && 'beltoft_services_ssh_closed' === reply.data.code ) { state.needAck = true; draw(); }
				ui.toast( reply.data && 'string' === typeof reply.data.message && ! reply.expired && 429 !== reply.status ? reply.data.message : S.problem( d, reply ).replace( t.failed, fs.error ), 'error', fs.ok );
				return null;
			} );
		}

		function addRule( rule ) {
			var dup = state.draft.rules.some( function ( r ) { return key( r ) === key( rule ); } );
			if ( dup ) { return fs.duplicate; }
			if ( state.draft.rules.length >= p.max ) { return fill( fs.tooMany, p.max ); }
			state.draft.rules.push( rule );
			return '';
		}

		function parsePort( text ) {
			var m = /^\s*(\d{1,5})\s*(?:[-:]\s*(\d{1,5}))?\s*$/.exec( text );
			var a;
			var b;
			if ( ! m ) { return null; }
			a = parseInt( m[ 1 ], 10 );
			b = m[ 2 ] ? parseInt( m[ 2 ], 10 ) : a;
			return a >= 1 && a <= 65535 && ( ! m[ 2 ] || ( b > a && b <= 65535 ) ) ? { from: a, to: b } : null;
		}

		function ruleForm() {
			var proto = ui.field( { kind: 'select', label: t.protocol, options: [ { value: 'tcp', label: 'TCP' }, { value: 'udp', label: 'UDP' } ] } );
			var port = ui.field( { label: t.portOrRange, inputmode: 'numeric', placeholder: t.portExample } );
			var who = ui.field( { kind: 'select', label: t.whoCanConnect, options: [ { value: 'anyone', label: fs.anyone }, { value: 'some', label: t.onlyThese } ] } );
			var src = ui.field( { label: t.addressesUpTo, placeholder: '203.0.113.7, 203.0.113.0/24' } );
			var name = ui.field( { label: t.nameOptional, maxlength: 40 } );
			var mine = state.data.my_ip ? ui.button( { label: fs.addMine, small: true, onClick: function () { src.input.value = ( src.input.value ? src.input.value + ', ' : '' ) + state.data.my_ip; } } ) : null;
			var body = h( 'div', {}, [ proto.node, port.node, who.node, h( 'div', { hidden: true }, [ src.node, mine ] ), name.node, h( 'p', { 'class': 'v2-muted', role: 'alert' } ) ] );
			var srcRow = body.children[ 3 ];
			var err = body.children[ 5 ];
			who.input.addEventListener( 'change', function () { srcRow.hidden = 'some' !== who.input.value; } );
			ui.modal( { title: t.addRule, body: body, submit: t.addToList, cancel: t.cancel, onSubmit: function ( close ) {
				var range = parsePort( port.input.value );
				var rule;
				var problem = '';
				if ( ! range ) { err.textContent = fs.badPort; return null; }
				rule = { proto: proto.input.value, from: range.from, to: range.to, sources: 'some' === who.input.value ? src.input.value.split( /[\s,]+/ ).filter( Boolean ) : [], label: name.input.value.trim(), origin: 'customer' };
				if ( ! rule.label ) { rule.label = ruleName( rule ); }
				if ( 'some' === who.input.value && ! rule.sources.length ) { err.textContent = fs.noAddress; return null; }
				problem = addRule( rule );
				if ( problem ) { err.textContent = problem; return null; }
				close();
				ui.toast( fs.added, 'info', fs.ok );
				draw();
				return null;
			} } );
		}

		function draw() {
			var dr = state.draft;
			var dt = state.data;
			var apply;
			var busy = working();
			var failed = dt && 'failed' === dt.state;
			var ssh;
			var limited;
			var ack;

			ui.clear( box );
			// A draft that is not sent yet is kept when the page reads the server again (app.js leaves a held pane alone).
			if ( dt.managed && dirty() ) { box.setAttribute( 'data-v2-hold', '' ); } else { box.removeAttribute( 'data-v2-hold' ); }

			if ( ! dt.managed ) {
				// Not set up from here yet: say what the server does now and offer the two ways to start; both are sent at once, as the classic page does.
				state.draft = { on: false, rules: ( dt.defaults || [] ).map( function ( r ) { return JSON.parse( JSON.stringify( r ) ); } ) };
				box.appendChild( ui.notice( 'info', 'closed' === dt.live ? fs.closed : ( 'open' === dt.live ? fs.open : fs.unknown ) ) );
				box.appendChild( h( 'div', { 'class': 'v2-choices-row' }, [
					h( 'div', {}, [ ui.button( { label: fs.startStandard, tone: 'primary', onClick: function () { state.draft.on = true; return send(); } } ), lines( fs.standardInfo ) ] ),
					h( 'div', {}, [ ui.button( { label: fs.startOpen, tone: 'secondary', onClick: function () { state.draft.on = false; return send(); } } ), lines( fs.startOpenInfo ) ] )
				] ) );
				return;
			}

			box.appendChild( h( 'div', { 'class': 'v2-switchrow' }, [
				ui.status( dr.on ? 'ok' : 'bad', dr.on ? fs.on : fs.off ),
				dr.on ? ui.dangerButton( { label: fs.turnOff, tone: 'secondary', confirmLabel: fs.turnOff, text: fs.offBody, t: { cancel: fs.cancel }, onConfirm: function () { dr.on = false; state.confirmOff = true; window.setTimeout( draw, 0 ); } } ) : ui.button( { label: fs.turnOn, tone: 'primary', disabled: busy, onClick: function () { dr.on = true; draw(); } } )
			] ) );
			if ( ! dr.on ) { box.appendChild( ui.notice( 'warn', fs.offWarning ) ); }

			box.appendChild( dr.rules.length ? ui.table( { label: t.openPorts, columns: [
				{ label: t.what, node: function ( r ) { return h( 'span', { 'class': 'v2-cell-name' }, [ r.label || ruleName( r ), 'app' === r.origin ? h( 'span', { 'class': 'v2-muted' }, [ fs.forApp ] ) : null ] ); } },
				{ label: t.port, node: function ( r ) { return h( 'code', {}, [ portText( r ) ] ); } },
				{ label: t.whoCanConnect, node: function ( r ) { return r.sources && r.sources.length ? r.sources.join( ', ' ) : fs.anyone; } },
				{ sr: t.actions, align: 'end', node: function ( r ) { return ui.button( { label: fs.remove, small: true, tone: 'secondary', disabled: busy, onClick: function () { dr.rules = dr.rules.filter( function ( o ) { return o !== r; } ); draw(); } } ); } }
			], rows: dr.rules } ) : ui.empty( fs.noRules ) );

			box.appendChild( h( 'div', { 'class': 'v2-toolbar' }, [
				ui.button( { label: t.addRule, tone: 'secondary', disabled: busy, onClick: ruleForm } ),
				h( 'span', { 'class': 'v2-presets' }, [ [ 'SSH', 'tcp', 22, 'SSH' ], [ t.presetWeb, 'tcp', 80, 'HTTP', 443, 'HTTPS' ], [ t.presetPing, 'icmp', 0, 'Ping' ] ].map( function ( pr ) {
					return ui.button( { label: pr[ 0 ], small: true, tone: 'secondary', disabled: busy, onClick: function () {
						var rules = 'icmp' === pr[ 1 ] ? [ { proto: 'icmp', from: 0, to: 0, sources: [], label: pr[ 3 ], origin: 'customer' } ] : [ { proto: pr[ 1 ], from: pr[ 2 ], to: pr[ 2 ], sources: [], label: pr[ 3 ], origin: 'customer' } ].concat( pr[ 4 ] ? [ { proto: pr[ 1 ], from: pr[ 4 ], to: pr[ 4 ], sources: [], label: pr[ 5 ], origin: 'customer' } ] : [] );
						var bad = '';
						rules.forEach( function ( r ) { bad = addRule( r ) || bad; } );
						if ( bad ) { ui.toast( bad, 'error', fs.ok ); } else { ui.toast( fs.added, 'info', fs.ok ); }
						draw();
					} } );
				} ) )
			] ) );

			// The warning is worked out as the list changes, before anything is sent: no rule lets the customer in over SSH from here.
			if ( dr.on && ( ! sshOk() || state.needAck ) ) {
				ssh = sshRules();
				limited = ssh.length && ! ssh.some( function ( r ) { return ! ( r.sources || [] ).length; } );
				box.appendChild( ui.notice( 'warn', limited && dt.my_ip ? fill( fs.notIncluded, dt.my_ip ) : fs.noSsh, limited && dt.my_ip ? [ ui.button( { label: fs.addMine, small: true, tone: 'secondary', onClick: function () {
					ssh.forEach( function ( r ) { var src = r.sources || []; if ( src.length && src.length < 5 && src.indexOf( dt.my_ip ) < 0 ) { src.push( dt.my_ip ); r.sources = src; } } );
					draw();
				} } ) ] : null ) );
				ack = h( 'input', { type: 'checkbox', checked: state.ack ? true : null, id: ui.uid( 'v2-ack' ) } );
				ack.addEventListener( 'change', function () { state.ack = ack.checked; } );
				box.appendChild( h( 'p', {}, [ h( 'label', { 'for': ack.id }, [ ack, ' ' + fs.ackNoSsh ] ) ] ) );
			} else { state.ack = false; }

			// After an apply that failed the same list can be sent again.
			apply = ui.button( { label: fs.apply, tone: 'primary', disabled: busy || ( ! dirty() && ! failed ), onClick: send } );
			box.appendChild( h( 'div', { 'class': 'v2-toolbar' }, [ apply, dirty() && ! busy ? h( 'span', { 'class': 'v2-muted' }, [ fs.unsaved ] ) : null, busy ? ui.status( 'busy', fs.applying ) : ( failed ? ui.status( 'bad', fs.failed ) : null ) ] ) );
			box.appendChild( ui.section( t.alwaysInPlace, h( 'ul', { 'class': 'v2-list' }, p.fixed.map( function ( l ) { return h( 'li', {}, [ l ] ); } ) ) ) );
			box.appendChild( ui.section( t.portNotAnswering, lines( p.app ? t.fwApp : t.fwNoApp ) ) );
			box.appendChild( busy ? h( 'p', {} ) : h( 'p', {}, [ ui.dangerButton( { label: fs.reset, tone: 'secondary', confirmLabel: fs.reset, text: fs.resetBody, t: { cancel: fs.cancel }, onConfirm: function () { return S.act( ctx, d, 'fw_reset', {}, { start: fs.applying, done: fs.saved } ); } } ) ] ) );
		}

		box.appendChild( ui.skeleton( 2 ) );
		load();
		return section;
	};
	// -- network and IPv6 -----------------------------------------------------------------------------------------

	function waitFor( ctx, d, action, reply, p ) {
		var toast = ui.toast( p.strings.working, 'busy', d.t.ok );
		if ( 202 !== reply.status ) { toast.fail( S.problem( d, reply ).replace( d.t.failed, p.strings.error ) ); return Promise.resolve( false ); }
		return window.beltoftApi.follow( reply.data, { holder: ctx.holder, rounds: 120, interval: 5000 } ).then( function ( result ) {
			if ( null === result ) { toast.update( d.t.queued, 'info' ); } else if ( ! result.ok ) { toast.fail( result.text || p.strings.failed ); } else { toast.done( result.text || p.strings.done || d.t.done ); }
			return ctx.reload();
		} );
	}

	panes.network = function ( p, d, live, ctx ) {
		var t = S.words( d, p );
		var v = p.view;
		var s = p.strings;
		var words = { '': t.notAttached, attaching: t.attaching, attached: t.attached, detaching: t.detaching, failed: t.needsAttention };
		var rows = [ { label: t.status, value: words[ v.state ] || '' } ];
		var wrap = h( 'div', {} );
		var chooser = null;
		var name = null;
		var buttons = [];

		if ( v.address ) { rows.push( { label: t.privateAddress, copy: v.address } ); }
		if ( v.network ) { rows.push( { label: t.network, value: v.network } ); }
		if ( v.cidr ) { rows.push( { label: t.addressRange, copy: v.cidr } ); }
		wrap.appendChild( ui.section( t.privateNetwork, [ ui.facts( rows, t ) ], v.is_db ? t.netTextDb : t.netText ) );
		if ( v.notice ) { wrap.appendChild( ui.notice( 'info', v.notice ) ); }
		if ( v.move_unfinished ) { wrap.appendChild( ui.notice( 'warn', t.moveUnfinished ) ); }

		if ( v.others.length ) {
			wrap.appendChild( ui.section( t.otherServers, ui.table( { label: t.otherServers, columns: [ { label: t.address, node: function ( o ) { return ui.copyable( o.address, t ); } }, { label: t.server, node: function ( o ) { return o.name; } } ], rows: v.others } ) ) );
		}

		function net() {
			var args = {};
			if ( chooser ) { args.net = chooser.input.value; } else if ( name ) { args.net = 'new'; }
			if ( 'new' === args.net && name && name.input.value ) { args.name = name.input.value; }
			return args;
		}

		if ( ( v.can_attach || v.can_move ) && ( v.networks.length || v.can_new ) ) {
			chooser = v.networks.length ? ui.field( { kind: 'select', label: t.network, options: v.networks.map( function ( n ) { return { value: n.id, label: n.label, disabled: n.full || n.current }; } ).concat( v.can_new ? [ { value: 'new', label: t.newNetwork } ] : [] ) } ) : null;
			name = v.can_new ? ui.field( { label: t.newNetworkName, maxlength: v.name_max, value: v.next_name } ) : null;
			if ( chooser ) { wrap.appendChild( h( 'div', {}, [ chooser.node ] ) ); }
			if ( name ) { wrap.appendChild( h( 'div', { id: 'v2-netname', hidden: chooser ? true : null }, [ name.node ] ) ); }
			if ( chooser ) { chooser.input.addEventListener( 'change', function () { document.getElementById( 'v2-netname' ).hidden = 'new' !== chooser.input.value; } ); }
		}

		function run( action, args ) { return S.call( ctx, d.id + '/actions/' + action, 'POST', { args: args } ).then( function ( reply ) { return waitFor( ctx, d, action, reply, p ); } ); }

		if ( v.can_attach ) { buttons.push( ui.dangerButton( { label: t.attach, tone: 'primary', confirmTone: 'primary', confirmLabel: s.attach, text: s.attachBody, t: t, onConfirm: function () { return run( 'private_attach', net() ); } } ) ); }
		if ( v.can_detach ) { buttons.push( ui.dangerButton( { label: t.detach, tone: 'secondary', confirmLabel: s.detach, text: s.detachBody, t: t, onConfirm: function () { return run( 'private_detach', {} ); } } ) ); }
		if ( v.can_move || v.move_unfinished ) { buttons.push( ui.dangerButton( { label: v.move_unfinished ? t.finishMove : t.moveHere, tone: 'primary', confirmTone: 'primary', confirmLabel: s.move, text: s.moveBody, t: t, onConfirm: function () { return run( 'db_private_move', net() ); } } ) ); }
		if ( buttons.length ) { wrap.appendChild( h( 'div', { 'class': 'v2-actions' }, buttons ) ); }
		if ( 'attached' === v.state && ! v.is_db ) { wrap.appendChild( lines( t.netCheck + ' ip -br a' ) ); }
		return wrap;
	};

	panes.ipv6 = function ( p, d, live, ctx ) {
		var t = S.words( d, p );
		var v = p.view;
		var wrap = h( 'div', {} );
		var rows = [ { label: t.status, value: v.busy ? t.changing : ( v.address ? t.on : t.off ) } ];
		var which = v.can_add ? p.add : p.remove;
		var buttons = [];

		if ( v.address ) { rows.push( { label: d.labels.ip6, copy: v.address } ); }
		wrap.appendChild( ui.section( t.ipv6, ui.facts( rows, t ), t.ipv6Text ) );
		if ( v.can_add || v.can_remove ) { wrap.appendChild( lines( which.text ) ); } else if ( v.locked ) { wrap.appendChild( lines( t.ipv6Locked ) ); }

		function run( action ) { return S.call( ctx, d.id + '/actions/' + action, 'POST', { args: {} } ).then( function ( reply ) { return waitFor( ctx, d, action, reply, p ); } ); }

		if ( v.can_add ) { buttons.push( ui.dangerButton( { label: t.addIpv6, tone: 'primary', confirmTone: 'primary', confirmLabel: p.add.confirm, text: p.add.text, t: t, onConfirm: function () { return run( 'ipv6_add' ); } } ) ); }
		if ( v.can_remove ) { buttons.push( ui.dangerButton( { label: t.removeIpv6, confirmLabel: p.remove.confirm, text: p.remove.text, t: t, onConfirm: function () { return run( 'ipv6_remove' ); } } ) ); }
		if ( buttons.length ) { wrap.appendChild( h( 'div', { 'class': 'v2-actions' }, buttons ) ); }
		return wrap;
	};

}() );
