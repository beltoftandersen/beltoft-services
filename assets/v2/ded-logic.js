/* The decisions of the dedicated servers area of the v2 dashboard that need no page: the tab and the route of an address, when a server is
 * read again, what a tab of the controls draws, when a refused call is asked again with the emailed code, which fields a firewall rule
 * keeps, which choice a reinstall offers. dedicated.js and ded-tabs.js draw; this file decides. No DOM, no network: the node check
 * tests/js/v2-logic-check.js runs it as it is.
 */
( function ( root ) {
	'use strict';

	/* The fields of a firewall rule the server accepts (ManualServer\FirewallRules::FIELDS): a rule keeps every one it was read with. */
	var FIELDS = [ 'name', 'ip_version', 'src_ip', 'dst_ip', 'src_port', 'dst_port', 'protocol', 'tcp_flags', 'action' ];

	/* The seconds a read of the controls is reused (a tab switch does not ask the supplier again). */
	var FRESH = 20;

	/* dedicated/<slug>/<tab>: the tab of an address (overview when there is none). */
	function tabOf( route ) {
		var parts = route.split( '/' );

		return parts.length > 2 ? parts[ 2 ] : 'overview';
	}

	/* The route its data comes from: every tab is in the answer of dedicated/<slug>. */
	function dataRoute( route ) {
		return route.split( '/' ).slice( 0, 2 ).join( '/' );
	}

	/* The row of the list on screen that leads to the route (a server opened from the list is named before its data has come), or null. */
	function rowOf( body, route ) {
		var rows = body && 'dedicated' === body.name && body.data && Array.isArray( body.data.rows ) ? body.data.rows : [];
		var found = null;

		rows.forEach( function ( row ) {
			if ( row && row.route === route && 'string' === typeof row.name ) {
				found = row;
			}
		} );

		return found;
	}

	/* Milliseconds until a server is read again by itself, 0 for never: every five seconds while a task runs on it or it is set up. */
	function wait( body ) {
		var head = ( body.live && body.live.head ) || {};

		if ( 'dedicated_server' !== body.name ) {
			return 0;
		}

		return head.busy || 'getting-ready' === head.group ? 5000 : 0;
	}

	/* The state in the head: the server's word and tone. */
	function headStatus( head ) {
		return head ? { tone: head.tone || 'off', text: head.badge || '' } : { tone: 'off', text: '' };
	}

	/* What a tab of the controls draws: unavailable (the server is not delivered, or on its way out: one sentence) or controls (the page asks
	 * the classic route for them). */
	function controlsMode( live ) {
		return live && live.controls ? 'controls' : 'unavailable';
	}

	/* Is a read of the controls from a moment ago still good? memo: { id, at } (at in milliseconds), now in milliseconds. */
	function fresh( memo, id, now ) {
		return !! memo && memo.id === id && now - memo.at < FRESH * 1000;
	}

	/* Does a refusal ask for the code that is emailed (the page asks for it and sends the call again)? */
	function needsCode( reply ) {
		return !! reply && 403 === reply.status && !! reply.data && 'step_up' === reply.data.code;
	}

	/* What the rescue part draws: none (the supplier gave no answer), on with a password to show, on, or off. rescue: { active, password, key }. */
	function rescueMode( rescue ) {
		if ( ! rescue ) {
			return 'none';
		}
		if ( ! rescue.active ) {
			return 'off';
		}

		return rescue.password ? 'on-password' : 'on';
	}

	/* The step-up purpose of a power button: the hardware reset and the power button ask for the code first, a software restart does not. */
	function powerStep( item ) {
		return item && item.code ? 'dedicated_power' : '';
	}

	/* A new firewall rule: IPv4, TCP, accept, as the classic page starts one. */
	function newRule() {
		var rule = {};

		FIELDS.forEach( function ( name ) {
			rule[ name ] = '';
		} );
		rule.ip_version = 'ipv4';
		rule.protocol = 'tcp';
		rule.action = 'accept';

		return rule;
	}

	/* The body of a firewall change: the status and every rule with all the fields the server knows, so a rule read with a source port or a
	 * destination address keeps them. */
	function firewallBody( status, rules ) {
		return {
			status: status,
			input: rules.map( function ( rule ) {
				var out = {};

				FIELDS.forEach( function ( name ) {
					out[ name ] = null === rule[ name ] || undefined === rule[ name ] ? '' : String( rule[ name ] );
				} );

				return out;
			} )
		};
	}

	/* The address field of the reverse DNS form starts with the first IPv4 address of the server. */
	function rdnsStart( addresses ) {
		return ( addresses && addresses.ipv4 && addresses.ipv4[ 0 ] ) || '';
	}

	/* What the Reinstall tab draws: running (a note, no form), failed (the note and the form), unavailable (no system offered, or the server has
	 * no name to type), form. */
	function reinstallMode( reinstall, pane ) {
		if ( 'running' === reinstall.state ) {
			return 'running';
		}
		if ( ! reinstall.images.length || ! pane.phrase ) {
			return 'unavailable';
		}

		return 'failed' === reinstall.state ? 'failed' : 'form';
	}

	/* The systems as the choice component wants them: one tile per family, with its versions in the tile. */
	function systemOptions( groups ) {
		return groups.map( function ( g ) {
			return {
				value: g.value,
				label: g.name,
				logo: g.logo,
				versions: g.versions,
				note: g.versions.length > 1 ? '' : g.line
			};
		} );
	}

	var api = {
		tabOf: tabOf,
		dataRoute: dataRoute,
		rowOf: rowOf,
		wait: wait,
		headStatus: headStatus,
		controlsMode: controlsMode,
		fresh: fresh,
		needsCode: needsCode,
		rescueMode: rescueMode,
		powerStep: powerStep,
		newRule: newRule,
		firewallBody: firewallBody,
		rdnsStart: rdnsStart,
		reinstallMode: reinstallMode,
		systemOptions: systemOptions
	};

	if ( 'undefined' !== typeof module && module.exports ) {
		module.exports = api;
	}

	root.bsV2DedLogic = api;
} )( 'undefined' !== typeof window ? window : globalThis );
