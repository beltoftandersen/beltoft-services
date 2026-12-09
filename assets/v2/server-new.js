/* The New server page of the v2 dashboard (servers/new), the dashboard's version of the classic New server page. The customer chooses a
 * plan (with or without backups), the system or an app, a name and an SSH key; "Continue to checkout" sends the choices to the order route,
 * which checks them with the code of the classic page and puts the server in the cart, and the browser goes to checkout.
 * Every text and price is sent by the server; decisions are in order-logic.js. Drawn only with the components of ui.js; the app choice is
 * the one of the Reinstall form (app-tab.js).
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var S = window.bsV2Servers;
	var h = ui.h;
	var logic = window.bsV2OrderLogic;
	var srv = window.bsV2ServerLogic;

	function render( body, ctx ) {
		var d = body.data;
		var t = d.t;
		var wrap = h( 'div', { class: 'v2-page', 'data-v2-new': true } );
		var shell = ctx.shell;

		wrap.appendChild(
			ui.pageHeader( { back: { href: ctx.routeUrl( 'servers' ), label: shell.back, v2: true }, title: shell.new_server } )
		);

		if ( ! d.ready ) {
			wrap.appendChild( ui.empty( t.newNone ) );

			return wrap;
		}

		var start = logic.prefill( d, window.location.search );
		var s = { plan: start.plan, backups: false, os: start.os, app: start.app, version: start.version };
		var groups = [];
		var backups = null;
		var os = null;
		var app = null;
		var appNote = null;
		var shown = null;
		var formError = h( 'div' );
		var plansBox = h( 'div' );
		var backupsBox = h( 'div' );
		var choicesBox = h( 'div' );
		var extrasBox = h( 'div' );
		var extrasSection = ui.section( null, extrasBox );
		var extras = null;
		var summary = h( 'p', { class: 'v2-muted', 'aria-live': 'polite' } );
		var form = h( 'form', { novalidate: true } );
		var name = ui.field( {
			label: t.serverName,
			name: 'name',
			maxlength: d.limits.name,
			hint: t.newNameHint,
			spellcheck: false,
			value: start.name
		} );
		var key = ui.field( {
			kind: 'textarea',
			label: t.sshPublicKey,
			name: 'ssh_key',
			rows: 3,
			maxlength: d.limits.key,
			spellcheck: false,
			hint: t.newKeyHint,
			value: start.ssh_key
		} );
		var keyBox = ui.disclosure( t.newKeyToggle, key.node );
		var go = ui.button( { label: t.newContinue, tone: 'primary', submit: true, disabled: ! s.plan } );

		function plan() {
			var found = null;

			d.plans.forEach( function ( p ) {
				if ( p.id === s.plan ) {
					found = p;
				}
			} );

			return found;
		}

		// -- the plan ----------------------------------------------------------------------------------------------

		function option( p ) {
			return {
				value: String( p.id ),
				label: p.name,
				note: logic.cardLines( p, s.backups ),
				why: p.stock ? '' : t.newOutOfStock,
				disabled: ! p.stock
			};
		}

		// The cards are drawn anew when the backups box changes (a pay as you go plan has other lines with backups).
		function drawPlans() {
			ui.clear( plansBox );
			groups = d.products.map( function ( product ) {
				var group = ui.choices( {
					legend: d.products.length > 1 ? product.name : t.newPlan,
					options: d.plans
						.filter( function ( p ) {
							return p.product === product.id;
						} )
						.map( option ),
					value: String( s.plan )
				} );

				group.node.addEventListener( 'change', function () {
					var id = parseInt( group.value(), 10 ) || 0;

					// One plan in all the groups.
					groups.forEach( function ( other ) {
						if ( other !== group ) {
							other.set( '' );
						}
					} );

					if ( id && id !== s.plan ) {
						s.plan = id;
						planChanged();
					}
				} );
				plansBox.appendChild( group.node );

				return group;
			} );
		}

		function drawBackups() {
			var p = plan();

			ui.clear( backupsBox );
			backups = null;
			backupsBox.hidden = ! ( p && p.backups );

			if ( p && p.backups ) {
				backups = ui.check( {
					label: p.texts.backups_label,
					checked: s.backups,
					name: 'backups',
					onChange: function ( on ) {
						s.backups = on;
						drawPlans();
						texts();
					}
				} );
				backupsBox.appendChild( backups.node );
			}
		}

		/* The add-ons of the plan (the classic checkout's lines), drawn anew when the plan's set of choices is another; what was chosen stays
		 * chosen for a choice the new plan also offers. */
		var extrasKey = '';

		function drawExtras() {
			var p = plan();
			var list = p && d.optionSets ? d.optionSets[ p.options ] || [] : [];
			var key = JSON.stringify( list );
			var kept = extras ? extras.values() : {};

			if ( key === extrasKey ) {
				return;
			}

			extrasKey = key;
			ui.clear( extrasBox );
			extras = list.length ? ui.optionsForm( list ) : null;
			extrasSection.hidden = ! extras;

			if ( extras ) {
				list.forEach( function ( option ) {
					var input = extras.input( option.id );

					if ( input && undefined !== kept[ option.id ] ) {
						if ( 'check' === option.type ) {
							input.checked = !! kept[ option.id ] && ! option.disabled;
						} else if ( ( option.choices || [] ).some( function ( c ) { return c.value === kept[ option.id ] && ! c.disabled; } ) ) {
							input.value = kept[ option.id ];
						}
					}
				} );
				extrasBox.appendChild( extras.node );
			}
		}

		function texts() {
			var p = plan();

			summary.textContent = p ? logic.texts( p, s.backups ).summary : '';
			go.disabled = ! p;
		}

		// -- the system and the app --------------------------------------------------------------------------------

		function family() {
			var on = os
				? shown.system.options.filter( function ( o ) {
						return String( o.id ) === String( os.value() );
				  } )[ 0 ]
				: null;

			return on ? on.family || '' : '';
		}

		/* What the plan lets the customer choose, drawn anew; what was chosen stays chosen when the plan still offers it. */
		function drawChoices() {
			var p = plan();
			var set = p ? d.sets[ p.set ] : null;
			var offer = null;

			if ( os ) {
				s.os = os.value();
			}

			if ( app ) {
				s.app = app.id();
			}

			ui.clear( choicesBox );
			os = null;
			app = null;
			shown = {
				set: p ? p.set : -1,
				signature: set ? logic.signature( set.apps, p ) : '',
				usage: !! ( p && p.payg ),
				system: set ? set.system : null
			};

			if ( ! set ) {
				return;
			}

			if ( set.system ) {
				os = ui.choices( {
					legend: t.operatingSystem,
					options: set.system.groups.map( function ( g ) {
						return { value: g.value, label: g.name, logo: g.logo, versions: g.versions };
					} ),
					value: logic.osFor( set.system, s.os )
				} );
				choicesBox.appendChild( os.node );
			}

			if ( set.apps && S.reinstallExtras && S.reinstallExtras.app ) {
				offer = logic.appView( set.apps, p, s.app, s.version );
				app = S.reinstallExtras.app( offer, {
					family: family,
					usage: function () {
						return shown.usage;
					}
				} );
				choicesBox.appendChild( app.node );

				if ( os ) {
					// An app was chosen: when the system chosen is not one it runs on, the first one it runs on is chosen.
					app.onChange( function () {
						var to = srv.systemFor( app.families(), family(), set.system.options );

						if ( to ) {
							os.set( to.id );
							app.redraw();
						}
					} );
					// A system was chosen: when the chosen app runs on another version of that tile, that version is taken; when it
					// runs on none, no app is chosen and the page says why (the classic order: fit, then drop).
					os.node.addEventListener( 'change', function () {
						var group = set.system.groups.filter( function ( g ) {
							return ( g.versions || [] ).some( function ( v ) {
								return String( v.value ) === String( os.value() );
							} );
						} )[ 0 ];
						var fit = logic.fitSystem( app.families(), set.system.options, group ? group.versions : [], os.value() );

						if ( fit.take ) {
							os.set( fit.take );
						}

						if ( fit.drop && ! srv.runsOn( app.families(), family() ) ) {
							app.drop();
						} else {
							app.redraw();
						}
					} );
					// The page opens on a pair that fits (an address may name an app).
					var to = srv.systemFor( app.families(), family(), set.system.options );

					if ( to ) {
						os.set( to.id );
						app.redraw();
					}
				}
			}
		}

		/* A plan was chosen: the lines, the backups box and, only when something about the choices changed, the choices. */
		function planChanged() {
			var p = plan();
			var set = p ? d.sets[ p.set ] : null;

			if ( p && ! p.backups ) {
				s.backups = false;
			}

			drawBackups();
			drawPlans();
			drawExtras();
			texts();
			ui.clear( formError );

			if ( ! shown || ! p || shown.set !== p.set || shown.signature !== logic.signature( set ? set.apps : null, p ) ) {
				drawChoices();
			} else if ( shown.usage !== !! p.payg ) {
				// The price of a paid app's licence follows the plan: pay as you go says it is charged in advance.
				shown.usage = !! p.payg;

				if ( app ) {
					app.redraw();
				}
			}
		}

		// -- the refusal -------------------------------------------------------------------------------------------

		function show( errors ) {
			var first = logic.firstError( errors );
			var target = null;

			ui.clear( formError );
			( groups[ 0 ] || { error: function () {} } ).error( errors.plan || '' );

			if ( backups ) {
				backups.error( errors.backups || '' );
			}

			if ( os ) {
				os.error( errors.os || '' );
			}

			appError( errors.app || '' );

			name.error( errors.name || '' );
			key.error( errors.ssh_key || '' );

			if ( extras ) {
				extras.error( logic.optionErrors( errors ) );
			}

			if ( errors.ssh_key ) {
				keyBox.open = true;
			}

			if ( errors.form ) {
				formError.appendChild( ui.notice( 'error', errors.form ) );
			}

			target =
				{
					plan: groups[ 0 ] && groups[ 0 ].node.querySelector( 'input:checked, input' ),
					backups: backups && backups.input,
					os: os && os.node.querySelector( 'input:checked, input' ),
					app: app && app.node.querySelector( 'input:checked, input' ),
					name: name.input,
					ssh_key: key.input,
					form: formError
				}[ first ] || ( extras && logic.optionErrors( errors )[ first.slice( 8 ) ] ? extras.input( first.slice( 8 ) ) : null );

			if ( target ) {
				if ( 'form' === first ) {
					target.setAttribute( 'tabindex', '-1' );
				}

				target.focus();
			}
		}

		/* The refusal of the app choice goes under its tiles. */
		function appError( text ) {
			var tiles = app ? app.node.querySelector( '.v2-choices' ) : null;

			if ( appNote && appNote.parentNode ) {
				appNote.parentNode.removeChild( appNote );
			}

			appNote = null;

			if ( text && tiles ) {
				appNote = h( 'p', { class: 'v2-field__error', role: 'alert' }, [ text ] );
				tiles.appendChild( appNote );
			}
		}

		// -- the order ---------------------------------------------------------------------------------------------

		function submit() {
			var p = plan();
			var chosen = app ? app.id() : '';
			var body;

			if ( ! p || go.getAttribute( 'aria-busy' ) ) {
				return;
			}

			body = logic.orderBody(
				{
					plan: s.plan,
					backups: s.backups && p.backups,
					os: os ? os.value() : '',
					name: name.input.value,
					ssh_key: key.input.value
				},
				logic.appBody( chosen, chosen ? app.args() : null )
			);
			if ( extras ) {
				body.options = logic.optionsBody( d.optionSets[ p.options ], extras.values() );
			}

			body.lang = document.documentElement.getAttribute( 'lang' ) || '';
			// A payment of an earlier order is still being waited for: no second order is placed beside it.
			if ( window.bsV2Pay && window.bsV2Pay.pending().refused ) {
				show( { form: window.bsV2Pay.pending().text } );
				return;
			}

			ui.busy( go, true );
			show( {} );

			window.beltoftApi.call( d.order, { method: 'POST', body: body, holder: ctx.holder } ).then(
				function ( reply ) {
					if (
						reply.ok &&
						reply.data &&
						reply.data.checkout &&
						window.bsV2Pay &&
						window.bsV2Pay.show( { pay: reply.data.pay, wrap: wrap, area: 'servers', ctx: ctx, holder: ctx.holder } )
					) {
						// Review and pay is on screen in place of the choices (Back brings them back).
						ui.busy( go, false );
						return;
					}

					if ( reply.ok && reply.data && reply.data.checkout && ui.leave( reply.data.checkout ) ) {
						// The page is left: the button stays busy until the checkout is on screen.
						return;
					}

					ui.busy( go, false );
					show( logic.refusals( reply.ok ? { status: 0, data: {} } : reply, t ) );
				},
				function () {
					ui.busy( go, false );
					show( { form: t.failed } );
				}
			);
		}

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			submit();
		} );

		// The first choices: the plan the address names or the first that can be bought, and what the address pre-fills.
		s.backups = !! start.backups && !! ( plan() && plan().backups );
		drawBackups();
		drawPlans();
		drawChoices();
		drawExtras();
		texts();

		wrap.appendChild( h( 'p', { class: 'v2-muted' }, [ t.newIntro ] ) );

		if (
			! d.plans.some( function ( p ) {
				return p.stock;
			} )
		) {
			wrap.appendChild( ui.notice( 'warn', t.newSoldOut ) );
		}

		form.appendChild( formError );
		form.appendChild( ui.section( null, h( 'div', {}, [ plansBox, backupsBox ] ) ) );
		form.appendChild( ui.section( null, choicesBox ) );
		form.appendChild( ui.section( null, h( 'div', {}, [ name.node, keyBox ] ) ) );
		form.appendChild( extrasSection );
		form.appendChild( h( 'div', { class: 'v2-buybar' }, [ summary, h( 'p', {}, [ go ] ) ] ) );
		wrap.appendChild( form );

		return wrap;
	}

	/* The page while it is read: the back link and the lines of a form. */
	function frame( route, ctx ) {
		return ui.frame( {
			back: { href: ctx.routeUrl( 'servers' ), label: ctx.shell.back, v2: true },
			title: ctx.shell.new_server,
			sections: [ null, null, null ]
		} );
	}

	ui.part( 'servers.new', render );
	ui.part( 'servers.new.frame', frame );
} )();
