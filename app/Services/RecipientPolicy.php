<?php

namespace App\Services;

use App\Exceptions\ProtocolException;
use Illuminate\Support\Facades\DB;

class RecipientPolicy
{
    public const COUNTRIES = ['IN' => '91', 'GB' => '44', 'AU' => '61', 'DE' => '49', 'FR' => '33', 'SG' => '65'];

    public function allowed(string $number, array $settings): bool
    {
        foreach ($settings['allowed_countries'] as $country) {
            if (isset(self::COUNTRIES[$country]) && str_starts_with($number, '+'.self::COUNTRIES[$country])) {
                return true;
            }
        }

        return false;
    }

    public function check(string $number, array $settings): void
    {
        if (! $this->allowed($number, $settings)) {
            throw new ProtocolException('VALIDATION_ERROR', 422, 'Destination country is not allowed.');
        }
        if (DB::table('suppressed_numbers')->where('destination_e164', $number)->exists()) {
            throw new ProtocolException('RECIPIENT_SUPPRESSED', 409, 'Recipient has opted out.');
        }
    }
}
