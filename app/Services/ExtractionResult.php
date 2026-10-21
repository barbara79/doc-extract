<?php

namespace App\Services;

final readonly class ExtractionResult
{
    public function __construct(
        public array $fields,
        public array $rawResponse,
        public ?int $inputTokens,
        public ?int $outputTokens,
        public int $latencyMs,
        public float $costUsd,
    ) {}
}