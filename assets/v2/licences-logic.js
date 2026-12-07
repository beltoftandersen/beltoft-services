/* The decisions of the Server licences area of the v2 dashboard that need no page: the address the data comes from, when a licence is read
 * again, what the change-address form offers and sends. licences.js draws; this file decides. No DOM, no network: the node check
 * tests/js/v2-logic-check.js runs it as it is.
 */
( function ( root ) {
	'use strict';

	/* licences/<slug>/<more>: the page's data comes from licences/<slug>. */
	function dataRoute( route ) {
		return route.split( '/' ).slice( 0, 2 ).join( '/' );
	}

	/* The row of the list on screen that leads to the route (a licence opened from the list is named before its data has come), or null. */
	function rowOf( body, route ) {
		var rows = body && 'licences_list' === body.name && body.data && Array.isArray( body.data.rows ) ? body.data.rows : [];
		var found = null;

		rows.forEach( function ( row ) {
			if ( row && row.route === route && 'string' === typeof row.name ) {
				found = row;
			}
		} );

		return found;
	}

	/* Milliseconds until a licence is read again by itself, 0 for never: every five seconds while the server says something is going on (the
	 * change of the address runs as a job). */
	function wait( body ) {
		var head = ( body && body.live && body.live.head ) || {};
		var p = head.progress;

		return 'licences_page' === ( body && body.name ) && p && ( 'queued' === p.phase || 'running' === p.phase ) ? 5000 : 0;
	}

	/* The state in the head: the word the server gives and its tone. */
	function headStatus( head ) {
		return head ? { tone: head.tone || 'off', text: head.badge || '' } : { tone: 'off', text: '' };
	}

	/* What the change-address form lets the customer pick: their own servers first, then "another server" (the address is typed). */
	function sources( move, otherLabel ) {
		return ( move.own || [] ).concat( [ { value: 'other', label: otherLabel } ] );
	}

	/* The address field is needed for another server only (a server of the customer's own has its address). */
	function needsAddress( source ) {
		return 'other' === source;
	}

	/* Why the form is not sent, as a key of the words, or '' when it can be. The server checks the address again. */
	function problem( source, ip ) {
		return needsAddress( source ) && '' === String( ip || '' ).trim() ? 'licNoIp' : '';
	}

	/* What the change-address action sends. */
	function moveArgs( source, ip ) {
		return { source: source, ip: needsAddress( source ) ? String( ip || '' ).trim() : '' };
	}

	var api = {
		dataRoute: dataRoute,
		rowOf: rowOf,
		wait: wait,
		headStatus: headStatus,
		sources: sources,
		needsAddress: needsAddress,
		problem: problem,
		moveArgs: moveArgs
	};

	if ( 'undefined' !== typeof module && module.exports ) {
		module.exports = api;
	}

	root.bsV2LicencesLogic = api;
} )( 'undefined' !== typeof window ? window : globalThis );
