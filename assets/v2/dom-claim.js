/* The page that adds a domain for DNS hosting (domains/add), the dashboard's version of the classic add page. The customer names a domain,
 * adds one TXT record to prove it is theirs, brings the records of the old DNS provider, and goes on to the checkout. Every step is a call to the
 * classic dns-claims routes (the same ones the classic script uses); the claims it shows are the routes' own answers, nothing is built here.
 * Drawn only with the components of ui.js; decisions are in dom-logic.js.
 */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var D = window.bsV2Dom;
	var logic = window.bsV2DomLogic;
	var h = ui.h;

	function renderAdd( body, ctx ) {
		var d = body.data;
		var t = d.t;
		var wrap = h( 'div', { class: 'v2-page' } );
		var list = h( 'div' );
		var claims = [];
		var local = {};
		var timers = {};

		wrap.appendChild(
			ui.pageHeader( {
				back: { href: ctx.routeUrl( 'domains' ), label: d.back, v2: true },
				title: t.claimTitle
			} )
		);

		// -- the routes ---------------------------------------------------------------------------------------------

		/* One call; a refusal carries the server's own words. Resolves to the answer's data. */
		function request( method, path, payload ) {
			// The language of the page, so the dates and words of the answer are those of the page.
			var target = d.claims + path;
			target +=
				( target.indexOf( '?' ) < 0 ? '?' : '&' ) +
				'lang=' +
				encodeURIComponent( document.documentElement.getAttribute( 'lang' ) || '' );

			return window.beltoftApi
				.call( target, { method: method, body: payload || undefined, holder: ctx.holder } )
				.then( function ( reply ) {
					var error;

					if ( ! reply.ok ) {
						error = new Error(
							reply.data && reply.data.message ? reply.data.message : 403 === reply.status ? t.expired : t.failed
						);
						error.data = reply.data;
						throw error;
					}

					return reply.data;
				} );
		}

		/* A request that runs from a button: a toast says what goes on and what came of it; a failure stays until it is closed. */
		function run( work, busyWord, doneWord ) {
			var toast = ui.toast( busyWord || t.working, 'busy', t.ok );

			return work().then(
				function ( value ) {
					if ( false === doneWord ) {
						toast.close();
					} else {
						toast.done( doneWord || t.done );
					}

					return value;
				},
				function ( error ) {
					toast.fail( error && error.message ? error.message : t.failed );
					error.handled = true;
					throw error;
				}
			);
		}

		function state( id ) {
			if ( ! local[ id ] ) {
				local[ id ] = { off: {}, zone: '', scanning: false, polls: 0, gave_up: false, waiting: false };
			}

			return local[ id ];
		}

		function find( id ) {
			return claims.filter( function ( c ) {
				return c.id === id;
			} )[ 0 ];
		}

		function replace( view ) {
			var known = find( view.id );

			if ( known ) {
				claims[ claims.indexOf( known ) ] = view;
			} else {
				claims.unshift( view );
			}
			draw( view.id );
		}

		function drop( id ) {
			var known = find( id );
			var block = list.querySelector( '[data-claim="' + id + '"]' );

			window.clearTimeout( timers[ id ] );
			if ( known ) {
				claims.splice( claims.indexOf( known ), 1 );
			}
			if ( block ) {
				block.parentNode.removeChild( block );
			}
		}

		/* Reads one claim again every few seconds, a limited number of times, until until( claim ) says it is over. */
		function poll( id, until ) {
			var s = state( id );

			window.clearTimeout( timers[ id ] );
			if ( s.polls >= d.attempts || ! wrap.isConnected ) {
				s.gave_up = true;
				s.scanning = false;
				draw( id );

				return;
			}
			timers[ id ] = window.setTimeout( function () {
				s.polls++;
				request( 'GET', '/' + id ).then(
					function ( claim ) {
						var known = find( id );

						if ( ! known ) {
							return;
						}
						if ( ! logic.claimValid( claim ) ) {
							poll( id, until );

							return;
						}
						claims[ claims.indexOf( known ) ] = claim;
						if ( until( claim ) ) {
							s.scanning = false;
							s.polls = 0;
							draw( id );
						} else {
							poll( id, until );
						}
					},
					function ( error ) {
						if ( 404 === ( error.data && error.data.data && error.data.data.status ) ) {
							drop( id );

							return;
						}
						poll( id, until );
					}
				);
			}, d.interval );
		}

		// -- the blocks of a claim ----------------------------------------------------------------------------------

		function cancelButton( claim ) {
			return ui.button( {
				label: t.claimCancel,
				tone: 'secondary',
				onClick: function () {
					return run(
						function () {
							return request( 'DELETE', '/' + claim.id );
						},
						t.working,
						t.claimCancelled
					).then(
						function () {
							drop( claim.id );
						},
						function () {}
					);
				}
			} );
		}

		/* What the last check found on each name server, so a failed check says what was found where. */
		function lastCheck( claim ) {
			var servers = claim.servers || {};
			var names = Object.keys( servers );
			var parts;

			if ( ! claim.checked_at || ! names.length ) {
				return null;
			}
			parts = [
				h( 'p', {}, [ claim.message ] ),
				h( 'p', { class: 'v2-muted' }, [ t.claimLookedFor.replace( '%s', claim.txt_name || '' ) ] ),
				h(
					'ul',
					{ class: 'v2-list' },
					names.map( function ( name ) {
						return h( 'li', {}, [
							name +
								': ' +
								( t[ 'claimServerStates' + servers[ name ].charAt( 0 ).toUpperCase() + servers[ name ].slice( 1 ) ] ||
									servers[ name ] )
						] );
					} )
				)
			];
			if ( claim.checked_label ) {
				parts.push( h( 'p', { class: 'v2-muted' }, [ t.claimCheckedAt.replace( '%s', claim.checked_label ) ] ) );
			}

			return ui.notice( 'info', parts );
		}

		function pendingBlock( claim, block ) {
			var s = state( claim.id );
			var full = claim.txt_name || '';
			var host = logic.claimHost( claim );
			var result = lastCheck( claim );
			var until = claim.expires_label ? claim.expires_label : '';

			if ( result ) {
				block.appendChild( result );
			}
			block.appendChild( h( 'p', {}, [ t.claimAddRecord ] ) );
			block.appendChild(
				ui.records(
					[
						{
							tag: 'TXT',
							fields: [
								{ label: t.claimName, value: host },
								{ label: t.claimValue, value: claim.txt_value || '' }
							]
						}
					],
					{ copy: t.copy, copied: t.copied, label: t.claimAddRecord }
				)
			);
			if ( host !== full ) {
				block.appendChild( h( 'p', { class: 'v2-muted' }, [ t.claimFullName.replace( '%s', full ) ] ) );
			}
			if ( until ) {
				block.appendChild( h( 'p', { class: 'v2-muted' }, [ t.claimValidUntil.replace( '%s', until ) ] ) );
			}
			block.appendChild(
				h( 'p', { class: 'v2-actions' }, [
					ui.button( {
						label: t.claimCheckNow,
						tone: 'primary',
						onClick: function () {
							return run(
								function () {
									return request( 'POST', '/' + claim.id + '/check' );
								},
								t.claimChecking,
								false
							).then(
								function ( view ) {
									s.polls = 0;
									s.gave_up = false;
									replace( view );
								},
								function () {}
							);
						}
					} ),
					cancelButton( claim )
				] )
			);
		}

		function checkingBlock( claim, block ) {
			var s = state( claim.id );

			if ( s.gave_up ) {
				block.appendChild( h( 'p', {}, [ t.claimStillChecking ] ) );
			} else {
				block.appendChild(
					h( 'div', { role: 'status' }, [ ui.loadingRows( 1 ), h( 'p', { class: 'v2-muted' }, [ t.claimChecking ] ) ] )
				);
				if ( ! s.waiting ) {
					s.waiting = true;
					poll( claim.id, function ( next ) {
						if ( 'checking' === next.status ) {
							return false;
						}
						if ( 'verified' === next.status ) {
							ui.toast( t.claimVerified, 'ok', t.ok );
						} else if ( 'pending' === next.status && next.checked_at ) {
							ui.toast( next.message || t.claimNotFound, 'error', t.ok );
						}

						return true;
					} );
				}
			}
			block.appendChild( h( 'p', { class: 'v2-actions' }, [ cancelButton( claim ) ] ) );
		}

		/* The dialog for a pasted or chosen zone file: only its text goes to the zone-file route, which checks size and lines again. */
		function zoneDialog( claim, opener ) {
			var s = state( claim.id );
			var area = ui.field( { kind: 'textarea', label: t.claimZoneLabel, rows: 6, spellcheck: false, value: s.zone } );
			var picker = h( 'input', { type: 'file', accept: '.txt,.zone,.bind,.db,.dns,text/plain', hidden: true } );
			var err = h( 'p', { class: 'v2-field__error', role: 'alert', hidden: true } );

			function say( text ) {
				err.textContent = text;
				err.hidden = ! text;
			}

			picker.addEventListener( 'change', function () {
				var file = picker.files && picker.files[ 0 ];
				var early = file ? logic.zoneFileProblem( file, null ) : '';
				var reader;

				if ( ! file ) {
					return;
				}
				if ( early ) {
					say( 'zoneTooLarge' === early ? t.claimFileTooLarge : t.claimFileType );

					return;
				}
				reader = new window.FileReader();
				reader.onload = function () {
					var text = String( reader.result || '' );

					if ( logic.zoneFileProblem( file, text ) ) {
						say( t.claimFileBinary );

						return;
					}
					say( '' );
					area.input.value = text;
				};
				reader.onerror = function () {
					say( t.claimFileUnread );
				};
				reader.readAsText( file );
				picker.value = '';
			} );

			return ui.modal( {
				title: t.claimReadZone,
				body: h( 'div', {}, [
					h( 'p', { class: 'v2-muted' }, [ t.claimDropHint ] ),
					h( 'p', {}, [
						picker,
						ui.button( {
							label: t.claimChooseFile,
							tone: 'secondary',
							onClick: function () {
								picker.click();
							}
						} )
					] ),
					area.node,
					err
				] ),
				submit: t.claimReadZone,
				cancel: t.cancel,
				returnFocus: opener,
				onSubmit: function ( close ) {
					s.zone = area.input.value;
					say( '' );

					return request( 'POST', '/' + claim.id + '/zone-file', { text: s.zone } ).then(
						function ( view ) {
							close();
							replace( view );
						},
						function ( error ) {
							say( error.message );
						}
					);
				}
			} );
		}

		function recordsTable( claim, rows ) {
			var s = state( claim.id );

			return ui.table( {
				label: t.claimBring,
				columns: [
					{
						sr: '',
						node: function ( item ) {
							return ui.control( {
								kind: 'checkbox',
								label: item.row.name + ' ' + item.row.type,
								value: ! s.off[ item.key ],
								onChange: function ( on ) {
									s.off[ item.key ] = ! on;
								}
							} );
						}
					},
					{
						label: t.claimName,
						node: function ( item ) {
							return item.row.name;
						}
					},
					{
						label: t.claimType,
						node: function ( item ) {
							return h( 'code', { class: 'v2-records__tag' }, [ item.row.type ] );
						}
					},
					{
						label: t.claimValue,
						node: function ( item ) {
							return h( 'code', {}, [ logic.claimValue( item.row ) ] );
						}
					},
					{
						label: t.claimTtl,
						node: function ( item ) {
							return String( undefined === item.row.ttl ? '' : item.row.ttl );
						}
					}
				],
				rows: rows
			} );
		}

		function verifiedBlock( claim, block ) {
			var s = state( claim.id );
			var rows = logic.claimRows( claim );
			var skipped = ( claim.zone_file && claim.zone_file.skipped ) || [];
			var ready = null !== claim.scan || ( claim.zone_file && claim.zone_file.records );
			var sectionKids = [];

			block.appendChild( h( 'p', {}, [ claim.message ] ) );
			block.appendChild( h( 'h4', {}, [ t.claimBring ] ) );
			if ( s.scanning && ! s.gave_up ) {
				block.appendChild(
					h( 'div', { role: 'status' }, [ ui.loadingRows( 1 ), h( 'p', { class: 'v2-muted' }, [ t.claimScanning ] ) ] )
				);
			} else {
				sectionKids.push(
					ui.button( {
						label: t.claimFindRecords,
						tone: 'secondary',
						onClick: function () {
							s.polls = 0;
							s.gave_up = false;

							return run(
								function () {
									return request( 'POST', '/' + claim.id + '/scan' );
								},
								t.claimScanning,
								false
							).then(
								function ( view ) {
									s.scanning = null === view.scan;
									claims[ claims.indexOf( find( claim.id ) ) ] = view;
									draw( claim.id );
									if ( s.scanning ) {
										poll( claim.id, function ( next ) {
											return null !== next.scan;
										} );
									}
								},
								function () {
									draw( claim.id );
								}
							);
						}
					} )
				);
			}
			sectionKids.push(
				ui.button( {
					label: t.claimReadZone,
					tone: 'secondary',
					onClick: function ( btn ) {
						zoneDialog( claim, btn );
					}
				} )
			);
			block.appendChild( h( 'p', { class: 'v2-actions' }, sectionKids ) );
			if ( s.gave_up ) {
				block.appendChild( h( 'p', {}, [ t.claimStillChecking ] ) );
			}
			if ( ready ) {
				block.appendChild( rows.length ? recordsTable( claim, rows ) : ui.empty( t.claimNoRecords ) );
			}
			if ( skipped.length ) {
				block.appendChild( h( 'h4', {}, [ t.claimNotImported ] ) );
				block.appendChild(
					h(
						'ul',
						{ class: 'v2-list' },
						skipped.map( function ( line ) {
							return h( 'li', {}, [ t.claimLine.replace( '%d', line.line ) + ': ' + line.text + ' (' + line.reason + ')' ] );
						} )
					)
				);
			}
			if ( true === claim.ds_present ) {
				block.appendChild( ui.notice( 'warn', t.claimDnssec ) );
			}
			block.appendChild(
				h( 'p', { class: 'v2-actions' }, [
					ui.button( {
						label: t.claimSaveRecords,
						tone: 'secondary',
						disabled: ! rows.length,
						onClick: function () {
							var chosen = logic.chosenRows( rows, s.off ).map( function ( item ) {
								return item.row;
							} );

							return run(
								function () {
									return request( 'POST', '/' + claim.id + '/records', { records: chosen } );
								},
								t.claimSaveRecords,
								t.claimSaved.replace( '%d', chosen.length )
							).then(
								function ( view ) {
									claims[ claims.indexOf( find( claim.id ) ) ] = view;
									draw( claim.id );
								},
								function () {
									draw( claim.id );
								}
							);
						}
					} ),
					ui.button( {
						label: t.claimCheckout,
						tone: 'primary',
						onClick: function () {
							// The rows ticked now are what goes into the order: they are saved first unless they are the saved ones.
							return run(
								function () {
									var changed = rows.length ? logic.unsavedRows( rows, s.off, find( claim.id ) || claim ) : null;
									var first =
										null === changed
											? Promise.resolve( null )
											: request( 'POST', '/' + claim.id + '/records', { records: changed } );

									return first.then( function ( view ) {
										if ( logic.claimValid( view ) && find( claim.id ) ) {
											claims[ claims.indexOf( find( claim.id ) ) ] = view;
										}

										return request( 'POST', '/' + claim.id + '/checkout' );
									} );
								},
								t.claimCheckout,
								false
							).then(
								function ( answer ) {
									if ( answer && answer.checkout_url ) {
										ui.leave( answer.checkout_url );
									} else {
										ui.toast( t.failed, 'error', t.ok );
										draw( claim.id );
									}
								},
								function () {
									draw( claim.id );
								}
							);
						}
					} ),
					cancelButton( claim )
				] )
			);
		}

		function draw( id ) {
			var claim = find( id );
			var block = list.querySelector( '[data-claim="' + id + '"]' );
			var s = state( id );
			var fresh = ! block;
			var step;

			if ( ! claim ) {
				return;
			}
			if ( logic.claimFinished( claim ) ) {
				drop( id );

				return;
			}
			block = h( 'section', { class: 'v2-section', 'data-claim': id, 'data-status': claim.status }, [
				h( 'h3', { class: 'v2-section__title' }, [ claim.domain_display || claim.domain ] )
			] );
			if ( 'checking' !== claim.status ) {
				s.waiting = false;
			}
			step = logic.claimStep( claim );
			if ( 'pending' === step ) {
				pendingBlock( claim, block );
			} else if ( 'checking' === step ) {
				checkingBlock( claim, block );
			} else if ( 'verified' === step ) {
				verifiedBlock( claim, block );
			} else if ( 'support' === step ) {
				block.appendChild( h( 'p', {}, [ t.claimSupport ] ) );
				block.appendChild( h( 'p', { class: 'v2-actions' }, [ cancelButton( claim ) ] ) );
			}
			if ( fresh ) {
				list.insertBefore( block, list.children[ claims.indexOf( claim ) ] || null );
			} else {
				list.replaceChild( block, list.querySelector( '[data-claim="' + id + '"]' ) );
			}
		}

		// -- the form that names a domain ---------------------------------------------------------------------------

		var domain = ui.field( { label: t.claimDomainLabel, name: 'domain', placeholder: t.claimPlaceholder, spellcheck: false } );

		wrap.appendChild(
			ui.section( null, [
				h( 'p', {}, [ t.claimIntro ] ),
				domain.node,
				h( 'p', {}, [
					ui.button( {
						label: t.claimAddDomain,
						tone: 'primary',
						onClick: function () {
							var value = domain.input.value.trim();

							domain.error( '' );
							if ( '' === value ) {
								domain.error( t.claimEmpty );

								return null;
							}

							return run(
								function () {
									return request( 'POST', '', { domain: value } );
								},
								t.claimAdding,
								t.done
							).then(
								function ( claim ) {
									if ( ! logic.claimValid( claim ) ) {
										throw new Error( t.failed );
									}
									domain.input.value = '';
									replace( claim );
								},
								function ( error ) {
									if ( 'already_yours' === ( error.data && error.data.code ) ) {
										domain.error( t.claimAlreadyYours );
									}
								}
							);
						}
					} )
				] )
			] )
		);
		wrap.appendChild( list );

		// The customer's open claims.
		request( 'GET', '' ).then(
			function ( all ) {
				if ( ! Array.isArray( all ) || ! all.every( logic.claimValid ) ) {
					throw new Error( t.failed );
				}
				claims = all
					.filter( function ( claim ) {
						return ! logic.claimFinished( claim );
					} )
					.sort( function ( a, b ) {
						return b.id - a.id;
					} );
				claims.slice().forEach( function ( claim ) {
					draw( claim.id );
				} );
			},
			function ( error ) {
				ui.toast( error && error.message ? error.message : t.failed, 'error', t.ok );
			}
		);

		return wrap;
	}

	D.renderAdd = renderAdd;
} )();
