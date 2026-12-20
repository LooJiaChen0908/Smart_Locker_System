<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use SensitiveParameter;

class ParcelPickupMail extends Mailable
{
    public function __construct(
        private string $recipientName,
        private string $trackingNumber,
        private string $reference,
        #[SensitiveParameter] private ?string $code,
        private ?string $expiresAt,
        private ?string $location,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->code ? 'Your parcel pickup verification code' : 'Your parcel is ready for pickup');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.parcel-pickup', with: [
            'recipientName' => $this->recipientName,
            'trackingNumber' => $this->trackingNumber,
            'reference' => $this->reference,
            'code' => $this->code,
            'expiresAt' => $this->expiresAt,
            'location' => $this->location,
            'verificationUrl' => route('otp.show'),
        ]);
    }
}
