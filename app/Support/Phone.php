<?php

namespace App\Support;

final class Phone
{
    /** Pakistani mobile numbers become 03001234567, however they were typed. Other numbers lose only their spacing. */
    public static function normalise(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        // +92, 0092 and Excel dropping the leading zero all end in the same ten digits.
        if (preg_match('/^(?:0092|92|0)?(3\d{9})$/', $digits, $match)) {
            return '0' . $match[1];
        }

        return $digits === '' ? null : (str_starts_with(trim((string) $phone), '+') ? '+' : '') . $digits;
    }

    /** A stored number with its country code, such as +923001234567. Null when the country is unknown. */
    public static function international(?string $phone): ?string
    {
        $phone = (string) self::normalise($phone);

        return match (true) {
            (bool) preg_match('/^03\d{9}$/', $phone)      => '+92' . substr($phone, 1),
            (bool) preg_match('/^\+\d{8,15}$/', $phone)   => $phone,
            (bool) preg_match('/^00[1-9]\d{7,14}$/', $phone) => '+' . substr($phone, 2),
            default                                       => null,
        };
    }
}
