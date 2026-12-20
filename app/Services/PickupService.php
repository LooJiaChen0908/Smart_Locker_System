<?php

namespace App\Services;

use App\Events\ParcelPickupCompleted;
use App\Events\ParcelPickupFailed;
use App\Models\LockerAssignment;
use App\Models\Parcel;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

class PickupService
{
    public function __construct(
        private OtpService $otps,
        private LockerService $lockers,
    ) {}

    /**
     * Atomically verifies OTP, marks the parcel collected, and releases the assigned locker.
     * Commits on failed verification so OTP attempt counters persist.
     *
     * @return array{tracking_number: string, locker_code: ?string, locker_location: ?string, collected_at: string}|null
     */
    public function completePickup(
        string $reference,
        #[SensitiveParameter] string $code,
        ?string $ipAddress = null
    ): ?array {
        $normalizedReference = strtoupper(trim($reference));
        $failureReason = null;
        $failedParcelId = null;

        $confirmation = DB::transaction(function () use ($normalizedReference, $code, &$failureReason, &$failedParcelId) {
            $parcel = Parcel::query()
                ->where('pickup_reference', $normalizedReference)
                ->lockForUpdate()
                ->first();

            if (! $parcel) {
                $failureReason = 'unknown_reference';

                return null;
            }

            if ($parcel->status !== Parcel::READY) {
                $failedParcelId = $parcel->id;
                $failureReason = $parcel->status === Parcel::COLLECTED
                    ? 'already_collected'
                    : 'parcel_not_ready';

                return null;
            }

            if (! $parcel->activeLockerAssignment()->exists()) {
                $failedParcelId = $parcel->id;
                $failureReason = 'missing_assignment';

                return null;
            }

            if (! $this->otps->consumeForLockedParcel($parcel, $code)) {
                $failedParcelId = $parcel->id;
                $failureReason = 'invalid_or_expired_otp';

                return null;
            }

            $assignment = $this->lockers->releaseForLockedParcel($parcel, LockerAssignment::REASON_COLLECTED);
            $locker = $assignment?->locker ?? throw new \LogicException('Locker release failed.');

            $collectedAt = now();
            $parcel->status = Parcel::COLLECTED;
            $parcel->collected_at = $collectedAt;
            $parcel->save();

            DB::afterCommit(function () use ($parcel, $locker, $collectedAt) {
                ParcelPickupCompleted::dispatch($parcel, $locker, $collectedAt);
            });

            return [
                'tracking_number' => $parcel->tracking_number,
                'locker_code' => $locker->code,
                'locker_location' => $locker->location,
                'collected_at' => $collectedAt->toIso8601String(),
            ];
        }, 3);

        if ($confirmation === null) {
            ParcelPickupFailed::dispatch(
                hash('sha256', $normalizedReference),
                $this->maskReference($normalizedReference),
                $failureReason ?? 'pickup_rejected',
                $failedParcelId,
                $ipAddress,
                now(),
            );
        }

        return $confirmation;
    }

    private function maskReference(string $reference): string
    {
        if (strlen($reference) < 8) {
            return 'INVALID';
        }

        return substr($reference, 0, 4).'...'.substr($reference, -4);
    }
}
