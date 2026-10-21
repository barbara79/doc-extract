<?php

namespace App\Services;

use App\Models\Document;

final class DocumentIndexer
{
    public function __construct(private GeminiEmbedder $embedder) {}

    public function index(Document $document): void
    {
        $fields = $document->latestExtraction?->extracted_fields;
        if (! $fields) {
            return;
        }

        $document->chunks()->delete();

        foreach ($this->chunks($document, $fields) as $text) {
            $document->chunks()->create([
                'content' => $text,
                'embedding' => $this->embedder->embed($text),
            ]);
        }
    }

    private function chunks(Document $document, array $fields): array
    {
        $header = sprintf(
            'Invoice %s from %s (file %s), total %s, due %s.',
            $fields['invoice_number'] ?? 'unknown',
            $fields['vendor_name'] ?? 'unknown',
            $document->original_filename,
            $fields['total_amount'] ?? 'unknown',
            $fields['due_date'] ?? 'unknown',
        );
        $chunks = [$header];

        foreach ($fields['line_items'] ?? [] as $item) {
            $chunks[] = sprintf(
                '%s Line item: %s, quantity %s, unit price %s, total %s.',
                $header,
                $item['description'] ?? '',
                $item['quantity'] ?? '',
                $item['unit_price'] ?? '',
                $item['total_price'] ?? '',
            );
        }

        return $chunks;
    }
}