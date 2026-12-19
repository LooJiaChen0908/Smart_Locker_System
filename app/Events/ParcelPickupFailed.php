<?php

namespace App\Events;

use Carbon\CarbonInterface;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Emitted when a recipient pickup attempt fails.
 * Contains only sanitized metadata (never plaintext OTPs or full pickup references).
 */
class ParcelPickupFailed
{
    use Dispatchable;

    public function __construct(
        public readonly string $referenceHash,
        public readonly string $maskedReference,
        public readonly string $reason,
        public readonly ?int $parcelId,
        public readonly ?string $ipAddress,
        public readonly CarbonInterface $occurredAt,
    ) {}
}
