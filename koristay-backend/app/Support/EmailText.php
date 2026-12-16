<?php

namespace App\Support;

/** Names are typed by guests and tenants but reach other people from KoriStay's own address. */
final class EmailText
{
    /** Validation rule for names that appear in emails. */
    public const NO_WEB_ADDRESS = 'not_regex:~://|www\.~i';

    /**
     * Separates anything shaped like a web address, so mail apps do not turn it into a link.
     * Ordinary names keep their meaning: "Moh.Rizki" becomes "Moh. Rizki".
     */
    public static function plain(string $text): string
    {
        return preg_replace('~\.(?=\pL)|:(?=//)~u', '$0 ', $text);
    }
}
