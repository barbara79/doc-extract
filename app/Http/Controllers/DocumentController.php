<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDocumentRequest;
use App\Jobs\ExtractDocumentJob;
use App\Models\Document;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use App\Policies\DocumentPolicy;
use App\Http\Requests\UpdateExtractionRequest;
use App\Jobs\IndexDocumentJob;
use Illuminate\Support\Facades\DB;

class DocumentController extends Controller
{
    public function index(): Response
    {
        $documents = auth()->user()->documents()->latest()->limit(20)->get();

        return inertia('Documents/Index', 
        [
            'documents' => $documents,
        ]);
    }

    public function store(StoreDocumentRequest $request): RedirectResponse
    {
        $file = $request->file('file');
        $path = $file->store('documents');

        $document = auth()->user()->documents()->create([
            'original_filename' => $file->getClientOriginalName(),
            'file_path' => $path,
            'document_type' => $request->input('document_type'),
        ]);

        ExtractDocumentJob::dispatch($document);

        return redirect()->route('documents.index');
    }

    public function show(Document $document): Response
    {
        $this->authorize('view', $document);
        $document->load('latestExtraction');

        return inertia('Documents/Show', [
            'document' => $document,
        ]);
    }

    public function update(UpdateExtractionRequest $request, Document $document): RedirectResponse
    {
        $this->authorize('update', $document);

        $extraction = $document->latestExtraction;

        if (! $extraction) {
            abort(404, 'No extraction found for this document.');
        }

        $correctedData = array_merge(
            $extraction->extracted_fields ?? [],
            $request->validated()
        );
        DB::transaction(function () use ($extraction, $correctedData, $document) {
            $extraction->update([
                'extracted_fields' => $correctedData
            ]);
            $document->update(['status' => 'approved']);
        });

        IndexDocumentJob::dispatch($document)->afterCommit();

        return redirect()->route('documents.show', $document);
    }
}
