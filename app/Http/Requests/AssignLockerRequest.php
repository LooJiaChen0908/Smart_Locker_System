<?php

namespace App\Http\Requests;

use App\Models\Parcel;
use Illuminate\Foundation\Http\FormRequest;

class AssignLockerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $parcel = $this->route('parcel');

        return $parcel instanceof Parcel && $this->user()->can('assignLocker', $parcel);
    }

    public function rules(): array
    {
        return [
            'locker_id' => ['required', 'integer', 'exists:lockers,id'],
        ];
    }
}
