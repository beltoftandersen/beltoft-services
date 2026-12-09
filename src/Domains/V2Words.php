<?php
/**
 * The words of the Domains area of the v2 dashboard (data.t).
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Domains;

defined( 'ABSPATH' ) || exit;

/**
 * The classic page's own sentences, in the page language: the scripts read them as t.<key>. The area is its own page (it may not
 * import the server page's table), so the few words the shared helpers read are here too, with the classic text. Only three sentences are new (the ones that
 * send the customer to the current My Account for a part not moved yet); every other one is a string of the classic domain page.
 */
final class V2Words {

	/**
	 * The words.
	 *
	 * @return array<string, string>
	 */
	public static function words(): array {
		return self::import_words() + array(
			// The words every dashboard page's shared helpers read (S.act, the toasts, the copy button): the classic strings of the server page.
			'ok'               => __( 'OK', 'beltoft-services' ),
			'done'             => __( 'Done.', 'beltoft-services' ),
			'cancel'           => __( 'Cancel', 'beltoft-services' ),
			'copy'             => __( 'Copy', 'beltoft-services' ),
			'copied'           => __( 'Copied', 'beltoft-services' ),
			'queued'           => __( 'Your request is on its way. This can take a minute.', 'beltoft-services' ),
			'failed'           => __( 'Something went wrong. Please try again.', 'beltoft-services' ),
			'expired'          => __( 'Your session has expired. Please reload the page.', 'beltoft-services' ),
			'tooMany'          => __( 'Too many requests. Please wait a minute and try again.', 'beltoft-services' ),
			'working'          => __( 'Working…', 'beltoft-services' ),
			'saving'           => __( 'Saving…', 'beltoft-services' ),
			'checking'         => __( 'Checking…', 'beltoft-services' ),
			'preparing'        => __( 'Preparing…', 'beltoft-services' ),
			'switching'        => __( 'Switching…', 'beltoft-services' ),
			'refused'          => __( 'This is not available right now.', 'beltoft-services' ),
			/* translators: %s: the word to type. */
			'typeConfirm'      => __( 'Type %s to confirm', 'beltoft-services' ),
			'noPane'           => __( 'This tab is in the current My Account.', 'beltoft-services' ),
			'domSections'      => __( 'Domain sections', 'beltoft-services' ),
			'payRenewal'       => __( 'Pay the renewal', 'beltoft-services' ),
			'restoreDomain'    => __( 'Restore domain', 'beltoft-services' ),
			'restoreTheDomain' => __( 'Restore the domain', 'beltoft-services' ),
			'restoreContact'   => __( 'To restore it, contact us.', 'beltoft-services' ),
			// DNS records.
			'dnsRecords'       => __( 'DNS records', 'beltoft-services' ),
			'dnsName'          => __( 'Name', 'beltoft-services' ),
			'dnsType'          => __( 'Type', 'beltoft-services' ),
			'dnsTtl'           => __( 'TTL', 'beltoft-services' ),
			'dnsValue'         => __( 'Value', 'beltoft-services' ),
			'dnsPriority'      => __( 'Priority', 'beltoft-services' ),
			'dnsWeight'        => __( 'Weight', 'beltoft-services' ),
			'dnsPort'          => __( 'Port', 'beltoft-services' ),
			'dnsFlag'          => __( 'Flag', 'beltoft-services' ),
			'dnsTag'           => __( 'Tag', 'beltoft-services' ),
			'dnsOff'           => __( 'Off', 'beltoft-services' ),
			'dnsEmpty'         => __( 'No DNS records yet.', 'beltoft-services' ),
			'dnsUnavailable'   => __( 'Your DNS records cannot be shown right now. Reload the page in a minute.', 'beltoft-services' ),
			/* translators: %d: number of DNS records */
			'dnsShowAll'       => __( 'Show all %d records', 'beltoft-services' ),
			'dnsShowFewer'     => __( 'Show fewer', 'beltoft-services' ),
			// The record editor: the strings of the classic editor (Panels / domain-page.php), so they have Danish.
			'dnsAdd'           => __( 'Add record', 'beltoft-services' ),
			'dnsEdit'          => __( 'Edit', 'beltoft-services' ),
			'dnsDelete'        => __( 'Delete', 'beltoft-services' ),
			'dnsSave'          => __( 'Save', 'beltoft-services' ),
			'dnsActions'       => __( 'Actions', 'beltoft-services' ),
			'dnsStatus'        => __( 'Status', 'beltoft-services' ),
			'dnsDeleteQ'       => __( 'Delete this record?', 'beltoft-services' ),
			'dnsSaved'         => __( 'Record saved.', 'beltoft-services' ),
			'dnsDeleted'       => __( 'Record deleted.', 'beltoft-services' ),
			'dnsNeedValue'     => __( 'Enter a value for the record.', 'beltoft-services' ),
			'dnsNeedNumber'    => __( 'Enter whole numbers in the number fields.', 'beltoft-services' ),
			'dnsNetwork'       => __( 'The change could not be sent. Check your connection and try again.', 'beltoft-services' ),
			'dnsSetHint'       => __( 'Name and type cannot change while this name has several records of this type.', 'beltoft-services' ),
			'dnsNameHint'      => __( '@ for the domain itself, or a name like www', 'beltoft-services' ),
			/* translators: 1: record type, 2: record name */
			'dnsEditLabel'     => __( 'Edit %1$s record %2$s', 'beltoft-services' ),
			'ttl60'            => __( '1 minute', 'beltoft-services' ),
			'ttl300'           => __( '5 minutes', 'beltoft-services' ),
			'ttl3600'          => __( '1 hour', 'beltoft-services' ),
			'ttl14400'         => __( '4 hours', 'beltoft-services' ),
			'ttl86400'         => __( '1 day', 'beltoft-services' ),
			/* translators: %d: seconds */
			'ttlOther'         => __( '%d seconds', 'beltoft-services' ),
			// Importing records: the zone file import and the review step of a transfer (the classic sentences).
			'importTitle'      => __( 'Import from a zone file', 'beltoft-services' ),
			'importText'       => __( 'Export the zone file from your current DNS provider and import it here. In most DNS providers this is called Export or Download zone file.', 'beltoft-services' ),
			'reviewTitle'      => __( 'Import your DNS records', 'beltoft-services' ),
			'reviewText'       => __( 'Your current DNS stops when the domain leaves. Move your records here before the transfer starts: export the zone file from your current DNS provider and import it below. In most DNS providers this is called Export or Download zone file.', 'beltoft-services' ),
			'reviewCopied'     => __( 'No zone file? The list below is what we copied. Records we could not look up are not here: other sub-names (for example shop. or api.), other email services and verification records. Compare with your current DNS provider and add anything that is missing.', 'beltoft-services' ),
			'ackNoZone'        => __( 'I did not import a zone file. I understand that records we could not find are missing until I add them.', 'beltoft-services' ),
			'checkedRecords'   => __( 'I have checked the records', 'beltoft-services' ),
			'zoneTooLarge'     => __( 'This file is too large. A zone file can be at most 100 KB.', 'beltoft-services' ),
			'zoneNotText'      => __( 'This file is not a text zone file.', 'beltoft-services' ),
			'importNeedText'   => __( 'Choose a file or paste its text first.', 'beltoft-services' ),
			// A transfer that waits for the customer.
			'fixNewCode'       => __( 'New transfer code', 'beltoft-services' ),
			'fixSend'          => __( 'Send the transfer again', 'beltoft-services' ),
			'fixCheck'         => __( 'Check now', 'beltoft-services' ),
			// Use Beltoft DNS.
			'adoptTitle'       => __( 'Use Beltoft DNS', 'beltoft-services' ),
			'adoptIntro'       => __( 'One place for your domain and its DNS. Name servers are the servers that answer for your domain. Your records have to be on our name servers before you switch, or your website and email stop.', 'beltoft-services' ),
			'adoptReview'      => __( 'Export the zone file from your current DNS provider (the list of all records of your domain, called Export or Download zone file in most DNS providers) and import it in DNS records. No zone file? We copied the records we could find. Records we could not look up are not there: other sub-names (for example shop. or api.), other email services and verification records.', 'beltoft-services' ),
			'adoptReady'       => __( 'Your records are in place. Switching sets our name servers at your registrar. You can switch back in Name servers.', 'beltoft-services' ),
			/* translators: %s: name of this shop. */
			'adoptSwitch'      => __( 'Switch to %s DNS', 'beltoft-services' ),
			// Name servers.
			'nsOurs'           => __( 'Our name servers', 'beltoft-services' ),
			'nsCustom'         => __( 'Custom name servers', 'beltoft-services' ),
			'nsCustomList'     => __( 'Custom name servers, separated by commas', 'beltoft-services' ),
			'nsMode'           => __( 'Name server mode', 'beltoft-services' ),
			'nsSave'           => __( 'Save name servers', 'beltoft-services' ),
			'nsCheck'          => __( 'Check name servers', 'beltoft-services' ),
			'nsElsewhere'      => __( '(DNS is hosted elsewhere)', 'beltoft-services' ),
			'nsBad'            => __( 'Enter two to six valid name servers.', 'beltoft-services' ),
			// Security.
			'dnssec'           => __( 'DNSSEC', 'beltoft-services' ),
			'dnssecOursText'   => __( 'DNSSEC signs the DNS records of your domain, so a visitor can check that the answer really comes from your domain. Your domain uses our name servers, so we sign the records and give the registry the key.', 'beltoft-services' ),
			'dnssecTurningOff' => __( 'DNSSEC is being turned off. This takes about a day: the registry drops the key first, and the records stay signed until visitors no longer hold it, so nobody loses your website.', 'beltoft-services' ),
			'dnssecIsOn'       => __( 'DNSSEC is on.', 'beltoft-services' ),
			'dnssecIsOff'      => __( 'DNSSEC is off.', 'beltoft-services' ),
			'dnssecTurnOn'     => __( 'Turn on DNSSEC', 'beltoft-services' ),
			'dnssecTurnOnNote' => __( 'We email you a code to confirm. Turning it on signs your records and then gives the registry the key. This can take a few minutes.', 'beltoft-services' ),
			'dnssecTurnOff'    => __( 'Turn off DNSSEC', 'beltoft-services' ),
			'dnssecTurnOffNote' => __( 'We email you a code to confirm. The registry drops the key first. This takes about a day, so that no visitor loses your website.', 'beltoft-services' ),
			'dnssecOtherText'  => __( 'Your domain uses other name servers. If your DNS provider signs your domain with DNSSEC, enter the key it gives you here, so the registry knows it. We do not sign your records.', 'beltoft-services' ),
			'dnssecNoKey'      => __( 'No DNSSEC key is set.', 'beltoft-services' ),
			/* translators: 1: flags, 2: protocol, 3: algorithm number */
			'dnssecKeyLine'    => __( 'Flags %1$d, protocol %2$d, algorithm %3$d', 'beltoft-services' ),
			'dnssecRemoveKey'  => __( 'Remove key', 'beltoft-services' ),
			'dnssecFull'       => __( 'The most keys this extension allows are set. Remove one to add another.', 'beltoft-services' ),
			'dnssecFlags'      => __( 'Flags', 'beltoft-services' ),
			'dnssecProtocol'   => __( 'Protocol', 'beltoft-services' ),
			'dnssecAlgorithm'  => __( 'Algorithm', 'beltoft-services' ),
			'dnssecPublicKey'  => __( 'Public key', 'beltoft-services' ),
			'dnssecAddKey'     => __( 'Add key', 'beltoft-services' ),
			'whois'            => __( 'WHOIS privacy', 'beltoft-services' ),
			'whoisText'        => __( 'WHOIS privacy (free): hides your name, address, email and phone in the public WHOIS.', 'beltoft-services' ),
			// Transfer.
			'transferIn'       => __( 'Transfer the registration here', 'beltoft-services' ),
			'transferInText'   => __( 'Transfer the registration to us and keep the domain and its DNS in one place. Your DNS records here stay as they are. The free DNS hosting ends when the transfer is done, because DNS is included with a domain.', 'beltoft-services' ),
			'transferOut'      => __( 'Transfer to another registrar', 'beltoft-services' ),
			'transferLocked'   => __( 'Your domain is locked, so it cannot be transferred to another registrar.', 'beltoft-services' ),
			'transferUnlocked' => __( 'Your domain is unlocked. Enter the transfer code at your new registrar.', 'beltoft-services' ),
			'unlockShow'       => __( 'Unlock and show transfer code', 'beltoft-services' ),
			'showCode'         => __( 'Show transfer code', 'beltoft-services' ),
			'lockAgain'        => __( 'Lock again', 'beltoft-services' ),
			'codeShown'        => __( 'Your transfer code is shown below.', 'beltoft-services' ),
			'transferCode'     => __( 'Transfer code', 'beltoft-services' ),
			'transferNeedCode' => __( 'Enter the transfer code.', 'beltoft-services' ),
			'transferStart'    => __( 'Transfer to us', 'beltoft-services' ),
			// Danger zone.
			'renewOn'          => __( 'Auto-renew is on', 'beltoft-services' ),
			'renewOff'         => __( 'Auto-renew is off', 'beltoft-services' ),
			'renewTurnOff'     => __( 'Turn off auto-renew', 'beltoft-services' ),
			'renewTurnOn'      => __( 'Turn auto-renew back on', 'beltoft-services' ),
			'renewNeedCard'    => __( 'To turn auto-renew back on, add a payment method to your account first.', 'beltoft-services' ),
			'renewNextOffAt'   => /* translators: %s: renewal date */
				__( 'We email you a payment link for the renewal on %s. Pay it to keep the domain.', 'beltoft-services' ),
			'renewNextOff'     => __( 'We email you a payment link for the renewal. Pay it to keep the domain.', 'beltoft-services' ),
			'renewNextOnAt'    => /* translators: %s: renewal date */
				__( 'The domain renews on %s and your payment method is charged then.', 'beltoft-services' ),
			'renewNextOn'      => __( 'The domain renews automatically and your payment method is charged then.', 'beltoft-services' ),
			'renewTurnOffAt'   => /* translators: %s: date the registration ends */
				__( 'If you turn it off, you get an invoice by email instead of an automatic charge. The domain stays registered until %s.', 'beltoft-services' ),
			'renewTurnOffNote' => __( 'If you turn it off, you get an invoice by email instead of an automatic charge. The domain stays registered until its end date.', 'beltoft-services' ),
			'renewStaysAt'     => /* translators: %s: date the registration ends */
				__( 'The domain stays registered until %s.', 'beltoft-services' ),
			'renewExpired'     => __( 'This domain has expired. Restore it on the Overview tab.', 'beltoft-services' ),
			'renewDoneOn'      => __( 'Auto-renew is on.', 'beltoft-services' ),
			'renewDoneOff'     => __( 'Auto-renew is off.', 'beltoft-services' ),
			'notAvailable'     => __( 'That is not available for this domain.', 'beltoft-services' ),
			'stopTitle'        => __( 'Stop DNS hosting', 'beltoft-services' ),
			'stopText'         => /* translators: %s: domain name */
				__( 'DNS hosting for %s ends at once. Its records stop answering and the subscription ends. Nothing is changed at your registrar: if the domain still uses our name servers, change them there first.', 'beltoft-services' ),
			'stopAsk'          => /* translators: %s: domain name */
				__( 'The DNS records of %s stop answering at once and the subscription ends. This cannot be undone here; to host the domain with us again you add it as a new domain.', 'beltoft-services' ),
			'stopQuestion'     => __( 'Stop DNS hosting?', 'beltoft-services' ),
		);
	}

	/**
	 * The words of the zone file import: the classic script's own table (RecordImport::strings()), under the names imp<Key>.
	 *
	 * @return array<string, string>
	 */
	private static function import_words(): array {
		$out = array();

		foreach ( RecordImport::strings() as $key => $text ) {
			$out[ 'imp' . ucfirst( (string) $key ) ] = (string) $text;
		}

		return $out;
	}

	/**
	 * The words of the add page for DNS hosting: the classic script's own table (DnsClaimPanel::strings()) under the names claim<Key>, with
	 * the name servers' states flattened, and the three sentences of the classic page's template.
	 *
	 * @return array<string, string>
	 */
	public static function claim(): array {
		$out = array(
			'claimTitle'       => __( 'Add a domain for DNS hosting', 'beltoft-services' ),
			'claimIntro'       => __( 'Keep your domain where it is registered and host its DNS here. You add one TXT record to prove the domain is yours, bring your existing records, then change the name servers at your registrar.', 'beltoft-services' ),
			'claimDomainLabel' => __( 'Domain name', 'beltoft-services' ),
			'claimAddDomain'   => __( 'Add domain', 'beltoft-services' ),
			'claimPlaceholder' => __( 'example.com', 'beltoft-services' ),
		);

		foreach ( DnsClaimPanel::strings() as $key => $text ) {
			$name = 'claim' . str_replace( ' ', '', ucwords( str_replace( '_', ' ', (string) $key ) ) );

			if ( is_array( $text ) ) {
				foreach ( $text as $sub => $line ) {
					$out[ $name . ucfirst( (string) $sub ) ] = (string) $line;
				}

				continue;
			}

			$out[ $name ] = (string) $text;
		}

		return $out;
	}
}
