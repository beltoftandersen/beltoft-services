<?php
/**
 * My Account → Databases → New database: choose a plan and go on to checkout.
 *
 * @package BeltoftServices
 */

namespace BeltoftServices\Proxmox\Db;

use BeltoftServices\Billing\TaxNote;
use BeltoftServices\Product;
use BeltoftServices\Proxmox\Backup\Backups;
use BeltoftServices\Proxmox\Db\DbDriver;
use BeltoftServices\Proxmox\Db\DbEngines;
use BeltoftServices\Proxmox\Db\DbNeedsServer;
use BeltoftServices\Proxmox\Vm\Offers;
use BeltoftServices\Proxmox\Db\PostgresEngine;
use BeltoftServices\Proxmox\Backup\BackupField;
use BeltoftServices\Usage\Rates;
use BeltoftServices\Account\PickerCart;
use BeltoftServices\Account\PickerSubmit;
use BeltoftServices\Account\ServiceArea;
use BeltoftServices\Proxmox\Vm\ServerPicker;

defined( 'ABSPATH' ) || exit;

/**
 * The page is the address /my-account/databases/new/ (the Databases endpoint with the value "new"), laid out like the
 * New server page (ServerPicker, same markup and style): the plans of the published managed database products, found
 * by driver. A database has no operating system, app, name or key to choose, so a plan is all there is. A plain form
 * posted to the same address puts the plan in the cart and goes to checkout. A customer without a server with us gets
 * the notice of DbNeedsServer above the plans (it never refuses). Nothing here calls Proxmox: stock is WooCommerce's own stock status.
 */
final class DbPicker {

	use PickerSubmit;

	public const NONCE = 'beltoft-services-db-picker';
	public const FIELD = 'beltoft_services_db_picker_nonce';

	/**
	 * What the page prints after a refused post.
	 *
	 * @var array<string, string>
	 */
	private static $errors = array();

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( __CLASS__, 'submit' ), 5 );
		add_action( 'beltoft_services_account_assets', array( __CLASS__, 'assets' ), 16, 2 );
	}

	/**
	 * The address of the page.
	 */
	public static function url(): string {
		return ServiceArea::get( Databases::class )->url_new();
	}

	/**
	 * Is the request for the New database page?
	 */
	private static function on_page(): bool {
		$area = ServiceArea::get( Databases::class );

		return function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( $area->slug() ) && $area->is_new();
	}

	// -- Plans -------------------------------------------------------------------------------------

	/**
	 * The plans on offer by variation id: the published variations of the published variable products of the
	 * managed database driver.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function plans(): array {
		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => 30,
				'orderby'        => 'menu_order title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
				'meta_key'       => Product::META_DRIVER, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the catalogue of databases is small and bounded.
				'meta_value'     => DbDriver::ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		/**
		 * The products the New database page offers (ids). A site can narrow or reorder them.
		 *
		 * @param int[] $ids Product ids.
		 */
		$filtered = apply_filters( 'beltoft_services_db_picker_products', array_map( 'intval', $ids ) );
		$plans    = array();

		foreach ( is_array( $filtered ) ? $filtered : $ids as $id ) {
			$product = wc_get_product( (int) $id );

			if ( ! $product instanceof \WC_Product_Variable || 'publish' !== $product->get_status() || ! Product::in_picker( $product->get_id() ) ) {
				continue;
			}

			foreach ( $product->get_children() as $child ) {
				$variation = wc_get_product( (int) $child );

				if ( ! $variation instanceof \WC_Product_Variation || 'publish' !== $variation->get_status() ) {
					continue;
				}

				// A pay as you go plan is priced by its monthly figure (its own price is 0), another plan by its price.
				$rates = Rates::for_usage( $variation );
				$price = Rates::is_usage( $variation ) ? Rates::monthly( $variation ) : ( '' === (string) $variation->get_price() ? null : (float) wc_get_price_excluding_tax( $variation ) );

				if ( null === $price ) {
					continue;
				}

				$numbers = Product::plan( $product->get_id(), $variation->get_id() );

				// The extra storage steps and the Daily backups option of a plan are chosen at checkout: each plan is listed once.
				if ( \BeltoftServices\Proxmox\Db\DbDisk::extra( $numbers ) > 0 || (int) ( $numbers['backup_days'] ?? 0 ) > 0 ) {
					continue;
				}

				$plans[ $variation->get_id() ] = array(
					'product_id'   => $product->get_id(),
					'variation_id' => $variation->get_id(),
					'name'         => Offers::label( $product, $variation ),
					'price'        => $price,
					'period'       => Offers::period( $variation ),
					'cores'        => (int) ( $numbers['cores'] ?? 0 ),
					'memory_mb'    => (int) ( $numbers['memory_mb'] ?? 0 ),
					'disk_gb'      => (int) ( $numbers['disk_gb'] ?? 0 ),
					'engine'       => (string) ( $numbers['engine'] ?? '' ),
					'major'        => (int) ( $numbers['major'] ?? 0 ),
					'cluster'      => (string) ( $numbers['cluster'] ?? '' ),
					'backup_days'  => 0, // The listed plan is the one without backups; the option is a sibling variation (`backups_option`).
					'backups_option' => '' !== (string) ( \BeltoftServices\Proxmox\Pve\Clusters::get( (string) ( $numbers['cluster'] ?? '' ) )['backup_storage'] ?? '' ) && null !== Backups::sibling( $variation, true, true ),
					// WooCommerce's own stock status, and a private network for the customer: a database cannot be built without one (a pool, not node capacity).
					'in_stock'     => Offers::in_stock( $variation ) && \BeltoftServices\Proxmox\Network\PrivateNets::available_for( get_current_user_id(), (string) ( $numbers['cluster'] ?? '' ) ),
					'usage'        => $rates, // A sold-out card keeps its price; process() refuses it.
				);
			}
		}

		return $plans;
	}

	// -- The post ----------------------------------------------------------------------------------

	/**
	 * Checks a post and, when it holds, puts the database in the cart.
	 *
	 * @param array<string, mixed> $post Raw post (unslashed): the nonce and the plan (a variation id).
	 * @param int                  $user Customer.
	 * @return array{redirect: string, errors: array<string, string>}
	 */
	public static function process( array $post, int $user ): array {
		self::$errors = array();

		$fail = static function ( string $field, string $message ): array {
			self::$errors[ $field ] = $message;

			return array(
				'redirect' => '',
				'errors'   => self::$errors,
			);
		};

		$refused = PickerCart::guard( $post, $user, self::FIELD, self::NONCE );

		if ( null !== $refused ) {
			return $fail( 'form', $refused );
		}

		$placed       = self::place( $post, $user );
		self::$errors = $placed['errors'];

		return $placed;
	}

	/**
	 * Checks the plan and, when it holds, puts the database in the cart: what a post does after its nonce and rate limit, and what the
	 * order route of the dashboard does. One implementation for both.
	 *
	 * @param array<string, mixed> $post Raw values (unslashed): the plan (a variation id).
	 * @param int                  $user Customer.
	 * @return array{redirect: string, errors: array<string, string>}
	 */
	public static function place( array $post, int $user ): array {
		$fail = static function ( string $field, string $message ): array {
			return array(
				'redirect' => '',
				'errors'   => array( $field => $message ),
			);
		};

		$id   = isset( $post[ ServerPicker::PLAN ] ) && is_scalar( $post[ ServerPicker::PLAN ] ) ? absint( (string) $post[ ServerPicker::PLAN ] ) : 0;
		$plan = self::plans()[ $id ] ?? null;

		if ( null === $plan ) {
			return $fail( 'plan', __( 'Choose a plan.', 'beltoft-services' ) );
		}

		if ( ! \BeltoftServices\Proxmox\Network\PrivateNets::available_for( $user, (string) $plan['cluster'] ) ) {
			return $fail( 'plan', \BeltoftServices\Proxmox\Network\PrivateNets::unavailable_message() );
		}

		if ( ! $plan['in_stock'] ) {
			return $fail( 'plan', __( 'That plan is out of stock. Choose another plan.', 'beltoft-services' ) );
		}

		$added = self::add_to_cart( $plan );

		if ( null !== $added ) {
			return $fail( 'form', $added );
		}

		return array(
			'redirect' => wc_get_checkout_url(),
			'errors'   => array(),
		);
	}

	/**
	 * Replaces an earlier try's database in the cart with this one, through WooCommerce's add-to-cart so the shop's rules apply.
	 *
	 * @param array<string, mixed> $plan The plan.
	 * @return string|null The refusal text, or null when the cart holds the database.
	 */
	public static function add_to_cart( array $plan ): ?string {
		$cart      = function_exists( 'WC' ) ? WC()->cart : null;
		$variation = wc_get_product( (int) $plan['variation_id'] );

		if ( ! $cart || ! $variation instanceof \WC_Product_Variation ) {
			return __( 'The database could not be added. Please try again.', 'beltoft-services' );
		}

		// A payment for a subscription that exists is never touched or mixed with a new database.
		$old = PickerCart::old_lines(
			$cart,
			static function ( array $item ): bool {
				$driver = Product::driver_for( (int) ( $item['product_id'] ?? 0 ) );

				return $driver && DbDriver::ID === $driver->id();
			}
		);

		if ( null === $old ) {
			return PickerCart::payment_in_cart();
		}

		wc_clear_notices();

		$key = $cart->add_to_cart( (int) $plan['product_id'], 1, $variation->get_id(), BackupField::attributes( $variation ) );

		if ( false !== $key ) {
			// The same plan is "already in the cart" and returns its line: that one stays.
			foreach ( $old as $old_key ) {
				if ( (string) $key !== $old_key ) {
					$cart->remove_cart_item( $old_key );
				}
			}

			$cart->calculate_totals();

			return null;
		}

		$refusal = PickerCart::shop_refusal();

		return '' !== $refusal ? $refusal : __( 'The database could not be added. Please try again.', 'beltoft-services' );
	}

	// -- Assets ------------------------------------------------------------------------------------

	/**
	 * The page's style and script (those of the New server page, which this page's markup shares). Nothing loads elsewhere.
	 *
	 * @param mixed $parent   Handle of the generic account script.
	 * @param mixed $endpoint The endpoint being shown.
	 */
	public static function assets( $parent = null, $endpoint = null ): void {
		if ( ! is_string( $parent ) || ( is_string( $endpoint ) && ServiceArea::get( Databases::class )->slug() !== $endpoint ) || ! self::on_page() || ! is_user_logged_in() ) {
			return;
		}

		// The engine tiles are the tiles of the server picker (tiles.css), so those load first.
		\BeltoftServices\Proxmox\Vm\Tiles::enqueue();
		wp_enqueue_style( ServerPicker::HANDLE, plugins_url( 'assets/picker.css', BELTOFT_SERVICES_FILE ), array( \BeltoftServices\Proxmox\Vm\Tiles::HANDLE ), \BeltoftServices\Assets::version( 'assets/picker.css' ) );
		wp_enqueue_script( ServerPicker::HANDLE, plugins_url( 'assets/picker.js', BELTOFT_SERVICES_FILE ), array( \BeltoftServices\Proxmox\Vm\Tiles::HANDLE, 'beltoft-services-status' ), \BeltoftServices\Assets::version( 'assets/picker.js' ), true );
	}

	// -- The page ----------------------------------------------------------------------------------

	/**
	 * Does the customer lack a server with us on a cluster the plans are on (so the notice is shown)?
	 *
	 * @param array<int, array<string, mixed>> $plans Plans.
	 * @param int                              $user  Customer (0 when logged out).
	 */
	public static function needs_notice( array $plans, int $user ): bool {
		$clusters = array_values( array_unique( array_map( static fn( $plan ): string => (string) $plan['cluster'], $plans ) ) );

		return DbNeedsServer::refused( $user, $clusters );
	}

	/**
	 * Prints the page.
	 */
	public static function render(): void {
		$plans   = self::plans();
		$engines = self::engines( $plans );
		$asked   = self::asked_engine( $engines );
		$pool    = '' === $asked ? $plans : array_filter( $plans, static fn( $plan ) => self::engine_id( $plan ) === $asked );

		// ?engine= chooses the engine and with it the starting plan; without it the starting plan chooses the engine.
		$selected = self::selected( $pool );
		$engine   = '' !== $asked ? $asked : ( isset( $plans[ $selected ] ) ? self::engine_id( $plans[ $selected ] ) : (string) array_key_first( $engines ) );

		echo '<div class="beltoft-services-picker">';
		echo '<p class="beltoft-services-server__back"><a href="' . esc_url( ServiceArea::get( Databases::class )->url_list() ) . '">&lsaquo; ' . esc_html( ServiceArea::get( Databases::class )->all_label() ) . '</a></p>';
		echo '<h2 class="beltoft-services-picker__title">' . esc_html__( 'New database', 'beltoft-services' ) . '</h2>';

		if ( array() === $plans ) {
			echo '<p class="beltoft-services-notice" role="status">' . esc_html__( 'No database can be ordered right now.', 'beltoft-services' ) . '</p></div>';

			return;
		}

		echo '<p class="beltoft-services-picker__intro">' . esc_html__( 'Choose a plan. You pay on the next page.', 'beltoft-services' ) . '</p>';

		$unavailable = ! \BeltoftServices\Proxmox\Network\PrivateNets::available_for( get_current_user_id() );

		if ( $unavailable ) {
			echo '<p class="beltoft-services-notice" role="status">' . esc_html( \BeltoftServices\Proxmox\Network\PrivateNets::unavailable_message() ) . '</p>';
		}

		// The private network notice, for the engines whose plans need it (one engine: one notice, as before).
		foreach ( $engines as $id => $one ) {
			$mine = array_filter( $plans, static fn( $plan ) => self::engine_id( $plan ) === $id );

			if ( self::needs_notice( $mine, get_current_user_id() ) ) {
				echo '<p class="beltoft-services-notice" role="status" data-picker-notice="' . esc_attr( $id ) . '"' . ( $id === $engine ? '' : ' hidden' ) . '>' . wp_kses( DbNeedsServer::message( true ), array( 'a' => array( 'href' => array() ) ) ) . '</p>';
			}
		}

		self::error( 'form' );

		echo '<form class="beltoft-services-picker__form" method="post" action="' . esc_url( self::url() ) . '">';
		wp_nonce_field( self::NONCE, self::FIELD );

		if ( count( $engines ) > 1 ) {
			// Without script the engine row cannot filter: every plan stays visible and choosable.
			echo '<noscript><style>.beltoft-services-picker .beltoft-services-plan[hidden]{display:block !important}</style></noscript>';
			self::engine_tiles( $engines, $engine );
		}

		$available = array_filter( $plans, static fn( $plan ) => ! empty( $plan['in_stock'] ) && self::engine_id( $plan ) === $engine );

		echo '<fieldset class="beltoft-services-picker__plans"><legend class="beltoft-services-picker__legend">' . esc_html__( 'Plan', 'beltoft-services' ) . '</legend>';

		if ( array() === $available ) {
			echo '<p class="beltoft-services-picker__soldout">' . esc_html__( 'Every plan is out of stock right now. Please check back soon.', 'beltoft-services' ) . '</p>';
		}

		echo '<div class="beltoft-services-picker__grid">';

		foreach ( $plans as $plan ) {
			self::card( $plan, (int) $plan['variation_id'] === $selected, self::engine_id( $plan ) !== $engine );
		}

		echo '</div>';
		self::error( 'plan' );
		echo '</fieldset>';

		echo '<div class="beltoft-services-picker__go">';
		echo '<p class="beltoft-services-picker__summary" data-picker-summary aria-live="polite">' . esc_html( isset( $plans[ $selected ] ) ? self::summary( $plans[ $selected ] ) : '' ) . '</p>';
		echo '<button type="submit" class="beltoft-services-picker__button" data-picker-submit' . ( $unavailable ? ' data-picker-blocked aria-describedby="beltoft-services-picker-blocked"' : '' ) . ( isset( $plans[ $selected ] ) && ! $unavailable ? '' : ' disabled' ) . '>' . esc_html__( 'Continue to checkout', 'beltoft-services' ) . '</button>';

		if ( $unavailable ) {
			echo '<p class="beltoft-services-picker__blocked" id="beltoft-services-picker-blocked">' . esc_html__( 'Continue is unavailable until new databases can be ordered.', 'beltoft-services' ) . '</p>';
		}
		echo '</div></form></div>';
	}

	/**
	 * The engine row: one tile per engine with a plan on offer, the tiles of the system choice of the server picker.
	 * The tiles only show the plans of the engine (picker.js); the posted plan alone decides what is bought.
	 *
	 * @param array<string, array<string, string>> $engines Engines on offer.
	 * @param string                               $chosen  The engine that starts chosen.
	 */
	private static function engine_tiles( array $engines, string $chosen ): void {
		echo '<fieldset class="beltoft-services-tiles beltoft-services-tiles--engine" data-picker-engines>';
		echo '<legend class="beltoft-services-tiles__legend">' . esc_html__( 'Database', 'beltoft-services' ) . '</legend>';
		echo '<div class="beltoft-services-tiles__grid">';

		foreach ( $engines as $id => $engine ) {
			echo '<label class="beltoft-services-tile">';
			echo '<input class="beltoft-services-tile__input" type="radio" name="beltoft_services_db_engine" value="' . esc_attr( (string) $id ) . '"';
			checked( (string) $id === $chosen, true );
			echo '>';
			echo '<span class="beltoft-services-tile__face">';
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG read and checked by Tiles::svg() from the plugin's own files.
			echo '<span class="beltoft-services-tile__logo">' . \BeltoftServices\Proxmox\Vm\Tiles::engine_logo( (string) $id ) . '</span>';
			echo '<span class="beltoft-services-tile__name">' . esc_html( $engine['name'] ) . '</span>';

			if ( '' !== $engine['line'] ) {
				echo '<span class="beltoft-services-tile__line">' . esc_html( $engine['line'] ) . '</span>';
			}

			echo '</span></label>';
		}

		echo '</div></fieldset>';
	}

	/**
	 * The plan that starts selected: ?plan= when it can be bought, else the first that can be; 0 when none can.
	 *
	 * @param array<int, array<string, mixed>> $plans Plans.
	 */
	private static function selected( array $plans ): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a starting choice that only selects among the offered plans.
		$asked = isset( $_GET['plan'] ) ? absint( wp_unslash( $_GET['plan'] ) ) : 0;

		if ( $asked > 0 && ! empty( $plans[ $asked ]['in_stock'] ) ) {
			return $asked;
		}

		foreach ( $plans as $id => $plan ) {
			if ( ! empty( $plan['in_stock'] ) ) {
				return (int) $id;
			}
		}

		return 0;
	}

	/**
	 * "PostgreSQL 18", or "PostgreSQL" when the plan names no major; "SQL Server 2025 Express", "Valkey" for those engines.
	 *
	 * @param array<string, mixed> $plan Plan.
	 */
	private static function engine( array $plan ): string {
		$engine = DbEngines::for_plan( '' === (string) $plan['engine'] ? array() : array( 'engine' => $plan['engine'] ) );

		return ( $engine ?? new PostgresEngine() )->label( $plan );
	}

	/**
	 * The engine id of a plan ("postgres", "valkey", "mssql"); a plan without one, or with one that does not exist, is PostgreSQL.
	 *
	 * @param array<string, mixed> $plan Plan.
	 */
	public static function engine_id( array $plan ): string {
		$engine = DbEngines::for_plan( '' === (string) $plan['engine'] ? array() : array( 'engine' => $plan['engine'] ) );

		return ( $engine ?? new PostgresEngine() )->id();
	}

	/**
	 * The engines the plans on offer belong to, in registry order (DbEngines::ids(), others after, in plan order): id => name and one line. An engine
	 * appears as soon as one purchasable plan of it is offered, so a new engine needs no change here.
	 *
	 * @param array<int, array<string, mixed>> $plans Plans.
	 * @return array<string, array{id: string, name: string, line: string}>
	 */
	public static function engines( array $plans ): array {
		$out = array();

		foreach ( $plans as $plan ) {
			$id = self::engine_id( $plan );

			if ( isset( $out[ $id ] ) ) {
				continue;
			}

			$out[ $id ] = array(
				'id'   => $id,
				'name' => DbEngines::name( $id ),
				'line' => DbEngines::description( $id ),
			);
		}

		$order = array_flip( DbEngines::ids() );
		$rank  = array_flip( array_keys( $out ) );
		uksort(
			$out,
			static fn( $a, $b ) => ( $order[ $a ] ?? PHP_INT_MAX ) <=> ( $order[ $b ] ?? PHP_INT_MAX ) ?: $rank[ $a ] <=> $rank[ $b ]
		);

		return $out;
	}

	/**
	 * The engine ?engine= asks for when it is offered, else ''.
	 *
	 * @param array<string, array<string, string>> $engines Engines on offer.
	 */
	private static function asked_engine( array $engines ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a starting choice that only selects among the offered engines.
		$asked = isset( $_GET['engine'] ) && is_string( $_GET['engine'] ) ? sanitize_key( wp_unslash( $_GET['engine'] ) ) : '';

		return isset( $engines[ $asked ] ) ? $asked : '';
	}

	/**
	 * One line for the chosen plan: "Starter: €25.00 per month excluding VAT".
	 *
	 * @param array<string, mixed> $plan  Plan.
	 */
	public static function summary( array $plan ): string {
		if ( ! empty( $plan['usage'] ) ) {
			/* translators: 1: plan name, 2: price such as "€0.0226 per hour, max €16.50 per month excluding VAT" */
			return sprintf( __( '%1$s, pay as you go: %2$s', 'beltoft-services' ), (string) $plan['name'], Rates::terms( (float) $plan['usage']['hourly'], (float) $plan['usage']['cap'], ServerPicker::tax_of( $plan ) ) );
		}

		$tax   = ServerPicker::tax_of( $plan );
		$money = TaxNote::text( (float) $plan['price'], null, $tax, '', false );

		if ( '' === (string) $plan['period'] ) {
			/* translators: 1: plan name, 2: price such as €25.00 */
			return sprintf( TaxNote::pick( $tax, __( '%1$s: %2$s excluding VAT', 'beltoft-services' ), __( '%1$s: %2$s including VAT', 'beltoft-services' ), __( '%1$s: %2$s', 'beltoft-services' ) ), (string) $plan['name'], $money );
		}

		/* translators: 1: plan name, 2: price such as €25.00, 3: period such as month */
		return sprintf( TaxNote::pick( $tax, __( '%1$s: %2$s per %3$s excluding VAT', 'beltoft-services' ), __( '%1$s: %2$s per %3$s including VAT', 'beltoft-services' ), __( '%1$s: %2$s per %3$s', 'beltoft-services' ) ), (string) $plan['name'], $money, (string) $plan['period'] );
	}

	/**
	 * One plan card, the markup of the server plan cards: a radio, the name, the price and the numbers.
	 *
	 * @param array<string, mixed> $plan     Plan.
	 * @param bool                 $selected Checked.
	 * @param bool                 $hidden   Of another engine than the one chosen (picker.js shows it with its engine).
	 */
	private static function card( array $plan, bool $selected, bool $hidden = false ): void {
		$stock = ! empty( $plan['in_stock'] );
		$tax   = ServerPicker::tax_of( $plan );
		$attrs = array(
			'data-cores'       => (string) $plan['cores'],
			'data-memory'      => (string) $plan['memory_mb'],
			'data-disk'        => (string) $plan['disk_gb'],
			'data-summary'     => self::summary( $plan ),
			'data-has-backups' => '0',
			'data-engine'      => self::engine_id( $plan ),
		);

		if ( ! empty( $plan['usage'] ) ) {
			$attrs += array(
				'data-card-cap'    => Rates::cap_money( (float) $plan['usage']['cap'], $tax ),
				'data-card-hourly' => Rates::per_hour( (float) $plan['usage']['hourly'], $tax ),
			);
		}

		echo '<label class="beltoft-services-plan' . ( $stock ? '' : ' is-disabled' ) . '"' . ( $hidden ? ' hidden' : '' ) . '>';
		echo '<input class="beltoft-services-plan__input" type="radio" name="' . esc_attr( ServerPicker::PLAN ) . '" value="' . esc_attr( (string) $plan['variation_id'] ) . '"';
		checked( $selected, true );
		disabled( ! $stock, true );

		foreach ( $attrs as $name => $value ) {
			echo ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
		}

		echo '>';
		echo '<span class="beltoft-services-plan__face">';
		echo '<span class="beltoft-services-plan__name">' . esc_html( (string) $plan['name'] ) . '</span>';

		if ( ! empty( $plan['usage'] ) ) {
			echo ServerPicker::payg_spans( (float) $plan['usage']['cap'], (float) $plan['usage']['hourly'], $tax, 'db-picker-payg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		} else {
			echo ServerPicker::price_span( (float) $plan['price'], (string) $plan['period'], $tax, 'db-picker' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		}

		echo '<span class="beltoft-services-plan__specs">';

		foreach ( self::specs( $plan ) as $spec ) {
			echo '<span>' . esc_html( $spec ) . '</span>';
		}

		echo '</span>';

		if ( ! $stock ) {
			echo '<span class="beltoft-services-plan__stock">' . esc_html__( 'Out of stock', 'beltoft-services' ) . '</span>';
		}

		echo '</span></label>';
	}

	/**
	 * The lines of a plan card: the engine, the numbers and, when the plan has one, the backups option.
	 *
	 * @param array<string, mixed> $plan Plan.
	 * @return array<int, string>
	 */
	public static function specs( array $plan ): array {
		/* translators: %d: number of virtual CPU cores */
		$specs = array( self::engine( $plan ), sprintf( _n( '%d vCPU', '%d vCPU', (int) $plan['cores'], 'beltoft-services' ), (int) $plan['cores'] ), ServerPicker::memory( (int) $plan['memory_mb'] ) );
		/* translators: %d: data disk size in gigabytes */
		$specs[] = sprintf( __( '%d GB data disk', 'beltoft-services' ), (int) $plan['disk_gb'] );

		if ( ! empty( $plan['backups_option'] ) ) {
			$specs[] = __( 'Daily backups as an option', 'beltoft-services' );
		}

		return $specs;
	}

	/**
	 * What a plan card says, as plain text, for a page that draws the card itself (the dashboard): the same builders as the card and the
	 * summary line use. hourly is only for pay as you go.
	 *
	 * @param array<string, mixed> $plan Plan.
	 * @return array{price: string, hourly: string, summary: string}
	 */
	public static function card_texts( array $plan ): array {
		$tax = ServerPicker::tax_of( $plan );

		if ( ! empty( $plan['usage'] ) ) {
			$lines = ServerPicker::payg_lines( (float) $plan['usage']['cap'], (float) $plan['usage']['hourly'], $tax );

			return array(
				'price'   => $lines['cap'] . ' ' . $lines['words'],
				'hourly'  => $lines['hourly'],
				'summary' => self::summary( $plan ),
			);
		}

		return array(
			'price'   => ServerPicker::price_text( (float) $plan['price'], (string) $plan['period'], $tax ),
			'hourly'  => '',
			'summary' => self::summary( $plan ),
		);
	}

	/**
	 * Prints a message at a field.
	 *
	 * @param string $field Field.
	 */
	private static function error( string $field ): void {
		if ( isset( self::$errors[ $field ] ) ) {
			echo '<p class="beltoft-services-picker__error" role="alert" data-picker-error="' . esc_attr( $field ) . '">' . esc_html( self::$errors[ $field ] ) . '</p>';
		}
	}
}
