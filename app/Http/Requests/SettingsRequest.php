<?php

namespace App\Http\Requests;

use App\Services\RecipientPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_admin;
    }

    public function rules(): array
    {
        return ['sending_enabled' => 'required|boolean', 'compliance_reference' => [Rule::requiredIf($this->boolean('sending_enabled')), 'nullable', 'string', 'max:500'], 'daily_cap' => 'required|integer|min:1|max:30', 'min_spacing_seconds' => 'required|integer|min:60|max:86400', 'allowed_countries' => 'required|array|min:1', 'allowed_countries.*' => [Rule::in(array_keys(RecipientPolicy::COUNTRIES))], 'poll_interval_seconds' => 'required|integer|min:10|max:60', 'heartbeat_interval_seconds' => 'required|integer|min:30|max:60', 'retention_days' => 'required|integer|min:1|max:365', 'body_max_chars' => 'required|integer|min:1|max:1000'];
    }
}
