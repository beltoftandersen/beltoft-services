/* The Email area of the v2 dashboard: the list of email domains, one domain's header and its Mailboxes tab (the plan, the domains of the plan, the
 * mailboxes, a new mailbox, a new password, the password shown once). The other tabs are in mail-tabs.js and register in window.bsV2Mail.panes.
 * Drawn only with the components of ui.js; every action goes to the classic route through S.act() or S.call() of servers.js.
 *
 * Data: the domain view from the dashboard's data call (static part, cached per customer, with every tab's pane) and its live part (the state,
 * the mailboxes and aliases the mail server holds, the counts, the Check now gap). ctx comes from app.js.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var S = window.bsV2Servers;
	var logic = window.bsV2MailLogic;
	var h = ui.h;
	var fill = S.fill;
	var panes = {};
	/* The password the customer has asked for and has on screen: kept in memory only, for this domain, and gone with the page. */
	var shown = { id: 0, email: '', password: '' };

	function tabUrl( ctx, slug, tab ) {
		return ctx.routeUrl( 'email/' + slug + ( 'overview' === tab ? '' : '/' + tab ) );
	}

	/* A change the route makes at once (a 200 or 201, not a queued job): a toast says it is going on, then how it ended, and the view is read
	 * again. o: { path, method, body, start, done, after( reply ) }. Resolves to the reply. */
	function direct( ctx, d, o ) {
		var t = d.t;
		var toast = ui.toast( o.start || t.working, 'busy', t.ok );

		return S.call( ctx, o.path, o.method || 'POST', o.body ).then(
			function ( reply ) {
				if ( reply.ok ) {
					toast.done( o.done || ( reply.data && reply.data.message ) || t.done );
				} else {
					toast.fail( S.problem( d, reply ) );
				}
				if ( o.after ) {
					o.after( reply );
				}

				return ctx.reload().then(
					function () {
						return reply;
					},
					function () {
						return reply;
					}
				);
			},
			function () {
				toast.fail( t.failed );
			}
		);
	}

	/* A password field: the browser must not offer a saved password for it. */
	function secretField( o ) {
		var f = ui.field( Object.assign( { type: 'password', maxlength: 128 }, o ) );

		f.input.setAttribute( 'autocomplete', 'new-password' );

		return f;
	}

	/* Marks a form while something is typed in it, so a read by itself leaves it alone (the head only is drawn anew). */
	function holdWhileTyped( box, fields ) {
		function mark() {
			var filled = fields.some( function ( f ) {
				return '' !== f.input.value;
			} );

			if ( filled ) {
				box.setAttribute( 'data-v2-hold', '' );
			} else {
				box.removeAttribute( 'data-v2-hold' );
			}
		}

		fields.forEach( function ( f ) {
			f.input.addEventListener( 'input', mark );
		} );

		return mark;
	}

	// -- the list -------------------------------------------------------------------------------------------------

	function renderList( body, ctx ) {
		var rows = body.data.rows;
		var live = ( body.live && body.live.rows ) || {};
		var wrap = h( 'div', { class: 'v2-page' } );
		var shell = ctx.shell;

		wrap.appendChild(
			ui.pageHeader( {
				title: shell.email,
				actions: ( rows.length ? body.data.buttons || [] : [] ).map( function ( b, i, all ) {
					return ui.button( { label: b.label, tone: all.length - 1 === i ? 'primary' : 'secondary', href: b.url } );
				} )
			} )
		);

		if ( ! rows.length ) {
			wrap.appendChild( ui.emptyOffer( shell.email_none, ( body.data.buttons || [] )[ 0 ], ctx ) );

			return wrap;
		}

		wrap.appendChild(
			ui.table( {
				label: shell.email,
				cls: 'v2-table--servers',
				columns: [
					{
						label: shell.email_domain,
						width: 'wide',
						node: function ( row ) {
							return h( 'span', { class: 'v2-cell-name' }, [
								h( 'a', { href: row.route ? ctx.routeUrl( row.route ) : row.url, 'data-v2': row.route ? true : null }, [
									row.name
								] )
							] );
						}
					},
					{
						label: shell.state,
						node: function ( row ) {
							var l = live[ row.id ] || {};

							return h( 'span', { class: 'v2-cell-state' }, [ ui.status( l.tone, l.state || '' ) ] );
						}
					},
					{
						label: shell.email_mailboxes,
						node: function ( row ) {
							return h( 'span', { class: 'v2-muted' }, [ ( live[ row.id ] || {} ).details || '' ] );
						}
					}
				],
				rows: rows
			} )
		);

		return wrap;
	}

	// -- one domain -----------------------------------------------------------------------------------------------

	function header( body, ctx ) {
		var d = body.data;
		var head = ( body.live && body.live.head ) || {};
		var st = logic.headStatus( head );
		var wrap = h( 'div', { class: 'v2-server-head' }, [
			ui.pageHeader( {
				back: { href: ctx.routeUrl( 'email' ), label: ctx.shell.email_back, v2: true },
				title: d.name,
				status: ui.status( st.tone, st.text ),
				meta: [ d.label ]
			} )
		] );

		if ( head.message ) {
			wrap.appendChild( ui.notice( 'failed' === head.kind ? 'error' : 'info', head.message ) );
		}
		if ( head.working && head.label ) {
			wrap.appendChild( ui.notice( 'info', head.label ) );
		}

		return wrap;
	}

	function renderDomain( body, ctx, tab ) {
		var d = body.data;
		var slug = ctx.slug;
		var live = body.live || {};
		var active = d.tabs.some( function ( x ) {
			return x.slug === tab;
		} )
			? tab
			: 'overview';
		var wrap = h( 'div', { class: 'v2-page v2-server' } );
		var pane = h( 'div', { class: 'v2-pane', id: 'v2-pane', role: 'tabpanel', 'aria-labelledby': 'v2-tab-' + active, tabindex: '-1' } );
		var current = d.tabs.filter( function ( x ) {
			return x.slug === active;
		} )[ 0 ];

		// A password shown for another domain is not this one's: it goes when a different domain is opened.
		if ( shown.id && shown.id !== d.id ) {
			shown = { id: 0, email: '', password: '' };
		}

		wrap.appendChild( header( body, ctx ) );
		wrap.appendChild(
			ui.tabBar(
				d.t.mailSections,
				d.tabs.map( function ( x ) {
					return { slug: x.slug, title: x.title, href: tabUrl( ctx, slug, x.slug ) };
				} ),
				active,
				function ( to ) {
					ctx.navigate( 'email/' + slug + ( 'overview' === to ? '' : '/' + to ), true );
				}
			)
		);

		if ( panes[ active ] && d.panes[ active ] ) {
			pane.appendChild( panes[ active ]( d.panes[ active ], d, live, ctx ) );
		} else {
			pane.appendChild(
				ui.notice( 'info', d.t.noPane, [
					ctx.shell.other_tab
						? ui.button( { label: ctx.shell.other_tab, href: current ? current.classic : d.classic, tone: 'secondary' } )
						: null
				] )
			);
		}

		// While a change runs on the domain no other can start (the route would refuse it): the buttons say so, as the classic page's lock does.
		if ( live.head && live.head.working ) {
			pane.querySelectorAll( 'button.v2-btn' ).forEach( function ( b ) {
				if ( ! b.closest( '.v2-copy, .v2-details' ) && ! b.hasAttribute( 'data-copy' ) ) {
					b.disabled = true;
					b.setAttribute( 'data-v2-locked', '' );
				}
			} );
		}

		wrap.appendChild( pane );

		return wrap;
	}

	// -- the Mailboxes tab ----------------------------------------------------------------------------------------

	/* The plan's domains: the list, the way to add one or remove this one. */
	function planBlock( ctx, d, p, live ) {
		var t = d.t;
		var plan = p.plan;
		var mode = logic.planMode( p, live );
		var kids = [];
		var parts;
		var domain;

		if ( 'none' === mode ) {
			return null;
		}

		if ( ! plan.is_root ) {
			parts = logic.sentenceParts( t.mailPartOf, plan.root.name );
			kids.push(
				h( 'p', {}, [
					parts[ 0 ],
					h( 'a', { href: ctx.routeUrl( plan.root.route ), 'data-v2': true }, [ plan.root.domain ] ),
					parts[ 1 ]
				] )
			);
		}
		kids.push(
			ui.group( plan.count, [
				h(
					'ul',
					{ class: 'v2-list' },
					plan.members.map( function ( m ) {
						return h( 'li', {}, [
							m.current
								? h( 'strong', {}, [ m.domain ] )
								: h( 'a', { href: ctx.routeUrl( m.route ), 'data-v2': true }, [ m.domain ] )
						] );
					} )
				)
			] )
		);

		if ( 'remove-later' === mode ) {
			kids.push(
				h( 'p', {}, [ ui.button( { label: t.mailRemoveDomain, tone: 'secondary', disabled: true } ) ] ),
				h( 'p', { class: 'v2-muted' }, [ t.mailRemoveLater ] )
			);
		} else if ( 'remove-blocked' === mode ) {
			kids.push( h( 'p', { class: 'v2-muted' }, [ t.mailRemoveFirst ] ) );
		} else if ( 'remove' === mode ) {
			kids.push(
				h( 'p', {}, [
					ui.dangerButton( {
						label: t.mailRemoveDomain,
						tone: 'secondary',
						confirmTone: 'danger',
						confirmLabel: t.remove,
						text: plan.remove_ask,
						t: t,
						onConfirm: function () {
							return direct( ctx, d, {
								path: d.id + '/mail-domains/' + encodeURIComponent( p.raw ),
								method: 'DELETE',
								start: t.mailRemoving,
								after: function ( reply ) {
									// The page of a removed domain is gone: back to the first domain of the plan.
									if ( reply.ok ) {
										ctx.navigate( plan.root.route, true );
									}
								}
							} );
						}
					} )
				] )
			);
		} else if ( 'full' === mode ) {
			kids.push( h( 'p', {}, [ t.mailPlanFull ] ) );
		} else if ( 'add' === mode ) {
			kids.push( addDomain( ctx, d, p ) );
		}

		return ui.section( t.mailDomainsTitle, kids );
	}

	/* The way to add a domain to the plan: a button that opens the form (one of the customer's zones with us, or a domain at another
	 * provider; only the control of the chosen radio is shown), and the register and transfer buttons next to it. */
	function addDomain( ctx, d, p ) {
		var t = d.t;
		var zones = p.plan.zones;
		var kids = [];

		function openForm( opener ) {
			var own = ui.field( { label: t.mailOwn, name: 'domain', maxlength: 253, placeholder: 'example.com', hint: t.mailOwnHelp } );
			var zone = zones.length
				? ui.field( {
						kind: 'select',
						label: t.mailOurs,
						name: 'zone',
						value: zones[ 0 ].value,
						options: zones.map( function ( z ) {
							return { value: z.value, label: z.label };
						} )
				  } )
				: null;
			var mode = ui.choices( {
				legend: t.mailAddDomain,
				list: true,
				value: zones.length ? 'ours' : 'own',
				options: zones.length
					? [
							{ value: 'ours', label: t.mailOurs },
							{ value: 'own', label: t.mailOwn }
					  ]
					: [ { value: 'own', label: t.mailOwn } ]
			} );

			function sync() {
				var show = logic.domainControls( mode.value(), zones.length > 0 );

				if ( zone ) {
					zone.node.hidden = ! show.zone;
				}
				own.node.hidden = ! show.own;
			}

			mode.node.addEventListener( 'change', sync );
			sync();

			ui.modal( {
				title: t.mailAddDomain,
				body: h( 'div', {}, [ mode.node, zone ? zone.node : null, own.node ] ),
				submit: t.mailAddDomain,
				cancel: t.cancel,
				returnFocus: opener,
				onSubmit: function ( close ) {
					var ours = 'ours' === mode.value();

					own.error( '' );

					return direct( ctx, d, {
						path: d.id + '/mail-domains',
						body: { mode: ours ? 'ours' : 'own', domain: ours ? zone.input.value : own.input.value.trim() },
						start: t.mailAdding,
						after: function ( reply ) {
							if ( reply.ok ) {
								close();
							}
						}
					} );
				}
			} );
		}

		kids.push(
			ui.button( {
				label: t.mailAddDomain,
				tone: 'primary',
				onClick: function ( btn ) {
					openForm( btn );
				}
			} )
		);
		if ( p.plan.register ) {
			kids.push( ui.button( { label: t.mailRegister, tone: 'secondary', href: p.plan.register } ) );
			if ( p.plan.transfer ) {
				kids.push( ui.button( { label: t.mailTransfer, tone: 'secondary', href: p.plan.transfer } ) );
			}
		}

		return h( 'p', { class: 'v2-actions' }, kids );
	}

	/* The new password of a mailbox, chosen by the customer: a dialog with the two fields; the route asks for the code we email. */
	function passwordDialog( ctx, d, p, box, trigger ) {
		var t = d.t;
		var pw = secretField( { label: t.mailNewPassword, name: 'password', hint: p.password.hint } );
		var again = secretField( { label: t.mailRepeat, name: 'password_again' } );
		var body = h( 'div', {}, [ h( 'p', { class: 'v2-muted' }, [ t.mailNewPasswordText ] ), pw.node, again.node ] );

		ui.modal( {
			title: t.mailNewPassword + ': ' + box.shown,
			body: body,
			submit: t.mailSetPassword,
			cancel: t.cancel,
			returnFocus: trigger,
			onSubmit: function ( close ) {
				var bad = logic.passwordProblem( pw.input.value, again.input.value, box.email, p.password.min, p.password.max );

				if ( bad ) {
					pw.error( fill( t[ bad.key ], bad.a, bad.b ) );

					return undefined;
				}
				pw.error( '' );

				return S.act(
					ctx,
					d,
					'',
					{},
					{
						path: d.id + '/mail/mailboxes/' + encodeURIComponent( box.email ) + '/password',
						body: { password: pw.input.value, password_again: again.input.value },
						step: 'mail_password',
						start: t.mailResetStart,
						done: fill( t.mailPasswordSet, box.email ),
						close: function () {
							pw.input.value = '';
							again.input.value = '';
							close();
						}
					}
				);
			}
		} );
	}

	/* A password that was made for the customer and has not been shown yet: shown once, with the code we email. */
	function reveal( ctx, d, box ) {
		var t = d.t;
		var toast = ui.toast( t.revealStart, 'busy', t.ok );

		return window.beltoftApi.stepUp( 'mail_password', { holder: ctx.holder } ).then( function ( code ) {
			if ( ! code ) {
				toast.close();

				return undefined;
			}

			return S.call( ctx, d.id + '/mail-reveal', 'POST', { email: box.email, step_code: code } ).then( function ( reply ) {
				if ( ! logic.revealed( reply ) ) {
					toast.fail( 409 === reply.status ? t.gone : S.problem( d, reply ) );

					return 409 === reply.status ? ctx.reload() : undefined;
				}
				shown = { id: d.id, email: box.email, password: reply.data.password };
				toast.done( t.revealDone );

				return ctx.reload();
			} );
		} );
	}

	/* The password on screen: a line to copy, what it is, and a Done that takes it off the page. */
	function shownBox( ctx, d ) {
		var t = d.t;
		var out = h( 'div', { class: 'v2-reveal', 'data-v2-hold': '' } );

		out.appendChild( h( 'p', {}, [ fill( t.mailPasswordFor, shown.email ) ] ) );
		out.appendChild( ui.copyable( shown.password, t ) );
		out.appendChild( S.lines( t.passwordOnce ) );
		out.appendChild(
			h( 'p', {}, [
				ui.button( {
					label: t.done,
					tone: 'secondary',
					onClick: function () {
						shown = { id: 0, email: '', password: '' };

						return ctx.reload();
					}
				} )
			] )
		);

		return out;
	}

	function mailboxTable( ctx, d, p, live ) {
		var t = d.t;

		return ui.table( {
			label: t.mailMailboxes,
			columns: [
				{
					label: t.mailMailbox,
					width: 'wide',
					node: function ( box ) {
						return h( 'span', { class: 'v2-cell-name' }, [
							box.shown,
							box.name ? h( 'span', { class: 'v2-muted' }, [ box.name ] ) : null
						] );
					}
				},
				{
					label: t.status,
					node: function ( box ) {
						var st = logic.boxState( box, live.held );

						return ui.status( st.tone, t[ st.key ] );
					}
				},
				{
					label: t.mailStorage,
					node: function ( box ) {
						return h( 'span', { class: 'v2-muted' }, [ box.usage ] );
					}
				},
				{
					label: t.actions,
					align: 'end',
					node: function ( box ) {
						return h( 'span', { class: 'v2-actions' }, [
							logic.canReveal( box, shown )
								? ui.button( {
										label: t.showPasswordOnce,
										tone: 'secondary',
										small: true,
										onClick: function () {
											return reveal( ctx, d, box );
										}
								  } )
								: null,
							ui.button( {
								label: t.mailNewPassword,
								tone: 'secondary',
								small: true,
								onClick: function ( btn ) {
									passwordDialog( ctx, d, p, box, btn );
								}
							} ),
							ui.dangerButton( {
								label: t.delete,
								tone: 'secondary',
								small: true,
								confirmTone: 'danger',
								confirmLabel: t.mailDeleteMailbox,
								text: t.mailDeleteText,
								phrase: p.phrase,
								t: t,
								onConfirm: function ( word ) {
									return direct( ctx, d, {
										path:
											d.id +
											'/mail/mailboxes/' +
											encodeURIComponent( box.email ) +
											'?confirm=' +
											encodeURIComponent( word ),
										method: 'DELETE',
										start: t.mailDeleting
									} );
								}
							} )
						] );
					}
				}
			],
			rows: live.mailboxes
		} );
	}

	/* A new mailbox: a button that opens the form (the name before the @, a name to show, the password twice, and a size when the plan
	 * allows a smaller one); when the plan's mailboxes are used up, the classic sentence stands instead. */
	function newMailbox( ctx, d, p, live ) {
		var t = d.t;

		if ( live.counts.boxes_full ) {
			return ui.section( t.mailNewMailbox, [
				h( 'p', {}, [
					t.mailNoRoom,
					live.upgrade ? ' ' : null,
					live.upgrade ? h( 'a', { href: live.upgrade }, [ t.mailChangePlan ] ) : null
				] )
			] );
		}

		function openForm( opener ) {
			var local = ui.field( { label: t.mailLocal, name: 'local', maxlength: 64, placeholder: 'info', hint: '@' + p.shown } );
			local.node.classList.add( 'has-suffix' );
			var name = ui.field( { label: t.mailNameShown, name: 'name', maxlength: 100 } );
			var pw = secretField( { label: t.mailPassword, name: 'password', hint: p.password.hint } );
			var again = secretField( { label: t.mailRepeat, name: 'password_again' } );
			var size = p.size_choice
				? ui.field( { label: fill( t.mailSizeGb, p.limits.quota ), name: 'size', type: 'number', inputmode: 'numeric' } )
				: null;
			var fields = [ local, name, pw, again ].concat( size ? [ size ] : [] );

			ui.modal( {
				title: t.mailNewMailbox,
				body: h(
					'div',
					{},
					[ h( 'p', { class: 'v2-muted' }, [ fill( t.mailEachHas, p.limits.quota ) ] ) ].concat(
						fields.map( function ( f ) {
							return f.node;
						} )
					)
				),
				submit: t.mailCreate,
				cancel: t.cancel,
				returnFocus: opener,
				onSubmit: function ( close ) {
					var address = local.input.value.trim() + '@' + p.raw;
					var bad = local.input.value.trim()
						? logic.passwordProblem( pw.input.value, again.input.value, address, p.password.min, p.password.max )
						: null;
					var body = {
						local: local.input.value.trim(),
						name: name.input.value.trim(),
						password: pw.input.value,
						password_again: again.input.value
					};

					pw.error( '' );
					if ( bad ) {
						pw.error( fill( t[ bad.key ], bad.a, bad.b ) );

						return undefined;
					}
					if ( size && size.input.value.trim() ) {
						body.quota_mb = Math.round( parseFloat( size.input.value ) * 1024 );
					}

					return S.act(
						ctx,
						d,
						'',
						{},
						{
							path: d.id + '/mail/mailboxes',
							body: body,
							start: t.mailCreating,
							done: fill( t.mailBoxReady, address ),
							close: function () {
								fields.forEach( function ( f ) {
									f.input.value = '';
								} );
								close();
							}
						}
					);
				}
			} );
		}

		return h( 'p', {}, [
			ui.button( {
				label: t.mailNewMailbox,
				tone: 'primary',
				onClick: function ( btn ) {
					openForm( btn );
				}
			} )
		] );
	}

	panes.overview = function ( p, d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div', { class: 'v2-overview' } );
		var head = live.head || {};
		var counts = live.counts || {};
		var rows = [];
		var plan;
		var facts;
		var block;
		var dns = live.dns || {};
		var guide = d.panes.dns ? d.panes.dns.guide : null;

		rows.push( { label: t.status, value: head.badge || '' } );
		if ( p.included ) {
			rows.push( { label: t.mailPlan, value: p.included } );
		}
		rows.push( { label: t.mailMailboxes, value: counts.used || '' } );
		if ( p.plan.members.length > 1 ) {
			rows.push( { label: t.mailOnDomain, value: String( counts.on_domain ) } );
		}
		rows.push( { label: t.mailSizeEach, value: p.limits.quota }, { label: t.mailAliasesAllowed, value: String( p.limits.aliases ) } );
		facts = ui.section( null, ui.facts( rows, t ) );
		plan = planBlock( ctx, d, p, live );

		if ( 'ready' !== p.kind ) {
			if ( head.wait ) {
				wrap.appendChild( ui.notice( 'info', head.wait ) );
			}
			if ( 'failed' === p.kind && guide ) {
				wrap.appendChild( window.bsV2Mail.dnsGuide( ctx, d, d.panes.dns, live ) );
			}
			if ( 'building' === p.kind && p.proof ) {
				wrap.appendChild(
					h( 'p', {}, [
						ui.button( {
							label: t.mailCheckNow,
							tone: 'secondary',
							onClick: function () {
								return window.bsV2Mail.checkProof( ctx, d );
							}
						} )
					] )
				);
			}
			wrap.appendChild( facts );
			if ( plan ) {
				wrap.appendChild( plan );
			}

			return wrap;
		}

		// A ready domain: the missing records, the mailboxes and the way to make one, then the plan's facts, then its domains.
		if ( dns.notice ) {
			block = ui.notice( 'bad' === dns.tone ? 'error' : 'warn', logic.noticeText( dns.word, dns.notice ), [
				h( 'a', { href: tabUrl( ctx, ctx.slug, 'dns' ), 'data-v2': true }, [ t.mailShowDns ] )
			] );
			wrap.appendChild( block );
		}

		block = [];
		if ( live.errors && live.errors.mailboxes ) {
			block.push( ui.notice( 'warn', live.errors.mailboxes ) );
		} else if ( ! live.mailboxes || ! live.mailboxes.length ) {
			block.push( h( 'p', {}, [ t.mailNoBoxes ] ) );
		} else {
			if ( shown.id === d.id && shown.password ) {
				block.push( shownBox( ctx, d ) );
			}
			block.push( mailboxTable( ctx, d, p, live ), S.lines( t.mailSenderName ) );
		}
		wrap.appendChild( ui.section( t.mailMailboxes, block ) );
		wrap.appendChild( newMailbox( ctx, d, p, live ) );
		wrap.appendChild( facts );
		if ( plan ) {
			wrap.appendChild( plan );
		}

		return wrap;
	};

	// -- the view -------------------------------------------------------------------------------------------------

	/* A pane the customer is in the middle of (a password on screen, a form with text in it) is left as it is when the domain is read again:
	 * only the head (name, state, the running change) is drawn anew. */
	function partial( body, ctx, view ) {
		var held = 'email_domain' === body.name ? view.querySelector( '[data-v2-hold]' ) : null;
		var head = held ? view.querySelector( '.v2-server-head' ) : null;

		if ( ! head ) {
			return false;
		}
		head.parentNode.replaceChild( header( body, ctx ), head );

		return true;
	}

	/* The page while it is read: the list with its heading and columns, a domain with the back link and the tabs of the last one seen. */
	function frame( route, ctx, known, on ) {
		var parts = route.split( '/' );
		var shell = ctx.shell;
		var d = known( 'email_domain' );
		var row = logic.rowOf( on, parts.slice( 0, 2 ).join( '/' ) );

		function cell( size ) {
			return function () {
				return ui.bar( size );
			};
		}

		if ( parts.length < 2 ) {
			return ui.frame( {
				title: shell.email,
				body: ui.table( {
					label: shell.email,
					cls: 'v2-table--servers',
					columns: [
						{ label: shell.email_domain, width: 'wide', node: cell( 'long' ) },
						{ label: shell.state, node: cell( 'short' ) },
						{ label: shell.email_mailboxes, node: cell( 'mid' ) }
					],
					rows: [ {}, {}, {} ]
				} )
			} );
		}

		return ui.frame( {
			back: { href: ctx.routeUrl( 'email' ), label: shell.email_back, v2: true },
			title: row ? row.name : '',
			tabs:
				d && d.tabs && d.t
					? {
							label: d.t.mailSections,
							list: d.tabs.map( function ( x ) {
								return { slug: x.slug, title: x.title, href: tabUrl( ctx, parts[ 1 ], x.slug ) };
							} ),
							active: logic.tabOf( route ),
							onSelect: function ( to ) {
								ctx.navigate( 'email/' + parts[ 1 ] + ( 'overview' === to ? '' : '/' + to ), true );
							}
					  }
					: 4,
			sections: [ null, null ]
		} );
	}

	ui.view( {
		segment: 'email',
		names: [ 'email_domains', 'email_domain' ],
		// email/<slug>/<tab> reads email/<slug>: every tab is in that answer, so a tab switch is made from memory.
		dataRoute: logic.dataRoute,
		title: function ( body, words ) {
			return 'email_domain' === body.name ? body.data.name : words.email;
		},
		render: function ( body, ctx, route ) {
			return 'email_domain' === body.name ? renderDomain( body, ctx, logic.tabOf( route ) ) : renderList( body, ctx );
		},
		partial: partial,
		wait: function ( body ) {
			return logic.wait( body );
		},
		frame: frame
	} );

	// The email rows of the overview: the same table as the list.
	ui.part( 'overview.mail', function ( rows, live, ctx ) {
		return renderList( { data: { rows: rows, buttons: [] }, live: { rows: live } }, ctx ).querySelector( '.v2-table' );
	} );

	window.bsV2Mail = {
		panes: panes,
		direct: direct,
		secretField: secretField,
		holdWhileTyped: holdWhileTyped
	};
} )();
