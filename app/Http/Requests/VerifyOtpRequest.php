<?php

namespace App\Http\Requests;

class VerifyOtpRequest extends ResendOtpRequest
{
    public function rules(): array
    {
        return parent::rules() + ['otp' => ['required', 'string', 'regex:/\A[0-9]{6}\z/']];
    }
}
