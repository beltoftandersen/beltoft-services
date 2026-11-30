/* The decisions of the App tab and of the app choice in the Reinstall form that need no page. app-tab.js draws; this file decides. No DOM:
 * the node check tests/js/v2-logic-check.js runs it as it is.
 */
( function ( root ) {
	'use strict';

	/* Milliseconds until the App tab is read again by itself, the pace the classic page reloads at: a minute while DNS is waited for, 20
	 * seconds during an install, 15 while a domain change is applied, a minute while it waits; 0 when nothing is awaited. */
	function wait( pane ) {
		var change = pane.domain_block ? pane.domain_block.state : '';

		if ( pane.dns ) {
			return 60000;
		}
		if ( 'installing' === pane.kind || 'waiting' === pane.kind ) {
			return 20000;
		}
		if ( 'applying' === change ) {
			return 15000;
		}

		return 'waiting' === change ? 60000 : 0;
	}

	/* The versions of an app that run on the chosen system (an app can have one version per system); all of them when none says it does. */
	function fitting( versions, family ) {
		var fit = versions.filter( function ( version ) {
			return ! family || ! version.families || ! version.families.length || version.families.indexOf( family ) >= 0;
		} );

		return fit.length ? fit : versions;
	}

	/* Is the DNS record we made for the server's current name removed by this choice of the Reinstall form? The rule of the classic form:
	 * yes when we made it and the app chosen has no domain, or the customer does not keep the name (choosing the same name again keeps it).
	 * domain: { made, current } or null; choice: { supported, mode: keep|change|own|none, zone, sub }. */
	function removing( domain, choice ) {
		var part = String( choice.sub || '' )
			.trim()
			.toLowerCase();
		var target = choice.zone ? ( part && '@' !== part ? part + '.' : '' ) + choice.zone : '';
		var same;

		if ( ! domain || ! domain.made ) {
			return false;
		}

		same = 'change' === choice.mode && target === domain.current;

		return ! choice.supported || ( 'keep' !== choice.mode && ! same );
	}

	var api = { wait: wait, fitting: fitting, removing: removing };

	if ( 'undefined' !== typeof module && module.exports ) {
		module.exports = api;
	}

	root.bsV2AppLogic = api;
} )( 'undefined' !== typeof window ? window : globalThis );
