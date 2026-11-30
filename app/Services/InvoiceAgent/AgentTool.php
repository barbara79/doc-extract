<?php

namespace App\Services\InvoiceAgent;

use App\Models\Document;
use App\Models\Extraction;

/**
 * A read-only check the agent may choose to run.
 *
 * Tools take no arguments from the model: they are always scoped to the
 * document under review and its owner, so the model cannot reach other data.
 */
interface AgentTool
{
    public function name(): string;

    public function description(): string;

    public function run(Document $document, Extraction $extraction): array;
}
