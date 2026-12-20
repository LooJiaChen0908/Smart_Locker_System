<?php

namespace App\Services;

use App\Mail\ParcelPickupMail;
use App\Models\NotificationLog;
use App\Models\Parcel;
use App\Models\ParcelOtp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use SensitiveParameter;
use Throwable;

use function Illuminate\Support\defer;

class NotificationService
{
    public function queueAfterCommit(
        Parcel $parcel,
        string $type,
        ?ParcelOtp $otp = null,
        #[SensitiveParameter] ?string $code = null,
        bool $deferDelivery = false,
    ): void {
        $notification = new NotificationLog;
        $notification->forceFill([
            'parcel_otp_id' => $otp?->id,
            'channel' => 'email',
            'type' => $type,
            'recipient_email' => $parcel->recipient_email,
            'status' => NotificationLog::PENDING,
        ]);
        $parcel->notificationLogs()->save($notification);

        $mail = new ParcelPickupMail(
            $parcel->recipient_name,
            $parcel->tracking_number,
            $parcel->pickup_reference,
            $code,
            $otp?->expires_at->format('d M Y, H:i T'),
            $parcel->activeLockerAssignment?->locker?->location,
        );

        DB::afterCommit(function () use ($notification, $mail, $deferDelivery) {
            if ($deferDelivery) {
                defer(fn () => $this->deliver($notification, $mail));

                return;
            }

            $this->deliver($notification, $mail);
        });
    }

    private function deliver(NotificationLog $notification, #[SensitiveParameter] ParcelPickupMail $mail): void
    {
        try {
            $mailer = config('mail.default');
            $transport = config('mail.mailers.'.$mailer.'.transport');

            if ($transport !== 'smtp' && ! ($transport === 'array' && app()->environment('local', 'testing'))) {
                throw new RuntimeException('Unsupported mail transport.');
            }

            Mail::mailer($mailer)->to($notification->recipient_email)->send($mail);
        } catch (Throwable) {
            $notification->forceFill([
                'status' => NotificationLog::FAILED,
                'failure_reason' => 'The mail transport could not deliver the notification.',
            ])->save();

            return;
        }

        $notification->forceFill(['status' => NotificationLog::SENT, 'sent_at' => now()])->save();
    }
}
