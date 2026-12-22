<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Enums\PaymentMethod;

class DailyPaymentDetail extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['method' => PaymentMethod::class, 'gross_amount' => 'integer'];
    }

    public function report()
    {
        return $this->belongsTo(DailyCloseShift::class, 'daily_close_shift_id');
    }
}
