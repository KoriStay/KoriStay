<?php

namespace App\Enums;

/** Why the last DNS check did not verify a host. */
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
}
