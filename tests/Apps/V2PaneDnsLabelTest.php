<?php
/**
 * The name of the app's DNS record as a provider's panel asks for it.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Tests\Apps;

use BeltoftServices\Apps\V2Pane;
use BeltoftServices\Tests\TestCase;

/**
 * A domain itself is "@"; a name under a domain is the part before it, never "@" (that would move the whole domain).
 */
final class V2PaneDnsLabelTest extends TestCase {

	public function test_the_record_name_is_at_for_a_domain_and_the_label_for_a_name_under_it(): void {
		$label = new \ReflectionMethod( V2Pane::class, 'dns_label' );
		$label->setAccessible( true );

		$this->assertSame( '@', $label->invoke( null, 'example.org' ) );
		$this->assertSame( 'shop', $label->invoke( null, 'shop.example.org' ) );
		$this->assertSame( 'a.shop', $label->invoke( null, 'a.shop.example.org' ) );
	}
}
