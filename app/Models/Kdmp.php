<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Kdmp extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['reporting_since' => 'date:Y-m-d', 'is_active' => 'boolean'];
    }

    public function kecamatan()
    {
        return $this->belongsTo(Kecamatan::class);
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function reports()
    {
        return $this->hasMany(DailyCloseShift::class);
    }

    public function shifts()
    {
        return $this->belongsToMany(Shift::class);
    }

    /** Shift yang wajib dilaporkan; bila tidak diatur khusus, semua shift aktif berlaku. */
    public function requiredShifts(\Illuminate\Support\Collection $activeShifts): \Illuminate\Support\Collection
    {
        $own = $this->shifts->pluck('id');

        return $own->isEmpty() ? $activeShifts : $activeShifts->whereIn('id', $own)->values();
    }
}
