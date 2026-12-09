/* The decisions of the server section of the v2 dashboard that need no page: which words a refused call gets, how a followed job ends,
 * when a server is read again, which system an app needs. servers.js and the tab scripts draw; this file decides. No DOM, no network: the
 * node check tests/js/v2-logic-check.js runs it as it is.
 */
( function ( root ) {
	'use strict';

	/* A text with %s, %d, %1$s placeholders, filled in order. */
	function fill( text, a, b ) {
		var n = 0;
		var parts = [ a, b ];

		return String( text || '' ).replace( /%(\d\$)?[sd]/g, function () {
			var part = parts[ n ];

			n += 1;

			return undefined === part ? '' : String( part );
		} );
	}

	/* The words for a refused call: the server's own text for a 422 or a 409, else a fixed line (fallback: the caller's own last line).
	 * words: { expired, tooMany, refused, failed }. */
	function problem( words, reply, fallback ) {
		if ( reply.expired ) {
			return words.expired;
		}
		if ( 429 === reply.status ) {
			// A limit that says when it works again (the Check now gap of the mail and app pages) gives its own words.
			return reply.data && reply.data.next && 'string' === typeof reply.data.message && reply.data.message
				? reply.data.message
				: words.tooMany;
		}
		if ( 403 === reply.status ) {
			return words.refused;
		}
		if ( reply.data && 'string' === typeof reply.data.message && ( 422 === reply.status || 409 === reply.status ) ) {
			return reply.data.message;
		}

		return fallback || words.failed;
	}

	/* How a followed job ends. result is what the job recorded, or null when the wait ran out: that is not an answer, so nothing is
	 * claimed. Returns { tone: info|fail|done, text, ok }. opts: { done, failed, jobWords }; words: { queued, failed, done }. */
	function outcome( result, opts, words ) {
		if ( null === result || undefined === result ) {
			return { tone: 'info', text: words.queued, ok: false };
		}
		if ( ! result.ok ) {
			return { tone: 'fail', text: result.text || opts.failed || words.failed, ok: false };
		}

		return { tone: 'done', text: ( opts.jobWords && result.text ) || opts.done || words.done, ok: true };
	}

	/* servers/<slug>/<tab>: the tab of an address (overview when there is none) and the route its data comes from. */
	function tabOf( route ) {
		var parts = route.split( '/' );

		return parts.length > 2 ? parts[ 2 ] : 'overview';
	}

	/* The row of the list on screen that leads to the route (a server opened from the list is named before its data has come), or null. */
	function rowOf( body, route ) {
		var rows = body && 'servers' === body.name && body.data && Array.isArray( body.data.rows ) ? body.data.rows : [];
		var found = null;
		rows.forEach( function ( row ) {
			if ( row && row.route === route && 'string' === typeof row.name ) {
				found = row;
			}
		} );
		return found;
	}

	function dataRoute( route ) {
		return route.split( '/' ).slice( 0, 2 ).join( '/' );
	}

	/* Milliseconds until a server is read again by itself, 0 for never: every five seconds while it works, else what the open tab asks for
	 * (paneWait: the tab's own wait for its pane, or null). */
	function wait( body, tab, paneWait ) {
		var live = body.live || {};
		var pane = body.data && body.data.panes ? body.data.panes[ tab ] : null;

		if ( 'server' !== body.name ) {
			return 0;
		}
		if ( ( live.head && live.head.busy ) || ( live.server && 'busy' === live.server.tone ) ) {
			return 5000;
		}

		return pane && paneWait ? paneWait( pane ) : 0;
	}

	/* The system to switch to when the chosen app does not run on the chosen one: the first system of the first family the app lists.
	 * wanted: the app's families (none: any system fits); family: the chosen system's; options: [{ id, family }]. Null: stay. */
	function systemFor( wanted, family, options ) {
		var to = null;

		if ( ! wanted.length || wanted.indexOf( family ) >= 0 ) {
			return null;
		}

		wanted.forEach( function ( name ) {
			options.forEach( function ( option ) {
				if ( ! to && option.family === name ) {
					to = option;
				}
			} );
		} );

		return to;
	}

	/* Does the chosen app run on the chosen system? An app that lists no family runs on all; a system without a family is not judged. */
	function runsOn( wanted, family ) {
		return ! wanted.length || ! family || wanted.indexOf( family ) >= 0;
	}

	/* The state of a row in a narrow cell: the short word when the live part has one (an app that is not ready has a long sentence), and the
	   sentence as the hint of the cell; else the state itself. live: Servers::live(). */
	function listState( live ) {
		var l = live || {};

		if ( l.short ) {
			return { text: String( l.short ), hint: String( l.state || '' ) };
		}

		return { text: String( l.state || '' ), hint: '' };
	}

	/* The word beside a step of the first-run list: a finished step says its word on screen (the colour alone does not say it); every other
	 * step keeps its word for a screen reader. step: { status, status_label }. */
	function stepWord( step ) {
		return { text: String( ( step && step.status_label ) || '' ), visible: !! step };
	}

	/* How far the steps are, in per cent, for the bar: a finished step counts whole, the one at work half. */
	function stepShare( steps ) {
		var list = steps || [];
		var sum = 0;

		list.forEach( function ( x ) {
			sum += 'done' === x.status ? 1 : 'current' === x.status ? 0.5 : 0;
		} );

		return list.length ? Math.round( ( sum / list.length ) * 100 ) : 0;
	}

	/* What the server list shows: 'empty' (the sentence that there are no servers) only when there is neither a server nor another license of
	 * the tab (a kept app license); 'others' alone when there is no server; else 'table', with the others below it. */
	function listShape( rows, others ) {
		var r = ( rows || [] ).length;
		var o = ( others || [] ).length;

		if ( ! r && ! o ) {
			return 'empty';
		}

		return r ? ( o ? 'table+others' : 'table' ) : 'others';
	}

	var api = {
		listShape: listShape,
		stepWord: stepWord,
		stepShare: stepShare,
		listState: listState,
		fill: fill,
		problem: problem,
		outcome: outcome,
		tabOf: tabOf,
		rowOf: rowOf,
		dataRoute: dataRoute,
		wait: wait,
		systemFor: systemFor,
		runsOn: runsOn
	};

	if ( 'undefined' !== typeof module && module.exports ) {
		module.exports = api;
	}

	root.bsV2ServerLogic = api;
} )( 'undefined' !== typeof window ? window : globalThis );
