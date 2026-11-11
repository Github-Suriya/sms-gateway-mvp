<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SuppressionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_admin;
    }

    public function rules(): array
    {
        return ['destination_e164' => ['required', 'regex:/^\+[1-9][0-9]{7,14}$/'], 'reason' => 'required|string|max:200'];
    }
}
