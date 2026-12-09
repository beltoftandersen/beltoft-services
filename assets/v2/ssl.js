/* The SSL certificates area of the v2 dashboard: the list, and one certificate's page (what it is, what validation waits for with the records
 * to copy, the files to download, the private key taken once, reissue, a new validation method, the certificate authority's page and
 * cancelling). Drawn only with the components of ui.js; every action goes to the classic route through S.act() or S.call() of servers.js.
 *
 * Data: the page's static part (name, words, note; cached per customer) and its live part (the facts with the status, validation, downloads,
 * offered actions). The private key is never in either: it is asked for by its route with the emailed code and saved as a file by the browser.
 * ctx comes from app.js.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var S = window.bsV2Servers;
	var logic = window.bsV2SslLogic;
	var h = ui.h;
	var fill = S.fill;
	/* The password of a .p12 file we made for the customer: kept in memory only, for this certificate, until Done. */
	var made = { id: 0, password: '' };

	// -- the list -------------------------------------------------------------------------------------------------

	function renderList( body, ctx ) {
		var rows = body.data.rows;
		var live = ( body.live && body.live.rows ) || {};
		var wrap = h( 'div', { class: 'v2-page' } );
		var shell = ctx.shell;

		wrap.appendChild(
			ui.pageHeader( {
				title: shell.ssl,
				actions: ( rows.length ? body.data.buttons || [] : [] ).map( function ( b, i, all ) {
					return ui.button( { label: b.label, tone: all.length - 1 === i ? 'primary' : 'secondary', href: b.url } );
				} )
			} )
		);

		if ( ! rows.length ) {
			wrap.appendChild( ui.emptyOffer( shell.ssl_none, ( body.data.buttons || [] )[ 0 ], ctx ) );

			return wrap;
		}

		wrap.appendChild(
			ui.table( {
				label: shell.ssl,
				cls: 'v2-table--servers',
				columns: [
					{
						label: shell.ssl_name,
						width: 'wide',
						node: function ( row ) {
							var l = live[ row.id ] || {};

							return h( 'span', { class: 'v2-cell-name' }, [
								h( 'a', { href: row.route ? ctx.routeUrl( row.route ) : row.url, 'data-v2': row.route ? true : null }, [
									row.name
								] ),
								l.details ? h( 'span', { class: 'v2-muted' }, [ l.details ] ) : null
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
						label: shell.ssl_valid,
						node: function ( row ) {
							return h( 'span', { class: 'v2-muted' }, [ ( live[ row.id ] || {} ).valid || '' ] );
						}
					}
				],
				rows: rows
			} )
		);

		return wrap;
	}

	// -- one certificate ------------------------------------------------------------------------------------------

	function header( body, ctx ) {
		var d = body.data;
		var head = ( body.live && body.live.head ) || {};
		var st = logic.headStatus( head );
		var wrap = h( 'div', { class: 'v2-server-head' }, [
			ui.pageHeader( {
				back: { href: ctx.routeUrl( 'ssl' ), label: ctx.shell.ssl_back, v2: true },
				title: d.name,
				status: ui.status( st.tone, st.text ),
				meta: [ d.label ]
			} )
		] );

		if ( head.group && 'ready' !== head.group && head.message ) {
			wrap.appendChild( ui.notice( 'failed' === head.group ? 'error' : 'info', head.message ) );
		}
		if ( head.progress && ( head.progress.text || head.progress.steps.length ) ) {
			wrap.appendChild( S.progress( head.progress ) );
		}

		return wrap;
	}

	/* A file the browser saves: the text as a Blob, named for the certificate. Nothing is kept. */
	function save( parts, type, name ) {
		var link = document.createElement( 'a' );

		link.href = window.URL.createObjectURL( new window.Blob( parts, { type: type } ) );
		link.download = name;
		document.body.appendChild( link );
		link.click();
		document.body.removeChild( link );
		window.setTimeout( function () {
			window.URL.revokeObjectURL( link.href );
		}, 1000 );
	}

	/* The bytes of a base64 text, for the .p12 file. */
	function bytes( base64 ) {
		var raw = window.atob( base64 );
		var array = new window.Uint8Array( raw.length );
		var i;

		for ( i = 0; i < raw.length; i++ ) {
			array[ i ] = raw.charCodeAt( i );
		}

		return array;
	}

	/* One of the public parts of the certificate (certificate with chain, certificate only, chain only): read by the route, saved by the page. */
	function download( ctx, d, part ) {
		var t = d.t;
		var toast = ui.toast( t.sslWorking, 'busy', t.ok );

		return S.call( ctx, d.id + '/' + logic.partPath( part.part ), 'GET' ).then(
			function ( reply ) {
				if ( ! reply.ok || ! reply.data || ! reply.data.pem ) {
					toast.fail( S.problem( d, reply ) );

					return;
				}
				save( [ reply.data.pem ], 'application/x-pem-file', logic.fileName( d.name, '-' + part.part + '.pem' ) );
				toast.close();
			},
			function () {
				toast.fail( t.failed );
			}
		);
	}

	/* The private key (or the S/MIME .p12 file): once, with the code we email. The key is saved as a file and goes out of memory at once; it
	 * is in no pane and no stored copy. The page is read again afterwards: the offer is gone. */
	function takeKey( ctx, d, kind, password ) {
		var t = d.t;
		var p12 = 'p12' === kind;
		var toast = ui.toast( t.sslWorking, 'busy', t.ok );

		return window.beltoftApi.stepUp( 'ssl_key', { holder: ctx.holder } ).then( function ( code ) {
			if ( ! code ) {
				toast.close();

				return undefined;
			}

			return S.call(
				ctx,
				d.id + '/' + ( p12 ? 'ssl-pkcs12' : 'ssl-key' ),
				'POST',
				p12 ? { password: password, step_code: code } : { step_code: code }
			).then(
				function ( reply ) {
					var a = logic.keyAnswer( reply, p12 ? 'pkcs12' : 'key' );

					if ( a.gone ) {
						toast.fail( t.sslKeyTaken );

						return ctx.reload();
					}
					if ( ! a.ok ) {
						toast.fail( a.message || S.problem( d, reply ) );

						return undefined;
					}
					if ( p12 ) {
						save( [ bytes( a.value ) ], 'application/x-pkcs12', logic.fileName( d.name, '.p12' ) );
						made = { id: d.id, password: a.password };
						toast.done( a.password ? t.sslP12Once : t.sslP12Saved );
					} else {
						save( [ a.value ], 'application/x-pem-file', logic.fileName( d.name, '.key' ) );
						toast.done( t.sslKeyOnce );
					}

					return ctx.reload();
				},
				function () {
					toast.fail( t.failed );
				}
			);
		} );
	}

	/* The password of the .p12 file, chosen or empty (then we make one): a dialog, then the route with the code. */
	function p12Dialog( ctx, d, opener ) {
		var t = d.t;
		var pw = ui.field( { type: 'password', label: t.sslP12Password, name: 'password', maxlength: 128 } );

		pw.input.setAttribute( 'autocomplete', 'new-password' );
		ui.modal( {
			title: t.sslTakeP12,
			body: h( 'div', {}, [ h( 'p', { class: 'v2-muted' }, [ t.sslKeyText ] ), pw.node ] ),
			submit: t.sslTakeP12,
			cancel: t.cancel,
			returnFocus: opener,
			onSubmit: function ( close ) {
				var typed = pw.input.value;

				pw.input.value = '';
				close();

				return takeKey( ctx, d, 'p12', typed );
			}
		} );
	}

	/* The password made for the .p12 file: on screen until the customer says Done. */
	function madeBox( ctx, d ) {
		var t = d.t;

		return h( 'div', { class: 'v2-reveal', 'data-v2-hold': '' }, [
			h( 'p', {}, [ t.sslP12Once ] ),
			ui.copyable( made.password, t ),
			h( 'p', {}, [
				ui.button( {
					label: t.done,
					tone: 'secondary',
					onClick: function () {
						made = { id: 0, password: '' };

						return ctx.reload();
					}
				} )
			] )
		] );
	}

	/* The certificate authority's page for this order: the window opens first (a blocked pop-up would lose the link), then the route answers. */
	function openPanel( ctx, d ) {
		var t = d.t;
		var tab = window.open( '', '_blank' );
		var toast = ui.toast( t.sslWorking, 'busy', t.ok );

		if ( tab ) {
			tab.opener = null;
		}

		return S.call( ctx, d.id + '/ssl-panel', 'POST' ).then(
			function ( reply ) {
				if ( ! reply.ok || ! reply.data || ! reply.data.url ) {
					if ( tab ) {
						tab.close();
					}
					toast.fail( S.problem( d, reply ) );

					return;
				}
				ui.leave( reply.data.url, tab );
				toast.close();
			},
			function () {
				if ( tab ) {
					tab.close();
				}
				toast.fail( t.failed );
			}
		);
	}

	/* The records the certificate authority looks for, as the shared guide's data gives them. */
	function recordRows( list, t ) {
		return list.map( function ( r ) {
			return {
				tag: r.type,
				text: [ r.purpose ].concat( r.notes ).join( ' ' ),
				state: 'none' === r.kind ? null : ui.status( logic.recordTone( r.kind ), r.state ),
				fields: [
					{ label: t.sslDnsName, value: r.label },
					{ label: t.sslDnsValue, value: r.value }
				]
			};
		} );
	}

	/* One guide: what it is for, the steps with the records under the one that makes them, the notes. A finished one is one line. */
	function guideBlock( g, t ) {
		var kids = [];
		var list = ui.records( recordRows( g.records, t ), { copy: t.copy, copied: t.copied, label: g.title } );

		if ( 'done' === logic.guideMode( g ) ) {
			kids.push( ui.notice( 'ok', g.done_text ) );
		} else {
			kids.push( h( 'p', { class: 'v2-muted' }, [ fill( t.sslFound, g.found, g.total ) ] ) );
			if ( g.why ) {
				kids.push( h( 'p', {}, [ g.why ] ) );
			}
			kids.push(
				h(
					'ol',
					{ class: 'v2-steps' },
					g.steps.map( function ( line, i ) {
						return h( 'li', {}, [ line ].concat( 1 === i ? [ list ] : [] ) );
					} )
				)
			);
		}
		g.notes.concat( g.hints ).forEach( function ( line ) {
			kids.push( S.lines( line ) );
		} );

		return ui.group( g.title, kids );
	}

	function validation( v, t ) {
		var kids = v.intro.map( function ( line ) {
			return h( 'p', {}, [ line ] );
		} );

		v.guides.forEach( function ( g ) {
			kids.push( guideBlock( g, t ) );
		} );
		if ( v.files.length ) {
			kids.push( h( 'p', {}, [ v.files_intro ] ) );
			kids.push(
				ui.records(
					v.files.map( function ( f ) {
						return {
							tag: 'HTTP',
							text: v.multi && f.domain ? f.domain : '',
							fields: [
								{ label: t.sslAddress, value: f.name },
								{ label: t.sslContent, value: f.value }
							]
						};
					} ),
					{ copy: t.copy, copied: t.copied, label: t.sslValidation }
				)
			);
			kids.push( S.lines( v.files_note ) );
		}

		return ui.section( t.sslValidation, kids );
	}

	function downloads( ctx, d, dl ) {
		var t = d.t;
		var kids = [
			h(
				'p',
				{ class: 'v2-actions' },
				dl.parts.map( function ( part ) {
					return ui.button( {
						label: part.label,
						tone: 'secondary',
						onClick: function () {
							return download( ctx, d, part );
						}
					} );
				} )
			),
			h( 'p', { class: 'v2-muted' }, [ t.sslPull ] ),
			h( 'p', {}, [ ui.copyable( dl.pull, t ) ] )
		];

		if ( 'key' === dl.key ) {
			kids.push(
				h( 'p', {}, [
					ui.button( {
						label: t.sslTakeKey,
						tone: 'secondary',
						onClick: function () {
							return takeKey( ctx, d, 'key', '' );
						}
					} )
				] ),
				S.lines( t.sslKeyText )
			);
		} else if ( 'p12' === dl.key ) {
			kids.push(
				h( 'p', {}, [
					ui.button( {
						label: t.sslTakeP12,
						tone: 'secondary',
						onClick: function ( btn ) {
							p12Dialog( ctx, d, btn );
						}
					} )
				] ),
				S.lines( t.sslKeyText )
			);
		} else if ( 'gone' === dl.key ) {
			kids.push( S.lines( t.sslKeyGone ) );
		}
		if ( made.id === d.id && made.password ) {
			kids.push( madeBox( ctx, d ) );
		}

		return ui.section( t.sslYours, kids );
	}

	/* Reissue: the request (CSR) typed or pasted, or empty and we make a new key. */
	function reissueDialog( ctx, d, label, opener ) {
		var t = d.t;
		var csr = ui.field( { kind: 'textarea', label: t.sslCsr, name: 'csr', rows: 6, spellcheck: false } );

		ui.modal( {
			title: label,
			body: csr.node,
			submit: label,
			cancel: t.cancel,
			returnFocus: opener,
			onSubmit: function ( close ) {
				return S.act( ctx, d, 'ssl_reissue', { csr: csr.input.value }, { start: t.working, close: close, jobWords: true } );
			}
		} );
	}

	/* A new validation method: the name when there are several, the method, and the approval address for the email method. */
	function changeDialog( ctx, d, change, opener ) {
		var t = d.t;
		var name = change.multi
			? ui.field( {
					kind: 'select',
					label: t.sslName,
					name: 'name',
					options: change.names.map( function ( n ) {
						return { value: n, label: n };
					} )
			  } )
			: null;
		var methods = Object.keys( change.methods );
		var method = ui.field( {
			kind: 'select',
			label: t.sslMethod,
			name: 'method',
			value: methods[ 0 ],
			options: methods.map( function ( m ) {
				return { value: m, label: change.methods[ m ] };
			} )
		} );
		var prefixes = Object.keys( change.approvers );
		var approver = prefixes.length
			? ui.field( {
					kind: 'select',
					label: t.sslApprover,
					name: 'approver',
					options: prefixes.map( function ( p ) {
						return { value: p, label: change.approvers[ p ] };
					} )
			  } )
			: null;

		function sync() {
			var show = logic.changeControls( change, method.input.value );

			if ( approver ) {
				approver.node.hidden = ! show.approver;
			}
		}

		method.input.addEventListener( 'change', sync );
		sync();

		ui.modal( {
			title: change.label,
			body: h( 'div', {}, [ name ? name.node : null, method.node, approver ? approver.node : null ] ),
			submit: change.label,
			cancel: t.cancel,
			returnFocus: opener,
			onSubmit: function ( close ) {
				var args = logic.changeArgs(
					change,
					method.input.value,
					name ? name.input.value : '',
					approver ? approver.input.value : ''
				);

				return S.act( ctx, d, 'ssl_change_validation', args, { start: t.working, close: close, jobWords: true } );
			}
		} );
	}

	function manage( ctx, d, m ) {
		var t = d.t;
		var buttons = [];
		var kids = [];

		if ( m.reissue ) {
			buttons.push(
				ui.button( {
					label: m.reissue,
					tone: 'secondary',
					onClick: function ( btn ) {
						reissueDialog( ctx, d, m.reissue, btn );
					}
				} )
			);
		}
		if ( m.change ) {
			buttons.push(
				ui.button( {
					label: m.change.label,
					tone: 'primary',
					onClick: function ( btn ) {
						changeDialog( ctx, d, m.change, btn );
					}
				} )
			);
		}
		if ( m.resend ) {
			buttons.push(
				ui.button( {
					label: m.resend,
					tone: 'secondary',
					onClick: function () {
						return S.act( ctx, d, 'ssl_resend_email', {}, { start: t.working, jobWords: true } );
					}
				} )
			);
		}
		if ( m.panel ) {
			buttons.push(
				ui.button( {
					label: t.sslPanel,
					tone: 'secondary',
					onClick: function () {
						return openPanel( ctx, d );
					}
				} )
			);
		}
		if ( buttons.length ) {
			kids.push( h( 'p', { class: 'v2-actions' }, buttons ) );
		}
		if ( m.cancel ) {
			kids.push(
				h( 'p', {}, [
					ui.dangerButton( {
						label: m.cancel.label,
						tone: 'danger',
						confirmTone: 'danger',
						confirmLabel: m.cancel.label,
						text: m.cancel.text,
						phrase: m.cancel.phrase,
						t: t,
						onConfirm: function ( word ) {
							return S.act( ctx, d, 'ssl_cancel', { confirm: String( word ).trim() }, { start: t.working, jobWords: true } );
						}
					} )
				] )
			);
		}

		return ui.section( t.sslManage, kids );
	}

	function renderPage( body, ctx ) {
		var d = body.data;
		var live = body.live || {};
		var wrap = h( 'div', { class: 'v2-page v2-server' } );
		var pane = h( 'div', { class: 'v2-pane' } );

		// A password made for another certificate is not this one's: it goes when a different certificate is opened.
		if ( made.id && made.id !== d.id ) {
			made = { id: 0, password: '' };
		}

		wrap.appendChild( header( body, ctx ) );
		pane.appendChild( ui.section( d.t.sslCertificate, [ ui.facts( live.facts || [], d.t ) ] ) );
		if ( live.validation ) {
			pane.appendChild( validation( live.validation, d.t ) );
			pane.lastChild.classList.add( 'is-panel' );
		}
		if ( live.downloads ) {
			pane.appendChild( downloads( ctx, d, live.downloads ) );
		}
		// As in the classic page, the note comes after the pull address and the key (it speaks of the address above) and before the buttons.
		if ( d.note ) {
			pane.appendChild( h( 'p', { class: 'v2-muted' }, [ d.note ] ) );
		}
		if ( live.manage ) {
			pane.appendChild( manage( ctx, d, live.manage ) );
		}

		// While a change runs on the certificate no other can start (the route would refuse it): the buttons say so.
		if ( live.head && live.head.progress && 'failed' !== live.head.progress.phase ) {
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

	/* The page while it is read: the list with its heading and columns, a certificate with the back link and its name from the list. */
	function frame( route, ctx, known, on ) {
		var parts = route.split( '/' );
		var shell = ctx.shell;
		var row = logic.rowOf( on, parts.slice( 0, 2 ).join( '/' ) );

		function cell( size ) {
			return function () {
				return ui.bar( size );
			};
		}

		if ( parts.length < 2 ) {
			return ui.frame( {
				title: shell.ssl,
				body: ui.table( {
					label: shell.ssl,
					cls: 'v2-table--servers',
					columns: [
						{ label: shell.ssl_name, width: 'wide', node: cell( 'long' ) },
						{ label: shell.state, node: cell( 'short' ) },
						{ label: shell.ssl_valid, node: cell( 'mid' ) }
					],
					rows: [ {}, {}, {} ]
				} )
			} );
		}

		return ui.frame( {
			back: { href: ctx.routeUrl( 'ssl' ), label: shell.ssl_back, v2: true },
			title: row ? row.name : '',
			sections: [ null, null ]
		} );
	}

	ui.view( {
		segment: 'ssl',
		names: [ 'ssl_list', 'ssl_page' ],
		// ssl/<slug>/<more> reads ssl/<slug>: the page is one answer.
		dataRoute: logic.dataRoute,
		title: function ( body, words ) {
			return 'ssl_page' === body.name ? body.data.name : words.ssl;
		},
		render: function ( body, ctx ) {
			return 'ssl_page' === body.name ? renderPage( body, ctx ) : renderList( body, ctx );
		},
		wait: function ( body ) {
			return logic.wait( body );
		},
		frame: frame
	} );
} )();
