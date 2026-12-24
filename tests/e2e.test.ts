/**
 * End-to-end tests against a real panel in Docker (`bun run panel up`) and a simulated node.
 */
import { afterAll, beforeAll, describe, expect, test } from 'bun:test';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { strToU8, zipSync } from 'fflate';
import { approve, authorizeUrl, Browser, ENDPOINT, Mcp, PANEL, pkce, post, REDIRECT, register, signIn } from './client';
import { startWings } from './wings';

const WINGS_PORT = Number(process.env.WINGS_PORT ?? 8098);
const CONTAINER = process.env.PANEL_NAME ?? 'mcp-connect-test';

const wings = startWings(WINGS_PORT);
const member = new Browser();
const root = new Browser();
let ids: { lobby: string; lobbyId: number; survival: string; foreign: string; shared: string; node: number; memberId: number; uuids: string[]; tokenId: string };

/** Runs PHP inside the panel, for what a test cannot do from outside. */
function php(code: string): string {
    const source = code.startsWith('<?php') ? code : `<?php require '/var/www/html/vendor/autoload.php'; $app = require '/var/www/html/bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); ${code}`;
    const result = Bun.spawnSync(['docker', 'exec', '-i', '-u', 'www-data', CONTAINER, 'php', '--', String(WINGS_PORT)], { stdin: Buffer.from(source) });
    if (result.exitCode !== 0) {
        throw new Error(result.stdout.toString() + result.stderr.toString());
    }
    return result.stdout.toString();
}

/** The tests sign in more often than a person does in a minute. */
const resetLimits = () => php('Cache::flush();');

beforeAll(async () => {
    ids = JSON.parse(php(readFileSync(join(import.meta.dir, 'seed.php'), 'utf8')));
    wings.setTokenId(ids.tokenId);
    ids.uuids.forEach(wings.get);
    await Promise.all([member.login('member'), root.login('root')]);
}, 60_000);

afterAll(() => {
    wings.stop();
});

const text = (value: string) => new TextEncoder().encode(value);
const custom = (levels: Record<string, string>) => ({
    'data.preset': 'custom',
    ...Object.fromEntries(['servers', 'console', 'files', 'backups', 'databases', 'schedules', 'network', 'settings', 'users'].map((area) => [`data.levels.${area}`, levels[area] ?? 'none'])),
});

describe('discovery', () => {
    test('an unauthenticated request says where to sign in', async () => {
        const response = await fetch(ENDPOINT, { method: 'POST', body: '{}' });
        expect(response.status).toBe(401);
        const url = response.headers.get('www-authenticate')!.match(/resource_metadata="([^"]+)"/)![1]!;
        const resource = await (await fetch(url)).json() as any;
        expect(resource.resource).toBe(ENDPOINT);
        const issuer = resource.authorization_servers[0];
        const server = await (await fetch(`${PANEL}/.well-known/oauth-authorization-server${new URL(issuer).pathname}`)).json() as any;
        expect(server.issuer).toBe(issuer);
        expect(server.code_challenge_methods_supported).toEqual(['S256']);
        expect(server.client_id_metadata_document_supported).toBe(true);
    });

    test('dangerous redirect URIs cannot be registered', async () => {
        for (const uri of ['javascript:alert(1)', 'http://evil.example/cb', 'https://a.example/#x', 'data:text/html,x', 'https://user@a.example/', '//a.example', 'https://clаude.ai/cb', 'https://%D0%B0.example/cb', `https://a.example/${'x'.repeat(500)}`]) {
            expect((await post('/register', { redirect_uris: [uri] }, false)).body.error).toBe('invalid_redirect_uri');
        }
        expect((await post('/register', { redirect_uris: ['cursor://anysphere.cursor-mcp/oauth/callback', 'https://claude.ai/api/mcp/auth_callback'] }, false)).status).toBe(201);
    });
});

describe('sign-in', () => {
    test('a visitor has to log in first and comes back afterwards', async () => {
        const response = await new Browser().request(authorizeUrl(await register(), pkce().challenge));
        expect(response.status).toBe(302);
        expect(response.headers.get('location')).toBe(`${PANEL}/login`);
    });

    test('full flow with state and issuer', async () => {
        const clientId = await register('My <b>agent</b>');
        const { challenge } = pkce();
        const page = await member.open(authorizeUrl(clientId, challenge));
        expect(page.response.headers.get('x-frame-options')).toBe('DENY');
        expect(page.html).toContain('My &lt;b&gt;agent&lt;/b&gt;');
        expect(page.html).not.toContain('My <b>agent</b>');
        const callback = await approve(member, authorizeUrl(clientId, challenge));
        expect(callback.origin + callback.pathname).toBe(REDIRECT);
        expect(callback.searchParams.get('state')).toBe('xyz');
        expect(callback.searchParams.get('iss')).toBe(ENDPOINT);
    });

    test('denying sends an error back', async () => {
        const page = await member.open(authorizeUrl(await register(), pkce().challenge));
        const { effects } = await page.call('mcp-connect-authorize', 'deny');
        expect(new URL(effects.redirect).searchParams.get('error')).toBe('access_denied');
    });

    test('bad requests are shown and never redirected', async () => {
        const clientId = await register();
        const { challenge } = pkce();
        for (const extra of [{ redirect_uri: 'https://evil.example/' }, { client_id: 'nobody' }, { code_challenge_method: 'plain' }, { code_challenge: '' }, { resource: 'https://other.example/mcp' }] as Record<string, string>[]) {
            const page = await member.open(authorizeUrl(clientId, challenge, extra));
            expect(page.response.status).toBe(200);
            expect(page.html).toContain('The sign-in cannot be completed');
            const { effects } = await page.call('mcp-connect-authorize', 'approve');
            expect(effects.redirect).toBeUndefined();
        }
    });

    test('metadata documents are not loaded from private addresses', async () => {
        for (const client of ['https://127.0.0.1/client.json', 'https://localhost/client.json', 'https://host.docker.internal/client.json', 'https://169.254.169.254/x', 'https://[::1]/x', 'https://[0:0:0:0:ffff:0:7f00:1]/x', 'https://[0064:ff9b::7f00:1]/x', 'https://[2002:7f00:1::]/x']) {
            const page = await member.open(authorizeUrl(client, pkce().challenge));
            expect(page.html).toContain('The client metadata');
        }
    });

    test('two-factor authentication has to be set up first if the panel requires it', async () => {
        const url = authorizeUrl(await register(), pkce().challenge);
        const env = (value: string) => php(`file_put_contents(base_path('.env'), preg_replace('/^APP_2FA_REQUIRED=.*\\R?/m', '', file_get_contents(base_path('.env'))) . '${value}');`);
        env('\nAPP_2FA_REQUIRED=2\n');
        try {
            const { response } = await member.open(url);
            expect(response.status).toBe(302);
            expect(response.headers.get('location')).toContain('multi-factor');
        } finally {
            env('');
        }
        expect((await member.open(url)).response.status).toBe(200);
    });

    test('failed attempts do not block valid tokens', async () => {
        const { clientId, refresh, mcp } = await signIn(member);
        const wrong = await Promise.all(Array.from({ length: 80 }, () => new Mcp('wrong').raw({ id: 1, method: 'ping' })));
        expect(wrong.every(({ status }) => status === 401)).toBe(true);
        expect((await mcp.raw({ id: 1, method: 'ping' })).status).toBe(200);
        const grant = (token: string) => post('/token', { grant_type: 'refresh_token', refresh_token: token, client_id: clientId });
        const failed = await Promise.all(Array.from({ length: 130 }, () => grant('wrong')));
        expect(failed.every(({ body }) => body.error === 'invalid_grant')).toBe(true);
        // Renewing is limited for each connection, without ending it.
        let current = refresh;
        let last = await grant(current);
        for (let i = 0; i < 30 && last.status === 200; i++) {
            current = last.body.refresh_token;
            last = await grant(current);
        }
        expect(last.status).toBe(429);
        expect((await mcp.raw({ id: 1, method: 'ping' })).status).toBe(200);
        const other = await signIn(member);
        expect((await post('/token', { grant_type: 'refresh_token', refresh_token: other.refresh, client_id: other.clientId })).status).toBe(200);
        resetLimits();
        expect((await grant(current)).status).toBe(200);
    }, 30_000);

    test('registrations nobody uses make room for new ones', async () => {
        const used = await signIn(member);
        const count = () => Number(php("echo Lennoxdotzip\\McpConnect\\Models\\Client::unused()->count();"));
        php("foreach (range(1, 21) as $i) DB::table('mcp_connect_clients')->insert(array_map(fn ($n) => ['identifier' => \"flood_{$i}_$n\", 'name' => 'flood', 'redirect_uris' => '[]', 'created_at' => now()->subDays(8)], range(1, 100)));");
        expect(count()).toBeGreaterThan(2000);
        const fresh = await register();
        expect(count()).toBe(2000);
        php("Artisan::call('mcp-connect:prune');");
        expect(php("echo DB::table('mcp_connect_clients')->where('name', 'flood')->count();")).toBe('0');
        expect(php(`echo DB::table('mcp_connect_clients')->whereIn('identifier', ['${used.clientId}', '${fresh}'])->count();`)).toBe('2');
        expect((await used.mcp.raw({ id: 1, method: 'ping' })).status).toBe(200);
    }, 20_000);

    test('a wrong verifier does not get a token', async () => {
        const clientId = await register();
        const callback = await approve(member, authorizeUrl(clientId, pkce().challenge));
        const { status, body } = await post('/token', { grant_type: 'authorization_code', code: callback.searchParams.get('code')!, client_id: clientId, redirect_uri: REDIRECT, code_verifier: pkce().verifier });
        expect([status, body.error]).toEqual([400, 'invalid_grant']);
    });

    test('using a code twice ends the connection', async () => {
        const session = await signIn(member);
        expect((await session.mcp.raw({ id: 1, method: 'ping' })).status).toBe(200);
        expect((await post('/token', session.exchange)).body.error).toBe('invalid_grant');
        expect((await session.mcp.raw({ id: 1, method: 'ping' })).status).toBe(401);
    });

    test('refresh tokens rotate, tolerate parallel use and detect theft', async () => {
        const session = await signIn(member);
        const refresh = (token: string) => post('/token', { grant_type: 'refresh_token', refresh_token: token, client_id: session.clientId });
        const [first, second] = await Promise.all([refresh(session.refresh), refresh(session.refresh)]);
        expect([first.status, second.status]).toEqual([200, 200]);
        expect(first.body.refresh_token).not.toBe(second.body.refresh_token);
        expect((await post('/token', { grant_type: 'refresh_token', refresh_token: first.body.refresh_token, client_id: await register() })).status).toBe(400);
        php("DB::table('mcp_connect_tokens')->whereNotNull('used_at')->update(['used_at' => now()->subMinutes(5)]);");
        expect((await refresh(session.refresh)).body.error).toBe('invalid_grant');
        expect((await new Mcp(first.body.access_token).raw({ id: 1, method: 'ping' })).status).toBe(401);
    });

    test('a refresh token is not an access token, and revoking ends everything', async () => {
        const session = await signIn(member);
        expect((await new Mcp(session.refresh).raw({ id: 1, method: 'ping' })).status).toBe(401);
        expect((await post('/revoke', { token: session.refresh })).status).toBe(200);
        expect((await session.mcp.raw({ id: 1, method: 'ping' })).status).toBe(401);
    });
});

describe('protocol', () => {
    let mcp: Mcp;
    beforeAll(async () => {
        ({ mcp } = await signIn(member));
    });
    const modern = (method: string, params: Record<string, unknown> = {}, version = '2026-07-28') => ({
        id: 7, method, params: { ...params, _meta: { 'io.modelcontextprotocol/protocolVersion': version, 'io.modelcontextprotocol/clientCapabilities': {} } },
    });
    const headers = (method: string, version = '2026-07-28') => ({ 'MCP-Protocol-Version': version, 'Mcp-Method': method });

    test('legacy handshake', async () => {
        const { body } = await mcp.raw({ id: 1, method: 'initialize', params: { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 't', version: '1' } } });
        expect(body.result.protocolVersion).toBe('2025-06-18');
        expect(body.result.capabilities).toEqual({ tools: {} });
        expect((await mcp.raw({ id: 1, method: 'initialize', params: { protocolVersion: '1999-01-01' } })).body.result.protocolVersion).toBe('2025-11-25');
        expect((await mcp.raw({ method: 'notifications/initialized' })).status).toBe(202);
        expect((await mcp.raw({ id: 2, method: 'ping' })).body.result).toEqual({});
        expect((await mcp.raw({ id: 2, method: 'nope' })).body.error.code).toBe(-32601);
        expect((await mcp.raw({ id: 2, method: 'tools/list' }, { 'MCP-Protocol-Version': '1999-01-01' })).status).toBe(400);
    });

    test('modern requests', async () => {
        const discover = await mcp.raw(modern('server/discover'), headers('server/discover'));
        expect(discover.body.result).toMatchObject({ resultType: 'complete', cacheScope: 'private', capabilities: { tools: {} } });
        expect(discover.body.result.supportedVersions).toContain('2026-07-28');
        const list = await mcp.raw(modern('tools/list'), headers('tools/list'));
        expect(list.body.result.resultType).toBe('complete');
        expect(list.body.result.ttlMs).toBeGreaterThan(0);
        const call = await mcp.raw(modern('tools/call', { name: 'list_servers', arguments: {} }), { ...headers('tools/call'), 'Mcp-Name': '=?base64?bGlzdF9zZXJ2ZXJz?=' });
        expect(call.body.result.isError).toBe(false);
    });

    test('modern errors', async () => {
        const mismatch = await mcp.raw(modern('tools/list'), headers('tools/call'));
        expect([mismatch.status, mismatch.body.error.code]).toEqual([400, -32020]);
        const version = await mcp.raw(modern('tools/list', {}, '2030-01-01'), headers('tools/list', '2030-01-01'));
        expect([version.status, version.body.error.code, version.body.error.data.requested]).toEqual([400, -32022, '2030-01-01']);
        const unknown = await mcp.raw(modern('initialize'), headers('initialize'));
        expect([unknown.status, unknown.body.error.code]).toEqual([404, -32601]);
        const missing = await mcp.raw({ id: 1, method: 'tools/list', params: { _meta: { 'io.modelcontextprotocol/protocolVersion': '2026-07-28' } } }, headers('tools/list'));
        expect([missing.status, missing.body.error.code]).toEqual([400, -32602]);
    });

    test('other websites are refused, GET has no stream', async () => {
        expect((await mcp.raw({ id: 1, method: 'ping' }, { Origin: 'https://evil.example' })).status).toBe(403);
        expect((await mcp.raw({ id: 1, method: 'ping' }, { Origin: PANEL })).status).toBe(200);
        const { access } = await signIn(member);
        expect((await fetch(ENDPOINT, { headers: { Authorization: `Bearer ${access}` } })).status).toBe(405);
    });

    test('every tool has a valid schema', async () => {
        const { body } = await mcp.raw({ id: 1, method: 'tools/list' });
        for (const tool of body.result.tools) {
            expect(tool.name).toMatch(/^[a-z_]{3,64}$/);
            expect(tool.inputSchema.type).toBe('object');
            expect(tool.inputSchema.properties).toBeObject();
            expect(Array.isArray(tool.inputSchema.properties)).toBe(false);
            expect(Object.keys(tool.inputSchema.properties)).toEqual(expect.arrayContaining(tool.inputSchema.required ?? []));
        }
    });
});

describe('tools', () => {
    let mcp: Mcp;
    beforeAll(async () => {
        ({ mcp } = await signIn(member, { 'data.preset': 'all' }));
    });
    const uuid = (id: string) => php(`echo App\\Models\\Server::query()->where('uuid_short', '${id}')->value('uuid');`).trim();

    test('list and show servers', async () => {
        const { servers } = (await mcp.call('list_servers')).json();
        expect(servers.map((server: any) => server.name)).toEqual(['Lobby', 'Shared', 'Survival']);
        expect(servers[0]).toMatchObject({ id: ids.lobby, state: 'running', game: 'Paper', address: '10.0.0.1:25565' });
        expect((await mcp.call('list_servers', { search: 'SURV' })).json().servers).toHaveLength(1);
        expect((await mcp.call('list_servers', { search: '%' })).json().servers).toHaveLength(0);
        expect((await mcp.call('list_servers', { search: '!' })).json().servers).toHaveLength(0);
        php(`App\\Models\\Server::query()->whereKey(${ids.lobbyId})->update(['description' => 'Join now! 100%_\\\\o/']);`);
        for (const search of ['now!', '100%_', '\\o/']) {
            expect([search, (await mcp.call('list_servers', { search })).json().servers.length]).toEqual([search, 1]);
        }
        php(`App\\Models\\Server::query()->whereKey(${ids.lobbyId})->update(['description' => '']);`);
        const details = (await mcp.call('get_server', { server: 'Lobby' })).json();
        expect(details.live.current_state).toBe('running');
        expect((await mcp.call('get_server', { server: ids.foreign })).isError).toBe(true);
    });

    test('power and console', async () => {
        expect(await mcp.call('power_server', { server: ids.lobby, signal: 'stop' })).toMatchObject({ isError: false });
        expect((await mcp.call('list_servers', { search: 'lobby' })).json().servers[0].state).toBe('offline');
        await mcp.call('power_server', { server: ids.lobby, signal: 'start' });
        const command = await mcp.call('send_command', { server: ids.lobby, command: 'say hi', wait_seconds: 1 });
        expect(command.text).toBe('Console output since the command:\n[INFO] ran say hi');
        expect((await mcp.call('read_console', { server: ids.lobby })).text).toContain('Done!');
        expect((await mcp.call('power_server', { server: ids.lobby, signal: 'explode' })).text).toContain('must be one of');
    });

    test('files: write, read, edit, move, search, delete', async () => {
        const server = ids.lobby;
        const files = wings.get(uuid(server)).files;
        await mcp.call('write_file', { server, path: '/config/server.properties', content: 'motd=Grüße\nport=1\nport=1\n' });
        expect((await mcp.call('read_file', { server, path: 'config/server.properties' })).text).toBe('motd=Grüße\nport=1\nport=1\n');
        expect((await mcp.call('edit_file', { server, path: 'config/server.properties', old_text: 'port=1', new_text: 'port=2' })).text).toContain('occurs 2 times');
        expect(await mcp.call('edit_file', { server, path: 'config/server.properties', old_text: 'port=1', new_text: 'port=2', replace_all: true })).toMatchObject({ isError: false });
        expect(new TextDecoder().decode(files.get('config/server.properties'))).toBe('motd=Grüße\nport=2\nport=2\n');
        expect((await mcp.call('list_files', { server, path: '/config' })).text).toContain('server.properties');
        expect((await mcp.call('search_files', { server, pattern: 'server' })).text).toContain('config/server.properties');
        await mcp.call('move_file', { server, from: '/config/server.properties', to: '/a.txt' });
        expect(files.has('a.txt')).toBe(true);
        await mcp.call('delete_files', { server, paths: ['/a.txt'] });
        expect(files.has('a.txt')).toBe(false);
        for (const path of ['/', '', '../x', 'a/../../b']) {
            expect((await mcp.call('delete_files', { server, paths: [path] })).isError).toBe(true);
        }
        expect((await mcp.call('read_file', { server, path: 'missing.txt' })).text).toContain('does not exist');
    });

    test('files: Windows line ends, other encodings, binary and long files', async () => {
        const server = ids.lobby;
        const files = wings.get(uuid(server)).files;
        files.set('win.txt', text('a\r\nb\r\nc'));
        expect(await mcp.call('edit_file', { server, path: 'win.txt', old_text: 'a\nb', new_text: 'x\ny' })).toMatchObject({ isError: false });
        expect(new TextDecoder().decode(files.get('win.txt'))).toBe('x\r\ny\r\nc');
        files.set('latin.txt', new Uint8Array([0x61, 0xfc, 0x62]));
        expect((await mcp.call('edit_file', { server, path: 'latin.txt', old_text: 'a', new_text: 'z' })).text).toContain('not UTF-8');
        expect(files.get('latin.txt')).toEqual(new Uint8Array([0x61, 0xfc, 0x62]));
        files.set('bin.dat', new Uint8Array([1, 0, 2]));
        expect((await mcp.call('read_file', { server, path: 'bin.dat' })).isError).toBe(true);
        files.set('long.log', text(Array.from({ length: 3000 }, (_, index) => `line ${index + 1}`).join('\n')));
        expect((await mcp.call('read_file', { server, path: 'long.log' })).text).toContain('[Lines 1 to 1000 of 3000.');
        const tail = (await mcp.call('read_file', { server, path: 'long.log', tail: 2 })).text;
        expect(tail).toStartWith('line 2999\nline 3000\n');
        expect((await mcp.call('get_download_url', { server, path: 'bin.dat' })).json().url).toContain('/download/file?token=');
    });

    test('schedules, backups, ports, settings, users, databases', async () => {
        const server = ids.lobby;
        const schedule = (await mcp.call('create_schedule', { server, name: 'Nightly', minute: '0', hour: '4' })).json();
        const task = await mcp.call('add_schedule_task', { server, schedule: schedule.id, action: 'power', payload: 'restart' });
        expect(task.isError).toBe(false);
        const updated = (await mcp.call('update_schedule', { server, schedule: schedule.id, hour: '5' })).json();
        expect(updated).toMatchObject({ name: 'Nightly', cron: { minute: '0', hour: '5' } });
        expect((await mcp.call('list_schedules', { server })).json()[0].relationships.tasks[0].payload).toBe('restart');
        expect((await mcp.call('delete_schedule', { server, schedule: schedule.id })).text).toBe('Done.');

        const backup = (await mcp.call('create_backup', { server, name: 'Before update' })).json();
        expect((await mcp.call('list_backups', { server })).json()[0].name).toBe('Before update');
        expect((await mcp.call('delete_backup', { server, backup: `${backup.uuid}/../../x` })).text).toContain('not a valid id');

        expect((await mcp.call('list_allocations', { server })).json()[0].port).toBe(25565);
        expect((await mcp.call('list_databases', { server })).json()).toEqual([]);
        expect((await mcp.call('get_startup', { server })).text).toContain('MINECRAFT_VERSION');
        expect((await mcp.call('set_startup_variable', { server, variable: 'MINECRAFT_VERSION', value: '1.21' })).json().server_value).toBe('1.21');
        expect(await mcp.call('rename_server', { server, name: 'Lobby 2' })).toMatchObject({ isError: false });
        expect(await mcp.call('rename_server', { server, name: 'Lobby' })).toMatchObject({ isError: false });

        const invited = (await mcp.call('invite_subuser', { server, email: 'new@example.com', permissions: ['file.read'] })).json();
        expect((await mcp.call('list_subusers', { server })).json()).toHaveLength(1);
        expect(await mcp.call('remove_subuser', { server, user: invited.uuid })).toMatchObject({ isError: false });
    });

    test('tools of other plugins', async () => {
        const server = ids.lobby;
        const tools = await mcp.tools();
        expect(tools).toContain('set_motd');
        expect(tools).not.toContain('broken');
        expect((await mcp.call('list_servers')).text).not.toBe('fake');
        const files = wings.get(uuid(server)).files;
        files.set('server.properties', text('a=1\nmotd=old\nb=2'));
        expect(await mcp.call('set_motd', { server, motd: 'Hi $1' })).toMatchObject({ isError: false });
        expect(new TextDecoder().decode(files.get('server.properties'))).toBe('a=1\nmotd=Hi $1\nb=2');
        const reader = await signIn(member, { 'data.preset': 'read' });
        expect(await reader.mcp.tools()).not.toContain('set_motd');
        expect((await reader.mcp.call('set_motd', { server, motd: 'x' })).text).toContain('files:write');
    });

    test('resource packs, with the plugin that hosts them', async () => {
        const server = ids.lobby;
        const files = wings.get(uuid(server)).files;
        const properties = () => new TextDecoder().decode(files.get('server.properties'));
        const pack = (description: string, name = 'pack.mcmeta') => zipSync({ [name]: strToU8(JSON.stringify({ pack: { pack_format: 34, description } })) });
        files.set('server.properties', text('motd=Hi\nrequire-resource-pack=false\n'));
        files.set('packs/one.zip', pack('One'));
        files.set('packs/broken.zip', pack('Broken', 'folder/pack.mcmeta'));
        files.set('packs/huge.zip', new Uint8Array(101 * 1024 * 1024));

        expect((await mcp.call('get_resource_pack', { server })).json()).toMatchObject({ pack: null, server_properties: { status: 'no resource pack entered' } });
        expect((await mcp.call('apply_resource_pack', { server })).text).toContain('hosts no resource pack');
        expect((await mcp.call('upload_resource_pack', { server, path: '/packs/none.zip' })).text).toContain('does not exist');
        expect((await mcp.call('upload_resource_pack', { server, path: '/packs/broken.zip' })).text).toContain('not a valid resource pack');
        expect((await mcp.call('upload_resource_pack', { server, path: '/packs/huge.zip' })).text).toContain('larger than');
        expect((await mcp.call('get_resource_pack', { server })).json().pack).toBeNull();

        expect(await mcp.call('upload_resource_pack', { server, path: '/packs/one.zip', required: true, prompt: 'Nimm es, bitte: schön' })).toMatchObject({ isError: false });
        const first = (await mcp.call('get_resource_pack', { server })).json();
        expect(first).toMatchObject({
            pack: { file_name: 'one.zip', description: 'One', uploaded_by: 'member', sha1: new Bun.SHA1().update(files.get('packs/one.zip')!).digest('hex') },
            server_properties: { status: 'uses this pack', required: true, prompt: 'Nimm es, bitte: schön' },
        });
        expect(properties()).toContain('motd=Hi\n');
        expect(properties()).toContain(first.pack.sha1);
        expect(new Uint8Array(await (await fetch(first.pack.download_url)).arrayBuffer())).toEqual(new Uint8Array(files.get('packs/one.zip')!));

        // A new version keeps what players were told, and the old address ends.
        files.set('packs/two.zip', pack('Two'));
        expect(await mcp.call('upload_resource_pack', { server, path: 'packs/two.zip' })).toMatchObject({ isError: false });
        const second = (await mcp.call('get_resource_pack', { server })).json();
        expect(second).toMatchObject({ pack: { description: 'Two' }, server_properties: { status: 'uses this pack', required: true, prompt: 'Nimm es, bitte: schön' } });
        expect((await fetch(first.pack.download_url)).status).toBe(404);

        expect(await mcp.call('apply_resource_pack', { server, required: false, prompt: '' })).toMatchObject({ isError: false });
        expect((await mcp.call('get_resource_pack', { server })).json().server_properties).toMatchObject({ required: false, prompt: '' });
        expect(await mcp.call('unapply_resource_pack', { server })).toMatchObject({ isError: false });
        expect((await mcp.call('get_resource_pack', { server })).json()).toMatchObject({ pack: { description: 'Two' }, server_properties: { status: 'no resource pack entered' } });
        expect(await mcp.call('apply_resource_pack', { server })).toMatchObject({ isError: false });
        expect(await mcp.call('delete_resource_pack', { server })).toMatchObject({ isError: false });
        expect((await mcp.call('get_resource_pack', { server })).json()).toMatchObject({ pack: null, server_properties: { status: 'no resource pack entered' } });
        expect((await fetch(second.pack.download_url)).status).toBe(404);
        expect(php("echo App\\Models\\ActivityLog::query()->where('event', 'like', 'server:resource-pack.%')->orderBy('id')->get()->map(fn ($a) => substr($a->event, 21) . '/' . $a->properties['mcp'])->unique()->implode(' ');"))
            .toBe('upload/Test client apply/Test client replace/Test client unapply/Test client delete/Test client');
    }, 30_000);

    test('resource pack tools follow permissions, server type and the plugin', async () => {
        const setTags = (tags: string) => php(`App\\Models\\Egg::query()->update(['tags' => '${tags}']);`);
        const plugin = (method: string) => php(`app(App\\Services\\Helpers\\PluginService::class)->${method}(App\\Models\\Plugin::find('minecraft-resourcepack-provider'));`);
        const packTools = async () => (await mcp.tools()).filter((name) => name.includes('resource_pack'));
        expect((await mcp.call('upload_resource_pack', { server: ids.shared, path: '/a.zip' })).text).toContain('file.create');
        expect((await mcp.call('unapply_resource_pack', { server: ids.shared })).text).toContain('file.update');
        expect((await mcp.call('get_resource_pack', { server: ids.foreign })).text).toContain('no server');
        setTags('[]');
        try {
            expect((await mcp.call('get_resource_pack', { server: ids.lobby })).text).toContain('not a Minecraft server');
        } finally {
            setTags('["minecraft"]');
        }
        plugin('disablePlugin');
        try {
            expect(await packTools()).toEqual([]);
        } finally {
            plugin('enablePlugin');
        }
        expect(await packTools()).toHaveLength(5);
    }, 30_000);

    test('the activity log names the agent', async () => {
        const activity = (await mcp.call('get_server_activity', { server: ids.lobby })).json();
        const entries = Array.isArray(activity) ? activity : activity.items;
        expect(entries.length).toBeGreaterThan(5);
        const property = php("echo App\\Models\\ActivityLog::query()->where('event', 'server:power.stop')->first()->properties['mcp'];");
        expect(property).toBe('Test client');
        expect(php("echo App\\Models\\ActivityLog::query()->whereNotNull('properties->mcp')->whereNull('actor_id')->count();")).toBe('0');
        // Something the user did without an agent, to tell apart.
        php(`App\\Facades\\Activity::event('server:settings.rename')->actor(App\\Models\\User::query()->find(${ids.memberId}))->subject(App\\Models\\Server::query()->find(${ids.lobbyId}))->property(['old' => 'a', 'new' => 'by-hand'])->log();`);
        for (const [browser, path] of [[member, `/server/${ids.lobby}/activities`], [root, '/admin/activities']] as const) {
            const filtered = async (value: string) => {
                const page = await browser.open(path);
                expect([path, page.response.status]).toEqual([path, 200]);
                return (await page.call('&quot;tableFilters&quot;', '$refresh', { 'tableFilters.mcp.value': value })).html;
            };
            const [all, only, without] = [await filtered(''), await filtered('1'), await filtered('0')];
            expect([path, all.includes('by-hand'), only.includes('by-hand'), without.includes('by-hand')]).toEqual([path, true, false, true]);
            expect([path, all.includes('By the agent'), only.includes('By the agent'), without.includes('By the agent')]).toEqual([path, true, true, false]);
        }
    });

    test('the profile lists what the own agents did on all servers', async () => {
        const log = (event: string, actor: string, server: string, name: string, agent: string | null) =>
            `App\\Facades\\Activity::event('${event}')->actor(App\\Models\\User::query()->firstWhere('username', '${actor}'))->subject(App\\Models\\Server::query()->firstWhere('uuid_short', '${server}'))->property(['old' => 'x', 'new' => '${name}'${agent ? `, 'mcp' => '${agent}'` : ''}])->log();`;
        php([
            log('server:settings.rename', 'member', ids.survival, 'on-survival', 'Agent One'),
            log('server:settings.rename', 'member', ids.shared, 'on-shared', 'Agent Two'),
            log('server:settings.rename', 'member', ids.foreign, 'on-foreign', 'Agent Two'),
            log('server:settings.rename', 'member', ids.lobby, 'without-agent', null),
            log('server:settings.rename', 'root', ids.lobby, 'of-root', 'Agent Root'),
        ].join(' '));
        const names = ['on-survival', 'on-shared', 'on-foreign', 'without-agent', 'of-root', 'Agent Root'];
        const seen = (html: string) => names.filter((name) => html.includes(name));
        const page = await member.open('/profile');
        const filtered = async (agent: string) => seen((await page.call('mcp-connect-agent-activity', '$refresh', { 'tableFilters.agent.value': agent })).html);
        expect(await filtered('')).toEqual(['on-survival', 'on-shared']);
        expect(await filtered('Agent One')).toEqual(['on-survival']);
        expect(await filtered('Agent Two')).toEqual(['on-shared']);
    });

    test('details of the activity need the area they belong to', async () => {
        php(`foreach (['server:console.command' => ['command' => 'secret-command'], 'server:startup.edit' => ['new' => 'secret-value'], 'audit:server.update' => ['new' => 'secret-audit']] as $event => $properties) App\\Facades\\Activity::event($event)->subject(App\\Models\\Server::query()->find(${ids.lobbyId}))->property($properties + ['mcp' => 'Some agent'])->log();`);
        const seen = async (levels: Record<string, string>) => {
            const session = await signIn(member, custom({ servers: 'read', ...levels }));
            const { text } = await session.mcp.call('get_server_activity', { server: ids.lobby, limit: 100 });
            expect(text).toContain('server:console.command');
            expect(text).toContain('Some agent');
            return ['secret-command', 'secret-value', 'secret-audit'].filter((secret) => text.includes(secret));
        };
        expect(await seen({})).toEqual([]);
        expect(await seen({ console: 'read' })).toEqual(['secret-command']);
        expect(await seen({ settings: 'read' })).toEqual(['secret-value']);
    });

    test('bad arguments are explained', async () => {
        expect((await mcp.call('get_server')).text).toBe('The argument "server" is missing.');
        expect((await mcp.call('get_server', { server: 1 })).text).toContain('must be of type string');
        expect((await mcp.call('get_server', { server: 'x', foo: 1 })).text).toContain('Unknown argument "foo"');
    });
});

describe('limits', () => {
    beforeAll(() => void resetLimits());

    test('subuser permissions of the panel apply', async () => {
        const { mcp } = await signIn(member);
        const server = ids.shared;
        expect(await mcp.call('list_files', { server })).toMatchObject({ isError: false });
        expect(await mcp.call('read_console', { server })).toMatchObject({ isError: false });
        for (const [tool, args] of [['write_file', { path: 'a', content: 'b' }], ['read_file', { path: 'a' }], ['power_server', { signal: 'stop' }], ['send_command', { command: 'x' }], ['list_backups', {}]] as const) {
            const result = await mcp.call(tool, { server, ...args });
            expect([tool, result.isError]).toEqual([tool, true]);
        }
    });

    test('only granted areas are listed and usable', async () => {
        const { mcp, scope } = await signIn(member, custom({ servers: 'read', files: 'read', schedules: 'write' }));
        expect(scope).toBe('servers:read files:read schedules:read schedules:write');
        const tools = await mcp.tools();
        expect(tools).toContain('read_file');
        expect(tools).not.toContain('write_file');
        expect(tools).not.toContain('power_server');
        expect((await mcp.call('write_file', { server: ids.lobby, path: 'a', content: 'b' })).text).toContain('was not granted "files:write"');
        const { id } = (await mcp.call('create_schedule', { server: ids.lobby, name: 'x', minute: '0', hour: '0' })).json();
        expect((await mcp.call('add_schedule_task', { server: ids.lobby, schedule: id, action: 'command', payload: 'op me' })).text).toContain('console:write');
        const details = (await mcp.call('get_server', { server: ids.lobby })).json();
        expect(details.invocation).toBeUndefined();
        expect(JSON.stringify(details)).not.toContain('MINECRAFT_VERSION');
    });

    test('selected servers only', async () => {
        const { mcp } = await signIn(member, { 'data.server_access': 'selected', 'data.server_ids': [ids.lobbyId] });
        expect((await mcp.call('list_servers')).json().servers.map((server: any) => server.name)).toEqual(['Lobby']);
        expect((await mcp.call('list_files', { server: ids.survival })).isError).toBe(true);
    });

    test('servers of others cannot be selected', async () => {
        const foreign = Number(php(`echo App\\Models\\Server::query()->where('uuid_short', '${ids.foreign}')->value('id');`));
        const page = await member.open(authorizeUrl(await register(), pkce().challenge));
        const { effects } = await page.call('mcp-connect-authorize', 'approve', { 'data.server_access': 'selected', 'data.server_ids': [foreign] });
        expect(effects.redirect).toBeUndefined();
    });

    test('servers can be picked from a list, except together with the admin area', async () => {
        const open = async (browser: Browser, updates: Record<string, unknown>) => (await (await browser.open(authorizeUrl(await register(), pkce().challenge))).call('mcp-connect-authorize', '$refresh', updates)).html;
        // The list is loaded when it is opened.
        const page = await member.open(authorizeUrl(await register(), pkce().challenge));
        const list = await page.call('mcp-connect-authorize', 'callSchemaComponentMethod', { 'data.server_access': 'selected' }, ['form.server_ids', 'getOptionsForJs']);
        expect(list.effects.returns[0].map((option: { label: string }) => option.label)).toEqual(['Lobby', 'Shared', 'Survival']);
        const isDisabled = (html: string, value: string) => /\sdisabled/.test([...html.matchAll(/<input[^>]*type="radio"[^>]*>/g)].map(([tag]) => tag).find((tag) => tag.includes(`value="${value}"`) && tag.includes('server_access'))!);
        const hint = 'always includes all servers';
        const manage = await open(root, { 'data.preset': 'manage', 'data.server_access': 'selected' });
        expect([isDisabled(manage, 'own'), isDisabled(manage, 'selected'), manage.includes(hint)]).toEqual([false, false, false]);
        const all = await open(root, { 'data.server_access': 'selected', 'data.preset': 'all' });
        expect([isDisabled(all, 'all'), isDisabled(all, 'own'), isDisabled(all, 'selected'), all.includes(hint)]).toEqual([false, true, true, true]);
    });

    test('"all servers" is only called that for those who see the servers of others', async () => {
        await signIn(member);
        await signIn(root);
        for (const [browser, mine] of [[member, true], [root, false]] as const) {
            for (const url of [authorizeUrl(await register(), pkce().challenge), '/profile']) {
                const { html } = await browser.open(url);
                expect([url, html.includes('All my servers'), html.includes('All servers')]).toEqual([url, mine, !mine]);
            }
        }
        // The list of all connections in the admin area.
        expect((await root.open('/admin/mcp-connections')).html).not.toContain('All my servers');
    });

    test('admin tools need the role', async () => {
        const session = await signIn(member, { 'data.preset': 'all', 'data.levels.admin': 'write' });
        expect(session.scope).not.toContain('admin');
        expect(await session.mcp.tools()).not.toContain('admin_read');
        expect((await session.mcp.call('admin_read', { path: '/users' })).isError).toBe(true);
    });

    test('admin tools for a root admin', async () => {
        const preset = await signIn(root);
        expect(await preset.mcp.tools()).not.toContain('admin_read');
        const { mcp } = await signIn(root, { 'data.preset': 'all' });
        const users = (await mcp.call('admin_read', { path: '/users', query: { filter: { username: 'member' } } })).json();
        expect(users.map((user: any) => user.username)).toEqual(['member']);
        const nodes = (await mcp.call('admin_read', { path: '/nodes' })).text;
        expect(nodes).toContain('Test node');
        expect(nodes).not.toContain('daemon_token');
        for (const path of ['/nodes/1/configuration', '/plugins', '/webhooks', '/users/../plugins', '/roles/1?x', '/users/1\n']) {
            expect((await mcp.call('admin_read', { path })).text).toContain('not available here');
        }
        for (const [method, path] of [['POST', '/roles'], ['PATCH', `/users/${ids.memberId}/roles/assign`], ['POST', '/plugins/import/url']]) {
            expect((await mcp.call('admin_write', { method, path, body: {} })).text).toContain('not available here');
        }
        expect((await mcp.call('admin_write', { method: 'PATCH', path: `/users/${ids.memberId}`, body: { password: 'x' } })).text).toContain('Passwords');
        expect((await mcp.call('admin_write', { method: 'POST', path: '/users', body: { email: 'x@example.com', username: 'x', password: 'x' } })).text).toContain('Passwords');
        const created = await mcp.call('admin_write', { method: 'POST', path: '/users', body: { email: 'made@example.com', username: 'made' } });
        expect(created.json().username).toBe('made');
        expect((await mcp.call('admin_write', { method: 'POST', path: '/users', body: {} })).text).toContain('email');
        expect((await mcp.call('admin_read', { path: `/servers/${ids.lobbyId}/databases`, query: { include: 'password' } })).text).toContain('Not available in query: include');
        expect((await mcp.call('admin_write', { method: 'POST', path: `/servers/${ids.lobbyId}/databases`, body: { database: 'x', remote: '%', host: 1, include: 'password' } })).text).toContain('"include" is not available');
        // Accounts and stored secrets can't be redirected, but the current values are accepted.
        const change = (path: string, body: object) => mcp.call('admin_write', { method: 'PATCH', path, body });
        const user = { email: 'member@example.com', username: 'member' };
        expect((await change(`/users/${ids.memberId}`, { ...user, email: 'thief@example.com' })).text).toContain('"email" can only be changed in the panel');
        expect((await change(`/users/${ids.memberId}`, { ...user, timezone: 'Europe/Berlin' })).isError).toBe(false);
        expect(php(`echo App\\Models\\User::query()->find(${ids.memberId})->timezone;`)).toBe('Europe/Berlin');
        const node = JSON.parse(php(`echo App\\Models\\Node::query()->find(${ids.node})->toJson();`));
        for (const changed of [{ fqdn: 'thief.example.com' }, { scheme: 'https' }, { daemon_connect: 1234 }, { fqdn: ['thief.example.com'] }, { fqdn: null }]) {
            expect((await change(`/nodes/${ids.node}`, { ...node, ...changed })).text).toContain('can only be changed in the panel');
        }
        const renamed = await change(`/nodes/${ids.node}`, { ...node, name: 'Test node 2' });
        expect(renamed.json().name).toBe('Test node 2');
        const host = php("DB::table('database_hosts')->delete(); echo DB::table('database_hosts')->insertGetId(['name' => 'db', 'host' => '127.0.0.1', 'port' => 3306, 'username' => 'u', 'password' => encrypt('p')]);").trim();
        for (const changed of [{ host: 'thief.example.com' }, { port: 3307 }]) {
            expect((await change(`/database-hosts/${host}`, { name: 'db', host: '127.0.0.1', port: 3306, username: 'u', ...changed })).text).toContain('can only be changed in the panel');
        }
        php("DB::table('database_hosts')->delete();");
        // The panel logs all of this itself, and the entry names the agent.
        const log = JSON.parse(php("echo App\\Models\\ActivityLog::query()->where('event', 'like', 'audit:%')->with('actor')->get()->map(fn ($log) => [$log->event, $log->actor?->username, $log->properties['mcp'] ?? null])->toJson();"));
        for (const event of ['audit:user.create', 'audit:user.update', 'audit:node.update']) {
            expect(log).toContainEqual([event, 'root', 'Test client']);
        }
        expect((await mcp.call('list_servers')).json().servers).toHaveLength(4);
        const own = await signIn(root, { 'data.preset': 'manage', 'data.server_access': 'own' });
        expect((await own.mcp.call('list_servers')).json().servers.map((server: any) => server.name)).toEqual(['Foreign', 'Shared']);
        expect(await own.mcp.tools()).not.toContain('admin_read');
        // Together with the admin area it is always all servers.
        const both = await signIn(root, { 'data.server_access': 'own', 'data.preset': 'all' });
        expect((await both.mcp.call('list_servers')).json().servers).toHaveLength(4);
        expect(await both.mcp.tools()).toContain('admin_read');
    });
});

describe('roles', () => {
    beforeAll(() => void resetLimits());

    test('without the permission there is no tab and no sign-in', async () => {
        const outsider = await new Browser().login('outsider');
        const marker = 'Connect an agent';
        expect((await outsider.open('/profile')).html).not.toContain(marker);
        expect((await member.open('/profile')).html).toContain(marker);
        const page = await outsider.open(authorizeUrl(await register(), pkce().challenge));
        expect(page.html).toContain('Your role does not allow MCP');
        expect((await page.call('mcp-connect-authorize', 'approve')).effects.redirect).toBeUndefined();
        expect((await member.open('/admin/mcp-connections')).response.status).toBe(403);
        expect((await root.open('/admin/mcp-connections')).html).toContain('MCP connections');
    });

    test('taking the role away stops connections at once', async () => {
        const { mcp } = await signIn(member);
        const setRole = (method: string) => php(`App\\Models\\User::query()->find(${ids.memberId})->${method}('MCP');`);
        setRole('removeRole');
        try {
            expect((await mcp.raw({ id: 1, method: 'ping' })).status).toBe(403);
            expect((await member.open('/profile')).html).not.toContain('Connect an agent');
        } finally {
            setRole('assignRole');
        }
        expect((await mcp.raw({ id: 1, method: 'ping' })).status).toBe(200);
    });

    test('a new password ends sign-ins but not personal tokens', async () => {
        const user = await new Browser().login('root');
        const { mcp } = await signIn(user);
        const token = php(`$c = Lennoxdotzip\\McpConnect\\Models\\Connection::query()->create(['user_id' => App\\Models\\User::query()->where('username', 'root')->value('id'), 'name' => 'CI', 'scopes' => ['servers:read'], 'server_access' => 'all', 'server_ids' => []]); echo app(Lennoxdotzip\\McpConnect\\OAuth\\TokenService::class)->createPersonalToken($c);`).trim();
        const personal = new Mcp(token);
        expect((await personal.call('list_servers')).isError).toBe(false);
        php("App\\Models\\User::query()->where('username', 'root')->first()->update(['password' => Hash::make('another-password')]);");
        expect((await mcp.raw({ id: 1, method: 'ping' })).status).toBe(401);
        expect((await personal.raw({ id: 1, method: 'ping' })).status).toBe(200);
        php("DB::table('mcp_connect_connections')->where('name', 'CI')->update(['expires_at' => now()->subMinute()]);");
        expect((await personal.raw({ id: 1, method: 'ping' })).status).toBe(401);
    });
});

test('settings are not saved to a read-only .env', () => {
    php("$file = app()->environmentFilePath(); file_put_contents($file, preg_replace('/^MCP_CONNECT_.*\\n?/m', '', file_get_contents($file)));");
    const save = (readOnly: boolean) => php(`config(['panel.env_read_only' => ${readOnly}]);
        app()->instance(Filament\\Notifications\\NotificationMailbox::class, new class extends Filament\\Notifications\\NotificationMailbox { public function push(array $notification): void { echo $notification['title']; } });
        (new Lennoxdotzip\\McpConnect\\McpConnectPlugin())->saveSettings(['rate_limit' => ${readOnly ? 999 : 180}]);
        echo str_contains(file_get_contents(app()->environmentFilePath()), 'MCP_CONNECT_RATE_LIMIT=') ? ', written' : '';`);
    expect(save(true)).toBe('The settings were not saved.');
    expect(save(false)).toEndWith(', written');
});

test('clean-up removes what expired and keeps the rest', async () => {
    const { mcp } = await signIn(member);
    php("DB::table('mcp_connect_connections')->where('name', 'CI')->update(['created_at' => now()->subWeek()]); Artisan::call('mcp-connect:prune');");
    expect(php("echo DB::table('mcp_connect_connections')->where('name', 'CI')->count();")).toBe('0');
    expect((await mcp.raw({ id: 1, method: 'ping' })).status).toBe(200);
}, 20_000);
