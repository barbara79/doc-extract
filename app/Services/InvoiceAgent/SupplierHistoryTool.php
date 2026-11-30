<?php

namespace App\Services\InvoiceAgent;

use App\Models\Document;
use App\Models\Extraction;

final class SupplierHistoryTool implements AgentTool
{
    public function __construct(private OwnerInvoices $invoices) {}

    public function name(): string
    {
        return 'supplier_history';
    }

    public function description(): string
    {
        return 'Returns up to 5 recent validated or approved invoices from the same vendor.';
    }

    public function run(Document $document, Extraction $extraction): array
    {
        $vendor = data_get($extraction->extracted_fields, 'vendor_name');

        if (OwnerInvoices::normalize($vendor) === '') {
            return ['checked' => false, 'reason' => 'Vendor name is missing.'];
        }

        $history = $this->invoices->fromSameVendor($document, $vendor)
            ->filter(fn (Document $other) => in_array($other->status, ['validated', 'approved'], true))
            ->take(5)
            ->map(fn (Document $other) => OwnerInvoices::summary($other))
            ->values()
            ->all();

        return ['checked' => true, 'invoices' => $history];
    }
}
