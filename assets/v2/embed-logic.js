/* The decisions of ui.embed (a classic page shown in a frame of the dashboard) that need no page. The embedded page tells its parent with
 * postMessage, as { bsEmbed: 1, type: 'page', endpoint, height, notices: [ { kind, text } ] }. The parent trusts a message only when it
 * comes from its own origin AND from the window of its own frame. No DOM: the node check tests/js/v2-logic-check.js runs it as it is.
 */
( function ( root ) {
	'use strict';

	var MAX_HEIGHT = 6000;
	var MIN_HEIGHT = 120;

	/* The message of the embedded page as { endpoint, height, notices }, or null when it is not one the frame may act on. ev: { origin, source,
	 * data }; origin is the dashboard's own; source is the window of the frame. */
	function read( ev, origin, source ) {
		var d;
		var height;
		var notices = [];

		if ( ! ev || ! origin || ev.origin !== origin || ! source || ev.source !== source ) {
			return null;
		}

		d = ev.data;

		if ( ! d || 'object' !== typeof d || 1 !== d.bsEmbed || 'page' !== d.type ) {
			return null;
		}

		height = Math.round( Number( d.height ) );

		if ( Array.isArray( d.notices ) ) {
			d.notices.slice( 0, 5 ).forEach( function ( n ) {
				if ( n && 'string' === typeof n.text && '' !== n.text.trim() ) {
					notices.push( { kind: 'error' === n.kind ? 'error' : 'ok', text: n.text.trim().slice( 0, 400 ) } );
				}
			} );
		}

		return {
			endpoint: 'string' === typeof d.endpoint ? d.endpoint.slice( 0, 80 ) : '',
			height: height > 0 ? Math.min( Math.max( height, MIN_HEIGHT ), MAX_HEIGHT ) : 0,
			modalTop: Number.isFinite( Number( d.modalTop ) ) && Number( d.modalTop ) >= 0 ? Math.min( Math.round( Number( d.modalTop ) ), MAX_HEIGHT ) : -1,
			notices: notices
		};
	}

	/* Whether the embedded page has left the form it was opened for (a redirect after success or a cancel): the page it shows now is another
	 * account page. msg is the result of read(); stay is the endpoint of the form. */
	function left( msg, stay ) {
		return !! msg && '' !== msg.endpoint && msg.endpoint !== stay;
	}

	/* Whether the parent should scroll the frame's modal into view: a modal has opened, or a step of it changed where its top is. prev and now are
	 * modalTop values (-1 for none). */
	function scrollModal( prev, now ) {
		return now >= 0 && now !== prev;
	}

	/* The account base of a frame's address: its path without the last segment ('/en/my-account/security/' gives '/en/my-account/'). */
	function base( src ) {
		var path = String( src || '' ).split( '#' )[ 0 ].split( '?' )[ 0 ];
		var parts = path.replace( /^[a-z]+:\/\/[^/]+/i, '' ).split( '/' ).filter( function ( s ) { return '' !== s; } );

		parts.pop();

		return parts.length ? '/' + parts.join( '/' ) + '/' : '';
	}

	/* Whether the frame shows a page that is not under the account base (the wizard or the shop sent it somewhere else): then it is no form of
	 * the dashboard any more. An unreadable location (another origin) counts as strayed; about:blank is not a page yet. */
	function strayed( path, accountBase ) {
		if ( null === path || undefined === path ) {
			return true;
		}

		if ( 'about:blank' === path || '' === accountBase ) {
			return false;
		}

		return 0 !== String( path ).indexOf( accountBase );
	}

	/* Whether a page of the frame never told its parent it is there: no message arrived since the previous load of the frame. */
	function silent( lastMsgAt, prevLoadAt ) {
		return ! ( lastMsgAt > prevLoadAt );
	}

	var api = { read: read, left: left, base: base, strayed: strayed, silent: silent, scrollModal: scrollModal };

	if ( 'undefined' !== typeof module && module.exports ) {
		module.exports = api;
	}

	root.bsV2EmbedLogic = api;
} )( 'undefined' !== typeof window ? window : globalThis );
