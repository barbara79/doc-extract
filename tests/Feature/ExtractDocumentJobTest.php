<?php

namespace Tests\Feature;

use App\Jobs\ExtractDocumentJob;
use App\Jobs\IndexDocumentJob;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExtractDocumentJobTest extends TestCase
{
    use RefreshDatabase;

    private function createDocument(User $user): Document
    {
        return Document::create([
            'user_id' => $user->id,
            'original_filename' => 'invoice.pdf',
            'file_path' => 'documents/invoice.pdf',
            'document_type' => 'invoice',
            'status' => 'processing',
        ]);
    }

    public function test_reuses_existing_extraction_without_calling_gemini_again(): void
    {
        Http::fake();
        Bus::fake();

        $document = $this->createDocument(User::factory()->create());

        $document->extractions()->create([
            'raw_response' => ['result' => 'already extracted'],
            'extracted_fields' => [
                'invoice_number' => 'INV-001',
                'vendor_name' => 'Test Vendor',
                'total_amount' => 100,
            ],
            'confidence_score' => 90,
        ]);

        $job = new ExtractDocumentJob($document);
        $job->handle(app(\App\Services\GeminiExtractor::class));

        $this->assertDatabaseCount('extractions', 1);
        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
            'status' => 'validated',
        ]);

        Http::assertNothingSent();
        Bus::assertDispatched(IndexDocumentJob::class);
    }

    public function test_marks_low_confidence_extraction_for_review_without_indexing(): void
    {
        Http::fake();
        Bus::fake();

        $document = $this->createDocument(User::factory()->create());

        $document->extractions()->create([
            'raw_response' => ['result' => 'already extracted'],
            'extracted_fields' => [
                'invoice_number' => 'INV-002',
                'vendor_name' => 'Test Vendor',
            ],
            'confidence_score' => 65,
        ]);

        $job = new ExtractDocumentJob($document);
        $job->handle(app(\App\Services\GeminiExtractor::class));

        $this->assertDatabaseCount('extractions', 1);
        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
            'status' => 'needs_review',
        ]);

        Http::assertNothingSent();
        Bus::assertNotDispatched(IndexDocumentJob::class);
    }


    public function test_creates_extraction_and_validates_document_when_confidence_is_high(): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'vendor_name' => 'Test Vendor',
                                'invoice_number' => 'INV-100',
                                'total_amount' => 125.50,
                                'due_date' => '2026-10-22',
                                'line_items' => [],
                                'confidence' => [
                                    'overall' => 95,
                                    'fields' => [
                                        'vendor_name' => 95,
                                        'invoice_number' => 95,
                                        'total_amount' => 95,
                                        'due_date' => 95,
                                    ],
                                ],
                            ]),
                        ]],
                    ],
                ]],
                'usageMetadata' => [
                    'promptTokenCount' => 100,
                    'candidatesTokenCount' => 50,
                ],
            ]),
        ]);

        Bus::fake();

        $user = User::factory()->create();
        $document = $this->createDocument($user);

        // The extractor reads the PDF bytes from this path.
        \Illuminate\Support\Facades\Storage::disk('local')
            ->put($document->file_path, '%PDF-fake-content');

        $job = new ExtractDocumentJob($document);
        $job->handle(app(\App\Services\GeminiExtractor::class));

        $this->assertDatabaseCount('extractions', 1);

        $extraction = $document->extractions()->first();

        $this->assertSame('INV-100', $extraction->extracted_fields['invoice_number']);

        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
            'status' => 'validated',
        ]);

        Http::assertSentCount(1);
        Bus::assertDispatched(IndexDocumentJob::class);
    }

    public function test_creates_extraction_and_marks_document_for_review_when_confidence_is_low(): void
    {
        Http::fake([
            '*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'vendor_name' => 'Test Vendor',
                                'invoice_number' => 'INV-101',
                                'total_amount' => 125.50,
                                'due_date' => null,
                                'line_items' => [],
                                'confidence' => [
                                    'overall' => 60,
                                    'fields' => [
                                        'vendor_name' => 60,
                                        'invoice_number' => 60,
                                        'total_amount' => 60,
                                        'due_date' => 60,
                                    ],
                                ],
                            ]),
                        ]],
                    ],
                ]],
                'usageMetadata' => [
                    'promptTokenCount' => 100,
                    'candidatesTokenCount' => 50,
                ],
            ]),
        ]);

        Bus::fake();

        $user = User::factory()->create();
        $document = $this->createDocument($user);

        \Illuminate\Support\Facades\Storage::disk('local')
            ->put($document->file_path, '%PDF-fake-content');

        $job = new ExtractDocumentJob($document);
        $job->handle(app(\App\Services\GeminiExtractor::class));

        $this->assertDatabaseCount('extractions', 1);

        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
            'status' => 'needs_review',
        ]);

        Http::assertSentCount(1);
        Bus::assertNotDispatched(IndexDocumentJob::class);
    }

}
