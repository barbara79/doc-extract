<?php

namespace App\Jobs;

use App\Models\Document;
use App\Services\DocumentIndexer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class IndexDocumentJob implements ShouldQueue
{
    use Queueable;


    public function __construct(public Document $document){}

    public function handle(DocumentIndexer $indexer): void
    {
        $indexer->indexDocument($this->document);
    }
}
