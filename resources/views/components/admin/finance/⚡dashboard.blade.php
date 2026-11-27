<?php

use App\Models\Package;
use App\Services\FinanceReport;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new
#[Layout('layouts.admin', ['heading' => 'Dashboard Keuangan'])]
#[Title('Dashboard Keuangan')]
class extends Component
{
    #[Url]
    public string $preset = '30d';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public string $package = '';

    #[Url]
    public string $method = '';

    public function mount(): void
    {
        if ($this->preset !== 'custom' || ! $this->from || ! $this->to) {
            $this->applyPreset($this->preset);
        }
    }

    public function applyPreset(string $preset): void
    {
        $now = Carbon::now(FinanceReport::TIMEZONE);

        [$from, $to] = match ($preset) {
            '7d' => [$now->copy()->subDays(6), $now],
            '90d' => [$now->copy()->subDays(89), $now],
            'month' => [$now->copy()->startOfMonth(), $now],
            'year' => [$now->copy()->startOfYear(), $now],
            default => [$now->copy()->subDays(29), $now],
        };

        $this->preset = in_array($preset, ['7d', '30d', '90d', 'month', 'year'], true) ? $preset : '30d';
        $this->from = $from->toDateString();
        $this->to = $to->toDateString();
    }

    public function updatedFrom(): void
    {
        $this->preset = 'custom';
    }

    public function updatedTo(): void
    {
        $this->preset = 'custom';
    }

    public function with(): array
    {
        $report = new FinanceReport([
            'from' => $this->from,
            'to' => $this->to,
            'package' => $this->package,
            'method' => $this->method,
        ]);

        return [
            'report' => $report,
            'summary' => $report->summary(),
            'series' => $report->revenueSeries(),
            'byPackage' => $report->revenueByPackage(),
            'byMethod' => $report->revenueByMethod(),
            'packages' => Package::query()->orderBy('name')->get(['id', 'name']),
            'methods' => FinanceReport::availableMethods(),
        ];
    }
};
?>

@php
    $rp = fn ($v) => FinanceReport::rupiah($v);
    // Compact axis labels: 1,5 jt / 750 rb.
    $short = function (int $v) {
        if ($v >= 1_000_000) return rtrim(rtrim(number_format($v / 1_000_000, 1, ',', '.'), '0'), ',').' jt';
        if ($v >= 1_000) return rtrim(rtrim(number_format($v / 1_000, 1, ',', '.'), '0'), ',').' rb';
        return (string) $v;
    };

    // Chart geometry (SVG user units; scales to container width).
    $w = 720; $h = 220; $padL = 52; $padR = 8; $padT = 12; $padB = 26;
    $plotW = $w - $padL - $padR; $plotH = $h - $padT - $padB;
    $max = max(1, (int) $series->max('revenue'));
    // Round the axis max up to a "nice" number so gridlines land on round values.
    $mag = 10 ** max(0, strlen((string) $max) - 1);
    $niceMax = (int) (ceil($max / $mag) * $mag);
    $n = max(1, $series->count());
    $slot = $plotW / $n;
    $gap = 2; // surface gap between adjacent bars
    $barW = max(2, min(36, $slot - $gap));
    $labelEvery = (int) max(1, ceil($n / 8));

    $presets = ['7d' => '7 hari', '30d' => '30 hari', '90d' => '90 hari', 'month' => 'Bulan ini', 'year' => 'Tahun ini'];
    $change = $summary['revenue_change'];
@endphp

<div class="space-y-5">
    {{-- Filters: one row above everything they affect --}}
    <div class="flex flex-col gap-3 rounded-2xl border border-border bg-surface p-4 lg:flex-row lg:flex-wrap lg:items-end">
        <div class="flex flex-wrap gap-1">
            @foreach ($presets as $key => $label)
                <button wire:click="applyPreset('{{ $key }}')" @class([
                    'rounded-lg px-3 py-1.5 text-xs font-medium',
                    'bg-primary-600 text-white' => $preset === $key,
                    'border border-border text-text-muted hover:bg-surface-alt hover:text-text' => $preset !== $key,
                ])>{{ $label }}</button>
            @endforeach
        </div>

        <div class="flex flex-wrap items-end gap-2">
            <label class="text-xs text-text-muted">Dari
                <input type="date" wire:model.live="from" class="mt-1 block rounded-lg border border-border bg-bg px-2 py-1.5 text-sm text-text">
            </label>
            <label class="text-xs text-text-muted">Sampai
                <input type="date" wire:model.live="to" class="mt-1 block rounded-lg border border-border bg-bg px-2 py-1.5 text-sm text-text">
            </label>
            <label class="text-xs text-text-muted">Paket
                <select wire:model.live="package" class="mt-1 block rounded-lg border border-border bg-bg px-2 py-1.5 text-sm text-text">
                    <option value="">Semua paket</option>
                    @foreach ($packages as $pkg)
                        <option value="{{ $pkg->id }}">{{ $pkg->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-xs text-text-muted">Metode
                <select wire:model.live="method" class="mt-1 block rounded-lg border border-border bg-bg px-2 py-1.5 text-sm text-text">
                    <option value="">Semua metode</option>
                    @foreach ($methods as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        </div>

        <a href="{{ route('admin.finance.report', $report->toQuery()) }}" wire:navigate class="inline-flex items-center gap-1.5 rounded-lg border border-border px-3 py-1.5 text-sm font-medium hover:bg-surface-alt lg:ml-auto">
            <x-heroicon-o-document-chart-bar class="h-4 w-4" />
            Lihat laporan
        </a>
    </div>

    <p class="text-xs text-text-muted">Periode {{ $report->periodLabel() }} (WIB) &middot; pendapatan dihitung dari transaksi lunas berdasarkan tanggal bayar.</p>

    {{-- KPI tiles --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-2xl border border-border bg-surface p-5">
            <p class="text-sm text-text-muted">Pendapatan</p>
            <p class="mt-2 text-2xl font-semibold">{{ $rp($summary['revenue']) }}</p>
            <p class="mt-1 text-xs text-text-muted">
                @if ($change === null)
                    Periode sebelumnya: {{ $rp($summary['previous_revenue']) }}
                @else
                    <span @class(['font-medium', 'text-green-700' => $change >= 0, 'text-primary-700' => $change < 0])>
                        {{ $change >= 0 ? '▲' : '▼' }} {{ number_format(abs($change), 1, ',', '.') }}%
                    </span>
                    vs periode sebelumnya
                @endif
            </p>
        </div>
        <div class="rounded-2xl border border-border bg-surface p-5">
            <p class="text-sm text-text-muted">Transaksi lunas</p>
            <p class="mt-2 text-2xl font-semibold">{{ number_format($summary['paid_count'], 0, ',', '.') }}</p>
            <p class="mt-1 text-xs text-text-muted">Rata-rata {{ $rp($summary['average']) }} / transaksi</p>
        </div>
        <div class="rounded-2xl border border-border bg-surface p-5">
            <p class="text-sm text-text-muted">Menunggu pembayaran</p>
            <p class="mt-2 text-2xl font-semibold">{{ $rp($summary['pending_amount']) }}</p>
            <p class="mt-1 text-xs text-text-muted">
                {{ $summary['pending_count'] }} transaksi
                @if ($summary['conversion'] !== null) &middot; konversi {{ number_format($summary['conversion'], 1, ',', '.') }}% @endif
            </p>
        </div>
        <div class="rounded-2xl border border-border bg-surface p-5">
            <p class="text-sm text-text-muted">Pelanggan aktif saat ini</p>
            <p class="mt-2 text-2xl font-semibold">{{ number_format($summary['active_subscribers'], 0, ',', '.') }}</p>
            <p class="mt-1 text-xs text-text-muted">{{ $summary['paying_customers'] }} pelanggan membayar di periode ini</p>
        </div>
    </div>

    {{-- Revenue over time: single series, so no legend — the title names it --}}
    <div class="rounded-2xl border border-border bg-surface p-5">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-sm font-semibold">Pendapatan per {{ $series->first() && strlen($series->first()['key']) === 7 ? 'bulan' : 'hari' }}</h2>
            <span class="text-xs text-text-muted">{{ $rp($summary['revenue']) }} total</span>
        </div>

        <div class="relative mt-4" x-data="{ tip: null }" x-on:mouseleave="tip = null">
            <svg viewBox="0 0 {{ $w }} {{ $h }}" class="h-auto w-full" role="img" aria-label="Grafik pendapatan per periode">
                {{-- Recessive grid + axis labels --}}
                @for ($i = 0; $i <= 4; $i++)
                    @php $y = $padT + $plotH - ($plotH * $i / 4); @endphp
                    <line x1="{{ $padL }}" x2="{{ $w - $padR }}" y1="{{ $y }}" y2="{{ $y }}" class="stroke-border" stroke-width="1" vector-effect="non-scaling-stroke" @if ($i > 0) stroke-dasharray="3 3" @endif />
                    <text x="{{ $padL - 6 }}" y="{{ $y + 3 }}" text-anchor="end" class="fill-text-muted" style="font-size: 10px">{{ $short((int) round($niceMax * $i / 4)) }}</text>
                @endfor

                @foreach ($series as $i => $point)
                    @php
                        $x = $padL + $slot * $i + ($slot - $barW) / 2;
                        $bh = $point['revenue'] > 0 ? max(2, $plotH * $point['revenue'] / $niceMax) : 0;
                        $y = $padT + $plotH - $bh;
                        $r = min(4, $barW / 2, $bh);
                    @endphp
                    @if ($bh > 0)
                        {{-- Rounded data-end on top, square on the baseline --}}
                        <path class="fill-primary-600" d="M{{ $x }},{{ $padT + $plotH }} V{{ $y + $r }} Q{{ $x }},{{ $y }} {{ $x + $r }},{{ $y }} H{{ $x + $barW - $r }} Q{{ $x + $barW }},{{ $y }} {{ $x + $barW }},{{ $y + $r }} V{{ $padT + $plotH }} Z" />
                    @endif
                    @if ($i % $labelEvery === 0)
                        <text x="{{ $padL + $slot * $i + $slot / 2 }}" y="{{ $h - 8 }}" text-anchor="middle" class="fill-text-muted" style="font-size: 10px">{{ $point['label'] }}</text>
                    @endif
                    {{-- Hit target: the whole column, bigger than the bar --}}
                    <rect x="{{ $padL + $slot * $i }}" y="{{ $padT }}" width="{{ $slot }}" height="{{ $plotH }}" fill="transparent"
                        x-on:mouseenter="tip = { left: {{ round(($padL + $slot * $i + $slot / 2) / $w * 100, 2) }}, label: @js($point['label']), value: @js($rp($point['revenue'])), count: {{ $point['count'] }} }" />
                @endforeach
            </svg>

            <div x-show="tip" x-cloak class="pointer-events-none absolute top-0 z-10 -translate-x-1/2 rounded-lg border border-border bg-surface px-3 py-2 text-xs shadow-lg"
                x-bind:style="tip && `left: ${Math.min(Math.max(tip.left, 12), 88)}%`">
                <p class="text-text-muted" x-text="tip?.label"></p>
                <p class="font-semibold text-text" x-text="tip?.value"></p>
                <p class="text-text-muted" x-text="tip ? tip.count + ' transaksi' : ''"></p>
            </div>
        </div>

        <details class="mt-3 text-sm">
            <summary class="cursor-pointer text-xs text-text-muted hover:text-text">Lihat sebagai tabel</summary>
            <div class="mt-2 max-h-64 overflow-y-auto">
                <table class="w-full text-left text-xs">
                    <thead><tr class="text-text-muted"><th class="py-1 font-medium">Periode</th><th class="py-1 text-right font-medium">Transaksi</th><th class="py-1 text-right font-medium">Pendapatan</th></tr></thead>
                    <tbody>
                        @foreach ($series as $point)
                            <tr class="border-t border-border"><td class="py-1">{{ $point['label'] }}</td><td class="py-1 text-right">{{ $point['count'] }}</td><td class="py-1 text-right">{{ $rp($point['revenue']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    </div>

    {{-- Breakdowns: magnitude, one hue; names & values in text inks --}}
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        @foreach ([['Pendapatan per paket', $byPackage], ['Pendapatan per metode pembayaran', $byMethod]] as [$title, $rows])
            @php $rowMax = max(1, (int) $rows->max('revenue')); @endphp
            <div class="rounded-2xl border border-border bg-surface p-5">
                <h2 class="text-sm font-semibold">{{ $title }}</h2>
                @if ($rows->isEmpty())
                    <p class="mt-3 text-sm text-text-muted">Belum ada transaksi lunas di periode ini.</p>
                @else
                    <ul class="mt-4 space-y-3">
                        @foreach ($rows as $row)
                            <li>
                                <div class="flex items-baseline justify-between gap-2 text-sm">
                                    <span class="truncate">{{ $row->name }}</span>
                                    <span class="shrink-0 font-medium">{{ $rp($row->revenue) }} <span class="text-xs font-normal text-text-muted">&middot; {{ $row->total }} trx</span></span>
                                </div>
                                <div class="mt-1 h-2 rounded-full bg-surface-alt">
                                    <div class="h-2 rounded-full bg-primary-600" style="width: {{ max(2, round($row->revenue / $rowMax * 100, 1)) }}%"></div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endforeach
    </div>
</div>
