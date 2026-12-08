<?php
/**
 * The Apps area in the v2 dashboard: the list of apps and one page per app.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Http;

use BeltoftServices\Account\ServiceArea;
use BeltoftServices\Account\V2\AreaView;
use BeltoftServices\Api\Routes;
use BeltoftServices\Drivers\Registry;
use BeltoftServices\Resource;

defined( 'ABSPATH' ) || exit;

/**
 * What the classic area lists (apps that run over the HTTP driver, such as an OdooWoo app): AccountApps::row() for the list and
 * HttpDriver::account_fact() and the counted service's model (through the filter beltoft_services_v2_app_extra) for the page. The Open
 * button is live: whether the app can be opened follows its state. It leads to the app's own page when another plugin gives one (the
 * filter beltoft_services_v2_app_route for a page inside the dashboard, else the classic filter beltoft_services_account_app_url), else it
 * is the open route, which makes the five-minute sign-in token when it is clicked; the page adds the REST nonce when it draws the link.
 */
final class V2Views extends AreaView {

	/** The first part of every address of the area. */
	public const SEGMENT = 'apps';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		( new self() )->hook();
	}

	/** @inheritDoc */
	protected function area(): ServiceArea {
		return ServiceArea::get( AccountApps::class );
	}

	/** @inheritDoc */
	protected function segment(): string {
		return self::SEGMENT;
	}

	/** @inheritDoc */
	protected function order(): int {
		return 110;
	}

	/** @inheritDoc */
	protected function icon(): string {
		return 'M4 5h16v14H4zM4 9h16M7 7h.01M10 7h.01';
	}

	/** @inheritDoc */
	protected function overview_key(): string {
		return 'apps';
	}

	/** @inheritDoc */
	protected function owns( Resource $r ): bool {
		return Registry::get( (string) $r->get( 'driver' ) ) instanceof HttpDriver;
	}

	/** @inheritDoc */
	protected function scripts(): array {
		return array( 'assets/v2/apps-logic.js', 'assets/v2/apps.js' );
	}

	/** @inheritDoc */
	protected function list_words(): array {
		return array(
			'apps'         => __( 'Apps', 'beltoft-services' ),
			'apps_back'    => __( 'All apps', 'beltoft-services' ),
			'apps_none'    => __( 'You have no apps yet.', 'beltoft-services' ),
			'apps_name'    => __( 'App', 'beltoft-services' ),
			'apps_usage'   => __( 'Usage', 'beltoft-services' ),
		);
	}

	/** @inheritDoc */
	protected function words(): array {
		return V2Words::words();
	}

	/** @inheritDoc */
	protected function row_live( array $full, Resource $r ): array {
		return parent::row_live( $full, $r ) + array( 'open' => $this->open( $r, (array) $full['action'] ) );
	}

	/**
	 * The Open button of an app, or null: the classic row's own decision (an app inside the dashboard or My Account, or the open route),
	 * as data. The REST nonce of the open route is added by the page.
	 *
	 * @param Resource             $r      Resource.
	 * @param array<string, mixed> $action The classic row's action (label, url, internal), empty for none.
	 * @return array{label: string, url: string, route: string, internal: bool}|null
	 */
	private function open( Resource $r, array $action ): ?array {
		if ( array() === $action ) {
			return null;
		}

		/**
		 * The address of an app's page inside the v2 dashboard (the route below its base, for example `odoowoo`), for a plugin that draws the
		 * app there. When it gives one, the Open button leads to it without leaving the dashboard.
		 *
		 * @param string               $route    Route, '' for none.
		 * @param Resource             $resource The app's resource.
		 * @param array<string, mixed> $license  License row.
		 */
		$route    = (string) apply_filters( 'beltoft_services_v2_app_route', '', $r, $r->license() );
		$internal = ! empty( $action['internal'] );

		return array(
			'label'    => (string) $action['label'],
			// The open route's address carries the visitor's nonce when the classic row is built; the page adds its own, so the address stays bare.
			'url'      => $internal ? (string) $action['url'] : rest_url( Routes::NAMESPACE . '/resources/' . $r->id() . '/open' ),
			'route'    => $internal ? $route : '',
			'internal' => $internal,
		);
	}

	/** @inheritDoc */
	protected function page( Resource $r ): array {
		unset( $r );

		return array();
	}

	/** @inheritDoc */
	protected function page_live( Resource $r ): array {
		$driver = Registry::get( (string) $r->get( 'driver' ) );
		$fact   = $driver instanceof HttpDriver ? $driver->account_fact( $r ) : null;
		$full   = $this->area()->row( \BeltoftLicenses\Account\View::license( $r->license() ), $r );

		/**
		 * The extra rows of an app's page for a feature that adds its own (the counted service's intro and billed orders): array with `rows`
		 * (label and value) and `orders` (number, date, odoo, state), or null for none. Plain text only.
		 *
		 * @param array<string, mixed>|null $extra    Extra so far.
		 * @param Resource                  $resource The app's resource.
		 */
		$extra = apply_filters( 'beltoft_services_v2_app_extra', null, $r );

		return array(
			'head'  => $this->head( $r ),
			'fact'  => $fact ? array( 'label' => $fact['label'], 'value' => $fact['value'] ) : null,
			'extra' => is_array( $extra ) ? $extra : null,
			'open'  => $this->open( $r, (array) $full['action'] ),
		);
	}
}
