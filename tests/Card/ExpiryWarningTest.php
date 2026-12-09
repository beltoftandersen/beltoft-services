<?php
/**
 * The warning before the saved card of a pay as you go account expires: the line on the overview and the one email.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Card;

use BeltoftServices\Account\Overview;
use BeltoftServices\Account\OverviewData;
use BeltoftServices\Card\ExpiryWarning;
use BeltoftServices\Usage\Account;

require_once dirname( __DIR__ ) . '/Usage/CardTest.php';

final class ExpiryWarningTest extends \BeltoftServices\Tests\Usage\UsageTestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( 'woocommerce_currency', 'EUR' );
		WC()->payment_gateways()->payment_gateways['stripe_cc'] = new \BeltoftServices\Tests\Usage\UsageTokenGateway( 'stripe_cc' );
		$this->mails = array();
		Overview::reset();
	}

	public function tear_down(): void {
		$this->set_email_enabled( true );
		unset( WC()->payment_gateways()->payment_gateways['stripe_cc'] );
		Overview::reset();
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * A saved card that expires the given number of months from this month (negative: already over), saved as the default.
	 *
	 * @param int    $user    Customer.
	 * @param string $pm      Token.
	 * @param int    $months  Months from now.
	 * @param string $last4   Last four digits.
	 * @param bool   $default Make it the default.
	 */
	private function card( int $user, string $pm, int $months, string $last4 = '4242', bool $default = true ): \WC_Payment_Token_CC {
		wp_set_current_user( $user );
		$at    = gmmktime( 0, 0, 0, (int) gmdate( 'n' ) + $months, 1, (int) gmdate( 'Y' ) );
		$token = new \WC_Payment_Token_CC();
		$token->set_gateway_id( 'stripe_cc' );
		$token->set_token( $pm );
		$token->set_user_id( $user );
		$token->set_card_type( 'visa' );
		$token->set_last4( $last4 );
		$token->set_expiry_month( gmdate( 'm', $at ) );
		$token->set_expiry_year( gmdate( 'Y', $at ) );
		$token->save();

		if ( $default ) {
			\WC_Payment_Tokens::set_users_default( $user, $token->get_id() );
		}

		return $token;
	}

	/** A customer with a card that expires in $months months, a usage account and (when asked) a running pay as you go server. */
	private function customer( int $months, bool $running = true ): int {
		$user = $this->new_user();
		$this->card( $user, 'pm_a', $months );
		$account = Account::for_user( $user );
		$this->assertInstanceOf( \WC_Subscription::class, $account );

		if ( $running ) {
			$plans = $this->usage_product();
			$this->usage_vm( $plans['u-None'], $user, 5, $account->get_id() );
		}

		$this->mails = array();

		return $user;
	}

	/** The first day of the month the card expires in, as the rule counts it. */
	private function first_of( int $months ): int {
		return gmmktime( 0, 0, 0, (int) gmdate( 'n' ) + $months, 1, (int) gmdate( 'Y' ) );
	}

	public function test_the_window_covers_the_month_and_the_next_one_and_not_three_months_ahead(): void {
		$this->assertSame( 30, (int) \BeltoftServices\Settings::get( 'card_expiry_warn_days' ) );

		foreach ( array( 0, 1 ) as $months ) {
			$user = $this->customer( $months );
			$this->assertNotNull( ExpiryWarning::for_user( $user ), "Expires in $months months." );
		}

		$user = $this->customer( 3 );
		$this->assertNull( ExpiryWarning::for_user( $user ), 'Three months ahead.' );
	}

	public function test_the_window_starts_the_set_number_of_days_before_the_month(): void {
		$user  = $this->customer( 3 );
		$first = $this->first_of( 3 );

		$this->assertNull( ExpiryWarning::for_user( $user, $first - 30 * DAY_IN_SECONDS - 1 ) );
		$this->assertNotNull( ExpiryWarning::for_user( $user, $first - 30 * DAY_IN_SECONDS ) );

		$this->settings( array( 'card_expiry_warn_days' => 10 ) );
		$this->assertNull( ExpiryWarning::for_user( $user, $first - 30 * DAY_IN_SECONDS ) );
		$this->assertNotNull( ExpiryWarning::for_user( $user, $first - 10 * DAY_IN_SECONDS ) );
	}

	public function test_the_line_names_the_card_and_the_date_and_leads_to_the_payment_methods_page(): void {
		$user = $this->customer( 1 );
		wp_set_current_user( $user );
		Overview::reset();
		$items = OverviewData::data()['attention'];

		$this->assertCount( 1, $items );
		$last_day = wp_date( (string) get_option( 'date_format' ), gmmktime( 0, 0, 0, (int) gmdate( 'n' ) + 2, 0, (int) gmdate( 'Y' ) ), new \DateTimeZone( 'UTC' ) );
		$this->assertSame( 'Your card ending in 4242 expires on ' . $last_day . '. Add a new card to keep your pay as you go services running.', $items[0]['text'] );
		$this->assertSame( 'Update card', $items[0]['label'] );
		$this->assertSame( wc_get_account_endpoint_url( 'payment-methods' ), $items[0]['link'] );
	}

	public function test_the_line_for_an_expired_card_says_so(): void {
		$user = $this->customer( -1 );
		wp_set_current_user( $user );
		Overview::reset();
		$items = OverviewData::data()['attention'];

		$this->assertCount( 1, $items );
		$this->assertSame( 'Your card ending in 4242 has expired. Add a new card to keep your pay as you go services running.', $items[0]['text'] );
		$this->assertSame( 'bad', $items[0]['tone'] );
	}

	public function test_another_usable_card_that_the_account_follows_suppresses_both(): void {
		$user = $this->customer( 0 );
		$this->assertNotNull( ExpiryWarning::for_user( $user ) );

		// A good default card, while the account still sits on the old one.
		$this->card( $user, 'pm_b', 40, '1111' );
		$account = Account::for_user( $user );
		$account->update_meta_data( '_payment_method_token', 'pm_a' );
		$account->save();

		$this->assertNull( ExpiryWarning::for_user( $user ) );
		$this->assertSame( 0, ExpiryWarning::run() );
		$this->assertCount( 0, $this->mails );
		wp_set_current_user( $user );
		Overview::reset();
		$this->assertSame( array(), OverviewData::data()['attention'] );
	}

	public function test_an_expired_default_with_another_good_card_in_the_wallet_is_not_warned(): void {
		$user = $this->customer( -1 );
		$this->assertNotNull( ExpiryWarning::for_user( $user ) );

		$this->card( $user, 'pm_c', 30, '2222', false );
		$account = Account::for_user( $user );
		$account->update_meta_data( '_payment_method_token', 'pm_a' );
		$account->save();

		$this->assertNull( ExpiryWarning::for_user( $user ) );
	}

	public function test_a_new_card_on_the_account_ends_the_warning(): void {
		$user = $this->customer( 0 );
		$this->assertNotNull( ExpiryWarning::for_user( $user ) );

		$this->card( $user, 'pm_d', 40, '3333' );

		$this->assertSame( 'pm_d', Account::for_user( $user )->get_meta( '_payment_method_token' ) );
		$this->assertNull( ExpiryWarning::for_user( $user ) );
	}

	public function test_no_line_and_no_mail_without_a_usage_account(): void {
		$user = $this->new_user();
		$this->assertNull( ExpiryWarning::for_user( $user ) );
		$this->assertFalse( ExpiryWarning::warn( $user ) );
		$this->assertCount( 0, $this->mails );
	}

	public function test_no_line_and_no_mail_without_running_pay_as_you_go_services(): void {
		$user = $this->customer( 0, false );
		$this->assertNotNull( Account::for_user( $user ) );
		$this->assertNull( ExpiryWarning::for_user( $user ) );
		$this->assertNull( ExpiryWarning::item( $user ) );
		$this->assertSame( 0, ExpiryWarning::run() );
		$this->assertCount( 0, $this->mails );
	}

	public function test_the_email_is_sent_once_for_a_card_and_expiry(): void {
		$user = $this->customer( 0 );
		$mail = get_userdata( $user )->user_email;

		$this->assertSame( 1, ExpiryWarning::run() );
		$this->assertSame( 0, ExpiryWarning::run(), 'The next day, and a retry.' );
		$this->assertFalse( ExpiryWarning::warn( $user ) );
		$this->assertCount( 1, $this->mails );
		$this->assertSame( array( $mail ), (array) $this->mails[0]['to'] );
		$this->assertSame( 'Your saved card expires soon', $this->mails[0]['subject'] );
		$text = (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $this->mails[0]['message'] ) );
		$this->assertStringContainsString( 'Your card ending in 4242 expires on', $text );
		$this->assertStringContainsString( 'Add a new card to keep your pay as you go services running.', $text );
		$this->assertStringContainsString( 'Update card', $text );
		$this->assertStringContainsString( wc_get_account_endpoint_url( 'payment-methods' ), (string) $this->mails[0]['message'] );

		// Another card that later expires is a new warning.
		$this->card( $user, 'pm_e', 1, '5555' );
		$this->assertSame( 1, ExpiryWarning::run() );
		$this->assertCount( 2, $this->mails );
		$this->assertStringContainsString( 'ending in 5555', (string) $this->mails[1]['message'] );
	}

	public function test_the_setting_off_sends_no_email_but_the_line_stays(): void {
		$this->assertSame( 1, (int) \BeltoftServices\Settings::get( 'card_expiry_notice' ), 'On by default.' );
		$this->settings( array( 'card_expiry_notice' => 0 ) );
		$user = $this->customer( 0 );

		$this->assertSame( 0, ExpiryWarning::run() );
		$this->assertCount( 0, $this->mails );
		$this->assertNotNull( ExpiryWarning::item( $user ) );
	}

	public function test_the_job_is_declared_the_way_background_work_is(): void {
		$this->assertTrue( \BeltoftServices\Background::registered( ExpiryWarning::HOOK ) );
		$this->assertContains( ExpiryWarning::HOOK, apply_filters( 'beltoft_services_job_hooks', array() ) );
		$this->assertTrue( (bool) has_action( ExpiryWarning::HOOK ) );
	}

	public function test_both_templates_render_the_card_the_date_and_the_link_and_nothing_about_amounts(): void {
		$user = get_userdata( $this->new_user() );
		$user->first_name = 'Anna';
		update_option( 'timezone_string', 'Pacific/Auckland' );
		$email = \BeltoftServices\Emails\Emails::classes()['BeltoftServices_CardExpiring'];
		$email = new $email();

		foreach ( array( false, true ) as $expired ) {
			$email->trigger( $user, '4242', gmmktime( 0, 0, 0, 9, 0, 2030 ), $expired, 'http://example.org/pm/' );
			$html  = (string) $email->get_content_html();
			$plain = (string) $email->get_content_plain();

			foreach ( array( $html, $plain ) as $body ) {
				$this->assertStringContainsString( 'ending in 4242', $body );
				$this->assertStringContainsString( 'http://example.org/pm/', $body );
				$this->assertStringContainsString( 'Add a new card to keep your pay as you go services running.', $body );
				$this->assertStringNotContainsString( "\u{2014}", $body );
				$this->assertDoesNotMatchRegularExpression( '/[€$]|EUR|DKK|\d+[.,]\d\d/', wp_strip_all_tags( $body ) );
				$this->assertStringNotContainsString( '!', wp_strip_all_tags( $body ) );
			}

			$this->assertStringContainsString( $expired ? 'has expired' : 'expires on 31 August 2030', $plain );
			$this->assertStringContainsString( '<a href="http://example.org/pm/">Update card</a>', $html );
			$this->assertStringNotContainsString( '<', $plain );
		}
	}

	public function test_the_card_email_date_is_the_long_date_whatever_the_site_format_is(): void {
		update_option( 'date_format', 'd/m/Y' );
		$user = get_userdata( $this->new_user() );
		$email = \BeltoftServices\Emails\Emails::classes()['BeltoftServices_CardExpiring'];
		$email = new $email();
		$email->trigger( $user, '4242', gmmktime( 0, 0, 0, 9, 0, 2030 ), false, 'http://example.org/pm/' );
		$plain = (string) $email->get_content_plain();
		update_option( 'date_format', 'F j, Y' );

		$this->assertStringContainsString( '31 August 2030', $plain );
		$this->assertStringNotContainsString( '31/08/2030', $plain );
	}

	public function test_the_job_hook_may_fire_with_an_empty_string_argument(): void {
		$this->assertSame( 0, ExpiryWarning::run( '' ) );
		$this->assertSame( 0, ExpiryWarning::run( 0 ) );
		do_action( ExpiryWarning::HOOK );
		$this->assertTrue( true, 'No TypeError.' );
	}

	private function set_email_enabled( bool $on ): void {
		foreach ( WC()->mailer()->get_emails() as $email ) {
			if ( $email instanceof \BeltoftServices\Emails\CardExpiring ) {
				$email->enabled = $on ? 'yes' : 'no';
			}
		}
	}

	public function test_a_failed_send_leaves_no_record_and_the_next_run_sends(): void {
		$user = $this->customer( 0 );
		$this->set_email_enabled( false );

		$this->assertSame( 0, ExpiryWarning::run() );
		$this->assertCount( 0, $this->mails );
		$this->assertSame( '', (string) Account::for_user( $user )->get_meta( ExpiryWarning::META ) );

		$this->set_email_enabled( true );
		$this->assertSame( 1, ExpiryWarning::run() );
		$this->assertSame( 0, ExpiryWarning::run() );
		$this->assertCount( 1, $this->mails );
	}

	public function test_a_card_seen_first_when_it_has_expired_gets_one_mail_that_says_so_in_subject_heading_and_body(): void {
		$user = $this->customer( -1 );
		$this->assertSame( 1, ExpiryWarning::run() );
		$this->assertSame( 0, ExpiryWarning::run() );

		$this->assertCount( 1, $this->mails );
		$this->assertSame( 'Your saved card has expired', $this->mails[0]['subject'] );
		$this->assertStringContainsString( 'Your saved card has expired', (string) $this->mails[0]['message'] );
		$this->assertStringContainsString( 'ending in 4242 has expired', (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $this->mails[0]['message'] ) ) );
		$this->assertNotNull( $user );
	}

	public function test_the_mail_is_built_in_the_language_of_the_first_order(): void {
		$this->settings( array( 'usage_order_language_meta' => '_bs_test_lang' ) );
		add_filter( 'get_available_languages', static fn( $l ) => array_merge( (array) $l, array( 'da_DK' ) ) );
		$old                           = $GLOBALS['wp_locale_switcher'];
		$GLOBALS['wp_locale_switcher'] = new \WP_Locale_Switcher();
		$GLOBALS['wp_locale_switcher']->init();

		$user  = $this->customer( 0 );
		$order = wc_create_order();
		$order->update_meta_data( '_bs_test_lang', 'da' );
		$order->save();
		$account = Account::for_user( $user );
		$account->set_parent_id( $order->get_id() );
		$account->save();

		$locale = '';
		$spy    = static function ( $date ) use ( &$locale ) {
			$locale = determine_locale();
			return $date;
		};
		add_filter( 'wp_date', $spy );
		$this->assertSame( 1, ExpiryWarning::run() );
		remove_filter( 'wp_date', $spy );
		$GLOBALS['wp_locale_switcher'] = $old;

		$this->assertSame( 'da_DK', $locale );
	}

	public function test_the_link_of_the_mail_is_built_inside_the_language_runner_of_the_first_order(): void {
		$this->settings( array( 'usage_order_language_meta' => '_bs_test_lang' ) );
		add_filter( 'get_available_languages', static fn( $l ) => array_merge( (array) $l, array( 'da_DK' ) ) );
		$old                           = $GLOBALS['wp_locale_switcher'];
		$GLOBALS['wp_locale_switcher'] = new \WP_Locale_Switcher();
		$GLOBALS['wp_locale_switcher']->init();

		$active = '';
		$called = array();
		add_filter( 'woocommerce_get_endpoint_url', static function ( $url ) use ( &$active ) {
			return '' !== $active ? add_query_arg( 'reqlang', $active, $url ) : $url;
		} );
		add_filter(
			'beltoft_services_language_runner',
			static function () use ( &$active, &$called ) {
				return static function ( string $language, callable $fn ) use ( &$active, &$called ) {
					$called[] = $language;
					$active   = $language;

					try {
						return $fn();
					} finally {
						$active = '';
					}
				};
			}
		);

		$user  = $this->customer( 0 );
		$order = wc_create_order();
		$order->update_meta_data( '_bs_test_lang', 'da' );
		$order->save();
		$account = Account::for_user( $user );
		$account->set_parent_id( $order->get_id() );
		$account->save();

		$this->assertSame( 1, ExpiryWarning::run() );
		$GLOBALS['wp_locale_switcher'] = $old;

		$this->assertSame( array( 'da' ), $called );
		$this->assertStringContainsString( 'reqlang=da', (string) $this->mails[0]['message'] );
	}

	public function test_a_card_that_expires_in_december_is_warned_about_with_the_last_day_of_the_year(): void {
		$user = $this->customer( 12 - (int) gmdate( 'n' ) );
		$item = ExpiryWarning::item( $user );

		$this->assertNotNull( $item );
		$this->assertStringContainsString( wp_date( (string) get_option( 'date_format' ), gmmktime( 0, 0, 0, 12, 31, (int) gmdate( 'Y' ) ), new \DateTimeZone( 'UTC' ) ), $item['text'] );

		// A card of January: the window opens in December, across the year end.
		$year = (int) gmdate( 'Y' ) + 1;
		$jan  = $this->new_user();
		wp_set_current_user( $jan );
		$token = new \WC_Payment_Token_CC();
		$token->set_gateway_id( 'stripe_cc' );
		$token->set_token( 'pm_jan' );
		$token->set_user_id( $jan );
		$token->set_card_type( 'visa' );
		$token->set_last4( '0101' );
		$token->set_expiry_month( '01' );
		$token->set_expiry_year( (string) $year );
		$token->save();
		\WC_Payment_Tokens::set_users_default( $jan, $token->get_id() );
		$plans = $this->usage_product();
		$this->usage_vm( $plans['u-None'], $jan, 5, Account::for_user( $jan )->get_id() );

		$this->assertNull( ExpiryWarning::for_user( $jan, gmmktime( 0, 0, 0, 12, 1, $year - 1 ) ) );
		$this->assertNotNull( ExpiryWarning::for_user( $jan, gmmktime( 0, 0, 0, 12, 15, $year - 1 ) ) );
	}

	public function test_an_account_on_hold_has_its_payment_line_and_no_card_line(): void {
		$user    = $this->customer( -1 );
		$account = Account::for_user( $user );
		$account->update_status( 'on-hold' );

		$this->assertNotNull( ExpiryWarning::for_user( $user ) );
		$this->assertNull( ExpiryWarning::item( $user ) );
	}

	public function test_the_classic_line_and_the_v2_script_print_an_item_without_a_name_cleanly(): void {
		$items = array( array( 'tone' => 'busy', 'sep' => '', 'state' => 'Payment', 'name' => '', 'text' => 'Your card ending in 4242 has expired.', 'link' => 'http://example.org/pm/', 'label' => 'Update card' ) );
		ob_start();
		include BELTOFT_SERVICES_PATH . 'templates/account/overview/attention.php';
		$html = (string) ob_get_clean();

		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringContainsString( '<span>Your card ending in 4242 has expired.</span>', $html );

		$js = (string) file_get_contents( BELTOFT_SERVICES_PATH . 'assets/v2/overview.js' );
		$this->assertStringContainsString( 'if ( item.name ) {', $js, 'No empty bold part.' );
		$this->assertStringContainsString( "item.name ? ( item.sep || '' ) + ' ' : ''", $js, 'No separator without a name.' );
	}
}
