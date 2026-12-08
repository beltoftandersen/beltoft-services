/* How long a view that waits for something slow (a transfer, a mail domain being set up) waits before it reads itself again. A wait that
 * lasts days must not read every few seconds: the first two minutes the base wait, then 30 seconds, and after ten minutes two minutes. No DOM,
 * no network: the node check tests/js/v2-logic-check.js runs it as it is. The clock of a key starts at its first call and is forgotten by
 * stop(), which the caller calls when the view no longer waits.
 */
( function ( root ) {
	'use strict';

	if ( root.bsV2Poll ) {
		return;
	}

	var STEPS = [ { until: 120000, ms: 0 }, { until: 600000, ms: 30000 }, { until: Infinity, ms: 120000 } ];
	var since = {};

	/* The wait for key at time now (ms; the clock when left out): base for two minutes, then 30 s, then 120 s. */
	function interval( key, base, now ) {
		var t = 'number' === typeof now ? now : Date.now();
		var i;

		if ( undefined === since[ key ] ) {
			since[ key ] = t;
		}

		for ( i = 0; i < STEPS.length; i++ ) {
			if ( t - since[ key ] < STEPS[ i ].until ) {
				return STEPS[ i ].ms || base;
			}
		}

		return base;
	}

	/* The view of key waits no more: its clock starts again next time. Always gives 0, so a caller can return it. */
	function stop( key ) {
		delete since[ key ];

		return 0;
	}

	var api = { interval: interval, stop: stop };

	if ( 'undefined' !== typeof module && module.exports ) {
		module.exports = api;
	}

	root.bsV2Poll = api;
} )( 'undefined' !== typeof window ? window : globalThis );
