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

	// -- DNS records: the same shapes the classic editor (assets/dns-editor.js) works with. The server (Records, RecordRoutes) is the judge of every
	// value; this only decides what is worth sending and builds the request the classic script builds. A node check compares the lists below
	// with the ones in the classic script, so they cannot drift apart unseen.

	var TYPES = [ 'A', 'AAAA', 'CNAME', 'MX', 'TXT', 'SRV', 'CAA' ];
	var EXTRAS = { MX: [ 'priority' ], SRV: [ 'priority', 'weight', 'port' ], CAA: [ 'flag', 'tag' ] };
	var TAGS = [ 'issue', 'issuewild', 'iodef' ];
	var TTLS = [ 60, 300, 3600, 14400, 86400 ];

	function present( value ) {
		return undefined !== value && null !== value && '' !== value;
	}

	/* The number fields and the tag a type takes, in the order they are said ([] for a type with none). */
	function extraKeys( type ) {
		return EXTRAS[ type ] || [];
	}

	/* The value of a record the way DNS people read it: "10 mail.example.com", "10 5 5060 sip.example.com", '0 issue "letsencrypt.org"'. */
	function recordValue( row ) {
		var parts = extraKeys( row.type )
			.map( function ( key ) {
				return row[ key ];
			} )
			.filter( present );

		parts.push( 'CAA' === row.type ? '"' + row.value + '"' : row.value );

		return parts.join( ' ' );
	}

	/* A record name as the editor holds it: lower case, no closing dot, '@' for the zone itself, the zone cut off a name inside it. */
	function normName( name, zone ) {
		var n = String( name || '' )
			.trim()
			.toLowerCase()
			.replace( /\.$/, '' );
		var z = String( zone || '' ).toLowerCase();

		if ( '' === n || n === z ) {
			return '@';
		}
		if ( z && n.slice( -( z.length + 1 ) ) === '.' + z ) {
			return n.slice( 0, -( z.length + 1 ) );
		}

		return n;
	}

	/* The set a record belongs to: its name and type. */
	function setKey( row, zone ) {
		return normName( row.name, zone ) + '|' + String( row.type ).toUpperCase();
	}

	/* The rows as the table holds them: names normalised, the zone itself first, then by name, type and the order the server gave. */
	function sortRows( rows, zone ) {
		return rows
			.map( function ( row, i ) {
				return { row: Object.assign( {}, row, { name: normName( row.name, zone ) } ), i: i };
			} )
			.sort( function ( a, b ) {
				var an = a.row.name;
				var bn = b.row.name;

				if ( an !== bn ) {
					if ( '@' === an ) {
						return -1;
					}
					if ( '@' === bn ) {
						return 1;
					}

					return an < bn ? -1 : 1;
				}
				if ( a.row.type !== b.row.type ) {
					return a.row.type < b.row.type ? -1 : 1;
				}

				return a.i - b.i;
			} )
			.map( function ( item ) {
				return item.row;
			} );
	}

	/* How many records share this record's name and type: a set of several keeps its name and type. */
	function setSize( rows, zone, row ) {
		var key = setKey( row, zone );

		return rows.filter( function ( r ) {
			return setKey( r, zone ) === key;
		} ).length;
	}

	/* The TTL choices: the five of the classic editor, and the record's own when it is another number. */
	function ttlChoices( current ) {
		var list = TTLS.slice();
		var n = parseInt( current, 10 );

		if ( n && -1 === list.indexOf( n ) ) {
			list.push( n );
			list.sort( function ( a, b ) {
				return a - b;
			} );
		}

		return list;
	}

	/* What the customer typed, as a record, or the word key of why it is not worth sending. vals: strings by field name (name, type, ttl,
	 * value, priority, weight, port, flag, tag). Only the plain shape: an empty value, a number field that is not whole digits. The
	 * server judges everything else (an address, a host name, the length of a text). */
	function readValues( vals, zone ) {
		var type = String( vals.type || '' );
		var row = {
			name: normName( vals.name, zone ),
			type: type,
			ttl: parseInt( vals.ttl, 10 ) || 3600,
			value: String( vals.value || '' ).trim()
		};
		var problem = '' === row.value ? 'dnsNeedValue' : '';

		extraKeys( type ).forEach( function ( key ) {
			var text = String( undefined === vals[ key ] ? '' : vals[ key ] ).trim();

			if ( 'tag' === key ) {
				row.tag = text;

				return;
			}
			if ( ! /^\d+$/.test( text ) ) {
				problem = problem || 'dnsNeedNumber';

				return;
			}
			row[ key ] = parseInt( text, 10 );
		} );

		return { row: row, problem: problem };
	}

	/* A record as the routes take it; withTtl for the rows the customer saw (the route compares them). */
	function payload( row, withTtl ) {
		var out = { value: String( row.value ) };

		extraKeys( row.type ).forEach( function ( key ) {
			out[ key ] = 'tag' === key ? String( row.tag ) : parseInt( row[ key ], 10 );
		} );
		if ( withTtl ) {
			out.ttl = parseInt( row.ttl, 10 ) || 3600;
		}

		return out;
	}

	function inSet( rows, zone, key ) {
		return rows.filter( function ( r ) {
			return setKey( r, zone ) === key;
		} );
	}

	/* The request that saves a record: original is the row being changed (null for a new one), next is readValues().row. A new name or
	 * type moves the set (it has the one record); else the set at that name and type is sent whole, with the rows the customer saw as
	 * `expect`, so the route can refuse a set that changed meanwhile. Returns { method, path, body, keys: the sets the answer replaces }. */
	function saveRequest( zone, rows, original, next ) {
		var nextKey = setKey( next, zone );
		var oldKey = original ? setKey( original, zone ) : null;
		var seen;
		var records = [];
		var placed = false;

		function enc( row ) {
			return encodeURIComponent( row.type ) + '/' + encodeURIComponent( row.name );
		}
		if ( ! original || oldKey === nextKey ) {
			seen = inSet( rows, zone, nextKey );
			seen.forEach( function ( row ) {
				if ( original && row === original ) {
					records.push( payload( next, false ) );
					placed = true;
				} else {
					records.push( payload( row, false ) );
				}
			} );
			if ( ! placed ) {
				records.push( payload( next, false ) );
			}

			return {
				method: 'PUT',
				path: enc( next ),
				body: {
					ttl: next.ttl,
					records: records,
					expect: seen.map( function ( row ) {
						return payload( row, true );
					} )
				},
				keys: [ nextKey ]
			};
		}

		return {
			method: 'PUT',
			path: enc( original ),
			body: {
				ttl: next.ttl,
				records: [ payload( next, false ) ],
				expect: inSet( rows, zone, oldKey ).map( function ( row ) {
					return payload( row, true );
				} ),
				new_name: next.name,
				new_type: next.type
			},
			keys: [ oldKey, nextKey ]
		};
	}

	/* The request that deletes one record: the whole set when it is the only one, else the set without it. */
	function deleteRequest( zone, rows, row ) {
		var key = setKey( row, zone );
		var set = inSet( rows, zone, key );
		var path = encodeURIComponent( row.type ) + '/' + encodeURIComponent( row.name );

		if ( set.length > 1 ) {
			return {
				method: 'PUT',
				path: path,
				body: {
					ttl: parseInt( row.ttl, 10 ) || 3600,
					records: set
						.filter( function ( r ) {
							return r !== row;
						} )
						.map( function ( r ) {
							return payload( r, false );
						} ),
					expect: set.map( function ( r ) {
						return payload( r, true );
					} )
				},
				keys: [ key ]
			};
		}

		return { method: 'DELETE', path: path, body: null, keys: [ key ] };
	}

	/* The table after a change: the sets the request named are replaced by the rows the route answered with. */
	function mergeRows( zone, rows, keys, returned ) {
		return sortRows(
			rows
				.filter( function ( r ) {
					return -1 === keys.indexOf( setKey( r, zone ) );
				} )
				.concat( returned || [] ),
			zone
		);
	}

	/* Where a record stands in the table (name and type), -1 when it is not there. */
	function positionOf( rows, row ) {
		var at = -1;

		rows.forEach( function ( r, i ) {
			if ( -1 === at && r.name === row.name && r.type === row.type ) {
				at = i;
			}
		} );

		return at;
	}

	/* What a feature says about a record before it is deleted (an email domain uses MX, SPF and DKIM), '' for nothing. */
	function noteFor( notes, row, zone ) {
		var text = '';

		( notes || [] ).forEach( function ( note ) {
			if (
				! text &&
				note.name === normName( row.name, zone ) &&
				String( note.type ).toUpperCase() === String( row.type ).toUpperCase() &&
				( ! note.match ||
					0 ===
						String( row.value || '' )
							.toLowerCase()
							.indexOf( String( note.match ).toLowerCase() ) )
			) {
				text = note.text;
			}
		} );

		return text;
	}

	/* The field a refusal belongs to, by the code the route gave ('' when it is about the change as a whole). */
	function fieldOfCode( code ) {
		if ( /^(bad_ip|bad_txt|bad_target|bad_number|bad_caa|bad_record)$/.test( code ) ) {
			return 'value';
		}

		return /^(bad_name|outside_zone|cname_apex|cname_conflict)$/.test( code ) ? 'name' : '';
	}

	/* The words of a refused change: the route's own text when it gave one (a bad value, a set that changed, a pause, the limit), else the
	 * line for a call that did not get through. */
	function replyProblem( words, reply ) {
		if ( reply && reply.expired ) {
			return words.expired;
		}
		if ( reply && reply.data && 'string' === typeof reply.data.message && '' !== reply.data.message ) {
			return reply.data.message;
		}

		return words.dnsNetwork;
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
		TYPES: TYPES,
		EXTRAS: EXTRAS,
		TAGS: TAGS,
		TTLS: TTLS,
		extraKeys: extraKeys,
		recordValue: recordValue,
		normName: normName,
		setKey: setKey,
		sortRows: sortRows,
		setSize: setSize,
		ttlChoices: ttlChoices,
		readValues: readValues,
		saveRequest: saveRequest,
		deleteRequest: deleteRequest,
		mergeRows: mergeRows,
		positionOf: positionOf,
		noteFor: noteFor,
		fieldOfCode: fieldOfCode,
		replyProblem: replyProblem,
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
