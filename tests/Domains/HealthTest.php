<?php
/** Registrar balance alert tests. @package BeltoftServices */
namespace BeltoftServices\Tests\Domains;

use BeltoftServices\Domains\FakeClient;
use BeltoftServices\Domains\FakeDns;
use BeltoftServices\Domains\Health;
use BeltoftServices\Domains\DomainDriver;
use BeltoftServices\Resource;
use BeltoftServices\Tests\TestCase;

class HealthTest extends TestCase {
	public function test_low_balance_alerts_once_per_day(): void {
		delete_option( Health::LOW_ALERT );
		$this->settings( array( 'domain_low_balance' => 50, 'admin_email' => 'admin@example.com' ) );
		$op = new FakeClient();
		$op->reply( 'GET', '/resellers', array( 'balance' => 12.5, 'currency' => 'EUR' ) );
		$op->reply( 'GET', '/resellers', array( 'balance' => 12.5, 'currency' => 'EUR' ) );
		add_filter( 'beltoft_services_domains_client', static fn() => $op );
		$this->assertSame( 12.5, Health::balance() );
		$this->assertSame( 12.5, Health::balance() );
		$this->assertSame( gmdate( 'Y-m-d' ), get_option( Health::LOW_ALERT ) );
	}

	public function test_dns_check_reports_orphan_zone(): void {
		$this->settings( array( 'domain_nameservers' => 'ns1.example.net,ns2.example.net' ) );
		$dns = new FakeDns();
		$dns->create_zone( 'orphan-example.net', array( 'ns1.example.net', 'ns2.example.net' ) );
		add_filter( 'beltoft_services_domains_dns', static fn() => $dns );
		$issues = Health::dns_check();
		$this->assertContains( 'orphan-example.net: orphan zone', $issues );
	}

	public function test_dns_check_skips_the_sites_own_zones(): void {
		$this->settings( array( 'domain_nameservers' => 'ns1.example.net,ns2.example.net', 'domain_infrastructure_zones' => 'Example.net., own-ns.example' ) );
		$dns = new FakeDns();
		$dns->create_zone( 'example.net', array( 'ns1.example.net', 'ns2.example.net' ) );
		$dns->create_zone( 'own-ns.example', array( 'ns1.example.net', 'ns2.example.net' ) );
		$dns->create_zone( 'stray-example.net', array( 'ns1.example.net', 'ns2.example.net' ) );
		add_filter( 'beltoft_services_domains_dns', static fn() => $dns );
		$issues = Health::dns_check();
		$this->assertSame( array( 'stray-example.net: orphan zone' ), $issues );
	}

	public function test_dns_check_reports_old_serial_mismatch(): void {
		$this->settings( array( 'domain_nameservers' => 'ns1.example.net,ns2.example.net' ) );
		$dns = new FakeDns();
		$dns->create_zone( 'mismatch-example.net', array( 'ns1.example.net', 'ns2.example.net' ) );
		add_filter( 'beltoft_services_domains_dns', static fn() => $dns );
		$product = $this->service_product( 'domain' );
		$license = $this->service_license( $product, array( 'fire' => false ) );
		$r = Resource::create( $license, new DomainDriver(), array(), array( 'state' => 'ready', 'domain' => 'mismatch-example.net', 'zone_claimed' => true, 'dns_mismatch_since' => time() - 16 * MINUTE_IN_SECONDS ) );
		$this->assertInstanceOf( Resource::class, $r );
		add_filter( 'beltoft_services_dns_query', static fn( $value, $server, $name, $type ) => 'mismatch-example.net' === $name && 6 === $type ? 2 : $value, 10, 4 );
		$this->assertContains( 'mismatch-example.net: SOA serial mismatch for over 15 minutes', Health::dns_check() );
	}

	public function test_dns_check_skips_a_zone_a_feature_names_as_its_own(): void {
		$this->settings( array( 'domain_nameservers' => 'ns1.example.net,ns2.example.net' ) );
		$dns = new FakeDns();
		$dns->create_zone( 'sites.example.net', array( 'ns1.example.net', 'ns2.example.net' ) );
		$dns->create_zone( 'stray-example.net', array( 'ns1.example.net', 'ns2.example.net' ) );
		add_filter( 'beltoft_services_domains_dns', static fn() => $dns );
		add_filter( 'beltoft_services_infrastructure_zones', static fn( $zones ) => array_merge( $zones, array( 'Sites.Example.net.', '' ) ) );
		$this->assertSame( array( 'sites.example.net' ), Health::infrastructure_zones() );
		$this->assertSame( array( 'stray-example.net: orphan zone' ), Health::dns_check() );
	}

	public function test_dns_check_reports_a_missing_soa_only_when_the_next_run_fails_too(): void {
		$this->settings( array( 'domain_nameservers' => 'ns1.example.net,ns2.example.net' ) );
		$dns = new FakeDns();
		$dns->create_zone( 'silent-example.net', array( 'ns1.example.net', 'ns2.example.net' ) );
		add_filter( 'beltoft_services_domains_dns', static fn() => $dns );
		$product = $this->service_product( 'domain' );
		$license = $this->service_license( $product, array( 'fire' => false ) );
		$r = Resource::create( $license, new DomainDriver(), array(), array( 'state' => 'ready', 'domain' => 'silent-example.net', 'zone_claimed' => true ) );
		$this->assertInstanceOf( Resource::class, $r );
		$serial = \BeltoftServices\Domains\DnsQuery::zone_serial( $dns->zone( 'silent-example.net' ) );
		$answer = new \WP_Error( 'timeout', 'no answer' );
		add_filter(
			'beltoft_services_dns_query',
			static function ( $value, $server, $name, $type ) use ( &$answer ) {
				return 'silent-example.net' === $name && 6 === $type ? $answer : $value;
			},
			10,
			4
		);
		$line = 'silent-example.net: missing SOA at ns2.example.net';
		$this->assertNotContains( $line, Health::dns_check(), 'one lost answer is not mailed' );
		$this->assertContains( $line, Health::dns_check(), 'the second failure in a row is' );
		$answer = $serial;
		$this->assertNotContains( $line, Health::dns_check() );
		$this->assertEmpty( Resource::find( $r->id() )->get( 'dns_soa_missing_since' ) );
		$answer = new \WP_Error( 'timeout', 'no answer' );
		$this->assertNotContains( $line, Health::dns_check(), 'after a good answer the count starts again' );
	}
}
