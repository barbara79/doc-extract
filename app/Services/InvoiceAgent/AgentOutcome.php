<?php

namespace App\Services\InvoiceAgent;

final readonly class AgentOutcome
{
    public function __construct(
        public string $status, // 'completed' or 'inconclusive'
        public ?string $verdict,
        public ?string $summary,
        public array $suggestedChanges,
        public array $steps,
        public int $inputTokens,
        public int $outputTokens,
        public float $costUsd,
        public int $latencyMs,
    ) {}
}
