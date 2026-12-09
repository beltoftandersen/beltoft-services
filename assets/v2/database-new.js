/* The New database page of the v2 dashboard (databases/new), the dashboard's version of the classic New database page. The customer chooses
 * an engine and a plan; "Continue to checkout" sends the plan to the order route, which checks it with the code of the classic page and
 * puts the database in the cart, and the browser goes to checkout. Every text and price is sent by the server; decisions are in
 * order-logic.js. Drawn only with the components of ui.js.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var h = ui.h;
	var logic = window.bsV2OrderLogic;

	function render( body, ctx ) {
		var d = body.data;
		var t = d.t;
		var shell = ctx.shell;
		var wrap = h( 'div', { class: 'v2-page', 'data-v2-new': true } );
		var blocked = ( body.live && body.live.unavailable ) || '';

		wrap.appendChild(
			ui.pageHeader( {
				back: { href: ctx.routeUrl( 'databases' ), label: shell.databases_back, v2: true },
				title: shell.new_database
			} )
		);

		if ( ! d.ready ) {
			wrap.appendChild( ui.empty( t.dbNewNone ) );

			return wrap;
		}

		var start = logic.dbStart( d, window.location.search );
		var s = { engine: start.engine, plan: start.plan };
		var engines = null;
		var plans = null;
		var formError = h( 'div' );
		var noticeBox = h( 'div' );
		var enginesBox = h( 'div' );
		var plansBox = h( 'div' );
		var soldOut = h( 'div' );
		var extrasBox = h( 'div' );
		var extrasSection = ui.section( null, extrasBox );
		var extras = null;
		var extrasKey = '';
		var summary = h( 'p', { class: 'v2-muted', 'aria-live': 'polite' } );
		var form = h( 'form', { novalidate: true } );
		var go = ui.button( { label: t.dbNewContinue, tone: 'primary', submit: true, disabled: true } );
		var why = h( 'p', { class: 'v2-muted', id: ui.uid( 'v2-blocked' ) }, [ t.dbNewBlocked ] );

		function plan() {
			var found = null;

			d.plans.forEach( function ( p ) {
				if ( p.id === s.plan ) {
					found = p;
				}
			} );

			return found;
		}

		function mine() {
			return d.plans.filter( function ( p ) {
				return p.engine === s.engine;
			} );
		}

		// The private network notice of the engine that is shown.
		function drawNotice() {
			var note = d.notices[ s.engine ];

			ui.clear( noticeBox );

			if ( note ) {
				noticeBox.appendChild(
					ui.notice( 'info', note.text, [
						ui.button( { label: note.link.label, href: note.link.url, small: true, tone: 'secondary' } )
					] )
				);
			}
		}

		/* The add-ons of the plan (the classic checkout's lines), drawn anew when the plan's set of choices is another; what was chosen stays
		 * chosen for a choice the new plan also offers. */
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

			summary.textContent = p ? p.texts.summary : '';
			go.disabled = ! p || !! blocked;
		}

		function drawPlans() {
			var list = mine();

			ui.clear( plansBox );
			ui.clear( soldOut );

			if (
				! blocked &&
				! list.some( function ( p ) {
					return p.stock;
				} )
			) {
				// One message for one state: when the page already says new databases are not available, it does not add the sold out line.
				soldOut.appendChild( h( 'p', { class: 'v2-muted' }, [ t.dbNewSoldOut ] ) );
			}

			plans = ui.choices( {
				legend: t.dbNewPlan,
				options: list.map( function ( p ) {
					return {
						value: String( p.id ),
						label: p.name,
						note: logic.dbCardLines( p ),
						why: p.stock ? '' : t.dbNewOutOfStock,
						disabled: ! p.stock
					};
				} ),
				value: String( s.plan )
			} );
			plans.node.addEventListener( 'change', function () {
				s.plan = parseInt( plans.value(), 10 ) || 0;
				drawExtras();
				texts();
				ui.clear( formError );
				plans.error( '' );
			} );
			plansBox.appendChild( plans.node );
		}

		function drawEngines() {
			if ( d.engines.length < 2 ) {
				return;
			}

			engines = ui.choices( {
				legend: t.dbNewEngine,
				options: d.engines.map( function ( e ) {
					return { value: e.id, label: e.name, note: e.line, logo: e.logo };
				} ),
				value: s.engine
			} );
			engines.node.addEventListener( 'change', function () {
				var id = engines.value();

				if ( ! id || id === s.engine ) {
					return;
				}

				// The plans of the engine are shown and its first plan that can be bought is chosen (none: no plan is chosen).
				s.engine = id;
				s.plan = logic.dbFirst( d, id );
				ui.clear( formError );
				drawNotice();
				drawPlans();
				drawExtras();
				texts();
			} );
			enginesBox.appendChild( engines.node );
		}

		// -- the refusal -------------------------------------------------------------------------------------------

		function show( errors ) {
			var first = logic.firstError( errors );
			var target = null;

			ui.clear( formError );

			if ( plans ) {
				plans.error( errors.plan || '' );
			}

			if ( extras ) {
				extras.error( logic.optionErrors( errors ) );
			}

			if ( errors.form ) {
				formError.appendChild( ui.notice( 'error', errors.form ) );
			}

			target = { plan: plans && plans.node.querySelector( 'input:checked, input' ), form: formError }[ first ] || ( extras && logic.optionErrors( errors )[ first.slice( 8 ) ] ? extras.input( first.slice( 8 ) ) : null );

			if ( target ) {
				if ( 'form' === first ) {
					target.setAttribute( 'tabindex', '-1' );
				}

				target.focus();
			}
		}

		// -- the order ---------------------------------------------------------------------------------------------

		function submit() {
			var body;

			if ( ! plan() || blocked || go.getAttribute( 'aria-busy' ) ) {
				return;
			}

			body = { plan: String( s.plan ), lang: document.documentElement.getAttribute( 'lang' ) || '' };

			if ( extras ) {
				body.options = logic.optionsBody( d.optionSets[ plan().options ], extras.values() );
			}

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
						window.bsV2Pay.show( { pay: reply.data.pay, wrap: wrap, area: 'databases', ctx: ctx, holder: ctx.holder } )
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

		drawEngines();
		drawNotice();
		drawPlans();
		drawExtras();
		texts();

		wrap.appendChild( h( 'p', { class: 'v2-muted' }, [ t.dbNewIntro ] ) );

		if ( blocked ) {
			wrap.appendChild( ui.notice( 'info', blocked ) );
			go.setAttribute( 'aria-describedby', why.id );
		}

		form.appendChild( formError );
		form.appendChild( noticeBox );
		form.appendChild( ui.section( null, enginesBox ) );
		form.appendChild( ui.section( null, h( 'div', {}, [ soldOut, plansBox ] ) ) );
		form.appendChild( extrasSection );
		form.appendChild( h( 'div', {}, [ summary, h( 'p', {}, [ go ] ), blocked ? why : null ] ) );
		wrap.appendChild( form );

		return wrap;
	}

	/* The page while it is read: the back link and the lines of a form. */
	function frame( route, ctx ) {
		return ui.frame( {
			back: { href: ctx.routeUrl( 'databases' ), label: ctx.shell.databases_back, v2: true },
			title: ctx.shell.new_database,
			sections: [ null, null ]
		} );
	}

	ui.part( 'databases.new', render );
	ui.part( 'databases.new.frame', frame );
} )();
