<?php

namespace App\Support;

/** DNS lookups through the server's resolver. Null means DNS did not answer; an empty list means there is no record. */
class Dns
{
    /** @return list<string>|null */
    public function txt(string $name): ?array
    {
        return $this->lookup($name, DNS_TXT, 'txt');
    }

    /** @return list<string>|null IPv4 and IPv6 addresses, after following CNAME records. */
    public function addresses(string $name): ?array
    {
        $v4 = $this->lookup($name, DNS_A, 'ip');
        $v6 = $v4 === null ? null : $this->lookup($name, DNS_AAAA, 'ipv6');

        return $v6 === null ? null : [...$v4, ...$v6];
    }

    /** @return list<string>|null */
    private function lookup(string $name, int $type, string $field): ?array
    {
        // The trailing dot keeps the server's own search domains out of the lookup.
        $records = @dns_get_record($name.'.', $type);

        return $records === false ? null : array_column($records, $field);
    }
}
