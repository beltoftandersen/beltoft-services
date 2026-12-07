/* The decisions of the Domains area of the v2 dashboard that need no page: which state a domain shows, when it is read again, how a DNS record
 * is told, what the name server form asks, which sentences the danger zone says, and whether a posted form did what it was asked to. domains.js
 * and dom-tabs.js draw; this file decides. No DOM, no network: the node check tests/js/v2-logic-check.js runs it as it is.
 */
( function ( root ) {
	'use strict';

	/* domains/<slug>/<tab>: the tab of an address (overview when there is none). */
	function tabOf( route ) {
		var parts = route.split( '/' );

		return parts.length > 2 ? parts[ 2 ] : 'overview';
	}

	/* The route its data comes from: every tab is in the answer of domains/<slug>. */
	function dataRoute( route ) {
		return route.split( '/' ).slice( 0, 2 ).join( '/' );
	}

	/* The row of the list on screen that leads to the route (a domain opened from the list is named before its data has come), or null. */
	function rowOf( body, route ) {
		var rows = body && 'domains' === body.name && body.data && Array.isArray( body.data.rows ) ? body.data.rows : [];
		var found = null;

		rows.forEach( function ( row ) {
			if ( row && row.route === route && 'string' === typeof row.name ) {
				found = row;
			}
		} );

		return found;
	}

	/* The state in the head: the word of the state and its tone. head is the live head. */
	function headStatus( head ) {
		return head ? { tone: head.tone || 'off', text: head.badge || '' } : { tone: 'off', text: '' };
	}

	/* The state of a list row: an open DNS claim has its own fixed state, every other row has the live one. */
	function rowState( row, live ) {
		var l = live && live[ row.id ] ? live[ row.id ] : null;

		if ( row.claim ) {
			return { tone: row.claim.tone, text: row.claim.state };
		}

		return { tone: l ? l.tone : 'off', text: l ? l.state : '' };
	}

	/* What the list says in the renewal column: the subscription's renewal line, else when the registration ends. */
	function renewText( row, live ) {
		var l = live && live[ row.id ] ? live[ row.id ] : null;

		if ( l && l.renews ) {
			return l.renews;
		}

		return row.expires || '';
	}

	/* Milliseconds until a domain is read again by itself, 0 for never: every five seconds while it is set up or a job runs on it. */
	function wait( body ) {
		var head = ( body.live || {} ).head || {};

		if ( 'domain' !== body.name ) {
			return 0;
		}

		return head.busy || ( head.group && 'getting-ready' === head.group ) ? 5000 : 0;
	}

	/* A TTL in words: the five the classic editor names, else the number of seconds (fill is the caller's). */
	function ttlText( ttl, words, fill ) {
		var key = 'ttl' + ttl;

		return words[ key ] ? words[ key ] : fill( words.ttlOther, ttl );
	}

	/* One DNS record as the page shows it: a tag (the type), a line (the name), whether it is switched off, and its labelled values. The
	 * priority, weight, port, flag and tag are values of their own, as the classic editor has them as columns. */
	function recordFields( row, words, fill ) {
		var fields = [];

		function add( label, value ) {
			if ( undefined !== value && null !== value && '' !== value ) {
				fields.push( { label: label, value: String( value ) } );
			}
		}

		add( words.dnsPriority, row.priority );
		add( words.dnsWeight, row.weight );
		add( words.dnsPort, row.port );
		add( words.dnsFlag, row.flag );
		add( words.dnsTag, row.tag );
		add( words.dnsValue, row.value );
		add( words.dnsTtl, ttlText( row.ttl, words, fill ) );

		return { tag: row.type, text: row.name, off: !! row.disabled, fields: fields };
	}

	/* The records the tab draws now: all of them, or the first few with a button for the rest. */
	function recordsShown( rows, all, limit ) {
		return all || rows.length <= limit ? rows : rows.slice( 0, limit );
	}

	/* What the name server block shows: the check button (DNS hosting only), the form (a registered domain the customer may act on), else
	 * only the list. */
	function nsMode( p, can ) {
		if ( ! can || ! p.can ) {
			return 'list';
		}

		return p.dns_only ? 'check' : 'form';
	}

	/* The hosts typed for custom name servers, as the route reads them: split at commas and spaces, lower case, no trailing dot, no repeats. */
	function parseHosts( text ) {
		var seen = {};

		return String( text )
			.toLowerCase()
			.split( /[\s,]+/ )
			.map( function ( host ) {
				return host.replace( /\.$/, '' );
			} )
			.filter( function ( host ) {
				if ( ! host || seen[ host ] ) {
					return false;
				}
				seen[ host ] = true;

				return true;
			} );
	}

	/* Two to six name servers, as the route asks; the word key of the refusal, or '' when the list can be sent. */
	function hostsProblem( text ) {
		var n = parseHosts( text ).length;

		return n < 2 || n > 6 ? 'nsBad' : '';
	}

	/* The DNSSEC block: what it is (ours, other), its state (turning-off, on, off) and the action it offers (the route name), or ''. */
	function dnssecMode( p ) {
		var offer = '';

		if ( p.ours ) {
			if ( p.turning_off ) {
				return { who: 'ours', state: 'turning-off', offer: '' };
			}
			offer =
				p.offered.indexOf( 'dnssec_enable' ) >= 0
					? 'dnssec_enable'
					: p.offered.indexOf( 'dnssec_disable' ) >= 0
					? 'dnssec_disable'
					: '';

			return { who: 'ours', state: p.on ? 'on' : 'off', offer: offer };
		}

		return { who: 'other', state: p.on ? 'on' : 'off', offer: '' };
	}

	/* The sentences of the danger zone for an auto-renew switch, as { key, arg } in the order they are said. manual is true when the
	 * subscription renews by invoice. */
	function renewSentences( d ) {
		var out = [];

		if ( d.manual ) {
			out.push( d.next ? { key: 'renewNextOffAt', arg: d.next } : { key: 'renewNextOff' } );
			if ( d.expires ) {
				out.push( { key: 'renewStaysAt', arg: d.expires } );
			}

			return out;
		}
		out.push( d.next ? { key: 'renewNextOnAt', arg: d.next } : { key: 'renewNextOn' } );
		out.push( d.expires ? { key: 'renewTurnOffAt', arg: d.expires } : { key: 'renewTurnOffNote' } );

		return out;
	}

	/* The buttons the renewal block of the Overview offers, as keys: pay (a link), restore (a posted form), restoreUrl (another shop's
	 * link), contact (a sentence only). */
	function renewalActions( r ) {
		var out = [];

		if ( r.pay_url ) {
			out.push( 'pay' );
		}
		if ( r.restore ) {
			out.push( 'restore' );
		}
		if ( r.restore_url ) {
			out.push( 'restoreUrl' );
		}
		if ( r.contact ) {
			out.push( 'contact' );
		}

		return out;
	}

	/* The fields a classic form post carries, in the order the handler reads them. */
	function formFields( post, what, extra ) {
		var fields = {};

		fields[ post.field ] = what;
		fields.license = String( post.license );
		fields._wpnonce = post.nonce;
		Object.keys( extra || {} ).forEach( function ( key ) {
			fields[ key ] = extra[ key ];
		} );

		return fields;
	}

	/* The same page, as an address: no query, no hash, no closing slash. */
	function pageOf( url ) {
		return String( url || '' )
			.split( '#' )[ 0 ]
			.split( '?' )[ 0 ]
			.replace( /\/$/, '' );
	}

	/* Did a posted form send the customer on to another page (the pay page after a restore)? Only when it said nothing of its own: a
	 * notice (a refusal) stays on the page it came from. reply: { url, text }. */
	function leaves( reply, from ) {
		return !! reply.url && ! reply.text && pageOf( reply.url ) !== pageOf( from );
	}

	/* Did a posted auto-renew form do what was asked? The classic page answers with a notice: an error notice is a refusal (such as "add a
	 * payment method first"), anything else means the switch is as asked. reply: { error, text }. Returns 'done' or 'refused'. */
	function renewResult( reply ) {
		return reply && reply.error ? 'refused' : 'done';
	}

	var api = {
		tabOf: tabOf,
		dataRoute: dataRoute,
		rowOf: rowOf,
		headStatus: headStatus,
		rowState: rowState,
		renewText: renewText,
		wait: wait,
		ttlText: ttlText,
		recordFields: recordFields,
		recordsShown: recordsShown,
		nsMode: nsMode,
		parseHosts: parseHosts,
		hostsProblem: hostsProblem,
		dnssecMode: dnssecMode,
		renewSentences: renewSentences,
		renewalActions: renewalActions,
		pageOf: pageOf,
		leaves: leaves,
		formFields: formFields,
		renewResult: renewResult
	};

	if ( 'undefined' !== typeof module && module.exports ) {
		module.exports = api;
	}

	root.bsV2DomLogic = api;
} )( 'undefined' !== typeof window ? window : globalThis );
