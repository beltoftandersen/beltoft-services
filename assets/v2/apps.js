/* The Apps area of the v2 dashboard: the list of apps (state, usage and an Open button) and one app's page (its state, usage or limit, what a
 * counted service adds, and Open). Drawn only with the components of ui.js. An app that runs in another plugin's own area of the dashboard
 * (OdooWoo) opens there; the other apps open through the open route, which makes the sign-in token when it is clicked.
 * ctx comes from app.js.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var S = window.bsV2Servers;
	var logic = window.bsV2AppsLogic;
	var h = ui.h;

	/* The Open button: a page inside the dashboard, another page in this window, or the app in a new window. */
	function openButton( ctx, open, tone, small ) {
		var target = logic.openTarget( open );

		if ( ! target ) {
			return null;
		}
		if ( target.route ) {
			return ui.button( {
				label: open.label,
				tone: tone,
				small: !! small,
				onClick: function () {
					ctx.navigate( target.route, true );
				}
			} );
		}

		if ( target.call ) {
			// The window opens first (a blocked pop-up would lose the link), the route answers with the nonce in a header, then the window goes
			// to the app. The nonce is never in an address.
			return ui.button( {
				label: open.label,
				tone: tone,
				small: !! small,
				onClick: function () {
					var win = window.open( '', '_blank' );

					if ( win ) {
						win.opener = null;
					}

					return window.beltoftApi.call( target.call, { holder: ctx.holder } ).then(
						function ( reply ) {
							if ( ! reply.ok || ! reply.data || ! reply.data.url || ! ui.leave( reply.data.url, win ) ) {
								if ( win ) {
									win.close();
								}
								ui.toast( ( reply.data && reply.data.message ) || ctx.shell.failed || '', 'error', ctx.shell.ok );
							}
						},
						function () {
							if ( win ) {
								win.close();
							}
						}
					);
				}
			} );
		}

		return ui.button( { label: open.label, tone: tone, small: !! small, href: target.href, external: !! target.external } );
	}

	// -- the list -------------------------------------------------------------------------------------------------

	function renderList( body, ctx ) {
		var rows = body.data.rows;
		var live = ( body.live && body.live.rows ) || {};
		var wrap = h( 'div', { class: 'v2-page' } );
		var shell = ctx.shell;

		wrap.appendChild(
			ui.pageHeader( {
				title: shell.apps,
				actions: ( rows.length ? body.data.buttons || [] : [] ).map( function ( b ) {
					return ui.button( { label: b.label, tone: 'primary', href: b.url } );
				} )
			} )
		);

		if ( ! rows.length ) {
			wrap.appendChild( ui.emptyOffer( shell.apps_none, ( body.data.buttons || [] )[ 0 ], ctx ) );

			return wrap;
		}

		wrap.appendChild(
			ui.table( {
				label: shell.apps,
				cls: 'v2-table--servers',
				columns: [
					{
						label: shell.apps_name,
						width: 'wide',
						node: function ( row ) {
							var to = logic.rowRoute( row, live[ row.id ] );

							return h( 'span', { class: 'v2-cell-name' }, [
								h( 'a', { href: to ? ctx.routeUrl( to ) : row.url, 'data-v2': to ? true : null }, [ row.name ] )
							] );
						}
					},
					{
						label: shell.state,
						node: function ( row ) {
							var l = live[ row.id ] || {};

							return h( 'span', { class: 'v2-cell-state' }, [ ui.status( l.tone, l.state || '' ) ] );
						}
					},
					{
						label: shell.apps_usage,
						node: function ( row ) {
							return h( 'span', { class: 'v2-muted' }, [ ( live[ row.id ] || {} ).details || '' ] );
						}
					},
					{
						label: '',
						node: function ( row ) {
							return openButton( ctx, ( live[ row.id ] || {} ).open, 'primary', true );
						}
					}
				],
				rows: rows
			} )
		);

		return wrap;
	}

	// -- one app --------------------------------------------------------------------------------------------------

	function header( body, ctx ) {
		var d = body.data;
		var head = ( body.live && body.live.head ) || {};
		var st = logic.headStatus( head );
		var wrap = h( 'div', { class: 'v2-server-head' }, [
			ui.pageHeader( {
				back: { href: ctx.routeUrl( 'apps' ), label: ctx.shell.apps_back, v2: true },
				title: d.name,
				status: ui.status( st.tone, st.text ),
				actions: [ openButton( ctx, ( body.live && body.live.open ) || null, 'primary' ) ].filter( Boolean )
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

	/* What a counted service adds: its facts and the table of billed orders. */
	function extraBlock( t, extra ) {
		var kids = [ ui.facts( extra.rows, t ) ];

		if ( extra.orders.length ) {
			kids.push(
				ui.group( t.appsOrders, [
					ui.table( {
						label: t.appsOrders,
						columns: [
							{
								label: t.appsOrder,
								node: function ( o ) {
									return o.number;
								}
							},
							{
								label: t.appsDate,
								node: function ( o ) {
									return o.date;
								}
							},
							{
								label: t.appsOdoo,
								node: function ( o ) {
									return o.odoo;
								}
							},
							{
								label: t.appsCounted,
								node: function ( o ) {
									return o.state;
								}
							}
						],
						rows: extra.orders
					} )
				] )
			);
		}

		return kids;
	}

	function renderPage( body, ctx ) {
		var d = body.data;
		var live = body.live || {};
		var wrap = h( 'div', { class: 'v2-page v2-server' } );
		var kids = [];

		wrap.appendChild( header( body, ctx ) );
		if ( live.fact ) {
			kids.push( ui.facts( [ { label: live.fact.label, value: live.fact.value } ], d.t ) );
		}
		if ( live.extra ) {
			kids = kids.concat( extraBlock( d.t, live.extra ) );
		}
		wrap.appendChild( h( 'div', { class: 'v2-pane' }, [ ui.section( live.extra ? d.t.appsDetails : null, kids ) ] ) );

		return wrap;
	}

	/* The page while it is read: the list with its heading and columns, an app with the back link and its name from the list. */
	function frame( route, ctx, known, on ) {
		var parts = route.split( '/' );
		var shell = ctx.shell;
		var row = logic.rowOf( on, parts.slice( 0, 2 ).join( '/' ) );

		function cell( size ) {
			return function () {
				return ui.bar( size );
			};
		}

		if ( parts.length < 2 ) {
			return ui.frame( {
				title: shell.apps,
				body: ui.table( {
					label: shell.apps,
					cls: 'v2-table--servers',
					columns: [
						{ label: shell.apps_name, width: 'wide', node: cell( 'long' ) },
						{ label: shell.state, node: cell( 'short' ) },
						{ label: shell.apps_usage, node: cell( 'mid' ) }
					],
					rows: [ {}, {}, {} ]
				} )
			} );
		}

		return ui.frame( {
			back: { href: ctx.routeUrl( 'apps' ), label: shell.apps_back, v2: true },
			title: row ? row.name : '',
			sections: [ null ]
		} );
	}

	ui.view( {
		segment: 'apps',
		names: [ 'apps_list', 'apps_page' ],
		dataRoute: logic.dataRoute,
		title: function ( body, words ) {
			return 'apps_page' === body.name ? body.data.name : words.apps;
		},
		render: function ( body, ctx ) {
			return 'apps_page' === body.name ? renderPage( body, ctx ) : renderList( body, ctx );
		},
		wait: function ( body ) {
			return logic.wait( body );
		},
		frame: frame
	} );

	// The apps rows of the overview: the same table as the list.
	ui.part( 'overview.apps', function ( rows, live, ctx ) {
		return renderList( { data: { rows: rows, buttons: [] }, live: { rows: live } }, ctx ).querySelector( '.v2-table' );
	} );
} )();
