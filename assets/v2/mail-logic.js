/* The decisions of the Email area of the v2 dashboard that need no page: which words a mailbox password is refused with, when an email
 * domain is read again, how the aliases' addresses are taken from the form, which records go under which heading, what the plan's block
 * offers, when Check now works again. email.js and mail-tabs.js draw; this file decides. No DOM, no network: the node check
 * tests/js/v2-logic-check.js runs it as it is.
 */
( function ( root ) {
	'use strict';

	/* email/<slug>/<tab>: the tab of an address (overview when there is none). */
	function tabOf( route ) {
		var parts = route.split( '/' );

		return parts.length > 2 ? parts[ 2 ] : 'overview';
	}

	/* Every tab is in the answer of email/<slug>: the route its data comes from. */
	function dataRoute( route ) {
		return route.split( '/' ).slice( 0, 2 ).join( '/' );
	}

	/* The row of the list on screen that leads to the route (a domain opened from the list is named before its data has come), or null. */
	function rowOf( body, route ) {
		var rows = body && 'email_domains' === body.name && body.data && Array.isArray( body.data.rows ) ? body.data.rows : [];
		var found = null;

		rows.forEach( function ( row ) {
			if ( row && row.route === route && 'string' === typeof row.name ) {
				found = row;
			}
		} );

		return found;
	}

	/* The shared back-off (poll-logic.js), which loads before this file in the page and is required here by the node check. */
	var poll = root.bsV2Poll || ( 'undefined' !== typeof require ? require( './poll-logic.js' ) : null );

	/* Milliseconds until a domain is read again by itself, 0 for never: every five seconds while a change runs on it (a mailbox, a password, the
	 * DNS check); while it is being set up every ten seconds for two minutes, then every 30 s, and after ten minutes every two minutes. now is
	 * for the check. */
	function wait( body, route, now ) {
		var head = ( body.live && body.live.head ) || {};
		var key = 'mail:' + ( 'string' === typeof route ? route : '' ) + ( body.data && body.data.name ? ':' + body.data.name : '' );

		if ( 'email_domain' !== body.name ) {
			return 0;
		}
		if ( head.working ) {
			poll.stop( key );

			return 5000;
		}

		return 'building' === head.kind ? poll.interval( key, 10000, now ) : poll.stop( key );
	}

	/* The state in the head: the word the server gives and its tone. */
	function headStatus( head ) {
		return head ? { tone: head.tone || 'off', text: head.badge || '' } : { tone: 'off', text: '' };
	}

	/* The state of one mailbox row: paused, sending on hold, or active. */
	function boxState( box, held ) {
		if ( ! box.active ) {
			return { key: 'mailPaused', tone: 'off' };
		}

		return held ? { key: 'mailHeld', tone: 'busy' } : { key: 'mailActive', tone: 'ok' };
	}

	/* Why a password is refused before it is sent, as a key of the words (with its numbers), or ''. The server checks it again; this only
	 * spares the round trip. min and max are the server's. */
	function passwordProblem( password, again, email, min, max ) {
		var chars = Array.from( password );
		var lower = password.toLowerCase();
		var local = String( email ).split( '@' )[ 0 ].toLowerCase();

		if ( chars.length < min || chars.length > max ) {
			return { key: 'mailPwLength', a: min, b: max };
		}
		if ( /[\u0000-\u001f\u007f-\u009f]/.test( password ) ) {
			return { key: 'mailPwControl' };
		}
		if ( /^\s|\s$/.test( password ) ) {
			return { key: 'mailPwSpace' };
		}
		if ( ! /\p{L}/u.test( password ) || ! /\p{Nd}/u.test( password ) ) {
			return { key: 'mailPwMix' };
		}
		if ( email && lower.indexOf( String( email ).toLowerCase() ) !== -1 ) {
			return { key: 'mailPwAddress' };
		}
		if ( local.length >= 4 && lower.indexOf( local ) !== -1 ) {
			return { key: 'mailPwLocal' };
		}

		return password === again ? null : { key: 'mailPwSame' };
	}

	/* The addresses typed one per line (or separated by commas or semicolons), without empty ones. */
	function lines( text ) {
		return String( text || '' )
			.split( /[\n,;]+/ )
			.map( function ( part ) {
				return part.trim();
			} )
			.filter( Boolean );
	}

	/* The addresses an alias passes mail on to: the ticked mailboxes, then the typed ones. */
	function aliasTargets( ticked, typed ) {
		return ticked.concat( lines( typed ) );
	}

	/* The records under their headings: the needed ones, then the recommended ones. */
	function dnsGroups( records ) {
		return {
			needed: records.filter( function ( r ) {
				return r.required;
			} ),
			recommended: records.filter( function ( r ) {
				return ! r.required;
			} )
		};
	}

	/* What the DNS tab draws: nothing yet, the finished state (everything needed found), or the steps with the records. A guide that
	 * carries a collapse sentence folds the records. */
	function dnsMode( guide ) {
		if ( ! guide ) {
			return 'none';
		}

		return guide.done ? 'done' : guide.collapse ? 'folded' : 'open';
	}

	/* The tone of a record's state: the classic kinds (ok, missing, wrong, unchecked, none) as the page's state tones. */
	function recordTone( kind ) {
		return { ok: 'ok', missing: 'busy', wrong: 'busy', unchecked: 'busy' }[ kind ] || 'off';
	}

	/* The Check now button: the server's moment the next press is allowed (seconds since 1970, 0 for now), the clock (seconds) and the
	 * words. Gives { disabled, label, ms } where ms is how long until it works again (0 when it does now). */
	function checkButton( next, now, label, waitLabel ) {
		var left = next - now;

		return left > 0 ? { disabled: true, label: waitLabel || label, ms: left * 1000 + 500 } : { disabled: false, label: label, ms: 0 };
	}

	/* What the plan's block does for this domain, in the order the classic page asks: not shown, a domain of another domain's plan (remove
	 * waits for the plan, is blocked by mailboxes, or works), a first domain with no room, or the add form. */
	function planMode( pane, live ) {
		var plan = pane.plan;
		var boxes = live && live.mailboxes ? live.mailboxes.length : 0;

		if ( ! plan.show ) {
			return 'none';
		}
		if ( ! plan.is_root ) {
			if ( ! plan.root_ready ) {
				return 'remove-later';
			}

			return boxes > 0 ? 'remove-blocked' : 'remove';
		}
		if ( 'ready' !== pane.kind ) {
			return 'list';
		}

		return plan.room ? 'add' : 'full';
	}

	/* The controls of the add-a-domain form: only the one that belongs to the chosen radio. With no domain of the customer's with us
	 * there is no select, and the other provider's field stands alone (the classic page does the same). */
	function domainControls( mode, hasZones ) {
		var ours = hasZones && 'own' !== mode;

		return { zone: ours, own: ! ours };
	}

	/* The sentence "Part of the Team plan of example.com" cut around the place of the link: [ before, after ]. */
	function sentenceParts( template, name ) {
		var cut = String( template ).replace( '%1$s', name ).split( '%2$s' );

		return [ cut[ 0 ], cut.length > 1 ? cut[ 1 ] : '' ];
	}

	/* What a mailbox row's reveal button needs: only a password nobody has shown yet, and none is on screen for it. */
	function canReveal( box, shown ) {
		return !! box.reveal && ! ( shown && shown.email === box.email && shown.password );
	}

	/* The step-up and reveal answers are the server's: a 409 is "already shown", anything else its own words. */
	function revealed( reply ) {
		return !! ( reply && reply.ok && reply.data && 'string' === typeof reply.data.password && '' !== reply.data.password );
	}

	/* The status word and the sentence under it as one text: the word is a label, so it ends with a full stop before the sentence. */
	function noticeText( word, sentence ) {
		var w = String( word || '' ).replace( /[\s.]+$/, '' );
		return '' === w ? String( sentence || '' ) : w + '. ' + String( sentence || '' );
	}

	var api = {
		noticeText: noticeText,
		tabOf: tabOf,
		dataRoute: dataRoute,
		rowOf: rowOf,
		wait: wait,
		headStatus: headStatus,
		boxState: boxState,
		passwordProblem: passwordProblem,
		lines: lines,
		aliasTargets: aliasTargets,
		dnsGroups: dnsGroups,
		dnsMode: dnsMode,
		recordTone: recordTone,
		checkButton: checkButton,
		planMode: planMode,
		domainControls: domainControls,
		sentenceParts: sentenceParts,
		canReveal: canReveal,
		revealed: revealed
	};

	if ( 'undefined' !== typeof module && module.exports ) {
		module.exports = api;
	}

	root.bsV2MailLogic = api;
} )( 'undefined' !== typeof window ? window : globalThis );
