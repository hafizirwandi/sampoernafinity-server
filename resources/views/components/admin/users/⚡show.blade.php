<?php

use App\Models\BlockedEmail;
use App\Models\LoginLog;
use App\Models\Package;
use App\Models\Payment;
use App\Models\PackageSubscription;
use App\Models\User;
use App\Services\AccountModerationService;
use App\Services\ManualSubscriptionService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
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

    // Which admin dialog is open: grant | block | delete | null
    public ?string $modal = null;

    public string $reason = '';

    public bool $alsoBlock = true;

    public string $deleteConfirm = '';

    // Manual subscription form
    public string $packageId = '';

    public string $startMode = 'auto';

    public string $startDate = '';

    public string $grantNotes = '';

    public bool $recordPayment = true;

    public string $paymentAmount = '';

    public string $paymentMethod = 'manual_transfer';

    public ?string $flash = null;

    public function mount(User $user): void
    {
        $this->user = $user;
    }

    public function openModal(string $modal): void
    {
        $this->resetErrorBag();
        $this->reset(['reason', 'deleteConfirm', 'grantNotes', 'startMode', 'startDate', 'paymentMethod']);
        $this->alsoBlock = true;
        $this->recordPayment = true;
        $this->startDate = now('Asia/Jakarta')->toDateString();
        if ($modal === 'grant') {
            $first = Package::query()->where('is_active', true)->orderBy('price')->first();
            $this->packageId = (string) ($first?->id ?? '');
            $this->paymentAmount = $first ? (string) (int) $first->price : '';
        }
        $this->modal = $modal;
    }

    public function closeModal(): void
    {
        $this->modal = null;
    }

    public function updatedPackageId(): void
    {
        $package = Package::find($this->packageId);
        if ($package) {
            $this->paymentAmount = (string) (int) $package->price;
        }
    }

    public function grant(ManualSubscriptionService $service): void
    {
        $data = $this->validate([
            'packageId' => ['required', Rule::exists('packages', 'id')->where('is_active', true)],
            'startMode' => ['required', 'in:auto,date'],
            'startDate' => ['required_if:startMode,date', 'nullable', 'date'],
            'grantNotes' => ['nullable', 'string', 'max:255'],
            'recordPayment' => ['boolean'],
            'paymentAmount' => ['exclude_unless:recordPayment,true', 'required', 'integer', 'min:0'],
            'paymentMethod' => ['exclude_unless:recordPayment,true', 'required', Rule::in(array_keys(ManualSubscriptionService::METHODS))],
        ], [], ['packageId' => 'paket', 'startDate' => 'tanggal mulai', 'paymentAmount' => 'jumlah', 'paymentMethod' => 'metode']);

        $package = Package::findOrFail($data['packageId']);
        $start = $data['startMode'] === 'date' ? Carbon::parse($data['startDate'], 'Asia/Jakarta')->startOfDay()->utc() : null;
        $payment = $this->recordPayment ? ['amount' => (int) $data['paymentAmount'], 'method' => $data['paymentMethod']] : null;

        $service->grant($this->user, $package, $start, $data['grantNotes'] ?? null, auth()->user(), $payment);

        $this->modal = null;
        $this->flash = "Paket {$package->name} berhasil diaktifkan untuk {$this->user->name}.";
        $this->tab = 'subscriptions';
    }

    public function cancelSubscription(int $id): void
    {
        $subscription = $this->user->subscriptions()->findOrFail($id);
        $subscription->update(['status' => 'cancelled']);
        $this->flash = "Langganan {$subscription->package->name} dibatalkan.";
    }

    public function block(AccountModerationService $service): void
    {
        $this->validate(['reason' => ['nullable', 'string', 'max:255']]);
        try {
            $service->block($this->user, $this->reason, auth()->user());
        } catch (\RuntimeException $e) {
            $this->addError('reason', $e->getMessage());
            return;
        }
        $this->user->refresh();
        $this->modal = null;
        $this->flash = "{$this->user->email} diblokir. Semua sesi login sudah dikeluarkan.";
    }

    public function unblock(AccountModerationService $service): void
    {
        $service->unblock($this->user);
        $this->user->refresh();
        $this->flash = "Blokir {$this->user->email} dibuka. Akun aktif kembali.";
    }

    public function deleteUser(AccountModerationService $service): void
    {
        if (trim($this->deleteConfirm) !== $this->user->email) {
            $this->addError('deleteConfirm', 'Ketik email pengguna persis untuk konfirmasi.');
            return;
        }
        try {
            $service->delete($this->user, $this->alsoBlock, $this->reason, auth()->user());
        } catch (\RuntimeException $e) {
            $this->addError('deleteConfirm', $e->getMessage());
            return;
        }
        session()->flash('status', "Akun {$this->user->email} dihapus".($this->alsoBlock ? ' dan email-nya diblokir.' : '.'));
        $this->redirect(route('admin.users.index'), navigate: true);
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
            'isBlocked' => BlockedEmail::isBlocked($this->user->email),
            'blockInfo' => BlockedEmail::query()->with('blocker:id,name')->where('email_normalized', BlockedEmail::normalize($this->user->email))->first(),
            'packages' => $this->modal === 'grant' ? Package::query()->where('is_active', true)->orderBy('price')->get() : collect(),
            'methods' => ManualSubscriptionService::METHODS,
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
                    @if ($isBlocked)
                        <span class="inline-flex items-center gap-1 rounded-full bg-primary-50 px-2 py-0.5 text-[11px] font-semibold text-primary-700">
                            <x-heroicon-o-no-symbol class="h-3.5 w-3.5" /> Diblokir
                        </span>
                    @endif
                </div>
                <p class="truncate text-sm text-text-muted">{{ $user->email }}@if ($user->username) &middot; {{ '@'.$user->username }}@endif</p>
                @if ($isBlocked && $blockInfo)
                    <p class="mt-1 text-xs text-primary-700">Diblokir {{ $blockInfo->created_at->timezone($tz)->format('d M Y H:i') }} WIB{{ $blockInfo->blocker ? ' oleh '.$blockInfo->blocker->name : '' }}{{ $blockInfo->reason ? ' — '.$blockInfo->reason : '' }}</p>
                @endif
            </div>

            <div class="flex flex-wrap gap-2 sm:justify-end">
                <button wire:click="openModal('grant')" class="inline-flex items-center gap-1.5 rounded-lg bg-primary-600 px-3 py-2 text-sm font-semibold text-white hover:bg-primary-700">
                    <x-heroicon-o-plus-circle class="h-4 w-4" /> Tambah Langganan
                </button>
                @if ($isBlocked)
                    <button wire:click="unblock" wire:confirm="Buka blokir {{ $user->email }} dan aktifkan lagi akunnya?" class="inline-flex items-center gap-1.5 rounded-lg border border-border px-3 py-2 text-sm font-semibold hover:bg-surface-alt">
                        <x-heroicon-o-lock-open class="h-4 w-4" /> Buka Blokir
                    </button>
                @else
                    <button wire:click="openModal('block')" class="inline-flex items-center gap-1.5 rounded-lg border border-border px-3 py-2 text-sm font-semibold text-primary-600 hover:bg-primary-50">
                        <x-heroicon-o-no-symbol class="h-4 w-4" /> Blokir
                    </button>
                @endif
                <button wire:click="openModal('delete')" class="inline-flex items-center gap-1.5 rounded-lg border border-primary-600/40 px-3 py-2 text-sm font-semibold text-primary-600 hover:bg-primary-50">
                    <x-heroicon-o-trash class="h-4 w-4" /> Hapus
                </button>
            </div>
        </div>

        @if ($flash)
            <div class="mt-4 flex items-start justify-between gap-3 rounded-lg border border-green-600/30 bg-green-50 px-3 py-2 text-sm text-green-700">
                <span>{{ $flash }}</span>
                <button wire:click="$set('flash', null)" class="shrink-0"><x-heroicon-o-x-mark class="h-4 w-4" /></button>
            </div>
        @endif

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
                    @if (in_array($state, ['active', 'scheduled'], true))
                        <button wire:click="cancelSubscription({{ $subscription->id }})" wire:confirm="Batalkan langganan {{ $subscription->package->name }}? Fitur paket langsung tertutup untuk pengguna ini." class="mt-2 inline-flex items-center gap-1 rounded-lg border border-border px-2.5 py-1 text-xs font-medium text-primary-600 hover:bg-primary-50">
                            <x-heroicon-o-x-circle class="h-3.5 w-3.5" /> Batalkan
                        </button>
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
    {{-- Admin dialogs --}}
    @if ($modal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div wire:click="closeModal" class="absolute inset-0 bg-black/50"></div>
            <div class="relative flex max-h-[88vh] w-full max-w-lg flex-col rounded-2xl border border-border bg-surface shadow-xl">
                <div class="flex items-center justify-between border-b border-border p-4">
                    <h2 class="text-base font-semibold">
                        @if ($modal === 'grant') Tambah Langganan Manual @elseif ($modal === 'block') Blokir Pengguna @else Hapus Pengguna @endif
                    </h2>
                    <button wire:click="closeModal" class="rounded-lg p-1 text-text-muted hover:bg-surface-alt hover:text-text"><x-heroicon-o-x-mark class="h-5 w-5" /></button>
                </div>

                <div class="flex-1 space-y-4 overflow-y-auto p-4 text-sm">
                    @if ($modal === 'grant')
                        <p class="text-text-muted">Aktifkan paket untuk <span class="font-medium text-text">{{ $user->name }}</span> tanpa pembayaran online — misalnya sudah bayar langsung lewat transfer atau tunai.</p>
                        <label class="block font-medium">Paket
                            <select wire:model.live="packageId" class="mt-1.5 w-full rounded-lg border border-border bg-bg px-3 py-2">
                                @foreach ($packages as $pkg)
                                    <option value="{{ $pkg->id }}">{{ $pkg->name }} — Rp {{ number_format($pkg->price, 0, ',', '.') }} / {{ $pkg->durationLabel() }}</option>
                                @endforeach
                            </select>
                            @error('packageId') <span class="mt-1 block text-xs text-primary-600">{{ $message }}</span> @enderror
                        </label>
                        <div>
                            <p class="font-medium">Mulai</p>
                            <label class="mt-1.5 flex items-start gap-2"><input type="radio" wire:model.live="startMode" value="auto" class="mt-0.5"> <span>Otomatis <span class="block text-xs text-text-muted">Sekarang, atau lanjut setelah masa aktif paket yang sama habis (perpanjangan).</span></span></label>
                            <label class="mt-1.5 flex items-center gap-2"><input type="radio" wire:model.live="startMode" value="date"> Tanggal tertentu</label>
                            @if ($startMode === 'date')
                                <input type="date" wire:model="startDate" class="mt-1.5 rounded-lg border border-border bg-bg px-3 py-2">
                                @error('startDate') <span class="mt-1 block text-xs text-primary-600">{{ $message }}</span> @enderror
                            @endif
                        </div>
                        <label class="flex items-start gap-2 rounded-lg border border-border p-3">
                            <input type="checkbox" wire:model.live="recordPayment" class="mt-0.5">
                            <span><span class="font-medium">Catat sebagai pembayaran langsung</span><span class="block text-xs text-text-muted">Masuk ke Dashboard &amp; Laporan Keuangan sebagai transaksi lunas.</span></span>
                        </label>
                        @if ($recordPayment)
                            <div class="grid grid-cols-2 gap-3">
                                <label class="block font-medium">Jumlah (Rp)
                                    <input type="number" min="0" wire:model="paymentAmount" class="mt-1.5 w-full rounded-lg border border-border bg-bg px-3 py-2">
                                    @error('paymentAmount') <span class="mt-1 block text-xs text-primary-600">{{ $message }}</span> @enderror
                                </label>
                                <label class="block font-medium">Metode
                                    <select wire:model="paymentMethod" class="mt-1.5 w-full rounded-lg border border-border bg-bg px-3 py-2">
                                        @foreach ($methods as $key => $label)
                                            <option value="{{ $key }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            </div>
                        @endif
                        <label class="block font-medium">Catatan (opsional)
                            <input type="text" wire:model="grantNotes" maxlength="255" placeholder="mis. transfer BCA 28/11" class="mt-1.5 w-full rounded-lg border border-border bg-bg px-3 py-2">
                        </label>
                    @elseif ($modal === 'block')
                        <p class="text-text-muted">Email <span class="font-medium text-text">{{ $user->email }}</span> tidak akan bisa login maupun mendaftar lagi — lewat email & kata sandi maupun Google. Semua sesi (web &amp; aplikasi desktop) langsung dikeluarkan.</p>
                        <label class="block font-medium">Alasan (opsional, hanya terlihat admin)
                            <input type="text" wire:model="reason" maxlength="255" class="mt-1.5 w-full rounded-lg border border-border bg-bg px-3 py-2">
                            @error('reason') <span class="mt-1 block text-xs text-primary-600">{{ $message }}</span> @enderror
                        </label>
                    @else
                        <p class="text-text-muted">Akun <span class="font-medium text-text">{{ $user->email }}</span> beserta langganan dan log login-nya akan dihapus permanen. Riwayat pembayaran tetap disimpan untuk laporan keuangan.</p>
                        <label class="flex items-start gap-2 rounded-lg border border-border p-3">
                            <input type="checkbox" wire:model="alsoBlock" class="mt-0.5">
                            <span><span class="font-medium">Blokir email ini juga</span><span class="block text-xs text-text-muted">Supaya tidak bisa mendaftar lagi dengan email yang sama (termasuk lewat Google).</span></span>
                        </label>
                        <label class="block font-medium">Ketik <span class="font-mono text-xs">{{ $user->email }}</span> untuk konfirmasi
                            <input type="text" wire:model="deleteConfirm" class="mt-1.5 w-full rounded-lg border border-border bg-bg px-3 py-2">
                            @error('deleteConfirm') <span class="mt-1 block text-xs text-primary-600">{{ $message }}</span> @enderror
                        </label>
                    @endif
                </div>

                <div class="flex justify-end gap-2 border-t border-border p-4">
                    <button wire:click="closeModal" class="rounded-lg border border-border px-4 py-2 text-sm font-medium hover:bg-surface-alt">Batal</button>
                    @if ($modal === 'grant')
                        <button wire:click="grant" wire:loading.attr="disabled" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700">Aktifkan Paket</button>
                    @elseif ($modal === 'block')
                        <button wire:click="block" wire:loading.attr="disabled" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700">Blokir</button>
                    @else
                        <button wire:click="deleteUser" wire:loading.attr="disabled" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700">Hapus Permanen</button>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
