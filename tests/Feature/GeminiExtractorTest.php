<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use App\Services\GeminiExtractor;
use Illuminate\Support\Facades\Http;

class GeminiExtractorTest extends TestCase
{
    public function test_it_parses_fields_and_computes_cost(): void
    {
        config([
            'services.gemini.input_per_million' => 1.0,
            'services.gemini.output_per_million' => 2.0,
        ]);

        Http::fake([
            '*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'vendor_name' => 'Acme',
                    'confidence' => ['overall' => 95],
                ])]]]]],
                'usageMetadata' => ['promptTokenCount' => 1000, 'candidatesTokenCount' => 500],
            ]),
        ]);

        $result = app(GeminiExtractor::class)->extractFromPdf('fake-pdf-bytes');

        $this->assertSame('Acme', $result->fields['vendor_name']);
        $this->assertEqualsWithDelta(0.002, $result->costUsd, 1e-9);
    }

    public function test_it_rejects_malformed_output(): void
    {
        Http::fake(['*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => 'not json']]]]],
        ])]);

        $this->expectException(\RuntimeException::class);
        app(GeminiExtractor::class)->extractFromPdf('x');
    }

}
