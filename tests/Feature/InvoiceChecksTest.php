<?php

namespace Tests\Feature;

use App\Jobs\ExtractDocumentJob;
use App\Jobs\ReviewDocumentJob;
use App\Models\Document;
use App\Models\User;
use App\Services\GeminiExtractor;
use App\Services\InvoiceChecks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InvoiceChecksTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(array $fields = [], ?User $owner = null): Document
    {
        $document = Document::create([
            'user_id' => ($owner ?? User::factory()->create())->id,
            'original_filename' => 'invoice.pdf',
            'file_path' => 'documents/invoice.pdf',
            'document_type' => 'invoice',
            'status' => 'received',
        ]);

        $document->extractions()->create([
            'raw_response' => [],
            'extracted_fields' => array_merge([
                'vendor_name' => 'Acme',
                'invoice_number' => 'INV-1',
                'total_amount' => 122,
                'tax_amount' => 22,
                'due_date' => null,
                'line_items' => [
                    ['description' => 'A', 'quantity' => 2, 'unit_price' => 50, 'total_price' => 100],
                ],
                'confidence' => ['overall' => 95, 'fields' => ['total_amount' => 95, 'due_date' => 0]],
            ], $fields),
            'confidence_score' => 95,
        ]);

        return $document;
    }

    private function reasons(Document $document): array
    {
        return app(InvoiceChecks::class)->reviewReasons($document, $document->latestExtraction);
    }

    public function test_consistent_invoice_with_tax_passes(): void
    {
        $this->assertSame([], $this->reasons($this->invoice()));
    }

    public static function wrongInvoices(): array
    {
        return [
            'wrong total' => [['total_amount' => 999]],
            'wrong line' => [['line_items' => [['description' => 'A', 'quantity' => 3, 'unit_price' => 50, 'total_price' => 100]]]],
            'symbols in vendor' => [['vendor_name' => '@@#Acme%%']],
            'strange invoice number' => [['invoice_number' => '??12§§']],
            'impossible date' => [['due_date' => '2026-02-30']],
            'negative total' => [['total_amount' => -122]],
            'unreadable line' => [['line_items' => [['description' => "\u{FFFD}\u{FFFD}", 'quantity' => 2, 'unit_price' => 50, 'total_price' => 100]]]],
            'missing number' => [['invoice_number' => null]],
            'total is text' => [['total_amount' => '1.234,50']],
            'doubtful field' => [['confidence' => ['overall' => 95, 'fields' => ['vendor_name' => 40]]]],
        ];
    }

    #[DataProvider('wrongInvoices')]
    public function test_confident_but_wrong_invoice_goes_to_review(array $fields): void
    {
        Bus::fake();
        $document = $this->invoice($fields);

        (new ExtractDocumentJob($document))->handle(app(GeminiExtractor::class));

        $this->assertSame('needs_review', $document->fresh()->status);
        Bus::assertDispatched(ReviewDocumentJob::class);
    }

    public function test_duplicate_is_flagged(): void
    {
        $owner = User::factory()->create();
        $this->invoice(owner: $owner);

        $this->assertSame(
            ['Another invoice has the same vendor and number.'],
            $this->reasons($this->invoice(owner: $owner))
        );
    }
}
