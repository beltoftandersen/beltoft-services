/* The decisions of the step "Review and pay" (pay.js) that need no page: whether the shop's checkout may be shown in a frame, what a message of
 * the framed page is worth, when the frame may be taken away, and where the customer goes when the order is placed. No DOM: the node check
 * tests/js/v2-logic-check.js runs it as it is.
 */
( function ( root ) {
	'use strict';

	var MAX_HEIGHT = 6000;
	var MIN_HEIGHT = 120;
	/* The framed order received page tells the parent after its tracking ran (2.5 s at most); the frame is never taken away earlier than this
	   after the page was reached, even when it says nothing: a frame that goes away cancels what the page still sends. */
	var SETTLE_MS = 6000;
	/* After the step was closed with a payment submitted, the frame stays hidden and the dashboard keeps listening this long: a late
	   order received message still takes the customer to the service. */
	var LATE_MS = 90000;
	var ROUTE = /^[a-z0-9-]{1,80}(\/[a-z0-9-]{1,80}){0,2}$/;

	/* Is the answer of the order route one the frame may be used for? pay: { src, url, framed }; origin: the dashboard's own. */
	function canFrame( pay, origin ) {
		var url;

		if ( ! pay || true !== pay.framed || 'string' !== typeof pay.src || 'string' !== typeof pay.url || '' === pay.src ) {
			return false;
		}

		try {
			url = new URL( pay.src, origin );
		} catch ( e ) {
			return false;
		}

		return url.origin === origin && /^https?:$/.test( url.protocol );
	}

	/* The message of the framed checkout as { endpoint, height, order }, or null. ev: { origin, source, data }; only the dashboard's own origin
	   and the window of this frame are heard. */
	function read( ev, origin, source ) {
		var d;
		var height;

		if ( ! ev || ! origin || ev.origin !== origin || ! source || ev.source !== source ) {
			return null;
		}

		d = ev.data;

		if ( ! d || 'object' !== typeof d || 1 !== d.bsEmbed ) {
			return null;
		}

		height = Math.round( Number( d.height ) );

		return {
			endpoint: 'string' === typeof d.endpoint ? d.endpoint.slice( 0, 80 ) : '',
			height: height > 0 ? Math.min( Math.max( height, MIN_HEIGHT ), MAX_HEIGHT ) : 0,
			order: Math.max( 0, Math.round( Number( d.order ) ) || 0 ),
			step: 'string' === typeof d.step ? d.step.slice( 0, 40 ) : '',
			state: 'submitting' === d.state || 'idle' === d.state ? d.state : '',
			notices: Array.isArray( d.notices )
				? d.notices
						.map( function ( n ) {
							return n && 'string' === typeof n.text
								? n.text.slice( 0, 300 )
								: 'string' === typeof n
								? n.slice( 0, 300 )
								: '';
						} )
						.filter( Boolean )
						.slice( 0, 3 )
				: []
		};
	}

	/* What the dashboard does with a message: 'placed' (the order received page named the order: go on), 'size' (a page of the checkout
	   flow: size the frame) or 'ignore'. */
	function outcome( msg ) {
		if ( ! msg ) {
			return 'ignore';
		}

		if ( 'order-received' === msg.endpoint && msg.order > 0 ) {
			return 'placed';
		}

		// The checkout form was submitted (a charge may be running, a bank check open) or is idle again.
		if ( 'checkout' === msg.endpoint && '' !== msg.state ) {
			return 'state';
		}

		// The checkout went back to its billing step (data missing or refused): the frame never shows it.
		if ( 'checkout' === msg.endpoint && 'billing' === msg.step ) {
			return 'billing';
		}

		return /^(checkout|order-pay|order-received)$/.test( msg.endpoint ) ? 'size' : 'ignore';
	}

	/* How long to wait before the "did not load" line (frame silent): a page never reached is told after 10 s; once the order received page
	   was reached the frame stays at least SETTLE_MS from then. reached: ms timestamp of the order received page, or 0. */
	function failAfter( reached, now ) {
		return reached > 0 ? Math.max( 0, reached + SETTLE_MS - now ) : 10000;
	}

	/* Are the saved billing details complete? pay.billing is PayStep::billing(); anything else is taken as not complete. */
	function billingComplete( pay ) {
		return !! ( pay && pay.billing && true === pay.billing.complete );
	}

	/* The one line of the billing name and address in use: the lines of the server joined, or ''. */
	function billingLine( pay ) {
		var lines = pay && pay.billing && Array.isArray( pay.billing.lines ) ? pay.billing.lines : [];

		return lines
			.filter( function ( l ) {
				return 'string' === typeof l && '' !== l;
			} )
			.join( ', ' );
	}

	/* May Back close the step now? Not while a payment is being submitted. */
	function backAllowed( submitting ) {
		return true !== submitting;
	}

	/* What the browser's Back does while the step has its own history entry: 'ignore' when the step is not open, 'stay' while a payment is
	   being submitted (the entry is put back), else 'close' (the choices come back, as the step's own Back button does). */
	function popAction( open, submitting ) {
		if ( true !== open ) {
			return 'ignore';
		}

		return backAllowed( submitting ) ? 'close' : 'stay';
	}

	/* How the step is closed: 'hide' when a payment was submitted at any time (the frame stays and listens for LATE_MS), else 'remove'. */
	function closeMode( submitted ) {
		return true === submitted ? 'hide' : 'remove';
	}

	/* May a new step be opened? Not while an earlier one still waits for its payment (open: it is on the page; text: its own "Payment in progress.").
	   Returns { refused, text }: the page tells the customer the text and opens nothing. */
	function startCheck( open, text ) {
		return { refused: true === open, text: true === open && 'string' === typeof text ? text : '' };
	}

	/* The route to go to: the one the server named for the order when it is a plain dashboard route, else the list of the area. */
	function target( answer, fallback ) {
		var route = answer && 'string' === typeof answer.route ? answer.route : '';

		return ROUTE.test( route ) ? route : fallback;
	}

	var api = {
		backAllowed: backAllowed,
		closeMode: closeMode,
		startCheck: startCheck,
		popAction: popAction,
		billingComplete: billingComplete,
		billingLine: billingLine,
		canFrame: canFrame,
		read: read,
		outcome: outcome,
		failAfter: failAfter,
		target: target,
		SETTLE_MS: SETTLE_MS,
		LATE_MS: LATE_MS
	};

	if ( 'undefined' !== typeof module && module.exports ) {
		module.exports = api;
	}

	root.bsV2PayLogic = api;
} )( 'undefined' !== typeof window ? window : globalThis );
