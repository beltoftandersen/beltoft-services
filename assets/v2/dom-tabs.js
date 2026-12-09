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

	/* The records of the zone, read from the classic records route and changed through the same route (PUT and DELETE one name and type): one
	 * table row per record, an Add button, Edit (the same form, filled) and Delete with a question. The server judges every value and its own
	 * words are shown; the table is the route's answer for the set that was changed. */
	function recordsBox( ctx, d, p, live ) {
		var t = d.t;
		var zone = p.zone;
		var box = h( 'div', {}, [ ui.loadingRows( 3 ) ] );
		var all = false;
		var rows = [];
		var notes = [];
		var paused = !! p.off;

		function failure( reply, close ) {
			var code = reply && reply.data ? reply.data.code : '';

			if ( 'paused' === code ) {
				paused = true;
			}
			if ( close ) {
				close();
			}
			ui.toast( logic.replyProblem( t, reply ), 'error', t.ok );
			if ( 'paused' === code ) {
				ctx.reload();
			} else if ( 'stale' === code ) {
				load( true );
			}
		}

		function send( req ) {
			return S.call( ctx, d.id + '/dns-records/' + req.path, req.method, req.body );
		}

		function remove( row ) {
			var req = logic.deleteRequest( zone, rows, row );

			return send( req ).then(
				function ( reply ) {
					if ( ! reply.ok ) {
						failure( reply );

						return false;
					}
					rows = logic.mergeRows( zone, rows, req.keys, ( reply.data || {} ).rows );
					draw();
					ui.toast( t.dnsDeleted, 'ok', t.ok );

					return true;
				},
				function () {
					ui.toast( t.dnsNetwork, 'error', t.ok );
				}
			);
		}

		/* The form of one record: type first, then only the fields that type takes. original is the row being changed, null for a new one. */
		function openForm( original, opener ) {
			var start = original || { type: 'A', name: '', ttl: 3600, value: '' };
			var fixed = !! original && logic.setSize( rows, zone, original ) > 1;
			var type = ui.field( {
				kind: 'select',
				label: t.dnsType,
				value: start.type,
				options: logic.TYPES.map( function ( x ) {
					return { value: x, label: x };
				} )
			} );
			var name = ui.field( { label: t.dnsName, value: start.name, hint: fixed ? t.dnsSetHint : t.dnsNameHint, spellcheck: false } );
			var value = ui.field( { label: t.dnsValue, value: start.value, spellcheck: false, required: t.dnsNeedValue } );
			var ttl = ui.field( {
				kind: 'select',
				label: t.dnsTtl,
				value: start.ttl,
				options: logic.ttlChoices( start.ttl ).map( function ( n ) {
					return { value: n, label: logic.ttlText( n, t, fill ) };
				} )
			} );
			var extras = {};
			var extraBox = h( 'div' );
			var err = h( 'p', { class: 'v2-field__error', role: 'alert', hidden: true } );
			var fields = { name: name, value: value };

			[
				[ 'priority', t.dnsPriority ],
				[ 'weight', t.dnsWeight ],
				[ 'port', t.dnsPort ],
				[ 'flag', t.dnsFlag ]
			].forEach( function ( x ) {
				extras[ x[ 0 ] ] = ui.field( {
					label: x[ 1 ],
					value: undefined === start[ x[ 0 ] ] ? '' : start[ x[ 0 ] ],
					inputmode: 'numeric',
					spellcheck: false
				} );
			} );
			extras.tag = ui.field( {
				kind: 'select',
				label: t.dnsTag,
				value: start.tag || 'issue',
				options: logic.TAGS.map( function ( x ) {
					return { value: x, label: x };
				} )
			} );
			if ( fixed ) {
				type.input.disabled = true;
				name.input.disabled = true;
			}

			function showExtras() {
				ui.clear( extraBox );
				logic.extraKeys( type.input.value ).forEach( function ( key ) {
					extraBox.appendChild( extras[ key ].node );
				} );
			}
			function say( text ) {
				err.textContent = text;
				err.hidden = ! text;
			}
			function typed() {
				var vals = { name: name.input.value, type: type.input.value, ttl: ttl.input.value, value: value.input.value };

				Object.keys( extras ).forEach( function ( key ) {
					vals[ key ] = extras[ key ].input.value;
				} );

				return vals;
			}

			type.input.addEventListener( 'change', showExtras );
			showExtras();

			ui.modal( {
				title: original ? fill( t.dnsEditLabel, original.type, original.name ) : t.dnsAdd,
				body: h( 'div', {}, [ type.node, name.node, extraBox, value.node, ttl.node, err ] ),
				submit: t.dnsSave,
				cancel: t.cancel,
				returnFocus: opener,
				onSubmit: function ( close ) {
					var read = logic.readValues( typed(), zone );
					var req;

					say( '' );
					name.error( '' );
					value.error( '' );
					Object.keys( extras ).forEach( function ( key ) {
						extras[ key ].error( '' );
					} );
					if ( read.problem ) {
						// The missing value is told under its field (a number field of the type, or the value).
						( fields[ read.field ] || extras[ read.field ] || value ).error( t[ read.problem ] );

						return null;
					}
					req = logic.saveRequest( zone, rows, original, read.row );

					return send( req ).then(
						function ( reply ) {
							var code = reply.data ? reply.data.code : '';
							var field = logic.fieldOfCode( code );

							if ( reply.ok ) {
								rows = logic.mergeRows( zone, rows, req.keys, ( reply.data || {} ).rows );
								// The table is sorted by name: a record that lands past the first few must still be on screen.
								if ( logic.positionOf( rows, read.row ) >= 15 ) {
									all = true;
								}
								close();
								draw();
								ui.toast( t.dnsSaved, 'ok', t.ok );
							} else if ( 'paused' === code || 'stale' === code ) {
								failure( reply, close );
							} else if ( field && fields[ field ] && ! ( 'name' === field && fixed ) ) {
								fields[ field ].error( logic.replyProblem( t, reply ) );
							} else {
								say( logic.replyProblem( t, reply ) );
							}
						},
						function () {
							say( t.dnsNetwork );
						}
					);
				}
			} );
		}

		function actions( row ) {
			var kids = [];

			if ( paused || row.disabled ) {
				return null;
			}
			kids.push(
				ui.button( {
					label: t.dnsEdit,
					tone: 'secondary',
					small: true,
					onClick: function ( btn ) {
						openForm( row, btn );
					}
				} )
			);
			kids.push(
				ui.dangerButton( {
					label: t.dnsDelete,
					small: true,
					text: function () {
						return ( logic.noteFor( notes, row, zone ) + ' ' + t.dnsDeleteQ ).trim();
					},
					confirmLabel: t.dnsDelete,
					t: t,
					onConfirm: function () {
						return remove( row );
					}
				} )
			);

			return h( 'span', { class: 'v2-confirm' }, kids );
		}

		function draw() {
			var list = logic.recordsShown( rows, all, 15 );
			var anyOff = rows.some( function ( row ) {
				return row.disabled;
			} );
			var columns = [
				{
					label: t.dnsType,
					node: function ( row ) {
						return h( 'code', { class: 'v2-records__tag' }, [ row.type ] );
					}
				},
				{
					label: t.dnsName,
					node: function ( row ) {
						return row.name;
					}
				},
				{
					label: t.dnsValue,
					node: function ( row ) {
						return h( 'code', {}, [ logic.recordValue( row ) ] );
					}
				},
				{
					label: t.dnsTtl,
					node: function ( row ) {
						return logic.ttlText( row.ttl, t, fill );
					}
				}
			];

			if ( anyOff ) {
				columns.push( {
					label: t.dnsStatus,
					node: function ( row ) {
						return row.disabled ? ui.status( 'off', t.dnsOff ) : '';
					}
				} );
			}
			columns.push( { sr: t.dnsActions, align: 'end', node: actions } );

			ui.clear( box );
			if ( ! paused ) {
				box.appendChild(
					h( 'p', { class: 'v2-end' }, [
						ui.button( {
							label: t.dnsAdd,
							tone: 'primary',
							onClick: function ( btn ) {
								openForm( null, btn );
							}
						} )
					] )
				);
			}
			if ( ! rows.length ) {
				box.appendChild( ui.empty( t.dnsEmpty ) );

				return;
			}
			box.appendChild( ui.table( { label: t.dnsRecords, columns: columns, rows: list } ) );
			if ( rows.length > list.length || ( all && rows.length > 15 ) ) {
				box.appendChild(
					h( 'p', {}, [
						ui.button( {
							label: all ? t.dnsShowFewer : fill( t.dnsShowAll, rows.length ),
							tone: 'link',
							onClick: function () {
								all = ! all;
								draw();
							}
						} )
					] )
				);
			}
		}

		function load( quiet ) {
			return S.call( ctx, d.id + '/dns-records', 'GET' ).then(
				function ( reply ) {
					if ( ! reply.ok || ! reply.data || ! Array.isArray( reply.data.rows ) ) {
						if ( ! quiet ) {
							ui.clear( box );
							box.appendChild(
								ui.notice(
									'warn',
									403 === reply.status && reply.data && reply.data.message
										? reply.data.message
										: S.problem( d, reply, t.dnsUnavailable )
								)
							);
						}

						return;
					}
					rows = logic.sortRows( reply.data.rows, zone );
					notes = Array.isArray( reply.data.notes ) ? reply.data.notes : [];
					paused = paused || !! reply.data.paused;
					draw();
				},
				function () {
					if ( ! quiet ) {
						ui.clear( box );
						box.appendChild( ui.notice( 'warn', t.dnsUnavailable ) );
					}
				}
			);
		}

		// A paused zone cannot be changed and the records route refuses it: its records come with the page (the live part), read-only.
		if ( paused && live && live.paused ) {
			if ( live.paused.rows ) {
				rows = logic.sortRows( live.paused.rows, zone );
				draw();
			} else {
				ui.clear( box );
				box.appendChild( ui.notice( 'warn', t.dnsUnavailable ) );
			}
		} else {
			load( false );
		}
		// The import reads the zone again after it wrote.
		box.reload = function () {
			return load( true );
		};

		return box;
	}

	// -- importing records ------------------------------------------------------------------------------------------

	/* The zone file import: a button opens a dialog with the file or its pasted text. Preview asks the classic dns-import route what would be
	 * added, replaced or skipped; the same button then adds them (the route queues a job that writes them one at a time). */
	function importDialog( ctx, d, onDone, opener ) {
		var t = d.t;
		var area = ui.field( { kind: 'textarea', label: t.impPaste, rows: 6, spellcheck: false } );
		var picker = h( 'input', { type: 'file', accept: '.txt,.zone,.bind,.db,.dns,text/plain', hidden: true } );
		var fileName = h( 'span', { class: 'v2-muted' } );
		var out = h( 'div' );
		var err = h( 'p', { class: 'v2-field__error', role: 'alert', hidden: true } );
		var previewed = '';
		var dialog;

		function say( text ) {
			err.textContent = text;
			err.hidden = ! text;
		}
		function submitLabel( text ) {
			var btn = dialog && dialog.querySelector( '.v2-modal__buttons .is-primary' );

			if ( btn ) {
				btn.textContent = text;
			}
		}
		function show( data ) {
			var sets = data.sets || [];
			var skipped = data.skipped || [];

			ui.clear( out );
			if ( ! sets.length ) {
				out.appendChild( h( 'p', {}, [ t.impNothing ] ) );
			} else {
				out.appendChild(
					ui.table( {
						label: t.importTitle,
						columns: [
							{
								label: t.dnsRecords,
								node: function ( set ) {
									return h( 'code', {}, [ set.name + ' ' + set.type + ' ' + set.values.join( ', ' ) ] );
								}
							},
							{
								label: t.dnsStatus,
								node: function ( set ) {
									return (
										t[ 'imp' + set.status.charAt( 0 ).toUpperCase() + set.status.slice( 1 ) ] +
										( 'replace' === set.status && set.old.length
											? ' (' + t.impWas + ': ' + set.old.join( ', ' ) + ')'
											: '' )
									);
								}
							}
						],
						rows: sets
					} )
				);
			}
			if ( skipped.length ) {
				out.appendChild( h( 'p', {}, [ t.impSkipped ] ) );
				out.appendChild(
					ui.table( {
						label: t.impSkipped,
						columns: [
							{
								label: t.dnsRecords,
								node: function ( row ) {
									return h( 'code', {}, [ ( row.line ? row.line + ': ' : '' ) + row.text ] );
								}
							},
							{
								label: t.dnsStatus,
								node: function ( row ) {
									return row.reason;
								}
							}
						],
						rows: skipped
					} )
				);
			}
		}
		function reset() {
			previewed = '';
			submitLabel( t.impPreview );
		}

		picker.addEventListener( 'change', function () {
			var file = picker.files && picker.files[ 0 ];
			var early;
			var reader;

			if ( ! file ) {
				return;
			}
			fileName.textContent = file.name;
			early = logic.zoneFileProblem( file, null );
			if ( early ) {
				say( t[ early ] );

				return;
			}
			reader = new window.FileReader();
			reader.onload = function () {
				var text = String( reader.result || '' );
				var problem = logic.zoneFileProblem( file, text );

				say( problem ? t[ problem ] : '' );
				if ( ! problem ) {
					area.input.value = text;
					reset();
				}
			};
			reader.readAsText( file );
			picker.value = '';
		} );
		area.input.addEventListener( 'input', reset );

		dialog = ui.modal( {
			title: t.importTitle,
			body: h( 'div', {}, [
				h( 'p', {}, [ t.importText ] ),
				h( 'p', {}, [
					picker,
					ui.button( {
						label: t.impChoose,
						tone: 'secondary',
						onClick: function () {
							picker.click();
						}
					} ),
					' ',
					fileName
				] ),
				area.node,
				err,
				out
			] ),
			submit: t.impPreview,
			cancel: t.cancel,
			returnFocus: opener,
			onSubmit: function ( close ) {
				var text = area.input.value;

				say( '' );
				if ( '' === text.trim() ) {
					say( t.importNeedText );

					return null;
				}
				if ( previewed === text ) {
					// What was previewed is what is added; the job writes it one record set at a time.
					close();

					return S.act( ctx, d, 'dns_import', null, {
						path: d.id + '/dns-import',
						body: { text: text, apply: true },
						start: t.impAdding,
						done: t.impDone,
						error: t.impFailed,
						jobWords: true,
						keep: true,
						after: function ( ok ) {
							if ( ok ) {
								onDone();
							}
						}
					} );
				}

				return S.call( ctx, d.id + '/dns-import', 'POST', { text: text, apply: false } ).then(
					function ( reply ) {
						if ( ! reply.ok || ! reply.data ) {
							say( S.problem( d, reply, t.impFailed ) );

							return;
						}
						previewed = text;
						show( reply.data );
						submitLabel( logic.importChanges( reply.data ) > 0 ? t.impAdd : t.impPreview );
						if ( 0 === logic.importChanges( reply.data ) ) {
							previewed = '';
						}
					},
					function () {
						say( t.dnsNetwork );
					}
				);
			}
		} );

		return dialog;
	}

	/* The review step of a transfer that copies the DNS: the customer says the records were checked (with a tick when no file was imported). */
	function reviewBlock( ctx, d, review ) {
		var t = d.t;
		var ack = review.imported ? null : ui.check( { label: t.ackNoZone } );
		var kids = [ h( 'p', {}, [ t.reviewText ] ), h( 'p', {}, [ t.reviewCopied ] ) ];

		if ( review.error ) {
			kids.push( h( 'p', {}, [ review.error ] ) );
		}
		if ( ack ) {
			kids.push( ack.node );
		}
		kids.push(
			h( 'p', {}, [
				ui.button( {
					label: t.checkedRecords,
					tone: 'primary',
					onClick: function () {
						return step( ctx, d, 'transfer-dns-confirm', { ack: !! ( ack && ack.input.checked ) }, t.saving, null ).then(
							function ( data ) {
								if ( data ) {
									ctx.reload().catch( function () {} );
								}
							}
						);
					}
				} )
			] )
		);

		return ui.section( t.reviewTitle, kids, null, null );
	}

	/* One call to a route of the domain that answers at once with a sentence (a check, a confirm): a toast says it is working and then what the
	 * server said. Resolves to the answer's data, or false when it was refused. */
	function step( ctx, d, route, body, busyWord, doneWord ) {
		var toast = ui.toast( busyWord, 'busy', d.t.ok );

		return S.call( ctx, d.id + '/' + route, 'POST', body || {} ).then(
			function ( reply ) {
				if ( ! reply.ok ) {
					toast.fail( S.problem( d, reply ) );

					return false;
				}
				toast.done( ( reply.data && reply.data.message ) || doneWord || d.t.done );

				return reply.data || {};
			},
			function () {
				toast.fail( d.t.failed );

				return false;
			}
		);
	}

	panes.dns = function ( p, d, live, ctx ) {
		var wrap = h( 'div' );
		var box;

		paragraphs( p.notes ).forEach( function ( node ) {
			wrap.appendChild( node );
		} );
		if ( p.review ) {
			wrap.appendChild( reviewBlock( ctx, d, p.review ) );
		}
		box = recordsBox( ctx, d, p, live );
		wrap.appendChild( ui.section( d.t.dnsRecords, box ) );
		if ( p.import ) {
			wrap.appendChild(
				ui.section( d.t.importTitle, [
					h( 'p', {}, [ d.t.importText ] ),
					h( 'p', {}, [
						ui.button( {
							label: d.t.importTitle,
							tone: 'secondary',
							onClick: function ( btn ) {
								importDialog(
									ctx,
									d,
									function () {
										box.reload();
									},
									btn
								);
							}
						} )
					] )
				] )
			);
		}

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

	/* The forms of a transfer in progress, under the notes the pane gave: a link to the records, Check now (the name servers), Check now at the
	 * registry. */
	function transferBlock( ctx, d, p, wrap ) {
		var t = d.t;

		logic.transferForms( p.transfer ).forEach( function ( what ) {
			if ( 'dnsLink' === what ) {
				wrap.appendChild(
					h( 'p', {}, [
						h( 'a', { href: ctx.routeUrl( 'domains/' + ctx.slug + '/dns' ), 'data-v2': true }, [ p.transfer.dns_tab ] )
					] )
				);
			} else if ( 'check' === what ) {
				wrap.appendChild(
					h( 'p', {}, [
						ui.button( {
							label: t.fixCheck,
							tone: 'secondary',
							onClick: function () {
								return step( ctx, d, 'transfer-dns-check', {}, t.checking, null ).then( function ( data ) {
									if ( data ) {
										ctx.reload().catch( function () {} );
									}
								} );
							}
						} )
					] )
				);
			} else if ( 'registry' === what ) {
				wrap.appendChild(
					h( 'p', {}, [
						ui.button( {
							label: t.fixCheck,
							tone: 'secondary',
							onClick: function () {
								return step( ctx, d, 'transfer-registry-check', {}, t.checking, null ).then( function ( data ) {
									if ( data && 'done' === data.status ) {
										ctx.reload().catch( function () {} );
									}
								} );
							}
						} )
					] )
				);
			}
		} );
	}

	/* Use Beltoft DNS: start (our zone is made and the records we can find are copied), say the records were checked, switch the name servers.
	 * Each step is one call to the classic dns-adopt route; the switch runs as a job that is followed. */
	function adoptBlock( ctx, d, a ) {
		var t = d.t;
		var kids = [];
		var ack = 'confirm' === a.step && ! a.imported ? ui.check( { label: t.ackNoZone } ) : null;

		function run( stepName, busyWord, extra ) {
			// The switch runs in the background: act() follows the job to the outcome it recorded and reads the page again.
			if ( 'switch' === stepName ) {
				return S.act( ctx, d, 'adopt_switch', null, {
					path: d.id + '/dns-adopt',
					body: { step: 'switch' },
					start: busyWord,
					done: t.done,
					jobWords: true
				} );
			}

			return step( ctx, d, 'dns-adopt', Object.assign( { step: stepName }, extra || {} ), busyWord, null ).then( function ( data ) {
				if ( data ) {
					return ctx.reload().catch( function () {} );
				}
			} );
		}

		kids.push( h( 'p', {}, [ t.adoptIntro ] ) );
		if ( 'start' === a.step ) {
			kids.push(
				h( 'p', {}, [
					ui.button( {
						label: t.adoptTitle,
						tone: 'primary',
						onClick: function () {
							return run( 'start', t.preparing );
						}
					} )
				] )
			);
		} else if ( 'confirm' === a.step ) {
			kids.push( h( 'p', {}, [ t.adoptReview ] ) );
			if ( a.error ) {
				kids.push( h( 'p', {}, [ a.error ] ) );
			}
			if ( ack ) {
				kids.push( ack.node );
			}
			kids.push(
				h( 'p', {}, [
					ui.button( {
						label: t.checkedRecords,
						tone: 'primary',
						onClick: function () {
							return run( 'confirm', t.saving, { ack: !! ( ack && ack.input.checked ) } );
						}
					} )
				] )
			);
		} else {
			kids.push( h( 'p', {}, [ t.adoptReady ] ) );
			kids.push(
				h( 'p', {}, [
					ui.button( {
						label: fill( t.adoptSwitch, a.brand ),
						tone: 'primary',
						onClick: function () {
							return run( 'switch', t.switching );
						}
					} )
				] )
			);
		}

		return ui.section( t.adoptTitle, kids );
	}

	panes.nameservers = function ( p, d, live, ctx ) {
		var t = d.t;
		var wrap = h( 'div' );
		var mode = logic.nsMode( p, live.can );
		var list = function ( hosts ) {
			return h(
				'ul',
				{ class: 'v2-list is-plain' },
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
		transferBlock( ctx, d, p, wrap );
		if ( p.adopt ) {
			wrap.appendChild( adoptBlock( ctx, d, p.adopt ) );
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
								tone: 'dnssec_enable' === mode.offer ? 'primary' : 'secondary',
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

	/* Starting a transfer in: the code goes to the shop's cart route (the one the domain search uses), which puts the transfer in the cart and
	 * answers with the checkout address; the customer pays there. The code is sent once and the field is cleared. */
	function transferInForm( ctx, d, inn, live ) {
		var t = d.t;
		var code = ui.field( { label: t.transferCode, name: 'auth_code', maxlength: 64, spellcheck: false } );

		return h( 'div', { 'data-v2-hold': '' }, [
			code.node,
			h( 'p', {}, [
				ui.button( {
					label: t.transferStart,
					tone: 'primary',
					onClick: function () {
						var value = code.input.value.trim();
						var toast;

						code.error( logic.codeProblem( value ) ? t.transferNeedCode : '' );
						if ( logic.codeProblem( value ) ) {
							return null;
						}
						toast = ui.toast( t.working, 'busy', t.ok );

						return window.beltoftApi
							.call( inn.cart, {
								method: 'POST',
								body: { domain: inn.domain, mode: 'transfer', auth_code: value },
								holder: ctx.holder,
								headers: { 'X-WC-Nonce': live.store_nonce || '' }
							} )
							.then(
								function ( reply ) {
									if ( reply.ok && reply.data && reply.data.checkout_url ) {
										code.input.value = '';
										ui.leave( reply.data.checkout_url );

										return;
									}
									toast.fail( S.problem( d, reply ) );
								},
								function () {
									toast.fail( t.failed );
								}
							);
					}
				} )
			] )
		] );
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
					transferInForm( ctx, d, p.in, live )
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
		var kids = logic
			.renewSentences( { manual: danger.manual, next: danger.next, expires: p.expires, expired: danger.expired } )
			.map( function ( s ) {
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
