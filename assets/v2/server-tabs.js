/* The machine's own tabs of a server in the v2 dashboard: Snapshots, Backups, Disks, Access and Reinstall. Each is a function
 * ( pane, data, live, ctx ) that returns a node built with the components of ui.js. Every action goes to the route the classic page uses;
 * the words come from the server (data.t), the same strings the classic page prints. The tabs of other features are in their own scripts
 * (network-tabs.js, console-tab.js, app-tab.js) and register in the same place, window.bsV2Servers.panes.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var S = window.bsV2Servers;
	var h = ui.h;
	var panes = S.panes;
	var fill = S.fill;
	var logic = window.bsV2ServerLogic;

	function paragraphs( list ) {
		return ( list || [] ).map( function ( text ) {
			return h( 'p', {}, [ text ] );
		} );
	}

	function lines( text ) {
		return h( 'p', { class: 'v2-muted' }, [ text ] );
	}

	/* A boxed row that opens on a press, as the classic tabs fold the rare actions. */
	function fold( title, kids ) {
		return h( 'details', { class: 'v2-fold' }, [ h( 'summary', {}, [ title ] ), h( 'div', { class: 'v2-fold__body' }, kids ) ] );
	}

	/* The slots used: a short bar under its words, as the classic tab draws it. */
	function slotsStat( o ) {
		var node = ui.stat( o );

		node.classList.add( 'is-slots' );
		return node;
	}

	/* "Buy" tiles: each is a link to the shop's cart with the price under it. */
	function tiles( title, items ) {
		return ui.section(
			title,
			h(
				'div',
				{ class: 'v2-tiles' },
				items.map( function ( item ) {
					return h( 'a', { class: 'v2-tile', href: item.url }, [
						h( 'span', { class: 'v2-tile__name' }, [ item.label ] ),
						h( 'span', { class: 'v2-muted' }, [ item.price ] )
					] );
				} )
			)
		);
	}

	// Shared with the tab scripts of the other features.
	S.paragraphs = paragraphs;
	S.lines = lines;
	S.tiles = tiles;
	S.fold = fold;

	/* What another feature adds to the Reinstall form, by the key of its data in pane.extra: function ( data, env ) -> { node, args(),
	 * summary(), ... }. The app choice is registered by app-tab.js. */
	S.reinstallExtras = S.reinstallExtras || {};

	// -- snapshots ------------------------------------------------------------------------------------------------

	panes.snapshots = function ( p, d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div', {} );
		var can = 'full' === p.mode || 'delete' === p.mode;
		var take = null;

		wrap.appendChild(
			ui.section( t.snapshots, [
				slotsStat( {
					label: p.text.used + ( p.text.split ? ' ' + p.text.split : '' ),
					percent: p.slots > 0 ? ( p.used / p.slots ) * 100 : 0,
					value: ''
				} ),
				p.packs.map( function ( pack ) {
					return h( 'p', { class: 'v2-muted' }, [ pack.text + '. ' + pack.note ] );
				} )
			] )
		);

		if ( p.buy.length ) {
			wrap.appendChild( tiles( t.needMoreSnapshots, p.buy ) );
		}

		if ( ! p.entries.length ) {
			wrap.appendChild( ui.empty( t.noSnapshots ) );
		} else {
			wrap.appendChild(
				ui.table( {
					label: t.snapshots,
					columns: [
						{
							label: t.snapshot,
							node: function ( e ) {
								return e.label || e.taken;
							}
						},
						{
							label: t.taken,
							node: function ( e ) {
								return e.how;
							}
						},
						{
							label: t.keptUntil,
							node: function ( e ) {
								return e.keeps;
							}
						},
						{
							sr: t.actions,
							align: 'end',
							node: function ( e ) {
								var name = e.label || e.taken;
								if ( 'ok' !== e.state || ! can ) {
									return '';
								}
								return h( 'span', { class: 'v2-row-actions' }, [
									'full' === p.mode
										? ui.dangerButton( {
												label: t.goBack,
												small: true,
												tone: 'secondary',
												confirmTone: 'primary',
												confirmLabel: t.goBackNow,
												text: name + '. ' + t.rollbackText,
												phrase: p.phrase,
												t: t,
												onConfirm: function ( word ) {
													return S.act(
														ctx,
														d,
														'snapshot_rollback',
														{ id: e.id, confirm: word },
														{ start: fill( t.rollbackStart, name ), done: fill( t.rollbackDone, name ) }
													);
												}
										  } )
										: null,
									ui.dangerButton( {
										label: t.delete,
										small: true,
										text: name + '. ' + t.snapshotDelete,
										confirmLabel: t.deleteSnapshot,
										t: t,
										onConfirm: function () {
											return S.act(
												ctx,
												d,
												'snapshot_delete',
												{ id: e.id },
												{ start: fill( t.deleteStart, name ), done: fill( t.deleteDone, name ) }
											);
										}
									} )
								] );
							}
						}
					],
					rows: p.entries
				} )
			);
		}

		if ( 'working' === p.mode ) {
			wrap.appendChild( ui.notice( 'info', t.snapshotWorking ) );
		} else if ( 'inactive' === p.mode ) {
			wrap.appendChild( ui.notice( 'info', t.snapshotInactive ) );
		} else if ( 'full' === p.mode ) {
			if ( p.full ) {
				wrap.appendChild( ui.notice( 'warn', t.snapshotFull ) );
			} else {
				take = ui.button( {
					label: t.takeSnapshot,
					tone: 'primary',
					onClick: function () {
						var f = ui.field( { label: t.nameOptional, name: 'label', maxlength: p.max_label } );
						ui.modal( {
							title: t.takeSnapshot,
							body: f.node,
							submit: t.takeSnapshot,
							cancel: t.cancel,
							returnFocus: take,
							onSubmit: function ( close ) {
								return S.act(
									ctx,
									d,
									'snapshot_take',
									{ label: f.input.value },
									{ start: t.queued, done: t.done, close: close }
								);
							}
						} );
					}
				} );
				wrap.appendChild( h( 'p', { class: 'v2-actions' }, [ take ] ) );
			}
		}

		if ( p.text.help ) {
			wrap.appendChild( lines( p.text.help ) );
		}
		return wrap;
	};

	// -- backups --------------------------------------------------------------------------------------------------

	panes.backups = function ( p, d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div', {} );
		var body = [];
		var pick;
		var restore;

		if ( ! p.enabled ) {
			body.push(
				p.add_price ? lines( fill( t.price, p.add_price ) ) : null,
				h( 'p', { class: 'v2-actions' }, [ ui.button( { label: t.buyBackups, tone: 'primary', href: p.add_url } ) ] ),
				lines( t.backupNightly )
			);
			wrap.appendChild( ui.section( t.backups, body ) );
			return wrap;
		}

		body.push( lines( p.text.days ) );
		if ( ! p.list.length ) {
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
						p.can_delete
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
		wrap.appendChild( ui.section( t.backups, body ) );

		if ( p.can_restore ) {
			pick = ui.field( {
				kind: 'select',
				label: t.backup,
				name: 'volid',
				options: p.list.map( function ( b ) {
					return { value: b.volid, label: b.when };
				} )
			} );
			restore = ui.dangerButton( {
				label: t.restoreNow,
				tone: 'primary',
				confirmTone: 'danger',
				text: function () {
					var o = pick.input.options[ pick.input.selectedIndex ];
					return [
						o ? o.text + '.' : '',
						t.restoreAsk,
						t.restoreAsk2,
						p.restore_warning ? t.restoreSnaps : '',
						p.extra_disks ? t.restoreDisksAsk : ''
					]
						.filter( Boolean )
						.join( ' ' );
				},
				phrase: p.phrase,
				t: t,
				onConfirm: function ( word ) {
					return S.act(
						ctx,
						d,
						'restore',
						{ volid: pick.input.value, confirm: word },
						{ start: t.restoreStart, done: t.restoreDone }
					);
				}
			} );
			wrap.appendChild(
				fold( t.restoreFromBackup, [
					lines( t.restoreText ),
					p.restore_warning ? ui.notice( 'warn', p.restore_warning ) : null,
					p.extra_disks ? lines( t.restoreDisks ) : null,
					pick.node,
					h( 'p', {}, [ restore ] )
				] )
			);
		}

		if ( p.remove_url ) {
			wrap.appendChild(
				ui.section( null, [
					h( 'p', {}, [ ui.button( { label: t.removeBackups, tone: 'secondary', href: p.remove_url } ) ] ),
					lines( t.removeBackupsText )
				] )
			);
		}
		return wrap;
	};

	// -- disks ----------------------------------------------------------------------------------------------------

	function disk( p, d, x, ctx ) {
		var t = d.t;
		var m = x.msg;
		var kids = [];
		var guide = x.guide ? x.guide.data : null;
		var actions = [];

		if ( x.paused ) {
			kids.push( ui.notice( 'warn', m.paused ) );
		}
		if ( guide ) {
			if ( x.needs_reboot ) {
				kids.push( h( 'p', {}, [ t.diskRestart ] ) );
			}
			kids.push( h( 'p', {}, [ t.diskEmpty ] ) );
			kids.push(
				h( 'details', { class: 'v2-details v2-fold', id: x.guide.id }, [
					h( 'summary', {}, [ t.setUpDisk ] ),
					h( 'p', { class: 'v2-strong' }, [ guide.warning ] ),
					h( 'p', {}, [ guide.intro ] ),
					h(
						'ol',
						{ class: 'v2-steps' },
						( guide.steps || [] ).map( function ( s ) {
							return h( 'li', {}, [ s.text, h( 'pre', { class: 'v2-code' }, [ h( 'code', {}, [ s.code ] ) ] ) ] );
						} )
					),
					( guide.grow || [] ).map( function ( s ) {
						return h( 'div', {}, [
							h( 'p', {}, [ s.text ] ),
							h( 'pre', { class: 'v2-code' }, [ h( 'code', {}, [ s.code ] ) ] )
						] );
					} )
				] )
			);
			kids.push( h( 'p', { class: 'v2-muted' }, [ t.disksNotBackedUp ] ) );
		}

		if ( x.grow_url ) {
			actions.push( ui.button( { label: t.makeLarger, small: true, href: x.grow_url } ) );
			if ( x.grow_price ) {
				actions.push( h( 'span', { class: 'v2-muted' }, [ fill( t.price, x.grow_price ) ] ) );
			}
		}
		if ( x.usage && x.usage_terms ) {
			kids.push( lines( x.usage_terms ) );
		}
		if ( x.grow_next ) {
			actions.push(
				ui.dangerButton( {
					label: t.makeLarger,
					small: true,
					tone: 'secondary',
					confirmTone: 'primary',
					confirmLabel: t.makeDiskLarger,
					text: m.grow.join( ' ' ),
					t: t,
					onConfirm: function () {
						return S.act( ctx, d, '', {}, { path: x.id + '/grow', body: {}, follow: false, start: t.working } );
					}
				} )
			);
		}
		if ( x.delete ) {
			actions.push(
				ui.dangerButton( {
					label: t.remove,
					small: true,
					confirmLabel: t.removeDisk,
					text:
						m.delete.join( ' ' ) +
						( x.snapshot_labels.length ? ' ' + m.with_snaps + ' ' + x.snapshot_labels.join( ', ' ) : '' ),
					t: t,
					onConfirm: function () {
						return S.act(
							ctx,
							d,
							'',
							{},
							{ path: x.id + '/delete', body: { confirm: 'DELETE' }, follow: false, start: t.working }
						);
					}
				} )
			);
		}
		if ( x.remove_url ) {
			actions.push(
				ui.dangerButton( {
					label: t.remove,
					small: true,
					confirmLabel: t.removeDisk,
					text: m.remove
						.concat( x.snapshot_labels.length ? [ m.with_snaps + ' ' + x.snapshot_labels.join( ', ' ) ] : [] )
						.join( ' ' ),
					t: t,
					onConfirm: function () {
						return S.link( ctx, d, x.remove_url );
					}
				} )
			);
		}
		if ( x.ending ) {
			kids.push( h( 'p', { class: 'v2-notice-inline' }, [ m.ending ] ) );
			if ( x.undo_url ) {
				actions.push(
					ui.button( {
						label: t.undo,
						small: true,
						onClick: function () {
							return S.link( ctx, d, x.undo_url );
						}
					} )
				);
			}
		}
		if ( m.covering ) {
			kids.push( lines( m.covering ) );
		}
		if ( actions.length ) {
			kids.push( h( 'div', { class: 'v2-actions' }, actions ) );
		}

		var block = ui.section( x.name + ': ' + x.size + ' GB', kids, null, [ h( 'span', {}, [ x.state ] ) ] );

		block.classList.add( 'v2-disk' );
		return block;
	}

	panes.disks = function ( p, d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div', {} );

		wrap.appendChild( ui.section( t.disks, ui.facts( [ { label: t.bootDisk, value: p.boot_gb + ' GB' } ], t ) ) );
		p.items.forEach( function ( x ) {
			wrap.appendChild( disk( p, d, x, ctx ) );
		} );
		if ( p.policy ) {
			wrap.appendChild( lines( p.policy ) );
		}
		if ( p.add.length ) {
			wrap.appendChild(
				tiles(
					t.addDisk,
					p.add.map( function ( a ) {
						return { url: a.url, label: a.size + ' GB', price: a.price };
					} )
				)
			);
		}
		return wrap;
	};

	/* "Check my connection": the same test as the classic page and the checkout (a tiny page that has an IPv6 address only). */
	function ipv6Check( test ) {
		var out;
		var btn;
		if ( ! test || ! test.url || ! window.fetch ) {
			return null;
		}
		out = h( 'span', { class: 'v2-muted', role: 'status' } );
		btn = ui.button( {
			label: test.label,
			small: true,
			tone: 'secondary',
			onClick: function () {
				var ctl = window.AbortController ? new window.AbortController() : null;
				var timer = ctl
					? window.setTimeout( function () {
							ctl.abort();
					  }, test.timeout || 5000 )
					: 0;
				out.textContent = test.checking;
				return window
					.fetch( test.url, { mode: 'no-cors', cache: 'no-store', credentials: 'omit', signal: ctl ? ctl.signal : undefined } )
					.then(
						function () {
							return test.yes;
						},
						function () {
							return window.navigator && false === window.navigator.onLine ? test.unknown : test.no;
						}
					)
					.then( function ( text ) {
						window.clearTimeout( timer );
						out.textContent = text;
					} );
			}
		} );
		return h( 'p', { class: 'v2-actions' }, [ btn, out ] );
	}

	// Shared with the database's Access tab, which has the same check.
	S.ipv6Check = ipv6Check;

	// -- access ---------------------------------------------------------------------------------------------------

	panes.access = function ( p, d, live, ctx ) {
		var t = d.t;
		var head = live.head || {};
		var wrap = h( 'div', {} );
		var out = h( 'div', { class: 'v2-reveal' } );
		var kids = [];
		var show;

		if ( p.ipv6_only ) {
			wrap.appendChild(
				ui.section( null, [
					h(
						'p',
						{ class: 'v2-muted' },
						t.ipv6OnlyText.split( '%s' ).reduce( function ( out, part, i ) {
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
					),
					! p.ipv6_only.busy && ! p.ipv6_only.sold_out && p.ipv6_only.add_url
						? h( 'p', { class: 'v2-actions' }, [
								ui.button( { label: t.buyIpv4, tone: 'primary', href: p.ipv6_only.add_url } ),
								p.ipv6_only.add_price
									? h( 'span', { class: 'v2-muted' }, [ fill( t.price, p.ipv6_only.add_price ) ] )
									: null
						  ] )
						: null,
					ipv6Check( p.ipv6_only.test )
				] )
			);
		}

		if ( head.can_reveal ) {
			show = ui.button( {
				label: t.showPasswordOnce,
				tone: 'primary',
				onClick: function () {
					var toast = ui.toast( t.revealStart, 'busy', t.ok );
					return S.call( ctx, d.id + '/reveal', 'POST', {} ).then( function ( reply ) {
						if ( ! reply.ok || 'string' !== typeof reply.data.password ) {
							toast.fail( 409 === reply.status ? t.gone : S.problem( d, reply ) );
							if ( 409 === reply.status ) {
								show.hidden = true;
							}
							return;
						}
						toast.done( t.revealDone );
						ui.clear( out );
						out.appendChild( ui.copyable( reply.data.password, t ) );
						out.setAttribute( 'data-v2-hold', '' );
						show.hidden = true;
					} );
				}
			} );
			kids.push( h( 'p', {}, [ show ] ), out, lines( t.passwordOnce ) );
		}

		if ( p.can_reset && head.can_reset ) {
			kids.push(
				h( 'p', {}, [
					ui.dangerButton( {
						label: t.resetYes,
						tone: 'primary',
						confirmTone: 'danger',
						confirmLabel: t.resetYes,
						text: t.resetText,
						t: t,
						onConfirm: function () {
							return S.act(
								ctx,
								d,
								'reset_password',
								{},
								{ start: t.resetStart, done: t.resetDone + ' ' + t.newPassword, step: p.reset_step }
							);
						}
					} )
				] ),
				lines( t.resetNote )
			);
		}

		if ( kids.length ) {
			wrap.appendChild( ui.section( t.passwordTitle, kids ) );
		}

		wrap.appendChild(
			ui.section( p.has_key ? t.replaceKey : t.addKey, [
				lines( t.keyHelp ),
				h( 'p', {}, [
					ui.button( {
						label: p.has_key ? t.replaceKey : t.addKey,
						tone: 'primary',
						onClick: function ( btn ) {
							var f = ui.field( {
								kind: 'textarea',
								label: t.sshPublicKey,
								name: 'key',
								rows: 3,
								maxlength: 8192,
								spellcheck: false,
								hint: t.keyHint
							} );
							ui.modal( {
								title: p.has_key ? t.replaceKey : t.addKey,
								body: f.node,
								submit: t.save,
								cancel: t.cancel,
								returnFocus: btn,
								onSubmit: function ( close ) {
									return S.act(
										ctx,
										d,
										'replace_ssh_key',
										{ key: f.input.value },
										{ start: t.keyStart, done: t.keyDone, close: close }
									);
								}
							} );
						}
					} )
				] )
			] )
		);

		return wrap;
	};
	// -- reinstall ------------------------------------------------------------------------------------------------

	panes.reinstall = function ( p, d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div', {} );
		var kids = [ lines( p.extra_disks ? t.reinstallTextDisks : t.reinstallText ) ];
		var os = null;
		var app = null;
		var confirm = [ p.extra_disks ? t.reinstallAskDisks : t.reinstallAsk ];

		if ( p.warning ) {
			kids.push( ui.notice( 'warn', p.warning ) );
		}
		if ( p.options.length ) {
			os = ui.choices( {
				legend: t.operatingSystem,
				options: ( p.groups && p.groups.length ? p.groups : p.options ).map( function ( o ) {
					return { value: o.value || o.id, label: o.name || o.label, logo: o.logo, versions: o.versions };
				} ),
				value: p.current
			} );
			kids.push( os.node );
		}
		function family() {
			var on = os
				? p.options.filter( function ( o ) {
						return String( o.id ) === String( os.value() );
				  } )[ 0 ]
				: null;
			return on ? on.family || '' : '';
		}

		if ( p.extra && p.extra.app && S.reinstallExtras.app ) {
			app = S.reinstallExtras.app( p.extra.app, { family: family } );
			kids.push( app.node );
			if ( os ) {
				// An app was chosen: when the system chosen is not one it runs on, the first one it runs on is chosen.
				var follow = function () {
					var to = logic.systemFor( app.families(), family(), p.options );
					if ( to ) {
						os.set( to.id );
						app.redraw();
					}
				};
				app.onChange( follow );
				// The form opens on a pair that fits: the app the server has now decides the system, as on the classic form.
				follow();
				// A system was chosen: when the chosen app does not run on it, no app is chosen and the page says why.
				os.node.addEventListener( 'change', function () {
					if ( logic.runsOn( app.families(), family() ) ) {
						app.redraw();
					} else {
						app.drop();
					}
				} );
			}
		}
		if ( p.snapshots > 0 ) {
			confirm.push( 1 === p.snapshots ? t.snapshotGoneOne : fill( t.snapshotGoneMany, p.snapshots ) );
		}
		confirm.push( p.has_key ? t.reinstallPasswordKey : t.reinstallPassword, t.ipStays );

		kids.push(
			h( 'p', {}, [
				ui.dangerButton( {
					label: t.reinstallNow,
					confirmLabel: t.reinstallNow,
					text: function () {
						return confirm.concat( app ? [ app.summary() ] : [] ).join( ' ' );
					},
					phrase: p.phrase,
					t: t,
					onConfirm: function ( word ) {
						var args = { confirm: word };
						if ( os && os.value() ) {
							args.os = os.value();
						}
						if ( app ) {
							Object.assign( args, app.args() );
						}
						return S.act( ctx, d, 'reinstall', args, { start: t.reinstallStart, done: t.reinstallDone } );
					}
				} )
			] )
		);

		wrap.appendChild( ui.section( t.reinstall, kids ) );
		return wrap;
	};
} )();
