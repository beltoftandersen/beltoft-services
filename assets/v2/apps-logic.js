/* The decisions of the Apps area of the v2 dashboard that need no page: the address the data comes from, when an app is read again, and
 * where an Open button leads. apps.js draws; this file decides. No DOM, no network: the node check tests/js/v2-logic-check.js runs it as it is.
 */
( function ( root ) {
	'use strict';

	/* apps/<slug>/<more>: the page's data comes from apps/<slug>. */
	function dataRoute( route ) {
		return route.split( '/' ).slice( 0, 2 ).join( '/' );
	}

	/* The row of the list on screen that leads to the route (an app opened from the list is named before its data has come), or null. */
	function rowOf( body, route ) {
		var rows = body && 'apps_list' === body.name && body.data && Array.isArray( body.data.rows ) ? body.data.rows : [];
		var found = null;

		rows.forEach( function ( row ) {
			if ( row && row.route === route && 'string' === typeof row.name ) {
				found = row;
			}
		} );

		return found;
	}

	/* Milliseconds until an app is read again by itself, 0 for never: every five seconds while it is being set up or changed. */
	function wait( body ) {
		var head = ( body && body.live && body.live.head ) || {};
		var p = head.progress;

		return 'apps_page' === ( body && body.name ) && p && ( 'queued' === p.phase || 'running' === p.phase ) ? 5000 : 0;
	}

	/* The state in the head: the word the server gives and its tone. */
	function headStatus( head ) {
		return head ? { tone: head.tone || 'off', text: head.badge || '' } : { tone: 'off', text: '' };
	}

	/* The open route asked for its answer as JSON (the nonce goes in a header, never in the address): the address that holds the app's link. */
	function asJson( url ) {
		return String( url ) + ( -1 === String( url ).indexOf( '?' ) ? '?' : '&' ) + 'format=json';
	}

	/* Is the address one of this site (a path, or the site's own origin)? Without a page (the node cases) only a path is. */
	function sameSite( url ) {
		var text = String( url || '' );
		// In a page the address is read the way the browser reads it ("/\\other.site" is another site to a browser).
		if ( 'undefined' !== typeof location && location.origin && 'function' === typeof URL ) {
			try {
				return new URL( text, location.href ).origin === location.origin;
			} catch ( e ) {
				return false;
			}
		}
		return /^\/(?![\/\\])/.test( text ) && ! /[\t\n\r]/.test( text );
	}

	/* Where an Open button leads: a page inside the dashboard ( { route } ), another page of the site in the same window ( { href } ), the
	 * app itself in a new window through the open route ( { call, external: true }: the page calls it with the nonce in a header and sends
	 * the new window to the answer), or another address as it is ( { href, external: true } ). Null when the app cannot be opened. */
	function openTarget( open ) {
		if ( ! open ) {
			return null;
		}
		if ( open.internal ) {
			return open.route ? { route: open.route } : { href: open.url };
		}

		// The route of this site is called by the page; any other address is opened as it is.
		return sameSite( open.url ) ? { call: asJson( open.url ), external: true } : { href: open.url, external: true };
	}

	/* Where the name of an app in the list leads: the app's own page inside the dashboard when another plugin draws it (the same place its
	 * Open button leads to), else the app's page of this area. */
	function rowRoute( row, liveRow ) {
		var open = liveRow && liveRow.open;

		return ( open && open.route ) || ( row && row.route ) || '';
	}

	var api = {
		rowRoute: rowRoute,
		dataRoute: dataRoute,
		rowOf: rowOf,
		wait: wait,
		headStatus: headStatus,
		asJson: asJson,
		openTarget: openTarget
	};

	if ( 'undefined' !== typeof module && module.exports ) {
		module.exports = api;
	}

	root.bsV2AppsLogic = api;
} )( 'undefined' !== typeof window ? window : globalThis );
