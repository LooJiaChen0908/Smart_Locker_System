<?php

namespace App\Http\Requests;

use App\Models\Parcel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreParcelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Parcel::class);
    }

    public function rules(): array
    {
        $trackingNumber = Rule::unique(Parcel::class, 'tracking_number');

        if ($this->route('parcel') instanceof Parcel) {
            $trackingNumber->ignore($this->route('parcel'));
        }

        return [
            'tracking_number' => ['required', 'string', 'max:100', $trackingNumber],
            'recipient_name' => ['required', 'string', 'max:255'],
            'recipient_email' => ['required', 'email', 'max:255'],
            'recipient_phone' => ['nullable', 'string', 'max:32'],
            'description' => ['nullable', 'string', 'max:4000'],
        ];
    }
}
