<?php
/** The customer's page and the admin box of a certificate. @package BeltoftServices */
namespace BeltoftServices\Ssl;

use BeltoftServices\Account\Panel;
use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * The page shows what the certificate is, what validation waits for (with the exact values to copy), the downloads of the
 * public parts, the private key once when we made it, and the actions. Nothing secret is printed: the key is fetched by a
 * button, once, by a route that wipes it before it answers.
 */
final class Panels {
	public const HANDLE = 'beltoft-services-ssl';

	/** Hooks. */
	public static function register(): void {
		add_action( 'beltoft_services_account_assets', array( __CLASS__, 'early' ), 20, 2 );
		add_filter( 'beltoft_services_account_buttons', array( __CLASS__, 'buttons' ), 10, 2 );
	}

	/**
	 * The page draws its own buttons and forms, so the generic buttons of this driver are not printed.
	 *
	 * @param mixed $buttons  Buttons.
	 * @param mixed $resource Resource.
	 * @return mixed
	 */
	public static function buttons( $buttons, $resource ) {
		if ( is_array( $buttons ) && $resource instanceof Resource && SslDriver::ID === $resource->get( 'driver' ) ) {
			return array();
		}

		return $buttons;
	}

	/**
	 * The script and style of the page.
	 */
	public static function assets(): void {
		wp_enqueue_style( self::HANDLE, plugins_url( 'assets/ssl.css', BELTOFT_SERVICES_FILE ), array(), \BeltoftServices\Assets::version( 'assets/ssl.css' ) );
		wp_enqueue_script( self::HANDLE, plugins_url( 'assets/ssl.js', BELTOFT_SERVICES_FILE ), array( Panel::HANDLE, \BeltoftServices\Status::HANDLE, \BeltoftServices\Status::API_HANDLE ), \BeltoftServices\Assets::version( 'assets/ssl.js' ), true );
		wp_localize_script(
			self::HANDLE,
			'beltoftServicesSsl',
			array(
				'strings' => array(
					'failed'    => __( 'Something went wrong. Please try again.', 'beltoft-services' ),
					'limit'     => __( 'Too many requests. Please wait and try again later.', 'beltoft-services' ),
					'keyGone'   => __( 'The key has already been taken or is no longer available.', 'beltoft-services' ),
					'keyOnce'   => __( 'The key is saved on your device. It is shown one time only and we keep no copy.', 'beltoft-services' ),
					'p12Once'   => __( 'The .p12 file is saved on your device. It is made one time only and we keep no copy. Your password is', 'beltoft-services' ),
					'p12Saved'  => __( 'The .p12 file is saved on your device. We keep no copy.', 'beltoft-services' ),
					'copied'    => __( 'Copied', 'beltoft-services' ),
					'working'   => __( 'Working...', 'beltoft-services' ),
					'queued'    => __( 'Your request is on its way. This can take a minute.', 'beltoft-services' ),
					'confirm'   => __( 'Type CANCEL to cancel this certificate. The certificate stops working.', 'beltoft-services' ),
				),
			)
		);
	}

	/**
	 * Listener of beltoft_services_account_assets: on the certificates endpoint.
	 *
	 * @param mixed $parent   Handle of the panel script.
	 * @param mixed $endpoint The My Account endpoint being shown.
	 */
	public static function early( $parent = null, $endpoint = null ): void {
		unset( $parent );

		if ( is_string( $endpoint ) && \BeltoftServices\Account\ServiceArea::get( \BeltoftServices\Ssl\Ssl::class )->slug() === $endpoint && is_user_logged_in() ) {
			self::assets();
		}
	}

	/**
	 * A customer word for the state of the certificate.
	 *
	 * @param Resource $r Resource.
	 */
	public static function status_text( Resource $r ): string {
		$status = (string) $r->get( 'ssl_status' );

		if ( $r->get( 'ssl_cancelled' ) || in_array( $status, array( 'REJ', 'FAI' ), true ) ) {
			return __( 'Cancelled', 'beltoft-services' );
		}

		if ( 'EXP' === $status ) {
			return __( 'Expired', 'beltoft-services' );
		}

		if ( 'ACT' === $status ) {
			if ( $r->get( 'ssl_reissue_pending' ) ) {
				return __( 'Reissue in progress', 'beltoft-services' );
			}

			$to = (int) strtotime( (string) $r->get( 'ssl_valid_to' ) . ' UTC' );

			if ( $to > 0 ) {
				$days = (int) floor( ( $to - time() ) / DAY_IN_SECONDS );
				/* translators: %d: days. */
				return $days >= 0 ? sprintf( _n( 'Active, expires in %d day', 'Active, expires in %d days', $days, 'beltoft-services' ), $days ) : __( 'Expired', 'beltoft-services' );
			}

			return __( 'Active', 'beltoft-services' );
		}

		if ( 'REQ' === $status ) {
			$manual = array_filter( (array) $r->get( 'ssl_validation_rows' ), static fn( $row ) => is_array( $row ) && ! in_array( (string) ( $row['status'] ?? '' ), array( 'sent', 'published' ), true ) );

			return array() !== $manual ? __( 'Waiting for validation', 'beltoft-services' ) : __( 'Waiting for the certificate authority', 'beltoft-services' );
		}

		return __( 'Being set up', 'beltoft-services' );
	}

	/**
	 * The facts at the top of the page: label and value, the ones with a value only. The classic page and the dashboard print these.
	 *
	 * @param Resource $r Resource.
	 * @return array<int, array{key: string, label: string, value: string}>
	 */
	public static function facts( Resource $r ): array {
		$name  = (string) $r->get( 'ssl_name' );
		$fmt   = static fn( string $utc ): string => '' === $utc ? '' : wp_date( get_option( 'date_format' ), (int) strtotime( $utc . ' UTC' ) );
		$names = array_column( SslNames::entries( $r ), 'name' );
		$rows  = array();

		if ( Provision::is_smime( $r ) ) {
			$rows[] = array( 'key' => 'name', 'label' => __( 'Email address', 'beltoft-services' ), 'value' => $name );
		} elseif ( count( $names ) > 1 ) {
			$rows[] = array( 'key' => 'name', 'label' => __( 'Names', 'beltoft-services' ), 'value' => implode( ', ', $names ) );
		} else {
			$rows[] = array( 'key' => 'name', 'label' => __( 'Name', 'beltoft-services' ), 'value' => $name );
		}

		$rows[] = array( 'key' => 'status', 'label' => __( 'Status', 'beltoft-services' ), 'value' => self::status_text( $r ) );

		if ( '' !== (string) $r->get( 'ssl_cert' ) ) {
			$rows[] = array( 'key' => 'from', 'label' => __( 'Valid from', 'beltoft-services' ), 'value' => $fmt( (string) $r->get( 'ssl_valid_from' ) ) );
			$rows[] = array( 'key' => 'to', 'label' => __( 'Valid to', 'beltoft-services' ), 'value' => $fmt( (string) $r->get( 'ssl_valid_to' ) ) );
			$rows[] = array( 'key' => 'service', 'label' => __( 'Yearly service ends', 'beltoft-services' ), 'value' => $fmt( (string) $r->get( 'ssl_order_expires' ) ) );
		}

		return array_values( array_filter( $rows, static fn( $row ) => '' !== $row['value'] ) );
	}

	/**
	 * The note under the facts.
	 *
	 * @param Resource $r Resource.
	 */
	public static function note( Resource $r ): string {
		if ( Provision::is_smime( $r ) ) {
			return __( 'Install the certificate in your email program to sign and encrypt email. Install a .p12 file with its password; with your own key, install the certificate where the key is. If you lose the key, reissue the certificate for free with a new one.', 'beltoft-services' );
		}

		return __( 'Certificates are valid for at most 199 days now and 100 days from March 2027. Your yearly order is reissued during the year, and each new certificate has to be installed. We email you when a new one is ready, and the pull address above always holds the current one.', 'beltoft-services' );
	}

	/**
	 * Prints the customer's page.
	 *
	 * @param Resource $r Resource.
	 */
	public static function account( Resource $r ): void {
		self::assets();

		$name    = (string) $r->get( 'ssl_name' );
		$status  = (string) $r->get( 'ssl_status' );
		$rows    = array_values( array_filter( (array) $r->get( 'ssl_validation_rows' ), 'is_array' ) );
		$actions = Operations::offered( $r );

		echo '<div class="beltoft-services-ssl" data-resource="' . esc_attr( (string) $r->id() ) . '" data-name="' . esc_attr( $name ) . '">';
		echo '<dl class="beltoft-services-facts beltoft-services-ssl__facts">';

		foreach ( self::facts( $r ) as $fact ) {
			self::fact( $fact['label'], $fact['value'] );
		}

		echo '</dl>';

		if ( 'REQ' === $status && array() !== $rows ) {
			self::validation( $r, $rows );
		}

		if ( '' !== (string) $r->get( 'ssl_cert' ) ) {
			self::downloads( $r );
		}

		echo '<p class="beltoft-services-ssl__note">' . esc_html( self::note( $r ) ) . '</p>';

		if ( array() !== $actions && '' !== $r->get( 'remote_id' ) ) {
			self::actions( $r, $actions );
		}

		echo '<div class="beltoft-services-ssl__notice" role="status" aria-live="polite" hidden></div>';
		echo '</div>';
	}

	/**
	 * One fact.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 */
	private static function fact( string $label, string $value ): void {
		if ( '' !== $value ) {
			echo '<div><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>';
		}
	}

	/**
	 * What validation waits for, as plain data: the sentences, the DNS guides (models of DnsRecordsGuide) and the files for the website.
	 * The classic page prints it, the dashboard draws it.
	 *
	 * @param Resource                          $r    Resource.
	 * @param array<int, array<string, string>> $rows Rows.
	 * @return array{intro: array<int, string>, guides: array<int, array<string, mixed>>, files: array<int, array<string, string>>, files_intro: string, files_note: string, multi: bool}
	 */
	public static function validation_model( Resource $r, array $rows ): array {
		$kind  = (string) $r->get( 'ssl_validation' );
		$multi = SslNames::is_multi( $r );
		$model = array( 'intro' => array(), 'guides' => array(), 'files' => array(), 'files_intro' => '', 'files_note' => '', 'multi' => $multi );

		if ( 'email' === $kind && Provision::is_smime( $r ) ) {
			/* translators: %s: email address of the certificate. */
			$model['intro'][] = sprintf( __( 'The certificate authority sent an email with a link to %s. Open it and click the link to confirm that the mailbox is yours. The certificate is issued a few minutes after that.', 'beltoft-services' ), (string) ( $rows[0]['value'] ?? '' ) );
			$model['intro'][] = __( 'If the email did not arrive, look in your spam folder, or open the certificate authority page below.', 'beltoft-services' );

			return $model;
		}

		if ( 'email' === $kind ) {
			/* translators: %s: approval email address. */
			$model['intro'][] = sprintf( __( 'The certificate authority sent an email to %s. Open it and approve the request.', 'beltoft-services' ), (string) ( $rows[0]['value'] ?? '' ) );

			return $model;
		}

		$done = array_filter( $rows, static fn( $row ) => 'published' === ( $row['status'] ?? '' ) );
		$rows = array_values( array_filter( $rows, static fn( $row ) => 'published' !== ( $row['status'] ?? '' ) ) );

		if ( array() !== $done ) {
			if ( $multi ) {
				/* translators: %s: domain names. */
				$model['intro'][] = sprintf( __( 'We added the validation records to your DNS for %s. The certificate is issued when the authority has seen them.', 'beltoft-services' ), implode( ', ', array_unique( array_column( $done, 'domain' ) ) ) );
			} else {
				$model['intro'][] = __( 'We added the validation record to your DNS. The certificate is issued when the authority has seen it.', 'beltoft-services' );
			}
		}

		if ( array() === $rows ) {
			return $model;
		}

		// Records to add at the DNS provider go to the shared guide; a file for the website keeps its own list.
		$files = array_values( array_filter( $rows, static fn( $row ) => 'file' === ( $row['type'] ?? '' ) ) );
		$rows  = array_values( array_filter( $rows, static fn( $row ) => 'file' !== ( $row['type'] ?? '' ) ) );

		// A CNAME record at the customer's DNS provider: the shared guide (the certificate authority looks for it, not we).
		$groups = array();

		foreach ( $rows as $row ) {
			$base              = ltrim( (string) ( $row['domain'] ?? SslNames::entries( $r )[0]['name'] ), '*.' );
			$groups[ $base ][] = $row;
		}

		foreach ( $groups as $base => $list ) {
			$records = array();

			foreach ( $list as $row ) {
				$records[] = array(
					'type'     => 'CNAME',
					'name'     => (string) ( $row['name'] ?? '' ),
					'value'    => (string) ( $row['value'] ?? '' ),
					'required' => true,
					'purpose'  => __( 'Lets the certificate authority see that you control the name.', 'beltoft-services' ),
					'status'   => SslDnsWatch::status_of( $r, (string) ( $row['name'] ?? '' ) ),
				);
			}

			$model['guides'][] = array(
				'id'        => 'ssl-' . $base,
				'domain'    => (string) $base,
				'title'     => sprintf( /* translators: %s: domain name. */ __( 'Validate %s for the certificate', 'beltoft-services' ), \BeltoftServices\Domains\HostName::display( (string) $base ) ),
				'why'       => __( 'The certificate authority issues the certificate after it finds this record. Nothing is issued until then.', 'beltoft-services' ),
				'done_text' => __( 'The record is found. Leave it in place: it lets later renewals and reissues validate without you.', 'beltoft-services' ),
				'records'   => $records,
				'notes'     => array( __( 'Leave the record in place after the certificate is issued. It lets later reissues validate without you.', 'beltoft-services' ) ),
			);
		}

		if ( array() !== $files ) {
			$model['files']       = $files;
			$model['files_intro'] = __( 'Put a file with this content on your website, at this address:', 'beltoft-services' );
			$model['files_note']  = __( 'Leave the record in place after the certificate is issued. It lets later reissues validate without you.', 'beltoft-services' );
		}

		return $model;
	}

	/**
	 * What validation waits for.
	 *
	 * @param Resource                          $r    Resource.
	 * @param array<int, array<string, string>> $rows Rows.
	 */
	private static function validation( Resource $r, array $rows ): void {
		$model = self::validation_model( $r, $rows );

		echo '<h3>' . esc_html__( 'Validation', 'beltoft-services' ) . '</h3>';

		foreach ( $model['intro'] as $line ) {
			echo '<p>' . esc_html( $line ) . '</p>';
		}

		foreach ( $model['guides'] as $guide ) {
			\BeltoftServices\Domains\DnsRecordsGuide::render( $guide );
		}

		if ( array() === $model['files'] ) {
			return;
		}

		echo '<p>' . esc_html( $model['files_intro'] ) . '</p>';
		echo '<table class="beltoft-services-ssl__rows"><tbody>';

		foreach ( $model['files'] as $row ) {
			if ( $model['multi'] && ! empty( $row['domain'] ) ) {
				echo '<tr><th colspan="2" scope="colgroup">' . esc_html( (string) $row['domain'] ) . '</th></tr>';
			}

			echo '<tr><th scope="row">' . esc_html__( 'Address', 'beltoft-services' ) . '</th><td><code>' . esc_html( (string) ( $row['name'] ?? '' ) ) . '</code></td></tr>';
			echo '<tr><th scope="row">' . esc_html__( 'Content', 'beltoft-services' ) . '</th><td><code style="white-space:pre-wrap;word-break:break-all">' . esc_html( (string) ( $row['value'] ?? '' ) ) . '</code></td></tr>';
		}

		echo '</tbody></table>';
		echo '<p>' . esc_html( $model['files_note'] ) . '</p>';
	}

	/**
	 * What the downloads block offers, as plain data: the files of the public parts, the pull address, and which way the private key is
	 * given (p12 for S/MIME, key, gone when it was taken or deleted, none). The key itself is never in it.
	 *
	 * @param Resource $r Resource.
	 * @return array{parts: array<string, string>, pull: string, smime: bool, key: string}
	 */
	public static function downloads_model( Resource $r ): array {
		$smime = Provision::is_smime( $r );
		$key   = 'none';

		if ( $smime && Keys::revealable( $r ) ) {
			$key = 'p12';
		} elseif ( Keys::revealable( $r ) ) {
			$key = 'key';
		} elseif ( 'generate' === (string) $r->get( 'ssl_key_mode' ) ) {
			$key = 'gone';
		}

		return array(
			'parts' => array( 'fullchain' => __( 'Certificate with chain', 'beltoft-services' ), 'cert' => __( 'Certificate only', 'beltoft-services' ), 'chain' => __( 'Chain only', 'beltoft-services' ) ),
			'pull'  => rest_url( \BeltoftServices\Api\Routes::NAMESPACE . '/resources/' . $r->id() . '/ssl-certificate' ),
			'smime' => $smime,
			'key'   => $key,
		);
	}

	/**
	 * Downloads, the pull address and the key.
	 *
	 * @param Resource $r Resource.
	 */
	private static function downloads( Resource $r ): void {
		$model = self::downloads_model( $r );

		echo '<h3>' . esc_html__( 'Your certificate', 'beltoft-services' ) . '</h3><p class="beltoft-services-ssl__downloads">';

		foreach ( $model['parts'] as $part => $label ) {
			echo '<button type="button" class="button woocommerce-button" data-ssl-download="' . esc_attr( $part ) . '">' . esc_html( $label ) . '</button> ';
		}

		echo '</p>';

		echo '<p class="beltoft-services-ssl__pull">' . esc_html__( 'To fetch the current certificate from a script, read this address with an API token (read access is enough). It never holds a key.', 'beltoft-services' ) . '<br><code>' . esc_html( $model['pull'] ) . '</code></p>';

		if ( 'p12' === $model['key'] ) {
			echo '<p><label>' . esc_html__( 'Password for the .p12 file (at least 12 characters, or leave empty and we make one)', 'beltoft-services' ) . '<br><input type="password" class="input-text" data-ssl-p12-password autocomplete="new-password" maxlength="128"></label></p>';
			echo '<p><button type="button" class="button woocommerce-button" data-ssl-p12>' . esc_html__( 'Take the key and certificate as a .p12 file', 'beltoft-services' ) . '</button> ';
			echo '<span class="description">' . esc_html( sprintf( /* translators: %d: days the customer has to take the key */ __( 'We made the key for you. You can take it once in the next %d days, then we delete it. If you miss it, reissue the certificate for free to get a new key.', 'beltoft-services' ), Keys::REVEAL_DAYS ) ) . '</span></p>';
		} elseif ( 'key' === $model['key'] ) {
			echo '<p><button type="button" class="button woocommerce-button" data-ssl-key>' . esc_html__( 'Take the private key', 'beltoft-services' ) . '</button> ';
			echo '<span class="description">' . esc_html( sprintf( /* translators: %d: days the customer has to take the key */ __( 'We made the key for you. You can take it once in the next %d days, then we delete it. If you miss it, reissue the certificate for free to get a new key.', 'beltoft-services' ), Keys::REVEAL_DAYS ) ) . '</span></p>';
		} elseif ( 'gone' === $model['key'] ) {
			echo '<p class="description">' . esc_html__( 'The private key has been taken or has been deleted. We keep no copy. Reissue the certificate for free to get a new key.', 'beltoft-services' ) . '</p>';
		}
	}

	/**
	 * What the Manage block offers, as plain data. Every key is empty or null when the action is not offered now.
	 *
	 * @param Resource              $r       Resource.
	 * @param array<string, string> $actions Offered actions (Operations::offered()).
	 * @return array<string, mixed>
	 */
	public static function manage_model( Resource $r, array $actions ): array {
		$out = array( 'reissue' => (string) ( $actions['ssl_reissue'] ?? '' ), 'change' => null, 'resend' => (string) ( $actions['ssl_resend_email'] ?? '' ), 'panel' => '' !== (string) $r->get( 'remote_id' ), 'cancel' => null );

		if ( isset( $actions['ssl_change_validation'] ) ) {
			$names   = array_column( SslNames::entries( $r ), 'name' );
			$multi   = count( $names ) > 1;
			$wild    = '*.' === substr( (string) $r->get( 'ssl_name' ), 0, 2 );
			$methods = array();

			foreach ( array( 'dns' => __( 'DNS record I add myself', 'beltoft-services' ), 'file' => __( 'File on my website', 'beltoft-services' ), 'email' => __( 'Email to an approval address', 'beltoft-services' ) ) as $value => $label ) {
				if ( ! ( $wild && 'file' === $value ) && ! ( $multi && 'email' === $value ) ) {
					$methods[ $value ] = $label;
				}
			}

			$approvers = array();

			if ( ! $multi ) {
				foreach ( SslNames::APPROVERS as $prefix ) {
					$approvers[ $prefix ] = $prefix . '@' . (string) $r->get( 'ssl_domain' );
				}
			}

			$out['change'] = array( 'label' => (string) $actions['ssl_change_validation'], 'names' => $names, 'multi' => $multi, 'methods' => $methods, 'approvers' => $approvers );
		}

		if ( isset( $actions['ssl_cancel'] ) ) {
			$days = SslSettings::refund_days_for( $r );
			/* translators: %d: days. */
			$note = (int) $r->get( 'ssl_first_issued_at' ) > 0 ? sprintf( _n( 'You can cancel for a refund until %d day after the certificate was issued.', 'You can cancel for a refund until %d days after the certificate was issued.', $days, 'beltoft-services' ), $days ) : '';

			$out['cancel'] = array( 'label' => (string) $actions['ssl_cancel'], 'text' => trim( __( 'The certificate stops working. This cannot be undone.', 'beltoft-services' ) . ' ' . $note ), 'phrase' => array( 'send' => Operations::CONFIRM_CANCEL, 'shown' => \BeltoftServices\Phrases::shown( Operations::CONFIRM_CANCEL ) ) );
		}

		return $out;
	}

	/**
	 * The actions.
	 *
	 * @param Resource              $r       Resource.
	 * @param array<string, string> $actions Offered actions.
	 */
	private static function actions( Resource $r, array $actions ): void {
		$model = self::manage_model( $r, $actions );

		echo '<h3>' . esc_html__( 'Manage', 'beltoft-services' ) . '</h3>';

		if ( '' !== $model['reissue'] ) {
			echo '<form class="beltoft-services-ssl__form" data-ssl-action="ssl_reissue"><p><label>' . esc_html__( 'Certificate request (CSR), or leave empty and we make a new key for you', 'beltoft-services' ) . '<br><textarea name="csr" rows="4" cols="60" spellcheck="false"></textarea></label></p>';
			echo '<p><button type="submit" class="button woocommerce-button">' . esc_html( $model['reissue'] ) . '</button></p></form>';
		}

		if ( is_array( $model['change'] ) ) {
			$change = $model['change'];
			echo '<form class="beltoft-services-ssl__form" data-ssl-action="ssl_change_validation"><p>';

			if ( $change['multi'] ) {
				echo '<label>' . esc_html__( 'Name', 'beltoft-services' ) . ' <select name="name">';

				foreach ( $change['names'] as $one ) {
					echo '<option value="' . esc_attr( $one ) . '">' . esc_html( $one ) . '</option>';
				}

				echo '</select></label> ';
			}

			echo '<label>' . esc_html__( 'Validation method', 'beltoft-services' ) . ' <select name="method">';

			foreach ( $change['methods'] as $value => $label ) {
				echo '<option value="' . esc_attr( (string) $value ) . '">' . esc_html( $label ) . '</option>';
			}

			echo '</select></label> ';

			if ( ! $change['multi'] ) {
				echo '<label>' . esc_html__( 'Approval address', 'beltoft-services' ) . ' <select name="approver">';

				foreach ( $change['approvers'] as $prefix => $address ) {
					echo '<option value="' . esc_attr( (string) $prefix ) . '">' . esc_html( $address ) . '</option>';
				}

				echo '</select></label> ';
			}

			echo '<button type="submit" class="button woocommerce-button">' . esc_html( $change['label'] ) . '</button></p></form>';
		}

		echo '<p>';

		if ( '' !== $model['resend'] ) {
			echo '<button type="button" class="button woocommerce-button" data-ssl-action="ssl_resend_email">' . esc_html( $model['resend'] ) . '</button> ';
		}

		if ( $model['panel'] ) {
			echo '<button type="button" class="button woocommerce-button" data-ssl-panel>' . esc_html__( 'Open the certificate authority page', 'beltoft-services' ) . '</button> ';
		}

		echo '</p>';

		if ( is_array( $model['cancel'] ) ) {
			$cancel = $model['cancel'];
			$field  = 'beltoft-ssl-cancel-' . $r->id();
			// The same danger block as deleting a server: what happens, the typed word, the red button.
			echo '<details class="bs-danger beltoft-services-ssl-cancel"><summary class="bs-danger__row">' . esc_html( $cancel['label'] ) . '</summary><div class="bs-danger__body">';
			echo '<p>' . esc_html( $cancel['text'] ) . '</p>';
			echo '<p><label for="' . esc_attr( $field ) . '">' . esc_html( sprintf( /* translators: %s: the word to type */ __( 'Type %s to confirm', 'beltoft-services' ), $cancel['phrase']['shown'] ) ) . '</label><input type="text" id="' . esc_attr( $field ) . '" data-ssl-confirm autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="' . esc_attr( $cancel['phrase']['shown'] ) . '" data-phrase-send="' . esc_attr( $cancel['phrase']['send'] ) . '" data-phrase-shown="' . esc_attr( $cancel['phrase']['shown'] ) . '"></p>';
			echo '<p><button type="button" class="button woocommerce-button bs-btn bs-btn--danger-solid" data-ssl-cancel>' . esc_html( $cancel['label'] ) . '</button></p>';
			echo '</div></details>';
		}
	}

	/**
	 * The admin box on the license screen.
	 *
	 * @param Resource $r Resource.
	 */
	public static function admin( Resource $r ): void {
		$details = array_filter(
			array(
				__( 'Name', 'beltoft-services' )               => $r->get( 'ssl_name' ),
				__( 'Profile', 'beltoft-services' )            => Provision::is_smime( $r ) ? 'S/MIME' : '',
				__( 'Names', 'beltoft-services' )              => SslNames::is_multi( $r ) ? implode( ', ', array_column( SslNames::entries( $r ), 'name' ) ) : '',
				__( 'Registrar order', 'beltoft-services' )    => $r->get( 'remote_id' ),
				__( 'Registrar product', 'beltoft-services' )  => ( (array) $r->get( 'plan' ) )['ssl_product'] ?? '',
				__( 'Status', 'beltoft-services' )             => $r->get( 'ssl_status' ),
				__( 'Validation', 'beltoft-services' )         => $r->get( 'ssl_validation' ),
				__( 'Key', 'beltoft-services' )                => $r->get( 'ssl_key_mode' ),
				__( 'Serial', 'beltoft-services' )             => $r->get( 'ssl_serial' ),
				__( 'Valid to', 'beltoft-services' )           => $r->get( 'ssl_valid_to' ),
				__( 'Service ends', 'beltoft-services' )       => $r->get( 'ssl_order_expires' ),
				__( 'Reissue pending', 'beltoft-services' )    => $r->get( 'ssl_reissue_pending' ) ? __( 'yes', 'beltoft-services' ) : '',
				__( 'Cancelled', 'beltoft-services' )          => $r->get( 'ssl_cancelled' ) ? __( 'yes', 'beltoft-services' ) : '',
			)
		);

		$cost = SslCatalog::cost( (int) ( ( (array) $r->get( 'plan' ) )['ssl_product'] ?? 0 ) );

		if ( null !== $cost ) {
			$details[ __( 'Registrar cost per year (EUR)', 'beltoft-services' ) ] = number_format( $cost, 2 );
		}

		foreach ( $details as $label => $value ) {
			printf( '<p><strong>%s:</strong> %s</p>', esc_html( $label ), esc_html( (string) $value ) );
		}

		$subscription = (int) ( $r->license()['subscription_id'] ?? 0 );

		if ( $subscription ) {
			printf( '<p><a href="%s">%s</a></p>', esc_url( (string) get_edit_post_link( $subscription ) ), esc_html__( 'Subscription', 'beltoft-services' ) );
		}
	}
}
