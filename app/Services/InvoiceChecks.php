<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Extraction;
use App\Services\InvoiceAgent\CheckTotalsTool;
use App\Services\InvoiceAgent\FindDuplicatesTool;

/**
 * Deterministic checks run before a document can be validated automatically.
 * The model's own confidence score is not enough: it can be sure and wrong.
 */
final class InvoiceChecks
{
    private const MIN_CONFIDENCE = 80;

    private const REQUIRED = ['vendor_name', 'invoice_number', 'total_amount'];

    public function __construct(
        private CheckTotalsTool $totals,
        private FindDuplicatesTool $duplicates,
    ) {}

    /** @return string[] why a human should look at it; empty means it can be validated */
    public function reviewReasons(Document $document, Extraction $extraction): array
    {
        $fields = $extraction->extracted_fields ?? [];
        $reasons = [];

        if ($extraction->confidence_score < self::MIN_CONFIDENCE) {
            $reasons[] = 'Overall confidence is below ' . self::MIN_CONFIDENCE . '%.';
        }

        foreach (self::REQUIRED as $field) {
            if (blank($fields[$field] ?? null)) {
                $reasons[] = "Missing field: {$field}.";
            }
        }

        if (filled($fields['vendor_name'] ?? null) && ! FieldFormat::isVendorName($fields['vendor_name'])) {
            $reasons[] = 'The vendor name does not look like a company or person name.';
        }

        if (filled($fields['invoice_number'] ?? null) && ! FieldFormat::isInvoiceNumber($fields['invoice_number'])) {
            $reasons[] = 'The invoice number has an unexpected format.';
        }

        if (filled($fields['total_amount'] ?? null)) {
            if (! is_numeric($fields['total_amount'])) {
                $reasons[] = 'The total amount is not a number.';
            } elseif ($fields['total_amount'] <= 0) {
                $reasons[] = 'The total amount is zero or negative.';
            }
        }

        if (filled($fields['due_date'] ?? null) && ! FieldFormat::isDate($fields['due_date'])) {
            $reasons[] = 'The due date is not a valid date.';
        }

        foreach ((array) ($fields['line_items'] ?? []) as $index => $item) {
            if (! FieldFormat::isText(data_get($item, 'description'))) {
                $reasons[] = 'Unreadable description on line ' . ((int) $index + 1) . '.';
            }
        }

        foreach (data_get($fields, 'confidence.fields', []) as $field => $score) {
            // A due date that is simply not on the invoice is not a problem.
            if (filled($fields[$field] ?? null) && $score < self::MIN_CONFIDENCE) {
                $reasons[] = "Low confidence on {$field}.";
            }
        }

        if (filled($fields['line_items'] ?? null) && is_numeric($fields['total_amount'] ?? null)) {
            $totals = $this->totals->run($document, $extraction);

            if (! $totals['checked']) {
                $reasons[] = 'The line items could not be checked.';
            } else {
                if (! $totals['sum_matches_total']) {
                    $reasons[] = 'The line items do not add up to the total.';
                }
                if ($totals['inconsistent_lines'] !== []) {
                    $reasons[] = 'Quantity times unit price is wrong on line ' . implode(', ', $totals['inconsistent_lines']) . '.';
                }
            }
        }

        if (($this->duplicates->run($document, $extraction)['matches'] ?? []) !== []) {
            $reasons[] = 'Another invoice has the same vendor and number.';
        }

        return $reasons;
    }
}
