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
			notices: notices
		};
	}

	/* Whether the embedded page has left the form it was opened for (a redirect after success or a cancel): the page it shows now is another
	 * account page. msg is the result of read(); stay is the endpoint of the form. */
	function left( msg, stay ) {
		return !! msg && '' !== msg.endpoint && msg.endpoint !== stay;
	}

	var api = { read: read, left: left };

	if ( 'undefined' !== typeof module && module.exports ) {
		module.exports = api;
	}

	root.bsV2EmbedLogic = api;
} )( 'undefined' !== typeof window ? window : globalThis );
