/* The tabs of the controls of a dedicated server in the v2 dashboard: Restart and power, Rescue system, Network (reverse DNS and the firewall)
 * and Reinstall. Each is a function ( pane, data, live, ctx ) that returns a node built with the components of ui.js. The controls are read
 * from the classic route and every change goes to the route the classic page uses; the words come from the server (data.t), the classic
 * page's own sentences. Registered in window.bsV2Ded.panes by dedicated.js.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var S = window.bsV2Servers;
	var Ded = window.bsV2Ded;
	var logic = window.bsV2DedLogic;
	var h = ui.h;
	var panes = Ded.panes;

	/* A tab of the controls: one sentence when the server has none, else the part draw( data ) makes from what the supplier says. */
	function controlsTab( ctx, d, live, title, note, draw ) {
		var t = d.t;
		var slot = h( 'div', {}, [ S.lines( t.dedLoading ) ] );
		var wrap = h( 'div', {} );

		if ( 'unavailable' === logic.controlsMode( live ) ) {
			wrap.appendChild( ui.section( title, [ h( 'p', {}, [ t.dedUnavailable ] ) ], note ) );

			return wrap;
		}
		wrap.appendChild( ui.section( title, [ slot ], note ) );
		Ded.controls( ctx, d, false ).then( function ( data ) {
			ui.clear( slot );
			slot.appendChild( data ? draw( data ) : h( 'p', {}, [ t.dedNotAvailable ] ) );
		} );

		return wrap;
	}

	// -- restart and power ----------------------------------------------------------------------------------------

	panes.power = function ( p, d, live, ctx ) {
		var t = d.t;

		return controlsTab( ctx, d, live, t.dedPower, t.dedPowerNote, function ( data ) {
			var buttons = ( data.reset || [] ).map( function ( item ) {
				return ui.dangerButton( {
					label: item.label,
					tone: 'secondary',
					confirmTone: 'danger',
					confirmLabel: item.label,
					text: t.dedConfirmReset,
					t: t,
					onConfirm: function () {
						return Ded.change( ctx, d, {
							method: 'POST',
							path: '/reset',
							body: { type: item.type },
							step: logic.powerStep( item )
						} );
					}
				} );
			} );

			if ( data.wol ) {
				buttons.push(
					ui.button( {
						label: t.dedSwitchOn,
						tone: 'secondary',
						onClick: function () {
							return Ded.change( ctx, d, { method: 'POST', path: '/wol' } );
						}
					} )
				);
			}

			return buttons.length ? h( 'p', { class: 'v2-actions' }, buttons ) : h( 'p', {}, [ t.dedNotAvailable ] );
		} );
	};

	// -- rescue system --------------------------------------------------------------------------------------------

	panes.rescue = function ( p, d, live, ctx ) {
		var t = d.t;

		return controlsTab( ctx, d, live, t.dedRescue, t.dedRescueNote, function ( data ) {
			var mode = logic.rescueMode( data.rescue );
			var kids = [];
			var buttons = [];

			if ( 'none' === mode ) {
				return h( 'p', {}, [ t.dedNotAvailable ] );
			}
			kids.push( h( 'p', {}, [ 'off' === mode ? t.dedRescueIsNot : t.dedRescueIs ] ) );
			if ( 'off' === mode ) {
				buttons.push(
					ui.dangerButton( {
						label: t.dedRescueBoot,
						tone: 'secondary',
						confirmTone: 'danger',
						confirmLabel: t.dedRescueBoot,
						text: t.dedConfirmReset,
						t: t,
						onConfirm: function () {
							return Ded.change( ctx, d, { method: 'POST', path: '/rescue', body: { boot: true } } );
						}
					} ),
					ui.button( {
						label: t.dedRescueOn,
						tone: 'secondary',
						onClick: function () {
							return Ded.change( ctx, d, { method: 'POST', path: '/rescue', body: { boot: false } } );
						}
					} )
				);
			} else {
				buttons.push(
					ui.button( {
						label: t.dedRescueOff,
						tone: 'secondary',
						onClick: function () {
							return Ded.change( ctx, d, { method: 'DELETE', path: '/rescue', worked: Ded.forget.bind( null, d.id ) } );
						}
					} )
				);
			}
			kids.push( h( 'p', { class: 'v2-actions' }, buttons ) );
			if ( 'on-password' === mode ) {
				kids = kids.concat(
					Ded.revealBlock( ctx, d, {
						kind: 'rescue',
						label: t.dedShowRescue,
						purpose: 'dedicated_rescue',
						path: '/dedicated/rescue-password',
						note: t.dedRescueNotePw
					} )
				);
			}

			return h( 'div', {}, kids );
		} );
	};

	// -- network --------------------------------------------------------------------------------------------------

	function rdnsDialog( ctx, d, data, trigger ) {
		var t = d.t;
		var addr = ui.field( {
			label: t.dedAddress,
			value: logic.rdnsStart( data.addresses ),
			hint: data.addresses && data.addresses.ipv6 ? t.dedIpv6Hint + ' ' + data.addresses.ipv6 : null
		} );
		var ptr = ui.field( { label: t.dedHost, placeholder: 'server.example.com' } );

		return ui.modal( {
			title: t.dedRdns,
			body: h( 'div', {}, [ addr.node, ptr.node ] ),
			submit: t.save,
			cancel: t.cancel,
			returnFocus: trigger,
			onSubmit: function ( close ) {
				return Ded.change( ctx, d, {
					method: 'PUT',
					path: '/rdns',
					body: { ip: addr.input.value, ptr: ptr.input.value },
					worked: close
				} );
			}
		} );
	}

	function rdnsPart( ctx, d, data ) {
		var t = d.t;
		var kids = [];
		var open;

		if ( ! data.rdns ) {
			return ui.section( t.dedRdns, [ h( 'p', {}, [ t.dedNotAvailable ] ) ], t.dedRdnsNote );
		}
		if ( data.rdns.length ) {
			kids.push(
				ui.table( {
					label: t.dedRdns,
					columns: [
						{
							label: t.dedAddress,
							width: 'wide',
							node: function ( row ) {
								return h( 'code', {}, [ row.ip ] );
							}
						},
						{
							label: t.dedHost,
							node: function ( row ) {
								return h( 'span', {}, [ row.ptr ] );
							}
						},
						{
							label: t.actions,
							align: 'end',
							node: function ( row ) {
								return ui.button( {
									label: t.remove,
									tone: 'secondary',
									small: true,
									onClick: function () {
										return Ded.change( ctx, d, { method: 'DELETE', path: '/rdns', body: { ip: row.ip } } );
									}
								} );
							}
						}
					],
					rows: data.rdns
				} )
			);
		}
		open = ui.button( {
			label: t.dedRdns,
			tone: 'primary',
			onClick: function ( btn ) {
				rdnsDialog( ctx, d, data, btn );
			}
		} );
		kids.push( h( 'p', {}, [ open ] ) );

		return ui.section( t.dedRdns, kids, t.dedRdnsNote );
	}

	function firewallPart( ctx, d, data ) {
		var t = d.t;
		var fw = data.firewall;
		var rules;
		var status;
		var box;
		var list;

		if ( ! fw ) {
			return ui.section( t.dedFirewall, [ h( 'p', {}, [ t.dedNotAvailable ] ) ], t.dedFirewallNote );
		}
		rules = fw.input.map( function ( rule ) {
			return Object.assign( {}, rule );
		} );
		status = ui.field( {
			kind: 'select',
			label: t.dedFirewall,
			value: 'disabled' === fw.status ? 'disabled' : 'active',
			options: [
				{ value: 'active', label: t.dedFwActive },
				{ value: 'disabled', label: t.dedFwOff }
			]
		} );
		list = h( 'div', {} );
		// The rules being typed are the customer's work: while the section is on screen a background read leaves the page alone.
		box = h( 'div', { 'data-v2-hold': '' }, [ status.node, list ] );

		function control( rule, name, label, kind, options, width ) {
			return ui.control( {
				kind: kind,
				label: label,
				value: rule[ name ],
				options: options,
				maxlength: width,
				onChange: function ( value ) {
					rule[ name ] = value;
				}
			} );
		}

		function draw() {
			var any = [ { value: '', label: t.dedAny } ];

			ui.clear( list );
			if ( rules.length ) {
				list.appendChild(
					ui.table( {
						label: t.dedFirewall,
						columns: [
							{
								label: t.dedFwName,
								width: 'wide',
								node: function ( r ) {
									return control( r, 'name', t.dedFwName, 'input', null, 80 );
								}
							},
							{
								label: t.dedFwVersion,
								node: function ( r ) {
									return control(
										r,
										'ip_version',
										t.dedFwVersion,
										'select',
										any.concat( [
											{ value: 'ipv4', label: 'IPv4' },
											{ value: 'ipv6', label: 'IPv6' }
										] )
									);
								}
							},
							{
								label: t.dedFwSource,
								node: function ( r ) {
									return control( r, 'src_ip', t.dedFwSource, 'input', null, 80 );
								}
							},
							{
								label: t.dedFwPort,
								node: function ( r ) {
									return control( r, 'dst_port', t.dedFwPort, 'input', null, 80 );
								}
							},
							{
								label: t.dedFwProto,
								node: function ( r ) {
									return control(
										r,
										'protocol',
										t.dedFwProto,
										'select',
										any.concat(
											[ 'tcp', 'udp', 'icmp', 'gre', 'ipip', 'ah', 'esp' ].map( function ( x ) {
												return { value: x, label: x };
											} )
										)
									);
								}
							},
							{
								label: t.dedFwAction,
								node: function ( r ) {
									return control( r, 'action', t.dedFwAction, 'select', [
										{ value: 'accept', label: t.dedAccept },
										{ value: 'discard', label: t.dedDiscard }
									] );
								}
							},
							{
								label: t.actions,
								align: 'end',
								node: function ( r ) {
									return ui.button( {
										label: t.remove,
										tone: 'secondary',
										small: true,
										onClick: function () {
											rules.splice( rules.indexOf( r ), 1 );
											draw();
										}
									} );
								}
							}
						],
						rows: rules
					} )
				);
			}
			list.appendChild(
				h( 'p', { class: 'v2-actions' }, [
					ui.button( {
						label: t.dedFwAdd,
						tone: 'secondary',
						onClick: function () {
							rules.push( logic.newRule() );
							draw();
						}
					} ),
					ui.button( {
						label: t.dedFwSave,
						tone: 'primary',
						onClick: function () {
							return Ded.change( ctx, d, {
								method: 'PUT',
								path: '/firewall',
								body: logic.firewallBody( status.input.value, rules ),
								step: 'dedicated_firewall'
							} );
						}
					} )
				] )
			);
		}

		draw();

		return ui.section( t.dedFirewall, [ box ], t.dedFirewallNote );
	}

	panes.network = function ( p, d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div', {} );
		var slot = h( 'div', {}, [ S.lines( t.dedLoading ) ] );

		if ( 'unavailable' === logic.controlsMode( live ) ) {
			wrap.appendChild( ui.section( t.dedNetwork, [ h( 'p', {}, [ t.dedUnavailable ] ) ] ) );

			return wrap;
		}
		wrap.appendChild( slot );
		Ded.controls( ctx, d, false ).then( function ( data ) {
			ui.clear( slot );
			if ( ! data ) {
				slot.appendChild( ui.section( t.dedNetwork, [ h( 'p', {}, [ t.dedNotAvailable ] ) ] ) );

				return;
			}
			slot.appendChild( rdnsPart( ctx, d, data ) );
			slot.appendChild( firewallPart( ctx, d, data ) );
		} );

		return wrap;
	};

	// -- reinstall ------------------------------------------------------------------------------------------------

	panes.reinstall = function ( p, d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div', {} );
		var mode;
		var os;
		var kids;

		if ( 'unavailable' === logic.controlsMode( live ) ) {
			wrap.appendChild( ui.section( t.dedReinstall, [ h( 'p', {}, [ t.dedUnavailable ] ) ] ) );

			return wrap;
		}
		mode = logic.reinstallMode( live.reinstall, p );
		if ( 'running' === mode ) {
			wrap.appendChild( ui.section( t.dedReinstall, [ h( 'p', {}, [ t.dedReinstallRun ] ) ] ) );

			return wrap;
		}
		if ( 'unavailable' === mode ) {
			wrap.appendChild( ui.section( t.dedReinstall, [ h( 'p', {}, [ t.dedReinstallNone ] ) ] ) );

			return wrap;
		}
		kids = [];
		if ( 'failed' === mode ) {
			kids.push( ui.notice( 'warn', t.dedReinstallFail ) );
		}
		kids.push( S.lines( t.dedReinstallWarn ), S.lines( t.dedReinstallKeys ) );
		os = ui.choices( { legend: t.dedSystem, options: logic.systemOptions( live.reinstall.images ), value: '' } );
		kids.push(
			os.node,
			h( 'p', {}, [
				ui.dangerButton( {
					label: t.dedErase,
					confirmLabel: t.dedErase,
					text: t.dedReinstallWarn,
					phrase: p.phrase,
					t: t,
					onConfirm: function ( word ) {
						if ( ! os.value() ) {
							ui.toast( t.dedChoose, 'error', t.ok );

							return undefined;
						}

						return S.act(
							ctx,
							d,
							'',
							{},
							{
								path: d.id + '/dedicated/reinstall',
								body: { image: os.value(), confirm: word },
								step: 'dedicated_reinstall',
								start: t.working,
								done: t.dedReinstallDone,
								rounds: 300
							}
						);
					}
				} )
			] )
		);
		wrap.appendChild( ui.section( t.dedReinstall, kids ) );

		return wrap;
	};
} )();
