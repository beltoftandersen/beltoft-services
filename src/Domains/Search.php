<?php
/** Public availability search. @package BeltoftServices */
namespace BeltoftServices\Domains;

use BeltoftServices\Api\Routes;
use BeltoftServices\Api\Tokens;
use BeltoftServices\Billing\TaxNote;
use BeltoftServices\RateLimit;
use BeltoftServices\Settings;

defined( 'ABSPATH' ) || exit;

final class Search {
	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_shortcode( 'beltoft_domain_search', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'beltoft_domain_transfer', array( __CLASS__, 'transfer_shortcode' ) );
		add_action( Sync::HOOK, array( __CLASS__, 'cleanup' ) );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'retry_header' ), 10, 1 );
	}

	/**
	 * A refused search says when to try again: the Retry-After header and a retry_after value (seconds) in the answer.
	 *
	 * @param mixed $response The REST response.
	 * @return mixed
	 */
	public static function retry_header( $response ) {
		if ( ! $response instanceof \WP_REST_Response || 429 !== $response->get_status() ) { return $response; }
		$data = $response->get_data();
		if ( ! is_array( $data ) || ! isset( $data['data']['retry_after'] ) ) { return $response; }
		$seconds = max( 1, (int) $data['data']['retry_after'] );
		$response->header( 'Retry-After', (string) $seconds );
		$data['retry_after'] = $seconds;
		$response->set_data( $data );
		return $response;
	}

	/** Daily: delete the expired cached availability answers. Without an object cache they are transients in the options table, which only a read removes. */
	public static function cleanup(): int {
		global $wpdb;
		if ( wp_using_ext_object_cache() ) { return 0; }
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- options table housekeeping, always fresh.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d LIMIT 500", $wpdb->esc_like( '_transient_timeout_beltoft_services_dsearch_' ) . '%', time() ) );
		foreach ( (array) $names as $name ) {
			delete_transient( substr( (string) $name, strlen( '_transient_timeout_' ) ) );
		}
		return count( (array) $names );
	}

	public static function routes(): void {
		register_rest_route( Routes::NAMESPACE, '/domains/check', array(
			'methods' => \WP_REST_Server::READABLE,
			'callback' => array( __CLASS__, 'rest_check' ),
			'permission_callback' => '__return_true',
			'args' => array(
				'name' => array( 'type' => 'string', 'required' => true ),
				// The tax display the page prints its prices in (the checkout shows the cart's display, which a REST call cannot know).
				'tax'  => array( 'type' => 'string', 'required' => false, 'enum' => array( 'incl', 'excl' ) ),
				// The search page asks in two parts at once, so the quick extensions show before the slow registries answer, and 'quick' for an answer from public DNS and RDAP without the registrar. Without it: everything in one answer.
				'part' => array( 'type' => 'string', 'required' => false, 'enum' => array( 'first', 'rest', 'quick' ) ),
			),
		) );
	}

	public static function rest_check( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		// A token holder (REST token, OAuth, MCP) gets the plain answer; the browser of a visitor also gets the prices as the page prints them.
		$name   = (string) $request['name'];
		$decor  = null === Tokens::current();
		$tax    = (string) $request->get_param( 'tax' );
		$part   = (string) $request->get_param( 'part' );
		$result = $decor && in_array( $tax, array( 'incl', 'excl' ), true ) ? TaxNote::in( $tax, static fn() => self::visitor_search( $name, true, $part ) ) : self::visitor_search( $name, $decor, $part );
		if ( is_wp_error( $result ) ) { return $result; }
		// A token holder's prices are excluding tax and carry their currency.
		if ( null !== Tokens::current() ) { $result['currency'] = (string) get_woocommerce_currency(); }
		$response = new \WP_REST_Response( $result, 200 );
		// Only this browser may keep it, briefly: shared caches must not hold availability.
		$response->header( 'Cache-Control', 'private, max-age=60' );
		return $response;
	}

	/**
	 * A search made for the visitor of this request: the per-visitor limits, the length check and find().
	 * The REST route and the Bricks query type both come through here, so they cannot differ.
	 */
	public static function visitor_search( string $name, bool $decorate = true, string $part = '' ): array|\WP_Error {
		$id = RateLimit::visitor();
		// The second part of a search counts in a bucket of its own, so one search in two parts costs the visitor one search.
		$bucket     = in_array( $part, array( 'rest', 'quick' ), true ) ? '-' . $part : '';
		/** Searches allowed per visitor: per minute and per hour. */
		$per_minute = (int) apply_filters( 'beltoft_services_domain_search_limit', 20 );
		$per_hour   = 200;
		// The windows are fixed, so the counter starts again when the window ends: that is the wait.
		$wait = 0;
		if ( RateLimit::exceeded( $id, 'domain-search' . $bucket, $per_minute ) ) {
			$wait = RateLimit::seconds_left( MINUTE_IN_SECONDS );
		} elseif ( RateLimit::exceeded( $id, 'domain-search-hour' . $bucket, $per_hour, HOUR_IN_SECONDS ) ) {
			$wait = RateLimit::seconds_left( HOUR_IN_SECONDS );
		}
		if ( $wait > 0 ) {
			return new \WP_Error( 'rate_limited', __( 'Too many searches. Please wait a minute.', 'beltoft-services' ), array( 'status' => 429, 'retry_after' => $wait ) );
		}
		if ( strlen( $name ) > 253 ) {
			return new \WP_Error( 'bad_domain', __( 'A valid domain name is required.', 'beltoft-services' ), array( 'status' => 400 ) );
		}
		$found = self::find( $name, false, $part );
		return $decorate && ! is_wp_error( $found ) ? self::decorate( $found ) : $found;
	}

	/**
	 * Adds what a page needs to print the prices: per result price_text (plain, the shop's tax display) and price_html (passes
	 * beltoft_services_price_html), and per answer tax ('incl' or 'excl') and currency. find() itself keeps its shape (API and MCP answers).
	 *
	 * @param array<string, mixed> $found Answer of find().
	 * @return array<string, mixed>
	 */
	public static function decorate( array $found ): array {
		foreach ( (array) ( $found['results'] ?? array() ) as $i => $item ) {
			$price = isset( $item['price'] ) && null !== $item['price'] && is_numeric( $item['price'] ) ? $item['price'] + 0 : null;
			$tld   = null !== $price ? self::tld_of( (string) ( $item['domain'] ?? '' ) ) : '';
			$found['results'][ $i ]['price_text'] = self::price_text( $price );
			$found['results'][ $i ]['price_html'] = self::price_html( $price, 'domain-price', false, $tld );
			// The plain figure as a renderer too (a Bricks row prints it inside a sentence): the same listener rule as price_html.
			$found['results'][ $i ]['price_text_html'] = null !== $price ? self::price_html( $price, 'domain-price', true, $tld ) : '';
		}
		$found['tax']      = TaxNote::display();
		$found['currency'] = (string) get_woocommerce_currency();
		return $found;
	}

	/** IDNA and DNS label validation for a full name: the same rules as HostName::normalise(), so the search and the rest of the plugin accept the same names. */
	public static function normalise( string $name ): string|\WP_Error {
		$ascii = HostName::normalise( $name );
		return null === $ascii ? new \WP_Error( 'bad_domain', __( 'A valid domain name is required.', 'beltoft-services' ) ) : $ascii;
	}

	/**
	 * The registrar's answer for these names. Availability is cached for a few minutes (prices are
	 * not: they are read from the price table each time), a lookup that has to reach the registrar
	 * (also a fresh one) counts against a site-wide hourly cap, and an order always asks again ($fresh) so a cached
	 * answer is never what a domain is sold on. Failures are not cached.
	 *
	 * @param array<int, array<string, string>> $check Names and extensions.
	 * @param bool                               $fresh Skip the cache.
	 */
	private static function availability( array $check, bool $fresh ): array|\WP_Error {
		/** Seconds an availability answer is kept; 0 turns the cache off. */
		$ttl = (int) apply_filters( 'beltoft_services_domain_search_cache_ttl', 5 * MINUTE_IN_SECONDS );
		// Every cached answer expires (never more than an hour), so none stays behind.
		$ttl = max( 0, min( $ttl, HOUR_IN_SECONDS ) );
		$key = 'beltoft_services_dsearch_' . md5( (string) wp_json_encode( $check ) );

		if ( ! $fresh && $ttl > 0 ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) { return $cached; }
		}

		/** Registrar lookups allowed per hour for the whole site; 0 means no cap. */
		$cap = (int) apply_filters( 'beltoft_services_domain_lookup_limit', 600 );
		// Public searches stop at 80% of the cap; an order's own lookup has a bucket of its own (and a per-visitor limit), so paying customers keep headroom.
		if ( $fresh ) {
			$order_cap = 600;
			$per_visit = (int) apply_filters( 'beltoft_services_domain_order_lookup_visitor_limit', 60 );
			$busy      = RateLimit::exceeded( 0, 'domain-order-lookups', $order_cap, HOUR_IN_SECONDS ) || RateLimit::exceeded( RateLimit::visitor(), 'domain-order-lookups', $per_visit, HOUR_IN_SECONDS );
		} else {
			$busy = $cap > 0 && RateLimit::exceeded( 0, 'domain-registrar-lookups', (int) ceil( $cap * 0.8 ), HOUR_IN_SECONDS );
		}
		if ( $busy ) {
			return new \WP_Error( 'search_busy', __( 'Domain search is busy right now. Please try again later.', 'beltoft-services' ), array( 'status' => 429, 'retry_after' => RateLimit::seconds_left( HOUR_IN_SECONDS ) ) );
		}

		$reply = Clients::registrar()->request( 'POST', '/domains/check', array( 'domains' => $check, 'with_price' => false ) );
		// The registrar's own codes and explanations are for staff only: visitors get one generic answer.
		if ( is_wp_error( $reply ) ) { return new \WP_Error( 'registrar_unavailable', __( 'Domain search is not available right now. Try again in a few minutes.', 'beltoft-services' ), array( 'status' => 503 ) ); }
		if ( $ttl > 0 ) { set_transient( $key, $reply, $ttl ); }

		return $reply;
	}

	/**
	 * A short plain note shown with an extension in the search results, where it matters to the buyer.
	 * Sites can change or add notes with the beltoft_services_domain_tld_notes filter.
	 */
	public static function note( string $tld ): string {
		$notes = (array) apply_filters( 'beltoft_services_domain_tld_notes', array(
			'dev' => __( 'Websites on this extension need HTTPS.', 'beltoft-services' ),
			'app' => __( 'Websites on this extension need HTTPS.', 'beltoft-services' ),
			'eu'  => __( 'The registrant must be in the EU.', 'beltoft-services' ),
			// Private persons may register .dk (since 2026-10-27); only a business gives a VAT number (owner 2026-11-26: say both).
			'dk'  => __( 'Private persons and businesses can register .dk. A business gives its VAT number at checkout.', 'beltoft-services' ),
		) );
		return (string) ( $notes[ strtolower( ltrim( $tld, '.' ) ) ] ?? '' );
	}

	/** @return array|\WP_Error */
	public static function find( string $input, bool $fresh = false, string $part = '' ): array|\WP_Error {
		$input = trim( $input );
		$featured = Settings::get( 'domain_featured_tlds' );
		$featured = is_string( $featured ) ? $featured : 'com,net,org,eu';
		$tlds = array_values( array_filter( array_map( static fn( $s ) => strtolower( trim( $s, ". \t\r\n" ) ), explode( ',', $featured ) ) ) );
		if ( str_contains( $input, '.' ) ) {
			$full = self::normalise( $input );
			if ( is_wp_error( $full ) ) { return $full; }
			$parts = explode( '.', $full );
			$label = $parts[0];
			$typed_tld = implode( '.', array_slice( $parts, 1 ) );
			$tlds = array_values( array_unique( array_merge( array( $typed_tld ), $tlds ) ) );
		} else {
			$ascii = function_exists( 'idn_to_ascii' ) ? idn_to_ascii( $input, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46 ) : false;
			$label = false === $ascii ? '' : strtolower( $ascii );
			if ( ! HostName::label( $label ) ) { return new \WP_Error( 'bad_domain', __( 'A valid domain label is required.', 'beltoft-services' ) ); }
		}
		$tlds = self::part_of( $tlds, str_contains( $input, '.' ), $part );
		$domains = array();
		$check = array();
		if ( ! $tlds ) { return array( 'results' => array() ); }
		foreach ( $tlds as $tld ) {
			$full = self::normalise( $label . '.' . $tld );
			if ( is_wp_error( $full ) ) { continue; }
			$domains[] = array( 'domain' => $full, 'tld' => $tld );
			if ( Prices::sellable( $tld ) && ( 'dk' !== $tld || DkAgreement::ready() ) ) { $check[] = array( 'name' => $label, 'extension' => $tld ); }
		}
		if ( ! $domains ) { return new \WP_Error( 'bad_domain', __( 'A valid domain name is required.', 'beltoft-services' ) ); }
		$found = array();
		if ( 'quick' === $part ) {
			foreach ( QuickCheck::status( array_map( static fn( $c ) => $c['name'] . '.' . $c['extension'], $check ) ) as $domain => $quick ) {
				$found[ $domain ] = array( 'domain' => $domain, 'status' => $quick, 'quick' => true );
			}
		} elseif ( $check ) {
			$reply = self::availability( $check, $fresh );
			if ( is_wp_error( $reply ) ) { return $reply; }
			foreach ( (array) ( $reply['results'] ?? array() ) as $item ) {
				if ( is_array( $item ) && isset( $item['domain'] ) ) { $found[ strtolower( (string) $item['domain'] ) ] = $item; }
			}
		}
		$results = array();
		foreach ( $domains as $entry ) {
			$available = Prices::sellable( $entry['tld'] ) && ( 'dk' !== $entry['tld'] || DkAgreement::ready() );
			$item = $found[ $entry['domain'] ] ?? array();
			$status = ! $available ? 'not_sold' : ( ! empty( $item['is_premium'] ) ? 'premium' : ( 'free' === ( $item['status'] ?? '' ) ? 'free' : ( ! empty( $item['quick'] ) && 'checking' === $item['status'] ? 'checking' : 'taken' ) ) );
			$row = array( 'domain' => $entry['domain'], 'display' => HostName::display( $entry['domain'] ), 'status' => $status, 'price' => in_array( $status, array( 'free', 'taken' ), true ) ? Prices::price( $entry['tld'] ) : null, 'transfer' => 'taken' === $status, 'note' => self::note( $entry['tld'] ) );
			// Only a free transfer carries the key, so the shape the API and MCP return is unchanged for every other result.
			if ( 'taken' === $status && Prices::free_transfer( $entry['domain'] ) ) { $row['free_transfer'] = true; }
			$results[] = $row;
		}
		return array( 'results' => $results );
	}

	/**
	 * The extensions of one part of a search. 'first': the typed one and the quick ones (setting domain_quick_tlds), in the
	 * order of the list; 'rest': the others. No quick extensions: 'first' is all of them and 'rest' is none. '': all.
	 *
	 * @param list<string> $tlds  Typed extension first (when typed), then the featured ones.
	 * @param bool         $typed Whether the first entry is the typed extension.
	 * @return list<string>
	 */
	private static function part_of( array $tlds, bool $typed, string $part ): array {
		if ( 'first' !== $part && 'rest' !== $part ) { return $tlds; }
		$quick = Settings::get( 'domain_quick_tlds' );
		$quick = array_filter( array_map( static fn( $s ) => strtolower( trim( $s, ". \t\r\n" ) ), explode( ',', is_string( $quick ) ? $quick : '' ) ) );
		$first = array();
		foreach ( $tlds as $i => $tld ) {
			if ( ! $quick || ( $typed && 0 === $i ) || in_array( $tld, $quick, true ) ) { $first[] = $tld; }
		}
		return 'first' === $part ? $first : array_values( array_diff( $tlds, $first ) );
	}

	/** A yearly price (whole units, excluding tax) as the catalogue shows it: whole amounts without decimals, the shop's tax display, plain text. Empty for none. */
	public static function price_text( int|float|null $price ): string {
		if ( null === $price ) { return ''; }
		return TaxNote::text( (float) $price, self::decimals( $price ), Cart::domain_product(), '', false );
	}

	/**
	 * The same price as HTML for a page: it passes beltoft_services_price_html, so a site can show both tax displays. $plain: escaped plain
	 * text instead of the price markup (a Bricks tag). Empty for none.
	 *
	 * With an extension ($tld) the price is a renderer that works the price out again from the price table WHEN IT IS CALLED, for the
	 * currency then in force: a listener on a cacheable page that calls $render inside a window for another currency gets that currency's
	 * figure (or '' where the extension has no price in it), never this one relabelled. Without an extension the amount is fixed.
	 */
	public static function price_html( int|float|null $price, string $context = 'domain-price', bool $plain = false, string $tld = '' ): string {
		if ( '' !== $tld ) {
			return wp_kses_post( TaxNote::html( static fn( string $display = '' ): string => self::price_now( $tld, $plain ), $context ) );
		}
		if ( null === $price ) { return ''; }
		return wp_kses_post( TaxNote::html( (float) $price, $context, array( 'product' => Cart::domain_product(), 'decimals' => self::decimals( $price ), 'plain' => $plain ) ) );
	}

	/** The price of an extension in the currency and the tax display in force right now: price markup, or escaped plain text. '' for none. */
	private static function price_now( string $tld, bool $plain ): string {
		$price = Prices::price( $tld );
		if ( null === $price ) { return ''; }
		if ( $plain ) { return esc_html( self::price_text( $price ) ); }
		return wc_price( TaxNote::figure( (float) $price, Cart::domain_product() ), array( 'decimals' => self::decimals( $price ) ) );
	}

	/** The extension of a domain name: what follows its first dot. */
	public static function tld_of( string $domain ): string {
		$at = strpos( $domain, '.' );
		return false === $at ? '' : strtolower( substr( $domain, $at + 1 ) );
	}

	/** The decimals of a domain price in the display in force: the site's one rule (TaxNote::decimals_for()). */
	private static function decimals( int|float $price ): int {
		return TaxNote::decimals_for( TaxNote::figure( (float) $price, Cart::domain_product() ) );
	}

	/** The default visible strings of the form: the shortcode prints these, the Bricks element offers them as editable content. */
	public static function default_texts(): array {
		return array(
			'label'       => __( 'Find a domain', 'beltoft-services' ),
			'placeholder' => '',
			'button'      => __( 'Search', 'beltoft-services' ),
			'transfer'    => __( 'Transfer a domain you already own', 'beltoft-services' ),
		);
	}

	/** The default visible strings of the transfer form. */
	public static function transfer_texts(): array {
		return array(
			'label'       => __( 'Domain to transfer', 'beltoft-services' ),
			'placeholder' => '',
			'button'      => __( 'Continue', 'beltoft-services' ),
		);
	}

	/** Loads the script and the stylesheet of the search (once, however many forms are on the page). */
	public static function enqueue_assets(): void {
		$asset_dir = plugin_dir_path( BELTOFT_SERVICES_FILE ) . 'assets/';
		self::enqueue_style();
		FreshNonces::enqueue();
		wp_enqueue_script( 'beltoft-services-domain-search', plugins_url( 'assets/domain-search.js', BELTOFT_SERVICES_FILE ), array( 'wp-i18n', FreshNonces::HANDLE ), (string) filemtime( $asset_dir . 'domain-search.js' ), true );
		wp_set_script_translations( 'beltoft-services-domain-search', 'beltoft-services', plugin_dir_path( BELTOFT_SERVICES_FILE ) . 'languages' );
	}

	/** Only the stylesheet: the search form that submits to the page needs no script. */
	public static function enqueue_style(): void {
		$asset_dir = plugin_dir_path( BELTOFT_SERVICES_FILE ) . 'assets/';
		wp_enqueue_style( 'beltoft-services-domain-search', plugins_url( 'assets/domain-search.css', BELTOFT_SERVICES_FILE ), array(), (string) filemtime( $asset_dir . 'domain-search.css' ) );
	}

	/** The data-* attributes the script reads from the form's root element: the two endpoints and the two nonces. */
	public static function root_data(): array {
		return array(
			'data-check'      => esc_url( rest_url( Routes::NAMESPACE . '/domains/check' ) ),
			'data-cart'       => esc_url( rest_url( Routes::NAMESPACE . '/domains/cart' ) ),
			'data-transfer-dns' => esc_url( rest_url( Routes::NAMESPACE . '/domains/transfer-dns' ) ),
			'data-nonce'      => wp_create_nonce( 'wc_store_api' ),
			'data-rest-nonce' => wp_create_nonce( 'wp_rest' ),
		);
	}

	/**
	 * What is inside the form's root element: label, input, button, the optional transfer link and the empty results list.
	 *
	 * @param array  $texts        Optional label, placeholder, button and transfer link text; an empty or missing one falls back to the default.
	 *                             The placeholder has no default here (the script supplies example.com).
	 * @param string $transfer_url Where the transfer section is (for example #transfer). Empty: no transfer link, and a taken
	 *                             domain in the results has no link either.
	 */
	public static function inner_markup( array $texts = array(), string $transfer_url = '' ): string {
		$texts       = array_merge( self::default_texts(), array_filter( array_map( 'strval', $texts ), 'strlen' ) );
		$placeholder = '' !== $texts['placeholder'] ? ' placeholder="' . esc_attr( $texts['placeholder'] ) . '"' : '';
		$link        = '' !== trim( $transfer_url ) ? '<p class="beltoft-domain-search__transfer"><a href="' . esc_url( trim( $transfer_url ) ) . '">' . esc_html( $texts['transfer'] ) . '</a></p>' : '';
		return '<label for="beltoft-domain-name">' . esc_html( $texts['label'] ) . '</label><input id="beltoft-domain-name" type="search" autocomplete="off"' . $placeholder . '><button type="button">' . esc_html( $texts['button'] ) . '</button>' . $link . '<div class="beltoft-domain-results" aria-live="polite"></div>';
	}

	/** What is inside the transfer form's root element: label, domain input, button and the empty result. */
	public static function transfer_markup( array $texts = array() ): string {
		$texts       = array_merge( self::transfer_texts(), array_filter( array_map( 'strval', $texts ), 'strlen' ) );
		$placeholder = '' !== $texts['placeholder'] ? ' placeholder="' . esc_attr( $texts['placeholder'] ) . '"' : '';
		return '<label for="beltoft-transfer-domain">' . esc_html( $texts['label'] ) . '</label><input id="beltoft-transfer-domain" type="text" inputmode="url" autocomplete="off"' . $placeholder . '><button type="button">' . esc_html( $texts['button'] ) . '</button><div class="beltoft-domain-transfer-result" aria-live="polite"></div>';
	}

	/** [beltoft_domain_transfer]: the transfer form on its own, for a section apart from the search. */
	public static function transfer_shortcode(): string {
		self::enqueue_assets();
		$attributes = '';
		foreach ( self::root_data() as $name => $value ) { $attributes .= ' ' . $name . '="' . esc_attr( $value ) . '"'; }
		return '<div class="beltoft-domain-transfer-box"' . $attributes . '>' . self::transfer_markup() . '</div>';
	}

	/**
	 * [beltoft_domain_search transfer_url="#transfer"]: the search form. With transfer_url, a link to the transfer section
	 * shows under the form and on each taken domain.
	 *
	 * @param array|string $atts Shortcode attributes.
	 */
	public static function shortcode( $atts = array() ): string {
		$atts = shortcode_atts( array( 'transfer_url' => '' ), is_array( $atts ) ? $atts : array(), 'beltoft_domain_search' );
		self::enqueue_assets();
		$attributes = '';
		foreach ( self::root_data() as $name => $value ) { $attributes .= ' ' . $name . '="' . esc_attr( $value ) . '"'; }
		return '<div class="beltoft-domain-search"' . $attributes . '>' . self::inner_markup( array(), (string) $atts['transfer_url'] ) . '</div>';
	}
}
