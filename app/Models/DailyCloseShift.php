<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Enums\PaymentMethod;
use App\Enums\ReportStatus;
use App\Enums\Role;
use Illuminate\Database\Eloquent\Builder;

class DailyCloseShift extends Model
{
    protected $guarded = [];

    protected $attributes = ['gross_total' => 0, 'lock_version' => 1, 'status' => 'draft'];

    protected function casts(): array
    {
        return ['operational_date' => 'date:Y-m-d', 'opened_at' => 'datetime', 'closed_at' => 'datetime', 'submitted_at' => 'datetime', 'verified_at' => 'datetime', 'normalized_at' => 'datetime', 'normalization_before' => 'array', 'status' => ReportStatus::class, 'gross_total' => 'integer', 'lock_version' => 'integer'];
    }

    public function kdmp()
    {
        return $this->belongsTo(Kdmp::class);
    }

    public function shift()
    {
        return $this->belongsTo(Shift::class);
    }

    public function submitter()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function normalizer()
    {
        return $this->belongsTo(User::class, 'normalized_by');
    }

    public function payments()
    {
        return $this->hasMany(DailyPaymentDetail::class)->orderBy('id');
    }

    public function deposits()
    {
        return $this->hasMany(DailyCashDeposit::class);
    }

    public function transfers()
    {
        return $this->hasMany(AgrinasTransfer::class);
    }

    public function settlements()
    {
        return $this->hasMany(SettlementRecord::class);
    }

    public function attachments()
    {
        return $this->hasMany(CloseShiftAttachment::class);
    }

    public function verifications()
    {
        return $this->hasMany(CloseShiftVerification::class);
    }

    public function corrections()
    {
        return $this->hasMany(CloseShiftCorrection::class);
    }

    public function reconciliation()
    {
        return $this->hasMany(FinancialReconciliation::class)->orderBy('id');
    }

    public function paid(PaymentMethod $method): int
    {
        return (int) $this->payments->firstWhere('method', $method)?->gross_amount;
    }

    /** Manajer hanya melihat KDMP miliknya; ASR melihat semua laporan selain draft. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->role === Role::SuperAdmin) {
            return;
        }
        if ($user->role === Role::Manager) {
            $query->where('kdmp_id', $user->kdmp_id ?? 0);
        } else {
            $query->where('status', '!=', ReportStatus::Draft->value);
            $query->whereHas('kdmp', fn ($q) => $q->whereIn('kecamatan_id', $user->kecamatans()->select('kecamatans.id')));
        }
    }

    public function label(): string
    {
        return $this->kdmp->name.', '.$this->operational_date->format('d/m/Y').', '.$this->shift->name;
    }
}
