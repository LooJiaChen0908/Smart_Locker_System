<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Locker extends Model
{
    public const AVAILABLE = 'available';

    public const OCCUPIED = 'occupied';

    public const MAINTENANCE = 'maintenance';

    public const STATUSES = [self::AVAILABLE, self::OCCUPIED, self::MAINTENANCE];

    public const SMALL = 'small';

    public const MEDIUM = 'medium';

    public const LARGE = 'large';

    public const SIZES = [self::SMALL, self::MEDIUM, self::LARGE];

    protected $fillable = ['code', 'location', 'size', 'notes'];

    public function assignments(): HasMany
    {
        return $this->hasMany(LockerAssignment::class);
    }

    public function activeAssignment(): HasOne
    {
        return $this->hasOne(LockerAssignment::class)
            ->where('status', LockerAssignment::ACTIVE);
    }
}
