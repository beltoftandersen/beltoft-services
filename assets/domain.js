/* Domain actions use the same REST nonce and resource id as the service account panel. */
( function () {
	'use strict';
	var __ = window.wp.i18n.__;
	var config = window.beltoftServicesAccount;
	if ( ! config || ! window.beltoftApi ) { return; }
	// The reply's data, or an error carrying the server's own message.
	function unwrap( reply ) {
		if ( ! reply.ok ) { throw new Error( reply.data.message || __( 'Request failed', 'beltoft-services' ) ); }
		return reply.data;
	}
	function request( method, path, args ) {
		return window.beltoftApi.call( config.root + path, { method: method, body: args ? { args: args } : undefined, holder: config } ).then( unwrap );
	}
	window.beltoftDomainRequest = request;
	var bs = window.beltoftStatus;
	var TYPES = [ 'A', 'AAAA', 'CNAME', 'MX', 'TXT', 'SRV', 'CAA' ];
	var EXTRAS = { MX: [ 'priority' ], SRV: [ 'priority', 'weight', 'port' ], CAA: [ 'flag', 'tag' ] };
	function field( name, value, label, type ) {
		var input = document.createElement( 'input' );
		input.type = type || 'text';
		input.setAttribute( 'data-f', name );
		input.setAttribute( 'aria-label', label );
		input.placeholder = label;
		input.autocomplete = 'off';
		input.value = value === undefined || value === null ? '' : value;
		if ( 'number' === input.type ) { input.min = '0'; }
		return input;
	}
	function showExtras( tr ) {
		var wanted = EXTRAS[ tr.querySelector( '[data-f=type]' ).value ] || [];
		Array.prototype.forEach.call( tr.querySelectorAll( '.beltoft-dns-extra' ), function ( input ) {
			input.hidden = wanted.indexOf( input.getAttribute( 'data-f' ) ) < 0;
		} );
	}
	function addRow( form, row ) {
		var t = JSON.parse( form.dataset.i18n );
		var tr = document.createElement( 'tr' );
		var cells = [ 0, 1, 2, 3, 4 ].map( function () { return tr.appendChild( document.createElement( 'td' ) ); } );
		[ t.name, t.type, t.ttl, t.value ].forEach( function ( label, i ) { cells[ i ].setAttribute( 'data-label', label ); } );
		var name = field( 'name', row.name, t.name );
		name.title = t.name_hint;
		cells[ 0 ].appendChild( name );
		var type = document.createElement( 'select' );
		type.setAttribute( 'data-f', 'type' );
		type.setAttribute( 'aria-label', __( 'Type', 'beltoft-services' ) );
		TYPES.forEach( function ( value ) { var o = document.createElement( 'option' ); o.value = o.textContent = value; type.appendChild( o ); } );
		type.value = row.type || 'A';
		type.addEventListener( 'change', function () { showExtras( tr ); } );
		cells[ 1 ].appendChild( type );
		var ttl = field( 'ttl', row.ttl || 3600, 'TTL', 'number' );
		ttl.min = '60';
		ttl.max = '86400';
		cells[ 2 ].appendChild( ttl );
		var box = cells[ 3 ].appendChild( document.createElement( 'div' ) );
		box.className = 'beltoft-dns-value';
		[ 'priority', 'weight', 'port', 'flag' ].forEach( function ( key ) {
			var input = field( key, row[ key ], t[ key ], 'number' );
			input.className = 'beltoft-dns-extra';
			box.appendChild( input );
		} );
		var tag = field( 'tag', row.tag || 'issue', t.tag );
		tag.className = 'beltoft-dns-extra';
		box.appendChild( tag );
		box.appendChild( field( 'value', row.value, t.value ) );
		var remove = document.createElement( 'button' );
		remove.type = 'button';
		remove.className = 'beltoft-services-domain__link beltoft-dns-remove';
		remove.textContent = t.remove;
		cells[ 4 ].appendChild( remove );
		form.querySelector( 'tbody' ).appendChild( tr );
		showExtras( tr );
		return tr;
	}
	function syncEmpty( form ) {
		var none = ! form.querySelector( 'tbody tr' );
		form.querySelector( 'table' ).hidden = none;
		form.querySelector( '.beltoft-services-domain__empty' ).hidden = ! none;
		filter( form );
	}
	// Long zones: the first rows show, a search finds the rest, and a toggle shows them all. Hidden rows
	// stay in the form, so saving still sends every record.
	var SHOWN = 10;
	function filterControls( form ) {
		if ( form.querySelector( '.beltoft-dns-search' ) ) { return; }
		var t = JSON.parse( form.dataset.i18n );
		var search = document.createElement( 'input' );
		search.type = 'search';
		search.className = 'beltoft-dns-search';
		search.placeholder = t.search;
		search.setAttribute( 'aria-label', t.search );
		search.addEventListener( 'input', function () { filter( form ); } );
		var none = document.createElement( 'p' );
		none.className = 'beltoft-dns-nomatch';
		none.textContent = t.no_match;
		none.hidden = true;
		var more = document.createElement( 'button' );
		more.type = 'button';
		more.className = 'beltoft-services-domain__link beltoft-dns-more';
		more.addEventListener( 'click', function () { form.dataset.all = form.dataset.all ? '' : '1'; filter( form ); } );
		var table = form.querySelector( 'table' );
		table.parentNode.insertBefore( search, table );
		table.parentNode.insertBefore( none, table.nextSibling );
		none.parentNode.insertBefore( more, none.nextSibling );
	}
	function filter( form ) {
		var rows = Array.prototype.slice.call( form.querySelectorAll( 'tbody tr' ) );
		var search = form.querySelector( '.beltoft-dns-search' );
		if ( rows.length <= SHOWN && ! search ) { return; }
		filterControls( form );
		search = form.querySelector( '.beltoft-dns-search' );
		var t = JSON.parse( form.dataset.i18n );
		var query = search.value.trim().toLowerCase();
		var matches = 0;
		rows.forEach( function ( tr, i ) {
			var text = Array.prototype.map.call( tr.querySelectorAll( 'input, select' ), function ( c ) { return c.value; } ).join( ' ' ).toLowerCase();
			var hit = '' === query ? true : -1 !== text.indexOf( query );
			if ( hit ) { matches++; }
			// A row added now is always shown, so it can be filled in.
			tr.hidden = ! tr.dataset.added && ( ! hit || ( '' === query && ! form.dataset.all && i >= SHOWN ) );
		} );
		var more = form.querySelector( '.beltoft-dns-more' );
		more.hidden = '' !== query || rows.length <= SHOWN;
		more.textContent = form.dataset.all ? t.show_fewer : t.show_all.replace( '%d', rows.length );
		form.querySelector( '.beltoft-dns-nomatch' ).hidden = '' === query || matches > 0;
		search.hidden = rows.length <= SHOWN && '' === query;
	}
	function serialise( form ) {
		var rows = [];
		Array.prototype.forEach.call( form.querySelectorAll( 'tbody tr' ), function ( tr ) {
			var get = function ( key ) { return tr.querySelector( '[data-f=' + key + ']' ).value.trim(); };
			var type = get( 'type' );
			var row = { name: get( 'name' ), type: type, ttl: parseInt( get( 'ttl' ), 10 ) || 3600, value: get( 'value' ) };
			( EXTRAS[ type ] || [] ).forEach( function ( key ) { row[ key ] = 'tag' === key ? get( key ) : parseInt( get( key ), 10 ); } );
			rows.push( row );
		} );
		form.querySelector( '[name=records]' ).value = JSON.stringify( rows );
	}
	Array.prototype.forEach.call( document.querySelectorAll( '.beltoft-dns-editor' ), function ( form ) {
		JSON.parse( form.dataset.rows || '[]' ).forEach( function ( row ) { addRow( form, row ); } );
		syncEmpty( form );
		if ( form.dataset.readonly ) {
			Array.prototype.forEach.call( form.querySelectorAll( 'input:not([type=hidden]), select' ), function ( control ) { control.disabled = true; } );
			Array.prototype.forEach.call( form.querySelectorAll( '.beltoft-dns-remove' ), function ( button ) { button.hidden = true; } );
		}
	} );
	document.addEventListener( 'click', function ( event ) {
		var add = event.target.closest( '.beltoft-dns-add' );
		if ( add ) { var fresh = addRow( add.closest( 'form' ), {} ); fresh.dataset.added = '1'; syncEmpty( add.closest( 'form' ) ); fresh.querySelector( '[data-f=name]' ).focus(); return; }
		var remove = event.target.closest( '.beltoft-dns-remove' );
		if ( remove ) { var form = remove.closest( 'form' ); remove.closest( 'tr' ).remove(); syncEmpty( form ); }
	} );
	document.addEventListener( 'change', function ( event ) {
		var radio = event.target.closest ? event.target.closest( '.beltoft-services-domain__ns input[name=mode]' ) : null;
		if ( radio ) { radio.form.querySelector( '.beltoft-services-domain__custom' ).hidden = 'custom' !== radio.value; }
	} );
	// The change runs in the background: the bar says so (and locks the domain's buttons). The shared follower reads the outcome
	// (the resource's last_result): when it worked the page reloads to show the new state; when it did not, the failure text
	// stays in the status line and the buttons are free (a reload would lose the text).
	function settle( panel, form, handle, queued ) {
		var scope = panel.dataset.domainResource;
		if ( ! handle && bs ) {
			handle = bs.busy( ( panel.dataset.updating || '' ) + ( panel.dataset.updatingNote ? ' ' + panel.dataset.updatingNote : '' ), scope );
		}
		var job = { action: form.dataset.domainAction, at: queued && queued.at ? queued.at : 0, status: '/resources/' + scope };
		window.beltoftApi.follow( job, { holder: config, handle: handle } ).then( function ( outcome ) {
			if ( outcome && ! outcome.ok ) {
				if ( bs ) { bs.fail( handle, outcome.text || __( 'This did not finish. We have been told and will look into it.', 'beltoft-services' ) ); }
				return;
			}
			window.location.reload();
		} );
	}
	document.addEventListener( 'submit', function ( event ) {
		var form = event.target.closest( '.beltoft-services-domain-form' );
		if ( ! form ) { return; }
		event.preventDefault();
		var panel = form.closest( '[data-domain-resource]' );
		var scope = panel.dataset.domainResource;
		if ( bs && bs.locked( scope ) ) { return; }
		if ( form.classList.contains( 'beltoft-dns-editor' ) ) { serialise( form ); }
		var args = {};
		new FormData( form ).forEach( function ( value, key ) { args[ key ] = String( value ); } );
		var handle = bs ? bs.busy( panel.dataset.updating || '', scope, form.querySelector( 'button[type=submit]' ) ) : null;
		if ( 'unlock' === form.dataset.domainAction ) {
			try { window.sessionStorage.setItem( 'beltoftShowCode', scope ); } catch ( e ) {}
		}
		request( 'POST', scope + '/actions/' + form.dataset.domainAction, args ).then( function ( queued ) { settle( panel, form, handle, queued ); } ).catch( function ( error ) { bs.fail( handle, error.message ); } );
	} );
	// WHOIS privacy is a switch: changing it sends the form. It only hides data, so no emailed code is asked.
	document.addEventListener( 'change', function ( event ) {
		var box = event.target && event.target.matches ? event.target : null;
		if ( ! box || ! box.matches( 'input[data-domain-switch]' ) ) { return; }
		var form = box.closest( 'form' );
		if ( form ) { form.querySelector( 'input[name="enabled"]' ).value = box.checked ? '1' : '0'; form.requestSubmit(); }
	} );
	// DNSSEC changes registry data: the customer types the code we email first, then the change is queued with it (step_code).
	document.addEventListener( 'submit', function ( event ) {
		var form = event.target.closest( '[data-domain-dnssec]' );
		if ( ! form ) { return; }
		event.preventDefault();
		var panel = form.closest( '[data-domain-resource]' );
		var scope = panel.dataset.domainResource;
		if ( bs && bs.locked( scope ) ) { return; }
		var action = form.getAttribute( 'data-domain-dnssec' );
		var args = {};
		new FormData( form ).forEach( function ( value, key ) { args[ key ] = String( value ); } );
		window.beltoftApi.stepUp( 'domain_dnssec', { holder: config } ).then( function ( code ) {
			if ( ! code ) { return null; }
			var handle = bs ? bs.busy( panel.dataset.updating || '', scope, form.querySelector( 'button[type=submit]' ) ) : null;
			return window.beltoftApi.call( config.root + scope + '/actions/' + action, { method: 'POST', body: { args: args, step_code: code }, holder: config } ).then( unwrap ).then( function ( queued ) {
				form.dataset.domainAction = action;
				settle( panel, form, handle, queued );
			} ).catch( function ( error ) { if ( bs ) { bs.fail( handle, error.message ); } } );
		} );
	} );
	// The transfer code is shown after a second check: a code emailed to the account address (or a site's own factor).
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '.beltoft-services-domain-auth' );
		if ( ! button ) { return; }
		var panel = button.closest( '[data-domain-resource]' );
		var form = panel.querySelector( '.beltoft-services-domain-stepup' );
		if ( ! form ) { return; }
		form.hidden = false;
		var ask = form.querySelector( '.beltoft-services-domain-send' );
		if ( ask && ! form.querySelector( '.beltoft-services-domain-stepup__enter' ).hidden ) { ask = null; }
		( ask || form.querySelector( 'input[name="secret"]' ) ).focus();
	} );
	// "Send code": the server emails a new code to the account address.
	document.addEventListener( 'click', function ( event ) {
		var send = event.target.closest( '.beltoft-services-domain-send' );
		if ( ! send ) { return; }
		var form = send.closest( '.beltoft-services-domain-stepup' );
		var enter = form.querySelector( '.beltoft-services-domain-stepup__enter' );
		var ask = form.querySelector( '.beltoft-services-domain-stepup__ask' );
		var scope = form.closest( '[data-domain-resource]' ).dataset.domainResource;
		if ( bs && bs.locked( scope ) ) { return; }
		var handle = bs.busy( form.getAttribute( 'data-sending' ) || __( 'Sending the code…', 'beltoft-services' ), scope, send );
		window.beltoftApi.call( config.stepUpUrl, { method: 'POST', body: { purpose: 'transfer_code' }, holder: config } ).then( unwrap ).then( function () {
			if ( ask ) { ask.hidden = true; }
			enter.hidden = false;
			form.querySelector( 'input[name="secret"]' ).value = '';
			form.querySelector( 'input[name="secret"]' ).focus();
			var sent = form.querySelector( '.beltoft-services-domain-stepup__sent' );
			bs.done( handle, sent ? sent.textContent : '' );
		} ).catch( function ( failure ) {
			bs.fail( handle, failure.message );
		} );
	} );
	document.addEventListener( 'submit', function ( event ) {
		var form = event.target.closest( '.beltoft-services-domain-stepup' );
		if ( ! form ) { return; }
		event.preventDefault();
		var panel = form.closest( '[data-domain-resource]' );
		var input = form.querySelector( 'input[name="secret"]' );
		var submit = form.querySelector( 'button[type="submit"]' );
		var scope = panel.dataset.domainResource;
		if ( bs && bs.locked( scope ) ) { return; }
		if ( ! input.value ) { bs.fail( null, form.getAttribute( 'data-empty' ) || __( 'Enter the code.', 'beltoft-services' ), input ); return; }
		var handle = bs.busy( form.getAttribute( 'data-checking' ) || __( 'Checking the code…', 'beltoft-services' ), scope, submit );
		window.beltoftApi.call( config.root + panel.dataset.domainResource + '/domain-authcode', { method: 'POST', body: { secret: input.value }, holder: config } ).then( unwrap ).then( function ( body ) {
			var code = panel.querySelector( '.beltoft-services-domain-code' );
			input.value = '';
			form.hidden = true;
			code.value = body.auth_code;
			code.closest( '.beltoft-services-domain__code' ).hidden = false;
			code.focus();
			code.select();
			bs.done( handle, form.getAttribute( 'data-shown' ) || __( 'Your transfer code is shown below.', 'beltoft-services' ) );
		} ).catch( function ( failure ) {
			input.value = '';
			bs.fail( handle, failure.message, input );
		} );
	} );
	document.addEventListener( 'click', function ( event ) {
		var copy = event.target.closest( '.beltoft-services-domain__copy' );
		if ( ! copy ) { return; }
		var input = copy.parentNode.querySelector( 'input' );
		var label = copy.getAttribute( 'data-label' ) || copy.textContent;
		function done() {
			copy.setAttribute( 'data-label', label );
			copy.textContent = copy.getAttribute( 'data-copied' );
			window.setTimeout( function () { copy.textContent = label; }, 2000 );
		}
		// When copying is not possible the field is selected, so the customer can copy it by hand.
		window.beltoftApi.copy( input.value ).then( done ).catch( function () { input.select(); } );
	} );
	// After unlocking, the transfer code is what the customer came for: open its check once the page is back.
	( function () {
		var id = null;
		try { id = window.sessionStorage.getItem( 'beltoftShowCode' ); window.sessionStorage.removeItem( 'beltoftShowCode' ); } catch ( e ) {}
		var panel = id ? document.querySelector( '[data-domain-resource="' + id + '"]' ) : null;
		var show = panel ? panel.querySelector( '.beltoft-services-domain-auth' ) : null;
		if ( show ) { show.click(); }
	}() );
}() );

// DNS hosting card: move the registration here. The transfer goes through the same cart route as the
// domain search; the transfer code is sent once, over HTTPS, and stored encrypted by the server.
( function () {
	var request = window.beltoftDomainRequest;
	var bs = window.beltoftStatus;
	if ( ! request || ! bs ) { return; }
	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		if ( ! form || ! form.matches || ! form.matches( 'form[data-domain-transfer]' ) ) { return; }
		event.preventDefault();
		var input = form.querySelector( 'input[name="auth_code"]' );
		var button = form.querySelector( 'button[type="submit"]' );
		var code = input ? input.value.trim() : '';
		var scope = form.closest( '[data-domain-resource]' ) ? form.closest( '[data-domain-resource]' ).dataset.domainResource : 'page';
		if ( bs.locked( scope ) ) { return; }
		if ( ! code ) { bs.fail( null, form.getAttribute( 'data-empty' ) || __( 'Enter the transfer code.', 'beltoft-services' ), input ); return; }
		var handle = bs.busy( form.getAttribute( 'data-busy' ) || __( 'Working…', 'beltoft-services' ), scope, button );
		( window.beltoftServicesFetch || window.fetch )( form.getAttribute( 'data-cart' ), {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WC-Nonce': form.getAttribute( 'data-store-nonce' ), 'X-WP-Nonce': form.getAttribute( 'data-rest-nonce' ) },
			body: JSON.stringify( { domain: form.getAttribute( 'data-domain' ), mode: 'transfer', auth_code: code } )
		} ).then( function ( response ) {
			return response.json().catch( function () { return {}; } ).then( function ( data ) { return { ok: response.ok, data: data }; } );
		} ).then( function ( result ) {
			if ( result.ok && result.data && result.data.checkout_url ) {
				window.location.assign( result.data.checkout_url );
				return;
			}
			throw new Error( ( result.data && result.data.message ) || __( 'Error', 'beltoft-services' ) );
		} ).catch( function ( failure ) {
			bs.fail( handle, failure.message, input );
		} );
	} );
}() );

// Transfer: "Check now" asks whether the domain uses our name servers yet, then reloads the page to show the answer.
( function () {
	var request = window.beltoftDomainRequest;
	var bs = window.beltoftStatus;
	if ( ! request || ! bs ) { return; }
	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		if ( ! form || ! form.matches || ! form.matches( 'form[data-transfer-check]' ) ) { return; }
		event.preventDefault();
		var scope = form.getAttribute( 'data-resource' ) || 'page';
		if ( bs.locked( scope ) ) { return; }
		var handle = bs.busy( form.getAttribute( 'data-busy' ) || __( 'Working…', 'beltoft-services' ), scope, form.querySelector( 'button[type="submit"]' ) );
		request( 'POST', form.getAttribute( 'data-resource' ) + '/transfer-dns-check' ).then( function ( data ) {
			if ( data && data.message ) {
				bs.done( handle, data.message );
				window.setTimeout( function () { window.location.reload(); }, 3000 );
				return;
			}
			window.location.reload();
		} ).catch( function ( failure ) {
			bs.fail( handle, failure.message, null );
		} );
	} );
}() );

// Transfer: "Check now" at the registry wait asks the registry, then shows the answer and reloads the page.
( function () {
	var request = window.beltoftDomainRequest;
	var bs = window.beltoftStatus;
	if ( ! request || ! bs ) { return; }
	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		if ( ! form || ! form.matches || ! form.matches( 'form[data-transfer-registry]' ) ) { return; }
		event.preventDefault();
		var scope = form.getAttribute( 'data-resource' ) || 'page';
		if ( bs.locked( scope ) ) { return; }
		var handle = bs.busy( form.getAttribute( 'data-busy' ) || __( 'Working…', 'beltoft-services' ), scope, form.querySelector( 'button[type="submit"]' ) );
		request( 'POST', form.getAttribute( 'data-resource' ) + '/transfer-registry-check' ).then( function ( data ) {
			bs.done( handle, ( data && data.message ) || '' );
			if ( data && 'done' === data.status ) { window.setTimeout( function () { window.location.reload(); }, 3000 ); }
		} ).catch( function ( failure ) {
			bs.fail( handle, failure.message, null );
		} );
	} );
}() );

// Transfer: a refused transfer code is replaced here. The code is sent once and the field is cleared.
( function () {
	var request = window.beltoftDomainRequest;
	var bs = window.beltoftStatus;
	if ( ! request || ! bs ) { return; }
	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		if ( ! form || ! form.matches || ! form.matches( 'form[data-transfer-code]' ) ) { return; }
		event.preventDefault();
		var scope = form.getAttribute( 'data-resource' ) || 'page';
		if ( bs.locked( scope ) ) { return; }
		var input = form.querySelector( 'input[name="auth_code"]' );
		var handle = bs.busy( form.getAttribute( 'data-busy' ) || __( 'Working…', 'beltoft-services' ), scope, form.querySelector( 'button[type="submit"]' ) );
		request( 'POST', form.getAttribute( 'data-resource' ) + '/transfer-code', { auth_code: input ? input.value : '' } ).then( function ( data ) {
			if ( input ) { input.value = ''; }
			bs.done( handle, ( data && data.message ) || '' );
			window.setTimeout( function () { window.location.reload(); }, 3000 );
		} ).catch( function ( failure ) {
			bs.fail( handle, failure.message, input );
		} );
	} );
}() );

// DNS records: import a zone file. The file is read here in the browser and only its text is sent; a preview shows what will
// be added, replaced or skipped, then "Add these records" writes it. Every text is set with textContent.
( function () {
	var request = window.beltoftDomainRequest;
	var bs = window.beltoftStatus;
	if ( ! request || ! bs ) { return; }
	function el( tag, className, text ) {
		var node = document.createElement( tag );
		if ( className ) { node.className = className; }
		if ( undefined !== text ) { node.textContent = text; }
		return node;
	}
	Array.prototype.forEach.call( document.querySelectorAll( '[data-zone-import]' ), function ( box ) {
		var t = {};
		try { t = JSON.parse( box.getAttribute( 'data-i18n' ) || '{}' ); } catch ( e ) { t = {}; }
		var id = box.getAttribute( 'data-resource' );
		var area = el( 'textarea', 'beltoft-services-domain__zone-text' );
		var picker = document.createElement( 'input' );
		var pick = el( 'label', 'button beltoft-services-domain__import-pick' );
		var pickRow = el( 'div', 'beltoft-services-domain__import-file' );
		var fileName = el( 'span', 'beltoft-services-domain__import-name' );
		var pasteLabel = el( 'label', 'beltoft-services-domain__import-label', t.paste );
		var out = el( 'div', 'beltoft-services-domain__import-result' );
		var bar = el( 'p', 'beltoft-services-domain__import-actions' );
		var preview = el( 'button', 'button beltoft-services-domain__import-preview', t.preview );
		var add = el( 'button', 'button', t.add );
		var bs = window.beltoftStatus;
		area.rows = 6;
		area.setAttribute( 'aria-label', t.label );
		area.spellcheck = false;
		area.id = 'beltoft-zone-text-' + id;
		pasteLabel.setAttribute( 'for', area.id );
		picker.type = 'file';
		picker.accept = '.txt,.zone,.bind,.db,.dns,text/plain';
		picker.className = 'beltoft-services-domain__import-input';
		pick.appendChild( picker );
		pick.appendChild( document.createTextNode( t.choose ) );
		pickRow.appendChild( pick );
		pickRow.appendChild( fileName );
		preview.type = 'button';
		add.type = 'button';
		add.hidden = true;
		picker.addEventListener( 'change', function () {
			var file = picker.files && picker.files[ 0 ];
			if ( ! file ) { return; }
			fileName.textContent = file.name;
			if ( file.size > 102400 ) { bs.fail( null, t.tooLarge, area ); return; }
			var reader = new window.FileReader();
			reader.onload = function () {
				var text = String( reader.result || '' );
				if ( /[\u0000-\u0008\u000E-\u001F]/.test( text ) ) { bs.fail( null, t.notText, area ); return; }
				area.value = text;
				add.hidden = true;
			};
			reader.readAsText( file );
		} );
		area.addEventListener( 'input', function () { add.hidden = true; } );
		function line( set ) {
			var item = el( 'li', 'is-' + set.status );
			item.appendChild( el( 'span', 'beltoft-services-domain__import-rec', set.name + ' ' + set.type + ' ' + set.values.join( ', ' ) ) );
			item.appendChild( el( 'span', 'beltoft-services-domain__import-status', t[ set.status ] ) );
			if ( 'replace' === set.status && set.old.length ) { item.appendChild( el( 'span', 'beltoft-services-domain__import-status', t.was + ': ' + set.old.join( ', ' ) ) ); }
			return item;
		}
		function show( data ) {
			while ( out.firstChild ) { out.removeChild( out.firstChild ); }
			var list = el( 'ul', 'beltoft-services-domain__import-list' );
			var changes = 0;
			( data.sets || [] ).forEach( function ( set ) { if ( 'same' !== set.status ) { ++changes; } list.appendChild( line( set ) ); } );
			if ( ! ( data.sets || [] ).length ) { out.appendChild( el( 'p', 'beltoft-services-domain__note', t.nothing ) ); } else { out.appendChild( list ); }
			if ( ( data.skipped || [] ).length ) {
				out.appendChild( el( 'p', 'beltoft-services-domain__note', t.skipped ) );
				var skipped = el( 'ul', 'beltoft-services-domain__import-list' );
				data.skipped.forEach( function ( row ) {
					var item = el( 'li', 'is-skipped' );
					item.appendChild( el( 'span', 'beltoft-services-domain__import-rec', ( row.line ? row.line + ': ' : '' ) + row.text ) );
					item.appendChild( el( 'span', 'beltoft-services-domain__import-status', row.reason ) );
					skipped.appendChild( item );
				} );
				out.appendChild( skipped );
			}
			add.hidden = 0 === changes;
		}
		function send( apply ) {
			if ( '' === area.value.trim() ) { bs.fail( null, t.empty, area ); return; }
			var scope = id || 'page';
			if ( bs.locked( scope ) ) { return; }
			var handle = bs.busy( apply ? t.adding : t.busy, scope, apply ? add : preview );
			request( 'POST', id + '/dns-import', { text: area.value, apply: apply } ).then( function ( data ) {
				if ( apply ) {
					// The records are written in the background; the outcome is the report the job leaves.
					return window.beltoftApi.follow( data, { handle: handle } ).then( function ( outcome ) {
						if ( outcome && ! outcome.ok ) {
							bs.fail( handle, outcome.text || t.failed, null );
							return;
						}
						bs.done( handle, ( outcome && outcome.text ) || t.done );
						window.setTimeout( function () { window.location.reload(); }, 1500 );
					} );
				}
				bs.done( handle, '' );
				show( data );
			} ).catch( function ( failure ) {
				bs.fail( handle, failure.message, null );
			} );
		}
		preview.addEventListener( 'click', function () { send( false ); } );
		add.addEventListener( 'click', function () { send( true ); } );
		bar.appendChild( preview );
		bar.appendChild( add );
		box.appendChild( pickRow );
		box.appendChild( pasteLabel );
		box.appendChild( area );
		box.appendChild( bar );
		box.appendChild( out );
	} );
}() );

// Transfer: "I have checked the records" confirms the records of the zone, then reloads the page to show what comes next.
( function () {
	var request = window.beltoftDomainRequest;
	var bs = window.beltoftStatus;
	if ( ! request || ! bs ) { return; }
	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		if ( ! form || ! form.matches || ! form.matches( 'form[data-transfer-confirm]' ) ) { return; }
		event.preventDefault();
		var scope = form.getAttribute( 'data-resource' ) || 'page';
		if ( bs.locked( scope ) ) { return; }
		var box = form.querySelector( 'input[name="ack"]' );
		var handle = bs.busy( form.getAttribute( 'data-busy' ) || __( 'Working…', 'beltoft-services' ), scope, form.querySelector( 'button[type="submit"]' ) );
		request( 'POST', form.getAttribute( 'data-resource' ) + '/transfer-dns-confirm', { ack: !! ( box && box.checked ) } ).then( function () {
			window.location.reload();
		} ).catch( function ( failure ) {
			bs.fail( handle, failure.message, null );
		} );
	} );
}() );

// Use Beltoft DNS: start, confirm the records, switch. Each step is one call; the answer is a sentence.
( function () {
	var request = window.beltoftDomainRequest;
	var bs = window.beltoftStatus;
	if ( ! request || ! bs ) { return; }
	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		if ( ! form || ! form.matches || ! form.matches( 'form[data-dns-adopt]' ) ) { return; }
		event.preventDefault();
		var scope = form.getAttribute( 'data-resource' ) || 'page';
		if ( bs.locked( scope ) ) { return; }
		var box = form.querySelector( 'input[name="ack"]' );
		var handle = bs.busy( form.getAttribute( 'data-busy' ) || __( 'Working…', 'beltoft-services' ), scope, form.querySelector( 'button[type="submit"]' ) );
		request( 'POST', form.getAttribute( 'data-resource' ) + '/dns-adopt', { step: form.getAttribute( 'data-dns-adopt' ), ack: !! ( box && box.checked ) } ).then( function ( data ) {
			// The switch runs in the background: follow it to its outcome, then show the new state.
			if ( data && data.queued ) {
				return window.beltoftApi.follow( data, { handle: handle } ).then( function ( outcome ) {
					if ( outcome && ! outcome.ok ) { bs.fail( handle, outcome.text || __( 'This did not finish. We have been told and will look into it.', 'beltoft-services' ), null ); return; }
					bs.done( handle, ( outcome && outcome.text ) || data.message || '' );
					window.setTimeout( function () { window.location.reload(); }, 1500 );
				} );
			}
			bs.done( handle, ( data && data.message ) || '' );
			window.setTimeout( function () { window.location.reload(); }, 1500 );
		} ).catch( function ( failure ) {
			bs.fail( handle, failure.message, null );
		} );
	} );
}() );

// Domain cards start closed: the header shows the domain and its status, a click (or Enter / Space)
// opens the rest. A card that was open stays open when the page reloads after a change.
( function () {
	var KEY = 'beltoftDomainOpen';
	function opened() {
		try { return JSON.parse( window.sessionStorage.getItem( KEY ) || '[]' ); } catch ( e ) { return []; }
	}
	function decodeHash( hash ) {
		try { return decodeURIComponent( hash ); } catch ( e ) { return hash; }
	}
	function remember( id, open ) {
		var list = opened().filter( function ( item ) { return item !== id; } );
		if ( open ) { list.push( id ); }
		try { window.sessionStorage.setItem( KEY, JSON.stringify( list ) ); } catch ( e ) { /* storage can be blocked */ }
	}
	Array.prototype.forEach.call( document.querySelectorAll( '.beltoft-services-domain' ), function ( panel ) {
		// A domain's own page has tabs, not a card to open.
		if ( panel.hasAttribute( 'data-domain-page' ) ) { return; }
		var card = panel.closest( 'section' );
		var head = card ? card.querySelector( 'header' ) : null;
		if ( ! card || ! head || head.hasAttribute( 'aria-expanded' ) ) { return; }
		var id = card.getAttribute( 'aria-labelledby' ) || panel.getAttribute( 'data-domain-resource' ) || '';
		head.classList.add( 'beltoft-services-domain__toggle' );
		head.setAttribute( 'role', 'button' );
		head.setAttribute( 'tabindex', '0' );
		// Closed comes from the stylesheet (no flash of open cards); the script only marks the open ones.
		function set( open ) {
			card.classList.toggle( 'beltoft-services-domain--open', !! open );
			head.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		}
		var target = window.location.hash.length > 1 ? document.getElementById( decodeHash( window.location.hash.slice( 1 ) ) ) : null;
		set( -1 !== opened().indexOf( id ) || ( target && card.contains( target ) ) );
		function toggle( event ) {
			if ( event.target.closest( 'a, button, input, select, textarea' ) ) { return; }
			var open = 'true' !== head.getAttribute( 'aria-expanded' );
			set( open );
			remember( id, open );
		}
		head.addEventListener( 'click', toggle );
		head.addEventListener( 'keydown', function ( event ) {
			if ( 'Enter' === event.key || ' ' === event.key ) { event.preventDefault(); toggle( event ); }
		} );
	} );
}() );

// A domain's page: the tab links switch the panes without a reload. Every pane is in the page and the links are real
// addresses, so without this script (or with a modified click) the browser opens the tab itself.
( function () {
	function show( page, slug ) {
		var found = false;
		Array.prototype.forEach.call( page.querySelectorAll( '.beltoft-services-tab' ), function ( pane ) {
			var on = slug === pane.getAttribute( 'data-tab' );
			pane.hidden = ! on;
			found = found || on;
		} );
		if ( ! found ) { return false; }
		Array.prototype.forEach.call( page.querySelectorAll( '.beltoft-services-tabs a[data-tab-link]' ), function ( link ) {
			if ( slug === link.getAttribute( 'data-tab-link' ) ) { link.setAttribute( 'aria-current', 'page' ); } else { link.removeAttribute( 'aria-current' ); }
		} );
		return true;
	}
	function fromLocation( page ) {
		var found = 'overview';
		Array.prototype.forEach.call( page.querySelectorAll( '.beltoft-services-tabs a[data-tab-link]' ), function ( link ) {
			if ( link.href.replace( /\/$/, '' ) === window.location.href.split( '#' )[ 0 ].split( '?' )[ 0 ].replace( /\/$/, '' ) ) { found = link.getAttribute( 'data-tab-link' ); }
		} );
		return found;
	}
	document.addEventListener( 'click', function ( event ) {
		var link = event.target.closest ? event.target.closest( 'a[data-tab-link]' ) : null;
		var page = link ? link.closest( '[data-domain-page]' ) : null;
		if ( ! page || 0 !== event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || ! window.history || ! window.history.pushState ) { return; }
		if ( show( page, link.getAttribute( 'data-tab-link' ) ) ) {
			event.preventDefault();
			window.history.pushState( { beltoftDomainTab: link.getAttribute( 'data-tab-link' ) }, '', link.href );
		}
	} );
	window.addEventListener( 'popstate', function () {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-domain-page]' ), function ( page ) { show( page, fromLocation( page ) ); } );
	} );
	// The tab bar scrolls sideways on a narrow screen: the open tab is brought into view, now and after a switch.
	function reveal( page ) {
		var nav = page.querySelector( '.beltoft-services-tabs' );
		var link = nav ? nav.querySelector( 'a[aria-current="page"]' ) : null;
		if ( ! nav || ! link || nav.scrollWidth <= nav.clientWidth ) { return; }
		nav.scrollLeft = Math.max( 0, link.offsetLeft - ( nav.clientWidth - link.offsetWidth ) / 2 );
	}
	document.addEventListener( 'click', function ( event ) {
		var link = event.target.closest ? event.target.closest( 'a[data-tab-link]' ) : null;
		var page = link ? link.closest( '[data-domain-page]' ) : null;
		if ( page ) { window.setTimeout( function () { reveal( page ); }, 0 ); }
	} );
	window.addEventListener( 'popstate', function () {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-domain-page]' ), reveal );
	} );
	Array.prototype.forEach.call( document.querySelectorAll( '[data-domain-page]' ), reveal );
}() );

// Danger zone: the dialog that asks for the domain name before DNS hosting is stopped. The server checks the name
// again, so the disabled button is only a help.
( function () {
	document.addEventListener( 'click', function ( event ) {
		var open = event.target.closest ? event.target.closest( '[data-danger-open]' ) : null;
		var dialog = open ? document.getElementById( open.getAttribute( 'data-danger-open' ) ) : null;
		if ( dialog ) {
			if ( dialog.showModal ) { dialog.showModal(); } else { dialog.setAttribute( 'open', '' ); }
			var input = dialog.querySelector( 'input[name="confirm"]' );
			if ( input ) { input.value = ''; input.dispatchEvent( new Event( 'input', { bubbles: true } ) ); input.focus(); }
			return;
		}
		var cancel = event.target.closest ? event.target.closest( '[data-danger-cancel]' ) : null;
		var box = cancel ? cancel.closest( 'dialog' ) : null;
		if ( box ) {
			if ( box.close ) { box.close(); } else { box.removeAttribute( 'open' ); }
		}
	} );
	function matches( form ) {
		var input = form.querySelector( 'input[name="confirm"]' );
		var fold = function ( text ) { return ( text || '' ).normalize ? text.normalize( 'NFC' ) : ( text || '' ); };
		var typed = fold( input ? input.value.trim().toLowerCase() : '' );
		return typed !== '' && ( typed === fold( form.getAttribute( 'data-danger-domain' ) ) || typed === fold( form.getAttribute( 'data-danger-ascii' ) ) );
	}
	document.addEventListener( 'input', function ( event ) {
		var form = event.target.closest ? event.target.closest( 'form[data-danger-domain]' ) : null;
		var button = form ? form.querySelector( '.beltoft-services-danger__confirm' ) : null;
		if ( button ) { button.disabled = ! matches( form ); }
	} );
	document.addEventListener( 'submit', function ( event ) {
		var form = event.target.closest ? event.target.closest( 'form[data-danger-domain]' ) : null;
		if ( form && ! matches( form ) ) { event.preventDefault(); }
	} );
}() );
