/* The decisions of the Databases area of the v2 dashboard that need no page: which state word a database shows, when it is read again, which
 * block of a tab stands for which state, how the password is put into the connection lines. databases.js and db-tabs.js draw; this file
 * decides. No DOM, no network: the node check tests/js/v2-logic-check.js runs it as it is.
 */
( function ( root ) {
	'use strict';

	/* databases/<slug>/<tab>: the tab of an address (overview when there is none). */
	function tabOf( route ) {
		var parts = route.split( '/' );

		return parts.length > 2 ? parts[ 2 ] : 'overview';
	}

	/* The route its data comes from: every tab is in the answer of databases/<slug>. */
	function dataRoute( route ) {
		return route.split( '/' ).slice( 0, 2 ).join( '/' );
	}

	/* The row of the list on screen that leads to the route (a database opened from the list is named before its data has come), or null. */
	function rowOf( body, route ) {
		var rows = body && 'databases' === body.name && body.data && Array.isArray( body.data.rows ) ? body.data.rows : [];
		var found = null;

		rows.forEach( function ( row ) {
			if ( row && row.route === route && 'string' === typeof row.name ) {
				found = row;
			}
		} );

		return found;
	}

	/* The state in the head: the word of the state, and while the database is ready the power it has (Running, Stopped, Busy), as the classic
	 * head does. head: the live head (group, badge, tone, power, power_busy, show_power); words: { running, stopped, busy }. */
	function headStatus( head, words ) {
		if ( ! head ) {
			return { tone: 'off', text: '' };
		}
		if ( head.show_power ) {
			if ( head.power_busy ) {
				return { tone: 'busy', text: words.busy };
			}

			return 'stopped' === head.power ? { tone: 'off', text: words.stopped } : { tone: 'ok', text: words.running };
		}

		return { tone: head.tone || 'off', text: head.badge || '' };
	}

	/* The state a list row shows: the same rule as the head when the row carries the head's flags (a ready database: Running, Stopped, or Busy
	 * while a job runs on it), else the word and tone the row came with. live: a row of the live part; words: { running, stopped, busy }. */
	function rowStatus( live, words ) {
		live = live || {};
		if ( live.show_power ) {
			return headStatus( live, words );
		}

		return { tone: live.tone, text: live.state || '' };
	}

	/* The word of the Status row of a ready database: Busy while the head says Busy, Stopped while it is stopped, else the word of the kind
	 * (Ready). One word for one state: the row does not say Ready under a head that says Busy. */
	function statusRow( head, ready, words, fallback ) {
		if ( ready && head && head.show_power && head.power_busy ) {
			return words.busy;
		}

		return ready && head && 'stopped' === head.power ? words.stopped : fallback;
	}

	/* Milliseconds until a database is read again by itself, 0 for never: every five seconds while it is built or restored or a job runs
	 * on it (a new password, a memory setting, a power change). The access list that is being applied is followed by its own pane. */
	function wait( body ) {
		var live = body.live || {};
		var head = live.head || {};
		var flags = live.flags || {};
		var pane = body.data && body.data.panes ? body.data.panes.overview : null;

		if ( 'database' !== body.name ) {
			return 0;
		}
		if ( head.busy || flags.resetting || flags.policy_working || ( head.group && 'getting-ready' === head.group ) ) {
			return 5000;
		}

		return pane && ( 'building' === pane.kind || 'restoring' === pane.kind ) ? 5000 : 0;
	}

	/* The password is put into the connection lines in place of the word PASSWORD, while the customer has it on screen. */
	function withPassword( text, password ) {
		return password ? String( text ).split( 'PASSWORD' ).join( password ) : String( text );
	}

	/* The key of the sentence a database that is not ready says on every tab, or '' when it is ready. */
	function waitKey( kind ) {
		return { building: 'waitBuilding', restoring: 'waitRestoring', paused: 'waitPaused', failed: 'waitFailed' }[ kind ] || '';
	}

	/* The pill on the connect box: ok when the visitor's address may connect, bad when not, '' when the address is not known. */
	function pill( connect ) {
		if ( ! connect || 'unknown' === connect.state ) {
			return '';
		}

		return 'allowed' === connect.state || 'open' === connect.state ? 'ok' : 'bad';
	}

	/* What the box says about the visitor's address (step one): open, allowed, missing (with a button when it may be added), unreachable,
	 * unknown. */
	function addressStep( connect ) {
		if ( 'missing' === connect.state ) {
			return connect.can_allow ? 'missing-add' : 'missing';
		}

		return connect.state;
	}

	/* What step two says about the kinds of address the database has: v6only (with the IPv4 add-on), both, v4only. */
	function families( connect ) {
		if ( connect.ipv6_only ) {
			return 'v6only';
		}

		return connect.hosts.length > 1 ? 'both' : 'v4only';
	}

	/* The IPv4 address block of the Access tab, in the order the classic page asks: removing, a removal link, a pay-as-you-go address to
	 * delete, being added, none free, one to buy, none at all (only when the database has no address of that kind yet). */
	function ipv4Mode( access ) {
		if ( access.address ) {
			if ( access.removing ) {
				return 'removing';
			}
			if ( access.remove_url ) {
				return 'remove';
			}

			return access.delete ? 'delete' : 'has';
		}
		if ( access.adding ) {
			return 'adding';
		}
		if ( access.sold_out ) {
			return 'sold_out';
		}

		return access.add_url ? 'add' : 'none';
	}

	/* The memory setting block: a form while it can be changed, "start first" while stopped, else the current setting. */
	function policyMode( policy, flags ) {
		if ( flags.policy_can_set && ! flags.policy_working ) {
			return 'form';
		}

		return flags.stopped ? 'stopped' : flags.policy_working ? 'working' : 'current';
	}

	/* The storage block: growing, the steps that may be bought, full, or nothing more to say. */
	function storageMode( storage ) {
		if ( storage.growing || storage.manual ) {
			return 'growing';
		}
		if ( storage.options.length ) {
			return 'options';
		}

		return storage.full ? 'full' : 'none';
	}

	/* The Backups tab: not bought (a link to buy or "not available"), bought and nothing yet, or the list. */
	function backupsMode( backups ) {
		if ( ! backups.enabled ) {
			return backups.add_url ? 'add' : 'unavailable';
		}

		return backups.list.length ? 'list' : 'first';
	}

	/* The block of the New password tab: the form, "start first" while stopped, "is being made", or nothing. */
	function passwordMode( flags ) {
		if ( flags.can_reset ) {
			return 'form';
		}

		return flags.stopped ? 'stopped' : flags.resetting ? 'resetting' : 'none';
	}

	/* The words of the Access tab's "who may connect" list while the list is changed: applying, failed, or '' (nothing to say). */
	function accessNote( flags ) {
		return 'applying' === flags.access_state ? 'applying' : 'failed' === flags.access_state ? 'failed' : '';
	}

	var api = {
		tabOf: tabOf,
		dataRoute: dataRoute,
		rowOf: rowOf,
		headStatus: headStatus,
		rowStatus: rowStatus,
		statusRow: statusRow,
		wait: wait,
		withPassword: withPassword,
		waitKey: waitKey,
		pill: pill,
		addressStep: addressStep,
		families: families,
		ipv4Mode: ipv4Mode,
		policyMode: policyMode,
		storageMode: storageMode,
		backupsMode: backupsMode,
		passwordMode: passwordMode,
		accessNote: accessNote
	};

	if ( 'undefined' !== typeof module && module.exports ) {
		module.exports = api;
	}

	root.bsV2DbLogic = api;
} )( 'undefined' !== typeof window ? window : globalThis );
