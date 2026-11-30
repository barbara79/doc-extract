<?php

namespace App\Services\InvoiceAgent;

use App\Models\Document;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Queries shared by the tools. Always limited to the owner of the document. */
final class OwnerInvoices
{
    public function fromSameVendor(Document $document, ?string $vendor): Collection
    {
        $vendor = self::normalize($vendor);

        if ($vendor === '') {
            return collect();
        }

        return Document::query()
            ->where('user_id', $document->user_id)
            ->whereKeyNot($document->id)
            ->with('latestExtraction')
            ->latest('id')
            ->get()
            ->filter(fn (Document $other) => self::normalize(
                data_get($other->latestExtraction?->extracted_fields, 'vendor_name')
            ) === $vendor)
            ->values();
    }

    public static function normalize(mixed $value): string
    {
        return is_scalar($value) ? Str::lower(Str::squish((string) $value)) : '';
    }

    public static function summary(Document $document): array
    {
        $fields = $document->latestExtraction?->extracted_fields;

        return [
            'document_id' => $document->id,
            'status' => $document->status,
            'invoice_number' => data_get($fields, 'invoice_number'),
            'total_amount' => data_get($fields, 'total_amount'),
            'due_date' => data_get($fields, 'due_date'),
        ];
    }
}
