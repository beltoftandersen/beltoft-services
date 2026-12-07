/* The decisions of the SSL certificates area of the v2 dashboard that need no page: which address the data comes from, when a certificate is
 * read again, how a saved file is named, what the answer of the key route means, which controls the validation form shows and what it
 * sends. ssl.js draws; this file decides. No DOM, no network: the node check tests/js/v2-logic-check.js runs it as it is.
 */
( function ( root ) {
	'use strict';

	/* ssl/<slug>/<more>: the page's data comes from ssl/<slug>. */
	function dataRoute( route ) {
		return route.split( '/' ).slice( 0, 2 ).join( '/' );
	}

	/* The row of the list on screen that leads to the route (a certificate opened from the list is named before its data has come), or null. */
	function rowOf( body, route ) {
		var rows = body && 'ssl_list' === body.name && body.data && Array.isArray( body.data.rows ) ? body.data.rows : [];
		var found = null;

		rows.forEach( function ( row ) {
			if ( row && row.route === route && 'string' === typeof row.name ) {
				found = row;
			}
		} );

		return found;
	}

	/* Milliseconds until a certificate is read again by itself, 0 for never: every five seconds while the server says something is going on. */
	function wait( body ) {
		var head = ( body && body.live && body.live.head ) || {};
		var p = head.progress;

		return 'ssl_page' === ( body && body.name ) && p && ( 'queued' === p.phase || 'running' === p.phase ) ? 5000 : 0;
	}

	/* The state in the head: the word the server gives and its tone. */
	function headStatus( head ) {
		return head ? { tone: head.tone || 'off', text: head.badge || '' } : { tone: 'off', text: '' };
	}

	/* The name of a saved file: the certificate's name with anything but letters, digits, dots and hyphens made an underscore, then the suffix. */
	function fileName( name, suffix ) {
		return String( name || 'certificate' ).replace( /[^A-Za-z0-9.-]/g, '_' ) + suffix;
	}

	/* The answer of the key and .p12 routes: { ok: true, value } when the file came, { gone: true } when it was taken before (409), else the
	 * server's own words as { message }. field is 'key' or 'pkcs12'. */
	function keyAnswer( reply, field ) {
		if ( reply && reply.ok && reply.data && 'string' === typeof reply.data[ field ] && '' !== reply.data[ field ] ) {
			return { ok: true, value: reply.data[ field ], password: 'string' === typeof reply.data.password ? reply.data.password : '' };
		}

		return 409 === ( reply && reply.status )
			? { gone: true }
			: { message: reply && reply.data && reply.data.message ? reply.data.message : '' };
	}

	/* The certificate parts the pull route answers: a part the page offers, never anything else (the key has its own route). */
	function partPath( part ) {
		return -1 !== [ 'fullchain', 'cert', 'chain' ].indexOf( part ) ? 'ssl-certificate?part=' + encodeURIComponent( part ) : '';
	}

	/* The controls of the change-validation form for the chosen method: the name when the certificate has several, the approval address only
	 * for the email method on a single name (the classic form always shows it; the server reads it only for email). */
	function changeControls( change, method ) {
		return { name: !! change.multi, approver: 'email' === method && ! change.multi };
	}

	/* What the change-validation form sends. */
	function changeArgs( change, method, name, approver ) {
		var args = { method: method };

		if ( change.multi && name ) {
			args.name = name;
		}
		if ( 'email' === method && ! change.multi ) {
			args.approver = approver;
		}

		return args;
	}

	/* What the guide of a validation draws: the finished line, or the steps with the records. */
	function guideMode( guide ) {
		return guide && guide.done ? 'done' : 'open';
	}

	/* The tone of a record's state: the classic kinds (ok, missing, wrong, unchecked, none) as the page's state tones. */
	function recordTone( kind ) {
		return { ok: 'ok', missing: 'busy', wrong: 'busy', unchecked: 'busy' }[ kind ] || 'off';
	}

	var api = {
		dataRoute: dataRoute,
		rowOf: rowOf,
		wait: wait,
		headStatus: headStatus,
		fileName: fileName,
		keyAnswer: keyAnswer,
		partPath: partPath,
		changeControls: changeControls,
		changeArgs: changeArgs,
		guideMode: guideMode,
		recordTone: recordTone
	};

	if ( 'undefined' !== typeof module && module.exports ) {
		module.exports = api;
	}

	root.bsV2SslLogic = api;
} )( 'undefined' !== typeof window ? window : globalThis );
