<?php

namespace App\Events;

use App\Models\Locker;
use App\Models\LockerAssignment;
use App\Models\Parcel;
use Illuminate\Foundation\Events\Dispatchable;

class LockerAssigned
{
    use Dispatchable;

    public function __construct(
        public readonly LockerAssignment $assignment,
        public readonly Locker $locker,
        public readonly Parcel $parcel,
        public readonly ?int $actorId = null,
    ) {}
}
