<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReorderSupplier extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function products()
    {
        return $this->hasMany(ReorderSupplierProduct::class, 'supplier_id');
    }
}
