<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives the app the visitor's real IP when Cloudflare's proxy (the orange
 * cloud) sits in front of Coolify / Traefik.
 *
 * Without it every visitor looks like one of Cloudflare's edge servers, so the
 * login protection, the rate limiters and the audit log would treat a whole
 * country as a single address. Cloudflare puts the visitor's address in the
 * `CF-Connecting-IP` header; this middleware copies it into `X-Forwarded-For`
 * (which `trustProxies` already reads), but only when
 *
 *  1. the owner turned the switch on (`CLOUDFLARE_PROXY=true`, off by default), and
 *  2. the hop that actually reached our proxy is a Cloudflare address, so a
 *     request that skipped Cloudflare cannot fake the header.
 *
 * "The hop that reached our proxy" is the last `X-Forwarded-For` entry (Traefik
 * writes the address it saw there), else the connection's own address.
 */
class TrustCloudflareClientIp
{
    /**
     * Cloudflare's published ranges (https://www.cloudflare.com/ips-v4 and
     * /ips-v6). They change rarely; compare them with those pages now and then.
     */
    public const RANGES = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
        '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (config('security.cloudflare_proxy')) {
            $visitor = $request->headers->get('CF-Connecting-IP');

            if (is_string($visitor)
                && filter_var($visitor, FILTER_VALIDATE_IP) !== false
                && $this->cameThroughCloudflare($request)) {
                $request->headers->set('X-Forwarded-For', $visitor);
            }
        }

        return $next($request);
    }

    private function cameThroughCloudflare(Request $request): bool
    {
        $hop = (string) $request->server->get('REMOTE_ADDR', '');

        $chain = $request->headers->get('X-Forwarded-For');
        if (is_string($chain) && trim($chain) !== '') {
            $entries = array_map('trim', explode(',', $chain));
            $hop = (string) end($entries);
        }

        return filter_var($hop, FILTER_VALIDATE_IP) !== false
            && IpUtils::checkIp($hop, self::RANGES);
    }
}
