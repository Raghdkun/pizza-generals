<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\EventConsume\NatsClientFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailController extends Controller
{
    public function __construct(
        private readonly NatsClientFactory $natsFactory,
    ) {}

    public function send(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'recipients' => ['required', 'array', 'min:1'],
            'recipients.*' => ['required', 'email'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
            'template' => ['sometimes', 'nullable', 'string'],
            'template_data' => ['sometimes', 'array'],
        ]);

        $payload = json_encode([
            'subject' => 'email.v1.send',
            'data' => $validated,
            'meta' => [
                'correlation_id' => (string) \Illuminate\Support\Str::uuid(),
                'timestamp' => now()->toIso8601String(),
            ],
        ], JSON_THROW_ON_ERROR);

        try {
            $client = $this->natsFactory->make();
            $client->publish('email.v1.send', $payload);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Failed to publish email event.',
            ], 503);
        }

        return response()->json([
            'message' => 'Email event published.',
        ], 202);
    }
}
