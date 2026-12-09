/* The Databases area of the v2 dashboard: the list, one database's header and its Overview tab, and what every tab of a database shares (the
 * password that was shown, the reveal). The other tabs are in db-tabs.js and register in window.bsV2Db.panes. Drawn only with the components
 * of ui.js; an action is run by the shared S.act() of servers.js, which posts to the classic route.
 *
 * Data: the database view from the dashboard's data call (static part, cached per customer, with every tab's pane) and its live part (the
 * state, the power buttons, what the power allows, the visitor's address). ctx comes from app.js.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var S = window.bsV2Servers;
	var logic = window.bsV2DbLogic;
	var h = ui.h;
	var fill = S.fill;
	var panes = {};
	/* The password the customer has asked for and has on screen: kept in memory only, for this database, and gone with the page. */
	var shown = { id: 0, password: '' };

	function password( id ) {
		return shown.id === id ? shown.password : '';
	}

	/* A connection line with a copy button; the word PASSWORD in it is replaced once the password was shown. */
	function conn( raw, t, id ) {
		var box = h( 'div', { 'data-v2-conn': true } );
		box.paint = function () {
			ui.clear( box );
			box.appendChild( ui.copyable( logic.withPassword( raw, password( id ) ), t ) );
		};
		box.paint();
		return box;
	}

	function repaint() {
		document.querySelectorAll( '[data-v2-conn]' ).forEach( function ( node ) {
			if ( node.paint ) {
				node.paint();
			}
		} );
	}

	/* The reveal: a button that asks the route for the password once, and the password on its own line when it came. Gives the nodes to
	 * put in a section (none when there is nothing to show). */
	function reveal( ctx, d, live ) {
		var t = d.t;
		var out = h( 'div', { class: 'v2-reveal' } );
		var show;

		function put( word ) {
			ui.clear( out );
			out.appendChild( ui.copyable( word, t ) );
			out.appendChild( h( 'p', { class: 'v2-muted' }, [ t.passwordAlso ] ) );
			out.setAttribute( 'data-v2-hold', '' );
		}

		if ( password( d.id ) ) {
			put( password( d.id ) );

			return [ out, S.lines( t.passwordOnce ) ];
		}
		if ( ! ( live.flags && live.flags.can_reveal ) ) {
			return [];
		}

		show = ui.button( {
			label: t.showPasswordOnce,
			tone: 'primary',
			onClick: function () {
				var toast = ui.toast( t.revealStart, 'busy', t.ok );

				return S.call( ctx, d.id + '/db-reveal', 'POST', {} ).then( function ( reply ) {
					if ( ! reply.ok || 'string' !== typeof reply.data.password ) {
						toast.fail( 409 === reply.status ? t.gone : S.problem( d, reply ) );
						if ( 409 === reply.status ) {
							show.hidden = true;
						}

						return;
					}
					shown = { id: d.id, password: reply.data.password };
					toast.done( t.revealDone );
					put( shown.password );
					show.hidden = true;
					repaint();
				} );
			}
		} );

		return [ h( 'p', {}, [ show ] ), out, S.lines( t.passwordOnce ) ];
	}

	// -- the list -------------------------------------------------------------------------------------------------

	function renderList( body, ctx ) {
		var rows = body.data.rows;
		var live = ( body.live && body.live.rows ) || {};
		var wrap = h( 'div', { class: 'v2-page' } );
		var shell = ctx.shell;

		wrap.appendChild(
			ui.pageHeader( {
				title: shell.databases,
				actions: ( rows.length ? body.data.buttons || [] : [] ).map( function ( b ) {
					var btn = ui.button( { label: b.label, tone: 'primary', href: b.route ? ctx.routeUrl( b.route ) : b.url } );

					// The New database page is inside the dashboard.
					if ( b.route ) {
						btn.setAttribute( 'data-v2', 'true' );
					}

					return btn;
				} )
			} )
		);

		if ( ! rows.length ) {
			wrap.appendChild( ui.emptyOffer( shell.databases_none, ( body.data.buttons || [] )[ 0 ], ctx ) );

			return wrap;
		}

		wrap.appendChild(
			ui.table( {
				label: shell.databases,
				cls: 'v2-table--servers',
				columns: [
					{
						label: shell.database,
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
							var st = logic.rowStatus( live[ row.id ], {
								running: shell.db_running,
								stopped: shell.db_stopped,
								busy: shell.db_busy
							} );

							return h( 'span', { class: 'v2-cell-state' }, [ ui.status( st.tone, st.text ) ] );
						}
					},
					{
						label: shell.db_address,
						node: function ( row ) {
							return h( 'span', { class: 'v2-muted' }, [ row.extra || '' ] );
						}
					}
				],
				rows: rows
			} )
		);

		return wrap;
	}

	// -- one database ---------------------------------------------------------------------------------------------

	function powerButton( ctx, d, name ) {
		var t = d.t;

		if ( 'start' === name ) {
			return ui.button( {
				label: t.start,
				tone: 'secondary',
				onClick: function () {
					return S.act( ctx, d, 'start', {}, { start: t.dbStartStart } );
				}
			} );
		}

		return ui.dangerButton( {
			label: t.shutdown,
			tone: 'secondary',
			confirmTone: 'primary',
			confirmLabel: t.shutdown,
			text: t.dbShutdownText,
			t: t,
			onConfirm: function () {
				return S.act( ctx, d, 'shutdown', {}, { start: t.dbShutdownStart } );
			}
		} );
	}

	function header( body, ctx ) {
		var d = body.data;
		var live = body.live || {};
		var head = live.head || {};
		var t = d.t;
		var st = logic.headStatus( head, { running: t.running, stopped: t.stopped, busy: t.busy } );
		var node = ui.pageHeader( {
			back: { href: ctx.routeUrl( 'databases' ), label: ctx.shell.databases_back, v2: true },
			title: d.name,
			status: ui.status( st.tone, st.text ),
			meta: [ d.engine ],
			actions: ( head.actions || [] ).map( function ( name ) {
				return powerButton( ctx, d, name );
			} )
		} );
		var wrap = h( 'div', { class: 'v2-server-head' }, [ node ] );

		node.classList.add( 'is-stacked' );
		if ( head.group && 'ready' !== head.group && head.message ) {
			wrap.appendChild( ui.notice( 'failed' === head.group ? 'error' : 'info', head.message ) );
		}
		if ( head.progress && ( head.progress.text || head.progress.steps.length ) ) {
			wrap.appendChild( S.progress( head.progress ) );
		}
		if ( head.billing ) {
			wrap.appendChild( h( 'p', { class: 'v2-muted' }, [ head.billing ] ) );
		}

		return wrap;
	}

	function renderDatabase( body, ctx, tab ) {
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

		// A password shown for another database is not this one's: it goes when a different database is opened.
		if ( shown.id && shown.id !== d.id ) {
			shown = { id: 0, password: '' };
		}

		wrap.appendChild( header( body, ctx ) );
		wrap.appendChild(
			ui.tabBar(
				d.t.dbSections,
				d.tabs.map( function ( x ) {
					return {
						slug: x.slug,
						title: x.title,
						href: ctx.routeUrl( 'databases/' + slug + ( 'overview' === x.slug ? '' : '/' + x.slug ) )
					};
				} ),
				active,
				function ( to ) {
					ctx.navigate( 'databases/' + slug + ( 'overview' === to ? '' : '/' + to ), true );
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

		// While a job runs on the database no other action can start (the route would refuse it): the buttons say so, as the classic page's lock does.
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
		if ( del.billing ) {
			kids.push( h( 'p', { class: 'v2-muted' }, [ del.billing ] ) );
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
											ctx.navigate( 'databases', true );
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

	function storage( ctx, d, s ) {
		var t = d.t;
		var kids = [ h( 'p', {}, [ s.text ] ) ];
		var mode = logic.storageMode( s );

		if ( 'growing' === mode ) {
			kids.push( h( 'p', {}, [ t.storageGrowing ] ) );
		} else if ( 'options' === mode ) {
			kids.push( S.lines( t.storageMore ) );
			s.options.forEach( function ( o ) {
				kids.push(
					h( 'p', { class: 'v2-actions' }, [
						ui.button( { label: o.label, tone: 'secondary', href: o.url } ),
						o.price ? h( 'span', { class: 'v2-muted' }, [ fill( t.price, o.price ) ] ) : null
					] )
				);
			} );
		} else if ( 'full' === mode ) {
			kids.push( h( 'p', {}, [ t.storageFull ] ) );
		}

		return ui.section( t.dbStorage, kids );
	}

	function policy( ctx, d, p, live ) {
		var t = d.t;
		var flags = live.flags || {};
		var mode = logic.policyMode( p, flags );
		var kids = [];
		var pick;

		if ( p.old_text ) {
			kids.push( h( 'p', {}, [ p.old_text ] ) );
		}
		if ( 'form' === mode ) {
			pick = ui.field( {
				kind: 'select',
				label: t.dbSetting,
				name: 'policy',
				value: p.current,
				options: p.choices.map( function ( c ) {
					return { value: c.value, label: c.label + ' (' + c.value + ')' };
				} )
			} );
			kids.push(
				pick.node,
				h( 'p', {}, [
					ui.button( {
						label: t.save,
						tone: 'primary',
						onClick: function () {
							return S.act( ctx, d, 'db_set_policy', { policy: pick.input.value }, { start: t.dbPolicyStart } );
						}
					} )
				] ),
				h(
					'ul',
					{ class: 'v2-list' },
					p.choices.map( function ( c ) {
						return h( 'li', {}, [ h( 'strong', {}, [ h( 'code', {}, [ c.value ] ) ] ), ' ' + c.note ] );
					} )
				)
			);
		} else if ( 'stopped' === mode ) {
			kids.push( h( 'p', {}, [ fill( t.dbCurrent, p.current ) + ' ' + t.startFirst ] ) );
		} else {
			kids.push( h( 'p', {}, [ 'working' === mode ? t.dbChangeApplying : fill( t.dbCurrent, p.current ) ] ) );
		}

		return ui.section( t.dbMemoryFull, kids, t.dbMemoryText );
	}

	panes.overview = function ( p, d, live, ctx ) {
		var t = d.t;
		var head = live.head || {};
		var ready = 'ready' === p.kind;
		var wrap = h( 'div', { class: 'v2-overview' } );
		var rows = [];
		var kids = [];
		var key = logic.waitKey( p.kind );
		var word = {
			ready: t.statusReady,
			building: t.statusBuilding,
			paused: t.statusPaused,
			restoring: t.statusRestoring,
			failed: t.statusFailed
		};

		rows.push( { label: t.status, value: logic.statusRow( head, ready, { busy: t.busy, stopped: t.stopped }, word[ p.kind ] ) } );
		rows.push( { label: t.dbEngine, value: p.engine }, { label: t.size, value: p.size } );
		if ( p.backups ) {
			rows.push( { label: t.backups, value: p.backups.text }, { label: t.dbLastBackup, value: p.backups.last_ok || t.dbNoneYet } );
		}
		if ( head.show_power ) {
			rows.push( {
				label: t.dbPower,
				value: logic.headStatus( head, { running: t.running, stopped: t.stopped, busy: t.busy } ).text
			} );
		}
		if ( ready ) {
			rows.push( { label: t.dbHost, copy: p.host }, { label: t.port, copy: String( p.port ) } );
			if ( p.database ) {
				rows.push( { label: t.dbName, copy: p.database } );
			}
			rows.push( { label: t.dbUser, copy: p.user } );
		}

		kids.push( ui.facts( rows, t ) );
		if ( p.limits ) {
			kids.push( h( 'p', { class: 'v2-muted' }, [ p.limits ] ) );
		}
		if ( live.cost ) {
			kids.push( h( 'p', { class: 'v2-muted' }, [ live.cost ] ) );
		}
		wrap.appendChild( ui.section( null, kids ) );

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
		if ( ready && p.storage ) {
			wrap.appendChild( storage( ctx, d, p.storage ) );
		}

		if ( key ) {
			wrap.appendChild( h( 'p', {}, [ t[ key ] ] ) );
		} else {
			kids = [];
			if ( ( live.flags || {} ).stopped ) {
				kids.push( ui.notice( 'info', t.dbStoppedNotice ) );
			}
			kids.push( S.lines( t.privateReach ) );
			p.connections.forEach( function ( c ) {
				kids.push( h( 'p', {}, [ c.label ] ), conn( c.value, t, d.id ) );
			} );
			if ( p.connection_note ) {
				kids.push( S.lines( p.connection_note ) );
			}
			if ( p.public.length ) {
				kids.push( S.lines( t.publicReach ) );
				p.public.forEach( function ( c ) {
					kids.push( conn( c.value, t, d.id ) );
				} );
			}
			kids = kids.concat( reveal( ctx, d, live ) );
			wrap.appendChild( ui.section( t.dbConnection, kids ) );

			kids = [];
			if ( p.ca_hint ) {
				kids.push( S.lines( p.ca_hint ) );
			}
			if ( p.has_ca ) {
				kids.push(
					h( 'p', {}, [
						ui.button( {
							label: t.downloadCa,
							tone: 'primary',
							onClick: function () {
								return download( ctx, d );
							}
						} )
					] )
				);
			}
			if ( p.fingerprint ) {
				kids.push( h( 'p', {}, [ t.dbFingerprint ] ), ui.copyable( p.fingerprint, t ) );
			}
			if ( kids.length ) {
				wrap.appendChild( ui.section( t.dbCertificate, kids ) );
			}
		}

		if ( ready && p.policy ) {
			wrap.appendChild( policy( ctx, d, p.policy, live ) );
		}
		if ( p.delete ) {
			wrap.appendChild( deleteBlock( ctx, d, p.delete, live.blocker ) );
		}

		return wrap;
	};

	// -- the view -------------------------------------------------------------------------------------------------

	/* A pane the customer is in the middle of (a password on screen, an address typed in) is left as it is when the database is read again:
	 * only the head (name, state, power buttons, progress) is drawn anew. */
	function partial( body, ctx, view ) {
		// The New database form is never drawn anew under the customer (the page is read again behind it): what is chosen stays chosen.
		if ( 'database_new' === body.name && view.querySelector( '[data-v2-new]' ) ) {
			return true;
		}
		var held = 'database' === body.name ? view.querySelector( '[data-v2-hold]' ) : null;
		var head = held ? view.querySelector( '.v2-server-head' ) : null;

		if ( ! head ) {
			return false;
		}
		head.parentNode.replaceChild( header( body, ctx ), head );

		return true;
	}

	/* The page while it is read: the list with its heading and columns, a database with the back link and the tabs of the last one seen. */
	function frame( route, ctx, known, on ) {
		var parts = route.split( '/' );
		var shell = ctx.shell;
		var d = known( 'database' );
		var row = logic.rowOf( on, parts.slice( 0, 2 ).join( '/' ) );

		if ( 'new' === parts[ 1 ] && 2 === parts.length ) {
			return ui.parts[ 'databases.new.frame' ]( route, ctx );
		}

		function cell( size ) {
			return function () {
				return ui.bar( size );
			};
		}

		if ( parts.length < 2 ) {
			return ui.frame( {
				title: shell.databases,
				body: ui.table( {
					label: shell.databases,
					cls: 'v2-table--servers',
					columns: [
						{ label: shell.database, width: 'wide', node: cell( 'long' ) },
						{ label: shell.state, node: cell( 'short' ) },
						{ label: shell.db_address, node: cell( 'mid' ) }
					],
					rows: [ {}, {}, {} ]
				} )
			} );
		}

		return ui.frame( {
			back: { href: ctx.routeUrl( 'databases' ), label: shell.databases_back, v2: true },
			title: row ? row.name : '',
			tabs:
				d && d.tabs && d.t
					? {
							label: d.t.dbSections,
							list: d.tabs.map( function ( x ) {
								return {
									slug: x.slug,
									title: x.title,
									href: ctx.routeUrl( 'databases/' + parts[ 1 ] + ( 'overview' === x.slug ? '' : '/' + x.slug ) )
								};
							} ),
							active: logic.tabOf( route ),
							onSelect: function ( to ) {
								ctx.navigate( 'databases/' + parts[ 1 ] + ( 'overview' === to ? '' : '/' + to ), true );
							}
					  }
					: 4,
			sections: [ null, null ]
		} );
	}

	ui.view( {
		segment: 'databases',
		names: [ 'databases', 'database', 'database_new' ],
		// The New database page is drawn by its own script (database-new.js) and is never kept in the browser: it holds the customer's choices.
		noStore: [ 'database_new' ],
		// databases/<slug>/<tab> reads databases/<slug>: every tab is in that answer, so a tab switch is made from memory.
		dataRoute: logic.dataRoute,
		title: function ( body, words ) {
			return 'database' === body.name ? body.data.name : 'database_new' === body.name ? words.new_database : words.databases;
		},
		render: function ( body, ctx, route ) {
			if ( 'database_new' === body.name ) {
				return ui.parts[ 'databases.new' ]( body, ctx );
			}
			return 'database' === body.name ? renderDatabase( body, ctx, logic.tabOf( route ) ) : renderList( body, ctx );
		},
		partial: partial,
		wait: function ( body ) {
			return logic.wait( body );
		},
		frame: frame
	} );

	// The database rows of the overview: the same table as the list.
	ui.part( 'overview.databases', function ( rows, live, ctx ) {
		return renderList( { data: { rows: rows, buttons: [] }, live: { rows: live } }, ctx ).querySelector( '.v2-table' );
	} );

	/* The certificate is read by the route with the REST nonce in a header (never in an address) and saved by the page as a file. */
	function download( ctx, d ) {
		var t = d.t;

		if ( ! ctx.holder.root ) {
			return Promise.resolve();
		}

		return window
			.fetch( ctx.holder.root + d.id + '/db-ca', {
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': ctx.holder.nonce }
			} )
			.then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( 'ca' );
				}

				return response.text();
			} )
			.then( function ( pem ) {
				var link = document.createElement( 'a' );

				link.href = window.URL.createObjectURL( new window.Blob( [ pem ], { type: 'application/x-pem-file' } ) );
				link.download = 'ca.crt';
				document.body.appendChild( link );
				link.click();
				document.body.removeChild( link );
				window.setTimeout( function () {
					window.URL.revokeObjectURL( link.href );
				}, 1000 );
			} )
			.catch( function () {
				ui.toast( t.failed || '', 'error', t.ok );
			} );
	}

	window.bsV2Db = {
		panes: panes,
		conn: conn,
		reveal: reveal,
		download: download
	};
} )();
