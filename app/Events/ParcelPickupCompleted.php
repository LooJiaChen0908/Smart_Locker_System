<?php

namespace App\Events;

use App\Models\Locker;
use App\Models\Parcel;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Events\Dispatchable;

class ParcelPickupCompleted
{
    use Dispatchable;

    public function __construct(
        public readonly Parcel $parcel,
        public readonly ?Locker $locker,
        public readonly CarbonInterface $collectedAt,
    ) {}
}
