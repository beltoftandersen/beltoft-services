/* The other tabs of the Account details area: Security (the way to two-factor login), API tokens, Use with Claude (connected apps), Licenses and
 * Downloads. They register in window.bsV2Account.panes (account.js). Every change is a post to the classic page that prints the section, with the
 * nonce of its form from the live part; a token is shown once, in the reply to the post that made it, and is kept in memory only.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var A = window.bsV2Account;
	var logic = window.bsV2AccountLogic;
	var h = ui.h;
	var fill = A.fill;
	var panes = A.panes;

	/* One change through a classic post: a toast says it is going on, then what the classic page said; the view is read again. o: { kind
	 * (flash or wc), start, after( reply, out ) }. */
	function run( ctx, d, url, fields, o ) {
		var t = d.t;
		var toast = ui.toast( ( o && o.start ) || t.working, 'busy', t.ok );

		return A.post( url, fields ).then(
			function ( reply ) {
				var out = logic.outcome( reply, ( o && o.kind ) || 'flash' );

				if ( out.ok ) {
					toast.done( out.text || t.done );
				} else {
					toast.fail( out.expired ? t.acctExpired : out.text || t.failed );
				}
				if ( o && o.after ) {
					o.after( reply, out );
				}

				return ctx.reload().catch( function () {} );
			},
			function () {
				toast.fail( t.failed );
			}
		);
	}

	function words( t ) {
		return { copy: t.copy, copied: t.copied, label: '' };
	}

	// -- Security -------------------------------------------------------------------------------------------------

	/* The two-factor wizard of the plugin that owns it, in a frame (the classic Security page without its frame and without the token sections,
	 * which this area draws itself). A page the wizard goes to when it is done ends the frame: what it printed is told, the view is read again. */
	panes.security = function ( p, d, live, ctx ) {
		var frame = ui.embed( {
			src: p.embed,
			title: d.t.acctTwoFactor,
			loading: ctx.shell.loading,
			failed: ctx.shell.failed,
			stay: 'security',
			onDone: function ( notices ) {
				notices.forEach( function ( n ) {
					ui.toast( n.text, 'error' === n.kind ? 'error' : 'ok', d.t.ok );
				} );
				ctx.reload().catch( function () {} );
			}
		} );

		// The wizard has its own panels: the page does not box it again.
		frame.classList.add( 'v2-pane-bare' );

		return frame;
	};

	// -- API tokens -----------------------------------------------------------------------------------------------

	/* The token just made: shown once with a Copy button, taken off the page with Done. */
	function shownBox( d ) {
		var t = d.t;
		var box = h( 'div', { class: 'v2-reveal', 'data-v2-hold': '' } );

		box.appendChild( h( 'p', {}, [ t.acctReady ] ) );
		box.appendChild( ui.copyable( A.state.shown.secret, t ) );
		box.appendChild(
			h( 'p', { class: 'v2-actions' }, [
				ui.button( {
					label: t.acctDone,
					tone: 'secondary',
					onClick: function () {
						A.state.shown = null;
						if ( box.parentNode ) {
							box.parentNode.removeChild( box );
						}
					}
				} )
			] )
		);

		return box;
	}

	function createDialog( ctx, d, p, l, trigger ) {
		var t = d.t;
		var name = ui.field( { label: t.acctName, name: 'token_name', maxlength: 100 } );
		var scope = ui.field( {
			kind: 'select',
			label: t.acctAccess,
			name: 'token_scope',
			value: p.scopes[ 0 ].value,
			options: p.scopes,
			hint: 'emailed' === l.step.kind ? fill( t.acctFullHint, l.step.email ) : null
		} );

		ui.modal( {
			title: t.acctCreate,
			body: h( 'div', {}, [ name.node, scope.node ] ),
			submit: t.acctCreate,
			cancel: t.cancel,
			returnFocus: trigger,
			onSubmit: function ( close ) {
				var chosen = scope.input.value;
				var code;

				if ( '' === name.input.value.trim() ) {
					name.error( t.acctNameNeeded );

					return undefined;
				}
				name.error( '' );

				// Full access: the code we email comes first (the same step as everywhere else in the dashboard).
				code = logic.needsCode( chosen ) ? window.beltoftApi.stepUp( p.purpose, { holder: ctx.holder } ) : Promise.resolve( '' );

				return code.then( function ( typed ) {
					var toast;

					if ( null === typed ) {
						return undefined;
					}
					toast = ui.toast( t.acctCreating, 'busy', t.ok );

					return A.post( p.url, logic.createFields( p, l.nonce, name.input.value.trim(), chosen, typed ) ).then(
						function ( reply ) {
							var out = logic.outcome( reply, 'flash' );

							if ( ! out.ok || ! reply.secret ) {
								toast.fail( out.expired ? t.acctExpired : out.text || t.failed );

								return out.expired ? ctx.reload().catch( function () {} ) : undefined;
							}
							A.state.shown = { secret: reply.secret, command: reply.command };
							toast.done( out.text );
							close();

							return ctx.reload().catch( function () {} );
						},
						function () {
							toast.fail( t.failed );
						}
					);
				} );
			}
		} );
	}

	/* What to do when no documentation address is set: the guide the classic page prints. */
	function guide( p, d ) {
		var t = d.t;
		var kids = [
			h( 'p', {}, [ t.acctGuideText ] ),
			h( 'pre', {}, [ h( 'code', {}, [ p.guide.examples[ 0 ] ] ) ] ),
			ui.table( {
				label: t.acctGuide,
				columns: [
					{
						label: t.acctGuideRequest,
						node: function ( row ) {
							return h( 'code', {}, [ row[ 0 ] ] );
						}
					},
					{
						label: t.acctGuideWhat,
						node: function ( row ) {
							return row[ 1 ];
						}
					},
					{
						label: t.acctAccess,
						node: function ( row ) {
							return row[ 2 ];
						}
					}
				],
				rows: p.guide.rows
			} ),
			h( 'pre', {}, [ h( 'code', {}, [ p.guide.examples[ 1 ] ] ) ] ),
			h( 'p', {}, [ t.acctGuideEnd ] )
		];

		return ui.disclosure( t.acctGuide, h( 'div', {}, kids ) );
	}

	panes[ 'api-tokens' ] = function ( p, d, live, ctx ) {
		var t = d.t;
		var l = live[ 'api-tokens' ];
		var wrap = h( 'div', {} );
		var kids = [];

		if ( ! l ) {
			return ui.notice( 'info', t.failed );
		}
		if ( A.state.shown ) {
			kids.push( shownBox( d ) );
		}

		if ( l.rows.length ) {
			kids.push(
				ui.table( {
					label: t.acctTokens,
					columns: [
						{ label: t.acctName, key: 'name' },
						{ label: t.acctAccess, key: 'access' },
						{ label: t.acctCreated, key: 'created' },
						{ label: t.acctLastUsed, key: 'last_used' },
						{
							label: '',
							sr: t.acctRevoke,
							align: 'end',
							node: function ( row ) {
								return ui.dangerButton( {
									label: t.acctRevoke,
									tone: 'secondary',
									confirmTone: 'danger',
									confirmLabel: t.acctRevoke,
									small: true,
									text: t.acctRevokeAsk,
									t: t,
									onConfirm: function () {
										return run( ctx, d, p.url, logic.tokenFields( p, 'revoke', l.nonce, { token_uuid: row.uuid } ) );
									}
								} );
							}
						}
					],
					rows: l.rows
				} )
			);
		} else {
			kids.push( h( 'p', { class: 'v2-muted' }, [ t.acctNoTokens ] ) );
		}

		if ( p.docs_url ) {
			kids.push(
				h( 'p', { class: 'v2-muted' }, [ t.acctDocsHow + ' ' + t.acctDocsRef ] ),
				h( 'p', { class: 'v2-actions' }, [ ui.button( { label: t.acctDocsRead, tone: 'secondary', href: p.docs_url } ) ] )
			);
		} else if ( p.guide ) {
			kids.push( guide( p, d ) );
		}

		wrap.appendChild(
			ui.section(
				t.acctTokens,
				kids,
				t.acctTokensText,
				l.can_create
					? [
							ui.button( {
								label: t.acctCreate,
								tone: 'primary',
								onClick: function ( btn ) {
									createDialog( ctx, d, p, l, btn );
								}
							} )
					  ]
					: null
			)
		);

		return wrap;
	};

	// -- Use with Claude (MCP) ------------------------------------------------------------------------------------

	function appsTable( p, d, l, ctx ) {
		var t = d.t;

		return ui.table( {
			label: t.acctApp,
			columns: [
				{ label: t.acctApp, key: 'name' },
				{
					label: t.acctAccess,
					node: function ( row ) {
						return row.access + ( row.stale ? ' ' + t.acctStale : '' );
					}
				},
				{ label: t.acctConnected, key: 'connected' },
				{ label: t.acctLastUsed, key: 'last_used' },
				{
					label: '',
					sr: t.acctDisconnect,
					align: 'end',
					node: function ( row ) {
						return ui.button( {
							label: t.acctDisconnect,
							tone: 'secondary',
							small: true,
							onClick: function () {
								return run( ctx, d, p.url, logic.tokenFields( p, 'disconnect', l.nonce, { app_family: row.family } ) );
							}
						} );
					}
				}
			],
			rows: l.apps
		} );
	}

	panes.claude = function ( p, d, live, ctx ) {
		var t = d.t;
		var l = live.claude;
		var wrap = h( 'div', {} );
		var fresh;
		var command;
		var kids = [];

		if ( ! l ) {
			return ui.notice( 'info', t.failed );
		}

		fresh = A.state.shown ? logic.freshCommand( p.command, A.state.shown.command ) : '';
		command = fresh || p.command;

		wrap.appendChild(
			ui.section(
				t.acctClaude,
				[
					h( 'p', {}, [
						l.allowed ? t.acctSwitchOn : t.acctSwitchOff,
						' ',
						ui.button( {
							label: l.allowed ? t.acctTurnOff : t.acctTurnOn,
							tone: 'secondary',
							small: true,
							onClick: function () {
								return run(
									ctx,
									d,
									p.url,
									logic.tokenFields( p, 'mcp_switch', l.nonce, { mcp_allow: logic.switchValue( l.allowed ) } )
								);
							}
						} )
					] )
				],
				t.acctClaudeText
			)
		);

		kids.push( l.apps.length ? appsTable( p, d, l, ctx ) : h( 'p', { class: 'v2-muted' }, [ t.acctNoApps ] ) );
		if ( l.apps.length ) {
			kids.push( h( 'p', { class: 'v2-muted' }, [ t.acctReconnect ] ) );
		}
		if ( l.audit.length ) {
			kids.push(
				ui.group( t.acctAudit, [
					h(
						'ul',
						{ class: 'v2-list' },
						l.audit.map( function ( line ) {
							return h( 'li', {}, [ line ] );
						} )
					)
				] )
			);
		}
		wrap.appendChild( ui.section( t.acctApp, kids ) );

		kids = [];
		if ( ! l.allowed ) {
			kids.push( ui.notice( 'warn', t.acctNeedSwitch ) );
		}
		if ( fresh ) {
			kids.push( ui.notice( 'info', t.acctFresh ) );
		}
		kids.push(
			ui.records(
				[
					{ tag: '1', text: t.acctStep1, fields: [] },
					{ tag: '2', text: t.acctStep2, fields: [ { label: t.acctCommand, value: command } ] },
					{ tag: '3', text: t.acctCheckText, fields: [ { label: t.acctCheck, value: 'claude mcp list' } ] }
				],
				words( t )
			),
			h( 'p', { class: 'v2-muted' }, [ t.acctLinuxMac + ' ' + t.acctThenAsk ] )
		);
		wrap.appendChild( ui.section( t.acctCode, kids ) );

		wrap.appendChild(
			ui.section( t.acctDesktop, [
				ui.records(
					[ { tag: '1', text: t.acctDesktopText, fields: [ { label: t.acctConnector, value: p.address } ] } ],
					words( t )
				)
			] )
		);

		wrap.appendChild( ui.disclosure( t.acctCanDo, h( 'p', {}, [ t.acctCanDoText ] ) ) );

		return wrap;
	};

	// -- Licenses ---------------------------------------------------------------------------------------------------

	/* "Show license key": reads the key of one licence on request and puts it, with a Copy button, in the box under the buttons. */
	function keyButton( ctx, d, row, box ) {
		var t = d.t;
		var button = ui.button( {
			label: t.acctLicKey,
			tone: 'secondary',
			onClick: function () {
				return window.bsV2Servers.call( ctx, 'licence-keys/' + row.id, 'POST', {} ).then( function ( reply ) {
					if ( ! reply.ok || ! reply.data || 'string' !== typeof reply.data.key ) {
						ui.toast( window.bsV2Servers.problem( d, reply, t.failed ), 'error', t.ok );

						return;
					}
					ui.clear( box );
					box.appendChild( ui.copyable( reply.data.key, t ) );
					box.setAttribute( 'data-v2-hold', '' );
					button.hidden = true;
				} );
			}
		} );

		return button;
	}

	panes.licenses = function ( p, d, live, ctx ) {
		var t = d.t;
		var l = live.licenses;
		var wrap = h( 'div', {} );

		if ( ! l || ! l.rows.length ) {
			return ui.empty( t.acctNoLicenses );
		}

		l.rows.forEach( function ( row ) {
			var actions = [];
			var shown = h( 'div', { class: 'v2-reveal' } );
			var kids = [
				ui.facts( [
					{ label: t.acctLicStatus, value: row.status },
					{ label: t.acctLicValid, value: row.expiry },
					row.sites ? { label: t.acctLicSites, value: row.sites } : null,
					row.version ? { label: t.acctLicVersion, value: row.version } : null
				] )
			];

			if ( row.domains.length ) {
				kids.push(
					h(
						'ul',
						{ class: 'v2-list' },
						row.domains.map( function ( domain ) {
							return h( 'li', {}, [
								domain + ' ',
								ui.button( {
									label: t.acctLicFree,
									tone: 'secondary',
									small: true,
									onClick: function () {
										return run( ctx, d, p.url, logic.freeFields( row.id, domain, row.nonce ), { kind: 'wc' } );
									}
								} )
							] );
						} )
					)
				);
			}

			if ( row.can_download ) {
				actions.push( ui.button( { label: fill( t.acctLicDownload, row.version ), tone: 'primary', href: row.download_url } ) );
			}
			if ( row.subscription ) {
				actions.push( ui.button( { label: t.acctLicManage, tone: 'secondary', href: row.subscription } ) );
			}
			// The key is a secret: no answer of the dashboard carries it. A button asks for it (a call that is never cached) and the key stays
			// on the page, held against a redraw, until the customer leaves.
			if ( row.show_key ) {
				actions.push( keyButton( ctx, d, row, shown ) );
			}
			kids.push( h( 'p', { class: 'v2-actions' }, actions ) );
			kids.push( shown );
			wrap.appendChild( ui.section( row.product, kids ) );
		} );

		return wrap;
	};

	// -- Downloads --------------------------------------------------------------------------------------------------

	panes.downloads = function ( p, d, live ) {
		var t = d.t;
		var l = live.downloads;

		if ( ! l || ! l.rows.length ) {
			return ui.empty( t.acctDownloads );
		}

		return ui.section( t.acctDownloads, [
			ui.table( {
				label: t.acctDownloads,
				columns: [
					{ label: t.acctDlProduct, key: 'product' },
					{ label: t.acctDlRemaining, key: 'remaining' },
					{ label: t.acctDlExpires, key: 'expires' },
					{
						label: '',
						sr: t.acctDlGet,
						align: 'end',
						node: function ( row ) {
							return ui.button( { label: row.file || t.acctDlGet, tone: 'secondary', small: true, href: row.url } );
						}
					}
				],
				rows: l.rows
			} )
		] );
	};
} )();
