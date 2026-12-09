<?php
/**
 * The warning before the saved card of a pay as you go account expires.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Card;

use BeltoftLicenses\Licenses;
use BeltoftServices\Background;
use BeltoftServices\Emails\CardExpiring;
use BeltoftServices\Jobs;
use BeltoftServices\Locks;
use BeltoftServices\OrderLanguage;
use BeltoftServices\Resource;
use BeltoftServices\Settings;
use BeltoftServices\Usage\Account;

defined( 'ABSPATH' ) || exit;

/**
 * Only for a customer who has a usage account with pay as you go services that run. The card the account is charged with expires at
 * the end of the month printed on it. The warning starts the set number of days (default 30) before the first day of that month, so
 * with 30 it covers a card that expires this month or next month, and goes on until the account is on a card that has not expired.
 * It is two things: a line in the attention list of the overview (always) and one email per card and expiry (setting), sent by
 * a daily job. A customer who already holds another card that the account will follow is not warned.
 */
final class ExpiryWarning {

	/** Daily job. */
	public const HOOK = 'beltoft_services_card_expiry';

	/** Cron of the job: every day at 07:10. */
	public const CRON = '10 7 * * *';

	/** Subscription meta: "<token id>|<MM/YY>" of the card the customer was told about. */
	public const META = '_beltoft_services_card_warned';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_filter( 'beltoft_services_settings_fields', array( __CLASS__, 'settings_fields' ), 9 );
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		Background::declare(
			self::HOOK,
			array(
				'resource' => false,
				'label'    => 'Card expiry warnings',
			)
		);
		Jobs::recurring( array( __CLASS__, 'schedule' ) );
	}

	/**
	 * Schedules the daily job, once.
	 */
	public static function schedule(): void {
		Jobs::ensure_cron( self::HOOK, self::CRON );
	}

	/**
	 * The two settings, in the pay as you go section.
	 *
	 * @param array<string, array<string, mixed>> $fields Field definitions by key.
	 * @return array<string, array<string, mixed>>
	 */
	public static function settings_fields( array $fields ): array {
		return array_merge(
			$fields,
			array(
				'card_expiry_notice'    => array(
					'tab'     => 'general',
					'section' => 'usage',
					'type'    => 'checkbox',
					'default' => 1,
					'label'   => __( 'Email the customer before the saved card of a pay as you go account expires', 'beltoft-services' ),
					'desc'    => __( 'One email for each card and expiry, to the account address. It names the card by its last digits and the date, and links to the payment methods page. The line on the dashboard overview is always shown.', 'beltoft-services' ),
				),
				'card_expiry_warn_days' => array(
					'tab'     => 'general',
					'section' => 'usage',
					'type'    => 'number',
					'default' => 30,
					'min'     => 0,
					'label'   => __( 'Warn about an expiring card this many days before the month it expires in', 'beltoft-services' ),
					'desc'    => __( 'A card is valid to the end of the month printed on it. With 30 the warning starts one month ahead, so a card that expires this month or next month is warned about.', 'beltoft-services' ),
				),
			)
		);
	}

	/**
	 * The warning of a customer, or null when there is nothing to warn about.
	 *
	 * @param int      $user_id Customer.
	 * @param int|null $now     Unix time (tests).
	 * @return array{account: \WC_Subscription, token: int, expiry: string, last4: string, ends: int, date: string, expired: bool, text: string, url: string}|null
	 */
	public static function for_user( int $user_id, ?int $now = null ): ?array {
		$now     = $now ?? time();
		$account = Account::for_user( $user_id );

		if ( ! $account || array() === Account::services( $user_id ) ) {
			return null;
		}

		$token = Card::token_for( $account );
		$info  = $token ? Card::summarize_token( $token ) : null;

		if ( ! $token || ! $info || ! preg_match( '#^(\d\d)/(\d\d)$#D', $info['expiry'], $m ) ) {
			return null;
		}

		$first = gmmktime( 0, 0, 0, (int) $m[1], 1, 2000 + (int) $m[2] );

		if ( $now < $first - max( 0, (int) Settings::get( 'card_expiry_warn_days' ) ) * DAY_IN_SECONDS ) {
			return null;
		}

		// The account follows the default card; another one that is still good takes over, so there is nothing to warn about.
		$next = Card::default_token( $user_id );

		if ( $next && $next->get_id() !== $token->get_id() && ! Card::summarize_token( $next )['expired'] ) {
			return null;
		}

		$expired = (bool) $info['expired'];
		$ends    = gmmktime( 0, 0, 0, (int) $m[1] + 1, 0, 2000 + (int) $m[2] );
		$date    = wp_date( (string) get_option( 'date_format', 'j F Y' ), $ends, new \DateTimeZone( 'UTC' ) );
		$text    = $expired
			/* translators: %s: last four digits of the card. */
			? sprintf( __( 'Your card ending in %s has expired. Add a new card to keep your pay as you go services running.', 'beltoft-services' ), $info['last4'] )
			/* translators: 1: last four digits of the card, 2: date. */
			: sprintf( __( 'Your card ending in %1$s expires on %2$s. Add a new card to keep your pay as you go services running.', 'beltoft-services' ), $info['last4'], $date );

		return array(
			'account' => $account,
			'token'   => $token->get_id(),
			'expiry'  => $info['expiry'],
			'last4'   => $info['last4'],
			'ends'    => $ends,
			'date'    => $date,
			'expired' => $expired,
			'text'    => $text,
			'url'     => Card::url(),
		);
	}

	/**
	 * The attention item of the overview, or null.
	 *
	 * @param int $user_id Customer.
	 * @return array<string, string>|null
	 */
	public static function item( int $user_id ): ?array {
		$warning = self::for_user( $user_id );

		// An account on hold, or with an unpaid renewal, has its own Payment line with Update card: that line covers the card.
		if ( $warning ) {
			$account = $warning['account'];
			$last    = $account->get_last_order( 'all', 'renewal' );

			if ( $account->has_status( 'on-hold' ) || ( $last instanceof \WC_Order && $last->needs_payment() ) ) {
				return null;
			}
		}

		return $warning ? array(
			'tone'  => $warning['expired'] ? 'bad' : 'busy',
			'sep'   => '',
			'state' => __( 'Payment', 'beltoft-services' ),
			'name'  => '',
			'text'  => $warning['text'],
			'link'  => $warning['url'],
			'label' => __( 'Update card', 'beltoft-services' ),
		) : null;
	}

	/**
	 * The daily job: one email to each customer whose card needs a warning that has not been sent for this card and expiry.
	 *
	 * @param mixed $now Unix time (tests); anything but a positive integer means now (do_action passes '').
	 * @return int Emails sent.
	 */
	public static function run( $now = null ): int {
		$now = is_int( $now ) && $now > 0 ? $now : null;

		if ( ! (bool) Settings::get( 'card_expiry_notice' ) ) {
			return 0;
		}

		$users = array();

		foreach ( Licenses::resources_of_source( 'usage' ) as $row ) {
			$r       = Resource::find( (int) $row['id'] );
			$user_id = $r ? (int) ( $r->license()['user_id'] ?? 0 ) : 0;

			if ( $user_id > 0 ) {
				$users[ $user_id ] = true;
			}
		}

		$sent = 0;

		foreach ( array_keys( $users ) as $user_id ) {
			try {
				$sent += self::warn( (int) $user_id, $now ) ? 1 : 0;
			} catch ( \Throwable $e ) {
				error_log( sprintf( 'Beltoft Services: card expiry warning for user %d failed: %s', $user_id, $e->getMessage() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- one customer must not stop the rest; this is the only record.
			}
		}

		return $sent;
	}

	/**
	 * Warns one customer, once per card and expiry. One mail only: when the job first sees a card that has expired already, that mail says so and no
	 * second one follows. The record is stored only after a send that worked.
	 *
	 * @param int      $user_id Customer.
	 * @param int|null $now     Unix time (tests).
	 * @return bool Whether an email was sent.
	 */
	public static function warn( int $user_id, ?int $now = null ): bool {
		$warning = self::for_user( $user_id, $now );
		$user    = $warning ? get_userdata( $user_id ) : false;

		if ( ! $warning || ! $user ) {
			return false;
		}

		$mark    = $warning['token'] . '|' . $warning['expiry'];
		$account = $warning['account'];

		if ( (string) $account->get_meta( self::META ) === $mark ) {
			return false;
		}

		// Check, send and record are one step under the lock: two runs never both mail, and a send that fails leaves no record, so
		// the next run tries again.
		list( $locked, $sent ) = Locks::with(
			Locks::name( 'card_expiry', $account->get_id() ),
			5,
			function () use ( $account, $mark, $user, $warning ): bool {
				$fresh = wcs_get_subscription( $account->get_id() );

				if ( ! $fresh || (string) $fresh->get_meta( self::META ) === $mark ) {
					return false;
				}

				$sent = false;
				$send = function () use ( $user, $warning, &$sent ): void {
					foreach ( WC()->mailer()->get_emails() as $email ) {
						if ( $email instanceof CardExpiring ) {
							// The link is built here, inside the customer's language, not taken from the warning built before it.
							$sent = $email->trigger( $user, $warning['last4'], $warning['ends'], $warning['expired'], Card::url() );
							return;
						}
					}
				};

				// The job has no page language: the mail is built in the language the customer ordered in (the account's first order).
				$order = $fresh->get_parent();

				if ( $order instanceof \WC_Order ) {
					OrderLanguage::run( $order, $send );
				} else {
					$send();
				}

				if ( $sent ) {
					$fresh->update_meta_data( self::META, $mark );
					$fresh->save();
				}

				return $sent;
			}
		);

		return $locked && true === $sent;
	}
}
