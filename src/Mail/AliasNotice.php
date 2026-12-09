<?php
/**
 * The alert to the customer when an alias that forwards outside the domain is created.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Mail;

use BeltoftServices\Emails\Emails;
use BeltoftServices\Resource;
use BeltoftServices\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * With a hijacked session or an API token someone could add a forwarding alias unnoticed, so the account's address is told each
 * time an alias is created that delivers to an address outside the mail domain. Called by Aliases::create() after the alias
 * exists on the mail server, which the dashboard, the API tokens and the MCP tool all go through. A failed send never fails the
 * creation.
 */
final class AliasNotice {

	/**
	 * Tells the customer, when the setting is on and the alias forwards outside the domain.
	 *
	 * @param Resource  $r       The mail domain the alias is in.
	 * @param string    $address The alias.
	 * @param string[]  $targets Where it delivers.
	 */
	public static function created( Resource $r, string $address, array $targets ): void {
		if ( ! (bool) Settings::get( 'mail_alias_notice' ) ) {
			return;
		}

		$outside = self::outside( MailGuard::domain( $r ), $targets );

		if ( array() === $outside ) {
			return;
		}

		Emails::send(
			'beltoft_services_mail_alias',
			$r,
			array(
				'alias_address' => $address,
				'alias_targets' => $outside,
				'alias_at'      => time(),
			)
		);
	}

	/**
	 * The targets whose domain is not the mail domain.
	 *
	 * @param string   $domain  The mail domain.
	 * @param string[] $targets Addresses.
	 * @return string[]
	 */
	public static function outside( string $domain, array $targets ): array {
		$domain = strtolower( $domain );
		$out    = array();

		foreach ( $targets as $target ) {
			$target = strtolower( (string) $target );

			if ( substr( (string) strrchr( $target, '@' ), 1 ) !== $domain ) {
				$out[] = $target;
			}
		}

		return $out;
	}
}
