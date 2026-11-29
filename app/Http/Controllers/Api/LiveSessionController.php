<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LiveSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class LiveSessionController extends Controller
{
    /**
     * Upserts LIVE sessions recorded by the desktop app (keyed by the app's
     * own session id), so the web Analytics page mirrors the desktop one.
     */
    public function sync(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sessions' => ['required', 'array', 'max:100'],
            'sessions.*.id' => ['required', 'string', 'max:64'],
            'sessions.*.username' => ['nullable', 'string', 'max:100'],
            'sessions.*.startedAt' => ['required', 'date'],
            'sessions.*.endedAt' => ['nullable', 'date'],
            'sessions.*.diamonds' => ['nullable', 'integer', 'min:0'],
            'sessions.*.newFollowers' => ['nullable', 'integer', 'min:0'],
            'sessions.*.newSubscribers' => ['nullable', 'integer', 'min:0'],
            'sessions.*.shares' => ['nullable', 'integer', 'min:0'],
            'sessions.*.gifters' => ['nullable', 'array'],
            'sessions.*.gifts' => ['nullable', 'array'],
            'sessions.*.sharers' => ['nullable', 'array'],
            'sessions.*.followers' => ['nullable', 'array'],
        ]);

        $user = $request->user();

        foreach ($data['sessions'] as $s) {
            LiveSession::updateOrCreate(
                ['user_id' => $user->id, 'client_id' => $s['id']],
                [
                    'username' => $s['username'] ?? null,
                    'started_at' => Carbon::parse($s['startedAt'])->utc(),
                    'ended_at' => isset($s['endedAt']) ? Carbon::parse($s['endedAt'])->utc() : null,
                    'diamonds' => $s['diamonds'] ?? 0,
                    'new_followers' => $s['newFollowers'] ?? 0,
                    'new_subscribers' => $s['newSubscribers'] ?? 0,
                    'shares' => $s['shares'] ?? 0,
                    // Keep payloads bounded.
                    'gifters' => array_slice(array_values($s['gifters'] ?? []), 0, 50),
                    'gifts' => array_slice($s['gifts'] ?? [], 0, 50, true),
                    'sharers' => array_slice(array_values($s['sharers'] ?? []), 0, 50),
                    'followers' => array_slice($s['followers'] ?? [], -50),
                ]
            );
        }

        return response()->json(['synced' => count($data['sessions'])]);
    }
}
