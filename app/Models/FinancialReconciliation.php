<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Enums\ReconItem;
use App\Enums\ReconStatus;

class FinancialReconciliation extends Model
{
    protected $guarded = [];

    protected $table = 'financial_reconciliation';

    protected function casts(): array
    {
        return ['item' => ReconItem::class, 'status' => ReconStatus::class, 'due_on' => 'date:Y-m-d', 'basis_amount' => 'integer', 'expected_amount' => 'integer', 'actual_amount' => 'integer', 'fee_amount' => 'integer', 'difference' => 'integer', 'tolerance' => 'integer'];
    }

    public function report()
    {
        return $this->belongsTo(DailyCloseShift::class, 'daily_close_shift_id');
    }

    public function policy()
    {
        return $this->belongsTo(FinancialPolicy::class, 'financial_policy_id');
    }
}
