/* The decisions of the Account details area of the v2 dashboard that need no page: which tab an address names, which fields the classic forms
 * are posted with, what a reply of a classic form post means, when a token needs the emailed code, which command holds a new token. account.js
 * and account-tabs.js draw; this file decides. No DOM, no network: the node check tests/js/v2-logic-check.js runs it as it is.
 */
( function ( root ) {
	'use strict';

	/* account/<tab>: the tab of an address (details when there is none). */
	function tabOf( route ) {
		var parts = route.split( '/' );

		return parts.length > 1 && parts[ 1 ] ? parts[ 1 ] : 'details';
	}

	/* Every tab is in the answer of account: the route its data comes from (support is its own page). */
	function dataRoute( route ) {
		return 'support' === route.split( '/' )[ 0 ] ? 'support' : 'account';
	}

	/* The tab to draw: the one asked for when the customer has it, else the first. tabs: [{ slug }]. */
	function activeTab( tabs, wanted ) {
		var found = tabs.some( function ( tab ) {
			return tab.slug === wanted;
		} );

		return found ? wanted : tabs.length ? tabs[ 0 ].slug : 'details';
	}

	/* The address of an area tab: account for the first, account/<tab> for the others. */
	function tabRoute( slug ) {
		return 'details' === slug ? 'account' : 'account/' + slug;
	}

	/* The fields of WooCommerce's own account form (the classic page posts exactly these). values: the customer's name and email as the
	 * server holds them; changes: what the dialog set (names, email) or the three password fields. Password fields that are empty are left
	 * out, as an untouched browser form would send them. */
	function accountFields( nonce, values, changes ) {
		var fields = {
			action: 'save_account_details',
			'save-account-details-nonce': nonce,
			account_first_name: values.first_name,
			account_last_name: values.last_name,
			account_display_name: values.display_name,
			account_email: values.email
		};

		Object.keys( changes || {} ).forEach( function ( key ) {
			if ( 'password_current' === key || 'password_1' === key || 'password_2' === key ) {
				if ( changes[ key ] ) {
					fields[ key ] = changes[ key ];
				}
			} else {
				fields[ key ] = changes[ key ];
			}
		} );

		return fields;
	}

	/* A form of the token page: the field that says what to do, the nonce, and what that action needs. */
	function tokenFields( post, action, nonce, extra ) {
		var fields = {};

		fields[ post.field ] = action;
		fields._wpnonce = nonce;
		Object.keys( extra || {} ).forEach( function ( key ) {
			fields[ key ] = extra[ key ];
		} );

		return fields;
	}

	/* The new token: the name and access the customer chose, and the emailed code for full access. */
	function createFields( post, nonce, name, scope, code ) {
		var extra = { token_name: name, token_scope: scope };

		if ( 'full' === scope ) {
			extra.token_secret = code;
		}

		return tokenFields( post, 'create', nonce, extra );
	}

	/* Does this access need the code we email before the token is made? */
	function needsCode( scope ) {
		return 'full' === scope;
	}

	/* The form of "Free this site" of the licenses page. */
	function freeFields( license, domain, nonce ) {
		return { beltoft_licenses_free_site: '1', license_id: String( license ), domain: domain, _wpnonce: nonce };
	}

	/* What a reply of a classic post says. reply: { errors, messages, flash } (the notices the page printed, and the hidden flash line of
	 * the token page). kind: 'wc' (a WooCommerce form: an error notice refuses, a message accepts) or 'flash' (the token page's line).
	 * A reply that says nothing at all is a form the server did not take (its page had expired): ok is false and expired is true.
	 * Resolves to { ok, text, expired }. */
	function outcome( reply, kind ) {
		var errors = reply.errors || [];
		var messages = reply.messages || [];
		var flash = reply.flash || null;

		if ( 'flash' === kind ) {
			if ( flash && flash.text ) {
				return { ok: 'done' === flash.kind, text: flash.text, expired: false };
			}

			return { ok: false, text: '', expired: true };
		}
		if ( errors.length ) {
			return { ok: false, text: errors.join( ' ' ), expired: false };
		}
		if ( messages.length ) {
			return { ok: true, text: messages.join( ' ' ), expired: false };
		}

		return { ok: false, text: '', expired: true };
	}

	/* The command that holds a new token: the page prints the command with the token in it only right after a token was made. A command
	 * equal to the template (YOUR_TOKEN) is not one. */
	function freshCommand( template, text ) {
		return text && text !== template && -1 === text.indexOf( 'YOUR_TOKEN' ) ? text : '';
	}

	/* Does a changed password end this page's nonces? A new password gives a new login cookie. */
	function reloadsPage( changes ) {
		return !! ( changes && changes.password_1 );
	}

	/* The links that change the language: the other language's address of the same tab. languages: [{ code, label, url }]. */
	function languageLinks( languages, current, tab ) {
		return languages.map( function ( l ) {
			return {
				code: l.code,
				label: l.label,
				current: l.code === current,
				href: l.url + ( tab && 'details' !== tab ? tab + '/' : '' )
			};
		} );
	}

	/* Is the Claude switch asking to turn on or off: the value the post carries. */
	function switchValue( allowed ) {
		return allowed ? '0' : '1';
	}

	/* The ticket button of the support page: shown with its sentence only when the support plugin has a page for this customer. */
	function supportOffer( live ) {
		return { tickets: !! ( live && live.tickets ) };
	}

	var api = {
		tabOf: tabOf,
		dataRoute: dataRoute,
		activeTab: activeTab,
		tabRoute: tabRoute,
		accountFields: accountFields,
		tokenFields: tokenFields,
		createFields: createFields,
		needsCode: needsCode,
		freeFields: freeFields,
		outcome: outcome,
		freshCommand: freshCommand,
		reloadsPage: reloadsPage,
		languageLinks: languageLinks,
		switchValue: switchValue,
		supportOffer: supportOffer
	};

	if ( 'undefined' !== typeof module && module.exports ) {
		module.exports = api;
	}

	root.bsV2AccountLogic = api;
} )( 'undefined' !== typeof window ? window : globalThis );
