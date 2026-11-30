<?php

namespace App\Services;

use App\Models\DocumentChunk;
use App\Models\User;
use Illuminate\Support\Collection;

final class DocumentSearch
{
    public function __construct(private GeminiEmbedder $embedder) {}
// selecting k=5 most relevant results
    public function topK(User $user, string $question, int $k = 5): Collection
    {
        
        $q = $this->embedder->embed($question);


        return DocumentChunk::query()
            ->whereHas('document', fn ($d) => $d->where('user_id', $user->id)) // scoped to this user
            ->get()
            ->map(fn ($c) => ['chunk' => $c, 'score' => $this->cosine($q, $c->embedding)])
            ->sortByDesc('score')
            ->take($k)
            ->values();
    }    
// cosine similarity: a measure of similarity which compares numerical rappresentations
    private function cosine(array $a, array $b): float
    {
        $dot = $na = $nb = 0.0;
        foreach ($a as $i => $v) {
            $dot += $v * $b[$i];
            $na += $v * $v;
            $nb += $b[$i] * $b[$i];
        }

        return $dot / ((sqrt($na) * sqrt($nb)) ?: 1);
    }
}