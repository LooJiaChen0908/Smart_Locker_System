<?php

namespace App\Http\Requests;

use App\Models\Locker;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLockerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Locker::class);
    }

    protected function prepareForValidation(): void
    {
        $code = $this->input('code');

        if (is_string($code)) {
            $this->merge(['code' => strtoupper(trim($code))]);
        }
    }

    public function rules(): array
    {
        return [
            'code' => [
                'required',
                'string',
                'max:32',
                'regex:/\A[A-Z0-9][A-Z0-9\-_]*\z/',
                Rule::unique(Locker::class, 'code'),
            ],
            'location' => ['required', 'string', 'max:100'],
            'size' => ['required', 'string', Rule::in(Locker::SIZES)],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.regex' => 'The locker code may only contain letters, numbers, hyphens, and underscores.',
            'code.unique' => 'This locker code is already registered.',
        ];
    }
}
