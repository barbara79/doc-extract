<?php

namespace Tests\Feature;

use App\Jobs\ExtractDocumentJob;
use App\Jobs\ReviewDocumentJob;
use App\Models\Document;
use App\Models\User;
use App\Services\InvoiceAgent\CheckTotalsTool;
use App\Services\InvoiceAgent\FindDuplicatesTool;
use App\Services\InvoiceAgent\InvoiceReviewAgent;
use App\Services\InvoiceAgent\SupplierHistoryTool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InvoiceReviewAgentTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(?User $owner = null, array $fields = [], string $status = 'needs_review'): Document
    {
        $document = Document::create([
            'user_id' => ($owner ?? User::factory()->create())->id,
            'original_filename' => 'invoice.pdf',
            'file_path' => 'documents/invoice.pdf',
            'document_type' => 'invoice',
            'status' => $status,
        ]);

        $document->extractions()->create([
            'raw_response' => [],
            'extracted_fields' => array_merge([
                'vendor_name' => 'Acme Srl',
                'invoice_number' => 'INV-1',
                'total_amount' => 150,
                'due_date' => '2026-12-31',
                'line_items' => [
                    ['description' => 'A', 'quantity' => 2, 'unit_price' => 50, 'total_price' => 100],
                    ['description' => 'B', 'quantity' => 1, 'unit_price' => 20, 'total_price' => 20],
                ],
            ], $fields),
            'confidence_score' => 55,
        ]);

        return $document;
    }

    private function modelCalls(array ...$calls): array
    {
        return [
            'candidates' => [['content' => ['role' => 'model', 'parts' => array_map(
                fn (array $call) => ['functionCall' => $call, 'thoughtSignature' => 'sig-' . $call['name']],
                $calls
            )]]],
            'usageMetadata' => ['promptTokenCount' => 100, 'candidatesTokenCount' => 10, 'thoughtsTokenCount' => 5],
        ];
    }

    private function submit(array $args = []): array
    {
        return ['name' => 'submit_review', 'args' => array_merge(
            ['verdict' => 'needs_correction', 'summary' => 'Lines add up to 120.'],
            $args
        )];
    }

    private function review(Document $document)
    {
        return app(InvoiceReviewAgent::class)->review($document, $document->latestExtraction);
    }

    public function test_check_totals_reports_a_mismatch(): void
    {
        $document = $this->invoice();

        $result = app(CheckTotalsTool::class)->run($document, $document->latestExtraction);

        $this->assertFalse($result['sum_matches_total']);
        $this->assertSame(30.0, $result['difference']);
        $this->assertSame([], $result['inconsistent_lines']);
    }

    public function test_search_tools_only_see_the_owners_invoices(): void
    {
        $owner = User::factory()->create();
        $document = $this->invoice($owner);
        $own = $this->invoice($owner, ['vendor_name' => ' ACME  srl '], 'approved');
        $this->invoice(null, [], 'approved'); // another user, same invoice

        $duplicates = app(FindDuplicatesTool::class)->run($document, $document->latestExtraction);
        $history = app(SupplierHistoryTool::class)->run($document, $document->latestExtraction);

        $this->assertSame([$own->id], array_column($duplicates['matches'], 'document_id'));
        $this->assertSame([$own->id], array_column($history['invoices'], 'document_id'));
    }

    public function test_agent_runs_the_chosen_tool_and_returns_a_suggestion(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push($this->modelCalls(['id' => 'call-1', 'name' => 'check_totals', 'args' => []]))
            ->push($this->modelCalls($this->submit(['suggested_changes' => ['total_amount' => 120]])))]);
        $document = $this->invoice();

        $outcome = $this->review($document);

        $this->assertSame('completed', $outcome->status);
        $this->assertSame(['total_amount' => 120], $outcome->suggestedChanges);
        $this->assertSame(['check_totals', 'submit_review'], array_column($outcome->steps, 'tool'));
        $this->assertSame(200, $outcome->inputTokens);
        $this->assertSame(30, $outcome->outputTokens);
        // The agent proposes; it never writes.
        $this->assertEquals(150, $document->latestExtraction()->first()->extracted_fields['total_amount']);

        $second = Http::recorded()[1][0];
        $body = $second->body();
        $this->assertStringContainsString('"thoughtSignature":"sig-check_totals"', $body);
        $this->assertStringContainsString('"args":{}', $body);
        $this->assertStringContainsString('"id":"call-1"', $body);
        $this->assertStringNotContainsString('key=', $second->url());
    }

    public function test_unknown_tool_is_refused(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push($this->modelCalls(['name' => 'delete_document', 'args' => []]))
            ->push($this->modelCalls($this->submit()))]);
        $document = $this->invoice();

        $outcome = $this->review($document);

        $this->assertArrayHasKey('error', $outcome->steps[0]['result']);
        $this->assertDatabaseHas('documents', ['id' => $document->id]);
    }

    public function test_invalid_answer_is_rejected_and_can_be_retried(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push($this->modelCalls($this->submit(['suggested_changes' => ['status' => 'approved']])))
            ->push($this->modelCalls($this->submit()))]);

        $outcome = $this->review($this->invoice());

        $this->assertArrayHasKey('error', $outcome->steps[0]['result']);
        $this->assertSame('completed', $outcome->status);
        $this->assertSame([], $outcome->suggestedChanges);
    }

    public function test_answer_sent_together_with_a_check_is_not_accepted(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push($this->modelCalls(['name' => 'check_totals', 'args' => []], $this->submit()))
            ->push($this->modelCalls($this->submit()))]);

        $outcome = $this->review($this->invoice());

        $this->assertArrayHasKey('error', $outcome->steps[1]['result']);
        $this->assertSame('completed', $outcome->status);
        Http::assertSentCount(2);
    }

    public function test_agent_stops_at_the_step_limit(): void
    {
        config(['services.gemini.agent_max_steps' => 3]);
        Http::fake(['*' => Http::response($this->modelCalls(['name' => 'check_totals', 'args' => []]))]);

        $outcome = $this->review($this->invoice());

        $this->assertSame('inconclusive', $outcome->status);
        Http::assertSentCount(3);
        $this->assertSame(
            ['submit_review'],
            Http::recorded()[2][0]['toolConfig']['functionCallingConfig']['allowedFunctionNames']
        );
    }

    public function test_job_saves_one_review_and_keeps_the_document_in_review(): void
    {
        Http::fake(['*' => Http::response($this->modelCalls($this->submit()))]);
        $document = $this->invoice();

        ReviewDocumentJob::dispatchSync($document);
        ReviewDocumentJob::dispatchSync($document);

        Http::assertSentCount(1);
        $this->assertDatabaseCount('agent_reviews', 1);
        $this->assertSame('needs_review', $document->fresh()->status);
    }

    public function test_job_skips_documents_already_approved(): void
    {
        Http::fake();

        ReviewDocumentJob::dispatchSync($this->invoice(status: 'approved'));

        Http::assertNothingSent();
        $this->assertDatabaseCount('agent_reviews', 0);
    }

    public function test_failed_job_records_the_failure_without_touching_the_document(): void
    {
        $document = $this->invoice();

        (new ReviewDocumentJob($document))->failed(new \RuntimeException('API down'));

        $this->assertDatabaseHas('agent_reviews', ['status' => 'failed']);
        $this->assertSame('needs_review', $document->fresh()->status);
    }

    public function test_low_confidence_extraction_starts_the_agent(): void
    {
        Bus::fake();

        (new ExtractDocumentJob($this->invoice(status: 'received')))
            ->handle(app(\App\Services\GeminiExtractor::class));

        Bus::assertDispatched(ReviewDocumentJob::class);
    }

    public function test_review_page_includes_the_agent_review(): void
    {
        $document = $this->invoice();
        $document->latestExtraction->agentReview()->create(['status' => 'completed', 'summary' => 'Check VAT.']);

        $this->actingAs($document->user)
            ->get(route('documents.show', $document))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('document.latest_extraction.agent_review.summary', 'Check VAT.'));
    }
}
