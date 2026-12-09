/* The Server licences area of the v2 dashboard: the list, and one licence's page (what it is, the key and how to use it, the server address
 * and the form that changes it). Drawn only with the components of ui.js; the address change goes to the classic route through S.act().
 *
 * The licence key is in the live part of the answer only (read on every request, never cached): the page shows it the way the classic page
 * does, in a read-only box with a Copy button, and keeps no copy of it. ctx comes from app.js.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var S = window.bsV2Servers;
	var logic = window.bsV2LicencesLogic;
	var h = ui.h;

	// -- the list -------------------------------------------------------------------------------------------------

	function renderList( body, ctx ) {
		var rows = body.data.rows;
		var live = ( body.live && body.live.rows ) || {};
		var wrap = h( 'div', { class: 'v2-page' } );
		var shell = ctx.shell;

		wrap.appendChild(
			ui.pageHeader( {
				title: shell.licences,
				actions: ( rows.length ? body.data.buttons || [] : [] ).map( function ( b ) {
					return ui.button( { label: b.label, tone: 'primary', href: b.url } );
				} )
			} )
		);

		if ( ! rows.length ) {
			wrap.appendChild( ui.emptyOffer( shell.licences_none, ( body.data.buttons || [] )[ 0 ], ctx ) );

			return wrap;
		}

		wrap.appendChild(
			ui.table( {
				label: shell.licences,
				cls: 'v2-table--servers',
				columns: [
					{
						label: shell.licences_name,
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
						label: shell.licences_address,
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

	// -- one licence ----------------------------------------------------------------------------------------------

	function header( body, ctx ) {
		var d = body.data;
		var head = ( body.live && body.live.head ) || {};
		var st = logic.headStatus( head );
		var wrap = h( 'div', { class: 'v2-server-head' }, [
			ui.pageHeader( {
				back: { href: ctx.routeUrl( 'licences' ), label: ctx.shell.licences_back, v2: true },
				title: d.name,
				status: ui.status( st.tone, st.text ),
				meta: [ d.label ]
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

	/* The key: how it is used, the key in a read-only box and Copy. The text is put in as text and kept nowhere else. */
	function keyBlock( d, key ) {
		var t = d.t;
		var box = ui.field( { kind: 'textarea', label: t.licKey, name: 'key', rows: 3, value: key.text, spellcheck: false } );
		var copy = ui.button( {
			label: t.copy,
			tone: 'secondary',
			small: true,
			onClick: function ( btn ) {
				if ( window.beltoftApi ) {
					window.beltoftApi.copy( key.text, btn );
				}
			}
		} );

		box.input.readOnly = true;
		box.input.addEventListener( 'click', function () {
			box.input.select();
		} );

		return ui.section( t.licKey, [ h( 'p', {}, [ key.how ] ), box.node, h( 'p', {}, [ copy ] ), S.lines( t.licWorks ) ] );
	}

	/* The server address: a button that opens the form (a server of the customer's own, or another address). */
	function moveBlock( ctx, d, move ) {
		var t = d.t;
		var kids = [];

		if ( move.limited ) {
			return ui.section( t.licMove, [ h( 'p', {}, [ move.limited ] ) ] );
		}

		kids.push( h( 'p', {}, [ move.intro ] ) );
		if ( move.moves ) {
			kids.push( h( 'p', {}, [ move.moves ] ) );
		}

		function openForm( opener ) {
			var own = move.own.length
				? ui.field( {
						kind: 'select',
						label: t.licServer,
						name: 'source',
						value: move.own[ 0 ].value,
						options: logic.sources( move, t.licOther )
				  } )
				: null;
			var ip = ui.field( { label: t.licNewIp, name: 'ip', maxlength: 15, placeholder: '203.0.113.10', spellcheck: false } );

			function sync() {
				ip.node.hidden = own ? ! logic.needsAddress( own.input.value ) : false;
			}

			if ( own ) {
				own.input.addEventListener( 'change', sync );
			}
			sync();

			ui.modal( {
				title: t.licMove,
				body: h( 'div', {}, [ own ? own.node : null, ip.node ] ),
				submit: t.licChange,
				cancel: t.cancel,
				returnFocus: opener,
				onSubmit: function ( close ) {
					var source = own ? own.input.value : 'other';
					var bad = logic.problem( source, ip.input.value );

					if ( bad ) {
						ip.error( t[ bad ] );

						return undefined;
					}
					ip.error( '' );

					return S.act( ctx, d, 'change_address', logic.moveArgs( source, ip.input.value ), {
						start: t.licMoving,
						close: close,
						jobWords: true
					} );
				}
			} );
		}

		kids.push(
			h( 'p', {}, [
				ui.button( {
					label: t.licChange,
					tone: 'primary',
					onClick: function ( btn ) {
						openForm( btn );
					}
				} )
			] )
		);

		return ui.section( t.licMove, kids );
	}

	function renderPage( body, ctx ) {
		var d = body.data;
		var live = body.live || {};
		var t = d.t;
		var wrap = h( 'div', { class: 'v2-page v2-server' } );
		var pane = h( 'div', { class: 'v2-pane' } );

		wrap.appendChild( header( body, ctx ) );
		var facts = ui.facts( live.facts || [], t );

		facts.classList.add( 'v2-facts--rows' );
		pane.appendChild( ui.section( t.licDetails, [ facts ] ) );
		if ( 'ended' === live.phase ) {
			pane.appendChild( ui.notice( 'info', t.licEnded ) );
		} else if ( 'preparing' === live.phase ) {
			pane.appendChild( ui.notice( 'info', t.licPreparing ) );
		} else if ( live.key ) {
			pane.appendChild( keyBlock( d, live.key ) );
			if ( live.move ) {
				pane.appendChild( moveBlock( ctx, d, live.move ) );
			}
		}

		// While the address is being changed no other change can start: the buttons say so.
		if ( live.head && live.head.progress && 'failed' !== live.head.progress.phase ) {
			pane.querySelectorAll( 'button.v2-btn' ).forEach( function ( b ) {
				if ( ! b.hasAttribute( 'data-copy' ) ) {
					b.disabled = true;
					b.setAttribute( 'data-v2-locked', '' );
				}
			} );
		}

		wrap.appendChild( pane );

		return wrap;
	}

	/* The page while it is read: the list with its heading and columns, a licence with the back link and its name from the list. */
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
				title: shell.licences,
				body: ui.table( {
					label: shell.licences,
					cls: 'v2-table--servers',
					columns: [
						{ label: shell.licences_name, width: 'wide', node: cell( 'long' ) },
						{ label: shell.licences_address, align: 'end', node: cell( 'short' ) }
					],
					rows: [ {}, {}, {} ]
				} )
			} );
		}

		return ui.frame( {
			back: { href: ctx.routeUrl( 'licences' ), label: shell.licences_back, v2: true },
			title: row ? row.name : '',
			sections: [ null, null ]
		} );
	}

	ui.view( {
		segment: 'licences',
		names: [ 'licences_list', 'licences_page' ],
		// The licence key is in the page's live answer: that answer stays in memory and is never put into the session storage.
		noStore: [ 'licences_page' ],
		dataRoute: logic.dataRoute,
		title: function ( body, words ) {
			return 'licences_page' === body.name ? body.data.name : words.licences;
		},
		render: function ( body, ctx ) {
			return 'licences_page' === body.name ? renderPage( body, ctx ) : renderList( body, ctx );
		},
		wait: function ( body ) {
			return logic.wait( body );
		},
		frame: frame
	} );
} )();
