@php
    use App\Services\FinanceReport;
    $rp = fn ($v) => FinanceReport::rupiah($v);
    $tz = FinanceReport::TIMEZONE;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Keuangan {{ $report->periodLabel() }}</title>
    <style>
        @page { margin: 24px 28px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #111; }
        h1 { font-size: 16px; margin: 0 0 2px; }
        .muted { color: #666; }
        .meta { margin-bottom: 10px; }
        .summary { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 12px; }
        .summary td { border: 1px solid #ddd; border-radius: 4px; padding: 6px 8px; width: 25%; }
        .summary .label { color: #666; font-size: 8px; }
        .summary .value { font-size: 13px; font-weight: bold; margin-top: 2px; }
        table.rows { width: 100%; border-collapse: collapse; }
        table.rows th { background: #f0f0f0; text-align: left; font-weight: bold; padding: 5px 4px; border-bottom: 1px solid #ccc; }
        table.rows td { padding: 4px; border-bottom: 1px solid #eee; vertical-align: top; }
        table.rows tr:nth-child(even) td { background: #fafafa; }
        .right { text-align: right; }
        .mono { font-family: DejaVu Sans Mono, monospace; font-size: 8px; }
        .totals td { font-weight: bold; border-top: 1px solid #999; background: #fff !important; }
        .footer { position: fixed; bottom: -12px; left: 0; right: 0; font-size: 8px; color: #888; }
        .note { margin-top: 8px; color: #a15c00; }
    </style>
</head>
<body>
    <h1>{{ config('app.name') }} — Laporan Keuangan</h1>
    <div class="meta muted">
        Periode transaksi: <strong style="color:#111">{{ $report->periodLabel() }}</strong> (WIB)
        &nbsp;·&nbsp; Status: {{ $statusLabel }} &nbsp;·&nbsp; Paket: {{ $packageLabel }} &nbsp;·&nbsp; Metode: {{ $methodLabel }}
        @if ($report->search !== '') &nbsp;·&nbsp; Cari: "{{ $report->search }}" @endif
    </div>

    <table class="summary">
        <tr>
            <td><div class="label">Jumlah transaksi</div><div class="value">{{ number_format($totals['count'], 0, ',', '.') }}</div></td>
            <td><div class="label">Transaksi lunas</div><div class="value">{{ number_format($totals['paid_count'], 0, ',', '.') }}</div></td>
            <td><div class="label">Total lunas</div><div class="value">{{ $rp($totals['paid_amount']) }}</div></td>
            <td><div class="label">Total nilai semua transaksi</div><div class="value">{{ $rp($totals['amount']) }}</div></td>
        </tr>
    </table>

    <table class="rows">
        <thead>
            <tr>
                <th>No</th>
                <th>No. Pesanan</th>
                <th>Tgl Transaksi</th>
                <th>Tgl Bayar</th>
                <th>Pengguna</th>
                <th>Paket</th>
                <th>Metode</th>
                <th>Status</th>
                <th class="right">Jumlah</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($payments as $i => $payment)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td class="mono">{{ $payment->order_id }}</td>
                    <td>{{ $payment->created_at->timezone($tz)->format('d/m/Y H:i') }}</td>
                    <td>{{ $payment->paid_at?->timezone($tz)->format('d/m/Y H:i') ?? '-' }}</td>
                    <td>{{ $payment->customerName() }}<br><span class="muted">{{ $payment->customerEmail() }}</span></td>
                    <td>{{ $payment->package?->name }}</td>
                    <td>{{ FinanceReport::methodLabel($payment->payment_type) }}</td>
                    <td>{{ $payment->statusLabel() }}</td>
                    <td class="right">{{ $rp($payment->gross_amount) }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="muted" style="text-align:center; padding: 16px">Tidak ada transaksi yang cocok dengan filter.</td></tr>
            @endforelse
        </tbody>
        @if ($payments->isNotEmpty())
            <tfoot>
                <tr class="totals"><td colspan="8" class="right">Total lunas</td><td class="right">{{ $rp($totals['paid_amount']) }}</td></tr>
                <tr class="totals"><td colspan="8" class="right">Total semua transaksi</td><td class="right">{{ $rp($totals['amount']) }}</td></tr>
            </tfoot>
        @endif
    </table>

    @if ($truncated)
        <p class="note">Catatan: PDF hanya memuat {{ number_format($rowLimit, 0, ',', '.') }} transaksi terbaru. Ringkasan dan total di atas tetap menghitung semua transaksi. Gunakan Export Excel untuk data lengkap.</p>
    @endif

    <div class="footer">Dicetak {{ now($tz)->format('d/m/Y H:i') }} WIB oleh {{ auth()->user()?->name }}</div>
</body>
</html>
