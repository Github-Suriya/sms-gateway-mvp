<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PairRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['pairing_code' => ['required', 'regex:/^[0-9]{8}$/'], 'device_name' => 'required|string|max:80', 'installation_id' => 'required|uuid', 'app_version' => 'required|string|max:40', 'android_version' => 'required|string|max:40'];
    }
}
