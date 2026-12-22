<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\PolicyBase;
use App\Enums\PolicyKind;
use App\Enums\ReconItem;
use App\Enums\ReconStatus;
use App\Models\DailyCloseShift;
use App\Models\FinancialPolicy;
use App\Models\FinancialReconciliation;
use Carbon\CarbonImmutable;

/**
 * Omzet selalu bruto. Settlement bersih (setelah biaya) dicatat terpisah dan
 * tidak pernah dibandingkan langsung dengan omzet bruto.
 */
class ReconciliationService
{
    public function __construct(private PolicyResolver $policies) {}

    public function recompute(DailyCloseShift $report): void
    {
        $report->load(['payments', 'deposits', 'transfers', 'settlements']);
        $date = $report->operational_date->format('Y-m-d');
        $policy = fn (PolicyKind $k) => $this->policies->for($k, $report->kdmp_id, $date);

        $cash = $report->paid(PaymentMethod::Cash);
        $qris = $report->paid(PaymentMethod::Qris);
        $edc = $report->paid(PaymentMethod::Edc);
        $other = $report->paid(PaymentMethod::Other);
        $sum = $cash + $qris + $edc + $other;

        $this->store($report, ReconItem::Omzet, basis: $sum, expected: $sum, actual: $report->gross_total);

        // Setoran tunai dan transfer Agrinas tetap dicatat sebagai transaksi, tanpa kewajiban rekonsiliasi.
        FinancialReconciliation::where('daily_close_shift_id', $report->id)
            ->whereIn('item', [ReconItem::CashDeposit->value, ReconItem::AgrinasTransfer->value])->delete();

        foreach ([[ReconItem::QrisSettlement, PolicyKind::QrisSettlement, 'qris', $qris], [ReconItem::EdcSettlement, PolicyKind::EdcSettlement, 'edc', $edc]] as [$item, $kind, $channel, $gross]) {
            $rows = $report->settlements->where('channel', $channel);
            $this->store($report, $item,
                basis: $gross,
                expected: $gross,
                actual: (int) $rows->sum('gross_amount'),
                fee: (int) $rows->sum('fee_amount'),
                policy: $policy($kind),
                openEnded: $rows->isEmpty());
        }

        $report->load('reconciliation');
    }

    /** Memperbarui status "belum jatuh tempo" yang tenggatnya sudah lewat, tanpa menghitung ulang angka. */
    public function markOverdue(): \Illuminate\Support\Collection
    {
        $rows = FinancialReconciliation::with('report.kdmp', 'report.shift')
            ->where('status', ReconStatus::Waiting->value)
            ->whereNotNull('due_on')->whereDate('due_on', '<', today())->get();
        $rows->each->update(['status' => ReconStatus::Difference]);

        return $rows;
    }

    private function base(FinancialPolicy $policy, DailyCloseShift $r): int
    {
        $cash = $r->paid(PaymentMethod::Cash);
        $other = $r->paid(PaymentMethod::Other);

        return match ($policy->base) {
            PolicyBase::GrossTotal => $r->gross_total,
            PolicyBase::Cash => $cash,
            PolicyBase::NonCash => $r->paid(PaymentMethod::Qris) + $r->paid(PaymentMethod::Edc),
            PolicyBase::NetReceipts => $cash + $other + (int) $r->settlements->sum('net_amount'),
            null => 0,
        };
    }

    private function store(DailyCloseShift $report, ReconItem $item, int $basis, ?int $expected, int $actual, int $fee = 0, ?FinancialPolicy $policy = null, bool $openEnded = false): void
    {
        // Tanpa kebijakan setoran, pembandingnya tetap tunai yang diterima.
        $reference = $expected ?? ($item === ReconItem::CashDeposit ? $basis : null);
        $difference = $reference === null ? null : $actual - $reference;
        $tolerance = $policy?->tolerance ?? 0;
        $due = $policy ? CarbonImmutable::parse($report->operational_date)->addDays($policy->due_days) : null;

        $status = match (true) {
            $expected === null => ReconStatus::NoPolicy,
            abs($difference) <= $tolerance => ReconStatus::Match,
            $difference < 0 && $due && $due->gte(today()) => ReconStatus::Waiting,
            $difference < 0 && ! $due && $openEnded => ReconStatus::Waiting,
            default => ReconStatus::Difference,
        };

        FinancialReconciliation::updateOrCreate(
            ['daily_close_shift_id' => $report->id, 'item' => $item->value],
            ['basis_amount' => $basis, 'expected_amount' => $expected, 'actual_amount' => $actual, 'fee_amount' => $fee,
                'difference' => $difference, 'tolerance' => $tolerance, 'due_on' => $due, 'status' => $status, 'financial_policy_id' => $policy?->id],
        );
    }
}
