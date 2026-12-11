/* The v2 dashboard's components, built once. Every view draws with these and nothing else: page header, tab bar, facts, stat with a live bar,
 * data table (a list on a phone), action button with a busy state, danger button with an inline confirm, notice, empty state, skeleton,
 * copyable value, modal, toast, field and line chart. The matching rules are in assets/v2/components.css (class names start with v2-).
 *
 * Every text is put in with textContent or setAttribute, never as HTML. Colours and sizes live in CSS tokens only; this file sets none.
 * window.bsV2UI: { h, clear, ... }. No dependencies.
 */
( function () {
	'use strict';

	var doc = document;
	var seq = 0;

	/* h( 'a', { 'class': 'x', href: '/' }, [ child, 'text' ] ): an element. Text children are text nodes; null, false and undefined are skipped. */
	var URL_ATTR = { href: true, src: true, action: true, formaction: true, poster: true, data: true, ping: true, 'xlink:href': true };

	/* Is this address safe to put in a link, an image or a form, or to go to? It is read the way the browser reads it (which drops tabs and
	 * line breaks inside the scheme); a scheme other than http, https, mailto and tel is not safe, and neither is an address that cannot be read. */
	function safeUrl( url ) {
		try {
			return /^(https?|mailto|tel):$/.test( new URL( String( url ), doc.baseURI ).protocol );
		} catch ( e ) {
			return false;
		}
	}

	/* Go to an address a reply gave (a checkout, a panel), in this window or one opened before the call. Not when the address is not safe. */
	function leave( url, win ) {
		if ( ! safeUrl( url ) ) {
			if ( win ) {
				win.close();
			}
			return false;
		}
		( win || window ).location.assign( String( url ) );
		return true;
	}

	function h( tag, attrs, children ) {
		var el = doc.createElement( tag );
		var key;
		attrs = attrs || {};
		for ( key in attrs ) {
			if (
				Object.prototype.hasOwnProperty.call( attrs, key ) &&
				null !== attrs[ key ] &&
				false !== attrs[ key ] &&
				undefined !== attrs[ key ]
			) {
				// An address from data never runs script: only a web address, a page of this site, mail or phone is set.
				if ( URL_ATTR[ key ] && ! safeUrl( String( attrs[ key ] ) ) ) {
					continue;
				}
				el.setAttribute( key, true === attrs[ key ] ? '' : String( attrs[ key ] ) );
			}
		}
		add( el, children );
		return el;
	}

	function add( el, children ) {
		( Array.isArray( children ) ? children : [ children ] ).forEach( function ( child ) {
			if ( null === child || undefined === child || false === child ) {
				return;
			}
			if ( Array.isArray( child ) ) {
				add( el, child );
				return;
			}
			el.appendChild( 'object' === typeof child ? child : doc.createTextNode( String( child ) ) );
		} );
		return el;
	}

	function clear( el ) {
		while ( el.firstChild ) {
			el.removeChild( el.firstChild );
		}
		return el;
	}

	function uid( prefix ) {
		seq += 1;
		return ( prefix || 'v2' ) + '-' + seq;
	}

	// -- state word ---------------------------------------------------------------------------------------------

	/* The state of a service: a dot and the word. tone: ok, busy, off, bad (the tones the classic lists use). */
	function status( tone, text ) {
		return h( 'span', { class: 'v2-status is-' + ( tone || 'off' ) }, [
			h( 'i', { class: 'v2-status__dot', 'aria-hidden': 'true' } ),
			h( 'span', {}, [ text ] )
		] );
	}

	// -- page header --------------------------------------------------------------------------------------------

	/* { detail: true for the page of one thing (the bar's trail is its way back), back: {href,label,v2} for a page
	 * without a title, title, status: node, meta: [text], actions: [node] } */
	function pageHeader( o ) {
		var top = null;
		// A page with a title and a way back is the page of one thing too (a feature plugin that still passes back): no link is drawn.
		var detail = !! o.detail || ( !! o.back && !! o.title );
		if ( o.back && ! detail ) {
			top = h( 'p', { class: 'v2-header__back' }, [
				h( 'a', { href: o.back.href, 'data-v2': o.back.v2 ? true : null }, [ '‹ ' + o.back.label ] )
			] );
		}
		return h( 'header', { class: detail ? 'v2-header is-detail' : 'v2-header' }, [
			top,
			h( 'div', { class: 'v2-header__row' }, [
				h( 'div', { class: 'v2-header__id' }, [
					h( 'div', { class: 'v2-header__line' }, [
						o.titleNode || ( o.title ? h( 'h2', { class: 'v2-header__title' }, [ o.title ] ) : null ),
						o.status
					] ),
					o.meta && o.meta.length
						? h(
								'p',
								{ class: 'v2-header__meta' },
								o.meta.filter( Boolean ).map( function ( m, i ) {
									return h( 'span', {}, [ m ] );
								} )
						  )
						: null
				] ),
				o.actions && o.actions.length ? h( 'div', { class: 'v2-header__actions' }, o.actions ) : null
			] )
		] );
	}

	// -- tab bar ------------------------------------------------------------------------------------------------

	/* tabs: [{ slug, title, href }]. An accessible tablist of links: arrow keys move the focus, Home and End jump, the current tab has
	 * aria-current. onSelect( slug ) is called for a plain click (the view switches in the browser); links stay real addresses. */
	function tabBar( label, tabs, active, onSelect ) {
		var list = h( 'div', { class: 'v2-tabs__list', role: 'tablist', 'aria-label': label } );
		tabs.forEach( function ( tab ) {
			var on = tab.slug === active;
			list.appendChild(
				h(
					'a',
					{
						class: 'v2-tabs__tab',
						role: 'tab',
						id: 'v2-tab-' + tab.slug,
						href: tab.href,
						'aria-selected': on ? 'true' : 'false',
						'aria-current': on ? 'page' : null,
						'aria-controls': 'v2-pane',
						tabindex: on ? '0' : '-1',
						'data-tab': tab.slug
					},
					[ tab.title ]
				)
			);
		} );
		// On a phone the tabs are one line that scrolls: the current tab is brought to the middle once the bar is on the page, and the side
		// that has more tabs behind it fades out (data-edge says which; the style draws it), so no half tab stands at an edge.
		function edges() {
			var room = list.scrollWidth - list.clientWidth;
			list.setAttribute(
				'data-edge',
				room <= 1 ? 'none' : list.scrollLeft <= 1 ? 'start' : list.scrollLeft >= room - 1 ? 'end' : 'middle'
			);
		}
		window.requestAnimationFrame( function () {
			var on = list.querySelector( '[aria-current]' );
			var box = list.getBoundingClientRect();
			var at;
			if ( on && list.scrollWidth > list.clientWidth ) {
				at = on.getBoundingClientRect();
				list.scrollLeft = Math.max( 0, list.scrollLeft + at.left - box.left - ( box.width - at.width ) / 2 );
			}
			edges();
		} );
		list.addEventListener( 'scroll', edges );
		list.addEventListener( 'click', function ( event ) {
			var link = event.target.closest ? event.target.closest( 'a[data-tab]' ) : null;
			if ( ! link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button ) {
				return;
			}
			event.preventDefault();
			onSelect( link.getAttribute( 'data-tab' ) );
		} );
		list.addEventListener( 'keydown', function ( event ) {
			var links = Array.prototype.slice.call( list.querySelectorAll( 'a[data-tab]' ) );
			var at = links.indexOf( doc.activeElement );
			var to = -1;
			if ( at < 0 ) {
				return;
			}
			if ( 'ArrowRight' === event.key ) {
				to = ( at + 1 ) % links.length;
			} else if ( 'ArrowLeft' === event.key ) {
				to = ( at - 1 + links.length ) % links.length;
			} else if ( 'Home' === event.key ) {
				to = 0;
			} else if ( 'End' === event.key ) {
				to = links.length - 1;
			}
			if ( to < 0 ) {
				return;
			}
			event.preventDefault();
			links[ to ].focus();
		} );
		return h( 'div', { class: 'v2-tabs' }, [ list ] );
	}

	// -- facts, stat, bar ---------------------------------------------------------------------------------------

	/* rows: [{ label, value, copy, note, wide }]. A key/value list; a copy value is monospace with a copy button. */
	function facts( rows, t ) {
		return h(
			'dl',
			{ class: 'v2-facts' },
			rows.filter( Boolean ).map( function ( row ) {
				var value = row.node || ( row.copy ? copyable( row.copy, t, row.value ) : row.value );
				return h( 'div', { class: 'v2-facts__row' + ( row.wide ? ' is-wide' : '' ) }, [
					h( 'dt', {}, [ row.label ] ),
					h( 'dd', {}, [ value, row.note ? h( 'span', { class: 'v2-muted' }, [ ' ' + row.note ] ) : null ] )
				] );
			} )
		);
	}

	/* A value with a copy button; the text is selectable on its own. t: { copy, copied }. */
	function copyable( text, t, shown ) {
		var button = h(
			'button',
			{
				type: 'button',
				class: 'v2-copy',
				'data-copy': text,
				'data-copied': t.copied,
				'aria-label': t.copy + ' ' + ( shown || text )
			},
			[ t.copy ]
		);
		button.addEventListener( 'click', function () {
			if ( window.beltoftApi ) {
				window.beltoftApi.copy( text, button );
			}
		} );
		return h( 'span', { class: 'v2-copyable' }, [ h( 'code', {}, [ shown || text ] ), button ] );
	}

	/* A number with a label and, when percent is known, a bar. key makes the existing live script (usage-live.js) keep it current.
	 * { label, value, percent, sub, key, state, tone } */
	function stat( o ) {
		var known = null !== o.percent && undefined !== o.percent;
		var pct = known ? Math.max( 0, Math.min( 100, Math.round( o.percent ) ) ) : 0;
		var live = o.key ? { 'data-usage-bar': o.key, 'data-mem-state': o.state || null } : {};
		var el = h( 'div', Object.assign( { class: 'v2-stat' + ( o.tone ? ' is-' + o.tone : '' ) }, live ), [
			h( 'div', { class: 'v2-stat__top' }, [
				h( 'span', { class: 'v2-stat__label' }, [ o.label ] ),
				h( 'span', { class: 'v2-stat__value', 'data-usage-text': o.key ? true : null }, [ o.value || ( known ? pct + '%' : '–' ) ] )
			] ),
			h( 'span', { class: 'v2-meter', role: 'img', 'aria-label': o.label + ' ' + ( o.value || ( known ? pct + '%' : '' ) ) }, [
				h( 'i', { 'data-usage-fill': o.key ? true : null, style: 'width:' + pct + '%' } )
			] ),
			o.sub || o.key ? h( 'small', { class: 'v2-stat__sub', 'data-usage-sub': o.key ? true : null }, [ o.sub || '' ] ) : null
		] );
		return el;
	}

	// -- table --------------------------------------------------------------------------------------------------

	/* columns: [{ key, label, align, node( row ) }], rows: array of objects. On a phone every row is a block and each cell prints its own label
	 * (data-label), so no horizontal scrolling and nothing hides. */
	function table( o ) {
		var head = h(
			'tr',
			{},
			o.columns.map( function ( c ) {
				return h(
					'th',
					{ scope: 'col', class: [ c.align ? 'is-' + c.align : '', c.width ? 'is-' + c.width : '' ].join( ' ' ).trim() || null },
					[ c.label ? c.label : h( 'span', { class: 'v2-sr' }, [ c.sr || '' ] ) ]
				);
			} )
		);
		var body = h(
			'tbody',
			{},
			o.rows.map( function ( row ) {
				return h(
					'tr',
					{},
					o.columns.map( function ( c, i ) {
						var value = c.node ? c.node( row ) : row[ c.key ];
						// On a phone the first cell is the title of the row, a cell aligned to the end is its action, the rest are small lines.
						var cls = [ c.align ? 'is-' + c.align : '', 0 === i ? 'is-primary' : '', 'end' === c.align ? 'is-action' : '' ]
							.join( ' ' )
							.trim();
						return h( 'td', { 'data-label': c.label || null, class: cls || null }, [ value ] );
					} )
				);
			} )
		);
		return h( 'div', { class: 'v2-table' + ( o.cls ? ' ' + o.cls : '' ) }, [
			h( 'table', { 'aria-label': o.label || null }, [ h( 'thead', {}, [ head ] ), body ] )
		] );
	}

	// -- buttons ------------------------------------------------------------------------------------------------

	/* { label, tone: primary|secondary|danger, small, href, onClick( button ) -> Promise|undefined }. While the promise runs the button is busy
	 * (aria-busy, disabled, text kept) and it is released when the promise settles. */
	function button( o ) {
		if ( readOnly && ! o.href && ( o.onClick || o.submit ) ) {
			return h( 'span', { hidden: true } );
		}
		var cls = 'v2-btn is-' + ( o.tone || 'secondary' ) + ( o.small ? ' is-small' : '' );
		var el = o.href
			? h( 'a', { class: cls, href: o.href, target: o.external ? '_blank' : null, rel: o.external ? 'noopener noreferrer' : null }, [
					o.label
			  ] )
			: h( 'button', { class: cls, type: o.submit ? 'submit' : 'button', disabled: o.disabled ? true : null }, [ o.label ] );
		if ( o.onClick && ! o.href ) {
			el.addEventListener( 'click', function () {
				var out;
				if ( el.getAttribute( 'aria-busy' ) ) {
					return;
				}
				out = o.onClick( el );
				if ( out && out.then ) {
					busy( el, true );
					out.then(
						function () {
							busy( el, false );
						},
						function () {
							busy( el, false );
						}
					);
				}
			} );
		}
		return el;
	}

	/* A page of a service the customer sees but does not own (held by the e-mail address alone) is read only: app.js sets this from the live part
	 * of the answer before it draws, and no button that acts, no form field and no tick is made, so no dialog opens either. Links stay. */
	var readOnly = false;

	function setReadOnly( on ) {
		readOnly = true === on;
	}

	function isReadOnly() {
		return readOnly;
	}

	function busy( el, on ) {
		if ( on ) {
			el.setAttribute( 'aria-busy', 'true' );
			el.disabled = true;
		} else {
			el.removeAttribute( 'aria-busy' );
			el.disabled = false;
		}
	}

	/* A danger button that asks in a pop-up (the browser's dialog: the page behind is dimmed, the focus stays inside, Escape closes it): the
	 * press opens "label / text / [confirm] [cancel]", the safe button has the focus. With phrase { send, shown } the confirm needs the word
	 * typed first (the field is labelled and the confirm stays off until it matches). onConfirm( value ) -> Promise. t: { cancel, typeConfirm }.
	 * The dialog stands inside the button's own wrap, so a view that is drawn again takes an open question with it. */
	function dangerButton( o ) {
		var wrap = h( 'span', { class: 'v2-confirm' } );
		var dialog = null;
		var first = button( {
			label: o.label,
			tone: o.tone || 'danger',
			small: o.small,
			onClick: function () {
				ask();
			}
		} );

		function close( focus ) {
			if ( dialog ) {
				keepToasts( dialog );
				if ( dialog.close && dialog.open ) {
					dialog.close();
				}
				if ( dialog.parentNode ) {
					dialog.parentNode.removeChild( dialog );
				}
				dialog = null;
			}
			if ( focus && doc.contains( first ) ) {
				first.focus();
			}
		}
		function ask() {
			var field = null;
			var yes;
			var no;
			var box;
			var label;
			var title = uid( 'v2-ask' );
			var downOutside = false;
			close( false );
			if ( o.phrase ) {
				field = h( 'input', {
					type: 'text',
					class: 'v2-input',
					id: uid( 'v2-phrase' ),
					autocomplete: 'off',
					autocapitalize: 'off',
					spellcheck: 'false'
				} );
				label = h( 'label', { class: 'v2-label', for: field.id }, [ o.t.typeConfirm.replace( '%s', o.phrase.shown ) ] );
			}
			yes = button( {
				label: o.confirmLabel || o.label,
				tone: o.confirmTone || o.tone || 'danger',
				disabled: !! o.phrase,
				onClick: function () {
					var typed = field ? field.value.trim() : '';
					var run;
					function done() {
						busy( first, false );
					}
					if ( field && typed !== o.phrase.shown && typed !== o.phrase.send ) {
						return null;
					}
					// The answer is given: the pop-up goes at once (an open one would keep the page from being drawn with the outcome), the
					// button it came from is busy until the action has answered.
					run = Promise.resolve( o.onConfirm( field ? ( typed === o.phrase.shown ? o.phrase.send : typed ) : '' ) );
					close( false );
					busy( first, true );
					return run.then( done, done );
				}
			} );
			no = button( {
				label: o.t.cancel,
				tone: 'secondary',
				onClick: function () {
					close( true );
				}
			} );
			box = h( 'div', { class: 'v2-confirm__ask' }, [
				h( 'h3', { id: title, class: 'v2-modal__title' }, [ o.label ] ),
				o.text ? h( 'p', { class: 'v2-confirm__text' }, [ 'function' === typeof o.text ? o.text() : o.text ] ) : null,
				label,
				field,
				h( 'div', { class: 'v2-confirm__buttons v2-modal__buttons' }, [ yes, no ] )
			] );
			if ( field ) {
				field.addEventListener( 'input', function () {
					var v = field.value.trim();
					yes.disabled = v !== o.phrase.shown && v !== o.phrase.send;
				} );
				field.addEventListener( 'keydown', function ( event ) {
					if ( 'Enter' === event.key && ! yes.disabled ) {
						event.preventDefault();
						yes.click();
					}
				} );
			}
			dialog = h( 'dialog', { class: 'v2-modal is-ask', 'aria-labelledby': title }, [ box ] );
			// Escape (the dialog's own cancel) closes it unless the answer is being carried out; a press on the dimmed page closes it too.
			dialog.addEventListener( 'cancel', function ( event ) {
				event.preventDefault();
				if ( ! yes.getAttribute( 'aria-busy' ) ) {
					close( true );
				}
			} );
			// The dimmed page counts as the dialog itself, and so does the edge of the box around the question: only a press that starts
			// and ends outside the box closes it (a press on the edge, or a text selection dragged out of the box, does not).
			function outside( event ) {
				var r = dialog.getBoundingClientRect();
				return event.target === dialog && ( event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom );
			}
			dialog.addEventListener( 'mousedown', function ( event ) {
				downOutside = outside( event );
			} );
			dialog.addEventListener( 'click', function ( event ) {
				// A press inside the question is no press on the row or card the button stands in.
				event.stopPropagation();
				if ( downOutside && outside( event ) && ! yes.getAttribute( 'aria-busy' ) ) {
					close( true );
				}
				downOutside = false;
			} );
			wrap.appendChild( dialog );
			if ( dialog.showModal ) {
				dialog.showModal();
			} else {
				dialog.setAttribute( 'open', '' );
			}
			( field || no ).focus();
		}
		wrap.appendChild( first );
		return wrap;
	}

	// -- notice, empty, skeleton --------------------------------------------------------------------------------

	/* tone: info, warn, error, ok. Errors are announced (role alert), the rest politely (status). */
	function notice( tone, text, actions ) {
		var buttons = ( actions || [] ).filter( Boolean );

		return h( 'div', { class: 'v2-notice is-' + tone, role: 'error' === tone ? 'alert' : 'status' }, [
			h( 'p', {}, [ text ] ),
			buttons.length ? h( 'div', { class: 'v2-notice__actions' }, buttons ) : null
		] );
	}

	/* Nothing here yet: one sentence and, at most, one action. */
	function empty( text, action ) {
		return h( 'div', { class: 'v2-empty' }, [ h( 'p', {}, [ text ] ), action || null ] );
	}

	/* An empty list with the way to fill it: the area's first button (b: { label, url, route }) as the one primary action. */
	function emptyOffer( text, b, ctx ) {
		var btn;

		if ( ! b ) {
			return empty( text );
		}
		btn = button( { label: b.label, tone: 'primary', href: b.route && ctx && ctx.routeUrl ? ctx.routeUrl( b.route ) : b.url } );
		if ( b.route ) {
			btn.setAttribute( 'data-v2', 'true' );
		}

		return empty( text, btn );
	}

	/* Loading blocks the height of a row; aria-hidden, no motion for people who ask for none (CSS). */
	function skeleton( n ) {
		var el = h( 'div', { class: 'v2-skeleton', 'aria-hidden': 'true' } );
		var i;
		for ( i = 0; i < ( n || 3 ); i += 1 ) {
			el.appendChild( h( 'i' ) );
		}
		return el;
	}

	// -- the frame of a page that is still being read ---------------------------------------------------------------

	/* A grey line where a value will stand: size short, mid, long, title or button. */
	function bar( size ) {
		return h( 'i', { class: 'v2-bar is-' + ( size || 'mid' ), 'aria-hidden': 'true' } );
	}

	/* Lines of a list or a card that is being read. */
	function loadingRows( n ) {
		var el = h( 'div', { class: 'v2-loading-rows', 'aria-hidden': 'true' } );
		var i;
		for ( i = 0; i < ( n || 3 ); i += 1 ) {
			el.appendChild( h( 'div', { class: 'v2-loading-row' }, [ bar( 'long' ), bar( 'short' ), bar( 'mid' ) ] ) );
		}
		return el;
	}

	/* A page while its data is read: what is known is drawn for real (the title, the tabs, the titles of the sections), a grey line
	 * stands where the data comes. o: detail true for the page of one thing, back { href, label, v2 } for a page without a title;
	 * title (text) or nothing for a line; status and meta as in pageHeader; tabs { label, list, active, onSelect } or a number of
	 * lines; sections: a list of titles (a title that is not known is null) or body (a node) for a page that draws its own; head: false
	 * for a page without a header; cols: true for sections side by side (the overview). */
	function frame( o ) {
		var wrap = h( 'div', { class: 'v2-page v2-frame' } );
		var head = pageHeader( {
			detail: !! o.detail,
			back: o.back || null,
			title: o.title || '',
			titleNode: o.title ? null : bar( 'title' ),
			status: o.status || null,
			meta: o.meta || null
		} );
		var tabs;
		var i;
		var into = o.cols ? h( 'div', { class: 'v2-cols' } ) : wrap;
		if ( false !== o.head ) {
			wrap.appendChild( head );
		}
		if ( o.tabs && 'number' === typeof o.tabs ) {
			tabs = h( 'div', { class: 'v2-tabs' }, [ h( 'div', { class: 'v2-tabs__list', 'aria-hidden': 'true' } ) ] );
			for ( i = 0; i < o.tabs; i += 1 ) {
				tabs.firstChild.appendChild( h( 'span', { class: 'v2-tabs__tab' }, [ bar( 'short' ) ] ) );
			}
			wrap.appendChild( tabs );
		} else if ( o.tabs ) {
			wrap.appendChild( tabBar( o.tabs.label || '', o.tabs.list, o.tabs.active, o.tabs.onSelect || function () {} ) );
		}
		if ( o.body ) {
			wrap.appendChild( o.body );
		}
		( o.sections || [] ).forEach( function ( title ) {
			var block = section( title || '', loadingRows( 3 ) );
			if ( ! title ) {
				block.insertBefore( h( 'div', { class: 'v2-section__head' }, [ bar( 'mid' ) ] ), block.firstChild );
			}
			into.appendChild( block );
		} );
		if ( into !== wrap ) {
			wrap.appendChild( into );
		}
		return wrap;
	}

	// -- sections and fields ------------------------------------------------------------------------------------

	/* A titled block of a pane. */
	function section( title, body, note, actions ) {
		return h( 'section', { class: 'v2-section' }, [
			title || actions
				? h( 'div', { class: 'v2-section__head' }, [
						title ? h( 'h3', { class: 'v2-section__title' }, [ title ] ) : null,
						actions && actions.length ? h( 'div', { class: 'v2-section__actions' }, actions ) : null
				  ] )
				: null,
			note ? h( 'p', { class: 'v2-muted v2-section__note' }, [ note ] ) : null,
			body
		] );
	}

	/* A few plain lines one under the other, as the classic address block prints them (no bullets). */
	function lines( rows ) {
		return h(
			'address',
			{ class: 'v2-lines' },
			( rows || [] ).map( function ( row ) {
				return h( 'span', {}, [ row ] );
			} )
		);
	}

	/* A group inside a card: a small heading with the group's own fields or actions under it. */
	function group( title, nodes ) {
		return h( 'div', { class: 'v2-group' }, [ h( 'h4', { class: 'v2-group__title' }, [ title ] ) ].concat( nodes || [] ) );
	}

	/* A labelled field: kind input|textarea|select. Returns { node, input, error( text ) }: error puts a refusal of this field under it
	 * (an empty text takes it away). options (select): [{ value, label, disabled }]. reveal ({ show, hide }) adds a Show / Hide button
	 * to a password field. */
	function field( o ) {
		var id = uid( 'v2-f' );
		var attrs = {
			id: id,
			class: 'v2-input',
			name: o.name || null,
			maxlength: o.maxlength || null,
			placeholder: o.placeholder || null,
			autocomplete: 'off',
			spellcheck: o.spellcheck === false ? 'false' : null,
			inputmode: o.inputmode || null,
			rows: o.rows || null,
			'aria-describedby': o.hint ? id + '-hint' : null,
			'data-v2-required': o.required || null
		};
		var input;
		if ( readOnly ) {
			attrs.disabled = true;
		}
		if ( 'select' === o.kind ) {
			input = h(
				'select',
				attrs,
				( o.options || [] ).map( function ( opt ) {
					return h(
						'option',
						{
							value: opt.value,
							disabled: opt.disabled ? true : null,
							selected: String( opt.value ) === String( o.value ) ? true : null
						},
						[ opt.label ]
					);
				} )
			);
		} else if ( 'textarea' === o.kind ) {
			input = h( 'textarea', attrs, [ o.value || '' ] );
		} else {
			input = h( 'input', Object.assign( { type: o.type || 'text', value: o.value || '' }, attrs ) );
		}
		var shown = input;
		var reveal;
		// A secret the customer may want to read back while typing it: the field with a Show / Hide button beside it (o.reveal: { show, hide }).
		if ( o.reveal && 'input' === ( o.kind || 'input' ) ) {
			reveal = button( {
				label: o.reveal.show,
				tone: 'secondary',
				onClick: function () {
					var on = 'text' === input.type;
					input.type = on ? 'password' : 'text';
					reveal.textContent = on ? o.reveal.show : o.reveal.hide;
					reveal.setAttribute( 'aria-pressed', on ? 'false' : 'true' );
				}
			} );
			reveal.setAttribute( 'aria-controls', id );
			reveal.setAttribute( 'aria-pressed', 'false' );
			shown = h( 'div', { class: 'v2-field__row' }, [ input, reveal ] );
		}
		var box = h( 'div', { class: 'v2-field' }, [
			h( 'label', { class: 'v2-label', for: id }, [ o.label ] ),
			shown,
			o.hint ? h( 'p', { class: 'v2-muted v2-field__hint', id: id + '-hint' }, [ o.hint ] ) : null
		] );
		input.v2Error = function ( text ) {
			return fieldError( box, input, id, text );
		};
		return {
			input: input,
			node: box,
			error: input.v2Error
		};
	}

	/* The refusal that belongs to one field: shown under it, announced, linked to the input. An empty text takes it away again. */
	function fieldError( box, input, id, text ) {
		var note = box.querySelector( '.v2-field__error' );
		var described = ( input.getAttribute( 'aria-describedby' ) || '' ).split( ' ' ).filter( function ( part ) {
			return part && part !== id + '-error';
		} );
		if ( ! text ) {
			if ( note ) {
				note.parentNode.removeChild( note );
			}
			input.removeAttribute( 'aria-invalid' );
			if ( described.length ) {
				input.setAttribute( 'aria-describedby', described.join( ' ' ) );
			} else {
				input.removeAttribute( 'aria-describedby' );
			}
			return;
		}
		if ( ! note ) {
			note = h( 'p', { class: 'v2-field__error', id: id + '-error', role: 'alert' } );
			box.appendChild( note );
		}
		note.textContent = text;
		input.setAttribute( 'aria-invalid', 'true' );
		input.setAttribute( 'aria-describedby', described.concat( [ id + '-error' ] ).join( ' ' ) );
	}

	/* One bare control for a table cell, named by aria-label only: o: { kind: input|select|checkbox, label, value, options, type, maxlength,
	 * disabled, onChange( value ) }. A select takes options [{ value, label }]. A checkbox gives true or false, the rest the text. */
	function control( o ) {
		var kind = o.kind || 'input';
		var el;
		if ( 'select' === kind ) {
			el = h(
				'select',
				{ class: 'v2-input', 'aria-label': o.label, disabled: o.disabled || readOnly ? true : null },
				( o.options || [] ).map( function ( opt ) {
					return h( 'option', { value: opt.value, selected: String( opt.value ) === String( o.value ) ? true : null }, [
						opt.label
					] );
				} )
			);
		} else if ( 'checkbox' === kind ) {
			el = h( 'input', {
				type: 'checkbox',
				class: 'v2-checkbox',
				'aria-label': o.label,
				checked: o.value ? true : null,
				disabled: o.disabled || readOnly ? true : null
			} );
		} else {
			el = h( 'input', {
				type: o.type || 'text',
				class: 'v2-input',
				'aria-label': o.label,
				value: null === o.value || undefined === o.value ? '' : o.value,
				maxlength: o.maxlength || null,
				autocomplete: 'off',
				spellcheck: 'false',
				disabled: o.disabled || readOnly ? true : null
			} );
		}
		if ( o.onChange ) {
			el.addEventListener( 'checkbox' === kind || 'select' === kind ? 'change' : 'input', function () {
				o.onChange( 'checkbox' === kind ? el.checked : el.value );
			} );
		}
		return el;
	}

	/* A tick with its words and, under it, an optional hint and the field's refusal: o: { label, hint, checked, name, disabled, onChange( on ) }.
	 * Returns { node, input, error }. */
	function check( o ) {
		var id = uid( 'v2-c' );
		var input = h( 'input', {
			type: 'checkbox',
			class: 'v2-checkbox',
			id: id,
			name: o.name || null,
			checked: o.checked ? true : null,
			disabled: o.disabled || readOnly ? true : null,
			'aria-describedby': o.hint ? id + '-hint' : null
		} );
		var box = h( 'div', { class: 'v2-check' }, [
			h( 'label', { class: 'v2-check__label', for: id }, [ input, h( 'span', {}, [ o.label ] ) ] ),
			o.hint ? h( 'p', { class: 'v2-muted v2-field__hint', id: id + '-hint' }, [ o.hint ] ) : null
		] );
		if ( o.onChange ) {
			input.addEventListener( 'change', function () {
				o.onChange( input.checked );
			} );
		}
		return {
			input: input,
			node: box,
			error: function ( text ) {
				return fieldError( box, input, id, text );
			}
		};
	}

	/* The add-on choices of an order page, as the server sent them: options: [{ id, type: check|select, label, hint, choices: [{ value, label,
	 * disabled }], disabled }]. A tick or a select for each, nothing priced here. Returns { node, values(), error( errors ) } where values() is
	 * { id: true|false | the select's value } and error( { id: text } ) puts each refusal under its field. words( option, values ) (optional)
	 * gives the label an option has for what is chosen now; it is asked again at each change. */
	function optionsForm( options, words ) {
		var rows = {};
		var box = h( 'div', { class: 'v2-options' } );

		( options || [] ).forEach( function ( option ) {
			var row;

			if ( 'check' === option.type ) {
				row = check( { label: option.label, hint: option.hint || null, disabled: !! option.disabled, name: 'options.' + option.id } );
			} else {
				row = field( {
					kind: 'select',
					label: option.label,
					hint: option.hint || null,
					name: 'options.' + option.id,
					options: option.choices || [],
					value: option.choices && option.choices.length ? option.choices[ 0 ].value : ''
				} );

				if ( option.disabled ) {
					row.input.disabled = true;
				}
			}

			rows[ option.id ] = { option: option, row: row };
			box.appendChild( row.node );
		} );

		function values() {
			var out = {};

			Object.keys( rows ).forEach( function ( id ) {
				var input = rows[ id ].row.input;

				out[ id ] = 'check' === rows[ id ].option.type ? !! input.checked : input.value;
			} );

			return out;
		}

		function relabel() {
			Object.keys( rows ).forEach( function ( id ) {
				var spot = rows[ id ].row.node.querySelector( 'check' === rows[ id ].option.type ? '.v2-check__label span' : '.v2-label' );

				if ( words && spot ) {
					spot.textContent = words( rows[ id ].option, values() );
				}
			} );
		}

		Object.keys( rows ).forEach( function ( id ) {
			rows[ id ].row.input.addEventListener( 'change', relabel );
		} );
		relabel();

		return {
			node: box,
			input: function ( id ) {
				return rows[ id ] ? rows[ id ].row.input : null;
			},
			values: values,
			relabel: relabel,
			error: function ( errors ) {
				Object.keys( rows ).forEach( function ( id ) {
					rows[ id ].row.error( ( errors && errors[ id ] ) || '' );
				} );
			}
		};
	}

	/* A list of things to do with a tick on each: rows: [{ done, label, action, state }]. state is the hidden word for a screen reader
	 * ("Done" / "To do"); action is a node (a button) that sits at the end of an open row. */
	function checklist( rows ) {
		return h(
			'ul',
			{ class: 'v2-checklist' },
			rows.map( function ( row ) {
				return h( 'li', { class: 'v2-checklist__item' + ( row.done ? ' is-done' : '' ) }, [
					row.state ? h( 'span', { class: 'v2-sr' }, [ row.state ] ) : null,
					h( 'span', { class: 'v2-checklist__mark', 'aria-hidden': 'true' }, [ row.done ? '\u2713' : '\u25cb' ] ),
					h( 'span', { class: 'v2-checklist__label' }, [ row.label ] ),
					row.action || null
				] );
			} )
		);
	}

	/* A list of records, each one a block: a short code tag, a sentence that says what it is for and a state at the far end, then
	 * labelled values with a Copy button each. rows: [{ tag, text, state: node, fields: [{ label, value }] }]. words: { copy, copied,
	 * label } (label names the list for a screen reader). A long value wraps inside its own box; the tag and the state never wrap. */
	function records( rows, words ) {
		return h(
			'ul',
			{ class: 'v2-records', 'aria-label': words.label || null },
			rows.map( function ( row ) {
				return h( 'li', { class: 'v2-records__item' }, [
					h( 'div', { class: 'v2-records__head' }, [
						h( 'code', { class: 'v2-records__tag' }, [ row.tag ] ),
						row.text ? h( 'span', { class: 'v2-records__text' }, [ row.text ] ) : null,
						row.state ? h( 'span', { class: 'v2-records__state' }, [ row.state ] ) : null
					] ),
					h(
						'div',
						{ class: 'v2-records__fields' },
						( row.fields || [] ).map( function ( f ) {
							return h( 'div', { class: 'v2-records__field' }, [
								h( 'span', { class: 'v2-records__label' }, [ f.label ] ),
								copyable( f.value, words )
							] );
						} )
					)
				] );
			} )
		);
	}

	/* Details the customer opens: a summary line and a body (a long log). */
	function disclosure( summary, body ) {
		return h( 'details', { class: 'v2-disclosure' }, [ h( 'summary', {}, [ summary ] ), body ] );
	}

	// -- choices ------------------------------------------------------------------------------------------------

	/* A group of radio choices (the system to install, the network to attach): o: { legend, list, options: [{ value, label, note, why, logo,
	 * versions, disabled }], value }. note is a line or lines; why is the reason a choice is off; logo is { url, mono }; versions
	 * ([{ value, label }]) puts a select in the tile and the tile's value is the version chosen; list draws a plain list for longer words.
	 * Returns { node, value(), set( value ), error( text ) }: error puts the refusal of the group under it (an empty text takes it away). A real
	 * radio group: arrow keys, one tab stop, a legend for the group. */
	function choices( o ) {
		var set = h( 'fieldset', { class: 'v2-choices' + ( o.list ? ' is-list' : '' ) }, [
			h( 'legend', { class: 'v2-label' }, [ o.legend ] )
		] );
		var name = uid( 'v2-ch' );
		var gid = uid( 'v2-g' );
		var rows = [];
		o.options.forEach( function ( opt ) {
			var id = uid( 'v2-opt' );
			var versions = opt.versions || [];
			var input = h( 'input', {
				type: 'radio',
				name: name,
				id: id,
				value: opt.value,
				checked: String( opt.value ) === String( o.value ) ? true : null,
				disabled: opt.disabled ? true : null
			} );
			var logo = opt.logo && opt.logo.url ? opt.logo : null;
			var mark = null;
			if ( logo && logo.mono ) {
				// The single-colour glyph takes the colour of the text.
				mark = h( 'span', { class: 'v2-choice__logo is-mono', 'aria-hidden': 'true' } );
				mark.style.setProperty( '--v2-choice-logo', 'url("' + encodeURI( logo.url ) + '")' );
			} else if ( logo ) {
				mark = h( 'img', { class: 'v2-choice__logo', src: logo.url, alt: '', loading: 'lazy' } );
			}
			// The versions of a family: the tile's value is the version chosen, and choosing one chooses the tile.
			var select =
				versions.length > 1
					? h(
							'select',
							{ class: 'v2-input v2-choice__select', 'aria-label': opt.label, disabled: opt.disabled ? true : null },
							versions.map( function ( v ) {
								return h( 'option', { value: v.value, selected: String( v.value ) === String( opt.value ) ? true : null }, [
									v.label
								] );
							} )
					  )
					: null;
			if ( select ) {
				select.addEventListener( 'change', function () {
					input.value = select.value;
					input.checked = true;
					input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
				} );
			}
			rows.push( { input: input, select: select, versions: versions } );
			set.appendChild(
				h( 'div', { class: 'v2-choice' + ( opt.disabled ? ' is-off' : '' ) + ( select ? ' has-select' : '' ) }, [
					input,
					h(
						'label',
						{ for: id },
						[ mark, h( 'span', { class: 'v2-choice__name' }, [ opt.label ] ) ]
							.concat(
								[].concat( opt.note || [] ).map( function ( line ) {
									return line ? h( 'small', { class: 'v2-muted' }, [ line ] ) : null;
								} )
							)
							.concat( [ opt.why ? h( 'small', { class: 'v2-choice__why' }, [ opt.why ] ) : null ] )
					),
					select
				] )
			);
		} );
		return {
			node: set,
			value: function () {
				var on = set.querySelector( 'input:checked' );
				return on ? on.value : '';
			},
			set: function ( value ) {
				rows.forEach( function ( row ) {
					var has = row.versions.some( function ( v ) {
						return String( v.value ) === String( value );
					} );
					if ( row.select && has ) {
						row.select.value = String( value );
						row.input.value = String( value );
					}
					row.input.checked = String( row.input.value ) === String( value ) && ! row.input.disabled;
				} );
			},
			error: function ( text ) {
				return fieldError( set, set, gid, text );
			}
		};
	}

	// -- modal --------------------------------------------------------------------------------------------------

	/* A form in a dialog (the browser's own, so focus stays inside and Escape closes it). o: { title, body: node, submit: label, cancel: label,
	 * onSubmit( close ) -> Promise|undefined }. The first field has the focus; the form is submitted with Enter. Returns the dialog. */
	function modal( o ) {
		var dialog = h( 'dialog', { class: 'v2-modal', 'aria-labelledby': 'v2-modal-title' } );
		var form = h( 'form', { method: 'dialog', class: 'v2-modal__form' } );
		var ok = button( { label: o.submit, tone: o.tone || 'primary', submit: true } );
		var no = button( {
			label: o.cancel,
			tone: 'secondary',
			onClick: function () {
				close();
			}
		} );

		function close() {
			keepToasts( dialog );
			if ( dialog.close ) {
				dialog.close();
			} else {
				dialog.removeAttribute( 'open' );
			}
			if ( dialog.parentNode ) {
				dialog.parentNode.removeChild( dialog );
			}
			if ( o.returnFocus ) {
				o.returnFocus.focus();
			}
		}

		/* A field made with `required: <message>` that is empty gets its message under it (and the focus), and the form is not sent: every
		   dialog shows a missing value at the field, never as a line at the bottom. Returns true when something is missing. */
		function missing( box ) {
			var first = null;

			Array.prototype.forEach.call( box.querySelectorAll( '[data-v2-required]' ), function ( input ) {
				var empty = '' === String( input.value || '' ).trim() && ! input.disabled && ! input.closest( '[hidden]' );

				if ( input.v2Error ) {
					input.v2Error( empty ? input.getAttribute( 'data-v2-required' ) : '' );
				}
				first = first || ( empty ? input : null );
			} );
			if ( first ) {
				first.focus();
			}

			return !! first;
		}

		form.appendChild( h( 'h3', { id: 'v2-modal-title', class: 'v2-modal__title' }, [ o.title ] ) );
		form.appendChild( o.body );
		form.appendChild( h( 'div', { class: 'v2-modal__buttons' }, [ ok, no ] ) );
		form.addEventListener( 'submit', function ( event ) {
			var out;
			event.preventDefault();
			if ( ok.getAttribute( 'aria-busy' ) ) {
				return;
			}
			if ( missing( form ) ) {
				return;
			}
			out = o.onSubmit( close );
			if ( out && out.then ) {
				busy( ok, true );
				out.then(
					function () {
						busy( ok, false );
					},
					function () {
						busy( ok, false );
					}
				);
			}
		} );
		dialog.addEventListener( 'cancel', function ( event ) {
			event.preventDefault();
			close();
		} );
		dialog.appendChild( form );
		doc.body.appendChild( dialog );
		if ( dialog.showModal ) {
			dialog.showModal();
		} else {
			dialog.setAttribute( 'open', '' );
		}
		( form.querySelector( 'input, textarea, select' ) || no ).focus();
		return dialog;
	}

	// -- toast --------------------------------------------------------------------------------------------------

	var toasts = null;

	// A pop-up that closes leaves the results on the page: the results shown while it was open live inside it (toast()), and one that is
	// still waiting for its answer (a refusal, an outcome) would go with it and never be seen.
	function keepToasts( dialog ) {
		if ( toasts && toasts.parentNode === dialog ) {
			doc.body.appendChild( toasts );
		}
	}

	/* A short result at the bottom of the page. tone: ok, error, info, busy. Returns { update( text, tone ), done( text ), fail( text ), close }.
	 * ok and info leave by themselves after a few seconds, a failure stays until it is closed. */
	function toast( text, tone, closeLabel ) {
		var label = h( 'span', { class: 'v2-toast__text' }, [ text ] );
		var closeBtn = h( 'button', { type: 'button', class: 'v2-toast__close', 'aria-label': closeLabel || 'OK' }, [ '×' ] );
		var el = h( 'div', { class: 'v2-toast is-' + ( tone || 'info' ), role: 'error' === tone ? 'alert' : 'status' }, [
			label,
			closeBtn
		] );
		var timer = 0;
		var api;

		// Above an open dialog too: the dialog is in the top layer, so the toasts live inside it while it is open.
		var host = doc.querySelector( 'dialog[open]' ) || doc.body;
		if ( ! toasts ) {
			toasts = h( 'div', { class: 'v2-toasts', 'aria-live': 'polite' } );
		}
		if ( toasts.parentNode !== host ) {
			host.appendChild( toasts );
		}

		function close() {
			window.clearTimeout( timer );
			if ( el.parentNode ) {
				el.parentNode.removeChild( el );
			}
		}
		function arm( t ) {
			window.clearTimeout( timer );
			if ( 'error' !== t && 'busy' !== t ) {
				timer = window.setTimeout( close, 7000 );
			}
		}
		function set( t, n ) {
			label.textContent = t;
			el.className = 'v2-toast is-' + n;
			el.setAttribute( 'role', 'error' === n ? 'alert' : 'status' );
			arm( n );
		}

		closeBtn.addEventListener( 'click', close );
		toasts.appendChild( el );
		arm( tone );
		api = {
			update: function ( t, n ) {
				set( t, n || 'busy' );
			},
			done: function ( t ) {
				set( t, 'ok' );
			},
			fail: function ( t ) {
				set( t, 'error' );
			},
			close: close
		};
		return api;
	}

	// -- line chart ---------------------------------------------------------------------------------------------

	var NS = 'http://www.w3.org/2000/svg';

	function svg( name, attrs ) {
		var node = doc.createElementNS( NS, name );
		Object.keys( attrs ).forEach( function ( key ) {
			node.setAttribute( key, attrs[ key ] );
		} );
		return node;
	}

	/* A small line chart of one or two series: { points: [{ t, a, b }], max, label, unit }. Drawn in the current text colour and the accent;
	 * a text summary is the accessible name. No library. */
	function lineChart( o ) {
		var w = 400;
		var hgt = 96;
		var root = svg( 'svg', {
			viewBox: '0 0 ' + w + ' ' + hgt,
			class: 'v2-chart__svg',
			role: 'img',
			'aria-label': o.aria || o.label,
			preserveAspectRatio: 'none'
		} );
		var max = o.max || 0;
		var pts = o.points || [];

		function path( key, cls ) {
			var d = '';
			pts.forEach( function ( p, i ) {
				var x;
				var y;
				if ( 'number' !== typeof p[ key ] || ! isFinite( p[ key ] ) ) {
					return;
				}
				x = pts.length > 1 ? ( i / ( pts.length - 1 ) ) * w : 0;
				y = hgt - 4 - ( max > 0 ? Math.min( 1, p[ key ] / max ) : 0 ) * ( hgt - 8 );
				d += ( d ? 'L' : 'M' ) + x.toFixed( 1 ) + ' ' + y.toFixed( 1 );
			} );
			if ( d ) {
				root.appendChild( svg( 'path', { d: d, class: cls, fill: 'none', 'vector-effect': 'non-scaling-stroke' } ) );
			}
		}

		if ( ! max ) {
			pts.forEach( function ( p ) {
				[ 'a', 'b' ].forEach( function ( k ) {
					if ( 'number' === typeof p[ k ] && p[ k ] > max ) {
						max = p[ k ];
					}
				} );
			} );
		}
		root.appendChild(
			svg( 'line', { x1: 0, y1: hgt - 0.5, x2: w, y2: hgt - 0.5, class: 'v2-chart__base', 'vector-effect': 'non-scaling-stroke' } )
		);
		path( 'b', 'v2-chart__line is-b' );
		path( 'a', 'v2-chart__line is-a' );
		return root;
	}

	// -- embed --------------------------------------------------------------------------------------------------

	/* A page of this site in a frame (the card form of the shop, the two-factor wizard). The page prints no frame of its own (bs_embed=1) and
	 * tells its parent how tall it is and when it has gone to another account page; embed-logic.js decides what a message is worth (same
	 * origin and this frame's own window only). o: { src, title, loading, failed, stay, onDone( notices ) }. stay is the endpoint of the form:
	 * when the page shows another one the form is finished, the frame is taken away and onDone gets the notices the page printed. */
	function embed( o ) {
		var logic = window.bsV2EmbedLogic;
		var origin = window.location.origin;
		var line = h( 'p', { class: 'v2-muted v2-embed__loading', role: 'status' }, [ o.loading || '' ] );
		var frame = h( 'iframe', { class: 'v2-embed__frame', title: o.title || '', scrolling: 'no' } );
		var box = h( 'div', { class: 'v2-embed' }, [ line, frame ] );
		var timer = 0;
		var shown = false;
		var lastMsgAt = 0;
		var prevLoadAt = 0;
		var base = logic ? logic.base( o.src ) : '';
		var quiet = 0;
		var modalTop = -1;

		function stop() {
			window.removeEventListener( 'message', heard );
			window.clearTimeout( timer );
			window.clearTimeout( quiet );
		}

		/* The frame is no form of the dashboard any more (it shows a page that is not an account page, or one that says nothing): it is taken
		 * away as for a finished form, and the view is read again. */
		function finish( notices ) {
			stop();
			box.hidden = true;
			if ( box.parentNode ) {
				box.parentNode.removeChild( box );
			}
			if ( o.onDone ) {
				o.onDone( notices || [] );
			}
		}

		function heard( ev ) {
			var msg;

			// The dashboard has drawn another page: no listener stays behind.
			if ( box.parentNode && ! box.isConnected ) {
				stop();

				return;
			}
			if ( ! logic || ! frame.contentWindow ) {
				return;
			}

			msg = logic.read( ev, origin, frame.contentWindow );

			if ( ! msg ) {
				return;
			}

			lastMsgAt = Date.now();

			if ( logic.left( msg, o.stay ) ) {
				finish( msg.notices );

				return;
			}

			window.clearTimeout( timer );
			shown = true;
			line.hidden = true;
			if ( msg.height ) {
				frame.style.height = msg.height + 'px';
			}
			frame.classList.add( 'is-ready' );

			// A modal of the page (the two-factor wizard) is drawn in the frame: bring its top into the parent's view.
			if ( logic.scrollModal( modalTop, msg.modalTop ) ) {
				window.setTimeout( function () {
					// On a phone the side column is a bar fixed at the top: the modal's top goes below it.
					var side = doc.querySelector( '.bs-v2__side' );
					var bar =
						side && /sticky|fixed/.test( window.getComputedStyle( side ).position ) && side.offsetHeight < 120
							? side.offsetHeight
							: 0;
					var y = frame.getBoundingClientRect().top + ( window.pageYOffset || 0 ) + msg.modalTop - 16 - bar;

					window.scrollTo( { top: Math.max( 0, y ), behavior: 'auto' } );
				}, 120 );
			}
			modalTop = msg.modalTop;
		}

		if ( ! logic || ! o.src || new URL( String( o.src ), doc.baseURI ).origin !== origin ) {
			return h( 'p', { class: 'v2-muted' }, [ o.failed || '' ] );
		}

		window.addEventListener( 'message', heard );
		frame.addEventListener( 'load', function () {
			var path = null;
			var before = prevLoadAt;

			try {
				path = frame.contentWindow.location.href === 'about:blank' ? 'about:blank' : frame.contentWindow.location.pathname;
			} catch ( e ) {
				path = null;
			}

			prevLoadAt = Date.now();

			if ( logic.strayed( path, base ) ) {
				finish( [] );

				return;
			}

			// An account page of ours says so within moments (account-embed.js); a page that does not is not one.
			window.clearTimeout( quiet );
			quiet = window.setTimeout( function () {
				// The customer went to another page meanwhile: nothing is finished for them.
				if ( ! box.isConnected ) {
					stop();

					return;
				}
				if ( 'about:blank' !== path && logic.silent( lastMsgAt, before ) ) {
					finish( [] );
				}
			}, 2500 );

			// A page that never says it is there (the login page after the session ended, an error page) is not shown as if it were the form.
			timer = window.setTimeout( function () {
				if ( ! shown && box.isConnected ) {
					line.hidden = false;
					line.textContent = o.failed || '';
				}
			}, 10000 );
		} );
		frame.setAttribute( 'src', String( o.src ) );

		return box;
	}

	// -- registries ---------------------------------------------------------------------------------------------

	/* The views of the dashboard (see app.js for what a view declares) and the parts one view draws for another (the server rows on the
	 * overview): a script adds its own, and neither the engine nor another view names it. */
	var views = [];
	var parts = {};

	function view( def ) {
		views.push( def );
	}

	function part( name, fn ) {
		parts[ name ] = fn;
	}

	window.bsV2UI = {
		views: views,
		view: view,
		parts: parts,
		part: part,
		h: h,
		safeUrl: safeUrl,
		leave: leave,
		add: add,
		clear: clear,
		uid: uid,
		status: status,
		pageHeader: pageHeader,
		tabBar: tabBar,
		facts: facts,
		copyable: copyable,
		stat: stat,
		table: table,
		button: button,
		busy: busy,
		setReadOnly: setReadOnly,
		isReadOnly: isReadOnly,
		emptyOffer: emptyOffer,
		dangerButton: dangerButton,
		notice: notice,
		empty: empty,
		skeleton: skeleton,
		bar: bar,
		loadingRows: loadingRows,
		frame: frame,
		section: section,
		field: field,
		control: control,
		check: check,
		optionsForm: optionsForm,
		disclosure: disclosure,
		checklist: checklist,
		records: records,
		group: group,
		lines: lines,
		choices: choices,
		modal: modal,
		toast: toast,
		embed: embed,
		lineChart: lineChart
	};
} )();
