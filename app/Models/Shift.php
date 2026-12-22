<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Carbon\CarbonImmutable;

class Shift extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['operating_days' => 'array', 'is_active' => 'boolean', 'deadline_minutes' => 'integer'];
    }

    public function startsAt(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date.' '.$this->start_time);
    }

    /** Jam tutup; shift yang melewati tengah malam berakhir di hari berikutnya. */
    public function endsAt(string $date): CarbonImmutable
    {
        $end = CarbonImmutable::parse($date.' '.$this->end_time);

        return $end->lessThanOrEqualTo($this->startsAt($date)) ? $end->addDay() : $end;
    }

    public function deadlineAt(string $date): CarbonImmutable
    {
        return $this->endsAt($date)->addMinutes($this->deadline_minutes);
    }

    public function runsOn(CarbonImmutable $date): bool
    {
        return in_array($date->dayOfWeekIso, $this->operating_days, false);
    }
}
