<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReorderRequestItem extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['quantity_requested' => 'integer', 'quantity_received' => 'integer'];
    }

    public function request()
    {
        return $this->belongsTo(ReorderRequest::class, 'reorder_request_id');
    }
}
