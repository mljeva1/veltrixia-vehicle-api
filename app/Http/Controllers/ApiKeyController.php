<?php

namespace App\Http\Controllers;

use App\Models\ApiKey;
use App\Policies\ApiKeyPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ApiKeyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ApiKey::class);

        $keys = $request->user()
            ->apiKeys()
            ->select(['id', 'name', 'prefix', 'last_used_at', 'revoked_at', 'created_at'])
            ->orderByDesc('id')
            ->get();

        return response()->json($keys);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', ApiKey::class);

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var \App\Models\User $user */
        $user = $request->user();
        $maxKeys    = ApiKeyPolicy::maxKeysForUser($user);
        $activeKeys = $user->apiKeys()->whereNull('revoked_at')->count();

        if ($activeKeys >= $maxKeys) {
            return response()->json([
                'message' => 'Maximum number of active API keys reached (' . $maxKeys . ') for your current plan.',
            ], 422);
        }

        $plainKey = $this->generatePlainKey();
        $hash = hash('sha256', $plainKey);
        $prefix = substr($plainKey, 0, 20);

        $apiKey = $request->user()->apiKeys()->create([
            'name' => $data['name'] ?? 'Default key',
            'prefix' => $prefix,
            'key_hash' => $hash,
            'revoked_at' => null,
            'last_used_at' => null,
        ]);

        return response()->json([
            'id'         => $apiKey->id,
            'name'       => $apiKey->name,
            'prefix'     => $apiKey->prefix,
            'key'        => $plainKey, // prikazuje se samo pri kreiranju
            'created_at' => $apiKey->created_at,
        ], 201);
    }

    public function revoke(Request $request, ApiKey $apiKey): JsonResponse
    {
        $this->authorize('delete', $apiKey);

        if ($apiKey->revoked_at) {
            return response()->json(['message' => 'Key already revoked.'], 422);
        }

        $apiKey->update(['revoked_at' => now()]);

        return response()->json(['message' => 'API key revoked.']);
    }

    /**
     * Rename an existing API key.
     *
     * PATCH /api/v1/keys/{apiKey}
     * Body: { "name": "My key" }
     */
    public function rename(Request $request, ApiKey $apiKey): JsonResponse
    {
        $this->authorize('update', $apiKey);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $apiKey->update(['name' => $data['name']]);

        return response()->json([
            'message' => 'API key renamed.',
            'key'     => [
                'id'         => $apiKey->id,
                'name'       => $apiKey->name,
                'prefix'     => $apiKey->prefix,
                'revoked_at' => $apiKey->revoked_at,
                'created_at' => $apiKey->created_at,
            ],
        ]);
    }

    private function generatePlainKey(): string
    {
        return 'vk_live_' . Str::random(48);
    }
}
