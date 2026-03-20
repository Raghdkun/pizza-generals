<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DeviceTokenResource;
use App\Models\DeviceToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceTokenController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'token' => ['required', 'string', 'max:500'],
            'platform' => ['required', 'string', 'in:ios,android,web'],
        ]);

        $deviceToken = DeviceToken::updateOrCreate(
            ['token' => $validated['token']],
            [
                'user_id' => $validated['user_id'],
                'platform' => $validated['platform'],
                'is_active' => true,
            ],
        );

        return (new DeviceTokenResource($deviceToken))
            ->response()
            ->setStatusCode(201);
    }

    public function destroy(DeviceToken $deviceToken): JsonResponse
    {
        $deviceToken->update(['is_active' => false]);

        return response()->json([
            'message' => 'Device token deactivated.',
        ]);
    }
}
