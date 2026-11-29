<?php

use App\Support\DesktopRelease;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('layouts.member', ['heading' => 'Download Aplikasi'])]
#[Title('Download Aplikasi')]
class extends Component
{
    public string $detected = 'windows';

    public function mount(): void
    {
        $this->detected = DesktopRelease::detectPlatform(request()->userAgent());
    }

    public function with(): array
    {
        return ['releases' => DesktopRelease::all()];
    }
};
?>

@php
    $platforms = config('desktop.platforms');
    $icons = ['windows' => 'heroicon-o-computer-desktop', 'macos' => 'heroicon-o-computer-desktop', 'linux' => 'heroicon-o-command-line'];
    $mb = fn ($bytes) => $bytes ? number_format($bytes / 1048576, 0, ',', '.').' MB' : null;
    $date = fn ($r) => $r && $r['released_at'] ? \Illuminate\Support\Carbon::parse($r['released_at'])->timezone('Asia/Jakarta')->translatedFormat('d M Y') : null;
    // Show the visitor's own platform first.
    $order = collect(array_keys($platforms))->sortBy(fn ($k) => $k === $detected ? 0 : 1)->values();
@endphp

<div class="max-w-5xl space-y-6" x-data="{ tab: @js($detected) }">
    <div class="rounded-2xl border border-border bg-surface p-6">
        <div class="flex items-center gap-4">
            <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-primary-600 text-2xl font-bold text-white shadow-lg shadow-primary-900/20">A</div>
            <div class="min-w-0">
                <h2 class="text-lg font-semibold">{{ __('member.download.title', ['app' => config('app.name')]) }}</h2>
                <p class="mt-1 text-sm text-text-muted">{{ __('member.download.text') }}</p>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        @foreach ($order as $key)
            @php $release = $releases[$key] ?? null; $mine = $key === $detected; @endphp
            <div @class([
                'flex flex-col rounded-2xl border bg-surface p-5',
                'border-primary-600' => $mine && $release,
                'border-border' => ! ($mine && $release),
            ])>
                <div class="flex items-start justify-between gap-2">
                    <div class="flex items-center gap-3">
                        <span @class(['flex h-10 w-10 items-center justify-center rounded-xl', 'bg-primary-600 text-white' => $release, 'bg-surface-alt text-text-muted' => ! $release])>
                            <x-dynamic-component :component="$icons[$key]" class="h-5 w-5" />
                        </span>
                        <div>
                            <h3 class="font-semibold">{{ $platforms[$key]['label'] }}</h3>
                            <p class="text-xs text-text-muted">{{ $platforms[$key]['requirement'] }}</p>
                        </div>
                    </div>
                    @if ($mine)
                        <span class="shrink-0 rounded-full bg-primary-600/10 px-2 py-0.5 text-[11px] font-semibold text-primary-600">{{ __('member.download.your_device') }}</span>
                    @endif
                </div>

                @if ($release)
                    <p class="mt-3 text-xs text-text-muted">
                        {{ __('member.download.version') }} <span class="font-semibold text-text">{{ $release['version'] }}</span>
                        @if ($date($release)) · {{ __('member.download.released', ['date' => $date($release)]) }}@endif
                    </p>
                    <div class="mt-auto space-y-2 pt-4">
                        @foreach ($release['files'] as $variant => $file)
                            <a href="{{ route('download.platform', [$key, $variant]) }}" @class([
                                'flex w-full items-center justify-between gap-2 rounded-lg px-3 py-2.5 text-sm font-semibold',
                                'bg-primary-600 text-white hover:bg-primary-700' => $loop->first,
                                'border border-border hover:bg-surface-alt' => ! $loop->first,
                            ])>
                                <span class="inline-flex items-center gap-2"><x-heroicon-o-arrow-down-tray class="h-4 w-4" /> {{ __('member.download.variants.'.$variant) }}</span>
                                @if ($mb($file['size']))<span class="text-xs font-normal opacity-75">{{ $mb($file['size']) }}</span>@endif
                            </a>
                        @endforeach
                    </div>
                @else
                    <div class="mt-auto pt-4">
                        <span class="flex w-full items-center justify-center rounded-lg border border-dashed border-border px-3 py-2.5 text-sm text-text-muted">{{ __('member.download.coming_soon') }}</span>
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div class="rounded-2xl border border-border bg-surface p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-sm font-semibold">{{ __('member.download.install_title') }}</h3>
                <div class="flex gap-1">
                    @foreach ($platforms as $key => $platform)
                        <button type="button" x-on:click="tab = @js($key)" class="rounded-lg px-2.5 py-1 text-xs font-medium"
                            x-bind:class="tab === @js($key) ? 'bg-primary-600 text-white' : 'border border-border text-text-muted hover:bg-surface-alt hover:text-text'">{{ $platform['label'] }}</button>
                    @endforeach
                </div>
            </div>
            @foreach ($platforms as $key => $platform)
                <ol x-show="tab === @js($key)" @if ($key !== $detected) x-cloak @endif class="mt-3 list-decimal space-y-2 pl-5 text-sm text-text-muted">
                    @foreach (__('member.download.steps.'.$key) as $step)
                        <li class="break-words [&_b]:font-medium [&_b]:text-text">{!! $step !!}</li>
                    @endforeach
                </ol>
            @endforeach
        </div>
        <div class="rounded-2xl border border-border bg-surface p-5">
            <h3 class="text-sm font-semibold">{{ __('member.download.update_title') }}</h3>
            <p class="mt-3 text-sm text-text-muted [&_b]:font-medium [&_b]:text-text">{!! __('member.download.update_text') !!}</p>
            <h3 class="mt-5 text-sm font-semibold">{{ __('member.download.req_title') }}</h3>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-text-muted">
                <li>{{ __('member.download.req1') }}</li>
                <li>{{ __('member.download.req2') }}</li>
                <li>{{ __('member.download.req3') }}</li>
                <li>{{ __('member.download.keystroke_note') }}</li>
            </ul>
        </div>
    </div>
</div>
