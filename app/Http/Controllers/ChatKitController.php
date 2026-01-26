<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class ChatKitController extends Controller
{
    public function __invoke(Request $request)
    {
        $request->validate([
            'user_id' => 'required|uuid',
        ], [
            'user_id.required' => 'ID INVALIDO',
            'user_id.uuid' => 'ID INVALIDO',
        ]);

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
            'OpenAI-Beta'  => 'chatkit_beta=v1',
            'Authorization'=> 'Bearer ' . config('openai.api_key'),
        ])
            ->timeout(10)
            ->retry(2, 200) // 2 tentativas con backoff de 200ms
            ->post("https://api.openai.com/v1/chatkit/sessions", [
                'workflow' => ['id' => config('openai.workflow_id')],
                'user' => $request->user_id,
            ]);

        // Lanza excepción con detalles si no es 2xx
        if ($response->failed()) {
            $response->throw();
        }

        $json = $response->json();
        return $json;
    }
}

