<?php

namespace Tests\Feature;

use App\Services\GeminiEmbedder;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiEmbedderTest extends TestCase
{
    public function test_returns_embedding_values_from_gemini_response(): void
    {
        $values = array_fill(0, 768, 0.1);

        Http::fake([
            '*' => Http::response([
                'embedding' => [
                    'values' => $values,
                ],
            ]),
        ]);

        $result = app(GeminiEmbedder::class)->embed('Example invoice text');

        $this->assertSame($values, $result);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), ':embedContent')
                && $request['content']['parts'][0]['text'] === 'Example invoice text'
                && $request['outputDimensionality'] === 768;
        });
    }

    public function test_throws_exception_when_gemini_returns_an_http_error(): void
    {
        Http::fake([
            '*' => Http::response(['error' => ['message' => 'Invalid request']], 400),
        ]);

        $this->expectException(\Illuminate\Http\Client\RequestException::class);

        app(GeminiEmbedder::class)->embed('Example invoice text');
    }


    public function test_throws_exception_when_embedding_is_missing(): void
    {
        Http::fake([
            '*' => Http::response(['embedding' => []]),
        ]);

        $this->expectException(\UnexpectedValueException::class);

        app(\App\Services\GeminiEmbedder::class)->embed('Example text');
    }

    public function test_throws_exception_when_embedding_has_wrong_dimension(): void
    {
        Http::fake([
            '*' => Http::response([
                'embedding' => [
                    'values' => array_fill(0, 10, 0.1),
                ],
            ]),
        ]);

        $this->expectException(\UnexpectedValueException::class);

        app(\App\Services\GeminiEmbedder::class)->embed('Example text');
    }

}
