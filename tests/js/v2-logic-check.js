/**
 * Node check of the v2 dashboard's decisions (no browser): assets/fw-match.js, assets/v2/server-logic.js and assets/v2/app-logic.js.
 * Run by tests/Account/V2/LogicScriptTest.php:
 *   node v2-logic-check.js <plugin dir>
 * Prints "V2 LOGIC OK" when every check passed, else lines that start with FAIL.
 */
const plugin = process.argv[ 2 ].replace( /\/?$/, '/' );
const fw = require( plugin + 'assets/fw-match.js' );
const server = require( plugin + 'assets/v2/server-logic.js' );
const app = require( plugin + 'assets/v2/app-logic.js' );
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
same( server.runsOn( [ 'ubuntu-24.04' ], '' ), true, 'a system without a family is not judged' );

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

console.log( lines.length ? lines.join( '\n' ) : 'V2 LOGIC OK' );
