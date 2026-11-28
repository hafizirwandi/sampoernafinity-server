<?php

namespace App\Exports;

use App\Models\Payment;
use App\Services\FinanceReport;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Finance report as .xlsx: a title block with the active filters, one row
 * per transaction (amounts as real numbers so they can be summed/pivoted),
 * and a totals row computed with SUM formulas.
 */
class PaymentsReportExport implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithCustomStartCell, WithEvents, WithHeadings, WithMapping, WithTitle
{
    private const HEADER_ROW = 5;

    private int $rowNumber = 0;

    public function __construct(private readonly FinanceReport $report) {}

    public function query(): Builder
    {
        return $this->report->paymentsQuery();
    }

    public function title(): string
    {
        return 'Laporan Keuangan';
    }

    public function startCell(): string
    {
        return 'A'.self::HEADER_ROW;
    }

    public function headings(): array
    {
        return ['No', 'No. Pesanan', 'Tanggal Transaksi (WIB)', 'Tanggal Bayar (WIB)', 'Pengguna', 'Email', 'Paket', 'Metode Pembayaran', 'Status', 'Jumlah (Rp)'];
    }

    /** @param  Payment  $payment */
    public function map($payment): array
    {
        $tz = FinanceReport::TIMEZONE;

        return [
            ++$this->rowNumber,
            $payment->order_id,
            $payment->created_at?->timezone($tz)->format('d/m/Y H:i'),
            $payment->paid_at?->timezone($tz)->format('d/m/Y H:i') ?? '-',
            $payment->customerName(),
            $payment->customerEmail(),
            $payment->package?->name,
            FinanceReport::methodLabel($payment->payment_type),
            $payment->statusLabel(),
            $payment->gross_amount,
        ];
    }

    public function columnFormats(): array
    {
        return ['J' => '#,##0'];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $report = $this->report;
                $statusLabel = $report->status ? Payment::STATUS_LABELS[$report->status] : 'Semua';
                $methodLabel = $report->paymentType ? FinanceReport::methodLabel($report->paymentType) : 'Semua';
                $packageLabel = $report->packageId ? (\App\Models\Package::find($report->packageId)?->name ?? '-') : 'Semua';

                $sheet->setCellValue('A1', config('app.name').' — Laporan Keuangan');
                $sheet->setCellValue('A2', 'Periode transaksi: '.$report->periodLabel().' (WIB)');
                $sheet->setCellValue('A3', "Status: {$statusLabel} · Paket: {$packageLabel} · Metode: {$methodLabel}".($report->search !== '' ? " · Cari: {$report->search}" : '').' · Dicetak: '.now(FinanceReport::TIMEZONE)->format('d/m/Y H:i').' WIB');
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
                $sheet->getStyle('A2:A3')->getFont()->setSize(10);

                $header = 'A'.self::HEADER_ROW.':J'.self::HEADER_ROW;
                $sheet->getStyle($header)->getFont()->setBold(true);
                $sheet->getStyle($header)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EEEEEE');
                $sheet->freezePane('A'.(self::HEADER_ROW + 1));

                $first = self::HEADER_ROW + 1;
                $last = self::HEADER_ROW + max(1, $this->rowNumber);
                $totalRow = $last + 2;

                $sheet->setCellValue("I{$totalRow}", 'Total semua');
                $sheet->setCellValue("J{$totalRow}", $this->rowNumber ? "=SUM(J{$first}:J{$last})" : 0);
                $sheet->setCellValue('I'.($totalRow + 1), 'Total lunas');
                $sheet->setCellValue('J'.($totalRow + 1), $this->rowNumber ? "=SUMIF(I{$first}:I{$last},\"".Payment::STATUS_LABELS['paid']."\",J{$first}:J{$last})" : 0);
                $sheet->getStyle("I{$totalRow}:J".($totalRow + 1))->getFont()->setBold(true);
                $sheet->getStyle("J{$totalRow}:J".($totalRow + 1))->getNumberFormat()->setFormatCode('#,##0');
            },
        ];
    }
}
