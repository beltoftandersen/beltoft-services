/**
 * Fresh tokens for a page that has been open, or cached, longer than its tokens live.
 *
 * window.beltoftServicesFetch( url, options ) is fetch() with one extra step: when the server refuses the request because the
 * wp_rest or the store token is no longer valid (403 with the code rest_cookie_invalid_nonce or bad_nonce), it asks the server
 * for the two tokens of this visitor, puts them in the X-WP-Nonce and X-WC-Nonce headers and sends the request once more.
 * The tokens it got are used for every later request of the page. A request that is refused for another reason, and a
 * renewal that fails, give the first answer back unchanged.
 */
( function ( window ) {
	'use strict';

	var config = window.beltoftServicesFresh || {};
	var codes = [ 'rest_cookie_invalid_nonce', 'bad_nonce' ];
	var fresh = null;

	function withTokens( options ) {
		if ( ! fresh ) {
			return options;
		}

		var headers = Object.assign( {}, options.headers || {} );

		if ( 'X-WC-Nonce' in headers ) {
			headers[ 'X-WC-Nonce' ] = fresh.store;
		}

		if ( 'X-WP-Nonce' in headers ) {
			headers[ 'X-WP-Nonce' ] = fresh.rest;
		}

		return Object.assign( {}, options, { headers: headers } );
	}

	function renew() {
		return window.fetch( config.url, { credentials: 'same-origin', cache: 'no-store' } ).then( function ( response ) {
			return response.ok ? response.json() : null;
		} ).then( function ( tokens ) {
			if ( tokens && tokens.store && tokens.rest ) {
				fresh = { store: String( tokens.store ), rest: String( tokens.rest ) };
				return true;
			}

			return false;
		} ).catch( function () {
			return false;
		} );
	}

	window.beltoftServicesFetch = function ( url, options ) {
		options = options || {};

		return window.fetch( url, withTokens( options ) ).then( function ( response ) {
			if ( 403 !== response.status || ! config.url ) {
				return response;
			}

			return response.clone().json().catch( function () {
				return {};
			} ).then( function ( data ) {
				if ( codes.indexOf( data && data.code ) < 0 ) {
					return response;
				}

				return renew().then( function ( renewed ) {
					return renewed ? window.fetch( url, withTokens( options ) ) : response;
				} );
			} );
		} );
	};
}( window ) );
