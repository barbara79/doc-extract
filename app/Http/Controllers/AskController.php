<?php

namespace App\Http\Controllers;

use App\Services\DocumentQa;
use Illuminate\Http\Request;
use Inertia\Response;

class AskController extends Controller
{
    public function show(): Response
    {
        return inertia('Ask');
    }

    public function ask(Request $request, DocumentQa $qa): JsonResponse
    {
        $data = $request->validate(['question' => ['required', 'string', 'max:500']]);

        return response()->json($qa->ask($request->user(), $data['question']));
    }
}
