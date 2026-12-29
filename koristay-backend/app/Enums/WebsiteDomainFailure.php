<?php

namespace App\Enums;

/** What the last check of a host found wrong. The last two only come with the failing status. */
enum WebsiteDomainFailure: string
{
    /** The TXT record with the workspace's token is missing. */
    case Ownership = 'ownership';

    /** The host has no address, or also points somewhere else. */
    case Address = 'address';

    /** Another workspace verified this host first. */
    case Taken = 'taken';

    /** DNS did not answer, which says nothing about the records. */
    case Lookup = 'lookup';

    /** The host stopped pointing to KoriStay and did not come back in time. */
    case Dns = 'dns';

    /** No valid certificate in time, for example because a CAA record refuses the issuer. */
    case Ssl = 'ssl';
}
