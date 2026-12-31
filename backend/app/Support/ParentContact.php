<?php

declare(strict_types=1);

namespace eSpace\App\Support;

/** A parent's phone number and private link, written the way WhatsApp and the email need them */
final class ParentContact
{
    /**
     * A phone number as WhatsApp wants it: country code first, digits only ("0772 123456",
     * "772123456" - Excel drops the first 0 - and "+256 772 123456" all give 256772123456).
     * A cell with two numbers gives the first good one. Null when it is not a phone number.
     * Numbers with no country code are taken as Ugandan.
     */
    public static function whatsapp(?string $raw): ?string
    {
        foreach (preg_split('/[,;\/&|\n]|\bor\b/i', (string) $raw) ?: [] as $part) {
            $part = preg_replace('/\.0+$/', '', trim($part));
            if ($part === '' || preg_match('/[a-z]/i', $part)) {
                continue; // words, or a number Excel shortened to 2.56772E+11
            }
            $plus = str_starts_with($part, '+');
            $d = preg_replace('/\D/', '', $part);
            if (!$plus && str_starts_with($d, '00')) {
                $d = substr($d, 2);
                $plus = true;
            }
            if (preg_match('/^2560(\d{9})$/', $d, $m)) {
                $d = '256' . $m[1]; // "+256 0772..."
            }
            if (str_starts_with($d, '256')) {
                if (strlen($d) === 12) {
                    return $d;
                }
                continue;
            }
            if ($plus) {
                if (preg_match('/^[1-9]\d{7,14}$/', $d)) {
                    return $d;
                }
                continue;
            }
            if (preg_match('/^0([1-9]\d{8})$/', $d, $m) || preg_match('/^([2-7]\d{8})$/', $d, $m)) {
                return '256' . $m[1];
            }
            if (preg_match('/^[1-9]\d{10,14}$/', $d)) {
                return $d; // another country's number, written with its code
            }
        }
        return null;
    }

    /**
     * A parent's private page. The link names its school (?school=kings) for every school but the
     * home one, because a parent has no session to say which school's database to read.
     */
    public static function url(string $siteUrl, string $token, ?string $schoolCode): string
    {
        $url = rtrim($siteUrl, '/') . '/parent/' . $token;
        return $schoolCode === null || $schoolCode === '' || $schoolCode === Tenant::homeCode()
            ? $url
            : $url . '?school=' . rawurlencode($schoolCode);
    }
}
