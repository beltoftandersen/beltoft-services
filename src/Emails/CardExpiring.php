<?php
/**
 * Customer email: the saved card of a pay as you go account expires.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Emails;

defined( 'ABSPATH' ) || exit;

/**
 * About the account, not one service, so it has no resource and no row in Definitions (like StepUpCode). It names the card by its last
 * digits and the date, links to the payment methods page and says nothing about amounts.
 */
final class CardExpiring extends \WC_Email {

	/**
	 * Template values for the current send.
	 *
	 * @var array<string, mixed>
	 */
	private array $values = array();

	/**
	 * Set up.
	 */
	public function __construct() {
		$this->id             = 'beltoft_services_card_expiring';
		$this->title          = __( 'Card expiring', 'beltoft-services' );
		$this->description    = __( 'Sent once for each card and expiry, in the month before the saved card of a pay as you go account expires. It names the card by its last digits and links to the payment methods page. It says nothing about amounts.', 'beltoft-services' );
		$this->customer_email = true;
		$this->template_base  = BELTOFT_SERVICES_PATH . 'templates/';
		$this->template_html  = 'emails/beltoft-services-card-expiring.php';
		$this->template_plain = 'emails/plain/beltoft-services-card-expiring.php';

		parent::__construct();
	}

	/**
	 * Default subject.
	 */
	public function get_default_subject() {
		return ! empty( $this->values['card_expired'] ) ? __( 'Your saved card has expired', 'beltoft-services' ) : __( 'Your saved card expires soon', 'beltoft-services' );
	}

	/**
	 * Default heading.
	 */
	public function get_default_heading() {
		return $this->get_default_subject();
	}

	/**
	 * The subject: the owner's own text when one is saved, else the variant of this send (expires soon, has expired).
	 */
	public function get_subject() {
		return '' !== trim( (string) ( $this->settings['subject'] ?? '' ) ) ? parent::get_subject() : $this->get_default_subject();
	}

	/**
	 * The heading: the owner's own text when one is saved, else the variant of this send.
	 */
	public function get_heading() {
		return '' !== trim( (string) ( $this->settings['heading'] ?? '' ) ) ? parent::get_heading() : $this->get_default_heading();
	}

	/**
	 * Sends the email to the account address.
	 *
	 * @param \WP_User $user    Customer.
	 * @param string   $last4   Last four digits of the card.
	 * @param int      $ends    Unix time (UTC midnight) of the last day the card is valid.
	 * @param bool     $expired Whether it has expired already.
	 * @param string   $url     The payment methods page.
	 */
	public function trigger( \WP_User $user, string $last4, int $ends, bool $expired, string $url ): bool {
		// WooCommerce keeps the first default subject and heading it translated in $this->settings; this object is reused for the next mail
		// in the process, which would carry the first customer's language. Read the saved settings again for every send.
		$this->init_settings();
		$this->setup_locale();
		$sent = false;

		try {
			$this->object    = $user;
			$this->recipient = (string) $user->user_email;
			$this->values    = array(
				'customer_name' => (string) ( $user->first_name ? $user->first_name : $user->display_name ),
				'card_last4'    => preg_replace( '/\D/', '', $last4 ),
				// A calendar date stored as UTC midnight, in the site's date format.
				'card_date'     => ServiceEmail::site_date( $ends, false, true ),
				'card_expired'  => $expired,
				'card_url'      => esc_url_raw( $url ),
			);

			if ( $this->is_enabled() && $this->get_recipient() ) {
				$sent = (bool) $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
			}
		} finally {
			$this->restore_locale();
		}

		return $sent;
	}

	/**
	 * Template arguments.
	 *
	 * @param bool $plain_text Plain text.
	 * @return array<string, mixed>
	 */
	private function template_args( bool $plain_text ): array {
		return array_merge(
			array(
				'customer_name' => '',
				'card_last4'    => '',
				'card_date'     => '',
				'card_expired'  => false,
				'card_url'      => '',
			),
			$this->values,
			array(
				'email_heading'      => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'sent_to_admin'      => false,
				'plain_text'         => $plain_text,
				'email'              => $this,
			)
		);
	}

	/**
	 * HTML content.
	 */
	public function get_content_html() {
		return wc_get_template_html( $this->template_html, $this->template_args( false ), '', $this->template_base );
	}

	/**
	 * Plain text content.
	 */
	public function get_content_plain() {
		return wc_get_template_html( $this->template_plain, $this->template_args( true ), '', $this->template_base );
	}
}
