/* The tabs of one server in the v2 dashboard, except Overview (servers.js): Snapshots, Backups, Disks, Access, Reinstall, Firewall, Network,
 * IPv6, Console and App. Each is a function( pane, data, live, ctx ) that returns a node built with the components of ui.js. Every action goes
 * to the same route the classic page uses; the words come from the server (data.t, the pane's own strings), the same strings the classic
 * page prints.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var S = window.bsV2Servers;
	var h = ui.h;
	var panes = S.panes;
	var fill = S.fill;

	function paragraphs( list ) { return ( list || [] ).map( function ( text ) { return h( 'p', {}, [ text ] ); } ); }

	function lines( text ) { return h( 'p', { 'class': 'v2-muted' }, [ text ] ); }

	/* "Buy" tiles: each is a link to the shop's cart with the price under it. */
	function tiles( title, items ) {
		return ui.section( title, h( 'div', { 'class': 'v2-tiles' }, items.map( function ( item ) {
			return h( 'a', { 'class': 'v2-tile', href: item.url }, [ h( 'span', { 'class': 'v2-tile__name' }, [ item.label ] ), h( 'span', { 'class': 'v2-muted' }, [ item.price ] ) ] );
		} ) ) );
	}

	// -- snapshots ------------------------------------------------------------------------------------------------

	panes.snapshots = function ( p, d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div', {} );
		var can = 'full' === p.mode || 'delete' === p.mode;
		var take = null;

		wrap.appendChild( ui.section( t.snapshots, [
			ui.stat( { label: p.text.used + ( p.text.split ? ' ' + p.text.split : '' ), percent: p.slots > 0 ? p.used / p.slots * 100 : 0, value: '' } ),
			p.packs.map( function ( pack ) { return h( 'p', { 'class': 'v2-muted' }, [ pack.text + '. ' + pack.note ] ); } )
		] ) );

		if ( p.buy.length ) { wrap.appendChild( tiles( t.needMoreSnapshots, p.buy ) ); }

		if ( ! p.entries.length ) {
			wrap.appendChild( ui.empty( t.noSnapshots ) );
		} else {
			wrap.appendChild( ui.table( { label: t.snapshots, columns: [
				{ label: t.snapshot, node: function ( e ) { return e.label || e.taken; } },
				{ label: t.taken, node: function ( e ) { return e.how; } },
				{ label: t.keptUntil, node: function ( e ) { return e.keeps; } },
				{ sr: t.actions, align: 'end', node: function ( e ) {
					var name = e.label || e.taken;
					if ( 'ok' !== e.state || ! can ) { return ''; }
					return h( 'span', { 'class': 'v2-row-actions' }, [
						'full' === p.mode ? ui.dangerButton( { label: t.goBack, small: true, tone: 'secondary', confirmTone: 'primary', confirmLabel: t.goBackNow, text: name + '. ' + t.rollbackText, phrase: p.phrase, t: t, onConfirm: function ( word ) { return S.act( ctx, d, 'snapshot_rollback', { id: e.id, confirm: word }, { start: fill( t.rollbackStart, name ), done: fill( t.rollbackDone, name ) } ); } } ) : null,
						ui.dangerButton( { label: t.delete, small: true, text: name + '. ' + t.snapshotDelete, confirmLabel: t.deleteSnapshot, t: t, onConfirm: function () { return S.act( ctx, d, 'snapshot_delete', { id: e.id }, { start: fill( t.deleteStart, name ), done: fill( t.deleteDone, name ) } ); } } )
					] );
				} }
			], rows: p.entries } ) );
		}

		if ( 'working' === p.mode ) { wrap.appendChild( ui.notice( 'info', t.snapshotWorking ) ); } else if ( 'inactive' === p.mode ) { wrap.appendChild( ui.notice( 'info', t.snapshotInactive ) ); } else if ( 'full' === p.mode ) {
			if ( p.full ) { wrap.appendChild( ui.notice( 'warn', t.snapshotFull ) ); } else {
				take = ui.button( { label: t.takeSnapshot, tone: 'primary', onClick: function () {
					var f = ui.field( { label: t.nameOptional, name: 'label', maxlength: p.max_label } );
					ui.modal( { title: t.takeSnapshot, body: f.node, submit: t.takeSnapshot, cancel: t.cancel, returnFocus: take, onSubmit: function ( close ) {
						return S.act( ctx, d, 'snapshot_take', { label: f.input.value }, { start: t.queued, done: t.done, close: close } );
					} } );
				} } );
				wrap.appendChild( h( 'p', { 'class': 'v2-actions' }, [ take ] ) );
			}
		}

		if ( p.text.help ) { wrap.appendChild( lines( p.text.help ) ); }
		return wrap;
	};

	// -- backups --------------------------------------------------------------------------------------------------

	panes.backups = function ( p, d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div', {} );
		var body = [];
		var pick;
		var restore;

		if ( ! p.enabled ) {
			body.push( p.add_price ? lines( fill( t.price, p.add_price ) ) : null, h( 'p', { 'class': 'v2-actions' }, [ ui.button( { label: t.buyBackups, tone: 'primary', href: p.add_url } ) ] ), lines( t.backupNightly ) );
			wrap.appendChild( ui.section( t.backups, body ) );
			return wrap;
		}

		body.push( lines( p.text.days ) );
		if ( ! p.list.length ) { body.push( ui.empty( t.firstBackup ) ); } else {
			body.push( ui.table( { label: t.backups, columns: [
				{ label: t.backup, node: function ( b ) { return b.when; } },
				{ label: t.size, node: function ( b ) { return b.size; } },
				p.can_delete ? { sr: t.delete, align: 'end', node: function ( b ) {
					return ui.dangerButton( { label: t.delete, small: true, text: fill( t.backupDeleteText, b.when ) + ( 1 === p.list.length ? ' ' + t.backupDeleteOnly : '' ), confirmLabel: t.backupDeleteYes, t: t,
						onConfirm: function () { return S.act( ctx, d, 'backup_delete', { volid: b.volid }, { start: t.backupDeleteStart, done: t.backupDeleteDone } ); } } );
				} } : null
			].filter( Boolean ), rows: p.list } ) );
		}
		wrap.appendChild( ui.section( t.backups, body ) );

		if ( p.can_restore ) {
			pick = ui.field( { kind: 'select', label: t.backup, name: 'volid', options: p.list.map( function ( b ) { return { value: b.volid, label: b.when }; } ) } );
			restore = ui.dangerButton( { label: t.restoreNow, tone: 'primary', confirmTone: 'danger', text: function () { var o = pick.input.options[ pick.input.selectedIndex ]; return [ o ? o.text + '.' : '', t.restoreAsk, t.restoreAsk2, p.restore_warning ? t.restoreSnaps : '', p.extra_disks ? t.restoreDisksAsk : '' ].filter( Boolean ).join( ' ' ); }, phrase: p.phrase, t: t, onConfirm: function ( word ) {
				return S.act( ctx, d, 'restore', { volid: pick.input.value, confirm: word }, { start: t.restoreStart, done: t.restoreDone } );
			} } );
			wrap.appendChild( ui.section( t.restoreFromBackup, [ lines( t.restoreText ), p.restore_warning ? ui.notice( 'warn', p.restore_warning ) : null, p.extra_disks ? lines( t.restoreDisks ) : null, pick.node, h( 'p', {}, [ restore ] ) ] ) );
		}

		if ( p.remove_url ) { wrap.appendChild( ui.section( null, [ h( 'p', {}, [ ui.button( { label: t.removeBackups, tone: 'secondary', href: p.remove_url } ) ] ), lines( t.removeBackupsText ) ] ) ); }
		return wrap;
	};

	// -- disks ----------------------------------------------------------------------------------------------------

	function disk( p, d, x, ctx ) {
		var t = d.t;
		var m = x.msg;
		var kids = [];
		var guide = x.guide ? x.guide.data : null;
		var actions = [];

		if ( x.paused ) { kids.push( ui.notice( 'warn', m.paused ) ); }
		if ( guide ) {
			if ( x.needs_reboot ) { kids.push( h( 'p', {}, [ t.diskRestart ] ) ); }
			kids.push( h( 'p', {}, [ t.diskEmpty ] ) );
			kids.push( h( 'details', { 'class': 'v2-details', id: x.guide.id }, [ h( 'summary', {}, [ t.setUpDisk ] ),
				h( 'p', { 'class': 'v2-strong' }, [ guide.warning ] ), h( 'p', {}, [ guide.intro ] ),
				h( 'ol', { 'class': 'v2-steps' }, ( guide.steps || [] ).map( function ( s ) { return h( 'li', {}, [ s.text, h( 'pre', { 'class': 'v2-code' }, [ h( 'code', {}, [ s.code ] ) ] ) ] ); } ) ),
				( guide.grow || [] ).map( function ( s ) { return h( 'div', {}, [ h( 'p', {}, [ s.text ] ), h( 'pre', { 'class': 'v2-code' }, [ h( 'code', {}, [ s.code ] ) ] ) ] ); } ) ] ) );
			kids.push( h( 'p', { 'class': 'v2-muted' }, [ t.disksNotBackedUp ] ) );
		}

		if ( x.grow_url ) { actions.push( ui.button( { label: t.makeLarger, small: true, href: x.grow_url } ) ); if ( x.grow_price ) { actions.push( h( 'span', { 'class': 'v2-muted' }, [ fill( t.price, x.grow_price ) ] ) ); } }
		if ( x.usage && x.usage_terms ) { kids.push( lines( x.usage_terms ) ); }
		if ( x.grow_next ) {
			actions.push( ui.dangerButton( { label: t.makeLarger, small: true, tone: 'secondary', confirmTone: 'primary', confirmLabel: t.makeDiskLarger, text: m.grow.join( ' ' ), t: t, onConfirm: function () {
				return S.call( ctx, x.id + '/grow', 'POST', {} ).then( function ( r ) { return after( r ); } );
			} } ) );
		}
		if ( x.delete ) {
			actions.push( ui.dangerButton( { label: t.remove, small: true, confirmLabel: t.removeDisk, text: m.delete.join( ' ' ) + ( x.snapshot_labels.length ? ' ' + m.with_snaps + ' ' + x.snapshot_labels.join( ', ' ) : '' ), t: t, onConfirm: function () {
				return S.call( ctx, x.id + '/delete', 'POST', { confirm: 'DELETE' } ).then( function ( r ) { return after( r ); } );
			} } ) );
		}
		if ( x.remove_url ) {
			actions.push( ui.dangerButton( { label: t.remove, small: true, confirmLabel: t.removeDisk, text: m.remove.concat( x.snapshot_labels.length ? [ m.with_snaps + ' ' + x.snapshot_labels.join( ', ' ) ] : [] ).join( ' ' ), t: t, onConfirm: function () { return S.link( ctx, d, x.remove_url ); } } ) );
		}
		if ( x.ending ) {
			kids.push( h( 'p', { 'class': 'v2-notice-inline' }, [ m.ending ] ) );
			if ( x.undo_url ) { actions.push( ui.button( { label: t.undo, small: true, onClick: function () { return S.link( ctx, d, x.undo_url ); } } ) ); }
		}
		if ( m.covering ) { kids.push( lines( m.covering ) ); }
		if ( actions.length ) { kids.push( h( 'div', { 'class': 'v2-actions' }, actions ) ); }

		function after( r ) {
			var toast;
			if ( 202 === r.status ) { toast = ui.toast( t.queued, 'ok', t.ok ); return new Promise( function ( resolve ) { window.setTimeout( function () { ctx.reload().then( resolve, resolve ); }, 1500 ); } ); }
			ui.toast( S.problem( d, r ), 'error', t.ok );
			return null;
		}

		return ui.section( x.name + ': ' + x.size + ' GB', kids, null, [ h( 'span', { 'class': 'v2-muted' }, [ x.state ] ) ] );
	}

	panes.disks = function ( p, d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div', {} );

		wrap.appendChild( ui.section( t.disks, ui.facts( [ { label: t.bootDisk, value: p.boot_gb + ' GB' } ], t ) ) );
		p.items.forEach( function ( x ) { wrap.appendChild( disk( p, d, x, ctx ) ); } );
		if ( p.policy ) { wrap.appendChild( lines( p.policy ) ); }
		if ( p.add.length ) { wrap.appendChild( tiles( t.addDisk, p.add.map( function ( a ) { return { url: a.url, label: a.size + ' GB', price: a.price }; } ) ) ); }
		return wrap;
	};

	/* "Check my connection": the same test as the classic page and the checkout (a tiny page that has an IPv6 address only). */
	function ipv6Check( test, t ) {
		var out;
		var btn;
		if ( ! test || ! test.url || ! window.fetch ) { return null; }
		out = h( 'span', { 'class': 'v2-muted', role: 'status' } );
		btn = ui.button( { label: test.label, small: true, tone: 'secondary', onClick: function () {
			var ctl = window.AbortController ? new window.AbortController() : null;
			var timer = ctl ? window.setTimeout( function () { ctl.abort(); }, test.timeout || 5000 ) : 0;
			out.textContent = test.checking;
			return window.fetch( test.url, { mode: 'no-cors', cache: 'no-store', credentials: 'omit', signal: ctl ? ctl.signal : undefined } ).then( function () { return test.yes; }, function () { return window.navigator && false === window.navigator.onLine ? test.unknown : test.no; } ).then( function ( text ) { window.clearTimeout( timer ); out.textContent = text; } );
		} } );
		return h( 'p', { 'class': 'v2-actions' }, [ btn, out ] );
	}

	// -- access ---------------------------------------------------------------------------------------------------

	panes.access = function ( p, d, live, ctx ) {
		var t = d.t;
		var head = live.head || {};
		var wrap = h( 'div', {} );
		var out = h( 'div', { 'class': 'v2-reveal' } );
		var kids = [];
		var show;

		if ( p.ipv6_only ) {
			wrap.appendChild( ui.section( null, [ h( 'p', { 'class': 'v2-muted' }, t.ipv6OnlyText.split( '%s' ).reduce( function ( out, part, i ) { return out.concat( i ? [ h( 'a', { href: 'https://test-ipv6.com/', target: '_blank', rel: 'noopener noreferrer' }, [ 'test-ipv6.com' ] ) ] : [], [ part ] ); }, [] ) ), ! p.ipv6_only.busy && ! p.ipv6_only.sold_out && p.ipv6_only.add_url ? h( 'p', { 'class': 'v2-actions' }, [ ui.button( { label: t.buyIpv4, tone: 'primary', href: p.ipv6_only.add_url } ), p.ipv6_only.add_price ? h( 'span', { 'class': 'v2-muted' }, [ fill( t.price, p.ipv6_only.add_price ) ] ) : null ] ) : null, ipv6Check( p.ipv6_only.test, t ) ] ) );
		}

		if ( head.can_reveal ) {
			show = ui.button( { label: t.showPasswordOnce, tone: 'primary', onClick: function () {
				var toast = ui.toast( t.revealStart, 'busy', t.ok );
				return S.call( ctx, d.id + '/reveal', 'POST', {} ).then( function ( reply ) {
					if ( ! reply.ok || 'string' !== typeof reply.data.password ) { toast.fail( 409 === reply.status ? t.gone : S.problem( d, reply ) ); if ( 409 === reply.status ) { show.hidden = true; } return; }
					toast.done( t.revealDone );
					ui.clear( out );
					out.appendChild( ui.copyable( reply.data.password, t ) );
					out.setAttribute( 'data-v2-hold', '' );
					show.hidden = true;
				} );
			} } );
			kids.push( h( 'p', {}, [ show ] ), out, lines( t.passwordOnce ) );
		}

		if ( p.can_reset && head.can_reset ) {
			kids.push( h( 'p', {}, [ ui.dangerButton( { label: t.resetYes, tone: 'secondary', confirmTone: 'danger', confirmLabel: t.resetYes, text: t.resetText, t: t, onConfirm: function () {
				return S.act( ctx, d, 'reset_password', {}, { start: t.resetStart, done: t.resetDone + ' ' + t.newPassword, step: p.reset_step } );
			} } ) ] ), lines( t.resetNote ) );
		}

		if ( kids.length ) { wrap.appendChild( ui.section( t.passwordTitle, kids ) ); }

		wrap.appendChild( ui.section( p.has_key ? t.replaceKey : t.addKey, [ lines( t.keyHelp ), h( 'p', {}, [ ui.button( { label: p.has_key ? t.replaceKey : t.addKey, tone: 'secondary', onClick: function ( btn ) {
			var f = ui.field( { kind: 'textarea', label: t.sshPublicKey, name: 'key', rows: 3, maxlength: 8192, spellcheck: false, hint: t.keyHint } );
			ui.modal( { title: p.has_key ? t.replaceKey : t.addKey, body: f.node, submit: t.save, cancel: t.cancel, returnFocus: btn, onSubmit: function ( close ) {
				return S.act( ctx, d, 'replace_ssh_key', { key: f.input.value }, { start: t.keyStart, done: t.keyDone, close: close } );
			} } );
		} } ) ] ) ] ) );

		return wrap;
	};

	/* The app choice of a reinstall: tiles, the version, the tier of a paid app and the domain. args() is what the reinstall action takes
	 * (the same field names as the classic form). A paid app is sent to checkout by the route (the answer has a redirect). */
	function appChoice( a, env ) {
		var s = a.strings;
		var node = h( 'div', {} );
		var picked = a.items.filter( function ( x ) { return x.checked; } )[ 0 ] || a.items[ 0 ];
		var radios = ui.choices( { legend: s.legend, options: a.items.map( function ( x, i ) { return { value: String( i ), label: x.name, note: [ x.line, x.runs, x.why ].filter( Boolean ).map( function ( part ) { return part.replace( /\.+$/, '' ); } ).join( '. ' ), disabled: x.disabled }; } ), value: String( a.items.indexOf( picked ) ) } );
		var dyn = h( 'div', {} );
		var versionSel = null;
		var tierSel = null;
		var mode = null;
		var zone = null;
		var sub = null;
		var own = null;
		var only = '';
		var said = h( 'p', { 'class': 'v2-muted', role: 'status', hidden: true } );
		var removal = h( 'p', { 'class': 'v2-muted', hidden: true } );
		var listeners = [];

		// Is the record we made for the current name removed by this choice? The rule of the classic form.
		function removing() {
			var it = item();
			var dom = a.domain;
			var supported = ! it.none && it.domain;
			var m = mode ? mode.value() : '';
			var part = sub ? sub.input.value.trim().toLowerCase() : '';
			var target = zone ? ( part && '@' !== part ? part + '.' : '' ) + zone.input.value : '';
			return !! ( dom && dom.made && ( ! supported || ( 'keep' !== m && ! ( 'change' === m && target === dom.current ) ) ) );
		}

		function sync() { removal.hidden = ! removing(); }

		function item() { return a.items[ parseInt( radios.value() || '0', 10 ) ] || picked; }

		function draw() {
			var it = item();
			var grp = it.app && a.tiers[ it.app ];
			var dom = a.domain && ! it.none && it.domain ? a.domain : null;
			var modes = [];
			versionSel = tierSel = mode = zone = sub = own = null;
			ui.clear( dyn );

			// Only the versions that run on the chosen system (an app can have one version per system).
			var fam = env && env.family ? env.family() : '';
			var fit = it.versions.filter( function ( v ) { return ! fam || ! v.families || ! v.families.length || v.families.indexOf( fam ) >= 0; } );
			if ( ! fit.length ) { fit = it.versions; }
			only = ! it.none && 1 === fit.length && fit[ 0 ].value ? fit[ 0 ].value : '';
			if ( ! it.none && fit.length > 1 ) {
				versionSel = ui.field( { kind: 'select', label: s.version, options: fit.map( function ( v ) { return { value: v.value, label: v.label, disabled: v.disabled }; } ), value: it.value } );
				dyn.appendChild( versionSel.node );
			}
			if ( grp && it.paid ) {
				tierSel = ui.choices( { legend: grp.title, options: grp.options.map( function ( o ) { return { value: o.value, label: o.label, note: o.price }; } ), value: grp.options[ 0 ].value } );
				dyn.appendChild( tierSel.node );
				dyn.appendChild( lines( a.paid_note ) );
			}
			if ( dom ) {
				if ( dom.current ) { modes.push( { value: 'keep', label: fill( s.keepDomain, dom.current ), note: s.keepRecord } ); }
				if ( dom.zones.length ) { modes.push( { value: 'change', label: s.useAnother, note: s.useAnotherText } ); }
				modes.push( { value: 'own', label: s.useOwn, note: s.useOwnText }, { value: 'none', label: s.noDomain, note: s.noDomainText } );
				mode = ui.choices( { legend: s.domain, options: modes, value: dom.current ? 'keep' : 'none' } );
				zone = dom.zones.length ? ui.field( { kind: 'select', label: s.domain, options: dom.zones.map( function ( z ) { return { value: z, label: z }; } ) } ) : null;
				sub = ui.field( { label: s.subdomain, maxlength: 120, placeholder: 'www', hint: s.subdomainHint, spellcheck: false } );
				own = ui.field( { label: s.yourDomain, maxlength: 253, placeholder: s.yourDomainExample, spellcheck: false } );
				var fields = h( 'div', {}, [ zone ? zone.node : null, sub.node, own.node ] );
				var show = function () { var m = mode.value(); fields.children[ 0 ].hidden = false; zone && ( zone.node.hidden = 'change' !== m ); sub.node.hidden = 'change' !== m; own.node.hidden = 'own' !== m; fields.hidden = 'change' !== m && 'own' !== m; };
				dyn.appendChild( mode.node );
				dyn.appendChild( fields );
				mode.node.addEventListener( 'change', show );
				show();
				mode.node.addEventListener( 'change', sync );
				fields.addEventListener( 'input', sync );
				fields.addEventListener( 'change', sync );
			}
			sync();
		}

		removal.textContent = a.domain && a.domain.made ? fill( s.removal, a.domain.current ) : '';
		node.appendChild( radios.node );
		node.appendChild( said );
		node.appendChild( dyn );
		node.appendChild( removal );
		if ( a.retired ) { node.appendChild( lines( s.retired ) ); }
		radios.node.addEventListener( 'change', function () { said.hidden = true; draw(); listeners.forEach( function ( fn ) { fn(); } ); } );
		draw();

		return { node: node, args: function () {
			var it = item();
			var out = { app_version: it.none ? 'none' : ( versionSel ? versionSel.input.value : ( only || it.value ) ) };
			if ( tierSel ) { out.app_tier = tierSel.value(); }
			if ( mode ) {
				out.app_domain_mode = mode.value();
				if ( 'change' === out.app_domain_mode ) { out.app_zone = zone ? zone.input.value : ''; out.app_sub = sub.input.value; }
				if ( 'own' === out.app_domain_mode ) { out.app_own = own.input.value; }
			} else if ( a.domain ) {
				// No app, or one without a domain: the name is given up, as the classic form posts it.
				out.app_domain_mode = 'none';
			}
			return out;
		}, summary: function () { var it = item(); return ( it.none ? s.noneInstalled : fill( s.installed, it.name ) ) + ( removing() ? ' ' + removal.textContent : '' ); },
		// The systems the chosen app runs on (none: any), a redraw for another system, and "no app" with the reason when the system does not fit.
		families: function () { var it = item(); return it.none ? [] : ( it.families || [] ); },
		redraw: draw,
		onChange: function ( fn ) { listeners.push( fn ); },
		drop: function () {
			var it = item();
			var none = -1;
			a.items.forEach( function ( x, i ) { if ( x.none ) { none = i; } } );
			if ( none < 0 ) { return; }
			radios.set( String( none ) );
			draw();
			said.textContent = it.dropped || '';
			said.hidden = ! it.dropped;
		} };
	}

	// -- reinstall ------------------------------------------------------------------------------------------------

	panes.reinstall = function ( p, d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div', {} );
		var kids = [ lines( p.extra_disks ? t.reinstallTextDisks : t.reinstallText ) ];
		var os = null;
		var app = null;
		var confirm = [ p.extra_disks ? t.reinstallAskDisks : t.reinstallAsk ];

		if ( p.warning ) { kids.push( ui.notice( 'warn', p.warning ) ); }
		if ( p.options.length ) {
			os = ui.choices( { legend: t.operatingSystem, options: p.options.map( function ( o ) { return { value: o.id, label: o.label }; } ), value: p.current } );
			kids.push( os.node );
		}
		function family() { var on = os ? p.options.filter( function ( o ) { return String( o.id ) === String( os.value() ); } )[ 0 ] : null; return on ? on.family || '' : ''; }

		if ( p.extra && p.extra.app ) {
			app = appChoice( p.extra.app, { family: family } );
			kids.push( app.node );
			if ( os ) {
				// An app was chosen: when the system chosen is not one it runs on, the first one it runs on is chosen.
				var follow = function () {
					var wanted = app.families();
					var to = null;
					if ( ! wanted.length || wanted.indexOf( family() ) >= 0 ) { return; }
					wanted.forEach( function ( name ) { p.options.forEach( function ( o ) { if ( ! to && o.family === name ) { to = o; } } ); } );
					if ( to ) { os.set( to.id ); app.redraw(); }
				};
				app.onChange( follow );
				// The form opens on a pair that fits: the app the server has now decides the system, as on the classic form.
				follow();
				// A system was chosen: when the chosen app does not run on it, no app is chosen and the page says why.
				os.node.addEventListener( 'change', function () {
					var wanted = app.families();
					if ( wanted.length && family() && wanted.indexOf( family() ) < 0 ) { app.drop(); } else { app.redraw(); }
				} );
			}
		}
		if ( p.snapshots > 0 ) { confirm.push( 1 === p.snapshots ? t.snapshotGoneOne : fill( t.snapshotGoneMany, p.snapshots ) ); }
		confirm.push( p.has_key ? t.reinstallPasswordKey : t.reinstallPassword, t.ipStays );

		kids.push( h( 'p', {}, [ ui.dangerButton( { label: t.reinstallNow, confirmLabel: t.reinstallNow, text: function () { return confirm.concat( app ? [ app.summary() ] : [] ).join( ' ' ); }, phrase: p.phrase, t: t, onConfirm: function ( word ) {
			var args = { confirm: word };
			if ( os && os.value() ) { args.os = os.value(); }
			if ( app ) { Object.assign( args, app.args() ); }
			return S.act( ctx, d, 'reinstall', args, { start: t.reinstallStart, done: t.reinstallDone } );
		} } ) ] ) );

		wrap.appendChild( ui.section( t.reinstall, kids ) );
		return wrap;
	};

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
		var t = d.t;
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
		var t = d.t;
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
		var t = d.t;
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

	// -- console --------------------------------------------------------------------------------------------------

	/* The console is the existing one: the same script (assets/console.js), the same route and the same markup it reads. Its messages go to
	 * window.beltoftStatus, which the page maps onto toasts. */
	panes.console = function ( p, d, live, ctx ) {
		var t = d.t;
		var cs = p.strings;
		var btn = function ( attr, label, hidden ) { var a = { type: 'button', 'class': 'v2-btn is-secondary is-small' }; a[ attr ] = true; if ( hidden ) { a.hidden = true; } return h( 'button', a, [ label ] ); };
		var root = h( 'section', { 'class': 'v2-console', 'data-console': true }, [
			p.pending ? h( 'p', { 'class': 'v2-muted' }, [ t.consolePending ] ) : null,
			h( 'p', {}, [ cs.help ] ),
			h( 'div', { 'class': 'v2-console__toolbar', 'data-console-toolbar': true, hidden: true }, [ btn( 'data-console-fullscreen', cs.fullscreen ), btn( 'data-console-cad', cs.cad ), btn( 'data-console-keyboard', cs.keyboard ), btn( 'data-console-paste', t.paste, true ), btn( 'data-console-disconnect', cs.disconnect ) ] ),
			h( 'input', { 'class': 'v2-input v2-console__keyboard', type: 'text', placeholder: t.consoleType, inputmode: 'text', autocomplete: 'off', 'aria-label': t.keyboardInput, 'data-console-input': true, hidden: true } ),
			h( 'div', { 'class': 'v2-console__screen', 'data-console-screen': true, hidden: true } ),
			h( 'button', { 'class': 'v2-btn is-primary', type: 'button', 'data-console-open': true }, [ cs.open ] )
		] );
		window.beltoftServicesConsole = { rest: p.rest, novnc: p.novnc, strings: cs };
		// The nonce is read when it is used: the page renews it while it stays open.
		Object.defineProperty( window.beltoftServicesConsole, 'nonce', { get: function () { return ctx.holder.nonce; }, configurable: true } );
		window.setTimeout( function () { if ( root.isConnected ) { document.head.appendChild( h( 'script', { src: p.script, 'data-v2-console': true } ) ); } }, 0 );
		return ui.section( t.console, root );
	};

	// -- app ------------------------------------------------------------------------------------------------------

	/* The box that says which records to make for a domain at another DNS host, what DNS says now, and Check now (the shared limits are the
	 * server's: a 429 says when the next look may be asked for). */
	function dnsBox( p, d, ctx ) {
		var s = p.strings;
		var b = p.dns;
		var rows = [];
		var kids = [];
		var check = null;

		if ( b.ip ) {
			rows.push( { name: fill( s.dnsSelf, b.name ), value: b.ip } );
			if ( b.www ) { rows.push( { name: b.www_label, value: b.ip } ); }
		}
		kids.push( h( 'p', {}, [ ui.status( b.found ? 'ok' : 'busy', b.found ? s.found : s.missing ) ] ) );
		kids.push( h( 'p', {}, [ b.lost ? fill( s.dnsLeadLost, b.app || s.yourApp ) : fill( s.dnsLead, b.app ) ] ) );
		kids.push( h( 'ol', { 'class': 'v2-steps' }, [
			h( 'li', {}, [ fill( s.dnsStep1, b.name ) ] ),
			rows.length ? h( 'li', {}, [ s.dnsStep2, ui.table( { label: s.dnsStep2, columns: [ { label: s.type, node: function () { return 'A'; } }, { label: s.name, node: function ( r ) { return h( 'code', {}, [ r.name ] ); } }, { label: s.value, node: function ( r ) { return ui.copyable( r.value, d.t ); } } ], rows: rows } ) ] ) : h( 'li', {}, [ s.dnsNoIp ] ),
			rows.length ? h( 'li', {}, [ s.dnsStep3 + ( b.aaaa ? ' ' + s.dnsAaaa : '' ), h( 'span', { 'class': 'v2-muted' }, [ ' ' + s.dnsCloudflare ] ) ] ) : null
		] ) );
		kids.push( h( 'p', { role: 'status' }, [ b.now, b.checked ? h( 'span', { 'class': 'v2-muted' }, [ ' ' + b.checked ] ) : null ] ) );

		if ( ! b.found ) {
			check = ui.button( { label: b.next > 0 ? b.next_text : s.checkNow, tone: 'secondary', disabled: b.next > 0, onClick: function () {
				return S.call( ctx, d.id + '/dns-check', 'POST', {} ).then( function ( reply ) {
					if ( 429 === reply.status ) { ui.toast( ( reply.data && reply.data.message ) || d.t.tooMany, 'info', d.t.ok ); } else if ( ! reply.ok && ! ( reply.data && reply.data.box ) ) { ui.toast( s.checkFailed, 'error', d.t.ok ); }
					return ctx.reload();
				} );
			} } );
			if ( b.next > 0 ) { window.setTimeout( function () { if ( check.isConnected ) { check.disabled = false; check.textContent = s.checkNow; } }, Math.max( 500, b.next * 1000 - Date.now() + 500 ) ); }
			kids.push( h( 'p', {}, [ check ] ) );
		}
		kids.push( h( 'p', { 'class': 'v2-muted' }, [ b.lost ? s.dnsKeep : fill( s.dnsEvery, b.minutes ) + ( b.deadline ? ' ' + fill( s.dnsDeadline, b.deadline, b.app ) : '' ) ] ) );
		return ui.section( fill( s.dnsPoint, b.name ), kids );
	}

	function domainBlock( p, d, ctx ) {
		var s = p.strings;
		var b = p.domain_block;
		var kids = [ h( 'p', {}, [ b.current ? h( 'strong', {}, [ b.current ] ) : s.noDomain ] ) ];
		var title = b.current ? s.changeDomain : s.addDomain;

		if ( b.status ) { kids.push( h( 'p', {}, [ ui.status( b.tone, b.status ) ] ) ); }
		b.hints.forEach( function ( t ) { kids.push( lines( t ) ); } );

		if ( b.can_cancel ) { kids.push( h( 'p', {}, [ ui.button( { label: s.cancelChange, small: true, tone: 'secondary', onClick: function () { return S.act( ctx, d, 'app_domain_cancel', {}, { start: d.t.queued, done: d.t.done } ); } } ) ] ) ); }

		if ( b.can_open ) {
			kids.push( h( 'p', {}, [ ui.button( { label: title, small: true, tone: 'secondary', onClick: function ( btn ) { openDomainForm( p, d, ctx, b, title, btn ); } } ) ] ) );
		}
		return ui.section( s.domainTitle, kids );
	}

	function openDomainForm( p, d, ctx, b, title, opener ) {
		var s = p.strings;
		var mode = b.zones.length ? 'change' : 'own';
		var radios = ui.choices( { legend: title, options: ( b.zones.length ? [ { value: 'change', label: s.useAnother, note: s.useAnotherText } ] : [] ).concat( [ { value: 'own', label: s.useOwn, note: s.useOwnText } ] ), value: mode } );
		var zone = b.zones.length ? ui.field( { kind: 'select', label: s.domainTitle, options: b.zones.map( function ( z ) { return { value: z, label: z }; } ) } ) : null;
		var sub = ui.field( { label: s.subdomain, maxlength: 120, placeholder: 'www', hint: s.subdomainHint, spellcheck: false } );
		var own = ui.field( { label: s.yourDomain, maxlength: 253, placeholder: s.yourDomainExample, spellcheck: false } );
		var changeBox = h( 'div', {}, [ zone ? zone.node : null, sub.node ] );
		var ownBox = h( 'div', {}, [ own.node ] );
		var says = h( 'div', { 'class': 'v2-muted' } );
		var body = h( 'div', {}, [ radios.node, changeBox, ownBox, says ] );

		function sync() {
			mode = radios.value() || mode;
			changeBox.hidden = 'change' !== mode;
			ownBox.hidden = 'own' !== mode;
			ui.clear( says );
			ui.add( says, paragraphs( b.confirm[ mode ] ) );
		}
		body.addEventListener( 'change', sync );
		sync();
		ui.modal( { title: title, body: body, submit: s.cont, cancel: d.t.cancel, returnFocus: opener, onSubmit: function ( close ) {
			var args = { app_domain_mode: mode };
			if ( 'change' === mode ) { args.app_zone = zone ? zone.input.value : ''; args.app_sub = sub.input.value; } else { args.app_own = own.input.value; }
			return S.act( ctx, d, 'app_domain', args, { start: d.t.queued, done: d.t.done, close: close } );
		} } );
	}

	function loginBlock( p, d, ctx ) {
		var s = p.strings;
		var out = h( 'dl', { 'class': 'v2-facts', hidden: true } );
		var show = ui.button( { label: s.showLogin, tone: 'primary', onClick: function () {
			var toast = ui.toast( s.revealing, 'busy', d.t.ok );
			return S.call( ctx, d.id + '/app-reveal', 'POST', {} ).then( function ( reply ) {
				if ( ! reply.ok || ! reply.data.credentials ) { toast.fail( 409 === reply.status ? s.gone : ( 429 === reply.status ? s.limit : S.problem( d, reply ) ) ); if ( 409 === reply.status ) { show.hidden = true; } return; }
				Object.keys( reply.data.credentials ).forEach( function ( key ) {
					out.appendChild( h( 'div', { 'class': 'v2-facts__row' }, [ h( 'dt', {}, [ ( p.labels && p.labels[ key ] ) || s.pass ] ), h( 'dd', {}, [ ui.copyable( reply.data.credentials[ key ], d.t ) ] ) ] ) );
				} );
				out.hidden = false;
				out.setAttribute( 'data-v2-hold', '' );
				show.hidden = true;
				toast.done( s.revealed );
			} );
		} } );
		return ui.section( s.loginTitle, [ h( 'p', {}, [ show ] ), out, lines( s.loginOnce ) ] );
	}

	// The App tab waits for an install or a domain change: the same pace the classic page reloads at.
	function appWait( p ) {
		var chg = p.domain_block ? p.domain_block.state : '';
		if ( p.dns ) { return 60000; }
		if ( 'installing' === p.kind || 'waiting' === p.kind ) { return 20000; }
		return 'applying' === chg ? 15000 : ( 'waiting' === chg ? 60000 : 0 );
	}

	panes.app = function ( p, d, live, ctx ) {
		var s = p.strings;
		var wrap = h( 'div', {} );
		var rows = [ { label: s.app, value: p.name }, { label: s.version, value: p.version }, { label: s.status, value: s[ p.kind ] || '' } ];
		var lic = p.licence;
		var tiers;

		if ( p.installed ) { rows.push( { label: s.installed, value: p.installed } ); }
		if ( p.url ) { rows.push( { label: s.address, node: h( 'a', { href: p.url, target: '_blank', rel: 'noopener noreferrer' }, [ p.url ] ), wide: true } ); }
		wrap.appendChild( ui.section( p.name, ui.facts( rows, d.t ) ) );

		if ( 'waiting' === p.kind || 'installing' === p.kind ) {
			wrap.appendChild( ui.section( 'waiting' === p.kind ? s.stepsWaiting : s.installing, [
				h( 'ol', { 'class': 'v2-steps' }, p.steps.map( function ( x ) { return h( 'li', { 'aria-current': 'current' === x.status ? 'step' : null, 'class': 'is-' + x.status }, [ x.label + ( 'done' === x.status ? ' ✓' : '' ) ] ); } ) ),
				'installing' === p.kind && p.position > 0 ? h( 'p', { role: 'status' }, [ fill( s.stepOf, p.position, p.total ).replace( '%3$s', p.step_label ) ] ) : null,
				lines( s.leave )
			] ) );
		}
		if ( p.dns ) { wrap.appendChild( dnsBox( p, d, ctx ) ); }
		if ( 'slow' === p.kind ) { wrap.appendChild( ui.section( s.slowTitle, [ lines( s.slowText ) ] ) ); }
		if ( 'failed' === p.kind ) { wrap.appendChild( ui.section( s.failedTitle, [ lines( s.failedText ) ] ) ); }
		if ( p.can_retry ) { wrap.appendChild( h( 'p', {}, [ ui.button( { label: s.retry, tone: 'primary', onClick: function () { return S.act( ctx, d, p.retry_action, {}, { start: d.t.queued, done: d.t.done } ); } } ) ] ) ); }
		if ( 'slow' === p.kind || 'failed' === p.kind ) { wrap.appendChild( h( 'p', {}, [ h( 'a', { href: p.support_url }, [ s.support ] ) ] ) ); }
		if ( p.domain_block ) { wrap.appendChild( domainBlock( p, d, ctx ) ); }
		if ( p.can_reveal ) { wrap.appendChild( loginBlock( p, d, ctx ) ); }
		p.notes.forEach( function ( n ) { wrap.appendChild( ui.notice( 'warn' === n.tone ? 'warn' : 'info', n.text, n.url ? [ ui.button( { label: s.removeInDns, href: n.url, small: true, tone: 'secondary' } ) ] : null ) ); } );

		if ( lic ) {
			tiers = p.tiers.length ? [ lines( s.tierChange ), h( 'div', { 'class': 'v2-tiles' }, p.tiers.map( function ( x ) { return h( 'a', { 'class': 'v2-tile', href: x.url }, [ h( 'span', { 'class': 'v2-tile__name' }, [ x.label ] ), h( 'span', { 'class': 'v2-muted' }, [ x.price ] ) ] ); } ) ) ] : null;
			wrap.appendChild( ui.section( s.licence, 'none' === lic.state ? lines( s.noLicence ) : [
				h( 'p', {}, [ fill( s.tier, lic.tier ) ] ), lic.usage ? lines( fill( s.usageBilled, lic.usage ) ) : null, lic.price ? lines( fill( s.price, lic.price ) ) : null, lic.next ? lines( fill( s.next, lic.next ) ) : null,
				'ended' === lic.state ? lines( s.ended ) : ( 'paused' === lic.state ? lines( s.paused ) : tiers )
			] ) );
		}

		if ( p.getting_started && 'failed' !== p.kind ) { wrap.appendChild( ui.section( s.gettingStarted, [ h( 'p', {}, [ p.getting_started ] ), p.docs_url ? h( 'p', {}, [ h( 'a', { href: p.docs_url, target: '_blank', rel: 'noopener noreferrer' }, [ s.documentation ] ) ] ) : null ] ) ); }
		wrap.appendChild( lines( s.keepUpToDate ) );
		return wrap;
	};
	panes.app.wait = appWait;
}() );
