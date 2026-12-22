<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CloseShiftCorrection extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'decided_at' => 'datetime'];
    }

    public function report()
    {
        return $this->belongsTo(DailyCloseShift::class, 'daily_close_shift_id');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
