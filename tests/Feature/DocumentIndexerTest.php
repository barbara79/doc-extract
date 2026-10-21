<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\User;
use App\Services\DocumentIndexer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DocumentIndexerTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_header_chunk_plus_one_chunk_per_line_item(): void
    {
        Http::fake([
            '*' => Http::response([
                'embedding' => ['values' => array_fill(0, 768, 0.1)],
            ]),
        ]);

        $user = User::factory()->create();

        $document = Document::create([
            'user_id' => $user->id,
            'original_filename' => 'invoice.pdf',
            'file_path' => 'documents/invoice.pdf',
            'document_type' => 'invoice',
            'status' => 'validated',
        ]);

        $document->extractions()->create([
            'raw_response' => [],
            'extracted_fields' => [
                'invoice_number' => '12',
                'vendor_name' => 'Dott.ssa Rossi',
                'total_amount' => 85.00,
                'due_date' => null,
                'line_items' => [
                    ['description' => 'Seduta psicoterapeutica', 'quantity' => 1, 'unit_price' => 81.34, 'total_price' => 81.34],
                    ['description' => "Bollo sull'originale", 'quantity' => 1, 'unit_price' => 2, 'total_price' => 2],
                    ['description' => 'CAP 2%', 'quantity' => 1, 'unit_price' => 1.66, 'total_price' => 1.66],
                ],
            ],
            'confidence_score' => 90,
        ]);

        app(DocumentIndexer::class)->index($document->fresh());

        $chunks = $document->chunks()->pluck('content');

        $this->assertCount(4, $chunks);
        $this->assertStringContainsString("Bollo sull'originale", $chunks->implode(' '));

        foreach ($chunks->skip(1) as $chunk) {
            $this->assertStringStartsWith('Invoice 12 from Dott.ssa Rossi', $chunk);
        }
    }
}