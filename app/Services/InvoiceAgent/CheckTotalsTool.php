<?php

namespace App\Services\InvoiceAgent;

use App\Models\Document;
use App\Models\Extraction;

final class CheckTotalsTool implements AgentTool
{
    private const TOLERANCE = 0.01;

    public function name(): string
    {
        return 'check_totals';
    }

    public function description(): string
    {
        return 'Recomputes the line items and compares their sum with the total amount.';
    }

    public function run(Document $document, Extraction $extraction): array
    {
        $total = data_get($extraction->extracted_fields, 'total_amount');
        $items = data_get($extraction->extracted_fields, 'line_items');

        if (! is_numeric($total) || ! is_array($items) || $items === []) {
            return ['checked' => false, 'reason' => 'Total amount or line items are missing.'];
        }

        $sum = 0.0;
        $inconsistentLines = [];

        foreach (array_values($items) as $index => $item) {
            $lineTotal = data_get($item, 'total_price');

            if (! is_numeric($lineTotal)) {
                return ['checked' => false, 'reason' => 'A line item has no numeric total.'];
            }

            $sum += (float) $lineTotal;

            $quantity = data_get($item, 'quantity');
            $unitPrice = data_get($item, 'unit_price');

            if (is_numeric($quantity) && is_numeric($unitPrice)
                && $this->differs($quantity * $unitPrice, (float) $lineTotal)) {
                $inconsistentLines[] = $index + 1;
            }
        }

        // Line items are often net of tax, so the total may equal their sum plus tax.
        $tax = data_get($extraction->extracted_fields, 'tax_amount');
        $matches = ! $this->differs((float) $total, $sum)
            || (is_numeric($tax) && ! $this->differs((float) $total, $sum + (float) $tax));

        return [
            'checked' => true,
            'tax_amount' => is_numeric($tax) ? round((float) $tax, 2) : null,
            'total_amount' => round((float) $total, 2),
            'line_items_sum' => round($sum, 2),
            'difference' => round((float) $total - $sum, 2),
            'sum_matches_total' => $matches,
            'inconsistent_lines' => $inconsistentLines,
            'note' => 'A difference can be legitimate, for example discounts, shipping or tax that was not extracted.',
        ];
    }

    private function differs(float $a, float $b): bool
    {
        return abs(round($a - $b, 2)) > self::TOLERANCE;
    }
}
