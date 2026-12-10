<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationLog extends Model
{
    public const READY = 'ready_for_pickup';

    public const INITIAL = 'initial_otp';

    public const REPLACEMENT = 'replacement_otp';

    public const PENDING = 'pending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }

    public function parcelOtp(): BelongsTo
    {
        return $this->belongsTo(ParcelOtp::class);
    }
}
