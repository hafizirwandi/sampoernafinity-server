<?php

use App\Models\Package;
use App\Models\Payment;
use App\Services\PaymentService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('layouts.member', ['heading' => 'Paket & Harga'])]
#[Title('Paket & Harga')]
class extends Component
{
    public ?string $error = null;

    public ?string $notice = null;

    // Opens Midtrans Snap for the package (same checkout as the desktop app).
    public function subscribe(int $packageId, PaymentService $payments): void
    {
        $this->error = null;
        $package = Package::query()->where('is_active', true)->find($packageId);
        if (! $package) {
            $this->error = __('member.packages.unavailable');
            return;
        }

        try {
            $payment = $payments->createForPackage(auth()->user(), $package);
        } catch (\RuntimeException $e) {
            $this->error = $e->getMessage();
            return;
        }

        $this->redirect($payment->redirect_url);
    }

    public function checkPending(PaymentService $payments): void
    {
        $pending = $this->pending();
        if (! $pending) return;

        try {
            $pending = $payments->syncStatus($pending);
        } catch (\RuntimeException) {
            $this->error = __('member.packages.check_failed');
            return;
        }

        $this->notice = match ($pending->status) {
            'paid' => __('member.packages.paid', ['name' => $pending->package->name]),
            'pending' => __('member.packages.still_pending'),
            default => __('member.packages.ended', ['status' => __('member.transactions.status.'.$pending->status)]),
        };
    }

    private function pending(): ?Payment
    {
        return auth()->user()->payments()->where('status', 'pending')->whereNotNull('redirect_url')->where('created_at', '>', now()->subDay())->latest()->first();
    }

    public function with(): array
    {
        $user = auth()->user();

        return [
            'packages' => Package::query()->where('is_active', true)->with(['features' => fn ($q) => $q->orderBy('sort_order')])->orderBy('price')->get(),
            'active' => $user->activeSubscriptions()->with('package:id,name')->orderBy('ended_at')->get(),
            'pendingPayment' => $this->pending()?->load('package:id,name'),
        ];
    }
};
?>

@php $tz = 'Asia/Jakarta'; $activeIds = $active->pluck('package_id')->all(); @endphp

<div class="max-w-5xl space-y-6">
    <div class="rounded-2xl border border-border bg-surface p-5">
        <h2 class="font-semibold">{{ __('member.packages.active_title') }}</h2>
        @forelse ($active as $sub)
            <div class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border bg-bg px-3 py-2 text-sm">
                <span class="font-medium">{{ $sub->package->name }}</span>
                <span class="text-text-muted">{{ __('member.packages.active_until', ['date' => $sub->ended_at->timezone($tz)->translatedFormat('d M Y')]) }}</span>
            </div>
        @empty
            <p class="mt-2 text-sm text-text-muted">{{ __('member.packages.none') }}</p>
        @endforelse
    </div>

    @if ($error)
        <div class="rounded-lg border border-primary-600/40 bg-primary-50 px-3 py-2 text-sm text-primary-700">{{ $error }}</div>
    @endif
    @if ($notice)
        <div class="rounded-lg border border-green-600/30 bg-green-50 px-3 py-2 text-sm text-green-700">{{ $notice }}</div>
    @endif

    @if ($pendingPayment)
        <div class="rounded-2xl border border-primary-600/40 bg-primary-600/10 p-5">
            <p class="font-semibold">{{ __('member.packages.pending_title', ['name' => $pendingPayment->package->name]) }}</p>
            <p class="mt-1 text-sm text-text-muted">{{ __('member.packages.pending_hint') }}</p>
            <p class="mt-1 text-xs text-text-muted">{{ __('member.packages.order', ['id' => $pendingPayment->order_id, 'amount' => 'Rp '.number_format($pendingPayment->gross_amount, 0, ',', '.')]) }}</p>
            <div class="mt-4 flex flex-wrap gap-2">
                <a href="{{ $pendingPayment->redirect_url }}" class="inline-flex items-center gap-1.5 rounded-lg bg-primary-600 px-3 py-2 text-sm font-semibold text-white hover:bg-primary-700">
                    <x-heroicon-o-arrow-top-right-on-square class="h-4 w-4" /> {{ __('member.packages.continue') }}
                </a>
                <button wire:click="checkPending" wire:loading.attr="disabled" class="rounded-lg border border-border px-3 py-2 text-sm font-medium hover:bg-surface-alt">
                    <span wire:loading.remove wire:target="checkPending">{{ __('member.packages.check') }}</span>
                    <span wire:loading wire:target="checkPending">{{ __('member.packages.checking') }}</span>
                </button>
            </div>
        </div>
    @endif

    @if ($packages->isEmpty())
        <p class="text-sm text-text-muted">{{ __('member.packages.empty') }}</p>
    @else
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($packages as $pkg)
                @php $isActive = in_array($pkg->id, $activeIds, true); @endphp
                <div @class(['flex flex-col rounded-2xl border bg-surface p-5', 'border-green-600' => $isActive, 'border-border' => ! $isActive])>
                    <div class="flex items-start justify-between gap-2">
                        <h3 class="text-lg font-semibold">{{ $pkg->name }}</h3>
                        @if ($isActive)
                            <span class="rounded-full bg-green-600/15 px-2 py-0.5 text-[11px] font-semibold text-green-600">{{ __('member.packages.active_badge') }}</span>
                        @endif
                    </div>
                    <p class="mt-1">
                        <span class="text-2xl font-bold">Rp {{ number_format($pkg->price, 0, ',', '.') }}</span>
                        <span class="text-sm text-text-muted"> / {{ $pkg->durationLabel() }}</span>
                    </p>
                    @if ($pkg->description)
                        <p class="mt-2 text-sm text-text-muted">{{ $pkg->description }}</p>
                    @endif
                    <ul class="mt-4 flex-1 space-y-1.5 text-sm">
                        @foreach ($pkg->features as $feature)
                            <li class="flex items-start gap-2"><x-heroicon-o-check class="mt-0.5 h-4 w-4 shrink-0 text-green-600" /><span>{{ $feature->name }}</span></li>
                        @endforeach
                    </ul>
                    <button wire:click="subscribe({{ $pkg->id }})" wire:loading.attr="disabled" @disabled($pendingPayment) class="mt-5 w-full rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-primary-700 disabled:opacity-50">
                        <span wire:loading.remove wire:target="subscribe({{ $pkg->id }})">{{ $isActive ? __('member.packages.extend') : __('member.packages.subscribe') }}</span>
                        <span wire:loading wire:target="subscribe({{ $pkg->id }})">{{ __('member.packages.opening') }}</span>
                    </button>
                </div>
            @endforeach
        </div>
    @endif

    <p class="text-xs text-text-muted">{{ __('member.packages.footer') }}</p>
</div>
