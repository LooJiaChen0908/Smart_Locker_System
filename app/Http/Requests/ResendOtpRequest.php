<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ResendOtpRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $reference = $this->input('pickup_reference');

        if (is_string($reference)) {
            $this->merge(['pickup_reference' => strtoupper(trim($reference))]);
        }
    }

    public function rules(): array
    {
        return ['pickup_reference' => ['required', 'string', 'regex:/\A[A-F0-9]{32}\z/']];
    }
}
