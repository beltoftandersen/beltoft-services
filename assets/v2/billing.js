/* The Billing area of the v2 dashboard: the tab bar, the subscription and order lists, the page of one subscription and of one order. The other
 * tabs (payment methods, addresses, credit) are in bill-tabs.js and register in window.bsV2Bill.panes. Drawn only with the components of ui.js.
 *
 * Writes are the classic ones: a link WooCommerce or WooCommerce Subscriptions gave (it carries a nonce, the live part sends it) is followed
 * in place and the notice the classic page printed is what the customer is told; the auto-renew switch is the classic admin-ajax call. The view
 * is read again after each, so it shows what the server holds. A page that needs a payment provider's form or the cart (pay, change payment
 * method, switch, resubscribe, order again) is a button to the classic address.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var S = window.bsV2Servers;
	var logic = window.bsV2BillLogic;
	var h = ui.h;
	var fill = S.fill;
	var panes = {};

	// -- a classic request, followed ----------------------------------------------------------------------------

	/* The notices a classic page printed, as { kind, text, id }: an error list item (with the field it names) or a message. */
	function notices( doc ) {
		var out = [];

		doc.querySelectorAll( '.woocommerce-error li' ).forEach( function ( node ) {
			out.push( { kind: 'error', text: node.textContent.replace( /\s+/g, ' ' ).trim(), id: node.getAttribute( 'data-id' ) || '' } );
		} );
		// The hidden flash line of the account pages (the gift card add-on's refusals and confirmations are printed so).
		doc.querySelectorAll( '[data-bs-flash]' ).forEach( function ( node ) {
			out.push( {
				kind: 'fail' === node.getAttribute( 'data-bs-flash' ) ? 'error' : 'ok',
				text: node.textContent.replace( /\s+/g, ' ' ).trim(),
				id: ''
			} );
		} );
		doc.querySelectorAll( '.woocommerce-message, .woocommerce-info' ).forEach( function ( node ) {
			out.push( { kind: 'ok', text: node.textContent.replace( /\s+/g, ' ' ).trim(), id: '' } );
		} );

		return out;
	}

	/* A page may carry a standing notice of its own ("confirm your email") that is not the answer to the request. The answer is a notice the
	 * shop printed once: it is gone when the same page is read again. So the notices of the reply that the second reading also has are
	 * dropped, and what is left is what the server said to this request. */
	function answered( found, url, again ) {
		if ( ! found.length || ! again ) {
			return Promise.resolve( found );
		}

		return window
			.fetch( url, { method: 'GET', credentials: 'same-origin', headers: { 'X-BS-Classic': '1' } } )
			.then( function ( res ) {
				return res.text();
			} )
			.then( function ( html ) {
				var standing = notices( new window.DOMParser().parseFromString( html, 'text/html' ) ).map( function ( n ) {
					return n.text;
				} );

				return logic.freshNotices( found, standing );
			} )
			.catch( function () {
				return found;
			} );
	}

	/* Sends a request the classic page takes (a link of the shop, a form post, an admin-ajax call) and follows the answer. Resolves to
	 * { url, text, error, errors, ok, json }. fields makes it a form post. */
	function send( url, fields ) {
		var init = { method: fields ? 'POST' : 'GET', credentials: 'same-origin', headers: { 'X-BS-Classic': '1' } };

		if ( fields ) {
			init.body = new URLSearchParams( fields );
		}

		return window.fetch( url, init ).then( function ( res ) {
			if ( /json/.test( res.headers.get( 'content-type' ) || '' ) ) {
				return res.json().then( function ( json ) {
					var out = logic.reply( [], res.url, res.ok );

					out.json = json;

					return out;
				} );
			}

			return res.text().then( function ( html ) {
				return answered(
					notices( new window.DOMParser().parseFromString( html, 'text/html' ) ),
					res.url,
					logic.rereadable( !! fields, res.redirected )
				).then( function ( found ) {
					return logic.reply( found, res.url, res.ok );
				} );
			} );
		} );
	}

	/* Follows a link in place: a busy toast, the classic notice as the result, then the view is read again. */
	function follow( ctx, t, url ) {
		var toast = ui.toast( t.working, 'busy', t.ok );

		return send( url ).then(
			function ( answer ) {
				var end = logic.outcome( answer );

				if ( 'refused' === end ) {
					toast.fail( answer.text || t.refused );
				} else if ( 'done' === end ) {
					toast.done( answer.text );
				} else {
					// No notice was found in the reply: nothing is claimed; the page is read again and shows what the shop holds.
					toast.update( t.bUnread, 'info' );
				}
				ctx.reload().catch( function () {} );
			},
			function () {
				toast.fail( t.failed );
			}
		);
	}

	// -- small parts --------------------------------------------------------------------------------------------

	/* A link to another address of the dashboard. */
	function link( ctx, route, text ) {
		return h( 'a', { href: ctx.routeUrl( route ), 'data-v2': true }, [ text ] );
	}

	/* An action of the classic page as a button: followed here, asked about first when it ends something, or the classic page itself. */
	function actionButton( ctx, t, action, ask ) {
		if ( logic.inPlace( action ) && logic.dangerous( action ) ) {
			return ui.dangerButton( {
				label: action.label,
				text: ask,
				small: true,
				t: t,
				onConfirm: function () {
					return follow( ctx, t, action.url );
				}
			} );
		}
		if ( logic.inPlace( action ) ) {
			return ui.button( {
				label: action.label,
				tone: 'secondary',
				small: true,
				onClick: function () {
					return follow( ctx, t, action.url );
				}
			} );
		}

		return ui.button( { label: action.label, tone: 'pay' === action.key ? 'primary' : 'secondary', small: true, href: action.url } );
	}

	function buttons( ctx, t, list, ask ) {
		return h(
			'span',
			{ class: 'v2-row-actions' },
			( list || [] ).map( function ( action ) {
				return actionButton( ctx, t, action, ask );
			} )
		);
	}

	/* A data table as the classic page has it: inside a panel. */
	function panel( table ) {
		table.classList.add( 'v2-table--panel' );

		return table;
	}

	/* Key and value rows (label left, value beside it) in a panel, as the classic detail tables. */
	function rowFacts( list ) {
		list.classList.add( 'v2-facts--rows' );

		return list;
	}

	/* The two address blocks of an order or a subscription. */
	function addresses( d ) {
		var t = d.t;
		var out = [ ui.section( t.bBilling, h( 'div', { class: 'v2-note-box' }, [ ui.lines( d.address.billing ) ] ) ) ];

		if ( d.address.shipping ) {
			out.push( ui.section( t.bShipping, h( 'div', { class: 'v2-note-box' }, [ ui.lines( d.address.shipping ) ] ) ) );
		}

		return out;
	}

	/* The notes the shop left (the classic "updates" list). */
	/* Adds a node to a parent; a part that has nothing to show is null. */
	function put( parent, node ) {
		if ( node ) {
			parent.appendChild( node );
		}
	}

	function updates( title, notes ) {
		if ( ! notes.length ) {
			return null;
		}

		return ui.section(
			title,
			h(
				'ul',
				{ class: 'v2-list' },
				notes.map( function ( note ) {
					return h( 'li', {}, [ note.date + ': ' + note.text ] );
				} )
			)
		);
	}

	/* The item table of an order or a subscription: product (quantity, meta), amount; the totals under it. */
	function itemTable( d, extra ) {
		var t = d.t;
		var rows = d.lines.map( function ( line ) {
			return { line: line };
		} );
		var table = ui.table( {
			label: t.bProduct,
			columns: [
				{
					label: t.bProduct,
					width: 'wide',
					node: function ( row ) {
						var line = row.line;
						var extras = extra ? extra( line ) : null;

						return h( 'span', { class: 'v2-cell-name' }, [
							line.name + ( line.qty > 1 ? ' × ' + line.qty : '' ),
							line.meta.map( function ( m ) {
								return h( 'span', { class: 'v2-muted' }, [ ( m.key ? m.key + ': ' : '' ) + m.value ] );
							} ),
							extras
						] );
					}
				},
				{
					label: t.bTotal,
					align: 'end',
					node: function ( row ) {
						return row.line.total;
					}
				}
			],
			rows: rows
		} );
		var foot = h(
			'tfoot',
			{},
			d.totals.map( function ( row ) {
				return h( 'tr', { class: 'v2-total-row' }, [ h( 'th', { scope: 'row' }, [ row.label ] ), h( 'td', { class: 'is-end' }, [ row.value ] ) ] );
			} )
		);

		table.querySelector( 'table' ).appendChild( foot );

		return [ panel( table ) ];
	}

	/* A table of orders: number (a link to the order page), date, status, total, and the actions of each. */
	function orderTable( ctx, t, rows, actions, ask, cards ) {
		if ( cards ) {
			return ui.table( {
				label: t.bOrder,
				cls: 'v2-table--servers',
				columns: [
					{
						label: t.bOrder,
						width: 'wide',
						node: function ( row ) {
							return h( 'span', { class: 'v2-cell-name' }, [
								h( 'span', { class: 'v2-cell-line' }, [ link( ctx, row.route, '#' + row.number ), ui.status( row.tone, row.status ) ] ),
								h( 'span', { class: 'v2-muted' }, [ row.date ] )
							] );
						}
					},
					{
						label: t.bTotal,
						node: function ( row ) {
							return row.total;
						}
					},
					{
						label: '',
						sr: t.bActions,
						align: 'end',
						node: function ( row ) {
							return h( 'span', { class: 'v2-row-actions' }, [
								ui.button( { label: t.bView, tone: 'secondary', small: true, href: ctx.routeUrl( row.route ) } ),
								buttons( ctx, t, ( actions || {} )[ row.id ], ask )
							] );
						}
					}
				],
				rows: rows
			} );
		}

		return panel( ui.table( {
			label: t.bOrder,
			columns: [
				{
					label: t.bOrder,
					node: function ( row ) {
						return link( ctx, row.route, '#' + row.number );
					}
				},
				{
					label: t.bDate,
					node: function ( row ) {
						return h( 'span', { class: 'v2-muted' }, [ row.date ] );
					}
				},
				{
					label: t.bStatus,
					node: function ( row ) {
						return ui.status( row.tone, row.status );
					}
				},
				{
					label: t.bTotal,
					node: function ( row ) {
						return row.total;
					}
				},
				{
					label: '',
					sr: t.bActions,
					align: 'end',
					node: function ( row ) {
						return buttons( ctx, t, ( actions || {} )[ row.id ], ask );
					}
				}
			],
			rows: rows
		} ) );
	}

	// -- the usage of a pay as you go account ---------------------------------------------------------------------

	function usageBlock( ctx, d, u ) {
		var t = d.t;
		var kids = [];

		kids.push( h( 'p', {}, [ ui.status( u.tone, u.state ) ] ) );
		if ( u.empty ) {
			kids.push( h( 'p', {}, [ t.bNoUsage ] ) );
		} else {
			kids.push( h( 'p', {}, [ h( 'strong', {}, [ u.total ] ), ' ', u.incl ] ) );
		}
		if ( u.full && u.rows.length ) {
			kids.push(
				panel( ui.table( {
					label: t.bUsageTitle,
					columns: [
						{
							label: t.bService,
							width: 'wide',
							node: function ( row ) {
								return h( 'span', { class: 'v2-cell-name' }, [
									row.url ? h( 'a', { href: row.url }, [ row.name ] ) : row.name,
									row.capped ? h( 'span', { class: 'v2-muted' }, [ t.bCapped ] ) : null
								] );
							}
						},
						{ label: t.bHours, key: 'hours' },
						{ label: t.bAmount, align: 'end', key: 'amount' }
					],
					rows: u.rows
				} ) )
			);
		}
		u.notes.forEach( function ( note ) {
			kids.push( h( 'p', { class: 'v2-muted' }, [ note ] ) );
		} );
		if ( ! u.full ) {
			kids.push( h( 'p', {}, [ link( ctx, u.route, t.bSeeUsage + ' ›' ) ] ) );
		}

		return ui.section( u.full ? t.bUsageTitle : t.bPaygTitle, kids );
	}

	/* The pay as you go account on the subscription list: one row as the classic list (the name with its state,
	 * the month so far on the right), the notes in a box under it. */
	function paygRow( ctx, d, u ) {
		var t = d.t;
		var row = ui.table( {
			label: t.bPaygTitle,
			cls: 'v2-table--servers',
			columns: [
				{
					label: t.bPaygTitle,
					width: 'wide',
					node: function () {
						return h( 'span', { class: 'v2-cell-name' }, [
							h( 'span', { class: 'v2-cell-line' }, [
								link( ctx, u.route, t.bPaygTitle ),
								h( 'span', { class: 'v2-cell-state' }, [ ui.status( u.tone, u.state ) ] )
							] )
						] );
					}
				},
				{
					label: t.bTotal,
					align: 'end',
					node: function () {
						return h( 'span', { class: 'v2-cell-figure' }, [
							h( 'span', { class: 'v2-cell-money' }, [
								u.empty ? h( 'span', {}, [ t.bNoUsage ] ) : h( 'strong', {}, [ u.total ] ),
								u.empty ? null : h( 'span', {}, [ u.incl ] )
							] ),
							h( 'span', { class: 'v2-chevron', 'aria-hidden': 'true' } )
						] );
					}
				}
			],
			rows: [ u ]
		} );
		var kids = [ row ];

		kids.push(
			h(
				'div',
				{ class: 'v2-note-box' },
				u.notes
					.map( function ( note ) {
						return h( 'p', {}, [ note ] );
					} )
					.concat( [ h( 'p', {}, [ link( ctx, u.route, t.bSeeUsage + ' ›' ) ] ) ] )
			)
		);

		return h( 'div', { class: 'v2-payg' }, kids );
	}

	// -- tabs -------------------------------------------------------------------------------------------------------

	panes.subscriptions = function ( d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div' );
		var rows = d.pane.rows;
		var ended = d.pane.ended;

		/* A row as the classic list: the name with its state and the number under it, the price with the next payment under it, a chevron. */
		function table( list ) {
			return ui.table( {
				label: t.bSubscription,
				cls: 'v2-table--servers',
				columns: [
					{
						label: t.bSubscription,
						width: 'wide',
						node: function ( row ) {
							return h( 'span', { class: 'v2-cell-name' }, [
								h( 'span', { class: 'v2-cell-line' }, [
									link( ctx, row.route, row.name ),
									h( 'span', { class: 'v2-cell-state' }, [ ui.status( row.tone, row.status ) ] )
								] ),
								row.sub ? h( 'span', { class: 'v2-muted' }, [ row.sub ] ) : null
							] );
						}
					},
					{
						label: t.bTotal,
						align: 'end',
						node: function ( row ) {
							return h( 'span', { class: 'v2-cell-figure' }, [
								h( 'span', { class: 'v2-cell-money' }, [
									h( 'strong', { style: 'white-space: nowrap' }, [ row.price ] ),
									h( 'span', {}, [ row.note ] )
								] ),
								h( 'span', { class: 'v2-chevron', 'aria-hidden': 'true' } )
							] );
						}
					}
				],
				rows: list
			} );
		}

		if ( live.usage ) {
			put( wrap, live.usage.full ? usageBlock( ctx, d, live.usage ) : paygRow( ctx, d, live.usage ) );
		}
		if ( ! rows.length && ! ended.length ) {
			if ( ! d.pane.payg ) {
				wrap.appendChild( ui.empty( t.bNoSubs ) );
			}

			return wrap;
		}
		if ( rows.length ) {
			wrap.appendChild( ui.section( live.usage ? t.bBackSubs : null, table( rows ) ) );
		}
		if ( ended.length ) {
			wrap.appendChild( ui.disclosure( fill( t.bEnded, ended.length ), table( ended ) ) );
		}

		return wrap;
	};

	/* Newer / older pages of the order list: the next hundred orders are the route billing/orders/p<n>. */
	function pager( ctx, t, pane ) {
		var kids = [];

		if ( ! pane.pages || pane.pages < 2 ) {
			return null;
		}
		if ( pane.page > 1 ) {
			kids.push(
				h(
					'a',
					{ class: 'v2-btn is-secondary is-small', href: ctx.routeUrl( logic.orderPage( pane.page - 1 ) ), 'data-v2': true },
					[ t.bPrevious ]
				)
			);
		}
		if ( pane.page < pane.pages ) {
			kids.push(
				h(
					'a',
					{ class: 'v2-btn is-secondary is-small', href: ctx.routeUrl( logic.orderPage( pane.page + 1 ) ), 'data-v2': true },
					[ t.bNext ]
				)
			);
		}

		return h( 'p', { class: 'v2-row-actions' }, kids );
	}

	panes.orders = function ( d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div' );

		if ( ! d.pane.rows.length ) {
			wrap.appendChild( ui.empty( t.bNoOrders ) );

			return wrap;
		}
		put( wrap, orderTable( ctx, t, d.pane.rows, live.actions, t.bOrderCancelAsk, true ) );
		put( wrap, pager( ctx, t, d.pane ) );

		return wrap;
	};

	// -- one subscription ---------------------------------------------------------------------------------------------

	/* The auto-renew switch: a tick that sends the classic admin-ajax call; the view is read again, so it shows what the server holds. */
	function renewSwitch( ctx, t, renew ) {
		var box = ui.control( {
			kind: 'checkbox',
			label: t.bAutoRenew,
			value: renew.on,
			disabled: ! renew.on && ! renew.can_on,
			onChange: function ( on ) {
				var toast = ui.toast( t.working, 'busy', t.ok );

				box.disabled = true;
				send( renew.url, logic.renewBody( renew, on ) ).then(
					function ( answer ) {
						if ( 'refused' === logic.renewResult( answer.json, on ) ) {
							toast.fail( t.refused );
						} else {
							toast.done( t.done );
						}
						ctx.reload().catch( function () {} );
					},
					function () {
						toast.fail( t.failed );
						ctx.reload().catch( function () {} );
					}
				);
			}
		} );

		return h( 'span', {}, [ box, ' ', h( 'span', { class: 'v2-muted' }, [ t[ logic.renewKey( renew ) ] ] ) ] );
	}

	/* What the classic details table lists, then the actions the customer may take. */
	function subDetails( ctx, d, live ) {
		var t = d.t;
		var rows = [ { label: t.bStatus, value: d.status } ];

		d.dates.forEach( function ( date ) {
			rows.push( { label: date.label, value: date.value } );
		} );
		if ( live.renew ) {
			rows.push( { label: t.bAutoRenew, node: renewSwitch( ctx, t, live.renew ) } );
		}
		if ( d.payment ) {
			rows.push( { label: t.bPayment, value: d.payment } );
		}
		if ( ( live.actions || [] ).length ) {
			rows.push( { label: t.bActions, node: buttons( ctx, t, live.actions, t.bCancelAsk ), wide: true } );
		}

		return rowFacts( ui.facts( rows, t ) );
	}

	function itemExtras( ctx, t, live ) {
		return function ( line ) {
			var item = ( live.items || {} )[ line.id ];

			if ( ! item ) {
				return null;
			}

			return h( 'span', { class: 'v2-row-actions' }, [
				item.switch ? ui.button( { label: item.switch_text, tone: 'secondary', small: true, href: item.switch } ) : null,
				item.remove
					? ui.dangerButton( {
							label: t.bRemove,
							text: t.bRemoveAsk,
							small: true,
							t: t,
							onConfirm: function () {
								return follow( ctx, t, item.remove );
							}
					  } )
					: null
			] );
		};
	}

	function renderSubscription( body, ctx ) {
		var d = body.data;
		var live = body.live || {};
		var t = d.t;
		var wrap = h( 'div', { class: 'v2-page' } );

		wrap.appendChild(
			ui.pageHeader( {
				back: { href: ctx.routeUrl( 'billing/subscriptions' ), label: t.bBackSubs, v2: true },
				title: d.name,
				status: ui.status( d.tone, d.status ),
				meta: [ fill( t.bSubTitle, d.number ) ]
			} )
		);
		if ( d.ended ) {
			wrap.appendChild( ui.notice( 'info', d.ended ) );
		}
		if ( d.payg ) {
			wrap.appendChild( ui.notice( 'info', t.bPaygNote ) );
			if ( live.usage ) {
				put( wrap, usageBlock( ctx, d, live.usage ) );
			}
		}
		wrap.appendChild( ui.section( null, subDetails( ctx, d, live ) ) );
		put( wrap, updates( t.bSubUpdates, d.notes ) );
		if ( d.lines.length ) {
			wrap.appendChild( ui.section( t.bSubTotals, itemTable( d, itemExtras( ctx, t, live ) ) ) );
		}
		if ( d.related.length ) {
			wrap.appendChild( ui.section( t.bRelatedOrders, orderTable( ctx, t, d.related, live.related, t.bOrderCancelAsk ) ) );
		}
		addresses( d ).forEach( function ( node ) {
			wrap.appendChild( node );
		} );

		return wrap;
	}

	// -- one order ----------------------------------------------------------------------------------------------------

	function renderOrder( body, ctx ) {
		var d = body.data;
		var live = body.live || {};
		var t = d.t;
		var wrap = h( 'div', { class: 'v2-page' } );
		var acts = ( live.actions || [] ).concat(
			( live.links || [] ).map( function ( l ) {
				return { key: 'link', label: l.label, url: l.url, mode: 'open' };
			} )
		);

		wrap.appendChild(
			ui.pageHeader( {
				back: { href: ctx.routeUrl( 'billing/orders' ), label: t.bBackOrders, v2: true },
				title: fill( t.bOrderTitle, d.number ),
				status: ui.status( d.tone, d.status ),
				meta: [ d.date ],
				actions: acts.map( function ( action ) {
					return actionButton( ctx, t, action, t.bOrderCancelAsk );
				} )
			} )
		);
		( live.texts || [] ).forEach( function ( text ) {
			wrap.appendChild( ui.notice( 'info', text ) );
		} );
		wrap.appendChild(
			ui.section( t.bOrderDetails, itemTable( d, null ).concat( d.note ? [ h( 'p', { class: 'v2-muted' }, [ d.note ] ) ] : [] ) )
		);
		if ( ( live.invoices || [] ).length ) {
			wrap.appendChild(
				ui.section(
					t.bInvoices,
					h(
						'ul',
						{ class: 'v2-list' },
						live.invoices.map( function ( inv ) {
							return h( 'li', {}, [ h( 'a', { href: inv.url }, [ inv.label ] ) ] );
						} )
					)
				)
			);
		}
		if ( d.downloads.length ) {
			wrap.appendChild(
				ui.section(
					t.bProduct,
					h(
						'ul',
						{ class: 'v2-list' },
						d.downloads.map( function ( dl ) {
							return h( 'li', {}, [ h( 'a', { href: dl.url }, [ dl.name ] ) ] );
						} )
					)
				)
			);
		}
		put( wrap, updates( t.bOrderUpdates, d.notes ) );
		if ( d.subs.length ) {
			wrap.appendChild(
				ui.section(
					t.bRelatedSubs,
					panel( ui.table( {
						label: t.bRelatedSubs,
						columns: [
							{
								label: t.bSubscription,
								node: function ( row ) {
									return link( ctx, row.route, '#' + row.id );
								}
							},
							{
								label: t.bStatus,
								node: function ( row ) {
									return ui.status( row.tone, row.status );
								}
							},
							{ label: t.bNextPayment, key: 'next' },
							{ label: t.bTotal, align: 'end', key: 'price' }
						],
						rows: d.subs
					} ) )
				)
			);
		}
		addresses( d ).forEach( function ( node ) {
			wrap.appendChild( node );
		} );

		return wrap;
	}

	// -- the card form of the payment provider, in a frame -------------------------------------------------------------

	function renderAddCard( body, ctx ) {
		var d = body.data;
		var t = d.t;
		var wrap = h( 'div', { class: 'v2-page' } );

		wrap.appendChild(
			ui.pageHeader( {
				back: { href: ctx.routeUrl( 'billing/payment-methods' ), label: ctx.shell.billing_methods, v2: true }
			} )
		);
		wrap.appendChild(
			ui.embed( {
				src: d.embed,
				title: t.bAddMethod,
				loading: ctx.shell.loading,
				failed: ctx.shell.failed,
				stay: 'add-payment-method',
				onDone: function ( notices ) {
					// The shop's own notice (card added, or why not) is told here; the list shows the cards the shop holds now.
					notices.forEach( function ( n ) {
						ui.toast( n.text, 'error' === n.kind ? 'error' : 'ok', t.ok );
					} );
					ctx.navigate( 'billing/payment-methods', true );
				}
			} )
		);

		return wrap;
	}

	// -- a tab page -----------------------------------------------------------------------------------------------------

	function renderTab( body, ctx ) {
		var d = body.data;
		var t = d.t;
		var wrap = h( 'div', { class: 'v2-page v2-server' } );
		var pane = h( 'div', { class: 'v2-pane', id: 'v2-pane', role: 'tabpanel', 'aria-labelledby': 'v2-tab-' + d.tab, tabindex: '-1' } );
		var current = d.tabs.filter( function ( x ) {
			return x.slug === d.tab;
		} )[ 0 ];

		wrap.appendChild( ui.pageHeader( { title: ctx.shell.billing } ) );
		wrap.appendChild(
			ui.tabBar(
				t.bSections,
				d.tabs.map( function ( x ) {
					return { slug: x.slug, title: x.title, href: ctx.routeUrl( 'billing/' + x.slug ) };
				} ),
				d.tab,
				function ( to ) {
					ctx.navigate( 'billing/' + to, true );
				}
			)
		);
		if ( panes[ d.tab ] ) {
			pane.appendChild( panes[ d.tab ]( d, body.live || {}, ctx ) );
		} else {
			pane.appendChild(
				ui.notice( 'info', t.bNoPane, [
					t.bOpenClassic
						? ui.button( { label: t.bOpenClassic, href: current ? current.classic : ctx.classic, tone: 'secondary' } )
						: null
				] )
			);
		}
		wrap.appendChild( pane );

		return wrap;
	}

	/* The page while it is read: the title, the lines of the tabs, or the back link and the title of the row it was opened from. */
	function frame( route, ctx, known, on ) {
		var p = logic.parts( route );
		var shell = ctx.shell;
		var row = 'tab' === p.kind ? null : logic.rowOf( on, route );

		if ( 'tab' === p.kind ) {
			return ui.frame( { title: shell.billing, tabs: 4, sections: [ null ] } );
		}

		if ( 'add' === p.kind ) {
			return ui.frame( {
				back: { href: ctx.routeUrl( 'billing/payment-methods' ), label: shell.billing_methods, v2: true },
				title: '',
				sections: [ null ]
			} );
		}

		return ui.frame( {
			back: {
				href: ctx.routeUrl( 'billing/' + p.tab ),
				label: 'order' === p.kind ? shell.billing_orders : shell.billing_subs,
				v2: true
			},
			title: logic.rowTitle( row, '#%s' ),
			sections: [ null, null ]
		} );
	}

	ui.view( {
		segment: 'billing',
		names: [ 'billing', 'billing_subscription', 'billing_order', 'billing_add_card' ],
		title: function ( body, words ) {
			if ( 'billing_add_card' === body.name ) {
				return body.data.t.bAddMethod;
			}

			return 'billing' === body.name ? words.billing : body.data.name || fill( body.data.t.bOrderTitle, body.data.number );
		},
		render: function ( body, ctx ) {
			if ( 'billing_subscription' === body.name ) {
				return renderSubscription( body, ctx );
			}

			if ( 'billing_add_card' === body.name ) {
				return renderAddCard( body, ctx );
			}

			return 'billing_order' === body.name ? renderOrder( body, ctx ) : renderTab( body, ctx );
		},
		frame: frame
	} );

	window.bsV2Bill = {
		panes: panes,
		send: send,
		follow: follow,
		panel: panel,
		rowFacts: rowFacts,
		link: link
	};
} )();
