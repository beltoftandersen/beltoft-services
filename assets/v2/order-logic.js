/* The decisions of the New server page of the v2 dashboard that need no page: which plan the page starts on, what an address pre-fills,
 * which apps a plan is too small for, which text a plan card and the summary show, and what the order sends. server-new.js draws; this file
 * decides. No DOM, no network, no money arithmetic (every price is text the server sent): the node check tests/js/v2-logic-check.js runs it
 * as it is.
 */
( function ( root ) {
	'use strict';

	/* The plan the page starts on: the one the address names when it is one that can be bought, else the first that can be; 0 for none. */
	function startPlan( data, asked ) {
		var found = null;
		var id = parseInt( asked, 10 ) || 0;

		( data.plans || [] ).forEach( function ( plan ) {
			if ( plan.id === id && plan.stock ) {
				found = plan;
			}
		} );

		return found ? found.id : data.first || 0;
	}

	/* The names and values of a query string ("?plan=12&..."): only text. */
	function parse( search ) {
		var params = {};

		String( search || '' )
			.replace( /^\?/, '' )
			.split( '&' )
			.forEach( function ( pair ) {
				var at = pair.indexOf( '=' );
				var key;
				var value;

				if ( at < 1 ) {
					return;
				}

				try {
					key = decodeURIComponent( pair.slice( 0, at ).replace( /\+/g, ' ' ) );
					value = decodeURIComponent( pair.slice( at + 1 ).replace( /\+/g, ' ' ) );
				} catch ( e ) {
					return;
				}

				params[ key ] = value;
			} );

		return params;
	}

	/* What the address pre-fills: the choices it names (data.query: choice => the name in the address). Only text is taken; the server decides
	 * what is valid when the order is sent. search: the query string ("?plan=12&..."). */
	function prefill( data, search ) {
		var params = parse( search );
		var out = { plan: 0, backups: false, os: '', app: '', version: '', name: '', ssh_key: '' };
		var query = data.query || {};

		Object.keys( out ).forEach( function ( choice ) {
			var value = params[ query[ choice ] ];

			if ( undefined === value ) {
				return;
			}

			out[ choice ] = 'backups' === choice ? '' !== value.trim() : 'plan' === choice ? parseInt( value, 10 ) || 0 : value.trim();
		} );

		out.plan = startPlan( data, out.plan );

		return out;
	}

	/* Does a plan have what an app needs (the picker's rule: cores, memory and disk, each at least the app's minimum)? */
	function fits( min, plan ) {
		return plan.cores >= ( min.cores || 0 ) && plan.memory_mb >= ( min.memory_mb || 0 ) && plan.disk_gb >= ( min.disk_gb || 0 );
	}

	/* The app tiles for a plan: one the plan is too small for is off and says why; the app the customer had chosen stays chosen when it fits,
	 * else "No app" is. chosen: the app id (or ''); version: the version an address asked for (it is taken when the app lists it).
	 * Returns a copy of the choice with items marked. */
	function appView( apps, plan, chosen, version ) {
		var items = apps.items.map( function ( item ) {
			var off = ! item.none && ! fits( item.min || {}, plan );
			var asked =
				item.app === chosen &&
				version &&
				( item.versions || [] ).some( function ( v ) {
					return v.value === version;
				} );

			return Object.assign( {}, item, { disabled: off, why: off ? item.why : '', checked: false }, asked ? { value: version } : {} );
		} );
		var on = items.filter( function ( item ) {
			return ! item.none && ! item.disabled && item.app === chosen && '' !== chosen;
		} )[ 0 ];

		(
			on ||
			items.filter( function ( item ) {
				return item.none;
			} )[ 0 ]
		).checked = true;

		return Object.assign( {}, apps, { items: items } );
	}

	/* Which tiles are off for a plan, as one string: the app choice is drawn anew only when this changes. */
	function signature( apps, plan ) {
		return ( apps ? apps.items : [] )
			.map( function ( item ) {
				return ! item.none && ! fits( item.min || {}, plan ) ? '1' : '0';
			} )
			.join( '' );
	}

	/* The system a set offers for a wanted one: the wanted when the set lists it, else the set's default (0 for none). */
	function osFor( system, wanted ) {
		var listed = ( system && system.options ? system.options : [] ).some( function ( option ) {
			return String( option.id ) === String( wanted );
		} );

		return system ? ( listed ? parseInt( wanted, 10 ) : system.default ) : 0;
	}

	/* A system tile was chosen while an app is chosen (the classic page's fit() before drop()): wanted is the families the app runs on,
	 * options the systems ([{ id, family }]), versions the tile's versions ([{ value }]), current the version the tile holds. Returns
	 * { take, drop }: take is another version of the same tile the app runs on (the tile is set to it and the app is kept), else drop is
	 * true when the app does not run on the tile (no app is chosen and the page says why). An app without families runs on all. */
	function fitSystem( wanted, options, versions, current ) {
		var family = {};
		var take = '';

		( options || [] ).forEach( function ( o ) {
			family[ String( o.id ) ] = o.family || '';
		} );

		if ( ! ( wanted || [] ).length || wanted.indexOf( family[ String( current ) ] || '' ) >= 0 ) {
			return { take: '', drop: false };
		}

		( versions || [] ).forEach( function ( v ) {
			if ( ! take && wanted.indexOf( family[ String( v.value ) ] || '' ) >= 0 ) {
				take = String( v.value );
			}
		} );

		return { take: take, drop: '' === take };
	}

	/* The texts a plan card and the summary show: the plan's own, for the plan without or with backups (pay as you go changes its lines). */
	function texts( plan, backups ) {
		var on = !! backups && plan.backups;
		var t = plan.texts;

		return {
			price: on ? t.price_backups : t.price,
			hourly: on ? t.hourly_backups : t.hourly,
			summary: on ? t.summary_backups : t.summary
		};
	}

	/* The lines under a plan's name on its card: the site's note, the numbers, the price and, for pay as you go, the hourly rate. */
	function cardLines( plan, backups ) {
		var show = texts( plan, backups );

		return [ plan.note, plan.specs.join( ', ' ), show.price, show.hourly ].filter( Boolean );
	}

	/* The app part of the order from the app choice's own answer (id: the app, args: what the choice returns). The domain mode is the classic
	 * form's value: '' none, '1' a domain on our name servers, 'own' the customer's own. */
	function appBody( id, args ) {
		var mode = args && args.app_domain_mode ? args.app_domain_mode : 'none';
		var out = { app: '', version: '', tier: '', domain: '', zone: '', sub: '', own: '' };

		if ( ! id ) {
			return out;
		}

		out.app = id;
		out.version = args.app_version && 'none' !== args.app_version ? args.app_version : '';
		out.tier = args.app_tier || '';

		if ( 'change' === mode ) {
			out.domain = '1';
			out.zone = args.app_zone || '';
			out.sub = args.app_sub || '';
		} else if ( 'own' === mode ) {
			out.domain = 'own';
			out.own = args.app_own || '';
		}

		return out;
	}

	/* What the order route is sent. s: { plan, backups, os, name, ssh_key }, app: appBody(). */
	function orderBody( s, app ) {
		return Object.assign(
			{
				plan: String( s.plan || '' ),
				backups: !! s.backups,
				os: s.os ? String( s.os ) : '',
				name: s.name || '',
				ssh_key: s.ssh_key || ''
			},
			app
		);
	}

	/* The fields of a refusal in the order they stand on the page; the first has the focus. */
	var ORDER = [ 'plan', 'backups', 'os', 'app', 'name', 'ssh_key', 'form' ];

	/* A refusal of an add-on choice comes under "options.<id>" (the order route's name for it). */
	function isOption( field ) {
		return 'string' === typeof field && 0 === field.indexOf( 'options.' ) && field.length > 8;
	}

	/* The first field with a refusal: the fields of the page in order, then the add-ons (they stand under the name and key), then the form. */
	function firstError( errors ) {
		var found = '';
		var optionFields = Object.keys( errors || {} ).filter( function ( field ) {
			return isOption( field ) && errors[ field ];
		} );
		var order = ORDER.slice( 0, ORDER.indexOf( 'form' ) ).concat( optionFields, [ 'form' ] );

		order.forEach( function ( field ) {
			if ( ! found && errors && errors[ field ] ) {
				found = field;
			}
		} );

		return found;
	}

	/* What the order route is sent for the add-ons: one value for each choice the plan offers, a tick as 1 or 0, a select as its value. The
	 * server puts the lines in the cart; nothing is priced here. options: the plan's choices as the server sent them, values: { id: value }. */
	function optionsBody( options, values ) {
		var out = {};

		( options || [] ).forEach( function ( option ) {
			var value = values ? values[ option.id ] : undefined;

			out[ option.id ] = 'check' === option.type ? ( value ? '1' : '0' ) : undefined === value || null === value ? '' : String( value );
		} );

		return out;
	}

	/* The words of a choice for what is chosen now: an option may carry labels by the value of another choice ( labels: { storage: { 50: text } } ),
	 * built by the server with the functions the cart uses (the price of backups depends on the storage step). No such text: its own label. */
	function optionLabel( option, values ) {
		var by = option.labels || {};
		var found = option.label;

		Object.keys( by ).forEach( function ( other ) {
			var value = values ? values[ other ] : undefined;

			if ( undefined !== value && null !== value && 'string' === typeof by[ other ][ String( value ) ] ) {
				found = by[ other ][ String( value ) ];
			}
		} );

		return found;
	}

	/* Can a value chosen for a select before still be chosen: the plan's choice of that id offers it and it is not greyed out. */
	function canKeep( option, value ) {
		return ( option.choices || [] ).some( function ( choice ) {
			return choice.value === value && ! choice.disabled;
		} );
	}

	/* The refusals an add-on form shows: the ones under "options.<id>", by the id of the choice. */
	function optionErrors( errors ) {
		var out = {};

		Object.keys( errors || {} ).forEach( function ( field ) {
			if ( isOption( field ) && errors[ field ] ) {
				out[ field.slice( 8 ) ] = errors[ field ];
			}
		} );

		return out;
	}

	/* The refusals of a reply by field: the order route's own for a 422 (and a 429, which says so in "form"), else one for the form whose words
	 * the status decides. words: { expired, tooMany, refused, failed }. */
	function refusals( reply, words ) {
		var errors = reply.data && reply.data.errors && 'object' === typeof reply.data.errors ? reply.data.errors : null;
		var out = {};

		if ( errors && ( 422 === reply.status || 429 === reply.status ) ) {
			Object.keys( errors ).forEach( function ( field ) {
				if ( 'string' === typeof errors[ field ] && errors[ field ] ) {
					out[ ORDER.indexOf( field ) >= 0 || isOption( field ) ? field : 'form' ] = errors[ field ];
				}
			} );

			if ( Object.keys( out ).length ) {
				return out;
			}
		}

		out.form =
			reply.expired || 401 === reply.status
				? words.expired
				: 429 === reply.status
				? words.tooMany
				: 403 === reply.status
				? words.refused
				: words.failed;

		return out;
	}

	/* The New database page starts on an engine and a plan. ?engine= chooses the engine and with it the starting plan; without it the starting
	 * plan (?plan=, when it can be bought, else the first that can be) chooses the engine, as the classic page does. A plan is 0 when
	 * nothing of the engine can be bought. */
	function dbStart( data, search ) {
		var params = parse( search );
		var query = data.query || {};
		var plans = data.plans || [];
		var engines = data.engines || [];
		var asked = String( params[ query.engine ] || '' ).trim();
		var id = parseInt( params[ query.plan ], 10 ) || 0;
		var engine = engines.some( function ( e ) {
			return e.id === asked;
		} )
			? asked
			: '';
		var pool = plans.filter( function ( p ) {
			return ! engine || p.engine === engine;
		} );
		var plan =
			pool.filter( function ( p ) {
				return p.stock && p.id === id;
			} )[ 0 ] ||
			pool.filter( function ( p ) {
				return p.stock;
			} )[ 0 ];

		if ( ! engine ) {
			engine = plan ? plan.engine : engines.length ? engines[ 0 ].id : '';
		}

		return { engine: engine, plan: plan ? plan.id : 0 };
	}

	/* The plan an engine starts on when it is chosen: the first of its plans that can be bought, 0 for none. */
	function dbFirst( data, engine ) {
		var found = ( data.plans || [] ).filter( function ( p ) {
			return p.engine === engine && p.stock;
		} )[ 0 ];

		return found ? found.id : 0;
	}

	/* The lines under a database plan's name on its card: the numbers, the price and, for pay as you go, the hourly rate. */
	function dbCardLines( plan ) {
		return [ plan.specs.join( ', ' ), plan.texts.price, plan.texts.hourly ].filter( Boolean );
	}

	var api = {
		startPlan: startPlan,
		prefill: prefill,
		dbStart: dbStart,
		dbFirst: dbFirst,
		dbCardLines: dbCardLines,
		fits: fits,
		appView: appView,
		signature: signature,
		osFor: osFor,
		fitSystem: fitSystem,
		texts: texts,
		cardLines: cardLines,
		appBody: appBody,
		orderBody: orderBody,
		firstError: firstError,
		optionsBody: optionsBody,
		optionErrors: optionErrors,
		canKeep: canKeep,
		optionLabel: optionLabel,
		refusals: refusals
	};

	if ( 'undefined' !== typeof module && module.exports ) {
		module.exports = api;
	}

	root.bsV2OrderLogic = api;
} )( 'undefined' !== typeof window ? window : globalThis );
