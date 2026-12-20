<?php

namespace App\Http\Controllers;

use App\Http\Requests\ResendOtpRequest;
use App\Http\Requests\VerifyOtpRequest;
use App\Models\Parcel;
use App\Services\OtpService;
use App\Services\PickupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class OtpController extends Controller
{
    public function __construct(
        private OtpService $otps,
        private PickupService $pickups,
    ) {}

    public function show(Request $request): Response
    {
        $reference = null;
        if ($request->user()?->role === 'customer' && $request->integer('parcel') > 0) {
            $reference = Parcel::query()->whereKey($request->integer('parcel'))
                ->where('status', Parcel::READY)
                ->whereRaw('LOWER(recipient_email) = ?', [strtolower(trim($request->user()->email))])
                ->value('pickup_reference');
        }

        return response()->view('portal', ['page' => 'verify', 'data' => [
            'resendSeconds' => OtpService::RESEND_COOLDOWN_SECONDS,
            'reference' => $reference,
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function verify(VerifyOtpRequest $request): JsonResponse
    {
        $confirmation = $this->pickups->completePickup(
            $request->validated('pickup_reference'),
            $request->validated('otp'),
            $request->ip(),
        );

        if ($confirmation === null) {
            return response()->json(['message' => 'We could not verify those pickup details. Check the reference and code, or request a new code.'], 422);
        }

        $request->session()->put('pickup_receipt', [
            'confirmation' => $confirmation,
            'expires' => now()->addMinutes(5)->timestamp,
        ]);

        return response()->json(['redirect' => route('otp.success')]);
    }

    public function resend(ResendOtpRequest $request): JsonResponse
    {
        $this->otps->resend($request->validated('pickup_reference'));

        return response()->json(['message' => 'If a new code can be issued, it will be sent to the email address on file.']);
    }

    public function success(Request $request): Response|RedirectResponse
    {
        $receipt = $request->session()->get('pickup_receipt');
        if (($receipt['expires'] ?? 0) <= now()->timestamp) {
            return $this->dismiss($request);
        }

        return response()->view('portal', [
            'page' => 'verified',
            'data' => ['confirmation' => $receipt['confirmation']],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function dismiss(Request $request): RedirectResponse
    {
        $request->session()->forget('pickup_receipt');

        return redirect()->route('otp.show');
    }
}
