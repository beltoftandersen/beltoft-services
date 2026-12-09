/* The overview of the v2 dashboard: what needs the customer, the servers, one section per kind of service, the next payment. Drawn only
 * with the components of ui.js. A block that a view of the dashboard draws itself comes with its key, and the script of that view draws its rows
 * (ui.part( 'overview.<key>' )); this file names no view.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var h = ui.h;

	function link( href, text, v2 ) {
		return h( 'a', { href: href, 'data-v2': v2 ? true : null }, [ text ] );
	}

	// What waits for the customer or is being worked on: the state, whose it is, and where to go.
	function attention( items ) {
		return items.map( function ( item ) {
			// An item with no name (the card line) prints no empty bold part and no separator.
			var text = [ ui.status( item.tone, item.state ), ' ' ];
			if ( item.name ) {
				text.push( h( 'strong', {}, [ item.name ] ) );
			}
			text.push( ( item.name ? ( item.sep || '' ) + ' ' : '' ) + item.text );
			var buttons = [ ui.button( { label: item.label, href: item.link, small: true, tone: 'secondary' } ) ];

			// A second way on (a failed payment: pay the invoice, or update the card).
			if ( item.link2 && item.label2 ) {
				buttons.push( ui.button( { label: item.label2, href: item.link2, small: true, tone: 'secondary' } ) );
			}
			return ui.notice( 'info', text, buttons );
		} );
	}

	// A customer with nothing yet: the cards that say what can be bought.
	function welcome( data, words ) {
		var cards = data.welcome.cards.map( function ( card, i ) {
			return h( 'div', { class: 'v2-tile' }, [
				h( 'span', { class: 'v2-muted' }, [ card.label ] ),
				h( 'span', { class: 'v2-tile__name' }, [ card.title ] ),
				h( 'span', {}, [ card.text ] ),
				h( 'span', {}, [
					ui.button( { label: card.button, href: card.url, small: true, tone: 0 === i ? 'primary' : 'secondary' } )
				] )
			] );
		} );
		return ui.section(
			data.welcome.name ? words.welcome + ', ' + data.welcome.name : words.welcome,
			h( 'div', { class: 'v2-tiles' }, cards )
		);
	}

	// The rows of a kind of service that has no page here yet: each leads to its classic page.
	function rows( list, label ) {
		return ui.table( {
			label: label,
			columns: [
				{
					sr: label,
					width: 'wide',
					node: function ( row ) {
						return h( 'span', { class: 'v2-cell-name' }, [
							link( row.url, row.name ),
							row.sub ? h( 'span', { class: 'v2-muted' }, [ row.sub ] ) : null
						] );
					}
				},
				{
					sr: '',
					node: function ( row ) {
						return h( 'span', { class: 'v2-cell-state' }, [
							ui.status( row.tone, row.state || '' ),
							row.renews ? h( 'span', { class: 'v2-muted' }, [ row.renews ] ) : null
						] );
					}
				}
			],
			rows: list
		} );
	}

	function payment( pay, words ) {
		// A date in the past is said as what it is: a payment that is late (a renewal order waits for it).
		var facts = pay.overdue ? [] : [ { label: words.due, value: pay.date } ];
		if ( pay.covers ) {
			facts.push( { label: words.covers, value: pay.covers } );
		}
		if ( pay.card ) {
			facts.push( { label: pay.label, value: pay.card } );
		}
		return ui.section(
			words.billing,
			[
				h( 'p', { class: 'v2-figure' }, [ h( 'span', { class: 'v2-muted' }, [ words.next ] ), h( 'strong', {}, [ pay.amount ] ) ] ),
				pay.overdue ? h( 'p', {}, [ words.overdue.replace( '%s', pay.date ) ] ) : null,
				ui.facts( facts, {} )
			],
			null,
			pay.url ? [ link( pay.url, words.billing_link ) ] : null
		);
	}

	// The activity log: read by the page from the classic route (never cached), newest first, a page at a time. The select starts the log
	// again for one service; a line of a service that is a view of the dashboard leads there.
	function activity( cfg, words, ctx ) {
		var logic = window.bsV2OverviewLogic;
		var box = h( 'div', { class: 'v2-activity' } );
		var list = h( 'div', { class: 'v2-activity__list' } );
		var note = h( 'p', { class: 'v2-muted', hidden: true } );
		var more = ui.button( {
			label: words.activityMore,
			small: true,
			tone: 'secondary',
			onClick: function () {
				load( false );
			}
		} );
		var moreWrap = h( 'p', { hidden: true }, [ more ] );
		var days = [];
		var next = 0;
		var service = 0;
		var busy = false;
		var seq = 0;
		var filter = null;

		function lineNode( item ) {
			var to = logic.routeFor( item.url, item.service_id, cfg.routes );
			var who = item.url ? link( to ? ctx.routeUrl( to ) : item.url, item.service, !! to ) : h( 'span', {}, [ item.service ] );
			return { time: item.time, who: who, what: item.text, id: item.id };
		}

		function draw() {
			ui.clear( list );
			days.forEach( function ( day ) {
				list.appendChild( h( 'h3', { class: 'v2-activity__day' }, [ day.label ] ) );
				list.appendChild(
					ui.table( {
						label: day.label,
						columns: [
							{
								label: words.activityTime,
								node: function ( r ) {
									return h( 'span', { class: 'v2-muted' }, [ r.time ] );
								}
							},
							{
								label: words.activityFor,
								node: function ( r ) {
									return r.who;
								}
							},
							{
								label: words.activityWhat,
								width: 'wide',
								node: function ( r ) {
									return r.what;
								}
							}
						],
						rows: day.lines.map( lineNode )
					} )
				);
			} );
		}

		function say( text ) {
			note.textContent = text || '';
			note.hidden = ! text;
		}

		// A new log (the filter changed) replaces a read that is still on its way: only the newest read is drawn. More lines wait for the read in progress.
		function load( first ) {
			var mine;
			if ( busy && ! first ) {
				return;
			}
			mine = ++seq;
			busy = true;
			say( '' );
			more.disabled = true;
			window.beltoftApi
				.call( logic.pageUrl( cfg.url, first ? cfg.first : cfg.more, service, first ? 0 : next ), { holder: ctx.holder } )
				.then( function ( reply ) {
					if ( mine !== seq ) {
						return;
					}
					if ( ! reply.ok || ! reply.parsed || ! reply.data.days ) {
						throw new Error( 'activity' );
					}
					days = first ? logic.mergeDays( [], reply.data.days ) : logic.mergeDays( days, reply.data.days );
					next = reply.data.next || 0;
					draw();
					if ( first && ! days.length ) {
						say( service ? words.activityEmpty : words.activityNone );
					}
					if ( first && ! filter && reply.data.services && reply.data.services.length > 1 ) {
						filter = ui.control( {
							kind: 'select',
							label: words.activityFor,
							value: '0',
							options: [ { value: '0', label: words.activityAll } ].concat(
								reply.data.services.map( function ( s ) {
									return { value: String( s.id ), label: s.name };
								} )
							)
						} );
						filter.addEventListener( 'change', function () {
							service = parseInt( filter.value, 10 ) || 0;
							load( true );
						} );
						box.insertBefore( h( 'p', {}, [ filter ] ), list );
					}
				} )
				.catch( function () {
					if ( mine === seq ) {
						say( words.activityFailed );
					}
				} )
				.then( function () {
					if ( mine !== seq ) {
						return;
					}
					busy = false;
					more.disabled = false;
					moreWrap.hidden = ! next;
				} );
		}

		box.appendChild( list );
		box.appendChild( note );
		box.appendChild( moreWrap );
		load( true );
		return ui.section( words.activity, box );
	}

	function render( body, ctx ) {
		var data = body.data;
		var words = ctx.shell;
		var blocks = data.blocks || [];
		var live = ( body.live && body.live.blocks ) || {};
		var wrap = h( 'div', { class: 'v2-page v2-overview-page' } );
		var cols = h( 'div', { class: 'v2-cols' } );
		var nothing =
			! blocks.some( function ( b ) {
				return b.count;
			} ) &&
			! data.sections.some( function ( s ) {
				return s.rows.length;
			} );

		if ( data.attention && data.attention.length ) {
			ui.add( wrap, attention( data.attention ) );
		}
		if ( data.welcome && data.welcome.cards && nothing ) {
			wrap.appendChild( welcome( data, words ) );
		}

		// A block is drawn by the script of the view it belongs to (ui.part( 'overview.<key>' )); this file names none.
		blocks.forEach( function ( b ) {
			var part = ui.parts[ 'overview.' + b.key ];
			if ( ! part ) {
				return;
			}
			cols.appendChild(
				ui.section( b.heading, b.rows.length ? part( b.rows, live[ b.key ] || {}, ctx ) : ui.empty( b.empty ), null, [
					link( ctx.routeUrl( b.route ), b.more, true )
				] )
			);
		} );
		data.sections.forEach( function ( s ) {
			cols.appendChild(
				ui.section(
					s.heading,
					s.rows.length ? rows( s.rows, s.heading ) : ui.empty( s.empty ),
					null,
					s.url ? [ link( s.url, s.more ) ] : null
				)
			);
		} );
		if ( data.payment ) {
			cols.appendChild( payment( data.payment, words ) );
		}

		wrap.appendChild( cols );
		if ( data.activity && window.beltoftApi ) {
			wrap.appendChild( activity( data.activity, words, ctx ) );
		}
		if ( words.classic ) {
			wrap.appendChild( h( 'p', { class: 'bs-v2__more' }, [ words.more + ' ', link( ctx.classic, words.classic ) ] ) );
		}
		return wrap;
	}

	// The numbers beside the menu (the boot call says them) and the notices that wait from a post of the classic account area.
	ui.part( 'boot.counts', function ( counts, doc ) {
		var shown = window.bsV2OverviewLogic.menuCounts( counts );
		Array.prototype.forEach.call( doc.querySelectorAll( '.bs-v2__rail a[data-route]' ), function ( a ) {
			var n = shown[ a.getAttribute( 'data-route' ).split( '/' )[ 0 ] ];
			var old = a.querySelector( '.v2-count' );
			if ( old ) {
				a.removeChild( old );
			}
			if ( n ) {
				a.appendChild( h( 'span', { class: 'v2-count' }, [ String( n ) ] ) );
			}
		} );
	} );

	ui.view( {
		segment: '',
		names: [ 'overview' ],
		title: function ( body, words ) {
			return words.overview;
		},
		render: render,
		// The headings of the blocks are the same from visit to visit: they stand at once, lines where the rows come.
		frame: function ( route, ctx, known ) {
			var d = known( 'overview' );
			var titles = d
				? ( d.blocks || [] )
						.filter( function ( b ) {
							return ui.parts[ 'overview.' + b.key ];
						} )
						.concat( d.sections || [] )
						.map( function ( x ) {
							return x.heading || null;
						} )
				: [ null, null, null, null ];
			return ui.frame( { head: false, cols: true, sections: titles } );
		}
	} );
} )();
