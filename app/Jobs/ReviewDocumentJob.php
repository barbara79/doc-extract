<?php

namespace App\Jobs;

use App\Models\AgentReview;
use App\Models\Document;
use App\Services\InvoiceAgent\InvoiceReviewAgent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ReviewDocumentJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 30;

    // Longer than the agent's own budget, shorter than the queue's retry_after (90).
    public int $timeout = 80;

    public function __construct(public Document $document) {}

    public function handle(InvoiceReviewAgent $agent): void
    {
        $extraction = $this->document->latestExtraction()->first();

        // A human may have approved it already, or an earlier run may have finished.
        if ($this->document->status !== 'needs_review' || ! $extraction
            || AgentReview::where('extraction_id', $extraction->id)->where('status', '!=', 'failed')->exists()) {
            return;
        }

        $outcome = $agent->review($this->document, $extraction);

        AgentReview::updateOrCreate(['extraction_id' => $extraction->id], [
            'status' => $outcome->status,
            'verdict' => $outcome->verdict,
            'summary' => $outcome->summary,
            'suggested_changes' => $outcome->suggestedChanges,
            'steps' => $outcome->steps,
            'input_tokens' => $outcome->inputTokens,
            'output_tokens' => $outcome->outputTokens,
            'cost_usd' => $outcome->costUsd,
            'latency_ms' => $outcome->latencyMs,
        ]);
    }

    // The document stays in needs_review: the agent is a helper, not a required step.
    public function failed(?Throwable $e): void
    {
        $extraction = $this->document->latestExtraction()->first();

        if ($extraction) {
            AgentReview::firstOrCreate(['extraction_id' => $extraction->id], ['status' => 'failed']);
        }
    }
}
