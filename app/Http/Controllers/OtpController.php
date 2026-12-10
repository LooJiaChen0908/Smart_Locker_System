<?php

namespace App\Http\Controllers;

use App\Http\Requests\ResendOtpRequest;
use App\Http\Requests\VerifyOtpRequest;
use App\Services\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OtpController extends Controller
{
    public function __construct(private OtpService $otps) {}

    public function show(): View
    {
        return view('portal', ['page' => 'verify', 'data' => ['resendSeconds' => OtpService::RESEND_COOLDOWN_SECONDS]]);
    }

    public function verify(VerifyOtpRequest $request): JsonResponse
    {
        if (! $this->otps->verify($request->validated('pickup_reference'), $request->validated('otp'))) {
            return response()->json(['message' => 'We could not verify those pickup details. Check the reference and code, or request a new code.'], 422);
        }

        $request->session()->flash('pickup_verified', true);

        return response()->json(['redirect' => route('otp.success')]);
    }

    public function resend(ResendOtpRequest $request): JsonResponse
    {
        $this->otps->resend($request->validated('pickup_reference'));

        return response()->json(['message' => 'If a new code can be issued, it will be sent to the email address on file.']);
    }

    public function success(Request $request): View|RedirectResponse
    {
        return $request->session()->pull('pickup_verified')
            ? view('portal', ['page' => 'verified'])
            : redirect()->route('otp.show');
    }
}
