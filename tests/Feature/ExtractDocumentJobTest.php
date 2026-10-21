<?php

namespace Tests\Feature;

use App\Jobs\ExtractDocumentJob;
use App\Jobs\IndexDocumentJob;
use App\Models\Document;
use App\Models\User;
use App\Services\GeminiExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class ExtractDocumentJobTest extends TestCase
{
    use RefreshDatabase;

    private function makeDocument(): Document
    {
        Storage::fake('local');
        Storage::disk('local')->put('documents/invoice.pdf', 'fake-pdf-bytes');

        return Document::create([
            'user_id' => User::factory()->create()->id,
            'original_filename' => 'invoice.pdf',
            'file_path' => 'documents/invoice.pdf',
            'document_type' => 'invoice',
            'status' => 'processing',
        ]);
    }

    private function fakeGemini(array $fields): void
    {
        Http::fake(['*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode($fields)]]]]],
            'usageMetadata' => ['promptTokenCount' => 1000, 'candidatesTokenCount' => 500],
        ])]);
    }

    #[DataProvider('statusCases')]
    public function test_status_depends_on_confidence(int|float $confidence, string $expected): void
    {
        Queue::fake();
        $document = $this->makeDocument();
        $this->fakeGemini(['vendor_name' => 'Acme', 'confidence' => ['overall' => $confidence]]);

        (new ExtractDocumentJob($document))->handle(app(GeminiExtractor::class));

        $this->assertSame($expected, $document->fresh()->status);

        $expected === 'validated'
            ? Queue::assertPushed(IndexDocumentJob::class)
            : Queue::assertNotPushed(IndexDocumentJob::class);
    }

    public static function statusCases(): array
    {
        return [
            'low confidence'        => [60, 'needs_review'],
            'just below threshold'  => [79.9, 'needs_review'],
            'exactly at threshold'  => [80, 'validated'],
            'high confidence'       => [95, 'validated'],
        ];
    }

    public function test_missing_confidence_is_rejected_and_nothing_is_saved(): void
    {
        Queue::fake();
        $document = $this->makeDocument();
        $this->fakeGemini(['vendor_name' => 'Acme']); // no confidence key

        try {
            (new ExtractDocumentJob($document))->handle(app(GeminiExtractor::class));
            $this->fail('Expected a RuntimeException');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('malformed', $e->getMessage());
        }

        $this->assertSame(0, $document->extractions()->count());
        $this->assertSame('processing', $document->fresh()->status);
    }

    public function test_running_twice_makes_one_extraction_and_one_api_call(): void
    {
        Queue::fake();
        $document = $this->makeDocument();
        $this->fakeGemini(['vendor_name' => 'Acme', 'confidence' => ['overall' => 90]]);

        $job = new ExtractDocumentJob($document);
        $job->handle(app(GeminiExtractor::class));
        $job->handle(app(GeminiExtractor::class));

        $this->assertSame(1, $document->extractions()->count());
        Http::assertSentCount(1);
    }
}