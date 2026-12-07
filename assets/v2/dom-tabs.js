/* The tabs of one domain in the v2 dashboard, after the Overview (domains.js): DNS records, Name servers, Security, Transfer, Danger zone.
 * Every one is drawn from its pane (static, cached) and the live part, with the components of ui.js. A job goes through the shared S.act()
 * of servers.js to the classic route; the three things the classic page takes as a plain form (auto-renew, stop DNS hosting) go through
 * the same post, with the nonce the live part holds. The DNS records are read from the classic records route when the tab is opened.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var S = window.bsV2Servers;
	var D = window.bsV2Dom;
	var logic = window.bsV2DomLogic;
	var h = ui.h;
	var fill = S.fill;
	var panes = D.panes;
	/* The transfer code the customer asked for and has on screen: kept in memory only, for this domain, and gone with the page. */
	var shown = { id: 0, code: '' };

	function paragraphs( list ) {
		return list.map( function ( text ) {
			return h( 'p', {}, [ text ] );
		} );
	}

	// -- DNS records ------------------------------------------------------------------------------------------------

	/* The records of the zone, read from the classic records route. At most a few at first; the button shows the rest. */
	function recordsBox( ctx, d, p ) {
		var t = d.t;
		var box = h( 'div', {}, [ ui.loadingRows( 3 ) ] );
		var all = false;
		var rows = [];

		function draw() {
			var list = logic.recordsShown( rows, all, 15 );

			ui.clear( box );
			if ( ! rows.length ) {
				box.appendChild( ui.empty( t.dnsEmpty ) );

				return;
			}
			box.appendChild(
				ui.records(
					list.map( function ( row ) {
						var r = logic.recordFields( row, t, fill );

						return {
							tag: r.tag,
							text: r.text,
							state: r.off ? ui.status( 'off', t.dnsOff ) : null,
							fields: r.fields
						};
					} ),
					{ copy: t.copy, copied: t.copied, label: t.dnsRecords }
				)
			);
			if ( rows.length > list.length || ( all && rows.length > 15 ) ) {
				box.appendChild(
					h( 'p', {}, [
						ui.button( {
							label: all ? t.dnsShowFewer : fill( t.dnsShowAll, rows.length ),
							tone: 'secondary',
							onClick: function () {
								all = ! all;
								draw();
							}
						} )
					] )
				);
			}
		}

		S.call( ctx, d.id + '/dns-records', 'GET' ).then(
			function ( reply ) {
				ui.clear( box );
				if ( ! reply.ok || ! reply.data || ! Array.isArray( reply.data.rows ) ) {
					box.appendChild( ui.notice( 'warn', S.problem( d, reply, t.dnsUnavailable ) ) );

					return;
				}
				rows = reply.data.rows;
				draw();
			},
			function () {
				ui.clear( box );
				box.appendChild( ui.notice( 'warn', t.dnsUnavailable ) );
			}
		);

		return box;
	}

	panes.dns = function ( p, d, live, ctx ) {
		var wrap = h( 'div' );

		paragraphs( p.notes ).forEach( function ( node ) {
			wrap.appendChild( node );
		} );
		wrap.appendChild( ui.section( d.t.dnsRecords, recordsBox( ctx, d, p ) ) );
		wrap.appendChild( D.classicLink( ctx, d, 'dns', d.t.dnsChangeElsewhere ) );

		return wrap;
	};

	// -- Name servers -----------------------------------------------------------------------------------------------

	function nsForm( ctx, d, p ) {
		var t = d.t;
		var options = [];
		var pick;
		var hosts = ui.field( { label: t.nsCustomList, name: 'hosts', value: p.custom, spellcheck: false } );
		var form = h( 'div', { 'data-v2-hold': '' } );

		function sync() {
			hosts.node.hidden = 'custom' !== pick.value();
		}

		if ( ! p.external ) {
			options.push( { value: 'ours', label: t.nsOurs } );
		}
		options.push( { value: 'custom', label: t.nsCustom } );
		pick = ui.choices( { legend: t.nsMode, list: true, options: options, value: p.ours ? 'ours' : 'custom' } );
		pick.node.addEventListener( 'change', sync );
		sync();
		form.appendChild( pick.node );
		form.appendChild( hosts.node );
		form.appendChild(
			h( 'p', {}, [
				ui.button( {
					label: t.nsSave,
					tone: 'primary',
					onClick: function () {
						var mode = pick.value();
						var problem = 'custom' === mode ? logic.hostsProblem( hosts.input.value ) : '';

						hosts.error( problem ? t[ problem ] : '' );
						if ( problem ) {
							return null;
						}

						return S.act(
							ctx,
							d,
							'set_nameservers',
							{ mode: mode, hosts: 'custom' === mode ? hosts.input.value : '' },
							{ start: t.working }
						);
					}
				} )
			] )
		);

		return form;
	}

	panes.nameservers = function ( p, d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div' );
		var mode = logic.nsMode( p, live.can );
		var list = function ( hosts ) {
			return h(
				'ul',
				{ class: 'v2-list' },
				hosts.map( function ( host ) {
					return h( 'li', {}, [ ui.copyable( host, t ) ] );
				} )
			);
		};

		if ( p.lead ) {
			wrap.appendChild( h( 'p', {}, [ p.lead ] ) );
		}
		wrap.appendChild( list( p.hosts ) );
		if ( p.external ) {
			wrap.appendChild( h( 'p', { class: 'v2-muted' }, [ t.nsElsewhere ] ) );
		}
		if ( p.ours_list.length ) {
			wrap.appendChild( list( p.ours_list ) );
		}
		paragraphs( p.notes ).forEach( function ( node ) {
			wrap.appendChild( node );
		} );
		if ( p.moving ) {
			wrap.appendChild( D.classicLink( ctx, d, 'nameservers', t.movingHere ) );
		}
		if ( 'check' === mode ) {
			wrap.appendChild(
				h( 'p', {}, [
					ui.button( {
						label: t.nsCheck,
						tone: 'secondary',
						onClick: function () {
							return S.act( ctx, d, 'check_delegation', {}, { start: t.working } );
						}
					} )
				] )
			);
		} else if ( 'form' === mode ) {
			wrap.appendChild( nsForm( ctx, d, p ) );
		}

		return wrap;
	};

	// -- Security ---------------------------------------------------------------------------------------------------

	function keyForm( ctx, d, p ) {
		var t = d.t;
		var flags = ui.field( {
			kind: 'select',
			label: t.dnssecFlags,
			name: 'flags',
			value: '257',
			options: [
				{ value: '257', label: '257' },
				{ value: '256', label: '256' }
			]
		} );
		var proto = ui.field( {
			kind: 'select',
			label: t.dnssecProtocol,
			name: 'protocol',
			value: '3',
			options: [ { value: '3', label: '3' } ]
		} );
		var alg = ui.field( {
			kind: 'select',
			label: t.dnssecAlgorithm,
			name: 'alg',
			options: p.algs.map( function ( a ) {
				return { value: String( a ), label: String( a ) };
			} )
		} );
		var key = ui.field( { kind: 'textarea', label: t.dnssecPublicKey, name: 'pub_key', rows: 3, spellcheck: false } );

		return h( 'div', { 'data-v2-hold': '' }, [
			flags.node,
			proto.node,
			alg.node,
			key.node,
			h( 'p', {}, [
				ui.button( {
					label: t.dnssecAddKey,
					tone: 'primary',
					onClick: function () {
						return S.act(
							ctx,
							d,
							'dnssec_key_add',
							{ flags: flags.input.value, protocol: proto.input.value, alg: alg.input.value, pub_key: key.input.value },
							{ start: t.working, step: 'domain_dnssec' }
						);
					}
				} )
			] ),
			h( 'p', { class: 'v2-muted' }, [ p.max_text ] )
		] );
	}

	function dnssec( ctx, d, p, can ) {
		var t = d.t;
		var mode = logic.dnssecMode( p );
		var kids = [];

		function run( action, args ) {
			return S.act( ctx, d, action, args || {}, { start: t.working, step: 'domain_dnssec' } );
		}

		if ( 'ours' === mode.who ) {
			kids.push( h( 'p', {}, [ t.dnssecOursText ] ) );
			if ( 'turning-off' === mode.state ) {
				kids.push( h( 'p', {}, [ t.dnssecTurningOff ] ) );
			} else {
				kids.push( h( 'p', {}, [ h( 'strong', {}, [ 'on' === mode.state ? t.dnssecIsOn : t.dnssecIsOff ] ) ] ) );
				if ( mode.offer && can ) {
					kids.push(
						h( 'p', {}, [
							ui.button( {
								label: 'dnssec_enable' === mode.offer ? t.dnssecTurnOn : t.dnssecTurnOff,
								tone: 'secondary',
								onClick: function () {
									return run( mode.offer );
								}
							} )
						] ),
						h( 'p', { class: 'v2-muted' }, [ 'dnssec_enable' === mode.offer ? t.dnssecTurnOnNote : t.dnssecTurnOffNote ] )
					);
				}
			}

			return ui.section( t.dnssec, kids );
		}

		kids.push( h( 'p', {}, [ t.dnssecOtherText ] ) );
		if ( p.keys.length ) {
			kids.push(
				h(
					'ul',
					{ class: 'v2-list' },
					p.keys.map( function ( k ) {
						return h( 'li', {}, [
							h( 'code', {}, [ fill( t.dnssecKeyLine, k.flags, k.protocol, k.alg ) ] ),
							' ',
							ui.copyable( k.pub_key, t ),
							! k.readonly && can && p.offered.indexOf( 'dnssec_key_remove' ) >= 0
								? ui.button( {
										label: t.dnssecRemoveKey,
										tone: 'secondary',
										small: true,
										onClick: function () {
											return run( 'dnssec_key_remove', { key_id: k.id } );
										}
								  } )
								: null
						] );
					} )
				)
			);
		} else {
			kids.push( h( 'p', {}, [ t.dnssecNoKey ] ) );
		}
		if ( can && p.offered.indexOf( 'dnssec_key_add' ) >= 0 && ! p.full ) {
			kids.push( keyForm( ctx, d, p ) );
		} else if ( p.full ) {
			kids.push( h( 'p', { class: 'v2-muted' }, [ t.dnssecFull ] ) );
		}

		return ui.section( t.dnssec, kids );
	}

	panes.security = function ( p, d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div' );

		if ( p.dnssec ) {
			wrap.appendChild( dnssec( ctx, d, p.dnssec, live.can ) );
		}
		if ( p.whois ) {
			wrap.appendChild(
				ui.section( t.whois, [
					ui.check( {
						label: t.whoisText,
						checked: p.whois.on,
						disabled: ! live.can,
						onChange: function ( on ) {
							return S.act( ctx, d, 'whois_privacy', { enabled: on ? '1' : '0' }, { start: t.working } );
						}
					} ).node
				] )
			);
		}

		return wrap;
	};

	// -- Transfer ---------------------------------------------------------------------------------------------------

	/* Asks for the emailed code (the shared dialog), then for the transfer code, which the route gives once. */
	function showCode( ctx, d ) {
		return window.beltoftApi.stepUp( 'transfer_code', { holder: ctx.holder } ).then( function ( code ) {
			if ( ! code ) {
				return false;
			}
			var toast = ui.toast( d.t.working, 'busy', d.t.ok );

			return S.call( ctx, d.id + '/domain-authcode', 'POST', { secret: code } ).then( function ( reply ) {
				if ( ! reply.ok || ! reply.data || 'string' !== typeof reply.data.auth_code ) {
					toast.fail( S.problem( d, reply ) );

					return false;
				}
				shown = { id: d.id, code: reply.data.auth_code };
				toast.done( d.t.codeShown );
				ctx.reload().catch( function () {} );

				return true;
			} );
		} );
	}

	panes.transfer = function ( p, d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div' );
		var out;
		var kids;

		// A code shown for another domain is not this one's: it goes when a different domain is opened.
		if ( shown.id && shown.id !== d.id ) {
			shown = { id: 0, code: '' };
		}
		if ( p.in ) {
			wrap.appendChild(
				ui.section( t.transferIn, [
					h( 'p', {}, [ t.transferInText ] ),
					h( 'p', {}, [ p.in.text ] ),
					D.classicLink( ctx, d, 'transfer', t.transferInElsewhere )
				] )
			);
		}
		if ( p.out ) {
			out = p.out;
			kids = [ h( 'p', {}, [ out.locked ? t.transferLocked : t.transferUnlocked ] ) ];
			if ( live.can ) {
				if ( out.locked ) {
					kids.push(
						h( 'p', {}, [
							ui.button( {
								label: t.unlockShow,
								tone: 'primary',
								onClick: function () {
									return S.act( ctx, d, 'unlock', {}, { start: t.working, keep: true } ).then( function ( ok ) {
										return ok ? showCode( ctx, d ) : null;
									} );
								}
							} )
						] )
					);
				} else {
					kids.push(
						h( 'p', { class: 'v2-actions' }, [
							shown.id === d.id
								? null
								: ui.button( {
										label: t.showCode,
										tone: 'primary',
										onClick: function () {
											return showCode( ctx, d );
										}
								  } ),
							ui.button( {
								label: t.lockAgain,
								tone: 'secondary',
								onClick: function () {
									shown = { id: 0, code: '' };

									return S.act( ctx, d, 'lock', {}, { start: t.working } );
								}
							} )
						] )
					);
				}
			}
			if ( shown.id === d.id ) {
				kids.push(
					h( 'div', { class: 'v2-reveal', 'data-v2-hold': '' }, [
						h( 'p', { class: 'v2-muted' }, [ t.transferCode ] ),
						ui.copyable( shown.code, t )
					] )
				);
			}
			wrap.appendChild( ui.section( t.transferOut, kids ) );
		}

		return wrap;
	};

	// -- Danger zone ------------------------------------------------------------------------------------------------

	function renewBlock( ctx, d, p, danger ) {
		var t = d.t;
		var kids = logic.renewSentences( { manual: danger.manual, next: danger.next, expires: p.expires } ).map( function ( s ) {
			return h( 'p', {}, [ s.arg ? fill( t[ s.key ], s.arg ) : t[ s.key ] ] );
		} );
		var want = danger.manual;

		if ( danger.manual && ! danger.can_enable ) {
			kids.push( h( 'p', { class: 'v2-muted' }, [ t.renewNeedCard ] ) );
		} else {
			kids.push(
				h( 'p', {}, [
					ui.button( {
						label: want ? t.renewTurnOn : t.renewTurnOff,
						tone: want ? 'secondary' : 'danger',
						onClick: function () {
							var toast = ui.toast( t.working, 'busy', t.ok );

							return D.post( danger.url, logic.formFields( danger, want ? 'auto_renew_on' : 'auto_renew_off' ) ).then(
								function ( reply ) {
									if ( 'refused' === logic.renewResult( reply ) ) {
										toast.fail( reply.text || t.notAvailable );
									} else {
										toast.done( want ? t.renewDoneOn : t.renewDoneOff );
									}
									ctx.reload().catch( function () {} );
								}
							);
						}
					} )
				] )
			);
		}

		return ui.section( danger.manual ? t.renewOff : t.renewOn, kids );
	}

	function stopBlock( ctx, d, p, danger ) {
		var t = d.t;

		return h( 'section', { class: 'v2-section v2-danger' }, [
			h( 'h3', { class: 'v2-section__title' }, [ t.stopTitle ] ),
			h( 'p', {}, [ fill( t.stopText, p.shown ) ] ),
			h( 'p', {}, [
				ui.dangerButton( {
					label: t.stopTitle,
					text: t.stopQuestion + ' ' + fill( t.stopAsk, p.shown ),
					phrase: { send: p.domain, shown: p.shown },
					t: t,
					onConfirm: function ( word ) {
						var toast = ui.toast( t.working, 'busy', t.ok );

						return D.post( danger.url, logic.formFields( danger, 'stop_hosting', { confirm: word } ) ).then(
							function ( reply ) {
								if ( reply.error ) {
									toast.fail( reply.text || t.notAvailable );
									ctx.reload().catch( function () {} );

									return;
								}
								toast.done( t.ok );
								ctx.navigate( 'domains', true );
							}
						);
					}
				} )
			] )
		] );
	}

	panes.danger = function ( p, d, live, ctx ) {
		var danger = live.danger;

		if ( ! danger || danger.kind !== p.kind ) {
			return h( 'div', {}, [ ui.notice( 'info', d.t.notAvailable ) ] );
		}

		return 'renew' === p.kind ? renewBlock( ctx, d, p, danger ) : stopBlock( ctx, d, p, danger );
	};
} )();
