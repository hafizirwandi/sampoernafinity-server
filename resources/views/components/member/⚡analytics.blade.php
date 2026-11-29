<?php

use App\Services\LiveStatsService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('layouts.member', ['heading' => 'Analytics'])]
#[Title('Analytics')]
class extends Component
{
    public function with(LiveStatsService $stats): array
    {
        return ['stats' => $stats->forUser(auth()->user(), 30)];
    }
};
?>

@php
    $tz = 'Asia/Jakarta';
    $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');
    $chart = collect($stats['chart']);
    // Single-series bar chart (one hue, no legend); axis rounded to a nice max.
    $w = 720; $h = 220; $padL = 46; $padR = 8; $padT = 12; $padB = 26;
    $plotW = $w - $padL - $padR; $plotH = $h - $padT - $padB;
    $max = max(1, (int) $chart->max('diamonds'));
    $mag = 10 ** max(0, strlen((string) $max) - 1);
    $niceMax = (int) (ceil($max / $mag) * $mag);
    $n = max(1, $chart->count()); $slot = $plotW / $n; $barW = max(2, min(18, $slot - 2));
    $short = fn (int $v) => $v >= 1000000 ? rtrim(rtrim(number_format($v / 1e6, 1, ',', ''), '0'), ',').' jt' : ($v >= 1000 ? rtrim(rtrim(number_format($v / 1e3, 1, ',', ''), '0'), ',').' rb' : (string) $v);
    $boards = [
        [__('member.analytics.top_gifter'), 'heroicon-o-gift', $stats['topGifters'], fn ($x) => $x['nickname'], fn ($x) => $fmt($x['diamonds']).' 💎'],
        [__('member.analytics.top_gifts'), 'heroicon-o-sparkles', $stats['topGifts'], fn ($x) => $x['name'], fn ($x) => $fmt($x['count']).'x'],
        [__('member.analytics.top_share'), 'heroicon-o-share', $stats['topSharers'], fn ($x) => $x['nickname'], fn ($x) => $fmt($x['count']).'x'],
        [__('member.analytics.last_followers'), 'heroicon-o-user-plus', $stats['lastFollowers'], fn ($x) => $x['nickname'] ?? '-', fn ($x) => isset($x['at']) ? \Illuminate\Support\Carbon::parse($x['at'])->timezone($tz)->translatedFormat('d M H:i') : ''],
    ];
@endphp

<div class="space-y-6">
    <div class="rounded-2xl border border-border bg-surface p-5">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h2 class="text-lg font-semibold">Analytics</h2>
                <p class="mt-1 max-w-md text-sm text-text-muted">{{ __('member.analytics.subtitle') }}</p>
            </div>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach ([[__('member.stats.diamonds'), 'diamonds'], [__('member.stats.new_followers'), 'newFollowers'], [__('member.stats.new_subscribers'), 'newSubscribers'], [__('member.stats.shares'), 'shares']] as [$label, $key])
                    <div class="rounded-xl border border-border bg-bg px-4 py-3">
                        <p class="text-xs text-text-muted">{{ $label }}</p>
                        <p class="text-2xl font-bold">{{ $fmt($stats['totals'][$key]) }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Daily diamonds --}}
    <div class="rounded-2xl border border-border bg-surface p-5">
        <h3 class="text-sm font-semibold">{{ __('member.analytics.daily') }}</h3>
        <div class="relative mt-4" x-data="{ tip: null }" x-on:mouseleave="tip = null">
            <svg viewBox="0 0 {{ $w }} {{ $h }}" class="h-auto w-full" role="img" aria-label="{{ __('member.analytics.chart_label') }}">
                @for ($i = 0; $i <= 4; $i++)
                    @php $y = $padT + $plotH - ($plotH * $i / 4); @endphp
                    <line x1="{{ $padL }}" x2="{{ $w - $padR }}" y1="{{ $y }}" y2="{{ $y }}" class="stroke-border" stroke-width="1" @if ($i > 0) stroke-dasharray="3 3" @endif />
                    <text x="{{ $padL - 6 }}" y="{{ $y + 3 }}" text-anchor="end" class="fill-text-muted" style="font-size: 10px">{{ $short((int) round($niceMax * $i / 4)) }}</text>
                @endfor
                @foreach ($chart as $i => $point)
                    @php
                        $x = $padL + $slot * $i + ($slot - $barW) / 2;
                        $bh = $point['diamonds'] > 0 ? max(2, $plotH * $point['diamonds'] / $niceMax) : 0;
                        $y = $padT + $plotH - $bh; $r = min(4, $barW / 2, $bh);
                        $label = \Illuminate\Support\Carbon::parse($point['date'])->translatedFormat('d M');
                    @endphp
                    @if ($bh > 0)
                        <path class="fill-primary-600" d="M{{ $x }},{{ $padT + $plotH }} V{{ $y + $r }} Q{{ $x }},{{ $y }} {{ $x + $r }},{{ $y }} H{{ $x + $barW - $r }} Q{{ $x + $barW }},{{ $y }} {{ $x + $barW }},{{ $y + $r }} V{{ $padT + $plotH }} Z" />
                    @endif
                    @if ($i % 5 === 0 || $i === $n - 1)
                        <text x="{{ $padL + $slot * $i + $slot / 2 }}" y="{{ $h - 8 }}" text-anchor="middle" class="fill-text-muted" style="font-size: 10px">{{ $label }}</text>
                    @endif
                    <rect x="{{ $padL + $slot * $i }}" y="{{ $padT }}" width="{{ $slot }}" height="{{ $plotH }}" fill="transparent"
                        x-on:mouseenter="tip = { left: {{ round(($padL + $slot * $i + $slot / 2) / $w * 100, 2) }}, label: @js($label), value: @js($fmt($point['diamonds']).' '.__('member.analytics.diamond_unit')) }" />
                @endforeach
            </svg>
            <div x-show="tip" x-cloak class="pointer-events-none absolute top-0 z-10 -translate-x-1/2 rounded-lg border border-border bg-surface px-3 py-2 text-xs shadow-lg" x-bind:style="tip && `left: ${Math.min(Math.max(tip.left, 10), 90)}%`">
                <p class="text-text-muted" x-text="tip?.label"></p>
                <p class="font-semibold" x-text="tip?.value"></p>
            </div>
        </div>
    </div>

    {{-- Leaderboards --}}
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
        @foreach ($boards as [$title, $icon, $items, $name, $value])
            <div class="rounded-2xl border border-border bg-surface p-5">
                <h3 class="flex items-center gap-2 text-sm font-semibold"><x-dynamic-component :component="$icon" class="h-4 w-4 text-primary-600" />{{ $title }}</h3>
                @if (count($items))
                    <ol class="mt-3 space-y-2 text-sm">
                        @foreach ($items as $i => $item)
                            <li class="flex items-center justify-between gap-2">
                                <span class="flex min-w-0 items-center gap-2"><span class="w-4 shrink-0 text-xs font-bold text-text-muted">{{ $i + 1 }}</span><span class="truncate">{{ $name($item) }}</span></span>
                                <span class="shrink-0 text-xs font-semibold">{{ $value($item) }}</span>
                            </li>
                        @endforeach
                    </ol>
                @else
                    <p class="mt-3 text-sm text-text-muted">{{ __('member.analytics.no_data') }}</p>
                @endif
            </div>
        @endforeach
    </div>

    {{-- Session history --}}
    <div class="rounded-2xl border border-border bg-surface p-5">
        <h3 class="text-sm font-semibold">{{ __('member.analytics.history') }}</h3>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-border text-xs uppercase tracking-wide text-text-muted">
                        <th class="py-2 pr-4 font-medium">{{ __('member.analytics.col_date') }}</th>
                        <th class="py-2 pr-4 font-medium">{{ __('member.analytics.col_username') }}</th>
                        <th class="py-2 pr-4 font-medium">{{ __('member.analytics.col_diamonds') }}</th>
                        <th class="py-2 pr-4 font-medium">{{ __('member.analytics.col_followers') }}</th>
                        <th class="py-2 pr-4 font-medium">{{ __('member.analytics.col_subscribers') }}</th>
                        <th class="py-2 pr-4 font-medium">{{ __('member.analytics.col_shares') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($stats['history'] as $session)
                        <tr class="border-b border-border last:border-0">
                            <td class="whitespace-nowrap py-2 pr-4">{{ $session['startedAt']->timezone($tz)->translatedFormat('d M Y H:i') }}</td>
                            <td class="py-2 pr-4">{{ '@'.($session['username'] ?? '-') }}</td>
                            <td class="py-2 pr-4">{{ $fmt($session['diamonds']) }}</td>
                            <td class="py-2 pr-4">{{ $fmt($session['newFollowers']) }}</td>
                            <td class="py-2 pr-4">{{ $fmt($session['newSubscribers']) }}</td>
                            <td class="py-2 pr-4">{{ $fmt($session['shares']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-6 text-center text-text-muted">{{ __('member.analytics.empty_history') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($stats['lastSyncedAt'])
            <p class="mt-3 text-xs text-text-muted">{{ __('member.analytics.last_synced', ['date' => \Illuminate\Support\Carbon::parse($stats['lastSyncedAt'])->timezone($tz)->translatedFormat('d M Y H:i')]) }}</p>
        @endif
    </div>
</div>
