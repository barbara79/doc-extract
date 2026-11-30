<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

final class GeminiExtractor
{
    // This  method doesn't respect SRP - DIP - Open/Closed Principle. Adding Interface plus a new Extractor respect Liskov as well. => Strategy Pattern
    public function extractFromPdf(string $pdfBytes): ExtractionResult
    {
        $start = microtime(true);

        $response = Http::timeout(60)->post(
            'https://generativelanguage.googleapis.com/v1beta/models/'
            . config('services.gemini.model')
            . ':generateContent?key=' . config('services.gemini.key'),
            [
                'contents' => [[
                    'parts' => [
                        ['inlineData' => [
                            'mimeType' => 'application/pdf',
                            'data' => base64_encode($pdfBytes),
                        ]],
                        ['text' => $this->prompt()],
                    ],
                ]],
                'generationConfig' => ['responseMimeType' => 'application/json'],
            ]
        );

        $response->throw();

        $fields = json_decode($response->json('candidates.0.content.parts.0.text') ?? '', true);

        // LLM output is untrusted: check the shape before anything uses it
        if (! is_array($fields)
            || ! array_key_exists('vendor_name', $fields)
            || ! isset($fields['confidence']['overall'])) {
            throw new \RuntimeException('Gemini returned malformed or incomplete JSON');
        }

        $in = $response->json('usageMetadata.promptTokenCount');
        $out = $response->json('usageMetadata.candidatesTokenCount');

        return new ExtractionResult(
            fields: $fields,
            rawResponse: $response->json(),
            inputTokens: $in,
            outputTokens: $out,
            latencyMs: (int) ((microtime(true) - $start) * 1000),
            costUsd: $this->cost($in, $out),
        );
    }

    private function cost(?int $in, ?int $out): float
    {
        return (
            ($in ?? 0) * config('services.gemini.input_per_million')
            + ($out ?? 0) * config('services.gemini.output_per_million')
        ) / 1_000_000;
    }

    private function prompt(): string
    {
         return <<<PROMPT
            Extract structured invoice data from this document as JSON.

            For each field, also assess your confidence (0-100) based on how
            clearly the value was stated in the document. Use a lower score
            if a value was ambiguous, partially visible, or inferred rather
            than explicitly stated.

            Return exactly this JSON shape:
            {
            "vendor_name": "string or null",
            "invoice_number": "string or null",
            "total_amount": "number or null",
            "tax_amount": "number (total tax or VAT) or null",
            "due_date": "string (YYYY-MM-DD) or null",
            "line_items": [
                { "description": "string", "quantity": number, "unit_price": number, "total_price": number }
            ],
            "confidence": {
                "overall": number,
                "fields": {
                "vendor_name": number,
                "invoice_number": number,
                "total_amount": number,
                "due_date": number
                }
            }
            }

            The document may be in Italian or English — extract and return
            values regardless of source language, keeping JSON keys in English.
            PROMPT;
    }
}


