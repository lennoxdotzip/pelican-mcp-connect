<?php

namespace Lennoxdotzip\McpConnect\OAuth;

/**
 * Loads the metadata document of a client that uses its URL as client id. The URL comes from an
 * unknown party, so the request can only go to a public address: the host is resolved once, every
 * address is checked and the connection is pinned to it. Redirects are not followed.
 */
final class MetadataFetcher
{
    private const int MAX_BYTES = 16384;

    public static function isClientUrl(string $identifier): bool
    {
        if (strlen($identifier) > 255 || filter_var($identifier, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $parts = parse_url($identifier);

        return is_array($parts)
            && ($parts['scheme'] ?? '') === 'https'
            && !isset($parts['user'])
            && !isset($parts['pass'])
            && !isset($parts['fragment'])
            && !in_array($parts['path'] ?? '/', ['', '/'], true)
            && !preg_match('#/\.{1,2}(/|$)#', $parts['path']);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws OAuthException
     */
    public function fetch(string $url): array
    {
        if (!self::isClientUrl($url)) {
            throw self::failure('The client id is not a valid metadata URL.');
        }

        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');
        $port = parse_url($url, PHP_URL_PORT) ?: 443;
        $address = self::publicAddress($host);
        $body = '';

        $curl = curl_init($url);
        if ($curl === false) {
            throw self::failure('The client metadata could not be loaded.');
        }

        curl_setopt_array($curl, [
            CURLOPT_RESOLVE => ["$host:$port:" . (str_contains($address, ':') ? "[$address]" : $address)],
            CURLOPT_PROXY => '',
            CURLOPT_PROTOCOLS_STR => 'https',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_USERAGENT => 'Pelican-MCP-Connect',
            CURLOPT_WRITEFUNCTION => function ($curl, string $chunk) use (&$body): int {
                $body .= $chunk;

                return strlen($body) > self::MAX_BYTES ? 0 : strlen($chunk);
            },
        ]);

        $ok = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        if ($ok === false || $status !== 200) {
            throw self::failure('The client metadata could not be loaded.');
        }

        $document = json_decode($body, true);

        if (!is_array($document) || ($document['client_id'] ?? null) !== $url) {
            throw self::failure('The client metadata does not belong to this client id.');
        }

        return $document;
    }

    /** @throws OAuthException */
    private static function publicAddress(string $host): string
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $addresses = [$host];
        } else {
            $addresses = gethostbynamel($host) ?: [];

            foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
                $addresses[] = $record['ipv6'];
            }
        }

        foreach ($addresses as $address) {
            // Global addresses only: no private, loopback, link-local, shared or documentation ranges.
            if (!self::isNative($address) || filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
                throw self::failure('The client metadata is not on a public address.');
            }
        }

        return $addresses[0] ?? throw self::failure('The host of the client metadata was not found.');
    }

    /**
     * Whether it is not an IPv6 address that stands for an IPv4 one, which could be private. All public
     * ones are in 2000::/3, and 2002::/16 is 6to4. Compared as bytes, as there are many ways to write one.
     */
    private static function isNative(string $address): bool
    {
        $bytes = (string) inet_pton($address);

        return strlen($bytes) === 4 || (strlen($bytes) === 16 && (ord($bytes[0]) & 0xE0) === 0x20 && !str_starts_with($bytes, "\x20\x02"));
    }

    private static function failure(string $message): OAuthException
    {
        return new OAuthException('invalid_client', $message);
    }
}
