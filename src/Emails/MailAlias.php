<?php
/** Customer email: an alias that forwards outside the domain was created. @package BeltoftServices */
namespace BeltoftServices\Emails;

use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * Names the alias, the addresses outside the domain it forwards to and the time. It goes to the address of the account that
 * owns the service, and never holds a password or a token.
 */
final class MailAlias extends ServiceEmail {

	protected const ID = 'beltoft_services_mail_alias';

	/**
	 * What the current send is about: address, targets, at.
	 *
	 * @var array{address: string, targets: string[], at: int}
	 */
	private array $alias = array(
		'address' => '',
		'targets' => array(),
		'at'      => 0,
	);

	/**
	 * Sends the email. $data holds alias_address, alias_targets (the outside ones) and alias_at (unix time).
	 *
	 * @param Resource             $r    The mail domain.
	 * @param array<string, mixed> $data Alias facts.
	 */
	public function trigger( Resource $r, array $data = array() ): bool {
		$targets = array();

		foreach ( (array) ( $data['alias_targets'] ?? array() ) as $target ) {
			$target = sanitize_email( (string) $target );

			if ( '' !== $target ) {
				$targets[] = $target;
			}
		}

		$this->alias = array(
			'address' => sanitize_email( (string) ( $data['alias_address'] ?? '' ) ),
			'targets' => $targets,
			'at'      => (int) ( $data['alias_at'] ?? 0 ),
		);

		return parent::trigger( $r, $data );
	}

	/**
	 * The account's own address (the customer who owns the service), else the licence's.
	 */
	public function get_recipient() {
		$license = $this->object instanceof Resource ? $this->object->license() : array();
		$user    = ! empty( $license['user_id'] ) ? get_userdata( (int) $license['user_id'] ) : false;

		if ( $user && '' !== (string) $user->user_email ) {
			$this->recipient = (string) $user->user_email;
		}

		return parent::get_recipient();
	}

	/**
	 * Template arguments, with the alias.
	 *
	 * @param bool $plain_text Plain text.
	 * @return array<string, mixed>
	 */
	protected function template_args( bool $plain_text ): array {
		return array_merge(
			parent::template_args( $plain_text ),
			array(
				'alias_address' => $this->alias['address'],
				'alias_targets' => $this->alias['targets'],
				'alias_when'    => $this->alias['at'] > 0 ? wp_date( self::DATE_TIME . ' T', $this->alias['at'] ) : '',
			)
		);
	}
}
