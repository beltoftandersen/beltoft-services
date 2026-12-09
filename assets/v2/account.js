/* The Account details area of the v2 dashboard: the page with its tabs, the details tab (name, display name, email, password, language) and
 * the support page. The other tabs are in account-tabs.js and register in window.bsV2Account.panes. Drawn only with the components of ui.js.
 *
 * Every change is a post to the classic page that handles it (WooCommerce's account form, the token and connector forms, the licenses form)
 * with the nonce of that form, which the live part carries. The page follows the answer and tells the customer what the classic page printed.
 * Data: the account view from the dashboard's data call (static part with the tab list, live part with the values and nonces). ctx comes from app.js.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var S = window.bsV2Servers;
	var logic = window.bsV2AccountLogic;
	var h = ui.h;
	var fill = S.fill;
	var panes = {};
	/* What is on screen only once: the token just made and the command that holds it. Kept in memory, never stored, gone with the page. */
	var state = { shown: null };

	/* A form posted to the classic page: the answer is read for what the page printed. Resolves to { errors, messages, flash, secret, command }. */
	function post( url, fields ) {
		return window
			.fetch( url, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'X-BS-Classic': '1' },
				body: new URLSearchParams( fields )
			} )
			.then( function ( reply ) {
				return reply.text().then( function ( html ) {
					var doc = new window.DOMParser().parseFromString( html, 'text/html' );
					var flash = doc.querySelector( '[data-bs-flash]' );
					var secret = doc.querySelector(
						'.beltoft-services-api > .beltoft-services-api__block > .beltoft-services-api__secret'
					);
					var command = doc.querySelector( '[aria-labelledby="beltoft-mcp-cmd"]' );

					function texts( selector ) {
						return Array.prototype.map
							.call( doc.querySelectorAll( selector ), function ( node ) {
								return node.textContent.replace( /\s+/g, ' ' ).trim();
							} )
							.filter( function ( text, i, all ) {
								return text && all.indexOf( text ) === i;
							} );
					}

					return {
						errors: texts( '.woocommerce-error li' ),
						messages: texts( '.woocommerce-message' ),
						flash: flash ? { kind: flash.getAttribute( 'data-bs-flash' ), text: flash.textContent.trim() } : null,
						secret: secret ? secret.textContent.trim() : '',
						command: command ? command.textContent.trim() : ''
					};
				} );
			} );
	}

	/* A form that holds work in progress while something is typed: a read by itself leaves it alone. */
	function field( o ) {
		var f = ui.field( o );

		if ( o.autocomplete ) {
			f.input.setAttribute( 'autocomplete', o.autocomplete );
		}

		return f;
	}

	// -- the page ---------------------------------------------------------------------------------------------------

	function tabLinks( ctx, d ) {
		return d.tabs.map( function ( x ) {
			return { slug: x.slug, title: x.title, href: ctx.routeUrl( logic.tabRoute( x.slug ) ) };
		} );
	}

	function renderAccount( body, ctx, route ) {
		var d = body.data;
		var live = body.live || {};
		var active = logic.activeTab( d.tabs, logic.tabOf( route ) );
		var wrap = h( 'div', { class: 'v2-page v2-server' } );
		var pane = h( 'div', { class: 'v2-pane', id: 'v2-pane', role: 'tabpanel', 'aria-labelledby': 'v2-tab-' + active, tabindex: '-1' } );
		var current = d.tabs.filter( function ( x ) {
			return x.slug === active;
		} )[ 0 ];

		// A token shown once is gone when the customer leaves the two tabs that show it.
		if ( 'api-tokens' !== active && 'claude' !== active ) {
			state.shown = null;
		}

		wrap.appendChild( ui.pageHeader( { title: ctx.shell.account } ) );
		wrap.appendChild(
			ui.tabBar( d.t.acctSections, tabLinks( ctx, d ), active, function ( to ) {
				ctx.navigate( logic.tabRoute( to ), true );
			} )
		);

		// What the classic page prints above its content (for example an email address that is not confirmed yet), on every tab.
		( live.notices || [] ).forEach( function ( n ) {
			wrap.appendChild(
				ui.notice( 'info', n.text, n.label && n.url ? [ ui.button( { label: n.label, tone: 'secondary', href: n.url } ) ] : [] )
			);
		} );

		if ( panes[ active ] && d.panes[ active ] ) {
			pane.appendChild( panes[ active ]( d.panes[ active ], d, live, ctx ) );
		} else {
			pane.appendChild(
				ui.notice( 'info', d.t.acctOther, [
					ctx.shell.other_tab
						? ui.button( { label: ctx.shell.other_tab, href: current ? current.classic : ctx.classic, tone: 'secondary' } )
						: null
				] )
			);
		}

		wrap.appendChild( pane );

		return wrap;
	}

	function renderSupport( body, ctx ) {
		var d = body.data;
		var offer = logic.supportOffer( body.live );
		var wrap = h( 'div', { class: 'v2-page' } );
		var kids = [];

		wrap.appendChild( ui.pageHeader( { title: ctx.shell.account_support } ) );

		if ( offer.tickets ) {
			kids.push( h( 'p', {}, [ d.t.acctSupportText ] ) );
			kids.push(
				h( 'p', { class: 'v2-actions' }, [ ui.button( { label: d.t.acctTickets, tone: 'primary', href: body.live.tickets } ) ] )
			);
		}
		kids.push(
			h( 'p', { class: 'v2-actions' }, [
				ui.button( { label: d.t.acctContact, tone: offer.tickets ? 'secondary' : 'primary', href: d.contact } )
			] )
		);
		wrap.appendChild( ui.section( ctx.shell.account_support, kids ) );

		return wrap;
	}

	// -- the Account details tab ------------------------------------------------------------------------------------

	/* Saves through WooCommerce's own account form. The server's own notice is what the customer reads. */
	function save( ctx, d, p, l, changes, close ) {
		var t = d.t;
		var toast = ui.toast( t.working, 'busy', t.ok );

		return post( p.url, logic.accountFields( l.nonce, l.values, changes ) ).then(
			function ( reply ) {
				var out = logic.outcome( reply, 'wc' );

				if ( ! out.ok ) {
					toast.fail( out.expired ? t.acctExpired : out.text || t.failed );
					// A page that expired gets a new nonce by being read again.
					return out.expired ? ctx.reload().catch( function () {} ) : undefined;
				}
				toast.done( out.text || t.done );
				close();
				// A new password gives a new login cookie, and with it new nonces: the page starts over.
				if ( logic.reloadsPage( changes ) ) {
					window.setTimeout( function () {
						window.location.reload();
					}, 900 );

					return undefined;
				}

				return ctx.reload().catch( function () {} );
			},
			function () {
				toast.fail( t.failed );
			}
		);
	}

	function editDialog( ctx, d, p, l, trigger ) {
		var t = d.t;
		var v = l.values;
		var first = field( {
			label: t.acctFirst,
			name: 'account_first_name',
			value: v.first_name,
			maxlength: 100,
			autocomplete: 'given-name'
		} );
		var last = field( {
			label: t.acctLast,
			name: 'account_last_name',
			value: v.last_name,
			maxlength: 100,
			autocomplete: 'family-name'
		} );
		var display = field( { label: t.acctDisplay, name: 'account_display_name', value: v.display_name, maxlength: 100 } );
		var email = field( {
			label: t.acctEmail,
			name: 'account_email',
			type: 'email',
			value: v.email,
			maxlength: 100,
			autocomplete: 'email'
		} );

		ui.modal( {
			title: t.acctEdit,
			body: h( 'div', {}, [ first.node, last.node, display.node, email.node ] ),
			submit: t.acctSave,
			cancel: t.cancel,
			returnFocus: trigger,
			onSubmit: function ( close ) {
				return save(
					ctx,
					d,
					p,
					l,
					{
						account_first_name: first.input.value.trim(),
						account_last_name: last.input.value.trim(),
						account_display_name: display.input.value.trim(),
						account_email: email.input.value.trim()
					},
					close
				);
			}
		} );
	}

	function passwordDialog( ctx, d, p, l, trigger ) {
		var t = d.t;
		var current = field( {
			label: t.acctCurrentPw,
			name: 'password_current',
			type: 'password',
			maxlength: 256,
			autocomplete: 'current-password'
		} );
		var next = field( { label: t.acctNewPw, name: 'password_1', type: 'password', maxlength: 256, autocomplete: 'new-password' } );
		var again = field( { label: t.acctConfirmPw, name: 'password_2', type: 'password', maxlength: 256, autocomplete: 'new-password' } );

		ui.modal( {
			title: t.acctPassword,
			body: h( 'div', {}, [ h( 'p', { class: 'v2-muted' }, [ t.acctPwText ] ), current.node, next.node, again.node ] ),
			submit: t.acctSave,
			cancel: t.cancel,
			returnFocus: trigger,
			onSubmit: function ( close ) {
				return save(
					ctx,
					d,
					p,
					l,
					{ password_current: current.input.value, password_1: next.input.value, password_2: again.input.value },
					close
				);
			}
		} );
	}

	panes.details = function ( p, d, live, ctx ) {
		var t = d.t;
		var l = live.details;
		var wrap = h( 'div', {} );
		var langs;

		if ( ! l ) {
			return ui.notice( 'info', t.failed );
		}

		wrap.appendChild(
			ui.section( t.acctDetails, [
				ui.facts( [
					{ label: t.acctFirst, value: l.values.first_name || '–' },
					{ label: t.acctLast, value: l.values.last_name || '–' },
					{ label: t.acctDisplay, value: l.values.display_name || '–' },
					{ label: t.acctEmail, value: l.values.email || '–', wide: true }
				] ),
				h( 'p', { class: 'v2-actions' }, [
					ui.button( {
						label: t.acctEdit,
						tone: 'secondary',
						onClick: function ( btn ) {
							editDialog( ctx, d, p, l, btn );
						}
					} ),
					ui.button( {
						label: t.acctChangePw,
						tone: 'secondary',
						onClick: function ( btn ) {
							passwordDialog( ctx, d, p, l, btn );
						}
					} )
				] )
			] )
		);

		langs = logic.languageLinks( p.languages, window.document.documentElement.lang, logic.tabOf( ctx.route ) );
		wrap.appendChild(
			ui.section( t.acctLanguage, [
				h(
					'p',
					{ class: 'v2-actions' },
					langs.map( function ( x ) {
						return x.current
							? h( 'strong', { lang: x.code }, [ x.label ] )
							: h( 'a', { href: x.href, lang: x.code, hreflang: x.code }, [ x.label ] );
					} )
				)
			] )
		);

		return wrap;
	};

	// -- the views --------------------------------------------------------------------------------------------------

	function frame( route, ctx, known ) {
		var d = known( 'account' );

		if ( 'support' === route.split( '/' )[ 0 ] ) {
			return ui.frame( { title: ctx.shell.account_support, sections: [ null ] } );
		}

		return ui.frame( {
			title: ctx.shell.account,
			tabs:
				d && d.tabs && d.t
					? {
							label: d.t.acctSections,
							list: tabLinks( ctx, d ),
							active: logic.activeTab( d.tabs, logic.tabOf( route ) ),
							onSelect: function ( to ) {
								ctx.navigate( logic.tabRoute( to ), true );
							}
					  }
					: 3,
			sections: [ null ]
		} );
	}

	ui.view( {
		segment: 'account',
		names: [ 'account' ],
		// account/<tab> reads account: every tab is in that answer, so a tab switch is made from memory.
		dataRoute: logic.dataRoute,
		title: function ( body, words ) {
			return words.account;
		},
		render: renderAccount,
		frame: frame
	} );

	ui.view( {
		segment: 'support',
		names: [ 'account_support' ],
		dataRoute: logic.dataRoute,
		title: function ( body, words ) {
			return words.account_support;
		},
		render: renderSupport,
		frame: frame
	} );

	window.bsV2Account = {
		panes: panes,
		post: post,
		state: state,
		fill: fill
	};
} )();
