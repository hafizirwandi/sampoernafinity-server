<?php

namespace App\Services;

use App\Models\LiveSession;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Same aggregation as the desktop app's statsStore.getStats(), over the
 * sessions the app synced to the server — so web Analytics and the desktop
 * Analytics page show identical numbers.
 */
class LiveStatsService
{
    public const TIMEZONE = 'Asia/Jakarta';

    public function forUser(User $user, int $days = 30): array
    {
        $from = Carbon::now(self::TIMEZONE)->subDays($days - 1)->startOfDay();

        $sessions = LiveSession::query()
            ->where('user_id', $user->id)
            ->where('started_at', '>=', $from->copy()->utc())
            ->orderByDesc('started_at')
            ->get();

        $totals = ['diamonds' => 0, 'newFollowers' => 0, 'newSubscribers' => 0, 'shares' => 0];
        $daily = [];
        $gifters = [];
        $gifts = [];
        $sharers = [];
        $followers = [];

        foreach ($sessions as $session) {
            $totals['diamonds'] += $session->diamonds;
            $totals['newFollowers'] += $session->new_followers;
            $totals['newSubscribers'] += $session->new_subscribers;
            $totals['shares'] += $session->shares;

            $day = $session->started_at->copy()->timezone(self::TIMEZONE)->toDateString();
            $daily[$day] = ($daily[$day] ?? 0) + $session->diamonds;

            foreach ($session->gifters ?? [] as $g) {
                $key = ($g['uniqueId'] ?? '') ?: ($g['nickname'] ?? 'unknown');
                $gifters[$key] ??= ['uniqueId' => $g['uniqueId'] ?? '', 'nickname' => $g['nickname'] ?? $key, 'diamonds' => 0];
                $gifters[$key]['diamonds'] += (int) ($g['diamonds'] ?? 0);
            }
            foreach ($session->gifts ?? [] as $name => $count) {
                $gifts[$name] = ($gifts[$name] ?? 0) + (int) $count;
            }
            foreach ($session->sharers ?? [] as $s) {
                $key = ($s['uniqueId'] ?? '') ?: ($s['nickname'] ?? 'unknown');
                $sharers[$key] ??= ['uniqueId' => $s['uniqueId'] ?? '', 'nickname' => $s['nickname'] ?? $key, 'count' => 0];
                $sharers[$key]['count'] += (int) ($s['count'] ?? 0);
            }
            foreach ($session->followers ?? [] as $f) {
                $followers[] = $f;
            }
        }

        $chart = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = Carbon::now(self::TIMEZONE)->subDays($i)->toDateString();
            $chart[] = ['date' => $date, 'diamonds' => $daily[$date] ?? 0];
        }

        usort($followers, fn ($a, $b) => strcmp($b['at'] ?? '', $a['at'] ?? ''));
        arsort($gifts);

        return [
            'totals' => $totals,
            'chart' => $chart,
            'topGifters' => collect($gifters)->sortByDesc('diamonds')->take(5)->values()->all(),
            'topGifts' => collect($gifts)->take(5)->map(fn ($count, $name) => ['name' => $name, 'count' => $count])->values()->all(),
            'topSharers' => collect($sharers)->sortByDesc('count')->take(5)->values()->all(),
            'lastFollowers' => array_slice($followers, 0, 5),
            'history' => $sessions->take(30)->map(fn (LiveSession $s) => [
                'startedAt' => $s->started_at,
                'username' => $s->username,
                'diamonds' => $s->diamonds,
                'newFollowers' => $s->new_followers,
                'newSubscribers' => $s->new_subscribers,
                'shares' => $s->shares,
            ])->all(),
            'lastSyncedAt' => LiveSession::query()->where('user_id', $user->id)->max('updated_at'),
        ];
    }
}
