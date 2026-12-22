<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Kecamatan extends Model
{
    protected $guarded = [];

    public function kdmps()
    {
        return $this->hasMany(Kdmp::class);
    }
}
