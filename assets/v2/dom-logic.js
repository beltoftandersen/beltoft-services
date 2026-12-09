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

		// An expired registration is red, as the classic list prints it.
		return { tone: l && l.expired ? 'bad' : l ? l.tone : 'off', text: l ? l.state : '' };
	}

	/* What the column "Registered until" says: the date the registration ends, always (the renewal line of the subscription is another date
	 * and says nothing about the registration); an expired domain says when it expired, a row with no registration date (DNS hosting) nothing. */
	function renewText( row, live ) {
		var l = live && live[ row.id ] ? live[ row.id ] : null;

		if ( l && l.expired && l.renews ) {
			return l.renews;
		}

		// A DNS-only domain has no registration with us, so no date: the cell stays empty (the subscription's renewal is not a registered-until date).
		return row.expires || '';
	}

	/* The shared back-off (poll-logic.js), which loads before this file in the page and is required here by the node check. */
	var poll = root.bsV2Poll || ( 'undefined' !== typeof require ? require( './poll-logic.js' ) : null );

	/* Milliseconds until a domain is read again by itself, 0 for never: every five seconds while a job runs on it; while it is set up (a
	 * transfer can take days) every five seconds for two minutes, then every 30 s, and after ten minutes every two minutes. now is for the check. */
	function wait( body, route, now ) {
		var head = ( body.live || {} ).head || {};
		var key = 'dom:' + ( 'string' === typeof route ? route : '' ) + ( body.data && body.data.name ? ':' + body.data.name : '' );

		if ( 'domain' !== body.name ) {
			return 0;
		}

		if ( head.busy ) {
			poll.stop( key );

			return 5000;
		}

		return head.group && 'getting-ready' === head.group ? poll.interval( key, 5000, now ) : poll.stop( key );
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
		var field = '' === row.value ? 'value' : '';

		extraKeys( type ).forEach( function ( key ) {
			var text = String( undefined === vals[ key ] ? '' : vals[ key ] ).trim();

			if ( 'tag' === key ) {
				row.tag = text;

				return;
			}
			if ( ! /^\d+$/.test( text ) ) {
				problem = problem || 'dnsNeedNumber';
				field = field || key;

				return;
			}
			row[ key ] = parseInt( text, 10 );
		} );

		return { row: row, problem: problem, field: field };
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

		if ( d.expired ) {
			return [ { key: 'renewExpired' } ];
		}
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

	// -- zone file import (DNS records tab) and the transfer steps ---------------------------------------------------

	var MAX_ZONE_BYTES = 100 * 1024;

	/* Is a chosen zone file worth reading? The classic scripts' tests, in the same order: size, then the kind of file, then (after it is read)
	 * whether it is text. file: { size, name, type }; text: the file's text or null. Returns a word key of the page, or ''. */
	function zoneFileProblem( file, text ) {
		var name = String( file.name || '' ).toLowerCase();
		var type = String( file.type || '' );

		if ( file.size > MAX_ZONE_BYTES ) {
			return 'zoneTooLarge';
		}
		if ( '' !== type && 0 !== type.indexOf( 'text/' ) ) {
			return 'zoneNotText';
		}
		if ( ! /\.(txt|zone|bind|db|dns)$|^[^.]*$/.test( name ) ) {
			return 'zoneNotText';
		}
		if ( null !== text && /[\u0000-\u0008\u000E-\u001F]/.test( text ) ) {
			return 'zoneNotText';
		}

		return '';
	}

	/* The import preview: how many sets would change something (a set that is the same changes nothing), so "Add these records" shows only
	 * when there is something to add. data: the dns-import answer. */
	function importChanges( data ) {
		return ( ( data && data.sets ) || [] ).filter( function ( set ) {
			return 'same' !== set.status;
		} ).length;
	}

	/* A claim that is over is not shown: nothing is left to do for it. */
	function claimFinished( claim ) {
		return 'consumed' === claim.status || 'expired' === claim.status || 'cancelled' === claim.status;
	}

	function claimValid( claim ) {
		return !! claim && 'object' === typeof claim && 'number' === typeof claim.id && 'string' === typeof claim.status;
	}

	function recordKey( row ) {
		return [ String( row.name || '' ).toLowerCase(), String( row.type || '' ).toUpperCase(), String( row.value || '' ) ].join( '|' );
	}

	/* The rows of a claim to bring over: the scan, the zone file and a saved draft, each name, type and value once. */
	function claimRows( claim ) {
		var seen = {};
		var out = [];

		[ claim.scan || [], ( claim.zone_file && claim.zone_file.records ) || [], claim.draft_records || [] ].forEach( function ( list ) {
			list.forEach( function ( row ) {
				var key = recordKey( row );

				if ( ! seen[ key ] ) {
					seen[ key ] = true;
					out.push( { key: key, row: row } );
				}
			} );
		} );

		return out;
	}

	/* The value of a row as the customer reads it: the numbers of an MX, SRV or CAA record first. */
	function claimValue( row ) {
		var parts = [];

		if ( 'MX' === row.type ) {
			parts.push( row.priority );
		}
		if ( 'SRV' === row.type ) {
			parts.push( row.priority, row.weight, row.port );
		}
		if ( 'CAA' === row.type ) {
			parts.push( row.flag, row.tag );
		}
		parts.push( row.value );

		return parts
			.filter( function ( part ) {
				return undefined !== part && null !== part && '' !== part;
			} )
			.join( ' ' );
	}

	/* The name of the proof record as most DNS panels want it: without the domain at its end, which they add themselves. */
	function claimHost( claim ) {
		var full = claim.txt_name || '';
		var tail = '.' + claim.domain;

		return full.slice( -tail.length ) === tail ? full.slice( 0, -tail.length ) : full;
	}

	/* The rows to send on: the ticked ones. off is the set of keys the customer unticked. */
	function chosenRows( rows, off ) {
		return rows.filter( function ( item ) {
			return ! off[ item.key ];
		} );
	}

	/* Are the ticked rows already what the claim saved? Then nothing needs saving before the checkout. */
	function unsavedRows( rows, off, claim ) {
		var chosen = chosenRows( rows, off );
		var saved = {};

		( claim.draft_records || [] ).forEach( function ( row ) {
			saved[ recordKey( row ) ] = true;
		} );

		return chosen.length === Object.keys( saved ).length &&
			chosen.every( function ( item ) {
				return saved[ item.key ];
			} )
			? null
			: chosen.map( function ( item ) {
					return item.row;
			  } );
	}

	/* Which block of a claim is drawn: its status decides. */
	function claimStep( claim ) {
		return { pending: 'pending', checking: 'checking', verified: 'verified', support: 'support' }[ claim.status ] || '';
	}

	/* A transfer or adopt step: which of its forms are drawn. The pane says the step; the transfer step 'copy' offers Check now only while the
	 * order waits for the name servers, 'registry' only while the registry can be asked. */
	function transferForms( t ) {
		var out = [];

		if ( ! t ) {
			return out;
		}
		if ( 'review' === t.step && t.dns_tab ) {
			out.push( 'dnsLink' );
		}
		if ( 'copy' === t.step && t.waiting ) {
			out.push( 'check' );
		}
		if ( 'registry' === t.step && t.registry ) {
			out.push( 'registry' );
		}

		return out;
	}

	/* The body of a transfer-code replacement or a posted step: trimmed, and empty is refused before the route is asked. */
	function codeProblem( code ) {
		return '' === String( code || '' ).trim() ? 'transferNeedCode' : '';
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
		renewResult: renewResult,
		MAX_ZONE_BYTES: MAX_ZONE_BYTES,
		zoneFileProblem: zoneFileProblem,
		importChanges: importChanges,
		claimFinished: claimFinished,
		claimValid: claimValid,
		recordKey: recordKey,
		claimRows: claimRows,
		claimValue: claimValue,
		claimHost: claimHost,
		chosenRows: chosenRows,
		unsavedRows: unsavedRows,
		claimStep: claimStep,
		transferForms: transferForms,
		codeProblem: codeProblem
	};

	if ( 'undefined' !== typeof module && module.exports ) {
		module.exports = api;
	}

	root.bsV2DomLogic = api;
} )( 'undefined' !== typeof window ? window : globalThis );
