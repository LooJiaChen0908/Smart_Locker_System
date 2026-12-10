<?php

namespace App\Services;

use App\Models\NotificationLog;
use App\Models\Parcel;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ParcelService
{
    public function __construct(private OtpService $otps, private NotificationService $notifications) {}

    public function register(array $data, User $registrar): Parcel
    {
        return $this->saveWithUniqueTrackingNumber(function () use ($data, $registrar) {
            $parcel = new Parcel($data);
            $parcel->registered_by = $registrar->id;
            $parcel->status = Parcel::PENDING;
            $parcel->pickup_reference = $this->newReference();
            $parcel->save();

            return $parcel;
        }, $data['tracking_number']);
    }

    public function update(Parcel $parcel, array $data): void
    {
        $this->saveWithUniqueTrackingNumber(function () use ($parcel, $data) {
            DB::transaction(function () use ($parcel, $data) {
                $locked = Parcel::query()->lockForUpdate()->findOrFail($parcel->id);
                abort_unless($locked->isEditable(), 409, 'This parcel can no longer be edited.');

                $emailChanged = $locked->recipient_email !== $data['recipient_email'];

                if ($emailChanged) {
                    $this->otps->invalidateForLockedParcel($locked);
                    $locked->pickup_reference = $this->newReference();
                }

                $locked->fill($data)->save();

                if ($emailChanged && $locked->status === Parcel::READY) {
                    $this->otps->issueForLockedParcel($locked, NotificationLog::INITIAL);
                }
            }, 3);
        }, $data['tracking_number'], $parcel);
    }

    public function ready(Parcel $parcel): void
    {
        DB::transaction(function () use ($parcel) {
            $locked = Parcel::query()->lockForUpdate()->findOrFail($parcel->id);
            abort_unless($locked->status === Parcel::PENDING, 409, 'This parcel is no longer pending.');

            $locked->status = Parcel::READY;
            $locked->ready_at = now();
            $locked->save();

            $this->notifications->queueAfterCommit($locked, NotificationLog::READY);
            $this->otps->issueForLockedParcel($locked, NotificationLog::INITIAL);
        }, 3);
    }

    public function cancel(Parcel $parcel): void
    {
        DB::transaction(function () use ($parcel) {
            $locked = Parcel::query()->lockForUpdate()->findOrFail($parcel->id);
            abort_unless($locked->isEditable(), 409, 'This parcel can no longer be cancelled.');

            $this->otps->invalidateForLockedParcel($locked);
            $locked->status = Parcel::CANCELLED;
            $locked->cancelled_at = now();
            $locked->save();
        }, 3);
    }

    private function newReference(): string
    {
        return strtoupper(bin2hex(random_bytes(16)));
    }

    private function saveWithUniqueTrackingNumber(Closure $save, string $trackingNumber, ?Parcel $parcel = null): mixed
    {
        try {
            return $save();
        } catch (UniqueConstraintViolationException $exception) {
            $duplicate = Parcel::query()->where('tracking_number', $trackingNumber)
                ->when($parcel, fn ($query) => $query->whereKeyNot($parcel->id))
                ->exists();

            if (! $duplicate) {
                throw $exception;
            }

            throw ValidationException::withMessages(['tracking_number' => 'This tracking number is already registered.']);
        }
    }
}
