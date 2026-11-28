<?php

namespace App\Services;

use App\Models\PackageSubscription;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Finance numbers for the admin dashboard, the report table and its
 * Excel/PDF exports — all three read the same filters through here so the
 * figures always agree.
 *
 * Timestamps are stored in UTC; reporting days are Indonesian (WIB) days,
 * so date filters are converted at the boundaries and daily grouping
 * shifts by the WIB offset.
 */
class FinanceReport
{
    public const TIMEZONE = 'Asia/Jakarta';

    private const WIB_OFFSET_HOURS = 7;

    public string $dateFrom;

    public string $dateTo;

    public ?string $status;

    public ?int $packageId;

    public ?string $paymentType;

    public string $search;

    public function __construct(array $filters = [])
    {
        $today = Carbon::now(self::TIMEZONE)->toDateString();

        $this->dateFrom = $this->validDate($filters['from'] ?? null) ?? Carbon::now(self::TIMEZONE)->subDays(29)->toDateString();
        $this->dateTo = $this->validDate($filters['to'] ?? null) ?? $today;

        if ($this->dateFrom > $this->dateTo) {
            [$this->dateFrom, $this->dateTo] = [$this->dateTo, $this->dateFrom];
        }

        $status = $filters['status'] ?? null;
        $this->status = array_key_exists((string) $status, Payment::STATUS_LABELS) ? $status : null;
        $this->packageId = ! empty($filters['package']) ? (int) $filters['package'] : null;
        $this->paymentType = ! empty($filters['method']) ? (string) $filters['method'] : null;
        $this->search = trim((string) ($filters['search'] ?? ''));
    }

    private function validDate(?string $value): ?string
    {
        if (! $value || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value, self::TIMEZONE)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /** UTC instant where the first selected WIB day starts. */
    public function startUtc(): Carbon
    {
        return Carbon::parse($this->dateFrom, self::TIMEZONE)->startOfDay()->utc();
    }

    /** UTC instant where the last selected WIB day ends. */
    public function endUtc(): Carbon
    {
        return Carbon::parse($this->dateTo, self::TIMEZONE)->endOfDay()->utc();
    }

    public function periodLabel(): string
    {
        $from = Carbon::parse($this->dateFrom)->translatedFormat('d M Y');
        $to = Carbon::parse($this->dateTo)->translatedFormat('d M Y');

        return $from === $to ? $from : "{$from} – {$to}";
    }

    /** Query string to carry the current filters into export links. */
    public function toQuery(): array
    {
        return array_filter([
            'from' => $this->dateFrom,
            'to' => $this->dateTo,
            'status' => $this->status,
            'package' => $this->packageId,
            'method' => $this->paymentType,
            'search' => $this->search !== '' ? $this->search : null,
        ], fn ($value) => $value !== null);
    }

    /**
     * Transactions created in the period, with every filter applied — what
     * the report table and the exports list.
     */
    public function paymentsQuery(): Builder
    {
        return Payment::query()
            ->with(['user:id,name,email', 'package:id,name'])
            ->whereBetween('created_at', [$this->startUtc(), $this->endUtc()])
            ->when($this->status, fn ($q) => $q->where('status', $this->status))
            ->when($this->packageId, fn ($q) => $q->where('package_id', $this->packageId))
            ->when($this->paymentType, fn ($q) => $q->where('payment_type', $this->paymentType))
            ->when($this->search !== '', fn ($q) => $q->where(fn ($inner) => $inner
                ->where('order_id', 'like', "%{$this->search}%")
                ->orWhere('customer_name', 'like', "%{$this->search}%")
                ->orWhere('customer_email', 'like', "%{$this->search}%")
                ->orWhereHas('user', fn ($u) => $u
                    ->where('name', 'like', "%{$this->search}%")
                    ->orWhere('email', 'like', "%{$this->search}%"))))
            ->latest();
    }

    /**
     * Revenue counts money actually received: paid transactions, dated by
     * when they were paid (not when the checkout was opened).
     */
    private function paidQuery(): Builder
    {
        return Payment::query()
            ->where('status', 'paid')
            ->whereBetween('paid_at', [$this->startUtc(), $this->endUtc()])
            ->when($this->packageId, fn ($q) => $q->where('package_id', $this->packageId))
            ->when($this->paymentType, fn ($q) => $q->where('payment_type', $this->paymentType));
    }

    /**
     * Same-length window right before the current one, for "vs previous
     * period" deltas on the dashboard.
     */
    private function previousPeriod(): self
    {
        $days = Carbon::parse($this->dateFrom)->diffInDays(Carbon::parse($this->dateTo)) + 1;

        return new self([
            'from' => Carbon::parse($this->dateFrom)->subDays($days)->toDateString(),
            'to' => Carbon::parse($this->dateFrom)->subDay()->toDateString(),
            'package' => $this->packageId,
            'method' => $this->paymentType,
        ]);
    }

    public function summary(): array
    {
        $paid = $this->paidQuery();
        $revenue = (int) (clone $paid)->sum('gross_amount');
        $paidCount = (int) (clone $paid)->count();

        $created = Payment::query()
            ->whereBetween('created_at', [$this->startUtc(), $this->endUtc()])
            ->when($this->packageId, fn ($q) => $q->where('package_id', $this->packageId))
            ->when($this->paymentType, fn ($q) => $q->where('payment_type', $this->paymentType));

        $createdCount = (int) (clone $created)->count();
        $pendingCount = (int) (clone $created)->where('status', 'pending')->count();
        $pendingAmount = (int) (clone $created)->where('status', 'pending')->sum('gross_amount');

        $previous = $this->previousPeriod()->paidQuery();
        $previousRevenue = (int) (clone $previous)->sum('gross_amount');

        return [
            'revenue' => $revenue,
            'paid_count' => $paidCount,
            'average' => $paidCount ? (int) round($revenue / $paidCount) : 0,
            'created_count' => $createdCount,
            'pending_count' => $pendingCount,
            'pending_amount' => $pendingAmount,
            'conversion' => $createdCount ? round($paidCount / $createdCount * 100, 1) : null,
            'paying_customers' => (int) (clone $paid)->distinct()->count('user_id'),
            'previous_revenue' => $previousRevenue,
            'revenue_change' => $previousRevenue ? round(($revenue - $previousRevenue) / $previousRevenue * 100, 1) : null,
            'active_subscribers' => PackageSubscription::query()
                ->where('status', 'active')
                ->where('started_at', '<=', now())
                ->where('ended_at', '>', now())
                ->distinct()
                ->count('user_id'),
        ];
    }

    /**
     * Revenue per WIB day (or per month for ranges over ~3 months), with
     * empty buckets filled in so the chart has no gaps.
     *
     * @return Collection<int, array{key: string, label: string, revenue: int, count: int}>
     */
    public function revenueSeries(): Collection
    {
        $from = Carbon::parse($this->dateFrom);
        $to = Carbon::parse($this->dateTo);
        $monthly = $from->diffInDays($to) > 92;

        $bucketSql = $monthly
            ? "DATE_FORMAT(DATE_ADD(paid_at, INTERVAL ".self::WIB_OFFSET_HOURS." HOUR), '%Y-%m')"
            : "DATE(DATE_ADD(paid_at, INTERVAL ".self::WIB_OFFSET_HOURS." HOUR))";

        $rows = $this->paidQuery()
            ->selectRaw("{$bucketSql} as bucket, SUM(gross_amount) as revenue, COUNT(*) as total")
            ->groupBy('bucket')
            ->pluck('revenue', 'bucket')
            ->map(fn ($value) => (int) $value);

        $counts = $this->paidQuery()
            ->selectRaw("{$bucketSql} as bucket, COUNT(*) as total")
            ->groupBy('bucket')
            ->pluck('total', 'bucket')
            ->map(fn ($value) => (int) $value);

        $series = collect();
        $cursor = $monthly ? $from->copy()->startOfMonth() : $from->copy();

        while ($cursor->lte($to)) {
            $key = $monthly ? $cursor->format('Y-m') : $cursor->toDateString();
            $series->push([
                'key' => $key,
                'label' => $monthly ? $cursor->translatedFormat('M Y') : $cursor->translatedFormat('d M'),
                'revenue' => $rows[$key] ?? 0,
                'count' => $counts[$key] ?? 0,
            ]);
            $monthly ? $cursor->addMonth() : $cursor->addDay();
        }

        return $series;
    }

    /** @return Collection<int, object{name: string, revenue: int, total: int}> */
    public function revenueByPackage(): Collection
    {
        return $this->paidQuery()
            ->join('packages', 'packages.id', '=', 'payments.package_id')
            ->selectRaw('packages.name as name, SUM(payments.gross_amount) as revenue, COUNT(*) as total')
            ->groupBy('packages.id', 'packages.name')
            ->orderByDesc('revenue')
            ->get()
            ->map(fn ($row) => (object) ['name' => $row->name, 'revenue' => (int) $row->revenue, 'total' => (int) $row->total]);
    }

    /** @return Collection<int, object{name: string, revenue: int, total: int}> */
    public function revenueByMethod(): Collection
    {
        return $this->paidQuery()
            ->selectRaw('payment_type, SUM(gross_amount) as revenue, COUNT(*) as total')
            ->groupBy('payment_type')
            ->orderByDesc('revenue')
            ->get()
            ->map(fn ($row) => (object) ['name' => self::methodLabel($row->payment_type), 'revenue' => (int) $row->revenue, 'total' => (int) $row->total]);
    }

    /** Totals for the filtered report rows. */
    public function reportTotals(): array
    {
        $base = $this->paymentsQuery()->reorder();

        return [
            'count' => (int) (clone $base)->count(),
            'amount' => (int) (clone $base)->sum('gross_amount'),
            'paid_amount' => (int) (clone $base)->where('status', 'paid')->sum('gross_amount'),
            'paid_count' => (int) (clone $base)->where('status', 'paid')->count(),
        ];
    }

    /** Payment methods that actually occur, for the filter dropdown. */
    public static function availableMethods(): array
    {
        return Payment::query()
            ->whereNotNull('payment_type')
            ->distinct()
            ->orderBy('payment_type')
            ->pluck('payment_type')
            ->mapWithKeys(fn ($type) => [$type => self::methodLabel($type)])
            ->all();
    }

    public static function methodLabel(?string $type): string
    {
        return match ($type) {
            null, '' => 'Belum dipilih',
            'bank_transfer' => 'Transfer bank (VA)',
            'echannel' => 'Mandiri Bill',
            'credit_card' => 'Kartu kredit',
            'gopay' => 'GoPay',
            'shopeepay' => 'ShopeePay',
            'qris' => 'QRIS',
            'cstore' => 'Minimarket',
            'akulaku' => 'Akulaku',
            'manual_transfer' => 'Manual · Transfer langsung',
            'manual_cash' => 'Manual · Tunai',
            'manual_other' => 'Manual · Lainnya',
            'manual_free' => 'Manual · Gratis / promo',
            'kredivo' => 'Kredivo',
            default => \Illuminate\Support\Str::headline($type),
        };
    }

    public static function rupiah(int|float $amount): string
    {
        return 'Rp '.number_format((float) $amount, 0, ',', '.');
    }
}
