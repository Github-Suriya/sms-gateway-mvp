<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class HeartbeatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['device_id' => 'required|uuid', 'app_version' => 'required|string|max:40', 'android_version' => 'required|string|max:40', 'battery_pct' => 'required|integer|min:0|max:100', 'sms_permission_granted' => 'required|boolean', 'gateway_active' => 'required|boolean', 'sim_label' => 'nullable|string|max:40', 'network_type' => 'nullable|in:wifi,mobile,none,other'];
    }
}
