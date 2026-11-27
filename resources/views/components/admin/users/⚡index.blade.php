<?php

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

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function with(): array
    {
        return [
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
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-sm text-text-muted">{{ $users->total() }} pengguna terdaftar</p>

        <x-ui.search-input model="search" placeholder="Cari nama atau email..." class="sm:w-72" />
    </div>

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
                        @unless ($user->is_active)
                            <span class="shrink-0 rounded-full bg-surface-alt px-2 py-0.5 text-[11px] font-medium text-text-muted">Nonaktif</span>
                        @endunless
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
