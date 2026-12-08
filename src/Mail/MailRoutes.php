<?php
/**
 * REST routes of an email domain: mailboxes, aliases, the DNS check and the one-time password reveal.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Mail;

use BeltoftServices\Domains\DnsWatchSettings;
use BeltoftServices\Mail\Email;
use BeltoftServices\Account\ServiceArea;
use BeltoftServices\Api\Routes;
use BeltoftServices\Domains\ManualCheck;
use BeltoftServices\Jobs;
use BeltoftServices\RateLimit;
use BeltoftServices\Resource;
use BeltoftServices\StepUp;

defined( 'ABSPATH' ) || exit;

/**
 * Under beltoft-services/v1/resources/<id>/ . Every route goes through Routes::guard() like the other customer routes
 * (logged in with the wp_rest nonce, a rate limit, the license's owner), and the work is done by Mailboxes, Aliases and
 * MailDns, which check that the domain is ready and keep every name inside it.
 *
 * - GET    mail                              the whole picture (MailView)
 * - POST   mail/mailboxes                    local, name (202: queued as the action mailbox_create; read GET resources/<id> last_result)
 * - DELETE mail/mailboxes/<email>            confirm (the word DELETE)
 * - POST   mail/mailboxes/<email>/password   a new password (202: queued as mailbox_password); `password` optional: typed one is never shown again, else kept for one reveal
 * - POST   mail/aliases                      address (the part before the @), goto
 * - DELETE mail/aliases/<address>
 * - POST   mail-domains                     mode (ours or own), domain: adds a domain to the plan
 * - DELETE mail-domains/<domain>             removes an extra domain of the plan
 * - POST   mail/dns/check                    reads public DNS now (202: queued as mail_dns_check)
 * - POST   mail-reveal                       email: the password, once (never reachable with an API token)
 *
 * A password is in no reply except the one of mail-reveal, which is never cached.
 */
final class MailRoutes {

	/** The word typed to delete a mailbox. */
	public const CONFIRM_DELETE = 'DELETE';

	/** Requests per user and window for the reveal. */
	public const REVEAL_LIMIT = 5;

	/** Mailbox and alias changes per resource and hour, so a loop cannot fill a mail server. */
	public const CHANGE_LIMIT = 60;

	/** DNS checks per resource and hour. */
	public const CHECK_LIMIT = 20;

	/** The step-up purpose of showing or resetting a mailbox password. */
	public const STEP_PURPOSE = 'mail_password';

	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'beltoft_services_stepup_purposes', array( __CLASS__, 'stepup_purposes' ) );
		add_filter( 'beltoft_services_stepup_text', array( __CLASS__, 'stepup_text' ), 10, 2 );
	}

	/**
	 * Registers the purpose of the code step before a mailbox password is shown or reset.
	 *
	 * @param array<int, string> $purposes Purposes so far.
	 * @return array<int, string>
	 */
	public static function stepup_purposes( $purposes ): array {
		return array_merge( (array) $purposes, array( self::STEP_PURPOSE ) );
	}

	/**
	 * What the code email says this purpose is for.
	 *
	 * @param string $text    Text so far.
	 * @param string $purpose The purpose.
	 */
	public static function stepup_text( $text, $purpose ): string {
		return self::STEP_PURPOSE === $purpose ? __( 'showing or changing a mailbox password', 'beltoft-services' ) : (string) $text;
	}

	/** The refusal of a code that was already used up by another request. */
	private static function refused_code(): \WP_REST_Response {
		$response = rest_convert_error_to_response( new \WP_Error( 'step_up', StepUp::refusal( get_current_user_id(), self::STEP_PURPOSE ), array( 'status' => 403 ) ) );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * The code check of a password route: a refusal response, or null when the emailed code is right (not used up yet).
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	private static function stepped( \WP_REST_Request $request ): ?\WP_REST_Response {
		$refused = StepUp::demand( $request, self::STEP_PURPOSE );

		if ( ! $refused ) {
			return null;
		}

		$response = rest_convert_error_to_response( $refused );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	public static function routes(): void {
		$id    = array( 'id' => array( 'type' => 'integer', 'minimum' => 1, 'required' => true ) );
		$base  = '/resources/(?P<id>\d+)/mail';
		$email = array( 'email' => array( 'type' => 'string', 'required' => true, 'description' => 'The mailbox address.' ) );
		$ns    = Routes::NAMESPACE;

		register_rest_route( $ns, $base, array(
			'methods'             => \WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'overview' ),
			'permission_callback' => 'is_user_logged_in',
			'args'                => $id,
		) );
		register_rest_route( $ns, $base . '/mailboxes', array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'create_mailbox' ),
			'permission_callback' => 'is_user_logged_in',
			'args'                => $id + array(
				'local' => array( 'type' => 'string', 'required' => true, 'description' => 'The part before the @.' ),
				'name'  => array( 'type' => 'string', 'description' => 'The name shown for the mailbox.' ),
				'quota_mb' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'The size in MB, up to the size of the plan. Default: the size of the plan.' ),
				'password' => array( 'type' => 'string', 'description' => 'Optional. The password for the mailbox, 10 to 128 characters with a letter and a digit. Without it a password is generated and the customer shows it once in the dashboard.' ),
			),
		) );
		register_rest_route( $ns, $base . '/mailboxes/(?P<email>[^/]+)', array(
			'methods'             => \WP_REST_Server::DELETABLE,
			'callback'            => array( __CLASS__, 'delete_mailbox' ),
			'permission_callback' => 'is_user_logged_in',
			'args'                => $id + $email + array( 'confirm' => array( 'type' => 'string', 'description' => 'The word DELETE.' ) ),
		) );
		register_rest_route( $ns, $base . '/mailboxes/(?P<email>[^/]+)/password', array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'reset_password' ),
			'permission_callback' => 'is_user_logged_in',
			'args'                => $id + $email + array( 'password' => array( 'type' => 'string', 'description' => 'Optional. The new password, 10 to 128 characters with a letter and a digit. Without it a password is generated and shown once.' ) ),
		) );
		register_rest_route( $ns, $base . '/aliases', array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'create_alias' ),
			'permission_callback' => 'is_user_logged_in',
			'args'                => $id + array(
				'address' => array( 'type' => 'string', 'required' => true, 'description' => 'The part before the @.' ),
				'goto'    => array( 'description' => 'Where the mail goes: a list of addresses, or addresses separated by commas or lines.' ),
			),
		) );
		register_rest_route( $ns, $base . '/aliases/(?P<address>[^/]+)', array(
			'methods'             => \WP_REST_Server::DELETABLE,
			'callback'            => array( __CLASS__, 'delete_alias' ),
			'permission_callback' => 'is_user_logged_in',
			'args'                => $id + array( 'address' => array( 'type' => 'string', 'required' => true, 'description' => 'The alias address.' ) ),
		) );
		register_rest_route( $ns, $base . '/dns/check', array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'check_dns' ),
			'permission_callback' => 'is_user_logged_in',
			'args'                => $id,
		) );
		register_rest_route( $ns, $base . '/proof/check', array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'check_proof' ),
			'permission_callback' => 'is_user_logged_in',
			'args'                => $id,
		) );
		register_rest_route( $ns, $base . '/retry', array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'retry' ),
			'permission_callback' => 'is_user_logged_in',
			'args'                => $id,
		) );
		register_rest_route( $ns, '/resources/(?P<id>\d+)/mail-domains', array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'add_domain' ),
			'permission_callback' => 'is_user_logged_in',
			'args'                => $id + array(
				'mode'   => array( 'type' => 'string', 'required' => true, 'enum' => array( MailField::MODE_OURS, MailField::MODE_OWN ), 'description' => 'ours: a domain on our name servers. own: a domain at another provider.' ),
				'domain' => array( 'type' => 'string', 'required' => true, 'description' => 'The domain, such as example.com.' ),
			),
		) );
		register_rest_route( $ns, '/resources/(?P<id>\d+)/mail-domains/(?P<domain>[^/]+)', array(
			'methods'             => \WP_REST_Server::DELETABLE,
			'callback'            => array( __CLASS__, 'remove_domain' ),
			'permission_callback' => 'is_user_logged_in',
			'args'                => $id + array( 'domain' => array( 'type' => 'string', 'required' => true, 'description' => 'The extra domain to remove.' ) ),
		) );
		register_rest_route( $ns, '/resources/(?P<id>\d+)/mail-reveal', array(
			'methods'             => \WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'reveal' ),
			'permission_callback' => 'is_user_logged_in',
			'args'                => $id + $email,
		) );
	}

	/**
	 * The guard of a route, and the check that the resource is an email domain. Mail routes that change something need
	 * a ready service; the overview only a visible one.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param bool             $ready   Whether the service must accept actions.
	 * @param int              $limit   Requests a minute.
	 * @return Resource|\WP_REST_Response
	 */
	private static function guard( \WP_REST_Request $request, bool $ready, int $limit ) {
		$resource = Routes::guard( $request, $ready, $limit );

		if ( ! $resource instanceof Resource ) {
			return $resource;
		}

		if ( MailDriver::ID !== $resource->get( 'driver' ) ) {
			return self::error( 'not_mail', __( 'This is not an email service.', 'beltoft-services' ) );
		}

		return $resource;
	}

	/**
	 * An error reply from a WP_Error of Mailboxes, Aliases or MailGuard.
	 *
	 * @param \WP_Error $e Error.
	 */
	private static function failure( \WP_Error $e ): \WP_REST_Response {
		return self::error( $e->get_error_code(), $e->get_error_message() );
	}

	/**
	 * @param string $code    Short code of an error of this feature.
	 * @param string $message Words for the customer.
	 */
	private static function error( string $code, string $message ): \WP_REST_Response {
		$status = array(
			'invalid'     => 422,
			'external'    => 422,
			'confirm'     => 422,
			'limit'       => 409,
			'exists'      => 409,
			'busy'        => 409,
			'not_ready'   => 409,
			'not_mail'    => 409,
			'not_found'   => 404,
			'no_password' => 409,
			'unavailable' => 503,
			'failed'      => 502,
			'rate_limited' => 429,
			'no_room'     => 409,
			'not_active'  => 409,
			'has_mailboxes' => 409,
			'is_root'     => 409,
			'bad_domain'  => 422,
			'license'     => 502,
			'link'        => 502,
		)[ $code ] ?? 400;

		$response = rest_convert_error_to_response( new \WP_Error( 'beltoft_services_mail_' . $code, $message, array( 'status' => $status ) ) );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * Counts the changes of one email domain (apart from the per-route limits). A filter cannot turn it off.
	 *
	 * @param Resource $r     Resource.
	 * @param string   $what  Group of changes.
	 * @param int      $limit Per hour.
	 */
	private static function too_many( Resource $r, string $what, int $limit ): ?\WP_REST_Response {
		return RateLimit::exceeded( get_current_user_id(), 'beltoft-services:mail-' . $what . ':' . $r->id(), $limit, HOUR_IN_SECONDS )
			? self::error( 'rate_limited', __( 'Too many changes. Please try again later.', 'beltoft-services' ) )
			: null;
	}

	/**
	 * The answer of a route that queued a shared action: 202 with how to read the outcome (Routes::queued).
	 *
	 * @param Resource             $r       Resource.
	 * @param string               $action  Action name.
	 * @param array<string, mixed> $extra   More fields (never a password).
	 * @param string               $message Words for the customer.
	 */
	private static function queued( Resource $r, string $action, array $extra, string $message ): \WP_REST_Response {
		return Routes::queued( $r, $action, $extra, $message );
	}

	/**
	 * A reply.
	 *
	 * @param array<string, mixed> $data   Data.
	 * @param int                  $status Status.
	 */
	private static function ok( array $data, int $status = 200 ): \WP_REST_Response {
		$response = new \WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'private, no-store' );

		return $response;
	}

	public static function overview( \WP_REST_Request $request ): \WP_REST_Response {
		$r = self::guard( $request, false, Routes::STATUS_RATE_LIMIT );

		return $r instanceof Resource ? self::ok( MailView::data( $r ) ) : $r;
	}

	public static function create_mailbox( \WP_REST_Request $request ): \WP_REST_Response {
		$r = self::guard( $request, true, Routes::RATE_LIMIT );

		if ( ! $r instanceof Resource ) {
			return $r;
		}

		$limited = self::too_many( $r, 'change', self::CHANGE_LIMIT );

		if ( $limited ) {
			return $limited;
		}

		$plan = Mailboxes::plan_create( $r, $request->get_param( 'local' ), is_string( $request->get_param( 'name' ) ) ? $request->get_param( 'name' ) : '', (int) $request->get_param( 'quota_mb' ) );

		if ( is_wp_error( $plan ) ) {
			return self::failure( $plan );
		}

		// A password the customer typed: checked here, kept encrypted like a generated one, never queued, never shown again.
		$typed = MailPassword::from_request( $request );

		if ( null !== $typed ) {
			$bad = is_wp_error( $typed ) ? $typed : MailPassword::check( $typed, $plan['email'] );

			if ( $bad ) {
				return self::failure( $bad );
			}

			$plan['own'] = true; // A flag for the job's sentence, not the password.
		}

		// The mailbox is made by the shared action mailbox_create; its password is kept encrypted (reserve) and never queued.
		$queued = Jobs::start_action( $r, Mailboxes::CREATE, __( 'Creating the mailbox', 'beltoft-services' ), $plan, static fn() => Mailboxes::reserve( $r, $plan['email'], (string) $typed ) );
		$typed  = null;

		if ( is_wp_error( $queued ) ) {
			return self::failure( $queued );
		}

		if ( ! empty( $plan['own'] ) ) {
			return self::queued( $r, Mailboxes::CREATE, array( 'email' => $plan['email'], 'quota_mb' => $plan['quota'], 'reveal' => false ), __( 'We are making the mailbox. This can take a minute. Then you can sign in with the password you chose.', 'beltoft-services' ) );
		}

		return self::queued( $r, Mailboxes::CREATE, array( 'email' => $plan['email'], 'quota_mb' => $plan['quota'], 'reveal' => true ), __( 'We are making the mailbox. This can take a minute. Then you can show the password once.', 'beltoft-services' ) );
	}

	public static function delete_mailbox( \WP_REST_Request $request ): \WP_REST_Response {
		$r = self::guard( $request, true, Routes::RATE_LIMIT );

		if ( ! $r instanceof Resource ) {
			return $r;
		}

		if ( self::CONFIRM_DELETE !== (string) $request->get_param( 'confirm' ) ) {
			/* translators: %s: the word to type, DELETE. */
			return self::error( 'confirm', sprintf( __( 'Type %s to confirm. Every message in the mailbox is deleted for good.', 'beltoft-services' ), self::CONFIRM_DELETE ) );
		}

		$limited = self::too_many( $r, 'change', self::CHANGE_LIMIT );

		if ( $limited ) {
			return $limited;
		}

		$email = rawurldecode( (string) $request['email'] );
		$gone  = Mailboxes::delete( $r, $email );

		return is_wp_error( $gone ) ? self::failure( $gone ) : self::ok( array( 'deleted' => strtolower( $email ) ) );
	}

	public static function reset_password( \WP_REST_Request $request ): \WP_REST_Response {
		$r = self::guard( $request, true, Routes::RATE_LIMIT );

		if ( ! $r instanceof Resource ) {
			return $r;
		}

		$limited = self::too_many( $r, 'password', self::CHANGE_LIMIT );

		if ( $limited ) {
			return $limited;
		}

		$email = Mailboxes::plan_password( $r, rawurldecode( (string) $request['email'] ) );

		if ( is_wp_error( $email ) ) {
			return self::failure( $email );
		}

		$refused = self::stepped( $request );

		if ( $refused ) {
			return $refused;
		}

		$typed = MailPassword::from_request( $request );
		$args  = array( 'email' => $email );

		if ( null !== $typed ) {
			$bad = is_wp_error( $typed ) ? $typed : MailPassword::check( $typed, $email );

			if ( $bad ) {
				return self::failure( $bad );
			}

			$args['own'] = true; // A flag for the job's sentence, not the password.
		}

		$queued = Jobs::start_action( $r, Mailboxes::PASSWORD, __( 'Setting a new password', 'beltoft-services' ), $args, static fn() => Mailboxes::reserve( $r, $email, (string) $typed ) );
		$typed  = null;

		if ( is_wp_error( $queued ) ) {
			return self::failure( $queued );
		}

		if ( ! empty( $args['own'] ) ) {
			// Nothing is shown afterwards, so no later request uses the code up: it is used up here.
			StepUp::consume( get_current_user_id(), self::STEP_PURPOSE );

			return self::queued( $r, Mailboxes::PASSWORD, array( 'email' => $email, 'reveal' => false ), __( 'We are setting the new password. This can take a minute.', 'beltoft-services' ) );
		}

		// The code is not used up here: the page shows the new password with the same code, and that request uses it up.

		return self::queued( $r, Mailboxes::PASSWORD, array( 'email' => $email, 'reveal' => true ), __( 'We are setting a new password. This can take a minute. Then you can show it once.', 'beltoft-services' ) );
	}

	public static function create_alias( \WP_REST_Request $request ): \WP_REST_Response {
		$r = self::guard( $request, true, Routes::RATE_LIMIT );

		if ( ! $r instanceof Resource ) {
			return $r;
		}

		$limited = self::too_many( $r, 'change', self::CHANGE_LIMIT );

		if ( $limited ) {
			return $limited;
		}

		$goto = $request->get_param( 'goto' );
		$made = Aliases::create( $r, $request->get_param( 'address' ), is_array( $goto ) || is_string( $goto ) ? $goto : '' );

		return is_wp_error( $made ) ? self::failure( $made ) : self::ok( $made + array( 'message' => __( 'The alias is ready.', 'beltoft-services' ) ), 201 );
	}

	public static function delete_alias( \WP_REST_Request $request ): \WP_REST_Response {
		$r = self::guard( $request, true, Routes::RATE_LIMIT );

		if ( ! $r instanceof Resource ) {
			return $r;
		}

		$limited = self::too_many( $r, 'change', self::CHANGE_LIMIT );

		if ( $limited ) {
			return $limited;
		}

		$address = rawurldecode( (string) $request['address'] );
		$gone    = Aliases::delete( $r, $address );

		return is_wp_error( $gone ) ? self::failure( $gone ) : self::ok( array( 'deleted' => strtolower( $address ) ) );
	}

	/**
	 * Adds a domain to the plan: one of the customer's zones on our name servers (ours) or a domain at another
	 * provider (own, which then shows the TXT proof on its own page).
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function add_domain( \WP_REST_Request $request ): \WP_REST_Response {
		$r = self::guard( $request, true, Routes::RATE_LIMIT );

		if ( ! $r instanceof Resource ) {
			return $r;
		}

		$root    = MailPlan::root( $r );
		$limited = self::too_many( $root, 'change', self::CHANGE_LIMIT );

		if ( $limited ) {
			return $limited;
		}

		$typed  = (string) $request->get_param( 'domain' );
		$mode   = (string) $request->get_param( 'mode' );
		$domain = MailField::resolve( array( 'mode' => $mode, 'zone' => $typed, 'own' => $typed ), get_current_user_id() );

		if ( is_wp_error( $domain ) ) {
			return self::error( 'invalid', $domain->get_error_message() );
		}

		$child = MailDomains::add( $root, $domain );

		if ( is_wp_error( $child ) ) {
			return self::failure( $child );
		}

		return self::ok(
			array(
				'id'      => $child->id(),
				'domain'  => $domain,
				'url'     => ServiceArea::get( Email::class )->url( $child->license() ),
				'message' => __( 'The domain is added to your plan.', 'beltoft-services' ),
			),
			201
		);
	}

	/**
	 * Removes an extra domain of the plan.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function remove_domain( \WP_REST_Request $request ): \WP_REST_Response {
		$r = self::guard( $request, false, Routes::RATE_LIMIT );

		if ( ! $r instanceof Resource ) {
			return $r;
		}

		$root    = MailPlan::root( $r );
		$limited = self::too_many( $root, 'change', self::CHANGE_LIMIT );

		if ( $limited ) {
			return $limited;
		}

		$name  = (string) MailDomain::normalise( rawurldecode( (string) $request['domain'] ) );
		$child = null;

		foreach ( MailPlan::members( $root ) as $member ) {
			if ( '' !== $name && MailGuard::domain( $member ) === $name ) {
				$child = $member;
			}
		}

		if ( null === $child ) {
			return self::error( 'not_found', __( 'That domain is not in your plan.', 'beltoft-services' ) );
		}

		$gone = MailDomains::remove( $child );

		return is_wp_error( $gone ) ? self::failure( $gone ) : self::ok( array( 'deleted' => $name ) );
	}

	/**
	 * Reads public DNS now for the records that are not in place yet.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function check_dns( \WP_REST_Request $request ): \WP_REST_Response {
		$r = self::guard( $request, true, 3 );

		if ( ! $r instanceof Resource ) {
			return $r;
		}

		// A gap between two presses and a most per hour, as the app box has them; both are settings.
		$next = ManualCheck::claim( $r, MailView::MANUAL_META, DnsWatchSettings::check_gap( MailDnsWatch::ID ), DnsWatchSettings::check_per_hour( MailDnsWatch::ID ) );

		if ( null === $next ) {
			return self::error( 'busy', __( 'This email domain is busy. Please try again in a moment.', 'beltoft-services' ) );
		}

		if ( $next > 0 ) {
			$view  = MailView::data( Resource::find( $r->id() ) ?? $r, array() );
			$reply = self::ok(
				array(
					'code'    => 'beltoft_services_mail_rate_limited',
					'message' => ManualCheck::text( $next ),
					'next'    => $next,
					'dns'     => $view['dns'],
				),
				429
			);
			$reply->header( 'Retry-After', (string) max( 1, $next - time() ) );

			return $reply;
		}

		// The look publishes records into the customer's zone and changes the sending hold: it is the shared action mail_dns_check.
		$queued = Jobs::start_action( $r, Mailboxes::DNS_CHECK, __( 'Checking the DNS records', 'beltoft-services' ) );

		if ( is_wp_error( $queued ) ) {
			// Nothing was queued (a busy lock, a refusal): the press is given back, so the customer does not wait the gap for nothing.
			ManualCheck::release( $r, MailView::MANUAL_META );

			return self::failure( $queued );
		}

		$view = MailView::data( Resource::find( $r->id() ) ?? $r, array() );

		return self::queued( $r, Mailboxes::DNS_CHECK, array( 'dns' => $view['dns'], 'next' => ManualCheck::next( Resource::find( $r->id() ) ?? $r, MailView::MANUAL_META, DnsWatchSettings::check_gap( MailDnsWatch::ID ), DnsWatchSettings::check_per_hour( MailDnsWatch::ID ) ) ), __( 'We are checking your DNS records. This can take a minute.', 'beltoft-services' ) );
	}

	/**
	 * Try again after the ownership proof was not found in time: the set up runs again, for the days of the setting
	 * mail_retry_days after the failure. Any other failure is not the customer's to retry.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function retry( \WP_REST_Request $request ): \WP_REST_Response {
		$r = self::guard( $request, false, 3 );

		if ( ! $r instanceof Resource ) {
			return $r;
		}

		$started = MailRetry::run( $r );

		if ( null === $started ) {
			return self::error( 'busy', __( 'This email domain is busy. Please try again in a moment.', 'beltoft-services' ) );
		}

		if ( ! $started ) {
			return self::error( 'not_ready', MailRetry::state( $r ) === 'expired' ? __( 'The time to try again is over. Order the email domain again.', 'beltoft-services' ) : __( 'There is nothing to try again.', 'beltoft-services' ) );
		}

		return self::ok( array( 'retry' => true, 'message' => __( 'We are setting up your email domain again. This can take a minute.', 'beltoft-services' ) ), 202 );
	}

	/**
	 * Looks for the ownership proof now, for a domain that waits for it. Without this the next look is up to ten minutes away.
	 * Limited per hour like the DNS check.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function check_proof( \WP_REST_Request $request ): \WP_REST_Response {
		$r = self::guard( $request, false, 3 );

		if ( ! $r instanceof Resource ) {
			return $r;
		}

		// Only while the service waits for the proof or for a registration: a failing setup keeps its own backoff.
		if ( ! MailField::waiting_for_proof( $r ) && ! MailField::waiting_for_registration( $r ) ) {
			return self::error( 'not_ready', __( 'There is nothing to check now.', 'beltoft-services' ) );
		}

		$limited = self::too_many( $r, 'proof', self::CHECK_LIMIT );

		if ( $limited ) {
			return $limited;
		}

		if ( (int) $r->get( 'next_attempt_at' ) > 0 ) {
			$r->set( array( 'next_attempt_at' => null ) );
		}

		Jobs::run( $r->id() );

		$fresh = Resource::find( $r->id() ) ?? $r;

		return self::ok( MailView::data( $fresh, array() ) );
	}

	/**
	 * The password of a mailbox, once. The same checks as the server password reveal, and a floor of requests that no
	 * filter lifts.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function reveal( \WP_REST_Request $request ): \WP_REST_Response {
		if ( RateLimit::exceeded( get_current_user_id(), 'beltoft-services:mail-reveal-floor', RateLimit::REVEAL_FLOOR_LIMIT, MINUTE_IN_SECONDS ) ) {
			return self::error( 'rate_limited', __( 'Too many requests. Please wait a minute and try again.', 'beltoft-services' ) );
		}

		$r = self::guard( $request, true, self::REVEAL_LIMIT );

		if ( ! $r instanceof Resource ) {
			$r->header( 'Cache-Control', 'no-store' );

			return $r;
		}

		$email = MailGuard::inside( $r, rawurldecode( (string) $request->get_param( 'email' ) ) );

		if ( null !== $email && MailAccess::revealable( $r, $email ) ) {
			$refused = self::stepped( $request );

			if ( $refused ) {
				return $refused;
			}

			// Two requests with one right code both pass the check; only the one that uses the code up may take the password.
			if ( ! StepUp::consume( get_current_user_id(), self::STEP_PURPOSE ) ) {
				return self::refused_code();
			}
		}

		$password = null === $email ? null : MailAccess::take( $r, $email, get_current_user_id() );

		if ( null === $password ) {
			return self::error( 'no_password', __( 'The password has already been shown or is no longer available.', 'beltoft-services' ) );
		}

		$response = new \WP_REST_Response( array( 'password' => $password, 'email' => $email ), 200 );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}
}
