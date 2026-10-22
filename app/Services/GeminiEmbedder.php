<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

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

        $values = $response->json('embedding.values');

        if (
            ! is_array($values)
            || count($values) !== 768
            || array_filter($values, fn ($value) => ! is_numeric($value))
        ) {
            throw new UnexpectedValueException(
                'Gemini returned an invalid embedding vector; expected 768 numeric values.'
            );
        }

        return $values;
    }
}
