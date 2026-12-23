<?php

namespace Lennoxdotzip\McpConnect\OAuth;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Lennoxdotzip\McpConnect\Access\Settings;
use Lennoxdotzip\McpConnect\Models\Client;
use Lennoxdotzip\McpConnect\Models\Code;
use Lennoxdotzip\McpConnect\Models\Connection;
use Lennoxdotzip\McpConnect\Models\Token;

final class TokenService
{
    private const int CODE_SECONDS = 120;

    /**
     * Several windows of one client share a refresh token and may renew it at the same time, so
     * a used one keeps working for a moment. Later use means that it was copied.
     */
    private const int REFRESH_GRACE_SECONDS = 60;

    private const int REFRESHES_PER_MINUTE = 20;

    public function issueCode(Connection $connection, AuthorizationRequest $request): string
    {
        $code = 'mcpc_' . Str::random(48);

        Code::query()->create([
            'hash' => self::hash($code),
            'client_id' => $request->client->id,
            'connection_id' => $connection->id,
            'redirect_uri' => $request->redirectUri,
            'code_challenge' => $request->codeChallenge,
            'expires_at' => now()->addSeconds(self::CODE_SECONDS),
        ]);

        return $code;
    }

    /**
     * @return array<string, mixed> token response
     *
     * @throws OAuthException
     */
    public function exchangeCode(string $code, string $clientId, string $redirectUri, string $verifier): array
    {
        $result = DB::transaction(function () use ($code, $clientId, $redirectUri, $verifier): array|string {
            $row = self::lock(Code::query()->where('hash', self::hash($code)));
            $client = $row === null ? null : Client::query()->find($row->client_id);

            if ($row === null || $client === null || $client->identifier !== $clientId) {
                return 'The code is not valid.';
            }

            if ($row->used_at !== null) {
                // Someone else has the code as well: end what was signed in with it (RFC 6749, 4.1.2).
                Connection::query()->whereKey($row->connection_id)->delete();

                return 'The code was already used.';
            }

            if ($row->expires_at->isPast() || $row->redirect_uri !== $redirectUri || !self::verifies($verifier, $row->code_challenge)) {
                return 'The code is not valid.';
            }

            $row->update(['used_at' => now()]);
            $connection = Connection::query()->findOrFail($row->connection_id);
            $connection->update(['last_used_at' => now()]);
            $client->update(['last_used_at' => now()]);

            return $this->issuePair($connection);
        }, 3);

        return is_array($result) ? $result : throw new OAuthException('invalid_grant', $result);
    }

    /**
     * @return array<string, mixed> token response
     *
     * @throws OAuthException
     */
    public function refresh(string $refreshToken, string $clientId): array
    {
        $result = DB::transaction(function () use ($refreshToken, $clientId): array|string {
            $token = self::lock(Token::query()->where('hash', self::hash($refreshToken))->where('type', Token::REFRESH));
            $connection = $token?->connection;

            if ($token === null || $connection === null || $connection->client?->identifier !== $clientId || $token->isExpired()) {
                return 'The refresh token is not valid.';
            }

            if ($token->used_at !== null && $token->used_at->lt(now()->subSeconds(self::REFRESH_GRACE_SECONDS))) {
                $connection->delete();

                return 'The refresh token was already used.';
            }

            // Every renewal adds rows, and a working agent needs one per hour.
            if (!RateLimiter::attempt("mcp-connect:refresh:$connection->id", self::REFRESHES_PER_MINUTE, fn () => true)) {
                throw new OAuthException('temporarily_unavailable', 'Too many requests. Try again in a minute.', 429);
            }

            if ($token->used_at === null) {
                $token->update(['used_at' => now()]);
            }

            $connection->client->update(['last_used_at' => now()]);

            return $this->issuePair($connection);
        }, 3);

        return is_array($result) ? $result : throw new OAuthException('invalid_grant', $result);
    }

    /** Ends the connection the token belongs to, whichever of its tokens it is (RFC 7009). */
    public function revoke(string $token, ?string $clientId): void
    {
        $row = Token::query()->where('hash', self::hash($token))->where('type', '!=', Token::PERSONAL)->first();

        if ($row !== null && ($clientId === null || $row->connection?->client?->identifier === $clientId)) {
            $row->connection?->delete();
        }
    }

    public function createPersonalToken(Connection $connection): string
    {
        return $this->issue($connection, Token::PERSONAL, 'mcpp_', null);
    }

    public function authenticate(string $token): ?Connection
    {
        $row = Token::query()->with('connection.user')->where('hash', self::hash($token))->whereIn('type', [Token::ACCESS, Token::PERSONAL])->first();
        $connection = $row?->connection;

        return $row === null || $connection === null || $row->isExpired() || $connection->isExpired() ? null : $connection;
    }

    /** @return array<string, mixed> */
    private function issuePair(Connection $connection): array
    {
        $minutes = Settings::accessTokenMinutes();

        return [
            'access_token' => $this->issue($connection, Token::ACCESS, 'mcpa_', now()->addMinutes($minutes)),
            'token_type' => 'Bearer',
            'expires_in' => $minutes * 60,
            'refresh_token' => $this->issue($connection, Token::REFRESH, 'mcpr_', now()->addDays(Settings::idleDays())),
            'scope' => $connection->grantedScopes()->toString(),
        ];
    }

    private function issue(Connection $connection, string $type, string $prefix, ?\DateTimeInterface $expiresAt): string
    {
        $token = $prefix . Str::random(48);

        $connection->tokens()->create([
            'type' => $type,
            'hash' => self::hash($token),
            'expires_at' => $expiresAt,
        ]);

        return $token;
    }

    /**
     * Fetches a row that only one request at a time may use. Writing comes first, because SQLite
     * does not know row locks and fails when two transactions want to write after reading.
     *
     * @template T of Model
     *
     * @param  Builder<T>  $query
     * @return T|null
     */
    private static function lock(Builder $query): ?Model
    {
        (clone $query)->update(['updated_at' => now()]);

        return $query->first();
    }

    private static function verifies(string $verifier, string $challenge): bool
    {
        return preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier) === 1
            && hash_equals($challenge, rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='));
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
