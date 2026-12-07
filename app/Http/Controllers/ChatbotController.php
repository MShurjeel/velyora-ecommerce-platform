<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ChatbotController extends Controller
{
    public function chat(Request $request)
    {
        $request->validate([
            'message' => 'required|string|max:1000',
        ]);

        $apiKey = config('services.gemini.api_key');
        // Ensure no extra 'models/' prefix is in the string
        $model = config('services.gemini.model') ?: 'gemini-3.6-flash';
        $model = str_replace('models/', '', $model);

        if (!$apiKey) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Gemini API key is not configured.'
            ], 500);
        }
        
        // Direct Google API endpoint
        $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

        try {
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
            ])->timeout(60)->post($endpoint, [
                'system_instruction' => [
                    'parts' => [
                        ['text' => 'You are a helpful, polite customer support assistant for the Velyora online store. Answer concisely and professionally. You can format responses using HTML tags such as <b>, <i>, <br>, and clickable links <a href="...">label</a> to guide customers to store pages or products (for example: <a href="/products">Browse Catalog</a>, <a href="/my-orders">My Orders</a>, <a href="/contact">Contact Support</a>, or <a href="/cart">View Cart</a>). You can also use Markdown formatting like **bold** and [text](url).']
                    ]
                ],
                'contents' => [
                    [
                        'role' => 'user',
                        'parts' => [
                            ['text' => $request->input('message')]
                        ]
                    ]
                ]
            ]);

            if ($response->successful()) {
                $data = $response->json();
                $reply = $data['candidates'][0]['content']['parts'][0]['text'] ?? 'No response generated.';

                return response()->json([
                    'status' => 'success',
                    'reply'  => $reply
                ]);
            }

            Log::error('Gemini API Error Response', [
                'status' => $response->status(),
                'body'   => $response->body()
            ]);

            return response()->json([
                'status'  => 'error',
                'message' => 'API returned status ' . $response->status() . ': ' . ($response->json('error.message') ?? 'Unknown error')
            ], $response->status());

        } catch (\Exception $e) {
            Log::error('Gemini Exception: ' . $e->getMessage());

            return response()->json([
                'status'  => 'error',
                'message' => 'Server Exception: ' . $e->getMessage()
            ], 500);
        }
    }
}