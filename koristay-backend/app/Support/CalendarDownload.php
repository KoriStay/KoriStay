<?php

namespace App\Support;

use App\Enums\CalendarFeedError;
use App\Exceptions\CalendarUnreadableException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/** Downloads a calendar from an address that somebody typed, without letting it reach KoriStay's own network. */
class CalendarDownload
{
    private const MAX_BYTES = 2_000_000;

    private const MAX_REDIRECTS = 3;

    public function __construct(private readonly Dns $dns) {}

    /** @throws CalendarUnreadableException */
    public function read(string $url): string
    {
        for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; $redirects++) {
            $response = $this->get($url);
            if (! $response->redirect()) {
                return match (true) {
                    $response->successful() => $response->body(),
                    in_array($response->status(), [401, 403, 404, 410], true) => throw new CalendarUnreadableException(CalendarFeedError::NotFound),
                    default => throw new CalendarUnreadableException(CalendarFeedError::Unreachable),
                };
            }
            try {
                $url = (string) UriResolver::resolve(new Uri($url), new Uri($response->header('Location')));
            } catch (InvalidArgumentException) {
                break;
            }
        }

        throw new CalendarUnreadableException(CalendarFeedError::Unreachable);
    }

    /** The host of an address that may be used: https, a name instead of an IP address, and the usual port. */
    public static function host(string $url): ?string
    {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');

        return ($parts['scheme'] ?? null) === 'https' && ! isset($parts['user']) && ! isset($parts['pass']) && ($parts['port'] ?? 443) === 443
            && preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/', $host) ? $host : null;
    }

    private function get(string $url): Response
    {
        $host = self::host($url);
        // Booking sites all have IPv4. IPv6 has too many ways to write a private IPv4 address.
        $addresses = array_filter($host === null ? [] : $this->dns->addresses($host) ?? [], fn (string $address) => str_contains($address, '.') && ! str_contains($address, ':'));
        foreach ($addresses as $address) {
            // PHP counts multicast (224.0.0.0 and up) as public.
            if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) || (int) $address >= 224) {
                $addresses = [];
            }
        }
        if ($addresses === []) {
            throw new CalendarUnreadableException(CalendarFeedError::Unreachable);
        }

        try {
            // Connects to the addresses checked above, whatever DNS says a moment later.
            return Http::withOptions([
                'curl' => [CURLOPT_RESOLVE => ["{$host}:443:".implode(',', $addresses)]],
                'progress' => fn (int $size, int $downloaded) => max($size, $downloaded) > self::MAX_BYTES,
                // Without this a small compressed answer could unpack to a huge one.
                'decode_content' => false,
            ])->withUserAgent('KoriStay calendar')->withoutRedirecting()->connectTimeout(5)->timeout(15)->get($url);
        } catch (ConnectionException) {
            throw new CalendarUnreadableException(CalendarFeedError::Unreachable);
        }
    }
}
