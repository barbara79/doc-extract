<?php

namespace App\Services;

use DateTimeImmutable;

/**
 * Checks that extracted values look like what they claim to be.
 * Strict on purpose: a false alarm costs one human check, a miss stores bad data.
 */
final class FieldFormat
{
    private const PLACEHOLDERS = ['n/a', 'na', 'null', 'none', 'unknown', 'string', 'sconosciuto', 'xxx'];

    // Letters, digits, spaces and the punctuation found in company names.
    private const VENDOR = '/^[\p{L}\p{M}\p{N} .,&\'’"\-–\/()+]+$/u';

    // Groups of letters and digits joined by one separator, e.g. "INV-001" or "FPR 12/26".
    private const INVOICE_NUMBER = '/^[A-Za-z0-9]+(?:(?: ?[\-\/_.] ?| )[A-Za-z0-9]+){0,4}$/';

    public static function isVendorName(mixed $value): bool
    {
        if (! is_string($value) || self::isPlaceholder($value)) {
            return false;
        }

        $value = trim($value);
        $length = mb_strlen($value);
        $letters = preg_match_all('/\p{L}/u', $value);

        return $length >= 2 && $length <= 100
            && preg_match(self::VENDOR, $value) === 1
            && $letters >= 1
            && $letters / $length >= 0.4
            && preg_match('/[,&\'’"\-\/()+]{3,}|\.{2,}|(.)\1{3,}/u', $value) === 0;
    }

    public static function isInvoiceNumber(mixed $value): bool
    {
        if (! is_string($value) && ! is_int($value)) {
            return false;
        }

        $value = trim((string) $value);

        return strlen($value) <= 30
            && preg_match(self::INVOICE_NUMBER, $value) === 1
            && preg_match('/\d/', $value) === 1
            // A date read into the wrong field.
            && preg_match('/^(\d{4}[\-\/.]\d{2}[\-\/.]\d{2}|\d{2}[\-\/.]\d{2}[\-\/.]\d{4})$/', $value) === 0;
    }

    public static function isDate(mixed $value): bool
    {
        // Checked first: createFromFormat() throws on null bytes.
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            return false;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    /** Readable text: has a letter or digit, no control or unreadable characters. */
    public static function isText(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/[\p{L}\p{N}]/u', $value) === 1
            && preg_match('/[\x{FFFD}\p{Co}\p{Cn}]|[^\P{Cc}\r\n\t]/u', $value) === 0
            && preg_match('/[^\p{L}\p{N}\s.\-_*=]{4,}/u', $value) === 0;
    }

    private static function isPlaceholder(string $value): bool
    {
        return in_array(mb_strtolower(trim($value)), self::PLACEHOLDERS, true);
    }
}
