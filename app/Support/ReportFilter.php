<?php

namespace App\Support;

use App\Enums\ReportStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ReportFilter
{
    public function __construct(
        public string $from,
        public string $to,
        public ?int $kecamatanId = null,
        public ?int $kdmpId = null,
        public ?string $status = null,
        public ?array $allowedKecamatanIds = null,
    ) {}

    public static function fromRequest(Request $request, User $user, ?string $defaultFrom = null): self
    {
        $d = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'kecamatan_id' => ['nullable', 'integer'],
            'kdmp_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::enum(ReportStatus::class)],
        ]);
        $to = $d['to'] ?? today()->format('Y-m-d');
        $from = $d['from'] ?? min($to, $defaultFrom ?? $to);
        if (CarbonImmutable::parse($from)->diffInDays($to) > 366) {
            throw ValidationException::withMessages(['from' => 'Rentang tanggal maksimal satu tahun.']);
        }
        $f = new self($from, $to, isset($d['kecamatan_id']) ? (int) $d['kecamatan_id'] : null, isset($d['kdmp_id']) ? (int) $d['kdmp_id'] : null, $d['status'] ?? null);
        if (! $user->isAsr()) {
            // Manajer selalu dibatasi ke KDMP miliknya, apa pun parameter yang dikirim.
            $f->kdmpId = $user->kdmp_id ?? 0;
            $f->kecamatanId = null;
        } else {
            if ($user->role !== \App\Enums\Role::SuperAdmin) {
                $allowed = $user->kecamatans()->pluck('kecamatans.id')->all();
                $f->allowedKecamatanIds = $allowed;
                if ($f->kecamatanId !== null && ! in_array($f->kecamatanId, $allowed, true)) {
                    throw ValidationException::withMessages(['kecamatan_id' => 'Kecamatan ini bukan wilayah penugasan Anda.']);
                }
                if ($f->kdmpId !== null && ! \App\Models\Kdmp::whereKey($f->kdmpId)->whereIn('kecamatan_id', $allowed)->exists()) {
                    throw ValidationException::withMessages(['kdmp_id' => 'KDMP ini bukan wilayah penugasan Anda.']);
                }
                if ($f->kecamatanId === null && count($allowed) === 1) {
                    $f->kecamatanId = $allowed[0];
                }
            }
        }

        return $f;
    }

    /** Batas atas eksklusif, supaya indeks tanggal tetap terpakai. */
    public function before(): string
    {
        return CarbonImmutable::parse($this->to)->addDay()->format('Y-m-d');
    }

    public function with(string $from, string $to): self
    {
        return new self($from, $to, $this->kecamatanId, $this->kdmpId, $this->status, $this->allowedKecamatanIds);
    }

    public function toArray(): array
    {
        return ['from' => $this->from, 'to' => $this->to, 'kecamatan_id' => $this->kecamatanId, 'kdmp_id' => $this->kdmpId, 'status' => $this->status];
    }
}
