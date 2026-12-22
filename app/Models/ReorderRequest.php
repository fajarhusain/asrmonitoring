<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReorderRequest extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['received_at' => 'datetime', 'request_verified_at' => 'datetime', 'receipt_verified_at' => 'datetime', 'wms_entered_at' => 'datetime'];
    }

    public function kdmp()
    {
        return $this->belongsTo(Kdmp::class);
    }

    public function manager()
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function items()
    {
        return $this->hasMany(ReorderRequestItem::class);
    }
}
