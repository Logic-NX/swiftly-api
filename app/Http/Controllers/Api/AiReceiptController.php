<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class AiReceiptController extends Controller
{
    public function scan(Request $request)
    {
        $request->validate([
            'image' => 'required|image|mimes:jpeg,png,jpg,webp|max:5120', // Máx 5MB
        ]);

        $apiKey = config('services.gemini.key');
        if (!$apiKey) {
            return response()->json(['error' => 'GEMINI_API_KEY no configurada'], 500);
        }

        $file = $request->file('image');
        $base64Image = base64_encode(file_get_contents($file->getRealPath()));
        $mimeType = $file->getMimeType();

        $prompt = <<<EOT
Analiza esta imagen de un comprobante de pago venezolano o internacional (Pago Móvil, Zelle, Transferencia, Punto de Venta o BioPago).
Extrae los siguientes datos y responde ÚNICAMENTE con un objeto JSON válido con esta estructura exacta:
{
  "reference": "número de referencia o código de confirmación alfanumérico (sin espacios ni guiones, null si no se ve)",
  "amount": 0.00,
  "currency": "BS o USD",
  "method": "pago_movil, zelle, punto o biopago",
  "bank": "nombre del banco emisor o plataforma (ej. Banesco, BDV, Mercantil, Zelle)"
}
Reglas:
- Si el monto usa coma decimal (ej. 1.250,50), conviértelo a número estándar (1250.50).
- Si no es un comprobante de pago legible, devuelve todos los valores en null.
EOT;

      $models = [
            'gemini-flash-lite-latest',
            'gemini-flash-latest',
        ];

        $response = null;

        foreach ($models as $model) {
            $response = Http::connectTimeout(10)
                ->timeout(30)
                ->withOptions([
                    'force_ip_resolve' => 'v4',
                ])
                ->withHeaders([
                    'X-goog-api-key' => $apiKey,
                    'Content-Type' => 'application/json',
                ])
                ->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent",
                    [
                        'contents' => [
                            [
                                'parts' => [
                                    ['text' => $prompt],
                                    [
                                        'inline_data' => [
                                            'mime_type' => $mimeType,
                                            'data' => $base64Image,
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'generationConfig' => [
                            'responseMimeType' => 'application/json',
                            'temperature' => 0.1,
                        ],
                    ]
                );

            // Si respondió bien, salimos del ciclo
            if ($response->successful()) {
                break;
            }

            // Si el error NO es saturación (503) ni límite (429), no reintentamos
            if (!in_array($response->status(), [429, 503])) {
                break;
            }
        }
        if (!$response || $response->failed()) {
            $status = $response?->status() ?? 502;
            $message = in_array($status, [429, 503])
                ? 'El escáner IA está saturado en este momento. Intenta de nuevo en unos segundos o ingresa la referencia manualmente.'
                : 'Error comunicándose con Gemini';

            return response()->json([
                'error' => $message,
                'details' => $response?->json(),
            ], $status === 503 ? 503 : 502);
        }

        $rawText = $response->json('candidates.0.content.parts.0.text');
        $parsedData = json_decode($rawText, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return response()->json([
                'error' => 'La IA no devolvió un JSON válido',
                'raw' => $rawText,
            ], 422);
        }

        return response()->json($parsedData);
    }
}