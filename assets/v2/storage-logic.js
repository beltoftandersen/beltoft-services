/* The decisions of the backup storage area of the v2 dashboard that need no page: the tab and the route of an address, when a box is read
 * again, which block of the Overview tab is drawn, what the access form and the snapshot plan send. storage.js and storage-tabs.js draw;
 * this file decides. No DOM, no network: the node check tests/js/v2-logic-check.js runs it as it is.
 */
( function ( root ) {
	'use strict';

	/* storage/<slug>/<tab>: the tab of an address (overview when there is none). */
	function tabOf( route ) {
		var parts = route.split( '/' );

		return parts.length > 2 ? parts[ 2 ] : 'overview';
	}

	/* The route its data comes from: every tab is in the answer of storage/<slug>. */
	function dataRoute( route ) {
		return route.split( '/' ).slice( 0, 2 ).join( '/' );
	}

	/* The row of the list on screen that leads to the route (a box opened from the list is named before its data has come), or null. */
	function rowOf( body, route ) {
		var rows = body && 'storage' === body.name && body.data && Array.isArray( body.data.rows ) ? body.data.rows : [];
		var found = null;

		rows.forEach( function ( row ) {
			if ( row && row.route === route && 'string' === typeof row.name ) {
				found = row;
			}
		} );

		return found;
	}

	/* Milliseconds until a box is read again by itself, 0 for never: every five seconds while a task runs on it or it is being set up. */
	function wait( body ) {
		var head = ( body.live && body.live.head ) || {};

		if ( 'storage_box' !== body.name ) {
			return 0;
		}

		return head.busy || 'getting-ready' === head.group ? 5000 : 0;
	}

	/* What a tab draws for the box: setup (not ready yet: one sentence), off (access is off: the facts and the note, no password and no forms)
	 * or on. */
	function mode( live ) {
		if ( ! live || ! live.set_up ) {
			return 'setup';
		}

		return live.off ? 'off' : 'on';
	}

	/* The state in the head: the server's word and tone. */
	function headStatus( head ) {
		return head ? { tone: head.tone || 'off', text: head.badge || '' } : { tone: 'off', text: '' };
	}

	/* The body of the access change: the switches that are on the form, as '1' or '0' (SFTP and SCP cannot be switched). on: { ssh, smb, webdav }
	 * with a boolean for each switch the form has. */
	function accessArgs( on ) {
		var args = {};

		[ 'ssh', 'smb', 'webdav' ].forEach( function ( name ) {
			if ( 'boolean' === typeof on[ name ] ) {
				args[ name ] = on[ name ] ? '1' : '0';
			}
		} );

		return args;
	}

	/* The body of the snapshot plan: how often and at which hour (UTC). */
	function planArgs( every, hour ) {
		return { every: String( every ), hour: String( hour ) };
	}

	/* The plan as rows: how often ("Every day", or the word for off) and, when it runs, the hour under the classic label "at hour (UTC)".
	   words: { off, day, week, month, hour }. */
	function planRows( plan, words ) {
		if ( ! plan || ! words[ plan.every ] || 'off' === plan.every ) {
			return [ { label: '', value: words.off } ];
		}

		return [
			{ label: '', value: words[ plan.every ] },
			{ label: words.hour, value: String( plan.hour ) }
		];
	}

	var api = {
		tabOf: tabOf,
		dataRoute: dataRoute,
		rowOf: rowOf,
		wait: wait,
		mode: mode,
		headStatus: headStatus,
		accessArgs: accessArgs,
		planArgs: planArgs,
		planRows: planRows
	};

	if ( 'undefined' !== typeof module && module.exports ) {
		module.exports = api;
	}

	root.bsV2StorageLogic = api;
} )( 'undefined' !== typeof window ? window : globalThis );
