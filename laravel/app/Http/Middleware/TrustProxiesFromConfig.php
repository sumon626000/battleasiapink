<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies;

/**
 * Integration (Wave 2): proxy trust comes from config (`TRUSTED_PROXIES` env), read at request time so it also works
 * with a cached config. Default = trust nothing → `$request->ip()` stays REMOTE_ADDR (unchanged behaviour).
 * Set TRUSTED_PROXIES to a comma list of proxy IPs/CIDRs (or `REMOTE_ADDR` to trust the direct caller) only when the
 * origin cannot be reached except through that proxy; otherwise clients could forge X-Forwarded-For.
 */
class TrustProxiesFromConfig extends TrustProxies
{
    protected function proxies()
    {
        $cfg = trim((string) config('battleasia.trusted_proxies', ''));
        if ($cfg === '') {
            return parent::proxies();
        }
        if ($cfg === '*' || $cfg === 'REMOTE_ADDR') {
            return $cfg === '*' ? '*' : ['REMOTE_ADDR'];
        }

        return array_values(array_filter(array_map('trim', explode(',', $cfg))));
    }
}
