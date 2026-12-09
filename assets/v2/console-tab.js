/* The Console tab of a server in the v2 dashboard. */
( function () {
	'use strict';

	var ui = window.bsV2UI;
	var S = window.bsV2Servers;
	var h = ui.h;
	var panes = S.panes;

	// -- console --------------------------------------------------------------------------------------------------

	/* The console is the existing one: the same script (assets/console.js), the same route and the same markup it reads. Its messages go to
	 * window.beltoftStatus, which the page maps onto toasts. */
	panes.console = function ( p, d, live, ctx ) {
		var t = S.words( d, p );
		var cs = p.strings;
		if ( ui.isReadOnly() ) {
			return h( 'div' );
		}
		var btn = function ( attr, label, hidden ) {
			var a = { type: 'button', class: 'v2-btn is-secondary is-small' };
			a[ attr ] = true;
			if ( hidden ) {
				a.hidden = true;
			}
			return h( 'button', a, [ label ] );
		};
		var root = h( 'section', { class: 'v2-console', 'data-console': true }, [
			p.pending ? h( 'p', { class: 'v2-muted' }, [ t.consolePending ] ) : null,
			h( 'p', {}, [ cs.help ] ),
			h( 'div', { class: 'v2-console__toolbar', 'data-console-toolbar': true, hidden: true }, [
				btn( 'data-console-fullscreen', cs.fullscreen ),
				btn( 'data-console-cad', cs.cad ),
				btn( 'data-console-keyboard', cs.keyboard ),
				btn( 'data-console-paste', t.paste, true ),
				btn( 'data-console-disconnect', cs.disconnect )
			] ),
			h( 'input', {
				class: 'v2-input v2-console__keyboard',
				type: 'text',
				placeholder: t.consoleType,
				inputmode: 'text',
				autocomplete: 'off',
				'aria-label': t.keyboardInput,
				'data-console-input': true,
				hidden: true
			} ),
			h( 'div', { class: 'v2-console__screen', 'data-console-screen': true, hidden: true } ),
			h( 'button', { class: 'v2-btn is-primary', type: 'button', 'data-console-open': true }, [ cs.open ] )
		] );
		window.beltoftServicesConsole = { rest: p.rest, novnc: p.novnc, strings: cs };
		// The nonce is read when it is used: the page renews it while it stays open.
		Object.defineProperty( window.beltoftServicesConsole, 'nonce', {
			get: function () {
				return ctx.holder.nonce;
			},
			configurable: true
		} );
		window.setTimeout( function () {
			if ( root.isConnected ) {
				document.head.appendChild( h( 'script', { src: p.script, 'data-v2-console': true } ) );
			}
		}, 0 );
		return ui.section( t.console, root );
	};
} )();
