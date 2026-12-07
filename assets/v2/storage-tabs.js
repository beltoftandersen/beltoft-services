/* The tabs of a backup storage box in the v2 dashboard: Overview, Access, Snapshots and Commands. Each is a function ( pane, data, live, ctx )
 * that returns a node built with the components of ui.js. Every action goes to the route the classic page uses; the words come from the
 * server (data.t), the classic page's own sentences. Registered in window.bsV2Storage.panes by storage.js.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var S = window.bsV2Servers;
	var Box = window.bsV2Storage;
	var logic = window.bsV2StorageLogic;
	var h = ui.h;
	var panes = Box.panes;

	/* A box that is not set up yet, or whose access is off, says so on every tab. Returns a node, or null when the tab goes on. */
	function gate( d, live, needsOn ) {
		var mode = logic.mode( live );

		if ( 'setup' === mode ) {
			return h( 'p', {}, [ d.t.storageSettingUp ] );
		}

		return 'off' === mode && needsOn ? ui.notice( 'warn', d.t.storageHold ) : null;
	}

	panes.overview = function ( p, d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div', { class: 'v2-overview' } );
		var stop = gate( d, live, false );
		var f = live.facts || {};
		var u = live.usage || {};
		var c = [];
		var fields = [];

		if ( stop ) {
			wrap.appendChild( stop );

			return wrap;
		}

		wrap.appendChild(
			ui.section( null, [
				ui.facts(
					[
						{ label: t.status, value: f.status },
						{ label: t.size, value: f.size },
						{ label: t.storageLocation, value: f.location }
					],
					t
				),
				live.off ? ui.notice( 'warn', t.storageHold ) : null
			] )
		);

		wrap.appendChild(
			ui.section(
				t.storageSpace,
				[ ui.stat( { label: t.storageSpace, value: u.text, percent: u.percent, tone: u.percent >= 90 ? 'high' : null } ) ],
				t.storageSpaceNote
			)
		);

		function record( tag, text, port, state ) {
			return {
				tag: tag,
				text: text,
				state: state ? ui.status( 'off', state ) : null,
				fields: [
					{ label: t.storageHost, value: p.host },
					{ label: t.storageUser, value: p.user }
				].concat( port ? [ { label: t.storagePort, value: String( port ) } ] : [] )
			};
		}

		c.push( record( 'SFTP', t.storageSftp, p.port_sftp, '' ) );
		c.push(
			record(
				'SSH',
				t.storageSsh,
				live.access && live.access.ssh ? p.port_ssh : 0,
				live.access && live.access.ssh ? '' : t.storageOff
			)
		);
		if ( p.show_tls && live.access && ( live.access.smb || live.access.webdav ) ) {
			fields = [ { label: t.storageTlsHost, value: p.tls_host } ];
			c.push( { tag: 'TLS', text: t.storageTlsHost, state: null, fields: fields } );
		}
		wrap.appendChild(
			ui.section( t.storageConnection, [ ui.records( c, { copy: t.copy, copied: t.copied, label: t.storageConnection } ) ] )
		);

		if ( ! live.off ) {
			wrap.appendChild( ui.section( t.storagePassword, Box.passwordBlock( ctx, d ) ) );
		}

		return wrap;
	};

	panes.access = function ( p, d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div', {} );
		var stop = gate( d, live, true );
		var on = live.access || {};
		var ssh;
		var smb;
		var webdav;
		var kids;

		if ( stop ) {
			wrap.appendChild( stop );

			return wrap;
		}

		ssh = ui.check( { label: t.storageSshPort, checked: on.ssh } );
		kids = [ ssh.node ];
		if ( p.extra ) {
			smb = ui.check( { label: t.storageSmb, checked: on.smb } );
			webdav = ui.check( { label: t.storageWebdav, checked: on.webdav } );
			kids.push( smb.node, webdav.node );
		}
		kids.push(
			h( 'p', {}, [
				ui.button( {
					label: t.storageSaveAccess,
					tone: 'primary',
					onClick: function () {
						var args = { ssh: ssh.input.checked };

						if ( smb ) {
							args.smb = smb.input.checked;
							args.webdav = webdav.input.checked;
						}

						return S.act( ctx, d, 'storage_access', logic.accessArgs( args ), { start: t.working, done: t.done } );
					}
				} )
			] )
		);
		wrap.appendChild( ui.section( t.storageAccess, kids, t.storageAlwaysOn ) );

		return wrap;
	};

	function planDialog( ctx, d, live, p, trigger ) {
		var t = d.t;
		var plan = live.plan || { every: 'off', hour: p.hour };
		var every = ui.field( {
			kind: 'select',
			label: t.storagePlan,
			value: plan.every,
			options: [
				{ value: 'off', label: t.storagePlanOff },
				{ value: 'day', label: t.storageDay },
				{ value: 'week', label: t.storageWeek },
				{ value: 'month', label: t.storageMonth }
			]
		} );
		var hour = ui.field( { label: t.storageHour, type: 'number', value: String( plan.hour ), inputmode: 'numeric' } );

		hour.input.setAttribute( 'min', '0' );
		hour.input.setAttribute( 'max', '23' );

		return ui.modal( {
			title: t.storagePlan,
			body: h( 'div', {}, [ every.node, hour.node ] ),
			submit: t.save,
			cancel: t.cancel,
			returnFocus: trigger,
			onSubmit: function ( close ) {
				return S.act( ctx, d, 'storage_snapshot_plan', logic.planArgs( every.input.value, hour.input.value ), {
					start: t.working,
					done: t.done,
					close: close
				} );
			}
		} );
	}

	panes.snapshots = function ( p, d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div', {} );
		var stop = gate( d, live, true );
		var list = live.snapshots || [];
		var kids = [];
		var plan;

		if ( stop ) {
			wrap.appendChild( stop );

			return wrap;
		}

		if ( list.length ) {
			kids.push(
				ui.table( {
					label: t.storageSnapshots,
					columns: [
						{
							label: t.snapshot,
							width: 'wide',
							node: function ( row ) {
								return h( 'span', {}, [ row.created + ( row.automatic ? ' (' + t.storageAutomatic + ')' : '' ) ] );
							}
						},
						{
							label: t.actions,
							align: 'end',
							node: function ( row ) {
								return h( 'span', { class: 'v2-actions' }, [
									ui.dangerButton( {
										label: t.storageRestore,
										tone: 'secondary',
										confirmTone: 'danger',
										confirmLabel: t.storageRestore,
										small: true,
										text: t.storageRestoreAsk,
										t: t,
										onConfirm: function () {
											return S.act(
												ctx,
												d,
												'',
												{},
												{
													path: d.id + '/storage-rollback',
													body: { snapshot: row.id },
													step: 'storage_restore',
													start: t.working,
													done: t.done
												}
											);
										}
									} ),
									ui.dangerButton( {
										label: t.delete,
										tone: 'secondary',
										confirmTone: 'danger',
										confirmLabel: t.delete,
										small: true,
										text: t.storageDropAsk,
										t: t,
										onConfirm: function () {
											return S.act(
												ctx,
												d,
												'storage_snapshot_delete',
												{ snapshot: row.id },
												{ start: t.working, done: t.done }
											);
										}
									} )
								] );
							}
						}
					],
					rows: list
				} )
			);
		} else {
			kids.push( h( 'p', {}, [ t.storageSnapNone ] ) );
		}

		kids.push(
			h( 'p', {}, [
				ui.button( {
					label: t.storageTake,
					tone: 'primary',
					onClick: function () {
						return S.act( ctx, d, 'storage_snapshot', {}, { start: t.working, done: t.done } );
					}
				} )
			] )
		);
		wrap.appendChild( ui.section( t.storageSnapshots, kids, t.storageSnapNote ) );

		plan = h( 'span', { class: 'v2-actions' } );
		plan.appendChild(
			ui.button( {
				label: t.storagePlan,
				tone: 'secondary',
				onClick: function ( btn ) {
					planDialog( ctx, d, live, p, btn );
				}
			} )
		);
		wrap.appendChild(
			ui.section( t.storagePlan, [
				ui.facts(
					logic
						.planRows( live.plan, {
							off: t.storagePlanOff,
							day: t.storageDay,
							week: t.storageWeek,
							month: t.storageMonth,
							hour: t.storageHour
						} )
						.map( function ( row ) {
							return { label: row.label || t.storagePlan, value: row.value };
						} ),
					t
				),
				h( 'p', {}, [ plan ] )
			] )
		);

		return wrap;
	};

	panes.commands = function ( p, d, live ) {
		var t = d.t;
		var wrap = h( 'div', {} );
		var stop = gate( d, live, true );
		var rows;

		if ( stop ) {
			wrap.appendChild( stop );

			return wrap;
		}

		rows = p.tools.map( function ( tool ) {
			return {
				tag: tool.tool,
				text: '',
				state: null,
				fields: tool.lines.map( function ( line ) {
					return { label: t.storageCommand, value: line };
				} )
			};
		} );
		if ( rows.length ) {
			wrap.appendChild(
				ui.section(
					t.storageCommands,
					[ ui.records( rows, { copy: t.copy, copied: t.copied, label: t.storageCommands } ) ],
					t.storageCommandsNote
				)
			);
		}
		wrap.appendChild( ui.section( t.storageEncrypt, [ h( 'p', {}, [ t.storageEncryptText ] ) ] ) );

		return wrap;
	};
} )();
