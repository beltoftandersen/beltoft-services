/* The App tab of a server in the v2 dashboard, and the app choice of the Reinstall form (registered in bsV2Servers.reinstallExtras). */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var S = window.bsV2Servers;
	var h = ui.h;
	var panes = S.panes;
	var fill = S.fill;
	var lines = S.lines;
	var paragraphs = S.paragraphs;
	var logic = window.bsV2AppLogic;

	/* The app choice of a reinstall: tiles, the version, the tier of a paid app and the domain. args() is what the reinstall action takes
	 * (the same field names as the classic form). A paid app is sent to checkout by the route (the answer has a redirect). */
	function appChoice( a, env ) {
		var s = a.strings;
		var node = h( 'div', {} );
		var picked =
			a.items.filter( function ( x ) {
				return x.checked;
			} )[ 0 ] || a.items[ 0 ];
		var radios = ui.choices( {
			legend: s.legend,
			options: a.items.map( function ( x, i ) {
				return {
					value: String( i ),
					label: x.name,
					logo: x.logo,
					note: [ x.line, x.runs ],
					why: x.why,
					disabled: x.disabled
				};
			} ),
			value: String( a.items.indexOf( picked ) )
		} );
		var dyn = h( 'div', {} );
		var versionSel = null;
		var tierSel = null;
		var mode = null;
		var zone = null;
		var sub = null;
		var own = null;
		var only = '';
		var said = h( 'p', { class: 'v2-muted', role: 'status', hidden: true } );
		var removal = h( 'p', { class: 'v2-muted', hidden: true } );
		var listeners = [];

		// Is the record we made for the current name removed by this choice? The rule of the classic form.
		function removing() {
			var it = item();
			return (
				!! a.domain &&
				logic.removing( a.domain, {
					supported: ! it.none && !! it.domain,
					mode: mode ? mode.value() : '',
					zone: zone ? zone.input.value : '',
					sub: sub ? sub.input.value : ''
				} )
			);
		}

		function sync() {
			removal.hidden = ! removing();
		}

		function item() {
			return a.items[ parseInt( radios.value() || '0', 10 ) ] || picked;
		}

		// Is the server of this choice billed pay as you go? Only the New server page says (env.usage); a reinstall has the same server.
		function usageOn() {
			return !! ( env && env.usage && env.usage() );
		}

		function draw() {
			var it = item();
			var grp = it.app && a.tiers[ it.app ];
			var dom = a.domain && ! it.none && it.domain ? a.domain : null;
			var modes = [];
			versionSel = tierSel = mode = zone = sub = own = null;
			ui.clear( dyn );

			// Only the versions that run on the chosen system (an app can have one version per system).
			var fam = env && env.family ? env.family() : '';
			var fit = logic.fitting( it.versions, fam );
			only = ! it.none && 1 === fit.length && fit[ 0 ].value ? fit[ 0 ].value : '';
			if ( ! it.none && fit.length > 1 ) {
				versionSel = ui.field( {
					kind: 'select',
					label: s.version,
					options: fit.map( function ( v ) {
						return { value: v.value, label: v.label, disabled: v.disabled };
					} ),
					value: it.value
				} );
				dyn.appendChild( versionSel.node );
			}
			if ( grp && it.paid ) {
				tierSel = ui.choices( {
					legend: grp.title,
					options: grp.options.map( function ( o ) {
						// The New server page prices a licence for the chosen plan: pay as you go says it is charged in advance.
						return { value: o.value, label: o.label, note: usageOn() && o.price_usage ? o.price_usage : o.price };
					} ),
					value: grp.options[ 0 ].value
				} );
				dyn.appendChild( tierSel.node );
				if ( ! env || ! env.usage || env.usage() ) {
					dyn.appendChild( lines( a.paid_note ) );
				}
			}
			if ( dom ) {
				if ( dom.current ) {
					modes.push( { value: 'keep', label: fill( s.keepDomain, dom.current ), note: s.keepRecord } );
				}
				if ( dom.zones.length ) {
					modes.push( { value: 'change', label: s.useAnother, note: s.useAnotherText } );
				}
				modes.push(
					{ value: 'own', label: s.useOwn, note: s.useOwnText },
					{ value: 'none', label: s.noDomain, note: s.noDomainText }
				);
				mode = ui.choices( { legend: s.domain, list: true, options: modes, value: dom.current ? 'keep' : 'none' } );
				zone = dom.zones.length
					? ui.field( {
							kind: 'select',
							label: s.domain,
							options: dom.zones.map( function ( z ) {
								return { value: z, label: z };
							} )
					  } )
					: null;
				sub = ui.field( { label: s.subdomain, maxlength: 120, placeholder: 'www', hint: s.subdomainHint, spellcheck: false } );
				own = ui.field( { label: s.yourDomain, maxlength: 253, placeholder: s.yourDomainExample, spellcheck: false } );
				var fields = h( 'div', {}, [ zone ? zone.node : null, sub.node, own.node ] );
				var show = function () {
					var m = mode.value();
					fields.children[ 0 ].hidden = false;
					zone && ( zone.node.hidden = 'change' !== m );
					sub.node.hidden = 'change' !== m;
					own.node.hidden = 'own' !== m;
					fields.hidden = 'change' !== m && 'own' !== m;
				};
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
		if ( a.retired ) {
			node.appendChild( lines( s.retired ) );
		}
		radios.node.addEventListener( 'change', function () {
			said.hidden = true;
			draw();
			listeners.forEach( function ( fn ) {
				fn();
			} );
		} );
		draw();

		return {
			node: node,
			args: function () {
				var it = item();
				var out = { app_version: it.none ? 'none' : versionSel ? versionSel.input.value : only || it.value };
				if ( tierSel ) {
					out.app_tier = tierSel.value();
				}
				if ( mode ) {
					out.app_domain_mode = mode.value();
					if ( 'change' === out.app_domain_mode ) {
						out.app_zone = zone ? zone.input.value : '';
						out.app_sub = sub.input.value;
					}
					if ( 'own' === out.app_domain_mode ) {
						out.app_own = own.input.value;
					}
				} else if ( a.domain ) {
					// No app, or one without a domain: the name is given up, as the classic form posts it.
					out.app_domain_mode = 'none';
				}
				return out;
			},
			summary: function () {
				var it = item();
				return ( it.none ? s.noneInstalled : fill( s.installed, it.name ) ) + ( removing() ? ' ' + removal.textContent : '' );
			},
			// The systems the chosen app runs on (none: any), a redraw for another system, and "no app" with the reason when the system does not fit.
			families: function () {
				var it = item();
				return it.none ? [] : it.families || [];
			},
			redraw: draw,
			// The app chosen ('' for none): the New server page sends it with the choices.
			id: function () {
				var it = item();
				return it.none ? '' : it.app || '';
			},
			onChange: function ( fn ) {
				listeners.push( fn );
			},
			drop: function () {
				var it = item();
				var none = -1;
				a.items.forEach( function ( x, i ) {
					if ( x.none ) {
						none = i;
					}
				} );
				if ( none < 0 ) {
					return;
				}
				radios.set( String( none ) );
				draw();
				said.textContent = it.dropped || '';
				said.hidden = ! it.dropped;
			}
		};
	}

	S.reinstallExtras = S.reinstallExtras || {};
	S.reinstallExtras.app = appChoice;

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
			// The name a DNS panel asks for, from the server: "@" for a domain itself, the part before the domain for a name under it.
			rows.push( {
				tag: 'A',
				text: fill( s.dnsPurpose, b.name ),
				fields: [
					{ label: s.name, value: b.label },
					{ label: s.value, value: b.ip }
				]
			} );
			if ( b.www ) {
				rows.push( {
					tag: 'A',
					text: fill( s.dnsPurpose, b.www ),
					fields: [
						{ label: s.name, value: b.www_label },
						{ label: s.value, value: b.ip }
					]
				} );
			}
		}
		kids.push( h( 'p', {}, [ ui.status( b.found ? 'ok' : 'busy', b.found ? s.found : s.missing ) ] ) );
		kids.push( h( 'p', {}, [ b.lost ? fill( s.dnsLeadLost, b.app || s.yourApp ) : fill( s.dnsLead, b.app ) ] ) );
		kids.push(
			h( 'ol', { class: 'v2-steps' }, [
				h( 'li', {}, [ fill( s.dnsStep1, b.name ) ] ),
				rows.length
					? h( 'li', {}, [ s.dnsStep2, ui.records( rows, { copy: d.t.copy, copied: d.t.copied, label: s.dnsStep2 } ) ] )
					: h( 'li', {}, [ s.dnsNoIp ] ),
				rows.length
					? h( 'li', {}, [
							s.dnsStep3 + ( b.aaaa ? ' ' + s.dnsAaaa : '' ),
							h( 'span', { class: 'v2-muted' }, [ ' ' + s.dnsCloudflare ] )
					  ] )
					: null
			] )
		);
		kids.push( h( 'p', { role: 'status' }, [ b.now, b.checked ? h( 'span', { class: 'v2-muted' }, [ ' ' + b.checked ] ) : null ] ) );

		if ( ! b.found ) {
			check = ui.button( {
				label: b.next > 0 ? b.next_text : s.checkNow,
				tone: 'secondary',
				disabled: b.next > 0,
				onClick: function () {
					return S.call( ctx, d.id + '/dns-check', 'POST', {} ).then( function ( reply ) {
						if ( 429 === reply.status ) {
							ui.toast( ( reply.data && reply.data.message ) || d.t.tooMany, 'info', d.t.ok );
						} else if ( ! reply.ok && ! ( reply.data && reply.data.box ) ) {
							ui.toast( s.checkFailed, 'error', d.t.ok );
						}
						return ctx.reload();
					} );
				}
			} );
			if ( b.next > 0 ) {
				window.setTimeout(
					function () {
						if ( check.isConnected ) {
							check.disabled = false;
							check.textContent = s.checkNow;
						}
					},
					Math.max( 500, b.next * 1000 - Date.now() + 500 )
				);
			}
			kids.push( h( 'p', {}, [ check ] ) );
		}
		kids.push(
			h( 'p', { class: 'v2-muted' }, [
				b.lost ? s.dnsKeep : fill( s.dnsEvery, b.minutes ) + ( b.deadline ? ' ' + fill( s.dnsDeadline, b.deadline, b.app ) : '' )
			] )
		);
		return ui.section( fill( s.dnsPoint, b.name ), kids );
	}

	function domainBlock( p, d, ctx ) {
		var s = p.strings;
		var b = p.domain_block;
		var kids = [ h( 'p', {}, [ b.current ? h( 'strong', {}, [ b.current ] ) : s.noDomain ] ) ];
		var title = b.current ? s.changeDomain : s.addDomain;

		if ( b.status ) {
			kids.push( h( 'p', {}, [ ui.status( b.tone, b.status ) ] ) );
		}
		b.hints.forEach( function ( t ) {
			kids.push( lines( t ) );
		} );

		if ( b.can_cancel ) {
			kids.push(
				h( 'p', {}, [
					ui.button( {
						label: s.cancelChange,
						small: true,
						tone: 'secondary',
						onClick: function () {
							return S.act( ctx, d, 'app_domain_cancel', {}, { start: d.t.queued, done: d.t.done } );
						}
					} )
				] )
			);
		}

		if ( b.can_open ) {
			kids.push(
				h( 'p', {}, [
					ui.button( {
						label: title,
						small: true,
						tone: 'secondary',
						onClick: function ( btn ) {
							openDomainForm( p, d, ctx, b, title, btn );
						}
					} )
				] )
			);
		}
		return ui.section( s.domainTitle, kids );
	}

	function openDomainForm( p, d, ctx, b, title, opener ) {
		var s = p.strings;
		var mode = b.zones.length ? 'change' : 'own';
		var radios = ui.choices( {
			legend: title,
			options: ( b.zones.length ? [ { value: 'change', label: s.useAnother, note: s.useAnotherText } ] : [] ).concat( [
				{ value: 'own', label: s.useOwn, note: s.useOwnText }
			] ),
			value: mode
		} );
		var zone = b.zones.length
			? ui.field( {
					kind: 'select',
					label: s.domainTitle,
					options: b.zones.map( function ( z ) {
						return { value: z, label: z };
					} )
			  } )
			: null;
		var sub = ui.field( { label: s.subdomain, maxlength: 120, placeholder: 'www', hint: s.subdomainHint, spellcheck: false } );
		var own = ui.field( { label: s.yourDomain, maxlength: 253, placeholder: s.yourDomainExample, spellcheck: false } );
		var changeBox = h( 'div', {}, [ zone ? zone.node : null, sub.node ] );
		var ownBox = h( 'div', {}, [ own.node ] );
		var says = h( 'div', { class: 'v2-muted' } );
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
		ui.modal( {
			title: title,
			body: body,
			submit: s.cont,
			cancel: d.t.cancel,
			returnFocus: opener,
			onSubmit: function ( close ) {
				var args = { app_domain_mode: mode };
				if ( 'change' === mode ) {
					args.app_zone = zone ? zone.input.value : '';
					args.app_sub = sub.input.value;
				} else {
					args.app_own = own.input.value;
				}
				return S.act( ctx, d, 'app_domain', args, { start: d.t.queued, done: d.t.done, close: close } );
			}
		} );
	}

	function loginBlock( p, d, ctx ) {
		var s = p.strings;
		var out = h( 'dl', { class: 'v2-facts', hidden: true } );
		var show = ui.button( {
			label: s.showLogin,
			tone: 'primary',
			onClick: function () {
				var toast = ui.toast( s.revealing, 'busy', d.t.ok );
				return S.call( ctx, d.id + '/app-reveal', 'POST', {} ).then( function ( reply ) {
					if ( ! reply.ok || ! reply.data.credentials ) {
						toast.fail( 409 === reply.status ? s.gone : 429 === reply.status ? s.limit : S.problem( d, reply ) );
						if ( 409 === reply.status ) {
							show.hidden = true;
						}
						return;
					}
					Object.keys( reply.data.credentials ).forEach( function ( key ) {
						out.appendChild(
							h( 'div', { class: 'v2-facts__row' }, [
								h( 'dt', {}, [ ( p.labels && p.labels[ key ] ) || s.pass ] ),
								h( 'dd', {}, [ ui.copyable( reply.data.credentials[ key ], d.t ) ] )
							] )
						);
					} );
					out.hidden = false;
					out.setAttribute( 'data-v2-hold', '' );
					show.hidden = true;
					toast.done( s.revealed );
				} );
			}
		} );
		return ui.section( s.loginTitle, [ h( 'p', {}, [ show ] ), out, lines( s.loginOnce ) ] );
	}

	panes.app = function ( p, d, live, ctx ) {
		var s = p.strings;
		var wrap = h( 'div', {} );
		var rows = [
			{ label: s.app, value: p.name },
			{ label: s.version, value: p.version },
			{ label: s.status, value: s[ p.kind ] || '' }
		];
		var lic = p.licence;
		var tiers;

		if ( p.installed ) {
			rows.push( { label: s.installed, value: p.installed } );
		}
		if ( p.url ) {
			rows.push( {
				label: s.address,
				node: h( 'a', { href: p.url, target: '_blank', rel: 'noopener noreferrer' }, [ p.url ] ),
				wide: true
			} );
		}
		wrap.appendChild( ui.section( p.name, ui.facts( rows, d.t ) ) );

		if ( 'waiting' === p.kind || 'installing' === p.kind ) {
			wrap.appendChild(
				ui.section( 'waiting' === p.kind ? s.stepsWaiting : s.installing, [
					h(
						'ol',
						{ class: 'v2-steps' },
						p.steps.map( function ( x ) {
							return h( 'li', { 'aria-current': 'current' === x.status ? 'step' : null, class: 'is-' + x.status }, [
								x.label + ( 'done' === x.status ? ' ✓' : '' )
							] );
						} )
					),
					'installing' === p.kind && p.position > 0
						? h( 'p', { role: 'status' }, [ fill( s.stepOf, p.position, p.total ).replace( '%3$s', p.step_label ) ] )
						: null,
					lines( s.leave )
				] )
			);
		}
		if ( p.dns ) {
			wrap.appendChild( dnsBox( p, d, ctx ) );
		}
		if ( 'slow' === p.kind ) {
			wrap.appendChild( ui.section( s.slowTitle, [ lines( s.slowText ) ] ) );
		}
		if ( 'failed' === p.kind ) {
			wrap.appendChild( ui.section( s.failedTitle, [ lines( s.failedText ) ] ) );
		}
		if ( p.can_retry ) {
			wrap.appendChild(
				h( 'p', {}, [
					ui.button( {
						label: s.retry,
						tone: 'primary',
						onClick: function () {
							return S.act( ctx, d, p.retry_action, {}, { start: d.t.queued, done: d.t.done } );
						}
					} )
				] )
			);
		}
		if ( 'slow' === p.kind || 'failed' === p.kind ) {
			wrap.appendChild( h( 'p', {}, [ h( 'a', { href: p.support_url }, [ s.support ] ) ] ) );
		}
		if ( p.domain_block ) {
			wrap.appendChild( domainBlock( p, d, ctx ) );
		}
		if ( p.can_reveal ) {
			wrap.appendChild( loginBlock( p, d, ctx ) );
		}
		p.notes.forEach( function ( n ) {
			wrap.appendChild(
				ui.notice(
					'warn' === n.tone ? 'warn' : 'info',
					n.text,
					n.url ? [ ui.button( { label: s.removeInDns, href: n.url, small: true, tone: 'secondary' } ) ] : null
				)
			);
		} );

		if ( lic ) {
			tiers = p.tiers.length
				? [
						lines( s.tierChange ),
						h(
							'div',
							{ class: 'v2-tiles' },
							p.tiers.map( function ( x ) {
								return h( 'a', { class: 'v2-tile', href: x.url }, [
									h( 'span', { class: 'v2-tile__name' }, [ x.label ] ),
									h( 'span', { class: 'v2-muted' }, [ x.price ] )
								] );
							} )
						)
				  ]
				: null;
			wrap.appendChild(
				ui.section(
					s.licence,
					'none' === lic.state
						? lines( s.noLicence )
						: [
								h( 'p', {}, [ fill( s.tier, lic.tier ) ] ),
								lic.usage ? lines( fill( s.usageBilled, lic.usage ) ) : null,
								lic.price ? lines( fill( s.price, lic.price ) ) : null,
								lic.next ? lines( fill( s.next, lic.next ) ) : null,
								'ended' === lic.state ? lines( s.ended ) : 'paused' === lic.state ? lines( s.paused ) : tiers
						  ]
				)
			);
		}

		if ( p.getting_started && 'failed' !== p.kind ) {
			wrap.appendChild(
				ui.section( s.gettingStarted, [
					h( 'p', {}, [ p.getting_started ] ),
					p.docs_url
						? h( 'p', {}, [
								h( 'a', { href: p.docs_url, target: '_blank', rel: 'noopener noreferrer' }, [ s.documentation ] )
						  ] )
						: null
				] )
			);
		}
		wrap.appendChild( lines( s.keepUpToDate ) );
		return wrap;
	};
	panes.app.wait = logic.wait;

	// A ready app on the server's overview: open it, and where its login is (the classic overview's box).
	S.overviewTop.push( function ( d, ctx, tabLink ) {
		var p = d.panes.app;
		var buttons = [];
		if ( ! p || 'ready' !== p.kind ) {
			return null;
		}
		if ( p.url ) {
			buttons.push(
				ui.button( { label: fill( p.strings.openApp, p.name ), small: true, tone: 'primary', href: p.url, external: true } )
			);
		}
		if ( p.can_reveal ) {
			buttons.push(
				ui.button( {
					label: p.strings.toLogin,
					small: true,
					tone: 'secondary',
					onClick: function () {
						tabLink( 'app' );
					}
				} )
			);
		}
		return ui.notice( 'ok', fill( p.strings.readyTitle, p.name ), buttons );
	} );
} )();
