<?php

namespace App\Services;

use App\Events\LockerAssigned;
use App\Events\LockerReleased;
use App\Models\Locker;
use App\Models\LockerAssignment;
use App\Models\Parcel;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class LockerService
{
    public function create(array $data): Locker
    {
        $code = strtoupper(trim((string) $data['code']));

        try {
            $locker = new Locker([
                'code' => $code,
                'location' => trim((string) $data['location']),
                'size' => $data['size'],
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== ''
                    ? trim((string) $data['notes'])
                    : null,
            ]);
            $locker->status = Locker::AVAILABLE;
            $locker->save();

            return $locker;
        } catch (UniqueConstraintViolationException $exception) {
            if (! Locker::query()->where('code', $code)->exists()) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'code' => 'This locker code is already registered.',
            ]);
        }
    }

    public function updateStatus(Locker $locker, string $status, ?string $notes = null, bool $updateNotes = false): Locker
    {
        return DB::transaction(function () use ($locker, $status, $notes, $updateNotes) {
            $locked = Locker::query()->lockForUpdate()->findOrFail($locker->id);

            $hasActiveAssignment = LockerAssignment::query()
                ->where('locker_id', $locked->id)
                ->where('status', LockerAssignment::ACTIVE)
                ->lockForUpdate()
                ->exists();

            if (($locked->status === Locker::OCCUPIED || $hasActiveAssignment) && $status !== Locker::OCCUPIED) {
                throw ValidationException::withMessages([
                    'status' => 'Cannot change status of an occupied locker while an active parcel is assigned. Collect or cancel the parcel first.',
                ]);
            }

            if ($status === Locker::OCCUPIED && ! $hasActiveAssignment) {
                throw ValidationException::withMessages([
                    'status' => 'A locker can only be marked occupied by assigning it to a parcel.',
                ]);
            }

            $locked->status = $status;

            if ($updateNotes) {
                $locked->notes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;
            }

            $locked->save();

            return $locked;
        }, 3);
    }

    public function assignToParcel(Parcel $parcel, Locker $locker, User $actor): LockerAssignment
    {
        return DB::transaction(function () use ($parcel, $locker, $actor) {
            $lockedParcel = Parcel::query()->lockForUpdate()->findOrFail($parcel->id);

            if (! $lockedParcel->isEditable()) {
                throw ValidationException::withMessages([
                    'locker_id' => 'Only pending or ready parcels can be assigned to a locker.',
                ]);
            }

            $assignment = $this->assignForLockedParcel($lockedParcel, $locker->id, $actor, true);

            if (! $assignment) {
                throw ValidationException::withMessages([
                    'locker_id' => 'The selected locker could not be assigned.',
                ]);
            }

            return $assignment;
        }, 3);
    }

    /**
     * Canonical lock order: parcels (already locked by caller) -> lockers -> locker_assignments.
     */
    public function assignForLockedParcel(
        Parcel $lockedParcel,
        ?int $lockerId = null,
        ?User $actor = null,
        bool $rejectIfAlreadyAssigned = false
    ): ?LockerAssignment {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Locker assignment requires an open transaction with a locked parcel.');
        }

        $existing = LockerAssignment::query()
            ->where('parcel_id', $lockedParcel->id)
            ->where('status', LockerAssignment::ACTIVE)
            ->first();

        if ($existing) {
            if ($rejectIfAlreadyAssigned) {
                throw ValidationException::withMessages([
                    'locker_id' => 'This parcel already has an active locker assignment.',
                ]);
            }

            if ($lockerId !== null && $existing->locker_id !== $lockerId) {
                throw ValidationException::withMessages([
                    'locker_id' => 'This parcel is already assigned to another locker.',
                ]);
            }

            return $existing;
        }

        if ($lockerId !== null) {
            $lockedLocker = Locker::query()->lockForUpdate()->find($lockerId);

            if (! $lockedLocker || $lockedLocker->status !== Locker::AVAILABLE) {
                throw ValidationException::withMessages([
                    'locker_id' => 'The selected locker is not available for assignment.',
                ]);
            }
        } else {
            if (! Locker::query()->exists()) {
                return null;
            }

            $lockedLocker = Locker::query()
                ->where('status', Locker::AVAILABLE)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if (! $lockedLocker) {
                throw ValidationException::withMessages([
                    'locker_id' => 'No available lockers remain. Free or add a virtual locker before marking this parcel ready.',
                ]);
            }
        }

        $lockerAlreadyAssigned = LockerAssignment::query()
            ->where('locker_id', $lockedLocker->id)
            ->where('status', LockerAssignment::ACTIVE)
            ->lockForUpdate()
            ->exists();

        if ($lockerAlreadyAssigned) {
            throw ValidationException::withMessages([
                'locker_id' => 'The selected locker is already assigned to another parcel.',
            ]);
        }

        try {
            $assignment = new LockerAssignment;
            $assignment->forceFill([
                'locker_id' => $lockedLocker->id,
                'parcel_id' => $lockedParcel->id,
                'assigned_by' => $actor?->id,
                'status' => LockerAssignment::ACTIVE,
                'active_locker_id' => $lockedLocker->id,
                'active_parcel_id' => $lockedParcel->id,
                'assigned_at' => now(),
            ])->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'locker_id' => 'This locker or parcel already has an active assignment.',
            ]);
        }

        $lockedLocker->status = Locker::OCCUPIED;
        $lockedLocker->save();

        $assignment->setRelation('locker', $lockedLocker);

        DB::afterCommit(function () use ($assignment, $lockedLocker, $lockedParcel, $actor) {
            LockerAssigned::dispatch($assignment, $lockedLocker, $lockedParcel, $actor?->id);
        });

        return $assignment;
    }

    /**
     * Canonical lock order: parcels (already locked by caller) -> lockers -> locker_assignments.
     */
    public function releaseForLockedParcel(Parcel $lockedParcel, string $reason): ?LockerAssignment
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Locker release requires an open transaction with a locked parcel.');
        }

        $lockerId = LockerAssignment::query()
            ->where('parcel_id', $lockedParcel->id)
            ->where('status', LockerAssignment::ACTIVE)
            ->value('locker_id');

        if ($lockerId === null) {
            return null;
        }

        $lockedLocker = Locker::query()->lockForUpdate()->findOrFail($lockerId);

        $assignment = LockerAssignment::query()
            ->where('parcel_id', $lockedParcel->id)
            ->where('status', LockerAssignment::ACTIVE)
            ->lockForUpdate()
            ->first();

        if (! $assignment) {
            return null;
        }

        $assignment->forceFill([
            'status' => $reason === LockerAssignment::REASON_CANCELLED
                ? LockerAssignment::CANCELLED
                : LockerAssignment::RELEASED,
            'active_locker_id' => null,
            'active_parcel_id' => null,
            'released_at' => now(),
            'release_reason' => $reason,
        ])->save();

        if ($lockedLocker->status === Locker::OCCUPIED) {
            $lockedLocker->status = Locker::AVAILABLE;
            $lockedLocker->save();
        }

        $assignment->setRelation('locker', $lockedLocker);

        DB::afterCommit(function () use ($assignment, $lockedLocker, $lockedParcel, $reason) {
            LockerReleased::dispatch($assignment, $lockedLocker, $lockedParcel, $reason);
        });

        return $assignment;
    }
}
