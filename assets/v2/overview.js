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
			var text = [ ui.status( item.tone, item.state ), ' ', h( 'strong', {}, [ item.name ] ), ( item.sep || '' ) + ' ' + item.text ];
			return ui.notice( 'info', text, [ ui.button( { label: item.label, href: item.link, small: true, tone: 'secondary' } ) ] );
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
		var facts = [ { label: words.due, value: pay.date } ];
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
				ui.facts( facts, {} )
			],
			null,
			pay.url ? [ link( pay.url, words.billing_link ) ] : null
		);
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
		wrap.appendChild( h( 'p', { class: 'bs-v2__more' }, [ words.more + ' ', link( ctx.classic, words.classic ) ] ) );
		return wrap;
	}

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
