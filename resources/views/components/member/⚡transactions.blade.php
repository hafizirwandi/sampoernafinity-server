<?php

use App\Models\Payment;
use App\Services\FinanceReport;
use App\Services\PaymentService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new
#[Layout('layouts.member', ['heading' => 'Riwayat Transaksi'])]
#[Title('Riwayat Transaksi')]
class extends Component
{
    use WithPagination;

    #[Url]
    public string $status = '';

    // Refresh recent pending payments from Midtrans when the page opens, so a
    // payment just completed shows as paid without waiting for the webhook.
    public function mount(PaymentService $payments): void
    {
        auth()->user()->payments()->where('status', 'pending')->where('created_at', '>', now()->subDays(2))->latest()->take(3)->get()
            ->each(function (Payment $payment) use ($payments) {
                try {
                    $payments->syncStatus($payment);
                } catch (\RuntimeException) {
                    // Midtrans unreachable — show the last known state.
                }
            });
    }

    public function setStatus(string $status): void
    {
        $this->status = array_key_exists($status, Payment::STATUS_LABELS) ? $status : '';
        $this->resetPage();
    }

    public function with(): array
    {
        $user = auth()->user();
        $paid = $user->payments()->where('status', 'paid');

        return [
            'active' => $user->activeSubscriptions()->with('package:id,name')->orderBy('ended_at')->get(),
            'upcoming' => $user->subscriptions()->where('status', 'active')->where('started_at', '>', now())->with('package:id,name')->orderBy('started_at')->get(),
            'totalPaid' => (int) (clone $paid)->sum('gross_amount'),
            'paidCount' => (int) (clone $paid)->count(),
            'firstPaidAt' => (clone $paid)->min('paid_at'),
            'payments' => $user->payments()->with('package:id,name')->when($this->status, fn ($q) => $q->where('status', $this->status))->latest()->paginate(15),
            'statuses' => Payment::STATUS_LABELS,
        ];
    }
};
?>

@php
    $tz = 'Asia/Jakarta';
    $rp = fn ($v) => 'Rp '.number_format((int) $v, 0, ',', '.');
    $badge = ['paid' => 'bg-green-50 text-green-700', 'pending' => 'bg-yellow-50 text-yellow-700', 'failed' => 'bg-primary-50 text-primary-700', 'expired' => 'bg-surface-alt text-text-muted', 'cancelled' => 'bg-surface-alt text-text-muted'];
@endphp

<div class="max-w-5xl space-y-6">
    {{-- Time left --}}
    <div class="rounded-2xl border border-border bg-surface p-5">
        <h2 class="font-semibold">{{ __('member.transactions.time_left') }}</h2>
        @forelse ($active as $sub)
            @php
                $daysLeft = (int) max(0, ceil(now()->diffInSeconds($sub->ended_at, false) / 86400));
                $total = max(1, (int) round($sub->started_at->diffInDays($sub->ended_at)));
            @endphp
            <div class="mt-4">
                <div class="flex flex-wrap items-baseline justify-between gap-2 text-sm">
                    <span class="font-medium">{{ $sub->package->name }}</span>
                    <span @class(['text-text-muted' => $daysLeft > 3, 'font-semibold text-primary-600' => $daysLeft <= 3])>{{ __('member.transactions.days_left', ['n' => $daysLeft, 'date' => $sub->ended_at->timezone($tz)->translatedFormat('d M Y')]) }}</span>
                </div>
                <div class="mt-1.5 h-2 rounded-full bg-surface-alt">
                    <div @class(['h-2 rounded-full', 'bg-green-600' => $daysLeft > 3, 'bg-primary-600' => $daysLeft <= 3]) style="width: {{ max(2, min(100, $daysLeft / $total * 100)) }}%"></div>
                </div>
            </div>
        @empty
            <div class="mt-2 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-text-muted">{{ __('member.transactions.no_active') }}</p>
                <a href="{{ route('member.packages') }}" wire:navigate class="rounded-lg bg-primary-600 px-3 py-2 text-sm font-semibold text-white hover:bg-primary-700">{{ __('member.dashboard.see_packages') }}</a>
            </div>
        @endforelse
        @if ($upcoming->isNotEmpty())
            <p class="mt-4 text-xs text-text-muted">{{ $upcoming->map(fn ($s) => __('member.transactions.starts', ['name' => $s->package->name, 'date' => $s->started_at->timezone($tz)->translatedFormat('d M Y')]))->implode(' · ') }}</p>
        @endif
    </div>

    {{-- Totals --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="rounded-2xl border border-border bg-surface p-4">
            <p class="text-xs text-text-muted">{{ __('member.transactions.total_paid') }}</p>
            <p class="mt-1 text-xl font-semibold">{{ $rp($totalPaid) }}</p>
        </div>
        <div class="rounded-2xl border border-border bg-surface p-4">
            <p class="text-xs text-text-muted">{{ __('member.transactions.paid_count') }}</p>
            <p class="mt-1 text-xl font-semibold">{{ $paidCount }}</p>
        </div>
        <div class="rounded-2xl border border-border bg-surface p-4">
            <p class="text-xs text-text-muted">{{ __('member.transactions.since') }}</p>
            <p class="mt-1 text-xl font-semibold">{{ $firstPaidAt ? \Illuminate\Support\Carbon::parse($firstPaidAt)->timezone($tz)->translatedFormat('d M Y') : '-' }}</p>
        </div>
    </div>

    {{-- History --}}
    <div class="rounded-2xl border border-border bg-surface">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border p-4">
            <h2 class="font-semibold">{{ __('member.transactions.history') }}</h2>
            <div class="flex flex-wrap gap-1">
                @foreach (['' => __('member.transactions.all')] + $statuses as $key => $label)
                    <button wire:click="setStatus('{{ $key }}')" @class([
                        'rounded-lg px-2.5 py-1 text-xs font-medium',
                        'bg-primary-600 text-white' => $status === $key,
                        'border border-border text-text-muted hover:bg-surface-alt hover:text-text' => $status !== $key,
                    ])>{{ $key === '' ? $label : __('member.transactions.status.'.$key) }}</button>
                @endforeach
            </div>
        </div>

        <ul class="divide-y divide-border">
            @forelse ($payments as $payment)
                <li class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-sm font-medium">{{ __('member.transactions.package', ['name' => $payment->package->name ?? '-']) }}</span>
                            <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $badge[$payment->status] ?? $badge['expired'] }}">{{ __('member.transactions.status.'.$payment->status) }}</span>
                        </div>
                        <p class="mt-0.5 text-xs text-text-muted">
                            {{ $payment->order_id }} · {{ $payment->created_at->timezone($tz)->translatedFormat('d M Y H:i') }} · {{ \Illuminate\Support\Facades\Lang::has('member.methods.'.($payment->payment_type ?: 'none')) ? __('member.methods.'.($payment->payment_type ?: 'none')) : FinanceReport::methodLabel($payment->payment_type) }}
                            @if ($payment->paid_at) · {{ __('member.transactions.paid_on', ['date' => $payment->paid_at->timezone($tz)->translatedFormat('d M Y H:i')]) }} @endif
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-3">
                        <span class="text-sm font-semibold">{{ $rp($payment->gross_amount) }}</span>
                        @if ($payment->status === 'pending' && $payment->redirect_url)
                            <a href="{{ $payment->redirect_url }}" class="inline-flex items-center gap-1 rounded-lg border border-border px-2.5 py-1.5 text-xs font-medium hover:bg-surface-alt">
                                <x-heroicon-o-arrow-top-right-on-square class="h-3.5 w-3.5" /> {{ __('member.transactions.continue') }}
                            </a>
                        @endif
                    </div>
                </li>
            @empty
                <li class="p-8 text-center text-sm text-text-muted">{{ __('member.transactions.empty') }}</li>
            @endforelse
        </ul>

        @if ($payments->hasPages())
            <div class="border-t border-border p-3">{{ $payments->links('components.ui.pagination') }}</div>
        @endif
    </div>
</div>
