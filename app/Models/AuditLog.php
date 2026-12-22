<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array', 'created_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Jejak audit hanya bisa ditambah. */
    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Jejak audit tidak dapat diubah.'));
        static::deleting(fn () => throw new \LogicException('Jejak audit tidak dapat dihapus.'));
    }
}
