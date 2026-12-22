<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyCashDeposit extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'deposited_at' => 'datetime'];
    }

    public function report()
    {
        return $this->belongsTo(DailyCloseShift::class, 'daily_close_shift_id');
    }
}
