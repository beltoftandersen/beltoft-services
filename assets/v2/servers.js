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
	/* The boxes other features put at the top of a server's overview: function ( data, ctx, tabLink ) -> node or null. */
	var overviewTop = [];

	// The decisions (words of a refusal, the end of a job, when to read again) are in server-logic.js; this file draws.
	var logic = window.bsV2ServerLogic;
	var fill = logic.fill;

	// -- calling the routes ---------------------------------------------------------------------------------------

	function call( ctx, path, method, body ) {
		return window.beltoftApi.call( path, { method: method || 'GET', body: body, holder: ctx.holder } );
	}

	function problem( d, reply, fallback ) {
		return logic.problem( d.t, reply, fallback );
	}

	/* The one way an action is run. A toast says it is working; the call is made; a step-up code is asked for when the route wants one; the
	 * job is followed and the toast ends with the outcome the job recorded (never a success it did not record); the view is read again.
	 * o (all optional):
	 *   start, done, failed, error  words: while working, when done, when the job failed, when the call was refused without words of its own;
	 *   jobWords   true: a job that worked says its own text when it has one;
	 *   step       the step-up purpose the route may ask a code for;
	 *   path       the route below resources/ when it is not <id>/actions/<action> (a disk's own grow or delete, the delete of a service);
	 *   body       the request body when it is not { args };
	 *   follow     false: the answer names no job to follow (a queued delete); the toast shows the answer's own message;
	 *   rounds, interval  how long the job is followed (150 rounds of 4 seconds unless told otherwise);
	 *   close      closes the form the action came from, when it worked;
	 *   after      function ( ok ) run instead of reading the view again (the list after a delete);
	 *   keep       true: the view is not read again.
	 * Resolves to true when the action worked. */
	function act( ctx, d, action, args, o ) {
		var opts = o || {};
		var t = d.t;
		var toast = ui.toast( opts.start || t.queued, 'busy', t.ok );
		var path = opts.path || d.id + '/actions/' + action;

		function post( code ) {
			var body = Object.assign( {}, opts.body || { args: args || {} } );
			if ( code ) {
				body.step_code = code;
			}
			return call( ctx, path, 'POST', body );
		}

		function pause( ms ) {
			return new Promise( function ( resolve ) {
				window.setTimeout( resolve, ms );
			} );
		}

		function outcome( result ) {
			var end = logic.outcome( result, opts, t );
			if ( 'info' === end.tone ) {
				toast.update( end.text, 'info' );
			} else if ( 'fail' === end.tone ) {
				toast.fail( end.text );
			} else {
				toast.done( end.text );
			}
			return end.ok;
		}

		function answered( reply ) {
			if ( 403 === reply.status && reply.data && 'step_up' === reply.data.code && opts.step ) {
				return window.beltoftApi.stepUp( opts.step, { holder: ctx.holder } ).then( function ( code ) {
					if ( ! code ) {
						toast.close();
						return false;
					}
					return post( code ).then( answered );
				} );
			}
			if ( 200 === reply.status && reply.data && reply.data.redirect ) {
				ui.leave( reply.data.redirect );
				return false;
			}
			if ( 202 !== reply.status ) {
				toast.fail( problem( d, reply, opts.error ) );
				return false;
			}
			if ( false === opts.follow ) {
				toast.done( ( reply.data && reply.data.message ) || opts.done || t.queued );
				return pause( 1500 ).then( function () {
					return true;
				} );
			}
			// The page that started the job reads itself now: it shows the running task and locks its buttons (it was drawn before the job
			// existed, and nothing else would read it until the job ends).
			if ( ! opts.keep ) {
				ctx.reload().catch( function () {} );
			}
			return window.beltoftApi
				.follow( reply.data, { holder: ctx.holder, rounds: opts.rounds || 150, interval: opts.interval } )
				.then( outcome );
		}

		function settle( ok ) {
			if ( ok && opts.close ) {
				opts.close();
			}
			if ( opts.after ) {
				opts.after( ok );
				return ok;
			}
			return opts.keep
				? ok
				: ctx.reload().then(
						function () {
							return ok;
						},
						function () {
							return ok;
						}
				  );
		}

		return post( '' )
			.then( answered )
			.then( settle, function () {
				toast.fail( opts.error || t.failed );
				return false;
			} );
	}

	// -- the list -------------------------------------------------------------------------------------------------

	function usage( id, bars ) {
		var box = h( 'div', { class: 'v2-usage', 'data-usage-resource': id } );
		( bars || [] ).forEach( function ( bar ) {
			var node = ui.stat( {
				label: bar.label,
				percent: bar.percent,
				value: bar.text || '',
				key: bar.key,
				state: bar.state,
				sub: bar.sub
			} );
			if ( null === bar.percent || undefined === bar.percent ) {
				node.hidden = 'ok' !== bar.state && 'mem' === bar.key ? false : ! bar.text;
			}
			box.appendChild( node );
		} );
		return box;
	}

	function renderList( body, ctx ) {
		var rows = body.data.rows;
		var others = body.data.others || [];
		var live = ( body.live && body.live.rows ) || {};
		var wrap = h( 'div', { class: 'v2-page' } );
		var shell = ctx.shell;

		wrap.appendChild(
			ui.pageHeader( {
				title: shell.servers,
				actions: ( rows.length || others.length ? body.data.buttons || [] : [] ).map( function ( b ) {
					var btn = ui.button( { label: b.label, tone: 'primary', href: b.route ? ctx.routeUrl( b.route ) : b.url } );

					// The New server page is inside the dashboard.
					if ( b.route ) {
						btn.setAttribute( 'data-v2', 'true' );
					}

					return btn;
				} )
			} )
		);

		if ( 'empty' === logic.listShape( rows, others ) ) {
			wrap.appendChild( ui.emptyOffer( shell.empty, ( body.data.buttons || [] )[ 0 ], ctx ) );
			return wrap;
		}

		if ( 'others' === logic.listShape( rows, others ) ) {
			wrap.appendChild( keptBlocks( others, body.data.buttons || [], ctx ) );
			return wrap;
		}

		wrap.appendChild(
			ui.table( {
				label: shell.servers,
				cls: 'v2-table--servers',
				columns: [
					{
						label: shell.server,
						width: 'wide',
						node: function ( row ) {
							return h( 'span', { class: 'v2-cell-name' }, [
								h( 'a', { href: row.route ? ctx.routeUrl( row.route ) : row.url, 'data-v2': row.route ? true : null }, [
									row.name
								] ),
								row.details ? h( 'span', { class: 'v2-muted' }, [ row.details ] ) : null
							] );
						}
					},
					{
						label: shell.state,
						node: function ( row ) {
							var l = live[ row.id ] || {};
							var st = logic.listState( l );
							return h( 'span', { class: 'v2-cell-state', title: st.hint || null }, [
								ui.status( l.tone, st.text ),
								st.hint ? h( 'span', { class: 'v2-cell-state__long' }, [ st.hint ] ) : null,
								l.note ? h( 'span', { class: 'v2-muted' }, [ l.note ] ) : null
							] );
						}
					},
					{
						label: shell.usage,
						node: function ( row ) {
							return usage( row.id, ( live[ row.id ] || {} ).bars );
						}
					},
					{
						label: null,
						sr: shell.renews,
						width: 'narrow',
						node: function ( row ) {
							return h( 'span', { class: 'v2-muted' }, [ row.renews || '' ] );
						}
					}
				],
				rows: rows
			} )
		);

		if ( others.length ) {
			wrap.appendChild( keptBlocks( others, body.data.buttons || [], ctx ) );
		}

		return wrap;
	}

	/* The licenses of the tab that are no server (an app license kept after its server was deleted, an ended add-on): the classic list prints
	 * them as cards and the menu counts them, so they are listed here too. The first button (New server) goes with one that can be used. */
	function keptBlocks( others, buttons, ctx ) {
		var b = buttons[ 0 ];

		return h(
			'div',
			{ class: 'v2-kept' },
			others.map( function ( o ) {
				var go = null;

				if ( o.reusable && b ) {
					go = ui.button( { label: b.label, tone: 'primary', href: b.route ? ctx.routeUrl( b.route ) : b.url } );
					if ( b.route ) {
						go.setAttribute( 'data-v2', 'true' );
					}
				}

				return ui.section( o.name, [
					h( 'p', {}, [ ui.status( 'off', o.state ) ] ),
					o.text ? h( 'p', { class: 'v2-muted' }, [ o.text ] ) : null,
					go ? h( 'p', {}, [ go ] ) : null
				] );
			} )
		);
	}

	// -- one server -----------------------------------------------------------------------------------------------

	function powerButton( ctx, d, name ) {
		var t = d.t;
		if ( 'start' === name ) {
			return ui.button( {
				label: t.start,
				tone: 'secondary',
				onClick: function () {
					return act( ctx, d, 'start', {}, { start: t.startStart, done: t.running } );
				}
			} );
		}
		return ui.dangerButton( {
			label: t[ name ],
			tone: 'secondary',
			confirmTone: 'primary',
			confirmLabel: t[ name + 'Yes' ],
			text: t[ name + 'Text' ],
			t: t,
			onConfirm: function () {
				return act( ctx, d, name, {}, { start: t[ name + 'Start' ], done: t[ name + 'Done' ] } );
			}
		} );
	}

	function renameNode( ctx, d, pane ) {
		var t = d.t;
		var open;
		if ( ! pane || ! pane.can_rename || ui.isReadOnly() ) {
			return h( 'h2', { class: 'v2-header__title' }, [ d.name ] );
		}
		open = h( 'button', { type: 'button', class: 'v2-header__rename', 'aria-label': fill( t.renameLabel, d.name ) }, [
			h( 'span', {}, [ d.name ] ),
			h( 'span', { class: 'v2-header__hint', 'aria-hidden': 'true' }, [ t.rename ] )
		] );
		open.addEventListener( 'click', function () {
			var f = ui.field( {
				label: t.serverName,
				name: 'name',
				value: pane.server_name || d.name,
				maxlength: 63,
				spellcheck: false,
				hint: t.nameHelp
			} );
			ui.modal( {
				title: t.rename,
				body: f.node,
				submit: t.save,
				cancel: t.cancel,
				returnFocus: open,
				onSubmit: function ( close ) {
					return act( ctx, d, 'rename', { name: f.input.value }, { start: t.renameStart, done: t.renameDone, close: close } );
				}
			} );
		} );
		return h( 'h2', { class: 'v2-header__title' }, [ open ] );
	}

	/* What the server is doing now: the words, the steps and the note of the classic progress block. */
	function progress( p ) {
		return h( 'div', { class: 'v2-progress is-' + p.phase, 'aria-busy': 'failed' === p.phase ? null : 'true' }, [
			p.text ? h( 'p', { class: 'v2-progress__text', role: 'status' }, [ p.text ] ) : null,
			p.steps.length
				? h( 'div', { class: 'v2-progress__bar', 'aria-hidden': 'true' }, [
						h( 'span', { style: 'width:' + logic.stepShare( p.steps ) + '%' }, [] )
				  ] )
				: null,
			p.steps.length
				? h(
						'ol',
						{ class: 'v2-steps' },
						p.steps.map( function ( x ) {
							var word = logic.stepWord( x );

							return h( 'li', { class: 'is-' + x.status, 'aria-current': 'current' === x.status ? 'step' : null }, [
								h( 'span', { class: 'v2-steps__dot', 'aria-hidden': 'true' }, [] ),
								h( 'span', { class: 'v2-steps__label' }, [ x.label ] ),
								word.text ? h( 'span', { class: word.visible ? 'v2-steps__state' : 'v2-sr' }, [ ' ' + word.text ] ) : null
							] );
						} )
				  )
				: null,
			p.note ? h( 'p', {}, [ p.note ] ) : null,
			p.hosts.length
				? h(
						'ul',
						{ class: 'v2-list' },
						p.hosts.map( function ( x ) {
							return h( 'li', {}, [ x ] );
						} )
				  )
				: null,
			p.link ? h( 'p', {}, [ h( 'a', { href: p.link.url }, [ p.link.label ] ) ] ) : null,
			p.leave ? h( 'p', { class: 'v2-muted' }, [ p.leave ] ) : null
		] );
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
			// Restart stands before Shut down, as in the classic page.
			actions: ( head.actions || [] )
				.slice()
				.sort( function ( a, b ) {
					return ( 'reboot' === b ? 1 : 0 ) - ( 'reboot' === a ? 1 : 0 );
				} )
				.map( function ( name ) {
					return powerButton( ctx, d, name );
				} )
		} );
		var wrap = h( 'div', { class: 'v2-server-head' }, [ node ] );

		node.classList.add( 'is-stacked' );
		if ( l.note ) {
			wrap.appendChild( h( 'p', { class: 'v2-muted' }, [ l.note ] ) );
		}
		if ( head.group && 'ready' !== head.group && head.message ) {
			wrap.appendChild( ui.notice( 'failed' === head.group ? 'error' : 'info', head.message ) );
		}
		if ( head.progress && ( head.progress.text || head.progress.steps.length ) ) {
			wrap.appendChild( progress( head.progress ) );
		}
		if ( head.billing ) {
			wrap.appendChild( h( 'p', { class: 'v2-muted' }, [ head.billing ] ) );
		}
		if ( pane && pane.hostname_pending ) {
			wrap.appendChild(
				ui.notice(
					'info',
					d.t.hostnameNote,
					( head.actions || [] ).indexOf( 'reboot' ) >= 0 ? [ powerButton( ctx, d, 'reboot' ) ] : null
				)
			);
		}
		return wrap;
	}

	/* The power state is kept for an hour by the server. When it is not known (first visit after a quiet hour) the live usage route reads it
	 * from the node, as the classic page's status read does, and the view is read again: once a minute per server at most. */
	var asked = {};
	// Services deleted from their page (the delete is queued): nothing is read for them any more, the page is on its way to the list.
	var gone = {};

	function freshPower( body, ctx ) {
		var head = ( body.live && body.live.head ) || {};
		var id = body.data.id;
		if (
			'ready' !== head.group ||
			head.busy ||
			head.power ||
			! ctx.usage ||
			! ctx.usage.url ||
			( asked[ id ] && Date.now() - asked[ id ] < 60000 )
		) {
			return;
		}
		asked[ id ] = Date.now();
		window.beltoftApi
			.call( ctx.usage.url + ( ctx.usage.url.indexOf( '?' ) > -1 ? '&' : '?' ) + 'ids=' + encodeURIComponent( id ), {
				holder: ctx.usage
			} )
			.then(
				function ( reply ) {
					if ( reply.ok ) {
						ctx.reload();
					}
				},
				function () {}
			);
	}

	var tabOf = logic.tabOf;

	function renderServer( body, ctx, tab ) {
		var d = body.data;
		var slug = ctx.slug;
		var active = d.tabs.some( function ( x ) {
			return x.slug === tab;
		} )
			? tab
			: 'overview';
		var wrap = h( 'div', { class: 'v2-page v2-server' } );
		var pane = h( 'div', { class: 'v2-pane', id: 'v2-pane', role: 'tabpanel', 'aria-labelledby': 'v2-tab-' + active, tabindex: '-1' } );
		var current = d.tabs.filter( function ( x ) {
			return x.slug === active;
		} )[ 0 ];

		wrap.appendChild( header( body, ctx ) );
		freshPower( body, ctx );
		wrap.appendChild(
			ui.tabBar(
				d.t.sections,
				d.tabs.map( function ( x ) {
					return {
						slug: x.slug,
						title: x.title,
						href: ctx.routeUrl( 'servers/' + slug + ( 'overview' === x.slug ? '' : '/' + x.slug ) )
					};
				} ),
				active,
				function ( to ) {
					ctx.navigate( 'servers/' + slug + ( 'overview' === to ? '' : '/' + to ), true );
				}
			)
		);

		if ( body.live && body.live.unavailable && body.live.unavailable[ active ] ) {
			pane.appendChild( ui.notice( 'info', body.live.unavailable[ active ] ) );
		} else if ( panes[ active ] && d.panes[ active ] ) {
			pane.appendChild( panes[ active ]( d.panes[ active ], d, body.live || {}, ctx ) );
		} else {
			pane.appendChild(
				ui.notice( 'info', d.t.noPane, [
					ctx.shell.other_tab
						? ui.button( { label: ctx.shell.other_tab, href: current ? current.classic : d.classic, tone: 'secondary' } )
						: null
				] )
			);
		}

		// While a job runs on the server no other action can start (the route would refuse it): the buttons say so, as the classic page's lock does.
		if ( body.live && body.live.head && body.live.head.busy ) {
			pane.querySelectorAll( 'button.v2-btn' ).forEach( function ( b ) {
				if ( ! b.closest( '.v2-console, .v2-copy, .v2-details' ) && ! b.hasAttribute( 'data-copy' ) ) {
					b.disabled = true;
					b.setAttribute( 'data-v2-locked', '' );
				}
			} );
		}

		wrap.appendChild( pane );
		return wrap;
	}

	// -- overview -------------------------------------------------------------------------------------------------

	function ipv4Block( ctx, d, v ) {
		var t = d.t;
		var kids = [];

		if ( ! v.addresses.length ) {
			kids.push( h( 'p', { class: 'v2-muted' }, [ t.ipv6only ] ) );
		} else {
			var anyState = v.addresses.some( function ( r ) {
				return ! r.live || r.guest;
			} );
			kids.push(
				ui.table( {
					label: t.ipv4,
					columns: [
						{
							label: t.address,
							node: function ( r ) {
								return h( 'span', { class: 'v2-cell-name' }, [
									ui.copyable( r.address, t ),
									h( 'span', { class: 'v2-muted' }, [
										( 'main' === r.role ? t.mainAddress : t.extraAddress ) +
											( r.live && r.ending ? ', ' + fill( t.ends, r.ending ) : '' )
									] )
								] );
							}
						},
						anyState
							? {
									label: t.status,
									node: function ( r ) {
										return ! r.live
											? ui.status( 'busy', t.beingAdded )
											: 'applied' === r.guest
											? ui.status( 'ok', t.setUp )
											: 'not_set_up' === r.guest
											? ui.status( 'busy', t.notSetUp )
											: '';
									}
							  }
							: null,
						{
							sr: t.actions,
							node: function ( r ) {
								if ( r.remove_url ) {
									return ui.dangerButton( {
										label: t.remove,
										small: true,
										text: t.ipv4RemoveAsk,
										t: t,
										onConfirm: function () {
											return link( ctx, d, r.remove_url );
										}
									} );
								}
								if ( r.delete ) {
									if ( r.delete.blocker ) {
										return h( 'span', { class: 'v2-muted' }, [ r.delete.blocker ] );
									}
									return ui.dangerButton( {
										label: t.remove,
										small: true,
										confirmLabel: r.delete.title,
										text: r.delete.ask,
										phrase: r.delete.word,
										t: t,
										onConfirm: function ( word ) {
											return act(
												ctx,
												d,
												'',
												{},
												{ path: r.delete.id + '/delete', body: { confirm: word }, follow: false, start: t.working }
											);
										}
									} );
								}
								if ( r.undo_url ) {
									return ui.button( {
										label: t.keepIt,
										small: true,
										onClick: function () {
											return link( ctx, d, r.undo_url );
										}
									} );
								}
								return '';
							}
						}
					].filter( Boolean ),
					rows: v.addresses
				} )
			);
			if ( v.guest ) {
				if ( 'applied' === v.guest.state && ! v.guest.persisted ) {
					kids.push( ui.notice( 'warn', t.ipv4NotKept ) );
				} else if ( v.guest.state && 'applied' !== v.guest.state ) {
					kids.push( ui.notice( 'warn', t.ipv4NotApplied ) );
				}
				if ( v.guest.busy ) {
					// A set-up that was already running when the page opened is waited for, as the classic page does.
					kids.push( h( 'p', {}, [ ui.status( 'busy', t.working ) ] ) );
					window.setTimeout( function () {
						if ( kids[ 0 ].isConnected ) {
							ctx.reload();
						}
					}, 5000 );
				} else if ( v.guest.can_apply ) {
					kids.push(
						h( 'p', {}, [
							ui.button( {
								label: t.applyAgain,
								small: true,
								onClick: function () {
									return act( ctx, d, v.guest.action, {}, { start: t.queued, done: t.done } );
								}
							} )
						] )
					);
				}
			}
			if ( Object.keys( v.setup ).length ) {
				kids.push(
					h( 'details', { class: 'v2-details', open: v.guest && v.guest.state && 'applied' !== v.guest.state ? true : null }, [
						h( 'summary', {}, [ t.ipv4Setup ] ),
						h( 'p', { class: 'v2-muted' }, [ t.ipv4SetupText ] ),
						Object.keys( v.setup )
							.filter( function ( k ) {
								return v.setup[ k ];
							} )
							.map( function ( k ) {
								return h( 'div', {}, [
									h( 'p', { class: 'v2-strong' }, [
										{
											netplan: 'Netplan',
											ifupdown: 'ifupdown (/etc/network/interfaces)',
											networkmanager: 'NetworkManager'
										}[ k ] || k
									] ),
									h( 'pre', { class: 'v2-code' }, [ h( 'code', {}, [ v.setup[ k ] ] ) ] )
								] );
							} )
					] )
				);
			}
		}

		if ( v.busy ) {
			kids.push( h( 'p', { class: 'v2-muted' }, [ t.ipv4Busy ] ) );
		} else if ( v.sold_out ) {
			kids.push( h( 'p', { class: 'v2-muted' }, [ t.ipv4SoldOut ] ) );
		} else if ( v.add_url ) {
			if ( v.first_restarts ) {
				kids.push( h( 'p', { class: 'v2-muted' }, [ t.ipv4FirstRestarts ] ) );
			}
			kids.push(
				h( 'p', { class: 'v2-actions' }, [
					ui.button( { label: t.buyIpv4, tone: 'primary', href: v.add_url } ),
					v.add_price ? h( 'span', { class: 'v2-muted' }, [ fill( t.price, v.add_price ) ] ) : null
				] )
			);
		}

		return ui.section( t.ipv4, kids );
	}

	/* A WooCommerce Subscriptions link (cancel, undo) is a GET that does its work and redirects: it is done in the background, then the view is read again. */
	function link( ctx, d, url ) {
		var toast = ui.toast( d.t.working, 'busy', d.t.ok );
		return window
			.fetch( url, { credentials: 'same-origin', headers: { 'X-BS-Classic': '1' } } )
			.then( function ( reply ) {
				if ( ! reply.ok ) {
					throw new Error( 'refused' );
				}
				toast.done( d.t.done );
				return ctx.reload();
			} )
			.catch( function () {
				toast.fail( d.t.failed );
			} );
	}

	/* The charts of monitoring (CPU, memory, network, disk activity) with the range buttons, read from <id>/metrics. d: { id, t } with the
	 * words of the charts; m: { chart, states, alerts_shown, alerts_on }; extra: nodes another page puts above the range buttons. A page
	 * of another feature (a hosting account) calls it as bsV2Servers.monitoring. */
	function monitoring( ctx, d, m, extra ) {
		var t = d.t;
		var range = 'hour';
		var notice = h( 'p', { class: 'v2-muted', role: 'status' }, [ t.loadingUsage ] );
		var grid = h( 'div', { class: 'v2-charts' } );
		var buttons = h( 'div', { class: 'v2-segment', role: 'group', 'aria-label': t.timeRange } );
		var wrapper = h( 'div', {} );
		var serial = 0;
		var timer = 0;

		var cs = m.chart || {};
		var lang = ( document.documentElement.lang || '' ).trim() || undefined;
		try {
			( 0 ).toLocaleString( lang );
		} catch ( e ) {
			lang = undefined;
		}

		function chart( title, legend ) {
			var plot = h( 'div', { class: 'v2-chart__plot' } );
			var now = h( 'span', { class: 'v2-chart__now' } );
			var axis = h( 'p', { class: 'v2-chart__axis' } );
			var readout = h( 'p', { class: 'v2-chart__readout', role: 'status' } );
			var hint = h( 'p', { class: 'v2-muted', role: 'status' } );
			var key = legend
				? h(
						'p',
						{ class: 'v2-chart__legend' },
						legend.map( function ( name, n ) {
							return h( 'span', { class: n ? 'is-b' : 'is-a' }, [ name ] );
						} )
				  )
				: null;
			return {
				node: h( 'div', { class: 'v2-chart' }, [
					h( 'div', { class: 'v2-chart__top' }, [ h( 'h4', { class: 'v2-chart__title' }, [ title ] ), now ] ),
					plot,
					axis,
					key,
					readout,
					hint
				] ),
				plot: plot,
				now: now,
				axis: axis,
				readout: readout,
				hint: hint,
				title: title
			};
		}

		var charts = {
			cpu: chart( t.cpu ),
			mem: chart( t.memory ),
			net: chart( t.network, [ cs.in, cs.out ] ),
			io: chart( t.diskActivity, [ cs.read, cs.write ] )
		};

		function num( n ) {
			return parseFloat( n.toFixed( n < 10 ? 2 : 1 ) ).toLocaleString( lang, { maximumFractionDigits: 2 } );
		}
		function fmt( n, unit ) {
			return num( n ) + ( '%' === unit ? '%' : ' ' + unit );
		}
		function gb( mb ) {
			return ( mb / 1024 ).toLocaleString( lang, { minimumFractionDigits: 1, maximumFractionDigits: 1 } );
		}

		function clock( seconds ) {
			var date = new Date( seconds * 1000 );
			if ( 'month' === range ) {
				return date.toLocaleDateString( lang, { day: 'numeric', month: 'short' } );
			}
			return 'day' === range
				? date.toLocaleString( lang, { weekday: 'short', hour: '2-digit', minute: '2-digit' } )
				: date.toLocaleTimeString( lang, { hour: '2-digit', minute: '2-digit' } );
		}

		/* One chart: the line(s), the value now, the clock at both ends with the peak between them, and the reading under the pointer.
		 * o: { a, b (keys), unit, div, max, names, peak (key of the peak, else the line's own), nowText( last point ) }. */
		function draw( key, points, o ) {
			var c = charts[ key ];
			var peak = 0;
			var last = null;
			var div = o.div || 1;
			var mapped = points.map( function ( p ) {
				return {
					t: p.t,
					a: 'number' === typeof p[ o.a ] ? p[ o.a ] / div : null,
					b: o.b && 'number' === typeof p[ o.b ] ? p[ o.b ] / div : null,
					raw: p
				};
			} );
			[ c.plot, c.now, c.axis, c.readout ].forEach( ui.clear );
			c.node.hidden = false;
			mapped.forEach( function ( p ) {
				[ 'a', 'b' ].forEach( function ( k ) {
					if ( null !== p[ k ] && p[ k ] > peak ) {
						peak = p[ k ];
					}
				} );
				if ( o.peak && 'number' === typeof p.raw[ o.peak ] && p.raw[ o.peak ] > peak ) {
					peak = p.raw[ o.peak ];
				}
				if ( null !== p.a ) {
					last = p;
				}
			} );
			if ( ! mapped.length || ! last ) {
				return;
			}

			function reading( p ) {
				if ( o.nowText ) {
					return o.nowText( p );
				}
				return o.names
					? o.names[ 0 ] + ' ' + fmt( p.a, o.unit ) + ( null !== p.b ? ', ' + o.names[ 1 ] + ' ' + fmt( p.b, o.unit ) : '' )
					: fmt( p.a, o.unit );
			}

			c.plot.appendChild(
				ui.lineChart( {
					points: mapped,
					max: o.max || Math.max( peak, 0.01 ),
					label: c.title,
					aria: c.title + ', ' + fill( t.peak, fmt( peak, o.unit ) )
				} )
			);
			c.now.appendChild( h( 'strong', {}, [ reading( last ) ] ) );
			ui.add( c.axis, [
				h( 'span', {}, [ clock( mapped[ 0 ].t ) ] ),
				h( 'span', {}, [ fill( t.peak, fmt( peak, o.unit ) ) ] ),
				h( 'span', {}, [ clock( mapped[ mapped.length - 1 ].t ) ] )
			] );

			// The reading under the pointer (or the finger): the nearest point, with its time.
			c.plot.onpointermove = function ( event ) {
				var box = c.plot.getBoundingClientRect();
				var at =
					mapped[
						Math.max(
							0,
							Math.min(
								mapped.length - 1,
								Math.round( ( ( event.clientX - box.left ) / Math.max( 1, box.width ) ) * ( mapped.length - 1 ) )
							)
						)
					];
				c.readout.textContent =
					at && null !== at.a ? clock( at.t ) + ': ' + reading( at ) : at ? clock( at.t ) + ': ' + ( cs.noReading || '' ) : '';
			};
			c.plot.onpointerleave = function () {
				c.readout.textContent = '';
			};
		}

		function load( quiet ) {
			var mine = ++serial;
			if ( gone[ d.id ] ) {
				window.clearInterval( timer );
				return;
			}
			if ( ! quiet ) {
				notice.textContent = t.loadingUsage;
			}
			call( ctx, d.id + '/metrics?range=' + range )
				.then( function ( reply ) {
					var points;
					var mem;
					var memPoints;
					if ( mine !== serial ) {
						return;
					}
					// A service that is not there any more (deleted from another page, or by the job just now): stop reading it.
					if ( 404 === reply.status ) {
						gone[ d.id ] = true;
						window.clearInterval( timer );
					}
					if ( ! reply.ok || ! reply.parsed ) {
						throw new Error( 'metrics' );
					}
					points = Array.isArray( reply.data.points ) ? reply.data.points : [];
					mem = reply.data.memory || { points: [] };
					memPoints = ( mem.points || [] ).filter( function ( p ) {
						return 'number' === typeof p.percent;
					} );
					notice.textContent = points.length || memPoints.length ? '' : t.noData;
					grid.hidden = ! ( points.length || memPoints.length );
					draw( 'cpu', points, { a: 'cpu', unit: '%', max: 100 } );
					draw( 'mem', memPoints, {
						a: 'percent',
						unit: '%',
						max: 100,
						peak: 'peak_percent',
						nowText: function ( p ) {
							return (
								fmt( p.a, '%' ) +
								( 'number' === typeof p.raw.used_mb && 'number' === typeof p.raw.total_mb && cs.memOf
									? ' (' + fill( cs.memOf, gb( p.raw.used_mb ), gb( p.raw.total_mb ) ) + ')'
									: '' )
							);
						}
					} );
					draw( 'net', points, { a: 'netin', b: 'netout', unit: 'MB/s', div: 1048576, names: [ cs.in, cs.out ] } );
					draw( 'io', points, { a: 'diskread', b: 'diskwrite', unit: 'MB/s', div: 1048576, names: [ cs.read, cs.write ] } );
					// A server without the guest agent has no memory reading: say why the chart is empty.
					ui.clear( charts.mem.hint );
					ui.add( charts.mem.hint, [
						! memPoints.length && 'no_agent' === mem.state ? cs.agentHint : memPoints.length ? cs.cacheNote : ''
					] );
				} )
				.catch( function () {
					if ( mine === serial && ! quiet ) {
						notice.textContent = t.usageUnavailable;
					}
				} );
		}

		[
			[ 'hour', t.range1h ],
			[ 'day', t.range1d ],
			[ 'month', t.range30d ]
		].forEach( function ( r ) {
			var b = h( 'button', { type: 'button', class: 'v2-segment__item', 'aria-pressed': r[ 0 ] === range ? 'true' : 'false' }, [
				r[ 1 ]
			] );
			b.addEventListener( 'click', function () {
				range = r[ 0 ];
				buttons.querySelectorAll( 'button' ).forEach( function ( o ) {
					o.setAttribute( 'aria-pressed', o === b ? 'true' : 'false' );
				} );
				load( false );
			} );
			buttons.appendChild( b );
		} );

		Object.keys( charts ).forEach( function ( k ) {
			grid.appendChild( charts[ k ].node );
		} );
		( extra || [] ).forEach( function ( node ) {
			wrapper.appendChild( node );
		} );
		wrapper.appendChild( h( 'div', { class: 'v2-toolbar' }, [ buttons ] ) );
		wrapper.appendChild( notice );
		( m.states || [] ).forEach( function ( s ) {
			wrapper.appendChild( h( 'p', { class: 'v2-muted' }, [ s ] ) );
		} );
		if ( m.alerts_shown ) {
			wrapper.appendChild( alertSwitch( ctx, d, m ) );
		}
		wrapper.appendChild( grid );
		load( false );
		timer = window.setInterval( function () {
			if ( ! wrapper.isConnected ) {
				window.clearInterval( timer );
				return;
			}
			if ( 'visible' === document.visibilityState ) {
				load( true );
			}
		}, 60000 );
		return ui.section( t.monitoring, wrapper );
	}

	function alertSwitch( ctx, d, m ) {
		var t = d.t;
		var input = h( 'input', { type: 'checkbox', id: ui.uid( 'v2-alerts' ), checked: m.alerts_on ? true : null } );
		var note = h( 'span', { class: 'v2-muted', role: 'status' }, [ '' ] );
		input.addEventListener( 'change', function () {
			var want = input.checked;
			input.disabled = true;
			note.textContent = t.alertsSaving;
			call( ctx, d.id + '/usage-alerts', 'POST', { on: want } )
				.then( function ( reply ) {
					if ( ! reply.ok || ! reply.parsed ) {
						throw new Error( 'alerts' );
					}
					input.checked = !! reply.data.on;
					note.textContent = input.checked ? t.alertsOn : t.alertsOff;
				} )
				.catch( function () {
					input.checked = ! want;
					note.textContent = t.alertsFailed;
				} )
				.then( function () {
					input.disabled = false;
				} );
		} );
		return h( 'p', { class: 'v2-switch' }, [ h( 'label', { for: input.id }, [ input, h( 'span', {}, [ t.alertsLabel ] ) ] ), note ] );
	}

	function deleteBlock( ctx, d, del ) {
		var t = d.t;
		var kids = [ h( 'p', {}, [ del.text ] ) ];
		if ( del.licence ) {
			kids.push( h( 'p', {}, [ del.licence ] ) );
		}
		if ( del.blocker ) {
			kids.push( ui.notice( 'warn', del.blocker ) );
		} else {
			kids.push(
				h( 'p', {}, [
					ui.dangerButton( {
						label: del.title,
						text: del.ask + ( del.licence ? ' ' + del.licence : '' ),
						phrase: del.word,
						t: t,
						onConfirm: function ( word ) {
							return act(
								ctx,
								d,
								'',
								{},
								{
									path: d.id + '/delete',
									body: { confirm: word },
									follow: false,
									start: t.working,
									after: function ( ok ) {
										if ( ok ) {
											gone[ d.id ] = true;
											ctx.navigate( 'servers', true );
										}
									}
								}
							);
						}
					} )
				] )
			);
		}
		// Folded, as the classic page keeps it: one boxed row that opens on a press.
		return h( 'details', { class: 'v2-fold is-danger' }, [
			h( 'summary', {}, [ del.title ] ),
			h( 'div', { class: 'v2-fold__body' }, kids )
		] );
	}

	panes.overview = function ( p, d, live, ctx ) {
		var t = d.t;
		var host = d.ip || d.ip6;
		var l = live.server || {};
		var rows = [];
		var left;
		var right;
		// A disk bar with no reading yet is not drawn: the figure read every six hours takes its place below.
		var bars = ( l.bars || [] ).filter( function ( b ) {
			return 'disk' !== b.key || null !== b.percent;
		} );
		var wrap = h( 'div', { class: 'v2-overview' } );
		var glance = [];

		function tabLink( to ) {
			ctx.navigate( 'servers/' + ctx.slug + '/' + to, true );
		}

		if ( d.ip ) {
			rows.push( { label: d.labels.ip, copy: d.ip } );
		}
		if ( d.ip6 ) {
			rows.push( { label: d.labels.ip6, copy: d.ip6 } );
		}
		if ( host ) {
			rows.push( { label: d.labels.login, copy: 'ssh ' + d.ssh_user + '@' + host } );
		}
		rows.push( { label: d.labels.plan, value: d.plan } );
		if ( d.network ) {
			rows.push( { label: d.labels.network, value: d.network } );
		}
		if ( d.system ) {
			rows.push( { label: d.labels.system, value: d.system } );
		}

		left = ui.section( null, ui.facts( rows, t ) );
		var diskNow = p.metrics && p.metrics.disk ? p.metrics.disk : null;
		var box = bars.length || diskNow ? usage( d.id, bars ) : null;

		// The disk reading sits with the other bars (the live script keeps the bar of a running server; this is the figure read every six hours).
		if (
			box &&
			diskNow &&
			! bars.some( function ( b ) {
				return 'disk' === b.key;
			} )
		) {
			box.appendChild(
				ui.stat( {
					label: t.disk,
					percent: diskNow.pct,
					value: null === diskNow.pct ? diskNow.line : diskNow.pct + '%',
					sub: null === diskNow.pct ? '' : diskNow.line + '. ' + diskNow.note
				} )
			);
		}
		right = box || live.cost ? ui.section( t.usage, box, live.cost || null ) : null;

		// What another feature puts at the top of the overview (a ready app: open it, and where its login is).
		overviewTop.forEach( function ( part ) {
			var node = part( d, ctx, tabLink );
			if ( node ) {
				wrap.appendChild( node );
			}
		} );

		wrap.appendChild( h( 'div', { class: 'v2-grid' }, [ left, right ] ) );

		// The summary cards of the other tabs.
		if ( d.panes.snapshots ) {
			glance.push( { tab: 'snapshots', label: t.snapshots, value: d.panes.snapshots.text.used } );
		}
		if ( d.panes.backups ) {
			glance.push( { tab: 'backups', label: t.backups, value: d.panes.backups.glance } );
		}
		if ( d.panes.disks ) {
			glance.push( { tab: 'disks', label: t.disks, value: d.panes.disks.glance } );
		}
		if ( glance.length ) {
			wrap.appendChild(
				h(
					'div',
					{ class: 'v2-glance' },
					glance.map( function ( g ) {
						var a = h( 'a', { class: 'v2-tile', href: ctx.routeUrl( 'servers/' + ctx.slug + '/' + g.tab ) }, [
							h( 'span', { class: 'v2-muted' }, [ g.label ] ),
							h( 'span', { class: 'v2-tile__name' }, [ g.value ] )
						] );
						a.addEventListener( 'click', function ( event ) {
							if ( event.metaKey || event.ctrlKey || event.shiftKey || 0 !== event.button ) {
								return;
							}
							event.preventDefault();
							tabLink( g.tab );
						} );
						return a;
					} )
				)
			);
		}

		if ( p.managed ) {
			wrap.appendChild(
				ui.section( t.managed, [
					h( 'p', {}, [ p.managed.text ] ),
					p.managed.active
						? null
						: h( 'p', { class: 'v2-actions' }, [
								ui.button( { label: t.buyManaged, tone: 'primary', href: p.managed.add_url } ),
								p.managed.add_price ? h( 'span', { class: 'v2-muted' }, [ fill( t.price, p.managed.add_price ) ] ) : null
						  ] )
				] )
			);
		}
		if ( p.ipv4 ) {
			wrap.appendChild( ipv4Block( ctx, d, p.ipv4 ) );
		}
		if ( p.metrics ) {
			wrap.appendChild( monitoring( ctx, d, p.metrics ) );
		}
		if ( p.delete ) {
			wrap.appendChild( deleteBlock( ctx, d, p.delete ) );
		}
		return wrap;
	};

	// -- the view ---------------------------------------------------------------------------------------------

	/* A pane may say how long the page waits before it reads the server again by itself: panes.<slug>.wait = function ( pane ) -> ms. */
	function wait( body, route ) {
		var tab = tabOf( route );
		return logic.wait( body, tab, panes[ tab ] && panes[ tab ].wait ? panes[ tab ].wait : null );
	}

	/* A pane the customer is in the middle of (an open console, a firewall list that is not sent yet, a password on screen) is left as it is
	 * when the server is read again: only the head (name, state, power buttons, progress) is drawn anew. */
	function partial( body, ctx, view ) {
		// The New server form is never drawn anew under the customer (the page is read again behind it): what is chosen stays chosen.
		if ( 'server_new' === body.name && view.querySelector( '[data-v2-new]' ) ) {
			return true;
		}
		var held = 'server' === body.name ? view.querySelector( '[data-v2-hold], [data-console-screen]:not([hidden])' ) : null;
		var head = held ? view.querySelector( '.v2-server-head' ) : null;
		if ( ! head ) {
			return false;
		}
		head.parentNode.replaceChild( header( body, ctx ), head );
		return true;
	}

	/* The page while it is read: the list with its heading and columns, a server with the back link and the tabs of the last server seen. */
	function frame( route, ctx, known, on ) {
		var parts = route.split( '/' );
		var shell = ctx.shell;
		var d = known( 'server' );
		// Opened from the list: the row that was clicked already says the server's name.
		var row = logic.rowOf( on, parts.slice( 0, 2 ).join( '/' ) );
		if ( 'new' === parts[ 1 ] && 2 === parts.length ) {
			return ui.parts[ 'servers.new.frame' ]( route, ctx );
		}
		function cell( size ) {
			return function () {
				return ui.bar( size );
			};
		}
		if ( parts.length < 2 ) {
			return ui.frame( {
				title: shell.servers,
				body: ui.table( {
					label: shell.servers,
					cls: 'v2-table--servers',
					columns: [
						{ label: shell.server, width: 'wide', node: cell( 'long' ) },
						{ label: shell.state, node: cell( 'short' ) },
						{ label: shell.usage, node: cell( 'mid' ) },
						{ label: null, sr: shell.renews, width: 'narrow', node: cell( 'short' ) }
					],
					rows: [ {}, {}, {} ]
				} )
			} );
		}
		return ui.frame( {
			back: { href: ctx.routeUrl( 'servers' ), label: shell.back, v2: true },
			title: row ? row.name : '',
			tabs:
				d && d.tabs && d.t
					? {
							label: d.t.sections,
							list: d.tabs.map( function ( x ) {
								return {
									slug: x.slug,
									title: x.title,
									href: ctx.routeUrl( 'servers/' + parts[ 1 ] + ( 'overview' === x.slug ? '' : '/' + x.slug ) )
								};
							} ),
							active: tabOf( route ),
							onSelect: function ( to ) {
								ctx.navigate( 'servers/' + parts[ 1 ] + ( 'overview' === to ? '' : '/' + to ), true );
							}
					  }
					: 4,
			sections: [ null, null ]
		} );
	}

	ui.view( {
		segment: 'servers',
		names: [ 'servers', 'server', 'server_new' ],
		// The New server page is drawn by its own script (server-new.js) and is never kept in the browser: it holds the customer's choices.
		noStore: [ 'server_new' ],
		// servers/<slug>/<tab> reads servers/<slug>: every tab is in that answer, so a tab switch is made from memory.
		dataRoute: logic.dataRoute,
		title: function ( body, words ) {
			return 'server' === body.name ? body.data.name : 'server_new' === body.name ? words.new_server : words.servers;
		},
		render: function ( body, ctx, route ) {
			if ( 'server_new' === body.name ) {
				return ui.parts[ 'servers.new' ]( body, ctx );
			}
			return 'server' === body.name ? renderServer( body, ctx, tabOf( route ) ) : renderList( body, ctx );
		},
		partial: partial,
		wait: wait,
		frame: frame
	} );

	// The server rows of the overview: the same table as the server list.
	ui.part( 'overview.servers', function ( rows, live, ctx ) {
		return renderList( { data: { rows: rows, buttons: [] }, live: { rows: live } }, ctx ).querySelector( '.v2-table' );
	} );

	/* The words of a tab: the shared ones of the server (data.t) with the tab's own over them (pane.t). */
	function words( d, p ) {
		return Object.assign( {}, d.t, p && p.t ? p.t : {} );
	}

	window.bsV2Servers = {
		overviewTop: overviewTop,
		words: words,
		renderList: renderList,
		renderServer: renderServer,
		header: header,
		progress: progress,
		monitoring: monitoring,
		panes: panes,
		act: act,
		call: call,
		problem: problem,
		fill: fill,
		link: link,
		usage: usage
	};
} )();
