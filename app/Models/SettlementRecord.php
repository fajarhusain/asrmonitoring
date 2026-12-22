<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SettlementRecord extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['gross_amount' => 'integer', 'fee_amount' => 'integer', 'net_amount' => 'integer', 'settled_on' => 'date:Y-m-d'];
    }

    public function report()
    {
        return $this->belongsTo(DailyCloseShift::class, 'daily_close_shift_id');
    }
}
