<?php
/**
 * The alert to the customer when an alias that forwards outside the domain is created.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Mail;

use BeltoftServices\Emails\Emails;
use BeltoftServices\Mail\AliasNotice;
use BeltoftServices\Mail\Aliases;
use BeltoftServices\Resource;

require_once __DIR__ . '/MailTestCase.php';

final class AliasNoticeTest extends MailTestCase {

	private function mine( string $domain ): Resource {
		$user = self::factory()->user->create( array( 'user_email' => 'christian.beltoft@gmail.com', 'first_name' => 'Anna' ) );
		$r    = $this->ready_mail( $domain, array(), $user );
		// The licence's own address differs: the alert goes to the account.
		\BeltoftLicenses\Licenses::update( (int) $r->license()['id'], array( 'email' => 'christian.beltoft+licence@gmail.com' ) );
		$this->mails = array();

		return Resource::find( $r->id() );
	}

	public function test_an_alias_to_an_outside_address_sends_one_mail_to_the_account(): void {
		update_option( 'date_format', 'd/m/Y' );
		update_option( 'time_format', 'H.i' );
		update_option( 'timezone_string', 'Europe/Copenhagen' );
		$r = $this->mine( 'notice.example' );
		$this->assertIsArray( Aliases::create( $r, 'sales', 'thief@elsewhere.example' ) );

		$this->assertCount( 1, $this->mails );
		$mail = $this->mails[0];
		$this->assertSame( array( 'christian.beltoft@gmail.com' ), (array) $mail['to'] );
		$this->assertSame( 'A new alias on notice.example forwards to another domain', $mail['subject'] );
		$text = (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $mail['message'] ) );
		$this->assertStringContainsString( 'sales@notice.example', $text );
		$this->assertStringContainsString( 'thief@elsewhere.example', $text );
		$this->assertStringContainsString( 'delete the alias under Email in your account and change your account password', $text );
		$this->assertMatchesRegularExpression( '/ on \d{1,2} [A-Z][a-z]+ \d{4}, \d\d\.\d\d\./', $text, 'The long date as the other emails print it, the time in the site time format, no zone name.' );
		$this->assertStringNotContainsString( 'GMT', $text );
		$this->assertStringContainsString( wp_date( 'j F Y, H.i' ), $text );
		$this->assertStringNotContainsStringIgnoringCase( 'password:', $text );
		$this->assertStringNotContainsString( "\u{2014}", (string) $mail['message'] );
	}

	public function test_an_alias_that_stays_in_the_domain_sends_nothing(): void {
		$r = $this->mine( 'inside.example' );
		$this->assertIsArray( Aliases::create( $r, 'sales', 'anna@inside.example, bob@inside.example' ) );
		$this->assertCount( 0, $this->mails );
	}

	public function test_a_failed_create_sends_nothing(): void {
		$r = $this->mine( 'failed.example' );
		$this->mailcow->fail_next( 'add_alias', new \WP_Error( 'mailcow_transport', 'cURL error' ) );
		$this->assertWPError( Aliases::create( $r, 'sales', 'thief@elsewhere.example' ) );
		$this->assertCount( 0, $this->mails );

		$this->settings( array( 'mail_allow_external_forward' => 0 ) );
		$this->assertWPError( Aliases::create( $r, 'other', 'thief@elsewhere.example' ) );
		$this->assertCount( 0, $this->mails, 'A refused request sends nothing either.' );
	}

	public function test_the_setting_off_sends_nothing(): void {
		$this->assertSame( 1, (int) \BeltoftServices\Settings::get( 'mail_alias_notice' ), 'On by default.' );
		$this->settings( array( 'mail_alias_notice' => 0 ) );
		$r = $this->mine( 'off.example' );
		$this->assertIsArray( Aliases::create( $r, 'sales', 'thief@elsewhere.example' ) );
		$this->assertCount( 0, $this->mails );
	}

	public function test_several_targets_list_only_the_outside_ones(): void {
		$r = $this->mine( 'many.example' );
		$this->assertIsArray( Aliases::create( $r, 'team', 'anna@many.example, a@one.example, B@Two.example' ) );

		$this->assertCount( 1, $this->mails );
		$text = (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $this->mails[0]['message'] ) );
		$this->assertStringContainsString( 'a@one.example', $text );
		$this->assertStringContainsString( 'b@two.example', $text );
		$this->assertStringNotContainsString( 'anna@many.example', $text );
		$this->assertStringContainsString( 'Forwards to addresses outside your domain', $text );
	}

	public function test_outside_is_decided_by_the_domain_of_the_address(): void {
		$this->assertSame( array( 'x@sub.d.example', 'y@d.example.net' ), AliasNotice::outside( 'D.example', array( 'x@sub.d.example', 'a@d.example', 'y@d.example.net' ) ) );
	}

	public function test_both_templates_render_the_alias_and_the_outside_addresses(): void {
		update_option( 'date_format', 'j F Y' );
		update_option( 'time_format', 'H:i' );
		update_option( 'timezone_string', 'UTC' );
		$r     = $this->mine( 'render.example' );
		$email = Emails::get( 'beltoft_services_mail_alias' );
		$this->assertNotNull( $email );
		$email->trigger( $r, array( 'alias_address' => 'sales@render.example', 'alias_targets' => array( 'a@one.example', 'b@two.example' ), 'alias_at' => 1900000000 ) );
		$html  = (string) $email->get_content_html();
		$plain = (string) $email->get_content_plain();

		foreach ( array( $html, $plain ) as $body ) {
			$this->assertStringContainsString( 'sales@render.example', $body );
			$this->assertStringContainsString( 'a@one.example', $body );
			$this->assertStringContainsString( 'b@two.example', $body );
			$this->assertStringContainsString( '17 March 2030, 17:46', $body );
			$this->assertStringContainsString( 'change your account password', $body );
			$this->assertStringNotContainsString( "\u{2014}", $body );
			$this->assertStringNotContainsString( '!', wp_strip_all_tags( $body ) );
		}

		$this->assertStringContainsString( '<table', $html );
		$this->assertStringNotContainsString( '<', $plain );
		$this->assertStringContainsString( wc_get_account_endpoint_url( 'email' ), $plain );
		$this->assertStringContainsString( 'Hi Anna,', $plain );
	}

	public function test_targets_given_as_one_comma_string_and_an_upper_case_domain(): void {
		$r = $this->mine( 'Upper.Example' );
		$this->assertIsArray( Aliases::create( $r, 'team', 'Anna@UPPER.example, Out@Elsewhere.EXAMPLE,out@elsewhere.example' ) );

		$this->assertCount( 1, $this->mails );
		$text = wp_strip_all_tags( (string) $this->mails[0]['message'] );
		$this->assertStringContainsString( 'out@elsewhere.example', $text );
		$this->assertSame( 1, substr_count( $text, 'out@elsewhere.example' ), 'Once, though given twice.' );
		$this->assertStringNotContainsString( 'anna@upper.example', $text );
	}

	public function test_a_deleted_and_created_again_alias_sends_again(): void {
		$r = $this->mine( 'again.example' );
		$this->assertIsArray( Aliases::create( $r, 'sales', 'x@elsewhere.example' ) );
		$this->assertTrue( Aliases::delete( $r, 'sales@again.example' ) );
		$this->assertIsArray( Aliases::create( $r, 'sales', 'x@elsewhere.example' ) );

		$this->assertCount( 2, $this->mails );
	}

	public function test_a_throwing_mailer_does_not_fail_the_create(): void {
		$r = $this->mine( 'throws.example' );
		add_filter(
			'pre_wp_mail',
			static function () {
				throw new \RuntimeException( 'mailer down' );
			},
			1
		);

		$this->assertIsArray( Aliases::create( $r, 'sales', 'x@elsewhere.example' ) );
		$this->assertCount( 1, Aliases::all( $r ) );
	}
}
