<?php

namespace App\Services;

use App\Enums\PolicyKind;
use App\Models\FinancialPolicy;

class PolicyResolver
{
    /** Kebijakan khusus KDMP mengalahkan kebijakan umum; di antara yang setara, tanggal berlaku terbaru dipakai. */
    public function for(PolicyKind $kind, int $kdmpId, string $date): ?FinancialPolicy
    {
        return FinancialPolicy::query()
            ->where('kind', $kind->value)
            ->where(fn ($q) => $q->whereNull('kdmp_id')->orWhere('kdmp_id', $kdmpId))
            ->whereDate('effective_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))
            ->orderByRaw('CASE WHEN kdmp_id IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();
    }
}
