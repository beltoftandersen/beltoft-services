/* The backup storage area of the v2 dashboard: the list, one box's header, and what every tab of a box shares (the password that was
 * shown, the reveal). The tabs are in storage-tabs.js and register in window.bsV2Storage.panes. Drawn only with the components of ui.js; an
 * action is run by the shared S.act() of servers.js, which posts to the classic route (the emailed code for a password or a restore is asked
 * for by S.act()).
 *
 * Data: the box from the dashboard's data call (static part, cached per customer, with every tab's pane) and its live part (the state, the
 * usage, the access switches, the snapshots, the running task). ctx comes from app.js.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var S = window.bsV2Servers;
	var logic = window.bsV2StorageLogic;
	var h = ui.h;
	var panes = {};
	/* The password the customer has asked for and has on screen: kept in memory only, for this box, and gone with the page. */
	var shown = { id: 0, password: '' };

	function password( id ) {
		return shown.id === id ? shown.password : '';
	}

	/* The reveal: asks for the emailed code, then the route for the password once, and puts the password on its own line. */
	function reveal( ctx, d, out ) {
		var t = d.t;
		var toast = ui.toast( t.revealStart, 'busy', t.ok );

		return window.beltoftApi.stepUp( 'storage_password', { holder: ctx.holder } ).then( function ( code ) {
			if ( ! code ) {
				toast.close();

				return undefined;
			}

			return S.call( ctx, d.id + '/storage-password', 'POST', { step_code: code } ).then( function ( reply ) {
				if ( ! reply.ok || ! reply.data || 'string' !== typeof reply.data.password ) {
					toast.fail( S.problem( d, reply ) );

					return undefined;
				}
				shown = { id: d.id, password: reply.data.password };
				toast.done( t.storagePasswordNote );
				put( d, out );

				return undefined;
			} );
		} );
	}

	/* The password on screen: a line to copy and what it is. The node is held, so a read of the box in the background leaves it alone. */
	function put( d, out ) {
		ui.clear( out );
		out.setAttribute( 'data-v2-hold', '' );
		out.appendChild( h( 'p', {}, [ d.t.storagePassword ] ) );
		out.appendChild( ui.copyable( shown.password, d.t ) );
		out.appendChild( S.lines( d.t.storagePasswordNote ) );
	}

	/* The password block: the two buttons, the note about the code, and the password when it was shown. */
	function passwordBlock( ctx, d ) {
		var t = d.t;
		var out = h( 'div', { class: 'v2-reveal' } );

		if ( password( d.id ) ) {
			put( d, out );
		}

		return [
			h( 'p', { class: 'v2-actions' }, [
				ui.button( {
					label: t.storageShow,
					tone: 'primary',
					onClick: function () {
						return reveal( ctx, d, out );
					}
				} ),
				ui.dangerButton( {
					label: t.storageChange,
					tone: 'secondary',
					confirmTone: 'primary',
					confirmLabel: t.storageChange,
					text: t.storageResetAsk,
					t: t,
					onConfirm: function () {
						return S.act(
							ctx,
							d,
							'',
							{},
							{
								path: d.id + '/storage-password-reset',
								body: {},
								step: 'storage_password',
								start: t.resetStart,
								done: t.resetDone
							}
						);
					}
				} )
			] ),
			out,
			S.lines( t.storageCodeNote )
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
				title: shell.storage,
				actions: ( rows.length ? body.data.buttons || [] : [] ).map( function ( b ) {
					return ui.button( { label: b.label, tone: 'primary', href: b.url } );
				} )
			} )
		);

		if ( ! rows.length ) {
			wrap.appendChild( ui.emptyOffer( shell.storage_none, ( body.data.buttons || [] )[ 0 ], ctx ) );

			return wrap;
		}

		wrap.appendChild(
			ui.table( {
				label: shell.storage,
				cls: 'v2-table--servers',
				columns: [
					{
						label: shell.storage_box,
						width: 'wide',
						node: function ( row ) {
							var l = live[ row.id ] || {};

							return h( 'span', { class: 'v2-cell-name' }, [
								h( 'span', { class: 'v2-cell-line' }, [
									h( 'a', { href: row.route ? ctx.routeUrl( row.route ) : row.url, 'data-v2': row.route ? true : null }, [
										row.name
									] ),
									h( 'span', { class: 'v2-cell-state' }, [ ui.status( l.tone, l.state || '' ) ] )
								] ),
								l.details ? h( 'span', {}, [ l.details ] ) : null
							] );
						}
					},
					{
						label: shell.storage_size,
						align: 'end',
						node: function () {
							return h( 'span', { class: 'v2-cell-figure' }, [ h( 'span', { class: 'v2-chevron', 'aria-hidden': 'true' } ) ] );
						}
					}
				],
				rows: rows
			} )
		);

		return wrap;
	}

	// -- one box --------------------------------------------------------------------------------------------------

	function header( body, ctx ) {
		var d = body.data;
		var head = ( body.live && body.live.head ) || {};
		var st = logic.headStatus( head );
		var wrap = h( 'div', { class: 'v2-server-head' }, [
			ui.pageHeader( {
				back: { href: ctx.routeUrl( 'storage' ), label: ctx.shell.storage_back, v2: true },
				title: d.name,
				status: ui.status( st.tone, st.text ),
				meta: [ d.kind, d.renews ]
			} )
		] );

		if ( head.group && 'ready' !== head.group && head.message ) {
			wrap.appendChild( ui.notice( 'failed' === head.group ? 'error' : 'info', head.message ) );
		}
		if ( head.progress && ( head.progress.text || head.progress.steps.length ) ) {
			wrap.appendChild( S.progress( head.progress ) );
		}

		return wrap;
	}

	function renderBox( body, ctx, tab ) {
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

		// A password shown for another box is not this one's: it goes when a different box is opened.
		if ( shown.id && shown.id !== d.id ) {
			shown = { id: 0, password: '' };
		}

		wrap.appendChild( header( body, ctx ) );
		wrap.appendChild(
			ui.tabBar(
				d.t.storageSections,
				d.tabs.map( function ( x ) {
					return {
						slug: x.slug,
						title: x.title,
						href: ctx.routeUrl( 'storage/' + slug + ( 'overview' === x.slug ? '' : '/' + x.slug ) )
					};
				} ),
				active,
				function ( to ) {
					ctx.navigate( 'storage/' + slug + ( 'overview' === to ? '' : '/' + to ), true );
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

		// While a task runs on the box no other action can start (the route would refuse it): the buttons say so, as the classic page's lock does.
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

	/* A pane the customer is in the middle of (a password on screen) is left as it is when the box is read again: only the head is drawn anew. */
	function partial( body, ctx, view ) {
		var held = 'storage_box' === body.name ? view.querySelector( '[data-v2-hold]' ) : null;
		var head = held ? view.querySelector( '.v2-server-head' ) : null;

		if ( ! head ) {
			return false;
		}
		head.parentNode.replaceChild( header( body, ctx ), head );

		return true;
	}

	/* The page while it is read: the list with its heading and columns, a box with the back link and the tabs of the last one seen. */
	function frame( route, ctx, known, on ) {
		var parts = route.split( '/' );
		var shell = ctx.shell;
		var d = known( 'storage_box' );
		var row = logic.rowOf( on, parts.slice( 0, 2 ).join( '/' ) );

		function cell( size ) {
			return function () {
				return ui.bar( size );
			};
		}

		if ( parts.length < 2 ) {
			return ui.frame( {
				title: shell.storage,
				body: ui.table( {
					label: shell.storage,
					cls: 'v2-table--servers',
					columns: [
						{ label: shell.storage_box, width: 'wide', node: cell( 'long' ) },
						{ label: shell.storage_size, align: 'end', node: cell( 'short' ) }
					],
					rows: [ {}, {}, {} ]
				} )
			} );
		}

		return ui.frame( {
			back: { href: ctx.routeUrl( 'storage' ), label: shell.storage_back, v2: true },
			title: row ? row.name : '',
			tabs:
				d && d.tabs && d.t
					? {
							label: d.t.storageSections,
							list: d.tabs.map( function ( x ) {
								return {
									slug: x.slug,
									title: x.title,
									href: ctx.routeUrl( 'storage/' + parts[ 1 ] + ( 'overview' === x.slug ? '' : '/' + x.slug ) )
								};
							} ),
							active: logic.tabOf( route ),
							onSelect: function ( to ) {
								ctx.navigate( 'storage/' + parts[ 1 ] + ( 'overview' === to ? '' : '/' + to ), true );
							}
					  }
					: 4,
			sections: [ null, null ]
		} );
	}

	ui.view( {
		segment: 'storage',
		names: [ 'storage', 'storage_box' ],
		// storage/<slug>/<tab> reads storage/<slug>: every tab is in that answer, so a tab switch is made from memory.
		dataRoute: logic.dataRoute,
		title: function ( body, words ) {
			return 'storage_box' === body.name ? body.data.name : words.storage;
		},
		render: function ( body, ctx, route ) {
			return 'storage_box' === body.name ? renderBox( body, ctx, logic.tabOf( route ) ) : renderList( body, ctx );
		},
		partial: partial,
		wait: function ( body ) {
			return logic.wait( body );
		},
		frame: frame
	} );

	window.bsV2Storage = {
		panes: panes,
		passwordBlock: passwordBlock
	};
} )();
