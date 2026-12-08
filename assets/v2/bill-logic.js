/* The decisions of the Billing area of the v2 dashboard that need no page: which part of an address is the tab or the id, what a posted classic
 * form or a followed link answered, how an address form is posted and where its refusals go, which fields a country shows, how the auto-renew
 * switch is sent. billing.js and bill-tabs.js draw; this file decides. No DOM, no network: the node check tests/js/v2-logic-check.js runs it
 * as it is.
 */
( function ( root ) {
	'use strict';

	/* The route of a page of the order list: the first is the tab, the others billing/orders/p<n>. */
	function orderPage( n ) {
		return n > 1 ? 'billing/orders/p' + n : 'billing/orders';
	}

	/* billing, billing/<tab>, billing/subscriptions/<id>, billing/orders/<id>: what an address names. */
	function parts( route ) {
		var p = String( route || '' ).split( '/' );

		if ( 3 === p.length && 'orders' === p[ 1 ] && /^p\d+$/.test( p[ 2 ] ) ) {
			return { tab: 'orders', id: '', kind: 'tab' };
		}

		if ( 3 === p.length && 'payment-methods' === p[ 1 ] && 'add' === p[ 2 ] ) {
			return { tab: 'payment-methods', id: '', kind: 'add' };
		}

		return {
			tab: p.length > 1 ? p[ 1 ] : '',
			id: p.length > 2 ? p[ 2 ] : '',
			kind: p.length > 2 ? ( 'orders' === p[ 1 ] ? 'order' : 'subscription' ) : 'tab'
		};
	}

	/* The row of the list on screen that leads to the route (a subscription or an order opened from its list is named before its data has come),
	 * or null. body is the answer on screen. */
	function rowOf( body, route ) {
		var rows =
			body && 'billing' === body.name && body.data && body.data.pane && Array.isArray( body.data.pane.rows )
				? body.data.pane.rows
				: [];
		var found = null;

		rows.concat( body && body.data && body.data.pane && Array.isArray( body.data.pane.ended ) ? body.data.pane.ended : [] ).forEach(
			function ( row ) {
				if ( row && row.route === route ) {
					found = row;
				}
			}
		);

		return found;
	}

	/* The title a row stands for: the subscription's name, or the order's number. */
	function rowTitle( row, orderWord ) {
		return row ? ( row.name ? row.name : orderWord.replace( '%s', row.number ) ) : '';
	}

	/* The classic page's notices of a followed answer: the text to show, whether it was a refusal, and the refusal of each named field. */
	function reply( notices, final, ok ) {
		var errors = {};
		var texts = [];
		var bad = false;

		( notices || [] ).forEach( function ( n ) {
			if ( ! n || ! n.text ) {
				return;
			}
			texts.push( n.text );
			if ( 'error' === n.kind ) {
				bad = true;
				if ( n.id ) {
					errors[ n.id ] = n.text;
				}
			}
		} );

		return { url: final || '', text: texts.join( ' ' ), error: bad, errors: errors, ok: !! ok };
	}

	/* The notices of a reply without the ones a second reading of the same page also shows (those stand on the page; the answer does not). */
	function freshNotices( found, standing ) {
		var left = ( standing || [] ).slice();

		return ( found || [] ).filter( function ( n ) {
			var at = left.indexOf( n.text );

			if ( at > -1 ) {
				left.splice( at, 1 );

				return false;
			}

			return true;
		} );
	}

	/* May the address a reply came from be read again to find the notices that stand on the page? A form post (its address is a page) and a
	 * followed link that ended on another page (the redirect) may. A link the shop answered itself, without a redirect, is an action
	 * address (a cancel link with its nonce): reading it again would do the action twice. */
	function rereadable( posted, redirected ) {
		return !! ( posted || redirected );
	}

	/* A cell that starts with its own column heading ("Next payment 03/10/2027" under "Next payment") says the value only. */
	function withoutLabel( text, label ) {
		var t = String( text || '' );

		return label && 0 === t.indexOf( label ) && t.length > label.length ? t.slice( label.length ).replace( /^[\s:]+/, '' ) : t;
	}

	/* The same address, as an address: no query, no hash, no closing slash. */
	function pageOf( url ) {
		return String( url || '' )
			.split( '#' )[ 0 ]
			.split( '?' )[ 0 ]
			.replace( /\/$/, '' );
	}

	/* Did a posted form send the customer on to another page (the checkout after a top-up)? Only when it said nothing of its own: a notice (a
	 * refusal) stays on the page it came from. */
	function leaves( answer, from ) {
		return !! answer.url && ! answer.text && pageOf( answer.url ) !== pageOf( from );
	}

	/* The outcome of a link followed in place (cancel, reactivate, delete a card, make default): 'refused' on an error notice or a failed
	 * request, 'done' when the page printed a notice, else 'unread': no sentence was found, so nothing is claimed. */
	function outcome( answer ) {
		if ( ! answer || answer.error || ! answer.ok ) {
			return 'refused';
		}

		return answer.text ? 'done' : 'unread';
	}

	/* Was an address form saved? The classic handler sends the customer on to the list of addresses; a refusal or an expired form stays on the
	 * form's own address. */
	function saved( answer, from ) {
		return !! answer && answer.ok && ! answer.error && pageOf( answer.url ) !== pageOf( from );
	}

	/* An action that is carried out from here (the link is followed) or one that is a page of its own. */
	function inPlace( action ) {
		return !! action && 'get' === action.mode && !! action.url;
	}

	/* An action that is asked about first. */
	function dangerous( action ) {
		return !! action && 'cancel' === action.key;
	}

	/* The fields of an address form that the country shows: a field that is hidden stays out; the state is a pick-one when the country has states. */
	function shown( fields ) {
		return ( fields || [] ).filter( function ( f ) {
			return ! f.hidden;
		} );
	}

	/* How a field is drawn for the country chosen: a state field is a select with the country's states, or a text field when it has none. */
	function fieldKind( field, states, country ) {
		if ( 'state' === field.kind ) {
			return states && states[ country ] && states[ country ].length ? 'select' : 'input';
		}
		if ( 'country' === field.kind || 'select' === field.kind ) {
			return 'select';
		}
		if ( 'textarea' === field.kind ) {
			return 'textarea';
		}

		return 'input';
	}

	/* The options of a pick-one field for the country chosen. */
	function optionsOf( field, states, country, countries, choose ) {
		var list =
			'country' === field.kind ? countries : 'state' === field.kind ? ( states && states[ country ] ) || [] : field.options || [];

		return [ { value: '', label: choose } ].concat( list );
	}

	/* The value of a state field after the country changed: kept when the new country has it, else empty. */
	function keepState( value, states, country ) {
		var list = ( states && states[ country ] ) || [];

		return list.some( function ( s ) {
			return s.value === value;
		} )
			? value
			: '';
	}

	/* The body of the classic edit-address form, in the order the handler reads it: its action, its nonce and every field of the form. */
	function addressBody( fields, values, nonce ) {
		var body = { action: 'edit_address', 'woocommerce-edit-address-nonce': nonce };

		fields.forEach( function ( f ) {
			var v = values[ f.key ];

			if ( 'checkbox' === f.kind ) {
				if ( v ) {
					body[ f.key ] = '1';
				}
			} else {
				body[ f.key ] = null === v || undefined === v ? '' : String( v );
			}
		} );

		return body;
	}

	/* Which field a refusal belongs to: the notice names it (data-id), else it is shown on the form. */
	function fieldOfError( errors, keys ) {
		return Object.keys( errors || {} ).filter( function ( key ) {
			return keys.indexOf( key ) > -1;
		} );
	}

	/* The auto-renew switch as the classic page sends it to admin-ajax. */
	function renewBody( renew, on ) {
		return {
			action: on ? 'wcs_enable_auto_renew' : 'wcs_disable_auto_renew',
			security: renew.nonce,
			subscription_id: String( renew.id )
		};
	}

	/* Did the switch do what was asked? The classic call answers with the payment method and whether the subscription is manual now. */
	function renewResult( json, on ) {
		return !! json && ( 'yes' === json.is_manual ) === ! on ? 'done' : 'refused';
	}

	/* The top-up form as the classic form posts it: the nonce, the action field, the amount chosen and the typed one. */
	function topupBody( forms, choice, custom ) {
		var body = { _wpnonce: forms.topup_nonce, bgca_amount: choice };

		body[ forms.topup_action ] = '1';
		if ( 'custom' === choice ) {
			body.bgca_custom = custom;
		}

		return body;
	}

	/* The form that adds a gift card or campaign code. */
	function codeBody( forms, code ) {
		var body = { _wpnonce: forms.code_nonce, bgca_code: code };

		body[ forms.code_action ] = '1';

		return body;
	}

	/* The amount the top-up form starts with: the first tile, or "custom" when the shop offers none. */
	function firstAmount( amounts ) {
		return amounts && amounts.length ? amounts[ 0 ].value : 'custom';
	}

	/* What a payment method row offers: make default (when it is not the default and a link exists), delete (a link exists) or the reason it stays. */
	function methodOffers( row ) {
		return { makeDefault: ! row.default && !! row.make, remove: !! row.delete, stays: !! row.needed };
	}

	/* The auto-renew state as a word key. */
	function renewKey( renew ) {
		return renew && renew.on ? 'bOn' : 'bOff';
	}

	/* Rows of a related-orders table that carry an action of their own, by order id. */
	function actionsFor( live, id ) {
		return ( live && live.related && live.related[ id ] ) || [];
	}

	var api = {
		parts: parts,
		orderPage: orderPage,
		rowOf: rowOf,
		rowTitle: rowTitle,
		reply: reply,
		withoutLabel: withoutLabel,
		freshNotices: freshNotices,
		rereadable: rereadable,
		pageOf: pageOf,
		leaves: leaves,
		outcome: outcome,
		saved: saved,
		inPlace: inPlace,
		dangerous: dangerous,
		shown: shown,
		fieldKind: fieldKind,
		optionsOf: optionsOf,
		keepState: keepState,
		addressBody: addressBody,
		fieldOfError: fieldOfError,
		renewBody: renewBody,
		renewResult: renewResult,
		topupBody: topupBody,
		codeBody: codeBody,
		firstAmount: firstAmount,
		methodOffers: methodOffers,
		renewKey: renewKey,
		actionsFor: actionsFor
	};

	if ( 'undefined' !== typeof module && module.exports ) {
		module.exports = api;
	}

	root.bsV2BillLogic = api;
} )( 'undefined' !== typeof window ? window : globalThis );
