<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AgrinasTransfer extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'transferred_at' => 'datetime'];
    }

    public function report()
    {
        return $this->belongsTo(DailyCloseShift::class, 'daily_close_shift_id');
    }
}
