<?php

namespace App\Services\InvoiceAgent;

use App\Models\Document;
use App\Models\Extraction;

final class FindDuplicatesTool implements AgentTool
{
    public function __construct(private OwnerInvoices $invoices) {}

    public function name(): string
    {
        return 'find_duplicates';
    }

    public function description(): string
    {
        return "Looks for other invoices of this user with the same vendor and invoice number.";
    }

    public function run(Document $document, Extraction $extraction): array
    {
        $vendor = data_get($extraction->extracted_fields, 'vendor_name');
        $number = OwnerInvoices::normalize(data_get($extraction->extracted_fields, 'invoice_number'));

        if (OwnerInvoices::normalize($vendor) === '' || $number === '') {
            return ['checked' => false, 'reason' => 'Vendor name or invoice number is missing.'];
        }

        $matches = $this->invoices->fromSameVendor($document, $vendor)
            ->filter(fn (Document $other) => OwnerInvoices::normalize(
                data_get($other->latestExtraction?->extracted_fields, 'invoice_number')
            ) === $number)
            ->take(5)
            ->map(fn (Document $other) => OwnerInvoices::summary($other))
            ->values()
            ->all();

        return ['checked' => true, 'matches' => $matches];
    }
}
