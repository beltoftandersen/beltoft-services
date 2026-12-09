/* The other tabs of an email domain in the v2 dashboard: Aliases, DNS and Connect, and the DNS guide the Mailboxes tab draws for a domain that
 * needs to try again. They register in window.bsV2Mail.panes (email.js). Drawn only with the components of ui.js; an action is run by S.act()
 * or direct() and goes to the classic route.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var S = window.bsV2Servers;
	var E = window.bsV2Mail;
	var logic = window.bsV2MailLogic;
	var h = ui.h;
	var fill = S.fill;
	var panes = E.panes;

	// -- Aliases --------------------------------------------------------------------------------------------------

	function aliasTable( ctx, d, live ) {
		var t = d.t;

		return ui.table( {
			label: t.mailAliases,
			columns: [
				{
					label: t.mailAliases,
					width: 'wide',
					node: function ( alias ) {
						return h( 'span', { class: 'v2-cell-name' }, [
							alias.shown,
							h( 'span', { class: 'v2-muted' }, [ fill( t.mailAliasGoes, alias.goto.join( ', ' ) ) ] )
						] );
					}
				},
				{
					label: t.actions,
					align: 'end',
					node: function ( alias ) {
						return ui.dangerButton( {
							label: t.delete,
							tone: 'secondary',
							small: true,
							confirmTone: 'danger',
							confirmLabel: t.delete,
							text: t.mailAliasAsk,
							t: t,
							onConfirm: function () {
								return E.direct( ctx, d, {
									path: d.id + '/mail/aliases/' + encodeURIComponent( alias.address ),
									method: 'DELETE',
									start: t.mailDeleting
								} );
							}
						} );
					}
				}
			],
			rows: live.aliases
		} );
	}

	/* The form of a new alias: the name before the @, the mailboxes to tick and, when the setting allows it, other addresses. */
	function newAlias( ctx, d, p, live ) {
		var t = d.t;
		var local = ui.field( { label: t.mailLocal, name: 'alias', maxlength: 64, placeholder: t.mailAliasExample, hint: '@' + p.shown } );
		local.node.classList.add( 'has-suffix' );
		var boxes = ( live.mailboxes || [] ).filter( function ( b ) {
			return b.email;
		} );
		var ticks = boxes.map( function ( b ) {
			return { box: b, tick: ui.check( { label: b.shown + ( b.name ? ' (' + b.name + ')' : '' ), name: 'goto' } ) };
		} );
		var other = p.forward
			? ui.field( {
					kind: 'textarea',
					label: boxes.length ? t.mailOtherAddresses : t.mailAddresses,
					name: 'goto',
					rows: 2,
					placeholder: 'name@example.com',
					hint: t.mailOnePerLine
			  } )
			: null;
		var kids = ticks.map( function ( x ) {
			return x.tick.node;
		} );
		var fields = [ local ].concat( other ? [ other ] : [] );
		var form;
		var mark;

		if ( ! boxes.length && ! p.forward ) {
			kids.push( h( 'p', { class: 'v2-muted' }, [ t.mailMakeBoxFirst ] ) );
		}
		if ( other ) {
			kids.push( other.node );
		} else if ( boxes.length ) {
			kids.push( h( 'p', { class: 'v2-muted' }, [ t.mailChooseBoxes ] ) );
		}

		form = h( 'div', {}, [ local.node, ui.group( t.mailPassOn, kids ) ] );
		mark = E.holdWhileTyped( form, fields );

		return ui.section( t.mailNewAlias, [
			form,
			h( 'p', {}, [
				ui.button( {
					label: t.mailCreateAlias,
					tone: 'primary',
					onClick: function () {
						var goto = logic.aliasTargets(
							ticks
								.filter( function ( x ) {
									return x.tick.input.checked;
								} )
								.map( function ( x ) {
									return x.box.email;
								} ),
							other ? other.input.value : ''
						);

						return E.direct( ctx, d, {
							path: d.id + '/mail/aliases',
							body: { address: local.input.value.trim(), goto: goto },
							start: t.mailAliasing,
							after: function ( reply ) {
								if ( reply.ok ) {
									local.input.value = '';
									mark();
								}
							}
						} );
					}
				} )
			] )
		] );
	}

	panes.aliases = function ( p, d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div', {} );
		var kids = [];
		var wait = ( live.head && live.head.wait ) || '';

		if ( 'ready' !== p.kind ) {
			wrap.appendChild( ui.notice( 'info', wait || t.mailAliasesWhenReady ) );

			return wrap;
		}

		kids.push( h( 'p', { class: 'v2-muted' }, [ p.intro ] ) );
		if ( live.errors && live.errors.aliases ) {
			kids.push( ui.notice( 'warn', live.errors.aliases ) );
		} else if ( ! live.aliases || ! live.aliases.length ) {
			kids.push( h( 'p', {}, [ t.mailNoAliases ] ) );
		} else {
			kids.push( aliasTable( ctx, d, live ) );
		}
		kids.push( h( 'p', { class: 'v2-muted' }, [ live.counts.aliases ] ) );
		wrap.appendChild( ui.section( t.mailAliases, kids ) );

		if ( live.counts.aliases_full ) {
			wrap.appendChild( ui.section( t.mailNewAlias, h( 'p', {}, [ t.mailAliasNoRoom ] ) ) );
		} else {
			wrap.appendChild( newAlias( ctx, d, p, live ) );
		}

		return wrap;
	};

	// -- DNS ------------------------------------------------------------------------------------------------------

	function recordRows( list, t ) {
		return list.map( function ( r ) {
			var fields = [ { label: t.mailDnsName, value: r.label } ];

			if ( r.priority ) {
				fields.push( { label: t.mailDnsPriority, value: r.priority } );
			}
			fields.push( { label: t.mailDnsValue, value: r.value } );
			if ( r.merged ) {
				fields.push( { label: t.mailDnsMerged, value: r.merged } );
			}

			return {
				tag: r.type,
				text: [ r.purpose ].concat( r.notes ).join( ' ' ),
				state: 'none' === r.kind ? null : ui.status( logic.recordTone( r.kind ), r.state ),
				fields: fields
			};
		} );
	}

	function recordList( list, t ) {
		return ui.records( recordRows( list, t ), { copy: t.copy, copied: t.copied, label: t.mailDnsTitle } );
	}

	/* Check now, Try again or the proof check: the button works when the server's gap has passed (and again by itself when it does). */
	function checkButton( ctx, d, g, live ) {
		var t = d.t;
		var next = g.check.kind === 'dns' ? ( live.dns && live.dns.next ) || 0 : 0;
		var label = 'retry' === g.check.kind ? t.mailTryAgain : t.mailCheckNow;
		var state = logic.checkButton( next, Math.floor( Date.now() / 1000 ), label, ( live.dns && live.dns.next_text ) || label );
		var btn = ui.button( {
			label: state.label,
			tone: 'primary',
			disabled: state.disabled,
			onClick: function () {
				return E.run( ctx, d, g.check.kind );
			}
		} );

		if ( state.disabled ) {
			window.setTimeout( function () {
				if ( btn.isConnected && ! btn.hasAttribute( 'data-v2-locked' ) ) {
					btn.disabled = false;
					btn.textContent = label;
				}
			}, state.ms );
		}

		return h( 'p', {}, [ btn ] );
	}

	/* The three kinds of check: the DNS look (a job), the look for the ownership proof (at once), the set up again (queued, no job to follow). */
	function run( ctx, d, kind ) {
		var t = d.t;

		if ( 'dns' === kind ) {
			return S.act(
				ctx,
				d,
				'',
				{},
				{ path: d.id + '/mail/dns/check', body: {}, start: t.mailChecking, done: t.mailChecked, jobWords: true }
			);
		}
		if ( 'retry' === kind ) {
			return S.act(
				ctx,
				d,
				'',
				{},
				{ path: d.id + '/mail/retry', body: {}, follow: false, start: t.mailRetrying, done: t.mailRetrying }
			);
		}

		return checkProof( ctx, d );
	}

	/* The ownership proof is looked for now: the answer says whether the domain is ready; if not, the page says the record is not found yet. */
	function checkProof( ctx, d ) {
		var t = d.t;
		var toast = ui.toast( t.mailChecking, 'busy', t.ok );

		return S.call( ctx, d.id + '/mail/proof/check', 'POST', {} ).then(
			function ( reply ) {
				if ( ! reply.ok ) {
					toast.fail( S.problem( d, reply ) );
				} else if ( reply.data && reply.data.ready ) {
					toast.done( t.mailChecked );
				} else {
					toast.update( t.mailProofNot, 'info' );
				}

				return ctx.reload();
			},
			function () {
				toast.fail( t.failed );
			}
		);
	}

	/* The guide the classic page prints: what it is for, the steps with the records, what is found, and the check. */
	function dnsGuide( ctx, d, p, live ) {
		var t = d.t;
		var g = p.guide;
		var mode = logic.dnsMode( g );
		var kids = [];
		var groups;
		var list;
		var steps;

		if ( 'none' === mode ) {
			return h( 'p', {}, [ t.mailDnsWhenReady ] );
		}

		kids.push( h( 'p', { class: 'v2-muted' }, [ fill( t.mailDnsCount, g.found, g.total ) ] ) );
		groups = logic.dnsGroups( g.records );

		if ( 'done' === mode ) {
			kids.push( ui.notice( 'ok', g.done_text ) );
			g.done_hint.forEach( function ( line ) {
				kids.push( S.lines( line ) );
			} );
			groups.recommended = groups.recommended.filter( function ( r ) {
				return 'ok' !== r.kind;
			} );
			if ( groups.recommended.length ) {
				kids.push( ui.group( t.mailRecommended, [ recordList( groups.recommended, t ) ] ) );
			}
		} else {
			if ( g.why ) {
				kids.push( h( 'p', {}, [ g.why ] ) );
			}
			list = [];
			if ( groups.needed.length ) {
				list.push( ui.group( t.mailNeeded, [ recordList( groups.needed, t ) ] ) );
			}
			if ( groups.recommended.length ) {
				list.push( ui.group( t.mailRecommended, [ recordList( groups.recommended, t ) ] ) );
			}
			list = 'folded' === mode ? [ ui.disclosure( g.collapse, h( 'div', {}, list ) ) ] : list;

			if ( 'ours' === p.mode ) {
				g.steps.forEach( function ( line ) {
					kids.push( h( 'p', {}, [ line ] ) );
				} );
				kids = kids.concat( list );
			} else {
				steps = g.steps.map( function ( line, i ) {
					return h( 'li', {}, [ line ].concat( 1 === i ? list : [] ) );
				} );
				kids.push( h( 'ol', { class: 'v2-steps' }, steps ) );
			}
			g.hints.forEach( function ( line ) {
				kids.push( S.lines( line ) );
			} );
			g.notes.forEach( function ( line ) {
				kids.push( S.lines( line ) );
			} );
		}

		if ( g.check && ! g.done ) {
			kids.push( checkButton( ctx, d, g, live ) );
		}
		if ( g.when ) {
			kids.push( h( 'p', { class: 'v2-muted' }, [ g.when ] ) );
		}

		return ui.group( g.title, kids );
	}

	panes.dns = function ( p, d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div', {} );
		var dns = live.dns || {};
		var kids = [];

		if ( 'ready' === p.kind && dns.notice ) {
			kids.push( ui.notice( 'bad' === dns.tone ? 'error' : 'warn', logic.noticeText( dns.word, dns.notice ) ) );
		}
		kids.push( dnsGuide( ctx, d, p, live ) );
		wrap.appendChild( ui.section( t.mailDnsTitle, kids ) );

		return wrap;
	};

	// -- Connect --------------------------------------------------------------------------------------------------

	/* The four ways to connect as one table (what it is for, server, port, security), as the classic page prints them. */
	function uses( p, t ) {
		var rows = [
			{ title: t.mailImap, port: p.imap, security: t.mailSsl },
			{ title: t.mailPop, port: p.pop, security: t.mailSsl },
			{ title: fill( t.mailSmtpPort, p.smtp[ 0 ] ), port: p.smtp[ 0 ], security: t.mailSsl },
			{ title: fill( t.mailSmtpPort, p.smtp[ 1 ] ), port: p.smtp[ 1 ], security: t.mailStarttls }
		];

		return ui.table( {
			label: t.mailConnectTitle,
			columns: [
				{
					label: null,
					sr: t.mailConnectTitle,
					node: function ( r ) {
						return r.title;
					}
				},
				{
					label: t.mailServer,
					node: function ( r ) {
						return ui.copyable( p.host, t );
					}
				},
				{
					label: t.mailPort,
					node: function ( r ) {
						return ui.copyable( String( r.port ), t );
					}
				},
				{
					label: t.mailSecurity,
					node: function ( r ) {
						return r.security;
					}
				}
			],
			rows: rows
		} );
	}

	panes.settings = function ( p, d ) {
		var t = d.t;
		var wrap = h( 'div', {} );
		var kids = [];
		var plan = p.plan;

		if ( ! p.host ) {
			kids.push( h( 'p', {}, [ t.mailConnectNone ] ) );
		} else {
			kids.push(
				h( 'p', { class: 'v2-muted' }, [ t.mailConnectText ] ),
				uses( p, t )
			);
		}
		if ( p.dav ) {
			kids.push( h( 'p', {}, [ fill( t.mailDav, p.dav ) ] ) );
		}
		if ( p.guide || p.webmail ) {
			kids.push(
				h( 'p', { class: 'v2-actions' }, [
					p.webmail ? ui.button( { label: t.mailWebmail, tone: 'primary', href: p.webmail, external: true } ) : null,
					p.guide ? ui.button( { label: t.mailGuide, tone: 'link', href: p.guide } ) : null
				] )
			);
		}
		wrap.appendChild( ui.section( t.mailConnectTitle, kids ) );

		kids = [
			ui.facts(
				[
					{ label: t.mailMailboxes, value: String( plan.mailboxes ) },
					{ label: t.mailSizeEach, value: plan.quota },
					{ label: t.mailAliases, value: String( plan.aliases ) }
				],
				t
			)
		];
		wrap.appendChild( ui.section( t.mailYourPlan, kids ) );
		if ( p.send.length ) {
			wrap.appendChild(
				ui.section(
					t.mailSendLimits,
					p.send
						.map( function ( line ) {
							return h( 'p', {}, [ line ] );
						} )
						.concat( [ S.lines( t.mailSendNote ) ] )
				)
			);
		}

		return wrap;
	};

	E.dnsGuide = dnsGuide;
	E.checkProof = checkProof;
	E.run = run;
} )();
