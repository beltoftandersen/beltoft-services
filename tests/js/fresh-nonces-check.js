/**
 * Node check of assets/fresh-nonces.js (no browser): a request refused for a dead token is sent again with fresh tokens, the
 * fresh tokens are used for later requests, and any other refusal or a failed renewal gives the first answer back.
 * Run by tests/Domains/FreshNoncesTest.php:  node fresh-nonces-check.js <plugin dir>
 * Prints "FRESH NONCES OK" when every check passed, else lines that start with FAIL.
 */
const vm = require( 'vm' );
const fs = require( 'fs' );
const plugin = process.argv[ 2 ].replace( /\/?$/, '/' );
const source = fs.readFileSync( plugin + 'assets/fresh-nonces.js', 'utf8' );

function answer( status, body ) {
	return { status, ok: status >= 200 && status < 300, body, json: async () => body, clone() { return answer( status, body ); } };
}

// A server that accepts only the token "new"; the renewal gives it out unless renewal is off.
function page( renewal ) {
	const calls = [];
	const window = {
		beltoftServicesFresh: { url: '/renew' },
		fetch: async ( url, options ) => {
			calls.push( { url, headers: Object.assign( {}, ( options || {} ).headers ) } );
			if ( '/renew' === url ) {
				return 'ok' === renewal ? answer( 200, { store: 'new', rest: 'new' } ) : answer( 500, {} );
			}
			if ( '/held' === url ) {
				return answer( 403, { code: 'domain_held' } );
			}
			const headers = ( options || {} ).headers || {};
			if ( 'new' !== headers[ 'X-WP-Nonce' ] ) { return answer( 403, { code: 'rest_cookie_invalid_nonce' } ); }
			if ( 'new' !== headers[ 'X-WC-Nonce' ] ) { return answer( 403, { code: 'bad_nonce' } ); }
			return answer( 201, { checkout_url: '/checkout' } );
		},
	};
	vm.runInNewContext( source, { window, Object, String } );
	return { window, calls };
}

( async function () {
	const fails = [];
	const stale = () => ( { method: 'POST', headers: { 'X-WC-Nonce': 'old', 'X-WP-Nonce': 'old' } } );

	let p = page( 'ok' );
	let r = await p.window.beltoftServicesFetch( '/cart', stale() );
	if ( 201 !== r.status ) { fails.push( 'a dead token is not renewed: ' + r.status ); }
	if ( 3 !== p.calls.length || '/renew' !== p.calls[ 1 ].url ) { fails.push( 'expected request, renewal, request: ' + JSON.stringify( p.calls ) ); }
	r = await p.window.beltoftServicesFetch( '/cart', stale() );
	if ( 201 !== r.status || 4 !== p.calls.length ) { fails.push( 'the fresh tokens are not kept for the next request' ); }
	r = await p.window.beltoftServicesFetch( '/cart', { headers: {} } );
	if ( 'X-WP-Nonce' in p.calls[ p.calls.length - 3 ].headers ) { fails.push( 'a request without tokens got one' ); }

	p = page( 'ok' );
	r = await p.window.beltoftServicesFetch( '/held', stale() );
	if ( 403 !== r.status || 1 !== p.calls.length ) { fails.push( 'another refusal was retried' ); }

	p = page( 'off' );
	r = await p.window.beltoftServicesFetch( '/cart', stale() );
	const body = await r.json();
	if ( 403 !== r.status || 'rest_cookie_invalid_nonce' !== body.code || 2 !== p.calls.length ) { fails.push( 'a failed renewal does not give the first answer back' ); }

	console.log( fails.length ? fails.map( ( f ) => 'FAIL ' + f ).join( '\n' ) : 'FRESH NONCES OK' );
}() );
