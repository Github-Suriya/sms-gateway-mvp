<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class EventRequest extends StartRequest
{
    public function rules(): array
    {
        $success = in_array($this->input('event_type'), ['sms_sent', 'sms_delivered']);

        return [...parent::rules(), 'event_type' => 'required|in:sms_sent,sms_send_failed,sms_delivered,sms_delivery_failed', 'result_code' => ['required', Rule::in($success ? ['RESULT_OK'] : ['RESULT_ERROR_GENERIC_FAILURE', 'RESULT_ERROR_RADIO_OFF', 'RESULT_ERROR_NULL_PDU', 'RESULT_ERROR_NO_SERVICE', 'RESULT_ERROR_LIMIT_EXCEEDED', 'RESULT_ERROR_FDN_CHECK_FAILURE', 'RESULT_ERROR_SHORT_CODE_NOT_ALLOWED', 'RESULT_ERROR_SHORT_CODE_NEVER_ALLOWED', 'RESULT_ERROR_UNKNOWN', 'RESULT_CANCELED'])], 'failure_code' => 'nullable|in:NO_SIM,NO_SERVICE,PERMISSION_DENIED,RADIO_OFF,GENERIC_FAILURE,LIMIT_EXCEEDED,DELIVERY_FAILED', 'metadata' => 'sometimes|array:parts_total', 'metadata.parts_total' => 'sometimes|integer|min:1|max:20'];
    }
}
