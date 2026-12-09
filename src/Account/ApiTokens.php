<?php
/**
 * The Security section of My Account: personal API tokens and the API guide.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Account;

use BeltoftServices\Api\Routes;
use BeltoftServices\Mcp\Access;
use BeltoftServices\Mcp\Audit;
use BeltoftServices\Mcp\Endpoint;
use BeltoftServices\Oauth\Grants;
use BeltoftServices\Api\Tokens;
use BeltoftServices\RateLimit;
use BeltoftServices\StepUp;

defined( 'ABSPATH' ) || exit;

/**
 * A plain form with a nonce, printed on the theme's Security tab through the beltoft_account_security_sections
 * action, or under the Account details form when the theme says it has no such tab (filter
 * beltoft_services_api_tokens_on_security_tab). A new token is shown in the reply to the post that
 * made it, once: nothing keeps the secret, and a reload shows only the list.
 */
final class ApiTokens {

	/**
	 * The step-up purpose of making a Full access token.
	 */
	public const PURPOSE = 'api_token';

	/**
	 * Name of the posted field that says what to do (create or revoke).
	 */
	public const FIELD = 'beltoft_api_token';

	/**
	 * Nonce action.
	 */
	public const NONCE = 'beltoft_services_api_token';

	/**
	 * Wrong codes allowed when asking for a Full access token, and how long they count (seconds).
	 */
	public const MAX_FAILS   = 5;
	public const FAIL_WINDOW = 900;

	/**
	 * What the last post did: ok, message and a new password shown once.
	 *
	 * @var array{ok: bool, message: string, password: string}|null
	 */
	private static $result = null;

	/**
	 * What the customer had typed in the form when a code was sent or refused, so the form comes back filled: name, scope, sent.
	 *
	 * @var array{name: string, scope: string, sent: bool}
	 */
	private static $prefill = array( 'name' => '', 'scope' => '', 'sent' => false );

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( __CLASS__, 'handle' ), 5 );
		add_action( 'woocommerce_after_edit_account_form', array( __CLASS__, 'render_under_form' ) );
		add_action( 'beltoft_account_security_sections', array( __CLASS__, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'beltoft_services_stepup_purposes', array( __CLASS__, 'stepup_purposes' ) );
		add_filter( 'beltoft_services_stepup_text', array( __CLASS__, 'stepup_text' ), 10, 2 );
	}

	/**
	 * Registers the purpose of the code step before a Full access token.
	 *
	 * @param array<int, string> $purposes Purposes so far.
	 * @return array<int, string>
	 */
	public static function stepup_purposes( $purposes ): array {
		return array_merge( (array) $purposes, array( self::PURPOSE ) );
	}

	/**
	 * What the code email says this purpose is for.
	 *
	 * @param string $text    Text so far.
	 * @param string $purpose The purpose.
	 */
	public static function stepup_text( $text, $purpose ): string {
		return self::PURPOSE === $purpose ? __( 'making a Full access API token', 'beltoft-services' ) : (string) $text;
	}

	/**
	 * Whether the theme prints the section on its Security tab, so not under the Account details form.
	 */
	public static function on_security_tab(): bool {
		/**
		 * Whether the theme has a Security tab that prints the API tokens (action beltoft_account_security_sections).
		 *
		 * @param bool $on Default false: the section goes under the Account details form.
		 */
		return (bool) apply_filters( 'beltoft_services_api_tokens_on_security_tab', false );
	}

	/**
	 * Listener of woocommerce_after_edit_account_form: the section, unless the Security tab has it.
	 */
	public static function render_under_form(): void {
		if ( ! self::on_security_tab() ) {
			self::render();
		}
	}

	/**
	 * The layout stylesheet and the copy script, on the pages that can show the section.
	 */
	public static function assets(): void {
		if ( ! is_user_logged_in() || ! function_exists( 'is_wc_endpoint_url' ) || ! ( is_wc_endpoint_url( 'edit-account' ) || is_wc_endpoint_url( 'security' ) || is_wc_endpoint_url( 'edit-address' ) ) ) {
			return;
		}

		Panel::style();
		wp_enqueue_script( 'beltoft-services-api-tokens', plugins_url( 'assets/api-tokens.js', BELTOFT_SERVICES_FILE ), array( \BeltoftServices\Status::HANDLE, \BeltoftServices\Status::API_HANDLE ), \BeltoftServices\Assets::version( 'assets/api-tokens.js' ), true );
		wp_localize_script(
			'beltoft-services-api-tokens',
			'beltoftApiTokens',
			array(
				'strings' => array(
					'name'     => __( 'Enter a name for the token.', 'beltoft-services' ),
					'sending'  => __( 'Sending the code…', 'beltoft-services' ),
					'creating' => __( 'Creating the token…', 'beltoft-services' ),
					'working'  => __( 'Working…', 'beltoft-services' ),
				),
			)
		);
	}

	/**
	 * Listener of template_redirect: a posted token form.
	 */
	public static function handle(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in process().
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST[ self::FIELD ] ) || ! is_user_logged_in() ) {
			return;
		}

		$post = array(
			'action' => sanitize_key( wp_unslash( $_POST[ self::FIELD ] ) ),
			'name'   => isset( $_POST['token_name'] ) ? sanitize_text_field( wp_unslash( $_POST['token_name'] ) ) : '',
			'scope'  => isset( $_POST['token_scope'] ) ? sanitize_key( wp_unslash( $_POST['token_scope'] ) ) : '',
			'uuid'   => isset( $_POST['token_uuid'] ) ? sanitize_text_field( wp_unslash( $_POST['token_uuid'] ) ) : '',
			'secret' => isset( $_POST['token_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['token_secret'] ) ) : '',
			'family' => isset( $_POST['app_family'] ) ? sanitize_key( wp_unslash( $_POST['app_family'] ) ) : '',
			'allow'  => isset( $_POST['mcp_allow'] ) ? sanitize_key( wp_unslash( $_POST['mcp_allow'] ) ) : '',
			'nonce'  => isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		// The reply may carry a secret.
		nocache_headers();
		self::$result = self::process( get_current_user_id(), $post );
	}

	/**
	 * Does one posted action for a customer.
	 *
	 * @param int                  $user_id Customer.
	 * @param array<string, mixed> $post    action (create, revoke), name, scope, uuid, nonce.
	 * @return array{ok: bool, message: string, password: string}
	 */
	public static function process( int $user_id, array $post ): array {
		if ( ! wp_verify_nonce( (string) ( $post['nonce'] ?? '' ), self::NONCE ) ) {
			return array( 'ok' => false, 'message' => __( 'This page expired. Reload it and try again.', 'beltoft-services' ), 'password' => '' );
		}

		if ( 'revoke' === ( $post['action'] ?? '' ) ) {
			return Tokens::revoke( $user_id, (string) ( $post['uuid'] ?? '' ) )
				? array( 'ok' => true, 'message' => __( 'The token was revoked.', 'beltoft-services' ), 'password' => '' )
				: array( 'ok' => false, 'message' => __( 'That token was not found.', 'beltoft-services' ), 'password' => '' );
		}

		if ( 'disconnect' === ( $post['action'] ?? '' ) ) {
			return Grants::disconnect( $user_id, (string) ( $post['family'] ?? '' ) )
				? array( 'ok' => true, 'message' => __( 'The app was disconnected.', 'beltoft-services' ), 'password' => '' )
				: array( 'ok' => false, 'message' => __( 'That app was not found.', 'beltoft-services' ), 'password' => '' );
		}

		if ( 'mcp_switch' === ( $post['action'] ?? '' ) ) {
			$allow = '1' === (string) ( $post['allow'] ?? '' );
			Access::set_user( $user_id, $allow );

			return array( 'ok' => true, 'message' => $allow ? __( 'Apps may connect to your account.', 'beltoft-services' ) : __( 'Apps can no longer use your account.', 'beltoft-services' ), 'password' => '' );
		}

		if ( 'send_code' === ( $post['action'] ?? '' ) ) {
			self::$prefill = array( 'name' => (string) ( $post['name'] ?? '' ), 'scope' => (string) ( $post['scope'] ?? '' ), 'sent' => false );
			$sent          = StepUp::send( $user_id, self::PURPOSE );

			if ( is_wp_error( $sent ) ) {
				return array( 'ok' => false, 'message' => $sent->get_error_message(), 'password' => '' );
			}

			self::$prefill['sent'] = true;

			/* translators: %s: the account email with part of the name hidden. */
			return array( 'ok' => true, 'message' => sprintf( __( 'We sent a code to %s.', 'beltoft-services' ), StepUp::masked_email( $user_id ) ), 'password' => '' );
		}

		if ( 'create' !== ( $post['action'] ?? '' ) ) {
			return array( 'ok' => false, 'message' => '', 'password' => '' );
		}

		$stepped = false;

		if ( Tokens::FULL === ( $post['scope'] ?? '' ) ) {
			if ( RateLimit::count( $user_id, 'token_code_fails', self::FAIL_WINDOW ) >= self::MAX_FAILS ) {
				return array( 'ok' => false, 'message' => __( 'Too many wrong attempts. Please wait a few minutes and try again.', 'beltoft-services' ), 'password' => '' );
			}

			if ( ! StepUp::verify( $user_id, (string) ( $post['secret'] ?? '' ), self::PURPOSE ) ) {
				RateLimit::hit( $user_id, 'token_code_fails', self::FAIL_WINDOW );
				self::$prefill = array( 'name' => (string) ( $post['name'] ?? '' ), 'scope' => (string) ( $post['scope'] ?? '' ), 'sent' => false );

				return array(
					'ok'       => false,
					'message'  => \BeltoftServices\StepUp::refusal( $user_id, self::PURPOSE ),
					'password' => '',
				);
			}

			RateLimit::reset( $user_id, 'token_code_fails', self::FAIL_WINDOW );
			$stepped = true;
		}

		$made = Tokens::create( $user_id, (string) ( $post['name'] ?? '' ), (string) ( $post['scope'] ?? '' ), $stepped );

		if ( is_wp_error( $made ) ) {
			return array( 'ok' => false, 'message' => $made->get_error_message(), 'password' => '' );
		}

		return array( 'ok' => true, 'message' => __( 'Your token is ready. Copy it now: it is not shown again.', 'beltoft-services' ), 'password' => $made['password'] );
	}

	/**
	 * The "How to use the API" guide of the page when no documentation address is set: the two example commands and the table of
	 * requests, in one place for the classic template and the v2 dashboard.
	 *
	 * @param string $username Login name.
	 * @param string $base     Base address of the API, with a trailing slash.
	 * @return array{examples: array{0: string, 1: string}, rows: array<int, array{0: string, 1: string, 2: string}>}
	 */
	public static function guide( string $username, string $base ): array {
		$read    = __( 'Read', 'beltoft-services' );
		$actions = __( 'Actions', 'beltoft-services' );

		return array(
			'examples' => array(
				'curl -u "' . $username . ':YOUR TOKEN" ' . $base . 'resources/123',
				'curl -u "' . $username . ':YOUR TOKEN" -X POST ' . $base . 'resources/123/actions/reboot',
			),
			'rows'     => array(
				array( 'GET resources/123', __( 'Status of a service.', 'beltoft-services' ), $read ),
				array( 'GET resources/123/metrics', __( 'Usage figures of a server.', 'beltoft-services' ), $read ),
				array( 'GET usage', __( 'Current usage of your servers.', 'beltoft-services' ), $read ),
				array( 'GET resources/123/dns-records', __( 'The DNS records of a domain.', 'beltoft-services' ), $read ),
				array( 'GET domains/check', __( 'Whether a domain name is available.', 'beltoft-services' ), $read ),
				array( 'POST resources/123/actions/reboot', __( 'Asks for an action on a service, for example start, shutdown or restart. The reply is 202 and the work runs in the background.', 'beltoft-services' ), $actions ),
				array( 'PUT or DELETE resources/123/dns-records/A/www', __( 'Sets or removes one DNS record set.', 'beltoft-services' ), $actions ),
			),
		);
	}

	/**
	 * The Claude Code command that adds the server.
	 *
	 * With no token the command builds the header itself, from YOUR_TOKEN typed by hand (the pipe through tr works with
	 * both GNU and macOS base64). With a token the header is filled in.
	 *
	 * @param string $url      MCP address.
	 * @param string $username Login name.
	 * @param string $token    The token, or empty for the template.
	 */
	public static function command( string $url, string $username, string $token ): string {
		$start = 'claude mcp add --transport http beltoft ' . $url . ' --header ';

		if ( '' !== $token ) {
			return $start . '"Authorization: Basic ' . base64_encode( $username . ':' . $token ) . '"'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic header, not obfuscation.
		}

		return $start . '"Authorization: Basic $(printf \'%s\' ' . self::quote( $username . ':YOUR_TOKEN' ) . ' | base64 | tr -d \'\\n\')"';
	}

	/**
	 * A word in single quotes for a POSIX shell.
	 *
	 * @param string $text Text.
	 */
	private static function quote( string $text ): string {
		return "'" . str_replace( "'", "'\\''", $text ) . "'";
	}

	/**
	 * The command with the token of this response filled in, empty when no token was just made. Built for the
	 * reply to the post only: nothing keeps it.
	 *
	 * @param string $username Login name.
	 */
	private static function fresh_command( string $username ): string {
		if ( ! is_array( self::$result ) || '' === self::$result['password'] ) {
			return '';
		}

		return self::command( Endpoint::url(), $username, preg_replace( '/[^A-Za-z0-9]/', '', self::$result['password'] ) ?? '' );
	}

	/**
	 * Prints the section.
	 */
	public static function render(): void {
		if ( ! is_user_logged_in() ) {
			return;
		}

		$user = wp_get_current_user();

		wc_get_template(
			'api-tokens.php',
			array(
				'tokens'   => Tokens::all( $user->ID ),
				'scopes'   => Tokens::scopes(),
				'levels'   => Tokens::levels(),
				'step_up'  => StepUp::ask( $user->ID, self::PURPOSE ),
				'prefill'  => self::$prefill,
				'audit'    => array_slice( array_reverse( Audit::lines( $user->ID ) ), 0, 20 ),
				'result'   => self::$result,
				'nonce'    => wp_create_nonce( self::NONCE ),
				'field'    => self::FIELD,
				'base'     => rest_url( Routes::NAMESPACE . '/' ),
				'username' => $user->user_login,
				'max'      => Tokens::MAX,
				'docs_url' => \BeltoftServices\Api\Reference::page_url(),
				'mcp'      => array(
					'on'      => Access::enabled(),
					'allowed' => Access::user_allowed( $user->ID ),
					'url'     => Endpoint::url(),
					'command' => self::command( Endpoint::url(), $user->user_login, '' ),
					'fresh'   => self::fresh_command( $user->user_login ),
					'apps'    => Access::enabled() ? Grants::connections( $user->ID ) : array(),
				),
			),
			'beltoft-services/account/',
			BELTOFT_SERVICES_PATH . 'templates/account/'
		);
	}
}
