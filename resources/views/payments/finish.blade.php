@php
    // Midtrans appends ?order_id=…&status_code=…&transaction_status=… to the
    // finish URL. Only used for the message — never trusted for activation.
    $status = request('transaction_status');
    $paid = in_array($status, ['settlement', 'capture'], true);
    $pending = $status === 'pending';
@endphp

@component('layouts.guest', ['title' => 'Pembayaran'])
    <div class="space-y-3 text-center">
        @if ($paid)
            <p class="text-lg font-semibold">Pembayaran berhasil 🎉</p>
            <p class="text-sm text-text-muted">Paket kamu sedang diaktifkan. Silakan kembali ke aplikasi Sampoernafinity — menu paket akan terbuka otomatis dalam beberapa detik.</p>
        @elseif ($pending)
            <p class="text-lg font-semibold">Menunggu pembayaran</p>
            <p class="text-sm text-text-muted">Selesaikan pembayaran sesuai instruksi. Setelah dibayar, paket aktif otomatis di aplikasi.</p>
        @else
            <p class="text-lg font-semibold">Pembayaran belum selesai</p>
            <p class="text-sm text-text-muted">Transaksi dibatalkan atau gagal. Kamu bisa mencoba lagi dari menu Paket di aplikasi.</p>
        @endif

        @if (request('order_id'))
            <p class="text-xs text-text-muted">No. pesanan: {{ request('order_id') }}</p>
        @endif

        <p class="pt-2 text-xs text-text-muted">Halaman ini boleh ditutup.</p>
    </div>
@endcomponent
