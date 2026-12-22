<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('financial_reconciliation')
            ->whereIn('item', ['cash_deposit', 'agrinas_transfer'])
            ->delete();

        $policies = DB::table('financial_policies')
            ->whereIn('kind', ['cash_deposit', 'agrinas_transfer'])
            ->whereNull('effective_to')
            ->get(['id', 'effective_from']);

        foreach ($policies as $policy) {
            DB::table('financial_policies')->where('id', $policy->id)->update([
                'effective_to' => max('2026-12-21', substr((string) $policy->effective_from, 0, 10)),
            ]);
        }
    }

    public function down(): void
    {
        // Derived comparisons are not recreated automatically; old policies remain archived.
    }
};
