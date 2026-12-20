<?php

namespace App\Services;

use App\Models\NotificationLog;
use App\Models\Parcel;
use App\Models\ParcelOtp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use SensitiveParameter;

class OtpService
{
    public const LIFETIME_MINUTES = 5;

    public const RESEND_COOLDOWN_SECONDS = 60;

    private const MAX_ATTEMPTS = 5;

    private const RESEND_WINDOW_MINUTES = 15;

    private const MAX_RESENDS = 3;

    public function __construct(private NotificationService $notifications) {}

    /**
     * The caller holds an exclusive lock on the parcel in an open transaction.
     */
    public function issueForLockedParcel(Parcel $parcel, string $type, bool $deferDelivery = false): void
    {
        if (DB::transactionLevel() === 0 || $parcel->status !== Parcel::READY) {
            throw new LogicException('OTP issuance requires a locked parcel that is ready for pickup.');
        }

        $now = now();
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $challenge = (string) Str::uuid();
        $digest = $this->digest($parcel->id, $challenge, $code);

        $this->invalidateForLockedParcel($parcel);

        $otp = new ParcelOtp;

        $otp->forceFill([
            'challenge_id' => $challenge,
            'otp_hash' => $digest,
            'attempts' => 0,
            'max_attempts' => self::MAX_ATTEMPTS,
            'created_at' => $now,
            'expires_at' => $now->copy()->addMinutes(self::LIFETIME_MINUTES),
        ]);

        $parcel->otps()->save($otp);

        $this->notifications->queueAfterCommit($parcel, $type, $otp, $code, $deferDelivery);
    }

    public function invalidateForLockedParcel(Parcel $parcel): void
    {
        $parcel->otps()
            ->whereNull('used_at')
            ->whereNull('invalidated_at')
            ->update(['invalidated_at' => now()]);
    }

    public function verify(string $reference, #[SensitiveParameter] string $code): bool
    {
        return DB::transaction(function () use ($reference, $code) {
            $parcel = $this->lockReadyParcel($reference);

            return $parcel !== null && $this->consumeForLockedParcel($parcel, $code);
        }, 3);
    }

    /**
     * The caller locks the parcel first. Commit a false result to retain failed attempts.
     * A later pickup operation can roll back consumption by rolling back its transaction.
     */
    public function consumeForLockedParcel(Parcel $parcel, #[SensitiveParameter] string $code): bool
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('OTP verification requires an open transaction.');
        }

        if ($parcel->status !== Parcel::READY) {
            return false;
        }

        $otp = $parcel->otps()->latest('id')->lockForUpdate()->first();
        $now = now();

        if (
            ! $otp ||
            $otp->used_at ||
            $otp->invalidated_at ||
            $otp->expires_at->lte($now) ||
            $otp->attempts >= $otp->max_attempts
        ) {
            return false;
        }

        $digest = $this->digest($parcel->id, $otp->challenge_id, $code);

        if (! hash_equals($otp->otp_hash, $digest)) {
            $otp->increment('attempts');

            return false;
        }

        $otp->used_at = $now;
        $otp->save();

        return true;
    }

    public function resend(string $reference): void
    {
        DB::transaction(function () use ($reference) {
            $parcel = $this->lockReadyParcel($reference);
            if ($parcel) {
                $this->replaceForLockedParcel($parcel, deferDelivery: true);
            }
        }, 3);
    }

    public function retryFailedDelivery(Parcel $parcel): bool
    {
        return DB::transaction(function () use ($parcel) {
            $locked = Parcel::query()->lockForUpdate()->findOrFail($parcel->id);

            return $locked->needsDeliveryRetry() && $this->replaceForLockedParcel($locked, deferDelivery: false);
        }, 3);
    }

    private function replaceForLockedParcel(Parcel $parcel, bool $deferDelivery): bool
    {
        if (! $parcel->activeLockerAssignment()->exists()) {
            return false;
        }

        $now = now();
        $latest = $parcel->otps()->latest('id')->lockForUpdate()->first();

        if ($latest && $latest->created_at->gt($now->copy()->subSeconds(self::RESEND_COOLDOWN_SECONDS))) {
            return false;
        }

        $recentResends = $parcel->notificationLogs()
            ->where('type', NotificationLog::REPLACEMENT)
            ->where('created_at', '>', $now->copy()->subMinutes(self::RESEND_WINDOW_MINUTES))
            ->count();

        if ($recentResends >= self::MAX_RESENDS) {
            return false;
        }

        $this->issueForLockedParcel($parcel, NotificationLog::REPLACEMENT, $deferDelivery);

        return true;
    }

    private function lockReadyParcel(string $reference): ?Parcel
    {
        return Parcel::query()
            ->where('pickup_reference', $reference)
            ->where('status', Parcel::READY)
            ->lockForUpdate()
            ->first();
    }

    private function digest(
        int $parcelId,
        string $challenge,
        #[SensitiveParameter] string $code
    ): string {
        $secret = config('portal.otp_secret');

        if (! is_string($secret) || ! preg_match('/\A[0-9a-fA-F]{64}\z/', $secret)) {
            throw new LogicException('Configure PARCEL_OTP_SECRET as 64 hexadecimal characters.');
        }

        return hash_hmac(
            'sha256',
            $parcelId.'|'.$challenge.'|'.$code,
            hex2bin($secret)
        );
    }
}
