/** A stand-in for Wings: keeps files in memory and answers what the panel asks a node. */
export interface FakeServer {
    state: string;
    console: string[];
    files: Map<string, Uint8Array>;
    calls: string[];
}

export function startWings(port: number) {
    const servers = new Map<string, FakeServer>();
    let tokenId = '';
    const get = (uuid: string): FakeServer => {
        let server = servers.get(uuid);
        if (!server) {
            server = { state: 'running', console: ['[INFO] Done!'], files: new Map(), calls: [] };
            servers.set(uuid, server);
        }
        return server;
    };
    const clean = (path: string) => path.split('/').filter(Boolean).join('/');
    const empty = () => new Response(null, { status: 204 });
    const details = (uuid: string) => ({
        state: get(uuid).state,
        is_suspended: false,
        utilization: { memory_bytes: 1024, cpu_absolute: 12.5, disk_bytes: 2048, network: { rx_bytes: 1, tx_bytes: 2 }, uptime: 60000 },
        configuration: { uuid },
    });

    async function answer(request: Request): Promise<Response> {
        const url = new URL(request.url);
        if (url.pathname === '/api/servers' && request.method === 'GET') {
            return Response.json([...servers.keys()].map(details));
        }
        if (['/api/deauthorize-user', '/api/update'].includes(url.pathname)) {
            return empty();
        }
        const [, uuid, action] = url.pathname.match(/^\/api\/servers\/([0-9a-f-]{36})(?:\/(.*))?$/) ?? [];
        if (!uuid) {
            return Response.json({ error: 'unknown route' }, { status: 404 });
        }
        const server = get(uuid);
        server.calls.push(`${request.method} ${action ?? ''}`);
        switch (action) {
            case undefined:
                return Response.json(details(uuid));
            case 'power': {
                const { action: signal } = (await request.json()) as { action: string };
                server.state = signal === 'start' || signal === 'restart' ? 'running' : 'offline';
                return empty();
            }
            case 'commands': {
                const { commands } = (await request.json()) as { commands: string[] };
                server.console.push(...commands.map((command) => `\u001b[32m[INFO]\u001b[0m ran ${command}`));
                return empty();
            }
            case 'logs':
                return Response.json({ data: server.console.slice(-Number(url.searchParams.get('size') ?? 100)) });
            case 'files/contents': {
                const file = server.files.get(clean(url.searchParams.get('file') ?? ''));
                return file ? new Response(file) : Response.json({ error: 'The requested file does not exist.' }, { status: 404 });
            }
            case 'files/write':
                server.files.set(clean(url.searchParams.get('file') ?? ''), new Uint8Array(await request.arrayBuffer()));
                return empty();
            case 'files/list-directory': {
                const directory = clean(url.searchParams.get('directory') ?? '');
                const entries = [...server.files].filter(([name]) => name.split('/').slice(0, -1).join('/') === directory);
                return Response.json(entries.map(([name, content]) => ({
                    name: name.split('/').at(-1), mode: '-rw-r--r--', mode_bits: '644', size: content.length, file: true, symlink: false,
                    mime: 'text/plain', created: '2026-01-01T00:00:00Z', modified: '2026-01-01T00:00:00Z',
                })));
            }
            case 'files/search': {
                const pattern = url.searchParams.get('pattern') ?? '';
                return Response.json([...server.files.keys()].filter((name) => name.includes(pattern)).map((name) => ({ name, file: true, directory: false })));
            }
            case 'files/delete': {
                const { files } = (await request.json()) as { files: string[] };
                files.forEach((file) => server.files.delete(clean(file)));
                return empty();
            }
            case 'files/rename': {
                const { files } = (await request.json()) as { files: { from: string; to: string }[] };
                for (const { from, to } of files) {
                    server.files.set(clean(to), server.files.get(clean(from)) ?? new Uint8Array());
                    server.files.delete(clean(from));
                }
                return empty();
            }
            case 'backup':
            case 'ws/deny':
            case 'sync':
                return empty();
            default:
                return Response.json({ error: `not simulated: ${action}` }, { status: 500 });
        }
    }

    const http = Bun.serve({
        port,
        hostname: '0.0.0.0',
        async fetch(request) {
            const response = await answer(request);
            // The panel only trusts answers that carry the token id of the node.
            response.headers.set('User-Agent', `Pelican Wings/v1.0.0 (id:${tokenId})`);
            return response;
        },
    });

    return { get, setTokenId: (id: string) => (tokenId = id), stop: () => http.stop(true) };
}
