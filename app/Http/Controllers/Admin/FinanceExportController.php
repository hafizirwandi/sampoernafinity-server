<?php

namespace App\Http\Controllers\Admin;

use App\Exports\PaymentsReportExport;
use App\Http\Controllers\Controller;
use App\Models\Package;
use App\Models\Payment;
use App\Services\FinanceReport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FinanceExportController extends Controller
{
    /** PDF stays readable (and dompdf stays fast) up to this many rows. */
    private const PDF_ROW_LIMIT = 2000;

    public function excel(Request $request): BinaryFileResponse
    {
        $report = new FinanceReport($request->query());

        return Excel::download(new PaymentsReportExport($report), $this->fileName($report, 'xlsx'));
    }

    public function pdf(Request $request): Response
    {
        $report = new FinanceReport($request->query());
        $query = $report->paymentsQuery();
        $total = (clone $query)->count();

        $pdf = Pdf::loadView('finance.report-pdf', [
            'report' => $report,
            'payments' => $query->limit(self::PDF_ROW_LIMIT)->get(),
            'totals' => $report->reportTotals(),
            'truncated' => $total > self::PDF_ROW_LIMIT,
            'rowLimit' => self::PDF_ROW_LIMIT,
            'statusLabel' => $report->status ? Payment::STATUS_LABELS[$report->status] : 'Semua',
            'packageLabel' => $report->packageId ? (Package::find($report->packageId)?->name ?? '-') : 'Semua',
            'methodLabel' => $report->paymentType ? FinanceReport::methodLabel($report->paymentType) : 'Semua',
        ])->setPaper('a4', 'landscape');

        return $pdf->download($this->fileName($report, 'pdf'));
    }

    private function fileName(FinanceReport $report, string $extension): string
    {
        return "laporan-keuangan_{$report->dateFrom}_sd_{$report->dateTo}.{$extension}";
    }
}
