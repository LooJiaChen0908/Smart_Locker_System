Hello {{ $recipientName }},

Your parcel {{ $trackingNumber }} is ready for pickup.

Pickup reference
{{ $reference }}

@if ($code !== null)
Verification code
{{ $code }}

This code expires {{ $expiresAt }}.
@else
Your verification code will arrive in a separate email.
@endif

Open {{ $verificationUrl }} and enter your pickup reference and six-digit code.
If your code has expired, you can request another on the same page.

Keep your reference and code private.
