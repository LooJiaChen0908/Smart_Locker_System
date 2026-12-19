<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Parcel extends Model
{
    public const PENDING = 'pending';

    public const READY = 'ready_for_pickup';

    public const COLLECTED = 'collected';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [self::PENDING, self::READY, self::COLLECTED, self::CANCELLED];

    protected $fillable = ['tracking_number', 'recipient_name', 'recipient_email', 'recipient_phone', 'description'];

    protected function casts(): array
    {
        return ['ready_at' => 'datetime', 'collected_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [self::PENDING, self::READY], true);
    }

    public function registrar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    public function otps(): HasMany
    {
        return $this->hasMany(ParcelOtp::class);
    }

    public function notificationLogs(): HasMany
    {
        return $this->hasMany(NotificationLog::class);
    }

    public function lockerAssignments(): HasMany
    {
        return $this->hasMany(LockerAssignment::class);
    }

    public function activeLockerAssignment(): HasOne
    {
        return $this->hasOne(LockerAssignment::class)
            ->where('status', LockerAssignment::ACTIVE);
    }
}
