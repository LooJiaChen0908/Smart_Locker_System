<?php

namespace App\Http\Requests;

class UpdateParcelRequest extends StoreParcelRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('parcel'));
    }
}
