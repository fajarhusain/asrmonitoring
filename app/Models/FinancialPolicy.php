<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Enums\PolicyBase;
use App\Enums\PolicyKind;

class FinancialPolicy extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['kind' => PolicyKind::class, 'base' => PolicyBase::class, 'effective_from' => 'date:Y-m-d', 'effective_to' => 'date:Y-m-d', 'percent' => 'decimal:2', 'retained_amount' => 'integer', 'tolerance' => 'integer', 'due_days' => 'integer'];
    }

    public function kdmp()
    {
        return $this->belongsTo(Kdmp::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Kewajiban dalam rupiah penuh, dihitung dengan bilangan bulat. */
    public function obligation(int $base): int
    {
        $basisPoints = (int) round((float) $this->percent * 100);

        return max(0, intdiv($base * $basisPoints + 5000, 10000) - $this->retained_amount);
    }
}
