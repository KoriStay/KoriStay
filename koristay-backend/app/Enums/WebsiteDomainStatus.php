<?php

namespace App\Enums;

enum WebsiteDomainStatus: string
{
    case Pending = 'pending';

    /** The records are right. A job asks for the certificate next. */
    case DnsVerified = 'dns_verified';

    /** The website answers here, but the certificate is not ready, so guests still go to the primary host. */
    case SslPending = 'ssl_pending';

    /** Guests can use this host, or are redirected from it to the primary host. */
    case Active = 'active';

    /** Stopped after too long without a certificate or right DNS. Only a person starts it again. */
    case Failing = 'failing';

    /** Turned off by KoriStay. The workspace cannot undo it. */
    case Disabled = 'disabled';

    /** Other workspaces may still verify a host with one of these. */
    public const UNCLAIMED = [self::Pending, self::Failing];
}
