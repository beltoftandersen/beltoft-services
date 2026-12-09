/* The Domains area of the v2 dashboard: the list, one domain's header and its Overview tab, and what every tab of a domain shares (a form
 * post to the classic page). The other tabs are in dom-tabs.js and register in window.bsV2Dom.panes. Drawn only with the components of ui.js;
 * an action is run by the shared S.act() of servers.js, which posts to the classic route.
 *
 * Data: the domain view from the dashboard's data call (static part, cached per customer, with every tab's pane) and its live part (the state,
 * the renewal stage, the auto-renew switch, the nonces of the two posted forms). ctx comes from app.js.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var S = window.bsV2Servers;
	var logic = window.bsV2DomLogic;
	var h = ui.h;
	var fill = S.fill;
	var panes = {};

	// -- a form posted to the classic page --------------------------------------------------------------------------

	/* The classic page takes three things as a plain form post (restore, auto-renew, stop DNS hosting). The page posts the same fields to the
	 * same address and follows the answer: the text of the notice the classic page printed is what the customer is told. Resolves to
	 * { url, text, error }: the address the answer came from (a restore ends on the pay page), the notice and whether it was an error. */
	function post( url, fields ) {
		return window
			.fetch( url, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'X-BS-Classic': '1' },
				body: new URLSearchParams( fields )
			} )
			.then( function ( reply ) {
				return reply.text().then( function ( html ) {
					var doc = new window.DOMParser().parseFromString( html, 'text/html' );
					var notes = [];

					doc.querySelectorAll( '.woocommerce-error li, .woocommerce-message, .woocommerce-info' ).forEach( function ( node ) {
						notes.push( node.textContent.replace( /\s+/g, ' ' ).trim() );
					} );

					return {
						url: reply.url,
						text: notes.filter( Boolean ).join( ' ' ),
						error: !! doc.querySelector( '.woocommerce-error' ),
						ok: reply.ok
					};
				} );
			} );
	}

	// -- the list ---------------------------------------------------------------------------------------------------

	function renewCell( words, row, live ) {
		var l = live[ row.id ] || {};

		return h( 'span', { class: 'v2-muted' }, [ l.renew ? ( 'on' === l.renew ? words.dom_renew_on : words.dom_renew_off ) : '' ] );
	}

	function renderList( body, ctx ) {
		var rows = body.data.rows;
		var live = ( body.live && body.live.rows ) || {};
		var wrap = h( 'div', { class: 'v2-page' } );
		var shell = ctx.shell;

		wrap.appendChild(
			ui.pageHeader( {
				title: shell.domains,
				actions: ( rows.length ? body.data.buttons || [] : [] ).map( function ( b, i, all ) {
					var tone = all.length - 1 === i ? 'primary' : 'secondary';
					var btn = ui.button( { label: b.label, tone: tone, href: b.route ? ctx.routeUrl( b.route ) : b.url } );

					if ( b.route ) {
						btn.setAttribute( 'data-v2', 'true' );
					}

					return btn;
				} )
			} )
		);

		if ( ! rows.length ) {
			wrap.appendChild( ui.emptyOffer( shell.domains_none, ( body.data.buttons || [] )[ 0 ], ctx ) );

			return wrap;
		}

		wrap.appendChild( table( rows, live, ctx ) );

		return wrap;
	}

	/* The domain rows: name and kind, state, the renewal or expiry, auto-renew. An open DNS claim links to the classic add page. */
	function table( rows, live, ctx ) {
		var shell = ctx.shell;

		return ui.table( {
			label: shell.domains,
			cls: 'v2-table--servers',
			columns: [
				{
					label: shell.domain,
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
						var st = logic.rowState( row, live );

						return h( 'span', { class: 'v2-cell-state' }, [ ui.status( st.tone, st.text ) ] );
					}
				},
				{
					label: shell.dom_expires,
					node: function ( row ) {
						return h( 'span', { class: 'v2-muted' }, [ logic.renewText( row, live ) ] );
					}
				},
				{
					label: shell.dom_renew,
					node: function ( row ) {
						return renewCell( shell, row, live );
					}
				}
			],
			rows: rows
		} );
	}

	// -- one domain -------------------------------------------------------------------------------------------------

	function header( body, ctx ) {
		var d = body.data;
		var live = body.live || {};
		var head = live.head || {};
		var st = logic.headStatus( head );
		var node = ui.pageHeader( {
			back: { href: ctx.routeUrl( 'domains' ), label: ctx.shell.domains_back, v2: true },
			title: d.name,
			status: ui.status( st.tone, st.text ),
			meta: [ d.kind ]
		} );
		var wrap = h( 'div', { class: 'v2-server-head' }, [ node ] );

		if ( head.group && 'ready' !== head.group && head.message ) {
			wrap.appendChild( ui.notice( 'failed' === head.group ? 'error' : 'info', head.message ) );
		}
		if ( head.progress && ( head.progress.text || head.progress.steps.length ) ) {
			wrap.appendChild( S.progress( head.progress ) );
		}

		return wrap;
	}

	function renderDomain( body, ctx, tab ) {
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
		wrap.appendChild(
			ui.tabBar(
				d.t.domSections,
				d.tabs.map( function ( x ) {
					return {
						slug: x.slug,
						title: x.title,
						href: ctx.routeUrl( 'domains/' + slug + ( 'overview' === x.slug ? '' : '/' + x.slug ) )
					};
				} ),
				active,
				function ( to ) {
					ctx.navigate( 'domains/' + slug + ( 'overview' === to ? '' : '/' + to ), true );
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

		wrap.appendChild( pane );

		return wrap;
	}

	// -- overview ---------------------------------------------------------------------------------------------------

	/* The renewal and restore block: the stage sentences and what may be done about them. Restore posts the classic form and goes on to the
	 * page the classic page sends the customer to (the pay page). */
	function renewal( ctx, d, r ) {
		var t = d.t;
		var kids = r.lines.map( function ( line ) {
			return h( 'p', {}, [ line ] );
		} );

		logic.renewalActions( r ).forEach( function ( what ) {
			if ( 'pay' === what ) {
				kids.push( h( 'p', {}, [ ui.button( { label: t.payRenewal, tone: 'primary', href: r.pay_url } ) ] ) );
			} else if ( 'restoreUrl' === what ) {
				kids.push( h( 'p', {}, [ ui.button( { label: t.restoreTheDomain, tone: 'primary', href: r.restore_url } ) ] ) );
			} else if ( 'contact' === what ) {
				kids.push( h( 'p', { class: 'v2-muted' }, [ t.restoreContact ] ) );
			} else if ( 'restore' === what ) {
				kids.push(
					h( 'p', {}, [
						ui.button( {
							label: t.restoreDomain,
							tone: 'primary',
							onClick: function () {
								var toast = ui.toast( t.working, 'busy', t.ok );

								return post( r.restore.url, logic.formFields( r.restore, '1' ) ).then( function ( reply ) {
									if ( logic.leaves( reply, r.restore.url ) ) {
										toast.done( t.working );
										ui.leave( reply.url );

										return;
									}
									if ( reply.text ) {
										toast.fail( reply.text );
									} else {
										toast.close();
									}
									ctx.reload().catch( function () {} );
								} );
							}
						} )
					] )
				);
			}
		} );

		return ui.section( null, kids );
	}

	/* A transfer that waits for the customer: a new transfer code when the old one was refused, else Check now (the domain is locked at the old
	 * registrar). The sentences are in the pane's notes. */
	function fixBlock( ctx, d, fix ) {
		var t = d.t;
		var toast;

		function say( busyWord ) {
			toast = ui.toast( busyWord, 'busy', t.ok );
		}

		function done( reply ) {
			if ( ! reply.ok ) {
				toast.fail( S.problem( d, reply ) );

				return false;
			}
			toast.done( ( reply.data && reply.data.message ) || t.done );

			return reply.data || {};
		}

		if ( 'auth_refused' === fix.reason ) {
			var code = ui.field( { label: t.fixNewCode, name: 'auth_code', maxlength: 64, spellcheck: false } );

			return h( 'div', {}, [
				code.node,
				h( 'p', {}, [
					ui.button( {
						label: t.fixSend,
						tone: 'primary',
						onClick: function () {
							var value = code.input.value.trim();

							code.error( logic.codeProblem( value ) ? t.transferNeedCode : '' );
							if ( logic.codeProblem( value ) ) {
								return null;
							}
							say( t.saving );

							return S.call( ctx, d.id + '/transfer-code', 'POST', { auth_code: value } ).then(
								function ( reply ) {
									code.input.value = '';
									if ( done( reply ) ) {
										return ctx.reload().catch( function () {} );
									}
								},
								function () {
									toast.fail( t.failed );
								}
							);
						}
					} )
				] )
			] );
		}

		return h( 'p', {}, [
			ui.button( {
				label: t.fixCheck,
				tone: 'secondary',
				onClick: function () {
					say( t.checking );

					return S.call( ctx, d.id + '/transfer-registry-check', 'POST', {} ).then(
						function ( reply ) {
							var data = done( reply );

							if ( data && 'done' === data.status ) {
								return ctx.reload().catch( function () {} );
							}
						},
						function () {
							toast.fail( t.failed );
						}
					);
				}
			} )
		] );
	}

	panes.overview = function ( p, d, live, ctx ) {
		var wrap = h( 'div' );

		wrap.appendChild( ui.facts( p.facts, d.t ) );
		if ( live.renewal ) {
			wrap.appendChild( renewal( ctx, d, live.renewal ) );
		}
		p.notes.forEach( function ( note ) {
			wrap.appendChild( h( 'p', {}, [ note ] ) );
		} );
		if ( p.next ) {
			wrap.appendChild(
				h( 'p', {}, [
					p.next.text + ' ',
					h(
						'a',
						{
							href: ctx.routeUrl( 'domains/' + ctx.slug + ( 'overview' === p.next.tab ? '' : '/' + p.next.tab ) ),
							'data-v2': true
						},
						[ p.next.link ]
					)
				] )
			);
		}
		if ( p.ns_link ) {
			wrap.appendChild(
				h( 'p', {}, [ h( 'a', { href: ctx.routeUrl( 'domains/' + ctx.slug + '/nameservers' ), 'data-v2': true }, [ p.ns_link ] ) ] )
			);
		}
		if ( p.fix ) {
			wrap.appendChild( fixBlock( ctx, d, p.fix ) );
		}

		return wrap;
	};

	// -- the view ---------------------------------------------------------------------------------------------------

	/* The page while it is read: the list with its heading and columns, a domain with the back link and the tabs of the last one seen. */
	function frame( route, ctx, known, on ) {
		var parts = route.split( '/' );
		var shell = ctx.shell;
		var d = known( 'domain' );
		var row = logic.rowOf( on, parts.slice( 0, 2 ).join( '/' ) );

		function cell( size ) {
			return function () {
				return ui.bar( size );
			};
		}

		if ( parts.length < 2 ) {
			return ui.frame( {
				title: shell.domains,
				body: ui.table( {
					label: shell.domains,
					cls: 'v2-table--servers',
					columns: [
						{ label: shell.domain, width: 'wide', node: cell( 'long' ) },
						{ label: shell.state, node: cell( 'short' ) },
						{ label: shell.dom_expires, node: cell( 'mid' ) },
						{ label: shell.dom_renew, node: cell( 'short' ) }
					],
					rows: [ {}, {}, {} ]
				} )
			} );
		}

		if ( 'add' === parts[ 1 ] ) {
			return ui.frame( {
				back: { href: ctx.routeUrl( 'domains' ), label: shell.domains_back, v2: true },
				title: '',
				sections: [ null ]
			} );
		}

		return ui.frame( {
			back: { href: ctx.routeUrl( 'domains' ), label: shell.domains_back, v2: true },
			title: row ? row.name : '',
			tabs:
				d && d.tabs && d.t
					? {
							label: d.t.domSections,
							list: d.tabs.map( function ( x ) {
								return {
									slug: x.slug,
									title: x.title,
									href: ctx.routeUrl( 'domains/' + parts[ 1 ] + ( 'overview' === x.slug ? '' : '/' + x.slug ) )
								};
							} ),
							active: logic.tabOf( route ),
							onSelect: function ( to ) {
								ctx.navigate( 'domains/' + parts[ 1 ] + ( 'overview' === to ? '' : '/' + to ), true );
							}
					  }
					: 4,
			sections: [ null, null ]
		} );
	}

	ui.view( {
		segment: 'domains',
		names: [ 'domains', 'domain', 'domain_add' ],
		// domains/<slug>/<tab> reads domains/<slug>: every tab is in that answer, so a tab switch is made from memory.
		dataRoute: logic.dataRoute,
		title: function ( body, words ) {
			return 'domain_add' === body.name ? body.data.t.claimTitle : 'domain' === body.name ? body.data.name : words.domains;
		},
		render: function ( body, ctx, route ) {
			if ( 'domain_add' === body.name ) {
				return window.bsV2Dom.renderAdd( body, ctx );
			}

			return 'domain' === body.name ? renderDomain( body, ctx, logic.tabOf( route ) ) : renderList( body, ctx );
		},
		wait: function ( body ) {
			return logic.wait( body );
		},
		frame: frame
	} );

	// The domain rows of the overview: the same table as the list.
	ui.part( 'overview.domains', function ( rows, live, ctx ) {
		return table( rows, live, ctx );
	} );

	window.bsV2Dom = {
		panes: panes,
		post: post
	};
} )();
