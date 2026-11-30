<?php

namespace App\Jobs;

use App\Models\Document;
use App\Services\GeminiExtractor;
use App\Services\InvoiceChecks;
use GuzzleHttp\Psr7\Request;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ExtractDocumentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public Document $document)
    {
        
    }

    public function backoff(): array
    {
        return [10, 30, 60];
    }
// better change GeminiExtractor with ExtractorInterface so Dependency Invertion Priciple is applied and Strategy Pattern used
    public function handle(GeminiExtractor $geminiExtractor, ?InvoiceChecks $checks = null): void
    {
        // Reuse a saved extraction so a retry never pays for the LLM call twice,
        // but still run the steps below if an earlier attempt died after saving.
        $extraction = $this->document
            ->extractions()
            ->latest('id')->first();

        if (! $extraction) {
            try {
                $result = $geminiExtractor->extractFromPdf(
                    Storage::disk('local')->get($this->document->file_path)
                );
            } catch (RequestException $e) {
                if (in_array($e->response->status(), [400, 401, 403, 404], true)) {
                    $this->fail($e);
                    return;
                }
                throw $e;
            }

            $extraction = $this->document->extractions()->create([
                'raw_response' => $result->rawResponse,
                'extracted_fields' => $result->fields,
                'confidence_score' => (float) data_get($result->fields, 'confidence.overall', 0),
                'input_tokens' => $result->inputTokens,
                'output_tokens' => $result->outputTokens,
                'cost_usd' => $result->costUsd,
                'latency_ms' => $result->latencyMs,
            ]);
        }

        $checks ??= app(InvoiceChecks::class);
        $status = $checks->reviewReasons($this->document, $extraction) === [] ? 'validated' : 'needs_review';
        $this->document->update(['status' => $status]);

        if ($status === 'validated') {
            IndexDocumentJob::dispatch($this->document);
        } else {
            ReviewDocumentJob::dispatch($this->document);
        }
    }

    public function failed(Throwable $e): void
    {
        $this->document->update(['status' => 'failed']);
    }
}
