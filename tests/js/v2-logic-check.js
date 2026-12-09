/**
 * Node check of the v2 dashboard's decisions (no browser): assets/fw-match.js, assets/v2/server-logic.js, assets/v2/app-logic.js and the other *-logic.js files.
 * Run by tests/Account/V2/LogicScriptTest.php:
 *   node v2-logic-check.js <plugin dir>
 * Prints "V2 LOGIC OK" when every check passed, else lines that start with FAIL.
 */
const plugin = process.argv[ 2 ].replace( /\/?$/, '/' );
const fw = require( plugin + 'assets/fw-match.js' );
const server = require( plugin + 'assets/v2/server-logic.js' );
const app = require( plugin + 'assets/v2/app-logic.js' );
const db = require( plugin + 'assets/v2/db-logic.js' );
const poll = require( plugin + 'assets/v2/poll-logic.js' );
const dom = require( plugin + 'assets/v2/dom-logic.js' );
const ovl = require( plugin + 'assets/v2/overview-logic.js' );
const mail = require( plugin + 'assets/v2/mail-logic.js' );
const account = require( plugin + 'assets/v2/account-logic.js' );
const bill = require( plugin + 'assets/v2/bill-logic.js' );
const storage = require( plugin + 'assets/v2/storage-logic.js' );
const ded = require( plugin + 'assets/v2/ded-logic.js' );
const ssl = require( plugin + 'assets/v2/ssl-logic.js' );
const lic = require( plugin + 'assets/v2/licences-logic.js' );
const apps = require( plugin + 'assets/v2/apps-logic.js' );
const order = require( plugin + 'assets/v2/order-logic.js' );
const embed = require( plugin + 'assets/v2/embed-logic.js' );
const lines = [];

function same( got, want, message ) {
	if ( JSON.stringify( got ) !== JSON.stringify( want ) ) {
		lines.push( 'FAIL ' + message + ': got ' + JSON.stringify( got ) + ', want ' + JSON.stringify( want ) );
	}
}

// -- firewall: addresses ---------------------------------------------------------------------------------------
same( fw.covers( [ '203.0.113.7' ], '203.0.113.7' ), true, 'an address covers itself' );
same( fw.covers( [ '203.0.113.0/24' ], '203.0.113.200' ), true, 'an address inside a range' );
same( fw.covers( [ '203.0.113.0/24' ], '203.0.114.1' ), false, 'an address outside a range' );
same( fw.covers( [ '0.0.0.0/0' ], '198.51.100.9' ), true, 'the whole IPv4 space' );
same( fw.covers( [ '2001:db8::/32' ], '2001:db8:1::5' ), true, 'IPv6 inside a prefix' );
same( fw.covers( [ '2001:db8::/32' ], '2001:db9::5' ), false, 'IPv6 outside a prefix' );
same( fw.covers( [ '203.0.113.0/24' ], '2001:db8::1' ), false, 'families do not mix' );
same( fw.covers( [ '2001:db8::/32' ], '203.0.113.7' ), false, 'families do not mix the other way' );
same( fw.covers( [ '203.0.113.7' ], '' ), false, 'no address, no cover' );
same( fw.covers( [], '203.0.113.7' ), false, 'no sources, no cover' );

// -- firewall: SSH ---------------------------------------------------------------------------------------------
const ssh = { proto: 'tcp', from: 22, to: 22, sources: [] };
const web = { proto: 'tcp', from: 80, to: 80, sources: [] };
const range = { proto: 'tcp', from: 20, to: 30, sources: [ '203.0.113.0/24' ] };
same( fw.sshOk( [ web, ssh ], '198.51.100.1' ), true, 'SSH open for anyone lets everybody in' );
same( fw.sshOk( [ web ], '198.51.100.1' ), false, 'no SSH rule locks out' );
same( fw.sshOk( [ range ], '203.0.113.9' ), true, 'a range that holds 22, for my address' );
same( fw.sshOk( [ range ], '198.51.100.1' ), false, 'a range that holds 22, for other addresses' );
same( fw.sshOk( [ { proto: 'udp', from: 22, to: 22, sources: [] } ], '198.51.100.1' ), false, 'UDP 22 is not SSH' );
same( fw.sshRules( [ web, ssh, range ] ).length, 2, 'the rules that open SSH' );

// -- firewall: ports and names ---------------------------------------------------------------------------------
same( fw.parsePort( '8080' ), { from: 8080, to: 8080 }, 'one port' );
same( fw.parsePort( ' 8000-8100 ' ), { from: 8000, to: 8100 }, 'a range with a hyphen' );
same( fw.parsePort( '8000:8100' ), { from: 8000, to: 8100 }, 'a range with a colon' );
same( fw.parsePort( '8100-8000' ), null, 'a range must rise' );
same( fw.parsePort( '80-80' ), null, 'a range of one port is not a range' );
same( fw.parsePort( '0' ), null, 'port 0' );
same( fw.parsePort( '65536' ), null, 'above the last port' );
same( fw.parsePort( '80-70000' ), null, 'a range past the last port' );
same( fw.parsePort( 'http' ), null, 'not a number' );
same( fw.ruleName( { proto: 'tcp', from: 8080, to: 8080 } ), 'TCP 8080', 'the name of a port' );
same( fw.ruleName( { proto: 'udp', from: 5000, to: 5010 } ), 'UDP 5000-5010', 'the name of a range' );

// -- server: words --------------------------------------------------------------------------------------------
const words = { expired: 'E', tooMany: 'T', refused: 'R', failed: 'F', queued: 'Q', done: 'D' };
same( server.fill( 'Snapshot %s is deleted.', 'a' ), 'Snapshot a is deleted.', 'one placeholder' );
same( server.fill( '%1$s of %2$s GB', '1,5', '4' ), '1,5 of 4 GB', 'numbered placeholders' );
same( server.fill( 'No %s here', undefined ), 'No  here', 'a missing value is empty, never "undefined"' );
same( server.problem( words, { expired: true, status: 403 } ), 'E', 'a session that ran out' );
same( server.problem( words, { status: 429, data: { message: 'x' } } ), 'T', 'too many requests' );
same( server.problem( words, { status: 429, data: { message: 'Check again in a minute.', next: 1700000000 } } ), 'Check again in a minute.', 'a limit that says when it works again gives its own words' );
same( server.problem( words, { status: 403, data: {} } ), 'R', 'refused' );
same( server.problem( words, { status: 422, data: { message: 'The key is not valid.' } } ), 'The key is not valid.', 'the server\'s own words for a 422' );
same( server.problem( words, { status: 409, data: { message: 'Busy.' } } ), 'Busy.', 'the server\'s own words for a 409' );
same( server.problem( words, { status: 500, data: { message: 'stack trace' } } ), 'F', 'a 500 never shows the server\'s text' );
same( server.problem( words, { status: 500, data: {} }, 'Own line' ), 'Own line', 'the caller\'s own last line' );

// -- server: the end of a job ---------------------------------------------------------------------------------
same( server.outcome( null, {}, words ), { tone: 'info', text: 'Q', ok: false }, 'a wait that ran out claims nothing' );
same( server.outcome( { ok: false, text: '' }, {}, words ), { tone: 'fail', text: 'F', ok: false }, 'a failed job without words' );
same( server.outcome( { ok: false, text: 'Disk full.' }, { failed: 'x' }, words ), { tone: 'fail', text: 'Disk full.', ok: false }, 'a failed job says why' );
same( server.outcome( { ok: true, text: 'Restarted.' }, { done: 'Done here.' }, words ), { tone: 'done', text: 'Done here.', ok: true }, 'the caller\'s done text' );
same( server.outcome( { ok: true, text: 'Restarted.' }, { done: 'Done here.', jobWords: true }, words ), { tone: 'done', text: 'Restarted.', ok: true }, 'the job\'s own words when asked for' );
same( server.outcome( { ok: true, text: '' }, { jobWords: true }, words ), { tone: 'done', text: 'D', ok: true }, 'a job without words' );

// -- server: routes and refresh -------------------------------------------------------------------------------
same( server.tabOf( 'servers/web-1' ), 'overview', 'no tab is the overview' );
same( server.tabOf( 'servers/web-1/firewall' ), 'firewall', 'the tab of an address' );
same( server.rowOf( { name: 'servers', data: { rows: [ { route: 'servers/a', name: 'A' }, { route: 'servers/web-1', name: 'Web 1' } ] } }, 'servers/web-1' ).name, 'Web 1', 'the list row names a server before its data has come' );
same( server.rowOf( { name: 'server', data: { rows: [ { route: 'servers/web-1', name: 'x' } ] } }, 'servers/web-1' ), null, 'only the list has rows' );
same( server.rowOf( null, 'servers/web-1' ), null, 'nothing on screen names nothing' );
same( server.dataRoute( 'servers/web-1/firewall' ), 'servers/web-1', 'every tab reads the server\'s own route' );
same( server.dataRoute( 'servers' ), 'servers', 'the list reads itself' );
same( server.wait( { name: 'servers', live: {} }, 'overview', null ), 0, 'the list is not read again by itself' );
same( server.wait( { name: 'server', live: { head: { busy: true } }, data: { panes: {} } }, 'overview', null ), 5000, 'a working server every five seconds' );
same( server.wait( { name: 'server', live: { server: { tone: 'busy' } }, data: { panes: {} } }, 'overview', null ), 5000, 'a busy state every five seconds' );
same( server.wait( { name: 'server', live: { head: { busy: false } }, data: { panes: { app: { kind: 'installing' } } } }, 'app', app.wait ), 20000, 'the open tab\'s own wait' );
same( server.wait( { name: 'server', live: {}, data: { panes: { app: { kind: 'ready' } } } }, 'app', app.wait ), 0, 'nothing awaited' );
same( server.wait( { name: 'server', live: {}, data: { panes: {} } }, 'gone', app.wait ), 0, 'a tab without a pane' );

// -- server: system and app -----------------------------------------------------------------------------------
const systems = [ { id: 1, family: 'ubuntu-26.04' }, { id: 2, family: 'ubuntu-24.04' }, { id: 3, family: 'almalinux-10' } ];
same( server.systemFor( [ 'ubuntu-24.04' ], 'ubuntu-26.04', systems ), systems[ 1 ], 'the system the app runs on is chosen' );
same( server.systemFor( [ 'almalinux-10', 'ubuntu-24.04' ], 'ubuntu-26.04', systems ), systems[ 2 ], 'the app\'s first family wins' );
same( server.systemFor( [ 'ubuntu-24.04' ], 'ubuntu-24.04', systems ), null, 'a fitting system stays' );
same( server.systemFor( [], 'ubuntu-26.04', systems ), null, 'an app for every system changes nothing' );
same( server.systemFor( [ 'debian-13' ], 'ubuntu-26.04', systems ), null, 'no such system: stay' );
same( server.runsOn( [ 'ubuntu-24.04' ], 'ubuntu-26.04' ), false, 'the app does not run on that system' );
same( server.runsOn( [ 'ubuntu-24.04' ], 'ubuntu-24.04' ), true, 'the app runs on that system' );
same( server.runsOn( [], 'ubuntu-26.04' ), true, 'no app, or one for every system' );
same( server.listState( { state: 'Point app.example.com to 203.0.113.9', short: 'Waiting for you' } ), { text: 'Waiting for you', hint: 'Point app.example.com to 203.0.113.9' }, 'a long app sentence is a hint, the cell holds the short word' );
same( [ server.listShape( [], [] ), server.listShape( [], [ {} ] ), server.listShape( [ {} ], [] ), server.listShape( [ {} ], [ {} ] ) ], [ 'empty', 'others', 'table', 'table+others' ], 'the empty sentence only when no server and no kept license is listed' );
same( server.listState( { state: 'Running', short: '' } ), { text: 'Running', hint: '' }, 'a plain state stays' );
same( server.runsOn( [ 'ubuntu-24.04' ], '' ), true, 'a system without a family is not judged' );
same( [ server.stepWord( { status: 'done', status_label: 'Done' } ), server.stepWord( { status: 'todo', status_label: 'Waiting' } ), server.stepWord( { status: 'current', status_label: 'In progress' } ) ], [ { text: 'Done', visible: true }, { text: 'Waiting', visible: true }, { text: 'In progress', visible: true } ], 'every step says its word on screen, beside its dot' );
same( [ server.stepShare( [ { status: 'done' }, { status: 'done' }, { status: 'current' }, { status: 'todo' } ] ), server.stepShare( [] ), server.stepShare( [ { status: 'done' } ] ) ], [ 63, 0, 100 ], 'the bar: a finished step counts whole, the one at work half' );

// -- app: refresh, versions, the record we made ---------------------------------------------------------------
same( app.wait( { kind: 'ready', dns: { name: 'x' } } ), 60000, 'waiting for DNS: a minute' );
same( app.wait( { kind: 'waiting' } ), 20000, 'waiting to install' );
same( app.wait( { kind: 'ready', domain_block: { state: 'applying' } } ), 15000, 'a domain change being applied' );
same( app.wait( { kind: 'ready', domain_block: { state: 'waiting' } } ), 60000, 'a domain change that waits' );
same( app.wait( { kind: 'ready', domain_block: { state: '' } } ), 0, 'a ready app is not read again' );
const versions = [ { value: 'p/18-u', families: [ 'ubuntu-24.04' ] }, { value: 'p/18-a', families: [ 'almalinux-10' ] }, { value: 'p/any' } ];
same( app.fitting( versions, 'almalinux-10' ).map( ( v ) => v.value ), [ 'p/18-a', 'p/any' ], 'the versions for the chosen system' );
same( app.fitting( versions, '' ).length, 3, 'no system known: all versions' );
same( app.fitting( [ versions[ 0 ] ], 'debian-13' ).length, 1, 'none fits: all are offered, the server decides' );
const made = { made: true, current: 'shop.example.com' };
same( app.removing( null, { supported: true, mode: 'none' } ), false, 'no domain data, nothing removed' );
same( app.removing( { made: false, current: 'shop.example.com' }, { supported: true, mode: 'none' } ), false, 'a record we did not make stays' );
same( app.removing( made, { supported: true, mode: 'keep' } ), false, 'keeping the name keeps the record' );
same( app.removing( made, { supported: true, mode: 'none' } ), true, 'giving the name up removes the record' );
same( app.removing( made, { supported: true, mode: 'own' } ), true, 'an own domain removes the record' );
same( app.removing( made, { supported: true, mode: 'change', zone: 'example.com', sub: 'Shop ' } ), false, 'the same name chosen again keeps the record' );
same( app.removing( made, { supported: true, mode: 'change', zone: 'example.com', sub: 'www' } ), true, 'another name removes the record' );
same( app.removing( { made: true, current: 'example.com' }, { supported: true, mode: 'change', zone: 'example.com', sub: '@' } ), false, '@ is the domain itself' );
same( app.removing( made, { supported: false, mode: 'keep' } ), true, 'an app without a domain removes the record' );

// -- the one action helper (servers.js act), with a stubbed page ------------------------------------------------
// servers.js is loaded as it is; the components, the REST calls and the job follower are stubs that record what happens.
const vm = require( 'vm' );
const fs = require( 'fs' );

function page( script ) {
	const log = { toasts: [], calls: [], reloads: 0, stepUps: 0, closed: 0 };
	const toast = ( text, tone ) => {
		const t = { first: text, tone, end: null };
		log.toasts.push( t );
		return {
			update: ( x, k ) => { t.end = [ 'update', x, k ]; },
			fail: ( x ) => { t.end = [ 'fail', x ]; },
			done: ( x ) => { t.end = [ 'done', x ]; },
			close: () => { t.end = [ 'close' ]; }
		};
	};
	const window = {
		bsV2UI: { h: () => ( {} ), view: () => {}, part: () => {}, toast, clear: () => {}, add: () => {}, leave: ( url ) => { window.location.href = url; } },
		bsV2ServerLogic: server,
		beltoftApi: {
			call: ( path, o ) => { log.calls.push( { path, method: o.method, body: o.body } ); return Promise.resolve( script.replies.shift() ); },
			follow: ( queued, o ) => { log.follow = o; log.readAtFollow = log.reloads; return Promise.resolve( script.result ); },
			stepUp: () => { log.stepUps += 1; return Promise.resolve( script.code ); }
		},
		setTimeout: ( fn ) => { fn(); return 0; },
		location: {}
	};
	vm.runInNewContext( fs.readFileSync( plugin + 'assets/v2/servers.js', 'utf8' ), { window, document: {}, Promise, Object, String, JSON, Date, Math, Array } );
	const ctx = { holder: {}, reload: () => { log.reloads += 1; return Promise.resolve(); } };
	const d = { id: 7, t: { queued: 'Q', ok: 'OK', done: 'D', failed: 'F', expired: 'E', tooMany: 'T', refused: 'R' } };
	return { act: ( action, args, o ) => window.bsV2Servers.act( ctx, d, action, args, o ), log, window };
}

async function actions() {
	let p = page( { replies: [ { status: 202, data: { status: 'resources/7' } } ], result: { ok: true, text: 'Job says.' } } );
	let ok = await p.act( 'reboot', {}, { start: 'Restarting', done: 'Restarted.' } );
	same( [ ok, p.log.calls[ 0 ].path, p.log.calls[ 0 ].method, p.log.calls[ 0 ].body, p.log.toasts[ 0 ].first, p.log.toasts[ 0 ].end, p.log.reloads ],
		[ true, '7/actions/reboot', 'POST', { args: {} }, 'Restarting', [ 'done', 'Restarted.' ], 2 ], 'a job that worked: its route, the caller\'s words, one read when the job is accepted (running task, locked buttons) and one when it ends' );
	same( p.log.readAtFollow, 1, 'the page is read again as soon as the job is accepted, before it is followed (its buttons lock at once)' );
	same( p.log.follow.rounds, 150, 'a job is followed for ten minutes unless told otherwise' );

	p = page( { replies: [ { status: 202, data: {} } ], result: null } );
	ok = await p.act( 'restore', { volid: 'x' }, {} );
	same( [ ok, p.log.toasts[ 0 ].end, p.log.reloads ], [ false, [ 'update', 'Q', 'info' ], 2 ], 'a wait that ran out claims nothing and still reads the view' );

	p = page( { replies: [ { status: 202, data: {} } ], result: { ok: false, text: 'The disk is full.' } } );
	ok = await p.act( 'snapshot_take', {}, { done: 'Taken.' } );
	same( [ ok, p.log.toasts[ 0 ].end ], [ false, [ 'fail', 'The disk is full.' ] ], 'a job that failed says why, never the done text' );

	p = page( { replies: [ { status: 422, data: { message: 'Not a key.' } } ] } );
	let closed = 0;
	ok = await p.act( 'replace_ssh_key', { key: 'x' }, { close: () => { closed += 1; } } );
	same( [ ok, p.log.toasts[ 0 ].end, closed, p.log.follow ], [ false, [ 'fail', 'Not a key.' ], 0, undefined ], 'a refused call: the server\'s words, the form stays open, nothing is followed' );

	p = page( { replies: [ { status: 403, data: { code: 'step_up' } }, { status: 202, data: {} } ], result: { ok: true, text: '' }, code: '123456' } );
	ok = await p.act( 'reset_password', {}, { step: 'reset_password', done: 'Reset.' } );
	same( [ ok, p.log.stepUps, p.log.calls.length, p.log.calls[ 1 ].body, p.log.toasts[ 0 ].end ], [ true, 1, 2, { args: {}, step_code: '123456' }, [ 'done', 'Reset.' ] ], 'a route that wants a code is asked again with it' );

	p = page( { replies: [ { status: 403, data: { code: 'step_up' } } ], code: '' } );
	ok = await p.act( 'reset_password', {}, { step: 'reset_password' } );
	same( [ ok, p.log.calls.length, p.log.toasts[ 0 ].end ], [ false, 1, [ 'close' ] ], 'no code given: nothing is sent again and nothing is claimed' );

	p = page( { replies: [ { status: 403, data: { code: 'step_up' } } ] } );
	ok = await p.act( 'reboot', {}, {} );
	same( [ ok, p.log.stepUps, p.log.toasts[ 0 ].end ], [ false, 0, [ 'fail', 'R' ] ], 'a 403 on an action that asked for no code is a refusal' );

	p = page( { replies: [ { status: 200, data: { redirect: 'https://shop.example/checkout' } } ] } );
	ok = await p.act( 'reinstall', { confirm: 'REINSTALL' }, {} );
	same( [ ok, p.window.location.href, p.log.follow ], [ false, 'https://shop.example/checkout', undefined ], 'a paid choice goes to checkout and follows no job' );

	p = page( { replies: [ { status: 202, data: { message: 'The disk is being removed.' } } ] } );
	let after = null;
	ok = await p.act( '', {}, { path: '9/delete', body: { confirm: 'DELETE' }, follow: false, after: ( x ) => { after = x; } } );
	same( [ ok, p.log.calls[ 0 ].path, p.log.calls[ 0 ].body, p.log.toasts[ 0 ].end, after, p.log.reloads, p.log.follow ],
		[ true, '9/delete', { confirm: 'DELETE' }, [ 'done', 'The disk is being removed.' ], true, 0, undefined ], 'a queued delete: its own route and body, the answer\'s message, the caller\'s next step instead of a reload' );

	p = page( { replies: [ { status: 202, data: {} } ], result: { ok: true, text: 'IPv6 was added and the server restarted.' } } );
	closed = 0;
	ok = await p.act( 'ipv6_add', {}, { done: 'Done.', jobWords: true, rounds: 120, interval: 5000, keep: true, close: () => { closed += 1; } } );
	same( p.log.readAtFollow, 0, 'told to keep: the page is not read when the job is accepted' );
	same( [ ok, p.log.toasts[ 0 ].end, p.log.follow.rounds, p.log.follow.interval, p.log.reloads, closed ],
		[ true, [ 'done', 'IPv6 was added and the server restarted.' ], 120, 5000, 0, 1 ], 'the job\'s own words, the caller\'s wait, no reload when told to keep, the form closed' );
}

// -- databases (db-logic.js) -----------------------------------------------------------------------------------
same( [ db.tabOf( 'databases/a' ), db.tabOf( 'databases/a/access' ), db.dataRoute( 'databases/a/access' ) ], [ 'overview', 'access', 'databases/a' ], 'the tab and the data route of a database address' );
same( db.rowOf( { name: 'databases', data: { rows: [ { route: 'databases/a', name: 'A' } ] } }, 'databases/a' ).name, 'A', 'a database opened from the list is named at once' );
same( [ db.rowOf( { name: 'servers', data: { rows: [ { route: 'databases/a', name: 'A' } ] } }, 'databases/a' ), db.rowOf( null, 'x' ) ], [ null, null ], 'no list on screen, no name' );
const dbWords = { running: 'Running', stopped: 'Stopped', busy: 'Busy' };
same( db.headStatus( { show_power: true, power: 'running' }, dbWords ), { tone: 'ok', text: 'Running' }, 'a ready database that runs' );
same( db.headStatus( { show_power: true, power: 'stopped' }, dbWords ), { tone: 'off', text: 'Stopped' }, 'a ready database that is stopped' );
same( db.headStatus( { show_power: true, power: 'running', power_busy: true }, dbWords ), { tone: 'busy', text: 'Busy' }, 'a power change in progress' );
same( db.headStatus( { show_power: false, badge: 'Being set up', tone: 'busy' }, dbWords ), { tone: 'busy', text: 'Being set up' }, 'a database that is not ready shows its state' );
same( db.headStatus( null, dbWords ).text, '', 'no head, no word' );
same( db.rowStatus( { state: 'Ready', tone: 'ok', show_power: true, power: 'running', power_busy: true }, dbWords ), { tone: 'busy', text: 'Busy' }, 'a list row of a database the head calls Busy says Busy, not Ready' );
same( db.rowStatus( { state: 'Ready', tone: 'ok', show_power: true, power: 'stopped' }, dbWords ), { tone: 'off', text: 'Stopped' }, 'a list row of a stopped database' );
same( db.rowStatus( { state: 'Being set up', tone: 'busy' }, dbWords ), { tone: 'busy', text: 'Being set up' }, 'a row with no flags keeps its own word' );
same( [ db.statusRow( { show_power: true, power: 'running', power_busy: true }, true, dbWords, 'Ready' ), db.statusRow( { show_power: true, power: 'stopped' }, true, dbWords, 'Ready' ), db.statusRow( { show_power: true, power: 'running' }, true, dbWords, 'Ready' ), db.statusRow( { show_power: false, power_busy: true }, false, dbWords, 'Being set up' ) ], [ 'Busy', 'Stopped', 'Ready', 'Being set up' ], 'the Status row says Busy while the head says Busy' );
same( [ db.wait( { name: 'databases' } ), db.wait( { name: 'database', live: { head: { busy: true } } } ), db.wait( { name: 'database', live: { flags: { resetting: true } } } ),
	db.wait( { name: 'database', live: { flags: { policy_working: true } } } ), db.wait( { name: 'database', live: { head: { group: 'getting-ready' } } } ),
	db.wait( { name: 'database', live: {}, data: { panes: { overview: { kind: 'restoring' } } } } ), db.wait( { name: 'database', live: {}, data: { panes: { overview: { kind: 'ready' } } } } ) ],
	[ 0, 5000, 5000, 5000, 5000, 5000, 0 ], 'a database is read again by itself only while something runs on it' );
same( [ db.withPassword( 'psql://u:PASSWORD@h/d', 'x y' ), db.withPassword( 'psql://u:PASSWORD@h/d', '' ) ], [ 'psql://u:x y@h/d', 'psql://u:PASSWORD@h/d' ], 'the password goes into the lines only while it is on screen' );
same( [ db.waitKey( 'building' ), db.waitKey( 'restoring' ), db.waitKey( 'paused' ), db.waitKey( 'failed' ), db.waitKey( 'ready' ) ], [ 'waitBuilding', 'waitRestoring', 'waitPaused', 'waitFailed', '' ], 'the sentence of a database that is not ready' );
same( [ db.pill( { state: 'allowed' } ), db.pill( { state: 'open' } ), db.pill( { state: 'missing' } ), db.pill( { state: 'unreachable' } ), db.pill( { state: 'unknown' } ), db.pill( null ) ], [ 'ok', 'ok', 'bad', 'bad', '', '' ], 'the pill of the connect box' );
same( [ db.addressStep( { state: 'missing', can_allow: true } ), db.addressStep( { state: 'missing', can_allow: false } ), db.addressStep( { state: 'open' } ) ], [ 'missing-add', 'missing', 'open' ], 'step one of the connect box' );
same( [ db.families( { ipv6_only: true, hosts: [ 1 ] } ), db.families( { ipv6_only: false, hosts: [ 1, 2 ] } ), db.families( { ipv6_only: false, hosts: [ 1 ] } ) ], [ 'v6only', 'both', 'v4only' ], 'the kinds of address a database has' );
same( [ db.ipv4Mode( { address: '1.2.3.4', removing: true } ), db.ipv4Mode( { address: '1.2.3.4', remove_url: 'u' } ), db.ipv4Mode( { address: '1.2.3.4', delete: {} } ), db.ipv4Mode( { address: '1.2.3.4' } ),
	db.ipv4Mode( { address: '', adding: true } ), db.ipv4Mode( { address: '', sold_out: true } ), db.ipv4Mode( { address: '', add_url: 'u' } ), db.ipv4Mode( { address: '' } ) ],
	[ 'removing', 'remove', 'delete', 'has', 'adding', 'sold_out', 'add', 'none' ], 'the IPv4 block, in the order the classic page asks' );
same( [ db.policyMode( {}, { policy_can_set: true } ), db.policyMode( {}, { policy_can_set: true, policy_working: true } ), db.policyMode( {}, { stopped: true } ), db.policyMode( {}, {} ) ],
	[ 'form', 'working', 'stopped', 'current' ], 'the memory setting block' );
same( [ db.storageMode( { growing: true, options: [ 1 ] } ), db.storageMode( { options: [ 1 ] } ), db.storageMode( { options: [], full: true } ), db.storageMode( { options: [] } ) ], [ 'growing', 'options', 'full', 'none' ], 'the storage block' );
same( [ db.backupsMode( { enabled: false, add_url: 'u' } ), db.backupsMode( { enabled: false, add_url: '' } ), db.backupsMode( { enabled: true, list: [] } ), db.backupsMode( { enabled: true, list: [ 1 ] } ) ], [ 'add', 'unavailable', 'first', 'list' ], 'the Backups tab' );
same( [ db.passwordMode( { can_reset: true } ), db.passwordMode( { stopped: true } ), db.passwordMode( { resetting: true } ), db.passwordMode( {} ) ], [ 'form', 'stopped', 'resetting', 'none' ], 'the New password tab' );
same( [ db.accessNote( { access_state: 'applying' } ), db.accessNote( { access_state: 'failed' } ), db.accessNote( { access_state: '' } ) ], [ 'applying', 'failed', '' ], 'the note of an access change' );

// -- domains (dom-logic.js) ------------------------------------------------------------------------------------
const domFill = ( text, ...args ) => String( text ).replace( /%(\d\$)?[sd]/g, () => args.shift() );
same( [ dom.tabOf( 'domains/a' ), dom.tabOf( 'domains/a/dns' ), dom.dataRoute( 'domains/a/dns' ) ], [ 'overview', 'dns', 'domains/a' ], 'the tab and the data route of a domain address' );
same( dom.rowOf( { name: 'domains', data: { rows: [ { route: 'domains/a', name: 'A' } ] } }, 'domains/a' ).name, 'A', 'a domain opened from the list is named at once' );
same( [ dom.rowOf( { name: 'servers', data: { rows: [ { route: 'domains/a', name: 'A' } ] } }, 'domains/a' ), dom.rowOf( null, 'x' ) ], [ null, null ], 'no list on screen, no name' );
same( [ dom.headStatus( { badge: 'Active', tone: 'ok' } ), dom.headStatus( null ) ], [ { tone: 'ok', text: 'Active' }, { tone: 'off', text: '' } ], 'the state of a domain in the head' );
same( dom.rowState( { id: '1', claim: { tone: 'busy', state: 'Waiting for verification' } }, { 1: { tone: 'ok', state: 'Active' } } ), { tone: 'busy', text: 'Waiting for verification' }, 'an open claim keeps its own state' );
same( dom.rowState( { id: '1' }, { 1: { tone: 'ok', state: 'Expired', expired: true } } ), { tone: 'bad', text: 'Expired' }, 'an expired domain is red' );
same( [ dom.rowState( { id: '1' }, { 1: { tone: 'ok', state: 'Active' } } ), dom.rowState( { id: '2' }, {} ) ], [ { tone: 'ok', text: 'Active' }, { tone: 'off', text: '' } ], 'a domain row takes the live state' );
same( [ dom.renewText( { id: '1', expires: '19 Dec 2026' }, { 1: { renews: 'Renews 12 Dec 2026' } } ), dom.renewText( { id: '1', expires: '1 Jan 2027' }, {} ), dom.renewText( { id: '1' }, {} ), dom.renewText( { id: '1', expires: '1 Jan 2026' }, { 1: { renews: 'Expired 1 Jan 2026', expired: true } } ), dom.renewText( { id: '2', expires: '' }, { 2: { renews: 'Renews 5 Dec 2026' } } ) ], [ '19 Dec 2026', '1 Jan 2027', '', 'Expired 1 Jan 2026', '' ], 'the column says when the registration ends, whatever the subscription renews' );
same( [ dom.wait( { name: 'domains' } ), dom.wait( { name: 'domain', live: { head: { busy: true } } } ), dom.wait( { name: 'domain', live: { head: { group: 'getting-ready' } } } ), dom.wait( { name: 'domain', live: { head: { group: 'ready' } } } ) ],
	[ 0, 5000, 5000, 0 ], 'a domain is read again by itself only while something runs on it' );
{
	const t0 = 1000000;
	const body = { name: 'domain', live: { head: { group: 'getting-ready' } } };
	same( [ dom.wait( body, 'domains/x', t0 ), dom.wait( body, 'domains/x', t0 + 119000 ), dom.wait( body, 'domains/x', t0 + 121000 ), dom.wait( body, 'domains/x', t0 + 599000 ), dom.wait( body, 'domains/x', t0 + 601000 ), dom.wait( body, 'domains/x', t0 + 86400000 ) ],
		[ 5000, 5000, 30000, 30000, 120000, 120000 ], 'a transfer that waits is read every 5 s for two minutes, then every 30 s, after ten minutes every two minutes' );
	dom.wait( { name: 'domain', live: { head: { group: 'ready' } } }, 'domains/x', t0 + 700000 );
	same( [ dom.wait( body, 'domains/x', t0 + 800000 ) ], [ 5000 ], 'the clock starts again when the domain stops waiting' );
	const mb = { name: 'email_domain', live: { head: { kind: 'building' } } };
	same( [ mail.wait( mb, 'email/x', t0 ), mail.wait( mb, 'email/x', t0 + 130000 ), mail.wait( mb, 'email/x', t0 + 700000 ) ], [ 10000, 30000, 120000 ], 'a mail domain being set up backs off the same way' );
	same( [ poll.interval( 'k', 3000, t0 ), poll.stop( 'k' ), poll.interval( 'k', 3000, t0 + 500000 ) ], [ 3000, 0, 3000 ], 'stop forgets the clock' );
}
const domWords = { ttl300: '5 minutes', ttlOther: '%d seconds', dnsPriority: 'Priority', dnsPort: 'Port', dnsWeight: 'Weight', dnsFlag: 'Flag', dnsTag: 'Tag', dnsValue: 'Value', dnsTtl: 'TTL' };
const rec = ( type, name, extra ) => Object.assign( { type, name, ttl: 300, value: 'x' }, extra || {} );
same( [ dom.recordValue( rec( 'MX', '@', { priority: 10, value: 'mail.example.com' } ) ), dom.recordValue( rec( 'SRV', '_sip', { priority: 10, weight: 5, port: 5060, value: 'sip.example.com' } ) ),
	dom.recordValue( rec( 'CAA', '@', { flag: 0, tag: 'issue', value: 'letsencrypt.org' } ) ), dom.recordValue( rec( 'A', 'www', { value: '203.0.113.7' } ) ), dom.recordValue( rec( 'TXT', '@', { value: 'v=spf1 -all' } ) ) ],
	[ '10 mail.example.com', '10 5 5060 sip.example.com', '0 issue "letsencrypt.org"', '203.0.113.7', 'v=spf1 -all' ], 'the value line of a record, the way DNS people read it (a flag of 0 stays)' );
same( [ dom.extraKeys( 'A' ), dom.extraKeys( 'MX' ), dom.extraKeys( 'SRV' ), dom.extraKeys( 'CAA' ) ], [ [], [ 'priority' ], [ 'priority', 'weight', 'port' ], [ 'flag', 'tag' ] ], 'the fields a type takes besides the value' );
same( [ dom.normName( 'WWW.Example.com.', 'example.com' ), dom.normName( 'example.com', 'example.com' ), dom.normName( '', 'example.com' ), dom.normName( 'mail', 'example.com' ), dom.normName( 'x.other.org', 'example.com' ) ], [ 'www', '@', '@', 'mail', 'x.other.org' ], 'a record name as the editor holds it' );
same( dom.sortRows( [ rec( 'TXT', 'www' ), rec( 'MX', 'example.com' ), rec( 'A', 'www.example.com' ), rec( 'A', 'api' ) ], 'example.com' ).map( ( r ) => r.name + ' ' + r.type ), [ '@ MX', 'api A', 'www A', 'www TXT' ], 'the zone first, then by name and type' );
same( [ dom.ttlChoices( 300 ), dom.ttlChoices( 77 ), dom.ttlChoices( 100000 ) ], [ [ 60, 300, 3600, 14400, 86400 ], [ 60, 77, 300, 3600, 14400, 86400 ], [ 60, 300, 3600, 14400, 86400, 100000 ] ], 'the TTL choices, and a record\'s own odd one' );
same( [ dom.readValues( { name: 'www', type: 'A', ttl: '300', value: '' }, 'e.com' ).field, dom.readValues( { name: 'www', type: 'MX', ttl: '300', value: 'm.e.com', priority: 'ten' }, 'e.com' ).field ], [ 'value', 'priority' ], 'a missing number is told at its own field' );
same( [ dom.readValues( { name: '', type: 'A', ttl: '300', value: '' }, 'e.com' ).problem, dom.readValues( { name: 'www', type: 'MX', ttl: '300', value: 'm.e.com', priority: 'ten' }, 'e.com' ).problem,
	dom.readValues( { name: 'www', type: 'A', ttl: '300', value: '1.2.3.4', priority: 'ten' }, 'e.com' ).problem, dom.readValues( { name: 'www', type: 'MX', ttl: '300', value: 'm.e.com', priority: '10' }, 'e.com' ) ],
	[ 'dnsNeedValue', 'dnsNeedNumber', '', { row: { name: 'www', type: 'MX', ttl: 300, value: 'm.e.com', priority: 10 }, problem: '', field: '' } ], 'only a plainly wrong shape is held back: no value, a number field that is not digits (a field the type does not take is not read)' );
const zone = 'e.com';
const rows = [ rec( 'MX', '@', { priority: 10, value: 'a.e.com' } ), rec( 'MX', '@', { priority: 20, value: 'b.e.com' } ), rec( 'A', 'www', { value: '1.1.1.1' } ) ];
same( dom.saveRequest( zone, rows, null, { name: 'www', type: 'A', ttl: 300, value: '2.2.2.2' } ),
	{ method: 'PUT', path: 'A/www', body: { ttl: 300, records: [ { value: '1.1.1.1' }, { value: '2.2.2.2' } ], expect: [ { value: '1.1.1.1', ttl: 300 } ] }, keys: [ 'www|A' ] }, 'a new record joins the set at its name and type, with the set the customer saw as expect' );
same( dom.saveRequest( zone, rows, rows[ 1 ], { name: '@', type: 'MX', ttl: 3600, value: 'c.e.com', priority: 30 } ).body,
	{ ttl: 3600, records: [ { value: 'a.e.com', priority: 10 }, { value: 'c.e.com', priority: 30 } ], expect: [ { value: 'a.e.com', priority: 10, ttl: 300 }, { value: 'b.e.com', priority: 20, ttl: 300 } ] }, 'a changed record replaces itself in its set, the others go as they are' );
same( dom.saveRequest( zone, rows, rows[ 2 ], { name: 'mail', type: 'CNAME', ttl: 300, value: 'x.e.com' } ),
	{ method: 'PUT', path: 'A/www', body: { ttl: 300, records: [ { value: 'x.e.com' } ], expect: [ { value: '1.1.1.1', ttl: 300 } ], new_name: 'mail', new_type: 'CNAME' }, keys: [ 'www|A', 'mail|CNAME' ] }, 'a new name or type moves the set in one request' );
same( [ dom.deleteRequest( zone, rows, rows[ 2 ] ), dom.deleteRequest( zone, rows, rows[ 0 ] ).body ],
	[ { method: 'DELETE', path: 'A/www', body: null, keys: [ 'www|A' ] }, { ttl: 300, records: [ { value: 'b.e.com', priority: 20 } ], expect: [ { value: 'a.e.com', priority: 10, ttl: 300 }, { value: 'b.e.com', priority: 20, ttl: 300 } ] } ], 'a lone record is deleted as a set, one of several leaves the rest' );
same( dom.mergeRows( zone, rows, [ 'www|A' ], [ rec( 'A', 'www', { value: '2.2.2.2' } ) ] ).map( ( r ) => r.name + ' ' + r.value ), [ '@ a.e.com', '@ b.e.com', 'www 2.2.2.2' ], 'the answer of the route replaces the set that changed' );
same( dom.mergeRows( zone, rows, [ 'www|A' ], [] ).length, 2, 'a deleted set is gone' );
same( [ dom.setSize( rows, zone, rows[ 0 ] ), dom.setSize( rows, zone, rows[ 2 ] ) ], [ 2, 1 ], 'a set of several records keeps its name and type' );
same( [ dom.noteFor( [ { name: '@', type: 'mx', match: '', text: 'Mail uses this.' } ], rows[ 0 ], zone ), dom.noteFor( [ { name: '@', type: 'TXT', text: 'x' } ], rows[ 0 ], zone ), dom.noteFor( [ { name: '@', type: 'MX', match: 'B.', text: 'b' } ], rows[ 1 ], zone ) ], [ 'Mail uses this.', '', 'b' ], 'the note a feature has on a record, before it is deleted' );
same( [ dom.positionOf( rows, { name: 'www', type: 'A' } ), dom.positionOf( rows, { name: 'zz', type: 'A' } ) ], [ 2, -1 ], 'where a saved record stands, so the table can show it' );
same( [ dom.fieldOfCode( 'bad_ip' ), dom.fieldOfCode( 'cname_conflict' ), dom.fieldOfCode( 'stale' ), dom.fieldOfCode( '' ) ], [ 'value', 'name', '', '' ], 'the field a refusal is shown at' );
same( [ dom.replyProblem( { dnsNetwork: 'N', expired: 'E' }, { data: { message: 'The address is not valid.' } } ), dom.replyProblem( { dnsNetwork: 'N', expired: 'E' }, { data: null } ), dom.replyProblem( { dnsNetwork: 'N', expired: 'E' }, { expired: true } ) ], [ 'The address is not valid.', 'N', 'E' ], 'the server\'s own words are shown' );
{
	// The lists of the classic editor and these must be the same: read them out of the classic script.
	const classic = require( 'fs' ).readFileSync( plugin + 'assets/dns-editor.js', 'utf8' );
	const take = ( name ) => eval( '(' + classic.match( new RegExp( 'var ' + name + ' = ([^;]+);' ) )[ 1 ] + ')' );
	same( [ take( 'TYPES' ), take( 'EXTRAS' ), take( 'TAGS' ), take( 'TTLS' ) ], [ dom.TYPES, dom.EXTRAS, dom.TAGS, dom.TTLS ], 'the types, fields, tags and TTLs are the classic editor\'s' );
}
same( [ dom.recordsShown( [ 1, 2, 3 ], false, 2 ), dom.recordsShown( [ 1, 2, 3 ], true, 2 ), dom.recordsShown( [ 1, 2 ], false, 2 ) ], [ [ 1, 2 ], [ 1, 2, 3 ], [ 1, 2 ] ], 'the records shown at first and all of them' );
same( [ dom.nsMode( { can: true, dns_only: false }, true ), dom.nsMode( { can: true, dns_only: true }, true ), dom.nsMode( { can: true, dns_only: false }, false ), dom.nsMode( { can: false }, true ) ], [ 'form', 'check', 'list', 'list' ], 'what the name server block offers' );
same( [ dom.parseHosts( 'NS1.Example.com., ns2.example.com ns1.example.com' ), dom.parseHosts( '' ) ], [ [ 'ns1.example.com', 'ns2.example.com' ], [] ], 'custom name servers as the route reads them' );
same( [ dom.hostsProblem( 'a.example.com' ), dom.hostsProblem( 'a.example.com, b.example.com' ), dom.hostsProblem( 'a.b.c, b.b.c, c.b.c, d.b.c, e.b.c, f.b.c, g.b.c' ) ], [ 'nsBad', '', 'nsBad' ], 'two to six name servers' );
same( [ dom.dnssecMode( { ours: true, turning_off: true, offered: [] } ), dom.dnssecMode( { ours: true, on: false, offered: [ 'dnssec_enable' ] } ), dom.dnssecMode( { ours: true, on: true, offered: [ 'dnssec_disable' ] } ),
	dom.dnssecMode( { ours: false, on: true, offered: [ 'dnssec_key_add' ] } ) ],
	[ { who: 'ours', state: 'turning-off', offer: '' }, { who: 'ours', state: 'off', offer: 'dnssec_enable' }, { who: 'ours', state: 'on', offer: 'dnssec_disable' }, { who: 'other', state: 'on', offer: '' } ], 'the DNSSEC block' );
same( [ dom.renewSentences( { manual: true, next: '1 Jan', expires: '2 Feb' } ), dom.renewSentences( { manual: true, next: '', expires: '' } ), dom.renewSentences( { manual: false, next: '1 Jan', expires: '2 Feb' } ), dom.renewSentences( { manual: false, next: '', expires: '' } ) ],
	[ [ { key: 'renewNextOffAt', arg: '1 Jan' }, { key: 'renewStaysAt', arg: '2 Feb' } ], [ { key: 'renewNextOff' } ], [ { key: 'renewNextOnAt', arg: '1 Jan' }, { key: 'renewTurnOffAt', arg: '2 Feb' } ],
		[ { key: 'renewNextOn' }, { key: 'renewTurnOffNote' } ] ], 'the sentences of the auto-renew block' );
same( dom.renewSentences( { manual: true, next: '1 Jan', expires: '2 Feb', expired: true } ), [ { key: 'renewExpired' } ], 'an expired domain says one line about the restore, not the renewal sentences' );
same( [ dom.renewalActions( { pay_url: 'u', restore: null } ), dom.renewalActions( { restore: {} } ), dom.renewalActions( { restore_url: 'u' } ), dom.renewalActions( { contact: true } ), dom.renewalActions( {} ) ],
	[ [ 'pay' ], [ 'restore' ], [ 'restoreUrl' ], [ 'contact' ], [] ], 'the buttons of the renewal block' );
same( dom.formFields( { field: 'beltoft_domain_danger', license: 7, nonce: 'n1' }, 'auto_renew_off', { confirm: 'x.com' } ), { beltoft_domain_danger: 'auto_renew_off', license: '7', _wpnonce: 'n1', confirm: 'x.com' }, 'the fields of the classic form post' );
same( [ dom.pageOf( 'https://x.test/a/b/?c=1#d' ), dom.leaves( { url: 'https://x.test/a/b/pay?x=1', text: '' }, 'https://x.test/a/b/' ), dom.leaves( { url: 'https://x.test/a/b/', text: '' }, 'https://x.test/a/b' ),
	dom.leaves( { url: 'https://x.test/other/', text: 'Refused.' }, 'https://x.test/a/b/' ), dom.leaves( { url: '', text: '' }, 'x' ) ], [ 'https://x.test/a/b', true, false, false, false ], 'a posted form leaves the page only when it said nothing and went elsewhere' );
same( [ dom.renewResult( { error: false, text: 'Auto-renew is off.' } ), dom.renewResult( { error: true, text: 'Add a payment method first.' } ), dom.renewResult( null ) ], [ 'done', 'refused', 'done' ], 'an auto-renew post is a refusal only on an error notice' );
// -- email (mail-logic.js) -------------------------------------------------------------------------------------
same( [ mail.noticeText( 'DNS records needed', 'Email works.' ), mail.noticeText( 'Stopped.', 'Add them.' ), mail.noticeText( '', 'Only this.' ) ], [ 'DNS records needed. Email works.', 'Stopped. Add them.', 'Only this.' ], 'the status word ends with a full stop before the sentence' );
same( [ mail.tabOf( 'email/a' ), mail.tabOf( 'email/a/dns' ), mail.dataRoute( 'email/a/dns' ) ], [ 'overview', 'dns', 'email/a' ], 'the tab and the data route of an email domain address' );
same( mail.rowOf( { name: 'email_domains', data: { rows: [ { route: 'email/a', name: 'a.example' } ] } }, 'email/a' ).name, 'a.example', 'a domain opened from the list is named at once' );
same( [ mail.rowOf( { name: 'servers', data: { rows: [ { route: 'email/a', name: 'A' } ] } }, 'email/a' ), mail.rowOf( null, 'x' ) ], [ null, null ], 'no list on screen, no name' );
same( [ mail.wait( { name: 'email_domains' } ), mail.wait( { name: 'email_domain', live: { head: { working: true } } } ), mail.wait( { name: 'email_domain', live: { head: { kind: 'building' } } } ),
	mail.wait( { name: 'email_domain', live: { head: { kind: 'ready' } } } ), mail.wait( { name: 'email_domain' } ) ], [ 0, 5000, 10000, 0, 0 ], 'a domain is read again by itself only while a change runs or it is set up' );
same( [ mail.headStatus( { badge: 'Ready', tone: 'ok' } ), mail.headStatus( null ) ], [ { tone: 'ok', text: 'Ready' }, { tone: 'off', text: '' } ], 'the state in the head is the server\'s word' );
same( [ mail.boxState( { active: false }, false ), mail.boxState( { active: true }, true ), mail.boxState( { active: true }, false ) ],
	[ { key: 'mailPaused', tone: 'off' }, { key: 'mailHeld', tone: 'busy' }, { key: 'mailActive', tone: 'ok' } ], 'the state of a mailbox row' );
same( [ mail.domainControls( 'ours', true ), mail.domainControls( 'own', true ), mail.domainControls( 'ours', false ), mail.domainControls( 'own', false ) ],
	[ { zone: true, own: false }, { zone: false, own: true }, { zone: false, own: true }, { zone: false, own: true } ], 'the add-a-domain form shows only the control of the chosen radio, and only the field when there is no domain with us' );
same( mail.passwordProblem( 'short1', 'short1', 'info@x.example', 10, 128 ), { key: 'mailPwLength', a: 10, b: 128 }, 'a password that is too short' );
same( mail.passwordProblem( 'abcdefghijkl', 'abcdefghijkl', 'info@x.example', 10, 128 ), { key: 'mailPwMix' }, 'a password needs a letter and a digit' );
same( mail.passwordProblem( ' abcdefghij1', ' abcdefghij1', 'info@x.example', 10, 128 ), { key: 'mailPwSpace' }, 'a password cannot start with a space' );
same( mail.passwordProblem( 'ab\u0007cdefghij1', 'ab\u0007cdefghij1', 'info@x.example', 10, 128 ), { key: 'mailPwControl' }, 'a password cannot hold a control character' );
same( mail.passwordProblem( 'my-info@x.example-1', 'my-info@x.example-1', 'info@x.example', 10, 128 ), { key: 'mailPwAddress' }, 'a password cannot hold the address' );
same( mail.passwordProblem( 'Xinfo-secret-1', 'Xinfo-secret-1', 'info@x.example', 10, 128 ), { key: 'mailPwLocal' }, 'a password cannot hold the name before the @' );
same( [ mail.passwordProblem( 'Cleverword12345', 'Cleverword12346', 'a@x.example', 10, 128 ), mail.passwordProblem( 'Cleverword12345', 'Cleverword12345', 'a@x.example', 10, 128 ) ], [ { key: 'mailPwSame' }, null ], 'the two passwords must be the same' );
same( [ mail.lines( 'a@x.example, b@y.example;\n\n c@z.example ' ), mail.aliasTargets( [ 'a@x.example' ], 'b@y.example\nc@z.example' ) ], [ [ 'a@x.example', 'b@y.example', 'c@z.example' ], [ 'a@x.example', 'b@y.example', 'c@z.example' ] ], 'the addresses of an alias: ticked first, then typed' );
same( mail.dnsGroups( [ { key: 'mx', required: true }, { key: 'dmarc', required: false }, { key: 'spf', required: true } ] ).needed.map( ( r ) => r.key ), [ 'mx', 'spf' ], 'the needed records' );
same( mail.dnsGroups( [ { key: 'mx', required: true }, { key: 'dmarc', required: false } ] ).recommended.map( ( r ) => r.key ), [ 'dmarc' ], 'the recommended records' );
same( [ mail.dnsMode( null ), mail.dnsMode( { done: true } ), mail.dnsMode( { done: false, collapse: 'Show the records' } ), mail.dnsMode( { done: false, collapse: '' } ) ], [ 'none', 'done', 'folded', 'open' ], 'what the DNS tab draws' );
same( [ mail.recordTone( 'ok' ), mail.recordTone( 'wrong' ), mail.recordTone( 'missing' ), mail.recordTone( 'unchecked' ), mail.recordTone( 'none' ) ], [ 'ok', 'busy', 'busy', 'busy', 'off' ], 'the tone of a record state' );
same( [ mail.checkButton( 0, 1000, 'Check now', 'Wait' ), mail.checkButton( 1030, 1000, 'Check now', 'Wait' ) ], [ { disabled: false, label: 'Check now', ms: 0 }, { disabled: true, label: 'Wait', ms: 30500 } ], 'Check now works again when the gap has passed' );
const plan = ( over ) => ( { kind: 'ready', plan: Object.assign( { show: true, is_root: true, root_ready: true, room: true }, over ) } );
same( [ mail.planMode( plan( { show: false } ), {} ), mail.planMode( plan( { is_root: false, root_ready: false } ), {} ), mail.planMode( plan( { is_root: false } ), { mailboxes: [ 1 ] } ),
	mail.planMode( plan( { is_root: false } ), { mailboxes: [] } ), mail.planMode( plan( {} ), {} ), mail.planMode( plan( { room: false } ), {} ), mail.planMode( { kind: 'building', plan: plan( {} ).plan }, {} ) ],
	[ 'none', 'remove-later', 'remove-blocked', 'remove', 'add', 'full', 'list' ], 'what the plan block of a domain offers' );
same( mail.sentenceParts( 'Part of the %1$s plan of %2$s', 'Team' ), [ 'Part of the Team plan of ', '' ], 'the sentence is cut where the link goes' );
same( [ mail.canReveal( { reveal: true, email: 'a@x' }, null ), mail.canReveal( { reveal: false, email: 'a@x' }, null ), mail.canReveal( { reveal: true, email: 'a@x' }, { email: 'a@x', password: 'p' } ), mail.canReveal( { reveal: true, email: 'a@x' }, { email: 'b@x', password: 'p' } ) ],
	[ true, false, false, true ], 'a password can be shown once, and not while it is on screen' );
same( [ mail.revealed( { ok: true, data: { password: 'x' } } ), mail.revealed( { ok: true, data: { password: '' } } ), mail.revealed( { ok: false, status: 409, data: {} } ), mail.revealed( null ) ], [ true, false, false, null ].map( ( v ) => !! v ), 'a reveal that gave a password' );

// -- account details (account-logic.js) ------------------------------------------------------------------------
same( [ account.tabOf( 'account' ), account.tabOf( 'account/api-tokens' ), account.tabOf( 'account/' ) ], [ 'details', 'api-tokens', 'details' ], 'the tab of an account address' );
same( [ account.dataRoute( 'account/claude' ), account.dataRoute( 'support' ), account.dataRoute( 'account' ) ], [ 'account', 'support', 'account' ], 'every tab is read from the answer of account' );
same( [ account.activeTab( [ { slug: 'details' }, { slug: 'claude' } ], 'claude' ), account.activeTab( [ { slug: 'details' } ], 'claude' ), account.activeTab( [], 'x' ) ], [ 'claude', 'details', 'details' ], 'a tab the customer does not have falls back to the first' );
same( [ account.tabRoute( 'details' ), account.tabRoute( 'api-tokens' ) ], [ 'account', 'account/api-tokens' ], 'the address of a tab' );
const person = { first_name: 'Ann', last_name: 'Lee', display_name: 'Ann L', email: 'ann@example.org' };
same( account.accountFields( 'N1', person, { account_first_name: 'Anna' } ), { action: 'save_account_details', 'save-account-details-nonce': 'N1', account_first_name: 'Anna', account_last_name: 'Lee', account_display_name: 'Ann L', account_email: 'ann@example.org' }, 'the details form sends the name and email, the changed one replaced' );
same( Object.keys( account.accountFields( 'N1', person, { password_current: '', password_1: '', password_2: '' } ) ).filter( ( k ) => 0 === k.indexOf( 'password' ) ), [], 'empty password fields are not sent' );
same( Object.keys( account.accountFields( 'N1', person, { password_current: 'a', password_1: 'b', password_2: 'b' } ) ).filter( ( k ) => 0 === k.indexOf( 'password' ) ), [ 'password_current', 'password_1', 'password_2' ], 'filled password fields are sent' );
same( [ account.reloadsPage( { password_1: 'x' } ), account.reloadsPage( { account_email: 'a@b.c' } ), account.reloadsPage( null ) ], [ true, false, false ], 'only a new password ends the page\'s nonces' );
same( account.createFields( { field: 'beltoft_api_token' }, 'N', 'CI', 'read', '123456' ), { beltoft_api_token: 'create', _wpnonce: 'N', token_name: 'CI', token_scope: 'read' }, 'a token without full access sends no code' );
same( account.createFields( { field: 'beltoft_api_token' }, 'N', 'CI', 'full', '123456' ), { beltoft_api_token: 'create', _wpnonce: 'N', token_name: 'CI', token_scope: 'full', token_secret: '123456' }, 'a full access token sends the emailed code' );
same( [ account.needsCode( 'full' ), account.needsCode( 'read' ), account.needsCode( 'actions' ) ], [ true, false, false ], 'only full access asks for the code' );
same( account.tokenFields( { field: 'f' }, 'revoke', 'N', { token_uuid: 'u' } ), { f: 'revoke', _wpnonce: 'N', token_uuid: 'u' }, 'the revoke form' );
same( account.freeFields( 7, 'a.example', 'N' ), { beltoft_licenses_free_site: '1', license_id: '7', domain: 'a.example', _wpnonce: 'N' }, 'the free-this-site form' );
same( [ account.outcome( { errors: [ 'Your current password is incorrect.' ], messages: [] }, 'wc' ), account.outcome( { errors: [], messages: [ 'Account details changed successfully.' ] }, 'wc' ), account.outcome( { errors: [], messages: [] }, 'wc' ) ],
	[ { ok: false, text: 'Your current password is incorrect.', expired: false }, { ok: true, text: 'Account details changed successfully.', expired: false }, { ok: false, text: '', expired: true } ], 'a WooCommerce reply: the server\'s error or message, and a reply that says nothing is an expired page' );
same( [ account.outcome( { flash: { kind: 'done', text: 'The token was revoked.' } }, 'flash' ), account.outcome( { flash: { kind: 'fail', text: 'That token was not found.' } }, 'flash' ), account.outcome( { flash: null }, 'flash' ) ],
	[ { ok: true, text: 'The token was revoked.', expired: false }, { ok: false, text: 'That token was not found.', expired: false }, { ok: false, text: '', expired: true } ], 'the token page\'s line' );
same( [ account.freshCommand( 'claude mcp add x YOUR_TOKEN', 'claude mcp add x YOUR_TOKEN' ), account.freshCommand( 'claude mcp add x $(YOUR_TOKEN)', 'claude mcp add x "Basic abc"' ), account.freshCommand( 't', '' ) ], [ '', 'claude mcp add x "Basic abc"', '' ], 'the command that holds a new token is told from the template' );
same( account.languageLinks( [ { code: 'en', label: 'English', url: '/en/a/account/' }, { code: 'da', label: 'Dansk', url: '/da/b/account/' } ], 'en', 'claude' ).map( ( l ) => [ l.code, l.current, l.href ] ),
	[ [ 'en', true, '/en/a/account/claude/' ], [ 'da', false, '/da/b/account/claude/' ] ], 'the language links keep the tab' );
same( account.languageLinks( [ { code: 'da', label: 'Dansk', url: '/da/b/account/' } ], 'en', 'details' )[ 0 ].href, '/da/b/account/', 'the first tab has no tab in its address' );
same( [ account.switchValue( true ), account.switchValue( false ) ], [ '0', '1' ], 'the Claude switch asks for the opposite' );
same( [ account.supportOffer( { tickets: 'https://x/t' } ), account.supportOffer( { tickets: '' } ), account.supportOffer( null ) ], [ { tickets: true }, { tickets: false }, { tickets: false } ], 'the ticket button is offered only with an address' );

// -- the step Review and pay (pay-logic.js) -----------------------------------------------------------------------

{
	const pay = require( plugin + 'assets/v2/pay-logic.js' );
	const win = {};
	const other = {};
	const o = 'https://a.test';
	const msg = ( data, origin, source ) => pay.read( { origin: origin || o, source: source || win, data }, o, win );

	same( [ pay.canFrame( { framed: true, src: o + '/en/checkout/?bs_embed=1', url: o + '/en/checkout/' }, o ), pay.canFrame( { framed: false, src: o + '/x', url: o + '/x' }, o ), pay.canFrame( { framed: true, src: 'https://evil.test/x', url: o + '/x' }, o ), pay.canFrame( { framed: true, src: 'javascript:alert(1)', url: o + '/x' }, o ), pay.canFrame( null, o ), pay.canFrame( { framed: true, src: '', url: o }, o ) ], [ true, false, false, false, false, false ], 'the frame is used only for an address of this site that the server cleared' );
	same( msg( { bsEmbed: 1, endpoint: 'order-received', order: 41 } ), { endpoint: 'order-received', height: 0, order: 41, step: '', state: '', notices: [] }, 'the order received message is read' );
	same( msg( { bsEmbed: 1, endpoint: 'order-received', order: 41 }, 'https://evil.test' ), null, 'another origin is never heard' );
	same( msg( { bsEmbed: 1, endpoint: 'order-received', order: 41 }, o, other ), null, 'another window is never heard' );
	same( msg( { endpoint: 'order-received', order: 41 } ), null, 'a message without the mark is not ours' );
	same( msg( { bsEmbed: 1, endpoint: 'checkout', height: 99999, order: -3 } ), { endpoint: 'checkout', height: 6000, order: 0, step: '', state: '', notices: [] }, 'height bounded, a bad order is none' );
	same( [ pay.outcome( msg( { bsEmbed: 1, endpoint: 'order-received', order: 41 } ) ), pay.outcome( msg( { bsEmbed: 1, endpoint: 'order-received', height: 300 } ) ), pay.outcome( msg( { bsEmbed: 1, endpoint: 'checkout', height: 300 } ) ), pay.outcome( msg( { bsEmbed: 1, endpoint: 'order-pay', height: 300 } ) ), pay.outcome( msg( { bsEmbed: 1, endpoint: 'orders' } ) ), pay.outcome( null ) ], [ 'placed', 'size', 'size', 'size', 'ignore', 'ignore' ], 'only the order received page with an order number ends the step; the 3-D Secure page keeps the frame' );
	same( [ pay.outcome( msg( { bsEmbed: 1, endpoint: 'checkout', step: 'billing', notices: [ { text: ' Enter your VAT number. ' } ] } ) ), pay.outcome( msg( { bsEmbed: 1, endpoint: 'checkout', step: 'payment', height: 200 } ) ) ], [ 'billing', 'size' ], 'the billing step of the checkout is never shown in the frame' );
	same( [ pay.outcome( msg( { bsEmbed: 1, endpoint: 'checkout', state: 'submitting' } ) ), pay.outcome( msg( { bsEmbed: 1, endpoint: 'checkout', state: 'idle' } ) ), pay.outcome( msg( { bsEmbed: 1, endpoint: 'checkout', state: 'x', height: 100 } ) ), pay.outcome( msg( { bsEmbed: 1, endpoint: 'orders', state: 'submitting' } ) ) ], [ 'state', 'state', 'size', 'ignore' ], 'a submit state of the checkout is its own outcome, a made-up state is none' );
	same( [ pay.backAllowed( true ), pay.backAllowed( false ), pay.backAllowed( undefined ) ], [ false, true, true ], 'Back is off only while a payment is submitted' );
	same( [ pay.popAction( false, false ), pay.popAction( true, true ), pay.popAction( true, false ) ], [ 'ignore', 'stay', 'close' ], 'browser Back closes the step, stays while paying, is ignored when the step is gone' );
	same( [ pay.closeMode( true ), pay.closeMode( false ), pay.closeMode( undefined ), pay.LATE_MS ], [ 'hide', 'remove', 'remove', 90000 ], 'after a submit the frame is hidden and listened to for 90 s' );
	same( [ pay.startCheck( true, 'Payment in progress.' ), pay.startCheck( false, 'Payment in progress.' ), pay.startCheck( true, undefined ), pay.startCheck( undefined, 'x' ) ], [ { refused: true, text: 'Payment in progress.' }, { refused: false, text: '' }, { refused: true, text: '' }, { refused: false, text: '' } ], 'a step that waits for its payment refuses a second step with its own sentence' );
	same( msg( { bsEmbed: 1, endpoint: 'checkout', step: 'billing', notices: [ { text: 'Enter your VAT number.' }, 'Bad', 5, { text: '' } ] } ).notices, [ 'Enter your VAT number.', 'Bad' ], 'the errors the checkout printed are read as text' );
	same( [ pay.billingComplete( { billing: { complete: true } } ), pay.billingComplete( { billing: { complete: 'yes' } } ), pay.billingComplete( {} ), pay.billingComplete( null ), pay.billingLine( { billing: { lines: [ 'A B', '', 'Street 1', '8000 Aarhus', 'Denmark' ] } } ), pay.billingLine( {} ) ], [ true, false, false, false, 'A B, Street 1, 8000 Aarhus, Denmark', '' ], 'complete only when the server says so; the address line' );
	same( [ pay.failAfter( 0, 5000 ), pay.failAfter( 1000, 2000 ), pay.failAfter( 1000, 9000 ) ], [ 10000, 5000, 0 ], 'a silent frame waits at least 6 s after the order received page was reached' );
	same( [ pay.target( { route: 'servers/web-01' }, 'servers' ), pay.target( { route: '' }, 'servers' ), pay.target( null, 'databases' ), pay.target( { route: 'https://evil.test/x' }, 'servers' ), pay.target( { route: '../x' }, 'servers' ), pay.target( { route: 'a/b/c/d' }, 'servers' ) ], [ 'servers/web-01', 'servers', 'databases', 'servers', 'servers', 'servers' ], 'a plain dashboard route, else the list of the area' );
}

// -- the frame of a classic page (embed-logic.js) ---------------------------------------------------------------
{
	const win = {};
	const other = {};
	const good = { bsEmbed: 1, type: 'page', endpoint: 'add-payment-method', height: 640.4, notices: [ { kind: 'error', text: ' Bad card ' }, { kind: 'x', text: 'Saved' }, { text: '' }, null ] };
	same( embed.read( { origin: 'https://a.test', source: win, data: good }, 'https://a.test', win ), { endpoint: 'add-payment-method', height: 640, modalTop: -1, notices: [ { kind: 'error', text: 'Bad card' }, { kind: 'ok', text: 'Saved' } ] }, 'a message of the own origin and the own frame is read' );
	same( embed.read( { origin: 'https://evil.test', source: win, data: good }, 'https://a.test', win ), null, 'another origin is never heard' );
	same( embed.read( { origin: 'https://a.test', source: other, data: good }, 'https://a.test', win ), null, 'another window of the same origin is never heard' );
	same( embed.read( { origin: 'https://a.test', source: win, data: Object.assign( {}, good, { bsEmbed: 2 } ) }, 'https://a.test', win ), null, 'a message without the mark is not ours' );
	same( embed.read( { origin: 'https://a.test', source: win, data: 'page' }, 'https://a.test', win ), null, 'a string is not a message' );
	same( embed.read( { origin: 'https://a.test', source: null, data: good }, 'https://a.test', null ), null, 'no frame window, no message' );
	same( [ embed.read( { origin: 'https://a.test', source: win, data: { bsEmbed: 1, type: 'page', endpoint: 'x', height: 99999 } }, 'https://a.test', win ).height, embed.read( { origin: 'https://a.test', source: win, data: { bsEmbed: 1, type: 'page', endpoint: 'x', height: 'tall' } }, 'https://a.test', win ).height ], [ 6000, 0 ], 'the height is bounded and a bad one is no height' );
	same( [ embed.left( { endpoint: 'add-payment-method' }, 'add-payment-method' ), embed.left( { endpoint: 'payment-methods' }, 'add-payment-method' ), embed.left( { endpoint: '' }, 'security' ), embed.left( null, 'security' ) ], [ false, true, false, false ], 'the form is finished when the page is another account page' );
	same( [ embed.scrollModal( -1, 40 ), embed.scrollModal( 40, 40 ), embed.scrollModal( 40, -1 ), embed.scrollModal( 40, 90 ) ], [ true, false, false, true ], 'a modal that opens or moves is scrolled into view' );
	same( [ embed.base( 'https://a.test/en/my-account/security/?bs_embed=1' ), embed.base( '/da/min-konto/add-payment-method/' ), embed.base( '' ) ], [ '/en/my-account/', '/da/min-konto/', '' ], 'the account base is the path without the endpoint' );
	same( [ embed.strayed( '/en/my-account/security/', '/en/my-account/' ), embed.strayed( '/en/cart/', '/en/my-account/' ), embed.strayed( null, '/en/my-account/' ), embed.strayed( 'about:blank', '/en/my-account/' ), embed.strayed( '/x/', '' ) ], [ false, true, true, false, false ], 'a frame off the account pages (or unreadable) has strayed' );
	same( [ embed.silent( 0, 0 ), embed.silent( 100, 200 ), embed.silent( 300, 200 ) ], [ true, true, false ], 'a page is silent when no message came since the previous load' );
}

// -- billing (bill-logic.js) -----------------------------------------------------------------------------------
same( bill.freshNotices( [ { kind: 'ok', text: 'Confirm your email.' }, { kind: 'ok', text: 'Your subscription has been cancelled.' } ], [ 'Confirm your email.' ] ), [ { kind: 'ok', text: 'Your subscription has been cancelled.' } ], 'a notice the page keeps showing is not the answer' );
same( [ bill.rereadable( true, false ), bill.rereadable( false, true ), bill.rereadable( false, false ) ], [ true, true, false ], 'a link the shop answered itself (an action address) is never read again' );
same( [ bill.withoutLabel( 'Next payment 03/10/2027', 'Next payment' ), bill.withoutLabel( '03/10/2027', 'Next payment' ), bill.withoutLabel( 'Next payment', 'Next payment' ) ], [ '03/10/2027', '03/10/2027', 'Next payment' ], 'a cell does not repeat its heading' );
same( [ bill.orderPage( 1 ), bill.orderPage( 3 ), bill.parts( 'billing/orders/p2' ) ], [ 'billing/orders', 'billing/orders/p3', { tab: 'orders', id: '', kind: 'tab' } ], 'the pages of the order list' );
same( [ bill.parts( 'billing' ), bill.parts( 'billing/orders' ), bill.parts( 'billing/subscriptions/12' ), bill.parts( 'billing/orders/7' ), bill.parts( 'billing/payment-methods/add' ) ],
	[ { tab: '', id: '', kind: 'tab' }, { tab: 'orders', id: '', kind: 'tab' }, { tab: 'subscriptions', id: '12', kind: 'subscription' }, { tab: 'orders', id: '7', kind: 'order' }, { tab: 'payment-methods', id: '', kind: 'add' } ], 'what a billing address names' );
same( [ bill.rowTitle( { name: 'Server', number: '5' }, 'Order #%s' ), bill.rowTitle( { number: '5' }, 'Order #%s' ), bill.rowTitle( null, 'x' ) ], [ 'Server', 'Order #5', '' ], 'the title a list row stands for' );
same( bill.rowOf( { name: 'billing', data: { pane: { rows: [ { route: 'billing/orders/5', number: '5' } ], ended: [ { route: 'billing/subscriptions/9', name: 'Old' } ] } } }, 'billing/subscriptions/9' ).name, 'Old', 'an ended subscription is found in the list on screen' );
same( bill.rowOf( null, 'x' ), null, 'no list on screen, no row' );
same( bill.reply( [ { kind: 'error', text: 'Bad.', id: 'billing_city' }, { kind: 'ok', text: 'Fine.', id: '' } ], 'https://x.test/a/', true ), { url: 'https://x.test/a/', text: 'Bad. Fine.', error: true, errors: { billing_city: 'Bad.' }, ok: true }, 'the notices of a followed answer' );
same( [ bill.leaves( { url: 'https://x.test/checkout/', text: '' }, 'https://x.test/credit/' ), bill.leaves( { url: 'https://x.test/credit/', text: '' }, 'https://x.test/credit' ), bill.leaves( { url: 'https://x.test/checkout/', text: 'Refused.' }, 'https://x.test/credit/' ) ], [ true, false, false ], 'a top-up leaves for the checkout only when it said nothing' );
same( [ bill.outcome( { error: true, ok: true } ), bill.outcome( { error: false, ok: false } ), bill.outcome( { error: false, ok: true, text: 'Your order was cancelled.' } ), bill.outcome( { error: false, ok: true, text: '' } ) ], [ 'refused', 'refused', 'done', 'unread' ], 'a followed link is refused on an error notice' );
same( [ bill.saved( { ok: true, error: false, url: 'https://x.test/addresses/' }, 'https://x.test/addresses/billing/' ), bill.saved( { ok: true, error: true, url: 'https://x.test/addresses/' }, 'https://x.test/addresses/billing/' ), bill.saved( { ok: true, error: false, url: 'https://x.test/addresses/billing/?x=1' }, 'https://x.test/addresses/billing' ) ], [ true, false, false ], 'an address was saved when the classic handler sent the customer on' );
same( [ bill.inPlace( { mode: 'get', url: 'u' } ), bill.inPlace( { mode: 'open', url: 'u' } ), bill.inPlace( { mode: 'get', url: '' } ), bill.dangerous( { key: 'cancel' } ), bill.dangerous( { key: 'reactivate' } ) ], [ true, false, false, true, false ], 'which actions are followed here and which are asked about' );
same( [ bill.fieldKind( { kind: 'state' }, { DK: [ { value: 'a' } ] }, 'DK' ), bill.fieldKind( { kind: 'state' }, { DK: [ { value: 'a' } ] }, 'SE' ), bill.fieldKind( { kind: 'country' }, {}, 'DK' ), bill.fieldKind( { kind: 'textarea' }, {}, 'DK' ), bill.fieldKind( { kind: 'text' }, {}, 'DK' ) ],
	[ 'select', 'input', 'select', 'textarea', 'input' ], 'how a field is drawn for the country' );
same( [ bill.keepState( 'a', { DK: [ { value: 'a' } ] }, 'DK' ), bill.keepState( 'a', { DK: [ { value: 'a' } ] }, 'SE' ) ], [ 'a', '' ], 'a state is kept only when the new country has it' );
same( bill.addressBody( [ { key: 'billing_city', kind: 'text' }, { key: 'billing_optin', kind: 'checkbox' }, { key: 'billing_x', kind: 'text' } ], { billing_city: 'Aarhus', billing_optin: false }, 'n1' ),
	{ action: 'edit_address', 'woocommerce-edit-address-nonce': 'n1', billing_city: 'Aarhus', billing_x: '' }, 'the body of the classic address form' );
same( [ bill.fieldOfError( { billing_city: 'x', other: 'y' }, [ 'billing_city' ] ), bill.firstAmount( [ { value: '10' } ] ), bill.firstAmount( [] ) ], [ [ 'billing_city' ], '10', 'custom' ], 'a refusal goes to its field; the top-up starts on the first amount' );
same( [ bill.renewBody( { id: 4, nonce: 'k' }, true ), bill.renewResult( { is_manual: 'no' }, true ), bill.renewResult( { is_manual: 'yes' }, true ), bill.renewResult( null, true ) ],
	[ { action: 'wcs_enable_auto_renew', security: 'k', subscription_id: '4' }, 'done', 'refused', 'refused' ], 'the auto-renew switch as the classic call sends it' );
same( [ bill.topupBody( { topup_nonce: 'n', topup_action: 'bgca_topup' }, 'custom', '25' ), bill.topupBody( { topup_nonce: 'n', topup_action: 'bgca_topup' }, '10', '' ), bill.codeBody( { code_nonce: 'c', code_action: 'bgca_attach' }, 'ABC' ) ],
	[ { _wpnonce: 'n', bgca_amount: 'custom', bgca_topup: '1', bgca_custom: '25' }, { _wpnonce: 'n', bgca_amount: '10', bgca_topup: '1' }, { _wpnonce: 'c', bgca_code: 'ABC', bgca_attach: '1' } ], 'the top-up and code forms' );
same( [ bill.methodOffers( { default: false, make: 'u', delete: 'd', needed: '' } ), bill.methodOffers( { default: true, make: 'u', delete: '', needed: 'In use' } ) ], [ { makeDefault: true, remove: true, stays: false }, { makeDefault: false, remove: false, stays: true } ], 'what a saved method offers' );
same( [ bill.renewKey( { on: true } ), bill.renewKey( null ), bill.actionsFor( { related: { 3: [ 1 ] } }, 3 ), bill.actionsFor( null, 3 ) ], [ 'bOn', 'bOff', [ 1 ], [] ], 'small helpers' );
// -- backup storage (storage-logic.js) -------------------------------------------------------------------------
same( [ storage.tabOf( 'storage/a' ), storage.tabOf( 'storage/a/snapshots' ), storage.dataRoute( 'storage/a/snapshots' ) ], [ 'overview', 'snapshots', 'storage/a' ], 'the tab and the data route of a box address' );
same( storage.rowOf( { name: 'storage', data: { rows: [ { route: 'storage/a', name: 'Backup 1 TB' } ] } }, 'storage/a' ).name, 'Backup 1 TB', 'a box opened from the list is named at once' );
same( [ storage.rowOf( { name: 'servers', data: { rows: [ { route: 'storage/a', name: 'A' } ] } }, 'storage/a' ), storage.rowOf( null, 'x' ) ], [ null, null ], 'no list on screen, no name' );
same( [ storage.wait( { name: 'storage' } ), storage.wait( { name: 'storage_box', live: { head: { busy: true } } } ), storage.wait( { name: 'storage_box', live: { head: { group: 'getting-ready' } } } ),
	storage.wait( { name: 'storage_box', live: { head: { group: 'ready' } } } ), storage.wait( { name: 'storage_box' } ) ], [ 0, 5000, 5000, 0, 0 ], 'a box is read again by itself only while a task runs or it is set up' );
same( [ storage.mode( null ), storage.mode( { set_up: false } ), storage.mode( { set_up: true, off: true } ), storage.mode( { set_up: true, off: false } ) ], [ 'setup', 'setup', 'off', 'on' ], 'what a tab of a box draws' );
same( [ storage.headStatus( { badge: 'Active', tone: 'ok' } ), storage.headStatus( null ) ], [ { tone: 'ok', text: 'Active' }, { tone: 'off', text: '' } ], 'the state in the head is the server\'s word' );
same( [ storage.accessArgs( { ssh: true } ), storage.accessArgs( { ssh: false, smb: true, webdav: false } ), storage.accessArgs( { ssh: 'x' } ) ], [ { ssh: '1' }, { ssh: '0', smb: '1', webdav: '0' }, {} ], 'the access form sends 1 or 0 for the switches it has' );
same( storage.planArgs( 'day', 3 ), { every: 'day', hour: '3' }, 'the snapshot plan sends text, as the classic form does' );
const planWords = { off: 'Off', day: 'Every day', week: 'Every week', month: 'Every month', hour: 'at hour (UTC)' };
same( [ storage.planRows( { every: 'off', hour: 3 }, planWords ), storage.planRows( { every: 'week', hour: 5 }, planWords ), storage.planRows( null, planWords ), storage.planRows( { every: 'year', hour: 1 }, planWords ) ],
	[ [ { label: '', value: 'Off' } ], [ { label: '', value: 'Every week' }, { label: 'at hour (UTC)', value: '5' } ], [ { label: '', value: 'Off' } ], [ { label: '', value: 'Off' } ] ], 'the plan as rows, the hour under its classic label' );

// -- dedicated servers (ded-logic.js) --------------------------------------------------------------------------
same( [ ded.tabOf( 'dedicated/a' ), ded.tabOf( 'dedicated/a/network' ), ded.dataRoute( 'dedicated/a/network' ) ], [ 'overview', 'network', 'dedicated/a' ], 'the tab and the data route of a dedicated server address' );
same( ded.rowOf( { name: 'dedicated', data: { rows: [ { route: 'dedicated/a', name: 'web-1' } ] } }, 'dedicated/a' ).name, 'web-1', 'a server opened from the list is named at once' );
same( [ ded.rowOf( { name: 'storage', data: { rows: [ { route: 'dedicated/a', name: 'A' } ] } }, 'dedicated/a' ), ded.rowOf( null, 'x' ) ], [ null, null ], 'no list on screen, no name' );
same( [ ded.wait( { name: 'dedicated' } ), ded.wait( { name: 'dedicated_server', live: { head: { busy: true } } } ), ded.wait( { name: 'dedicated_server', live: { head: { group: 'getting-ready' } } } ),
	ded.wait( { name: 'dedicated_server', live: { head: { group: 'ready' } } } ) ], [ 0, 5000, 5000, 0 ], 'a server is read again by itself only while a task runs or it is set up' );
same( [ ded.controlsMode( { controls: true } ), ded.controlsMode( { controls: false } ), ded.controlsMode( null ) ], [ 'controls', 'unavailable', 'unavailable' ], 'the controls are drawn only for a delivered server' );
same( [ ded.fresh( null, 5, 1000 ), ded.fresh( { id: 5, at: 1000 }, 5, 20999 ), ded.fresh( { id: 5, at: 1000 }, 5, 21000 ), ded.fresh( { id: 6, at: 1000 }, 5, 1500 ) ], [ false, true, false, false ], 'a read of the controls is reused for twenty seconds, for the same server' );
same( [ ded.needsCode( { status: 403, data: { code: 'step_up' } } ), ded.needsCode( { status: 403, data: { code: 'other' } } ), ded.needsCode( { status: 409, data: { code: 'step_up' } } ), ded.needsCode( null ) ], [ true, false, false, false ], 'only a refusal that asks for the emailed code is asked again with it' );
same( [ ded.rescueMode( null ), ded.rescueMode( { active: false } ), ded.rescueMode( { active: true, password: false } ), ded.rescueMode( { active: true, password: true } ) ], [ 'none', 'off', 'on', 'on-password' ], 'what the rescue part draws' );
same( [ ded.powerStep( { code: true } ), ded.powerStep( { code: false } ), ded.powerStep( null ) ], [ 'dedicated_power', '', '' ], 'a hardware reset and the power button ask for the code' );
same( ded.newRule(), { name: '', ip_version: 'ipv4', src_ip: '', dst_ip: '', src_port: '', dst_port: '', protocol: 'tcp', tcp_flags: '', action: 'accept' }, 'a new firewall rule is IPv4 TCP accept' );
same( ded.firewallBody( 'active', [ { name: 'ssh', ip_version: 'ipv4', src_ip: '', dst_ip: '203.0.113.1', src_port: '1024', dst_port: '22', protocol: 'tcp', tcp_flags: 'syn', action: 'accept', extra: 'x' }, { name: null } ] ).input,
	[ { name: 'ssh', ip_version: 'ipv4', src_ip: '', dst_ip: '203.0.113.1', src_port: '1024', dst_port: '22', protocol: 'tcp', tcp_flags: 'syn', action: 'accept' },
		{ name: '', ip_version: '', src_ip: '', dst_ip: '', src_port: '', dst_port: '', protocol: '', tcp_flags: '', action: '' } ], 'a firewall rule keeps every field the server knows and nothing else' );
same( [ ded.rdnsStart( { ipv4: [ '203.0.113.7', '203.0.113.8' ] } ), ded.rdnsStart( { ipv4: [] } ), ded.rdnsStart( null ) ], [ '203.0.113.7', '', '' ], 'the reverse DNS form starts with the first IPv4 address' );
same( [ ded.reinstallMode( { state: 'running', images: [ 1 ] }, { phrase: { send: 'a' } } ), ded.reinstallMode( { state: '', images: [] }, { phrase: { send: 'a' } } ), ded.reinstallMode( { state: '', images: [ 1 ] }, { phrase: null } ),
	ded.reinstallMode( { state: 'failed', images: [ 1 ] }, { phrase: { send: 'a' } } ), ded.reinstallMode( { state: '', images: [ 1 ] }, { phrase: { send: 'a' } } ) ], [ 'running', 'unavailable', 'unavailable', 'failed', 'form' ], 'what the Reinstall tab draws' );
same( ded.systemOptions( [ { value: 'Debian-12.tar.gz', name: 'Debian', logo: { url: 'u' }, versions: [ { value: 'a', label: '12' }, { value: 'b', label: '11' } ], line: '12' }, { value: 'Alma-9.tar.gz', name: 'Alma', logo: null, versions: [], line: '9' } ] ).map( ( o ) => [ o.label, o.note ] ),
	[ [ 'Debian', '' ], [ 'Alma', '9' ] ], 'a family with versions shows the select, a single system its version line' );
// -- ssl, licences, apps ---------------------------------------------------------------------------------------
same( [ apps.rowRoute( { route: 'apps/a' }, { open: { route: 'odoowoo' } } ), apps.rowRoute( { route: 'apps/a' }, { open: { route: '' } } ), apps.rowRoute( { route: 'apps/a' }, undefined ), apps.rowRoute( {}, null ) ], [ 'odoowoo', 'apps/a', 'apps/a', '' ], 'the name of an app leads where its Open button leads when that is a page of the dashboard' );
same( [ ssl.dataRoute( 'ssl/a/validation' ), lic.dataRoute( 'licences/a' ), apps.dataRoute( 'apps/a/x' ) ], [ 'ssl/a', 'licences/a', 'apps/a' ], 'the data route is the first two segments' );
same( [ ssl.rowOf( { name: 'ssl_list', data: { rows: [ { route: 'ssl/a', name: 'a.example' } ] } }, 'ssl/a' ).name, ssl.rowOf( { name: 'x', data: {} }, 'ssl/a' ), lic.rowOf( null, 'x' ), apps.rowOf( { name: 'apps_list', data: { rows: [ { route: 'apps/a', name: 'A' } ] } }, 'apps/a' ).name ], [ 'a.example', null, null, 'A' ], 'a row of the list names the page at once' );
same( [ ssl.wait( { name: 'ssl_page', live: { head: { progress: { phase: 'running' } } } } ), ssl.wait( { name: 'ssl_page', live: { head: {} } } ), lic.wait( { name: 'licences_page', live: { head: { progress: { phase: 'queued' } } } } ),
	apps.wait( { name: 'apps_page', live: { head: { progress: { phase: 'done' } } } } ), apps.wait( { name: 'apps_list' } ) ], [ 5000, 0, 5000, 0, 0 ], 'a page is read again by itself only while a job runs' );
same( [ ssl.headStatus( { badge: 'Active', tone: 'ok' } ), lic.headStatus( null ), apps.headStatus( { badge: 'Ready' } ) ], [ { tone: 'ok', text: 'Active' }, { tone: 'off', text: '' }, { tone: 'off', text: 'Ready' } ], 'the state in the head is the server\'s word' );
same( [ ssl.fileName( 'a b.example.com', '.key' ), ssl.fileName( '', '.p12' ) ], [ 'a_b.example.com.key', 'certificate.p12' ], 'a saved file is named after the certificate' );
same( [ ssl.keyAnswer( { ok: true, data: { key: 'K' } }, 'key' ), ssl.keyAnswer( { ok: true, data: { pkcs12: 'P', password: 'pw' } }, 'pkcs12' ), ssl.keyAnswer( { ok: false, status: 409, data: {} }, 'key' ), ssl.keyAnswer( { ok: false, status: 400, data: { message: 'No.' } }, 'key' ) ],
	[ { ok: true, value: 'K', password: '' }, { ok: true, value: 'P', password: 'pw' }, { gone: true }, { message: 'No.' } ], 'what the key route answered' );
same( [ ssl.partPath( 'cert' ), ssl.partPath( 'key' ) ], [ 'ssl-certificate?part=cert', '' ], 'only the three public parts are pulled' );
same( [ ssl.changeControls( { multi: true }, 'email' ), ssl.changeControls( { multi: false }, 'email' ), ssl.changeControls( { multi: false }, 'dns' ) ], [ { name: true, approver: false }, { name: false, approver: true }, { name: false, approver: false } ], 'the controls of the change form' );
same( [ ssl.changeArgs( { multi: false }, 'email', '', 'a@x.example' ), ssl.changeArgs( { multi: true }, 'dns', 'x.example', 'a@x.example' ) ], [ { method: 'email', approver: 'a@x.example' }, { method: 'dns', name: 'x.example' } ], 'what the change form sends' );
same( [ ssl.guideMode( { done: true } ), ssl.guideMode( null ), ssl.recordTone( 'ok' ), ssl.recordTone( 'missing' ), ssl.recordTone( 'none' ) ], [ 'done', 'open', 'ok', 'busy', 'off' ], 'the guide and the record tones' );
same( [ lic.sources( { own: [ { value: '1.2.3.4', label: 'S' } ] }, 'Other' ).map( ( o ) => o.value ), lic.needsAddress( 'other' ), lic.needsAddress( '1.2.3.4' ) ], [ [ '1.2.3.4', 'other' ], true, false ], 'the sources of a new address' );
same( [ lic.problem( 'other', ' ' ), lic.problem( 'other', '1.2.3.4' ), lic.problem( '1.2.3.4', '' ), lic.moveArgs( 'other', ' 1.2.3.4 ' ), lic.moveArgs( '5.6.7.8', 'x' ) ], [ 'licNoIp', '', '', { source: 'other', ip: '1.2.3.4' }, { source: '5.6.7.8', ip: '' } ], 'the change of a licence address' );
same( [ apps.asJson( 'https://x.test/open' ), apps.asJson( 'https://x.test/open?a=1' ) ], [ 'https://x.test/open?format=json', 'https://x.test/open?a=1&format=json' ], 'the open route is asked for JSON, no nonce in the address' );
same( [ apps.openTarget( null, 'n' ), apps.openTarget( { internal: true, route: 'odoowoo' }, 'n' ), apps.openTarget( { internal: true, route: '', url: 'https://x.test/c' }, 'n' ), apps.openTarget( { internal: false, url: '/wp-json/x/open' }, 'n' ), apps.openTarget( { internal: false, url: 'https://other.test/open' }, 'n' ), apps.openTarget( { internal: false, url: '//other.test/open' }, 'n' ), apps.openTarget( { internal: false, url: '/\\other.test/open' }, 'n' ) ],
	[ null, { route: 'odoowoo' }, { href: 'https://x.test/c' }, { call: '/wp-json/x/open?format=json', external: true }, { href: 'https://other.test/open', external: true }, { href: '//other.test/open', external: true }, { href: '/\\other.test/open', external: true } ], 'where an Open button leads' );
// -- domains: zone file import, domain claims, transfer steps ----------------------------------------------------
same( [ dom.zoneFileProblem( { size: 200000, name: 'a.txt', type: 'text/plain' }, null ), dom.zoneFileProblem( { size: 10, name: 'a.png', type: 'image/png' }, null ), dom.zoneFileProblem( { size: 10, name: 'a.exe', type: '' }, null ),
	dom.zoneFileProblem( { size: 10, name: 'zone', type: '' }, null ), dom.zoneFileProblem( { size: 10, name: 'a.zone', type: 'text/plain' }, 'x\u0001y' ), dom.zoneFileProblem( { size: 10, name: 'a.zone', type: 'text/plain' }, '$ORIGIN x.' ) ],
	[ 'zoneTooLarge', 'zoneNotText', 'zoneNotText', '', 'zoneNotText', '' ], 'a zone file is refused for size, kind and binary content, as the classic scripts do' );
same( [ dom.importChanges( { sets: [ { status: 'same' }, { status: 'new' }, { status: 'replace' } ] } ), dom.importChanges( { sets: [ { status: 'same' } ] } ), dom.importChanges( null ) ], [ 2, 0, 0 ], 'only a set that changes something counts' );
same( [ dom.claimFinished( { status: 'consumed' } ), dom.claimFinished( { status: 'pending' } ), dom.claimValid( { id: 3, status: 'pending' } ), dom.claimValid( { id: '3', status: 'pending' } ), dom.claimValid( null ) ], [ true, false, true, false, false ], 'which claims are shown' );
const claim = { scan: [ { name: 'a', type: 'A', value: '1.1.1.1' } ], zone_file: { records: [ { name: 'A', type: 'a', value: '1.1.1.1' }, { name: 'mx', type: 'MX', value: 'mail.x.', priority: 10 } ] }, draft_records: [ { name: 'mx', type: 'MX', value: 'mail.x.', priority: 10 } ] };
same( dom.claimRows( claim ).map( ( x ) => x.row.name + ' ' + x.row.type ), [ 'a A', 'mx MX' ], 'a record that is in the scan, the file and the draft is listed once' );
same( [ dom.claimValue( { type: 'MX', priority: 10, value: 'mail.x.' } ), dom.claimValue( { type: 'SRV', priority: 1, weight: 2, port: 3, value: 't.x.' } ), dom.claimValue( { type: 'CAA', flag: 0, tag: 'issue', value: 'ca.x' } ), dom.claimValue( { type: 'A', value: '1.1.1.1' } ) ],
	[ '10 mail.x.', '1 2 3 t.x.', '0 issue ca.x', '1.1.1.1' ], 'the value of a row to bring over' );
same( [ dom.claimHost( { domain: 'x.com', txt_name: '_beltoft-verify.x.com' } ), dom.claimHost( { domain: 'x.com', txt_name: 'other' } ) ], [ '_beltoft-verify', 'other' ], 'the proof record name without the domain' );
const rows2 = dom.claimRows( claim );
same( [ dom.unsavedRows( rows2, {}, claim ).length, dom.unsavedRows( rows2, { [ rows2[ 0 ].key ]: true }, claim ), dom.chosenRows( rows2, { [ rows2[ 0 ].key ]: true } ).length ], [ 2, null, 1 ], 'the ticked rows are saved first unless they are the saved ones' );
same( [ dom.claimStep( { status: 'pending' } ), dom.claimStep( { status: 'verified' } ), dom.claimStep( { status: 'support' } ), dom.claimStep( { status: 'gone' } ) ], [ 'pending', 'verified', 'support', '' ], 'the block a claim draws' );
same( [ dom.transferForms( { step: 'review', dns_tab: 'DNS records' } ), dom.transferForms( { step: 'copy', waiting: true } ), dom.transferForms( { step: 'copy', waiting: false } ), dom.transferForms( { step: 'registry', registry: true } ), dom.transferForms( { step: 'registry', registry: false } ), dom.transferForms( null ) ],
	[ [ 'dnsLink' ], [ 'check' ], [], [ 'registry' ], [], [] ], 'which forms a transfer step draws' );
same( [ dom.codeProblem( '  ' ), dom.codeProblem( 'abc123' ) ], [ 'transferNeedCode', '' ], 'an empty transfer code is refused before the route is asked' );

// -- overview: activity log and menu counts ------------------------------------------------------------------------
const routesMap = { servers: 'servers', domains: 'domains', 'e-mail': 'email' };
same( [ ovl.routeFor( 'https://x.test/en/my-account/servers/web-1/', 7, routesMap ), ovl.routeFor( '/da/min-konto/domains/x-com/?a=1', 9, routesMap ), ovl.routeFor( 'https://x.test/en/my-account/e-mail/a/', 3, routesMap ),
	ovl.routeFor( 'https://x.test/en/my-account/licenses/', 3, routesMap ), ovl.routeFor( '', 3, routesMap ), ovl.routeFor( '/servers/x/', 0, routesMap ) ],
	[ 'servers/7', 'domains/9', 'email/3', '', '', '' ], 'a line of the log leads to the dashboard page of its service when the service has one' );
same( ovl.mergeDays( [ { day: 'a', label: 'Today', lines: [ 1 ] } ], [ { day: 'a', label: 'Today', lines: [ 2 ] }, { day: 'b', label: 'Yesterday', lines: [ 3 ] } ] ),
	[ { day: 'a', label: 'Today', lines: [ 1, 2 ] }, { day: 'b', label: 'Yesterday', lines: [ 3 ] } ], 'the next page continues the last day shown' );
same( [ ovl.pageUrl( 'https://x/activity', 8, 0, 0 ), ovl.pageUrl( 'https://x/activity', 20, 5, 99 ) ], [ 'https://x/activity?limit=8&service=0', 'https://x/activity?limit=20&service=5&before=99' ], 'the address of a page of the log' );
same( ovl.menuCounts( { servers: 2, domains: 0, email: 1 } ), { servers: 2, email: 1 }, 'a menu entry with no services has no number' );

// -- the New server page ---------------------------------------------------------------------------------------
const newPlans = [
	{ id: 10, product: 1, name: 'Small', note: '', stock: true, cores: 1, memory_mb: 2048, disk_gb: 20, payg: false, backups: true, specs: [ '1 vCPU', '2 GB RAM' ],
		texts: { price: 'P10', hourly: '', price_backups: 'P10', hourly_backups: '', summary: 'S10', summary_backups: 'S10b', backups_label: 'B10' } },
	{ id: 11, product: 1, name: 'Big', note: 'Fast', stock: false, cores: 4, memory_mb: 8192, disk_gb: 80, payg: true, backups: true, specs: [ '4 vCPU' ],
		texts: { price: 'C11', hourly: 'H11', price_backups: 'C11b', hourly_backups: 'H11b', summary: 'S11', summary_backups: 'S11b', backups_label: 'B11' } },
	{ id: 12, product: 1, name: 'Bigger', note: '', stock: true, cores: 8, memory_mb: 16384, disk_gb: 160, payg: false, backups: false, specs: [],
		texts: { price: 'P12', hourly: '', price_backups: 'P12', hourly_backups: '', summary: 'S12', summary_backups: '', backups_label: '' } }
];
const nd = { plans: newPlans, first: 10, query: { plan: 'plan', backups: 'bk', os: 'os', app: 'app', version: 'ver', name: 'nm', ssh_key: 'key' } };
same( order.startPlan( nd, '12' ), 12, 'the plan the address names is the start' );
same( order.startPlan( nd, '11' ), 10, 'a plan out of stock is not a start' );
same( order.startPlan( nd, '99' ), 10, 'an unknown plan is not a start' );
same( order.startPlan( nd, '' ), 10, 'no plan asked: the first that can be bought' );
same( order.startPlan( { plans: [], first: 0 }, '10' ), 0, 'nothing to buy' );
same( order.prefill( nd, '?plan=12&bk=1&os=9001&app=wordpress&ver=6&nm=web-01&key=ssh-ed25519+AAA' ),
	{ plan: 12, backups: true, os: '9001', app: 'wordpress', version: '6', name: 'web-01', ssh_key: 'ssh-ed25519 AAA' }, 'what an address pre-fills' );
same( order.prefill( nd, '' ), { plan: 10, backups: false, os: '', app: '', version: '', name: '', ssh_key: '' }, 'an address with nothing' );
same( order.prefill( nd, '?bk=&nm=%E0%A4%A' ).backups, false, 'an empty backups value is off and a broken escape is left out' );
same( order.fits( { cores: 2, memory_mb: 4096, disk_gb: 40 }, newPlans[ 0 ] ), false, 'a plan below the minimum' );
same( order.fits( { cores: 1, memory_mb: 2048, disk_gb: 20 }, newPlans[ 0 ] ), true, 'a plan at the minimum' );
same( order.fits( {}, newPlans[ 0 ] ), true, 'no minimum' );
const apps1 = { items: [
	{ none: true, app: '', value: '', min: {}, why: '' },
	{ none: false, app: 'odoo', value: 'v1', min: { cores: 2 }, why: 'needs Medium', versions: [ { value: 'v1' }, { value: 'v2' } ] },
	{ none: false, app: 'docker', value: 'd1', min: {}, why: '', versions: [ { value: 'd1' } ] }
] };
same( order.appView( apps1, newPlans[ 0 ], 'odoo' ).items.map( ( i ) => [ i.disabled, i.checked, i.why ] ), [ [ false, true, '' ], [ true, false, 'needs Medium' ], [ false, false, '' ] ], 'an app the plan is too small for is off and "No app" is chosen' );
same( order.appView( apps1, newPlans[ 2 ], 'odoo', 'v2' ).items.map( ( i ) => [ i.disabled, i.checked, i.value ] ), [ [ false, false, '' ], [ false, true, 'v2' ], [ false, false, 'd1' ] ], 'a plan that fits keeps the app and takes the version asked for' );
same( order.appView( apps1, newPlans[ 2 ], 'odoo', 'nope' ).items[ 1 ].value, 'v1', 'a version the app does not list is not taken' );
same( [ order.signature( apps1, newPlans[ 0 ] ), order.signature( apps1, newPlans[ 2 ] ), order.signature( null, newPlans[ 2 ] ) ], [ '010', '000', '' ], 'which tiles are off, as one string' );
const sys = { default: 9000, options: [ { id: 9000, family: 'debian-12' }, { id: 9001, family: 'ubuntu-24.04' } ] };
same( [ order.osFor( sys, '9001' ), order.osFor( sys, '9999' ), order.osFor( sys, '' ), order.osFor( null, '9001' ) ], [ 9001, 9000, 9000, 0 ], 'the system a plan offers for a wanted one' );
const fitOpts = [ { id: 1, family: 'ubuntu-22.04' }, { id: 2, family: 'ubuntu-24.04' }, { id: 3, family: 'debian-12' } ];
const fitTile = [ { value: '1' }, { value: '2' } ];
same( order.fitSystem( [ 'ubuntu-24.04' ], fitOpts, fitTile, '1' ), { take: '2', drop: false }, 'the tile holds a version the app does not run on but another version of the tile fits: that version is taken' );
same( order.fitSystem( [ 'debian-12' ], fitOpts, fitTile, '1' ), { take: '', drop: true }, 'no version of the tile fits: the app is dropped' );
same( order.fitSystem( [], fitOpts, fitTile, '1' ), { take: '', drop: false }, 'an app with no families runs on all: nothing' );
same( order.fitSystem( [ 'ubuntu-22.04', 'ubuntu-24.04' ], fitOpts, fitTile, '2' ), { take: '', drop: false }, 'the version already fits: nothing' );
same( [ order.texts( newPlans[ 1 ], false ), order.texts( newPlans[ 1 ], true ), order.texts( newPlans[ 2 ], true ) ],
	[ { price: 'C11', hourly: 'H11', summary: 'S11' }, { price: 'C11b', hourly: 'H11b', summary: 'S11b' }, { price: 'P12', hourly: '', summary: 'S12' } ], 'the texts follow the plan and the backups box; a plan without backups ignores it' );
same( order.cardLines( newPlans[ 1 ], false ), [ 'Fast', '4 vCPU', 'C11', 'H11' ], 'the lines of a plan card' );
same( order.appBody( '', null ), { app: '', version: '', tier: '', domain: '', zone: '', sub: '', own: '' }, 'no app, nothing else is sent' );
same( order.appBody( 'odoo', { app_version: 'v2', app_tier: 'pro', app_domain_mode: 'change', app_zone: 'example.com', app_sub: 'shop' } ),
	{ app: 'odoo', version: 'v2', tier: 'pro', domain: '1', zone: 'example.com', sub: 'shop', own: '' }, 'a domain on our name servers' );
same( order.appBody( 'odoo', { app_version: 'v2', app_domain_mode: 'own', app_own: 'shop.example.org', app_zone: 'x' } ),
	{ app: 'odoo', version: 'v2', tier: '', domain: 'own', zone: '', sub: '', own: 'shop.example.org' }, 'the own domain' );
same( order.appBody( 'odoo', { app_version: 'none', app_domain_mode: 'none', app_zone: 'x' } ).version, '', 'no version is sent as none' );
same( order.orderBody( { plan: 12, backups: false, os: 9001, name: 'web', ssh_key: '' }, order.appBody( '', null ) ),
	{ plan: '12', backups: false, os: '9001', name: 'web', ssh_key: '', app: '', version: '', tier: '', domain: '', zone: '', sub: '', own: '' }, 'what the order route is sent' );
same( [ order.firstError( { ssh_key: 'x', name: 'y' } ), order.firstError( { form: 'z', os: 'a' } ), order.firstError( {} ) ], [ 'name', 'os', '' ], 'the first refusal in page order' );
const refuse = { expired: 'EXP', tooMany: 'MANY', refused: 'REF', failed: 'FAIL' };
same( order.refusals( { status: 422, data: { errors: { name: 'Bad name', plan: 'Choose a plan.' } } }, refuse ), { name: 'Bad name', plan: 'Choose a plan.' }, 'a 422 gives the fields' );
same( order.refusals( { status: 429, data: { errors: { form: 'Wait' } } }, refuse ), { form: 'Wait' }, 'a 429 gives its own words' );
same( order.refusals( { status: 422, data: { errors: { mystery: 'Odd' } } }, refuse ), { form: 'Odd' }, 'a field the page does not know goes to the form' );
same( [ order.refusals( { status: 401, data: {} }, refuse ).form, order.refusals( { status: 403, data: {}, expired: true }, refuse ).form, order.refusals( { status: 403, data: {} }, refuse ).form, order.refusals( { status: 429, data: {} }, refuse ).form, order.refusals( { status: 500, data: {} }, refuse ).form ], [ 'EXP', 'EXP', 'REF', 'MANY', 'FAIL' ], 'a refusal without fields says why' );

// The add-ons of the classic checkout's lines: what is sent, where a refusal goes.
const addOns = [ { id: 'disk', type: 'select' }, { id: 'ipv4', type: 'select' }, { id: 'managed', type: 'check' }, { id: 'priority', type: 'check' } ];
same( order.optionsBody( addOns, { disk: '77', ipv4: 2, managed: true, priority: false } ), { disk: '77', ipv4: '2', managed: '1', priority: '0' }, 'a tick is 1 or 0, a select its value as text' );
same( order.optionsBody( addOns, {} ), { disk: '', ipv4: '', managed: '0', priority: '0' }, 'a choice not made is sent as off' );
same( order.optionsBody( null, { a: 1 } ), {}, 'no choices offered: nothing is sent' );
same( [ order.canKeep( { choices: [ { value: '1' }, { value: '2', disabled: true } ] }, '1' ), order.canKeep( { choices: [ { value: '2', disabled: true } ] }, '2' ), order.canKeep( {}, '1' ) ], [ true, false, false ], 'an earlier choice stays only when the new plan still offers it' );
const backupsOption = { id: 'backups', label: 'Daily backups (+3)', labels: { storage: { 0: 'Daily backups (+3)', 50: 'Daily backups (+4)' } } };
same( [ order.optionLabel( backupsOption, { storage: '50' } ), order.optionLabel( backupsOption, { storage: '0' } ), order.optionLabel( backupsOption, { storage: '75' } ), order.optionLabel( backupsOption, {} ), order.optionLabel( { label: 'x' }, { storage: '50' } ) ],
	[ 'Daily backups (+4)', 'Daily backups (+3)', 'Daily backups (+3)', 'Daily backups (+3)', 'x' ], 'the label follows the storage step chosen; a step it has no text for keeps the plan label' );
same( order.optionErrors( { name: 'x', 'options.ipv4': 'Too many', 'options.': 'odd', 'options.managed': '' } ), { ipv4: 'Too many' }, 'the refusals of the add-ons by choice' );
same( [ order.firstError( { 'options.disk': 'x', ssh_key: 'y' } ), order.firstError( { 'options.disk': 'x', form: 'z' } ), order.firstError( { 'options.managed': 'x', 'options.disk': 'y' } ) ], [ 'ssh_key', 'options.disk', 'options.managed' ], 'the add-ons stand under the name and key and over the form' );
same( order.refusals( { status: 422, data: { errors: { 'options.ipv4': 'No address', mystery: 'Odd' } } }, refuse ), { 'options.ipv4': 'No address', form: 'Odd' }, 'a refused add-on keeps its field' );

// -- the New database page ---------------------------------------------------------------------------------------
const dbData = {
	engines: [ { id: 'postgres' }, { id: 'valkey' } ],
	plans: [
		{ id: 1, engine: 'postgres', stock: false, specs: [ 'PostgreSQL 18', '1 vCPU' ], texts: { price: 'P1', hourly: '', summary: 'S1' } },
		{ id: 2, engine: 'postgres', stock: true, specs: [ 'PostgreSQL 18' ], texts: { price: 'P2', hourly: 'H2', summary: 'S2' } },
		{ id: 3, engine: 'valkey', stock: true, specs: [], texts: { price: 'P3', hourly: '', summary: 'S3' } },
		{ id: 4, engine: 'valkey', stock: false, specs: [], texts: { price: 'P4', hourly: '', summary: 'S4' } }
	],
	query: { plan: 'plan', engine: 'engine' }
};
same( order.dbStart( dbData, '' ), { engine: 'postgres', plan: 2 }, 'no address: the first plan that can be bought and its engine' );
same( order.dbStart( dbData, '?plan=3' ), { engine: 'valkey', plan: 3 }, 'a plan asked for chooses its engine' );
same( order.dbStart( dbData, '?plan=1' ), { engine: 'postgres', plan: 2 }, 'a plan out of stock is not a start' );
same( order.dbStart( dbData, '?engine=valkey' ), { engine: 'valkey', plan: 3 }, 'an engine asked for starts on its first plan' );
same( order.dbStart( dbData, '?engine=valkey&plan=2' ), { engine: 'valkey', plan: 3 }, 'a plan of another engine than the one asked for is not taken' );
same( order.dbStart( dbData, '?engine=nope&plan=3' ), { engine: 'valkey', plan: 3 }, 'an engine that is not offered is ignored' );
same( order.dbStart( { engines: [ { id: 'valkey' } ], plans: [ dbData.plans[ 3 ] ], query: dbData.query }, '' ), { engine: 'valkey', plan: 0 }, 'nothing to buy: no plan' );
same( [ order.dbFirst( dbData, 'postgres' ), order.dbFirst( dbData, 'valkey' ), order.dbFirst( { plans: [ dbData.plans[ 3 ] ] }, 'valkey' ) ], [ 2, 3, 0 ], 'the plan an engine starts on' );
same( [ order.dbCardLines( dbData.plans[ 0 ] ), order.dbCardLines( dbData.plans[ 1 ] ) ], [ [ 'PostgreSQL 18, 1 vCPU', 'P1' ], [ 'PostgreSQL 18', 'P2', 'H2' ] ], 'the lines of a database plan card' );

// -- api.js: a call made before the holder is known waits for it (a page drawn from the stored copy) ----------------
async function pendingHolder() {
	const seen = [];
	const keep = global.window;
	let later;
	const pending = new Promise( ( resolve ) => {
		later = resolve;
	} );
	global.window = {
		location: { href: 'https://example.test/en/my-account/servers/x/firewall', origin: 'https://example.test' },
		fetch: ( url, opts ) => {
			seen.push( url );
			return Promise.resolve( { ok: true, status: 200, headers: { get: () => null }, json: () => Promise.resolve( {} ) } );
		}
	};
	delete require.cache[ require.resolve( plugin + 'assets/api.js' ) ];
	require( plugin + 'assets/api.js' );
	const api = global.window.beltoftApi;
	const first = api.call( '7/firewall', { holder: { pending: pending } } );
	await Promise.resolve();
	same( seen, [], 'a call with a holder that is not known yet is not sent' );
	later( { root: 'https://example.test/wp-json/beltoft-services/v1/resources/', nonce: 'n' } );
	await first;
	same( seen, [ 'https://example.test/wp-json/beltoft-services/v1/resources/7/firewall' ], 'it is sent from the REST root once the holder is known' );
	global.window = keep;
}

actions().then( pendingHolder ).catch( ( e ) => lines.push( 'FAIL the action helper threw: ' + ( e && e.stack ? e.stack.split( '\n' ).slice( 0, 3 ).join( ' | ' ) : e ) ) ).then( () => {
	console.log( lines.length ? lines.join( '\n' ) : 'V2 LOGIC OK' );
} );
