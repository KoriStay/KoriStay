<?php

namespace App\Support;

use App\Models\Tenant;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use JsonException;

/**
 * Lets the editor's preview read the draft through the public website API. A token belongs to one workspace and
 * lasts 15 minutes; the editor asks for a new one while it stays open. Laravel encrypts and signs it, so it needs
 * no table. It travels in a header, never in the URL, so it stays out of access logs and Referer headers.
 */
final class WebsitePreview
{
    public const HEADER = 'X-Preview-Token';

    public const MINUTES = 15;

    private const PURPOSE = 'website-preview';

    /**
     * @return array{token: string, expires_at: Carbon}
     */
    public static function issue(Tenant $tenant): array
    {
        $expires = now()->addMinutes(self::MINUTES)->startOfSecond();
        $claims = ['purpose' => self::PURPOSE, 'tenant' => $tenant->ulid, 'expires' => $expires->getTimestamp()];

        return ['token' => Crypt::encryptString(json_encode($claims)), 'expires_at' => $expires];
    }

    /**
     * Whether the request previews this workspace's draft. A token that is broken, expired or another workspace's
     * is refused rather than ignored, so the editor knows to ask for a new one.
     */
    public static function active(Request $request, Tenant $tenant): bool
    {
        $token = $request->headers->get(self::HEADER);
        if ($token === null) {
            return false;
        }
        try {
            $claims = json_decode(Crypt::decryptString($token), true, 2, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            $claims = null;
        }
        abort_unless(is_array($claims)
            && ($claims['purpose'] ?? null) === self::PURPOSE
            && is_string($claims['tenant'] ?? null) && hash_equals($tenant->ulid, $claims['tenant'])
            && is_int($claims['expires'] ?? null) && $claims['expires'] > now()->getTimestamp(),
            401, 'The preview has expired. Open it again from the editor.');

        return true;
    }
}
