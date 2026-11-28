<?php

use App\Models\BlockedEmail;
use App\Models\User;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new
#[Layout('layouts.admin', ['heading' => 'Pengguna'])]
#[Title('Pengguna')]
class extends Component
{
    use WithPagination;

    public string $search = '';

    public bool $showBlocked = false;

    public string $blockEmail = '';

    public string $blockReason = '';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    // Block an email that may not have an account yet (prevents sign-up).
    public function addBlockedEmail(): void
    {
        $data = $this->validate([
            'blockEmail' => ['required', 'email', 'max:255'],
            'blockReason' => ['nullable', 'string', 'max:255'],
        ], [], ['blockEmail' => 'email']);

        $existing = User::query()->where('email', $data['blockEmail'])->first();
        if ($existing && $existing->can('access admin')) {
            $this->addError('blockEmail', 'Email ini milik akun staf/admin.');
            return;
        }

        BlockedEmail::block($data['blockEmail'], $data['blockReason'] ?? null, auth()->id());
        if ($existing) {
            $existing->update(['is_active' => false]);
            $existing->tokens()->delete();
            \Illuminate\Support\Facades\DB::table('sessions')->where('user_id', $existing->id)->delete();
        }
        $this->reset(['blockEmail', 'blockReason']);
    }

    public function removeBlockedEmail(int $id): void
    {
        $blocked = BlockedEmail::findOrFail($id);
        User::query()->where('email', $blocked->email)->update(['is_active' => true]);
        $blocked->delete();
    }

    public function with(): array
    {
        $blockedSet = BlockedEmail::query()->pluck('email_normalized')->flip();

        return [
            'blockedSet' => $blockedSet,
            'blockedEmails' => $this->showBlocked ? BlockedEmail::query()->with('blocker:id,name')->latest()->get() : collect(),
            'blockedCount' => $blockedSet->count(),
            'users' => User::query()
                ->withoutPermission('access admin')
                ->when($this->search !== '', fn ($query) => $query
                    ->where(fn ($q) => $q
                        ->where('name', 'like', "%{$this->search}%")
                        ->orWhere('email', 'like', "%{$this->search}%")))
                ->withMax('loginLogs as last_login_at', 'logged_in_at')
                ->with(['activeSubscriptions.package:id,name'])
                ->orderBy('name')
                ->paginate(10),
        ];
    }
};
?>

<div class="space-y-4">
    @if (session('status'))
        <div class="rounded-lg border border-green-600/30 bg-green-50 px-3 py-2 text-sm text-green-700">{{ session('status') }}</div>
    @endif

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-sm text-text-muted">{{ $users->total() }} pengguna terdaftar</p>

        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
            <button wire:click="$toggle('showBlocked')" @class([
                'inline-flex items-center justify-center gap-1.5 rounded-lg border px-3 py-2 text-sm font-medium',
                'border-primary-600 bg-primary-50 text-primary-700' => $showBlocked,
                'border-border text-text-muted hover:bg-surface-alt hover:text-text' => ! $showBlocked,
            ])>
                <x-heroicon-o-no-symbol class="h-4 w-4" /> Email diblokir ({{ $blockedCount }})
            </button>
            <x-ui.search-input model="search" placeholder="Cari nama atau email..." class="sm:w-72" />
        </div>
    </div>

    @if ($showBlocked)
        <div class="rounded-2xl border border-border bg-surface p-4">
            <p class="text-sm font-semibold">Email diblokir</p>
            <p class="mt-1 text-xs text-text-muted">Email di daftar ini tidak bisa login maupun mendaftar — lewat email &amp; kata sandi atau Google. Blokir juga bisa dipakai untuk email yang belum punya akun.</p>
            <div class="mt-3 flex flex-col gap-2 sm:flex-row">
                <input type="email" wire:model="blockEmail" placeholder="email@contoh.com" class="flex-1 rounded-lg border border-border bg-bg px-3 py-2 text-sm">
                <input type="text" wire:model="blockReason" placeholder="Alasan (opsional)" class="flex-1 rounded-lg border border-border bg-bg px-3 py-2 text-sm">
                <button wire:click="addBlockedEmail" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700">Blokir email</button>
            </div>
            @error('blockEmail') <p class="mt-1 text-xs text-primary-600">{{ $message }}</p> @enderror
            <ul class="mt-3 divide-y divide-border text-sm">
                @forelse ($blockedEmails as $blocked)
                    <li wire:key="blk-{{ $blocked->id }}" class="flex flex-col gap-1 py-2 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <p class="truncate font-medium">{{ $blocked->email }}</p>
                            <p class="text-xs text-text-muted">{{ $blocked->created_at->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB{{ $blocked->blocker ? ' · oleh '.$blocked->blocker->name : '' }}{{ $blocked->reason ? ' · '.$blocked->reason : '' }}</p>
                        </div>
                        <button wire:click="removeBlockedEmail({{ $blocked->id }})" wire:confirm="Buka blokir {{ $blocked->email }}?" class="shrink-0 self-start rounded-lg border border-border px-3 py-1.5 text-xs font-medium hover:bg-surface-alt sm:self-auto">Buka blokir</button>
                    </li>
                @empty
                    <li class="py-3 text-center text-xs text-text-muted">Belum ada email yang diblokir.</li>
                @endforelse
            </ul>
        </div>
    @endif

    <div class="space-y-3">
        @forelse ($users as $user)
            <a href="{{ route('admin.users.show', $user) }}" wire:navigate class="flex items-center gap-4 rounded-2xl border border-border bg-surface p-4 hover:border-primary-600/50 hover:bg-surface-alt/40">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-primary-100 text-sm font-semibold text-primary-700">
                    {{ strtoupper(substr($user->name, 0, 1)) }}
                </div>

                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <p class="truncate text-sm font-medium">{{ $user->name }}</p>
                        @foreach ($user->activeSubscriptions as $active)
                            <span class="shrink-0 rounded-full bg-green-50 px-2 py-0.5 text-[11px] font-medium text-green-700">{{ $active->package->name }}</span>
                        @endforeach
                        @if ($blockedSet->has(\App\Models\BlockedEmail::normalize($user->email)))
                            <span class="shrink-0 rounded-full bg-primary-50 px-2 py-0.5 text-[11px] font-semibold text-primary-700">Diblokir</span>
                        @elseif (! $user->is_active)
                            <span class="shrink-0 rounded-full bg-surface-alt px-2 py-0.5 text-[11px] font-medium text-text-muted">Nonaktif</span>
                        @endif
                    </div>
                    <p class="truncate text-xs text-text-muted">{{ $user->email }}</p>
                </div>

                <div class="hidden shrink-0 text-right text-xs text-text-muted sm:block">
                    <p>Login terakhir</p>
                    <p class="font-medium text-text">{{ $user->last_login_at ? \Illuminate\Support\Carbon::parse($user->last_login_at)->diffForHumans() : 'Belum pernah' }}</p>
                </div>

                <x-heroicon-o-chevron-right class="h-4 w-4 shrink-0 text-text-muted" />
            </a>
        @empty
            <div class="rounded-2xl border border-dashed border-border p-8 text-center text-sm text-text-muted">
                Tidak ada pengguna yang cocok.
            </div>
        @endforelse
    </div>

    {{ $users->links('components.ui.pagination') }}
</div>
