<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LockerAssignment extends Model
{
    public const ACTIVE = 'active';

    public const RELEASED = 'released';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [self::ACTIVE, self::RELEASED, self::CANCELLED];

    public const REASON_COLLECTED = 'collected';

    public const REASON_CANCELLED = 'parcel_cancelled';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    public function locker(): BelongsTo
    {
        return $this->belongsTo(Locker::class);
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(Parcel::class);
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
