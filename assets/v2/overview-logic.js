/* The decisions of the overview that need no page: where a line of the activity log leads, and how a page of the log joins the lines
 * already shown. overview.js draws; this file decides. No DOM, no network: the node check tests/js/v2-logic-check.js runs it as it is.
 */
( function ( root ) {
	'use strict';

	/* Where a line of the log leads inside the dashboard: the classic address of a service has the tab's address part in its path ("/servers/"),
	 * and routes says which of those tabs are views of the dashboard (address part => first segment of the route). The licence number is the
	 * second segment; every area accepts it. '' when the service has no page here (the line then keeps its own address). */
	function routeFor( url, id, routes ) {
		var path = String( url || '' )
			.replace( /^[a-z]+:\/\/[^/]+/i, '' )
			.split( '?' )[ 0 ];
		var best = '';

		if ( ! id || ! routes ) {
			return '';
		}
		Object.keys( routes ).forEach( function ( slug ) {
			if ( slug && path.indexOf( '/' + slug + '/' ) >= 0 && slug.length > best.length ) {
				best = slug;
			}
		} );

		return best ? routes[ best ] + '/' + id : '';
	}

	/* A next page of the log joined to what is shown: the first day of the new page continues the last day shown when it is the same day. */
	function mergeDays( have, more ) {
		var out = ( have || [] ).map( function ( day ) {
			return { day: day.day, label: day.label, lines: day.lines.slice() };
		} );

		( more || [] ).forEach( function ( day ) {
			var last = out[ out.length - 1 ];

			if ( last && last.day === day.day ) {
				last.lines = last.lines.concat( day.lines );
			} else {
				out.push( { day: day.day, label: day.label, lines: day.lines.slice() } );
			}
		} );

		return out;
	}

	/* The address of the next read of the log: how many lines, which service (0 for all) and, after the first page, the cursor. */
	function pageUrl( base, limit, service, cursor ) {
		return (
			base +
			'?limit=' +
			limit +
			'&service=' +
			encodeURIComponent( service || 0 ) +
			( cursor ? '&before=' + encodeURIComponent( cursor ) : '' )
		);
	}

	/* The numbers beside the menu: route => count; a route with no services has no number. */
	function menuCounts( counts ) {
		var out = {};

		Object.keys( counts || {} ).forEach( function ( route ) {
			if ( counts[ route ] > 0 ) {
				out[ route ] = counts[ route ];
			}
		} );

		return out;
	}

	var api = { routeFor: routeFor, mergeDays: mergeDays, pageUrl: pageUrl, menuCounts: menuCounts };

	if ( 'undefined' !== typeof module && module.exports ) {
		module.exports = api;
	}

	root.bsV2OverviewLogic = api;
} )( 'undefined' !== typeof window ? window : globalThis );
