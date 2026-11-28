<?php

use App\Models\Package;
use App\Models\Payment;
use App\Services\FinanceReport;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new
#[Layout('layouts.admin', ['heading' => 'Laporan Keuangan'])]
#[Title('Laporan Keuangan')]
class extends Component
{
    use WithPagination;

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $package = '';

    #[Url]
    public string $method = '';

    #[Url]
    public string $search = '';

    public function mount(): void
    {
        $now = Carbon::now(FinanceReport::TIMEZONE);
        $this->from = $this->from ?: $now->copy()->startOfMonth()->toDateString();
        $this->to = $this->to ?: $now->toDateString();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['from', 'to', 'status', 'package', 'method', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        $this->reset(['status', 'package', 'method', 'search']);
        $this->from = Carbon::now(FinanceReport::TIMEZONE)->startOfMonth()->toDateString();
        $this->to = Carbon::now(FinanceReport::TIMEZONE)->toDateString();
        $this->resetPage();
    }

    private function report(): FinanceReport
    {
        return new FinanceReport([
            'from' => $this->from,
            'to' => $this->to,
            'status' => $this->status,
            'package' => $this->package,
            'method' => $this->method,
            'search' => $this->search,
        ]);
    }

    public function with(): array
    {
        $report = $this->report();

        return [
            'report' => $report,
            'payments' => $report->paymentsQuery()->paginate(15),
            'totals' => $report->reportTotals(),
            'packages' => Package::query()->orderBy('name')->get(['id', 'name']),
            'methods' => FinanceReport::availableMethods(),
            'statuses' => Payment::STATUS_LABELS,
        ];
    }
};
?>

@php $rp = fn ($v) => FinanceReport::rupiah($v); $tz = FinanceReport::TIMEZONE; @endphp

<div class="space-y-4">
    {{-- Filters --}}
    <div class="rounded-2xl border border-border bg-surface p-4">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
            <label class="text-xs text-text-muted">Dari tanggal
                <input type="date" wire:model.live="from" class="mt-1 block w-full rounded-lg border border-border bg-bg px-2 py-1.5 text-sm text-text">
            </label>
            <label class="text-xs text-text-muted">Sampai tanggal
                <input type="date" wire:model.live="to" class="mt-1 block w-full rounded-lg border border-border bg-bg px-2 py-1.5 text-sm text-text">
            </label>
            <label class="text-xs text-text-muted">Status
                <select wire:model.live="status" class="mt-1 block w-full rounded-lg border border-border bg-bg px-2 py-1.5 text-sm text-text">
                    <option value="">Semua status</option>
                    @foreach ($statuses as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-xs text-text-muted">Paket
                <select wire:model.live="package" class="mt-1 block w-full rounded-lg border border-border bg-bg px-2 py-1.5 text-sm text-text">
                    <option value="">Semua paket</option>
                    @foreach ($packages as $pkg)
                        <option value="{{ $pkg->id }}">{{ $pkg->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-xs text-text-muted">Metode
                <select wire:model.live="method" class="mt-1 block w-full rounded-lg border border-border bg-bg px-2 py-1.5 text-sm text-text">
                    <option value="">Semua metode</option>
                    @foreach ($methods as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-xs text-text-muted">Cari
                <input type="search" wire:model.live.debounce.400ms="search" placeholder="No. pesanan / nama / email" class="mt-1 block w-full rounded-lg border border-border bg-bg px-2 py-1.5 text-sm text-text placeholder:text-text-muted">
            </label>
        </div>

        <div class="mt-3 flex flex-col gap-2 border-t border-border pt-3 sm:flex-row sm:items-center">
            <p class="text-xs text-text-muted">Tanggal transaksi {{ $report->periodLabel() }} (WIB)</p>
            <div class="flex flex-wrap gap-2 sm:ml-auto">
                <button wire:click="resetFilters" class="rounded-lg px-3 py-1.5 text-sm font-medium text-text-muted hover:text-text">Reset filter</button>
                <a href="{{ route('admin.finance.export.excel', $report->toQuery()) }}" class="inline-flex items-center gap-1.5 rounded-lg border border-border px-3 py-1.5 text-sm font-medium hover:bg-surface-alt">
                    <x-heroicon-o-table-cells class="h-4 w-4 text-green-700" />
                    Export Excel
                </a>
                <a href="{{ route('admin.finance.export.pdf', $report->toQuery()) }}" class="inline-flex items-center gap-1.5 rounded-lg border border-border px-3 py-1.5 text-sm font-medium hover:bg-surface-alt">
                    <x-heroicon-o-document-arrow-down class="h-4 w-4 text-primary-600" />
                    Export PDF
                </a>
            </div>
        </div>
    </div>

    {{-- Totals for the filtered rows --}}
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div class="rounded-2xl border border-border bg-surface p-4">
            <p class="text-xs text-text-muted">Jumlah transaksi</p>
            <p class="mt-1 text-xl font-semibold">{{ number_format($totals['count'], 0, ',', '.') }}</p>
        </div>
        <div class="rounded-2xl border border-border bg-surface p-4">
            <p class="text-xs text-text-muted">Total lunas ({{ $totals['paid_count'] }} trx)</p>
            <p class="mt-1 text-xl font-semibold text-green-700">{{ $rp($totals['paid_amount']) }}</p>
        </div>
        <div class="rounded-2xl border border-border bg-surface p-4">
            <p class="text-xs text-text-muted">Total nilai semua transaksi</p>
            <p class="mt-1 text-xl font-semibold">{{ $rp($totals['amount']) }}</p>
        </div>
    </div>

    {{-- Rows --}}
    <div class="overflow-x-auto rounded-2xl border border-border bg-surface">
        <table class="w-full text-left text-sm">
            <thead>
                <tr class="border-b border-border text-xs uppercase tracking-wide text-text-muted">
                    <th class="px-4 py-2 font-medium">No. pesanan</th>
                    <th class="px-4 py-2 font-medium">Tanggal</th>
                    <th class="px-4 py-2 font-medium">Pengguna</th>
                    <th class="px-4 py-2 font-medium">Paket</th>
                    <th class="px-4 py-2 font-medium">Metode</th>
                    <th class="px-4 py-2 font-medium">Status</th>
                    <th class="px-4 py-2 text-right font-medium">Jumlah</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($payments as $payment)
                    <tr class="border-b border-border last:border-0">
                        <td class="whitespace-nowrap px-4 py-2 font-mono text-xs">{{ $payment->order_id }}</td>
                        <td class="whitespace-nowrap px-4 py-2">
                            {{ $payment->created_at->timezone($tz)->format('d M Y H:i') }}
                            @if ($payment->paid_at)
                                <span class="block text-xs text-text-muted">lunas {{ $payment->paid_at->timezone($tz)->format('d M Y H:i') }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-2">
                            @if ($payment->user && auth()->user()->can('manage users'))
                                <a href="{{ route('admin.users.show', $payment->user) }}" wire:navigate class="font-medium hover:underline">{{ $payment->customerName() }}</a>
                            @else
                                <span class="font-medium">{{ $payment->customerName() }}</span>
                                @unless ($payment->user) <span class="text-[11px] text-text-muted">(akun dihapus)</span> @endunless
                            @endif
                            <span class="block text-xs text-text-muted">{{ $payment->customerEmail() }}</span>
                        </td>
                        <td class="whitespace-nowrap px-4 py-2">{{ $payment->package->name }}</td>
                        <td class="whitespace-nowrap px-4 py-2">{{ FinanceReport::methodLabel($payment->payment_type) }}</td>
                        <td class="whitespace-nowrap px-4 py-2">
                            <span @class([
                                'rounded-full px-2 py-0.5 text-[11px] font-medium',
                                'bg-green-50 text-green-700' => $payment->status === 'paid',
                                'bg-yellow-50 text-yellow-700' => $payment->status === 'pending',
                                'bg-primary-50 text-primary-700' => in_array($payment->status, ['failed', 'expired', 'cancelled'], true),
                            ])>{{ $payment->statusLabel() }}</span>
                        </td>
                        <td class="whitespace-nowrap px-4 py-2 text-right font-medium">{{ $rp($payment->gross_amount) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-sm text-text-muted">Tidak ada transaksi yang cocok dengan filter.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $payments->links('components.ui.pagination') }}
</div>
