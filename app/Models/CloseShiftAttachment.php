<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Enums\AttachmentType;
use Illuminate\Database\Eloquent\SoftDeletes;

class CloseShiftAttachment extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['type' => AttachmentType::class, 'size' => 'integer'];
    }

    public function report()
    {
        return $this->belongsTo(DailyCloseShift::class, 'daily_close_shift_id');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
