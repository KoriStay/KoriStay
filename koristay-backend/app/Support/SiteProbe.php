<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Opens a villa website the way a guest's browser does. */
class SiteProbe
{
    /**
     * The host that https://{host}/ redirects to, or null without a valid certificate or a redirect. The first
     * request makes the proxy ask for the certificate, so it can take a while.
     */
    public function redirect(string $host): ?string
    {
        $addresses = array_map(fn (string $address) => str_contains($address, ':') ? "[{$address}]" : $address, SiteHost::addresses());
        try {
            // Whatever DNS says by now, this only connects to the server behind the villa websites.
            $response = Http::withOptions(['curl' => [CURLOPT_RESOLVE => ["{$host}:443:".implode(',', $addresses)]]])
                ->withoutRedirecting()->connectTimeout(5)->timeout(20)->get("https://{$host}/");
        } catch (ConnectionException) {
            return null;
        }
        $target = parse_url($response->header('Location'));

        return $response->status() === 301 && ($target['scheme'] ?? null) === 'https' ? $target['host'] ?? null : null;
    }
}
