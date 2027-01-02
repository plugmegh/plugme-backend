<?php

namespace App\Support;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

/**
 * Turns the usual ways of writing a Ghana phone number into one format.
 */
class GhanaPhoneNumber
{
    private const REGION = 'GH';

    /**
     * Digits, spaces, plus signs, dashes, dots, brackets, and the invisible
     * marks that come along when a number is copied from a contact.
     */
    private const ALLOWED_CHARACTERS = '/^[\p{Nd}\p{Z}\p{Cf}\p{Pd}+.()]+$/u';

    /**
     * Returns the number as `+233...`, or null when it is not valid in Ghana.
     *
     * Other characters are refused first, because the library reads letters as
     * keypad digits and ignores text around a number. Spaces and marks are then
     * removed, because the library stops reading at some of the invisible ones.
     */
    public static function toInternational(string $number): ?string
    {
        if (preg_match(self::ALLOWED_CHARACTERS, $number) !== 1) {
            return null;
        }

        $library = PhoneNumberUtil::getInstance();

        try {
            $parsed = $library->parse(preg_replace('/[^\p{Nd}+]/u', '', $number), self::REGION);
        } catch (NumberParseException) {
            return null;
        }

        return $library->isValidNumberForRegion($parsed, self::REGION)
            ? $library->format($parsed, PhoneNumberFormat::E164)
            : null;
    }
}
