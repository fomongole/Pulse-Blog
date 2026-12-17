<?php

namespace App\Support;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

final class Phone
{
    /**
     * Convert any valid phone input to E.164 (e.g. "+256701234567"),
     * or return null when it isn't a valid number.
     */
    public static function normalize(string $raw, ?string $region = null): ?string
    {
        $util = PhoneNumberUtil::getInstance();

        try {
            $number = $util->parse(trim($raw), $region ?? config('pulse.default_phone_region'));
        } catch (NumberParseException) {
            return null;
        }

        return $util->isValidNumber($number)
            ? $util->format($number, PhoneNumberFormat::E164)
            : null;
    }
}