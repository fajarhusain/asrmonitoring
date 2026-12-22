<?php

namespace App\Services;

use App\Enums\ReconStatus;
use App\Enums\Role;
use App\Models\DailyCloseShift;
use App\Models\User;
use App\Notifications\CloseShiftNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class Notifier
{
    public function managers(int $kdmpId, string $kind, string $title, string $body, ?string $url = null): void
    {
        $users = User::where('role', Role::Manager->value)->where('kdmp_id', $kdmpId)->where('is_active', true)->get();
        Notification::send($users, new CloseShiftNotification($kind, $title, $body, $url));
    }

    public function asr(string $kind, string $title, string $body, ?string $url = null, ?int $kecamatanId = null): void
    {
        $users = User::whereIn('role', [Role::AsrAdmin->value, Role::AsrVerifier->value, Role::AsrArea->value])->where('is_active', true)
            ->when($kecamatanId !== null, fn ($q) => $q->where(fn ($q) => $q->whereIn('role', [Role::AsrAdmin->value, Role::AsrVerifier->value])->orWhere(fn ($q) => $q->where('role', Role::AsrArea->value)->whereHas('kecamatans', fn ($k) => $k->whereKey($kecamatanId)))))->get();
        Notification::send($users, new CloseShiftNotification($kind, $title, $body, $url));
    }

    public function submitted(DailyCloseShift $r, array $missing): void
    {
        $url = $this->url($r);
        $this->managers($r->kdmp_id, 'submitted', 'Laporan berhasil dikirim', $r->label(), $url);
        $kecamatanId = $r->kdmp->kecamatan_id;
        $this->asr('incoming', 'Laporan baru menunggu verifikasi', $r->label(), $url, $kecamatanId);
        if ($missing) {
            $this->managers($r->kdmp_id, 'documents', 'Bukti transaksi belum lengkap', $r->label().'. Belum ada: '.implode(', ', $missing), $url);
        }
        $items = $r->reconciliation->where('status', ReconStatus::Difference)->map(fn ($x) => $x->item->label());
        if ($items->isNotEmpty()) {
            $body = $r->label().'. '.$items->implode('; ');
            $this->managers($r->kdmp_id, 'difference', 'Terdapat selisih transaksi', $body, $url);
            $this->asr('difference', 'Terdapat selisih transaksi', $body, $url, $kecamatanId);
        }
    }

    /** Menjalankan pengiriman hanya sekali untuk setiap kunci. */
    public function once(string $key, callable $send): bool
    {
        return DB::transaction(function () use ($key, $send) {
            if (! DB::table('reminder_logs')->insertOrIgnore(['key' => $key, 'created_at' => now()])) {
                return false;
            }
            $send();

            return true;
        });
    }

    public function url(DailyCloseShift $r): string
    {
        return route('reports.show', $r, false);
    }
}
