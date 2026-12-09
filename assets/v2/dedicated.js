/* The dedicated servers area of the v2 dashboard: the list, one server's header and its Overview tab, and what the tabs of the controls share
 * (reading the controls from the classic route, making a change, the root password that was shown). The other tabs are in ded-tabs.js and
 * register in window.bsV2Ded.panes. Drawn only with the components of ui.js; a job is run by the shared S.act() of servers.js, a change that is
 * answered at once by S.call(), both to the classic routes.
 *
 * Data: the server from the dashboard's data call (static part, cached per customer, with every tab's pane) and its live part (the state, the
 * running task, whether the controls and the root password are there, the reinstall). The supplier is asked by this page only, through the
 * classic route resources/<id>/dedicated, as the classic page does. ctx comes from app.js.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var S = window.bsV2Servers;
	var logic = window.bsV2DedLogic;
	var h = ui.h;
	var fill = S.fill;
	var panes = {};
	/* The last read of the controls: { id, at, promise }. */
	var memo = null;
	/* The passwords the customer has asked for and has on screen: kept in memory only, for this server, and gone with the page. */
	var shown = { id: 0, root: '', rescue: '' };

	function secret( id, kind ) {
		return shown.id === id ? shown[ kind ] : '';
	}

	function keep( id, kind, password ) {
		if ( shown.id !== id ) {
			shown = { id: id, root: '', rescue: '' };
		}
		shown[ kind ] = password;
	}

	/* The controls of a server as the classic route gives them, or null when the supplier gave none. A read is reused for a short while. */
	function controls( ctx, d, force ) {
		var entry;

		if ( ! force && logic.fresh( memo, d.id, Date.now() ) ) {
			return memo.promise;
		}
		entry = { id: d.id, at: Date.now() };
		entry.promise = S.call( ctx, d.id + '/dedicated', 'GET' ).then(
			function ( reply ) {
				return reply.ok && reply.data ? reply.data : null;
			},
			function () {
				memo = null;

				return null;
			}
		);
		memo = entry;

		return entry.promise;
	}

	/* A change that is answered at once: a toast says it is working, the call is made, the emailed code is asked for when the route wants it and
	 * the call is sent again, and the page is read again. o: { method, path (below resources/<id>/dedicated), body, step (the step-up purpose),
	 * start, worked (called when it worked, before the page is read again) }. Resolves to true when it worked. A held pane (a firewall being
	 * edited, a password on screen) is let go: the customer asked for this change, and the page then shows what the server holds. */
	function change( ctx, d, o ) {
		var t = d.t;
		var toast = ui.toast( o.start || t.working, 'busy', t.ok );

		function send( code ) {
			var body = Object.assign( {}, o.body || {} );

			if ( code ) {
				body.step_code = code;
			}

			return S.call( ctx, d.id + '/dedicated' + ( o.path || '' ), o.method, body );
		}

		function answered( reply ) {
			if ( logic.needsCode( reply ) && o.step && ! reply.again ) {
				return window.beltoftApi.stepUp( o.step, { holder: ctx.holder } ).then( function ( code ) {
					if ( ! code ) {
						toast.close();

						return false;
					}

					return send( code ).then( function ( next ) {
						next.again = true;

						return answered( next );
					} );
				} );
			}
			if ( ! reply.ok ) {
				toast.fail( S.problem( d, reply ) );

				return false;
			}
			toast.done( ( reply.data && reply.data.note ) || t.done );

			return true;
		}

		return send( '' )
			.then( answered )
			.then(
				function ( ok ) {
					if ( ! ok ) {
						return false;
					}
					memo = null;
					if ( o.worked ) {
						o.worked();
					}
					document.querySelectorAll( '[data-v2-hold]' ).forEach( function ( node ) {
						node.removeAttribute( 'data-v2-hold' );
					} );

					return ctx.reload().then(
						function () {
							return true;
						},
						function () {
							return true;
						}
					);
				},
				function () {
					toast.fail( t.failed );

					return false;
				}
			);
	}

	/* The password block of a secret that is shown once: a button that asks for the emailed code and the route, and the password on its own line. */
	function revealBlock( ctx, d, o ) {
		var t = d.t;
		var out = h( 'div', { class: 'v2-reveal' } );

		function put( word ) {
			ui.clear( out );
			out.setAttribute( 'data-v2-hold', '' );
			out.appendChild( ui.copyable( word, t ) );
			out.appendChild( S.lines( o.note ) );
		}

		if ( secret( d.id, o.kind ) ) {
			put( secret( d.id, o.kind ) );
		}

		return [
			h( 'p', {}, [
				ui.button( {
					label: o.label,
					tone: o.tone || 'secondary',
					onClick: function () {
						var toast = ui.toast( t.revealStart, 'busy', t.ok );

						return window.beltoftApi.stepUp( o.purpose, { holder: ctx.holder } ).then( function ( code ) {
							if ( ! code ) {
								toast.close();

								return undefined;
							}

							return S.call( ctx, d.id + o.path, 'POST', { step_code: code } ).then( function ( reply ) {
								if ( ! reply.ok || ! reply.data || 'string' !== typeof reply.data.password ) {
									toast.fail( S.problem( d, reply ) );

									return undefined;
								}
								keep( d.id, o.kind, reply.data.password );
								toast.done( o.note );
								put( reply.data.password );

								return undefined;
							} );
						} );
					}
				} )
			] ),
			out
		];
	}

	// -- the list -------------------------------------------------------------------------------------------------

	function renderList( body, ctx ) {
		var rows = body.data.rows;
		var live = ( body.live && body.live.rows ) || {};
		var wrap = h( 'div', { class: 'v2-page' } );
		var shell = ctx.shell;

		wrap.appendChild(
			ui.pageHeader( {
				title: shell.dedicated,
				actions: ( rows.length ? body.data.buttons || [] : [] ).map( function ( b ) {
					return ui.button( { label: b.label, tone: 'secondary', href: b.url } );
				} )
			} )
		);

		if ( ! rows.length ) {
			wrap.appendChild( ui.emptyOffer( shell.dedicated_none, ( body.data.buttons || [] )[ 0 ], ctx ) );

			return wrap;
		}

		wrap.appendChild(
			ui.table( {
				label: shell.dedicated,
				cls: 'v2-table--servers',
				columns: [
					{
						label: shell.dedicated_server,
						width: 'wide',
						node: function ( row ) {
							var l = live[ row.id ] || {};

							return h( 'span', { class: 'v2-cell-name' }, [
								h( 'a', { href: row.route ? ctx.routeUrl( row.route ) : row.url, 'data-v2': row.route ? true : null }, [
									row.name
								] ),
								l.details ? h( 'span', { class: 'v2-muted' }, [ l.details ] ) : null
							] );
						}
					},
					{
						label: shell.state,
						node: function ( row ) {
							var l = live[ row.id ] || {};

							return h( 'span', { class: 'v2-cell-state' }, [ ui.status( l.tone, l.state || '' ) ] );
						}
					}
				],
				rows: rows
			} )
		);

		return wrap;
	}

	// -- one server -----------------------------------------------------------------------------------------------

	function header( body, ctx ) {
		var d = body.data;
		var head = ( body.live && body.live.head ) || {};
		var st = logic.headStatus( head );
		var wrap = h( 'div', { class: 'v2-server-head' }, [
			ui.pageHeader( {
				back: { href: ctx.routeUrl( 'dedicated' ), label: ctx.shell.dedicated_back, v2: true },
				title: d.name,
				status: ui.status( st.tone, st.text ),
				meta: [ d.kind, d.renews ]
			} )
		] );

		wrap.firstChild.classList.add( 'is-stacked' );
		if ( head.group && 'ready' !== head.group && head.message ) {
			wrap.appendChild( ui.notice( 'failed' === head.group ? 'error' : 'info', head.message ) );
		}
		if ( head.progress && ( head.progress.text || head.progress.steps.length ) ) {
			wrap.appendChild( S.progress( head.progress ) );
		}

		return wrap;
	}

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

		// A password shown for another server is not this one's: it goes when a different server is opened.
		if ( shown.id && shown.id !== d.id ) {
			shown = { id: 0, root: '', rescue: '' };
		}

		wrap.appendChild( header( body, ctx ) );
		wrap.appendChild(
			ui.tabBar(
				d.t.dedSections,
				d.tabs.map( function ( x ) {
					return {
						slug: x.slug,
						title: x.title,
						href: ctx.routeUrl( 'dedicated/' + slug + ( 'overview' === x.slug ? '' : '/' + x.slug ) )
					};
				} ),
				active,
				function ( to ) {
					ctx.navigate( 'dedicated/' + slug + ( 'overview' === to ? '' : '/' + to ), true );
				}
			)
		);

		if ( panes[ active ] && d.panes[ active ] ) {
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

		// While a task runs on the server no other action can start (the route would refuse it): the buttons say so, as the classic page's lock does.
		if ( body.live && body.live.head && body.live.head.busy ) {
			pane.querySelectorAll( 'button.v2-btn' ).forEach( function ( b ) {
				if ( ! b.closest( '.v2-copy, .v2-details' ) && ! b.hasAttribute( 'data-copy' ) ) {
					b.disabled = true;
					b.setAttribute( 'data-v2-locked', '' );
				}
			} );
		}

		wrap.appendChild( pane );

		return wrap;
	}

	// -- overview -------------------------------------------------------------------------------------------------

	function deleteBlock( ctx, d, del, blocker ) {
		var t = d.t;
		var kids = [ h( 'p', {}, [ del.text ] ) ];

		if ( del.licence ) {
			kids.push( h( 'p', {}, [ del.licence ] ) );
		}
		if ( blocker ) {
			kids.push( ui.notice( 'warn', blocker ) );
		} else {
			kids.push(
				h( 'p', {}, [
					ui.dangerButton( {
						label: del.title,
						text: del.ask + ( del.licence ? ' ' + del.licence : '' ),
						phrase: del.word,
						t: t,
						onConfirm: function ( word ) {
							return S.act(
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
											ctx.navigate( 'dedicated', true );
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
		var wrap = h( 'div', { class: 'v2-overview' } );
		var head = live.head || {};
		var rows = [ { label: t.status, value: head.badge || '' } ];
		var records = [];
		var kids = [];

		if ( ! p.delivered ) {
			wrap.appendChild( h( 'p', {}, [ fill( t.dedSettingUp, p.minutes ) ] ) );
		}
		[
			[ t.dedServer, p.specs.server ],
			[ t.dedProcessor, p.specs.cpu ],
			[ t.dedMemory, p.specs.memory ],
			[ t.dedStorage, p.specs.storage ],
			[ t.dedLocation, p.specs.location ],
			[ t.dedLogin, p.login ]
		].forEach( function ( x ) {
			if ( x[ 1 ] ) {
				rows.push( { label: x[ 0 ], value: x[ 1 ] } );
			}
		} );
		kids.push( ui.facts( rows, t ) );
		if ( p.billing ) {
			kids.push( h( 'p', { class: 'v2-muted' }, [ p.billing ] ) );
		}
		if ( live.paused ) {
			kids.push( ui.notice( 'warn', t.dedPaused ) );
		}
		wrap.appendChild( ui.section( null, kids ) );

		p.ips.forEach( function ( ip ) {
			records.push( { tag: 'IPv4', text: t.dedIp, fields: [ { label: t.dedIp, value: ip } ] } );
		} );
		if ( p.ipv6 ) {
			records.push( { tag: 'IPv6', text: t.dedIpv6, fields: [ { label: t.dedIpv6, value: p.ipv6 } ] } );
		}
		if ( records.length ) {
			wrap.appendChild( ui.section( t.address, [ ui.records( records, { copy: t.copy, copied: t.copied, label: t.address } ) ] ) );
		}

		if ( live.can_reveal ) {
			wrap.appendChild(
				ui.section(
					t.dedRootPassword,
					revealBlock( ctx, d, {
						kind: 'root',
						label: t.dedShowRoot,
						tone: 'primary',
						purpose: 'manual_password',
						path: '/manual-password',
						note: t.dedRootNote
					} ).concat( [ S.lines( t.dedRootCode ) ] )
				)
			);
		}
		if ( p.delete ) {
			wrap.appendChild( deleteBlock( ctx, d, p.delete, live.blocker ) );
		}

		return wrap;
	};

	// -- the view -------------------------------------------------------------------------------------------------

	/* A pane the customer is in the middle of (a password on screen, a firewall rule being typed) is left as it is when the server is read again:
	 * only the head is drawn anew. */
	function partial( body, ctx, view ) {
		var held = 'dedicated_server' === body.name ? view.querySelector( '[data-v2-hold]' ) : null;
		var head = held ? view.querySelector( '.v2-server-head' ) : null;

		if ( ! head ) {
			return false;
		}
		head.parentNode.replaceChild( header( body, ctx ), head );

		return true;
	}

	/* The page while it is read: the list with its heading and columns, a server with the back link and the tabs of the last one seen. */
	function frame( route, ctx, known, on ) {
		var parts = route.split( '/' );
		var shell = ctx.shell;
		var d = known( 'dedicated_server' );
		var row = logic.rowOf( on, parts.slice( 0, 2 ).join( '/' ) );

		function cell( size ) {
			return function () {
				return ui.bar( size );
			};
		}

		if ( parts.length < 2 ) {
			return ui.frame( {
				title: shell.dedicated,
				body: ui.table( {
					label: shell.dedicated,
					cls: 'v2-table--servers',
					columns: [
						{ label: shell.dedicated_server, width: 'wide', node: cell( 'long' ) },
						{ label: shell.state, node: cell( 'short' ) }
					],
					rows: [ {}, {}, {} ]
				} )
			} );
		}

		return ui.frame( {
			back: { href: ctx.routeUrl( 'dedicated' ), label: shell.dedicated_back, v2: true },
			title: row ? row.name : '',
			tabs:
				d && d.tabs && d.t
					? {
							label: d.t.dedSections,
							list: d.tabs.map( function ( x ) {
								return {
									slug: x.slug,
									title: x.title,
									href: ctx.routeUrl( 'dedicated/' + parts[ 1 ] + ( 'overview' === x.slug ? '' : '/' + x.slug ) )
								};
							} ),
							active: logic.tabOf( route ),
							onSelect: function ( to ) {
								ctx.navigate( 'dedicated/' + parts[ 1 ] + ( 'overview' === to ? '' : '/' + to ), true );
							}
					  }
					: 5,
			sections: [ null, null ]
		} );
	}

	ui.view( {
		segment: 'dedicated',
		names: [ 'dedicated', 'dedicated_server' ],
		// dedicated/<slug>/<tab> reads dedicated/<slug>: every tab is in that answer, so a tab switch is made from memory.
		dataRoute: logic.dataRoute,
		title: function ( body, words ) {
			return 'dedicated_server' === body.name ? body.data.name : words.dedicated;
		},
		render: function ( body, ctx, route ) {
			return 'dedicated_server' === body.name ? renderServer( body, ctx, logic.tabOf( route ) ) : renderList( body, ctx );
		},
		partial: partial,
		wait: function ( body ) {
			return logic.wait( body );
		},
		frame: frame
	} );

	window.bsV2Ded = {
		panes: panes,
		controls: controls,
		change: change,
		revealBlock: revealBlock,
		forget: function ( id ) {
			if ( shown.id === id ) {
				shown.rescue = '';
			}
		}
	};
} )();
