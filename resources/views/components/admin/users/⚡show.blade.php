<?php

use App\Models\LoginLog;
use App\Models\Payment;
use App\Models\PackageSubscription;
use App\Models\User;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new
#[Layout('layouts.admin', ['heading' => 'Detail Pengguna'])]
#[Title('Detail Pengguna')]
class extends Component
{
    use WithPagination;

    public User $user;

    #[Url]
    public string $tab = 'subscriptions';

    public function mount(User $user): void
    {
        $this->user = $user;
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['subscriptions', 'payments', 'logins'], true)) {
            $this->tab = $tab;
        }
    }

    public function with(): array
    {
        $activeSubscriptions = $this->user->activeSubscriptions()->with('package:id,name')->orderBy('ended_at')->get();

        return [
            'activeSubscriptions' => $activeSubscriptions,
            'lastLogin' => $this->user->loginLogs()->latest('logged_in_at')->first(),
            'counts' => [
                'subscriptions' => $this->user->subscriptions()->count(),
                'payments' => $this->user->payments()->count(),
                'logins' => $this->user->loginLogs()->count(),
            ],
            'subscriptions' => $this->tab === 'subscriptions'
                ? $this->user->subscriptions()->with(['package:id,name,duration_unit', 'approver:id,name'])->latest('started_at')->paginate(10, pageName: 'subsPage')
                : null,
            'payments' => $this->tab === 'payments'
                ? $this->user->payments()->with('package:id,name')->latest()->paginate(10, pageName: 'paymentsPage')
                : null,
            'logins' => $this->tab === 'logins'
                ? $this->user->loginLogs()->latest('logged_in_at')->paginate(15, pageName: 'loginsPage')
                : null,
        ];
    }

    /**
     * Effective status for display: an "active" row past its end date has
     * simply expired (nothing flips the column automatically).
     */
    public function subscriptionState(PackageSubscription $subscription): string
    {
        if ($subscription->status === 'active' && $subscription->ended_at->isPast()) {
            return 'expired';
        }

        if ($subscription->status === 'active' && $subscription->started_at->isFuture()) {
            return 'scheduled';
        }

        return $subscription->status;
    }
};
?>

@php
    // Stored in UTC (app timezone); shown to admins in Indonesian time.
    $tz = 'Asia/Jakarta';
    $stateLabels = ['active' => 'Aktif', 'expired' => 'Berakhir', 'cancelled' => 'Dibatalkan', 'scheduled' => 'Terjadwal'];
    $tabs = [
        'subscriptions' => ['Riwayat Langganan', $counts['subscriptions']],
        'payments' => ['Pembayaran', $counts['payments']],
        'logins' => ['Log Login', $counts['logins']],
    ];
@endphp

<div class="space-y-4">
    <a href="{{ route('admin.users.index') }}" wire:navigate class="inline-flex items-center gap-1.5 text-sm text-text-muted hover:text-text">
        <x-heroicon-o-arrow-left class="h-4 w-4" />
        Kembali ke daftar pengguna
    </a>

    {{-- Profile --}}
    <div class="rounded-2xl border border-border bg-surface p-5">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
            <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-primary-100 text-lg font-semibold text-primary-700">
                {{ strtoupper(substr($user->name, 0, 1)) }}
            </div>

            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <p class="truncate text-lg font-semibold">{{ $user->name }}</p>
                    <span @class([
                        'rounded-full px-2 py-0.5 text-[11px] font-medium',
                        'bg-green-50 text-green-700' => $user->is_active,
                        'bg-surface-alt text-text-muted' => ! $user->is_active,
                    ])>{{ $user->is_active ? 'Akun aktif' : 'Nonaktif' }}</span>
                </div>
                <p class="truncate text-sm text-text-muted">{{ $user->email }}@if ($user->username) &middot; {{ '@'.$user->username }}@endif</p>
            </div>
        </div>

        <dl class="mt-5 grid grid-cols-1 gap-4 border-t border-border pt-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <dt class="text-xs text-text-muted">Terdaftar</dt>
                <dd class="mt-0.5 font-medium">{{ $user->created_at?->timezone($tz)->format('d M Y') ?? '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-text-muted">Daftar lewat</dt>
                <dd class="mt-0.5 font-medium">{{ $user->provider_name ? \Illuminate\Support\Str::headline($user->provider_name) : 'Email' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-text-muted">Login terakhir</dt>
                <dd class="mt-0.5 font-medium">
                    @if ($lastLogin)
                        {{ $lastLogin->logged_in_at->timezone($tz)->format('d M Y H:i') }} WIB
                        <span class="block text-xs font-normal text-text-muted">{{ $lastLogin->channelLabel() }} &middot; {{ $lastLogin->logged_in_at->diffForHumans() }}</span>
                    @else
                        Belum pernah
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-xs text-text-muted">Paket aktif</dt>
                <dd class="mt-0.5 font-medium">
                    @forelse ($activeSubscriptions as $active)
                        <span class="block">{{ $active->package->name }} <span class="text-xs font-normal text-text-muted">s/d {{ $active->ended_at->timezone($tz)->format('d M Y') }}</span></span>
                    @empty
                        <span class="text-text-muted">Tidak berlangganan</span>
                    @endforelse
                </dd>
            </div>
        </dl>
    </div>

    {{-- Tabs --}}
    <div class="flex gap-1 overflow-x-auto border-b border-border">
        @foreach ($tabs as $key => [$label, $count])
            <button
                wire:click="setTab('{{ $key }}')"
                @class([
                    '-mb-px flex shrink-0 items-center gap-2 border-b-2 px-4 py-2 text-sm font-medium',
                    'border-primary-600 text-text' => $tab === $key,
                    'border-transparent text-text-muted hover:text-text' => $tab !== $key,
                ])
            >
                {{ $label }}
                <span class="rounded-full bg-surface-alt px-1.5 text-[11px] text-text-muted">{{ $count }}</span>
            </button>
        @endforeach
    </div>

    {{-- Subscription history --}}
    @if ($tab === 'subscriptions')
        <div class="space-y-3">
            @forelse ($subscriptions as $subscription)
                @php $state = $this->subscriptionState($subscription); @endphp
                <div class="rounded-2xl border border-border bg-surface p-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="text-sm font-medium">Paket {{ $subscription->package->name }}</p>
                        <span @class([
                            'rounded-full px-2 py-0.5 text-[11px] font-medium',
                            'bg-green-50 text-green-700' => $state === 'active',
                            'bg-blue-50 text-blue-700' => $state === 'scheduled',
                            'bg-surface-alt text-text-muted' => $state === 'cancelled',
                            'bg-primary-50 text-primary-700' => $state === 'expired',
                        ])>{{ $stateLabels[$state] ?? $state }}</span>
                    </div>
                    <p class="mt-1 text-xs text-text-muted">
                        {{ $subscription->started_at->timezone($tz)->format('d M Y') }} &ndash; {{ $subscription->ended_at->timezone($tz)->format('d M Y') }}
                        &middot; {{ $subscription->package->durationLabel() }}
                        &middot;
                        @if ($subscription->approver)
                            didaftarkan oleh {{ $subscription->approver->name }}
                        @elseif (str_starts_with((string) $subscription->notes, 'Pembayaran Midtrans'))
                            dibayar via Midtrans
                        @else
                            sumber tidak diketahui
                        @endif
                    </p>
                    @if ($subscription->notes)
                        <p class="mt-1 text-xs text-text-muted">{{ $subscription->notes }}</p>
                    @endif
                </div>
            @empty
                <div class="rounded-2xl border border-dashed border-border p-8 text-center text-sm text-text-muted">
                    Pengguna ini belum pernah berlangganan.
                </div>
            @endforelse

            {{ $subscriptions->links('components.ui.pagination') }}
        </div>
    @endif

    {{-- Payments --}}
    @if ($tab === 'payments')
        <div class="space-y-3">
            @forelse ($payments as $payment)
                <div class="flex flex-col gap-2 rounded-2xl border border-border bg-surface p-4 sm:flex-row sm:items-center">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="text-sm font-medium">Paket {{ $payment->package->name }}</p>
                            <span @class([
                                'rounded-full px-2 py-0.5 text-[11px] font-medium',
                                'bg-green-50 text-green-700' => $payment->status === 'paid',
                                'bg-yellow-50 text-yellow-700' => $payment->status === 'pending',
                                'bg-primary-50 text-primary-700' => in_array($payment->status, ['failed', 'expired', 'cancelled'], true),
                            ])>{{ $payment->statusLabel() }}</span>
                        </div>
                        <p class="mt-1 text-xs text-text-muted">
                            {{ $payment->order_id }}
                            &middot; {{ $payment->created_at->timezone($tz)->format('d M Y H:i') }} WIB
                            @if ($payment->payment_type) &middot; {{ \Illuminate\Support\Str::headline($payment->payment_type) }} @endif
                            @if ($payment->paid_at) &middot; lunas {{ $payment->paid_at->timezone($tz)->format('d M Y H:i') }} WIB @endif
                        </p>
                    </div>
                    <p class="shrink-0 text-sm font-semibold">Rp {{ number_format($payment->gross_amount, 0, ',', '.') }}</p>
                </div>
            @empty
                <div class="rounded-2xl border border-dashed border-border p-8 text-center text-sm text-text-muted">
                    Belum ada transaksi pembayaran.
                </div>
            @endforelse

            {{ $payments->links('components.ui.pagination') }}
        </div>
    @endif

    {{-- Login log --}}
    @if ($tab === 'logins')
        <div class="space-y-3">
            @if ($logins->count())
                <div class="overflow-x-auto rounded-2xl border border-border bg-surface">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-border text-xs uppercase tracking-wide text-text-muted">
                                <th class="px-4 py-2 font-medium">Waktu</th>
                                <th class="px-4 py-2 font-medium">Lewat</th>
                                <th class="px-4 py-2 font-medium">Metode</th>
                                <th class="px-4 py-2 font-medium">Perangkat</th>
                                <th class="px-4 py-2 font-medium">IP</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($logins as $log)
                                <tr class="border-b border-border last:border-0">
                                    <td class="whitespace-nowrap px-4 py-2">
                                        {{ $log->logged_in_at->timezone($tz)->format('d M Y H:i') }} WIB
                                        <span class="block text-xs text-text-muted">{{ $log->logged_in_at->diffForHumans() }}</span>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-2">{{ $log->channelLabel() }}</td>
                                    <td class="whitespace-nowrap px-4 py-2">{{ $log->methodLabel() }}</td>
                                    <td class="px-4 py-2" title="{{ $log->user_agent }}">{{ $log->deviceLabel() }}</td>
                                    <td class="whitespace-nowrap px-4 py-2 font-mono text-xs">{{ $log->ip_address ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{ $logins->links('components.ui.pagination') }}
            @else
                <div class="rounded-2xl border border-dashed border-border p-8 text-center text-sm text-text-muted">
                    Belum ada catatan login. Log mulai tercatat sejak fitur ini aktif.
                </div>
            @endif
        </div>
    @endif
</div>
