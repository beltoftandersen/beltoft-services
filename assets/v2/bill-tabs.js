/* The tabs of the Billing area that are not lists: the saved payment methods, the addresses with their form, and the account credit. They
 * register in window.bsV2Bill.panes (billing.js). Every write is the classic one: a link of the shop with its nonce, or a form posted to the
 * classic address with the fields and the nonce the classic form carries; the notice the classic page printed is what the customer reads.
 * Entering a new card is the payment provider's own form, so it is a button to the classic page.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var B = window.bsV2Bill;
	var logic = window.bsV2BillLogic;
	var fill = window.bsV2Servers.fill;
	var h = ui.h;
	var panes = B.panes;

	// -- payment methods ----------------------------------------------------------------------------------------------

	panes[ 'payment-methods' ] = function ( d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div', { class: 'v2-pane-bare' } );
		var rows = live.rows || [];
		var add;

		if ( live.note ) {
			wrap.appendChild( h( 'p', { class: 'v2-muted' }, [ live.note ] ) );
		}
		if ( ! rows.length ) {
			wrap.appendChild( ui.empty( t.bNoMethods ) );
		} else {
			wrap.appendChild(
				B.panel( ui.table( {
					label: t.bMethod,
					columns: [
						{
							label: t.bMethod,
							width: 'wide',
							node: function ( row ) {
								return h( 'span', { class: 'v2-cell-name' }, [
									row.method,
									row.default ? h( 'span', { class: 'v2-muted' }, [ t.bDefault ] ) : null,
									row.needed ? h( 'span', { class: 'v2-muted' }, [ row.needed ] ) : null
								] );
							}
						},
						{
							label: t.bExpires,
							node: function ( row ) {
								return h( 'span', { class: 'v2-muted' }, [ row.expires ] );
							}
						},
						{
							label: '',
							sr: t.bActions,
							align: 'end',
							node: function ( row ) {
								var offers = logic.methodOffers( row );
								var kids = [];

								if ( offers.makeDefault ) {
									kids.push(
										ui.button( {
											label: t.bMakeDefault,
											tone: 'secondary',
											small: true,
											onClick: function () {
												return B.follow( ctx, t, row.make );
											}
										} )
									);
								}
								if ( offers.remove ) {
									kids.push(
										ui.dangerButton( {
											label: t.bDelete,
											text: t.bDeleteAsk,
											small: true,
											t: t,
											onConfirm: function () {
												return B.follow( ctx, t, row.delete );
											}
										} )
									);
								}
								if ( offers.stays ) {
									kids.push( h( 'span', { class: 'v2-muted' }, [ t.bInUse ] ) );
								}

								return h( 'span', { class: 'v2-row-actions' }, kids );
							}
						}
					],
					rows: rows
				} ) )
			);
		}
		if ( live.add ) {
			add = ui.button( { label: t.bAddMethod, tone: 'primary', href: ctx.routeUrl( 'billing/payment-methods/add' ) } );
			add.setAttribute( 'data-v2', 'true' );
			wrap.appendChild( h( 'p', {}, [ add ] ) );
		}

		return wrap;
	};

	// -- addresses ----------------------------------------------------------------------------------------------------

	/* One field of the address form, drawn for the country chosen. Returns { node, read(), error( text ), key }. */
	function addressField( f, card, d, values, countryOf ) {
		var t = d.t;
		var kind = logic.fieldKind( f, d.pane.states, countryOf() );
		var label = f.label + ( f.required ? ' *' : '' );
		var box;

		if ( 'checkbox' === f.kind ) {
			box = ui.check( { name: f.key, label: label, checked: !! values[ f.key ] } );

			return {
				key: f.key,
				node: box.node,
				error: box.error,
				read: function () {
					return box.input.checked;
				}
			};
		}
		box = ui.field( {
			name: f.key,
			kind: kind,
			label: label,
			value: values[ f.key ],
			hint: f.hint || '',
			type: 'email' === f.kind ? 'email' : 'tel' === f.kind ? 'tel' : 'text',
			options: 'select' === kind ? logic.optionsOf( f, d.pane.states, countryOf(), card.countries, t.bChoose ) : null
		} );

		return {
			key: f.key,
			node: box.node,
			error: box.error,
			input: box.input,
			read: function () {
				return box.input.value;
			}
		};
	}

	/* The fields of one address form, drawn for the country chosen: { body, read() }. Shared by the dialog and the step Review and pay. */
	function addressBuild( card, d ) {
		var values = {};
		var fields = {};
		var order = logic.shown( card.fields );
		var body = h( 'div', { class: 'v2-form' } );
		var countryKey = card.type + '_country';

		card.fields.forEach( function ( f ) {
			values[ f.key ] = f.value;
		} );

		function countryOf() {
			return fields[ countryKey ] ? fields[ countryKey ].read() : values[ countryKey ];
		}

		function make( f ) {
			var made = addressField( f, card, d, values, countryOf );

			fields[ f.key ] = made;

			return made;
		}

		order.forEach( function ( f ) {
			body.appendChild( make( f ).node );
		} );

		// The state follows the country: a select with the country's states, or a text field when it has none.
		if ( fields[ countryKey ] && fields[ countryKey ].input ) {
			fields[ countryKey ].input.addEventListener( 'change', function () {
				order.forEach( function ( f ) {
					var old;
					var fresh;

					if ( 'state' !== f.kind || ! fields[ f.key ] ) {
						return;
					}
					old = fields[ f.key ];
					values[ f.key ] = logic.keepState( old.read(), d.pane.states, countryOf() );
					fresh = make( f );
					body.replaceChild( fresh.node, old.node );
				} );
			} );
		}

		return {
			body: body,
			fields: fields,
			read: function () {
				var now = {};

				card.fields.forEach( function ( f ) {
					now[ f.key ] = fields[ f.key ] ? fields[ f.key ].read() : values[ f.key ];
				} );

				return now;
			}
		};
	}

	/* Posts the form as the classic form is posted. after( answer ) runs when it was saved; returns the promise of the post. */
	function addressSend( card, d, live, built, toast, after ) {
		var t = d.t;

		Object.keys( built.fields ).forEach( function ( key ) {
			built.fields[ key ].error( '' );
		} );

		return B.send( live.posts[ card.type ], logic.addressBody( card.fields, built.read(), live.nonce ) ).then(
			function ( answer ) {
				var named = logic.fieldOfError( answer.errors, Object.keys( built.fields ) );

				if ( logic.saved( answer, live.posts[ card.type ] ) ) {
					after( answer );

					return;
				}
				named.forEach( function ( key ) {
					built.fields[ key ].error( answer.errors[ key ] );
				} );
				toast.fail( named.length ? answer.text : answer.text || t.failed );
			},
			function () {
				toast.fail( t.failed );
			}
		);
	}

	/* The form of one address in a dialog. */
	function addressDialog( card, d, live, ctx, opener ) {
		var t = d.t;
		var built = addressBuild( card, d );

		ui.modal( {
			title: card.title,
			body: built.body,
			submit: t.bSaveAddress,
			cancel: t.cancel,
			returnFocus: opener,
			onSubmit: function ( close ) {
				var toast = ui.toast( t.working, 'busy', t.ok );

				return addressSend( card, d, live, built, toast, function ( answer ) {
					// The dialog holds the busy toast and leaves with it: the result is a toast of the page.
					toast.close();
					close();
					ui.toast( answer.text || t.bAddressSaved, 'ok', t.ok );
					ctx.reload().catch( function () {} );
				} );
			}
		} );
	}

	/* The billing address form on a page of its own (the step Review and pay): the same fields, words and post as the dialog, with its own
	   save button. d, live: the answer of the route billing/addresses; saved() runs after the address was saved. Returns a node, or null
	   when the customer cannot save an address here. */
	function billingForm( d, live, saved ) {
		var t = d.t;
		var card = ( d.pane.cards || [] ).filter( function ( c ) {
			return 'billing' === c.type;
		} )[ 0 ];
		var built;
		var wrap;

		if ( ! card || ! live || ! live.posts || ! live.posts.billing ) {
			return null;
		}
		built = addressBuild( card, d );
		wrap = h( 'div' );
		wrap.appendChild( built.body );
		wrap.appendChild(
			h( 'p', {}, [
				ui.button( {
					label: t.bSaveAddress,
					tone: 'primary',
					onClick: function () {
						var toast = ui.toast( t.working, 'busy', t.ok );

						return addressSend( card, d, live, built, toast, function ( answer ) {
							toast.close();
							ui.toast( answer.text || t.bAddressSaved, 'ok', t.ok );
							saved();
						} );
					}
				} )
			] )
		);

		return wrap;
	}

	panes.addresses = function ( d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div', { class: 'v2-pane-bare' } );

		wrap.appendChild( h( 'p', { class: 'v2-muted' }, [ d.pane.intro ] ) );
		d.pane.cards.forEach( function ( card ) {
			var open = ui.button( {
				label: card.lines.length ? t.bEdit : t.bAdd,
				tone: 'secondary',
				small: true,
				onClick: function ( btn ) {
					if ( live.posts && live.posts[ card.type ] ) {
						addressDialog( card, d, live, ctx, btn );
					}
				}
			} );

			wrap.appendChild(
				h( 'div', { class: 'v2-note-box' }, [
					ui.section(
						card.title,
						card.lines.length ? ui.lines( card.lines ) : h( 'p', { class: 'v2-muted' }, [ t.bNoAddress ] ),
						null,
						[ open ]
					)
				] )
			);
		} );

		return wrap;
	};

	// -- credit -------------------------------------------------------------------------------------------------------

	/* The top-up form in a dialog: the amounts of the shop and an amount of the customer's own, posted as the classic form posts it. */
	function topUpDialog( d, c, ctx, opener ) {
		var t = d.t;
		var tiles = c.topup.amounts.concat( [ { value: 'custom', label: t.bOther } ] );
		var pick = ui.choices( { legend: t.bTopUp, options: tiles, value: logic.firstAmount( c.topup.amounts ) } );
		var custom = ui.field( { label: t.bOtherAmount, inputmode: 'decimal', placeholder: c.topup.min, hint: c.topup.range } );
		var body = h( 'div', { class: 'v2-form' }, [ pick.node, custom.node ] );

		ui.modal( {
			title: t.bTopUp,
			body: body,
			submit: t.bCheckout,
			cancel: t.cancel,
			returnFocus: opener,
			onSubmit: function () {
				var toast = ui.toast( t.working, 'busy', t.ok );

				return B.send( c.forms.url, logic.topupBody( c.forms, pick.value(), custom.input.value.trim() ) ).then(
					function ( answer ) {
						if ( logic.leaves( answer, c.forms.url ) ) {
							toast.done( t.working );
							ui.leave( answer.url );

							return;
						}
						toast.fail( answer.text || t.failed );
					},
					function () {
						toast.fail( t.failed );
					}
				);
			}
		} );
	}

	/* The code form (a gift card or a campaign code) in a dialog. */
	function codeDialog( d, c, ctx, opener ) {
		var t = d.t;
		var code = ui.field( { label: t.bCode, spellcheck: false, hint: t.bCodeNote } );

		ui.modal( {
			title: t.bHaveCode,
			body: h( 'div', { class: 'v2-form' }, [ code.node ] ),
			submit: t.bAddCode,
			cancel: t.cancel,
			returnFocus: opener,
			onSubmit: function ( close ) {
				var toast = ui.toast( t.working, 'busy', t.ok );

				code.error( '' );

				return B.send( c.forms.url, logic.codeBody( c.forms, code.input.value.trim() ) ).then(
					function ( answer ) {
						if ( answer.error || ! answer.ok ) {
							code.error( answer.text || t.failed );
							toast.close();

							return;
						}
						toast.close();
						close();
						if ( 'done' === logic.outcome( answer ) ) {
							ui.toast( answer.text, 'ok', t.ok );
						} else {
							ui.toast( t.bUnread, 'info', t.ok );
						}
						ctx.reload().catch( function () {} );
					},
					function () {
						toast.fail( t.failed );
					}
				);
			}
		} );
	}

	panes.credit = function ( d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div', { class: 'v2-pane-bare' } );
		var kids = [];
		var rows = [
			{ label: t.bBalance, value: live.balance },
			{ label: t.bPaidCredit, value: live.paid },
			{ label: t.bFreeCredit, value: live.free }
		];
		var actions = [];

		if ( ! live.forms ) {
			return wrap;
		}
		kids.push( B.rowFacts( ui.facts( rows, t ) ) );
		if ( live.has_free ) {
			kids.push( h( 'p', { class: 'v2-muted' }, [ t.bFreeNote ] ) );
		}
		if ( live.reserve ) {
			kids.push(
				B.rowFacts(
					ui.facts(
						[
							{ label: t.bReserveUsage, value: live.reserve.usage },
							{ label: t.bReserveLeft, value: live.reserve.left }
						],
						t
					)
				)
			);
			kids.push( h( 'p', { class: 'v2-muted' }, [ t.bReserveNote ] ) );
			if ( live.reserve.carried ) {
				kids.push( h( 'p', { class: 'v2-muted' }, [ t.bReserveCarried ] ) );
			} else if ( live.reserve.rest ) {
				kids.push( h( 'p', { class: 'v2-muted' }, [ fill( t.bReserveRest, live.reserve.rest ) ] ) );
			}
		}
		if ( live.topup.available ) {
			actions.push(
				ui.button( {
					label: t.bTopUp,
					tone: 'primary',
					onClick: function ( btn ) {
						topUpDialog( d, live, ctx, btn );
					}
				} )
			);
		} else {
			kids.push( h( 'p', { class: 'v2-muted' }, [ t.bNoTopUp ] ) );
		}
		actions.push(
			ui.button( {
				label: t.bAddCode,
				tone: 'secondary',
				onClick: function ( btn ) {
					codeDialog( d, live, ctx, btn );
				}
			} )
		);
		wrap.appendChild( ui.section( t.bBalance, kids, null, actions ) );
		wrap.appendChild(
			ui.section(
				t.bHistory,
				live.history.length
					? B.panel( ui.table( {
							label: t.bHistory,
							columns: [
								{ label: t.bDate, key: 'date' },
								{
									label: t.bWhat,
									width: 'wide',
									node: function ( row ) {
										return row.route ? B.link( ctx, row.route, row.what ) : row.what;
									}
								},
								{ label: t.bAmount, align: 'end', key: 'amount' },
								{ label: t.bBalance, align: 'end', key: 'balance' }
							],
							rows: live.history
					  } ) )
					: h( 'p', { class: 'v2-muted' }, [ t.bHistoryEmpty ] )
			)
		);

		return wrap;
	};
	B.billingForm = billingForm;
} )();
