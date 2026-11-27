<?php

use App\Models\OverlayTemplate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('layouts.admin', ['heading' => 'Template Overlay'])]
#[Title('Template Overlay')]
class extends Component
{
    public function toggleFree(int $id): void
    {
        $template = OverlayTemplate::findOrFail($id);
        $template->update(['is_free' => ! $template->is_free]);
    }

    public function toggleActive(int $id): void
    {
        $template = OverlayTemplate::findOrFail($id);
        $template->update(['is_active' => ! $template->is_active]);
    }

    public function with(): array
    {
        return [
            'groups' => OverlayTemplate::query()->orderBy('widget')->orderBy('sort_order')->get()->groupBy('widget'),
        ];
    }
};
?>

<div class="space-y-4">
    <div class="rounded-2xl border border-border bg-surface p-5 text-sm text-text-muted">
        Atur style overlay mana yang <span class="font-medium text-text">Gratis</span> (bisa dipakai semua pengguna) dan mana yang
        <span class="font-medium text-text">Pro</span>. Style Pro hanya bisa dipakai pengguna yang paketnya berisi fitur
        <span class="font-mono text-xs">{{ OverlayTemplate::PRO_FEATURE }}</span> &mdash; atur di
        <a href="{{ route('admin.packages.index') }}" class="text-primary-600 hover:underline">Paket Harga</a>.
        Style nonaktif disembunyikan dari aplikasi.
    </div>

    @forelse ($groups as $widget => $templates)
        <div class="rounded-2xl border border-border bg-surface">
            <div class="flex items-center justify-between border-b border-border px-4 py-3">
                <h2 class="text-sm font-semibold">{{ $templates->first()->widgetLabel() }}</h2>
                <span class="text-xs text-text-muted">{{ $templates->where('is_free', true)->count() }} gratis &middot; {{ $templates->where('is_free', false)->count() }} Pro</span>
            </div>

            <ul class="divide-y divide-border">
                @foreach ($templates as $template)
                    <li wire:key="tpl-{{ $template->id }}" class="flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-center">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="text-sm font-medium">{{ $loop->iteration }}. {{ $template->name }}</p>
                                <span class="font-mono text-[11px] text-text-muted">{{ $template->key }}</span>
                                @unless ($template->is_active)
                                    <span class="rounded-full bg-surface-alt px-2 py-0.5 text-[11px] font-medium text-text-muted">Nonaktif</span>
                                @endunless
                            </div>
                            @if ($template->description)
                                <p class="text-xs text-text-muted">{{ $template->description }}</p>
                            @endif
                        </div>

                        <div class="flex shrink-0 items-center gap-2">
                            <div class="inline-flex overflow-hidden rounded-lg border border-border text-xs font-medium">
                                <button wire:click="toggleFree({{ $template->id }})" @disabled($template->is_free) @class([
                                    'px-3 py-1.5',
                                    'bg-green-600 text-white' => $template->is_free,
                                    'text-text-muted hover:bg-surface-alt' => ! $template->is_free,
                                ])>Gratis</button>
                                <button wire:click="toggleFree({{ $template->id }})" @disabled(! $template->is_free) @class([
                                    'px-3 py-1.5',
                                    'bg-primary-600 text-white' => ! $template->is_free,
                                    'text-text-muted hover:bg-surface-alt' => $template->is_free,
                                ])>Pro</button>
                            </div>

                            <button wire:click="toggleActive({{ $template->id }})" class="rounded-lg border border-border px-3 py-1.5 text-xs font-medium text-text-muted hover:bg-surface-alt hover:text-text">
                                {{ $template->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                            </button>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    @empty
        <div class="rounded-2xl border border-dashed border-border p-8 text-center text-sm text-text-muted">Belum ada template overlay.</div>
    @endforelse
</div>
