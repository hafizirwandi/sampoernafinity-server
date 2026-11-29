<?php

use App\Services\LiveStatsService;
use App\Support\DesktopRelease;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('layouts.member', ['heading' => 'Dashboard'])]
#[Title('Dashboard')]
class extends Component
{
    public function with(LiveStatsService $stats): array
    {
        $user = auth()->user();

        return [
            'active' => $user->activeSubscriptions()->with('package:id,name')->orderBy('ended_at')->get(),
            'stats' => $stats->forUser($user, 30),
            'release' => DesktopRelease::latest(),
        ];
    }
};
?>

@php
    $tz = 'Asia/Jakarta';
    $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');
@endphp

<div class="space-y-6">
    <div class="rounded-2xl border border-border bg-surface p-5">
        <p class="text-sm text-text-muted">{{ __('member.dashboard.hello') }}</p>
        <p class="text-lg font-semibold">{{ auth()->user()->name }}</p>
    </div>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        {{-- My package --}}
        <div class="rounded-2xl border border-border bg-surface p-5">
            <div class="flex items-center justify-between gap-2">
                <p class="font-semibold">{{ __('member.dashboard.my_package') }}</p>
                <a href="{{ route('member.packages') }}" wire:navigate class="text-xs font-medium text-primary-600 hover:underline">{{ __('member.dashboard.see_packages') }}</a>
            </div>
            @forelse ($active as $sub)
                @php
                    $daysLeft = (int) max(0, ceil(now()->diffInSeconds($sub->ended_at, false) / 86400));
                    $total = max(1, (int) round($sub->started_at->diffInDays($sub->ended_at)));
                @endphp
                <div class="mt-3">
                    <div class="flex items-baseline justify-between gap-2 text-sm">
                        <span class="font-medium">{{ $sub->package->name }}</span>
                        <span @class(['text-text-muted' => $daysLeft > 3, 'font-semibold text-primary-600' => $daysLeft <= 3])>{{ __('member.dashboard.days_left', ['n' => $daysLeft, 'date' => $sub->ended_at->timezone($tz)->translatedFormat('d M Y')]) }}</span>
                    </div>
                    <div class="mt-1.5 h-2 rounded-full bg-surface-alt">
                        <div @class(['h-2 rounded-full', 'bg-green-600' => $daysLeft > 3, 'bg-primary-600' => $daysLeft <= 3]) style="width: {{ max(2, min(100, $daysLeft / $total * 100)) }}%"></div>
                    </div>
                </div>
            @empty
                <p class="mt-2 text-sm text-text-muted">{{ __('member.dashboard.no_package') }}</p>
                <a href="{{ route('member.packages') }}" wire:navigate class="mt-3 inline-block rounded-lg bg-primary-600 px-3 py-2 text-sm font-semibold text-white hover:bg-primary-700">{{ __('member.dashboard.see_packages') }}</a>
            @endforelse
        </div>

        {{-- Download --}}
        <div class="rounded-2xl border border-border bg-surface p-5">
            <p class="font-semibold">{{ __('member.dashboard.desktop_app') }}</p>
            <p class="mt-1 text-sm text-text-muted">{{ __('member.dashboard.desktop_text') }}</p>
            <a href="{{ route('member.download') }}" wire:navigate class="mt-3 inline-flex items-center gap-1.5 rounded-lg bg-primary-600 px-3 py-2 text-sm font-semibold text-white hover:bg-primary-700">
                <x-heroicon-o-arrow-down-tray class="h-4 w-4" />
                {{ __('member.dashboard.download') }}{{ $release ? ' v'.$release['version'] : '' }}
            </a>
        </div>
    </div>

    {{-- 30-day summary (synced from the desktop app) --}}
    <div class="rounded-2xl border border-border bg-surface p-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="font-semibold">{{ __('member.dashboard.summary') }}</p>
            <a href="{{ route('member.analytics') }}" wire:navigate class="text-xs font-medium text-primary-600 hover:underline">{{ __('member.dashboard.open_analytics') }}</a>
        </div>
        <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
            @foreach ([[__('member.stats.diamonds'), 'diamonds'], [__('member.stats.new_followers'), 'newFollowers'], [__('member.stats.new_subscribers'), 'newSubscribers'], [__('member.stats.shares'), 'shares']] as [$label, $key])
                <div class="rounded-xl border border-border bg-bg p-3">
                    <p class="text-xs text-text-muted">{{ $label }}</p>
                    <p class="mt-1 text-xl font-bold">{{ $fmt($stats['totals'][$key]) }}</p>
                </div>
            @endforeach
        </div>
        <p class="mt-3 text-xs text-text-muted">
            {{ __('member.dashboard.synced_note') }}
            @if ($stats['lastSyncedAt'])
                {{ __('member.dashboard.last_synced', ['date' => \Illuminate\Support\Carbon::parse($stats['lastSyncedAt'])->timezone($tz)->translatedFormat('d M Y H:i')]) }}
            @endif
        </p>
    </div>
</div>
