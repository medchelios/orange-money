<?php

namespace Tmoh\OrangeMoney\Support;

/**
 * Guinean phone numbers.
 */
final class GuineaMsisdn
{
    /**
     * National 9-digit form (e.g. 622123456), or null when invalid.
     * Accepts the +224, 224 and 00224 prefixes.
     */
    public static function normalize(?string $raw): ?string
    {
        $digits = (string) preg_replace('/\D/', '', (string) $raw);

        if (str_starts_with($digits, '00224')) {
            $digits = substr($digits, 5);
        } elseif (str_starts_with($digits, '224') && strlen($digits) === 12) {
            $digits = substr($digits, 3);
        }

        return preg_match('/^[678]\d{8}$/', $digits) === 1 ? $digits : null;
    }

    /** Hides the middle digits, for logs and API responses. */
    public static function mask(string $msisdn): string
    {
        $length = strlen($msisdn);

        return $length <= 5
            ? str_repeat('*', $length)
            : substr($msisdn, 0, 3).str_repeat('*', $length - 5).substr($msisdn, -2);
    }
}
