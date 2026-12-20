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

    public function needsDeliveryRetry(): bool
    {
        if ($this->status !== self::READY) {
            return false;
        }

        // A replacement contains all pickup instructions and supersedes both initial messages.
        $messages = $this->notificationLogs()->where('recipient_email', $this->recipient_email)
            ->latest('id')->limit(2)->get(['type', 'status']);
        $latest = $messages->first();

        return $latest?->status === NotificationLog::FAILED
            || ($latest?->type === NotificationLog::INITIAL
                && $messages->last()->type === NotificationLog::READY
                && $messages->last()->status === NotificationLog::FAILED);
    }

    public function notificationLogs(): HasMany
    {
        return $this->hasMany(NotificationLog::class);
    }

    public function lockerAssignments(): HasMany
    {
        return $this->hasMany(LockerAssignment::class);
    }

    public function lastReleasedAssignment(): HasOne
    {
        return $this->hasOne(LockerAssignment::class)->whereNotNull('released_at')->latest('id');
    }

    public function activeLockerAssignment(): HasOne
    {
        return $this->hasOne(LockerAssignment::class)
            ->where('status', LockerAssignment::ACTIVE);
    }
}
