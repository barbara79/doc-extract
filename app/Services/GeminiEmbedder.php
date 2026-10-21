<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

final class GeminiEmbedder
{
    public function embed(string $text): array
    {
        $model = config('services.gemini.embedding_model');

        $response = Http::timeout(30)->post(
            "https://generativelanguage.googleapis.com/v1beta/models/{$model}:embedContent?key="
            . config('services.gemini.key'),
            [
                'content' => ['parts' => [['text' => $text]]],
                'outputDimensionality' => 768, 
            ]
        );
        $response->throw();

        return $response->json('embedding.values');
    }
}