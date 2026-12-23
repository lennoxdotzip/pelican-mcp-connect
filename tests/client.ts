import { createHash, randomBytes } from 'node:crypto';

export const PANEL = process.env.PANEL_URL ?? 'http://localhost:8099';
export const ENDPOINT = `${PANEL}/mcp`;

type Json = Record<string, any>;

/** Just enough of a browser to use the panel's Livewire pages: cookies, and calls to a component. */
export class Browser {
    private readonly cookies = new Map<string, string>();

    async request(url: string, init: RequestInit = {}): Promise<Response> {
        const headers = new Headers(init.headers);
        headers.set('Cookie', [...this.cookies].map(([name, value]) => `${name}=${value}`).join('; '));
        const response = await fetch(new URL(url, PANEL), { ...init, headers, redirect: 'manual' });
        for (const cookie of response.headers.getSetCookie()) {
            const [pair = ''] = cookie.split(';');
            this.cookies.set(pair.slice(0, pair.indexOf('=')), pair.slice(pair.indexOf('=') + 1));
        }
        return response;
    }

    async open(url: string): Promise<Page> {
        const response = await this.request(url);
        return new Page(this, response, await response.text());
    }

    async login(username: string): Promise<this> {
        const page = await this.open('/login');
        const result = await page.call('data&quot;:[{&quot;login', 'authenticate', { 'data.login': username, 'data.password': 'password-for-tests' });
        if (!result.effects.redirect) {
            throw new Error(`login as ${username} failed: ${JSON.stringify(result).slice(0, 1500)}`);
        }
        return this;
    }
}

export class Page {
    constructor(private readonly browser: Browser, readonly response: Response, readonly html: string) {}

    /** Calls a method of the component whose snapshot contains the marker. */
    async call(marker: string, method: string, updates: Json = {}, params: unknown[] = []): Promise<{ effects: Json; html: string }> {
        const snapshot = [...this.html.matchAll(/wire:snapshot="([^"]+)"/g)].map(([, value]) => value!).find((value) => value.includes(marker));
        const uri = this.html.match(/data-update-uri="([^"]+)"/)?.[1];
        const token = this.html.match(/name="csrf-token" content="([^"]+)"/)?.[1] ?? this.html.match(/data-csrf="([^"]+)"/)?.[1];
        if (!snapshot || !uri || !token) {
            throw new Error(`component ${marker} not found (status ${this.response.status}, ${this.response.headers.get('location')})`);
        }
        const response = await this.browser.request(uri, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Livewire': '1', 'X-CSRF-TOKEN': token, Accept: 'application/json', Origin: PANEL, Referer: `${PANEL}/` },
            body: JSON.stringify({
                _token: token,
                components: [{ snapshot: decode(snapshot), updates, calls: [{ path: '', method, params, metadata: {} }] }],
            }),
        });
        const text = await response.text();
        if (response.status !== 200) {
            throw new Error(`Livewire call ${method}: ${response.status} ${text.slice(0, 1500)}`);
        }
        const [component] = JSON.parse(text).components;
        return { effects: component.effects, html: component.effects.html ?? '' };
    }
}

const decode = (value: string) => value.replaceAll('&quot;', '"').replaceAll('&#039;', "'").replaceAll('&lt;', '<').replaceAll('&gt;', '>').replaceAll('&amp;', '&');

export const REDIRECT = 'http://localhost:33418/callback';

export async function post(path: string, body: Json, form = true): Promise<{ status: number; body: Json }> {
    const response = await fetch(`${ENDPOINT}${path}`, form
        ? { method: 'POST', body: new URLSearchParams(body) }
        : { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
    return { status: response.status, body: JSON.parse(await response.text()) as Json };
}

export async function register(name = 'Test client', redirectUris = [REDIRECT]): Promise<string> {
    const { status, body } = await post('/register', { client_name: name, redirect_uris: redirectUris }, false);
    if (status !== 201) {
        throw new Error(JSON.stringify(body));
    }
    return body.client_id as string;
}

export function pkce() {
    const verifier = randomBytes(32).toString('base64url');
    return { verifier, challenge: createHash('sha256').update(verifier).digest('base64url') };
}

export function authorizeUrl(clientId: string, challenge: string, extra: Record<string, string> = {}): string {
    return `/mcp/authorize?${new URLSearchParams({
        response_type: 'code', client_id: clientId, redirect_uri: REDIRECT, code_challenge: challenge, code_challenge_method: 'S256', state: 'xyz', resource: ENDPOINT, ...extra,
    })}`;
}

/** The part a user does: open the page, choose the access, allow. Returns where the browser is sent. */
export async function approve(browser: Browser, url: string, choices: Json = {}): Promise<URL> {
    const page = await browser.open(url);
    const result = await page.call('mcp-connect-authorize', 'approve', choices);
    if (!result.effects.redirect) {
        throw new Error(`not redirected: ${result.html.replace(/<[^>]+>|\s+/g, ' ').slice(0, 1500)}`);
    }
    return new URL(result.effects.redirect);
}

/** Applications register once and keep their id. */
let sharedClient: Promise<string> | undefined;

/** The whole sign-in, as an application does it. */
export async function signIn(browser: Browser, choices: Json = {}) {
    const clientId = await (sharedClient ??= register());
    const { verifier, challenge } = pkce();
    const callback = await approve(browser, authorizeUrl(clientId, challenge), choices);
    const code = callback.searchParams.get('code')!;
    const exchange = { grant_type: 'authorization_code', code, client_id: clientId, redirect_uri: REDIRECT, code_verifier: verifier, resource: ENDPOINT };
    const { status, body } = await post('/token', exchange);
    if (status !== 200) {
        throw new Error(JSON.stringify(body));
    }
    return { clientId, code, exchange, access: body.access_token as string, refresh: body.refresh_token as string, scope: body.scope as string, mcp: new Mcp(body.access_token) };
}

export class Mcp {
    constructor(private readonly token: string) {}

    async raw(message: Json, headers: Record<string, string> = {}): Promise<{ status: number; body: Json; headers: Headers }> {
        const response = await fetch(ENDPOINT, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json, text/event-stream', Authorization: `Bearer ${this.token}`, ...headers },
            body: JSON.stringify({ jsonrpc: '2.0', ...message }),
        });
        const text = await response.text();
        return { status: response.status, body: text ? (JSON.parse(text) as Json) : {}, headers: response.headers };
    }

    async tools(): Promise<string[]> {
        const { body } = await this.raw({ id: 1, method: 'tools/list' });
        return body.result.tools.map((tool: Json) => tool.name);
    }

    async call(name: string, args: Json = {}): Promise<{ text: string; isError: boolean; json: () => any }> {
        const { body } = await this.raw({ id: 1, method: 'tools/call', params: { name, arguments: args } });
        if (!body.result) {
            throw new Error(JSON.stringify(body));
        }
        const text = body.result.content[0].text as string;
        return { text, isError: body.result.isError as boolean, json: () => JSON.parse(text) };
    }
}
