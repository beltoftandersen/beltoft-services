/* The other tabs of a database in the v2 dashboard: Access, Network, Backups and New password. Each is a function ( pane, data, live, ctx )
 * that returns a node built with the components of ui.js, registered in window.bsV2Db.panes (databases.js). Every action goes to the route the
 * classic page uses, through S.act() of servers.js; the words come from the server (data.t), the classic page's own strings. The Network tab
 * is the server's own (network-tabs.js), drawn from the same pane.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var S = window.bsV2Servers;
	var D = window.bsV2Db;
	var logic = window.bsV2DbLogic;
	var h = ui.h;
	var fill = S.fill;
	var lines = S.lines;
	var panes = D.panes;

	/* The sentence a database that is not ready says on a tab, or null when it is ready. */
	function waiting( d ) {
		var key = logic.waitKey( d.panes.overview.kind );

		return key ? h( 'p', {}, [ d.t[ key ] ] ) : null;
	}

	/* One change to the access list: the classic route queues a job that applies it; the page then waits for it by itself (followAccess). */
	function change( ctx, d, body ) {
		return S.act(
			ctx,
			d,
			'',
			{},
			{ path: d.id + '/db-access', body: body, follow: false, start: d.t.dbApplying, done: d.t.dbApplying }
		);
	}

	/* A change that is being applied is waited for, as the classic page does, by asking the route for its state until it is over. */
	function followAccess( ctx, d, node ) {
		var t = d.t;
		var toast = ui.toast( t.dbApplying, 'busy', t.ok );
		var tries = 0;

		function look() {
			window.setTimeout( function () {
				if ( ! node.isConnected ) {
					toast.close();

					return;
				}
				S.call( ctx, d.id + '/db-access' ).then( function ( reply ) {
					var state = reply.ok && reply.data ? reply.data.state : 'applying';

					if ( 'applying' !== state ) {
						if ( 'failed' === state ) {
							toast.fail( t.dbNotApplied );
						} else {
							toast.done( t.dbApplied );
						}
						ctx.reload();
					} else if ( tries < 100 ) {
						tries += 1;
						look();
					} else {
						toast.close();
						ctx.reload();
					}
				}, look );
			}, 3000 );
		}

		look();
	}

	// -- access ---------------------------------------------------------------------------------------------------

	function ipv6Only( p, d, c ) {
		var t = d.t;
		var kids = [];

		kids.push(
			h(
				'p',
				{ class: 'v2-muted' },
				t.dbIpv6OnlyText.split( '%s' ).reduce( function ( out, part, i ) {
					return out.concat(
						i
							? [
									h( 'a', { href: 'https://test-ipv6.com/', target: '_blank', rel: 'noopener noreferrer' }, [
										'test-ipv6.com'
									] )
							  ]
							: [],
						[ part ]
					);
				}, [] )
			)
		);
		if ( c.add_url && ! c.adding && ! c.sold_out ) {
			kids.push(
				h( 'p', { class: 'v2-actions' }, [
					ui.button( { label: t.buyIpv4, tone: 'primary', href: c.add_url } ),
					c.add_price ? h( 'span', { class: 'v2-muted' }, [ fill( t.price, c.add_price ) ] ) : null
				] )
			);
		}

		if ( p.ipv6_test ) {
			kids.push( h( 'p', {}, [ S.ipv6Check( p.ipv6_test ) ] ) );
		}

		return kids;
	}

	function connectBox( p, d, live, ctx ) {
		var t = d.t;
		var c = live.connect;
		var flags = live.flags || {};
		var tone = logic.pill( c );
		var step = logic.addressStep( c );
		var fam = logic.families( c );
		var rows = c.hosts.map( function ( x ) {
			return { label: x.label, copy: x.value };
		} );
		var one = [ t.dbStep1 ];
		var two = [];
		var three = [ t.dbStep3 ];
		var four = [ t.dbStep4 ];
		var rows4 = [];

		rows.push( { label: t.port, copy: String( c.port ) }, { label: t.dbUser, copy: c.user } );
		if ( c.database ) {
			rows.push( { label: t.dbName, copy: c.database } );
		}
		if ( c.command ) {
			rows.push( { label: t.dbCommand, node: D.conn( c.command, t, d.id ) } );
		}

		if ( 'open' === step ) {
			one.push( h( 'span', { class: 'v2-muted' }, [ ' ' + t.dbHintOpen ] ) );
		} else if ( 'allowed' === step ) {
			one.push( h( 'span', { class: 'v2-muted' }, [ ' ' + fill( t.dbHintAllowed, c.my_ip ) ] ) );
		} else if ( 'missing-add' === step || 'missing' === step ) {
			one.push( h( 'span', { class: 'v2-muted' }, [ ' ' + fill( t.dbHintMissing, c.my_ip ) ] ) );
			one.push(
				'missing-add' === step && flags.access_editable
					? h( 'p', {}, [
							ui.button( {
								label: t.dbAllowMine,
								tone: 'secondary',
								small: true,
								onClick: function () {
									return change( ctx, d, { op: 'add', cidr: c.my_ip, label: t.dbMyAddress } );
								}
							} )
					  ] )
					: h( 'span', { class: 'v2-muted' }, [ ' ' + t.dbHintAddBelow ] )
			);
		} else if ( 'unreachable' === step ) {
			one.push( h( 'span', { class: 'v2-muted' }, [ ' ' + fill( t.dbHintUnreachable, c.my_ip ) ] ) );
		} else {
			one.push( h( 'span', { class: 'v2-muted' }, [ ' ' + t.dbHintUnknown ] ) );
		}

		if ( 'v6only' === fam ) {
			two.push( t.dbNeedsV6 );
			two = two.concat( ipv6Only( p, d, c ) );
			if ( c.adding ) {
				two.push( h( 'p', { class: 'v2-muted' }, [ t.dbV4Adding ] ) );
			} else if ( c.sold_out ) {
				two.push( h( 'p', { class: 'v2-muted' }, [ t.ipv4SoldOut ] ) );
			}
		} else {
			two.push( 'both' === fam ? t.dbBothAddresses : t.dbV4Only );
		}

		three.push( ui.facts( rows, t ) );
		three.push(
			h( 'p', { class: 'v2-muted' }, [
				t.dbEncrypted + ' ',
				h( 'a', { href: ctx.routeUrl( 'databases/' + ctx.slug + '/password' ), 'data-v2': true }, [ t.dbGetNewPassword ] )
			] )
		);
		if ( p.has_ca ) {
			three.push(
				h( 'p', { class: 'v2-muted' }, [
					t.dbCaFile + ' ',
					ui.button( {
						label: t.downloadCa,
						tone: 'secondary',
						small: true,
						onClick: function () {
							return D.download( ctx, d );
						}
					} )
				] )
			);
		}
		if ( c.ca_hint ) {
			three.push( h( 'p', { class: 'v2-muted' }, [ c.ca_hint ] ) );
		}

		if ( c.private_host ) {
			rows4.push( { label: t.dbPrivateAddress, copy: c.private_host } );
			if ( c.private_string ) {
				rows4.push( { label: t.dbConnection, node: D.conn( c.private_string, t, d.id ) } );
			}
			four.push( ui.facts( rows4, t ) );
		}
		four.push(
			h( 'p', { class: 'v2-muted' }, [
				t.dbPutOnNetwork + ' ',
				h( 'a', { href: ctx.routeUrl( 'databases/' + ctx.slug + '/network' ), 'data-v2': true }, [ t.dbOpenNetwork ] )
			] )
		);

		return ui.section(
			t.dbConnectTitle,
			[
				tone ? h( 'p', {}, [ ui.status( 'ok' === tone ? 'ok' : 'bad', 'ok' === tone ? t.dbPillOk : t.dbPillBad ) ] ) : null,
				h( 'p', { class: 'v2-muted' }, [ t.dbConnectLead ] ),
				h(
					'ol',
					{ class: 'v2-steps' },
					[ one, two, three, four ].map( function ( parts ) {
						return h( 'li', {}, parts );
					} )
				)
			],
			null
		);
	}

	function ipv4Block( p, d, live, ctx ) {
		var t = d.t;
		var mode = logic.ipv4Mode( p );
		var kids = [];

		if ( p.address ) {
			kids.push(
				ui.facts(
					[
						{ label: t.address, copy: p.address },
						{ label: t.port, copy: String( p.port ) }
					],
					t
				)
			);
		}
		if ( 'removing' === mode ) {
			kids.push( h( 'p', {}, [ t.dbV4Removing ] ) );
		} else if ( 'remove' === mode ) {
			kids.push(
				lines( t.dbRemoveV4Text ),
				h( 'p', {}, [
					ui.dangerButton( {
						label: t.dbRemoveV4,
						tone: 'secondary',
						text: t.dbRemoveV4Text,
						confirmLabel: t.dbRemoveV4,
						t: t,
						onConfirm: function () {
							return S.link( ctx, d, p.remove_url );
						}
					} )
				] )
			);
		} else if ( 'delete' === mode ) {
			kids.push(
				p.delete.blocker
					? h( 'p', { class: 'v2-muted' }, [ p.delete.blocker ] )
					: h( 'p', {}, [
							ui.dangerButton( {
								label: t.remove,
								text: p.delete.ask,
								confirmLabel: p.delete.title,
								phrase: p.delete.word,
								t: t,
								onConfirm: function ( word ) {
									return S.act(
										ctx,
										d,
										'',
										{},
										{ path: p.delete.id + '/delete', body: { confirm: word }, follow: false, start: t.working }
									);
								}
							} )
					  ] )
			);
		} else if ( 'adding' === mode ) {
			kids.push( h( 'p', {}, [ t.dbV4AddingLong ] ) );
		} else if ( 'sold_out' === mode ) {
			kids.push( h( 'p', {}, [ t.ipv4SoldOut ] ) );
		} else if ( 'add' === mode ) {
			kids.push(
				h( 'p', {}, [ p.address6 ? t.dbV4Makes : t.dbV4MakesPrivate ] ),
				lines( p.add_price ? fill( t.dbV4PriceRestart, p.add_price ) : t.dbV4Restart ),
				h( 'p', {}, [ ui.button( { label: t.buyIpv4, tone: 'primary', href: p.add_url } ) ] )
			);
		} else if ( 'none' === mode ) {
			kids.push( h( 'p', {}, [ t.dbNoPublic ] ) );
		}

		return ui.section( t.dbIpv4Address, kids );
	}

	function allowList( p, d, live, ctx ) {
		var t = d.t;
		var flags = live.flags || {};
		var c = live.connect || {};
		var editable = flags.access_editable;
		var note = logic.accessNote( flags );
		var kids = [];
		var cidr;
		var label;

		if ( flags.stopped ) {
			kids.push( ui.notice( 'info', t.startFirst + ' ' + t.dbListWhileRunning ) );
		}
		kids.push( lines( t.dbOnlyThese ) );
		if ( p.world ) {
			kids.push( ui.notice( 'warn', t.dbWorldNotice ) );
		}
		if ( ! p.entries.length ) {
			kids.push( h( 'p', {}, [ t.dbNoAddress ] ) );
		} else {
			kids.push(
				ui.table( {
					label: t.dbWho,
					columns: [
						{
							label: t.address,
							node: function ( e ) {
								return h( 'code', {}, [ e.cidr ] );
							}
						},
						{
							label: t.dbLabel,
							node: function ( e ) {
								return e.label;
							}
						},
						{
							label: t.dbAdded,
							node: function ( e ) {
								return e.added;
							}
						},
						{
							sr: t.actions,
							align: 'end',
							node: function ( e ) {
								return editable
									? ui.dangerButton( {
											label: t.remove,
											small: true,
											text: t.dbConfirmRemove,
											confirmLabel: t.remove,
											t: t,
											onConfirm: function () {
												return change( ctx, d, { op: 'remove', cidr: e.cidr } );
											}
									  } )
									: '';
							}
						}
					],
					rows: p.entries
				} )
			);
		}

		if ( editable ) {
			cidr = ui.field( { label: t.dbAddressOrRange, name: 'cidr', placeholder: '203.0.113.7', spellcheck: false } );
			label = ui.field( { label: t.dbLabelOptional, name: 'label', maxlength: 40 } );
			kids.push(
				h( 'div', {}, [
					cidr.node,
					c.my_ip
						? h( 'p', {}, [
								ui.button( {
									label: t.dbUseMine,
									tone: 'secondary',
									small: true,
									onClick: function () {
										cidr.input.value = c.my_ip;
									}
								} )
						  ] )
						: null,
					label.node,
					h( 'p', {}, [
						ui.button( {
							label: t.dbAddAddress,
							tone: 'primary',
							onClick: function () {
								cidr.error( '' );
								return change( ctx, d, { op: 'add', cidr: cidr.input.value, label: label.input.value } );
							}
						} )
					] )
				] )
			);
			if ( p.world ) {
				kids.push(
					h( 'p', {}, [
						ui.button( {
							label: t.dbLimitAccess,
							tone: 'secondary',
							onClick: function () {
								return change( ctx, d, { op: 'world_off', confirm: '' } );
							}
						} )
					] )
				);
			} else {
				kids.push(
					ui.disclosure( t.dbOpenEveryone, [
						h( 'p', { class: 'v2-muted' }, [ t.dbOpenText ] ),
						h( 'p', {}, [
							ui.dangerButton( {
								label: t.dbOpenEveryone,
								confirmLabel: t.dbOpenEveryone,
								phrase: p.phrase,
								t: t,
								onConfirm: function ( word ) {
									return change( ctx, d, { op: 'world_on', confirm: word } );
								}
							} )
						] )
					] )
				);
			}
		} else if ( 'applying' === note ) {
			kids.push( h( 'p', {}, [ t.dbChangeApplying ] ) );
		}
		if ( 'failed' === note ) {
			kids.push( ui.notice( 'warn', t.dbNotApplied ) );
		}

		return ui.section( t.dbWho, kids );
	}

	panes.access = function ( p, d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div', {} );
		var flags = live.flags || {};
		var wait = waiting( d );

		if ( wait ) {
			wrap.appendChild( wait );

			return wrap;
		}
		if ( live.connect ) {
			wrap.appendChild( connectBox( p, d, live, ctx ) );
		}
		if ( p.address6 ) {
			wrap.appendChild(
				ui.section(
					t.dbIpv6Address,
					ui.facts(
						[
							{ label: t.address, copy: p.address6 },
							{ label: t.port, copy: String( p.port ) }
						],
						t
					)
				)
			);
		}
		wrap.appendChild( ipv4Block( p, d, live, ctx ) );
		if ( p.has_public ) {
			wrap.appendChild( allowList( p, d, live, ctx ) );
		}
		if ( 'applying' === flags.access_state ) {
			followAccess( ctx, d, wrap );
		}

		return wrap;
	};

	// -- network --------------------------------------------------------------------------------------------------

	panes.network = function ( p, d, live, ctx ) {
		var wait = waiting( d );

		return wait ? h( 'div', {}, [ wait ] ) : S.panes.network( p, d, live, ctx );
	};

	// -- backups --------------------------------------------------------------------------------------------------

	panes.backups = function ( p, d, live, ctx ) {
		var t = d.t;
		var kind = d.panes.overview.kind;
		var flags = live.flags || {};
		var wrap = h( 'div', {} );
		var mode = logic.backupsMode( p );
		var body = [];
		var pick;
		var key = logic.waitKey( kind );

		if ( key && 'restoring' !== kind ) {
			wrap.appendChild( h( 'p', {}, [ t[ key ] ] ) );

			return wrap;
		}

		if ( 'add' === mode ) {
			body.push(
				p.add_price ? lines( fill( t.price, p.add_price ) ) : null,
				h( 'p', { class: 'v2-actions' }, [ ui.button( { label: t.buyBackups, tone: 'primary', href: p.add_url } ) ] ),
				lines( t.dbBackupNightly )
			);
		} else if ( 'unavailable' === mode ) {
			body.push( h( 'p', {}, [ t.dbBackupsNone ] ) );
		} else {
			body.push( h( 'p', {}, [ p.text ] ) );
			if ( p.last_dump ) {
				body.push( lines( fill( t.dbLastDump, p.last_dump ) ) );
			}
			if ( 'first' === mode ) {
				body.push( ui.empty( t.firstBackup ) );
			} else {
				body.push(
					ui.table( {
						label: t.backups,
						columns: [
							{
								label: t.backup,
								node: function ( b ) {
									return b.when;
								}
							},
							{
								label: t.size,
								node: function ( b ) {
									return b.size;
								}
							},
							flags.can_delete
								? {
										sr: t.delete,
										align: 'end',
										node: function ( b ) {
											return ui.dangerButton( {
												label: t.delete,
												small: true,
												text:
													fill( t.backupDeleteText, b.when ) +
													( 1 === p.list.length ? ' ' + t.backupDeleteOnly : '' ),
												confirmLabel: t.backupDeleteYes,
												t: t,
												onConfirm: function () {
													return S.act(
														ctx,
														d,
														'backup_delete',
														{ volid: b.volid },
														{ start: t.backupDeleteStart, done: t.backupDeleteDone }
													);
												}
											} );
										}
								  }
								: null
						].filter( Boolean ),
						rows: p.list
					} )
				);
			}
			if ( 'restoring' === kind ) {
				body.push( h( 'p', {}, [ t.dbRestoreRunning ] ) );
			}
		}
		wrap.appendChild( ui.section( t.backups, body ) );

		if ( 'restoring' !== kind && flags.can_restore && p.list.length ) {
			pick = ui.field( {
				kind: 'select',
				label: t.backup,
				name: 'volid',
				options: p.list.map( function ( b ) {
					return { value: b.volid, label: b.when };
				} )
			} );
			wrap.appendChild(
				ui.section( t.restoreFromBackup, [
					lines( t.dbRestoreText ),
					pick.node,
					h( 'p', {}, [
						ui.dangerButton( {
							label: t.restoreNow,
							tone: 'primary',
							confirmTone: 'danger',
							text: function () {
								var o = pick.input.options[ pick.input.selectedIndex ];

								return o ? o.text : '';
							},
							phrase: p.phrase,
							t: t,
							onConfirm: function ( word ) {
								return S.act( ctx, d, 'restore', { volid: pick.input.value, confirm: word }, { start: t.dbRestoreStart } );
							}
						} )
					] )
				] )
			);
		}
		if ( p.remove_url ) {
			wrap.appendChild(
				ui.section( null, [
					h( 'p', {}, [ ui.button( { label: t.removeBackups, tone: 'secondary', href: p.remove_url } ) ] ),
					lines( t.dbRemoveBackupsText )
				] )
			);
		}

		return wrap;
	};

	// -- the password ---------------------------------------------------------------------------------------------

	panes.password = function ( p, d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div', {} );
		var mode = logic.passwordMode( live.flags || {} );
		var wait = waiting( d );
		var shownNodes;

		if ( wait ) {
			wrap.appendChild( wait );

			return wrap;
		}

		shownNodes = D.reveal( ctx, d, live );
		if ( shownNodes.length ) {
			wrap.appendChild( ui.section( t.passwordTitle, shownNodes ) );
		}

		if ( 'form' === mode ) {
			wrap.appendChild(
				ui.section( t.dbReplacePassword, [
					h( 'p', {}, [ t.dbReplaceText ] ),
					h( 'p', {}, [
						ui.dangerButton( {
							label: t.dbNewPassword,
							tone: 'secondary',
							confirmTone: 'danger',
							confirmLabel: t.dbNewPassword,
							phrase: p.phrase,
							t: t,
							onConfirm: function ( word ) {
								return S.act(
									ctx,
									d,
									'db_reset_password',
									{ confirm: word },
									{
										start: t.dbResetStart,
										done: t.resetDone + ' ' + t.newPassword,
										step: p.reset_step,
										// The Overview shows the new password once.
										after: function ( ok ) {
											ctx.reload().then( function () {
												if ( ok ) {
													ctx.navigate( 'databases/' + ctx.slug, true );
												}
											} );
										}
									}
								);
							}
						} )
					] )
				] )
			);
		} else if ( 'stopped' === mode ) {
			wrap.appendChild( ui.section( t.dbReplacePassword, ui.notice( 'info', t.startFirst ) ) );
		} else if ( 'resetting' === mode ) {
			wrap.appendChild( h( 'p', {}, [ t.dbResetting ] ) );
		}

		return wrap;
	};
} )();
