<?php

namespace App\Enums;

/** Phase 3C.2 ends at DnsVerified. The other states arrive with HTTPS in 3C.3. */
enum WebsiteDomainStatus: string
{
    case Pending = 'pending';
    case DnsVerified = 'dns_verified';
    case SslPending = 'ssl_pending';
    case Active = 'active';
    case Failing = 'failing';
    case Disabled = 'disabled';
}
