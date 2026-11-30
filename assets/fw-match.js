/* The firewall's own arithmetic, shared by the classic Firewall tab (assets/firewall.js) and the v2 dashboard (assets/v2/network-tabs.js):
 * is an address inside a list of sources, which rules open SSH, what a typed port means, what a rule is called. No DOM, no network: the
 * node check tests/js/fw-match-check.js runs it as it is. The server checks every rule again when it is sent.
 */
( function ( root ) {
	'use strict';

	function ipToInt( ip ) {
		var p = ip.split( '.' );

		return ( ( +p[ 0 ] << 24 ) >>> 0 ) + ( +p[ 1 ] << 16 ) + ( +p[ 2 ] << 8 ) + +p[ 3 ];
	}

	/* An IPv6 address as eight 16-bit groups, or null. */
	function groups6( ip ) {
		var halves = ip.split( '::' );
		var head;
		var tail;
		var gap;

		if ( halves.length > 2 || ! /^[0-9a-f:]+$/i.test( ip ) ) {
			return null;
		}

		head = halves[ 0 ] ? halves[ 0 ].split( ':' ) : [];
		tail = 2 === halves.length && halves[ 1 ] ? halves[ 1 ].split( ':' ) : [];
		gap = 8 - head.length - tail.length;

		if ( ( 1 === halves.length && 8 !== head.length ) || ( 2 === halves.length && gap < 1 ) ) {
			return null;
		}

		return head.concat( new Array( 2 === halves.length ? gap : 0 ).fill( '0' ), tail ).map( function ( g ) {
			return parseInt( g || '0', 16 );
		} );
	}

	/* The address is in a source when both are of one family and the first len bits agree. */
	function covers( sources, ip ) {
		var mine;

		if ( ! ip ) {
			return false;
		}

		mine = ip.indexOf( ':' ) >= 0 ? groups6( ip ) : null;

		return ( sources || [] ).some( function ( source ) {
			var bits = source.split( '/' );
			var net;
			var left;
			var i;
			var mask;
			var len;
			var mask4;

			if ( bits[ 0 ].indexOf( ':' ) >= 0 || ip.indexOf( ':' ) >= 0 ) {
				net = bits[ 0 ].indexOf( ':' ) >= 0 ? groups6( bits[ 0 ] ) : null;
				left = bits[ 1 ] ? +bits[ 1 ] : 128;

				if ( ! mine || ! net ) {
					return false;
				}

				for ( i = 0; i < 8 && left > 0; i++, left -= 16 ) {
					mask = left >= 16 ? 0xffff : ( 0xffff << ( 16 - left ) ) & 0xffff;

					if ( ( mine[ i ] & mask ) !== ( net[ i ] & mask ) ) {
						return false;
					}
				}

				return true;
			}

			len = bits[ 1 ] ? +bits[ 1 ] : 32;
			mask4 = 0 === len ? 0 : ( 0xffffffff << ( 32 - len ) ) >>> 0;

			return ( ipToInt( ip ) & mask4 ) >>> 0 === ( ipToInt( bits[ 0 ] ) & mask4 ) >>> 0;
		} );
	}

	/* The rules of a list that open SSH (TCP, a range that holds 22). */
	function sshRules( rules ) {
		return ( rules || [] ).filter( function ( rule ) {
			return 'tcp' === rule.proto && rule.from <= 22 && rule.to >= 22;
		} );
	}

	/* Does a rule of the list let this address in over SSH? A rule for anyone does; a rule for some addresses when it holds this one. */
	function sshOk( rules, ip ) {
		return sshRules( rules ).some( function ( rule ) {
			var sources = rule.sources || [];

			return ! sources.length || covers( sources, ip );
		} );
	}

	/* "8080", "8000-8100" or "8000:8100" as { from, to }, or null. The end of a range is above its start. */
	function parsePort( text ) {
		var m = /^\s*(\d{1,5})\s*(?:[-:]\s*(\d{1,5}))?\s*$/.exec( String( text ) );
		var a;
		var b;

		if ( ! m ) {
			return null;
		}

		a = parseInt( m[ 1 ], 10 );
		b = m[ 2 ] ? parseInt( m[ 2 ], 10 ) : a;

		return a >= 1 && a <= 65535 && ( ! m[ 2 ] || ( b > a && b <= 65535 ) ) ? { from: a, to: b } : null;
	}

	/* What a rule without a name of its own is called: "TCP 8080", "UDP 5000-5010". */
	function ruleName( rule ) {
		return String( rule.proto ).toUpperCase() + ' ' + ( rule.from === rule.to ? rule.from : rule.from + '-' + rule.to );
	}

	var api = {
		ipToInt: ipToInt,
		groups6: groups6,
		covers: covers,
		sshRules: sshRules,
		sshOk: sshOk,
		parsePort: parsePort,
		ruleName: ruleName
	};

	if ( 'undefined' !== typeof module && module.exports ) {
		module.exports = api;
	}

	root.beltoftFwMatch = api;
} )( 'undefined' !== typeof window ? window : globalThis );
