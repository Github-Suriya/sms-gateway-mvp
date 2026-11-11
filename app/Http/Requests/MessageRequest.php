<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_admin;
    }

    protected function prepareForValidation(): void
    {
        if ($this->is('api/*')) {
            $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
        }
    }

    public function rules(): array
    {
        return ['destination_e164' => ['required', 'regex:/^\+[1-9][0-9]{7,14}$/'], 'body' => 'required|string|max:1000', 'consent_reference' => 'required|string|min:3|max:500', 'idempotency_key' => 'required|uuid', 'requested_device_id' => 'nullable|uuid'];
    }
}
