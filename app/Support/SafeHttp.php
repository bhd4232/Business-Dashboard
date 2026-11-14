<?php

namespace App\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\UriInterface;

/**
 * Outgoing requests to an address that comes from data or settings (a product image in a WooCommerce
 * feed, an SMS gateway address, a file link in an AI provider's answer). Such an address must point to
 * the public internet: never to this server, the private network or the cloud metadata service.
 */
final class SafeHttp
{
    /** True when the address is http(s) and every IP its host resolves to is a public one. */
    public static function allows(string $url): bool
    {
        $parts = parse_url(trim($url));
        $host = is_array($parts) ? trim((string) ($parts['host'] ?? ''), '[]') : '';

        if ($host === '' || ! in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)) {
            return false;
        }

        // A host that does not resolve cannot be connected to, so there is nothing to block.
        foreach (self::addresses($host) as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }

        return true;
    }

    /** An HTTP client that follows a redirect only to an address that is allowed too. */
    public static function client(int $timeoutSeconds): PendingRequest
    {
        return Http::timeout($timeoutSeconds)->withOptions(['allow_redirects' => [
            'max' => 3,
            'on_redirect' => function ($request, $response, UriInterface $uri): void {
                if (! self::allows((string) $uri)) {
                    throw new \RuntimeException('Redirect to a non-public address refused.');
                }
            },
        ]]);
    }

    /** @return list<string> */
    private static function addresses(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        // "localhost" and a host written as a number (2130706433, 0x7f.1) reach this server without DNS.
        if (strcasecmp($host, 'localhost') === 0 || str_ends_with(strtolower($host), '.localhost') || ! preg_match('/[a-z]/i', preg_replace('/0x[0-9a-f]+/i', '', $host))) {
            return ['127.0.0.1'];
        }

        $ips = gethostbynamel($host) ?: [];

        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
            $ips[] = $record['ipv6'];
        }

        return $ips;
    }
}
