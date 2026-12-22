<?php

namespace App\Policies;

use App\Enums\ReportStatus;
use App\Enums\Role;
use App\Models\DailyCloseShift;
use App\Models\User;

class DailyCloseShiftPolicy
{
    private function owns(User $u, DailyCloseShift $r): bool
    {
        return $u->role === Role::Manager && $u->kdmp_id !== null && $u->kdmp_id === $r->kdmp_id;
    }

    public function view(User $u, DailyCloseShift $r): bool
    {
        return $this->owns($u, $r) || ($u->canAccessKecamatan($r->kdmp?->kecamatan_id) && $r->status !== ReportStatus::Draft);
    }

    public function create(User $u): bool
    {
        return $u->role === Role::Manager && $u->kdmp_id !== null;
    }

    public function update(User $u, DailyCloseShift $r): bool
    {
        return $this->owns($u, $r) && $r->status->editable();
    }

    public function addLate(User $u, DailyCloseShift $r): bool
    {
        return $this->owns($u, $r) && $r->status === ReportStatus::Submitted;
    }

    public function attach(User $u, DailyCloseShift $r): bool
    {
        return $this->update($u, $r) || $this->addLate($u, $r);
    }

    public function requestCorrection(User $u, DailyCloseShift $r): bool
    {
        return $this->owns($u, $r) && $r->status === ReportStatus::Approved;
    }

    public function verify(User $u, DailyCloseShift $r): bool
    {
        return $u->canAccessKecamatan($r->kdmp?->kecamatan_id) && in_array($r->status, [ReportStatus::Submitted, ReportStatus::Rejected], true);
    }
}
