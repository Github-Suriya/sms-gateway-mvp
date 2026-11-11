<?php

namespace App\Policies;

use App\Models\SmsMessage;
use App\Models\User;

class SmsMessagePolicy
{
    public function view(User $user, SmsMessage $message): bool
    {
        return $user->is_admin && $message->created_by === $user->id;
    }

    public function cancel(User $user, SmsMessage $message): bool
    {
        return $this->view($user, $message);
    }
}
