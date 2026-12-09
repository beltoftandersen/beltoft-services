/* The step "Review and pay" of an order page (bsV2Pay): the shop's checkout in a frame, in the place of the order page's choices. The order page
 * has put the line in the cart through its own route; the answer of that route holds `pay` (see PayStep::describe()). The shop's checkout is
 * the page of the payment plugin and of the account credit: it is shown, not rewritten. The page tells its height and, on the order received
 * page, which order was placed (after its own tracking ran); then the dashboard goes to the service the order made, or to the list of its
 * area while the service is still being made. When the frame cannot be used (the cart holds other things) or does not load, the customer
 * is sent to the normal checkout: never a dead end. Decisions are in pay-logic.js.
 *
 * Use it from another order page (hosting, domains), five lines:
 *   var step = window.bsV2Pay.show( { pay: reply.data.pay, url: reply.data.checkout, wrap: wrap, area: 'hosting', ctx: ctx, holder: ctx.holder } );
 *   if ( ! step ) { ui.leave( reply.data.checkout ); }   // true: the step is on screen (the choices are hidden, Back brings them back)
 * `pay` is PayStep::describe( wc_get_checkout_url() ) added to the answer of the order route after the cart line was placed; `area` is the route
 * of the area's list, where the customer lands when the service of the order does not exist yet.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var logic = window.bsV2PayLogic;
	var h = ui.h;

	/* The step whose payment was submitted and whose frame is hidden: it still listens (up to LATE_MS) for its order received message. While
	   there is one, no second step is opened: a second order and frame would run beside the first. { text, step }, or null. */
	var waiting = null;

	/* Does a step still wait for its payment? { refused, text } (the earlier step's own sentence). The order pages ask it before they place a
	   line in the cart, so that no second order is made. */
	function pending() {
		return logic.startCheck( !! waiting && waiting.step.isConnected, waiting ? waiting.text : '' );
	}

	/* o: { pay, url, wrap, area, ctx, holder }. Returns true when the step is shown in place of what wrap held, false when the page must leave. */
	function show( o ) {
		var origin = window.location.origin;
		var pay = o.pay;
		var t;
		var kept = [];
		var line;
		var frame;
		var step;
		var timer = 0;
		var reached = 0;
		var ready = false;
		var finished = false;
		var submitting = false;
		var submitted = false;
		var backButton;
		var busyLine;
		var pushed = false;

		if ( ! logic || ! logic.canFrame( pay, origin ) || ! o.wrap ) {
			return false;
		}

		t = pay.t || {};

		// A payment of an earlier step is still being waited for: this one is refused with the first one's own sentence (true: nothing else to do).
		if ( pending().refused ) {
			o.wrap.appendChild( ui.notice( 'info', pending().text, [] ) );

			return true;
		}

		line = h( 'p', { class: 'v2-muted v2-embed__loading', role: 'status' }, [ t.loading || '' ] );
		frame = h( 'iframe', { class: 'v2-embed__frame', title: t.title || '', scrolling: 'no' } );
		step = h( 'div', { class: 'v2-pay', 'data-v2-hold': '' } );
		backButton = ui.button( { label: t.back, small: true, onClick: back } );
		busyLine = h( 'p', { class: 'v2-muted', role: 'status' }, [ t.busy || '' ] );
		busyLine.hidden = true;

		var shownLine = h( 'p', { class: 'v2-muted v2-pay__address' } );
		var billingBox = h( 'div', { class: 'v2-pay__form' } );
		var opened = false;

		/* The billing name and address in use, with the way to change it. */
		function drawAddress() {
			var text = logic.billingLine( pay );

			shownLine.textContent = '';
			shownLine.hidden = '' === text;
			if ( '' !== text ) {
				shownLine.appendChild( document.createTextNode( ( t.billingTitle || '' ) + ': ' + text + ' ' ) );
				shownLine.appendChild(
					h( 'a', { href: o.ctx && o.ctx.routeUrl ? o.ctx.routeUrl( pay.billing.route ) : pay.billing.route }, [ t.change ] )
				);
			}
		}

		/* The billing form of the dashboard (the addresses tab of Billing), in the place of the frame, with the line above it. notes: what the
		   checkout said, when it sent the customer back to this step. */
		function askBilling( notes ) {
			billingBox.textContent = '';
			frame.hidden = true;
			line.hidden = true;
			if ( notes && notes.length ) {
				billingBox.appendChild( ui.notice( 'error', notes.join( ' ' ), [] ) );
			}
			billingBox.appendChild( h( 'p', {}, [ t.billingLine || '' ] ) );
			billingBox.hidden = false;

			if ( ! o.ctx || ! o.ctx.read || ! window.bsV2Bill || ! window.bsV2Bill.billingForm ) {
				billingBox.appendChild(
					ui.button( {
						label: t.change,
						tone: 'primary',
						href: o.ctx && o.ctx.routeUrl ? o.ctx.routeUrl( pay.billing.route ) : pay.billing.route
					} )
				);

				return;
			}
			o.ctx.read( pay.billing.route ).then(
				function ( body ) {
					var form = body && body.data && window.bsV2Bill.billingForm( body.data, body.live || {}, billingSaved );

					if ( form ) {
						billingBox.appendChild( form );
					} else {
						billingBox.appendChild(
							ui.button( { label: t.change, tone: 'primary', href: o.ctx.routeUrl( pay.billing.route ) } )
						);
					}
				},
				function () {
					billingBox.appendChild( ui.button( { label: t.change, tone: 'primary', href: o.ctx.routeUrl( pay.billing.route ) } ) );
				}
			);
		}

		/* The address was saved: read what the checkout will use, and go on to the frame when it is complete. */
		function billingSaved() {
			window.beltoftApi.call( pay.billingRoute, { holder: o.holder } ).then(
				function ( reply ) {
					if ( reply && reply.ok && reply.data ) {
						pay.billing = reply.data;
					}
					drawAddress();
					if ( logic.billingComplete( pay ) ) {
						billingBox.hidden = true;
						openFrame();
					} else {
						askBilling( [] );
					}
				},
				function () {
					askBilling( [] );
				}
			);
		}

		function openFrame() {
			ready = false;
			reached = 0;
			line.hidden = false;
			line.textContent = t.loading || '';
			frame.hidden = false;
			frame.classList.remove( 'is-ready' );
			if ( opened ) {
				frame.setAttribute( 'src', String( pay.src ) );
			} else {
				opened = true;
				window.addEventListener( 'message', heard );
				frame.addEventListener( 'load', arm );
				frame.setAttribute( 'src', String( pay.src ) );
			}
		}

		function stop() {
			if ( waiting && waiting.step === step ) {
				waiting = null;
			}
			window.removeEventListener( 'message', heard );
			window.removeEventListener( 'popstate', popped, true );
			window.clearTimeout( timer );
		}

		/* The step has one history entry of its own, so the browser's Back returns to the choices (as the Back button does) and does not leave
		   the page; while a payment is submitted the entry is put back and the step stays. Capture phase: the dashboard's own router never sees
		   this move. */
		function popped( ev ) {
			var action = logic.popAction( step.isConnected && ! step.hidden, submitting );

			if ( 'ignore' === action ) {
				return;
			}
			ev.stopImmediatePropagation();
			if ( 'stay' === action ) {
				window.history.pushState( window.history.state, '', window.location.href );

				return;
			}
			pushed = false;
			close();
		}

		/* A payment is being submitted: Back is off and the step says so. */
		function busy( on ) {
			submitting = on;
			submitted = submitted || on;
			if ( backButton ) {
				backButton.setAttribute( 'aria-disabled', on ? 'true' : 'false' );
			}
			busyLine.hidden = ! on;
		}

		function back() {
			if ( ! logic.backAllowed( submitting ) ) {
				return;
			}
			if ( pushed ) {
				// Takes the step's own entry off the history; the move is heard by popped(), which closes the step.
				window.history.back();

				return;
			}
			close();
		}

		function close() {
			if ( 'hide' === logic.closeMode( submitted ) && ! finished ) {
				// A payment was submitted: the frame stays (hidden) and the step keeps listening, so a late order received message still
				// takes the customer to the service.
				step.hidden = true;
				step.style.display = 'none';
				waiting = { text: t.busy || '', step: step };
				window.clearTimeout( timer );
				window.removeEventListener( 'popstate', popped, true );
				window.setTimeout( function () {
					stop();
					if ( step.parentNode ) {
						step.parentNode.removeChild( step );
					}
				}, logic.LATE_MS );
			} else {
				stop();
				if ( step.parentNode ) {
					step.parentNode.removeChild( step );
				}
			}
			kept.forEach( function ( el ) {
				el.hidden = false;
			} );
		}

		function failed() {
			if ( finished ) {
				return;
			}
			// The order received page was reached but never named the order: the order is placed, so go on to the list of the area.
			if ( reached > 0 ) {
				placed( 0 );

				return;
			}
			if ( ready ) {
				return;
			}
			stop();
			line.hidden = false;
			line.textContent = t.failed || '';
			frame.hidden = true;
			step.appendChild( ui.button( { label: t.open, tone: 'primary', href: pay.url } ) );
		}

		function arm() {
			window.clearTimeout( timer );
			timer = window.setTimeout( failed, logic.failAfter( reached, Date.now() ) );
		}

		/* The order is placed: go to its service, or to the list of the area while the service is not made yet. */
		function placed( order ) {
			var url = order > 0 ? pay.route : '';
			var fallback = o.area || '';

			finished = true;
			stop();
			step.appendChild( h( 'p', { class: 'v2-muted', role: 'status' }, [ t.done || '' ] ) );
			frame.hidden = true;

			function go( answer ) {
				var to = logic.target( answer, fallback );

				if ( o.ctx && o.ctx.navigate ) {
					o.ctx.navigate( to, true );
				} else {
					ui.leave( window.location.pathname );
				}
			}

			if ( ! url || ! window.beltoftApi ) {
				go( null );

				return;
			}

			window.beltoftApi
				.call( url + ( url.indexOf( '?' ) === -1 ? '?' : '&' ) + 'order=' + encodeURIComponent( String( order ) ), {
					holder: o.holder
				} )
				.then(
					function ( reply ) {
						go( reply && reply.ok ? reply.data : null );
					},
					function () {
						go( null );
					}
				);
		}

		function heard( ev ) {
			var msg;
			var what;

			if ( ! step.isConnected ) {
				stop();

				return;
			}

			msg = logic.read( ev, origin, frame.contentWindow );
			what = logic.outcome( msg );

			if ( 'ignore' === what || finished ) {
				return;
			}

			if ( 'order-received' === msg.endpoint && ! reached ) {
				reached = Date.now();
				arm();
			}

			if ( 'placed' === what ) {
				placed( msg.order );

				return;
			}

			if ( 'state' === what ) {
				busy( 'submitting' === msg.state );

				return;
			}

			if ( 'billing' === what ) {
				window.clearTimeout( timer );
				ready = true;
				askBilling( msg.notices );

				return;
			}

			ready = ready || 'order-received' !== msg.endpoint;
			line.hidden = true;
			if ( msg.height ) {
				frame.style.height = msg.height + 'px';
			}
			frame.classList.add( 'is-ready' );
		}

		Array.prototype.slice.call( o.wrap.children ).forEach( function ( el ) {
			kept.push( el );
			el.hidden = true;
		} );

		drawAddress();
		billingBox.hidden = true;
		step.appendChild(
			ui.section( t.title, h( 'div', {}, [ h( 'p', {}, [ backButton ] ), busyLine, shownLine, billingBox, line, frame ] ) )
		);
		o.wrap.appendChild( step );
		window.history.pushState( window.history.state, '', window.location.href );
		pushed = true;
		window.addEventListener( 'popstate', popped, true );

		if ( logic.billingComplete( pay ) ) {
			openFrame();
		} else {
			askBilling( [] );
		}
		step.scrollIntoView && step.scrollIntoView( { block: 'start' } );

		return true;
	}

	window.bsV2Pay = { show: show, pending: pending };
} )();
