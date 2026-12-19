<?php

namespace App\Http\Requests;

use App\Models\Locker;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLockerStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $locker = $this->route('locker');

        return $locker instanceof Locker && $this->user()->can('updateStatus', $locker);
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(Locker::STATUSES)],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }
}
